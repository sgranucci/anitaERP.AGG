# Auditor deuda vs ficha — delta conjunto (Emprendimientos Crown SA)

Bitácora del control diario `compras:auditar-deuda-ficha-proveedor`  
Empresa **1 — Emprendimientos Crown SA** · expresión **origen** · tabla `proveedor_deuda_mayor_delta`

**Base vigente:** **−757.649.283,46** (aceptada 12/12/2026; snapshot del **12/12/2026**).

---

# Crown — informe correcciones delta 19/11/2026

**Para:** Contaduría  
**Empresa:** Emprendimientos Crown SA  
**Fecha:** 19/11/2026  
**Asunto:** Se corrigieron las 3 causas del aviso de delta conjunto

---

## Resultado

| Control | Antes (alerta 19/11) | Después de corregir |
|---|---:|---:|
| Deuda vs ficha | 0 diferencias | 0 diferencias |
| Delta conjunto | −750.480.285,96 | **−747.307.756,46** |
| Variación vs base comparable | +360.312 (ALERTA) | **0,00 (estable)** |

El conjunto nuevo coincide con el del 18/11 **sin** la cuenta GALENO FONDO (que salió del control al corregir Andes). No debería volver a alertar por estas tres causas.

---

## Qué se corrigió

### 1) Albano Giovanni — FDS C-5-1 (#13048)

| Campo | Valor |
|---|---|
| Problema | Asiento con Haber 4.800.000 en `310101000` y **sin** CC |
| Acción | Se creó CC **#3489** por **4.800.000,00** (fecha 03/02/2026), abierta |
| Cuota | `total_pagado` pasó de 4.800.000 → **0** (estaba marcada pagada sin pago en ERP) |

Quedó deuda espejo del mayor. Si la factura ya estaba paga en la práctica, Contaduría debe registrar el pago (OPP) para cerrar esta CC; no anular la CC a mano.

### 2) VTO HPE A-4-201370 (#33625)

| Campo | Valor |
|---|---|
| Problema | Concepto Debe **7.519.050** iba a `310150000` LEASING (pasivo del proveedor) |
| Acción | Se reimputó a **`715335000` ALQUILER DE EQUIPOS/MAQUINARIA** |
| Asiento | 634566 — balancea en 0 |

Asiento corregido:

| Cuenta | Importe |
|---|---:|
| 715335000 ALQUILER DE EQUIPOS/MAQUINARIA | +7.519.050,00 |
| 711331000 IVA PERDIDO 21% | +1.579.000,50 |
| 310150000 PROVEEDORES BS.REC.EN LEASING | −9.098.050,50 |

### 3) Galeno FA A-1069-844630 + Andes Investment

**Galeno (asiento 634454):** el Debe de **3.019.078** salió de `310210000` GALENO FONDO y pasó a **`130308000` OTROS GAST PAG.ADELANTADO** (junto al resto del gasto de la factura).

Asiento corregido:

| Cuenta | Importe |
|---|---:|
| 130308000 OTROS GAST PAG.ADELANTADO | +39.697.125,30 |
| 330180000 GALENO | −39.697.125,30 |

**Andes Investment (2736):** cuenta MN/ME de `310210000` GALENO FONDO → **`310101000` PROVEEDORES $**.  
Con eso **ningún proveedor** queda con GALENO FONDO: esa cuenta **deja de entrar** al control de delta proveedores.

---

## Lectura para Contaduría

1. **Albano:** CC abierta de 4,8 M. Si corresponde pago, cargarlo; si no, queda deuda real a gestionar.
2. **VTO HPE:** los próximos vencimientos no deben debitar `310150000` como gasto. Usar gasto/activo (como `715335000`) y dejar el pasivo solo en el Haber.
3. **Galeno / sueldos:** el asiento de sueldos que acredita FONDO ya no mueve el delta de proveedores (FONDO salió del universo controlado). Revisar igual si FONDO es la cuenta correcta en sueldos.
4. Base del 19/11/2026: **−747.307.756,46** (reemplazada el 10/12/2026; ver abajo).

---

## Números de referencia

| | 18/11 (con FONDO) | 19/11 alerta | 19/11 post-fix |
|---|---:|---:|---:|
| Delta conjunto | −750.840.597,96 | −750.480.285,96 | **−747.307.756,46** |
| Variación día a día | −3.019.078 (Galeno) | +360.312 | **0** |

Desglose del salto 18→19 que se revirtió:

