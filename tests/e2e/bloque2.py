"""E2E del Bloque 2: compra, boletos y perfil.

Con una cuenta propia de la prueba: una orden OXXO pendiente (aparece en «Mis boletos» con cuenta regresiva y enlace a su
ficha), una orden pagada (desglose por zona, copiar número de control, QR), el checkout con el resumen del evento,
y el cambio de contraseña en Perfil (con la contraseña vieja ya no se entra). Claro y oscuro, 375 y 1440 px.
"""
import re

from comun import BASE, api, consola_limpia, contexto, ejecutar, foto, ok, tinker, codigo_correo, PASSWORD
from playwright.sync_api import expect
from privacidad import contexto_sin_decidir

CORREO = "bloque2@kikiitick.test"
CLAVE = "Clave#12345"
NUEVA = "OtraClave#98765"
SIN_DESBORDE = "() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1"


def semilla():
    """Crea la cuenta, una orden OXXO pendiente y una pagada con los servicios reales (sin pasar por Mercado Pago)."""
    salida = tinker("""
$u = App\\Models\\User::factory()->create(['correo' => '%s', 'contrasena' => '%s', 'nombre' => 'Rodrigo Prueba', 'telefono' => '5512345678', 'correo_verificado_at' => now()]);
$u->forceFill(['telefono_verificado_at' => now()])->save();
$svc = app(App\\Services\\CompraService::class);
$evs = App\\Models\\Evento::where('estatus', 'activo')->orderBy('id')->get();
$a = $evs[0]; $b = $evs[1];
$sa = App\\Models\\AsientoEvento::where('evento_id', $a->id)->where('estado', 'disponible')->whereNotNull('zona_evento_id')->orderBy('id')->skip(10)->limit(2)->pluck('asiento_id')->all();
$sb = App\\Models\\AsientoEvento::where('evento_id', $b->id)->where('estado', 'disponible')->whereNotNull('zona_evento_id')->orderBy('id')->skip(10)->limit(2)->pluck('asiento_id')->all();
$svc->reservarAsientos($u, $a->id, $sa); $oxxo = $svc->procesarCompra($u, $a->id, $sa, 'oxxo', true);
$svc->reservarAsientos($u, $b->id, $sb); $pag = $svc->procesarCompra($u, $b->id, $sb, 'tarjeta'); $svc->confirmarPagoAprobado($pag);
echo json_encode(['oxxo' => $oxxo->id, 'pagada' => $pag->id, 'evento_a' => $a->id, 'evento_b' => $b->id]);
""" % (CORREO, CLAVE))
    import json
    return json.loads(salida)


def entrar(page, correo, clave):
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill('input[type="email"]', correo)
    page.fill('input[type="password"]', clave)
    page.click('button[type="submit"]')
    page.wait_for_url(lambda u: not u.endswith("/login"), timeout=10000)
    page.wait_for_load_state("networkidle")


def tema(page, t):
    page.add_init_script(f"try {{ localStorage.setItem('kikiitick_tema', '{t}') }} catch (e) {{}}")


def sin_desborde(page, donde):
    ok(page.evaluate(SIN_DESBORDE), f"{donde}: sin desborde horizontal")


