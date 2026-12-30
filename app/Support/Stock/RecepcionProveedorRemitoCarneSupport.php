<?php

namespace App\Support\Stock;

use App\ApiAnita;
use App\Models\Compras\Proveedor;
use App\Services\Arca\ArcaWsremcarneService;
use App\Services\Stock\RecepcionProveedorOrdencompraResolverService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\RemitoPrecioEditableSupport;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Remito Surmar en recepción: renglones desde Anita ventas stkmov (lote = stkv_certificado,
 * kilos/piezas por etiqueta; fecha_vto desde recepaper del certificado).
 * ARCA (wsremcarne) aporta estado, tropa fiscal si falta lote, y permite marcar ACE.
 */
final class RecepcionProveedorRemitoCarneSupport
{
    /** Aceptación total en registrarRecepcion. */
    public const ESTADO_ENTREGADO = 'ACE';

    /** Último punto de emisión cargado en una recepción Surmar (sesión del usuario). */
    private const SESION_PUNTO = 'recepcion_surmar_punto_remito';

    public static function habilitado(): bool
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return false;
        }
        if (! filter_var(config('arca_wsremcarne.habilitado', true), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        $empresas = config('arca_wsremcarne.empresas', []);

        return is_array($empresas) && $empresas !== [];
    }

    /**
     * Punto de emisión de los remitos cárnicos de Surmar (PV 00006).
     */
    public static function puntoEmision(): int
    {
        return (int) RemitoPrecioEditableSupport::CODIGO_PV_SURMAR_REMITOS;
    }

    public static function puntoRecordado(): int
    {
        $guardado = (int) session(self::SESION_PUNTO, 0);

        return $guardado > 0 ? $guardado : self::puntoEmision();
    }

    public static function recordarPunto(int $punto): void
    {
        if ($punto > 0) {
            session([self::SESION_PUNTO => $punto]);
        }
    }

    public static function armarReferencia(int $punto, string $numero): string
    {
        $digitos = ltrim(preg_replace('/\D/', '', $numero) ?? '', '0');
        if ($punto <= 0 || $digitos === '') {
            return '';
        }

        return 'REM '.$punto.'-'.$digitos;
    }

    public static function esProveedorSurmar(int $proveedorId): bool
    {
        if (! EntornoEmpresaSupport::esElBierzo() || $proveedorId <= 0) {
            return false;
        }

        $nombre = (string) Proveedor::query()->whereKey($proveedorId)->value('nombre');

        return $nombre !== '' && stripos($nombre, 'SURMAR') !== false;
    }

    /**
     * Lo que se guarda y lo que lee Anita: REM, el punto cargado y el número sin ceros.
     */
    public static function referenciaCanonico(string $texto): string
    {
        $texto = trim($texto);
        if ($texto === '') {
            return '';
        }

        $parsed = self::parsearNumero($texto, self::puntoRecordado());

        return 'REM '.$parsed['punto'].'-'.$parsed['numero'];
    }

    /**
     * Lo que ve el operador en el campo: solo el número.
     */
    public static function numeroVisible(string $texto): string
    {
        $texto = trim($texto);
        if ($texto === '') {
            return '';
        }

        try {
            return (string) self::parsearNumero($texto, self::puntoEmision())['numero'];
        } catch (RuntimeException) {
            return $texto;
        }
    }

    /**
     * @return array{punto: int, numero: int}
     */
    public static function parsearNumero(string $texto, ?int $puntoSiSoloNumero = null): array
    {
        $texto = trim($texto);
        if (preg_match('/(\d{1,5})\s*[-–]\s*(\d+)/', $texto, $m) === 1) {
            $punto = (int) ltrim($m[1], '0');
            $numero = (int) ltrim($m[2], '0');
            if ($punto <= 0 || $numero <= 0) {
                throw new RuntimeException('El número de remito tiene que ser mayor a cero.');
            }

            return ['punto' => $punto, 'numero' => $numero];
        }

        if ($puntoSiSoloNumero !== null && $puntoSiSoloNumero > 0 && preg_match('/^\s*(?:REM\s+)?\d+\s*$/i', $texto) === 1) {
            $numero = (int) ltrim(preg_replace('/\D/', '', $texto) ?? '', '0');
            if ($numero <= 0) {
                throw new RuntimeException('El número de remito tiene que ser mayor a cero.');
            }

            return ['punto' => $puntoSiSoloNumero, 'numero' => $numero];
        }

        throw new RuntimeException('Indique el punto y el número del remito, por ejemplo 6 y 9270.');
    }

    /**
     * @return array<string, mixed>
     */
    public static function consultar(int $proveedorId, string $numero, int $ordencompraId = 0, ?string $fechaRecepcion = null): array
    {
        self::assertHabilitado();
        $puntoFijo = self::esProveedorSurmar($proveedorId) ? self::puntoRecordado() : null;
        $parsed = self::parsearNumero($numero, $puntoFijo);
        if (self::esProveedorSurmar($proveedorId)) {
            self::recordarPunto((int) $parsed['punto']);
        }

        $esSurmar = self::esProveedorSurmar($proveedorId);
        $lineasAnita = [];
        if ($esSurmar) {
            $filasStkmov = self::leerStkmovSurmar($parsed['punto'], $parsed['numero']);
            if ($filasStkmov !== []) {
                $lineasAnita = self::cruzarStkmovSurmarConOc($filasStkmov, $ordencompraId);
                $lineasAnita = self::enriquecerFechaVtoDesdeRecepaper($lineasAnita);
            } else {
                // Fallback: pendmov agrega por SKU (sin lote).
                $lineasAnita = self::cruzarPendmovSurmarConOc(
                    self::leerPendmovSurmar($parsed['punto'], $parsed['numero']),
                    $ordencompraId
                );
            }
        }

        $remitoArca = self::consultarArcaOpcional($proveedorId, $parsed['punto'], $parsed['numero']);
        $estado = (string) ($remitoArca['estado'] ?? '');
        $mercaderiasArca = $remitoArca['mercaderias'] ?? [];
        $fuenteLineas = 'arca';
        if ($lineasAnita !== []) {
            $lineasArca = self::cruzarMercaderiaConOc($mercaderiasArca, $ordencompraId, false);
            $lineas = self::enriquecerLineasAnitaConTropasArca($lineasAnita, $lineasArca, $mercaderiasArca);
            $fuenteLineas = self::contarTropasEnLineas($lineas) > 0
                ? 'surmar_anita_arca'
                : 'surmar_anita';
        } else {
            $lineas = self::cruzarMercaderiaConOc($mercaderiasArca, $ordencompraId);
        }
        $lineas = self::aplicarLoteDesdeTropa($lineas);
        $lineas = self::completarArticulosFueraDeOc($lineas);
        $lineas = self::completarDatosLineasSinSaldo($lineas, $ordencompraId, $fechaRecepcion);
        $yaEntregado = in_array($estado, ['ACE', 'ACP'], true);

        if ($lineas === []) {
            $avisoArca = (string) ($remitoArca['aviso'] ?? '');
            $tieneArca = trim((string) ($remitoArca['cod_remito'] ?? '')) !== ''
                || ($mercaderiasArca !== []);
            if (! $tieneArca) {
                throw new RuntimeException(
                    $avisoArca !== ''
                        ? $avisoArca
                        : ('No se encontró el remito REM R '.$parsed['punto'].'-'.$parsed['numero']
                            .' en Surmar (/usr2/surmar) ni en ARCA.')
                );
            }
        }

        return [
            'cod_remito' => (string) ($remitoArca['cod_remito'] ?? ''),
            'estado' => $estado,
            'estado_etiqueta' => $estado !== '' ? self::etiquetaEstado($estado) : ($lineasAnita !== [] ? 'Surmar (Anita)' : 'Sin estado'),
            'tipo_comprobante' => (int) ($remitoArca['tipo_comprobante'] ?? 995),
            'punto_emision' => (int) ($remitoArca['punto_emision'] ?? $parsed['punto']),
            'nro_remito' => (string) ($remitoArca['nro_remito'] ?? $parsed['numero']),
            'cod_autorizacion' => (string) ($remitoArca['cod_autorizacion'] ?? ''),
            'fecha_emision' => (string) ($remitoArca['fecha_emision'] ?? ''),
            'fecha_vencimiento' => (string) ($remitoArca['fecha_vencimiento'] ?? ''),
            'cuit_titular' => (string) ($remitoArca['cuit_titular'] ?? ''),
            'cuit_receptor' => (string) ($remitoArca['cuit_receptor'] ?? ''),
            'categoria_receptor' => (int) ($remitoArca['categoria_receptor'] ?? 0),
            'tipo_receptor' => (string) ($remitoArca['tipo_receptor'] ?? ''),
            'mercaderias' => $mercaderiasArca,
            'cuit_emisor' => (string) ($remitoArca['cuit_emisor'] ?? ''),
            'fuente_lineas' => $fuenteLineas,
            'lineas' => $lineas,
            'extras_fuera_oc' => self::contarExtrasFueraDeOc($lineas),
            'sin_articulo' => self::contarSinArticulo($lineas),
            'tropas_aplicadas' => self::contarTropasEnLineas($lineas),
            'ya_entregado' => $yaEntregado,
            'aceptacion_arca' => $yaEntregado
                ? self::aceptacionArca((int) ($remitoArca['cod_remito'] ?? 0))
                : null,
            'aviso_arca' => (string) ($remitoArca['aviso'] ?? ''),
        ];
    }

    /**
     * Completa tropa/lote de Anita con mercadería ARCA (misma OC / artículo / orden).
     *
     * @param  list<array<string, mixed>>  $lineasAnita
     * @param  list<array<string, mixed>>  $lineasArcaCruzadas
     * @param  list<array<string, mixed>>  $mercaderiasArca
     * @return list<array<string, mixed>>
     */
    public static function enriquecerLineasAnitaConTropasArca(
        array $lineasAnita,
        array $lineasArcaCruzadas,
        array $mercaderiasArca = [],
    ): array {
        if ($lineasAnita === []) {
            return $lineasAnita;
        }

        $candidatas = $lineasArcaCruzadas !== []
            ? $lineasArcaCruzadas
            : array_map(static function (array $m): array {
                return [
                    'orden' => (int) ($m['orden'] ?? 0),
                    'cod_tipo_prod' => (string) ($m['cod_tipo_prod'] ?? ''),
                    'tropa' => (int) ($m['tropa'] ?? 0),
                    'kilos' => (float) ($m['kilos'] ?? 0),
                    'unidades' => (float) ($m['unidades'] ?? 0),
                    'ordencompra_articulo_id' => 0,
                    'articulo_id' => 0,
                    'sku' => '',
                    'descripcion' => '',
                ];
            }, $mercaderiasArca);

        if ($candidatas === []) {
            return $lineasAnita;
        }

        $porOcLinea = [];
        $porArticulo = [];
        $porOrden = [];
        $porSku = [];
        foreach ($candidatas as $idx => $m) {
            if ((int) ($m['tropa'] ?? 0) <= 0) {
                continue;
            }
            $ocId = (int) ($m['ordencompra_articulo_id'] ?? 0);
            $artId = (int) ($m['articulo_id'] ?? 0);
            $orden = (int) ($m['orden'] ?? 0);
            $sku = ltrim(trim((string) ($m['sku'] ?? '')), '0');
            if ($ocId > 0) {
                $porOcLinea[$ocId][] = $idx;
            }
            if ($artId > 0) {
                $porArticulo[$artId][] = $idx;
            }
            if ($orden > 0) {
                $porOrden[$orden][] = $idx;
            }
            if ($sku !== '') {
                $porSku[$sku][] = $idx;
            }
        }

        $usadas = [];
        foreach ($lineasAnita as &$lin) {
            if ((int) ($lin['tropa'] ?? 0) > 0) {
                continue;
            }
            $idxs = [];
            $ocId = (int) ($lin['ordencompra_articulo_id'] ?? 0);
            $artId = (int) ($lin['articulo_id'] ?? 0);
            $orden = (int) ($lin['orden'] ?? 0);
            $sku = ltrim(trim((string) ($lin['sku'] ?? '')), '0');
            foreach ([
                $ocId > 0 ? ($porOcLinea[$ocId] ?? []) : [],
                $artId > 0 ? ($porArticulo[$artId] ?? []) : [],
                $sku !== '' ? ($porSku[$sku] ?? []) : [],
                $orden > 0 ? ($porOrden[$orden] ?? []) : [],
            ] as $grupo) {
                foreach ($grupo as $idx) {
                    if (! isset($usadas[$idx])) {
                        $idxs[] = $idx;
                    }
                }
                if ($idxs !== []) {
                    break;
                }
            }
            if ($idxs === []) {
                continue;
            }

            $kilosAnita = (float) ($lin['kilos'] ?? 0);
            usort($idxs, static function (int $a, int $b) use ($candidatas, $kilosAnita): int {
                $da = abs((float) ($candidatas[$a]['kilos'] ?? 0) - $kilosAnita);
                $db = abs((float) ($candidatas[$b]['kilos'] ?? 0) - $kilosAnita);

                return $da <=> $db;
            });
            $match = $candidatas[$idxs[0]];
            $usadas[$idxs[0]] = true;
            $tropa = (int) ($match['tropa'] ?? 0);
            $lin['tropa'] = $tropa;
            if (trim((string) ($lin['cod_tipo_prod'] ?? '')) === '' && trim((string) ($match['cod_tipo_prod'] ?? '')) !== '') {
                $lin['cod_tipo_prod'] = (string) $match['cod_tipo_prod'];
            }
        }
        unset($lin);

        return $lineasAnita;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @return list<array<string, mixed>>
     */
    private static function aplicarLoteDesdeTropa(array $lineas): array
    {
        foreach ($lineas as &$lin) {
            $tropa = (int) ($lin['tropa'] ?? 0);
            $lote = trim((string) ($lin['lote_proveedor'] ?? ''));
            if ($lote === '' && $tropa > 0) {
                $lin['lote_proveedor'] = (string) $tropa;
            }
        }
        unset($lin);

        return $lineas;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    private static function contarTropasEnLineas(array $lineas): int
    {
        $n = 0;
        foreach ($lineas as $lin) {
            if ((int) ($lin['tropa'] ?? 0) > 0 || trim((string) ($lin['lote_proveedor'] ?? '')) !== '') {
                $n++;
            }
        }

        return $n;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function consultarArcaOpcional(int $proveedorId, int $punto, int $numero): ?array
    {
        $cuits = self::esProveedorSurmar($proveedorId)
            ? array_values(array_unique([self::cuitTitular(), self::cuitProveedor($proveedorId)]))
            : [self::cuitProveedor($proveedorId)];

        $empresaCert = self::empresaCertificado();
        $ultimoError = null;
        foreach ($cuits as $cuitCandidato) {
            try {
                $remito = app(ArcaWsremcarneService::class)->consultarRemitoPorComprobante(
                    $empresaCert,
                    $cuitCandidato,
                    $punto,
                    $numero,
                );
                $remito['cuit_emisor'] = (string) $cuitCandidato;

                return $remito;
            } catch (\Throwable $e) {
                $ultimoError = $e;
            }
        }

        return $ultimoError === null ? null : ['aviso' => $ultimoError->getMessage(), 'mercaderias' => []];
    }

    /**
     * Renglones del remito Surmar con lote (como a-stock COM): ventas.stkmov.
     * stkv_certificado = «Lote Nro.» de pantalla; stkv_cantidad = kilos netos; stkv_cant_unidad = piezas.
     *
     * @return list<object>
     */
    private static function leerStkmovSurmar(int $punto, int $numero): array
    {
        $path = rtrim((string) config('anita.surmar_path', '/usr2/surmar'), '/') ?: '/usr2/surmar';
        $api = new ApiAnita();
        $raw = $api->apiCall([
            'acc' => 'list',
            'sistema' => 'ventas',
            'path_sistema' => $path,
            'tabla' => 'stkmov',
            'campos' => 'stkv_articulo,stkv_nro_orden,stkv_cantidad,stkv_cant_unidad,stkv_tropa,stkv_certificado,stkv_tipo,stkv_letra,stkv_sucursal,stkv_nro',
            'whereArmado' => " WHERE stkv_tipo='REM' AND stkv_letra='R'"
                .' AND stkv_sucursal='.$punto
                .' AND stkv_nro='.$numero.' ',
            'orderBy' => 'stkv_nro_orden',
        ]);
        $msg = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($msg !== null) {
            throw new RuntimeException('Surmar Anita stkmov: '.$msg);
        }

        return ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '');
    }

    /**
     * Fallback sin lote: pendmov (puede agregar varios lotes del mismo SKU).
     *
     * @return list<object>
     */
    private static function leerPendmovSurmar(int $punto, int $numero): array
    {
        $path = rtrim((string) config('anita.surmar_path', '/usr2/surmar'), '/') ?: '/usr2/surmar';
        $api = new ApiAnita();
        $raw = $api->apiCall([
            'acc' => 'list',
            'sistema' => 'ventas',
            'path_sistema' => $path,
            'tabla' => 'pendmov',
            'campos' => 'penv_articulo,penv_cantidad,penv_pieza,penv_orden,penv_tipo,penv_letra,penv_sucursal,penv_nro',
            'whereArmado' => " WHERE penv_tipo='REM' AND penv_letra='R'"
                .' AND penv_sucursal='.$punto
                .' AND penv_nro='.$numero.' ',
            'orderBy' => 'penv_orden',
        ]);
        $msg = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($msg !== null) {
            throw new RuntimeException('Surmar Anita: '.$msg);
        }

        return ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '');
    }

    /**
     * Un renglón Anita por lote (no agregar por SKU).
     *
     * @param  list<object|array<string, mixed>>  $filasStkmov
     * @return list<array<string, mixed>>
     */
    private static function cruzarStkmovSurmarConOc(array $filasStkmov, int $ordencompraId): array
    {
        [$ocPorSku, $sinSaldoPorSku] = self::ocPorSku($ordencompraId);
        $indiceSku = [];
        $lineas = [];
        $ordenFallback = 0;
        foreach ($filasStkmov as $fila) {
            $f = is_array($fila) ? $fila : (array) $fila;
            $skuRaw = trim((string) ($f['stkv_articulo'] ?? ''));
            $sku = ltrim($skuRaw, '0');
            if ($sku === '') {
                continue;
            }
            $ordenFallback++;
            $kilos = round((float) ($f['stkv_cantidad'] ?? 0), 4);
            $unidades = round((float) ($f['stkv_cant_unidad'] ?? 0), 4);
            $lote = trim((string) ($f['stkv_certificado'] ?? ''));
            $tropaAnita = (int) ($f['stkv_tropa'] ?? 0);
            $candidatas = $ocPorSku[$sku] ?? [];
            $pos = $indiceSku[$sku] ?? 0;
            $match = $candidatas !== []
                ? $candidatas[min($pos, count($candidatas) - 1)]
                : null;
            $indiceSku[$sku] = $pos + 1;
            $sinSaldo = $match ? null : ($sinSaldoPorSku[$sku] ?? null);

            $ordenStk = $f['stkv_nro_orden'] ?? null;
            $lineas[] = self::marcaSinSaldo($sinSaldo) + [
                'orden' => ($ordenStk !== null && $ordenStk !== '')
                    ? (int) $ordenStk
                    : $ordenFallback,
                'cod_tipo_prod' => '',
                'tropa' => $tropaAnita,
                'lote_proveedor' => $lote,
                'fecha_vto' => '',
                'kilos' => $kilos,
                'unidades' => $unidades,
                'cantidad_sugerida' => $kilos > 0.000001 ? $kilos : $unidades,
                'ordencompra_articulo_id' => $match ? (int) $match->ordencompra_articulo_id : 0,
                'articulo_id' => $match ? (int) $match->articulo_id : 0,
                'sku' => $match ? (string) $match->sku : $sku,
                'descripcion' => $match ? (string) $match->descripcion : '',
            ];
        }

        return $lineas;
    }

    /**
     * Fecha de vto del lote: recepaper del certificado (misma lógica que muestra a-stock).
     *
     * @param  list<array<string, mixed>>  $lineas
     * @return list<array<string, mixed>>
     */
    private static function enriquecerFechaVtoDesdeRecepaper(array $lineas): array
    {
        $path = rtrim((string) config('anita.surmar_path', '/usr2/surmar'), '/') ?: '/usr2/surmar';
        $api = new ApiAnita();
        $cache = [];

        foreach ($lineas as &$lin) {
            if (trim((string) ($lin['fecha_vto'] ?? '')) !== '') {
                continue;
            }
            $lote = trim((string) ($lin['lote_proveedor'] ?? ''));
            $skuAnita = ltrim(trim((string) ($lin['sku'] ?? '')), '0');
            if ($lote === '' || ! preg_match('/^[A-Za-z0-9\\-\\/ ]{1,40}$/', $lote)) {
                continue;
            }
            $cacheKey = $lote.'|'.$skuAnita;
            if (! array_key_exists($cacheKey, $cache)) {
                $cache[$cacheKey] = self::buscarFechaVtoRecepaper($api, $path, $lote, $skuAnita, (float) ($lin['kilos'] ?? 0));
            }
            if ($cache[$cacheKey] !== null) {
                $lin['fecha_vto'] = $cache[$cacheKey];
            }
        }
        unset($lin);

        return $lineas;
    }

    private static function buscarFechaVtoRecepaper(
        ApiAnita $api,
        string $path,
        string $lote,
        string $skuAnita,
        float $kilos,
    ): ?string {
        $loteSql = str_replace("'", '', $lote);
        $where = " WHERE recap_certificado='".$loteSql."'";
        if ($skuAnita !== '') {
            $skuPad = str_pad($skuAnita, 13, '0', STR_PAD_LEFT);
            $where .= " AND (recap_articulo='".$skuPad."' OR recap_articulo='".$skuAnita."')";
        }
        $raw = $api->apiCall([
            'acc' => 'list',
            'sistema' => 'compras',
            'path_sistema' => $path,
            'tabla' => 'recepaper',
            'campos' => 'recap_articulo,recap_peso_neto,recap_fecha_vto,recap_fecha_emi,recap_nro_establ,recap_certificado,recap_desc',
            'whereArmado' => $where.' ',
            'orderBy' => 'recap_fecha_emi DESC',
        ]);
        $msg = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($msg !== null) {
            return null;
        }
        $rows = ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '');
        if ($rows === []) {
            return null;
        }
        $best = (array) $rows[0];
        foreach ($rows as $row) {
            $r = (array) $row;
            if (abs((float) ($r['recap_peso_neto'] ?? 0) - $kilos) < 0.011) {
                $best = $r;
                break;
            }
        }

        return self::fechaAnitaAIso((string) ($best['recap_fecha_vto'] ?? ''));
    }

    private static function fechaAnitaAIso(string $ymd): ?string
    {
        $ymd = preg_replace('/\D+/', '', $ymd) ?? '';
        if (strlen($ymd) !== 8) {
            return null;
        }
        $y = (int) substr($ymd, 0, 4);
        $m = (int) substr($ymd, 4, 2);
        $d = (int) substr($ymd, 6, 2);
        if (! checkdate($m, $d, $y)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }

    /**
     * Si el SKU del remito no está en la OC, igual se resuelve contra el maestro
     * para poder cargarlo como artículo extra (no se descarta el renglón).
     *
     * @param  list<array<string, mixed>>  $lineas
     * @return list<array<string, mixed>>
     */
    private static function completarArticulosFueraDeOc(array $lineas): array
    {
        $skus = [];
        foreach ($lineas as $lin) {
            if ((int) ($lin['articulo_id'] ?? 0) > 0) {
                continue;
            }
            $sku = ltrim(trim((string) ($lin['sku'] ?? '')), '0');
            if ($sku !== '') {
                $skus[$sku] = true;
            }
        }

        $mapa = self::articulosPorSku(array_keys($skus));
        foreach ($lineas as &$lin) {
            $articuloId = (int) ($lin['articulo_id'] ?? 0);
            $ocLineaId = (int) ($lin['ordencompra_articulo_id'] ?? 0);
            if ($articuloId > 0 && $ocLineaId > 0) {
                $lin['tipo_linea'] = 'OC';
                $lin['fuera_oc'] = false;
                continue;
            }

            $sku = ltrim(trim((string) ($lin['sku'] ?? '')), '0');
            $art = $sku !== '' ? ($mapa[$sku] ?? null) : null;
            if (! empty($lin['oc_linea_sin_saldo_id'])) {
                // El artículo está en la OC: se respeta el de esa línea aunque haya SKU repetido.
                $lin['articulo_id'] = (int) $lin['articulo_sin_saldo_id'];
                $lin['ordencompra_articulo_id'] = 0;
                $lin['tipo_linea'] = 'EXTRA';
                $lin['fuera_oc'] = true;
                $lin['sin_saldo_oc'] = true;

                continue;
            }
            if ($art !== null) {
                $lin['articulo_id'] = (int) $art->id;
                $lin['sku'] = (string) $art->sku;
                $lin['descripcion'] = (string) $art->descripcion;
                $lin['unidadmedida_id'] = (int) ($art->unidadmedida_id ?? 0);
                $coef = (float) ($art->coeficienteconversion ?? 1);
                $lin['coeficienteconversion'] = $coef > 0 ? $coef : 1.0;
                $lin['ordencompra_articulo_id'] = 0;
                $lin['tipo_linea'] = 'EXTRA';
                $lin['fuera_oc'] = true;
                continue;
            }

            $lin['tipo_linea'] = '';
            $lin['fuera_oc'] = $sku !== '';
        }
        unset($lin);

        return $lineas;
    }

    /**
     * @param  list<string>  $skusNorm
     * @return array<string, object>
     */
    private static function articulosPorSku(array $skusNorm): array
    {
        if ($skusNorm === []) {
            return [];
        }

        $variantes = [];
        foreach ($skusNorm as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $variantes[] = $sku;
            $variantes[] = str_pad($sku, 13, '0', STR_PAD_LEFT);
        }
        $variantes = array_values(array_unique($variantes));
        if ($variantes === []) {
            return [];
        }

        $filas = DB::table('articulo')
            ->whereIn('sku', $variantes)
            ->orderBy('id')
            ->get(['id', 'sku', 'descripcion', 'unidadmedida_id', 'coeficienteconversion', 'estado']);

        $mapa = [];
        foreach ($filas as $fila) {
            $norm = ltrim(trim((string) $fila->sku), '0');
            if ($norm === '') {
                continue;
            }
            $activo = strtoupper(trim((string) ($fila->estado ?? ''))) === 'ACTIVO';
            if (! isset($mapa[$norm]) || $activo) {
                $mapa[$norm] = $fila;
            }
        }

        return $mapa;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    private static function contarExtrasFueraDeOc(array $lineas): int
    {
        $n = 0;
        foreach ($lineas as $lin) {
            if (! empty($lin['fuera_oc']) && (int) ($lin['articulo_id'] ?? 0) > 0) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    private static function contarSinArticulo(array $lineas): int
    {
        $n = 0;
        foreach ($lineas as $lin) {
            if ((int) ($lin['articulo_id'] ?? 0) <= 0) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * Separa las líneas OC con saldo (las que muestra la grilla) de las agotadas o cerradas.
     *
     * @return array{0: array<string, list<object>>, 1: array<string, object>}
     */
    private static function ocPorSku(int $ordencompraId): array
    {
        $ocPorSku = [];
        $sinSaldoPorSku = [];
        if ($ordencompraId <= 0) {
            return [$ocPorSku, $sinSaldoPorSku];
        }
        $recibidos = RecepcionProveedorOcPendienteSupport::cantidadesRecibidasPorLineaOc($ordencompraId);
        $filas = DB::table('ordencompra_articulo as oa')
            ->join('articulo as a', 'a.id', '=', 'oa.articulo_id')
            ->where('oa.ordencompra_id', $ordencompraId)
            ->orderBy('oa.id')
            ->get([
                'oa.id as ordencompra_articulo_id', 'a.id as articulo_id', 'a.sku', 'a.descripcion',
                'oa.cantidad', 'oa.estado_linea_oc',
            ]);
        foreach ($filas as $fila) {
            $sku = ltrim(trim((string) $fila->sku), '0');
            if ($sku === '') {
                continue;
            }
            if (self::lineaOcDisponible($fila, $recibidos)) {
                $ocPorSku[$sku][] = $fila;
            } else {
                $sinSaldoPorSku[$sku] ??= $fila;
            }
        }

        return [$ocPorSku, $sinSaldoPorSku];
    }

    /**
     * @param  array<int, float>  $recibidos
     */
    private static function lineaOcDisponible(object $fila, array $recibidos): bool
    {
        return RecepcionProveedorOcPendienteSupport::lineaDisponibleParaRecepcion(
            $fila,
            (float) ($recibidos[(int) $fila->ordencompra_articulo_id] ?? 0)
        );
    }

    /**
     * @return array<string, int|string>
     */
    private static function marcaSinSaldo(?object $fila): array
    {
        if ($fila === null) {
            return [];
        }

        return [
            'oc_linea_sin_saldo_id' => (int) $fila->ordencompra_articulo_id,
            'articulo_sin_saldo_id' => (int) $fila->articulo_id,
            'sku' => (string) $fila->sku,
            'descripcion' => (string) $fila->descripcion,
        ];
    }

    /**
     * El extra por falta de saldo toma precio, coeficiente, depósito y moneda de su línea OC.
     *
     * @param  list<array<string, mixed>>  $lineas
     * @return list<array<string, mixed>>
     */
    private static function completarDatosLineasSinSaldo(array $lineas, int $ordencompraId, ?string $fechaRecepcion): array
    {
        $ids = array_values(array_unique(array_map('intval', array_column($lineas, 'oc_linea_sin_saldo_id'))));
        if ($ids === []) {
            return $lineas;
        }

        $datos = app(RecepcionProveedorOrdencompraResolverService::class)
            ->datosLineasOc($ordencompraId, $ids, $fechaRecepcion);
        $campos = array_flip([
            'precio', 'moneda_id', 'cotizacion', 'centrocosto_id',
            'coeficienteconversion', 'coeficiente_proveedor', 'coeficiente_articulo',
            'um_compra', 'um_stock', 'deposito_id', 'depositoentrega_id', 'deposito_nombre',
            'es_deposito_formula', 'articulo_stock_id', 'articulo_stock_sku',
        ]);

        foreach ($lineas as &$lin) {
            $id = (int) ($lin['oc_linea_sin_saldo_id'] ?? 0);
            unset($lin['oc_linea_sin_saldo_id'], $lin['articulo_sin_saldo_id']);
            if ($id <= 0) {
                continue;
            }
            $lin['datos_oc'] = isset($datos[$id]) ? array_intersect_key($datos[$id], $campos) : null;
        }
        unset($lin);

        return $lineas;
    }

    /**
     * Fecha y CUIT de quien aceptó el remito. Si el historial falla, el aviso sale sin esos datos.
     *
     * @return array{fecha: string, cuit: string, usuario: string}|null
     */
    private static function aceptacionArca(int $codRemito): ?array
    {
        if ($codRemito <= 0) {
            return null;
        }

        try {
            $estados = app(ArcaWsremcarneService::class)->consultarEstadosRemito(self::empresaCertificado(), $codRemito);
        } catch (\Throwable) {
            return null;
        }

        return self::aceptacionDesdeHistorial($estados);
    }

    /**
     * @param  list<array{estado: string, fecha: string, cuit_usuario: string, desc_usuario: string}>  $estados
     * @return array{fecha: string, cuit: string, usuario: string}|null
     */
    public static function aceptacionDesdeHistorial(array $estados): ?array
    {
        foreach (array_reverse($estados) as $e) {
            $estado = mb_strtolower(trim((string) ($e['estado'] ?? '')));
            if (! in_array($estado, ['ace', 'acp'], true) && ! str_starts_with($estado, 'aceptado')) {
                continue;
            }

            $cuit = (string) ($e['cuit_usuario'] ?? '');
            $usuario = trim((string) ($e['desc_usuario'] ?? ''));
            $fecha = (string) ($e['fecha'] ?? '');

            return [
                'fecha' => preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $fecha, $m) === 1 ? "{$m[3]}/{$m[2]}/{$m[1]}" : $fecha,
                'cuit' => preg_match('/^(\d{2})(\d{8})(\d)$/', $cuit, $m) === 1 ? "{$m[1]}-{$m[2]}-{$m[3]}" : $cuit,
                'usuario' => $usuario !== $cuit ? $usuario : '',
            ];
        }

        return null;
    }

    /**
     * @param  list<object|array<string, mixed>>  $filasPendmov
     * @return list<array<string, mixed>>
     */
    private static function cruzarPendmovSurmarConOc(array $filasPendmov, int $ordencompraId): array
    {
        $porSku = [];
        foreach ($filasPendmov as $fila) {
            $f = is_array($fila) ? $fila : (array) $fila;
            $skuRaw = trim((string) ($f['penv_articulo'] ?? ''));
            $sku = ltrim($skuRaw, '0');
            if ($sku === '') {
                continue;
            }
            if (! isset($porSku[$sku])) {
                $porSku[$sku] = [
                    'sku' => $sku,
                    'kilos' => 0.0,
                    'unidades' => 0.0,
                    'orden' => (int) ($f['penv_orden'] ?? 0),
                ];
            }
            $porSku[$sku]['kilos'] += (float) ($f['penv_cantidad'] ?? 0);
            $porSku[$sku]['unidades'] += (float) ($f['penv_pieza'] ?? 0);
        }

        [$ocPorSku, $sinSaldoPorSku] = self::ocPorSku($ordencompraId);
        $usadas = [];
        $lineas = [];
        $orden = 0;
        foreach ($porSku as $sku => $agg) {
            $orden++;
            $match = null;
            foreach ($ocPorSku[$sku] ?? [] as $candidata) {
                $idLinea = (int) $candidata->ordencompra_articulo_id;
                if (isset($usadas[$idLinea])) {
                    continue;
                }
                $usadas[$idLinea] = true;
                $match = $candidata;
                break;
            }
            $kilos = round($agg['kilos'], 4);
            $unidades = round($agg['unidades'], 4);
            $lineas[] = self::marcaSinSaldo($match ? null : ($sinSaldoPorSku[$sku] ?? null)) + [
                'orden' => $agg['orden'] > 0 ? $agg['orden'] : $orden,
                'cod_tipo_prod' => '',
                'tropa' => 0,
                'lote_proveedor' => '',
                'fecha_vto' => '',
                'kilos' => $kilos,
                'unidades' => $unidades,
                'cantidad_sugerida' => $kilos > 0.000001 ? $kilos : $unidades,
                'ordencompra_articulo_id' => $match ? (int) $match->ordencompra_articulo_id : 0,
                'articulo_id' => $match ? (int) $match->articulo_id : 0,
                'sku' => $match ? (string) $match->sku : $sku,
                'descripcion' => $match ? (string) $match->descripcion : '',
            ];
        }

        return $lineas;
    }

    /**
     * @return array<string, mixed>
     */
    public static function marcarEntregado(int $codRemito, int $categoriaReceptor = 0): array
    {
        self::assertHabilitado();
        if ($codRemito <= 0) {
            throw new RuntimeException('Primero traiga el remito desde ARCA.');
        }

        return app(ArcaWsremcarneService::class)->registrarRecepcion(
            self::empresaCertificado(),
            $codRemito,
            self::ESTADO_ENTREGADO,
            $categoriaReceptor,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $mercaderias
     * @return list<array<string, mixed>>
     */
    private static function cruzarMercaderiaConOc(array $mercaderias, int $ordencompraId, bool $soloConSaldo = true): array
    {
        $porCodigo = [];
        $sinSaldoPorCodigo = [];
        if ($ordencompraId > 0) {
            $recibidos = $soloConSaldo
                ? RecepcionProveedorOcPendienteSupport::cantidadesRecibidasPorLineaOc($ordencompraId)
                : [];
            $filas = DB::table('ordencompra_articulo as oa')
                ->join('articulo as a', 'a.id', '=', 'oa.articulo_id')
                ->where('oa.ordencompra_id', $ordencompraId)
                ->orderBy('oa.id')
                ->get([
                    'oa.id as ordencompra_articulo_id', 'a.id as articulo_id', 'a.sku', 'a.descripcion',
                    'a.grupocarne', 'a.tipocarne', 'oa.cantidad', 'oa.estado_linea_oc',
                ]);
            foreach ($filas as $fila) {
                $clave = ((int) $fila->grupocarne).'.'.((int) $fila->tipocarne);
                if ($clave === '0.0') {
                    continue;
                }
                if ($soloConSaldo && ! self::lineaOcDisponible($fila, $recibidos)) {
                    $sinSaldoPorCodigo[$clave] ??= $fila;

                    continue;
                }
                $porCodigo[$clave][] = $fila;
            }
        }

        $usadas = [];
        $lineas = [];
        foreach ($mercaderias as $m) {
            $clave = self::claveTipoProd((string) ($m['cod_tipo_prod'] ?? ''));
            $kilos = (float) ($m['kilos'] ?? 0);
            $unidades = (float) ($m['unidades'] ?? 0);
            $cantidad = $kilos > 0.000001 ? $kilos : $unidades;
            $match = null;
            foreach ($porCodigo[$clave] ?? [] as $candidata) {
                $idLinea = (int) $candidata->ordencompra_articulo_id;
                if (isset($usadas[$idLinea])) {
                    continue;
                }
                $usadas[$idLinea] = true;
                $match = $candidata;
                break;
            }

            $tropa = (int) ($m['tropa'] ?? 0);
            $lineas[] = self::marcaSinSaldo($match ? null : ($sinSaldoPorCodigo[$clave] ?? null)) + [
                'orden' => (int) ($m['orden'] ?? 0),
                'cod_tipo_prod' => (string) ($m['cod_tipo_prod'] ?? ''),
                'tropa' => $tropa,
                'lote_proveedor' => $tropa > 0 ? (string) $tropa : '',
                'kilos' => $kilos,
                'unidades' => $unidades,
                'cantidad_sugerida' => $cantidad,
                'articulo_id' => $match ? (int) $match->articulo_id : null,
                'ordencompra_articulo_id' => $match ? (int) $match->ordencompra_articulo_id : null,
                'sku' => $match ? (string) $match->sku : '',
                'descripcion' => $match ? (string) $match->descripcion : '',
            ];
        }

        return $lineas;
    }

    private static function claveTipoProd(string $codTipoProd): string
    {
        $partes = explode('.', trim($codTipoProd), 2);
        $grupo = (int) ($partes[0] ?? 0);
        $tipo = (int) ($partes[1] ?? 0);

        return $grupo.'.'.$tipo;
    }

    private static function cuitTitular(): int
    {
        $digits = preg_replace('/\D+/', '', (string) config('arca_wsremcarne.cuit_titular_default', '')) ?? '';
        if (strlen($digits) !== 11) {
            throw new RuntimeException('Falta el CUIT titular del remito cárnico.');
        }

        return (int) $digits;
    }

    private static function cuitProveedor(int $proveedorId): int
    {
        if ($proveedorId <= 0) {
            throw new RuntimeException('Cargue el proveedor antes de consultar el remito.');
        }
        $proveedor = Proveedor::query()->find($proveedorId);
        if ($proveedor === null) {
            throw new RuntimeException('No se encontró el proveedor.');
        }
        $digits = preg_replace('/\D+/', '', (string) ($proveedor->nroinscripcion ?? '')) ?? '';
        if (strlen($digits) !== 11) {
            throw new RuntimeException('El proveedor no tiene CUIT de 11 dígitos. ARCA identifica al emisor del remito con ese CUIT.');
        }

        return (int) $digits;
    }

    private static function empresaCertificado(): int
    {
        $empresas = config('arca_wsremcarne.empresas', []);
        if (! is_array($empresas) || $empresas === []) {
            throw new RuntimeException('wsremcarne no tiene certificado configurado.');
        }

        return (int) array_key_first($empresas);
    }

    private static function assertHabilitado(): void
    {
        if (! self::habilitado()) {
            throw new RuntimeException('El remito cárnico ARCA no está habilitado en este entorno.');
        }
    }

    private static function etiquetaEstado(string $estado): string
    {
        return match ($estado) {
            'ACE' => 'Aceptado (entregado)',
            'ACP' => 'Aceptado parcial',
            'NAC' => 'No aceptado',
            'PEN' => 'Pendiente de recepción',
            'EMI' => 'Emitido',
            'ANU' => 'Anulado',
            '' => 'Sin estado',
            default => $estado,
        };
    }
}
