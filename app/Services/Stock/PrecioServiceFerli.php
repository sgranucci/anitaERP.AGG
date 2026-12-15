<?php

namespace App\Services\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\Linea;
use App\Models\Stock\Listaprecio;
use App\Models\Stock\Precio;
use App\Models\Stock\Talle;
use DB;

class PrecioServiceFerli
{
    public function asignaListaPrecio($talle, $tiponumeracion_id)
    {
        $listaprecio = Listaprecio::all();

        $lista_id = 0;
        foreach ($listaprecio as $lista) {
            if ($talle >= $lista->desdetalle && $talle <= $lista->hastatalle &&
                $tiponumeracion_id == $lista->tiponumeracion_id) {
                $lista_id = $lista->id;
                break;
            }
        }

        return $lista_id;
    }

    public function asignaPrecio($articulo_id, $combinacion_id, $talle_id, $fechavigencia)
    {
        $talle_id = preg_replace('([^A-Za-z0-9,])', '', $talle_id);
        $array_talle = explode(',', $talle_id);
        $array_precio = [];
        if ($talle_id) {
            $talle = Talle::select('nombre', 'id')->whereIn('id', $array_talle)->get();

            $articulo = Articulo::select('linea_id')->where('id', $articulo_id)->first();

            $tiponumeracion_id = 0;
            if ($articulo) {
                $linea = Linea::find($articulo->linea_id);

                if ($linea) {
                    $tiponumeracion_id = $linea->tiponumeracion_id;
                }
            }
            $fecha = $this->normalizaFechaVigencia($fechavigencia);
            foreach ($talle as $value) {
                $lista = $this->asignaListaPrecio($value->nombre, $tiponumeracion_id);
                $precio = $this->resuelvePrecio($articulo_id, $lista, $combinacion_id, $fecha);
                $array_precio[] = $this->datosPrecio($precio);
            }
        }

        return $array_precio;
    }

    public function asignaPrecioPorTipoNumeracion($articulo_id, $tiponumeracion_id, $fechavigencia, $combinacion_id = null)
    {
        $listaprecio = Listaprecio::all();
        $fecha = $this->normalizaFechaVigencia($fechavigencia);

        $array_precio = [];
        foreach ($listaprecio as $lista) {
            if ($tiponumeracion_id == $lista->tiponumeracion_id) {
                $precio = $this->resuelvePrecio($articulo_id, $lista->id, $combinacion_id, $fecha);
                $array_precio[] = $this->datosPrecio($precio);
            }
        }

        return $array_precio;
    }

    private function normalizaFechaVigencia($fechavigencia)
    {
        if (gettype($fechavigencia) == 'string') {
            return $fechavigencia;
        }

        return date('Y-m-d', strtotime($fechavigencia));
    }

    /**
     * Resuelve precio por vigencia (lógica Ferli L8, 13/8/2026).
     * Preferencia: precio de la combinación; si no hay, el genérico (combinacion NULL o 0).
     * Un genérico con vigencia estrictamente posterior al de la combinación sí pisa a todas.
     * Si genérico y combinación comparten la misma fecha, gana la combinación.
     */
    private function resuelvePrecio($articulo_id, $listaprecio_id, $combinacion_id, $fecha)
    {
        if (! $listaprecio_id) {
            return null;
        }

        if ($combinacion_id === null || $combinacion_id === '' || (int) $combinacion_id === 0) {
            $combinacion_id = null;
        }

        // L12 guarda genéricos como combinacion_id=0; L8 usaba NULL. Ambos son genérico.
        $precioGenerico = Precio::with('listaprecios')
            ->where('articulo_id', $articulo_id)
            ->where('listaprecio_id', $listaprecio_id)
            ->where(function ($q) {
                $q->whereNull('combinacion_id')->orWhere('combinacion_id', 0);
            })
            ->where('fechavigencia', '<=', $fecha)
            ->orderBy('fechavigencia', 'desc')
            ->first();

        if (! $combinacion_id) {
            return $precioGenerico;
        }

        $precioCombinacion = Precio::with('listaprecios')
            ->where('articulo_id', $articulo_id)
            ->where('listaprecio_id', $listaprecio_id)
            ->where('combinacion_id', $combinacion_id)
            ->where('fechavigencia', '<=', $fecha)
            ->orderBy('fechavigencia', 'desc')
            ->first();

        if ($precioGenerico && (! $precioCombinacion || $precioGenerico->fechavigencia > $precioCombinacion->fechavigencia)) {
            return $precioGenerico;
        }

        return $precioCombinacion ?: $precioGenerico;
    }

    private function datosPrecio($precio)
    {
        if ($precio) {
            return [
                'precio' => $precio->precio,
                'listaprecio_id' => $precio->listaprecio_id,
                'moneda_id' => $precio->moneda_id,
                'incluyeimpuesto' => $precio->listaprecios->incluyeimpuesto,
            ];
        }

        return [
            'precio' => 0,
            'listaprecio_id' => 0,
            'moneda_id' => 1,
            'incluyeimpuesto' => \App\Support\Ventas\ListaprecioIncluyeImpuestoSupport::defaultSinLista(),
        ];
    }

    /**
     * Precio unitario vigente para una lista (opcionalmente por combinación).
     */
    public function precioVigente(
        int $articuloId,
        int $listaprecioId,
        $combinacionId = null,
        $fechavigencia = null,
    ): float {
        if ($articuloId <= 0 || $listaprecioId <= 0) {
            return 0.0;
        }

        $fecha = $this->normalizaFechaVigencia($fechavigencia ?? date('Y-m-d'));
        $row = $this->resuelvePrecio($articuloId, $listaprecioId, $combinacionId, $fecha);

        return (float) ($row->precio ?? 0);
    }

