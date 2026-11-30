#!/usr/bin/env bash
# Copia externa: descarga los respaldos cifrados del servidor a esta máquina y comprueba sus huellas.
#   traer_respaldos.sh usuario@servidor llave_ssh carpeta_destino
set -euo pipefail
umask 077
SERVIDOR=${1:?usuario@servidor}; LLAVE=${2:?llave SSH}; DESTINO=${3:?carpeta destino}
mkdir -p "$DESTINO"; chmod 700 "$DESTINO"
ssh -i "$LLAVE" -o BatchMode=yes "$SERVIDOR" 'cd respaldos_kikiitick/diarios && tar -cf - kikiitick-*.tar.gpg kikiitick-*.sha256' | tar -C "$DESTINO" -xf -
(cd "$DESTINO" && for f in kikiitick-*.sha256; do sha256sum -c --quiet "$f"; done)
echo "Respaldos en $DESTINO: $(find "$DESTINO" -name 'kikiitick-*.tar.gpg' | wc -l)"
