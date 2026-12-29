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
     *   totales_por_origen:array<string,array{cantidad:float,neto_gravado:float,cantidad_detalle:int}>,
     *   modo:string,
     *   origenes_columnas:list<string>,
     *   periodo_texto:string,
     *   origen_texto:string,
     *   subtitulo:string,
     *   nombreempresa:string,
     *   nombres_empresa:list<string>
     * }
     */
    public function generar(array $filtros): array
    {
        $origenes = EstadisticaVentasLineaArticulosListadoFiltros::origenesDe($filtros);
        $comparado = count($origenes) > 1;

        $datosPorOrigen = [];
        $totalesPorOrigen = [];
        foreach ($origenes as $origen) {
            $pvIds = VentaOrigenPuntoventaSupport::puntoventaIds($origen);
            $datos = $this->query->filasAgregadas($filtros, $pvIds);
            $datosPorOrigen[$origen] = $datos;
            $totalesPorOrigen[$origen] = self::totalesVacios();
            foreach ($datos as $row) {
                self::acumular($totalesPorOrigen[$origen], $row);
            }
        }

        if ($comparado) {
            [$filas, $totalGeneral] = $this->armarFilasComparadas($origenes, $datosPorOrigen);
        } else {
            [$filas, $totalGeneral] = $this->armarFilasSimples($origenes[0] ?? VentaOrigenPuntoventaSupport::ORIGEN_FABRICA, $datosPorOrigen[$origenes[0] ?? ''] ?? []);
        }

        $empresa = (string) (config('app.empresa') ?: '');

        return [
            'filas' => $filas,
            'totales' => [
                'cantidad' => round((float) $totalGeneral['cantidad'], 4),
                'neto_gravado' => round((float) $totalGeneral['neto_gravado'], 2),
                'cantidad_detalle' => (int) $totalGeneral['cantidad_detalle'],
            ],
            'totales_por_origen' => $totalesPorOrigen,
            'modo' => $comparado ? 'comparado' : 'simple',
            'origenes_columnas' => $origenes,
            'periodo_texto' => EstadisticaVentasLineaArticulosListadoFiltros::formatearPeriodoTexto($filtros),
            'origen_texto' => EstadisticaVentasLineaArticulosListadoFiltros::etiquetaOrigenes($origenes),
            'subtitulo' => EstadisticaVentasLineaArticulosListadoFiltros::subtituloFiltros($filtros),
            'nombreempresa' => $empresa,
            'nombres_empresa' => $empresa !== '' ? [$empresa] : [],
        ];
    }

    /**
     * @param  list<object>  $datos
     * @return array{0:list<array<string,mixed>>,1:array{cantidad:float,neto_gravado:float,cantidad_detalle:int}}
     */
    private function armarFilasSimples(string $origen, array $datos): array
    {
        $filas = [];
        $totalGeneral = self::totalesVacios();
        if ($datos === []) {
            return [$filas, $totalGeneral];
        }

        $lineaActual = null;
        $metaLinea = ['linea_id' => 0, 'codigolinea' => '', 'nombrelinea' => ''];
        $subtotal = self::totalesVacios();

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
            self::acumular($totalGeneral, $row);
        }

        if ($lineaActual !== null) {
            $filas[] = self::filaSubtotalLinea($metaLinea, $subtotal);
        }
        $filas[] = self::filaTotalFinal($totalGeneral);

        return [$filas, $totalGeneral];
    }

    /**
     * Una fila por artículo, con cantidad/neto de cada origen y el total.
     *
     * @param  list<string>  $origenes
     * @param  array<string, list<object>>  $datosPorOrigen
     * @return array{0:list<array<string,mixed>>,1:array{cantidad:float,neto_gravado:float,cantidad_detalle:int}}
     */
    private function armarFilasComparadas(array $origenes, array $datosPorOrigen): array
    {
        $articulos = [];
        foreach ($origenes as $origen) {
            foreach ($datosPorOrigen[$origen] ?? [] as $row) {
                $clave = (int) $row->linea_id.'|'.(int) $row->articulo_id;
                if (! isset($articulos[$clave])) {
                    $articulos[$clave] = [
                        'linea_id' => (int) $row->linea_id,
                        'codigolinea' => (string) $row->codigolinea,
                        'nombrelinea' => (string) $row->nombrelinea,
                        'articulo_id' => (int) $row->articulo_id,
                        'sku' => (string) $row->sku,
                        'descripcion' => (string) $row->descripcion,
                        'cantidades' => [],
                        'netos' => [],
                    ];
                    foreach ($origenes as $claveOrigen) {
                        $articulos[$clave]['cantidades'][$claveOrigen] = 0.0;
                        $articulos[$clave]['netos'][$claveOrigen] = 0.0;
                    }
                }
                $articulos[$clave]['cantidades'][$origen] = (float) $row->cantidad;
                $articulos[$clave]['netos'][$origen] = (float) $row->neto_gravado;
            }
        }

        uasort($articulos, static function (array $a, array $b): int {
            $codA = $a['codigolinea'] !== '' ? $a['codigolinea'] : 'zzzz';
            $codB = $b['codigolinea'] !== '' ? $b['codigolinea'] : 'zzzz';
            $cmp = $codA <=> $codB;
            if ($cmp !== 0) {
                return $cmp;
            }

            return $a['sku'] <=> $b['sku'];
        });

        $filas = [];
        $totalGeneral = self::totalesComparadosVacios($origenes);
        if ($articulos === []) {
            return [$filas, self::totalesVacios()];
        }

        $lineaActual = null;
        $metaLinea = ['linea_id' => 0, 'codigolinea' => '', 'nombrelinea' => ''];
        $subtotal = self::totalesComparadosVacios($origenes);

        foreach ($articulos as $art) {
            $claveLinea = (int) $art['linea_id'].'|'.$art['codigolinea'];
            if ($lineaActual !== null && $claveLinea !== $lineaActual) {
                $filas[] = self::filaSubtotalLineaComparada($metaLinea, $subtotal, $origenes);
                $subtotal = self::totalesComparadosVacios($origenes);
            }
            if ($claveLinea !== $lineaActual) {
                $lineaActual = $claveLinea;
                $metaLinea = [
                    'linea_id' => (int) $art['linea_id'],
                    'codigolinea' => (string) $art['codigolinea'],
                    'nombrelinea' => (string) $art['nombrelinea'],
                ];
            }

            $cantidad = 0.0;
            $neto = 0.0;
            foreach ($origenes as $origen) {
                $cantidad += (float) ($art['cantidades'][$origen] ?? 0);
                $neto += (float) ($art['netos'][$origen] ?? 0);
            }

            $filas[] = [
                'tipo_fila' => 'detalle',
                'linea_id' => (int) $art['linea_id'],
                'codigolinea' => (string) $art['codigolinea'],
                'nombrelinea' => (string) $art['nombrelinea'],
                'articulo_id' => (int) $art['articulo_id'],
                'sku' => (string) $art['sku'],
                'descripcion' => (string) $art['descripcion'],
                'cantidades' => $art['cantidades'],
                'netos' => $art['netos'],
                'cantidad' => round($cantidad, 4),
                'neto_gravado' => round($neto, 2),
            ];

            self::acumularComparado($subtotal, $art, $origenes);
            self::acumularComparado($totalGeneral, $art, $origenes);
        }

        if ($lineaActual !== null) {
            $filas[] = self::filaSubtotalLineaComparada($metaLinea, $subtotal, $origenes);
        }
        $filas[] = [
            'tipo_fila' => 'total_final',
            'cantidades' => $totalGeneral['cantidades'],
            'netos' => $totalGeneral['netos'],
            'cantidad' => round((float) $totalGeneral['cantidad'], 4),
            'neto_gravado' => round((float) $totalGeneral['neto_gravado'], 2),
        ];

        return [$filas, [
            'cantidad' => (float) $totalGeneral['cantidad'],
            'neto_gravado' => (float) $totalGeneral['neto_gravado'],
            'cantidad_detalle' => (int) $totalGeneral['cantidad_detalle'],
        ]];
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

    /**
     * @param  list<string>  $origenes
     * @return array{cantidad:float,neto_gravado:float,cantidad_detalle:int,cantidades:array<string,float>,netos:array<string,float>}
     */
    private static function totalesComparadosVacios(array $origenes): array
    {
        $cantidades = [];
        $netos = [];
        foreach ($origenes as $origen) {
            $cantidades[$origen] = 0.0;
            $netos[$origen] = 0.0;
        }

        return [
            'cantidad' => 0.0,
            'neto_gravado' => 0.0,
            'cantidad_detalle' => 0,
            'cantidades' => $cantidades,
            'netos' => $netos,
        ];
    }

    /**
     * @param  array{cantidad:float,neto_gravado:float,cantidad_detalle:int,cantidades:array<string,float>,netos:array<string,float>}  $acc
     * @param  array<string, mixed>  $art
     * @param  list<string>  $origenes
     */
    private static function acumularComparado(array &$acc, array $art, array $origenes): void
    {
        foreach ($origenes as $origen) {
            $cant = (float) ($art['cantidades'][$origen] ?? 0);
            $neto = (float) ($art['netos'][$origen] ?? 0);
            $acc['cantidades'][$origen] += $cant;
            $acc['netos'][$origen] += $neto;
            $acc['cantidad'] += $cant;
            $acc['neto_gravado'] += $neto;
        }
        $acc['cantidad_detalle']++;
    }

    /**
     * @param  array{linea_id:int,codigolinea:string,nombrelinea:string}  $meta
     * @param  array{cantidad:float,neto_gravado:float,cantidad_detalle:int,cantidades:array<string,float>,netos:array<string,float>}  $totales
     * @param  list<string>  $origenes
     * @return array<string, mixed>
     */
    private static function filaSubtotalLineaComparada(array $meta, array $totales, array $origenes): array
    {
        $cantidades = [];
        $netos = [];
        foreach ($origenes as $origen) {
            $cantidades[$origen] = round((float) ($totales['cantidades'][$origen] ?? 0), 4);
            $netos[$origen] = round((float) ($totales['netos'][$origen] ?? 0), 2);
        }

        return [
            'tipo_fila' => 'subtotal_linea',
            'linea_id' => (int) $meta['linea_id'],
            'codigolinea' => (string) $meta['codigolinea'],
            'nombrelinea' => (string) $meta['nombrelinea'],
            'cantidades' => $cantidades,
            'netos' => $netos,
            'cantidad' => round((float) $totales['cantidad'], 4),
            'neto_gravado' => round((float) $totales['neto_gravado'], 2),
        ];
    }
}
