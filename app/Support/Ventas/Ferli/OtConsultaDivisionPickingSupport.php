<?php

namespace App\Support\Ventas\Ferli;

use App\Models\Ventas\Ordentrabajo;
use App\Models\Ventas\Pedido_Combinacion;
use App\Support\Stock\ReporteStockOtSituacionSupport;
use App\Support\Ventas\PedidoPickingFerliSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * En la consulta de la OT, separa los pares que siguen en stock
 * de los que un picking ya se llevó.
 */
final class OtConsultaDivisionPickingSupport
{
    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    public static function dividir(array $filas, int $ordentrabajoId, string $codigoOt): array
    {
        if ($filas === [] || $ordentrabajoId <= 0 || ! PedidoPickingFerliSupport::habilitado()) {
            return $filas;
        }

        $tomados = self::paresTomadosPorPicking($filas, $ordentrabajoId, trim($codigoOt));
        if ($tomados === []) {
            foreach ($filas as &$filaPropiaSinPicking) {
                self::anotarFilaPropia($filaPropiaSinPicking);
            }
            unset($filaPropiaSinPicking);

            return $filas;
        }

        $lineas = Pedido_Combinacion::query()
            ->with([
                'pedidos.clientes.tipossuspensioncliente',
                'articulos',
                'combinaciones',
                'pickingCabecera',
                'pedido_combinacion_talles.talles',
            ])
            ->whereIn('id', array_keys($tomados))
            ->get()
            ->keyBy('id');

        $indices = array_keys($filas);
        usort($indices, static function (int $a, int $b) use ($filas): int {
            $aStock = ReporteStockOtSituacionSupport::esClienteStock($filas[$a]['cliente_id'] ?? 0) ? 0 : 1;
            $bStock = ReporteStockOtSituacionSupport::esClienteStock($filas[$b]['cliente_id'] ?? 0) ? 0 : 1;

            return $aStock <=> $bStock;
        });

        $extras = [];
        foreach ($tomados as $pedidoCombinacionId => $info) {
            $linea = $lineas->get($pedidoCombinacionId);
            if (! $linea) {
                continue;
            }

            $resto = $info['talles'];
            foreach ($indices as $idx) {
                if (self::sumaCurva($resto) <= 0.0001) {
                    break;
                }
                if ((int) ($filas[$idx]['articulo_id'] ?? 0) !== (int) $linea->articulo_id) {
                    continue;
                }
                if ((int) ($filas[$idx]['combinacion_id'] ?? 0) !== (int) $linea->combinacion_id) {
                    continue;
                }
                self::descontarDeFila($filas[$idx], $resto);
            }

            $extras[] = self::filaPicking($linea, $info, $ordentrabajoId, trim($codigoOt));
        }

        foreach ($filas as &$fila) {
            unset($fila['medidas_saldo']);
            self::anotarFilaPropia($fila);
        }
        unset($fila);

        return array_merge($filas, $extras);
    }

