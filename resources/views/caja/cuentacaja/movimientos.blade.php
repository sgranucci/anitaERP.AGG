@extends("theme.$theme.layout")
@section('titulo')
    Movimientos de caja
@endsection

@section('styles')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<style>
    .cc-mov-ficha .info-box { min-height: 78px; }
    .cc-mov-ficha .info-box-icon { width: 70px; font-size: 1.35rem; }
    .cc-mov-ficha .info-box-number { font-size: 1.15rem; }
    .cc-mov-chips .btn { margin-bottom: .15rem; }
</style>
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/caja/cuentacaja/movimientos.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/cuentacaja/movimientos.js')) ?: time() }}"></script>
@endsection

@php
    use App\Support\Caja\MovimientosCajaReporteFiltros;

    $cuenta = $cuenta ?? null;
    $filtros = $filtros ?? [];
    $filtrosQuery = $filtrosQuery ?? [];
    $empresaScope = $empresaScope ?? 'fija';
    $empresaId = (int) ($empresaId ?? 0);
    $resultado = $resultado ?? null;
    $modoConsulta = (bool) ($modoConsulta ?? false);
    $codigo = trim((string) ($cuenta->codigo ?? ''));
    $nombre = trim((string) ($cuenta->nombre ?? ''));
    $etiqueta = $codigo !== '' && $nombre !== '' ? $codigo.' — '.$nombre : ($nombre !== '' ? $nombre : $codigo);
    $empresaNombre = trim((string) (optional($cuenta->empresas)->nombre ?? ''));
    $moneda = trim((string) (optional($cuenta->monedas)->abreviatura ?: optional($cuenta->monedas)->nombre));
    $tipoActual = (string) ($filtros['tipo_listado'] ?? MovimientosCajaReporteFiltros::TIPO_TODOS);
    $estadoActual = (string) ($filtros['estado'] ?? MovimientosCajaReporteFiltros::ESTADO_ACTIVOS);
    $tipos = [
        MovimientosCajaReporteFiltros::TIPO_TODOS => 'Todos',
        MovimientosCajaReporteFiltros::TIPO_COBRO => 'Cobros',
        MovimientosCajaReporteFiltros::TIPO_PAGO => 'Pagos',
        MovimientosCajaReporteFiltros::TIPO_IEV => 'Ingresos y egresos',
    ];
    $estados = [
        MovimientosCajaReporteFiltros::ESTADO_ACTIVOS => 'Activos',
        MovimientosCajaReporteFiltros::ESTADO_ANULADOS => 'Anulados',
        MovimientosCajaReporteFiltros::ESTADO_TODOS => 'Todos',
    ];
    $urlChip = function (array $extra) use ($filtrosQuery, $cuenta) {
        $q = $filtrosQuery;
        foreach ($extra as $clave => $valor) {
            if ($valor === null) {
                unset($q[$clave]);
            } else {
                $q[$clave] = $valor;
            }
        }
        unset($q['page']);

        return route('movimientos_cuentacaja', array_merge(['id' => $cuenta->id], $q));
    };
    $neto = (float) ($resultado['total_neto'] ?? 0);
@endphp

