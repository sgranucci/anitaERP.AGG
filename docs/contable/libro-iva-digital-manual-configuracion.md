# Libro IVA Digital: configuración por empresa y deploy

Para sistemas. Explica qué se configura, cómo activar una empresa nueva y qué pasa al hacer deploy en otras instalaciones del ERP. El ejemplo es la configuración real de **BIYEMAS S.A. (BSA)**.

Manual de uso para contaduría: [libro-iva-digital-manual-usuario.md](libro-iva-digital-manual-usuario.md).

---

## 1. Qué se activa por empresa y qué no

Todo depende de la tabla `libro_iva_config`. Una empresa **sin fila activa** queda exactamente como antes:

| Función | Sin configuración activa | Con configuración activa |
|---|---|---|
| Solapa Borrador | No aparece; Libro IVA Digital funciona como siempre | Aparece y es la solapa inicial |
| Validaciones al grabar (V01–V16) | No se ejecutan | Según `validaciones_al_grabar`: `no`, `aviso` o `error` |
| Bloqueo de período presentado | Nunca bloquea (no hay períodos presentados) | Bloquea el mes marcado Presentado |
| IVA Simple: estacionamiento a su actividad | No (actividad del punto de venta, como antes) | Solo si se carga `iva_simple.actividad_estacionamiento` |
| Campos "Libro IVA" en cuentas, conceptos de gasto y asientos | Ocultos si ninguna empresa de la instalación lo tiene activo | Visibles |

Cambios que aplican a todas las empresas, sin configuración, y no alteran resultados:

- Las facturas B del día que mezclan actividades llevan el detalle por factura para IVA Simple. Si el grupo es de una sola actividad (el caso normal), el resultado es idéntico al anterior.
- El middleware de validación está en las rutas de grabar comprobantes de proveedor, ingresos/egresos y asientos; sin configuración no hace nada.

## 2. Deploy en otras instalaciones

Se puede hacer deploy de todo. Las migraciones del Libro IVA:

- **Crean las tablas** (`libro_iva_config`, `libro_iva_config_cuenta`, `libro_iva_config_gasto`, `libro_iva_borrador_periodo`, `libro_iva_borrador_historial`, `libro_iva_alerta_aprobada`, `libro_iva_asiento_liquidacion`, `libro_iva_vinculo`) y la columna `asiento.es_liquidacion_iva`.
- **Cargan datos solo si encuentran la empresa por CUIT** (`empresa.nroinscripcion`): BIYEMAS 30-68240367-1, KANDIKO 30-68521772-0 y REBISCO 30-70546459-2. En cualquier otra instalación no cargan ni modifican nada: no activan empresas, no marcan asientos, no cambian modos.

Después del deploy, en otra instalación:

1. `php artisan migrate`.
2. Nada cambia para los usuarios hasta que se configure y active una empresa.
3. Opcional: configurar una empresa (sección 4).

Control después de migrar: `SELECT empresa_id, activo FROM libro_iva_config` tiene que dar vacío (en esta instalación, solo BSA, KSA y RSA).

## 3. Qué hay que configurar

Una empresa tiene tres partes:

1. **`libro_iva_config`**: una fila con `activo`, `codigo_corto` (va en el nombre del ZIP, p. ej. `BSA`), `prorrateo_global` y `parametros` (JSON).
2. **`libro_iva_config_cuenta`**: reglas de crédito computable por cuenta de IVA y, opcionalmente, por CUIT de proveedor.
3. **`libro_iva_config_gasto`**: cuentas y conceptos de gasto que llevan IVA (V09).

### 3.1 Parámetros (JSON), con los valores de BSA

