@extends("theme.$theme.layout")

@section('titulo')
    Calendario impositivo · Mis tareas
@endsection

@section('styles')
<style>
.cal-imp-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:4px}
.cal-imp-ch{text-align:center;font-size:11px;color:#6c757d;padding:2px 0 6px;text-transform:uppercase}
.cal-imp-cc{min-height:86px;border:1px solid #dee2e6;border-radius:5px;padding:5px;cursor:pointer;background:#fff;overflow:hidden}
.cal-imp-cc:hover{border-color:#adb5bd}
.cal-imp-cc.vacia{border:0;background:transparent;cursor:default}
.cal-imp-cc.finde{background:#f8f9fa}
.cal-imp-cc.fer{background:#fdf1f1}
.cal-imp-cc.hoy{border-color:#2a6496}
.cal-imp-cc.sel{border-color:#2a6496;box-shadow:0 0 0 2px #d7e6f3}
.cal-imp-cn{font-size:11px;color:#6c757d;margin-bottom:3px}
.cal-imp-pill{font-size:11px;padding:2px 6px;border-radius:3px;margin-bottom:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cal-imp-pend{background:#fff4d6;color:#7a5600}
.cal-imp-over{background:#fbe2e2;color:#9b2c2c}
.cal-imp-done{background:#e2f4e2;color:#1d6b1d;text-decoration:line-through}
.cal-imp-task{display:flex;align-items:center;gap:14px;padding:11px 4px;border-bottom:1px solid #f0f2f5}
.cal-imp-task:last-child{border-bottom:0}
.cal-imp-chk{width:24px;height:24px;border-radius:50%;border:2px solid #b8c2cc;display:flex;align-items:center;justify-content:center;cursor:pointer;color:transparent;font-weight:700;font-size:13px;flex-shrink:0}
.cal-imp-chk:hover{border-color:#0ca30c}
.cal-imp-chk.on{background:#0ca30c;border-color:#0ca30c;color:#fff}
.cal-imp-task.done .nom{text-decoration:line-through;opacity:.55}
</style>
@endsection

@section('contenido')
@php
    use App\Support\Contable\CalendarioImpositivoPeriodoSupport as Periodo;
    use App\Models\Contable\Calendario_Impositivo_Tarea;
    $kpiSvc = app(\App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoKpiService::class);
    $hechas = $tareas->where('estado', Calendario_Impositivo_Tarea::ESTADO_DONE)->count();
    [$m, $a] = [Periodo::mes($periodo), Periodo::anio($periodo)];
    $pri = \Carbon\Carbon::create($a, $m, 1)->dayOfWeek;
    $nd = \Carbon\Carbon::create($a, $m, 1)->daysInMonth;
    $motivosJs = $motivosDemora->map(fn ($x) => [
        'id' => $x->id,
        'nombre' => $x->nombre,
        'requiere_obs' => (bool) $x->requiere_obs,
        'inmediato' => (bool) $x->cuenta_fallo_inmediato,
    ])->values();
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @include('contable.calendario_impositivo.partials.nav')

        <div class="card card-info">
            <div class="card-header d-flex align-items-center flex-wrap">
                <h3 class="card-title mb-0">Mis tareas · {{ Periodo::etiqueta($periodo) }}</h3>
                <div class="card-tools ml-auto d-flex align-items-center" style="gap:8px">
                    @if ($colaboradoras->isNotEmpty())
                        <form method="get" class="form-inline mb-0">
                            <select name="usuario_id" class="form-control form-control-sm" onchange="this.form.submit()">
                                @foreach ($colaboradoras as $c)
                                    <option value="{{ $c->usuario_id }}" @selected((int)$usuarioId === (int)$c->usuario_id)>
                                        {{ $c->hoja_nombre }}
                                    </option>
                                @endforeach
                            </select>
                            <input type="hidden" name="periodo" value="{{ $periodo }}">
                        </form>
                    @endif
                    <form method="get" class="form-inline mb-0">
                        <select name="periodo" class="form-control form-control-sm" onchange="this.form.submit()">
                            @forelse ($periodos as $p)
                                <option value="{{ $p }}" @selected($p === $periodo)>{{ Periodo::etiqueta($p) }}</option>
                            @empty
                                <option value="{{ $periodo }}">{{ Periodo::etiqueta($periodo) }}</option>
                            @endforelse
                        </select>
                        @if (request('usuario_id'))
                            <input type="hidden" name="usuario_id" value="{{ request('usuario_id') }}">
                        @endif
                    </form>
                </div>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3">{{ $hechas }} de {{ $tareas->count() }} completadas</p>

                <div class="cal-imp-grid mb-3">
                    @foreach (['Dom','Lun','Mar','Mié','Jue','Vie','Sáb'] as $ch)
                        <div class="cal-imp-ch">{{ $ch }}</div>
                    @endforeach
                    @for ($i = 0; $i < $pri; $i++)
                        <div class="cal-imp-cc vacia"></div>
                    @endfor
                    @for ($d = 1; $d <= $nd; $d++)
                        @php
                            $ds = sprintf('%04d-%02d-%02d', $a, $m, $d);
                            $wd = \Carbon\Carbon::create($a, $m, $d)->dayOfWeek;
                            $dt = $tareas->filter(fn ($t) => $t->dia_asignado?->toDateString() === $ds);
                            $fer = isset($feriados[$ds]);
                            $cls = ($wd % 6 === 0 ? ' finde' : '').($fer ? ' fer' : '').($ds === $hoy ? ' hoy' : '').($ds === $diaSel ? ' sel' : '');
                        @endphp
                        <div class="cal-imp-cc{{ $cls }}" onclick="location.href='{{ route('calendario_impositivo_mis_tareas', array_filter(['periodo'=>$periodo,'usuario_id'=>request('usuario_id'),'dia'=>$diaSel===$ds?null:$ds])) }}'">
                            <div class="cal-imp-cn">{{ $d }}@if($fer) <span class="text-danger">feriado</span>@endif</div>
                            @foreach ($dt->take(3) as $t)
                                @php
                                    $ef = $t->diaAsignadoEfectivo();
                                    $enMed = ! $medirDesde || ! $ef || $ef >= $medirDesde;
                                    $est = $t->estado === 'done' ? 'done' : (($enMed && $ef < $hoy) ? 'over' : 'pend');
                                @endphp
                                <div class="cal-imp-pill cal-imp-{{ $est }}" title="{{ $t->nombre }}">{{ $t->nombre }}</div>
                            @endforeach
                            @if ($dt->count() > 3)
                                <div class="small text-muted">+{{ $dt->count() - 3 }}</div>
                            @endif
                        </div>
                    @endfor
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">
                        @if ($diaSel)
                            Tareas del {{ \Carbon\Carbon::parse($diaSel)->format('d/m') }}
                        @else
                            Todas las tareas del mes
                        @endif
                    </h5>
                    @if ($diaSel)
                        <a href="{{ route('calendario_impositivo_mis_tareas', array_filter(['periodo'=>$periodo,'usuario_id'=>request('usuario_id')])) }}">ver todo el mes</a>
                    @endif
                </div>

                @php $lista = $diaSel ? $tareas->filter(fn ($t) => $t->dia_asignado?->toDateString() === $diaSel) : $tareas; @endphp
                <div class="border rounded px-3">
                    @forelse ($lista as $t)
                        @php
                            $done = $t->estado === 'done';
                            $ef = $t->diaAsignadoEfectivo();
                            $enMedicion = ! $medirDesde || ! $ef || $ef >= $medirDesde;
                            $tarde = $enMedicion && $ef && $ef < $hoy;
                            $atraso = $tarde ? $kpiSvc->atrasoHabilesTarea($t, $hoy) : 0;
                            if ($done) {
                                $cierreDia = $t->cerrado_at?->toDateString();
                                $tag = ($enMedicion && $cierreDia && $ef && $cierreDia > $ef)
                                    ? ['Hecha tarde ('.$t->cerrado_at->format('d/m').')','danger']
                                    : ['Hecha '.$t->cerrado_at?->format('d/m'),'success'];
                            } elseif ($tarde) {
                                $tag = ['Atrasada '.$atraso.' d','danger'];
                            } elseif ($ef === $hoy) {
                                $tag = ['Hoy','info'];
                            } else {
                                $tag = ['Pendiente','secondary'];
                            }
                            $motTxt = '';
                            if ($t->motivoDemora) {
                                $estDem = match ($t->demora_estado) {
                                    'propia' => 'Sin justificar',
                                    'pendiente' => 'Pendiente',
                                    'aprobado' => 'Aprobado',
                                    'rechazado' => 'Rechazado',
                                    default => '',
                                };
                                $motTxt = $t->motivoDemora->nombre.($estDem ? ' · '.$estDem : '');
                            }
                        @endphp
                        <div class="cal-imp-task {{ $done ? 'done' : '' }}"
                             data-id="{{ $t->id }}"
                             data-nombre="{{ e($t->nombre) }}"
                             data-tarde="{{ $tarde && ! $done ? '1' : '0' }}"
                             data-asignada="{{ $t->dia_asignado?->format('d/m') }}"
                             data-atraso="{{ $atraso }}">
                            <div class="cal-imp-chk {{ $done ? 'on' : '' }}"
                                 onclick="calImpToggle({{ $t->id }}, {{ $done ? 'true' : 'false' }})"
                                 title="{{ $done ? 'Deshacer' : 'Marcar hecha' }}">✓</div>
                            <div style="width:46px" class="text-muted small">{{ $t->dia_asignado?->format('d/m') }}</div>
                            <div class="flex-grow-1">
                                <div class="nom">{{ $t->nombre }}</div>
                                <div class="small text-muted">
                                    {{ $t->vencimiento ? 'Vto '.$t->vencimiento->format('d/m') : 'Sin vto' }}
                                    @if ($done)
                                        · {{ $t->tipo_cierre === 'payment' ? 'con pago' : 'Pres. '.$t->nro_presentacion }}
                                    @endif
                                    @if ($motTxt)
                                        · {{ $motTxt }}
                                    @endif
                                </div>
                            </div>
                            <span class="badge badge-{{ $tag[1] }}">{{ $tag[0] }}</span>
                        </div>
                    @empty
                        <p class="text-muted py-3 mb-0">Sin tareas cargadas.</p>
                    @endforelse
                </div>
                <p class="text-muted small mt-2 mb-0">Al tildar una tarea cuyo día asignado ya pasó, aparece un cartel obligatorio para indicar el motivo de la demora.</p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalCierre" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cierreTitulo">Confirmar cierre de tarea</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning" id="cierreAlert" style="display:none"></div>
                <p class="text-muted" id="cierreNom"></p>
                <input type="hidden" id="cierreId">
                <div class="form-group">
                    <label>Tipo de cierre</label>
                    <select id="cierreTipo" class="form-control" onchange="calImpTipo()">
                        <option value="payment">Con pago</option>
                        <option value="filing">Sin pago (solo presentación)</option>
                    </select>
                </div>
                <div class="form-group" id="rowFil" style="display:none">
                    <label>Nº de presentación *</label>
                    <input id="cierreFil" class="form-control" placeholder="Ej: 202405-00012345">
                </div>
                <div id="cierreJust" style="display:none">
                    <div class="form-group">
                        <label>Motivo de la demora (obligatorio)</label>
                        <select id="cierreMotivo" class="form-control">
                            <option value="">Elegí un motivo…</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Observación <span class="text-muted" id="cierreObsReq">(opcional)</span></label>
                        <textarea id="cierreNotas" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="form-group" id="cierreObsLibre">
                    <label>Observaciones (opcional)</label>
                    <textarea id="cierreNotasLibre" class="form-control" rows="2"></textarea>
                </div>
                <div class="text-danger small" id="cierreErr" style="display:none"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="calImpConfirmar()">Cerrar tarea</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
const MOTIVOS = @json($motivosJs);
function calImpTipo(){ document.getElementById('rowFil').style.display = document.getElementById('cierreTipo').value==='filing' ? 'block' : 'none'; }
function calImpToggle(id, done){
    if (done) {
        if (!confirm('¿Volver a pendiente? Se borran los datos del cierre.')) return;
        fetch(@json(url('contable/calendario-impositivo/tareas')) + '/' + id + '/reabrir', {
            method:'POST', headers:{'X-CSRF-TOKEN':CSRF,'Accept':'application/json'}
        }).then(r=>r.json()).then(d=>{ if(d.ok) location.reload(); else alert(d.mensaje||'Error'); });
        return;
    }
    const row = document.querySelector('.cal-imp-task[data-id="'+id+'"]');
    const tarde = row && row.dataset.tarde === '1';
    document.getElementById('cierreId').value = id;
    document.getElementById('cierreTitulo').textContent = 'Cerrar: ' + (row ? row.dataset.nombre : '');
    document.getElementById('cierreNom').textContent = row ? row.dataset.nombre : '';
    document.getElementById('cierreTipo').value = 'payment';
    document.getElementById('cierreFil').value = '';
    document.getElementById('cierreNotas').value = '';
    document.getElementById('cierreNotasLibre').value = '';
    document.getElementById('cierreErr').style.display = 'none';
    const alertEl = document.getElementById('cierreAlert');
    const just = document.getElementById('cierreJust');
    const libre = document.getElementById('cierreObsLibre');
    if (tarde) {
        alertEl.style.display = 'block';
        alertEl.innerHTML = '<b>Esta tarea está demorada.</b> Estaba asignada al ' + row.dataset.asignada
            + ' (' + row.dataset.atraso + ' días hábiles de atraso). Para cerrarla indicá el motivo. Si es externo, queda pendiente de aprobación; si es demora propia, cuenta como fallo.';
        just.style.display = 'block';
        libre.style.display = 'none';
        const sel = document.getElementById('cierreMotivo');
        sel.innerHTML = '<option value="">Elegí un motivo…</option>' + MOTIVOS.map(m =>
            '<option value="'+m.id+'" data-obs="'+(m.requiere_obs?1:0)+'">'+m.nombre+'</option>'
        ).join('');
    } else {
        alertEl.style.display = 'none';
        just.style.display = 'none';
        libre.style.display = 'block';
    }
    calImpTipo();
    $('#modalCierre').modal('show');
}
document.getElementById('cierreMotivo').addEventListener('change', function(){
    const opt = this.options[this.selectedIndex];
    document.getElementById('cierreObsReq').textContent = opt && opt.dataset.obs === '1' ? '(obligatoria)' : '(opcional)';
});
function calImpConfirmar(){
    const id = document.getElementById('cierreId').value;
    const row = document.querySelector('.cal-imp-task[data-id="'+id+'"]');
    const tarde = row && row.dataset.tarde === '1';
    const err = document.getElementById('cierreErr');
    const motivoId = document.getElementById('cierreMotivo').value;
    const obs = tarde ? document.getElementById('cierreNotas').value : document.getElementById('cierreNotasLibre').value;
    if (tarde && !motivoId) {
        err.textContent = 'Tenés que elegir el motivo de la demora.';
        err.style.display = 'block';
        return;
    }
    const opt = document.getElementById('cierreMotivo').options[document.getElementById('cierreMotivo').selectedIndex];
    if (tarde && opt && opt.dataset.obs === '1' && !obs.trim()) {
        err.textContent = 'Con ese motivo la observación es obligatoria.';
        err.style.display = 'block';
        return;
    }
    const body = {
        tipo_cierre: document.getElementById('cierreTipo').value,
        nro_presentacion: document.getElementById('cierreFil').value,
        observaciones: tarde ? null : obs,
        motivo_demora_id: tarde ? motivoId : null,
        motivo_demora_obs: tarde ? obs : null,
    };
    fetch(@json(url('contable/calendario-impositivo/tareas')) + '/' + id + '/cerrar', {
        method:'POST',
        headers:{'X-CSRF-TOKEN':CSRF,'Accept':'application/json','Content-Type':'application/json'},
        body: JSON.stringify(body)
    }).then(async r=>{
        const d = await r.json();
        if (d.ok) location.reload();
        else { err.textContent = d.mensaje || 'No se pudo cerrar'; err.style.display = 'block'; }
    });
}
</script>
@endsection
