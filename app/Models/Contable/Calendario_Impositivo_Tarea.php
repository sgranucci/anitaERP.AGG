<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Seguridad\Usuario;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Calendario_Impositivo_Tarea extends Model
{
    public const ESTADO_PENDING = 'pending';

    public const ESTADO_DONE = 'done';

    public const CIERRE_PAYMENT = 'payment';

    public const CIERRE_FILING = 'filing';

    public const DEMORA_PROPIA = 'propia';

    public const DEMORA_PENDIENTE = 'pendiente';

    public const DEMORA_APROBADO = 'aprobado';

    public const DEMORA_RECHAZADO = 'rechazado';

    protected $table = 'calendario_impositivo_tarea';

    protected $fillable = [
        'carga_id',
        'periodo',
        'usuario_id',
        'dia_asignado',
        'dia_asignado_original',
        'nombre',
        'horas',
        'vencimiento',
        'estado',
        'cerrado_at',
        'tipo_cierre',
        'nro_presentacion',
        'observaciones',
        'anulada',
        'motivo_demora_id',
        'motivo_demora_obs',
        'demora_estado',
        'demora_aprobado_por_usuario_id',
        'demora_aprobado_at',
        'cerrado_por_usuario_id',
    ];

    protected $casts = [
        'carga_id' => 'integer',
        'usuario_id' => 'integer',
        'dia_asignado' => 'date',
        'dia_asignado_original' => 'date',
        'vencimiento' => 'date',
        'horas' => 'decimal:2',
        'cerrado_at' => 'datetime',
        'cerrado_por_usuario_id' => 'integer',
        'anulada' => 'boolean',
        'motivo_demora_id' => 'integer',
        'demora_aprobado_por_usuario_id' => 'integer',
        'demora_aprobado_at' => 'datetime',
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

    public function motivoDemora(): BelongsTo
    {
        return $this->belongsTo(Calendario_Impositivo_Motivo_Demora::class, 'motivo_demora_id');
    }

    public function demoraAprobadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'demora_aprobado_por_usuario_id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(Calendario_Impositivo_Tarea_Historial::class, 'tarea_id');
    }

    public function estaHecha(): bool
    {
        return $this->estado === self::ESTADO_DONE;
    }

    public function estaAnulada(): bool
    {
        return (bool) $this->anulada;
    }

    /** Día contra el que se mide el atraso (original si se movió estando atrasada). */
    public function diaAsignadoEfectivo(): ?string
    {
        if ($this->dia_asignado_original) {
            return Carbon::parse($this->dia_asignado_original)->toDateString();
        }
        if ($this->dia_asignado) {
            return Carbon::parse($this->dia_asignado)->toDateString();
        }

        return null;
    }
}
