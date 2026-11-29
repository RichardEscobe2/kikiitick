"""Fase 1 del pulido (Público y Auth): tema global, Navbar sin buscador, «Explorar», cartelera ↔ «Ver menos»,
ojito de contraseña, correo con dominio (RN-24), panel de éxito del OTP con cuenta regresiva y botón de regreso.

Claro y oscuro, 375 y 1440 px, contra la base desechable de run.sh:  tests/e2e/run.sh fase1
"""
import re
import time

from comun import BASE, PASSWORD, api, consola_limpia, contexto, ejecutar, foto, ok, tinker

SCAN = re.search(r'SCAN = r"""(.*?)"""', open(__file__.replace("fase1.py", "visual.py"), encoding="utf-8").read(), re.S).group(1)
CLAVE = "Segura#2026"


def preparar(page, tema):
    page.add_init_script(f"try {{ if (!localStorage.getItem('kikiitick_tema')) localStorage.setItem('kikiitick_tema', '{tema}') }} catch (e) {{}}")


def es_oscuro(page):
    return page.evaluate("() => document.documentElement.classList.contains('dark')")


def sin_desborde(page, donde):
    ok(page.evaluate("() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1"), f"{donde}: sin desborde horizontal")


def contraste(page, donde, textos):
    """Ningún texto de `textos` queda bajo AA (se mide con el mismo escáner que visual.py)."""
    r = page.evaluate(f"({SCAN})(false)")
    malos = [m for m in r["malos"] if any(t in m["texto"] or m["texto"] in t for t in textos)]
    ok(not malos, f"{donde}: contraste AA {malos[:3] if malos else ''}")


def registrar(page, correo):
    page.goto(f"{BASE}/registro", wait_until="networkidle")
    try:
        page.get_by_label(re.compile("Nombre completo")).wait_for(timeout=8000)
    except Exception:
        raise AssertionError(f"el formulario de registro no apareció: url={page.url} cuerpo={page.inner_text('body')[:200]!r}")
    page.get_by_label(re.compile("Nombre completo")).fill("Persona de Prueba")
    page.get_by_label(re.compile("Correo electrónico")).fill(correo)
    page.locator('input[autocomplete="new-password"]').nth(0).fill(CLAVE)
    page.locator('input[autocomplete="new-password"]').nth(1).fill(CLAVE)
    page.get_by_test_id("acepta-terminos").check()
    page.get_by_role("button", name=re.compile("Crear cuenta")).click()
    page.wait_for_url(re.compile("verificar-codigo"), timeout=10000)
    codigo = tinker(f"echo App\\Models\\User::where('correo','{correo}')->value('codigo_verificacion');")
    for i, d in enumerate(codigo, 1):
        page.locator(f'input[aria-label="Dígito {i} del código"]').fill(d)


def ampliar_cartelera():
    """La semilla trae 4 eventos; «Ver toda la cartelera» solo aparece con más de 4 → se duplican 3 con sus zonas."""
    tinker("foreach (App\\Models\\Evento::take(3)->get() as $e) { $n = $e->replicate(); $n->titulo = $e->titulo.' (extra)'; $n->save(); "
           "foreach (App\\Models\\ZonaEvento::where('evento_id',$e->id)->get() as $z) { $c = $z->replicate(); $c->evento_id = $n->id; $c->save(); } } echo 'ok';")


