<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Support\Stock\RecepcionProveedorRemitoCarneSupport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecepcionProveedorRemitoCarneController extends Controller
{
    public function consultar(Request $request): JsonResponse
    {
        $this->autorizar();

        try {
            $numero = trim((string) $request->input('numero', ''));
            $punto = (int) $request->input('punto', 0);
            if ($punto > 0 && preg_match('/^\d+$/', $numero) === 1) {
                RecepcionProveedorRemitoCarneSupport::recordarPunto($punto);
                $numero = $punto.'-'.ltrim($numero, '0');
            }
            $data = RecepcionProveedorRemitoCarneSupport::consultar(
                (int) $request->input('proveedor_id'),
                $numero,
                (int) $request->input('ordencompra_id'),
                preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('fecha', '')) === 1
                    ? (string) $request->input('fecha')
                    : null,
            );
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($data);
    }

    public function marcarEntregado(Request $request): JsonResponse
    {
        $this->autorizar();

        try {
            $data = RecepcionProveedorRemitoCarneSupport::marcarEntregado(
                (int) $request->input('cod_remito'),
                (int) $request->input('categoria_receptor'),
            );
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($data + [
            'mensaje' => 'ARCA registró el remito como entregado (aceptación total).',
        ]);
    }

    private function autorizar(): void
    {
        if (can('crear-recepcion-proveedor', false)
            || can('editar-recepcion-proveedor', false)
            || can('actualizar-recepcion-proveedor', false)) {
            return;
        }

        can('crear-recepcion-proveedor');
    }
}
