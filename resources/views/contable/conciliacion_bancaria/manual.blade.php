@extends("theme.$theme.layout")
@section('titulo')
    Conciliación manual
@endsection

@section('styles')
<link rel="stylesheet" href="{{ asset('assets/css/conciliacion-bancaria-manual.css') }}?v={{ @filemtime(public_path('assets/css/conciliacion-bancaria-manual.css')) ?: time() }}">
@endsection

@section('scripts')
<meta name="csrf-token" content="{{ csrf_token() }}">
<script>
    window.conciliacionManual = {
        empresaId: {{ (int) $empresa_id }},
        cuentacajaId: {{ (int) $cuentacaja_id }},
        mes: {{ (int) $mes }},
        anio: {{ (int) $anio }},
        tableroUrl: @json(route('conciliacion_bancaria_api_tablero')),
        conciliarUrl: @json(route('conciliacion_bancaria_api_conciliar')),
        desconciliarUrl: @json(route('conciliacion_bancaria_api_desconciliar')),
        sincronizarUrl: @json(route('conciliacion_bancaria_api_sincronizar_dia')),
        guardarModoUrl: @json(route('conciliacion_bancaria_api_guardar_modo')),
        importarExtractoUrl: @json(route('conciliacion_bancaria_api_importar_extracto')),
        cerrarPeriodoUrl: @json(route('conciliacion_bancaria_api_cerrar_periodo')),
        reabrirPeriodoUrl: @json(route('conciliacion_bancaria_api_reabrir_periodo')),
        aprobarPeriodoUrl: @json(route('conciliacion_bancaria_api_aprobar_periodo')),
        adjuntarEvidenciaUrl: @json(route('conciliacion_bancaria_api_adjuntar_evidencia')),
        listarEvidenciaUrl: @json(route('conciliacion_bancaria_api_listar_evidencia')),
        descargarEvidenciaUrl: @json(url('contable/conciliacion-bancaria/api/descargar-evidencia')),
        puedeAprobar: @json(can('aprobar-conciliacion-bancaria', false)),
        exportarUrl: @json(route('conciliacion_bancaria_manual_exportar')),
        manualUrl: @json(route('conciliacion_bancaria_manual')),
        cuentacajaPorCodigoUrl: @json(route('conciliacion_bancaria_api_cuentacaja_por_codigo', ['codigo' => '__CODIGO__'])),
        consultaCuentacajaUrl: @json(route('consulta_cuentacaja')),
        cuentacajaCodigo: @json($cuentacaja->codigo ?? ''),
        cuentacajaNombre: @json($cuentacaja->nombre ?? ''),
        preferencias: @json($modo_prefs ?? []),
        tolerancia: {{ (float) \App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaReglasSupport::toleranciaImporte() }}
    };
</script>
<script src="{{ asset('assets/pages/scripts/contable/conciliacion_bancaria/manual.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/conciliacion_bancaria/manual.js')) ?: time() }}"></script>
@endsection

