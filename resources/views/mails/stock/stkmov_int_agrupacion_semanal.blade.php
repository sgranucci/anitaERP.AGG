<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $titulo }}</title>
</head>
<body style="font-family: Arial, sans-serif; color:#222; font-size:14px;">
<h2 style="margin:0 0 8px 0;">
    {{ $titulo }}
</h2>
<p style="margin:0 0 4px 0; color:#444;">
    Anita <strong>l-stkmovint</strong> · formato totales x agrupación · Villafranca + Bierzo
</p>
<p style="margin:0 0 12px 0;">
    Período:
    <strong>{{ \Carbon\Carbon::parse($fechaDesde)->format('d/m/Y') }}</strong>
    ({{ $etiquetaDesde }})
    al
    <strong>{{ \Carbon\Carbon::parse($fechaHasta)->format('d/m/Y') }}</strong>
    ({{ $etiquetaHasta }})
    · agrupaciones G1–G6
</p>

@if ($subtitulo !== '')
    <p style="margin:0 0 12px 0; color:#444;">{{ $subtitulo }}</p>
@endif

<p style="margin:0 0 12px 0;">
    Artículos: <strong>{{ (int) ($totales['articulos'] ?? 0) }}</strong><br>
    Saldo (kg): <strong>{{ number_format((float) ($totales['saldo'] ?? 0), 2, ',', '.') }}</strong><br>
    Total $: <strong>{{ number_format((float) ($totales['total'] ?? 0), 2, ',', '.') }}</strong><br>
    Bonif. (kg): <strong>{{ number_format((float) ($totales['bonif'] ?? 0), 2, ',', '.') }}</strong>
</p>

<p style="margin:0 0 16px 0;">
    Adjunto el Excel del informe: comprobantes de ventas, totales solamente, dto. x cobranza 5%.
</p>

<p style="margin-top:20px; font-size:12px; color:#666;">
    Generado {{ now()->format('d/m/Y H:i') }} · {{ config('app.empresa') }}
    @if (($perfil ?? '') === 'viernes')
        · envío viernes 13:00 (semana en curso)
    @else
        · envío jueves 05:00 (semana cerrada)
    @endif
</p>
</body>
</html>
