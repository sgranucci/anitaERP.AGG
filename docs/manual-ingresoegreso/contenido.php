<?php

/**
 * Manual de usuario — Ingresos y egresos de caja (completo).
 * Audiencia: tesorería, administración y contaduría operativa.
 */
return [
    'titulo' => 'Manual de Usuario',
    'subtitulo' => 'Anita ERP — Ingresos y egresos (tesorería completa)',
    'version' => '1.3',
    'fecha' => null,
    'empresa' => null,
    'url_base' => null,
    'secciones' => [
        [
            'titulo' => '1. Qué es este módulo',
            'parrafos' => [
                'Ingresos y egresos (I/E) es la pantalla omnibus de tesorería del ERP: registra movimientos de caja con cheques, transferencias entre cuentas, canjes, pagos a proveedor, liquidaciones de tarjeta, Multicheque y asientos de operación varia. Cada movimiento puede generar asiento contable y, cuando corresponde, sincronización con Anita.',
                'Este manual cubre el listado, el alta por escenarios, cada circuito operativo (general, TRA, canje, tarjeta, Multicheque, OPV), la moneda de cada cuenta, los dólares con seis decimales, la cotización única de la operación, el asiento en pesos cuando hay monedas mezcladas, comprobantes de IVA, anulación/reversión y la configuración Visible/Oculta. Los ejemplos numéricos salen de movimientos reales de tesorería.',
                'Menú: Módulo de Caja → Ingresos y Egresos. Configuración: Configuración → por módulo → Caja → Configuración de ingresos y egresos.',
            ],
            'items' => [
                'Un movimiento = cabecera (empresa, fecha, tipo, detalle) + líneas de cuenta de caja + solapas (Cheques, Comprobantes, Retenciones, Asiento, Archivos).',
                'Las tarjetas de escenario orientan tipos y solapas; no bloquean lo que se puede guardar (salvo Multicheque/tarjeta apagados por configuración).',
                'Multicheque y cobranza de tarjeta se prenden por flag en cualquier entorno.',
                'La caja queda en la moneda de cada cuenta. El asiento de una operación con monedas mezcladas se graba en pesos, para que el redondeo al centavo cierre. Detalle y ejemplos en §8.',
            ],
        ],
        [
            'titulo' => '2. Mapa de pantallas',
            'tabla' => [
                'caption' => 'Pantallas',
                'headers' => ['Pantalla', 'Menú / URL', 'Para qué'],
                'rows' => [
                    ['Listado I/E', 'Caja → Ingresos y Egresos', 'Workbench: filtros, vistas, export, acciones.'],
                    ['Nuevo / editar', 'Nuevo desde el listado', 'Carga del movimiento con escenarios y solapas.'],
                    ['Configuración I/E', 'Configuración → Caja → Configuración de ingresos y egresos', 'Visible/Oculta tarjeta y Multicheque + cuenta clearing.'],
                    ['Saldo Multicheque', 'Caja → Saldo Multicheque', 'Control del clearing Multicheque.'],
                    ['Cuentas de caja', 'Caja → Cuentas de caja', 'Maestro de medios (efectivo, banco, tarjeta, Multicheque, etc.). Cada cuenta tiene su moneda.'],
                    ['Cheques', 'Caja → Cheques', 'Cartera, depósito, caución; CHT del IMC y canjes.'],
                    ['Pago a proveedores', 'Compras / Cuentas a pagar', 'OPP/OPA generadas ahí dejan el I/E en solo lectura.'],
                ],
            ],
        ],
        [
            'titulo' => '3. Listado (workbench)',
            'parrafos' => [
                'Consulta avanzada (QBE), vistas, diseñador de columnas, cortes y export PDF/Excel/CSV. Chips de empresa y tipo por encima del QBE.',
            ],
            'items' => [
                'Nuevo: alta en blanco.',
                'Diseñar vista / Vistas: el orden del diseñador es el de la grilla.',
                'Export con filtros y orden activos.',
                'Acciones de fila: editar, PDF, anular, revertir (según permiso).',
                'Mail/impresión de factura aplicada: en OPP/OPA ligadas a orden de pago.',
            ],
        ],
        [
            'titulo' => '4. Alta — datos principales y solapas',
            'parrafos' => [
                'Elija el escenario, complete empresa, fecha, tipo y detalle. Enter avanza de campo; no envía el formulario. Maestros por código + F1/lupa.',
            ],
            'tabla' => [
                'caption' => 'Solapas',
                'headers' => ['Solapa', 'Uso'],
                'rows' => [
                    ['Datos principales', 'Empresa, fecha, tipo, detalle, proveedor/gasto, cuentas de caja.'],
                    ['Cheques', 'Recibidos, emitidos, anulación/reemplazo (canje).'],
                    ['Comprobantes', 'Facturas IVA compras, gastos bancarios, liquidación de tarjeta (DTC).'],
                    ['Retenciones', 'Retenciones del pago (OPP/OPA / solicitud de pago).'],
                    ['Asiento contable', 'Preview y ajuste. En OPV es la única pierna real. La cotización del asiento copia la de la caja y queda de solo lectura.'],
                    ['Archivos', 'Adjuntos del movimiento.'],
                ],
            ],
            'items' => [
                'Empresa ya grabada: no se cambia. En alta, al cambiar empresa con cuentas cargadas el sistema pide confirmar y puede blanquear.',
                'Moneda del renglón: sale de la cuenta de caja (el combo queda deshabilitado). El importe se carga en esa moneda. Una cuenta en dólares lleva dólares.',
                'Signos de caja: el ingreso muestra y graba el signo de cada línea (positivo entra, negativo sale). El egreso se carga en absoluto y al grabar el tipo lo firma negativo. TRA, canje, OPV e IMC conservan el signo cargado.',
                'Cotización: una sola tasa por moneda extranjera en toda la operación (caja, asiento y cheques). Al cambiarla en una línea, el formulario la replica al resto de esa moneda.',
            ],
        ],
        [
            'titulo' => '5. Escenarios (resumen)',
            'tabla' => [
                'caption' => 'Escenarios',
                'headers' => ['Escenario', 'Foco', 'Capítulo'],
                'rows' => [
                    ['Operación general', 'I / E / P / C, OPP, cobranza', '§6'],
                    ['Transferencia entre cuentas', 'TRA — montos +/−', '§7'],
                    ['Moneda, cotización y asiento en pesos', 'Caja en la moneda de la cuenta; asiento en pesos si hay mezcla', '§8'],
                    ['Canje / reemplazo de cheques', 'CANJE — anula y reemplaza', '§9'],
                    ['Cobranza de tarjeta', 'DTC — cupones y gastos', '§10'],
                    ['Ingreso Multicheque', 'IMC — cheques vs clearing', '§11–13'],
                    ['Operación varia', 'OPV — solo asiento', '§14'],
                ],
            ],
            'parrafos2' => [
                'Texto del selector: «IE cubre cualquier movimiento de caja. Elija el escenario para filtrar tipos y orientar solapas (no limita lo que puede guardar).»',
            ],
        ],
        [
            'titulo' => '6. Operación general (ingresos, egresos, OPP, cobranza)',
            'parrafos' => [
                'Es el modo por defecto: tipos de ingreso (I), egreso (E), pago (P) y cobranza (C). Incluye egresos con proveedor/concepto de gasto, cobranzas genéricas y movimientos ligados a solicitud de pago u orden de pago (OPP/OPA).',
            ],
            'items' => [
                'Egreso: suelen pedirse concepto de gasto, proveedor (F1/lupa) y, si aplica, CBU / orden de servicio.',
                'Cobranza (COB): ingreso genérico; si además usa liquidación de tarjeta, ver §10.',
                'Cuentas de caja: una o más líneas. Si hay una sola en cero, el sistema puede completar con el total del asiento (menos lo que va “por encima” de caja: retenciones, gastos DTC, etc.).',
                'Cuadre: caja y asiento deben tener importe; el asiento puede superar la caja por retenciones OPA, gastos de liquidación de tarjeta o contrapartidas de solicitud de pago.',
                'Ingreso con dos cuentas (rendición de fondo): la cuenta que recibe va positiva y el fondo que entrega va negativo. Ejemplo en §8.',
                'Si todas las cuentas con importe están en la misma moneda extranjera, el asiento queda en esa moneda. Si hay pesos y dólares, el asiento queda en pesos (§8).',
            ],
            'tabla' => [
                'caption' => 'OPP / OPA y solicitud de pago',
                'headers' => ['Caso', 'Qué pasa'],
                'rows' => [
                    ['Desde solicitud de pago', 'Tipo forzado (OPP u OPA anticipo); el monto de caja/cheques debe coincidir con el desembolso.'],
                    ['OPA anticipada', 'Cuenta corriente proveedor + asiento de anticipos; retenciones en Haber aparte; caja = neto transferido.'],
                    ['OP generada en Pago a proveedores', 'El I/E queda en solo lectura. Anular desde ese módulo, no desde I/E.'],
                    ['Mail / PDF factura aplicada', 'Workbench: solo OPP/OPA con vínculo a pago proveedor.'],
                ],
            ],
        ],
        [
            'titulo' => '7. Transferencia entre cuentas (TRA)',
            'parrafos' => [
                'Mueve dinero entre cuentas de caja de la misma operación. Aviso en pantalla: cargue al menos dos cuentas — monto positivo en la que recibe y negativo en la que entrega. El cuadre de caja y del asiento se hace en pesos: cada línea se convierte con la cotización de la operación, y esa suma tiene que cerrar al centavo.',
            ],
            'items' => [
                'Al menos una entrada (+) y una salida (−).',
                'El tipo TRA no re-firma los montos: lo que carga es lo que se graba, en la moneda de cada cuenta.',
                'Una TRA entre dos cuentas en pesos se carga con el mismo importe (positivo y negativo).',
                'Una TRA de dólares a pesos (o al revés) se carga con dólares en la cuenta en dólares y pesos en la cuenta en pesos. Los dos números, en su moneda, no se suman entre sí: se convierten a pesos y ahí sí tienen que igualar. Ejemplos en §8.',
                'Dólares de caja: hasta 6 decimales, para que dólares × cotización dé los pesos al centavo.',
                'Asiento con ≥ 2 líneas, Debe = Haber, y total del asiento = total de la operación convertido a pesos (salvo TRA nativa en una sola moneda extranjera, donde el asiento queda en esa moneda).',
                'Cuentas de la empresa del encabezado (o multiempresa permitida); use solo cuentas de esa empresa.',
                'Proveedor y concepto de gasto quedan ocultos.',
            ],
            'tabla' => [
                'caption' => 'Errores típicos TRA',
                'headers' => ['Síntoma', 'Qué hacer'],
                'rows' => [
                    ['Falta pierna + o −', 'Agregar la cuenta que recibe (+) y la que entrega (−).'],
                    ['Caja desbalanceada', 'Igualar entradas y salidas en pesos (dólares × cotización de la operación).'],
                    ['Asiento ≠ operación', 'Ajustar asiento o líneas de caja hasta que coincidan en pesos.'],
                    ['Cuenta en dólares con importe en pesos', 'Cargar los dólares de esa cuenta. El equivalente en pesos va en la cuenta en pesos.'],
                    ['Cuentas de otra empresa', 'Usar solo cuentas de la empresa del movimiento.'],
                ],
            ],
            'parrafos2' => [
                'Cuando la TRA mezcla dólares y pesos, el asiento se graba en pesos. Así el redondeo de los dólares a seis decimales cierra contra los pesos de la otra cuenta. Convención y ejemplos en §8.',
            ],
        ],
        [
            'titulo' => '8. Moneda, cotización, seis decimales y asiento en pesos',
            'parrafos' => [
                'Cada cuenta de caja tiene una moneda. El renglón hereda esa moneda y el importe se carga en ella. Tesorería Anita (tesmov) también graba en la moneda de la cuenta.',
                'El asiento contable se graba en pesos, con la cotización de la operación, cuando alguna pata está en pesos o cuando se mezclan monedas. Queda en moneda extranjera solo si todas las patas con importe están en esa misma moneda (operación nativa en dólares).',
                'Motivo del asiento en pesos en las TRA mixtas: el asiento cierra al centavo. Los dólares de caja admiten seis decimales para que, al multiplicar por la cotización, den esos mismos pesos. El mayor en dólares, si se lista, se convierte después con la cotización grabada.',
                'Una sola cotización por moneda extranjera en caja, asiento y cheques. El formulario replica la tasa al cambiarla y deja la del asiento de solo lectura. Al grabar, el backend alinea de nuevo con la de la caja.',
                'Ejemplo 1 — TRA 78094 (22/12/2026, «Transf 30/10»). Mercado Pago entrega 1.335.000 pesos. BBVA 401058/7 recibe dólares. Cotización de la operación: 1.655. Cálculo: 1.335.000 ÷ 1.655 = 806,646525… → a 6 decimales 806,646526. Comprobación: 806,646526 × 1.655 = 1.335.000,00.',
                'Ejemplo 2 — TRA 8 (24/09/2026, transferencia Francés dólares → Francés pesos). 13.421,93 U$S × 1.505 = 20.200.004,65. Los dólares ya cierran con 2 decimales; se cargan en la cuenta en dólares. Tabla en §17.',
                'Ejemplo 3 — ING 77750 (24/09/2026). Entrada de 242 U$S a Francés C/C u$s, cotización 1.490. Todas las patas están en dólares: caja, asiento y tesmov quedan en 242 U$S. El equivalente en pesos es 242 × 1.490 = 360.580, y sirve para listar o convertir; el asiento nativo conserva los 242 dólares.',
                'Ejemplo 4 — ING 992 (21/09/2026, rendición fondo Lugano) e ING 77850 (16/10/2026, fondo Caballito). El efectivo entra positivo y el fondo sale negativo, con el mismo importe. El formulario del ingreso muestra el menos. Al grabar se conserva: +61.000 y −61.000; +306.700 y −306.700.',
            ],
            'tabla' => [
                'caption' => 'Dónde queda cada importe',
                'headers' => ['Capa', 'Moneda', 'Decimales'],
                'rows' => [
                    ['Caja (cuenta en pesos)', 'Pesos, importe de la cuenta', '2'],
                    ['Caja (cuenta en dólares)', 'Dólares de esa cuenta', 'hasta 6'],
                    ['Tesmov Anita', 'Moneda de la cuenta de caja', 'igual que caja'],
                    ['Asiento, operación toda en pesos', 'Pesos', '2 (centavo)'],
                    ['Asiento, TRA o I/E con pesos y dólares', 'Pesos (= dólares × cotización, redondeado al centavo)', '2'],
                    ['Asiento, operación nativa toda en dólares', 'Dólares', '2 en asiento; caja admite 6'],
                ],
            ],
            'items' => [
                'En una línea en pesos el importe ya está en pesos. La tasa que convierte es la de los dólares. En la TRA 78094 las líneas en pesos conservan 1.655 para trazabilidad; en la TRA 8 el asiento en pesos quedó con cotización 1. En los dos casos el asiento cierra en pesos al centavo.',
                'Cotización de dólares: la de la operación (la que tesorería usa ese día: venta, o compra si esa es la tasa acordada). Todas las líneas de dólares usan esa misma tasa.',
                'Para cargar una TRA mixta: calcular dólares = pesos ÷ cotización, redondear a 6 decimales, y verificar dólares × cotización = pesos al centavo.',
                'El asiento de una TRA mixta muestra pesos en Debe y Haber. La cotización de la operación queda grabada para trazabilidad; los importes del asiento ya están en pesos.',
                'Si Contable bloquea la edición de asientos nacidos en un subsistema, la cotización se corrige desde el I/E, junto con caja y tesmov. Así la operación queda con una sola tasa.',
            ],
            'tabla2' => [
                'caption' => 'Ejemplo 1 — TRA 78094: cómo se carga y cómo queda grabado',
                'headers' => ['Capa', 'Cuenta', 'Importe', 'Moneda', 'Cotiz.'],
                'rows' => [
                    ['Caja (recibe)', '401058/7 BBVA FRANCES C/C EN USD', '+806,646526', 'U$S', '1.655'],
                    ['Caja (entrega)', '00001003 MERCADOPAGO SALDO DISP', '−1.335.000,00', '$', '1.655'],
                    ['Asiento Debe', '111200016 BANCO FRANCES CTA.CTE.DOLARES', '1.335.000,00', '$', '1.655'],
                    ['Asiento Haber', '111200017 L-MERCADOLIBRE SALDO DISP', '1.335.000,00', '$', '1.655'],
                    ['Cuadre caja en pesos', '806,646526 × 1.655  vs  1.335.000', '1.335.000,00 = 1.335.000,00', '$', ''],
                ],
            ],
            'parrafos2' => [
                'Carga de la TRA 78094: en 401058/7 se escribe 806,646526 (dólares). En 00001003 se escribe −1.335.000 (pesos). El asiento de esa TRA queda ±1.335.000 pesos. Tesmov de la cuenta en dólares queda 806,646526.',
                'Carga del ING 77750: una sola cuenta de caja, 400002/8, +242 U$S, cotización 1.490. El asiento queda 242 U$S al Debe de BANCO FRANCES CTA.CTE.DOLARES y 242 U$S al Haber de FONDO COMUN FBA M.MARKET DOLAR.',
                'Carga del ING 992: Efectivo $ +61.000 y L-FONDO FIJO LUGANO −61.000. Carga del ING 77850: Efectivo $ +306.700 y L-FONDO FIJO CABALLITO −306.700.',
            ],
        ],
        [
            'titulo' => '9. Canje / reemplazo de cheques',
            'parrafos' => [
                'Tipo CANJE: anula un cheque existente y registra el reemplazo (otro cheque emitido o recibido, o una transferencia bancaria). En Anita se replica como movimiento de tesorería IEV (no como abreviatura CAN).',
                'Aviso de la solapa: «Anula un cheque existente y registra el reemplazo: otro cheque (emitido o recibido) o una transferencia. En transferencia elija solo la cuenta de banco; no hace falta número de cheque ni chequera.»',
            ],
            'items' => [
                '1) Escenario Canje / reemplazo → fuerza tipo CANJE; complete empresa en Datos principales.',
                '2) Solapa Cheques → Anulación / reemplazo. Sin empresa no se puede buscar el cheque a anular.',
                '3) Por cada fila: localizar el cheque a anular (de esa empresa).',
                '4) Elegir tipo de reemplazo e importes.',
                '5) El detalle del movimiento se puede precargar con lo canjeado.',
                '6) Guardar: anula el viejo, crea el reemplazo (cheque o línea de caja con observación de canje TRF).',
            ],
            'tabla' => [
                'caption' => 'Tipos de reemplazo',
                'headers' => ['Código', 'Qué pedir', 'Efecto'],
                'rows' => [
                    ['E — Emitido', 'Cuenta tesorería + chequera + Nro. nuevo + monto', 'Cheque propio nuevo; monto de canje con signo de propio (−).'],
                    ['R — Recibido', 'Banco + Nro. + monto', 'Cheque de tercero a cartera; monto +.'],
                    ['T — Transferencia', 'Solo cuenta banco + importe', 'Línea de caja (sin nro. cheque ni chequera).'],
                ],
            ],
            'parrafos2' => [
                'El eje del importe está en los renglones de canje (no en una grilla de caja “normal”). IMC no admite canje ni cheques emitidos. La cotización del cheque en moneda extranjera es la misma de la operación (§8).',
            ],
        ],
        [
            'titulo' => '10. Cobranza de tarjeta (liquidación DTC)',
            'parrafos' => [
                'Visible solo si en Configuración de I/E «Cobranza de tarjeta» está Visible (default de instalación: prendido en Ferli; en el resto Oculta hasta que Contaduría lo active).',
                'Idea: el bruto de cupones acredita la cuenta contable de la tarjeta; los gastos (comisiones, IVA, retenciones, etc.) van al comprobante DTC; la caja del movimiento queda por |bruto − gastos|. Si el neto es a favor → Cobranza (COB); si los gastos superan el bruto → Egreso (EGR) y el neto sale del banco. Tolerancia de cierre 0,05.',
                'Subtítulo del modal: «El bruto acredita la tarjeta. Los gastos van al DTC. El neto entra en la cuenta de caja; si los gastos superan el bruto, sale como egreso (EGR).»',
            ],
            'items' => [
                'Entrar por el escenario Cobranza de tarjeta (filtra tipo Cobranza, abre Comprobantes y el modal) o por el botón Liquidación de tarjeta en la solapa Comprobantes.',
                'Tarjeta: cuenta de caja marcada como tarjeta (F1/lupa; Enter valida que sea tarjeta).',
                'Cuenta de caja del neto: banco o caja del depósito o del débito — no puede ser la misma tarjeta.',
                'Bruto de cupones, emisor, CUIT (11 dígitos), condición IVA y fecha.',
                'Número del DTC: sale del numerador (letra A, PV 1) al grabar.',
                'Cargar conceptos de gasto del resumen (netos/exentos e impuestos; el IVA se calcula).',
                'Armar DTC: inserta la fila en comprobantes (liquidación de tarjeta), carga |neto| en cuentas de caja y elige COB o EGR según el signo del neto.',
                'Al grabar el I/E: caja = |neto|; asiento con gastos al Debe y Haber de cupones (bruto) en la cuenta contable de la tarjeta (si hay egreso, el banco completa el Haber); PDF de cobranza de tarjeta disponible.',
            ],
            'tabla' => [
                'caption' => 'Errores típicos tarjeta',
                'headers' => ['Síntoma', 'Qué revisar'],
                'rows' => [
                    ['Falta cuenta tarjeta / neto', 'Completar ambas; el neto no puede ser una cuenta tarjeta.'],
                    ['Sin bruto o sin gastos', 'Indicar bruto > 0 y al menos un concepto de gasto.'],
                    ['Gastos > bruto', 'Es válido: Armar DTC elige EGR y deja el |neto| en la cuenta de caja (débito al banco).'],
                    ['Tipo no es COB/EGR según neto', 'Neto a favor → Cobranza; gastos > bruto → Egreso de caja.'],
                    ['|Cupones − gastos| ≠ caja', 'Recalcular neto; tolerancia 0,05.'],
                    ['Tarjeta sin cuenta contable', 'Completar la cuenta contable en el maestro de la tarjeta.'],
                    ['Falta tipo compra DTC / conceptos', 'Alta en maestros de compras (tipo DTC y conceptos).'],
                    ['No veo el escenario', 'Configuración I/E → Cobranza de tarjeta = Visible.'],
                ],
            ],
            'parrafos2' => [
                'Con la opción Oculta no aparece el escenario en altas nuevas; un movimiento ya armado se puede seguir editando. Intentar grabar una liquidación nueva con el flag apagado corta con el mensaje de configuración.',
            ],
        ],
        [
            'titulo' => '11. Multicheque — idea de negocio',
            'parrafos' => [
                'Clearing de orden: las cobranzas/ingresos contra la cuenta Multicheque dejan un pendiente; el IMC carga cheques recibidos a cartera (Debe Valores a depositar) y cierra el Haber contra Multicheque. Conciliación por saldo (no matching renglón a renglón). El depósito bancario sigue el circuito normal de cheques.',
            ],
            'tabla' => [
                'caption' => 'Circuito',
                'headers' => ['Paso', 'Qué ocurre', 'Clearing'],
                'rows' => [
                    ['1. Cobranza / ingreso Multicheque', 'Imputa la cuenta clearing.', 'Pendiente a favor del clearing.'],
                    ['2. IMC', 'Solo cheques recibidos; Haber Multicheque = total; asiento Debe Valores a depositar / Haber Multicheque.', 'Baja el pendiente.'],
                    ['3. Depósito', 'Desde Cheques (cartera).', 'No mueve Multicheque.'],
                    ['4. Control', 'Saldo Multicheque.', 'Cerrar a cero (o residual acordado).'],
                ],
            ],
        ],
        [
            'titulo' => '12. Cómo cargar un IMC',
            'parrafos' => [
                'Requisito: Multicheque Visible + cuenta clearing (p. ej. código 341 en El Bierzo).',
            ],
            'items' => [
                'Nuevo → escenario Ingreso Multicheque (IMC).',
                'Empresa, fecha, detalle.',
                'Solapa Cheques: solo recibidos → quedan en cartera (CHT).',
                'Guardar: valida importe, fuerza Haber Multicheque y arma el asiento.',
                'No usar emitidos ni canje.',
            ],
        ],
        [
            'titulo' => '13. Saldo Multicheque',
            'parrafos' => [
                'Caja → Saldo Multicheque: empresa + fechas → Consultar. Une líneas de la cuenta de caja Multicheque y, si tiene contable, mayor sin duplicar I/E. Export Pdf/Excel/Csv.',
            ],
        ],
        [
            'titulo' => '14. Operación varia (OPV)',
            'parrafos' => [
                'Solo genera el asiento contable. No mueve cuentas de caja ni tesorería Anita, y no admite comprobantes. Arme Debe/Haber en la solapa del asiento.',
                'La card del escenario se prende en Configuración de ingresos y egresos (Visible/Oculta), igual que Multicheque o cobranza de tarjeta.',
            ],
            'items' => [
                'Sin líneas de caja con monto.',
                'Sin comprobantes IVA / DTC.',
                'Asiento con importe y balanceado (obligatorio).',
                'Equivalente operativo al OPV de tesorería Anita.',
            ],
        ],
        [
            'titulo' => '15. Comprobantes de IVA compras desde I/E',
            'parrafos' => [
                'Solapa Comprobantes: facturas de fondo fijo, gastos bancarios u otros IVA compras. También Liquidación de tarjeta (§10) y carga asistida por PDF/OCR cuando está habilitada.',
            ],
            'items' => [
                'La fecha IVA del comprobante se alinea a la fecha del movimiento I/E.',
                'Total de comprobantes ≤ pago de caja (tolerancia 0,05); no hace falta que igualen.',
                'Si hay diferencia sin asiento que la cubra, usar concepto de gasto.',
                'OPV no admite comprobantes.',
                'Al grabar: se crea el comprobante proveedor ligado al I/E y las líneas al Debe del asiento (DTC además acredita cupones al Haber).',
                'Anular o revertir el I/E borra esas facturas origen I/E (para no bloquear recargas por unicidad fiscal).',
                'Moneda y cotización del comprobante: las de la operación (§8).',
                'Controles del Libro IVA Digital al grabar (empresas con Borrador activo): no se pueden agregar ni quitar comprobantes de un mes ya marcado Presentado en ARCA; si el movimiento usa cuentas de IVA o percepción sin cargar los datos del comprobante en la solapa Comprobantes sale Error V06; si un gasto configurado como «lleva IVA» se carga sin IVA (o con otra alícuota) sale Alerta V09; si el banco y concepto tuvieron IVA en meses anteriores y este movimiento no, sale Alerta V11.',
            ],
        ],
        [
            'titulo' => '16. Copiar, anular y revertir',
            'tabla' => [
                'caption' => 'Acciones sobre un movimiento grabado',
                'headers' => ['Acción', 'Qué hace', 'Cuidado'],
                'rows' => [
                    ['Copiar', 'Modal de fecha → nuevo movimiento similar.', 'Revisar cheques/cuentas antes de guardar el nuevo.'],
                    ['Anular físicamente', 'Borra en ERP y Anita (asiento, tesmov, cheques, transferencias de canje restauradas, FAC IVA origen I/E). Si hay solicitud de pago, vuelve a AUTORIZADA.', 'Permiso anular. No si ya está revertido o es el compensatorio. Período de caja abierto.'],
                    ['Revertir', 'Crea movimiento compensatorio en la fecha indicada (montos invertidos, detalle ANULA…), asiento reverso, marca el original. Elimina FAC IVA del I/E. Puede reabrir solicitud de pago.', 'Si la fecha cae en período cerrado, no graba. Si hay OP de proveedores, sigue el circuito de anulación de ese módulo.'],
                ],
            ],
            'items' => [
                'Solo lectura: movimiento compensatorio, ya revertido, generado por Pago a proveedores, o sin permiso de actualizar («un movimiento ya ingresado no se modifica; si quedó mal, revertirlo y volver a cargarlo»).',
                'Anulación/reversión pueden demorar (ERP + Anita): espere el overlay.',
            ],
        ],
        [
            'titulo' => '17. Asiento contable y Anita',
            'parrafos' => [
                'Al guardar se genera o actualiza el asiento según el tipo. Previsualice en la solapa Asiento. La sincronización Anita usa el bridge de tesorería del I/E (no hay módulo Anita aparte para IMC o DTC).',
                'La cotización del asiento copia la de la caja. En una operación con monedas mezcladas el asiento queda en pesos (§8). En una operación nativa en dólares el asiento queda en dólares, con la misma cotización de la caja.',
                'Corregir la cotización se hace en el I/E, para que caja, asiento y tesmov queden con la misma tasa. Si la instalación bloquea la edición de asientos nacidos en un subsistema, Contable muestra el asiento en consulta.',
            ],
            'tabla' => [
                'caption' => 'Efectos por escenario',
                'headers' => ['Escenario', 'Caja', 'Asiento / Anita'],
                'rows' => [
                    ['General / COB / OPP', 'Líneas en la moneda de cada cuenta; ING con signo de línea', 'Asiento en pesos si hay mezcla; nativo en dólares si todo es U$S. Tesmov cuando aplica'],
                    ['TRA pesos ↔ pesos', '+/− mismo importe', 'Asiento en pesos = total caja'],
                    ['TRA dólares ↔ pesos', 'Dólares en la cuenta U$S (hasta 6 decimales); pesos en la cuenta $', 'Asiento en pesos = dólares × cotización. Tesmov: dólares y pesos, cada uno en su cuenta'],
                    ['TRA u I/E nativo U$S', 'Dólares en las cuentas U$S', 'Asiento en dólares, misma cotización'],
                    ['Canje', 'Reemplazo cheque o TRF', 'Anita como IEV; anula cheque viejo'],
                    ['DTC tarjeta', 'Solo neto', 'Gastos Debe + cupones Haber en cuenta de la tarjeta'],
                    ['IMC', 'Haber Multicheque auto', 'Debe Valores a depositar / Haber Multicheque; CHT cartera'],
                    ['OPV', 'Sin caja', 'Solo asiento; sin Anita tesorería'],
                ],
            ],
            'tabla2' => [
                'caption' => 'Ejemplo 2 — TRA 8 (24/09/2026): dólares a pesos, asiento en pesos',
                'headers' => ['Capa', 'Cuenta', 'Importe', 'Moneda', 'Cotiz.'],
                'rows' => [
                    ['Caja (recibe)', '400002/8 FRANCES C/C u$s', '+13.421,93', 'U$S', '1.505'],
                    ['Caja (entrega)', '000651/9 FRANCES DEL RIO DE LA PLATA SA', '−20.200.004,65', '$', '1'],
                    ['Asiento Debe', '111200016 BANCO FRANCES CTA.CTE.DOLARES', '20.200.004,65', '$', '1'],
                    ['Asiento Haber', '111200001 BANCO FRANCES C/C $', '20.200.004,65', '$', '1'],
                    ['Cuadre', '13.421,93 × 1.505', '20.200.004,65', '$', ''],
                ],
            ],
        ],
        [
            'titulo' => '18. Configuración (Visible / Oculta)',
            'parrafos' => [
                'Configuración → por módulo → Caja → Configuración de ingresos y egresos. Permisos editar/actualizar-configuracion-ingresoegreso.',
            ],
            'tabla' => [
                'caption' => 'Parámetros',
                'headers' => ['Parámetro', 'Efecto'],
                'rows' => [
                    ['Cobranza de tarjeta', 'Visible/Oculta del escenario DTC.'],
                    ['Ingreso Multicheque', 'Visible/Oculta del escenario IMC.'],
                    ['Cuenta Multicheque', 'Clearing (consulta por código). Obligatoria si Multicheque está Visible.'],
                    ['Operación varia', 'Visible/Oculta del escenario OPV (solo asiento, sin caja).'],
                ],
            ],
            'items' => [
                'Flags por instalación (parametro_sistema), no por empresa del maestro.',
                'Cualquier entorno puede activarlos sin redeploy.',
            ],
        ],
        [
            'titulo' => '19. Permisos útiles',
            'tabla' => [
                'caption' => 'Permisos',
                'headers' => ['Permiso', 'Para qué'],
                'rows' => [
                    ['listar / crear / editar / actualizar / eliminar ingresos-egresos-caja', 'CRUD.'],
                    ['anular / revertir-ingresos-egresos-caja', 'Anulación física y reversión.'],
                    ['editar / actualizar-configuracion-ingresoegreso', 'Flags y cuenta Multicheque.'],
                    ['listar-saldo-multicheque', 'Consulta y export del clearing.'],
                ],
            ],
        ],
        [
            'titulo' => '20. Errores frecuentes',
            'tabla' => [
                'caption' => 'Problema → qué revisar',
                'headers' => ['Síntoma', 'Qué revisar'],
                'rows' => [
                    ['No veo Multicheque / tarjeta', 'Configuración I/E → Visible (+ cuenta en Multicheque).'],
                    ['TRA no cierra', 'Signos +/−; cuadre en pesos (dólares × cotización); asiento = ese total.'],
                    ['Cuenta U$S con 1.335.000', 'Ese número son pesos. En 401058/7 van 806,646526 U$S a 1.655 (TRA 78094).'],
                    ['TRA 8: “no coinciden 13.421,93 y 20.200.004,65”', 'Son monedas distintas. 13.421,93 × 1.505 = 20.200.004,65.'],
                    ['Dólares × cotización no da los pesos', 'Usar 6 decimales en la cuenta U$S. 1.335.000 ÷ 1.655 → 806,646526.'],
                    ['Dos cotizaciones en la misma operación', 'Dejar una sola tasa por moneda. El formulario la replica; el asiento queda de solo lectura.'],
                    ['Asiento en dólares y caja convertida (o al revés)', 'Nativo U$S: asiento en dólares. Mezcla con pesos: asiento en pesos. Ver §8, ING 77750 vs TRA 78094.'],
                    ['ING de fondo muestra el fondo en positivo', 'El fondo entrega: cargar −61.000 (ING 992) o −306.700 (ING 77850).'],
                    ['Canje sin empresa', 'Elegir empresa en Datos principales antes de buscar el cheque.'],
                    ['Canje incompleto', 'Cheque a anular + reemplazo (nro/importe o cuenta TRF).'],
                    ['DTC: neto en cuenta tarjeta', 'El neto va a banco/caja, no a la tarjeta.'],
                    ['DTC: cupones − gastos ≠ caja', 'Recalcular; tol. 0,05.'],
                    ['IMC con emitidos/canje', 'Solo cheques recibidos.'],
                    ['OPV con caja o comprobantes', 'Sacarlos; armar solo el asiento.'],
                    ['Asiento no coincide con caja', 'Retenciones/DTC/SP pueden hacer asiento > caja; si no aplica, corregir líneas.'],
                    ['No puedo editar', 'Puede ser OP de proveedores, ya revertido o compensatorio → revertir/anular desde el circuito correcto.'],
                    ['No puedo cambiar la cotización del asiento desde Contable', 'Corregir el I/E. Caja, asiento y tesmov quedan con la misma tasa.'],
                    ['Período cerrado al revertir', 'Elegir fecha de impacto en período abierto.'],
                    ['Enter envía el form', 'No debería (avance de campo). Avisar a sistemas.'],
                ],
            ],
        ],
        [
            'titulo' => '21. Relación con otros manuales',
            'items' => [
                'Caja — Flash / posición / máquinas: circuito de sala; I/E es la carga manual de tesorería.',
                'Cheques: depósito, caución y rechazo de CHT (IMC) y de canjes.',
                'Cuentas a pagar / Propuesta de pagos: OPP/OPA y lotes; I/E generado desde ahí es solo lectura.',
                'Conciliación bancaria: extracto vs mayor; Multicheque es clearing de orden, no el extracto.',
                'Contable: el asiento del I/E nace en tesorería. Cotización y moneda se alinean desde esta pantalla (§8 y §17).',
            ],
        ],
    ],
];