@section('contenido')
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'movimientos-cuentacaja-overlay',
    'tituloId' => 'movimientos-cuentacaja-titulo',
    'subtituloId' => 'movimientos-cuentacaja-subtitulo',
    'titulo' => 'Consultando movimientos…',
    'subtitulo' => 'Puede demorar según el período. No cierre la página.',
])
<div class="row cc-mov-ficha">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fa fa-folder-open"></i>
                    Movimientos: {{ $etiqueta }}
                </h3>
                <div class="card-tools">
                    @if ($modoConsulta)
                        <button type="button" class="btn btn-light btn-sm" onclick="window.close()">
                            <i class="fa fa-times"></i> Cerrar solapa
                        </button>
                    @else
                        <a href="{{ route('cuentacaja') }}" class="btn btn-light btn-sm">
                            <i class="fa fa-reply-all"></i> Volver al listado
                        </a>
                    @endif
                </div>
            </div>

            <form method="get"
                  action="{{ route('movimientos_cuentacaja', ['id' => $cuenta->id]) }}"
                  id="form-movimientos-cuentacaja"
                  class="mb-0">
                <input type="hidden" name="tipo_listado" value="{{ $tipoActual }}">
                <input type="hidden" name="estado" value="{{ $estadoActual }}">
                @if ($empresaScope === 'una' && $empresaId > 0)
                    <input type="hidden" name="empresa_id" value="{{ $empresaId }}">
                @elseif ($empresaScope === 'todas')
                    <input type="hidden" name="empresa_todas" value="1">
                @endif
                @if (($filtrosQuery['origen'] ?? '') !== '')
                    <input type="hidden" name="origen" value="{{ $filtrosQuery['origen'] }}">
                @endif
                @if (($filtrosQuery['vista'] ?? '') !== '')
                    <input type="hidden" name="vista" value="{{ $filtrosQuery['vista'] }}">
                @endif

                <div class="card-body border-bottom py-3">
                    <div class="d-flex flex-wrap align-items-center text-muted small mb-3">
                        @if ($empresaNombre !== '')
                            <span class="mr-3"><i class="fa fa-building"></i> {{ $empresaNombre }}</span>
                        @elseif ($empresaScope !== 'fija')
                            <span class="mr-3"><i class="fa fa-building"></i> Multiempresa</span>
                        @endif
                        @if ($moneda !== '')
                            <span class="mr-3"><i class="fa fa-money"></i> {{ $moneda }}</span>
                        @endif
                        <span>Libro de la cuenta: cobros, pagos, ingresos y egresos, y cheques propios emitidos.</span>
                    </div>

                    <div class="form-row align-items-end">
                        <div class="col-sm-6 col-md-2 mb-2">
                            <label for="fecha_desde" class="small text-muted mb-1">Desde</label>
                            <input type="date" name="fecha_desde" id="fecha_desde" class="form-control form-control-sm" required
                                   value="{{ $filtros['fecha_desde'] ?? '' }}">
                        </div>
                        <div class="col-sm-6 col-md-2 mb-2">
                            <label for="fecha_hasta" class="small text-muted mb-1">Hasta</label>
                            <input type="date" name="fecha_hasta" id="fecha_hasta" class="form-control form-control-sm" required
                                   value="{{ $filtros['fecha_hasta'] ?? '' }}">
                        </div>
                        <div class="col-sm-6 col-md-2 mb-2">
                            <label for="orden" class="small text-muted mb-1">Orden</label>
                            <select name="orden" id="orden" class="form-control form-control-sm">
                                <option value="fecha" @selected(($filtros['orden'] ?? '') === 'fecha')>Fecha</option>
                                <option value="numero" @selected(($filtros['orden'] ?? '') === 'numero')>Número</option>
                                <option value="tipo" @selected(($filtros['orden'] ?? '') === 'tipo')>Tipo</option>
                            </select>
                        </div>
                        <div class="col-sm-6 col-md-2 mb-2">
                            <label for="modelo" class="small text-muted mb-1">Modelo</label>
                            <select name="modelo" id="modelo" class="form-control form-control-sm">
                                <option value="resumido" @selected(($filtros['formato'] ?? '') === 'resumido')>Resumido</option>
                                <option value="completo" @selected(($filtros['formato'] ?? '') === 'completo')>Completo</option>
                            </select>
                        </div>
                        <div class="col-sm-12 col-md-4 mb-2 text-md-right">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="fa fa-search"></i> Consultar
                            </button>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center cc-mov-chips mt-2" style="gap:.35rem 1.25rem;">
                        <div>
                            <span class="text-muted small mr-1">Tipo</span>
                            <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Tipo de movimiento">
                                @foreach ($tipos as $valorTipo => $etiquetaTipo)
                                    <a href="{{ $urlChip(['tipo_listado' => $valorTipo]) }}"
                                       class="btn {{ $tipoActual === $valorTipo ? 'btn-primary' : 'btn-outline-primary' }}">
                                        {{ $etiquetaTipo }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <span class="text-muted small mr-1">Estado</span>
                            <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Estado">
                                @foreach ($estados as $valorEstado => $etiquetaEstado)
                                    <a href="{{ $urlChip(['estado' => $valorEstado]) }}"
                                       class="btn {{ $estadoActual === $valorEstado ? 'btn-primary' : 'btn-outline-primary' }}">
                                        {{ $etiquetaEstado }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    @if ($mostrarChipsEmpresa ?? false)
                        <div class="d-flex flex-wrap align-items-center cc-mov-chips mt-3">
                            <span class="text-muted small mr-2"><i class="fa fa-building"></i> Empresa</span>
                            <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Empresa">
                                @foreach ($empresa_query as $emp)
                                    <a href="{{ $urlChip(['empresa_id' => $emp->id, 'empresa_todas' => null]) }}"
                                       class="btn {{ $empresaScope === 'una' && $empresaId === (int) $emp->id ? 'btn-primary' : 'btn-outline-primary' }}">
                                        {{ $emp->nombre }}
                                    </a>
                                @endforeach
                                <a href="{{ $urlChip(['empresa_todas' => 1, 'empresa_id' => null]) }}"
                                   class="btn {{ $empresaScope === 'todas' ? 'btn-primary' : 'btn-outline-primary' }}">
                                    Todas mis empresas
                                </a>
                            </div>
                        </div>
                    @endif
                </div>
            </form>

            <div class="card-body">
                @if ($resultado === null)
                    <div class="alert alert-warning mb-0">
                        No hay empresas habilitadas para ver los movimientos de esta cuenta.
                    </div>
                @else
                    <div class="row mb-3">
                        <div class="col-md-3 mb-2">
                            <div class="info-box mb-0 bg-light">
                                <span class="info-box-icon bg-primary"><i class="fas fa-list"></i></span>
                                <span class="info-box-content">
                                    <span class="info-box-text">Movimientos</span>
                                    <span class="info-box-number">{{ number_format((int) $resultado['total_registros'], 0, ',', '.') }}</span>
                                </span>
                            </div>
                        </div>
                        <div class="col-md-3 mb-2">
                            <div class="info-box mb-0 bg-light">
                                <span class="info-box-icon bg-success"><i class="fas fa-arrow-down"></i></span>
                                <span class="info-box-content">
                                    <span class="info-box-text">Ingresos</span>
                                    <span class="info-box-number">{{ number_format((float) $resultado['total_ingreso'], 2, ',', '.') }}</span>
                                </span>
                            </div>
                        </div>
                        <div class="col-md-3 mb-2">
                            <div class="info-box mb-0 bg-light">
                                <span class="info-box-icon bg-danger"><i class="fas fa-arrow-up"></i></span>
                                <span class="info-box-content">
                                    <span class="info-box-text">Egresos</span>
                                    <span class="info-box-number">{{ number_format((float) $resultado['total_egreso'], 2, ',', '.') }}</span>
                                </span>
                            </div>
                        </div>
                        <div class="col-md-3 mb-2">
                            <div class="info-box mb-0 {{ $neto < 0 ? 'bg-light' : 'bg-info' }}">
                                <span class="info-box-icon {{ $neto < 0 ? 'bg-secondary' : 'bg-white' }}"><i class="fas fa-balance-scale"></i></span>
                                <span class="info-box-content">
                                    <span class="info-box-text {{ $neto < 0 ? '' : 'text-white' }}">Neto</span>
                                    <span class="info-box-number {{ $neto < 0 ? '' : 'text-white' }}">{{ number_format($neto, 2, ',', '.') }}</span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <p class="text-muted small mb-2">El saldo de cada fila es el acumulado dentro del período consultado.</p>

                    <div class="d-flex justify-content-end mb-2">
                        @include('includes.exportar-tabla-id', [
                            'ruta' => 'listar_movimientos_cuentacaja',
                            'id' => $cuenta->id,
                            'busqueda' => '',
                            'queryExtra' => $filtrosQuery,
                            'variant' => 'compact',
                        ])
                    </div>

                    <div class="tabla-ancha-grilla" data-tabla-ancha>
                        <div class="tabla-ancha-scroll-top" hidden>
                            <div class="tabla-ancha-scroll-top-inner"></div>
                        </div>
                        <div class="tabla-ancha-wrap">
                            @include('caja.movimientos_caja_reporte.partials.tabla_datos', [
                                'filas' => $filasPaginadas,
                                'tablaAncha' => true,
                                'ocultarGrupoCuenta' => true,
                                'puede_ver_ingresoegreso' => $puede_ver_ingresoegreso ?? false,
                                'puede_ver_cobranza' => $puede_ver_cobranza ?? false,
                                'puede_ver_pagoproveedor' => $puede_ver_pagoproveedor ?? false,
                                'puede_ver_cuentacaja' => false,
                            ])
                        </div>
                    </div>
                @endif
            </div>
            @if ($filasPaginadas)
                <div class="card-footer clearfix">
                    @if ($filasPaginadas->total() > 0)
                        <span class="text-muted small mr-2">
                            {{ $filasPaginadas->firstItem() }}–{{ $filasPaginadas->lastItem() }}
                            de {{ $filasPaginadas->total() }}
                        </span>
                    @endif
                    {{ $filasPaginadas->appends($filtrosQuery)->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
