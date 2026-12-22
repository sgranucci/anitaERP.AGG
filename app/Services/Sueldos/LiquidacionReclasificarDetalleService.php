<?php

namespace App\Services\Sueldos;

use App\Models\Sueldos\Concepto_Sueldos;
use App\Models\Sueldos\Liquidacion_Detalle_Sueldos;
use App\Models\Sueldos\Liquidacion_Recibo_Sueldos;
use App\Models\Sueldos\Liquidacion_Sueldos;
use App\Support\Sueldos\ConceptoAnitaMapeo;
use App\Support\Sueldos\LiquidacionDetalleTotalesSupport;
use Illuminate\Support\Facades\DB;

/**
 * Alinea tipo/columna de renglones ya liquidados con el maestro de conceptos
 * y recalcula totales de recibo y cabecera. No vuelve a evaluar fórmulas.
 */
class LiquidacionReclasificarDetalleService
{
    /**
     * @param  array<int, string>|null  $tiposPorCodigo  si null, usa concepto_sueldos.tipo
     * @return array{
     *   dry_run: bool,
     *   liquidaciones: list<array<string, mixed>>,
     *   renglones_cambiados: int,
     *   recibos_cambiados: int
     * }
     */
    public function realinear(?array $tiposPorCodigo = null, bool $dryRun = true, ?int $liquidacionId = null): array
    {
        $tiposPorCodigo ??= Concepto_Sueldos::query()
            ->pluck('tipo', 'codigo')
            ->map(fn ($t) => (string) $t)
            ->all();

        $out = [
            'dry_run' => $dryRun,
            'liquidaciones' => [],
            'renglones_cambiados' => 0,
            'recibos_cambiados' => 0,
        ];

        $query = Liquidacion_Sueldos::query()->orderBy('id');
        if ($liquidacionId !== null && $liquidacionId > 0) {
            $query->where('id', $liquidacionId);
        }

        foreach ($query->get() as $liq) {
            $resumen = $this->realinearLiquidacion($liq, $tiposPorCodigo, $dryRun);
            $out['liquidaciones'][] = $resumen;
            $out['renglones_cambiados'] += $resumen['renglones_cambiados'];
            $out['recibos_cambiados'] += $resumen['recibos_cambiados'];
        }

        return $out;
    }

