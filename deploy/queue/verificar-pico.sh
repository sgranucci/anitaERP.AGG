#!/bin/bash
# Verificación rápida del worker de colas y salud en hora pico (gastronomía / Waitry).
# Uso: deploy/queue/verificar-pico.sh [--json] [--strict]
# Códigos de salida: 0 OK | 1 CRÍTICO | 2 ADVERTENCIA
set -euo pipefail

ROOT="/var/www/html/anitaERP"
LOG_FILE="$ROOT/storage/logs/queue-worker.log"
LARAVEL_LOG="$ROOT/storage/logs/laravel.log"
SUPERVISOR_PROGRAM="anitaERP-queue"
QUEUE_CONNECTION="${QUEUE_CONNECTION:-}"
PENDING_WARN="${PENDING_WARN:-5}"
PENDING_CRITICAL="${PENDING_CRITICAL:-20}"
FAILED_24H_WARN="${FAILED_24H_WARN:-}"
WORKERS_EXPECTED="${WORKERS_EXPECTED:-}"
RESERVED_STUCK_SEC="${RESERVED_STUCK_SEC:-}"
if [[ -z "$WORKERS_EXPECTED" || -z "$RESERVED_STUCK_SEC" || -z "$FAILED_24H_WARN" ]]; then
    read -r CFG_WORKERS CFG_RESERVED CFG_FAILED <<< "$(php -r "
require 'vendor/autoload.php';
\$app = require 'bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo (int) config('queue.workers_numprocs', 3).' '.(int) config('queue.verificacion_pico.reserved_stuck_sec', 2100).' '.(int) config('queue.verificacion_pico.failed_24h_warn', 5);
" 2>/dev/null || echo '3 2100 5')"
    [[ -z "$WORKERS_EXPECTED" ]] && WORKERS_EXPECTED="$CFG_WORKERS"
    [[ -z "$RESERVED_STUCK_SEC" ]] && RESERVED_STUCK_SEC="$CFG_RESERVED"
    [[ -z "$FAILED_24H_WARN" ]] && FAILED_24H_WARN="$CFG_FAILED"
fi
WORKERS_EXPECTED="${WORKERS_EXPECTED:-3}"
RESERVED_STUCK_SEC="${RESERVED_STUCK_SEC:-2100}"
FAILED_24H_WARN="${FAILED_24H_WARN:-5}"
OUTPUT_JSON=false
STRICT=false

# Esperados = numprocs de cada programa Supervisor (no un total único).
# WORKERS_EXPECTED / QUEUE_WORKERS_NUMPROCS solo cubre la cola default si falta el conf.
numprocs_de() {
    local file="$1" program="$2"
    [[ -r "$file" ]] || return 1
    awk -v p="[program:${program}]" '
        $0 == p { found=1; next }
        found && /^\[/ { exit }
        found && /^[ \t]*numprocs=/ {
            sub(/^[ \t]*numprocs=/, "")
            gsub(/[ \t\r]/, "")
            print
            exit
        }
    ' "$file"
}

conf_supervisor() {
    local base="$1"
    if [[ -r "/etc/supervisor/conf.d/${base}" ]]; then
        echo "/etc/supervisor/conf.d/${base}"
    else
        echo "${ROOT}/deploy/supervisor/${base}"
    fi
}

EXPECTED_DEFAULT="$(numprocs_de "$(conf_supervisor anitaERP-queue.conf)" anitaERP-queue || true)"
EXPECTED_DEFAULT="${EXPECTED_DEFAULT:-$WORKERS_EXPECTED}"
EXPECTED_REPORTS="$(numprocs_de "$(conf_supervisor anitaERP-queue-reports.conf)" anitaERP-queue-reports || true)"
EXPECTED_REPORTS="${EXPECTED_REPORTS:-2}"
EXPECTED_REPORTS_MAIL="$(numprocs_de "$(conf_supervisor anitaERP-queue-reports.conf)" anitaERP-queue-reports-mail || true)"
EXPECTED_REPORTS_MAIL="${EXPECTED_REPORTS_MAIL:-1}"
EXPECTED_PADRONES="$(numprocs_de "$(conf_supervisor anitaERP-queue-padrones.conf)" anitaERP-queue-padrones || true)"
EXPECTED_PADRONES="${EXPECTED_PADRONES:-1}"
# Solape al reciclar por --max-time: el proceso viejo termina el job y Supervisor ya levantó el nuevo.
POOL_SLACK=1
# Padrones suma el drenado del schedule (queue:work --stop-when-empty cada minuto).
PADRONES_SLACK=2

usage() {
    cat <<'EOF'
Uso: verificar-pico.sh [opciones]

Opciones:
  --json              Salida JSON (para cron / alertas)
  --strict            Advertencias también devuelven exit 1
  -h, --help          Esta ayuda

Variables de entorno (umbrales):
  PENDING_WARN=5          Jobs pendientes → advertencia
  PENDING_CRITICAL=20     Jobs pendientes → crítico
  RESERVED_STUCK_SEC=2100 Job reservado más de N seg → crítico (default > timeout CAEA)
  FAILED_24H_WARN=5       Fallos en 24 h ≥ N → advertencia
  WORKERS_EXPECTED=3      Fallback de workers de la cola default si no se lee el conf de Supervisor

Códigos de salida: 0 OK | 1 CRÍTICO | 2 ADVERTENCIA
EOF
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --json) OUTPUT_JSON=true ;;
        --strict) STRICT=true ;;
        -h|--help) usage; exit 0 ;;
        *) echo "Opción desconocida: $1" >&2; usage; exit 1 ;;
    esac
    shift
