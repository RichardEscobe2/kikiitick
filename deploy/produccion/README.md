# Producción

Plantillas reproducibles; ningún secreto vive en Git (todo en `.env.docker` del servidor).

| Archivo | Qué es |
|---|---|
| `compose.yml` | Ajustes TLS; enlazar como `docker-compose.override.yml` |
| `../../docker/nginx/produccion.conf.template` | Nginx con TLS (`${KIKITICK_DOMINIO}`) |
| `endurecer_host.sh` | Cortafuegos, SSH y fail2ban (`sudo`) |
| `../desplegar.sh` | Despliegue con respaldo y reversión |
| `../monitor/vigilar.sh` | Vigilancia cada 5 min (`vigilar.sh instalar`) |
| `../respaldo/` | Respaldos cifrados y restauración de prueba |

## Servidor nuevo
1. Ubuntu con Docker y certbot; clonar el repositorio en `~/kikiitick`.
2. `.env.docker` a partir de `.env.docker.example` (incluye `KIKITICK_DOMINIO`, `APP_ENV=production`, `FRONTEND_PORT=80`).
3. Certificado inicial (modo standalone) y después renovación por webroot en `/var/www/certbot`, con
   `renew_hook = docker exec kikiitick-frontend nginx -s reload`.
4. `ln -sfn deploy/produccion/compose.yml docker-compose.override.yml`
5. `deploy/desplegar.sh`, `deploy/respaldo/instalar.sh <clave.asc>`, `deploy/monitor/vigilar.sh instalar`.
6. `sudo deploy/produccion/endurecer_host.sh` (mantener una sesión SSH abierta y probar otra antes de cerrar).
7. En AWS: el grupo de seguridad solo debe abrir 22 (idealmente por origen), 80 y 443.

## Si el correo falla y nadie puede entrar como administrador
`KIKITICK_SEGUNDO_FACTOR=desactivado` en `.env.docker`, recrear `backend`, y volver a `auto` en cuanto se arregle.
