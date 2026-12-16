# Auditor deuda vs ficha — delta conjunto (C.Ferli SA)

Bitácora del control diario `compras:auditar-deuda-ficha-proveedor`  
Empresa **1 — C.Ferli SA** · expresión **origen** · tabla `proveedor_deuda_mayor_delta`

El número que se controla es el **delta conjunto** = delta proveedores + delta anticipos  
(`mayor − deuda` por cuenta, en pesos, signo del mayor).

### I/E sobre cuentas controladas (desde 21/11/2026)

Los asientos de **ingresos/egresos** (`asiento.caja_movimiento_id`) **no entran** en el mayor del delta, salvo los que llevan `pagoproveedor_id` (OPA/OPP): desde 01/12/2026 esos sí entran porque generan CC (ver bitácora AGG, alerta 01/12).  
Si imputan una cuenta controlada (p. ej. `211100002 PROVEEDORES DEL EXTERIOR`) se listan en el mail como aviso aparte para administración. No disparan el salto del conjunto.

---

## Alerta 16/12/2026 — falso positivo: recontabilizar (baja física + alta)

Mail: **ALERTA (delta 368.672,56)**. Ficha deuda vs ficha: **cuadrada** (0). Sin I/E.

| | 15/12/2026 | 16/12/2026 | Variación real |
|---|---:|---:|---:|
| Delta proveedores | 301.304.983,72 | 301.304.983,72 | 0,00 |
| Delta anticipos | 1.983.668,97 | 1.983.668,97 | 0,00 |
| **Delta conjunto** | **303.288.652,69** | **303.288.652,69** | **0,00** |

El piso absoluto **no se movió**. La variación del mail era un falso positivo del sensor.

### Origen (15/12, usuaria Romina)

Corrección de número de factura: descontabilizar (borra **físicamente** asiento + CC) y volver a contabilizar (asiento + CC nuevos, mismo importe).

| Proveedor | Corrección | Importe |
|---|---|---:|
| SUELAS INTEGRALES S.A. | A-3-25491 → A-3-25493 (cp 32283) | 326.166,46 |
| SAN LHO SRL (PINHO) | A-3-23776 → A-3-23778 (cp 32521) | 42.506,10 |
| **Total = alerta** | | **368.672,56** |

### Causa en código

El sensor reconstruía el mayor anterior como `mayor_hoy − asientos_creados_después_del_snap`. Al ser la baja **física**, el asiento viejo ya no existe para restarlo: solo contaba el alta → salto falso. Mismo patrón que Crown 15/12.

### Corrección (código, 16/12/2026)

`ProveedorDeudaMayorDeltaSupport`: la variación pasa a ser **delta de hoy − delta guardado del snapshot anterior** (igual que el auditor de clientes). Un create+delete con el mismo importe ya no mueve el conjunto.

**Base vigente:** sigue **303.288.652,69** (03/12/2026).

---

## Alerta 07/12/2026 — falso positivo: deuda del delta en 0 (código proveedor vacío)

Mail: **ALERTA (delta 65.993.581,24)**. Ficha deuda vs ficha: **cuadrada** (0). Sin I/E.

| | 06/12/2026 | 07/12/2026 (bug) | Variación |
|---|---:|---:|---:|
| Deuda 211100001 | 73.800.609,69 | **0,00** | −73.800.609,69 |
| Deuda 114110001 | −7.807.028,45 | **0,00** | +7.807.028,45 |
| Mayor (ambas + exterior) | sin cambio | sin cambio | 0 |
| **Delta conjunto** | **303.288.652,69** | **369.282.233,93** | **+65.993.581,24** |

La variación = deuda neta que el delta dejó de ver (`73.800.609,69 − 7.807.028,45`).

### Causa

