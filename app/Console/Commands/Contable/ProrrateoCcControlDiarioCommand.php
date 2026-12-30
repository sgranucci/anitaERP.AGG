<?php

namespace App\Console\Commands\Contable;

use App\Services\Contable\ProrrateoCcControlDiarioService;
use App\Support\Contable\ProrrateoCcColapsadoSupport;
use Illuminate\Console\Command;

class ProrrateoCcControlDiarioCommand extends Command
{
    protected $signature = 'contable:control-prorrateo-cc
                            {--desde= : Desde Y-m-d inclusive (default: lookback config)}
                            {--hasta= : Hasta Y-m-d inclusive (default: hoy)}
                            {--pendientes= : Días hacia atrás para revalidar casos abiertos}
                            {--sin-mail : No envía correo}';

    protected $description = 'Control diario: prorrateo de centros de costo grabado en un solo centro (facturas e I/E). Solo lectura.';

    public function handle(ProrrateoCcControlDiarioService $service): int
    {
        if (! config('contable.prorrateo_cc_control.habilitada', true)) {
            $this->warn('Control deshabilitado (contable.prorrateo_cc_control.habilitada).');

            return self::SUCCESS;
        }

        ini_set('memory_limit', '1024M');
        ini_set('max_execution_time', '300');

        $desde = trim((string) ($this->option('desde') ?? ''));
        $hasta = trim((string) ($this->option('hasta') ?? ''));
        $pendientes = trim((string) ($this->option('pendientes') ?? ''));
        $enviarMail = ! (bool) $this->option('sin-mail');

        $this->line(sprintf(
            'Prorrateo CC · %s → %s%s',
            $desde !== '' ? $desde : 'lookback',
            $hasta !== '' ? $hasta : 'hoy',
            $enviarMail ? '' : ' · sin mail',
        ));

        try {
            $informe = $service->ejecutar(
                $desde !== '' ? $desde : null,
                $hasta !== '' ? $hasta : null,
                $enviarMail,
                $pendientes !== '' ? max(0, (int) $pendientes) : null,
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $porTipo = $informe['por_tipo'] ?? [];
        $this->table(
            ['Concepto', 'Cantidad'],
            [
                ['Casos abiertos', (string) ($informe['total'] ?? 0)],
                ['Nuevos', (string) ($informe['nuevos'] ?? 0)],
                ['Siguen', (string) ($informe['siguen'] ?? 0)],
                ['Resueltos', (string) ($informe['resueltos'] ?? 0)],
                ['Pisado', (string) ($porTipo[ProrrateoCcColapsadoSupport::TIPO_PISADO] ?? 0)],
                ['Colapsado', (string) ($porTipo[ProrrateoCcColapsadoSupport::TIPO_COLAPSADO] ?? 0)],
                ['Histórico', (string) ($porTipo[ProrrateoCcColapsadoSupport::TIPO_HISTORICO] ?? 0)],
                ['Aviso', (string) ($porTipo[ProrrateoCcColapsadoSupport::TIPO_AVISO] ?? 0)],
            ],
        );

        foreach (array_slice($informe['casos'] ?? [], 0, 40) as $fila) {
            $this->warn(sprintf(
                '%s %s | %s | %s | CC %s | %s renglones | %s',
                (string) ($fila['fecha'] ?? ''),
                (string) ($fila['etiqueta'] ?? ''),
                (string) ($fila['tipo'] ?? ''),
                (string) ($fila['cuenta'] ?? ''),
                (string) ($fila['centro'] ?? ''),
                (string) ($fila['renglones'] ?? 0),
                (string) ($fila['proveedor'] ?? ''),
            ));
        }

        if (! empty($informe['mail_enviado'])) {
            $this->info('Correo enviado a '.$informe['mail_destino']);
        } elseif (! empty($informe['mail_error'])) {
            $this->error('Fallo al enviar correo: '.$informe['mail_error']);
        }

        return ($informe['requiere_alerta'] ?? false) ? self::FAILURE : self::SUCCESS;
    }
}
