#!/usr/bin/env bash
# Envía un PDF a impresora CUPS con validación previa y espera del trabajo.
# Uso en tabla salida.comando:
#   /var/www/html/anitaERP/bin/imprimir-pedido.sh "%s" NOMBRE_COLA_CUPS
set -euo pipefail

FILE="${1:?falta ruta del PDF}"
COLA="${2:?falta nombre de cola CUPS}"

TIMEOUT="${IMPRESION_PEDIDO_TIMEOUT:-60}"
PDF_ADAPTADO=""

limpiar_pdf_adaptado() {
  if [[ -n "${PDF_ADAPTADO}" && -f "${PDF_ADAPTADO}" ]]; then
    rm -f "${PDF_ADAPTADO}"
  fi
}
trap limpiar_pdf_adaptado EXIT

if [[ ! -f "$FILE" ]]; then
  echo "Archivo no encontrado: $FILE" >&2
  exit 1
fi

if ! command -v lp >/dev/null 2>&1; then
  echo "Comando lp no disponible (CUPS no instalado)." >&2
  exit 1
fi

# Cola BIE_PS_231 → socket://192.168.59.231:9100. Si CUPS no tiene la cola
# pero el equipo responde en JetDirect, se manda el PDF igual (VersaLink acepta PDF).
# En JetDirect no corre el fit-to-page de CUPS: algunas Xerox recortan el borde
# superior (~1 renglón). Se baja el contenido unos puntos (configurable).
enviar_jetdirect_bie() {
  local cola="$1"
  local file="$2"
  local subred="${IMPRESION_BIE_SUBRED:-192.168.59}"
  # Positivo = desplaza hacia abajo. 14 pt ≈ 5 mm ≈ un renglón de factura.
  local offset_pt="${IMPRESION_BIE_JETDIRECT_OFFSET_PT:-14}"
  local octeto host tmp payload ec pdf_tmp=""

  if [[ ! "$cola" =~ ^BIE_PS_([0-9]+)$ ]]; then
    return 1
  fi
  if ! command -v nc >/dev/null 2>&1; then
    return 1
  fi

  octeto="${BASH_REMATCH[1]}"
  host="${subred}.${octeto}"
  if ! nc -z -w 3 "$host" 9100 >/dev/null 2>&1; then
    return 1
  fi

  payload="$file"
  if [[ "$offset_pt" =~ ^[0-9]+$ ]] && (( offset_pt > 0 )) && command -v gs >/dev/null 2>&1; then
    pdf_tmp="$(mktemp --suffix=.pdf)"
    if gs -q -dSAFER -dBATCH -dNOPAUSE -dNOOUTERSAVE \
        -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 \
        -c "<< /Install { 0 -${offset_pt} translate } >> setpagedevice" \
        -sOutputFile="$pdf_tmp" -f "$file" >/dev/null 2>&1 \
        && [[ -s "$pdf_tmp" ]]; then
      payload="$pdf_tmp"
    else
      rm -f "$pdf_tmp"
      pdf_tmp=""
    fi
  fi

  tmp="$(mktemp)"
  {
    printf '\033%%-12345X@PJL JOB NAME="anitaERP"\r\n'
    printf '@PJL SET PAPER=A4\r\n'
    printf '@PJL ENTER LANGUAGE = PDF\r\n'
    cat "$payload"
    printf '\r\n\033%%-12345X@PJL EOJ\r\n\033%%-12345X'
  } > "$tmp"
  rm -f "$pdf_tmp"

  ec=0
  nc -N -w 60 "$host" 9100 < "$tmp" || ec=$?
  rm -f "$tmp"
  if [[ "$ec" -ne 0 ]]; then
    echo "La cola «${cola}» no está en CUPS y falló el envío a ${host}:9100." >&2
    return 1
  fi

  echo "Cola «${cola}» ausente en CUPS. PDF enviado a ${host}:9100."
  return 0
}

