<?php

namespace App\Models\Caja;

use App\Models\Compras\Proveedor_Cuentacorriente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompensacionLineaProveedor extends Model
{
    protected $table = 'compensacion_linea_proveedor';

    protected $fillable = [
        'compensacion_id',
        'proveedor_cuentacorriente_id',
        'importe_aplicado',
        'cotizacion',
        'proveedor_cuentacorriente_aplicacion_id',
    ];

    protected $casts = [
        'importe_aplicado' => 'decimal:4',
        'cotizacion' => 'decimal:6',
    ];

    public function compensacion(): BelongsTo
    {
        return $this->belongsTo(Compensacion::class, 'compensacion_id');
    }

    public function cuentacorriente(): BelongsTo
    {
        return $this->belongsTo(Proveedor_Cuentacorriente::class, 'proveedor_cuentacorriente_id');
    }
}
