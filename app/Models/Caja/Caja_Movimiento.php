<?php

namespace App\Models\Caja;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\Configuracion\Empresa;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Venta;
use App\Models\Compras\Proveedor;
use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Contable\Asiento;
use App\Models\Seguridad\Usuario;
use Auth;

class Caja_Movimiento extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use \App\Traits\ValidaFechaGrabacion;

    /** @return array<string, string> */
    public function fechasGrabacionValidar(): array
    {
        return ['fecha' => 'fecha del movimiento de caja'];
    }
    protected $fillable = ['empresa_id', 'tipotransaccion_caja_id', 'numerotransaccion', 'fecha', 
                            'caja_id', 'proveedor_id', 'cliente_id', 'conceptogasto_id', 
                            'cobranza_id',
                            'pagoproveedor_id',
                            'solicitudpago_id',
                            'caja_movimiento_origen_id',
                            'caja_movimiento_revertido_por_id',
                            'venta_id',
                            'detalle',
                            'usuario_id',
                            'ordenservicio_id',
                            'rendicionreceptivo_id',
                            'proveedor_formapago_id',
                            'cbu_pago',
                            'interbanking_movimiento_id'];

    protected $table = 'caja_movimiento';

    public function caja_movimiento_cuentacajas()
	{
    	return $this->hasMany(Caja_Movimiento_Cuentacaja::class, 'caja_movimiento_id')
                        ->with('cuentacajas')
                        ->with('monedas');
	}

    public function caja_movimiento_estados()
	{
    	return $this->hasMany(Caja_Movimiento_Estado::class, 'caja_movimiento_id');
	}

	public function caja_movimiento_archivos()
	{
    	return $this->hasMany(Caja_Movimiento_Archivo::class, 'caja_movimiento_id');
	}

    public function cheques()
    {
        return $this->hasMany(Cheque::class, 'caja_movimiento_id')
            ->with('bancos')
            ->with('monedas')
            ->with('chequeras')
            ->with('cuentacajas')
            ->with('chequeReemplazado');
    }

    public function chequeReemplazoTransferencias()
    {
        return $this->hasMany(ChequeReemplazoTransferencia::class, 'caja_movimiento_id')
            ->with('chequeAnulado.bancos')
            ->with('chequeAnulado.cuentacajas')
            ->with('cuentacajas')
            ->with('monedas');
    }

    public function asientos()
	{
    	return $this->hasOne(Asiento::class, 'caja_movimiento_id')->with('asiento_movimientos');
	}

    public function cobranzas()
	{
    	return $this->belongsTo(Cobranza::class, 'cobranza_id');
	}

    public function ventas()
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    public function solicitudpagos()
    {
        return $this->belongsTo(\App\Models\Solicitudpago\Solicitudpago::class, 'solicitudpago_id');
    }

    public function movimientoOrigen()
    {
        return $this->belongsTo(self::class, 'caja_movimiento_origen_id');
    }

    public function movimientoRevertidoPor()
    {
        return $this->belongsTo(self::class, 'caja_movimiento_revertido_por_id');
    }

    public function empresas()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function tipotransaccioncajas()
    {
        return $this->belongsTo(Tipotransaccion_Caja::class, 'tipotransaccion_caja_id');
    }

    public function proveedores()
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function clientes()
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function conceptogastos()
    {
        return $this->belongsTo(Conceptogasto::class, 'conceptogasto_id');
    }

    public function pagoproveedores()
    {
        return $this->belongsTo(\App\Models\Compras\Pagoproveedor::class, 'pagoproveedor_id');
    }

    public function comprobante_proveedores()
    {
        return $this->hasMany(Comprobante_Proveedor::class, 'caja_movimiento_id')
            ->where('origen_entrada', \App\Support\Compras\ComprobanteProveedorOrigenEntrada::INGRESO_EGRESO)
            ->orderBy('id');
    }

    public function usuarios()
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    //protected static function boot()
	//{
	//	parent::boot();

	//	static::deleting(function ($caja_movimiento) {
	//		$caja_movimiento->caja_movimiento_cuentacajas()->delete();
	//		$caja_movimiento->caja_movimiento_estados()->delete();
	//		$caja_movimiento->caja_movimiento_archivos()->delete();
	//		$caja_movimiento->asientos()->delete();
	//	});
	//}
}
