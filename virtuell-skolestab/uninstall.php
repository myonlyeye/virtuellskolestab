<?php
/**
 * Fjerner innstillinger, saker og saksmapper når utvidelsen slettes.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'sks_innstillinger' );

$saker = get_posts(
	array(
		'post_type'      => 'sks_sak',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $saker as $id ) {
	wp_delete_post( $id, true );
}

$opplasting = wp_upload_dir( null, false );
$mappe      = defined( 'SKS_LAGRINGSMAPPE' ) && SKS_LAGRINGSMAPPE ? SKS_LAGRINGSMAPPE : $opplasting['basedir'] . '/virtuell-skolestab';
if ( is_dir( $mappe ) ) {
	$elementer = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $mappe, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $elementer as $el ) {
		$el->isDir() ? rmdir( $el->getPathname() ) : unlink( $el->getPathname() ); // phpcs:ignore
	}
	rmdir( $mappe ); // phpcs:ignore
}
wp_clear_scheduled_hook( 'sks_daglig_opprydding' );
