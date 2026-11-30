#!/bin/sh
set -e

# 1) Espera a que la base de datos acepte conexiones (el healthcheck de `db` ya lo garantiza; esto cubre arranques sueltos).
echo "[backend] esperando a la base de datos ${DB_HOST}:${DB_PORT:-3306}…"
i=0
until php -r '
    try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306).";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0); }
    catch (Throwable $e) { exit(1); }
' >/dev/null 2>&1; do
    i=$((i + 1))
    [ "$i" -ge 60 ] && { echo "[backend] la base de datos no respondió en 2 minutos"; exit 1; }
    sleep 2
done

# Un volumen de almacenamiento nuevo o vaciado puede llegar sin las carpetas que Laravel da por hechas.
mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

# 2) Migraciones (idempotentes). Si algún día escalas `backend` a varias réplicas, migra como paso aparte.
php artisan migrate --force

# 3) En producción se cachean configuración, rutas y vistas leyendo las variables REALES del contenedor
#    (nunca horneadas en la imagen). En local se limpian para que un cambio de .env surta efecto al reiniciar.
if [ "${APP_ENV}" = "production" ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
else
    php artisan config:clear
    php artisan route:clear
fi

# public/storage ya se creó al construir la imagen (ruta relativa a storage/app/public); Nginx lo sirve con `alias`.
exec "$@"
