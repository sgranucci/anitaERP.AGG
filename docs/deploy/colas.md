# Colas (queues) en AnitaERP

## Configuración (.env)

```env
QUEUE_CONNECTION=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
QUEUE_RETRY_AFTER=7500
```

| Valor | Efecto |
|---|---|
| `redis` | Producción actual. Jobs en Redis; workers `queue:work redis`. |
| `database` | Legacy / transición. Jobs en tabla `jobs`; workers deben ser `queue:work database`. |
| `sync` | Sin cola: el job corre en el mismo request. |

**Obligatorio:** `QUEUE_CONNECTION` y el driver de los workers de Supervisor tienen que coincidir. Si la app encola en `database` y los workers escuchan `redis` (o al revés), los jobs no se procesan y `queue:verificar-pico` alerta pending.

Tablas aún usadas: `failed_jobs` (y `jobs` si algún host queda en `database`).

## Producción — Supervisor (Redis)

Aplicar conf del repo y reiniciar workers:

```bash
sudo ./deploy/queue/aplicar-cola-redis-ahora.sh
```

Copia `deploy/supervisor/anitaERP-queue*.conf` a `/etc/supervisor/conf.d/`, hace `reread`/`update` y reinicia default, padrones, reports y reports-mail.

También existe `deploy/queue/aplicar-supervisor.sh` (instalación / primera vez).

Comandos útiles:

```bash
sudo supervisorctl status 'anitaERP-queue:*'
sudo supervisorctl status anitaERP-queue-padrones
sudo supervisorctl status 'anitaERP-queue-reports:*'
sudo supervisorctl status 'anitaERP-queue-reports-mail:*'
sudo supervisorctl restart 'anitaERP-queue:*'
tail -f storage/logs/queue-worker.log
```

Los workers corren como `www-data` (mismo usuario que Apache).

## Desarrollo — script manual

```bash
chmod +x deploy/queue/queue-worker.sh
./deploy/queue/queue-worker.sh start
./deploy/queue/queue-worker.sh status
./deploy/queue/queue-worker.sh stop
```

Usa `queue:work redis` (alineado con producción).

## Logs rotados

`schedule.log` y `queue-worker.log` rotan con logrotate (ver [logs.md](logs.md)):

```bash
chmod +x deploy/logrotate/aplicar-logrotate.sh
./deploy/logrotate/aplicar-logrotate.sh
```

## Verificación

```bash
php artisan config:show queue.default
# debe mostrar: redis

# Workers vivos (redis o database en transición)
ps -ww -eo args | grep -E '[q]ueue:work'

# Pico gastronomía (mail si pending alto)
php artisan queue:verificar-pico
# o: deploy/queue/verificar-pico.sh
```

Pendientes en Redis: `redis-cli LLEN queues:default` (y `queues:reports`, `queues:padrones`, etc.).

Si quedó backlog en MySQL tras migrar a Redis:

```bash
php artisan queue:work database --queue=default --stop-when-empty --tries=3 --timeout=1900
```

Jobs fallidos: tabla `failed_jobs` o `php artisan queue:failed`.

## Waitry

Los reintentos de comanda usan la cola `default` (`WAITRY_COLA` en config). Sin worker activo, el **primer envío al facturar sigue siendo síncrono**; solo los reintentos quedan pendientes en la cola (`redis` / `jobs` según `QUEUE_CONNECTION`).
