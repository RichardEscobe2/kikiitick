"""Prueba de humo E2E: la SPA carga, la API responde y no hay errores de consola.

Uso (levanta Laravel + Vite y espera a que respondan):
  python3 ../.claude/skills/webapp-testing/scripts/with_server.py \
    --server "php artisan serve --port=8000" --port 8000 \
    --server "npm run dev -- --port 5173" --port 5173 \
    -- python3 tests/e2e/smoke.py
"""
import os
import sys
from playwright.sync_api import sync_playwright

import privacidad  # noqa: F401  (consentimiento ya dado)

BASE = os.environ.get("E2E_BASE_URL", "http://127.0.0.1:8000")
OUT = os.environ.get("E2E_OUT", "/tmp/kikitick-e2e")
os.makedirs(OUT, exist_ok=True)

errores = []
with sync_playwright() as p:
    browser = p.chromium.launch(headless=True)
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    page.on("console", lambda m: errores.append(m.text) if m.type == "error" else None)
    page.on("pageerror", lambda e: errores.append(str(e)))

    resp = page.goto(BASE, wait_until="networkidle")
    assert resp and resp.status == 200, f"GET / respondió {resp and resp.status}"
    page.wait_for_selector("#app > *", timeout=10000)  # la SPA montó algo
    page.screenshot(path=f"{OUT}/smoke_home.png", full_page=True)

    api = page.request.get(f"{BASE}/api/eventos")
    assert api.status == 200, f"GET /api/eventos respondió {api.status}"

    browser.close()

# Un 401 de /api/user sin sesión es esperado: no cuenta como fallo.
criticos = [e for e in errores if "401" not in e and "Unauthorized" not in e]
if criticos:
    print("ERRORES DE CONSOLA:", *criticos, sep="\n  ")
    sys.exit(1)
print(f"OK smoke: home montó, /api/eventos 200, captura en {OUT}/smoke_home.png")
