<?php

return [
    /*
    | Año de una fecha de operación. Por debajo de 2000 entra un año de 2 dígitos
    | (16/10/26 → 0026-10-16) y el asiento sale del mes.
    */
    'fecha_grabacion' => [
        'anio_minimo' => (int) env('CONTABLE_FECHA_GRABACION_ANIO_MINIMO', 2000),
        'anio_maximo' => (int) env('CONTABLE_FECHA_GRABACION_ANIO_MAXIMO', 2100),
    ],

    /*
    | Saldos mensuales por cuenta contable (tabla cuentacontable_saldo_mes).
    | Mantenidos on-line por Asiento_MovimientoObserver cuando está habilitado.
    | Desactivado por defecto: activar tras contable:reconstruir-saldos-cuenta-mes.
    */
    'saldos_cuenta_mes' => [
        'observer_habilitado' => env('CONTABLE_SALDOS_CUENTA_MES_OBSERVER', false),
        'moneda_local_id' => (int) env('CONTABLE_SALDOS_CUENTA_MES_MONEDA_LOCAL_ID', env('COTIZACION_ID_MONEDA_DEFAULT', 1)),

        /*
        | Control nocturno de integridad: compara el snapshot mensual contra los asientos.
        | Un desvío silencioso hace salir mal el balance impreso (incidente 11/ago/2026).
        | empresas: IDs separados por coma. ventana_meses: 0 = todo el histórico.
        */
        'integridad_diaria' => [
            'habilitada' => env('CONTABLE_SALDOS_INTEGRIDAD_HABILITADA', true),
            'hora' => env('CONTABLE_SALDOS_INTEGRIDAD_HORA', '09:00'),
            'email' => env('CONTABLE_SALDOS_INTEGRIDAD_EMAIL', ''),
            'empresas' => env('CONTABLE_SALDOS_INTEGRIDAD_EMPRESAS', '1,2,3'),
            'ventana_meses' => (int) env('CONTABLE_SALDOS_INTEGRIDAD_VENTANA_MESES', 24),
            'mail_siempre' => env('CONTABLE_SALDOS_INTEGRIDAD_MAIL_SIEMPRE', false),
        ],
    ],

    /*
    | Reportes contables definibles.
    | distribucion: envío automático por mail de los informes suscriptos. El comando
    | contable:distribuir-reportes-definibles corre cada hora y cada suscripción define
    | su día y hora; por eso acá solo se habilita o deshabilita el mecanismo.
    */
    'reporte_definible' => [
        'distribucion' => [
            'habilitada' => env('CONTABLE_REPORTE_DEFINIBLE_DISTRIBUCION', true),
        ],
    ],

    /*
    | Mayor por concepto (cierre mensual). Volúmenes altos: mes completo, varias empresas en consultas sucesivas.
    */
    'mayor_concepto' => [
        'memory_limit' => env('MAYOR_CONCEPTO_MEMORY_LIMIT', '2048M'),
        'max_execution_time' => (int) env('MAYOR_CONCEPTO_MAX_EXECUTION_TIME', 900),
        // Límite Anita in_limite_caja_banco (argv[13]). Acepta 112010-008 o 112010008.
        'limite_caja_banco' => (int) preg_replace('/\D/', '', (string) env('MAYOR_CONCEPTO_LIMITE_CAJA_BANCO', '112010008')),
        // Tope mayor analítico de control / conciliación (export l_mayor; ej. 112010-008).
        'limite_cuenta_analitico_control' => (int) preg_replace('/\D/', '', (string) env('MAYOR_CONCEPTO_LIMITE_CUENTA_ANALITICO_CONTROL', '112010008')),
        // Documenta hasta cuándo hay import ERP (informativo). Ya no hay híbrido por fecha.
        'fuente_erp_hasta' => env('MAYOR_CONCEPTO_FUENTE_ERP_HASTA', ''),
        // UI + consulta: radio ERP / Anita. El motor ERP usa el mismo criterio de concepto que Anita.
        'fuente_erp_habilitada' => filter_var(env('MAYOR_CONCEPTO_FUENTE_ERP_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),
        // Excepción puntual: asientos que se reflejan con las dos patas (traspaso interno de
        // disponibilidad, neto cero) aunque la contrapartida esté por encima del límite
        // caja/banco. Formato "empresa:nro_asiento" separado por comas. No cambia la regla
        // general: el resto de los ingresos desde 113xxx sigue imputando por concepto.
        'asientos_traspaso_interno' => (string) env('MAYOR_CONCEPTO_ASIENTOS_TRASPASO_INTERNO', ''),
        // Cierre "Venta maquinas": cada cuenta > límite sale con su Debe/Haber nativo (sin
        // prorratear sobre la pata de caja). false = vuelve al prorrateo anterior.
        'venta_maquinas_lineas_nativas' => filter_var(
            env('MAYOR_CONCEPTO_VENTA_MAQUINAS_LINEAS_NATIVAS', true),
            FILTER_VALIDATE_BOOLEAN
        ),
        // Cierre bingo (tipo BIN / Pago de premios / Dev. pozo): misma regla nativa que
        // venta máquinas. false = criterio plano (solo contrapartidas del lado opuesto).
        'bingo_lineas_nativas' => filter_var(
            env('MAYOR_CONCEPTO_BINGO_LINEAS_NATIVAS', false),
            FILTER_VALIDATE_BOOLEAN
        ),
        // IVA incluido (concepto 63 / 521130 / IVA crédito fiscal): el importe se fusiona
        // al gasto de la misma operación; el concepto 63 debe dar cero. No toca 55 ni 58.
        // false = comportamiento previo (reversible). No cambia el total Debe/Haber de la pata.
        'iva_incluido_erp' => filter_var(
            env('MAYOR_CONCEPTO_IVA_INCLUIDO_ERP', true),
            FILTER_VALIDATE_BOOLEAN
        ),
    ],

    /*
    | Mayor plano por cuenta (l-mayor). Bridge ctamov + subdiario; volúmenes altos en cierre mensual.
    | fuente_erp_hasta: tope documentado de importación (informativo en UI).
    | La consulta usa origen ERP o Anita de forma exclusiva (sin híbrido).
    */
    'mayor_plano_cuenta' => [
        'memory_limit' => env('MAYOR_PLANO_CUENTA_MEMORY_LIMIT', '4096M'),
        'max_execution_time' => (int) env('MAYOR_PLANO_CUENTA_MAX_EXECUTION_TIME', 900),
        'fuente_erp_hasta' => env('MAYOR_PLANO_CUENTA_FUENTE_ERP_HASTA', '2026-09-27'),
        // Período > async_dias_minimos Y cuentas amplias → cola reports + mail.
        // Un mes, o período largo con pocas cuentas / rango chico → pantalla.
        'async_habilitado' => filter_var(env('MAYOR_PLANO_CUENTA_ASYNC_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),
        'async_dias_minimos' => (int) env('MAYOR_PLANO_CUENTA_ASYNC_DIAS_MINIMOS', 32),
        // Lista puntual: con menos cuentas que esto, no se encola (análisis en pantalla).
        'async_cuentas_lista_minimas' => (int) env('MAYOR_PLANO_CUENTA_ASYNC_CUENTAS_LISTA_MINIMAS', 20),
        // Rango cuenta_desde..hasta: span de códigos >= esto se considera “grande”.
        'async_cuentas_rango_span_minimo' => (int) env('MAYOR_PLANO_CUENTA_ASYNC_CUENTAS_RANGO_SPAN_MINIMO', 50000000),
        'async_cola' => env('MAYOR_PLANO_CUENTA_ASYNC_COLA', 'reports'),
        'async_job_timeout' => (int) env('MAYOR_PLANO_CUENTA_ASYNC_JOB_TIMEOUT', 5400),
        'async_unique_for' => (int) env('MAYOR_PLANO_CUENTA_ASYNC_UNIQUE_FOR', 10800),
        'async_adjunto_max_mb' => (int) env('MAYOR_PLANO_CUENTA_ASYNC_ADJUNTO_MAX_MB', 8),
    ],

    /*
    | Cierre rendición estacionamiento / bingo: un proceso por empresa (evita ctamov duplicado).
    */
    'cierre_estacionamiento_lock_segundos' => (int) env('CIERRE_ESTACIONAMIENTO_LOCK_SEGUNDOS', 600),
    'cierre_estacionamiento_lock_espera_segundos' => (int) env('CIERRE_ESTACIONAMIENTO_LOCK_ESPERA_SEGUNDOS', 30),
    'cierre_bingo_lock_segundos' => (int) env('CIERRE_BINGO_LOCK_SEGUNDOS', 600),
    'cierre_bingo_lock_espera_segundos' => (int) env('CIERRE_BINGO_LOCK_ESPERA_SEGUNDOS', 30),
    'cierre_maquina_lock_segundos' => (int) env('CIERRE_MAQUINA_LOCK_SEGUNDOS', 600),
    'cierre_maquina_lock_espera_segundos' => (int) env('CIERRE_MAQUINA_LOCK_ESPERA_SEGUNDOS', 30),
    'asiento_numeracion_lock_segundos' => (int) env('ASIENTO_NUMERACION_LOCK_SEGUNDOS', 60),
    'asiento_numeracion_lock_espera_segundos' => (int) env('ASIENTO_NUMERACION_LOCK_ESPERA_SEGUNDOS', 30),
    // Tras leer numabm+1: si ctamov ya tiene ese nro (Anita nativo en paralelo), saltar hasta N libres.
    'asiento_numeracion_max_saltos_ocupados' => (int) env('ASIENTO_NUMERACION_MAX_SALTOS_OCUPADOS', 50),
    // Lectura numabm/numerador: el bridge a veces no genera el CSV (fopen) o lista vacío.
    'asiento_numabm_reintentos' => (int) env('ASIENTO_NUMABM_REINTENTOS', 3),
    // Si la verificación post-insert lee 0/desbalance, reintentar delete+insert N veces (Anita ocupado / body vacío).
    'asiento_ctamov_reintentos_si_vacio' => (int) env('ASIENTO_CTAMOV_REINTENTOS_SI_VACIO', 3),

    /*
    | Balance de sumas y saldos (l-sumsal). Períodos → cuentacontable_saldo_mes; rango → asientos.
    */
    'sumas_saldos' => [
        'memory_limit' => env('SUMAS_SALDOS_MEMORY_LIMIT', '1024M'),
        'max_execution_time' => (int) env('SUMAS_SALDOS_MAX_EXECUTION_TIME', 600),
    ],

    /*
    | Totales por centro de costo / grupo (l-movccosto). Lee asientos del ERP.
    | Topes de columnas como en Anita (q_ing_grupo / q_ing_ccosto): 28 con solo saldo,
    | 14 con débitos/créditos. Sin variables de entorno: son límites técnicos de la grilla.
    */
    'movccosto' => [
        'memory_limit' => '1024M',
        'max_execution_time' => 600,
        'max_columnas_saldo' => 28,
        'max_columnas_debe_haber' => 14,
        // Columnas por tabla en el PDF (la grilla se parte en bloques que repiten Nro. Cta. y Descripción).
        'pdf_columnas_por_bloque_saldo' => 9,
        'pdf_columnas_por_bloque_debe_haber' => 4,
    ],

    /*
    | SIFERE (percepciones IIBB sufridas) y percepciones de IVA sufridas.
    | Hasta fecha_limite_anita inclusive el mayor sale de Anita (ctamov + subdiario).
    | Desde el día siguiente, solo asientos y comprobantes del ERP.
    */
    'percepcion_sufrida' => [
        'fecha_limite_anita' => env('PERCEPCION_SUFRIDA_FECHA_LIMITE_ANITA', '2026-09-30'),
        // Crown: IIBB 130208000 / IVA 130205000. AGG: IIBB 214010004 / IVA 114010009. Definir siempre en .env.
        'cuenta_iibb' => (int) preg_replace('/\D/', '', (string) env('PERCEPCION_SUFRIDA_CUENTA_IIBB', '130208000')),
        'cuenta_iva' => (int) preg_replace('/\D/', '', (string) env('PERCEPCION_SUFRIDA_CUENTA_IVA', '130205000')),
        // Régimen del CSV F.2051 (percepciones impositivas sufridas). 493 = RG 2408, impuesto 767.
        'regimen_percepcion_iva' => (int) env('PERCEPCION_IVA_REGIMEN', 493),
        // auxpag.axp_tipo_ap de retenciones IIBB a clientes (Crown: RIC; sync ERP: R01/R02…).
        'tipos_retencion_anita' => array_values(array_filter(array_map(
            static fn ($v) => strtoupper(substr(trim((string) $v), 0, 3)),
            explode(',', (string) env('SIFERE_TIPOS_RETENCION_ANITA', 'RIC,R01,R02')),
        ))),
    ],

    /*
    | Crown: alerta diaria si quedaron asientos Anita (subdiario/subhist) que duplican
    | facturas ya asentadas por transferencia / venta ERP.
    | Comando: contable:auditar-asientos-subdiario-duplicados-transferencia
    | Schedule solo con EntornoEmpresaSupport::esCrown().
    | Email vacío cae a COMPRAS_DEUDA_FICHA_AUDITOR_EMAIL.
    */
    'asiento_subdiario_duplicado_auditor' => [
        'habilitada' => filter_var(
            env('CONTABLE_ASIENTO_SUBDIARIO_DUP_AUDITOR_HABILITADA', true),
            FILTER_VALIDATE_BOOLEAN
        ),
        'hora' => env('CONTABLE_ASIENTO_SUBDIARIO_DUP_AUDITOR_HORA', '08:05'),
        'email' => env('CONTABLE_ASIENTO_SUBDIARIO_DUP_AUDITOR_EMAIL', ''),
        'empresa_id' => max(1, (int) env('CONTABLE_ASIENTO_SUBDIARIO_DUP_AUDITOR_EMPRESA', 1)),
        'ventana_dias' => max(1, (int) env('CONTABLE_ASIENTO_SUBDIARIO_DUP_AUDITOR_VENTANA_DIAS', 60)),
        'limite_filas_mail' => max(10, (int) env('CONTABLE_ASIENTO_SUBDIARIO_DUP_AUDITOR_LIMITE_MAIL', 40)),
        // false = solo mail cuando hay alerta
        'mail_siempre' => filter_var(
            env('CONTABLE_ASIENTO_SUBDIARIO_DUP_AUDITOR_MAIL_SIEMPRE', false),
            FILTER_VALIDATE_BOOLEAN
        ),
    ],

    /*
    | Control diario: facturas de proveedor e I/E cuyo prorrateo de centros de costo
    | quedó grabado en un solo centro. Solo lectura; no reasigna centros.
    | Comando: contable:control-prorrateo-cc
    | Email vacío cae al auditor de asientos subdiario duplicados y luego a saldos.
    */
    'prorrateo_cc_control' => [
        'habilitada' => filter_var(
            env('CONTABLE_PRORRATEO_CC_HABILITADA', true),
            FILTER_VALIDATE_BOOLEAN
        ),
        'hora' => env('CONTABLE_PRORRATEO_CC_HORA', '09:10'),
        'email' => env(
            'CONTABLE_PRORRATEO_CC_EMAIL',
            env('CONTABLE_ASIENTO_SUBDIARIO_DUP_AUDITOR_EMAIL', env('CONTABLE_SALDOS_INTEGRIDAD_EMAIL', ''))
        ),
        'ventana_dias' => max(1, (int) env('CONTABLE_PRORRATEO_CC_VENTANA_DIAS', 7)),
        'pendientes_dias' => max(0, (int) env('CONTABLE_PRORRATEO_CC_PENDIENTES_DIAS', 90)),
        'mail_siempre' => filter_var(
            env('CONTABLE_PRORRATEO_CC_MAIL_SIEMPRE', false),
            FILTER_VALIDATE_BOOLEAN
        ),
        'max_filas_mail' => max(10, (int) env('CONTABLE_PRORRATEO_CC_MAX_FILAS_MAIL', 80)),
        'incluir_aviso_mail' => filter_var(
            env('CONTABLE_PRORRATEO_CC_INCLUIR_AVISO_MAIL', false),
            FILTER_VALIDATE_BOOLEAN
        ),
    ],
];
