# Auditor deuda vs ficha — delta conjunto (AGG)

Bitácora del control diario `compras:auditar-deuda-ficha-proveedor`  
Empresas **1 Biyemas, 2 Kandiko, 3 Rebisco** · expresión **origen** · tabla `proveedor_deuda_mayor_delta`

El número que se controla es el **delta conjunto** = delta proveedores + delta anticipos (OPA)  
(`mayor − deuda` por cuenta, en pesos, signo del mayor).

Desde 06/11/2026 el delta de anticipos **solo mira OPA** (mayor sin facturas anticipadas ni recepciones).  
Desde 01/12/2026 un **I/E que genera un pago a proveedor** (`pagoproveedor_id`, OPA/OPP) **entra al mayor**: crea deuda en CC, así que el mayor tiene que tener su contrapartida. Solo los **I/E puros** (`caja_movimiento_id` sin `pagoproveedor_id`) quedan fuera del mayor y se listan como aviso.  
Factura anticipada vs recepción: `compras:auditar-factura-anticipada-recepcion`.

---

## Base vigente (aceptada)

Corte **31/12/2026** · IVA de las NDB Easy Game en 211010001 + CONT de anticipos Rebisco · **aceptada como base verdadera** para Biyemas, Kandiko y Rebisco.  
Ficha deuda vs ficha cuadrada en las tres (0 diferencias).  
A partir del 01/01/2027 el auditor compara contra esta base. Si el conjunto no se mueve más de ±1,00, el mail queda en verde.

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Biyemas | 112.106.105,36 | 437.566.029,40 | **549.672.134,76** |
| Kandiko | −169.251.097,91 | 6.804.138,63 | **−162.446.959,28** |
| Rebisco | −311.845.578,35 | 44.839.487,57 | **−267.006.090,78** |

### Biyemas — cuentas al 31/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 132.378.602,28 | 117.898.476,68 | −14.480.125,60 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 4.034.536.184,66 | 3.696.011.429,96 | −338.524.754,70 |
| 216010003 DS. FINANC. REBISCO SA. | 583.254,23 | 513.877,69 | −69.376,54 |
| 216030002 DS. COMER. INTERCO KAN CTE | 494.396,08 | 465.674.758,28 | 465.180.362,20 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −87.309.613,96 | 350.256.415,44 | 437.566.029,40 |

### Kandiko — cuentas al 31/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 17.471.043,35 | 16.331.722,92 | −1.139.320,43 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.321.482.060,62 | 1.153.370.282,84 | −168.111.777,78 |
| 221010004 PROVEEDORES MON EXTR. NO CTES | 0,00 | 0,30 | 0,30 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −2.060.550,00 | 4.743.588,63 | 6.804.138,63 |

### Rebisco — cuentas al 31/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 117.949.325,39 | 94.277.414,56 | −23.671.910,83 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.514.957.559,70 | 1.226.783.892,18 | −288.173.667,52 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −81.754.650,23 | −36.915.162,66 | 44.839.487,57 |

Snapshot 31/12 07:50. Ficha 0 en las tres. Sin I/E.

---

## Base aceptada 31/12/2026 — Biyemas y Rebisco (IVA Easy Game + CONT anticipos)

Corte **31/12/2026** · **aceptada como base verdadera**.  
Mail 07:50: Biyemas y Rebisco **ALERTA**. Kandiko **OK**. Ficha cuadrada (0). Sin I/E.  
El operador pidió aceptar los deltas. No se revierten asientos ni se ajusta la ficha.

| Empresa | Conjunto 30/12 | Conjunto 31/12 | Variación |
|---|---:|---:|---:|
| Biyemas | 552.022.736,74 | 549.672.134,76 | **−2.350.601,98** |
| Kandiko | −162.446.959,28 | −162.446.959,28 | 0,00 |
| Rebisco | −270.677.984,04 | −267.006.090,78 | **+3.671.893,26** |

### Origen

**Biyemas y Rebisco — IVA de las NDB Easy Game pasado a 211010001, 2.350.601,98 en cada una.**  
El 30/12 entre 16:55 y 16:58 `agodino` reescribió otra vez los cuatro asientos desde `/ventas/factura/{id}/asiento`. En el corte del 30/12, 211010001 tenía el neto. Quedó el total con IVA. CC de proveedores sin cambio. El asiento quedó: Debe 211010001 por el total, Haber 114010002 IVA crédito fiscal, Haber 521150002 alquileres por el neto. El auditor de clientes no se movió.

| Empresa | Venta | Asiento | Nro | 211010001 al 30/12 | 211010001 ahora | IVA |
|---|---|---|---:|---:|---:|---:|
| Biyemas | NDB A-19-6 | 184475 | 373740 | 6.121.279,60 | 7.406.748,32 | 1.285.468,72 |
| Biyemas | NDB A-19-7 | 184477 | 373741 | 5.072.063,15 | 6.137.196,41 | 1.065.133,26 |
| Rebisco | NDB A-2-6 | 184534 | 241007 | 6.121.279,60 | 7.406.748,32 | 1.285.468,72 |
| Rebisco | NDB A-2-7 | 184535 | 241008 | 5.072.063,15 | 6.137.196,41 | 1.065.133,26 |

**Rebisco — anticipos +6.022.495,24.** CONT de `dsampleben` el 30/12. Deuda OPA sin cambio. 211010004 queda fuera de este control.

| Asiento | Nro | Hora | OC | 114040001 | Qué hace |
|---|---|---|---|---:|---|
| 184659 | 241046 | 10:31 | 217717 | Haber 6.075.202,08 | COM 170592 Villaverde: pasa a anticipos el Haber que la recepción había dejado en 211010004 |
| 184965 | 241150 | 16:57 | 223429 | Haber 504.094,16 | Casa Dany: pasa a anticipos el saldo de COM 167411 que seguía en provisión |
| 184966 | 241151 | 17:04 | 223429 | Debe 556.801,00 | Casa Dany: saca de anticipos el crédito de COM 167401 |

Neto Casa Dany **−52.706,84**. Neto anticipos 6.075.202,08 − 52.706,84 = **6.022.495,24**.  
−2.350.601,98 + 6.022.495,24 = **+3.671.893,26**.

### Lectura

- **No es descuadre de ficha.** Deuda y ficha en cero en las tres empresas.
- El salto de Biyemas es el IVA de las NDB Easy Game en proveedores.
- En Rebisco se suma la reclasificación de anticipos de Villaverde y Casa Dany.
- Se **aceptan** los conjuntos del **31/12/2026** como base. Snapshot ya grabado a las 07:50. A partir del **01/01/2027** el auditor compara contra estos números.

