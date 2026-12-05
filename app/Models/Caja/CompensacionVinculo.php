<?php

namespace App\Models\Caja;

use App\Models\Compras\Proveedor;
use App\Models\Configuracion\Empresa;
use App\Models\Ventas\Cliente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class CompensacionVinculo extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'compensacion_vinculo';

    protected $fillable = [
        'empresa_id',
        'cliente_id',
        'proveedor_id',
        'activo',
        'observaciones',
    ];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function acuerdos(): HasMany
    {
        return $this->hasMany(CompensacionAcuerdo::class, 'vinculo_id');
    }

    public function acuerdoActivo(): ?CompensacionAcuerdo
    {
        $hoy = now()->toDateString();

        return $this->acuerdos()
            ->where('estado', CompensacionAcuerdo::ESTADO_ACTIVO)
            ->where('vigente_desde', '<=', $hoy)
            ->where(function ($q) use ($hoy) {
                $q->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>=', $hoy);
            })
            ->orderByDesc('id')
            ->first();
    }
}
