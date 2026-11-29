"""T5.1 · Comprador de punta a punta.

Registro con OTP → inicio de sesión → cartelera → mapa → reserva → datos fiscales → checkout con factura → pago
(Mercado Pago no se contacta: se simula la confirmación del webhook) → boletos con QR en Mis boletos.
"""
import re
import time

from comun import BASE, PASSWORD, api, codigo_correo, consola_limpia, contexto, ejecutar, foto, login, ok, tinker


def flujo(browser):
    correo = f"comprador{int(time.time())}@e2e.mx"
    ctx, page = contexto(browser)

    # 1 · Registro con verificación por código (el código sale del log de correo; no se envía correo real)
    page.goto(f"{BASE}/registro", wait_until="networkidle")
    page.get_by_label(re.compile("Nombre completo")).fill("Comprador de Prueba")
    page.get_by_label(re.compile("Correo electrónico")).fill(correo)
    page.get_by_label(re.compile("^Contraseña")).fill("Segura123!")
    page.get_by_label(re.compile("Confirmar contraseña")).fill("Segura123!")
    page.get_by_test_id("acepta-terminos").check()
    page.get_by_role("button", name=re.compile("Crear|Registr")).click()
    page.wait_for_url(re.compile("verificar-codigo"), timeout=10000)
    codigo = codigo_correo()   # en la base solo está su hash: se lee del correo que escribe el mailer «log»
    ok(re.fullmatch(r"\d{6}", codigo or ""), "el registro generó un código OTP de 6 dígitos")
    for i, d in enumerate(codigo, 1):
        page.locator(f'input[aria-label="Dígito {i} del código"]').fill(d)
    page.get_by_role("button", name=re.compile("Validar")).click()
    page.wait_for_url(re.compile(r"/login"), timeout=10000)
    ok(True, "la cuenta quedó verificada y llevó a iniciar sesión")
    foto(page, "comprador-1-verificada")

    # 2 · Inicio de sesión y cartelera
    page.fill('input[type="email"]', correo)
    page.fill('input[type="password"]', "Segura123!")
    page.click('button[type="submit"]')
    page.wait_for_url(lambda u: u.rstrip("/") == BASE, timeout=10000)
    page.wait_for_load_state("networkidle")
    try:
        page.wait_for_selector("text=Ver boletos", timeout=10000)
    except Exception:
        foto(page, "comprador-2-fallo")
        print("URL", page.url, "|", page.inner_text("body")[:300].replace("\n", " "))
    ok(page.get_by_text("Ver boletos").count() > 0, "la cartelera muestra eventos publicados con su acción")
    foto(page, "comprador-2-cartelera")
    consola_limpia(page, "registro y cartelera")

    # 3 · Datos fiscales en el perfil
    page.goto(f"{BASE}/perfil", wait_until="networkidle")
    page.click('[data-testid="opcion-fiscales"]')
    page.wait_for_function("() => document.querySelectorAll('select.field')[0] && document.querySelectorAll('select.field')[0].options.length > 1", timeout=10000)
    page.get_by_label(re.compile("^RFC")).fill("XAXX010101000")
    page.get_by_label(re.compile("razón social")).fill("Comprador de Prueba")
    page.get_by_label(re.compile("Régimen fiscal")).select_option(index=1)
    page.get_by_label(re.compile("Código postal fiscal")).fill("06600")
    page.get_by_label(re.compile("Uso de CFDI")).select_option(index=1)
    page.get_by_role("button", name=re.compile("Guardar datos fiscales|Registrar datos fiscales|Guardar fiscales|Actualizar")).last.click()
    page.wait_for_timeout(1200)
    ok(api(page, "GET", "/api/perfil/datos-fiscales")[1]["data"] is not None, "los datos fiscales quedaron guardados")

    # 4 · Mapa y reserva de dos asientos
    cartelera = api(page, "GET", "/api/eventos")[1]
    ok(len(cartelera) >= 3, f"la API de cartelera devuelve los eventos publicados ({len(cartelera)})")
    evento = str(cartelera[0]["id"])
    page.goto(f"{BASE}/evento/{evento}", wait_until="networkidle")
    page.wait_for_load_state("networkidle")
    libres = page.locator('button[aria-pressed="false"]:not([disabled])')
    libres.nth(30).dispatch_event("click")
    libres.nth(31).dispatch_event("click")
    ok(page.get_by_role("button", name=re.compile("Reservar y pagar")).is_enabled(), "con asientos elegidos se habilita la reserva")
    page.get_by_role("button", name=re.compile("Reservar y pagar")).click()
    page.wait_for_url(re.compile(rf"/checkout/{evento}"), timeout=10000)
    page.wait_for_selector('[data-testid="pagar"]')
    ok(page.locator('[role="timer"]').count() > 0, "el checkout muestra el temporizador de la reserva")
    ok(page.locator('[data-layout="checkout"]').count() > 0, "el checkout usa CheckoutLayout")
    ok(page.locator('[data-testid="cantidad"]').inner_text() == "2", "el resumen cuenta 2 boletos")
    foto(page, "comprador-3-checkout")

    # 5 · Pago: con factura. Sin credenciales de Mercado Pago el servidor responde 502 con la orden ya creada.
    casilla = page.locator('input[type="checkbox"]')
    ok(casilla.is_enabled(), "«Requiero factura» se habilita porque hay datos fiscales")
    casilla.check()
    page.locator('[data-testid="pagar"]').click()
    page.wait_for_timeout(2500)
    venta = tinker("echo App\\Models\\Venta::latest('id')->value('id');")
    estatus = tinker(f"echo App\\Models\\Venta::find({venta})->estatus_pago;")
    ok(venta.isdigit() and estatus == "pendiente", f"la orden {venta} quedó creada y pendiente de pago")
    ok(tinker(f"echo (int) App\\Models\\Venta::find({venta})->requiere_factura;") == "1", "la orden conserva requiere_factura")
    ok(page.locator('[data-testid="pagar"]').is_visible() or "mercadopago" in page.url, "tras el intento de pago se conserva la reserva o se redirige a Mercado Pago")

    # 6 · Confirmación del pago (simulación del webhook aprobado) → boletos con QR
    st, _ = api(page, "POST", f"/api/ventas/{venta}/simular-pago")
    ok(st == 200, f"la confirmación del pago simulada responde 200 (recibió {st})")
    page.goto(f"{BASE}/confirmacion/{venta}", wait_until="networkidle")
    page.wait_for_selector('[data-testid="estado"][data-estado="pagada"]', timeout=8000)
    ok(page.locator('img[alt^="Código QR"]').count() == 2, "la confirmación muestra un QR por boleto")
    foto(page, "comprador-4-confirmacion")
    page.goto(f"{BASE}/mis-boletos", wait_until="networkidle")
    page.get_by_label(re.compile("^Ver QR")).first.click()
    page.wait_for_selector('[data-testid="pase"] img[alt^="Código QR"]', timeout=8000)
    ok(page.locator('[data-testid="valido"]').count() == 1, "el pase del boleto vigente dice «Válido para ingresar»")
    foto(page, "comprador-5-pase")
    consola_limpia(page, "pago y boletos")
    ctx.close()


ejecutar("comprador", flujo)