**Base vigente:** Biyemas **549.672.134,76** · Kandiko **−162.446.959,28** · Rebisco **−267.006.090,78** (31/12/2026).

---

## Base histórica 30/12/2026

Corte **30/12/2026** · compensación Easy Game (NDB) + CONT de reclasificación · sustituida el 31/12/2026.  
Ficha deuda vs ficha cuadrada en las tres (0 diferencias).

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Biyemas | 114.456.707,34 | 437.566.029,40 | **552.022.736,74** |
| Kandiko | −169.251.097,91 | 6.804.138,63 | **−162.446.959,28** |
| Rebisco | −309.494.976,37 | 38.816.992,33 | **−270.677.984,04** |

### Biyemas — cuentas al 30/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 150.455.929,94 | 138.326.406,32 | −12.129.523,62 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 4.042.177.441,54 | 3.703.652.686,84 | −338.524.754,70 |
| 216010003 DS. FINANC. REBISCO SA. | 583.254,23 | 513.877,69 | −69.376,54 |
| 216030002 DS. COMER. INTERCO KAN CTE | 494.396,08 | 465.674.758,28 | 465.180.362,20 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −87.309.613,96 | 350.256.415,44 | 437.566.029,40 |

### Kandiko — cuentas al 30/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 26.663.299,83 | 25.523.979,40 | −1.139.320,43 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.320.940.386,25 | 1.152.828.608,47 | −168.111.777,78 |
| 221010004 PROVEEDORES MON EXTR. NO CTES | 0,00 | 0,30 | 0,30 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −2.060.550,00 | 4.743.588,63 | 6.804.138,63 |

### Rebisco — cuentas al 30/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 127.604.930,33 | 106.283.621,48 | −21.321.308,85 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.514.794.463,65 | 1.226.620.796,13 | −288.173.667,52 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −81.754.650,23 | −42.937.657,90 | 38.816.992,33 |

Snapshot 30/12 07:50. Ficha 0 en las tres. Sin I/E.

---

## Base aceptada 30/12/2026 — las tres empresas (compensación Easy Game + CONT)

Corte **30/12/2026** · **aceptada como base verdadera**.  
Mail 07:50: las tres **ALERTA**. Ficha cuadrada (0). Sin I/E.  
El operador indicó que las NDB de Easy Game son compensación y pidió aceptar el nuevo delta. No se revierten asientos ni se ajusta la ficha.

| Empresa | Conjunto 29/12 | Conjunto 30/12 | Variación |
|---|---:|---:|---:|
| Biyemas | 563.216.079,49 | 552.022.736,74 | **−11.193.342,75** |
| Kandiko | −162.227.858,23 | −162.446.959,28 | **−219.101,05** |
| Rebisco | −258.954.193,71 | −270.677.984,04 | **−11.723.790,33** |

Kandiko ya había movido **−360.315,05** el 29/12 (CONT 235481); esa cifra ya estaba en el snapshot del 29/12. El 30/12 suma otros **−219.101,05**.

### Origen

**Biyemas y Rebisco — NDB a Easy Game (compensación), neto 11.193.342,75 en cada una.**  
`agodino` facturó el 29/12 cuatro NDB de alquiler a EASY GAME S.A. sobre las COM A-3-243/244/245/246. El asiento debitó **211010001** por el neto y no movió la CC de proveedores. En Biyemas el concepto OV ALQUILER tenía dos cuentas (521150002 y 211010001); el facturador tomó la última. Después se reescribieron los cuatro asientos desde `/ventas/factura/{id}/asiento`. El auditor de clientes también se movió **+13.543.944,73** en cada empresa (total de las NDB en CC de clientes, sin Debe en 114020008).

| Empresa | Venta | Asiento | Nro | Neto a 211010001 |
|---|---|---|---:|---:|
| Biyemas | NDB A-19-6 | 184475 | 373740 | 6.121.279,60 |
| Biyemas | NDB A-19-7 | 184477 | 373741 | 5.072.063,15 |
| Rebisco | NDB A-2-6 | 184534 | 241007 | 6.121.279,60 |
| Rebisco | NDB A-2-7 | 184535 | 241008 | 5.072.063,15 |

**Kandiko — CONT de reclasificación 211010001 ↔ 211010004.** CC sin cambio.

| Asiento | Nro | Fecha asiento | Creado | Usuario | Importe |
|---|---|---|---|---|---:|
| 184186 | 235481 | 01/12/2026 | 28/12 14:59 | egalarza | 360.315,05 |
| 184511 | 235574 | 01/12/2026 | 29/12 13:02 | egalarza | 219.101,05 |

**Rebisco — anticipos −530.447,58.** CONT **240973** (id 184432), fecha 01/12, creado 29/12 11:19 por `dsampleben`: Debe 114040001 / Haber 211010004, «Devolución del COM X0003-00167401 · 167408 CASA DANY SRL». Deuda OPA sin cambio.  
−11.193.342,75 − 530.447,58 = **−11.723.790,33**.

### Lectura

- **No es descuadre de ficha.** Deuda y ficha en cero en las tres empresas.
- El salto de Biyemas y Rebisco es la compensación Easy Game aceptada por el operador.
- Kandiko y el anticipo de Rebisco son CONT sobre el mayor, sin CC.
- Se **aceptaron** los conjuntos del **30/12/2026** como base. Snapshot ya grabado a las 07:50. A partir del **31/12** el auditor comparó contra estos números. Sustituida el 31/12/2026.

**Base al 30/12:** Biyemas **552.022.736,74** · Kandiko **−162.446.959,28** · Rebisco **−270.677.984,04**. Sustituida el 31/12/2026.

---

## Base histórica 25/12/2026

Corte **25/12/2026** · NDA de ajuste de CC sin asiento · sustituida el 30/12/2026.  
Ficha deuda vs ficha cuadrada en las tres (0 diferencias).

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Biyemas | 125.650.050,09 | 437.566.029,40 | **563.216.079,49** |
| Kandiko | −168.671.681,81 | 6.804.138,63 | **−161.867.543,18** |
| Rebisco | −298.301.633,62 | 39.347.439,91 | **−258.954.193,71** |

### Biyemas — cuentas al 25/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 118.147.340,77 | 117.211.159,90 | −936.180,87 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 4.145.005.271,83 | 3.806.480.517,13 | −338.524.754,70 |
| 216010003 DS. FINANC. REBISCO SA. | 583.254,23 | 513.877,69 | −69.376,54 |
| 216030002 DS. COMER. INTERCO KAN CTE | 494.396,08 | 465.674.758,28 | 465.180.362,20 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −87.309.613,96 | 350.256.415,44 | 437.566.029,40 |

