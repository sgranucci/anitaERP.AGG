<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Services\Stock\CombinacionBusquedaFotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
            'visionHabilitada' => (bool) (($estado['vision']['disponible'] ?? false)),
            'visionModelo' => (string) (($estado['vision']['model'] ?? '')),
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

        @ini_set('max_execution_time', '180');
        @ini_set('memory_limit', '512M');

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

    public function confirmar(Request $request): JsonResponse
    {
        can('listar-articulos');

        $datos = $request->validate([
            'consulta_token' => 'required|string|size:24',
            'combinacion_id' => 'required|integer|min:1',
        ]);

        $resultado = $this->busquedaFotoService->confirmarReferencia(
            (string) $datos['consulta_token'],
            (int) $datos['combinacion_id'],
            auth()->id() !== null ? (int) auth()->id() : null,
        );

        return response()->json($resultado, $resultado['ok'] ? 200 : 422);
    }

    public function referencia(int $combinacion, string $token): BinaryFileResponse
    {
        can('listar-articulos');

        $ruta = $this->busquedaFotoService->rutaReferencia($combinacion, $token);
        abort_if($ruta === null, 404);

        return response()->file($ruta, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }
}
