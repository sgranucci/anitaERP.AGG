<?php

declare(strict_types=1);

namespace App\Observers\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\Articulo_Proveedor;
use App\Services\Stock\ArticuloCambioEnvaseAvisoService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Detecta cambios de envase desde cualquier pantalla. Los procesos de consola (sync Anita,
 * correcciones masivas) no avisan uno por uno: los informa el auditor diario de costos.
 */
class ArticuloCambioEnvaseObserver
{
    public function updated(Model $modelo): void
    {
        if (app()->runningInConsole()) {
            return;
        }

        try {
            $servicio = app(ArticuloCambioEnvaseAvisoService::class);
            if ($modelo instanceof Articulo) {
                $servicio->registrarArticulo($modelo);
            } elseif ($modelo instanceof Articulo_Proveedor) {
                $servicio->registrarProveedor($modelo);
            }
        } catch (Throwable $e) {
            Log::warning('articulo_cambio_envase.observer', ['error' => $e->getMessage()]);
        }
    }
}
