# Facturación El Bierzo: espera de ARCA, salto a CAEA y transacción

Documento de seguimiento del 22/dic/2026 (resumen diario de ops). Pendiente de revisar en los próximos días si los bloqueos o las esperas largas siguen apareciendo.

## Qué pasó

- **Pedido 8620 (cliente 7601):** el CAE a PV 00010 (MTXCA) tardó **60,2 s** y falló con "Error Fetching http headers". Después se hizo rollback y se emitió por CAEA (FAC A-00005-00360867, venta 3919). Total del pedido: **77,5 s**.
- **Bloqueo de `pedido_articulo`:** la importación de pesadas desde Anita (`pedido.importar_anita`) esperó **23,9 s** por un lock que tomaba la transacción de facturación mientras esperaba a ARCA.
- **Caídas de ARCA** (Bad Gateway / Service Unavailable en PV 00010) a las 12:08, 12:12 y 12:16.

## Causa

1. El timeout de 18 s para mostrador, pedido y remito (`aplicar_timeout_pos_arca`, `ElBierzoFacturacionCaeaSaltoSupport::FLAG_TIMEOUT_POS`) se aplicaba en el salto a CAEA, pero **no llegaba a la llamada SOAP del CAE**. La llamada usaba el timeout general de 60 s.
2. El CAE se pide dentro de `DB::beginTransaction()` (`FacturacionService`, alrededor de la línea 1433), así que las filas de `venta`, `pedido_articulo`, etc. quedan bloqueadas durante toda la espera.

## Cambios aplicados (23/dic/2026)

| Archivo | Cambio |
|---|---|
| `app/Support/Ventas/ArcaWsfeEmisionResiliencia.php` | Nuevo `opcionesTimeoutSoap()`: deja pasar solo `emision_pos_arca`, `aplicar_timeout_pos_arca` y `soap_timeout_arca_pos` a la llamada SOAP. No viaja ningún otro flag de emisión (stock, depósito, etc.). |
| `app/Services/Ventas/FacturacionService.php` | En las tres llamadas a `solicitaComprobanteARCA` (pedido, orden de venta, factura OT/remito) y en `grabaFacturaERP` se pasa `opcionesTimeoutSoap(...)` en lugar de `[]`. |
| `.env` | `ARCA_MTXCA_SOAP_TIMEOUT_POS=18` y `ARCA_WSFE_SOAP_TIMEOUT_POS=18` |
| `.env.example` | Mismas variables, con comentario |

Verificación hecha: `php -l` en los dos archivos PHP, `config:clear`, y `soapTimeoutPosParaOpciones()` devuelve **18** con el flag de El Bierzo y **null** sin él.

**No verificado todavía:** una caída real de ARCA en producción. Tampoco se corrió ningún test (regla del proyecto: no tests sin OK). Revisar `facturacion.pedido.paso` con etapa `arca_solicita_cae_fin` en el primer día de caída.

## Actualización 26/dic/2026: 10 s y 5 s

Reemplaza los 18 s que figuran más abajo. El CAE espera 10 s (`ARCA_MTXCA_SOAP_TIMEOUT_POS` en El Bierzo, `ARCA_WSFE_SOAP_TIMEOUT_POS` en AGG). En MTXCA, si el CAE no vuelve, cada consulta de verificación espera 5 s (`ARCA_MTXCA_SOAP_TIMEOUT_POS_VERIFICACION`). ARCA colgado: unos 15 s hasta saltar a CAEA; 20 s si contesta el último número pero no la consulta del comprobante.

Si ARCA autorizó y la verificación tampoco contesta, **sí queda un hueco** hasta que lo resuelve `facturacion:cargar-huecos-arca`.

El clasificador ya no toma el número de factura del aviso "CAE del comprobante N" como código de ARCA. Al recuperar un CAE tras un corte, se comparan importe, fecha y receptor.

Si ARCA rechaza por número fuera de secuencia o fecha anterior (WSFE 10016; MTXCA 102 y 104), se consulta ese número: si es la misma factura, se reusa el CAE; si no, se muestra el rechazo y no se salta a CAEA.

