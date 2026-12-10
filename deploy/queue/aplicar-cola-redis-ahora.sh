#!/bin/bash
# Aplica workers Redis (conf en deploy/supervisor) y reinicia Supervisor.
# Requiere sudo. Uso: sudo ./deploy/queue/aplicar-cola-redis-ahora.sh
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

if [[ "$(id -u)" -ne 0 ]]; then
    echo "Corré con sudo: sudo $0" >&2
    exit 1
fi

cp "$ROOT/deploy/supervisor/anitaERP-queue.conf" /etc/supervisor/conf.d/anitaERP-queue.conf
cp "$ROOT/deploy/supervisor/anitaERP-queue-padrones.conf" /etc/supervisor/conf.d/anitaERP-queue-padrones.conf
cp "$ROOT/deploy/supervisor/anitaERP-queue-reports.conf" /etc/supervisor/conf.d/anitaERP-queue-reports.conf

supervisorctl reread
supervisorctl update
supervisorctl restart 'anitaERP-queue:*' || true
supervisorctl restart anitaERP-queue-padrones || true
supervisorctl restart 'anitaERP-queue-reports:*' || true
supervisorctl restart 'anitaERP-queue-reports-mail:*' || true

echo ""
echo "Estado:"
supervisorctl status 'anitaERP-queue:*' || true
supervisorctl status anitaERP-queue-padrones || true
supervisorctl status 'anitaERP-queue-reports:*' || true
supervisorctl status 'anitaERP-queue-reports-mail:*' || true
echo ""
ps -ww -eo pid,args --no-headers | grep -E '[q]ueue:work' || true
