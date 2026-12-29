<?php

namespace App\Support\Stock;

use App\Models\Stock\Articulo;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use Illuminate\Support\Facades\Auth;

class ArticuloUltimoCreatePrefill
{
    private const CAMPOS_VACIOS = [
        'id',
        'sku',
        // Vínculo compra → insumo: es propio de cada artículo; copiado, manda stock y costo a otro insumo.
        'skualternativo',
        'descripcion',
        'detalle',
        'leyenda',
        'foto',
        'created_at',
        'updated_at',
    ];

    /**
     * Configuración general. Sin fila: apagado en Interforming, encendido en el resto.
     */
    public static function habilitado(): bool
    {
        return ParametroSistemaSupport::boolean(
            ParametroSistemaSupport::CLAVE_ARTICULO_ALTA_PRECARGA_ULTIMO,
            ! EntornoEmpresaSupport::esInterforming()
        );
    }

    public static function cargarProductoPrefill(): Articulo
    {
        if (! self::habilitado()) {
            return new Articulo;
        }

        $userId = Auth::id();
        if (! $userId) {
            return new Articulo;
        }

        $ultimo = Articulo::query()
            ->whereHas('articulo_estados', function ($q) use ($userId) {
                $q->where('usuario_id', $userId)
                    ->where('observacion', 'Alta de Artículo');
            })
            ->with('articulo_cuentacontables.cuentacontables')
            ->orderByDesc('id')
            ->first();

        if (! $ultimo) {
            return new Articulo;
        }

        $producto = new Articulo;
        $attrs = collect($ultimo->getAttributes())
            ->except(self::CAMPOS_VACIOS)
            ->all();
        $producto->forceFill($attrs);
        $producto->setRelation('articulo_cuentacontables', $ultimo->articulo_cuentacontables);
        $producto->setRelation('articulo_archivos', collect());

        return $producto;
    }
}