@section('contenido')
@php
    $prefs = $modo_prefs ?? [];
    $modoActual = $prefs['modo'] ?? 'contaduria';
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info conciliacion-manual-workspace">
            <div class="card-header">
                <h3 class="card-title">
                    Conciliación manual
                    @if ($cuentacaja)
                        — {{ $cuentacaja->codigo }} {{ $cuentacaja->nombre }}
                    @endif
                    ({{ sprintf('%02d/%d', $mes, $anio) }})
                </h3>
                <div class="card-tools d-flex align-items-center" style="gap:8px;">
                    <label class="mb-0 small text-white" for="select-modo-workspace">Modo</label>
                    <select id="select-modo-workspace" class="form-control form-control-sm" style="width:auto;min-width:210px;" title="Se guarda por empresa">
                        @foreach (($modos_opciones ?? []) as $valor => $etiqueta)
                            <option value="{{ $valor }}" @selected($modoActual === $valor)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                    <a href="{{ $volver }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-reply-all"></i> Volver
                    </a>
                </div>
            </div>
            <div class="card-body pb-2">
                <p class="small text-muted mb-2" id="ayuda-modo">{{ $prefs['ayuda'] ?? '' }}</p>

                <div class="cm-toolbar d-flex flex-wrap align-items-end mb-2" style="gap:8px;">
                    <div>
                        <label class="mb-0 small" for="codigo-banco-manual">Banco</label>
                        <div class="d-flex" style="gap:4px;">
                            <input type="text" id="codigo-banco-manual" class="form-control form-control-sm" style="width:88px;"
                                   autocomplete="off" value="{{ $cuentacaja->codigo ?? '' }}" placeholder="Código"
                                   title="Código de la cuenta. Enter cambia el banco. F1 busca.">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-buscar-banco" title="Buscar cuenta (F1)">
                                <i class="fa fa-search"></i>
                            </button>
                            <input type="text" id="nombre-banco-manual" class="form-control form-control-sm" style="width:200px;"
                                   readonly tabindex="-1" value="{{ $cuentacaja->nombre ?? '' }}" title="Cuenta en conciliación">
                        </div>
                    </div>
                    <div>
                        <label class="mb-0 small" for="filtro-fecha">Fecha</label>
                        <input type="date" id="filtro-fecha" class="form-control form-control-sm" style="width:150px;" title="Filtra y permite traer movimientos IB de ese día">
                    </div>
                    <div>
                        <label class="mb-0 small" for="filtro-texto">Texto</label>
                        <input type="text" id="filtro-texto" class="form-control form-control-sm" placeholder="Detalle, tipo, comprobante" style="width:200px;"
                               title="OP, cheque o canje: trae el legajo completo (pago, canje y banco). acp = anulaciones de cheques · aop = anulaciones de transferencias · anula = todas.">
                    </div>
                    <div>
                        <label class="mb-0 small" for="filtro-importe">Importe</label>
                        <input type="text" id="filtro-importe" class="form-control form-control-sm" placeholder="-381225,12" style="width:130px;" title="Acepta 381225,12 o 381225.12. Con un importe escrito se busca en todo el mes, sin importar la fecha.">
                    </div>
                    <div class="form-check mb-1">
                        <input type="checkbox" class="form-check-input" id="solo-pendientes" @checked(($prefs['solo_pendientes_default'] ?? true))>
                        <label class="form-check-label" for="solo-pendientes">Solo pendientes</label>
                    </div>
                    <div class="form-check mb-1">
                        <input type="checkbox" class="form-check-input" id="incluir-anteriores" @checked(($prefs['incluir_anteriores_default'] ?? false))
                               title="En anitaERP muestra también asientos de fechas anteriores a la elegida (útil para cheques)">
                        <label class="form-check-label" for="incluir-anteriores" title="En anitaERP muestra también asientos de fechas anteriores a la elegida (útil para cheques)">Incluir anteriores</label>
                    </div>
                    <button type="button" class="btn btn-sm {{ !empty($prefs['traer_banco_destacado']) ? 'btn-primary' : 'btn-outline-primary' }}" id="btn-traer-banco" title="Consulta Interbanking y persiste movimientos de la fecha">
                        <i class="fa fa-cloud-download-alt"></i> Traer del banco
                    </button>
                    <label class="btn btn-outline-primary btn-sm mb-0" for="input-extracto" title="Excel Contaduría, CSV, OFX, CAMT.053 o MT940">
                        <i class="fa fa-upload"></i> Importar extracto
                    </label>
                    <input type="file" id="input-extracto" class="d-none" accept=".xlsx,.xls,.csv,.txt,.ofx,.qfx,.xml,.sta,.mt940">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-sugerir" title="Sugerir par 1:1 o lote de gastos/acuerdos (S)">Sugerir par</button>
                    <div>
                        <label class="mb-0 small" for="fecha-conciliacion">F. conciliación</label>
                        <input type="date" id="fecha-conciliacion" class="form-control form-control-sm" style="width:150px;"
                               title="Fecha con la que queda marcado el cruce (corta el Excel sin conciliar a esa fecha). Por defecto sigue la Fecha del filtro.">
                    </div>
                    <button type="button" class="btn btn-success btn-sm" id="btn-conciliar" title="Conciliar selección (Enter). Soporta multi-match">Conciliar</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-limpiar-sel" title="Limpiar selección (Esc)">Limpiar</button>
                    <button type="button" class="btn btn-outline-warning btn-sm" id="btn-cerrar-periodo" title="Cierra el período para auditoría">Cerrar período</button>
                    <button type="button" class="btn btn-outline-primary btn-sm d-none" id="btn-aprobar-periodo" title="Aprueba el cierre (workflow Contaduría)">Aprobar</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="btn-reabrir-periodo" title="Reabre el período cerrado">Reabrir</button>
                    <a href="#" class="btn btn-outline-success btn-sm" id="btn-exportar">
                        <i class="fa fa-file-excel"></i> Excel
                    </a>
                    <button type="button" class="btn btn-outline-success btn-sm" id="btn-exportar-sin-conciliar"
                            data-toggle="modal" data-target="#modal-sin-conciliar-hasta"
                            title="Excel de movimientos pendientes a la fecha hasta: f. movimiento ≤ esa fecha y sin marca de conciliación ese día o antes">
                        <i class="fa fa-file-excel"></i> Excel sin conciliar
                    </button>
                    <button type="button" class="btn btn-outline-success btn-sm" id="btn-exportar-sin-conciliar-interbanking"
                            data-toggle="modal" data-target="#modal-sin-conciliar-interbanking-hasta"
                            title="Excel de movimientos del extracto Interbanking pendientes a la fecha hasta">
                        <i class="fa fa-file-excel"></i> Excel sin conciliar Interbanking
                    </button>
                    <button type="button" class="btn btn-outline-success btn-sm" id="btn-reporte-conciliado"
                            data-toggle="modal" data-target="#modal-reporte-conciliado"
                            title="Excel de lo conciliado en esta cuenta, por rango de fecha de conciliación">
                        <i class="fa fa-file-excel"></i> Reporte conciliado
                    </button>
                    <span class="small text-muted" id="estado-cruce"></span>
                    <span class="badge badge-light ml-1" id="badge-cierre">Período abierto</span>
                </div>

                <div class="cm-evidencia border rounded p-2 mb-2" id="panel-evidencia">
                    <div class="d-flex flex-wrap align-items-center" style="gap:8px;">
                        <strong class="small mb-0">Evidencia de cierre / aprobación</strong>
                        <label class="btn btn-outline-secondary btn-sm mb-0" for="input-evidencia" title="PDF, imagen o Excel de respaldo">
                            <i class="fa fa-paperclip"></i> Adjuntar
                        </label>
                        <input type="file" id="input-evidencia" class="d-none" multiple accept=".pdf,.png,.jpg,.jpeg,.xlsx,.xls,.csv,.txt">
                        <span class="small text-muted" id="evidencia-ayuda">Los archivos se guardan al cerrar, aprobar o con Adjuntar (si ya hay ejecución).</span>
                    </div>
                    <ul class="list-unstyled small mb-0 mt-2" id="lista-evidencias">
                        <li class="text-muted">Sin adjuntos todavía.</li>
                    </ul>
                </div>

                <div class="cm-chips mb-2" id="chips-tipo" role="group" aria-label="Tipo de movimiento">
                    <button type="button" class="btn btn-sm btn-primary cm-chip active" data-tipo="">Todos</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary cm-chip" data-tipo="cheque">Cheques</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary cm-chip" data-tipo="trf">Transferencias</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary cm-chip" data-tipo="dep">Depósitos</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary cm-chip" data-tipo="gasto">Gastos / débitos</button>
                </div>

                <div class="cm-totales mb-2" id="barra-totales">
                    <div class="cm-total-item">
                        <span class="cm-total-label">Sel. anitaERP</span>
                        <strong id="tot-sel-c">0,00</strong>
                        <span class="small text-muted" id="tot-sel-c-n">0</span>
                    </div>
                    <div class="cm-total-item">
                        <span class="cm-total-label">Sel. banco</span>
                        <strong id="tot-sel-b">0,00</strong>
                        <span class="small text-muted" id="tot-sel-b-n">0</span>
                    </div>
                    <div class="cm-total-item">
                        <span class="cm-total-label">Diferencia</span>
                        <strong id="tot-diff">0,00</strong>
                    </div>
                    <div class="cm-total-item">
                        <span class="cm-total-label">Importe conciliado (mes)</span>
                        <strong id="tot-conciliado">0,00</strong>
                    </div>
                    @if (!empty($prefs['mostrar_saldo_historico']))
                        <div class="cm-total-item cm-total-historico">
                            <span class="cm-total-label">Pares del período</span>
                            <strong id="tot-pares-n">0</strong>
                        </div>
                    @endif
                    <div class="cm-total-item flex-grow-1">
                        <span class="small" id="aviso-multimatch"></span>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-8 pr-lg-1">
                        <div class="row">
                            <div class="col-md-6 pr-md-1 mb-2 mb-md-0">
                                <div class="d-flex justify-content-between align-items-center px-2 py-1 cm-cabezal-contable">
                                    <strong>anitaERP</strong>
                                    <span class="small" id="cuenta-contable"></span>
                                </div>
                                <div id="lista-contable" class="border cm-lista" tabindex="0"></div>
                            </div>
                            <div class="col-md-6 pl-md-1">
                                <div class="d-flex justify-content-between align-items-center px-2 py-1 cm-cabezal-banco">
                                    <strong>Banco / extracto</strong>
                                    <span class="small" id="cuenta-banco"></span>
                                </div>
                                <div id="lista-banco" class="border cm-lista" tabindex="0"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4 pl-lg-1">
                        <div class="cm-detalle border h-100">
                            <div class="px-2 py-1 cm-cabezal-detalle">
                                <strong>Detalle</strong>
                                <span class="small text-muted" id="detalle-lado"></span>
                            </div>
                            <div class="p-2" id="panel-detalle">
                                <p class="text-muted small mb-0">Elegí un movimiento para ver el detalle. Clic = selección exclusiva · Ctrl+clic = multi-selección.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-3">
                    <div class="d-flex flex-wrap align-items-center mb-2">
                        <h5 class="mb-0 mr-3">Conciliados del período</h5>
                        <input type="text" id="filtro-pares" class="form-control form-control-sm" style="width:200px;" autocomplete="off"
                               placeholder="Importe o texto" title="Importe (30309571,03), parte del importe (30.309) o texto del cruce. Esc limpia.">
                        <span id="cuenta-pares" class="small text-muted ml-2"></span>
                    </div>
                    <div id="lista-pares" class="border" style="max-height:28vh;overflow:auto;"></div>
                </div>

                <p class="small text-muted mt-2 mb-0">
                    Atajos: <kbd>↑</kbd><kbd>↓</kbd> navegar · <kbd>Espacio</kbd> marcar · <kbd>Enter</kbd> conciliar ·
                    <kbd>S</kbd> sugerir · <kbd>Enter</kbd> conciliar · <kbd>Esc</kbd> limpiar · <kbd>Ctrl</kbd>+clic multi · <kbd>Ctrl</kbd>+<kbd>A</kbd> todos los visibles.
                    En un EGR de gastos/acuerdos, al tildarlo se arman solos los débitos del extracto que suman igual.
                    Al tildar un movimiento se tilda solo el mejor par del otro lado; confirmá con Enter (no concilia solo).
                    Si tildás o buscás una OP canjeada o un canje, aparece el legajo: la OP, las dos patas del canje y el débito del banco.
                    Varios cheques o transferencias a la vez: tildá el casillero (o Ctrl+clic) en cada uno y se trae su contrapartida (mismo número de cheque o importe); un solo Enter guarda cada par por separado.
                    Multi-match: Ctrl+clic para N:M; si las sumas coinciden, se guarda el grupo.
                    Banco: el código de la barra cambia la cuenta sin volver atrás (Enter aplica, F1 busca).
                    Extracto: Excel Contaduría, CSV (fecha;importe;concepto), OFX, CAMT.053 o MT940 — también para bancos sin Interbanking.
                    Evidencia: adjuntá el respaldo al cerrar o aprobar el período (o con Adjuntar si ya hay corrida).
                </p>
            </div>
        </div>
    </div>