| Parámetro | BSA | Para qué |
|---|---|---|
| `validaciones_al_grabar` | `error` | `no`: no valida. `aviso`: muestra y deja grabar. `error`: los Error no dejan grabar. |
| `cuentas_iva` | 114010-001, 002, 003, 006, 008, 009, 010, 011, 013, 015, 214010-009 | Cuentas que se consideran IVA en asientos (V02, V08, V14, V15, V16). |
| `cuenta_retenciones_iva` | 114010-008 | Retenciones de IVA (percepciones y control). Por defecto 114010-008. |
| `prorrateo.ventas_haber` | 413010-001, 414010-001, 415010-002…005, 416010-001, 541010-007 | Haber del mes que suma a ventas gravadas. |
| `prorrateo.sala` | 411010-001, 521030-001, 521020-001…003 | Ingresos de sala (no gravados). |
| `prorrateo.maquinas` | 412010-001, 412020-001, 521010-001, 521010-002 | Ingresos de máquinas (no gravados). |
| `prorrateo.shows` | 415010-006 | Ingresos de shows. |
| `prorrateo.saldo_inicial_cuentas` | 114010-002, 114010-003 | Saldo inicial que se ajusta por el % de prorrateo. |
| `invitaciones.divisor_iva` | 1.21 | Para pasar invitaciones con IVA a netas. |
| `invitaciones.cuentas_bar` | 413010-001, 414010-001 | Ventas del bar. |
| `invitaciones.incluye_cigarrillos_en_bar` | (no está: sí) | KANDIKO `true`, REBISCO `false`. |
| `invitaciones.cuenta_credito_gastronomia` | 114010-010 | Crédito de gastronomía. |
| `invitaciones.cuenta_alquileres` | 114010-006 | Alquileres que suman al crédito de gastronomía… |
| `invitaciones.cuits_alquiler_gastronomia` | 30662030364 (REAL VIDEO) | …solo de estos proveedores. |
| `debito_otros_conceptos.alicuota` / `actividad` | 0.21 / 561012 | Débito por otros conceptos (reintegro + ajustes). |
| `cigarrillos` | actividad 471190, origen 561012, sujeto 3, alícuota 5 | Mueve el débito de cigarrillos a su actividad en IVA Simple. |
| `bienes_de_uso_ventas` | origen 731009, destino 920009, tipo operación 2 | Venta de bienes de uso en IVA Simple. Opcional `cuenta` (por defecto 541010-007). |
| `iva_simple.actividad_estacionamiento` | 524120 | Ventas emitidas desde estacionamiento a esta actividad. Sin el parámetro: actividad del punto de venta. |
| `topes.v02_asiento` | 100 | Margen por comprobante entre el IVA del asiento y el del libro (V02). Hasta ese importe no avisa ni frena el ZIP. Sin el parámetro: $1. |
| `topes.v02` / `v09_minimo` | 1 / 1000 | Tolerancia de V02 para IVA contra neto × alícuota e importe mínimo de neto para avisar V09. V04 es Error con cualquier diferencia mayor a 1 centavo; el tope viejo de $50 ya no se usa. |

Las cuentas se escriben con guion (`114010-001`) o sin (`114010001`): da lo mismo.

### 3.2 Reglas por cuenta (`reglas_cuenta`)

| Campo | Ejemplo BSA | Notas |
|---|---|---|
| `cuenta_codigo` | 114010-006 | Cuenta de IVA crédito. |
| `proveedor_cuit` | 30704769500 | Opcional. 11 dígitos sin guiones. |
| `clase` | `directo` | `directo`, `prorrateo` o `no_computable`. |
| `porcentaje` | 84.67360454115422 | Obligatorio en `directo` (0 a 100). |
| `requiere_proveedor` | true en la regla general de 114010-006 | La cuenta se resuelve por CUIT; sin regla para el CUIT, va la general. |
| `vigencia_desde` / `vigencia_hasta` | 2026-01-01 / null | Para cambiar reglas sin perder la historia. |

Reglas de BSA:

- 114010-001, 010, 013 y 015: directo 100%.
- 114010-002 y 003: prorrateo.
- 114010-006: prorrateo con proveedor requerido; EASY GAME (30704769500) directo 84,67%; REAL VIDEO (30662030364) directo 12,84%; INC (30687310434) directo 100%; 30642023876 prorrateo.
- 521130-001: no computable.

