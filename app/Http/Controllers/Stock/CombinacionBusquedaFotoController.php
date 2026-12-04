<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Services\Stock\CombinacionBusquedaFotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CombinacionBusquedaFotoController extends Controller
{
    public function __construct(
        private CombinacionBusquedaFotoService $busquedaFotoService
    ) {
    }

    public function index(): View
    {
        can('listar-articulos');

        $estado = $this->busquedaFotoService->estado();

        return view('stock.combinacion_busqueda_foto.index', [
            'estado' => $estado,
            'topK' => (int) config('combinacion_busqueda_foto.top_k', 12),
            'scoreMinimo' => (float) config('combinacion_busqueda_foto.score_minimo', 0.42),
        ]);
    }

    public function estado(): JsonResponse
    {
        can('listar-articulos');

        return response()->json($this->busquedaFotoService->estado());
    }

    public function buscar(Request $request): JsonResponse
    {
        can('listar-articulos');

        $maxKb = (int) config('combinacion_busqueda_foto.max_upload_kb', 8192);
        $request->validate([
            'foto' => 'required|file|mimes:jpeg,jpg,png,webp,gif|max:'.$maxKb,
        ], [
            'foto.required' => 'Subí o sacá una foto.',
            'foto.mimes' => 'Formatos permitidos: JPG, PNG, WEBP o GIF.',
            'foto.max' => 'La foto supera el tamaño máximo permitido.',
        ]);

        $resultado = $this->busquedaFotoService->buscarDesdeUpload($request->file('foto'));

        return response()->json($resultado, $resultado['ok'] ? 200 : 422);
    }
}
