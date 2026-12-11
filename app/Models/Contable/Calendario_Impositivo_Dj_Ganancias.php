<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Configuracion\Empresa;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Calendario_Impositivo_Dj_Ganancias extends Model
{
    protected $table = 'calendario_impositivo_dj_ganancias';

    protected $fillable = [
        'empresa_id',
        'periodo_fiscal',
        'resultado_impositivo',
        'impuesto_determinado',
        'retenciones_percepciones',
        'anticipos',
        'saldo_favor_anterior',
        'saldo_favor_dj',
        'usuario_id',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'periodo_fiscal' => 'integer',
        'resultado_impositivo' => 'float',
        'impuesto_determinado' => 'float',
        'retenciones_percepciones' => 'float',
        'anticipos' => 'float',
        'saldo_favor_anterior' => 'float',
        'saldo_favor_dj' => 'float',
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

    public function compensaciones(): HasMany
    {
        return $this->hasMany(Calendario_Impositivo_Dj_Compensacion::class, 'dj_ganancias_id');
    }

    public function quebrantos(): HasMany
    {
        return $this->hasMany(Calendario_Impositivo_Dj_Quebranto::class, 'dj_ganancias_id');
    }

    public function totalCompensaciones(): float
    {
        return (float) $this->compensaciones->sum('importe');
    }

    public function saldoFavorDisponible(): float
    {
        return (float) $this->saldo_favor_dj - $this->totalCompensaciones();
    }
}
