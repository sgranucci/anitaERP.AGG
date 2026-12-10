<?php

declare(strict_types=1);

namespace App\Models\Contable;

use Illuminate\Database\Eloquent\Model;

class Calendario_Impositivo_Motivo_Demora extends Model
{
    public const CODIGO_DEMORA_PROPIA = 'demora_propia';

    public const CODIGO_OTRO = 'otro';

    protected $table = 'calendario_impositivo_motivo_demora';

    protected $fillable = [
        'codigo',
        'nombre',
        'cuenta_fallo_inmediato',
        'requiere_obs',
        'activo',
        'orden',
    ];

    protected $casts = [
        'cuenta_fallo_inmediato' => 'boolean',
        'requiere_obs' => 'boolean',
        'activo' => 'boolean',
        'orden' => 'integer',
    ];
}
