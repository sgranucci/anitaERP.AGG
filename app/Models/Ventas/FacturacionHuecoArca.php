<?php

namespace App\Models\Ventas;

use Illuminate\Database\Eloquent\Model;

class FacturacionHuecoArca extends Model
{
    public const CARGADO = 'cargado';

    /** Factura recuperada y anulada con NC (PV MTXCA). */
    public const ANULADO = 'anulado';

    /** Factura recuperada sin refacturación encontrada: decide el operador, el proceso no la anula. */
    public const REVISAR = 'revisar';

    public const INEXISTENTE = 'inexistente';

    public const OMITIDO = 'omitido';

    public const ERROR = 'error';

    protected $table = 'facturacion_hueco_arca';

    protected $fillable = [
        'empresa_id',
        'puntoventa_id',
        'codigo_afip',
        'numerocomprobante',
        'estado',
        'venta_id',
        'cae',
        'importe',
        'fecha_comprobante',
        'detalle',
        'avisado_at',
    ];

    protected $casts = [
        'fecha_comprobante' => 'date',
        'avisado_at' => 'datetime',
        'importe' => 'float',
    ];
}
