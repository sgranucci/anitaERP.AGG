<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CC / asiento / ctamov {{ $informe['fecha_calendario'] ?? '' }}</title>
</head>
<body style="font-family: Arial, sans-serif; color:#222; font-size:14px;">
<h2 style="margin:0 0 8px 0;">Control factura a factura: CC ERP / asiento ERP / ctamov Anita</h2>
<p style="margin:0 0 16px 0;">
    Período:
    <strong>{{ $informe['fecha_calendario'] ?? '—' }}</strong>
    · Empresas:
    <strong>{{ implode(', ', $informe['empresa_ids'] ?? []) }}</strong>
    · Tolerancia $
    <strong>{{ number_format((float) ($informe['tolerancia'] ?? 0), 2, ',', '.') }}</strong>
    · Origen:
    <strong>solo ERP</strong>
    (excluye importación Anita)
</p>

<h3 style="margin:18px 0 6px 0;">Resumen</h3>
<table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse; font-size:13px;">
    <tr style="background:#85C1E9; color:#17202A;">
        <th align="left">Concepto</th>
        <th align="right">Valor</th>
    </tr>
    <tr>
        <td>Facturas</td>
        <td align="right">{{ (int) ($informe['totales']['total_filas'] ?? 0) }}</td>
    </tr>
    <tr>
        <td>OK</td>
        <td align="right">{{ (int) ($informe['totales']['ok'] ?? 0) }}</td>
    </tr>
    <tr style="background:{{ ((int) ($informe['totales']['en_borrador'] ?? 0)) > 0 ? '#fcf3cf' : '#fff' }};">
        <td>En borrador (sin contabilizar)</td>
        <td align="right">{{ (int) ($informe['totales']['en_borrador'] ?? 0) }}</td>
    </tr>
    <tr style="background:{{ ((int) ($informe['totales']['pendiente_sync'] ?? 0)) > 0 ? '#fcf3cf' : '#fff' }};">
        <td>Pendiente sync Anita (esperan barrido)</td>
        <td align="right">{{ (int) ($informe['totales']['pendiente_sync'] ?? 0) }}</td>
    </tr>
    <tr style="background:{{ ((int) ($informe['totales']['con_desvio'] ?? 0)) > 0 ? '#fadbd8' : '#d5f5e3' }};">
        <td><strong>Con desvío</strong></td>
        <td align="right"><strong>{{ (int) ($informe['totales']['con_desvio'] ?? 0) }}</strong></td>
    </tr>
    <tr>
        <td>I/E sin cuenta corriente (ok / desvío)</td>
        <td align="right">
            {{ (int) ($informe['totales']['ie_ok'] ?? 0) }}
            /
            {{ (int) ($informe['totales']['ie_desvio'] ?? 0) }}
        </td>
    </tr>
    <tr style="background:{{ ((int) ($informe['totales']['ie_sin_vinculo_revisar'] ?? 0)) > 0 ? '#fcf3cf' : '#fff' }};">
        <td>I/E DEBE sin vínculo a factura (total / a revisar)</td>
        <td align="right">{{ (int) ($informe['totales']['ie_sin_vinculo'] ?? 0) }} / {{ (int) ($informe['totales']['ie_sin_vinculo_revisar'] ?? 0) }}</td>
    </tr>
    <tr>
        <td>Sin CC / sin asiento / sin ctamov</td>
        <td align="right">
            {{ (int) ($informe['totales']['sin_cc'] ?? 0) }}
            /
            {{ (int) ($informe['totales']['sin_asiento'] ?? 0) }}
            /
            {{ (int) ($informe['totales']['sin_ctamov'] ?? 0) }}
        </td>
    </tr>
    <tr>
        <td>CC / asiento / ctamov ($)</td>
        <td align="right">
            {{ number_format((float) ($informe['totales']['cc_ars'] ?? 0), 2, ',', '.') }}
            /
            {{ number_format((float) ($informe['totales']['asiento_ars'] ?? 0), 2, ',', '.') }}
            /
            {{ number_format((float) ($informe['totales']['ctamov_ars'] ?? 0), 2, ',', '.') }}
        </td>
    </tr>
</table>