</div>
@php
    $finMesSc = \Carbon\Carbon::createFromDate((int) $anio, (int) $mes, 1)->endOfMonth()->startOfDay();
    $hastaSinConciliarDefault = \Carbon\Carbon::yesterday()->min($finMesSc)->toDateString();
@endphp
<div class="modal fade" id="modal-sin-conciliar-hasta" tabindex="-1" role="dialog" aria-labelledby="modal-sin-conciliar-hasta-titulo" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <form method="get" action="{{ route('listar_conciliacion_bancaria_sin_conciliar', ['formato' => 'EXCEL']) }}" id="form-sin-conciliar-hasta" data-enter-campos="1">
                <input type="hidden" name="empresa_id" value="{{ (int) $empresa_id }}">
                <input type="hidden" name="cuentacaja_id" value="{{ (int) $cuentacaja_id }}">
                <input type="hidden" name="mes" value="{{ (int) $mes }}">
                <input type="hidden" name="anio" value="{{ (int) $anio }}">
                <input type="hidden" name="consultar" value="1">
                <input type="hidden" name="recalcular" value="1">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-sin-conciliar-hasta-titulo">Excel sin conciliar</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">
                        Movimientos de {{ $cuentacaja ? $cuentacaja->codigo.' '.$cuentacaja->nombre : 'la cuenta' }}
                        pendientes a esa fecha (f. movimiento ≤ hasta y sin marca de conciliación ese día o antes).
                        Si después se conciliaron, igual figuran y F.Conc muestra esa fecha posterior.
                    </p>
                    <div class="form-group mb-0">
                        <label class="mb-0 small" for="sin-conciliar-hasta">Fecha hasta</label>
                        <input type="date" class="form-control form-control-sm" id="sin-conciliar-hasta" name="hasta" value="{{ $hastaSinConciliarDefault }}" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
                    <button type="submit" class="btn btn-success btn-sm"><i class="fa fa-file-excel"></i> Descargar Excel</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    document.getElementById('form-sin-conciliar-hasta').addEventListener('submit', function () {
        setTimeout(function () {
            if (window.jQuery) window.jQuery('#modal-sin-conciliar-hasta').modal('hide');
        }, 400);
    });
