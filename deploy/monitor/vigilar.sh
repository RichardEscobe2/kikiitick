#!/usr/bin/env bash
# Vigilancia del servidor (cron cada 5 min). Comprueba salud, disco, respaldo, cola y certificado; si algo falla lo anota
# y avisa a los administradores con `kikiitick:alerta` (que no repite el mismo aviso en 6 horas).
#   vigilar.sh            comprueba
#   vigilar.sh instalar   añade la línea al crontab
set -uo pipefail
umask 077
export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
APP=${KIKITICK_APP:-$HOME/kikiitick}
BASE=${KIKITICK_MONITOR:-$HOME/monitor_kikiitick}
RESPALDOS=${KIKITICK_RESPALDOS:-$HOME/respaldos_kikiitick}
mkdir -p "$BASE"; REGISTRO="$BASE/registro.log"

if [ "${1:-}" = instalar ]; then
    linea="*/5 * * * * $APP/deploy/monitor/vigilar.sh >> $BASE/cron.log 2>&1"
    { crontab -l 2>/dev/null | grep -v 'deploy/monitor/vigilar.sh' || true; echo "$linea"; } | crontab -
    crontab -l | grep vigilar.sh; exit 0
fi

cd "$APP" || exit 2
D=(docker compose --env-file .env.docker)
dominio=$(sed -n 's/^KIKITICK_DOMINIO=//p' .env.docker)
fallos=()

sanos=$("${D[@]}" ps --format '{{.Health}}' </dev/null 2>/dev/null | grep -c '^healthy$')
[ "$sanos" -ge 3 ] || fallos+=("Solo $sanos de 3 contenedores sanos")
[ -z "$dominio" ] || curl -fsS -m 15 -o /dev/null --resolve "$dominio:443:127.0.0.1" "https://$dominio/up" || fallos+=("La web no responde en https://$dominio/up")
uso=$(df --output=pcent / | tail -1 | tr -dc '0-9')
[ "$uso" -lt 85 ] || fallos+=("Disco al ${uso}%")
if [ -f "$RESPALDOS/ultimo_estado" ]; then
    read -r estado _ < "$RESPALDOS/ultimo_estado"
    [ "$estado" = FALLO ] && fallos+=("El último respaldo falló")
    [ "$estado" = SIN_COPIA_EXTERNA ] && fallos+=("El último respaldo no salió del servidor")
    [ $(( $(date +%s) - $(stat -c %Y "$RESPALDOS/ultimo_estado") )) -lt 93600 ] || fallos+=("Sin respaldo desde hace más de 26 horas")
fi
trabajos=$("${D[@]}" exec -T backend php artisan tinker --execute='echo DB::table("failed_jobs")->where("failed_at", ">=", now()->subDay())->count();' </dev/null 2>/dev/null | tr -dc '0-9')
[ "${trabajos:-0}" -eq 0 ] || fallos+=("$trabajos trabajo(s) de la cola fallidos en 24 h (correos o reembolsos)")
if [ -n "$dominio" ]; then
    fin=$(echo | openssl s_client -connect 127.0.0.1:443 -servername "$dominio" 2>/dev/null | openssl x509 -noout -enddate 2>/dev/null | cut -d= -f2)
    [ -z "$fin" ] || [ $(( ($(date -d "$fin" +%s) - $(date +%s)) / 86400 )) -ge 15 ] || fallos+=("El certificado TLS vence en menos de 15 días")
fi

ahora=$(date -u +%Y-%m-%dT%H:%M:%SZ)
if [ ${#fallos[@]} -eq 0 ]; then echo "OK $ahora" > "$BASE/ultimo_estado"; exit 0; fi
for f in "${fallos[@]}"; do
    echo "$ahora $f" >> "$REGISTRO"
    # Si el backend está caído el aviso no puede salir: queda en el registro.
    "${D[@]}" exec -T backend php artisan kikiitick:alerta "$f" </dev/null >/dev/null 2>&1 || echo "$ahora sin enviar: $f" >> "$REGISTRO"
done
echo "FALLO $ahora" > "$BASE/ultimo_estado"
tail -n 2000 "$REGISTRO" > "$REGISTRO.tmp" && mv "$REGISTRO.tmp" "$REGISTRO"
exit 1