@if (! empty($informe['borradores_mail']))
    <h3 style="margin:18px 0 6px 0;">Facturas en borrador</h3>
    <p style="margin:0 0 8px 0; color:#555; font-size:12px;">
        Todavía no se contabilizaron: no generan CC, asiento ni ctamov. No son un error de cuadre.
    </p>
    <table cellpadding="5" cellspacing="0" border="1" style="border-collapse:collapse; font-size:12px; width:100%;">
        <tr style="background:#f9e79f; color:#17202A;">
            <th align="left">Empresa</th>
            <th align="left">Comprobante</th>
            <th align="left">Proveedor</th>
            <th align="left">Fecha</th>
            <th align="right">Total $</th>
            <th align="left">Estado</th>
        </tr>
        @foreach ($informe['borradores_mail'] as $fila)
            <tr>
                <td>{{ $fila['nombreempresa'] ?? '' }}</td>
                <td>{{ $fila['comprobante_etiqueta'] ?? '' }}</td>
                <td>{{ $fila['nombre_proveedor'] ?? '' }}</td>
                <td>{{ $fila['fecha'] ?? '' }}</td>
                <td align="right">{{ number_format((float) ($fila['total_ars'] ?? $fila['total_origen'] ?? 0), 2, ',', '.') }}</td>
                <td>{{ $fila['estado'] ?? 'BORRADOR' }}</td>
            </tr>
        @endforeach
    </table>
    @if ((int) ($informe['borradores_omitidos'] ?? 0) > 0)
        <p style="margin:8px 0; color:#555; font-size:12px;">
            Y {{ (int) $informe['borradores_omitidos'] }} factura(s) más en borrador (no caben en el mail).
        </p>
    @endif
@endif

@if (! empty($informe['pendientes_sync_mail']))
    <h3 style="margin:18px 0 6px 0;">Facturas pendiente sync Anita</h3>
    <p style="margin:0 0 8px 0; color:#555; font-size:12px;">
        Contabilizadas en el ERP; el ctamov lo graba el barrido al bridge. No son un error de cuadre.
    </p>
    <table cellpadding="5" cellspacing="0" border="1" style="border-collapse:collapse; font-size:12px; width:100%;">
        <tr style="background:#f9e79f; color:#17202A;">
            <th align="left">Empresa</th>
            <th align="left">Comprobante</th>
            <th align="left">Proveedor</th>
            <th align="left">Fecha</th>
            <th align="right">CC $</th>
            <th align="right">Asiento $</th>
            <th align="left">Estado sync</th>
        </tr>
        @foreach ($informe['pendientes_sync_mail'] as $fila)
            <tr>
                <td>{{ $fila['nombreempresa'] ?? '' }}</td>
                <td>{{ $fila['comprobante_etiqueta'] ?? '' }}</td>
                <td>{{ $fila['nombre_proveedor'] ?? '' }}</td>
                <td>{{ $fila['fecha'] ?? '' }}</td>
                <td align="right">{{ number_format((float) ($fila['cc_ars'] ?? 0), 2, ',', '.') }}</td>
                <td align="right">{{ number_format((float) ($fila['asiento_ars'] ?? 0), 2, ',', '.') }}</td>
                <td>{{ $fila['anita_sync_estado'] ?? 'PENDIENTE' }}</td>
            </tr>
        @endforeach
    </table>
    @if ((int) ($informe['pendientes_sync_omitidos'] ?? 0) > 0)
        <p style="margin:8px 0; color:#555; font-size:12px;">
            Y {{ (int) $informe['pendientes_sync_omitidos'] }} factura(s) más pendiente sync (no caben en el mail).
        </p>
    @endif
@endif

