<?php

namespace App\Models\Produccion;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class PlanProduccionCalculoNota extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'produccion_plan_calculo_nota';

    protected $fillable = [
        'semana_id', 'fecha', 'catalogo_id', 'linea', 'stock', 'consumo', 'produccion', 'nota',
    ];

    protected $casts = [
        'fecha' => 'date',
        'stock' => 'float',
        'consumo' => 'float',
        'produccion' => 'float',
    ];
}
