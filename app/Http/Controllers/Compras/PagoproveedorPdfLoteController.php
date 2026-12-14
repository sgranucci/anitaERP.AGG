<?php

declare(strict_types=1);

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Services\Compras\PagoproveedorPdfLoteService;
use App\Support\Compras\PagoproveedorPdfLoteFiltros;
use App\Support\Reportes\ReportePreferenciasUsuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class PagoproveedorPdfLoteController extends Controller
{
    private const PREFERENCIAS_CLAVE = 'pagoproveedor_pdf_lote';

    public function __construct(
        private readonly PagoproveedorPdfLoteService $service,
        private readonly EmpresaRepositoryInterface $empresaRepository,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request): View
    {
        can('listar-pagoproveedor-pdf-lote');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = PagoproveedorPdfLoteFiltros::resolverDesdeRequest($request);
        $filtros = $this->aplicarPreferenciasEmpresa($filtros, $empresaQuery);

        if ((int) ($filtros['empresa_id'] ?? 0) > 0
            && ! $this->empresaRepository->empresaIdPermitida((int) $filtros['empresa_id'])) {
            $filtros['empresa_id'] = 0;
        }

        $consultado = false;
        $filas = collect();
        $error = null;
        $avisoTope = null;

        if ($request->boolean('consultar')) {
            $error = PagoproveedorPdfLoteFiltros::mensajeError($filtros);
            if ($error === null) {
                ReportePreferenciasUsuario::persistir(self::PREFERENCIAS_CLAVE, [
                    'empresa_id' => (int) $filtros['empresa_id'],
                ]);
                ini_set('memory_limit', '512M');
                ini_set('max_execution_time', '120');
                $filas = $this->service->listar($filtros);
                $consultado = true;
                if ($filas->count() > PagoproveedorPdfLoteFiltros::MAX_OP) {
                    $filas = $filas->take(PagoproveedorPdfLoteFiltros::MAX_OP)->values();
                    $avisoTope = 'El rango supera '.PagoproveedorPdfLoteFiltros::MAX_OP
                        .' OP: se listan las primeras. Achique el rango o marque un subconjunto para descargar.';
                }
            }
        }

        $filtrosQuery = PagoproveedorPdfLoteFiltros::paraQueryString($filtros);
        if ($consultado) {
            $filtrosQuery['consultar'] = 1;
        }

        return view('compras.pagoproveedor_pdf_lote.index', [
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'empresa_query' => $empresaQuery,
            'consultado' => $consultado,
            'filas' => $filas,
            'error' => $error,
            'aviso_tope' => $avisoTope,
            'max_op' => PagoproveedorPdfLoteFiltros::MAX_OP,
            'puede_editar' => can('editar-pagoproveedor', false),
        ]);
    }

    public function descargar(Request $request): BinaryFileResponse|RedirectResponse
    {
        can('listar-pagoproveedor-pdf-lote');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = PagoproveedorPdfLoteFiltros::resolverDesdeRequest($request);
        if ((int) ($filtros['empresa_id'] ?? 0) > 0
            && ! $this->empresaRepository->empresaIdPermitida((int) $filtros['empresa_id'])) {
            abort(403);
        }

        $error = PagoproveedorPdfLoteFiltros::mensajeError($filtros);
        if ($error !== null) {
            return redirect()
                ->route('pagoproveedor_pdf_lote', PagoproveedorPdfLoteFiltros::paraQueryString($filtros) + ['consultar' => 1])
                ->with('mensaje_error', $error);
        }

        $modo = strtolower(trim((string) $request->input('modo', 'pdf')));
        if (! in_array($modo, ['pdf', 'zip'], true)) {
            $modo = 'pdf';
        }

        $seleccion = $request->exists('ids')
            ? PagoproveedorPdfLoteFiltros::seleccionDesdeRequest($request)
            : null;
        $queryRedirect = PagoproveedorPdfLoteFiltros::paraQueryString($filtros) + ['consultar' => 1];
        if ($seleccion !== null && $seleccion['pp'] === [] && $seleccion['ie'] === []) {
            return redirect()->route('pagoproveedor_pdf_lote', $queryRedirect)
                ->with('mensaje_error', 'Marque al menos una orden de pago.');
        }

        try {
            $resultado = $modo === 'zip'
                ? $this->service->armarZip($filtros, $seleccion)
                : $this->service->armarPdfUnico($filtros, $seleccion);
        } catch (RuntimeException $e) {
            return redirect()->route('pagoproveedor_pdf_lote', $queryRedirect)
                ->with('mensaje_error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('pagoproveedor_pdf_lote', $queryRedirect)
                ->with('mensaje_error', 'No se pudo armar el lote de PDF. Intente de nuevo o achique el rango.');
        }

        if ($modo === 'pdf') {
            return response()->file($resultado['ruta'], [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$resultado['nombre'].'"',
            ])->deleteFileAfterSend(true);
        }

        return response()->download($resultado['ruta'], $resultado['nombre'])->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  \Illuminate\Support\Collection<int, object>  $empresaQuery
     * @return array<string, mixed>
     */
    private function aplicarPreferenciasEmpresa(array $filtros, $empresaQuery): array
    {
        if ((int) ($filtros['empresa_id'] ?? 0) <= 0) {
            $preferida = ReportePreferenciasUsuario::leerEmpresaId(self::PREFERENCIAS_CLAVE);
            if ($preferida !== null && $this->empresaRepository->empresaIdPermitida($preferida)) {
                $filtros['empresa_id'] = $preferida;
            } elseif ($empresaQuery->count() === 1) {
                $filtros['empresa_id'] = (int) $empresaQuery->first()->id;
            }
        }

        return $filtros;
    }
}
