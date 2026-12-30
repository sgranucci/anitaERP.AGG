<?php

namespace App\Models\Produccion;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class PlanProduccionCalculoDist extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'produccion_plan_calculo_dist';

    protected $fillable = [
        'semana_id', 'fecha', 'catalogo_id', 'fecha_pieza', 'pieza_nro', 'piezas', 'picadas',
    ];

    protected $casts = [
        'fecha' => 'date',
        'fecha_pieza' => 'date',
        'piezas' => 'float',
        'picadas' => 'float',
    ];
}