### 3.3 Gastos que llevan IVA (`gastos`, V09)

| Campo | Ejemplo BSA |
|---|---|
| `cuentacontable_codigo` | 532040001 |
| `conceptogasto_id` | 36 (gastos bancarios) |
| `lleva_iva` | true |
| `alicuota_esperada` | null (cualquiera) o 21, 10.5, 27, 5, 2.5 |
| `importe_minimo` | null (usa `topes.v09_minimo`) |

También se cargan desde la pantalla de **Cuentas contables** y **Conceptos de gasto** (bloque "Libro IVA"). Los conceptos cargados por pantalla valen para todas las empresas que tengan el Libro IVA activo.

## 4. Configurar una empresa nueva: comando `libro-iva:config`

No hace falta escribir migraciones. El comando trabaja con un archivo JSON con las tres partes.

```bash
# 1. Partir de una empresa ya configurada (BSA) como plantilla
php artisan libro-iva:config exportar --empresa=1 --archivo=/tmp/plantilla.json

# 2. Editar el JSON con las cuentas, actividades y proveedores de la empresa nueva

# 3. Verificar contra el plan de cuentas de la empresa destino (no graba)
php artisan libro-iva:config importar --empresa=10 --archivo=/tmp/plantilla.json

# 4. Cargar sin activar (la solapa no aparece todavía)
php artisan libro-iva:config importar --empresa=10 --archivo=/tmp/plantilla.json --ejecutar

# 5. Cuando esté revisado, activar
php artisan libro-iva:config importar --empresa=10 --archivo=/tmp/plantilla.json --ejecutar --activar

# Verificar la configuración actual de una empresa
php artisan libro-iva:config verificar --empresa=1
```

`importar` reemplaza la configuración, las reglas y los gastos de esa empresa en una transacción. Sin `--ejecutar` no graba nada; sin `--activar` deja la empresa inactiva.

Qué verifica antes de grabar:

- **Errores (no importa):** cuentas que no existen en el plan de cuentas de la empresa; actividades que no tienen 6 dígitos; `validaciones_al_grabar` inválido; clase de regla inválida; regla `directo` sin porcentaje; CUIT de proveedor mal formado; fechas de vigencia inválidas; concepto de gasto inexistente; alícuota esperada inválida; `codigo_corto` vacío o de más de 10 caracteres.
- **Avisos:** modo `error` (va a bloquear grabaciones); sin `cuentas_iva`; sin `prorrateo.ventas_haber`; sin `cuenta_retenciones_iva`, `invitaciones` o `topes` (se usan valores por defecto); cuenta con "requiere proveedor" sin reglas por CUIT.

Ejemplo: importar la plantilla de BSA en BYSON (empresa 10) sin cambiarla da errores del tipo `Cuenta 114010-001 (cuentas_iva) no existe en el plan de cuentas de la empresa.` y no graba.

### Recomendación para activar una empresa

1. **Relevar el plan de cuentas** de la empresa destino: cuentas de IVA (`cuentas_iva`), retenciones (`cuenta_retenciones_iva`), ingresos para prorrateo (`ventas_haber`, `sala`, `maquinas`, `shows`), reglas de crédito computable (`reglas_cuenta`, incluyendo CUITs de alquileres si aplica) y gastos que llevan IVA (`gastos` para V09).
2. **Definir parámetros opcionales**:
   - `invitaciones`: solo si la empresa tiene gastronomía (y definir `incluye_cigarrillos_en_bar`: `true` o `false`).
   - `cigarrillos` y `bienes_de_uso_ventas`: solo si aplica.
   - `iva_simple.actividad_estacionamiento`: solo si un punto de venta mezcla estacionamiento con otra actividad (p. ej. `524120`).
   - `topes`: `v02` (IVA contra alícuota, tolerancia $1), `v02_asiento` (IVA del asiento contra el del libro; en BSA/KSA/RSA, 100) y `v09_minimo` (importe mínimo de neto para avisar V09; en BSA/KSA/RSA, 1000). V04 no tiene tolerancia.
