<?php

namespace App\Support\Ventas\CertificadoSanitario;

use App\ApiAnita;
use App\Models\Stock\Articulo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Lote / tropa del XML SENASA como certsan.fc + busca_lote (p-certsan.c).
 *
 * 1) Tabla Anita ventas.lotes (artículo + fecha del certificado).
 * 2) Si no hay → lote por semana Anita (domingos desde 1/1) + año: %03d%02d.
 * 3) Fechas de elaboración/vto desde lotesmov (tipo AP, mismo artículo/lote).
 * 4) Fallback fechas: emisión = día−2; vto = emisión + vencimientoEnDias (o 45).
 */
final class CertificadoSanitarioLoteAnitaSupport
{
    /** @var array<int, list<object>> fechaYmd => filas lotes del día */
    private static array $cacheLotesDia = [];

    /** @var array<string, array{lote: string, fecha_elaboracion: string, fecha_vencimiento: string, cert_origen: string}> */
    private static array $cacheResolucion = [];

    /** @var array<string, array{sku_prod: string, iniciales: string}> */
    private static array $cacheMetaArticulo = [];

    /**
     * Índice del día: "sku|loteBusq" => [elaboracion Ymd, vencimiento Ymd].
     *
     * @var array<int, array<string, array{elaboracion: int, vencimiento: int}>>
     */
    private static array $cacheLotesmovIndex = [];

    public static function resetCache(): void
    {
        self::$cacheLotesDia = [];
        self::$cacheResolucion = [];
        self::$cacheMetaArticulo = [];
        self::$cacheLotesmovIndex = [];
    }

    /**
     * @return array{lote: string, fecha_elaboracion: string, fecha_vencimiento: string, cert_origen: string}
     */
    public static function resolverTropa(
        string $sku,
        Carbon $fechaCert,
        int $vencimientoEnDias = 0,
        ?int $articuloId = null,
    ): array {
        $fechaYmd = (int) $fechaCert->format('Ymd');
        $meta = self::metaArticulo($sku, $articuloId);
        $skuBusqueda = $meta['sku_prod'] !== ''
            ? CertificadoSanitarioOrigenSupport::skuAnita($meta['sku_prod'])
            : CertificadoSanitarioOrigenSupport::skuAnita($sku);
        $cacheKey = $fechaYmd.'|'.$skuBusqueda.'|'.$vencimientoEnDias;
        if (isset(self::$cacheResolucion[$cacheKey])) {
            return self::$cacheResolucion[$cacheKey];
        }

        $lote = '';
        $certOrigen = '';
        $vtoDesdeLotes = 0;
        $filaLote = self::buscaLote($skuBusqueda, $fechaYmd);
        if ($filaLote !== null) {
            $lote = trim((string) ($filaLote->lot_lote ?? ''));
            $cert = trim((string) ($filaLote->lot_certsan ?? ''));
            if ($cert !== '' && $cert !== '0') {
                $certOrigen = $cert;
            }
            $vtoDesdeLotes = (int) ($filaLote->lot_fecha_vto ?? 0);
        }

        if ($lote === '') {
            $lote = self::lotePorSemana($fechaYmd);
        }

        $loteBusq = self::loteParaBusquedaMovimientos($lote, $meta['iniciales']);
        $fechas = self::fechasDesdeLotesmov($skuBusqueda, $loteBusq, $fechaYmd);
        if ($fechas === null) {
            $fechas = self::fechasFallback($fechaYmd, $vencimientoEnDias, $vtoDesdeLotes);
        } else {
            if (($fechas['vencimiento'] ?? '') === '' && $vtoDesdeLotes > 0) {
                $fechas['vencimiento'] = self::ymdAIso($vtoDesdeLotes);
            }
            $fechas = self::ajustarFechasComoAnita($fechas, $fechaYmd, $vencimientoEnDias);
        }

        $result = [
            'lote' => $lote,
            'fecha_elaboracion' => $fechas['elaboracion'],
            'fecha_vencimiento' => $fechas['vencimiento'],
            'cert_origen' => $certOrigen,
        ];
        self::$cacheResolucion[$cacheKey] = $result;

        return $result;
    }