done

cd "$ROOT"

if [[ -z "$QUEUE_CONNECTION" ]]; then
    QUEUE_CONNECTION="$(grep -E '^QUEUE_CONNECTION=' .env 2>/dev/null | cut -d= -f2- | tr -d '\r' || true)"
fi
QUEUE_CONNECTION="${QUEUE_CONNECTION:-sync}"

# --- Worker process(es) ---
# -ww: sin esto ps recorta a 80 columnas y --queue=reports-mail se lee como reports.
# reports-mail tiene numprocs=1 y --max-time=3600: Supervisor lo recicla en ~2 s
# (exit 0 y spawn). El schedule cae en ese segundo y, sin recontar, manda crítico.
contar_workers() {
    WORKER_LINES=()
    WORKER_PIDS=()
    WORKER_ETIMES=()
    DEFAULT_COUNT=0
    REPORTS_COUNT=0
    REPORTS_MAIL_COUNT=0
    PADRONES_COUNT=0
    OTHER_COUNT=0
    # Acepta workers redis o database (transición / hosts mixtos).
    mapfile -t WORKER_LINES < <(ps -ww -eo pid,user,etime,args --no-headers 2>/dev/null \
        | grep -E '[q]ueue:work (redis|database)' || true)
    WORKER_COUNT="${#WORKER_LINES[@]}"
    local line
    for line in "${WORKER_LINES[@]}"; do
        [[ -z "$line" ]] && continue
        WORKER_PIDS+=("$(echo "$line" | awk '{print $1}')")
        WORKER_ETIMES+=("$(echo "$line" | awk '{print $3}')")
        if [[ "$line" == *"--queue=reports-mail"* ]]; then
            REPORTS_MAIL_COUNT=$((REPORTS_MAIL_COUNT + 1))
        elif [[ "$line" == *"--queue=reports"* ]]; then
            REPORTS_COUNT=$((REPORTS_COUNT + 1))
        elif [[ "$line" == *"--queue=padrones"* ]]; then
            PADRONES_COUNT=$((PADRONES_COUNT + 1))
        elif [[ "$line" == *"--queue="* ]]; then
            OTHER_COUNT=$((OTHER_COUNT + 1))
        else
            DEFAULT_COUNT=$((DEFAULT_COUNT + 1))
        fi
    done
}

contar_workers
if [[ "$DEFAULT_COUNT" -eq 0 || "$REPORTS_COUNT" -eq 0 || "$REPORTS_MAIL_COUNT" -eq 0 || "$PADRONES_COUNT" -eq 0 ]]; then
    sleep 5
    contar_workers
fi

