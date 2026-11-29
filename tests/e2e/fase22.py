"""Fase 2.2 del pulido (Admin y flujo legal B2B): revisión de documentos con rechazo y notificaciones, cotizador con
reglas RN-21/22/27, aceptación formal con firma, aclaraciones, rechazo con motivo y reaplicar, protección del admin.

Recorre el ciclo completo con dos sesiones (solicitante y administrador) y revisa desborde y contraste en claro/oscuro,
375 y 1440 px.  Correr solo:  tests/e2e/run.sh fase22
"""
import os
import re
import tempfile

from comun import BASE, PASSWORD, api, consola_limpia, contexto, ejecutar, foto, login, ok, tinker

SCAN = re.search(r'SCAN = r"""(.*?)"""', open(__file__.replace("fase22.py", "visual.py"), encoding="utf-8").read(), re.S).group(1)
ADMIN = "ricardoescobedopereda+admin@gmail.com"
CLIENTE = "b2b.legal@e2e.mx"
FISCALES = {"razon_social": "Eventos SA", "rfc": "EVE010101AB1", "regimen_fiscal": "601 General de Ley Personas Morales", "domicilio_fiscal": "Calle 1, CDMX",
            "codigo_postal_fiscal": "06000", "representante_legal": "Ana Lopez", "telefono_contacto": "5512345678", "correo_facturacion": "f@eventos.mx", "descripcion": "Conciertos de rock"}
CLABE = "012180001234567899"
TMP = tempfile.mkdtemp()


def archivo(nombre, contenido=b"%PDF-1.4 prueba"):
    ruta = os.path.join(TMP, nombre)
    with open(ruta, "wb") as f:
        f.write(contenido)
    return ruta


def sin_desborde(page, donde):
    ok(page.evaluate("() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1"), f"{donde}: sin desborde horizontal")


def contraste(page, donde, textos=None):
    r = page.evaluate(f"({SCAN})(false)")
    malos = [m for m in r["malos"] if textos is None or any(t in m["texto"] or m["texto"] in t for t in textos)]
    ok(not malos, f"{donde}: contraste AA {malos[:3] if malos else ''}")


def crear_usuario(correo):
    tinker(f"App\\Models\\User::create(['nombre'=>'Representante Legal','correo'=>'{correo}','contrasena'=>'{PASSWORD}','rol'=>'cliente','correo_verificado_at'=>now()]); echo 'ok';")


def doc_en_servidor(sid, tipo, estatus="pendiente"):
    tinker(f"Storage::disk('local')->put('solicitudes/{sid}/{tipo}.pdf', '%PDF-1.4 e2e'); "
           f"App\\Models\\SolicitudDocumento::create(['solicitud_id'=>{sid},'tipo'=>'{tipo}','disco'=>'local','ruta'=>'solicitudes/{sid}/{tipo}.pdf','nombre_original'=>'{tipo}.pdf','mime'=>'application/pdf','tamano_bytes'=>12,'subido_por'=>1,'estatus'=>'{estatus}']); echo 'ok';")


def fila_doc(page, texto):
    return page.locator('[data-testid="documento"]', has_text=texto)


def campana(page):
    return page.locator('button[aria-haspopup="menu"][aria-label^="Notificaciones"]')


def contador_campana(page):
    c = page.locator('[data-testid="contador-notificaciones"]')
    return int(c.inner_text().replace("+", "") or 0) if c.count() else 0


def esperar_campana(page, titulo, intentos=8):
    """La campana consulta al cargar: se recarga hasta que aparezca el aviso."""
    for _ in range(intentos):
        campana(page).click()
        if page.locator('[data-testid="notificacion"]', has_text=titulo).count():
            return True
        page.keyboard.press("Escape")
        page.reload(wait_until="networkidle")
        page.wait_for_timeout(300)
    return False


