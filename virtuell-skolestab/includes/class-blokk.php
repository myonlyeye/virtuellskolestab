<?php
/**
 * Blokken «Virtuell skolestab» og kortkoden [virtuell_skolestab].
 */

defined( 'ABSPATH' ) || exit;

class SKS_Blokk {

	private static $konfig_lagt_til = false;

	public static function registrer() {
		wp_register_script( 'sks-app', SKS_URL . 'assets/app.js', array(), SKS_VERSJON, array( 'in_footer' => true ) );
		wp_register_style( 'sks-app', SKS_URL . 'assets/app.css', array(), SKS_VERSJON );
		register_block_type( SKS_MAPPE . 'blocks/skolestab' );
		add_shortcode( 'virtuell_skolestab', array( __CLASS__, 'kortkode' ) );
	}

	public static function kortkode( $attr ) {
		$attr = shortcode_atts( array( 'tittel' => __( 'Virtuell skolestab', 'virtuell-skolestab' ) ), $attr, 'virtuell_skolestab' );
		return self::vis( $attr, 'class="wp-block-virtuell-skolestab-skolestab"' );
	}

	/**
	 * HTML for blokken. Selve appen bygges av assets/app.js.
	 */
	public static function vis( $attr, $omslag_attr ) {
		if ( ! is_user_logged_in() && ! SKS_Innstillinger::kan_bruke() ) {
			return '<div ' . $omslag_attr . '><div class="sks-melding">' . sprintf(
				/* translators: %s: innloggingslenke */
				esc_html__( 'Du må %s for å bruke den virtuelle skolestaben.', 'virtuell-skolestab' ),
				'<a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'logge inn', 'virtuell-skolestab' ) . '</a>'
			) . '</div></div>';
		}
		if ( ! SKS_Innstillinger::kan_bruke() ) {
			return '<div ' . $omslag_attr . '><div class="sks-melding">' . esc_html__( 'Du har ikke tilgang til den virtuelle skolestaben.', 'virtuell-skolestab' ) . '</div></div>';
		}

		wp_enqueue_style( 'sks-app' );
		wp_enqueue_script( 'sks-app' );
		if ( ! self::$konfig_lagt_til ) {
			wp_add_inline_script( 'sks-app', 'window.sksKonfig = ' . wp_json_encode( self::konfig() ) . ';', 'before' );
			self::$konfig_lagt_til = true;
		}

		return '<div ' . $omslag_attr . '><div class="sks-app">'
			. '<noscript>' . esc_html__( 'Skolestaben trenger JavaScript.', 'virtuell-skolestab' ) . '</noscript>'
			. '<p class="sks-laster">' . esc_html__( 'Laster skolestaben …', 'virtuell-skolestab' ) . '</p>'
			. '</div></div>';
	}

	private static function konfig() {
		$innst  = SKS_Innstillinger::alle();
		$roller = array();
		foreach ( SKS_Roller::alle() as $id => $r ) {
			$roller[ $id ] = array(
				'navn'        => $r['navn'],
				'type'        => $r['type'],
				'beskrivelse' => $r['beskrivelse'],
			);
		}
		return array(
			'rot'              => esc_url_raw( rest_url( SKS_Rest::NS . '/' ) ),
			// Besøkende uten innlogging sender ingen engangsnøkkel. Da virker blokken også når
			// siden ligger i en hurtigbuffer.
			'nonce'            => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'gjest'            => ! is_user_logged_in(),
			'slettDager'       => (int) $innst['slett_etter_dager'],
			'loggInnUrl'       => wp_login_url( get_permalink() ),
			'roller'           => $roller,
			'leveranser'       => SKS_Rest::LEVERANSER,
			'rosStab'          => array_values( array_filter( SKS_Ros::STAB, array( 'SKS_Roller', 'finnes' ) ) ),
			'systemtyper'      => SKS_Ros::SYSTEMTYPER,
			'parallelle'       => (int) $innst['parallelle'],
			'maksRadgivere'    => (int) $innst['maks_radgivere'],
			'maksFiler'        => (int) $innst['maks_filer'],
			'maksByte'         => (int) min( $innst['maks_filstorrelse'] * MB_IN_BYTES, wp_max_upload_size() ),
			'maksForesporsel'  => (int) wp_max_upload_size(),
			'filtyper'         => array_merge( SKS_Sak::TEKSTTYPER, array_keys( SKS_Sak::GEMINITYPER ) ),
			'harNokkel'        => SKS_Innstillinger::har_nokkel(),
			'nokkelTekst'      => SKS_Innstillinger::mangler_nokkel_tekst(),
			'erAdmin'          => current_user_can( 'manage_options' ),
			'innstillingerUrl' => admin_url( 'options-general.php?page=virtuell-skolestab' ),
			'nettsok'          => (bool) $innst['nettsok'],
			'stoppEtterPlan'   => (bool) $innst['stopp_etter_plan'],
		);
	}
}