# --- Supervisor ---
# El socket es root:root 0700. El schedule corre como www-data y lee el estado
# con sudo -n (deploy/queue/sudoers.anitaerp-queue-status.example). Exit 3 de
# supervisorctl es "hay algún proceso que no está RUNNING"; la salida sigue siendo válida.
SUPERVISOR_STATE=""
SUPERVISOR_RAW=""
# sudoers permite "supervisorctl status <programa>" (un argumento). Sin argumento no entra en la regla.
leer_supervisor() {
    local nombre parte rc ok=0 out=""
    local -a programas=(
        'anitaERP-queue:*'
        'anitaERP-queue-reports:*'
        'anitaERP-queue-reports-mail:*'
        'anitaERP-queue-padrones'
    )
    set +e
    for nombre in "${programas[@]}"; do
        parte="$(supervisorctl status "$nombre" 2>/dev/null)"
        rc=$?
        if [[ "$rc" -ne 0 && "$rc" -ne 3 ]]; then
            parte="$(sudo -n supervisorctl status "$nombre" 2>/dev/null)"
            rc=$?
        fi
        if [[ "$rc" -eq 0 || "$rc" -eq 3 ]] && [[ -n "$parte" ]]; then
            ok=1
            out+="${parte}"$'\n'
        fi
    done
    set -e
    [[ "$ok" -eq 1 ]] || return 1
    printf '%s' "$out"
}
if command -v supervisorctl >/dev/null 2>&1; then
    if SUPERVISOR_RAW="$(leer_supervisor)"; then
        SUPERVISOR_RAW="$(printf '%s\n' "$SUPERVISOR_RAW" | awk '$1 ~ /^anitaERP-queue/ { print }')"
        if [[ -z "$SUPERVISOR_RAW" ]]; then
            SUPERVISOR_STATE="UNKNOWN"
            SUPERVISOR_RAW="sin programas anitaERP-queue en supervisorctl status"
        elif printf '%s\n' "$SUPERVISOR_RAW" | awk '{ print $2 }' | grep -qvx 'RUNNING'; then
            SUPERVISOR_STATE="$(printf '%s\n' "$SUPERVISOR_RAW" | awk '$2 != "RUNNING" { printf "%s %s; ", $1, $2 }')"
            SUPERVISOR_STATE="${SUPERVISOR_STATE%; }"
        else
            SUPERVISOR_STATE="RUNNING"
        fi
    else
        SUPERVISOR_STATE="UNKNOWN"
        SUPERVISOR_RAW="supervisorctl no disponible (sin permisos o sin supervisor)"
    fi
else
    SUPERVISOR_STATE="NO_SUPERVISOR"
    SUPERVISOR_RAW="supervisorctl no instalado"
fi

# --- Cola Laravel (jobs + failed) ---
# Cola padrones: un job de importación ARBA/CABA dura horas (timeout en config/padrones_iibb.php).
# Se mide aparte, contra su propio timeout, y no dispara la alerta general de reservado.
read -r JOBS_PENDING JOBS_RESERVED JOBS_DELAYED JOBS_OLDEST_RESERVED_SEC FAILED_24H FAILED_TOTAL \
    PADRON_OLDEST_RESERVED_SEC PADRON_JOB_TIMEOUT \
    <<< "$(php -r "
require 'vendor/autoload.php';
\$app = require 'bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\$now = time();
\$cola = (string) config('padrones_iibb.cola', 'padrones');
\$reserved = (int) DB::table('jobs')->whereNotNull('reserved_at')->count();
\$delayed = (int) DB::table('jobs')->whereNull('reserved_at')->where('available_at', '>', \$now)->count();
\$pending = (int) DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', \$now)->count();
\$oldestReserved = DB::table('jobs')->whereNotNull('reserved_at')->where('queue', '!=', \$cola)->min('reserved_at');
\$stuckSec = \$oldestReserved ? max(0, \$now - (int) \$oldestReserved) : 0;
\$oldestPadron = DB::table('jobs')->whereNotNull('reserved_at')->where('queue', \$cola)->min('reserved_at');
\$stuckPadron = \$oldestPadron ? max(0, \$now - (int) \$oldestPadron) : 0;
\$failed24 = (int) DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
\$failedTotal = (int) DB::table('failed_jobs')->count();
echo \$pending.' '.\$reserved.' '.\$delayed.' '.\$stuckSec.' '.\$failed24.' '.\$failedTotal.' '.\$stuckPadron.' '.(int) config('padrones_iibb.job_timeout', 7200);
")"

# --- queue:monitor ---
MONITOR_JSON=""
if MONITOR_JSON="$(php artisan queue:monitor database:default --json 2>/dev/null)"; then
    :
else
    MONITOR_JSON="{}"
