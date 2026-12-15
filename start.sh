#!/bin/sh
# The web root is a persistent volume: seed it with PipraPay on first boot, then leave it alone
# so the installer's config, uploads, plugins and in-app updates survive redeploys.
set -e
# Railway sometimes ends up with two Apache MPMs enabled; mod_php needs prefork only.
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
[ -e /etc/apache2/mods-enabled/mpm_prefork.load ] || a2enmod mpm_prefork >/dev/null
ROOT=/var/www/html
if [ ! -f "$ROOT/index.php" ]; then cp -a /opt/piprapay/. "$ROOT"/; fi
cp /opt/bridge/sms-hook.php "$ROOT/sms-hook.php"
chown -R www-data:www-data "$ROOT"
PORT="${PORT:-80}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-enabled/000-default.conf
exec apache2-foreground