    /**
     * Etiquetas de empaque partidas como la consulta de la OT.
     *
     * Solo parte cuando hay picking pendiente de empaquetar/facturar.
     * Si el picking ya facturó (u otra OT destino ya tiene tarea Facturada),
     * no se reimprimen esas etiquetas: vacío = curva original de la línea de la OT.
     *
     * @return list<array{
     *     pedido_combinacion_id: int,
     *     pedido: string,
     *     cliente: string,
     *     nombretiposuspensioncliente: string,
     *     articulo: string,
     *     sku: string,
     *     combinacion: string,
     *     medidas: list<array{nombretalle: string, cantidad: float}>,
     *     pares: float,
     *     nota: string,
     *     observacion: string
     * }>
     */
    public static function ticketsEmpaque(int $ordentrabajoId, int $pedidoCombinacionId): array
    {
        if ($ordentrabajoId <= 0 || $pedidoCombinacionId <= 0 || ! PedidoPickingFerliSupport::habilitado()) {
            return [];
        }

        $ordentrabajo = Ordentrabajo::query()->find($ordentrabajoId);
        if (! $ordentrabajo) {
            return [];
        }

        $filas = self::filasDeOrdentrabajo($ordentrabajo);
        if ($filas === []) {
            return [];
        }

        $divididas = self::dividir($filas, $ordentrabajoId, (string) $ordentrabajo->codigo);

        $origen = null;
        foreach ($divididas as $fila) {
            if (! empty($fila['es_picking'])) {
                continue;
            }
            if ((int) ($fila['id'] ?? 0) === $pedidoCombinacionId) {
                $origen = $fila;
                break;
            }
        }

        if ($origen === null || ! array_key_exists('medidas_restantes', $origen)) {
            return [];
        }

        $articuloId = (int) ($origen['articulo_id'] ?? 0);
        $combinacionId = (int) ($origen['combinacion_id'] ?? 0);
        $pendientes = [];

        foreach ($divididas as $fila) {
            if (empty($fila['es_picking'])) {
                continue;
            }
            if ((int) ($fila['articulo_id'] ?? 0) !== $articuloId) {
                continue;
            }
            if ((int) ($fila['combinacion_id'] ?? 0) !== $combinacionId) {
                continue;
            }
            if (self::pickingTicketYaFacturado($fila)) {
                continue;
            }
            $ticket = self::ticketDesdeFila($fila, $fila['medidas'] ?? []);
            if ($ticket !== null) {
                $pendientes[] = $ticket;
            }
        }

        // Sin picking pendiente: no partir. El empaque imprime la curva original (ej. 24 del pedido STOCK).
        if ($pendientes === []) {
            return [];
        }

        $tickets = [];
        $resto = self::ticketDesdeFila($origen, $origen['medidas_restantes'] ?? []);
        if ($resto !== null) {
            $tickets[] = $resto;
        }

        return array_merge($tickets, $pendientes);
    }

    /**
     * Picking ya facturado o con OT destino ya cerrada por facturación: no reimprimir en empaque.
     *
     * @param  array<string, mixed>  $fila
     */
    private static function pickingTicketYaFacturado(array $fila): bool
    {
        if (($fila['picking_facturado'] ?? PedidoPickingFerliSupport::NO_MARCADO) === PedidoPickingFerliSupport::FACTURADO) {
            return true;
        }

        $otIds = array_values(array_unique(array_filter(array_map(
            'intval',
            is_array($fila['ot_destino_ids'] ?? null) ? $fila['ot_destino_ids'] : []
        ))));
        if ($otIds === []) {
            return false;
        }

        $tareaFacturada = (int) config('consprod.TAREA_FACTURADA');
        if ($tareaFacturada <= 0) {
            return false;
        }

        return DB::table('ordentrabajo_tarea')
            ->whereIn('ordentrabajo_id', $otIds)
            ->where('tarea_id', $tareaFacturada)
            ->exists();
    }

