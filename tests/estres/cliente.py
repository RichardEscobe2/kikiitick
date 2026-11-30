"""Cliente HTTP de la Ola 3 (solo biblioteca estándar). Corre en el anfitrión y habla con el stack aislado por la red
interna de Docker: nunca resuelve nombres públicos, así que no puede alcanzar producción."""
import hashlib
import hmac
import http.client
import ipaddress
import json
import os
import ssl
import subprocess
import time
import uuid
from pathlib import Path

AQUI = Path(__file__).resolve().parent
TMP = Path(os.environ.get("OLA3_TMP", Path.home() / ".cache/kikiitick_ola3"))
DOMINIO = "ola3.kikiitick.test"
ENTORNO = dict(l.split("=", 1) for l in (TMP / "env").read_text().splitlines() if "=" in l)

contexto = ssl.create_default_context()
contexto.check_hostname = False
contexto.verify_mode = ssl.CERT_NONE


def ip_de(contenedor):
    ip = subprocess.run(["docker", "inspect", "--format", "{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}", contenedor],
                        capture_output=True, text=True, check=True).stdout.strip()
    if not ipaddress.ip_address(ip).is_private:
        raise SystemExit(f"{contenedor} no tiene una dirección privada: la prueba se detiene.")
    return ip


class Conexion(http.client.HTTPSConnection):
    """Conecta a la IP del contenedor presentando el nombre de la prueba (SNI y Host)."""

    def __init__(self, ip, nombre, timeout):
        super().__init__(ip, 443, context=contexto, timeout=timeout)
        self.nombre = nombre

    def connect(self):
        import socket
        crudo = socket.create_connection((self.host, self.port), self.timeout)
        self.sock = contexto.wrap_socket(crudo, server_hostname=self.nombre)


IPS = {}


def pedir(metodo, ruta, sesion=None, cuerpo=None, cabeceras=None, destino=("ola3-frontend", DOMINIO), timeout=30):
    """Devuelve (estado, json|texto, cabeceras). Estado 0 = sin respuesta."""
    contenedor, nombre = destino
    IPS.setdefault(contenedor, ip_de(contenedor))
    c = {"Host": nombre, "Accept": "application/json"}
    if sesion:
        c.update({"Cookie": sesion["c"], "X-XSRF-TOKEN": sesion["x"], "Referer": f"https://{DOMINIO}/", "Origin": f"https://{DOMINIO}"})
    datos = None
    if cuerpo is not None:
        datos = cuerpo if isinstance(cuerpo, (bytes, str)) else json.dumps(cuerpo)
        c["Content-Type"] = "application/json"
    c.update(cabeceras or {})
    try:
        con = Conexion(IPS[contenedor], nombre, timeout)
        con.request(metodo, ruta, body=datos, headers=c)
        r = con.getresponse()
        texto = r.read().decode("utf-8", "replace")
        salida = (r.status, texto, {k.lower(): v for k, v in r.getheaders()})
        con.close()
    except (OSError, http.client.HTTPException) as e:
        IPS.pop(contenedor, None)
        return 0, str(e), {}
    try:
        return salida[0], json.loads(texto), salida[2]
    except ValueError:
        return salida


def mp(ruta, cuerpo=None):
    metodo = "POST" if cuerpo is not None else "GET"
    return pedir(metodo, ruta, cuerpo=cuerpo, destino=("ola3-mp", "api.mercadopago.com"))[1]


def datos():
    return json.loads((TMP / "resultados/datos.json").read_text())


def ola3(*args, entrada=None):
    return subprocess.run([str(AQUI / "ola3.sh"), *args], capture_output=True, text=True, input=entrada, timeout=900).stdout


def sql(consulta):
    orden = 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u"$MARIADB_USER" "$MARIADB_DATABASE" -N -B'
    r = subprocess.run(["docker", "exec", "-i", "ola3-db", "sh", "-c", orden], input=consulta, capture_output=True, text=True, timeout=60)
    if r.returncode:
        raise RuntimeError(r.stderr.strip())
    return [l.split("\t") for l in r.stdout.splitlines()]


def reiniciar_limites():
    """Pone a cero los límites de peticiones: viven en la memoria de PHP-FPM (APCu) y en la caché de la base."""
    ola3("artisan", "cache:clear")
    subprocess.run(["docker", "exec", "ola3-backend", "sh", "-c", "kill -USR2 $(pgrep -o -f 'php-fpm: master')"], check=True, timeout=30)
    for _ in range(40):
        time.sleep(0.5)
        if pedir("GET", "/up", timeout=5)[0] == 200:
            return


def invariantes():
    return json.loads(ola3("invariantes").strip().splitlines()[-1])


def aviso(pago_id, tipo="payment", ts=None, secreto=None, cabeceras=None, firmar_id=None):
    """Envía un aviso de Mercado Pago firmado como lo hace Mercado Pago."""
    ts = str(int(time.time()) if ts is None else ts)
    solicitud = str(uuid.uuid4())
    manifiesto = f"id:{firmar_id or pago_id};request-id:{solicitud};ts:{ts};"
    firma = hmac.new((secreto or ENTORNO["MERCADOPAGO_WEBHOOK_SECRET"]).encode(), manifiesto.encode(), hashlib.sha256).hexdigest()
    c = {"x-signature": f"ts={ts},v1={firma}", "x-request-id": solicitud}
    c.update(cabeceras or {})
    return pedir("POST", f"/api/pagos/webhook?data.id={pago_id}&type={tipo}", cuerpo={"type": tipo, "data": {"id": str(pago_id)}},
                 cabeceras={k: v for k, v in c.items() if v is not None})


class Informe:
    def __init__(self, nombre):
        self.nombre, self.filas, self.inicio = nombre, [], time.time()

    def ok(self, caso, condicion, detalle=""):
        self.filas.append({"caso": caso, "ok": bool(condicion), "detalle": str(detalle)[:300]})
        print(("  ✔ " if condicion else "  ✘ ") + caso + (f" · {detalle}" if detalle else ""), flush=True)
        return condicion

    def cerrar(self):
        fallos = [f for f in self.filas if not f["ok"]]
        (TMP / "resultados" / f"{self.nombre}.json").write_text(json.dumps(self.filas, ensure_ascii=False, indent=1))
        print(f"{self.nombre}: {len(self.filas) - len(fallos)}/{len(self.filas)} correctas en {time.time() - self.inicio:.0f} s")
        return 1 if fallos else 0
