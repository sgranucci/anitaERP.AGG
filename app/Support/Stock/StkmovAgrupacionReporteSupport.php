<?php

namespace App\Support\Stock;

use App\ApiAnita;
use App\Models\Stock\StkmovAgrupacionComprobante;
use App\Models\Ventas\Tipotransaccion;
use App\Support\Ventas\PedidoFacturaAnitaArchivosSupport;
use App\Support\Ventas\VillafrancaFacturacionSupport;
use App\Support\Ventas\VillafrancaPruebaVsRealSupport;
use Illuminate\Support\Facades\DB;

/**
 * Movimientos de stock por agrupación (Anita l-stkmov.c, totales, solo saldo, kilos).
 *
 * Primero lee las facturas del ERP. Anita completa los comprobantes que el ERP no tiene
 * (misma clave tipo + letra + sucursal + número + artículo). El saldo es kilos de salida
 * menos kilos de entrada. El signo sale de la configuración del comprobante; si no está
 * cargado, la salida de stock suma y la entrada resta. El porcentaje de importe y el
 * de kilos se miden contra el total del período. El cociente es el cociente de esos
 * dos porcentajes. Solo entran los grupos de venta 00G0–00G9, igual que l-stkmov:
 * GEN3 y el resto de SKU genéricos quedan afuera. Del ERP no entran Villafranca
 * (PV de división y reparto 101) ni el PV de prueba: este listado es Bierzo.
 */
final class StkmovAgrupacionReporteSupport
{
    /** @var list<array{codigo: string, nombre: string, signo: int}>|null */
    private static ?array $catalogoCache = null;

    /**
     * Comprobantes de venta que mueven stock, más los que estén solo en la configuración.
     *
     * @return list<array{codigo: string, nombre: string, signo: int}>
     */
    public static function catalogo(): array
    {
        if (self::$catalogoCache !== null) {
            return self::$catalogoCache;
        }

        $config = StkmovAgrupacionComprobante::mapaSignos();
        $out = [];
        $filas = Tipotransaccion::query()
            ->where('estado', 'A')
            ->whereIn('operacionstock', ['S', 'E'])
            ->whereNotNull('abreviatura')
            ->orderBy('abreviatura')
            ->get(['abreviatura', 'nombre', 'operacionstock']);

        foreach ($filas as $fila) {
            $codigo = strtoupper(trim((string) $fila->abreviatura));
            if (preg_match('/^[A-Z0-9]{1,3}$/', $codigo) !== 1 || isset($out[$codigo])) {
                continue;
            }
            $out[$codigo] = [
                'codigo' => $codigo,
                'nombre' => trim((string) $fila->nombre),
                'signo' => $config[$codigo] ?? (strtoupper((string) $fila->operacionstock) === 'E' ? -1 : 1),
            ];
        }

        foreach ($config as $codigo => $signo) {
            if (isset($out[$codigo])) {
                continue;
            }
            $out[$codigo] = [
                'codigo' => $codigo,
                'nombre' => '',
                'signo' => $signo,
            ];
        }

        ksort($out);
        self::$catalogoCache = array_values($out);

        return self::$catalogoCache;
    }

    /**
     * @param  list<string>  $codigos
     * @return array<string, int>
     */
    public static function signosDe(array $codigos): array
    {
        $pedidos = [];
        foreach ($codigos as $codigo) {
            $codigo = strtoupper(trim((string) $codigo));
            if ($codigo !== '') {
                $pedidos[$codigo] = true;
            }
        }

        $signos = [];
        foreach (self::catalogo() as $opcion) {
            if (isset($pedidos[$opcion['codigo']])) {
                $signos[$opcion['codigo']] = (int) $opcion['signo'];
            }
        }

        return $signos;
    }

