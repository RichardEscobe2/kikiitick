"""E2E de las consolas de la Fase 4 (Bloque 4.2): Administración, Organizador, POS y Escáner.

Claro y oscuro, 375 y 1440 px: layout montado, tema aplicado, sin desborde horizontal, consola limpia y contraste AA
(mismo escáner que visual.py). Los ids de detalle (solicitud, recinto, evento) se descubren por la API con la sesión.

Corre DESPUÉS de recorridos.py sobre la misma base desechable (esa corrida crea la solicitud que el admin revisa).
Ver recorridos.py para levantar el servidor con `php -S` y la base SQLite desechable.

  E2E_BASE_URL=http://127.0.0.1:8011 python3 tests/e2e/consolas.py
"""
import json
import os
import re
import sys
from urllib.parse import urlparse

from playwright.sync_api import sync_playwright

import privacidad  # noqa: F401  (consentimiento ya dado)

BASE = os.environ.get("E2E_BASE_URL", "http://127.0.0.1:8000")
OUT = os.environ.get("E2E_OUT", "/tmp/kikitick-consolas")
os.makedirs(OUT, exist_ok=True)
PASSWORD = os.environ["KIKITICK_CLAVE_INICIAL"]  # la genera tests/e2e/run.sh; nunca está en Git
USUARIOS = {"admin": "ricardoescobedopereda+admin@gmail.com", "organizador": "ricardoescobedopereda+organizador@gmail.com", "vendedor": "ricardoescobedopereda+taquilla@gmail.com", "acceso": "ricardoescobedopereda+acceso@gmail.com"}
ruido = ("401", "Unauthorized", "Failed to load resource", "net::ERR", "404 (Not Found)", "403 (Forbidden)")
SCAN = re.search(r'SCAN = r"""(.*?)"""', open(os.path.join(os.path.dirname(__file__), "visual.py"), encoding="utf-8").read(), re.S).group(1)

fallos, pasos = [], []


def api(page, url):
    return page.evaluate("async (u) => { const r = await fetch(u, { headers: { Accept: 'application/json' } }); return r.ok ? r.json() : null; }", url)


def rutas(rol, page):
    if rol == "admin":
        sol = api(page, "/api/admin/solicitudes-organizador") or []
        r = [("/admin/solicitudes", "backoffice"), ("/admin/usuarios", "backoffice"), ("/admin/auditoria", "backoffice")]
        if sol:
            r.insert(1, (f"/admin/solicitudes/{sol[0]['id']}", "backoffice"))
        else:
            fallos.append("admin: no hay solicitudes en la base; corre recorridos.py antes")
        return r
    if rol == "organizador":
        teatros = api(page, "/api/organizador/teatros") or []
        eventos = api(page, "/api/organizador/eventos") or []
        r = [("/organizador/dashboard", "backoffice"), ("/organizador/recintos", "backoffice"), ("/organizador/eventos", "backoffice"),
             ("/organizador/eventos/nuevo", "backoffice"), ("/organizador/taquillas", "backoffice"), ("/organizador/personal-acceso", "backoffice")]
        if teatros:
            r.append((f"/organizador/recintos/{teatros[0]['id']}/plano", "backoffice"))
        if eventos:
            e = eventos[0]["id"]
            r += [(f"/organizador/eventos/{e}/zonas", "backoffice"), (f"/organizador/eventos/{e}/publicacion", "backoffice"),
                  (f"/organizador/eventos/{e}/ventas", "backoffice"), (f"/organizador/eventos/{e}/publicado", "backoffice")]
        return r
    if rol == "vendedor":
        ctx = api(page, "/api/pos/contexto") or {"eventos": []}
        r = [("/pos", "sitio")]
        if ctx["eventos"]:
            r.append((f"/pos/evento/{ctx['eventos'][0]['id']}", "sitio"))
        return r
    return [("/puerta", "sitio")]


