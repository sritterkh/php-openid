<?php

// Configuration of the local WordPress installation (not for production: fixed keys and passwords).

declare(strict_types=1);

// Dependencies of the plugin, installed by Composer from the monorepository (path repositories).
require __DIR__ . '/vendor/autoload.php';

define('DB_NAME', 'wordpress');
define('DB_USER', 'wordpress');
define('DB_PASSWORD', 'wordpress');
define('DB_HOST', 'db');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
$table_prefix = 'wp_';

// Fixed keys for the local installation: secrets stored in the settings are encrypted with them.
foreach (['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'] as $name) {
    define($name, 'local-only-' . strtolower($name) . '-0123456789abcdefghijklmnopqrstuvwxyz');
}

define('WP_HOME', 'http://localhost:8090');
define('WP_SITEURL', 'http://localhost:8090');
define('WP_ENVIRONMENT_TYPE', 'local');
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
define('DISALLOW_FILE_EDIT', true);

// Providers as code (read-only on the settings page). Set OIDCAUTHENTICATION_AS_CODE=0 in docker-compose.yml to
// maintain providers under Settings › OpenID Connect instead.
if (getenv('OIDCAUTHENTICATION_AS_CODE') !== '0') {
    define('OIDCAUTHENTICATION_CONFIG', __DIR__ . '/oidcauthentication.yaml');
}

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/wordpress/');
}

require_once ABSPATH . 'wp-settings.php';
