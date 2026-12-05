<?php

namespace App\Models\Caja;

use App\Models\Configuracion\Empresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class CompensacionConfig extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'compensacion_config';

    protected $fillable = [
        'empresa_id',
        'modo_asiento_default',
        'tipo_asiento_abreviatura',
        'permite_no_vencidas_default',
        'bloquea_si_retencion',
        'permite_anulacion_fisica',
        'anita_reintentos_max',
        'anita_rollback_duro',
        'mail_activo',
    ];

    protected $casts = [
        'permite_no_vencidas_default' => 'boolean',
        'bloquea_si_retencion' => 'boolean',
        'permite_anulacion_fisica' => 'boolean',
        'anita_rollback_duro' => 'boolean',
        'mail_activo' => 'boolean',
        'anita_reintentos_max' => 'integer',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
