"""Resiliencia de avisos de Mercado Pago: duplicados, desorden, firmas, caídas y reintentos.
Requiere el entorno recién sembrado:  tests/estres/ola3.sh sembrar && python3 tests/estres/webhooks.py"""
import json
import sys
import time
import urllib.request
from concurrent.futures import ThreadPoolExecutor

from cliente import Informe, aviso, datos, invariantes, ip_de, mp, ola3, pedir, reiniciar_limites, sql

D = datos()
EVENTO = D["eventos"]["pagos"]
informe = Informe("webhooks")
comprador = iter(D["compradores"])


def libres(n):
    # La consulta única esquiva la microcaché (1 s): aquí se necesita el estado de este instante.
    mapa = pedir("GET", f"/api/eventos/{EVENTO}/mapa?t={time.time_ns()}")[1]
    return [a["id"] for a in mapa["asientos"] if a["estatus"] == "disponible"][:n]


def orden(n=2, butacas=None, quien=None):
    s = quien or next(comprador)
    ids = butacas or libres(n)
    cuerpo = {"evento_id": EVENTO, "asiento_ids": ids}
    r = pedir("POST", "/api/boletos/reservar", s, cuerpo)
    assert r[0] == 200, r
    r = pedir("POST", "/api/boletos/comprar", s, {**cuerpo, "metodo_pago": "tarjeta"})
    assert r[0] == 201, r
    v = r[1]
    return {"id": v["venta_id"], "total": v["total"], "sesion": s, "butacas": ids}


def pago(o, **extra):
    return mp("/_ctl/pago", {"external_reference": f"ola3-{o['id']}", "amount": o["total"], "status": "approved", **extra})["id"]


def estado(o):
    return sql(f"SELECT estatus_pago FROM ventas WHERE id={o['id']}")[0][0]


def boletos(o):
    return dict((e, int(n)) for e, n in sql(f"SELECT estatus, COUNT(*) FROM accesos WHERE venta_id={o['id']} GROUP BY estatus"))


def reembolsos_mp(pid):
    return [r for r in mp("/_ctl/estado")["reembolsos"] if r["payment_id"] == pid]


def esperar(condicion, segundos=60):
    fin = time.time() + segundos
    while time.time() < fin:
        if condicion():
            return True
        time.sleep(2)
    return condicion()


def ventana():
    """El limitador de avisos cuenta por minuto y por IP: se parte de cero entre bloques grandes."""
    reiniciar_limites()


mp("/_ctl/reiniciar", {})
ventana()
# El buzón de la prueba empieza vacío (conserva los correos de corridas anteriores).
urllib.request.urlopen(urllib.request.Request(f"http://{ip_de('ola3-correo')}:8025/api/v1/messages", method="DELETE"), timeout=10)

print("1 · Duplicados simultáneos")
a = orden()
pa = pago(a)
with ThreadPoolExecutor(40) as hilos:
    respuestas = [r[0] for r in hilos.map(lambda _: aviso(pa), range(40))]
informe.ok("40 avisos idénticos a la vez responden 200", respuestas.count(200) == 40, {c: respuestas.count(c) for c in set(respuestas)})
informe.ok("la orden queda pagada una sola vez", estado(a) == "pagado" and boletos(a) == {"pendiente": 2}, (estado(a), boletos(a)))
n = int(sql(f"SELECT COUNT(*) FROM auditoria_eventos WHERE accion LIKE 'Venta exitosa%' AND JSON_EXTRACT(contexto,'$.venta_id')={a['id']}")[0][0])
informe.ok("una sola confirmación en la bitácora", n == 1, n)
correo = sql(f"SELECT correo FROM usuarios u JOIN ventas v ON v.usuario_id=u.id WHERE v.id={a['id']}")[0][0]
buzon = lambda: pedir_correos(correo)


def pedir_correos(destino):
    with urllib.request.urlopen(f"http://{ip_de('ola3-correo')}:8025/api/v1/search?query=to:{destino}", timeout=10) as r:
        return json.load(r)["messages_count"]


