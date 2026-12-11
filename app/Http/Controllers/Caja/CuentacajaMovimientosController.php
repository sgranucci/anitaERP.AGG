<?php

declare(strict_types=1);

namespace App\Http\Controllers\Caja;

use App\Exports\Caja\MovimientosCajaReporteExport;
use App\Http\Controllers\Controller;
use App\Models\Caja\Cuentacaja;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Services\Caja\MovimientosCajaReporteService;
use App\Support\Caja\MovimientosCajaReporteFiltros;
use App\Support\Configuracion\EmpresaFiltroExternoSupport;
use App\Support\Reportes\DompdfListadoSupport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CuentacajaMovimientosController extends Controller
{
    public function __construct(
        private readonly MovimientosCajaReporteService $service,
        private readonly EmpresaRepositoryInterface $empresaRepository,
    ) {}

    public function index(Request $request, int $id)
    {
        $this->autorizar();
        $cuenta = $this->cuentaVisible($id);
        $empresaQuery = $this->empresaRepository->allFiltrado();
        $armado = $this->armarFiltros($request, $cuenta, $empresaQuery);
        $filtros = $armado['filtros'];
        $filtrosQuery = $this->paraQuery($request, $filtros, $armado['empresa_scope'], $armado['empresa_id']);

        $resultado = null;
        $filasPaginadas = null;
        if ($filtros['empresa_ids'] !== []) {
            $resultado = $this->service->generar($filtros);
            $filas = array_values(array_filter(
                $resultado['filas'],
                static fn (array $fila) => ($fila['tipo_fila'] ?? '') !== 'grupo'
            ));
            $page = max(1, (int) $request->input('page', 1));
            $perPage = 50;
            $filasPaginadas = new LengthAwarePaginator(
                array_slice($filas, ($page - 1) * $perPage, $perPage),
                count($filas),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $filtrosQuery]
            );
        }

        return view('caja.cuentacaja.movimientos', [
            'cuenta' => $cuenta,
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'empresa_query' => $empresaQuery,
            'empresaScope' => $armado['empresa_scope'],
            'empresaId' => $armado['empresa_id'],
            'mostrarChipsEmpresa' => $armado['empresa_scope'] !== 'fija'
                && EmpresaFiltroExternoSupport::mostrarChips(),
            'resultado' => $resultado,
            'filasPaginadas' => $filasPaginadas,
            'puede_ver_ingresoegreso' => can('editar-ingresos-egresos-caja', false)
                || can('listar-ingresos-egresos-caja', false)
                || can('actualizar-ingresos-egresos-caja', false),
            'puede_ver_cobranza' => can('editar-cobranza', false) || can('listar-cobranza', false),
            'puede_ver_pagoproveedor' => can('editar-pagoproveedor', false) || can('listar-pagoproveedor', false),
            'modoConsulta' => (string) $request->input('vista', '') === 'consulta',
        ]);
    }

    public function exportar(Request $request, int $id, string $formato)
    {
        $this->autorizar();
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $cuenta = $this->cuentaVisible($id);
        $empresaQuery = $this->empresaRepository->allFiltrado();
        $armado = $this->armarFiltros($request, $cuenta, $empresaQuery);
        $filtros = $armado['filtros'];
        $filtrosQuery = $this->paraQuery($request, $filtros, $armado['empresa_scope'], $armado['empresa_id']);

        if ($filtros['empresa_ids'] === []) {
            return redirect()
                ->route('movimientos_cuentacaja', array_merge(['id' => $cuenta->id], $filtrosQuery))
                ->with('errores', 'No hay empresas habilitadas para ver los movimientos de esta cuenta.');
        }

        $resultado = $this->service->generar($filtros);
        $filas = $resultado['filas'];
        $titulo = 'Movimientos '.$this->etiquetaCuenta($cuenta);
        $subtitulo = 'Cuenta: '.$this->etiquetaCuenta($cuenta).' · '.$resultado['subtitulo'];
        $archivo = 'movimientos_cuenta_'.$this->codigoArchivo($cuenta);

        switch (strtoupper($formato)) {
            case 'PDF':
                $html = view('caja.movimientos_caja_reporte.listado', [
                    'filas' => $filas,
                    'titulo' => $titulo,
                    'subtitulo' => $subtitulo,
                    'resultado' => $resultado,
                    'puede_ver_ingresoegreso' => false,
                    'puede_ver_cobranza' => false,
                    'puede_ver_pagoproveedor' => false,
                ])->render();
                $path = storage_path('pdf/listados');
                if (! is_dir($path)) {
                    @mkdir($path, 0775, true);
                }
                $ruta = $path.'/'.$archivo.'.pdf';
                DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
                    'titulo_corto' => $titulo,
                ]);

                return response()->download($ruta);

            case 'EXCEL':
                return (new MovimientosCajaReporteExport($filas, $titulo, $subtitulo, $resultado))
                    ->download($archivo.'.xlsx');

            case 'CSV':
                return (new MovimientosCajaReporteExport($filas, $titulo, $subtitulo, $resultado))
                    ->download($archivo.'.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return redirect()->route('movimientos_cuentacaja', array_merge(['id' => $cuenta->id], $filtrosQuery));
    }

    private function autorizar(): void
    {
        if (can('listar-cuentas-de-caja', false) || can('listar-movimientos-caja-reporte', false)) {
            return;
        }

        can('listar-cuentas-de-caja');
    }

    private function cuentaVisible(int $id): Cuentacaja
    {
        $cuenta = Cuentacaja::query()->with(['empresas', 'monedas'])->find($id);
        if ($cuenta === null) {
            abort(404);
        }

        $empresaId = (int) ($cuenta->empresa_id ?? 0);
        if ($empresaId > 0 && ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403);
        }

        return $cuenta;
    }

    /**
     * @param  Collection<int, mixed>  $empresaQuery
     * @return array{
     *   filtros: array<string, mixed>,
     *   empresa_scope: string,
     *   empresa_id: int
     * }
     */
    private function armarFiltros(Request $request, Cuentacaja $cuenta, Collection $empresaQuery): array
    {
        $permitidas = $empresaQuery->pluck('id')->map(static fn ($empresaId) => (int) $empresaId)->all();
        $empresaCuenta = (int) ($cuenta->empresa_id ?? 0);
        $empresaScope = 'todas';
        $empresaId = 0;
        $empresaIds = $permitidas;

        if ($empresaCuenta > 0) {
            $empresaScope = 'fija';
            $empresaId = $empresaCuenta;
            $empresaIds = [$empresaCuenta];
        } else {
            $pedida = (int) $request->input('empresa_id', 0);
            $pideTodas = (string) $request->input('empresa_todas', '') === '1';
            if (! $pideTodas && $pedida > 0 && in_array($pedida, $permitidas, true)) {
                $empresaScope = 'una';
                $empresaId = $pedida;
                $empresaIds = [$pedida];
            }
        }

        $modelo = (string) $request->input('modelo', MovimientosCajaReporteFiltros::FORMATO_RESUMIDO);
        if (! in_array($modelo, [MovimientosCajaReporteFiltros::FORMATO_RESUMIDO, MovimientosCajaReporteFiltros::FORMATO_COMPLETO], true)) {
            $modelo = MovimientosCajaReporteFiltros::FORMATO_RESUMIDO;
        }

        $request->merge([
            'cuentacaja_id' => (int) $cuenta->id,
            'empresa_ids' => $empresaIds,
            'consolidar_empresas' => '1',
            'formato' => $modelo,
        ]);
        $filtros = MovimientosCajaReporteFiltros::resolverDesdeRequest($request);
        $filtros['cuentacaja_id'] = (int) $cuenta->id;
        $filtros['empresa_ids'] = array_values($empresaIds);
        $filtros['consolidar_empresas'] = true;
        $filtros['formato'] = $modelo;

        return [
            'filtros' => $filtros,
            'empresa_scope' => $empresaScope,
            'empresa_id' => $empresaId,
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function paraQuery(Request $request, array $filtros, string $empresaScope, int $empresaId): array
    {
        $query = [
            'fecha_desde' => (string) ($filtros['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($filtros['fecha_hasta'] ?? ''),
            'tipo_listado' => (string) ($filtros['tipo_listado'] ?? MovimientosCajaReporteFiltros::TIPO_TODOS),
            'estado' => (string) ($filtros['estado'] ?? MovimientosCajaReporteFiltros::ESTADO_ACTIVOS),
            'modelo' => (string) ($filtros['formato'] ?? MovimientosCajaReporteFiltros::FORMATO_RESUMIDO),
            'orden' => (string) ($filtros['orden'] ?? MovimientosCajaReporteFiltros::ORDEN_FECHA),
        ];

        if ($empresaScope === 'una' && $empresaId > 0) {
            $query['empresa_id'] = $empresaId;
        } elseif ($empresaScope === 'todas') {
            $query['empresa_todas'] = 1;
        }

        foreach (['origen', 'vista'] as $clave) {
            $valor = trim((string) $request->input($clave, ''));
            if ($valor !== '') {
                $query[$clave] = $valor;
            }
        }

        return $query;
    }

    private function etiquetaCuenta(Cuentacaja $cuenta): string
    {
        $codigo = trim((string) ($cuenta->codigo ?? ''));
        $nombre = trim((string) ($cuenta->nombre ?? ''));
        if ($codigo !== '' && $nombre !== '') {
            return $codigo.' — '.$nombre;
        }

        return $codigo !== '' ? $codigo : ($nombre !== '' ? $nombre : 'Cuenta '.$cuenta->id);
    }

    private function codigoArchivo(Cuentacaja $cuenta): string
    {
        $codigo = preg_replace('/[^A-Za-z0-9_-]+/', '_', trim((string) ($cuenta->codigo ?? ''))) ?? '';
        $codigo = trim((string) $codigo, '_');

        return $codigo !== '' ? $codigo : (string) $cuenta->id;
    }
}
