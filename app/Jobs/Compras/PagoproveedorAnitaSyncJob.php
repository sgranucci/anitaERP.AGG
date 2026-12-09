<?php

declare(strict_types=1);

namespace App\Jobs\Compras;

use App\Models\Compras\Pagoproveedor;
use App\Services\Compras\PagoproveedorAnitaSyncBridgeService;
use App\Support\Compras\PagoproveedorAnitaBridgeGate;
use App\Support\Compras\PagoproveedorAnitaSyncEstado;
use App\Support\Compras\PagoproveedorAnitaSyncLock;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Graba pago / auxpag / tesmov / cuenta corriente y retenciones en Anita
 * fuera del request HTTP. El ERP responde antes; el worker toma este job.
 */
class PagoproveedorAnitaSyncJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Esperas por factura o lock + reintentos por error. */
    public int $tries;

    /** Solo los errores reales cuentan para dar el job por fallido. */
    public int $maxExceptions;

    /** @var list<int> */
    public array $backoff;

    public int $timeout;

    private int $esperaFacturaSegundos;

    public function __construct(
        public readonly int $pagoproveedorId,
        public readonly bool $reemplazar,
        public readonly int $marca,
    ) {
        $cfg = config('pagoproveedor.cola', []);
        $this->maxExceptions = max(1, (int) ($cfg['job_tries'] ?? 3));
        $this->tries = $this->maxExceptions + max(0, (int) ($cfg['espera_factura_reintentos'] ?? 20));
        $this->backoff = array_map('intval', (array) ($cfg['job_backoff_segundos'] ?? [60, 300, 900]));
        $this->timeout = max(60, (int) ($cfg['job_timeout'] ?? 300));
        $this->esperaFacturaSegundos = max(15, (int) ($cfg['espera_factura_segundos'] ?? 90));
        $this->afterCommit = true;
        $this->onQueue((string) ($cfg['nombre'] ?? 'default'));
    }

    public function handle(PagoproveedorAnitaSyncBridgeService $service): void
    {
        if (! PagoproveedorAnitaBridgeGate::escrituraHabilitada()) {
            return;
        }

        $lock = PagoproveedorAnitaSyncLock::lock($this->pagoproveedorId);
        if (! $lock->get()) {
            $this->release(15);

            return;
        }

        try {
            $this->procesar($service);
        } finally {
            $lock->release();
        }
    }

    private function procesar(PagoproveedorAnitaSyncBridgeService $service): void
    {
        Log::info('pagoproveedor.anita.cola.procesando', [
            'pagoproveedor_id' => $this->pagoproveedorId,
            'marca' => $this->marca,
            'reemplazar' => $this->reemplazar,
            'intento' => $this->attempts(),
        ]);

        $reemplazar = $this->reemplazar || $this->attempts() > 1;
        $resultado = $service->sincronizarId($this->pagoproveedorId, $reemplazar, $this->marca);

        if (($resultado['estado'] ?? '') === PagoproveedorAnitaSyncBridgeService::ESPERA_FACTURA) {
            if ($this->attempts() < $this->tries) {
                $this->release($this->esperaFacturaSegundos);

                return;
            }
            // Queda PENDIENTE: el barrido graba las facturas primero y después la OP.
            Log::warning('pagoproveedor.anita.cola.espera_factura_agotada', [
                'pagoproveedor_id' => $this->pagoproveedorId,
                'mensaje' => $resultado['mensaje'] ?? '',
            ]);

            return;
        }

        Log::info('pagoproveedor.anita.cola.ok', [
            'pagoproveedor_id' => $this->pagoproveedorId,
            'estado' => $resultado['estado'] ?? '',
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        Pagoproveedor::query()
            ->whereKey($this->pagoproveedorId)
            ->where('anita_sync_marca', $this->marca)
            ->where('anita_sync_estado', PagoproveedorAnitaSyncEstado::PENDIENTE)
            ->update([
                'anita_sync_estado' => PagoproveedorAnitaSyncEstado::ERROR,
                'anita_sync_error' => mb_substr($exception?->getMessage() ?? 'Job Anita falló en cola', 0, 2000),
                'anita_sync_at' => now(),
            ]);

        Log::error('pagoproveedor.anita.cola.job_fallo', [
            'pagoproveedor_id' => $this->pagoproveedorId,
            'marca' => $this->marca,
            'intento' => $this->attempts(),
            'mensaje' => $exception?->getMessage() ?? 'Job Anita falló en cola',
        ]);
    }
}
