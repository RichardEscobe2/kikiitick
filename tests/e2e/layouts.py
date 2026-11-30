"""E2E de los 5 layouts por rol (Fase 3, T3.5–T3.12).

Inicia sesión de verdad con los usuarios sembrados (DatabaseSeeder) y comprueba, para cada rol:
  - a dónde aterriza tras el login,
  - que cada ruta monta el layout esperado (atributo data-layout / data-area),
  - que el menú del backoffice es el del área correcta,
  - que las rutas prohibidas redirigen a su herramienta de trabajo,
  - que no hay errores de consola.

IMPORTANTE: sirve los assets COMPILADOS (public/build). Ejecuta `npm run build` antes; con `npm run dev` el
servidor de Vite no se enlaza a `php artisan serve` en este entorno y se probaría un build viejo sin darse cuenta.

Uso:
  npm run build && python3 ../.claude/skills/webapp-testing/scripts/with_server.py \
    --server "php artisan serve --port=8000" --port 8000 -- python3 tests/e2e/layouts.py
"""
import os
import sys
from urllib.parse import urlparse

from playwright.sync_api import sync_playwright

import privacidad  # noqa: F401  (consentimiento ya dado)

BASE = os.environ.get("E2E_BASE_URL", "http://127.0.0.1:8000")
OUT = os.environ.get("E2E_OUT", "/tmp/kikitick-e2e")
os.makedirs(OUT, exist_ok=True)
PASSWORD = os.environ["KIKITICK_CLAVE_INICIAL"]  # la genera tests/e2e/run.sh; nunca está en Git

USUARIOS = {
    "admin": "ricardoescobedopereda+admin@gmail.com",
    "organizador": "ricardoescobedopereda+organizador@gmail.com",
    "vendedor": "ricardoescobedopereda+taquilla@gmail.com",
    "acceso": "ricardoescobedopereda+acceso@gmail.com",
    "cliente": "ricardoescobedopereda+cliente@gmail.com",
}
HOME = {"admin": "/admin/solicitudes", "organizador": "/organizador/dashboard", "vendedor": "/pos", "acceso": "/puerta", "cliente": "/"}

# (ruta, layout esperado, área esperada o None)
MONTA = {
    "admin": [("/admin/solicitudes", "backoffice", "admin"), ("/admin/usuarios", "backoffice", "admin"), ("/admin/auditoria", "backoffice", "admin"),
              ("/organizador/recintos", "backoffice", "organizador"), ("/pos", "sitio", None), ("/puerta", "sitio", None), ("/perfil", "public", None)],
    "organizador": [("/organizador/dashboard", "backoffice", "organizador"), ("/organizador/eventos", "backoffice", "organizador"),
                    ("/organizador/personal-acceso", "backoffice", "organizador"), ("/mis-solicitudes", "onboarding", None),
                    ("/pos", "sitio", None), ("/puerta", "sitio", None), ("/mis-boletos", "public", None)],
    "vendedor": [("/pos", "sitio", None), ("/perfil", "public", None)],
    "acceso": [("/puerta", "sitio", None)],
    "cliente": [("/", "public", None), ("/mis-boletos", "public", None), ("/solicitud/nueva", "onboarding", None), ("/mis-solicitudes", "onboarding", None)],
}
# rol -> {ruta prohibida: a dónde debe terminar}
PROHIBIDO = {
    "admin": {},
    "organizador": {"/admin/solicitudes": "/organizador/dashboard", "/admin/usuarios": "/organizador/dashboard"},
    "vendedor": {"/puerta": "/pos", "/admin/usuarios": "/pos", "/organizador/dashboard": "/pos"},
    "acceso": {"/pos": "/puerta", "/admin/usuarios": "/puerta", "/organizador/dashboard": "/puerta"},
    "cliente": {"/admin/solicitudes": "/", "/organizador/dashboard": "/", "/pos": "/", "/puerta": "/"},
}
# Opciones que el menú de cuenta debe ofrecer según el rol (el backoffice ya no tiene sub-barra de pestañas).
MENU = {
    "admin": ["Mi perfil", "Solicitudes", "Usuarios", "Bitácora de auditoría", "Explorar cartelera", "Cerrar sesión"],
    "organizador": ["Mi perfil", "Dashboard", "Mis recintos", "Eventos", "Taquillas y personal", "Corte de caja", "Taquilla POS", "Control de acceso",
                    "Mis boletos", "Cerrar sesión"],
}