Commit `8065d3ec6` (06/12): `esDeudaAbierta` empezó a llamar `esProveedorSinDeuda(proveedor_codigo)`.  
`ProveedorDeudaMayorDeltaSupport::deudaPorCuenta` armaba la fila **sin** `proveedor_codigo` → string vacío → se trataba como OPV fantasma y se excluía **toda** la deuda. El cuadre ficha sí manda el código, por eso quedó en 0 diferencias.

### Corrección (código)

1. `deudaPorCuenta` pasa `proveedor_codigo` desde `proveedores.codigo`.
2. `esProveedorSinDeuda('')` deja de ser “sin deuda” (vacío = no informado; fantasma sigue siendo `0` / `000000`).

Tras el fix, la deuda al 07/12 vuelve a coincidir con el snapshot del 06/12.  
**Regenerado** 07/12/2026 con `compras:auditar-deuda-ficha-proveedor --empresa=1 --fecha=2026-12-07 --sin-mail` → **OK / estable**. Conjunto **303.288.652,69** (igual al 06/12 / base del 03/12).

---

## Alerta 03/12/2026 — I/E Adriana cierre de cambio (PALMIARTE / MOULD); se acepta nuevo delta

Mail: **ALERTA (I/E 2)**. Ficha deuda vs ficha: **cuadrada** (0).

| | 02/12/2026 | 03/12/2026 | Variación |
|---|---:|---:|---:|
| Delta proveedores | 301.616.983,41 | 301.346.983,41 | **−270.000,00** |
| Delta anticipos | 1.941.669,28 | 1.941.669,28 | 0,00 |
| **Delta conjunto** | **303.558.652,69** | **303.288.652,69** | **−270.000,00** |

La variación del conjunto está toda en **211100001 PROVEEDORES** (delta −52.697.171,29 → −52.967.171,29). Exterior y anticipos sin cambio de delta. Los I/E de abajo no entran al mayor del delta.

### I/E sobre cuentas controladas

Usuario **adriana**, fecha contable **02/12**, alta **02/12** (~10:22 y 10:33). Tipo **EGR** · **sin** `pagoproveedor_id` ni proveedor en cabecera · cuenta **211100002 PROVEEDORES DEL EXTERIOR**.

| I/E | cm | Asiento | Detalle | Efecto mayor |
|---|---|---|---|---:|
| EGR 78088 | 112622 | 188068 / 432221 | PALMIARTE - CIERRE DE CAMBIO | −14.752.564,10 |
| EGR 78089 | 112626 | 188072 / 432225 | MOULD CIERRE DE CAMBIO | −71.615.858,40 |
| **Total** | | | | **−86.368.422,50** |

Asientos: Haber exterior + Debe `111200014 BANCO PROVINCIA BUENOS AIRES` + gastos bancarios ext. + diferencia de cambio (cotiz. 1560). Mismo patrón I/E puro que 02/12 y 21/11.

### Lectura

- **No era descuadre de ficha.**
- Los I/E quedan fuera del mayor del delta; solo avisan a administración.
- Se **acepta** el delta conjunto **303.288.652,69** como base vigente al **03/12/2026**.

---

## Alerta 02/12/2026 — I/E Adriana contra exterior (MOULD); delta estable

Mail: **ALERTA (I/E 2)**. Ficha deuda vs ficha: **cuadrada** (0). Delta conjunto: **estable** vs 01/12 (variación 0,00).

| | 01/12/2026 | 02/12/2026 | Variación |
|---|---:|---:|---:|
| Delta proveedores | 301.616.983,41 | 301.616.983,41 | 0,00 |
| Delta anticipos | 1.941.669,28 | 1.941.669,28 | 0,00 |
| **Delta conjunto** | **303.558.652,69** | **303.558.652,69** | **0,00** |

### I/E sobre cuentas controladas

Usuario **adriana**, fecha contable **24/11**, alta **01/12** (~11:06 y 11:23). Tipo I/E (CIM) listado como OPP en el mail · **sin** `pagoproveedor_id` ni proveedor en cabecera · cuenta **211100002 PROVEEDORES DEL EXTERIOR**.

