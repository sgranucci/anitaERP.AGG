<?php

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Controller;
use App\Models\Caja\CompensacionConfig;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Support\Caja\CompensacionConfigSupport;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use Illuminate\Http\Request;

class CompensacionConfigController extends Controller
{
    public function __construct(
        private EmpresaRepository $empresaRepository,
    ) {
    }

    public function editar(Request $request)
    {
        can('editar-configuracion-compensacion');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $empresaId = (int) ($request->input('empresa_id')
            ?: old('empresa_id')
            ?: ($empresaQuery->count() === 1 ? $empresaQuery->first()->id : 0));

        if ($empresaId > 0 && ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403);
        }

        $config = $empresaId > 0
            ? CompensacionConfigSupport::configParaEmpresa($empresaId)
            : new CompensacionConfig(CompensacionConfigSupport::defaults());

        $umbrales = $empresaId > 0
            ? CompensacionConfigSupport::umbralesParaEmpresa($empresaId)
            : collect();
        $firmantes = $empresaId > 0
            ? CompensacionConfigSupport::firmantesActivos($empresaId)
            : collect();
        $mails = $empresaId > 0
            ? CompensacionConfigSupport::mailsActivos($empresaId)
            : collect();

        $cuentaPuenteId = $empresaId > 0
            ? CuentaAutomaticaResolver::resolverId($empresaId, CuentaAutomaticaClaves::COMPENSACION_PUENTE)
            : null;

        return view('caja.compensacion.configuracion', [
            'empresa_query' => $empresaQuery,
            'empresa_id' => $empresaId > 0 ? $empresaId : null,
            'config' => $config,
            'umbrales' => $umbrales,
            'firmantes' => $firmantes,
            'mails' => $mails,
            'cuenta_puente_id' => $cuentaPuenteId,
            'clave_puente' => CuentaAutomaticaClaves::COMPENSACION_PUENTE,
        ]);
    }

    public function actualizar(Request $request)
    {
        can('actualizar-configuracion-compensacion');

        $data = $request->validate([
            'empresa_id' => 'required|integer|min:1',
            'modo_asiento_default' => 'required|in:PUENTE,DIRECTO',
            'tipo_asiento_abreviatura' => 'required|string|max:8',
            'permite_no_vencidas_default' => 'required|in:0,1',
            'bloquea_si_retencion' => 'required|in:0,1',
            'permite_anulacion_fisica' => 'required|in:0,1',
            'anita_reintentos_max' => 'required|integer|min:1|max:20',
            'anita_rollback_duro' => 'required|in:0,1',
            'mail_activo' => 'required|in:0,1',
            'umbrales' => 'nullable|array',
            'umbrales.*.moneda_id' => 'nullable|integer|min:1',
            'umbrales.*.monto_desde' => 'nullable|numeric|min:0',
            'firmantes' => 'nullable|array',
            'firmantes.*.usuario_id' => 'nullable|integer|min:1',
            'firmantes.*.orden' => 'nullable|integer|min:1',
            'firmantes.*.activo' => 'nullable|in:0,1',
            'mails' => 'nullable|array',
            'mails.*.email' => 'nullable|email|max:191',
            'mails.*.activo' => 'nullable|in:0,1',
        ]);

        $empresaId = (int) $data['empresa_id'];
        if (! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403);
        }

        CompensacionConfigSupport::guardar(
            $empresaId,
            [
                'modo_asiento_default' => $data['modo_asiento_default'],
                'tipo_asiento_abreviatura' => $data['tipo_asiento_abreviatura'],
                'permite_no_vencidas_default' => $data['permite_no_vencidas_default'] === '1',
                'bloquea_si_retencion' => $data['bloquea_si_retencion'] === '1',
                'permite_anulacion_fisica' => $data['permite_anulacion_fisica'] === '1',
                'anita_reintentos_max' => (int) $data['anita_reintentos_max'],
                'anita_rollback_duro' => $data['anita_rollback_duro'] === '1',
                'mail_activo' => $data['mail_activo'] === '1',
            ],
            $data['firmantes'] ?? [],
            $data['mails'] ?? [],
            $data['umbrales'] ?? [],
        );

        return redirect()
            ->route('editar_configuracion_compensacion', ['empresa_id' => $empresaId])
            ->with('mensaje', 'Configuración de compensación actualizada.');
    }
}
