<?php

namespace App\Models\Caja;

use App\Models\Compras\Proveedor;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use App\Models\Contable\Asiento;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class Compensacion extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    public const ESTADO_BORRADOR = 'BORRADOR';

    public const ESTADO_A_APROBAR = 'A_APROBAR';

    public const ESTADO_POSTEADA = 'POSTEADA';

    public const ESTADO_REVERTIDA = 'REVERTIDA';

    public const ESTADO_ANULADA = 'ANULADA';

    public const PREFIJO = 'CMP';

    public const ANITA_NA = 'NA';

    public const ANITA_PENDIENTE = 'PENDIENTE';

    public const ANITA_OK = 'OK';

    public const ANITA_ERROR = 'ERROR';

    protected $table = 'compensacion';

    protected $fillable = [
        'empresa_id',
        'numero',
        'fecha',
        'vinculo_id',
        'acuerdo_id',
        'cliente_id',
        'proveedor_id',
        'moneda_id',
        'cotizacion',
        'importe_compensado',
        'importe_cxc_marcado',
        'importe_cxp_marcado',
        'modo_asiento',
        'estado',
        'asiento_id',
        'asiento_reverso_id',
        'anita_estado',
        'anita_intentos',
        'anita_ultimo_error',
        'observaciones',
        'usuario_id',
        'posteada_en',
        'revertida_en',
    ];

    protected $casts = [
        'fecha' => 'date',
        'cotizacion' => 'decimal:6',
        'importe_compensado' => 'decimal:4',
        'importe_cxc_marcado' => 'decimal:4',
        'importe_cxp_marcado' => 'decimal:4',
        'posteada_en' => 'datetime',
        'revertida_en' => 'datetime',
    ];

    public function numeroFormateado(): string
    {
        return self::PREFIJO.' '.str_pad((string) $this->numero, 8, '0', STR_PAD_LEFT);
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function vinculo(): BelongsTo
    {
        return $this->belongsTo(CompensacionVinculo::class, 'vinculo_id');
    }

    public function acuerdo(): BelongsTo
    {
        return $this->belongsTo(CompensacionAcuerdo::class, 'acuerdo_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class, 'moneda_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function asiento(): BelongsTo
    {
        return $this->belongsTo(Asiento::class, 'asiento_id');
    }

    public function lineasCliente(): HasMany
    {
        return $this->hasMany(CompensacionLineaCliente::class, 'compensacion_id');
    }

    public function lineasProveedor(): HasMany
    {
        return $this->hasMany(CompensacionLineaProveedor::class, 'compensacion_id');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(CompensacionArchivo::class, 'compensacion_id');
    }
}
