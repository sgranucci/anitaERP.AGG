<?php

namespace App\Support\Configuracion;

use App\Models\Caja\Cuentacaja;
use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Parametro_Sistema;
use App\Models\Contable\Cuentacontable;
use App\Models\Ventas\Condicionventa;
use App\Models\Ventas\Puntoventa;
use App\Support\Ventas\ArcaFceDatosAdicionalesSupport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Parámetros editables de Configuración general.
 * Lee BD y, si no hay fila, el config()/env vigente.
 */
final class ParametroSistemaSupport
{
    public const CLAVE_LIMITE_FCE = 'limite_fce';

    public const CLAVE_TOPE_CONSUMIDOR_FINAL = 'tope_consumidor_final';

    public const CLAVE_FCE_CUENTACAJA_ID = 'fce_cuentacaja_id';

    public const CLAVE_ARTICULO_APROBACION_ALTA = 'articulo_aprobacion_alta';

    /**
     * Alta de artículo: copiar datos del último alta del usuario (peso, unidades, etc.).
     * Default: apagado en Interforming; encendido en el resto.
     */
    public const CLAVE_ARTICULO_ALTA_PRECARGA_ULTIMO = 'articulo_alta_precarga_ultimo';

    public const CLAVE_SUSCRIPCION_COMPROBANTE_DIA_ESCALAMIENTO = 'suscripcion_comprobante_dia_escalamiento';

    public const CLAVE_OC_SOLICITANTE_EDITABLE = 'oc_solicitante_editable';

    /** Pedir partida presupuesto + CAPEX en líneas de OC y requisición. */
    public const CLAVE_OC_PEDIR_PARTIDA_CAPEX = 'oc_pedir_partida_capex';

    public const CLAVE_RECEPCION_NO_PRECARGAR_CANTIDAD = 'recepcion_no_precargar_cantidad';

    public const CLAVE_NDR_CHEQUE_CONCEPTO_IVACOMPRA_ID = 'ndr_cheque_concepto_ivacompra_id';

    public const CLAVE_NDR_CHEQUE_PUNTOVENTA_ID = 'ndr_cheque_puntoventa_id';

    /** Condición de venta de la NDR por cheque rechazado (default CONTADO). */
    public const CLAVE_NDR_CHEQUE_CONDICIONVENTA_ID = 'ndr_cheque_condicionventa_id';

    public const CLAVE_NCP_PRONTO_PAGO_CUENTACONTABLE_ID = 'ncp_pronto_pago_cuentacontable_id';

    /** Cuenta contable que se propone al dar de alta un proveedor (Ferli). */
    public const CLAVE_PROVEEDOR_ALTA_CUENTACONTABLE_ID = 'proveedor_alta_cuentacontable_id';

    /** Pedido de ventas: imprimir IVA y percepciones de IIBB además de exento y descuentos. */
    public const CLAVE_PEDIDO_IMPRIME_IVA_IIBB = 'pedido_imprime_iva_iibb';

    /** El Bierzo: SKU del artículo de flete al facturar un pedido (default 903). */
    public const CLAVE_VENTAS_ARTICULO_FLETE_SKU = 'ventas_articulo_flete_sku';

    /** El Bierzo: % de los kilos de la línea que la pesada puede diferir sin avisar (default 12; a-pedido.c usaba 10). */
    public const CLAVE_PEDIDO_PESADA_TOLERANCIA_PCT = 'pedido_pesada_tolerancia_pct';

    /** Exigir motivo de devolución en NC de mostrador y depósito según tabla de motivos. */
    public const CLAVE_NC_MOTIVO_DEVOLUCION_FABRICA = 'nc_motivo_devolucion_fabrica';
    public const CLAVE_SIRCIP_ALICUOTA_NO_INSCRIPTO = 'sircip_alicuota_no_inscripto';
    public const CLAVE_SIRCIP_SOBRETASA_FALTA_ALTA = 'sircip_sobretasa_falta_alta';
    public const CLAVE_SIRCIP_LEYENDA_PERCEPCION = 'sircip_leyenda_percepcion';
    public const CLAVE_SIRCIP_LEYENDA_FALTA_ALTA = 'sircip_leyenda_falta_alta';
    public const CLAVE_SIRCIP_LEYENDA_NO_INSCRIPTO = 'sircip_leyenda_no_inscripto';
    public const CLAVE_SIRCIP_BASE_INCLUYE_EXENTO = 'sircip_base_incluye_exento';
    public const CLAVE_SIRCIP_DDJJ_NC_NEGATIVA = 'sircip_ddjj_nc_negativa';

    /**
     * Casilla que sí se lee. Reply-To y leyenda de los mails de orden de pago
     * y orden de compra. AnitaERP@ no recibe esas consultas.
     */
    public const CLAVE_MAIL_CONSULTA_PROVEEDOR = 'mail_consulta_proveedor';

    /** Hora (HH:MM) de la presentación automática de CAEA. */
    public const CLAVE_CAEA_PRESENTACION_HORA = 'caea_presentacion_hora';

    /** Destinatarios del resultado de cada presentación CAEA, separados por coma. */
    public const CLAVE_CAEA_PRESENTACION_MAILS = 'caea_presentacion_mails';

    /**
     * Días que la fecha impresa de la factura puede adelantarse a la de contabilización.
     */
    public const CLAVE_COMPROBANTE_FECHA_TOLERANCIA_DIAS = 'comprobante_fecha_tolerancia_dias';

    /**
     * Comprobante de proveedor: severidad si el proveedor está suspendido (bloquear | avisar).
     */
    public const CLAVE_COMPROBANTE_PROVEEDOR_SUSPENDIDO_SEVERIDAD = 'comprobante_proveedor_suspendido_severidad';

    /**
     * Pago: consultar ARCA → mapear actividad → retención ganancias.
     * Apagado = régimen del ABM del proveedor (comportamiento histórico).
     * Tipificaciones (p. ej. Factura A con leyenda) valen igual con el flag apagado.
     * El mapeo actividad→código se carga por instalación (Ferli, Crown, AGG…).
     */
    public const CLAVE_RETENCION_GANANCIAS_MAPEO_ACTIVIDAD_ARCA = 'retencion_ganancias_mapeo_actividad_arca';

    /** Diferencia de cierre de caja Crown que pasa el caso a auditoría. */
    public const CLAVE_TESORERIA_CROWN_TOLERANCIA_AUDITORIA = 'tesoreria_crown_tolerancia_auditoria';

    /** Empresa de sueldos que la bóveda Crown usa para resolver el legajo. */
    public const CLAVE_TESORERIA_CROWN_EMPRESA_ID = 'tesoreria_crown_empresa_id';

    /** Destinatarios del resumen diario de avisos de auditoría de tesorería Crown. */
    public const CLAVE_TESORERIA_CROWN_AVISOS_MAILS = 'tesoreria_crown_avisos_mails';

    /** Hora (HH:MM) de la corrida nocturna de avisos y del mail diario. */
    public const CLAVE_TESORERIA_CROWN_AVISOS_HORA = 'tesoreria_crown_avisos_hora';

    /** Cierres con diferencia del mismo cajero que disparan el aviso de fallos repetidos. */
    public const CLAVE_TESORERIA_CROWN_AVISOS_FALLOS_CANTIDAD = 'tesoreria_crown_avisos_fallos_cantidad';

