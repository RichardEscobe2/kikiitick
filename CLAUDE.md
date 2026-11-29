# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

KikiiTick: ticket sales for live events (seat-map selection, Mercado Pago checkout, physical box-office POS). Laravel 13 (PHP ^8.3) API + Vue 3 SPA (Vue Router, Tailwind 4, Vite). Code, DB columns, routes and comments are in **Spanish** — follow that naming (`correo`, `contrasena`, `evento`, `teatro`, `asiento`, `venta`, `taquilla`).

## Commands

Local (no Docker; `.env` from `.env.example` uses SQLite):

```bash
composer setup                      # install, .env, key, migrate, npm install, build
php artisan migrate --seed          # exactly 5 verified users, one per role, all with password `KikiiTick#2026`: Gmail aliases `…+admin`, `…+organizador`, `…+taquilla` (box-office cashier, tied to the organizer's taquilla), `…+acceso`, `…+cliente` (see `DatabaseSeeder::USUARIOS_BASE`) (+ 3 venues, one an arena 360°, 7 published events, and the organizer's approved file with demo documents). The seeder deletes every other user
php artisan serve                   # API + SPA shell on :8000
npm run dev                         # Vite HMR (needed when editing resources/js)
npm run build                       # required after JS/Vue changes if not running `npm run dev`
composer dev                        # serve + queue:listen + pail + vite together

php artisan db:seed --class=DemoPobladoSeeder   # optional, additive demo data: second organizer (`…+organizador2`), 2 venues, past/upcoming events, online and box-office sales, gate scans and cash cuts (nothing is deleted; no payments or e-mails)
php artisan kikiitick:pagos-diagnostico   # checks Mercado Pago config (never prints secrets); --sin-red skips the token check
php artisan kikiitick:simular-pago {venta} --confirm   # marks a pending sale as paid (card/OXXO QA); blocked in production