### Kandiko — cuentas al 25/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 19.055.071,61 | 18.495.167,28 | −559.904,33 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.358.616.391,67 | 1.190.504.613,89 | −168.111.777,78 |
| 221010004 PROVEEDORES MON EXTR. NO CTES | 0,00 | 0,30 | 0,30 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −2.060.550,00 | 4.743.588,63 | 6.804.138,63 |

### Rebisco — cuentas al 25/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 126.171.779,33 | 116.043.813,23 | −10.127.966,10 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.581.315.527,44 | 1.293.141.859,92 | −288.173.667,52 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −81.754.650,23 | −42.407.210,32 | 39.347.439,91 |

Snapshot 25/12 07:50. El recontrol `--sin-mail` del mismo día confirmó ficha 0 y las mismas variaciones.

---

## Base aceptada 25/12/2026 — las tres empresas (NDA de ajuste de CC sin asiento)

Corte **25/12/2026** · **aceptada como base verdadera** para Biyemas, Kandiko y Rebisco.  
Mail 07:50: las tres **ALERTA**. Ficha cuadrada (0). Sin I/E. Anticipos sin movimiento.

| Empresa | Conjunto 24/12 | Conjunto 25/12 | Variación |
|---|---:|---:|---:|
| Biyemas | 564.278.818,96 | 563.216.079,49 | **−1.062.739,47** |
| Kandiko | −161.864.838,25 | −161.867.543,18 | **−2.704,93** |
| Rebisco | −257.863.779,14 | −258.954.193,71 | **−1.090.414,57** |

Solo se movió **211010001 PROVEEDORES MONEDA NACIONAL**: subió la deuda y el mayor no cambió.

### Origen

El **24/12**, después del corte 07:50, **rbarrera** contabilizó 18 **NDA** (Nota débito ajuste interna) de ajuste de cuenta corriente, fecha comprobante **23/12**, concepto no gravado. El tipo **NDA** (`tipotransaccion_compra` id **45**) tiene **`asientocontable = N`**: `contabilizar` deja CC y **no** genera asiento. Estado: «Contabilizado en ERP sin asiento (tipo NDA con Asiento contable = No).» Mismo criterio que la NCA de Crown del 12/12.

La suma de esas NDA es exactamente la variación de cada empresa. Las FGA/FIS del mismo día movieron deuda y mayor juntos y no entran en el conjunto.

**Biyemas — 1.062.739,47** (13 NDA)

| CP | Proveedor | Importe |
|---|---|---:|
| 37086 | 3302 POTENTE GROUP LLC | 685.421,50 |
| 37104 | 3440 POCKAJ D.O.O | 134.847,29 |
| 37105 | 480 GUIDO GUIDI S.A. | 116.800,00 |
| 37106 | 2387 ALBENS SA | 69.600,00 |
| 37107 | 4296 SIDEMET CANOS S.R.L | 10.354,23 |
| 37108 | 3571 WIN TECHNOLOGIES LIMITED | 10.182,01 |
| 37109 | 20 NOCETO ANIBAL REINALDO | 10.000,00 |
| 37110 | 462 ITAL PAVON S.A. | 8.000,00 |
| 37111 | 1897 EDENRED ARGENTINA S.A. | 7.949,05 |
| 37112 | 3243 ASESORES DE RECLUTAMIENTO SRL | 3.990,00 |
| 37113 | 973 EDITORIAL AMFIN S.A. | 3.540,00 |
| 37114 | 268 ERREPAR S.A. | 1.804,00 |
| 37115 | 4366 DOHKO SRL | 251,39 |

La **37086** se dio de alta el 23/12 16:21 y se contabilizó el 24/12 10:36; por eso no entró en el corte del 24/12.

**Kandiko — 2.704,93** (2 NDA)

| CP | Proveedor | Importe |
|---|---|---:|
| 37116 | 3544 WIN SISTEMAS S.A. | 2.140,03 |
| 37117 | 737 CABLEVISION S.A. | 564,90 |

**Rebisco — 1.090.414,57** (3 NDA)

| CP | Proveedor | Importe |
|---|---|---:|
| 37118 | 3896 LA POLLA S.A. | 612.468,02 |
| 37119 | 3302 POTENTE GROUP LLC | 469.155,25 |
| 37120 | 415 BALLY GAMING AND SYSTEMS S.A. | 8.791,30 |

### Lectura

- **No es descuadre de ficha.** Deuda y ficha en cero en las tres empresas.
- El salto es el efecto de NDA: sube la CC y el mayor de proveedores no se mueve.
- Se **aceptan** los conjuntos del **25/12/2026** como base. Snapshot ya grabado a las 07:50. A partir del **26/12** el auditor compara contra estos números.

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Biyemas | 125.650.050,09 | 437.566.029,40 | **563.216.079,49** |
| Kandiko | −168.671.681,81 | 6.804.138,63 | **−161.867.543,18** |
| Rebisco | −298.301.633,62 | 39.347.439,91 | **−258.954.193,71** |

**Base vigente al 25/12:** Biyemas **563.216.079,49** · Kandiko **−161.867.543,18** · Rebisco **−258.954.193,71**. Sustituida el 30/12/2026.

---

## Base histórica 17/11/2026

Corte **17/11/2026** · anticipos **solo OPA** (sin factura anticipada / recepción).  
Ficha deuda vs ficha cuadrada en las tres (0 diferencias).  
Sustituida después por las bases aceptadas de cada empresa.

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Biyemas | 397.675.173,58 | 432.294.428,94 | **829.969.602,52** |
| Kandiko | −161.877.377,17 | 6.680.138,63 | **−155.197.238,54** |
| Rebisco | −297.971.512,89 | 38.874.018,07 | **−259.097.494,82** |

### Biyemas — cuentas al 17/11/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | −108.698.202,24 | 161.803.308,82 | 270.501.511,06 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 3.268.516.438,25 | 2.930.579.115,11 | −337.937.323,14 |
| 216010003 DS. FINANC. REBISCO SA. | 583.254,23 | 513.877,69 | −69.376,54 |
| 216030002 DS. COMER. INTERCO KAN CTE | 205.396,08 | 465.385.758,28 | 465.180.362,20 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −86.530.179,99 | 345.764.248,95 | 432.294.428,94 |

### Kandiko — cuentas al 17/11/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 52.978.788,55 | 52.484.504,12 | −494.284,43 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.036.217.877,20 | 874.834.784,16 | −161.383.093,04 |
| 221010004 PROVEEDORES MON EXTR. NO CTES | 0,00 | 0,30 | 0,30 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −1.860.550,00 | 4.819.588,63 | 6.680.138,63 |

