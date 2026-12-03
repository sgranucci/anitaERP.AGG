<?php

namespace App\Console\Commands\Ventas;

use App\Services\Ventas\PedidoImpresionAltaControlService;
use Illuminate\Console\Command;

class ControlImpresionPedidosAltaCommand extends Command
{
    protected $signature = 'ventas:control-impresion-pedidos-alta
                            {--dry-run : Lista pendientes sin reimprimir ni enviar mail}
                            {--sin-mail : No envía mail (sí reimprime salvo --dry-run)}
                            {--sin-reimprimir : Solo alerta por mail, no reimprime}';

    protected $description = 'El Bierzo: detecta altas sin impresión OK, reimprime en la impresora del usuario que cargó y alerta si falla.';

    public function handle(PedidoImpresionAltaControlService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $reimprimir = ! $dryRun && ! (bool) $this->option('sin-reimprimir');
        $enviarMail = ! $dryRun && ! (bool) $this->option('sin-mail');

        $this->line('Control impresión pedidos alta'
            .($dryRun ? ' | MODO SIMULACIÓN' : '')
            .($reimprimir ? ' | reimprime' : ' | sin reimprimir')
            .($enviarMail ? ' | mail' : ' | sin mail'));

        try {
            $informe = $service->ejecutar($reimprimir, $enviarMail, $dryRun);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! empty($informe['omitido'])) {
            $this->warn((string) ($informe['motivo'] ?? 'Omitido.'));

            return self::SUCCESS;
        }

        $this->table(
            ['Concepto', 'Valor'],
            [
                ['Desde', (string) ($informe['desde'] ?? '')],
                ['Hasta', (string) ($informe['hasta'] ?? '')],
                ['Pendientes', (string) ($informe['cantidad'] ?? 0)],
                ['Reimpresos OK', (string) ($informe['reimpresos_ok'] ?? 0)],
                ['Reimpresos FAIL', (string) ($informe['reimpresos_fail'] ?? 0)],
                ['Destinos', implode(', ', $informe['destinos'] ?? []) ?: '—'],
            ]
        );

        foreach ($informe['pedidos'] ?? [] as $p) {
            $estado = '';
            if ($p['reimpresion_ok'] === true) {
                $estado = 'OK';
            } elseif ($p['reimpresion_ok'] === false) {
                $estado = 'FAIL';
            }
            $this->line(sprintf(
                '  %s | %s | %s | %s%s%s',
                $p['created_at'] ?? '',
                $p['codigo'] ?? '',
                $p['usuario'] ?? '',
                $p['cliente'] ?? '',
                $estado !== '' ? ' | '.$estado : '',
                ! empty($p['reimpresion_mensaje']) ? ' | '.$p['reimpresion_mensaje'] : ''
            ));
        }

        if ($dryRun) {
            $this->warn('Dry-run: no se reimprimió ni se envió correo.');

            return self::SUCCESS;
        }

        if (! empty($informe['mail_enviado'])) {
            $this->info('Alerta enviada a '.$informe['mail_destino']);
        } elseif (! empty($informe['mail_error'])) {
            $this->error('Fallo al enviar: '.$informe['mail_error']);

            return self::FAILURE;
        } elseif ((int) ($informe['cantidad'] ?? 0) === 0) {
            $this->info('Sin pendientes.');
        } elseif ((int) ($informe['reimpresos_fail'] ?? 0) === 0 && $reimprimir) {
            $this->info('Todos reimpresos OK; no se envía mail.');
        }

        return self::SUCCESS;
    }
}