def dibujar_firma(page):
    c = page.locator('[data-testid="lienzo-firma"]')
    caja = c.bounding_box()
    x, y = caja["x"], caja["y"]
    page.mouse.move(x + 30, y + 90)
    page.mouse.down()
    for dx, dy in ((70, 40), (120, 110), (170, 50), (230, 100), (280, 60)):
        page.mouse.move(x + dx, y + dy, steps=4)
    page.mouse.up()


def flujo(browser):
    crear_usuario(CLIENTE)
    ctxa, adm = contexto(browser, 1440, 900)
    login(adm, ADMIN)
    ctxc, cli = contexto(browser, 1440, 900)
    login(cli, CLIENTE)

    # ── Alta de la solicitud (persona moral: RFC de 12 caracteres) ──
    st, cuerpo = api(cli, "POST", "/api/solicitud-organizador", {**FISCALES, "recintos": [{"nombre": "Arena Norte", "ubicacion": "CDMX", "ciudad": "Ciudad de Mexico", "capacidad_declarada": 100, "tipo_escenario": "frontal", "filas": 3, "columnas": 4}]})
    ok(st == 201, f"solicitud creada ({st})")
    sid = cuerpo["solicitud"]["id"]
    for tipo in ("constancia_fiscal", "identificacion_oficial", "acta_constitutiva"):
        doc_en_servidor(sid, tipo)

    # ── RN-27 + A-01: requisitos, verificación y rechazo con motivo ──
    adm.goto(f"{BASE}/admin/solicitudes/{sid}", wait_until="networkidle")
    adm.locator('[data-testid="requisitos-cotizar"]').wait_for()
    ok(adm.locator('[data-testid="contador-requisitos"]').inner_text() == "0 de 3", "Expediente: requisitos 0 de 3")
    boton = adm.locator('[data-testid="cotizar"]')
    ok(boton.is_disabled(), "Expediente: «Cotizar» bloqueado sin documentos verificados")
    ok("verifica los 3 documentos" in adm.locator("#motivo-cotizar").inner_text(), "Expediente: explica por qué está bloqueado")
    fila_doc(adm, "Constancia fiscal").locator('[data-testid="verificar"]').click()
    adm.wait_for_function("() => document.querySelector('[data-testid=contador-requisitos]').innerText === '1 de 3'")
    fila_doc(adm, "Identificación oficial").locator('[data-testid="verificar"]').click()
    adm.wait_for_function("() => document.querySelector('[data-testid=contador-requisitos]').innerText === '2 de 3'")
    ok(adm.locator('[data-testid="cotizar"]').is_disabled(), "Expediente: con 2 de 3 sigue bloqueado")

    fila_doc(adm, "Acta constitutiva").locator('[data-testid="rechazar"]').click()
    dialogo = adm.locator('[role="dialog"]')
    ok(dialogo.get_by_role("button", name="Rechazar documento").is_disabled(), "Rechazo de documento: sin motivo el botón está bloqueado")
    dialogo.locator("textarea").first.fill("Corta")
    ok("5 / 10 caracteres mínimos" in dialogo.locator('[data-testid="contador-motivo"]').inner_text(), "Rechazo de documento: contador en vivo N / 10")
    dialogo.locator("textarea").first.fill("El acta está incompleta, faltan páginas.")
    dialogo.get_by_role("button", name="Rechazar documento").click()
    try:
        fila_doc(adm, "Acta constitutiva").locator('[data-testid="motivo-documento"]').wait_for(timeout=8000)
    except Exception:
        foto(adm, "fase22-fallo-rechazo")
        raise AssertionError(f"el rechazo no se reflejó: alertas={adm.locator('[role=alert]').all_inner_texts()} dialogos={adm.locator('[role=dialog]').count()} filas={adm.locator('[data-testid=documento]').all_inner_texts()}")
    ok("faltan páginas" in adm.locator('[data-testid="motivo-documento"]').inner_text(), "Rechazo de documento: el motivo queda en la fila")

    # El solicitante lo ve en la campana y puede volver a subirlo
    cli.goto(f"{BASE}/mis-solicitudes/{sid}", wait_until="networkidle")
    ok(esperar_campana(cli, "Te devolvimos tu documento"), "Campana: el solicitante recibe «Te devolvimos tu documento»")
    ok(contador_campana(cli) >= 1, "Campana: contador de no leídas")
    foto(cli, "fase22-campana")
    cli.keyboard.press("Escape")
    cli.reload(wait_until="networkidle")
    devuelto = cli.locator('[data-testid="documento-devuelto"]')
    ok("faltan páginas" in devuelto.inner_text(), "Mi solicitud: el documento devuelto muestra el motivo")
    devuelto.locator('input[type="file"]').set_input_files(archivo("acta-nueva.pdf"))
    devuelto.locator('[data-testid="resubir"]').click()
    cli.wait_for_selector('[data-testid="documento-devuelto"]', state="detached", timeout=8000)
    ok(True, "Mi solicitud: tras volver a subirlo desaparece la alerta")

    adm.reload(wait_until="networkidle")
    ok(esperar_campana(adm, "resubió"), "Campana: el admin recibe el aviso de resubida")
    adm.keyboard.press("Escape")
    adm.reload(wait_until="networkidle")
    fila_doc(adm, "Acta constitutiva").locator('[data-testid="verificar"]').click()
    adm.wait_for_function("() => document.querySelector('[data-testid=contador-requisitos]').innerText === '3 de 3'")
    ok(adm.locator('[data-testid="cotizar"]').is_disabled(), "Expediente: con 3 de 3 documentos pero recintos sin dictaminar sigue bloqueado (RN-30)")
    ok("aprueba o rechaza" in adm.locator("#motivo-cotizar").inner_text(), "Expediente: pide dictaminar los recintos")
    adm.locator('[data-testid="aprobar-recinto"]').first.click()
    adm.wait_for_function("() => !document.querySelector('[data-testid=cotizar]').disabled")
    ok(adm.locator('[data-testid="cotizar"]').is_enabled(), "Expediente: documentos verificados y recintos dictaminados habilitan «Cotizar»")

    # ── A-03: cotizador profesional ──
    adm.locator('[data-testid="cotizar"]').click()
    adm.locator('[data-testid="renta"]').first.wait_for()
    renta = adm.locator('[data-testid="renta"]').first
    renta.click()
    renta.press_sequentially("150000", delay=30)
    ok(renta.input_value() == "150,000" and adm.evaluate("document.activeElement.dataset.testid") == "renta", f"Cotizador: separador de miles sin perder el foco ({renta.input_value()})")
    ok(adm.locator('[data-testid="subtotal"]').inner_text() == "$150,000.00 MXN", "Cotizador: la renta suma como número")
    ok(adm.locator('[data-testid="comision"]').input_value() == "6", "Cotizador: comisión por defecto 6 %")
    adm.locator('[data-testid="comision"]').select_option("otro")
    adm.locator('[data-testid="comision-otro"]').fill("13")
    adm.get_by_role("button", name="Enviar cotización").click()
    ok("mayor a 12 %" in adm.locator("#form-cotizar").inner_text(), "Cotizador: comisión > 12 % se rechaza en pantalla")
    adm.locator('[data-testid="comision-otro"]').fill("10")
    adm.locator('[data-testid="meses"]').select_option("otra")
    adm.locator('[data-testid="meses-otra"]').fill("31")
    adm.get_by_role("button", name="Enviar cotización").click()
    ok("máxima del contrato es de 30 meses" in adm.locator("#form-cotizar").inner_text(), "Cotizador: contrato > 30 meses se rechaza en pantalla")
    adm.locator('[data-testid="meses-otra"]').fill("30")
    adm.locator('[data-testid="clabe"]').fill("012180001234567890")
    adm.get_by_role("button", name="Enviar cotización").click()
    ok("dígito verificador" in adm.locator("#form-cotizar").inner_text(), "Cotizador: CLABE con dígito verificador inválido")
    adm.locator('[data-testid="clabe"]').fill(CLABE)
    adm.locator('[data-testid="beneficiario"]').fill("KikiiTick SA de CV")
    ok(adm.locator('[data-testid="banco"]').input_value() == "BBVA México", "Cotizador: el banco se sugiere por la CLABE")
    ok(adm.locator('[data-testid="referencia"]').inner_text() == f"KT-{int(sid):06d}", "Cotizador: referencia automática por folio")
    sin_desborde(adm, "Cotizador")
    foto(adm, "fase22-cotizador")
    adm.get_by_role("button", name="Enviar cotización").click()
    adm.wait_for_selector('[role="dialog"]', state="detached", timeout=8000)
    ok(True, "Cotizador: la cotización se envía")

    cli.goto(f"{BASE}/mis-solicitudes/{sid}", wait_until="networkidle")
    ok(esperar_campana(cli, "Tu cotización está lista"), "Campana: el solicitante recibe «Tu cotización está lista»")
    cli.keyboard.press("Escape")
    cli.reload(wait_until="networkidle")
    ok(cli.locator('[data-testid="comision"]').inner_text() == "10 % del precio" and cli.locator('[data-testid="meses"]').inner_text() == "30 meses", "Mi solicitud: comisión en % y contrato en meses")

    # ── A-04: aceptación formal ──
    cli.locator('[data-testid="aceptar"]').click()
    modal = cli.locator('[data-testid="aceptacion-cotizacion"]')
    ok(cli.locator('[data-testid="aceptacion-siguiente"]').is_disabled(), "Aceptación: sin términos no se avanza")
    cli.locator('[data-testid="acepto-terminos"]').check()
    sin_desborde(cli, "Aceptación paso 1")
    cli.locator('[data-testid="aceptacion-siguiente"]').click()
    ok(cli.locator('[data-testid="aceptacion-siguiente"]').is_disabled(), "Aceptación: sin firma no se avanza")
    dibujar_firma(cli)
    cli.wait_for_function("() => document.querySelector('[data-testid=aceptacion-siguiente]').disabled === false")
    foto(cli, "fase22-firma")
    ok(cli.locator('[data-testid="aceptacion-cotizacion"] ol[aria-label="Progreso"] li').count() == 2, "Aceptación: con la identificación ya verificada son 2 pasos (se omite adjuntarla)")
    cli.wait_for_function("() => document.querySelector('[data-testid=aceptacion-siguiente]').innerText.startsWith('Confirmar')")
    cli.locator('[data-testid="aceptacion-siguiente"]').click()
    cli.locator('[data-testid="panel-pago"]').wait_for(timeout=10000)
    ok(True, "Aceptación: se envía y la solicitud pasa a «contrato y pago»")
    cuenta = cli.locator('[data-testid="cuenta-pago"]')
    ok("012 180 00123456789 9" in cuenta.inner_text() and f"KT-{int(sid):06d}" in cuenta.inner_text(), "Mi solicitud: cuenta estructurada con referencia")
    ok(cuenta.locator('button[aria-label^="Copiar"]').count() == 5, "Mi solicitud: botón de copiar por dato y «copiar todo»")
    sin_desborde(cli, "Contrato y pago")

    # ── Admin: evidencia y confirmación de pago ──
    adm.goto(f"{BASE}/admin/solicitudes/{sid}", wait_until="networkidle")
    ok(esperar_campana(adm, "Una cotización fue aceptada"), "Campana: el admin recibe «Una cotización fue aceptada»")
    adm.keyboard.press("Escape")
    adm.reload(wait_until="networkidle")
    caja = adm.locator('[data-testid="aceptacion"]')
    caja.wait_for()
    ok(re.search(r"[0-9a-f]{16}", caja.inner_text()) is not None and "2026-11" in caja.inner_text(), "Expediente: huella y versión de términos")
    adm.locator('[data-testid="firma-previa"]').wait_for(timeout=8000)
    ok(adm.evaluate("() => document.querySelector('[data-testid=firma-previa]').naturalWidth") > 0, "Expediente: vista previa de la firma")
    foto(adm, "fase22-expediente-aceptacion")
    adm.locator('[data-testid="confirmar-pago"]').click()
    adm.locator('[data-testid="pago-confirmado"]').wait_for(timeout=8000)
    ok(True, "Expediente: con firma e identificación verificada se confirma el pago")

    # ── Aclaraciones ──
    cli.goto(f"{BASE}/mis-solicitudes/{sid}", wait_until="networkidle")
    cli.locator('[data-testid="mensaje-texto"]').fill("¿La referencia va en el concepto de la transferencia?")
    cli.locator('[data-testid="enviar-mensaje"]').click()
    cli.locator('[data-testid="mensaje"]').first.wait_for()
    adm.goto(f"{BASE}/admin/solicitudes/{sid}", wait_until="networkidle")
    ok(esperar_campana(adm, "Tienes una aclaración nueva"), "Campana: el admin recibe la aclaración")
    adm.keyboard.press("Escape")
    adm.reload(wait_until="networkidle")
    ok("referencia va en el concepto" in adm.locator('[data-testid="aclaraciones"]').inner_text(), "Aclaraciones: el admin ve el mensaje del solicitante")
    adm.locator('[data-testid="mensaje-texto"]').fill("Sí, incluye la referencia en el concepto.")
    adm.locator('[data-testid="enviar-mensaje"]').click()
    adm.wait_for_function("() => document.querySelectorAll('[data-testid=mensaje]').length === 2")
    cli.reload(wait_until="networkidle")
    ok(esperar_campana(cli, "Tienes una aclaración nueva"), "Campana: el solicitante recibe la respuesta")
    cli.keyboard.press("Escape")
    consola_limpia(adm, "Admin (flujo legal)")
    consola_limpia(cli, "Solicitante (flujo legal)")

    # ── A-02: rechazo con motivo, aviso y «Volver a aplicar» ──
    crear_usuario("rechazado@e2e.mx")
    ctxr, rec = contexto(browser, 1440, 900)
    login(rec, "rechazado@e2e.mx")
    st, c2 = api(rec, "POST", "/api/solicitud-organizador", {**FISCALES, "recintos": [{"nombre": "Foro Sur", "ubicacion": "CDMX", "ciudad": "Texcoco", "capacidad_declarada": 80, "tipo_escenario": "frontal", "filas": 3, "columnas": 4}]})
    sid2 = c2["solicitud"]["id"]
    adm.goto(f"{BASE}/admin/solicitudes/{sid2}", wait_until="networkidle")
    adm.get_by_role("button", name="Rechazar solicitud").click()
    d = adm.locator('[role="dialog"]')
    d.get_by_role("button", name="Rechazar").last.click()
    ok(d.count() == 1, "Rechazo de solicitud: sin motivo no se envía")
    d.locator("textarea, input[type=text]").first.fill("El aforo declarado no coincide con el plano.")
    d.get_by_role("button", name="Rechazar").last.click()
    adm.locator('[data-testid="rechazo"]').wait_for(timeout=8000)
    rec.goto(f"{BASE}/mis-solicitudes/{sid2}", wait_until="networkidle")
    ok(esperar_campana(rec, "no continuó"), "Campana: el solicitante recibe el rechazo")
    rec.keyboard.press("Escape")
    rec.reload(wait_until="networkidle")
    ok("El aforo declarado no coincide" in rec.locator('[data-testid="motivo"]').inner_text(), "Mi solicitud: motivo exacto del rechazo")
    rec.locator('[data-testid="volver-a-aplicar"]').click()
    rec.wait_for_url(re.compile(r"/solicitud/nueva$"))
    ok(rec.get_by_label(re.compile("Razón social")).input_value() == "Eventos SA", "Volver a aplicar: datos fiscales precargados")
    rec.get_by_role("button", name="Continuar a recintos").click()
    rec.wait_for_url(re.compile(r"/solicitud/nueva/recintos"))
    ok(rec.get_by_label(re.compile("Nombre del recinto")).first.input_value() == "Foro Sur", "Volver a aplicar: recinto precargado")
    ok(rec.locator('[role="grid"]').count() == 1, "Volver a aplicar: el plano se conserva")
    ctxr.close()

    # ── A-05 / O-01: administradores protegidos y menú limpio ──
    adm.goto(f"{BASE}/admin/usuarios", wait_until="networkidle")
    fila_admin = adm.locator("tbody tr", has_text=ADMIN)
    ok(fila_admin.locator('[data-testid="cuenta-protegida"]').count() == 1 and fila_admin.locator("button").count() == 0, "Usuarios: la fila del admin no ofrece acciones destructivas")
    otro = adm.locator("tbody tr", has_text="b2b.legal@e2e.mx")
    ok(otro.locator("button").count() == 3, "Usuarios: los demás roles conservan sus acciones")
    admin_id = tinker(f"echo App\\Models\\User::where('correo','{ADMIN}')->value('id');")
    st, cuerpo = api(adm, "PUT", f"/api/admin/usuarios/{admin_id}/rol", {"rol": "cliente"})
    ok(st == 403 and cuerpo.get("codigo") == "admin_protegido", f"API: degradar a un admin → 403 ({st})")
    st, _ = api(adm, "DELETE", f"/api/admin/usuarios/{admin_id}")
    ok(st == 403, f"API: eliminar a un admin → 403 ({st})")
    adm.locator('button[aria-label="Menú de perfil"]').click()
    items = [t.strip() for t in adm.locator('[role="menu"] [role="menuitem"]').all_inner_texts()]
    ok(items == ["Mi perfil", "Solicitudes", "Usuarios", "Bitácora de auditoría", "Explorar cartelera", "Cerrar sesión"], f"Menú del admin: solo Administración y Cuenta {items}")
    adm.keyboard.press("Escape")
    ctxa.close()
    ctxc.close()

    # ── Responsivo y contraste: pantallas clave en claro/oscuro, 375 y 1440 ──
    for tema in ("claro", "oscuro"):
        for ancho in (375, 1440):
            et = f"{tema}/{ancho}"
            for rol_correo, rutas in ((ADMIN, [f"/admin/solicitudes/{sid}", "/admin/usuarios"]), (CLIENTE, [f"/mis-solicitudes/{sid}", "/contrato-organizadores"])):
                ctx, page = contexto(browser, ancho, 900 if ancho > 600 else 800)
                page.add_init_script(f"try {{ localStorage.setItem('kikiitick_tema', '{tema}') }} catch (e) {{}}")
                login(page, rol_correo)
                for ruta in rutas:
                    page.goto(f"{BASE}{ruta}", wait_until="networkidle")
                    page.wait_for_timeout(400)
                    sin_desborde(page, f"{ruta} [{et}]")
                    contraste(page, f"{ruta} [{et}]")
                    if ancho == 1440 and tema == "claro" and "usuarios" in ruta:
                        foto(page, "fase22-usuarios")
                if ancho == 375:
                    campana(page).click()
                    sin_desborde(page, f"campana abierta [{et}]")
                    box = page.locator('[role="menu"]').bounding_box()
                    ok(box and box["x"] >= 0 and box["x"] + box["width"] <= ancho, f"campana [{et}]: el panel cabe en la pantalla")
                ctx.close()


ejecutar("fase22", flujo)
