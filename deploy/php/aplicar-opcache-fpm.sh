#!/bin/bash
# Aplica 99-opcache-anitaERP.ini al FPM 8.4 y recarga. Requiere sudo.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
SRC="$ROOT/deploy/php/99-opcache-anitaERP.ini"
DEST="/etc/php/8.4/fpm/conf.d/99-opcache-anitaERP.ini"

if [[ "$(id -u)" -ne 0 ]]; then
    echo "Corré: sudo $0" >&2
    exit 1
fi

cp "$SRC" "$DEST"
systemctl reload php8.4-fpm
echo "Aplicado $DEST"
php8.4 -i | grep -E 'opcache\.(enable|validate_timestamps|revalidate_freq|memory_consumption)' | head -20
