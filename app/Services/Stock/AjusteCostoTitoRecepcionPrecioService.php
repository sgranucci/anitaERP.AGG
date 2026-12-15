<?php

declare(strict_types=1);

namespace App\Services\Stock;

use App\Models\Stock\Recepcion_Proveedor;
use App\Models\Stock\Recepcion_Proveedor_Articulo;
use App\Support\Stock\ArticuloPrecioPromedioCompraSupport;
use App\Support\Stock\ArticuloPrecioUltimaCompraSupport;
use App\Support\Stock\RecepcionProveedorAnitaImportSupport;
use App\Support\Stock\RecepcionProveedorEstados;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Actualiza precio unitario de líneas COM (ERP + Anita recepmov) para ajuste de costo TITO.
 */
final class AjusteCostoTitoRecepcionPrecioService
{
    public function __construct(
        private readonly RecepcionProveedorAnitaBridgeService $anitaBridge,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarComCandidatas(int $empresaId, int $articuloId, int $limite = 12): array
    {
        if ($empresaId <= 0 || $articuloId <= 0) {
            return [];
        }

        $columnas = [
            'rpa.id as linea_id',
            'rpa.orden',
            'rpa.cantidad',
            'rpa.precio',
            'rpa.moneda_id',
            'rpa.cotizacion',
            'rp.id as recepcion_id',
            'rp.fecha',
            'rp.numerorecepcion',
            'a.sku',
            'rp.anita_tipo',
            'rp.anita_letra',
            'rp.anita_sucursal',
            'rp.anita_nro',
        ];

        $filas = DB::table('recepcion_proveedor_articulo as rpa')
            ->join('recepcion_proveedor as rp', 'rp.id', '=', 'rpa.recepcion_proveedor_id')
            ->join('articulo as a', 'a.id', '=', 'rpa.articulo_id')
            ->where('rp.empresa_id', $empresaId)
            ->where('rpa.articulo_id', $articuloId)
            ->where('rp.estado', RecepcionProveedorEstados::CONFIRMADA)
            ->where('rp.tipo', Recepcion_Proveedor::TIPO_RECEPCION)
            ->where('rpa.cantidad', '>', 0)
            ->where('rpa.precio', '>', 0)
            ->orderByDesc('rp.fecha')
            ->orderByDesc('rp.id')
            ->limit(max(1, $limite))
            ->get($columnas);

        $detalles = [];
        foreach ($filas as $fila) {
            $detalles[] = [
                'precio' => (float) $fila->precio,
                'moneda_id' => isset($fila->moneda_id) ? (int) $fila->moneda_id : null,
                'cotizacion' => isset($fila->cotizacion) ? (float) $fila->cotizacion : null,
                'fecha' => $fila->fecha ? (string) $fila->fecha : null,
                'numerorecepcion' => (int) ($fila->numerorecepcion ?? 0),
                'sku' => trim((string) ($fila->sku ?? '')),
                'anita_tipo' => trim((string) ($fila->anita_tipo ?? 'COM')) ?: 'COM',
                'anita_letra' => trim((string) ($fila->anita_letra ?? 'X')) ?: 'X',
                'anita_sucursal' => (int) ($fila->anita_sucursal ?? 0),
                'anita_nro' => (int) ($fila->anita_nro ?? 0),
                'linea_id' => (int) $fila->linea_id,
                'recepcion_id' => (int) $fila->recepcion_id,
                'orden' => (int) ($fila->orden ?? 0),
                'cantidad' => (float) $fila->cantidad,
            ];
        }

        $recepmovPorClave = $this->cargarRecepmov($detalles);
        $out = [];
        foreach ($detalles as $fila) {
            $conv = $this->convertirAPesos($fila, $recepmovPorClave);
            $precioPesos = (float) $conv['precio'];
            $cantidad = (float) $fila['cantidad'];
            $out[] = [
                'linea_id' => (int) $fila['linea_id'],
                'recepcion_id' => (int) $fila['recepcion_id'],
                'orden' => (int) $fila['orden'],
                'com' => (int) $fila['numerorecepcion'],
                'fecha' => $fila['fecha'],
                'sku' => $fila['sku'],
                'cantidad' => $cantidad,
                'precio' => (float) $fila['precio'],
                'moneda_id' => $fila['moneda_id'],
                'moneda' => $conv['moneda'],
                'cotizacion' => $conv['cotizacion'],
                'fuente' => $conv['fuente'],
                'precio_unitario_pesos' => $precioPesos,
                'importe_pesos' => round($precioPesos * $cantidad, 2),
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{linea_id: int, importe_ajuste: float}>  $partes
     * @return list<array<string, mixed>>
     */
    public function calcularNuevosPrecios(array $partes, string $sentido = 'baja'): array
    {
        $sentido = strtolower(trim($sentido)) === 'alta' ? 'alta' : 'baja';
        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($p) => (int) ($p['linea_id'] ?? 0),
            $partes
        ), static fn ($id) => $id > 0)));
        if ($ids === []) {
            throw new RuntimeException('Seleccione al menos una COM.');
        }

        $lineas = Recepcion_Proveedor_Articulo::query()
            ->with(['recepcion_proveedores', 'articulos:id,sku'])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $detalles = [];
        foreach ($ids as $id) {
            $lin = $lineas->get($id);
            if (! $lin instanceof Recepcion_Proveedor_Articulo) {
                throw new RuntimeException('Línea COM id '.$id.' no encontrada.');
            }
            $rp = $lin->recepcion_proveedores;
            if (! $rp instanceof Recepcion_Proveedor) {
                throw new RuntimeException('Recepción no encontrada para línea '.$id.'.');
            }
            $detalles[$id] = [
                'precio' => (float) $lin->precio,
                'moneda_id' => (int) ($lin->moneda_id ?? 0) ?: null,
                'cotizacion' => (float) ($lin->cotizacion ?? 1) ?: 1.0,
                'fecha' => $rp->fecha ? (string) $rp->fecha : null,
                'numerorecepcion' => (int) ($rp->numerorecepcion ?? 0),
                'sku' => trim((string) (optional($lin->articulos)->sku ?? '')),
                'anita_tipo' => trim((string) ($rp->anita_tipo ?? 'COM')) ?: 'COM',
                'anita_letra' => trim((string) ($rp->anita_letra ?? 'X')) ?: 'X',
                'anita_sucursal' => (int) ($rp->anita_sucursal ?? 0),
                'anita_nro' => (int) ($rp->anita_nro ?? 0),
                'cantidad' => (float) $lin->cantidad,
                'orden' => (int) ($lin->orden ?? 0),
                'recepcion_id' => (int) $rp->id,
                'linea' => $lin,
                'recepcion' => $rp,
            ];
        }

        $recepmovPorClave = $this->cargarRecepmov(array_values($detalles));
        $out = [];
        foreach ($partes as $parte) {
            $id = (int) ($parte['linea_id'] ?? 0);
            $importeAjuste = round(abs((float) ($parte['importe_ajuste'] ?? 0)), 2);
            if ($id <= 0 || $importeAjuste < 0.005) {
                continue;
            }
            $fila = $detalles[$id] ?? null;
            if ($fila === null) {
                throw new RuntimeException('Línea COM id '.$id.' no válida.');
            }
            $conv = $this->convertirAPesos($fila, $recepmovPorClave);
            $precioPesosAntes = (float) $conv['precio'];
            $cantidad = (float) $fila['cantidad'];
            if ($cantidad <= 0 || $precioPesosAntes <= 0) {
                throw new RuntimeException('COM '.$fila['numerorecepcion'].' sin cantidad/precio válidos.');
            }
            $importeAntes = round($precioPesosAntes * $cantidad, 2);
            $importeDespues = $sentido === 'baja'
                ? round($importeAntes - $importeAjuste, 2)
                : round($importeAntes + $importeAjuste, 2);
            if ($importeDespues <= 0) {
                throw new RuntimeException(
                    'El ajuste deja importe ≤ 0 en COM '.$fila['numerorecepcion'].'.'
                );
            }
            $precioPesosDespues = round($importeDespues / $cantidad, 6);
            $cotizacion = (float) ($conv['cotizacion'] ?? 1) ?: 1.0;
            $monedaId = (int) ($fila['moneda_id'] ?? 0);
            $precioMonedaDespues = $monedaId > 1
                ? round($precioPesosDespues / $cotizacion, 6)
                : $precioPesosDespues;

            $out[] = [
                'linea_id' => $id,
                'recepcion_id' => (int) $fila['recepcion_id'],
                'orden' => (int) $fila['orden'],
                'com' => (int) $fila['numerorecepcion'],
                'fecha' => $fila['fecha'],
                'sku' => $fila['sku'],
                'cantidad' => $cantidad,
                'importe_ajuste' => $importeAjuste,
                'precio_antes' => (float) $fila['precio'],
                'precio_despues' => $precioMonedaDespues,
                'precio_unitario_pesos_antes' => $precioPesosAntes,
                'precio_unitario_pesos_despues' => $precioPesosDespues,
                'importe_pesos_antes' => $importeAntes,
                'importe_pesos_despues' => $importeDespues,
                'moneda_id' => $monedaId > 0 ? $monedaId : null,
                'moneda' => $conv['moneda'],
                'cotizacion' => $cotizacion,
                'fuente' => $conv['fuente'],
                'linea' => $fila['linea'],
                'recepcion' => $fila['recepcion'],
            ];
        }

        if ($out === []) {
            throw new RuntimeException('No hay partes de ajuste válidas.');
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $calculados  salida de calcularNuevosPrecios
     */
    public function aplicarPrecios(array $calculados): void
    {
        foreach ($calculados as $fila) {
            /** @var Recepcion_Proveedor_Articulo $linea */
            $linea = $fila['linea'];
            /** @var Recepcion_Proveedor $recepcion */
            $recepcion = $fila['recepcion'];
            $precioNuevo = (float) $fila['precio_despues'];
            $orden = (int) $fila['orden'];
            $sku = (string) ($fila['sku'] ?? '');

            $linea->precio = $precioNuevo;
            $linea->save();

            if ($orden > 0) {
                $this->anitaBridge->actualizarPrecioRecepmovLinea($recepcion, $orden, $precioNuevo, $sku !== '' ? $sku : null);
            }
        }
    }

    /**
     * Restaura precio monedario en líneas COM (anulación).
     *
     * @param  list<array{linea_id: int, precio: float}>  $filas
     */
    public function restaurarPreciosLineas(array $filas): void
    {
        foreach ($filas as $fila) {
            $lineaId = (int) ($fila['linea_id'] ?? 0);
            $precio = (float) ($fila['precio'] ?? 0);
            if ($lineaId <= 0 || $precio <= 0) {
                continue;
            }
            $linea = Recepcion_Proveedor_Articulo::query()
                ->with(['recepcion_proveedores', 'articulos:id,sku'])
                ->find($lineaId);
            if (! $linea instanceof Recepcion_Proveedor_Articulo) {
                throw new RuntimeException('Línea COM id '.$lineaId.' no encontrada al restaurar.');
            }
            $recepcion = $linea->recepcion_proveedores;
            if (! $recepcion instanceof Recepcion_Proveedor) {
                throw new RuntimeException('Recepción no encontrada al restaurar línea '.$lineaId.'.');
            }
            $linea->precio = $precio;
            $linea->save();

            $orden = (int) ($linea->orden ?? 0);
            $sku = trim((string) (optional($linea->articulos)->sku ?? ''));
            if ($orden > 0) {
                $this->anitaBridge->actualizarPrecioRecepmovLinea(
                    $recepcion,
                    $orden,
                    $precio,
                    $sku !== '' ? $sku : null
                );
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $detalles
     * @return array<string, list<object>>
     */
    private function cargarRecepmov(array $detalles): array
    {
        $claves = [];
        foreach ($detalles as $fila) {
            $sucursal = (int) ($fila['anita_sucursal'] ?? 0);
            $nro = (int) ($fila['anita_nro'] ?? 0);
            if ($sucursal <= 0 || $nro <= 0) {
                continue;
            }
            $tipo = trim((string) ($fila['anita_tipo'] ?? 'COM')) ?: 'COM';
            $letra = trim((string) ($fila['anita_letra'] ?? 'X')) ?: 'X';
            $clave = $tipo.'|'.$letra.'|'.$sucursal.'|'.$nro;
            $claves[$clave] = [
                'tipo' => $tipo,
                'letra' => $letra,
                'sucursal' => $sucursal,
                'nro' => $nro,
            ];
        }

        $out = [];
        foreach ($claves as $clave => $dato) {
            try {
                $out[$clave] = RecepcionProveedorAnitaImportSupport::listarRecepmov(
                    $dato['tipo'],
                    $dato['letra'],
                    $dato['sucursal'],
                    $dato['nro']
                );
            } catch (\Throwable) {
                $out[$clave] = [];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $fila
     * @param  array<string, list<object>>  $recepmovPorClave
     * @return array{precio: float, moneda: string, cotizacion: float|null, fuente: string}
     */
    private function convertirAPesos(array $fila, array $recepmovPorClave): array
    {
        $sucursal = (int) ($fila['anita_sucursal'] ?? 0);
        $nro = (int) ($fila['anita_nro'] ?? 0);
        $sku = trim((string) ($fila['sku'] ?? ''));
        if ($sucursal > 0 && $nro > 0 && $sku !== '') {
            $tipo = trim((string) ($fila['anita_tipo'] ?? 'COM')) ?: 'COM';
            $letra = trim((string) ($fila['anita_letra'] ?? 'X')) ?: 'X';
            $clave = $tipo.'|'.$letra.'|'.$sucursal.'|'.$nro;
            if (isset($recepmovPorClave[$clave])) {
                $lin = RecepcionProveedorAnitaImportSupport::lineaRecepmovPorSku($recepmovPorClave[$clave], $sku);
                if ($lin !== null) {
                    $monedaId = RecepcionProveedorAnitaImportSupport::monedaIdDesdeCodigoAnita($lin->recv_cod_mon ?? 1);
                    $cotizacion = (float) ($lin->recv_cotizacion ?? 1) ?: 1.0;
                    $precio = ArticuloPrecioUltimaCompraSupport::precioUnitarioMonedaLocal(
                        (float) ($lin->recv_precio ?? 0),
                        $monedaId,
                        $cotizacion
                    );
                    if ($precio > 0) {
                        return [
                            'precio' => $precio,
                            'moneda' => $this->abreviaturaMoneda($monedaId),
                            'cotizacion' => $cotizacion,
                            'fuente' => ArticuloPrecioPromedioCompraSupport::FUENTE_RECEPMOV,
                        ];
                    }
                }
            }
        }

        $monedaId = isset($fila['moneda_id']) ? (int) $fila['moneda_id'] : 0;
        $cotizacion = isset($fila['cotizacion']) ? (float) $fila['cotizacion'] : 1.0;
        $precio = ArticuloPrecioUltimaCompraSupport::precioUnitarioMonedaLocal(
            (float) ($fila['precio'] ?? 0),
            $monedaId > 0 ? $monedaId : null,
            $cotizacion
        );

        return [
            'precio' => $precio,
            'moneda' => $this->abreviaturaMoneda($monedaId),
            'cotizacion' => $cotizacion > 0 ? $cotizacion : null,
            'fuente' => ArticuloPrecioPromedioCompraSupport::FUENTE_ERP,
        ];
    }

    private function abreviaturaMoneda(int $monedaId): string
    {
        static $map = null;
        if ($map === null) {
            $map = DB::table('moneda')->pluck('abreviatura', 'id')->all();
        }
        $abr = trim((string) ($map[$monedaId] ?? ''));

        return $abr !== '' ? $abr : (string) $monedaId;
    }
}
