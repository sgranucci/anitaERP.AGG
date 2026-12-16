# Actividades ARCA → retención de ganancias

Fuente: Excel Impuestos `Actividades y codigos Ganancias - FINAL.xlsx`.

## Decisiones (2026-12-01)

| Tema | Decisión |
|---|---|
| Monotributo | En el **pago**: si ARCA tiene monotributo activo y el ABM no tipifica mono → **no retener** y avisar a Impuestos (mail). ABM mono sigue sin retención. Control de ganancias cruza ABM vs padrón (observaciones). Condición esperada: **Monotributo C Proveedores**. |
| Universo del control | **Todos** los proveedores (cualquier condición IVA) e incluye **Suspendidos**. |
| Estado Regularizado | Igual que Ventas: Activo = OK; problemas ARCA → Alta Pendiente / Suspendido; **Regularizado** = Impuestos habilita a operar pese a ARCA. No pasar el universo “OK” a Regularizado. |
| Comisionistas Rematadores | Se mapea como pide Guillermo (código 103). La forma de cálculo `M` (manual) del maestro queda para revisar en fase 4 con Impuestos. |
| Factura A con leyenda | Diferido (fase 4): es el caso “Operación sujeta a retención” → código `FACTURA A CON LEYENDA`, independiente de la actividad. |
| Artículo → actividad | Diferido (preguntar). |
| Observaciones ARCA que bloquean | Diferido (preguntar listado real). |
| IIBB | No aplicar CM05: retener **solo por padrón IIBB** sobre el neto (fase 4). |
| Anita OP | Ya no se emiten OP desde Anita bridge. La sync de `promae` al guardar ABM sí se mantiene; `prom_cond_iva` ahora mapea condición **8** → Anita `4`. |
| Copia del padrón | **No** persistir dump del padrón. En el pago (fase 4): si no hay padrón activo, **fallback al ABM** y el usuario decide. El control de ganancias sigue consultando ARCA en vivo (caché corta Laravel). |

## Decisiones (2026-12-02) — cierre con Guillermo

| Tema | Decisión |
|---|---|
| Fase 3 carga masiva ABM | Solo proveedores **Activos** (no Suspendidos / Alta Pendiente). |
| Alta pendiente en pago | **Bloqueo duro** (no pagar). |
| Flag mapeo actividad ARCA | Parámetro de sistema `retencion_ganancias_mapeo_actividad_arca` (Configuración general → Compras). **Default apagado** en cada instalación. |
| Motor en el pago | Flag **apagado**: régimen del ABM (como hoy). Flag **encendido**: consulta ARCA → tabla de mapeo → código; si ARCA falla → fallback ABM. ABM **No retiene** prevalece sobre el mapeo. |
| Tipificaciones | **Globales** (todas las instalaciones): Factura A con leyenda, monotributo ABM → sin retención, ABM No retiene, **ARCA monoactivo + ABM no mono → sin retención + mail Impuestos**. No dependen del flag. |
| Mapeo de actividades | **Por cliente/instalación** (Ferli, Crown, AGG…): cada uno importa su Excel y prende el flag cuando esté listo. |
| Factura A con leyenda | Flag ABM `retencion_factura_a_leyenda` → código `12`. Vale con el mapeo apagado. |
| Artículo → actividad | Guillermo tipifica artículos después; **mientras**, régimen = actividad ARCA (si flag on) / ABM / tipificación. |
| Observaciones ARCA que bloquean | Ya implementado (suspensión / motivos de padrón). |
| IIBB solo padrón / sin CM05 | Ya implementado. |
| Regularizado | Igual que Ventas (sin cambios). |

### Tipificación Factura A con leyenda

- Campo: `proveedor.retencion_factura_a_leyenda` (boolean).
- ABM: checkbox “Operación sujeta a retención” en solapa Impuestos.
- Control / fase 3: si tipificado → propone código 12 y **no** se pisa en la carga masiva.
- Pago: tipificado → código 12 (aunque el flag de mapeo esté apagado).

### Motor del pago — circuito

1. Tipificado Factura A con leyenda → régimen `12` (global).
2. Monotributo ABM → sin retención código 0 (global).
3. ABM **No retiene ganancias** → ABM (prevalece sobre mapeo ARCA; proveedores de servicios del listado Impuestos).
4. Consulta ARCA (tipificación global): si monotributo activo y el ABM **no** es mono → **sin retención** (`origen=arca_monotributo`) y mail a Impuestos (`compras.proveedor_retencion_ganancias_arca_mono`, destinatario inicial `gsurace`). Máx. 1 aviso/proveedor/día.
5. Flag `retencion_ganancias_mapeo_actividad_arca` **apagado** → ABM del proveedor.
6. Flag **encendido** → mapeo actividad ARCA (reusa la constancia) → `actividad_arca_retencion_ganancia` (H/J/A) → código; si falla / sin mapeo → fallback ABM.
7. Alta pendiente → **bloqueo duro** (`MOTIVO_ALTA_PENDIENTE`).
8. Mapeo ARCA a un régimen de cálculo manual (`M`/`B`, p. ej. 103 Comisionistas, 99 Profesiones liberales) → **fallback ABM**: la OP no tiene dónde informar el importe manual y quedaba sin retención.

### Acumulado mensual (RG 830)

El neto del período suma las OP del mes con retención G **y** las que quedaron sin fila G (bajo mínimo no sujeto), por proveedor y empresa. Antes solo sumaba las OP con retención, y un proveedor con varios pagos chicos en el mes nunca superaba el mínimo.

Control: `php artisan compras:auditar-retencion-ganancias-pagos --desde=YYYY-MM-DD --hasta=YYYY-MM-DD [--empresa=N] [--excel]` (solo lectura). Recalcula con el ABM/mapeo **actuales**; la columna «ABM posterior» marca proveedores modificados después de la OP (revisar a mano).

Fase 3 (`--ejecutar`) exige el flag prendido; el dry-run corre igual.

## Fases

| Fase | Estado |
|---|---|
| 0 Prerrequisitos (Anita mono 8, validación padrón mono por nombre/id) | Hecho en código |
| 1 Tabla + ABM + import dry-run | Hecho (migrado + importado en entorno) |
| 2 Resolver por tabla + control de ganancias cableado | Hecho en código |
| 3 Carga inicial masiva ABM proveedores | Autorizada **solo Activos**; comando `compras:aplicar-propuesta-retencion-ganancias` (dry-run / `--ejecutar`) |
| 4 Motor en el pago (flag + ARCA/fallback ABM, tipificaciones globales) | Hecho en código (flag default off) |

## Artefactos

- Tabla: `actividad_arca_retencion_ganancia`
- ABM: `compras/actividad-arca-retencion-ganancia` (menú Configuración → por módulo → Compras)
- Import: `php artisan compras:importar-actividad-arca-retencion-ganancia [archivo] [--ejecutar]`
- Resolver: `App\Support\Compras\ActividadArcaRetencionGananciasSupport`
- Control: `compras/proveedor-control-ganancias-reporte` (usa la tabla; sin padrón muestra fallback ABM)

## Operación sugerida

1. Migrar las dos migraciones `2026_12_01_195300` y `2026_12_01_195400` + `2026_12_02_200000` (flag leyenda).
2. Dry-run del import del Excel.
3. Con OK explícito: `--ejecutar`.
4. Fase 3 impacto (solo Activos, con ARCA):
   `php artisan compras:aplicar-propuesta-retencion-ganancias --estado=Activo`
5. Con OK explícito de Impuestos: agregar `--ejecutar`.
