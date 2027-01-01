<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Interruptor global (instalaciones sin padrones, ej. Crown)
    |--------------------------------------------------------------------------
    |
    | false: no vigila bandeja, no alerta, no sincroniza ARBA, no drena la cola
    | desde el schedule ni purga archivos. La pantalla/jobs siguen existiendo.
    |
    */

    'habilitado' => filter_var(env('PADRON_IIBB_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Cola dedicada para importación masiva de padrones IIBB (CABA/ARBA/Santa Fe)
    |--------------------------------------------------------------------------
    |
    | Worker: deploy/supervisor/anitaERP-queue-padrones.conf (redis --queue=padrones)
    | TIMEOUT del job y --timeout del worker deben ser <= QUEUE_RETRY_AFTER.
    | Conexión del drenado schedule: redis (misma que QUEUE_CONNECTION / supervisor).
    | Mientras una carga late, el drenado del schedule no arranca: el job tiene tries=1.
    |
    */

    'cola' => env('PADRON_IIBB_COLA', 'padrones'),

    'cola_conexion' => env('PADRON_IIBB_COLA_CONEXION', 'redis'),

    'job_timeout' => (int) env('PADRON_IIBB_JOB_TIMEOUT', 7200),

    'batch_caba' => (int) env('PADRON_IIBB_BATCH_CABA', 2000),

    'batch_arba' => (int) env('PADRON_IIBB_BATCH_ARBA', 5000),

    'batch_santafe' => (int) env('PADRON_IIBB_BATCH_SANTAFE', 3000),

    /** Córdoba, Entre Ríos, Misiones y Tucumán (padron_iibb_tasa). */
    'batch_provincia' => (int) env('PADRON_IIBB_BATCH_PROVINCIA', 3000),

    'pause_ms' => (int) env('PADRON_IIBB_PAUSE_MS', 20),

    /*
    |--------------------------------------------------------------------------
    | Directorios habilitados para el campo "ruta en servidor"
    |--------------------------------------------------------------------------
    |
    | Separados por coma. storage/app siempre está permitido y no hace falta
    | listarlo. Evita que la pantalla pueda leer cualquier archivo del servidor.
    |
    */

    'directorios' => env(
        'PADRON_IIBB_DIRS',
        '/home/sergio/padroncaba,/home/sergio/padronarba,/home/sergio/padronsantafe,'
        . '/home/sergio/padronmisiones,/home/sergio/padroncordoba,'
        . '/home/sergio/padronerios,/home/sergio/padrontucuman,'
        . '/var/www/padrones'
    ),

    /*
    |--------------------------------------------------------------------------
    | Bandeja externa (Samba): CABA y provincias, no ARBA
    |--------------------------------------------------------------------------
    |
    | El operador pega el archivo en la subcarpeta de la jurisdicción. El
    | scheduler (padron-iibb:vigilar-bandeja) espera a que la copia termine y
    | encola el mismo job que la pantalla. ARBA sigue por DFE.
    |
    */

    'bandeja' => [
        'habilitada' => filter_var(env('PADRON_IIBB_BANDEJA_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),
        'directorio' => env('PADRON_IIBB_BANDEJA_DIR', '/var/www/padrones'),
        'estable_segundos' => (int) env('PADRON_IIBB_BANDEJA_ESTABLE_SEGUNDOS', 90),
        'cada_minutos' => (int) env('PADRON_IIBB_BANDEJA_CADA_MINUTOS', 15),
    ],

    /** Binario para abrir el RAR de AGIP (CABA). Vacío: busca unrar, unrar-free o bsdtar. */
    'unrar' => env('PADRON_IIBB_UNRAR', ''),

    /** Destinatarios del mail al terminar (o fallar) la carga. Separados por coma. */
    'notificar_email' => env('PADRON_IIBB_NOTIFICAR_EMAIL', env('QUEUE_VERIFICACION_PICO_EMAIL', '')),

    /** Aviso por mail cuando un padrón no cubre el período en curso. */
    'alertar_vencidos' => filter_var(env('PADRON_IIBB_ALERTAR_VENCIDOS', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | SIRCIP — padrón único mensual (COMARB)
    |--------------------------------------------------------------------------
    | Carpeta `sircip` de la bandeja: aparece cuando alguna provincia tiene
    | fecha "SIRCIP desde" en Configuración general. El padrón del mes siguiente
    | se publica alrededor del día 22.
    |
    | conservar_periodos: meses de padrón que se guardan (el actual y los
    |   anteriores; las NC dentro de los 3 meses del comprobante original los usan).
    | alertar_desde_dia: desde ese día del mes se avisa por mail si falta el
    |   padrón del mes siguiente (padron-sircip:alertar-faltante).
    */

    'sircip' => [
        'conservar_periodos' => (int) env('PADRON_SIRCIP_CONSERVAR_PERIODOS', 4),
        'alertar_desde_dia' => (int) env('PADRON_SIRCIP_ALERTAR_DESDE_DIA', 24),
    ],

    /*
    |--------------------------------------------------------------------------
    | ARBA DFE — descarga automática (ex bajapadron.sh)
    |--------------------------------------------------------------------------
    */

    'arba' => [
        'user' => env('ARBA_DFE_USER', ''),
        'password' => env('ARBA_DFE_PASSWORD', ''),
        'directorio' => env('PADRON_IIBB_ARBA_DIR', storage_path('app/padrones/arba')),
        'curl_timeout' => (int) env('PADRON_IIBB_ARBA_CURL_TIMEOUT', 600),
        // siguiente = próximo mes (anteúltimo día; el último reintenta si falta); actual = mes en curso
        // Corre si Buenos Aires (902) está tildado en Agentes IIBB.
        'sync_periodo' => env('PADRON_IIBB_ARBA_SYNC_PERIODO', 'siguiente'),
        'sync_hora' => env('PADRON_IIBB_ARBA_SYNC_HORA', '19:00'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Purga de archivos ya importados (disco)
    |--------------------------------------------------------------------------
    |
    | padron-iibb:purge-archivos — diario. Borra bandeja ok/error, temp/padrones
    | y storage/app/padrones vinculados a cargas OK con más de N días.
    | No toca entrada ni procesando. Homes del operador (PADRON_IIBB_DIRS) no.
    |
    */

    'archivos_purga' => [
        'habilitada' => filter_var(env('PADRON_IIBB_ARCHIVOS_PURGA_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),
        'dias' => (int) env('PADRON_IIBB_ARCHIVOS_PURGA_DIAS', 5),
        'hora' => env('PADRON_IIBB_ARCHIVOS_PURGA_HORA', '04:10'),
    ],

];
