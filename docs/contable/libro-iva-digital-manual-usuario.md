# Libro IVA Digital: manual de uso (solapa Borrador)

Para quien prepara y presenta el IVA mensual. Los ejemplos son de **BIYEMAS S.A. (BSA), noviembre 2026**, con los números que da el sistema hoy.

La solapa Borrador **solo lee y calcula**: no modifica asientos, facturas ni períodos. Lo único que graba es lo que se carga en la propia solapa (correcciones, alertas aprobadas, confirmación y presentación).

---

## 1. Dónde está y qué hace

Menú **Contable → Libro IVA Digital**. Se elige empresa y período y se pulsa **Consultar**. Si la empresa tiene la solapa activa, se abre primero **Borrador**; la solapa **Detalle** sigue siendo la de siempre.

El Borrador arma en una sola pantalla todo lo que se carga en ARCA:

- Libro Ventas y Libro Compras (archivos TXT del régimen de Libro IVA Digital).
- Los importes del CF Computable Global y del débito por otros conceptos.
- Los cuatro CSV de IVA Simple.
- El archivo de percepciones.
- Un control del saldo técnico para comparar con la vista previa de ARCA.

## 2. Estados del período

| Estado | Qué significa |
|---|---|
| **Borrador** | Se puede recalcular, corregir y aprobar alertas. El ZIP sale como prueba. |
| **Confirmado** | Los cálculos y archivos quedan guardados. Las descargas son siempre las guardadas. |
| **Presentado** | Se cargó la presentación en ARCA. Los comprobantes y asientos de IVA del mes quedan bloqueados. |

Botones de la cabecera:

- **Recalcular**: vuelve a calcular con los datos actuales. Si se cargó o modificó algo del mes tarda ~30 s; si no cambió nada, ~16–19 s.
- **Guardar**: graba las correcciones del bloque B (pide motivo).
- **Confirmar**: solo se habilita con **0 pendientes** (ningún Error y todas las Alertas aprobadas).
- **Descargar ZIP**: en Borrador sale como `PRUEBA_IVA_BSA_2026-11.zip`; confirmado, `IVA_BSA_2026-11.zip`. Si queda algún **Error** en el bloque A, avisa cuántos hay y pide confirmar antes de descargar. Las Alertas no piden confirmación.
- **Marcar como presentado**: pide fecha y n.º de transacción ARCA. Solo desde Confirmado.
- **Reabrir**: vuelve a Borrador. Pide motivo; si estaba presentado, avisa que ya se presentó.

## 3. Orden de trabajo recomendado

1. **Recalcular** y revisar el bloque **A. Errores y alertas**.
2. Corregir los **Errores** en el comprobante de origen (link **Abrir**) y recalcular.
3. Revisar las **Alertas**: corregir o aprobar con motivo.
4. Revisar el bloque **B. Datos del mes** y corregir si hace falta.
5. Revisar **C** (crédito) y **E** (control).
6. **Confirmar**.
7. Cargar en ARCA siguiendo el **Orden de carga** (sección 9).
8. Comparar la vista previa de ARCA con el bloque **E**.
9. Presentar y **Marcar como presentado**.

## 4. Bloque A: errores y alertas

- **Error** (rojo): no se aprueba. Hay que corregir el comprobante o el asiento y recalcular.
- **Alerta** (amarillo): se corrige o se aprueba. Para aprobar se tildan, se escribe un motivo y **Aprobar alertas marcadas**. La aprobación queda registrada con usuario y motivo, y en verde.

Ejemplo BSA 11/2026: las V04 (11 casos, diferencias de centavos a $41) son Error. La V09 no avisa por debajo de un neto de $1.000. Con errores el ZIP se puede descargar confirmando el aviso; **Confirmar** el período sigue pidiendo 0 pendientes.

### Códigos

