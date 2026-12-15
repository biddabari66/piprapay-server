#!/bin/sh
# The web root is a persistent volume: seed it with PipraPay on first boot, then leave it alone
# so the installer's config, uploads, plugins and in-app updates survive redeploys.
set -e
ROOT=/var/www/html
if [ ! -f "$ROOT/index.php" ]; then cp -a /opt/piprapay/. "$ROOT"/; fi
chown -R www-data:www-data "$ROOT"
PORT="${PORT:-80}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-enabled/000-default.conf
exec apache2-foreground