| I/E | cm | Asiento | Detalle | Efecto mayor |
|---|---|---|---|---:|
| 46479 | 112405 | 187800 / 431953 | MOULD IND.DE MATRIZES LTDA | 24.464.435,60 |
| 46480 | 112416 | 187813 / 431966 | MOULD IND DE MATRIZES LTA | 48.294.438,00 |
| **Total** | | | | **72.758.873,60** |

Asientos: 46479 = Haber exterior + Debe IVA/percepciones/retenciones/gastos importación; 46480 = Haber exterior + Debe `115000007 MERCADERIA DE REVENTA FERLI`.

Quedan fuera del mayor del delta (I/E puros) y solo avisan a administración. Mismo patrón que la alerta 21/11.

### Lectura

- **No era descuadre de ficha ni salto de conjunto.**
- Se **acepta** el delta conjunto **303.558.652,69** como base vigente al **02/12/2026** (igual al post-corrección del 25/11).

---

## Alerta 25/11/2026 — aplicación OPA a FAS con Debe en gasto (no en proveedores)

| | 24/11/2026 | 25/11/2026 | Variación |
|---|---:|---:|---:|
| Delta proveedores | 301.616.983,41 | 301.873.783,41 | **+256.800,00** |
| Delta anticipos | 1.941.669,28 | 1.941.669,28 | 0,00 |
| **Delta conjunto** | **303.558.652,69** | **303.815.452,69** | **+256.800,00** |

Ficha deuda vs ficha: **cuadrada** (0 diferencias). La alerta del mail fue solo por el delta.

### Cuenta que movió el conjunto

Solo **211100001 PROVEEDORES** — el mayor creció 256.800 más que la deuda:

| | 24/11 | 25/11 | Variación |
|---|---:|---:|---:|
| Deuda | 93.195.385,64 | 118.357.930,01 | +25.162.544,37 |
| Mayor | 40.498.214,35 | 65.917.558,72 | +25.419.344,37 |
| Delta | −52.697.171,29 | −52.440.371,29 | **+256.800,00** |

### Origen (24/11, usuaria Romina)

Se aplicaron 4 OPA (anticipo) a FAS de servicios. La CC bajó la deuda de proveedores; el asiento de aplicación **no debitó 211100001** sino la cuenta de gasto (`cuentacontablecompra_id` del proveedor). El Haber sí fue a `114110001 ANTICIPO PROVEEDORES`.

| FAS | Proveedor | OPA | Asiento app | Debe (mal) | Importe |
|---|---|---|---|---|---:|
| C-3-218 (cp 32331) | CEPEDA ARIEL HERNAN | 1-77757 | 186324 / 430477 | 512000019 SERVICIOS DE PRODUCCION | 49.800,00 |
| C-1-129 (cp 32333) | DUARTE VILLALBA JOSE DOMINGO | 1-77758 | 186325 / 430478 | 512000019 SERVICIOS DE PRODUCCION | 56.400,00 |
| C-1-200 (cp 32334) | GONZALEZ LUIS ARIEL | 1-77759 | 186328 / 430481 | 512000000 GASTOS DE PRODUCCION | 49.600,00 |
| C-2-226 (cp 32332) | JUAN BAUTISTA RUIZ | 1-77760 | 186329 / 430482 | 512000019 SERVICIOS DE PRODUCCION | 101.000,00 |
| **Total = variación del conjunto** | | | | | **256.800,00** |

Las FAS sí habían acreditado proveedores (mayor + deuda). Al aplicar el anticipo, la deuda CC se canceló y el mayor de proveedores quedó. Efecto: gasto duplicado + hueco mayor − deuda en 211100001.

### Causa en código

`ProveedorCuentacorrienteCuentaApImputadaSupport::codigosCuentasCandidatas` incluye `cuentacontablecompra_id`. Al leer el asiento de la FAS (Debe gasto + Haber proveedores) toma primero el gasto como “cuenta AP imputada”. `ProveedorCuentacorrienteAplicacionAsientoService` arma entonces Debe gasto / Haber anticipo en vez de Debe proveedores / Haber anticipo.

