@extends("theme.$theme.layout")
@section('titulo')
    Libro diario
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/reportes/empresas_checkboxes.js') }}" type="text/javascript"></script>
<script>
(function () {
    function togglePeriodo() {
        var periodos = document.getElementById('modo_periodos').checked;
        document.getElementById('panel-periodos').style.display = periodos ? '' : 'none';
        document.getElementById('panel-rango').style.display = periodos ? 'none' : '';
    }
    document.querySelectorAll('input[name="modo_periodo"]').forEach(function (el) {
        el.addEventListener('change', togglePeriodo);
    });
    togglePeriodo();

    function toggleDefinitivo() {
        var def = document.getElementById('tipo_definitivo').checked;
        document.getElementById('panel-nro-inicial').style.display = def ? '' : 'none';
    }
    document.querySelectorAll('input[name="tipo_informe"]').forEach(function (el) {
        el.addEventListener('change', toggleDefinitivo);
    });
    toggleDefinitivo();

    function toggleOverride() {
        var on = document.getElementById('usar_override_agrupacion').checked;
        document.getElementById('panel-override-agrupacion').style.display = on ? '' : 'none';
    }
    var chk = document.getElementById('usar_override_agrupacion');
    if (chk) {
        chk.addEventListener('change', toggleOverride);
        toggleOverride();
    }

    var form = document.getElementById('form-libro-diario');
    if (form) {
        form.addEventListener('submit', function () {
            if (! form.checkValidity()) {
                return;
            }
            var overlay = document.getElementById('libro-diario-overlay');
            if (overlay) {
                overlay.classList.remove('d-none');
                overlay.style.display = 'flex';
                overlay.setAttribute('aria-hidden', 'false');
            }
        });
    }

    function ocultarOverlay() {
        var overlay = document.getElementById('libro-diario-overlay');
        if (! overlay) return;
        overlay.classList.add('d-none');
        overlay.style.display = '';
        overlay.setAttribute('aria-hidden', 'true');
    }
    window.addEventListener('pageshow', ocultarOverlay);

    function nombreArchivoDesdeContentDisposition(disposition, fallback) {
        if (! disposition) return fallback;
        var m = /filename\*?=(?:UTF-8''|")?([^\";]+)/i.exec(disposition);
        return m ? decodeURIComponent(m[1].replace(/"/g, '')) : fallback;
    }

    document.querySelectorAll('.js-export-libro-diario-wrap a').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            var url = a.getAttribute('href');
            if (! url) return;
            var overlay = document.getElementById('libro-diario-overlay');
            var tit = document.getElementById('libro-diario-titulo');
            var sub = document.getElementById('libro-diario-subtitulo');
            if (tit) tit.textContent = 'Generando exportación…';
            if (sub) sub.textContent = 'Puede demorar según el período. No cierre la página.';
            if (overlay) {
                overlay.classList.remove('d-none');
                overlay.style.display = 'flex';
                overlay.setAttribute('aria-hidden', 'false');
            }
            fetch(url, { credentials: 'same-origin' })
                .then(function (res) {
                    if (! res.ok) throw new Error('Error ' + res.status);
                    var fallback = 'libro_diario';
                    var nombre = nombreArchivoDesdeContentDisposition(res.headers.get('Content-Disposition'), fallback);
                    return res.blob().then(function (blob) { return { blob: blob, nombre: nombre }; });
                })
                .then(function (pack) {
                    var link = document.createElement('a');
                    link.href = URL.createObjectURL(pack.blob);
                    link.download = pack.nombre;
                    document.body.appendChild(link);
                    link.click();
                    setTimeout(function () {
                        URL.revokeObjectURL(link.href);
                        link.remove();
                    }, 1000);
                })
                .catch(function () {
                    alert('No se pudo generar la exportación.');
                })
                .finally(ocultarOverlay);
        });
    });
})();
</script>
@endsection

@section('contenido')
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'libro-diario-overlay',
    'tituloId' => 'libro-diario-titulo',
    'subtituloId' => 'libro-diario-subtitulo',
    'titulo' => 'Armando libro diario…',
    'subtitulo' => 'Puede demorar según el período y la agrupación. No cierre la página.',
])
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>

