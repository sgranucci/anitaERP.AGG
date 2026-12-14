<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ops digest {{ $payload['fecha'] ?? '' }}</title>
</head>
<body style="font-family: Consolas, Monaco, monospace; color:#222; font-size:13px; line-height:1.45;">
    <h2 style="font-family: Arial, sans-serif; margin:0 0 12px 0;">
        Ops digest — {{ $payload['fecha'] ?? '' }}
        @if (! empty($payload['empresa']))
            ({{ $payload['empresa'] }})
        @endif
    </h2>
    <pre style="white-space:pre-wrap; background:#f7f7f7; border:1px solid #ddd; padding:12px; margin:0 0 16px 0;">{{ $payload['resumen'] ?? '' }}</pre>
    @if (! empty($payload['slow']))
        <h3 style="font-family: Arial, sans-serif; margin:0 0 8px 0;">Slow queries (detalle)</h3>
        <pre style="white-space:pre-wrap; background:#fff8f0; border:1px solid #e0d0c0; padding:12px; margin:0;">{{ $payload['slow'] }}</pre>
    @endif
    <p style="font-family: Arial, sans-serif; font-size:12px; color:#666; margin-top:16px;">
        Generado automáticamente. Detalle en <code>storage/logs/ops/{{ $payload['fecha'] ?? '' }}/</code>
        (retención {{ config('ops_digest.retener_dias', 7) }} días).
    </p>
</body>
</html>
