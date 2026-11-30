"""E2E de los recorridos de la Fase 4 (Bloque 4.1) en claro y oscuro, en 375 y 1440 px.

  Comprador:   Home → Evento → Reserva → Checkout → Mis boletos → Perfil
  Solicitante: Paso 1 (datos fiscales) → Paso 2 (recintos) → envío → Mi solicitud

Comprueba en cada pantalla: el layout montado, el tema aplicado, que no haya desborde horizontal, que la consola
esté limpia y que ningún texto quede bajo el contraste AA (mismo escáner que visual.py).

IMPORTANTE: sirve los assets COMPILADOS (ejecuta `npm run build` antes) y usa una base SQLite desechable, porque el
solicitante crea una solicitud real. `php artisan serve` ignora DB_DATABASE (usaría la base de desarrollo), así que el
servidor se levanta con `php -S` desde public/:

  DB=/tmp/kikitick-e2e.sqlite; rm -f $DB; touch $DB; export DB_DATABASE=$DB
  npm run build && php artisan migrate:fresh --seed --force
  (cd public && PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8011 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &)
  E2E_BASE_URL=http://127.0.0.1:8011 python3 tests/e2e/recorridos.py
"""
import json
import os
import re
import sys
from urllib.parse import urlparse

from playwright.sync_api import sync_playwright

import privacidad  # noqa: F401  (consentimiento ya dado)

BASE = os.environ.get("E2E_BASE_URL", "http://127.0.0.1:8000")
OUT = os.environ.get("E2E_OUT", "/tmp/kikitick-recorridos")
os.makedirs(OUT, exist_ok=True)
PASSWORD = os.environ["KIKITICK_CLAVE_INICIAL"]  # la genera tests/e2e/run.sh; nunca está en Git
CLIENTE = "ricardoescobedopereda+cliente@gmail.com"
ruido = ("401", "Unauthorized", "Failed to load resource", "net::ERR", "404 (Not Found)")

_src = open(os.path.join(os.path.dirname(__file__), "visual.py"), encoding="utf-8").read()
SCAN = re.search(r'SCAN = r"""(.*?)"""', _src, re.S).group(1)

fallos = []
pasos = []
solicitud_id = None


def revisar(page, errores, nombre, tema, ancho, layout):
    page.wait_for_timeout(500)
    montado = page.locator(f'[data-layout="{layout}"]').count() > 0
    desborda = page.evaluate("document.documentElement.scrollWidth > window.innerWidth + 1")
    oscuro = page.evaluate("document.documentElement.classList.contains('dark')")
    c = page.evaluate(SCAN, False)
    page.screenshot(path=f"{OUT}/{nombre}_{tema}_{ancho}.png")
    err = [e for e in errores if not any(x in e for x in ruido)]
    etiqueta = f"{nombre} [{tema}/{ancho}]"
    if not montado: fallos.append(f"{etiqueta}: no montó el layout {layout}")
    if desborda: fallos.append(f"{etiqueta}: desborda horizontalmente")
    if oscuro != (tema == "oscuro"): fallos.append(f"{etiqueta}: el tema no se aplicó")
    if c["total_malos"]: fallos.append(f"{etiqueta}: {c['total_malos']} textos bajo AA, p. ej. {c['malos'][:2]}")
    if err: fallos.append(f"{etiqueta}: consola {err[:2]}")
    pasos.append({"paso": nombre, "tema": tema, "ancho": ancho, "medidos": c["medidos"], "bajo_aa": c["total_malos"]})
    errores.clear()


def tema_y_ancho(page, tema, ancho):
    page.set_viewport_size({"width": ancho, "height": 900 if ancho > 500 else 812})
    page.goto(f"{BASE}/", wait_until="domcontentloaded")
    page.evaluate(f"localStorage.setItem('kikiitick_tema', '{tema}')")


def comprador(browser):
    ctx = browser.new_context(viewport={"width": 1440, "height": 900})
    page = ctx.new_page()
    errores = []
    page.on("console", lambda m: errores.append(m.text) if m.type == "error" else None)
    page.on("pageerror", lambda e: errores.append(str(e)))
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill('input[type="email"]', CLIENTE)
    page.fill('input[type="password"]', PASSWORD)
    page.click('button[type="submit"]')
    page.wait_for_url(lambda u: urlparse(u).path != "/login", timeout=10000)
    page.wait_for_load_state("networkidle")

    vuelta = 0
    for tema in ("claro", "oscuro"):
        for ancho in (1440, 375):
            tema_y_ancho(page, tema, ancho)
            errores.clear()
            page.goto(f"{BASE}/", wait_until="networkidle")
            revisar(page, errores, "1-home", tema, ancho, "public")

            page.goto(f"{BASE}/evento/1", wait_until="networkidle")
            page.wait_for_selector('button[aria-pressed="false"]:not([disabled])', timeout=10000)
            revisar(page, errores, "2-evento", tema, ancho, "public")

            # Reserva: un asiento distinto en cada vuelta (las reservas anteriores siguen vigentes 5 min)
            libres = page.locator('button[aria-pressed="false"]:not([disabled])')
            libres.nth(3 + vuelta * 4).click()
            vuelta += 1
            page.get_by_role("button", name=re.compile("Reservar y pagar")).click()
            page.wait_for_url(re.compile(r"/checkout/1"), timeout=10000)
            page.wait_for_selector('[data-testid="pagar"]', timeout=10000)
            if page.locator('[data-layout="checkout"]').count() == 0:
                fallos.append(f"3-checkout [{tema}/{ancho}]: no usa CheckoutLayout")
            if page.locator('[role="timer"]').count() == 0:
                fallos.append(f"3-checkout [{tema}/{ancho}]: no muestra el temporizador de la reserva")
            revisar(page, errores, "3-checkout", tema, ancho, "checkout")

            page.goto(f"{BASE}/mis-boletos", wait_until="networkidle")
            revisar(page, errores, "4-mis-boletos", tema, ancho, "public")
            page.goto(f"{BASE}/perfil", wait_until="networkidle")
            revisar(page, errores, "5-perfil", tema, ancho, "public")
    ctx.close()


