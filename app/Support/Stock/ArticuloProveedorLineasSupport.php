<?php

namespace App\Support\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\Articulo_Proveedor;
use App\Support\Compras\ArticuloProveedorPrecioListaSupport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ArticuloProveedorLineasSupport
{
    /**
     * @return \Illuminate\Support\Collection<int, Articulo_Proveedor>
     */
    public static function lineasParaFormulario(?Articulo $producto): Collection
    {
        if (! $producto || ! $producto->id) {
            return collect();
        }

        $guardados = $producto->articulo_proveedores()
            ->with([
                'proveedores',
                'unidadesmedidacompra',
            ])
            ->orderByDesc('preferido')
            ->orderByDesc('activo')
            ->orderBy('id')
            ->get()
            ->map(fn (Articulo_Proveedor $linea) => ArticuloProveedorPrecioListaSupport::enriquecerLinea($linea));

        self::quitarCodigosHeredadosRepetidos($guardados);

        $clavesGuardadas = $guardados
            ->map(static fn (Articulo_Proveedor $linea): string => (int) ($linea->proveedor_id ?? 0).'|'.trim((string) ($linea->codigo_articulo_proveedor ?? '')))
            ->filter(static fn (string $clave): bool => ! str_ends_with($clave, '|'))
            ->all();

        $proveedoresGuardados = $guardados->pluck('proveedor_id', 'proveedor_id')->all();

        $precarga = self::precargaDesdeListaPrecio((int) $producto->id, $producto)
            ->filter(static function (Articulo_Proveedor $linea) use ($clavesGuardadas, $proveedoresGuardados): bool {
                $proveedorId = (int) ($linea->proveedor_id ?? 0);
                $codigo = trim((string) ($linea->codigo_articulo_proveedor ?? ''));

                // Lista sin código: si el proveedor ya está cargado, precargarlo agregaría un renglón en cada guardado.
                return $codigo === ''
                    ? ! isset($proveedoresGuardados[$proveedorId])
                    : ! in_array($proveedorId.'|'.$codigo, $clavesGuardadas, true);
            });

        return $guardados->concat($precarga)->values();
    }

    /**
     * Un renglón sin código muestra el de la lista de precios. Si otro renglón del mismo proveedor ya lo
     * tiene, la grilla quedaría con el código repetido y no dejaría guardar.
     *
     * @param  \Illuminate\Support\Collection<int, Articulo_Proveedor>  $guardados
     */
    private static function quitarCodigosHeredadosRepetidos(Collection $guardados): void
    {
        $clave = static fn (Articulo_Proveedor $l): string => (int) $l->proveedor_id.'|'.trim((string) $l->codigo_articulo_proveedor);
        $heredado = static fn (Articulo_Proveedor $l): bool => (bool) $l->getAttribute('codigo_articulo_proveedor_heredado_lista');

        $vistas = $guardados->reject($heredado)->map($clave)->flip()->all();
        foreach ($guardados->filter($heredado) as $linea) {
            if (isset($vistas[$clave($linea)])) {
                $linea->setAttribute('codigo_articulo_proveedor', null);
            } else {
                $vistas[$clave($linea)] = true;
            }
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, Articulo_Proveedor>
     */
    public static function precargaDesdeListaPrecio(int $articuloId, ?Articulo $articulo = null, ?string $fechaRef = null): Collection
    {
        $fechaRef = $fechaRef ?? date('Y-m-d');

        $subMaxFv = DB::table('listaprecio_proveedor_articulo')
            ->select('listaprecio_proveedor_id', DB::raw('MAX(fechavigencia) as max_fv'))
            ->where('articulo_id', $articuloId)
            ->whereDate('fechavigencia', '<=', $fechaRef)
            ->groupBy('listaprecio_proveedor_id');

        $lineIds = DB::table('listaprecio_proveedor_articulo as lpa')
            ->joinSub($subMaxFv, 'mx', function ($join) {
                $join->on('lpa.listaprecio_proveedor_id', '=', 'mx.listaprecio_proveedor_id')
                    ->on('lpa.fechavigencia', '=', 'mx.max_fv');
            })
            ->where('lpa.articulo_id', $articuloId)
            ->groupBy('lpa.listaprecio_proveedor_id')
            ->select(DB::raw('MAX(lpa.id) as id'))
            ->pluck('id')
            ->filter()
            ->values()
            ->all();

        if ($lineIds === []) {
            return collect();
        }

        $filas = DB::table('listaprecio_proveedor_articulo as lpa')
            ->join('listaprecio_proveedor as lp', 'lp.id', '=', 'lpa.listaprecio_proveedor_id')
            ->leftJoin('proveedor as prov', 'prov.id', '=', 'lp.proveedor_id')
            ->whereIn('lpa.id', $lineIds)
            ->where('lp.estado', 'ACTIVA')
            ->whereNotNull('lp.proveedor_id')
            ->select([
                'lpa.codigo_articulo_proveedor',
                'lp.proveedor_id',
                'lp.id as lista_id',
                'lp.nombre as lista_nombre',
                'prov.codigo as proveedor_codigo',
                'prov.nombre as proveedor_nombre',
            ])
            ->orderByDesc('lp.fecha')
            ->orderByDesc('lp.id')
            ->get();

        $umDefault = $articulo ? (int) ($articulo->unidadmedida_id ?? 0) : 0;
        $nombreDefault = $articulo ? (string) ($articulo->descripcion ?? '') : '';
        $barraDefault = $articulo ? (string) ($articulo->codigobarra ?? '') : '';

        $porClave = [];
        foreach ($filas as $r) {
            $provId = (int) $r->proveedor_id;
            $codigo = trim((string) ($r->codigo_articulo_proveedor ?? ''));
            $clave = $codigo !== '' ? $provId.'|'.$codigo : $provId.'|lista:'.$r->lista_id;
            if (isset($porClave[$clave])) {
                continue;
            }

            $linea = new Articulo_Proveedor([
                'articulo_id' => $articuloId,
                'proveedor_id' => $provId,
                'nombre_articulo_proveedor' => $nombreDefault,
                'codigobarra' => $barraDefault ?: null,
                'codigo_articulo_proveedor' => $r->codigo_articulo_proveedor,
                'unidadmedida_compra_id' => $umDefault > 0 ? $umDefault : null,
                'coeficiente_conversion' => 1,
                'activo' => true,
                'preferido' => false,
            ]);

            $linea->setRelation('proveedores', (object) [
                'id' => $provId,
                'codigo' => $r->proveedor_codigo,
                'nombre' => $r->proveedor_nombre,
            ]);

            $porClave[$clave] = ArticuloProveedorPrecioListaSupport::enriquecerLinea($linea, $fechaRef);
        }

        return collect(array_values($porClave));
    }
}
