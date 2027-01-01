@php
    $vigenciaPanel = $vigencia ?? [];
    $cargasPanel = $ultimas_cargas ?? collect();
    $badgeEstado = [
        'ok' => 'badge-success',
        'error' => 'badge-danger',
        'en_proceso' => 'badge-warning',
    ];
    $vencidosAgente = collect($vigenciaPanel)->filter(fn ($fila) => empty($fila['vigente']) && empty($fila['consulta']));
    $vencidosConsulta = collect($vigenciaPanel)->filter(fn ($fila) => empty($fila['vigente']) && ! empty($fila['consulta']));
@endphp

<div class="card card-outline card-info">
    <div class="card-header">
        <h3 class="card-title">
            <i class="fa fa-fw fa-database"></i> Padrones cargados
        </h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-card-widget="collapse" title="Contraer">
                <i class="fa fa-minus"></i>
            </button>
        </div>
    </div>
    <div class="card-body">
        <h6 class="text-muted mb-2">Vigencia por jurisdicción donde la empresa percibe, retiene o consulta el padrón</h6>

        @if ($vencidosAgente->isNotEmpty())
            <div class="alert alert-warning py-2">
                <i class="fa fa-exclamation-triangle"></i>
                <strong>Falta cargar el padrón de {{ $vencidosAgente->pluck('provincia')->implode(', ') }}.</strong>
                Mientras falte, esas jurisdicciones se facturan con la tasa de descarte en lugar de la
                alícuota de cada contribuyente.
            </div>
        @endif

        @if ($vencidosConsulta->isNotEmpty())
            <div class="alert alert-info py-2">
                <i class="fa fa-info-circle"></i>
                <strong>Falta el padrón de consulta de {{ $vencidosConsulta->pluck('provincia')->implode(', ') }}.</strong>
                No cambia la facturación. Sirve para identificar percepciones en la precarga.
            </div>
        @endif

        <div class="table-responsive mb-4">
            <table class="table table-sm table-bordered mb-1">
                <thead style="background:#85C1E9;color:#17202A;">
                    <tr>
                        <th>Provincia</th>
                        <th class="text-center">Jurisdicción</th>
                        <th class="text-center">Último período cargado</th>
                        <th class="text-center">Vigente hoy</th>
                        <th class="text-center">Uso</th>
                        <th class="text-center">Descarga</th>
                        <th class="text-right">Registros</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($vigenciaPanel as $fila)
                        <tr @class(['table-warning' => ! $fila['vigente']])>
                            <td>{{ $fila['provincia'] }}</td>
                            <td class="text-center">{{ $fila['jurisdiccion'] }}</td>
                            <td class="text-center">
                                @if (! empty($fila['ultimo_periodo']))
                                    {{ \Carbon\Carbon::parse($fila['ultimo_periodo'])->format('m/Y') }}
                                @else
                                    <span class="text-muted">sin datos</span>
                                @endif
                            </td>
                            <td class="text-center">
                                @if ($fila['vigente'])
                                    <span class="badge badge-success">Sí</span>
                                @else
                                    <span class="badge badge-danger">No</span>
                                @endif
                            </td>
                            <td class="text-center">
                                @if (! empty($fila['consulta']))
                                    <span class="badge badge-info">Consulta</span>
                                @else
                                    <span class="badge badge-secondary">Agente</span>
                                @endif
                            </td>
                            <td class="text-center">
                                @if ($fila['automatico'])
                                    <span class="badge badge-info">Automática</span>
                                @else
                                    <span class="badge badge-secondary">Manual</span>
                                @endif
                            </td>
                            <td class="text-right">
                                {{ $fila['filas'] === null ? '—' : number_format($fila['filas'], 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted">Todavía no hay padrones cargados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            <small class="form-text text-muted">
                Solo ARBA se baja sola (anteúltimo día del mes, padrón del mes siguiente; el último día reintenta si falta). El resto se baja
                con clave fiscal y se pega en la bandeja
                <code>{{ config('padrones_iibb.bandeja.directorio', '/var/www/padrones') }}</code>
                (una subcarpeta por provincia). Esta pantalla sigue sirviendo para cargar a mano.
            </small>
        </div>

        <h6 class="text-muted mb-2">Últimas importaciones</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0">
                <thead style="background:#85C1E9;color:#17202A;">
                    <tr>
                        <th>Padrón</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Período</th>
                        <th class="text-right">Registros</th>
                        <th class="text-center">Duración</th>
                        <th class="text-center">Fecha</th>
                        <th>Usuario</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($cargasPanel as $carga)
                        <tr>
                            <td>
                                {{ $carga->etiqueta }}
                                @if ($carga->origen === 'consola')
                                    <span class="badge badge-secondary">consola</span>
                                @elseif ($carga->origen === 'bandeja')
                                    <span class="badge badge-info">bandeja</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <span class="badge {{ $badgeEstado[$carga->estado] ?? 'badge-secondary' }}">
                                    @if ($carga->enProceso())
                                        <i class="fa fa-spinner fa-spin"></i> En proceso
                                    @else
                                        {{ $carga->estado === 'ok' ? 'Finalizada' : 'Con error' }}
                                    @endif
                                </span>
                            </td>
                            <td class="text-center">{{ $carga->periodoEtiqueta() }}</td>
                            <td class="text-right">{{ number_format($carga->filas_insertadas, 0, ',', '.') }}</td>
                            <td class="text-center">
                                @if ($carga->segundos !== null)
                                    {{ $carga->segundos }} s
                                @else
                                    &mdash;
                                @endif
                            </td>
                            <td class="text-center">{{ $carga->created_at?->format('d/m/Y H:i') }}</td>
                            <td>{{ optional($carga->usuarios)->nombre ?? '—' }}</td>
                        </tr>
                        @if ($carga->estado === 'error' && $carga->mensaje)
                            <tr>
                                <td colspan="7" class="text-danger small">
                                    <i class="fa fa-exclamation-triangle"></i> {{ $carga->mensaje }}
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted">
                                Todavía no se registró ninguna importación desde esta pantalla.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