### Rebisco — cuentas al 17/11/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 83.727.844,53 | 74.807.963,44 | −8.919.881,09 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.693.553.030,95 | 1.404.501.399,15 | −289.051.631,80 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −81.754.650,23 | −42.880.632,16 | 38.874.018,07 |

---

## Base aceptada 01/12/2026 — Kandiko (regla I/E con pago a proveedor)

Corte **01/12/2026** · regla nueva (I/E con `pagoproveedor_id` entra al mayor) · **aceptada como base verdadera**.

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Kandiko | −161.877.377,17 | 6.680.138,63 | **−155.197.238,54** |

Proveedores: 211010001 −494.284,43 · 211010011 −161.383.093,04 · 221010004 0,30. Anticipos: 114040001 deuda −2.060.550,00, mayor 4.619.588,63.

Coincide con la base del 17/11. Las variaciones a partir de esta base se miden contra este número.

**Biyemas y Rebisco** no se re-corrieron con la regla nueva; su base del 01/12 sigue con la regla anterior hasta su próxima corrida.

---

## Base aceptada 02/12/2026 — Biyemas (OPA revertida fuera de deuda + baja ajuste CC)

Corte **02/12/2026** · **aceptada como base verdadera** para Biyemas.  
Mail 07:50: Biyemas **ALERTA** (ficha 1, delta **−272.139.321,00**, I/E 1).

### Qué se corrigió en ficha

Proveedor **1308 INST. PROV. DE LOTERIA Y CASIN**: OPA **27916** (−272.139.321, REVERTIDA por AOP **27918**) y ajuste huérfano CC **26280** `Ajuste saldo CC 19/10/2026` (−272.139.321).  
El 01/12 entró `esOpaRevertida`: la OPA ya no suma a deuda. El ajuste quedó de más. Se **borró CC 26280** → ficha Biyemas **0**.

### Delta conjunto

El −272.139.321 del mail es el mismo importe: al dejar de contar la OPA revertida en deuda, se mueve el delta de **211010001** vs el snapshot del 01/12. No es descuadre operativo; es salto de regla. Se acepta el conjunto de hoy como base.

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Biyemas | 125.535.222,31 | 438.304.309,21 | **563.839.531,52** |

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 159.539.305,67 | 157.854.528,06 | −1.684.777,61 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 4.065.234.698,53 | 3.727.343.712,79 | −337.890.985,74 |
| 216010003 DS. FINANC. REBISCO SA. | 583.254,23 | 513.877,69 | −69.376,54 |
| 216030002 DS. COMER. INTERCO KAN CTE | 494.396,08 | 465.674.758,28 | 465.180.362,20 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −86.472.128,49 | 351.832.180,72 | 438.304.309,21 |

Snapshot guardado 02/12 (~09:50). A partir del 03/12 el auditor compara contra este número.

### I/E pendiente (no mueve el conjunto)

Asiento **179469** / caja **182679** (30/11, creado 01/12 16:03): “Opa por pago duplicado…” Telefonica **1.683.639,59** a 114040001, cargado por I/E **sin** `pagoproveedor_id` ni CC. Queda como aviso; no es parte de esta base.

---

## 16/12/2026 — Alerta delta +252.357,60 (falso positivo, Biyemas)

**Empresa:** 1 — BIYEMAS S.A.  
**Comando:** `compras:auditar-deuda-ficha-proveedor` (corrida 07:50)  
**Mail:** ALERTA (delta 252.357,60) · ficha 0 · sin I/E

| | Valor |
|---|---:|
| Delta conjunto 15/12 | **563.839.531,52** |
| Delta conjunto 16/12 | **563.839.531,52** |
| Variación reportada | **+252.357,60** |
| Ficha (deuda vs ficha) | **0** |

El piso absoluto **no se movió**. Sigue la base aceptada el **02/12** (proveedores 125.535.222,31 + anticipos 438.304.309,21). No hace falta aceptar otra base ni reescribir la tabla. Kandiko y Rebisco: OK / estable.

### Por qué alertó

El sensor de variación reconstruye el mayor del día anterior como `mayor_hoy − asientos_nuevos` (`created_at` posterior al snapshot de las 07:50). **No resta los asientos viejos borrados** en esa ventana.

El 15/12 ~14:53–15:18 `frodriguez` borró y regrabó la **FGA A-3-2632** (hielo) sobre **211010001**:

| | Comprobante | Asiento | Efecto en mayor |
|---|---|---|---:|
| Vieja (borrada) | cp **35259** | **175297** / nro **369396** (fecha 05/11) | +252.357,60 |
| Nueva | cp **36715** · prov. 3603 Gran Pescadería Vittorioso Hnos | **182102** / nro **372604** | +252.357,60 |

- Al borrar sale el crédito viejo → el mayor “real” del día anterior queda 252.357,60 más alto que el reconstruido.
- El asiento nuevo entra en `asientos_nuevos` → el sensor resta de más.
- Deuda y mayor del snapshot 15→16 bajan los dos **−119.728.381,33** en 211010001 (y lo mismo en otras cuentas con sus movimientos) → delta absoluto estable.
- Variación del mail: exactamente **+252.357,60** (efecto del FGA recreado).

### Misma cifra, otra operación (no mueve el conjunto)

El 15/12 14:49 se anuló la **OPP 125982** (prov. 630 M. Vittorioso e Hijos, 252.357,60) con AOP **30202** / asiento **182032** (revierte pp **29057** / asiento **176282** del 11/11). Deuda y mayor se movieron juntos → no cambia el delta. Coincide el importe con el FGA; no es la causa del falso positivo.

### Lectura

1. **Ficha OK** — no hay proveedores descuadrados.
2. **Piso OK** — 563.839.531,52 (base Biyemas 02/12).
3. **Alerta = falso positivo** del sensor ante delete+recreate de asiento con `created_at` anterior al snapshot (mismo patrón que Crown 15/12).

**Base vigente Biyemas (al 16/12):** **563.839.531,52** (02/12/2026). Sustituida el 17/12 (ver abajo).

---

## Base aceptada 17/12/2026 — Biyemas (CONT egalarza: reclasif. anticipos + espejo NCJ Italmen)

**Empresa:** 1 — BIYEMAS S.A.  
**Comando:** `compras:auditar-deuda-ficha-proveedor` (corrida 07:50)  
**Mail:** ALERTA (delta 439.287,44) · ficha 0 · sin I/E

