# Respaldo y recuperación

| Guion | Dónde corre | Para qué |
|---|---|---|
| `instalar.sh <clave_publica.asc>` | servidor | importa la clave pública, crea la configuración y programa el respaldo diario (09:15 UTC) |
| `respaldar.sh` | servidor (cron) | volcado, archivos y configuración, cifrados; 14 diarios y 8 semanales |
| `traer_respaldos.sh` | equipo externo | descarga los respaldos cifrados y verifica huellas |
| `probar_restauracion.sh` | equipo con la clave privada | restaura en un MariaDB desechable y compara conteos y archivos |

- Estado del último respaldo: `~/respaldos_kikiitick/ultimo_estado`; detalle en `registro.log` y `cron.log`.
- **La clave privada nunca va al servidor ni a Git. Sin ella los respaldos no se pueden leer:** guarda una copia en otro medio.
- Copia externa automática: define `COPIA_EXTERNA_CMD` en `~/respaldos_kikiitick/config` (recibe la ruta del archivo).

## Recuperación ante desastre
1. Servidor nuevo con Docker, clonar el repositorio.
2. Descifrar el respaldo en un equipo con la clave privada y extraer `config.tar.gz` en la carpeta del proyecto (restaura `.env.docker`).
3. `docker compose --env-file .env.docker up -d --build db`, cargar `bd.sql.gz` en la base y copiar `archivos.tar.gz` al volumen `storage/app`.
4. Levantar `backend` y `frontend`, comprobar `/up` y ejecutar `php artisan kikiitick:archivos-huerfanos`.