    /** Ventana en días para contar los fallos repetidos. */
    public const CLAVE_TESORERIA_CROWN_AVISOS_FALLOS_DIAS = 'tesoreria_crown_avisos_fallos_dias';

    /** Diferencia mínima de un cierre para contarlo como fallo. */
    public const CLAVE_TESORERIA_CROWN_AVISOS_FALLO_MINIMO = 'tesoreria_crown_avisos_fallo_minimo';

    /** Días que una jornada puede seguir abierta antes de avisar. */
    public const CLAVE_TESORERIA_CROWN_AVISOS_JORNADA_ABIERTA_DIAS = 'tesoreria_crown_avisos_jornada_abierta_dias';

    /** Aside: mostrar el número de opciones colgadas en cada carpeta de menú. */
    public const CLAVE_MENU_ASIDE_CONTEO_HIJOS = 'menu_aside_conteo_hijos';

    /**
     * Modo default del workspace de conciliación bancaria (Contaduría / Tesorería).
     * Cada empresa puede sobreescribirlo en la pantalla manual.
     */
    public const CLAVE_CONCILIACION_BANCARIA_MODO_DEFAULT = 'conciliacion_bancaria_modo_default';

    /** Si gastronomía/hotel facturan en esta misma base ERP (Cierre X / p-cierrefact). */
    private const CACHE_KEY = 'parametro_sistema.mapa';

