<?php

namespace App\Console\Commands;

use App\Services\Sueldos\ConceptoPapoReclasificarService;
use App\Services\Sueldos\LiquidacionCalculadorService;
use App\Services\Sueldos\LiquidacionReclasificarDetalleService;
use App\Models\Sueldos\Liquidacion_Sueldos;
use Illuminate\Console\Command;

/**
 * Reclasifica conceptos según infohab del cliente y realinea recibos ya grabados.
 */
class SueldosReclasificarConceptosInfohabCommand extends Command
{
    protected $signature = 'sueldos:reclasificar-conceptos-infohab
        {--dry-run : Solo informa (default si no se pasa --ejecutar)}
        {--ejecutar : Persiste conceptos, renglones y totales}
        {--realinear-recibos : Recalcula tipo/columna/totales de recibos ya grabados}
        {--recalcular= : Id de corrida editable a recalcular con el motor (después de persistir conceptos)}';

    protected $description = 'Reclasifica conceptos de sueldos según infohab Anita y, opcionalmente, realinea recibos (dry-run por defecto).';

    public function handle(
        ConceptoPapoReclasificarService $conceptos,
        LiquidacionReclasificarDetalleService $recibos,
        LiquidacionCalculadorService $calculador
    ): int {
        $ejecutar = (bool) $this->option('ejecutar');
        $dryRun = ! $ejecutar || (bool) $this->option('dry-run');
        $realinear = (bool) $this->option('realinear-recibos');
        $recalcularId = (int) $this->option('recalcular');

        $this->info($dryRun ? 'Modo análisis (no graba).' : 'Modo ejecución: persistirá cambios.');

        $r = $conceptos->reclasificarDesdeAnita($dryRun);
        if ($r['errores'] !== []) {
            foreach ($r['errores'] as $err) {
                $this->error($err);
            }

            return self::FAILURE;
        }

        $this->line('infohab: '.json_encode($r['rangos']));
        $this->line('Anita haberes leídos: '.$r['leidos_anita']);
        $this->line('Conceptos a actualizar: '.$r['actualizados']
            .' · → retención '.$r['a_retencion']
            .' · → asignación '.$r['a_asignacion']
            .' · → contribución '.$r['a_contribucion']
            .' · → informativo '.$r['a_informativo']
            .' · va_recibo '.$r['va_recibo_corregidos']);

        $muestra = array_slice($r['cambios'], 0, 25);
        foreach ($muestra as $c) {
            $this->line(sprintf(
                '  %4d  %-18s → %-18s  %s',
                $c['codigo'],
                $c['tipo_antes'],
                $c['tipo_despues'],
                $c['descripcion']
            ));
        }
        if (count($r['cambios']) > 25) {
            $this->line('  … '.(count($r['cambios']) - 25).' más');
        }

        if ($realinear) {
            $tipos = null;
            if ($dryRun) {
                $tipos = $conceptos->mapaTiposPropuestos();
            }
            $ali = $recibos->realinear($tipos, $dryRun);
            $this->newLine();
            $this->line('Recibos: renglones a realinear '.$ali['renglones_cambiados']
                .' · recibos con totales distintos '.$ali['recibos_cambiados']);
            foreach ($ali['liquidaciones'] as $liq) {
                if ((int) $liq['recibos_cambiados'] === 0 && (int) $liq['renglones_cambiados'] === 0) {
                    continue;
                }
                $this->line(sprintf(
                    '  Liq %d %s [%s%s] norem %s → %s · dto %s → %s · neto %s → %s',
                    $liq['id'],
                    $liq['descripcion'],
                    $liq['estado'],
                    $liq['simulacion'] ? ', simulación' : '',
                    number_format((float) $liq['norem_antes'], 2, ',', '.'),
                    number_format((float) $liq['norem_despues'], 2, ',', '.'),
                    number_format((float) $liq['desc_antes'], 2, ',', '.'),
                    number_format((float) $liq['desc_despues'], 2, ',', '.'),
                    number_format((float) $liq['neto_antes'], 2, ',', '.'),
                    number_format((float) $liq['neto_despues'], 2, ',', '.')
                ));
                foreach ($liq['ejemplos'] as $ej) {
                    $this->line(sprintf(
                        '    legajo %d %s  norem %s → %s  dto %s → %s  neto %s → %s',
                        $ej['legajo'],
                        $ej['nombre'],
                        number_format((float) $ej['norem_antes'], 2, ',', '.'),
                        number_format((float) $ej['norem_despues'], 2, ',', '.'),
                        number_format((float) $ej['desc_antes'], 2, ',', '.'),
                        number_format((float) $ej['desc_despues'], 2, ',', '.'),
                        number_format((float) $ej['neto_antes'], 2, ',', '.'),
                        number_format((float) $ej['neto_despues'], 2, ',', '.')
                    ));
                }
            }
        }

        if ($recalcularId > 0) {
            $liq = Liquidacion_Sueldos::query()->find($recalcularId);
            if (! $liq) {
                $this->error('No existe la liquidación '.$recalcularId);

                return self::FAILURE;
            }
            if (! $liq->esEditable()) {
                $this->error('La corrida '.$recalcularId.' está '.$liq->estado.' y no se recalcula.');

                return self::FAILURE;
            }
            if ($dryRun) {
                $this->warn('Dry-run: no se recalcula la corrida '.$recalcularId.' con el motor. Pedí --ejecutar --recalcular='.$recalcularId.' después de persistir conceptos.');
            } else {
                $this->info('Recalculando corrida '.$recalcularId.' con el motor…');
                $resumen = $calculador->calcular($liq->fresh());
                $this->line('Recibos: '.($resumen['recibos'] ?? 0)
                    .' · neto '.number_format((float) ($resumen['total_neto'] ?? 0), 2, ',', '.'));
            }
        }

        if ($dryRun) {
            $this->comment('Nada persistido. Para grabar: php artisan sueldos:reclasificar-conceptos-infohab --ejecutar --realinear-recibos');
        }

        return self::SUCCESS;
    }
}
