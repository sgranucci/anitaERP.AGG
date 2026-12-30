@php
    $alerta = ! empty($informe['requiere_alerta']);
    $empresa = trim((string) ($informe['empresa_nombre'] ?? ''));
    $fecha = (string) ($informe['fecha_fmt'] ?? $informe['fecha'] ?? '');
    $desvios = $informe['desvios'] ?? [];
    $desviosInformados = $informe['desvios_informados'] ?? [];
    $pendientes = $informe['pendientes'] ?? [];
    $sinAplicar = $informe['sin_aplicar'] ?? [];
    $sinAplicarTotal = (int) ($informe['sin_aplicar_total'] ?? 0);
    $sinAplicarError = (string) ($informe['sin_aplicar_error'] ?? '');
    $motivosAlerta = [];
    if ((int) ($informe['desvios_nuevos_total'] ?? 0) > 0 || $sinAplicarTotal === 0) {
        $motivosAlerta[] = 'hay OC con desvío nuevo o exceso distinto';
    }
    if ($sinAplicarTotal > 0) {
        $motivosAlerta[] = $sinAplicarTotal.' OC con anticipo sin aplicar en la COM';
    }
    $bannerBg = $alerta ? '#fadbd8' : '#d5f5e3';
    $bannerBorder = $alerta ? '#c0392b' : '#1e8449';
    $bannerText = $alerta ? '#7b241c' : '#145a32';
    $fmt = static function ($n) {
        return number_format((float) $n, 2, ',', '.');
    };
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $empresa }} — Factura anticipada vs recepción {{ $fecha }}</title>
</head>
<body style="font-family: Arial, sans-serif; color:#222; font-size:14px; margin:0; padding:16px;">
<div style="background:{{ $bannerBg }}; border:2px solid {{ $bannerBorder }}; color:{{ $bannerText }}; padding:14px 16px; border-radius:6px; margin-bottom:18px;">
    <div style="font-size:20px; font-weight:700; margin:0 0 4px 0;">{{ $empresa }}</div>
    <div style="font-size:15px; margin:0;">
        @if ($alerta)
            ALERTA — {{ implode(' y ', $motivosAlerta) }} al {{ $fecha }}
        @elseif (! empty($informe['hay_base_anterior']) && (int) ($informe['desvios_informados_total'] ?? 0) > 0)
            OK — sin desvíos nuevos; {{ (int) $informe['desvios_informados_total'] }} ya informada(s) al {{ $fecha }}
        @elseif (! empty($informe['hay_base_anterior']))
            OK — ninguna recepción supera la factura anticipada al {{ $fecha }}
        @else
            OK — base inicial de desvíos al {{ $fecha }} (sin alerta)
        @endif
    </div>
</div>

<p style="margin:0 0 12px 0;">
    Control <strong>factura anticipada vs recepción</strong> en la cuenta de anticipos.
    Por cada OC se suma el Debe de facturas anticipadas y el Haber de recepciones, incluidas las reclasificaciones manuales entre anticipo y provisión.
    Si la recepción acredita más de lo facturado, es desvío.
    La alerta es solo por desvío <strong>nuevo</strong> o por cambio del exceso respecto de la base del día anterior;
    los que ya se informaron siguen en el mail como información.
    Si FA y COM están en la misma moneda extranjera y el importe en ME cierra, la diferencia
    en pesos por cotización se informa y no alerta.
    El pendiente (factura sin recepción completa) se informa y no alerta.
    También alerta, todos los días hasta que se corrija, cuando una COM fue a provisión de facturas
    a recibir y la OC tenía anticipo disponible, cualquiera sea su tratamiento.
    Las OPA no entran: las mira el auditor de deuda vs ficha / delta conjunto.
</p>