@if (! empty($informe['desvios_mail']))
    <h3 style="margin:18px 0 6px 0;">Facturas con desvío</h3>
    <table cellpadding="5" cellspacing="0" border="1" style="border-collapse:collapse; font-size:12px; width:100%;">
        <tr style="background:#85C1E9; color:#17202A;">
            <th align="left">Empresa</th>
            <th align="left">Comprobante</th>
            <th align="right">CC $</th>
            <th align="right">Asiento $</th>
            <th align="right">ctamov $</th>
            <th align="right">CC − asiento</th>
            <th align="right">Asiento − ctamov</th>
            <th align="left">Alertas</th>
        </tr>
        @foreach ($informe['desvios_mail'] as $fila)
            <tr>
                <td>{{ $fila['nombreempresa'] ?? '' }}</td>
                <td>{{ $fila['comprobante_etiqueta'] ?? '' }}</td>
                @if (! empty($fila['es_ingreso_egreso']))
                    <td align="right">—</td>
                    <td align="right">{{ number_format((float) ($fila['asiento_ars'] ?? 0), 2, ',', '.') }}</td>
                    <td align="right">—</td>
                    <td align="right">{{ number_format(round((float) ($fila['factura_ie_ars'] ?? 0) - (float) ($fila['asiento_ars'] ?? 0), 2), 2, ',', '.') }}</td>
                    <td align="right">—</td>
                @else
                    <td align="right">{{ number_format((float) ($fila['cc_ars'] ?? 0), 2, ',', '.') }}</td>
                    <td align="right">{{ number_format((float) ($fila['asiento_ars'] ?? 0), 2, ',', '.') }}</td>
                    <td align="right">{{ number_format((float) ($fila['ctamov_ars'] ?? 0), 2, ',', '.') }}</td>
                    <td align="right">{{ number_format(round((float) ($fila['cc_ars'] ?? 0) - (float) ($fila['asiento_ars'] ?? 0), 2), 2, ',', '.') }}</td>
                    <td align="right">{{ number_format(round((float) ($fila['asiento_ars'] ?? 0) - (float) ($fila['ctamov_ars'] ?? 0), 2), 2, ',', '.') }}</td>
                @endif
                <td>{{ $fila['alertas_texto'] ?? '' }}</td>
            </tr>
        @endforeach
    </table>
    @if ((int) ($informe['desvios_omitidos'] ?? 0) > 0)
        <p style="margin:8px 0; color:#555; font-size:12px;">
            Y {{ (int) $informe['desvios_omitidos'] }} factura(s) más con desvío (no caben en el mail).
        </p>
    @endif
@endif

@if (! empty($informe['sin_vinculo_ie_mail']))
    <h3 style="margin:18px 0 6px 0;">DEBE del asiento I/E sin vínculo a factura</h3>
    <p style="margin:0 0 8px 0; color:#555; font-size:12px;">
        El renglón no tiene factura asignada. Si el debe ya ligado cierra con el total de la factura, ese suelto no se suma al comprobante. Solo hay que corregirlo cuando figura «A revisar»: a alguna factura del I/E le falta o sobra importe.
    </p>
    <table cellpadding="5" cellspacing="0" border="1" style="border-collapse:collapse; font-size:12px; width:100%;">
        <tr style="background:#f9e79f; color:#17202A;">
            <th align="left">Empresa</th>
            <th align="left">I/E</th>
            <th align="left">Asiento</th>
            <th align="left">Facturas del I/E</th>
            <th align="left">Cuenta</th>
            <th align="right">Debe $</th>
            <th align="left">Observación</th>
            <th align="left">Por qué no quedó vinculado</th>
        </tr>
        @foreach ($informe['sin_vinculo_ie_mail'] as $fila)
            <tr>
                <td>{{ $fila['nombreempresa'] ?? '' }}</td>
                <td>
                    {{ $fila['tipo_ie'] ?? 'I/E' }} {{ $fila['numerotransaccion'] ?? '' }}
                    @if (! empty($fila['detalle']))
                        <br>{{ $fila['detalle'] }}
                    @endif
                </td>
                <td>{{ $fila['numeroasiento'] ?? '' }}</td>
                <td>{{ $fila['facturas'] ?? '' }}</td>
                <td>
                    {{ $fila['codigo'] ?? '' }}
                    @if (! empty($fila['nombre_cuenta']))
                        <br>{{ $fila['nombre_cuenta'] }}
                    @endif
                </td>
                <td align="right">{{ number_format((float) ($fila['monto_ars'] ?? 0), 2, ',', '.') }}</td>
                <td>{{ $fila['observacion'] ?? '' }}</td>
                <td><strong>{{ ! empty($fila['revisar']) ? 'A revisar.' : 'Informativo.' }}</strong> {{ $fila['motivo'] ?? '' }}</td>
            </tr>
        @endforeach
    </table>
    @if ((int) ($informe['sin_vinculo_ie_omitidos'] ?? 0) > 0)
        <p style="margin:8px 0; color:#555; font-size:12px;">
            Y {{ (int) $informe['sin_vinculo_ie_omitidos'] }} línea(s) más sin vínculo (no caben en el mail).
        </p>
    @endif
@endif

@if (! empty($informe['notas']))
    <h3 style="margin:18px 0 6px 0;">Notas</h3>
    <ul>
        @foreach ($informe['notas'] as $nota)
            <li>{{ $nota }}</li>
        @endforeach
    </ul>
@endif

@if (! empty($informe['errores']))
    <h3 style="margin:18px 0 6px 0;">Errores</h3>
    <ul>
        @foreach ($informe['errores'] as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
</body>
</html>
