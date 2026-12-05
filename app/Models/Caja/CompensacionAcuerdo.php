<?php

namespace App\Models\Caja;

use App\Models\Configuracion\Empresa;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class CompensacionAcuerdo extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    public const ESTADO_BORRADOR = 'BORRADOR';

    public const ESTADO_ACTIVO = 'ACTIVO';

    public const ESTADO_SUSPENDIDO = 'SUSPENDIDO';

    public const ESTADO_VENCIDO = 'VENCIDO';

    protected $table = 'compensacion_acuerdo';

    protected $fillable = [
        'vinculo_id',
        'empresa_id',
        'estado',
        'vigente_desde',
        'vigente_hasta',
        'permite_no_vencidas',
        'observaciones',
        'usuario_alta_id',
        'usuario_activa_id',
        'activado_en',
    ];

    protected $casts = [
        'vigente_desde' => 'date',
        'vigente_hasta' => 'date',
        'permite_no_vencidas' => 'boolean',
        'activado_en' => 'datetime',
    ];

    public function vinculo(): BelongsTo
    {
        return $this->belongsTo(CompensacionVinculo::class, 'vinculo_id');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function usuarioAlta(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_alta_id');
    }

    public function usuarioActiva(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_activa_id');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(CompensacionAcuerdoArchivo::class, 'acuerdo_id');
    }

    public function estaVigente(?string $fechaYmd = null): bool
    {
        if ($this->estado !== self::ESTADO_ACTIVO) {
            return false;
        }
        $fecha = $fechaYmd ?: now()->toDateString();
        if ($this->vigente_desde && $this->vigente_desde->format('Y-m-d') > $fecha) {
            return false;
        }
        if ($this->vigente_hasta && $this->vigente_hasta->format('Y-m-d') < $fecha) {
            return false;
        }

        return true;
    }
}
