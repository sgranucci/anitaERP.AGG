<?php

return [

    /*
    | Cumplimiento de requisiciones de compra → transferencia de mercadería.
    |
    | tipotransaccion_stock.id para la transferencia que genera el cumplimiento.
    | Si la variable está vacía, se resuelve por abreviatura 'TRA' (transferencia
    | normal) en tipotransaccion_stock. Setear el id explícito solo para forzar
    | otro tipo de transacción.
    */
    'requisicion_cumplimiento_tipotransaccion_stock_id' => env('COMPRAS_REQUISICION_CUMPLIMIENTO_TIPOTRANSACCION_ID'),

    /** Abreviatura del tipo de transacción usado como fallback/precarga (transferencia normal). */
    'requisicion_cumplimiento_tipotransaccion_abreviatura' => env('COMPRAS_REQUISICION_CUMPLIMIENTO_TIPOTRANSACCION_ABREVIATURA', 'TRA'),

    /*
    | Aviso diario de OC abiertas (compras:alertas-ordencompra-abiertas).
    | Destinatarios y plantilla: Configuración → Avisos por módulo (compras / ordencompra_alertas_abiertas).
    */
    'oc_alertas_abiertas' => [
        'habilitado' => filter_var(env('COMPRAS_OC_ALERTAS_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),
        'hora' => env('COMPRAS_OC_ALERTAS_HORA', '08:15'),
        'dias_sin_recepcion' => max(1, (int) env('COMPRAS_OC_ALERTAS_DIAS_SIN_RECEPCION', 7)),
        'limite_por_seccion' => max(1, (int) env('COMPRAS_OC_ALERTAS_LIMITE_POR_SECCION', 80)),
    ],

    /*
    | Aviso diario: artículo con entrega en el día y sin recepción que la cubra
    | (compras:avisar-entrega-dia-sin-recepcion).
    | El encendido, la plantilla y los destinatarios viven en Avisos por módulo
    | (compras / entrega_dia_sin_recepcion). En El Bierzo el aviso nace activo.
    */
    'entrega_dia_sin_recepcion' => [
        'habilitado' => filter_var(env('COMPRAS_ENTREGA_DIA_SIN_RECEPCION_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),
        'hora' => env('COMPRAS_ENTREGA_DIA_SIN_RECEPCION_HORA', '13:00'),
        'limite' => max(1, (int) env('COMPRAS_ENTREGA_DIA_SIN_RECEPCION_LIMITE', 80)),
    ],

    /*
    | Aviso de vencimiento de contratos / OC abiertas (compras:alertas-contratos-vencimiento).
    | Destinatarios y plantilla: Configuración → Avisos por módulo
    | (compras / ordencompra_contrato_vencimiento y ordencompra_contrato_vencido).
    */
    'contratos_vencimiento' => [
        'habilitado' => filter_var(env('COMPRAS_CONTRATOS_ALERTAS_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),
        'hora' => env('COMPRAS_CONTRATOS_ALERTAS_HORA', '08:30'),
        'dias_aviso' => env('COMPRAS_CONTRATOS_DIAS_AVISO', '60,30,15'),
        'porcentajes_consumo' => env('COMPRAS_CONTRATOS_PORCENTAJES_CONSUMO', '80,100'),
        'dias_repeticion_vencido' => max(1, (int) env('COMPRAS_CONTRATOS_DIAS_REPETICION_VENCIDO', 7)),
    ],

    /*
    | Facturas de portal de suscripción (compras:alertas-suscripcion-comprobantes).
    | Dueño: digest diario. Escalamiento: destinatarios del tipo
    | compras / suscripcion_comprobante_escalamiento (ABM Modulo aviso).
    |
    | dia_escalamiento: default/fallback si no hay fila en Configuración general
    | (parametro_sistema.suscripcion_comprobante_dia_escalamiento).
    |   - "ultimo" = último día del mes (cierre de tarjeta).
    |   - 1..31 = día fijo (si el mes tiene menos días, se usa el último).
    | Preferir editarlo en Configuración → Configuración general.
    */
    'suscripcion_comprobantes' => [
        'habilitado' => filter_var(env('COMPRAS_SUSCRIPCION_COMPROBANTES_ALERTAS_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),
        'hora' => env('COMPRAS_SUSCRIPCION_COMPROBANTES_ALERTAS_HORA', '08:45'),
        'dia_escalamiento' => env('COMPRAS_SUSCRIPCION_COMPROBANTES_DIA_ESCALAMIENTO', 'ultimo'),
    ],

    /*
    | OC: pedir partida de presupuesto y CAPEX en líneas.
    | Default true = AGG (columnas visibles + validación contra presupuesto vigente).
    | El Bierzo: false (no pide ni valida; permite operar sin presupuestos cargados).
    */
    // Legacy .env (fallback solo si no hay fila en parametro_sistema).
    // Fuente operativa: Configuración general → oc_pedir_partida_capex (TRUE solo AGG).
    'oc_pedir_partida_capex' => filter_var(env('ORDENCOMPRA_PEDIR_PARTIDA_CAPEX', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | OC: mostrar peso unitario del artículo (ABM) y peso total (cant. × peso unit.).
    | Default false = AGG sin columnas ni impacto.
    | El Bierzo: true (persiste peso_unitario / peso_total en la línea; PDF/Excel).
    */
    'oc_mostrar_peso_articulo' => filter_var(env('ORDENCOMPRA_MOSTRAR_PESO_ARTICULO', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | OC: entregas semanales por línea (fecha + cantidad; suma → cantidad de grilla).
    | Default false = AGG sin UI ni sync de hijas.
    | El Bierzo / Surmar: true (modal por artículo; consultable desde recepción).
    */
    'oc_entrega_semanal' => filter_var(env('ORDENCOMPRA_ENTREGA_SEMANAL', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | OC: detalle (leyenda) de cabecera obligatorio.
    | Default true = AGG. El Bierzo / Surmar: false (Anita rellena "OC N" si vacío).
    */
    'oc_detalle_obligatorio' => filter_var(env('ORDENCOMPRA_DETALLE_OBLIGATORIO', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | Metas de KPIs de compras (tablero + panel IA).
    | Roles comprador: solo estos cuentan en OC gestionadas / productividad / ahorro.
    */
    'kpis' => [
        'meta_ciclo_dias' => (float) env('COMPRAS_KPI_META_CICLO_DIAS', 2),
        'meta_gestion_oc_dias' => (float) env('COMPRAS_KPI_META_GESTION_OC_DIAS', 2),
        'meta_pct_oc_abiertas' => (float) env('COMPRAS_KPI_META_PCT_OC_ABIERTAS', 10),
        /** Nombres exactos en tabla rol. Separados por coma en .env. */
        'roles_comprador' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('COMPRAS_KPI_ROLES_COMPRADOR', 'Enc-compras,Op-Compras,Op-Compras-arbol,Op-Compras-SP'))
        ))),
    ],

    /*
    | Robot diario: concilia ficha CC proveedor ↔ deuda abierta ↔ mayor AP (MN/ME).
    | Alerta por mail si hay descalce (el problema histórico de Anita en multi-moneda).
    */
    'conciliacion_cc_proveedor' => [
        'habilitada' => filter_var(env('COMPRAS_CC_CONCILIACION_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),
        'hora' => env('COMPRAS_CC_CONCILIACION_HORA', '07:40'),
        'ventana_dias' => max(1, (int) env('COMPRAS_CC_CONCILIACION_VENTANA_DIAS', 45)),
        'tolerancia' => (float) env('COMPRAS_CC_CONCILIACION_TOLERANCIA', 0.05),
        'tolerancia_gl' => (float) env('COMPRAS_CC_CONCILIACION_TOLERANCIA_GL', 1.00),
        'email' => env('COMPRAS_CC_CONCILIACION_EMAIL', env('MAIL_FROM_ADDRESS', '')),
        'mail_siempre' => filter_var(env('COMPRAS_CC_CONCILIACION_MAIL_SIEMPRE', false), FILTER_VALIDATE_BOOLEAN),
        'limite_filas_mail' => max(10, (int) env('COMPRAS_CC_CONCILIACION_LIMITE_MAIL', 80)),
    ],

    /*
    | Auditor diario deuda vs ficha CC (compras:auditar-deuda-ficha-proveedor).
    | Un mail por empresa; el asunto lleva el nombre de la empresa.
    | Sin diferencias: mail verde «todo cuadrado». Con diferencias: detalle proveedor a proveedor.
    | Además guarda el delta mayor − deuda (proveedores + OPA en anticipos) y avisa
    | si ese delta cambia de un día al otro. Factura anticipada / recepción van al
    | auditor factura_anticipada_recepcion_auditor.
    | Los ingresos/egresos puros (caja_movimiento_id sin pagoproveedor_id) no entran en
    | el mayor del delta; si tocan una cuenta controlada se listan aparte en el mail.
    | Un I/E que genera un pago a proveedor (OPA/OPP) sí entra al mayor: crea CC.
    | No graba ajustes de ficha: solo informa. La verdad operativa es la deuda.
    | Solo las empresas de COMPRAS_DEUDA_FICHA_AUDITOR_EMPRESAS (default 1, 2 y 3).
    */
    'deuda_ficha_auditor' => [
        'habilitada' => filter_var(env('COMPRAS_DEUDA_FICHA_AUDITOR_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),
        'hora' => env('COMPRAS_DEUDA_FICHA_AUDITOR_HORA', '07:50'),
        'email' => env(
            'COMPRAS_DEUDA_FICHA_AUDITOR_EMAIL',
            env('COMPRAS_CC_CONCILIACION_EMAIL', env('MAIL_FROM_ADDRESS', ''))
        ),
        'tolerancia' => (float) env('COMPRAS_DEUDA_FICHA_AUDITOR_TOLERANCIA', 0.05),
        'tolerancia_delta_mayor' => (float) env('COMPRAS_DEUDA_FICHA_AUDITOR_TOLERANCIA_DELTA', 1),
        'expresion' => env('COMPRAS_DEUDA_FICHA_AUDITOR_EXPRESION', 'origen'),
        'limite_filas_mail' => max(10, (int) env('COMPRAS_DEUDA_FICHA_AUDITOR_LIMITE_MAIL', 120)),
        // true = también manda el verde cuando cuadra
        'mail_siempre' => filter_var(env('COMPRAS_DEUDA_FICHA_AUDITOR_MAIL_SIEMPRE', true), FILTER_VALIDATE_BOOLEAN),
        // Solo estas empresas. Vacío = el auditor no corre ninguna.
        'empresas' => array_values(array_unique(array_filter(array_map(
            static fn ($id) => (int) $id,
            explode(',', (string) env('COMPRAS_DEUDA_FICHA_AUDITOR_EMPRESAS', '1,2,3'))
        ), static fn (int $id) => $id > 0))),
        // Contraste Mayor ERP vs Mayor Anita (subdiario+ctamov). Solo aplica en El Bierzo
        // (hard-gate en ProveedorDeudaMayorDeltaSupport); default off en el resto.
        'incluir_mayor_anita' => filter_var(
            env('COMPRAS_DEUDA_FICHA_AUDITOR_MAYOR_ANITA', false),
            FILTER_VALIDATE_BOOLEAN
        ),
        // Desde qué fecha acumular el mayor Anita (el ERP no corta por fecha).
        'mayor_anita_desde' => env('COMPRAS_DEUDA_FICHA_AUDITOR_MAYOR_ANITA_DESDE', '2000-01-01'),
    ],

    /*
    | Auditor diario factura anticipada vs recepción en cuenta de anticipos
    | (compras:auditar-factura-anticipada-recepcion).
    | Persiste desvíos en proveedor_factura_anticipada_recepcion_desvio.
    | Alerta solo si el desvío es nuevo o cambió el exceso vs el día anterior.
    | Bitácora: docs/compras/auditor-factura-anticipada-recepcion.md
    | No mezcla OPA: eso queda en deuda_ficha_auditor / delta conjunto.
    | Anticipo sin aplicar (COM a provisión con saldo de anticipo): alerta todos los días
    | hasta que se corrija. sin_aplicar_desde = primera fecha de COM controlada (vacío = todas).
    */
    'factura_anticipada_recepcion_auditor' => [
        'habilitada' => filter_var(env('COMPRAS_FACTURA_ANTICIPADA_RECEPCION_AUDITOR_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),
        'hora' => env('COMPRAS_FACTURA_ANTICIPADA_RECEPCION_AUDITOR_HORA', '07:52'),
        'email' => env(
            'COMPRAS_FACTURA_ANTICIPADA_RECEPCION_AUDITOR_EMAIL',
            env('COMPRAS_DEUDA_FICHA_AUDITOR_EMAIL', env('COMPRAS_CC_CONCILIACION_EMAIL', env('MAIL_FROM_ADDRESS', '')))
        ),
        'tolerancia' => (float) env('COMPRAS_FACTURA_ANTICIPADA_RECEPCION_AUDITOR_TOLERANCIA', 1),
        'limite_filas_mail' => max(10, (int) env('COMPRAS_FACTURA_ANTICIPADA_RECEPCION_AUDITOR_LIMITE_MAIL', 120)),
        'mail_siempre' => filter_var(env('COMPRAS_FACTURA_ANTICIPADA_RECEPCION_AUDITOR_MAIL_SIEMPRE', true), FILTER_VALIDATE_BOOLEAN),
        'sin_aplicar_desde' => trim((string) env('COMPRAS_FACTURA_ANTICIPADA_RECEPCION_AUDITOR_SIN_APLICAR_DESDE', '')),
        'empresas' => array_values(array_unique(array_filter(array_map(
            static fn ($id) => (int) $id,
            explode(',', (string) env(
                'COMPRAS_FACTURA_ANTICIPADA_RECEPCION_AUDITOR_EMPRESAS',
                env('COMPRAS_DEUDA_FICHA_AUDITOR_EMPRESAS', '1,2,3')
            ))
        ), static fn (int $id) => $id > 0))),
    ],

    /*
    | Legajo de compras / autorización Gastronomía.
    */
    'legajo' => [
        'link_dias_vencimiento' => max(1, (int) env('COMPRAS_LEGAJO_LINK_DIAS', 3)),
        'recordatorio_habilitado' => filter_var(env('COMPRAS_LEGAJO_RECORDATORIO_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),
        'recordatorio_hora' => env('COMPRAS_LEGAJO_RECORDATORIO_HORA', '09:15'),
        'recordatorio_dias' => max(1, (int) env('COMPRAS_LEGAJO_RECORDATORIO_DIAS', 3)),
    ],

    /*
    | Aviso diario de facturas de proveedor en BORRADOR (compras:avisar-comprobantes-borrador).
    | Destinatarios y plantilla: Configuración → Avisos por módulo
    | (compras / comprobante_proveedor_borrador_pendiente).
    */
    'factura_borrador_aviso' => [
        'habilitado' => filter_var(env('COMPRAS_FACTURA_BORRADOR_AVISO_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),
        'hora' => env('COMPRAS_FACTURA_BORRADOR_AVISO_HORA', '09:30'),
        'limite_mail' => max(10, (int) env('COMPRAS_FACTURA_BORRADOR_AVISO_LIMITE_MAIL', 80)),
    ],

    /*
    | Reporte sábana de pagos: fallback Anita (pago + auxpag) para OPs ausentes en ERP.
    | La sábana se arma siempre desde ERP; este flag solo habilita el complemento.
    */
    'pagos_sabana_anita_habilitada' => filter_var(
        env('COMPRAS_PAGOS_SABANA_ANITA_HABILITADA', false),
        FILTER_VALIDATE_BOOLEAN
    ),

    /*
    | Retención IIBB en OP: omitir proveedores monotributistas.
    | Provisorio AGG (hablar con Impuestos). Vacío = sí en AGG, no en el resto.
    | true/false fuerza el corte en cualquier instalación.
    */
    'iibb_retencion_omite_monotributo' => env('COMPRAS_IIBB_OMITE_MONOTRIBUTO'),

    /*
    | Candado Redis sobre un comprobante mientras se contabiliza / descontabiliza /
    | edita / elimina. Cubre la ventana MySQL + Anita (Anita queda fuera del TX).
    */
    'comprobante_escritura_lock_segundos' => max(30, (int) env('COMPRAS_COMPROBANTE_ESCRITURA_LOCK_SEGUNDOS', 120)),
    'comprobante_escritura_lock_espera_segundos' => max(5, (int) env('COMPRAS_COMPROBANTE_ESCRITURA_LOCK_ESPERA', 30)),

    /*
    | Envío masivo de OP al proveedor: corre en cola (reports-mail) para no cortar
    | el browser por Gateway Timeout. Al terminar avisa por mail al operador.
    */
    'pagoproveedor_envio_masivo' => [
        'cola' => env('COMPRAS_OP_ENVIO_MASIVO_COLA', 'reports-mail'),
        'segundos_por_op' => max(20, (int) env('COMPRAS_OP_ENVIO_MASIVO_SEGUNDOS_POR_OP', 45)),
        'timeout_minimo' => max(300, (int) env('COMPRAS_OP_ENVIO_MASIVO_TIMEOUT_MIN', 600)),
        'timeout_maximo' => max(600, (int) env('COMPRAS_OP_ENVIO_MASIVO_TIMEOUT_MAX', 5400)),
        'unique_for' => max(600, (int) env('COMPRAS_OP_ENVIO_MASIVO_UNIQUE_FOR', 7200)),
    ],

    /*
    | Tablero de compras: PDF del detalle.
    | Hasta `max_filas_sincrono` líneas se arma al instante (en partes, varios procesos a la vez).
    | Con más, se genera en la cola y el PDF llega por mail al usuario.
    */
    'tablero_pdf' => [
        'max_filas_sincrono' => max(100, (int) env('COMPRAS_TABLERO_PDF_MAX_FILAS_SINCRONO', 3000)),
        'filas_por_parte' => max(100, (int) env('COMPRAS_TABLERO_PDF_FILAS_POR_PARTE', 400)),
        'procesos' => max(1, (int) env('COMPRAS_TABLERO_PDF_PROCESOS', 4)),
        'cola' => env('COMPRAS_TABLERO_PDF_COLA', 'reports'),
        'job_timeout' => max(600, (int) env('COMPRAS_TABLERO_PDF_JOB_TIMEOUT', 3600)),
        'adjunto_max_mb' => max(1, (int) env('COMPRAS_TABLERO_PDF_ADJUNTO_MAX_MB', 8)),
    ],

];
