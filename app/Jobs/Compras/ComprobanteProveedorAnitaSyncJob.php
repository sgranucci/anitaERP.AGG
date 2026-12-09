<?php

declare(strict_types=1);

namespace App\Jobs\Compras;

use App\Services\Compras\ComprobanteProveedorAnitaSyncBridgeService;
use App\Support\Compras\ComprobanteProveedorAnitaBridgeGate;
use App\Support\Compras\ComprobanteProveedorEscrituraLockOcupadoException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Graba compra / concmov / promov / ctamov en Anita fuera del request HTTP.
 * El contabilizar del ERP responde antes; el worker toma este job.
 */
class ComprobanteProveedorAnitaSyncJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Esperas por candado ocupado + reintentos por error. */
    public int $tries;

    /** Solo los errores reales cuentan para dar el job por fallido. */
    public int $maxExceptions;

    /** @var list<int> */
    public array $backoff;

    public int $timeout;

    public int $uniqueFor = 3600;

    private const ESPERAS_CANDADO = 10;

    public function __construct(
        public readonly int $comprobanteProveedorId,
    ) {
        $cfg = config('comprobante_proveedor_anita.cola', []);
        $this->maxExceptions = max(1, (int) ($cfg['job_tries'] ?? 3));
        $this->tries = $this->maxExceptions + self::ESPERAS_CANDADO;
        $this->backoff = array_map('intval', (array) ($cfg['job_backoff_segundos'] ?? [60, 300, 900]));
        $this->timeout = max(60, (int) ($cfg['job_timeout'] ?? 300));
        $this->afterCommit = true;
        $this->onQueue((string) ($cfg['nombre'] ?? 'default'));
    }

    public function uniqueId(): string
    {
        return 'comprobante-proveedor-anita-sync-'.$this->comprobanteProveedorId;
    }

    public function handle(ComprobanteProveedorAnitaSyncBridgeService $service): void
    {
        if (! ComprobanteProveedorAnitaBridgeGate::escrituraHabilitada()) {
            return;
        }

        Log::info('comprobante_proveedor.anita.cola.procesando', [
            'comprobante_id' => $this->comprobanteProveedorId,
            'intento' => $this->attempts(),
        ]);

        try {
            $resultado = $service->sincronizarId($this->comprobanteProveedorId);
        } catch (ComprobanteProveedorEscrituraLockOcupadoException) {
            // Un operador está contabilizando / descontabilizando / editando el comprobante.
            $this->release(30);

            return;
        }

        Log::info('comprobante_proveedor.anita.cola.ok', [
            'comprobante_id' => $this->comprobanteProveedorId,
            'estado' => $resultado['estado'] ?? '',
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('comprobante_proveedor.anita.cola.job_fallo', [
            'comprobante_id' => $this->comprobanteProveedorId,
            'intento' => $this->attempts(),
            'mensaje' => $exception?->getMessage() ?? 'Job Anita falló en cola',
        ]);
    }
}