    /**
     * Neto todavía afuera de stock, por línea de pedido que no es de esta OT.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return array<int, array{
     *     total: float,
     *     talles: array<int, float>,
     *     meta: array{
     *         fechas: list<string>,
     *         lote: string,
     *         movimiento_ids: list<int>,
     *         ot_destino_ids: list<int>
     *     }
     * }>
     */
    private static function paresTomadosPorPicking(array $filas, int $ordentrabajoId, string $codigoOt): array
    {
        $propios = [];
        foreach ($filas as $fila) {
            $id = (int) ($fila['id'] ?? 0);
            if ($id > 0) {
                $propios[$id] = $id;
            }
        }

        $query = DB::table('articulo_movimiento as am')
            ->join('articulo_movimiento_talle as amt', 'amt.articulo_movimiento_id', '=', 'am.id')
            ->where('am.pedido_combinacion_id', '>', 0)
            ->where(function ($q) use ($ordentrabajoId, $codigoOt) {
                $q->where('am.ordentrabajo_id', $ordentrabajoId);
                if ($codigoOt !== '' && $codigoOt !== '0') {
                    $q->orWhere('am.lote', $codigoOt);
                }
            })
            ->where(function ($q) {
                $q->where('am.concepto', PedidoPickingFerliSupport::CONCEPTO_CONSUMO_OT)
                    ->orWhere('am.concepto', 'like', PedidoPickingFerliSupport::CONCEPTO_DEVOLUCION_PICKING_PREFIJO.'%')
                    ->orWhere('am.concepto', 'like', PedidoPickingFerliSupport::CONCEPTO_DEVOLUCION_NC_PICKING_PREFIJO.'%');
            });

        if ($propios !== []) {
            $query->whereNotIn('am.pedido_combinacion_id', array_values($propios));
        }

        $neto = [];
        $metaPorPc = [];
        foreach ($query->get([
            'am.id',
            'am.fecha',
            'am.lote',
            'am.concepto',
            'am.ordentrabajo_id',
            'am.pedido_combinacion_id',
            'amt.talle_id',
            'amt.cantidad',
        ]) as $row) {
            $pcId = (int) $row->pedido_combinacion_id;
            $talleId = (int) $row->talle_id;
            if ($pcId <= 0 || $talleId <= 0) {
                continue;
            }
            $neto[$pcId][$talleId] = (float) ($neto[$pcId][$talleId] ?? 0) + (float) $row->cantidad;

            if (! isset($metaPorPc[$pcId])) {
                $metaPorPc[$pcId] = [
                    'fechas' => [],
                    'lote' => '',
                    'movimiento_ids' => [],
                    'ot_destino_ids' => [],
                ];
            }
            $concepto = trim((string) ($row->concepto ?? ''));
            if ($concepto === PedidoPickingFerliSupport::CONCEPTO_CONSUMO_OT) {
                $amId = (int) $row->id;
                if ($amId > 0 && ! in_array($amId, $metaPorPc[$pcId]['movimiento_ids'], true)) {
                    $metaPorPc[$pcId]['movimiento_ids'][] = $amId;
                }
                $fecha = substr((string) ($row->fecha ?? ''), 0, 10);
                if ($fecha !== '' && ! in_array($fecha, $metaPorPc[$pcId]['fechas'], true)) {
                    $metaPorPc[$pcId]['fechas'][] = $fecha;
                }
                $lote = trim((string) ($row->lote ?? ''));
                if ($lote !== '' && $metaPorPc[$pcId]['lote'] === '') {
                    $metaPorPc[$pcId]['lote'] = $lote;
                }
                $otDestino = (int) ($row->ordentrabajo_id ?? 0);
                if ($otDestino > 0 && $otDestino !== $ordentrabajoId
                    && ! in_array($otDestino, $metaPorPc[$pcId]['ot_destino_ids'], true)) {
                    $metaPorPc[$pcId]['ot_destino_ids'][] = $otDestino;
                }
            }
        }

        $codigosOtDestino = [];
        $otIds = [];
        foreach ($metaPorPc as $meta) {
            foreach ($meta['ot_destino_ids'] as $otId) {
                $otIds[(int) $otId] = (int) $otId;
            }
        }
        if ($otIds !== []) {
            $codigosOtDestino = DB::table('ordentrabajo')
                ->whereIn('id', array_values($otIds))
                ->pluck('codigo', 'id')
                ->map(static fn ($codigo) => (string) $codigo)
                ->all();
        }

        $tomados = [];
        foreach ($neto as $pcId => $talles) {
            $curva = [];
            $total = 0.0;
            foreach ($talles as $talleId => $cantidad) {
                if ($cantidad >= -0.0001) {
                    continue;
                }
                $abs = abs((float) $cantidad);
                $curva[(int) $talleId] = $abs;
                $total += $abs;
            }
            if ($total > 0.0001) {
                $meta = $metaPorPc[(int) $pcId] ?? [
                    'fechas' => [],
                    'lote' => '',
                    'movimiento_ids' => [],
                    'ot_destino_ids' => [],
                ];
                $meta['ot_destino_codigos'] = [];
                foreach ($meta['ot_destino_ids'] as $otId) {
                    $meta['ot_destino_codigos'][] = (string) ($codigosOtDestino[$otId] ?? $otId);
                }
                sort($meta['fechas']);
                sort($meta['movimiento_ids']);
                $tomados[(int) $pcId] = [
                    'total' => $total,
                    'talles' => $curva,
                    'meta' => $meta,
                ];
            }
        }

        return $tomados;
    }

