<?php

declare(strict_types=1);

namespace App\Support\Ventas\Ferli;

use App\Models\Stock\Articulo;
use App\Models\Stock\Articulo_Movimiento;
use App\Models\Stock\Articulo_Movimiento_Talle;
use App\Models\Stock\Combinacion;
use App\Models\Stock\Depmae;
use App\Models\Stock\Modulo;
use App\Models\Stock\Talle;
use App\Models\Ventas\Ordentrabajo;
use App\Models\Ventas\Venta_Emision;
use App\Services\Stock\Articulo_MovimientoService;
use App\Services\Stock\PrecioServiceFerli;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Stock\DepmaeDisponibleVentaSupport;
use App\Support\Ventas\PedidoPickingFerliSupport;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Ferli, mostrador: renglón libre con combinación, lote/OT y curva.
 * El stock sale al facturar (FAC de mostrador no mueve stock genérico).
 * El renglón de factura agrupa por precio, igual que picking y OT; la curva viaja en curva_stock.
 */
final class FacturaMostradorStockLoteFerliSupport
{
    public const ORIGEN = 'stock_lote';

    public const CONCEPTO_CONSUMO = 'Consumo mostrador';

    public const MODULO_ABIERTO_ID = NotaCreditoSinFacturaStockFerliSupport::MODULO_ABIERTO_ID;

