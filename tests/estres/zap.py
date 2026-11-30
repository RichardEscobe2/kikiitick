"""DAST autenticado por rol con OWASP ZAP, solo contra el entorno aislado. Una pasada por rol (incluido el visitante):
araña + escaneo activo, con las cookies ya sembradas de esa cuenta inyectadas en cada petición.
Requiere el stack sembrado:  tests/estres/ola3.sh sembrar && python3 tests/estres/zap.py"""
import json
import subprocess
import sys
import time
from pathlib import Path

from cliente import AQUI, DOMINIO, TMP, datos, ip_de

SALIDA = TMP / "resultados" / "zap"
SALIDA.mkdir(parents=True, exist_ok=True)
D = datos()


def cuenta(clave):
    for c in D["cuentas"]:
        if clave == "organizador2" and "+organizador2" in c["correo"]:
            return c
        if c["correo"].split("+")[-1].split("@")[0] == clave:
            return c
    raise KeyError(clave)


# (rol, sesión o None para el visitante, ruta inicial de la araña)
ROLES = [
    ("visitante", None, "/"),
    ("cliente", D["compradores"][20], "/mis-boletos"),
    ("vendedor", next(c for c in D["cuentas"] if c["correo"].startswith("cajero@")), "/pos"),
    ("acceso", cuenta("acceso"), "/puerta"),
    ("organizador", cuenta("organizador"), "/organizador/dashboard"),
    ("admin", cuenta("admin"), "/admin/solicitudes"),
]

# Vistas visibles cuyos enlaces alimentan la araña; evita rutas que cierran sesión, cobran o destruyen datos en la propia
# pasada (ZAP no sabe lo que significa un botón: eso lo controla esta lista y el patrón EXCLUIR).
RUTAS = {
    "visitante": ["/", "/login", "/registro", "/privacidad", "/solicitud/nueva"],
    "cliente": ["/", "/mis-boletos", "/perfil", "/perfil/datos", "/perfil/seguridad", "/perfil/compras", "/mis-solicitudes"],
    "vendedor": ["/pos", "/pos/mis-ventas", "/perfil"],
    "acceso": ["/puerta", "/perfil"],
    "organizador": ["/organizador/dashboard", "/organizador/eventos", "/organizador/recintos", "/organizador/taquillas",
                    "/organizador/corte-caja", "/organizador/personal-acceso", "/perfil"],
    "admin": ["/admin/solicitudes", "/admin/usuarios", "/admin/auditoria", "/perfil"],
}
# Nunca atacar: cierre de sesión, cambio de contraseña, borrado y cualquier acción de dinero o de puerta.
EXCLUIR = r".*(logout|cerrar-sesion|contrasena|boletos/comprar|boletos/reservar|comprar-pos|simular-pago|accesos/validar|usuarios/\d+$|teatros/\d+$|eventos/\d+$|cajeros/\d+$|personal-acceso/\d+$|zonas-evento/\d+$).*"


def config(rol, sesion, inicio):
    contexto = {
        "name": rol, "urls": [f"https://{DOMINIO}/"], "includePaths": [f"https://{DOMINIO}.*"],
        "excludePaths": [f"https://{DOMINIO}{EXCLUIR}"],
    }
    trabajos = [
        {"type": "replacer", "parameters": {}, "rules": ([{
            "description": "sesión sembrada", "url": "", "matchType": "REQ_HEADER", "matchRegex": False,
            "matchString": "Cookie", "replacementString": sesion["c"] + "; XSRF-TOKEN=" + sesion["x"], "initiators": [],
        }, {
            "description": "token CSRF", "url": "", "matchType": "REQ_HEADER", "matchRegex": False,
            "matchString": "X-XSRF-TOKEN", "replacementString": sesion["x"], "initiators": [],
        }] if sesion else [])},
        {"type": "spider", "parameters": {"context": rol, "url": f"https://{DOMINIO}{inicio}", "maxDuration": 3}},
        {"type": "passiveScan-wait", "parameters": {"maxDuration": 2}},
        {"type": "activeScan", "parameters": {"context": rol, "url": f"https://{DOMINIO}{inicio}", "maxRuleDurationInMins": 1, "maxScanDurationInMins": 6}},
        {"type": "report", "parameters": {"template": "traditional-json", "reportDir": "/zap/wrk", "reportFile": f"{rol}.json"}},
    ]
    return {"env": {"contexts": [contexto], "parameters": {"failOnError": False, "progressToStdout": True}}, "jobs": trabajos}


for rol, sesion, inicio in ROLES:
    print(f"== {rol}")
    cfg = config(rol, sesion, inicio)
    (SALIDA / f"{rol}.yaml").write_text(json.dumps(cfg))
    r = subprocess.run([
        "docker", "run", "--rm", "--network", "kikiitick_ola3_interna", "-v", f"{SALIDA}:/zap/wrk:rw",
        "--security-opt", "label=disable",
        "--add-host", f"{DOMINIO}:{ip_de('ola3-frontend')}", "-u", "zap",
        "ghcr.io/zaproxy/zaproxy:stable", "zap.sh", "-cmd", "-autorun", f"/zap/wrk/{rol}.yaml",
        "-config", "network.connection.sslRootCertData="+Path(TMP / "mp/ca.crt").read_text().replace("\n", "\\n"),
    ], capture_output=True, text=True, timeout=900)
    if "ERROR" in r.stdout[-4000:] and not (SALIDA / f"{rol}.json").exists():
        print(r.stdout[-2000:])

ACEPTABLES_SIN_SESION = {"Cookie No HttpOnly", "Cookie Without Secure Flag"}   # cookie CSRF, visible por diseño

resumen = []
peor = 0
for rol, sesion, _ in ROLES:
    f = SALIDA / f"{rol}.json"
    if not f.exists():
        resumen.append((rol, "SIN INFORME", []))
        peor = max(peor, 3)
        continue
    datos_zap = json.loads(f.read_text())
    altos, medios = [], []
    for sitio in datos_zap.get("site", []):
        for alerta in sitio.get("alerts", []):
            riesgo = alerta.get("riskdesc", "")
            nombre = alerta.get("name", "")
            if not sesion and nombre in ACEPTABLES_SIN_SESION:
                continue
            if riesgo.startswith("High"):
                altos.append(nombre)
            elif riesgo.startswith("Medium"):
                medios.append(nombre)
    peor = max(peor, 2 if altos else (1 if medios else 0))
    resumen.append((rol, f"{len(altos)} alto(s), {len(medios)} medio(s)", sorted(set(altos + medios))))

print("\n== Resumen OWASP ZAP por rol (sin hallazgos altos abiertos es el criterio de aceptación)")
for rol, cuenta_, nombres in resumen:
    print(f"  {rol:12s} {cuenta_}")
    for n in nombres:
        print(f"      - {n}")
(SALIDA / "resumen.json").write_text(json.dumps(resumen, ensure_ascii=False, indent=1))
sys.exit(1 if peor >= 2 else 0)
