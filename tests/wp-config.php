<?php
// WordPress-oppsett for testnettstedet. Kopieres til wp/wp-config.php av oppsett.sh.
// SQLite i stedet for MySQL, og ingen kall ut av maskinen: alle modellkall går til mock-gemini.php.
define( 'DB_NAME', 'wp' ); define( 'DB_USER', '' ); define( 'DB_PASSWORD', '' ); define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8mb4' ); define( 'DB_COLLATE', '' );
define( 'DB_DIR', __DIR__ . '/wp-content/database/' ); define( 'DB_FILE', 'wp.sqlite' );
define( 'AUTH_KEY', 'test-a1' ); define( 'SECURE_AUTH_KEY', 'test-a2' ); define( 'LOGGED_IN_KEY', 'test-a3' ); define( 'NONCE_KEY', 'test-a4' );
define( 'AUTH_SALT', 'test-b1' ); define( 'SECURE_AUTH_SALT', 'test-b2' ); define( 'LOGGED_IN_SALT', 'test-b3' ); define( 'NONCE_SALT', 'test-b4' );
$table_prefix = 'wp_';
define( 'WP_DEBUG', true ); define( 'WP_DEBUG_LOG', true ); define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HOME', 'http://localhost:8080' ); define( 'WP_SITEURL', 'http://localhost:8080' );
define( 'SKS_GEMINI_BASE_URL', 'http://127.0.0.1:8090' );
define( 'WP_HTTP_BLOCK_EXTERNAL', true ); define( 'WP_ACCESSIBLE_HOSTS', '127.0.0.1' );
define( 'DISABLE_WP_CRON', true );
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require_once ABSPATH . 'wp-settings.php';