    /**
     * @param  array<string, mixed>  $fila
     * @param  array<int, float>  $resto
     */
    private static function descontarDeFila(array &$fila, array &$resto): void
    {
        if (! isset($fila['medidas_saldo']) || ! is_array($fila['medidas_saldo'])) {
            $fila['medidas_saldo'] = is_array($fila['medidas'] ?? null) ? $fila['medidas'] : [];
            $fila['pares_fabricacion'] = (float) ($fila['pares'] ?? 0);
        }

        $restante = 0.0;
        $desconto = false;
        foreach ($fila['medidas_saldo'] as &$medida) {
            $talleId = (int) ($medida['talle'] ?? 0);
            $hay = (float) ($medida['cantidad'] ?? 0);
            $quiere = (float) ($resto[$talleId] ?? 0);
            $toma = min($hay, max(0.0, $quiere));
            if ($toma > 0.0001) {
                $resto[$talleId] = $quiere - $toma;
                $medida['cantidad'] = $hay - $toma;
                $desconto = true;
            }
            $restante += (float) $medida['cantidad'];
        }
        unset($medida);

        if (! $desconto) {
            return;
        }

        $restantes = [];
        foreach ($fila['medidas_saldo'] as $medida) {
            if ((float) ($medida['cantidad'] ?? 0) > 0.0001) {
                $restantes[] = $medida;
            }
        }
        $fila['medidas_restantes'] = $restantes;
        $fila['pares'] = $restante;
        $fabricacion = (float) ($fila['pares_fabricacion'] ?? $restante);
        $tomados = max(0.0, $fabricacion - $restante);
        if ($tomados > 0.0001) {
            $fila['pares_titulo'] = 'Quedan '.self::fmtPares($restante)
                .' en stock (fabricó '.self::fmtPares($fabricacion)
                .'; separados '.self::fmtPares($tomados).')';
        } else {
            $fila['pares_titulo'] = 'Quedan en stock';
        }
    }

    /**
     * @param  array<string, mixed>  $fila
     */
    private static function anotarFilaPropia(array &$fila): void
    {
        if (! empty($fila['es_picking'])) {
            return;
        }

        $fila['origen_tipo'] = 'ot';
        $fila['origen_etiqueta'] = 'De esta OT';
        $fabricacion = (float) ($fila['pares_fabricacion'] ?? $fila['pares'] ?? 0);
        $restante = (float) ($fila['pares'] ?? 0);
        if (isset($fila['pares_fabricacion']) && abs($fabricacion - $restante) > 0.0001) {
            $fila['origen_detalle'] = 'Línea de la OT. Fabricó '.self::fmtPares($fabricacion)
                .' · quedan '.self::fmtPares($restante).' en stock.';
        } else {
            $fila['origen_detalle'] = 'Línea propia de esta orden de trabajo.';
        }
    }

