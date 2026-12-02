<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Models\Compras\Actividad_Arca_Retencion_Ganancia;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoCortesSupport;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query única del workbench del mapeo actividad ARCA → ganancias (pantalla, export, cortes).
 * Tabla de configuración: no tiene empresa, no se filtra por empresas asignadas.
 */
final class ActividadArcaRetencionGananciaListadoQuery
{
    private const T = ActividadArcaRetencionGananciaListadoColumnas::TABLA;

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function filtrada(array $filtros, bool $conOrden = true): Builder
    {
        $query = Actividad_Arca_Retencion_Ganancia::query()
            ->select([
                self::T.'.*',
                'retencionganancia.codigo as codigoretencion',
                'retencionganancia.nombre as nombreretencion',
            ])
            ->leftJoin('retencionganancia', 'retencionganancia.id', '=', self::T.'.retencionganancia_id');

        ActividadArcaRetencionGananciaListadoFiltros::aplicar($query, $filtros);
        if ($conOrden) {
            ActividadArcaRetencionGananciaListadoFiltros::aplicarOrden($query, $filtros);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection<int, Actividad_Arca_Retencion_Ganancia>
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
        $cantidad = (int) $query->selectRaw('COUNT(*) as cantidad')->value('cantidad');

        return ['total' => $cantidad];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function cortes(array $filtros): array
    {
        $campos = ActividadArcaRetencionGananciaListadoFiltros::camposOrdenables();

        return ListadoCortesSupport::calcular(
            self::filtrada($filtros, false),
            ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos),
            $campos,
            self::T.'.id',
            static fn (object $row, string $key): string => ActividadArcaRetencionGananciaListadoColumnas::valorCelda($row, $key),
            static fn (string $key): ?array => ActividadArcaRetencionGananciaListadoColumnas::sqlAgrupacion($key),
            ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
                ActividadArcaRetencionGananciaListadoColumnas::RECURSO,
                ActividadArcaRetencionGananciaListadoColumnas::catalogoActivo()
            ),
            ActividadArcaRetencionGananciaListadoColumnas::medidasActivas()
        );
    }
}
