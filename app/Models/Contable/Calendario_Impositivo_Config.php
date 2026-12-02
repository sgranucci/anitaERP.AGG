<?php

declare(strict_types=1);

namespace App\Models\Contable;

use Illuminate\Database\Eloquent\Model;

class Calendario_Impositivo_Config extends Model
{
    protected $table = 'calendario_impositivo_config';

    protected $fillable = ['clave', 'valor'];
}
