# Digest diario de ops (consultas lentas + tráfico)

Cada mañana a las **09:15 hora Argentina** se genera el resumen del **día anterior** y se envía por mail. El servidor está en UTC: el cron corre a las **12:15 UTC**. Ocupa poco disco (retención **7 días**).

## Salida

`storage/logs/ops/YYYY-MM-DD/` (y symlink `latest/`):

| Archivo | Contenido |
|---|---|
| `resumen.txt` | Totales + top slow + top errores (va en el mail) |
| `slow-queries.txt` | Fingerprints SQL >1 s |
| `traffic-top.txt` | Requests, 500, pico, top URLs |
| `laravel-errores.txt` | warning+ agrupados |

## Disco

- Top acotado (25).
- `OPS_DIGEST_RETENER_DIAS=7` borra carpetas más viejas.
- `cron.log` se recorta si crece (>200 KB).

## Mail 09:15

- Destino: `OPS_DIGEST_EMAIL` (fallback `QUEUE_VERIFICACION_PICO_EMAIL`).
- Cron: `/etc/cron.d/anitaERP-ops-digest` → `scripts/ops-digest-diario.sh --mail` (hora en `deploy/cron/anitaERP-ops-digest` y `OPS_DIGEST_HORA_MAIL`).
- El resumen lista las URLs de **HTTP 500** (método + path) cuando hay.
- El resumen lista los **HTTP 419** (token vencido) con las emisiones (`…/emitir`) primero: son comprobantes que no salieron en ese intento. Los POS de facturación local y de remitos renuevan el token y reintentan una vez, así que un 419 aislado seguido de 200 es esperable.
- El resumen separa **HTTP 404** de LAN (app) y externos (scanners). El top de 404 LAN va en el mail.
- En Ferli, LAN incluye `160.132.*` (oficina) y `30.30.30.*` (POS/planta), además de `10/8`, `192.168/16` y `172.16/12`.

## Tráfico Apache (access logs)

Autodetecta access del ERP en `/var/log/apache2/`:

- `*anitaerp*access*.log` / `*anita-erp*access*.log` (Ferli, Bierzo, AGG, …)
- más candidatos fijos Crown/LAN (`casinosdelrio…`, `anitaerp-lan-access.log`)

Incluye rotados (`.1`, `.gz`). Si el bloque Tráfico sale en 0, revisar nombre del CustomLog del vhost y ACL (`instalar-digest-cron.sh`).

Override manual: `python3 scripts/ops/digest_diario.py --access-log /ruta/al.log`.

## Slow query log (obligatorio para el bloque Slow queries)

El digest prueba, en orden:

1. `OPS_DIGEST_SLOW_LOG` (si está en `.env`)
2. `/var/log/mysql/mariadb-slow.log` (drop-in del script de habilitación)
3. `/var/lib/mysql/anitanextgen-slow.log` (default MySQL 8 en AGG si ya estaba activo)

Lee el archivo vivo y los rotados (`.1`, `.1.gz`, `.2`, `.2.gz`). Acepta el `# Time:` clásico (`261217 8:35:00`) y el ISO de MySQL 8 (`2026-12-17T08:35:00.582346Z`, convertido a hora local).

Si el slow log ya está `ON` en el datadir, **no hace falta reiniciar MySQL**: el cron (root) lo lee solo. Para ACL a `sergio` o path fijo bajo `/var/log/mysql`:

```bash
sudo /var/www/html/anitaERP/scripts/ops/habilitar-slow-log-mysql.sh
```

Eso escribe `zz-anita-slow-log.cnf`, reinicia MySQL (`long_query_time=1`) y deja ACL de lectura a `sergio`.

## Access log Apache

Candidatos: `access.log` y `anitaERP-prod-ssl-ip-access.log` (AGG), vhosts Crown, más descubrimiento de `*access.log` en `/var/log/apache2`. Override: `OPS_DIGEST_ACCESS_LOG` (paths separados por coma).

