<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
</head>
<body style="font-family: Arial, sans-serif; color:#222; font-size:14px;">
@php
    $th = 'background:#85C1E9; color:#17202A; border:1px solid #bbb; text-align:left;';
    $td = 'border:1px solid #bbb; vertical-align:top;';
    $tabla = 'border-collapse:collapse; font-size:12px;';
    $h3 = 'margin:20px 0 6px 0;';
    $gris = 'color:#666;';
@endphp
<h2 style="margin:0 0 8px 0;">{{ $titulo }}</h2>
@if ($introduccion !== '')
    <p style="margin:0 0 12px 0; white-space:pre-wrap;">{{ $introduccion }}</p>
@endif

<h3 style="{{ $h3 }}">Resumen</h3>
<table cellpadding="6" cellspacing="0" style="{{ $tabla }}">
    <tr>
        <th style="{{ $th }}">Concepto</th>
        <th style="{{ $th }}">{{ $informe['periodo'] }}</th>
        <th style="{{ $th }}">Acumulado {{ $informe['periodo_mes'] }}</th>
    </tr>
    <tr>
        <td style="{{ $td }}">Comprobantes cargados desde precarga</td>
        <td style="{{ $td }}" align="right">{{ $informe['total'] }}</td>
        <td style="{{ $td }}" align="right">{{ $informe['total_mes'] }}</td>
    </tr>
    <tr>
        <td style="{{ $td }}"><strong>Cambiaron de tipo</strong></td>
        <td style="{{ $td }}" align="right"><strong>{{ $informe['cantidad'] }} ({{ $informe['porcentaje'] }})</strong></td>
        <td style="{{ $td }}" align="right"><strong>{{ $informe['cantidad_mes'] }} ({{ $informe['porcentaje_mes'] }})</strong></td>
    </tr>
    @if ($informe['editadas'] > 0)
        <tr>
            <td style="{{ $td }}">Comprobantes anteriores editados en el período</td>
            <td style="{{ $td }}" align="right">{{ $informe['editadas'] }}</td>
            <td style="{{ $td }}" align="right">—</td>
        </tr>
    @endif
    @foreach ($informe['categorias'] as $cat)
        <tr>
            <td style="{{ $td }} padding-left:18px;">{{ $cat['etiqueta'] }}</td>
            <td style="{{ $td }}" align="right">{{ $cat['cantidad'] }}</td>
            <td style="{{ $td }}" align="right">{{ $cat['cantidad_mes'] }}</td>
        </tr>
    @endforeach
</table>

<h3 style="{{ $h3 }}">Detalle</h3>
<table cellpadding="6" cellspacing="0" style="{{ $tabla }} width:100%;">
    <tr>
        @if ($informe['varios_dias'])
            <th style="{{ $th }}">Fecha</th>
        @endif
        <th style="{{ $th }}">N.º OC</th>
        <th style="{{ $th }}">Factura</th>
        <th style="{{ $th }}">Proveedor</th>
        <th style="{{ $th }}">Tipo precarga → final</th>
        <th style="{{ $th }}">Quién y cuándo</th>
        <th style="{{ $th }}">Artículos de la OC (tipo actual)</th>
        <th style="{{ $th }}">Tipo que calcula hoy el ERP</th>
    </tr>
    @foreach ($informe['filas'] as $f)
        <tr>
            @if ($informe['varios_dias'])
                <td style="{{ $td }} white-space:nowrap;">{{ $f['fecha'] }}</td>
            @endif
            <td style="{{ $td }}">
                @if ($conLinks && $f['oc_url'])
                    <a href="{{ $f['oc_url'] }}">{{ $f['oc'] }}</a>
                @else
                    {{ $f['oc'] !== '' ? $f['oc'] : '—' }}
                @endif
            </td>
            <td style="{{ $td }} white-space:nowrap;">
                @if ($conLinks)
                    <a href="{{ $f['factura_url'] }}">{{ $f['factura'] }}</a>
                @else
                    {{ $f['factura'] }}
                @endif
                <br><span style="{{ $gris }}">{{ $f['empresa'] }}</span>
            </td>
            <td style="{{ $td }}">{{ $f['proveedor'] }}</td>
            <td style="{{ $td }}">
                <strong>{{ $f['tipo_precarga'] }} → {{ $f['tipo_final'] }}</strong>
                <br>{{ $f['detalle'] }}
                @if ($f['categoria'] === 'otro')
                    <br><span style="{{ $gris }}">{{ $f['tipo_precarga_nombre'] }} → {{ $f['tipo_final_nombre'] }}</span>
                @endif
            </td>
            <td style="{{ $td }}">
                {{ $f['usuario'] }}
                <br><span style="{{ $gris }}">{{ $f['momento'] }}</span>
                @if ($f['anterior'])
                    <br><span style="{{ $gris }}">(cargada antes del período)</span>
                @endif
            </td>
            <td style="{{ $td }}">
                @foreach ($f['articulos'] as $art)
                    <div>
                        @if ($conLinks)
                            <a href="{{ $art['url'] }}">{{ $art['sku'] }}</a>
                        @else
                            {{ $art['sku'] }}
                        @endif
                        {{ $art['descripcion'] }} <span style="{{ $gris }}">({{ $art['tipo'] }})</span>
                    </div>
                @endforeach
                @if ($f['articulos_omitidos'] > 0)
                    <span style="{{ $gris }}">y {{ $f['articulos_omitidos'] }} más</span>
                @endif
            </td>
            <td style="{{ $td }}">
                @if ($f['hoy_acierta'] === true)
                    <span style="color:#1e7e34;">{{ $f['hoy'] }}</span>
                @elseif ($f['hoy_acierta'] === false)
                    <span style="color:#b02a37;">{{ $f['hoy'] }}</span>
                @else
                    <span style="{{ $gris }}">{{ $f['hoy'] }}</span>
                @endif
            </td>
        </tr>
    @endforeach
