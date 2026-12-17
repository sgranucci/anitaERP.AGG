<?php

namespace App\Jobs\Caja;

use App\Services\Caja\CobranzaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Copia a Anita la cobranza ya grabada en el ERP (ABM caja/cobranza).
 * Libera el request del usuario: Informix corre en cola.
 */
class ReplicarAnitaCobranzaJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 8;

    public int $timeout = 180;

    public int $uniqueFor = 3600;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly int $cobranzaId,
        public readonly array $data,
    ) {
        $this->afterCommit = true;
        $this->onQueue((string) config('facturacion.ANITA_PEDIDO_COLA', 'default'));
    }

    public function uniqueId(): string
    {
        return 'anita-cobranza-'.$this->cobranzaId;
    }

    public function handle(CobranzaService $cobranzaService): void
    {
        Log::info('cobranza.anita.cola.procesando', [
            'cobranza_id' => $this->cobranzaId,
            'intento' => $this->attempts(),
        ]);

        $cobranzaService->replicarAnitaCobranzaYaGrabada($this->data);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('cobranza.anita.cola.job_fallo', [
            'cobranza_id' => $this->cobranzaId,
            'msg' => $exception !== null ? $exception->getMessage() : 'Job de cobranza Anita falló en cola',
        ]);
    }
}
