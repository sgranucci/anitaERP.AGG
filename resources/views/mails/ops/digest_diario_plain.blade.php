Ops digest — {{ $payload['fecha'] ?? '' }}@if (! empty($payload['empresa'])) ({{ $payload['empresa'] }})@endif

{{ $payload['resumen'] ?? '' }}
@if (! empty($payload['slow']))

---- Slow queries ----
{{ $payload['slow'] }}
@endif

Detalle: storage/logs/ops/{{ $payload['fecha'] ?? '' }}/ (retención {{ config('ops_digest.retener_dias', 7) }} días).
