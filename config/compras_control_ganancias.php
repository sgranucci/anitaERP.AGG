<?php

/**
 * Control de ganancias proveedores (reporte previo a actualización masiva).
 *
 * Completar actividad_retencion_codigo con el mapeo Impuestos:
 *   idActividad AFIP (SUPA) => código de retencionganancia.codigo
 */
return [
    'cache_arca_segundos' => (int) env('COMPRAS_CONTROL_GANANCIAS_CACHE_ARCA', 86400),

    /** Pausa entre consultas al padrón ARCA (ms). */
    'delay_ms_entre_consultas' => (int) env('COMPRAS_CONTROL_GANANCIAS_DELAY_MS', 150),

    'limite_default' => (int) env('COMPRAS_CONTROL_GANANCIAS_LIMITE', 100),

    'limite_max' => (int) env('COMPRAS_CONTROL_GANANCIAS_LIMITE_MAX', 20000),

    /**
     * Nombre esperado de condición IVA para monotributistas proveedores
     * (comparación flexible: contiene, sin acentos/mayúsculas).
     */
    'condicioniva_monotributo_nombre_esperado' => env(
        'COMPRAS_CONTROL_GANANCIAS_MONO_NOMBRE',
        'Monotributo C Proveedores'
    ),

    /**
     * Fallback legado. Fuente primaria: tabla actividad_arca_retencion_ganancia
     * (import: compras:importar-actividad-arca-retencion-ganancia).
     *
     * @var array<int|string, string>
     */
    'actividad_retencion_codigo' => [
        // Vacío a propósito: el mapeo vive en BD.
    ],

    /**
     * Tipificación ABM: Factura A con leyenda / operación sujeta a retención.
     * Código maestro retencionganancia (independiente de la actividad ARCA).
     */
    'retencion_factura_a_leyenda_codigo' => env(
        'COMPRAS_RETENCION_FACTURA_A_LEYENDA_CODIGO',
        '12'
    ),

    /**
     * Fallback del parámetro de sistema retencion_ganancias_mapeo_actividad_arca.
     * Default false: cada instalación importa su mapeo y prende el flag en Configuración general.
     */
    'mapeo_actividad_arca_habilitado' => filter_var(
        env('COMPRAS_RETENCION_GANANCIAS_MAPEO_ACTIVIDAD_ARCA', false),
        FILTER_VALIDATE_BOOLEAN
    ),
];
