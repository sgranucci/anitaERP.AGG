@extends("theme.$theme.layout")

@section('titulo')
    Calendario impositivo · Tablero KPI
@endsection

@section('styles')
<style>
.cal-kpi-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:20px}
.cal-kpi-tile{background:#fcfcfb;border:1px solid #e4e4e0;border-radius:8px;padding:16px}
.cal-kpi-tile .lab{font-size:13px;font-weight:600}
.cal-kpi-tile .meta2{font-size:12px;color:#6c757d;min-height:36px}
.cal-kpi-tile .big{font-size:36px;font-weight:600;line-height:1.1;margin:8px 0 2px;font-variant-numeric:tabular-nums}
.cal-kpi-est{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;margin-top:6px}
.cal-kpi-est b{width:18px;height:18px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#fff;font-size:11px}
.cal-kpi-est.ok b{background:#0ca30c}.cal-kpi-est.mal b{background:#d03b3b}
.cal-kpi-est.inf b,.cal-kpi-est.cur b{background:#7a9cc0}
.cal-kpi-pers{margin-top:12px;padding-top:10px;border-top:1px solid #e4e4e0}
.cal-kpi-pers div{display:flex;justify-content:space-between;font-size:13px;margin:4px 0}
.cal-kpi-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px}
.cal-kpi-dot.ok{background:#0ca30c}.cal-kpi-dot.mal{background:#d03b3b}
.cal-kpi-dot.inf,.cal-kpi-dot.cur{background:#7a9cc0}
.cal-kpi-minis{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:16px}
.cal-kpi-bars{display:flex;align-items:flex-end;gap:8px;height:100px;border-bottom:1px solid #e4e4e0;margin-bottom:18px}
.cal-kpi-bc{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;max-width:46px;height:100%}
.cal-kpi-bb{width:100%;background:#2a6496;border-radius:4px 4px 0 0}
.cal-kpi-bb.cur{background:#b7cde2}
</style>
@endsection

@section('contenido')
@php
    use App\Support\Contable\CalendarioImpositivoPeriodoSupport as Periodo;
    use App\Models\Contable\Calendario_Impositivo_Motivo;
    $x = $tablero['Sector'];
    $kpi = app(\App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoKpiService::class);
    $diasSvc = app(\App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoDiasHabilesService::class);
    $EST = ['ok'=>['✓','En meta'],'mal'=>['✕','Fuera de meta'],'inf'=>['i','Informativo'],'cur'=>['…','Mes en curso']];
    $estAv = $kpi->estadoAvance($x, $cerrado);
    $pend = $x['total'] - $x['hechas'];
    $pctAv = $kpi->pct((float)$x['hechas'], (float)$x['total']);
    $pctRut = $kpi->pct((float)$x['hs'], (float)$x['cap']);
    $hsDia = $x['dias'] > 0 ? number_format($x['hs'] / $x['dias'], 1, ',', '') : '0';
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @include('contable.calendario_impositivo.partials.nav')

        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap:12px">
            <div>
                <h3 class="mb-0">Tablero de gestión · {{ Periodo::etiqueta($periodo) }}</h3>
                <div class="text-muted small">
                    @if ($cerrado)
                        Mes cerrado
                    @else
                        Mes en curso · datos al {{ $corte->format('d/m') }}
                    @endif
                    @if ($medirDesde && Periodo::desdeFecha($medirDesde) === $periodo)
                        · Medición desde {{ $medirDesde->format('d/m') }}
                    @endif
                </div>
            </div>
            <div class="d-flex align-items-center" style="gap:8px">
                <form method="get" class="mb-0">
                    <select name="periodo" class="form-control" onchange="this.form.submit()">
                        @forelse ($periodos as $p)
                            <option value="{{ $p }}" @selected($p === $periodo)>{{ Periodo::etiqueta($p) }}</option>
                        @empty
                            <option value="{{ $periodo }}">{{ Periodo::etiqueta($periodo) }}</option>
                        @endforelse
                    </select>
                </form>
                <a class="btn btn-outline-secondary" href="{{ route('calendario_impositivo_exportar', ['periodo' => $periodo]) }}">
                    Exportar a Excel
                </a>
            </div>
        </div>

        <div class="cal-kpi-tiles">
            @php
                $tiles = [
                    [
                        'lab' => 'Pagos fuera de término',
                        'desc' => 'Pagados o presentados después del vencimiento legal',
                        'meta' => 'meta 0',
                        'est' => $kpi->estadoFuera($x),
                        'big' => $x['fuera']->count(),
                        'det' => 'de '.$x['con_vto'].' vencimientos del mes',
                        'pers' => fn ($k) => [$kpi->estadoFuera($k), $k['fuera']->count()],
                    ],
                    [
                        'lab' => 'Tareas fuera de término',
                        'desc' => 'Cerradas tarde o vencidas sin cerrar (día asignado pasado)',
                        'meta' => 'meta 0',
                        'est' => $kpi->estadoPlan($x),
                        'big' => $x['fuera_plan']->count(),
                        'det' => ($x['fallos'] ?? 0).' fallos · de '.$x['total'].' tareas del mes',
                        'pers' => fn ($k) => [$kpi->estadoPlan($k), $k['fuera_plan']->count().' ('.$k['fallos'].' fallos)'],
                    ],
                    [
                        'lab' => 'Pagos pedidos el día del vto',
                        'desc' => 'Tesorería sin margen para pagar',
                        'meta' => 'meta 0',
                        'est' => $kpi->estadoSp($x),
                        'big' => count($x['sp_dia']),
                        'det' => 'de '.$x['sps'].' solicitudes de pago',
                        'pers' => fn ($k) => [$kpi->estadoSp($k), count($k['sp_dia'])],
                    ],
                    [
                        'lab' => 'Avance del mes',
                        'desc' => 'Tareas del calendario completadas',
                        'meta' => $cerrado ? 'meta 100%' : '',
                        'est' => $estAv,
                        'big' => $pctAv === null ? '—' : round($pctAv).'%',
                        'det' => $cerrado && $pend ? "quedaron $pend tareas sin completar" : $x['hechas'].' de '.$x['total'].' tareas',
                        'pers' => function ($k) use ($kpi, $cerrado) {
                            $p = $kpi->pct((float)$k['hechas'], (float)$k['total']);
                            return [$kpi->estadoAvance($k, $cerrado), $p === null ? '—' : round($p).'%'];
                        },
                    ],
                    [
                        'lab' => 'Rutina del calendario',
                        'desc' => 'Parte de la jornada en tareas fijas',
                        'meta' => '',
                        'est' => 'inf',
                        'big' => $pctRut === null ? '—' : round($pctRut).'%',
                        'det' => '≈ '.$hsDia.' h por día y persona',
                        'pers' => function ($k) use ($kpi) {
                            $p = $kpi->pct((float)$k['hs'], (float)$k['cap']);
                            $hd = $k['dias'] > 0 ? number_format($k['hs'] / $k['dias'], 1, ',', '') : '0';
                            return ['inf', ($p === null ? '—' : round($p).'%').' · '.$hd.' h/día'];
                        },
                    ],
                ];
            @endphp
            @foreach ($tiles as $tile)
                <div class="cal-kpi-tile">
                    <div class="lab">{{ $tile['lab'] }}</div>
                    <div class="meta2">{{ $tile['desc'] }}</div>
                    <div class="big">{{ $tile['big'] }}</div>
                    <div class="small text-muted">{{ $tile['det'] }}</div>
                    <div class="cal-kpi-est {{ $tile['est'] }}">
                        <b>{{ $EST[$tile['est']][0] }}</b>{{ $EST[$tile['est']][1] }}
                        @if ($tile['meta'])
                            <span class="text-muted font-weight-normal"> · {{ $tile['meta'] }}</span>
                        @endif
                    </div>
                    <div class="cal-kpi-pers">
                        @foreach ($colaboradoras as $c)
                            @php
                                $k = $tablero[(string)$c->usuario_id] ?? null;
                                [$e, $v] = $k ? $tile['pers']($k) : ['inf', '—'];
                            @endphp
                            <div>
                                <span><i class="cal-kpi-dot {{ $e }}"></i>{{ $c->hoja_nombre }}</span>
                                <span>{{ $v }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Evolución del sector
                    <small class="text-muted">· últimos {{ count($evolucion) }} {{ count($evolucion)===1?'mes':'meses' }}</small>
                </h3>
            </div>
            <div class="card-body">
                <div class="cal-kpi-minis">
                    @php
                        $minis = [
                            ['Pagos fuera de término', 'menos es mejor', fn($k) => $k['fuera']->count(), fn($v) => (string)$v],
                            ['Tareas fuera de término', 'menos es mejor', fn($k) => $k['fuera_plan']->count(), fn($v) => (string)$v],
                            ['Pagos pedidos el día del vto', 'menos es mejor', fn($k) => count($k['sp_dia']), fn($v) => (string)$v],
                            ['Avance del mes', 'más es mejor', fn($k) => $kpi->pct((float)$k['hechas'], (float)$k['total']), fn($v) => $v===null?'—':round($v).'%'],
                            ['Rutina del calendario', '% de la jornada', fn($k) => $kpi->pct((float)$k['hs'], (float)$k['cap']), fn($v) => $v===null?'—':round($v).'%'],
                        ];
                    @endphp
                    @foreach ($minis as [$tit, $sent, $valFn, $fmt])
                        @php
                            $vs = array_map(fn($e) => $valFn($e['k']), $evolucion);
                            $mx = max(1, ...array_map(fn($v) => $v === null ? 0 : (float)$v, $vs));
                        @endphp
                        <div>
                            <div class="font-weight-bold">{{ $tit }}</div>
                            <div class="small text-muted mb-2">{{ $sent }}</div>
                            <div class="cal-kpi-bars">
                                @foreach ($evolucion as $i => $e)
                                    @php $v = $vs[$i]; $h = $v===null ? 0 : max(2, ((float)$v)/$mx*64); @endphp
                                    <div class="cal-kpi-bc" title="{{ Periodo::etiqueta($e['periodo']) }}: {{ $fmt($v) }}">
                                        <div class="small font-weight-bold">{{ $fmt($v) }}</div>
                                        <div class="cal-kpi-bb {{ $e['cur'] ? 'cur' : '' }}" style="height:{{ $h }}px"></div>
                                        <div class="small text-muted" style="position:relative;top:14px;height:0">
                                            {{ Periodo::MESES[Periodo::mes($e['periodo'])-1] ?? '' }}
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Pagos fuera de término y pedidos el día del vto</h3></div>
            <div class="card-body p-0 table-responsive">
                @if ($x['fuera']->count() + count($x['sp_dia']) === 0)
                    <p class="text-muted p-3 mb-0">Ninguno este mes.</p>
                @else
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Responsable</th><th>Impuesto</th><th>Vto legal</th><th>Hecho</th>
                                <th class="text-right">Atraso</th><th style="width:30%">Motivo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($x['fuera'] as $t)
                                @php
                                    $f = $kpi->fechaCumplimiento($t);
                                    $key = Calendario_Impositivo_Motivo::PAGO_FUERA_TERMINO.'|tarea|'.$t->id;
                                @endphp
                                <tr>
                                    <td>{{ $t->usuario->nombre ?? $t->usuario->usuario }}</td>
                                    <td>{{ $t->nombre }}</td>
                                    <td>{{ $t->vencimiento?->format('d/m') }}</td>
                                    <td>
                                        @if ($f)
                                            {{ \Carbon\Carbon::parse($f)->format('d/m') }}
                                        @else
                                            <span class="badge badge-danger">sin cerrar</span>
                                        @endif
                                    </td>
                                    <td class="text-right">{{ $f ? $diasSvc->atrasoHabiles($t->vencimiento->toDateString(), $f).' d' : '—' }}</td>
                                    <td>
                                        <input class="form-control form-control-sm js-motivo"
                                               data-tipo="{{ Calendario_Impositivo_Motivo::PAGO_FUERA_TERMINO }}"
                                               data-caso-tipo="tarea" data-caso-id="{{ $t->id }}"
                                               value="{{ $motivos[$key] ?? '' }}"
                                               @disabled(! $puedeMotivos) placeholder="Motivo...">
                                    </td>
                                </tr>
                            @endforeach
                            @foreach ($x['sp_dia'] as $item)
                                @php
                                    $sp = $item['sp'];
                                    $key = Calendario_Impositivo_Motivo::SP_DIA_VTO.'|sp|'.$sp->codigo;
                                    $resp = $colaboradoras->firstWhere('usuario_id', $item['usuario_id']);
                                @endphp
                                <tr>
                                    <td>{{ $resp->hoja_nombre ?? '—' }}</td>
                                    <td>{{ $item['concepto'] }} · {{ $item['empresa'] }}
                                        <span class="badge badge-secondary">pedido el día del vto</span>
                                    </td>
                                    <td>{{ $sp->fecha_vencimiento?->format('d/m') }}</td>
                                    <td>{{ $sp->fecha?->format('d/m') }}</td>
                                    <td class="text-right">—</td>
                                    <td>
                                        <input class="form-control form-control-sm js-motivo"
                                               data-tipo="{{ Calendario_Impositivo_Motivo::SP_DIA_VTO }}"
                                               data-caso-tipo="sp" data-caso-id="{{ $sp->codigo }}"
                                               value="{{ $motivos[$key] ?? '' }}"
                                               @disabled(! $puedeMotivos) placeholder="Motivo...">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Tareas fuera del día asignado
                    <small class="text-muted">· incluye cerradas tarde y vencidas sin cerrar</small>
                </h3>
            </div>
            <div class="card-body p-0 table-responsive">
                @if ($x['fuera_plan']->isEmpty())
                    <p class="text-muted p-3 mb-0">Ninguna este mes.</p>
                @else
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Colaboradora</th><th>Tarea</th><th>Asignada</th><th>Vto legal</th>
                                <th>Cerrada</th><th class="text-right">Atraso</th><th>Motivo</th><th>Aprobación</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($x['fuera_plan']->sortBy(fn ($t) => $t->diaAsignadoEfectivo()) as $t)
                                @php
                                    $f = $kpi->fechaCumplimiento($t);
                                    $abierta = $kpi->estaAbiertaVencida($t, $hoy);
                                    $atraso = $kpi->atrasoHabilesTarea($t, $hoy);
                                    $ef = $t->diaAsignadoEfectivo();
                                    $orig = $t->dia_asignado_original?->toDateString();
                                @endphp
                                <tr>
                                    <td>{{ $t->usuario->nombre ?? $t->usuario->usuario }}</td>
                                    <td>{{ $t->nombre }}</td>
                                    <td>
                                        {{ $t->dia_asignado?->format('d/m') }}
                                        @if ($orig && $orig !== $t->dia_asignado?->toDateString())
                                            <div class="small text-muted">original {{ \Carbon\Carbon::parse($orig)->format('d/m') }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $t->vencimiento?->format('d/m') ?? '—' }}</td>
                                    <td>
                                        @if ($f)
                                            {{ \Carbon\Carbon::parse($f)->format('d/m') }}
                                        @else
                                            <span class="badge badge-danger">sin cerrar</span>
                                        @endif
                                    </td>
                                    <td class="text-right">{{ $atraso }} d</td>
                                    <td>
                                        @if ($t->motivoDemora)
                                            {{ $t->motivoDemora->nombre }}
                                            @if ($t->motivo_demora_obs)
                                                <div class="small text-muted">{{ $t->motivo_demora_obs }}</div>
                                            @endif
                                        @elseif ($abierta)
                                            <span class="text-muted">Se pide al cerrar</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($abierta)
                                            <span class="text-muted">—</span>
                                        @elseif ($t->demora_estado === 'propia')
                                            <span class="badge badge-danger">Cuenta como fallo</span>
                                        @elseif ($t->demora_estado === 'pendiente' && $puedeAprobar)
                                            <button type="button" class="btn btn-success btn-sm js-aprobar" data-id="{{ $t->id }}">Aprobar</button>
                                            <button type="button" class="btn btn-outline-danger btn-sm js-rechazar" data-id="{{ $t->id }}">Rechazar</button>
                                        @elseif ($t->demora_estado === 'aprobado')
                                            <span class="badge badge-success">Aprobado</span>
                                        @elseif ($t->demora_estado === 'rechazado')
                                            <span class="badge badge-danger">Rechazado</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="text-muted small p-3 mb-0">Atraso en días hábiles. Las vencidas sin cerrar suman atraso hasta hoy. Una demora cuenta como fallo salvo que su motivo esté aprobado; mientras esté pendiente, cuenta.</p>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
const PERIODO = @json($periodo);
document.querySelectorAll('.js-motivo').forEach(inp => {
    inp.addEventListener('change', () => {
        fetch(@json(route('calendario_impositivo_guardar_motivo')), {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json'},
            body: JSON.stringify({
                periodo: PERIODO,
                tipo_desvio: inp.dataset.tipo,
                caso_tipo: inp.dataset.casoTipo,
                caso_id: inp.dataset.casoId,
                motivo: inp.value,
            })
        });
    });
});
function calImpDemora(id, accion) {
    fetch(@json(url('contable/calendario-impositivo/tareas')) + '/' + id + '/' + accion, {
        method: 'POST',
        headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'}
    }).then(r => r.json()).then(d => { if (d.ok) location.reload(); else alert(d.mensaje || 'Error'); });
}
document.querySelectorAll('.js-aprobar').forEach(b => b.addEventListener('click', () => calImpDemora(b.dataset.id, 'aprobar-demora')));
document.querySelectorAll('.js-rechazar').forEach(b => b.addEventListener('click', () => calImpDemora(b.dataset.id, 'rechazar-demora')));
</script>
@endsection
