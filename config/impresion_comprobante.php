<?php

return [
    'nas_raiz' => env('IMPRESION_NAS_RAIZ', '/NAS'),
    'nas_comprobantes' => env('IMPRESION_NAS_COMPROBANTES', '/NAS/ComprobantesPDF'),
    'nas_facturas' => env('IMPRESION_NAS_FACTURAS', '/NAS/ComprobantesPDF/Facturas'),
    'nas_notas_debito' => env('IMPRESION_NAS_NOTAS_DEBITO', '/NAS/ComprobantesPDF/Notas_De_Debito'),
    'nas_notas_credito' => env('IMPRESION_NAS_NOTAS_CREDITO', '/NAS/ComprobantesPDF/Notas_De_Credito'),
    'nas_remitos' => env('IMPRESION_NAS_REMITOS', '/NAS/ComprobantesPDF/Remitos'),
    'nas_pedidos' => env('IMPRESION_NAS_PEDIDOS', '/NAS/ComprobantesPDF/Pedidos'),
    'cron_hora' => env('IMPRESION_REINTENTO_HORA', '06:20'),
    'cron_max_intentos' => (int) env('IMPRESION_REINTENTO_MAX', 8),
    'script_nas' => env('IMPRESION_NAS_SCRIPT', base_path('bin/archivar-comprobante-nas.sh')),
    // Copias de papel de una sesión que van a la misma impresora: un solo trabajo CUPS (PDF unido).
    // Por socket:9100 CUPS cierra el trabajo al enviar; si el siguiente llega mientras la impresora
    // procesa el anterior, la impresora puede descartarlo (factura perdida antes de los remitos).
    'papel_trabajo_unico' => filter_var(env('IMPRESION_PAPEL_TRABAJO_UNICO', true), FILTER_VALIDATE_BOOLEAN),
    // Hoja que se pide a CUPS (A4 | Letter | cola = default de la cola en lpoptions).
    'papel_media' => env('IMPRESION_PAPEL_MEDIA', 'A4'),
    // Excepciones por cola, "COLA=Letter,OTRA=cola". Una impresora cargada con otra hoja retiene el trabajo.
    'papel_media_colas' => env('IMPRESION_PAPEL_MEDIA_COLAS', ''),
];
