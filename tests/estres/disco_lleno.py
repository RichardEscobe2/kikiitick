"""Disco lleno (volúmenes en memoria de tamaño fijo, ver disco.yml): la aplicación debe fallar sin corromper y volver sola."""
import sys
import time

from cliente import Informe, datos, invariantes, ola3, pedir, sql
import subprocess

informe = Informe("disco")


def en(contenedor, orden):
    # En el backend se escribe como www-data (el dueño del volumen; su root no tiene capacidades).
    usuario = ["--user", "0"] if contenedor == "ola3-db" else []
    return subprocess.run(["docker", "exec", *usuario, contenedor, "sh", "-c", orden], capture_output=True, text=True, timeout=120)


ola3("sembrar")
D = datos()
EVENTO = D["eventos"]["preventa1"]
quien = iter(D["compradores"])


def comprar():
    # La consulta única esquiva la microcaché: hace falta el estado de este instante.
    mapa = pedir("GET", f"/api/eventos/{EVENTO}/mapa?t={time.time_ns()}", timeout=20)
    if mapa[0] != 200:
        return mapa[0], mapa[1]
    ids = [a["id"] for a in mapa[1]["asientos"] if a["estatus"] == "disponible"][:2]
    s = next(quien)
    r = pedir("POST", "/api/boletos/reservar", s, {"evento_id": EVENTO, "asiento_ids": ids}, timeout=20)
    if r[0] != 200:
        return r[0], r[1]
    r = pedir("POST", "/api/boletos/comprar", s, {"evento_id": EVENTO, "asiento_ids": ids, "metodo_pago": "tarjeta"}, timeout=20)
    return r[0], r[1]


informe.ok("compra normal antes de llenar", comprar()[0] == 201)

en("ola3-backend", "dd if=/dev/zero of=/var/www/html/storage/app/relleno bs=1M 2>/dev/null; true")
libre = en("ola3-backend", "df -P /var/www/html/storage | tail -1").stdout.split()[4]
informe.ok("el volumen de la aplicación quedó realmente lleno", libre == "100%", libre)
r = comprar()
informe.ok(f"almacenamiento al {libre}: la compra sigue o falla limpia", r[0] in (201, 500, 503) and "SQLSTATE" not in str(r[1]), r[0])
informe.ok("almacenamiento lleno: la salud responde", pedir("GET", "/up")[0] in (200, 500), pedir("GET", "/up")[0])
en("ola3-backend", "rm -f /var/www/html/storage/app/relleno")
informe.ok("al liberar, vuelve sin reiniciar", comprar()[0] == 201)

en("ola3-db", "dd if=/dev/zero of=/var/lib/mysql/relleno bs=1M 2>/dev/null; true")
libre = en("ola3-db", "df -P /var/lib/mysql | tail -1").stdout.split()[4]
informe.ok("el volumen de la base quedó realmente lleno", libre == "100%", libre)
resultados = [comprar()[0] for _ in range(6)]
informe.ok(f"base al {libre}: sin fugas de errores internos", set(resultados) <= {0, 201, 422, 500, 502, 503, 504}, resultados)
en("ola3-db", "rm -f /var/lib/mysql/relleno")
time.sleep(20)
despues = [comprar()[0] for _ in range(3)]
informe.ok("al liberar la base, vuelve sin reiniciar", despues[-1] == 201, despues)
inv = invariantes()
informe.ok("invariantes tras el disco lleno", inv["ok"], inv["violaciones"])
sys.exit(informe.cerrar())