### Corrección (25/11/2026)

1. **Datos:** líneas Debe de los asientos **186324, 186325, 186328, 186329** → `cuentacontable_id` **209 (211100001)**; Haber anticipos sin cambio. Resync `ctamov` Anita.
2. **Código:** `ProveedorCuentacorrienteCuentaApImputadaSupport` ya no incluye `cuentacontablecompra_id` entre candidatas de AP.

Tras la corrección: delta 209 = −52.697.171,29 · **delta conjunto = 303.558.652,69** (igual al 24/11). Auditor `--sin-mail` al 25/11: **OK**, estable.

### Lectura

- **No era descuadre de ficha.**
- **Sí era hueco mayor − deuda** por asiento de aplicación mal imputado (Debe gasto en vez de proveedores).

---

## Alerta 21/11/2026 — I/E OPP (Adriana) no deben mover el conjunto

Ficha deuda vs ficha: **cuadrada** (0). Mail en rojo solo por delta conjunto (+131.177.197,28), todo en **211100002**.

Origen: 4 I/E tipo OPP (cm 110944–110947 / nros 46430–46433), usuario **adriana**, 20/11 ~17:05–17:17, medio cuentacaja `2000 PROVEEDORES DEL EXTERIOR`, **sin** `pagoproveedor_id` ni renglón de CC. Asientos 185956–185959 (Haber exterior + Debe cuero/plantillas/mercadería).

Con el filtro de I/E: esos movimientos **salen del delta** y figuran en la sección «Ingresos / egresos sobre cuentas controladas».

---

## Base vigente (aceptada)

| Corte | Delta proveedores | Delta anticipos | **Delta conjunto** |
|---|---:|---:|---:|
| **03/12/2026** | 301.346.983,41 | 1.941.669,28 | **303.288.652,69** |

Detalle por cuenta al 03/12/2026:

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211100001 PROVEEDORES | 91.489.368,12 | 38.522.196,83 | −52.967.171,29 |
| 211100002 PROVEEDORES DEL EXTERIOR | 0,00 | 354.314.154,70 | 354.314.154,70 |
| 114110001 ANTICIPO PROVEEDORES | −7.807.028,45 | −5.865.359,17 | 1.941.669,28 |

Si el conjunto no se mueve más de ±1,00, el mail queda en verde (ficha OK). Un I/E puro sobre cuenta controlada sigue pintando ALERTA aunque el delta esté estable.

Base anterior aceptada: **02/12/2026** = 303.558.652,69 (igual al post-corrección OPA→FAS del 25/11). El 03/12 baja **270.000** en `211100001` y se acepta el nuevo número.

---

## Alerta 15/11/2026 — no es salto nuevo (catch-up ANDINA)

| | Snapshot cron 14/11 07:50 | 15/11/2026 | Variación |
|---|---:|---:|---:|
| Delta proveedores | 312.454.414,72 | 312.720.614,72 | +266.200,00 |
| Delta anticipos | 1.941.669,28 | 1.941.669,28 | 0,00 |
| **Delta conjunto** | **314.396.084,00** | **314.662.284,00** | **+266.200,00** |

Ficha deuda vs ficha: **cuadrada** (0 diferencias). La alerta del mail fue solo por el delta.

### Cuenta que movió el conjunto

Solo **211100001 PROVEEDORES** — el mayor subió 266.200 (deuda sin cambio):

| | Cron 14/11 | 15/11 | Variación |
|---|---:|---:|---:|
| Deuda | 203.569.131,95 | 203.569.131,95 | 0,00 |
| Mayor | 150.335.760,66 | 150.601.960,66 | +266.200,00 |
| Delta | −53.233.371,29 | −52.967.171,29 | **+266.200,00** |

### Origen