def flujo(browser):
    ampliar_cartelera()
    for tema in ("claro", "oscuro"):
        for ancho in (375, 1440):
            et = f"{tema}/{ancho}"
            ctx, page = contexto(browser, ancho, 900 if ancho > 600 else 800)
            preparar(page, tema)

            # F1-01 · el interruptor de tema está en todas las pantallas públicas, sin sesión
            for ruta in ("/", "/login", "/registro", "/solicitud/nueva"):
                page.goto(f"{BASE}{ruta}", wait_until="networkidle")
                tg = page.locator('[data-testid="tema"]')
                ok(tg.count() == 1 and tg.is_visible(), f"{ruta} [{et}]: un interruptor de tema visible")
                ok(es_oscuro(page) == (tema == "oscuro"), f"{ruta} [{et}]: tema {tema} aplicado")
                # F1-02 · sin buscador en el Navbar
                ok(page.locator('header [role="search"], header input[type="search"]').count() == 0, f"{ruta} [{et}]: el Navbar no tiene buscador")
                sin_desborde(page, f"{ruta} [{et}]")

            page.goto(f"{BASE}/", wait_until="networkidle")
            antes = es_oscuro(page)
            page.locator('[data-testid="tema"]').click()
            ok(es_oscuro(page) != antes, f"Home [{et}]: el interruptor cambia el tema")
            page.reload(wait_until="networkidle")
            ok(es_oscuro(page) != antes, f"Home [{et}]: el tema persiste al recargar")
            page.goto(f"{BASE}/login", wait_until="networkidle")
            ok(es_oscuro(page) != antes, f"Login [{et}]: el tema persiste en otra pantalla")
            page.locator('[data-testid="tema"]').click()   # vuelve al original
            ok(page.get_by_role("button", name=re.compile("Cambiar a modo")).count() >= 1, f"Login [{et}]: el interruptor tiene nombre accesible")

            # F1-02 · un solo buscador en Home; «Explorar» en la barra móvil
            page.goto(f"{BASE}/", wait_until="networkidle")
            ok(page.locator('[role="search"]').count() == 1, f"Home [{et}]: exactamente un buscador (el del Hero)")
            if ancho < 600:
                barra = page.locator("nav.fixed")
                ok("Explorar" in barra.inner_text() and "Discover" not in barra.inner_text(), f"Home [{et}]: la barra inferior dice «Explorar»")

            # F1-03 · cartelera ↔ «Ver menos»
            alternar = page.locator('[data-testid="alternar-cartelera"]')
            ok(alternar.count() == 1 and alternar.inner_text().strip() == "Ver toda la cartelera", f"Home [{et}]: «Ver toda la cartelera» visible")
            n0 = page.locator("#rejilla-destacados > *").count()
            alternar.click()
            ok(alternar.inner_text().strip() == "Ver menos" and alternar.get_attribute("aria-expanded") == "true", f"Home [{et}]: pasa a «Ver menos» con aria-expanded")
            ok(page.locator("#rejilla-destacados > *").count() > n0, f"Home [{et}]: muestra más eventos")
            alternar.click()
            page.wait_for_timeout(600)
            ok(alternar.inner_text().strip() == "Ver toda la cartelera" and page.locator("#rejilla-destacados > *").count() == n0, f"Home [{et}]: «Ver menos» vuelve al resumen")
            ok(page.locator("#titulo-destacados").bounding_box()["y"] >= -1, f"Home [{et}]: al contraer el título de la sección sigue a la vista")
            contraste(page, f"Home [{et}]", ["Ver toda la cartelera", "Ver menos", "Eventos destacados"])

            # F1-04 · ojito de contraseña
            for ruta, esperados in (("/login", 1), ("/registro", 2)):
                page.goto(f"{BASE}{ruta}", wait_until="networkidle")
                botones = page.locator('[data-testid="alternar-contrasena"]')
                ok(botones.count() == esperados, f"{ruta} [{et}]: {esperados} botón(es) de mostrar contraseña")
                campo = page.locator('input[autocomplete$="password"]').first
                campo.fill(CLAVE)
                campo.press("Tab")
                ok(page.evaluate("() => document.activeElement && document.activeElement.dataset.testid") == "alternar-contrasena", f"{ruta} [{et}]: el botón se alcanza con Tab")
                page.keyboard.press("Enter")
                ok(campo.get_attribute("type") == "text" and botones.first.get_attribute("aria-label") == "Ocultar contraseña", f"{ruta} [{et}]: Enter revela la contraseña")
                ok(campo.input_value() == CLAVE, f"{ruta} [{et}]: el valor no cambia al revelar")
                if esperados == 2:
                    ok(page.locator('input[autocomplete="new-password"]').nth(1).get_attribute("type") == "password", f"{ruta} [{et}]: la confirmación sigue oculta")
                box = botones.first.bounding_box()
                ok(box["width"] >= 40 and box["height"] >= 40, f"{ruta} [{et}]: objetivo táctil ≥ 40 px ({box['width']:.0f}×{box['height']:.0f})")
                contraste(page, f"{ruta} [{et}]", ["Crear una cuenta", "Mínimo 8 caracteres", "Iniciar sesión"])

            # F1-05 · correo con dominio y política de contraseña en el servidor
            page.goto(f"{BASE}/registro", wait_until="networkidle")
            page.get_by_label(re.compile("Nombre completo")).fill("Arturo Pérez")
            correo = page.get_by_label(re.compile("Correo electrónico"))
            correo.fill("arturo@gmail")
            page.locator('input[autocomplete="new-password"]').nth(0).fill(CLAVE)
            page.locator('input[autocomplete="new-password"]').nth(1).fill(CLAVE)
            page.get_by_test_id("acepta-terminos").check()
            enviar = page.get_by_role("button", name=re.compile("Crear cuenta"))
            ok(enviar.is_disabled(), f"Registro [{et}]: «arturo@gmail» no habilita el envío")
            correo.blur()
            ok("correo completo" in page.inner_text("body"), f"Registro [{et}]: aviso visible tras salir del campo")
            correo.fill("arturo@gmail.com")
            ok(enviar.is_enabled() and "correo completo" not in page.inner_text("body"), f"Registro [{et}]: con dominio se habilita y el aviso desaparece")
            if tema == "claro" and ancho == 1440:
                st, cuerpo = api(page, "POST", "/api/registro", {"nombre": "Arturo", "correo": "arturo@gmail", "contrasena": CLAVE, "contrasena_confirmation": CLAVE, "acepta_terminos": True})
                ok(st == 422 and "correo" in (cuerpo or {}).get("errors", {}), f"API: arturo@gmail → 422 en «correo» (recibió {st})")
                st, cuerpo = api(page, "POST", "/api/registro", {"nombre": "Arturo", "correo": "arturo@gmail.com", "contrasena": "debil123", "contrasena_confirmation": "debil123", "acepta_terminos": True})
                ok(st == 422 and "contrasena" in (cuerpo or {}).get("errors", {}), f"API: contraseña débil → 422 en «contrasena» (recibió {st})")
                st, cuerpo = api(page, "POST", "/api/registro", {"nombre": "Arturo", "correo": "arturo@gmail.com", "contrasena": CLAVE, "contrasena_confirmation": CLAVE})
                ok(st == 422 and "acepta_terminos" in (cuerpo or {}).get("errors", {}), f"API: sin aceptar los términos → 422 en «acepta_terminos» (recibió {st})")
            consola_limpia(page, f"Registro [{et}]")

            # F1-06 · panel de éxito del OTP (una cuenta con espera de 3 s y otra con «ir ahora»)
            if ancho == 1440 or tema == "claro":
                registrar(page, f"otp{tema}{ancho}{int(time.time())}@e2e.mx")
                validar = page.get_by_role("button", name=re.compile("Validar"))
                t0 = time.time()
                validar.click()
                panel = page.locator('[data-testid="panel-redireccion"]')
                try:
                    panel.wait_for(timeout=5000)
                except Exception:
                    foto(page, "fase1-otp-fallo")
                    ok(False, f"OTP [{et}]: no apareció el panel; pantalla: {page.inner_text('body')[:300]!r} · consola {page.errores[:2]}")
                    ctx.close()
                    continue
                ok("¡Cuenta activada!" in panel.inner_text() and re.search(r"[123] s", panel.inner_text()) is not None, f"OTP [{et}]: panel con título y cuenta regresiva")
                ok(panel.locator('[role="progressbar"]').count() == 1, f"OTP [{et}]: barra de progreso presente")
                ok(validar.is_disabled(), f"OTP [{et}]: «Validar» queda deshabilitado tras el éxito")
                ok(page.evaluate("() => document.activeElement && document.activeElement.dataset.testid") == "ir-ya", f"OTP [{et}]: el foco pasa a «Ir a iniciar sesión ahora»")
                contraste(page, f"OTP [{et}]", ["¡Cuenta activada!", "Te llevamos a iniciar sesión en", "Ir a iniciar sesión ahora"])
                sin_desborde(page, f"OTP [{et}]")
                if tema == "claro" and ancho == 1440:
                    foto(page, "fase1-otp-exito")
                page.wait_for_timeout(1200)
                ok("verificar-codigo" in page.url, f"OTP [{et}]: no redirige antes de tiempo (a {time.time() - t0:.1f}s sigue en la verificación)")
                page.wait_for_url(re.compile(r"/login"), timeout=6000)
                ok(2.5 <= time.time() - t0 <= 6, f"OTP [{et}]: redirige a /login a los ~3 s ({time.time() - t0:.1f}s)")

                ctx.clear_cookies()   # verificar el código deja la sesión iniciada: /registro es solo para invitados
                registrar(page, f"otpya{tema}{ancho}{int(time.time())}@e2e.mx")
                page.get_by_role("button", name=re.compile("Validar")).click()
                page.locator('[data-testid="ir-ya"]').click()
                page.wait_for_url(re.compile(r"/login"), timeout=1500)
                ok(True, f"OTP [{et}]: «Ir a iniciar sesión ahora» navega de inmediato")
                consola_limpia(page, f"OTP [{et}]")

            # F1-07 · botón de regreso en el detalle del evento
            ctx.clear_cookies()
            page.goto(f"{BASE}/", wait_until="networkidle")
            page.locator('[data-testid="evento-destacado"]').first.click()
            page.wait_for_url(re.compile(r"/evento/\d+"))
            if ancho < 768:
                # En móvil el regreso es el «←» de la barra superior: no se repite un botón bajo la cabecera.
                page.wait_for_selector('[data-testid="cabecera-compacta"]')
                ok(page.locator('[data-testid="volver-cartelera"]').count() == 0, f"Evento [{et}]: sin «Todos los eventos» duplicado")
                regresar = page.locator('[data-testid="regresar"]')
                ok(regresar.bounding_box()["height"] >= 43.5, f"Evento [{et}]: «←» mide ≥ 44 px")
                sin_desborde(page, f"Evento [{et}]")
                if tema == "claro":
                    foto(page, f"fase1-evento-{ancho}")
                regresar.click()
                page.wait_for_url(lambda u: u.rstrip("/") == BASE)
                ok(True, f"Evento [{et}]: «←» regresa a la cartelera")
            else:
                volver = page.locator('[data-testid="volver-cartelera"]')
                volver.wait_for()
                caja = volver.bounding_box()
                ok(caja["height"] >= 43.5, f"Evento [{et}]: «Todos los eventos» mide ≥ 44 px de alto ({caja['height']:.0f})")
                ok(volver.locator("svg").count() == 1 and "←" not in volver.inner_text(), f"Evento [{et}]: icono ArrowLeft en lugar de la flecha de texto")
                ok(caja["y"] + caja["height"] < page.locator("h1").bounding_box()["y"], f"Evento [{et}]: el botón va en su propia fila sobre el título")
                sin_desborde(page, f"Evento [{et}]")
                if tema == "claro":
                    foto(page, f"fase1-evento-{ancho}")
                volver.click()
                page.wait_for_url(lambda u: u.rstrip("/") == BASE)
                ok(True, f"Evento [{et}]: «Todos los eventos» regresa a la cartelera")
            consola_limpia(page, f"Evento [{et}]")
            ctx.close()


ejecutar("fase1", flujo)
