@extends("theme.$theme.layout")
@section('titulo')
    Órdenes de pago en PDF
@endsection

@section('styles')
<style>
    .op-pdf-hero {
        background: linear-gradient(135deg, #eaf4fb 0%, #f7fafc 55%, #eef6f1 100%);
        border: 1px solid #d6e6f0;
        border-radius: 8px;
        padding: 1rem 1.15rem;
        margin-bottom: 1rem;
    }
    .op-pdf-hero h4 {
        font-size: 1.15rem;
        margin: 0 0 .35rem;
        color: #1a5276;
        font-weight: 700;
    }
    .op-pdf-hero p {
        margin: 0;
        color: #566573;
        font-size: .9rem;
        max-width: 52rem;
    }
    .op-pdf-rango {
        background: #fff;
        border: 1px solid #c5d8e8;
        border-radius: 8px;
        padding: .85rem 1rem .5rem;
        margin-bottom: .75rem;
        box-shadow: 0 1px 0 rgba(26, 82, 118, .04);
    }
    .op-pdf-rango .op-pdf-rango-titulo {
        font-size: .78rem;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #1a5276;
        font-weight: 700;
        margin-bottom: .65rem;
    }
    .op-pdf-rango .form-control {
        font-size: 1.05rem;
        font-weight: 600;
        letter-spacing: .02em;
    }
    .op-pdf-rango .op-pdf-guion {
        display: flex;
        align-items: center;
        justify-content: center;
        height: calc(1.5em + .75rem + 2px);
        color: #7f8c8d;
        font-weight: 700;
        font-size: 1.25rem;
    }
    .op-pdf-modo-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: .65rem;
        margin-bottom: .25rem;
    }
    .op-pdf-modo-card {
        border: 1px solid #d5dde3;
        border-radius: 8px;
        padding: .75rem .9rem;
        background: #fff;
        cursor: pointer;
        transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
        user-select: none;
    }
    .op-pdf-modo-card:hover {
        border-color: #85C1E9;
    }
    .op-pdf-modo-card.op-pdf-modo-activo {
        border-color: #1a5276;
        background: #eaf4fb;
        box-shadow: inset 0 0 0 1px #1a5276;
    }
    .op-pdf-modo-card strong {
        display: block;
        color: #1a5276;
        margin-bottom: .15rem;
    }
    .op-pdf-modo-card span {
        display: block;
        color: #5d6d7e;
        font-size: .82rem;
        line-height: 1.35;
    }
    .op-pdf-modo-card input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }
    .op-pdf-acciones {
        display: flex;
        flex-wrap: wrap;
        gap: .45rem;
        align-items: center;
    }
    .op-pdf-badge-rango {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        background: #1a5276;
        color: #fff;
        border-radius: 999px;
        padding: .2rem .7rem;
        font-size: .78rem;
        font-weight: 600;
    }
