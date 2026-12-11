<?php

namespace App\Support\Stock;

use App\ApiAnita;
use App\Models\Stock\StkmovAgrupacionComprobante;
use Illuminate\Support\Facades\DB;

/**
 * Kilos vendidos totales por agrupación (Anita l-stkmovint.c).
 *
 * Suma stkmov de Villafranca + Bierzo. Solo comprobantes de venta configurados
 * (misma tabla que el informe de Marcela). El saldo es kilos firmados:
 * FAC suma, NCD resta.
 */
final class StkmovIntAgrupacionReporteSupport
{
    /**
     * @param  array{fecha_desde?: string, fecha_hasta?: string}  $filtros
     * @return array{
     *   filas: list<array<string, mixed>>,
     *   totales: array<string, float|int|string>,
     *   aviso: string
     * }
     */
    public static function consultar(array $filtros): array
    {
        $desde = (string) ($filtros['fecha_desde'] ?? '');
        $hasta = (string) ($filtros['fecha_hasta'] ?? '');
        if ($desde === '' || $hasta === '') {
            throw new \InvalidArgumentException('Indique desde y hasta fecha.');
        }

        $signos = StkmovAgrupacionComprobante::mapaSignos();
        if ($signos === []) {
            throw new \InvalidArgumentException('No hay comprobantes configurados para este reporte.');
        }

        $villa = self::leerAnita(StkmovIntMailSupport::pathVillafranca(), $desde, $hasta, $signos);
        $bierzo = self::leerAnita(StkmovIntMailSupport::pathBierzo(), $desde, $hasta, $signos);
        $articulos = self::articulosPorSku(array_keys($villa['por_sku'] + $bierzo['por_sku']));
        $presentacion = self::presentar($villa['por_sku'], $bierzo['por_sku'], $articulos);

        $avisos = [];
        if ($villa['error'] !== '') {
            $avisos[] = 'Villafranca: '.$villa['error'];
        }
        if ($bierzo['error'] !== '') {
            $avisos[] = 'Bierzo: '.$bierzo['error'];
        }

        return [
            'filas' => $presentacion['filas'],
            'totales' => [
                'articulos' => $presentacion['articulos'],
                'saldo' => $presentacion['saldo'],
                'importe' => $presentacion['importe'],
                'lineas_villafranca' => $villa['usadas'],
                'lineas_bierzo' => $bierzo['usadas'],
                'comprobantes' => implode(', ', array_keys($signos)),
            ],
            'aviso' => implode(' · ', $avisos),
        ];
    }

