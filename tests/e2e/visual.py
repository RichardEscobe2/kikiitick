"""Auditoría visual de los 5 layouts: capturas en claro/oscuro a 375 y 1440 px + comprobaciones automáticas.

Por cada (ruta × tema × ancho): captura, errores de consola, desbordamiento horizontal y contraste de texto
(WCAG: 4.5:1 normal, 3:1 grande). En modo oscuro, las pantallas HEREDADAS (aún sin migrar, Fase 4) solo se auditan
fuera de <main>: su contenido no tiene paleta oscura todavía. Las pantallas nuevas se auditan completas.

Uso (E2E_OUT = carpeta de capturas):
  E2E_OUT=/tmp/visual-despues python3 ../.claude/skills/webapp-testing/scripts/with_server.py \
    --server "php artisan serve --port=8000" --port 8000 --server "npm run dev -- --port 5173" --port 5173 \
    -- python3 tests/e2e/visual.py
"""
import json
import os
import sys
from urllib.parse import urlparse

from playwright.sync_api import sync_playwright

import privacidad  # noqa: F401  (consentimiento ya dado)

BASE = os.environ.get("E2E_BASE_URL", "http://127.0.0.1:8000")
OUT = os.environ.get("E2E_OUT", "/tmp/kikitick-visual")
os.makedirs(OUT, exist_ok=True)
PASSWORD = os.environ["KIKITICK_CLAVE_INICIAL"]  # la genera tests/e2e/run.sh; nunca está en Git
USUARIOS = {"admin": "ricardoescobedopereda+admin@gmail.com", "organizador": "ricardoescobedopereda+organizador@gmail.com", "vendedor": "ricardoescobedopereda+taquilla@gmail.com",
            "acceso": "ricardoescobedopereda+acceso@gmail.com", "cliente": "ricardoescobedopereda+cliente@gmail.com"}

# (rol, ruta, layout, ¿pantalla nueva (auditable completa en oscuro)?)
RUTAS = [
    (None, "/", "public", True),
    (None, "/ruta/que/no/existe", "public", True),
    ("cliente", "/confirmacion/999999", "checkout", True),
    ("cliente", "/mis-solicitudes", "onboarding", True),
    ("admin", "/admin/solicitudes", "backoffice", True),
    ("admin", "/admin/usuarios", "backoffice", True),
    ("admin", "/admin/auditoria", "backoffice", True),
    ("organizador", "/organizador/dashboard", "backoffice", True),
    ("organizador", "/organizador/recintos", "backoffice", True),
    ("organizador", "/organizador/eventos", "backoffice", True),
    ("organizador", "/organizador/eventos/nuevo", "backoffice", True),
    ("organizador", "/organizador/taquillas", "backoffice", True),
    ("organizador", "/organizador/personal-acceso", "backoffice", True),
    ("vendedor", "/pos", "sitio", True),
    ("vendedor", "/pos/evento/1", "sitio", True),
    ("acceso", "/puerta", "sitio", True),
]
ANCHOS = {"movil": (375, 812), "escritorio": (1440, 900)}