## Instalar / actualizar cron

```bash
sudo /var/www/html/anitaERP/scripts/ops/instalar-digest-cron.sh
# Probar mail ahora:
sudo /var/www/html/anitaERP/scripts/ops/instalar-digest-cron.sh --con-mail
```

## Manual

```bash
sudo ./scripts/ops-digest-diario.sh              # ayer
sudo ./scripts/ops-digest-diario.sh --hoy --mail # hoy + mail
php artisan ops:enviar-digest-diario --hoy --mail
```

## Prompt Cursor (opcional, si querés profundizar)

```
Leé storage/logs/ops/latest/ (resumen + slow-queries + traffic-top + laravel-errores).
Priorizá slow-queries nuevas/peores, HTTP 500/504 y errores (no solo el top del mail).
Hallazgos cortos; sin escribir BD.
Audits: nunca LIKE '%Modelo%'; usar App\Support\Database\AuditsConsultaSupport (FQCN)
o `php artisan ops:audits-consultar 'App\Models\Ventas\Venta' --id=307234`.
```

## Notas de diagnóstico (Crown / 2026-12)

### `insert into venta` lento (Lock_time ≈ 0)

En samples del slow log el tiempo no es espera de fila (`Lock_time` ~2–3 ms) sino commit durable:
`innodb_flush_log_at_trx_commit=1` + `sync_binlog=1` bajo pico POS. No bajar flush sin OK del operador.
`update comprobante_proveedor.anita_sync_at` por PK con Query_time alto y Lock_time bajo = misma familia (I/O / fsync), no índice faltante.

### `audits` con `LIKE '%CasinoOnline%'` / `LIKE '%Venta%'`

Escanea ~1.8M filas. Usar `AuditsConsultaSupport::recientes` / `porIds` / `porId`, o `php artisan ops:audits-consultar`. El digest omite tinker/`php -r` leyendo el stack completo (`Command line code` / `Standard input code` / `eval()'d code`), no solo la primera línea. También omite `php artisan` con comando inexistente y el OOM de `php -r` cuyo stack queda en `{main}`. Las slow queries de consola (`audits` + `auditable_type LIKE`, con o sin backticks) van en un bloque aparte y no suman al total app.

### Control diario de stock Ferli (`stock:control-ferli-ot`)

El saldo canónico, el reporte Stock por OT y las OT en producción sin movimiento superan 1 s y son del job, no de un usuario. A las 06:30 corre sin validadores (~6 s, `--desde` de ayer). El aviso de las 08:00 compara picking / F1 / egreso una sola vez, precarga los saldos de `OtBucketSaldoSupport` y mira los últimos 30 días (~60 s).

### HTTP 404 `leercuentacajaporcodigo/{codigo}`

El blur con código parcial (ej. `A`) devolvía 404. El lookup ahora responde 200 con `id: 0`.

### Mayor plano OOM 4 GB (2026-12-22 10:39)

Consulta de todas las cuentas en rango largo. Desde el mismo día el período largo + cuentas amplias va a cola (`MayorPlanoCuentaConsultaAsyncSupport`).

### Pago proveedores: MariaDB 1020 en `cuentacontable_saldo_mes`

El 1020 aborta la TX del servidor. El saldo mensual ya no se lee para regrabarlo: `CuentacontableSaldoMesSupport` hace `UPDATE … SET col = col + delta` y, solo en esa sentencia, apaga `innodb_snapshot_isolation` para que la otra grabación espere el lock y sume sobre el valor confirmado. El alta/confirmación/anulación de OP reintenta el bloque entero (`TransaccionServidorSupport::ejecutarConReintento`). En Crown, OPP y OPA numeran en el ERP (`sistema_numerador.numera_en_erp`); el número se reserva una vez, se reusa en el reintento y, si el alta no llega a grabarse, se devuelve cuando sigue siendo el último. Un CBU inválido se corta antes de numerar.

