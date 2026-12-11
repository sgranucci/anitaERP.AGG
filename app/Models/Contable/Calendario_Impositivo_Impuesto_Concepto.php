<?php

declare(strict_types=1);

namespace App\Models\Contable;

use Illuminate\Database\Eloquent\Model;

class Calendario_Impositivo_Impuesto_Concepto extends Model
{
    protected $table = 'calendario_impositivo_impuesto_concepto';

    protected $fillable = [
        'concepto_patron',
        'linea',
        'nivel',
        'orden',
        'activo',
    ];

    protected $casts = [
        'orden' => 'integer',
        'activo' => 'boolean',
    ];
}
