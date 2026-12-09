<?php

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Controller;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Support\Caja\CobranzaGrabacionConfigSupport;
use Illuminate\Http\Request;

class CobranzaConfiguracionController extends Controller
{
    public function __construct(
        private EmpresaRepository $empresaRepository,
    ) {
    }

    public function editar(Request $request)
    {
        can('editar-configuracion-cobranza');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $empresaId = (int) ($request->input('empresa_id')
            ?: old('empresa_id')
            ?: ($empresaQuery->count() === 1 ? $empresaQuery->first()->id : 0));

        if ($empresaId > 0 && ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403);
        }

        $grabacion = $empresaId > 0
            ? CobranzaGrabacionConfigSupport::grabacion($empresaId)
            : CobranzaGrabacionConfigSupport::valorInstalacion();

        return view('caja.cobranza.configuracion', [
            'empresa_query' => $empresaQuery,
            'empresa_id' => $empresaId > 0 ? $empresaId : null,
            'grabacion' => $grabacion,
        ]);
    }

    public function actualizar(Request $request)
    {
        can('actualizar-configuracion-cobranza');

        $data = $request->validate([
            'empresa_id' => 'required|integer|min:1',
            'grabacion' => 'required|in:'.CobranzaGrabacionConfigSupport::CON_PRECARGA.','.CobranzaGrabacionConfigSupport::SIN_PRECARGA,
        ]);

        $empresaId = (int) $data['empresa_id'];
        if (! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403);
        }

        CobranzaGrabacionConfigSupport::guardar($empresaId, (string) $data['grabacion']);

        return redirect()
            ->route('editar_configuracion_cobranza', ['empresa_id' => $empresaId])
            ->with('mensaje', 'Configuración de cobranzas actualizada.');
    }
}
