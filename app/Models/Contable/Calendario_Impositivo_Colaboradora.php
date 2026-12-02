<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Calendario_Impositivo_Colaboradora extends Model
{
    protected $table = 'calendario_impositivo_colaboradora';

    protected $fillable = ['hoja_nombre', 'usuario_id', 'activo'];

    protected $casts = [
        'usuario_id' => 'integer',
        'activo' => 'boolean',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
