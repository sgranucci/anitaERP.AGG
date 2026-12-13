<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Redirecciones legacy sin closures (habilita php artisan route:cache).
 */
class CompatRedirectController extends Controller
{
    public function home(): RedirectResponse
    {
        return redirect()->route('inicio');
    }

    public function importarListaBagnara(): RedirectResponse
    {
        return redirect()->route('precio_importar_lista_archivo', [], 301);
    }

    public function crearImportacionTiendanube(): RedirectResponse
    {
        return redirect()->route('tiendanube_stock_subidas');
    }

    public function importarTiendanube(): RedirectResponse
    {
        return redirect()
            ->route('tiendanube_stock_subidas')
            ->with('mensaje', 'La importación por archivo fue reemplazada por la subida de stock y precios.');
    }

    public function facturacionLocalTurnoIndex(Request $request): RedirectResponse
    {
        return redirect()->route('facturacion_local_turno', $request->query());
    }

    public function facturacionLocalTurnoCrear(): RedirectResponse
    {
        return redirect()->route('crear_turno_local');
    }

    public function facturacionLocalTurnoEditar(int|string $id): RedirectResponse
    {
        return redirect()->route('editar_turno_local', $id);
    }
}
