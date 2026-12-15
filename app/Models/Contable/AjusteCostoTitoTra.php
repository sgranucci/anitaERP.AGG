<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Stock\Transferencia_Mercaderia_Articulo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class AjusteCostoTitoTra extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'ajuste_costo_tito_tra';

    protected $fillable = [
        'ajuste_costo_tito_id',
        'transferencia_mercaderia_articulo_id',
        'precio_antes',
        'precio_despues',
        'aplicado',
    ];

    protected $casts = [
        'precio_antes' => 'float',
        'precio_despues' => 'float',
        'aplicado' => 'boolean',
    ];

    public function ajuste(): BelongsTo
    {
        return $this->belongsTo(AjusteCostoTito::class, 'ajuste_costo_tito_id');
    }

    public function lineaTra(): BelongsTo
    {
        return $this->belongsTo(Transferencia_Mercaderia_Articulo::class, 'transferencia_mercaderia_articulo_id');
    }
}