    /**
     * @param  array{fecha_desde?: string, fecha_hasta?: string, comprobantes?: list<string>}  $filtros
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

        $signos = self::signosDe($filtros['comprobantes'] ?? []);
        if ($signos === []) {
            throw new \InvalidArgumentException('Indique al menos un comprobante.');
        }

        $erp = self::leerErp($desde, $hasta, $signos);
        $anita = self::leerAnita($desde, $hasta, $signos, $erp['claves']);
        $articulos = self::articulosPorSku(array_keys($erp['por_sku'] + $anita['por_sku']));
        $presentacion = self::presentar($erp['por_sku'], $anita['por_sku'], $articulos);

        $aviso = '';
        if ($anita['error'] !== '') {
            $aviso = 'Anita no respondió ('.$anita['error'].'). El listado muestra solo lo facturado en el ERP.';
        }

        return [
            'filas' => $presentacion['filas'],
            'totales' => [
                'articulos' => $presentacion['articulos'],
                'saldo' => $presentacion['saldo'],
                'importe' => $presentacion['importe'],
                'comprobantes_erp' => $erp['comprobantes'],
                'lineas_anita' => $anita['usadas'],
                'lineas_anita_omitidas' => $anita['omitidas'],
                'comprobantes' => implode(', ', array_keys($signos)),
            ],
            'aviso' => $aviso,
        ];
    }

    /**
     * @param  array<string, int>  $signos
     * @return array{por_sku: array<string, array<string, float|int>>, claves: array<string, true>, comprobantes: int}
     */
    private static function leerErp(string $desde, string $hasta, array $signos): array
    {
        $codigos = array_keys($signos);
        $pvFuera = self::puntoventaIdsFueraDeBierzo();
        $rows = DB::table('articulo_movimiento as am')
            ->join('venta as v', 'v.id', '=', 'am.venta_id')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'v.tipotransaccion_id')
            ->join('puntoventa as pv', 'pv.id', '=', 'v.puntoventa_id')
            ->join('articulo as a', 'a.id', '=', 'am.articulo_id')
            ->whereBetween('v.fecha', [$desde, $hasta])
            ->whereRaw(
                'UPPER(tt.abreviatura) IN ('.implode(',', array_fill(0, count($codigos), '?')).')',
                $codigos
            )
            ->when($pvFuera !== [], static fn ($q) => $q->whereNotIn('v.puntoventa_id', $pvFuera))
            ->select([
                'tt.abreviatura',
                'v.codigo as venta_codigo',
                'v.numerocomprobante',
                'pv.codigo as pv_codigo',
                'a.sku',
                'am.cantidad',
                'am.precio',
                'am.descuento',
                'v.descuento as venta_descuento',
            ])
            ->get();

        $porSku = [];
        $claves = [];
        $comprobantes = [];
        foreach ($rows as $row) {
            $tipo = strtoupper(trim((string) $row->abreviatura));
            $signo = $signos[$tipo] ?? 0;
            if ($signo === 0) {
                continue;
            }
            $sku = self::skuCorto((string) $row->sku);
            if ($sku === '') {
                continue;
            }
            $claveDoc = self::claveDocumento(
                $tipo,
                (string) $row->venta_codigo,
                (string) $row->pv_codigo,
                (int) $row->numerocomprobante,
            );
            $claves[$claveDoc.'|'.$sku] = true;
            $comprobantes[$claveDoc] = true;

            $abs = abs((float) $row->cantidad);
            $neto = self::precioNeto((float) $row->precio, (float) ($row->descuento ?? 0), (float) ($row->venta_descuento ?? 0));
            self::acumular($porSku, $sku, $abs * $signo, $abs * $neto * $signo, true);
        }

