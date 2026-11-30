"""Fase 2.1 del pulido (Rol Cliente): checkout con Navbar y reloj, banner global de reserva activa, pagos sin
credenciales (503), botón secundario y plano reactivo del wizard B2B, bloqueo de solicitudes duplicadas, cambio de
contraseña que cierra otras sesiones y correo de facturación estricto.

Claro y oscuro, 375 y 1440 px, contra la base desechable de run.sh:  tests/e2e/run.sh fase21
"""
import json
import re
import subprocess
import time

from comun import BASE, PASSWORD, RAIZ, api, consola_limpia, contexto, ejecutar, foto, login, ok, tinker, codigo_correo

SCAN = re.search(r'SCAN = r"""(.*?)"""', open(__file__.replace("fase21.py", "visual.py"), encoding="utf-8").read(), re.S).group(1)
CLIENTE = "ricardoescobedopereda+cliente@gmail.com"
FISCALES = {"razon_social": "Eventos SA", "rfc": "EVE010101AB1", "regimen_fiscal": "601 General de Ley Personas Morales", "domicilio_fiscal": "Calle 1, CDMX",
            "codigo_postal_fiscal": "06000", "representante_legal": "Ana Lopez", "telefono_contacto": "5512345678", "correo_facturacion": "f@eventos.mx", "descripcion": "Conciertos de rock"}


def preparar(page, tema):
    page.add_init_script(f"try {{ if (!localStorage.getItem('kikiitick_tema')) localStorage.setItem('kikiitick_tema', '{tema}') }} catch (e) {{}}")


def sin_desborde(page, donde):
    ok(page.evaluate("() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1"), f"{donde}: sin desborde horizontal")


def contraste(page, donde, textos):
    r = page.evaluate(f"({SCAN})(false)")
    malos = [m for m in r["malos"] if any(t in m["texto"] or m["texto"] in t for t in textos)]
    ok(not malos, f"{donde}: contraste AA {malos[:3] if malos else ''}")


def artisan(*args):
    r = subprocess.run(["php", "artisan", *args], cwd=RAIZ, capture_output=True, text=True, timeout=90)
    return r.returncode, r.stdout + r.stderr


def crear_usuario(correo):
    tinker(f"App\\Models\\User::create(['nombre'=>'Persona Demo','correo'=>'{correo}','contrasena'=>'{PASSWORD}','rol'=>'cliente','correo_verificado_at'=>now()]); echo 'ok';")


def liberar_reservas():
    tinker("App\\Models\\AsientoEvento::where('estado','reservado')->whereNull('venta_id')->update(['estado'=>'disponible','reservado_por_usuario_id'=>null,'reservado_hasta'=>null]); echo 'ok';")


def reservar_por_api(page, n=2):
    """Reserva en el servidor SIN pasar por la interfaz (como si se hubiera hecho en otro dispositivo)."""
    ev = api(page, "GET", "/api/eventos")[1][0]
    mapa = api(page, "GET", f"/api/eventos/{ev['id']}/mapa")[1]
    libres = [a["id"] for a in mapa["asientos"] if a.get("tipo") == "asiento" and a.get("estatus") == "disponible"][:n]
    st, cuerpo = api(page, "POST", "/api/boletos/reservar", {"evento_id": ev["id"], "asiento_ids": libres})
    ok(st == 200, f"reserva por API ({st} {cuerpo})")
    return ev, libres


def fijar_expiracion(segundos):
    tinker(f"App\\Models\\AsientoEvento::where('estado','reservado')->update(['reservado_hasta'=>now()->addSeconds({segundos})]); echo 'ok';")


