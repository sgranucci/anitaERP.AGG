<?php

namespace App\Models\Ventas;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Detalle SIRCIP de una venta: lo que la declaración jurada mensual necesita y el renglón
 * de la factura no guarda (tipo de registro, CRC y período del padrón usado, letra, comprobante original).
 */
class Venta_Sircip extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $auditEvents = ['updated', 'deleted'];

    protected $table = 'venta_sircip';

    protected $fillable = [
        'venta_id', 'venta_impuesto_id', 'jurisdiccion', 'tipo_registro', 'periodo_padron', 'crc',
        'alicuota_letra', 'alicuota', 'base', 'importe', 'comprobante_original',
    ];

    public function ventas()
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }
}
