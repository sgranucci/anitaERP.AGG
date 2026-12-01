# SIRCIP: informe de decisiones y pendientes

Actualizado el 1/12/2026. Alcance: El Bierzo, entregas en La Pampa (911), desde el 1/12/2026,
circuitos mostrador, facturación de pedidos y facturación de remitos.

## 1. Decisiones tomadas

### Alcance y reglas de cálculo

| # | Tema | Decisión |
|---|---|---|
| 1 | Vigencia | Facturas emitidas desde el 1/12/2026 (por fecha de emisión). |
| 2 | Período del padrón | Se usa el padrón del mes de la factura (202612 para diciembre). El de cada mes tiene que estar cargado antes del día 1. Ya implementado. |
| 3 | Padrón faltante | No aplica por ahora: el padrón de diciembre está cargado. |
| 4 | Entrega fuera de La Pampa con CUIT en padrón | Validado (opción A). SIRCIP no se percibe si la jurisdicción de entrega no está adherida (Buenos Aires, Neuquén, Río Negro y las demás). Siguen con su régimen propio. Ya implementado (`no_adherida`). Se aparta de la regla 1 de la guía, que no distingue por entrega. |
| 4b | No inscriptos en La Pampa | Alícuota de 2% (antes 2,5% fijo). Validado. Está en la guía como Regla 3 (No Inscripto): CUIT fuera del padrón y entrega en jurisdicción adherida. |
| 5 | Letra B con CUIT en padrón | Percibe SIRCIP. Cambia la regla vieja, que omitía IIBB en letra B. |
| 6 | Sobretasa con letra A | Según la guía: CUIT con jurisdicción de entrega en estado 2 (adherida sin alta) recibe sobretasa del 1%. Con letra A, la sobretasa es el total (1%). Con las demás letras, se suma a la alícuota de la letra. Ya implementado. Confirmado por Sergio; falta validar con Claudia. |
| 7 | Cuenta contable | La misma que está configurada hoy por jurisdicción. Validado. |
| 8 | Bien de uso e insumo | Tilde en el ABM de artículos. Quedan en cero. |
| 9 | Base | Neto antes de impuestos, sin los artículos marcados como bien de uso o insumo. |
| 10 | Exento en la base | Apagado (parámetro `sircip_base_incluye_exento`). Se activa si Claudia lo pide. |
| 11 | Letra de la factura | No decide la percepción: decide la letra del padrón. |
| 12 | Clientes sin CUIT | No se factura: El Bierzo no vende a consumidores finales. |
| 13 | Mipyme y certificados de exclusión | Vale lo que dice el padrón, para todos los clientes. |
| 14 | Clientes sin CUIT (DNI) | Van por el régimen anterior. |

### Notas de crédito y DDJJ

| # | Tema | Decisión |
|---|---|---|
| 15 | Anulación parcial | Según Claudia, la NC reduce la percepción solo en anulación total. La guía no lo limita. Falta verificar en el código. |
| 16 | Plazo de la NC | Desde la fecha de la factura original. |
| 17 | NC sobre factura anterior al 1/12 | No se informa por SIRCIP. |
| 18 | Signo de las NC en la DDJJ | Negativo, como indica la guía. Si el portal da error, se revisa. |
| 19 | Códigos de comprobante | Factura (1), ND (2) y NC (102). FCE, NDE y NCE se informan como esos tres. Ya implementado. |
| 20 | CRC de devolución (campo 16) | Queda vacío en las NC. El CRC que va es el de la factura original (campo 15 de la guía). |
| 21 | Presentación de la DDJJ | La presenta Claudia. El sistema genera el TXT y, además, PDF y Excel como respaldo. |
| 22 | Permisos del proceso de DDJJ | Igual que hoy. Todo lo configurable se edita en pantalla. |
| 23 | Cuenta de la DDJJ | Ver punto 7. |

### Alcance del 1/12 y otros

| # | Tema | Decisión |
|---|---|---|
| 24 | Empresas | Solo El Bierzo por ahora. |
| 25 | Circuitos | Solo mostrador, facturación de pedidos y facturación de remitos. POS, Tiendanube y Mercado Libre van sin SIRCIP. |
| 26 | Otras provincias | Mismo criterio y misma pantalla cuando se sumen. |
| 27 | Leyendas | Se mantienen las actuales. |

## 2. Pendientes

### Para Claudia (confirmar por escrito)

| # | Tema | Qué falta |
|---|---|---|
| B | Sobretasa (punto 6) | Validar la regla y su alcance: aplica a 87% de los registros del padrón para La Pampa. Confirmar que es lo esperado. |
| D | Anulación parcial (punto 15) | Confirmar que la NC parcial no reduce la percepción. |
| E | Vencimiento de la DDJJ | Fecha del primer vencimiento. Hoy no está definida. |
| F | Exento (punto 10) | Si lo quiere incluir en la base. Hoy está apagado. |

### Para la dirección (decisiones con impacto)

| # | Tema | Qué falta |
|---|---|---|
| G | Impacto en La Pampa | Los no inscriptos pasan de 2,5% a 2% (validado). Los clientes del padrón pasan de 2,5% fijo a su letra más la sobretasa de 1% si La Pampa figura como adherida sin alta (estado 2). En el padrón de diciembre eso aplica a 980.533 de 1.128.160 registros (87%). Un cliente con letra A y estado 2 paga 1% (antes 2,5%). Con letra A y estado 1 no paga nada (antes 2,5%). Hay que recalcular el impacto con la simulación de noviembre, porque el número de 9 facturas del informe anterior no contempla bien la sobretasa. |
| H | Prioridad padrón/descarte en La Pampa | Decidir si se cambia de descarte→padrón a padrón→descarte. Para facturas SIRCIP no aplica. Solo afecta al régimen anterior. |

### Para nosotros (implementación y verificación)

| # | Tema | Qué falta |
|---|---|---|
| I | PDF y Excel de la DDJJ | Pedidos. Falta implementarlos. |
| J | Padrón de diciembre | Confirmar si el cargado (202612) es el definitivo. Si no, resubir cuando se publique. Mismo caso con el de enero, antes del 1/1. |
| K | NC parcial en el código | Verificar que una NC parcial no reduzca la percepción SIRCIP (punto 15). |
| L | Primera factura real | Revisar la primera factura del 1/12 (pedidos, remitos y mostrador) junto con Claudia: renglón SIRCIP, libro IVA, asiento y `venta_sircip`. Todavía no se probó el flujo completo de emisión ni la impresión del PDF. |

## 3. Referencias

- Ejemplos de ventas a entregas no adheridas: `docs/sircip/pendientes_claudia.md`, punto A.
- Documentación técnica y procedimientos: `docs/sircip/README.md`.
