<?php

namespace App\Models\Ventas;

use App\Models\Caja\Cuentacaja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class RemitoInternoMedio extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'remito_interno_medio';

    protected $fillable = [
        'remito_interno_id',
        'orden',
        'cuentacaja_id',
        'moneda_id',
        'monto',
        'cotizacion',
        'observacion',
    ];

    protected $casts = [
        'orden' => 'integer',
        'monto' => 'float',
        'cotizacion' => 'float',
    ];

    public function remitoInterno(): BelongsTo
    {
        return $this->belongsTo(RemitoInterno::class, 'remito_interno_id');
    }

    public function cuentacaja(): BelongsTo
    {
        return $this->belongsTo(Cuentacaja::class, 'cuentacaja_id');
    }
}
