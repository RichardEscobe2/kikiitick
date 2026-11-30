# syntax=docker/dockerfile:1

# =============================================================================
# KikiiTick · imagen única con DOS destinos (`--target`):
#   backend  → Laravel + PHP-FPM + cola + scheduler (supervisados)
#   frontend → Nginx con los assets de Vue y el proxy FastCGI hacia `backend`
# Las etapas de compilación se comparten (una sola vez en la caché de build).
# =============================================================================

# ── Etapa 1 · assets del frontend (Vue 3 + Vite + Tailwind 4) ────────────────
# Nota: laravel-vite-plugin/fonts descarga "Instrument Sans" desde Bunny Fonts EN TIEMPO DE BUILD: requiere internet.
FROM node:22-alpine AS frontend-build
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources/ resources/
COPY vite.config.js ./
RUN npm run build

# ── Etapa 2 · dependencias de Composer (autoload de producción, sin dev) ────
FROM composer:2 AS composer-build
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-progress --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative

# ── Destino BACKEND · PHP 8.3-FPM (Alpine) ───────────────────────────────────
FROM php:8.3-fpm-alpine AS backend
WORKDIR /var/www/html

# Extensiones de KikiiTick: pdo_mysql (MariaDB/MySQL), gd con JPEG/PNG/WebP (reprocesado de portadas en
# ImagenEventoService y QR del correo), zip, bcmath (montos), intl, pcntl (señales del worker de colas) y opcache.
# Las bibliotecas de EJECUCIÓN (libzip, libpng, libjpeg-turbo, libwebp, icu-libs) se declaran para que sobrevivan a la purga de los -dev.
RUN apk add --no-cache libzip libpng libjpeg-turbo libwebp icu-libs netcat-openbsd supervisor \
        libzip-dev libpng-dev libjpeg-turbo-dev libwebp-dev icu-dev oniguruma-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql fileinfo zip bcmath gd intl opcache pcntl \
    && apk add --no-cache --virtual .pecl $PHPIZE_DEPS \
    && pecl install apcu-5.1.28 > /dev/null && docker-php-ext-enable apcu \
    && apk del --no-cache .pecl libzip-dev libpng-dev libjpeg-turbo-dev libwebp-dev icu-dev oniguruma-dev \
    && rm -rf /tmp/pear

# Composer disponible dentro del contenedor (diagnóstico y `composer audit`); la app ya trae su vendor optimizado.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/seguridad.ini /usr/local/etc/php/conf.d/zz-seguridad.ini
COPY docker/php/fpm-kikiitick.conf /usr/local/etc/php-fpm.d/zz-kikiitick.conf
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/opcache.ini
COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/uploads.ini
COPY docker/php/supervisord.conf /etc/supervisord.conf

COPY --from=composer-build /app ./
COPY --from=frontend-build /app/public/build ./public/build

# public/ queda de solo lectura para www-data (docroot no escribible ante un RCE). El enlace public/storage se crea
# aquí, como root, con ruta RELATIVA: `storage:link` en tiempo de ejecución fallaría por permisos.
RUN ln -sfn ../storage/app/public /var/www/html/public/storage \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

USER www-data
HEALTHCHECK --interval=30s --timeout=3s --start-period=40s --retries=3 CMD nc -z 127.0.0.1 9000 || exit 1
EXPOSE 9000
ENTRYPOINT ["entrypoint.sh"]
# php-fpm + queue:work + schedule:work bajo supervisord
CMD ["supervisord", "-n", "-c", "/etc/supervisord.conf"]

# ── Destino FRONTEND · Nginx (assets de Vue + reverse proxy FastCGI) ────────
FROM nginx:1.27-alpine AS frontend
COPY docker/nginx/kikiitick/ /etc/nginx/kikiitick/
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
# Raíz idéntica a la del backend (/var/www/html/public): SCRIPT_FILENAME apunta a /var/www/html/public/index.php dentro de `backend`.
COPY public/ /var/www/html/public/
COPY --from=frontend-build /app/public/build /var/www/html/public/build
EXPOSE 80
HEALTHCHECK --interval=15s --timeout=5s --start-period=20s --retries=5 CMD wget -qO- http://127.0.0.1/up >/dev/null || exit 1
