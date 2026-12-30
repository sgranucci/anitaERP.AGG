<?php

namespace App\Models\Compras;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;

class Ordencompra_Novedad extends Model
{
    protected $table = 'ordencompra_novedad';

    protected $fillable = [
        'ordencompra_id',
        'ordencompra_articulo_id',
        'tipo',
        'valor_anterior',
        'valor_nuevo',
        'usuario_id',
        'fecha',
    ];

    protected $casts = [
        'fecha' => 'datetime',
    ];

    public function ordencompras()
    {
        return $this->belongsTo(Ordencompra::class, 'ordencompra_id');
    }

    public function usuarios()
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