    /**
     * @param  array<int, string>  $tiposPorCodigo
     * @return array<string, mixed>
     */
    private function realinearLiquidacion(Liquidacion_Sueldos $liq, array $tiposPorCodigo, bool $dryRun): array
    {
        $recibos = Liquidacion_Recibo_Sueldos::query()
            ->where('liquidacion_id', $liq->id)
            ->orderBy('legajo')
            ->get();

        $renglonesCambiados = 0;
        $recibosCambiados = 0;
        $ejemplos = [];
        $netoAntes = 0.0;
        $netoDespues = 0.0;
        $descAntes = 0.0;
        $descDespues = 0.0;
        $noremAntes = 0.0;
        $noremDespues = 0.0;

        $aplicar = function () use (
            $liq, $recibos, $tiposPorCodigo, $dryRun,
            &$renglonesCambiados, &$recibosCambiados, &$ejemplos,
            &$netoAntes, &$netoDespues, &$descAntes, &$descDespues, &$noremAntes, &$noremDespues
        ) {
            foreach ($recibos as $recibo) {
                $detalles = Liquidacion_Detalle_Sueldos::query()
                    ->where('recibo_id', $recibo->id)
                    ->orderBy('nro_linea')
                    ->get();

                $lineas = [];
                foreach ($detalles as $det) {
                    $codigo = (int) $det->concepto_codigo;
                    $tipoNuevo = $tiposPorCodigo[$codigo] ?? (string) $det->tipo;
                    $columnaNueva = LiquidacionDetalleTotalesSupport::columnaParaTipo($tipoNuevo);
                    $remNuevo = $tipoNuevo === 'remunerativo';
                    $cambio = (string) $det->tipo !== $tipoNuevo
                        || (string) $det->columna !== $columnaNueva
                        || (bool) $det->remunerativo !== $remNuevo;
                    if ($cambio) {
                        $renglonesCambiados++;
                        if (! $dryRun) {
                            $det->tipo = $tipoNuevo;
                            $det->columna = $columnaNueva;
                            $det->remunerativo = $remNuevo;
                            $det->save();
                        }
                    }
                    $lineas[] = [
                        'codigo' => $codigo,
                        'tipo' => $tipoNuevo,
                        'importe' => (float) $det->importe,
                        'va_recibo' => (bool) $det->va_recibo,
                    ];
                }

                $tot = LiquidacionDetalleTotalesSupport::totalesRecibo($lineas);
                $redondeoNuevo = ConceptoAnitaMapeo::importeAjusteRedondeo($lineas);
                $netoAntes += (float) $recibo->neto_a_pagar;
                $netoDespues += (float) $tot['neto'];
                $descAntes += (float) $recibo->total_descuentos;
                $descDespues += (float) $tot['desc'];
                $noremAntes += (float) $recibo->total_no_remunerativo;
                $noremDespues += (float) $tot['norem'];

                $reciboCambia = abs((float) $recibo->total_remunerativo - $tot['rem']) > 0.009
                    || abs((float) $recibo->total_no_remunerativo - $tot['norem']) > 0.009
                    || abs((float) $recibo->total_descuentos - $tot['desc']) > 0.009
                    || abs((float) $recibo->neto_a_pagar - $tot['neto']) > 0.009
                    || abs((float) $recibo->total_bruto - $tot['bruto']) > 0.009
                    || abs((float) $recibo->redondeo - $redondeoNuevo) > 0.009;

                if ($reciboCambia) {
                    $recibosCambiados++;
                    if (count($ejemplos) < 8 && (float) $recibo->total_bruto > 0) {
                        $ejemplos[] = [
                            'legajo' => (int) $recibo->legajo,
                            'nombre' => (string) $recibo->apellido_nombre,
                            'norem_antes' => (float) $recibo->total_no_remunerativo,
                            'norem_despues' => $tot['norem'],
                            'desc_antes' => (float) $recibo->total_descuentos,
                            'desc_despues' => $tot['desc'],
                            'neto_antes' => (float) $recibo->neto_a_pagar,
                            'neto_despues' => $tot['neto'],
                        ];
                    }
                    if (! $dryRun) {
                        $recibo->total_remunerativo = $tot['rem'];
                        $recibo->total_no_remunerativo = $tot['norem'];
                        $recibo->total_bruto = $tot['bruto'];
                        $recibo->total_descuentos = $tot['desc'];
                        $recibo->total_aportes = $tot['aportes'];
                        $recibo->total_contribuciones = $tot['contrib'];
                        $recibo->total_asignaciones = $tot['asig'];
                        $recibo->neto = $tot['neto'];
                        $recibo->neto_a_pagar = $tot['neto'];
                        $recibo->redondeo = $redondeoNuevo;
                        $recibo->save();
                    }
                }
            }

            if (! $dryRun) {
                LiquidacionDetalleTotalesSupport::recalcularCabecera($liq->fresh());
            }
        };

        if ($dryRun) {
            $aplicar();
        } else {
            DB::transaction($aplicar);
        }

        return [
            'id' => (int) $liq->id,
            'numero' => (int) $liq->numero,
            'descripcion' => (string) $liq->descripcion,
            'estado' => (string) $liq->estado,
            'simulacion' => (bool) $liq->simulacion,
            'origen_obs' => (string) ($liq->observacion ?? ''),
            'renglones_cambiados' => $renglonesCambiados,
            'recibos_cambiados' => $recibosCambiados,
            'norem_antes' => round($noremAntes, 2),
            'norem_despues' => round($noremDespues, 2),
            'desc_antes' => round($descAntes, 2),
            'desc_despues' => round($descDespues, 2),
            'neto_antes' => round($netoAntes, 2),
            'neto_despues' => round($netoDespues, 2),
            'ejemplos' => $ejemplos,
        ];
    }
}
