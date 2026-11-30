#!/usr/bin/env python3
"""Imprime líneas KIKITICK_CLAVE_<CUENTA>=<aleatoria> para añadirlas a un archivo de entorno que NO se versiona."""
import secrets
import string

CUENTAS = ["ADMIN", "ORGANIZADOR", "TAQUILLA", "CLIENTE", "ACCESO", "ORGANIZADOR2", "TAQUILLA2", "TAQUILLA3", "ACCESO2"]
# Sin comillas, `$`, `#` ni espacios: el valor se lee igual en .env, Docker Compose y la terminal.
SIMBOLOS = "-_.!%+="


def clave(largo: int = 24) -> str:
    clases = [string.ascii_uppercase, string.ascii_lowercase, string.digits, SIMBOLOS]
    letras = [secrets.choice(c) for c in clases] + [secrets.choice("".join(clases)) for _ in range(largo - len(clases))]
    secrets.SystemRandom().shuffle(letras)
    return "".join(letras)


if __name__ == "__main__":
    print()
    for cuenta in CUENTAS:
        print(f"KIKITICK_CLAVE_{cuenta}={clave()}")
