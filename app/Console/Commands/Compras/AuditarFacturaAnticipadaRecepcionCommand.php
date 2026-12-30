<?php

declare(strict_types=1);

namespace App\Console\Commands\Compras;

use App\Services\Compras\ProveedorFacturaAnticipadaRecepcionAuditorService;
use Illuminate\Console\Command;

class AuditarFacturaAnticipadaRecepcionCommand extends Command
{
    protected $signature = 'compras:auditar-factura-anticipada-recepcion
                            {--empresa= : Solo esta empresa_id}
                            {--sin-mail : No envía correo}
                            {--dry-run : No envía correo ni guarda la base del día}';

    protected $description = 'Auditor factura anticipada vs recepción en cuenta de anticipos';

    public function handle(ProveedorFacturaAnticipadaRecepcionAuditorService $service): int
    {
        if (! config('compras.factura_anticipada_recepcion_auditor.habilitada', true)) {
            $this->warn('Auditor deshabilitado (compras.factura_anticipada_recepcion_auditor.habilitada).');

            return self::SUCCESS;
        }

        $empresaOpt = trim((string) ($this->option('empresa') ?? ''));
        $empresaId = $empresaOpt !== '' ? (int) $empresaOpt : null;
        $dryRun = (bool) $this->option('dry-run');
        $enviarMail = ! $dryRun && ! (bool) $this->option('sin-mail');

        $this->line(sprintf(
            'Auditor factura anticipada vs recepción · empresas %s%s',
            $empresaId !== null && $empresaId > 0
                ? (string) $empresaId
                : implode(',', (array) config('compras.factura_anticipada_recepcion_auditor.empresas', [1, 2, 3])),
            $dryRun ? ' · simulación' : ($enviarMail ? '' : ' · sin mail'),
        ));

        try {
            $salida = $service->ejecutar($enviarMail, $empresaId, ! $dryRun);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($salida['empresas'] ?? [] as $emp) {
            $this->table(
                ['Empresa', 'Órdenes', 'Nuevos', 'Ya informados', 'Sin aplicar', 'Diff cotiz.', 'Pendientes', 'Exceso', 'Mail'],
                [[
                    (string) ($emp['empresa_nombre'] ?? $emp['empresa_id'] ?? ''),
                    (string) ($emp['ordenes_total'] ?? 0),
                    (string) ($emp['desvios_nuevos_total'] ?? 0),
                    (string) ($emp['desvios_informados_total'] ?? 0),
                    (string) ($emp['sin_aplicar_total'] ?? 0),
                    (string) ($emp['diff_cotizacion_total'] ?? 0),
                    (string) ($emp['pendientes_total'] ?? 0),
                    number_format((float) ($emp['exceso_recepcion'] ?? 0), 2, ',', '.'),
                    ! empty($emp['mail_enviado'])
                        ? ('OK '.$emp['mail_destino'])
                        : (string) ($emp['mail_error'] ?? 'omitido'),
                ]],
            );

            foreach (array_slice($emp['desvios'] ?? [], 0, 15) as $fila) {
                $this->warn(sprintf(
                    'NUEVO OC %s | factura %s | recepción %s | exceso %s',
                    (string) ($fila['numeroordencompra'] ?? $fila['ordencompra_id'] ?? '?'),
                    number_format((float) ($fila['factura'] ?? 0), 2, ',', '.'),
                    number_format((float) ($fila['recepcion'] ?? 0), 2, ',', '.'),
                    number_format((float) ($fila['exceso_recepcion'] ?? 0), 2, ',', '.'),
                ));
            }
            if (! empty($emp['sin_aplicar_error'])) {
                $this->error((string) $emp['sin_aplicar_error']);
            }
            foreach ($emp['sin_aplicar'] ?? [] as $fila) {
                $this->warn(sprintf(
                    'SIN APLICAR OC %s | %s | COM %s | %s %s | cuenta %s | %s',
                    $fila['numeroordencompra'],
                    $fila['proveedor'],
                    implode(', ', $fila['coms']),
                    $fila['moneda'],
                    number_format((float) $fila['sin_aplicar'], 2, ',', '.'),
                    $fila['cuenta_codigo'],
                    $fila['motivo'],
                ));
            }
            foreach (array_slice($emp['desvios_informados'] ?? [], 0, 15) as $fila) {
                $this->line(sprintf(
                    '  (ya informada) OC %s | exceso %s',
                    (string) ($fila['numeroordencompra'] ?? $fila['ordencompra_id'] ?? '?'),
                    number_format((float) ($fila['exceso_recepcion'] ?? 0), 2, ',', '.'),
                ));
            }
            foreach (array_slice($emp['diff_cotizacion'] ?? [], 0, 10) as $fila) {
                $this->line(sprintf(
                    '  (cotiz.) OC %s | ME fact %s / rec %s | pesos exceso %s',
                    (string) ($fila['numeroordencompra'] ?? $fila['ordencompra_id'] ?? '?'),
                    number_format((float) ($fila['factura_me'] ?? 0), 2, ',', '.'),
                    number_format((float) ($fila['recepcion_me'] ?? 0), 2, ',', '.'),
                    number_format((float) ($fila['exceso_pesos'] ?? 0), 2, ',', '.'),
                ));
            }
        }

        return ! empty($salida['requiere_alerta']) ? self::FAILURE : self::SUCCESS;
    }
}
