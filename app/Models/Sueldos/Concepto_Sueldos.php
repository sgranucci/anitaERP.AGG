<?php

namespace App\Models\Sueldos;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Concepto_Sueldos extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'concepto_sueldos';

    protected $fillable = [
        'codigo',
        'descripcion',
        'tipo',
        'suma_a',
        'momento',
        'factor',
        'formula',
        'formula_cantidad',
        'formula_valor',
        'va_recibo',
        'mes_retroactivo',
        'leyenda_recibo',
        'concepto_afip',
        'codigo_lsd_empleador',
        'lsd_repetible',
        'lsd_subsistemas',
        'lsd_bases',
        'rubro_costo_laboral',
        'unidad_medida',
        'activo',
        'formula_local_protegida',
        'es_ajuste_redondeo',
        'orden',
    ];

    protected $casts = [
        'codigo' => 'integer',
        'factor' => 'decimal:4',
        'va_recibo' => 'boolean',
        'lsd_repetible' => 'boolean',
        'lsd_subsistemas' => 'array',
        'lsd_bases' => 'array',
        'mes_retroactivo' => 'integer',
        'activo' => 'boolean',
        'formula_local_protegida' => 'boolean',
        'es_ajuste_redondeo' => 'boolean',
        'orden' => 'integer',
    ];

    public function lineasFormula()
    {
        return $this->hasMany(Concepto_Formula_Sueldos::class, 'concepto_id')
            ->orderBy('nro_linea');
    }

    public function acumuladoresOverride()
    {
        return $this->hasMany(Concepto_Acumulador_Sueldos::class, 'concepto_id');
    }

    public function reglasElegibilidad()
    {
        return $this->hasMany(Concepto_Elegibilidad_Sueldos::class, 'concepto_id');
    }
}
