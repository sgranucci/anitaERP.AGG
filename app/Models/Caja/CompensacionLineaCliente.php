<?php

namespace App\Models\Caja;

use App\Models\Ventas\Cliente_Cuentacorriente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompensacionLineaCliente extends Model
{
    protected $table = 'compensacion_linea_cliente';

    protected $fillable = [
        'compensacion_id',
        'cliente_cuentacorriente_id',
        'importe_aplicado',
        'cotizacion',
        'cliente_cuentacorriente_aplicacion_id',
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
        return $this->belongsTo(Cliente_Cuentacorriente::class, 'cliente_cuentacorriente_id');
    }
}