    /**
     * @return array<string, array{grupo: string, etiqueta: string, ayuda: string, tipo: string, orden: int, opciones?: array<string, string>}>
     */
    public static function definiciones(): array
    {
        $defs = array_merge(
            \App\Support\ConsultaInteligente\ConsultaInteligenteAlertaSupport::definicionesParametro(),
            [
            self::CLAVE_MENU_ASIDE_CONTEO_HIJOS => [
                'grupo' => 'Interfaz',
                'etiqueta' => 'Menú: cantidad de opciones en submenús',
                'ayuda' => 'Si está activo, cada carpeta del menú lateral muestra un número con cuántas opciones cuelgan. Cada usuario puede prenderlo o apagarlo para sí con el botón # del panel de usuario. Por defecto: encendido en Crown, apagado en el resto.',
                'tipo' => 'boolean',
                'orden' => 5,
            ],
            self::CLAVE_CONCILIACION_BANCARIA_MODO_DEFAULT => [
                'grupo' => 'Contable',
                'etiqueta' => 'Conciliación bancaria: modo de trabajo',
                'ayuda' => 'Default de la instalación. Contaduría = cierre mensual y carátula; Tesorería = día a día y traer del banco. Cada empresa puede cambiarlo en Conciliación manual. AGG arranca en Contaduría; el resto en Tesorería.',
                'tipo' => 'select',
                'orden' => 80,
                'opciones' => \App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaModoSupport::opciones(),
            ],
            self::CLAVE_LIMITE_FCE => [
                'grupo' => 'Facturación ARCA',
                'etiqueta' => 'Tope FCE MiPyME',
                'ayuda' => 'Si el cliente es receptor de Factura de Crédito (FCE) y el total del comprobante alcanza este importe, se emite FCE (códigos AFIP 201 / 206).',
                'tipo' => 'decimal',
                'orden' => 10,
            ],
            self::CLAVE_TOPE_CONSUMIDOR_FINAL => [
                'grupo' => 'Facturación ARCA',
                'etiqueta' => 'Tope consumidor final',
                'ayuda' => 'Umbral RG 5700/2025: a partir de este monto hay que identificar al comprador (DNI/CUIT) en Factura B, POS y Libro IVA Digital.',
                'tipo' => 'decimal',
                'orden' => 20,
            ],
            self::CLAVE_FCE_CUENTACAJA_ID => [
                'grupo' => 'Facturación ARCA',
                'etiqueta' => 'Cuenta de caja FCE (CBU emisor)',
                'ayuda' => 'Cuenta cuyo CBU se envía a ARCA en FCE (dato adicional 21). Si queda vacía, cada empresa usa su cuenta en pesos de Banco Macro Gerli. F1 o lupa abren la consulta.',
                'tipo' => 'cuentacaja',
                'orden' => 30,
            ],
            self::CLAVE_CAEA_PRESENTACION_HORA => [
                'grupo' => 'Facturación ARCA',
                'etiqueta' => 'Hora de la presentación CAEA',
                'ayuda' => 'A esta hora se presenta la quincena cuyo día hábil es hoy, y también las de este mes y el anterior que quedaron sin presentar. El día hábil es el primer lunes a viernes, que no sea feriado, después del 15 o del último día del mes.',
                'tipo' => 'hora',
                'orden' => 32,
            ],
            self::CLAVE_CAEA_PRESENTACION_MAILS => [
                'grupo' => 'Facturación ARCA',
                'etiqueta' => 'Mails del resultado CAEA',
                'ayuda' => 'Reciben el resultado de cada presentación, la automática y la del botón. Uno por línea o separados por coma. Vacío: solo se avisa a quien apretó el botón.',
                'tipo' => 'emails',
                'orden' => 33,
            ],
            self::CLAVE_ARTICULO_APROBACION_ALTA => [
                'grupo' => 'Aprobaciones / Stock',
                'etiqueta' => 'Circuito de aprobación al alta de artículos',
                'ayuda' => 'Si está activo, el alta nace PENDIENTE y sigue el árbol tipo Artículos (router por uso). Si está apagado, nace ACTIVO como siempre. Los usos se configuran en Stock → Uso de artículos (auto / arbol / default).',
                'tipo' => 'boolean',
                'orden' => 40,
            ],
            self::CLAVE_ARTICULO_ALTA_PRECARGA_ULTIMO => [
                'grupo' => 'Aprobaciones / Stock',
                'etiqueta' => 'Alta de artículo: recordar la última alta',
                'ayuda' => 'Activo: el alta copia peso, unidades y el resto de datos del último artículo que dio de alta el usuario (SKU, descripción y detalle quedan en blanco). Inactivo: el formulario arranca vacío. Default: apagado en Interforming; el resto de instalaciones arranca encendido.',
                'tipo' => 'boolean',
                'orden' => 41,
            ],
            self::CLAVE_SUSCRIPCION_COMPROBANTE_DIA_ESCALAMIENTO => [
                'grupo' => 'Compras / Suscripciones',
                'etiqueta' => 'Escalamiento factura de portal',
                'ayuda' => 'Día del mes del período en que, si sigue faltando el PDF del portal, se avisa a gerencia (destinatarios en Configuración → Modulo aviso). Default: último día (cierre de tarjeta).',
                'tipo' => 'select',
                'orden' => 50,
                'opciones' => self::opcionesDiaEscalamientoSuscripcion(),
            ],
            self::CLAVE_OC_PEDIR_PARTIDA_CAPEX => [
                'grupo' => 'Compras',
                'etiqueta' => 'Pedir partida de presupuesto y CAPEX',
                'ayuda' => 'Si está activo, en orden de compra y requisición se muestran y validan partida de presupuesto y CAPEX en cada línea. Default: solo AGG activo; el resto de instalaciones arranca apagado.',
                'tipo' => 'boolean',
                'orden' => 55,
            ],
            self::CLAVE_MAIL_CONSULTA_PROVEEDOR => [
                'grupo' => 'Compras',
                'etiqueta' => 'Correo de consultas del proveedor',
                'ayuda' => 'Casilla que sí se lee. Aparece en el mail de la orden de pago y de la orden de compra, y es adonde llega si el proveedor responde. La casilla AnitaERP no atiende esas consultas. Vacío: el mail avisa que no recibe respuestas, pero la respuesta sigue cayendo en AnitaERP.',
                'tipo' => 'email',
                'orden' => 56,
            ],
            self::CLAVE_COMPROBANTE_FECHA_TOLERANCIA_DIAS => [
                'grupo' => 'Compras',
                'etiqueta' => 'Días de tolerancia de la fecha de factura',
                'ayuda' => 'La fecha impresa puede adelantarse estos días a la de contabilización. Permite cargar el 30/10 una factura con fecha 1/11, contabilizándola el 30/10. 0 no admite adelanto. La contabilización sigue sin poder pasar de hoy.',
                'tipo' => 'entero',
                'orden' => 57,
            ],
            self::CLAVE_COMPROBANTE_PROVEEDOR_SUSPENDIDO_SEVERIDAD => [
                'grupo' => 'Compras',
                'etiqueta' => 'Proveedor suspendido en comprobante',
                'ayuda' => 'Si el proveedor está suspendido (p. ej. por ARCA/APOC): Bloquear impide cargar y contabilizar; Avisar permite cargar y solo notifica en pantalla y al grabar. Default: bloquear; en Ferli arranca en avisar.',
                'tipo' => 'select',
                'orden' => 58,
                'opciones' => \App\Support\Compras\ProveedorSuspendidoOperacionSupport::opcionesSeveridad(),
            ],
            self::CLAVE_RETENCION_GANANCIAS_MAPEO_ACTIVIDAD_ARCA => [
                'grupo' => 'Compras',
                'etiqueta' => 'Retención ganancias: mapear actividad ARCA',
                'ayuda' => 'El pago usa siempre Retiene / No retiene y el código del ABM. Este flag ya no cambia el código del pago. Sigue haciendo falta prendido para grabar la carga masiva desde ARCA. El reporte de control de ganancias usa el mapeo igual. Tipificaciones (Factura A con leyenda, monotributo) aplican en el pago.',
                'tipo' => 'boolean',
                'orden' => 59,
            ],
            self::CLAVE_RECEPCION_NO_PRECARGAR_CANTIDAD => [
                'grupo' => 'Recepción de proveedor',
                'etiqueta' => 'No precargar cantidad recibida',
                'ayuda' => 'Activo: al traer la orden de compra, la cantidad recibida arranca en blanco y hay que cargarla. Inactivo: se completa con el pendiente de la orden. En El Bierzo la pantalla tiene además un tilde sobre la grilla para precargar el pendiente en una recepción puntual.',
                'tipo' => 'boolean',
                'orden' => 70,
            ],
            self::CLAVE_NDR_CHEQUE_CONCEPTO_IVACOMPRA_ID => [
                'grupo' => 'Caja / Cheques',
                'etiqueta' => 'Concepto del débito por cheque rechazado',
                'ayuda' => 'Concepto de IVA compra del débito interno al proveedor cuando se rechaza un cheque entregado. Tiene que ser uno que no retenga ganancias ni ingresos brutos. F1 o la lupa abren la consulta.',
                'tipo' => 'concepto_ivacompra',
                'orden' => 80,
            ],
            self::CLAVE_NDR_CHEQUE_PUNTOVENTA_ID => [
                'grupo' => 'Caja / Cheques',
                'etiqueta' => 'Sucursal de la NDR por cheque rechazado',
                'ayuda' => 'Punto de venta de esta instalación. En Ferli queda fijo para todas las empresas (sucursal 03333) y el rechazo no lo cambia. En las demás, si el .env tiene un solo punto de venta se propone ese id; si hay uno distinto por empresa, queda vacío y sigue el mapa CHEQUE_ND_PUNTOVENTA_POR_EMPRESA.',
                'tipo' => 'puntoventa',
                'orden' => 85,
            ],
            self::CLAVE_NDR_CHEQUE_CONDICIONVENTA_ID => [
                'grupo' => 'Caja / Cheques',
                'etiqueta' => 'Condición de venta de la NDR por cheque rechazado',
                'ayuda' => 'La nota de débito por rechazo se reemplaza de contado. Acá se fija la condición (default CONTADO). Al emitir se puede cambiar en el modal, partiendo de este valor; no usa la del cliente.',
                'tipo' => 'select',
                'orden' => 87,
                'opciones' => self::opcionesCondicionventaNdrCheque(),
            ],
            self::CLAVE_NCP_PRONTO_PAGO_CUENTACONTABLE_ID => [
                'grupo' => 'Caja / Cobranzas',
                'etiqueta' => 'Cuenta del neto — NC por pronto pago',
                'ayuda' => 'Cuenta imputable del neto de la nota de crédito que se emite al descontar en cobranza (NCP). El IVA sigue en la cuenta de IVA débito. En las otras empresas se usa el mismo código. F1 o la lupa abren la consulta.',
                'tipo' => 'cuentacontable',
                'orden' => 90,
            ],
            self::CLAVE_SIRCIP_ALICUOTA_NO_INSCRIPTO => [
                'grupo' => 'Ingresos Brutos / SIRCIP',
                'etiqueta' => 'SIRCIP: alícuota al cliente no inscripto (%)',
                'ayuda' => 'Se aplica al cliente que no figura en el padrón SIRCIP cuando la entrega es en una jurisdicción adherida (Regla 3 de la guía operativa: 2 %).',
                'tipo' => 'decimal',
                'orden' => 100,
            ],
            self::CLAVE_SIRCIP_SOBRETASA_FALTA_ALTA => [
                'grupo' => 'Ingresos Brutos / SIRCIP',
                'etiqueta' => 'SIRCIP: sobretasa por falta de alta (%)',
                'ayuda' => 'Se suma a la alícuota del padrón cuando el cliente está adherido pero sin alta en la jurisdicción de entrega (Regla 2 de la guía operativa: 1 %).',
                'tipo' => 'decimal',
                'orden' => 101,
            ],
            self::CLAVE_SIRCIP_LEYENDA_PERCEPCION => [
                'grupo' => 'Ingresos Brutos / SIRCIP',
                'etiqueta' => 'SIRCIP: leyenda de la percepción',
                'ayuda' => 'Texto del concepto en la factura cuando se percibe la alícuota del padrón.',
                'tipo' => 'texto',
                'orden' => 102,
            ],
            self::CLAVE_SIRCIP_LEYENDA_FALTA_ALTA => [
                'grupo' => 'Ingresos Brutos / SIRCIP',
                'etiqueta' => 'SIRCIP: leyenda de la sobretasa por falta de alta',
                'ayuda' => 'Texto del concepto de la sobretasa. {jurisdiccion} se reemplaza por el nombre de la provincia.',
                'tipo' => 'texto',
                'orden' => 103,
            ],
            self::CLAVE_SIRCIP_LEYENDA_NO_INSCRIPTO => [
                'grupo' => 'Ingresos Brutos / SIRCIP',
                'etiqueta' => 'SIRCIP: leyenda del cliente no inscripto',
                'ayuda' => 'Texto del concepto cuando el cliente no está en el padrón. {jurisdiccion} se reemplaza por el nombre de la provincia.',
                'tipo' => 'texto',
                'orden' => 104,
            ],
            self::CLAVE_SIRCIP_BASE_INCLUYE_EXENTO => [
                'grupo' => 'Ingresos Brutos / SIRCIP',
                'etiqueta' => 'SIRCIP: la base incluye los renglones exentos',
                'ayuda' => 'Apagado: la base es el neto gravado (igual que las demás percepciones de IIBB). Encendido: suma también el neto exento. Los artículos marcados como bien de uso quedan afuera en los dos casos.',
                'tipo' => 'boolean',
                'orden' => 105,
            ],
            self::CLAVE_SIRCIP_DDJJ_NC_NEGATIVA => [
                'grupo' => 'Ingresos Brutos / SIRCIP',
                'etiqueta' => 'SIRCIP DDJJ: montos de la nota de crédito en negativo',
                'ayuda' => 'La guía dice que el monto sujeto y el percibido van en negativo, pero su ejemplo los muestra positivos. Encendido: negativos (texto de la guía). Apagado: positivos (ejemplo). Confirmar con la Comisión Arbitral antes del primer vencimiento.',
                'tipo' => 'boolean',
                'orden' => 106,
            ],
        ]
        );

        if (EntornoEmpresaSupport::esInterforming()) {
            $defs[self::CLAVE_PEDIDO_IMPRIME_IVA_IIBB] = [
                'grupo' => 'Ventas',
                'etiqueta' => 'Pedido: imprimir IVA y percepciones de IIBB',
                'ayuda' => 'Apagado: el pedido imprime el total sin descuento, el descuento y el total sin IVA. Encendido: suma el IVA y las percepciones de ingresos brutos, como la opción -t de Anita.',
                'tipo' => 'boolean',
                'orden' => 45,
            ];
        }

        $defs[self::CLAVE_NC_MOTIVO_DEVOLUCION_FABRICA] = [
            'grupo' => 'Ventas',
            'etiqueta' => 'NC: motivo de devolución y depósitos',
            'ayuda' => 'Si está activo, en la nota de crédito de mostrador se exige un motivo de devolución. El reingreso usa el depósito del formulario salvo que el motivo fije uno. Apagado: comportamiento anterior sin motivo.',
            'tipo' => 'boolean',
            'orden' => 50,
        ];

        if (EntornoEmpresaSupport::esElBierzo()) {
            $defs[self::CLAVE_VENTAS_ARTICULO_FLETE_SKU] = [
                'grupo' => 'Ventas',
                'etiqueta' => 'Artículo de flete al facturar pedido',
                'ayuda' => 'SKU del artículo que se agrega con el botón «Agregar flete» en el modal de facturación del pedido. Se multiplica por el precio de lista del cliente. Default: 903 (Flete). Vacío desactiva el botón.',
                'tipo' => 'texto',
                'orden' => 40,
            ];
            $defs[self::CLAVE_PEDIDO_PESADA_TOLERANCIA_PCT] = [
                'grupo' => 'Ventas',
                'etiqueta' => 'Pedido: tolerancia de pesada (%)',
                'ayuda' => 'Al cargar la pesada, avisa si la diferencia supera este porcentaje de los kilos de la línea. Ejemplo con 12 %: una línea de 44 kg admite hasta 5,28 kg de diferencia. Mientras no se cargue, 12 % (Anita usaba 10 %). Con 0 avisa ante cualquier diferencia.',
                'tipo' => 'decimal',
                'orden' => 42,
            ];
            $defs[self::CLAVE_OC_SOLICITANTE_EDITABLE] = [
                'grupo' => 'Compras',
                'etiqueta' => 'Solicitante editable en orden de compra',
                'ayuda' => 'Si está activo, al cargar una OC el solicitante se elige con la consulta de usuarios. Arranca con quien carga la orden, o con el último solicitante que esa persona eligió. Si está inactivo, el solicitante es quien carga y no se puede cambiar.',
                'tipo' => 'boolean',
                'orden' => 60,
            ];
        }

        if (EntornoEmpresaSupport::esCrown()) {
            $defs[self::CLAVE_TESORERIA_CROWN_EMPRESA_ID] = [
                'grupo' => 'Tesorería Crown',
                'etiqueta' => 'Empresa de legajos',
                'ayuda' => 'Empresa de sueldos con la que la bóveda resuelve el legajo (fallo de bóveda y a cuenta de terceros). Arranca en la empresa 1.',
                'tipo' => 'empresa',
                'orden' => 5,
            ];
            $defs[self::CLAVE_TESORERIA_CROWN_TOLERANCIA_AUDITORIA] = [
                'grupo' => 'Tesorería Crown',
                'etiqueta' => 'Tolerancia de auditoría',
                'ayuda' => 'Si el valor absoluto de la diferencia del cierre de caja supera este importe, el cierre pasa a auditoría. Mientras no se cargue, se usan 50.000.',
                'tipo' => 'decimal',
                'orden' => 10,
            ];
            $defs[self::CLAVE_TESORERIA_CROWN_AVISOS_MAILS] = [
                'grupo' => 'Tesorería Crown',
                'etiqueta' => 'Mails del resumen de avisos',
                'ayuda' => 'Reciben cada mañana el resumen de avisos de auditoría abiertos (nuevos del día y pendientes). Uno por línea o separados por coma. Vacío: no se manda mail; los avisos igual quedan en la bandeja.',
                'tipo' => 'emails',
                'orden' => 20,
            ];
            $defs[self::CLAVE_TESORERIA_CROWN_AVISOS_HORA] = [
                'grupo' => 'Tesorería Crown',
                'etiqueta' => 'Hora de la corrida de avisos',
                'ayuda' => 'A esta hora se revisan los últimos días, se compara el día anterior contra Anita y se manda el resumen. Mientras no se cargue, 07:30.',
                'tipo' => 'hora',
                'orden' => 21,
            ];
            $defs[self::CLAVE_TESORERIA_CROWN_AVISOS_FALLOS_CANTIDAD] = [
                'grupo' => 'Tesorería Crown',
                'etiqueta' => 'Fallos repetidos: cantidad',
                'ayuda' => 'Si un cajero tiene esta cantidad de cierres con diferencia dentro de la ventana de días, se avisa. Mientras no se cargue, 4.',
                'tipo' => 'entero',
                'orden' => 22,
            ];
            $defs[self::CLAVE_TESORERIA_CROWN_AVISOS_FALLOS_DIAS] = [
                'grupo' => 'Tesorería Crown',
                'etiqueta' => 'Fallos repetidos: ventana en días',
                'ayuda' => 'Días hacia atrás en los que se cuentan los cierres con diferencia de un mismo cajero. Mientras no se cargue, 30.',
                'tipo' => 'entero',
                'orden' => 23,
            ];
            $defs[self::CLAVE_TESORERIA_CROWN_AVISOS_FALLO_MINIMO] = [
                'grupo' => 'Tesorería Crown',
                'etiqueta' => 'Fallos repetidos: diferencia mínima',
                'ayuda' => 'Diferencia de cierre (en valor absoluto) a partir de la cual el cierre cuenta como fallo. Mientras no se cargue, 5.000.',
                'tipo' => 'decimal',
                'orden' => 24,
            ];
            $defs[self::CLAVE_TESORERIA_CROWN_AVISOS_JORNADA_ABIERTA_DIAS] = [
                'grupo' => 'Tesorería Crown',
                'etiqueta' => 'Jornada abierta: días de aviso',
                'ayuda' => 'Si una jornada sigue abierta más de estos días, se avisa. Mientras no se cargue, 2.',
                'tipo' => 'entero',
                'orden' => 25,
            ];
        }

        if (EntornoEmpresaSupport::esFerli()) {
            $defs[self::CLAVE_PROVEEDOR_ALTA_CUENTACONTABLE_ID] = [
                'grupo' => 'Compras',
                'etiqueta' => 'Cuenta de proveedores al alta',
                'ayuda' => 'Cuenta contable que se propone al crear un proveedor, en pesos y en moneda extranjera. En el formulario se puede cambiar. En las otras empresas se usa el mismo código. F1 o la lupa abren la consulta.',
                'tipo' => 'cuentacontable',
                'orden' => 59,
            ];
        }

        return $defs;
    }

