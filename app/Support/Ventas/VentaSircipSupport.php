<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Ventas\Venta_Impuesto;
use App\Models\Ventas\Venta_Sircip;
use App\Support\Configuracion\Sircip\SircipComprobanteSupport;
use Illuminate\Support\Facades\DB;

/**
 * Persistencia del detalle SIRCIP de una venta recién grabada.
 *
 * Los registros los calcula ImpuestoService y viajan en el renglón «Total» de los conceptos
 * (clave sircip_registros). Se graban junto con los venta_impuesto del mismo comprobante.
 */
final class VentaSircipSupport
{
    /**
     * @param  array<int, array<string, mixed>>  $conceptosTotales
     */
    public static function grabar(int $ventaId, array $conceptosTotales): int
    {
        $registros = [];
        foreach ($conceptosTotales as $conc) {
            if (! empty($conc['sircip_registros']) && is_array($conc['sircip_registros'])) {
                $registros = $conc['sircip_registros'];
                break;
            }
        }
        if ($ventaId <= 0) {
            return 0;
        }
        if ($registros === []) {
            return self::grabarNotaCredito($ventaId);
        }
        // Idempotente: un comprobante no se graba dos veces.
        if (Venta_Sircip::query()->where('venta_id', $ventaId)->exists()) {
            return 0;
        }

        $grabados = 0;
        foreach ($registros as $r) {
            $impuestoId = null;
            if ((float) ($r['importe'] ?? 0) != 0.0) {
                $impuestoId = Venta_Impuesto::query()
                    ->where('venta_id', $ventaId)
                    ->where('concepto', (string) ($r['concepto'] ?? ''))
                    ->where('provincia_id', (int) ($r['provincia_id'] ?? 0))
                    ->value('id');
            }
            Venta_Sircip::query()->create([
                'venta_id' => $ventaId,
                'venta_impuesto_id' => $impuestoId,
                'jurisdiccion' => (int) $r['jurisdiccion'],
                'tipo_registro' => (int) $r['tipo_registro'],
                'periodo_padron' => $r['periodo_padron'] ?? null,
                'crc' => $r['crc'] ?? null,
                'alicuota_letra' => $r['alicuota_letra'] ?? null,
                'alicuota' => (float) $r['alicuota'],
                'base' => (float) $r['base'],
                'importe' => (float) $r['importe'],
                'comprobante_original' => null,
            ]);
            $grabados++;
        }

        return $grabados;
    }
    /**
     * Nota de crédito sobre una factura que ya declaró SIRCIP: guarda la devolución con los datos
     * del registro original (tipo, CRC, letra, período) y la referencia al comprobante original
     * (campo 15 de la DJ). Los montos quedan positivos; la DDJJ los niega según el parámetro.
     * Solo corre si la NC trajo renglones SIRCIP en venta_impuesto (anulación completa);
     * parcial / NCP no los generan. Si el original no tiene SIRCIP (anterior a la vigencia)
     * no graba nada: va por el aplicativo de la jurisdicción.
     */
    private static function grabarNotaCredito(int $ventaId): int
    {
        $venta = DB::table('venta')->where('id', $ventaId)->first(['id', 'venta_origen_id', 'codigo_afip']);
        if ($venta === null || (int) ($venta->venta_origen_id ?? 0) <= 0
            || ! SircipComprobanteSupport::esNotaCredito((int) $venta->codigo_afip)) {
            return 0;
        }
        if (Venta_Sircip::query()->where('venta_id', $ventaId)->exists()) {
            return 0;
        }

        $origenId = (int) $venta->venta_origen_id;
        $origenes = Venta_Sircip::query()
            ->where('venta_id', $origenId)
            ->whereIn('tipo_registro', [1, 4, 5])
            ->where('importe', '>', 0)
            ->get();
        if ($origenes->isEmpty()) {
            return 0;
        }

        $origenVenta = DB::table('venta as v')
            ->join('puntoventa as pv', 'pv.id', '=', 'v.puntoventa_id')
            ->where('v.id', $origenId)
            ->first(['v.codigo_afip', 'v.numerocomprobante', 'pv.codigo as pv_codigo']);
        $referencia = $origenVenta !== null
            ? SircipComprobanteSupport::referenciaOriginal((int) $origenVenta->codigo_afip, (string) $origenVenta->pv_codigo, $origenVenta->numerocomprobante)
            : null;

        $grabados = 0;
        foreach ($origenes as $o) {
            $filaOrigen = $o->venta_impuesto_id !== null
                ? Venta_Impuesto::query()->find((int) $o->venta_impuesto_id, ['id', 'concepto', 'provincia_id'])
                : null;
            if ($filaOrigen === null) {
                continue;
            }
            $filaNc = Venta_Impuesto::query()
                ->where('venta_id', $ventaId)
                ->where('concepto', $filaOrigen->concepto)
                ->where('provincia_id', $filaOrigen->provincia_id)
                ->first(['id', 'baseimponible', 'importe']);
            if ($filaNc === null || abs((float) $filaNc->importe) < 0.005) {
                continue;
            }
            Venta_Sircip::query()->create([
                'venta_id' => $ventaId,
                'venta_impuesto_id' => (int) $filaNc->id,
                'jurisdiccion' => (int) $o->jurisdiccion,
                'tipo_registro' => (int) $o->tipo_registro,
                'periodo_padron' => $o->periodo_padron,
                'crc' => $o->crc,
                'alicuota_letra' => $o->alicuota_letra,
                'alicuota' => (float) $o->alicuota,
                'base' => round(abs((float) $filaNc->baseimponible), 2),
                'importe' => round(abs((float) $filaNc->importe), 2),
                'comprobante_original' => $referencia,
            ]);
            $grabados++;
        }

        return $grabados;
    }
}
