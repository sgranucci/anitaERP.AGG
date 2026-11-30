# SIRCIP (COMARB) en anitaERP

Percepción unificada de Ingresos Brutos con padrón mensual único y DDJJ mensual en TXT.
Alcance actual: **El Bierzo, jurisdicción La Pampa (911), desde el 1/12/2026**, circuitos
**mostrador, facturación de pedidos y facturación de remitos**. Diseñado para sumar provincias
después sin tocar código (ver «Sumar otra provincia»).

Estado al 30/11/2026: implementado F1–F5 + controles. **Falta probar con una factura real
después del 1/12** y cerrar los puntos abiertos con Claudia (contador).

## 1. Cómo decide el motor (por factura)

Habilitación = `provincia.sircip_desde <= fecha factura` **y** `empresa_jurisdiccion_iibb.es_agente_percepcion = 1`
**y** `empresa_jurisdiccion_iibb.sircip = 1` (tilde por empresa y jurisdicción, en Configuración general →
matriz IIBB, columna «SIRCIP»). Solo se evalúa en los 3 circuitos (marca `sircip_circuito` que ponen
`FacturacionService`/`FacturacionController`). La jurisdicción es la de **entrega** (provincia del comprobante).

Padrón: el del período de la factura; si falta, el último cargado anterior (`SircipPercepcionService::periodoEfectivo`).

| Caso | Registro | Percepción |
|---|---|---|
| CUIT en padrón, letra ≠ A | tipo 1 | alícuota de la letra (A=0 … X=5 %) |
| CUIT en padrón, letra A (0 %) | tipo 2 (informativo, importe 0) | no suma al comprobante |
| Padrón + campo7 estado 2 (adherida sin alta) en la jurisdicción de entrega | + tipo 5 | sobretasa 1 % (`sircip_sobretasa_falta_alta`) |
| CUIT no está en padrón, entrega en jurisdicción adherida | tipo 4, CRC vacío | 2 % (`sircip_alicuota_no_inscripto`) |
| Jurisdicción no adherida / sin habilitar / DNI | fuera de SIRCIP | régimen anterior (padrones IIBB de siempre) |

`campo7` (25 dígitos): estado = dígito en posición `924 - jurisdicción` (0-based). 1 adherida+alta, 2 adherida sin alta (sobretasa),
3 adherida sin alta sin sobretasa, 4 no adherida+alta, 5 no adherida+no alta.
Base = neto gravado (igual que otras percepciones IIBB) menos el neto de artículos con `articulo.sin_percepcion_sircip = 1`
(bien de uso / insumo de fórmula; tilde en el ABM de artículos, form4).
Opción exento: parámetro `sircip_base_incluye_exento` (default **no**). Si Claudia lo pide, tildarlo en Configuración general.
La letra B del padrón se evalúa **antes** de `omitirPercepciones`: SIRCIP pisa la lógica vieja en su jurisdicción.

Leyendas (parámetros con `{jurisdiccion}`): «Percepción SIRCIP», «Percepción SIRCIP por falta de alta en …»,
«Percepción SIRCIP por no inscripto en …». La detección de renglones SIRCIP en libro IVA, impresión, asiento y
venibr es por texto: `SircipConceptoSupport::esConcepto` (contiene «SIRCIP»). No cambiar las leyendas sin
mantener esa palabra.

## 2. Persistencia

Tabla `venta_sircip` (modelo `Venta_Sircip`, auditable): una fila por registro DDJJ.
Columnas: venta_id, venta_impuesto_id, jurisdiccion, tipo_registro (1/2/4/5), periodo_padron, crc, alicuota_letra,
alicuota, base, importe, comprobante_original (17 car., solo NC).

- Factura: `VentaSircipSupport::grabar($ventaId, $conceptosTotales)` se llama tras crear los `venta_impuesto` en los 4 puntos de `FacturacionService`.
- **Nota de crédito (F4):** la NC prorratea los renglones de la factura origen (`NotaCreditoPercepcionIibbSupport`). Si el origen
  tiene filas `venta_sircip` (tipo 1/4/5), la NC graba las suyas copiando tipo/CRC/letra/período y guarda
  `comprobante_original = tipo(3)+letra+PV(5)+nro(8)` del original. Montos **positivos**; el signo lo aplica la DDJJ.
  Origen anterior al 1/12 (sin SIRCIP) → no se informa por SIRCIP.