Es la corrección de FAC A-1-100 ANDINA documentada el 14/11 (línea Haber mov **587688** → cuenta **211100001**). El cron del 14/11 midió **antes** de esa corrección; el del 15/11 midió **después**. El número del 15/11 coincide con la base ya aceptada post-ANDINA.

### Lectura

- **No es descuadre de ficha** ni un hueco nuevo.
- **No hay movimiento operativo del 14→15** distinto de esa corrección.
- El conjunto **314.662.284,00** se **reafirma como base vigente** al 15/11/2026.

---

## Salto documentado: 13/11 → 14/11/2026 (despachos importación)

| | 13/11/2026 | 14/11 cron (antes ANDINA) | 14/11 (después ANDINA) |
|---|---:|---:|---:|
| Delta proveedores | 137.018.079,72 | 312.454.414,72 | 312.720.614,72 |
| Delta anticipos | 1.941.669,28 | 1.941.669,28 | 1.941.669,28 |
| **Delta conjunto** | **138.959.749,00** | **314.396.084,00** | **314.662.284,00** |

Variación cron 13→14: **+175.436.335,00** (exterior +175.702.535 y locales −266.200 por FAC ANDINA mal imputada). Tras corregir ANDINA: variación **+175.702.535,00** · solo **211100002**.

Ficha deuda vs ficha: **cuadrada** (0 diferencias). La alerta del mail fue solo por el delta.

### Cuenta que movió el conjunto (aceptada)

Solo **211100002 PROVEEDORES DEL EXTERIOR** — tres asientos de despacho cargados por Adriana el 13/11 **sin** `comprobante_proveedor_id` ni fila de CC (deuda de la cuenta sigue en 0):

| Asiento | Nro | Fecha | Observación | Monto en 211100002 |
|---|---|---|---|---:|
| 184566 | 428718 | 13/11/2026 | CALZADOS HOFFLLES — DESPACHO IC05 030518 S | 19.400.360,00 |
| 184616 | 428769 | 13/11/2026 | MOULD IND.DE MATRIZES LTDA — DESPACHO IC05 030519 T | 148.700.169,60 |
| 184622 | 428775 | 13/11/2026 | FOSHAN ANNA TRADING CO. LIMITED — DESPACHO 26001IC04 228949 G | 7.602.005,40 |
| **Total = variación del conjunto** | | | | **175.702.535,00** |

Contrapartidas: HOFFLLES y MOULD → `115000007 MERCADERIA DE REVENTA FERLI`; FOSHAN → `511000020 CAPELLADAS`.

Mismo patrón que el salto 03→04/11 (FAM exterior): crece el hueco mayor − deuda en proveedores del exterior; la CC no acompaña.

### Corregido aparte: FAC A-1-100 ANDINA (no forma parte de la base)

| | Cron 14/11 | Tras corrección |
|---|---:|---:|
| Delta 211100001 | −53.233.371,29 | −52.967.171,29 (= base 13/11) |
| Variación 001 vs 13/11 | −266.200,00 | 0,00 |

Origen: alta del proveedor **ANDINA** (44) el 13/11 11:05 con `cuentacontable_id = 542` (P-FLETES) en vez de PROVEEDORES. Al contabilizar FAC A-1-100 (cp **32212**, asiento **184508** / nro **428660**, Romina 11:08) el Haber fue a fletes. A las 11:46 corrigieron el maestro (542→209); el asiento quedó mal. OPP **46298** (mariana) ya aplicada → no se pudo descontabilizar.

Corrección (14/11): línea Haber mov **587688** `cuentacontable_id` **542 → 209**; resync `ctamov` Anita (nro interno **118602**). Debe fletes/IVA sin cambio.

### Lectura

- **No es descuadre de ficha.**
- **Sí es un hueco mayor − deuda** nuevo en proveedores del exterior por los tres despachos sin CC.
- El conjunto **314.662.284,00** se **acepta como base vigente** al 14/11/2026.

---

## Corregido: 13/11/2026 (NDR cheque rechazado sin asiento)