    /**
     * @return array<string, string>
     */
    public static function opcionesDiaEscalamientoSuscripcion(): array
    {
        $ops = ['ultimo' => 'Último día del mes (cierre de tarjeta)'];
        for ($d = 1; $d <= 31; $d++) {
            $ops[(string) $d] = 'Día '.$d;
        }

        return $ops;
    }

    public static function limiteFce(): float
    {
        return self::decimal(self::CLAVE_LIMITE_FCE, (float) config('facturacion.LIMITE_FCE', 0));
    }

    public static function topeConsumidorFinal(): float
    {
        return self::decimal(
            self::CLAVE_TOPE_CONSUMIDOR_FINAL,
            (float) config('arca_wsfe.receptor.consumidor_final_umbral_monto', 10_000_000)
        );
    }

    public static function fceCuentacajaId(): int
    {
        $valor = self::mapa()[self::CLAVE_FCE_CUENTACAJA_ID] ?? '';
        $id = (int) $valor;
        if ($id > 0) {
            return $id;
        }

        return (int) self::fallbackValor(self::CLAVE_FCE_CUENTACAJA_ID);
    }

    public static function fceCuentacaja(): ?Cuentacaja
    {
        $id = self::fceCuentacajaId();
        if ($id <= 0) {
            return null;
        }

        return Cuentacaja::query()->find($id);
    }

