<?php

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Controller;
use App\Support\Caja\IngresoEgresoConfiguracionSupport;
use App\Support\Caja\IngresoEgresoMultichequeSupport;
use App\Support\Caja\IngresoEgresoOperacionVariaSupport;
use Illuminate\Http\Request;
use RuntimeException;

class IngresoEgresoConfiguracionController extends Controller
{
    public function editar()
    {
        $this->exigirEntorno();
        can('editar-configuracion-ingresoegreso');

        $muestraCobranzaTarjeta = IngresoEgresoConfiguracionSupport::valorFormulario();
        $muestraMulticheque = IngresoEgresoMultichequeSupport::valorFormularioMuestra();
        $multichequeCuentacajaId = IngresoEgresoMultichequeSupport::cuentacajaId();
        $multichequeCuenta = IngresoEgresoMultichequeSupport::cuentacaja();
        $muestraOperacionVaria = IngresoEgresoOperacionVariaSupport::valorFormularioMuestra();

        return view('caja.ingresoegreso.configuracion', compact(
            'muestraCobranzaTarjeta',
            'muestraMulticheque',
            'multichequeCuentacajaId',
            'multichequeCuenta',
            'muestraOperacionVaria'
        ));
    }

    public function actualizar(Request $request)
    {
        $this->exigirEntorno();
        can('actualizar-configuracion-ingresoegreso');

        $data = $request->validate([
            'muestra_cobranza_tarjeta' => 'required|in:0,1',
            'muestra_multicheque' => 'required|in:0,1',
            'multicheque_cuentacaja_id' => 'nullable|integer|min:0',
            'muestra_operacion_varia' => 'required|in:0,1',
        ]);

        try {
            IngresoEgresoConfiguracionSupport::guardarMuestraCobranzaTarjeta(
                ($data['muestra_cobranza_tarjeta'] ?? '0') === '1'
            );

            $muestra = ($data['muestra_multicheque'] ?? '0') === '1';
            $cuentaId = (int) ($data['multicheque_cuentacaja_id'] ?? 0);
            if ($muestra && $cuentaId <= 0) {
                $cuentaId = IngresoEgresoMultichequeSupport::cuentacajaId();
            }
            if ($muestra && $cuentaId <= 0) {
                return redirect()
                    ->route('editar_configuracion_ingresoegreso')
                    ->withInput()
                    ->withErrors(['multicheque_cuentacaja_id' => 'Con Multicheque visible debe indicar la cuenta de caja.']);
            }
            IngresoEgresoMultichequeSupport::guardarMuestra($muestra);
            if ($cuentaId > 0) {
                IngresoEgresoMultichequeSupport::guardarCuentacajaId($cuentaId);
            }

            IngresoEgresoOperacionVariaSupport::guardarMuestra(
                ($data['muestra_operacion_varia'] ?? '0') === '1'
            );
        } catch (RuntimeException $e) {
            return redirect()
                ->route('editar_configuracion_ingresoegreso')
                ->withErrors(['config' => $e->getMessage()]);
        }

        return redirect()
            ->route('editar_configuracion_ingresoegreso')
            ->with('mensaje', 'Configuración de ingresos y egresos actualizada.');
    }

    private function exigirEntorno(): void
    {
        if (! IngresoEgresoConfiguracionSupport::disponibleEnEsteEntorno()) {
            abort(404);
        }
    }
}