    /**
     * @param  array{
     *     total: float,
     *     talles: array<int, float>,
     *     meta?: array<string, mixed>
     * }  $info
     * @return array<string, mixed>
     */
    private static function filaPicking(
        Pedido_Combinacion $linea,
        array $info,
        int $ordentrabajoOrigenId,
        string $codigoOtOrigen
    ): array {
        $cliente = $linea->pedidos?->clientes;
        $nombres = [];
        $precios = [];
        foreach ($linea->pedido_combinacion_talles as $pct) {
            $talleId = (int) $pct->talle_id;
            $nombres[$talleId] = (string) ($pct->talles?->nombre ?? '');
            $precios[$talleId] = $pct->precio;
        }

        $medidas = [];
        foreach ($info['talles'] as $talleId => $cantidad) {
            if ($cantidad <= 0.0001) {
                continue;
            }
            $medidas[] = [
                'talle' => (int) $talleId,
                'nombretalle' => $nombres[(int) $talleId] ?? '',
                'cantidad' => $cantidad,
                'precio' => $precios[(int) $talleId] ?? 0,
            ];
        }

        $codigoPicking = (int) ($linea->pickingCabecera?->codigo ?? 0);
        $pickingId = (int) ($linea->picking_id ?? $linea->pickingCabecera?->id ?? 0);
        $pickingActivo = ($linea->picking ?? PedidoPickingFerliSupport::NO_MARCADO)
            === PedidoPickingFerliSupport::MARCADO
            && $pickingId > 0;

        $meta = is_array($info['meta'] ?? null) ? $info['meta'] : [];
        $lote = trim((string) ($meta['lote'] ?? $codigoOtOrigen));
        if ($lote === '') {
            $lote = $codigoOtOrigen;
        }
        $fechas = array_values(array_filter(
            array_map('strval', $meta['fechas'] ?? []),
            static fn (string $f): bool => $f !== ''
        ));
        $movimientoIds = array_values(array_map('intval', $meta['movimiento_ids'] ?? []));
        $otDestinoIds = array_values(array_map('intval', $meta['ot_destino_ids'] ?? []));
        $otDestinoCodigos = array_values(array_map('strval', $meta['ot_destino_codigos'] ?? []));

        $fechasTxt = array_map(static function (string $fecha): string {
            try {
                return Carbon::parse($fecha)->format('d/m/Y');
            } catch (\Throwable $e) {
                return $fecha;
            }
        }, $fechas);

        $partes = [];
        $partes[] = 'Separó stock del lote '.($lote !== '' ? $lote : (string) $ordentrabajoOrigenId);
        if ($fechasTxt !== []) {
            $partes[] = 'el '.implode(', ', $fechasTxt);
        }
        if ($otDestinoCodigos !== []) {
            $partes[] = 'hacia OT '.implode(', ', $otDestinoCodigos);
        }
        if ($codigoPicking > 0) {
            $partes[] = $pickingActivo
                ? 'picking #'.$codigoPicking
                : 'picking #'.$codigoPicking.' (ya desmarcado en el pedido)';
        } elseif (! $pickingActivo) {
            $partes[] = 'picking ya desmarcado en el pedido';
        }
        if ($movimientoIds !== []) {
            $partes[] = 'mov. '.implode(', ', $movimientoIds);
        }

        $origenDetalle = implode(' · ', $partes).'.';
        $paresTitulo = $codigoPicking > 0
            ? 'Separado por picking #'.$codigoPicking
            : 'Separado de stock de esta OT';

        return [
            'id' => (int) $linea->id,
            'codigo' => $linea->pedido_id,
            'pedidocombinacion_id' => (int) $linea->id,
            'descuentopie' => $linea->pedidos?->descuento ?? 0,
            'cliente' => $cliente?->nombre ?? '',
            'cliente_id' => $cliente?->id ?? '',
            'estadocliente' => $cliente?->estado ?? '',
            'tiposuspensioncliente_id' => $cliente?->tiposuspension_id ?? '',
            'nombretiposuspensioncliente' => $cliente?->tipossuspensioncliente?->nombre ?? '',
            'politica_comercial' => [],
            'articulo' => $linea->articulos?->descripcion ?? '',
            'sku' => $linea->articulos?->sku ?? '',
            'articulo_id' => (int) ($linea->articulos?->id ?? $linea->articulo_id),
            'modulo_id' => $linea->modulo_id,
            'pares' => (float) $info['total'],
            'combinacion_id' => (int) $linea->combinacion_id,
            'nombre_combinacion' => $linea->combinaciones?->nombre ?? '',
            'medidas' => $medidas,
            'es_picking' => true,
            'origen_tipo' => 'picking_stock',
            'origen_etiqueta' => 'Separado de stock',
            'origen_detalle' => $origenDetalle,
            'picking_id' => $pickingId,
            'picking_codigo' => $codigoPicking,
            'picking_activo' => $pickingActivo,
            'picking_facturado' => (string) ($linea->picking_facturado ?? PedidoPickingFerliSupport::NO_MARCADO),
            'consumo_lote' => $lote,
            'consumo_fechas' => $fechas,
            'consumo_movimiento_ids' => $movimientoIds,
            'ot_destino_ids' => $otDestinoIds,
            'ot_destino_codigos' => $otDestinoCodigos,
            'pares_titulo' => $paresTitulo,
            'observacion' => (string) ($linea->observacion ?? ''),
        ];
    }

