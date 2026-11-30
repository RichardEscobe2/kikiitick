"""Ola 2 de la Fase 3: segundo factor (escritorio, móvil y modal de compra), aviso de privacidad y hora del recinto.

Se corre con el segundo factor obligatorio:  KIKITICK_SEGUNDO_FACTOR=obligatorio tests/e2e/run.sh endurecimiento
"""
from comun import *

ADMIN = "ricardoescobedopereda+admin@gmail.com"
ORGANIZADOR = "ricardoescobedopereda+organizador@gmail.com"
CLIENTE = "ricardoescobedopereda+cliente@gmail.com"
SIN_DESBORDE = "() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1"


def entrar(page, correo):
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill('input[type="email"]', correo)
    page.fill('input[type="password"]', PASSWORD)
    page.click('button[type="submit"]')


def correr(browser):
    for ancho, correo, destino in ((1440, ADMIN, "/admin"), (360, ORGANIZADOR, "/organizador")):
        ctx, page = contexto(browser, ancho, 800)
        entrar(page, correo)
        page.wait_for_selector('[data-testid="segundo-factor"]', timeout=10000)
        ok(page.evaluate(SIN_DESBORDE), f"segundo factor [{ancho}]: sin desborde")
        foto(page, f"segundo-factor-{ancho}")
        ok(api(page, "GET", "/api/user")[0] == 401, f"segundo factor [{ancho}]: la contraseña sola no abre sesión")
        codigo = codigo_correo()
        ok(len(codigo) == 6, f"segundo factor [{ancho}]: el código llega por correo")
        page.fill("#codigo-acceso", codigo)
        page.click('[data-testid="segundo-factor"] button[type="submit"]')
        page.wait_for_url(lambda u: destino in u, timeout=10000)
        ok(api(page, "GET", "/api/user")[0] == 200, f"segundo factor [{ancho}]: con el código entra a su panel")
        consola_limpia(page, f"segundo factor [{ancho}]")
        ctx.close()

    ctx, page = contexto(browser, 390, 800)
    login(page, CLIENTE)
    ok(api(page, "GET", "/api/user")[0] == 200, "el cliente entra sin segundo factor")
    ctx.close()

    for ancho in (1440, 360):
        ctx, page = contexto(browser, ancho, 800)
        page.goto(f"{BASE}/privacidad", wait_until="networkidle")
        cuerpo = page.inner_text("body")
        ok("Derechos ARCO" in cuerpo and "Transferencias" in cuerpo, f"privacidad [{ancho}]: aviso integral publicado")
        ok(page.evaluate(SIN_DESBORDE), f"privacidad [{ancho}]: sin desborde")
        page.goto(f"{BASE}/registro", wait_until="networkidle")
        ok(page.get_by_test_id("enlace-privacidad").count() >= 1, f"privacidad [{ancho}]: enlazado en el registro")
        foto(page, f"privacidad-{ancho}")
        consola_limpia(page, f"privacidad [{ancho}]")
        ctx.close()

    # La hora del recinto se ve igual desde un navegador en otra zona.
    hora = tinker("$e=App\\Models\\Evento::where('estatus','activo')->orderBy('id')->first(); $e->update(['fecha_hora'=>now()->addDays(40)->format('Y-m-d').' 20:00:00']); echo $e->id;")
    for zona in ("America/Mexico_City", "Europe/Madrid", "Asia/Tokyo"):
        ctx = browser.new_context(viewport={"width": 1440, "height": 900}, timezone_id=zona)
        page = ctx.new_page()
        page.goto(f"{BASE}/evento/{hora}", wait_until="networkidle")
        ok("8:00" in page.inner_text("body") or "20:00" in page.inner_text("body"), f"hora del recinto vista desde {zona}")
        ctx.close()


ejecutar("endurecimiento", correr)
