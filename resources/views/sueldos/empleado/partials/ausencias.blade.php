@php
    use App\Models\Sueldos\Empleado_Ausencia_Sueldos;
    $estados = Empleado_Ausencia_Sueldos::ESTADOS;
    $anioActual = (int) date('Y');
    $badgeEstado = [
        'planificada' => 'secondary',
        'aprobada' => 'info',
        'tomada' => 'primary',
        'liquidada' => 'success',
        'anulada' => 'danger',
    ];
@endphp
<style>
    #ausencias-panel .ausencias-toggle { cursor: pointer; }
    #ausencias-panel .ausencias-toggle .fa-chevron-up { transition: transform .15s ease-in-out; }
    #ausencias-panel .ausencias-toggle.collapsed .fa-chevron-up { transform: rotate(180deg); }
    #ausencias-panel .ausencias-scroll { overflow-y: auto; }
    #ausencias-panel .ausencias-scroll thead th { position: sticky; top: 0; z-index: 2; }
    #ausencias-panel .small-box { margin-bottom: 0; }
    #ausencias-panel .small-box .inner { padding: 8px 10px; }
    #ausencias-panel .small-box .inner h3 { font-size: 1.5rem; margin: 0 0 2px; }
    #ausencias-panel .small-box .inner p { margin: 0; font-size: .8rem; }
    #ausencias-panel .small-box .icon { font-size: 2rem; top: 6px; right: 8px; }
