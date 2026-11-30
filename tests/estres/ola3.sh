#!/usr/bin/env bash
# Ola 3 · entorno aislado y efímero.   tests/estres/ola3.sh <orden>
#   levantar            construye y arranca el stack aislado (sin salida a internet)
#   sembrar             base limpia + datos sintéticos
#   k6 <guion> [args]   ejecuta un guion de k6 dentro de la red aislada (deja el resumen en $OLA3_TMP/resultados)
#   py <guion> [args]   ejecuta un guion de Python dentro de la red aislada
#   invariantes         comprueba dinero e inventario
#   artisan <…>         orden de artisan en el backend aislado
#   destruir            borra contenedores, volúmenes, red, imágenes y secretos de la prueba
# Nada de aquí apunta a producción: los guiones solo resuelven nombres de la red interna.
set -Eeuo pipefail
AQUI=$(cd "$(dirname "$0")" && pwd)
RAIZ=$(cd "$AQUI/../.." && pwd)
export OLA3_TMP=${OLA3_TMP:-$HOME/.cache/kikiitick_ola3}
RED=kikiitick_ola3_interna
DOMINIO=ola3.kikiitick.test
D=(docker compose --project-directory "$RAIZ" --env-file "$OLA3_TMP/env" -f "$RAIZ/docker-compose.yml" -f "$RAIZ/deploy/produccion/compose.yml" -f "$AQUI/compose.yml" ${OLA3_EXTRA:+-f "$OLA3_EXTRA"})

secretos() {
    [ -f "$OLA3_TMP/env" ] && return 0
    ( umask 077; mkdir -p "$OLA3_TMP/resultados" )
    mkdir -p "$OLA3_TMP/mp" "$OLA3_TMP/letsencrypt/live/$DOMINIO"
    azar() { head -c "${1:-16}" /dev/urandom | od -An -tx1 | tr -d ' \n'; }
    # El equipo puede no traer openssl: se usa el de la imagen de PHP, con los archivos montados en /t.
    ssl() { docker run --rm --security-opt label=disable -u "$(id -u):$(id -g)" -v "$OLA3_TMP:/t" php:8.3-fpm-alpine openssl "$@" 2>/dev/null; }
    ( umask 077
      cat > "$OLA3_TMP/env" <<EOT
APP_NAME=KikiiTick
APP_ENV=production
APP_KEY=base64:$(head -c 32 /dev/urandom | base64)
APP_DEBUG=false
APP_URL=https://$DOMINIO
FRONTEND_URL=https://$DOMINIO
SANCTUM_STATEFUL_DOMAINS=$DOMINIO
APP_LOCALE=es
BCRYPT_ROUNDS=12
LOG_CHANNEL=stack
LOG_LEVEL=info
DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=kikiitick
DB_USERNAME=kikiitick_user
DB_PASSWORD=$(azar)
DB_ROOT_PASSWORD=$(azar)
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
SESSION_LIFETIME=240
SESSION_SECURE_COOKIE=true
TRUSTED_PROXIES=*
KIKITICK_DOMINIO=$DOMINIO
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=correo
MAIL_PORT=1025
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=no-reply@$DOMINIO
MERCADOPAGO_ACCESS_TOKEN=TEST-ola3-$(azar)
MERCADOPAGO_PUBLIC_KEY=TEST-ola3
MERCADOPAGO_WEBHOOK_SECRET=$(azar 24)
MERCADOPAGO_REFERENCE_PREFIX=ola3-
TELEGRAM_BOT_TOKEN=
KIKITICK_VERIFICAR_MX=false
KIKITICK_SEGUNDO_FACTOR=auto
OLA3_CLAVE=Aa1!$(azar 14)
EOT
      for c in ADMIN ORGANIZADOR TAQUILLA CLIENTE ACCESO ORGANIZADOR2 TAQUILLA2 TAQUILLA3 ACCESO2; do
          echo "KIKITICK_CLAVE_$c=Aa1!$(azar 14)" >> "$OLA3_TMP/env"
      done )
    # Certificados de la prueba: uno para el sitio y una CA propia que firma el del Mercado Pago simulado.
    local vivo=/t/letsencrypt/live/$DOMINIO
    ssl req -x509 -newkey rsa:2048 -nodes -days 7 -subj "/CN=$DOMINIO" -addext "subjectAltName=DNS:$DOMINIO" -keyout "$vivo/privkey.pem" -out "$vivo/fullchain.pem"
    ssl req -x509 -newkey rsa:2048 -nodes -days 7 -subj "/CN=CA Ola 3" -keyout /t/mp/ca.key -out /t/mp/ca.crt
    ssl req -newkey rsa:2048 -nodes -subj "/CN=api.mercadopago.com" -keyout /t/mp/mp.key -out /t/mp/mp.csr
    printf 'subjectAltName=DNS:api.mercadopago.com\nbasicConstraints=CA:FALSE\n' > "$OLA3_TMP/mp/ext.cnf"
    ssl x509 -req -in /t/mp/mp.csr -CA /t/mp/ca.crt -CAkey /t/mp/ca.key -CAcreateserial -days 7 -extfile /t/mp/ext.cnf -out /t/mp/mp.crt
    docker run --rm --security-opt label=disable php:8.3-fpm-alpine cat /etc/ssl/certs/ca-certificates.crt > "$OLA3_TMP/ca-bundle.crt"
    cat "$OLA3_TMP/mp/ca.crt" >> "$OLA3_TMP/ca-bundle.crt"
    chmod 644 "$OLA3_TMP/ca-bundle.crt"
}