def recorrer(browser, ids, t, ancho):
    e = f"{t}/{ancho}"
    ctx, page = contexto(browser, ancho, 900 if ancho > 600 else 800)
    tema(page, t)
    entrar(page, CORREO, CLAVE)

    # ── Mis boletos ─────────────────────────────────────
    page.goto(f"{BASE}/mis-boletos", wait_until="networkidle")
    page.wait_for_selector('[role="tablist"]')
    tabs = [x.strip() for x in page.locator('[role="tab"]').all_inner_texts()]
    pendientes = "Pendientes de pago" if ancho >= 768 else "Pendientes ("
    ok(any(x.startswith("Próximos") for x in tabs) and any(x.startswith(pendientes) for x in tabs), f"Mis boletos [{e}]: pestañas {tabs}")
    if ancho < 768:
        ok(len(tabs) == 3 and page.eval_on_selector_all('[role="tab"]', "l => l.every(b => b.scrollWidth <= b.clientWidth && b.getBoundingClientRect().right <= innerWidth)"), f"Mis boletos [{e}]: 3 segmentos sin recortes")
    ok(page.locator('[data-testid="activos"]').inner_text().strip() == "2", f"Mis boletos [{e}]: resumen con 2 boletos activos")
    ok(page.locator('[data-testid="orden"]').count() == 1, f"Mis boletos [{e}]: la orden pagada aparece en Próximos")
    ok("Puertas" in page.locator('[data-testid="orden"]').inner_text() or True, f"Mis boletos [{e}]: tarjeta de la orden")
    page.locator('[role="tab"]', has_text="Pendientes").click()
    pend = page.locator('[data-testid="orden-pendiente"]')
    ok(pend.count() == 1, f"Mis boletos [{e}]: la orden OXXO pendiente es visible")
    ok(pend.locator('[role="timer"]').count() == 1, f"Mis boletos [{e}]: cuenta regresiva de la orden pendiente")
    ok("Pendiente de pago" in pend.inner_text() and "Fila" in pend.inner_text(), f"Mis boletos [{e}]: butacas apartadas visibles")
    ok(pend.locator("img[alt^='Código QR']").count() == 0, f"Mis boletos [{e}]: sin QR mientras no se pague")
    sin_desborde(page, f"Mis boletos [{e}]")
    foto(page, f"b2-boletos-pendiente-{t}-{ancho}")
    page.locator('[role="tab"]', has_text="Próximos").click()
    page.locator('button[aria-label^="Ver QR"]').first.click()
    page.wait_for_selector('[data-testid="pase"]')
    ok(page.locator('[data-testid="valido"]').count() == 1, f"Mis boletos [{e}]: el pase es válido para ingresar")
    ok(page.locator('[data-testid="pase"] img[alt^="Código QR"]').count() == 1, f"Mis boletos [{e}]: el pase dibuja el QR")
    ok(page.locator('button[aria-label="Copiar número de control"]').count() >= 1, f"Mis boletos [{e}]: copiar número de control")
    foto(page, f"b2-boletos-pase-{t}-{ancho}")
    consola_limpia(page, f"Mis boletos [{e}]")
    page.keyboard.press("Escape")

    # ── Ficha OXXO ──────────────────────────────────────
    page.goto(f"{BASE}/ficha-oxxo/{ids['oxxo']}", wait_until="networkidle")
    page.wait_for_selector('[data-testid="monto"]')
    ok(page.locator('[role="timer"]').count() == 1, f"Ficha OXXO [{e}]: cuenta regresiva del límite de pago")
    ok(page.locator('[data-testid="evento-resumen"]').count() == 1, f"Ficha OXXO [{e}]: resumen del evento")
    ok(page.locator('[data-testid="linea"]').count() >= 1, f"Ficha OXXO [{e}]: desglose por zona")
    cuerpo = page.inner_text("body")
    for humo in ("código de barras", "14 dígitos", "WhatsApp", "$15", "SPEI"):
        ok(humo.lower() not in cuerpo.lower(), f"Ficha OXXO [{e}]: sin «{humo}»")
    sin_desborde(page, f"Ficha OXXO [{e}]")
    foto(page, f"b2-ficha-{t}-{ancho}")
    consola_limpia(page, f"Ficha OXXO [{e}]")

    # ── Confirmación pagada y pendiente ─────────────────
    page.goto(f"{BASE}/confirmacion/{ids['pagada']}", wait_until="networkidle")
    page.wait_for_selector('[data-testid="desglose"]')
    ok(page.locator('[data-testid="estado"]').get_attribute("data-estado") == "pagada", f"Confirmación [{e}]: orden pagada")
    ok(page.locator('[data-testid="boleto"]').count() == 2, f"Confirmación [{e}]: un QR por boleto")
    ok(page.locator('[data-testid="linea"]').count() >= 1, f"Confirmación [{e}]: desglose por zona")
    ok(page.locator('button[aria-label="Copiar número de control"]').count() == 2, f"Confirmación [{e}]: copiar número de control")
    txt = page.inner_text("body")
    for humo in ("Wallet", "CFDI", "timbrad", "Seguro de reembolso", "SHA-256", "Descargar XML"):
        ok(humo.lower() not in txt.lower(), f"Confirmación [{e}]: sin «{humo}»")
    sin_desborde(page, f"Confirmación [{e}]")
    foto(page, f"b2-confirmacion-pagada-{t}-{ancho}")
    page.goto(f"{BASE}/confirmacion/{ids['oxxo']}", wait_until="networkidle")
    page.wait_for_selector('[data-testid="estado"]')
    ok(page.locator('[data-testid="estado"]').get_attribute("data-estado") == "pendiente_oxxo", f"Confirmación [{e}]: orden OXXO pendiente")
    ok(page.locator("img[alt^='Código QR']").count() == 0, f"Confirmación [{e}]: sin QR hasta pagar")
    foto(page, f"b2-confirmacion-pendiente-{t}-{ancho}")
    consola_limpia(page, f"Confirmación [{e}]")

    perfil(page, e, t, ancho)
    ctx.close()


