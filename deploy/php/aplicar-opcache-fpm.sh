#!/bin/bash
# Aplica 99-opcache-anitaERP.ini al FPM activo (8.3 / 8.4 / …) y recarga.
# Uso: sudo ./deploy/php/aplicar-opcache-fpm.sh
# Opcional: PHP_VER=8.3 sudo ./deploy/php/aplicar-opcache-fpm.sh
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
SRC="$ROOT/deploy/php/99-opcache-anitaERP.ini"

if [[ "$(id -u)" -ne 0 ]]; then
    echo "Corré: sudo $0" >&2
    exit 1
fi

if [[ ! -f "$SRC" ]]; then
    echo "No está $SRC" >&2
    exit 1
fi

detectar_ver() {
    if [[ -n "${PHP_VER:-}" ]]; then
        echo "$PHP_VER"
        return
    fi
    # Preferir el FPM activo (systemd). Si hay varios activos, el más alto.
    local ver="" cand unit
    for cand in /etc/php/*/fpm/conf.d; do
        [[ -d "$cand" ]] || continue
        local v
        v="$(basename "$(dirname "$(dirname "$cand")")")"
        unit="php${v}-fpm"
        if systemctl is-active --quiet "$unit" 2>/dev/null; then
            ver="$v"
        fi
    done
    # Fallback: última versión instalada con conf.d
    if [[ -z "$ver" ]]; then
        for cand in /etc/php/*/fpm/conf.d; do
            [[ -d "$cand" ]] || continue
            ver="$(basename "$(dirname "$(dirname "$cand")")")"
        done
    fi
    if [[ -z "$ver" ]]; then
        echo "No hay /etc/php/*/fpm/conf.d — ¿FPM instalado?" >&2
        exit 1
    fi
    echo "$ver"
}

VER="$(detectar_ver)"
DEST="/etc/php/${VER}/fpm/conf.d/99-opcache-anitaERP.ini"
SERVICE="php${VER}-fpm"

if [[ ! -d "/etc/php/${VER}/fpm/conf.d" ]]; then
    echo "No existe /etc/php/${VER}/fpm/conf.d" >&2
    echo "Versiones con FPM:" >&2
    ls -d /etc/php/*/fpm/conf.d 2>/dev/null || true
    exit 1
fi

cp "$SRC" "$DEST"
if systemctl reload "$SERVICE" 2>/dev/null; then
    echo "Reload $SERVICE OK"
else
    echo "No se pudo reload $SERVICE — probá: systemctl restart $SERVICE" >&2
fi

echo "Aplicado $DEST"
if command -v "php${VER}" >/dev/null 2>&1; then
    "php${VER}" -c "/etc/php/${VER}/fpm" -i 2>/dev/null \
        | grep -E 'opcache\.(enable|validate_timestamps|revalidate_freq|memory_consumption|max_accelerated)' \
        | head -20 || true
fi
