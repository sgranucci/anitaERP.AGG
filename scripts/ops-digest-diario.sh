#!/usr/bin/env bash
# Digest diario ops: slow query MariaDB + tráfico Apache + errores Laravel.
# Opcionalmente envía mail (Laravel) con --mail.
#
# Pensado para cron como root (lectura de /var/log/mysql y /var/log/apache2).
# Escribe poco disco: top acotado + retención (default 7 días) en storage/logs/ops/.
#
# Uso:
#   sudo ./scripts/ops-digest-diario.sh                 # ayer
#   sudo ./scripts/ops-digest-diario.sh --hoy
#   sudo ./scripts/ops-digest-diario.sh --fecha 2026-12-13
#   sudo ./scripts/ops-digest-diario.sh --mail          # genera ayer + mail
#   sudo ./scripts/ops-digest-diario.sh --hoy --mail
#
# Cron 09:15 ART (12:15 UTC): deploy/cron/anitaERP-ops-digest

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

OUT_BASE="$ROOT/storage/logs/ops"
mkdir -p "$OUT_BASE"
chmod 775 "$OUT_BASE" 2>/dev/null || true

# chown inicial: el día YYYY-MM-DD lo crea Python como root; se vuelve a
# aplicar ownership DESPUÉS del digest (si no, latest queda ilegible para sergio).
fix_ops_ownership() {
  if [[ "$(id -u)" -ne 0 ]]; then
    return 0
  fi
  chown -R sergio:erpadmin "$OUT_BASE" 2>/dev/null \
    || chown -R sergio:sergio "$OUT_BASE" 2>/dev/null \
    || true
  chmod -R ug+rwX "$OUT_BASE" 2>/dev/null || true
}

fix_ops_ownership

WANT_MAIL=0
PY_ARGS=()
for arg in "$@"; do
  case "$arg" in
    --mail) WANT_MAIL=1 ;;
    *) PY_ARGS+=("$arg") ;;
  esac
done

# Retención / paths desde .env si están (poco disco).
if [[ -f "$ROOT/.env" ]]; then
  RET=$(grep -E '^OPS_DIGEST_RETENER_DIAS=' "$ROOT/.env" | tail -1 | cut -d= -f2- | tr -d '"' | tr -d "'" || true)
  if [[ -n "${RET:-}" ]]; then
    export OPS_DIGEST_RETENER_DIAS="$RET"
  fi
  SLOW=$(grep -E '^OPS_DIGEST_SLOW_LOG=' "$ROOT/.env" | tail -1 | cut -d= -f2- | tr -d '"' | tr -d "'" || true)
  if [[ -n "${SLOW:-}" ]]; then
    export OPS_DIGEST_SLOW_LOG="$SLOW"
  fi
  ACC=$(grep -E '^OPS_DIGEST_ACCESS_LOG=' "$ROOT/.env" | tail -1 | cut -d= -f2- | tr -d '"' | tr -d "'" || true)
  if [[ -n "${ACC:-}" ]]; then
    export OPS_DIGEST_ACCESS_LOG="$ACC"
  fi
fi

export PYTHONUNBUFFERED=1
/usr/bin/python3 "$ROOT/scripts/ops/digest_diario.py" "${PY_ARGS[@]}"
fix_ops_ownership

if [[ "$WANT_MAIL" -eq 1 ]]; then
  MAIL_ARGS=(ops:enviar-digest-diario --mail)
  # Propagar --hoy / --fecha al comando de mail
  for arg in "${PY_ARGS[@]}"; do
    case "$arg" in
      --hoy) MAIL_ARGS+=(--hoy) ;;
      --fecha) ;; # valor en el siguiente
      --fecha=*)
        MAIL_ARGS+=("$arg")
        ;;
      *)
        if [[ "${prev:-}" == "--fecha" ]]; then
          MAIL_ARGS+=(--fecha="$arg")
        fi
        ;;
    esac
    prev="$arg"
  done
  /usr/bin/php "$ROOT/artisan" "${MAIL_ARGS[@]}"
fi