| Código | Tipo | Qué detecta | Qué hacer |
|---|---|---|---|
| V01 | Error | Proveedor sin CUIT o con CUIT inválido. | Cargar el CUIT correcto en el proveedor. |
| V02 | Error | El IVA no es neto × alícuota (tolerancia $1), o el IVA del asiento difiere del IVA del libro en más de $100. | Corregir neto o IVA del comprobante. Hasta $100 entre asiento y libro no avisa: a ARCA va el IVA del libro. |
| V03 | Error | Neto gravado con IVA en cero. | Pasarlo a exento o no gravado, o cargar el IVA. Si la factura ya está pagada, los conceptos se cambian igual desde Editar: el total tiene que quedar igual y el período abierto. |
| V04 | Error | El total no es la suma de los componentes. ARCA rechaza el comprobante aunque la diferencia sea de centavos. | Corregir los importes del comprobante. El ERP no ajusta el archivo. |
| V05 | Error | Fecha de IVA anterior a la fecha del comprobante. | Corregir la fecha de IVA. |
| V06 | Error | Movimiento de caja con cuentas de IVA o percepción sin datos del comprobante. Un movimiento y su anulación del mismo mes, sin comprobante, se excluyen solos. | Cargar la factura (CUIT, tipo, número, neto, alícuota) en el movimiento. |
| V07 | Error | Percepción de IVA en un comprobante sin IVA. | Revisar si la percepción es de IIBB o si falta el IVA. |
| V08 | Error | Asiento manual en cuentas de IVA. | Cargar el IVA desde Compras o Tesorería. Si es la liquidación, tildar **Asiento de liquidación de IVA**. |
| V09 | Alerta | Gasto que normalmente lleva IVA cargado sin IVA (o con otra alícuota). | Si corresponde (exento, exterior, lo carga otra área), aprobar con motivo. |
| V10 | Alerta | El gasto está en un asiento y el IVA en otro comprobante. | Elegir el comprobante en la lista y **Vincular**. La alerta desaparece. |
| V11 | Alerta | Banco y concepto que tuvieron IVA los meses anteriores, y este movimiento no. | Revisar; aprobar si corresponde. |
| V12 | Alerta | Mismo número e importe ya informado en otro mes. | Revisar duplicado. |
| V13 | Alerta | El archivo de percepciones no coincide con el mayor. | Revisar percepciones del mes. |
| V14 | Error | IVA cargado como percepción (la percepción es el 21%, 10,5% o 27% de otro renglón). | Pasarlo a IVA. |
| V15 | Error | Reverso de IVA, percepción o retención sin comprobante de origen. | Revertir desde el comprobante original (**Reverso contable**). |
| V16 | Error | Asiento manual con IVA de crédito y sin comprobante de compras. | Cargar el comprobante o marcarlo como liquidación. |

### Validaciones al grabar

Las mismas reglas se controlan **al grabar** mediante el middleware `LibroIvaDigitalControlGrabacion`:

| Pantalla | Acciones controladas | Qué valida |
|---|---|---|
| **Comprobantes de proveedor** | Alta, modificación y baja | Bloqueo de período presentado; V01, V02, V03, V04, V05, V07, V12, V14, V15 |
| **Ingresos y egresos de caja** | Alta y modificación | Bloqueo de período presentado (comprobantes agregados o quitados); V06, V09, V11 |
| **Asientos contables** | Alta, modificación, baja, copia y reverso | Bloqueo de período presentado (si mueve cuentas de IVA); V08, V09, V10, V15, V16 |

Modos de `validaciones_al_grabar` (por empresa):
- **`no`**: no valida al grabar (solo muestra alertas en la solapa).
- **`aviso`**: muestra errores y alertas como advertencia y **deja grabar**.
- **`error`** (activo en BSA, KSA y RSA): un **Error** no deja grabar y muestra el motivo; una **Alerta** deja grabar, avisa y queda pendiente de aprobación en la solapa.

Excepción conocida: la **precarga** de comprobantes todavía no pasa por este control.

### Asiento de liquidación de IVA

Los asientos de liquidación (los que cancelan las cuentas de IVA del mes) **se excluyen del cálculo**. Se reconocen solos si un renglón empieza con `Ajuste asignacion`, `IVA CF no computable` o `Provision IVA`. Si no, se tilda **Asiento de liquidación de IVA** en el asiento (alta o importación).

Ejemplo BSA: asientos 371731, 371763 y 371764 (liquidación 11/2026).

### "Lleva IVA" en cuentas y conceptos de gasto (V09)

En **Cuentas contables** y **Conceptos de gasto** hay un bloque **Libro IVA**:

- **Lleva IVA**: si se carga sin IVA, sale V09.
- **Alícuota esperada**: si se carga con otra, sale V09.
- **Importe mínimo para avisar**: debajo de ese importe no avisa (vacío = el de la empresa, hoy $1.000). No aplica a los Error que ARCA rechaza.

