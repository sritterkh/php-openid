#!/bin/sh
# Installs the TYPO3 project on the first start and starts Apache.
set -eu

sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf

if [ ! -f vendor/autoload.php ]; then
    echo "Installing the TYPO3 project with Composer …"
    composer install --no-interaction --no-progress
fi

if [ ! -f config/system/settings.php ]; then
    echo "Setting up TYPO3 …"
    vendor/bin/typo3 setup --no-interaction --force \
        --server-type=apache \
        --driver=mysqli --host=db --port=3306 --dbname=typo3 --username=typo3 --password=typo3 \
        --admin-username=admin --admin-user-password='Admin123!local' --admin-email=admin@example.org \
        --project-name='OIDC Authentication (local)' \
        --create-site='http://localhost:8080/'
    php docker/configure.php
    vendor/bin/typo3 cache:flush
fi

chown -R www-data:www-data var public/fileadmin public/typo3temp 2>/dev/null || true

exec docker-php-entrypoint "$@"