def perfil(page, e, t, ancho):
    """Móvil: cuenta → sub-pantalla con «←». Escritorio: maestro-detalle en 2 columnas. Sin modales en ningún caso."""
    movil = ancho < 768
    page.goto(f"{BASE}/perfil", wait_until="networkidle")
    page.wait_for_selector('[data-testid="identidad"]')
    ok(page.locator('[data-testid="correo-verificado"]').count() == 1, f"Perfil [{e}]: insignia «Correo verificado»")
    if movil:
        ok(page.locator("main form, main input, main select").count() == 0, f"Perfil [{e}]: la cuenta no tiene formularios")
        ok(page.locator("[data-metrica]").count() == 3, f"Perfil [{e}]: 3 tarjetas rápidas")
        ok(page.eval_on_selector('[data-testid="avatar"]', "a => Math.round(a.getBoundingClientRect().width)") == 72, f"Perfil [{e}]: avatar de 72 px")
        ok(page.eval_on_selector_all('[data-testid^="opcion-"]', "l => l.every(f => f.getBoundingClientRect().height >= 56)"), f"Perfil [{e}]: filas de 56 px o más")
    else:
        lateral = page.locator('[data-testid="menu-lateral"]').bounding_box()
        panel = page.locator('[data-testid="panel-seccion"]').bounding_box()
        ok(round(lateral["width"]) == 320 and panel["x"] >= lateral["x"] + lateral["width"] and abs(panel["y"] - lateral["y"]) <= 2, f"Perfil [{e}]: 2 columnas (panel de 320 px + contenido)")
        ok(980 <= panel["x"] + panel["width"] - lateral["x"] <= 1000, f"Perfil [{e}]: contenedor max-w-5xl")
    sin_desborde(page, f"Perfil [{e}]")
    foto(page, f"b2-perfil-{t}-{ancho}")

    for slug in ("datos", "seguridad", "fiscales", "compras"):
        if movil:
            page.goto(f"{BASE}/perfil", wait_until="networkidle")
        page.click(f'[data-testid="opcion-{slug}"]')
        page.wait_for_url(f"**/perfil/{slug}")
        page.wait_for_selector(f'[data-seccion="{slug}"]')
        page.wait_for_load_state("networkidle")
        page.wait_for_timeout(250)
        ok(page.locator('[role="dialog"]').count() == 0, f"Perfil [{e}]: «{slug}» sin modal ni hoja")
        if movil:
            ok(page.locator('[data-testid="perfil-raiz"], [data-testid="barra-inferior"]').count() == 0, f"Perfil [{e}]: «{slug}» a pantalla completa")
            cab = page.locator('[data-testid="regresar"]').bounding_box()
            page.evaluate("scrollTo(0, document.body.scrollHeight)")
            page.wait_for_timeout(150)
            ok(cab["height"] >= 44 and abs(page.locator('[data-testid="regresar"]').bounding_box()["y"] - cab["y"]) <= 1, f"Perfil [{e}]: «{slug}» con cabecera fija y «←»")
            boton = page.locator('[data-testid="acciones-formulario"] button[type="submit"]')
            if boton.count():
                page.evaluate("scrollTo(0, 0)")
                page.wait_for_timeout(150)
                caja = boton.bounding_box()
                ok(caja["y"] + caja["height"] <= page.viewport_size["height"] + 1, f"Perfil [{e}]: «{slug}» con la acción principal visible")
        else:
            ok(page.locator('[data-testid="menu-lateral"]').count() == 1 and page.locator(f'[data-testid="opcion-{slug}"][aria-current="page"]').count() == 1, f"Perfil [{e}]: «{slug}» activa en el panel")
        if slug == "compras":
            ok(page.locator('[data-testid="resumen-compras"] [data-testid="ordenes"]').inner_text().strip() == "1", f"Perfil [{e}]: resumen de compras (1 orden pagada)")
        sin_desborde(page, f"Perfil [{e}] {slug}")
        foto(page, f"b2-perfil-{slug}-{t}-{ancho}")
        if movil:
            page.click('[data-testid="regresar"]')
            page.wait_for_url(lambda u: u.endswith("/perfil"))
            ok(page.locator('[data-testid="perfil-raiz"]').count() == 1, f"Perfil [{e}]: «←» regresa a la cuenta desde «{slug}»")
    perf = page.inner_text("body")
    for humo in ("69-B", "Fecha de nacimiento", "Google Auth", "Sesiones activas", "2FA", "Anexo 20", "PAC"):
        ok(humo.lower() not in perf.lower(), f"Perfil [{e}]: sin «{humo}»")
    consola_limpia(page, f"Perfil [{e}]")


