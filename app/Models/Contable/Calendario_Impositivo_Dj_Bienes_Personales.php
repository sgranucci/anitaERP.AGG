<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Configuracion\Empresa;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Calendario_Impositivo_Dj_Bienes_Personales extends Model
{
    protected $table = 'calendario_impositivo_dj_bienes_personales';

    protected $fillable = [
        'empresa_id',
        'periodo_fiscal',
        'impuesto_determinado',
        'compensado_ganancias',
        'compensado_iva',
        'pagado_efectivo',
        'periodo_anterior',
        'usuario_id',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'periodo_fiscal' => 'integer',
        'impuesto_determinado' => 'float',
        'compensado_ganancias' => 'float',
        'compensado_iva' => 'float',
        'pagado_efectivo' => 'float',
        'periodo_anterior' => 'float',
        'usuario_id' => 'integer',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
