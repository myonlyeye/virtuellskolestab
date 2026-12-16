<?php
// Installerer WordPress og aktiverer utvidelsene. Kjøres av oppsett.sh.
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST'] = 'localhost:8080';
require __DIR__ . '/wp/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

if ( ! is_blog_installed() ) {
	wp_install( 'Skoletest', 'admin', 'admin@example.com', true, '', 'passord123' );
}
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'active_plugins', array( 'ai-engine/ai-engine.php', 'sqlite-database-integration/load.php', 'virtuell-skolestab/virtuell-skolestab.php' ) );
if ( ! get_user_by( 'login', 'saksbehandler' ) ) {
	wp_insert_user(
		array(
			'user_login' => 'saksbehandler',
			'user_pass'  => 'passord123',
			'user_email' => 's@example.com',
			'role'       => 'author',
		)
	);
}
echo "WordPress er installert.\n";
