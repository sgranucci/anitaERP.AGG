<?php

namespace App\Models\Produccion;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class PlanProduccionFeriado extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'produccion_plan_feriado';

    protected $fillable = ['semana_id', 'fecha'];

    protected $casts = [
        'fecha' => 'date',
    ];
}
