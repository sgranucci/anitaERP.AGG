<?php

/*
|--------------------------------------------------------------------------
| Migraciones que chocan con la facturación
|--------------------------------------------------------------------------
|
| Un ALTER pide la tabla entera. Con cajas facturando se cruza con la emisión y MySQL
| corta una de las dos: el 17/12 y el 24/12/2026 cortó la factura, con el CAE ya otorgado.
|
| Fuera de la ventana se frenan solo las migraciones que tocan estas tablas (o las tablas
| a las que apuntan sus claves foráneas). El resto se aplica siempre.
|
*/

return [

    'habilitado' => filter_var(env('MIGRACIONES_FACTURACION_FRENO', true), FILTER_VALIDATE_BOOLEAN),

    /** Franja con menos facturas. */
    'desde' => env('MIGRACIONES_FACTURACION_DESDE', '06:00'),
    'hasta' => env('MIGRACIONES_FACTURACION_HASTA', '09:00'),

    /** Segundos que un ALTER espera la tabla antes de rendirse (MySQL trae un año por defecto). */
    'espera_lock_segundos' => max(1, (int) env('MIGRACIONES_ESPERA_LOCK', 10)),

    /** Tablas que escribe la emisión de gastronomía, estacionamiento y canjes. */
    'tablas' => [
        'venta', 'venta_emision', 'venta_emision_tag_valor', 'venta_impuesto', 'venta_exportacion',
        'venta_gastronomia_emision', 'venta_gastronomia_nc_origen', 'venta_estacionamiento_emision',
        'venta_serie_numerador', 'venta_anita_replica', 'sistema_numerador',
        'articulo_movimiento', 'articulo_saldo_deposito',
        'cobranza', 'cobranza_comprobante', 'cobranza_estado', 'cobranza_retencion',
        'caja_movimiento', 'caja_movimiento_cuentacaja', 'caja_movimiento_estado',
        'asiento', 'asiento_movimiento',
        'cliente_cuentacorriente', 'cliente_cuentacorriente_aplicacion',
        'cuenta_gastronomia', 'cuenta_gastronomia_linea',
        'cuenta_estacionamiento', 'cuenta_estacionamiento_linea', 'ticket_estacionamiento',
        'canje_marketing_entrega_gastronomia', 'categoriafidelidad_entrega_gastronomia',
        'ticketcanje_gastronomia', 'tickettarjeta_gastronomia',
        'waitry_comanda_envio', 'waitry_sync_status_pos',
        'configuracion_puntoventa_gastronomia', 'configuracion_puntoventa_estacionamiento',
        'jornada_gastronomia', 'jornada_estacionamiento',
        'turno_operativo_gastronomia', 'turno_operativo_estacionamiento',
        'arca_caea', 'audits',
    ],
];
