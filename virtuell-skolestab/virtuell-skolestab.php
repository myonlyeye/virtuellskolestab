<?php
/**
 * Plugin Name:       Virtuell skolestab
 * Description:       En skolesjef med en stab av KI-rådgivere som utreder saker fra oppvekstsektoren. Last opp dokumenter, gi skolesjefen et oppdrag, og la rådgiverne arbeide parallelt gjennom Gemini-API-et eller miljøene i AI Engine. Resultatet er saksframlegg og notater som Word-dokumenter.
 * Version:           1.11.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Virtuell skolestab
 * License:           GPL-2.0-or-later
 * Text Domain:       virtuell-skolestab
 */

defined( 'ABSPATH' ) || exit;

define( 'SKS_VERSJON', '1.11.0' );
define( 'SKS_FIL', __FILE__ );
define( 'SKS_MAPPE', plugin_dir_path( __FILE__ ) );
define( 'SKS_URL', plugin_dir_url( __FILE__ ) );

require_once SKS_MAPPE . 'includes/class-innstillinger.php';
require_once SKS_MAPPE . 'includes/class-ai-engine.php';
require_once SKS_MAPPE . 'includes/class-motor.php';
require_once SKS_MAPPE . 'includes/class-gjest.php';
require_once SKS_MAPPE . 'includes/class-roller.php';
require_once SKS_MAPPE . 'includes/class-gemini.php';
require_once SKS_MAPPE . 'includes/class-tekstuttrekk.php';
require_once SKS_MAPPE . 'includes/class-docx.php';
require_once SKS_MAPPE . 'includes/class-sak.php';
require_once SKS_MAPPE . 'includes/class-kildekontroll.php';
require_once SKS_MAPPE . 'includes/class-orkestrering.php';
require_once SKS_MAPPE . 'includes/class-samtale.php';
require_once SKS_MAPPE . 'includes/class-rest.php';
require_once SKS_MAPPE . 'includes/class-blokk.php';

add_action( 'init', array( 'SKS_Sak', 'registrer_posttype' ) );
add_action( 'init', array( 'SKS_Blokk', 'registrer' ) );
add_action( 'rest_api_init', array( 'SKS_Rest', 'registrer' ) );
add_action( 'admin_menu', array( 'SKS_Innstillinger', 'meny' ) );
add_action( 'admin_init', array( 'SKS_Innstillinger', 'registrer' ) );
add_action( 'sks_daglig_opprydding', array( 'SKS_Sak', 'rydd_gamle_saker' ) );

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $lenker ) {
		$lenker[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=virtuell-skolestab' ) ) . '">' . esc_html__( 'Innstillinger', 'virtuell-skolestab' ) . '</a>';
		return $lenker;
	}
);

register_activation_hook(
	__FILE__,
	function () {
		SKS_Sak::registrer_posttype();
		SKS_Sak::lagringsmappe();
		if ( ! wp_next_scheduled( 'sks_daglig_opprydding' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'sks_daglig_opprydding' );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'sks_daglig_opprydding' );
	}
);