    public static function decimal(string $clave, float $fallback): float
    {
        $valor = self::mapa()[$clave] ?? null;
        if ($valor === null || $valor === '') {
            return $fallback;
        }

        return (float) $valor;
    }

    public static function boolean(string $clave, bool $fallback): bool
    {
        $valor = self::mapa()[$clave] ?? null;
        if ($valor === null || $valor === '') {
            return $fallback;
        }

        $v = strtolower(trim((string) $valor));

        return in_array($v, ['1', 'true', 's', 'si', 'sí', 'yes', 'on'], true);
    }

    public static function texto(string $clave, string $fallback): string
    {
        $valor = self::mapa()[$clave] ?? null;
        if ($valor === null || $valor === '') {
            return $fallback;
        }

        return trim((string) $valor);
    }

    /**
     * Activo: la precarga de la OC deja la cantidad recibida en blanco.
     * Inactivo: se completa con el pendiente.
     */
    public static function noPrecargarCantidadRecibida(): bool
    {
        return self::boolean(self::CLAVE_RECEPCION_NO_PRECARGAR_CANTIDAD, false);
    }

    /**
     * Severidad al cargar comprobante con proveedor suspendido: bloquear | avisar.
     * Default: bloquear; en Ferli arranca en avisar (configurable en Configuración general).
     */
    public static function comprobanteProveedorSuspendidoSeveridad(): string
    {
        $ops = \App\Support\Compras\ProveedorSuspendidoOperacionSupport::opcionesSeveridad();
        $valor = self::texto(
            self::CLAVE_COMPROBANTE_PROVEEDOR_SUSPENDIDO_SEVERIDAD,
            self::fallbackValor(self::CLAVE_COMPROBANTE_PROVEEDOR_SUSPENDIDO_SEVERIDAD)
        );
        if ($valor === '' || ! array_key_exists($valor, $ops)) {
            return (string) array_key_first($ops);
        }

        return $valor;
    }

    /**
     * ¿El pago resuelve retención de ganancias vía actividad ARCA + tabla de mapeo?
     * Default: apagado (cada cliente importa el Excel y prende el flag).
     */
    public static function retencionGananciasMapeoActividadArcaHabilitado(): bool
    {
        $env = config('compras_control_ganancias.mapeo_actividad_arca_habilitado', null);
        $fallback = $env === null
            ? false
            : filter_var($env, FILTER_VALIDATE_BOOLEAN);

        return self::boolean(self::CLAVE_RETENCION_GANANCIAS_MAPEO_ACTIVIDAD_ARCA, (bool) $fallback);
    }

    /**
     * Concepto de IVA compra del débito interno al proveedor por cheque rechazado.
     * 0 = todavía no se eligió en Configuración general.
     */
    public static function ndrChequeConceptoIvacompraId(): int
    {
        return max(0, (int) (self::mapa()[self::CLAVE_NDR_CHEQUE_CONCEPTO_IVACOMPRA_ID] ?? 0));
    }

    /**
     * Punto de venta de la NDR por cheque rechazado (Configuración general).
     * 0 = no hay uno solo para esta instalación; el rechazo usa el mapa del .env.
     */
    public static function ndrChequePuntoventaId(): int
    {
        $valor = self::mapa()[self::CLAVE_NDR_CHEQUE_PUNTOVENTA_ID] ?? null;
        if ($valor === null || $valor === '') {
            return (int) self::fallbackValor(self::CLAVE_NDR_CHEQUE_PUNTOVENTA_ID);
        }

        return max(0, (int) $valor);
    }

    /**
     * Condición de venta de la NDR por cheque rechazado (Configuración general).
     * Default CONTADO: el rechazo no hereda la condición del cliente.
     */
    public static function ndrChequeCondicionventaId(): int
    {
        $ops = self::opcionesCondicionventaNdrCheque();
        $valor = (string) (self::mapa()[self::CLAVE_NDR_CHEQUE_CONDICIONVENTA_ID]
            ?? self::fallbackValor(self::CLAVE_NDR_CHEQUE_CONDICIONVENTA_ID));
        if ($valor === '' || ! array_key_exists($valor, $ops)) {
            $valor = (string) self::fallbackValor(self::CLAVE_NDR_CHEQUE_CONDICIONVENTA_ID);
        }
        if ($valor === '' || ! array_key_exists($valor, $ops)) {
            $valor = (string) (array_key_first($ops) ?? '0');
        }

        return max(0, (int) $valor);
    }