fallos = []
consola = []
api_malas = []  # respuestas /api con error inesperado (se ignora el 401 de /api/user sin sesión)


def ok(cond, msg):
    if not cond:
        fallos.append(msg)
        print("  ✗", msg)


def ruta(page):
    return urlparse(page.url).path


def esperar_layout(page, layout):
    try:
        page.wait_for_selector(f'[data-layout="{layout}"]', timeout=8000)
        return True
    except Exception:
        return False


def login(browser, rol):
    ctx = browser.new_context(viewport={"width": 1440, "height": 900})
    page = ctx.new_page()
    page.on("console", lambda m: consola.append((rol, m.text)) if m.type == "error" else None)
    page.on("pageerror", lambda e: consola.append((rol, str(e))))
    page.on("response", lambda r: api_malas.append((rol, r.status, r.url)) if "/api/" in r.url and r.status >= 400 and not (r.status == 401 and r.url.endswith("/api/user")) else None)
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill('input[type="email"]', USUARIOS[rol])
    page.fill('input[type="password"]', PASSWORD)
    page.click('button[type="submit"]')
    page.wait_for_url(lambda u: urlparse(u).path != "/login", timeout=10000)
    page.wait_for_load_state("networkidle")
    return ctx, page


with sync_playwright() as p:
    browser = p.chromium.launch(headless=True)

    # Invitado: lo público monta, lo protegido redirige a /login con regreso.
    ctx = browser.new_context(viewport={"width": 1440, "height": 900})
    page = ctx.new_page()
    page.on("console", lambda m: consola.append(("invitado", m.text)) if m.type == "error" else None)
    print("invitado")
    page.goto(f"{BASE}/", wait_until="networkidle")
    ok(esperar_layout(page, "public"), "invitado: / debe montar el layout public")
    # La vista de checkout puede redirigir sola si no hay reserva: se registra qué layouts llegaron a montarse.
    page.add_init_script("""
      window.__layouts = new Set(); window.__pasoActual = 0;
      new MutationObserver(() => {
        document.querySelectorAll('[data-layout]').forEach((e) => window.__layouts.add(e.dataset.layout));
        if (document.querySelector('ol[aria-label="Progreso"] li[data-estado="actual"]')) window.__pasoActual++;
      }).observe(document, { childList: true, subtree: true, attributes: true });
    """)
    page.goto(f"{BASE}/checkout/1", wait_until="networkidle")
    ok(page.evaluate("window.__layouts.has('checkout')"), "invitado: /checkout/1 debe llegar a montar el layout checkout")
    ok(page.evaluate("window.__pasoActual > 0"), "checkout: debe mostrar el paso actual del progreso")
    page.goto(f"{BASE}/ruta/que/no/existe", wait_until="networkidle")
    ok(esperar_layout(page, "public") and "No encontramos esa página" in page.inner_text("body"), "invitado: ruta desconocida muestra la 404 pública")
    page.goto(f"{BASE}/admin/solicitudes", wait_until="networkidle")
    ok(ruta(page) == "/login" and ("redirect=%2Fadmin%2Fsolicitudes" in page.url or "redirect=/admin/solicitudes" in page.url), f"invitado: /admin/solicitudes debe ir a /login con redirect (fue {page.url})")
    page.screenshot(path=f"{OUT}/layout_public.png")
    ctx.close()

    for rol in USUARIOS:
        print(rol)
        ctx, page = login(browser, rol)
        ok(ruta(page) == HOME[rol], f"{rol}: tras el login debe aterrizar en {HOME[rol]} (aterrizó en {ruta(page)})")

        for path, layout, area in MONTA[rol]:
            page.goto(f"{BASE}{path}", wait_until="networkidle")
            ok(esperar_layout(page, layout), f"{rol}: {path} debe montar el layout {layout}")
            if area:
                ok(page.locator('[data-layout="backoffice"]').get_attribute("data-area") == area, f"{rol}: {path} debe ser del área {area}")
                ok(page.locator('[data-testid="subnavegacion"]').count() == 0, f"{rol}: {path} no debe duplicar el menú con una sub-barra")
                page.click('button[aria-label="Menú de perfil"]')
                menu = [m.strip() for m in page.locator('[role="menu"] [role="menuitem"]').all_inner_texts()]
                ok(menu == MENU[rol], f"{rol}: menú de cuenta en {path} = {menu}, esperado {MENU[rol]}")
                ok("Finanzas" not in " ".join(menu) and "Configuración" not in " ".join(menu), f"{rol}: el menú no debe tener Finanzas/Configuración")
                page.keyboard.press("Escape")
            ok(page.locator("main").count() >= 1, f"{rol}: {path} debe tener <main>")
            nombre = f"{rol}_{layout}_{path.strip('/').replace('/', '-') or 'home'}.png"
            if rol in ("admin", "organizador", "vendedor", "acceso") and path in ("/admin/solicitudes", "/organizador/dashboard", "/pos", "/puerta", "/mis-solicitudes"):
                page.screenshot(path=f"{OUT}/{nombre}")

        if rol == "cliente":
            page.goto(f"{BASE}/", wait_until="networkidle")
            ok("inolvidable" in page.inner_text("main"), "cliente: la home debe pintar su contenido dentro del layout (regresión del padre '/' que la dejaba en blanco)")
        if rol == "admin":
            # Consolas de administración (Fase 4): usuarios paginados y bandeja de solicitudes.
            page.goto(f"{BASE}/admin/usuarios", wait_until="networkidle")
            page.wait_for_timeout(500)
            ok("ricardoescobedopereda+admin@gmail.com" in page.inner_text("main"), "admin: /admin/usuarios debe listar usuarios con la API paginada")
            ok(page.locator("main h1", has_text="Usuarios").count() > 0, "admin: /admin/usuarios debe mostrar su título")
            page.goto(f"{BASE}/admin/solicitudes", wait_until="networkidle")
            ok(page.locator("main h1", has_text="Solicitudes de organizador").count() > 0, "admin: /admin/solicitudes debe mostrar la bandeja")

        for path, destino in PROHIBIDO[rol].items():
            page.goto(f"{BASE}{path}", wait_until="networkidle")
            page.wait_for_timeout(300)
            ok(ruta(page) == destino, f"{rol}: {path} debe redirigir a {destino} (terminó en {ruta(page)})")

        ctx.close()

    # Responsive: el backoffice a 375 px no debe tener scroll horizontal y el cajón de navegación debe abrir.
    ctx = browser.new_context(viewport={"width": 375, "height": 800})
    page = ctx.new_page()
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill('input[type="email"]', USUARIOS["admin"])
    page.fill('input[type="password"]', PASSWORD)
    page.click('button[type="submit"]')
    page.wait_for_url(lambda u: urlparse(u).path != "/login", timeout=10000)
    page.wait_for_load_state("networkidle")
    ok(esperar_layout(page, "backoffice"), "móvil: el backoffice monta")
    ok(page.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1"), "móvil: sin scroll horizontal en el backoffice")
    # Sin cajón lateral ni menú de cuenta arriba: se navega con la barra inferior y «Perfil» reúne lo demás.
    ok(page.locator("aside").count() == 0, "móvil: el backoffice ya no tiene barra lateral")
    ok(page.locator('button[aria-label="Menú de perfil"]').count() == 0, "móvil: sin menú de cuenta duplicado en la barra superior")
    ok(page.locator('[data-testid="barra-inferior"] a').count() >= 4, "móvil: la barra inferior ofrece las opciones del rol")
    page.click('[data-testid="barra-inferior"] a[href="/perfil"]')
    page.wait_for_selector('[data-testid="mas-opciones"]')
    ok(page.get_by_role("button", name="Cerrar sesión").count() == 1, "móvil: «Cerrar sesión» está en Perfil")
    ok(page.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1"), "móvil: Perfil sin scroll horizontal")
    page.screenshot(path=f"{OUT}/backoffice_movil_perfil.png")
    ctx.close()

    # Cliente en móvil: 3 pestañas; las solicitudes se abren desde Perfil y mantienen esa pestaña activa.
    ctx = browser.new_context(viewport={"width": 375, "height": 800})
    page = ctx.new_page()
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill('input[type="email"]', USUARIOS["cliente"])
    page.fill('input[type="password"]', PASSWORD)
    page.click('button[type="submit"]')
    page.wait_for_url(lambda u: urlparse(u).path != "/login", timeout=10000)
    page.wait_for_load_state("networkidle")
    barra = page.locator('[data-testid="barra-inferior"] a')
    etiquetas = [t.strip() for t in barra.all_inner_texts()]
    ok(etiquetas == ["Explorar", "Boletos", "Perfil"], f"móvil cliente: 3 pestañas {etiquetas}")
    page.click('[data-testid="barra-inferior"] a[href="/perfil"]')
    page.wait_for_selector('[data-testid="mas-opciones"]')
    filas = [t.strip() for t in page.locator('[data-testid="mas-opciones"] a [data-testid="titulo-opcion"]').all_inner_texts()]
    ok(filas == ["Solicitar ser organizador", "Mis solicitudes"], f"móvil cliente: accesos en Perfil {filas}")
    page.click('[data-testid="mas-opciones"] a[href="/mis-solicitudes"]')
    page.wait_for_url("**/mis-solicitudes")
    page.wait_for_load_state("networkidle")
    activa = page.locator('[data-testid="barra-inferior"] a[aria-current="page"]').inner_text().strip()
    ok(activa == "Perfil", f"móvil cliente: en Mis solicitudes sigue activa Perfil ({activa})")
    ok(page.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1"), "móvil cliente: sin scroll horizontal en Mis solicitudes")
    page.screenshot(path=f"{OUT}/cliente_movil_solicitudes.png")
    page.click('[data-testid="regresar"]')
    page.wait_for_url("**/perfil")
    ok(ruta(page) == "/perfil", "móvil cliente: «←» regresa a Perfil")
    otra = ctx.new_page()  # pestaña nueva: enlace directo, sin historial
    otra.goto(f"{BASE}/mis-solicitudes", wait_until="networkidle")
    otra.click('[data-testid="regresar"]')
    otra.wait_for_url("**/perfil")
    ok(ruta(otra) == "/perfil", "móvil cliente: «←» desde un enlace directo lleva a Perfil")
    ctx.close()

    # Modo oscuro del backoffice
    ctx, page = login(browser, "admin")
    page.goto(f"{BASE}/admin/solicitudes", wait_until="networkidle")
    page.click('[data-testid="tema"]')
    ok(page.evaluate("document.documentElement.classList.contains('dark')"), "backoffice: el interruptor activa el modo oscuro")
    page.wait_for_timeout(500)  # deja terminar la transición de colores antes de medir/capturar
    page.click('button[aria-label="Menú de perfil"]')
    page.wait_for_timeout(300)
    item = page.evaluate("getComputedStyle(document.querySelector('[role=\"menu\"] [role=\"menuitem\"]')).color")
    ok(item != "rgb(70, 69, 85)", f"backoffice oscuro: el texto del menú de cuenta sigue con el color claro ({item})")
    page.screenshot(path=f"{OUT}/backoffice_oscuro.png")
    ctx.close()
    browser.close()

# Un 401 de /api/user sin sesión y la falta de imágenes remotas no son fallos de la app.
ruido = ("401", "Unauthorized", "Failed to load resource", "net::ERR")
criticos = [(r, m) for r, m in consola if not any(x in m for x in ruido)]
for r, m in criticos:
    fallos.append(f"consola ({r}): {m[:200]}")

for r, st, url in api_malas:
    fallos.append(f"API {st} inesperada ({r}): {url}")

if fallos:
    print(f"\n{len(fallos)} FALLO(S):")
    for f in fallos:
        print(" -", f)
    sys.exit(1)
print(f"\nOK: 5 layouts verificados para {len(USUARIOS)} roles + invitado; capturas en {OUT}")
