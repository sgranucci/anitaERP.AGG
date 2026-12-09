<?php

namespace App\Services\Ventas;

use App\Queries\Ventas\EstadisticaVentasLineaArticulosQuery;
use App\Support\Ventas\EstadisticaVentasLineaArticulosListadoFiltros;
use App\Support\Ventas\Ferli\VentaOrigenPuntoventaSupport;
use Illuminate\Pagination\LengthAwarePaginator;

final class EstadisticaVentasLineaArticulosReporteService
{
    public function __construct(
        private readonly EstadisticaVentasLineaArticulosQuery $query,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{
     *   filas:list<array<string,mixed>>,
     *   totales:array<string,float|int>,
     *   periodo_texto:string,
     *   origen_texto:string,
     *   subtitulo:string,
     *   nombreempresa:string,
     *   nombres_empresa:list<string>
     * }
     */
    public function generar(array $filtros): array
    {
        $origenFiltro = VentaOrigenPuntoventaSupport::normalizarOrigen(
            (string) ($filtros['origen'] ?? VentaOrigenPuntoventaSupport::ORIGEN_TODOS)
        );
        $origenes = VentaOrigenPuntoventaSupport::origenesAConsultar($origenFiltro);

        $filas = [];
        $totalGeneral = self::totalesVacios();
        $hayDatos = false;

        foreach ($origenes as $origen) {
            $pvIds = VentaOrigenPuntoventaSupport::puntoventaIds($origen);
            $datos = $this->query->filasAgregadas($filtros, $pvIds);
            if ($datos === []) {
                continue;
            }
            $hayDatos = true;

            if (count($origenes) > 1) {
                $filas[] = [
                    'tipo_fila' => 'header_origen',
                    'origen' => $origen,
                    'origen_etiqueta' => VentaOrigenPuntoventaSupport::etiquetaOrigen($origen),
                ];
            }

            $lineaActual = null;
            $metaLinea = ['linea_id' => 0, 'codigolinea' => '', 'nombrelinea' => ''];
            $subtotal = self::totalesVacios();
            $totalOrigen = self::totalesVacios();

            foreach ($datos as $row) {
                $claveLinea = (int) $row->linea_id.'|'.$row->codigolinea;
                if ($lineaActual !== null && $claveLinea !== $lineaActual) {
                    $filas[] = self::filaSubtotalLinea($metaLinea, $subtotal);
                    $subtotal = self::totalesVacios();
                }
                if ($claveLinea !== $lineaActual) {
                    $lineaActual = $claveLinea;
                    $metaLinea = [
                        'linea_id' => (int) $row->linea_id,
                        'codigolinea' => (string) $row->codigolinea,
                        'nombrelinea' => (string) $row->nombrelinea,
                    ];
                }

                $filas[] = self::filaDetalle($row, $origen);
                self::acumular($subtotal, $row);
                self::acumular($totalOrigen, $row);
                self::acumular($totalGeneral, $row);
            }

            if ($lineaActual !== null) {
                $filas[] = self::filaSubtotalLinea($metaLinea, $subtotal);
            }

            if (count($origenes) > 1) {
                $filas[] = self::filaTotalOrigen($origen, $totalOrigen);
            }
        }

        if ($hayDatos) {
            $filas[] = self::filaTotalFinal($totalGeneral);
        }

        $empresa = (string) (config('app.empresa') ?: '');

        return [
            'filas' => $filas,
            'totales' => [
                'cantidad' => round((float) $totalGeneral['cantidad'], 4),
                'neto_gravado' => round((float) $totalGeneral['neto_gravado'], 2),
                'cantidad_detalle' => (int) $totalGeneral['cantidad_detalle'],
            ],
            'periodo_texto' => EstadisticaVentasLineaArticulosListadoFiltros::formatearPeriodoTexto($filtros),
            'origen_texto' => VentaOrigenPuntoventaSupport::etiquetaOrigen($origenFiltro),
            'subtitulo' => EstadisticaVentasLineaArticulosListadoFiltros::subtituloFiltros($filtros),
            'nombreempresa' => $empresa,
            'nombres_empresa' => $empresa !== '' ? [$empresa] : [],
        ];
    }

    /**
     * @param  list<array<string,mixed>>  $filas
     */
    public function paginarFilas(array $filas, int $perPage, int $page = 1): LengthAwarePaginator
    {
        $perPage = max(10, min(200, $perPage));
        $page = max(1, $page);
        $total = count($filas);
        $offset = ($page - 1) * $perPage;

        return new LengthAwarePaginator(
            array_slice($filas, $offset, $perPage),
            $total,
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        );
    }

    /**
     * @return array{cantidad:float,neto_gravado:float,cantidad_detalle:int}
     */
    private static function totalesVacios(): array
    {
        return [
            'cantidad' => 0.0,
            'neto_gravado' => 0.0,
            'cantidad_detalle' => 0,
        ];
    }

    /**
     * @param  array{cantidad:float,neto_gravado:float,cantidad_detalle:int}  $acc
     */
    private static function acumular(array &$acc, object $row): void
    {
        $acc['cantidad'] += (float) ($row->cantidad ?? 0);
        $acc['neto_gravado'] += (float) ($row->neto_gravado ?? 0);
        $acc['cantidad_detalle']++;
    }

    /**
     * @return array<string, mixed>
     */
    private static function filaDetalle(object $row, string $origen): array
    {
        return [
            'tipo_fila' => 'detalle',
            'origen' => $origen,
            'linea_id' => (int) $row->linea_id,
            'codigolinea' => (string) $row->codigolinea,
            'nombrelinea' => (string) $row->nombrelinea,
            'articulo_id' => (int) $row->articulo_id,
            'sku' => (string) $row->sku,
            'descripcion' => (string) $row->descripcion,
            'cantidad' => (float) $row->cantidad,
            'neto_gravado' => (float) $row->neto_gravado,
        ];
    }

    /**
     * @param  array{linea_id:int,codigolinea:string,nombrelinea:string}  $meta
     * @param  array{cantidad:float,neto_gravado:float,cantidad_detalle:int}  $totales
     * @return array<string, mixed>
     */
    private static function filaSubtotalLinea(array $meta, array $totales): array
    {
        return [
            'tipo_fila' => 'subtotal_linea',
            'linea_id' => (int) $meta['linea_id'],
            'codigolinea' => (string) $meta['codigolinea'],
            'nombrelinea' => (string) $meta['nombrelinea'],
            'cantidad' => round((float) $totales['cantidad'], 4),
            'neto_gravado' => round((float) $totales['neto_gravado'], 2),
        ];
    }

    /**
     * @param  array{cantidad:float,neto_gravado:float,cantidad_detalle:int}  $totales
     * @return array<string, mixed>
     */
    private static function filaTotalOrigen(string $origen, array $totales): array
    {
        return [
            'tipo_fila' => 'total_origen',
            'origen' => $origen,
            'origen_etiqueta' => VentaOrigenPuntoventaSupport::etiquetaOrigen($origen),
            'cantidad' => round((float) $totales['cantidad'], 4),
            'neto_gravado' => round((float) $totales['neto_gravado'], 2),
        ];
    }

    /**
     * @param  array{cantidad:float,neto_gravado:float,cantidad_detalle:int}  $totales
     * @return array<string, mixed>
     */
    private static function filaTotalFinal(array $totales): array
    {
        return [
            'tipo_fila' => 'total_final',
            'cantidad' => round((float) $totales['cantidad'], 4),
            'neto_gravado' => round((float) $totales['neto_gravado'], 2),
        ];
    }
}
