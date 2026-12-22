<?php

namespace App\Models\Produccion;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class PlanProduccionNumero extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'produccion_plan_numero';

    protected $fillable = [
        'semana_id', 'clave', 'catalogo_id', 'columna_codigo', 'fecha',
        'concepto', 'valor_sugerido', 'valor', 'corregido_manual',
    ];

    protected $casts = [
        'fecha' => 'date',
        'valor_sugerido' => 'float',
        'valor' => 'float',
        'corregido_manual' => 'boolean',
    ];
}
