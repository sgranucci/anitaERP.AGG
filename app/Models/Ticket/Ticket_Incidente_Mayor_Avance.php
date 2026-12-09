<?php

namespace App\Models\Ticket;

use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Ticket_Incidente_Mayor_Avance extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'ticket_incidente_mayor_avance';

    protected $fillable = [
        'ticket_id',
        'hecho',
        'pendiente',
        'proximo_aviso_at',
        'usuario_id',
    ];

    protected $casts = [
        'proximo_aviso_at' => 'datetime',
    ];

    public function tickets()
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    public function usuarios()
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