    /**
     * @return array<string, mixed>
     */
    public static function consultaLotes(
        int $articuloId,
        int $combinacionId,
        ?int $moduloId = null,
        ?string $texto = null,
        ?int $depositoId = null
    ): array {
        if (! EntornoEmpresaSupport::esFerli()) {
            return ['error' => 'La consulta de lotes de mostrador es solo Ferli.', 'filas' => []];
        }
        if ($articuloId <= 0 || $combinacionId <= 0) {
            return ['error' => 'Elegí artículo y combinación antes de consultar el stock.', 'filas' => []];
        }
        $depositoId = (int) ($depositoId ?? 0);
        if ($depositoId > 0 && ($errorDep = self::errorDeposito($depositoId))) {
            return ['error' => $errorDep, 'filas' => []];
        }

        $filas = app(Articulo_MovimientoService::class)->leeLotesStockPendientes(
            $articuloId,
            $combinacionId,
            $moduloId && $moduloId > 0 ? $moduloId : null,
            $texto
        );
        $filas = array_values(array_filter(
            $filas,
            static function (array $fila) use ($depositoId): bool {
                $depFila = (int) ($fila['deposito_id'] ?? 0);
                if (! PedidoPickingFerliSupport::depositoPermitidoParaPicking($depFila)) {
                    return false;
                }
                if ($depositoId > 0 && $depFila !== $depositoId) {
                    return false;
                }

                return true;
            }
        ));

        $articulo = Articulo::query()->find($articuloId, ['id', 'sku', 'descripcion']);
        $combinacion = Combinacion::query()->find($combinacionId, ['id', 'codigo', 'nombre']);
        $moduloNombre = '';
        $paresModulo = null;
        if ($moduloId && $moduloId > 0) {
            $modulo = Modulo::query()->find($moduloId, ['id', 'codigo', 'nombre']);
            if ($modulo) {
                $moduloNombre = trim((string) (($modulo->codigo ?? '').' '.($modulo->nombre ?? '')));
                $paresModulo = (int) DB::table('modulo_talle')->where('modulo_id', $moduloId)->sum('cantidad');
            }
        }

        return [
            'filas' => $filas,
            'articulo_id' => $articuloId,
            'combinacion_id' => $combinacionId,
            'modulo_id' => $moduloId && $moduloId > 0 ? $moduloId : null,
            'articulo_sku' => (string) ($articulo->sku ?? ''),
            'articulo_descripcion' => (string) ($articulo->descripcion ?? ''),
            'combinacion_nombre' => trim((string) (($combinacion->codigo ?? '').' '.($combinacion->nombre ?? ''))),
            'modulo_nombre' => $moduloNombre,
            'pares_modulo' => $paresModulo,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function curvaDeLote(
        int $articuloId,
        int $combinacionId,
        int $moduloId,
        string $loteCodigo,
        int $depositoId,
        int $ordentrabajoId,
        string $fecha
    ): array {
        if (! EntornoEmpresaSupport::esFerli()) {
            return ['error' => 'La curva de lote es solo Ferli.'];
        }
        $loteCodigo = trim($loteCodigo);
        if ($articuloId <= 0 || $combinacionId <= 0 || $loteCodigo === '' || $loteCodigo === '0') {
            return ['error' => 'Elegí artículo, combinación y lote/OT.'];
        }
        if ($depositoId <= 0) {
            return ['error' => 'El lote/OT tiene que traer el depósito del stock.'];
        }
        if ($errorDep = self::errorDeposito($depositoId)) {
            return ['error' => $errorDep];
        }

        if ($moduloId <= 0) {
            $moduloId = self::MODULO_ABIERTO_ID;
        }

        $bucket = PedidoPickingFerliSupport::resolverBucketConsumoAsignado(
            $articuloId,
            $combinacionId,
            $loteCodigo,
            $depositoId,
            $ordentrabajoId > 0 ? $ordentrabajoId : null
        );
        $saldosPorNombre = [];
        foreach (($bucket['talles'] ?? []) as $nombre => $cant) {
            $saldosPorNombre[trim((string) $nombre)] = (float) $cant;
        }

        $modulo = Modulo::query()->with('talles')->find($moduloId);
        if (! $modulo) {
            return ['error' => 'No se encontró el módulo del lote.'];
        }

        $fecha = substr(trim($fecha), 0, 10);
        if ($fecha === '') {
            $fecha = date('Y-m-d');
        }

        $precios = app(PrecioServiceFerli::class);
        $talles = [];
        $vistos = [];
        foreach ($modulo->talles as $talle) {
            $talleId = (int) $talle->id;
            if ($talleId <= 0 || isset($vistos[$talleId])) {
                continue;
            }
            $vistos[$talleId] = true;
            $nombre = trim((string) ($talle->nombre ?: $talle->codigo ?: $talleId));
            $precio = $precios->asignaPrecio($articuloId, $combinacionId, (string) $talleId, $fecha);
            $talles[] = [
                'talle_id' => $talleId,
                'nombre' => $nombre,
                'saldo' => (float) ($saldosPorNombre[$nombre] ?? $saldosPorNombre[(string) ((int) $nombre)] ?? 0),
                'precio' => isset($precio[0]) ? (float) ($precio[0]['precio'] ?? 0) : 0.0,
                'listaprecio_id' => isset($precio[0]) ? (int) ($precio[0]['listaprecio_id'] ?? 0) : 0,
                'incluyeimpuesto' => isset($precio[0]) ? ($precio[0]['incluyeimpuesto'] ?? '') : '',
                'moneda_id' => isset($precio[0]) ? (int) ($precio[0]['moneda_id'] ?? 0) : 0,
            ];
        }

        foreach ($saldosPorNombre as $nombre => $saldo) {
            if ($nombre === '' || abs($saldo) < 0.0001) {
                continue;
            }
            $ya = false;
            foreach ($talles as $fila) {
                if ((string) $fila['nombre'] === (string) $nombre) {
                    $ya = true;
                    break;
                }
            }
            if ($ya) {
                continue;
            }
            $talle = Talle::query()->where('nombre', $nombre)->first(['id', 'nombre', 'codigo']);
            if (! $talle) {
                continue;
            }
            $talleId = (int) $talle->id;
            $precio = $precios->asignaPrecio($articuloId, $combinacionId, (string) $talleId, $fecha);
            $talles[] = [
                'talle_id' => $talleId,
                'nombre' => $nombre,
                'saldo' => (float) $saldo,
                'precio' => isset($precio[0]) ? (float) ($precio[0]['precio'] ?? 0) : 0.0,
                'listaprecio_id' => isset($precio[0]) ? (int) ($precio[0]['listaprecio_id'] ?? 0) : 0,
                'incluyeimpuesto' => isset($precio[0]) ? ($precio[0]['incluyeimpuesto'] ?? '') : '',
                'moneda_id' => isset($precio[0]) ? (int) ($precio[0]['moneda_id'] ?? 0) : 0,
            ];
        }

        usort($talles, static function (array $a, array $b): int {
            $na = is_numeric($a['nombre']) ? (float) $a['nombre'] : null;
            $nb = is_numeric($b['nombre']) ? (float) $b['nombre'] : null;
            if ($na !== null && $nb !== null && abs($na - $nb) > 0.0001) {
                return $na <=> $nb;
            }

            return strnatcasecmp((string) $a['nombre'], (string) $b['nombre']);
        });

        $deposito = Depmae::query()->find($depositoId, ['id', 'codigo', 'nombre']);

        return [
            'modulo_id' => $moduloId,
            'modulo' => trim((string) (($modulo->codigo ?? '').' '.($modulo->nombre ?? ''))),
            'lote' => $loteCodigo,
            'deposito_id' => $depositoId,
            'deposito_codigo' => (string) ($deposito->codigo ?? ''),
            'deposito_nombre' => (string) ($deposito->nombre ?? ''),
            'ordentrabajo_id' => (int) ($bucket['ordentrabajo_id'] ?? 0),
            'saldo' => (float) ($bucket['saldo'] ?? 0),
            'talles' => $talles,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $dataFactura
     * @param  array<string, mixed>  $requestData
     * @return array{error: string}|null
     */
    public static function validarLineas(array $dataFactura, array $requestData, bool $esPos, bool $esNc): ?array
    {
        if (! EntornoEmpresaSupport::esFerli() || $esPos || $esNc || self::esVentaMarketplace($requestData)) {
            return null;
        }

        $depositoCabecera = (int) ($requestData['deposito_id'] ?? 0);
        if ($depositoCabecera > 0 && ($errorDepCab = self::errorDeposito($depositoCabecera))) {
            return ['error' => $errorDepCab];
        }
        $grupos = [];

        foreach ($dataFactura as $i => $item) {
            if (! is_array($item) || (int) ($item['articulo_id'] ?? 0) <= 0) {
                continue;
            }
            if (self::esLineaPedidoUOt($item)) {
                continue;
            }

            $combinacionId = (int) ($item['combinacion_id'] ?? 0);
            $lote = trim((string) ($item['lote_stock'] ?? ''));
            $tallesLinea = self::tallesDeItem($item);
            if ($combinacionId <= 0 || $tallesLinea === [] || $lote === '' || $lote === '0') {
                $renglon = $i + 1;
                $sku = trim((string) ($item['sku'] ?? ''));
                $detalle = $sku !== '' ? " (SKU {$sku})" : '';

                return [
                    'error' => "El renglón {$renglon}{$detalle} tiene que salir de un lote con curva. Usá el botón de cubos: combinación, F1 de lote y talles.",
                ];
            }

            $paresLinea = 0.0;
            foreach ($tallesLinea as $talleLinea) {
                $paresLinea += (float) $talleLinea['cantidad'];
            }
            $cantLinea = abs((float) ($item['cantidad'] ?? 0));
            if (abs($paresLinea - $cantLinea) > 0.001) {
                $renglon = $i + 1;
                $sku = trim((string) ($item['sku'] ?? ''));
                $detalle = $sku !== '' ? " (SKU {$sku})" : '';

                return [
                    'error' => "El renglón {$renglon}{$detalle} no coincide con la curva de talles. Volvé a cargar el lote con el botón de cubos.",
                ];
            }

            $depositoId = (int) ($item['deposito_id'] ?? 0);
            if ($depositoId <= 0) {
                $depositoId = $depositoCabecera;
            }
            $moduloId = (int) ($item['modulo_id'] ?? 0);
            if ($moduloId <= 0) {
                $moduloId = self::MODULO_ABIERTO_ID;
            }
            $clave = implode('|', [
                (int) $item['articulo_id'],
                $combinacionId,
                $moduloId,
                $lote,
                $depositoId,
                (int) ($item['ordentrabajo_id'] ?? 0),
            ]);
            if (! isset($grupos[$clave])) {
                $grupos[$clave] = [
                    'articulo_id' => (int) $item['articulo_id'],
                    'combinacion_id' => $combinacionId,
                    'modulo_id' => $moduloId,
                    'lote' => $lote,
                    'deposito_id' => $depositoId,
                    'ordentrabajo_id' => (int) ($item['ordentrabajo_id'] ?? 0),
                    'sku' => (string) ($item['sku'] ?? ''),
                    'curva' => [],
                    'pares' => 0.0,
                ];
            }
            foreach ($tallesLinea as $talleLinea) {
                $nombreTalle = (string) $talleLinea['nombre'];
                $cant = (float) $talleLinea['cantidad'];
                $grupos[$clave]['curva'][$nombreTalle] = (float) (($grupos[$clave]['curva'][$nombreTalle] ?? 0) + $cant);
                $grupos[$clave]['pares'] += $cant;
            }
        }

        foreach ($grupos as $grupo) {
            $error = self::errorGrupo($grupo);
            if ($error !== null) {
                return ['error' => $error];
            }
        }

        return null;
    }

    /**
     * Tiendanube y Mercado Libre venden del depósito local, por talle y sin lote.
     * Su stock sale por el movimiento genérico (forzar_operacion_stock), no por lote de fábrica.
     *
     * @param  array<string, mixed>  $requestData
     */
    private static function esVentaMarketplace(array $requestData): bool
    {
        $opciones = is_array($requestData['opciones_emision'] ?? null) ? $requestData['opciones_emision'] : [];

        return ! empty($opciones['origen_tiendanube']) || ! empty($opciones['origen_mercadolibre']);
    }

    /**
     * El renglón agrupado imprime combinación y lote, como picking/OT.
     * Si el mismo lote sale a más de un precio, agrega los talles de ese precio.
     *
     * @param  list<array<string, mixed>>  $dataFactura
     * @return list<array<string, mixed>>
     */
    public static function aplicarDetalleAgrupado(array $dataFactura): array
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return $dataFactura;
        }

        $preciosPorLote = [];
        foreach ($dataFactura as $item) {
            if (! is_array($item) || ($item['origen_mostrador'] ?? '') !== self::ORIGEN) {
                continue;
            }
            $clave = self::claveLoteDetalle($item);
            $preciosPorLote[$clave][sprintf('%.4f', (float) ($item['precio'] ?? 0))] = true;
        }

        foreach ($dataFactura as $i => $item) {
            if (! is_array($item) || ($item['origen_mostrador'] ?? '') !== self::ORIGEN) {
                continue;
            }
            $base = trim((string) ($item['descripcion'] ?? ''));
            $comb = trim((string) ($item['codigocombinacion'] ?? ''));
            $lote = trim((string) ($item['lote_stock'] ?? ''));
            $detalle = $base;
            if ($comb !== '') {
                $detalle .= ($detalle !== '' ? ' · ' : '').$comb;
            }
            if ($lote !== '' && $lote !== '0') {
                $detalle .= ($detalle !== '' ? ' · ' : '').'lote '.$lote;
            }
            $clave = self::claveLoteDetalle($item);
            if (count($preciosPorLote[$clave] ?? []) > 1) {
                $nombres = [];
                foreach (self::tallesDeItem($item) as $talle) {
                    $nombre = trim((string) ($talle['nombre'] ?? ''));
                    if ($nombre !== '') {
                        $nombres[] = $nombre;
                    }
                }
                if ($nombres !== []) {
                    $detalle .= ' · talles '.implode(', ', $nombres);
                }
            }
            $dataFactura[$i]['descripcion'] = $detalle;
            if (trim((string) ($item['leyenda_linea'] ?? '')) === '') {
                $dataFactura[$i]['detalle'] = $detalle;
            }
        }

        return $dataFactura;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private static function claveLoteDetalle(array $item): string
    {
        return implode('|', [
            (int) ($item['articulo_id'] ?? 0),
            (int) ($item['combinacion_id'] ?? 0),
            trim((string) ($item['lote_stock'] ?? '')),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $dataFactura
     */
    public static function consumirAlFacturar(array $dataFactura, int $ventaId, string $fecha, int $depositoCabecera): void
    {
        if (! EntornoEmpresaSupport::esFerli() || $ventaId <= 0) {
            return;
        }

        $grupos = self::agruparParaConsumo($dataFactura, $depositoCabecera);
        if ($grupos === []) {
            return;
        }

        $fechaYmd = substr(trim($fecha), 0, 10);
        if ($fechaYmd === '') {
            $fechaYmd = date('Y-m-d');
        }

        foreach ($grupos as $grupo) {
            self::consumirGrupo($grupo, $ventaId, $fechaYmd);
        }
    }

    public static function devolverSiCorresponde(
        int $ventaOrigenId,
        int $ventaNcId,
        ?string $fechaNc = null
    ): int {
        if (! EntornoEmpresaSupport::esFerli() || $ventaOrigenId <= 0 || $ventaNcId <= 0) {
            return 0;
        }

        $fechaYmd = $fechaNc ? substr(trim($fechaNc), 0, 10) : date('Y-m-d');
        $emisiones = Venta_Emision::query()
            ->where('venta_id', $ventaNcId)
            ->where(function ($q) {
                $q->whereNull('pedido_combinacion_id')->orWhere('pedido_combinacion_id', 0);
            })
            ->where('combinacion_id', '>', 0)
            ->orderBy('id')
            ->get();
        if ($emisiones->isEmpty()) {
            return 0;
        }

        $consumos = Articulo_Movimiento::query()
            ->with('articulo_movimiento_talles')
            ->where('venta_id', $ventaOrigenId)
            ->where('cantidad', '<', 0)
            ->where('concepto', self::CONCEPTO_CONSUMO)
            ->orderBy('id')
            ->get();
        if ($consumos->isEmpty()) {
            return 0;
        }

        $devueltos = 0;
        foreach ($emisiones as $emision) {
            $falta = abs((float) $emision->cantidad);
            if ($falta <= 0.0001) {
                continue;
            }
            $articuloId = (int) $emision->articulo_id;
            $combinacionId = (int) $emision->combinacion_id;
            $talleId = (int) $emision->talle_id;

            foreach ($consumos as $mov) {
                if ($falta <= 0.0001) {
                    break;
                }
                if ((int) $mov->articulo_id !== $articuloId || (int) ($mov->combinacion_id ?? 0) !== $combinacionId) {
                    continue;
                }
                if ($talleId <= 0 && abs(round((float) $mov->precio, 4) - round((float) $emision->precio, 4)) > 0.0001) {
                    continue;
                }
                $pendienteMov = abs((float) $mov->cantidad) - PedidoPickingFerliSupport::paresDevueltosDeConsumo((int) $mov->id);
                if ($pendienteMov <= 0.0001) {
                    continue;
                }
                if ($talleId > 0) {
                    $pendienteTalle = self::pendienteTalleConsumo($mov, $talleId);
                    if ($pendienteTalle <= 0.0001) {
                        continue;
                    }
                    $take = min($falta, $pendienteMov, $pendienteTalle);
                    if ($take <= 0.0001) {
                        continue;
                    }
                    if (self::entradaPorConsumo($mov, $ventaNcId, $fechaYmd, $take, $talleId, (float) $emision->precio)) {
                        $falta -= $take;
                        $devueltos++;
                    }
                    continue;
                }

                foreach ($mov->articulo_movimiento_talles as $talleMov) {
                    if ($falta <= 0.0001) {
                        break;
                    }
                    $talleConsumoId = (int) $talleMov->talle_id;
                    if ($talleConsumoId <= 0) {
                        continue;
                    }
                    $pendienteMov = abs((float) $mov->cantidad) - PedidoPickingFerliSupport::paresDevueltosDeConsumo((int) $mov->id);
                    if ($pendienteMov <= 0.0001) {
                        break;
                    }
                    $pendienteTalle = self::pendienteTalleConsumo($mov, $talleConsumoId);
                    if ($pendienteTalle <= 0.0001) {
                        continue;
                    }
                    $take = min($falta, $pendienteMov, $pendienteTalle);
                    if ($take <= 0.0001) {
                        continue;
                    }
                    if (self::entradaPorConsumo($mov, $ventaNcId, $fechaYmd, $take, $talleConsumoId, (float) $emision->precio)) {
                        $falta -= $take;
                        $devueltos++;
                    }
                }
            }
        }

        return $devueltos;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public static function esLineaStockLibre(array $item): bool
    {
        if ((int) ($item['articulo_id'] ?? 0) <= 0) {
            return false;
        }
        if (self::esLineaPedidoUOt($item)) {
            return false;
        }

        $lote = trim((string) ($item['lote_stock'] ?? ''));
        if ((int) ($item['combinacion_id'] ?? 0) <= 0 || $lote === '' || $lote === '0') {
            return false;
        }

        return (int) ($item['talle_id'] ?? 0) > 0 || self::parseCurva($item['curva_stock'] ?? null) !== [];
    }

    /**
     * Igual que esLineaStockLibre, sobre los arrays del formulario.
     * El lote puede ser una OT de stock: en ese caso viaja ordentrabajo_ids sin pedido.
     *
     * @param  array<string, mixed>  $data
     */
    public static function renglonPosteadoEsStockLibre(array $data, int $off): bool
    {
        if (! EntornoEmpresaSupport::esFerli()
            || (int) ($data['pedido_combinacion_ids'][$off] ?? 0) > 0
            || (int) ($data['picking_pedido_combinacion_ids'][$off] ?? 0) > 0) {
            return false;
        }

        $lote = trim((string) ($data['lotes_stock'][$off] ?? ''));
        if ((int) ($data['combinacion_ids'][$off] ?? 0) <= 0 || $lote === '' || $lote === '0') {
            return false;
        }

        return (int) ($data['talle_ids'][$off] ?? 0) > 0
            || self::parseCurva($data['curvas_stock'][$off] ?? null) !== [];
    }

    /**
     * Curva del renglón agrupado: {"21":10,"22":15} o lista [{talle_id, cantidad}].
     *
     * @return list<array{talle_id: int, cantidad: float}>
     */
    public static function parseCurva(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = trim($raw);
            if ($raw === '') {
                return [];
            }
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($raw) || $raw === []) {
            return [];
        }

        $out = [];
        foreach ($raw as $clave => $valor) {
            if (is_array($valor)) {
                $talleId = (int) ($valor['talle_id'] ?? $clave);
                $cant = (float) ($valor['cantidad'] ?? 0);
            } else {
                $talleId = (int) $clave;
                $cant = (float) $valor;
            }
            if ($talleId > 0 && $cant > 0.0001) {
                $out[] = ['talle_id' => $talleId, 'cantidad' => $cant];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<array{talle_id: int, cantidad: float, nombre: string}>
     */
    private static function tallesDeItem(array $item): array
    {
        $curva = self::parseCurva($item['curva_stock'] ?? null);
        if ($curva !== []) {
            $out = [];
            foreach ($curva as $fila) {
                $talleId = (int) $fila['talle_id'];
                $nombre = trim((string) (Talle::query()->whereKey($talleId)->value('nombre') ?? ''));
                if ($nombre === '') {
                    $nombre = (string) $talleId;
                }
                $out[] = [
                    'talle_id' => $talleId,
                    'cantidad' => (float) $fila['cantidad'],
                    'nombre' => $nombre,
                ];
            }

            return $out;
        }

        $talleId = (int) ($item['talle_id'] ?? 0);
        if ($talleId <= 0) {
            return [];
        }
        $nombre = trim((string) ($item['medida'] ?? ''));
        if ($nombre === '') {
            $nombre = trim((string) (Talle::query()->whereKey($talleId)->value('nombre') ?? ''));
        }
        if ($nombre === '') {
            $nombre = (string) $talleId;
        }

        return [[
            'talle_id' => $talleId,
            'cantidad' => abs((float) ($item['cantidad'] ?? 0)),
            'nombre' => $nombre,
        ]];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private static function esLineaPedidoUOt(array $item): bool
    {
        if (($item['origen_mostrador'] ?? '') === 'picking') {
            return true;
        }

        return (int) ($item['pedido_combinacion_id'] ?? 0) > 0;
    }

    /**
     * @param  array<string, mixed>  $grupo
     */
    private static function errorGrupo(array $grupo): ?string
    {
        $depositoId = (int) $grupo['deposito_id'];
        if ($depositoId <= 0) {
            return 'El lote/OT '.$grupo['lote'].' no tiene depósito. Elegilo con F1.';
        }
        if ($errorDep = self::errorDeposito($depositoId)) {
            return $errorDep;
        }

        $avisoOt = PedidoPickingFerliSupport::avisoSiOtNoListaParaVenta(
            (string) $grupo['lote'],
            (int) $grupo['ordentrabajo_id'] > 0 ? (int) $grupo['ordentrabajo_id'] : null,
            $depositoId
        );
        if ($avisoOt !== null) {
            return $avisoOt;
        }

        $bucket = PedidoPickingFerliSupport::resolverBucketConsumoAsignado(
            (int) $grupo['articulo_id'],
            (int) $grupo['combinacion_id'],
            (string) $grupo['lote'],
            $depositoId,
            (int) $grupo['ordentrabajo_id'] > 0 ? (int) $grupo['ordentrabajo_id'] : null
        );
        $dep = Depmae::query()->find($depositoId, ['codigo', 'nombre']);
        $depTxt = trim((string) (($dep->codigo ?? '').' '.($dep->nombre ?? '')));
        if ($depTxt === '') {
            $depTxt = '#'.$depositoId;
        }

        return PedidoPickingFerliSupport::errorSiBucketNoAlcanza(
            (float) ($bucket['saldo'] ?? 0),
            is_array($bucket['talles'] ?? null) ? $bucket['talles'] : [],
            (float) $grupo['pares'],
            is_array($grupo['curva'] ?? null) ? $grupo['curva'] : [],
            (string) $grupo['lote'],
            $depTxt
        );
    }

    private static function errorDeposito(int $depositoId): ?string
    {
        if ($depositoId <= 0) {
            return null;
        }
        if (! DepmaeDisponibleVentaSupport::esVendible($depositoId)) {
            return 'El depósito del lote no está disponible para venta.';
        }
        if (! PedidoPickingFerliSupport::depositoPermitidoParaPicking($depositoId)) {
            return 'La venta de mostrador toma stock de depósitos de fábrica, no de locales.';
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $dataFactura
     * @return list<array<string, mixed>>
     */
    private static function agruparParaConsumo(array $dataFactura, int $depositoCabecera): array
    {
        $grupos = [];
        foreach ($dataFactura as $item) {
            if (! is_array($item) || ! self::esLineaStockLibre($item)) {
                continue;
            }
            $depositoId = (int) ($item['deposito_id'] ?? 0);
            if ($depositoId <= 0) {
                $depositoId = $depositoCabecera;
            }
            $moduloId = (int) ($item['modulo_id'] ?? 0) ?: self::MODULO_ABIERTO_ID;
            $lote = trim((string) ($item['lote_stock'] ?? ''));
            $clave = implode('|', [
                (int) $item['articulo_id'],
                (int) $item['combinacion_id'],
                $moduloId,
                $lote,
                $depositoId,
                (int) ($item['ordentrabajo_id'] ?? 0),
                sprintf('%.4f', (float) ($item['precio'] ?? 0)),
            ]);
            if (! isset($grupos[$clave])) {
                $grupos[$clave] = [
                    'articulo_id' => (int) $item['articulo_id'],
                    'combinacion_id' => (int) $item['combinacion_id'],
                    'modulo_id' => $moduloId,
                    'lote' => $lote,
                    'deposito_id' => $depositoId,
                    'ordentrabajo_id' => (int) ($item['ordentrabajo_id'] ?? 0),
                    'precio' => (float) ($item['precio'] ?? 0),
                    'descuento' => $item['descuento'] ?? 0,
                    'descuentointegrado' => $item['descuentointegrado'] ?? '',
                    'moneda_id' => $item['moneda_id'] ?? null,
                    'incluyeimpuesto' => $item['incluyeimpuesto'] ?? '',
                    'listaprecio_id' => $item['listaprecio_id'] ?? null,
                    'talles' => [],
                    'pares' => 0.0,
                    'curva' => [],
                    'sku' => (string) ($item['sku'] ?? ''),
                ];
            }
            foreach (self::tallesDeItem($item) as $talleLinea) {
                $talleId = (int) $talleLinea['talle_id'];
                $cant = (float) $talleLinea['cantidad'];
                $nombre = (string) $talleLinea['nombre'];
                $grupos[$clave]['talles'][] = [
                    'id' => null,
                    'talle_id' => $talleId,
                    'cantidad' => $cant,
                    'precio' => (float) ($item['precio'] ?? 0),
                ];
                $grupos[$clave]['curva'][$nombre] = (float) (($grupos[$clave]['curva'][$nombre] ?? 0) + $cant);
                $grupos[$clave]['pares'] += $cant;
            }
        }

        return array_values($grupos);
    }

    /**
     * @param  array<string, mixed>  $grupo
     */
    private static function consumirGrupo(array $grupo, int $ventaId, string $fecha): void
    {
        DB::transaction(function () use ($grupo, $ventaId, $fecha) {
            $otId = (int) $grupo['ordentrabajo_id'];
            if ($otId > 0) {
                Ordentrabajo::query()->whereKey($otId)->lockForUpdate()->first(['id']);
            }
            $error = self::errorGrupo($grupo);
            if ($error !== null) {
                throw new RuntimeException($error);
            }

            $bucket = PedidoPickingFerliSupport::resolverBucketConsumoAsignado(
                (int) $grupo['articulo_id'],
                (int) $grupo['combinacion_id'],
                (string) $grupo['lote'],
                (int) $grupo['deposito_id'],
                $otId > 0 ? $otId : null
            );

            app(Articulo_MovimientoService::class)->guardaArticuloMovimiento('create', [
                'fecha' => $fecha,
                'fechajornada' => $fecha,
                'tipotransaccion_id' => config('consprod.TIPOTRANSACCION_CONSUME_OT'),
                'venta_id' => $ventaId,
                'ordentrabajo_id' => (int) ($bucket['ordentrabajo_id'] ?? 0) ?: null,
                'lote' => $bucket['lote'] ?? $grupo['lote'],
                'articulo_id' => (int) $grupo['articulo_id'],
                'combinacion_id' => (int) $grupo['combinacion_id'],
                'modulo_id' => (int) $grupo['modulo_id'],
                'concepto' => self::CONCEPTO_CONSUMO,
                'cantidad' => (float) $grupo['pares'],
                'precio' => (float) $grupo['precio'],
                'costo' => 0,
                'descuento' => $grupo['descuento'] ?? 0,
                'descuentointegrado' => $grupo['descuentointegrado'] ?? '',
                'moneda_id' => $grupo['moneda_id'] ?? null,
                'incluyeimpuesto' => $grupo['incluyeimpuesto'] ?? '',
                'listaprecio_id' => $grupo['listaprecio_id'] ?? null,
                'deposito_id' => (int) $grupo['deposito_id'],
            ], $grupo['talles']);
        });
    }

    private static function pendienteTalleConsumo(Articulo_Movimiento $mov, int $talleId): float
    {
        $salio = 0.0;
        foreach ($mov->articulo_movimiento_talles as $talle) {
            if ((int) $talle->talle_id === $talleId) {
                $salio += abs((float) $talle->cantidad);
            }
        }
        if ($salio <= 0.0001 && (int) ($mov->talle_id ?? 0) === $talleId) {
            $salio = abs((float) $mov->cantidad);
        }
        if ($salio <= 0.0001) {
            return 0.0;
        }

        $devuelto = 0.0;
        $marca = '#'.(int) $mov->id;
        $entradas = Articulo_Movimiento::query()
            ->with('articulo_movimiento_talles')
            ->where('cantidad', '>', 0)
            ->where('concepto', 'like', '%'.$marca.'%')
            ->get();
        foreach ($entradas as $entrada) {
            foreach ($entrada->articulo_movimiento_talles as $talle) {
                if ((int) $talle->talle_id === $talleId) {
                    $devuelto += abs((float) $talle->cantidad);
                }
            }
        }

        return max(0.0, $salio - $devuelto);
    }

    private static function entradaPorConsumo(
        Articulo_Movimiento $mov,
        int $ventaNcId,
        string $fechaYmd,
        float $cantidad,
        int $talleId,
        float $precio
    ): bool {
        $payload = PedidoPickingFerliSupport::payloadReversoConsumoPicking($mov, $ventaNcId, $fechaYmd);
        if ($payload === null) {
            return false;
        }
        $payload['cantidad'] = $cantidad;
        $payload['concepto'] = PedidoPickingFerliSupport::conceptoDevolucionNcPicking((int) $mov->id)
            .' / NC '.$ventaNcId;

        $reverso = Articulo_Movimiento::query()->create($payload);
        Articulo_Movimiento_Talle::query()->create([
            'articulo_movimiento_id' => $reverso->id,
            'pedido_combinacion_talle_id' => null,
            'talle_id' => $talleId,
            'cantidad' => $cantidad,
            'precio' => $precio,
        ]);

        return true;
    }
}
