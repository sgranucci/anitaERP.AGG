#!/usr/bin/env bash
# Activa slow query log de MySQL en el path que lee el digest ops.
# Requiere root:
#   sudo ./scripts/ops/habilitar-slow-log-mysql.sh

set -euo pipefail

CONF="/etc/mysql/mysql.conf.d/zz-anita-slow-log.cnf"
LOG="/var/log/mysql/mariadb-slow.log"
USER_READ="${OPS_DIGEST_USER:-sergio}"

if [[ "$(id -u)" -ne 0 ]]; then
  echo "Correr con sudo: sudo $0" >&2
  exit 1
fi

echo "== Drop-in MySQL: $CONF =="
cat > "$CONF" <<'EOF'
# anitaERP ops digest — slow queries (>1s)
# Path fijo: scripts/ops/digest_diario.py → SLOW_LOG
[mysqld]
slow_query_log = 1
slow_query_log_file = /var/log/mysql/mariadb-slow.log
long_query_time = 1
log_queries_not_using_indexes = 0
EOF
chmod 644 "$CONF"
echo "  escrito"

echo "== Archivo log + ACL =="
install -o mysql -g adm -m 640 /dev/null "$LOG" 2>/dev/null || {
  touch "$LOG"
  chown mysql:adm "$LOG"
  chmod 640 "$LOG"
}
if command -v setfacl >/dev/null 2>&1; then
  setfacl -m "u:${USER_READ}:rx" /var/log/mysql
  setfacl -m "u:${USER_READ}:r" "$LOG"
  setfacl -d -m "u:${USER_READ}:r" /var/log/mysql
  echo "  ACL u:${USER_READ} OK"
else
  echo "  setfacl no disponible (grupo adm suele alcanzar)"
fi

echo "== Reinicio MySQL =="
systemctl restart mysql
sleep 1
systemctl is-active mysql

echo "== Verificación =="
mysql -NBe "SHOW VARIABLES WHERE Variable_name IN ('slow_query_log','slow_query_log_file','long_query_time');"
ls -la "$LOG"
echo
echo "Listo. El digest de mañana ya puede leer slow queries."
echo "Prueba: sudo /var/www/html/anitaERP/scripts/ops-digest-diario.sh --hoy"
