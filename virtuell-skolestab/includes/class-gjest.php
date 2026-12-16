<?php
/**
 * Besøkende som ikke er logget inn.
 *
 * En besøkende får en tilfeldig nøkkel i en informasjonskapsel (sks_gjest). Sakene knyttes
 * til en hash av nøkkelen, slik at bare samme nettleser ser dem. Forespørsler som endrer
 * noe, må ha feltet X-SKS-Klient, som andre nettsteder ikke kan sette uten å bli stoppet av
 * nettleseren (CSRF-vern i tillegg til SameSite=Lax på informasjonskapselen).
 */

defined( 'ABSPATH' ) || exit;

class SKS_Gjest {

	const COOKIE = 'sks_gjest';

	public static function er_gjest() {
		return ! is_user_logged_in();
	}

	public static function tillatt() {
		return (bool) SKS_Innstillinger::hent( 'gjester' );
	}

	/**
	 * Nøkkelen fra informasjonskapselen, eller null.
	 */
	public static function token() {
		$t = isset( $_COOKIE[ self::COOKIE ] ) ? (string) wp_unslash( $_COOKIE[ self::COOKIE ] ) : ''; // phpcs:ignore
		return preg_match( '/^[a-f0-9]{40}$/', $t ) ? $t : null;
	}

	/**
	 * Sørger for at den besøkende har en nøkkel, og setter informasjonskapselen ved behov.
	 */
	public static function sikre_token() {
		$t = self::token();
		if ( $t ) {
			return $t;
		}
		$t     = bin2hex( random_bytes( 20 ) );
		$dager = (int) SKS_Innstillinger::hent( 'slett_etter_dager' );
		$dager = $dager > 0 ? max( 30, $dager ) : 365;
		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$t,
				array(
					'expires'  => time() + $dager * DAY_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		$_COOKIE[ self::COOKIE ] = $t;
		return $t;
	}

	/**
	 * Hash av nøkkelen, som lagres på saken. Nøkkelen selv lagres ikke.
	 */
	public static function hash( $token = null ) {
		$token = null === $token ? self::token() : $token;
		return $token ? hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ) : null;
	}

	/**
	 * Kommer forespørselen fra blokken (og ikke fra et annet nettsted)?
	 */
	public static function fra_blokken( WP_REST_Request $r ) {
		return '1' === (string) $r->get_header( 'x_sks_klient' );
	}

	/**
	 * Begrenser hvor mange saker en besøkende kan starte per døgn, både per nettleser og per IP-adresse.
	 */
	public static function sjekk_grense() {
		$grense = (int) SKS_Innstillinger::hent( 'gjest_saker_per_dogn' );
		if ( $grense <= 0 ) {
			return;
		}
		foreach ( self::grensenokler() as $n ) {
			if ( (int) get_transient( $n ) >= $grense ) {
				throw new Exception(
					sprintf(
						/* translators: %d: antall saker */
						_n( 'Du kan starte høyst %d sak per døgn uten å logge inn. Prøv igjen senere.', 'Du kan starte høyst %d saker per døgn uten å logge inn. Prøv igjen senere.', $grense, 'virtuell-skolestab' ),
						$grense
					)
				);
			}
		}
	}

	/**
	 * Teller en ny sak mot grensen.
	 */
	public static function tell_sak() {
		foreach ( self::grensenokler() as $n ) {
			set_transient( $n, (int) get_transient( $n ) + 1, DAY_IN_SECONDS );
		}
	}

	private static function grensenokler() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore
		return array( 'sks_gi_' . md5( $ip . wp_salt( 'nonce' ) ), 'sks_gt_' . substr( (string) self::hash(), 0, 32 ) );
	}
}