</script>
<div class="modal fade" id="modal-sin-conciliar-interbanking-hasta" tabindex="-1" role="dialog" aria-labelledby="modal-sin-conciliar-interbanking-hasta-titulo" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <form method="get" action="{{ route('listar_conciliacion_bancaria_sin_conciliar', ['formato' => 'EXCEL']) }}" id="form-sin-conciliar-interbanking-hasta" data-enter-campos="1">
                <input type="hidden" name="empresa_id" value="{{ (int) $empresa_id }}">
                <input type="hidden" name="cuentacaja_id" value="{{ (int) $cuentacaja_id }}">
                <input type="hidden" name="mes" value="{{ (int) $mes }}">
                <input type="hidden" name="anio" value="{{ (int) $anio }}">
                <input type="hidden" name="consultar" value="1">
                <input type="hidden" name="recalcular" value="1">
                <input type="hidden" name="lado" value="interbanking">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-sin-conciliar-interbanking-hasta-titulo">Excel sin conciliar Interbanking</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">
                        Movimientos del extracto de Interbanking de {{ $cuentacaja ? $cuentacaja->codigo.' '.$cuentacaja->nombre : 'la cuenta' }} que no se emparejaron con el mayor.
                        Pendientes a esa fecha (sin marca ese día o antes).
                    </p>
                    <div class="form-group mb-0">
                        <label class="mb-0 small" for="sin-conciliar-interbanking-hasta">Fecha hasta</label>
                        <input type="date" class="form-control form-control-sm" id="sin-conciliar-interbanking-hasta" name="hasta" value="{{ $hastaSinConciliarDefault }}" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
                    <button type="submit" class="btn btn-success btn-sm"><i class="fa fa-file-excel"></i> Descargar Excel</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    document.getElementById('form-sin-conciliar-interbanking-hasta').addEventListener('submit', function () {
        setTimeout(function () {
            if (window.jQuery) window.jQuery('#modal-sin-conciliar-interbanking-hasta').modal('hide');
        }, 400);
    });
