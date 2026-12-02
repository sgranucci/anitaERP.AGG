<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Calendario_Impositivo_Dia_No_Laborable extends Model
{
    public const FERIADO = 'feriado';

    public const EMPRESA_CERRADA = 'empresa_cerrada';

    public const NO_TRABAJA = 'no_trabaja';

    protected $table = 'calendario_impositivo_dia_no_laborable';

    protected $fillable = ['fecha', 'tipo', 'usuario_id'];

    protected $casts = [
        'fecha' => 'date',
        'usuario_id' => 'integer',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