fi

# --- Log worker ---
LOG_LINES=0
LOG_MTIME=""
if [[ -f "$LOG_FILE" ]]; then
    LOG_LINES="$(wc -l <"$LOG_FILE" | tr -d ' ')"
    LOG_MTIME="$(stat -c '%y' "$LOG_FILE" 2>/dev/null | cut -d. -f1 || date -r "$LOG_FILE" '+%Y-%m-%d %H:%M:%S' 2>/dev/null || echo '?')"
fi
LOG_TAIL=""
if [[ -f "$LOG_FILE" && "$LOG_LINES" -gt 0 ]]; then
    LOG_TAIL="$(tail -3 "$LOG_FILE" 2>/dev/null | tr '\n' ' | ' | sed 's/ | $//')"
fi

# --- Señales Waitry / emisión (últimos 60 min en laravel.log) ---
WAITRY_OK_60M=0
WAITRY_FAIL_60M=0
ANITA_FAIL_60M=0
if [[ -f "$LARAVEL_LOG" ]]; then
    CUTOFF="$(date -d '60 minutes ago' '+%Y-%m-%d %H:%M' 2>/dev/null || date -v-60M '+%Y-%m-%d %H:%M' 2>/dev/null || echo '')"
    if [[ -n "$CUTOFF" ]]; then
        RECENT="$(awk -v cut="$CUTOFF" '
            \$0 >= cut { print }
        ' "$LARAVEL_LOG" 2>/dev/null | tail -50000 || true)"
        WAITRY_OK_60M="$(echo "$RECENT" | grep -c 'waitry\.comanda\.ok' || true)"
        WAITRY_FAIL_60M="$(echo "$RECENT" | grep -cE 'waitry\.comanda\.(fallo|error|reintento)' || true)"
        ANITA_FAIL_60M="$(echo "$RECENT" | grep -c 'facturacion\.anita_bridge\.fallo' || true)"
    fi
fi

# --- Evaluación ---
ISSUES_CRITICAL=()
ISSUES_WARN=()

if [[ "$QUEUE_CONNECTION" != "database" && "$QUEUE_CONNECTION" != "redis" ]]; then
    ISSUES_WARN+=("QUEUE_CONNECTION=$QUEUE_CONNECTION (cola desactivada; worker no procesa jobs Laravel)")
fi

# Un job recién tomado (reserved de pocos segundos) es trabajo normal, no un worker de menos.
cola_exigida() {
    [[ "$JOBS_PENDING" -ge "$PENDING_WARN" ]] && return 0
    [[ "$JOBS_RESERVED" -gt 0 && "$JOBS_OLDEST_RESERVED_SEC" -ge "$RESERVED_STUCK_SEC" ]] && return 0
    return 1
}

evaluar_pool() {
    local nombre="$1" count="$2" expected="$3" slack="$4"
    local tope=$((expected + slack))
    if [[ "$count" -eq 0 ]]; then
        ISSUES_CRITICAL+=("Sin workers de cola ${nombre} (esperados=${expected})")
        return
    fi
    if [[ "$count" -lt "$expected" ]] && cola_exigida; then
        ISSUES_WARN+=("Workers ${nombre}=${count} (esperados=${expected})")
    elif [[ "$count" -gt "$tope" ]] && cola_exigida; then
        ISSUES_WARN+=("Workers ${nombre}=${count} (esperados=${expected}, tope=${tope})")
    fi
}

if [[ "$WORKER_COUNT" -eq 0 ]]; then
    ISSUES_CRITICAL+=("Sin proceso queue:work redis|database")
else
    evaluar_pool "default" "$DEFAULT_COUNT" "$EXPECTED_DEFAULT" "$POOL_SLACK"
    evaluar_pool "reports" "$REPORTS_COUNT" "$EXPECTED_REPORTS" "$POOL_SLACK"
    evaluar_pool "reports-mail" "$REPORTS_MAIL_COUNT" "$EXPECTED_REPORTS_MAIL" "$POOL_SLACK"
    evaluar_pool "padrones" "$PADRONES_COUNT" "$EXPECTED_PADRONES" "$PADRONES_SLACK"
    if [[ "$OTHER_COUNT" -gt 0 ]]; then
        ISSUES_WARN+=("Workers de cola no reconocida=${OTHER_COUNT}")
    fi
fi