    private static function fmtPares(float $pares): string
    {
        return number_format($pares, 0, ',', '.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function filasDeOrdentrabajo(Ordentrabajo $ordentrabajo): array
    {
        $data = [];
        foreach ($ordentrabajo->ordentrabajoCombinacionTallesVigentes() as $ot) {
            $pct = $ot->pedido_combinacion_talles;
            $item = $pct->pedidos_combinacion;
            $medidas = [
                'talle' => $pct->talle_id,
                'nombretalle' => $pct->talles?->nombre ?? '',
                'cantidad' => $pct->cantidad,
                'precio' => $pct->precio,
            ];

            $idItem = (int) $item->id;
            $indice = null;
            foreach ($data as $ii => $fila) {
                if ((int) $fila['id'] === $idItem) {
                    $indice = $ii;
                    break;
                }
            }

            if ($indice === null) {
                $data[] = [
                    'id' => $idItem,
                    'codigo' => $item->pedido_id,
                    'cliente' => $ot->clientes?->nombre ?? '',
                    'cliente_id' => $ot->clientes?->id ?? '',
                    'nombretiposuspensioncliente' => $ot->clientes?->tipossuspensioncliente?->nombre ?? '',
                    'articulo' => $item->articulos?->descripcion ?? '',
                    'sku' => $item->articulos?->sku ?? '',
                    'articulo_id' => (int) ($item->articulos?->id ?? $item->articulo_id),
                    'pares' => $item->cantidad,
                    'combinacion_id' => (int) $item->combinacion_id,
                    'nombre_combinacion' => $item->combinaciones?->nombre ?? '',
                    'medidas' => [$medidas],
                    'observacion' => (string) ($item->observacion ?? ''),
                ];
            } else {
                $data[$indice]['medidas'][] = $medidas;
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $fila
     * @param  list<array<string, mixed>>  $medidas
     * @return array<string, mixed>|null
     */
    private static function ticketDesdeFila(array $fila, array $medidas): ?array
    {
        $medidasTicket = [];
        $pares = 0.0;
        foreach ($medidas as $medida) {
            $cantidad = (float) ($medida['cantidad'] ?? 0);
            if ($cantidad <= 0.0001) {
                continue;
            }
            $pares += $cantidad;
            $medidasTicket[] = [
                'nombretalle' => (string) ($medida['nombretalle'] ?? ''),
                'cantidad' => $cantidad,
            ];
        }

        if ($pares <= 0.0001 || $medidasTicket === []) {
            return null;
        }

        usort($medidasTicket, static function (array $a, array $b): int {
            return strnatcmp($a['nombretalle'], $b['nombretalle']);
        });

        return [
            'pedido_combinacion_id' => (int) ($fila['id'] ?? 0),
            'pedido' => (string) ($fila['codigo'] ?? ''),
            'cliente' => (string) ($fila['cliente'] ?? ''),
            'nombretiposuspensioncliente' => (string) ($fila['nombretiposuspensioncliente'] ?? ''),
            'articulo' => (string) ($fila['articulo'] ?? ''),
            'sku' => (string) ($fila['sku'] ?? ''),
            'combinacion' => (string) ($fila['nombre_combinacion'] ?? ''),
            'medidas' => $medidasTicket,
            'pares' => $pares,
            'nota' => (string) ($fila['pares_titulo'] ?? ''),
            'observacion' => (string) ($fila['observacion'] ?? ''),
        ];
    }

    /**
     * @param  array<int, float>  $curva
     */
    private static function sumaCurva(array $curva): float
    {
        $total = 0.0;
        foreach ($curva as $cantidad) {
            if ($cantidad > 0) {
                $total += (float) $cantidad;
            }
        }

        return $total;
    }
}
