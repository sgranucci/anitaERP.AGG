<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Models\Compras\Ordencompra;
use App\Models\Compras\Ordencompra_Articulo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Precio original vs actual de las líneas de OC.
 * Original = precio al crear la línea (auditoría) o el primer anterior de historia.
 */
final class OrdencompraPrecioCambioSupport
{
    public const TOLERANCIA = 0.00005;

    public const AUDITABLE_LINEA = Ordencompra_Articulo::class;

    /** MySQL admite 65.535 parámetros por consulta; el export completo de OC supera ese tope. */
    private const LOTE_IDS = 1000;

    /**
     * @return array<int, array{original: float, actual: float, modificado: bool, tuvo_cambio: bool}>
     */
    public static function resumenPorOrdencompra(Ordencompra $oc): array
    {
        $lineas = $oc->relationLoaded('ordencompra_articulos')
            ? $oc->ordencompra_articulos
            : $oc->ordencompra_articulos()->get(['id', 'precio']);

        return self::resumenPorLineas($lineas);
    }

    public static function cantidadLineasModificadas(Ordencompra $oc): int
    {
        $n = 0;
        foreach (self::resumenPorOrdencompra($oc) as $fila) {
            if (! empty($fila['modificado']) || ! empty($fila['tuvo_cambio'])) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param  Collection<int, Ordencompra_Articulo>|iterable<int, object>  $lineas
     * @return array<int, array{original: float, actual: float, modificado: bool, tuvo_cambio: bool}>
     */
    public static function resumenPorLineas(iterable $lineas): array
    {
        $porId = [];
        foreach ($lineas as $linea) {
            $id = (int) ($linea->id ?? 0);
            if ($id <= 0) {
                continue;
            }
            $porId[$id] = (float) ($linea->precio ?? 0);
        }
        if ($porId === []) {
            return [];
        }

        $ids = array_keys($porId);
        $creacion = self::preciosCreacionPorLinea($ids);
        $historia = self::historiaPorLinea($ids);
        $huboUpdate = self::lineasConUpdateDePrecio($ids);

        $out = [];
        foreach ($porId as $id => $actual) {
            $original = $creacion[$id]
                ?? ($historia[$id]['primero'] ?? $actual);
            $tuvoCambio = isset($historia[$id])
                || isset($huboUpdate[$id])
                || self::preciosDistintos($actual, $original);
            $out[$id] = [
                'original' => $original,
                'actual' => $actual,
                'modificado' => self::preciosDistintos($actual, $original),
                'tuvo_cambio' => $tuvoCambio,
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $ordencompraIds
     * @return array<int, true>
     */
    public static function idsOcConCambio(array $ordencompraIds): array
    {
        $ordencompraIds = array_values(array_unique(array_filter(array_map('intval', $ordencompraIds))));
        if ($ordencompraIds === []) {
            return [];
        }

        $marcadas = [];
        foreach (array_chunk($ordencompraIds, self::LOTE_IDS) as $lote) {
            $marcadas += self::idsOcConCambioLote($lote);
        }

        return $marcadas;
    }

    /**
     * @param  list<int>  $ordencompraIds
     * @return array<int, true>
     */
    private static function idsOcConCambioLote(array $ordencompraIds): array
    {
        $marcadas = [];
        if (Schema::hasTable('ordencompra_articulo_precio_historia')) {
            foreach (
                DB::table('ordencompra_articulo_precio_historia')
                    ->whereIn('ordencompra_id', $ordencompraIds)
                    ->distinct()
                    ->pluck('ordencompra_id') as $ocId
            ) {
                $marcadas[(int) $ocId] = true;
            }
        }

        $lineas = DB::table('ordencompra_articulo')
            ->whereIn('ordencompra_id', $ordencompraIds)
            ->get(['id', 'ordencompra_id', 'precio']);
        if ($lineas->isEmpty()) {
            return $marcadas;
        }

        $idsLinea = $lineas->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $creacion = self::preciosCreacionPorLinea($idsLinea);
        $huboUpdate = self::lineasConUpdateDePrecio($idsLinea);

        foreach ($lineas as $linea) {
            $ocId = (int) $linea->ordencompra_id;
            if (isset($marcadas[$ocId])) {
                continue;
            }
            $lid = (int) $linea->id;
            $actual = (float) $linea->precio;
            if (isset($huboUpdate[$lid])) {
                $marcadas[$ocId] = true;
                continue;
            }
            if (isset($creacion[$lid]) && self::preciosDistintos($actual, $creacion[$lid])) {
                $marcadas[$ocId] = true;
            }
        }

        return $marcadas;
    }

    /**
     * @param  Collection<int, object>  $filas
     */
    public static function hidratarFilasListado(Collection $filas): void
    {
        if ($filas->isEmpty()) {
            return;
        }
        $ids = $filas->pluck('id')->map(static fn ($id) => (int) $id)->filter()->unique()->values()->all();
        $marcadas = self::idsOcConCambio($ids);
        foreach ($filas as $fila) {
            $fila->setAttribute('cambio_precio', isset($marcadas[(int) $fila->id]) ? 1 : 0);
        }
    }

    /**
     * @param  Builder<\App\Models\Compras\Ordencompra>  $query
     */
    public static function aplicarFiltroOcConCambio(Builder $query): void
    {
        $query->where(function (Builder $outer) {
            $tieneHistoria = Schema::hasTable('ordencompra_articulo_precio_historia');
            if ($tieneHistoria) {
                $outer->whereExists(function ($sub) {
                    $sub->selectRaw('1')
                        ->from('ordencompra_articulo_precio_historia as ocph')
                        ->whereColumn('ocph.ordencompra_id', 'ordencompra.id');
                });
            }

            $method = $tieneHistoria ? 'orWhereExists' : 'whereExists';
            $outer->{$method}(function ($sub) {
                $sub->selectRaw('1')
                    ->from('ordencompra_articulo as oa_pc')
                    ->whereColumn('oa_pc.ordencompra_id', 'ordencompra.id')
                    ->where(function ($precio) {
                        $precio->whereExists(function ($aud) {
                            $aud->selectRaw('1')
                                ->from('audits as aud_pc_upd')
                                ->whereColumn('aud_pc_upd.auditable_id', 'oa_pc.id')
                                ->where('aud_pc_upd.auditable_type', self::AUDITABLE_LINEA)
                                ->where('aud_pc_upd.event', 'updated')
                                ->where(function ($chg) {
                                    $old = self::sqlPrecioJson('aud_pc_upd.old_values');
                                    $new = self::sqlPrecioJson('aud_pc_upd.new_values');
                                    $chg->whereRaw($old.' IS NOT NULL')
                                        ->whereRaw($new.' IS NOT NULL')
                                        ->whereRaw('ABS('.$old.' - '.$new.') > '.self::TOLERANCIA);
                                });
                        })->orWhereExists(function ($aud) {
                            $aud->selectRaw('1')
                                ->from('audits as aud_pc_new')
                                ->whereColumn('aud_pc_new.auditable_id', 'oa_pc.id')
                                ->where('aud_pc_new.auditable_type', self::AUDITABLE_LINEA)
                                ->where('aud_pc_new.event', 'created')
                                ->whereRaw(self::sqlPrecioJson('aud_pc_new.new_values').' IS NOT NULL')
                                ->whereRaw(
                                    'ABS(oa_pc.precio - '.self::sqlPrecioJson('aud_pc_new.new_values').') > '.self::TOLERANCIA
                                );
                        });
                    });
            });
        });
    }

    /**
     * Cambios de precio de las líneas de la OC según auditoría (incluye ediciones
     * anteriores a que la historia de precios registrara la edición de la orden).
     *
     * @return list<array{ordencompra_articulo_id: int, articulo_id: int, sku: string, descripcion: string, precio_anterior: float, precio_nuevo: float, fecha: string, usuario_id: int, usuario: string}>
     */
    public static function cambiosAuditoriaPorOrdencompra(int $ordencompraId): array
    {
        if ($ordencompraId <= 0 || ! Schema::hasTable('audits')) {
            return [];
        }

        $lineas = DB::table('ordencompra_articulo as oa')
            ->leftJoin('articulo as a', 'a.id', '=', 'oa.articulo_id')
            ->where('oa.ordencompra_id', $ordencompraId)
            ->get(['oa.id', 'oa.articulo_id', 'a.sku', 'a.descripcion']);
        if ($lineas->isEmpty()) {
            return [];
        }

        $porLinea = [];
        foreach ($lineas as $linea) {
            $porLinea[(int) $linea->id] = $linea;
        }

        $audits = DB::table('audits')
            ->where('auditable_type', self::AUDITABLE_LINEA)
            ->where('event', 'updated')
            ->whereIn('auditable_id', array_keys($porLinea))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'auditable_id', 'user_id', 'old_values', 'new_values', 'created_at']);

        $usuarioIds = [];
        $cambios = [];
        foreach ($audits as $audit) {
            $old = json_decode((string) $audit->old_values, true) ?: [];
            $new = json_decode((string) $audit->new_values, true) ?: [];
            if (! array_key_exists('precio', $old) && ! array_key_exists('precio', $new)) {
                continue;
            }
            $anterior = (float) ($old['precio'] ?? $new['precio'] ?? 0);
            $nuevo = (float) ($new['precio'] ?? $old['precio'] ?? 0);
            if (! self::preciosDistintos($anterior, $nuevo)) {
                continue;
            }
            $lineaId = (int) $audit->auditable_id;
            $linea = $porLinea[$lineaId] ?? null;
            if ($linea === null) {
                continue;
            }
            $uid = (int) ($audit->user_id ?? 0);
            if ($uid > 0) {
                $usuarioIds[$uid] = $uid;
            }
            $fecha = (string) ($audit->created_at ?? '');
            $cambios[] = [
                'ordencompra_articulo_id' => $lineaId,
                'articulo_id' => (int) ($linea->articulo_id ?? 0),
                'sku' => (string) ($linea->sku ?? ''),
                'descripcion' => (string) ($linea->descripcion ?? ''),
                'precio_anterior' => $anterior,
                'precio_nuevo' => $nuevo,
                'fecha' => $fecha !== '' ? substr(str_replace('T', ' ', $fecha), 0, 19) : '',
                'usuario_id' => $uid,
                'usuario' => '',
            ];
        }

        if ($usuarioIds !== [] && Schema::hasTable('usuario')) {
            $nombres = DB::table('usuario')->whereIn('id', array_values($usuarioIds))->pluck('nombre', 'id');
            foreach ($cambios as $i => $cambio) {
                $uid = (int) $cambio['usuario_id'];
                if ($uid > 0 && isset($nombres[$uid])) {
                    $cambios[$i]['usuario'] = (string) $nombres[$uid];
                }
            }
        }

        return $cambios;
    }

    public static function preciosDistintos(float $a, float $b): bool
    {
        return abs($a - $b) > self::TOLERANCIA;
    }

    /**
     * La historia guarda el precio con 4 decimales. La auditoría puede traer más.
     */
    public static function mismoPrecioGrabado(float $a, float $b): bool
    {
        return round($a, 4) === round($b, 4);
    }

    public static function formatearPrecio(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 4, ',', '.'), '0'), ',');
    }

