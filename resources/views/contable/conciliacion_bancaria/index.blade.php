@extends("theme.$theme.layout")
@section('titulo')
    Conciliación bancaria
@endsection

@section('scripts')
<meta name="csrf-token" content="{{ csrf_token() }}">
<script>
    window.conciliacionBancariaEngancheUrl = @json(route('conciliacion_bancaria_api_enganche'));
    window.conciliacionBancariaCuentacajaPorCodigoUrl = @json(route('conciliacion_bancaria_api_cuentacaja_por_codigo', ['codigo' => '__CODIGO__']));
    window.conciliacionBancariaAlinearExcelUrl = @json(route('conciliacion_bancaria_api_alinear_excel'));
</script>
<script src="{{ asset('assets/pages/scripts/contable/conciliacion_bancaria/filtro.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/conciliacion_bancaria/filtro.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Conciliación bancaria</h3>
                <div class="card-tools">
                    @include('includes.contable.boton-manual-conciliacion-bancaria')
                    <a href="{{ route('conciliacion_bancaria_tablero', ['mes' => $mes, 'anio' => $anio, 'consultar' => 1]) }}"
                       class="btn btn-app bg-info" title="Avance multi-cuenta">
                        <i class="fas fa-tachometer-alt"></i> Tablero
                    </a>
                    <a href="{{ route('conciliacion_bancaria_aging') }}"
                       class="btn btn-app bg-secondary" title="Aging de pendientes">
                        <i class="fas fa-hourglass-half"></i> Aging
                    </a>
                    <a href="{{ route('conciliacion_bancaria_sin_conciliar', ['empresa_id' => $empresa_id, 'cuentacaja_id' => $cuentacaja_id, 'mes' => $mes, 'anio' => $anio, 'consultar' => $cuentacaja_id ? 1 : 0]) }}"
                       class="btn btn-app bg-info" title="Movimientos de cuentas sin conciliar">
                        <i class="fas fa-list-alt"></i> Sin conciliar
                    </a>
                    <a href="{{ route('conciliacion_bancaria_excepciones') }}"
                       class="btn btn-app bg-warning" title="Worklist de excepciones">
                        <i class="fas fa-tasks"></i> Worklist
                    </a>
                    @if (can('editar-configuracion-conciliacion-bancaria', false))
                        <a href="{{ route('configuracion_conciliacion_bancaria') }}"
                           class="btn btn-app bg-warning" title="Reglas de matching">
                            <i class="fas fa-sliders-h"></i> Reglas
                        </a>
                    @endif
                    @if ($cuentacaja_id && $empresa_id)
                        <a href="{{ route('conciliacion_bancaria_manual', ['empresa_id' => $empresa_id, 'cuentacaja_id' => $cuentacaja_id, 'mes' => $mes, 'anio' => $anio]) }}"
                           class="btn btn-app bg-primary" title="Cruzar movimientos a mano">
                            <i class="fas fa-columns"></i> Manual
                        </a>
                    @endif
                    @if (!empty($filtrosQuery) && ($resultado ?? null))
                        @php
                            // No filtrar empresa_id=1 / mes=1: array_filter(... !== 1) los borraba y el export redirigía vacío.
                            // recalcular/grabar_automaticos no van al Excel: si no, re-ejecuta toda la corrida
                            // en vez de usar la caché de lo que ya está en pantalla.
                            $paramsExport = array_filter(
                                $filtrosQuery,
                                static fn ($v, $k) => $v !== null && $v !== ''
                                    && ! in_array($k, ['consultar', 'recalcular', 'grabar_automaticos'], true),
                                ARRAY_FILTER_USE_BOTH
                            );
                            $suffixExport = count($paramsExport) ? '?'.http_build_query($paramsExport) : '';
                        @endphp
                        <a href="{{ route('exportar_conciliacion_bancaria', ['formato' => 'EXCEL']).$suffixExport }}"
                           class="btn btn-app bg-success js-export-conciliacion" title="Exportar conciliación Excel">
                            <i class="fas fa-file-excel"></i> Excel
                        </a>
                    @endif
                </div>
            </div>
            <form method="get" action="{{ route('conciliacion_bancaria') }}" id="form-conciliacion-bancaria" class="mb-0">
                <input type="hidden" name="consultar" value="1">
                <div class="card-body pb-2">
                    <div class="alert alert-warning py-2 px-3 small mb-3" role="alert">
                        <strong>Consultar período</strong> solo calcula y muestra el resultado (no graba cruces).
                        Para grabar los emparejamientos automáticos hay que marcar
                        <strong>Grabar emparejamientos automáticos</strong> antes de enviar.
                        El día a día (cheques, transferencias) se trabaja en
                        <strong>Manual</strong>, no en esta pantalla.
                    </div>
                    <p class="text-muted small mb-3">
                        Cruza el mayor analítico (subdiario + ctamov vía bridge Anita) contra movimientos Interbanking
                        persistidos. La solapa <strong>Pendientes</strong> lista cheques propios (cpromae), como Contaduría;
                        <strong>Cruce cheques IB</strong> compara débitos CH* del extracto con cheques propios del ERP (código 9).
                        La carátula usa los de vencimiento en el mes.
                    </p>

                    @include('includes.form-empresa-asignada', [
                        'empresa_query' => $empresa_query,
                        'empresa_id' => $empresa_id ?: null,
                        'col_label' => 'col-lg-2',
                        'col_input' => 'col-lg-4',
                    ])

                    <div class="form-group row">
                        <label class="col-lg-2 control-label requerido">Cuenta de caja</label>
                        <input type="hidden" name="cuentacaja_id" id="cuentacaja_id" value="{{ old('cuentacaja_id', $cuentacaja_id) }}">
                        <div class="col-lg-2">
                            <input type="text" class="form-control" id="codigo_cuentacaja" autocomplete="off"
                                value="{{ $cuentacaja->codigo ?? '' }}" placeholder="Código"
                                title="C&oacute;digo. F1 = consulta">
                        </div>
                        <div class="col-lg-1">
                            <button type="button" class="btn-accion-tabla consultacuentacaja tooltipsC" title="Consultar cuentas de caja (F1)">
                                <i class="fa fa-search text-primary"></i>
                            </button>
                        </div>
                        <div class="col-lg-5">
                            <input type="text" class="form-control" id="nombre_cuentacaja" readonly
                                value="{{ $cuentacaja->nombre ?? '' }}">
                        </div>
                    </div>

                    <div id="enganche-cuenta-wrapper">
                        @if (! empty($enganche) && ($enganche['ok'] ?? false))
                            @include('contable.conciliacion_bancaria.partials.enganche_cuenta', ['enganche' => $enganche])
                        @endif
                    </div>

                    <div class="form-group row">
                        <label class="col-lg-2 control-label text-right pr-2 requerido">Período</label>
                        <div class="col-lg-2">
                            <select name="mes" id="mes" class="form-control" required>
                                @for ($m = 1; $m <= 12; $m++)
                                    <option value="{{ $m }}" @selected($mes === $m)>{{ str_pad($m, 2, '0', STR_PAD_LEFT) }}</option>
                                @endfor
                            </select>
                        </div>
                        <div class="col-lg-2">
                            <input type="number" name="anio" id="anio" class="form-control" min="2000" max="2100"
                                value="{{ $anio }}" required>
                        </div>
                        <label class="col-lg-1 control-label text-right pr-2" for="fecha_hasta">Hasta</label>
                        <div class="col-lg-2">
                            <input type="date" name="fecha_hasta" id="fecha_hasta" class="form-control"
                                value="{{ $fecha_hasta }}"
                                title="El Excel general y el saldo cortan en este día. No trae movimientos posteriores.">
                        </div>
                        <div class="col-lg-3 d-flex align-items-center">
                            <span class="small text-muted">El Excel y el saldo cortan en este día.</span>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="form-check mb-2">
                        <input type="checkbox" class="form-check-input" name="grabar_automaticos" id="grabar_automaticos"
                               value="1" @checked(!empty($grabar_automaticos))
                               title="Si está marcado, la corrida guarda en la base los pares automáticos (cheques, TRF, etc.)">
                        <label class="form-check-label" for="grabar_automaticos">
                            Grabar emparejamientos automáticos
                            <span class="text-muted">(solo si Contaduría quiere persistir cruces; no usar para “mirar” el mes)</span>
                        </label>
                    </div>
                    <div class="form-check mb-2">
                        <input type="checkbox" class="form-check-input" name="recalcular" id="recalcular"
                               value="1" @checked(!empty($recalcular))
                               title="Ignora la caché de la última corrida y vuelve a armar mayor + matching">
                        <label class="form-check-label" for="recalcular">
                            Recalcular desde cero
                            <span class="text-muted">(más lento; usalo si cambió el extracto o el mayor)</span>
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary" id="btn-consultar"
                            title="Por defecto solo consulta. Con el tilde de arriba, además graba.">
                        <i class="fa fa-search"></i> <span id="btn-consultar-label">Consultar período</span>
                    </button>
                    <a href="{{ route('conciliacion_bancaria') }}" class="btn btn-outline-secondary">
                        <i class="fa fa-eraser"></i> Limpiar
                    </a>
                    @if (can('alinear-conciliacion-bancaria-excel', false))
                        <label class="btn btn-outline-warning mb-0 ml-2" for="input-alinear-excel" title="Excel Contaduría → dry-run / aplicar">
                            <i class="fa fa-file-import"></i> Alinear Excel Contaduría
                        </label>
                        <input type="file" id="input-alinear-excel" class="d-none" accept=".xlsx,.xls">
                        <span class="small text-muted ml-2" id="alinear-excel-estado"></span>
                    @endif
                </div>
            </form>
        </div>

        @if ($resultado)
            @php
                $c = $resultado['caratula'] ?? [];
                $corteTxt = '';
                if (! empty($fecha_hasta)) {
                    $corteTxt = ' · hasta '.\Carbon\Carbon::parse($fecha_hasta)->format('d/m/Y');
                }
            @endphp
            <div class="card card-outline card-success">
                <div class="card-header">
                    <h3 class="card-title">Resumen — {{ $c['cuentacaja_nombre'] ?? '' }} ({{ sprintf('%02d/%d', $mes, $anio) }}{{ $corteTxt }})</h3>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <table class="table table-sm table-bordered">
                                <tbody>
                                    <tr><th>Saldo banco (extracto)</th><td class="text-right">{{ number_format($c['saldo_banco_extracto'] ?? 0, 2, ',', '.') }}</td></tr>
                                    <tr><th>Cheques no acreditados</th><td class="text-right">{{ number_format($c['cheques_no_acreditados'] ?? 0, 2, ',', '.') }}</td></tr>
                                    @if (array_key_exists('pendientes_erp_otros', $c))
                                        <tr><th>Otros pendientes ERP</th><td class="text-right">{{ number_format($c['pendientes_erp_otros'] ?? 0, 2, ',', '.') }}</td></tr>
                                        <tr><th>Pendientes banco</th><td class="text-right">{{ number_format($c['pendientes_banco_neto'] ?? 0, 2, ',', '.') }}</td></tr>
                                        <tr><th>Gastos de Interbanking <span class="small text-muted">(sin asiento)</span></th><td class="text-right">{{ number_format($c['gastos_bancarios_pendientes'] ?? 0, 2, ',', '.') }}</td></tr>
                                    @else
                                        <tr><th>Pendientes banco</th><td class="text-right">{{ number_format($c['movimientos_pendientes_banco'] ?? 0, 2, ',', '.') }}</td></tr>
                                    @endif
                                    <tr><th>Saldo banco ajustado</th><td class="text-right">{{ number_format($c['saldo_banco_ajustado'] ?? 0, 2, ',', '.') }}</td></tr>
                                    <tr><th>Saldo contable</th><td class="text-right">{{ number_format($c['saldo_contable'] ?? 0, 2, ',', '.') }}</td></tr>
                                    <tr class="{{ abs($c['diferencia'] ?? 0) < 1 ? 'table-success' : 'table-warning' }}">
                                        <th>Diferencia</th>
                                        <td class="text-right"><strong>{{ number_format($c['diferencia'] ?? 0, 2, ',', '.') }}</strong></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Pares conciliados en esta corrida:</strong> {{ count($resultado['pares_nuevos'] ?? []) }}</p>
                            @php $alineado = ! empty($resultado['alineado_modulo']); @endphp
                            @if ($alineado)
                                <p class="text-muted small mb-2">
                                    Las solapas muestran lo pendiente del módulo: movimientos sin cruce, grupo ni marca de conciliado.
                                    Es el mismo listado que los reportes «sin conciliar» del ERP y de Interbanking.
                                </p>
                            @endif
                            <p><strong>Pendientes cheques:</strong> {{ count($resultado['pendientes_cheques_cpromae'] ?? []) }}
                                · {{ number_format($resultado['suma_pendientes_cheques_caratula'] ?? 0, 2, ',', '.') }}
                                @if (! $alineado)
                                    <span class="text-muted small">(fuente: {{ $resultado['pendientes_cheques_fuente'] ?? '—' }})</span>
                                @endif
                                @if (count($resultado['pendientes_cheques_anulas'] ?? []) > 0)
                                    · <span class="text-warning">ANULA: {{ count($resultado['pendientes_cheques_anulas']) }}
                                        ({{ number_format($resultado['suma_anulas_cheque_caratula'] ?? 0, 2, ',', '.') }})</span>
                                @endif
                            </p>
                            <p><strong>{{ $alineado ? 'Otros pendientes ERP' : 'Mayor sin match (otros)' }}:</strong> {{ count($resultado['pendientes_contables_otros'] ?? []) }}
                                @if ($alineado)
                                    · {{ number_format($resultado['suma_pendientes_contables_otros'] ?? 0, 2, ',', '.') }}
                                @endif
                            </p>
                            <p><strong>Pendientes banco:</strong> {{ count($resultado['pendientes_banco'] ?? []) }}
                                @if ($alineado)
                                    · {{ number_format($resultado['suma_pendientes_banco'] ?? 0, 2, ',', '.') }}
                                @else
                                    <span class="text-muted small">· soporte (TRF/CABAL): {{ count($resultado['pendientes_banco_caratula'] ?? []) }}</span>
                                @endif
                            </p>
                        </div>
                    </div>

                    @php $kpi = $resultado['kpi'] ?? []; @endphp
                    @if ($kpi !== [])
                        <div class="row mb-3">
                            <div class="col-md-3">
                                <div class="border rounded p-2">
                                    <div class="small text-muted">% conciliado</div>
                                    <strong>{{ number_format((float) ($kpi['pct_conciliado'] ?? 0), 1, ',', '.') }} %</strong>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="border rounded p-2">
                                    <div class="small text-muted">Pares auto (corrida)</div>
                                    <strong>{{ (int) ($kpi['pares_auto_nuevos'] ?? 0) }}</strong>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="border rounded p-2">
                                    <div class="small text-muted">Pendientes C / B</div>
                                    <strong>{{ (int) ($kpi['pendientes_contables'] ?? 0) }} / {{ (int) ($kpi['pendientes_banco'] ?? 0) }}</strong>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="border rounded p-2">
                                    <div class="small text-muted">Agenda IB / score IA</div>
                                    <strong>{{ \App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaPeriodoLockSupport::etiquetaAgendaMes((int) $empresa_id, (int) $mes, (int) $anio) }}
                                        @if (isset($resultado['ai_score']))
                                            · IA {{ number_format((float) $resultado['ai_score'], 2, ',', '.') }}
                                        @endif
                                    </strong>
                                </div>
                            </div>
                        </div>
                    @endif

                    @php $residuales = $resultado['residuales'] ?? []; @endphp
                    @if (count($residuales) > 0)
                        <div class="alert alert-warning">
                            <strong>Residuales clasificados ({{ count($residuales) }}):</strong>
                            @foreach (array_slice($residuales, 0, 8) as $res)
                                <span class="badge badge-light mr-1">{{ $res['regla']['clave'] ?? '?' }}{{ !empty($res['regla']['listo']) ? '' : ' (sin cuenta)' }}</span>
                            @endforeach
                            <span class="small text-muted">Completá cuenta/concepto en reglas residuales para postear.</span>
                        </div>
                    @endif

                    @include('contable.conciliacion_bancaria.partials.panel_ia_anomalias', ['resultado' => $resultado])

                    <ul class="nav nav-tabs mt-3" role="tablist">
                        <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#tab-pendientes">Pendientes cheques</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-cruce-cheques-ib">Cruce cheques IB</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-mayor">Pendientes otros</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-saldo-banco">Saldo banco (codificado)</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-banco-pend">Pendientes banco</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-gastos">Gastos bancarios</a></li>
                    </ul>
                    <div class="tab-content border border-top-0 p-2">
                        <div class="tab-pane active" id="tab-pendientes">
                            @if (! empty($resultado['alineado_modulo']))
                                <p class="text-muted small mb-2">
                                    Cheques propios del ERP sin conciliar (CHP y similares), con las <strong>ANULA</strong> arriba.
                                    Son las mismas filas del reporte «sin conciliar» del ERP; el resto de los pendientes del ERP
                                    está en <strong>Pendientes otros</strong>. Todo entra en la carátula.
                                </p>
                            @else
                                <p class="text-muted small mb-2">
                                    Solapa Contaduría: cheques propios (cpromae). Arriba van las <strong>ANULA</strong> de cheques
                                    ya conciliados en banco (ej. Ch: 70507390): no están en cpromae y Contaduría las necesita
                                    en pendiente de conciliar. La carátula toma F.Dev del mes (marcados) + esas ANULA.
                                </p>
                            @endif
                            <table class="table table-sm table-striped" id="tabla-paginada">
                                <thead style="background:#85C1E9;color:#17202A">
                                    <tr>
                                        <th>Tip</th><th>Número</th><th>F.Mov.</th><th>F.Dev.</th><th>F.Entr.</th>
                                        <th>Detalle</th><th class="text-right">Débitos</th><th class="text-right">Créditos</th><th>Carátula</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($resultado['pendientes_cheques_anulas'] ?? [] as $ch)
                                        <tr class="table-warning">
                                            <td><strong>{{ $ch['tip'] ?? 'ANULA' }}</strong></td>
                                            <td>{{ $ch['numero_cheque'] ?? '' }}</td>
                                            <td>{{ ! empty($ch['fecha_emision']) ? \Carbon\Carbon::parse($ch['fecha_emision'])->format('d/m/Y') : '' }}</td>
                                            <td>{{ ! empty($ch['fecha_cheque']) ? \Carbon\Carbon::parse($ch['fecha_cheque'])->format('d/m/Y') : '' }}</td>
                                            <td></td>
                                            <td>{{ $ch['entregado_a'] ?? '' }}</td>
                                            <td class="text-right">{{ isset($ch['debe']) && $ch['debe'] !== null ? number_format((float) $ch['debe'], 2, ',', '.') : '' }}</td>
                                            <td class="text-right">{{ isset($ch['haber']) && $ch['haber'] !== null ? number_format((float) $ch['haber'], 2, ',', '.') : '' }}</td>
                                            <td>{{ ! empty($ch['incluye_caratula']) ? 'Sí' : '' }}</td>
                                        </tr>
                                    @endforeach
                                    @forelse ($resultado['pendientes_cheques_cpromae'] ?? [] as $ch)
                                        <tr class="{{ ! empty($ch['incluye_caratula']) ? 'table-warning' : '' }}">
                                            <td>{{ $ch['tip'] ?? 'CHP' }}</td>
                                            <td>{{ $ch['numero_cheque'] ?? '' }}</td>
                                            <td>{{ ! empty($ch['fecha_emision']) ? \Carbon\Carbon::parse($ch['fecha_emision'])->format('d/m/Y') : '' }}</td>
                                            <td>{{ ! empty($ch['fecha_cheque']) ? \Carbon\Carbon::parse($ch['fecha_cheque'])->format('d/m/Y') : '' }}</td>
                                            <td>{{ ! empty($ch['fecha_entrega']) ? \Carbon\Carbon::parse($ch['fecha_entrega'])->format('d/m/Y') : '' }}</td>
                                            <td>{{ $ch['entregado_a'] ?? '' }}</td>
                                            @if (array_key_exists('debe', $ch) || array_key_exists('haber', $ch))
                                                <td class="text-right">{{ ! empty($ch['debe']) ? number_format((float) $ch['debe'], 2, ',', '.') : '' }}</td>
                                                <td class="text-right">{{ ! empty($ch['haber']) ? number_format((float) $ch['haber'], 2, ',', '.') : '' }}</td>
                                            @else
                                                <td></td>
                                                <td class="text-right">{{ number_format(abs((float) ($ch['importe'] ?? 0)), 2, ',', '.') }}</td>
                                            @endif
                                            <td>{{ ! empty($ch['incluye_caratula']) ? 'Sí' : '' }}</td>
                                        </tr>
                                    @empty
                                        @if (count($resultado['pendientes_cheques_anulas'] ?? []) === 0)
                                            <tr><td colspan="9" class="text-muted">Sin pendientes de cheques. Ejecutá con semilla Excel Contaduría o un snapshot previo.</td></tr>
                                        @endif
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="tab-pane" id="tab-cruce-cheques-ib">
                            @php
                                $cruceIb = $resultado['cruce_cheques_ib'] ?? ['filas' => [], 'resumen' => []];
                                $cruceRes = $cruceIb['resumen'] ?? [];
                                $cruceFilas = $cruceIb['filas'] ?? [];
                            @endphp
                            <p class="text-muted small mb-2">
                                Débitos Interbanking con concepto de cheque (CH DEP / CH/PAG / etc.) cruzados contra cheques propios del ERP.
                                Contaduría: código <strong>9 = CHEQUES</strong>.
                                OK {{ (int) ($cruceRes['ok'] ?? 0) }}
                                · importe distinto {{ (int) ($cruceRes['importe_distinto'] ?? 0) }}
                                · faltan {{ (int) ($cruceRes['faltan'] ?? 0) }}
                                · código 9 {{ (int) ($cruceRes['codigo_9'] ?? 0) }}
                                de {{ (int) ($cruceRes['total'] ?? 0) }}.
                            </p>
                            <table class="table table-sm table-striped">
                                <thead style="background:#85C1E9;color:#17202A">
                                    <tr>
                                        <th>Fecha</th><th>Referencia</th><th>Concepto</th><th>Cód.</th>
                                        <th class="text-right">Importe IB</th><th>Match</th>
                                        <th>Estado ERP</th><th>F.Pago</th><th>OP</th><th>Est. OP</th>
                                        @if (! empty($resultado['alineado_modulo']))<th>Conciliación</th>@endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse (array_slice($cruceFilas, 0, 200) as $fila)
                                        @php
                                            $match = (string) ($fila['match'] ?? '');
                                            $rowClass = match ($match) {
                                                'NO_EN_ERP' => 'table-warning',
                                                'OK_NRO_IMPORTE_DISTINTO' => 'table-danger',
                                                'OK_NRO_Y_IMPORTE' => '',
                                                default => '',
                                            };
                                        @endphp
                                        <tr class="{{ $rowClass }}">
                                            <td>{{ ! empty($fila['fecha']) ? \Carbon\Carbon::parse($fila['fecha'])->format('d/m/Y') : '' }}</td>
                                            <td>{{ $fila['referencia'] ?? '' }}</td>
                                            <td>{{ $fila['concepto'] ?? '' }}</td>
                                            <td>{{ $fila['codigo'] ?? '' }}</td>
                                            <td class="text-right">{{ number_format((float) ($fila['importe'] ?? 0), 2, ',', '.') }}</td>
                                            <td class="small">{{ $match }}</td>
                                            <td>{{ $fila['erp_estado_nombre'] ?? '' }}</td>
                                            <td>{{ ! empty($fila['erp_fechapago']) ? \Carbon\Carbon::parse($fila['erp_fechapago'])->format('d/m/Y') : '' }}</td>
                                            <td>{{ $fila['erp_op'] ?? '' }}</td>
                                            <td>{{ $fila['erp_op_estado'] ?? '' }}</td>
                                            @if (! empty($resultado['alineado_modulo']))
                                                <td>{!! ! empty($fila['conciliado']) ? '<span class="badge badge-success">Conciliado</span>' : '<span class="badge badge-warning">Pendiente</span>' !!}</td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr><td colspan="11" class="text-muted">Sin débitos de cheques Interbanking en el período.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                            @if (count($cruceFilas) > 200)
                                <p class="text-muted small">Mostrando 200 de {{ count($cruceFilas) }}. El Excel trae el listado completo (solapa «Cruce cheques IB»).</p>
                            @endif
                        </div>
                        <div class="tab-pane" id="tab-mayor">
                            <p class="text-muted small mb-2">Pendientes del ERP que no son cheques (OPP/OPA, cobranzas, transferencias, egresos, asientos). Las ANULA y los cheques están en la solapa <strong>Pendientes cheques</strong>.</p>
                            <table class="table table-sm table-striped">
                                <thead style="background:#85C1E9;color:#17202A">
                                    <tr>
                                        <th>F.Mov.</th><th>Tip</th><th>Asiento</th><th>Detalle</th><th>Débitos</th><th>Créditos</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse (($resultado['pendientes_contables_otros'] ?? []) as $mov)
                                        @php $imp = ($mov['debe'] ?? 0) - ($mov['haber'] ?? 0); @endphp
                                        <tr>
                                            <td>{{ $mov['fecha_fmt'] ?? '' }}</td>
                                            <td>{{ $mov['tipo_comp'] ?? '' }}</td>
                                            <td>{{ $mov['nro_asiento_fmt'] ?? '' }}</td>
                                            <td>{{ $mov['descripcion'] ?? '' }}</td>
                                            <td class="text-right">{{ $imp >= 0 ? number_format($imp, 2, ',', '.') : '' }}</td>
                                            <td class="text-right">{{ $imp < 0 ? number_format(abs($imp), 2, ',', '.') : '' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="text-muted">Sin otros movimientos pendientes.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="tab-pane" id="tab-saldo-banco">
                            <p class="text-muted small">
                                Movimientos Interbanking codificados (solapa Saldo): P.C.C. + concepto → código según tabla Codificacion bcos.
                                Saldo inicial período: {{ number_format($resultado['saldo_inicial_periodo'] ?? 0, 2, ',', '.') }}.
                                Saldo final{{ $corteTxt }}: {{ number_format($resultado['saldo_final_periodo'] ?? 0, 2, ',', '.') }}.
                            </p>
                            <table class="table table-sm table-striped">
                                <thead style="background:#85C1E9;color:#17202A">
                                    <tr>
                                        <th>Fecha</th><th>Referencia</th><th>Código</th><th>Concepto</th><th>Importe</th><th>Saldo</th><th>P.C.C.</th>
                                        @if (! empty($resultado['alineado_modulo']))<th>Conciliación</th>@endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach (array_slice($resultado['movimientos_saldo'] ?? [], 0, 500) as $fila)
                                        <tr>
                                            <td>{{ isset($fila['fecha']) ? \Carbon\Carbon::parse($fila['fecha'])->format('d/m/Y') : '' }}</td>
                                            <td>{{ $fila['referencia'] ?? '' }}</td>
                                            <td>{{ $fila['codigo'] ?? '' }}</td>
                                            <td>{{ $fila['concepto'] ?? '' }}</td>
                                            <td class="text-right">{{ number_format($fila['importe'] ?? 0, 2, ',', '.') }}</td>
                                            <td class="text-right">{{ number_format($fila['saldo'] ?? 0, 2, ',', '.') }}</td>
                                            <td class="small text-muted">{{ $fila['pcc'] ?? '' }}</td>
                                            @if (! empty($resultado['alineado_modulo']))
                                                <td>{!! ! empty($fila['conciliado']) ? '<span class="badge badge-success">Conciliado</span>' : '<span class="badge badge-warning">Pendiente</span>' !!}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @if (count($resultado['movimientos_saldo'] ?? []) > 500)
                                <p class="text-muted small">Mostrando 500 de {{ count($resultado['movimientos_saldo']) }} — exporte Excel para el listado completo.</p>
                            @endif
                        </div>
                        <div class="tab-pane" id="tab-banco-pend">
                            @if (! empty($resultado['alineado_modulo']))
                                <p class="text-muted small mb-2">
                                    Movimientos del extracto (Interbanking) sin cruce, grupo ni marca de conciliado al
                                    {{ \Carbon\Carbon::parse($resultado['fecha_hasta'] ?? 'now')->format('d/m/Y') }}:
                                    el mismo listado del reporte «Interbanking sin conciliar». Créditos y débitos, incluidos cheques y gastos.
                                    Lo conciliado después de esa fecha sigue figurando pendiente en este período.
                                </p>
                            @else
                                <p class="text-muted small mb-2">
                                    Como Contaduría en la solapa del mes: solo transferencias/créditos de soporte (TRF, CABAL)
                                    pendientes de contabilizar. <strong>No</strong> incluye cheques (van a Pendientes)
                                    ni gastos bancarios (van a Gastos / ING-GTOS).
                                </p>
                            @endif
                            <table class="table table-sm table-striped">
                                <thead style="background:#85C1E9;color:#17202A">
                                    <tr><th>Fecha</th><th>Concepto</th><th>Comprobante</th><th>Importe</th></tr>
                                </thead>
                                <tbody>
                                    @forelse ($resultado['pendientes_banco_caratula'] ?? [] as $mov)
                                        @php
                                            $tipo = strtoupper($mov['debit_credit_type'] ?? '');
                                            $monto = (float) ($mov['amount'] ?? 0);
                                            $imp = $tipo === 'D' ? -abs($monto) : abs($monto);
                                        @endphp
                                        <tr>
                                            <td>{{ isset($mov['process_date']) ? \Carbon\Carbon::parse($mov['process_date'])->format('d/m/Y') : '' }}</td>
                                            <td>{{ $mov['code_description_ib'] ?? '' }}</td>
                                            <td>{{ $mov['voucher_number'] ?? '' }}</td>
                                            <td class="text-right">{{ number_format($imp, 2, ',', '.') }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-muted">Sin pendientes de banco.</td></tr>
                                    @endforelse
                                </tbody>
                                @if (! empty($resultado['alineado_modulo']) && count($resultado['pendientes_banco_caratula'] ?? []) > 0)
                                    <tfoot>
                                        <tr class="font-weight-bold">
                                            <td colspan="3" class="text-right">Total ({{ count($resultado['pendientes_banco_caratula']) }})</td>
                                            <td class="text-right">{{ number_format($resultado['suma_pendientes_banco'] ?? 0, 2, ',', '.') }}</td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                        <div class="tab-pane" id="tab-gastos">
                            @include('contable.conciliacion_bancaria.partials.documento_gastos', [
                                'documento' => $resultado['documento_gastos'] ?? [],
                                'empresa_id' => $empresa_id,
                                'cuentacaja_id' => $cuentacaja_id,
                                'mes' => $mes,
                                'anio' => $anio,
                            ])
                            <table class="table table-sm table-striped">
                                <thead style="background:#85C1E9;color:#17202A">
                                    @php $gastosConEstado = ! empty($resultado['alineado_modulo']); @endphp
                                    <tr>
                                        <th>Código</th><th>Concepto</th><th class="text-right">Importe</th>
                                        @if ($gastosConEstado)<th class="text-right">Conciliado</th><th class="text-right">Pendiente</th>@endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($resultado['gastos_resumen'] ?? [] as $g)
                                        <tr>
                                            <td>{{ $g['codigo'] ?? '' }}</td>
                                            <td>{{ $g['descripcion'] ?? '' }}</td>
                                            <td class="text-right">{{ number_format($g['importe'] ?? 0, 2, ',', '.') }}</td>
                                            @if ($gastosConEstado)
                                                <td class="text-right">{{ number_format($g['importe_conciliado'] ?? 0, 2, ',', '.') }}</td>
                                                <td class="text-right">{{ number_format($g['importe_pendiente'] ?? 0, 2, ',', '.') }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>

@include('includes.caja.modalconsultacuentacaja')
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'conciliacion-bancaria-overlay',
    'tituloId' => 'conciliacion-bancaria-titulo',
    'subtituloId' => 'conciliacion-bancaria-subtitulo',
    'titulo' => 'Consultando período…',
    'subtitulo' => 'Puede demorar según el período. No cierre la página.',
])
@endsection
