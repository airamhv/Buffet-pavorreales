#!/bin/sh
set -eu

: "${PUBLIC_BASE_URL:?Configura la URL HTTPS pública del frontend}"
case "$PUBLIC_BASE_URL" in
    https://*/) ;;
    *) echo "PUBLIC_BASE_URL debe usar HTTPS y terminar en /" >&2; exit 1 ;;
esac

printf 'Listen %s\n' "$PORT" > /etc/apache2/ports.conf
export TZ=America/Mexico_City
a2dismod -q mpm_event mpm_worker
a2enmod -q mpm_prefork php8.3
exec apache2-foreground
