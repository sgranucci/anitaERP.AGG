<?php

$padronBase = env('ARCA_PADRON_BASE', storage_path('app/arca/sr_padron'));

return [
    /*
    |--------------------------------------------------------------------------
    | Ambiente
    |--------------------------------------------------------------------------
    |
    | homo: Testing/Homologación
    | prod: Producción
    |
    */
    'env' => env('ARCA_ENV', 'homo'),

    /*
    |--------------------------------------------------------------------------
    | WSAA
    |--------------------------------------------------------------------------
    */
    'wsaa' => [
        'homo' => [
            // Homologación: el certificado público actual es *.afip.gob.ar
            'wsdl' => 'https://wsaahomo.afip.gov.ar/ws/services/LoginCms?WSDL',
            'url' => 'https://wsaahomo.afip.gob.ar/ws/services/LoginCms',
        ],
        'prod' => [
            // Producción: wsaa.arca.gov.ar no resuelve en algunos DNS; wsaa.arca.gob.ar sí.
            'wsdl' => 'https://wsaa.arca.gob.ar/ws/services/LoginCms?WSDL',
            'url' => 'https://wsaa.arca.gob.ar/ws/services/LoginCms',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Padrón — WS Constancia de Inscripción (personaServiceA5)
    |--------------------------------------------------------------------------
    |
    | ARCA_CUIT_REPRESENTADA (padron.cuit_representada) es el CUIT del certificado
    | delegado ante ARCA para consultar datos de terceros. Solo aplica a este WS.
    |
    | Factura electrónica (WSFEv1 / CAE / CAEA) NO usa esta variable: el CUIT emisor
    | sale de empresa.nroinscripcion (ver ArcaWsfeFacturaElectronicaService::cuitEmisor).
    |
    */
    'padron' => [
        'cuit_representada' => env('ARCA_CUIT_REPRESENTADA'),
        // Tope por llamada SOAP (conexión y respuesta). Evita que un CUIT cuelgue el lote.
        'soap_timeout' => max(5, (int) env('ARCA_PADRON_SOAP_TIMEOUT', 25)),
        // aws.arca.gob.ar:443 puede estar rehusado en salida directa. Vacío = sin proxy.
        'proxy_host' => (string) env('ARCA_PADRON_PROXY_HOST', ''),
        'proxy_port' => max(1, (int) env('ARCA_PADRON_PROXY_PORT', 3128)),
        'proxy_user' => (string) env('ARCA_PADRON_PROXY_USER', ''),
        'proxy_password' => (string) env('ARCA_PADRON_PROXY_PASSWORD', ''),

        'ws_sr_constancia_inscripcion' => [
            'service_id' => 'ws_sr_constancia_inscripcion',
            'homo' => [
                'wsdl' => 'https://awshomo.arca.gob.ar/sr-padron/webservices/personaServiceA5?WSDL',
                'url' => 'https://awshomo.arca.gob.ar/sr-padron/webservices/personaServiceA5',
                'wsdl_local' => $padronBase.'/wsdl/homo/personaServiceA5.wsdl',
            ],
            'prod' => [
                'wsdl' => 'https://aws.arca.gob.ar/sr-padron/webservices/personaServiceA5?WSDL',
                'url' => 'https://aws.arca.gob.ar/sr-padron/webservices/personaServiceA5',
                'wsdl_local' => $padronBase.'/wsdl/prod/personaServiceA5.wsdl',
            ],
        ],

        'base_storage' => $padronBase,
        'cert_path' => env('ARCA_CERT_PATH', $padronBase.'/certs/cert.crt'),
        'private_key_path' => env('ARCA_PRIVATE_KEY_PATH', $padronBase.'/certs/privada.key'),
        'private_key_passphrase' => env('ARCA_PRIVATE_KEY_PASSPHRASE', ''),
        'ta_storage_dir' => env('ARCA_TA_STORAGE', $padronBase.'/ta'),
        'tmp_dir' => env('ARCA_TMP_DIR', $padronBase.'/tmp'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Validación impuestos padrón — ABM clientes (RI / Monotributo)
    |--------------------------------------------------------------------------
    */
    'padron_validacion_cliente' => [
        'habilitado' => filter_var(env('ARCA_PADRON_VALIDAR_CLIENTE', true), FILTER_VALIDATE_BOOLEAN),
        'impuesto_iva_id' => 30,
        'impuesto_monotributo_id' => 20,
        'condicioniva_responsable_inscripto_id' => 1,
        'condicioniva_monotributo_id' => 4,
        'condicioniva_baja_impuestos_id' => (int) env('ARCA_PADRON_CONDICIONIVA_BAJA_IMPUESTOS_ID', 7),
        'estado_impuesto_activo' => 'AC',
        // Tipo suspensión al detectar baja de impuestos en padrón (nombre maestro: Baja de impuestos)
        'tiposuspension_baja_impuestos_id' => (int) env('ARCA_PADRON_TIPOSUSPENSION_BAJA_IMPUESTOS_ID', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | Validación impuestos padrón — proveedores en comprobante (RI / Monotributo)
    |--------------------------------------------------------------------------
    */
    'padron_validacion_proveedor' => [
        'habilitado' => filter_var(env('ARCA_PADRON_VALIDAR_PROVEEDOR', env('ARCA_PADRON_VALIDAR_CLIENTE', true)), FILTER_VALIDATE_BOOLEAN),
        'impuesto_iva_id' => 30,
        'impuesto_monotributo_id' => 20,
        'condicioniva_responsable_inscripto_id' => 1,
        // Id canónico en config; la validación también acepta Monotributo C Proveedores (id 8) por nombre.
        'condicioniva_monotributo_id' => (int) env('ARCA_PADRON_PROVEEDOR_CONDICIONIVA_MONOTRIBUTO_ID', 8),
        'condicioniva_baja_impuestos_id' => (int) env(
            'ARCA_PADRON_PROVEEDOR_CONDICIONIVA_BAJA_IMPUESTOS_ID',
            env('ARCA_PADRON_CONDICIONIVA_BAJA_IMPUESTOS_ID', 7)
        ),
        'estado_impuesto_activo' => 'AC',
    ],

    /*
    |--------------------------------------------------------------------------
    | Alias legacy (solo padrón) — preferir arca.padron.*
    |--------------------------------------------------------------------------
    */
    'ws_sr_constancia_inscripcion' => [
        'service_id' => 'ws_sr_constancia_inscripcion',
        'homo' => [
            'wsdl' => 'https://awshomo.arca.gob.ar/sr-padron/webservices/personaServiceA5?WSDL',
        ],
        'prod' => [
            'wsdl' => 'https://aws.arca.gob.ar/sr-padron/webservices/personaServiceA5?WSDL',
        ],
    ],

    'cuit_representada' => env('ARCA_CUIT_REPRESENTADA'),

    'padron_base_storage' => $padronBase,
    'cert_path' => env('ARCA_CERT_PATH', $padronBase.'/certs/cert.crt'),
    'private_key_path' => env('ARCA_PRIVATE_KEY_PATH', $padronBase.'/certs/privada.key'),
    'private_key_passphrase' => env('ARCA_PRIVATE_KEY_PASSPHRASE', ''),
    'ta_storage_dir' => env('ARCA_TA_STORAGE', $padronBase.'/ta'),
    'tmp_dir' => env('ARCA_TMP_DIR', $padronBase.'/tmp'),

    /*
    |--------------------------------------------------------------------------
    | Catálogo tipos de comprobante AFIP (ABM tipotransaccion, etc.)
    |--------------------------------------------------------------------------
    |
    | null / vacío: inferir por puntos de venta activos en modo CAE (modofacturacion=C).
    | wsmtxca | wsfev1: forzar el webservice ARCA para FEParamGetTiposCbte / consultarTiposComprobante.
    */
    'tipos_cbte' => [
        'webservice' => env('ARCA_TIPOS_CBTE_WEBSERVICE'),
        /** Guardar catálogo en tabla arca_tipo_comprobante tras cada consulta ARCA exitosa */
        'persistir_en_bd' => filter_var(env('ARCA_TIPOS_CBTE_PERSISTIR', true), FILTER_VALIDATE_BOOLEAN),
        /** Si refresh=0, usar BD si ya hay sincronización para empresa + webservice */
        'usar_bd_sin_refresh' => filter_var(env('ARCA_TIPOS_CBTE_USAR_BD', true), FILTER_VALIDATE_BOOLEAN),
        /** Bloquear si CUIT del cert ≠ empresa.nroinscripcion (desactivado por defecto; afip.php puede usar otro CUIT en el XML) */
        'validar_cuit_certificado' => filter_var(env('ARCA_TIPOS_CBTE_VALIDAR_CUIT', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Puntos de venta AFIP (ABM puntoventa)
    |--------------------------------------------------------------------------
    */
    'ptos_venta' => [
        /** Segundos de caché Laravel tras consulta ARCA exitosa (precarga index + formulario) */
        'cache_ttl' => (int) env('ARCA_PTOS_VENTA_CACHE_TTL', 1800),
    ],

    /*
    |--------------------------------------------------------------------------
    | CAEA quincenal (arca:solicitar-caea-quincenal)
    |--------------------------------------------------------------------------
    |
    | pedido_automatico: si false, el schedule de las 06:30 no corre (sigue disponible
    | el comando manual y la pantalla Ventas → CAEA ARCA).
    */
    'caea' => [
        'pedido_automatico' => filter_var(env('ARCA_CAEA_PEDIDO_AUTOMATICO', true), FILTER_VALIDATE_BOOLEAN),
        /**
         * Presentación automática quincenal (cron arca:presentar-caea-quincena).
         * Ferli queda fuera por entorno; el resto se apaga con este flag.
         */
        'presentacion_automatica' => filter_var(env('ARCA_CAEA_PRESENTACION_AUTOMATICA', true), FILTER_VALIDATE_BOOLEAN),
        /** Réplica cada CAEA autorizado en Informix (tabla caea) vía bridge Anita */
        'replicar_en_anita' => filter_var(env('ARCA_CAEA_REPLICAR_ANITA', true), FILTER_VALIDATE_BOOLEAN),
        /**
         * Mientras Anita siga en uso: el informe presenta también comprobantes
         * que solo están en Informix (vencae). Una sola lectura de bridge por CAEA.
         * Cuando Anita se deje de usar, poner false.
         */
        'informe_fallback_anita' => filter_var(env('ARCA_CAEA_INFORME_FALLBACK_ANITA', true), FILTER_VALIDATE_BOOLEAN),
        /** Máximo de comprobantes por lote SOAP dentro del job de presentación */
        'informe_lote_max' => (int) env('ARCA_CAEA_INFORME_LOTE_MAX', 100),
        /** Cola Laravel para InformarArcaCaeaPeriodoJob (requiere QUEUE_CONNECTION≠sync + worker) */
        'informe_cola' => env('ARCA_CAEA_INFORME_COLA', 'default'),
        /** Timeout del job (segundos); debe cubrir varios lotes SOAP */
        'informe_job_timeout' => (int) env('ARCA_CAEA_INFORME_JOB_TIMEOUT', 1800),
        'informe_job_tries' => (int) env('ARCA_CAEA_INFORME_JOB_TRIES', 1),
        'informe_job_backoff_segundos' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('ARCA_CAEA_INFORME_JOB_BACKOFF', '120'))
        ), fn ($n) => $n > 0)) ?: [120],
        /** Unicidad por arca_caea_id (evita dos presentaciones concurrentes del mismo periodo) */
        'informe_job_unique_for' => (int) env('ARCA_CAEA_INFORME_JOB_UNIQUE_FOR', 7200),
        /** Si true, el job repite lotes hasta vaciar pendientes/errores o bloquearse */
        'informe_vaciar_pendientes' => filter_var(env('ARCA_CAEA_INFORME_VACIAR_PENDIENTES', true), FILTER_VALIDATE_BOOLEAN),
        'informe_max_lotes_job' => (int) env('ARCA_CAEA_INFORME_MAX_LOTES_JOB', 50),
        /**
         * Tope de cada lectura vencae durante el job. Si el bridge no contesta,
         * no se reintenta el resto del proceso (el default del bridge es 300 s).
         */
        'informe_anita_timeout' => max(8, (int) env('ARCA_CAEA_INFORME_ANITA_TIMEOUT', 45)),
        /**
         * Datos adicionales FCE (MTXCA t=21 CBU emisor, t=27 opción transferencia).
         * Prioridad: cuenta de Configuración general (si es de esa empresa) →
         * ARCA_FCE_CBU_EMPRESA_{id} / ARCA_FCE_CBU_EMISOR → cuentacaja de la empresa
         * (cuenta_codigo_por_empresa) → tesmae/tesmcbu 00000032 (El Bierzo).
         * En AGG la 00000032 no existe: el default es la CC pesos Banco Macro Gerli
         * de cada empresa (mismo débito que p-enviamacro / config macro.cuentas_debito).
         */
        'fce' => [
            'cbu_emisor' => env('ARCA_FCE_CBU_EMISOR', ''),
            'opcion_transferencia' => env('ARCA_FCE_OPCION_TRANSFERENCIA', 'ADC'),
            'cbu_por_empresa' => array_replace(
                is_array($decoded = json_decode((string) env('ARCA_FCE_CBU_POR_EMPRESA', '{}'), true)) ? $decoded : [],
                array_filter([
                    1 => env('ARCA_FCE_CBU_EMPRESA_1') ?: null,
                    2 => env('ARCA_FCE_CBU_EMPRESA_2') ?: null,
                    3 => env('ARCA_FCE_CBU_EMPRESA_3') ?: null,
                ]),
            ),
            'cuenta_codigo_por_empresa' => array_filter([
                1 => env('ARCA_FCE_CUENTA_EMPRESA_1', '127') ?: null,
                2 => env('ARCA_FCE_CUENTA_EMPRESA_2', '226') ?: null,
                3 => env('ARCA_FCE_CUENTA_EMPRESA_3', '326') ?: null,
            ]),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitor conectividad ARCA (arca:monitorear-conectividad, cada 5 min)
    |--------------------------------------------------------------------------
    |
    | Activa failover CAEA en runtime (storage + cache) sin tocar .env.
    | Probe: FECompUltimoAutorizado (WSFE) o consultarUltimoComprobanteAutorizado (MTXCA).
    |
    | Recomendado en producción: ARCA_MONITOR_EMPRESA_ID, ARCA_MONITOR_PUNTOVENTA_ID
    | (PV CAE de referencia) y ARCA_MONITOR_TIPOTRANSACCION_ID o ARCA_MONITOR_CBTE_TIPO.
    */
    /*
    | Aviso de vencimiento de certificados ARCA (módulo de avisos).
    | Desde dias_antes del vencimiento, el cron diario envía solo cada cada_dias
    | (2 = día por medio), también si ya venció, hasta que se renueve.
    */
    'certificado_aviso' => [
        'dias_antes' => max(1, (int) env('ARCA_CERTIFICADO_AVISO_DIAS_ANTES', 30)),
        'cada_dias' => max(1, (int) env('ARCA_CERTIFICADO_AVISO_CADA_DIAS', 2)),
        'hora' => env('ARCA_CERTIFICADO_AVISO_HORA', '08:10'),
    ],

    /*
    | Huecos de numeración: ARCA autorizó el comprobante y el ERP no lo grabó
    | (rollback después del CAE). facturacion:cargar-huecos-arca, una vez por día.
    */
    'huecos_facturacion' => [
        'habilitado' => filter_var(env('ARCA_HUECOS_FACTURACION_HABILITADO', false), FILTER_VALIDATE_BOOLEAN),
        'hora' => env('ARCA_HUECOS_FACTURACION_HORA', '07:10'),
        'dias' => max(1, (int) env('ARCA_HUECOS_FACTURACION_DIAS', 21)),
        'punta' => max(1, (int) env('ARCA_HUECOS_FACTURACION_PUNTA', 15)),
        'max_por_corrida' => max(1, (int) env('ARCA_HUECOS_FACTURACION_MAX', 40)),
        'mails' => env('ARCA_HUECOS_FACTURACION_MAILS', ''),
        'mails_cc' => env('ARCA_HUECOS_FACTURACION_MAILS_CC', ''),
        // PV WSMTXCA: la factura se recupera con los ítems de ARCA, mueve stock y se replica en Anita.
        'mtxca' => filter_var(env('ARCA_HUECOS_FACTURACION_MTXCA', false), FILTER_VALIDATE_BOOLEAN),
        // Tras recuperar una factura (WSFE o MTXCA), emitirle una NC total (ERP, ARCA y Anita)
        // si se encuentra la que la reemplazó. Si no, queda para revisar y se avisa por mail.
        'anular_con_nc' => filter_var(env('ARCA_HUECOS_FACTURACION_ANULAR_CON_NC', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'monitor_conectividad' => [
        'habilitado' => filter_var(env('ARCA_MONITOR_CONECTIVIDAD', true), FILTER_VALIDATE_BOOLEAN),
        'empresa_id' => ($v = (int) env('ARCA_MONITOR_EMPRESA_ID', 0)) > 0 ? $v : null,
        'puntoventa_id' => ($v = (int) env('ARCA_MONITOR_PUNTOVENTA_ID', 0)) > 0 ? $v : null,
        'cbte_tipo' => ($v = (int) env('ARCA_MONITOR_CBTE_TIPO', 0)) > 0 ? $v : null,
        'tipotransaccion_id' => ($v = (int) env('ARCA_MONITOR_TIPOTRANSACCION_ID', 0)) > 0 ? $v : null,
        'fallos_para_activar' => max(1, (int) env('ARCA_MONITOR_FALLOS_PARA_ACTIVAR', 2)),
        'ok_para_desactivar' => max(1, (int) env('ARCA_MONITOR_OK_PARA_DESACTIVAR', 2)),
    ],
];
