#!/usr/bin/env bash
# Instala (o actualiza) el respaldo diario en el servidor:  instalar.sh <clave_publica.asc> [hora_utc:minuto]
set -euo pipefail
umask 077
CLAVE=${1:?Indica el archivo con la clave pública de cifrado}
HORA=${2:-09:15}   # 03:15 en el centro de México
APP=${KIKITICK_APP:-$HOME/kikiitick}
BASE=${KIKITICK_RESPALDOS:-$HOME/respaldos_kikiitick}

mkdir -p "$BASE/gnupg" "$BASE/diarios" "$BASE/semanales"
chmod 700 "$BASE" "$BASE/gnupg"
gpg --batch --quiet --homedir "$BASE/gnupg" --import "$CLAVE"
huella=$(gpg --batch --homedir "$BASE/gnupg" --with-colons --show-keys "$CLAVE" | awk -F: '$1=="fpr"{print $10; exit}')
if gpg --batch --homedir "$BASE/gnupg" --list-secret-keys 2>/dev/null | grep -q .; then echo "El servidor no debe tener claves privadas." >&2; exit 1; fi
[ -f "$BASE/config" ] || cat > "$BASE/config" <<CONF
DESTINATARIO=$huella
RETENER_DIARIOS=14
RETENER_SEMANALES=8
# Comando que recibe la ruta del respaldo cifrado y lo copia fuera del servidor (p. ej. un guion con «aws s3 cp»).
COPIA_EXTERNA_CMD=""
CONF
linea="${HORA#*:} ${HORA%:*} * * * $APP/deploy/respaldo/respaldar.sh >> $BASE/cron.log 2>&1"
{ crontab -l 2>/dev/null | grep -v 'deploy/respaldo/respaldar.sh' || true; echo "$linea"; } | crontab -
echo "Instalado. Destinatario $huella"
crontab -l | grep respaldar.sh
