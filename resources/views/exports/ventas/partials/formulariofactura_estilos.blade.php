<style type="text/css">
    @page { margin: 8mm 8mm 8mm 8mm; }
    body { margin: 0; padding: 0; }
    table.table { width: 100%; border-collapse: collapse; }
    table.table td, table.table th { vertical-align: top; }
    table.table-sm td, table.table-sm th { padding: 3px 4px; }
    table.table-bordered, table.table-bordered td, table.table-bordered th { border: 1px solid #dee2e6; }
    table.table-striped tbody tr:nth-of-type(odd) { background-color: #f2f2f2; }
    table.borderless td, table.borderless th { border: 0 !important; }
    .page {
        background: white;
        box-sizing: border-box;
    }
    .factura-pagina {
        page-break-inside: auto;
    }
    .salto-pagina {
        page-break-before: always;
    }
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .factura-cabecera td { font-size: 13px; padding: 2px 4px; }
    .factura-empresa-nombre { font-size: 16px; }
    .factura-empresa-datos { margin: 2px 0 0 0; font-size: 12px; line-height: 1.2; }
    .factura-cabecera-comprobante { text-align: right; font-size: 16px; }
    .factura-cabecera-comprobante p { margin: 2px 0 0 0; font-size: 12px; }
    .factura-cabecera-letra { text-align: center; width: 80px; }
    .factura-cabecera-letra-remito { width: 170px; }
    .factura-codigo-tipo { font-size: 11px; font-weight: bold; }
    .factura-bloque-cliente-admin td { font-size: 13px; padding: 2px 4px; }
    .factura-bloque-cliente-admin p { margin: 2px 0 0 0; line-height: 1.2; }
    .factura-cliente-der { text-align: right; }
    /* El Bierzo: mismo gris del thead de la grilla de artículos (#e8e8e8). */
    table.factura-cliente-nombre-gris {
        width: 100%;
        border-collapse: collapse;
        margin: 0 0 2px 0;
    }
    table.factura-cliente-nombre-gris td {
        background-color: #e8e8e8;
        padding: 3px 4px;
        font-size: 13px;
        vertical-align: middle;
    }
    .factura-continua { font-size: 11px; text-align: right; margin: 4px 0 0 0; }
    /* Totales + QR/CAE juntos: si no entran, bajan enteros (no QR huérfano). */
    .factura-pie-bloque { page-break-inside: avoid; page-break-before: avoid; break-inside: avoid; }
    table.tabla-totales-importes { page-break-inside: avoid; page-break-before: avoid; }
    tr.fila-transporte td { background-color: #e9ecef; font-size: 12px; padding: 4px 6px; }
    .factura-pie-cai, .factura-pie-cae { font-size: 13px; text-align: right; white-space: nowrap; }
    .factura-valor-asegurado {
        font-size: 13px;
        text-align: right;
        margin: 8px 0 4px 0;
        font-weight: bold;
    }
    .factura-pie-leyendas { font-size: 9px; }
    table.factura-forma-pago { margin: 0; font-size: 12px; }
    .factura-leyenda { font-size: 16px; line-height: 1.3; margin: 4px 0 0 0; }
    table.tabla-items-factura {
        border-collapse: collapse;
        width: 100%;
        font-size: 12px;
        margin: 4px 0 0 0;
    }
    table.tabla-items-factura thead { display: table-row-group; }
    table.tabla-items-factura tr:nth-child(even) { background-color: #f2f2f2; }
    table.tabla-items-factura tr.tabla-items-head td {
        font-weight: bold;
        background-color: #e8e8e8;
    }
    table.tabla-items-factura tr.fila-totales-items td {
        background-color: #e9ecef;
        border: 1px solid #dee2e6;
    }
    .factura-totales-wrap {
        width: 100%;
        text-align: right;
        margin-top: 4px;
    }
    /* Anita: globo TOTAL KILOS a la izquierda del bloque de importes. */
    table.factura-totales-con-kilos {
        width: 100%;
        border-collapse: collapse;
        margin-top: 4px;
    }
    table.factura-totales-con-kilos > tbody > tr > td {
        border: none !important;
        vertical-align: top;
        padding: 0;
    }
    .factura-totales-kilos-celda {
        width: 52%;
        text-align: left;
        padding-right: 10px !important;
    }
    .factura-totales-importes-celda {
        width: 48%;
        text-align: right;
    }
    table.factura-caja-total-kilos {
        border-collapse: collapse;
        width: 180px;
        margin-top: 2px;
        border: 1px solid #dee2e6;
    }
    table.factura-caja-total-kilos td {
        border: none !important;
        text-align: center;
        padding: 0;
        vertical-align: middle;
    }
    table.factura-caja-total-kilos td.etiq {
        background-color: #e8e8e8;
        border-bottom: 1px solid #dee2e6 !important;
        font-size: 11px;
        font-weight: bold;
        letter-spacing: 0.5px;
        padding: 4px 8px;
    }
    table.factura-caja-total-kilos td.valor {
        background-color: #f7f7f7;
        font-size: 18px;
        font-weight: bold;
        padding: 6px 8px 7px 8px;
    }
    table.tabla-totales-importes {
        width: auto !important;
        max-width: 100%;
        margin-left: auto;
        border-collapse: collapse;
        font-size: 16px;
    }
    table.tabla-totales-importes td,
    table.tabla-totales-importes th {
        padding: 3px 8px;
        vertical-align: middle;
    }
    table.tabla-totales-importes tr.fila-total-final td {
        background-color: #e9ecef;
        border: 1px solid #dee2e6;
    }
    .factura-letra-caja {
        border: 1px solid #000;
        width: 42px;
        height: 42px;
        text-align: center;
        vertical-align: middle;
        font-size: 22px;
        font-weight: bold;
        line-height: 42px;
        margin: 0 auto 2px auto;
    }
    .factura-pie-fiscal td {
        vertical-align: top;
        padding: 4px 6px;
    }
    .factura-pie-qr {
        width: 100px;
        vertical-align: bottom;
        padding-right: 8px;
    }
    table.factura-bloque-cliente-admin thead th,
    table.factura-remito-caja-admin th {
        border: none !important;
    }
    table.factura-bloque-cliente-admin thead th {
        padding: 3px 4px;
        vertical-align: top;
    }
    table.factura-bloque-cliente-admin p,
    table.factura-bloque-cliente-admin strong {
        margin: 0;
        padding: 0;
        line-height: 1.25;
    }
    table.factura-cabecera-admin tr.factura-cabecera-admin-linea th {
        border: none !important;
        border-bottom: 1px solid #000 !important;
        padding: 0;
        height: 0;
        line-height: 0;
        font-size: 0;
    }
    table.factura-linea-cliente-admin {
        width: 100%;
        border-collapse: collapse;
        margin: 0;
    }
    table.factura-linea-cliente-admin tr.factura-linea-cliente-admin-fila th {
        border: none !important;
        border-bottom: 1px solid #000 !important;
        padding: 0;
        height: 0;
        line-height: 0;
        font-size: 0;
    }
    table.factura-remito-caja-admin {
        width: 100%;
        border-collapse: collapse;
        margin: 0;
        border-top: 1px solid #000;
        border-bottom: 1px solid #000;
    }
    table.factura-remito-caja-admin th {
        padding: 3px 4px;
        font-weight: normal;
        font-size: 16px;
        line-height: 1.25;
    }
    table.tabla-items-factura.factura-items-debajo-remito {
        margin-top: 6px !important;
    }
    table.tabla-items-factura.factura-items-debajo-cliente {
        margin-top: 5px !important;
    }
    .factura-cuerpo-sin-gap {
        margin: 0;
        padding: 0;
    }
    .factura-cuerpo-sin-gap table.table {
        margin-bottom: 0 !important;
    }
    table.factura-cabecera-admin thead th {
        border: none !important;
    }
    .factura-remito-no-valido {
        font-size: 13px;
        font-weight: bold;
        color: #1a1a1a;
        margin: 8px 0 0 0;
        line-height: 1.25;
        text-align: center;
    }
    table.factura-remito-banda {
        width: 100%;
        border-collapse: collapse;
        margin: 6px 0 4px 0;
    }
    table.factura-remito-banda td {
        border: 2px solid #000;
        background-color: #d0d0d0;
        text-align: center;
        padding: 4px 8px 5px 8px;
        line-height: 1.15;
    }
    table.factura-remito-banda .titulo {
        font-size: 16px;
        font-weight: bold;
        letter-spacing: 1px;
    }
    table.factura-remito-banda .aviso {
        font-size: 11px;
        font-weight: bold;
        margin-top: 1px;
    }
    table.tabla-items-factura tr.tabla-items-head-remito td {
        background-color: #a6a6a6;
        border-top: 3px double #000;
        border-bottom: 3px double #000;
        font-weight: bold;
    }
    table.factura-remito-transporte {
        width: 100%;
        border-collapse: collapse;
        margin-top: 6px;
        border: 1px solid #000;
        font-size: 12px;
        line-height: 1.25;
    }
    table.factura-remito-transporte td {
        vertical-align: top;
        padding: 4px 8px;
        border: none;
    }
    table.factura-remito-pie-grid {
        width: 100%;
        border-collapse: collapse;
        margin-top: 4px;
    }
    table.factura-remito-pie-grid > tbody > tr > td {
        vertical-align: top;
        padding: 0;
        border: none;
    }
    .factura-remito-pie-izq { width: 52%; padding-right: 10px !important; }
    .factura-remito-pie-der { width: 48%; }
    table.tabla-medidas-remito-ferli {
        width: auto;
        border-collapse: collapse;
        margin: 0;
        font-size: 9px;
    }
    table.tabla-medidas-remito-ferli th,
    table.tabla-medidas-remito-ferli td {
        border: 1px solid #999;
        padding: 1px 3px;
        text-align: center;
        min-width: 16px;
    }
    table.tabla-medidas-remito-ferli th {
        background: #e9ecef;
        font-weight: bold;
    }
</style>
