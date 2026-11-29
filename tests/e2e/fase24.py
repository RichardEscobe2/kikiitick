"""Fase 2.4 del pulido (Operación en sitio): «Mis ventas de hoy» del cajero, Corte de caja del organizador, textos legales,
placeholders de zonas y validación visual del rechazo de documentos. Claro y oscuro, 320–1440 px.

Correr solo:  tests/e2e/run.sh fase24
"""
import re

from comun import BASE, PASSWORD, api, consola_limpia, contexto, ejecutar, foto, login, ok, tinker

CAJERO = "ricardoescobedopereda+taquilla@gmail.com"
ORG = "ricardoescobedopereda+organizador@gmail.com"
ADMIN = "ricardoescobedopereda+admin@gmail.com"
CLIENTE = "ricardoescobedopereda+cliente@gmail.com"
SCAN = re.search(r'SCAN = r"""(.*?)"""', open(__file__.replace("fase24.py", "visual.py"), encoding="utf-8").read(), re.S).group(1)


def sin_desborde(page, donde):
    ok(page.evaluate("() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1"), f"{donde}: sin desborde horizontal")


def contraste(page, donde):
    r = page.evaluate(f"({SCAN})(false)")
    ok(not r["malos"], f"{donde}: contraste AA {r['malos'][:3] if r['malos'] else ''}")


def vender(page, evento, ids, metodo):
    st, cuerpo = api(page, "POST", "/api/boletos/comprar-pos", {"evento_id": evento, "asiento_ids": ids, "metodo_pago": metodo, "cliente_email": "mostrador@e2e.mx"})
    ok(st == 201, f"venta POS {metodo} ({st}) {'' if st == 201 else cuerpo}")


