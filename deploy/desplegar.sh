#!/usr/bin/env bash
# Despliegue en el servidor con reversión automática:  deploy/desplegar.sh [rama]
# Respalda, etiqueta las imágenes actuales, actualiza (solo avance rápido), construye y comprueba la salud; si algo falla
# vuelve al commit y a las imágenes anteriores. Las migraciones solo se añaden: la reversión no deshace el esquema.
set -Eeuo pipefail
umask 022
APP=${KIKITICK_APP:-$HOME/kikiitick}
RAMA=${1:-kikitiick_9no}
cd "$APP"
D=(docker compose --env-file .env.docker)

[ -z "$(git status --porcelain --untracked-files=no)" ] || { echo "Hay cambios locales sin confirmar en el servidor."; exit 2; }
anterior=$(git rev-parse HEAD); corto=${anterior:0:7}

echo "== respaldo"
[ ! -x deploy/respaldo/respaldar.sh ] || [ ! -d "$HOME/respaldos_kikiitick" ] || deploy/respaldo/respaldar.sh >/dev/null

echo "== etiquetando imágenes actuales como pre-$corto"
for s in backend frontend; do
    id=$("${D[@]}" ps -q "$s"); [ -z "$id" ] || docker tag "$(docker inspect --format '{{.Image}}' "$id")" "kikiitick-$s:pre-$corto"
done

sanos() {
    for _ in $(seq 1 90); do
        [ "$("${D[@]}" ps --format '{{.Health}}' </dev/null | grep -c '^healthy$')" -ge 3 ] && return 0
        sleep 3
    done
    return 1
}

revertir() {
    trap - ERR
    echo "== FALLO: se revierte a $corto"
    git reset -q --keep "$anterior"
    for s in backend frontend; do docker image inspect "kikiitick-$s:pre-$corto" >/dev/null 2>&1 && docker tag "kikiitick-$s:pre-$corto" "kikiitick-$s:latest"; done
    "${D[@]}" up -d --no-build </dev/null
    sanos && echo "Versión anterior en marcha." || echo "ATENCIÓN: la versión anterior tampoco está sana."
    exit 1
}
trap revertir ERR

echo "== actualizando código"
git fetch -q origin "$RAMA"
git merge -q --ff-only "origin/$RAMA"
"${D[@]}" config -q
echo "== construyendo e iniciando $(git log --oneline -1)"
"${D[@]}" build backend frontend </dev/null > "$HOME/backups_kikiitick/build-$(git rev-parse --short HEAD).log" 2>&1
"${D[@]}" up -d </dev/null
sanos
"${D[@]}" exec -T frontend sh -c 'wget -qO- http://127.0.0.1:8081/up >/dev/null 2>&1 || wget -qO- http://127.0.0.1/up >/dev/null' </dev/null
trap - ERR

# Se conservan las 3 etiquetas de reversión más recientes.
for s in backend frontend; do
    docker images "kikiitick-$s" --format '{{.CreatedAt}}\t{{.Tag}}' | awk -F'\t' '$2 ~ /^pre-/' | sort -r | tail -n +4 | cut -f2 | while read -r t; do docker rmi "kikiitick-$s:$t" >/dev/null 2>&1 || true; done
done
docker image prune -f >/dev/null
echo "== listo: $(git log --oneline -1)"