esperar(lambda: buzon() >= 1, 45)
time.sleep(5)
informe.ok("un solo correo de confirmación", buzon() == 1, buzon())

print("2 · Autenticidad")
b = orden()
pb = pago(b)
casos = {
    "firma con otro secreto": aviso(pb, secreto="no-es-el-secreto"),
    "sin firma": aviso(pb, cabeceras={"x-signature": None}),
    "firma ilegible": aviso(pb, cabeceras={"x-signature": "ts=abc,v1=zzz"}),
    "firmada hace 10 minutos": aviso(pb, ts=int(time.time()) - 600),
    "fechada 10 minutos adelante": aviso(pb, ts=int(time.time()) + 600),
    "firma de otro pago reutilizada": aviso(pb, firmar_id=pa),
}
for nombre, r in casos.items():
    informe.ok(f"rechaza: {nombre}", r[0] == 401, r[0])
informe.ok("ningún aviso rechazado cambió la orden", estado(b) == "pendiente", estado(b))

print("3 · Importes y referencias ajenas")
for nombre, extra in {"monto menor": {"amount": 1.0}, "monto mayor": {"amount": b["total"] + 1}, "otra moneda": {"currency": "USD"},
                      "referencia de otro entorno": {"external_reference": f"prod-{b['id']}"}}.items():
    r = aviso(pago(b, **extra))
    informe.ok(f"no confirma con {nombre}", r[0] == 200 and estado(b) == "pendiente", (r[0], estado(b)))
r = aviso(999999999)
informe.ok("pago inexistente no rompe ni confirma", r[0] in (200, 503) and estado(b) == "pendiente", r[0])
r = aviso(pb)
informe.ok("el aviso legítimo posterior sí confirma", estado(b) == "pagado", (r[0], estado(b)))

print("4 · Desorden: contracargo y avisos viejos")
ventana()
mp("/_ctl/pago", {"id": pa, "status": "charged_back"})
with ThreadPoolExecutor(20) as hilos:
    list(hilos.map(lambda _: aviso(pa), range(20)))
informe.ok("contracargo repetido: orden en contracargo y boletos revocados", estado(a) == "contracargo" and boletos(a) == {"revocado": 2}, (estado(a), boletos(a)))
aviso(pa)  # el aviso «de aprobación» llega tarde: manda el estado consultado
informe.ok("un aviso atrasado no revive la orden", estado(a) == "contracargo" and boletos(a) == {"revocado": 2}, estado(a))
c = orden()
pc = pago(c, status="cancelled")
aviso(pc)
informe.ok("intento anulado no cancela una orden sin cobrar", estado(c) == "pendiente", estado(c))
pc2 = pago(c)
aviso(pc2)
aviso(pc)
informe.ok("el segundo intento aprobado paga y el anulado viejo no la tumba", estado(c) == "pagado", estado(c))
pc3 = pago(c)
aviso(pc3)
informe.ok("segundo cobro de la misma orden se devuelve", esperar(lambda: len(reembolsos_mp(pc3)) == 1, 45) and estado(c) == "pagado", (len(reembolsos_mp(pc3)), estado(c)))

print("5 · Caída de Mercado Pago")
ventana()
e = orden()
f = orden()
pf = pago(f)
aviso(pf)
pe = pago(e)
for modo in ("error", "caido"):
    mp("/_ctl/modo", {"modo": modo})
    r = aviso(pe)
    informe.ok(f"aviso con Mercado Pago en «{modo}» pide reintento (5xx)", r[0] >= 500, r[0])
mp("/_ctl/modo", {"modo": "ok"})
mp("/_ctl/pago", {"id": pf, "status": "charged_back"})
mp("/_ctl/modo", {"modo": "error"})
r = aviso(pf)
informe.ok("contracargo durante la caída pide reintento (5xx)", r[0] >= 500, r[0])
inicio = time.time()
r = pedir("POST", "/api/boletos/comprar", next(comprador), {"evento_id": EVENTO, "asiento_ids": libres(1)})
mp("/_ctl/modo", {"modo": "ok"})
informe.ok("comprar sin reserva durante la caída no crea orden", r[0] == 422, r[0])
aviso(pe)
aviso(pf)
informe.ok("el reintento confirma el pago", estado(e) == "pagado", estado(e))
informe.ok("el reintento aplica el contracargo", estado(f) == "contracargo" and boletos(f) == {"revocado": 2}, (estado(f), boletos(f)))