### Interbanking HTTP 500 vacío

GET/POST reintenta 429/5xx y cuerpo vacío (3 intentos). Si el cierre de saldos queda incompleto por error de API, el comando deja el warning y no marca el schedule como ERROR.

### Warnings Laravel ruidosos (Crown / 2026-12)

| Señal en digest | Causa | Estado |
|---|---|---|
| `retmov` + `acumulado_ganancias…retv_empresa` | Crown sin columna `retv_empresa` | Mitigado (`AnitaRetencionEsquemaSupport`) |
| `venibr delete` 206 “not in the database” | Modo mínimo gastro no graba `venibr`; IFX sala no tiene la tabla | Mitigado: `borraAnita` omite tablas del modo mínimo |
| `anita_bridge.list_csv_faltante_reintento` | Reintento UNLOAD/cmd_sql | Mitigado: log a `debug` (no entra en warning+) |

### Warnings Laravel (AGG / 2026-12-23)

| Señal en digest | Causa | Estado |
|---|---|---|
| `zonamult` / `zonm_codjur` | AGG: `zonamult` solo tiene `zonm_codigo`. Fallback `cliente_anita.zonamult_por_jurisdiccion` | En AGG el probe pide solo `zonm_codigo`; no consulta columnas de jurisdicción |
| `waitry.comanda.warning` items not added | SKU sin alta Waitry, `waitry_preparar=0` (V0950) o variación de insumo | Omite no-preparar, insumos a notas, alta de catálogo antes del push |
| Interbanking `date-since no es esperado` | `dia`/`diferidos` no aceptan fechas | UI y `leeMovimientos` solo las mandan en `anteriores`/`zughus` |
| SMTP `421` sesión ~10 min | Exchange corta idle | Cierra el transporte tras cada envío (`CerrarSmtpTrasEnvio`) |
| `estacionamiento.ticket_factura.fallo` + TERM | `ncjetdirect` ejecuta `clear` sin TERM en PHP-FPM | `TERM=dumb` en el proceso |
| `gastronomia.factura.cortesia_total_normalizado` | Cortesía 100 % redondeaba a $0 | `calculaFacturaGeneral` fuerza ±$0,01 antes del CAE |

### Warnings Laravel / tráfico (AGG / 2026-12-24)

| Señal en digest | Causa | Estado |
|---|---|---|
| HTTP 404 lookups (`mozo-gastronomia/leer`, `cliente-vip/leer`, `articulo-catalogo-por-sku`, descuento/ítem estacionamiento) | Blur o SKU/código inexistente | Lookup responde 200 con `id: 0` / `articulo: null` |
| Slow `venta_gastronomia_emision` + `waitry_order_id IN (...) OR ...` | El `OR` con subconsultas no usaba el índice único | Tres lecturas por índice (`emisionesPorWaitryOrderIds`) |
| Deadlock al grabar CAE + ARCA 10016 | CAE otorgado, rollback local, el reintento saltaba al número siguiente y dejaba hueco | Reintento ante deadlock; si ARCA ya tiene el número y el importe coincide, reusa el CAE |
| Interbanking token HTTP 302 Cloudflare | curl no seguía el redirect y no reintentaba | Sigue redirect POST, User-Agent, reintento 302 |
| Hueco FAC B 00008-00850603 | Deadlock 24/12 14:00 tras CAE 86529831286616; la cuenta se facturó como 850604 | Saneado 25/12: FAC recuperada + NC B 00008-00000047 |

### Warnings Laravel / tráfico (AGG / 2026-12-25)