def flujo(browser):
    crear_usuario("otro.cliente@e2e.mx")
    for tema in ("claro", "oscuro"):
        for ancho in (375, 1440):
            et = f"{tema}/{ancho}"
            liberar_reservas()
            ctx, page = contexto(browser, ancho, 900 if ancho > 600 else 800)
            preparar(page, tema)
            login(page, CLIENTE)

            # ── F2-03 · banner global: la reserva hecha en el servidor aparece en cualquier pantalla pública ──
            ev, asientos = reservar_por_api(page, 2)
            for ruta in ("/", f"/evento/{ev['id']}", "/perfil", "/mis-boletos"):
                page.goto(f"{BASE}{ruta}", wait_until="networkidle")
                banner = page.locator('[data-testid="banner-reserva"]')
                banner.wait_for(timeout=8000)
                ok("2 asientos apartados" in banner.inner_text(), f"{ruta} [{et}]: el banner dice «2 asientos apartados»")
                ok(re.search(r"\d\d:\d\d", banner.inner_text()) is not None, f"{ruta} [{et}]: el banner muestra el reloj MM:SS")
                ok(page.locator('[data-testid="banner-continuar"]').get_attribute("href") == f"/checkout/{ev['id']}", f"{ruta} [{et}]: enlaza al pago del evento reservado")
                sin_desborde(page, f"{ruta} [{et}]")
            ok(page.get_by_text("asiento(s) apartado(s)").count() == 0, f"Evento [{et}]: ya no existe la barra ámbar propia")
            contraste(page, f"Banner [{et}]", ["Continuar al pago", "Tienes 2 asientos apartados"])
            if ancho == 1440 and tema == "claro":
                foto(page, "fase21-banner")

            # ── Otra pestaña/navegador: el banner sale tras iniciar sesión y retomar el pago funciona ──
            ctx2, page2 = contexto(browser, ancho, 900 if ancho > 600 else 800)
            preparar(page2, tema)
            login(page2, CLIENTE)
            page2.goto(f"{BASE}/", wait_until="networkidle")
            page2.locator('[data-testid="banner-reserva"]').wait_for(timeout=8000)
            page2.locator('[data-testid="banner-continuar"]').click()
            page2.wait_for_url(re.compile(r"/checkout/\d+"))
            page2.wait_for_selector('[data-testid="total"]', timeout=8000)
            ok(True, f"Checkout [{et}]: en una pestaña nueva el pago carga la reserva del servidor (no regresa al mapa)")

            # ── F2-01/F2-02 · checkout: Navbar, franja fija con stepper y reloj ──
            # En móvil el pago es una subvista: «Regresar» sustituye a la marca.
            movil = page2.viewport_size["width"] < 768
            ok(page2.locator("header").first.locator('[data-testid="regresar"]' if movil else '[data-testid="brand-logo"]').count() == 1, f"Checkout [{et}]: Navbar con la marca (escritorio) o el regreso (móvil)")
            ok(page2.locator('[data-testid="tema"]').count() == 1, f"Checkout [{et}]: interruptor de tema del Navbar")
            ok(page2.locator('[data-testid="banner-reserva"]').count() == 0, f"Checkout [{et}]: sin banner (ya tiene el reloj completo)")
            franja = page2.locator('[data-testid="franja-checkout"]')
            ok(page2.evaluate("() => getComputedStyle(document.querySelector('[data-testid=franja-checkout]')).position") == "sticky", f"Checkout [{et}]: la franja es fija (sticky)")
            ok(franja.locator('ol[aria-label="Progreso"]').count() == 1 and franja.locator('[role="timer"]').count() == 1, f"Checkout [{et}]: stepper y reloj en la misma franja")
            ok(re.fullmatch(r"0[0-4]:\d\d", franja.locator('[data-testid="digitos"]').inner_text()) is not None, f"Checkout [{et}]: dígitos MM:SS destacados")
            tam = page2.evaluate("() => parseFloat(getComputedStyle(document.querySelector('[data-testid=digitos]')).fontSize)")
            minimo = 18 if movil else 24   # en móvil el temporizador es una franja delgada
            ok(tam >= minimo, f"Checkout [{et}]: los dígitos miden ≥ {minimo} px ({tam:.0f})")
            ok(franja.locator('[data-testid="temporizador-reserva"]').get_attribute("data-fase") == "normal", f"Checkout [{et}]: fase normal con más de 2 min")
            sin_desborde(page2, f"Checkout [{et}]")
            if ancho == 1440 and tema == "claro":
                foto(page2, "fase21-checkout-normal")
            # El scroll no esconde la franja
            page2.mouse.wheel(0, 600)
            page2.wait_for_timeout(300)
            ok(franja.bounding_box()["y"] <= 70, f"Checkout [{et}]: la franja sigue visible al desplazarse")
            page2.evaluate("window.scrollTo(0, 0)")

            # Fases por segundos restantes: se acorta la reserva en el servidor y se recarga (el cliente usa los segundos del servidor)
            for segundos, fase in ((100, "ambar"), (40, "rojo")):
                fijar_expiracion(segundos)
                page2.reload(wait_until="networkidle")
                page2.wait_for_selector('[data-testid="temporizador-reserva"]', timeout=8000)
                ok(page2.locator('[data-testid="temporizador-reserva"]').get_attribute("data-fase") == fase, f"Checkout [{et}]: con ~{segundos} s la fase es {fase}")
                contraste(page2, f"Checkout {fase} [{et}]", ["Tu reserva expira en", franja.locator('[data-testid="digitos"]').inner_text()])
                if ancho == 1440 and tema == "claro":
                    foto(page2, f"fase21-checkout-{fase}")
            consola_limpia(page2, f"Checkout [{et}]")

            # ── F2-04 · sin credenciales «Pagar» responde 503 claro, sin ventas, y conserva la reserva ──
            fijar_expiracion(280)
            page2.reload(wait_until="networkidle")
            antes = tinker("echo App\\Models\\Venta::count();")
            page2.locator('[data-testid="pagar"]').click()
            alerta = page2.locator('[role="alert"]').first
            alerta.wait_for(timeout=8000)
            ok("no está disponible" in alerta.inner_text(), f"Pago [{et}]: mensaje claro sin credenciales «{alerta.inner_text()[:80]}»")
            ok(tinker("echo App\\Models\\Venta::count();") == antes, f"Pago [{et}]: no se creó ninguna venta")
            ok(page2.locator('[data-testid="total"]').count() == 1, f"Pago [{et}]: la reserva sigue en pantalla")
            st, cuerpo = api(page2, "GET", "/api/boletos/reserva-activa")
            ok(st == 200 and cuerpo["data"] is not None, f"Pago [{et}]: la reserva sigue vigente en el servidor")
            ctx2.close()

            # ── Al vencer: el banner desaparece y avisa ──
            fijar_expiracion(4)
            page.goto(f"{BASE}/", wait_until="networkidle")
            page.locator('[data-testid="banner-reserva"]').wait_for(timeout=8000)
            page.locator('[data-testid="banner-reserva"]').wait_for(state="detached", timeout=12000)
            ok(page.get_by_text("Tu reserva expiró").count() >= 1, f"Banner [{et}]: al vencer desaparece y avisa")
            consola_limpia(page, f"Banner [{et}]")
            ctx.close()

    # ── F2-04 · comandos (una sola vez) ──
    codigo, salida = artisan("kikiitick:pagos-diagnostico", "--sin-red")
    ok(codigo == 1 and "MERCADOPAGO_ACCESS_TOKEN: ausente" in salida, "pagos-diagnostico: sin token lo dice y sale con error")
    ok("SECRETO" not in salida, "pagos-diagnostico: sin secretos en la salida")
    liberar_reservas()
    ctx, page = contexto(browser)
    login(page, CLIENTE)
    ev, asientos = reservar_por_api(page, 1)
    venta = tinker(f"$u = App\\Models\\User::where('correo','{CLIENTE}')->first(); $u->forceFill(['telefono_verificado_at' => now()])->save(); echo app(App\\Services\\CompraService::class)->procesarCompra($u, {ev['id']}, [{asientos[0]}], 'oxxo')->id;")
    ok(venta.isdigit(), f"venta OXXO pendiente creada (#{venta})")
    codigo, salida = artisan("kikiitick:simular-pago", venta)
    ok(codigo == 1 and "--confirm" in salida, "simular-pago: exige --confirm")
    codigo, salida = artisan("kikiitick:simular-pago", venta, "--confirm")
    ok(codigo == 0 and "confirmada" in salida, f"simular-pago --confirm: confirma la venta ({salida.strip()[:60]})")
    page.goto(f"{BASE}/confirmacion/{venta}", wait_until="networkidle")
    page.wait_for_selector("text=/pagad|confirmad|Válido|boleto/i", timeout=8000)
    ok(tinker(f"echo App\\Models\\Venta::find({venta})->estatus_pago;") == "pagado", "la venta quedó pagada y la confirmación la muestra")
    ctx.close()

    # ── F2-05/F2-06 · wizard B2B: plano reactivo y botón secundario ──
    for tema in ("claro", "oscuro"):
        for ancho in (375, 1440):
            et = f"{tema}/{ancho}"
            correo = f"wizard{tema}{ancho}@e2e.mx"
            crear_usuario(correo)
            ctx, page = contexto(browser, ancho, 900 if ancho > 600 else 800)
            preparar(page, tema)
            login(page, correo)
            borrador = json.dumps({"datos": FISCALES, "recintos": [], "datosListos": True})
            page.evaluate("(b) => sessionStorage.setItem('kikiitick_solicitud_borrador', b)", borrador)
            page.goto(f"{BASE}/solicitud/nueva/recintos", wait_until="networkidle")
            tarjeta = page.locator('[data-testid="recinto"]').first
            tarjeta.wait_for()
            ok(tarjeta.locator("input").first.get_attribute("data-testid") == "aforo-maximo", f"Wizard [{et}]: el aforo máximo es el primer campo")
            ok(page.locator('input[max="26"]').is_disabled(), f"Wizard [{et}]: filas deshabilitadas hasta indicar el aforo")
            aforo = page.locator('[data-testid="aforo-maximo"]')
            aforo.fill("100")
            aforo.blur()
            page.locator('[data-testid="aforo-recinto"]').wait_for(timeout=5000)
            ok(page.locator('[data-testid="aforo-recinto"]').inner_text() == "100 de 100 asientos", f"Wizard [{et}]: al capturar el aforo se dibuja el plano sugerido (100 de 100)")
            filas = page.locator('input[max="26"]')
            filas.fill("4")
            page.wait_for_function("() => document.querySelector('[data-testid=aforo-recinto]').innerText === '80 de 100 asientos'", timeout=4000)
            ok(True, f"Wizard [{et}]: cambiar las filas redibuja el plano solo (80 de 100)")
            page.locator('input[max="40"]').fill("30")
            page.wait_for_function("() => document.querySelector('[data-testid=aforo-recinto]').innerText === '120 de 100 asientos'", timeout=4000)
            ok(page.locator('[data-testid="aviso-excede"]').is_visible(), f"Wizard [{et}]: 120 de 100 muestra el aviso de exceso")
            page.locator('[data-testid="ajustar-aforo"]').click()
            ok(page.locator('[data-testid="aforo-recinto"]').inner_text() == "100 de 100 asientos", f"Wizard [{et}]: «Ajustar al aforo» deja 100 de 100")
            ok(page.locator('input[max="26"]').input_value() == "4" and page.locator('input[max="40"]').input_value() == "30", f"Wizard [{et}]: conserva filas y columnas")
            # edición manual → el cambio de dimensiones pide confirmar y no pierde la edición
            celda = page.locator('[role="gridcell"]').nth(40)
            celda.click()
            page.locator('input[max="26"]').fill("5")
            page.locator('[data-testid="aviso-regenerar"]').wait_for(timeout=4000)
            ok("descartará los cambios manuales" in page.locator('[data-testid="aviso-regenerar"]').inner_text(), f"Wizard [{et}]: con ediciones manuales pide confirmar antes de regenerar")
            page.locator('[data-testid="mantener"]').click()
            ok(page.locator('[data-testid="aviso-regenerar"]').count() == 0, f"Wizard [{et}]: «Mantener plano actual» cierra el aviso")
            sin_desborde(page, f"Wizard [{et}]")

            # F2-05 · botón secundario con la misma altura que el principal
            volver = page.get_by_role("link", name=re.compile("Volver a datos fiscales"))
            enviar = page.get_by_role("button", name=re.compile("Enviar solicitud"))
            ok("btn-secondary" in (volver.get_attribute("class") or ""), f"Wizard [{et}]: «Volver a datos fiscales» usa btn-secondary")
            hv, he = volver.bounding_box()["height"], enviar.bounding_box()["height"]
            ok(abs(hv - he) <= 2, f"Wizard [{et}]: misma altura que «Enviar solicitud» ({hv:.0f} vs {he:.0f})")
            ok(volver.locator("svg").count() == 1, f"Wizard [{et}]: con icono ArrowLeft")
            contraste(page, f"Wizard [{et}]", ["Volver a datos fiscales", "Enviar solicitud", "Ajustar al aforo", "100 de 100 asientos", "Aforo máximo"])
            if ancho == 1440 and tema == "claro":
                foto(page, "fase21-wizard")
            consola_limpia(page, f"Wizard [{et}]")
            ctx.close()

    # ── F2-07 · una sola solicitud abierta, redirección y resumen ──
    correo = "duplicada@e2e.mx"
    crear_usuario(correo)
    ctx, page = contexto(browser, 1440, 900)
    login(page, correo)
    payload = {**FISCALES, "recintos": [{"nombre": "Arena Norte", "ubicacion": "CDMX", "ciudad": "Ciudad de Mexico", "capacidad_declarada": 100, "tipo_escenario": "frontal", "filas": 3, "columnas": 4}]}
    st, cuerpo = api(page, "POST", "/api/solicitud-organizador", payload)
    ok(st == 201, f"solicitud enviada ({st})")
    sid = cuerpo["solicitud"]["id"]
    st2, cuerpo2 = api(page, "POST", "/api/solicitud-organizador", payload)
    ok(st2 == 409 and cuerpo2.get("solicitud_id") == sid, f"el segundo envío es 409 e indica la solicitud #{sid}")
    for ruta in ("/solicitud/nueva", "/solicitud/nueva/recintos"):
        page.goto(f"{BASE}{ruta}", wait_until="networkidle")
        page.wait_for_url(re.compile(rf"/mis-solicitudes/{sid}"))
        ok("aviso=en-proceso" in page.url, f"{ruta}: la guardia lleva a «Mi solicitud» con aviso")
    ok("Ya tienes una solicitud en proceso" in page.locator('[data-testid="aviso-en-proceso"]').inner_text(), "Mi solicitud: banner informativo")
    resumen = page.locator('[data-testid="resumen-solicitud"]')
    ok("Eventos SA" in resumen.inner_text() and "EVE010101AB1" in resumen.inner_text(), "Mi solicitud: datos fiscales")
    ok("Conciertos de rock" in resumen.inner_text(), "Mi solicitud: descripción")
    ok(resumen.locator('[data-testid="resumen-recinto"]').count() == 1, "Mi solicitud: recinto enviado")
    resumen.locator("details summary").first.click()
    ok(resumen.locator('details [role="grid"]').first.is_visible(), "Mi solicitud: vista previa del plano")
    page.goto(f"{BASE}/mis-solicitudes", wait_until="networkidle")
    ok(page.locator('[data-testid="nueva-solicitud"]').count() == 0 and page.locator('[data-testid="solicitud-en-proceso"]').count() == 1, "Mis solicitudes: sin «Nueva solicitud» con una abierta")
    page.goto(f"{BASE}/mis-solicitudes/{sid}", wait_until="networkidle")
    page.locator('[data-testid="volver-inicio"]').click()
    page.wait_for_url(lambda u: u.rstrip("/") == BASE)
    ok(True, "«Volver al inicio» regresa a la cartelera")
    consola_limpia(page, "Solicitud duplicada")
    ctx.close()

    # ── F2-08 · cambio de contraseña cierra las otras sesiones; correo de facturación estricto ──
    crear_usuario("sesiones@e2e.mx")
    ctxa, pa = contexto(browser)
    ctxb, pb = contexto(browser)
    login(pa, "sesiones@e2e.mx")
    login(pb, "sesiones@e2e.mx")
    ok(api(pb, "GET", "/api/user")[0] == 200, "dos sesiones del mismo usuario activas")
    st, _ = api(pa, "PUT", "/api/user/contrasena", {"contrasena_actual": PASSWORD, "contrasena": "debil", "contrasena_confirmation": "debil"})
    ok(st == 422, f"contraseña débil → 422 ({st})")
    cambio = {"contrasena_actual": PASSWORD, "contrasena": "NuevaClave#2027", "contrasena_confirmation": "NuevaClave#2027"}
    ok(api(pa, "PUT", "/api/user/contrasena", cambio)[0] == 422, "sin código OTP no se cambia la contraseña")
    st, cuerpo = api(pa, "POST", "/api/perfil/codigo", {"proposito": "contrasena"})
    codigo = codigo_correo()
    ok(st == 200 and len(codigo) == 6 and codigo not in str(cuerpo), f"código enviado por correo y ausente de la respuesta ({st})")
    st, _ = api(pa, "PUT", "/api/user/contrasena", {**cambio, "codigo": codigo})
    ok(st == 200, f"cambio válido → 200 ({st})")
    ok(api(pa, "GET", "/api/user")[0] == 200, "la sesión que cambió la contraseña continúa")
    ok(api(pb, "GET", "/api/user")[0] == 401, "la otra sesión fue cerrada (RNF-09)")
    ctxa.close()
    ctxb.close()

    ctx, page = contexto(browser)
    login(page, CLIENTE)
    page.goto(f"{BASE}/perfil", wait_until="networkidle")
    page.click('[data-testid="opcion-fiscales"]')
    page.wait_for_function("() => document.querySelectorAll('select.field')[0] && document.querySelectorAll('select.field')[0].options.length > 1", timeout=10000)
    correo_f = page.locator('input[type="email"]').first
    correo_f.fill("a@gmail")
    form = correo_f.locator("xpath=ancestor::form")
    form.locator('button[type="submit"]').click()
    ok("correo completo" in page.inner_text("body"), "Perfil: «a@gmail» se rechaza con el mismo mensaje del registro")
    ctx.close()


ejecutar("fase21", flujo)
