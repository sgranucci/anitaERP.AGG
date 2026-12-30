<?php

declare(strict_types=1);

namespace App\Support\Compras;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Una línea de OC referenciada por una recepción (aunque la cantidad recibida sea 0)
 * no se puede borrar: la FK recepcion_proveedor_articulo.ordencompra_articulo_id es RESTRICT.
 */
final class OrdencompraLineaRecepcionSupport
{
    /**
     * @return list<int>
     */
    public static function idsLineasConRecepcion(int $ordencompraId): array
    {
        if ($ordencompraId <= 0 || ! Schema::hasTable('recepcion_proveedor_articulo')) {
            return [];
        }

        $idsOc = DB::table('ordencompra_articulo')
            ->where('ordencompra_id', $ordencompraId)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        if ($idsOc === []) {
            return [];
        }

        return self::idsReferenciados($idsOc);
    }

    /**
     * @param  list<int>  $idsLineas
     */
    public static function assertPuedeQuitarLineas(array $idsLineas): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $idsLineas),
            static fn (int $id) => $id > 0
        )));
        if ($ids === [] || ! Schema::hasTable('recepcion_proveedor_articulo')) {
            return;
        }

        $bloqueadas = self::idsReferenciados($ids);
        if ($bloqueadas === []) {
            return;
        }

        throw new RuntimeException(self::mensajeNoSePuedeQuitar($bloqueadas));
    }

    /**
     * @param  list<int>  $idsLineas
     * @return list<int>
     */
    private static function idsReferenciados(array $idsLineas): array
    {
        $query = DB::table('recepcion_proveedor_articulo')
            ->where(function ($w) use ($idsLineas) {
                $w->whereIn('ordencompra_articulo_id', $idsLineas);
                if (Schema::hasColumn('recepcion_proveedor_articulo', 'ordencompra_articulo_sustituido_id')) {
                    $w->orWhereIn('ordencompra_articulo_sustituido_id', $idsLineas);
                }
            });

        $ids = [];
        foreach ($query->get(['ordencompra_articulo_id', 'ordencompra_articulo_sustituido_id']) as $fila) {
            $lineaId = (int) ($fila->ordencompra_articulo_id ?? 0);
            if ($lineaId > 0 && in_array($lineaId, $idsLineas, true)) {
                $ids[$lineaId] = $lineaId;
            }
            $sustId = (int) ($fila->ordencompra_articulo_sustituido_id ?? 0);
            if ($sustId > 0 && in_array($sustId, $idsLineas, true)) {
                $ids[$sustId] = $sustId;
            }
        }

        return array_values($ids);
    }

    /**
     * @param  list<int>  $idsLineas
     */
    private static function mensajeNoSePuedeQuitar(array $idsLineas): string
    {
        $lineas = DB::table('ordencompra_articulo as oa')
            ->leftJoin('articulo as a', 'a.id', '=', 'oa.articulo_id')
            ->whereIn('oa.id', $idsLineas)
            ->get(['oa.id', 'a.sku', 'a.descripcion']);

        $recepcionesPorLinea = [];
        $filasRec = DB::table('recepcion_proveedor_articulo as rpa')
            ->join('recepcion_proveedor as rp', 'rp.id', '=', 'rpa.recepcion_proveedor_id')
            ->where(function ($w) use ($idsLineas) {
                $w->whereIn('rpa.ordencompra_articulo_id', $idsLineas);
                if (Schema::hasColumn('recepcion_proveedor_articulo', 'ordencompra_articulo_sustituido_id')) {
                    $w->orWhereIn('rpa.ordencompra_articulo_sustituido_id', $idsLineas);
                }
            })
            ->get([
                'rpa.ordencompra_articulo_id',
                'rpa.ordencompra_articulo_sustituido_id',
                'rp.numerorecepcion',
                'rp.id as recepcion_id',
            ]);

        foreach ($filasRec as $fila) {
            $nro = trim((string) ($fila->numerorecepcion ?? ''));
            if ($nro === '') {
                $nro = (string) ((int) ($fila->recepcion_id ?? 0));
            }
            foreach ([(int) ($fila->ordencompra_articulo_id ?? 0), (int) ($fila->ordencompra_articulo_sustituido_id ?? 0)] as $lineaId) {
                if ($lineaId > 0 && in_array($lineaId, $idsLineas, true)) {
                    $recepcionesPorLinea[$lineaId][$nro] = $nro;
                }
            }
        }

        $partes = [];
        foreach ($lineas as $linea) {
            $id = (int) $linea->id;
            $sku = trim((string) ($linea->sku ?? ''));
            $desc = trim((string) ($linea->descripcion ?? ''));
            $etiq = trim($sku.' '.$desc);
            if ($etiq === '') {
                $etiq = 'línea '.$id;
            }
            $nros = array_values($recepcionesPorLinea[$id] ?? []);
            $partes[] = $nros === []
                ? $etiq
                : $etiq.' (recepción '.implode(', ', $nros).')';
        }

        if ($partes === []) {
            return 'No se puede quitar un renglón de la orden de compra que ya está vinculado a una recepción. Recargue la orden y deje esas líneas.';
        }

        return 'No se puede quitar de la orden de compra: '.implode('; ', $partes)
            .'. Esas líneas ya están en una recepción. Recargue la orden, deje los renglones y vuelva a grabar.';
    }
}
