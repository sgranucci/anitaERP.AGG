<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Stock\StkmovAgrupacionComprobante;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Http\Request;

class StkmovAgrupacionComprobanteController extends Controller
{
    public function index()
    {
        $this->assertBierzo();
        can('editar-stkmov-agrupacion-comprobante');

        $filas = StkmovAgrupacionComprobante::query()->orderBy('orden')->orderBy('codigo')->get();

        return view('stock.stkmov_agrupacion_comprobante.index', [
            'filas' => $filas,
            'puede_actualizar' => can('actualizar-stkmov-agrupacion-comprobante', false),
        ]);
    }

    public function guardar(Request $request)
    {
        $this->assertBierzo();
        can('actualizar-stkmov-agrupacion-comprobante');

        $data = $request->validate([
            'codigo' => ['required', 'string', 'regex:/^[A-Za-z0-9]{1,3}$/'],
            'signo' => ['required', 'in:S,R'],
        ], [
            'codigo.regex' => 'El código tiene hasta 3 letras o números.',
        ]);

        $codigo = strtoupper(trim($data['codigo']));
        $existe = StkmovAgrupacionComprobante::query()->where('codigo', $codigo)->exists();
        if ($existe) {
            return redirect()
                ->route('configuracion_stkmov_agrupacion')
                ->with('mensaje', 'El comprobante '.$codigo.' ya está en la lista.');
        }

        $orden = (int) StkmovAgrupacionComprobante::query()->max('orden') + 1;
        StkmovAgrupacionComprobante::query()->create([
            'codigo' => $codigo,
            'signo' => $data['signo'],
            'orden' => $orden,
        ]);
        session()->forget('stkmov_agrupacion_reporte');

        return redirect()
            ->route('configuracion_stkmov_agrupacion')
            ->with('mensaje', 'Se agregó '.$codigo.'.');
    }

    public function borrar(int $id)
    {
        $this->assertBierzo();
        can('actualizar-stkmov-agrupacion-comprobante');

        $fila = StkmovAgrupacionComprobante::query()->find($id);
        if ($fila !== null) {
            $fila->delete();
            session()->forget('stkmov_agrupacion_reporte');
        }

        return redirect()
            ->route('configuracion_stkmov_agrupacion')
            ->with('mensaje', 'Comprobante quitado.');
    }

    private function assertBierzo(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            abort(404);
        }
    }
}