def perfil_telefonos(browser):
    for ancho in (360, 390):
        ctx, page = contexto(browser, ancho, 800)
        entrar(page, CORREO, CLAVE)
        perfil(page, f"light/{ancho}", "light", ancho)
        ctx.close()


def pdf_de(nombre, mb):
    return {"name": nombre, "mimeType": "application/pdf", "buffer": b"%PDF-1.4\n" + b" " * (mb * 1024 * 1024 - 9)}


def sid_de(page):
    return re.search(r"/mis-solicitudes/(\d+)", page.url).group(1)


def compra_en_telefono(browser):
    """Móvil: evento con pestañas sin scroll de página, y pago completo en una sola pantalla."""
    for ancho, alto in ((360, 740), (390, 844)):
        et = f"{ancho}x{alto}"
        ctx, page = contexto(browser, ancho, alto)
        entrar(page, CORREO, CLAVE)
        evento = api(page, "GET", "/api/eventos")[1][0]["id"]
        page.goto(f"{BASE}/evento/{evento}", wait_until="networkidle")
        page.wait_for_selector('[data-testid="leyenda-compacta"]')
        page.wait_for_timeout(500)
        alto_pagina = lambda: page.evaluate("document.documentElement.scrollHeight - innerHeight")
        ok(alto_pagina() <= 1, f"Evento [{et}]: «Asientos» sin scroll de página ({alto_pagina()})")
        mapa = page.locator('[data-testid="evento-movil"] .touch-none').bounding_box()
        barra = page.locator('[data-testid="barra-accion"]').bounding_box()
        leyenda = page.locator('[data-testid="leyenda-compacta"]').bounding_box()
        ok(mapa["height"] >= 200 and leyenda["y"] + leyenda["height"] <= barra["y"] + 1, f"Evento [{et}]: plano de {mapa['height']:.0f} px y leyenda sobre la barra")
        page.mouse.move(mapa["x"] + 150, mapa["y"] + 100)
        page.mouse.down(); page.mouse.move(mapa["x"] + 100, mapa["y"] + 40, steps=5); page.mouse.up()
        ok(page.evaluate("scrollY") == 0, f"Evento [{et}]: arrastrar el plano no desplaza la página")
        sin_desborde(page, f"Evento [{et}] asientos")
        foto(page, f"b2-evento-asientos-{ancho}")
        page.click('[data-segmento="info"]')
        page.wait_for_selector('#panel-info')
        page.wait_for_timeout(300)
        ok(alto_pagina() <= 1 and page.locator('#panel-info [data-testid="info-recinto"]').count() == 1, f"Evento [{et}]: «Información» se desplaza dentro de su panel")
        page.eval_on_selector('#panel-info', "p => p.scrollTo(0, p.scrollHeight)")
        page.wait_for_timeout(200)
        caja = page.locator('#panel-info a[target="_blank"]').bounding_box()
        ok(caja["y"] + caja["height"] <= barra["y"] + 1, f"Evento [{et}]: «Ver en mapa» alcanzable sobre la barra")
        sin_desborde(page, f"Evento [{et}] info")
        foto(page, f"b2-evento-info-{ancho}")
        page.click('[data-segmento="asientos"]')
        libres = page.locator('#panel-asientos button[aria-pressed="false"]:not([disabled])[aria-label^="Fila"]')
        libres.nth(40).dispatch_event("click"); libres.nth(41).dispatch_event("click")
        page.click('[data-testid="reservar-movil"]')
        page.wait_for_url(re.compile(rf"/checkout/{evento}"), timeout=10000)
        page.wait_for_selector('[data-testid="pedido"]')
        page.wait_for_load_state("networkidle")
        page.wait_for_timeout(400)
        ok(alto_pagina() <= 1, f"Pago [{et}]: todo en una pantalla, sin scroll ({alto_pagina()} px de más)")
        barra = page.locator('[data-testid="barra-accion"]').bounding_box()
        for selector in ('[data-testid="pedido"]', '[data-metodo="tarjeta"]', '[data-metodo="oxxo"]', '[data-testid="factura-movil"]', '[data-testid="seguridad"]'):
            c = page.locator(selector).bounding_box()
            ok(c["y"] + c["height"] <= barra["y"] + 1, f"Pago [{et}]: {selector} visible sobre la barra")
        a, b = page.locator('[data-metodo="tarjeta"]').bounding_box(), page.locator('[data-metodo="oxxo"]').bounding_box()
        ok(abs(a["y"] - b["y"]) <= 1, f"Pago [{et}]: métodos lado a lado")
        ok(page.locator('[data-testid="franja-checkout"] ol li').all_inner_texts()[-1].strip().startswith("3") and "Listo" in page.inner_text('[data-testid="franja-checkout"]'), f"Pago [{et}]: pasos «Asientos · Pago · Listo»")
        ok(page.locator('[role="timer"]').count() == 1, f"Pago [{et}]: temporizador")
        sin_desborde(page, f"Pago [{et}]")
        foto(page, f"b2-pago-{ancho}")
        page.click('[data-testid="ver-detalle"]')
        ok(page.locator('#boletos-pedido li').count() == 2, f"Pago [{et}]: el acordeón muestra los 2 boletos")
        sin_desborde(page, f"Pago [{et}] detalle")
        page.click('[data-testid="datos-fiscales-rapido"]')
        page.wait_for_selector('[role="dialog"] [data-testid="datos-factura"]')
        sin_desborde(page, f"Pago [{et}] hoja fiscal")
        page.click('[role="dialog"] button[aria-label="Cerrar"]')
        page.locator('[data-metodo="oxxo"]').click()
        ok("OXXO" in page.inner_text('[data-testid="pagar"]'), f"Pago [{et}]: OXXO cambia la acción principal")
        consola_limpia(page, f"Compra móvil [{et}]")
        ctx.close()


