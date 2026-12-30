<?php

namespace App\Support\Ventas\Ferli;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clasifica puntos de venta Ferli en Fábrica / Locales (físicos) / Tiendas (online y marketplaces).
 *
 * - Fábrica: PV con webservice + IVA ventas, no asignado a local_venta (misma regla que comisión vendedor).
 * - Locales: local_venta físico (Caballito, Lugano, Pinamar, …).
 * - Tiendas: local_venta online / marketplace (Tiendanube, Mercado Libre, …).
 */
final class VentaOrigenPuntoventaSupport
{
    public const ORIGEN_TODOS = 'todos';

    public const ORIGEN_FABRICA = 'fabrica';

    public const ORIGEN_LOCALES = 'locales';

    public const ORIGEN_TIENDAS = 'tiendas';

    /** @var list<array{valor:string,etiqueta:string}> */
    public const ORIGENES = [
        ['valor' => self::ORIGEN_TODOS, 'etiqueta' => 'Todos (fábrica, locales y tiendas)'],
        ['valor' => self::ORIGEN_FABRICA, 'etiqueta' => 'Fábrica'],
        ['valor' => self::ORIGEN_LOCALES, 'etiqueta' => 'Locales'],
        ['valor' => self::ORIGEN_TIENDAS, 'etiqueta' => 'Tiendas'],
    ];

    /** @var array<string, list<int>>|null */
    private static ?array $cacheIds = null;

    public static function normalizarOrigen(string $origen): string
    {
        $origen = strtolower(trim($origen));
        foreach (self::ORIGENES as $op) {
            if ($op['valor'] === $origen) {
                return $origen;
            }
        }

        return self::ORIGEN_TODOS;
    }

    public static function etiquetaOrigen(string $origen): string
    {
        $origen = self::normalizarOrigen($origen);
        foreach (self::ORIGENES as $op) {
            if ($op['valor'] === $origen) {
                return $op['etiqueta'];
            }
        }

        return 'Todos';
    }

    /**
     * @return list<string>
     */
    public static function origenesAConsultar(string $origen): array
    {
        $origen = self::normalizarOrigen($origen);
        if ($origen === self::ORIGEN_TODOS) {
            return [self::ORIGEN_FABRICA, self::ORIGEN_LOCALES, self::ORIGEN_TIENDAS];
        }

        return [$origen];
    }

    /**
     * @return list<int>
     */
    public static function puntoventaIds(string $origen): array
    {
        $mapa = self::mapaIdsPorOrigen();
        $origen = self::normalizarOrigen($origen);
        if ($origen === self::ORIGEN_TODOS) {
            $ids = [];
            foreach ([self::ORIGEN_FABRICA, self::ORIGEN_LOCALES, self::ORIGEN_TIENDAS] as $clave) {
                foreach ($mapa[$clave] as $id) {
                    if (! in_array($id, $ids, true)) {
                        $ids[] = $id;
                    }
                }
            }

            return $ids;
        }

        return $mapa[$origen] ?? [];
    }

    /**
     * Filtra un listado de comprobantes por origen. Fábrica es todo lo que no es local ni tienda
     * (incluye remitos internos y ajustes, sin webservice o fuera de IVA ventas), para que
     * los tres grupos sumen el total. Mismo criterio que el tablero de dirección.
     *
     * @param  Builder<*>  $query
     */
    public static function aplicarFiltroListado(Builder $query, string $origen, string $columna = 'venta.puntoventa_id'): void
    {
        $origen = self::normalizarOrigen($origen);
        if ($origen === self::ORIGEN_TODOS) {
            return;
        }

        $mapa = self::mapaIdsPorOrigen();
        if ($origen !== self::ORIGEN_FABRICA) {
            $query->whereIn($columna, $mapa[$origen]);

            return;
        }

        $noFabrica = array_values(array_unique(array_merge(
            $mapa[self::ORIGEN_LOCALES],
            $mapa[self::ORIGEN_TIENDAS]
        )));
        if ($noFabrica === []) {
            return;
        }
        $query->where(static function ($q) use ($columna, $noFabrica): void {
            $q->whereNotIn($columna, $noFabrica)->orWhereNull($columna);
        });
    }

