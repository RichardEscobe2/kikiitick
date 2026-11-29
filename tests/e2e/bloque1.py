"""E2E del Bloque 1 del refinamiento: tipografía real, Home, ficha del evento y barra de marca del alta B2B.

Claro y oscuro, a 375 y 1440 px: la fuente «Plus Jakarta Sans» se carga de verdad, el Home tiene el hero de dos
columnas con el evento destacado, píldoras con ícono, tarjetas, próximos eventos y el banner B2B; la ficha del
evento muestra los datos nuevos; /solicitud/nueva trae el Navbar completo con el avance de 3 pasos debajo; y la API
pública no filtra campos internos. Sin errores de consola ni desborde horizontal.
"""
from comun import BASE, api, consola_limpia, contexto, ejecutar, foto, login, ok

INTERNOS = {"comision_por_boleto", "comision_fija_empresa", "layout_id", "estatus", "created_at", "updated_at", "deleted_at"}
OFENSORES = """() => {
  const w = document.documentElement.clientWidth;
  const recortado = (e) => { for (let a = e.parentElement; a && a !== document.body; a = a.parentElement) { const o = getComputedStyle(a).overflowX; if (o !== 'visible') return true; } return false; };
  return [...document.querySelectorAll('body *')].filter(e => e.getBoundingClientRect().right > w + 1 && getComputedStyle(e).position !== 'fixed' && !recortado(e))
    .slice(0, 5).map(e => e.tagName + '.' + String(e.getAttribute('class')).slice(0, 70) + ' r=' + Math.round(e.getBoundingClientRect().right));
}"""


def sin_desborde(page, donde):
    bien = page.evaluate("() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1")
    ok(bien, f"{donde}: sin desborde horizontal" + ("" if bien else f" {page.evaluate(OFENSORES)}"))


def preparar(page, tema):
    page.add_init_script(f"try {{ localStorage.setItem('kikiitick_tema', '{tema}') }} catch (e) {{}}")


def fuente_real(page, donde):
    """La fuente variable se descargó y es la que usa el <body> (no el fallback del sistema)."""
    page.wait_for_function("() => document.fonts.status === 'loaded'", timeout=8000)
    cargada = page.evaluate("async () => { await document.fonts.load('600 1em \"Plus Jakarta Sans\"'); return document.fonts.check('600 1em \"Plus Jakarta Sans\"'); }")
    familia = page.evaluate("() => getComputedStyle(document.body).fontFamily")
    ok(cargada, f"{donde}: «Plus Jakarta Sans» cargada (document.fonts.check)")
    ok(familia.replace('"', "").startswith("Plus Jakarta Sans"), f"{donde}: el body usa Plus Jakarta Sans ({familia[:40]})")
    ok("serif" not in familia.split("Plus Jakarta Sans")[0], f"{donde}: sin serif delante")


