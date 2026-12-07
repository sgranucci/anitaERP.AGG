<?php

namespace App\Models\Caja;

use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Sala;
use App\Models\Seguridad\Usuario;
use App\Support\Caja\TesoreriaCrownComprobanteSupport;
use App\Support\Caja\TesoreriaCrownDiaCajeroSupport;
use App\Support\Caja\TesoreriaCrownFirmaSupport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use OwenIt\Auditing\Contracts\Auditable;

class TesoreriaCrownComprobante extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'tesoreria_crown_comprobante';

    protected $fillable = [
        'sala_id',
        'empresa_id',
        'jornada_id',
        'cajero_crown_id',
        'asignacion_id',
        'tipo',
        'numero',
        'estado',
        'total_x',
        'invitacion',
        'total_z',
        'nro_z',
        'ult_ticket',
        'total_nc',
        'fallo_mozo',
        'iva_facturas',
        'iva_nc',
        'nro_z_cash',
        'pago_cash',
        'venta_cash',
        'pago_parcial',
        'pago_apuesta',
        'vta_apuesta',
        'pago_online',
        'venta_online',
        'tarjeta_debito',
        'tarjeta_credito',
        'recargo_fin',
        'ctacte_hotel',
        'transferencia_hotel',
        'venta_voucher',
        'pago_voucher',
        'total_qr',
        'cotiz_dolar',
        'cotiz_euro',
        'observacion',
        'entrega_usuario_id',
        'entrega_at',
        'recibe_usuario_id',
        'recibe_at',
        'revierte_id',
        'creado_usuario_id',
        'qr_token',
    ];

    protected $casts = [
        'entrega_at' => 'datetime',
        'recibe_at' => 'datetime',
        'numero' => 'integer',
        'ult_ticket' => 'integer',
        'total_x' => 'decimal:2',
        'invitacion' => 'decimal:2',
        'total_z' => 'decimal:2',
        'total_nc' => 'decimal:2',
        'fallo_mozo' => 'decimal:2',
        'iva_facturas' => 'decimal:2',
        'iva_nc' => 'decimal:2',
        'pago_cash' => 'decimal:2',
        'venta_cash' => 'decimal:2',
        'pago_parcial' => 'decimal:2',
        'pago_apuesta' => 'decimal:2',
        'vta_apuesta' => 'decimal:2',
        'pago_online' => 'decimal:2',
        'venta_online' => 'decimal:2',
        'tarjeta_debito' => 'decimal:2',
        'tarjeta_credito' => 'decimal:2',
        'recargo_fin' => 'decimal:2',
        'ctacte_hotel' => 'decimal:2',
        'transferencia_hotel' => 'decimal:2',
        'venta_voucher' => 'decimal:2',
        'pago_voucher' => 'decimal:2',
        'total_qr' => 'decimal:2',
        'cotiz_dolar' => 'decimal:4',
        'cotiz_euro' => 'decimal:4',
    ];

    public function sala(): BelongsTo
    {
        return $this->belongsTo(Sala::class, 'sala_id');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(TesoreriaCrownJornada::class, 'jornada_id');
    }

    public function cajero(): BelongsTo
    {
        return $this->belongsTo(CajeroCrown::class, 'cajero_crown_id');
    }

    public function asignacion(): BelongsTo
    {
        return $this->belongsTo(TesoreriaCrownAsignacion::class, 'asignacion_id');
    }

    public function lineas(): HasMany
    {
        return $this->hasMany(TesoreriaCrownComprobanteLinea::class, 'comprobante_id');
    }

    public function cierresFiscales(): HasMany
    {
        return $this->hasMany(TesoreriaCrownCierreFiscal::class, 'comprobante_id');
    }

    public function entregaUsuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'entrega_usuario_id');
    }

    public function recibeUsuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'recibe_usuario_id');
    }

    public function revierte(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revierte_id');
    }

    public function reversa(): HasOne
    {
        return $this->hasOne(self::class, 'revierte_id');
    }

    public function creadoUsuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creado_usuario_id');
    }

    public function esBorrador(): bool
    {
        return $this->estado === TesoreriaCrownComprobanteSupport::BORRADOR;
    }

    public function firmasCompletas(): bool
    {
        // Reversa: solo firma de tesorería (quien autorizó la anulación del original).
        if ($this->revierte_id !== null) {
            $lado = TesoreriaCrownFirmaSupport::ladoTesoreria((string) $this->tipo);

            return $lado === 'entrega'
                ? $this->entrega_at !== null
                : $this->recibe_at !== null;
        }

        return $this->entrega_at !== null && $this->recibe_at !== null;
    }

    public function cajeroOperativo(): ?CajeroCrown
    {
        return TesoreriaCrownDiaCajeroSupport::cajeroDeComprobante($this);
    }

    public function tipoTareaOperativa(): string
    {
        return TesoreriaCrownDiaCajeroSupport::tipoTareaDeComprobante($this);
    }

    public function permiteRendirSinHabilitacion(): bool
    {
        return TesoreriaCrownDiaCajeroSupport::permiteRendirSinHab($this);
    }

    public function cierreOperativo(): ?TesoreriaCrownCierre
    {
        $cajeroId = (int) ($this->cajero_crown_id ?: 0);
        if ($cajeroId <= 0) {
            $this->loadMissing('asignacion');
            $cajeroId = (int) ($this->asignacion->cajero_crown_id ?? 0);
        }
        if ($cajeroId <= 0) {
            return null;
        }

        return TesoreriaCrownDiaCajeroSupport::cierreAbierto((int) $this->jornada_id, $cajeroId);
    }
}