| Cuenta | Variación alerta | Corrección |
|---|---:|---|
| 310101000 PROVEEDORES $ | +4.800.000 | CC Albano |
| 310150000 LEASING | −7.519.050 | Reimputación VTO |
| 310210000 GALENO FONDO | +3.079.362 | Sale del control (Andes) + FA Galeno a prepaid |
| **Neto** | **+360.312** | **Estable** |

---

## Control 05/12/2026 — CC ERP ↔ Anita promov y mayor por cuentas asignadas

| Control | Resultado |
|---|---|
| Celina 31/12/2025 (CC vs mayor `310101000`) | ≈ −74.609 (casi cierra) |
| Proveedores sin cuenta tipica | 3: Tierras 1821, Galeno 3022, Crown Casino 599 |
| Deuda ERP viva (05/12) | ≈ 1.316,1 M |
| Deuda Anita promov tipica − OPA | ≈ 343,5 M |
| ERP − Anita (tipica) | ≈ **+973 M** (ERP más alto) |
| Mayor `310101000` ERP sin APE 2025 vs Anita libros 2026 | ≈ **−983 M** (ERP más bajo) |
| APE duplicado | Asiento 22 (2025-01-01, ~700 líneas todo el plan) + APE 2026-01-01 1.115.761.911,07. **No se anuló** el 22 (rompe apertura 2025); el control de mayor lo excluye |

Acciones del día (solo lectura + lotes autorizados por plan):

1. Import `pagoproveedor:importar-desde-anita` 2026-01-01→05/12: **366** OPP/OPA creados (fix Crown: cuenta AP MN del maestro, no `211100001`).
2. Import CC `proveedor-cuentacorriente:importar-desde-anita`: cierres limitados (tope “aplicado de más”, falta OP en aplmovp para varias NC/CDB). CC tipicas nuevas: Indelman y 50&50. CC Tierras accidental **revertida**.
3. Artefactos: `/home/sergio/tmp/ctrl_cc_decision_fase0b.json`, `ctrl_cc_post_import_20261205.json`, dry-runs en `/home/sergio/tmp/ctrl_cc_*_20261205.log`.