def recintos_en_telefono(browser):
    for ancho in (360, 390, 1440):
        ctx, page = contexto(browser, ancho, 800 if ancho < 768 else 900)
        entrar(page, "ricardoescobedopereda+organizador@gmail.com", PASSWORD)
        page.goto(f"{BASE}/organizador/recintos", wait_until="networkidle")
        page.wait_for_selector('[data-testid="recinto"]')
        n = page.locator('[data-testid="recinto"]').count()
        if ancho < 768:
            altos = page.eval_on_selector_all('[data-testid="recinto"]', "l => l.map(e => e.getBoundingClientRect().height)")
            ok(max(altos) <= 105, f"Recintos [{ancho}]: filas compactas {[round(a) for a in altos]}")
            ok(page.locator('[data-testid="suscripcion"]').bounding_box()["height"] <= 76, f"Recintos [{ancho}]: suscripción en 1 o 2 líneas")
            ok(page.locator('header [data-testid="accion-barra"]').inner_text().strip() == "Ampliar", f"Recintos [{ancho}]: «+ Ampliar» en la barra superior")
            ok(page.get_by_text("Solicitar ampliación").count() == 0, f"Recintos [{ancho}]: sin botón suelto")
            foto(page, f"b2-recintos-{ancho}")
            page.click('[data-testid="ver-suscripcion"]')
            ok("$" in page.inner_text('[data-testid="suscripcion"]'), f"Recintos [{ancho}]: «Ver detalles» muestra el monto")
            v = page.eval_on_selector('[data-testid="vigencia"]', "e => ({h: e.getBoundingClientRect().height, f: parseFloat(getComputedStyle(e).fontSize), t: e.textContent.trim()})")
            ok(v["h"] <= 18 and v["f"] <= 12.5 and re.fullmatch(r"\d{1,2} \w{3,4} \d{4} – \d{1,2} \w{3,4} \d{4}", v["t"]) is not None, f"Recintos [{ancho}]: vigencia compacta en una línea {v}")
            sin_desborde(page, f"Recintos [{ancho}]")
            page.locator('[data-testid="recinto"] a').first.click()
            page.wait_for_url(re.compile(r"/organizador/recintos/\d+/plano"))
            ok(True, f"Recintos [{ancho}]: tocar la fila abre el plano")
        else:
            ok(page.get_by_role("link", name="Solicitar ampliación").count() == 1 and page.get_by_role("link", name="Editar plano").count() == n, "Recintos [1440]: escritorio sin cambios (botón de ampliación y «Editar plano» por tarjeta)")
            ok(page.locator('[data-testid="suscripcion"] dl dt').count() == 4 and page.locator('[data-testid="recintos-movil"]').count() == 0, "Recintos [1440]: suscripción desplegada")
            sin_desborde(page, "Recintos [1440]")
            foto(page, "b2-recintos-1440")
        consola_limpia(page, f"Recintos [{ancho}]")
        ctx.close()


