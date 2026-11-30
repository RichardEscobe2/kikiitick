#!/usr/bin/env bash
# Restaura un respaldo en un MariaDB DESECHABLE y sin red, y comprueba que coincide con el manifiesto.
#   GNUPGHOME=<carpeta con la clave privada> probar_restauracion.sh <respaldo.tar.gpg>
# Requiere gpg, mariadb (servidor y cliente) y php en la máquina que lo ejecuta. No toca ninguna base existente.
set -Eeuo pipefail
umask 077
RESPALDO=$(readlink -f "${1:?Indica el respaldo .tar.gpg}")
: "${GNUPGHOME:?Define GNUPGHOME con la clave privada de respaldos}"
TMP=$(mktemp -d -p /dev/shm kk-restauracion.XXXXXX)
fin() { [ -f "$TMP/mariadbd.pid" ] && kill "$(cat "$TMP/mariadbd.pid")" 2>/dev/null && sleep 2; rm -rf "$TMP"; }
trap fin EXIT
fallar() { echo "FALLO: $*"; exit 1; }

if [ -f "$RESPALDO.sha256" ]; then (cd "$(dirname "$RESPALDO")" && sha256sum -c --quiet "$(basename "$RESPALDO").sha256") || fallar "la huella del archivo cifrado no coincide"; echo "Huella del archivo cifrado: correcta"; fi
mkdir "$TMP/x" && gpg --batch --quiet --decrypt "$RESPALDO" | tar -C "$TMP/x" -xf -
(cd "$TMP/x" && sha256sum -c --quiet componentes.sha256) || fallar "un componente está dañado"
cat "$TMP/x/manifiesto.txt"

mariadb-install-db --no-defaults --datadir="$TMP/datos" --auth-root-authentication-method=normal >"$TMP/install.log" 2>&1 || fallar "no se pudo crear la base temporal"
mariadbd --no-defaults --datadir="$TMP/datos" --socket="$TMP/s.sock" --skip-networking --pid-file="$TMP/mariadbd.pid" >"$TMP/mariadbd.log" 2>&1 &
m() { mariadb --no-defaults -S "$TMP/s.sock" -uroot -N -B "$@"; }
for _ in $(seq 1 60); do m -e 'select 1' >/dev/null 2>&1 && break; sleep 1; done
m -e 'CREATE DATABASE restaurada'
zcat "$TMP/x/bd.sql.gz" | m restaurada

tablas=$(m restaurada -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='restaurada' AND table_type='BASE TABLE'")
[ "$tablas" = "$(wc -l < "$TMP/x/conteos.tsv")" ] || fallar "tablas restauradas $tablas ≠ manifiesto"
distintas=0; filas=0
printf '%-34s %10s %10s\n' tabla origen restaurada
while IFS=$'\t' read -r t antes despues; do
    n=$(m restaurada -e "SELECT COUNT(*) FROM \`$t\`" </dev/null)
    marca=""; { [ "$n" = "$antes" ] || [ "$n" = "$despues" ]; } || { marca="  ✗"; distintas=$((distintas + 1)); }
    filas=$((filas + n)); printf '%-34s %10s %10s%s\n' "$t" "$antes" "$n" "$marca"
done < "$TMP/x/conteos.tsv"
[ "$distintas" = 0 ] || fallar "$distintas tablas no coinciden"

mkdir "$TMP/archivos" && tar -C "$TMP/archivos" -xzf "$TMP/x/archivos.tar.gz"
(cd "$TMP/archivos" && sha256sum -c --quiet "$TMP/x/archivos.sha256") || fallar "un archivo no coincide con su huella"
faltan=0
while read -r ruta; do [ -f "$TMP/archivos/private/$ruta" ] || faltan=$((faltan + 1)); done < <(m restaurada -e "SELECT ruta FROM solicitud_documentos WHERE disco='local'")
[ "$faltan" = 0 ] || fallar "faltan $faltan documentos referenciados"

# La APP_KEY respaldada debe descifrar los datos cifrados restaurados.
tar -C "$TMP/x" -xzf "$TMP/x/config.tar.gz"
muestra=$(m restaurada -e "SELECT telefono FROM usuarios WHERE telefono IS NOT NULL LIMIT 1; ")
[ -z "$muestra" ] || printf '%s' "$muestra" | php -r '
  preg_match("/^APP_KEY=\"?base64:([^\"\r\n]+)/m", file_get_contents($argv[1]), $m) || exit(2);
  $k = base64_decode($m[1]); $p = json_decode(base64_decode(trim(stream_get_contents(STDIN))), true);
  if (!hash_equals(hash_hmac("sha256", $p["iv"].$p["value"], $k), $p["mac"])) exit(3);
  exit(openssl_decrypt($p["value"], "aes-256-cbc", $k, 0, base64_decode($p["iv"])) === false ? 4 : 0);
' "$TMP/x/.env.docker" || fallar "la APP_KEY respaldada no descifra los datos"

echo "RESTAURACIÓN CORRECTA: $tablas tablas, $filas filas, $(wc -l < "$TMP/x/archivos.sha256") archivos idénticos, documentos referenciados completos y datos cifrados legibles."
