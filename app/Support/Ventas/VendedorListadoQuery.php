<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Ventas\Vendedor;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoCortesSupport;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query única del workbench de vendedores (pantalla, export, cortes).
 * Siempre restringida a las empresas asignadas al usuario.
 */
final class VendedorListadoQuery
{
    private const T = VendedorListadoColumnas::TABLA;

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function filtrada(array $filtros, bool $conOrden = true): Builder
    {
        $query = Vendedor::query()
            ->select([
                self::T.'.*',
                'empresa.nombre as nombreempresa',
            ])
            ->leftJoin('empresa', 'empresa.id', '=', self::T.'.empresa_id')
            ->with(['vendedorasociados.vendedorasociados']);

        // Vendedores sin empresa (vend_empresa = 0 en Anita) son de todas: no se ocultan.
        app(EmpresaRepositoryInterface::class)
            ->aplicarFiltroEmpresasAsignadas($query, self::T.'.empresa_id', true);

        VendedorListadoFiltros::aplicar($query, $filtros);
        if ($conOrden) {
            VendedorListadoFiltros::aplicarOrden($query, $filtros);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection<int, Vendedor>
     */
    public static function lee(array $filtros, bool $paginar)
    {
        $query = self::filtrada($filtros);
        if (! $paginar) {
            return $query->get();
        }
        $perPage = (int) ($filtros['_per_page'] ?? 25);

        return $query->paginate($perPage > 0 ? $perPage : 25);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{total: int}
     */
    public static function resumen(array $filtros): array
    {
        $query = self::filtrada($filtros, false);
        $query->getQuery()->columns = null;
        $query->setEagerLoads([]);
        $cantidad = (int) $query->selectRaw('COUNT(*) as cantidad')->value('cantidad');

        return ['total' => $cantidad];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function cortes(array $filtros): array
    {
        $campos = VendedorListadoFiltros::camposOrdenables();

        return ListadoCortesSupport::calcular(
            self::filtrada($filtros, false),
            ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos),
            $campos,
            self::T.'.id',
            static fn (object $row, string $key): string => VendedorListadoColumnas::valorCelda($row, $key),
            static fn (string $key): ?array => VendedorListadoColumnas::sqlAgrupacion($key),
            ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
                VendedorListadoColumnas::RECURSO,
                VendedorListadoColumnas::catalogoActivo()
            ),
            VendedorListadoColumnas::medidasActivas()
        );
    }
}