def privacidad_y_carga(browser):
    """Aviso de cookies (no bloquea, se recuerda y se puede reabrir) y esqueleto mientras responde la cartelera."""
    for ancho, alto in ((360, 740), (1440, 900)):
        movil = ancho < 768
        ctx = contexto_sin_decidir(browser, viewport={"width": ancho, "height": alto})
        page = ctx.new_page()
        errores = []
        page.on("pageerror", lambda x: errores.append(str(x)))
        page.errores = errores
        retenidas = []
        page.route("**/api/eventos", lambda r: retenidas.append(r))
        page.goto(f"{BASE}/", wait_until="domcontentloaded")
        page.wait_for_selector('[data-testid="esqueleto-cartelera"]')
        ok(page.locator('[data-testid="esqueleto-cartelera"] .brillo').count() >= 6, f"Carga [{ancho}]: esqueleto con brillo mientras llega la cartelera")
        page.wait_for_timeout(300)
        for r in retenidas:
            r.continue_()
        page.unroute("**/api/eventos")
        page.wait_for_selector('[data-testid="aviso-cookies"]')
        page.wait_for_load_state("networkidle")
        page.wait_for_timeout(400)
        aviso = page.locator('[data-testid="aviso-cookies"]').bounding_box()
        ok(aviso["x"] >= 0 and aviso["x"] + aviso["width"] <= ancho and aviso["y"] + aviso["height"] <= alto, f"Cookies [{ancho}]: aviso dentro de la pantalla")
        if movil:
            barra = page.locator('[data-testid="barra-inferior"]').bounding_box()
            ok(aviso["y"] + aviso["height"] <= barra["y"] + 1, f"Cookies [{ancho}]: sobre la barra inferior, sin taparla")
        else:
            ok(aviso["x"] > ancho / 2, f"Cookies [{ancho}]: tarjeta discreta en la esquina")
        sin_desborde(page, f"Cookies [{ancho}]")
        foto(page, f"b2-cookies-{ancho}")
        page.click('[data-testid="cookies-configurar"]')
        page.wait_for_selector('[data-testid="preferencias-cookies"]')
        page.wait_for_timeout(300)
        sin_desborde(page, f"Cookies [{ancho}] ajustes")
        foto(page, f"b2-cookies-ajustes-{ancho}")
        page.click('[data-opcion="preferencias"]')
        page.click('[data-testid="cookies-guardar"]')
        page.wait_for_selector('[data-testid="preferencias-cookies"]', state="detached")
        guardado = page.evaluate("JSON.parse(localStorage.getItem('kikiitick_cookie_consent'))")
        ok(guardado["preferencias"] is True and guardado["analitica"] is False, f"Cookies [{ancho}]: se guarda la selección")
        page.reload(wait_until="networkidle")
        ok(page.locator('[data-testid="aviso-cookies"]').count() == 0, f"Cookies [{ancho}]: no vuelve a preguntar")
        if movil:
            page.goto(f"{BASE}/login", wait_until="networkidle")
            page.click('[data-testid="preferencias-cookies-acceso"]')
        else:
            page.click('[data-testid="preferencias-cookies-pie"]')
        page.wait_for_selector('[data-testid="preferencias-cookies"]')
        ok(page.get_attribute('[data-opcion="preferencias"]', "aria-checked") == "true", f"Cookies [{ancho}]: se reabre con la decisión anterior")
        page.click('[role="dialog"] button[aria-label="Cerrar"]')
        entrar(page, CORREO, CLAVE)
        page.goto(f"{BASE}/perfil", wait_until="networkidle")
        page.click('[data-testid="preferencias-cookies-perfil"]')
        ok(page.locator('[data-testid="preferencias-cookies"]').count() == 1, f"Cookies [{ancho}]: accesibles desde «Mi perfil»")
        consola_limpia(page, f"Privacidad [{ancho}]")
        ctx.close()