## 3. Padrón

- Tabla `padron_sircip` (reemplazo por período). Cargado: **202612 (1.126.937 filas)** — es el borrador; Claudia/COMARB publican la versión final: **volver a subirla**.
- Carpeta de entrada: `/var/www/padrones/sircip` (bandeja con job `ImportarPadronSircipJob`, módulo de padrones IIBB). Copiar ahí el ZIP del mes.
- Comandos: `padron-sircip:import` (analiza; `--ejecutar` carga), `padron-sircip:alertar-faltante` (mail si falta; agendado), `padron-sircip:purge` (mensual).
- Si falta el padrón del período y no hay ninguno anterior, la factura va por el régimen viejo y se loguea un warning: **riesgo de rechazo por CRC faltante**.

## 4. DDJJ (F5)

```bash
php artisan sircip:ddjj --periodo=202612 --empresa=1            # control: registros, monto, avisos (solo lectura)
php artisan sircip:ddjj --periodo=202612 --empresa=1 --lineas   # ver las líneas del TXT
php artisan sircip:ddjj --periodo=202612 --empresa=1 --archivo  # escribe storage/app/sircip/ddjj/SIRCIP_DDJJ_AAAAMM_CUIT.zip
```

El portal pide **cantidad de registros** y **monto acumulado**: salen en el resumen (el monto es el percibido, NC en negativo).
Líneas de 17 campos separados por coma, CRLF, un TXT dentro del ZIP:
`CUIT cliente, CRC, dd/mm/aaaa, 1 (régimen), tipo registro, 0 (op. exceptuada), jurisdicción, tipo comprobante (1 factura / 2 ND / 102 NC),
letra, PV (entero), número (entero), monto sujeto, alícuota, monto percibido, comprobante original (NC), vacío, A`.
Mapeo del tipo/letra por `venta.codigo_afip` en `SircipComprobanteSupport`. Si hay **errores** (CUIT inválido, comprobante sin
equivalencia, NC sin original, CRC faltante) no se genera el ZIP. Los **avisos** (controles F6) no lo frenan: diferencias entre el
renglón SIRCIP de la factura y `venta_sircip`, y comprobantes a La Pampa sin detalle (otros circuitos / NC de facturas viejas).
**Pantalla:** Módulo Contable → Presentaciones a organismos → **SIRCIP DDJJ** (`contable/sircip-ddjj`, `SircipDdjjController`,
vista `contable/sircip_ddjj/index`). Elegís empresa y período, Consultar muestra cantidad de registros, monto acumulado, totales por tipo,
errores/controles y la grilla paginada; **Descargar ZIP** baja el archivo (solo si no hay errores). Menú y permisos
(`listar-sircip-ddjj`, `exportar-sircip-ddjj`) creados el 30/11 por la migración `2026_11_30_100000_menu_permiso_sircip_ddjj_elbierzo`
(solo El Bierzo; roles: los que tienen «Listar Libro IVA Digital»: administrador, Enc-admin, Enc-contaduría, Op-contaduria).
La consola sigue sirviendo. Sin PDF/Excel del listado: el entregable es el ZIP.

## 5. Parámetros (Configuración general → «Ingresos Brutos / SIRCIP»)

`sircip_alicuota_no_inscripto` (2), `sircip_sobretasa_falta_alta` (1), `sircip_leyenda_percepcion`, `sircip_leyenda_falta_alta`,
`sircip_leyenda_no_inscripto`, `sircip_base_incluye_exento` (no), `sircip_ddjj_nc_negativa` (sí). Mientras no estén grabados en
`parametro_sistema` rige el default (se ven en la pantalla). Config `.env`: bloque `PADRON_SIRCIP_*`/`config/padrones_iibb.php` (sircip).

## 6. Estado de la activación (BD de producción El Bierzo)

