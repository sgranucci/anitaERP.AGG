<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Controller;
use App\Models\Ventas\Facturacion_Mostrador_Config;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Ventas\FacturacionMostradorCobranzaConfigSupport;
use Illuminate\Http\Request;

class FacturacionMostradorConfiguracionController extends Controller
{
    public function __construct(
        private EmpresaRepositoryInterface $empresaRepository,
    ) {
    }

    public function index(Request $request)
    {
        can('editar-facturacion-mostrador-configuracion');

        $empresa_query = $this->empresaRepository->allFiltrado();
        $empresa_id = (int) ($request->input('empresa_id') ?: old('empresa_id') ?: ($empresa_query->first()->id ?? 0));
        $config = FacturacionMostradorCobranzaConfigSupport::paraEmpresa($empresa_id);
        $usos = FacturacionMostradorCobranzaConfigSupport::usosCuentacaja();
        $tiposCaja = FacturacionMostradorCobranzaConfigSupport::tiposTransaccionCaja();
        $toleranciaRedondeo = FacturacionMostradorCobranzaConfigSupport::toleranciaRedondeo($empresa_id);
        $toleranciaEditable = FacturacionMostradorCobranzaConfigSupport::toleranciaRedondeoEditable();

        return view('ventas.facturacion_mostrador_configuracion.editar', compact(
            'empresa_query',
            'empresa_id',
            'config',
            'usos',
            'tiposCaja',
            'toleranciaRedondeo',
            'toleranciaEditable',
        ));
    }

    public function actualizar(Request $request)
    {
        can('actualizar-facturacion-mostrador-configuracion');

        $request->validate([
            'empresa_id' => 'required|integer|exists:empresa,id',
            'usocuentacaja_id' => 'nullable|integer|exists:usocuentacaja,id',
            'tipotransaccion_caja_id' => 'nullable|integer|exists:tipotransaccion_caja,id',
            'tolerancia_redondeo' => 'sometimes|required|numeric|min:0|max:99999999.99',
        ]);

        $empresaId = (int) $request->input('empresa_id');

        $datos = [
            'cobranza_contado_habilitada' => $request->boolean('cobranza_contado_habilitada'),
            'contado_genera_cc_climov' => $request->boolean('contado_genera_cc_climov'),
            'usocuentacaja_id' => $request->input('usocuentacaja_id') ?: null,
            'tipotransaccion_caja_id' => $request->input('tipotransaccion_caja_id') ?: null,
        ];
        if ($request->has('tolerancia_redondeo') && FacturacionMostradorCobranzaConfigSupport::toleranciaRedondeoEditable()) {
            $datos['tolerancia_redondeo'] = round((float) $request->input('tolerancia_redondeo'), 2);
        }

        Facturacion_Mostrador_Config::query()->updateOrCreate(['empresa_id' => $empresaId], $datos);

        return redirect()
            ->route('facturacion_mostrador_configuracion', ['empresa_id' => $empresaId])
            ->with('mensaje', 'Configuración de cobranza contado mostrador guardada.');
    }
}
