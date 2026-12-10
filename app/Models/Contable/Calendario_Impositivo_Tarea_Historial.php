<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Calendario_Impositivo_Tarea_Historial extends Model
{
    protected $table = 'calendario_impositivo_tarea_historial';

    protected $fillable = [
        'tarea_id',
        'periodo',
        'usuario_id',
        'cambio',
        'valor_antes',
        'valor_despues',
        'motivo',
    ];

    protected $casts = [
        'tarea_id' => 'integer',
        'usuario_id' => 'integer',
    ];

    public function tarea(): BelongsTo
    {
        return $this->belongsTo(Calendario_Impositivo_Tarea::class, 'tarea_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