## Por qué 18 s (valor anterior)

Datos de `arca_solicita_cae_fin` del 16 al 23/dic (n = 532):

| Percentil | ms |
|---|---|
| p50 | 477 |
| p90 | 836 |
| p99 | 8 966 |
| máximo | 60 237 |

Solo 2 casos superaron 18 s (uno fue el de la caída). Si ARCA autorizó justo después del corte, `ArcaWsfeEmisionResiliencia` y `recuperarCaeTrasFallaComunicacion` consultan el último número autorizado antes de dar error, así que no queda hueco.

## Bloqueo de transacción: opciones (no implementado)

Hoy el CAE se pide con la transacción de MySQL abierta. Dos caminos posibles:

1. **Pedir el CAE antes de abrir la transacción.** Se numera, se pide a ARCA sin locks y recién después se graba todo en milisegundos. Riesgo: si ARCA autoriza y el `INSERT` posterior falla, queda un comprobante en ARCA sin ERP (hueco; se recupera con `facturacion:cargar-huecos-arca` o `facturacion-local:recuperar-comprobante-arca`).
2. **Dos pasos.** Grabar sin CAE, commit, pedir el CAE y hacer `UPDATE venta SET cae`. Riesgo: si ARCA rechaza, hay que revertir lo ya confirmado, no hacer un rollback.

Decisión pendiente: implementar solo si los bloqueos siguen apareciendo después del corte a 18 s. Requiere revisar concurrencia y casos de error antes de tocarlo.

## Cliente 404 (`/ventas/leerunclienteporcodigo/695`)

- Usuario: `andresc` (vendedor 4), rol "Vendedor sin cargo", con `listar-clientes-vendedor`.
- El cliente 695 (DIAZ LEANDRO JAVIER) pertenece al vendedor 1 "Casa", que no está entre los vendedores asociados del usuario. Mismo caso con el cliente 99 el 21/dic.
- **Cambio aplicado:** `ClienteController::leeUnClientePorCodigo` devuelve 404 con un `mensaje` que explica el motivo (`ClienteRepository::motivoNoEncontradoPorCodigo`). En `public/assets/pages/scripts/ventas/cliente/consulta.js` el mensaje se muestra en la descripción en rojo y el código queda marcado como inválido (sin alert, sin bloquear). Se limpia al volver a escribir o al cargar un cliente válido.
- Probado con el contexto de `andresc`: 695 da "es del vendedor Casa, que no está asociado a su usuario"; 8695 carga normal.

**Decisión pendiente:** si `andresc` debe ver los clientes de "Casa", hay que asociar el vendedor 1 al 4 en la tabla de vendedores asociados. Es un cambio en base de producción: requiere OK explícito.

## Otros puntos del digest

- **Pico de tráfico 10:08:** escáner externo `35.205.8.35` (704 de 770 requests del minuto, 667 404 en el día). Sugerido bloquear la IP en el servidor web. No tocado.
- **Duplicado en Anita 07:33 (venta 3788):** la réplica terminó `ok`; el aviso es informativo. 250 réplicas el 22/dic, ninguna fallida.
- **Numerador y asiento ERP lentos:** `anita_compemis_numerador_fin` (135 avisos), `asiento_erp_sin_anita_fin` (132), `numeracion_factura_fin` (82). Pendiente de análisis propio.

## ARCA 9800 (verificado, solo lectura)

- FAC A 00010-00009800: ARCA y ERP coinciden (CAE 86519332825099, $78.128,00, receptor 30717138127). Venta 3920, cliente 10698.
- El intento fallido del pedido 8620 nunca quedó autorizado en ARCA.

## Salto a PV 5 tapado por el aviso al operador (24/dic/2026)

El 21/12 quedó acordado que, si ARCA otorga el CAE y se corta la consulta, El Bierzo reintenta en el acto por el PV 00005. El 22/12 el pedido 8620 saltó. El commit `7c5662324` (22/12 22:39) hizo que el `catch` devolviera el aviso «ARCA no responde…». El salto clasifica ese `error`, no la excepción, y el aviso no cuenta como transporte.

