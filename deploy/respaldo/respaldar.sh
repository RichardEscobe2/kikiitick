#!/usr/bin/env bash
# Respaldo cifrado de KikiiTick (se ejecuta en el servidor, junto a docker compose).
#
# Contiene: volcado de MariaDB, archivos de storage/app (privados y públicos), configuración que no está en Git
# (incluye APP_KEY, sin la cual los datos cifrados no se recuperan) y un manifiesto con conteos y huellas.
# Se cifra con una clave PÚBLICA: el servidor puede crear respaldos pero no leerlos.
#
# Configuración (fuera de Git): $KIKITICK_RESPALDOS/config → DESTINATARIO, RETENER_DIARIOS, RETENER_SEMANALES, COPIA_EXTERNA_CMD
set -Eeuo pipefail
umask 077
export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin

APP=${KIKITICK_APP:-$HOME/kikiitick}
BASE=${KIKITICK_RESPALDOS:-$HOME/respaldos_kikiitick}
RETENER_DIARIOS=14
RETENER_SEMANALES=8
COPIA_EXTERNA_CMD=""
# shellcheck disable=SC1091
[ -f "$BASE/config" ] && . "$BASE/config"
: "${DESTINATARIO:?Falta DESTINATARIO en $BASE/config}"

mkdir -p "$BASE/diarios" "$BASE/semanales"
REGISTRO="$BASE/registro.log"
anotar() { printf '%s %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*" | tee -a "$REGISTRO"; }

exec 9>"$BASE/.candado"
flock -n 9 || { anotar "OMITIDO: ya hay un respaldo en curso"; exit 0; }

TMP=$(mktemp -d -p /dev/shm kk-respaldo.XXXXXX 2>/dev/null || mktemp -d -p "$BASE" .tmp.XXXXXX)   # en memoria: nada en claro al disco
fin() {
    local codigo=$?
    rm -rf "$TMP"
    rm -f "$BASE"/diarios/*.part
    if [ "$codigo" -ne 0 ]; then
        anotar "FALLO: el respaldo terminó con código $codigo"
        echo "FALLO $(date -u +%Y-%m-%dT%H:%M:%SZ)" > "$BASE/ultimo_estado"
    fi
}
trap fin EXIT

[ "$(df --output=avail -k "$BASE" | tail -1)" -ge 512000 ] || { anotar "Menos de 500 MB libres"; exit 3; }

cd "$APP"
D=(docker compose --env-file .env.docker)
# La contraseña viaja por MYSQL_PWD dentro del contenedor: no aparece en la lista de procesos ni en los registros.
sql() { "${D[@]}" exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot -N -B "$MARIADB_DATABASE" -e "$0"' "$1" </dev/null; }
contar() {
    local consulta="" t
    while read -r t; do
        consulta+="${consulta:+ UNION ALL }SELECT '$t', COUNT(*) FROM \`$t\`"
    done < <(sql "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name")
    sql "$consulta" | sort
}

anotar "Inicio"
for intento in 1 2 3 4 5; do
    contar > "$TMP/antes.tsv"
    "${D[@]}" exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump -uroot --single-transaction --routines --triggers --events --hex-blob "$MARIADB_DATABASE"' </dev/null | gzip > "$TMP/bd.sql.gz"
    contar > "$TMP/despues.tsv"
    cmp -s "$TMP/antes.tsv" "$TMP/despues.tsv" && break
    anotar "Hubo escrituras durante el volcado (intento $intento)"
done
zcat "$TMP/bd.sql.gz" | tail -n 3 | grep -q "Dump completed" || { anotar "El volcado quedó incompleto"; exit 4; }
join -t "$(printf '\t')" "$TMP/antes.tsv" "$TMP/despues.tsv" > "$TMP/conteos.tsv"
[ -s "$TMP/conteos.tsv" ] || { anotar "Sin conteos"; exit 4; }

"${D[@]}" exec -T backend sh -c 'cd /var/www/html/storage/app && find private public -type f -print0 | sort -z | xargs -0 -r sha256sum' </dev/null > "$TMP/archivos.sha256"
"${D[@]}" exec -T backend tar -C /var/www/html/storage/app -czf - private public </dev/null > "$TMP/archivos.tar.gz"
gzip -t "$TMP/archivos.tar.gz"

config=()
for f in .env.docker docker-compose.override.yml docker/nginx-ssl.conf; do [ -f "$f" ] && config+=("$f"); done
tar -chzf "$TMP/config.tar.gz" "${config[@]}"   # -h: el override puede ser un enlace al archivo versionado

{
    echo "fecha=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    echo "commit=$(git rev-parse HEAD)"
    echo "tablas=$(wc -l < "$TMP/conteos.tsv")"
    echo "archivos=$(wc -l < "$TMP/archivos.sha256")"
} > "$TMP/manifiesto.txt"
( cd "$TMP" && sha256sum bd.sql.gz archivos.tar.gz config.tar.gz conteos.tsv archivos.sha256 > componentes.sha256 )

nombre="kikiitick-$(date -u +%Y%m%dT%H%M%SZ).tar.gpg"
tar -C "$TMP" -cf - manifiesto.txt componentes.sha256 conteos.tsv archivos.sha256 bd.sql.gz archivos.tar.gz config.tar.gz \
    | gpg --batch --quiet --homedir "$BASE/gnupg" --trust-model always --encrypt --recipient "$DESTINATARIO" --output "$BASE/diarios/$nombre.part"
mv "$BASE/diarios/$nombre.part" "$BASE/diarios/$nombre"
( cd "$BASE/diarios" && sha256sum "$nombre" > "$nombre.sha256" )

[ "$(date -u +%u)" = 7 ] && cp -p "$BASE/diarios/$nombre" "$BASE/diarios/$nombre.sha256" "$BASE/semanales/"
rotar() { find "$1" -maxdepth 1 -name 'kikiitick-*.tar.gpg' | sort -r | tail -n +"$(($2 + 1))" | while read -r viejo; do rm -f "$viejo" "$viejo.sha256"; anotar "Retirado $(basename "$viejo")"; done; }
rotar "$BASE/diarios" "$RETENER_DIARIOS"
rotar "$BASE/semanales" "$RETENER_SEMANALES"

estado=OK
if [ -n "$COPIA_EXTERNA_CMD" ]; then
    if $COPIA_EXTERNA_CMD "$BASE/diarios/$nombre"; then anotar "Copia externa enviada"; else anotar "FALLO la copia externa"; estado=SIN_COPIA_EXTERNA; fi
else
    anotar "Sin destino externo configurado (COPIA_EXTERNA_CMD)"
fi

anotar "$estado $nombre $(stat -c %s "$BASE/diarios/$nombre") bytes · $(wc -l < "$TMP/conteos.tsv") tablas · $(wc -l < "$TMP/archivos.sha256") archivos"
echo "$estado $(date -u +%Y-%m-%dT%H:%M:%SZ) $nombre" > "$BASE/ultimo_estado"
tail -n 2000 "$REGISTRO" > "$REGISTRO.tmp" && mv "$REGISTRO.tmp" "$REGISTRO"
