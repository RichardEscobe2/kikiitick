#!/bin/bash
# Corre guiones E2E contra una base SQLite DESECHABLE servida con php -S (database/database.sqlite no se toca).
#   tests/e2e/run.sh comprador saas organizador acceso recorridos consolas
# Requiere `npm run build` previo: se sirven los assets compilados.
set -u
cd "$(dirname "$0")/../.."
pkill -f -- "-S 127.0.0.1:801[1]" 2>/dev/null; sleep 0.5
# Token de relleno: sin él «Pagar» responde 503 (RF-22) y los guiones que crean la orden no llegarían a la venta. Mercado Pago no
# se contacta de verdad (sin red falla con 502 y la orden queda creada). `fase21` prueba justo el caso SIN token (503, diagnóstico):
# córrelo solo (tests/e2e/run.sh fase21) o fuerza el valor con E2E_MP_TOKEN=.
TOKEN_DEFECTO="TEST-e2e-sin-red"; [ "$*" = "fase21" ] && TOKEN_DEFECTO=""
export MERCADOPAGO_ACCESS_TOKEN="${E2E_MP_TOKEN-$TOKEN_DEFECTO}"
export QUEUE_CONNECTION=sync API_THROTTLE_POR_MINUTO=2000 API_AUTENTICADA_POR_MINUTO=5000 AUTH_THROTTLE_POR_MINUTO=2000 CHECKOUT_THROTTLE_POR_MINUTO=2000 ACCESO_THROTTLE_POR_MINUTO=2000 DB_DATABASE=/tmp/kikitick-e2e.sqlite MAIL_MAILER=log KIKITICK_VERIFICAR_MX=false CACHE_STORE=file SESSION_DRIVER=file
# Contraseña de las cuentas sembradas: aleatoria en cada corrida (o la que ya venga en el entorno).
export KIKITICK_CLAVE_INICIAL="${KIKITICK_CLAVE_INICIAL:-E2e#$(python3 -c 'import secrets; print(secrets.token_urlsafe(18))')7a}"
rm -f "$DB_DATABASE"; touch "$DB_DATABASE"
php artisan migrate:fresh --seed --force >/dev/null 2>&1 || { echo "La siembra de la base desechable falló."; exit 1; }
(cd public && PHP_CLI_SERVER_WORKERS=4 php $(sed -n 's/^\([a-z_]*\) *= *\([^ ]*\)$/-d \1=\2/p' ../docker/php/uploads.ini) -S 127.0.0.1:8011 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php >/tmp/e2e-server.log 2>&1 & echo $! > /tmp/e2e-server.pid)
sleep 2
export E2E_BASE_URL=http://127.0.0.1:8011 PYTHONPATH=tests/e2e
codigo=0
for s in "$@"; do echo "== $s"; python3 tests/e2e/$s.py 2>&1 | tail -${TAILN:-40} | cut -c1-500; [ "${PIPESTATUS[0]}" -eq 0 ] || codigo=1; done
kill "$(cat /tmp/e2e-server.pid)" 2>/dev/null
exit $codigo
