<?php

declare(strict_types=1);

namespace App\Jobs\Configuracion;

use App\Services\Configuracion\PadronIibbCabaCargaService;
use App\Support\Configuracion\PadronIibbBandejaSupport;
use App\Support\Configuracion\PadronIibbCargaNotificacionSupport;
use App\Support\Configuracion\PadronIibbCargaRegistroSupport;
use App\Support\Configuracion\PadronIibbJobEjecucionSupport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportarPadronIibbCabaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout;

    public function __construct(
        public readonly string $archivo,
        public readonly int $batchSize = PadronIibbCabaCargaService::DEFAULT_BATCH,
        public readonly int $pauseMs = PadronIibbCabaCargaService::DEFAULT_PAUSE_MS,
        public readonly bool $keepPeriod = false,
        public readonly bool $borrarArchivoAlTerminar = false,
        public readonly ?int $cargaId = null,
    ) {
        $this->timeout = max(600, (int) config('padrones_iibb.job_timeout', 7200));
        $this->onQueue((string) config('padrones_iibb.cola', 'padrones'));
    }

    public function handle(PadronIibbCabaCargaService $service): void
    {
        $clave = PadronIibbJobEjecucionSupport::clave(self::class, $this->cargaId, $this->archivo);
        if (! PadronIibbJobEjecucionSupport::tomar($clave, $this->timeout + 300)) {
            Log::warning('ImportarPadronIibbCabaJob:duplicado_ignorado', [
                'archivo' => $this->archivo,
                'carga_id' => $this->cargaId,
            ]);

            return;
        }

        Log::info('ImportarPadronIibbCabaJob:inicio', ['archivo' => $this->archivo]);

        $ok = false;
        try {
            $stats = $service->cargar(
                $this->archivo,
                $this->batchSize,
                $this->pauseMs,
                $this->keepPeriod
            );
            Log::info('ImportarPadronIibbCabaJob:ok', $stats);
            PadronIibbCargaRegistroSupport::finalizar($this->cargaId, $stats);
            $ok = true;

            PadronIibbCargaNotificacionSupport::notificar(
                true,
                'IIBB CABA (AGIP)',
                sprintf(
                    'Importación CABA OK. Período %s → %s.',
                    $stats['desdefecha'] ?? '?',
                    $stats['hastafecha'] ?? '?'
                ),
                $this->archivo,
                [
                    'leidas' => $stats['leidas'],
                    'insertadas' => $stats['insertadas'],
                    'borrados' => $stats['borrados'],
                    'omitidas' => $stats['omitidas'],
                    'errores' => $stats['errores'],
                    'lotes' => $stats['lotes'],
                ]
            );
        } finally {
            $this->limpiarArchivoSiCorresponde();
            PadronIibbBandejaSupport::archivar($this->archivo, $ok);
            PadronIibbJobEjecucionSupport::soltar($clave);
        }
    }

    public function failed(?Throwable $e): void
    {
        if (PadronIibbJobEjecucionSupport::debeIgnorarFallo($e, $this->cargaId)) {
            Log::warning('ImportarPadronIibbCabaJob:failed_duplicado_ignorado', [
                'archivo' => $this->archivo,
                'carga_id' => $this->cargaId,
                'error' => $e?->getMessage(),
            ]);

            return;
        }

        Log::error('ImportarPadronIibbCabaJob:failed', [
            'archivo' => $this->archivo,
            'error' => $e?->getMessage(),
        ]);
        PadronIibbCargaRegistroSupport::fallar($this->cargaId, $e?->getMessage() ?? 'Error desconocido');
        PadronIibbCargaNotificacionSupport::notificar(
            false,
            'IIBB CABA (AGIP)',
            'Job CABA fallido (failed).',
            $this->archivo,
            [],
            $e?->getMessage()
        );
        $this->limpiarArchivoSiCorresponde();
        PadronIibbBandejaSupport::archivar($this->archivo, false);
    }

    private function limpiarArchivoSiCorresponde(): void
    {
        if (! $this->borrarArchivoAlTerminar) {
            return;
        }
        $storageRoot = realpath(storage_path('app')) ?: storage_path('app');
        $real = realpath($this->archivo);
        if ($real && str_starts_with($real, rtrim($storageRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            @unlink($real);
        }
    }
}
