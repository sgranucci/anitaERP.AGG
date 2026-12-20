<?php

namespace App\Console\Commands;

use App\ApiAnita;
use App\Services\Ventas\Gastronomia\GastronomiaAnitaAuditoriaDiariaService;
use App\Support\Caja\RendicionGastronomiaAuditoriaEmpresasSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GastronomiaAuditoriaAnitaDiaria extends Command
{
    protected $signature = 'gastronomia:auditoria-anita-diaria
                            {--fecha= : Fecha de jornada Y-m-d (default: ayer)}
                            {--empresa= : Override empresa_id}
                            {--dry-run : Audita y simula replicación, sin escribir ni enviar mail}
                            {--sin-mail : No envía correo aunque haya alertas}';

    protected $description = 'Audita ventas gastronomía, estacionamiento y vending de la jornada anterior, replica faltantes en Anita y alerta por mail';

    public function handle(GastronomiaAnitaAuditoriaDiariaService $service): int
    {
        if (EntornoEmpresaSupport::esFerli()) {
            $this->info('Ferli no opera gastronomía; auditoría Anita omitida.');

            return self::SUCCESS;
        }

        if (! config('gastronomia.auditoria_anita_diaria.habilitada', true)) {
            $this->warn('Auditoría Anita diaria deshabilitada (gastronomia.auditoria_anita_diaria.habilitada).');

            return self::SUCCESS;
        }

        $fechaOpt = trim((string) ($this->option('fecha') ?? ''));
        $fecha = $fechaOpt !== '' ? $fechaOpt : Carbon::yesterday()->toDateString();
        $empresaOverride = $this->option('empresa') !== null ? (int) $this->option('empresa') : null;
        $empresas = RendicionGastronomiaAuditoriaEmpresasSupport::empresasVentasAnitaDiaria($empresaOverride);
        $dryRun = (bool) $this->option('dry-run');
        $enviarMail = ! (bool) $this->option('sin-mail');

        $this->line('Bridge: '.ApiAnita::urlBridge());
        $this->line(sprintf(
            'Jornada %s | empresas: %s | gastro + estacionamiento + vending%s%s',
            $fecha,
            implode(', ', $empresas),
            $dryRun ? ' | MODO SIMULACIÓN' : '',
            $enviarMail ? '' : ' | sin mail',
        ));

        $hayProblemas = false;

        foreach ($empresas as $empresaId) {
            $this->newLine();
            $this->info('Empresa '.$empresaId);

            try {
                $informe = $service->ejecutar($fecha, $dryRun, $enviarMail, $empresaId);
            } catch (\Throwable $e) {
                $this->error($e->getMessage());
                $hayProblemas = true;

                continue;
            }

            if (! empty($informe['omitida'])) {
                $this->comment((string) ($informe['motivo'] ?? 'Auditoría omitida.'));

                continue;
            }

            foreach (['gastro' => 'Gastronomía', 'estacionamiento' => 'Estacionamiento', 'vending' => 'Vending'] as $clave => $etiqueta) {
                $bloque = $informe[$clave] ?? [];
                if (! empty($bloque['omitida'])) {
                    continue;
                }
                $pre = $bloque['pre']['resumen_global'] ?? [];
                $post = $bloque['post']['resumen_global'] ?? [];
                $rep = $bloque['replicacion'] ?? [];

                if ((int) ($pre['ventas_erp'] ?? 0) === 0 && (int) ($post['ventas_erp'] ?? 0) === 0) {
                    continue;
                }

                $this->comment($etiqueta);
                $this->table(
                    ['Concepto', 'Antes', 'Después'],
                    [
                        ['Rendiciones ERP', (string) ($pre['ventas_erp'] ?? 0), (string) ($post['ventas_erp'] ?? 0)],
                        ['Sin cabecera Anita', (string) ($pre['conteo']['solo_erp'] ?? 0), (string) ($post['conteo']['solo_erp'] ?? 0)],
                        ['Diferencia importes', (string) ($pre['conteo']['diferencia'] ?? 0), (string) ($post['conteo']['diferencia'] ?? 0)],
                        [$clave === 'vending' ? 'Reparadas' : 'Replicadas', '—', (string) ($rep['replicadas'] ?? 0)],
                        ['Delta total ERP−Anita', (string) ($pre['delta_totales']['total'] ?? 0), (string) ($post['delta_totales']['total'] ?? 0)],
                    ],
                );

                if ((int) ($post['conteo']['solo_erp'] ?? 0) > 0
                    || (int) ($post['conteo']['diferencia'] ?? 0) > 0
                    || ($rep['errores'] ?? []) !== []) {
                    $hayProblemas = true;
                }
            }

            if (! empty($informe['mail_enviado'])) {
                $this->info('Correo enviado a '.$informe['mail_destino']);
            } elseif (! empty($informe['mail_error'])) {
                $this->error('Fallo al enviar correo: '.$informe['mail_error']);
            } elseif ($informe['requiere_alerta'] ?? false) {
                $this->comment('Alerta detectada; revise mail o ejecute sin --sin-mail.');
            } else {
                $this->info('Sin alertas para empresa '.$empresaId.'.');
            }
        }

        return $hayProblemas ? self::FAILURE : self::SUCCESS;
    }
}
