<?php

declare(strict_types=1);

namespace App\Support\Stock;

use App\Models\Stock\Articulo_Proveedor;
use Illuminate\Support\Facades\DB;

/**
 * El código de artículo proveedor es único por proveedor. Si ya lo usa otro artículo, guardar la
 * solapa Proveedores no puede sacárselo: se avisa cuál es.
 *
 * Una lista de precios puede traer el mismo código para varios artículos y la grilla lo precarga sola.
 * Ese caso («heredado») no frena el guardado de algo que el usuario no tocó: el código no se guarda.
 */
final class ArticuloProveedorCodigoEnUsoSupport
{
    /**
     * @param  array<string, mixed>  $data  arrays ap_* del formulario
     * @return array<int, array{articulo_id: int, sku: string, descripcion: string, heredado: bool, mensaje: string}> por renglón
     */
    public static function revisar(array $data, int $articuloId): array
    {
        $proveedores = is_array($data['ap_proveedor_ids'] ?? null) ? $data['ap_proveedor_ids'] : [];
        $enUso = [];
        $deLista = null;

        foreach ($proveedores as $i => $proveedorId) {
            $proveedorId = (int) $proveedorId;
            $codigo = substr(trim((string) ($data['ap_codigos_articulo_proveedor'][$i] ?? '')), 0, 100);
            if ($proveedorId <= 0 || $codigo === '') {
                continue;
            }

            $otro = DB::table('articulo_proveedor as ap')
                ->join('articulo as a', 'a.id', '=', 'ap.articulo_id')
                ->leftJoin('proveedor as p', 'p.id', '=', 'ap.proveedor_id')
                ->where('ap.proveedor_id', $proveedorId)
                ->where('ap.codigo_articulo_proveedor', $codigo)
                ->where('ap.articulo_id', '<>', $articuloId)
                ->first(['a.id', 'a.sku', 'a.descripcion', 'p.nombre as proveedor']);
            if ($otro === null) {
                continue;
            }

            $deLista ??= self::codigosDeLista($articuloId);
            $heredado = isset($deLista[self::clave($proveedorId, $codigo)])
                && ! self::renglonTieneCodigo((int) ($data['ap_linea_ids'][$i] ?? 0));

            $enUso[(int) $i] = [
                'articulo_id' => (int) $otro->id,
                'sku' => trim((string) $otro->sku),
                'descripcion' => trim((string) $otro->descripcion),
                'heredado' => $heredado,
                'mensaje' => sprintf(
                    $heredado
                        ? 'El código %s de %s viene de la lista de precios, pero ya lo usa %s. El código no se guarda en este artículo.'
                        : 'El código %s de %s ya está usado en %s. Poné otro código o dejalo vacío.',
                    $codigo,
                    trim((string) ($otro->proveedor ?? '')) ?: 'este proveedor',
                    rtrim(trim($otro->sku.' '.$otro->descripcion), '. '),
                ),
            ];
        }

        return $enUso;
    }

    /**
     * Primer renglón que impide guardar, o null.
     *
     * @param  array<string, mixed>  $data
     * @return array{articulo_id: int, sku: string, descripcion: string, heredado: bool, mensaje: string}|null
     */
    public static function primerBloqueo(array $data, int $articuloId): ?array
    {
        foreach (self::revisar($data, $articuloId) as $fila) {
            if (! $fila['heredado']) {
                return $fila;
            }
        }

        return null;
    }

    /** Abre el artículo en otra pestaña, directo en la solapa Proveedores. */
    public static function urlArticulo(int $articuloId): ?string
    {
        return ArticuloConsultaDesdeModal::puedeConsultar()
            ? ArticuloConsultaDesdeModal::urlEditar($articuloId).'&solapa=proveedores'
            : null;
    }

    /**
     * @return array<string, true>
     */
    private static function codigosDeLista(int $articuloId): array
    {
        if ($articuloId <= 0) {
            return [];
        }

        $claves = [];
        foreach (ArticuloProveedorLineasSupport::precargaDesdeListaPrecio($articuloId) as $linea) {
            $claves[self::clave((int) $linea->proveedor_id, (string) $linea->codigo_articulo_proveedor)] = true;
        }

        return $claves;
    }

    private static function renglonTieneCodigo(int $lineaId): bool
    {
        return $lineaId > 0
            && trim((string) Articulo_Proveedor::query()->whereKey($lineaId)->value('codigo_articulo_proveedor')) !== '';
    }

    private static function clave(int $proveedorId, string $codigo): string
    {
        return $proveedorId.'|'.mb_strtoupper(trim($codigo));
    }
}