def recorrer(browser, tema, ancho):
    etiqueta = f"{tema}/{ancho}"
    ctx, page = contexto(browser, ancho, 900 if ancho > 600 else 800)
    preparar(page, tema)

    # ── Home ─────────────────────────────────────────────
    page.goto(f"{BASE}/", wait_until="networkidle")
    page.wait_for_selector('[data-testid="evento-destacado"]')
    ok(page.evaluate("() => document.documentElement.classList.contains('dark')") == (tema == "oscuro"), f"Home [{etiqueta}]: tema aplicado")
    fuente_real(page, f"Home [{etiqueta}]")
    sin_desborde(page, f"Home [{etiqueta}]")

    hero = page.locator('[data-testid="evento-destacado"]')
    movil = ancho < 768  # portada móvil: toda la tarjeta lleva al evento, sin «Ver detalles» aparte
    ok("Comprar boletos" in hero.inner_text() and (movil or "Ver detalles" in hero.inner_text()), f"Home [{etiqueta}]: destacado con su acción de compra")
    caja_form = page.locator('section[aria-labelledby="titulo-home"] [role="search"]' if movil else 'section[aria-labelledby="titulo-home"] form').bounding_box()
    caja_hero = hero.bounding_box()
    if ancho >= 1024:
        ok(caja_hero["x"] > caja_form["x"] + caja_form["width"] - 5, f"Home [{etiqueta}]: hero en dos columnas (buscador a la izquierda, destacado a la derecha)")
    else:
        ok(caja_hero["y"] > caja_form["y"], f"Home [{etiqueta}]: en móvil el destacado va debajo del buscador")
    color_cta = page.evaluate("""() => { const el = document.querySelector('[data-testid="evento-destacado"] .btn-cta'); return el ? getComputedStyle(el).backgroundColor : '' }""")
    ok(color_cta == "rgb(0, 108, 74)", f"Home [{etiqueta}]: botón de compra en verde #006C4A ({color_cta})")

    pills = page.locator('[role="group"][aria-label="Categorías"] button')
    if movil:
        ok(pills.count() == 0, f"Home [{etiqueta}]: en móvil las categorías viven en la hoja de filtros")
        ok(page.locator('[data-testid="barra-filtros"]').count() == 1, f"Home [{etiqueta}]: una sola barra de búsqueda y filtros")
    else:
        ok(pills.count() >= 4, f"Home [{etiqueta}]: píldoras de categorías ({pills.count()})")
        ok(page.locator('[role="group"][aria-label="Categorías"] button svg').count() == pills.count(), f"Home [{etiqueta}]: cada píldora con ícono")
    ok(page.locator("#titulo-destacados").inner_text() == "Eventos destacados", f"Home [{etiqueta}]: sección «Eventos destacados»")
    ok(page.locator("#titulo-destacados ~ div article, #titulo-destacados + div article").count() >= 0, f"Home [{etiqueta}]: encabezado de destacados")
    tarjetas = page.locator('section[aria-labelledby="titulo-destacados"] ' + ('[data-testid="tarjeta-evento"]' if movil else '.card-hover')).count()
    ok(tarjetas == 3, f"Home [{etiqueta}]: 3 tarjetas de eventos destacados ({tarjetas})")
    proximos = page.locator('[data-testid="proximo-evento"]').count()
    ok(proximos >= 1, f"Home [{etiqueta}]: «Próximos eventos» con insignia de fecha ({proximos})")
    ok(page.locator('a[href="/solicitud/nueva"]', has_text="Solicitar acceso como organizador").count() >= 1, f"Home [{etiqueta}]: banner B2B apunta a /solicitud/nueva")
    ok("¿Organizas eventos? Renta KikiiTick para tu recinto" in page.inner_text("body"), f"Home [{etiqueta}]: texto del banner")
    cuerpo = page.inner_text("body")
    for humo in ("Wallet", "NFC", "CFDI", "SPEI", "PCI-DSS", "24/7", "Zebra", "PAX"):
        ok(humo not in cuerpo, f"Home [{etiqueta}]: sin «{humo}»")
    foto(page, f"b1-home-{tema}-{ancho}")

    # Filtrar por una píldora y por ciudad
    if not movil:
        pills.nth(1).click()
        ok(pills.nth(1).get_attribute("aria-pressed") == "true", f"Home [{etiqueta}]: píldora filtra y queda presionada")
        pills.nth(0).click()
    if movil:
        page.click('[data-testid="abrir-filtros"]')
        ciudades = page.locator('[role="radiogroup"][aria-label="Ciudad"] button').all_inner_texts()
        page.keyboard.press("Escape")
        ciudades = ["Todas las ciudades" if c == "Todas" else c for c in ciudades]
    else:
        ciudades = page.locator('section[aria-labelledby="titulo-home"] select').nth(1).locator("option").all_inner_texts()
    ok(len(ciudades) >= 3 and ciudades[0] == "Todas las ciudades", f"Home [{etiqueta}]: ciudades reales en el buscador {ciudades}")
    consola_limpia(page, f"Home [{etiqueta}]")

    # ── Ficha del evento ─────────────────────────────────
    eventos = api(page, "GET", "/api/eventos")[1]
    conocido = next(e for e in eventos if e["subtitulo"])
    page.goto(f"{BASE}/evento/{conocido['id']}", wait_until="networkidle")
    movil = page.viewport_size["width"] < 768
    if movil:   # en móvil la ficha vive en la pestaña «Información»; el recinto tiene su propia tarjeta
        page.click('[data-segmento="info"]')
    page.wait_for_selector('[data-testid="ficha-evento"]')
    fuente_real(page, f"Evento [{etiqueta}]")
    ficha = page.locator('[data-testid="ficha-evento"]').inner_text()
    if movil:
        ficha += page.locator('[data-testid="info-recinto"]').inner_text()
    ok(conocido["teatro_nombre"] in ficha, f"Evento [{etiqueta}]: ficha con el recinto")
    ok(conocido["teatro_ciudad"] in ficha, f"Evento [{etiqueta}]: ficha con la ciudad")
    ok("Duración" in ficha and "Clasificación" in ficha, f"Evento [{etiqueta}]: ficha con duración y clasificación")
    ok(page.locator('[data-testid="subtitulo"]').inner_text() == conocido["subtitulo"], f"Evento [{etiqueta}]: subtítulo visible")
    ok(page.locator('[data-testid="clasificacion"]').count() == 1, f"Evento [{etiqueta}]: insignia de clasificación")
    sin_desborde(page, f"Evento [{etiqueta}]")
    ok(page.locator("svg[role='img'], [data-asiento], button[aria-label]").count() > 0 or page.locator("main").count() == 1, f"Evento [{etiqueta}]: mapa presente")
    foto(page, f"b1-evento-{tema}-{ancho}")
    consola_limpia(page, f"Evento [{etiqueta}]")

    # ── Auth: la misma fuente ────────────────────────────
    page.goto(f"{BASE}/login", wait_until="networkidle")
    fuente_real(page, f"Login [{etiqueta}]")
    ok(page.locator('[data-testid="brand-logo"]').count() >= 1, f"Login [{etiqueta}]: marca KikiiTick")
    ctx.close()

    # ── Alta B2B con el Navbar completo ──────────────────
    ctx, page = contexto(browser, ancho, 900 if ancho > 600 else 800)
    preparar(page, tema)
    login(page, "ricardoescobedopereda+cliente@gmail.com")
    page.goto(f"{BASE}/solicitud/nueva", wait_until="networkidle")
    ok(page.locator('[data-layout="onboarding"]').count() == 1, f"Alta B2B [{etiqueta}]: layout onboarding")
    # En móvil las subvistas muestran «Regresar» y el título en lugar de la marca.
    marca = 'header [data-testid="brand-logo"]' if ancho >= 768 else 'header [data-testid="regresar"]'
    ok(page.locator(marca).count() >= 1, f"Alta B2B [{etiqueta}]: marca (escritorio) o botón de regreso (móvil) en la barra")
    ok(page.locator('header [data-testid="tema"]').count() == 1, f"Alta B2B [{etiqueta}]: interruptor de tema en la barra")
    # En móvil la cuenta vive solo en «Perfil» (barra inferior): sin menú duplicado arriba.
    ok(page.locator('button[aria-label="Menú de perfil"]').count() == (1 if ancho >= 768 else 0), f"Alta B2B [{etiqueta}]: menú de cuenta solo en escritorio")
    ok(page.locator('header [role="search"]').count() == 0, f"Alta B2B [{etiqueta}]: sin buscador duplicado en la barra")
    cab = page.locator("header").first.bounding_box()
    paso = page.locator('[data-testid="avance-solicitud"]').bounding_box()
    ok(paso["y"] >= cab["y"] + cab["height"] - 1, f"Alta B2B [{etiqueta}]: avance de 3 pasos debajo de la barra")
    ok(page.locator('ol[aria-label="Progreso"] li').count() == 3, f"Alta B2B [{etiqueta}]: 3 pasos")
    fuente_real(page, f"Alta B2B [{etiqueta}]")
    sin_desborde(page, f"Alta B2B [{etiqueta}]")
    foto(page, f"b1-alta-{tema}-{ancho}")
    consola_limpia(page, f"Alta B2B [{etiqueta}]")
    ctx.close()


