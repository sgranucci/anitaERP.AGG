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

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 1800;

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
            $service->revisarYAvisar($this->precargaId, $this->recepcionId);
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
