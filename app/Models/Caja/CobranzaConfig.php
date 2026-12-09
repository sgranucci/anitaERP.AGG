<?php

namespace App\Models\Caja;

use App\Models\Configuracion\Empresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class CobranzaConfig extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'cobranza_config';

    protected $fillable = [
        'empresa_id',
        'grabacion',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
