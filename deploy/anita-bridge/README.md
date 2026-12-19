# Bridge Anita (`apiERP.php`)

Copia canónica del bridge HTTP → Informix. **No** se sirve desde este repo: vive en el servidor Anita.

| Cliente | Archivo en repo | Destino en Anita |
|---|---|---|
| El Bierzo / genérico | `/apiERP.php` (raíz del repo) | `http://192.168.59.103/apiERP.php` (Bierzo) |
| **Crown** | `apiERP.crown.php` | `ac-server1:/usr2/www/http/apiERP.php` |

`insertBatch` graba varias filas en un solo viaje (`sql` con varios INSERT). El remito Bierzo lo usa para `pendmov`. El bridge vivo tiene que tener este `apiERP.php`; si responde `acc desconocida insertBatch`, el ERP vuelve al insert fila por fila.

## Crown — deploy

```bash
# Backup remoto + subir
ssh ac-server1 'cp -a /usr2/www/http/apiERP.php /usr2/www/http/apiERP.php.bak-$(date +%Y%m%d%H%M)'
scp deploy/anita-bridge/apiERP.crown.php ac-server1:/usr2/www/http/apiERP.php
```

## Fixes disco lleno (2026-12, informe Jose Luis)

1. `register_shutdown_function` → borra `cmd_sql.*.sql` / `.csv` / `.ret` aunque PHP muera por memoria/tiempo.
2. JSON en stream (sin `$dataArr` gigante): listados largos permitidos.
3. Barre restos `cmd_sql.*` > 1 h (procesos matados por OOM/SIGKILL).
Sin tope de tamaño/filas: el stream + la limpieza alcanzan.
