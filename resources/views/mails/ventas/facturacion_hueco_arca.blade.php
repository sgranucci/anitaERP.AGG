@php
    $cargados = $informe['cargados'] ?? [];
    $errores = $informe['errores'] ?? [];
    $omitidos = $informe['omitidos'] ?? [];
    $hayMtxca = collect($cargados)->contains(fn ($f) => ($f['modo'] ?? '') === 'mtxca');
    $hayResumen = collect($cargados)->contains(fn ($f) => ($f['modo'] ?? '') !== 'mtxca');
    $hayReemplazo = collect($cargados)->contains(fn ($f) => ! empty($f['reemplazo']));
    $hayAnulados = collect($cargados)->contains(fn ($f) => ! empty($f['nota_credito']));
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Huecos ARCA</title>
</head>
<body style="font-family: Arial, sans-serif; color:#222; font-size:14px;">
<h2 style="margin:0 0 8px 0;">Comprobantes autorizados en ARCA que no estaban en el ERP</h2>
@foreach ($avisosPorComprobante as $aviso)
<div style="margin:0 0 16px 0; padding:10px; {{ $aviso['urgente'] ? 'background:#FFF3CD; border:2px solid #E0A800;' : 'background:#F5F5F5; border:1px solid #CCCCCC;' }}">
    <strong style="font-size:15px;">{{ $aviso['titulo'] }}</strong>
    <p style="margin:6px 0;">{{ $aviso['motivo'] }}</p>
    <ol style="margin:0; padding-left:22px;">
        @foreach ($aviso['pasos'] as $paso)
            <li style="margin-bottom:4px;">{{ $paso }}</li>
        @endforeach
    </ol>
    @if ($aviso['url'] !== '')
        <p style="margin:6px 0 0 0;"><a href="{{ $aviso['url'] }}">Abrir la factura</a></p>
    @endif
</div>
@endforeach
@foreach ($accionesRequeridas as $accion)
<p style="margin:0 0 16px 0; background:#FFF3CD; padding:10px; border:1px solid #FFECB5;">
    <strong>Acción requerida:</strong> {{ $accion }}
</p>
@endforeach
@if ($hayAnulados)
<p style="margin:0 0 16px 0; background:#D4EDDA; padding:10px; border:1px solid #B1DFBB;">
    <strong>Sin acción:</strong> las facturas que figuran con «Anulada con» eran duplicados. Ya quedaron anuladas
    con una nota de crédito con CAE. No hay que emitir nada por ellas.
</p>
@endif
<p style="margin:0 0 16px 0;">
    Son comprobantes que ARCA autorizó y el ERP no había grabado, casi siempre por un corte de comunicación.
    El proceso diario los cargó con su CAE original.
</p>
@if ($hayResumen)
<p style="margin:0 0 16px 0;">
    El renglón es un resumen por alícuota de IVA, no los artículos originales.
    <strong>No movió stock y no se replicó en Anita.</strong>
</p>
@endif
@if ($hayMtxca)
<p style="margin:0 0 16px 0;">
    Las facturas del punto de venta MTXCA se cargaron con los artículos que informó ARCA:
    movieron stock y se grabaron en Anita.
</p>
@endif

@if ($cargados !== [])
    <h3 style="margin:18px 0 6px 0;">Cargados</h3>
    <table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse; font-size:13px;">
        <tr style="background:#85C1E9; color:#17202A;">
            <th>Comprobante</th>
            <th>Fecha</th>
            <th>Cliente</th>
            <th>Total</th>
            <th>CAE</th>
            <th>Asociado</th>
            @if ($hayReemplazo)
                <th>Factura válida</th>
            @endif
            @if ($hayMtxca || $hayAnulados)
                <th>Anulada con</th>
            @endif
            <th></th>
        </tr>
        @foreach ($cargados as $fila)
            <tr>
                <td>{{ $fila['codigo'] ?? '' }}</td>
                <td>{{ $fila['fecha'] ?? '' }}</td>
                <td>{{ $fila['cliente'] ?? '' }}</td>
                <td style="text-align:right;">{{ number_format((float) ($fila['total'] ?? 0), 2, ',', '.') }}</td>
                <td>{{ $fila['cae'] ?? '' }}</td>
                <td>{{ $fila['asociado'] ?? '' }}</td>
                @if ($hayReemplazo)
                    <td>
                        @if (! empty($fila['url_reemplazo']))
                            <a href="{{ $fila['url_reemplazo'] }}">{{ $fila['reemplazo'] ?? '' }}</a>
                        @endif
                    </td>
                @endif
                @if ($hayMtxca || $hayAnulados)
                    <td>
                        @if (! empty($fila['nota_credito']))
                            {{ $fila['nota_credito'] }}
                            @if (! empty($fila['nota_credito_cae']))
                                (CAE {{ $fila['nota_credito_cae'] }})
                            @endif
                            @if (! empty($fila['url_nc_pdf']))
                                · <a href="{{ $fila['url_nc_pdf'] }}">Imprimir</a>
                            @endif
                        @elseif (($fila['estado'] ?? '') === 'revisar')
                            <strong>No anulada: revisar</strong>
                        @elseif (($fila['modo'] ?? '') === 'mtxca')
                            {{ $fila['detalle'] ?? '' }}
                        @endif
                    </td>
                @endif
                <td>
                    @if (! empty($fila['url_pdf']))
                        <a href="{{ $fila['url_pdf'] }}">Imprimir</a>
                    @endif
                    @if (! empty($fila['url_editar']))
                        · <a href="{{ $fila['url_editar'] }}">Abrir</a>
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
@endif

@if ($omitidos !== [])
    <h3 style="margin:18px 0 6px 0;">Autorizados, sin carga automática</h3>
    <table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse; font-size:13px;">
        <tr style="background:#85C1E9; color:#17202A;">
            <th>Punto de venta</th>
            <th>Tipo</th>
            <th>Número</th>
            <th>Motivo</th>
        </tr>
        @foreach ($omitidos as $fila)
            <tr>
                <td>{{ $fila['puntoventa'] ?? '' }}</td>
                <td>{{ $fila['tipo'] ?? '' }}</td>
                <td>{{ $fila['numero'] ?? '' }}</td>
                <td>{{ $fila['detalle'] ?? '' }}</td>
            </tr>
        @endforeach
    </table>
@endif

@if ($errores !== [])
    <h3 style="margin:18px 0 6px 0;">No se pudieron cargar</h3>
    <table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse; font-size:13px;">
        <tr style="background:#85C1E9; color:#17202A;">
            <th>Punto de venta</th>
            <th>Tipo</th>
            <th>Número</th>
            <th>Detalle</th>
        </tr>
        @foreach ($errores as $fila)
            <tr>
                <td>{{ $fila['puntoventa'] ?? '' }}</td>
                <td>{{ $fila['tipo'] ?? '' }}</td>
                <td>{{ $fila['numero'] ?? '' }}</td>
                <td>{{ $fila['detalle'] ?? '' }}</td>
            </tr>
        @endforeach
    </table>
@endif
</body>
</html>
