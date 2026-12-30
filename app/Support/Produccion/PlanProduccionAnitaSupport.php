<?php

namespace App\Support\Produccion;

use App\ApiAnita;
use App\Support\Stock\StkmovAgrupacionReporteSupport;
use App\Support\Stock\StkmovIntMailSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Venta y stock sugeridos para la organización semanal. Solo lectura de Anita.
 */
final class PlanProduccionAnitaSupport
{
    /**
     * Kilos netos vendidos por SKU en el rango, Villafranca + Bierzo.
     *
     * @param  list<string>  $skus
     * @return array{por_sku: array<string, float>, aviso: string}
     */
    public static function ventasKgPorSku(string $desde, string $hasta, array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map('strval', $skus))));
        $porSku = array_fill_keys($skus, 0.0);
        if ($skus === []) {
            return ['por_sku' => [], 'aviso' => ''];
        }

        $avisos = [];
        foreach ([
            'Villafranca' => StkmovIntMailSupport::pathVillafranca(),
            'Bierzo' => StkmovIntMailSupport::pathBierzo(),
        ] as $nombre => $path) {
            $leido = self::ventasDeSistema($path, $desde, $hasta, $skus);
            if ($leido['error'] !== '') {
                $avisos[] = $nombre.': '.$leido['error'];
                continue;
            }
            foreach ($leido['por_sku'] as $sku => $kg) {
                if (array_key_exists($sku, $porSku)) {
                    $porSku[$sku] += $kg;
                }
            }
        }

        return ['por_sku' => $porSku, 'aviso' => implode(' ', $avisos)];
    }

    /**
     * Unidades netas vendidas por SKU y día, Villafranca + Bierzo.
     *
     * @param  list<string>  $skus
     * @return array{por_sku: array<string, array<string, float>>, aviso: string} sku => Y-m-d => unidades
     */
    public static function ventasUnidadesPorDia(string $desde, string $hasta, array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map('strval', $skus))));
        if ($skus === []) {
            return ['por_sku' => [], 'aviso' => ''];
        }

        $porSku = [];
        $avisos = [];
        foreach ([
            'Villafranca' => StkmovIntMailSupport::pathVillafranca(),
            'Bierzo' => StkmovIntMailSupport::pathBierzo(),
        ] as $nombre => $path) {
            $tipos = self::tiposVenta($path);
            if ($tipos === []) {
                $avisos[] = $nombre.': No se leyeron comprobantes de venta.';
                continue;
            }
            $inTipo = implode(',', array_map(fn ($tipo) => '"'.$tipo.'"', array_keys($tipos)));
            $sql = 'SELECT stkv_articulo, stkv_fecha, stkv_tipo, SUM(stkv_cant_unidad) AS unidades'
                .' FROM stkmov'
                .' WHERE stkv_fecha >= '.(int) str_replace('-', '', $desde)
                .' AND stkv_fecha <= '.(int) str_replace('-', '', $hasta)
                .' AND stkv_articulo IN ('.self::inArticulos($skus).')'
                .' AND stkv_tipo IN ('.$inTipo.')'
                .' GROUP BY stkv_articulo, stkv_fecha, stkv_tipo';
            try {
                $raw = (new ApiAnita)->apiCall([
                    'acc' => 'customSql',
                    'campos' => 'stkv_articulo,stkv_fecha,stkv_tipo,unidades',
                    'customSql' => $sql,
                    'sistema' => 'ventas',
                    'path_sistema' => $path,
                ]);
            } catch (\Throwable $e) {
                $avisos[] = $nombre.': '.$e->getMessage();
                continue;
            }
            $error = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
            if ($error !== null && $error !== '') {
                $avisos[] = $nombre.': '.$error;
                continue;
            }
            foreach (ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
                $f = (array) $fila;
                $sku = StkmovAgrupacionReporteSupport::skuCorto((string) ($f['stkv_articulo'] ?? ''));
                $signo = (int) ($tipos[strtoupper(trim((string) ($f['stkv_tipo'] ?? '')))] ?? 0);
                $ymd = trim((string) ($f['stkv_fecha'] ?? ''));
                if ($sku === '' || $signo === 0 || ! preg_match('/^\d{8}$/', $ymd)) {
                    continue;
                }
                $fecha = substr($ymd, 0, 4).'-'.substr($ymd, 4, 2).'-'.substr($ymd, 6, 2);
                // Igual que en kilos: la venta está en negativo en stkmov.
                $porSku[$sku][$fecha] = ($porSku[$sku][$fecha] ?? 0) - $signo * (float) ($f['unidades'] ?? 0);
            }
        }

        return ['por_sku' => $porSku, 'aviso' => implode(' ', $avisos)];
    }

    /**
     * Saldo stkdep por SKU en los depósitos configurados.
     * Un saldo negativo no se propone como stock: Anita hoy devuelve saldos inconsistentes en producto terminado.
     *
     * @param  list<string>  $skus
     * @return array{por_sku: array<string, float|null>, lecturas: array<string, float>, aviso: string}
     */
    public static function stockPorSku(array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map('strval', $skus))));
        $depositos = self::depositosConfigurados();
        $lecturas = array_fill_keys($skus, 0.0);
        $avisos = [];

        if ($depositos === [] || $skus === []) {
            return ['por_sku' => array_fill_keys($skus, null), 'lecturas' => $lecturas, 'aviso' => 'No hay depósitos de stock configurados.'];
        }

        foreach ([
            'Villafranca' => StkmovIntMailSupport::pathVillafranca(),
            'Bierzo' => StkmovIntMailSupport::pathBierzo(),
        ] as $nombre => $path) {
            $leido = self::stockDeSistema($path, $skus, $depositos);
            if ($leido['error'] !== '') {
                $avisos[] = $nombre.': '.$leido['error'];
                continue;
            }
            foreach ($leido['por_sku'] as $sku => $cant) {
                if (array_key_exists($sku, $lecturas)) {
                    $lecturas[$sku] += $cant;
                }
            }
        }

        $porSku = [];
        $negativos = 0;
        foreach ($lecturas as $sku => $cant) {
            if ($cant < 0) {
                $porSku[$sku] = null;
                $negativos++;
            } else {
                $porSku[$sku] = $cant;
            }
        }
        if ($negativos > 0) {
            $avisos[] = $negativos.' artículos tienen saldo Anita negativo: el stock queda para carga manual.';
        }

        return ['por_sku' => $porSku, 'lecturas' => $lecturas, 'aviso' => implode(' ', $avisos)];
    }

    /** @return list<string> */
    public static function depositosConfigurados(): array
    {
        if (! Schema::hasTable('produccion_plan_parametro')) {
            return ['1'];
        }
        $valor = (string) (DB::table('produccion_plan_parametro')->where('clave', 'depositos_stock')->value('valor') ?? '1');
        $partes = preg_split('/[,\s]+/', $valor) ?: [];
        $out = [];
        foreach ($partes as $parte) {
            $parte = trim($parte);
            if ($parte !== '') {
                $out[] = $parte;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  list<string>  $skus
     * @return array{por_sku: array<string, float>, error: string}
     */
    private static function ventasDeSistema(string $path, string $desde, string $hasta, array $skus): array
    {
        $tipos = self::tiposVenta($path);
        if ($tipos === []) {
            return ['por_sku' => [], 'error' => 'No se leyeron comprobantes de venta.'];
        }

        $inSku = self::inArticulos($skus);
        $inTipo = [];
        foreach (array_keys($tipos) as $tipo) {
            $inTipo[] = '"'.str_replace('"', '', $tipo).'"';
        }
        $ymdDesde = (int) str_replace('-', '', $desde);
        $ymdHasta = (int) str_replace('-', '', $hasta);
        $sql = 'SELECT stkv_articulo, stkv_tipo, SUM(stkv_cantidad) AS cant'
            .' FROM stkmov'
            .' WHERE stkv_fecha >= '.$ymdDesde.' AND stkv_fecha <= '.$ymdHasta
            .' AND stkv_articulo IN ('.$inSku.')'
            .' AND stkv_tipo IN ('.implode(',', $inTipo).')'
            .' GROUP BY stkv_articulo, stkv_tipo';

        try {
            $raw = (new ApiAnita)->apiCall([
                'acc' => 'customSql',
                'campos' => 'stkv_articulo,stkv_tipo,cant',
                'customSql' => $sql,
                'sistema' => 'ventas',
                'path_sistema' => $path,
            ]);
        } catch (\Throwable $e) {
            return ['por_sku' => [], 'error' => $e->getMessage()];
        }
        $error = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($error !== null && $error !== '') {
            return ['por_sku' => [], 'error' => $error];
        }

        $porSku = [];
        foreach (ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
            $f = (array) $fila;
            $sku = StkmovAgrupacionReporteSupport::skuCorto((string) ($f['stkv_articulo'] ?? ''));
            $tipo = strtoupper(trim((string) ($f['stkv_tipo'] ?? '')));
            $signo = (int) ($tipos[$tipo] ?? 0);
            if ($sku === '' || $signo === 0) {
                continue;
            }
            // En stkmov la venta queda con cantidad negativa; la planilla muestra kilos vendidos en positivo.
            $porSku[$sku] = ($porSku[$sku] ?? 0) + ($signo * (float) ($f['cant'] ?? 0));
        }
        foreach ($porSku as $sku => $kg) {
            $porSku[$sku] = round(-1 * $kg, 3);
        }

        return ['por_sku' => $porSku, 'error' => ''];
    }

    /**
     * @return array<string, int> tipo => signo (+1 venta, -1 nota de crédito) según oper_stk del informe de kilos
     */
    private static function tiposVenta(string $path): array
    {
        try {
            $raw = (new ApiAnita)->apiCall([
                'acc' => 'list',
                'sistema' => 'ventas',
                'tabla' => 't_comp',
                'campos' => 'tcomp_clave,tcomp_oper_stk,tcomp_tipo_comp',
                'whereArmado' => ' WHERE 1=1',
                'orderBy' => 'tcomp_clave',
                'path_sistema' => $path,
            ]);
        } catch (\Throwable) {
            return [];
        }
        if (ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null) !== null) {
            return [];
        }
        $mapa = [];
        foreach (ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
            $f = (array) $fila;
            $tipo = strtoupper(trim((string) ($f['tcomp_clave'] ?? '')));
            $oper = trim((string) ($f['tcomp_oper_stk'] ?? ''));
            if ($tipo === '' || ! preg_match('/^[A-Z0-9]{1,3}$/', $tipo)) {
                continue;
            }
            if ($oper === '2') {
                $mapa[$tipo] = 1;
            } elseif ($oper === '3') {
                $mapa[$tipo] = -1;
            }
        }

        return $mapa;
    }

    /**
     * @param  list<string>  $skus
     * @param  list<string>  $depositos
     * @return array{por_sku: array<string, float>, error: string}
     */
    private static function stockDeSistema(string $path, array $skus, array $depositos): array
    {
        $inDep = [];
        foreach ($depositos as $dep) {
            $inDep[] = '"'.str_replace('"', '', $dep).'"';
        }
        $sql = 'SELECT stkd_articulo, SUM(stkd_cantidad) AS cant FROM stkdep'
            .' WHERE stkd_articulo IN ('.self::inArticulos($skus).')'
            .' AND stkd_deposito IN ('.implode(',', $inDep).')'
            .' GROUP BY stkd_articulo';
        try {
            $raw = (new ApiAnita)->apiCall([
                'acc' => 'customSql',
                'campos' => 'stkd_articulo,cant',
                'customSql' => $sql,
                'sistema' => 'ventas',
                'path_sistema' => $path,
            ]);
        } catch (\Throwable $e) {
            return ['por_sku' => [], 'error' => $e->getMessage()];
        }
        $error = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($error !== null && $error !== '') {
            return ['por_sku' => [], 'error' => $error];
        }
        $porSku = [];
        foreach (ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
            $f = (array) $fila;
            $sku = StkmovAgrupacionReporteSupport::skuCorto((string) ($f['stkd_articulo'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $porSku[$sku] = ($porSku[$sku] ?? 0) + (float) ($f['cant'] ?? 0);
        }

        return ['por_sku' => $porSku, 'error' => ''];
    }

    /** @param  list<string>  $skus */
    private static function inArticulos(array $skus): string
    {
        $partes = [];
        foreach ($skus as $sku) {
            $codigo = str_pad(preg_replace('/\D+/', '', $sku) ?? '', 13, '0', STR_PAD_LEFT);
            if ($codigo === '0000000000000') {
                continue;
            }
            $partes[] = '"'.$codigo.'"';
        }

        return $partes === [] ? '""' : implode(',', $partes);
    }
}
