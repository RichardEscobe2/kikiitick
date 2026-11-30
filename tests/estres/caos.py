"""Caos y recuperación bajo carga: reinicios abruptos, procesos muertos, base caída y alertas.
Requiere el stack arriba:  python3 tests/estres/caos.py"""
import json
import os
import subprocess
import sys
import tempfile
import threading
import time

from cliente import AQUI, DOMINIO, TMP, Informe, invariantes, ip_de, ola3, pedir, sql

RAIZ = AQUI.parent.parent
informe = Informe("caos")


def docker(*args):
    return subprocess.run(["docker", *args], capture_output=True, text=True, timeout=120).stdout


linea, parar = [], threading.Event()


def sondear():
    while not parar.is_set():
        t = time.time()
        # La consulta única esquiva la microcaché: se mide si el sistema responde de verdad.
        estado = pedir("GET", f"/api/eventos?sonda={time.time_ns()}", timeout=5)[0]
        linea.append((t, estado))
        time.sleep(max(0, 0.5 - (time.time() - t)))


def corte(nombre, accion, maximo=90):
    """Ejecuta la avería y mide cuánto tarda el sitio en volver a responder 200 de forma sostenida."""
    inicio = time.time()
    accion()
    limite = inicio + maximo
    vuelta = None
    while time.time() < limite:
        time.sleep(1)
        tras = [(t, e) for t, e in linea if t >= inicio]
        if len(tras) > 6 and all(e == 200 for _, e in tras[-6:]):
            malos = [t for t, e in tras if e != 200]
            vuelta = (max(malos) - inicio + 0.5) if malos else 0.0
            break
    codigos = {}
    for t, e in linea:
        if inicio <= t <= time.time():
            codigos[e] = codigos.get(e, 0) + 1
    informe.ok(f"{nombre}: se recupera sin intervención", vuelta is not None,
               f"{vuelta:.1f} s sin servicio · sondas {codigos}" if vuelta is not None else f"sin recuperar en {maximo} s · {codigos}")


def vigilar(base, **extra):
    entorno = {**os.environ, "KIKITICK_APP": str(RAIZ), "KIKITICK_MONITOR": base, "KIKITICK_RESPALDOS": base + "/sin-respaldos",
               "KIKITICK_DOMINIO": DOMINIO, "KIKITICK_IP": ip_de("ola3-frontend"), "KIKITICK_CURL": "-k",
               "KIKITICK_COMPOSE": f"docker compose --project-directory {RAIZ} --env-file {TMP}/env -f {RAIZ}/docker-compose.yml -f {RAIZ}/deploy/produccion/compose.yml -f {AQUI}/compose.yml",
               "OLA3_TMP": str(TMP), "OLA3_ARNES": str(AQUI), **extra}
    r = subprocess.run([str(RAIZ / "deploy/monitor/vigilar.sh")], env=entorno, capture_output=True, text=True, timeout=120)
    registro = open(base + "/registro.log").read() if os.path.exists(base + "/registro.log") else ""
    return r.returncode, registro


def correos_de_alerta():
    import urllib.request
    with urllib.request.urlopen(f"http://{ip_de('ola3-correo')}:8025/api/v1/search?query=subject:Alerta", timeout=10) as r:
        return json.load(r)["messages_count"]


ola3("sembrar")
base = tempfile.mkdtemp(prefix="ola3-monitor-")
codigo, registro = vigilar(base)
informe.ok("vigilancia en verde con todo sano", codigo == 0, registro[-200:])

carga = subprocess.Popen([str(AQUI / "ola3.sh"), "k6", "preventa.js", "-e", "VUS=200", "-e", "SUBIDA=30s", "-e", "MESETA=5m", "-e", "SALIDA=caos_carga"],
                         stdout=open(TMP / "resultados/caos_carga.txt", "w"), stderr=subprocess.DEVNULL)