    /**
     * Semana Anita: cantidad de domingos desde el 1/1 inclusive hasta la fecha.
     * Fallback certsan.fc: sprintf("%03d%02d", semana+1, año%100).
     */
    public static function lotePorSemana(int $fechaYmd): string
    {
        $semana = self::calculaSemana($fechaYmd);
        // certsan.fc: sprintf("%03d%2.2s", semana+1, str+2) sobre YYYYMMDD → año yy
        $anioYy = (int) substr(sprintf('%08d', $fechaYmd), 2, 2);

        return sprintf('%03d%02d', $semana + 1, $anioYy);
    }

    public static function calculaSemana(int $fechaYmd): int
    {
        $y = intdiv($fechaYmd, 10000);
        $fin = Carbon::createFromFormat('Ymd', (string) $fechaYmd)->startOfDay();
        $cursor = Carbon::create($y, 1, 1)->startOfDay();
        $semana = 0;
        while ($cursor->lte($fin)) {
            if ((int) $cursor->format('w') === 0) {
                $semana++;
            }
            $cursor->addDay();
        }

        return $semana;
    }

    /**
     * Prefijo de iniciales (stkm_iniciales) solo para buscar en lotesmov; el XML usa el lote crudo.
     */
    public static function loteParaBusquedaMovimientos(string $lote, string $iniciales): string
    {
        $lote = trim($lote);
        $iniciales = trim($iniciales);
        if ($lote === '') {
            return '';
        }

        if (self::esLoteConLetraMes($lote)) {
            $letra = strtoupper($lote[0]);

            return sprintf(
                '%c %s %s %s',
                $letra,
                substr($lote, 1, 2),
                substr($lote, 3, 2),
                substr($lote, 5, 2)
            );
        }

        if ($iniciales !== '' && ! str_contains($lote, $iniciales)) {
            return $iniciales.$lote;
        }

        return $lote;
    }

    public static function esLoteInventadoB(string $lote): bool
    {
        return (bool) preg_match('/^B\d{6}$/', trim($lote));
    }