    /**
     * @return array{fabrica:list<int>,locales:list<int>,tiendas:list<int>}
     */
    public static function mapaIdsPorOrigen(): array
    {
        if (self::$cacheIds !== null) {
            return self::$cacheIds;
        }

        $fabrica = self::resolverIdsFabrica();
        [$locales, $tiendas] = self::resolverIdsLocalesYTiendas();

        self::$cacheIds = [
            self::ORIGEN_FABRICA => $fabrica,
            self::ORIGEN_LOCALES => $locales,
            self::ORIGEN_TIENDAS => $tiendas,
        ];

        return self::$cacheIds;
    }

    public static function limpiaCache(): void
    {
        self::$cacheIds = null;
        self::$cacheOrigenPorSucursal = null;
    }

    /** @var array<int, string>|null */
    private static ?array $cacheOrigenPorSucursal = null;

    /**
     * Canal de un punto de venta Anita (ven_sucursal / código ERP).
     * Usa el mapa actual de local_venta; si el PV viejo no está asignado,
     * clasifica por nombre (Lugano, Caballito, Palermo, manual, etc.).
     */
    public static function origenDeSucursalAnita(int $sucursal): string
    {
        $mapa = self::mapaOrigenPorSucursalAnita();

        return $mapa[$sucursal] ?? self::ORIGEN_FABRICA;
    }

    /**
     * @return array<int, string> sucursal Anita → fabrica|locales|tiendas
     */
    public static function mapaOrigenPorSucursalAnita(): array
    {
        if (self::$cacheOrigenPorSucursal !== null) {
            return self::$cacheOrigenPorSucursal;
        }

        $ids = self::mapaIdsPorOrigen();
        $idAOrigen = [];
        foreach ([self::ORIGEN_FABRICA, self::ORIGEN_LOCALES, self::ORIGEN_TIENDAS] as $origen) {
            foreach ($ids[$origen] as $id) {
                $idAOrigen[(int) $id] = $origen;
            }
        }

        $out = [];
        if (Schema::hasTable('puntoventa')) {
            $filas = DB::table('puntoventa')->select(['id', 'codigo', 'nombre'])->get();
            foreach ($filas as $fila) {
                $suc = (int) ltrim(trim((string) ($fila->codigo ?? '')), '0');
                if ($suc < 0) {
                    continue;
                }
                $id = (int) $fila->id;
                $nombre = (string) ($fila->nombre ?? '');
                $codigo = (string) ($fila->codigo ?? '');
                $origen = self::ORIGEN_FABRICA;
                if (isset($idAOrigen[$id]) && $idAOrigen[$id] !== self::ORIGEN_FABRICA) {
                    $origen = $idAOrigen[$id];
                } elseif (self::esNombreTiendaOnline($nombre, $codigo)) {
                    $origen = self::ORIGEN_TIENDAS;
                } elseif (self::esNombreLocalFisico($nombre, $codigo)) {
                    $origen = self::ORIGEN_LOCALES;
                }
                $prev = $out[$suc] ?? null;
                if ($prev === self::ORIGEN_LOCALES || $prev === self::ORIGEN_TIENDAS) {
                    continue;
                }
                $out[$suc] = $origen;
            }
        }

        foreach (self::nombresSucursalAnita() as $suc => $nombreAnita) {
            $prev = $out[$suc] ?? null;
            if ($prev === self::ORIGEN_LOCALES || $prev === self::ORIGEN_TIENDAS) {
                continue;
            }
            if (self::esNombreTiendaOnline($nombreAnita, (string) $suc)) {
                $out[$suc] = self::ORIGEN_TIENDAS;
                continue;
            }
            if (self::esNombreLocalFisico($nombreAnita, (string) $suc)) {
                $out[$suc] = self::ORIGEN_LOCALES;
            }
        }

        self::$cacheOrigenPorSucursal = $out;

        return $out;
    }

    /**
     * Nombres de sucursal en Anita (pueden no coincidir con el PV actual del ERP).
     *
     * @return array<int, string>
     */
    private static function nombresSucursalAnita(): array
    {
        try {
            $raw = (new \App\ApiAnita)->apiCall([
                'acc' => 'list',
                'sistema' => 'ventas',
                'tabla' => 'sucursal',
                'campos' => 'suc_numero,suc_empresa',
                'whereArmado' => ' WHERE 1=1 ',
                'orderBy' => 'suc_numero',
                'curl_timeout' => 60,
            ]);
        } catch (\Throwable) {
            return [];
        }
        if (\App\ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null) !== null) {
            return [];
        }

