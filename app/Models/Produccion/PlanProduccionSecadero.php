<?php

namespace App\Models\Produccion;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class PlanProduccionSecadero extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'produccion_plan_secadero';

    protected $fillable = ['semana_id', 'fecha', 'bloque', 'secaderos'];

    protected $casts = [
        'fecha' => 'date',
    ];
}
