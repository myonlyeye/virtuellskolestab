<?php
/**
 * En sak: bestilling, dokumenter, notater og ferdige dokumenter.
 *
 * Saken er en privat innleggstype med metadata. Filene ligger i en egen mappe under
 * uploads/virtuell-skolestab/ med et tilfeldig navn og sperres mot direkte nedlasting.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Sak {

	const POSTTYPE = 'sks_sak';

	const TEKSTTYPER  = array( 'docx', 'odt', 'xlsx', 'pptx', 'txt', 'md', 'csv', 'html', 'htm', 'rtf' );
	const GEMINITYPER = array(
		'pdf'  => 'application/pdf',
		'png'  => 'image/png',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'webp' => 'image/webp',
	);

	public static function registrer_posttype() {
		register_post_type(
			self::POSTTYPE,
			array(
				'label'               => __( 'Skolestabsaker', 'virtuell-skolestab' ),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'supports'            => array( 'title', 'author' ),
				'capability_type'     => 'post',
			)
		);
	}

	/**
	 * Rotmappen for alle saker. Kan flyttes ut av webroten med konstanten SKS_LAGRINGSMAPPE.
	 */
	public static function lagringsmappe() {
		if ( defined( 'SKS_LAGRINGSMAPPE' ) && SKS_LAGRINGSMAPPE ) {
			$mappe = SKS_LAGRINGSMAPPE;
		} else {
			$opplasting = wp_upload_dir( null, false );
			$mappe      = $opplasting['basedir'] . '/virtuell-skolestab';
		}
		$mappe = untrailingslashit( apply_filters( 'sks_lagringsmappe', $mappe ) );
		if ( ! is_dir( $mappe ) ) {
			wp_mkdir_p( $mappe );
		}
		$vern = array(
			'.htaccess'  => "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'index.php'  => "<?php // Stille.\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $vern as $navn => $innhold ) {
			if ( ! file_exists( $mappe . '/' . $navn ) ) {
				file_put_contents( $mappe . '/' . $navn, $innhold ); // phpcs:ignore
			}
		}
		return $mappe;
	}

	public static function mappe( $id ) {
		$navn = get_post_meta( $id, '_sks_mappe', true );
		if ( ! $navn || ! preg_match( '/^[a-f0-9]{32}$/', $navn ) ) {
			return null;
		}
		return self::lagringsmappe() . '/' . $navn;
	}

	/**
	 * Saken hvis brukeren har lov til å se den.
	 */
	public static function hent( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::POSTTYPE !== $post->post_type ) {
			return null;
		}
		if ( is_user_logged_in() ) {
			if ( (int) $post->post_author !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
				return null;
			}
			return $post;
		}
		// Besøkende uten innlogging ser bare saker de selv har startet i denne nettleseren.
		$hash = SKS_Gjest::hash();
		if ( ! $hash || 0 !== (int) $post->post_author || ! hash_equals( (string) get_post_meta( $post->ID, '_sks_gjest', true ), $hash ) ) {
			return null;
		}
		return $post;
	}

	public static function bestilling( $id ) {
		$b = get_post_meta( $id, '_sks_bestilling', true );
		return is_array( $b ) ? $b : array();
	}

	public static function dokumenter( $id ) {
		$d = get_post_meta( $id, '_sks_dokumenter', true );
		return is_array( $d ) ? $d : array();
	}

	/* ------------------------------------------------------------------ */
	/* Filer i saksmappen                                                  */
	/* ------------------------------------------------------------------ */

	private static function trygg_sti( $id, $relativ ) {
		if ( ! preg_match( '#^(?:(?:kilder|notater|ut|logg|versjoner)/)?[a-z0-9æøå][a-z0-9æøå._\- ]*$#iu', $relativ ) || false !== strpos( $relativ, '..' ) ) {
			throw new Exception( 'Ugyldig filnavn.' );
		}
		$mappe = self::mappe( $id );
		if ( ! $mappe ) {
			throw new Exception( __( 'Saksmappen finnes ikke.', 'virtuell-skolestab' ) );
		}
		return $mappe . '/' . $relativ;
	}

	public static function les( $id, $relativ ) {
		$sti = self::trygg_sti( $id, $relativ );
		return file_exists( $sti ) ? (string) file_get_contents( $sti ) : null; // phpcs:ignore
	}

	public static function skriv( $id, $relativ, $innhold ) {
		$sti = self::trygg_sti( $id, $relativ );
		if ( ! is_dir( dirname( $sti ) ) ) {
			wp_mkdir_p( dirname( $sti ) );
		}
		file_put_contents( $sti, $innhold, LOCK_EX ); // phpcs:ignore
	}

	public static function slett_fil( $id, $relativ ) {
		try {
			$sti = self::trygg_sti( $id, $relativ );
		} catch ( Exception $e ) {
			return;
		}
		if ( file_exists( $sti ) ) {
			unlink( $sti ); // phpcs:ignore
		}
	}

	public static function finnes( $id, $relativ ) {
		try {
			return file_exists( self::trygg_sti( $id, $relativ ) );
		} catch ( Exception $e ) {
			return false;
		}
	}

	public static function sti( $id, $relativ ) {
		return self::trygg_sti( $id, $relativ );
	}

	/* ------------------------------------------------------------------ */
	/* Oppgaver (status for hvert steg)                                   */
	/* ------------------------------------------------------------------ */

	public static function oppgave( $id, $nokkel ) {
		wp_cache_delete( $id, 'post_meta' );
		$o = get_post_meta( $id, '_sks_o_' . $nokkel, true );
		return is_array( $o ) ? $o : null;
	}

	public static function sett_oppgave( $id, $nokkel, array $data ) {
		update_post_meta( $id, '_sks_o_' . $nokkel, $data );
	}

	public static function alle_oppgaver( $id ) {
		wp_cache_delete( $id, 'post_meta' );
		$ut = array();
		foreach ( get_post_meta( $id ) as $nokkel => $verdier ) {
			if ( 0 === strpos( $nokkel, '_sks_o_' ) ) {
				$verdi = maybe_unserialize( $verdier[0] );
				if ( is_array( $verdi ) ) {
					$ut[ substr( $nokkel, 7 ) ] = $verdi;
				}
			}
		}
		return $ut;
	}

	/**
	 * Sletter statusen for et steg. Bruken (tokens) legges til i «tidligere», slik at
	 * totalen for saken stemmer også når et steg kjøres på nytt.
	 */
	public static function nullstill_oppgave( $id, $nokkel ) {
		$gammel = self::oppgave( $id, $nokkel );
		if ( $gammel && ! empty( $gammel['bruk'] ) ) {
			$sum = self::oppgave( $id, 'tidligere' );
			$sum = $sum ? $sum : array(
				'status' => 'ferdig',
				'bruk'   => array(),
			);
			foreach ( (array) ( $gammel['bruk'] ?? array() ) as $k => $v ) {
				$sum['bruk'][ $k ] = (int) ( $sum['bruk'][ $k ] ?? 0 ) + (int) $v;
			}
			self::sett_oppgave( $id, 'tidligere', $sum );
		}
		delete_post_meta( $id, '_sks_o_' . $nokkel );
	}

	/* ------------------------------------------------------------------ */
	/* Opprette og slette                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Oppretter en sak med bestilling og dokumenter.
	 *
	 * @param array $bestilling Rensede felt fra skjemaet.
	 * @param array $filer      Liste med array( name, tmp_name, size, error ).
	 * @return int Sakens ID.
	 * @throws Exception Ved ugyldige filer eller feil ved opplasting til Gemini.
	 */
	public static function opprett( array $bestilling, array $filer ) {
		$innst     = SKS_Innstillinger::alle();
		$maks_byte = (int) $innst['maks_filstorrelse'] * MB_IN_BYTES;

		if ( count( $filer ) > (int) $innst['maks_filer'] ) {
			throw new Exception( sprintf( __( 'Du kan laste opp høyst %d filer per sak.', 'virtuell-skolestab' ), $innst['maks_filer'] ) );
		}
		foreach ( $filer as $fil ) {
			$ext = strtolower( pathinfo( $fil['name'], PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, self::TEKSTTYPER, true ) && ! isset( self::GEMINITYPER[ $ext ] ) ) {
				throw new Exception( sprintf( __( 'Filtypen .%1$s støttes ikke (%2$s).', 'virtuell-skolestab' ), $ext, $fil['name'] ) );
			}
			if ( UPLOAD_ERR_OK !== (int) $fil['error'] ) {
				throw new Exception( sprintf( __( 'Opplastingen av %s feilet. Filen kan være større enn serveren tillater.', 'virtuell-skolestab' ), $fil['name'] ) );
			}
			if ( (int) $fil['size'] > $maks_byte ) {
				throw new Exception( sprintf( __( '%1$s er større enn grensen på %2$d MB.', 'virtuell-skolestab' ), $fil['name'], $innst['maks_filstorrelse'] ) );
			}
		}

		$id = wp_insert_post(
			array(
				'post_type'   => self::POSTTYPE,
				'post_status' => 'private',
				'post_title'  => $bestilling['tittel'],
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			throw new Exception( $id->get_error_message() );
		}
		update_post_meta( $id, '_sks_mappe', bin2hex( random_bytes( 16 ) ) );
		if ( ! is_user_logged_in() ) {
			update_post_meta( $id, '_sks_gjest', SKS_Gjest::hash( SKS_Gjest::sikre_token() ) );
		}
		update_post_meta( $id, '_sks_bestilling', $bestilling );
		$mappe = self::mappe( $id );
		wp_mkdir_p( $mappe . '/kilder' );
		wp_mkdir_p( $mappe . '/notater' );
		wp_mkdir_p( $mappe . '/ut' );

		try {
			$dokumenter = array();
			$brukt      = array();
			foreach ( $filer as $fil ) {
				$dokumenter[] = self::ta_imot_fil( $id, $fil, $brukt );
			}
			update_post_meta( $id, '_sks_dokumenter', $dokumenter );
		} catch ( Exception $e ) {
			self::slett( $id );
			throw $e;
		}
		return $id;
	}

	private static function ta_imot_fil( $id, array $fil, array &$brukt ) {
		$ext      = strtolower( pathinfo( $fil['name'], PATHINFO_EXTENSION ) );
		$grunn    = sanitize_file_name( remove_accents( pathinfo( $fil['name'], PATHINFO_FILENAME ) ) );
		$grunn    = $grunn ? mb_substr( $grunn, 0, 80 ) : 'dokument';
		$filnavn  = $grunn . '.' . $ext;
		$teller   = 2;
		while ( isset( $brukt[ strtolower( $filnavn ) ] ) ) {
			$filnavn = $grunn . '-' . $teller++ . '.' . $ext;
		}
		$brukt[ strtolower( $filnavn ) ] = true;
		$sti                             = self::sti( $id, 'kilder/' . $filnavn );
		$flyttet                         = is_uploaded_file( $fil['tmp_name'] ) ? move_uploaded_file( $fil['tmp_name'], $sti ) : copy( $fil['tmp_name'], $sti );
		if ( ! $flyttet ) {
			throw new Exception( sprintf( __( 'Klarte ikke å lagre %s.', 'virtuell-skolestab' ), $fil['name'] ) );
		}

		$dok = array(
			'navn'      => sanitize_text_field( $fil['name'] ),
			'fil'       => $filnavn,
			'ext'       => $ext,
			'storrelse' => filesize( $sti ),
		);

		if ( isset( self::GEMINITYPER[ $ext ] ) ) {
			$mime = self::GEMINITYPER[ $ext ];
			if ( 'pdf' === $ext ) {
				$hode = (string) file_get_contents( $sti, false, null, 0, 5 ); // phpcs:ignore
				if ( '%PDF-' !== $hode ) {
					throw new Exception( sprintf( __( '%s ser ikke ut til å være en PDF-fil.', 'virtuell-skolestab' ), $fil['name'] ) );
				}
			} elseif ( false === @getimagesize( $sti ) ) { // phpcs:ignore
				throw new Exception( sprintf( __( '%s ser ikke ut til å være et bilde.', 'virtuell-skolestab' ), $fil['name'] ) );
			}
			// Filen lastes opp til Gemini først når en Gemini-modell trenger den (se gemini_filer()).
			$dok['type'] = 'fil';
			$dok['mime'] = $mime;
		} else {
			$tekst = SKS_Tekstuttrekk::hent( $sti, $ext );
			if ( '' === trim( $tekst ) ) {
				throw new Exception( sprintf( __( 'Fant ingen tekst i %s.', 'virtuell-skolestab' ), $fil['name'] ) );
			}
			self::skriv( $id, 'kilder/' . $filnavn . '.txt', $tekst );
			$dok['type'] = 'tekst';
			$dok['tegn'] = mb_strlen( $tekst );
		}
		return $dok;
	}

	/**
	 * Er dokumentet en fil som sendes som den er (PDF eller bilde), ikke som uttrukket tekst?
	 */
	public static function er_fil( array $dok ) {
		return in_array( $dok['type'] ?? '', array( 'fil', 'gemini' ), true );
	}

	/**
	 * Laster opp sakens PDF-er og bilder til Gemini Files API for denne nøkkelen, og fornyer
	 * dem før de utløper (Gemini sletter filer etter 48 timer). Opplastingene lagres per
	 * nøkkel, fordi en fil bare kan brukes med nøkkelen som lastet den opp.
	 *
	 * @return array Dokumentindeks => array( uri, mime ).
	 */
	public static function gemini_filer( $id, $nokkel ) {
		$dokumenter = self::dokumenter( $id );
		$trengs     = array_filter( $dokumenter, array( __CLASS__, 'er_fil' ) );
		if ( ! $trengs ) {
			return array();
		}
		$hash = substr( md5( $nokkel ), 0, 12 );
		$meta = '_sks_gfil_' . $hash;
		$las  = 'sks_gl_' . $id . '_' . $hash;

		// Flere rådgivere kan starte samtidig. Bare én laster opp; de andre venter.
		$frist = time() + 300;
		while ( ! self::ta_las( $las ) ) {
			if ( time() - (int) get_option( $las ) > 600 ) {
				delete_option( $las );
				continue;
			}
			if ( time() > $frist ) {
				throw new Exception( __( 'Ventet for lenge på at dokumentene skulle bli lastet opp til Gemini.', 'virtuell-skolestab' ) );
			}
			sleep( 2 );
		}
		try {
			wp_cache_delete( $id, 'post_meta' );
			$opp    = get_post_meta( $id, $meta, true );
			$opp    = is_array( $opp ) ? $opp : array();
			$gemini = new SKS_Gemini( $nokkel );
			foreach ( $trengs as $i => $dok ) {
				if ( isset( $opp[ $i ] ) && time() - (int) $opp[ $i ]['tid'] < 44 * HOUR_IN_SECONDS ) {
					continue;
				}
				if ( isset( $opp[ $i ] ) ) {
					$gemini->slett_fil( $opp[ $i ]['navn'] );
				}
				$fil        = $gemini->last_opp_fil( self::sti( $id, 'kilder/' . $dok['fil'] ), $dok['mime'], $dok['navn'] );
				$opp[ $i ] = array(
					'uri'  => $fil['uri'],
					'navn' => $fil['name'],
					'mime' => $fil['mime'],
					'tid'  => time(),
				);
				update_post_meta( $id, $meta, $opp );
			}
		} finally {
			delete_option( $las );
		}
		$ut = array();
		foreach ( $opp as $i => $o ) {
			$ut[ $i ] = array(
				'uri'  => $o['uri'],
				'mime' => $o['mime'],
			);
		}
		return $ut;
	}

	/**
	 * Prøver å ta en lås. Valgbufferen tømmes først, ellers kan en prosess som venter,
	 * fortsette å se en lås som en annen prosess allerede har frigjort.
	 */
	private static function ta_las( $las ) {
		wp_cache_delete( $las, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		return add_option( $las, time(), '', false );
	}

	/**
	 * Alle Gemini-nøkler utvidelsen kjenner (Google-miljøene i AI Engine).
	 */
	private static function kjente_gemini_nokler() {
		$nokler = array();
		foreach ( SKS_AI_Engine::miljoer() as $m ) {
			if ( 'google' === $m['type'] ) {
				$miljo    = SKS_AI_Engine::miljo( $m['id'] );
				$nokler[] = trim( (string) ( $miljo['apikey'] ?? '' ) );
			}
		}
		return array_filter( array_unique( $nokler ) );
	}

	public static function slett( $id ) {
		$nokler = array();
		foreach ( self::kjente_gemini_nokler() as $n ) {
			$nokler[ substr( md5( $n ), 0, 12 ) ] = $n;
		}
		foreach ( get_post_meta( $id ) as $meta => $verdier ) {
			if ( 0 !== strpos( $meta, '_sks_gfil_' ) || ! isset( $nokler[ substr( $meta, 10 ) ] ) ) {
				continue;
			}
			$gemini = new SKS_Gemini( $nokler[ substr( $meta, 10 ) ] );
			foreach ( (array) maybe_unserialize( $verdier[0] ) as $o ) {
				if ( ! empty( $o['navn'] ) && time() - (int) $o['tid'] < 48 * HOUR_IN_SECONDS ) {
					$gemini->slett_fil( $o['navn'] );
				}
			}
		}
		// Saker fra versjon 1.0 og 1.1 lastet opp med én gang.
		$gammel = new SKS_Gemini( SKS_Innstillinger::api_nokkel() );
		foreach ( self::dokumenter( $id ) as $dok ) {
			if ( ! empty( $dok['gemini_navn'] ) && time() - (int) $dok['gemini_tid'] < 48 * HOUR_IN_SECONDS ) {
				$gammel->slett_fil( $dok['gemini_navn'] );
			}
		}
		$mappe = self::mappe( $id );
		if ( $mappe && is_dir( $mappe ) ) {
			self::slett_mappe( $mappe );
		}
		wp_delete_post( $id, true );
	}

	private static function slett_mappe( $mappe ) {
		$elementer = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $mappe, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $elementer as $el ) {
			$el->isDir() ? rmdir( $el->getPathname() ) : unlink( $el->getPathname() ); // phpcs:ignore
		}
		rmdir( $mappe ); // phpcs:ignore
	}

	public static function rydd_gamle_saker() {
		$dager = (int) SKS_Innstillinger::hent( 'slett_etter_dager' );
		if ( $dager <= 0 ) {
			return;
		}
		$gamle = get_posts(
			array(
				'post_type'      => self::POSTTYPE,
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'date_query'     => array( array( 'before' => $dager . ' days ago' ) ),
			)
		);
		foreach ( $gamle as $id ) {
			self::slett( $id );
		}
	}

	/**
	 * Sakene til gjeldende bruker.
	 */
	public static function liste() {
		if ( ! is_user_logged_in() && ! SKS_Gjest::hash() ) {
			return array();
		}
		$poster = get_posts(
			array(
				'post_type'      => self::POSTTYPE,
				'post_status'    => 'private',
				'author'         => is_user_logged_in() ? get_current_user_id() : 0,
				'meta_query'     => is_user_logged_in() ? array() : array(
					array(
						'key'   => '_sks_gjest',
						'value' => (string) SKS_Gjest::hash(),
					),
				),
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$ut = array();
		foreach ( $poster as $p ) {
			$b    = self::bestilling( $p->ID );
			$ut[] = array(
				'id'        => $p->ID,
				'tittel'    => $p->post_title,
				'leveranse' => SKS_Samtale::SAKSTYPE === ( $b['sakstype'] ?? '' ) ? __( 'Samtale med staben', 'virtuell-skolestab' ) : ( isset( $b['leveranse'] ) ? $b['leveranse'] : '' ),
				'opprettet' => get_post_time( 'c', true, $p ),
				'fase'      => SKS_Orkestrering::fase_tekst( $p->ID ),
				'ferdig'    => SKS_Orkestrering::er_ferdig( $p->ID ),
			);
		}
		return $ut;
	}
}
