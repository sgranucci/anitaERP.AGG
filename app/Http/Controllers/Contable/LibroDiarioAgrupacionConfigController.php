<?php

declare(strict_types=1);

namespace App\Http\Controllers\Contable;

use App\Http\Controllers\Controller;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Contable\LibroDiario\LibroDiarioAgrupacionSupport;
use App\Support\Contable\LibroDiario\LibroDiarioModuloSupport;
use Illuminate\Http\Request;

class LibroDiarioAgrupacionConfigController extends Controller
{
    public function __construct(
        private readonly EmpresaRepositoryInterface $empresaRepository,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        can('editar-libro-diario-agrupacion');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $empresaId = (int) $request->input('empresa_id', 0);
        if ($empresaId > 0 && ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403, 'Empresa no autorizada.');
        }

        $alcance = $empresaId > 0 ? $empresaId : null;
        $filas = LibroDiarioAgrupacionSupport::filasParaEdicion($alcance);

        return view('contable.libro_diario_agrupacion.editar', [
            'empresa_query' => $empresaQuery,
            'empresa_id' => $empresaId,
            'filas' => $filas,
            'modulos_etiquetas' => LibroDiarioModuloSupport::etiquetas(),
        ]);
    }

    public function actualizar(Request $request)
    {
        can('actualizar-libro-diario-agrupacion');

        $empresaId = (int) $request->input('empresa_id', 0);
        if ($empresaId > 0 && ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403, 'Empresa no autorizada.');
        }

        $modos = $request->input('modo', []);
        $monedas = $request->input('separar_por_moneda', []);
        if (! is_array($modos)) {
            $modos = [];
        }

        $criterios = [];
        foreach (array_keys(LibroDiarioModuloSupport::etiquetas()) as $modulo) {
            $criterios[$modulo] = [
                'modo' => (string) ($modos[$modulo] ?? 'por_operacion'),
                'separar_por_moneda' => ! empty($monedas[$modulo]),
            ];
        }

        LibroDiarioAgrupacionSupport::guardar($empresaId > 0 ? $empresaId : null, $criterios);

        return redirect()
            ->route('libro_diario_agrupacion', $empresaId > 0 ? ['empresa_id' => $empresaId] : [])
            ->with('mensaje', 'Criterios de agrupación del libro diario actualizados.');
    }
}
