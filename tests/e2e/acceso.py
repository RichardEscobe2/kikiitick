"""T5.4 · Escáner de puerta con el rol `acceso`.

Un comprador paga boletos de dos eventos; el personal de puerta los escanea en la interfaz real y la pantalla debe mostrar
cada resultado del servidor: válido, ya escaneado, inválido, revocado y de otro evento.
"""
import re

from comun import BASE, api, consola_limpia, contexto, ejecutar, foto, login, ok, tinker

ESPERADO = {
    "valido": "Acceso válido",
    "ya_utilizado": "Ya escaneado",
    "invalido": "Boleto inválido",
    "revocado": "Boleto revocado",
    "otro_evento": "Es de otro evento",
}


def comprar(page, evento, n):
    mapa = api(page, "GET", f"/api/eventos/{evento}/mapa")[1]
    libres = [a["id"] for a in mapa["asientos"] if a["estatus"] == "disponible"][40:40 + n]
    st, _ = api(page, "POST", "/api/boletos/reservar", {"evento_id": evento, "asiento_ids": libres})
    ok(st in (200, 201), f"reserva de {n} asiento(s) del evento {evento}")
    api(page, "POST", "/api/boletos/comprar", {"evento_id": evento, "asiento_ids": libres, "metodo_pago": "tarjeta"})  # MP no responde: la orden queda pendiente
    venta = tinker("echo App\\Models\\Venta::latest('id')->value('id');")
    ok(api(page, "POST", f"/api/ventas/{venta}/simular-pago")[0] == 200, f"orden {venta} pagada (webhook simulado)")
    return venta


def flujo(browser):
    # Comprador con boletos de dos eventos
    c_ctx, cli = contexto(browser)
    login(cli, "ricardoescobedopereda+cliente@gmail.com")
    comprar(cli, 1, 3)
    comprar(cli, 2, 1)
    boletos = [(b, o["evento"]["id"]) for o in api(cli, "GET", "/api/mis-boletos")[1] for b in o["boletos"]]
    del_a = [b for b, e in boletos if e == 1]
    del_b = [b for b, e in boletos if e == 2]
    ok(len(del_a) == 3 and len(del_b) == 1, "Mis boletos trae 3 boletos del evento 1 y 1 del evento 2")
    revocado = del_a[2]
    tinker(f"App\\Models\\Acceso::where('numero_control','{revocado['numero_control']}')->update(['estatus'=>'revocado']); echo 'ok';")

    # Personal de puerta
    p_ctx, pta = contexto(browser)
    login(pta, "ricardoescobedopereda+acceso@gmail.com")
    pta.goto(f"{BASE}/puerta", wait_until="networkidle")
    ok(pta.locator('[data-layout="sitio"]').count() == 1, "la puerta usa OperacionSitioLayout")
    pta.wait_for_function("() => document.querySelector('#ev').options.length > 1", timeout=10000)
    pta.locator("#ev").select_option("1")

    def escanear(codigo, esperado, nombre):
        pta.fill("#cod", codigo)
        pta.get_by_test_id("validar").click()
        pta.wait_for_function(f"() => document.querySelector('[data-testid=\"resultado\"]') && document.querySelector('[data-testid=\"resultado\"]').dataset.resultado === '{esperado}'", timeout=8000)
        caja = pta.get_by_test_id("resultado")
        ok(ESPERADO[esperado] in caja.inner_text(), f"{nombre}: la pantalla dice «{ESPERADO[esperado]}»")
        ok(caja.locator("svg").count() == 1, f"{nombre}: el resultado lleva icono además del color")
        foto(pta, f"acceso-{esperado}")

    escanear(del_a[0]["token_qr"], "valido", "boleto vigente")
    ok(pta.get_by_test_id("boleto").count() == 1, "el resultado válido muestra zona, fila, asiento y folio")
    ok(tinker(f"echo App\\Models\\Acceso::where('numero_control','{del_a[0]['numero_control']}')->value('estatus');") == "validado", "el boleto quedó validado en la base")
    escanear(del_a[0]["token_qr"], "ya_utilizado", "mismo boleto otra vez")
    escanear(del_a[2]["token_qr"], "revocado", "boleto revocado")
    escanear(del_b[0]["token_qr"], "otro_evento", "boleto de otro evento")
    escanear("CODIGO-QUE-NO-EXISTE-123", "invalido", "código inexistente")
    # Alternativa manual: número de control acotado por evento
    escanear(del_a[1]["numero_control"], "valido", "número de control tecleado")
    consola_limpia(pta, "escáner")
    p_ctx.close()
    c_ctx.close()


ejecutar("acceso", flujo)