if [[ "$SUPERVISOR_STATE" == "RUNNING" && "$WORKER_COUNT" -eq 0 ]]; then
    ISSUES_CRITICAL+=("Supervisor RUNNING pero no hay proceso queue:work")
elif [[ "$SUPERVISOR_STATE" =~ ^(FATAL|BACKOFF|STOPPED|EXITED)$ ]]; then
    ISSUES_CRITICAL+=("Supervisor $SUPERVISOR_PROGRAM en estado $SUPERVISOR_STATE")
fi

if [[ "$JOBS_PENDING" -ge "$PENDING_CRITICAL" ]]; then
    ISSUES_CRITICAL+=("Cola pending=$JOBS_PENDING (≥$PENDING_CRITICAL)")
elif [[ "$JOBS_PENDING" -ge "$PENDING_WARN" ]]; then
    ISSUES_WARN+=("Cola pending=$JOBS_PENDING (≥$PENDING_WARN)")
fi

if [[ "$JOBS_RESERVED" -gt 0 && "$JOBS_OLDEST_RESERVED_SEC" -ge "$RESERVED_STUCK_SEC" ]]; then
    ISSUES_CRITICAL+=("Job reservado ${JOBS_OLDEST_RESERVED_SEC}s (≥${RESERVED_STUCK_SEC}s)")
fi

# Job de padrones: solo alerta si supera su timeout + 5 min (el worker debería haberlo cortado antes).
PADRON_STUCK_SEC=$((PADRON_JOB_TIMEOUT + 300))
if [[ "$PADRON_OLDEST_RESERVED_SEC" -ge "$PADRON_STUCK_SEC" ]]; then
    ISSUES_CRITICAL+=("Job padrones reservado ${PADRON_OLDEST_RESERVED_SEC}s (≥${PADRON_STUCK_SEC}s, timeout ${PADRON_JOB_TIMEOUT}s)")
fi

if [[ "$FAILED_24H" -ge "$FAILED_24H_WARN" ]]; then
    ISSUES_WARN+=("failed_jobs últimas 24h=$FAILED_24H")
fi

if [[ "$WAITRY_FAIL_60M" -gt 0 && "$WAITRY_OK_60M" -eq 0 && "$JOBS_PENDING" -gt 0 ]]; then
    ISSUES_WARN+=("Waitry: fallos recientes sin OK en 60 min y cola con pendientes")
fi

