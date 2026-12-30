<?php

declare(strict_types=1);

namespace App\Jobs\Stock;

use App\Services\Stock\RecepcionProveedorEnvaseFacturaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Lee la factura (OCR local) y avisa si el envase no coincide con el coeficiente. */
class RevisarEnvaseFacturaRecepcionJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Espera entre intentos cuando el worker todavía tiene la configuración anterior a un deploy. */
    private const ESPERA_SIN_HANDLER_SEGUNDOS = 900;

    /** Los intentos extra solo cubren la espera sin handler (6 × 15 min > reciclado horario de workers). */
    public int $tries = 7;

    public int $maxExceptions = 1;

    public bool $failOnTimeout = true;

    public int $timeout = 900;

    public int $uniqueFor = 7200;

    public function __construct(
        public readonly int $precargaId,
        public readonly int $recepcionId,
    ) {}

    public function uniqueId(): string
    {
        return $this->precargaId.'-'.$this->recepcionId;
    }

    public function handle(RecepcionProveedorEnvaseFacturaService $service): void
    {
        try {
            if ($service->revisarYAvisar($this->precargaId, $this->recepcionId)) {
                return;
            }

            $contexto = ['precarga_id' => $this->precargaId, 'recepcion_id' => $this->recepcionId, 'intento' => $this->attempts()];
            if ($this->job !== null && $this->connection !== 'sync' && $this->attempts() < $this->tries) {
                Log::info('envase_factura.reprogramado_sin_handler', $contexto);
                $this->release(self::ESPERA_SIN_HANDLER_SEGUNDOS);

                return;
            }
            Log::warning('envase_factura.sin_handler', $contexto);
        } catch (Throwable $e) {
            // Es un control informativo: sin PDF legible o sin OCR instalado, se registra y sigue.
            Log::warning('envase_factura.revisar', [
                'precarga_id' => $this->precargaId,
                'recepcion_id' => $this->recepcionId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
