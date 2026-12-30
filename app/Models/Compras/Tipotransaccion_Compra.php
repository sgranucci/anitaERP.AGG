<?php

namespace App\Models\Compras;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Arr;
use App\Traits\Compras\Tipotransaccion_CompraTrait;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class Tipotransaccion_Compra extends Model implements Auditable
{
    use SoftDeletes;
	use Tipotransaccion_CompraTrait;

    use \OwenIt\Auditing\Auditable;
    protected $fillable = ['nombre', 'operacion', 'abreviatura', 'codigoafip', 'signo', 'subdiario',
                            'asientocontable', 'genera_bien_de_uso', 'es_despacho_importacion',
                            'es_factura_importacion', 'numeracion_automatica',
                            'retieneiva', 'retieneganancia', 'retieneIIBB', 'estado'];
    protected $table = 'tipotransaccion_compra';

    protected $casts = [
        'es_despacho_importacion' => 'boolean',
        'es_factura_importacion' => 'boolean',
        'numeracion_automatica' => 'boolean',
    ];

    public function tipotransaccion_compra_centrocostos()
	{
    	return $this->hasMany(Tipotransaccion_Compra_Centrocosto::class, 'tipotransaccion_compra_id')
                    ->with('centrocostos');
	}

    public function tipotransaccion_compra_concepto_ivacompras()
	{
    	return $this->hasMany(Tipotransaccion_Compra_Concepto_IvaCompra::class, 'tipotransaccion_compra_id')
                    ->with('concepto_ivacompras');
	}

    public function setSignoAttribute($signo)
    {
        // Acepta letra Anita (S/R/N) o ya numérico (1/-1/0).
        if (is_numeric($signo)) {
            $n = (int) $signo;
            $this->attributes['signo'] = $n === 0 ? 0 : ($n < 0 ? -1 : 1);

            return;
        }

        $letra = strtoupper(trim((string) $signo));
        $etiqueta = Tipotransaccion_CompraTrait::$enumSigno[$letra] ?? null;
        switch ($etiqueta) {
            case 'Suma':
                $this->attributes['signo'] = 1;
                break;
            case 'Resta':
                $this->attributes['signo'] = -1;
                break;
            case 'Nulo':
                $this->attributes['signo'] = 0;
                break;
            default:
                $this->attributes['signo'] = 1;
                break;
        }
    }

    public function getSignoAttribute($signo)
    {
        switch ((int) $signo) {
            case -1:
                return 'R';
            case 0:
                return 'N';
            default:
                return 'S';
        }
    }

    public function getDescOperacionAttribute()
	{
	  	return Arr::get(Tipotransaccion_Compra::$enumOperacion, $this->operacion);
	}

    public function getDescSignoAttribute()
	{
	  	return Arr::get(Tipotransaccion_Compra::$enumSigno, $this->signo);
	}

    public function getDescSubdiarioAttribute()
	{
	  	return Arr::get(Tipotransaccion_Compra::$enumSubdiario, $this->subdiario);
	}

    public function getDescAsientocontableAttribute()
	{
	  	return Arr::get(Tipotransaccion_Compra::$enumAsientoContable, $this->asientocontable);
	}

    public function getDescGeneraBienDeUsoAttribute()
	{
	  	return Arr::get(Tipotransaccion_Compra::$enumGeneraBienDeUso, $this->genera_bien_de_uso);
	}

    public function getDescEstadoAttribute()
	{
	  	return Arr::get(Tipotransaccion_Compra::$enumEstado, $this->estado);
	}

    public function getDescRetieneivaAttribute()
	{
	  	return Arr::get(Tipotransaccion_Compra::$enumRetiene, $this->retieneiva);
	}

    public function getDescRetienegananciaAttribute()
	{
	  	return Arr::get(Tipotransaccion_Compra::$enumRetiene, $this->retieneganancia);
	}

    public function getDescRetieneiibbAttribute()
	{
        $valor = $this->attributes['retieneIIBB'] ?? '';

	  	return Tipotransaccion_Compra::$enumRetiene[$valor] ?? '';
	}
}