    /**
     * @return array{sku_prod: string, iniciales: string}
     */
    private static function metaArticulo(string $sku, ?int $articuloId): array
    {
        $clave = $articuloId !== null && $articuloId > 0
            ? 'id:'.$articuloId
            : 'sku:'.CertificadoSanitarioOrigenSupport::skuClave($sku);
        if (isset(self::$cacheMetaArticulo[$clave])) {
            return self::$cacheMetaArticulo[$clave];
        }

        $meta = ['sku_prod' => '', 'iniciales' => ''];
        try {
            $q = Articulo::query()->select(['id', 'sku', 'skualternativo', 'inicialproduccion']);
            if ($articuloId !== null && $articuloId > 0) {
                $q->whereKey($articuloId);
            } else {
                $skuAnita = CertificadoSanitarioOrigenSupport::skuAnita($sku);
                $claveSku = CertificadoSanitarioOrigenSupport::skuClave($sku);
                $q->where(function ($w) use ($sku, $skuAnita, $claveSku) {
                    $w->where('sku', $sku)
                        ->orWhere('sku', $skuAnita)
                        ->orWhere('sku', $claveSku);
                });
            }
            $art = $q->first();
            if ($art) {
                $prod = trim((string) ($art->skualternativo ?? ''));
                if ($prod !== '' && $prod !== '0') {
                    $meta['sku_prod'] = $prod;
                }
                $ini = trim((string) ($art->inicialproduccion ?? ''));
                if ($ini !== '' && $ini !== '0') {
                    $meta['iniciales'] = $ini;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('certificado_sanitario.lote_meta_articulo', [
                'sku' => $sku,
                'mensaje' => $e->getMessage(),
            ]);
        }

        return self::$cacheMetaArticulo[$clave] = $meta;
    }

    private static function buscaLote(string $skuAnita, int $fechaYmd): ?object
    {
        $filas = self::lotesDelDia($fechaYmd);
        $ultima = null;
        foreach ($filas as $fila) {
            $art = CertificadoSanitarioOrigenSupport::skuAnita((string) ($fila->lot_articulo ?? ''));
            if ($art !== $skuAnita) {
                continue;
            }
            $lote = trim((string) ($fila->lot_lote ?? ''));
            if ($lote === '') {
                continue;
            }
            $ultima = $fila;
        }

        return $ultima;
    }

    /**
     * @return list<object>
     */
    private static function lotesDelDia(int $fechaYmd): array
    {
        if (isset(self::$cacheLotesDia[$fechaYmd])) {
            return self::$cacheLotesDia[$fechaYmd];
        }

        try {
            $api = new ApiAnita();
            $sistema = (string) config('senasa.numeracion_anita.sistema_ventas', 'ventas');
            $raw = $api->apiCall([
                'acc' => 'list',
                'sistema' => $sistema,
                'tabla' => 'lotes',
                'campos' => 'lot_fecha, lot_articulo, lot_lote, lot_fecha_vto, lot_certsan',
                'whereArmado' => ' WHERE lot_fecha = '.$fechaYmd.' ',
            ]);
            $rawStr = is_string($raw) ? $raw : json_encode($raw);
            $err = ApiAnita::extraerMensajeError($rawStr === false ? null : $rawStr);
            if ($err !== null) {
                Log::warning('certificado_sanitario.lotes_anita', [
                    'fecha' => $fechaYmd,
                    'mensaje' => $err,
                ]);

                return self::$cacheLotesDia[$fechaYmd] = [];
            }

            return self::$cacheLotesDia[$fechaYmd] = ApiAnita::decodificarListaFilas($rawStr === false ? null : $rawStr);
        } catch (\Throwable $e) {
            Log::warning('certificado_sanitario.lotes_anita', [
                'fecha' => $fechaYmd,
                'mensaje' => $e->getMessage(),
            ]);

            return self::$cacheLotesDia[$fechaYmd] = [];
        }
    }

    /**
     * Un solo UNLOAD de lotesmov AP del día (todos los lotes cargados), indexado en memoria.
     *
     * @return array{elaboracion: string, vencimiento: string}|null
     */
    private static function fechasDesdeLotesmov(string $skuAnita, string $loteBusq, int $fechaCertYmd): ?array
    {
        $loteBusq = trim($loteBusq);
        if ($loteBusq === '') {
            return null;
        }

        $index = self::indiceLotesmovDelDia($fechaCertYmd);
        $clave = $skuAnita.'|'.$loteBusq;
        if (! isset($index[$clave])) {
            return null;
        }

        $hit = $index[$clave];

        return [
            'elaboracion' => self::ymdAIso($hit['elaboracion']),
            'vencimiento' => $hit['vencimiento'] > 0 ? self::ymdAIso($hit['vencimiento']) : '',
        ];
    }

    /**
     * @return array<string, array{elaboracion: int, vencimiento: int}>
     */
    private static function indiceLotesmovDelDia(int $fechaCertYmd): array
    {
        if (isset(self::$cacheLotesmovIndex[$fechaCertYmd])) {
            return self::$cacheLotesmovIndex[$fechaCertYmd];
        }

        $prefijos = [];
        foreach (self::lotesDelDia($fechaCertYmd) as $fila) {
            $lote = trim((string) ($fila->lot_lote ?? ''));
            if ($lote !== '') {
                $prefijos[$lote] = $lote;
            }
        }
        if ($prefijos === []) {
            return self::$cacheLotesmovIndex[$fechaCertYmd] = [];
        }

        $ors = [];
        foreach (array_values($prefijos) as $p) {
            $ors[] = "lotv_lote LIKE '".str_replace("'", "''", $p)."%'";
        }

        try {
            $api = new ApiAnita();
            $sistema = (string) config('senasa.numeracion_anita.sistema_ventas', 'ventas');
            $raw = $api->apiCall([
                'acc' => 'list',
                'sistema' => $sistema,
                'tabla' => 'lotesmov',
                'campos' => 'lotv_tipo, lotv_articulo, lotv_lote, lotv_fecha, lotv_fecha_vto',
                'whereArmado' => ' WHERE lotv_fecha < '.$fechaCertYmd
                    ." AND lotv_tipo LIKE 'AP%'"
                    .' AND ('.implode(' OR ', $ors).') ',
            ]);
            $rawStr = is_string($raw) ? $raw : json_encode($raw);
            $err = ApiAnita::extraerMensajeError($rawStr === false ? null : $rawStr);
            if ($err !== null) {
                Log::warning('certificado_sanitario.lotesmov_anita', [
                    'fecha' => $fechaCertYmd,
                    'mensaje' => $err,
                ]);

                return self::$cacheLotesmovIndex[$fechaCertYmd] = [];
            }

            $index = [];
            foreach (ApiAnita::decodificarListaFilas($rawStr === false ? null : $rawStr) as $fila) {
                $tipo = strtoupper(substr(trim((string) ($fila->lotv_tipo ?? '')).'   ', 0, 3));
                if ($tipo !== 'AP ') {
                    continue;
                }
                $fechaMov = (int) ($fila->lotv_fecha ?? 0);
                if ($fechaMov <= 0 || $fechaMov >= $fechaCertYmd) {
                    continue;
                }
                $art = CertificadoSanitarioOrigenSupport::skuAnita((string) ($fila->lotv_articulo ?? ''));
                $loteMov = (string) ($fila->lotv_lote ?? '');
                foreach ($prefijos as $prefijo) {
                    $len = strlen($prefijo);
                    if ($len < 1 || strncmp($loteMov, $prefijo, $len) !== 0) {
                        continue;
                    }
                    $clave = $art.'|'.$prefijo;
                    $prev = $index[$clave]['elaboracion'] ?? 0;
                    if ($fechaMov <= $prev) {
                        continue;
                    }
                    $index[$clave] = [
                        'elaboracion' => $fechaMov,
                        'vencimiento' => (int) ($fila->lotv_fecha_vto ?? 0),
                    ];
                }
            }

            return self::$cacheLotesmovIndex[$fechaCertYmd] = $index;
        } catch (\Throwable $e) {
            Log::warning('certificado_sanitario.lotesmov_anita', [
                'fecha' => $fechaCertYmd,
                'mensaje' => $e->getMessage(),
            ]);

            return self::$cacheLotesmovIndex[$fechaCertYmd] = [];
        }
    }

    /**
     * @param  array{elaboracion: string, vencimiento: string}  $fechas
     * @return array{elaboracion: string, vencimiento: string}
     */
    private static function ajustarFechasComoAnita(array $fechas, int $fechaCertYmd, int $vencimientoEnDias): array
    {
        $emision = (int) str_replace('-', '', $fechas['elaboracion']);
        $vto = $fechas['vencimiento'] !== ''
            ? (int) str_replace('-', '', $fechas['vencimiento'])
            : 0;

        $tope = (int) Carbon::createFromFormat('Ymd', (string) $fechaCertYmd)
            ->subDays(180)
            ->format('Ymd');

        if ($emision > 0 && $emision > $tope) {
            // ok, usa emisión de lotesmov
        } else {
            if ($emision > 0 && $emision < $tope) {
                $vto = 0;
            }
            $emision = (int) Carbon::createFromFormat('Ymd', (string) $fechaCertYmd)
                ->subDays(2)
                ->format('Ymd');
        }

        if ($vto <= 0) {
            $dias = $vencimientoEnDias > 0 ? $vencimientoEnDias : 45;
            $vto = (int) Carbon::createFromFormat('Ymd', (string) $emision)
                ->addDays($dias)
                ->format('Ymd');
        }

        return [
            'elaboracion' => self::ymdAIso($emision),
            'vencimiento' => self::ymdAIso($vto),
        ];
    }

    /**
     * @return array{elaboracion: string, vencimiento: string}
     */
    private static function fechasFallback(int $fechaCertYmd, int $vencimientoEnDias, int $vtoDesdeLotes = 0): array
    {
        $emision = Carbon::createFromFormat('Ymd', (string) $fechaCertYmd)->subDays(2);
        if ($vtoDesdeLotes > 0) {
            return [
                'elaboracion' => $emision->format('Y-m-d'),
                'vencimiento' => self::ymdAIso($vtoDesdeLotes),
            ];
        }
        $dias = $vencimientoEnDias > 0 ? $vencimientoEnDias : 45;

        return [
            'elaboracion' => $emision->format('Y-m-d'),
            'vencimiento' => $emision->copy()->addDays($dias)->format('Y-m-d'),
        ];
    }

    private static function ymdAIso(int $ymd): string
    {
        $s = sprintf('%08d', $ymd);

        return substr($s, 0, 4).'-'.substr($s, 4, 2).'-'.substr($s, 6, 2);
    }

    private static function esLoteConLetraMes(string $lote): bool
    {
        if (strlen($lote) < 2) {
            return false;
        }
        $letra = strtoupper($lote[0]);
        if (! str_contains('EFMAYJLGSOND', $letra)) {
            return false;
        }

        return $lote[1] >= '0' && $lote[1] <= '9';
    }
}
