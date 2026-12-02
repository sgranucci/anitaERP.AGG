<?php

namespace App\Models\Compras;

use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use App\Support\Compras\ProveedorCuentacorrienteAplicacionBorradoSupport;
use App\Support\Compras\ProveedorCuentacorrienteAplicacionTopeSupport;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use RuntimeException;

class Proveedor_Cuentacorriente_Aplicacion extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    protected $table = 'proveedor_cuentacorriente_aplicacion';

    protected $fillable = [
        'fecha', 'proveedor_cuentacorriente_id', 'total', 'moneda_id', 'cotizacion',
        'cotizacion_liquidacion', 'diferencia_cambio', 'asiento_id',
        'comprobante_proveedor_aplicado_id', 'comprobanteaplicado', 'empresa_id',
        'proveedor_cuentacorriente_aplicado_id', 'pagoproveedor_id',
    ];

    protected $casts = [
        'fecha' => 'date',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $aplicacion) {
            ProveedorCuentacorrienteAplicacionTopeSupport::assertNoSobreaplica($aplicacion);
        });

        static::deleting(function (self $aplicacion) {
            if ((int) ($aplicacion->pagoproveedor_id ?? 0) > 0
                && ! ProveedorCuentacorrienteAplicacionBorradoSupport::permitido()) {
                throw new RuntimeException(
                    'Esta aplicación pertenece a una orden de pago. Revierta la OP.'
                );
            }
        });
    }

    public function proveedor_cuentacorrientes()
    {
        return $this->belongsTo(Proveedor_Cuentacorriente::class, 'proveedor_cuentacorriente_id');
    }

    public function proveedor_cuentacorriente_aplicados()
    {
        return $this->belongsTo(Proveedor_Cuentacorriente::class, 'proveedor_cuentacorriente_aplicado_id');
    }

    public function comprobante_proveedor_aplicados()
    {
        return $this->belongsTo(Comprobante_Proveedor::class, 'comprobante_proveedor_aplicado_id');
    }

    public function pagoproveedores()
    {
        return $this->belongsTo(Pagoproveedor::class, 'pagoproveedor_id');
    }

    public function monedas()
    {
        return $this->belongsTo(Moneda::class, 'moneda_id');
    }

    public function empresas()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
