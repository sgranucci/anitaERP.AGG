@php
    $aGrabar = (int) ($informe['ctamov_a_grabar'] ?? 0);
    $revisar = (int) ($informe['ctamov_revisar'] ?? 0);
    $soloErp = (int) ($informe['solo_erp'] ?? 0);
    $alerta = $aGrabar > 0 || $revisar > 0 || $soloErp > 0;
    $bannerBg = $alerta ? '#fadbd8' : '#d5f5e3';
    $bannerBorder = $alerta ? '#c0392b' : '#1e8449';
    $bannerText = $alerta ? '#7b241c' : '#145a32';
    $ventas = $informe['ventas'] ?? [];
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Auditoría ctamov Anita</title>
</head>
<body style="font-family: Arial, sans-serif; color:#222; font-size:14px; margin:0; padding:16px;">
<div style="background:{{ $bannerBg }}; border:2px solid {{ $bannerBorder }}; color:{{ $bannerText }}; padding:14px 16px; border-radius:6px; margin-bottom:18px;">
    <div style="font-size:20px; font-weight:700; margin:0 0 4px 0;">
        {{ config('app.name', 'anitaERP') }} — ctamov Anita
    </div>
    <div style="font-size:15px; margin:0;">
        @if ($alerta)
            ALERTA — hay asientos de venta sin ctamov completo o solo en ERP
        @else
            OK — sin pendientes de ctamov en el rango
        @endif
    </div>
</div>

<p style="margin:0 0 12px 0;">
    Auditoría diaria <strong>ventas:sincronizar-solo-erp-anita</strong> en modo simulación
    · Rango <strong>{{ $informe['desde'] ?? '' }} → {{ $informe['hasta'] ?? '' }}</strong>
    · Este mail solo informa; no graba en Anita.
    Para reparar: mismo comando con <code>--ejecutar</code> (mismo rango).
</p>

<h3 style="margin:16px 0 6px 0;">Resumen</h3>
<table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse; font-size:13px;">
    <tr style="background:#85C1E9; color:#17202A;">
        <th align="left">Concepto</th>
        <th align="right">Valor</th>
    </tr>
    <tr>
        <td>Solo ERP (candidatas a replicar)</td>
        <td align="right">{{ $soloErp }}</td>
    </tr>
    <tr>
        <td>ctamov a grabar / reparar</td>
        <td align="right">{{ $aGrabar }}</td>
    </tr>
    <tr>
        <td>ctamov a revisar a mano</td>
        <td align="right">{{ $revisar }}</td>
    </tr>
</table>

@if ($ventas !== [])
    <h3 style="margin:16px 0 6px 0;">Comprobantes</h3>
    <ul style="margin:0; padding-left:18px; font-size:13px;">
        @foreach ($ventas as $linea)
            <li>{{ $linea }}</li>
        @endforeach
    </ul>
@endif
</body>
</html>