El 23/12 la FAC A 00010-00009895 cayó en ese caso: no hubo `reintento_caea` y el operador reintentó en PV 10 (salió la 9896).

Arreglo: el `catch` deja el texto de ARCA en `error_tecnico` y el aviso en `error`. El salto clasifica `error_tecnico`. Si solo llega el aviso, El Bierzo igual reintenta en CAEA. El JSON y la pantalla no reciben `error_tecnico`.

El mismo arreglo cubre la numeración: el pedido 8659 (23/12 09:54) falló en `consultarUltimoComprobanteAutorizado: Service Unavailable` y no saltó; el operador reintentó a los 9 s.

## Timeout de 18 s en pedidos, mostrador y remitos (24/dic/2026)

El Bierzo no factura por el POS de gastronomía. Pedidos, mostrador y remitos pasan por `ElBierzoFacturacionCaeaSaltoSupport`, que marca `aplicar_timeout_pos_arca`. El nombre del flag y de `ARCA_*_SOAP_TIMEOUT_POS` es el de la config; el corte de 18 s aplica a esas tres pantallas. `emision_pos_arca` no se marca: ese flag omitiría stock.

Los 18 s ya valían para el pedido de CAE y la verificación posterior. No valían para:

- La numeración del pedido (`ultimoNumeroComprobanteArca` en `generaUnaFacturaPorPedido`): usaba 60 s.
- La recuperación tras falla de comunicación (`recuperarCaeTrasFallaComunicacion`): último autorizado y consulta, 60 s cada una.

Con ARCA colgado, el operador de pedidos podía esperar hasta dos minutos antes del salto. Esas llamadas ahora reciben el mismo corte de 18 s. La facturación por orden de venta y la de orden de trabajo no pasan por el salto y siguen en 60 s.

## Corrector de huecos: facturas antes que NC (24/dic/2026)

`facturacion:cargar-huecos-arca` ordenaba NC primero. En el PV 10 esas NC son NCP emitidas desde Anita: cada corrida gastaba el cupo de 40 omitiéndolas y no llegaba a una FAC autorizada que el ERP no tenía (caso 9895). Ahora el orden es FAC, después ND, después NC.

## Numerador de Anita (24/dic/2026)

En el PV CAEA la demora es la reserva en Anita (`anita_compemis_numerador_fin`), no ARCA. Con el bridge libre cada lectura tarda unos 15 ms. El 23/12, cuando la reserva pasó de 5 s, la réplica diferida de la factura anterior (`pedido.anita.cola.procesando`) estaba escribiendo en Anita. El pedido 8641 reservó factura y remito en 14 s + 6 s mientras corría la venta 4082.

La reserva ahora lee `compemis` y `numerador` en una sola consulta y, mientras dura, las demás llamadas al bridge esperan hasta 20 s (`AnitaNumeradorReservaSupport`). El proceso que numera no se espera a sí mismo.

## Cómo seguir

Revisar en los próximos días en `storage/logs/laravel-YYYY-MM-DD.log`:

```bash
# Esperas de CAE por encima de 5 s
grep -h 'facturacion.pedido.paso.*"etapa":"arca_solicita_cae_fin"' storage/logs/laravel-2026-12-*.log | grep -oE '"ms":[0-9.]+' | awk -F: '$2>5000'

# Salto a CAEA
grep -h 'facturacion.el_bierzo.reintento_caea' storage/logs/laravel-2026-12-*.log | cut -c1-300

# Pedidos lentos
grep -h 'facturacion.pedido.profile' storage/logs/laravel-2026-12-*.log | grep -c '"total_ms":[0-9]\{5,\}'
```

Señales para reabrir el tema de la transacción:
- Más de un `lock wait` o `Lock_time` mayor a 5 s sobre `pedido_articulo` o `venta`.
- Pedidos con `arca_solicita_cae_fin` cerca de 10 s o más de una caída de ARCA por día.