# Xerox B230 acepta el PDF y CUPS da el trabajo por terminado, pero no dibuja
# fuentes CID embebidas (DejaVu del pedido). La factura usa Times y sí sale.
# Se convierten esas fuentes a trazos antes de enviar.
adaptar_pdf_xerox_b230() {
  local info
  info="$(lpoptions -p "$COLA" 2>/dev/null || true)"
  if ! grep -q 'B230' <<<"$info"; then
    return 0
  fi
  if command -v pdffonts >/dev/null 2>&1; then
    if ! pdffonts "$FILE" 2>/dev/null | awk 'NR>2 { print }' | grep -qE 'CID|TrueType'; then
      return 0
    fi
  fi
  if ! command -v gs >/dev/null 2>&1; then
    echo "La impresora «${COLA}» (Xerox B230) no imprime el pedido: faltan las fuentes que esa impresora puede dibujar y no está Ghostscript." >&2
    return 1
  fi

  PDF_ADAPTADO="$(mktemp --suffix=.pdf)"
  if ! gs -dSAFER -dBATCH -dNOPAUSE -dNoOutputFonts -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -sOutputFile="$PDF_ADAPTADO" "$FILE" >/dev/null 2>&1; then
    echo "No se pudo adaptar el PDF del pedido para la Xerox B230 («${COLA}»)." >&2
    return 1
  fi
  if [[ ! -s "$PDF_ADAPTADO" ]]; then
    echo "El PDF adaptado para la Xerox B230 («${COLA}») quedó vacío." >&2
    return 1
  fi
  FILE="$PDF_ADAPTADO"
  return 0
}

if ! lpstat -p "$COLA" >/dev/null 2>&1; then
  if enviar_jetdirect_bie "$COLA" "$FILE"; then
    exit 0
  fi
  echo "La cola de impresión «${COLA}» no existe o no es accesible." >&2
  exit 1
fi

STATE="$(lpstat -p "$COLA" 2>&1 || true)"
if echo "$STATE" | grep -qiE 'disabled|rejecting|paused'; then
  echo "La impresora «${COLA}» no acepta trabajos: ${STATE}" >&2
  exit 1
fi

# Algunas Xerox exigen usuario y contraseña en IPP (auth-info-required).
# CUPS acepta el trabajo y el backend lo rechaza: queda en cola y no imprime.
# En ese caso se manda el PDF por JetDirect, que estas VersaLink aceptan.
AUTH="$(lpoptions -p "$COLA" 2>/dev/null | tr ' ' '\n' | sed -n 's/^auth-info-required=//p' | head -1 || true)"
if [[ "$AUTH" == *username* || "$AUTH" == *password* ]]; then
  if enviar_jetdirect_bie "$COLA" "$FILE"; then
    exit 0
  fi
  echo "La cola «${COLA}» pide usuario y contraseña y no se pudo enviar al puerto 9100." >&2
  exit 1
fi

adaptar_pdf_xerox_b230

# Pedir A4 a una impresora cargada con Letter (BIE_PS_204) la deja retenida hasta
# liberarla desde el panel; con Letter + fit-to-page el PDF A4 sale ~6% más chico, pero sale.
# IMPRESION_PAPEL_MEDIA_COLAS="BIE_PS_204=Letter,OTRA=cola" pisa IMPRESION_PAPEL_MEDIA por cola.
MEDIA="${IMPRESION_PAPEL_MEDIA:-A4}"
IFS=',' read -r -a MEDIA_COLAS <<<"${IMPRESION_PAPEL_MEDIA_COLAS:-}"
for par in "${MEDIA_COLAS[@]}"; do
  par="${par// /}"
  if [[ "${par%%=*}" == "$COLA" && -n "${par#*=}" ]]; then
    MEDIA="${par#*=}"
  fi
done
if [[ "${MEDIA,,}" == "cola" ]]; then
  MEDIA="$(lpoptions -p "$COLA" -l 2>/dev/null | sed -n 's/^PageSize[^:]*:.*\*\([^ ]*\).*/\1/p' | head -1)"
  MEDIA="${MEDIA:-A4}"
fi

LP_OUT="$(lp -d "$COLA" -o "media=${MEDIA}" -o fit-to-page "$FILE" 2>&1)" || {
  echo "Error al enviar a la cola «${COLA}»: ${LP_OUT}" >&2
  exit 1
}

JOB_ID="$(echo "$LP_OUT" | sed -n 's/^request id is \([^ ]*\).*/\1/p')"
if [[ -z "$JOB_ID" ]]; then
  exit 0
fi

ELAPSED=0
while (( ELAPSED < TIMEOUT )); do
  if ! lpstat -W not-completed -o "$JOB_ID" 2>/dev/null | grep -q "$JOB_ID"; then
    exit 0
  fi
  sleep 1
  ELAPSED=$((ELAPSED + 1))
done

echo "Timeout (${TIMEOUT}s): el trabajo «${JOB_ID}» no terminó en la cola «${COLA}»." >&2
cancel -a "$JOB_ID" 2>/dev/null || true
exit 1
