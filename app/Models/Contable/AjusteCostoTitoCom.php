<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Stock\Recepcion_Proveedor;
use App\Models\Stock\Recepcion_Proveedor_Articulo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class AjusteCostoTitoCom extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'ajuste_costo_tito_com';

    protected $fillable = [
        'ajuste_costo_tito_id',
        'recepcion_proveedor_id',
        'recepcion_proveedor_articulo_id',
        'cantidad',
        'importe_ajuste',
        'precio_antes',
        'precio_despues',
        'precio_unitario_pesos_antes',
        'precio_unitario_pesos_despues',
        'moneda_id',
        'cotizacion',
    ];

    protected $casts = [
        'cantidad' => 'float',
        'importe_ajuste' => 'float',
        'precio_antes' => 'float',
        'precio_despues' => 'float',
        'precio_unitario_pesos_antes' => 'float',
        'precio_unitario_pesos_despues' => 'float',
        'cotizacion' => 'float',
    ];

    public function ajuste(): BelongsTo
    {
        return $this->belongsTo(AjusteCostoTito::class, 'ajuste_costo_tito_id');
    }

    public function recepcion(): BelongsTo
    {
        return $this->belongsTo(Recepcion_Proveedor::class, 'recepcion_proveedor_id');
    }

    public function linea(): BelongsTo
    {
        return $this->belongsTo(Recepcion_Proveedor_Articulo::class, 'recepcion_proveedor_articulo_id');
    }
}