<h3 style="margin:16px 0 6px 0;">Resumen</h3>
<table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse; font-size:13px;">
    <tr style="background:#85C1E9; color:#17202A;">
        <th align="left">Control</th>
        <th align="right">Valor</th>
    </tr>
    <tr>
        <td>Órdenes con movimiento en anticipos</td>
        <td align="right">{{ (int) ($informe['ordenes_total'] ?? 0) }}</td>
    </tr>
    <tr
        @if ((int) ($informe['desvios_nuevos_total'] ?? 0) > 0)
            style="background:#fadbd8;"
        @endif
    >
        <td>Desvíos nuevos / con exceso distinto</td>
        <td align="right"><strong>{{ (int) ($informe['desvios_nuevos_total'] ?? 0) }}</strong></td>
    </tr>
    <tr>
        <td>Desvíos ya informados (sin alerta)</td>
        <td align="right">{{ (int) ($informe['desvios_informados_total'] ?? 0) }}</td>
    </tr>
    <tr>
        <td>Suma exceso (todos)</td>
        <td align="right">{{ $fmt($informe['exceso_recepcion'] ?? 0) }}</td>
    </tr>
    <tr>
        <td>Suma exceso nuevos</td>
        <td align="right">{{ $fmt($informe['exceso_recepcion_nuevo'] ?? 0) }}</td>
    </tr>
    <tr
        @if ($sinAplicarTotal > 0)
            style="background:#fadbd8;"
        @endif
    >
        <td>OC con anticipo sin aplicar en la COM</td>
        <td align="right"><strong>{{ $sinAplicarTotal }}</strong></td>
    </tr>
    <tr>
        <td>Suma anticipo sin aplicar (pesos)</td>
        <td align="right">{{ $fmt($informe['sin_aplicar_importe'] ?? 0) }}</td>
    </tr>
    <tr>
        <td>Pendientes de recepción (info)</td>
        <td align="right">{{ (int) ($informe['pendientes_total'] ?? 0) }}</td>
    </tr>
    <tr>
        <td>Diff. cotización ME (info, sin alerta)</td>
        <td align="right">{{ (int) ($informe['diff_cotizacion_total'] ?? 0) }}</td>
    </tr>
    <tr>
        <td>Base anterior</td>
        <td align="right">
            @if (! empty($informe['fecha_anterior_fmt']))
                {{ $informe['fecha_anterior_fmt'] }}
            @else
                (primera medición)
            @endif
        </td>
    </tr>
    <tr>
        <td>Tolerancia</td>
        <td align="right">{{ $fmt($informe['tolerancia'] ?? 1) }}</td>
    </tr>
</table>

@if ($sinAplicarError !== '')
    <p style="margin:18px 0 0 0; padding:10px; background:#fdebd0; border:1px solid #b9770e; color:#7e5109;">
        {{ $sinAplicarError }}
    </p>
@endif

@if ($sinAplicar !== [])
    <h3 style="margin:18px 0 6px 0;">Anticipo sin aplicar en la COM</h3>
    <p style="margin:0 0 8px 0; color:#7b241c; font-size:13px;">
        La OC tiene saldo en anticipos y la COM acreditó provisión de facturas a recibir.
        Para corregirlo, pase ese importe del Haber de la COM a la cuenta de anticipo, o haga un asiento
        de reclasificación indicando el número de OC en sus líneas.
    </p>
    <table cellpadding="5" cellspacing="0" border="1" style="border-collapse:collapse; font-size:12px; width:100%;">
        <tr style="background:#f5b7b1; color:#17202A;">
            <th align="left">OC</th>
            <th align="left">Proveedor</th>
            <th align="left">COM</th>
            <th align="left">Fecha COM</th>
            <th align="left">Cuenta anticipo</th>
            <th align="left">Mon.</th>
            <th align="right">Anticipo facturado</th>
            <th align="right">Aplicado</th>
            <th align="right">Sin aplicar</th>
            <th align="left">Motivo</th>
        </tr>
        @foreach ($sinAplicar as $fila)
            <tr>
                <td>{{ $fila['numeroordencompra'] }}</td>
                <td>{{ $fila['proveedor'] }}</td>
                <td>{{ implode(', ', $fila['coms']) }}</td>
                <td>{{ $fila['fecha_com'] ? \Carbon\Carbon::parse($fila['fecha_com'])->format('d/m/Y') : '' }}</td>
                <td>{{ $fila['cuenta_codigo'] }}</td>
                <td>{{ $fila['moneda'] }}</td>
                <td align="right">{{ $fmt($fila['facturado']) }}</td>
                <td align="right">{{ $fmt($fila['aplicado']) }}</td>
                <td align="right"><strong>{{ $fmt($fila['sin_aplicar']) }}</strong></td>
                <td>{{ $fila['motivo'] }}</td>
            </tr>
        @endforeach
    </table>
    @if ((int) ($informe['sin_aplicar_truncados'] ?? 0) > 0)
        <p style="margin:8px 0 0 0; color:#666; font-size:12px;">
            Se omitieron {{ (int) $informe['sin_aplicar_truncados'] }} fila(s) por límite de mail.
        </p>
    @endif
