"""T5.2 · Ciclo de vida B2B completo, con dos recintos y aprobación selectiva.

Solicitante: datos fiscales + documento + 2 recintos → Admin: cotiza por recinto → Solicitante: acepta → reporta pago con
comprobante → Admin: confirma el pago, aprueba UN recinto y rechaza el otro con motivo → solo se materializa el aprobado
y la suscripción nace con la renta recalculada (solo el recinto aprobado).
"""
import re

from comun import BASE, OUT, consola_limpia, contexto, ejecutar, foto, login, ok, tinker

CLIENTE = "ricardoescobedopereda+cliente@gmail.com"
ADMIN = "ricardoescobedopereda+admin@gmail.com"
RENTA_UNO, RENTA_DOS, COMISION = 1000, 500, 12   # COMISION: porcentaje del precio (RN-21, tope 12 %)


def flujo(browser):
    pdf = f"{OUT}/documento.pdf"
    with open(pdf, "wb") as f:
        f.write(b"%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n")

    # ── 1 · Solicitante: datos fiscales, documento y dos recintos ─────────────────────────────────────────────
    c_ctx, cli = contexto(browser)
    login(cli, CLIENTE)
    cli.goto(f"{BASE}/solicitud/nueva", wait_until="networkidle")
    cli.get_by_label(re.compile("Razón social")).fill("Eventos del Valle SA")
    cli.get_by_label(re.compile("^RFC")).fill("EVA010101AB1")
    cli.wait_for_function("() => document.querySelector('select.field').options.length > 1", timeout=10000)
    cli.get_by_label(re.compile("Régimen fiscal")).select_option(index=1)
    cli.get_by_label(re.compile("Domicilio fiscal")).fill("Av. Reforma 100")
    cli.get_by_label(re.compile("Código postal fiscal")).fill("06600")
    cli.get_by_label(re.compile("Representante legal")).fill("Ana Lopez")
    cli.get_by_label(re.compile("Teléfono")).fill("5512345678")
    cli.get_by_label(re.compile("Correo de facturación")).fill("facturas@valle.mx")
    cli.locator('input[type="file"]').nth(0).set_input_files(pdf)
    cli.get_by_role("button", name="Continuar a recintos").click()
    cli.wait_for_url(re.compile("/solicitud/nueva/recintos"), timeout=8000)
    for i, (nombre, tipo) in enumerate([("Foro Uno", "frontal"), ("Foro Dos", "centro")]):
        if i == 1:
            cli.get_by_role("button", name=re.compile("Agregar otro recinto")).click()
        cli.get_by_label(re.compile("Nombre del recinto")).nth(i).fill(nombre)
        cli.get_by_label(re.compile("^Ubicación")).nth(i).fill("Ciudad de México")
        cli.get_by_label(re.compile("Aforo máximo")).nth(i).fill("500")
        cli.get_by_label(re.compile("Aforo máximo")).nth(i).blur()   # el plano se propone y dibuja solo al capturar el aforo
        cli.get_by_label(re.compile("Tipo de escenario")).nth(i).select_option(tipo)
        cli.wait_for_timeout(600)   # el cambio de escenario redibuja con un debounce de 250 ms
    ok(cli.locator('[role="grid"]').count() == 2, "el solicitante dibujó el plano de 2 recintos")
    cli.get_by_role("button", name="Enviar solicitud").click()
    cli.locator('[data-testid="confirmar-envio-si"]').click()
    cli.wait_for_url(re.compile(r"/mis-solicitudes/\d+"), timeout=10000)
    sid = cli.url.rstrip("/").rsplit("/", 1)[1]
    cli.wait_for_selector('[data-testid="panel-pendiente"]')
    ok(cli.locator('[role="timer"]').count() > 0, "Mi solicitud muestra la cuenta regresiva del SLA")
    ok(tinker(f"echo App\\Models\\SolicitudDocumento::where('solicitud_id',{sid})->count();") == "1", "el documento quedó en el expediente")
    foto(cli, "saas-1-solicitud")

    # ── 2 · Admin: cotiza por recinto ────────────────────────────────────────────────────────────────────────
    a_ctx, adm = contexto(browser)
    login(adm, ADMIN)
    adm.goto(f"{BASE}/admin/solicitudes", wait_until="networkidle")
    adm.locator("tbody tr").first.click()
    adm.wait_for_url(re.compile(rf"/admin/solicitudes/{sid}"), timeout=8000)
    adm.wait_for_selector('[data-testid="recinto"]')
    ok(adm.locator('[data-testid="recinto"]').count() == 2, "el expediente muestra los 2 recintos con su plano")
    ok(adm.locator('[data-testid="documento"]').count() == 1, "el expediente lista el documento subido")
    # RN-27: sin los documentos requeridos verificados no se cotiza (la constancia se verifica en pantalla; los otros dos entran por la base).
    ok(adm.locator('[data-testid="cotizar"]').is_disabled(), "el cotizador espera la verificación de los documentos requeridos")
    for tipo in ("identificacion_oficial", "acta_constitutiva"):
        tinker(f"Storage::disk('local')->put('solicitudes/{sid}/{tipo}.pdf','%PDF-1.4'); App\\Models\\SolicitudDocumento::create(['solicitud_id'=>{sid},'tipo'=>'{tipo}','disco'=>'local','ruta'=>'solicitudes/{sid}/{tipo}.pdf','nombre_original'=>'{tipo}.pdf','mime'=>'application/pdf','tamano_bytes'=>8,'subido_por'=>1,'estatus'=>'verificado','verificado_at'=>now()]); echo 'ok';")
    adm.reload(wait_until="networkidle")
    adm.locator('[data-testid="documento"]', has_text="Constancia fiscal").locator('[data-testid="verificar"]').click()
    # RN-30: antes de cotizar se dictamina cada recinto (aprobar el 1.º, rechazar el 2.º con motivo).
    adm.wait_for_function("() => document.querySelector('[data-testid=contador-requisitos]').innerText === '3 de 3'")
    ok(adm.locator('[data-testid="cotizar"]').is_disabled(), "con documentos verificados pero recintos sin dictaminar no se cotiza (RN-30)")
    adm.locator('[data-testid="aprobar-recinto"]').nth(0).click()
    adm.wait_for_function("() => document.querySelectorAll('[data-testid=aprobar-recinto][aria-pressed=true]').length === 1")
    adm.locator('[data-testid="rechazar-recinto"]').nth(1).click()
    d0 = adm.locator('[role="dialog"]')
    d0.get_by_role("button", name="Rechazar recinto").click()
    ok(d0.count() == 1, "rechazar un recinto sin motivo no se envía")
    d0.locator("textarea, input[type=text]").first.fill("El plano supera el aforo contratado")
    d0.get_by_role("button", name="Rechazar recinto").click()
    adm.locator('[data-testid="motivo-recinto"]').wait_for(timeout=8000)
    adm.wait_for_function("() => !document.querySelector('[data-testid=cotizar]').disabled")
    adm.locator('[data-testid="cotizar"]').click()
    dlg = adm.locator('[role="dialog"]')
    dlg.locator('[data-testid="renta"]').nth(0).fill(str(RENTA_UNO))
    ok(dlg.locator('[data-testid="renta"]').count() == 1, "el cotizador solo lista el recinto aprobado")
    dlg.locator('[data-testid="comision"]').select_option("12")
    dlg.locator('[data-testid="clabe"]').fill("012180001234567899")
    dlg.locator('[data-testid="beneficiario"]').fill("KikiiTick SA de CV")
    ok(dlg.locator('[data-testid="total"]').inner_text().startswith("$1,160.00"), "el cotizador calcula total + IVA 16 % solo sobre lo aprobado ($1,160.00)")
    dlg.locator('[data-testid="enviar-cotizacion"]').click()
    adm.wait_for_selector('[role="dialog"]', state="detached", timeout=8000)
    foto(adm, "saas-2-cotizada")

    # ── 3 · Solicitante: acepta ──────────────────────────────────────────────────────────────────────────────
    cli.goto(f"{BASE}/mis-solicitudes/{sid}", wait_until="networkidle")
    cli.wait_for_selector('[data-testid="panel-cotizada"]')
    ok(cli.locator('[data-testid="total"]').inner_text().startswith("$1,160.00"), "el solicitante ve el desglose y el total con IVA de lo aprobado")
    cli.locator('[data-testid="aceptar"]').click()
    cli.locator('[data-testid="acepto-terminos"]').check()
    cli.locator('[data-testid="aceptacion-siguiente"]').click()
    caja = cli.locator('[data-testid="lienzo-firma"]').bounding_box()
    cli.mouse.move(caja["x"] + 30, caja["y"] + 90)
    cli.mouse.down()
    for dx, dy in ((80, 40), (140, 110), (200, 50), (260, 90)):
        cli.mouse.move(caja["x"] + dx, caja["y"] + dy, steps=4)
    cli.mouse.up()
    cli.wait_for_function("() => !document.querySelector('[data-testid=aceptacion-siguiente]').disabled")
    cli.locator('[data-testid="aceptacion-siguiente"]').click()
    cli.wait_for_selector('[data-testid="panel-pago"]')

    # ── 4 · Solicitante reporta su transferencia con comprobante ─────────────────────────────────────────────
    cli.locator('[data-testid="panel-pago"] input[type="file"]').set_input_files(pdf)
    cli.locator('[data-testid="reportar"]').click()
    cli.wait_for_selector('[data-testid="pago-reportado"]', timeout=8000)
    ok(tinker(f"echo App\\Models\\SolicitudDocumento::where('solicitud_id',{sid})->where('tipo','comprobante_pago')->count();") == "1", "el comprobante de pago quedó en el expediente")
    foto(cli, "saas-3-pago-reportado")

    # ── 5 · Admin confirma el pago y aprueba de forma selectiva ──────────────────────────────────────────────
    adm.goto(f"{BASE}/admin/solicitudes/{sid}", wait_until="networkidle")
    adm.locator('[data-testid="aprobar"]').wait_for()
    ok(adm.locator('[data-testid="aprobar"]').is_disabled(), "no se puede aprobar sin confirmar el pago")
    adm.locator('[data-testid="confirmar-pago"]').click()
    adm.wait_for_selector('[data-testid="pago-confirmado"]', timeout=8000)
    ok(adm.locator('[data-testid="total-aprobado"]').inner_text().startswith("$1,160.00"), "el total aprobado solo incluye el recinto aprobado en la revisión ($1,160.00)")
    adm.locator('[data-testid="aprobar"]').click()
    adm.wait_for_selector('[data-testid="aprobar"]', state="detached", timeout=8000)
    foto(adm, "saas-4-aprobada")

    # ── 6 · Verdad en la base ────────────────────────────────────────────────────────────────────────────────
    uid = tinker(f"echo App\\Models\\SolicitudOrganizador::find({sid})->usuario_id;")
    ok(tinker(f"echo App\\Models\\SolicitudOrganizador::find({sid})->estatus;") == "aprobada", "la solicitud quedó aprobada")
    ok(tinker(f"echo App\\Models\\Teatro::where('usuario_id',{uid})->pluck('nombre')->join(',');") == "Foro Uno", "solo se materializó el recinto aprobado (Foro Uno)")
    ok(tinker(f"echo App\\Models\\SolicitudRecinto::where('solicitud_id',{sid})->where('nombre','Foro Dos')->value('estatus_revision');") == "rechazado", "Foro Dos quedó rechazado con motivo")
    ok(tinker(f"echo (float) App\\Models\\Suscripcion::where('usuario_id',{uid})->value('monto_anual');") == str(RENTA_UNO), f"la suscripción nace con la renta recalculada (${RENTA_UNO})")
    ok(tinker(f"echo (float) App\\Models\\Suscripcion::where('usuario_id',{uid})->value('comision_porcentaje');") == str(COMISION), f"con la comisión pactada ({COMISION} %)")
    ok(tinker(f"echo App\\Models\\Suscripcion::where('usuario_id',{uid})->value('meses_contrato');") == "12", "y el contrato de 12 meses")
    ok(tinker(f"echo App\\Models\\User::find({uid})->rol;") == "organizador", "el solicitante pasó a rol organizador")
    consola_limpia(cli, "solicitante")
    consola_limpia(adm, "admin")
    c_ctx.close()
    a_ctx.close()


ejecutar("saas", flujo)
