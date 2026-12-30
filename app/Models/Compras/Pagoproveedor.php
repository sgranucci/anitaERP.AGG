<?php

namespace App\Models\Compras;

use App\Models\Caja\Caja;
use App\Models\Caja\Caja_Movimiento;
use App\Models\Caja\Cheque;
use App\Models\Caja\Tipotransaccion_Caja;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use App\Models\Contable\Asiento;
use App\Models\Seguridad\Usuario;
use App\Traits\Compras\PagoproveedorEstadoTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Auditable: la anulación física borra la fila, así que sin audits el pago desaparecía
 * sin rastro. La migración 2026_08_18_153000 quitó los softdeletes con el criterio
 * "baja física + audits" y esa segunda mitad faltaba en la familia de pagos.
 */
class Pagoproveedor extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use PagoproveedorEstadoTrait;
    use \App\Traits\ValidaFechaGrabacion;

    /** @return array<string, string> */
    public function fechasGrabacionValidar(): array
    {
        return ['fecha' => 'fecha de la orden de pago'];
    }

    /** Prefijo de pagoproveedor_estado.observacion cuando la OP se envió por correo. */
    public const PREFIJO_OBSERVACION_ENVIO_CORREO = 'OP enviada por correo';

    protected $table = 'pagoproveedor';

    protected $fillable = [
        'empresa_id', 'tipotransaccion_caja_id', 'tipocomprobante', 'letra', 'sucursal',
        'numerotransaccion', 'fecha', 'caja_id', 'proveedor_id',         'detalle', 'estado',
        'anita_sync_estado', 'anita_sync_error', 'anita_sync_at', 'anita_sync_marca',
        'anita_impresion_json',
        'monto', 'cotizacion', 'moneda_id', 'modo_cotizacion', 'usuario_id',
        'asiento_id', 'caja_movimiento_id',
        'propuesta_pago_id', 'pagoproveedor_origen_id', 'pagoproveedor_revertido_por_id',
        'interbanking_transferencia_id',
        'interbanking_movimiento_id',
        'bloqueado_banco',
        'proveedor_formapago_id',
        'cbu_pago',
        'retencion_activa', 'retencion_modo', 'retencion_neto_gravado',
        'retencion_tasa_iva', 'retencion_importe_iva',
    ];

    protected $casts = [
        'fecha' => 'date',
        'monto' => 'float',
        'cotizacion' => 'float',
        'bloqueado_banco' => 'boolean',
        'anita_impresion_json' => 'array',
        'anita_sync_at' => 'datetime',
        'anita_sync_marca' => 'integer',
        'retencion_activa' => 'boolean',
        'retencion_neto_gravado' => 'float',
        'retencion_tasa_iva' => 'float',
        'retencion_importe_iva' => 'float',
    ];

    public function empresas()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function proveedores()
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function monedas()
    {
        return $this->belongsTo(Moneda::class, 'moneda_id');
    }

    public function cajas()
    {
        return $this->belongsTo(Caja::class, 'caja_id');
    }

    public function tipotransaccion_cajas()
    {
        return $this->belongsTo(Tipotransaccion_Caja::class, 'tipotransaccion_caja_id');
    }

    public function usuarios()
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function pagoproveedor_comprobantes()
    {
        return $this->hasMany(Pagoproveedor_Comprobante::class, 'pagoproveedor_id');
    }

    public function pagoproveedor_retenciones()
    {
        return $this->hasMany(Pagoproveedor_Retencion::class, 'pagoproveedor_id');
    }

    public function pagoproveedor_estados()
    {
        return $this->hasMany(Pagoproveedor_Estado::class, 'pagoproveedor_id');
    }

    public function pagoproveedor_correos()
    {
        return $this->hasMany(Pagoproveedor_Correo::class, 'pagoproveedor_id');
    }

    public function pagoproveedor_archivos()
    {
        return $this->hasMany(Pagoproveedor_Archivo::class, 'pagoproveedor_id');
    }

    public function cheques()
    {
        return $this->hasMany(Cheque::class, 'pagoproveedor_id')
            ->with(['monedas', 'bancos', 'cuentacajas', 'chequeras']);
    }

    public function caja_movimientos()
    {
        return $this->hasMany(Caja_Movimiento::class, 'pagoproveedor_id')
            ->with('caja_movimiento_cuentacajas.cuentacajas');
    }

    public function proveedor_cuentacorrientes()
    {
        return $this->hasMany(Proveedor_Cuentacorriente::class, 'pagoproveedor_id');
    }

    public function asientos()
    {
        // Si se regrabó la OP puede haber más de un asiento con este pagoproveedor_id.
        // El más nuevo es el que quedó en asiento_id; latestOfMany evita mostrar el viejo.
        return $this->hasOne(Asiento::class, 'pagoproveedor_id')
            ->latestOfMany('id');
    }

    /**
     * OP armada en anitaERP. El circuito de pago deja asiento_id y el asiento sin
     * anita_origen. El backfill de Anita también llena asiento_id (subdiario /
     * ctamov); esas cabeceras importadas no entran.
     */
    public function scopeGeneradaEnErp(Builder $query): Builder
    {
        return $query->where('pagoproveedor.asiento_id', '>', 0)
            ->whereExists(function ($q) {
                $q->selectRaw('1')
                    ->from('asiento')
                    ->whereColumn('asiento.id', 'pagoproveedor.asiento_id')
                    ->where(function ($q) {
                        $q->whereNull('asiento.anita_origen')
                            ->orWhere('asiento.anita_origen', '');
                    });
            });
    }

    /**
     * Total retenido en la OP. La columna es `importe`: pedir `monto` devuelve null
     * y el neto sale igual al bruto (se transfiere la retención al proveedor).
     * Puede ser negativo en DEV RET / AOP (líneas SICORE NC).
     */
    public function totalRetenciones(): float
    {
        $this->loadMissing('pagoproveedor_retenciones');

        return (float) $this->pagoproveedor_retenciones->sum('importe');
    }

    /**
     * Importe que efectivamente sale al proveedor: bruto menos retenciones positivas.
     * Las retenciones negativas (DEV RET / reverso) son contables/SICORE: no se restan
     * (si se restaran, monto - (-ret) duplicaría el giro en Interbanking/Macro).
     */
    public function netoAPagar(int $decimales = 2): float
    {
        $this->loadMissing('pagoproveedor_retenciones');
        $retencionesPositivas = (float) $this->pagoproveedor_retenciones
            ->filter(static fn ($r) => (float) ($r->importe ?? 0) > 0.0001)
            ->sum('importe');

        return round(max(0, (float) $this->monto - $retencionesPositivas), $decimales);
    }

    public function etiquetaComprobante(): string
    {
        // Misma clave Anita MultiEmpresa (tesmov/pago): OPP {empresa}-{nro}, sin letra.
        return sprintf(
            '%s %d-%s',
            $this->tipocomprobante ?: 'OPP',
            (int) $this->sucursal,
            $this->numerotransaccion
        );
    }

    public function propuesta_pagos()
    {
        return $this->belongsTo(PropuestaPago::class, 'propuesta_pago_id');
    }

    public function interbanking_transferencias()
    {
        return $this->belongsTo(\App\Models\Caja\InterbankingTransferencia::class, 'interbanking_transferencia_id');
    }

    public function interbanking_movimientos()
    {
        return $this->belongsTo(\App\Models\Caja\InterbankingMovimiento::class, 'interbanking_movimiento_id');
    }

    public function pagoproveedor_origen()
    {
        return $this->belongsTo(self::class, 'pagoproveedor_origen_id');
    }

    public function pagoproveedor_revertido_por()
    {
        return $this->belongsTo(self::class, 'pagoproveedor_revertido_por_id');
    }
}
