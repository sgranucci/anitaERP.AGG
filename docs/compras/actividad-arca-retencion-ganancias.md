# Actividades ARCA → retención de ganancias

Fuente: Excel Impuestos `Actividades y codigos Ganancias - FINAL.xlsx`.

## Decisiones (2026-12-01)

| Tema | Decisión |
|---|---|
| Monotributo | Sale del ABM (`condicioniva`) y se **cruza** contra impuestos del padrón ARCA (observaciones en control de ganancias). Condición esperada: **Monotributo C Proveedores**. |
| Universo del control | **Todos** los proveedores (cualquier condición IVA) e incluye **Suspendidos**. |
| Estado Regularizado | Igual que Ventas: Activo = OK; problemas ARCA → Alta Pendiente / Suspendido; **Regularizado** = Impuestos habilita a operar pese a ARCA. No pasar el universo “OK” a Regularizado. |
| Comisionistas Rematadores | Se mapea como pide Guillermo (código 103). La forma de cálculo `M` (manual) del maestro queda para revisar en fase 4 con Impuestos. |
| Factura A con leyenda | Diferido (fase 4): es el caso “Operación sujeta a retención” → código `FACTURA A CON LEYENDA`, independiente de la actividad. |
| Artículo → actividad | Diferido (preguntar). |
| Observaciones ARCA que bloquean | Diferido (preguntar listado real). |
| IIBB | No aplicar CM05: retener **solo por padrón IIBB** sobre el neto (fase 4). |
| Anita OP | Ya no se emiten OP desde Anita bridge. La sync de `promae` al guardar ABM sí se mantiene; `prom_cond_iva` ahora mapea condición **8** → Anita `4`. |
| Copia del padrón | **No** persistir dump del padrón. En el pago (fase 4): si no hay padrón activo, **fallback al ABM** y el usuario decide. El control de ganancias sigue consultando ARCA en vivo (caché corta Laravel). |

## Fases

| Fase | Estado |
|---|---|
| 0 Prerrequisitos (Anita mono 8, validación padrón mono por nombre/id) | Hecho en código |
| 1 Tabla + ABM + import dry-run | Hecho en código (falta migrar + importar con OK) |
| 2 Resolver por tabla + control de ganancias cableado | Hecho en código |
| 3 Carga inicial masiva ABM proveedores | Pendiente autorización |
| 4 Motor en el pago (bloqueo Alta Pendiente, régimen por comprobante, IIBB, leyenda, etc.) | Pendiente |

## Artefactos

- Tabla: `actividad_arca_retencion_ganancia`
- ABM: `compras/actividad-arca-retencion-ganancia` (menú Configuración → por módulo → Compras)
- Import: `php artisan compras:importar-actividad-arca-retencion-ganancia [archivo] [--ejecutar]`
- Resolver: `App\Support\Compras\ActividadArcaRetencionGananciasSupport`
- Control: `compras/proveedor-control-ganancias-reporte` (usa la tabla; sin padrón muestra fallback ABM)

## Operación sugerida

1. Migrar las dos migraciones `2026_12_01_195300` y `2026_12_01_195400`.
2. Dry-run del import del Excel.
3. Con OK explícito: `--ejecutar`.
4. Correr el control de ganancias (consultar ARCA, límite 0) y revisar el informe de impacto antes de la fase 3.
