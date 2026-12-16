<?php

namespace App\Support\Stock;

use App\ApiAnita;
use App\Support\Ventas\KiloPedidoListadoFiltros;
use Illuminate\Support\Facades\DB;

/**
 * Incidencia de mercadería en el mercado (Anita l-incmerc.c).
 *
 * Mide cuántos clientes activos del período compraron cada artículo (facturas F*).
 * Primero lee el ERP; Anita completa comprobantes que el ERP no tiene
 * (clave tipo|letra|sucursal|nro|sku) sin repetir.
 */
final class IncidenciaMercaderiaMercadoReporteSupport
{
    /**
     * @param  array<string, mixed>  $filtros
     * @return array{
     *   filas: list<array<string, mixed>>,
     *   columnas: list<array{codigo: int, nombre: string, clientes_columna: int}>,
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

        $tipo = (int) ($filtros['tipo_listado'] ?? IncidenciaMercaderiaMercadoReporteFiltros::TIPO_TOTALES);
        if (! array_key_exists($tipo, IncidenciaMercaderiaMercadoReporteFiltros::TIPOS_LISTADO)) {
            $tipo = IncidenciaMercaderiaMercadoReporteFiltros::TIPO_TOTALES;
        }

        $clientesMaestro = self::clientesMaestro();
        $activosErp = self::clientesActivosErp($desde, $hasta, $filtros, $clientesMaestro);
        $anitaActivos = self::clientesActivosAnita($desde, $hasta, $filtros, $clientesMaestro, $activosErp);
        $activos = $activosErp + $anitaActivos['codigos'];
        $cantCli = count($activos);

        $erp = self::leerIncidenciaErp($desde, $hasta, $filtros, $tipo, $clientesMaestro);
        $anita = self::leerIncidenciaAnita($desde, $hasta, $filtros, $tipo, $clientesMaestro, $erp['claves']);

        $merged = self::fusionar($erp['por_sku'], $anita['por_sku'], $tipo);
        $columnas = self::armarColumnas($merged['columnas'], $tipo, $merged['clientes_columna']);
        $articulos = self::articulosPorSku(array_keys($merged['por_sku']));
        $filas = self::presentar($merged['por_sku'], $columnas, $articulos, $cantCli, $tipo);

        $aviso = '';
        if ($anita['error'] !== '' || $anitaActivos['error'] !== '') {
            $errores = array_filter([$anitaActivos['error'], $anita['error']]);
            $aviso = 'Anita no respondió ('.implode('; ', $errores).'). El listado muestra solo lo facturado en el ERP.';
        }

        return [
            'filas' => $filas,
            'columnas' => $columnas,
            'totales' => [
                'clientes_activos' => $cantCli,
                'articulos' => count($filas),
                'comprobantes_erp' => $erp['comprobantes'],
                'lineas_anita' => $anita['usadas'],
                'lineas_anita_omitidas' => $anita['omitidas'],
                'clientes_activos_anita' => count($anitaActivos['codigos']),
            ],
            'aviso' => $aviso,
        ];
    }

    /**
     * @return array<string, array{vendedor: string, reparto: string, provincia: string, provincia_nombre: string}>
     */
    private static function clientesMaestro(): array
    {
        $rows = DB::table('cliente as c')
            ->leftJoin('vendedor as v', 'v.id', '=', 'c.vendedor_id')
            ->leftJoin('transporte as t', 't.id', '=', 'c.transporte_id')
            ->leftJoin('provincia as p', 'p.id', '=', 'c.provincia_id')
            ->get([
                'c.codigo',
                'v.codigo as vendedor',
                't.codigo as reparto',
                'p.codigo as provincia',
                'p.nombre as provincia_nombre',
            ]);

        $out = [];
        foreach ($rows as $row) {
            $codigo = self::clienteCodigo((string) $row->codigo);
            if ($codigo === '') {
                continue;
            }
            $out[$codigo] = [
                'vendedor' => trim((string) ($row->vendedor ?? '')),
                'reparto' => trim((string) ($row->reparto ?? '')),
                'provincia' => trim((string) ($row->provincia ?? '')),
                'provincia_nombre' => trim((string) ($row->provincia_nombre ?? '')),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array<string, array{vendedor: string, reparto: string, provincia: string, provincia_nombre: string}>  $maestro
     * @return array<string, true>
     */
    private static function clientesActivosErp(string $desde, string $hasta, array $filtros, array $maestro): array
    {
        $rows = DB::table('venta as v')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'v.tipotransaccion_id')
            ->join('cliente as c', 'c.id', '=', 'v.cliente_id')
            ->whereBetween('v.fecha', [$desde, $hasta])
            ->whereRaw("UPPER(tt.abreviatura) LIKE 'F%'")
            ->distinct()
            ->pluck('c.codigo');

        $out = [];
        foreach ($rows as $codigoRaw) {
            $codigo = self::clienteCodigo((string) $codigoRaw);
            if ($codigo === '' || ! isset($maestro[$codigo])) {
                continue;
            }
            if (! self::pasaFiltrosCliente($maestro[$codigo], $filtros)) {
                continue;
            }
            $out[$codigo] = true;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array<string, array{vendedor: string, reparto: string, provincia: string, provincia_nombre: string}>  $maestro
     * @param  array<string, true>  $yaErp
     * @return array{codigos: array<string, true>, error: string}
     */
    private static function clientesActivosAnita(
        string $desde,
        string $hasta,
        array $filtros,
        array $maestro,
        array $yaErp,
    ): array {
        $ymdDesde = (int) str_replace('-', '', $desde);
        $ymdHasta = (int) str_replace('-', '', $hasta);
        $sql = 'SELECT UNIQUE ven_cliente FROM venta'
            .' WHERE ven_fecha >= '.$ymdDesde.' AND ven_fecha <= '.$ymdHasta
            .' AND ven_tipo MATCHES "F*"';

        try {
            $raw = (new ApiAnita)->apiCall([
                'acc' => 'customSql',
                'campos' => 'ven_cliente',
                'customSql' => $sql,
                'sistema' => 'ventas',
                'path_sistema' => rtrim((string) config('anita.bdd_path', '/usr2/bierzo'), '/'),
            ]);
        } catch (\Throwable $e) {
            return ['codigos' => [], 'error' => $e->getMessage()];
        }

        $error = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($error !== null && $error !== '') {
            return ['codigos' => [], 'error' => $error];
        }

        $out = [];
        foreach (ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
            $f = (array) $fila;
            $codigo = self::clienteCodigo((string) ($f['ven_cliente'] ?? ''));
            if ($codigo === '' || isset($yaErp[$codigo])) {
                continue;
            }
            $meta = $maestro[$codigo] ?? null;
            if ($meta === null) {
                // Sin ficha en ERP: entra si no hay filtros de cartera/provincia/reparto.
                if (! self::filtrosCarteraVacios($filtros)) {
                    continue;
                }
                $out[$codigo] = true;

                continue;
            }
            if (! self::pasaFiltrosCliente($meta, $filtros)) {
                continue;
            }
            $out[$codigo] = true;
        }

        return ['codigos' => $out, 'error' => ''];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array<string, array{vendedor: string, reparto: string, provincia: string, provincia_nombre: string}>  $maestro
     * @return array{
     *   por_sku: array<string, array{clientes: array<int, array<string, true>>, origen_erp: bool, origen_anita: bool}>,
     *   claves: array<string, true>,
     *   comprobantes: int
     * }
     */
    private static function leerIncidenciaErp(
        string $desde,
        string $hasta,
        array $filtros,
        int $tipo,
        array $maestro,
    ): array {
        $q = DB::table('articulo_movimiento as am')
            ->join('venta as v', 'v.id', '=', 'am.venta_id')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'v.tipotransaccion_id')
            ->join('puntoventa as pv', 'pv.id', '=', 'v.puntoventa_id')
            ->join('articulo as a', 'a.id', '=', 'am.articulo_id')
            ->join('cliente as c', 'c.id', '=', 'v.cliente_id')
            ->leftJoin('vendedor as vend', 'vend.id', '=', 'v.vendedor_id')
            ->leftJoin('transporte as tr', 'tr.id', '=', 'v.transporte_id')
            ->whereBetween('v.fecha', [$desde, $hasta])
            ->whereRaw("UPPER(tt.abreviatura) LIKE 'F%'")
            ->select([
                'tt.abreviatura',
                'v.codigo as venta_codigo',
                'v.numerocomprobante',
                'pv.codigo as pv_codigo',
                'a.sku',
                'c.codigo as cliente_codigo',
                'vend.codigo as vendedor',
                'tr.codigo as reparto',
            ]);

        KiloPedidoListadoFiltros::aplicarFiltroArticuloEnQuery($q, (string) ($filtros['articulo_desde'] ?? ''), (string) ($filtros['articulo_hasta'] ?? ''), 'a.sku');

        $porSku = [];
        $claves = [];
        $comprobantes = [];
        foreach ($q->cursor() as $row) {
            $tipoComp = strtoupper(trim((string) $row->abreviatura));
            $sku = StkmovAgrupacionReporteSupport::skuCorto((string) $row->sku);
            $cliente = self::clienteCodigo((string) $row->cliente_codigo);
            if ($sku === '' || $cliente === '') {
                continue;
            }
            $vendedor = trim((string) ($row->vendedor ?? ''));
            $reparto = trim((string) ($row->reparto ?? ''));
            if (! IncidenciaMercaderiaMercadoReporteFiltros::pasaRangoCodigo($vendedor, (string) ($filtros['vendedor_desde'] ?? ''), (string) ($filtros['vendedor_hasta'] ?? ''))) {
                continue;
            }
            if (! IncidenciaMercaderiaMercadoReporteFiltros::pasaRangoCodigo($reparto, (string) ($filtros['reparto_desde'] ?? ''), (string) ($filtros['reparto_hasta'] ?? ''))) {
                continue;
            }
            $meta = $maestro[$cliente] ?? null;
            $provincia = (string) ($meta['provincia'] ?? '');
            if (! IncidenciaMercaderiaMercadoReporteFiltros::pasaRangoCodigo($provincia, (string) ($filtros['provincia_desde'] ?? ''), (string) ($filtros['provincia_hasta'] ?? ''))) {
                continue;
            }

            $claveDoc = self::claveDocumento(
                $tipoComp,
                (string) $row->venta_codigo,
                (string) $row->pv_codigo,
                (int) $row->numerocomprobante,
            );
            $claves[$claveDoc.'|'.$sku] = true;
            $comprobantes[$claveDoc] = true;

            $colKey = self::claveColumna($tipo, $reparto, $provincia, (string) ($meta['provincia_nombre'] ?? ''));
            self::registrarCliente($porSku, $sku, $colKey, $cliente, true);
        }

        return [
            'por_sku' => $porSku,
            'claves' => $claves,
            'comprobantes' => count($comprobantes),
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array<string, array{vendedor: string, reparto: string, provincia: string, provincia_nombre: string}>  $maestro
     * @param  array<string, true>  $clavesErp
     * @return array{
     *   por_sku: array<string, array{clientes: array<int, array<string, true>>, origen_erp: bool, origen_anita: bool}>,
     *   usadas: int,
     *   omitidas: int,
     *   error: string
     * }
     */
    private static function leerIncidenciaAnita(
        string $desde,
        string $hasta,
        array $filtros,
        int $tipo,
        array $maestro,
        array $clavesErp,
    ): array {
        $vacio = ['por_sku' => [], 'usadas' => 0, 'omitidas' => 0, 'error' => ''];
        $ymdDesde = (int) str_replace('-', '', $desde);
        $ymdHasta = (int) str_replace('-', '', $hasta);
        $sql = 'SELECT stkv_articulo, stkv_tipo, stkv_letra, stkv_sucursal, stkv_nro,'
            .' stkv_cli_pro, stkv_vendedor, stkv_expreso'
            .' FROM stkmov'
            .' WHERE stkv_fecha >= '.$ymdDesde.' AND stkv_fecha <= '.$ymdHasta
            .' AND stkv_tipo MATCHES "F*"';

        try {
            $raw = (new ApiAnita)->apiCall([
                'acc' => 'customSql',
                'campos' => 'stkv_articulo,stkv_tipo,stkv_letra,stkv_sucursal,stkv_nro,stkv_cli_pro,stkv_vendedor,stkv_expreso',
                'customSql' => $sql,
                'sistema' => 'ventas',
                'path_sistema' => rtrim((string) config('anita.bdd_path', '/usr2/bierzo'), '/'),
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

        $nombresProvincia = self::nombresProvincia();
        $nombresReparto = self::nombresReparto();
        $porSku = [];
        $usadas = 0;
        $omitidas = 0;

        foreach (ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
            $f = (array) $fila;
            $sku = StkmovAgrupacionReporteSupport::skuCorto((string) ($f['stkv_articulo'] ?? ''));
            if ($sku === '' || ! KiloPedidoListadoFiltros::pasaFiltroArticuloSku(
                $sku,
                (string) ($filtros['articulo_desde'] ?? ''),
                (string) ($filtros['articulo_hasta'] ?? ''),
            )) {
                continue;
            }
            $tipoComp = strtoupper(trim((string) ($f['stkv_tipo'] ?? '')));
            if ($tipoComp === '' || $tipoComp[0] !== 'F') {
                continue;
            }
            $vendedor = trim((string) ($f['stkv_vendedor'] ?? ''));
            $reparto = trim((string) ($f['stkv_expreso'] ?? ''));
            if (! IncidenciaMercaderiaMercadoReporteFiltros::pasaRangoCodigo($vendedor, (string) ($filtros['vendedor_desde'] ?? ''), (string) ($filtros['vendedor_hasta'] ?? ''))) {
                continue;
            }
            if (! IncidenciaMercaderiaMercadoReporteFiltros::pasaRangoCodigo($reparto, (string) ($filtros['reparto_desde'] ?? ''), (string) ($filtros['reparto_hasta'] ?? ''))) {
                continue;
            }
            $cliente = self::clienteCodigo((string) ($f['stkv_cli_pro'] ?? ''));
            if ($cliente === '') {
                continue;
            }
            $meta = $maestro[$cliente] ?? null;
            $provincia = (string) ($meta['provincia'] ?? '');
            $provinciaNombre = (string) ($meta['provincia_nombre'] ?? '');
            if (! IncidenciaMercaderiaMercadoReporteFiltros::pasaRangoCodigo($provincia, (string) ($filtros['provincia_desde'] ?? ''), (string) ($filtros['provincia_hasta'] ?? ''))) {
                continue;
            }

            $clave = $tipoComp.'|'
                .strtoupper(trim((string) ($f['stkv_letra'] ?? ''))).'|'
                .(int) ($f['stkv_sucursal'] ?? 0).'|'
                .(int) ($f['stkv_nro'] ?? 0).'|'
                .$sku;
            if (isset($clavesErp[$clave])) {
                $omitidas++;

                continue;
            }

            if ($tipo === IncidenciaMercaderiaMercadoReporteFiltros::TIPO_REPARTO) {
                $colKey = [
                    'codigo' => IncidenciaMercaderiaMercadoReporteFiltros::codigoEntero($reparto),
                    'nombre' => $nombresReparto[IncidenciaMercaderiaMercadoReporteFiltros::codigoEntero($reparto)] ?? ($reparto !== '' ? $reparto : 'inexistente'),
                ];
            } elseif ($tipo === IncidenciaMercaderiaMercadoReporteFiltros::TIPO_PROVINCIA) {
                $codProv = IncidenciaMercaderiaMercadoReporteFiltros::codigoEntero($provincia);
                $colKey = [
                    'codigo' => $codProv,
                    'nombre' => $provinciaNombre !== ''
                        ? $provinciaNombre
                        : ($nombresProvincia[$codProv] ?? ($provincia !== '' ? $provincia : 'inexistente')),
                ];
            } else {
                $colKey = ['codigo' => 0, 'nombre' => ''];
            }

            self::registrarCliente($porSku, $sku, $colKey, $cliente, false);
            $usadas++;
        }

        return [
            'por_sku' => $porSku,
            'usadas' => $usadas,
            'omitidas' => $omitidas,
            'error' => '',
        ];
    }

    /**
     * @param  array<string, array{clientes: array<int, array<string, true>>, columnas: array<int, array{codigo: int, nombre: string}>, origen_erp: bool, origen_anita: bool}>  $erp
     * @param  array<string, array{clientes: array<int, array<string, true>>, columnas: array<int, array{codigo: int, nombre: string}>, origen_erp: bool, origen_anita: bool}>  $anita
     * @return array{
     *   por_sku: array<string, array{clientes: array<int, array<string, true>>, columnas: array<int, array{codigo: int, nombre: string}>, origen_erp: bool, origen_anita: bool}>,
     *   columnas: array<int, array{codigo: int, nombre: string}>,
     *   clientes_columna: array<int, array<string, true>>
     * }
     */
    private static function fusionar(array $erp, array $anita, int $tipo): array
    {
        $porSku = $erp;
        foreach ($anita as $sku => $dato) {
            if (! isset($porSku[$sku])) {
                $porSku[$sku] = $dato;

                continue;
            }
            foreach ($dato['clientes'] as $colCodigo => $clientes) {
                if (! isset($porSku[$sku]['clientes'][$colCodigo])) {
                    $porSku[$sku]['clientes'][$colCodigo] = [];
                }
                foreach ($clientes as $cli => $_) {
                    $porSku[$sku]['clientes'][$colCodigo][$cli] = true;
                }
            }
            foreach ($dato['columnas'] as $colCodigo => $meta) {
                $porSku[$sku]['columnas'][$colCodigo] = $meta;
            }
            $porSku[$sku]['origen_anita'] = true;
            if (! empty($dato['origen_erp'])) {
                $porSku[$sku]['origen_erp'] = true;
            }
        }

        $columnas = [];
        $clientesColumna = [];
        if ($tipo === IncidenciaMercaderiaMercadoReporteFiltros::TIPO_TOTALES) {
            $columnas[0] = ['codigo' => 0, 'nombre' => ''];
            $clientesColumna[0] = [];
            foreach ($porSku as $dato) {
                foreach (($dato['clientes'][0] ?? []) as $cli => $_) {
                    $clientesColumna[0][$cli] = true;
                }
            }
        } else {
            foreach ($porSku as $dato) {
                foreach ($dato['columnas'] as $codigo => $meta) {
                    $columnas[$codigo] = $meta;
                    if (! isset($clientesColumna[$codigo])) {
                        $clientesColumna[$codigo] = [];
                    }
                    foreach (($dato['clientes'][$codigo] ?? []) as $cli => $_) {
                        $clientesColumna[$codigo][$cli] = true;
                    }
                }
            }
            ksort($columnas, SORT_NUMERIC);
        }

        return [
            'por_sku' => $porSku,
            'columnas' => $columnas,
            'clientes_columna' => $clientesColumna,
        ];
    }

    /**
     * @param  array<int, array{codigo: int, nombre: string}>  $columnas
     * @param  array<int, array<string, true>>  $clientesColumna
     * @return list<array{codigo: int, nombre: string, clientes_columna: int}>
     */
    private static function armarColumnas(array $columnas, int $tipo, array $clientesColumna): array
    {
        $out = [];
        if ($tipo === IncidenciaMercaderiaMercadoReporteFiltros::TIPO_TOTALES) {
            return [['codigo' => 0, 'nombre' => '', 'clientes_columna' => 0]];
        }
        foreach ($columnas as $col) {
            $codigo = (int) $col['codigo'];
            $out[] = [
                'codigo' => $codigo,
                'nombre' => (string) $col['nombre'],
                'clientes_columna' => count($clientesColumna[$codigo] ?? []),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, array{clientes: array<int, array<string, true>>, columnas: array<int, array{codigo: int, nombre: string}>, origen_erp: bool, origen_anita: bool}>  $porSku
     * @param  list<array{codigo: int, nombre: string, clientes_columna: int}>  $columnas
     * @param  array<string, array{id: int, descripcion: string}>  $articulos
     * @return list<array<string, mixed>>
     */
    private static function presentar(array $porSku, array $columnas, array $articulos, int $cantCli, int $tipo): array
    {
        $skus = array_keys($porSku);
        usort($skus, static function (string $a, string $b): int {
            $na = ctype_digit($a) ? (int) $a : null;
            $nb = ctype_digit($b) ? (int) $b : null;
            if ($na !== null && $nb !== null && $na !== $nb) {
                return $na <=> $nb;
            }

            return strcmp($a, $b);
        });

        $filas = [];
        foreach ($skus as $sku) {
            $dato = $porSku[$sku];
            $celdas = [];
            $totCol = 0;
            $tiene = false;
            foreach ($columnas as $col) {
                $codigo = (int) $col['codigo'];
                $cant = count($dato['clientes'][$codigo] ?? []);
                if ($cant > 0) {
                    $tiene = true;
                }
                $totCol += $cant;
                $celdas[] = [
                    'cant_cli' => $cant,
                    'porc' => $cantCli > 0 ? round($cant / $cantCli * 100) : 0,
                ];
            }
            if (! $tiene) {
                continue;
            }
            if ($tipo !== IncidenciaMercaderiaMercadoReporteFiltros::TIPO_TOTALES) {
                $celdas[] = [
                    'cant_cli' => $totCol,
                    'porc' => $cantCli > 0 ? round($totCol / $cantCli * 100) : 0,
                    'es_total' => true,
                ];
            }
            $art = $articulos[$sku] ?? null;
            $filas[] = [
                'sku' => $sku,
                'sku_visible' => StkmovAgrupacionReporteSupport::skuAnita($sku),
                'articulo_id' => (int) ($art['id'] ?? 0),
                'descripcion' => (string) ($art['descripcion'] ?? ''),
                'celdas' => $celdas,
                'origen' => self::origen(! empty($dato['origen_erp']), ! empty($dato['origen_anita'])),
            ];
        }

        return $filas;
    }

    /**
     * @param  array<string, array{clientes: array<int, array<string, true>>, columnas: array<int, array{codigo: int, nombre: string}>, origen_erp: bool, origen_anita: bool}>  $porSku
     * @param  array{codigo: int, nombre: string}  $colKey
     */
    private static function registrarCliente(array &$porSku, string $sku, array $colKey, string $cliente, bool $esErp): void
    {
        if (! isset($porSku[$sku])) {
            $porSku[$sku] = [
                'clientes' => [],
                'columnas' => [],
                'origen_erp' => false,
                'origen_anita' => false,
            ];
        }
        $codigo = (int) $colKey['codigo'];
        $porSku[$sku]['columnas'][$codigo] = $colKey;
        if (! isset($porSku[$sku]['clientes'][$codigo])) {
            $porSku[$sku]['clientes'][$codigo] = [];
        }
        $porSku[$sku]['clientes'][$codigo][$cliente] = true;
        if ($esErp) {
            $porSku[$sku]['origen_erp'] = true;
        } else {
            $porSku[$sku]['origen_anita'] = true;
        }
    }

    /**
     * @return array{codigo: int, nombre: string}
     */
    private static function claveColumna(int $tipo, string $reparto, string $provincia, string $provinciaNombre): array
    {
        if ($tipo === IncidenciaMercaderiaMercadoReporteFiltros::TIPO_REPARTO) {
            $codigo = IncidenciaMercaderiaMercadoReporteFiltros::codigoEntero($reparto);
            $nombres = self::nombresReparto();

            return [
                'codigo' => $codigo,
                'nombre' => $nombres[$codigo] ?? ($reparto !== '' ? $reparto : 'inexistente'),
            ];
        }
        if ($tipo === IncidenciaMercaderiaMercadoReporteFiltros::TIPO_PROVINCIA) {
            $codigo = IncidenciaMercaderiaMercadoReporteFiltros::codigoEntero($provincia);

            return [
                'codigo' => $codigo,
                'nombre' => $provinciaNombre !== '' ? $provinciaNombre : ($provincia !== '' ? $provincia : 'inexistente'),
            ];
        }

        return ['codigo' => 0, 'nombre' => ''];
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, array{id: int, descripcion: string}>
     */
    private static function articulosPorSku(array $skus): array
    {
        $skus = array_values(array_unique(array_filter($skus, static fn ($s) => $s !== '')));
        if ($skus === []) {
            return [];
        }
        $out = [];
        foreach (array_chunk($skus, 400) as $lote) {
            $rows = DB::table('articulo')->whereIn('sku', $lote)->get(['id', 'sku', 'descripcion']);
            foreach ($rows as $row) {
                $sku = StkmovAgrupacionReporteSupport::skuCorto((string) $row->sku);
                if ($sku === '' || isset($out[$sku])) {
                    continue;
                }
                $out[$sku] = [
                    'id' => (int) $row->id,
                    'descripcion' => trim((string) $row->descripcion),
                ];
            }
            // También buscar por SKU Anita (13 dígitos) si el maestro guarda sin ceros.
            $padded = [];
            foreach ($lote as $sku) {
                if (ctype_digit($sku)) {
                    $padded[] = str_pad($sku, 13, '0', STR_PAD_LEFT);
                }
            }
            if ($padded !== []) {
                $rows = DB::table('articulo')->whereIn('sku', $padded)->get(['id', 'sku', 'descripcion']);
                foreach ($rows as $row) {
                    $sku = StkmovAgrupacionReporteSupport::skuCorto((string) $row->sku);
                    if ($sku === '' || isset($out[$sku])) {
                        continue;
                    }
                    $out[$sku] = [
                        'id' => (int) $row->id,
                        'descripcion' => trim((string) $row->descripcion),
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * @return array<int, string>
     */
    private static function nombresReparto(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = [];
        foreach (DB::table('transporte')->get(['codigo', 'nombre']) as $row) {
            $cache[IncidenciaMercaderiaMercadoReporteFiltros::codigoEntero((string) $row->codigo)] = trim((string) $row->nombre);
        }

        return $cache;
    }

    /**
     * @return array<int, string>
     */
    private static function nombresProvincia(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = [];
        foreach (DB::table('provincia')->get(['codigo', 'nombre']) as $row) {
            $cache[IncidenciaMercaderiaMercadoReporteFiltros::codigoEntero((string) $row->codigo)] = trim((string) $row->nombre);
        }

        return $cache;
    }

    /**
     * @param  array{vendedor: string, reparto: string, provincia: string, provincia_nombre: string}  $meta
     * @param  array<string, mixed>  $filtros
     */
    private static function pasaFiltrosCliente(array $meta, array $filtros): bool
    {
        if (! IncidenciaMercaderiaMercadoReporteFiltros::pasaRangoCodigo($meta['vendedor'], (string) ($filtros['vendedor_desde'] ?? ''), (string) ($filtros['vendedor_hasta'] ?? ''))) {
            return false;
        }
        if (! IncidenciaMercaderiaMercadoReporteFiltros::pasaRangoCodigo($meta['reparto'], (string) ($filtros['reparto_desde'] ?? ''), (string) ($filtros['reparto_hasta'] ?? ''))) {
            return false;
        }
        if (! IncidenciaMercaderiaMercadoReporteFiltros::pasaRangoCodigo($meta['provincia'], (string) ($filtros['provincia_desde'] ?? ''), (string) ($filtros['provincia_hasta'] ?? ''))) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private static function filtrosCarteraVacios(array $filtros): bool
    {
        return (string) ($filtros['vendedor_desde'] ?? '') === ''
            && (string) ($filtros['vendedor_hasta'] ?? '') === ''
            && (string) ($filtros['reparto_desde'] ?? '') === ''
            && (string) ($filtros['reparto_hasta'] ?? '') === ''
            && (string) ($filtros['provincia_desde'] ?? '') === ''
            && (string) ($filtros['provincia_hasta'] ?? '') === '';
    }

    private static function claveDocumento(string $tipo, string $ventaCodigo, string $pvCodigo, int $numero): string
    {
        $letra = '';
        $sucursal = (int) ltrim(trim($pvCodigo), '0');
        if (preg_match('/\b([A-Za-z])-0*(\d+)-0*(\d+)\s*$/', $ventaCodigo, $m) === 1) {
            $letra = strtoupper($m[1]);
            $sucursal = (int) $m[2];
            $numero = (int) $m[3];
        }

        return $tipo.'|'.$letra.'|'.$sucursal.'|'.$numero;
    }

    private static function clienteCodigo(string $codigo): string
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return '';
        }
        if (preg_match('/^0*(\d+)$/', $codigo, $m) === 1) {
            return $m[1] === '' ? '0' : $m[1];
        }

        return strtoupper($codigo);
    }

    private static function origen(bool $erp, bool $anita): string
    {
        if ($erp && $anita) {
            return 'ERP+Anita';
        }
        if ($erp) {
            return 'ERP';
        }

        return 'Anita';
    }
}
