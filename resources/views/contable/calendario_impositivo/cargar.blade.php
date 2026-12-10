@extends("theme.$theme.layout")

@section('titulo')
    Calendario impositivo · Cargar
@endsection

@section('contenido')
@php
    use App\Support\Contable\CalendarioImpositivoPeriodoSupport as Periodo;
    use App\Models\Contable\Calendario_Impositivo_Dia_No_Laborable;
    $feriadosTxt = $diasNoLaborables
        ->whereNull('usuario_id')
        ->pluck('fecha')
        ->map(fn ($f) => \Carbon\Carbon::parse($f)->toDateString())
        ->implode(', ');
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @include('contable.calendario_impositivo.partials.nav')

        <div class="card card-info">
            <div class="card-header"><h3 class="card-title">Subir cronograma</h3></div>
            <div class="card-body">
                <p class="text-muted">Subí <code>Cronograma tareas MM-AAAA.xlsx</code>. Se leen solo las hojas de colaboradoras.</p>
                <form action="{{ route('calendario_impositivo_importar') }}" method="POST" enctype="multipart/form-data" class="mb-3" data-enter-campos="1">
                    @csrf
                    <div class="form-row align-items-end">
                        <div class="form-group col-md-4 mb-2">
                            <label>Archivo</label>
                            <input type="file" name="archivo" accept=".xlsx,.xls" class="form-control-file" required>
                        </div>
                        <div class="form-group col-md-5 mb-2">
                            <label>Modo</label>
                            <div>
                                <label class="mr-3 font-weight-normal">
                                    <input type="radio" name="modo" value="actualizar" checked>
                                    <b>Actualizar</b>: conserva tildes, motivos y aprobaciones
                                </label>
                                <label class="font-weight-normal">
                                    <input type="radio" name="modo" value="reemplazar" @checked(session('periodo_existe'))>
                                    Reemplazar todo: borra los cierres (solo primera carga)
                                </label>
                            </div>
                        </div>
                        <div class="form-group col-md-3 mb-2">
                            @if (session('periodo_existe'))
                                <input type="hidden" name="reemplazar" value="1">
                                <input type="hidden" name="modo" value="reemplazar">
                                <button class="btn btn-warning">Reemplazar {{ Periodo::etiqueta(session('periodo_existe')) }}</button>
                            @else
                                <button class="btn btn-primary">Subir y ver cambios</button>
                            @endif
                        </div>
                    </div>
                </form>

                @if (! empty($preview) && $previewKey)
                    <div class="alert alert-info">
                        <b>Resumen de cambios</b> —
                        {{ count($preview['altas'] ?? []) }} altas,
                        {{ count($preview['mods'] ?? []) }} modificaciones,
                        {{ count($preview['bajas'] ?? []) }} bajas.
                        Se conservan {{ $preview['cierres_conservados'] ?? 0 }} cierres del mes.
                    </div>
                    <table class="table table-sm table-bordered">
                        <thead style="background:#85C1E9;color:#17202A">
                            <tr><th>Tipo</th><th>Tarea</th><th>Cambio</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['altas'] ?? [] as $a)
                                <tr>
                                    <td><span class="badge badge-success">Alta</span></td>
                                    <td>{{ $a['nombre'] }}</td>
                                    <td>Nueva · asignada {{ \Carbon\Carbon::parse($a['dia_asignado'])->format('d/m') }}</td>
                                </tr>
                            @endforeach
                            @foreach ($preview['mods'] ?? [] as $m)
                                <tr>
                                    <td><span class="badge badge-warning">Modificación</span></td>
                                    <td>#{{ $m['tarea_id'] }}</td>
                                    <td>{{ implode(' · ', $m['cambios']) }}</td>
                                </tr>
                            @endforeach
                            @foreach ($preview['bajas'] ?? [] as $b)
                                <tr>
                                    <td><span class="badge badge-danger">Baja</span></td>
                                    <td>{{ $b['nombre'] }}</td>
                                    <td>Ya no está en el archivo → se anula</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <form method="POST" action="{{ route('calendario_impositivo_confirmar_actualizar') }}" data-enter-campos="1">
                        @csrf
                        <input type="hidden" name="preview_key" value="{{ $previewKey }}">
                        <div class="form-group">
                            <label>Motivo de la actualización (obligatorio)</label>
                            <input type="text" name="motivo" class="form-control" required maxlength="500"
                                   placeholder="Ej.: faltaba SIRCREB y se recalibró IVA">
                        </div>
                        <button class="btn btn-success btn-sm">Confirmar cambios</button>
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('calendario_impositivo_cargar', ['periodo' => $periodoEdicion]) }}">Cancelar</a>
                    </form>
                @endif

                <table class="table table-sm table-striped mt-3">
                    <thead>
                        <tr>
                            <th>Período</th>
                            @foreach ($colaboradoras as $c)
                                <th class="text-right">{{ $c->hoja_nombre }}</th>
                            @endforeach
                            <th>Cargado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($cargas as $carga)
                            <tr>
                                <td>
                                    <a href="{{ route('calendario_impositivo_cargar', ['periodo' => $carga->periodo]) }}">
                                        {{ Periodo::etiqueta($carga->periodo) }}
                                    </a>
                                </td>
                                @foreach ($colaboradoras as $c)
                                    @php $s = $stats[$carga->id][$c->hoja_nombre] ?? ['tareas'=>0,'horas'=>0]; @endphp
                                    <td class="text-right">{{ $s['tareas'] }} tareas · {{ rtrim(rtrim(number_format($s['horas'],1,',',''), '0'), ',') }} hs</td>
                                @endforeach
                                <td class="small text-muted">
                                    {{ $carga->usuario->nombre ?? $carga->usuario->usuario ?? '—' }}
                                    · {{ $carga->created_at?->format('d/m/Y H:i') }}
                                    @if ($carga->archivo_nombre)
                                        <br>{{ $carga->archivo_nombre }}
                                    @endif
                                </td>
                                <td class="text-right">
                                    <form action="{{ route('calendario_impositivo_borrar_carga', $carga->id) }}" method="POST"
                                          onsubmit="return confirm('¿Borrar {{ Periodo::etiqueta($carga->periodo) }}?');">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-link btn-sm text-danger p-0">borrar</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ 3 + $colaboradoras->count() }}" class="text-muted text-center">Sin calendarios cargados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card card-outline card-info">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">Tareas del mes · {{ Periodo::etiqueta($periodoEdicion) }}</h3>
                <div class="ml-auto">
                    <form method="get" class="form-inline mb-0">
                        <select name="periodo" class="form-control form-control-sm" onchange="this.form.submit()">
                            @forelse ($periodos as $p)
                                <option value="{{ $p }}" @selected($p === $periodoEdicion)>{{ Periodo::etiqueta($p) }}</option>
                            @empty
                                <option value="{{ $periodoEdicion }}">{{ Periodo::etiqueta($periodoEdicion) }}</option>
                            @endforelse
                        </select>
                    </form>
                </div>
            </div>
            <div class="card-body">
                <button type="button" class="btn btn-primary btn-sm mb-2" onclick="calImpOpenEdit(-1)">+ Agregar tarea</button>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead style="background:#85C1E9;color:#17202A">
                            <tr>
                                <th>Responsable</th><th>Tarea</th><th>Asignada</th><th>Vto legal</th><th>Estado</th><th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($tareasMes as $t)
                                @php
                                    $col = $colaboradoras->firstWhere('usuario_id', $t->usuario_id);
                                    $st = $t->anulada
                                        ? 'Anulada'
                                        : ($t->estado === 'done' ? 'Hecha '.($t->cerrado_at?->format('d/m') ?? '') : 'Abierta');
                                @endphp
                                <tr style="{{ $t->anulada ? 'text-decoration:line-through;color:#999' : '' }}"
                                    data-id="{{ $t->id }}"
                                    data-nombre="{{ e($t->nombre) }}"
                                    data-usuario="{{ $t->usuario_id }}"
                                    data-dia="{{ $t->dia_asignado?->toDateString() }}"
                                    data-vto="{{ $t->vencimiento?->toDateString() }}"
                                    data-horas="{{ $t->horas }}"
                                    data-atrasada="{{ (! $t->anulada && $t->estado !== 'done' && $t->diaAsignadoEfectivo() < now()->toDateString()) ? '1' : '0' }}"
                                    data-orig="{{ $t->diaAsignadoEfectivo() }}">
                                    <td>{{ $col->hoja_nombre ?? ($t->usuario->nombre ?? '—') }}</td>
                                    <td>{{ $t->nombre }}</td>
                                    <td>
                                        {{ $t->dia_asignado?->format('d/m') }}
                                        @if ($t->dia_asignado_original)
                                            <span class="text-muted small">(orig. {{ $t->dia_asignado_original->format('d/m') }})</span>
                                        @endif
                                    </td>
                                    <td>{{ $t->vencimiento?->format('d/m') ?? '—' }}</td>
                                    <td>{{ $st }}</td>
                                    <td>
                                        @if (! $t->anulada)
                                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="calImpOpenEdit({{ $t->id }})">Editar</button>
                                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="calImpAnular({{ $t->id }})">Anular</button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-muted text-center">Sin tareas en este período.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card card-outline card-secondary">
            <div class="card-header"><h3 class="card-title">Historial de cambios · {{ Periodo::etiqueta($periodoEdicion) }}</h3></div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Fecha</th><th>Usuario</th><th>Tarea</th><th>Cambio</th><th>Motivo</th></tr></thead>
                    <tbody>
                        @forelse ($historial as $h)
                            <tr>
                                <td>{{ $h->created_at?->format('d/m H:i') }}</td>
                                <td>{{ $h->usuario->usuario ?? $h->usuario_id }}</td>
                                <td>{{ $h->tarea->nombre ?? '—' }}</td>
                                <td>{{ $h->cambio }}</td>
                                <td>{{ $h->motivo }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted text-center">Sin cambios registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card card-secondary">
            <div class="card-header"><h3 class="card-title">Días no laborables y medición</h3></div>
            <div class="card-body">
                <form action="{{ route('calendario_impositivo_guardar_dias') }}" method="POST" data-enter-campos="1">
                    @csrf
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label>Medir desde</label>
                            <input type="date" name="medir_desde" class="form-control" value="{{ $medirDesde }}">
                            <small class="text-muted">Tareas/SP anteriores no cuentan en KPI.</small>
                        </div>
                        <div class="form-group col-md-2">
                            <label>Horas/día</label>
                            <input type="number" step="0.5" min="1" max="24" name="horas_dia" class="form-control" value="{{ $horasDia }}">
                        </div>
                        <div class="form-group col-md-6">
                            <label>Emails referentes (alertas demora)</label>
                            <input type="text" name="alertas_referente_emails" class="form-control"
                                   value="{{ $alertasReferenteEmails }}"
                                   placeholder="mail1@empresa.com, mail2@empresa.com">
                            <small class="text-muted">Vacío = no se envía el mail a referentes.</small>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Feriados y empresa cerrada (AAAA-MM-DD, separados por coma)</label>
                        <input type="text" name="feriados" class="form-control" value="{{ $feriadosTxt }}">
                    </div>
                    @foreach ($colaboradoras as $c)
                        @php
                            $txt = $diasNoLaborables
                                ->where('usuario_id', $c->usuario_id)
                                ->where('tipo', Calendario_Impositivo_Dia_No_Laborable::NO_TRABAJA)
                                ->pluck('fecha')
                                ->map(fn ($f) => \Carbon\Carbon::parse($f)->toDateString())
                                ->implode(', ');
                        @endphp
                        <div class="form-group">
                            <label>{{ $c->hoja_nombre }} · vacaciones / licencias / feriado provincial</label>
                            <input type="text" name="no_trabaja[{{ $c->usuario_id }}]" class="form-control" value="{{ $txt }}">
                        </div>
                    @endforeach
                    <button class="btn btn-primary btn-sm">Guardar</button>
                </form>
            </div>
        </div>

        <div class="card card-secondary">
            <div class="card-header"><h3 class="card-title">Equivalencia hoja Excel → usuario</h3></div>
            <div class="card-body">
                <table class="table table-sm">
                    <thead><tr><th>Hoja</th><th>Usuario</th><th>Activo</th></tr></thead>
                    <tbody>
                        @foreach ($colaboradoras as $c)
                            <tr>
                                <td>{{ $c->hoja_nombre }}</td>
                                <td>{{ $c->usuario->usuario ?? $c->usuario_id }} · {{ $c->usuario->nombre ?? '' }}</td>
                                <td>{{ $c->activo ? 'Sí' : 'No' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <form action="{{ route('calendario_impositivo_guardar_colaboradora') }}" method="POST" class="form-row align-items-end" data-enter-campos="1">
                    @csrf
                    <div class="form-group col-md-3">
                        <label>Hoja</label>
                        <input name="hoja_nombre" class="form-control" required>
                    </div>
                    <div class="form-group col-md-4">
                        <label>Usuario</label>
                        <select name="usuario_id" class="form-control" required>
                            @foreach ($usuarios as $u)
                                <option value="{{ $u->id }}">{{ $u->usuario }} — {{ $u->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        <button class="btn btn-outline-primary btn-sm">Agregar / actualizar</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-secondary">
            <div class="card-header"><h3 class="card-title">Parámetros de SP (concepto → responsable / excepción)</h3></div>
            <div class="card-body table-responsive">
                <table class="table table-sm table-striped">
                    <thead>
                        <tr>
                            <th>Orden</th><th>Patrón en concepto</th><th>Excepción</th><th>Responsable</th><th>Activo</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($spParams as $p)
                            <tr>
                                <td>{{ $p->orden }}</td>
                                <td>{{ $p->concepto_patron }}</td>
                                <td>{{ $p->es_excepcion ? 'Sí' : 'No' }}</td>
                                <td>{{ $p->usuario_id ? ($p->usuario->nombre ?? $p->usuario->usuario) : 'Sin responsable' }}</td>
                                <td>{{ $p->activo ? 'Sí' : 'No' }}</td>
                                <td>
                                    <form action="{{ route('calendario_impositivo_eliminar_sp', $p->id) }}" method="POST"
                                          onsubmit="return confirm('¿Eliminar?');">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-link btn-sm text-danger p-0">×</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <form action="{{ route('calendario_impositivo_guardar_sp') }}" method="POST" class="form-row align-items-end" data-enter-campos="1">
                    @csrf
                    <div class="form-group col-md-3">
                        <label>Patrón</label>
                        <input name="concepto_patron" class="form-control" required>
                    </div>
                    <div class="form-group col-md-2">
                        <label>Orden</label>
                        <input type="number" name="orden" class="form-control" value="100">
                    </div>
                    <div class="form-group col-md-3">
                        <label>Responsable</label>
                        <select name="usuario_id" class="form-control">
                            <option value="">Sin responsable</option>
                            @foreach ($usuarios as $u)
                                <option value="{{ $u->id }}">{{ $u->nombre ?: $u->usuario }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        <div class="form-check mt-4">
                            <input type="checkbox" name="es_excepcion" value="1" class="form-check-input" id="exc">
                            <label class="form-check-label" for="exc">Excepción SP día vto</label>
                        </div>
                    </div>
                    <div class="form-group col-md-2">
                        <button class="btn btn-outline-primary btn-sm">Agregar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalEditTarea" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('calendario_impositivo_guardar_tarea') }}" class="modal-content" data-enter-campos="1">
            @csrf
            <input type="hidden" name="id" id="e-id">
            <input type="hidden" name="periodo" value="{{ $periodoEdicion }}">
            <div class="modal-header">
                <h5 class="modal-title" id="e-t">Editar tarea</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning" id="e-alert" style="display:none"></div>
                <div class="form-group">
                    <label>Tarea</label>
                    <input class="form-control" name="nombre" id="e-n" required>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Responsable</label>
                        <select class="form-control" name="usuario_id" id="e-p" required>
                            @foreach ($colaboradoras as $c)
                                <option value="{{ $c->usuario_id }}">{{ $c->hoja_nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        <label>Día asignado</label>
                        <input type="date" class="form-control" name="dia_asignado" id="e-a" required>
                    </div>
                    <div class="form-group col-md-3">
                        <label>Vto legal</label>
                        <input type="date" class="form-control" name="vencimiento" id="e-v">
                    </div>
                </div>
                <div class="form-group">
                    <label>Horas</label>
                    <input type="number" step="0.25" min="0" max="24" class="form-control" name="horas" id="e-h" value="0">
                </div>
                <div class="form-group">
                    <label>Motivo del cambio (obligatorio)</label>
                    <input class="form-control" name="motivo" id="e-m" required maxlength="500"
                           placeholder="Ej.: faltó cargar el vto / ARBA prorrogó">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success">Guardar</button>
            </div>
        </form>
    </div>
</div>

<form id="form-anular" method="POST" style="display:none">
    @csrf
    <input type="hidden" name="motivo" id="anular-motivo">
</form>
@endsection

@section('scripts')
<script>
function calImpOpenEdit(id) {
    const alertEl = document.getElementById('e-alert');
    document.getElementById('e-m').value = '';
    if (id < 0) {
        document.getElementById('e-t').textContent = 'Agregar tarea';
        document.getElementById('e-id').value = '';
        document.getElementById('e-n').value = '';
        document.getElementById('e-a').value = '';
        document.getElementById('e-v').value = '';
        document.getElementById('e-h').value = '0';
        alertEl.style.display = 'none';
    } else {
        const tr = document.querySelector('tr[data-id="'+id+'"]');
        if (!tr) return;
        document.getElementById('e-t').textContent = 'Editar tarea';
        document.getElementById('e-id').value = id;
        document.getElementById('e-n').value = tr.dataset.nombre;
        document.getElementById('e-p').value = tr.dataset.usuario;
        document.getElementById('e-a').value = tr.dataset.dia;
        document.getElementById('e-v').value = tr.dataset.vto || '';
        document.getElementById('e-h').value = tr.dataset.horas || '0';
        if (tr.dataset.atrasada === '1') {
            alertEl.style.display = 'block';
            alertEl.innerHTML = '<b>Esta tarea ya está atrasada.</b> Podés moverle la fecha, pero el atraso acumulado se sigue midiendo contra el día original ('+tr.dataset.orig+').';
        } else {
            alertEl.style.display = 'none';
        }
    }
    $('#modalEditTarea').modal('show');
}
function calImpAnular(id) {
    const m = prompt('Motivo de la anulación (obligatorio):');
    if (!m) return;
    const f = document.getElementById('form-anular');
    f.action = @json(url('contable/calendario-impositivo/tareas')) + '/' + id + '/anular';
    document.getElementById('anular-motivo').value = m;
    f.submit();
}
</script>
@endsection