| | Valor |
|---|---:|
| Delta conjunto 16/12 (base 02/12) | **563.839.531,52** |
| Delta conjunto 17/12 | **564.278.818,96** |
| Variación | **+439.287,44** |
| Ficha (deuda vs ficha) | **0** |

El piso absoluto **sí se movió**. No es falso positivo (a diferencia del 16/12). Kandiko y Rebisco: OK / estable.

### Origen (100 % de la variación)

Dos asientos **CONT** cargados a mano por **egalarza** el **16/12** en `/contable/asiento`, fecha contable **01/12**:

| Asiento | Nro | Hora | Importe | Cuentas | Efecto en delta |
|---|---|---|---:|---|---:|
| **182231** | CONT **372664** | 10:00 | 236.792,80 | 114040001 Anticipos ↔ 211010004 FC a recibir (OC **12618** MHFLIA) | Anticipos **−236.792,80** (deuda OPA sin cambio; 211010004 fuera del control) |
| **182453** | CONT **372755** | 15:02 | 676.080,24 | Espejo del NCJ **X-0-1** ITALMEN (cp **36012** / asiento original **178788** nro 371027 del 26/11) | Proveedores MN **+676.080,24** |

Neto: **+676.080,24 − 236.792,80 = +439.287,44**.

El CONT 372755 convive con el asiento original del NCJ: se anulan en el mayor, pero la CC de la NCJ (−676.080,24) sigue. El CP **36012** sigue con `asiento_id` **178788**. Misma lógica de reclasif. anticipos → FC a recibir que Kandiko 02/12 en el CONT 372664.

### Delta conjunto (aceptado)

Se acepta el conjunto del **17/12** como base verdadera para Biyemas. Snapshot ya grabado a las 07:50. A partir del **18/12** el auditor compara contra este número.

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Biyemas | 126.211.302,55 | 438.067.516,41 | **564.278.818,96** |

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 58.551.363,48 | 58.176.435,07 | −374.928,41 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 4.135.373.132,11 | 3.796.848.377,41 | −338.524.754,70 |
| 216010003 DS. FINANC. REBISCO SA. | 583.254,23 | 513.877,69 | −69.376,54 |
| 216030002 DS. COMER. INTERCO KAN CTE | 494.396,08 | 465.674.758,28 | 465.180.362,20 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −87.981.615,49 | 350.085.900,92 | 438.067.516,41 |

**Base vigente Biyemas (al 17/12):** **564.278.818,96** (17/12/2026). Sustituida el 25/12 (ver arriba).

---

## Base aceptada 02/12/2026 — Kandiko (reclasif. anticipos → FC a recibir)

Corte **02/12/2026** · **aceptada como base verdadera** para Kandiko.  
Mail 07:50: Kandiko **ALERTA**, delta conjunto **+124.000,00**. Ficha cuadrada (0). Sin I/E.

### Origen

Asiento **CONT 179411** (nro **234289**), fecha 01/11, creado 01/12 12:49:
- **114040001** Anticipos −124.000,00  
- **211010004** Prov. automática FC a recibir +124.000,00  
- Obs: `168283 ROLDAN GABRIELA VERONIC`

Deuda OPA sin cambio. **211010004** no entra en el control → el conjunto se mueve. Se acepta el asiento y la base nueva.

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Kandiko | −161.877.377,18 | 6.804.138,63 | **−155.073.238,55** |

Proveedores: 211010001 −494.284,43 · 211010011 −161.383.093,05 · 221010004 0,30.  
Anticipos: 114040001 deuda −2.060.550,00, mayor 4.743.588,63.

Snapshot 02/12 07:50. A partir del 03/12 el auditor compara contra este número.

---

## Base aceptada 05/12/2026 — Kandiko (dif. cambio Konami)

Corte **05/12/2026** · **aceptada como base verdadera** para Kandiko.  
Mail 07:50: Kandiko **ALERTA**, delta conjunto **−6.548.933,45**. Ficha cuadrada (0). Sin I/E.

### Origen

Asiento **CONT 180373** (nro **234540**), fecha 17/11, creado 04/12 15:57 por `dsampleben`:
- **211010011** PROVEEDORES ME +6.548.933,45 (Debe; efecto mayor −6.548.933,45)
- **532020001** DIFERENCIAS DE CAMBIO −6.548.933,45  
- Obs. movimiento: `Pago: KONAMI GAMING I #58315` (pago `numerotransaccion` 58315 / id 29480, proveedor 4217 KONAMI GAMING INC SUC ARGEN)

Deuda CC sin cambio. Es un ajuste de diferencia de cambio sobre el mayor de proveedores ME → el conjunto se mueve. Se acepta el asiento y la base nueva.

Dos reclasificaciones del mismo día (CONT 180372 y COM 180397) pasaron importe entre MN y ME y se anulan en el conjunto; no forman parte de la variación.

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Kandiko | −168.426.310,63 | 6.804.138,63 | **−161.622.172,00** |

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 26.892.141,26 | 26.334.941,86 | −557.199,40 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.327.026.678,73 | 1.159.157.567,20 | −167.869.111,53 |
| 221010004 PROVEEDORES MON EXTR. NO CTES | 0,00 | 0,30 | 0,30 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −2.060.550,00 | 4.743.588,63 | 6.804.138,63 |

Snapshot 05/12 07:50. A partir del 06/12 el auditor compara contra este número.

---

## Base aceptada 10/12/2026 — Kandiko y Rebisco (refinanciación Zitro)

Corte **10/12/2026** · **aceptada como base verdadera** para Kandiko y Rebisco.  
Mail 07:50: ambas **ALERTA**. Ficha cuadrada (0). Sin I/E. Anticipos sin movimiento.

| Empresa | Conjunto 09/12 | Conjunto 10/12 | Variación |
|---|---:|---:|---:|
| Kandiko | −161.622.172,00 | −161.864.838,25 | **−242.666,25** |
| Rebisco | −258.624.072,99 | −257.863.779,14 | **+760.293,85** |

Solo se movió **211010011 PROVEEDORES MONEDA EXTRANJERA**.

### Origen

Dos CONT de `dsampleben` el **09/12** (después del corte 07:50), fecha asiento **30/11**, obs. movimiento **«Refinanciación deuda Zitro»**, sin CC ni pago:

| Empresa | Asiento | Nro | 211010011 | Contrapartida |
|---|---|---|---:|---|
| Kandiko | CONT **180635** | 234609 | Debe **242.666,25** (efecto mayor −242.666,25) | Haber **541010006** AJUSTES |
| Rebisco | CONT **180644** | 239982 | Haber **760.293,85** (efecto mayor +760.293,85) | Debe **541010006** AJUSTES |