| | 12/11/2026 | 13/11 cron (antes) | 13/11 (después) |
|---|---:|---:|---:|
| Delta proveedores | 137.018.079,72 | 136.308.579,72 | 137.018.079,72 |
| Delta anticipos | 1.941.669,28 | 1.941.669,28 | 1.941.669,28 |
| **Delta conjunto** | **138.959.749,00** | **138.250.249,00** | **138.959.749,00** |

Variación cron 12→13: **−709.500,00** · solo **211100001**. Tras armar el asiento: variación **0,00**.

### Origen

Cheque rechazado **91379196** (int. 96928) entregado a **HEAL WATER S.A.** (prov. 870), usuario Adriana (12/11 ~14:05):

1. ND cliente venta **33623** → asiento **184398** (deudores / cheques rechazados / gastos).
2. NDR proveedor cp **32199** (A-0-1773) → CC por 709.500.
3. Tipo compra **NDR** (`tipotransaccion_compra` id **112**) tenía **`asientocontable = N`**: `contabilizar` dejó CC y **no** generó asiento. Deuda +709.500 sin Haber en proveedores.

### Corrección (13/11)

1. `tipotransaccion_compra` id 112: `asientocontable` **N → S** (quedan NDR futuras con asiento).
2. `descontabilizarSinPagos(32199)` + `contabilizar(32199)`.
3. Asiento ERP **184481** (nro 428632) / Anita nro interno **118596**, `SYNC_OK`:

| Cuenta | Monto |
|---|---:|
| 113100002 CHEQUES RECHAZADOS | +700.000,00 |
| 515000001 GASTOS BANCARIOS | +9.500,00 |
| 211100001 PROVEEDORES | −709.500,00 |

Ficha deuda vs ficha: **cuadrada**. La alerta del mail fue solo por el delta.

---

## Transitorio documentado: 05/11/2026 (revertido el 06/11)

| | 04/11/2026 | 05/11/2026 | 06/11/2026 |
|---|---:|---:|---:|
| Delta proveedores | 124.695.483,51 | 124.708.920,88 | 124.695.483,51 |
| Delta anticipos | 1.941.669,28 | 1.940.997,27 | 1.941.669,28 |
| **Delta conjunto** | **126.637.152,79** | **126.649.918,15** | **126.637.152,79** |

Variación 04→05: **+12.765,36** · 05→06: **−12.765,36** (vuelve a la base).  
Ficha deuda vs ficha: **cuadrada** (0 diferencias). La alerta del mail del 06/11 fue solo por el día a día contra el 05/11.

### Por cuenta (variación del delta)

| Cuenta | 04→05 | 05→06 |
|---|---:|---:|
| 211100001 PROVEEDORES | +13.437,37 | −13.437,37 |
| 114110001 ANTICIPO PROVEEDORES | −672,01 | +672,01 |
| 211100002 PROVEEDORES DEL EXTERIOR | 0,00 | 0,00 |

### Origen operativo (Monica)

1. **+13.437,37 en proveedores** — OPP **46116** GO CUOTAS: el 04/11 a la tarde quedó OPA/pago de retención **13.437,37** en CC sin línea en el mayor; el 05/11 09:31 se agregaron Debe anticipos / Haber IIBB CABA (213100017) al asiento 180131. El cron del 05/11 (07:50) midió el hueco a mitad de camino.
2. **−672,01 en anticipos** — corrección de IIBB al reemplazar OPP **46090**: un reemplazo intermedio llevó **148.359,56** en anticipos; el definitivo quedó en **147.687,55** (diferencia **672,01**). El snapshot del 05/11 tomó el intermedio; el del 06/11 ya el corregido.

### Lectura

- **No es descuadre de ficha** ni un salto nuevo del hueco estructural (exterior / FAM).
- El conjunto del 06/11 se **acepta como base vigente** (mismo número que el 04/11).

---

## Salto documentado: 03/11 → 04/11/2026

