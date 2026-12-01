<?php

namespace App\Observers\Contable;

use App\Models\Contable\ConciliacionBancariaGrupoLinea;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaMarcaSupport;

/**
 * Cada línea de un grupo marca su movimiento como conciliado; al deshacer el grupo, las marcas se van.
 */
class ConciliacionBancariaGrupoLineaObserver
{
    public function created(ConciliacionBancariaGrupoLinea $linea): void
    {
        ConciliacionBancariaMarcaSupport::marcarDesdeGrupoLinea($linea);
    }

    public function deleted(ConciliacionBancariaGrupoLinea $linea): void
    {
        ConciliacionBancariaMarcaSupport::quitarDeGrupoLinea(
            (int) $linea->grupo_id,
            (string) $linea->hash,
            is_array($linea->movimiento_json) ? $linea->movimiento_json : [],
        );
    }
}
