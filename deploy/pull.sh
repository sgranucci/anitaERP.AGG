#!/bin/bash
# Baja cambios y corre post-pull.sh, frenando ANTES del git pull si alguna migración
# entrante afecta a la facturación fuera de la ventana tranquila (06:00-09:00).
#
# Uso:
#   ./deploy/pull.sh
#   ./deploy/pull.sh --ya          # fuerza en horario de venta
#   sudo ./deploy/pull.sh --completo
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

YA=0
COMPLETO=0
POST_ARGS=()
for arg in "$@"; do
  case "$arg" in
    --ya) YA=1 ;;
    --completo) COMPLETO=1; POST_ARGS+=("$arg") ;;
    *) POST_ARGS+=("$arg") ;;
  esac
done

# --completo necesita root. Se valida antes del git pull: si no, el código queda bajado y el script falla después.
if [[ "$COMPLETO" -eq 1 && "$(id -u)" -ne 0 ]]; then
  echo "--completo necesita root. Corra: sudo $0 --completo" >&2
  exit 1
fi

echo "== fetch =="
git fetch origin

rama_remota="$(git rev-parse --abbrev-ref --symbolic-full-name '@{u}' 2>/dev/null || echo 'origin/main')"

if [[ "$YA" -eq 0 ]]; then
  php artisan migraciones:aplicar --revisar-pull="$rama_remota"
fi

echo "== git pull ($rama_remota) =="
git pull --ff-only

if [[ "$YA" -eq 1 ]]; then
  MIGRACIONES_FACTURACION_FRENO=false "$ROOT/deploy/post-pull.sh" "${POST_ARGS[@]}"
else
  "$ROOT/deploy/post-pull.sh" "${POST_ARGS[@]}"
fi
