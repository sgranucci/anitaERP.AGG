<?php
// Constantes de clientes / reporte total de pares

// false = no se puede repetir CUIT/documento entre clientes (default).
// true  = permite alta/edición con CUIT ya usado (aviso en pantalla, sin bloquear).
$permitirCuitDuplicado = filter_var(env('CLIENTE_PERMITIR_CUIT_DUPLICADO', false), FILTER_VALIDATE_BOOLEAN);

switch(config('app.empresa'))
{
    case "INTERFORMING":
        return [
            "tipoalta" => [
                        'DEFINITIVO' => ['D'], 
                        'PROVISORIO' => ['P']
                ],
            "tiposuspension" => [
                        'MOROSO' => '1',
                        'PROFORMA' => '2',
                        'MOROSOS' => '3',
                        'NO_FACTURAR' => '4'
                ],
            // Aliases planos: las vistas JS usan config('cliente.PROFORMA') etc.
            'MOROSO' => '1',
            'PROFORMA' => '2',
            'MOROSOS' => '3',
            'NO_FACTURAR' => '4',
            'CLIENTE_STOCK_ID' => '620',
            'CLIENTE_DESPACHO_ID' => (int) env('CLIENTE_DESPACHO_ID', 0),
            'MAIL_CLIENTE_PROVISORIO' => 'fherber@interforming.com.ar',
            'TOPE_DESCUENTO' => 20,
            'CATEGORIA_SECOS_ID' => 10,
            'SUBCATEGORIA_MAQUINA_ID' => 1,
            'SUBCATEGORIA_TIRA_ID' => 2,
            'DEUDORES_POR_VENTAS' => 112101000,
            'ANTICIPO_DE_CLIENTES' => 112101000,
            'EMPRESA_DEFAULT_ID' => 1,
            'ENVIA_MAIL_ALTA_CLIENTE_DEFINITIVO' => 'NO',
            'DESTINATARIO_ALTA_CLIENTE_DEFINITIVO' => ['fherber@interforming.com.ar'],
            'SINCRONIZA_CLIMA_ANITA' => false,
            'permitir_cuit_duplicado' => $permitirCuitDuplicado,
            // Etiquetas listado factura (VentasListadoEtiquetasSupport)
            'listado_etiqueta_transporte' => 'Transporte',
            'listado_etiqueta_transporte_plural' => 'Transportes',
            'listado_etiqueta_cantidad' => 'Cantidad',
            'listado_abreviatura_cantidad' => '',
            'listado_columnas_cantidad' => 'cantidad',
            ];
        break;

    case "EL BIERZO":
        return [
            "tipoalta" => [
                        'DEFINITIVO' => ['D'], 
                        'PROVISORIO' => ['P']
                ],
            "tiposuspension" => [
                        'MOROSO' => '1',
                        'PROFORMA' => '2',
                        'MOROSOS' => '3',
                        'NO_FACTURAR' => '4'
                ],
            'MOROSO' => '1',
            'PROFORMA' => '2',
            'MOROSOS' => '3',
            'NO_FACTURAR' => '4',
            'CLIENTE_STOCK_ID' => '620',
            'CLIENTE_DESPACHO_ID' => (int) env('CLIENTE_DESPACHO_ID', 0),
            'MAIL_CLIENTE_PROVISORIO' => 'info@elbierzo.com.ar',
            // 0 = sin tope de % kilos sin cargo (regalo) al cargar pedidos/factura/remito
            'TOPE_DESCUENTO' => (int) env('CLIENTE_TOPE_DESCUENTO', 0),
            'CATEGORIA_SECOS_ID' => 10,
            'SUBCATEGORIA_MAQUINA_ID' => 1,
            'SUBCATEGORIA_TIRA_ID' => 2,
            'DEUDORES_POR_VENTAS' => 113100000,
            'ANTICIPO_DE_CLIENTES' => 113100000,
            'EMPRESA_DEFAULT_ID' => 1,
            'ENVIA_MAIL_ALTA_CLIENTE_DEFINITIVO' => 'SI',
            'DESTINATARIO_ALTA_CLIENTE_DEFINITIVO' => ['luisav@elbierzo.com.ar', 'claudiam@elbierzo.com.ar', 'carolinal@elbierzo.com.ar'],
            'SINCRONIZA_CLIMA_ANITA' => true,
            // Serie propia de empleados (14000–14500) en sistema_numerador.
            // Quién elige Cliente o Empleado: permiso elegir-numeracion-cliente-empleado.
            // El rol administrador pasa por can() sin fila en permiso_rol.
            'SECUENCIA_EMPLEADO_DESDE' => 14000,
            'SECUENCIA_EMPLEADO_HASTA' => 14500,
            // EL BIERZO: permite CUIT duplicados por defecto (override con CLIENTE_PERMITIR_CUIT_DUPLICADO=false)
            'permitir_cuit_duplicado' => filter_var(env('CLIENTE_PERMITIR_CUIT_DUPLICADO', true), FILTER_VALIDATE_BOOLEAN),
            // Coeficiente extra (clim_coef_extra). Solo lectura en ABM; se asigna en altas.
            'COEFICIENTE_EXTRA' => (float) env('CLIENTE_COEFICIENTE_EXTRA', 1.05),
            // Etiquetas listado factura (VentasListadoEtiquetasSupport)
            // detalle = Cajas + Unidades + Kilos
            'listado_etiqueta_transporte' => 'Reparto',
            'listado_etiqueta_transporte_plural' => 'Repartos',
            'listado_etiqueta_cantidad' => 'Kilos',
            'listado_abreviatura_cantidad' => 'kg',
            'listado_columnas_cantidad' => 'detalle',
            ];
        break;

    case "AGG":
        return [
            "tipoalta" => [
                        'DEFINITIVO' => ['D'], 
                        'PROVISORIO' => ['P']
                ],
            "tiposuspension" => [
                        'MOROSO' => '1',
                        'PROFORMA' => '2',
                        'MOROSOS' => '3',
                        'NO_FACTURAR' => '4'
                ],
            'MOROSO' => '1',
            'PROFORMA' => '2',
            'MOROSOS' => '3',
            'NO_FACTURAR' => '4',
            'CLIENTE_STOCK_ID' => '620',
            'CLIENTE_DESPACHO_ID' => (int) env('CLIENTE_DESPACHO_ID', 0),
            'MAIL_CLIENTE_PROVISORIO' => 'impuestosBSA@grupoagg.com',
            'TOPE_DESCUENTO' => 20,
            'CATEGORIA_SECOS_ID' => 10,
            'SUBCATEGORIA_MAQUINA_ID' => 1,
            'SUBCATEGORIA_TIRA_ID' => 2,
            'EMPRESA_DEFAULT_ID' => 1,
            'DEUDORES_POR_VENTAS' => 114020008,
            'ANTICIPO_DE_CLIENTES' => 114020008,
            'ENVIA_MAIL_ALTA_CLIENTE_DEFINITIVO' => 'SI',
            'DESTINATARIO_ALTA_CLIENTE_DEFINITIVO' => ['impuestosBSA@grupoagg.com'],
            'SINCRONIZA_CLIMA_ANITA' => true,
            'permitir_cuit_duplicado' => $permitirCuitDuplicado,
            // Clientes internos de gastronomía: serie numérica propia (7000, 7001…).
            // Serie 2500: invitaciones / eventos / centros internos (2500, 2501…).
            // Administración sigue la serie ERP (ERP001…).
            'SECUENCIA_GASTRONOMIA_DESDE' => 7000,
            'SECUENCIA_GASTRONOMIA_HASTA' => 7999,
            'SECUENCIA_GASTRONOMIA_2500_DESDE' => 2500,
            'SECUENCIA_GASTRONOMIA_2500_HASTA' => 2599,
            // Etiquetas listado factura (VentasListadoEtiquetasSupport)
            'listado_etiqueta_transporte' => 'Transporte',
            'listado_etiqueta_transporte_plural' => 'Transportes',
            'listado_etiqueta_cantidad' => 'Cantidad',
            'listado_abreviatura_cantidad' => '',
            'listado_columnas_cantidad' => 'cantidad',
            ];        
    break;

    case "Calzados Ferli":
    default:
        return [
            "tipoalta" => [
                        'DEFINITIVO' => ['D'],
                        'PROVISORIO' => ['P'],
                ],
            "tiposuspension" => [
                        'MOROSO' => '1',
                        'PROFORMA' => '2',
                        'MOROSOS' => '3',
                        'NO_FACTURAR' => '4',
                ],
            'MOROSO' => '1',
            'PROFORMA' => '2',
            'MOROSOS' => '3',
            'NO_FACTURAR' => '4',
            'CLIENTE_STOCK_ID' => (string) env('CLIENTE_STOCK_ID', '620'),
            'CLIENTE_DESPACHO_ID' => (int) env('CLIENTE_DESPACHO_ID', 0),
            'MAIL_CLIENTE_PROVISORIO' => env('MAIL_CLIENTE_PROVISORIO', 'info@ferli.com.ar'),
            'TOPE_DESCUENTO' => (int) env('CLIENTE_TOPE_DESCUENTO', 20),
            'CATEGORIA_SECOS_ID' => 10,
            'SUBCATEGORIA_MAQUINA_ID' => 1,
            'SUBCATEGORIA_TIRA_ID' => 2,
            'EMPRESA_DEFAULT_ID' => 1,
            'DEUDORES_POR_VENTAS' => (int) env('CLIENTE_DEUDORES_POR_VENTAS', 0),
            'ANTICIPO_DE_CLIENTES' => (int) env('CLIENTE_ANTICIPO_DE_CLIENTES', 0),
            'ENVIA_MAIL_ALTA_CLIENTE_DEFINITIVO' => env('ENVIA_MAIL_ALTA_CLIENTE_DEFINITIVO', 'NO'),
            'DESTINATARIO_ALTA_CLIENTE_DEFINITIVO' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('DESTINATARIO_ALTA_CLIENTE_DEFINITIVO', ''))
            ))),
            'SINCRONIZA_CLIMA_ANITA' => filter_var(env('CLIENTE_SINCRONIZA_CLIMA_ANITA', false), FILTER_VALIDATE_BOOLEAN),
            'permitir_cuit_duplicado' => $permitirCuitDuplicado,
            // Etiquetas listado factura (VentasListadoEtiquetasSupport)
            'listado_etiqueta_transporte' => 'Transporte',
            'listado_etiqueta_transporte_plural' => 'Transportes',
            'listado_etiqueta_cantidad' => 'Pares',
            'listado_abreviatura_cantidad' => 'pares',
            'listado_columnas_cantidad' => 'cantidad',
        ];
}