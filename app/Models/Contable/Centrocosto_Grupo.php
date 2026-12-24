<?php

namespace App\Models\Contable;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Centrocosto_Grupo extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'centrocosto_grupo';

    protected $fillable = ['codigo', 'nombre'];

    public function centrocostos()
    {
        return $this->hasMany(Centrocosto::class, 'centrocosto_grupo_id');
    }
}