@include('includes.form-error')
@include('includes.mensaje')

<div class="card card-info">
    <div class="card-header">
        <h3 class="card-title"><i class="fa fa-book"></i> Libro diario (borrador / definitivo)</h3>
        <div class="card-tools">
            @if (can('editar-libro-diario-agrupacion', false))
                <a href="{{ route('libro_diario_agrupacion') }}" class="btn btn-outline-light btn-sm">
                    <i class="fa fa-object-group"></i> Criterios de agrupación
                </a>
            @endif
        </div>
    </div>
    <div class="card-body">
        <form method="get" action="{{ route('libro_diario') }}" id="form-libro-diario" class="form-horizontal" data-enter-campos="1">
            <input type="hidden" name="consultar" value="1">

            @include('includes.reportes.asignacion_empresas_checkboxes', [
                'empresa_query' => $empresa_query,
                'empresa_ids_seleccionados' => $filtros['empresa_ids'] ?? [],
                'consolidar_empresas' => $filtros['consolidar_empresas'] ?? true,
                'reporte_clave' => 'libro_diario',
                'id_prefix' => 'ld',
                'col_label' => 'col-lg-2 text-right',
            ])

            <div class="form-group row">
                <label class="col-lg-2 control-label text-right pr-2">Período</label>
                <div class="col-lg-10">
                    <div class="custom-control custom-radio custom-control-inline">
                        <input type="radio" id="modo_periodos" name="modo_periodo" value="periodos" class="custom-control-input"
                            {{ ($filtros['modo_periodo'] ?? 'periodos') === 'periodos' ? 'checked' : '' }}>
                        <label class="custom-control-label" for="modo_periodos">Meses</label>
                    </div>
                    <div class="custom-control custom-radio custom-control-inline">
                        <input type="radio" id="modo_rango" name="modo_periodo" value="rango" class="custom-control-input"
                            {{ ($filtros['modo_periodo'] ?? '') === 'rango' ? 'checked' : '' }}>
                        <label class="custom-control-label" for="modo_rango">Rango de fechas</label>
                    </div>
                </div>
            </div>

            <div id="panel-periodos" class="form-group row">
                <label class="col-lg-2 control-label text-right pr-2">Desde / Hasta</label>
                <div class="col-lg-10 form-inline">
                    <select name="mes_desde" class="form-control form-control-sm mr-1">
                        @for ($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" {{ (int) ($filtros['mes_desde'] ?? $mes_actual) === $m ? 'selected' : '' }}>{{ sprintf('%02d', $m) }}</option>
                        @endfor
                    </select>
                    <input type="number" name="anio_desde" class="form-control form-control-sm mr-3" style="width:90px"
                        value="{{ $filtros['anio_desde'] ?? $anio_actual }}" min="2000" max="2100">
                    <select name="mes_hasta" class="form-control form-control-sm mr-1">
                        @for ($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" {{ (int) ($filtros['mes_hasta'] ?? $mes_actual) === $m ? 'selected' : '' }}>{{ sprintf('%02d', $m) }}</option>
                        @endfor
                    </select>
                    <input type="number" name="anio_hasta" class="form-control form-control-sm" style="width:90px"
                        value="{{ $filtros['anio_hasta'] ?? $anio_actual }}" min="2000" max="2100">
                </div>
            </div>

            <div id="panel-rango" class="form-group row" style="display:none">
                <label class="col-lg-2 control-label text-right pr-2">Fechas</label>
                <div class="col-lg-10 form-inline">
                    <input type="date" name="fecha_desde" class="form-control form-control-sm mr-2"
                        value="{{ $filtros['fecha_desde'] ?? '' }}">
                    <input type="date" name="fecha_hasta" class="form-control form-control-sm"
                        value="{{ $filtros['fecha_hasta'] ?? '' }}">
                </div>
            </div>

            <div class="form-group row">
                <label for="moneda_id" class="col-lg-2 control-label text-right pr-2 requerido">Expresar en</label>
                <div class="col-lg-4">
                    <select name="moneda_id" id="moneda_id" class="form-control form-control-sm" required>
                        @foreach ($moneda_query as $mon)
                            <option value="{{ $mon->id }}" @selected((int) ($filtros['moneda_id'] ?? 1) === (int) $mon->id)>
                                {{ $mon->nombre }} ({{ $mon->abreviatura }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-6">
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="solo_moneda_origen" name="solo_moneda_origen" value="1"
                            {{ ! empty($filtros['solo_moneda_origen']) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="solo_moneda_origen">Solo movimientos en moneda origen</label>
                    </div>
                </div>
            </div>

            <div class="form-group row">
                <label class="col-lg-2 control-label text-right pr-2">Tipo de informe</label>
                <div class="col-lg-10">
                    <div class="custom-control custom-radio custom-control-inline">
                        <input type="radio" id="tipo_borrador" name="tipo_informe" value="borrador" class="custom-control-input"
                            {{ ($filtros['tipo_informe'] ?? 'borrador') === 'borrador' ? 'checked' : '' }}>
                        <label class="custom-control-label" for="tipo_borrador">Borrador (nros. físicos)</label>
                    </div>
                    <div class="custom-control custom-radio custom-control-inline">
                        <input type="radio" id="tipo_definitivo" name="tipo_informe" value="definitivo" class="custom-control-input"
                            {{ ($filtros['tipo_informe'] ?? '') === 'definitivo' ? 'checked' : '' }}>
                        <label class="custom-control-label" for="tipo_definitivo">Definitivo (correlativo visual)</label>
                    </div>
                </div>
            </div>

            <div id="panel-nro-inicial" class="form-group row" style="display:none">
                <label class="col-lg-2 control-label text-right pr-2">Nro. inicial</label>
                <div class="col-lg-2">
                    <input type="number" name="nro_asiento_inicial" class="form-control form-control-sm"
                        value="{{ $filtros['nro_asiento_inicial'] ?? 1 }}" min="1">
                    <small class="text-muted">Solo visual; no graba en el asiento.</small>
                </div>
            </div>

            <div class="form-group row">
                <label class="col-lg-2 control-label text-right pr-2">Opciones</label>
                <div class="col-lg-10">
                    <div class="custom-control custom-checkbox custom-control-inline">
                        <input type="hidden" name="solo_balanceados" value="0">
                        <input type="checkbox" class="custom-control-input" id="solo_balanceados" name="solo_balanceados" value="1"
                            {{ ! array_key_exists('solo_balanceados', $filtros) || ! empty($filtros['solo_balanceados']) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="solo_balanceados">Solo balanceados</label>
                    </div>
                    <div class="custom-control custom-checkbox custom-control-inline">
                        <input type="checkbox" class="custom-control-input" id="usar_override_agrupacion" name="usar_override_agrupacion" value="1"
                            {{ ! empty($filtros['usar_override_agrupacion']) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="usar_override_agrupacion">Override agrupación (solo esta sesión)</label>
                    </div>
                </div>
            </div>

            <div id="panel-override-agrupacion" class="form-group row" style="display:none">
                <label class="col-lg-2 control-label text-right pr-2">Agrupación</label>
                <div class="col-lg-10">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" style="max-width:720px">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr>
                                    <th>Módulo</th>
                                    <th>Modo</th>
                                    <th>Por moneda</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($modulos_etiquetas as $codigo => $etiqueta)
                                    @php $c = $criterios_ui[$codigo] ?? ['modo' => 'por_operacion', 'separar_por_moneda' => true]; @endphp
                                    <tr>
                                        <td>{{ $etiqueta }}</td>
                                        <td>
                                            <select name="agrup_modo[{{ $codigo }}]" class="form-control form-control-sm">
                                                <option value="por_operacion" {{ ($c['modo'] ?? '') === 'por_operacion' ? 'selected' : '' }}>Por operación</option>
                                                <option value="resumido_mensual" {{ ($c['modo'] ?? '') === 'resumido_mensual' ? 'selected' : '' }}>Resumido mensual</option>
                                                <option value="resumido_anual" {{ ($c['modo'] ?? '') === 'resumido_anual' ? 'selected' : '' }}>Resumido anual</option>
                                            </select>
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox" name="agrup_moneda[{{ $codigo }}]" value="1"
                                                {{ ! empty($c['separar_por_moneda']) ? 'checked' : '' }}>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="form-group row mb-0">
                <div class="col-lg-10 offset-lg-2">
                    <button type="submit" class="btn btn-primary btn-sm" id="btn-consultar">
                        <i class="fa fa-search"></i> Consultar
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

@if ($consultado)
    <div class="card card-info mt-3">
        <div class="card-header d-flex align-items-center flex-wrap">
            <h3 class="card-title mb-0 mr-3">Resultado</h3>
            @if (! empty($filtrosQuery))
                <div class="ml-auto">
                    <span class="js-export-libro-diario-wrap">
                        @include('includes.exportar-tabla-queryparams', [
                            'ruta' => 'listar_libro_diario',
                            'queryparams' => $filtrosQuery,
                        ])
                    </span>
                </div>
            @endif
        </div>
        <div class="card-body">
            @if ($subtitulo !== '')
                <p class="text-muted small mb-2">{{ $subtitulo }}</p>
            @endif
            @if (! empty($empresas_texto))
                <p class="small mb-2">
                    <strong>Empresas:</strong> {{ $empresas_texto }}
                    @if (count($filtros['empresa_ids'] ?? []) > 1)
                        ·
                        @if ($filtros['consolidar_empresas'] ?? true)
                            consolidado
                        @else
                            un bloque por empresa
                        @endif
                    @endif
                    @if (! empty($moneda))
                        · <strong>Expresado en:</strong> {{ $moneda->nombre ?? '' }} ({{ $moneda->abreviatura ?? '' }})
                    @endif
                </p>
            @endif
            @foreach ($advertencias as $aviso)
                <div class="alert alert-warning py-2">{{ $aviso }}</div>
            @endforeach
            @if ($totales)
                <p class="mb-2">
                    Asientos: <strong>{{ number_format((int) $totales['asientos'], 0, ',', '.') }}</strong>
                    · Líneas: <strong>{{ number_format((int) $totales['lineas'], 0, ',', '.') }}</strong>
                    · Debe: <strong>{{ number_format((float) $totales['debe'], 2, ',', '.') }}</strong>
                    · Haber: <strong>{{ number_format((float) $totales['haber'], 2, ',', '.') }}</strong>
                </p>
            @endif

            <div class="tabla-ancha-grilla" data-tabla-ancha>
                <div class="tabla-ancha-scroll-top" hidden>
                    <div class="tabla-ancha-scroll-top-inner"></div>
                </div>
                <div class="tabla-ancha-wrap">
                    <table class="table table-sm table-bordered mb-0 tabla-ancha" id="tabla-paginada">
                        <thead style="background:#85C1E9;color:#17202A;">
                            <tr>
                                <th>Nro. Cta.</th>
                                <th>Descripción</th>
                                <th class="text-right">Debe</th>
                                <th class="text-right">Haber</th>
                                <th>Descripción movimiento</th>
                                <th>Comprobante</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($bloques ?? [] as $bloque)
                                @include('contable.libro_diario.partials.bloque_asiento', [
                                    'bloque' => $bloque,
                                    'puede_ver_asiento' => $puede_ver_asiento,
                                    'pantalla' => true,
                                ])
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted">Sin asientos para el filtro.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($bloques instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                <div class="mt-2 d-flex justify-content-between align-items-center flex-wrap">
                    <div class="small text-muted">
                        @if ($bloques->total() > 0)
                            {{ $bloques->firstItem() }}–{{ $bloques->lastItem() }} de {{ $bloques->total() }}
                        @endif
                    </div>
                    {{ $bloques->links() }}
                </div>
            @endif
        </div>
    </div>
@endif
@endsection
