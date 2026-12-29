#!/bin/sh
# Installs the WordPress project on the first start and starts Apache.
set -eu

sed -i 's/^Listen 80$/Listen 8090/' /etc/apache2/ports.conf
wp() { command wp --allow-root "$@"; }

if [ ! -f vendor/autoload.php ]; then
    echo "Installing WordPress and the plugin with Composer …"
    composer install --no-interaction --no-progress
fi

if ! wp core is-installed 2>/dev/null; then
    echo "Setting up WordPress …"
    wp core install --url=http://localhost:8090 --title='OpenID Connect Authentication (local)' \
        --admin_user=admin --admin_password='Admin123!local' --admin_email=admin@example.org --skip-email
    wp rewrite structure '/%postname%/' --hard
    wp plugin activate oidcauthentication
    wp post create --post_type=page --post_status=publish --post_title='Members' --post_name=members \
        --post_content='<!-- wp:shortcode -->[oidcauthentication_login redirect_to="/members/"]<!-- /wp:shortcode -->'
fi

mkdir -p wordpress/wp-content/uploads
chown -R www-data:www-data wordpress/wp-content/uploads 2>/dev/null || true

exec docker-php-entrypoint "$@"