    /**
     * @return array<string, string> id => nombre
     */
    public static function opcionesCondicionventaNdrCheque(): array
    {
        try {
            $out = [];
            foreach (
                Condicionventa::query()->orderBy('nombre')->orderBy('id')->get(['id', 'nombre']) as $fila
            ) {
                $id = (int) $fila->id;
                if ($id <= 0) {
                    continue;
                }
                $out[(string) $id] = (string) ($fila->nombre ?? ('#'.$id));
            }

            return $out !== [] ? $out : ['0' => 'CONTADO'];
        } catch (Throwable) {
            return ['0' => 'CONTADO'];
        }
    }

    /**
     * Cuenta configurada del neto de la NCP de cobranza (id del plan elegido).
     * 0 = todavía no se eligió en Configuración general.
     */
    public static function ncpProntoPagoCuentacontableId(): int
    {
        return max(0, (int) (self::mapa()[self::CLAVE_NCP_PRONTO_PAGO_CUENTACONTABLE_ID] ?? 0));
    }

    /**
     * Esa cuenta en el plan de $empresaId. Si se eligió en otra empresa, busca el mismo código.
     */
    public static function ncpProntoPagoCuentaIdParaEmpresa(int $empresaId): int
    {
        return self::cuentaIdEnEmpresa(self::ncpProntoPagoCuentacontableId(), $empresaId);
    }

    /**
     * Cuenta configurada para el alta de proveedor (id del plan elegido).
     * 0 = todavía no se eligió en Configuración general.
     */
    public static function proveedorAltaCuentacontableId(): int
    {
        return max(0, (int) (self::mapa()[self::CLAVE_PROVEEDOR_ALTA_CUENTACONTABLE_ID] ?? 0));
    }

    /**
     * Esa cuenta en el plan de $empresaId. Si se eligió en otra empresa, busca el mismo código.
     */
    public static function proveedorAltaCuentaIdParaEmpresa(int $empresaId): int
    {
        return self::cuentaIdEnEmpresa(self::proveedorAltaCuentacontableId(), $empresaId);
    }

    /**
     * Id de la cuenta en el plan de $empresaId. Si el id guardado es de otra empresa, resuelve por código.
     */
    private static function cuentaIdEnEmpresa(int $cuentaId, int $empresaId): int
    {
        if ($cuentaId <= 0 || $empresaId <= 0) {
            return 0;
        }

        $cuenta = Cuentacontable::query()->find($cuentaId);
        if (! $cuenta) {
            return 0;
        }

        if ((int) $cuenta->empresa_id === $empresaId) {
            return (int) $cuenta->id;
        }

        return (int) (Cuentacontable::query()
            ->where('empresa_id', $empresaId)
            ->where('codigo', $cuenta->codigo)
            ->value('id') ?? 0);
    }

    /**
     * Día de escalamiento de factura portal: "ultimo" | "1".."31".
     * Prioridad: Configuración general → config/.env.
     */
    public static function pedidoImprimeIvaIibb(): bool
    {
        return self::boolean(self::CLAVE_PEDIDO_IMPRIME_IVA_IIBB, false);
    }

