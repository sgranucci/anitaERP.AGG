<?php

declare(strict_types=1);

namespace App\Models\Contable;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Calendario_Impositivo_Dj_Compensacion extends Model
{
    protected $table = 'calendario_impositivo_dj_compensacion';

    protected $fillable = [
        'dj_ganancias_id',
        'impuesto_destino',
        'importe',
        'fecha',
    ];

    protected $casts = [
        'dj_ganancias_id' => 'integer',
        'importe' => 'float',
        'fecha' => 'date',
    ];

    public function djGanancias(): BelongsTo
    {
        return $this->belongsTo(Calendario_Impositivo_Dj_Ganancias::class, 'dj_ganancias_id');
    }
}
