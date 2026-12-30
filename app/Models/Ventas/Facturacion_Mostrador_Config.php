<?php

namespace App\Models\Ventas;

use App\Models\Caja\Tipotransaccion_Caja;
use App\Models\Caja\Usocuentacaja;
use App\Models\Configuracion\Empresa;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Facturacion_Mostrador_Config extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'facturacion_mostrador_config';

    protected $fillable = [
        'empresa_id',
        'cobranza_contado_habilitada',
        'contado_genera_cc_climov',
        'usocuentacaja_id',
        'tipotransaccion_caja_id',
        'tolerancia_redondeo',
    ];

    protected $casts = [
        'cobranza_contado_habilitada' => 'boolean',
        'contado_genera_cc_climov' => 'boolean',
        'tolerancia_redondeo' => 'float',
    ];

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function usocuentacaja()
    {
        return $this->belongsTo(Usocuentacaja::class, 'usocuentacaja_id');
    }

    public function tipotransaccionCaja()
    {
        return $this->belongsTo(Tipotransaccion_Caja::class, 'tipotransaccion_caja_id');
    }
}