g_quien = next(comprador)
g_butacas = libres(2)
pedir("POST", "/api/boletos/reservar", g_quien, {"evento_id": EVENTO, "asiento_ids": g_butacas})
mp("/_ctl/modo", {"modo": "error"})
r = pedir("POST", "/api/boletos/comprar", g_quien, {"evento_id": EVENTO, "asiento_ids": g_butacas, "metodo_pago": "tarjeta"})
informe.ok("sin preferencia: respuesta 502 clara y orden pendiente única", r[0] == 502, r[0])
mp("/_ctl/modo", {"modo": "ok"})
r2 = pedir("POST", "/api/boletos/comprar", g_quien, {"evento_id": EVENTO, "asiento_ids": g_butacas, "metodo_pago": "tarjeta"})
informe.ok("al volver, el reintento reutiliza la misma orden", r2[0] == 201 and r2[1]["venta_id"] == r[1]["venta_id"], (r2[0], r[1].get("venta_id"), r2[1].get("venta_id")))

print("6 · Aviso perdido y reconciliación")
h = orden()
pago(h)
sql(f"UPDATE ventas SET fecha_venta = fecha_venta - INTERVAL 11 MINUTE, created_at = created_at - INTERVAL 11 MINUTE WHERE id={h['id']}")
ola3("artisan", "kikiitick:reconciliar-pagos-pendientes")
informe.ok("sin aviso alguno, la reconciliación confirma", estado(h) == "pagado", estado(h))

print("7 · Pago tardío y reembolso con Mercado Pago caído")
ventana()
i = orden()
sql(f"UPDATE ventas SET fecha_venta = fecha_venta - INTERVAL 20 MINUTE, created_at = created_at - INTERVAL 20 MINUTE WHERE id={i['id']};"
    f"UPDATE asientos_evento SET reservado_hasta = UTC_TIMESTAMP() - INTERVAL 1 MINUTE, hold_hasta = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE venta_id={i['id']}")
ola3("artisan", "kikiitick:cancelar-ventas-pendientes-expiradas")
informe.ok("la orden abandonada se cancela y libera", estado(i) == "cancelado", estado(i))
j = orden(butacas=i["butacas"])
pj = pago(j)
aviso(pj)
pi = pago(i)
mp("/_ctl/modo", {"modo": "ok"})
aviso(pi)
mp("/_ctl/modo", {"modo": "error"})
ola3("artisan", "kikiitick:reembolsos")
informe.ok("pago tardío sin butacas: reembolso pendiente", estado(i) == "reembolso_pendiente" and not reembolsos_mp(pi), estado(i))
mp("/_ctl/modo", {"modo": "ok"})
ola3("artisan", "kikiitick:reembolsos")
with ThreadPoolExecutor(10) as hilos:
    list(hilos.map(lambda _: aviso(pi), range(10)))
ola3("artisan", "kikiitick:reembolsos")
informe.ok("exactamente un reembolso tras reintentos y avisos repetidos", len(reembolsos_mp(pi)) == 1 and estado(i) == "reembolsado", (len(reembolsos_mp(pi)), estado(i)))
informe.ok("quien compró después conserva sus butacas", estado(j) == "pagado" and boletos(j) == {"pendiente": 2}, (estado(j), boletos(j)))

print("8 · Avalancha")
ventana()
with ThreadPoolExecutor(30) as hilos:
    rafaga = [r[0] for r in hilos.map(lambda _: aviso(pj), range(200))]
informe.ok("avalancha: solo 200 o 429, sin 5xx", set(rafaga) <= {200, 429}, {c: rafaga.count(c) for c in set(rafaga)})

inv = invariantes()
informe.ok("invariantes de dinero e inventario", inv["ok"], inv["violaciones"])
sys.exit(informe.cerrar())
