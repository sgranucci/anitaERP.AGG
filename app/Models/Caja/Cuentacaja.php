<?php

namespace App\Models\Caja;

use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use App\Models\Contable\Cuentacontable;
use App\Traits\Caja\CuentacajaTrait;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Cuentacaja extends Model implements Auditable
{
    use CuentacajaTrait;
    use \OwenIt\Auditing\Auditable;

    public const MENSAJE_NO_OPERATIVA = 'La cuenta de caja no está operativa.';

    protected $fillable = ['nombre', 'descripcion_operaciones', 'orden', 'codigo', 'tipocuenta', 'es_tarjeta',
        'visible_cierre_caja', 'operativa', 'sin_retenciones',
        'banco_id', 'empresa_id', 'cuentacontable_id', 'moneda_id', 'cbu', 'cuenta_interbanking'];

    protected $table = 'cuentacaja';

    protected $casts = [
        'orden' => 'integer',
        'es_tarjeta' => 'boolean',
        'visible_cierre_caja' => 'boolean',
        'operativa' => 'boolean',
        'sin_retenciones' => 'boolean',
    ];

    protected $attributes = [
        'orden' => 0,
        'es_tarjeta' => false,
        'visible_cierre_caja' => false,
        'operativa' => true,
        'sin_retenciones' => false,
    ];

    /**
     * Tarjeta / medio con Nº de cupón o transacción (POS Local, etc.).
     */
    public function pideCupon(): bool
    {
        return (bool) $this->es_tarjeta;
    }

    public function esOperativa(): bool
    {
        return (bool) $this->operativa;
    }

    /**
     * Orden de pago con esta cuenta: sin retenciones y sin otros medios de pago.
     */
    public function pagaSinRetenciones(): bool
    {
        return (bool) $this->sin_retenciones;
    }

    /**
     * Cuentas que se pueden elegir en un movimiento nuevo.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<self>  $query
     * @param  list<int>  $incluirIds  Documentos ya grabados: el id sigue visible.
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public function scopeParaElegir($query, array $incluirIds = [])
    {
        $tabla = $query->getModel()->getTable();
        $incluirIds = array_values(array_unique(array_filter(
            array_map('intval', $incluirIds),
            static fn (int $id) => $id > 0
        )));

        if ($incluirIds === []) {
            return $query->where($tabla.'.operativa', true);
        }

        return $query->where(function ($q) use ($tabla, $incluirIds) {
            $q->where($tabla.'.operativa', true)->orWhereIn($tabla.'.id', $incluirIds);
        });
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<self>  $query
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public function scopeOperativa($query)
    {
        return $query->paraElegir();
    }

    /**
     * Etiqueta corta para pantallas operativas (rendición máquinas, etc.).
     * Usa descripcion_operaciones si está cargada; si no, el nombre maestro.
     */
    public function etiquetaOperaciones(): string
    {
        $desc = trim((string) ($this->descripcion_operaciones ?? ''));

        return $desc !== '' ? $desc : trim((string) ($this->nombre ?? ''));
    }

    public function bancos()
    {
        return $this->belongsTo(Banco::class, 'banco_id');
    }

    public function monedas()
    {
        return $this->belongsTo(Moneda::class, 'moneda_id');
    }

    public function empresas()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function cuentacontables()
    {
        return $this->belongsTo(Cuentacontable::class, 'cuentacontable_id');
    }

    public function usocuentacajas()
    {
        return $this->belongsToMany(Usocuentacaja::class, 'cuentacaja_usocuentacaja', 'cuentacaja_id', 'usocuentacaja_id')
            ->withPivot('orden');
    }

    /**
     * Cierre de caja: solo las cuentas con el tilde, en todas las instalaciones.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<self>  $query
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public function scopeVisibleEnCierreCaja($query)
    {
        return $query->where('visible_cierre_caja', true);
    }

    /**
     * Cuentas propias de la empresa o multiempresa (empresa_id null usable desde cualquier empresa).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<self>  $query
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public function scopeParaEmpresa($query, int $empresaId)
    {
        if ($empresaId <= 0) {
            return $query;
        }

        return $query->where(function ($q) use ($empresaId) {
            $q->where('empresa_id', $empresaId)->orWhereNull('empresa_id');
        });
    }

    public static function existeParaEmpresa(int $cuentacajaId, int $empresaId): bool
    {
        if ($cuentacajaId <= 0) {
            return false;
        }

        $query = static::query()->whereKey($cuentacajaId);

        return $empresaId > 0
            ? $query->paraEmpresa($empresaId)->exists()
            : $query->exists();
    }

    public function perteneceAEmpresa(int $empresaId): bool
    {
        if ($empresaId <= 0) {
            return true;
        }

        return $this->empresa_id === null || (int) $this->empresa_id === $empresaId;
    }
}