| Señal en digest | Causa | Estado |
|---|---|---|
| HTTP 404 `leerunclienteporcodigo/110`, `descuento-gastronomia/leer/96` y `/2507`, `control-ingreso/buscar-dni` | Código o DNI inexistente devolvía 404 | Lookup responde 200 con `id: 0` / `ok: false` |
| `waitry.comanda.warning` items not added (V0997 y otros) | El alta iba solo a Avellaneda; Kandiko y Rebisco no tenían el SKU | Alta a las tres salas; si Waitry avisa, se reenvía el catálogo de ese place |
| Interbanking cierre 2026-12-25 incompleto | 25/12 es feriado (Navidad); el comando pedía foto de un día sin bancos | `fechaHabilAnterior` salta feriados; el cierre hábil es 2026-12-24 |
| Slow listado artículos `LOWER(...) LIKE` + IN de cuentas | El OR flexible y el subquery de `articulo_cuentacontable` (~200k) pasaban de 1 s | LIKE por collation; cuentas se resuelven antes y, si no hay match, no se recorre la imputación |
| Slow `DELETE bitacora_acceso … LIMIT 50000` | Tanda grande | Lote default 5000 |
| `facturacion.arca.cae_rechazado` con CAE ya otorgado | FECompConsultar cortó; la recuperación persistió FAC B 00008-00850974 | Error solo si la recuperación falla; si recupera, warning `cae_verificacion_recuperada` |
| Residual cierre jornada 25 empresa 1 MP −3900 | A las 09:01 el Z Waitry iba 3900 detrás del asiento; a las 09:30 Z y contabilizado cerraron en 953200 | Sin asiento faltante |
| Impresora `192.168.20.162:9100` timeout 25/12 18:16 | Corte puntual | Puerto alcanzable el 26/12 |

### Warnings Laravel / tráfico (AGG / 2026-12-26)

| Señal en digest | Causa | Estado |
|---|---|---|
| HTTP 500 bingo habilitar turno | `usuario_habilitado_id` 666 no existe; el INSERT caía en la FK | La habilitación rechaza el usuario inexistente con 422 |
| HTTP 404 DELETE línea gastro 412482 | Segundo borrado de una línea ya eliminada (`firstOrFail`) | Si la línea ya no está, responde la cuenta actual |
| `guardaCliente_Uif` codigopostal null | Localidad Pompeya sin CP; el vacío llegaba null a una columna NOT NULL | CP vacío se completa desde la localidad o queda en blanco |
| NC estacionamiento FAC B 00050-00030338 | Cortesía $0,01: desde el 24/12 el mínimo de la NC se mandaba negativo a ARCA | El mínimo fiscal queda en +0,01; el signo lo aplica la grabación |
| Ticket canje 7970 `ncjetdirec` | Salidas 25 y 40 (Caja 4 y 5 Biyemas) sin la t final | Comando corregido; la impresión normaliza el typo |
| Slow `MAX(desdefecha)` padrón ARBA y EXISTS CABA | Sin índice por fecha; recorrían millones de filas | La vigencia lee el período de la última carga o de la última fila |
| Slow cuentas gastro `PV OR identificador_pc` | El OR no usaba índice (~320k filas) | Dos lecturas por índice y `whereIn` |

### Warnings Laravel / tráfico (AGG / 2026-12-27)

