"""T5.3 · Organizador de punta a punta.

Suscripción visible en Mis recintos → clonar y publicar una versión del plano → evento en el wizard de 3 pasos (tope de
7 boletos) → checklist → publicar (la comisión del evento es la pactada en la suscripción) → alta de cajero y de personal
de puerta → el cajero vende en POS con comisión $0.00.
"""
import base64
import os
import re
import tempfile

from comun import BASE, api, consola_limpia, contexto, ejecutar, foto, login, ok, tinker

ORGANIZADOR = "ricardoescobedopereda+organizador@gmail.com"


def flujo(browser):
    ctx, org = contexto(browser)
    login(org, ORGANIZADOR)

    # ── 1 · Mis recintos: suscripción real y sin alta libre de recintos ─────────────────────────────────────
    org.goto(f"{BASE}/organizador/recintos", wait_until="networkidle")
    org.wait_for_selector('[data-testid="suscripcion"]')
    sus = api(org, "GET", "/api/suscripcion")[1]["data"]
    ok(sus is not None and "$" in org.locator('[data-testid="suscripcion"]').inner_text(), "Mis recintos muestra la suscripción vigente con sus montos")
    ok(org.get_by_text(re.compile("crear recinto|nuevo recinto", re.I)).count() == 0, "no existe un botón para crear recintos libremente")
    ok(org.get_by_text("Solicitar ampliación").count() > 0, "ofrece «Solicitar ampliación» hacia el wizard B2B")
    teatros = api(org, "GET", "/api/organizador/teatros")[1]
    metropolitan = next(t for t in teatros if "Metrop" in t["nombre"])
    foto(org, "organizador-1-recintos")

    # ── 2 · Plano: clonar la versión congelada, editarla y publicarla ───────────────────────────────────────
    org.goto(f"{BASE}/organizador/recintos/{metropolitan['id']}/plano", wait_until="networkidle")
    org.wait_for_selector('[data-testid="conteo"]')
    ok(org.locator('[data-testid="bloqueado"]').count() == 1, "el plano con eventos está bloqueado para edición")
    org.locator('[data-testid="clonar"]').click()
    org.wait_for_selector('[data-testid="guardar"]', timeout=8000)
    ok(org.locator('[data-testid="bloqueado"]').count() == 0, "la versión clonada nace editable (borrador)")
    antes = int(re.search(r"(\d+) asientos", org.locator('[data-testid="conteo"]').inner_text()).group(1))
    org.get_by_role("radio", name="Vacío").click()
    celda = org.locator('[role="gridcell"][aria-label="Asiento"]').first
    celda.dispatch_event("pointerdown")
    celda.dispatch_event("pointerup")
    despues = int(re.search(r"(\d+) asientos", org.locator('[data-testid="conteo"]').inner_text()).group(1))
    ok(despues == antes - 1, f"pintar una celda actualiza el conteo ({antes} → {despues})")
    org.locator('[data-testid="guardar"]').click()
    org.wait_for_selector('[role="status"]:has-text("guardado")', timeout=8000)
    org.locator('[data-testid="publicar"]').click()
    org.wait_for_selector('[role="status"]:has-text("publicado")', timeout=8000)
    foto(org, "organizador-2-plano")

    # ── 3 · Evento: wizard de 3 pasos ───────────────────────────────────────────────────────────────────────
    org.goto(f"{BASE}/organizador/eventos/nuevo", wait_until="networkidle")
    org.wait_for_function("() => document.querySelectorAll('select.field')[1].options.length > 1", timeout=10000)
    org.get_by_label(re.compile("^Recinto")).select_option(label=metropolitan["nombre"])
    org.get_by_label(re.compile("^Título")).fill("Festival de Cierre E2E")
    org.get_by_label(re.compile("^Categoría")).select_option(index=1)
    org.get_by_label(re.compile("Fecha y hora")).fill("2099-06-01T20:00")
    org.get_by_label(re.compile("Máximo de boletos por persona")).fill("9")
    org.get_by_test_id("siguiente").click()
    ok(org.get_by_text("Entre 1 y 7 boletos por persona.").count() == 1, "el wizard rechaza más de 7 boletos por orden (R-06)")
    org.get_by_label(re.compile("Máximo de boletos por persona")).fill("7")
    # O-04: portada por archivo (PNG real: el servidor la reprocesa con GD) con vista previa inmediata.
    png = os.path.join(tempfile.mkdtemp(), "portada.png")
    with open(png, "wb") as fh:
        fh.write(base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=="))
    org.locator('[data-testid="archivo-imagen"]').set_input_files(png)
    org.wait_for_selector('[data-testid="previa-imagen"]')
    ok(True, "la portada elegida muestra su vista previa antes de enviar")
    org.get_by_test_id("siguiente").click()
    org.wait_for_url(re.compile(r"/organizador/eventos/\d+/zonas"), timeout=10000)
    eid = re.search(r"/eventos/(\d+)/zonas", org.url).group(1)

    img = api(org, "GET", "/api/organizador/eventos")[1]
    url_img = next(e["imagen_url"] for e in img if str(e["id"]) == eid)
    ok(url_img.startswith("/storage/eventos/"), f"la portada subida se guarda con ruta relativa ({url_img})")
    ok(org.evaluate("async (u) => (await fetch(u)).ok", url_img), "la portada guardada se sirve (storage:link)")

    # O-05: crear zona → cobertura → zona activa → asignar pendientes → editar sin perder la asignación.
    org.wait_for_selector('[data-testid="cobertura"]')
    ok("pendientes" in org.locator('[data-testid="cobertura-texto"]').inner_text(), "la cobertura muestra «X de Y asignadas · Z pendientes»")
    org.get_by_test_id("agregar-zona").click()
    org.get_by_test_id("zona-nombre").fill("General")
    org.get_by_test_id("zona-precio").fill("300")
    org.get_by_test_id("zona-guardar").click()
    org.wait_for_selector('[data-testid="zona"]', timeout=8000)
    org.get_by_test_id("asignar-pendientes").click()
    org.wait_for_selector('text=Todas las butacas tienen zona', timeout=8000)
    ok(org.locator('[data-testid="zona-de-fila"]:has-text("Sin zona")').count() == 0, "ninguna fila queda sin zona y cada una muestra su zona")
    org.get_by_test_id("zona-editar").first.click()
    org.get_by_test_id("zona-nombre").fill("General Plus")
    org.get_by_test_id("zona-guardar").click()
    org.wait_for_selector('[data-testid="zona"]:has-text("General Plus")', timeout=8000)
    ok(org.locator('text=Todas las butacas tienen zona').count() == 1, "editar la zona no pierde su asignación")
    ok(org.locator("text=/Cercan/").count() == 0, "ningún texto menciona «Cercanía»")
    org.get_by_role("link", name="Continuar a publicación").click()
    org.wait_for_selector('[data-testid="item"]')
    ok(org.locator('[data-testid="item"][data-ok="false"]').count() == 0, "la lista de verificación no tiene requisitos pendientes")
    foto(org, "organizador-3-checklist")
    org.get_by_test_id("publicar").click()
    org.wait_for_url(re.compile(r"/publicado"), timeout=10000)
    org.wait_for_selector('img[alt^="Código QR"]', timeout=8000)
    ok(org.locator('[data-testid="enlace"]').inner_text().endswith(f"/evento/{eid}"), "el evento publicado entrega su enlace público y QR")
    comision_evento = api(org, "GET", f"/api/eventos/{eid}/mapa")[1]["evento"]["comision_porcentaje"]
    ok(float(comision_evento) == float(sus["comision_porcentaje"]), f"el evento hereda el porcentaje pactado en la suscripción ({comision_evento} %)")
    foto(org, "organizador-4-publicado")

    # ── 4 · Cajero y personal de puerta ─────────────────────────────────────────────────────────────────────
    org.goto(f"{BASE}/organizador/taquillas", wait_until="networkidle")
    org.wait_for_selector('[data-testid="taquilla"]')
    sec = org.locator('section[aria-label="Cajeros"]')
    sec.get_by_label(re.compile("^Nombre")).fill("Cajero Prueba")
    sec.get_by_label(re.compile("^Correo")).fill("cajero.e2e@kikiitick.com")
    sec.locator("select").first.select_option(index=1)
    sec.get_by_test_id("crear").click()
    org.wait_for_selector('[data-testid="clave"]', timeout=8000)
    clave_cajero = re.search(r"<code[^>]*>([^<]+)</code>", org.locator('[data-testid="clave"]').inner_html()).group(1).strip()
    ok(len(clave_cajero) >= 8, "el alta del cajero entrega una contraseña temporal una sola vez")
    taq = tinker("echo App\\Models\\User::where('correo','cajero.e2e@kikiitick.com')->value('taquilla_id');")
    teatro_taq = tinker(f"echo App\\Models\\Taquilla::find({taq})->teatro_id;")
    org.goto(f"{BASE}/organizador/personal-acceso", wait_until="networkidle")
    sec = org.locator('section[aria-label="Validadores de puerta"]')
    sec.get_by_label(re.compile("^Nombre")).fill("Puerta Prueba")
    sec.get_by_label(re.compile("^Correo")).fill("puerta.e2e@kikiitick.com")
    sec.get_by_test_id("crear").click()
    org.wait_for_selector('[data-testid="clave"]', timeout=8000)
    clave_puerta = re.search(r"<code[^>]*>([^<]+)</code>", org.locator('[data-testid="clave"]').inner_html()).group(1).strip()
    ok(tinker("echo App\\Models\\User::where('correo','puerta.e2e@kikiitick.com')->value('rol');") == "acceso", "el personal de puerta nace con rol «acceso»")
    foto(org, "organizador-5-personal")
    consola_limpia(org, "organizador")

    # ── 5 · El cajero vende en POS sin comisión ─────────────────────────────────────────────────────────────
    # El evento recién publicado está en el recinto de la taquilla solo si coinciden; si no, se vende uno del recinto de la caja.
    evento_pos = eid if str(teatro_taq) == str(metropolitan["id"]) else None
    c_ctx, caj = contexto(browser)
    login(caj, "cajero.e2e@kikiitick.com", clave_cajero)
    caj.goto(f"{BASE}/pos", wait_until="networkidle")
    caj.wait_for_selector('[data-testid="evento"]')
    ctx_pos = api(caj, "GET", "/api/pos/contexto")[1]
    if evento_pos is None:
        evento_pos = str(ctx_pos["eventos"][0]["id"])
    ok(any(str(e["id"]) == evento_pos for e in ctx_pos["eventos"]), "el contexto del cajero incluye el evento de su recinto")
    caj.goto(f"{BASE}/pos/evento/{evento_pos}", wait_until="networkidle")
    caj.wait_for_selector('main button[aria-pressed="false"]:not([disabled])')
    caj.locator('main button[aria-pressed="false"]:not([disabled])').nth(5).dispatch_event("click")
    ok(caj.get_by_test_id("comision").inner_text() == "$0.00", "el POS muestra el cargo por servicio en $0.00 (R-01)")
    caj.locator("#rec").fill("5000")
    caj.locator("#mail").fill("cliente.mostrador@e2e.mx")
    caj.get_by_test_id("vender").click()
    caj.wait_for_selector('[data-testid="recibo"]', timeout=10000)
    ok("Cambio" in caj.get_by_test_id("recibo").inner_text(), "el comprobante imprimible incluye efectivo recibido y cambio")
    venta = tinker("echo App\\Models\\Venta::latest('id')->value('id');")
    ok(tinker(f"echo (float) App\\Models\\Venta::find({venta})->total_comisiones;") == "0", "la venta de mostrador se guardó con comisión 0")
    foto(caj, "organizador-6-pos")
    consola_limpia(caj, "pos")
    c_ctx.close()
    ctx.close()


ejecutar("organizador", flujo)
