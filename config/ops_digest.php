<?php

declare(strict_types=1);

return [

    /*
    | Digest diario ops (slow query + tráfico Apache + Laravel).
    | Script: scripts/ops-digest-diario.sh — cron: deploy/cron/anitaERP-ops-digest
    */

    'habilitado' => filter_var(env('OPS_DIGEST_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),

    /** Destinatarios del mail 09:15 ART (coma). Vacío = QUEUE_VERIFICACION_PICO_EMAIL. */
    'email' => env(
        'OPS_DIGEST_EMAIL',
        env('QUEUE_VERIFICACION_PICO_EMAIL', '')
    ),

    /** Días de digests a conservar en storage/logs/ops (poco disco). */
    'retener_dias' => max(1, (int) env('OPS_DIGEST_RETENER_DIAS', 7)),

    /** Hora del cron de generación+mail (documentación; el cron.d es la fuente). */
    'hora_mail' => env('OPS_DIGEST_HORA_MAIL', '09:15'),

    /**
     * Overrides opcionales leídos por scripts/ops-digest-diario.sh → digest_diario.py.
     * Vacío = auto (AGG access.log + slow en datadir o /var/log/mysql).
     */
    'slow_log' => env('OPS_DIGEST_SLOW_LOG', ''),
    'access_log' => env('OPS_DIGEST_ACCESS_LOG', ''),
];