Deuda CC sin cambio por estos asientos. Ajuste de mayor sobre proveedores ME → el conjunto se mueve. Se aceptan los asientos y la base nueva.

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Kandiko | −168.668.976,88 | 6.804.138,63 | **−161.864.838,25** |
| Rebisco | −297.211.219,05 | 39.347.439,91 | **−257.863.779,14** |

### Kandiko — cuentas al 10/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 63.801.629,78 | 63.244.430,38 | −557.199,40 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.345.348.476,62 | 1.177.236.698,84 | −168.111.777,78 |
| 221010004 PROVEEDORES MON EXTR. NO CTES | 0,00 | 0,30 | 0,30 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −2.060.550,00 | 4.743.588,63 | 6.804.138,63 |

### Rebisco — cuentas al 10/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 29.278.025,99 | 20.240.474,46 | −9.037.551,53 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.544.399.650,26 | 1.256.225.982,74 | −288.173.667,52 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −81.754.650,23 | −42.407.210,32 | 39.347.439,91 |

Snapshot 10/12 07:50. A partir del 11/12 el auditor compara contra estos números. Sustituida el 25/12 (ver arriba).

---

## Base aceptada 02/12/2026 — Rebisco (ajuste CC Zitro + delta ME)

Corte **02/12/2026** · **aceptada como base verdadera** para Rebisco.  
Mail 07:50: Rebisco **ALERTA** (ficha 1, delta **−30.578,16**).

### Ficha

Proveedor **3968 ZITRO ARGENTINA SA**: ajuste huérfano CC **28110** `Ajuste saldo CC 04/11/2026` (−30.578,16), sin comprobante ni pago. El día de alta el control pedía `borrar`. Se **borró CC 28110** → ficha Rebisco **0**.

### Delta conjunto

El −30.578,16 del mail coincide con el movimiento de **211010011** (ME). Se acepta el conjunto de hoy como base.

| Empresa | Delta proveedores | Delta anticipos (OPA) | **Delta conjunto** |
|---|---:|---:|---:|
| Rebisco | −297.971.512,90 | 39.347.439,91 | **−258.624.072,99** |

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 211010001 PROVEEDORES MONEDA NACIONAL | 12.515.970,21 | 3.565.510,96 | −8.950.459,25 |
| 211010011 PROVEEDORES MONEDA EXTRANJERA | 1.523.226.219,99 | 1.234.205.166,34 | −289.021.053,65 |
| 114040001 ANTICIPOS A PROVEEDORES (OPA) | −81.250.650,23 | −41.903.210,32 | 39.347.439,91 |

Snapshot 02/12 07:50. A partir del 03/12 el auditor compara contra este número.

---

## Alerta 01/12/2026 — Kandiko: OPA por I/E fuera del mayor (cambio de criterio)

Mail 07:50: Kandiko **ALERTA**, delta conjunto **+200.000,00**, I/E sobre cuenta controlada: 1. Ficha cuadrada (0 diferencias). Biyemas y Rebisco sin movimiento.

Solo se movió **114040001 ANTICIPOS A PROVEEDORES (OPA)**. En proveedores, deuda y mayor subieron lo mismo (+1.546.768,92), así que no cambia el delta de esa cuenta.

| Cuenta 1112 | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 30/11 07:50 (snapshot) | −1.860.550,00 | 5.119.588,63 | 6.980.138,63 |
| 01/12 07:50 (regla vieja) | −2.060.550,00 | 5.119.588,63 | 7.180.138,63 |

### Origen

Un pago de OPA cargado por caja **sí genera deuda en CC, pero su asiento no entraba al mayor** porque el control excluía todo asiento con `caja_movimiento_id`:

| Pago | Caja | Fecha | Monto | Proveedor | Asiento | CC |
|---|---|---|---:|---|---|---|
| OPA 58431 (pp 29824) | cm 181714 (tipo 11) | 30/11 10:19 | 200.000,00 | 423 | 179090 | 29940, −200.000, abierta |
| OPA 58023 (pp 28254) | cm 139688 (tipo 11) | 14/10 12:01 | 300.000,00 | — | 171211 | 25550, −300.000, abierta |

Ambos asientos debitan 114040001 y acreditan banco. La CC está abierta y sin aplicaciones, así que la deuda los cuenta. El 14/10 el mayor los dejó afuera y la deuda los tomó: esa diferencia venía dentro de la base aceptada. El de 30/11 es el que disparó la alerta.

### Corrección

`ProveedorDeudaMayorDeltaSupport`: el filtro de I/E puros pasa a `caja_movimiento_id` **y** `pagoproveedor_id` nulo, tanto para el mayor como para la lista de I/E. El mail y `config/compras.php` se actualizaron con el mismo criterio.

Re-corrido solo Kandiko (`--sin-mail --empresa=2`) al 01/12:

| Cuenta 1112 | Deuda | Mayor | Delta | Variación |
|---|---:|---:|---:|---:|
| 01/12 (regla nueva) | −2.060.550,00 | 4.619.588,63 | 6.680.138,63 | **0,00** (vs 30/11 reconstruido) |

Mayor 4.619.588,63 = 5.119.588,63 − 200.000 (179090) − 300.000 (171211). Lista de I/E puros: vacía. Estado: **OK / estable**.

### Anomalía histórica: salto +300.000 del 22/11 (sin explicar)

Entre el snapshot del 21/11 (mayor 4.819.588,63) y el del 22/11 (5.119.588,63) el mayor OPA subió 300.000 con deuda sin cambio. Verificado sin hallar causa:

- `audits`: ningún evento (creado, modificado o borrado) sobre asientos o movimientos de la cuenta 1112 de Kandiko desde el 17/11.
- `updated_at` de asientos y movimientos: ninguno de la cuenta 1112 entre el 21/11 07:50 y el 22/11 07:50.
- Asientos creados en esa ventana sobre 1112: ninguno.

Quedan dos hipótesis: un cambio fuera de los caminos auditados (SQL directo o borrado sin registro) o un snapshot del 21/11 tomado con una transacción sin confirmar. No se revisó el binlog de MySQL.

Con la regla nueva el 01/12 coincide con la base del 17/11 **por compensación**: la inclusión del asiento 171211 (−300.000) tapa ese +300.000 sin identificar. Al aceptar el 6.680.138,63 como base (ver arriba), el 22/11 queda como anomalía histórica; no afecta las variaciones desde el 01/12.

**Biyemas y Rebisco** no se re-corrieron con la regla nueva; sus bases cambiarán en su próxima corrida si tienen I/E con pago a proveedor.

