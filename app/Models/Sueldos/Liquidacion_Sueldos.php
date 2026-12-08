<?php

namespace App\Models\Sueldos;

use App\Models\Configuracion\Empresa;
use App\Models\Contable\Asiento;
use App\Models\Seguridad\Usuario;
use App\Models\Solicitudpago\Solicitudpago;
use App\Support\Sueldos\LiquidacionAlcanceRecibo;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Cabecera de la corrida de liquidacion (payroll run). Origen Anita: maeliq.
 *
 * - id: PK automática del ERP (FKs internas).
 * - numero: código Anita editable (mael_liquidacion), único por empresa.
 */
class Liquidacion_Sueldos extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'liquidacion_sueldos';

    protected $fillable = [
        'empresa_id',
        'numero',
        'descripcion',
        'tipo',
        'tipo_vacaciones',
        'motivoegreso_id',
        'periodo',
        'periodo_anio',
        'periodo_mes',
        'periodo_desde',
        'periodo_hasta',
        'fecha_liquidacion',
        'fecha_pago',
        'lugar_pago',
        'estado',
        'simulacion',
        'acumula_novedades',
        'alcance',
        'filtros_json',
        'banco_deposito',
        'periodo_deposito',
        'fecha_ultimo_deposito',
        'cantidad_recibos',
        'total_bruto',
        'total_remunerativo',
        'total_no_remunerativo',
        'total_descuentos',
        'total_neto',
        'contabilizado',
        'asiento_id',
        'solicitudpago_id',
        'fecha_contabilizacion',
        'fecha_calculo',
        'fecha_cierre',
        'usuario_id',
        'usuario_cierre_id',
        'observacion',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'numero' => 'integer',
        'tipo_vacaciones' => 'integer',
        'motivoegreso_id' => 'integer',
        'periodo_anio' => 'integer',
        'periodo_mes' => 'integer',
        'periodo_desde' => 'date',
        'periodo_hasta' => 'date',
        'fecha_liquidacion' => 'date',
        'fecha_pago' => 'date',
        'simulacion' => 'boolean',
        'acumula_novedades' => 'boolean',
        'filtros_json' => 'array',
        'fecha_ultimo_deposito' => 'date',
        'cantidad_recibos' => 'integer',
        'total_bruto' => 'decimal:2',
        'total_remunerativo' => 'decimal:2',
        'total_no_remunerativo' => 'decimal:2',
        'total_descuentos' => 'decimal:2',
        'total_neto' => 'decimal:2',
        'contabilizado' => 'boolean',
        'asiento_id' => 'integer',
        'solicitudpago_id' => 'integer',
        'fecha_contabilizacion' => 'datetime',
        'fecha_calculo' => 'datetime',
        'fecha_cierre' => 'datetime',
        'usuario_id' => 'integer',
        'usuario_cierre_id' => 'integer',
    ];

    public const ESTADOS = [
        'borrador' => 'Borrador',
        'calculada' => 'Calculada',
        'revisada' => 'Revisada',
        'cerrada' => 'Cerrada',
        'contabilizada' => 'Contabilizada',
        'pagada' => 'Pagada',
        'anulada' => 'Anulada',
    ];

    public const TIPOS = [
        'mensual' => 'Mensual',
        'quincena_1' => '1ra quincena',
        'quincena_2' => '2da quincena',
        'sac' => 'SAC / Aguinaldo',
        'vacaciones' => 'Vacaciones',
        'final' => 'Liquidacion final',
        'complementaria' => 'Complementaria',
        'ajuste' => 'Ajuste / Retroactivo',
        'gratificacion' => 'Gratificacion',
        'no_remunerativo' => 'No remunerativo',
        'especial' => 'Especial',
    ];

    /** Anita LVAC: 1 = plus, 2 = adelanto, 3 = ambos. Solo para tipo=vacaciones. */
    public const TIPO_VACACIONES_PLUS = 1;

    public const TIPO_VACACIONES_ADELANTO = 2;

    /** Plus y adelanto en la misma corrida (conceptos 422 y 420). */
    public const TIPO_VACACIONES_AMBOS = 3;

    public const TIPOS_VACACIONES = [
        self::TIPO_VACACIONES_AMBOS => 'Plus y adelanto',
        self::TIPO_VACACIONES_PLUS => 'Solo plus vacacional',
        self::TIPO_VACACIONES_ADELANTO => 'Solo adelanto de vacaciones',
    ];

    public const CONCEPTOS_DIAS_VACACIONES = [
        self::TIPO_VACACIONES_PLUS => 422,
        self::TIPO_VACACIONES_ADELANTO => 420,
    ];

    // Estados en los que la cabecera aun puede editarse / recalcularse.
    public const ESTADOS_EDITABLES = ['borrador', 'calculada', 'revisada'];

    /** @see LiquidacionAlcanceRecibo */
    public const ALCANCES = LiquidacionAlcanceRecibo::ETIQUETAS;

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function motivoegreso()
    {
        return $this->belongsTo(Motivoegreso_Sueldos::class, 'motivoegreso_id');
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function usuarioCierre()
    {
        return $this->belongsTo(Usuario::class, 'usuario_cierre_id');
    }

    public function recibos()
    {
        return $this->hasMany(Liquidacion_Recibo_Sueldos::class, 'liquidacion_id');
    }

    public function detalles()
    {
        return $this->hasMany(Liquidacion_Detalle_Sueldos::class, 'liquidacion_id');
    }

    public function errores()
    {
        return $this->hasMany(Liquidacion_Error_Sueldos::class, 'liquidacion_id');
    }

    public function asiento()
    {
        return $this->belongsTo(Asiento::class, 'asiento_id');
    }

    public function asientosSueldos()
    {
        return $this->hasMany(Liquidacion_Asiento_Sueldos::class, 'liquidacion_id');
    }

    public function solicitudpago()
    {
        return $this->belongsTo(Solicitudpago::class, 'solicitudpago_id');
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? (string) $this->estado;
    }

    public function tipoLabel(): string
    {
        $base = self::TIPOS[$this->tipo] ?? (string) $this->tipo;
        if ((string) $this->tipo !== 'vacaciones') {
            return $base;
        }
        $sub = $this->tipoVacacionesLabel();

        return $sub !== '' ? $base.' · '.$sub : $base;
    }

    public function tipoVacacionesLabel(): string
    {
        $v = (int) ($this->tipo_vacaciones ?? 0);

        return self::TIPOS_VACACIONES[$v] ?? '';
    }

    /**
     * Valor Anita LVAC para fórmulas (periodo.tipo_vacaciones).
     * 0 si la corrida no es de vacaciones. 3 = plus y adelanto juntos.
     */
    public function lvac(): int
    {
        if ((string) $this->tipo !== 'vacaciones') {
            return 0;
        }
        $v = (int) ($this->tipo_vacaciones ?? self::TIPO_VACACIONES_AMBOS);

        return array_key_exists($v, self::TIPOS_VACACIONES)
            ? $v
            : self::TIPO_VACACIONES_AMBOS;
    }

    /**
     * Conceptos de días de vacaciones que paga esta corrida (420 adelanto, 422 plus).
     *
     * @return list<int>
     */
    public function conceptosDiasVacaciones(): array
    {
        return match ($this->lvac()) {
            self::TIPO_VACACIONES_ADELANTO => [420],
            self::TIPO_VACACIONES_PLUS => [422],
            default => [420, 422],
        };
    }

    /**
     * Primer concepto de días (compat). Preferir {@see conceptosDiasVacaciones()}.
     */
    public function conceptoDiasVacaciones(): int
    {
        $list = $this->conceptosDiasVacaciones();

        return $list[0] ?? 422;
    }

    public function admiteConceptoDiasVacaciones(int $codigo): bool
    {
        return in_array($codigo, $this->conceptosDiasVacaciones(), true);
    }

    public function alcanceLabel(): string
    {
        return LiquidacionAlcanceRecibo::ETIQUETAS[LiquidacionAlcanceRecibo::normalizar($this->alcance)]
            ?? LiquidacionAlcanceRecibo::ETIQUETAS[LiquidacionAlcanceRecibo::TODOS];
    }

    public function esAlcanceMultiempresa(): bool
    {
        return LiquidacionAlcanceRecibo::esMultiempresa($this->alcance);
    }

    public function esEditable(): bool
    {
        return in_array($this->estado, self::ESTADOS_EDITABLES, true);
    }

    public function estaCerrada(): bool
    {
        return in_array($this->estado, ['cerrada', 'contabilizada', 'pagada'], true);
    }
}
