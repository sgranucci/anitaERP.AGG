#!/bin/bash
# Backup anitaERP: mysqldump + gzip, validación, snapshot binlog, sync remoto opcional.
# Cron sugerido (usuario sergio): 0 6,18 * * * /var/www/html/anitaERP/deploy/backup/backup-db.sh

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=backup.conf
source "${SCRIPT_DIR}/backup.conf"
[[ -f "${SCRIPT_DIR}/backup.local.conf" ]] && source "${SCRIPT_DIR}/backup.local.conf"

TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
OUTPUT="${BACKUP_DIR}/${DB_NAME}_${TIMESTAMP}.sql.gz"
BINLOG_DIR="${BACKUP_DIR}/binlog"
FAILED=0

mkdir -p "${BACKUP_DIR}" "${BINLOG_DIR}"
mkdir -p "$(dirname "${LOG_FILE}")"
touch "${LOG_FILE}" 2>/dev/null || true
chmod 664 "${LOG_FILE}" 2>/dev/null || true

log() {
    local msg="[$(date '+%Y-%m-%d %H:%M:%S')] $*"
    echo "${msg}"
    echo "${msg}" >> "${LOG_FILE}" 2>/dev/null || echo "${msg}" >> "${BACKUP_DIR}/backup-db.log"
}

log_error() {
    log "ERROR: $*"
    FAILED=1
}

log_warn() {
    log "WARN: $*"
}

if [[ ! -f "${HOME}/.my.cnf" ]]; then
    log_error "no existe ${HOME}/.my.cnf (chmod 600)"
    log_error "Ejecutar: ${SCRIPT_DIR}/setup-mycnf.sh  (lee DB_* del .env del proyecto)"
    exit 1
fi

log "Inicio backup ${DB_NAME} -> ${OUTPUT} (host $(hostname))"

if ! mysqldump \
    --single-transaction \
    --routines \
    --triggers \
    --events \
    "${DB_NAME}" | gzip > "${OUTPUT}"; then
    log_error "mysqldump falló"
    rm -f "${OUTPUT}"
    exit 1
fi

BYTES="$(stat -c '%s' "${OUTPUT}" 2>/dev/null || echo 0)"
if [[ "${BYTES}" -lt "${MIN_BACKUP_BYTES}" ]]; then
    log_error "dump demasiado chico (${BYTES} bytes < ${MIN_BACKUP_BYTES})"
    rm -f "${OUTPUT}"
    exit 1
fi

if ! gzip -t "${OUTPUT}"; then
    log_error "gzip -t falló (archivo corrupto)"
    rm -f "${OUTPUT}"
    exit 1
fi

SIZE="$(du -h "${OUTPUT}" | awk '{print $1}')"
log "Backup OK (${SIZE}, ${BYTES} bytes)"

# Posición binlog (referencia PITR)
if SNAPSHOT="$("${SCRIPT_DIR}/backup-binlog-snapshot.sh" 2>&1)"; then
    log "Binlog snapshot: ${SNAPSHOT}"
else
    log_warn "snapshot binlog no generado"
fi

# Copia binlogs cerrados si sudo NOPASSWD está configurado.
# El Bierzo no tiene sudo sin password: los binlogs los manda backup-binlog-ship-client.sh.
if [[ "${SKIP_BINLOG_ROOT_COPY:-0}" == "1" ]]; then
    log "Binlog files: los copia backup-binlog-ship-client.sh (sin sudo)"
else
    BINLOG_COPY_ERR="$(mktemp)"
    if sudo -n "${SCRIPT_DIR}/backup-binlog-copy-root.sh" >"${BINLOG_COPY_ERR}" 2>&1; then
        log "Binlog files: $(tr '\n' ' ' <"${BINLOG_COPY_ERR}" | sed 's/[[:space:]]*$//')"
    else
        log_warn "binlog files no copiados (sudoers → deploy/backup/sudoers.anitaERP-backup-binlog.example): $(head -c 200 "${BINLOG_COPY_ERR}" | tr '\n' ' ')"
    fi
    rm -f "${BINLOG_COPY_ERR}"
fi

# Retención dumps.
# -H: BACKUP_DIR puede ser un symlink (en .210 apunta a /scan/anitaERP_Backup) y find NO
# sigue un symlink pasado como argumento salvo que se le pida. Sin esto encontraba 0
# archivos y la retención no borraba nunca: se habían juntado 121 dumps (58 GB) informando
# "0 eliminado(s)" en cada corrida.
DELETED=0
FAILED_RM=0
while IFS= read -r -d '' old; do
    # Sin -f: si el borrado falla (permisos en el share CIFS) se entera.
    if rm "${old}" 2>/dev/null; then
        DELETED=$((DELETED + 1))
    else
        FAILED_RM=$((FAILED_RM + 1))
    fi
