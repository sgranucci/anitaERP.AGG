<?php

declare(strict_types=1);

namespace App\Observers\Compras;

use App\Jobs\Stock\RevisarEnvaseFacturaRecepcionJob;
use App\Models\Compras\Precarga_Comprobante_Proveedor_Recepcion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * La factura se vincula a la recepción cuando Compras carga el PDF: recién ahí se puede leer
 * qué envase mandó el proveedor. La lectura va en cola para no demorar la pantalla.
 */
class PrecargaRecepcionEnvaseFacturaObserver
{
    public function created(Precarga_Comprobante_Proveedor_Recepcion $vinculo): void
    {
        $precargaId = (int) $vinculo->precarga_comprobante_proveedor_id;
        $recepcionId = (int) $vinculo->recepcion_proveedor_id;

        DB::afterCommit(static function () use ($precargaId, $recepcionId): void {
            try {
                RevisarEnvaseFacturaRecepcionJob::dispatch($precargaId, $recepcionId);
            } catch (Throwable $e) {
                Log::warning('envase_factura.encolar', ['precarga_id' => $precargaId, 'error' => $e->getMessage()]);
            }
        });
    }
}