| Señal en digest | Causa | Estado |
|---|---|---|
| `facturacion.arca_sin_respuesta` / `waitry.articulo_alta.conexion` a las 01:02, 03:32, 11:02 y 21:02 | Se corta la salida a internet. Desde el 17/12, 14 de 18 minutos con fallas caen 1 o 2 minutos después de la hora o la media hora; ARCA y Waitry fallan juntos | **Abierto:** revisar con redes qué corre cada 30 min en el firewall o el gateway 10.20.30.5. Las cuentas afectadas quedaron facturadas |
| `emitir_factura.fallo` `sin_clasificar` "ARCA no responde…" sin salto a CAEA | Si ARCA no respondía al pedir el último número, el POS recibía el aviso al operador y no lo reconocía como falla de comunicación | `PosFallaArcaSupport` lo clasifica como transporte en gastronomía, estacionamiento y Crown. No cambia la facturación administrativa ni El Bierzo. Falta verlo en un corte real |
| `emitir_factura.fallo` ticket 6619/1 repetido | El sistema bloqueó el duplicado | La cuenta siguiente de esa terminal se facturó por el mismo total. Sin cambios |
| Pedido de CAEA empresa 1 rechazado (15006) | Rechazo de ARCA el 27/12 | El reintento del 28/12 06:30 salió bien; las tres empresas tienen CAEA del 1 al 15/01 |
| HTTP 404 `depmae/leer/40.` | Código de depósito mal tipeado | Lookup responde 200 con `id: 0` y `error`; `depmae/consulta.js` mantiene el aviso |
| HTTP 404 DELETE línea gastro 413369 | Segundo borrado, anterior al arreglo del 27/12 10:24 | Ya corregido (ver 2026-12-26) |
| HTTP 404 `mis-aprobaciones/detalle/ingreso_proveedor/294` | El ingreso sigue pendiente, pero no estaba en la bandeja de ese usuario | **Abierto (menor):** no se determinó por qué |
| Residual cierre jornada 26 empresa 1 MP −15300 | A las 09:02 el Z iba 15300 detrás del asiento | Recalculado el 28/12: Z y contabilizado en 2755400, diferencia 0 |
| Impresora `192.168.40.165` sin respuesta 21:01 y 21:02 | No determinada | Puerto 9100 alcanzable el 28/12 |
| Slow `count(*)` `padron_iibb_arba` (12,57 s) | Cuenta todo el padrón; no se encontró qué lo disparó | Corrió una sola vez. Sin cambios |
| Exportación de OC, error 1390 (28/12 09:36; sale en el digest del 28/12) | `OrdencompraPrecioCambioSupport` ponía todos los ID en un solo `IN` y superaba el límite de parámetros de MySQL | Consultas en lotes de 1000. Probado el listado completo (37.615 OC, 14,3 s, pico 652 MB); falta generar el Excel |

### Warnings Laravel / tráfico (AGG / 2026-12-28)

| Señal en digest | Causa | Estado |
|---|---|---|
| `compras/legajos/{id}/paquete` ~4 s | `scanfactura` por `iotid` tarda ~0,4 s y ~4 s con 5 lecturas a la vez. 864 de los 973 pedidos venían de un cliente Claude en la sesión de Alejandro Blanco | La lista por OC se guarda 2 min en Redis (los errores del bridge no). La primera lectura de cada OC sigue yendo a Anita |
| `paquete` es GET y graba precargas (no sale en el digest) | `materializarPdfsScanAnita` crea la precarga al abrir el legajo. El 28/12 ese cliente creó 17 (6366 a 6382) | Esperado: Alejandro Blanco confirmó el 29/12 que le pidió a Claude generarlas. Se decidió dejar por ahora que abrir el legajo cree la precarga |

Tests nuevos sin ejecutar (PHPUnit bloqueado en producción): `PosFallaArcaSupportTest` y `OrdencompraPrecioCambioLotesTest`.

Para confirmar el salto a CAEA en el próximo corte (estacionamiento no escribe esta línea):

```bash
grep -hE 'gastronomia(_crown)?\.emitir_factura\.reintento_caea' storage/logs/laravel-*.log | cut -c1-300
```

### Warnings Laravel / tráfico (AGG / 2026-12-29)

