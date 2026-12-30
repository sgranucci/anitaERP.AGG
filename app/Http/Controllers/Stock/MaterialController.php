<?php

namespace App\Http\Controllers\Stock;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\Stock\Material;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\ValidacionMaterial;

class MaterialController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        can('listar-materiales');
        $datas = Material::orderBy('id')->get();

		if ($datas->isEmpty())
		{
			$Material = new Material();
        	$Material->sincronizarConAnita();
	
        	$datas = Material::orderBy('id')->get();
		}

        return view('stock.material.index', compact('datas'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function crear()
    {
        can('crear-materiales');
        return view('stock.material.crear');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(ValidacionMaterial $request)
    {
        can('crear-materiales');

        $materialAnita = new Material();
        try {
            $existente = $materialAnita->leerAnitaPorCodigo((string) $request->codigo);
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('errores', [$e->getMessage()]);
        }

        if ($existente !== null && ! Material::descripcionAnitaVacia($existente)) {
            $nombreAnita = trim((string) ($existente->marm_desc ?? ''));

            return redirect()->back()->withInput()->with('errores', [
                'El código '.$request->codigo.' ya existe en Anita'
                    .($nombreAnita !== '' ? ' ('.$nombreAnita.')' : '')
                    .'.',
            ]);
        }

        $material = Material::create($request->only(['nombre', 'codigo', 'formula']));

        try {
            if ($existente !== null) {
                $materialAnita->actualizarAnita($request);
            } else {
                $materialAnita->guardarAnita($request);
            }
        } catch (\Throwable $e) {
            $material->delete();

            return redirect()->back()->withInput()->with('errores', [
                'No se pudo grabar el material en Anita. No quedó creado. '.$e->getMessage(),
            ]);
        }

        return redirect('stock/material')->with('mensaje', 'Material creado con exito');
    }


    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar($id)
    {
        can('editar-materiales');
        $data = Material::findOrFail($id);
        return view('stock.material.editar', compact('data'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ValidacionMaterial $request, $id)
    {
        can('actualizar-materiales');
        $material = Material::findOrFail($id);

        $materialAnita = new Material();
        try {
            $existente = $materialAnita->leerAnitaPorCodigo((string) $request->codigo);
            if ($existente !== null) {
                $materialAnita->actualizarAnita($request);
            } else {
                $materialAnita->guardarAnita($request);
            }
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('errores', [
                'No se pudo grabar el material en Anita. El ERP no se modificó. '.$e->getMessage(),
            ]);
        }

        $material->update($request->only(['nombre', 'codigo', 'formula']));

        return redirect('stock/material')->with('mensaje', 'Material actualizado con exito');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id)
    {
        can('borrar-materiales');

        $material = Material::findOrFail($id);

		// Elimina anita
		$Material = new Material();
        $Material->eliminarAnita($material->codigo);

        if ($request->ajax()) {
            if (Material::destroy($id)) {
                return response()->json(['mensaje' => 'ok']);
            } else {
                return response()->json(['mensaje' => 'ng']);
            }
        } else {
            abort(404);
        }
    }
}
