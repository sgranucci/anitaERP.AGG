<?php

return [
    /*
     * Numeración OP vía Anita (pago.c):
     * - MultiEmpresa (AGG, pago.c nro_op): t_comp O{empresa} para OPP y OPA (O1→223…).
     * - Mono (Ferli): t_comp = comprobante (OPP o OPA). ADELANTO numera con OPA.
     * Default: true solo en AGG.
     */
    'anita_multiempresa' => filter_var(
        env(
            'PAGOPROVEEDOR_ANITA_MULTIEMPRESA',
            strtoupper(trim((string) env('EMPRESA', 'AGG'))) === 'AGG' ? 'true' : 'false'
        ),
        FILTER_VALIDATE_BOOLEAN
    ),
    'anita_tcomp_clave' => env('PAGOPROVEEDOR_ANITA_TCOMP_CLAVE', 'OPP'),
    /** Ferli / mono: t_comp de anticipo (pago.c in_tcomp=OPA). MultiEmpresa ignora esto y usa O{n}. */
    'anita_tcomp_clave_opa' => env('PAGOPROVEEDOR_ANITA_TCOMP_CLAVE_OPA', 'OPA'),
    'anita_sistema_tcomp' => env('PAGOPROVEEDOR_ANITA_SISTEMA_TCOMP', 'compras'),
    'anita_sistema_numerador' => env('PAGOPROVEEDOR_ANITA_SISTEMA_NUMERADOR', 'ventas'),
    /** Sistema Anita para retmov / retibrmov / retimov / retsmov. */
    'anita_sistema_retenciones' => env('PAGOPROVEEDOR_ANITA_SISTEMA_RETENCIONES', 'compras'),
    'anita_escritura_habilitada' => filter_var(
        env('PAGOPROVEEDOR_ANITA_ESCRITURA_HABILITADA', true),
        FILTER_VALIDATE_BOOLEAN
    ),

    /*
    | Grabación Anita al grabar / actualizar / confirmar la OP.
    | false (default): el ERP asienta ya; Anita va a cola + barrido de respaldo.
    | true: sync síncrono en el request (bloquea la pantalla, como antes).
    */
    'grabacion_en_linea' => filter_var(
        env('PAGOPROVEEDOR_ANITA_GRABACION_EN_LINEA', false),
        FILTER_VALIDATE_BOOLEAN
    ),

    'cola' => [
        'habilitada' => filter_var(env('PAGOPROVEEDOR_ANITA_COLA_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),
        'nombre' => env('PAGOPROVEEDOR_ANITA_COLA', 'default'),
        'job_tries' => max(1, (int) env('PAGOPROVEEDOR_ANITA_JOB_TRIES', 3)),
        'job_backoff_segundos' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('PAGOPROVEEDOR_ANITA_JOB_BACKOFF', '60,300,900'))
        ), static fn (int $s): bool => $s > 0)),
        'job_timeout' => max(60, (int) env('PAGOPROVEEDOR_ANITA_JOB_TIMEOUT', 300)),
        // Mientras una factura aplicada siga en cola, la OP se reprograma (no cuenta como error).
        // Agotadas las esperas queda PENDIENTE para el barrido (facturas primero, después OP).
        'espera_factura_reintentos' => max(0, (int) env('PAGOPROVEEDOR_ANITA_ESPERA_FACTURA_REINTENTOS', 20)),
        'espera_factura_segundos' => max(15, (int) env('PAGOPROVEEDOR_ANITA_ESPERA_FACTURA_SEGUNDOS', 90)),
    ],

    /*
    | Barrido ERP → bridge (respaldo de la cola). Horas HH:MM separadas por coma.
    | A esa hora el comando compras:sincronizar-bridge-anita graba primero
    | las facturas pendientes y después estas órdenes de pago.
    */
    'sync_bridge' => [
        'habilitada' => filter_var(env('PAGOPROVEEDOR_ANITA_SYNC_BRIDGE_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),
        'horas' => array_values(array_filter(array_map(
            static fn (string $hora): string => trim($hora),
            explode(',', (string) env('PAGOPROVEEDOR_ANITA_SYNC_BRIDGE_HORAS', '13:10,16:10'))
        ), static fn (string $hora): bool => preg_match('/^\d{1,2}:\d{2}$/', $hora) === 1)),
    ],

    /**
     * Empresas Anita al importar OPP/OPA desde che_ban.pago.
     * Vacío = multi → 1,2,3; mono → 0 (Crown: pag_empresa=0).
     * Ejemplo Crown: PAGOPROVEEDOR_ANITA_IMPORT_EMPRESAS=0
     *
     * @var list<int>
     */
    'anita_import_empresas' => (static function (): array {
        $raw = trim((string) env('PAGOPROVEEDOR_ANITA_IMPORT_EMPRESAS', ''));
        if ($raw !== '') {
            return array_values(array_unique(array_map(
                static fn ($v) => (int) $v,
                explode(',', $raw)
            )));
        }
        $multi = filter_var(
            env(
                'PAGOPROVEEDOR_ANITA_MULTIEMPRESA',
                strtoupper(trim((string) env('EMPRESA', 'AGG'))) === 'AGG' ? 'true' : 'false'
            ),
            FILTER_VALIDATE_BOOLEAN
        );

        return $multi ? [1, 2, 3] : [0];
    })(),

    /**
     * Si Anita manda pag_empresa=0 (mono), empresa_id ERP a grabar.
     * Crown: 1.
     */
    'anita_import_empresa_erp' => max(1, (int) env('PAGOPROVEEDOR_ANITA_IMPORT_EMPRESA_ERP', 1)),

    /**
     * auxpag / ret*mov con columna *_empresa.
     * null = mismo criterio que anita_multiempresa.
     * Crown: false (Informix sin axp_empresa ni retv_empresa).
     */
    'anita_auxpag_tiene_empresa' => (($v = env('PAGOPROVEEDOR_ANITA_AUXPAG_TIENE_EMPRESA')) === null || $v === '')
        ? null
        : filter_var($v, FILTER_VALIDATE_BOOLEAN),

    /**
     * Período híbrido: al acumular Ganancias (RG 830) lee retmov Anita como
     * respaldo de OPs que no están en pagoproveedor_retencion.
     * Clave completa tipo|letra|sucursal|nro|empresa (Anita graba letra).
     */
    'acumulado_ganancias_anita_respaldo' => filter_var(
        env('PAGOPROVEEDOR_ACUMULADO_GANANCIAS_ANITA_RESPALDO', true),
        FILTER_VALIDATE_BOOLEAN
    ),

    'tipocomprobante_default' => 'OPP',
    /** Anita MultiEmpresa (a-movim/pago) usa espacio; no grabar letra A. */
    'letra_default' => ' ',
    'sucursal_default' => 1,

    /**
     * Imagen de firma del agente (pie de certificados de retención de la OP).
     * Izquierda del pie; a la derecha queda "Recibí conforme" del proveedor.
     */
    'firma_agente_retencion' => env(
        'PAGOPROVEEDOR_FIRMA_AGENTE_RETENCION',
        resource_path('firmas/firma_acosta.jpg')
    ),

    /** Modo cotización default al abrir el formulario. */
    'modo_cotizacion_default' => env('PAGOPROVEEDOR_MODO_COTIZACION_DEFAULT', 'factura'),

    /**
     * Cheques propios posdatados: misma cuenta global caja.cheques_diferidos (211010013).
     * Al día → cuentacaja.cuentacontable_id del banco.
     */
    'cheque_propio_usa_diferidos' => filter_var(
        env('PAGOPROVEEDOR_CHEQUE_DIFERIDOS', true),
        FILTER_VALIDATE_BOOLEAN
    ),

    'auditoria_diaria' => [
        'habilitada' => filter_var(env('PAGOPROVEEDOR_AUDITORIA_ANITA_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),
        'hora' => env('PAGOPROVEEDOR_AUDITORIA_ANITA_HORA', '08:45'),
        'usuario_id' => (int) env('PAGOPROVEEDOR_AUDITORIA_ANITA_USUARIO_ID', 1),
        'email' => env('PAGOPROVEEDOR_AUDITORIA_ANITA_EMAIL', env('COMPROBANTE_PROVEEDOR_AUDITORIA_ANITA_EMAIL', 'sergiogranucci@gmail.com')),
        'ventana_dias' => max(1, (int) env('PAGOPROVEEDOR_AUDITORIA_ANITA_VENTANA_DIAS', 7)),
        'auto_reparar' => filter_var(env('PAGOPROVEEDOR_AUDITORIA_ANITA_AUTO_REPARAR', true), FILTER_VALIDATE_BOOLEAN),
        'mail_siempre' => filter_var(env('PAGOPROVEEDOR_AUDITORIA_ANITA_MAIL_SIEMPRE', false), FILTER_VALIDATE_BOOLEAN),
        'mail_si_reparo' => filter_var(env('PAGOPROVEEDOR_AUDITORIA_ANITA_MAIL_SI_REPARO', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
     * Control diario OP a OP: CC ERP ↔ asiento ERP ↔ promov Anita ↔ ctamov Anita
     */
    'imputacion_ap_diaria' => [
        'habilitada' => filter_var(env('PAGOPROVEEDOR_IMPUTACION_AP_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),
        'hora' => env('PAGOPROVEEDOR_IMPUTACION_AP_HORA', '08:50'),
        'email' => env('PAGOPROVEEDOR_IMPUTACION_AP_EMAIL', env('PAGOPROVEEDOR_AUDITORIA_ANITA_EMAIL', env('COMPROBANTE_PROVEEDOR_AUDITORIA_ANITA_EMAIL', 'sergiogranucci@gmail.com'))),
        'ventana_dias' => max(1, (int) env('PAGOPROVEEDOR_IMPUTACION_AP_VENTANA_DIAS', 7)),
        'tolerancia' => (float) env('PAGOPROVEEDOR_IMPUTACION_AP_TOLERANCIA', 0.05),
        'mail_siempre' => filter_var(env('PAGOPROVEEDOR_IMPUTACION_AP_MAIL_SIEMPRE', true), FILTER_VALIDATE_BOOLEAN),
        'max_filas_mail' => max(10, (int) env('PAGOPROVEEDOR_IMPUTACION_AP_MAX_FILAS_MAIL', 80)),
        'anita_reintentos_bridge' => max(1, (int) env('PAGOPROVEEDOR_IMPUTACION_AP_ANITA_REINTENTOS', 3)),
        'empresas_ids' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('PAGOPROVEEDOR_IMPUTACION_AP_EMPRESAS_IDS', '1,2,3'))
        ))),
    ],

    'numeracion_lock_segundos' => (int) env('PAGOPROVEEDOR_NUMERACION_LOCK', 15),

    /*
     * Texto default del correo OP al proveedor (Anita p-enviaop.c).
     * Se precarga en el modal / envío masivo y se usa si el operador deja vacío.
     * Configurar en PAGOPROVEEDOR_ENVIO_MENSAJE_DEFAULT (sin hardcode de mails en código).
     */
    'envio_proveedor' => [
        'mensaje_default' => trim((string) env('PAGOPROVEEDOR_ENVIO_MENSAJE_DEFAULT', '')),
    ],

    /*
     * Certificados de retención (lee_num_tes / tctes):
     * - Mono (Ferli): tctes RGP/RIP/RSP/RTP → tctes_numero (310/317/312/311).
     * - MultiEmpresa AGG: t_comp G{n}/V{n}/S{n}/T{n} o mapa abajo.
     */
    'retencion_num_clave' => [
        'G' => [ // Ganancias
            1 => env('PAGOPROVEEDOR_RET_GAN_EMP1', '331'),
            2 => env('PAGOPROVEEDOR_RET_GAN_EMP2', '332'),
            3 => env('PAGOPROVEEDOR_RET_GAN_EMP3', '333'),
        ],
        'V' => [ // IVA (serie activa Ret.Iva *)
            1 => env('PAGOPROVEEDOR_RET_IVA_EMP1', '353'),
            2 => env('PAGOPROVEEDOR_RET_IVA_EMP2', '354'),
            3 => env('PAGOPROVEEDOR_RET_IVA_EMP3', '355'),
        ],
        'T' => [ // IIBB
            1 => env('PAGOPROVEEDOR_RET_IIBB_EMP1', '343'),
            2 => env('PAGOPROVEEDOR_RET_IIBB_EMP2', '344'),
            3 => env('PAGOPROVEEDOR_RET_IIBB_EMP3', '345'),
        ],
        'S' => [ // SUSS
            1 => env('PAGOPROVEEDOR_RET_SUSS_EMP1', '381'),
            2 => env('PAGOPROVEEDOR_RET_SUSS_EMP2', '382'),
            3 => env('PAGOPROVEEDOR_RET_SUSS_EMP3', '383'),
        ],
    ],
];
