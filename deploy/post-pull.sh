#!/bin/bash
# Después del git pull, en cada instalación:
#   ./deploy/post-pull.sh
# Con root, además alinea el worker de padrones a Redis (si la cola ya es redis)
# e instala el cron del digest:
#   sudo ./deploy/post-pull.sh --completo
#
# No pisa claves que ya están en .env. Crown apaga padrones si faltan;
# el resto los deja prendidos. No copia el .env de otro servidor.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

COMPLETO=0
for arg in "$@"; do
  [[ "$arg" == "--completo" ]] && COMPLETO=1
done

if [[ ! -f .env ]]; then
  echo "No hay .env en $ROOT" >&2
  exit 1
fi

if [[ "$COMPLETO" -eq 1 && "$(id -u)" -ne 0 ]]; then
  echo "Con --completo hace falta root: sudo $0 --completo" >&2
  exit 1
fi

empresa_raw="$(grep -E '^EMPRESA=' .env | head -1 | cut -d= -f2- | tr -d '"' | tr -d "'")"
empresa="$(printf '%s' "$empresa_raw" | tr '[:lower:]' '[:upper:]' | sed 's/[[:space:]]*$//')"
if [[ -z "$empresa" ]]; then
  echo "Falta EMPRESA en .env" >&2
  exit 1
fi

env_valor() {
  local key="$1"
  # grep sin match sale 1. Con set -e y pipefail eso cortaba el script
  # antes del fallback (OPS_DIGEST_EMAIL vacío en El Bierzo).
  { grep -E "^${key}=" .env || true; } | head -1 | cut -d= -f2- | tr -d '"' | tr -d "'"
}

set_if_missing() {
  local key="$1" val="$2"
  if grep -qE "^${key}=" .env; then
    return 0
  fi
  if [[ -n "$(tail -c 1 .env || true)" ]]; then
    echo >> .env
  fi
  printf '%s=%s\n' "$key" "$val" >> .env
  echo "  .env + ${key}=${val}"
}

echo "== ${empresa} =="
echo "== .env (solo claves que faltan) =="

if [[ "$empresa" == "CROWN" ]]; then
  set_if_missing PADRON_IIBB_HABILITADO false
  set_if_missing PADRON_IIBB_BANDEJA_HABILITADA false
  set_if_missing PADRON_IIBB_ALERTAR_VENCIDOS false
  set_if_missing PADRON_IIBB_ARCHIVOS_PURGA_HABILITADA false
  set_if_missing PADRON_IIBB_ARBA_SYNC_HABILITADO false
else
  set_if_missing PADRON_IIBB_HABILITADO true
fi

cola="$(env_valor QUEUE_CONNECTION)"
cola="${cola:-redis}"
if [[ "$cola" == "redis" ]]; then
  set_if_missing PADRON_IIBB_COLA_CONEXION redis
else
  set_if_missing PADRON_IIBB_COLA_CONEXION "$cola"
  echo "  QUEUE_CONNECTION=${cola}: el schedule de padrones queda en esa conexión."
  echo "  No pases el worker a redis hasta que la aplicación también encole en redis."
fi

set_if_missing LOG_LEVEL warning
set_if_missing OPS_DIGEST_HABILITADO true
mail_ops="$(env_valor OPS_DIGEST_EMAIL)"
if [[ -z "$mail_ops" ]]; then
  mail_ops="$(env_valor QUEUE_VERIFICACION_PICO_EMAIL)"
  mail_ops="${mail_ops:-sergiogranucci@gmail.com}"
  set_if_missing OPS_DIGEST_EMAIL "$mail_ops"
fi
set_if_missing OPS_DIGEST_RETENER_DIAS 7
set_if_missing OPS_DIGEST_HORA_MAIL 09:15

log_level="$(env_valor LOG_LEVEL)"
if [[ "$log_level" == "debug" ]]; then
  echo "  LOG_LEVEL=debug. Conviene warning en producción; no lo cambié."
fi

echo "== config y vistas =="
php artisan config:cache
php artisan view:cache

echo "== migraciones pendientes =="
echo "  En horario de venta se frenan solo las que afectan a la facturación."
php artisan migraciones:aplicar --no-interaction

echo "== worker de padrones =="
conf_sup="/etc/supervisor/conf.d/anitaERP-queue-padrones.conf"
worker_cmd=""
if [[ -r "$conf_sup" ]]; then
  worker_cmd="$(grep -E '^command=' "$conf_sup" || true)"
  echo "  $worker_cmd"
else
  echo "  No pude leer $conf_sup"
fi

reservados="0"
pendientes="0"
if php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!Illuminate\Support\Facades\Schema::hasTable("jobs")) { echo "0 0\n"; exit; }
$r = Illuminate\Support\Facades\DB::table("jobs")->where("queue", "padrones")->whereNotNull("reserved_at")->count();
$p = Illuminate\Support\Facades\DB::table("jobs")->where("queue", "padrones")->whereNull("reserved_at")->count();
echo $r." ".$p."\n";
' > /tmp/anita-post-pull-jobs.txt 2>/dev/null; then
  read -r reservados pendientes < /tmp/anita-post-pull-jobs.txt || true
fi
rm -f /tmp/anita-post-pull-jobs.txt
echo "  jobs padrones: ${pendientes} pendientes, ${reservados} en curso"

if [[ "$worker_cmd" == *database* && "$cola" == "redis" ]]; then
  if [[ "$COMPLETO" -eq 1 && "$reservados" == "0" ]]; then
    echo "  Paso el worker de padrones a redis"
    cp deploy/supervisor/anitaERP-queue-padrones.conf "$conf_sup"
    supervisorctl reread
    supervisorctl update anitaERP-queue-padrones
    supervisorctl restart anitaERP-queue-padrones
    supervisorctl status anitaERP-queue-padrones || true
    if [[ "$pendientes" != "0" ]]; then
      echo "  Quedan ${pendientes} en la tabla jobs. Cuando no haya importación en curso:"
      echo "  php artisan queue:work database --queue=padrones --stop-when-empty --tries=1 --timeout=7200"
    fi
  elif [[ "$reservados" != "0" ]]; then
    echo "  Hay una importación en curso. No reinicio el worker."
    echo "  Cuando termine: sudo $0 --completo"
  else
    echo "  Sigue en database. Para pasarlo a redis: sudo $0 --completo"
  fi
elif [[ "$worker_cmd" == *redis* ]]; then
  echo "  Ya escucha redis."
fi

echo "== digest 09:15 =="
if [[ -f /etc/cron.d/anitaERP-ops-digest ]]; then
  echo "  Cron ya instalado."
elif [[ "$COMPLETO" -eq 1 ]]; then
  "$ROOT/scripts/ops/instalar-digest-cron.sh"
else
  echo "  Falta el cron. sudo $0 --completo"
fi

echo
echo "Listo en ${empresa}."
