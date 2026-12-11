<?php

declare(strict_types=1);

namespace App\Models\Contable;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Calendario_Impositivo_Dj_Quebranto extends Model
{
    protected $table = 'calendario_impositivo_dj_quebranto';

    public const TIPO_QUEBRANTO = 'quebranto';

    public const TIPO_GANANCIA = 'ganancia';

    public const TIPO_ABSORBIDO = 'absorbido';

    protected $fillable = [
        'dj_ganancias_id',
        'anio_origen',
        'tipo',
        'generado',
        'utilizado',
        'remanente',
    ];

    protected $casts = [
        'dj_ganancias_id' => 'integer',
        'anio_origen' => 'integer',
        'generado' => 'float',
        'utilizado' => 'float',
        'remanente' => 'float',
    ];

    public function djGanancias(): BelongsTo
    {
        return $this->belongsTo(Calendario_Impositivo_Dj_Ganancias::class, 'dj_ganancias_id');
    }

    public function anioVencimiento(): ?int
    {
        if ((float) $this->remanente <= 0) {
            return null;
        }

        return (int) $this->anio_origen + 5;
    }
}