- `provincia` id 11 (La Pampa, jur. 911): `sircip_desde = 2026-12-01`.
- `empresa_jurisdiccion_iibb` id 5 (empresa 1, La Pampa): `sircip = 1`.
- Facturas anteriores al 1/12 no cambian. `venta_sircip` vacía hasta la primera factura.

## 7. Archivos

Servicios: `app/Services/Configuracion/{SircipPercepcionService,SircipDdjjService,ImpuestoService,PadronSircipCargaService}.php`,
`app/Services/Ventas/FacturacionService.php`.
Support: `app/Support/Configuracion/Sircip/{SircipConceptoSupport,SircipComprobanteSupport,SircipCampo7,SircipPadronLineaParser}.php`,
`app/Support/Configuracion/SircipVigenciaSupport.php`, `app/Support/Ventas/VentaSircipSupport.php`, `ParametroSistemaSupport`.
Pantalla: `SircipDdjjController`. Comandos: `sircip:simular`, `sircip:ddjj`, `padron-sircip:*`. Modelos: `Venta_Sircip`, `PadronSircip`, `Provincia` (sircip_desde).
Migraciones: `*_sircip_*` (padrón, provincia vigencia, venta_sircip, tildes empresa/artículo `2026_11_30_090000`).

## 8. Cómo probar / verificar desde la notebook

1. `php artisan sircip:simular --desde=2026-11-01 --hasta=2026-11-30 --empresa=1 --jurisdiccion=911 --detalle` — qué habría percibido SIRCIP sobre facturas de noviembre vs lo cobrado (solo lectura; usa el padrón 202612).
2. Primera factura real del 1/12 (cliente con CRC en padrón): verificar renglón «Percepción SIRCIP», libro IVA, asiento (cuenta por jurisdicción) y fila en `venta_sircip`.
3. NC sobre esa factura: fila con `comprobante_original` de 17 caracteres.
4. `php artisan sircip:ddjj --periodo=202612 --lineas`.
Pruebas hechas el 30/11 (transacción con rollback, sin dejar datos): motor con CUIT en padrón/no inscripto; NC con prorrateo
(`001A0001000007814`); DDJJ con factura + NC y ZIP. **No probado en vivo:** la opción exento y el flujo completo de facturación real.
Regla del repo: no correr `php artisan test`, no escribir en BD ni en Anita sin dry-run + OK.

## 9. Puntos abiertos (hablar con Claudia / COMARB)

1. Vencimiento de la DDJJ (la guía no lo confirma).
2. Códigos del tipo de comprobante de la DJ: asumidos 1 factura / 2 ND / 102 NC (ejemplos de la guía). Confirmar.
3. Signo de las NC: la guía dice negativo, el ejemplo muestra positivo → parámetro `sircip_ddjj_nc_negativa` (hoy negativo).
4. Exento en la base: parámetro `sircip_base_incluye_exento` (hoy no).
5. Padrón definitivo 202612: resubir por `/var/www/padrones/sircip` cuando se publique; y el de enero antes del 1/1 (alerta automática desde el día configurado).
6. Certificados de exclusión; clientes con DNI (sin CUIT) → régimen anterior.
7. Otros circuitos (POS, etc.) no evalúan SIRCIP: si hay facturas a La Pampa por ahí, el aviso del control las lista.
8. Confirmar con Contaduría si necesitan PDF/Excel de respaldo de la DDJJ (hoy solo ZIP + grilla en pantalla).

## 10. Sumar otra provincia

1. `provincia.sircip_desde` = fecha de entrada de esa jurisdicción (hoy columna; falta pantalla de provincias → hacerlo por BD con OK).
2. Tilde «SIRCIP» en la matriz IIBB de cada empresa para esa jurisdicción (pantalla).
3. Cuenta contable de la percepción por jurisdicción (ya existente en la matriz).
4. Cargar el padrón del mes (es único para todas las provincias).

Transcript del diseño: `/home/sergio/.cursor/projects/var-www-html-anitaERP/agent-transcripts/17114c8d-87e9-4330-89a3-eace5dd2b407/17114c8d-87e9-4330-89a3-eace5dd2b407.jsonl`.
