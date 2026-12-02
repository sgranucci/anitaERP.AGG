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
            <div class="card-header"><h3 class="card-title">Cargar calendario</h3></div>
            <div class="card-body">
                <p class="text-muted">Subí <code>Cronograma tareas MM-AAAA.xlsx</code> con el formato actual. Se leen solo las hojas de colaboradoras.</p>
                <form action="{{ route('calendario_impositivo_importar') }}" method="POST" enctype="multipart/form-data" class="form-inline mb-3">
                    @csrf
                    <input type="file" name="archivo" accept=".xlsx,.xls" class="form-control-file mr-2" required>
                    @if (session('periodo_existe'))
                        <input type="hidden" name="reemplazar" value="1">
                        <button class="btn btn-warning">Reemplazar {{ Periodo::etiqueta(session('periodo_existe')) }}</button>
                    @else
                        <button class="btn btn-primary">Subir</button>
                    @endif
                </form>

                <table class="table table-sm table-striped">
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
                                <td>{{ Periodo::etiqueta($carga->periodo) }}</td>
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

        <div class="card card-secondary">
            <div class="card-header"><h3 class="card-title">Días no laborables y medición</h3></div>
            <div class="card-body">
                <form action="{{ route('calendario_impositivo_guardar_dias') }}" method="POST">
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
                    <button class="btn btn-primary">Guardar</button>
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
                <form action="{{ route('calendario_impositivo_guardar_colaboradora') }}" method="POST" class="form-row align-items-end">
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
                        <button class="btn btn-outline-primary">Agregar / actualizar</button>
                    </div>
                </form>
                <small class="text-muted">Si la hoja ya existe, usá el mismo nombre para actualizar el usuario (hace falta enviar el id; por ahora agregá y editá desde BD si hace falta renombrar).</small>
            </div>
        </div>

        <div class="card card-secondary">
            <div class="card-header"><h3 class="card-title">Parámetros de SP (concepto → responsable / excepción)</h3></div>
            <div class="card-body table-responsive">
                <table class="table table-sm table-striped">
                    <thead>
                        <tr>
                            <th>Orden</th>
                            <th>Patrón en concepto</th>
                            <th>Excepción</th>
                            <th>Responsable</th>
                            <th>Activo</th>
                            <th></th>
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
                <form action="{{ route('calendario_impositivo_guardar_sp') }}" method="POST" class="form-row align-items-end">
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
                        <button class="btn btn-outline-primary">Agregar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
