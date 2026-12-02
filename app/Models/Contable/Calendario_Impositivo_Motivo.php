<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Calendario_Impositivo_Motivo extends Model
{
    public const PAGO_FUERA_TERMINO = 'pago_fuera_termino';

    public const SP_DIA_VTO = 'sp_dia_vto';

    public const TAREA_FUERA_PLAN = 'tarea_fuera_plan';

    protected $table = 'calendario_impositivo_motivo';

    protected $fillable = [
        'periodo',
        'tipo_desvio',
        'caso_tipo',
        'caso_id',
        'motivo',
        'usuario_id',
    ];

    protected $casts = [
        'usuario_id' => 'integer',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
