"""Fase 2.3 del pulido (Organizador y flujo B2B con RN-30): ampliación sin redocumentar, confirmación de envío, Enter
inerte, dictamen de recintos antes de cotizar, contrato leído antes de firmar, lista de eventos y Dashboard sin desborde.

Correr solo:  tests/e2e/run.sh fase23
"""
import re

from comun import BASE, api, consola_limpia, contexto, ejecutar, foto, login, ok, tinker

ORG = "ricardoescobedopereda+organizador@gmail.com"
ADMIN = "ricardoescobedopereda+admin@gmail.com"
SCAN = re.search(r'SCAN = r"""(.*?)"""', open(__file__.replace("fase23.py", "visual.py"), encoding="utf-8").read(), re.S).group(1)


def sin_desborde(page, donde):
    ok(page.evaluate("() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1"), f"{donde}: sin desborde horizontal")


def flujo(browser):
    ctxo, org = contexto(browser, 1440, 900)
    login(org, ORG)

    # ── Ampliación: datos fiscales heredados, sin documentos ──
    org.goto(f"{BASE}/solicitud/nueva", wait_until="networkidle")
    org.wait_for_selector('[data-testid="datos-vigentes"]', timeout=8000)
    ok(org.locator('[data-testid="docs-heredados"]').count() == 1, "Paso 1: avisa que los documentos legales están cubiertos")
    ok(org.locator('input[type="file"]').count() == 0, "Paso 1: una ampliación no pide documentos")
    foto(org, "fase23-paso1-heredado")
    org.get_by_role("button", name="Continuar a recintos").click()
    org.wait_for_url(re.compile(r"/solicitud/nueva/recintos"), timeout=8000)
    org.get_by_label(re.compile("Nombre del recinto")).fill("Foro de Ampliacion")
    org.get_by_label(re.compile("^Ubicación")).fill("Ciudad de México")
    org.get_by_label(re.compile("Aforo máximo")).fill("100")
    org.get_by_label(re.compile("Aforo máximo")).blur()
    org.wait_for_selector('[role="grid"]', timeout=5000)

    # Enter dentro de un campo NO envía ni abre la confirmación.
    org.get_by_label(re.compile("Nombre del recinto")).press("Enter")
    org.wait_for_timeout(400)
    ok(org.locator('[data-testid="confirmar-envio"]').count() == 0 and "/solicitud/nueva/recintos" in org.url, "Enter en un campo no envía la solicitud")
    org.get_by_role("button", name="Enviar solicitud").click()
    org.wait_for_selector('[data-testid="confirmar-envio"]')
    ok(org.locator('[data-testid="n-recintos"]').inner_text() == "1 recinto", "Confirmación: cuenta los recintos")
    ok("Foro de Ampliacion" in org.locator('[data-testid="confirmar-envio"]').inner_text(), "Confirmación: lista el recinto con sus asientos")
    ok(int(org.locator('[data-testid="total-asientos"]').inner_text().replace(",", "")) > 0, "Confirmación: total de asientos")
    foto(org, "fase23-confirmar-envio")
    org.get_by_role("button", name="Revisar de nuevo").click()
    org.wait_for_selector('[data-testid="confirmar-envio"]', state="detached", timeout=2000)   # la hoja sale con una transición
    ok(org.locator('[data-testid="confirmar-envio"]').count() == 0 and "/solicitud/nueva/recintos" in org.url, "«Revisar de nuevo» no envía")
    org.get_by_role("button", name="Enviar solicitud").click()
    org.locator('[data-testid="confirmar-envio-si"]').click()
    org.wait_for_url(re.compile(r"/mis-solicitudes/\d+"), timeout=10000)
    sid = re.search(r"/mis-solicitudes/(\d+)", org.url).group(1)

    # ── Admin: sin documentos que revisar; dictamina el recinto y cotiza ──
    ctxa, adm = contexto(browser, 1440, 900)
    login(adm, ADMIN)
    adm.goto(f"{BASE}/admin/solicitudes/{sid}", wait_until="networkidle")
    adm.wait_for_selector('[data-testid="documentos-heredados"]')
    ok("cubiertos por alta de organizador aprobada" in adm.locator('[data-testid="documentos-heredados"]').inner_text(), "Expediente: documentos cubiertos por el alta aprobada")
    ok(adm.locator('[data-testid="requisitos-cotizar"]').count() == 0, "Expediente: no hay requisitos documentales")
    ok(adm.locator('[data-testid="cotizar"]').is_disabled(), "Expediente: sin dictaminar el recinto no se cotiza")
    adm.locator('[data-testid="aprobar-recinto"]').first.click()
    adm.wait_for_function("() => !document.querySelector('[data-testid=cotizar]').disabled")
    ok("1 de 1" in adm.locator('[data-testid="contador-dictamen"]').inner_text(), "Expediente: el dictamen se refleja al instante")
    foto(adm, "fase23-expediente-ampliacion")
    adm.locator('[data-testid="cotizar"]').click()
    dlg = adm.locator('[role="dialog"]')
    dlg.locator('[data-testid="renta"]').first.fill("20000")
    dlg.locator('[data-testid="clabe"]').fill("012180001234567899")
    dlg.locator('[data-testid="beneficiario"]').fill("KikiiTick SA de CV")
    dlg.get_by_role("button", name="Enviar cotización").click()
    adm.wait_for_selector('[role="dialog"]', state="detached", timeout=8000)

    # ── Solicitante: lee el contrato antes de firmar; sin paso de identificación ──
    org.goto(f"{BASE}/mis-solicitudes/{sid}", wait_until="networkidle")
    org.locator('[data-testid="aceptar"]').click()
    ok(org.locator('[data-testid="texto-contrato"]').is_visible(), "Aceptación: el contrato se lee dentro del paso 1")
    ok(org.locator('[data-testid="aceptacion-siguiente"]').is_disabled(), "Aceptación: sin marcar el checkbox no se llega a la firma")
    ok(org.locator('[data-testid="aceptacion-cotizacion"] ol[aria-label="Progreso"] li').count() == 2, "Aceptación de ampliación: 2 pasos (sin identificación)")
    org.locator('[data-testid="acepto-terminos"]').check()
    org.locator('[data-testid="aceptacion-siguiente"]').click()
    ok(org.locator('[data-testid="lienzo-firma"]').is_visible(), "Aceptación: tras aceptar el contrato aparece la firma")
    sin_desborde(org, "Aceptación")
    ctxa.close()

    # ── Lista de eventos: búsqueda, vista y agrupación por recinto ──
    org.goto(f"{BASE}/organizador/eventos", wait_until="networkidle")
    org.wait_for_selector('[data-testid="barra-eventos"]')
    total = org.locator('[data-testid="evento"]').count()
    ok(org.locator('[data-testid="grupo-recinto"]').count() >= 1, "Eventos: agrupados por recinto")
    org.get_by_test_id("vista-cuadricula").click()
    ok(org.locator('[data-testid="evento"]').first.get_attribute("data-vista") == "cuadricula", "Eventos: vista de cuadrícula")
    org.reload(wait_until="networkidle")
    ok(org.locator('[data-testid="evento"]').first.get_attribute("data-vista") == "cuadricula", "Eventos: la vista se recuerda al recargar")
    org.get_by_test_id("buscar-eventos").fill("zzzz-no-existe")
    ok(org.locator('[data-testid="sin-resultados"]').count() == 1, "Eventos: sin coincidencias muestra «Limpiar filtros»")
    ok("q=zzzz" in org.url, "Eventos: la búsqueda vive en la URL")
    org.get_by_role("button", name="Limpiar filtros").click()
    ok(org.locator('[data-testid="evento"]').count() == total, "Eventos: limpiar restablece la lista")
    sin_desborde(org, "Eventos cuadrícula 1440")
    foto(org, "fase23-eventos")
    consola_limpia(org, "Organizador (fase 2.3)")
    consola_limpia(adm, "Admin (fase 2.3)")
    ctxo.close()

    # ── Dashboard y Eventos sin desborde de 320 a 1440 px, claro y oscuro ──
    tinker("App\\Models\\Evento::query()->limit(1)->update(['titulo' => str_repeat('Festival con un nombre larguisimo ', 3)]); echo 'ok';")
    for tema in ("claro", "oscuro"):
        for ancho in (320, 375, 768, 1024, 1280, 1440):
            ctx, page = contexto(browser, ancho, 900)
            page.add_init_script(f"try {{ localStorage.setItem('kikiitick_tema', '{tema}') }} catch (e) {{}}")
            login(page, ORG)
            for ruta in ("/organizador/dashboard", "/organizador/eventos"):
                page.goto(f"{BASE}{ruta}", wait_until="networkidle")
                page.wait_for_timeout(300)
                sin_desborde(page, f"{ruta} [{tema}/{ancho}]")
            ctx.close()


ejecutar("fase23", flujo)
