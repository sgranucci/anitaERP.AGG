<?php

declare(strict_types=1);

namespace App\Console\Commands\Ops;

use App\Mail\Ops\OpsDigestDiarioMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envía por mail el digest ya generado en storage/logs/ops/{fecha}/.
 * La generación (root) la hace scripts/ops-digest-diario.sh; este comando solo mail.
 */
class EnviarOpsDigestDiarioCommand extends Command
{
    protected $signature = 'ops:enviar-digest-diario
        {--fecha= : YYYY-MM-DD (default: ayer)}
        {--hoy : Usar la fecha de hoy}
        {--mail : Enviar correo (sin este flag solo muestra el resumen)}';

    protected $description = 'Envía por mail el digest diario de ops (tráfico / slow queries / Laravel)';

    public function handle(): int
    {
        if (! (bool) config('ops_digest.habilitado', true)) {
            $this->warn('ops_digest.habilitado=false — no envía.');

            return self::SUCCESS;
        }

        $fecha = $this->resolverFecha();
        $dir = storage_path('logs/ops/'.$fecha);
        $resumenPath = $dir.'/resumen.txt';
        if (! is_file($resumenPath)) {
            $this->error("No existe {$resumenPath}. Correr antes scripts/ops-digest-diario.sh.");

            return self::FAILURE;
        }

        $resumen = (string) file_get_contents($resumenPath);
        $slowPath = $dir.'/slow-queries.txt';
        $slow = is_file($slowPath) ? (string) file_get_contents($slowPath) : '';
        // No adjuntar slow enorme: tope ~40 KB en el mail.
        if (strlen($slow) > 40_000) {
            $slow = substr($slow, 0, 40_000)."\n… (truncado)\n";
        }

        $this->line($resumen);

        if (! $this->option('mail')) {
            $this->comment('Sin --mail: no se envió correo.');

            return self::SUCCESS;
        }

        $raw = trim((string) config('ops_digest.email', ''));
        $destinos = array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $raw) ?: [])));
        if ($destinos === []) {
            $this->warn('Sin destinatario (OPS_DIGEST_EMAIL / QUEUE_VERIFICACION_PICO_EMAIL).');

            return self::FAILURE;
        }

        $payload = [
            'fecha' => $fecha,
            'resumen' => $resumen,
            'slow' => $slow,
            'empresa' => (string) config('app.empresa', ''),
        ];

        try {
            Mail::to($destinos)->send(new OpsDigestDiarioMail($payload));
            $this->info('Mail enviado a: '.implode(', ', $destinos));
        } catch (Throwable $e) {
            $this->error('Fallo mail: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function resolverFecha(): string
    {
        if ($this->option('hoy')) {
            return now()->toDateString();
        }
        $fecha = trim((string) $this->option('fecha'));
        if ($fecha !== '') {
            return $fecha;
        }

        return now()->subDay()->toDateString();
    }
}
