#!/usr/bin/env bash
# Corre los escalones de preventa sembrando de cero en cada uno y deja métricas, recursos e invariantes.
#   tests/estres/carga.sh <etiqueta> [niveles…]      (por defecto 200 500 1000)
set -uo pipefail
AQUI=$(cd "$(dirname "$0")" && pwd)
export OLA3_TMP=${OLA3_TMP:-$HOME/.cache/kikiitick_ola3}
etiqueta=$1; shift
niveles=("$@"); [ ${#niveles[@]} -gt 0 ] || niveles=(200 500 1000)
for n in "${niveles[@]}"; do
    s="${etiqueta}_$n"; R="$OLA3_TMP/resultados"
    echo "===== $s"
    "$AQUI/ola3.sh" sembrar | tail -1
    "$AQUI/ola3.sh" compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -e "SET GLOBAL slow_query_log=1, long_query_time=0.1, log_output=\"TABLE\"; TRUNCATE mysql.slow_log"'
    desde=$(date -u +%Y-%m-%dT%H:%M:%SZ)
    ( while :; do docker stats --no-stream --format '{{.Name}};{{.CPUPerc}};{{.MemUsage}}' ola3-db ola3-backend ola3-frontend; sleep 5; done ) > "$R/$s.recursos" 2>/dev/null &
    muestreo=$!
    "$AQUI/ola3.sh" k6 preventa.js -e VUS="$n" -e SUBIDA="${SUBIDA:-60s}" -e MESETA="${MESETA:-3m}" -e SALIDA="$s" 2>&1 | grep -v "^time="
    kill "$muestreo" 2>/dev/null; wait "$muestreo" 2>/dev/null
    awk -F';' '{c=$2; sub(/%/,"",c); split($3,m," "); v=m[1]; u=v; sub(/[0-9.]+/,"",u); sub(/[A-Za-z]+/,"",v); if(u=="GiB") v*=1024; if(c+0>C[$1]) C[$1]=c+0; S[$1]+=c; N[$1]++; if(v+0>M[$1]) M[$1]=v+0} END {for(k in N) printf "recursos %s: CPU media %.0f%% máx %.0f%% · memoria máx %.0f MiB\n", k, S[k]/N[k], C[k], M[k]}' "$R/$s.recursos"
    docker logs --since "$desde" ola3-backend 2>&1 | grep -c "max_children" | sed 's/^/avisos max_children: /'
    docker logs --since "$desde" ola3-frontend 2>&1 | grep -E "\[error\]|\[crit\]|\[alert\]" | sed -E 's/^[0-9\/: ]+//; s/#[0-9]+: \*[0-9]+ //; s/, client:.*//' | sort | uniq -c | sort -rn | head -4
    "$AQUI/ola3.sh" compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -N -e "SELECT COUNT(*), ROUND(AVG(TIME_TO_SEC(query_time))*1000), LEFT(REPLACE(CONVERT(sql_text USING utf8mb4), CHAR(10), \" \"),140) q FROM mysql.slow_log GROUP BY LEFT(sql_text,60) ORDER BY COUNT(*)*AVG(TIME_TO_SEC(query_time)) DESC LIMIT 5"'
    "$AQUI/ola3.sh" invariantes
    docker inspect --format '{{.Name}} reinicios={{.RestartCount}} oom={{.State.OOMKilled}}' ola3-db ola3-backend ola3-frontend
done