@endif

@if ($desvios !== [])
    <h3 style="margin:18px 0 6px 0;">Desvíos nuevos</h3>
    <p style="margin:0 0 8px 0; color:#7b241c; font-size:13px;">
        Aparecieron hoy o el exceso cambió respecto de la base anterior.
    </p>
    <table cellpadding="5" cellspacing="0" border="1" style="border-collapse:collapse; font-size:12px; width:100%;">
        <tr style="background:#f5b7b1; color:#17202A;">
            <th align="left">OC</th>
            <th align="left">Cuenta</th>
            <th align="right">Factura anticipada</th>
            <th align="right">Recepción</th>
            <th align="right">Neto</th>
            <th align="right">Exceso</th>
            <th align="right">Exceso ant.</th>
        </tr>
        @foreach ($desvios as $fila)
            <tr>
                <td>{{ $fila['numeroordencompra'] ?? $fila['ordencompra_id'] ?? '' }}</td>
                <td>{{ $fila['cuenta_codigo'] ?? '' }} {{ $fila['cuenta_nombre'] ?? '' }}</td>
                <td align="right">{{ $fmt($fila['factura'] ?? 0) }}</td>
                <td align="right">{{ $fmt($fila['recepcion'] ?? 0) }}</td>
                <td align="right">{{ $fmt($fila['neto'] ?? 0) }}</td>
                <td align="right"><strong>{{ $fmt($fila['exceso_recepcion'] ?? 0) }}</strong></td>
                <td align="right">
                    @if (array_key_exists('exceso_anterior', $fila) && $fila['exceso_anterior'] !== null)
                        {{ $fmt($fila['exceso_anterior']) }}
                    @else
                        —
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
    @if ((int) ($informe['desvios_truncados'] ?? 0) > 0)
        <p style="margin:8px 0 0 0; color:#666; font-size:12px;">
            Se omitieron {{ (int) $informe['desvios_truncados'] }} fila(s) por límite de mail.
        </p>
    @endif
@endif

@if ($desviosInformados !== [])
    <h3 style="margin:18px 0 6px 0;">Desvíos ya informados (sin alerta)</h3>
    <p style="margin:0 0 8px 0; color:#555; font-size:13px;">
        El exceso es el mismo que en la base anterior (o es la medición inicial del día).
        Quedan documentados; no se vuelven a alertar hasta que cambien.
    </p>
    <table cellpadding="5" cellspacing="0" border="1" style="border-collapse:collapse; font-size:12px; width:100%;">
        <tr style="background:#FCF3CF; color:#17202A;">
            <th align="left">OC</th>
            <th align="left">Cuenta</th>
            <th align="right">Factura anticipada</th>
            <th align="right">Recepción</th>
            <th align="right">Neto</th>
            <th align="right">Exceso</th>
        </tr>
        @foreach ($desviosInformados as $fila)
            <tr>
                <td>{{ $fila['numeroordencompra'] ?? $fila['ordencompra_id'] ?? '' }}</td>
                <td>{{ $fila['cuenta_codigo'] ?? '' }} {{ $fila['cuenta_nombre'] ?? '' }}</td>
                <td align="right">{{ $fmt($fila['factura'] ?? 0) }}</td>
                <td align="right">{{ $fmt($fila['recepcion'] ?? 0) }}</td>
                <td align="right">{{ $fmt($fila['neto'] ?? 0) }}</td>
                <td align="right">{{ $fmt($fila['exceso_recepcion'] ?? 0) }}</td>
            </tr>
        @endforeach
    </table>
    @if ((int) ($informe['desvios_informados_truncados'] ?? 0) > 0)
        <p style="margin:8px 0 0 0; color:#666; font-size:12px;">
            Se omitieron {{ (int) $informe['desvios_informados_truncados'] }} fila(s) por límite de mail.
        </p>
    @endif
@endif

@php
    $diffCotizacion = $informe['diff_cotizacion'] ?? [];
