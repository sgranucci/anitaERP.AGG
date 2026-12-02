<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Configuracion\Empresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LibroDiarioAgrupacionConfig extends Model
{
    public const MODO_POR_OPERACION = 'por_operacion';

    public const MODO_RESUMIDO_MENSUAL = 'resumido_mensual';

    public const MODO_RESUMIDO_ANUAL = 'resumido_anual';

    protected $table = 'libro_diario_agrupacion_config';

    protected $fillable = [
        'empresa_id',
        'modulo',
        'modo',
        'separar_por_moneda',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'separar_por_moneda' => 'boolean',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * @return list<string>
     */
    public static function modos(): array
    {
        return [
            self::MODO_POR_OPERACION,
            self::MODO_RESUMIDO_MENSUAL,
            self::MODO_RESUMIDO_ANUAL,
        ];
    }
}
