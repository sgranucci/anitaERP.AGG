<?php

declare(strict_types=1);

namespace App\Repositories\Contable;

use App\Models\Contable\AjusteCostoTito;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Contable\AjusteCostoTitoListadoFiltros;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AjusteCostoTitoRepository
{
    public function __construct(
        private readonly EmpresaRepositoryInterface $empresaRepository,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return LengthAwarePaginator<int, AjusteCostoTito>|Collection<int, AjusteCostoTito>
     */
    public function leeListado(array $filtros, bool $paginar = true)
    {
        $query = AjusteCostoTito::query()
            ->select('ajuste_costo_tito.*')
            ->leftJoin('articulo', 'articulo.id', '=', 'ajuste_costo_tito.articulo_id')
            ->leftJoin('empresa', 'empresa.id', '=', 'ajuste_costo_tito.empresa_id')
            ->with([
                'empresa:id,nombre',
                'articulo:id,sku,descripcion',
                'asiento:id,numeroasiento,fecha',
                'usuario:id,nombre,usuario',
            ]);

        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'ajuste_costo_tito.empresa_id');

        if (AjusteCostoTitoListadoFiltros::tieneCriteriosAplicados($filtros)
            || (int) ($filtros['empresa_id'] ?? 0) > 0
            || trim((string) ($filtros['estado'] ?? '')) !== ''
            || trim((string) ($filtros['fecha_desde'] ?? '')) !== ''
            || trim((string) ($filtros['fecha_hasta'] ?? '')) !== ''
        ) {
            AjusteCostoTitoListadoFiltros::aplicar($query, $filtros);
        }

        $query->orderByDesc('ajuste_costo_tito.fecha')->orderByDesc('ajuste_costo_tito.id');

        return $paginar ? $query->paginate(15) : $query->get();
    }

    public function findConDetalle(int $id): AjusteCostoTito
    {
        return AjusteCostoTito::query()
            ->with([
                'empresa:id,nombre',
                'articulo:id,sku,descripcion',
                'cuentaDebe:id,codigo,nombre',
                'cuentaHaber:id,codigo,nombre',
                'asiento:id,numeroasiento,fecha,observacion',
                'usuario:id,nombre,usuario',
                'coms.recepcion:id,numerorecepcion,fecha',
                'tras.lineaTra.transferencias:id,codigo,fecha',
            ])
            ->findOrFail($id);
    }
}
