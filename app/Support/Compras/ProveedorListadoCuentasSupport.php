<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Support\Database\SqlDialectSupport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Cuentas contables del proveedor en el listado.
 *
 * Cada FK (moneda nacional, moneda extranjera, compras) se une a cuentacontable
 * y se muestra como «código — nombre». El join queda siempre: la consulta
 * avanzada filtra por esa etiqueta aunque la columna no esté visible.
 */
final class ProveedorListadoCuentasSupport
{
    /** @var array<string, array{fk: string, alias: string}> */
    public const CUENTAS = [
        'cuentacontable' => ['fk' => 'cuentacontable_id', 'alias' => 'cta_prov'],
        'cuentacontableme' => ['fk' => 'cuentacontableme_id', 'alias' => 'cta_prov_me'],
        'cuentacontablecompra' => ['fk' => 'cuentacontablecompra_id', 'alias' => 'cta_prov_compra'],
    ];

    /**
     * @param  Builder<\App\Models\Compras\Proveedor>  $query
     */
    public static function aplicar(Builder $query): void
    {
        foreach (self::CUENTAS as $key => $meta) {
            $alias = $meta['alias'];
            $query->leftJoinSub(
                self::subconsulta(),
                $alias,
                $alias.'.id',
                '=',
                'proveedor.'.$meta['fk']
            );
            $query->addSelect($alias.'.etiqueta as '.$key);
        }
    }

    private static function subconsulta(): QueryBuilder
    {
        $etiqueta = SqlDialectSupport::concatenar(
            SqlDialectSupport::textoOVacio('cuentacontable.codigo'),
            "' — '",
            SqlDialectSupport::textoOVacio('cuentacontable.nombre')
        );

        return DB::table('cuentacontable')
            ->select('cuentacontable.id')
            ->selectRaw($etiqueta.' as etiqueta');
    }
}