hilo = threading.Thread(target=sondear, daemon=True)
hilo.start()
time.sleep(60)
corte("reinicio abrupto de la base (SIGKILL)", lambda: docker("restart", "-t", "0", "ola3-db"))
time.sleep(30)
corte("reinicio abrupto del backend (SIGKILL)", lambda: docker("restart", "-t", "0", "ola3-backend"))
time.sleep(30)
corte("muerte del proceso maestro de PHP-FPM", lambda: docker("exec", "ola3-backend", "sh", "-c", "pkill -9 -f 'php-fpm: master'"))
time.sleep(20)
docker("exec", "ola3-backend", "sh", "-c", "pkill -9 -f 'queue:work'; pkill -9 -f 'schedule:work'")
time.sleep(8)
procesos = docker("exec", "ola3-backend", "ps", "-o", "args")
informe.ok("supervisor levanta la cola y el programador", "queue:work" in procesos and "schedule:work" in procesos)

caido = {}


def apagar_base():
    docker("stop", "-t", "0", "ola3-db")
    time.sleep(5)
    caido["salud"] = pedir("GET", "/up", timeout=10)[0]
    caido["api"] = pedir("GET", f"/api/eventos?sin-base={time.time_ns()}", timeout=20)
    caido["cartelera"] = pedir("GET", "/api/eventos", timeout=10)[0]
    caido["vigia"] = vigilar(base)
    time.sleep(10)
    caido["arranque"] = time.time()
    docker("start", "ola3-db")


corte("base apagada y encendida de nuevo", apagar_base, 150)
tras = [t for t, e in linea if t > caido["arranque"] and e != 200]
informe.ok("al volver la base, el sitio responde en menos de 30 s", (max(tras, default=caido["arranque"]) - caido["arranque"]) < 30,
           f"{max(tras, default=caido['arranque']) - caido['arranque']:.1f} s")
estado_api, cuerpo = caido["api"][0], json.dumps(caido["api"][1], ensure_ascii=False)
informe.ok("sin base: error controlado, sin trazas ni SQL", estado_api in (0, 500, 502, 503, 504) and "SQLSTATE" not in cuerpo and "vendor/" not in cuerpo, (estado_api, cuerpo[:120]))
informe.ok("sin base: la cartelera ya publicada se sigue sirviendo o falla limpia", caido["cartelera"] in (0, 200, 500, 502, 503, 504), caido["cartelera"])
informe.ok("la vigilancia detecta la avería", caido["vigia"][0] != 0 and ("contenedores sanos" in caido["vigia"][1] or "no responde" in caido["vigia"][1]) and "0002002" not in caido["vigia"][1], caido["vigia"][1][-320:])

carga.wait(timeout=600)
parar.set()
time.sleep(45)
codigo, registro = vigilar(base)
informe.ok("vigilancia en verde tras recuperar", codigo == 0, registro[-200:] if codigo else "")
antes = correos_de_alerta()
codigo, registro = vigilar(base, KIKITICK_DISCO_MAX="1")
time.sleep(12)
informe.ok("una alerta llega por correo a los administradores", codigo != 0 and correos_de_alerta() > antes, (antes, correos_de_alerta()))

pendientes = int(sql("SELECT COUNT(*) FROM jobs")[0][0])
fallidos = int(sql("SELECT COUNT(*) FROM failed_jobs")[0][0])
informe.ok("la cola quedó vacía y sin trabajos perdidos", pendientes == 0 and fallidos == 0, (pendientes, fallidos))
inv = invariantes()
informe.ok("invariantes de dinero e inventario tras el caos", inv["ok"], inv["violaciones"])
sin_linea = sql("SELECT COUNT(*) FROM asientos_evento s JOIN ventas v ON v.id=s.venta_id WHERE v.estatus_pago='cancelado' AND s.estado<>'disponible' AND s.reservado_por_usuario_id=v.usuario_id")[0][0]
informe.ok("ninguna orden cancelada retiene butacas", int(sin_linea) == 0, sin_linea)
print(open(TMP / "resultados/caos_carga.txt").read())
sys.exit(informe.cerrar())