3. **Exportar, editar y verificar** con `php artisan libro-iva:config` (sin `--ejecutar` hasta que dé 0 errores).
4. **Cargar con `validaciones_al_grabar: "aviso"` y `--activar`**: así no bloquea grabaciones mientras se prueba.
5. **Calcular uno o dos meses ya presentados** y comparar el bloque E contra la DDJJ presentada.
6. **Ajustar reglas y parámetros** hasta que coincida.
7. **Pasar a `"error"`** cuando contaduría confirme que el cálculo y las alertas están bien.

## 5. Controles automáticos y notas técnicas

- **Rutas con control al grabar (`LibroIvaDigitalControlGrabacion`):**
  - `compras/comprobante-proveedor` (guardar, actualizar, eliminar y eliminar con precarga).
  - `caja/ingresoegreso` (guardar y actualizar).
  - `contable/asiento` (guardar, actualizar, eliminar, copiar y revertir).
  - *Excepción:* la precarga de comprobantes de proveedor todavía no pasa por el middleware.
- **Bloqueo de período presentado (`LibroIvaPeriodoPresentadoSupport`):** solo actúa si existe una fila en `libro_iva_borrador_periodo` con `estado = 'presentado'` para esa empresa y mes. Bloquea altas, cambios y bajas de comprobantes de proveedor, movimientos de caja que toquen comprobantes del mes y asientos que muevan cuentas de IVA.
- **Promos y viandas de gastronomía (`GastronomiaCriterioNuevoSupport`):** la exclusión de componentes de promo a `$0` y la suma de viandas en el reporte de Ventas de artículos se activan con el tilde «Usar criterio nuevo», sin fecha de corte. Las invitaciones del Borrador llaman al reporte sin el tilde, así que usan siempre el método anterior.
- **Actividad de las NC de ventas:** las notas de crédito de ventas van en IVA Simple a la actividad 561012 para todas las empresas. Es anterior a esta etapa y no es configurable todavía; en una empresa sin gastronomía hay que revisarlo antes de usar IVA Simple.
- **Cache del cálculo:** las validaciones del mes se guardan 6 h (`libro_iva_digital:periodo:{empresa}:{desde}:{hasta}`) y se invalidan solas si cambia cualquier comprobante, asiento, movimiento de caja o configuración del mes.
- **Tiempos:** cada recálculo deja en el log `libro_iva_digital.tiempos_recalculo` con los segundos de cada etapa.
- **Comprobantes clase B en IVA Simple (`LibroIvaDigitalMapeosSupport::esComprobanteClaseB`):** los comprobantes clase B (`006`–`010`, `082`, `083`, `206`–`210`, excluyendo TurIVA) se clasifican siempre como `tipo_sujeto = 3` (CF / Exento / No alcanzado) en el débito de IVA Simple, aunque el cliente tenga condición RI o Monotributo, para mantener consistencia con el TXT de ventas. Aplica a todas las empresas sin configuración.
- **TurIVA en IVA Simple (`LibroIvaDigitalIvaSimpleSupport::debitoDesdeRegistrosLibro`):** los comprobantes TurIVA tipo `195` y `196` se exportan en sus archivos propios (`LIBRO_IVA_DIGITAL_VENTAS_TurIVA_*.txt`) y quedan excluidos del débito ordinario del CSV de IVA Simple. Las notas de crédito TurIVA (`197`) siguen en restitución. Aplica a todas las empresas sin configuración.
- **Cierre de compras en anulación/reversión de caja (`IngresoEgresoAnularRevertirService::assertComprobantesIvaSinCierreCompras`):** antes de anular físicamente o revertir un ingreso/egreso de caja que tiene comprobantes de proveedor asociados (`origen_entrada = INGRESO_EGRESO`), se verifica además el cierre del módulo de compras (`ALCANCE_COMPRAS`) sobre la `fechaiva` (o `fechacomprobante`) de cada comprobante, evitando borrar comprobantes de IVA compras de un período ya cerrado aunque caja siga abierta.
