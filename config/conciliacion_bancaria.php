<?php

/**
 * Codificación conciliación bancaria.
 * Fuente: Codificacion bcos.xlsx + mapeo P.C.C. validado contra extracto Macro (cuenta 127).
 */
return [
    /**
     * Modo default del workspace manual: contaduria | tesoreria.
     * Prioridad real: config por empresa → parametro_sistema → este env → default por entorno.
     */
    'modo_default' => env('CONCILIACION_BANCARIA_MODO_DEFAULT', ''),

    'tolerancia_importe' => (float) env('CONCILIACION_BANCARIA_TOLERANCIA', 0.05),

    /** Importe mínimo (abs) de un pendiente para marcar anomalía IA. */
    'anomalia_importe_grande' => (float) env('CONCILIACION_BANCARIA_ANOMALIA_IMPORTE_GRANDE', 50000),

    /** Diferencia de saldo ajustado a partir de la cual se señala anomalía IA. */
    'anomalia_diferencia_saldo' => (float) env('CONCILIACION_BANCARIA_ANOMALIA_DIFERENCIA_SALDO', 1.0),

    'dias_tolerancia_fecha' => (int) env('CONCILIACION_BANCARIA_DIAS_FECHA', 3),

    /** OPP con Ch: vs CH DEP en extracto (cuenta 127: clearing ~5–15 días). */
    'dias_tolerancia_fecha_cheque' => (int) env('CONCILIACION_BANCARIA_DIAS_FECHA_CHEQUE', 30),

    /** OPP/OPA/TRF vs TRF.DATA y similares. */
    'dias_tolerancia_fecha_pago' => (int) env('CONCILIACION_BANCARIA_DIAS_FECHA_PAGO', 7),

    /** Importe único 1:1 (pasada IA candidatos cercanos). */
    'dias_tolerancia_fecha_unico' => (int) env('CONCILIACION_BANCARIA_DIAS_FECHA_UNICO', 15),

    /** Tolerancia al comparar carátula ERP vs Excel Contaduría. */
    'excel_tolerancia_importe' => (float) env('CONCILIACION_BANCARIA_EXCEL_TOLERANCIA', 1.0),

    /** Meses de mayor históricos a incluir (cheques previos a cobertura IB). */
    'historico_lookback_meses' => (int) env('CONCILIACION_BANCARIA_HISTORICO_MESES', 18),

    'memory_limit' => env('CONCILIACION_BANCARIA_MEMORY_LIMIT', '2048M'),

    /**
     * Consultar período (sin grabar): reutiliza el resultado en disco si es más joven que esto.
     * Evita rearmar mayor+matching cuando reintentan con el overlay puesto.
     * 0 = siempre recalcular. Grabar automáticos / recalcular=1 ignoran la caché.
     */
    'consulta_cache_segundos' => (int) env('CONCILIACION_BANCARIA_CONSULTA_CACHE_SEGUNDOS', 1800),

    /** TTL del lock Redis por empresa+cuenta+mes (anti-apilado de corridas concurrentes). */
    'corrida_lock_segundos' => (int) env('CONCILIACION_BANCARIA_CORRIDA_LOCK_SEGUNDOS', 900),

    /** Créditos IB pendientes que entran a carátula si no son CABAL (tope absoluto). */
    'caratula_credito_max_importe' => (float) env('CONCILIACION_BANCARIA_CARATULA_CREDITO_MAX', 45000),

    /**
     * Compatibilidad tipo comprobante mayor → concepto Interbanking (code_description_ib / bank).
     * Fallback: tabla conciliacion_bancaria_tipo_comp si tiene filas.
     */
    'tipo_comp_conceptos_banco' => [
        'OPP' => ['TRF.DATA', 'CH DEP', 'CH/PAG', 'CHEQUE', 'CHP', 'CHD', 'SUELDO', 'PAGO.REMUN'],
        'OPA' => ['TRF.DATA', 'TRF', 'TRANSF', 'PAGO'],
        'TRF' => ['TRF.DATA', 'TRF', 'TRANSF', 'CRED', 'DEB'],
        'ING' => ['DEP', 'CRED', 'TRANSF', 'TRF.DATA', 'IDEP'],
        'EGR' => ['TRF.DATA', 'CH DEP', 'DEB', 'PAGO'],
        'COB' => ['DEP', 'CRED', 'TRANSF'],
    ],

    /**
     * P.C.C. (grouping_code_ib Interbanking) → código conciliación.
     * 'AC' = acumulado diario (sellos, IVA 10,5 %, intereses acuerdo).
     * Fallback: la pantalla Configuración conciliación bancaria (tabla conciliacion_bancaria_pcc) manda si tiene filas.
     */
    'pcc_map' => [
        '2 1 1' => 9,
        '2 1 3' => 10,
        '2 2 1' => 10,
        '2 4 1' => 10,
        '2 5 1' => 10,
        '1 3 1' => 10,
        '1 5 1' => 10,
        '3 4 4' => 10,
        '9 9 1' => 10,
        '6 2 1' => 5,
        '6 3 0' => 6,
        '4 4 1' => 7,
        '4 3 1' => 7,
        '4 3 4' => 7,
        '4 2 8' => 7,
        '4 1 0' => 7,
        // IIBB BS AS (percepción). El 4 1 7 no va acá: lo comparten COM.LECTOR (10) y D GTOS COM (7).
        '6 6 4' => 4,
        '6 1 1' => 2,
        '6 1 2' => 2,
        '6 4 1' => 3,
        '6 9 1' => 'AC',
        '6 2 2' => 'AC',
        '5 2 1' => 'AC',
    ],

    /** P.C.C. que siempre producen AC si el concepto es de acumulado diario. */
    'pcc_acumulado' => ['6 9 1', '6 2 2', '5 2 1'],

    /**
     * Conceptos IB que se reportan como AC (referencia 0 en solapa Saldo).
     * Fallback: tabla conciliacion_bancaria_concepto (es_acumulado=1) si tiene filas.
     */
    'conceptos_acumulado' => [
        'SELL.PROV',
        'IVA.10.5%',
        'INT.S/ACUE',
        'INT.S/DESC',
    ],

    /**
     * P.C.C. ambiguos: se resuelven por concepto/descripción.
     *
     * @var array<string, list<array{codigo: int, descripcion: string, patrones_concepto?: list<string>, patrones_descripcion?: list<string>}>>
     */
    'pcc_ambiguos' => [
        // Contaduría: retención (SIRCREB / RET) ≠ percepción IIBB (PBS).
        // IB usa concepto RET.IN.BRU también en percepciones: desambiguar por descripción.
        // AGIP (CABA) Contaduría lo agrupa en código 3; PBS/BSAS en código 4.
        '6 6 5' => [
            [
                'codigo' => 4,
                'descripcion' => 'II.BB. PERCEPCION',
                'patrones_descripcion' => [
                    'PERCIBBSAS',
                    'PERCEPCION IN',
                    'PERCIB',
                    'IIBBPERCEP',
                    'PER IIBB PBS',
                    'PERCEPCION BSAS',
                ],
            ],
            [
                'codigo' => 3,
                'descripcion' => 'I BRUTOS RETENCION POR 3 ROS',
                'patrones_concepto' => ['RET.IN.BRU'],
                'patrones_descripcion' => ['AGIP', 'PER IIBB AGIP', 'IIBBSIRCRE'],
            ],
        ],
        '9 8 1' => [
            [
                'codigo' => 10,
                'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS',
                'patrones_descripcion' => ['DBPAGREMU', 'PAGO REMUN', 'PAGREMU'],
            ],
            [
                'codigo' => 7,
                'descripcion' => 'COMISIONES/INTERESES/SELLOS',
                'patrones_descripcion' => ['COM.VAL', 'COMISION VAL', 'COMISION'],
            ],
            [
                'codigo' => 10,
                'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS',
                'patrones_concepto' => ['DEB.INTERN'],
            ],
        ],
        // Mismo P.C.C. que D GTOS COM (comisión, código 7). COM.LECTOR es liquidación de lectores, código 10.
        '4 1 7' => [
            [
                'codigo' => 10,
                'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS',
                'patrones_concepto' => ['COM.LECTOR'],
            ],
        ],
    ],

    /**
     * Concepto IB (code_description_ib) → código cuando P.C.C. no alcanza.
     * Fallback: tabla conciliacion_bancaria_concepto si tiene filas.
     *
     * @var array<string, array{codigo: int|string, descripcion: string}>
     */
    'concepto_map' => [
        'TRF.DATA' => ['codigo' => 10, 'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS'],
        'CRED.INT' => ['codigo' => 10, 'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS'],
        'FDO.COM.IN' => ['codigo' => 10, 'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS'],
        'COM.LECTOR' => ['codigo' => 10, 'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS'],
        'IIBB BS AS' => ['codigo' => 4, 'descripcion' => 'II.BB. PERCEPCION'],
        'CR.TITULOS' => ['codigo' => 10, 'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS'],
        'CABAL' => ['codigo' => 10, 'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS'],
        'PAGO.REMUN' => ['codigo' => 10, 'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS'],
        'DEP.JUDICI' => ['codigo' => 10, 'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS'],
        'CH/RECIB48' => ['codigo' => 9, 'descripcion' => 'CHEQUES'],
        'CH DEP 48' => ['codigo' => 9, 'descripcion' => 'CHEQUES'],
        'CH/PAG' => ['codigo' => 9, 'descripcion' => 'CHEQUES'],
        'IVA 21%' => ['codigo' => 5, 'descripcion' => 'IVA AL 21%'],
        'IVA PERCEP' => ['codigo' => 6, 'descripcion' => 'IVA PERCEPCION 3ROS'],
        'COM.TEF DN' => ['codigo' => 7, 'descripcion' => 'COMISIONES/INTERESES/SELLOS'],
        'COM.P.PROV' => ['codigo' => 7, 'descripcion' => 'COMISIONES/INTERESES/SELLOS'],
        'CO.CH.P.CA' => ['codigo' => 7, 'descripcion' => 'COMISIONES/INTERESES/SELLOS'],
        'IMPUESTO AL DEBITO' => ['codigo' => 2, 'descripcion' => 'IMPUESTO AL DEBITO/CREDITO'],
        'IMPUESTO AL CREDITO' => ['codigo' => 2, 'descripcion' => 'IMPUESTO AL DEBITO/CREDITO'],
        'RRSIRCREB' => ['codigo' => 3, 'descripcion' => 'I BRUTOS RETENCION POR 3 ROS'],
        // RET.IN.BRU sin P.C.C.: si la descripción es percepción BSAS va a 4 (ver desambiguación abajo).
        'RET.IN.BRU' => ['codigo' => 3, 'descripcion' => 'I BRUTOS RETENCION POR 3 ROS'],
    ],

    /**
     * Código operación IB → código conciliación (respaldo).
     * Fallback: tabla conciliacion_bancaria_cod_op si tiene filas.
     *
     * @var array<string, int>
     */
    'cod_op_map' => [
        '1' => 9,
        '917' => 9,
        '300' => 10,
        '772' => 10,
        '261' => 10,
        '705' => 10,
        '911' => 10,
        'U56' => 4,
        '817' => 5,
        'M42' => 6,
        '308' => 7,
        'N24' => 2,
        'R86' => 2,
        'S69' => 3,
        '896' => 3,
    ],

    /**
     * Código => patrones texto (Codificacion bcos.xlsx — capa final).
     * Fallback: tabla conciliacion_bancaria_patron_gasto si tiene filas.
     *
     * @var array<int, array{descripcion: string, patrones: list<string>}>
     */
    'codificacion_gastos' => [
        2 => [
            'descripcion' => 'IMPUESTO AL DEBITO/CREDITO',
            'patrones' => ['IMP A LOS CREDITOS', 'IMPUESTO AL DEBITO', 'IMPUESTO AL CREDITO', 'DEBITO MO COMP', 'DEB/CRED'],
        ],
        3 => [
            'descripcion' => 'I BRUTOS RETENCION POR 3 ROS',
            'patrones' => ['I BRUTOS RETENCION', 'RET SIRCREB', 'RRSIRCREB', 'INGRESOS BRUTOS SIRCRE', 'IMP. ING. BRUTOS', 'RET.IN.BRU'],
        ],
        4 => [
            'descripcion' => 'II.BB. PERCEPCION',
            // No incluir AGIP: Contaduría lo agrupa en código 3 (CABA). PBS/BSAS → 4.
            'patrones' => [
                'II.BB. PERCEPCION',
                'IIBBPERCEP',
                'IMPUESTO I.BRUTOS - PE',
                'PERCIBBSAS',
                'PERCEPCION BSAS',
                'PER IIBB PBS',
                'PERCEPCION IN',
                'PERCIB',
                'IIBB BS AS',
            ],
        ],
        5 => [
            'descripcion' => 'IVA AL 21%',
            'patrones' => ['IVA 21%', 'IVA Basico 21', 'IVA C. FISCAL'],
        ],
        6 => [
            'descripcion' => 'IVA PERCEPCION 3ROS',
            'patrones' => ['IVA PERCEP', 'IVA PERCEPCION', 'IVA 5%', 'PERCEPCION IVA 3ROS', 'RESOL 3337'],
        ],
        7 => [
            'descripcion' => 'COMISIONES/INTERESES/SELLOS',
            'patrones' => ['COMISION', 'COM.TEF', 'COM.P.PROV', 'CO.CH.P.CA', 'INTERESES ACUERDO', 'GTOS BANC', 'C.MANT.CTA'],
        ],
        8 => [
            'descripcion' => 'RETENCION IVA',
            'patrones' => ['IVA RETENCION', 'RETENCION IVA'],
        ],
        9 => [
            'descripcion' => 'CHEQUES',
            'patrones' => ['CHEQUE', 'CH/RECIB', 'CH DEP', 'CH/PAG', 'CHP', 'CHD'],
        ],
        10 => [
            'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS',
            'patrones' => ['TRF.DATA', 'TRFDAT', 'TRANSF', 'DEPOSIT', 'SUELDO', 'PAGO.REMUN', 'CABAL', 'CR.TITULOS', 'CRED.INT', 'SUSFOREMBR', 'RESCATE', 'IDEP', 'COM.LECTOR'],
        ],
    ],

    'codigo_transferencia_default' => 10,

    'codigo_gasto_default' => 7,

    /**
     * Cierre de gastos bancarios → un egreso (EGR) y un ICO.
     * Las cuentas y los conceptos se resuelven por código de maestro (no por id).
     * Código 9 (cheques) y 10 (transferencias) no entran al documento.
     * Fallback: tabla conciliacion_bancaria_doc_gasto + reglas documento_tipo_* si hay datos.
     *
     * Código 2 (imp. débitos/créditos): no va a una sola cuenta. Se unen débito y
     * crédito del extracto y se parten 33 % computable / 67 % gasto (planilla Contaduría).
     *
     * @var array{
     *   tipo_caja_abreviatura: string,
     *   tipo_compra_abreviatura: string,
     *   centrocosto_codigo: string,
     *   lineas: array<int, array{cuenta_codigo: ?string, concepto_ivacompra_codigo: ?string}>,
     *   impuesto_debito_credito?: array{
     *     codigo: int,
     *     ratio_computable: float,
     *     33: string,
     *     67: string
     *   }
     * }
     */
    'documento_gastos' => [
        'tipo_caja_abreviatura' => 'EGR',
        'tipo_compra_abreviatura' => 'ICO',
        // Cuentas que manejan centro de costo (comisiones, imp. débito no computable).
        'centrocosto_codigo' => '98',
        'lineas' => [
            // Código 2: ver impuesto_debito_credito (no usar una sola cuenta 532050000).
            2 => ['cuenta_codigo' => null, 'concepto_ivacompra_codigo' => null],
            3 => ['cuenta_codigo' => null, 'concepto_ivacompra_codigo' => '150'],
            4 => ['cuenta_codigo' => null, 'concepto_ivacompra_codigo' => '140'],
            5 => ['cuenta_codigo' => null, 'concepto_ivacompra_codigo' => '221'],
            6 => ['cuenta_codigo' => null, 'concepto_ivacompra_codigo' => '103'],
            7 => ['cuenta_codigo' => '532040001', 'concepto_ivacompra_codigo' => null],
            8 => ['cuenta_codigo' => null, 'concepto_ivacompra_codigo' => '151'],
        ],
        // Neto código 2 → dos renglones ICO (Contaduría: 33% créditos / 67% débito no computable).
        'impuesto_debito_credito' => [
            'codigo' => 2,
            'ratio_computable' => 0.33,
            '33' => '550', // Ley s/credito 33% → 214010005 IMP A LOS CREDITOS BANCO
            '67' => '555', // Ley s/debito 67% → 532050001 IMPUESTO AL DEBITO NO COMPUTA
        ],
    ],
];
