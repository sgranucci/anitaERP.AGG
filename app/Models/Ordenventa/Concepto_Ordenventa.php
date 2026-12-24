<?php

namespace App\Models\Ordenventa;

use App\Models\Configuracion\Impuesto;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Concepto_Ordenventa extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    protected $fillable = ['nombre', 'observacion', 'impuesto_id', 'tratamiento_fiscal', 'incluye_percepcion_iva', 'incluye_percepcion_iibb', 'creousuario_id'];
    protected $table = 'concepto_ordenventa';

    protected $casts = [
        'incluye_percepcion_iva' => 'boolean',
        'incluye_percepcion_iibb' => 'boolean',
    ];

    public function concepto_cuentacontable_ordenventas()
	{
    	return $this->hasMany(Concepto_Cuentacontable_Ordenventa::class, 'concepto_ordenventa_id');
	}

    public function impuesto()
    {
        return $this->belongsTo(Impuesto::class, 'impuesto_id');
    }
}
