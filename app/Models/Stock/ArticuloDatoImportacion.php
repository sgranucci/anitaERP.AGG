<?php

namespace App\Models\Stock;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class ArticuloDatoImportacion extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'articulo_dato_importacion';

    protected $fillable = [
        'articulo_id',
        'certificado',
        'permiso_transito',
        'procedencia',
        'codigo_senasa_texto',
        'lote',
        'fecha_elaboracion',
        'fecha_vencimiento',
    ];

    protected $casts = [
        'fecha_elaboracion' => 'date',
        'fecha_vencimiento' => 'date',
    ];

    public function articulo()
    {
        return $this->belongsTo(Articulo::class, 'articulo_id');
    }
}
