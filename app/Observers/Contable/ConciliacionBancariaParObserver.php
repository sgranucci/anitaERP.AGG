<?php

namespace App\Observers\Contable;

use App\Models\Contable\ConciliacionBancariaPar;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaMarcaSupport;

/**
 * Un cruce 1:1 marca sus dos movimientos como conciliados; desconciliarlo les quita la marca.
 * Corre dentro de la misma transacción que crea o borra el cruce: si algo falla, no queda nada a medias.
 */
class ConciliacionBancariaParObserver
{
    public function created(ConciliacionBancariaPar $par): void
    {
        ConciliacionBancariaMarcaSupport::marcarDesdePar($par);
    }

    public function deleted(ConciliacionBancariaPar $par): void
    {
        ConciliacionBancariaMarcaSupport::quitarDePar((int) $par->id);
    }
}