        return [
            'por_sku' => $porSku,
            'claves' => $claves,
            'comprobantes' => count($comprobantes),
        ];
    }

    /**
     * @param  array<string, int>  $signos
     * @param  array<string, true>  $clavesErp
     * @return array{por_sku: array<string, array<string, float|int>>, usadas: int, omitidas: int, error: string}
     */
    private static function leerAnita(string $desde, string $hasta, array $signos, array $clavesErp): array
    {
        $vacio = ['por_sku' => [], 'usadas' => 0, 'omitidas' => 0, 'error' => ''];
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
        $sql = 'SELECT stkv_articulo, stkv_tipo, stkv_letra, stkv_sucursal, stkv_nro,'
            .' SUM(stkv_cantidad) AS kilos,'
            .' SUM(stkv_cantidad * stkv_precio * (1 - stkv_descuento / 100) * (1 - stkv_dto_gral / 100)) AS importe'
            .' FROM stkmov'
            .' WHERE stkv_fecha >= '.$ymdDesde.' AND stkv_fecha <= '.$ymdHasta
            .' AND ('.implode(' OR ', $partes).')'
            .' GROUP BY stkv_articulo, stkv_tipo, stkv_letra, stkv_sucursal, stkv_nro';

        try {
            $raw = (new ApiAnita)->apiCall([
                'acc' => 'customSql',
                'campos' => 'stkv_articulo,stkv_tipo,stkv_letra,stkv_sucursal,stkv_nro,kilos,importe',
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

        $porSku = [];
        $usadas = 0;
        $omitidas = 0;
        foreach (ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
            $f = (array) $fila;
            $tipo = strtoupper(trim((string) ($f['stkv_tipo'] ?? '')));
            $signo = $signos[$tipo] ?? 0;
            if ($signo === 0) {
                continue;
            }
            $sku = self::skuCorto((string) ($f['stkv_articulo'] ?? ''));
            if ($sku === '') {
                continue;
            }
            if (self::sucursalFueraDeBierzo((int) ($f['stkv_sucursal'] ?? 0))) {
                continue;
            }
            $clave = $tipo.'|'
                .strtoupper(trim((string) ($f['stkv_letra'] ?? ''))).'|'
                .(int) ($f['stkv_sucursal'] ?? 0).'|'
                .(int) ($f['stkv_nro'] ?? 0).'|'
                .$sku;
            if (isset($clavesErp[$clave])) {
                $omitidas++;

                continue;
            }
            $kilos = (float) ($f['kilos'] ?? 0);
            $importe = (float) ($f['importe'] ?? 0);
            self::acumular($porSku, $sku, $kilos * $signo, $importe * $signo, false);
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
     * @param  array<string, array<string, float|int>>  $erp
     * @param  array<string, array<string, float|int>>  $anita
     * @param  array<string, array{id: int, descripcion: string, categoria: string, categoria_nombre: string}>  $articulos
     * @return array{filas: list<array<string, mixed>>, articulos: int, saldo: float, importe: float}
     */
    private static function presentar(array $erp, array $anita, array $articulos): array
    {
        $skus = array_unique(array_merge(array_keys($erp), array_keys($anita)));
        $grupos = [];
        foreach ($skus as $sku) {
            $kg = (float) ($erp[$sku]['kilos'] ?? 0) + (float) ($anita[$sku]['kilos'] ?? 0);
            $imp = (float) ($erp[$sku]['importe'] ?? 0) + (float) ($anita[$sku]['importe'] ?? 0);
            if (abs($kg) < 0.0000001 && abs($imp) < 0.0001) {
                continue;
            }
            $art = $articulos[$sku] ?? null;
            $codigo = self::codigoVisible((string) ($art['categoria'] ?? ''));
            if (! self::esGrupoVenta($codigo)) {
                continue;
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
            $origen = self::origen(
                (int) ($erp[$sku]['n'] ?? 0) > 0,
                (int) ($anita[$sku]['n'] ?? 0) > 0,
            );
            $grupos[$codigo]['articulos'][] = [
                'sku' => $sku,
                'sku_visible' => self::skuAnita($sku),
                'articulo_id' => (int) ($art['id'] ?? 0),
                'descripcion' => (string) ($art['descripcion'] ?? ''),
                'kilos' => $kg,
                'importe' => $imp,
                'origen' => $origen,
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
            $rows = DB::table('articulo as a')
                ->leftJoin('categoria as c', 'c.id', '=', 'a.categoria_id')
                ->whereIn('a.sku', $lote)
                ->get(['a.id', 'a.sku', 'a.descripcion', 'c.codigo as categoria', 'c.nombre as categoria_nombre']);
            foreach ($rows as $row) {
                $sku = self::skuCorto((string) $row->sku);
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

    /**
     * @param  array<string, array<string, float|int>>  $porSku
     */
    private static function acumular(array &$porSku, string $sku, float $kilos, float $importe, bool $esErp): void
    {
        if (! isset($porSku[$sku])) {
            $porSku[$sku] = ['kilos' => 0.0, 'importe' => 0.0, 'n' => 0];
        }
        $porSku[$sku]['kilos'] += $kilos;
        $porSku[$sku]['importe'] += $importe;
        $porSku[$sku]['n'] = (int) $porSku[$sku]['n'] + 1;
        if ($esErp) {
            $porSku[$sku]['erp'] = 1;
        }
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

    private static function precioNeto(float $precio, float $descuentoLinea, float $descuentoGeneral): float
    {
        return $precio * (1 - ($descuentoLinea / 100)) * (1 - ($descuentoGeneral / 100));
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

    public static function skuCorto(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return '';
        }
        if (preg_match('/^0*(\d+)$/', $sku, $m) === 1) {
            return $m[1] === '' ? '0' : $m[1];
        }
        $norm = ltrim($sku, '0');

        return $norm !== '' ? $norm : '0';
    }

    public static function skuAnita(string $sku): string
    {
        $sku = self::skuCorto($sku);
        if ($sku !== '' && ctype_digit($sku)) {
            return str_pad($sku, 13, '0', STR_PAD_LEFT);
        }

        return str_pad($sku, 13, '0', STR_PAD_LEFT);
    }

    public static function codigoVisible(string $codigo): string
    {
        $codigo = strtoupper(trim($codigo));
        if (preg_match('/^0*G(\d)$/', $codigo, $m) === 1) {
            return '00G'.$m[1];
        }

        return $codigo;
    }

    /** Grupos de venta del listado de Marcela (l-stkmov / stkagr 00G0–00G9). */
    public static function esGrupoVenta(string $codigo): bool
    {
        return preg_match('/^00G\d$/', self::codigoVisible($codigo)) === 1;
    }

    /**
     * PV ERP que no son facturación Bierzo: Villafranca, reparto 101 y prueba.
     *
     * @return list<int>
     */
    public static function puntoventaIdsFueraDeBierzo(): array
    {
        $ids = [];
        $division = (int) config('facturacion.PUNTOVENTA_DIVISION_ID', 0);
        if ($division > 0) {
            $ids[$division] = $division;
        }
        $reparto101 = VillafrancaFacturacionSupport::idPuntoVentaReparto101();
        if ($reparto101 > 0) {
            $ids[$reparto101] = $reparto101;
        }
        $prueba = (int) DB::table('puntoventa')
            ->where('codigo', VillafrancaPruebaVsRealSupport::PV_PRUEBA_CODIGO)
            ->value('id');
        if ($prueba > 0) {
            $ids[$prueba] = $prueba;
        }

        return array_values($ids);
    }

    public static function sucursalFueraDeBierzo(int $sucursal): bool
    {
        if ($sucursal <= 0) {
            return false;
        }
        $norm = PedidoFacturaAnitaArchivosSupport::normalizarSucursal((string) $sucursal);
        $divisionId = (int) config('facturacion.PUNTOVENTA_DIVISION_ID', 0);
        $codigoDivision = $divisionId > 0
            ? (string) DB::table('puntoventa')->where('id', $divisionId)->value('codigo')
            : '';
        $fuera = [
            $codigoDivision,
            VillafrancaFacturacionSupport::codigoPuntoVentaReparto101(),
            VillafrancaPruebaVsRealSupport::PV_PRUEBA_CODIGO,
        ];
        foreach ($fuera as $codigo) {
            if (PedidoFacturaAnitaArchivosSupport::normalizarSucursal((string) $codigo) === $norm) {
                return true;
            }
        }

        return false;
    }
}