done < <(find -H "${BACKUP_DIR}" -maxdepth 1 -name "${DB_NAME}_*.sql.gz" -mtime +"${RETENTION_DAYS}" -print0 2>/dev/null || true)
log "Retención dumps: ${DELETED} eliminado(s) (> ${RETENTION_DAYS} días)"
if [[ "${FAILED_RM}" -ne 0 ]]; then
    log_warn "retención: ${FAILED_RM} dump(s) no se pudieron borrar (revisar permisos en ${BACKUP_DIR})"
fi

# Copia al NAS (u otro mount ya presente). El dump local queda aunque esta copia falle.
if [[ -n "${NAS_COPY_DIR:-}" ]]; then
    if [[ -n "${NAS_MOUNT_SOURCE:-}" ]]; then
        NAS_POINT="${NAS_MOUNT_POINT:-/NAS}"
        NAS_MOUNTED="$(findmnt -n -o SOURCE --target "${NAS_POINT}" 2>/dev/null || true)"
        if [[ "${NAS_MOUNTED}" != "${NAS_MOUNT_SOURCE}" ]]; then
            log_error "NAS no está montado desde ${NAS_MOUNT_SOURCE} (ahora: ${NAS_MOUNTED:-nada}). Dump local conservado en ${OUTPUT}"
        fi
    fi
    if [[ "${FAILED}" -eq 0 ]]; then
        mkdir -p "${NAS_COPY_DIR}/binlog"
        NAS_DEST="${NAS_COPY_DIR}/$(basename "${OUTPUT}")"
        # El NFS de El Bierzo no deja chgrp (el archivo queda de nobody). Sin --no-owner
        # rsync copia los bytes y igual sale con código 23.
        if command -v rsync >/dev/null 2>&1; then
            rsync -a --no-owner --no-group "${OUTPUT}" "${NAS_DEST}" || log_error "copia NAS del dump falló (rsync)"
        else
            cp -f "${OUTPUT}" "${NAS_DEST}" || log_error "copia NAS del dump falló (cp)"
        fi
        if [[ "${FAILED}" -eq 0 ]]; then
            SRC_BYTES="$(stat -c '%s' "${OUTPUT}")"
            DEST_BYTES="$(stat -c '%s' "${NAS_DEST}" 2>/dev/null || echo 0)"
            if [[ "${SRC_BYTES}" != "${DEST_BYTES}" ]]; then
                log_error "copia NAS con tamaño distinto (${DEST_BYTES} != ${SRC_BYTES})"
                rm -f "${NAS_DEST}"
            elif ! gzip -t "${NAS_DEST}"; then
                log_error "copia NAS no pasa gzip -t"
                rm -f "${NAS_DEST}"
            else
                log "Copia NAS OK ($(du -h "${NAS_DEST}" | awk '{print $1}')) -> ${NAS_DEST}"
            fi
        fi
        SNAP_NAS="$(find -H "${BINLOG_DIR}" -maxdepth 1 -name 'binlog_snapshot_*.txt' -printf '%T@ %p\n' 2>/dev/null | sort -n | tail -1 | awk '{print $2}')"
        if [[ -n "${SNAP_NAS}" ]]; then
            cp -f "${SNAP_NAS}" "${NAS_COPY_DIR}/binlog/" || log_warn "no se pudo copiar el snapshot de binlog al NAS"
        fi
        NAS_DELETED=0
        while IFS= read -r -d '' old; do
            if rm "${old}" 2>/dev/null; then
                NAS_DELETED=$((NAS_DELETED + 1))
            else
                log_warn "no se pudo borrar en NAS: ${old}"
            fi
        done < <(find -H "${NAS_COPY_DIR}" -maxdepth 1 -name "${DB_NAME}_*.sql.gz" -mtime +"${RETENTION_DAYS}" -print0 2>/dev/null || true)
        log "Retención NAS: ${NAS_DELETED} dump(s) eliminado(s) (> ${RETENTION_DAYS} días)"
    fi
fi