    /**
     * @param  list<int>  $lineaIds
     * @return array<int, float>
     */
    private static function preciosCreacionPorLinea(array $lineaIds): array
    {
        if ($lineaIds === [] || ! Schema::hasTable('audits')) {
            return [];
        }

        $out = [];
        foreach (array_chunk($lineaIds, self::LOTE_IDS) as $lote) {
            $filas = DB::table('audits')
                ->where('auditable_type', self::AUDITABLE_LINEA)
                ->where('event', 'created')
                ->whereIn('auditable_id', $lote)
                ->orderBy('id')
                ->get(['auditable_id', 'new_values']);

            foreach ($filas as $fila) {
                $id = (int) $fila->auditable_id;
                if (isset($out[$id])) {
                    continue;
                }
                $vals = json_decode((string) $fila->new_values, true);
                if (! is_array($vals) || ! array_key_exists('precio', $vals) || $vals['precio'] === null || $vals['precio'] === '') {
                    continue;
                }
                $out[$id] = (float) $vals['precio'];
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $lineaIds
     * @return array<int, array{primero: float}>
     */
    private static function historiaPorLinea(array $lineaIds): array
    {
        if ($lineaIds === [] || ! Schema::hasTable('ordencompra_articulo_precio_historia')) {
            return [];
        }

        $filas = DB::table('ordencompra_articulo_precio_historia')
            ->whereIn('ordencompra_articulo_id', $lineaIds)
            ->orderBy('fecha')
            ->orderBy('id')
            ->get(['ordencompra_articulo_id', 'precio_anterior']);

        $out = [];
        foreach ($filas as $fila) {
            $id = (int) $fila->ordencompra_articulo_id;
            if (isset($out[$id])) {
                continue;
            }
            $out[$id] = ['primero' => (float) $fila->precio_anterior];
        }

        return $out;
    }

    /**
     * @param  list<int>  $lineaIds
     * @return array<int, true>
     */
    private static function lineasConUpdateDePrecio(array $lineaIds): array
    {
        if ($lineaIds === [] || ! Schema::hasTable('audits')) {
            return [];
        }

        $out = [];
        foreach (array_chunk($lineaIds, self::LOTE_IDS) as $lote) {
            $filas = DB::table('audits')
                ->where('auditable_type', self::AUDITABLE_LINEA)
                ->where('event', 'updated')
                ->whereIn('auditable_id', $lote)
                ->get(['auditable_id', 'old_values', 'new_values']);

            foreach ($filas as $fila) {
                $old = json_decode((string) $fila->old_values, true) ?: [];
                $new = json_decode((string) $fila->new_values, true) ?: [];
                if (! array_key_exists('precio', $old) && ! array_key_exists('precio', $new)) {
                    continue;
                }
                $ov = (float) ($old['precio'] ?? $new['precio'] ?? 0);
                $nv = (float) ($new['precio'] ?? $old['precio'] ?? 0);
                if (self::preciosDistintos($ov, $nv)) {
                    $out[(int) $fila->auditable_id] = true;
                }
            }
        }

        return $out;
    }

    private static function sqlPrecioJson(string $columna): string
    {
        $driver = Schema::getConnection()->getDriverName();

        return match ($driver) {
            'pgsql' => "(NULLIF({$columna}::json->>'precio',''))::numeric",
            'sqlite' => "CAST(json_extract({$columna}, '$.precio') AS REAL)",
            default => "CAST(JSON_UNQUOTE(JSON_EXTRACT({$columna}, '$.precio')) AS DECIMAL(22,4))",
        };
    }
}
