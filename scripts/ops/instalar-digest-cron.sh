#!/usr/bin/env bash
# Instala cron 09:15 ART (12:15 UTC) + ACL de lectura + prueba (digest hoy, sin mail salvo --con-mail).
# Requiere root:
#   sudo ./scripts/ops/instalar-digest-cron.sh
#   sudo ./scripts/ops/instalar-digest-cron.sh --con-mail

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
CON_MAIL=0
for arg in "$@"; do
  [[ "$arg" == "--con-mail" ]] && CON_MAIL=1
done

if [[ "$(id -u)" -ne 0 ]]; then
  echo "Correr con sudo: sudo $0" >&2
  exit 1
fi

echo "== Cron 09:15 ART / 12:15 UTC (ayer + mail) =="
cp "$ROOT/deploy/cron/anitaERP-ops-digest" /etc/cron.d/anitaERP-ops-digest
chmod 644 /etc/cron.d/anitaERP-ops-digest
echo "  /etc/cron.d/anitaERP-ops-digest"

echo "== ACL lectura logs (usuario sergio) =="
if command -v setfacl >/dev/null 2>&1; then
  setfacl -m u:sergio:rx /var/log/mysql 2>/dev/null || true
  setfacl -m u:sergio:r /var/log/mysql/mariadb-slow.log 2>/dev/null || true
  setfacl -d -m u:sergio:r /var/log/mysql 2>/dev/null || true
  setfacl -m u:sergio:rx /var/log/apache2 2>/dev/null || true
  setfacl -m u:sergio:r /var/log/apache2/*access*.log 2>/dev/null || true
  setfacl -m u:sergio:r /var/log/apache2/*access*.log.* 2>/dev/null || true
  echo "  ACL OK"
else
  echo "  setfacl no disponible"
fi

echo "== Prueba digest --hoy (retención 7d) =="
if [[ "$CON_MAIL" -eq 1 ]]; then
  "$ROOT/scripts/ops-digest-diario.sh" --hoy --mail
else
  "$ROOT/scripts/ops-digest-diario.sh" --hoy
  echo "  (sin mail; para probar envío: sudo $0 --con-mail)"
fi

echo
echo "Listo. Cron: 09:15 hora Argentina (12:15 UTC). Destino mail: OPS_DIGEST_EMAIL en .env"
echo "Doc: $ROOT/docs/ops/digest-diario.md"