    /**
     * @param  array<string, int>  $signos
     * @return array{por_sku: array<string, array<string, float|int>>, usadas: int, error: string}
     */
    private static function leerAnita(string $pathSistema, string $desde, string $hasta, array $signos): array
    {
        $vacio = ['por_sku' => [], 'usadas' => 0, 'error' => ''];
        if ($pathSistema === '') {
            $vacio['error'] = 'Sin path_sistema';

            return $vacio;
        }

        $partes = [];
        foreach (array_keys($signos) as $codigo) {
            if (! preg_match('/^[A-Z0-9]{1,3}$/', $codigo)) {
                continue;
            }
            $partes[] = 'stkv_tipo = "'.$codigo.'"';
        }
        if ($partes === []) {
            return $vacio;
        }

        $ymdDesde = (int) str_replace('-', '', $desde);
        $ymdHasta = (int) str_replace('-', '', $hasta);
        $sql = 'SELECT stkv_articulo, stkv_tipo,'
            .' SUM(stkv_cantidad) AS kilos,'
            .' SUM(stkv_cantidad * stkv_precio * (1 - stkv_descuento / 100) * (1 - stkv_dto_gral / 100)) AS importe'
            .' FROM stkmov'
            .' WHERE stkv_fecha >= '.$ymdDesde.' AND stkv_fecha <= '.$ymdHasta
            .' AND ('.implode(' OR ', $partes).')'
            .' GROUP BY stkv_articulo, stkv_tipo';

        try {
            $raw = (new ApiAnita)->apiCall([
                'acc' => 'customSql',
                'campos' => 'stkv_articulo,stkv_tipo,kilos,importe',
                'customSql' => $sql,
                'sistema' => 'ventas',
                'path_sistema' => $pathSistema,
            ]);
        } catch (\Throwable $e) {
            $vacio['error'] = $e->getMessage();

            return $vacio;
        }

        $error = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($error !== null && $error !== '') {
            $vacio['error'] = $error;

            return $vacio;
        }

        $porSku = [];
        $usadas = 0;
        foreach (ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
            $f = (array) $fila;
            $tipo = strtoupper(trim((string) ($f['stkv_tipo'] ?? '')));
            $signo = $signos[$tipo] ?? 0;
            if ($signo === 0) {
                continue;
            }
            $sku = StkmovAgrupacionReporteSupport::skuCorto((string) ($f['stkv_articulo'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $kilos = (float) ($f['kilos'] ?? 0) * $signo;
            $importe = (float) ($f['importe'] ?? 0) * $signo;
            if (! isset($porSku[$sku])) {
                $porSku[$sku] = ['kilos' => 0.0, 'importe' => 0.0, 'n' => 0];
            }
            $porSku[$sku]['kilos'] += $kilos;
            $porSku[$sku]['importe'] += $importe;
            $porSku[$sku]['n'] = (int) $porSku[$sku]['n'] + 1;
            $usadas++;
        }

        return [
            'por_sku' => $porSku,
            'usadas' => $usadas,
            'error' => '',
        ];
    }

    /**
     * @param  array<string, array<string, float|int>>  $villa
     * @param  array<string, array<string, float|int>>  $bierzo
     * @param  array<string, array{id: int, descripcion: string, categoria: string, categoria_nombre: string}>  $articulos
     * @return array{filas: list<array<string, mixed>>, articulos: int, saldo: float, importe: float}
     */
    private static function presentar(array $villa, array $bierzo, array $articulos): array
    {
        $skus = array_unique(array_merge(array_keys($villa), array_keys($bierzo)));
        $grupos = [];
        foreach ($skus as $sku) {
            $kg = (float) ($villa[$sku]['kilos'] ?? 0) + (float) ($bierzo[$sku]['kilos'] ?? 0);
            $imp = (float) ($villa[$sku]['importe'] ?? 0) + (float) ($bierzo[$sku]['importe'] ?? 0);
            if (abs($kg) < 0.0000001 && abs($imp) < 0.0001) {
                continue;
            }
            $art = $articulos[$sku] ?? null;
            $codigo = StkmovAgrupacionReporteSupport::codigoVisible((string) ($art['categoria'] ?? ''));
            if ($codigo === '') {
                $codigo = '—';
            }
            $nombre = (string) ($art['categoria_nombre'] ?? '');
            if (! isset($grupos[$codigo])) {
                $grupos[$codigo] = [
                    'nombre' => $nombre,
                    'kilos' => 0.0,
                    'importe' => 0.0,
                    'articulos' => [],
                ];
            }
            if ($grupos[$codigo]['nombre'] === '' && $nombre !== '') {
                $grupos[$codigo]['nombre'] = $nombre;
            }
            $grupos[$codigo]['articulos'][] = [
                'sku' => $sku,
                'sku_visible' => StkmovAgrupacionReporteSupport::skuAnita($sku),
                'articulo_id' => (int) ($art['id'] ?? 0),
                'descripcion' => (string) ($art['descripcion'] ?? ''),
                'kilos' => $kg,
                'importe' => $imp,
                'origen' => self::origen(
                    (int) ($villa[$sku]['n'] ?? 0) > 0,
                    (int) ($bierzo[$sku]['n'] ?? 0) > 0,
                ),
            ];
            $grupos[$codigo]['kilos'] += $kg;
            $grupos[$codigo]['importe'] += $imp;
        }

        ksort($grupos, SORT_STRING);
        $saldo = 0.0;
        $importe = 0.0;
        $cantidadArticulos = 0;
        foreach ($grupos as $grupo) {
            $saldo += $grupo['kilos'];
            $importe += $grupo['importe'];
            $cantidadArticulos += count($grupo['articulos']);
        }

        $filas = [];
        foreach ($grupos as $codigo => $grupo) {
            $filas[] = [
                'tipo' => 'grupo',
                'agrupacion' => $codigo,
                'agrupacion_nombre' => $grupo['nombre'],
                'texto' => 'Agrupación '.$codigo.($grupo['nombre'] !== '' ? ' '.$grupo['nombre'] : ''),
            ];
            $arts = $grupo['articulos'];
            usort($arts, static function (array $a, array $b): int {
                $na = ctype_digit((string) $a['sku']) ? (int) $a['sku'] : null;
                $nb = ctype_digit((string) $b['sku']) ? (int) $b['sku'] : null;
                if ($na !== null && $nb !== null && $na !== $nb) {
                    return $na <=> $nb;
                }

                return strcmp((string) $a['sku'], (string) $b['sku']);
            });
            foreach ($arts as $art) {
                $filas[] = self::filaNumero('articulo', $codigo, $grupo['nombre'], $art, $saldo, $importe);
            }
            $filas[] = self::filaNumero('total_grupo', $codigo, $grupo['nombre'], [
                'sku' => '',
                'sku_visible' => '',
                'articulo_id' => 0,
                'descripcion' => '',
                'kilos' => $grupo['kilos'],
                'importe' => $grupo['importe'],
                'origen' => '',
            ], $saldo, $importe);
        }

        if ($filas !== []) {
            $filas[] = self::filaNumero('total', '', '', [
                'sku' => '',
                'sku_visible' => '',
                'articulo_id' => 0,
                'descripcion' => '',
                'kilos' => $saldo,
                'importe' => $importe,
                'origen' => '',
            ], $saldo, $importe);
        }

        return [
            'filas' => $filas,
            'articulos' => $cantidadArticulos,
            'saldo' => round($saldo, 4),
            'importe' => round($importe, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $art
     * @return array<string, mixed>
     */
    private static function filaNumero(string $tipo, string $codigo, string $nombre, array $art, float $saldo, float $importe): array
    {
        $kg = (float) $art['kilos'];
        $imp = (float) $art['importe'];
        $pImp = abs($importe) > 0.0000001 ? $imp / $importe * 100 : 0.0;
        $pKilo = abs($saldo) > 0.0000001 ? $kg / $saldo * 100 : 0.0;
        $cociente = abs($pKilo) > 0.0000001 ? $pImp / $pKilo : null;
        $texto = match ($tipo) {
            'total_grupo' => 'Total agr. '.$codigo.($nombre !== '' ? ' '.$nombre : ''),
            'total' => 'Total general',
            default => '',
        };

        return [
            'tipo' => $tipo,
            'agrupacion' => $codigo,
            'agrupacion_nombre' => $nombre,
            'texto' => $texto,
            'sku' => (string) $art['sku'],
            'sku_visible' => (string) $art['sku_visible'],
            'articulo_id' => (int) $art['articulo_id'],
            'descripcion' => (string) $art['descripcion'],
            'saldo' => $kg,
            'p_imp' => $tipo === 'total' ? null : $pImp,
            'p_kilo' => $tipo === 'total' ? null : $pKilo,
            'cociente' => $tipo === 'total' ? null : $cociente,
            'origen' => (string) $art['origen'],
        ];
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, array{id: int, descripcion: string, categoria: string, categoria_nombre: string}>
     */
    private static function articulosPorSku(array $skus): array
    {
        $skus = array_values(array_unique(array_filter($skus, static fn ($s) => $s !== '')));
        if ($skus === []) {
            return [];
        }

        $out = [];
        foreach (array_chunk($skus, 400) as $lote) {
            $variantes = [];
            foreach ($lote as $sku) {
                $variantes[] = $sku;
                if (ctype_digit($sku)) {
                    $variantes[] = str_pad($sku, 13, '0', STR_PAD_LEFT);
                }
            }
            $variantes = array_values(array_unique($variantes));
            $rows = DB::table('articulo as a')
                ->leftJoin('categoria as c', 'c.id', '=', 'a.categoria_id')
                ->whereIn('a.sku', $variantes)
                ->get(['a.id', 'a.sku', 'a.descripcion', 'c.codigo as categoria', 'c.nombre as categoria_nombre']);
            foreach ($rows as $row) {
                $sku = StkmovAgrupacionReporteSupport::skuCorto((string) $row->sku);
                if ($sku === '' || isset($out[$sku])) {
                    continue;
                }
                $out[$sku] = [
                    'id' => (int) $row->id,
                    'descripcion' => trim((string) $row->descripcion),
                    'categoria' => trim((string) ($row->categoria ?? '')),
                    'categoria_nombre' => trim((string) ($row->categoria_nombre ?? '')),
                ];
            }
        }

        return $out;
    }

    private static function origen(bool $villa, bool $bierzo): string
    {
        if ($villa && $bierzo) {
            return 'Villafranca+Bierzo';
        }
        if ($villa) {
            return 'Villafranca';
        }

        return 'Bierzo';
    }
}
