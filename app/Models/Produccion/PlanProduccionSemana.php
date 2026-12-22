<?php

namespace App\Models\Produccion;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class PlanProduccionSemana extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'produccion_plan_semana';

    protected $fillable = [
        'fecha_desde', 'fecha_hasta', 'estado', 'responsable_usuario_id',
        'observacion', 'aviso_anita', 'anita_actualizado_at',
    ];

    protected $casts = [
        'fecha_desde' => 'date',
        'fecha_hasta' => 'date',
        'anita_actualizado_at' => 'datetime',
    ];

    public function responsable()
    {
        return $this->belongsTo(Usuario::class, 'responsable_usuario_id');
    }

    public function esBorrador(): bool
    {
        return $this->estado === 'borrador';
    }
}