Mismo día, fuera del import: reclasificación AP de **5 OPP** + **4 FAC** (`410100000`/`410110000` → `310101000`, ERP + ctamov) por cambio de cuenta en el maestro (4/12). Neto al mayor controlado: **+15.986.738** Debe en `310101000`. El import además abrió 3 CC tipicas fantasma (#4888/#4890/#4892, +19,8 M deuda) que se borraron el 06/12.

Pendiente aparte: verdad operativa deuda Anita vs ERP; APE 22 si Contaduría define anulación puntual.

---

## 10/12/2026 — Se acepta nuevo delta conjunto

**Empresa:** 1 — Emprendimientos Crown SA  
**Comando:** `compras:auditar-deuda-ficha-proveedor`  
**Tabla:** `proveedor_deuda_mayor_delta`

| | Valor |
|---|---:|
| Base anterior (19/11…05/12) | −747.307.756,46 |
| Pico 06/12 (con fantasmas + reclass) | −784.609.561,58 |
| **Base aceptada (desde 07/12)** | **−758.245.562,31** |
| Variación vs base 19/11 | **−10.937.805,85** |
| 08/12 → 10/12 | **estable** (variación 0,00) |

Snapshot 10/12: deuda 1.387.083.287,82 · mayor 628.837.725,51 · delta **−758.245.562,31**.  
Desglose vivo: proveedores `310101000` −856.648.614,74 + anticipos `130302000` −13.158.528,65 + leasing/ME/Galeno (resto).

### Por qué se movió (05→07)

1. **Reclass 05/12** (OPP 220379/415/416/451/456 + FIS/FIB Ayerza/Carrasco): entra mayor en cuenta controlada sin mover deuda tipica en la misma proporción → baja el conjunto.
2. **CC fantasma del import** (+19,8 M deuda el 05; borradas el 06): distorsionaron el mail del 06/12; ya no están.
3. **07/12:** se regrabó el snapshot tras el bug de deuda=0 del auditor; el día real fue sobre todo FAC en `310101000` (mayor y deuda en paralelo parcial) + anticipos. Quedó **−758.245.562,31**.

No hay asiento de ajuste genérico que revertir. Contaduría acepta el piso nuevo el **10/12/2026**.

**Base vigente del control:** **−758.245.562,31** al **07/12/2026**.  
El aviso día a día sigue midiendo variación vs el snapshot anterior (tolerancia 1,00); no hay que “resetear” la tabla.

---

## 12/12/2026 — Se acepta nuevo delta conjunto

**Empresa:** 1 — Emprendimientos Crown SA  
**Comando:** `compras:auditar-deuda-ficha-proveedor` (corrida 07:50, snapshot ya grabado)  
**Tabla:** `proveedor_deuda_mayor_delta`

| | Valor |
|---|---:|
| Base anterior (07/12…11/12) | −758.245.562,31 |
| **Base aceptada (desde 12/12)** | **−757.649.283,46** |
| Variación vs 11/12 | **+596.278,85** |

Snapshot 12/12: deuda 1.453.208.650,85 · mayor 695.559.367,39 · delta **−757.649.283,46**.  
Desglose vivo: proveedores `310101000` −856.052.335,89 (variación **+596.278,85**) + anticipos `130302000` −13.158.528,65 + leasing/ME/Galeno sin cambio. Ficha deuda vs ficha: **cuadrada** (0). Sin I/E.

### Por qué se movió

**NCA A-82-252** (#34773) de **4609 Entre Bardas SRL**, 596.278,85, leyenda ALQUILER 11.26, fecha 30/11/2026, cargada el 11/12 11:04 por `jzuniga`.

| | |
|---|---|
| Tipo | NCA — Nota de crédito de ajuste int. (`asientocontable = N`) |
| Cuenta corriente | #158282, **−596.278,85** en `310101000` |
| Asiento | No corresponde. El alta quedó «Contabilizado en ERP sin asiento (tipo NCA con Asiento contable = No).» |

La NCA baja la deuda y no toca el mayor: el delta de proveedores sube por el mismo importe. El resto del 11/12 (facturas nuevas y OPP 220479–220486) movió deuda y mayor en paralelo.

No se genera asiento. Contaduría acepta el piso nuevo el **12/12/2026**.

**Base vigente del control:** **−757.649.283,46** al **12/12/2026**.  
El aviso día a día compara contra este snapshot (tolerancia 1,00). La tabla no se reescribe.

---

## 15/12/2026 — Alerta delta −26.793.585,49 (falso positivo)

**Empresa:** 1 — Emprendimientos Crown SA  
**Comando:** `compras:auditar-deuda-ficha-proveedor` (corrida 07:50)  
**Mail:** ALERTA (delta −26.793.585,49) · ficha 0 · sin I/E

| | Valor |
|---|---:|
| Delta conjunto 14/12 | **−757.649.283,46** |
| Delta conjunto 15/12 | **−757.649.283,46** |
| Variación reportada | **−26.793.585,49** |
| Ficha (deuda vs ficha) | **0** |

El piso absoluto **no se movió**. Sigue la base aceptada el 12/12. No hace falta aceptar otra base ni reescribir la tabla.

### Por qué alertó

El sensor de variación reconstruye el mayor del día anterior como `mayor_hoy − asientos_nuevos` (`created_at` posterior al snapshot de las 07:50). **No resta los asientos viejos borrados** en esa ventana.

El 14/12 ~15:09–15:13 se borraron y regrabaron asientos de `310101000`:

| Usuario | Comprobantes | Efecto que tenían en mayor |
|---|---|---:|
| `jcofre` | OPP 220312, 220409, 220410, 220429 | débitos ~−29,7 M |
| `eflores` | FNB A-2-6930 (#33716), FDB A-2-69610 (#33719), FDB A-2-6971 (#33720) | créditos ~+2,9 M |

- Al borrar, el mayor “viejo” sube ~**+26,7 M** (salen sobre todo débitos de OPP).
- Los asientos nuevos de la ventana aportan ~**−3.926.254,30** neto al mayor.
- Deuda y mayor del snapshot 14→15 suben los dos **+22.867.331,19** → delta absoluto estable.
- Variación del mail: `−3.926.254,30 − 22.867.331,19 = −26.793.585,49`.

### Lectura

1. **Ficha OK** — no hay proveedores descuadrados.
2. **Piso OK** — −757.649.283,46 (base 12/12).
3. **Alerta = falso positivo** del sensor ante delete+recreate de asientos con `created_at` anterior al snapshot.

**Base vigente del control:** sigue **−757.649.283,46** (12/12/2026).

### Corrección (código, 16/12/2026)

Mismo bug que Ferli 16/12. `ProveedorDeudaMayorDeltaSupport` dejó de reconstruir con altas posteriores al snap; la variación es **delta hoy − delta del snapshot anterior**. Las recontabilizaciones (baja física + alta) ya no disparan alerta si el neto de mayor/deuda no cambia.