</script>
<div class="modal fade" id="modal-reporte-conciliado" tabindex="-1" role="dialog" aria-labelledby="modal-reporte-conciliado-titulo" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <form method="get" action="{{ route('conciliacion_bancaria_manual_exportar_conciliado') }}" id="form-reporte-conciliado" data-enter-campos="1">
                <input type="hidden" name="empresa_id" value="{{ (int) $empresa_id }}">
                <input type="hidden" name="cuentacaja_id" value="{{ (int) $cuentacaja_id }}">
                <input type="hidden" name="mes" value="{{ (int) $mes }}">
                <input type="hidden" name="anio" value="{{ (int) $anio }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-reporte-conciliado-titulo">Reporte de lo conciliado</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">
                        Cruces de {{ $cuentacaja ? $cuentacaja->codigo.' '.$cuentacaja->nombre : 'la cuenta' }} según el día en que se concilió (no la fecha del movimiento).
                        <strong>Sin fechas = todo lo conciliado.</strong>
                    </p>
                    <div class="form-group mb-2">
                        <label class="mb-0 small" for="reporte-conciliado-desde">Conciliado desde</label>
                        <input type="date" class="form-control form-control-sm" id="reporte-conciliado-desde" name="desde" value="">
                    </div>
                    <div class="form-group mb-0">
                        <label class="mb-0 small" for="reporte-conciliado-hasta">Conciliado hasta</label>
                        <input type="date" class="form-control form-control-sm" id="reporte-conciliado-hasta" name="hasta" value="">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
                    <button type="submit" class="btn btn-success btn-sm"><i class="fa fa-file-excel"></i> Descargar Excel</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    document.getElementById('form-reporte-conciliado').addEventListener('submit', function () {
        setTimeout(function () {
            if (window.jQuery) window.jQuery('#modal-reporte-conciliado').modal('hide');
        }, 400);
    });
</script>
@include('includes.caja.modalconsultacuentacaja')
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'conciliacion-manual-overlay',
    'tituloId' => 'conciliacion-manual-titulo',
    'subtituloId' => 'conciliacion-manual-subtitulo',
    'titulo' => 'Cargando movimientos…',
    'subtitulo' => 'Leyendo el mayor del mes y el extracto.',
])
@endsection