        $out = [];
        foreach (\App\ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
            $a = (array) $fila;
            $suc = (int) ($a['suc_numero'] ?? 0);
            $nombre = trim((string) ($a['suc_empresa'] ?? ''));
            if ($suc > 0 && $nombre !== '') {
                $out[$suc] = $nombre;
            }
        }

        return $out;
    }

    public static function esNombreLocalFisico(string $nombre, string $codigo = ''): bool
    {
        $texto = mb_strtolower(trim($nombre.' '.$codigo));
        if ($texto === '') {
            return false;
        }

        return (bool) preg_match(
            '/lugano|caballito|pinamar|palermo|ferli\s*local|local\s*fis|manual|fiscal/',
            $texto
        );
    }

    /**
     * @return list<int>
     */
    private static function resolverIdsFabrica(): array
    {
        if (! Schema::hasTable('puntoventa')) {
            return [];
        }

        $q = DB::table('puntoventa')
            ->whereNotNull('webservice')
            ->where('webservice', '!=', '')
            ->whereRaw("UPPER(TRIM(webservice)) <> 'NULL'");

        if (Schema::hasColumn('puntoventa', 'iva_ventas')) {
            $q->where('iva_ventas', true);
        }

        if (Schema::hasTable('local_venta_puntoventa')) {
            $q->whereNotExists(function ($sub) {
                $sub->select(DB::raw('1'))
                    ->from('local_venta_puntoventa as lvp')
                    ->whereColumn('lvp.puntoventa_id', 'puntoventa.id');
            });
        }

        return $q->orderBy('id')->pluck('id')->map(static fn ($id) => (int) $id)->all();
    }

    /**
     * @return array{0:list<int>,1:list<int>}
     */
    private static function resolverIdsLocalesYTiendas(): array
    {
        if (! Schema::hasTable('local_venta')) {
            return [[], []];
        }

        $locales = [];
        $tiendas = [];
        $filas = DB::table('local_venta as lv')
            ->leftJoin('local_venta_puntoventa as lvp', 'lvp.local_venta_id', '=', 'lv.id')
            ->select([
                'lv.id',
                'lv.nombre',
                'lv.codigo',
                'lv.puntoventa_id',
                'lvp.puntoventa_id as pivot_pv_id',
            ])
            ->get();

        $porLocal = [];
        foreach ($filas as $fila) {
            $localId = (int) $fila->id;
            if (! isset($porLocal[$localId])) {
                $porLocal[$localId] = [
                    'nombre' => (string) ($fila->nombre ?? ''),
                    'codigo' => (string) ($fila->codigo ?? ''),
                    'pv_ids' => [],
                ];
            }
            foreach ([(int) ($fila->pivot_pv_id ?? 0), (int) ($fila->puntoventa_id ?? 0)] as $pvId) {
                if ($pvId > 0 && ! in_array($pvId, $porLocal[$localId]['pv_ids'], true)) {
                    $porLocal[$localId]['pv_ids'][] = $pvId;
                }
            }
        }

        foreach ($porLocal as $local) {
            $esTienda = self::esNombreTiendaOnline(
                (string) $local['nombre'],
                (string) $local['codigo'],
            );
            foreach ($local['pv_ids'] as $pvId) {
                if ($esTienda) {
                    if (! in_array($pvId, $tiendas, true)) {
                        $tiendas[] = $pvId;
                    }
                } elseif (! in_array($pvId, $locales, true)) {
                    $locales[] = $pvId;
                }
            }
        }

        sort($locales);
        sort($tiendas);

        return [$locales, $tiendas];
    }

    private static function esNombreTiendaOnline(string $nombre, string $codigo = ''): bool
    {
        $texto = mb_strtolower(trim($nombre.' '.$codigo));
        if ($texto === '') {
            return false;
        }

        return (bool) preg_match(
            '/tienda|online|mercado\s*libre|mercadolibre|nube|marketplace|shopping|e-?commerce/',
            $texto
        );
    }
}