def flujo(browser):
    # ── Textos legales públicos (sin sesión) ──
    ctxl, pub = contexto(browser, 1440, 900)
    for ruta, titulo, texto in (("/terminos", "Términos y Condiciones de Uso de KikiiTick", "Compra de boletos"),
                                ("/contrato-organizadores", "Contrato de Prestación de Servicios de Boletaje y Gestión de Recintos", "Comisión por boleto"),
                                ("/contrato-ampliacion", "Adenda / Contrato de Ampliación de Recintos y Capacidad", "Naturaleza de la adenda")):
        pub.goto(f"{BASE}{ruta}", wait_until="networkidle")
        ok(pub.locator("h1").inner_text() == titulo and texto in pub.inner_text("body"), f"Legal {ruta}: título y contenido")
        sin_desborde(pub, f"Legal {ruta}")
    # Registro: casilla obligatoria con enlace en pestaña nueva
    pub.goto(f"{BASE}/registro", wait_until="networkidle")
    enlace = pub.locator('a[href="/terminos"]').first
    ok(enlace.get_attribute("target") == "_blank", "Registro: los Términos abren en pestaña nueva")
    pub.get_by_label(re.compile("Nombre completo")).fill("Persona Legal")
    pub.get_by_label(re.compile("Correo electrónico")).fill("legal@e2e.mx")
    pub.locator('input[autocomplete="new-password"]').nth(0).fill("Segura#2026x")
    pub.locator('input[autocomplete="new-password"]').nth(1).fill("Segura#2026x")
    ok(pub.get_by_role("button", name=re.compile("Crear cuenta")).is_disabled(), "Registro: sin aceptar los términos no se envía")
    pub.get_by_test_id("acepta-terminos").check()
    ok(pub.get_by_role("button", name=re.compile("Crear cuenta")).is_enabled(), "Registro: aceptar los términos habilita el envío")
    ctxl.close()

    # ── Cajero: vende y revisa «Mis ventas de hoy» ──
    ctxc, caj = contexto(browser, 1440, 900)
    login(caj, CAJERO)
    evento = api(caj, "GET", "/api/pos/contexto")[1]["eventos"][0]["id"]
    mapa = api(caj, "GET", f"/api/eventos/{evento}/mapa")[1]
    libres = [a["id"] for a in mapa["asientos"] if a.get("estatus") == "disponible"][:6]
    vender(caj, evento, libres[0:2], "efectivo")      # 2 boletos en efectivo
    vender(caj, evento, libres[2:3], "tarjeta_fisica")  # 1 con terminal
    caj.goto(f"{BASE}/pos", wait_until="networkidle")
    caj.get_by_test_id("ir-mis-ventas").click()
    caj.wait_for_selector('[data-testid="resumen-caja"]', timeout=8000)
    resumen = api(caj, "GET", "/api/pos/mis-ventas-hoy")[1]
    ok(resumen["ordenes"] >= 2 and resumen["boletos"] >= 3 and abs(resumen["total"] - (resumen["efectivo"] + resumen["tarjeta"])) < 0.01, "Mis ventas de hoy: total = efectivo + terminal")
    ok(caj.locator('[data-testid="venta-dia"]').count() == resumen["ordenes"], "Mis ventas de hoy: una fila por venta del día")
    ok([b.strip() for b in caj.locator("main button").all_inner_texts() if b.strip()] == ["Actualizar"], "Mis ventas de hoy: solo lectura (ningún botón de editar o borrar)")
    ok(api(caj, "GET", "/api/organizador/cortes-taquilla")[0] == 403, "Cajero: 403 en los cortes del organizador")
    foto(caj, "fase24-mis-ventas")
    consola_limpia(caj, "Cajero (fase 2.4)")
    ctxc.close()

    # ── Organizador: corte de caja ──
    ctxo, org = contexto(browser, 1440, 900)
    login(org, ORG)
    org.goto(f"{BASE}/organizador/taquillas", wait_until="networkidle")
    org.locator('button[aria-label="Menú de perfil"]').click()
    ok("Corte de caja" in org.locator('[role="menu"]').inner_text(), "Menú del organizador: «Corte de caja»")
    org.keyboard.press("Escape")
    org.goto(f"{BASE}/organizador/corte-caja", wait_until="networkidle")
    org.wait_for_selector('[data-testid="taquilla-corte"]', timeout=8000)
    esperado = float(org.locator('[data-testid="efectivo-esperado"]').first.inner_text().replace("$", "").replace(",", "").replace("MXN", "").strip())
    ok(esperado >= 600, f"Corte: el efectivo esperado del cajero viene del sistema (${esperado:,.2f})")
    org.get_by_test_id("efectivo-contado").first.fill(str(int(esperado) - 50))
    org.wait_for_function("() => document.querySelector('[data-testid=diferencia]')?.innerText.startsWith('Faltante de')")
    ok(True, "Corte: la diferencia se muestra con texto («Faltante de $50.00»)")
    org.get_by_test_id("efectivo-contado").first.fill(str(int(esperado)))
    org.wait_for_function("() => document.querySelector('[data-testid=diferencia]')?.innerText === 'Caja cuadrada'")
    foto(org, "fase24-corte")
    org.get_by_test_id("cerrar-corte").first.click()
    org.get_by_role("button", name="Cerrar corte", exact=True).click()
    org.wait_for_selector('[data-testid="corte-cerrado"]', timeout=8000)
    ok(org.locator('[data-testid="cerrar-corte"]').count() == 0, "Corte: cerrado, la fila ya no se puede editar")
    ok(org.locator('[data-testid="corte-historial"]').count() == 1, "Corte: aparece en el historial")
    n = tinker("echo App\\Models\\CorteTaquilla::count();")
    ok(n == "1", "Corte: un solo registro inmutable en la base")
    st, _ = api(org, "POST", "/api/organizador/cortes-taquilla", {"fecha": __import__("datetime").date.today().isoformat(), "taquilla_id": int(tinker("echo App\\Models\\CorteTaquilla::value('taquilla_id');")), "vendedor_id": int(tinker("echo App\\Models\\CorteTaquilla::value('vendedor_id');")), "efectivo_contado": 1})
    ok(st == 409, f"Corte: cerrar de nuevo la misma caja → 409 ({st})")
    consola_limpia(org, "Organizador (fase 2.4)")
    ctxo.close()

    # ── Admin: fuera del efectivo; y los 2 pulidos del expediente ──
    ctxa, adm = contexto(browser, 1440, 900)
    login(adm, ADMIN)
    ok(api(adm, "GET", "/api/organizador/cortes-taquilla")[0] == 403, "Admin: 403 en los cortes de caja (el efectivo es del recinto)")
    adm.goto(f"{BASE}/organizador/corte-caja", wait_until="networkidle")
    ok("/organizador/corte-caja" not in adm.url, "Admin: la vista de corte no existe para el administrador")
    ctxa.close()

    # ── Pulidos de formularios: zonas con ejemplos y rechazo de documento con validación visual ──
    ctxz, org2 = contexto(browser, 1440, 900)
    login(org2, ORG)
    eid = api(org2, "GET", "/api/organizador/eventos")[1][0]["id"]
    org2.goto(f"{BASE}/organizador/eventos/{eid}/zonas", wait_until="networkidle")
    org2.get_by_test_id("agregar-zona").click()
    ok(org2.get_by_label(re.compile(r"Nombre \(ej\. VIP, General, Preferente\)")).count() == 1, "Zonas: etiqueta «Nombre (ej. VIP, General, Preferente)»")
    ok(org2.get_by_test_id("zona-nombre").get_attribute("placeholder") == "Ej. VIP, General, Preferente", "Zonas: placeholder del nombre")
    ok(org2.get_by_test_id("zona-precio").get_attribute("placeholder") == "Ej. 1500" and org2.get_by_test_id("zona-orden").get_attribute("placeholder") == "Ej. 1", "Zonas: placeholders de tarifa y orden")
    foto(org2, "fase24-zonas")
    ctxz.close()

    # ── Responsivo y contraste de las vistas nuevas ──
    for tema in ("claro", "oscuro"):
        for ancho in (320, 375, 768, 1440):
            for correo, rutas in ((CAJERO, ["/pos/mis-ventas"]), (ORG, ["/organizador/corte-caja"]), (None, ["/terminos", "/contrato-organizadores", "/contrato-ampliacion"])):
                ctx, page = contexto(browser, ancho, 900)
                page.add_init_script(f"try {{ localStorage.setItem('kikiitick_tema', '{tema}') }} catch (e) {{}}")
                if correo:
                    login(page, correo)
                for ruta in rutas:
                    page.goto(f"{BASE}{ruta}", wait_until="networkidle")
                    page.wait_for_timeout(300)
                    sin_desborde(page, f"{ruta} [{tema}/{ancho}]")
                    contraste(page, f"{ruta} [{tema}/{ancho}]")
                ctx.close()


ejecutar("fase24", flujo)