php artisan test                    # whole suite (SQLite in-memory via phpunit.xml)
php artisan test --filter=NombreDelTest          # single test / method
php artisan test tests/Feature/AdminProteccionTest.php
./vendor/bin/phpstan analyse --level=1 app       # CI runs this; baseline in phpstan-baseline.neon (20 known relationExistence false positives — new findings fail CI)
```

CI (`.github/workflows/ci.yml`, on `main` and `kikitiick_9no`) runs PHPStan and `php artisan test` on SQLite **and MariaDB 12.3** (write queries and orderings that hold on both). Frontend: `npm run test -- --run` (Vitest) and Playwright E2E scripts in `tests/e2e/` (`tests/e2e/run.sh <script…>` against a disposable SQLite DB; run `fase21` alone, run `saas` after the role scripts; needs `npm run build` first). Tests never write to the real audit log: `tests/TestCase.php` redirects the `auditoria` channel to `storage/logs/testing/` (the admin viewer only shows the 500 newest real entries).

Docker (`docker compose --env-file .env.docker up -d --build`, plantilla `.env.docker.example`) runs **3 containers**: `db` (MariaDB 12.3, volume `mariadb_data`, 3306 only on `127.0.0.1:3307`), `backend` (PHP-FPM + `queue:work` + `schedule:work` under supervisord; `entrypoint.sh` waits for the DB, runs `migrate --force` and caches config in production) and `frontend` (Nginx with the compiled Vue assets, `/storage/*` and FastCGI proxy to `backend:9000`, security rules in `docker/nginx/default.conf`). One `Dockerfile` with two targets (`backend`, `frontend`); code is **baked into the image**, so changes need `docker compose --env-file .env.docker up -d --build`. App on http://localhost:8080. Seed: `docker compose --env-file .env.docker exec backend php artisan migrate:fresh --seed --force`. The `app` image is a `--no-dev` build, so it has no PHPUnit.

Mail: the Docker stack has no mail container (`MAIL_MAILER=log` in `.env.docker.example`); production sends through Gmail SMTP (`MAIL_SCHEME=smtp`, port 587, app password only in `.env.docker`) and logs the server's `250 2.0.0` acceptance (`RegistrarEnvioSmtp`). Local dev uses the `log` mailer by default (`.env.example`). Every captured e-mail must belong to a domain with an MX record (`CorreoConDominio` + `VerificadorDominioCorreo`, `KIKITICK_VERIFICAR_MX`, off in tests). Changing one's own password **always** requires a one-time code (`OtpService`: 6 digits, hashed in cache, 10 min, 5 attempts, 60 s between resends), sent by mail (and Telegram if linked) via `POST /api/perfil/codigo`; in production a `log` mailer does not count as delivery (503 `otp_sin_canal`), so real or sandbox SMTP is required.

## Architecture

**Single-origin SPA + API.** `routes/web.php` holds *all* routes: everything under `/api/*` is JSON, and a catch-all `/{any?}` returns `welcome.blade.php`, which boots the Vue SPA (`resources/js/app.js`, router in `resources/js/router`). There is no `routes/api.php`. Auth is **Sanctum session cookies** (`statefulApi()`), not bearer tokens: clients call `GET /sanctum/csrf-cookie` first and send `X-XSRF-TOKEN`. Route-level `meta.requiresAuth` is enforced client-side by the router using the `useAuth` composable; the real authorization is server-side middleware (`auth:sanctum`, `admin`, organizador-approved) plus per-controller role checks (e.g. POS endpoints check role inside the controller).

**Layering:** thin controllers (`app/Http/Controllers`) → `app/Services` for business logic. The important ones:
- `CompraService`: online and POS sales on the per-event model. Seat reservation uses an **optimistic atomic `UPDATE`** (conditional on the expected state, bumping `asientos_evento.lock_version`; affected rows are compared with the requested ones, all-or-nothing) — no `lockForUpdate` on rows that may not exist. 5-minute hold (RN-05) for card, 24h for cash (OXXO/SPEI). Each sale line **freezes** zone name, unit price and unit commission. A late payment never steals a seat another buyer took (the lost ticket is revoked and `AUDITORIA_VENTA_CONFLICTO` is logged for a manual refund). Throws `CompraException`.
- `LayoutGeneratorService` (pure): builds the cell grid for a venue — *frontal* (stage row on top) or *arena 360°* (central stage block replacing seats) — from rows, seats per row and aisle columns.
- `LayoutRecintoService`: lifecycle of a venue's versioned floor plan (`borrador` → `publicado` → `archivado`). A layout is edited in place only while no event uses it; otherwise clone → edit → publish a new version.
- `EventoComercialService`: an event's zones, fares and assignment of zones onto the seats of the plan it pinned; publishing requires every seat to have a zone with fare > 0.
- `AccesoSeguridad`: HMAC of each ticket (token + sale + event + seat), re-verified by the gate scanner (`AccesoController`).
- `MercadoPagoService`: preference creation and payment lookup (`mercadopago/dx-php`).
- `SolicitudOrganizadorService`: SaaS contracting (annual rent per venue). A `cliente` sends an `alta_organizador` request (fiscal data + N venues with a cell grid in `solicitud_recintos`), an approved organizer sends `ampliacion_recintos`. States `pendiente_cotizacion → cotizada → en_espera_pago → aprobada | rechazada`; on approval the admin picks which venues are accepted and they are materialized into `teatros` + `layouts_recinto` + `asientos` (via `LayoutRecintoService::crearInicialDesdeCeldas`). **An organizer cannot create venues** (`POST /api/organizador/teatros` → 403 unless admin). Throws `SolicitudOrganizadorException`.
- `KpiOrganizadorService`: organizer-wide KPIs for `GET /api/organizador/dashboard` (financial, losses, occupancy per venue/event, staff & box-office performance), scoped to the organizer's venues; filters `desde`, `hasta`, `evento_id`, `teatro_id`.

**Payment flow (Módulo 5):** reserve (`GET /api/boletos/reserva-activa` returns the user's live reservation — server is the source of truth for the global banner) → `procesarCompra` answers **503 `pago_no_configurado` before creating any sale** if `MERCADOPAGO_ACCESS_TOKEN` is empty → create MP preference → user pays → confirmed by up to three paths that must stay idempotent: user return redirect, `POST /api/pagos/webhook` (public, CSRF-exempt in `bootstrap/app.php`, authenticity via HMAC signature verified in `CompraController`), and the scheduled `ReconciliarPagosPendientes` command. `CancelarVentasPendientesExpiradas` frees abandoned pending sales/seats. Both are scheduled in `routes/console.php` (every 10 / 5 min, `withoutOverlapping`) and only run if a scheduler (`schedule:work` / cron) is up. Confirmation emails go through the `database` queue, so a queue worker is needed for them.

**Data model quirks:** `User` maps to table `usuarios` with `correo` / `contrasena` (custom `getAuthPassword`), no timestamps. Roles: cliente, organizador (needs approval via `solicitudes_organizador`), vendedor (POS cashier tied to a `Taquilla` and to an organizer via `organizador_padre_id`), admin. The domain is split in **three layers** — keep them apart:
- **Physical:** `Teatro` (only its legal capacity `capacidad_total`; soft-deleted) → `LayoutRecinto` (versioned plan) → `Asiento` (a grid cell: `asiento|pasillo|escenario|vacio`, positioned by `fila_idx`/`col_idx`, labelled A, B, C… only on rows that contain seats). **A venue has no zones and no prices.**
- **Commercial:** `Evento` (soft-deleted) pins one `layout_id` at creation and is born `borrador`; it owns its `ZonaEvento` rows (name, colour, fare, optional `comision_unitaria`) and the inventory `AsientoEvento` (state, hold, `lock_version`, `zona_evento_id`). The same seat can have different zones/prices in different events.
- **Transactional:** `Venta` (always has `evento_id`) → `DetalleVenta` (**one row per seat**, with frozen `zona_nombre`/`precio_unitario`/`comision_unitaria`) → `Acceso` (ticket/QR, linked to its seat and line). Ticket commission = event `comision_por_boleto` + zone `comision_unitaria`.
Money-bearing FKs are `restrictOnDelete`; nothing financial cascades. `GET /api/eventos` is an inline closure in `routes/web.php` using the query builder (a correlated subquery for `precio_desde` over `zonas_evento` — avoids `GROUP BY`, which broke under MySQL `ONLY_FULL_GROUP_BY`; the query builder bypasses `SoftDeletes`, so it filters `deleted_at` by hand). Tests run on SQLite but production is MySQL, so write queries that work on both.

**Account codes** (activation and password recovery, `CodigoCuentaService`): hashed in `usuarios`, one purpose each, 10 min, single use, 5 attempts consumed atomically, 60 s between sends and 5 per hour per e-mail. `verificar-codigo` only activates pending accounts and **never starts a session**. Every `/api/*` request without a session answers 401 JSON, with or without `Accept`. Box-office sales obey the event's `max_boletos_por_orden`.

**Cross-cutting:** rate limiters per route group, **always named** (`auth-throttle` by IP and IP+correo, `correo-codigos`, `otp-throttle`, `api-estandar`, `checkout`, `validar-acceso`, `webhook-pagos`, `aclaraciones`, `cambio-contrasena` in `AppServiceProvider`) — an unnamed `throttle:N,1` shares one counter with every other unnamed throttle of the same IP; `InvalidarSesionSiCambiaContrasena` (web group) closes a session whose stored password hash no longer matches its user's (RNF-09); `SecureHeaders` middleware appended globally (CSP without inline scripts, `camera=(self)` for the gate scanner, HSTS only with `APP_ENV=production`), documents are capped at 10 MB per file (`ArchivoDocumentoReal::MAX_KB`) and PHP must allow it: `docker/php/uploads.ini` (11M/12M, aligned with the 12 MB multipart cap and Nginx's `client_max_body_size`; PHP's 2 MB default silently drops files, guarded by `SolicitudMultiplesDocumentosTest`); `SanitizeStrings` strips control characters from every input and HTML from free-text fields, `EnforcePayloadLimits` answers 413 above 1 MB (JSON) / 12 MB (multipart), `ForzarHttps` redirects to HTTPS in production, personal/bank data is `encrypted` at rest, every `string`/`array` rule needs a `max` (enforced by `PayloadAndXssProtectionTest`), proxies are set via `TRUSTED_PROXIES`, CORS never allows dev origins in production; a Mercado Pago payment confirms an order only if the signed webhook is fresh and the paid amount equals the order total (`MercadoPagoService::coincideConVenta`); security tests live in `tests/Feature/Security/`; auth events logged to the dedicated `auditoria` channel (`storage/logs/auditoria.log`, 90-day daily rotation), viewable by admins at `/api/admin/logs/auditoria`; trusted proxies set to `*` (assumes php-fpm is only reachable through our own Nginx).

Frontend: pages in `resources/js/Views`, shared UI in `Components`, state in `composables` (`useAuth`, `useAuthModal` — the "frictionless" modal that asks for login at reservation time instead of redirecting; `useReserva` — the active reservation shared between the event page and the payment page). The event page (`EventoLanding`) holds the seat map + "Tu Selección" panel and `EventoCheckout` is the payment step. The seat map (`MapaAsientos`) is shared by buyers and the POS. The organizer panel (`Views/Organizador.vue`) is a thin shell over `Components/organizador/*` (venues → `RecintoWizard` + `EditorLayoutRecinto`; events → `EventoWizard` → `ConfiguradorZonasEvento`); both editors paint on the generic `LienzoCeldas` grid. Checkout is intentionally public to browse; login is requested when reserving.

API reference: `KikiiTick_API_Postman.json`.

## Desarrollo móvil (skills del proyecto)

- **`mobile-frontend-architect`** (`.claude/skills/mobile-frontend-architect/SKILL.md`): obligatoria para cualquier cambio en `resources/js` o `resources/css` visible en móvil (`< 768px`) o en la app Android (`KikiiTickAndroidApp`): separación móvil/escritorio (`useEsMovil`, variante `escritorio:`), barra inferior por rol, sin tablas en móvil, CTA fija y hoja inferior, pase digital y puente `window.KikiiTickNative`.
- **`senior-android-webview`** (`.claude/skills/senior-android-webview/SKILL.md`): obligatoria para el proyecto Android (Kotlin, Material 3, WebView, deep links, Custom Tabs, permisos). Compila con `JAVA_HOME=/opt/android-studio/jbr` (JDK 21).

## Git

- **Nunca incluir `Co-Authored-By` ni atribución a Claude/IA en los mensajes de commit.** Todos los commits van exclusivamente a nombre del autor configurado en `git config user.name` / `user.email`.
