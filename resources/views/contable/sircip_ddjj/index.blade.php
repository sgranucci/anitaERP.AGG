@extends("theme.$theme.layout")
@section('titulo')
    SIRCIP — DDJJ mensual
@endsection

@section('contenido')
@php
    $meses = [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];
    $tiposRegistro = [1 => '1 — Padr&oacute;n', 2 => '2 — Informativo (0 %)', 4 => '4 — No inscripto', 5 => '5 — Sobretasa falta de alta'];
    $tiposComprobante = [1 => 'Factura', 2 => 'Nota de d&eacute;bito', 102 => 'Nota de cr&eacute;dito'];
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">SIRCIP — Declaraci&oacute;n jurada mensual de percepciones</h3>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3">
                    Arma el TXT (17 campos, separado por comas) con las percepciones SIRCIP del per&iacute;odo, listo para subir al portal de COMARB dentro de un ZIP.
                    El portal pide la <strong>cantidad de registros</strong> y el <strong>monto acumulado</strong>: salen en el resumen. Solo consulta; no modifica comprobantes.
                </p>
                <form method="get" action="{{ route('sircip_ddjj') }}" class="mb-3">
                    <input type="hidden" name="consultar" value="1">
                    @include('includes.form-empresa-asignada', [
                        'empresa_query' => $empresa_query,
                        'empresa_id' => $filtros['empresa_id'],
                        'required' => true,
                        'col_label' => 'col-lg-2',
                        'col_input' => 'col-lg-3',
                    ])
                    <div class="form-group row">
                        <label class="col-lg-2 control-label requerido" for="mes">Per&iacute;odo</label>
                        <div class="col-lg-4">
                            <div class="row">
                                <div class="col-md-7 mb-2 mb-md-0">
                                    <select name="mes" id="mes" class="form-control" required aria-label="Mes">
                                        @foreach ($meses as $num => $nombre)
                                            <option value="{{ $num }}" @selected($filtros['mes'] === $num)>{{ str_pad((string) $num, 2, '0', STR_PAD_LEFT) }} — {{ $nombre }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-5">
                                    <input type="number" name="anio" id="anio" class="form-control" min="2000" max="2100" step="1" required aria-label="A&ntilde;o" value="{{ $filtros['anio'] }}" placeholder="AAAA">
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-3">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-search"></i> Consultar</button>
                            @if ($resultado && $resultado['errores'] === [] && $resultado['registros'] > 0 && can('exportar-sircip-ddjj', false))
                                <a class="btn btn-success btn-sm" href="{{ route('exportar_sircip_ddjj', $filtrosQuery) }}"><i class="fa fa-file-archive-o"></i> Descargar ZIP</a>
                            @endif
                        </div>
                    </div>
                </form>

                @if ($resultado)
                    <div class="row mb-3">
                        <div class="col-md-3"><div class="info-box"><div class="info-box-content"><span class="info-box-text">Cantidad de registros</span><span class="info-box-number">{{ number_format($resultado['registros'], 0, ',', '.') }}</span></div></div></div>
                        <div class="col-md-3"><div class="info-box"><div class="info-box-content"><span class="info-box-text">Monto acumulado (percibido)</span><span class="info-box-number">$ {{ number_format($resultado['monto_percibido'], 2, ',', '.') }}</span></div></div></div>
                        <div class="col-md-3"><div class="info-box"><div class="info-box-content"><span class="info-box-text">Monto sujeto acumulado</span><span class="info-box-number">$ {{ number_format($resultado['monto_sujeto'], 2, ',', '.') }}</span></div></div></div>
                        <div class="col-md-3">
                            @foreach ($resultado['por_tipo'] as $tipo => $d)
                                <div class="small">Tipo {!! $tiposRegistro[$tipo] ?? $tipo !!}: <strong>{{ $d['registros'] }}</strong> reg. · $ {{ number_format($d['percibido'], 2, ',', '.') }}</div>
                            @endforeach
                        </div>
                    </div>

                    @if ($resultado['errores'] !== [])
                        <div class="alert alert-danger">
                            <strong>Errores: no se puede generar el archivo hasta corregirlos.</strong>
                            <ul class="mb-0">@foreach ($resultado['errores'] as $e)<li>{{ $e }}</li>@endforeach</ul>
                        </div>
                    @endif
                    @if ($resultado['advertencias'] !== [])
                        <div class="alert alert-warning">
                            <strong>Controles a revisar</strong> (no impiden la descarga):
                            <ul class="mb-0">@foreach ($resultado['advertencias'] as $a)<li>{{ $a }}</li>@endforeach</ul>
                        </div>
                    @endif
                    @if ($resultado['registros'] === 0 && $resultado['errores'] === [])
                        <div class="alert alert-info">No hay percepciones SIRCIP en el per&iacute;odo.</div>
                    @endif

                    @if ($filas && $filas->total() > 0)
                        <div class="tabla-ancha-grilla" data-tabla-ancha>
                            <div class="tabla-ancha-scroll-top" hidden><div class="tabla-ancha-scroll-top-inner"></div></div>
                            <div class="tabla-ancha-wrap">
                                <table class="table table-sm table-bordered mb-0 tabla-ancha" id="tabla-paginada">
                                    <thead style="background:#85C1E9;color:#17202A;">
                                        <tr>
                                            <th>CUIT cliente</th><th>CRC</th><th>Fecha</th><th>Tipo reg.</th><th>Jur.</th><th>Comprobante</th>
                                            <th>PV</th><th>N&uacute;mero</th><th class="text-right">Monto sujeto</th><th class="text-right">Al&iacute;cuota</th>
                                            <th class="text-right">Percibido</th><th>Comprobante original</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($filas as $c)
                                            <tr>
                                                <td>{{ $c[0] }}</td><td>{{ $c[1] }}</td><td>{{ $c[2] }}</td><td>{{ $c[4] }}</td><td>{{ $c[6] }}</td>
                                                <td>{!! $tiposComprobante[(int) $c[7]] ?? $c[7] !!} {{ $c[8] }}</td>
                                                <td>{{ $c[9] }}</td><td>{{ $c[10] }}</td>
                                                <td class="text-right">{{ number_format((float) $c[11], 2, ',', '.') }}</td>
                                                <td class="text-right">{{ number_format((float) $c[12], 2, ',', '.') }}</td>
                                                <td class="text-right">{{ number_format((float) $c[13], 2, ',', '.') }}</td>
                                                <td>{{ $c[14] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="mt-2 d-flex justify-content-between align-items-center">
                            <small class="text-muted">Registros {{ $filas->firstItem() }}–{{ $filas->lastItem() }} de {{ $filas->total() }}</small>
                            {{ $filas->links() }}
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
@endsection
