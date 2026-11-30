# KikiiTick

Plataforma de venta de boletos para eventos en vivo (conciertos, teatro, deportes) con selección interactiva de asientos, checkout con Mercado Pago (tarjeta/OXXO), y venta directa en taquilla física (POS). Backend en **Laravel 13** (PHP 8.3), frontend **Vue 3** (SPA con Vue Router), base de datos **MariaDB 12.3**, todo orquestado con **Docker Compose**.

---

## Tabla de contenidos

- [Prerrequisitos](#prerrequisitos)
- [Guía de inicio rápido](#guía-de-inicio-rápido)
- [Arquitectura (Diagrama de Contenedores C4)](#arquitectura-diagrama-de-contenedores-c4)
- [Docker (3 contenedores)](#docker-3-contenedores)
- [Servicios de Docker Compose](#servicios-de-docker-compose)
- [Ejecutar la suite de tests](#ejecutar-la-suite-de-tests)
- [Análisis estático (PHPStan / Larastan)](#análisis-estático-phpstan--larastan)
- [Documentación de la API](#documentación-de-la-api)
- [Auditoría y logs de seguridad](#auditoría-y-logs-de-seguridad)
- [Estructura del proyecto](#estructura-del-proyecto)

---

## Prerrequisitos

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (o Docker Engine + Docker Compose v2 en Linux)
- [Git](https://git-scm.com/)

No se requiere PHP, Composer, Node ni MariaDB instalados localmente para ejecutar la aplicación — todo corre dentro de los contenedores.

---

## Guía de inicio rápido

KikiiTick corre en **3 contenedores** (`db`, `backend`, `frontend`). Detalle en [Docker (3 contenedores)](#docker-3-contenedores).

```bash
# 1. Clonar
git clone <url-del-repositorio> kikiitick && cd kikiitick

# 2. Entorno de Docker (el archivo real NO se versiona)
cp .env.docker.example .env.docker
#   → define DB_PASSWORD y DB_ROOT_PASSWORD, y la clave de la app:
docker compose --env-file .env.docker build backend
docker compose --env-file .env.docker run --rm --no-deps --entrypoint "php artisan key:generate --show" backend   # pega el resultado en APP_KEY

# 3. Levantar (build + arranque; el backend espera a la BD y migra solo)
docker compose --env-file .env.docker up -d --build

# 4. Datos de ejemplo (5 usuarios, recintos y eventos). Antes define KIKITICK_CLAVE_INICIAL en .env (16+ caracteres)
docker compose --env-file .env.docker exec backend php artisan migrate:fresh --seed --force
```

La aplicación queda en **http://localhost:8080** (cambia `FRONTEND_PORT` en `.env.docker`; usa `80` si está libre).

---

## Docker (3 contenedores)

```mermaid
flowchart LR
  N["Navegador"] -->|":8080"| F["frontend<br/>Nginx + assets de Vue"]
  F -->|"FastCGI backend:9000"| B["backend<br/>PHP-FPM + queue + scheduler"]
  B -->|"SQL 3306 (red interna)"| D[("db<br/>MariaDB 12.3")]
```

| Contenedor | Imagen | Rol |
|---|---|---|
| `db` | `mariadb:12.3` | Datos en el volumen `mariadb_data`; healthcheck `healthcheck.sh --connect --innodb_initialized`; el 3306 solo se publica en `127.0.0.1:3307` (quita el bloque `ports` en producción) |
| `backend` | `Dockerfile`, destino `backend` (PHP 8.3-FPM Alpine: `pdo_mysql`, `gd` con JPEG/PNG/WebP, `zip`, `bcmath`, `intl`, `pcntl`, `opcache`, Composer) | `entrypoint.sh` espera a `db`, corre `migrate --force` y, en producción, cachea config/rutas/vistas; `supervisord` mantiene `php-fpm`, `queue:work --tries=3` y `schedule:work`. Volumen `backend_storage` para `storage/` |
| `frontend` | `Dockerfile`, destino `frontend` (compila con `node:22-alpine`, sirve con `nginx:1.27-alpine`) | Assets de Vue, `/storage/*` (solo `app/public`; los documentos privados nunca se sirven) y proxy FastCGI de `/api`, `/sanctum` y `/up`. Conserva las reglas de seguridad de `docker/nginx/default.conf` (`server_tokens off`, `limit_req`, `client_max_body_size 12m`, IP real, cabeceras) |

### Operación

```bash
alias dc='docker compose --env-file .env.docker'
dc up -d --build                       # levantar / reconstruir tras cambiar código (la imagen lleva el código horneado)
dc ps                                  # estado y salud (los 3 deben estar «healthy»)
dc logs -f backend                     # php-fpm, cola y scheduler
dc exec backend php artisan migrate:fresh --seed --force   # base nueva con datos de ejemplo
dc exec backend php artisan tinker
dc down                                # detener (conserva los datos); `dc down -v` los BORRA
# Respaldo y restauración de la base
dc exec db sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" kikiitick' > respaldo-$(date +%F).sql
dc exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" kikiitick' < respaldo-AAAA-MM-DD.sql
# Respaldo de los archivos (portadas y documentos privados)
dc run --rm --no-deps -v "$PWD":/respaldo backend tar czf /respaldo/storage-$(date +%F).tgz -C /var/www/html storage/app
```

> No uses `--remove-orphans` si conservas el stack anterior (`app`, `mysql`, `web`…): comparte el nombre de proyecto y se borraría.

### Producción

Fija en `.env.docker`: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `TRUSTED_PROXIES=<IP del balanceador>` y `APP_URL` con `https://`. En producción la app redirige HTTP→HTTPS y envía HSTS, así que necesita un certificado TLS delante (balanceador, Cloudflare o un Nginx con certificado). Reglas de firewall y Nginx: ver el Vault, `06_Fase3_Seguridad_y_Endurecimiento`.

---

## Arquitectura (Diagrama de Contenedores C4)

```mermaid
C4Container
    title KikiiTick — Diagrama de Contenedores (Nivel 2, C4 Model)

    Person(cliente, "Cliente / Organizador / Admin", "Usuario final vía navegador web")
    Person_Ext(mp_webhook, "Mercado Pago", "Notifica pagos vía webhook HTTP")

    System_Boundary(kikiitick, "KikiiTick") {
        Container(spa, "SPA Vue 3", "Vue Router, Axios, Tailwind CSS", "Interfaz de usuario: catálogo, checkout, paneles de organizador/admin/POS. Servida como assets estáticos compilados por Vite.")
        Container(nginx, "Nginx", "nginx:1.27-alpine", "Reverse proxy + servidor de estáticos. Sirve el bundle de Vite y /storage/*, enruta todo lo demás a PHP-FPM vía FastCGI.")
        Container(phpfpm, "API Laravel", "PHP 8.3-FPM, Laravel 13", "Lógica de negocio, autenticación (Sanctum), reservas con locking pesimista, integración con Mercado Pago, generación de QR.")
        Container(queue, "Queue Worker", "php artisan queue:work", "Procesa jobs en segundo plano (envío de correos de confirmación de compra).")
        Container(scheduler, "Scheduler", "php artisan schedule:work", "Tareas programadas: reconciliación de pagos pendientes, cancelación de reservas expiradas.")
        ContainerDb(mysql, "MySQL", "mysql:8.0", "Persistencia: usuarios, eventos, asientos, ventas, accesos.")
        Container(mailpit, "Mailpit", "axllent/mailpit", "Servidor SMTP de pruebas (solo desarrollo) — captura correos salientes sin enviarlos de verdad.")
    }

    System_Ext(mercadopago, "Mercado Pago API", "Checkout Pro: procesamiento real de pagos con tarjeta/OXXO")

    Rel(cliente, nginx, "HTTPS/HTTP", "Navegador")
    Rel(nginx, spa, "Sirve assets estáticos", "/build/*")
    Rel(nginx, phpfpm, "FastCGI", "Puerto 9000, red interna Docker")
    Rel(phpfpm, mysql, "SQL", "Puerto 3306, red interna Docker (no expuesto al host)")
    Rel(phpfpm, mercadopago, "HTTPS", "Crear preferencia de pago")
    Rel(mp_webhook, nginx, "HTTPS", "POST /api/pagos/webhook (firma HMAC verificada)")
    Rel(phpfpm, mailpit, "SMTP", "Solo en desarrollo")
    Rel(queue, mysql, "SQL", "Lee jobs pendientes")
    Rel(scheduler, mysql, "SQL", "Lee ventas/reservas pendientes")
```

**Notas de la arquitectura:**
- `mysql` **no expone su puerto al host** — solo es alcanzable desde `app`/`queue-worker`/`scheduler` dentro de la red interna `kikiitick-net`, reduciendo la superficie de ataque.
- El código de la SPA se compila en un stage de build separado (`node:20-alpine`) y solo el `public/build/` resultante se copia a la imagen final — el `node_modules` de desarrollo nunca llega a producción.
- `queue-worker` y `scheduler` corren la **misma imagen** que `app`, solo cambia el comando (`CMD`) — evita duplicar la etapa de build de Composer/npm.

---

## Servicios de Docker Compose

Ver la tabla de [Docker (3 contenedores)](#docker-3-contenedores): `db`, `backend` (PHP-FPM + cola + scheduler) y `frontend` (Nginx). El stack anterior de 6 servicios queda reemplazado por esta arquitectura.

---

## Ejecutar la suite de tests

```bash
composer install && php artisan test    # en el host (SQLite en memoria); la imagen `backend` es de producción y no trae PHPUnit
```

> **Nota técnica:** la imagen `app` es un build de **producción** (`composer install --no-dev`), así que no incluye PHPUnit. Para correr los tests hay que instalar las dependencias de desarrollo primero (o usar un contenedor PHP efímero con las dependencias del `composer.json` completo — ver `.github/workflows/ci.yml` para el pipeline de referencia usado en CI). La suite usa **SQLite en memoria** (`phpunit.xml`), completamente aislada de la base de datos real — es seguro correrla en cualquier momento sin riesgo de tocar datos reales.

Para correr la misma suite contra **MariaDB** (el motor de producción; CI lo hace en el trabajo `tests-mariadb`), usa una base desechable: las pruebas la borran.

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=kikiitick_test DB_USERNAME=... DB_PASSWORD=... php artisan test
```

---

## App Links de Android

El servidor publica [`public/.well-known/assetlinks.json`](./public/.well-known/assetlinks.json) para que los enlaces `https://<host>/...` abran la app `mx.edu.uptex.kikiitick`. Nginx sirve **solo** ese archivo de `/.well-known/` (200, `application/json`); el resto de rutas con punto sigue bloqueado.

- La huella publicada es la de la firma de **depuración** de la computadora que compila el APK actual.
- **Firma de publicación (pendiente):** al crear el almacén de claves de release (guárdalo fuera de Git, con respaldo), obtén su huella y **añádela** al arreglo `sha256_cert_fingerprints` sin quitar la de depuración:

  ```bash
  keytool -list -v -keystore kikiitick-release.jks -alias <alias>   # línea «SHA256:»
  ```

  Si la app se distribuye con *Play App Signing*, la huella que vale es la de la consola de Google Play («Integridad de la app»).
- Comprobación en un dispositivo: `adb shell pm verify-app-links --re-verify mx.edu.uptex.kikiitick` y `adb shell pm get-app-links mx.edu.uptex.kikiitick`.
- En un servidor con configuración de Nginx propia (fuera de `docker/nginx/default.conf`) hay que replicar el bloque `location = /.well-known/assetlinks.json`.

---

## Análisis estático (PHPStan / Larastan)

```bash
./vendor/bin/phpstan analyse --level=1 app
```

Configurado en `phpstan.neon` (nivel 1, con `larastan/larastan` para reglas específicas de Eloquent/Laravel). `phpstan-baseline.neon` congela 24 falsos positivos conocidos de la regla `relationExistence` (requiere anotaciones `@return` nativas en los métodos de relación, que el código actual no tiene) — el CI falla ante hallazgos **nuevos**, no ante estos ya documentados.

---

## Documentación de la API

- **Colección Postman:** [`KikiiTick_API_Postman.json`](./KikiiTick_API_Postman.json) — endpoints de autenticación, recintos, eventos y mapa de asientos, con ejemplos de request/response y códigos HTTP estándar (200, 201, 401, 403, 404, 422).
- Autenticación basada en **cookies de sesión Sanctum** (SPA), no en Bearer tokens: hay que pedir `GET /sanctum/csrf-cookie` antes de cualquier request autenticado y reenviar el header `X-XSRF-TOKEN`.
- Rutas públicas principales: `GET /api/eventos`, `GET /api/eventos/{id}/mapa`.
- Rutas protegidas por rol: `/api/organizador/*` (organizador aprobado o admin), `/api/admin/*` (admin).

---

## Auditoría y logs de seguridad

Los eventos de autenticación (login exitoso, login fallido, logout) se registran en un canal de log dedicado, separado de `laravel.log`:

```
storage/logs/auditoria.log       # rotación diaria, retención de 90 días
```

Configurado en `config/logging.php` (canal `auditoria`) y emitido desde `AuthController`.

---

## Estructura del proyecto

```
app/
├── Http/Controllers/    # Controladores delgados — delegan a Services
├── Models/               # Modelos Eloquent
├── Services/             # Lógica de negocio (CompraService, LayoutRecintoService, EventoComercialService, MercadoPagoService...)
├── Console/Commands/     # Comandos programados (reconciliación de pagos, cancelación de reservas)
└── Http/Middleware/      # Autorización por rol, cabeceras de seguridad

resources/js/
├── Views/                # Páginas de la SPA (Home, Checkout, Organizador, Admin, POS...)
├── Components/           # Componentes reutilizables (Navbar, modales)
└── composables/          # Estado compartido (auth, modales)

database/
├── migrations/
└── seeders/

docker/                   # Configuración de Nginx y entrypoint de PHP
tests/Feature/            # Suite de tests automatizados (Pest/PHPUnit)
```
