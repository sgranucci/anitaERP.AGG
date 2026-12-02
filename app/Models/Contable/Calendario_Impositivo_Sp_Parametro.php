<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Calendario_Impositivo_Sp_Parametro extends Model
{
    protected $table = 'calendario_impositivo_sp_parametro';

    protected $fillable = [
        'concepto_patron',
        'es_excepcion',
        'usuario_id',
        'orden',
        'activo',
    ];

    protected $casts = [
        'es_excepcion' => 'boolean',
        'usuario_id' => 'integer',
        'orden' => 'integer',
        'activo' => 'boolean',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