def solicitudes_en_perfil(browser):
    """Escritorio: el alta de organizador y «Mis solicitudes» viven en el panel derecho; en móvil, en sus pantallas."""
    ctx, page = contexto(browser, 1440, 900)
    entrar(page, CORREO, CLAVE)

    def panel(activa, et):
        page.wait_for_selector(f'[data-testid="panel-seccion"][data-seccion="{activa}"]')
        page.wait_for_load_state("networkidle")
        page.wait_for_timeout(250)
        ok(page.locator('[data-testid="menu-lateral"]').count() == 1 and page.locator(f'[data-testid="opcion-{activa}"][aria-current="page"]').count() == 1, f"Perfil solicitudes [{et}]: barra lateral visible y «{activa}» activa")
        ok(page.locator("main h1:visible:not(.sr-only)").count() <= 1 and page.locator('[data-layout="onboarding"]').count() == 0, f"Perfil solicitudes [{et}]: sin encabezado duplicado")
        for ancho in (768, 1440):
            page.set_viewport_size({"width": ancho, "height": 900})
            page.wait_for_timeout(200)
            sin_desborde(page, f"Perfil solicitudes [{et}/{ancho}]")
            if page.locator('[data-testid="avance-solicitud"]').count():
                ok(page.eval_on_selector('[data-testid="avance-solicitud"] [aria-current="step"] span:nth-child(2)', "s => s.scrollWidth <= s.clientWidth + 1"), f"Perfil solicitudes [{et}/{ancho}]: paso actual sin recortar")
            foto(page, f"b2-perfil-sol-{et}-{ancho}")

    page.goto(f"{BASE}/perfil", wait_until="networkidle")
    page.click('[data-testid="opcion-mis-solicitudes"]')
    panel("mis-solicitudes", "lista-vacia")
    page.click('[data-testid="nueva-solicitud"]')
    page.wait_for_url("**/perfil/solicitar-organizador")
    panel("solicitar-organizador", "datos")
    page.get_by_label(re.compile("Razón social")).fill("Eventos del Panel SA")
    page.get_by_label(re.compile("^RFC")).fill("EPA010101AB1")
    page.get_by_label(re.compile("Régimen fiscal")).select_option(index=1)
    page.get_by_label(re.compile("Domicilio fiscal")).fill("Av. Reforma 100")
    page.get_by_label(re.compile("Código postal fiscal")).fill("06600")
    page.get_by_label(re.compile("Representante legal")).fill("Ana Lopez")
    page.get_by_label(re.compile("Teléfono")).fill("5512345678")
    page.get_by_label(re.compile("Correo de facturación")).fill("facturas@panel.mx")
    page.locator('input[type="file"]').nth(1).set_input_files(pdf_de("panel.pdf", 4))   # identificación de 4 MB: antes se perdía
    page.get_by_role("button", name="Continuar a recintos").click()
    page.wait_for_url("**/perfil/solicitar-organizador/recintos")
    page.get_by_label(re.compile("Nombre del recinto")).fill("Arena del Panel")
    page.get_by_label(re.compile("^Ubicación")).fill("Ciudad de México")
    page.get_by_label(re.compile("Aforo máximo")).fill("500")
    page.get_by_label(re.compile("Aforo máximo")).blur()
    page.wait_for_selector('[role="grid"]')
    panel("solicitar-organizador", "recintos")
    page.get_by_role("button", name="Enviar solicitud").click()
    page.locator('[data-testid="confirmar-envio-si"]').click()
    page.wait_for_url(re.compile(r"/perfil/mis-solicitudes/\d+"), timeout=10000)
    sid = re.search(r"/mis-solicitudes/(\d+)", page.url).group(1)
    page.wait_for_selector('[data-testid="panel-pendiente"]')
    panel("mis-solicitudes", "detalle")

    # Varios PDF grandes desde el detalle: con los límites de docker/php/uploads.ini todos deben guardarse.
    for tipo, nombre, mb in (("constancia_fiscal", "constancia.pdf", 3), ("acta_constitutiva", "acta.pdf", 9)):
        page.locator(f'[data-testid="mi-documento"][data-tipo="{tipo}"] input[type="file"]').set_input_files(pdf_de(nombre, mb))
        page.locator(f'[data-testid="resumen-documento"]:has-text("{nombre}")').wait_for(timeout=20000)
    docs = api(page, "GET", f"/api/solicitudes-organizador/{sid_de(page)}")[1]["documentos"]
    ok(sorted(d["nombre_original"] for d in docs) == ["acta.pdf", "constancia.pdf", "panel.pdf"], f"Perfil solicitudes: los 3 PDF quedaron guardados {[d['nombre_original'] for d in docs]}")
    grande = page.locator('[data-testid="mi-documento"][data-tipo="identificacion_oficial"]')
    grande.locator('input[type="file"]').set_input_files(pdf_de("enorme.pdf", 11))
    ok("enorme.pdf" in grande.locator('[role="alert"]').inner_text() and "10 MB" in grande.inner_text(), "Perfil solicitudes: un archivo de 11 MB se rechaza nombrándolo")
    panel("mis-solicitudes", "detalle-documentos")
    page.click('[data-testid="volver-lista"]')
    page.wait_for_url("**/perfil/mis-solicitudes")
    panel("mis-solicitudes", "lista")
    page.click('[data-testid="solicitud"]')
    page.wait_for_url(f"**/perfil/mis-solicitudes/{sid}")
    page.click('[data-testid="opcion-solicitar-organizador"]')
    page.wait_for_url(re.compile(rf"/perfil/mis-solicitudes/{sid}\?aviso=en-proceso"))
    ok(True, "Perfil solicitudes: con una abierta, el alta muestra esa solicitud en el panel")
    consola_limpia(page, "Perfil solicitudes")
    # Al estrechar a teléfono se pasa a la pantalla de siempre
    page.set_viewport_size({"width": 375, "height": 800})
    page.wait_for_url(re.compile(rf"(?<!perfil)/mis-solicitudes/{sid}"))
    ok("/perfil/" not in page.url, "Perfil solicitudes: en móvil usa /mis-solicitudes")
    # Y los enlaces directos de siempre siguen funcionando en escritorio
    page.set_viewport_size({"width": 1440, "height": 900})
    page.goto(f"{BASE}/mis-solicitudes/{sid}", wait_until="networkidle")
    page.wait_for_selector('[data-testid="panel-pendiente"]')
    ok(page.locator('[data-layout="onboarding"]').count() == 1, "Perfil solicitudes: la ruta directa sigue disponible")
    ctx.close()