    /**
     * Primer precio de asignaPrecio() (array de talles) como float.
     *
     * @param  list<array{precio:mixed}>|mixed  $resultado
     */
    public static function primerPrecioNumerico($resultado): float
    {
        if (is_numeric($resultado)) {
            return (float) $resultado;
        }
        if (! is_array($resultado) || $resultado === []) {
            return 0.0;
        }
        $primero = $resultado[0] ?? null;
        if (is_array($primero) && array_key_exists('precio', $primero)) {
            return (float) $primero['precio'];
        }
        if (is_numeric($primero)) {
            return (float) $primero;
        }

        return 0.0;
    }

    public static function asignaPrecioPorLista($articulo_id, $listaprecio_id, $fechavigencia)
    {
        // Preferir genérico (sin combinación / combinacion_id 0|null); no mezclar filas de combos.
        $fecha = is_string($fechavigencia) ? $fechavigencia : date('Y-m-d', strtotime((string) $fechavigencia));
        $row = Precio::query()
            ->where('articulo_id', (int) $articulo_id)
            ->where('listaprecio_id', (int) $listaprecio_id)
            ->where(function ($q) {
                $q->whereNull('combinacion_id')->orWhere('combinacion_id', 0);
            })
            ->where('fechavigencia', '<=', $fecha)
            ->orderByDesc('fechavigencia')
            ->first();

        if ($row) {
            return (float) $row->precio;
        }

        // Fallback: cualquier fila de la lista (histórico previo al genérico explícito)
        $precios = Precio::select('articulo_id', 'listaprecio_id', 'fechavigencia', 'precio')
            ->where('articulo_id', '=', $articulo_id)
            ->where('listaprecio_id', '=', $listaprecio_id)
            ->orderBy('fechavigencia')
            ->get();

        $precioRet = 0;
        foreach ($precios as $precio) {
            if ($precio->fechavigencia <= $fechavigencia) {
                $precioRet = $precio->precio;
            }
        }

        return $precioRet;
    }

    public function generaDatosRepListaPrecio($estado, $mventa_id,
        $desdearticulo_id, $hastaarticulo_id,
        $desdecategoria_id, $hastacategoria_id, $listasprecio,
        $nofactura)
    {
        $listasPrecio_id = explode(',', $listasprecio);

        $precios = Precio::select('precio.articulo_id as articulo_id',
            'articulo.sku as sku',
            'articulo.descripcion as descripcion',
            'articulo.categoria_id as categoria_id',
            'articulo.mventa_id as mventa_id',
            'articulo.nofactura as nofactura',
            'mventa.nombre as marca',
            'categoria.nombre as categoria',
            'precio.listaprecio_id as listaprecio_id',
            'precio.fechavigencia as fechavigencia',
            'precio.precio')
            ->join('articulo', 'articulo.id', 'precio.articulo_id')
            ->join('mventa', 'mventa.id', 'articulo.mventa_id')
            ->join('categoria', 'categoria.id', 'articulo.categoria_id')
            ->whereBetween('articulo_id', [$desdearticulo_id, $hastaarticulo_id]);

        if ($nofactura != '2') {
            $precios = $precios->where('nofactura', $nofactura);
        }

        if ($mventa_id > 0) {
            $precios = $precios->where('articulo.mventa_id', $mventa_id);
        }

        $precios = $precios->whereBetween('articulo.categoria_id', [$desdecategoria_id, $hastacategoria_id])
            ->whereIn('precio.listaprecio_id', $listasPrecio_id)
            ->orderBy('articulo.descripcion')
            ->orderBy('articulo.sku')
            ->orderBy('listaprecio_id')
            ->orderBy('fechavigencia', 'desc');

        if ($estado != 'TODAS') {
            $query = $precios->whereExists(function ($query) use ($estado) {
                $query->select(DB::raw(1))
                    ->from('combinacion')
                    ->whereRaw(
                        'combinacion.articulo_id=articulo.id and '
                        .\App\Support\Stock\CombinacionEstadoCanalSupport::columnaPorAmbito(
                            \App\Support\Stock\CombinacionEstadoCanalSupport::AMBITO_FABRICA
                        )
                        ."='".substr($estado, 0, 1)."'"
                    );
            });

            $query = $query->get();
        } else {
            $query = $precios->get();
        }

        $data = [];
        $anterSku = '';
        foreach ($query as $articulo) {
            if ($articulo['sku'] != $anterSku) {
                if ($anterSku != '') {
                    $data[] = [
                        'articulo_id' => $articulo_id,
                        'sku' => $sku,
                        'descripcion' => $descripcion,
                        'marca' => $marca,
                        'categoria' => $categoria,
                        'precios' => $precios,
                    ];
                }
                $anterSku = $articulo['sku'];
                $precios = [];
            }

            $articulo_id = $articulo['articulo_id'];
            $sku = $articulo['sku'];
            $descripcion = $articulo['descripcion'];
            $marca = $articulo['marca'];
            $categoria = $articulo['categoria'];

            for ($i = 0, $flEncontro = false; $i < count($precios); $i++) {
                if ($articulo['listaprecio_id'] == $precios[$i]['listaprecio_id']) {
                    $flEncontro = true;
                }
            }
            if (! $flEncontro) {
                $precios[] = ['listaprecio_id' => $articulo['listaprecio_id'],
                    'precio' => $articulo['precio'],
                    'fechavigencia' => $articulo['fechavigencia'],
                ];
            }
        }
        if ($anterSku != '') {
            $data[] = [
                'articulo_id' => $articulo_id,
                'sku' => $sku,
                'descripcion' => $descripcion,
                'marca' => $marca,
                'categoria' => $categoria,
                'precios' => $precios,
            ];
        }

        return $data;
    }
}
