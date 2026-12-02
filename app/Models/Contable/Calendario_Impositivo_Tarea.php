<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Calendario_Impositivo_Tarea extends Model
{
    public const ESTADO_PENDING = 'pending';

    public const ESTADO_DONE = 'done';

    public const CIERRE_PAYMENT = 'payment';

    public const CIERRE_FILING = 'filing';

    protected $table = 'calendario_impositivo_tarea';

    protected $fillable = [
        'carga_id',
        'periodo',
        'usuario_id',
        'dia_asignado',
        'nombre',
        'horas',
        'vencimiento',
        'estado',
        'cerrado_at',
        'tipo_cierre',
        'nro_presentacion',
        'observaciones',
        'cerrado_por_usuario_id',
    ];

    protected $casts = [
        'carga_id' => 'integer',
        'usuario_id' => 'integer',
        'dia_asignado' => 'date',
        'vencimiento' => 'date',
        'horas' => 'decimal:2',
        'cerrado_at' => 'datetime',
        'cerrado_por_usuario_id' => 'integer',
    ];

    public function carga(): BelongsTo
    {
        return $this->belongsTo(Calendario_Impositivo_Carga::class, 'carga_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'cerrado_por_usuario_id');
    }

    public function estaHecha(): bool
    {
        return $this->estado === self::ESTADO_DONE;
    }
}
