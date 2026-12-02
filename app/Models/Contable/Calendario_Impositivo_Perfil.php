<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Calendario_Impositivo_Perfil extends Model
{
    public const COLABORADORA = 'colaboradora';

    public const RESPONSABLE = 'responsable';

    public const GERENCIA = 'gerencia';

    protected $table = 'calendario_impositivo_perfil';

    protected $fillable = ['usuario_id', 'perfil'];

    protected $casts = [
        'usuario_id' => 'integer',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
