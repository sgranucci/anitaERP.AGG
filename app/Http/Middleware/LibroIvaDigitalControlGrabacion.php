<?php

namespace App\Http\Middleware;

use App\Services\Contable\LibroIvaDigital\LibroIvaValidacionGrabacionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Libro IVA Digital al grabar (bloqueo de período presentado y validaciones de etapa 2).
 * Contextos: comprobante_proveedor, comprobante_proveedor_eliminar, ingresoegreso, asiento, asiento_eliminar, asiento_copiar.
 */
class LibroIvaDigitalControlGrabacion
{
    public function __construct(private LibroIvaValidacionGrabacionService $validacion) {}

    public function handle(Request $request, Closure $next, string $contexto)
    {
        try {
            $id = (int) $request->route('id');
            $r = match ($contexto) {
                'comprobante_proveedor' => $this->validacion->comprobanteProveedor($request->all(), $id),
                'comprobante_proveedor_eliminar' => $this->validacion->comprobanteProveedorEliminar($id),
                'ingresoegreso' => $this->validacion->ingresoEgreso($request->all(), $id),
                'asiento' => $this->validacion->asiento($request->except('_revision'), $id),
                'asiento_eliminar' => $this->validacion->asientoEliminar($id),
                'asiento_copiar' => $this->validacion->asientoCopiar($request->all()),
                default => ['bloqueos' => [], 'items' => []],
            };
            $resultado = $this->validacion->separar($r['config'] ?? null, $r['bloqueos'], $r['items']);
        } catch (\Throwable $e) {
            Log::error('libro_iva_digital.control_grabacion', [
                'contexto' => $contexto,
                'error' => $e->getMessage(),
                'linea' => $e->getFile().':'.$e->getLine(),
                'usuario_id' => auth()->id(),
            ]);

            return $this->bloquear($request, $contexto, [
                'No se pudo validar el Libro IVA Digital. No se grabó. Reintentá; si sigue, avisá a sistemas.',
            ]);
        }

        if ($resultado['bloqueos'] !== []) {
            Log::warning('libro_iva_digital.grabacion_bloqueada', [
                'contexto' => $contexto,
                'motivos' => $resultado['bloqueos'],
                'usuario_id' => auth()->id(),
            ]);

            return $this->bloquear($request, $contexto, $resultado['bloqueos']);
        }
        if ($resultado['avisos'] !== []) {
            Log::warning('libro_iva_digital.grabacion_aviso', [
                'contexto' => $contexto,
                'avisos' => $resultado['avisos'],
                'usuario_id' => auth()->id(),
            ]);
            session()->flash('advertencias', array_merge((array) session('advertencias', []), $resultado['avisos']));
        }

        return $next($request);
    }

    private function bloquear(Request $request, string $contexto, array $mensajes)
    {
        $texto = implode("\n", $mensajes);
        if (in_array($contexto, ['ingresoegreso', 'asiento', 'asiento_copiar'], true)) {
            return response()->json(['errores' => $texto]);
        }
        if ($contexto === 'asiento_eliminar') {
            return $request->ajax()
                ? response()->json(['mensaje' => 'ng', 'errores' => $texto])
                : redirect()->back()->with('mensaje_error', $texto);
        }
        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(['mensaje' => 'error', 'error' => $texto], 422);
        }

        return redirect()->back()->withInput()->with('errores', $mensajes)->with('errores_titulo', 'Libro IVA Digital');
    }
}