| Señal en digest | Causa | Estado |
|---|---|---|
| HTTP 500 al exportar Cta. cte. fallos | A `FalloCuentaCorrienteExport` le faltaba el trait `Exportable` | Agregado. Probada la generación de Excel y CSV |
| 404 `/sueldos/plan-cuota/{id}` | `planes_cuota.js` armaba la URL sin `carpetaBase`; lo mismo en `familiares.js` y `concepto/elegibilidad.js` | Los tres usan `carpetaBase` |
| `emitir_factura.fallo` ARCA 10048 (cuenta 329804) | Canje de fidelidad aplicado sobre una cuenta con cigarrillos; el 100 % alcanzó un artículo con impuesto interno | `CanjeFidelidadCuentaExclusivaSupport` exige cuenta vacía y frena la emisión con artículos extra. El POS abre otra cuenta |
| Canjes de premio con artículos extra (no sale en el digest) | 111 cuentas de Biyemas desde el 14/12 (108 en 10.20.30.92) salieron a $0,01 con artículos ajenos al cupón | **Abierto:** decidir si se extiende la misma restricción |
| `envase_factura.sin_handler` (precargas 6484 a 6486) | Worker con la configuración anterior al deploy | El job se reprograma cada 15 min, hasta 6 veces. Las tres facturas se revisaron sin diferencias |
| HTTP 404 al abrir la devolución 171259 | La devolución es de otro centro de costo | Si el usuario no la alcanza, el enlace abre en modo consulta en otra solapa |
| `emitir_factura.releer_numero_arca` 55507 (30/12 01:43) | El POS arrastró el número de la serie CAEA al volver a CAE | El POS descarta el número al cambiar de serie y `GastronomiaNumeroPreviewSupport` lo descarta en el servidor |
| HTTP 404 en búsquedas por código | Tipo de transacción de stock, actividad UIF, partida de gasto y maestros de sueldos | Responden 200. Maestros de sueldos solo con `acepta_vacio=1`, para no afectar pantallas abiertas con el JS anterior |
| `interbanking:persistir-saldos-diarios` falló 07:15 | Banco 322 publica más tarde; el reintento de 09:30 lo completa | A las 07:15 queda solo el aviso; los reintentos siguen marcando error |
| `interbanking:persistir-transferencias` falló 09:00 y 21:00 | Rechazos aislados de acceso en Interbanking | En días hábiles las dos primeras fallas seguidas quedan como aviso; la tercera marca error |
| Diferencia flash Rebisco 28/12 ($8.900) | La FAC B 00030-00055504 se corrigió después de calcular el flash | AyB del flash 3288 corregido en el ERP a 1.836.541,43 el 30/12, sin envío a Anita. Con `FLASH_CAJA_ANITA_ESCRITURA=false` el flash ya no se envía a Anita y `GastronomiaControlFlashSupport` lo lee de `flash_caja`. El control del 28/12 da OK |
| Vending duplicado en tres flashes de julio (no sale en el digest) | En los flashes 2812, 2814 y 2819 el AyB guardado ya incluye el vending, que además está en su columna | AyB restaurado el 30/12 al valor original y los tres quedan validados. La conciliación da OK |

### Warnings Laravel (El Bierzo / 2026-12)

| Señal en digest | Causa | Estado |
|---|---|---|
| `facturacion.pedido.lento` | Pico de facturación: numerador/asiento, y en Villa 100% la grabación síncrona `pendmae`/`pendmov` del remito (un INSERT al bridge por línea) mientras la cola Anita escribe la venta anterior. | Profiler marca `remito_previo_*`. `pendmov` pasa a `insertBatch` (un viaje). Requiere `apiERP.php` nuevo en el bridge; si no, fallback fila por fila. |
| `cliente.anita_bridge.fallo` climae 263 | UPDATE de ficha con fila tomada en Informix; el save del ERP hacía rollback. | Mitigado: `ApiAnita::apiCallEscritura` reintenta lock (debug). Warning solo si se agotan. |
| `cotizacion.leeapi.moneda_extra_ausente` | Maestro Bierzo solo pesos/dólares; euro y PCH no están. | Mitigado: log a `info`. El `warn` de consola se mantiene. |
| HTTP 404 ~2700 | Casi todo scanners externos. En LAN: `asignapreciocliente//{cliente}` sin artículo, y fotos de artículo faltantes. | Digest separa 404 LAN vs externos. JS de pedido/remito no llama el precio sin artículo. |