SCAN = r"""
(soloFueraDeMain) => {
  // Chrome devuelve colores modernos (oklch/color-mix) tal cual: se convierten a sRGB pasándolos por un canvas.
  const cv = document.createElement('canvas'); cv.width = cv.height = 1; const cx = cv.getContext('2d', { willReadFrequently: true });
  const parse = (c) => {
    if (!c || c === 'transparent') return {r:0,g:0,b:0,a:0};
    cx.clearRect(0,0,1,1); cx.fillStyle = '#000'; cx.fillStyle = c; cx.fillRect(0,0,1,1);
    const d = cx.getImageData(0,0,1,1).data; return {r:d[0], g:d[1], b:d[2], a:d[3]/255};
  };
  const lum = ({r,g,b}) => { const f = (v) => { v/=255; return v <= 0.03928 ? v/12.92 : Math.pow((v+0.055)/1.055, 2.4); }; return 0.2126*f(r)+0.7152*f(g)+0.0722*f(b); };
  const mezcla = (fg, bg) => ({ r: fg.r*fg.a + bg.r*(1-fg.a), g: fg.g*fg.a + bg.g*(1-fg.a), b: fg.b*fg.a + bg.b*(1-fg.a), a: 1 });
  const fondo = (el) => {
    let capas = [];
    for (let e = el; e; e = e.parentElement) {
      const cs = getComputedStyle(e);
      if (cs.backgroundImage && cs.backgroundImage !== 'none') return null;           // degradado/imagen: no medible
      const bg = parse(cs.backgroundColor);
      if (bg && bg.a > 0) { capas.push(bg); if (bg.a >= 0.99) break; }
    }
    let base = {r:255,g:255,b:255,a:1};
    const html = parse(getComputedStyle(document.documentElement).backgroundColor); if (html && html.a > 0) base = html;
    const bodyBg = parse(getComputedStyle(document.body).backgroundColor); if (bodyBg && bodyBg.a > 0) base = bodyBg;
    for (let i = capas.length - 1; i >= 0; i--) base = mezcla(capas[i], base);
    return base;
  };
  const malos = []; let medidos = 0;
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  while (walker.nextNode()) {
    const t = walker.currentNode; if (!t.nodeValue.trim()) continue;
    const el = t.parentElement; if (!el) continue;
    if (soloFueraDeMain && el.closest('main')) continue;
    if (el.closest('[aria-hidden="true"], script, style, noscript, [inert]')) continue;
    const r = el.getBoundingClientRect(); if (r.width < 1 || r.height < 1) continue;
    const cs = getComputedStyle(el); if (cs.visibility === 'hidden' || cs.display === 'none' || parseFloat(cs.opacity) < 0.05) continue;
    const fg = parse(cs.color); const bg = fondo(el); if (!fg || !bg) continue;
    const c = mezcla(fg, bg);
    const l1 = lum(c), l2 = lum(bg); const ratio = (Math.max(l1,l2)+0.05)/(Math.min(l1,l2)+0.05);
    const px = parseFloat(cs.fontSize), bold = parseInt(cs.fontWeight) >= 700;
    const umbral = (px >= 24 || (px >= 18.66 && bold)) ? 3 : 4.5;
    medidos++;
    if (ratio < umbral) malos.push({ enMain: !!el.closest('main'), ratio: Math.round(ratio*100)/100, umbral, texto: t.nodeValue.trim().slice(0,40), el: el.tagName.toLowerCase() + (el.className && typeof el.className === 'string' ? '.' + el.className.split(' ').slice(0,3).join('.') : '') });
  }
  return { medidos, malos: malos.slice(0, 60), total_malos: malos.length, en_main: malos.filter((m) => m.enMain).length, en_chrome: malos.filter((m) => !m.enMain).length };
}
"""

resultados = []
fallos = []
deuda = {}  # ruta heredada -> textos bajo AA en su <main> (Fase 4)


def abrir(browser, rol):
    """Una sola sesión por rol (el login tiene límite de intentos); tema y ancho se cambian en caliente."""
    ctx = browser.new_context(viewport={"width": 1440, "height": 900})
    page = ctx.new_page()
    errores = []
    page.on("console", lambda m: errores.append(m.text) if m.type == "error" else None)
    page.on("pageerror", lambda e: errores.append(str(e)))
    if rol:
        page.goto(f"{BASE}/login", wait_until="networkidle")
        page.fill('input[type="email"]', USUARIOS[rol])
        page.fill('input[type="password"]', PASSWORD)
        page.click('button[type="submit"]')
        page.wait_for_url(lambda u: urlparse(u).path != "/login", timeout=10000)
        page.wait_for_load_state("networkidle")
    return ctx, page, errores


ruido = ("401", "Unauthorized", "Failed to load resource", "net::ERR", "404 (Not Found)")

