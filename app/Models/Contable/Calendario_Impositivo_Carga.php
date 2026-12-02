<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Calendario_Impositivo_Carga extends Model
{
    protected $table = 'calendario_impositivo_carga';

    protected $fillable = ['periodo', 'archivo_nombre', 'usuario_id'];

    protected $casts = [
        'usuario_id' => 'integer',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function tareas(): HasMany
    {
        return $this->hasMany(Calendario_Impositivo_Tarea::class, 'carga_id');
    }
}
