<?php

declare(strict_types=1);

namespace App\Models\Contable;

use App\Models\Configuracion\Empresa;
use App\Models\Seguridad\Usuario;
use App\Models\Stock\Articulo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class AjusteCostoTito extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'ajuste_costo_tito';

    protected $fillable = [
        'empresa_id',
        'articulo_id',
        'fecha',
        'importe',
        'sentido',
        'cuentacontable_debe_id',
        'cuentacontable_haber_id',
        'asiento_id',
        'usuario_id',
        'estado',
        'observacion',
    ];

    protected $casts = [
        'fecha' => 'date',
        'importe' => 'float',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function articulo(): BelongsTo
    {
        return $this->belongsTo(Articulo::class, 'articulo_id');
    }

    public function asiento(): BelongsTo
    {
        return $this->belongsTo(Asiento::class, 'asiento_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function cuentaDebe(): BelongsTo
    {
        return $this->belongsTo(Cuentacontable::class, 'cuentacontable_debe_id');
    }

    public function cuentaHaber(): BelongsTo
    {
        return $this->belongsTo(Cuentacontable::class, 'cuentacontable_haber_id');
    }

    public function coms(): HasMany
    {
        return $this->hasMany(AjusteCostoTitoCom::class, 'ajuste_costo_tito_id');
    }

    public function tras(): HasMany
    {
        return $this->hasMany(AjusteCostoTitoTra::class, 'ajuste_costo_tito_id');
    }
}