| | 03/11/2026 | 04/11/2026 | Variación |
|---|---:|---:|---:|
| Delta proveedores | 22.178.459,71 | 124.695.483,51 | +102.517.023,80 |
| Delta anticipos | 1.941.669,28 | 1.941.669,28 | 0,00 |
| **Delta conjunto** | **24.120.128,99** | **126.637.152,79** | **+102.517.023,80** |

Ficha deuda vs ficha: **cuadrada** (0 diferencias). La alerta del mail fue solo por el delta.

### Cuenta que movió el conjunto

Solo **211100002 PROVEEDORES DEL EXTERIOR**:

| | 03/11 | 04/11 | Variación |
|---|---:|---:|---:|
| Deuda | 102.517.023,80 | 0,00 | −102.517.023,80 |
| Mayor | 177.662.654,80 | 177.662.654,80 | 0,00 |
| Delta | 75.145.631,00 | 177.662.654,80 | **+102.517.023,80** |

El mayor no cambió de un día al otro: se reemplazó asiento por asiento. La deuda de CC de esa cuenta pasó a cero.

### Origen operativo (03/11/2026, usuario Adriana)

Se borraron comprobantes FAM de proveedores del exterior (y su cuenta corriente). Los asientos se recrearon en la misma cuenta **sin** `comprobante_proveedor_id` ni fila de CC.

Deuda que tenía la cuenta 211100002 al corte del 03/11 (reconstituida):

| Proveedor | Comprobante borrado | Importe |
|---|---|---:|
| MOULD IND. DE MATRIZEL LTDA | A-1-26136 (cp 31699) | 71.615.858,40 |
| NOVOPE CALZADOS LTDA. | A-26-2026 (cp 31697) | 23.082.420,60 |
| MOON KIN (ASIA) CO., LIMITED | A-1-260702 (cp 31983) | 8.466.036,80 |
| OPA HOFFLLES (resta) | cc 21813 | −647.292,00 |
| **Total = variación del conjunto** | | **102.517.023,80** |

Asientos que quedaron en mayor (sin vínculo a comprobante / CC):

| Asiento | Fecha | Nro | Observación | Monto en 211100002 |
|---|---|---|---|---:|
| 182892 | 25/09/2026 | 427031 | NOVOPE CAL. LTDA - 26042IC05025535V | −23.082.420,60 |
| 183017 | 25/09/2026 | 427157 | MOULD IND. DE MATRIZES LTDA - 26042IC05025536W | −71.615.858,40 |
| 183018 | 23/10/2026 | 427158 | MOON KIN (ASIA) CO. LIMITED - 26001IC04217285U | −8.466.036,80 |
| 182936 | 30/09/2026 | 427076 | CALZADOS HOFFLLES LTDA - 26042IC05025006Y | −24.417.792,00 |

(HOFFLLES además tuvo anulación/pago el mismo día; el neto de mayor en la cuenta no alteró el saldo de cierre 177.662.654,80 entre los dos snapshots.)

### Lectura

- **No es descuadre de ficha.** La deuda (CC) y la ficha siguen alineadas.
- **Sí es un hueco mayor − deuda** en proveedores del exterior: el pasivo contable quedó; la CC de esos FAM no.
- El salto se **acepta como nueva base** al 04/11/2026. No implica corregir el mayor ni reabrir los FAM borrados, salvo decisión operativa aparte (recrear CC / re-vincular asientos).

---

## Referencias

- Comando: `php artisan compras:auditar-deuda-ficha-proveedor`
- Support: `App\Support\Compras\ProveedorDeudaMayorDeltaSupport` (anticipos = solo OPA; FA/recepción aparte)
- Mail: `resources/views/mails/compras/proveedor_cuentacorriente_deuda_ficha_auditor.blade.php`
- Cron: diario ~07:50 (`compras.deuda_ficha_auditor`)
- FA vs recepción: `php artisan compras:auditar-factura-anticipada-recepcion`
