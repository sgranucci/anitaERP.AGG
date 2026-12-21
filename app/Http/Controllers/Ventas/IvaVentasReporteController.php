<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ventas;

use App\Exports\Ventas\IvaVentasListadoExport;
use App\Http\Controllers\Controller;
use App\Models\Configuracion\Provincia;
use App\Models\Ventas\Puntoventa;
use App\Models\Ventas\Tipotransaccion;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Services\Ventas\IvaVentasReporteService;
use App\Support\Reportes\ReportePreferenciasUsuario;
use App\Support\Ventas\IvaVentas\IvaVentasFeaturesSupport;
use App\Support\Ventas\IvaVentasListadoFiltros;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;

class IvaVentasReporteController extends Controller
{
    private const PREFERENCIAS_CLAVE = 'iva_ventas';

    public function __construct(
        private readonly IvaVentasReporteService $reporteService,
        private readonly EmpresaRepositoryInterface $empresaRepository,
        private readonly MonedaRepositoryInterface $monedaRepository,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        can('listar-iva-ventas');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $monedaQuery = $this->monedaRepository->all();
        $filtros = IvaVentasListadoFiltros::resolverDesdeRequest($request);
        $filtros = $this->aplicarPreferenciasEmpresa($request, $filtros, $empresaQuery);
        $filtros = $this->aplicarPreferenciasExportTotalesSucursal($request, $filtros);

        if ($request->boolean('consultar')) {
            ReportePreferenciasUsuario::persistir(self::PREFERENCIAS_CLAVE, [
                'empresa_id' => (int) ($filtros['empresa_id'] ?? 0),
            ]);
            ReportePreferenciasUsuario::persistirBool(
                self::PREFERENCIAS_CLAVE,
                'exportar_totales_sucursal',
                ! empty($filtros['exportar_totales_sucursal']),
            );
        }

        $consultado = false;
        $resultado = null;
        $filas = null;
        $filasVista = [];
        $subdiarioAjustado = false;

        if ($request->boolean('consultar') && IvaVentasListadoFiltros::tieneCriteriosAplicados($filtros)) {
            ini_set('memory_limit', '-1');
            ini_set('max_execution_time', '0');

            $resultado = $this->reporteService->generarDesdeFiltros($filtros);
            $resultado = $this->ampliarSubdiarioSiExcluyeTodo($filtros, $resultado, $subdiarioAjustado);

            $filasVistaFuente = $resultado['filas_display'] ?? $resultado['filas'];
            $perPage = max(10, min(500, (int) $request->input('per_page', 50)));
            $totalFilas = count($filasVistaFuente);
            $maxPage = max(1, (int) ceil($totalFilas / $perPage));
            $page = max(1, min($maxPage, (int) $request->input('page', 1)));

            $filas = $this->reporteService->paginarFilas(
                $filasVistaFuente,
                $perPage,
                $page,
            );
            $filasVista = $filas->items();
            $consultado = true;
        }

        $filtrosQuery = IvaVentasListadoFiltros::paraQueryString($filtros);
        if ($consultado) {
            $filtrosQuery['consultar'] = 1;
        }
        if ($request->has('per_page')) {
            $filtrosQuery['per_page'] = max(10, min(500, (int) $request->input('per_page', 50)));
        }
        if ($filas instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) {
            $filas->appends($filtrosQuery);
        }

        $provincia = null;
        if ((int) ($filtros['provincia_id'] ?? 0) > 0) {
            $provincia = Provincia::query()->find((int) $filtros['provincia_id']);
        }

        return view('ventas.iva_ventas.index', [
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'empresa_query' => $empresaQuery,
            'moneda_query' => $monedaQuery,
            'provincia' => $provincia,
            'features' => IvaVentasFeaturesSupport::all(),
            'orden_enum' => IvaVentasListadoFiltros::ORDENES,
            'subdiario_enum' => IvaVentasListadoFiltros::SUBDIARIOS,
            'letra_enum' => IvaVentasListadoFiltros::LETRAS,
            'consultado' => $consultado,
            'resultado' => $resultado,
            'filas' => $filas,
            'filasVista' => $filasVista,
            'periodo_texto' => IvaVentasListadoFiltros::formatearPeriodoTexto($filtros),
            'orden_texto' => IvaVentasListadoFiltros::formatearOrdenTexto($filtros),
            'subdiario_texto' => IvaVentasListadoFiltros::formatearSubdiarioTexto($filtros),
            'corte_texto' => IvaVentasListadoFiltros::formatearCorteTexto($filtros),
            'puntoventa' => $this->puntoventaFiltro($filtros),
            'puntosventa_extra' => $this->puntosventaExtra($filtros),
            'tipotransaccion' => $this->tipotransaccionFiltro($filtros),
            'subdiario_ajustado' => $subdiarioAjustado,
            'puede_ver_venta' => can('editar-factura', false) || can('listar-factura', false),
            'puede_ver_cliente' => can('editar-clientes', false) || can('listar-clientes', false),
            'puede_ver_puntoventa' => can('editar-puntos-de-venta', false) || can('listar-puntos-de-venta', false),
            'puede_ver_tipotransaccion' => can('editar-tipos-transacciones', false) || can('listar-tipos-transacciones', false),
            'puede_ver_cuenta' => can('listar-cuentas-contables', false) || can('editar-cuentas-contables', false),
            'puede_ver_asiento' => can('listar-asiento', false) || can('editar-asiento', false),
        ]);
    }