# Sync remoto (solo si REMOTE_SYNC_ENABLED=1 y REMOTE_HOST definido — típ. AGG .210)
if [[ "${REMOTE_SYNC_ENABLED}" == "1" && -n "${REMOTE_HOST}" ]]; then
    SSH_OPTS=(-o BatchMode=yes -o ConnectTimeout=15)
    [[ -f "${REMOTE_SSH_KEY}" ]] && SSH_OPTS+=(-i "${REMOTE_SSH_KEY}")
    RSYNC_SSH="ssh ${SSH_OPTS[*]}"
    REMOTE="${REMOTE_USER}@${REMOTE_HOST}:${REMOTE_DIR}/"
    REMOTE_BINLOG="${REMOTE_USER}@${REMOTE_HOST}:${REMOTE_DIR}/binlog/"

    sync_with_rsync_or_scp() {
        local label="$1"
        local remote_path="$2"
        shift 2
        if command -v rsync >/dev/null 2>&1 \
            && rsync -az -e "${RSYNC_SSH}" "$@" "${remote_path}" 2>/dev/null; then
            log "Sync ${label} OK (rsync) -> ${REMOTE_HOST}"
            return 0
        fi
        if scp "${SSH_OPTS[@]}" "$@" "${remote_path}" 2>/dev/null; then
            log "Sync ${label} OK (scp) -> ${REMOTE_HOST}"
            return 0
        fi
        log_warn "sync ${label} falló hacia ${REMOTE_HOST} (rsync y scp)"
        return 1
    }

    if ssh "${SSH_OPTS[@]}" "${REMOTE_USER}@${REMOTE_HOST}" "mkdir -p '${REMOTE_DIR}/binlog'"; then
        sync_with_rsync_or_scp "dump" "${REMOTE}" "${OUTPUT}" || true

        if [[ "${REMOTE_SYNC_BINLOG_FILES}" == "1" ]] && [[ -d "${BINLOG_DIR}" ]] && compgen -G "${BINLOG_DIR}/binlog.[0-9]*" >/dev/null; then
            sync_with_rsync_or_scp "binlog files" "${REMOTE_BINLOG}" "${BINLOG_DIR}"/binlog.[0-9]* || true
        fi

        if compgen -G "${BINLOG_DIR}/binlog_snapshot_"*.txt >/dev/null; then
            sync_with_rsync_or_scp "binlog snapshots" "${REMOTE_BINLOG}" "${BINLOG_DIR}"/binlog_snapshot_*.txt || true
        fi

        # Retención en el receptor: el .211 no corre backup-db.sh, así que sin esto los
        # dumps se acumulan (ya pasó: /var al 100%, rsyncs truncados). Misma ventana que
        # acá. Defensa en profundidad: cron de purge-receiver.sh en el .211.
        if PURGE_OUT="$(ssh "${SSH_OPTS[@]}" "${REMOTE_USER}@${REMOTE_HOST}" bash -s -- \
            "${REMOTE_DIR}" "${DB_NAME}" "${RETENTION_DAYS}" "${BINLOG_RETENTION_DAYS}" <<'REMOTE_PURGE'
set -euo pipefail
BACKUP_DIR="$1"
DB_NAME="$2"
RETENTION_DAYS="$3"
BINLOG_RETENTION_DAYS="$4"
d=0
while IFS= read -r -d '' old; do
    rm "${old}" && d=$((d+1)) || true
done < <(find -H "${BACKUP_DIR}" -maxdepth 1 -name "${DB_NAME}_*.sql.gz" -mtime +"${RETENTION_DAYS}" -print0 2>/dev/null || true)
b=0
if [[ -d "${BACKUP_DIR}/binlog" ]]; then
    while IFS= read -r -d '' old; do
        rm "${old}" && b=$((b+1)) || true
    done < <(find -H "${BACKUP_DIR}/binlog" -maxdepth 1 \( -name 'binlog.*' -o -name 'binlog_snapshot_*.txt' \) -mtime +"${BINLOG_RETENTION_DAYS}" -print0 2>/dev/null || true)
fi
echo "dumps=${d} binlog=${b} (retencion ${RETENTION_DAYS}/${BINLOG_RETENTION_DAYS}d)"
REMOTE_PURGE
        )"; then
            log "Retención remota ${REMOTE_HOST}: ${PURGE_OUT}"
        else
            log_warn "retención remota en ${REMOTE_HOST} falló"
        fi
    else
        log_warn "SSH a ${REMOTE_HOST} falló — ejecutar una vez: ${SCRIPT_DIR}/setup-ssh-replica.sh"
    fi
fi

if [[ "${FAILED}" -ne 0 ]]; then
    exit 1
fi

log "Fin"
