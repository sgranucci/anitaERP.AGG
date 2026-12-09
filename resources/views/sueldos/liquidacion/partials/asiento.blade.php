@php
    $puedeContabilizar = can(\App\Support\Sueldos\SueldosAsientoSupport::PERMISO_CONTABILIZAR, false);
    $puedeCerrar = can('cerrar-liquidacion-sueldos', false);
    $puedeSp = can(\App\Support\Sueldos\SueldosAsientoSupport::PERMISO_GENERAR_SP, false);
    $preview = $previewAsiento ?? null;
    $errorPrev = $errorAsiento ?? null;
    $estadosPreview = ['calculada', 'revisada', 'cerrada', 'contabilizada', 'pagada'];
    $muestraAsiento = in_array((string) $liq->estado, $estadosPreview, true) && empty($liq->simulacion);
    $sp = $liq->solicitudpago ?? null;
    $modoPreview = is_array($preview)
        ? \App\Support\Sueldos\SueldosAsientoModoSupport::normalizar((string) ($preview['modo'] ?? ''))
        : \App\Support\Sueldos\SueldosAsientoModoSupport::ERP;
    $esModoAnita = $modoPreview === \App\Support\Sueldos\SueldosAsientoModoSupport::ANITA;
    $asientosHijos = $liq->asientosSueldos ?? collect();
    $confirmContabilizar = $esModoAnita
        ? 'Se genera un asiento PER por centro de costo (pasivos en CC 0) y se escribe ctamov en Anita.'
        : 'Se genera el asiento SUEL en el ERP y se escribe ctamov en Anita.';
    $tieneDetalleAsiento = $errorPrev || is_array($preview);
    $fechaAsientoSugerida = $liq->periodo_hasta?->format('Y-m-d')
        ?? $liq->fecha_liquidacion?->format('Y-m-d')
        ?? date('Y-m-d');
    $tablasAsiento = [];
    if (is_array($preview)) {
        $tablasAsiento = ($esModoAnita && count($preview['grupos'] ?? []) > 0)
            ? $preview['grupos']
            : [[
                'etiqueta' => null,
                'lineas' => $preview['lineas'] ?? [],
                'total_debe' => $preview['total_debe'] ?? 0,
                'total_haber' => $preview['total_haber'] ?? 0,
            ]];
    }
    $puedeAbrirModalContabilizar = $puedeContabilizar
        && $liq->estado === 'cerrada'
        && ! $liq->contabilizado
        && is_array($preview)
        && ! empty($preview['ok']);
