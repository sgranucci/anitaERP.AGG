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
    $hechas = $tareas->where('estado', Calendario_Impositivo_Tarea::ESTADO_DONE)->count();
    [$m, $a] = [Periodo::mes($periodo), Periodo::anio($periodo)];
    $pri = \Carbon\Carbon::create($a, $m, 1)->dayOfWeek; // 0=dom
    $nd = \Carbon\Carbon::create($a, $m, 1)->daysInMonth;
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
                                    $est = $t->estado === 'done' ? 'done' : ($t->dia_asignado?->toDateString() < $hoy ? 'over' : 'pend');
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
                            $plan = $t->dia_asignado?->toDateString();
                            $tag = $done
                                ? (($t->cerrado_at && $t->cerrado_at->toDateString() > $plan)
                                    ? ['Hecha fuera de plan','danger']
                                    : ['Hecha','success'])
                                : ($plan < $hoy ? ['Atrasada','danger'] : ($plan === $hoy ? ['Hoy','info'] : ['Pendiente','secondary']));
                        @endphp
                        <div class="cal-imp-task {{ $done ? 'done' : '' }}" data-id="{{ $t->id }}">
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
                                </div>
                            </div>
                            <span class="badge badge-{{ $tag[1] }}">{{ $tag[0] }}</span>
                        </div>
                    @empty
                        <p class="text-muted py-3 mb-0">Sin tareas cargadas.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal cierre --}}
<div class="modal fade" id="modalCierre" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirmar cierre de tarea</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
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
                <div class="form-group">
                    <label>Observaciones (opcional)</label>
                    <textarea id="cierreNotas" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="calImpConfirmar()">Confirmar cierre</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
function calImpTipo(){ document.getElementById('rowFil').style.display = document.getElementById('cierreTipo').value==='filing' ? 'block' : 'none'; }
function calImpToggle(id, done){
    if (done) {
        if (!confirm('¿Volver a pendiente? Se borran los datos del cierre.')) return;
        fetch(@json(url('contable/calendario-impositivo/tareas')) + '/' + id + '/reabrir', {
            method:'POST', headers:{'X-CSRF-TOKEN':CSRF,'Accept':'application/json'}
        }).then(r=>r.json()).then(d=>{ if(d.ok) location.reload(); else alert(d.mensaje||'Error'); });
        return;
    }
    const row = document.querySelector('.cal-imp-task[data-id="'+id+'"] .nom');
    document.getElementById('cierreId').value = id;
    document.getElementById('cierreNom').textContent = row ? row.textContent : '';
    document.getElementById('cierreTipo').value = 'payment';
    document.getElementById('cierreFil').value = '';
    document.getElementById('cierreNotas').value = '';
    calImpTipo();
    $('#modalCierre').modal('show');
}
function calImpConfirmar(){
    const id = document.getElementById('cierreId').value;
    const body = {
        tipo_cierre: document.getElementById('cierreTipo').value,
        nro_presentacion: document.getElementById('cierreFil').value,
        observaciones: document.getElementById('cierreNotas').value,
    };
    fetch(@json(url('contable/calendario-impositivo/tareas')) + '/' + id + '/cerrar', {
        method:'POST',
        headers:{'X-CSRF-TOKEN':CSRF,'Accept':'application/json','Content-Type':'application/json'},
        body: JSON.stringify(body)
    }).then(async r=>{
        const d = await r.json();
        if (d.ok) location.reload();
        else alert(d.mensaje || 'No se pudo cerrar');
    });
}
</script>
@endsection