EXIT_CODE=0
if [[ ${#ISSUES_CRITICAL[@]} -gt 0 ]]; then
    EXIT_CODE=1
elif [[ ${#ISSUES_WARN[@]} -gt 0 ]]; then
    EXIT_CODE=2
fi
if [[ "$STRICT" == true && "$EXIT_CODE" -eq 2 ]]; then
    EXIT_CODE=1
fi

STATUS="OK"
if [[ "$EXIT_CODE" -eq 1 ]]; then
    STATUS="CRITICO"
elif [[ "$EXIT_CODE" -eq 2 ]]; then
    STATUS="ADVERTENCIA"
fi

TIMESTAMP="$(date '+%Y-%m-%d %H:%M:%S %z')"

if [[ "$OUTPUT_JSON" == true ]]; then
    python3 - <<PY
import json
print(json.dumps({
    "timestamp": "$TIMESTAMP",
    "status": "$STATUS",
    "exit_code": $EXIT_CODE,
    "queue_connection": "$QUEUE_CONNECTION",
    "worker_count": $WORKER_COUNT,
    "worker_pools": {
        "default": {"count": $DEFAULT_COUNT, "expected": $EXPECTED_DEFAULT},
        "reports": {"count": $REPORTS_COUNT, "expected": $EXPECTED_REPORTS},
        "reports_mail": {"count": $REPORTS_MAIL_COUNT, "expected": $EXPECTED_REPORTS_MAIL},
        "padrones": {"count": $PADRONES_COUNT, "expected": $EXPECTED_PADRONES}
    },
    "worker_pids": $(printf '%s\n' "${WORKER_PIDS[@]:-}" | python3 -c 'import json,sys; print(json.dumps([x for x in sys.stdin.read().splitlines() if x]))'),
    "supervisor_state": "$SUPERVISOR_STATE",
    "jobs": {
        "pending": $JOBS_PENDING,
        "reserved": $JOBS_RESERVED,
        "delayed": $JOBS_DELAYED,
        "oldest_reserved_sec": $JOBS_OLDEST_RESERVED_SEC,
    },
    "failed_jobs_24h": $FAILED_24H,
    "failed_jobs_total": $FAILED_TOTAL,
    "queue_monitor": json.loads('''$MONITOR_JSON''') if '''$MONITOR_JSON'''.strip() else {},
    "log_worker": {"lines": $LOG_LINES, "mtime": "$LOG_MTIME"},
    "laravel_60m": {
        "waitry_ok": $WAITRY_OK_60M,
        "waitry_fail": $WAITRY_FAIL_60M,
        "anita_bridge_fail": $ANITA_FAIL_60M,
    },
    "issues_critical": $(printf '%s\n' "${ISSUES_CRITICAL[@]:-}" | python3 -c 'import json,sys; print(json.dumps([x for x in sys.stdin.read().splitlines() if x]))'),
    "issues_warn": $(printf '%s\n' "${ISSUES_WARN[@]:-}" | python3 -c 'import json,sys; print(json.dumps([x for x in sys.stdin.read().splitlines() if x]))'),
}, ensure_ascii=False))
PY
    exit "$EXIT_CODE"
fi

echo "=== anitaERP cola — verificación pico ==="
echo "Fecha:              $TIMESTAMP"
echo "Estado:             $STATUS (exit $EXIT_CODE)"
echo "QUEUE_CONNECTION:   $QUEUE_CONNECTION"
echo ""
echo "--- Worker ---"
if [[ "$WORKER_COUNT" -eq 0 ]]; then
    echo "Procesos queue:work: 0 (NINGUNO)"
else
    echo "Procesos queue:work: $WORKER_COUNT"
    echo "  default:      ${DEFAULT_COUNT} / ${EXPECTED_DEFAULT}"
    echo "  reports:      ${REPORTS_COUNT} / ${EXPECTED_REPORTS}"
    echo "  reports-mail: ${REPORTS_MAIL_COUNT} / ${EXPECTED_REPORTS_MAIL}"
    echo "  padrones:     ${PADRONES_COUNT} / ${EXPECTED_PADRONES}"
    for i in "${!WORKER_LINES[@]}"; do
        echo "  PID ${WORKER_PIDS[$i]}  uptime ${WORKER_ETIMES[$i]}"
    done
fi
echo "Supervisor:         $SUPERVISOR_RAW"
echo ""
echo "--- Cola database:default ---"
php artisan queue:monitor database:default 2>/dev/null || echo "(queue:monitor no disponible)"
echo "pending=$JOBS_PENDING  reserved=$JOBS_RESERVED  delayed=$JOBS_DELAYED  reservado_mas_viejo=${JOBS_OLDEST_RESERVED_SEC}s"
echo "failed_jobs 24h=$FAILED_24H  total=$FAILED_TOTAL"
echo ""
echo "--- Log worker ---"
echo "Archivo: $LOG_FILE ($LOG_LINES líneas, modificado $LOG_MTIME)"
if [[ -n "$LOG_TAIL" ]]; then
    echo "Últimas líneas: $LOG_TAIL"
fi
echo ""
echo "--- Laravel últimos 60 min ---"
echo "waitry.comanda.ok: $WAITRY_OK_60M | waitry fallos/reintentos: $WAITRY_FAIL_60M | anita_bridge.fallo: $ANITA_FAIL_60M"
echo ""

if [[ ${#ISSUES_CRITICAL[@]} -gt 0 ]]; then
    echo "CRÍTICO:"
    printf '  - %s\n' "${ISSUES_CRITICAL[@]}"
fi
if [[ ${#ISSUES_WARN[@]} -gt 0 ]]; then
    echo "ADVERTENCIA:"
    printf '  - %s\n' "${ISSUES_WARN[@]}"
fi
if [[ "$EXIT_CODE" -eq 0 ]]; then
    echo "Todo OK."
fi

echo ""
echo "Schedule Laravel (recomendado): queue:verificar-pico cada 5 min 22–23 h vía schedule:run (www-data)."
echo "Mail alertas: QUEUE_VERIFICACION_PICO_EMAIL (SMTP Office365, mismo stack que auditoría Anita)."
echo "Log: $ROOT/storage/logs/queue-verificar-pico.log"

exit "$EXIT_CODE"