    public function exportar(Request $request, string $formato)
    {
        can('listar-iva-ventas');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = IvaVentasListadoFiltros::resolverDesdeRequest($request);
        if (! $request->has('exportar_totales_sucursal')) {
            $filtros['exportar_totales_sucursal'] = ReportePreferenciasUsuario::leerBool(
                self::PREFERENCIAS_CLAVE,
                'exportar_totales_sucursal',
                false,
            );
        }

        if (! IvaVentasListadoFiltros::tieneCriteriosAplicados($filtros)) {
            return redirect()->route('iva_ventas');
        }

        $subdiarioAjustado = false;
        $resultado = $this->reporteService->generarDesdeFiltros($filtros);
        $resultado = $this->ampliarSubdiarioSiExcluyeTodo($filtros, $resultado, $subdiarioAjustado);
        $filas = $resultado['filas_display'] ?? $resultado['filas'];

        $provincia = null;
        if ((int) ($filtros['provincia_id'] ?? 0) > 0) {
            $provincia = Provincia::query()->find((int) $filtros['provincia_id']);
        }

        switch (strtoupper($formato)) {
            case 'PDF':
                $view = \View::make('ventas.iva_ventas.listado', [
                    'resultado' => $resultado,
                    'filas' => $filas,
                    'filtros' => $filtros,
                    'provincia' => $provincia,
                    'para_pdf' => true,
                    'puede_ver_venta' => false,
                ])->render();

                return $this->descargarPdfListado($view, 'iva_ventas', 'legal', 'landscape');

            case 'EXCEL':
                return (new IvaVentasListadoExport($this->reporteService))
                    ->parametros($filtros, $resultado)
                    ->download('iva_ventas.xlsx');

            case 'CSV':
                return (new IvaVentasListadoExport($this->reporteService))
                    ->parametros($filtros, $resultado, true)
                    ->download('iva_ventas.csv', Excel::CSV);
        }

        return redirect()->route('iva_ventas', IvaVentasListadoFiltros::paraQueryString($filtros));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $empresaQuery
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function puntoventaFiltro(array $filtros): ?Puntoventa
    {
        $id = (int) ($filtros['puntoventa_id'] ?? 0);

        return $id > 0 ? Puntoventa::query()->find($id) : null;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return \Illuminate\Support\Collection<int, Puntoventa>
     */
    private function puntosventaExtra(array $filtros)
    {
        $ids = IvaVentasListadoFiltros::normalizarPuntoventaIds($filtros['puntoventa_ids'] ?? []);
        if ($ids === []) {
            return collect();
        }
        $pvs = Puntoventa::query()->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)
            ->map(static fn (int $id) => $pvs->get($id))
            ->filter()
            ->values();
    }

    private function tipotransaccionFiltro(array $filtros): ?Tipotransaccion
    {
        $id = (int) ($filtros['tipotransaccion_id'] ?? 0);

        return $id > 0 ? Tipotransaccion::query()->find($id) : null;
    }

    private function aplicarPreferenciasEmpresa(Request $request, array $filtros, $empresaQuery): array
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

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function aplicarPreferenciasExportTotalesSucursal(Request $request, array $filtros): array
    {
        // Hidden 0 + checkbox: si no vino en el request (primer ingreso), usar preferencia del usuario.
        if (! $request->has('exportar_totales_sucursal')) {
            $filtros['exportar_totales_sucursal'] = ReportePreferenciasUsuario::leerBool(
                self::PREFERENCIAS_CLAVE,
                'exportar_totales_sucursal',
                false,
            );
        }

        return $filtros;
    }

    /**
     * Si el subdiario elegido excluye todos los comprobantes del período, reintenta con A y B.
     *
     * @param  array<string, mixed>  $filtros
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function ampliarSubdiarioSiExcluyeTodo(array &$filtros, array $resultado, bool &$subdiarioAjustado): array
    {
        $subdiarioAjustado = false;
        $stats = $resultado['stats'] ?? [];
        $ventas = (int) ($stats['ventas'] ?? 0);
        $excluidasSubdiario = (int) ($stats['excluidas_subdiario'] ?? 0);
        $subdiario = (string) ($filtros['subdiario'] ?? IvaVentasListadoFiltros::SUBDIARIO_VENTAS_A_B);

        if ($ventas > 0 || $excluidasSubdiario <= 0 || $subdiario === IvaVentasListadoFiltros::SUBDIARIO_VENTAS_A_B) {
            return $resultado;
        }
        // Si el operador eligió letras, no ampliar el subdiario: el recorte es intencional.
        if (IvaVentasListadoFiltros::letrasDesdeFiltros($filtros) !== []) {
            return $resultado;
        }

        $filtros['subdiario'] = IvaVentasListadoFiltros::SUBDIARIO_VENTAS_A_B;
        $subdiarioAjustado = true;

        return $this->reporteService->generarDesdeFiltros($filtros);
    }

    private function descargarPdfListado(string $view, string $nombreBase, string $paper, string $orientation)
    {
        $path = storage_path('pdf/listados');
        if (! is_dir($path) && ! mkdir($path, 0775, true) && ! is_dir($path)) {
            abort(500, 'No se pudo crear el directorio para el PDF.');
        }

        $nombrePdf = $nombreBase.'_'.date('Ymd_His').'_'.uniqid('', true);
        $pdf = \App::make('dompdf.wrapper');
        $pdf->setPaper($paper, $orientation);
        $pdf->loadHTML($view, 'UTF-8')->save($path.'/'.$nombrePdf.'.pdf');

        return response()->download($path.'/'.$nombrePdf.'.pdf')->deleteFileAfterSend(true);
    }
}