</table>
@if ($informe['filas_omitidas'] > 0)
    <p style="color:#b02a37; font-size:12px;">Hay {{ $informe['filas_omitidas'] }} comprobantes más que no entran en este correo.</p>
@endif

@if (! empty($informe['articulos_mes']))
    <h3 style="{{ $h3 }}">Artículos con cambios de clase ({{ $informe['periodo_mes'] }})</h3>
    <p style="{{ $gris }} font-size:12px; margin:0 0 6px 0;">Primero los que hoy siguen dando un tipo distinto.</p>
    <table cellpadding="6" cellspacing="0" style="{{ $tabla }}">
        <tr>
            <th style="{{ $th }}">Artículo</th>
            <th style="{{ $th }}">Tipo actual</th>
            <th style="{{ $th }}">Cambios</th>
            <th style="{{ $th }}">Comprobantes</th>
            <th style="{{ $th }}">Hoy siguen distintos</th>
        </tr>
        @foreach ($informe['articulos_mes'] as $art)
            <tr>
                <td style="{{ $td }}">
                    @if ($conLinks)
                        <a href="{{ $art['url'] }}">{{ $art['sku'] }}</a>
                    @else
                        {{ $art['sku'] }}
                    @endif
                    {{ $art['descripcion'] }}
                </td>
                <td style="{{ $td }}">{{ $art['tipo'] }}</td>
                <td style="{{ $td }}">{{ $art['cambios'] }}</td>
                <td style="{{ $td }}" align="right">{{ $art['cantidad'] }}</td>
                <td style="{{ $td }}" align="right">{{ $art['pendientes'] }}</td>
            </tr>
        @endforeach
    </table>
@endif

@if (! empty($informe['proveedores_mes']))
    <h3 style="{{ $h3 }}">Proveedores con más cambios ({{ $informe['periodo_mes'] }})</h3>
    <table cellpadding="6" cellspacing="0" style="{{ $tabla }}">
        <tr>
            <th style="{{ $th }}">Proveedor</th>
            <th style="{{ $th }}">Cambios</th>
            <th style="{{ $th }}">Comprobantes</th>
        </tr>
        @foreach ($informe['proveedores_mes'] as $p)
            <tr>
                <td style="{{ $td }}">{{ $p['proveedor'] }}</td>
                <td style="{{ $td }}">{{ $p['cambios'] }}</td>
                <td style="{{ $td }}" align="right">{{ $p['cantidad'] }}</td>
            </tr>
        @endforeach
    </table>
@endif

<ul style="{{ $gris }} font-size:11px; margin-top:20px; padding-left:18px;">
    <li>Se compara el tipo con el que se creó la precarga contra el tipo actual de la factura. Cada comprobante cuenta en la fecha en que se cargó la factura.</li>
    <li>La IA lee del PDF si es factura, nota de débito o nota de crédito. La clase (bien, servicio, bien de uso) la calcula el ERP con el tipo de artículo de los ítems de la OC.</li>
    <li>«Tipo que calcula hoy el ERP» repite ese cálculo con los datos actuales de la OC y de los artículos.</li>
    @if ($informe['sin_auditoria'] > 0)
        <li>En {{ $informe['sin_auditoria'] }} comprobantes no quedó auditoría de la precarga y se tomó su tipo actual.</li>
    @endif
    <li>Este control no modifica datos. Destinatarios y horario se cambian en Configuración → Avisos por módulo.</li>
</ul>
</body>
</html>
