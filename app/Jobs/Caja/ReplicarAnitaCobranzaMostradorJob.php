<?php

namespace App\Jobs\Caja;

use App\Models\Ventas\VentaAnitaReplica;
use App\Services\Caja\CobranzaService;
use App\Support\Ventas\Gastronomia\GastronomiaAnitaReplicaAuthSupport;
use App\Support\Ventas\PedidoFacturaAnitaDeferSupport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Copia a Anita la cobranza de mostrador ya grabada en el ERP.
 * Espera a que la factura de esa venta termine su réplica, para no competir por Informix.
 */
class ReplicarAnitaCobranzaMostradorJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 40;

    public int $timeout = 180;

    public int $uniqueFor = 3600;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly int $cobranzaId,
        public readonly int $ventaId,
        public readonly array $data,
    ) {
        $this->afterCommit = true;
        $this->onQueue((string) config('facturacion.ANITA_PEDIDO_COLA', 'default'));
    }

    public function uniqueId(): string
    {
        return 'anita-cobranza-mostrador-'.$this->cobranzaId;
    }

    public function handle(CobranzaService $cobranzaService): void
    {
        if (! $this->facturaListaEnAnita()) {
            if ($this->attempts() < $this->tries) {
                $this->release(30);

                return;
            }

            throw new RuntimeException(
                'La factura '.$this->ventaId.' todavía no está replicada en Anita. No se grabó la cobranza '.$this->cobranzaId.'.'
            );
        }

        GastronomiaAnitaReplicaAuthSupport::autenticarSiNecesario($this->ventaId, null, 'cobranza_mostrador');

        Log::info('cobranza.mostrador.anita.cola.procesando', [
            'cobranza_id' => $this->cobranzaId,
            'venta_id' => $this->ventaId,
            'intento' => $this->attempts(),
        ]);

        $cobranzaService->replicarAnitaMostradorYaGrabada($this->data);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('cobranza.mostrador.anita.cola.job_fallo', [
            'cobranza_id' => $this->cobranzaId,
            'venta_id' => $this->ventaId,
            'msg' => $exception !== null ? $exception->getMessage() : 'Job de cobranza Anita falló en cola',
        ]);
    }

    private function facturaListaEnAnita(): bool
    {
        if ($this->ventaId <= 0 || ! PedidoFacturaAnitaDeferSupport::enColaHabilitado()) {
            return true;
        }

        $replica = VentaAnitaReplica::query()->where('venta_id', $this->ventaId)->first();
        if ($replica === null) {
            return true;
        }

        return $replica->estado === VentaAnitaReplica::ESTADO_OK;
    }
}