</style>
<div id="ausencias-panel"
     data-empleado="{{ $empleado->id }}"
     data-url-guardar="{{ route('guardar_ausencia_empleado_sueldos', ['empleado' => $empleado->id]) }}"
     data-url-devengar="{{ route('devengar_ausencia_empleado_sueldos', ['empleado' => $empleado->id]) }}">

    <div class="d-flex flex-wrap align-items-center justify-content-between mb-2">
        <h5 class="mb-0"><i class="fa fa-umbrella-beach"></i> Vacaciones, licencias y ausencias</h5>
        @if ($puedeEditar)
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-devengar-ausencias"
                    title="Forzar recálculo del ledger (ya se actualiza al abrir el legajo y al guardar cambios)">
                <i class="fa fa-sync"></i> Forzar recálculo
            </button>
        @endif
    </div>

    <div class="card card-outline card-info mb-3">
        <div class="card-header py-2 d-flex align-items-center justify-content-between ausencias-toggle"
             data-toggle="collapse" data-target="#ausencias-seccion-saldos" role="button" aria-expanded="true">
            <h6 class="card-title mb-0">
                <i class="fa fa-calculator"></i> Saldos
                <span class="badge badge-info ml-1">Saldo {{ number_format($resumen['saldo'], 2, ',', '.') }}</span>
                <span class="badge badge-success ml-1">Deveng. {{ number_format($resumen['devengado'], 2, ',', '.') }}</span>
                <span class="badge badge-warning ml-1">Consum. {{ number_format($resumen['consumido'], 2, ',', '.') }}</span>
            </h6>
            <i class="fa fa-chevron-up text-muted"></i>
        </div>
        <div id="ausencias-seccion-saldos" class="collapse show">
            <div class="card-body">
                <p class="text-muted small mb-2">
                    Los saldos se actualizan al abrir el empleado y al guardar ausencias, baja o datos de ingreso.
                    Si el tipo tiene concepto de liquidaci&oacute;n, al guardar se genera/actualiza una
                    <strong>novedad</strong> (origen ausencia) con los d&iacute;as del tramo para el motor de liquidaci&oacute;n.
                </p>
                <div class="row mb-3">
                    <div class="col-md-4 mb-2 mb-md-0">
                        <div class="small-box bg-info">
                            <div class="inner">
                                <h3>{{ number_format($resumen['saldo'], 2, ',', '.') }}</h3>
                                <p>Saldo total de vacaciones (días)</p>
                            </div>
                            <div class="icon"><i class="fa fa-umbrella-beach"></i></div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-2 mb-md-0">
                        <div class="small-box bg-success">
                            <div class="inner">
                                <h3>{{ number_format($resumen['devengado'], 2, ',', '.') }}</h3>
                                <p>Devengado acumulado</p>
                            </div>
                            <div class="icon"><i class="fa fa-plus-circle"></i></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="small-box bg-warning">
                            <div class="inner">
                                <h3>{{ number_format($resumen['consumido'], 2, ',', '.') }}</h3>
                                <p>Consumido</p>
                            </div>
                            <div class="icon"><i class="fa fa-minus-circle"></i></div>
                        </div>
                    </div>
                </div>

                <h6 class="text-muted">Saldo por período</h6>
                <div class="table-responsive ausencias-scroll mb-0" style="max-height: 190px;">
                    <table class="table table-sm table-bordered mb-0">
                        <thead style="background-color:#85C1E9; color:#17202A;">
                            <tr>
                                <th>Período</th>
                                <th class="text-right">Devengado</th>
                                <th class="text-right">Consumido</th>
                                <th class="text-right">Saldo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($resumen['periodos'] as $p)
                                <tr>
                                    <td>{{ $p['anio'] }}</td>
                                    <td class="text-right">{{ number_format($p['devengado'], 2, ',', '.') }}</td>
                                    <td class="text-right">{{ number_format($p['consumido'], 2, ',', '.') }}</td>
                                    <td class="text-right font-weight-bold {{ $p['saldo'] < 0 ? 'text-danger' : '' }}">{{ number_format($p['saldo'], 2, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted">
                                        Sin movimientos. Verificá que el empleado tenga fecha de ingreso.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-outline card-info mb-3">
        <div class="card-header py-2 d-flex align-items-center justify-content-between ausencias-toggle"
             data-toggle="collapse" data-target="#ausencias-seccion-grilla" role="button" aria-expanded="true">
            <h6 class="card-title mb-0">
                <i class="fa fa-list"></i> Grilla de vacaciones / licencias / ausencias
                <span class="badge badge-info ml-1">{{ $ausencias->count() }}</span>
            </h6>
            <i class="fa fa-chevron-up text-muted"></i>
        </div>
        <div id="ausencias-seccion-grilla" class="collapse show">
            <div class="card-body p-0">
                @php
                    $vacacionesSinModalidad = $ausencias->filter(fn ($x) => $x->tipo && $x->tipo->esVacaciones() && ! $x->modalidad_vacaciones)->count();
                @endphp
                <div class="d-flex flex-wrap align-items-center px-3 py-2 border-bottom" id="ausencias-modalidad-bar"
                     data-url-modalidad="{{ route('modalidad_ausencia_empleado_sueldos', ['empleado' => $empleado->id]) }}">
                    <div class="custom-control custom-checkbox mr-3">
                        <input type="checkbox" class="custom-control-input" id="ausencias-solo-sin-modalidad">
                        <label class="custom-control-label small" for="ausencias-solo-sin-modalidad">
                            Solo vacaciones sin Plus/Adelanto
                            <span class="badge badge-warning">{{ $vacacionesSinModalidad }}</span>
                        </label>
                    </div>
                    @if ($puedeEditar)
                        <span class="small text-muted mr-1">Asignar a las tildadas:</span>
                        <select id="ausencias-modalidad-masiva" class="form-control form-control-sm mr-1" style="width:auto;">
                            @foreach (Empleado_Ausencia_Sueldos::MODALIDADES_VACACIONES as $cod => $lab)
                                <option value="{{ $cod }}">{{ $lab }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="btn btn-outline-primary btn-sm" id="btn-modalidad-masiva">
                            <i class="fa fa-check"></i> Aplicar
                        </button>
                    @endif
                </div>
                <div class="table-responsive ausencias-scroll mb-0" style="max-height: 320px;">
                    <table class="table table-sm table-bordered table-hover mb-0" id="tabla-ausencias-empleado">
                        <thead style="background-color:#85C1E9; color:#17202A;">
                            <tr>
                                @if ($puedeEditar)
                                    <th style="width:30px"><input type="checkbox" id="ausencias-check-todas" title="Tildar las vacaciones visibles"></th>
                                @endif
                                <th>Tipo</th>
                                <th>Plus/Adelanto</th>
                                <th title="Salida de vacempl, la que se programó">Fecha programada</th>
                                <th title="Salida de vacreal. Puede cambiar si se enferma u otro motivo">Fecha real</th>
                                <th>Hasta</th>
                                <th class="text-right">Días</th>
                                <th>Imputa</th>
                                <th>Estado</th>
                                <th>Observación</th>
                                <th style="width:70px">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($ausencias as $a)
                                @php
                                    $ausenciaData = [
                                        'id' => $a->id,
                                        'tipo_ausencia_id' => $a->tipo_ausencia_id,
                                        'anio_imputacion' => $a->anio_imputacion,
                                        'fecha_desde' => optional($a->fecha_desde)->format('Y-m-d'),
                                        'fecha_hasta' => optional($a->fecha_hasta)->format('Y-m-d'),
                                        'fecha_programada' => optional($a->fecha_programada)->format('Y-m-d'),
                                        'fecha_real' => optional($a->fecha_real)->format('Y-m-d'),
                                        'dias' => (float) $a->dias,
                                        'tipo_dias' => $a->tipo_dias,
                                        'modalidad_vacaciones' => $a->modalidad_vacaciones,
                                        'estado' => $a->estado,
                                        'observacion' => $a->observacion,
                                        'url' => route('actualizar_ausencia_empleado_sueldos', ['id' => $a->id]),
                                    ];
                                    $esVacacionFila = $a->tipo && $a->tipo->esVacaciones();
                                    $sinModalidadFila = $esVacacionFila && ! $a->modalidad_vacaciones;
                                    $labModalidad = ($esVacacionFila && $a->modalidad_vacaciones)
                                        ? (Empleado_Ausencia_Sueldos::MODALIDADES_VACACIONES[(int) $a->modalidad_vacaciones] ?? '—')
                                        : '—';
                                @endphp
                                <tr data-ausencia-id="{{ $a->id }}" data-vacaciones="{{ $esVacacionFila ? 1 : 0 }}" data-sin-modalidad="{{ $sinModalidadFila ? 1 : 0 }}">
                                    @if ($puedeEditar)
                                        <td class="text-center">
                                            @if ($esVacacionFila)
                                                <input type="checkbox" class="ausencia-check-modalidad" value="{{ $a->id }}">
                                            @endif
                                        </td>
                                    @endif
                                    <td>{{ $a->tipo->nombre ?? '—' }}</td>
                                    <td>
                                        @if ($sinModalidadFila)
                                            <span class="badge badge-warning">Sin definir</span>
                                        @else
                                            {{ $labModalidad }}
                                        @endif
                                    </td>
                                    @php
                                        $prog = optional($a->fecha_programada)->format('d/m/Y');
                                        $real = optional($a->fecha_real)->format('d/m/Y');
                                        $distintas = $prog !== '' && $real !== '' && $prog !== $real;
                                    @endphp
                                    <td>{{ $prog !== '' ? $prog : '—' }}</td>
                                    <td class="{{ $distintas ? 'text-danger font-weight-bold' : '' }}" @if($distintas) title="La salida real no es la programada" @endif>{{ $real !== '' ? $real : '—' }}</td>
                                    <td>{{ optional($a->fecha_hasta)->format('d/m/Y') }}</td>
                                    <td class="text-right">{{ number_format((float) $a->dias, 2, ',', '.') }}</td>
                                    <td>{{ $a->anio_imputacion ?? '—' }}</td>
                                    <td><span class="badge badge-{{ $badgeEstado[$a->estado] ?? 'secondary' }}">{{ $estados[$a->estado] ?? $a->estado }}</span></td>
                                    <td>{{ $a->observacion }}</td>
                                    <td class="text-nowrap">
                                        @if ($puedeEditar)
                                            <button type="button" class="btn-accion-tabla btn-editar-ausencia tooltipsC" title="Editar"
                                                    data-ausencia='@json($ausenciaData)'>
                                                <i class="fa fa-edit"></i>
                                            </button>
                                            <button type="button" class="btn-accion-tabla btn-eliminar-ausencia tooltipsC" title="Eliminar"
                                                    data-url="{{ route('eliminar_ausencia_empleado_sueldos', ['id' => $a->id]) }}">
                                                <i class="fa fa-times-circle text-danger"></i>
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-3">
                                        Sin eventos. Abrí <strong>Registrar ausencia</strong>, completá el formulario y pulsá
                                        <strong>Guardar ausencia</strong>; aparece acá.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @if ($puedeEditar)
        <div class="card card-outline card-primary mb-0">
            <div class="card-header py-2 d-flex align-items-center justify-content-between ausencias-toggle collapsed"
                 data-toggle="collapse" data-target="#ausencias-seccion-form" role="button" aria-expanded="false">
                <h6 class="card-title mb-0" id="ausencia-form-titulo">Registrar ausencia</h6>
                <i class="fa fa-chevron-up text-muted"></i>
            </div>
            <div id="ausencias-seccion-form" class="collapse">
                <div class="card-body">
                    <div id="form-ausencia" data-url-crear="{{ route('guardar_ausencia_empleado_sueldos', ['empleado' => $empleado->id]) }}">
                        <input type="hidden" id="ausencia_id" value="">
                        <div class="form-row">
                            <div class="form-group col-md-3">
                                <label class="small mb-1">Tipo de ausencia</label>
                                <select id="ausencia_tipo" class="form-control form-control-sm" required
                                        data-tipos='@json($tipos->map(fn ($t) => ["id" => $t->id, "tipo_dias" => $t->tipo_dias, "vacaciones" => $t->esVacaciones()])->values())'>
                                    @foreach ($tipos as $t)
                                        <option value="{{ $t->id }}" data-tipo-dias="{{ $t->tipo_dias }}" data-vacaciones="{{ $t->esVacaciones() ? 1 : 0 }}">{{ $t->nombre }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-2" id="ausencia_modalidad_wrap">
                                <label class="small mb-1">Plus / Adelanto</label>
                                <select id="ausencia_modalidad" class="form-control form-control-sm">
                                    @foreach (Empleado_Ausencia_Sueldos::MODALIDADES_VACACIONES as $cod => $lab)
                                        <option value="{{ $cod }}" {{ (int) $cod === Empleado_Ausencia_Sueldos::MODALIDAD_VACACIONES_PLUS ? 'selected' : '' }}>{{ $lab }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-2">
                                <label class="small mb-1" title="Inicio del tramo que usa la liquidación">Desde</label>
                                <input type="date" id="ausencia_desde" class="form-control form-control-sm" required>
                            </div>
                            <div class="form-group col-md-2">
                                <label class="small mb-1">Hasta</label>
                                <input type="date" id="ausencia_hasta" class="form-control form-control-sm" required>
                            </div>
                            <div class="form-group col-md-1">
                                <label class="small mb-1">Días</label>
                                <select id="ausencia_tipo_dias" class="form-control form-control-sm">
                                    <option value="corridos">Corr.</option>
                                    <option value="habiles">Háb.</option>
                                </select>
                            </div>
                            <div class="form-group col-md-2">
                                <label class="small mb-1">Días (auto)</label>
                                <input type="number" step="0.5" min="0" id="ausencia_dias" class="form-control form-control-sm" placeholder="Auto">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-2">
                                <label class="small mb-1" title="Salida programada (vacempl)">Fecha programada</label>
                                <input type="date" id="ausencia_programada" class="form-control form-control-sm">
                            </div>
                            <div class="form-group col-md-2">
                                <label class="small mb-1" title="Salida real (vacreal). Vacío si todavía no se movió">Fecha real</label>
                                <input type="date" id="ausencia_real" class="form-control form-control-sm">
                            </div>
                            <div class="form-group col-md-2">
                                <label class="small mb-1">Imputa período</label>
                                <input type="number" id="ausencia_anio" class="form-control form-control-sm" min="1990" max="2100" placeholder="{{ $anioActual }}">
                            </div>
                            <div class="form-group col-md-3">
                                <label class="small mb-1">Estado</label>
                                <select id="ausencia_estado" class="form-control form-control-sm">
                                    @foreach ($estados as $val => $label)
                                        <option value="{{ $val }}" {{ $val === 'tomada' ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-7">
                                <label class="small mb-1">Observación</label>
                                <input type="text" id="ausencia_obs" class="form-control form-control-sm" maxlength="255">
                            </div>
                        </div>
                        <div class="text-right">
                            <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="btn-cancelar-ausencia">Cancelar edición</button>
                            <button type="button" class="btn btn-success btn-sm" id="btn-guardar-ausencia">
                                <i class="fa fa-save"></i> Guardar ausencia
                            </button>
                        </div>
                        <p class="text-muted small mt-2 mb-0">
                            Se guarda solo la ausencia (AJAX), no el legajo completo. Aparece en la grilla de arriba.
                            <strong>Fecha programada</strong> es la salida de Anita (vacempl).
                            <strong>Fecha real</strong> es la de vacreal: si se enferma u otro motivo, puede ser otro día y queda en rojo.
                            <strong>Desde / Hasta</strong> es el tramo que usa la liquidación; no se mueve solo.
                            Solo <strong>Tomada</strong> y <strong>Liquidada</strong> descuentan del saldo de vacaciones.
                            Al cerrar la corrida de vacaciones, los tramos que entraron pasan a Liquidada.
                            Si se reabre o se anula, vuelven a Tomada.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
