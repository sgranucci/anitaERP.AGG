<?php

namespace App\Support;

use App\Support\Configuracion\EntornoEmpresaSupport;

class AyudaManuales
{
    /**
     * Catálogo de manuales por módulo (índice / bajadas).
     *
     * `permisos`: el manual pide alguno de esos permisos al abrirlo; el buscador no muestra su texto a quien no tiene ninguno.
     *
     * @return array<int, array{modulo: string, bajada: string, url: string, icono: string, disponible: bool, permisos?: list<string>}>
     */
    public static function catalogo(): array
    {
        $manuales = [
            [
                'modulo' => 'Buscador del encabezado',
                'bajada' => 'Campo Buscar de arriba: pantallas del rol, manuales, clientes, artículos, proveedores, comprobantes por número, altas y una frase hacia la consulta operativa.',
                'url' => route('manual_buscador'),
                'icono' => 'fa-search',
                'disponible' => true,
            ],
            [
                'modulo' => 'Mis aprobaciones y circuitos',
                'bajada' => 'Bandeja unificada, dual channel (mail + campanita), digest, artículos (tipo AR), usos y configuración admin.',
                'url' => route('manual_aprobaciones'),
                'icono' => 'fa-inbox',
                'disponible' => true,
            ],
            [
                'modulo' => 'Avisos por módulo (premium)',
                'bajada' => 'Catálogo, programación, mail/campanita/WhatsApp, preferencias, eventos, user task, SLA, auditoría y celulares.',
                'url' => route('manual_modulo_aviso'),
                'icono' => 'fa-bell',
                'disponible' => true,
            ],
            [
                'modulo' => 'Consulta Inteligente',
                'bajada' => 'Pregunta NL, QBE, tablero con KPIs/gráficos compartidos, favoritos, refinamiento multi-turno y Excel programado.',
                'url' => route('manual_consulta_inteligente'),
                'icono' => 'fa-magic',
                'disponible' => true,
            ],
            [
                'modulo' => 'Circuito de suscripciones',
                'bajada' => 'SaaS y tarjeta corporativa: alta como OC abierta, autorización del gerente, tope y tolerancia, conciliación del resumen (CSV/XLS) e imputación. Disponible en Centro de ayuda.',
                'url' => route('manual_suscripciones'),
                'icono' => 'fa-refresh',
                'disponible' => true,
            ],
            [
                'modulo' => 'Compras',
                'bajada' => 'Proveedores, requisiciones, OC, contratos, legajo COM/FC/NC (cupo de notas de crédito) y Cuentas a pagar.',
                'url' => route('manual_compras'),
                'icono' => 'fa-shopping-cart',
                'disponible' => true,
            ],
            [
                'modulo' => 'Importaciones / comercio exterior',
                'bajada' => 'Carpeta de importación, OC y embarques, landed cost híbrido, nacionalización (lote/COM), checklist, Libro IVA 066, cashflow y simulador.',
                'url' => route('manual_importacion'),
                'icono' => 'fa-ship',
                'disponible' => true,
            ],
            [
                'modulo' => 'Stock — Recuento de inventario',
                'bajada' => 'Conteos físicos, ajustes de stock, modos de cierre, importación Excel y consulta de movimientos.',
                'url' => route('manual_stock'),
                'icono' => 'fa-clipboard',
                'disponible' => true,
            ],
            [
                'modulo' => 'Stock — Recepción y movimientos',
                'bajada' => 'Recepción de proveedores, movimientos de stock, transferencias entre depósitos, comprobantes PDF y aprobaciones.',
                'url' => route('manual_recepcion_movstock'),
                'icono' => 'fa-truck',
                'disponible' => true,
            ],
            [
                'modulo' => 'Stock — Gastronomía, fórmulas e insumos',
                'bajada' => 'Fórmulas, referencias de compra, depósitos venta/insumos, descuento al facturar y tipos de movimiento.',
                'url' => route('manual_stock_gastronomia'),
                'icono' => 'fa-flask',
                'disponible' => true,
            ],
            [
                'modulo' => 'Caja — Posición financiera, Flash, máquinas y bingo',
                'bajada' => 'Flujo de datos diario, origen de totales Flash, rendiciones de máquinas, pozo bingo y posición financiera.',
                'url' => route('manual_caja'),
                'icono' => 'fa-cash-register',
                'disponible' => true,
            ],
            [
                'modulo' => 'Caja — Ingresos y egresos (Multicheque y tarjeta)',
                'bajada' => 'Tesorería completa: general/OPP, TRA, canje de cheques paso a paso con ejemplos, liquidación tarjeta (DTC), Multicheque, OPV, IVA, anular/revertir y flags Visible/Oculta.',
                'url' => route('manual_ingresoegreso'),
                'icono' => 'fa-exchange-alt',
                'disponible' => true,
            ],
            [
                'modulo' => 'Canjes Marketing',
                'bajada' => 'Para quien empieza: entregar un producto a un cliente VIP, facturarlo con descuento y consultar en Emita por nombre y alias en un solo botón.',
                'url' => route('manual_canjes_marketing'),
                'icono' => 'fa-gift',
                'disponible' => true,
            ],
            [
                'modulo' => 'Vending (Gastronomía y Caja)',
                'bajada' => 'Máquinas expendedoras, rendiciones en Ventas, presentación en tesorería e integración Anita.',
                'url' => route('manual_vending'),
                'icono' => 'fa-cube',
                'disponible' => true,
            ],
            [
                'modulo' => 'Gastronomía',
                'bajada' => 'Jornada, turnos, facturación en salón, cierres, restricciones de emisión y consultas gerenciales.',
                'url' => route('manual_gastronomia'),
                'icono' => 'fa-utensils',
                'disponible' => true,
            ],
            [
                'modulo' => 'Ventas — Pedidos, facturación y abonos',
                'bajada' => 'Pedidos con pesada QR, facturación con remito, ajuste fiscal de percepción (NC/ND), conceptos con tags, abonos/contratos, cola de períodos y avisos de vencimiento.',
                'url' => route('manual_ventas'),
                'icono' => 'fa-file-invoice',
                'disponible' => true,
            ],
            [
                'modulo' => 'Solicitudes de pago',
                'bajada' => 'Listado, carga masiva CSV, filtros, planes madre/hijas, cuotas, árbol, pago e informe analítico.',
                'url' => route('manual_solicitudpago'),
                'icono' => 'fa-money-check-alt',
                'disponible' => true,
            ],
            [
                'modulo' => 'Cuentas a pagar / Propuesta de pagos',
                'bajada' => 'Proyección de pagos, armar y autorizar lote (árbol PP), ejecutar OP, lote bancario, clearing, cockpit y cash forecast.',
                'url' => route('manual_propuesta_pago'),
                'permisos' => ['listar-propuesta-pago', 'listar-pagoproveedor', 'listar-ingresos-egresos-caja'],
                'icono' => 'fa-university',
                'disponible' => true,
            ],
            [
                'modulo' => 'Contable — Cierres y aperturas',
                'bajada' => 'Agenda mensual por módulo, cierre general, hora de ejecución, histórico y aperturas temporales.',
                'url' => route('manual_contable'),
                'icono' => 'fa-lock',
                'disponible' => true,
            ],
            [
                'modulo' => 'Contable — Conciliación bancaria',
                'bajada' => 'Mayor vs extracto (IB o archivo), carátula, workspace multi-match, cierre/aprobación, aging, tablero y reglas editables.',
                'url' => route('manual_conciliacion_bancaria'),
                'permisos' => [
                    'listar-conciliacion-bancaria',
                    'listar-conciliacion-bancaria-tablero',
                    'listar-conciliacion-bancaria-aging',
                    'editar-configuracion-conciliacion-bancaria',
                ],
                'icono' => 'fa-university',
                'disponible' => true,
            ],
            [
                'modulo' => 'Contaduría — Cierres de rendiciones',
                'bajada' => 'Asientos de máquinas, bingo, estacionamiento y vending: preview, cuentas, pozo acumulado y conciliación Flash.',
                'url' => route('manual_cierres_rendiciones'),
                'icono' => 'fa-balance-scale',
                'disponible' => true,
            ],
            [
                'modulo' => 'Contable — Reportes definibles',
                'bajada' => 'Catálogo FSV, layouts, consolidación IC, ejecución, drill-down, publicación, distribución, notas y paridad Anita.',
                'url' => route('manual_reporte_definible'),
                'icono' => 'fa-chart-bar',
                'disponible' => true,
            ],
            [
                'modulo' => 'Sueldos y jornales',
                'bajada' => 'Legajo, conceptos, grupos, elegibilidad, liquidación, sanciones, Libro de Sueldos Digital y reportes definibles.',
                'url' => route('manual_sueldos'),
                'icono' => 'fa-book',
                'disponible' => true,
            ],
            [
                'modulo' => 'Sueldos — Guía rápida de liquidación',
                'bajada' => 'Circuito corto del mes: legajo, novedades, carga masiva, calcular corrida, revisar recibos y cerrar (con bajadas de pantalla).',
                'url' => route('guia_rapida_sueldos'),
                'icono' => 'fa-bolt',
                'disponible' => true,
            ],
            [
                'modulo' => 'UIF — Clientes, premios e informes',
                'bajada' => 'Clientes y premios, informe mensual Excel/PDF/XML, congelados, conciliación Wigos y tablas maestras.',
                'url' => route('manual_uif'),
                'icono' => 'fa-id-card',
                'disponible' => true,
            ],
            [
                'modulo' => 'Seguridad — Ingreso de proveedores',
                'bajada' => 'Guía paso a paso: listado de tickets, alta de visita y archivos asociados.',
                'url' => route('guia_paso_a_paso', ['slug' => 'ingreso-proveedores']),
                'icono' => 'fa-id-badge',
                'disponible' => true,
                'etiqueta_boton' => 'Abrir guía paso a paso',
            ],
            [
                'modulo' => 'Seguridad — Autorización y control de ingresos',
                'bajada' => 'Guía paso a paso: pendientes de autorizar, detalle del ticket y entró/salió en portería.',
                'url' => route('guia_paso_a_paso', ['slug' => 'autorizacion-ingresos']),
                'icono' => 'fa-shield-alt',
                'disponible' => true,
                'etiqueta_boton' => 'Abrir guía paso a paso',
            ],
            [
                'modulo' => 'Compras — Bandeja de legajos',
                'bajada' => 'Guía paso a paso: asignar COM a la factura, cupo NC y envío a Cuentas a pagar o Gastronomía.',
                'url' => route('guia_paso_a_paso', ['slug' => 'bandeja-legajos']),
                'icono' => 'fa-folder-open',
                'disponible' => true,
                'etiqueta_boton' => 'Abrir guía paso a paso',
            ],
            [
                'modulo' => 'Tickets — Sistemas, Tecnología y Mantenimiento',
                'bajada' => 'Carga, estados, asignación de Tecnología (Sistemas) y cola de Mantenimiento: bandeja, tomar, asignar y avisos.',
                'url' => route('manual_ticket'),
                'icono' => 'fa-ticket-alt',
                'disponible' => true,
            ],
            [
                'modulo' => 'Plataforma IA (SAP-aligned)',
                'bajada' => 'Skills, Document AI, panel, gobernanza, HITL, RAG de manuales, MCP, permisos y runbook operativo.',
                'url' => route('manual_ia'),
                'icono' => 'fa-magic',
                'disponible' => true,
            ],
        ];

        if (EntornoEmpresaSupport::esAgg()) {
            $manuales[] = [
                'modulo' => 'Contable — Cuentas y centros de costo (BIYEMAS)',
                'bajada' => 'Plan de cuentas de BIYEMAS: en qué proceso entra cada cuenta, asiento de ejemplo y uso de los centros de costo en el circuito.',
                'url' => route('manual_cuentas_procedimiento'),
                'icono' => 'fa-book',
                'disponible' => true,
            ];
            $manuales[] = [
                'modulo' => 'Logística — Solicitudes, catálogo y cumplimiento',
                'bajada' => 'Pedidos de insumos y trabajos, visibilidad, plazos, tope del centro, entrega parcial y vínculo con stock, transferencia o requisición.',
                'url' => route('manual_logistica'),
                'icono' => 'fa-truck',
                'disponible' => true,
            ];
        }

        if (EntornoEmpresaSupport::esElBierzo()) {
            $manuales[] = [
                'modulo' => 'Ventas — Facturación, remitos, COT y certificados',
                'bajada' => 'Factura, remito Z, COT, SENASA, Emite NC, ajuste de percepción, cobranzas, mostrador, SIRCIP y compensación. Solo El Bierzo.',
                'url' => route('manual_facturacion_bierzo'),
                'icono' => 'fa-file-invoice-dollar',
                'disponible' => true,
            ];
        }

        if (EntornoEmpresaSupport::esFerli()) {
            $manuales[] = [
                'modulo' => 'Stock Ferli — Módulos, OT, entradas y picking',
                'bajada' => 'Módulo cerrado vs Abierto, cantidad de módulos, ENT/CONOT, Stock por OT, picking y cómo leer diferencias físico vs sistema.',
                'url' => route('manual_stock_ferli'),
                'icono' => 'fa-boxes',
                'disponible' => true,
            ];
            $manuales[] = [
                'modulo' => 'Facturación Local — Cambios y devoluciones de e-commerce',
                'bajada' => 'Legajo de cambio de tienda: confirmar, factura solo del par que se lleva, recepción, nota de crédito solo de lo devuelto y diferencia a compensar.',
                'url' => route('manual_cambio_devolucion_marketplace'),
                'permisos' => ['listar-cambio-devolucion-marketplace-facturacion-local'],
                'icono' => 'fa-exchange-alt',
                'disponible' => true,
            ];
        }

        if (EntornoEmpresaSupport::esCrown()) {
            $manuales[] = [
                'modulo' => 'Tesorería Crown',
                'bajada' => 'Circuito diario Crown: jornada, firmas de cajero, rendiciones hotel/gastro, bóveda, soft-count, propinas y anexos I–VIII.',
                'url' => route('manual_tesoreria_crown'),
                'icono' => 'fa-coins',
                'disponible' => true,
            ];
        }

        return $manuales;
    }

    /**
     * Destino del enlace global «Centro de ayuda»: manual completo si hay uno solo; índice si hay varios.
     */
    public static function urlCentroAyuda(): string
    {
        $disponibles = array_values(array_filter(
            static::catalogo(),
            static fn (array $m): bool => (bool) ($m['disponible'] ?? false)
        ));

        if (count($disponibles) === 1) {
            return $disponibles[0]['url'];
        }

        return route('ayuda');
    }
}
