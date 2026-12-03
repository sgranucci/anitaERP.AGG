<?php

namespace App\Models\Ventas;

use App\Models\Stock\Depmae;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class MotivoDevolucion extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'motivo_devolucion';

    protected $fillable = [
        'codigo',
        'nombre',
        'vuelve_stock',
        'activo',
        'orden',
        'aplica_fabrica',
        'deposito_id',
    ];

    protected $casts = [
        'vuelve_stock' => 'boolean',
        'activo' => 'boolean',
        'aplica_fabrica' => 'boolean',
        'orden' => 'integer',
        'deposito_id' => 'integer',
    ];

    public function deposito(): BelongsTo
    {
        return $this->belongsTo(Depmae::class, 'deposito_id');
    }
}