@endphp
@if ($muestraAsiento)
<div class="card card-outline card-info mt-3 {{ $tieneDetalleAsiento ? 'collapsed-card' : '' }}">
    <div class="card-header">
        <h3 class="card-title">
            Asiento de devengamiento
            @if ($esModoAnita)
                <span class="badge badge-secondary ml-1">Modo Anita</span>
            @else
                <span class="badge badge-info ml-1">Modo ERP</span>
            @endif
        </h3>
        <div class="card-tools">
            @if ($puedeCerrar && in_array((string) $liq->estado, ['calculada', 'revisada'], true))
                <form action="{{ route('estado_liquidacion_sueldos', ['id' => $liq->id]) }}" method="POST" class="d-inline"
                      onsubmit="return confirm('¿Cerrar esta corrida? El asiento debe cuadrar contra el neto.');">
                    @csrf
                    <input type="hidden" name="estado" value="cerrada">
                    <button type="submit" class="btn btn-sm btn-outline-success" @if (! empty($preview) && empty($preview['ok'])) disabled @endif>
                        <i class="fa fa-lock"></i> Cerrar corrida
                    </button>
                </form>
            @endif
            @if ($asientosHijos->count() > 1 && can('editar-asiento', false))
                @foreach ($asientosHijos as $hijo)
                    @if ($hijo->asiento)
                        <a href="{{ route('editar_asiento', ['id' => $hijo->asiento_id, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                           class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener">
                            <i class="fa fa-external-link-alt"></i>
                            Asiento {{ $hijo->asiento->numeroasiento }}
                        </a>
                    @endif
                @endforeach
            @elseif ((int) ($liq->asiento_id ?? 0) > 0 && can('editar-asiento', false))
                <a href="{{ route('editar_asiento', ['id' => $liq->asiento_id, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                   class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener">
                    <i class="fa fa-external-link-alt"></i>
                    Asiento {{ optional($liq->asiento)->numeroasiento ?? $liq->asiento_id }}
                </a>
            @endif
            @if ($tieneDetalleAsiento || \App\Support\Sueldos\SueldosAsientoExportSupport::tieneAsientosGrabados($liq))
                @php
                    $esAsientoGrabado = \App\Support\Sueldos\SueldosAsientoExportSupport::tieneAsientosGrabados($liq);
                    $tituloExportAsiento = $esAsientoGrabado
                        ? 'Exportar asiento contabilizado'
                        : 'Exportar preview del asiento';
                @endphp
                <div class="btn-group btn-group-sm d-inline-flex" role="group" title="{{ $tituloExportAsiento }}">
                    <a href="{{ route('exportar_asiento_liquidacion_sueldos', ['id' => $liq->id, 'formato' => 'PDF']) }}"
                       class="btn btn-outline-danger" title="{{ $tituloExportAsiento }} (PDF)">
                        <i class="fa fa-file-pdf"></i>
                        @if ($esAsientoGrabado)
                            PDF
                        @else
                            Preview PDF
                        @endif
                    </a>
                    <a href="{{ route('exportar_asiento_liquidacion_sueldos', ['id' => $liq->id, 'formato' => 'EXCEL']) }}"
                       class="btn btn-outline-success" title="{{ $tituloExportAsiento }} (Excel)">
                        <i class="fa fa-file-excel"></i> Excel
                    </a>
                    <a href="{{ route('exportar_asiento_liquidacion_sueldos', ['id' => $liq->id, 'formato' => 'CSV']) }}"
                       class="btn btn-outline-secondary" title="{{ $tituloExportAsiento }} (CSV)">
                        <i class="fa fa-file-csv"></i> CSV
                    </a>
                </div>
            @endif
            @if ($puedeAbrirModalContabilizar)
                <button type="button" class="btn btn-sm btn-primary" data-toggle="modal" data-target="#modal-contabilizar-asiento-sueldos">
                    <i class="fa fa-balance-scale"></i> Contabilizar
                </button>
            @elseif ($puedeContabilizar && $liq->estado === 'cerrada' && ! $liq->contabilizado)
                <button type="button" class="btn btn-sm btn-primary" disabled title="El preview del asiento no está listo">
                    <i class="fa fa-balance-scale"></i> Contabilizar
                </button>
            @endif
            @if ($puedeSp && $liq->estado === 'contabilizada' && empty($liq->solicitudpago_id))
                <form action="{{ route('solicitudpago_liquidacion_sueldos', ['id' => $liq->id]) }}" method="POST" class="d-inline"
                      onsubmit="return confirm('¿Generar la solicitud de pago del neto? Queda autorizada para pagar desde Caja.');">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-primary">
                        <i class="fa fa-file-invoice-dollar"></i> Solicitud de pago
                    </button>
                </form>
            @endif
            @if ($sp)
                <a href="{{ route('editar_solicitudpago', ['id' => $sp->id, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                   class="btn btn-sm btn-outline-info" target="_blank" rel="noopener">
                    SP {{ $sp->codigo }} {{ $sp->estado }}
                </a>
                @if ($sp->estado === \App\Support\Solicitudpago\SolicitudpagoEstados::AUTORIZADA && can('actualizar-solicitud-pago', false) && can('crear-ingresos-egresos-caja', false))
                    <a href="{{ route('ir_a_pago_solicitudpago', ['id' => $sp->id]) }}" class="btn btn-sm btn-primary">
                        <i class="fa fa-money-bill-wave"></i> Ir a pago
                    </a>
                @endif
            @endif
            @if ($puedeContabilizar && ($liq->estado === 'contabilizada' || $liq->contabilizado) && $liq->estado !== 'pagada')
                <form action="{{ route('descontabilizar_liquidacion_sueldos', ['id' => $liq->id]) }}" method="POST" class="d-inline"
                      onsubmit="return confirm('¿Descontabilizar? Se genera un contra-asiento en ERP y ctamov. La corrida vuelve a cerrada.');">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-danger">
                        <i class="fa fa-undo"></i> Descontabilizar
                    </button>
                </form>
            @endif
            @if ($tieneDetalleAsiento)
                <button type="button" class="btn btn-sm btn-tool" data-card-widget="collapse" title="Mostrar / ocultar detalle del asiento">
                    <i class="fas fa-plus"></i>
                </button>
            @endif
        </div>
    </div>
    @if ($tieneDetalleAsiento)
    <div class="card-body p-2">
        @if ($errorPrev)
            <div class="alert alert-danger mb-2">{{ $errorPrev }}</div>
        @endif
        @if (is_array($preview))
            @foreach ($preview['errores'] ?? [] as $err)
                <div class="alert alert-danger mb-1 py-1">{{ $err }}</div>
            @endforeach
            @foreach ($preview['advertencias'] ?? [] as $adv)
                <div class="alert alert-warning mb-1 py-1">{{ $adv }}</div>
            @endforeach
            <p class="small text-muted mb-2">
                Conceptos AS usados: {{ $preview['conceptos_usados'] ?? 0 }}
                · renglones no imputados: {{ $preview['renglones_omitidos'] ?? 0 }}
                · Neto corrida $ {{ number_format((float) ($preview['total_neto_cabecera'] ?? 0), 2, ',', '.') }}
                · Haber a pagar $ {{ number_format((float) ($preview['haber_a_pagar'] ?? 0), 2, ',', '.') }}
                · Fecha sugerida asiento {{ \Carbon\Carbon::parse($fechaAsientoSugerida)->format('d/m/Y') }}
            </p>
            @include('sueldos.liquidacion.partials.asiento_calidad', ['preview' => $preview])
            <details class="mb-0">
                <summary class="small mb-1" style="cursor:pointer;">
                    Lista de cuentas del asiento
                    @if (! empty($preview['lineas']) || ! empty($preview['grupos']))
                        ({{ collect($tablasAsiento)->sum(fn ($g) => count($g['lineas'] ?? [])) }} renglones)
                    @endif
                </summary>
                @include('sueldos.liquidacion.partials.asiento_lineas_tablas', [
                    'tablasAsiento' => $tablasAsiento,
                    'mostrarEtiquetaGrupo' => $esModoAnita,
                ])
            </details>
        @endif
    </div>
    @endif