---

## Corregido: 19/11/2026 — Rebisco FAC EDESUR sin asiento

| | Cron 19/11 (antes) | 19/11 (después) |
|---|---:|---:|
| Delta proveedores Rebisco | −339.693.892,17 | −297.971.512,89 |
| Delta anticipos Rebisco | 38.874.018,07 | 38.874.018,07 |
| **Delta conjunto Rebisco** | **−300.819.874,10** | **−259.097.494,82** |

Variación cron 18→19 (antes de corregir): **−41.722.379,28** · solo **211010001**. Tras armar el asiento: variación **0,00** vs 18/11. Biyemas y Kandiko no se movieron. Ficha siempre cuadrada.

### Origen

El 18/11 a las 15:37 (después del corte 07:50) Federico Rodriguez (`frodriguez`) contabilizó desde precarga **3048** la FAC **A-9904-2780436** de **326 EDESUR S.A.** (cp **35762**, total **41.722.379,28**, leyenda «servicio»).

Tipo compra **FAC** (`tipotransaccion_compra` id **107**) tenía **`asientocontable = N`**: `contabilizar` dejó CC y **no** generó asiento. Deuda +41.722.379,28 sin Haber en proveedores.

### Corrección (19/11)

1. `tipotransaccion_compra` id 107: `asientocontable` **N → S** (quedan FAC futuras con asiento; mismo criterio que NDR Ferli).
2. `descontabilizarSinPagos(35762)` + `contabilizar(35762)`.
3. Asiento ERP **177518** (nro **239094**) / Anita nro interno **431209**, `SYNC_OK`:

| Cuenta | Monto |
|---|---:|
| 521170005 LUZ | +2.469.502,47 |
| 521170005 LUZ | +29.923.897,34 |
| 114010009 IVA PERCEPCION POR 3EROS | +1.014.987,01 |
| 114010002 IVA C.FISCAL INDIRECTO | +9.134.883,09 |
| 211010001 PROVEEDORES MONEDA NACIONAL | −41.722.379,28 |
| 114010002 IVA C.FISCAL INDIRECTO | −820.890,63 |

Auditor re-corrido: Rebisco **OK / delta estable**. Base vigente del 17/11 se mantiene (**−259.097.494,82**).

---

## Salto documentado: 16/11 → 17/11/2026

La alerta del mail fue solo por el delta de Biyemas. La ficha siguió en cero. Kandiko y Rebisco no se movieron.

| Empresa | Conjunto 16/11 | Conjunto 17/11 | Variación |
|---|---:|---:|---:|
| Biyemas | 839.804.987,66 | 829.969.602,52 | **−9.835.385,14** |
| Kandiko | −155.197.238,54 | −155.197.238,54 | 0,00 |
| Rebisco | −259.097.494,82 | −259.097.494,82 | 0,00 |

En Biyemas solo se movió **211010001 PROVEEDORES MONEDA NACIONAL** (−9.835.385,14). Anticipos OPA, ME e intercompany con el mismo delta. Deuda de esa cuenta −177.117.517,39 → −108.698.202,24 (+68.419.315,15); mayor 103.219.378,81 → 161.803.308,82 (+58.583.930,01). La diferencia entre ambos movimientos es exactamente la variación del delta.

### Origen

El 16/11 a las 13:06 (después del corte 07:50) se borraron dos asientos TES de anulación de la OPP A-1-117522 (pago AOP 28785, proveedor 4428 PROCESSING DATA ARGENTINA) que acreditaban 211010001. Esos asientos ERP (creados el 03/11) convivían con el subdiario Anita `#151944` (SUBD AOP A-1-117522, Haber 9.835.385,14 en la misma cuenta, ya en el mayor desde el import). Al borrarlos sale el Haber duplicado; el mayor baja exactamente 9.835.385,14. La CT del AOP ya estaba aplicada al 100 % (saldo abierto 0), así que la deuda no se movió por este evento.

Las COM del 16/11 (facturas/NC) movieron mayor y deuda por el mismo importe (+68.419.315,15) y no entran en la variación del conjunto.

| Asiento | TES | Fecha | Haber 211010001 | Observación |
|---|---|---|---:|---|
| 174618 | n 369123 | 03/11/2026 | 364.435,39 | ANULA OPP 117522 [SUBH] T OPP A 1 117522 |
| 174619 | n 369124 | 03/11/2026 | 9.470.949,75 | ANULA OPP 117522 [SUBH] T OPP A 1 117522 |
| **Total** | | | **9.835.385,14** | |

Queda en el mayor el asiento Anita `#151944` (TES n 5260369, SUBD AOP A-1-117522), al que se reasignó `pagoproveedor_id=28785` en el mismo momento.

### Lectura

- **No es descuadre de ficha.** Deuda y ficha en cero en las tres empresas.
- El salto es la baja del Haber duplicado de la anulación OPP (asientos ERP vs subdiario Anita), sin impacto en CT abierta.
- Se **acepta como nueva base** al 17/11/2026.

---

## Salto documentado: 14/11 → 15/11/2026

La alerta del mail fue solo por el delta de Biyemas. La ficha siguió en cero. Kandiko y Rebisco no se movieron.

| Empresa | Conjunto 14/11 | Conjunto 15/11 | Variación |
|---|---:|---:|---:|
| Biyemas | 844.778.573,26 | 839.804.987,66 | **−4.973.585,60** |
| Kandiko | −155.197.238,54 | −155.197.238,54 | 0,00 |
| Rebisco | −259.097.494,82 | −259.097.494,82 | 0,00 |

En Biyemas solo se movió **114040001 ANTICIPOS A PROVEEDORES (OPA)** (−4.973.585,60). Proveedores delta igual. Deuda OPA igual (−86.530.179,99); el mayor OPA-only bajó de 350.737.834,55 a 345.764.248,95.

### Origen

El 14/11 a las 08:14 (después del corte 07:50) se vinculó `recepcionproveedor_id` en tres asientos COM Anita con Haber en 114040001. Sin ese FK entraban en el mayor OPA-only; al vincularlos salen (recepción → auditor `compras:auditar-factura-anticipada-recepcion`). La deuda OPA no cambió; el Haber dejó de contarse en anticipos OPA y el delta bajó exactamente 4.973.585,60.

| Asiento | COM | Haber 114040001 | Recepción | OC | Proveedor |
|---|---|---:|---|---|---|
| 5271745 | X 1-166962 | 236.792,80 | 65650 | 221461 | MHFLIA SRL (3710) |
| 5271746 | X 1-166963 | 236.792,80 | 65651 | 221461 | MHFLIA SRL (3710) |
| 5271931 | X 1-167001 | 4.500.000,00 | 65653 | 218092 | BORDES DIEGO HERNAN (3296) |

