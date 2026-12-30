<?php
/**
 * REST-endepunktene blokken bruker.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Rest {

	const NS = 'virtuell-skolestab/v1';

	const LEVERANSER = array( 'Saksframlegg', 'Uttalelse', 'Høringssvar', 'Notat' );

	public static function registrer() {
		$bruker = array( __CLASS__, 'kan_bruke' );
		$sak    = array( __CLASS__, 'kan_se_sak' );

		register_rest_route(
			self::NS,
			'/saker',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'liste' ),
					'permission_callback' => $bruker,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'opprett' ),
					'permission_callback' => $bruker,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/saker/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'hent' ),
					'permission_callback' => $sak,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'slett' ),
					'permission_callback' => $sak,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/saker/(?P<id>\d+)/kjor',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'kjor' ),
				'permission_callback' => $sak,
				'args'                => array(
					'oppgave' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/saker/(?P<id>\d+)/tekst',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'tekst' ),
				'permission_callback' => $sak,
			)
		);
		register_rest_route(
			self::NS,
			'/saker/(?P<id>\d+)/last-ned',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'last_ned' ),
				'permission_callback' => $sak,
			)
		);
		register_rest_route(
			self::NS,
			'/saker/(?P<id>\d+)/plan',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'plan' ),
				'permission_callback' => $sak,
			)
		);
		register_rest_route(
			self::NS,
			'/saker/(?P<id>\d+)/kilder',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'kilder' ),
				'permission_callback' => $sak,
			)
		);
		register_rest_route(
			self::NS,
			'/saker/(?P<id>\d+)/endring',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'endring' ),
				'permission_callback' => $sak,
			)
		);
		register_rest_route(
			self::NS,
			'/saker/(?P<id>\d+)/sporsmal',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'sporsmal' ),
				'permission_callback' => $sak,
			)
		);
		register_rest_route(
			self::NS,
			'/saker/(?P<id>\d+)/sporsmal/(?P<nr>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'slett_sporsmal' ),
				'permission_callback' => $sak,
			)
		);
		register_rest_route(
			self::NS,
			'/saker/(?P<id>\d+)/versjoner/(?P<nr>\d+)/gjenopprett',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'gjenopprett' ),
				'permission_callback' => $sak,
			)
		);
		register_rest_route(
			self::NS,
			'/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'test' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	public static function kan_bruke( WP_REST_Request $r ) {
		if ( ! SKS_Innstillinger::kan_bruke() ) {
			return false;
		}
		if ( SKS_Gjest::er_gjest() ) {
			// Forespørsler som endrer noe, må komme fra blokken.
			if ( 'GET' !== $r->get_method() && ! SKS_Gjest::fra_blokken( $r ) ) {
				return false;
			}
			SKS_Gjest::sikre_token();
		}
		return true;
	}

	public static function kan_se_sak( WP_REST_Request $r ) {
		return self::kan_bruke( $r ) && null !== SKS_Sak::hent( $r['id'] );
	}

	public static function liste() {
		return rest_ensure_response( SKS_Sak::liste() );
	}

	public static function opprett( WP_REST_Request $r ) {
		if ( ! SKS_Innstillinger::har_nokkel() ) {
			return new WP_Error( 'sks_mangler_nokkel', SKS_Innstillinger::mangler_nokkel_tekst(), array( 'status' => 400 ) );
		}
		$samtale = SKS_Samtale::SAKSTYPE === $r->get_param( 'sakstype' );
		$kilder  = SKS_Kildekontroll::SAKSTYPE === $r->get_param( 'sakstype' );
		$tekst   = function ( $navn, $maks ) use ( $r ) {
			return mb_substr( sanitize_text_field( (string) $r->get_param( $navn ) ), 0, $maks );
		};
		$omrade  = function ( $navn, $maks ) use ( $r ) {
			return mb_substr( sanitize_textarea_field( (string) $r->get_param( $navn ) ), 0, $maks );
		};
		$tittel  = $tekst( 'tittel', 200 );
		$oppdrag = $omrade( 'oppdrag', 20000 );
		$forste = $samtale ? mb_substr( sanitize_textarea_field( (string) $r->get_param( 'forste' ) ), 0, SKS_Samtale::MAKS_LENGDE ) : '';
		if ( $samtale && ( '' === $tittel || '' === trim( $forste ) ) ) {
			return new WP_Error( 'sks_mangler', __( 'Samtalen må ha en tittel og et første spørsmål.', 'virtuell-skolestab' ), array( 'status' => 400 ) );
		}
		$tekst_inn = '';
		if ( $kilder ) {
			// Teksten skal kontrolleres ordrett. Derfor fjernes bare ugyldige tegn, og blokken viser den uten HTML.
			$tekst_inn = trim( str_replace( "\0", '', wp_check_invalid_utf8( (string) $r->get_param( 'tekst' ) ) ) );
			$fil_inn   = sanitize_text_field( (string) $r->get_param( 'kontrollfil' ) );
			if ( '' === $tekst_inn && '' === $fil_inn ) {
				return new WP_Error( 'sks_mangler', __( 'Lim inn teksten som skal kontrolleres, eller last den opp som fil.', 'virtuell-skolestab' ), array( 'status' => 400 ) );
			}
			if ( mb_strlen( $tekst_inn ) > 400000 ) {
				return new WP_Error( 'sks_lang', __( 'Teksten er for lang. Del den opp, eller last den opp som fil.', 'virtuell-skolestab' ), array( 'status' => 400 ) );
			}
			$tittel = '' !== $tittel ? $tittel : ( '' !== $fil_inn ? mb_substr( $fil_inn, 0, 200 ) : mb_substr( trim( strtok( $tekst_inn, "\n" ), " #*\t\r" ), 0, 80 ) );
			$tittel = sanitize_text_field( $tittel );
		}
		if ( ! $samtale && ! $kilder && ( '' === $tittel || '' === $oppdrag ) ) {
			return new WP_Error( 'sks_mangler', __( 'Saken må ha en tittel og et oppdrag.', 'virtuell-skolestab' ), array( 'status' => 400 ) );
		}
		if ( ! rest_sanitize_boolean( $r->get_param( 'personvern' ) ) ) {
			return new WP_Error( 'sks_personvern', __( 'Du må bekrefte at dokumentene kan sendes til Gemini.', 'virtuell-skolestab' ), array( 'status' => 400 ) );
		}
		$leveranse = (string) $r->get_param( 'leveranse' );
		$radgivere = $r->get_param( 'radgivere' );
		if ( is_string( $radgivere ) ) {
			$radgivere = array_filter( explode( ',', $radgivere ) );
		}
		$radgivere = array_values( array_intersect( array_map( 'sanitize_key', (array) $radgivere ), array_keys( SKS_Roller::utredere() ) ) );

		$bestilling = array(
			'tittel'     => $tittel,
			'oppdrag'    => $oppdrag,
			'sakstype'   => $samtale ? SKS_Samtale::SAKSTYPE : ( $kilder ? SKS_Kildekontroll::SAKSTYPE : 'sak' ),
			'leveranse'  => $samtale ? '' : ( $kilder ? 'Kildekontroll' : ( in_array( $leveranse, self::LEVERANSER, true ) ? $leveranse : 'Saksframlegg' ) ),
			'mottaker'   => mb_substr( sanitize_text_field( (string) $r->get_param( 'mottaker' ) ), 0, 300 ),
			'standpunkt' => mb_substr( sanitize_textarea_field( (string) $r->get_param( 'standpunkt' ) ), 0, 10000 ),
			'kommune'    => mb_substr( sanitize_text_field( (string) $r->get_param( 'kommune' ) ), 0, 200 ),
			'frist'      => mb_substr( sanitize_text_field( (string) $r->get_param( 'frist' ) ), 0, 200 ),
			'malform'    => 'nynorsk' === $r->get_param( 'malform' ) ? 'nynorsk' : 'bokmål',
			'radgivere'  => $radgivere,
			'klarsprak'  => rest_sanitize_boolean( $r->get_param( 'klarsprak' ) ),
			'kildekontroll' => rest_sanitize_boolean( $r->get_param( 'kildekontroll' ) ),
			'godkjenn_plan' => null === $r->get_param( 'godkjenn_plan' ) ? (bool) SKS_Innstillinger::hent( 'stopp_etter_plan' ) : rest_sanitize_boolean( $r->get_param( 'godkjenn_plan' ) ),
			'pragmatiker' => in_array( $r->get_param( 'pragmatiker' ), array( 'auto', 'ja', 'nei' ), true ) ? $r->get_param( 'pragmatiker' ) : 'auto',
			'dialog'     => array(),
		);
		if ( $samtale || $kilder ) {
			$bestilling['godkjenn_plan'] = false;
			$bestilling['klarsprak']     = false;
			$bestilling['kildekontroll'] = $kilder;
			$bestilling['pragmatiker']   = 'nei';
		}

		try {
			if ( SKS_Gjest::er_gjest() ) {
				SKS_Gjest::sjekk_grense();
			}
			$filer = self::filer( $r );
			// En sak som lages fra en samtale, får dokumentene og samtalen med seg.
			$fra = (int) $r->get_param( 'fra_samtale' );
			if ( $fra && ! $samtale && ! $kilder ) {
				if ( ! SKS_Sak::hent( $fra ) || ! SKS_Orkestrering::er_samtale( $fra ) ) {
					throw new Exception( __( 'Fant ikke samtalen saken skal lages fra.', 'virtuell-skolestab' ) );
				}
				foreach ( SKS_Sak::dokumenter( $fra ) as $d ) {
					$sti     = SKS_Sak::sti( $fra, 'kilder/' . $d['fil'] );
					$filer[] = array(
						'name'     => $d['navn'],
						'tmp_name' => $sti,
						'size'     => file_exists( $sti ) ? filesize( $sti ) : 0,
						'error'    => file_exists( $sti ) ? UPLOAD_ERR_OK : UPLOAD_ERR_NO_FILE,
					);
				}
				$fra_b      = SKS_Sak::bestilling( $fra );
				$samtaletxt = '' !== trim( (string) $fra_b['oppdrag'] ) ? "#### Bakgrunn for samtalen\n\n" . $fra_b['oppdrag'] . "\n\n" : '';
				$samtaletxt .= str_replace( "\n### ", "\n#### ", "\n" . SKS_Samtale::som_tekst( array_slice( SKS_Samtale::liste( $fra ), -12 ), 6000 ) );
				$bestilling['dialog'][] = array(
					'type'  => 'samtale',
					'tekst' => trim( $samtaletxt ),
					'fra'   => $fra,
				);
			}
			if ( $kilder && '' === $tekst_inn ) {
				if ( ! in_array( $fil_inn, array_map( 'sanitize_text_field', wp_list_pluck( $filer, 'name' ) ), true ) ) {
					throw new Exception( __( 'Filen som skal kontrolleres, kom ikke fram. Last den opp på nytt.', 'virtuell-skolestab' ) );
				}
				$bestilling['kontrollfil'] = $fil_inn;
			}
			$id = SKS_Sak::opprett( $bestilling, $filer );
			if ( '' !== $tekst_inn ) {
				SKS_Sak::skriv( $id, 'dokument.md', $tekst_inn . "\n" );
			}
			if ( SKS_Gjest::er_gjest() ) {
				SKS_Gjest::tell_sak();
			}
			if ( $samtale ) {
				SKS_Samtale::spor( $id, 'skolesjef', $forste );
			}
		} catch ( Throwable $e ) {
			return new WP_Error( 'sks_opprett', $e->getMessage(), array( 'status' => 400 ) );
		}
		return rest_ensure_response( self::tilstand( $id ) );
	}

	/**
	 * Gjør om $_FILES['dokumenter'] (name[]-format) til en liste.
	 */
	private static function filer( WP_REST_Request $r ) {
		$alle = $r->get_file_params();
		if ( empty( $alle['dokumenter'] ) ) {
			return array();
		}
		$f = $alle['dokumenter'];
		if ( ! is_array( $f['name'] ) ) {
			return array( $f );
		}
		$ut = array();
		foreach ( array_keys( $f['name'] ) as $i ) {
			if ( '' === $f['name'][ $i ] ) {
				continue;
			}
			$ut[] = array(
				'name'     => $f['name'][ $i ],
				'tmp_name' => $f['tmp_name'][ $i ],
				'size'     => $f['size'][ $i ],
				'error'    => $f['error'][ $i ],
			);
		}
		return $ut;
	}

	public static function hent( WP_REST_Request $r ) {
		return rest_ensure_response( self::tilstand( (int) $r['id'] ) );
	}

	public static function slett( WP_REST_Request $r ) {
		SKS_Sak::slett( (int) $r['id'] );
		return rest_ensure_response( array( 'slettet' => true ) );
	}

	public static function kjor( WP_REST_Request $r ) {
		$id      = (int) $r['id'];
		$oppgave = (string) $r->get_param( 'oppgave' );
		try {
			$data = SKS_Orkestrering::kjor( $id, $oppgave );
		} catch ( SKS_Opptatt $e ) {
			return new WP_Error( 'sks_opptatt', $e->getMessage(), array( 'status' => 409 ) );
		} catch ( Throwable $e ) {
			return new WP_Error( 'sks_kjor', $e->getMessage(), array( 'status' => 409 ) );
		}
		return rest_ensure_response( $data );
	}

	public static function tekst( WP_REST_Request $r ) {
		$id  = (int) $r['id'];
		$fil = (string) $r->get_param( 'fil' );
		$lov = array( 'arbeidsplan.md', 'utkast.md', 'dokument.md', 'dokument-klarsprak.md', 'melding.md' );
		if ( ! in_array( $fil, $lov, true ) && ! preg_match( '#^notater/[a-z\-]+\.md$#', $fil ) && ! preg_match( '#^versjoner/v\d+\.md$#', $fil ) ) {
			return new WP_Error( 'sks_fil', __( 'Ugyldig fil.', 'virtuell-skolestab' ), array( 'status' => 400 ) );
		}
		$tekst = SKS_Sak::les( $id, $fil );
		if ( null === $tekst ) {
			return new WP_Error( 'sks_fil', __( 'Teksten finnes ikke ennå.', 'virtuell-skolestab' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( array( 'tekst' => $tekst ) );
	}

	public static function last_ned( WP_REST_Request $r ) {
		$id      = (int) $r['id'];
		$fil     = (string) $r->get_param( 'fil' );
		$utfiler = (array) get_post_meta( $id, '_sks_utfiler', true );
		$tillatt = array_merge( wp_list_pluck( $utfiler, 'fil' ), array_filter( wp_list_pluck( $utfiler, 'md' ) ) );
		if ( $r->get_param( 'samtale' ) ) {
			try {
				$fil       = SKS_Samtale::md_fil( $id );
				$tillatt[] = $fil;
			} catch ( Throwable $e ) {
				return new WP_Error( 'sks_fil', $e->getMessage(), array( 'status' => 404 ) );
			}
		}
		if ( $r->get_param( 'versjon' ) ) {
			try {
				$fil       = 'md' === $r->get_param( 'format' )
					? SKS_Orkestrering::versjon_md( $id, (int) $r->get_param( 'versjon' ) )
					: SKS_Orkestrering::versjon_docx( $id, (int) $r->get_param( 'versjon' ) );
				$tillatt[] = $fil;
			} catch ( Throwable $e ) {
				return new WP_Error( 'sks_fil', $e->getMessage(), array( 'status' => 404 ) );
			}
		}
		if ( ! in_array( $fil, $tillatt, true ) || ! SKS_Sak::finnes( $id, $fil ) ) {
			return new WP_Error( 'sks_fil', __( 'Filen finnes ikke.', 'virtuell-skolestab' ), array( 'status' => 404 ) );
		}
		$sti  = SKS_Sak::sti( $id, $fil );
		$navn = basename( $fil );
		$typer = array(
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'zip'  => 'application/zip',
			'md'   => 'text/markdown; charset=utf-8',
		);
		$ext = strtolower( pathinfo( $navn, PATHINFO_EXTENSION ) );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . ( isset( $typer[ $ext ] ) ? $typer[ $ext ] : 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . $navn . '"; filename*=UTF-8\'\'' . rawurlencode( $navn ) );
		header( 'Content-Length: ' . filesize( $sti ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $sti ); // phpcs:ignore
		exit;
	}

	/**
	 * Godkjenner arbeidsplanen eller ber om en ny.
	 */
	public static function plan( WP_REST_Request $r ) {
		$id        = (int) $r['id'];
		$svar      = array_map( 'sanitize_textarea_field', array_map( 'strval', (array) $r->get_param( 'svar' ) ) );
		$kommentar = mb_substr( sanitize_textarea_field( (string) $r->get_param( 'kommentar' ) ), 0, 5000 );
		try {
			if ( 'ny-plan' === $r->get_param( 'handling' ) ) {
				SKS_Orkestrering::ny_plan( $id, $svar, $kommentar );
			} else {
				$radgivere = array();
				foreach ( (array) $r->get_param( 'radgivere' ) as $rad ) {
					if ( is_array( $rad ) ) {
						$radgivere[] = array(
							'rolle'   => (string) ( $rad['rolle'] ?? '' ),
							'oppdrag' => mb_substr( (string) ( $rad['oppdrag'] ?? '' ), 0, 10000 ),
						);
					}
				}
				SKS_Orkestrering::godkjenn_plan( $id, $radgivere, $svar, $kommentar );
			}
		} catch ( Throwable $e ) {
			return new WP_Error( 'sks_plan', $e->getMessage(), array( 'status' => 409 ) );
		}
		return rest_ensure_response( self::tilstand( $id ) );
	}

	/**
	 * Saksbehandleren bestemmer hva som skal skje med et dokument kildekontrollen har stanset.
	 */
	public static function kilder( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		try {
			SKS_Orkestrering::avgjor_kilder( $id, (string) $r->get_param( 'handling' ), mb_substr( sanitize_textarea_field( (string) $r->get_param( 'rad' ) ), 0, 5000 ) );
		} catch ( Throwable $e ) {
			return new WP_Error( 'sks_kilder', $e->getMessage(), array( 'status' => 409 ) );
		}
		return rest_ensure_response( self::tilstand( $id ) );
	}

	public static function endring( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		try {
			SKS_Orkestrering::be_om_endring(
				$id,
				mb_substr( sanitize_textarea_field( (string) $r->get_param( 'instruks' ) ), 0, 5000 ),
				rest_sanitize_boolean( $r->get_param( 'klarsprak' ) ),
				array_map( 'absint', (array) $r->get_param( 'samtale' ) ),
				rest_sanitize_boolean( $r->get_param( 'kildekontroll' ) )
			);
		} catch ( Throwable $e ) {
			return new WP_Error( 'sks_endring', $e->getMessage(), array( 'status' => 409 ) );
		}
		return rest_ensure_response( self::tilstand( $id ) );
	}

	/**
	 * Saksbehandleren spør skolesjefen, en rådgiver eller en kontrollør om arbeidet.
	 * Forespørselen varer til svaret er kommet.
	 */
	public static function sporsmal( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		try {
			SKS_Samtale::spor(
				$id,
				sanitize_key( (string) $r->get_param( 'rolle' ) ),
				mb_substr( sanitize_textarea_field( (string) $r->get_param( 'sporsmal' ) ), 0, SKS_Samtale::MAKS_LENGDE )
			);
		} catch ( SKS_Opptatt $e ) {
			return new WP_Error( 'sks_opptatt', $e->getMessage(), array( 'status' => 409 ) );
		} catch ( Throwable $e ) {
			return new WP_Error( 'sks_sporsmal', $e->getMessage(), array( 'status' => 409 ) );
		}
		return rest_ensure_response( self::tilstand( $id ) );
	}

	public static function slett_sporsmal( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		try {
			SKS_Samtale::slett( $id, (int) $r['nr'] );
		} catch ( Throwable $e ) {
			return new WP_Error( 'sks_sporsmal', $e->getMessage(), array( 'status' => 409 ) );
		}
		return rest_ensure_response( self::tilstand( $id ) );
	}

	public static function gjenopprett( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		try {
			SKS_Orkestrering::gjenopprett( $id, (int) $r['nr'] );
		} catch ( Throwable $e ) {
			return new WP_Error( 'sks_versjon', $e->getMessage(), array( 'status' => 409 ) );
		}
		return rest_ensure_response( self::tilstand( $id ) );
	}

	/**
	 * Tester modellene skolesjefen og rådgiverne bruker, med en kort forespørsel til hver.
	 */
	public static function test() {
		$feil = SKS_Motor::feil();
		if ( '' !== $feil ) {
			return new WP_Error( 'sks_mangler_nokkel', $feil, array( 'status' => 400 ) );
		}
		$resultater = array();
		$testet     = array();
		foreach ( array( 'skolesjef' => __( 'Skolesjefen', 'virtuell-skolestab' ), 'radgiver' => __( 'Rådgiverne', 'virtuell-skolestab' ) ) as $hvem => $navn ) {
			$m    = SKS_Motor::for( $hvem );
			$nokk = $m['env'] . '|' . $m['modell'];
			if ( isset( $testet[ $nokk ] ) ) {
				$resultater[] = sprintf( __( '%1$s bruker samme modell (%2$s).', 'virtuell-skolestab' ), $navn, $m['modell'] );
				continue;
			}
			try {
				$svar           = SKS_Motor::generer(
					0,
					$hvem,
					array(
						'deler'    => array( array( 'text' => 'Svar bare med ordet OK.' ) ),
						'tenkning' => 'low',
					)
				);
				$testet[ $nokk ] = true;
				$resultater[]    = sprintf( __( '%1$s (%2$s) svarte: «%3$s».', 'virtuell-skolestab' ), $navn, SKS_Motor::beskriv( $hvem ), mb_substr( trim( wp_strip_all_tags( $svar['tekst'] ) ), 0, 40 ) );
			} catch ( Throwable $e ) {
				return new WP_Error( 'sks_test', sprintf( __( '%1$s (%2$s) feilet: %3$s', 'virtuell-skolestab' ), $navn, SKS_Motor::beskriv( $hvem ), $e->getMessage() ), array( 'status' => 400 ) );
			}
		}
		return rest_ensure_response(
			array(
				'melding' => __( 'Forbindelsen virker.', 'virtuell-skolestab' ) . ' ' . implode( ' ', $resultater ),
			)
		);
	}

	/**
	 * Alt blokken trenger for å vise saken.
	 */
	public static function tilstand( $id ) {
		$post       = get_post( $id );
		$bestilling = SKS_Sak::bestilling( $id );
		$plan       = SKS_Orkestrering::plan( $id );
		$kvalitet   = SKS_Orkestrering::kvalitet( $id );
		$oppdrag    = array();
		foreach ( (array) ( $plan['radgivere'] ?? array() ) as $r ) {
			$oppdrag[ $r['rolle'] ] = $r;
		}
		$sporsmal = array();
		foreach ( (array) ( $kvalitet['oppfolging'] ?? array() ) as $o ) {
			$sporsmal[ $o['rolle'] ] = $o['sporsmal'];
		}

		$oppgaver = SKS_Sak::alle_oppgaver( $id );
		$bruk     = array(
			'inn'    => 0,
			'ut'     => 0,
			'tenk'   => 0,
			'sok'    => 0,
			'bufret' => 0,
		);
		if ( isset( $oppgaver['tidligere'] ) ) {
			foreach ( $bruk as $k => $v ) {
				$bruk[ $k ] += (int) ( $oppgaver['tidligere']['bruk'][ $k ] ?? 0 );
			}
		}
		foreach ( SKS_Samtale::bruk( $id ) as $k => $v ) {
			if ( isset( $bruk[ $k ] ) ) {
				$bruk[ $k ] += (int) $v;
			}
		}
		$faser    = array();
		foreach ( SKS_Orkestrering::faser( $id ) as $navn => $fase ) {
			$liste = array();
			foreach ( $fase['oppgaver'] as $nokkel ) {
				$b = SKS_Orkestrering::beskriv( $nokkel );
				$o = isset( $oppgaver[ $nokkel ] ) ? $oppgaver[ $nokkel ] : array( 'status' => 'venter' );
				if ( 'kjorer' === $o['status'] && time() - (int) $o['start'] > SKS_Orkestrering::UTLOP_SEKUNDER ) {
					$o['status'] = 'feil';
					$o['feil']   = __( 'Steget svarte ikke og ble stoppet.', 'virtuell-skolestab' );
				}
				foreach ( $bruk as $k => $v ) {
					$bruk[ $k ] += (int) ( $o['bruk'][ $k ] ?? 0 );
				}
				$rad = array(
					'nokkel'    => $nokkel,
					'type'      => $b['type'],
					'rolle'     => $b['rolle'],
					'rollenavn' => 'skolesjef' === $b['rolle'] ? __( 'Skolesjefen', 'virtuell-skolestab' ) : SKS_Roller::navn( $b['rolle'] ),
					'tittel'    => $b['tittel'],
					'status'    => $o['status'],
					'start'     => isset( $o['start'] ) ? (int) $o['start'] : null,
					'slutt'     => isset( $o['slutt'] ) ? (int) $o['slutt'] : null,
					'feil'      => isset( $o['feil'] ) ? $o['feil'] : null,
					'modell'    => isset( $o['modell'] ) ? $o['modell'] : null,
					'fil'       => ( 'ferdig' === $o['status'] && $b['fil'] && SKS_Sak::finnes( $id, $b['fil'] ) ) ? $b['fil'] : null,
				);
				if ( 'radgiver' === $b['type'] && isset( $oppdrag[ $b['rolle'] ] ) ) {
					$rad['oppdrag']     = $oppdrag[ $b['rolle'] ]['oppdrag'];
					$rad['begrunnelse'] = $oppdrag[ $b['rolle'] ]['begrunnelse'];
				}
				if ( 'oppfolging' === $b['type'] && isset( $sporsmal[ $b['rolle'] ] ) ) {
					$rad['sporsmal'] = $sporsmal[ $b['rolle'] ];
				}
				$liste[] = $rad;
			}
			$faser[] = array(
				'navn'     => $navn,
				'tittel'   => $fase['tittel'],
				'oppgaver' => $liste,
			);
		}

		$ferdig  = SKS_Orkestrering::er_ferdig( $id );
		$utfiler = array();
		if ( $ferdig ) {
			$nonce = is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : null;
			$lenke = function ( $fil ) use ( $id, $nonce ) {
				return add_query_arg(
					array(
						'fil'      => rawurlencode( $fil ),
						'_wpnonce' => $nonce ? $nonce : false,
					),
					rest_url( self::NS . '/saker/' . $id . '/last-ned' )
				);
			};
			foreach ( (array) get_post_meta( $id, '_sks_utfiler', true ) as $f ) {
				$utfiler[] = array(
					'etikett' => $f['etikett'],
					'navn'    => basename( $f['fil'] ),
					'url'     => $lenke( $f['fil'] ),
					'md'      => ! empty( $f['md'] ) && SKS_Sak::finnes( $id, $f['md'] ) ? array(
						'navn' => basename( $f['md'] ),
						'url'  => $lenke( $f['md'] ),
					) : null,
				);
			}
		}

		$dokumenter = array();
		foreach ( SKS_Sak::dokumenter( $id ) as $d ) {
			$dokumenter[] = array(
				'navn'      => $d['navn'],
				'type'      => $d['type'],
				'storrelse' => (int) $d['storrelse'],
			);
		}

		// Versjoner av det ferdige dokumentet.
		$versjoner = array();
		$nonce     = is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : null;
		$alle_v    = SKS_Orkestrering::versjoner( $id );
		$siste     = $alle_v ? max( wp_list_pluck( $alle_v, 'nr' ) ) : 0;
		foreach ( $alle_v as $v ) {
			$versjoner[] = array(
				'nr'        => (int) $v['nr'],
				'tid'       => gmdate( 'c', (int) $v['tid'] ),
				'type'      => $v['type'],
				'instruks'  => $v['instruks'],
				'endringer' => $v['endringer'],
				'gjeldende' => (int) $v['nr'] === (int) $siste,
				'word'      => add_query_arg(
					array(
						'versjon'  => (int) $v['nr'],
						'_wpnonce' => $nonce ? $nonce : false,
					),
					rest_url( self::NS . '/saker/' . $id . '/last-ned' )
				),
				'markdown'  => add_query_arg(
					array(
						'versjon'  => (int) $v['nr'],
						'format'   => 'md',
						'_wpnonce' => $nonce ? $nonce : false,
					),
					rest_url( self::NS . '/saker/' . $id . '/last-ned' )
				),
			);
		}

		// Kildekontrollen: konklusjonen, og det som må rettes når dokumentet er stanset.
		$runde  = SKS_Orkestrering::siste_kilderunde( $id );
		$kilder = $runde ? array(
			'konklusjon' => $runde['konklusjon'],
			'navn'       => SKS_Kildekontroll::navn( $runde['konklusjon'] ),
			'rettes'     => $runde['rettes'],
			'runder'     => count( SKS_Orkestrering::kilder( $id )['runder'] ),
		) : null;

		$venter   = SKS_Orkestrering::venter_pa( $id );
		$planinfo = null;
		if ( $plan ) {
			$planinfo = array(
				'arbeidsplan' => (string) ( $plan['arbeidsplan'] ?? '' ),
				'merknad'     => (string) ( $plan['merknad'] ?? '' ),
				'sporsmal'    => array_values( (array) ( $plan['sporsmal'] ?? array() ) ),
				'radgivere'   => array_values( $plan['radgivere'] ),
			);
		}

		return array(
			'id'         => $id,
			'tittel'     => $post ? $post->post_title : '',
			'opprettet'  => $post ? get_post_time( 'c', true, $post ) : '',
			'bestilling' => $bestilling,
			'dokumenter' => $dokumenter,
			'faser'      => $faser,
			'neste'      => SKS_Orkestrering::neste( $id ),
			'fase'       => SKS_Orkestrering::fase_tekst( $id ),
			'ferdig'     => $ferdig,
			'utfiler'    => $utfiler,
			'melding'    => $ferdig ? SKS_Sak::les( $id, 'melding.md' ) : null,
			'dokument'   => $ferdig ? ( SKS_Orkestrering::er_kildekontroll( $id ) ? SKS_Sak::les( $id, SKS_Kildekontroll::NOTAT ) : SKS_Orkestrering::gjeldende_tekst( $id ) ) : null,
			'kilder'     => $kilder,
			'bruk'       => $bruk,
			'naa'        => time(),
			'venter_pa'  => $venter,
			'plan'       => $planinfo,
			'dialog'     => (array) ( $bestilling['dialog'] ?? array() ),
			'versjoner'  => $versjoner,
			'endring_pagar' => SKS_Orkestrering::endring_pagar( $id ),
			'samtale'    => SKS_Samtale::for_visning( $id ),
			'samtale_roller' => ( $ferdig || SKS_Orkestrering::er_samtale( $id ) ) ? SKS_Samtale::roller( $id ) : array(),
			'samtale_oppgaver' => SKS_Samtale::oppgaver( $id ),
			'kan_sporre' => SKS_Samtale::hindring( $id ),
			'samtale_md' => add_query_arg(
				array(
					'samtale'  => 1,
					'_wpnonce' => $nonce ? $nonce : false,
				),
				rest_url( self::NS . '/saker/' . $id . '/last-ned' )
			),
		);
	}
}