</div>

@if ($puedeAbrirModalContabilizar)
<div class="modal fade" id="modal-contabilizar-asiento-sueldos" tabindex="-1" role="dialog" aria-labelledby="modal-contabilizar-asiento-sueldos-titulo" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <form action="{{ route('contabilizar_liquidacion_sueldos', ['id' => $liq->id]) }}" method="POST"
                  onsubmit="return confirm(@json('¿Confirmás contabilizar con la fecha indicada? '.$confirmContabilizar));">
                @csrf
                <div class="modal-header bg-primary">
                    <h5 class="modal-title text-white" id="modal-contabilizar-asiento-sueldos-titulo">
                        Contabilizar corrida N&deg; {{ $liq->numero }}
                    </h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="form-row align-items-end mb-3">
                        <div class="form-group col-md-4 mb-2 mb-md-0">
                            <label for="fecha-asiento-sueldos">Fecha del asiento</label>
                            <input type="date" name="fecha" id="fecha-asiento-sueldos" class="form-control"
                                   value="{{ $fechaAsientoSugerida }}" required>
                        </div>
                        <div class="col-md-8">
                            <p class="small text-muted mb-0">
                                Por defecto usa el fin de ventana de la corrida
                                (<strong>periodo_hasta</strong>
                                ({{ $liq->periodo_hasta ? $liq->periodo_hasta->format('d/m/Y') : '—' }}).
                                En 1ª quincena / vacaciones 1RA suele caer el día 15.
                                Fecha liquidación: {{ $liq->fecha_liquidacion ? $liq->fecha_liquidacion->format('d/m/Y') : '—' }}.
                            </p>
                        </div>
                    </div>

                    <p class="small mb-2">
                        Preview del asiento completo · Neto corrida
                        $ {{ number_format((float) ($preview['total_neto_cabecera'] ?? 0), 2, ',', '.') }}
                        · Haber a pagar
                        $ {{ number_format((float) ($preview['haber_a_pagar'] ?? 0), 2, ',', '.') }}
                    </p>
                    @foreach ($preview['advertencias'] ?? [] as $adv)
                        <div class="alert alert-warning mb-1 py-1">{{ $adv }}</div>
                    @endforeach
                    @include('sueldos.liquidacion.partials.asiento_lineas_tablas', [
                        'tablasAsiento' => $tablasAsiento,
                        'mostrarEtiquetaGrupo' => $esModoAnita,
                    ])
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa fa-balance-scale"></i> Confirmar contabilización
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endif
