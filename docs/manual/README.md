# Manuales de usuario — capturas de pantalla

Cada manual del ERP sigue el mismo patrón para incluir capturas de las pantallas (**PNG mockups 1280×760** como estándar; **SVG** solo para diagramas de flujo/circuitos).

## Estándar de pantallas (mockups GD)

```bash
# Regenerar todas las pantallas de los manuales activos
php artisan manual:generar-mockups all

# Un manual
php artisan manual:generar-mockups gastronomia

# Solo auditar (dimensiones, faltantes, PDF-como-PNG, duplicados)
php artisan manual:generar-mockups all --qa

# Verificar que cada clave de config tiene escena (salvo diagramas)
php artisan manual:generar-mockups all --check-escenas
```

Motor: `App\Support\Manuales\ManualMockupGdSupport`  
Escenas por módulo: `App\Support\Manuales\Escenas\*Escenas`  
Inventario: `App\Support\Manuales\ManualMockupCatalogo`

Los diagramas (`flujo-*`, `circuito-*`, etc.) se conservan en SVG y **no** se sobrescriben. Si existe un PNG homónimo de un diagrama, el pipeline lo prioriza: no dejar PNG basura sobre diagramas.

## Estructura

| Manual | Config | Imágenes | Mockups |
|--------|--------|----------|---------|
| Compras | `config/manual_compras.php` | `public/docs/manual-compras/img/` | `manual:generar-mockups compras` |
| Stock (recuento) | `config/manual_stock.php` | `public/docs/manual-stock/img/` | `manual:generar-mockups stock` |
| Stock (recepción + movimientos) | `config/manual_recepcion_movstock.php` | `public/docs/manual-recepcion-movstock/img/` | `manual:generar-mockups recepcion-movstock` |
| Stock (gastronomía / fórmulas / insumos) | `config/manual_stock_gastronomia.php` | `public/docs/manual-stock-gastronomia/img/` | `manual:generar-mockups stock-gastronomia` |
| Gastronomía | `config/manual_gastronomia.php` | `public/docs/manual-gastronomia/img/` | `manual:generar-mockups gastronomia` |
| Ventas (pedidos) | `config/manual_ventas.php` (v1.6+: ajuste percepción Devolver/Cobrar, origen Anita, redondeo 4 decimales El Bierzo) | `public/docs/manual-ventas/img/` | `manual:generar-mockups ventas` |
| Ventas El Bierzo (facturación, remitos, COT, SENASA) | `config/manual_facturacion_bierzo.php` (v1.3+: origen ERP/Anita, redondeos, salidas mail/sin cola, ajuste NC/ND percepción, Villafranca no pisa PV) | `public/docs/manual-facturacion-bierzo/img/` | sin mockups (texto y tablas). El ejemplar con división Villafranca se genera aparte hacia `/NAS/bierzo/manuales`. Regla agente: `.cursor/rules/elbierzo-facturacion-anita-remito-impresion.mdc` |
| Canjes marketing | `config/manual_canjes_marketing.php` | `public/docs/manual-canjes-marketing/img/` | `manual:generar-mockups canjes-marketing` |
| Facturación Local (cambios e-commerce) | `config/manual_facturacion_local.php` | `public/docs/manual-facturacion-local/img/` | sin mockups (texto y tablas) |
| Vending | `config/manual_vending.php` | `public/docs/manual-vending/img/` | `manual:generar-mockups vending` |
| Caja (Flash, posición, máquinas, bingo) | `config/manual_caja.php` (v1.2+: remite al manual I/E por TRA mixta y signo del fondo) | `public/docs/manual-caja/img/` | `manual:generar-mockups caja` |
| Caja (ingresos/egresos, Multicheque, tarjeta) | `config/manual_ingresoegreso.php` (v1.4+: canje de cheques paso a paso con ejemplos, moneda de la cuenta, 6 decimales, cotización única, asiento en pesos en TRA mixta; ejemplos) | `docs/manual-ingresoegreso/` | sin mockups (texto y tablas). `php docs/manual-ingresoegreso/generar.php` |
| Tesorería Crown (solo EMPRESA=CROWN) | `config/manual_tesoreria_crown.php` | `public/docs/manual-tesoreria-crown/img/` | capturas reales: `manual:capturar-tesoreria-crown` (Chromium); mockup solo circuito |
| Sueldos (sanciones) | `config/manual_sueldos.php` | `public/docs/manual-sueldos/img/` | (diagrama SVG; sin mockup de pantallas) |
| Solicitudes de pago | `config/manual_solicitudpago.php` | `public/docs/manual-solicitudpago/img/` | `manual:generar-mockups solicitudpago` |
| Propuesta de pagos / Tesorería AP | `config/manual_propuesta_pago.php` | `public/docs/manual-propuesta-pago/img/` | `manual:generar-mockups propuesta-pago` |
| Contable (cierres/aperturas) | `config/manual_contable.php` | `public/docs/manual-contable/img/` | `manual:generar-mockups contable` |
| Contable (conciliación bancaria premium v2.0) | `config/manual_conciliacion_bancaria.php` | `public/docs/manual-conciliacion-bancaria/img/` | `manual:generar-mockups conciliacion-bancaria` |
| Contaduría (cierres de rendiciones) | `config/manual_cierres_rendiciones.php` | `public/docs/manual-cierres-rendiciones/img/` | `manual:generar-mockups cierres-rendiciones` |
| UIF | `config/manual_uif.php` | `public/docs/manual-uif/img/` | `manual:generar-mockups uif` |
| Reportes contables definibles | `config/manual_reporte_definible.php` | `public/docs/manual-reporte-definible/img/` | `manual:generar-mockups reporte-definible` |
| Consultas de pagos (QBE y visual) | `config/manual_consultas_qbe.php` | `docs/manual-consultas-qbe/` | sin mockups (texto y tablas). `php docs/manual-consultas-qbe/generar.php` |
| Avisos por módulo (premium) | `config/manual_modulo_aviso.php` | `docs/manual-modulo-aviso/` | sin mockups (texto y tablas). `php docs/manual-modulo-aviso/generar.php` |