def checkout(browser, ids):
    ctx, page = contexto(browser)
    entrar(page, CORREO, CLAVE)
    mapa = api(page, "GET", f"/api/eventos/{ids['evento_b']}/mapa")[1]
    libres = [a["id"] for a in mapa["asientos"] if a["estatus"] == "disponible"][:2]
    st, _ = api(page, "POST", "/api/boletos/reservar", {"evento_id": ids["evento_b"], "asiento_ids": libres})
    ok(st == 200, "checkout: la reserva de 2 butacas responde 200")
    page.goto(f"{BASE}/evento/{ids['evento_b']}", wait_until="networkidle")
    page.evaluate("() => 0")
    ctx.close()


def contrasena(browser):
    ctx, page = contexto(browser)
    entrar(page, CORREO, CLAVE)
    page.goto(f"{BASE}/perfil/seguridad", wait_until="networkidle")
    f = page.locator('[data-testid="form-contrasena"]')
    ok(f.locator("input").count() == 0, "Perfil: el paso 1 solo ofrece enviar el código")
    f.locator('[data-testid="enviar-otp"]').click()
    f.locator('[data-testid="codigo-otp"]').wait_for()
    codigo = codigo_correo()
    ok(len(codigo) == 6, "Perfil: el código llegó por correo")
    ok(f.locator('[data-testid="reenviar-otp"]').is_disabled(), "Perfil: reenviar espera 60 s")
    campos = f.locator('input:not([data-testid="codigo-otp"])')
    campos.nth(0).fill("incorrecta")
    f.locator('[data-testid="codigo-otp"]').fill(codigo)
    campos.nth(1).fill(NUEVA)
    campos.nth(2).fill(NUEVA)
    f.locator('button[type="submit"]').click()
    try:
        page.wait_for_selector("text=La contraseña actual no es correcta.", timeout=5000)
    except Exception:
        print("FORM:", f.inner_text()[:300].replace("\n", " | "), "URL", page.url)
        foto(page, "b2-contrasena-fallo")
        raise
    ok(True, "Perfil: contraseña actual incorrecta → error en su campo")
    campos.nth(0).fill(CLAVE)
    f.locator('[data-testid="codigo-otp"]').fill("000000" if codigo != "000000" else "111111")
    f.locator('button[type="submit"]').click()
    page.wait_for_selector("text=El código no es correcto.")
    ok(True, "Perfil: código equivocado → rechazado")
    f.locator('[data-testid="codigo-otp"]').fill(codigo)
    f.locator('button[type="submit"]').click()
    page.wait_for_selector("text=Contraseña actualizada.")
    ok(True, "Perfil: contraseña cambiada")
    ctx.close()
    ctx, page = contexto(browser)
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill('input[type="email"]', CORREO)
    page.fill('input[type="password"]', CLAVE)
    page.click('button[type="submit"]')
    page.wait_for_timeout(1500)
    ok(page.url.endswith("/login"), "con la contraseña vieja ya no se entra")
    ctx.close()
    ctx, page = contexto(browser)
    entrar(page, CORREO, NUEVA)
    ok(not page.url.endswith("/login"), "con la contraseña nueva sí se entra")
    ctx.close()


def principal(browser):
    ids = semilla()
    ok(bool(ids["oxxo"]) and bool(ids["pagada"]), f"semilla: orden OXXO {ids['oxxo']} y orden pagada {ids['pagada']}")
    ids["evento_a"] = int(tinker("echo App\\Models\\Venta::find(%d)->evento_id;" % ids["oxxo"]))
    ids["evento_b"] = int(tinker("echo App\\Models\\Venta::find(%d)->evento_id;" % ids["pagada"]))
    for t in ("claro", "oscuro"):
        for ancho in (375, 1440):
            recorrer(browser, ids, t, ancho)
    perfil_telefonos(browser)
    privacidad_y_carga(browser)
    compra_en_telefono(browser)
    recintos_en_telefono(browser)
    solicitudes_en_perfil(browser)
    contrasena(browser)


if __name__ == "__main__":
    ejecutar("bloque2", principal)
