#!/bin/bash
# Copia binlogs MySQL al directorio SCAN_BINLOG_DIR usando el protocolo de replicación.
# No lee /var/lib/mysql: sirve donde el datadir es 700 y no hay sudo sin password.
#
# Cron (usuario sergio), cada minuto:
#   flock -n ~/.cache/anitaERP-binlog-ship.lock deploy/backup/backup-binlog-ship-client.sh
#
# El archivo activo se vuelve a bajar entero cuando crece (mysqlbinlog --raw no puede
# anexar bytes). Los cerrados se copian una sola vez.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=backup.conf
source "${SCRIPT_DIR}/backup.conf"
[[ -f "${SCRIPT_DIR}/backup.local.conf" ]] && source "${SCRIPT_DIR}/backup.local.conf"

DEST="${SCAN_BINLOG_DIR:-}"
[[ -n "${DEST}" ]] || exit 0

LOG_FILE="${BINLOG_SHIP_LOG:-${BACKUP_DIR}/binlog-ship.log}"

log() {
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*"
}

if [[ -n "${NAS_MOUNT_SOURCE:-}" ]]; then
    NAS_POINT="${NAS_MOUNT_POINT:-/NAS}"
    NAS_MOUNTED="$(findmnt -n -o SOURCE --target "${NAS_POINT}" 2>/dev/null || true)"
    if [[ "${NAS_MOUNTED}" != "${NAS_MOUNT_SOURCE}" ]]; then
        log "ERROR: NAS no está montado desde ${NAS_MOUNT_SOURCE} (ahora: ${NAS_MOUNTED:-nada})"
        exit 1
    fi
fi

mkdir -p "${DEST}" "$(dirname "${LOG_FILE}")"

mapfile -t ROWS < <(mysql -N -e "SHOW BINARY LOGS")
if [[ "${#ROWS[@]}" -eq 0 ]]; then
    log "ERROR: SHOW BINARY LOGS vacío"
    exit 1
fi

# SHOW BINARY LOGS: nombre, bytes y (MySQL 8) Encrypted. El tamaño es la columna 2.
ACTIVE="$(awk '{print $1}' <<<"${ROWS[-1]}")"
BINLOG_PREFIX="${ACTIVE%%.*}"
COPIADOS=0

for row in "${ROWS[@]}"; do
    name="$(awk '{print $1}' <<<"${row}")"
    remote_size="$(awk '{print $2}' <<<"${row}")"
    [[ "${remote_size}" =~ ^[0-9]+$ ]] || remote_size=0
    dest="${DEST}/${name}"
    local_size=0
    [[ -f "${dest}" ]] && local_size="$(stat -c '%s' "${dest}")"
    if [[ "${local_size}" -eq "${remote_size}" && "${remote_size}" -gt 0 ]]; then
        continue
    fi
    mysqlbinlog --read-from-remote-server --raw --result-file="${DEST}/" "${name}"
    got=0
    [[ -f "${dest}" ]] && got="$(stat -c '%s' "${dest}")"
    # El log activo sigue creciendo durante la bajada: alcanza con no quedar cortos.
    if [[ "${name}" == "${ACTIVE}" ]]; then
        if [[ "${got}" -lt "${remote_size}" ]]; then
            log "ERROR: ${name} quedó en ${got} bytes, MySQL informaba ${remote_size}"
            exit 1
        fi
    elif [[ "${got}" -ne "${remote_size}" ]]; then
        log "ERROR: ${name} quedó en ${got} bytes, MySQL informa ${remote_size}"
        exit 1
    fi
    COPIADOS=$((COPIADOS + 1))
    log "Copiado ${name}: ${got} bytes (antes ${local_size})"
done

{
    echo "# Posición ya presente en este directorio. Servidor $(hostname) $(date -Iseconds)"
    mysql -e "SHOW MASTER STATUS\G"
} > "${DEST}/binlog_position.txt"

deleted=0
while IFS= read -r -d '' old; do
    base="$(basename "${old}")"
    [[ "${base}" == "${ACTIVE}" ]] && continue
    rm -f "${old}" && deleted=$((deleted + 1))
done < <(find "${DEST}" -maxdepth 1 -type f -name "${BINLOG_PREFIX}.[0-9]*" -mtime +"${BINLOG_RETENTION_DAYS}" -print0 2>/dev/null || true)

if [[ "${COPIADOS}" -gt 0 || "${deleted}" -gt 0 ]]; then
    log "Fin activos=${#ROWS[@]} actualizados=${COPIADOS} purgados=${deleted} (>${BINLOG_RETENTION_DAYS}d) destino ${DEST}"
fi