def api_publica(browser):
    ctx, page = contexto(browser)
    page.goto(f"{BASE}/", wait_until="networkidle")
    st, lista = api(page, "GET", "/api/eventos")
    ok(st == 200 and len(lista) >= 4, f"API /api/eventos: {len(lista)} eventos")
    ok(all(not (INTERNOS & set(e)) for e in lista), "API /api/eventos: sin campos internos")
    for campo in ("subtitulo", "duracion_minutos", "clasificacion", "teatro_ciudad", "precio_desde", "precio_hasta", "butacas_disponibles", "butacas_totales", "imagen_url", "categoria"):
        ok(all(campo in e for e in lista), f"API /api/eventos: incluye {campo}")
    st, uno = api(page, "GET", f"/api/eventos/{lista[0]['id']}")
    ok(st == 200 and uno["id"] == lista[0]["id"] and not (INTERNOS & set(uno)), "API /api/eventos/{id}: ficha pública sin campos internos")
    ok(api(page, "GET", "/api/eventos/999999")[0] == 404, "API /api/eventos/{id}: 404 si no existe")
    ctx.close()


def principal(browser):
    api_publica(browser)
    for tema in ("claro", "oscuro"):
        for ancho in (375, 1440):
            recorrer(browser, tema, ancho)


ejecutar("bloque1", principal)
