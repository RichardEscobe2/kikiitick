#!/bin/bash
# Todos los guiones E2E, cada grupo con la configuración que necesita (lo usa la CI). Requiere `npm run build`.
#   tests/e2e/todos.sh [carpeta de capturas y registros]
set -u
cd "$(dirname "$0")/../.."
SALIDA=${1:-/tmp/kikitick-e2e}; mkdir -p "$SALIDA"
fallos=0
for s in smoke comprador saas organizador acceso bloque1 bloque2 "recorridos consolas" layouts visual fase1 fase21 fase22 fase23 fase24 endurecimiento; do
    n=$(echo "$s" | tr ' ' '+')
    extra=()
    [ "$s" = fase24 ] && extra=(TZ=UTC)
    [ "$s" = endurecimiento ] && extra=(KIKITICK_SEGUNDO_FACTOR=obligatorio)
    # shellcheck disable=SC2086
    if env "${extra[@]}" E2E_OUT="$SALIDA/capturas" TAILN=80 timeout 300 tests/e2e/run.sh $s > "$SALIDA/$n.log" 2>&1; then
        echo "OK    $n"
    else
        echo "FALLO $n"; tail -n 30 "$SALIDA/$n.log"; fallos=$((fallos + 1))
    fi
done
echo "Guiones con fallos: $fallos"
[ "$fallos" -eq 0 ]
