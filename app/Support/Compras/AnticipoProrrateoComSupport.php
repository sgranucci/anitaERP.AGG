<?php

namespace App\Support\Compras;

use App\Models\Compras\Ordencompra;
use App\Models\Stock\Recepcion_Proveedor;
use App\Services\Compras\ComprobanteProveedorRecepcionesSupport;
use App\Support\Stock\RecepcionProveedorOcPendienteSupport;
use Illuminate\Support\Facades\DB;

/**
 * Anticipo que le toca a cada COM de una OC anticipada con entregas parciales.
 *
 * Con % de anticipo entre 0 y 100, cada COM cancela su importe × %; la que completa
 * la OC toma el saldo que quede. Lo usan el asiento de la COM y los controles de la
 * factura: si cada uno calcula por su lado, la provisión no coincide con lo que se
 * factura (OC 225925: el anticipo entero se lo llevaron las primeras COM).
 *
 * Sin % cargado o con 100 % no se prorratea: se aplica el saldo hasta agotarlo.
 */
final class AnticipoProrrateoComSupport
{
    /**
     * % a prorratear, o null si la OC no se prorratea.
     */
    public static function pct(?Ordencompra $ordencompra): ?float
    {
        if (! ComprobanteProveedorFlujoOcComFacSupport::esOcAnticipada($ordencompra)) {
            return null;
        }

        $pct = ComprobanteProveedorAnticipoPctSupport::pctAnticipoOc($ordencompra);

        return $pct > 0.0001 && $pct < 99.9999 ? $pct : null;
    }

    /**
     * Máximo de anticipo que puede tomar una COM (después se limita al saldo).
     */
    public static function tope(float $importeCom, float $pct, bool $completaOc): float
    {
        $importeCom = max(0.0, $importeCom);

        return $completaOc
            ? round($importeCom, 2)
            : round($importeCom * $pct / 100.0, 2);
    }

    /**
     * Reparte el anticipo entre las COM, en el orden recibido.
     *
     * @param  list<array{id: int, importe: float, completa: bool}>  $coms
     * @return array<int, float> recepcion_id => anticipo aplicado
     */
    public static function distribuir(float $anticipo, float $pct, array $coms): array
    {
        $saldo = max(0.0, round($anticipo, 2));
        $out = [];
        foreach ($coms as $com) {
            $aplicado = min($saldo, self::tope((float) $com['importe'], $pct, (bool) $com['completa']));
            $out[(int) $com['id']] = round($aplicado, 2);
            $saldo = round($saldo - $aplicado, 2);
        }

        return $out;
    }

    /**
     * Anticipo aplicado a cada COM confirmada de la OC, en la moneda indicada.
     * Null si la OC no se prorratea.
     *
     * @return array<int, float>|null
     */
    public static function porRecepcion(
        int $ordencompraId,
        float $anticipo,
        int $monedaDestinoId,
        mixed $cotizacionDestino,
        mixed $fechaDestino = null,
    ): ?array {
        if ($ordencompraId <= 0) {
            return null;
        }
        $ordencompra = Ordencompra::query()->find($ordencompraId);
        $pct = self::pct($ordencompra);
        if ($pct === null) {
            return null;
        }

        $recepciones = Recepcion_Proveedor::query()
            ->where('ordencompra_id', $ordencompraId)
            ->where('tipo', Recepcion_Proveedor::TIPO_RECEPCION)
            ->where('estado', Recepcion_Proveedor::ESTADO_CONFIRMADA)
            ->orderBy('id')
            ->get();

        $recepciones = app(ComprobanteProveedorRecepcionesSupport::class)->enriquecerConImporteEnMonedaFactura(
            $recepciones,
            $monedaDestinoId,
            (float) $cotizacionDestino,
            $fechaDestino,
        );

        $coms = [];
        foreach ($recepciones as $recepcion) {
            $coms[] = [
                'id' => (int) $recepcion->id,
                'importe' => (float) ($recepcion->importe_provision_com_factura ?? 0),
                'completa' => self::completaOc($ordencompra, (int) $recepcion->id),
            ];
        }

        return self::distribuir($anticipo, $pct, $coms);
    }

    /**
     * ¿Con esta COM (y las anteriores) queda recibida toda la OC?
     *
     * Mira solo hasta esta COM para que recuadrar una vieja dé lo mismo que al confirmarla.
     * Por eso una línea cuenta como cerrada si la cerró una de estas COM, no por su estado actual.
     */
    public static function completaOc(Ordencompra $ordencompra, int $recepcionId): bool
    {
        if ($recepcionId <= 0) {
            return false;
        }

        $filas = DB::table('recepcion_proveedor_articulo as rpa')
            ->join('recepcion_proveedor as rp', 'rp.id', '=', 'rpa.recepcion_proveedor_id')
            ->where('rp.ordencompra_id', (int) $ordencompra->id)
            ->where(function ($q) use ($recepcionId) {
                $q->where('rp.id', $recepcionId)
                    ->orWhere(function ($previas) use ($recepcionId) {
                        $previas->where('rp.id', '<', $recepcionId)
                            ->where('rp.estado', Recepcion_Proveedor::ESTADO_CONFIRMADA);
                    });
            })
            ->whereNotNull('rpa.ordencompra_articulo_id')
            ->get([
                'rp.tipo',
                'rpa.ordencompra_articulo_id',
                'rpa.cantidad',
                'rpa.cantidad_rechazada',
                'rpa.fl_cerrar_linea_oc',
            ]);

        $recibidas = [];
        $cerradas = [];
        foreach ($filas as $fila) {
            $lineaId = (int) $fila->ordencompra_articulo_id;
            $cantidad = (float) $fila->cantidad + (float) ($fila->cantidad_rechazada ?? 0);
            $signo = $fila->tipo === Recepcion_Proveedor::TIPO_DEVOLUCION ? -1 : 1;
            $recibidas[$lineaId] = ($recibidas[$lineaId] ?? 0.0) + $signo * $cantidad;
            if ((bool) $fila->fl_cerrar_linea_oc) {
                $cerradas[$lineaId] = true;
            }
        }

        $ordencompra->loadMissing('ordencompra_articulos');
        if ($ordencompra->ordencompra_articulos->isEmpty()) {
            return false;
        }
        foreach ($ordencompra->ordencompra_articulos as $linea) {
            if (isset($cerradas[(int) $linea->id])) {
                continue;
            }
            $pendiente = RecepcionProveedorOcPendienteSupport::saldoPendienteLinea(
                (float) $linea->cantidad,
                max(0.0, (float) ($recibidas[(int) $linea->id] ?? 0)),
                (int) $ordencompra->empresa_id,
                (int) ($linea->centrocostodestino_id ?: $ordencompra->centrocosto_id),
            );
            if ($pendiente > 0.000001) {
                return false;
            }
        }

        return true;
    }
}
