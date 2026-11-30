#!/usr/bin/env bash
# Perímetro del servidor (ejecutar con sudo; idempotente): cortafuegos, SSH sin reenvíos y fail2ban.
# El puerto 22 se permite ANTES de activar el cortafuegos. Docker publica 80/443 por su cuenta (es lo previsto).
set -euo pipefail
[ "$(id -u)" = 0 ] || { echo "Ejecuta con sudo."; exit 1; }

ufw allow 22/tcp >/dev/null
ufw allow 80/tcp >/dev/null
ufw allow 443/tcp >/dev/null
ufw default deny incoming >/dev/null
ufw default allow outgoing >/dev/null
ufw --force enable >/dev/null

# El primer valor que lee sshd gana: este archivo va antes que los de la imagen de la nube.
cat > /etc/ssh/sshd_config.d/00-kikiitick.conf <<'CONF'
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
X11Forwarding no
AllowAgentForwarding no
AllowTcpForwarding no
MaxAuthTries 4
LoginGraceTime 30
ClientAliveInterval 300
ClientAliveCountMax 2
CONF
sshd -t
systemctl reload ssh

if ! command -v fail2ban-client >/dev/null; then
    DEBIAN_FRONTEND=noninteractive apt-get update -qq
    DEBIAN_FRONTEND=noninteractive apt-get install -y -qq fail2ban >/dev/null
fi
cat > /etc/fail2ban/jail.d/kikiitick.conf <<'CONF'
[sshd]
enabled = true
backend = systemd
maxretry = 5
findtime = 10m
bantime = 1h
bantime.increment = true
CONF
systemctl enable --now fail2ban >/dev/null
systemctl restart fail2ban

ufw status verbose | head -12
sshd -T | grep -E '^(permitrootlogin|passwordauthentication|x11forwarding|allowtcpforwarding|allowagentforwarding|maxauthtries) '
