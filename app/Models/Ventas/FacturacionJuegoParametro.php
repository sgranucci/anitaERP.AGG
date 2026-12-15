<?php

declare(strict_types=1);

namespace App\Models\Ventas;

use App\Models\Caja\Cuentacaja;
use App\Models\Contable\Centrocosto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class FacturacionJuegoParametro extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'facturacion_juego_parametro';

    protected $fillable = [
        'tipo_gan_mesa',
        'tipo_per_mesa',
        'tipo_gan_slot',
        'tipo_per_slot',
        'tipo_gan_ruleta_el',
        'tipo_per_ruleta_el',
        'tipo_gan_online',
        'tipo_per_online',
        'sucursal_del_rio',
        'sucursal_betsur',
        'sucursal_apuestas',
        'cuentacaja_online_id',
        'centrocosto_del_rio_id',
        'centrocosto_betsur_id',
        'centrocosto_apuestas_id',
        'letra',
        'tipoasiento_abreviatura',
    ];

    protected $casts = [
        'sucursal_del_rio' => 'integer',
        'sucursal_betsur' => 'integer',
        'sucursal_apuestas' => 'integer',
        'cuentacaja_online_id' => 'integer',
        'centrocosto_del_rio_id' => 'integer',
        'centrocosto_betsur_id' => 'integer',
        'centrocosto_apuestas_id' => 'integer',
    ];

    public function cuentacajaOnline(): BelongsTo
    {
        return $this->belongsTo(Cuentacaja::class, 'cuentacaja_online_id');
    }

    public function centrocostoDelRio(): BelongsTo
    {
        return $this->belongsTo(Centrocosto::class, 'centrocosto_del_rio_id');
    }

    public function centrocostoBetsur(): BelongsTo
    {
        return $this->belongsTo(Centrocosto::class, 'centrocosto_betsur_id');
    }

    public function centrocostoApuestas(): BelongsTo
    {
        return $this->belongsTo(Centrocosto::class, 'centrocosto_apuestas_id');
    }
}