Manual IA: sin capturas de pantalla activas (no generar mockups artificiales).

## Cómo vincular una captura a un capítulo

1. En `config/manual_*.php`, agregar entrada en `capturas`.
2. Agregar la escena en `App\Support\Manuales\Escenas\{Manual}Escenas` (o marcarla como diagrama en `ManualMockupCatalogo::clavesDiagrama`).
3. En `docs/manual-*/contenido.php`: `'captura_id' => 'mi_pantalla'`.
4. El pipeline prioriza **PNG** sobre SVG si existen ambos con el mismo basename.

## Regenerar PDF / Word / preview

```bash
php docs/manual-gastronomia/generar.php
php docs/manual-compras/generar.php
php docs/manual-stock/generar.php
php docs/manual-recepcion-movstock/generar.php
php docs/manual-stock-gastronomia/generar.php
php docs/manual-ventas/generar.php
php docs/manual-facturacion-bierzo/generar.php
php docs/interno-division-villafranca/generar.php
php docs/manual-canjes-marketing/generar.php
php docs/manual-vending/generar.php
php docs/manual-caja/generar.php
php docs/manual-ingresoegreso/generar.php
php docs/manual-tesoreria-crown/generar.php
php docs/manual-sueldos/generar.php
php docs/manual-solicitudpago/generar.php
php docs/manual-propuesta-pago/generar.php
php docs/manual-contable/generar.php
php docs/manual-conciliacion-bancaria/generar.php
php docs/manual-cierres-rendiciones/generar.php
php docs/manual-uif/generar.php
php docs/manual-reporte-definible/generar.php
```

## Legacy (DomPDF + Ghostscript)

Los comandos `manual:capturar-*-interno` quedan como alternativa histórica; la calidad operativa de pantallas es la de `manual:generar-mockups`.
