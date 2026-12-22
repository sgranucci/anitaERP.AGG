<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionFondo;
use App\Models\Stock\Articulo;
use App\Models\Stock\Fondo;
use App\Support\Stock\FondoNumeracionSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class FondoController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        can('listar-fondos');
        $datas = Fondo::select('fondo.id', 'fondo.nombre', 'fondo.articulo_id', 'fondo.codigo',
                            'articulo.descripcion as desc_articulo', 'articulo.sku as sku')->
                        leftjoin('articulo', 'articulo.id', 'fondo.articulo_id')->get();

        if ($datas->isEmpty()) {
            $Fondo = new Fondo();
            $Fondo->sincronizarConAnita();

            $datas = Fondo::select('fondo.id', 'fondo.nombre', 'fondo.articulo_id', 'fondo.codigo',
                            'articulo.descripcion as desc_articulo', 'articulo.sku as sku')->
                            leftjoin('articulo', 'articulo.id', 'fondo.articulo_id')->get();
        }

        return view('stock.fondo.index', compact('datas'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function crear()
    {
        can('crear-fondos');
        $articulos = Articulo::select('id', 'sku', 'descripcion')->where('sku', 'like', '%FON%')->orderby('descripcion')->get();

        return view('stock.fondo.crear', compact('articulos'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function guardar(ValidacionFondo $request)
    {
        can('crear-fondos');

        try {
            FondoNumeracionSupport::conProximoCodigo(function (int $codigo) use ($request) {
                DB::transaction(function () use ($request, $codigo) {
                    $articuloId = (int) ($request->articulo_id ?? 0);
                    $fondo = Fondo::create([
                        'nombre' => $request->nombre,
                        'articulo_id' => $articuloId > 0 ? $articuloId : null,
                        'codigo' => $codigo,
                    ]);

                    $sku = '';
                    if ($articuloId > 0) {
                        $sku = (string) (Articulo::query()->where('id', $articuloId)->value('sku') ?? '');
                    }

                    (new Fondo())->guardarAnita($request, $fondo->id, $sku, $codigo);
                });
            });
        } catch (Throwable $e) {
            return redirect('stock/fondo/crear')
                ->withInput()
                ->with('errores', [$e->getMessage()]);
        }

        return redirect('stock/fondo')->with('mensaje', 'Fondo creado con exito');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar($id)
    {
        can('editar-fondos');
        $data = Fondo::select('fondo.id', 'fondo.nombre', 'fondo.articulo_id', 'fondo.codigo',
                        'articulo.descripcion as desc_articulo', 'articulo.sku as sku')->
                    leftjoin('articulo', 'articulo.id', 'fondo.articulo_id')->findOrFail($id);
        $articulos = Articulo::select('id', 'sku', 'descripcion')->where('sku', 'like', '%FON%')->orderby('descripcion')->get();

        return view('stock.fondo.editar', compact('data', 'articulos'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ValidacionFondo $request, $id)
    {
        can('actualizar-fondos');

        $fondo = Fondo::findOrFail($id);
        $articuloId = (int) ($request->articulo_id ?? $fondo->articulo_id ?? 0);
        $fondo->update([
            'nombre' => $request->nombre,
            'articulo_id' => $articuloId > 0 ? $articuloId : null,
        ]);

        $sku = ' ';
        if ($articuloId > 0) {
            $sku = (string) (Articulo::query()->where('id', $articuloId)->value('sku') ?? ' ');
        }

        $codigo = (int) $fondo->codigo;
        if ($codigo > 0) {
            try {
                (new Fondo())->actualizarAnita($request, $fondo->id, $sku, $codigo);
            } catch (Throwable $e) {
                return redirect('stock/fondo')
                    ->with('mensaje', 'Fondo actualizado en el ERP')
                    ->with('mensaje-error', $e->getMessage());
            }
        }

        return redirect('stock/fondo')->with('mensaje', 'Fondo actualizado con exito');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id)
    {
        can('borrar-fondos');

        $fondo = Fondo::where('id', $id)->first();
        if (! $fondo) {
            abort(404);
        }

        $codigo = (int) $fondo->codigo;
        // codigo 0/NULL en Anita es WISH: no borrar esa fila al eliminar un alta huérfana.
        if ($codigo > 0) {
            (new Fondo())->eliminarAnita($codigo);
        }

        if ($request->ajax()) {
            if (Fondo::destroy($id)) {
                return response()->json(['mensaje' => 'ok']);
            }

            return response()->json(['mensaje' => 'ng']);
        }

        abort(404);
    }
}
