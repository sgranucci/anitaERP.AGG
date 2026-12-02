<?php

declare(strict_types=1);

namespace App\Models\Compras;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Actividad_Arca_Retencion_Ganancia extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    public const TIPO_AMBOS = 'A';

    public const TIPO_HUMANA = 'H';

    public const TIPO_JURIDICA = 'J';

    public const ACCION_NORMAL = 'normal';

    public const ACCION_ALTA_PENDIENTE = 'alta_pendiente';

    public const RETIENE_SI = 'S';

    public const RETIENE_NO = 'N';

    public const CONDICION_INSCRIPTO = 'I';

    public const CONDICION_NO_INSCRIPTO = 'N';

    /** @var array<string, string> */
    public static array $enumTipoPersona = [
        self::TIPO_AMBOS => 'Ambos',
        self::TIPO_HUMANA => 'Persona humana (CUIT 20/23/24/27)',
        self::TIPO_JURIDICA => 'Persona jurídica (CUIT 30/33/34)',
    ];

    /** @var array<string, string> */
    public static array $enumAccion = [
        self::ACCION_NORMAL => 'Normal',
        self::ACCION_ALTA_PENDIENTE => 'Alta pendiente (bloquear pagos)',
    ];

    protected $table = 'actividad_arca_retencion_ganancia';

    protected $fillable = [
        'actividad_id',
        'nombre',
        'tipo_persona',
        'retiene',
        'condicion_ganancia',
        'retencionganancia_id',
        'accion',
        'activo',
        'observacion',
    ];

    protected $casts = [
        'actividad_id' => 'integer',
        'retencionganancia_id' => 'integer',
        'activo' => 'boolean',
    ];

    public function retencionganancia()
    {
        return $this->belongsTo(Retencionganancia::class, 'retencionganancia_id');
    }

    public function esAltaPendiente(): bool
    {
        return (string) $this->accion === self::ACCION_ALTA_PENDIENTE;
    }

    public function retieneGanancias(): bool
    {
        return strtoupper((string) ($this->retiene ?? '')) === self::RETIENE_SI;
    }
}
