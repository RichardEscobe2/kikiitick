"""Utilidades compartidas por los E2E de la Fase 5 (comprador, saas, organizador, acceso).

Todos corren contra una base SQLite desechable servida con `php -S` (nunca database/database.sqlite) y contra los
assets compilados (`npm run build` antes). `tests/e2e/run.sh` levanta todo y ejecuta los guiones en orden.
"""
import json
import os
import re
import subprocess
import sys
from urllib.parse import urlparse

from playwright.sync_api import sync_playwright

import privacidad  # noqa: F401  (consentimiento ya dado)

BASE = os.environ.get("E2E_BASE_URL", "http://127.0.0.1:8011")
OUT = os.environ.get("E2E_OUT", "/tmp/kikitick-e2e-fase5")
RAIZ = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PASSWORD = os.environ["KIKITICK_CLAVE_INICIAL"]  # la genera tests/e2e/run.sh; nunca está en Git
RUIDO = ("401", "Unauthorized", "Failed to load resource", "net::ERR", "404 (Not Found)", "403 (Forbidden)", "422", "502", "409")
os.makedirs(OUT, exist_ok=True)

fallos = []
pasos = []


def ok(cond, msg):
    pasos.append(("✓" if cond else "✗") + " " + msg)
    if not cond:
        fallos.append(msg)
        print("  ✗", msg)
    return cond


def tinker(codigo):
    """Ejecuta PHP en la base desechable y devuelve la última línea impresa."""
    r = subprocess.run(["php", "artisan", "tinker", "--execute", codigo], cwd=RAIZ, capture_output=True, text=True, env=os.environ.copy(), timeout=60)
    lineas = [x for x in r.stdout.strip().splitlines() if x.strip()]
    return lineas[-1].strip() if lineas else ""


def codigo_correo():
    """Último código de 6 dígitos que el mailer «log» escribió (solo en el entorno desechable de pruebas)."""
    carpeta = os.path.join(RAIZ, "storage", "logs")
    archivos = sorted((os.path.join(carpeta, x) for x in os.listdir(carpeta) if x.startswith("laravel") and x.endswith(".log")), key=os.path.getmtime)
    for ruta_log in reversed(archivos):
        with open(ruta_log, errors="ignore") as f:
            texto = re.sub(r"=\r?\n", "", f.read())
        hallados = re.findall(r'class=(?:3D)?"code">\s*(\d{6})\s*<', texto)
        if hallados:
            return hallados[-1]
    return ""


def contexto(browser, ancho=1440, alto=900):
    ctx = browser.new_context(viewport={"width": ancho, "height": alto})
    page = ctx.new_page()
    errores = []
    page.on("console", lambda m: errores.append(m.text) if m.type == "error" else None)
    page.on("pageerror", lambda e: errores.append(str(e)))
    page.errores = errores
    return ctx, page


def login(page, correo, password=PASSWORD):
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill('input[type="email"]', correo)
    page.fill('input[type="password"]', password)
    page.click('button[type="submit"]')
    page.wait_for_url(lambda u: urlparse(u).path != "/login", timeout=10000)
    page.wait_for_load_state("networkidle")


def api(page, metodo, url, cuerpo=None):
    """fetch con la sesión del navegador y el token XSRF (Sanctum stateful). Devuelve (status, json|None)."""
    return page.evaluate("""async ([m, u, b]) => {
        const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
        const r = await fetch(u, { method: m, headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf, 'X-Requested-With': 'XMLHttpRequest' }, body: b ? JSON.stringify(b) : undefined });
        let j = null; try { j = await r.json(); } catch (e) {}
        return [r.status, j];
    }""", [metodo, url, cuerpo])


def foto(page, nombre):
    page.screenshot(path=f"{OUT}/{nombre}.png")


def consola_limpia(page, donde):
    err = [e for e in page.errores if not any(x in e for x in RUIDO)]
    ok(not err, f"{donde}: consola sin errores {err[:2] if err else ''}")
    page.errores.clear()


def ejecutar(nombre, fn):
    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        try:
            fn(browser)
        except Exception as e:  # un fallo de selector es un hallazgo, no un traceback mudo
            fallos.append(f"{nombre}: excepción {type(e).__name__}: {str(e)[:400]}")
        browser.close()
    with open(f"{OUT}/{nombre}.json", "w") as f:
        json.dump(pasos, f, ensure_ascii=False, indent=1)
    print("\n".join(pasos))
    if fallos:
        print(f"\n{nombre}: {len(fallos)} HALLAZGO(S)")
        for x in fallos:
            print(" -", x)
        sys.exit(1)
    print(f"\nOK {nombre}")
