<?php

namespace App\Models\Produccion;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class PlanProduccionColumna extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'produccion_plan_columna';

    protected $fillable = [
        'codigo', 'nombre', 'bloque', 'grupo', 'kg_carro', 'pct_inyeccion', 'orden', 'activo',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'kg_carro' => 'float',
        'pct_inyeccion' => 'float',
    ];
}