def revisar(page, errores, ruta, layout, tema, ancho):
    page.wait_for_timeout(500)
    montado = page.locator(f'[data-layout="{layout}"]').count() > 0
    desborda = page.evaluate("document.documentElement.scrollWidth > window.innerWidth + 1")
    oscuro = page.evaluate("document.documentElement.classList.contains('dark')")
    c = page.evaluate(SCAN, False)
    nombre = f"{ruta.strip('/').replace('/', '-')}_{tema}_{ancho}.png"
    page.screenshot(path=f"{OUT}/{nombre}")
    err = [e for e in errores if not any(x in e for x in ruido)]
    et = f"{ruta} [{tema}/{ancho}]"
    if not montado: fallos.append(f"{et}: no montó el layout {layout}")
    if desborda: fallos.append(f"{et}: desborda horizontalmente")
    if oscuro != (tema == "oscuro"): fallos.append(f"{et}: el tema no se aplicó")
    if c["total_malos"]: fallos.append(f"{et}: {c['total_malos']} textos bajo AA, p. ej. {c['malos'][:2]}")
    if err: fallos.append(f"{et}: consola {err[:2]}")
    pasos.append({"ruta": ruta, "tema": tema, "ancho": ancho, "medidos": c["medidos"], "bajo_aa": c["total_malos"]})
    errores.clear()


with sync_playwright() as p:
    browser = p.chromium.launch(headless=True)
    for rol, correo in USUARIOS.items():
        ctx = browser.new_context(viewport={"width": 1440, "height": 900})
        page = ctx.new_page()
        errores = []
        page.on("console", lambda m: errores.append(m.text) if m.type == "error" else None)
        page.on("pageerror", lambda e: errores.append(str(e)))
        page.goto(f"{BASE}/login", wait_until="networkidle")
        page.fill('input[type="email"]', correo)
        page.fill('input[type="password"]', PASSWORD)
        page.click('button[type="submit"]')
        page.wait_for_url(lambda u: urlparse(u).path != "/login", timeout=10000)
        page.wait_for_load_state("networkidle")
        for ruta, layout in rutas(rol, page):
            for tema in ("claro", "oscuro"):
                for ancho in (1440, 375):
                    page.set_viewport_size({"width": ancho, "height": 900 if ancho > 500 else 812})
                    page.goto(f"{BASE}/", wait_until="domcontentloaded")
                    page.evaluate(f"localStorage.setItem('kikiitick_tema', '{tema}')")
                    errores.clear()
                    page.goto(f"{BASE}{ruta}", wait_until="networkidle")
                    if rol == "acceso":  # estado con resultado en pantalla: un boleto inexistente se rechaza como «inválido»
                        page.fill("#cod", "CODIGO-QUE-NO-EXISTE")
                        page.click('[data-testid="validar"]')
                        page.wait_for_selector('[data-testid="resultado"]', timeout=8000)
                        if page.get_attribute('[data-testid="resultado"]', "data-resultado") != "invalido":
                            fallos.append(f"{ruta} [{tema}/{ancho}]: un código inexistente no se mostró como inválido")
                    if rol == "vendedor" and "/pos/evento/" in ruta:
                        # Dentro de <main>: el interruptor de tema del Navbar también es un botón aria-pressed.
                        page.wait_for_selector('main button[aria-pressed="false"]:not([disabled])', timeout=8000)
                        page.locator('main button[aria-pressed="false"]:not([disabled])').first.dispatch_event("click")
                        if page.locator('[data-testid="abrir-cobro"]').count():  # móvil: el cobro vive en una hoja inferior
                            page.click('[data-testid="abrir-cobro"]')
                        page.fill("#mail", "cliente@e.com")
                    revisar(page, errores, ruta, layout, tema, ancho)
        ctx.close()
    browser.close()

with open(f"{OUT}/resultados.json", "w") as f:
    json.dump(pasos, f, ensure_ascii=False, indent=1)
print(f"{len(pasos)} pantallas auditadas; capturas en {OUT}")
if fallos:
    print(f"\n{len(fallos)} HALLAZGO(S):")
    for x in fallos:
        print(" -", x)
    sys.exit(1)
print("OK: Admin, Organizador, POS y Escáner sin desbordes, consola limpia y contraste AA en claro y oscuro")
