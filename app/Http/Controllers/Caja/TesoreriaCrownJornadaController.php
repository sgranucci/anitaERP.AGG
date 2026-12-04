<?php

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Controller;
use App\Models\Caja\CajeroCrown;
use App\Models\Caja\TesoreriaCrownAsignacion;
use App\Models\Caja\TesoreriaCrownBoveda;
use App\Models\Caja\TesoreriaCrownCierre;
use App\Models\Caja\TesoreriaCrownCierreEvento;
use App\Models\Caja\TesoreriaCrownCierreFiscal;
use App\Models\Caja\TesoreriaCrownComprobante;
use App\Models\Caja\TesoreriaCrownComprobanteLinea;
use App\Models\Caja\TesoreriaCrownDeposito;
use App\Models\Caja\TesoreriaCrownJornada;
use App\Models\Caja\TesoreriaCrownMesa;
use App\Models\Caja\TesoreriaCrownTipoDeposito;
use App\Support\Caja\TesoreriaCrownAcceso;
use App\Support\Caja\TesoreriaCrownAsignacionCatalogo;
use App\Support\Caja\TesoreriaCrownBovedaListadoColumnas;
use App\Support\Caja\TesoreriaCrownBovedaListadoFiltros;
use App\Support\Caja\TesoreriaCrownBovedaSupport;
use App\Support\Caja\TesoreriaCrownCierreSupport;
use App\Support\Caja\TesoreriaCrownComprobanteSupport;
use App\Support\Caja\TesoreriaCrownDiaCajeroSupport;
use App\Support\Caja\TesoreriaCrownFirmaSupport;
use App\Support\Caja\TesoreriaCrownJornadaCierreBloqueoSupport;
use App\Support\Caja\TesoreriaCrownJornadaConsultaSupport;
use App\Services\Caja\TesoreriaCrownAvisoGenerador;
use App\Models\Seguridad\Usuario;
use App\Support\Caja\TesoreriaCrownCajeroListadoColumnas;
use App\Support\Caja\TesoreriaCrownCajeroListadoFiltros;
use App\Support\Caja\TesoreriaCrownJornadaListadoColumnas;
use App\Support\Caja\TesoreriaCrownJornadaListadoFiltros;
use App\Support\Caja\TesoreriaCrownListadoDocumento;
use App\Models\Caja\TesoreriaCrownSlot;
use App\Exports\Caja\TesoreriaCrownMesaFillCreditExport;
use App\Support\Caja\TesoreriaCrownMesaFillCreditSupport;
use App\Support\Caja\TesoreriaCrownMesaSupport;
use App\Support\Reportes\DompdfListadoSupport;
use Maatwebsite\Excel\Excel as ExcelFormat;
use App\Support\Caja\TesoreriaCrownAnexo1Calculo;
use App\Support\Caja\TesoreriaCrownAnexo1FormatoSupport;
use App\Support\Caja\TesoreriaCrownAnexo1NewCalculo;
use App\Support\Caja\TesoreriaCrownAnexo2Calculo;
use App\Support\Caja\TesoreriaCrownAnexo7Calculo;
use App\Support\Caja\TesoreriaCrownAnexo8Calculo;
use App\Support\Caja\TesoreriaCrownAnexoListadoFilasSupport;
use App\Support\Caja\TesoreriaCrownAnexoRangoSupport;
use App\Support\Caja\TesoreriaCrownPoderPublicoCalculo;
use App\Support\Caja\TesoreriaCrownPoderPublicoGenerador;
use App\Support\Caja\TesoreriaCrownResumenCajeroCalculo;
use Throwable;
use App\Support\Caja\TesoreriaCrownNumeradorSupport;
use App\Support\Caja\TesoreriaCrownSalaSupport;
use App\Support\Caja\TesoreriaCrownSlotSupport;
use App\Support\Caja\TesoreriaCrownWorkbenchSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoVistaSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TesoreriaCrownJornadaController extends Controller
{
    public function index(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');

        $salas = TesoreriaCrownSalaSupport::salas();
        $sala = TesoreriaCrownSalaSupport::pedida($request, $salas);
        $armado = $this->workbench($request, $sala ? (int) $sala->id : 0);
        if ($armado instanceof \Illuminate\Http\RedirectResponse) {
            return $armado;
        }
        $jornadas = $this->consulta($armado['filtros'])->paginate(15)->appends($armado['filtrosQuery']);

        $salaIdFiltro = (int) ($armado['filtros']['sala_id'] ?? 0);

        return view('caja.tesoreria_crown.jornada.index', array_merge($armado, [
            'salas' => $salas,
            'sala' => $sala,
            'jornadas' => $jornadas,
            'tieneCriterios' => TesoreriaCrownJornadaListadoFiltros::tieneCriteriosAplicados($armado['filtros']),
            'abierta' => TesoreriaCrownJornada::query()
                ->where('sala_id', $salaIdFiltro)
                ->where('estado', TesoreriaCrownJornada::ABIERTA)
                ->first(),
            'proximaFechaJornada' => TesoreriaCrownJornadaConsultaSupport::proximaFechaDisponible($salaIdFiltro),
            'ultimaFechaJornada' => TesoreriaCrownJornadaConsultaSupport::ultimaFechaSala($salaIdFiltro),
            'puedeSaltoJornada' => can('abrir-tesoreria-crown-jornada-salto', false),
        ]));
    }

    public function previewWorkbench(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');
        $sala = TesoreriaCrownSalaSupport::pedida($request, TesoreriaCrownSalaSupport::salas());

        return TesoreriaCrownWorkbenchSupport::preview(
            $request,
            TesoreriaCrownJornadaListadoColumnas::catalogoActivo(),
            fn (Request $req) => $this->filtrosDe($req, $sala ? (int) $sala->id : 0),
            TesoreriaCrownJornadaListadoColumnas::RECURSO,
            fn (array $filtros) => $this->consulta($filtros),
            [TesoreriaCrownJornadaListadoColumnas::class, 'valorCelda'],
            [TesoreriaCrownJornadaListadoFiltros::class, 'camposOrdenables'],
        );
    }

    public function guardarVistaListado(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');
        $salaId = (int) $request->input('sala_id', 0);

        return TesoreriaCrownWorkbenchSupport::guardarVista(
            $request,
            TesoreriaCrownJornadaListadoColumnas::RECURSO,
            'tesoreria_crown_jornada',
            TesoreriaCrownJornadaListadoColumnas::catalogoActivo(),
            fn (Request $req) => $this->filtrosDe($req, $salaId),
            [TesoreriaCrownJornadaListadoFiltros::class, 'paraQueryString'],
        );
    }

    public function eliminarVistaListado(int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');
        $ok = ListadoVistaSupport::eliminar($id, TesoreriaCrownJornadaListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route('tesoreria_crown_jornada', ['vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'mensaje-error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');
        $salaId = (int) $request->input('sala_id', 0);

        return TesoreriaCrownWorkbenchSupport::guardarColumnas(
            $request,
            TesoreriaCrownJornadaListadoColumnas::RECURSO,
            'tesoreria_crown_jornada',
            TesoreriaCrownJornadaListadoColumnas::catalogoActivo(),
            fn (Request $req) => $this->filtrosDe($req, $salaId),
            [TesoreriaCrownJornadaListadoFiltros::class, 'paraQueryString'],
        );
    }

    public function guardarEtiquetasListado(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');
        $etiquetas = $request->input('etiquetas', []);
        ListadoColumnaEtiquetaSupport::guardar(
            TesoreriaCrownJornadaListadoColumnas::RECURSO,
            is_array($etiquetas) ? $etiquetas : [],
            array_keys(TesoreriaCrownJornadaListadoColumnas::catalogoActivo())
        );

        return redirect()->route('tesoreria_crown_jornada', $request->query())->with('mensaje', 'Etiquetas actualizadas.');
    }

    public function previewCajeros(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');
        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));

        return TesoreriaCrownWorkbenchSupport::preview(
            $request,
            TesoreriaCrownCajeroListadoColumnas::catalogoActivo(),
            fn (Request $req) => $this->filtrosCajeros($req, (int) $jornada->id),
            TesoreriaCrownCajeroListadoColumnas::RECURSO,
            fn (array $filtros) => TesoreriaCrownCajeroListadoFiltros::consulta((int) $jornada->id, $filtros),
            [TesoreriaCrownCajeroListadoColumnas::class, 'valorCelda'],
            [TesoreriaCrownCajeroListadoFiltros::class, 'camposOrdenables'],
        );
    }

    public function guardarVistaCajeros(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');
        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));

        return TesoreriaCrownWorkbenchSupport::guardarVista(
            $request,
            TesoreriaCrownCajeroListadoColumnas::RECURSO,
            'ver_tesoreria_crown_jornada',
            TesoreriaCrownCajeroListadoColumnas::catalogoActivo(),
            fn (Request $req) => $this->filtrosCajeros($req, (int) $jornada->id),
            [TesoreriaCrownCajeroListadoFiltros::class, 'paraQueryString'],
        );
    }

    public function eliminarVistaCajeros(Request $request, int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');
        $jornadaId = (int) $request->post('id');
        if ($jornadaId > 0) {
            $this->jornadaEnAlcance($jornadaId);
        }
        $ok = ListadoVistaSupport::eliminar($id, TesoreriaCrownCajeroListadoColumnas::RECURSO, (int) auth()->id());
        $destino = $jornadaId > 0
            ? redirect()->route('ver_tesoreria_crown_jornada', ['id' => $jornadaId, 'panel' => 'cajeros', 'vista_estandar' => 1])
            : redirect()->route('tesoreria_crown_jornada', ['vista_estandar' => 1]);

        return $destino->with($ok ? 'mensaje' : 'mensaje-error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasCajeros(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');
        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));

        return TesoreriaCrownWorkbenchSupport::guardarColumnas(
            $request,
            TesoreriaCrownCajeroListadoColumnas::RECURSO,
            'ver_tesoreria_crown_jornada',
            TesoreriaCrownCajeroListadoColumnas::catalogoActivo(),
            fn (Request $req) => $this->filtrosCajeros($req, (int) $jornada->id),
            [TesoreriaCrownCajeroListadoFiltros::class, 'paraQueryString'],
        );
    }

    public function guardarEtiquetasCajeros(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');
        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));
        $etiquetas = $request->input('etiquetas', []);
        ListadoColumnaEtiquetaSupport::guardar(
            TesoreriaCrownCajeroListadoColumnas::RECURSO,
            is_array($etiquetas) ? $etiquetas : [],
            array_keys(TesoreriaCrownCajeroListadoColumnas::catalogoActivo())
        );

        return redirect()->route('ver_tesoreria_crown_jornada', [
            'id' => $jornada->id,
            'panel' => 'cajeros',
        ])->with('mensaje', 'Etiquetas actualizadas.');
    }

    /**
     * @return array<string, mixed>|\Illuminate\Http\RedirectResponse
     */
    private function workbench(Request $request, int $salaId): array|\Illuminate\Http\RedirectResponse
    {
        return TesoreriaCrownWorkbenchSupport::preparar(
            $request,
            TesoreriaCrownJornadaListadoColumnas::RECURSO,
            'tesoreria_crown_jornada',
            TesoreriaCrownJornadaListadoColumnas::catalogoActivo(),
            fn (Request $req) => $this->filtrosDe($req, $salaId),
            [TesoreriaCrownJornadaListadoFiltros::class, 'camposOrdenables'],
            [TesoreriaCrownJornadaListadoFiltros::class, 'camposQbe'],
            [TesoreriaCrownJornadaListadoFiltros::class, 'normalizarOperador'],
            [TesoreriaCrownJornadaListadoFiltros::class, 'paraQueryString'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>|\Illuminate\Http\RedirectResponse
     */
    private function workbenchCajeros(Request $request, int $jornadaId): array|\Illuminate\Http\RedirectResponse
    {
        return TesoreriaCrownWorkbenchSupport::preparar(
            $request,
            TesoreriaCrownCajeroListadoColumnas::RECURSO,
            'ver_tesoreria_crown_jornada',
            TesoreriaCrownCajeroListadoColumnas::catalogoActivo(),
            fn (Request $req) => $this->filtrosCajeros($req, $jornadaId),
            [TesoreriaCrownCajeroListadoFiltros::class, 'camposOrdenables'],
            [TesoreriaCrownCajeroListadoFiltros::class, 'camposQbe'],
            [TesoreriaCrownCajeroListadoFiltros::class, 'normalizarOperador'],
            [TesoreriaCrownCajeroListadoFiltros::class, 'paraQueryString'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function filtrosCajeros(Request $request, int $jornadaId): array
    {
        return TesoreriaCrownCajeroListadoFiltros::resolverDesdeRequest($request, $jornadaId);
    }

    /**
     * Panel bóveda dentro del escritorio (misma grilla que el menú externo).
     *
     * @return array<string, mixed>|\Illuminate\Http\RedirectResponse
     */
    private function armarPanelBoveda(Request $request, TesoreriaCrownJornada $jornada, $sala): array|\Illuminate\Http\RedirectResponse
    {
        $lugares = TesoreriaCrownBovedaSupport::lugares((int) $sala->id);
        $depositoId = (int) $request->input('deposito_id', 0);
        $lugar = $lugares->firstWhere('id', $depositoId) ?? $lugares->first(
            fn ($fila) => (string) ($fila->tipoDeposito->codigo ?? '') === 'BOVEDA'
        ) ?? $lugares->first();

        $armado = [];
        $movimientos = collect();
        $saldo = [];
        if ($lugar) {
            $armado = TesoreriaCrownWorkbenchSupport::preparar(
                $request,
                TesoreriaCrownBovedaListadoColumnas::RECURSO,
                'ver_tesoreria_crown_jornada',
                TesoreriaCrownBovedaListadoColumnas::catalogoActivo(),
                fn (Request $req) => TesoreriaCrownBovedaListadoFiltros::resolverDesdeRequest(
                    $req,
                    (int) $sala->id,
                    (int) $jornada->id,
                    (int) $lugar->id
                ),
                [TesoreriaCrownBovedaListadoFiltros::class, 'camposOrdenables'],
                [TesoreriaCrownBovedaListadoFiltros::class, 'camposQbe'],
                [TesoreriaCrownBovedaListadoFiltros::class, 'normalizarOperador'],
                function (array $filtros) use ($jornada): array {
                    $params = TesoreriaCrownBovedaListadoFiltros::paraQueryString($filtros);
                    unset($params['sala_id'], $params['jornada_id']);
                    $params['id'] = (int) $jornada->id;
                    $params['panel'] = 'boveda';

                    return $params;
                },
            );
            if ($armado instanceof \Illuminate\Http\RedirectResponse) {
                return $armado;
            }
            $movimientos = TesoreriaCrownBovedaListadoFiltros::consulta(
                (int) $jornada->id,
                (int) $lugar->id,
                $armado['filtros']
            )->get();
            $fecha = $jornada->fecha?->format('Y-m-d');
            if ($fecha) {
                $saldo = TesoreriaCrownBovedaSupport::saldoAgrupado(
                    (int) $sala->id,
                    TesoreriaCrownBovedaSupport::saldoCantidades((int) $lugar->id, $fecha)
                );
            }
        }

        $totalesMonedas = ['ARS' => 0.0, 'USD' => 0.0, 'EUR' => 0.0];
        foreach ($movimientos as $mov) {
            foreach (TesoreriaCrownBovedaListadoColumnas::montosPorMoneda($mov) as $codigo => $monto) {
                $totalesMonedas[$codigo] = round($totalesMonedas[$codigo] + $monto, 2);
            }
        }

        return array_merge($armado, [
            'lugares' => $lugares,
            'lugar' => $lugar,
            'saldo' => $saldo,
            'movimientos' => $movimientos,
            'totalesMonedas' => $totalesMonedas,
            'tieneCriterios' => $armado !== []
                ? TesoreriaCrownBovedaListadoFiltros::tieneCriteriosAplicados($armado['filtros'])
                : false,
        ]);
    }

    private function filtrosDe(Request $request, int $salaId): array
    {
        $filtros = TesoreriaCrownJornadaListadoFiltros::resolverDesdeRequest($request);
        $filtros['sala_id'] = $salaId;

        return $filtros;
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $salas = TesoreriaCrownSalaSupport::salas();
        $sala = TesoreriaCrownSalaSupport::pedida($request, $salas);
        $filtros = TesoreriaCrownJornadaListadoFiltros::resolverDesdeRequest($request, $busqueda);
        $filtros['sala_id'] = (int) ($sala->id ?? 0);
        $coleccion = $this->consulta($filtros)->get();
        foreach ($coleccion as $jornada) {
            $jornada->nombreempresa = $jornada->empresa->nombre ?? '';
        }

        $armado = [
            'titulo' => 'Jornadas de tesorería',
            'subtitulo' => $this->subtitulo($filtros, $sala),
            'archivo' => 'jornadas_tesoreria_crown',
            'titulo_corto' => 'Jornadas tesorería',
            'columnas' => [
                ['label' => 'Fecha', 'ancho' => 14, 'texto' => true],
                ['label' => 'Estado', 'ancho' => 14],
                ['label' => 'Asignaciones', 'ancho' => 16],
                ['label' => 'Movimientos', 'ancho' => 16],
                ['label' => 'Cajeros', 'ancho' => 60, 'wrap' => true],
            ],
            'filas' => $coleccion->map(function (TesoreriaCrownJornada $jornada) {
                return [
                    $jornada->fecha->format('d/m/Y'),
                    $jornada->estaAbierta() ? 'Abierta' : 'Cerrada',
                    (int) $jornada->asignaciones_count,
                    (int) $jornada->comprobantes_count,
                    $this->nombresCajeros($jornada),
                ];
            })->all(),
            'coleccion' => $coleccion,
        ];

        $respuesta = TesoreriaCrownListadoDocumento::responder((string) $formato, $armado);
        if ($respuesta) {
            return $respuesta;
        }

        return redirect()->route(
            'tesoreria_crown_jornada',
            TesoreriaCrownJornadaListadoFiltros::paraQueryString($filtros)
        );
    }

    public function listarCajeros(Request $request, $formato = null)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');

        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));
        if ($formato === null || $formato === '') {
            return redirect()->route('ver_tesoreria_crown_jornada', $jornada->id);
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = TesoreriaCrownCajeroListadoFiltros::resolverDesdeRequest($request, (int) $jornada->id);
        $filas = TesoreriaCrownCajeroListadoFiltros::consulta((int) $jornada->id, $filtros)->get();
        $claves = $this->columnasExport($request, TesoreriaCrownCajeroListadoColumnas::COLUMNAS);
        $jornada->loadMissing('empresa');
        $nombreEmpresa = (string) ($jornada->empresa->nombre ?? '');
        foreach ($filas as $fila) {
            $fila->nombreempresa = $nombreEmpresa;
        }
        $columnas = [];
        foreach ($claves as $clave) {
            $columnas[] = [
                'label' => TesoreriaCrownCajeroListadoColumnas::COLUMNAS[$clave]['label'],
                'ancho' => 18,
                'wrap' => in_array($clave, ['caja', 'cajero'], true),
            ];
        }

        return $this->documentoListado((string) $formato, [
            'titulo' => 'Cajeros '.$jornada->fecha->format('d/m/Y'),
            'subtitulo' => 'Jornada '.$jornada->fecha->format('d/m/Y'),
            'archivo' => 'cajeros_tesoreria_'.$jornada->fecha->format('Ymd'),
            'titulo_corto' => 'Cajeros',
            'columnas' => $columnas,
            'filas' => $filas->map(function (TesoreriaCrownAsignacion $fila) use ($claves) {
                $celda = [];
                foreach ($claves as $clave) {
                    $celda[] = TesoreriaCrownCajeroListadoColumnas::valorCelda($fila, $clave);
                }

                return $celda;
            })->all(),
            'coleccion' => $filas,
        ], 'ver_tesoreria_crown_jornada', ['id' => $jornada->id, 'panel' => 'cajeros']);
    }

    public function listarMesas(Request $request, $formato = null)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-mesa');

        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));
        if ($formato === null || $formato === '') {
            return redirect()->route('ver_tesoreria_crown_jornada', ['id' => $jornada->id, 'panel' => 'mesas']);
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $tablero = TesoreriaCrownMesaSupport::tablero($jornada);
        $jornada->loadMissing('empresa');
        $estado = [
            'juego' => 'En juego',
            'final' => 'Con estado final',
            'borrador' => 'Borrador',
            'vacia' => 'Sin movimiento',
        ];
        $filas = [];
        foreach ($tablero['mesas'] as $fila) {
            $filas[] = [
                (string) $fila['mesa']->codigo,
                (string) $fila['mesa']->nombre,
                $fila['banca'] ? trim($fila['banca']->codigo.' '.$fila['banca']->nombre) : '',
                $estado[$fila['estado']] ?? $fila['estado'],
                (int) $fila['borradores'],
                $fila['drop'] ? 'Sí' : '',
            ];
        }

        return $this->documentoListado((string) $formato, [
            'titulo' => 'Mesas '.$jornada->fecha->format('d/m/Y'),
            'subtitulo' => 'Jornada '.$jornada->fecha->format('d/m/Y'),
            'archivo' => 'mesas_tesoreria_'.$jornada->fecha->format('Ymd'),
            'titulo_corto' => 'Mesas',
            'columnas' => [
                ['label' => 'Mesa', 'ancho' => 12, 'texto' => true],
                ['label' => 'Nombre', 'ancho' => 28, 'wrap' => true],
                ['label' => 'Banca', 'ancho' => 24, 'wrap' => true],
                ['label' => 'Estado', 'ancho' => 18],
                ['label' => 'Borradores', 'ancho' => 14],
                ['label' => 'Drop', 'ancho' => 10],
            ],
            'filas' => $filas,
            'coleccion' => collect([(object) ['nombreempresa' => (string) ($jornada->empresa->nombre ?? '')]]),
        ], 'ver_tesoreria_crown_jornada', ['id' => $jornada->id, 'panel' => 'mesas']);
    }

    public function fillCredit(int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-mesa');

        $jornada = $this->jornadaEnAlcance($id);
        $jornada->loadMissing(['empresa', 'sala']);
        $informe = TesoreriaCrownMesaFillCreditSupport::generar($jornada);
        $subtitulo = TesoreriaCrownMesaFillCreditSupport::subtitulo($informe);
        $filtrosQuery = ['id' => $jornada->id];

        return view('caja.tesoreria_crown.mesa.fill_credit', [
            'jornada' => $jornada,
            'informe' => $informe,
            'titulo' => 'Control FILL / CREDIT',
            'subtitulo' => $subtitulo,
            'filtrosQuery' => $filtrosQuery,
        ]);
    }

    public function listarFillCredit(Request $request, $formato = null)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-mesa');

        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));
        if ($formato === null || $formato === '') {
            return redirect()->route('fill_credit_tesoreria_crown_jornada', ['id' => $jornada->id]);
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $jornada->loadMissing(['empresa', 'sala']);
        $informe = TesoreriaCrownMesaFillCreditSupport::generar($jornada);
        $titulo = 'Control FILL / CREDIT';
        $subtitulo = TesoreriaCrownMesaFillCreditSupport::subtitulo($informe);
        $archivo = 'fill_credit_mesas_'.$jornada->fecha->format('Ymd');

        switch (strtoupper((string) $formato)) {
            case 'PDF':
                $html = view('caja.tesoreria_crown.mesa.fill_credit.listado', [
                    'titulo' => $titulo,
                    'subtitulo' => $subtitulo,
                    'informe' => $informe,
                    'jornada' => $jornada,
                ])->render();
                $ruta = storage_path('pdf/listados/'.$archivo.'_'.date('His').'.pdf');
                DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
                    'titulo_corto' => 'FILL/CREDIT',
                ]);

                return response()->download($ruta);

            case 'EXCEL':
                return (new TesoreriaCrownMesaFillCreditExport(
                    $informe,
                    $titulo,
                    $subtitulo
                ))->download($archivo.'.xlsx');

            case 'CSV':
                return (new TesoreriaCrownMesaFillCreditExport(
                    $informe,
                    $titulo,
                    $subtitulo
                ))->download($archivo.'.csv', ExcelFormat::CSV);
        }

        return redirect()->route('fill_credit_tesoreria_crown_jornada', ['id' => $jornada->id]);
    }

    public function listarSlots(Request $request, $formato = null)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-slot');

        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));
        if ($formato === null || $formato === '') {
            return redirect()->route('ver_tesoreria_crown_jornada', ['id' => $jornada->id, 'panel' => 'slots']);
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $jornada->loadMissing('empresa');
        $filas = [];
        foreach (TesoreriaCrownSlotSupport::delDia($jornada) as $fila) {
            $filas[] = [
                TesoreriaCrownNumeradorSupport::visible($fila->numero),
                (string) $fila->maquina,
                (string) $fila->maquina_nombre,
                TesoreriaCrownSlot::tipo($fila->tipo),
                TesoreriaCrownSlot::estado($fila->estado),
                (string) $fila->hora,
                (float) $fila->total,
            ];
        }

        return $this->documentoListado((string) $formato, [
            'titulo' => 'Slots '.$jornada->fecha->format('d/m/Y'),
            'subtitulo' => 'Jornada '.$jornada->fecha->format('d/m/Y'),
            'archivo' => 'slots_tesoreria_'.$jornada->fecha->format('Ymd'),
            'titulo_corto' => 'Slots',
            'columnas' => [
                ['label' => 'Número', 'ancho' => 14, 'texto' => true],
                ['label' => 'Máquina', 'ancho' => 14, 'texto' => true],
                ['label' => 'Nombre', 'ancho' => 28, 'wrap' => true],
                ['label' => 'Tipo', 'ancho' => 16],
                ['label' => 'Estado', 'ancho' => 14],
                ['label' => 'Hora', 'ancho' => 12],
                ['label' => 'Total', 'ancho' => 16, 'numero' => true],
            ],
            'filas' => $filas,
            'coleccion' => collect([(object) ['nombreempresa' => (string) ($jornada->empresa->nombre ?? '')]]),
        ], 'ver_tesoreria_crown_jornada', ['id' => $jornada->id, 'panel' => 'slots']);
    }

    public function listarBingo(Request $request, $formato = null)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-bingo');

        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));

        return redirect()->route('tesoreria_crown_bingo', [
            'sala_id' => $jornada->sala_id,
            'formato' => $formato,
        ]);
    }

    public function guardarBingo(Request $request, int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        $jornada = $this->jornadaEnAlcance($id);

        return redirect()->route('tesoreria_crown_bingo', ['sala_id' => $jornada->sala_id]);
    }

    public function eliminarBingo(int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        $jornada = $this->jornadaEnAlcance($id);

        return redirect()->route('tesoreria_crown_bingo', ['sala_id' => $jornada->sala_id]);
    }

    public function listarPoderPublico(Request $request, $formato = null)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-poder-publico');

        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));
        if ($formato === null || $formato === '') {
            return redirect()->route('ver_tesoreria_crown_jornada', ['id' => $jornada->id, 'panel' => 'poder']);
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $jornada->loadMissing('empresa');
        $armado = $this->poderDelDia($request, $jornada);
        $filas = [];
        foreach ($armado['filas'] as $fila) {
            $filas[] = [
                $fila['serie'],
                $fila['descripcion'],
                (float) $fila['valor'],
                (int) $fila['reserva'],
                (int) $fila['otros'],
                (int) $fila['inicial'],
                (int) $fila['final'],
                (int) $fila['habilitacion'],
                (int) $fila['pp_diario'],
                (int) $fila['poder'],
                (int) $fila['mesas'],
                (int) $fila['total'],
            ];
        }
        $filas[] = ['', 'Día que entra al anexo', (float) $armado['diario'], '', '', '', '', '', '', '', '', ''];
        $filas[] = ['', 'Mes', (float) $armado['mes'], '', '', '', '', '', '', '', '', ''];
        $filas[] = ['', 'Acumulado', (float) $armado['acumulado'], '', '', '', '', '', '', '', '', ''];

        return $this->documentoListado((string) $formato, [
            'titulo' => 'Poder del público '.$jornada->fecha->format('d/m/Y'),
            'subtitulo' => 'Día '.$armado['diario'].' · mes '.$armado['mes'].' · acumulado '.$armado['acumulado'],
            'archivo' => 'poder_publico_'.$jornada->fecha->format('Ymd'),
            'titulo_corto' => 'Poder público',
            'columnas' => [
                ['label' => 'Serie', 'ancho' => 10, 'texto' => true],
                ['label' => 'Descripción', 'ancho' => 28, 'wrap' => true],
                ['label' => 'Valor', 'ancho' => 14, 'numero' => true],
                ['label' => 'Reserva', 'ancho' => 12, 'numero' => true],
                ['label' => 'Otros ing.', 'ancho' => 12, 'numero' => true],
                ['label' => 'Conv. inicial', 'ancho' => 14, 'numero' => true],
                ['label' => 'Conv. final', 'ancho' => 14, 'numero' => true],
                ['label' => 'Habilitación', 'ancho' => 14, 'numero' => true],
                ['label' => 'P.P. diario', 'ancho' => 12, 'numero' => true],
                ['label' => 'Poder público', 'ancho' => 14, 'numero' => true],
                ['label' => 'Mesas', 'ancho' => 12, 'numero' => true],
                ['label' => 'Total', 'ancho' => 12, 'numero' => true],
            ],
            'filas' => $filas,
            'coleccion' => collect([(object) ['nombreempresa' => (string) ($jornada->empresa->nombre ?? '')]]),
        ], 'ver_tesoreria_crown_jornada', ['id' => $jornada->id, 'panel' => 'poder']);
    }

    public function listarAnexo1(Request $request, $formato = null)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-anexo');

        $variante = $this->anexoVariante($request);
        $desdeMenuRango = (string) $request->input('origen') === 'menu'
            && TesoreriaCrownAnexoRangoSupport::tieneRangoEnRequest($request);

        if ($desdeMenuRango) {
            return $this->listarAnexo1PorRangoMenu($request, $formato, $variante);
        }

        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));
        if ($formato === null || $formato === '') {
            return redirect()->route('ver_tesoreria_crown_jornada', [
                'id' => $jornada->id,
                'panel' => 'anexo',
                'formato_anexo' => $variante,
            ]);
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $jornada->loadMissing('empresa');
        $armado = $this->anexoDelDia($request, $jornada, $variante);
        $filas = TesoreriaCrownAnexoListadoFilasSupport::anexo1($armado, $variante);
        $columnas = TesoreriaCrownAnexoListadoFilasSupport::columnasAnexo1($variante);
        $subtituloExtra = $variante === 'nuevo' ? 'Formato tesorería ENTRO / SALIO' : 'Formato l-anexo1.c';

        return $this->documentoListado((string) $formato, [
            'titulo' => 'Anexo I '.$jornada->fecha->format('d/m/Y'),
            'subtitulo' => ($armado['cerrado']
                ? 'Detalle grabado en Anita'
                : 'Líneas calculadas de efectivo, bóveda y poder público')
                .' · '.$subtituloExtra,
            'archivo' => 'anexo1_'.$variante.'_'.$jornada->fecha->format('Ymd'),
            'titulo_corto' => 'Anexo I',
            'columnas' => $columnas,
            'filas' => $filas,
            'coleccion' => collect([(object) ['nombreempresa' => (string) ($jornada->empresa->nombre ?? '')]]),
        ], 'ver_tesoreria_crown_jornada', [
            'id' => $jornada->id,
            'panel' => 'anexo',
            'formato_anexo' => $variante,
        ]);
    }

    /**
     * Export Anexo I por rango: solo menú Anexos (origen=menu). El escritorio sigue con un día.
     */
    private function listarAnexo1PorRangoMenu(Request $request, $formato, string $variante)
    {
        $fechas = TesoreriaCrownAnexoRangoSupport::resolverFechas($request);
        $sala = TesoreriaCrownSalaSupport::pedida($request, TesoreriaCrownSalaSupport::salas());
        $volver = TesoreriaCrownAnexoRangoSupport::paraQueryString(
            $sala ? (int) $sala->id : null,
            $fechas['fecha_desde'],
            $fechas['fecha_hasta'],
            [
                'panel' => 'anexo',
                'formato_anexo' => $variante,
                'consultar' => 1,
            ]
        );

        if ($formato === null || $formato === '' || $sala === null || $fechas['fecha_desde'] === null || $fechas['fecha_hasta'] === null) {
            return redirect()->route('tesoreria_crown_anexo1', $volver);
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $jornadas = TesoreriaCrownAnexoRangoSupport::jornadasEnRango(
            (int) $sala->id,
            $fechas['fecha_desde'],
            $fechas['fecha_hasta']
        );
        if ($jornadas->isEmpty()) {
            return redirect()->route('tesoreria_crown_anexo1', $volver)
                ->with('mensaje-error', 'No hay jornadas en el rango para exportar el Anexo I.');
        }

        $filas = [];
        $varios = $jornadas->count() > 1;
        foreach ($jornadas as $jornada) {
            if ($varios) {
                $filas[] = TesoreriaCrownAnexoListadoFilasSupport::corteDiaAnexo1(
                    '—— '.$jornada->fecha->format('d/m/Y').' ——',
                    $variante
                );
            }
            $armado = $this->anexoDelDia($request, $jornada, $variante);
            foreach (TesoreriaCrownAnexoListadoFilasSupport::anexo1($armado, $variante) as $fila) {
                $filas[] = $fila;
            }
            if ($varios) {
                $filas[] = TesoreriaCrownAnexoListadoFilasSupport::corteDiaAnexo1('', $variante);
            }
        }

        $primera = $jornadas->first();
        $ultima = $jornadas->last();
        $subtituloExtra = $variante === 'nuevo' ? 'Formato tesorería ENTRO / SALIO' : 'Formato l-anexo1.c';
        $archivo = $varios
            ? 'anexo1_'.$variante.'_'.$primera->fecha->format('Ymd').'_'.$ultima->fecha->format('Ymd')
            : 'anexo1_'.$variante.'_'.$primera->fecha->format('Ymd');

        return $this->documentoListado((string) $formato, [
            'titulo' => $varios
                ? 'Anexo I '.$primera->fecha->format('d/m/Y').' al '.$ultima->fecha->format('d/m/Y')
                : 'Anexo I '.$primera->fecha->format('d/m/Y'),
            'subtitulo' => TesoreriaCrownAnexoRangoSupport::subtituloRango(
                $fechas['fecha_desde'],
                $fechas['fecha_hasta'],
                $jornadas->count()
            ).' · '.$subtituloExtra,
            'archivo' => $archivo,
            'titulo_corto' => 'Anexo I',
            'columnas' => TesoreriaCrownAnexoListadoFilasSupport::columnasAnexo1($variante),
            'filas' => $filas,
            'coleccion' => collect([(object) ['nombreempresa' => (string) ($primera->empresa->nombre ?? '')]]),
        ], 'tesoreria_crown_anexo1', $volver);
    }

    public function ver(Request $request, int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');

        $jornada = $this->jornadaEnAlcance($id);
        // Listados Crown siempre on-line: limpia restos de snapshot en sesión.
        $this->olvidarSnapshotsListadoSesion();
        $salas = TesoreriaCrownSalaSupport::salas();
        $sala = TesoreriaCrownSalaSupport::exigida((int) $jornada->sala_id);
        $puedeMesas = can('listar-tesoreria-crown-mesa', false);
        $puedeBoveda = can('listar-tesoreria-crown-boveda', false);
        $puedeSlots = can('listar-tesoreria-crown-slot', false);
        $puedePoder = can('listar-tesoreria-crown-poder-publico', false);
        $puedeAnexo = can('listar-tesoreria-crown-anexo', false);
        $puedeKardex = can('listar-tesoreria-crown-kardex-valores', false);
        $panel = (string) $request->query('panel', 'cajeros');
        $panelesAnexo = ['anexo', 'anexo2', 'rescajero', 'anexo3', 'anexo7', 'anexo8'];
        // Bingo y resultado online viven en su propio módulo; no se abren desde la jornada.
        if ($panel === 'bingo') {
            return redirect()->route('tesoreria_crown_bingo', ['sala_id' => $jornada->sala_id]);
        }
        if (! in_array($panel, array_merge(['cajeros', 'mesas', 'boveda', 'slots', 'poder'], $panelesAnexo), true)) {
            $panel = 'cajeros';
        }
        $mesaCodigo = strtoupper(trim((string) $request->query('mesa', '')));
        if ($mesaCodigo !== '' && ctype_digit($mesaCodigo)) {
            $mesaCodigo = 'M'.$mesaCodigo;
        }
        if ($puedeMesas && $mesaCodigo !== '') {
            $panel = 'mesas';
        }
        if (($panel === 'mesas' && ! $puedeMesas) || ($panel === 'boveda' && ! $puedeBoveda) || ($panel === 'slots' && ! $puedeSlots) || ($panel === 'poder' && ! $puedePoder) || (in_array($panel, $panelesAnexo, true) && ! $puedeAnexo)) {
            $panel = 'cajeros';
        }
        // Tablero completo solo en panel mesas: al abrir anexos no hace falta.
        $tableroMesas = ($puedeMesas && $panel === 'mesas')
            ? TesoreriaCrownMesaSupport::tablero($jornada)
            : ['mesas' => [], 'movimientos' => collect()];
        $mesaFila = null;
        if ($puedeMesas && $mesaCodigo !== '' && $panel === 'mesas') {
            $mesaFila = collect($tableroMesas['mesas'])->first(
                fn (array $fila) => strtoupper((string) $fila['mesa']->codigo) === $mesaCodigo
            );
        }
        $poderPublico = null;
        $poderError = null;
        if ($panel === 'poder') {
            try {
                $poderPublico = $this->poderDelDia($request, $jornada);
            } catch (\RuntimeException $e) {
                $poderError = $e->getMessage();
            }
        }
        $anexo = null;
        $anexoError = null;
        $anexoVariante = $this->anexoVariante($request);
        $anexo2 = $rescajero = $anexo3 = $anexo7 = $anexo8 = null;
        $anexo2Error = $rescajeroError = $anexo3Error = $anexo7Error = $anexo8Error = null;
        if ($panel === 'anexo') {
            try {
                $anexo = $this->anexoDelDia($request, $jornada, $anexoVariante);
            } catch (\RuntimeException $e) {
                $anexoError = $e->getMessage();
            }
        } elseif ($panel === 'anexo2') {
            try {
                $grupoAnexo2 = TesoreriaCrownAnexo2Calculo::resolverGrupoPermitido($request->query('grupo_anexo2'));
                if ($grupoAnexo2 === null) {
                    $anexo2Error = 'No tenés permiso para ningún grupo del anexo II (mesas, máquinas, gastronomía o todo). Pedile a Sistemas que lo tilde en el rol.';
                } else {
                    $anexo2 = TesoreriaCrownAnexo2Calculo::deJornada($jornada, $grupoAnexo2);
                }
            } catch (\RuntimeException $e) {
                $anexo2Error = $e->getMessage();
            }
        } elseif ($panel === 'rescajero') {
            try {
                $rescajero = TesoreriaCrownResumenCajeroCalculo::deJornada($jornada);
            } catch (\RuntimeException $e) {
                $rescajeroError = $e->getMessage();
            }
        } elseif ($panel === 'anexo3') {
            try {
                $anexo3 = TesoreriaCrownResumenCajeroCalculo::deJornada($jornada);
            } catch (\RuntimeException $e) {
                $anexo3Error = $e->getMessage();
            }
        } elseif ($panel === 'anexo7') {
            try {
                $anexo7 = TesoreriaCrownAnexo7Calculo::deJornada($jornada);
            } catch (\RuntimeException $e) {
                $anexo7Error = $e->getMessage();
            }
        } elseif ($panel === 'anexo8') {
            try {
                $anexo8 = TesoreriaCrownAnexo8Calculo::deJornada($jornada);
            } catch (\RuntimeException $e) {
                $anexo8Error = $e->getMessage();
            }
        }
        $armadoCajeros = null;
        $armadoBoveda = [];
        $asignaciones = collect();
        $asignacionesTodas = TesoreriaCrownDiaCajeroSupport::filasDeJornada($jornada);
        if ($panel === 'cajeros') {
            $armadoCajeros = $this->workbenchCajeros($request, (int) $jornada->id);
            if ($armadoCajeros instanceof \Illuminate\Http\RedirectResponse) {
                return $armadoCajeros;
            }
            $asignaciones = $asignacionesTodas;
            $busqueda = trim((string) ($armadoCajeros['filtros']['valor'] ?? ''));
            if ($busqueda !== '') {
                $needle = mb_strtolower($busqueda);
                $asignaciones = $asignacionesTodas->filter(function ($fila) use ($needle) {
                    $hay = mb_strtolower(trim(
                        ($fila->cajero->codigo ?? '').' '.($fila->cajero->nombre ?? '').' '.($fila->tipo_tarea ?? '')
                    ));

                    return str_contains($hay, $needle);
                })->values();
            }
        }
        if ($panel === 'boveda') {
            $armadoBoveda = $this->armarPanelBoveda($request, $jornada, $sala);
            if ($armadoBoveda instanceof \Illuminate\Http\RedirectResponse) {
                return $armadoBoveda;
            }
        }
        $fecha = $jornada->fecha->format('Y-m-d');
        $stock = $mesaFila
            ? TesoreriaCrownMesaSupport::stock((int) $mesaFila['mesa']->id, (int) $sala->id, $fecha)
            : null;

        $navAsignaciones = $asignacionesTodas->count();
        $navMesas = $puedeMesas
            ? ($panel === 'mesas'
                ? count($tableroMesas['mesas'])
                : TesoreriaCrownMesaSupport::mesas((int) $jornada->sala_id)->count())
            : 0;
        $navBorradoresMesa = $puedeMesas
            ? ($panel === 'mesas'
                ? collect($tableroMesas['movimientos'])->where('estado', TesoreriaCrownMesa::BORRADOR)->count()
                : TesoreriaCrownMesa::query()
                    ->where('jornada_id', $jornada->id)
                    ->where('estado', TesoreriaCrownMesa::BORRADOR)
                    ->count())
            : 0;
        $navBoveda = $puedeBoveda
            ? TesoreriaCrownBoveda::query()
                ->where('jornada_id', $jornada->id)
                ->where('estado', '<>', TesoreriaCrownBoveda::ANULADO)
                ->count()
            : 0;

        return view('caja.tesoreria_crown.jornada.dia', array_merge($armadoCajeros ?? [], $armadoBoveda, [
            'salas' => $salas,
            'sala' => $sala,
            'jornada' => $jornada,
            'asignaciones' => $asignaciones,
            'asignacionesTodas' => $asignacionesTodas,
            'tieneCriterios' => $panel === 'boveda'
                ? (bool) ($armadoBoveda['tieneCriterios'] ?? false)
                : (is_array($armadoCajeros)
                    ? TesoreriaCrownCajeroListadoFiltros::tieneCriteriosAplicados($armadoCajeros['filtros'])
                    : false),
            'recientes' => TesoreriaCrownJornada::query()
                ->where('sala_id', $sala->id)
                ->orderByDesc('fecha')
                ->limit(15)
                ->get(),
            'tareas' => TesoreriaCrownAsignacionCatalogo::TAREAS,
            'turnos' => TesoreriaCrownAsignacionCatalogo::TURNOS,
            'cajerosActivos' => CajeroCrown::query()
                ->where('sala_id', $sala->id)
                ->where('activo', true)
                ->orderBy('codigo')
                ->get(['id', 'codigo', 'nombre', 'tipo_tarea', 'permite_rendir_sin_habilitacion']),
            'abierta' => TesoreriaCrownJornada::query()
                ->where('sala_id', $sala->id)
                ->where('estado', TesoreriaCrownJornada::ABIERTA)
                ->first(),
            'proximaFechaJornada' => TesoreriaCrownJornadaConsultaSupport::proximaFechaDisponible((int) $sala->id),
            'ultimaFechaJornada' => TesoreriaCrownJornadaConsultaSupport::ultimaFechaSala((int) $sala->id),
            'puedeSaltoJornada' => can('abrir-tesoreria-crown-jornada-salto', false),
            'boveda' => null,
            'navAsignaciones' => $navAsignaciones,
            'navMesas' => $navMesas,
            'navBorradoresMesa' => $navBorradoresMesa,
            'navBoveda' => $navBoveda,
            'puedeMesas' => $puedeMesas,
            'puedeBoveda' => $puedeBoveda,
            'puedeSlots' => $puedeSlots,
            'puedePoder' => $puedePoder,
            'puedeAnexo' => $puedeAnexo,
            'puedeKardex' => $puedeKardex,
            'poderPublico' => $poderPublico,
            'poderError' => $poderError,
            'anexo' => $anexo,
            'anexoError' => $anexoError,
            'anexoVariante' => $anexoVariante,
            'puedeAnexoContable' => TesoreriaCrownAnexo1FormatoSupport::puedeFormatoContable(),
            'anexo2' => $anexo2,
            'anexo2Error' => $anexo2Error,
            'rescajero' => $rescajero,
            'rescajeroError' => $rescajeroError,
            'anexo3' => $anexo3,
            'anexo3Error' => $anexo3Error,
            'anexo7' => $anexo7,
            'anexo7Error' => $anexo7Error,
            'anexo8' => $anexo8,
            'anexo8Error' => $anexo8Error,
            'clientesFormulario' => \Illuminate\Support\Facades\Schema::hasColumn('tesoreria_crown_jornada', 'clientes')
                ? TesoreriaCrownAnexo1Calculo::clientesParaFormulario($jornada)
                : 0,
            'navSlots' => $puedeSlots
                ? TesoreriaCrownSlot::query()->where('jornada_id', $jornada->id)->count()
                : 0,
            'slots' => $panel === 'slots'
                ? TesoreriaCrownSlotSupport::delDia($jornada, (string) $request->query('q', ''))
                : collect(),
            'slotDetalle' => $panel === 'slots' ? $this->slotDeLaJornada($jornada, (int) $request->query('slot', 0)) : null,
            'resumenSlots' => $panel === 'slots'
                ? TesoreriaCrownSlotSupport::resumen(TesoreriaCrownSlotSupport::delDia($jornada))
                : ['drops' => 0, 'drop_total' => 0, 'recuentos' => 0, 'recuento_total' => 0],
            'panel' => $panel,
            'tableroMesas' => $tableroMesas,
            'mesaFila' => $mesaFila,
            'aperturaMesa' => $stock ? TesoreriaCrownMesaSupport::filas((int) $sala->id, $stock['apertura']) : [],
            'saldoMesa' => $stock ? TesoreriaCrownMesaSupport::filas((int) $sala->id, $stock['saldo']) : [],
            'estadoFinalMesa' => $stock ? TesoreriaCrownMesaSupport::filas((int) $sala->id, $stock['estado_final']) : [],
            'dropMesa' => $stock ? TesoreriaCrownMesaSupport::filas((int) $sala->id, $stock['drop']) : [],
            'dropMesaTotal' => $stock ? (float) ($stock['drop_total'] ?? 0) : 0.0,
            'dropMesaEfectivo' => $stock ? (float) ($stock['drop_efectivo'] ?? 0) : 0.0,
            'dropMesaVoucher' => $stock ? (float) ($stock['drop_voucher'] ?? 0) : 0.0,
            'esAdministrador' => session('rol_nombre') === 'administrador',
            'bloqueosCierre' => $jornada->estaAbierta()
                ? TesoreriaCrownJornadaCierreBloqueoSupport::deJornada($jornada)
                : [],
        ]));
    }

    public function abrir(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('crear-tesoreria-crown-jornada');

        $sala = TesoreriaCrownSalaSupport::exigida((int) $request->input('sala_id'));
        $datos = $request->validate([
            'fecha' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $yaAbierta = TesoreriaCrownJornada::query()
            ->where('sala_id', $sala->id)
            ->where('estado', TesoreriaCrownJornada::ABIERTA)
            ->exists();
        if ($yaAbierta) {
            return back()->with('mensaje-error', 'Esta sala ya tiene una jornada abierta. Cerrala antes de abrir otra.');
        }

        $existe = TesoreriaCrownJornada::query()
            ->where('sala_id', $sala->id)
            ->whereDate('fecha', $datos['fecha'])
            ->exists();
        if ($existe) {
            return back()->with('mensaje-error', 'Esa fecha ya tiene jornada en esta sala.');
        }

        $puedeSalto = can('abrir-tesoreria-crown-jornada-salto', false);
        $errorFecha = TesoreriaCrownJornadaConsultaSupport::validarFechaApertura(
            (int) $sala->id,
            $datos['fecha'],
            $puedeSalto
        );
        if ($errorFecha !== null) {
            return back()->with('mensaje-error', $errorFecha)->withInput();
        }

        $jornada = TesoreriaCrownJornada::query()->create([
            'sala_id' => $sala->id,
            'empresa_id' => $sala->empresa_id,
            'fecha' => $datos['fecha'],
            'estado' => TesoreriaCrownJornada::ABIERTA,
        ]);

        return redirect()->route('ver_tesoreria_crown_jornada', $jornada->id)->with('mensaje', 'Jornada abierta.');
    }

    public function actualizarDatosAnexo(Request $request, int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('editar-tesoreria-crown-jornada');

        $jornada = $this->jornadaEnAlcance($id);
        if (! \Illuminate\Support\Facades\Schema::hasColumn('tesoreria_crown_jornada', 'clientes')) {
            return back()->with('mensaje-error', 'Falta migrar los campos de anexo en la jornada.');
        }
        $datos = $request->validate([
            'clientes' => ['nullable', 'integer', 'min:0', 'max:999999'],
        ]);
        $jornada->clientes = (int) ($datos['clientes'] ?? 0);
        $jornada->save();

        return back()->with('mensaje', 'Datos del anexo guardados.');
    }

    public function cerrar(int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('editar-tesoreria-crown-jornada');

        $jornada = $this->jornadaEnAlcance($id);
        if (! $jornada->estaAbierta()) {
            return back()->with('mensaje-error', 'La jornada ya está cerrada.');
        }
        $bloqueos = TesoreriaCrownJornadaCierreBloqueoSupport::deJornada($jornada);
        if ($bloqueos !== []) {
            $cajas = collect($bloqueos)->pluck('caja')->unique()->implode(', ');

            return back()
                ->with(
                    'mensaje-error',
                    'Quedan '.count($bloqueos).' caja(s) sin cierre que permita cerrar la jornada ('.$cajas.'). Resolvelas en el panel «Resolver para cerrar la jornada».'
                )
                ->with('bloqueos_cierre_jornada', $bloqueos);
        }
        $jornada->estado = TesoreriaCrownJornada::CERRADA;
        $jornada->save();

        return back()->with('mensaje', 'Jornada cerrada.');
    }

    /**
     * Proceso diario: con una firma de auditoría cierra todas las cajas en
     * Auditoría de esta jornada (las que el firmante pueda firmar).
     */
    public function sanearAuditorias(Request $request, int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('editar-tesoreria-crown-movimiento');

        $jornada = $this->jornadaEnAlcance($id);
        if (! $jornada->estaAbierta()) {
            return back()->with('mensaje-error', 'La jornada ya está cerrada.');
        }

        $datos = $request->validate([
            'observacion' => ['nullable', 'string', 'max:500'],
            'firma_usuario' => ['required', 'string'],
            'firma_password' => ['required', 'string'],
        ]);
        $usuario = TesoreriaCrownFirmaSupport::firmante(
            $datos['firma_usuario'],
            $datos['firma_password'],
            fn (Usuario $u) => TesoreriaCrownFirmaSupport::puedeAuditarCaja($u)
        );
        if (is_string($usuario)) {
            return back()->with('mensaje-error', $usuario)->withInput($request->except('firma_password'));
        }

        $resultado = TesoreriaCrownJornadaCierreBloqueoSupport::cerrarAuditoriasDeJornada(
            $jornada,
            $usuario,
            trim((string) ($datos['observacion'] ?? ''))
        );
        TesoreriaCrownAvisoGenerador::alEvento((int) $jornada->id);

        if ($resultado['cerradas'] === [] && $resultado['omitidas'] === []) {
            return back()->with('mensaje-aviso', 'No había cajas en auditoría para cerrar.');
        }

        $mensajes = [];
        if ($resultado['cerradas'] !== []) {
            $mensajes[] = 'Auditorías cerradas: '.implode(', ', $resultado['cerradas']).'.';
        }
        if ($resultado['omitidas'] !== []) {
            $redirect = back()->with('mensaje-error', implode(' ', $resultado['omitidas']));
            if ($mensajes !== []) {
                $redirect = $redirect->with('mensaje', implode(' ', $mensajes));
            }

            return $redirect;
        }

        $restan = TesoreriaCrownJornadaCierreBloqueoSupport::deJornada($jornada->fresh());
        if ($restan === []) {
            $mensajes[] = 'Ya podés cerrar la jornada.';
        }

        return back()->with('mensaje', implode(' ', $mensajes));
    }

    public function eliminar(int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('editar-tesoreria-crown-jornada');

        $jornada = $this->jornadaEnAlcance($id);
        $salaId = (int) $jornada->sala_id;
        if ($jornada->comprobantes()->exists()) {
            return redirect()
                ->route('tesoreria_crown_jornada', ['sala_id' => $salaId])
                ->with('mensaje-error', 'La jornada tiene habilitaciones o rendiciones. No se puede borrar.');
        }

        DB::transaction(function () use ($jornada) {
            EloquentAuditDeleteSupport::each(
                TesoreriaCrownAsignacion::query()->where('jornada_id', $jornada->id)
            );
            $jornada->delete();
        });

        return redirect()
            ->route('tesoreria_crown_jornada', ['sala_id' => $salaId])
            ->with('mensaje', 'Jornada eliminada.');
    }

    public function asignar(Request $request, int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('crear-tesoreria-crown-jornada');

        $jornada = $this->jornadaEnAlcance($id);
        if (! $jornada->estaAbierta()) {
            return back()->with('mensaje-error', 'No se asigna un cajero en una jornada cerrada.');
        }

        $datos = $request->validate([
            'deposito_id' => ['required', 'integer'],
            'cajero_crown_id' => ['required', 'integer'],
            'tipo_tarea' => ['required', Rule::in(array_keys(TesoreriaCrownAsignacionCatalogo::TAREAS))],
            'turno' => ['required', Rule::in(array_keys(TesoreriaCrownAsignacionCatalogo::TURNOS))],
            'permite_rendir_sin_habilitacion' => ['sometimes', 'boolean'],
        ]);

        $deposito = $this->cajaDeSala((int) $datos['deposito_id'], (int) $jornada->sala_id);
        if (! $deposito) {
            return back()->with('mensaje-error', 'La caja no es de esta sala.')->withInput();
        }
        $cajero = CajeroCrown::query()
            ->where('sala_id', $jornada->sala_id)
            ->where('activo', true)
            ->find((int) $datos['cajero_crown_id']);
        if (! $cajero) {
            return back()->with('mensaje-error', 'El cajero no es de esta sala.')->withInput();
        }

        $ocupada = TesoreriaCrownAsignacion::query()
            ->where('jornada_id', $jornada->id)
            ->where('deposito_id', $deposito->id)
            ->where('turno', $datos['turno'])
            ->exists();
        if ($ocupada) {
            return back()->with('mensaje-error', 'Esa caja ya tiene cajero en ese turno.')->withInput();
        }

        TesoreriaCrownAsignacion::query()->create([
            'sala_id' => $jornada->sala_id,
            'jornada_id' => $jornada->id,
            'deposito_id' => $deposito->id,
            'cajero_crown_id' => $cajero->id,
            'tipo_tarea' => $datos['tipo_tarea'],
            'turno' => $datos['turno'],
            'permite_rendir_sin_habilitacion' => $request->boolean('permite_rendir_sin_habilitacion'),
        ]);

        return redirect()->route('ver_tesoreria_crown_jornada', $jornada->id)->with('mensaje', 'Cajero asignado.');
    }

    public function quitar(int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('editar-tesoreria-crown-jornada');

        $asignacion = TesoreriaCrownAsignacion::query()->findOrFail($id);
        $jornada = $this->jornadaEnAlcance((int) $asignacion->jornada_id);
        if (! $jornada->estaAbierta()) {
            return back()->with('mensaje-error', 'No se quita una asignación de una jornada cerrada.');
        }
        if ($asignacion->comprobantes()->exists() || $asignacion->cierres()->exists()) {
            return back()->with('mensaje-error', 'Esta caja ya tiene comprobantes. No se puede quitar.');
        }
        $asignacion->delete();

        return redirect()->route('ver_tesoreria_crown_jornada', $jornada->id)->with('mensaje', 'Asignación quitada.');
    }

    /**
     * Borra habilitaciones, rendiciones, reversas y cierres de una caja.
     * No hay permiso: can() deja pasar a todo administrador, y esta herramienta es solo de ese rol.
     */
    public function vaciar(int $id)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        if (session('rol_nombre') !== 'administrador') {
            abort(403);
        }

        $asignacion = TesoreriaCrownAsignacion::query()->findOrFail($id);
        $jornada = $this->jornadaEnAlcance((int) $asignacion->jornada_id);
        $comprobanteIds = $asignacion->comprobantes()->pluck('id');
        $cierreIds = $asignacion->cierres()->pluck('id');
        if ($comprobanteIds->isEmpty() && $cierreIds->isEmpty()) {
            return back()->with('mensaje-error', 'Esta caja no tiene comprobantes ni cierres.');
        }

        DB::transaction(function () use ($asignacion, $comprobanteIds, $cierreIds) {
            if ($comprobanteIds->isNotEmpty()) {
                TesoreriaCrownBoveda::query()
                    ->whereIn('comprobante_id', $comprobanteIds)
                    ->get()
                    ->each(function (TesoreriaCrownBoveda $movimiento) {
                        $movimiento->comprobante_id = null;
                        $movimiento->save();
                    });
                EloquentAuditDeleteSupport::each(
                    TesoreriaCrownCierreFiscal::query()->whereIn('comprobante_id', $comprobanteIds)
                );
                EloquentAuditDeleteSupport::each(
                    TesoreriaCrownComprobanteLinea::query()->whereIn('comprobante_id', $comprobanteIds)
                );
                EloquentAuditDeleteSupport::each(
                    TesoreriaCrownComprobante::query()
                        ->where('asignacion_id', $asignacion->id)
                        ->whereNotNull('revierte_id')
                );
                EloquentAuditDeleteSupport::each(
                    TesoreriaCrownComprobante::query()->where('asignacion_id', $asignacion->id)
                );
            }
            if ($cierreIds->isNotEmpty()) {
                EloquentAuditDeleteSupport::each(
                    TesoreriaCrownCierreEvento::query()->whereIn('cierre_id', $cierreIds)
                );
                EloquentAuditDeleteSupport::each(
                    TesoreriaCrownCierre::query()->where('asignacion_id', $asignacion->id)
                );
            }
        });

        return redirect()
            ->route('ver_tesoreria_crown_jornada', $jornada->id)
            ->with('mensaje', 'Se borraron los comprobantes y los cierres de la caja. El cajero sigue asignado.');
    }

    public function resolverDeposito(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');

        $sala = TesoreriaCrownSalaSupport::exigida((int) $request->input('sala_id'));
        $codigo = trim((string) $request->input('codigo', ''));
        $deposito = $this->cajasDeSala((int) $sala->id)->where('codigo', $codigo)->first();
        if (! $deposito) {
            return response()->json(['mensaje' => 'No hay una caja con ese código en esta sala.'], 404);
        }

        return response()->json($this->filaDeposito($deposito));
    }

    public function consultaDeposito(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-jornada');

        $sala = TesoreriaCrownSalaSupport::exigida((int) $request->input('sala_id'));
        $texto = trim((string) $request->input('q', ''));
        $query = $this->cajasDeSala((int) $sala->id)->orderBy('codigo');
        if ($texto !== '') {
            $query->where(function ($q) use ($texto) {
                $q->where('codigo', 'like', '%'.$texto.'%')->orWhere('nombre', 'like', '%'.$texto.'%');
            });
        }

        return response()->json([
            'filas' => $query->limit(30)->get()->map(fn (TesoreriaCrownDeposito $deposito) => $this->filaDeposito($deposito))->values(),
        ]);
    }

    public function resolverCajero(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        $this->exigirConsultaCajero();

        $sala = TesoreriaCrownSalaSupport::exigida((int) $request->input('sala_id'));
        $codigo = (int) $request->input('codigo', 0);
        $base = CajeroCrown::query()
            ->where('sala_id', $sala->id)
            ->where('activo', true);
        $cajero = (clone $base)->where('codigo', $codigo)->first();
        if (! $cajero) {
            $porLegajo = (clone $base)->where('legajo', $codigo)->orderBy('codigo')->get();
            if ($porLegajo->count() > 1) {
                return response()->json([
                    'mensaje' => 'Hay varios cajeros con el legajo '.$codigo.'. Elegí el código de cajero.',
                ], 409);
            }
            $cajero = $porLegajo->first();
        }
        if (! $cajero) {
            return response()->json(['mensaje' => 'No hay un cajero activo con ese código en esta sala.'], 404);
        }

        return response()->json($this->filaCajero($cajero));
    }

    public function consultaCajero(Request $request)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        $this->exigirConsultaCajero();

        $sala = TesoreriaCrownSalaSupport::exigida((int) $request->input('sala_id'));
        $texto = trim((string) $request->input('q', ''));
        $query = CajeroCrown::query()
            ->where('sala_id', $sala->id)
            ->where('activo', true)
            ->orderBy('nombre')
            ->orderBy('codigo');
        if ($texto !== '') {
            $query->where(function ($q) use ($texto) {
                $q->where('nombre', 'like', '%'.$texto.'%');
                if (ctype_digit($texto)) {
                    $q->orWhere('codigo', (int) $texto)->orWhere('legajo', (int) $texto);
                }
            });
        }

        $filas = $query->get()->map(fn (CajeroCrown $cajero) => $this->filaCajero($cajero))->values();

        return response()->json([
            'total' => $filas->count(),
            'filas' => $filas,
        ]);
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function consulta(array $filtros)
    {
        $query = TesoreriaCrownJornada::query()
            ->with(['asignaciones.cajero', 'empresa'])
            ->withCount(['asignaciones', 'comprobantes']);
        TesoreriaCrownJornadaListadoFiltros::aplicar($query, $filtros);

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function subtitulo(array $filtros, mixed $sala): string
    {
        $partes = [];
        if ($sala) {
            $partes[] = trim(($sala->codigo ?? '').' '.($sala->nombre ?? ''));
        }
        $desde = trim((string) ($filtros['fecha_desde'] ?? ''));
        $hasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($desde !== '' || $hasta !== '') {
            $partes[] = 'Fecha '.($desde !== '' ? $this->fechaDma($desde) : '…').' a '.($hasta !== '' ? $this->fechaDma($hasta) : '…');
        }
        $estado = trim((string) ($filtros['estado'] ?? ''));
        if ($estado !== '') {
            $partes[] = $estado === TesoreriaCrownJornada::ABIERTA ? 'Abiertas' : 'Cerradas';
        }
        $valor = trim((string) ($filtros['valor'] ?? ''));
        if ($valor !== '') {
            $partes[] = 'Cajero: '.$valor;
        }

        return implode(' · ', array_filter($partes));
    }

    private function fechaDma(string $ymd): string
    {
        $dt = \DateTime::createFromFormat('Y-m-d', $ymd);

        return $dt ? $dt->format('d/m/Y') : $ymd;
    }

    private function nombresCajeros(TesoreriaCrownJornada $jornada): string
    {
        return $jornada->asignaciones
            ->map(fn ($fila) => trim((string) ($fila->cajero->nombre ?? '')))
            ->filter()
            ->unique()
            ->implode(', ');
    }

    private function jornadaPedida(Request $request, int $salaId): ?TesoreriaCrownJornada
    {
        $id = (int) $request->input('jornada_id', 0);
        if ($id > 0) {
            $jornada = TesoreriaCrownJornada::query()->where('sala_id', $salaId)->find($id);
            if (! $jornada) {
                abort(404);
            }

            return $jornada;
        }

        return TesoreriaCrownJornada::query()
            ->where('sala_id', $salaId)
            ->orderByRaw("case when estado = 'abierta' then 0 else 1 end")
            ->orderByDesc('fecha')
            ->first();
    }

    private function jornadaEnAlcance(int $id): TesoreriaCrownJornada
    {
        $jornada = TesoreriaCrownJornada::query()->findOrFail($id);
        TesoreriaCrownSalaSupport::exigida((int) $jornada->sala_id);

        return $jornada;
    }

    private function cajasDeSala(int $salaId)
    {
        $tipoId = TesoreriaCrownTipoDeposito::query()
            ->where('sala_id', $salaId)
            ->where('codigo', 'CAJA')
            ->value('id');

        return TesoreriaCrownDeposito::query()
            ->where('sala_id', $salaId)
            ->where('tipo_deposito_id', (int) $tipoId)
            ->where('activo', true);
    }

    private function cajaDeSala(int $id, int $salaId): ?TesoreriaCrownDeposito
    {
        return $this->cajasDeSala($salaId)->where('id', $id)->first();
    }

    /**
     * @return array{id: int, codigo: string, nombre: string}
     */
    private function filaDeposito(TesoreriaCrownDeposito $deposito): array
    {
        return [
            'id' => (int) $deposito->id,
            'codigo' => (string) $deposito->codigo,
            'nombre' => (string) $deposito->nombre,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function poderDelDia(Request $request, TesoreriaCrownJornada $jornada): array
    {
        $fecha = $jornada->fecha->format('Y-m-d');
        $armado = TesoreriaCrownPoderPublicoCalculo::delDia($fecha, (int) $jornada->sala_id);
        try {
            $persistido = TesoreriaCrownPoderPublicoGenerador::obtenerOGenerar(
                (int) $jornada->sala_id,
                $fecha,
                $request->query('recalcular') === '1'
            );
            $armado['diario'] = (int) round((float) $persistido['ficha_dia']);
            $armado['mes'] = (int) round((float) $persistido['ficha_mes']);
            $armado['acumulado'] = (int) round((float) $persistido['ficha_anio']);
            $armado['slot_dia'] = (float) $persistido['slot_dia'];
            $armado['slot_mes'] = (float) $persistido['slot_mes'];
            $armado['slot_acumulado'] = (float) $persistido['slot_anio'];
            $armado['origen_erp'] = (string) $persistido['origen'];
            foreach ($persistido['avisos'] as $aviso) {
                if (! in_array($aviso, $armado['avisos'], true)) {
                    $armado['avisos'][] = $aviso;
                }
            }
        } catch (Throwable $e) {
            $armado['avisos'][] = 'No se pudo persistir el poder público en el ERP: '.$e->getMessage();
        }

        return $armado;
    }

    private function anexoVariante(Request $request): string
    {
        return TesoreriaCrownAnexo1FormatoSupport::resolver($request->input('formato_anexo'));
    }

    private function anexoDelDia(Request $request, TesoreriaCrownJornada $jornada, ?string $variante = null): array
    {
        $variante = $variante ?? $this->anexoVariante($request);

        return $variante === 'nuevo'
            ? TesoreriaCrownAnexo1NewCalculo::deJornada($jornada)
            : TesoreriaCrownAnexo1Calculo::deJornada($jornada);
    }

    /**
     * Listados Crown on-line: borra restos de snapshot en sesión (anexos, res. cajero, poder).
     */
    private function olvidarSnapshotsListadoSesion(): void
    {
        foreach (array_keys(session()->all()) as $clave) {
            if (! is_string($clave)) {
                continue;
            }
            if (preg_match('/^tc-(anexo|rescajero|poder)/', $clave) === 1) {
                session()->forget($clave);
            }
        }
    }

    private function exigirConsultaCajero(): void
    {
        if (can('listar-tesoreria-crown-jornada', false)
            || can('listar-tesoreria-crown-mesa', false)
            || can('crear-tesoreria-crown-mesa', false)
            || can('crear-tesoreria-crown-movimiento', false)
            || can('listar-tesoreria-crown-movimiento', false)) {
            return;
        }

        can('listar-tesoreria-crown-jornada');
    }

    /**
     * @return array{id: int, codigo: string, legajo: string, nombre: string}
     */
    private function filaCajero(CajeroCrown $cajero): array
    {
        $legajo = (int) ($cajero->legajo ?? 0);

        return [
            'id' => (int) $cajero->id,
            'codigo' => (string) $cajero->codigo,
            'legajo' => $legajo > 0 ? (string) $legajo : '',
            'nombre' => (string) $cajero->nombre,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $catalogo
     * @return list<string>
     */
    private function slotDeLaJornada(TesoreriaCrownJornada $jornada, int $id): ?TesoreriaCrownSlot
    {
        if ($id <= 0) {
            return null;
        }

        return TesoreriaCrownSlot::query()
            ->with(['lineas.valor.tipoValor'])
            ->where('jornada_id', $jornada->id)
            ->whereKey($id)
            ->first();
    }

    private function columnasExport(Request $request, array $catalogo): array
    {
        $pedidas = array_values(array_filter(explode(',', (string) $request->query('columnas', ''))));
        $pedidas = array_values(array_intersect($pedidas, array_keys($catalogo)));
        if ($pedidas !== []) {
            return $pedidas;
        }
        $default = [];
        foreach ($catalogo as $clave => $meta) {
            if (! empty($meta['default'])) {
                $default[] = $clave;
            }
        }

        return $default;
    }

    /**
     * @param  array<string, mixed>  $armado
     * @param  array<string, mixed>  $volver
     */
    private function documentoListado(string $formato, array $armado, string $ruta, array $volver)
    {
        $respuesta = TesoreriaCrownListadoDocumento::responder($formato, $armado);
        if ($respuesta) {
            return $respuesta;
        }

        return redirect()->route($ruta, $volver);
    }
}
