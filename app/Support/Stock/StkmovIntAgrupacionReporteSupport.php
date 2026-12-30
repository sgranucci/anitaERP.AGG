<?php

namespace App\Support\Stock;

use App\ApiAnita;
use Illuminate\Support\Facades\DB;

/**
 * Kilos vendidos totales (Anita l-stkmovint.c, formato Completo por agrupación).
 *
 * Suma stkmov de Villafranca + Bierzo, o de una sola línea si el filtro `linea`
 * lo pide. Entran todos los comprobantes de venta
 * (tcomp_oper_stk 2 y 3: facturas y notas de crédito), no la lista del informe
 * de Marcela. El saldo es salida − entrada + bonificación.
 *
 * Bonif. = kilos a precio 0 (tipos 01/02/03) + kilos del % de línea
 * (`cantidad × stkv_descuento / 100`) en ambos sistemas.
 */
final class StkmovIntAgrupacionReporteSupport
{
    /** @var list<string> */
    private const TIPOS_COMP_BONIFICACION = ['01', '02', '03'];

    /**
     * @param  array{fecha_desde?: string, fecha_hasta?: string, dto_cobro?: float|string, linea?: string}  $filtros
     * @return array{
     *   filas: list<array<string, mixed>>,
     *   totales: array<string, mixed>,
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

        $dto = StkmovIntAgrupacionReporteFiltros::dtoCobro($filtros['dto_cobro'] ?? null);
        $linea = StkmovIntAgrupacionReporteFiltros::linea($filtros['linea'] ?? null);
        $vacio = ['por_clave' => [], 'usadas' => 0, 'error' => ''];
        // Ambos: precio 0 + % descuento de línea como kilos bonificados.
        $villa = StkmovIntAgrupacionReporteFiltros::leeVillafranca($linea)
            ? self::leerAnita(StkmovIntMailSupport::pathVillafranca(), $desde, $hasta, true)
            : $vacio;
        $bierzo = StkmovIntAgrupacionReporteFiltros::leeBierzo($linea)
            ? self::leerAnita(StkmovIntMailSupport::pathBierzo(), $desde, $hasta, true)
            : $vacio;
        $claves = array_values(array_unique(array_merge(array_keys($villa['por_clave']), array_keys($bierzo['por_clave']))));
        $skus = [];
        foreach ($claves as $clave) {
            $skus[] = explode('|', $clave, 2)[1] ?? '';
        }
        $articulos = self::articulosPorSku($skus);
        $maestros = self::maestrosSegunLinea($linea, $skus);
        $nombres = self::nombresAgrupacion();
        $presentacion = self::presentar($villa['por_clave'], $bierzo['por_clave'], $articulos, $maestros, $nombres, $dto);

        $avisos = [];
        if ($villa['error'] !== '') {
            $avisos[] = 'Villafranca: '.$villa['error'];
        }
        if ($bierzo['error'] !== '') {
            $avisos[] = 'Bierzo: '.$bierzo['error'];
        }

        return [
            'filas' => $presentacion['filas'],
            'totales' => $presentacion['totales'] + [
                'dto_cobro' => $dto,
                'linea' => $linea,
                'lineas_villafranca' => $villa['usadas'],
                'lineas_bierzo' => $bierzo['usadas'],
            ],
            'aviso' => implode(' · ', $avisos),
        ];
    }

    /**
     * @return array{por_clave: array<string, array<string, float>>, usadas: int, error: string}
     */
    private static function leerAnita(string $pathSistema, string $desde, string $hasta, bool $descuentoEsKiloBonificado): array
    {
        $vacio = ['por_clave' => [], 'usadas' => 0, 'error' => ''];
        if ($pathSistema === '') {
            $vacio['error'] = 'Sin path_sistema';

            return $vacio;
        }

        $tipos = self::mapaVentas($pathSistema);
        if ($tipos === []) {
            $vacio['error'] = 'No se leyeron comprobantes de venta (t_comp).';

            return $vacio;
        }

        $partes = [];
        foreach (array_keys($tipos) as $codigo) {
            $partes[] = 'stkv_tipo = "'.$codigo.'"';
        }
        $ymdDesde = (int) str_replace('-', '', $desde);
        $ymdHasta = (int) str_replace('-', '', $hasta);
        $porClave = [];
        $usadas = 0;
        foreach ([true, false] as $soloPrecioCero) {
            $leido = self::consultarStkmov($pathSistema, $ymdDesde, $ymdHasta, $partes, $soloPrecioCero, $descuentoEsKiloBonificado);
            if ($leido['error'] !== '') {
                $vacio['error'] = $leido['error'];

                return $vacio;
            }
            foreach ($leido['filas'] as $fila) {
            $f = (array) $fila;
            $tipo = strtoupper(trim((string) ($f['stkv_tipo'] ?? '')));
            $meta = $tipos[$tipo] ?? null;
            if ($meta === null) {
                continue;
            }
            $sku = StkmovAgrupacionReporteSupport::skuCorto((string) ($f['stkv_articulo'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $agr = StkmovAgrupacionReporteSupport::codigoVisible((string) ($f['stkv_agrupacion'] ?? ''));
            if (! preg_match('/^00G[0-6]$/', $agr)) {
                continue;
            }
            $signo = (int) $meta['signo'];
            $cant = (float) ($f['cant'] ?? 0);
            $cantUn = (float) ($f['cant_un'] ?? 0);
            $cantDto = $descuentoEsKiloBonificado ? (float) ($f['cant_dto'] ?? 0) : 0.0;
            $esBonif = $soloPrecioCero && in_array((string) $meta['tipo_comp'], self::TIPOS_COMP_BONIFICACION, true);
            $clave = $agr.'|'.$sku;
            if (! isset($porClave[$clave])) {
                $porClave[$clave] = self::acumuladorVacio();
            }
            $porClave[$clave]['cant_firmada'] += $signo * $cant;
            $porClave[$clave]['un_firmada'] += $signo * $cantUn;
            $porClave[$clave]['imp_cant'] += $signo * (float) ($f['imp_cant'] ?? 0);
            $porClave[$clave]['imp_un'] += $signo * (float) ($f['imp_un'] ?? 0);
            if ($esBonif) {
                $porClave[$clave]['bonif'] += $signo * $cant;
            } else {
                $kilosBonif = $cantDto;
                $kilosNetos = $cant - $kilosBonif;
                $porClave[$clave]['bonif'] += $signo * $kilosBonif;
                if ($signo < 0) {
                    $porClave[$clave]['entrada'] += $kilosNetos;
                } else {
                    $porClave[$clave]['salida'] += $kilosNetos;
                }
            }
            $usadas++;
            }
        }

        return [
            'por_clave' => $porClave,
            'usadas' => $usadas,
            'error' => '',
        ];
    }

    /**
     * @param  list<string>  $partesTipo
     * @return array{filas: list<mixed>, error: string}
     */
    private static function consultarStkmov(string $pathSistema, int $ymdDesde, int $ymdHasta, array $partesTipo, bool $soloPrecioCero, bool $conDescuentoKilo): array
    {
        $neto = 'stkv_precio * (1 - stkv_descuento / 100) * (1 - stkv_dto_gral / 100)';
        $filtroPrecio = $soloPrecioCero ? 'stkv_precio = 0' : 'stkv_precio <> 0';
        $colDto = $conDescuentoKilo ? ' SUM(stkv_cantidad * stkv_descuento / 100) AS cant_dto,' : '';
        $sql = 'SELECT stkv_articulo, stkv_agrupacion, stkv_tipo,'
            .' SUM(stkv_cantidad) AS cant,'
            .' SUM(stkv_cant_unidad) AS cant_un,'
            .$colDto
            .' SUM(stkv_cantidad * '.$neto.') AS imp_cant,'
            .' SUM(stkv_cant_unidad * '.$neto.') AS imp_un'
            .' FROM stkmov'
            .' WHERE stkv_fecha >= '.$ymdDesde.' AND stkv_fecha <= '.$ymdHasta
            .' AND '.$filtroPrecio
            .' AND ('.implode(' OR ', $partesTipo).')'
            .' GROUP BY stkv_articulo, stkv_agrupacion, stkv_tipo';

        try {
            $raw = (new ApiAnita)->apiCall([
                'acc' => 'customSql',
                'campos' => 'stkv_articulo,stkv_agrupacion,stkv_tipo,cant,cant_un,'.($conDescuentoKilo ? 'cant_dto,' : '').'imp_cant,imp_un',
                'customSql' => $sql,
                'sistema' => 'ventas',
                'path_sistema' => $pathSistema,
            ]);
        } catch (\Throwable $e) {
            return ['filas' => [], 'error' => $e->getMessage()];
        }

        $error = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($error !== null && $error !== '') {
            return ['filas' => [], 'error' => $error];
        }

        return [
            'filas' => ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : ''),
            'error' => '',
        ];
    }

    /**
     * @return array<string, float>
     */
    private static function acumuladorVacio(): array
    {
        return [
            'entrada' => 0.0,
            'salida' => 0.0,
            'bonif' => 0.0,
            'cant_firmada' => 0.0,
            'un_firmada' => 0.0,
            'imp_cant' => 0.0,
            'imp_un' => 0.0,
        ];
    }

    /**
     * oper_stk 2 = entrada (nota de crédito), 3 = salida (factura). El resto no entra.
     *
     * @return array<string, array{signo: int, tipo_comp: string}>
     */
    private static function mapaVentas(string $pathSistema): array
    {
        try {
            $raw = (new ApiAnita)->apiCall([
                'acc' => 'list',
                'sistema' => 'ventas',
                'tabla' => 't_comp',
                'campos' => 'tcomp_clave,tcomp_oper_stk,tcomp_tipo_comp',
                'whereArmado' => ' WHERE 1=1',
                'orderBy' => 'tcomp_clave',
                'path_sistema' => $pathSistema,
            ]);
        } catch (\Throwable) {
            return [];
        }
        $msg = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($msg !== null) {
            return [];
        }
        $mapa = [];
        foreach (ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
            $f = (array) $fila;
            $tipo = strtoupper(trim((string) ($f['tcomp_clave'] ?? '')));
            if ($tipo === '' || ! preg_match('/^[A-Z0-9]{1,3}$/', $tipo)) {
                continue;
            }
            $oper = trim((string) ($f['tcomp_oper_stk'] ?? ''));
            if ($oper === '2') {
                $signo = -1;
            } elseif ($oper === '3') {
                $signo = 1;
            } else {
                continue;
            }
            $digitos = preg_replace('/\D+/', '', (string) ($f['tcomp_tipo_comp'] ?? '')) ?? '';
            $mapa[$tipo] = [
                'signo' => $signo,
                'tipo_comp' => $digitos === '' ? '' : str_pad(substr($digitos, -2), 2, '0', STR_PAD_LEFT),
            ];
        }

        return $mapa;
    }

    /**
     * @param  array<string, array<string, float>>  $villa
     * @param  array<string, array<string, float>>  $bierzo
     * @param  array<string, array{id: int, descripcion: string, peso: float, unidad: string}>  $articulos
     * @param  array<string, array{descripcion: string, peso: float, unidad: string}>  $maestros
     * @param  array<string, string>  $nombres
     * @return array{filas: list<array<string, mixed>>, totales: array<string, mixed>}
     */
    private static function presentar(
        array $villa,
        array $bierzo,
        array $articulos,
        array $maestros,
        array $nombres,
        float $dtoPct,
    ): array {
        $claves = array_unique(array_merge(array_keys($villa), array_keys($bierzo)));
        $grupos = [];
        foreach ($claves as $clave) {
            $partes = explode('|', $clave, 2);
            $codigo = $partes[0];
            $sku = $partes[1] ?? '';
            $sumado = self::sumarAcumulador($villa[$clave] ?? null, $bierzo[$clave] ?? null);
            $medida = self::medida($sku, $articulos, $maestros);
            $numeros = self::numeros($sumado, $medida['unidad'], $medida['peso'], $dtoPct);
            if (self::filaVacia($numeros)) {
                continue;
            }
            if (! isset($grupos[$codigo])) {
                $grupos[$codigo] = [
                    'nombre' => (string) ($nombres[$codigo] ?? ''),
                    'articulos' => [],
                ];
            }
            $grupos[$codigo]['articulos'][] = [
                'sku' => $sku,
                'articulo_id' => (int) ($articulos[$sku]['id'] ?? 0),
                'descripcion' => $medida['descripcion'],
                'numeros' => $numeros,
            ];
        }

        ksort($grupos, SORT_STRING);
        $filas = [];
        $articulosCuenta = 0;
        $totalesGrupo = [];
        $general = self::numerosVacios();
        foreach ($grupos as $codigo => $grupo) {
            $arts = $grupo['articulos'];
            usort($arts, static function (array $a, array $b): int {
                $na = ctype_digit((string) $a['sku']) ? (int) $a['sku'] : null;
                $nb = ctype_digit((string) $b['sku']) ? (int) $b['sku'] : null;
                if ($na !== null && $nb !== null && $na !== $nb) {
                    return $na <=> $nb;
                }

                return strcmp((string) $a['sku'], (string) $b['sku']);
            });
            $suma = self::numerosVacios();
            foreach ($arts as $art) {
                $suma = self::sumarNumeros($suma, $art['numeros']);
            }
            $suma = self::cerrar($suma, $dtoPct);
            $general = self::sumarNumeros($general, $suma);
            $nombre = (string) $grupo['nombre'];
            $textoGrupo = 'Agrupación '.$codigo.($nombre !== '' ? ' '.$nombre : '');
            $filas[] = [
                'tipo' => 'grupo',
                'agrupacion' => $codigo,
                'agrupacion_nombre' => $nombre,
                'texto' => $textoGrupo,
            ];
            foreach ($arts as $art) {
                $filas[] = self::fila('articulo', $codigo, $nombre, $art['sku'], $art['descripcion'], (int) $art['articulo_id'], $art['numeros']);
                $articulosCuenta++;
            }
            $filas[] = self::fila('total_grupo', $codigo, $nombre, '', 'Total agr. '.$codigo.($nombre !== '' ? ' '.$nombre : ''), 0, $suma);
            $totalesGrupo[] = [
                'codigo' => $codigo,
                'nombre' => $nombre !== '' ? $nombre : $codigo,
                'saldo' => $suma['saldo'],
                'total' => $suma['total'],
                'bonif' => $suma['bonif'],
            ];
        }
        $general = self::cerrar($general, $dtoPct);
        if ($filas !== []) {
            $filas[] = self::fila('total', '', '', '', 'Total general', 0, $general);
        }

        return [
            'filas' => $filas,
            'totales' => [
                'articulos' => $articulosCuenta,
                'entrada' => $general['entrada'],
                'salida' => $general['salida'],
                'bonif' => $general['bonif'],
                'saldo' => $general['saldo'],
                'unidades' => $general['unidades'],
                'total' => $general['total'],
                'pprom' => $general['pprom'],
                'dto' => $general['dto'],
                'porcentajes' => self::porcentajes($totalesGrupo, $general),
            ],
        ];
    }

    /**
     * @param  array<string, float>|null  $a
     * @param  array<string, float>|null  $b
     * @return array<string, float>
     */
    private static function sumarAcumulador(?array $a, ?array $b): array
    {
        $out = self::acumuladorVacio();
        foreach ([$a, $b] as $parte) {
            if ($parte === null) {
                continue;
            }
            foreach ($out as $k => $_) {
                $out[$k] += (float) ($parte[$k] ?? 0);
            }
        }

        return $out;
    }

    /**
     * @param  array<string, array{id: int, descripcion: string, peso: float, unidad: string}>  $articulos
     * @param  array<string, array{descripcion: string, peso: float, unidad: string}>  $maestros
     * @return array{descripcion: string, peso: float, unidad: string}
     */
    private static function medida(string $sku, array $articulos, array $maestros): array
    {
        $erp = $articulos[$sku] ?? null;
        $anita = $maestros[$sku] ?? null;
        $unidad = strtoupper(trim((string) ($anita['unidad'] ?? '')));
        if ($unidad === '') {
            $unidad = strtoupper(trim((string) ($erp['unidad'] ?? '')));
        }
        $peso = (float) ($anita['peso'] ?? 0);
        if (abs($peso) < 0.0000001) {
            $peso = (float) ($erp['peso'] ?? 0);
        }
        $descripcion = trim((string) ($erp['descripcion'] ?? ''));
        if ($descripcion === '') {
            $descripcion = trim((string) ($anita['descripcion'] ?? ''));
        }

        return [
            'descripcion' => $descripcion,
            'peso' => $peso,
            'unidad' => $unidad,
        ];
    }

    /**
     * @param  array<string, float>  $acum
     * @return array{entrada: float, salida: float, bonif: float, saldo: float, unidades: float, total: float, pprom: float|null, dto: float}
     */
    private static function numeros(array $acum, string $unidad, float $peso, float $dtoPct): array
    {
        $esUn = str_starts_with($unidad, 'UN');
        $cant = (float) $acum['cant_firmada'];
        if ($esUn) {
            $unidades = (float) $acum['un_firmada'];
            $total = (float) $acum['imp_un'];
        } elseif (abs($peso) > 0.0000001) {
            $unidades = $cant / $peso;
            $total = (float) $acum['imp_cant'];
        } else {
            $unidades = $cant;
            $total = (float) $acum['imp_cant'];
        }

        return self::cerrar([
            'entrada' => (float) $acum['entrada'],
            'salida' => (float) $acum['salida'],
            'bonif' => (float) $acum['bonif'],
            'saldo' => $cant,
            'unidades' => $unidades,
            'total' => $total,
            'pprom' => null,
            'dto' => 0.0,
        ], $dtoPct);
    }

    /**
     * @param  array{entrada: float, salida: float, bonif: float, saldo: float, unidades: float, total: float, pprom: float|null, dto: float}  $n
     * @return array{entrada: float, salida: float, bonif: float, saldo: float, unidades: float, total: float, pprom: float|null, dto: float}
     */
    private static function cerrar(array $n, float $dtoPct): array
    {
        $total = round((float) $n['total'], 2);
        $dto = round($total * ((100 - $dtoPct) / 100), 2);
        $base = (float) $n['salida'] - (float) $n['entrada'];
        $pprom = abs($base) > 0.0000001 ? round($dto / $base, 2) : null;

        return [
            'entrada' => round((float) $n['entrada'], 2),
            'salida' => round((float) $n['salida'], 2),
            'bonif' => round((float) $n['bonif'], 2),
            'saldo' => round((float) $n['saldo'], 2),
            'unidades' => round((float) $n['unidades'], 2),
            'total' => $total,
            'pprom' => $pprom,
            'dto' => $dto,
        ];
    }

    /**
     * @return array{entrada: float, salida: float, bonif: float, saldo: float, unidades: float, total: float, pprom: float|null, dto: float}
     */
    private static function numerosVacios(): array
    {
        return [
            'entrada' => 0.0,
            'salida' => 0.0,
            'bonif' => 0.0,
            'saldo' => 0.0,
            'unidades' => 0.0,
            'total' => 0.0,
            'pprom' => null,
            'dto' => 0.0,
        ];
    }

    /**
     * @param  array{entrada: float, salida: float, bonif: float, saldo: float, unidades: float, total: float, pprom: float|null, dto: float}  $a
     * @param  array{entrada: float, salida: float, bonif: float, saldo: float, unidades: float, total: float, pprom: float|null, dto: float}  $b
     * @return array{entrada: float, salida: float, bonif: float, saldo: float, unidades: float, total: float, pprom: float|null, dto: float}
     */
    private static function sumarNumeros(array $a, array $b): array
    {
        return [
            'entrada' => $a['entrada'] + $b['entrada'],
            'salida' => $a['salida'] + $b['salida'],
            'bonif' => $a['bonif'] + $b['bonif'],
            'saldo' => $a['saldo'] + $b['saldo'],
            'unidades' => $a['unidades'] + $b['unidades'],
            'total' => $a['total'] + $b['total'],
            'pprom' => null,
            'dto' => 0.0,
        ];
    }

    /**
     * @param  array{entrada: float, salida: float, bonif: float, saldo: float, unidades: float, total: float, pprom: float|null, dto: float}  $n
     */
    private static function filaVacia(array $n): bool
    {
        foreach (['entrada', 'salida', 'bonif', 'saldo', 'total'] as $k) {
            if (abs((float) $n[$k]) > 0.0001) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array{entrada: float, salida: float, bonif: float, saldo: float, unidades: float, total: float, pprom: float|null, dto: float}  $n
     * @return array<string, mixed>
     */
    private static function fila(
        string $tipo,
        string $codigo,
        string $nombre,
        string $sku,
        string $textoODesc,
        int $articuloId,
        array $n,
    ): array {
        return [
            'tipo' => $tipo,
            'agrupacion' => $codigo,
            'agrupacion_nombre' => $nombre,
            'texto' => $tipo === 'articulo' ? '' : $textoODesc,
            'sku' => $sku,
            'sku_visible' => $sku,
            'articulo_id' => $articuloId,
            'descripcion' => $tipo === 'articulo' ? $textoODesc : '',
            'entrada' => $n['entrada'],
            'salida' => $n['salida'],
            'bonif' => $n['bonif'],
            'saldo' => $n['saldo'],
            'unidades' => $n['unidades'],
            'importe' => null,
            'total' => $n['total'],
            'pprom' => $n['pprom'],
            'dto' => $n['dto'],
        ];
    }

    /**
     * @param  list<array{codigo: string, nombre: string, saldo: float, total: float, bonif: float}>  $grupos
     * @param  array{saldo: float, total: float, bonif: float}  $general
     * @return list<array{nombre: string, p_kg: float, p_importe: float, p_bonif: float, p_bonif_abs: float}>
     */
    private static function porcentajes(array $grupos, array $general): array
    {
        if ($grupos === []) {
            return [];
        }
        $filas = [];
        $sumaKg = 0.0;
        $sumaImp = 0.0;
        $sumaBon = 0.0;
        $saldo = (float) $general['saldo'];
        $total = (float) $general['total'];
        $bonif = (float) $general['bonif'];
        foreach ($grupos as $grupo) {
            $pKg = abs($saldo) > 0.0000001 ? round((float) $grupo['saldo'] / $saldo * 100) : 0.0;
            $pImp = abs($total) > 0.0000001 ? round((float) $grupo['total'] / $total * 100) : 0.0;
            $pBon = abs($bonif) > 0.0000001 ? round((float) $grupo['bonif'] / $bonif * 100) : 0.0;
            $kgGrupo = (float) $grupo['saldo'];
            $pAbs = abs($kgGrupo) > 0.0000001 ? round((float) $grupo['bonif'] / $kgGrupo * 100, 1) : 0.0;
            $sumaKg += $pKg;
            $sumaImp += $pImp;
            $sumaBon += $pBon;
            $filas[] = [
                'nombre' => (string) $grupo['nombre'],
                'p_kg' => $pKg,
                'p_importe' => $pImp,
                'p_bonif' => $pBon,
                'p_bonif_abs' => $pAbs,
            ];
        }
        $pAbsTotal = abs($saldo) > 0.0000001 ? round($bonif / $saldo * 100, 1) : 0.0;
        $filas[] = [
            'nombre' => 'Total final',
            'p_kg' => $sumaKg,
            'p_importe' => $sumaImp,
            'p_bonif' => $sumaBon,
            'p_bonif_abs' => $pAbsTotal,
            'total' => true,
        ];

        return $filas;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, array{id: int, descripcion: string, peso: float, unidad: string}>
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
            $rows = DB::table('articulo as a')
                ->leftJoin('unidadmedida as u', 'u.id', '=', 'a.unidadmedida_id')
                ->whereIn('a.sku', array_values(array_unique($variantes)))
                ->get(['a.id', 'a.sku', 'a.descripcion', 'a.peso', 'u.abreviatura as unidad']);
            foreach ($rows as $row) {
                $sku = StkmovAgrupacionReporteSupport::skuCorto((string) $row->sku);
                if ($sku === '' || isset($out[$sku])) {
                    continue;
                }
                $out[$sku] = [
                    'id' => (int) $row->id,
                    'descripcion' => trim((string) $row->descripcion),
                    'peso' => (float) ($row->peso ?? 0),
                    'unidad' => strtoupper(trim((string) ($row->unidad ?? ''))),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, array{descripcion: string, peso: float, unidad: string}>
     */
    private static function maestrosSegunLinea(string $linea, array $skus): array
    {
        if ($linea === StkmovIntAgrupacionReporteFiltros::LINEA_VILLAFRANCA) {
            return self::maestrosAnita(StkmovIntMailSupport::pathVillafranca(), $skus);
        }
        if ($linea === StkmovIntAgrupacionReporteFiltros::LINEA_BIERZO) {
            return self::maestrosAnita(StkmovIntMailSupport::pathBierzo(), $skus);
        }

        $maestros = self::maestrosAnita(StkmovIntMailSupport::pathBierzo(), $skus);
        $faltan = array_values(array_diff($skus, array_keys($maestros)));
        if ($faltan !== []) {
            $maestros += self::maestrosAnita(StkmovIntMailSupport::pathVillafranca(), $faltan);
        }

        return $maestros;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, array{descripcion: string, peso: float, unidad: string}>
     */
    private static function maestrosAnita(string $pathSistema, array $skus): array
    {
        $skus = array_values(array_unique(array_filter($skus, static fn ($s) => $s !== '')));
        if ($skus === [] || $pathSistema === '') {
            return [];
        }
        $out = [];
        foreach (array_chunk($skus, 200) as $lote) {
            $in = [];
            foreach ($lote as $sku) {
                $codigo = str_replace('"', '', StkmovAgrupacionReporteSupport::skuAnita($sku));
                $in[] = '"'.$codigo.'"';
            }
            $sql = 'SELECT stkm_articulo, stkm_desc, stkm_unidad_medida, stkm_peso_aprox'
                .' FROM stkmae WHERE stkm_articulo IN ('.implode(',', $in).')';
            try {
                $raw = (new ApiAnita)->apiCall([
                    'acc' => 'customSql',
                    'campos' => 'stkm_articulo,stkm_desc,stkm_unidad_medida,stkm_peso_aprox',
                    'customSql' => $sql,
                    'sistema' => 'ventas',
                    'path_sistema' => $pathSistema,
                ]);
            } catch (\Throwable) {
                continue;
            }
            $error = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
            if ($error !== null && $error !== '') {
                continue;
            }
            foreach (ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
                $f = (array) $fila;
                $sku = StkmovAgrupacionReporteSupport::skuCorto((string) ($f['stkm_articulo'] ?? ''));
                if ($sku === '' || isset($out[$sku])) {
                    continue;
                }
                $out[$sku] = [
                    'descripcion' => trim((string) ($f['stkm_desc'] ?? '')),
                    'peso' => (float) ($f['stkm_peso_aprox'] ?? 0),
                    'unidad' => strtoupper(trim((string) ($f['stkm_unidad_medida'] ?? ''))),
                ];
            }
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private static function nombresAgrupacion(): array
    {
        $out = [];
        $rows = DB::table('categoria')->get(['codigo', 'nombre']);
        foreach ($rows as $row) {
            $codigo = StkmovAgrupacionReporteSupport::codigoVisible((string) ($row->codigo ?? ''));
            if ($codigo === '' || isset($out[$codigo])) {
                continue;
            }
            $out[$codigo] = trim((string) ($row->nombre ?? ''));
        }

        return $out;
    }
}