### Lectura

- **No es descuadre de ficha.** Deuda y ficha en cero en las tres empresas.
- El salto es el vínculo de las COM a la recepción ERP, coherente con el criterio “anticipos solo OPA”.
- Se **acepta como nueva base** al 15/11/2026.

---

## Salto documentado: 07/11 → 08/11/2026

La alerta del mail fue solo por el delta de Biyemas. La ficha siguió en cero. Kandiko y Rebisco no se movieron.

| Empresa | Conjunto 07/11 | Conjunto 08/11 | Variación |
|---|---:|---:|---:|
| Biyemas | 843.860.273,26 | 844.778.573,26 | **+918.300,00** |
| Kandiko | −155.197.238,54 | −155.197.238,54 | 0,00 |
| Rebisco | −259.097.494,82 | −259.097.494,82 | 0,00 |

En Biyemas solo se movió **114040001 ANTICIPOS A PROVEEDORES (OPA)** (+918.300,00). Proveedores delta igual. Deuda OPA igual (−86.530.179,99); el mayor OPA-only subió de 349.819.534,55 a 350.737.834,55.

### Origen

El 07/11 a las 09:38 se cargó/vinculó en anitaERP el comprobante **FIB A-1-784** (cp 35425, proveedor 3925 Roldán Gabriela Verónica, OC 9853) al asiento Anita `#5158177` (subhist, fecha 02/01/2025). Audit del asiento: `comprobante_proveedor_id` null → 35425 (y `ordencompra_id` → 9853).

Ese asiento tiene Debe 918.300 en 114040001. Sin `comprobante_proveedor_id` entraba en el mayor OPA-only del auditor. Al vincularlo sale de ese mayor (factura anticipada → auditor `compras:auditar-factura-anticipada-recepcion`). La deuda OPA no cambió; el Debe dejó de contarse en anticipos OPA y el delta subió exactamente 918.300.

### Lectura

- **No es descuadre de ficha.** Deuda y ficha en cero en las tres empresas.
- El salto es el vínculo de la FIB al comprobante ERP, coherente con el criterio “anticipos solo OPA”.
- Se **aceptó como base** al 08/11/2026 (reemplazada el 15/11).

---

## Salto documentado: 04/11 → 05/11/2026

La alerta del mail fue solo por el delta. La ficha siguió en cero.

| Empresa | Conjunto 04/11 | Conjunto 05/11 | Variación |
|---|---:|---:|---:|
| Biyemas | 474.903.343,53 | 607.695.135,74 | **+132.791.792,21** |
| Kandiko | −183.512.786,54 | −154.049.924,80 | **+29.462.861,74** |
| Rebisco | −347.438.971,93 | −298.245.109,94 | **+49.193.861,99** |

En Biyemas la variación se parte en proveedores +132.776.596,06 y anticipos +15.196,15. En Kandiko y Rebisco los anticipos no se movieron.

### Cuenta que movió el conjunto

Solo **211010001 PROVEEDORES MONEDA NACIONAL**. Moneda extranjera, intercompany y el resto quedaron con el mismo delta (deuda y mayor se corrieron juntos).

| Empresa | Delta 04/11 | Delta 05/11 | Variación |
|---|---:|---:|---:|
| Biyemas | 147.560.300,14 | 280.336.896,20 | +132.776.596,06 |
| Kandiko | −29.957.146,17 | −494.284,43 | +29.462.861,74 |
| Rebisco | −58.113.743,08 | −8.919.881,09 | +49.193.861,99 |

### Origen

Un asiento CONT por empresa, fecha 31/10/2026, observación «Reverso Asiento Total 31.12.2025. Aplicados con la Cta Cte.» (en Kandiko y Rebisco: «Total Coin»). Haber en 211010001, sin movimiento de la deuda abierta. Entró al mayor entre el corte del 04/11 07:50 y el del 05/11 07:50.

| Empresa | Asiento | Haber en 211010001 |
|---|---|---:|
| Biyemas | CONT 369339 | 132.776.596,06 |
| Kandiko | CONT 233171 | 29.462.861,74 |
| Rebisco | CONT 238475 | 49.193.861,99 |

Las facturas (COM) y las órdenes de pago (TES) del 04/11 movieron el mayor y la deuda por el mismo importe, así que no entran en la variación del conjunto.

En anticipos de Biyemas el mayor y la deuda se corrieron ~4,65 millones y dejaron +15.196,15 de delta. Ese residuo queda dentro de la base nueva.

### Lectura

- **No es descuadre de ficha.** Deuda y ficha siguen en cero en las tres empresas.
- El salto es el reverso del asiento total al 31/12/2025, que acreditó proveedores en el mayor y no en la cuenta corriente.
- Se **acepta como nueva base** al 05/11/2026. No implica revertir esos asientos ni ajustar la ficha.

---

## Cambio de criterio: anticipos solo OPA (06/11/2026)

Antes el delta de anticipos sumaba OPA + neto de facturas anticipadas (con tope de recepción).  
Eso hizo saltar el conjunto el 06/11 a la mañana (−105.196,15) por el exceso de recepción de la OC 223491 (Bordes) al entrar dos FGA nuevas.

Se cambió el criterio y se **aceptó como base** el corte 06/11 con anticipos solo OPA:
- **Delta conjunto**: proveedores (facturas/NC/OPA) + anticipos **solo OPA**.
- **Factura anticipada vs recepción**: auditor aparte; alerta si recepción > factura por OC.

Variación del rebase 05/11 → 06/11 (solo cambio de criterio en anticipos; proveedores delta igual):

| Empresa | Conjunto 05/11 (viejo) | Conjunto 06/11 (OPA) | Variación |
|---|---:|---:|---:|
| Biyemas | 607.695.135,74 | 843.860.273,26 | +236.165.137,52 |
| Kandiko | −154.049.924,80 | −155.197.238,54 | −1.147.313,74 |
| Rebisco | −298.245.109,94 | −259.097.494,82 | +39.147.615,12 |

## Referencias

- Comando: `php artisan compras:auditar-deuda-ficha-proveedor`
- Support: `App\Support\Compras\ProveedorDeudaMayorDeltaSupport`
- Mail: `resources/views/mails/compras/proveedor_cuentacorriente_deuda_ficha_auditor.blade.php`
- Cron: diario ~07:50 (`compras.deuda_ficha_auditor`)
- FA vs recepción: `php artisan compras:auditar-factura-anticipada-recepcion` (~07:52)
