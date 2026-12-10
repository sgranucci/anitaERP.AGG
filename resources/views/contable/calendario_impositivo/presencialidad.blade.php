@extends("theme.$theme.layout")

@section('titulo')
    Calendario impositivo · Presencialidad
@endsection

@section('styles')
<style>
.cal-pres-card{border:1px solid #dee2e6;border-radius:6px;padding:16px;background:#fff}
.cal-pres-card .big{font-size:40px;font-weight:600;line-height:1.1}
.cal-pres-pill{display:inline-block;padding:3px 10px;border-radius:12px;font-weight:600;font-size:12px}
.cal-pres-ok{background:#d4edda;color:#155724}
.cal-pres-warn{background:#fff3cd;color:#856404}
.cal-pres-bad{background:#f8d7da;color:#721c24}
.cal-pres-weeks{display:flex;gap:6px;margin-top:12px}
.cal-pres-wk{flex:1;border:1px solid #dee2e6;border-radius:4px;text-align:center;padding:6px 2px;font-size:11px;color:#6c757d}
.cal-pres-wk b{display:block;font-size:17px;color:#343a40}
.cal-pres-wk.p3{background:#e7f1fb}
.cal-pres-wk.p4{background:#fbe7e7}
</style>
@endsection

@section('contenido')
@php
    use App\Support\Contable\CalendarioImpositivoPeriodoSupport as Periodo;
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @include('contable.calendario_impositivo.partials.nav')

        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap:12px">
            <div>
                <h3 class="mb-0">Regla de presencialidad</h3>
                <div class="text-muted small">Fallos de {{ Periodo::etiqueta($periodo) }} → esquema de {{ Periodo::etiqueta($periodoSiguiente) }}</div>
            </div>
            <form method="get" class="mb-0">
                <select name="periodo" class="form-control" onchange="this.form.submit()">
                    @forelse ($periodos as $p)
                        <option value="{{ $p }}" @selected($p === $periodo)>{{ Periodo::etiqueta($p) }}</option>
                    @empty
                        <option value="{{ $periodo }}">{{ Periodo::etiqueta($periodo) }}</option>
                    @endforelse
                </select>
            </form>
        </div>

        @if ($esPrueba)
            <div class="alert alert-warning">
                <b>Mes de prueba · sin consecuencias.</b>
                Se mide el esquema de {{ Periodo::etiqueta($periodoSiguiente) }} solo a título informativo.
                La regla se aplica desde los fallos de
                <b>
                    @php
                        $aplicaEtiqueta = preg_match('/^(\d{4})-(\d{2})$/', (string) $aplicaDesde, $am)
                            ? (Periodo::MESES[((int)$am[2])-1] ?? $am[2]).' '.$am[1]
                            : $aplicaDesde;
                    @endphp
                    {{ ucfirst($aplicaEtiqueta) }}
                </b>
                (ese mes define la presencialidad del siguiente).
            </div>
        @endif

        <div class="card card-info mb-3">
            <div class="card-header"><h3 class="card-title">Rangos editables</h3></div>
            <div class="card-body">
                <form method="POST" action="{{ route('calendario_impositivo_guardar_presencialidad') }}" class="form-horizontal" data-enter-campos="1">
                    @csrf
                    <div class="form-row">
                        <div class="form-group col-md-3">
                            <label>Fallos → 3x2 alternado</label>
                            <input type="text" name="presencialidad_rango_base" class="form-control" value="{{ $rangoBase }}" placeholder="0-1">
                        </div>
                        <div class="form-group col-md-3">
                            <label>Fallos → 3 días todas las semanas</label>
                            <input type="text" name="presencialidad_rango_medio" class="form-control" value="{{ $rangoMedio }}" placeholder="2-3">
                        </div>
                        <div class="form-group col-md-3">
                            <label>Fallos → 4 días todas las semanas</label>
                            <input type="text" name="presencialidad_rango_alto" class="form-control" value="{{ $rangoAlto }}" placeholder="4+">
                        </div>
                        <div class="form-group col-md-3">
                            <label>Aplica desde (AAAA-MM)</label>
                            <input type="text" name="presencialidad_aplica_desde" class="form-control" value="{{ $aplicaDesde }}" placeholder="2027-01">
                        </div>
                    </div>
                    <p class="text-muted small">Fallo = tarea cerrada después de su día asignado, o sin cerrar con ese día ya pasado, sin motivo aprobado. Cada mes arranca de cero.</p>
                    <button type="submit" class="btn btn-primary btn-sm">Guardar rangos</button>
                </form>
            </div>
        </div>

        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">
                    {{ Periodo::etiqueta($periodo) }} → esquema de {{ Periodo::etiqueta($periodoSiguiente) }}
                    @if ($esPrueba)
                        <small>· solo informativo</small>
                    @endif
                </h3>
            </div>
            <div class="card-body">
                <div class="row">
                    @foreach ($resumen as $row)
                        @php
                            $e = $row['esquema'];
                            $cls = match ($e['clase']) {
                                'ok' => 'cal-pres-ok',
                                'warn' => 'cal-pres-warn',
                                default => 'cal-pres-bad',
                            };
                        @endphp
                        <div class="col-md-6 mb-3">
                            <div class="cal-pres-card">
                                <h4 class="mb-1">{{ $row['colaboradora']->hoja_nombre }}</h4>
                                <div class="big">{{ $row['fallos'] }}</div>
                                <div class="text-muted mb-1">
                                    fallos
                                    <span class="small">· {{ $row['demoras'] }} demoras · {{ $row['abiertas'] }} sin cerrar · {{ $row['pendientes_aprobar'] }} a aprobar</span>
                                </div>
                                <span class="cal-pres-pill {{ $cls }}">{{ Periodo::MESES[Periodo::mes($periodoSiguiente)-1] ?? '' }}: {{ $e['etiqueta'] }}</span>
                                @if ($esPrueba)
                                    <span class="text-muted small">· mes de prueba · sin consecuencias</span>
                                @elseif ($row['fallos'] === 1)
                                    <span class="text-muted small">1 fallo perdonado</span>
                                @endif
                                <div class="cal-pres-weeks">
                                    @foreach ($e['semanas'] as $i => $d)
                                        <div class="cal-pres-wk {{ $e['dias_fijos'] ? 'p'.$e['dias_fijos'] : '' }}">
                                            Sem {{ $i + 1 }}<b>{{ $d }}</b>pres.
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
