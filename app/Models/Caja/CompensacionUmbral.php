<?php

namespace App\Models\Caja;

use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class CompensacionUmbral extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'compensacion_umbral';

    protected $fillable = [
        'empresa_id',
        'moneda_id',
        'monto_desde',
    ];

    protected $casts = [
        'monto_desde' => 'decimal:4',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class, 'moneda_id');
    }
}
