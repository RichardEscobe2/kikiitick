"""Mercado Pago simulado para la Ola 3. Solo existe dentro de la red aislada, donde responde como api.mercadopago.com.

API que usa KikiiTick: preferencias, consulta y búsqueda de pagos y reembolsos. Las rutas /_ctl/* gobiernan la prueba.
"""
import json
import ssl
import threading
import time
import uuid
from datetime import datetime, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

cerrojo = threading.Lock()
pagos, reembolsos, claves = {}, [], {}
estado = {"modo": "ok", "siguiente": 900000001, "preferencias": 0, "consultas": 0}


def ahora():
    return datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%S.000+00:00")


class Manejador(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"

    def log_message(self, *_):
        pass

    def responder(self, codigo, cuerpo):
        datos = json.dumps(cuerpo).encode()
        self.send_response(codigo)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(datos)))
        self.end_headers()
        self.wfile.write(datos)

    def cuerpo(self):
        n = int(self.headers.get("Content-Length") or 0)
        try:
            return json.loads(self.rfile.read(n) or b"{}")
        except ValueError:
            return {}

    def averiado(self):
        modo = estado["modo"]
        if modo == "caido":
            self.close_connection = True
            self.connection.close()
            return True
        if modo == "error":
            self.responder(500, {"message": "simulated error", "status": 500})
            return True
        if modo == "lento":
            time.sleep(8)
        return False

    def do_GET(self):
        u = urlparse(self.path)
        if u.path == "/_ctl/estado":
            with cerrojo:
                return self.responder(200, {**estado, "pagos": list(pagos.values()), "reembolsos": reembolsos})
        if self.averiado():
            return
        with cerrojo:
            estado["consultas"] += 1
            if u.path == "/v1/payments/search":
                ref = parse_qs(u.query).get("external_reference", [""])[0]
                lista = [p for p in pagos.values() if p["external_reference"] == ref]
                return self.responder(200, {"paging": {"total": len(lista), "limit": 30, "offset": 0}, "results": lista})
            trozos = u.path.strip("/").split("/")
            if trozos[:2] == ["v1", "payments"] and len(trozos) == 3 and trozos[2].isdigit():
                p = pagos.get(int(trozos[2]))
                return self.responder(200, p) if p else self.responder(404, {"message": "not found", "status": 404})
        self.responder(404, {"message": "not found", "status": 404})

    def do_POST(self):
        u = urlparse(self.path)
        datos = self.cuerpo()
        if u.path == "/_ctl/reiniciar":
            with cerrojo:
                pagos.clear()
                claves.clear()
                reembolsos.clear()
                estado.update({"modo": "ok", "preferencias": 0, "consultas": 0})
            return self.responder(200, {"ok": True})
        if u.path == "/_ctl/modo":
            estado["modo"] = datos.get("modo", "ok")
            return self.responder(200, {"modo": estado["modo"]})
        if u.path == "/_ctl/pago":
            with cerrojo:
                pid = int(datos.get("id") or estado["siguiente"])
                estado["siguiente"] = max(estado["siguiente"] + 1, pid + 1)
                previo = pagos.get(pid, {})
                pagos[pid] = {
                    "id": pid, "status": datos.get("status", previo.get("status", "approved")),
                    "external_reference": datos.get("external_reference", previo.get("external_reference")),
                    "transaction_amount": datos.get("amount", previo.get("transaction_amount")),
                    "currency_id": datos.get("currency", "MXN"), "date_created": previo.get("date_created", ahora()),
                    "date_approved": previo.get("date_approved", ahora()),
                }
                return self.responder(200, pagos[pid])
        if self.averiado():
            return
        if u.path == "/checkout/preferences":
            with cerrojo:
                estado["preferencias"] += 1
            pref = str(uuid.uuid4())
            return self.responder(201, {"id": pref, "init_point": "https://mp.ola3.test/pagar/" + pref,
                                        "external_reference": datos.get("external_reference")})
        trozos = u.path.strip("/").split("/")
        if len(trozos) == 4 and trozos[:2] == ["v1", "payments"] and trozos[3] == "refunds":
            with cerrojo:
                p = pagos.get(int(trozos[2]))
                if not p:
                    return self.responder(404, {"message": "not found", "status": 404})
                clave = self.headers.get("X-Idempotency-Key")
                if clave in claves:
                    return self.responder(201, claves[clave])
                if p["status"] == "refunded":
                    return self.responder(400, {"message": "already refunded", "status": 400})
                r = {"id": len(reembolsos) + 1, "payment_id": p["id"], "amount": p["transaction_amount"],
                     "status": "approved", "clave": clave}
                reembolsos.append(r)
                claves[clave] = r
                p["status"] = "refunded"
                return self.responder(201, r)
        self.responder(404, {"message": "not found", "status": 404})


if __name__ == "__main__":
    servidor = ThreadingHTTPServer(("0.0.0.0", 443), Manejador)
    contexto = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    contexto.load_cert_chain("/certs/mp.crt", "/certs/mp.key")
    servidor.socket = contexto.wrap_socket(servidor.socket, server_side=True)
    print("Mercado Pago simulado en :443")
    servidor.serve_forever()