</style>
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/compras/pagoproveedor_pdf_lote/filtro.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/compras/pagoproveedor_pdf_lote/filtro.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@section('contenido')
@php
    $filas = $filas ?? collect();
    $filtros = $filtros ?? [];
    $numeroDesde = $filtros['numero_desde'] ?? '';
    $numeroHasta = $filtros['numero_hasta'] ?? '';
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @if (! empty($error))
            <div class="alert alert-danger py-2">{{ $error }}</div>
        @endif

        <div class="op-pdf-hero">
            <h4><i class="fa fa-file-pdf-o"></i> Emisión de OP en PDF</h4>
            <p>
                Como en Anita: indique de qué número de orden de pago a cuál, consulte el listado
                y baje <strong>un PDF único</strong> con todas las OP seguidas, o un <strong>ZIP</strong> con un PDF por OP.
                Ideal para mandar una muestra a Impuestos.
            </p>
        </div>

        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Órdenes de pago en PDF</h3>
                <div class="card-tools">
                    <a href="{{ route('pagoproveedor_pdf_lote') }}" class="btn btn-outline-secondary btn-sm" title="Limpiar filtros">
                        <i class="fa fa-eraser"></i> Limpiar
                    </a>
                </div>
            </div>

            <form method="get" action="{{ route('pagoproveedor_pdf_lote') }}" id="form-pagoproveedor-pdf-lote" class="mb-0">
                <input type="hidden" name="consultar" value="1">
                <div class="card-body pb-2">
                    @include('includes.form-empresa-asignada', [
                        'empresa_query' => $empresa_query,
                        'empresa_id' => $filtros['empresa_id'] ?? '',
                        'label' => 'Empresa',
                        'col_label' => 'col-lg-2 control-label text-right',
                        'col_input' => 'col-lg-4',
                        'required' => true,
                    ])

                    <div class="op-pdf-rango">
                        <div class="op-pdf-rango-titulo">
                            <i class="fa fa-exchange"></i> Rango de OP (número de transacción)
                        </div>
                        <div class="form-group row mb-2">
                            <label for="numero_desde" class="col-lg-2 control-label text-right requerido">OP desde</label>
                            <div class="col-lg-3">
                                <input type="number" min="1" step="1" name="numero_desde" id="numero_desde"
                                    class="form-control" inputmode="numeric" placeholder="Ej. 126500"
                                    value="{{ $numeroDesde }}" required>
                            </div>
                            <div class="col-lg-1 op-pdf-guion d-none d-lg-flex">→</div>
                            <label for="numero_hasta" class="col-lg-2 control-label text-right requerido d-lg-none">OP hasta</label>
                            <label for="numero_hasta" class="col-lg-1 control-label text-right requerido d-none d-lg-block">Hasta</label>
                            <div class="col-lg-3">
                                <input type="number" min="1" step="1" name="numero_hasta" id="numero_hasta"
                                    class="form-control" inputmode="numeric" placeholder="Ej. 126520"
                                    value="{{ $numeroHasta }}" required>
                            </div>
                        </div>
                        <div class="form-group row mb-0">
                            <label for="sucursal" class="col-lg-2 control-label text-right">Sucursal</label>
                            <div class="col-lg-2">
                                <input type="number" min="0" step="1" name="sucursal" id="sucursal"
                                    class="form-control"
                                    value="{{ $filtros['sucursal'] ?? '' }}"
                                    placeholder="Todas"
                                    title="Vacío = todas las sucursales. En AGG suele ser 1.">
                            </div>
                            <div class="col-lg-8">
                                <small class="form-text text-muted mb-0 pt-2">
                                    Use el número que ve en el listado (ej. OPP <strong>1-126512</strong> → sucursal 1, número 126512).
                                    Vacío en sucursal incluye todas.
                                    También entran las OPP y OPA cargadas por ingresos y egresos.
                                </small>
                            </div>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label class="col-lg-2 control-label text-right requerido">Tipo</label>
                        <div class="col-lg-10 pt-1">
                            <input type="hidden" name="tipos_enviados" value="1">
                            @foreach (\App\Support\Compras\PagoproveedorPdfLoteFiltros::TIPOS as $tipoClave => $tipoNombre)
                                <label class="mr-3 mb-1" style="font-weight: normal;">
                                    <input type="checkbox" name="tipos[]" value="{{ $tipoClave }}"
                                        @checked(in_array($tipoClave, $filtros['tipos'] ?? ['opp', 'opa'], true))>
                                    {{ $tipoNombre }}
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="fecha_desde" class="col-lg-2 control-label text-right">Fecha desde</label>
                        <div class="col-lg-2">
                            <input type="date" name="fecha_desde" id="fecha_desde" class="form-control"
                                value="{{ $filtros['fecha_desde'] ?? '' }}">
                        </div>
                        <label for="fecha_hasta" class="col-lg-2 control-label text-right">Fecha hasta</label>
                        <div class="col-lg-2">
                            <input type="date" name="fecha_hasta" id="fecha_hasta" class="form-control"
                                value="{{ $filtros['fecha_hasta'] ?? '' }}">
                        </div>
                        <div class="col-lg-4 pt-1">
                            <label class="mb-0" style="font-weight: normal;">
                                <input type="hidden" name="solo_activas" value="0">
                                <input type="checkbox" name="solo_activas" value="1"
                                    @checked(! empty($filtros['solo_activas'] ?? true))>
                                Solo confirmadas / pagadas / conciliadas
                            </label>
                        </div>
                    </div>

                    <div class="form-group row mb-0">
                        <div class="col-lg-2 d-none d-lg-block"></div>
                        <div class="col-lg-10">
                            <button type="submit" class="btn btn-primary" id="btn-consultar-op-pdf">
                                <i class="fa fa-search"></i> Consultar rango
                            </button>
                            <span class="text-muted small ml-2">
                                Máximo {{ $max_op ?? 400 }} OP por descarga.
                            </span>
                        </div>
                    </div>
                </div>
            </form>

            @include('includes.proceso_overlay_aviso', [
                'overlayId' => 'pagoproveedor-pdf-lote-overlay',
                'tituloId' => 'pagoproveedor-pdf-lote-titulo',
                'subtituloId' => 'pagoproveedor-pdf-lote-subtitulo',
                'titulo' => 'Preparando descarga…',
                'subtitulo' => 'Puede demorar si el rango es amplio. No cierre la página.',
            ])

            @if ($consultado ?? false)
                <div class="card-body p-0 border-top">
                    @if (! empty($aviso_tope))
                        <div class="alert alert-warning py-2 px-3 mb-0 small rounded-0">
                            <i class="fa fa-exclamation-triangle"></i> {{ $aviso_tope }}
                        </div>
                    @endif

                    <div class="d-flex flex-wrap align-items-center justify-content-between px-3 py-2 border-bottom bg-light">
                        <div class="small mb-1 mb-md-0">
                            <span class="op-pdf-badge-rango">
                                <i class="fa fa-list"></i>
                                {{ $filas->count() }} OP
                            </span>
                            @if ($numeroDesde || $numeroHasta)
                                <span class="text-muted ml-2">
                                    {{ $numeroDesde ?: '…' }} → {{ $numeroHasta ?: '…' }}
                                </span>
                            @endif
                            <span class="text-muted ml-2">Seleccionadas: <strong id="op-pdf-conteo">0</strong></span>
                        </div>

                        @if ($filas->count() > 0)
                            <div class="op-pdf-acciones">
                                <button type="button" class="btn btn-success btn-sm js-op-pdf-descargar"
                                    data-solo-marcadas="0"
                                    title="Descarga todas las OP del listado en el formato elegido">
                                    <i class="fa fa-download"></i> Descargar todo
                                </button>
                                <button type="button" class="btn btn-outline-primary btn-sm js-op-pdf-descargar"
                                    data-solo-marcadas="1"
                                    title="Descarga solo las OP tildadas">
                                    <i class="fa fa-check-square-o"></i> Descargar <span class="js-op-pdf-marcados-label">marcadas</span>
                                </button>
                            </div>
                        @endif
                    </div>

                    @if ($filas->count() > 0)
                        <form method="get" action="{{ route('pagoproveedor_pdf_lote_descargar') }}" id="form-op-pdf-descarga" class="d-none">
                            <input type="hidden" name="empresa_id" value="{{ (int) ($filtros['empresa_id'] ?? 0) }}">
                            <input type="hidden" name="numero_desde" value="{{ $filtros['numero_desde'] ?? '' }}">
                            <input type="hidden" name="numero_hasta" value="{{ $filtros['numero_hasta'] ?? '' }}">
                            <input type="hidden" name="sucursal" value="{{ $filtros['sucursal'] ?? '' }}">
                            <input type="hidden" name="fecha_desde" value="{{ $filtros['fecha_desde'] ?? '' }}">
                            <input type="hidden" name="fecha_hasta" value="{{ $filtros['fecha_hasta'] ?? '' }}">
                            <input type="hidden" name="solo_activas" value="{{ ! empty($filtros['solo_activas']) ? 1 : 0 }}">
                            <input type="hidden" name="tipos_enviados" value="1">
                            <input type="hidden" name="modo" id="op-pdf-modo" value="pdf">
                            @foreach ($filtros['tipos'] ?? [] as $tipoMarcado)
                                <input type="hidden" name="tipos[]" value="{{ $tipoMarcado }}">
                            @endforeach
                        </form>

                        <div class="px-3 pt-3 pb-1">
                            <div class="op-pdf-modo-grid">
                                <label class="op-pdf-modo-card op-pdf-modo-activo mb-0" data-modo="pdf">
                                    <input type="radio" name="modo_ui" value="pdf" checked>
                                    <strong><i class="fa fa-file-pdf-o"></i> PDF único</strong>
                                    <span>Todas las OP del rango en un solo archivo, una detrás de otra (como el listado completo de Anita).</span>
                                </label>
                                <label class="op-pdf-modo-card mb-0" data-modo="zip">
                                    <input type="radio" name="modo_ui" value="zip">
                                    <strong><i class="fa fa-file-archive-o"></i> ZIP OP por OP</strong>
                                    <span>Un PDF por cada orden de pago, empaquetados en un ZIP para revisar o enviar por separado.</span>
                                </label>
                            </div>
                        </div>
                    @endif

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-hover mb-0" style="font-size: 0.85rem;">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr>
                                    <th class="text-center" style="width: 36px;" title="Marcar / desmarcar todas">
                                        <input type="checkbox" id="op-pdf-todas">
                                    </th>
                                    <th>OP</th>
                                    <th>Fecha</th>
                                    <th>Proveedor</th>
                                    <th>Estado</th>
                                    <th class="text-right">Monto</th>
                                    <th class="text-center" style="width: 100px;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($filas as $fila)
                                    <tr>
                                        <td class="text-center">
                                            <input type="checkbox" class="op-pdf-check" value="{{ ($fila['origen'] ?? 'pp') === 'ie' ? 'ie' : 'pp' }}:{{ $fila['id'] }}" checked>
                                        </td>
                                        <td>
                                            <strong>{{ $fila['etiqueta'] }}</strong>
                                            <div class="small text-muted">{{ $fila['tipo'] }}</div>
                                        </td>
                                        <td>{{ $fila['fecha'] }}</td>
                                        <td>{{ $fila['proveedor'] }}</td>
                                        <td>{{ $fila['estado'] }}</td>
                                        <td class="text-right">{{ number_format((float) $fila['monto'], 2, ',', '.') }}</td>
                                        <td class="text-center text-nowrap">
                                            @if (($puede_editar ?? false) && ! empty($fila['editar_url']))
                                                <a class="btn-accion-tabla tooltipsC" title="Editar"
                                                   href="{{ $fila['editar_url'] }}"
                                                   target="_blank" rel="noopener">
                                                    <i class="fa fa-edit"></i>
                                                </a>
                                            @endif
                                            <a class="btn-accion-tabla tooltipsC" title="Ver PDF"
                                               href="{{ $fila['pdf_url'] }}"
                                               target="_blank" rel="noopener">
                                                <i class="fa fa-file-pdf"></i>
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-3">
                                            No hay órdenes de pago en ese rango.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
