#!/bin/sh
# Installs the Symfony application on the first start and starts Apache.
set -eu

sed -i 's/^Listen 80$/Listen 8092/' /etc/apache2/ports.conf

if [ ! -f vendor/autoload_runtime.php ]; then
    echo "Installing the application with Composer …"
    composer install --no-interaction --no-progress
fi

php bin/console cache:clear
mkdir -p var
chown -R www-data:www-data var

exec docker-php-entrypoint "$@"