    /**
     * El Bierzo: SKU del flete al facturar pedido. Sin fila en BD → 903.
     * Fila vacía → deshabilitado (botón oculto).
     */
    public static function ventasArticuloFleteSku(): string
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return '';
        }
        $mapa = self::mapa();
        if (! array_key_exists(self::CLAVE_VENTAS_ARTICULO_FLETE_SKU, $mapa)) {
            return '903';
        }

        return trim((string) $mapa[self::CLAVE_VENTAS_ARTICULO_FLETE_SKU]);
    }

    /**
     * El Bierzo: tolerancia de pesada del pedido, en % de los kilos de la línea.
     * null = la instalación no usa porcentaje (el pedido avisa por kilos fijos).
     */
    public static function pedidoPesadaToleranciaPct(): ?float
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return null;
        }

        return max(0.0, self::decimal(
            self::CLAVE_PEDIDO_PESADA_TOLERANCIA_PCT,
            (float) self::fallbackValor(self::CLAVE_PEDIDO_PESADA_TOLERANCIA_PCT)
        ));
    }

    /**
     * NC mostrador con motivo → depósito del formulario o el fijado en el motivo.
     */
    public static function ncMotivoDevolucionFabricaHabilitado(): bool
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('motivo_devolucion')) {
            return false;
        }

        return self::boolean(self::CLAVE_NC_MOTIVO_DEVOLUCION_FABRICA, false);
    }

    /**
     * Días de adelanto admitidos entre la fecha impresa y la de contabilización.
     * Prioridad: Configuración general → config/.env.
     */
    public static function comprobanteFechaToleranciaDias(): int
    {
        $fallback = max(0, (int) config(
            'comprobante_proveedor.fecha_comprobante_tolerancia_dias_contabilizacion',
            5
        ));
        $valor = self::mapa()[self::CLAVE_COMPROBANTE_FECHA_TOLERANCIA_DIAS] ?? null;
        if ($valor === null || $valor === '') {
            return $fallback;
        }

        return max(0, (int) $valor);
    }

    /**
     * Email de consultas del proveedor, o cadena vacía si no hay uno válido.
     */
    public static function mailConsultaProveedor(): string
    {
        $email = self::texto(self::CLAVE_MAIL_CONSULTA_PROVEEDOR, '');
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return '';
        }

        return $email;
    }

    public static function caeaPresentacionHora(): string
    {
        $hora = self::texto(self::CLAVE_CAEA_PRESENTACION_HORA, '14:00');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora) === 1 ? $hora : '14:00';
    }

    /**
     * @return list<string>
     */
    public static function caeaPresentacionMails(): array
    {
        return self::separarMails(self::texto(self::CLAVE_CAEA_PRESENTACION_MAILS, ''));
    }

    /**
     * @return list<string>
     */
    public static function separarMails(string $raw): array
    {
        $partes = preg_split('/[\s,;]+/', $raw) ?: [];
        $out = [];
        foreach ($partes as $parte) {
            $mail = strtolower(trim((string) $parte));
            if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                $out[$mail] = $mail;
            }
        }

        return array_values($out);
    }

    public static function suscripcionComprobanteDiaEscalamiento(): string
    {
        return self::texto(
            self::CLAVE_SUSCRIPCION_COMPROBANTE_DIA_ESCALAMIENTO,
            (string) config('compras.suscripcion_comprobantes.dia_escalamiento', 'ultimo')
        );
    }

    /**
     * @return array<string, list<array{clave: string, grupo: string, etiqueta: string, ayuda: string, tipo: string, valor: string}>>
     */
    public static function listarParaFormulario(): array
    {
        $mapa = self::mapa();
        $grupos = [];

        foreach (self::definiciones() as $clave => $def) {
            $valor = $mapa[$clave] ?? self::fallbackValor($clave);
            $item = [
                'clave' => $clave,
                'grupo' => $def['grupo'],
                'etiqueta' => $def['etiqueta'],
                'ayuda' => $def['ayuda'],
                'tipo' => $def['tipo'],
                'valor' => (string) $valor,
            ];
            if ($def['tipo'] === 'cuentacaja') {
                $item['cuenta'] = self::cuentaParaFormulario((int) $valor);
            }
            if ($def['tipo'] === 'concepto_ivacompra') {
                $item['concepto'] = self::conceptoIvacompraParaFormulario((int) $valor);
            }
            if ($def['tipo'] === 'cuentacontable') {
                $item['cuentacontable'] = self::cuentaContableParaFormulario((int) $valor);
            }
            if ($def['tipo'] === 'puntoventa') {
                $item['puntoventa'] = self::puntoventaParaFormulario((int) $valor);
            }
            if ($def['tipo'] === 'select' && isset($def['opciones']) && is_array($def['opciones'])) {
                $item['opciones'] = $def['opciones'];
            }
            $grupos[$def['grupo']][] = $item;
        }

        return $grupos;
    }

    /**
     * @param  array<string, mixed>  $valores
     */
    public static function guardar(array $valores): void
    {
        foreach (self::definiciones() as $clave => $def) {
            if (! array_key_exists($clave, $valores)) {
                continue;
            }
            $valorRaw = $valores[$clave];
            if ($def['tipo'] === 'cuentacaja' || $def['tipo'] === 'concepto_ivacompra' || $def['tipo'] === 'cuentacontable' || $def['tipo'] === 'puntoventa') {
                $valor = (string) max(0, (int) $valorRaw);
                if ($valor === '0') {
                    $valor = '';
                }
            } elseif ($def['tipo'] === 'boolean') {
                $valor = self::normalizarBooleanGuardar($valorRaw) ? '1' : '0';
            } elseif ($def['tipo'] === 'email') {
                $valor = strtolower(trim((string) $valorRaw));
            } elseif ($def['tipo'] === 'hora') {
                $valor = trim((string) $valorRaw);
            } elseif ($def['tipo'] === 'emails') {
                $valor = implode(',', self::separarMails((string) $valorRaw));
            } elseif ($def['tipo'] === 'select') {
                $valor = trim((string) $valorRaw);
                $ops = $def['opciones'] ?? [];
                if ($ops !== [] && ! array_key_exists($valor, $ops)) {
                    $valor = (string) array_key_first($ops);
                }
            } else {
                $valor = is_numeric($valorRaw)
                    ? (string) $valorRaw
                    : trim((string) $valorRaw);
            }

            Parametro_Sistema::query()->updateOrCreate(
                ['clave' => $clave],
                [
                    'grupo' => $def['grupo'],
                    'etiqueta' => $def['etiqueta'],
                    'ayuda' => $def['ayuda'],
                    'tipo' => $def['tipo'],
                    'valor' => $valor,
                    'orden' => $def['orden'],
                ]
            );
        }

        self::olvidarCache();
    }

    public static function olvidarCache(): void
    {
        self::$tieneTabla = null;
        Cache::forget(self::CACHE_KEY);
    }

    private static ?bool $tieneTabla = null;

    /**
     * @return array<string, string>
     */
    private static function mapa(): array
    {
        try {
            if (self::$tieneTabla === null) {
                self::$tieneTabla = Schema::hasTable('parametro_sistema');
            }
            if (! self::$tieneTabla) {
                return [];
            }

            return Cache::remember(self::CACHE_KEY, 3600, static function (): array {
                $out = [];
                foreach (Parametro_Sistema::query()->get(['clave', 'valor']) as $fila) {
                    $out[(string) $fila->clave] = (string) $fila->valor;
                }

                return $out;
            });
        } catch (Throwable) {
            return [];
        }
    }

    private static function fallbackValor(string $clave): string
    {
        return match ($clave) {
            self::CLAVE_LIMITE_FCE => (string) (float) config('facturacion.LIMITE_FCE', 0),
            self::CLAVE_TOPE_CONSUMIDOR_FINAL => (string) (float) config(
                'arca_wsfe.receptor.consumidor_final_umbral_monto',
                10_000_000
            ),
            self::CLAVE_FCE_CUENTACAJA_ID => (string) self::cuentacajaIdFallbackAnita(),
            self::CLAVE_ARTICULO_APROBACION_ALTA => filter_var(
                config('articulo.aprobacion_alta.habilitado', false),
                FILTER_VALIDATE_BOOLEAN
            ) ? '1' : '0',
            self::CLAVE_ARTICULO_ALTA_PRECARGA_ULTIMO => EntornoEmpresaSupport::esInterforming() ? '0' : '1',
            self::CLAVE_SUSCRIPCION_COMPROBANTE_DIA_ESCALAMIENTO => (string) config(
                'compras.suscripcion_comprobantes.dia_escalamiento',
                'ultimo'
            ),
            self::CLAVE_OC_SOLICITANTE_EDITABLE => EntornoEmpresaSupport::esElBierzo() ? '1' : '0',
            self::CLAVE_OC_PEDIR_PARTIDA_CAPEX => EntornoEmpresaSupport::esAgg() ? '1' : '0',
            self::CLAVE_RECEPCION_NO_PRECARGAR_CANTIDAD => '0',
            self::CLAVE_NDR_CHEQUE_CONCEPTO_IVACOMPRA_ID => '',
            self::CLAVE_NDR_CHEQUE_PUNTOVENTA_ID => (string) self::ndrChequePuntoventaIdFallback(),
            self::CLAVE_NDR_CHEQUE_CONDICIONVENTA_ID => (string) self::ndrChequeCondicionventaIdFallback(),
            self::CLAVE_NCP_PRONTO_PAGO_CUENTACONTABLE_ID => '',
            self::CLAVE_PROVEEDOR_ALTA_CUENTACONTABLE_ID => '',
            self::CLAVE_PEDIDO_IMPRIME_IVA_IIBB => '0',
            self::CLAVE_VENTAS_ARTICULO_FLETE_SKU => EntornoEmpresaSupport::esElBierzo() ? '903' : '',
            self::CLAVE_PEDIDO_PESADA_TOLERANCIA_PCT => '12',
            self::CLAVE_NC_MOTIVO_DEVOLUCION_FABRICA => '0',
            self::CLAVE_MAIL_CONSULTA_PROVEEDOR => '',
            self::CLAVE_SIRCIP_ALICUOTA_NO_INSCRIPTO => '2',
            self::CLAVE_SIRCIP_SOBRETASA_FALTA_ALTA => '1',
            self::CLAVE_SIRCIP_LEYENDA_PERCEPCION => 'Percepción SIRCIP',
            self::CLAVE_SIRCIP_LEYENDA_FALTA_ALTA => 'Percepción SIRCIP por falta de alta en {jurisdiccion}',
            self::CLAVE_SIRCIP_LEYENDA_NO_INSCRIPTO => 'Percepción SIRCIP por no inscripto en {jurisdiccion}',
            self::CLAVE_SIRCIP_BASE_INCLUYE_EXENTO => '0',
            self::CLAVE_SIRCIP_DDJJ_NC_NEGATIVA => '1',
            self::CLAVE_CAEA_PRESENTACION_HORA => '14:00',
            self::CLAVE_CAEA_PRESENTACION_MAILS => EntornoEmpresaSupport::esCrown()
                ? 'lroldan@casinosdelrio.com.ar'
                : '',
            self::CLAVE_COMPROBANTE_FECHA_TOLERANCIA_DIAS => (string) max(0, (int) config(
                'comprobante_proveedor.fecha_comprobante_tolerancia_dias_contabilizacion',
                5
            )),
            self::CLAVE_COMPROBANTE_PROVEEDOR_SUSPENDIDO_SEVERIDAD => EntornoEmpresaSupport::esFerli()
                ? \App\Support\Compras\ProveedorSuspendidoOperacionSupport::SEVERIDAD_AVISAR
                : \App\Support\Compras\ProveedorSuspendidoOperacionSupport::SEVERIDAD_BLOQUEAR,
            self::CLAVE_RETENCION_GANANCIAS_MAPEO_ACTIVIDAD_ARCA => filter_var(
                config('compras_control_ganancias.mapeo_actividad_arca_habilitado', false),
                FILTER_VALIDATE_BOOLEAN
            ) ? '1' : '0',
            self::CLAVE_TESORERIA_CROWN_EMPRESA_ID => '1',
            self::CLAVE_TESORERIA_CROWN_AVISOS_MAILS => '',
            self::CLAVE_TESORERIA_CROWN_AVISOS_HORA => '07:30',
            self::CLAVE_TESORERIA_CROWN_AVISOS_FALLOS_CANTIDAD => '4',
            self::CLAVE_TESORERIA_CROWN_AVISOS_FALLOS_DIAS => '30',
            self::CLAVE_TESORERIA_CROWN_AVISOS_FALLO_MINIMO => '5000',
            self::CLAVE_TESORERIA_CROWN_AVISOS_JORNADA_ABIERTA_DIAS => '2',
            self::CLAVE_MENU_ASIDE_CONTEO_HIJOS => EntornoEmpresaSupport::esCrown() ? '1' : '0',
            self::CLAVE_CONCILIACION_BANCARIA_MODO_DEFAULT => EntornoEmpresaSupport::esAgg()
                ? \App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaModoSupport::CONTADURIA
                : \App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaModoSupport::TESORERIA,
            default => '0',
        };
    }

    /**
     * Default de la instalación para el globo de cantidad en submenús del aside.
     * Sin fila en BD: Crown encendido, resto apagado. El usuario puede pisarlo con cookie.
     */
    public static function menuAsideMostrarConteoHijos(): bool
    {
        return self::boolean(
            self::CLAVE_MENU_ASIDE_CONTEO_HIJOS,
            EntornoEmpresaSupport::esCrown()
        );
    }

    /**
     * Empresa de sueldos de la bóveda Crown. Fuera de Crown no aplica.
     */
    public static function empresaTesoreriaCrownId(): int
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return 0;
        }

        $id = (int) (self::mapa()[self::CLAVE_TESORERIA_CROWN_EMPRESA_ID] ?? 0);
        if ($id <= 0) {
            $id = 1;
        }

        return Empresa::query()->whereKey($id)->exists() ? $id : 0;
    }

    private static function normalizarBooleanGuardar(mixed $valor): bool
    {
        if (is_bool($valor)) {
            return $valor;
        }
        $v = strtolower(trim((string) $valor));

        return in_array($v, ['1', 'true', 's', 'si', 'sí', 'yes', 'on'], true);
    }

    /**
     * @return array{id:int, codigo:string, nombre:string}
     */
    public static function conceptoIvacompraParaFormulario(int $id): array
    {
        $concepto = $id > 0 ? Concepto_Ivacompra::query()->find($id) : null;

        return [
            'id' => (int) ($concepto->id ?? 0),
            'codigo' => (string) ($concepto->codigo ?? ''),
            'nombre' => (string) ($concepto->nombre ?? ''),
        ];
    }

    /**
     * @return array{id:int, codigo:string, nombre:string, empresa_id:int}
     */
    public static function cuentaContableParaFormulario(int $id): array
    {
        $cuenta = $id > 0 ? Cuentacontable::query()->find($id) : null;

        return [
            'id' => (int) ($cuenta->id ?? 0),
            'codigo' => (string) ($cuenta->codigo ?? ''),
            'nombre' => (string) ($cuenta->nombre ?? ''),
            'empresa_id' => (int) ($cuenta->empresa_id ?? 0),
        ];
    }

    /**
     * @return array{id:int, codigo:string, nombre:string}
     */
    public static function puntoventaParaFormulario(int $id): array
    {
        $pv = $id > 0 ? Puntoventa::query()->find($id) : null;

        return [
            'id' => (int) ($pv->id ?? 0),
            'codigo' => (string) ($pv->codigo ?? ''),
            'nombre' => (string) ($pv->nombre ?? ''),
        ];
    }

    /**
     * @return array{id:int, codigo:string, nombre:string, cbu:string}
     */
    public static function cuentaParaFormulario(int $id): array
    {
        $cta = $id > 0 ? Cuentacaja::query()->find($id) : null;

        return [
            'id' => (int) ($cta->id ?? 0),
            'codigo' => (string) ($cta->codigo ?? ''),
            'nombre' => (string) ($cta->nombre ?? ''),
            'cbu' => (string) ($cta->cbu ?? ''),
        ];
    }

    private static function ndrChequePuntoventaIdFallback(): int
    {
        if (EntornoEmpresaSupport::esFerli()) {
            return self::puntoventaActivoIdPorCodigo('03333');
        }

        $map = config('cheque.nd_puntoventa_por_empresa', []);
        if (! is_array($map)) {
            return 0;
        }

        $ids = [];
        foreach ($map as $pvId) {
            $id = (int) $pvId;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if (count($ids) !== 1) {
            return 0;
        }

        $id = (int) array_key_first($ids);
        $pv = Puntoventa::query()->find($id);
        if (! $pv || ! self::puntoventaActivo($pv)) {
            return 0;
        }

        return $id;
    }

    private static function ndrChequeCondicionventaIdFallback(): int
    {
        try {
            $contado = (int) (Condicionventa::query()
                ->whereRaw('UPPER(TRIM(nombre)) = ?', ['CONTADO'])
                ->orderBy('id')
                ->value('id') ?? 0);
            if ($contado > 0) {
                return $contado;
            }

            return max(0, (int) (Condicionventa::query()->orderBy('id')->value('id') ?? 0));
        } catch (Throwable) {
            return 0;
        }
    }

    private static function puntoventaActivoIdPorCodigo(string $codigo): int
    {
        $normalizado = Puntoventa::normalizarCodigoArca($codigo);
        if ($normalizado === null) {
            return 0;
        }

        $pv = Puntoventa::query()
            ->where('codigo', $normalizado)
            ->get()
            ->first(static fn (Puntoventa $fila): bool => self::puntoventaActivo($fila));

        return (int) ($pv->id ?? 0);
    }

    private static function puntoventaActivo(Puntoventa $pv): bool
    {
        $estado = strtoupper(trim((string) ($pv->estado ?? 'A')));

        return $estado !== 'I' && $estado !== 'S';
    }

    private static function cuentacajaIdFallbackAnita(): int
    {
        $codigos = [
            ArcaFceDatosAdicionalesSupport::CUENTA_TESORERIA_ANITA,
            ltrim(ArcaFceDatosAdicionalesSupport::CUENTA_TESORERIA_ANITA, '0') ?: '0',
        ];
        $id = (int) (Cuentacaja::query()->whereIn('codigo', $codigos)->value('id') ?? 0);
        if ($id > 0) {
            return $id;
        }

        $cbu = preg_replace('/\D+/', '', (string) config('arca.caea.fce.cbu_emisor', '')) ?? '';
        if (strlen($cbu) === 22) {
            return (int) (Cuentacaja::query()->where('cbu', $cbu)->value('id') ?? 0);
        }

        return 0;
    }
}