def solicitante(browser):
    global solicitud_id
    ctx = browser.new_context(viewport={"width": 1440, "height": 900})
    page = ctx.new_page()
    errores = []
    page.on("console", lambda m: errores.append(m.text) if m.type == "error" else None)
    page.on("pageerror", lambda e: errores.append(str(e)))
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill('input[type="email"]', CLIENTE)
    page.fill('input[type="password"]', PASSWORD)
    page.click('button[type="submit"]')
    page.wait_for_url(lambda u: urlparse(u).path != "/login", timeout=10000)
    page.wait_for_load_state("networkidle")

    for tema in ("claro", "oscuro"):
        for ancho in (1440, 375):
            tema_y_ancho(page, tema, ancho)
            errores.clear()
            page.goto(f"{BASE}/solicitud/nueva", wait_until="networkidle")
            if "datos" not in page.inner_text("body").lower() and page.locator("form").count() == 0:
                fallos.append(f"paso 1 [{tema}/{ancho}]: no se ve el formulario")
            revisar(page, errores, "6-paso-datos", tema, ancho, "onboarding")

    # Flujo real una sola vez (claro/escritorio): paso 1 → paso 2 → envío
    tema_y_ancho(page, "claro", 1440)
    page.goto(f"{BASE}/solicitud/nueva", wait_until="networkidle")
    campos = page.locator("form input.field, form select.field")
    page.get_by_label(re.compile("Razón social")).fill("Eventos del Valle SA")
    page.get_by_label(re.compile("^RFC")).fill("EVA010101AB1")
    page.get_by_label(re.compile("Régimen fiscal")).select_option(index=1)
    page.get_by_label(re.compile("Domicilio fiscal")).fill("Av. Reforma 100")
    page.get_by_label(re.compile("Código postal fiscal")).fill("06600")
    page.get_by_label(re.compile("Representante legal")).fill("Ana Lopez")
    page.get_by_label(re.compile("Teléfono")).fill("5512345678")
    page.get_by_label(re.compile("Correo de facturación")).fill("facturas@valle.mx")
    page.get_by_role("button", name="Continuar a recintos").click()
    page.wait_for_url(re.compile(r"/solicitud/nueva/recintos"), timeout=8000)
    page.get_by_label(re.compile("Nombre del recinto")).fill("Arena del Valle")
    page.get_by_label(re.compile("^Ubicación")).fill("Ciudad de México")
    page.get_by_label(re.compile("Aforo máximo")).fill("500")
    page.get_by_label(re.compile("Aforo máximo")).blur()   # al capturar el aforo el plano se propone y dibuja solo
    page.wait_for_selector('[role="grid"]', timeout=5000)
    if "500 de 500" not in page.inner_text('[data-testid="aforo-recinto"]'):
        fallos.append("paso 2: el plano sugerido para 500 de aforo no cuadra (25 filas × 20 asientos)")
    errores.clear()
    revisar(page, errores, "7-paso-recintos", "claro", 1440, "onboarding")
    page.get_by_role("button", name="Enviar solicitud").click()
    page.locator('[data-testid="confirmar-envio-si"]').click()   # RN-30/UX: confirmación con el resumen antes de enviar
    try:
        page.wait_for_url(re.compile(r"/mis-solicitudes/\d+"), timeout=10000)
    except Exception:
        alertas = page.locator('[role="alert"]').all_inner_texts()
        fallos.append(f"envío de la solicitud: no llegó a Mi solicitud; alertas: {alertas}")
        ctx.close()
        return
    solicitud_id = urlparse(page.url).path.rsplit("/", 1)[1]
    page.wait_for_selector('[data-testid="panel-pendiente"]', timeout=8000)

    for tema in ("claro", "oscuro"):
        for ancho in (1440, 375):
            tema_y_ancho(page, tema, ancho)
            errores.clear()
            page.goto(f"{BASE}/mis-solicitudes/{solicitud_id}", wait_until="networkidle")
            page.wait_for_selector('[data-testid="panel-pendiente"]', timeout=8000)
            revisar(page, errores, "8-mi-solicitud", tema, ancho, "onboarding")
    for tema in ("claro", "oscuro"):
        tema_y_ancho(page, tema, 375)
        page.goto(f"{BASE}/solicitud/nueva/recintos", wait_until="networkidle")
        revisar(page, errores, "7-paso-recintos", tema, 375, "onboarding")
    ctx.close()


with sync_playwright() as p:
    browser = p.chromium.launch(headless=True)
    comprador(browser)
    solicitante(browser)
    browser.close()

with open(f"{OUT}/resultados.json", "w") as f:
    json.dump(pasos, f, ensure_ascii=False, indent=1)
print(f"{len(pasos)} pantallas auditadas; capturas en {OUT}")
if fallos:
    print(f"\n{len(fallos)} HALLAZGO(S):")
    for x in fallos:
        print(" -", x)
    sys.exit(1)
print("OK: recorridos Comprador y Solicitante B2B sin desbordes, consola limpia y contraste AA en claro y oscuro")