@endphp
@if ($diffCotizacion !== [])
    <h3 style="margin:18px 0 6px 0;">Diff. cotización ME (sin alerta)</h3>
    <p style="margin:0 0 8px 0; color:#555; font-size:13px;">
        Misma moneda extranjera: el importe en ME cierra; la diferencia en pesos es solo cotización.
    </p>
    <table cellpadding="5" cellspacing="0" border="1" style="border-collapse:collapse; font-size:12px; width:100%;">
        <tr style="background:#FCF3CF; color:#17202A;">
            <th align="left">OC</th>
            <th align="right">Factura ME</th>
            <th align="right">Recepción ME</th>
            <th align="right">Neto ME</th>
            <th align="right">Exceso pesos</th>
        </tr>
        @foreach ($diffCotizacion as $fila)
            <tr>
                <td>{{ $fila['numeroordencompra'] ?? $fila['ordencompra_id'] ?? '' }}</td>
                <td align="right">{{ $fmt($fila['factura_me'] ?? 0) }}</td>
                <td align="right">{{ $fmt($fila['recepcion_me'] ?? 0) }}</td>
                <td align="right">{{ $fmt($fila['neto_me'] ?? 0) }}</td>
                <td align="right">{{ $fmt($fila['exceso_pesos'] ?? 0) }}</td>
            </tr>
        @endforeach
    </table>
    @if ((int) ($informe['diff_cotizacion_truncados'] ?? 0) > 0)
        <p style="margin:8px 0 0 0; color:#666; font-size:12px;">
            Se omitieron {{ (int) $informe['diff_cotizacion_truncados'] }} fila(s) por límite de mail.
        </p>
    @endif
@endif

@if ($pendientes !== [])
    <h3 style="margin:18px 0 6px 0;">Pendientes de recepción (sin alerta)</h3>
    <p style="margin:0 0 8px 0; color:#555; font-size:13px;">
        Queda Debe de factura anticipada sin Haber de recepción (o recepción parcial). Es el circuito normal.
    </p>
    <table cellpadding="5" cellspacing="0" border="1" style="border-collapse:collapse; font-size:12px; width:100%;">
        <tr style="background:#85C1E9; color:#17202A;">
            <th align="left">OC</th>
            <th align="right">Factura</th>
            <th align="right">Recepción</th>
            <th align="right">Pendiente</th>
        </tr>
        @foreach ($pendientes as $fila)
            <tr>
                <td>{{ $fila['numeroordencompra'] ?? $fila['ordencompra_id'] ?? '' }}</td>
                <td align="right">{{ $fmt($fila['factura'] ?? 0) }}</td>
                <td align="right">{{ $fmt($fila['recepcion'] ?? 0) }}</td>
                <td align="right">{{ $fmt($fila['pendiente_recepcion'] ?? 0) }}</td>
            </tr>
        @endforeach
    </table>
    @if ((int) ($informe['pendientes_truncados'] ?? 0) > 0)
        <p style="margin:8px 0 0 0; color:#666; font-size:12px;">
            Se omitieron {{ (int) $informe['pendientes_truncados'] }} pendiente(s) por límite de mail.
        </p>
    @endif
@endif

@if (! $alerta && $desvios === [] && $desviosInformados === [])
    <p style="margin:18px 0 0 0; padding:12px; background:#d5f5e3; border:1px solid #1e8449; color:#145a32; border-radius:4px;">
        Ninguna OC tiene recepción en anticipos mayor que su factura anticipada.
    </p>
@endif

<p style="margin-top:22px; color:#666; font-size:12px;">
    Generado {{ now()->format('d/m/Y H:i') }} —
    <code>php artisan compras:auditar-factura-anticipada-recepcion</code>
    · Destinatario: <code>COMPRAS_FACTURA_ANTICIPADA_RECEPCION_AUDITOR_EMAIL</code>
    · Empresas: <code>COMPRAS_FACTURA_ANTICIPADA_RECEPCION_AUDITOR_EMPRESAS</code>
    · Desactivar: <code>COMPRAS_FACTURA_ANTICIPADA_RECEPCION_AUDITOR_HABILITADA=false</code>
    · Bitácora: <code>docs/compras/auditor-factura-anticipada-recepcion.md</code>
</p>
</body>
</html>
