"""Los guiones parten de un visitante que ya decidió sobre las cookies, para que el aviso no tape botones.

Importar este módulo basta; `contexto_sin_decidir(browser)` crea uno que sí ve el aviso (para probarlo).
"""
from playwright.sync_api import Browser

CLAVE = "kikiitick_cookie_consent"
_DECIDIDO = (
    "try { if (!localStorage.getItem('%s')) localStorage.setItem('%s', "
    "JSON.stringify({preferencias: true, analitica: false, origen: 'e2e'})); } catch (e) {}" % (CLAVE, CLAVE)
)
_original = Browser.new_context


def _nuevo(self, *args, **kwargs):
    ctx = _original(self, *args, **kwargs)
    ctx.add_init_script(_DECIDIDO)
    return ctx


def contexto_sin_decidir(browser, **kwargs):
    return _original(browser, **kwargs)


Browser.new_context = _nuevo
