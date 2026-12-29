<?php

namespace App\Http\Controllers;

use App\Support\Ayuda\ManualBusquedaSupport;
use App\Support\AyudaManuales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class AyudaController extends Controller
{
    private const RESULTADOS_POR_PAGINA = 10;

    private const RESULTADOS_AL_ESCRIBIR = 6;

    /**
     * Índice de manuales por módulo. Con `q`, resultados de la búsqueda dentro de los manuales.
     */
    public function index(Request $request)
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        $consulta = $this->consulta($request);
        $busqueda = null;
        $paginador = null;
        if ($consulta !== '') {
            $pagina = max(1, (int) $request->query('page', 1));
            $busqueda = ManualBusquedaSupport::buscar(
                $consulta,
                self::RESULTADOS_POR_PAGINA,
                ($pagina - 1) * self::RESULTADOS_POR_PAGINA
            );
            $paginador = (new LengthAwarePaginator(
                $busqueda['resultados'],
                $busqueda['total'],
                self::RESULTADOS_POR_PAGINA,
                $pagina,
                ['path' => route('ayuda')]
            ))->appends(['q' => $consulta]);
        }

        return view('ayuda.index', [
            'manuales' => AyudaManuales::catalogo(),
            'consulta' => $consulta,
            'busqueda' => $busqueda,
            'paginador' => $paginador,
        ]);
    }

    /**
     * Resultados mientras se escribe.
     */
    public function buscar(Request $request): JsonResponse
    {
        return response()->json(
            ManualBusquedaSupport::buscar($this->consulta($request), self::RESULTADOS_AL_ESCRIBIR)
        );
    }

    private function consulta(Request $request): string
    {
        $q = $request->query('q', '');

        return is_string($q) ? trim(mb_substr($q, 0, ManualBusquedaSupport::LARGO_MAXIMO)) : '';
    }
}
