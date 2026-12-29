#!/bin/sh
# Installs the Contao project on the first start and starts Apache.
set -eu

sed -i 's/^Listen 80$/Listen 8094/' /etc/apache2/ports.conf
console() { php vendor/bin/contao-console "$@"; }

if [ ! -f vendor/autoload.php ]; then
    echo "Installing Contao and the bundle with Composer …"
    composer install --no-interaction --no-progress
fi

if [ ! -f var/.configured ]; then
    echo "Setting up Contao …"
    console contao:migrate --no-interaction --no-backup
    console contao:user:create --username=admin --name=Administrator --email=admin@example.org \
        --password='Admin123!local' --language=en --admin --no-interaction
    if [ -f docker/configure.php ]; then
        php docker/configure.php
    fi
    console cache:clear
    touch var/.configured
fi

chown -R www-data:www-data var public assets files system 2>/dev/null || true
# Locks created by the console commands above (as root) must be usable by Apache.
rm -rf /tmp/symfony-lock

exec docker-php-entrypoint "$@"