with sync_playwright() as p:
    browser = p.chromium.launch(headless=True)
    for rol in [None, "cliente", "admin", "organizador", "vendedor", "acceso"]:
        ctx, page, errores = abrir(browser, rol)
        for tema in ("claro", "oscuro"):
            for ancho, (w, h) in ANCHOS.items():
                for r_rol, ruta, layout, nueva in [x for x in RUTAS if x[0] == rol]:
                    errores.clear()
                    page.set_viewport_size({"width": w, "height": h})
                    page.goto(f"{BASE}/", wait_until="domcontentloaded")
                    page.evaluate(f"localStorage.setItem('kikiitick_tema', '{tema}')")
                    page.goto(f"{BASE}{ruta}", wait_until="networkidle")
                    page.wait_for_timeout(600)  # deja terminar transiciones de color
                    montado = page.locator(f'[data-layout="{layout}"]').count() > 0
                    desborda = page.evaluate("document.documentElement.scrollWidth > window.innerWidth + 1")
                    esta_oscuro = page.evaluate("document.documentElement.classList.contains('dark')")
                    solo_chrome = False  # las pantallas heredadas se ven siempre en claro (meta.claroForzado), así que se auditan completas
                    contraste = page.evaluate(SCAN, solo_chrome)
                    # Foco visible: al tabular, el elemento enfocado debe dibujar un contorno o un anillo (WCAG 2.4.7).
                    page.keyboard.press("Tab"); page.keyboard.press("Tab")
                    foco = page.evaluate("""() => { const e = document.activeElement; if (!e || e === document.body) return {ok: true, sin: true};
                      const c = getComputedStyle(e); const contorno = c.outlineStyle !== 'none' && parseFloat(c.outlineWidth) > 0; const anillo = c.boxShadow && c.boxShadow !== 'none';
                      return {ok: contorno || anillo, el: e.tagName + '.' + String(e.className).slice(0, 50)}; }""")
                    if not foco["ok"]: fallos.append(f"{ruta} [{tema}/{ancho}]: el foco no es visible en {foco.get('el')}")
                    archivo = f"{layout}_{ruta.strip('/').replace('/', '-') or 'home'}_{tema}_{ancho}.png"
                    page.screenshot(path=f"{OUT}/{archivo}", full_page=False)
                    err = [e for e in errores if not any(x in e for x in ruido)]
                    r = {"ruta": ruta, "layout": layout, "tema": tema, "ancho": ancho, "montado": montado, "desborda": desborda,
                         "oscuro_aplicado": esta_oscuro == (tema == "oscuro" and nueva), "contraste_medidos": contraste["medidos"],
                         "contraste_fallos": contraste["total_malos"], "ejemplos": contraste["malos"][:6], "errores_consola": err,
                         "captura": archivo, "solo_chrome": solo_chrome}
                    resultados.append(r)
                    if not montado: fallos.append(f"{ruta} [{tema}/{ancho}]: no montó el layout {layout}")
                    if desborda: fallos.append(f"{ruta} [{tema}/{ancho}]: desborda horizontalmente")
                    if not r["oscuro_aplicado"]: fallos.append(f"{ruta} [{tema}/{ancho}]: el tema no se aplicó")
                    # Bloquea: el chrome compartido (fuera de <main>) y cualquier pantalla NUEVA. El contenido de pantallas
                    # heredadas se contabiliza como deuda de la Fase 4 (se reescriben con los tokens nuevos).
                    bloqueantes = contraste["total_malos"] if nueva else contraste["en_chrome"]
                    if bloqueantes:
                        fallos.append(f"{ruta} [{tema}/{ancho}]: {bloqueantes} textos bajo AA (p. ej. {[m for m in contraste['malos'] if nueva or not m['enMain']][:2]})")
                    if contraste["en_main"] and not nueva:
                        deuda[ruta] = max(deuda.get(ruta, 0), contraste["en_main"])
                    if err: fallos.append(f"{ruta} [{tema}/{ancho}]: errores de consola {err[:2]}")
        ctx.close()
    browser.close()

with open(f"{OUT}/resultados.json", "w") as f:
    json.dump(resultados, f, ensure_ascii=False, indent=1)

print(f"{len(resultados)} combinaciones auditadas; capturas y resultados.json en {OUT}")
if deuda:
    print("Deuda de contraste en el <main> de pantallas heredadas (se resuelve al migrarlas, Fase 4):")
    for r_, n_ in sorted(deuda.items()):
        print(f"   {r_}: {n_} textos")
if fallos:
    print(f"\n{len(fallos)} HALLAZGO(S):")
    for x in fallos:
        print(" -", x)
    sys.exit(1)
print("OK: sin desbordes, chrome y pantallas nuevas con contraste AA, consola limpia")
