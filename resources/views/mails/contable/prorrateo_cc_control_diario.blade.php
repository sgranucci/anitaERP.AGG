<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Prorrateo CC {{ $informe['fecha_calendario'] ?? '' }}</title>
</head>
<body style="font-family: Arial, sans-serif; color:#222; font-size:14px;">
<h2 style="margin:0 0 8px 0;">Control diario: prorrateo de centros de costo</h2>
<p style="margin:0 0 16px 0;">
    Período:
    <strong>{{ $informe['fecha_calendario'] ?? '—' }}</strong>
    · El robot no reasigna centros: lista los casos para corregirlos en la factura o en el ingreso/egreso.
</p>

<h3 style="margin:18px 0 6px 0;">Resumen</h3>
<table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse; font-size:13px;">
    <tr style="background:#85C1E9; color:#17202A;">
        <th align="left">Concepto</th>
        <th align="right">Cantidad</th>
    </tr>
    <tr>
        <td>Casos abiertos</td>
        <td align="right">{{ (int) ($informe['total'] ?? 0) }}</td>
    </tr>
    <tr>
        <td>Nuevos desde la corrida anterior</td>
        <td align="right">{{ (int) ($informe['nuevos'] ?? 0) }}</td>
    </tr>
    <tr>
        <td>Siguen abiertos</td>
        <td align="right">{{ (int) ($informe['siguen'] ?? 0) }}</td>
    </tr>
    <tr style="background:#d5f5e3;">
        <td>Resueltos desde la corrida anterior</td>
        <td align="right">{{ (int) ($informe['resueltos'] ?? 0) }}</td>
    </tr>
    <tr>
        <td>Pisado / colapsado / histórico / aviso</td>
        <td align="right">
            {{ (int) (($informe['por_tipo']['pisado'] ?? 0)) }}
            /
            {{ (int) (($informe['por_tipo']['colapsado'] ?? 0)) }}
            /
            {{ (int) (($informe['por_tipo']['historico'] ?? 0)) }}
            /
            {{ (int) (($informe['por_tipo']['aviso'] ?? 0)) }}
        </td>
    </tr>
</table>

@if (! empty($informe['casos_mail']))
    <h3 style="margin:18px 0 6px 0;">Casos a corregir</h3>
    @if (! empty($informe['casos_omitidos']))
        <p style="color:#a00; font-size:12px;">Listado truncado en el correo.</p>
    @endif
    <table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse; font-size:12px; width:100%;">
        <tr style="background:#85C1E9; color:#17202A;">
            <th align="left">Fecha</th>
            <th align="left">Documento</th>
            <th align="left">Proveedor / detalle</th>
            <th align="left">Tipo</th>
            <th align="left">Cuenta / concepto</th>
            <th align="left">Centro grabado</th>
            <th align="right">Renglones</th>
            <th align="left">Importes</th>
        </tr>
        @foreach ($informe['casos_mail'] as $fila)
            <tr>
                <td>{{ $fila['fecha'] ?? '' }}</td>
                <td>
                    <a href="{{ $fila['url'] ?? '#' }}">{{ $fila['etiqueta'] ?? '' }}</a>
                    <br>
                    <span style="color:#555;">{{ $fila['origen_etiqueta'] ?? '' }}</span>
                </td>
                <td>{{ $fila['proveedor'] ?? '' }}</td>
                <td>{{ $fila['tipo_etiqueta'] ?? '' }}</td>
                <td>
                    {{ $fila['cuenta'] ?? '' }}
                    @if (! empty($fila['concepto']))
                        <br>{{ $fila['concepto'] }}
                    @endif
                </td>
                <td>{{ $fila['centro'] ?? '' }}</td>
                <td align="right">{{ (int) ($fila['renglones'] ?? 0) }}</td>
                <td>
                    {{ implode(' / ', array_map(static fn ($v) => number_format((float) $v, 2, ',', '.'), $fila['importes'] ?? [])) }}
                </td>
            </tr>
        @endforeach
    </table>
@endif

@if (! empty($informe['resueltos_lista']))
    <h3 style="margin:18px 0 6px 0;">Resueltos</h3>
    <ul>
        @foreach (array_slice($informe['resueltos_lista'], 0, 30) as $fila)
            <li>{{ $fila['etiqueta'] ?? '' }} — {{ $fila['tipo_etiqueta'] ?? '' }}</li>
        @endforeach
    </ul>
@endif

@if (! empty($informe['notas']))
    <h3 style="margin:18px 0 6px 0;">Criterio</h3>
    <ul style="color:#555; font-size:12px;">
        @foreach ($informe['notas'] as $nota)
            <li>{{ $nota }}</li>
        @endforeach
    </ul>
@endif
</body>
</html>