Ejemplo BSA: cuentas 532040001, 532030002, 532030011 y el concepto de gasto 36 (gastos bancarios).

## 5. Bloque B: datos del mes

| Dato | BSA 11/2026 | Cómo se calcula |
|---|---|---|
| % de prorrateo | 3,9113981121% | ventas gravadas / (ventas gravadas + sala + máquinas + shows) |
| Invitaciones con IVA | 86.877.352,03 | Reporte de Ventas de artículos sin el tilde «Usar criterio nuevo», invitaciones internas a precio de venta |
| Reintegro por invitaciones | 10.889.341,49 | crédito de gastronomía × % invitaciones |
| Ajustes sin comprobante | 117.293,87 | IVA de asientos sin comprobante × regla de la cuenta, más el ajuste del saldo inicial |

Detalle del ejemplo:

- **Prorrateo**: 99.429.345,78 / (99.429.345,78 + 6.817.483,54 + 2.435.794.224,27 + 0) = 3,9114%.
  - Ventas gravadas: Haber del mes de 413010-001, 414010-001, 415010-002 a 005, 416010-001 y 541010-007, más el neto del Libro Ventas.
- **Invitaciones**: netas = 86.877.352,03 / 1,21 = 71.799.464,49. Bar = 86.587.792,48 (cuentas del bar) + 3.973.210,51 (cigarrillos) = 90.561.002,99. % invitaciones = 71.799.464,49 / (90.561.002,99 + 71.799.464,49) = 44,2223%.
  - Crédito de gastronomía = 23.185.476,38 (cuenta 114010-010) + 1.438.642,86 (alquileres de REAL VIDEO en 114010-006) = 24.624.119,24.
  - Reintegro = 24.624.119,24 × 44,2223% = 10.889.341,49.
- **Saldo inicial** de 114010-002/003: 0,16 × % prorrateo = −0,01, incluido en Ajustes.

**Corrección**: en la columna Corrección se escribe el valor a usar, se pone un motivo y **Guardar**. Queda en el historial con el valor anterior. Vacío = se usa el calculado.

Ejemplo: si un mes se decide usar el valor del reporte con el tilde «Usar criterio nuevo», se escribe ese importe en Invitaciones con IVA, motivo "Criterio nuevo de gastronomía", y Guardar. En noviembre no hace falta corregir: el valor calculado ya es el de la liquidación presentada.

Al **Confirmar**, el valor usado queda guardado aunque después cambie el reporte.

### Promos en gastronomía y tilde «Usar criterio nuevo»

En el reporte de **Ventas de artículos** (de donde salen las invitaciones), una promo se factura con un artículo padre con precio y sus componentes a `$0`.

Ejemplo real (`FAC B-00003-01352388`, 01/11/2026, BSA):
- Ítem 1: `V0633 PROMO BONUS CAFE C/MEDIALUNAS` — cant. 1, precio `$6.200`.
- Ítem 2: `V0601 CAFE CON LECHE` — cant. 1, precio `$0`.

- **Método anterior (sin tildar, es el que sale por defecto):** el reporte cuenta los dos renglones y suma tanto la promo como el café con leche valuado a precio de lista. No suma viandas.
- **Criterio nuevo (con el tilde):** suma las viandas como staff, y todo renglón a `$0` posterior a un ítem con precio en la misma factura se toma como componente de promo y no suma cantidad ni importe; queda solo el artículo padre (`V0633`), que ya tiene su precio y su receta/costo completo.
- **El Libro IVA usa siempre el método anterior**, para cualquier mes. El tilde del reporte no lo cambia. En BSA noviembre da `86.877.352,03`, el valor de la liquidación presentada.
- No hay fecha de corte: el tilde vale para todo el período consultado.

## 6. Bloque C: crédito computable

Una fila por concepto y alícuota de IVA Simple, con neto, IVA facturado y cuánto es computable directo y por prorrateo. Clic en una fila muestra los comprobantes que la componen, con link al comprobante.

Cómo se reparte el IVA de cada comprobante: por la **cuenta** del IVA y, si la cuenta lo pide, por el **CUIT del proveedor**:

| Cuenta (BSA) | Regla |
|---|---|
| 114010-001, 010, 013, 015 | Directo 100% |
| 114010-002, 003 | Prorrateo (× 3,9114%) |
| 114010-006 alquileres | Según proveedor: EASY GAME 84,67% directo, REAL VIDEO 12,84% directo, INC (Carrefour) 100% directo, CUIT 30642023876 prorrateo; el resto, prorrateo |
| 521130-001 | No computable |

Totales BSA 11/2026: IVA facturado 304.264.738,08; directo 30.664.789,48; prorrateo 2.620.910,57; computable 33.285.700,05.

## 7. Bloque D: importes para copiar en ARCA

Cada importe tiene botón **Copiar**, con punto decimal y sin separador de miles (`30664789.48`), que es lo que acepta ARCA.

| Pantalla de ARCA | Campo | BSA 11/2026 |
|---|---|---|
| CF Computable Global | Computable con asignación directa | 30664789.48 |
| CF Computable Global | Computable determinado por prorrateo | 2620910.57 |
| CF Computable Global | No computable global | 270979038.03 |
| CF Computable Global | Computable a restituir | 163500.80 |
| Débito por otros conceptos 21% | Monto neto gravado | 52412549.33 |
| Débito por otros conceptos 21% | Débito fiscal facturado | 11006635.36 |

El débito por otros conceptos es reintegro de invitaciones + ajustes sin comprobante: 10.889.341,49 + 117.293,87 = 11.006.635,36; el neto es ese importe / 21%.

## 8. Bloque E: control del resultado

BSA 11/2026:

- Débito fiscal total 32.050.248,20 = ventas 20.880.112,04 + otros conceptos 11.006.635,36 + restitución CF 163.500,80.
- Crédito fiscal total 33.295.594,71 = computable 33.285.700,05 + restitución DF 9.894,66.
- **Saldo técnico −1.245.346,51**.
- Percepciones y retenciones 2.418.209,11.

Después de cargar todo en ARCA, la vista previa tiene que dar lo mismo.

## 9. Bloque F y orden de carga en ARCA

El ZIP trae:

| Carpeta | Archivos (BSA 11/2026) |
|---|---|
| `1_VENTAS` | CBTE y ALICUOTAS (308 registros) |
| `2_COMPRAS` | CBTE (537) y ALICUOTAS (519) |
| `3_IVA_SIMPLE` | Débito, restitución de débito, crédito y restitución de crédito |
| `4_PERCEPCIONES` | `perciva.csv` (88) |
| raíz | `IMPORTES_PARA_COPIAR.txt` |

Orden de carga:

1. Datos iniciales: con movimientos y prorrateo global.
2. Libro Ventas: carpeta `1_VENTAS`.
3. Libro Compras: carpeta `2_COMPRAS`.
4. CF Computable Global: los cuatro importes del bloque D.
5. Débito por otros conceptos: neto y débito del bloque D.
6. Apertura de débito y crédito: los cuatro CSV de `3_IVA_SIMPLE`.
7. Vista previa: comparar con el bloque E.
8. Percepciones: carpeta `4_PERCEPCIONES`.
9. Presentar y volver al ERP a **Marcar como presentado**.

### IVA Simple por actividad

El débito se abre por actividad. BSA 11/2026:

| Actividad | Neto gravado |
|---|---|
| 524120 Estacionamiento | 6.653.501,67 |
| 561012 Restaurante | 92.060.848,23 |
| 731009 | 714.756,78 |

Las ventas emitidas desde estacionamiento van a 524120 aunque el punto de venta (CAEA BSA, código 00020) tenga la actividad de gastronomía. Las facturas B del día se siguen informando en un renglón en el Libro Ventas; solo IVA Simple las separa por actividad.

El tipo de operación 3 del CSV de débito suma el exento y el no gravado (`no_integra_neto`) de cada comprobante, en la actividad que corresponda. En BSA 11/2026 eso agrega 83,80 de las ventas globales diarias y el CSV cierra con el Libro Ventas en 3.785.680.987,47.

## 10. Período presentado: qué queda bloqueado

Con el mes en **Presentado**, no se puede:

- grabar, modificar o borrar comprobantes de proveedor con fecha de IVA en ese mes;
- grabar, modificar, copiar, revertir o borrar asientos del mes que muevan cuentas de IVA;
- grabar movimientos de caja que agreguen o quiten comprobantes de ese mes.

El mensaje indica el período y la transacción ARCA. Para corregir hay que **Reabrir** (con motivo) y después volver a confirmar y presentar (rectificativa).