en_backend() { "${D[@]}" exec -T backend "$@"; }
copiar() { "${D[@]}" exec -T backend sh -c "mkdir -p /tmp/ola3 && cat > /tmp/ola3/$1" < "$AQUI/$1"; }

sanos() {
    for _ in $(seq 1 120); do
        [ "$("${D[@]}" ps --format '{{.Health}}' </dev/null | grep -c '^healthy$')" -ge 3 ] && return 0
        sleep 2
    done
    "${D[@]}" ps; return 1
}

case "${1:-}" in
    levantar)
        secretos
        "${D[@]}" build backend frontend > "$OLA3_TMP/build.log" 2>&1
        "${D[@]}" up -d
        sanos
        docker network inspect "$RED" --format 'Red aislada (internal={{.Internal}})' ;;
    sembrar)
        en_backend php artisan migrate:fresh --force >/dev/null
        en_backend php artisan cache:clear >/dev/null
        copiar sembrar.php
        "${D[@]}" exec -T -e OLA3_COMPRADORES="${OLA3_COMPRADORES:-1500}" backend php /tmp/ola3/sembrar.php
        ( umask 077; en_backend cat storage/app/ola3/datos.json > "$OLA3_TMP/resultados/datos.json" ) ;;
    invariantes)
        copiar invariantes.php
        en_backend php /tmp/ola3/invariantes.php ;;
    artisan) shift; en_backend php artisan "$@" ;;
    k6)
        shift; guion=$1; shift
        # Cada persona virtual sale con su propia dirección: así actúan los límites por IP como en la vida real.
        docker run --rm --security-opt label=disable -i --name "ola3-k6" --network "$RED" --cpuset-cpus "${OLA3_CPUS_CARGA:-4-15}" --cap-add NET_ADMIN --user 0 \
            --ulimit nofile=65535:65535 -v "$AQUI:/arnes:ro" -v "$OLA3_TMP/resultados:/res" --env-file <(grep -E '^(OLA3_CLAVE|MERCADOPAGO_WEBHOOK_SECRET)=' "$OLA3_TMP/env") \
            --entrypoint sh grafana/k6:latest -c '
                for b in 10 11 12 13 14; do i=1; while [ $i -le 240 ]; do ip addr add 172.31.$b.$i/16 dev eth0 2>/dev/null || true; i=$((i+1)); done; done
                exec k6 run --quiet --local-ips=172.31.10.1-172.31.10.240,172.31.11.1-172.31.11.240,172.31.12.1-172.31.12.240,172.31.13.1-172.31.13.240,172.31.14.1-172.31.14.240 "$@"' \
            sh "$@" "/arnes/k6/$guion" ;;
    py)
        shift; guion=$1; shift
        docker run --rm --security-opt label=disable -i --network "$RED" --cpuset-cpus "${OLA3_CPUS_CARGA:-4-15}" -v "$AQUI:/arnes:ro" -v "$OLA3_TMP/resultados:/res" \
            --env-file "$OLA3_TMP/env" python:3.13-alpine python -u "/arnes/$guion" "$@" ;;
    compose) shift; "${D[@]}" "$@" ;;
    destruir)
        [ -f "$OLA3_TMP/env" ] && "${D[@]}" down -v --remove-orphans --rmi local
        docker rmi ola3-backend ola3-frontend 2>/dev/null || true
        rm -rf "$OLA3_TMP"
        echo "Entorno aislado destruido." ;;
    *) sed -n '2,11p' "$0"; exit 2 ;;
esac
