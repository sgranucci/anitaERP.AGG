<?php

namespace App\Models\Produccion;

use App\Models\Stock\Articulo;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class PlanProduccionCatalogo extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'produccion_plan_catalogo';

    protected $fillable = [
        'articulo_id', 'sku', 'nombre', 'bloque', 'columna_codigo', 'bloque_calculo',
        'abre_calculo', 'kg_unidad', 'orden', 'activo',
    ];

    protected $casts = [
        'abre_calculo' => 'boolean',
        'activo' => 'boolean',
        'kg_unidad' => 'float',
    ];

    public function articulo()
    {
        return $this->belongsTo(Articulo::class, 'articulo_id');
    }
}
