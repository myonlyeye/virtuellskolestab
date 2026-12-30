<?php
/**
 * Arbeidsgangen: skolesjefen planlegger, saksbehandleren ser over planen, rådgiverne
 * utreder parallelt, skolesjefen kvalitetssikrer og skriver, kontrollørene leser,
 * skolesjefen ferdigstiller. Etterpå kan saksbehandleren be om endringer, som blir nye
 * versjoner av dokumentet.
 *
 * Hvert steg er én oppgave som kjøres i sin egen HTTP-forespørsel. Nettleseren spør
 * hvilke oppgaver som kan kjøres (neste()) og starter dem, flere samtidig når de ikke
 * avhenger av hverandre.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Orkestrering {

	const KONTROLLORER    = array( 'kontroll-motpartsleser', 'kontroll-folkevalgt' );
	const MAKS_OPPFOLGING = 3;
	const MAKS_SPORSMAL   = 3;
	const UTLOP_SEKUNDER  = 1500;

	/* ------------------------------------------------------------------ */
	/* Tilstand                                                            */
	/* ------------------------------------------------------------------ */

	public static function plan( $id ) {
		$p = get_post_meta( $id, '_sks_plan', true );
		return is_array( $p ) ? $p : null;
	}

	public static function kvalitet( $id ) {
		$k = get_post_meta( $id, '_sks_kvalitet', true );
		return is_array( $k ) ? $k : null;
	}

	public static function versjoner( $id ) {
		$v = get_post_meta( $id, '_sks_versjoner', true );
		return is_array( $v ) ? $v : array();
	}

	public static function endringer( $id ) {
		$e = get_post_meta( $id, '_sks_endringer', true );
		return is_array( $e ) ? $e : array();
	}

	private static function status( $id, $nokkel ) {
		$o = SKS_Sak::oppgave( $id, $nokkel );
		if ( ! $o ) {
			return 'venter';
		}
		if ( 'kjorer' === $o['status'] && time() - (int) $o['start'] > self::UTLOP_SEKUNDER ) {
			return 'feil';
		}
		return $o['status'];
	}

	private static function ferdig( $id, $nokkel ) {
		return 'ferdig' === self::status( $id, $nokkel );
	}

	private static function skal_godkjennes( $id ) {
		$b = SKS_Sak::bestilling( $id );
		return ! empty( $b['godkjenn_plan'] );
	}

	/** Er saken en samtale med staben, uten dokument? */
	public static function er_samtale( $id ) {
		return SKS_Samtale::SAKSTYPE === ( SKS_Sak::bestilling( $id )['sakstype'] ?? '' );
	}

	/** Er saken en kontroll av kildene i en tekst, uten skolesjef og stab? */
	public static function er_kildekontroll( $id ) {
		return SKS_Kildekontroll::SAKSTYPE === ( SKS_Sak::bestilling( $id )['sakstype'] ?? '' );
	}

	/**
	 * Resultatene fra kildekontrollen i saken: rundene, rådene fra saksbehandleren til ekstra
	 * runder, og om saksbehandleren har valgt å gå videre med et dokument som er stanset.
	 */
	public static function kilder( $id ) {
		$k = get_post_meta( $id, '_sks_kilder', true );
		return array_merge(
			array(
				'runder'  => array(),
				'ekstra'  => array(),
				'sluppet' => false,
			),
			is_array( $k ) ? $k : array()
		);
	}

	/**
	 * Stegene i kildekontrollen så langt: kontroll, og retting og ny kontroll så lenge dokumentet
	 * er stanset. De kjøres ett om gangen, fordi hvert steg bygger på det forrige.
	 */
	private static function kildesteg( $id ) {
		$k    = self::kilder( $id );
		$maks = SKS_Kildekontroll::MAKS_RUNDER + count( $k['ekstra'] );
		$steg = array();
		for ( $r = 1; $r <= $maks; $r++ ) {
			$steg[] = 'kildekontroll:' . $r;
			if ( ! self::ferdig( $id, 'kildekontroll:' . $r ) || SKS_Kildekontroll::STANSET !== ( $k['runder'][ $r ]['konklusjon'] ?? '' ) || $r === $maks ) {
				break;
			}
			$steg[] = 'kilderetting:' . $r;
			if ( ! self::ferdig( $id, 'kilderetting:' . $r ) ) {
				break;
			}
		}
		return $steg;
	}

	/** Resultatet av den siste kontrollen, eller null. */
	public static function siste_kilderunde( $id ) {
		$runder = self::kilder( $id )['runder'];
		return $runder ? $runder[ max( array_keys( $runder ) ) ] : null;
	}

	/**
	 * Har kildekontrolløren stanset dokumentet etter alle rundene, slik at saksbehandleren må bestemme?
	 */
	private static function kilder_stanset( $id ) {
		if ( empty( SKS_Sak::bestilling( $id )['kildekontroll'] ) || self::er_kildekontroll( $id ) || self::kilder( $id )['sluppet'] ) {
			return false;
		}
		foreach ( self::kildesteg( $id ) as $n ) {
			if ( ! self::ferdig( $id, $n ) ) {
				return false;
			}
		}
		return SKS_Kildekontroll::STANSET === ( self::siste_kilderunde( $id )['konklusjon'] ?? '' );
	}

	/** Kontrollørene som har lest utkastet, og kildekontrolløren når den har levert merknader. */
	public static function alle_kontrollorer( $id ) {
		$k = self::kontrollorer( $id );
		if ( SKS_Sak::finnes( $id, SKS_Kildekontroll::NOTAT ) ) {
			$k[] = SKS_Kildekontroll::ROLLE;
		}
		return $k;
	}

	/**
	 * Kontrollørene som skal lese utkastet. Listen låses når utkastet er skrevet, slik at
	 * senere endringer i planen ikke endrer saker som er i gang eller ferdige.
	 */
	public static function kontrollorer( $id ) {
		$lagret = get_post_meta( $id, '_sks_kontrollorer', true );
		if ( is_array( $lagret ) && $lagret ) {
			return $lagret;
		}
		return self::beregn_kontrollorer( $id );
	}

	private static function beregn_kontrollorer( $id ) {
		$b = SKS_Sak::bestilling( $id );
		$k = array( 'kontroll-motpartsleser', 'kontroll-folkevalgt' );
		// Saker fra før pragmatikeren fantes, har ikke feltet og skal ikke få ham.
		$valg = isset( $b['pragmatiker'] ) ? $b['pragmatiker'] : 'nei';
		$plan = self::plan( $id );
		$stab = $plan ? wp_list_pluck( $plan['radgivere'], 'rolle' ) : array();
		if ( 'ja' === $valg || ( 'auto' === $valg && array_intersect( $stab, array( 'radgiver-personvern', 'radgiver-informasjonssikkerhet' ) ) ) ) {
			$k[] = 'kontroll-pragmatiker';
		}
		$k = array_values( array_filter( (array) apply_filters( 'sks_kontrollorer', $k, $id ), array( 'SKS_Roller', 'finnes' ) ) );
		return $k ? $k : array( 'kontroll-motpartsleser' );
	}

	/**
	 * Venter saken på saksbehandleren? Returnerer 'plan', 'kilder' eller null.
	 */
	public static function venter_pa( $id ) {
		if ( self::skal_godkjennes( $id ) && self::ferdig( $id, 'plan' ) && ! self::ferdig( $id, 'godkjenning' ) ) {
			return 'plan';
		}
		if ( self::ferdig( $id, 'kildekontroll:1' ) && self::kilder_stanset( $id ) ) {
			return 'kilder';
		}
		return null;
	}

	/**
	 * Alle oppgavene saken har eller vil få, i rekkefølge, gruppert i faser.
	 */
	public static function faser( $id ) {
		if ( self::er_samtale( $id ) ) {
			return array();
		}
		if ( self::er_kildekontroll( $id ) ) {
			return array(
				'kildekontroll' => array( 'tittel' => __( 'Kildekontrolløren slår opp kildene', 'virtuell-skolestab' ), 'oppgaver' => array( 'kildekontroll:1' ) ),
				'dokumenter'    => array( 'tittel' => __( 'Rapporten lages', 'virtuell-skolestab' ), 'oppgaver' => array( 'dokumenter' ) ),
			);
		}
		$plan       = self::plan( $id );
		$kvalitet   = self::kvalitet( $id );
		$bestilling = SKS_Sak::bestilling( $id );

		$radgivere = array();
		if ( $plan ) {
			foreach ( $plan['radgivere'] as $r ) {
				$radgivere[] = 'radgiver:' . $r['rolle'];
			}
		}
		$oppfolging = array( 'kvalitet' );
		if ( $kvalitet ) {
			foreach ( $kvalitet['oppfolging'] as $o ) {
				$oppfolging[] = 'oppfolging:' . $o['rolle'];
			}
		}
		$faser = array(
			'plan' => array( 'tittel' => __( 'Skolesjefen leser saken og lager arbeidsplan', 'virtuell-skolestab' ), 'oppgaver' => array( 'plan' ) ),
		);
		if ( ! empty( $bestilling['godkjenn_plan'] ) ) {
			$faser['godkjenning'] = array( 'tittel' => __( 'Du ser over arbeidsplanen', 'virtuell-skolestab' ), 'oppgaver' => array( 'godkjenning' ) );
		}
		$faser += array(
			'utredning' => array( 'tittel' => __( 'Rådgiverne utreder', 'virtuell-skolestab' ), 'oppgaver' => $radgivere ),
			'kvalitet'  => array( 'tittel' => __( 'Skolesjefen kvalitetssikrer notatene', 'virtuell-skolestab' ), 'oppgaver' => $oppfolging ),
			'utkast'    => array( 'tittel' => __( 'Skolesjefen skriver utkastet', 'virtuell-skolestab' ), 'oppgaver' => array( 'utkast' ) ),
			'kontroll'  => array(
				'tittel'   => __( 'Kontrollørene leser utkastet', 'virtuell-skolestab' ),
				'oppgaver' => array_map(
					function ( $k ) {
						return 'kontroll:' . $k;
					},
					self::kontrollorer( $id )
				),
			),
			'revisjon'  => array( 'tittel' => __( 'Skolesjefen retter og ferdigstiller', 'virtuell-skolestab' ), 'oppgaver' => array( 'revisjon' ) ),
		);
		if ( ! empty( $bestilling['kildekontroll'] ) ) {
			$faser['kildekontroll'] = array( 'tittel' => __( 'Kildekontrolløren slår opp kildene', 'virtuell-skolestab' ), 'oppgaver' => self::kildesteg( $id ) );
		}
		if ( ! empty( $bestilling['klarsprak'] ) ) {
			$faser['klarsprak'] = array( 'tittel' => __( 'Klarspråkrådgiveren går gjennom språket', 'virtuell-skolestab' ), 'oppgaver' => array( 'klarsprak' ) );
		}
		$faser['dokumenter'] = array( 'tittel' => __( 'Dokumentene lages', 'virtuell-skolestab' ), 'oppgaver' => array( 'dokumenter' ) );

		$endringer = self::endringer( $id );
		if ( $endringer ) {
			$faser['endringer'] = array(
				'tittel'   => __( 'Skolesjefen gjør endringene du ba om', 'virtuell-skolestab' ),
				'oppgaver' => array_map(
					function ( $e ) {
						return 'endring:' . (int) $e['nr'];
					},
					$endringer
				),
			);
		}
		return $faser;
	}

	/**
	 * Oppgavene som kan kjøres nå (ikke ferdige, og alle forutsetninger er oppfylt).
	 */
	public static function neste( $id ) {
		if ( self::er_samtale( $id ) ) {
			return self::samtale_neste( $id );
		}
		foreach ( self::faser( $id ) as $navn => $fase ) {
			if ( empty( $fase['oppgaver'] ) ) {
				return array();
			}
			// Saken venter på at saksbehandleren godkjenner planen.
			if ( 'godkjenning' === $navn ) {
				if ( ! self::ferdig( $id, 'godkjenning' ) ) {
					return array();
				}
				continue;
			}
			// Oppfølgingsspørsmålene finnes først når kvalitetssikringen er ferdig.
			if ( 'kvalitet' === $navn && ! self::ferdig( $id, 'kvalitet' ) ) {
				return array( 'kvalitet' );
			}
			$uferdige = array();
			foreach ( $fase['oppgaver'] as $n ) {
				if ( ! self::ferdig( $id, $n ) ) {
					$uferdige[] = $n;
				}
			}
			if ( $uferdige ) {
				// Rundene i kildekontrollen bygger på hverandre og må kjøres én om gangen.
				return 'kildekontroll' === $navn ? array( $uferdige[0] ) : $uferdige;
			}
			// Dokumentet er stanset, og saksbehandleren må bestemme hva som skal skje.
			if ( 'kildekontroll' === $navn && self::kilder_stanset( $id ) ) {
				return array();
			}
		}
		return array();
	}

	public static function er_ferdig( $id ) {
		return self::ferdig( $id, 'dokumenter' );
	}

	/**
	 * Arbeider skolesjefen med en endring nå (eller venter en endring på å starte)?
	 */
	public static function endring_pagar( $id ) {
		foreach ( self::endringer( $id ) as $e ) {
			if ( ! self::ferdig( $id, 'endring:' . (int) $e['nr'] ) ) {
				return true;
			}
		}
		return false;
	}

	public static function fase_tekst( $id ) {
		if ( self::er_samtale( $id ) ) {
			return SKS_Samtale::fase_tekst( $id );
		}
		if ( 'plan' === self::venter_pa( $id ) ) {
			return __( 'Venter på deg: se over arbeidsplanen', 'virtuell-skolestab' );
		}
		if ( 'kilder' === self::venter_pa( $id ) ) {
			return __( 'Venter på deg: kildekontrollen har stanset dokumentet', 'virtuell-skolestab' );
		}
		if ( self::er_ferdig( $id ) ) {
			if ( self::endring_pagar( $id ) ) {
				foreach ( self::endringer( $id ) as $e ) {
					if ( 'feil' === self::status( $id, 'endring:' . (int) $e['nr'] ) ) {
						return sprintf( __( 'Stoppet: endringene til versjon %d', 'virtuell-skolestab' ), $e['nr'] );
					}
				}
				return __( 'Skolesjefen gjør endringene du ba om', 'virtuell-skolestab' );
			}
			$versjoner = self::versjoner( $id );
			return count( $versjoner ) > 1 ? sprintf( __( 'Ferdig (versjon %d)', 'virtuell-skolestab' ), count( $versjoner ) ) : __( 'Ferdig', 'virtuell-skolestab' );
		}
		foreach ( self::faser( $id ) as $fase ) {
			$antall = count( $fase['oppgaver'] );
			$ferdig = 0;
			$feil   = false;
			foreach ( $fase['oppgaver'] as $n ) {
				$s       = self::status( $id, $n );
				$ferdig += 'ferdig' === $s ? 1 : 0;
				$feil    = $feil || 'feil' === $s;
			}
			if ( 0 === $antall || $ferdig < $antall ) {
				$tekst = $fase['tittel'];
				if ( $antall > 1 ) {
					$tekst .= sprintf( ' (%d av %d)', $ferdig, $antall );
				}
				return $feil ? sprintf( __( 'Stoppet: %s', 'virtuell-skolestab' ), $tekst ) : $tekst;
			}
		}
		return '';
	}

	/**
	 * Hvilken rolle og hvilket notat en oppgave hører til.
	 */
	public static function beskriv( $nokkel ) {
		$deler = explode( ':', $nokkel, 2 );
		$type  = $deler[0];
		$rolle = isset( $deler[1] ) ? $deler[1] : 'skolesjef';
		$map   = array(
			'plan'        => array( 'skolesjef', __( 'Arbeidsplan', 'virtuell-skolestab' ), 'arbeidsplan.md' ),
			'godkjenning' => array( 'saksbehandler', __( 'Godkjenning', 'virtuell-skolestab' ), null ),
			'kvalitet'    => array( 'skolesjef', __( 'Kvalitetssikring', 'virtuell-skolestab' ), 'arbeidsplan.md' ),
			'utkast'      => array( 'skolesjef', __( 'Utkast', 'virtuell-skolestab' ), 'utkast.md' ),
			'revisjon'    => array( 'skolesjef', __( 'Ferdig dokument', 'virtuell-skolestab' ), 'dokument.md' ),
			'klarsprak'   => array( 'radgiver-klarsprak', __( 'Språkvask', 'virtuell-skolestab' ), 'notater/klarsprak-endringer.md' ),
			'dokumenter'  => array( 'skolesjef', __( 'Word-dokumenter', 'virtuell-skolestab' ), null ),
		);
		if ( isset( $map[ $type ] ) ) {
			list( $rolle, $tittel, $fil ) = $map[ $type ];
		} elseif ( 'endring' === $type ) {
			$nr     = (int) $rolle;
			$rolle  = 'skolesjef';
			$tittel = sprintf( __( 'Endringer, versjon %d', 'virtuell-skolestab' ), $nr );
			$fil    = 'versjoner/v' . $nr . '.md';
		} elseif ( 'kildekontroll' === $type ) {
			$tittel = (int) $rolle > 1 ? sprintf( __( 'Kildekontroll, runde %d', 'virtuell-skolestab' ), (int) $rolle ) : __( 'Kildekontroll', 'virtuell-skolestab' );
			$rolle  = SKS_Kildekontroll::ROLLE;
			$fil    = SKS_Kildekontroll::NOTAT;
		} elseif ( 'kilderetting' === $type ) {
			$rolle  = 'skolesjef';
			$tittel = __( 'Retting etter kildekontrollen', 'virtuell-skolestab' );
			$fil    = 'dokument.md';
		} elseif ( 'radgiver' === $type ) {
			$tittel = __( 'Notat', 'virtuell-skolestab' );
			$fil    = 'notater/' . $rolle . '.md';
		} elseif ( 'oppfolging' === $type ) {
			$tittel = __( 'Svar på oppfølgingsspørsmål', 'virtuell-skolestab' );
			$fil    = 'notater/' . $rolle . '.md';
		} else {
			$tittel = __( 'Kontroll', 'virtuell-skolestab' );
			$fil    = 'notater/' . $rolle . '.md';
		}
		return array(
			'type'   => $type,
			'rolle'  => $rolle,
			'tittel' => $tittel,
			'fil'    => $fil,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Kjøring                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Kjører én oppgave. Forespørselen kan ta flere minutter; nettleseren følger med
	 * ved å spørre etter status hvis forbindelsen brytes underveis.
	 */
	public static function kjor( $id, $nokkel ) {
		if ( 'godkjenning' === $nokkel ) {
			throw new Exception( __( 'Arbeidsplanen godkjennes av saksbehandleren.', 'virtuell-skolestab' ) );
		}
		$tillatt = self::er_samtale( $id ) && 0 === strpos( $nokkel, 'samtale:' );
		foreach ( self::faser( $id ) as $fase ) {
			$tillatt = $tillatt || in_array( $nokkel, $fase['oppgaver'], true );
		}
		if ( ! $tillatt ) {
			throw new Exception( __( 'Ukjent steg.', 'virtuell-skolestab' ) );
		}
		if ( ! in_array( $nokkel, self::neste( $id ), true ) ) {
			if ( self::ferdig( $id, $nokkel ) ) {
				return SKS_Sak::oppgave( $id, $nokkel );
			}
			throw new Exception( __( 'Steget kan ikke kjøres ennå.', 'virtuell-skolestab' ) );
		}

		$las = 'sks_las_' . $id . '_' . md5( $nokkel );
		if ( ! add_option( $las, time(), '', false ) ) {
			$satt = (int) get_option( $las );
			if ( time() - $satt < self::UTLOP_SEKUNDER ) {
				throw new SKS_Opptatt( __( 'Steget kjører allerede.', 'virtuell-skolestab' ) );
			}
			update_option( $las, time(), false );
		}

		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}

		$start = time();
		SKS_Sak::sett_oppgave(
			$id,
			$nokkel,
			array(
				'status' => 'kjorer',
				'start'  => $start,
			)
		);

		// Hvis PHP stopper med en fatal feil (for eksempel tidsgrense), merker vi steget som feilet.
		register_shutdown_function(
			function () use ( $id, $nokkel, $las ) {
				$o = SKS_Sak::oppgave( $id, $nokkel );
				if ( $o && 'kjorer' === $o['status'] ) {
					$feil        = error_get_last();
					$o['status'] = 'feil';
					$o['feil']   = $feil ? sprintf( __( 'Steget ble avbrutt av serveren: %s', 'virtuell-skolestab' ), $feil['message'] ) : __( 'Steget ble avbrutt av serveren.', 'virtuell-skolestab' );
					$o['slutt']  = time();
					SKS_Sak::sett_oppgave( $id, $nokkel, $o );
				}
				delete_option( $las );
			}
		);

		try {
			$resultat = self::utfor( $id, $nokkel );
			$data     = array(
				'status' => 'ferdig',
				'start'  => $start,
				'slutt'  => time(),
				'bruk'   => isset( $resultat['bruk'] ) ? $resultat['bruk'] : array(),
				'modell' => isset( $resultat['modell'] ) ? $resultat['modell'] : '',
			);
		} catch ( Throwable $e ) {
			$data = array(
				'status' => 'feil',
				'start'  => $start,
				'slutt'  => time(),
				'feil'   => $e->getMessage(),
			);
		}
		SKS_Sak::sett_oppgave( $id, $nokkel, $data );
		delete_option( $las );
		return $data;
	}

	private static function utfor( $id, $nokkel ) {
		if ( 0 === strpos( $nokkel, 'samtale:' ) ) {
			return self::steg_samtale( $id, $nokkel );
		}
		$b = self::beskriv( $nokkel );
		switch ( $b['type'] ) {
			case 'plan':
				return self::steg_plan( $id );
			case 'radgiver':
				return self::steg_radgiver( $id, $b['rolle'] );
			case 'kvalitet':
				return self::steg_kvalitet( $id );
			case 'oppfolging':
				return self::steg_oppfolging( $id, $b['rolle'] );
			case 'utkast':
				return self::steg_utkast( $id );
			case 'kontroll':
				return self::steg_kontroll( $id, $b['rolle'] );
			case 'revisjon':
				return self::steg_revisjon( $id );
			case 'kildekontroll':
				return self::steg_kildekontroll( $id, (int) explode( ':', $nokkel )[1] );
			case 'kilderetting':
				return self::steg_kilderetting( $id, (int) explode( ':', $nokkel )[1] );
			case 'klarsprak':
				return self::steg_klarsprak( $id );
			case 'dokumenter':
				return self::steg_dokumenter( $id );
			case 'endring':
				return self::steg_endring( $id, (int) explode( ':', $nokkel )[1] );
		}
		throw new Exception( 'Ukjent steg.' );
	}

	/* ------------------------------------------------------------------ */
	/* Felles byggeklosser for forespørslene                               */
	/* ------------------------------------------------------------------ */

	private static function malform( $id ) {
		$b = SKS_Sak::bestilling( $id );
		return ( isset( $b['malform'] ) && 'nynorsk' === $b['malform'] ) ? 'nynorsk' : 'bokmål';
	}

	public static function bestilling_tekst( $id ) {
		$b    = SKS_Sak::bestilling( $id );
		$ikke = __( 'Ikke oppgitt', 'virtuell-skolestab' );
		$t    = "# Sak: {$b['tittel']}\n\n## Bestillingen\n\n";
		if ( SKS_Samtale::SAKSTYPE === ( $b['sakstype'] ?? '' ) ) {
			$t  = "# Samtale: {$b['tittel']}\n\n";
			$t .= "Saksbehandleren vil drøfte et spørsmål med skolesjefen og staben. Det skal ikke skrives noe dokument.\n\n";
			$t .= '- Kommune: ' . ( $b['kommune'] ?: $ikke ) . "\n";
			$t .= '- Målform: ' . self::malform( $id ) . "\n\n";
			$t .= "## Bakgrunn fra saksbehandleren\n\n" . ( $b['oppdrag'] ?: $ikke ) . "\n\n";
		} elseif ( SKS_Kildekontroll::SAKSTYPE === ( $b['sakstype'] ?? '' ) ) {
			$t  = "# Kildekontroll: {$b['tittel']}\n\n";
			$t .= "Saksbehandleren vil ha kontrollert kildene i en tekst. Teksten er ikke skrevet av staben, og den skal ikke skrives om.\n\n";
			$t .= '- Målform for svaret: ' . self::malform( $id ) . "\n\n";
			$t .= "## Opplysninger fra saksbehandleren\n\n" . ( $b['oppdrag'] ?: $ikke ) . "\n\n";
		} else {
			$t .= '- Leveranse: ' . ( $b['leveranse'] ?: $ikke ) . "\n";
			$t .= '- Mottaker: ' . ( $b['mottaker'] ?: $ikke ) . "\n";
			$t .= '- Frist og møtedato: ' . ( $b['frist'] ?: $ikke ) . "\n";
			$t .= '- Kommune: ' . ( $b['kommune'] ?: $ikke ) . "\n";
			$t .= '- Målform: ' . self::malform( $id ) . "\n\n";
			$t .= "### Oppdraget fra saksbehandleren\n\n" . $b['oppdrag'] . "\n\n";
			$t .= "### Administrasjonens foreløpige standpunkt\n\n" . ( $b['standpunkt'] ?: $ikke ) . "\n\n";
			if ( $b['standpunkt'] ) {
				$t .= "Standpunktet er et utgangspunkt. Utredningen skal prøve det, ikke forsvare det.\n\n";
			}
		}
		$dialog = self::dialog_tekst( $id );
		if ( '' !== $dialog ) {
			$t .= "### Avklaringer fra saksbehandleren\n\n" . $dialog . "\n";
		}
		$dok = SKS_Sak::dokumenter( $id );
		$t  .= SKS_Samtale::SAKSTYPE === ( $b['sakstype'] ?? '' ) ? "## Dokumentene saksbehandleren har lagt ved\n\n" : "## Sakens dokumenter\n\n";
		if ( $dok ) {
			foreach ( $dok as $d ) {
				$t .= '- ' . $d['navn'] . "\n";
			}
		} else {
			$t .= __( 'Saken har ingen vedlagte dokumenter.', 'virtuell-skolestab' ) . "\n";
		}
		return $t;
	}

	/**
	 * Svar og kommentarer fra saksbehandleren, som Markdown.
	 */
	public static function dialog_tekst( $id ) {
		$b = SKS_Sak::bestilling( $id );
		$t = '';
		foreach ( (array) ( $b['dialog'] ?? array() ) as $d ) {
			if ( 'svar' === $d['type'] ) {
				$t .= '- Skolesjefen spurte: «' . $d['sporsmal'] . "»\n  Saksbehandleren svarte: " . $d['svar'] . "\n";
			} elseif ( 'kommentar' === $d['type'] ) {
				$t .= '- Kommentar fra saksbehandleren til arbeidsplanen: ' . $d['tekst'] . "\n";
			} elseif ( 'samtale' === $d['type'] ) {
				$t .= "\nSaksbehandleren drøftet saken med skolesjefen og staben før den ble opprettet. Bygg på det som kom fram i samtalen. Det saksbehandleren selv sa der om kommunens syn og ønsker, gjelder som avklaringer, med mindre bestillingen sier noe annet. Rådgivernes innspill i samtalen er ikke kontrollert og må utredes på vanlig måte.\n\n" . $d['tekst'] . "\n";
			}
		}
		return $t;
	}

	/**
	 * Sakens dokumenter og bestillingen, som er felles for alle forespørslene i saken.
	 * Dokumentene kommer først, fordi leverandørene bufrer den felles begynnelsen.
	 */
	private static function grunnlag( $id, $med_dokumenter = true ) {
		$deler = array();
		if ( $med_dokumenter ) {
			$maks_tegn = (int) apply_filters( 'sks_maks_tegn_per_dokument', 600000 );
			$deler[]   = array(
				'text'   => "# Sakens dokumenter\n",
				'felles' => true,
			);
			foreach ( SKS_Sak::dokumenter( $id ) as $i => $d ) {
				if ( SKS_Sak::er_fil( $d ) ) {
					// Motoren gjør dette om til en Gemini-fil eller et vedlegg i AI Engine.
					$deler[] = array(
						'text'   => "\n\n=== Dokument: {$d['navn']} (vedlagt fil) ===\n",
						'felles' => true,
					);
					$deler[] = array( 'dokument' => $i );
				} else {
					$tekst = (string) SKS_Sak::les( $id, 'kilder/' . $d['fil'] . '.txt' );
					if ( mb_strlen( $tekst ) > $maks_tegn ) {
						$tekst = mb_substr( $tekst, 0, $maks_tegn ) . "\n\n[Dokumentet er forkortet fordi det er svært langt.]";
					}
					$deler[] = array(
						'text'   => "\n\n=== Dokument: {$d['navn']} ===\n\n" . $tekst . "\n\n=== Slutt på {$d['navn']} ===\n",
						'felles' => true,
					);
				}
			}
		}
		$deler[] = array(
			'text'   => "\n\n" . self::bestilling_tekst( $id ),
			'felles' => true,
		);
		return $deler;
	}

	private static function notater_tekst( $id ) {
		$plan = self::plan( $id );
		$t    = '';
		foreach ( $plan['radgivere'] as $r ) {
			$notat = SKS_Sak::les( $id, 'notater/' . $r['rolle'] . '.md' );
			$t    .= "\n\n=== Notat fra " . SKS_Roller::navn( $r['rolle'] ) . " ({$r['rolle']}) ===\n\n" . ( $notat ?: '[Notatet mangler.]' ) . "\n";
		}
		return $t;
	}

	private static function skolesjef( $id, array $deler, $json_skjema = null ) {
		$innst   = SKS_Innstillinger::alle();
		$oppgave = array_pop( $deler );
		$deler[] = array( 'text' => SKS_Roller::skolesjef_tekst( self::malform( $id ) ) );
		$deler[] = $oppgave;
		return SKS_Motor::generer(
			$id,
			'skolesjef',
			array(
				'tenkning'    => $innst['tenkning_skolesjef'],
				'system'      => SKS_Roller::system_felles( self::malform( $id ) ),
				'deler'       => $deler,
				'json_skjema' => $json_skjema,
				'nettsok'     => false,
			)
		);
	}

	private static function rolle( $id, $rolle, array $deler, $nettsok, $json_skjema = null ) {
		$innst   = SKS_Innstillinger::alle();
		$nettsok = $nettsok && ! empty( $innst['nettsok'] ) && empty( $json_skjema );
		$oppgave = array_pop( $deler );
		$apner   = $nettsok && in_array( $rolle, SKS_Roller::APNER_SIDER, true );
		$deler[] = array( 'text' => SKS_Roller::rolle_tekst( $rolle, $nettsok, $apner ) );
		$deler[] = $oppgave;
		return SKS_Motor::generer(
			$id,
			'radgiver',
			array(
				'tenkning'    => $innst['tenkning_radgiver'],
				'system'      => SKS_Roller::system_felles( self::malform( $id ) ),
				'deler'       => $deler,
				'json_skjema' => $json_skjema,
				'nettsok'     => $nettsok,
				// Kildekontrolløren slår opp alt i dokumentet. Rådgiverne trenger bare de viktigste kildene.
				'apne_sider'  => $apner ? ( SKS_Kildekontroll::ROLLE === $rolle ? 40 : 12 ) : 0,
			)
		);
	}

	/**
	 * Listen over nettsider modellen fikk åpnet. Den kommer fra leverandøren og ikke fra modellens
	 * egen tekst. Tom når nettsøk er slått av, eller når leverandøren ikke oppgir sidene.
	 */
	private static function apnede_sider( array $svar, $ingen ) {
		if ( ! isset( $svar['apnet'] ) || ! SKS_Innstillinger::hent( 'nettsok' ) ) {
			return '';
		}
		$lenker = array_map(
			function ( $u ) {
				return '- [' . str_replace( array( '[', ']' ), '', $u ) . '](' . str_replace( array( '(', ')', ' ' ), array( '%28', '%29', '%20' ), $u ) . ')';
			},
			$svar['apnet']
		);
		return "\n\n### " . __( 'Nettsider som ble åpnet', 'virtuell-skolestab' ) . "\n\n" . ( $lenker ? implode( "\n", $lenker ) : $ingen );
	}

	/**
	 * Legger til kilder fra nettsøket og en merknad hvis svaret ble avkortet.
	 */
	private static function med_kilder( array $svar ) {
		$tekst = rtrim( $svar['tekst'] );
		if ( ! empty( $svar['avkortet'] ) ) {
			$tekst .= "\n\n> " . __( 'Merk: Svaret ble avkortet fordi modellen nådde lengdegrensen.', 'virtuell-skolestab' );
		}
		if ( ! empty( $svar['kilder'] ) ) {
			$tekst .= "\n\n### " . __( 'Kilder fra nettsøk', 'virtuell-skolestab' ) . "\n\n";
			foreach ( $svar['kilder'] as $k ) {
				$tittel = str_replace( array( '[', ']' ), '', $k['tittel'] );
				$tekst .= "- [{$tittel}]({$k['uri']})\n";
			}
		}
		return $tekst . "\n";
	}

	/* ------------------------------------------------------------------ */
	/* Arbeidsplanen og godkjenningen                                      */
	/* ------------------------------------------------------------------ */

	private static function steg_plan( $id ) {
		$b         = SKS_Sak::bestilling( $id );
		$maks      = (int) SKS_Innstillinger::hent( 'maks_radgivere' );
		$utredere  = array_keys( SKS_Roller::utredere() );
		$valgte    = array_values( array_intersect( (array) ( $b['radgivere'] ?? array() ), $utredere ) );
		$godkjenne = ! empty( $b['godkjenn_plan'] );

		$oppgave  = "\n\n## Oppgaven din nå: les saken og lag arbeidsplanen\n\n";
		$oppgave .= "Les bestillingen og dokumentene. Finn ut hvilke fagområder saken berører, og hvilke rådgivere du derfor trenger.\n\n";
		if ( $valgte ) {
			$oppgave .= 'Saksbehandleren har bedt om disse rådgiverne, og du skal bruke dem og bare dem: ' . implode( ', ', $valgte ) . ".\n\n";
		} else {
			$oppgave .= "Bruk bare de rådgiverne saken trenger, høyst {$maks}. Tre gode notater er bedre enn sju tynne.\n\n";
		}
		$oppgave .= "Gi hver rådgiver et presist oppdrag. Rådgiverne ser ikke det du ser, men de får bestillingen og sakens dokumenter sammen med oppdraget. Oppdraget må si hva saken gjelder, hvilke dokumenter som er særlig relevante, og hvilke spørsmål du vil ha svar på. Nummerer spørsmålene, for rådgiverne svarer på dem ett for ett.\n\n";
		$oppgave .= "Kontrollørene og klarspråkrådgiveren skal ikke ha oppdrag nå. De kommer inn når utkastet er skrevet.\n\n";
		if ( $godkjenne ) {
			$oppgave .= 'Saksbehandleren ser over planen før staben settes i gang. Du kan stille saksbehandleren inntil ' . self::MAKS_SPORSMAL . " korte spørsmål i feltet «sporsmal». Spør bare om ting som har betydning for utredningen, og som ikke står i bestillingen eller dokumentene. Lag likevel en fullstendig plan ut fra det mest rimelige utgangspunktet, og skriv i arbeidsplanen hva du har forutsatt.\n\n";
			if ( '' !== self::dialog_tekst( $id ) ) {
				$oppgave .= "Saksbehandleren har svart på spørsmålene dine eller kommentert den forrige planen (se «Avklaringer fra saksbehandleren» i bestillingen). Ta hensyn til det i den nye planen, og still bare nye spørsmål hvis noe fortsatt er uklart.\n\n";
			}
		} else {
			$oppgave .= "Du kan ikke spørre saksbehandleren underveis. Hvis bestillingen mangler opplysninger, tar du det mest rimelige utgangspunktet og skriver i arbeidsplanen hva du har forutsatt.\n\n";
		}
		$oppgave .= "Svar med JSON. Feltet «arbeidsplan» skal være en kort arbeidsplan i Markdown: hva saken gjelder, hvilke fagområder den berører, hvilke rådgivere du bruker og hvorfor, og hva som mangler eller er forutsatt. Feltet «radgivere» er listen over oppdragene.\n";

		$egenskaper = array(
			'arbeidsplan' => array( 'type' => 'string' ),
			'radgivere'   => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'rolle'       => array(
							'type' => 'string',
							'enum' => $valgte ? $valgte : $utredere,
						),
						'begrunnelse' => array( 'type' => 'string' ),
						'oppdrag'     => array( 'type' => 'string' ),
					),
					'required'   => array( 'rolle', 'begrunnelse', 'oppdrag' ),
				),
			),
		);
		if ( $godkjenne ) {
			$egenskaper['sporsmal'] = array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			);
		}
		$skjema = array(
			'type'       => 'object',
			'properties' => $egenskaper,
			'required'   => array( 'arbeidsplan', 'radgivere' ),
		);

		$deler     = self::grunnlag( $id );
		$deler[]   = array( 'text' => $oppgave );
		$svar      = self::skolesjef( $id, $deler, $skjema );
		$data      = self::tolk_json_trygt( $id, 'plan', $svar['tekst'] );
		$radgivere = self::les_radgivere( $data, $utredere, $valgte );

		// Ett nytt forsøk hvis svaret ikke hadde noen gyldige rådgivere.
		if ( ! $radgivere ) {
			$deler[ count( $deler ) - 1 ] = array( 'text' => $oppgave . "\n\nMERK: Det forrige svaret ditt inneholdt ingen gyldige rådgivere. Feltet «rolle» må være nøyaktig én av disse verdiene: " . implode( ', ', $valgte ? $valgte : $utredere ) . ". Svar på nytt med hele JSON-en, med både «arbeidsplan» og «radgivere»." );
			$svar2     = self::skolesjef( $id, $deler, $skjema );
			$svar      = self::summer_bruk( $svar, $svar2 );
			$data2     = self::tolk_json_trygt( $id, 'plan-forsok-2', $svar2['tekst'] );
			$radgivere = self::les_radgivere( $data2, $utredere, $valgte );
			if ( $radgivere || ! self::forste( $data, array( 'arbeidsplan', 'plan', 'workplan' ) ) ) {
				$data = $data2;
			}
		}

		// Rådgivere saksbehandleren ba om, men som skolesjefen glemte, får et generelt oppdrag.
		$generelt = self::generelt_oppdrag();
		foreach ( $valgte as $rolle ) {
			if ( ! isset( $radgivere[ $rolle ] ) ) {
				$radgivere[ $rolle ] = array(
					'rolle'       => $rolle,
					'begrunnelse' => __( 'Saksbehandleren ba om denne rådgiveren.', 'virtuell-skolestab' ),
					'oppdrag'     => $generelt,
				);
			}
		}
		if ( ! $valgte ) {
			$radgivere = array_slice( $radgivere, 0, $maks, true );
		}
		$merknad = '';
		if ( ! $radgivere ) {
			// Heller enn å stoppe: skolefag og juss er relevante i nesten alle saker fra skolen.
			foreach ( apply_filters( 'sks_reserveradgivere', array( 'radgiver-skolefaglig', 'radgiver-juss' ) ) as $rolle ) {
				$radgivere[ $rolle ] = array(
					'rolle'       => $rolle,
					'begrunnelse' => __( 'Valgt automatisk fordi skolesjefen ikke valgte noen rådgivere.', 'virtuell-skolestab' ),
					'oppdrag'     => $generelt,
				);
			}
			$merknad = __( 'Skolesjefen svarte ikke med noen gyldige rådgivere, heller ikke etter et nytt forsøk. Skolestaben gikk derfor videre med rådgiverne for skolefag og juss. Svaret fra modellen er lagret i saksmappen under logg/.', 'virtuell-skolestab' );
		}

		$sporsmal = array();
		if ( $godkjenne ) {
			foreach ( self::som_liste( self::forste( $data, array( 'sporsmal', 'spørsmål', 'questions' ) ) ) as $s ) {
				$s = trim( is_array( $s ) ? (string) self::forste( $s, array( 'sporsmal', 'spørsmål', 'question', 'tekst' ) ) : (string) $s );
				if ( '' !== $s ) {
					$sporsmal[] = $s;
				}
			}
			$sporsmal = array_slice( $sporsmal, 0, self::MAKS_SPORSMAL );
		}

		update_post_meta(
			$id,
			'_sks_plan',
			array(
				'radgivere'   => array_values( $radgivere ),
				'arbeidsplan' => trim( (string) self::forste( $data, array( 'arbeidsplan', 'plan', 'workplan' ) ) ),
				'merknad'     => $merknad,
				'sporsmal'    => $sporsmal,
			)
		);
		self::skriv_arbeidsplan( $id );
		return $svar;
	}

	private static function generelt_oppdrag() {
		return __( 'Vurder saken ut fra ditt fagområde, og svar på de spørsmålene i bestillingen som hører til fagområdet ditt.', 'virtuell-skolestab' );
	}

	/**
	 * Skriver arbeidsplan.md ut fra planen og avklaringene med saksbehandleren.
	 */
	private static function skriv_arbeidsplan( $id ) {
		$plan = self::plan( $id );
		$md   = "# Arbeidsplan\n\n" . $plan['arbeidsplan'] . "\n";
		if ( ! empty( $plan['merknad'] ) ) {
			$md .= "\n> " . $plan['merknad'] . "\n";
		}
		$dialog = self::dialog_tekst( $id );
		if ( '' !== $dialog ) {
			$md .= "\n## Avklaringer fra saksbehandleren\n\n" . $dialog;
		}
		if ( ! empty( $plan['godkjent'] ) ) {
			$md .= "\n## Godkjenning\n\n" . $plan['godkjent'] . "\n";
		}
		$md .= "\n## Oppdrag til rådgiverne\n";
		foreach ( $plan['radgivere'] as $r ) {
			$md .= "\n### " . SKS_Roller::navn( $r['rolle'] ) . "\n\n";
			if ( ! empty( $r['begrunnelse'] ) ) {
				$md .= '*' . str_replace( '*', '', $r['begrunnelse'] ) . "*\n\n";
			}
			$md .= $r['oppdrag'] . "\n";
		}
		SKS_Sak::skriv( $id, 'arbeidsplan.md', $md );
	}

	/**
	 * Lagrer svarene og kommentaren fra saksbehandleren i bestillingen.
	 */
	private static function lagre_dialog( $id, array $svar, $kommentar ) {
		$b        = SKS_Sak::bestilling( $id );
		$plan     = self::plan( $id );
		$sporsmal = (array) ( $plan['sporsmal'] ?? array() );
		$dialog   = (array) ( $b['dialog'] ?? array() );
		foreach ( $sporsmal as $i => $s ) {
			$tekst = trim( (string) ( $svar[ $i ] ?? '' ) );
			if ( '' !== $tekst ) {
				$dialog[] = array(
					'type'     => 'svar',
					'sporsmal' => $s,
					'svar'     => $tekst,
				);
			}
		}
		if ( '' !== trim( $kommentar ) ) {
			$dialog[] = array(
				'type'  => 'kommentar',
				'tekst' => trim( $kommentar ),
			);
		}
		$b['dialog'] = $dialog;
		update_post_meta( $id, '_sks_bestilling', $b );
	}

	/**
	 * Saksbehandleren godkjenner planen, eventuelt med endrede rådgivere og oppdrag.
	 *
	 * @param array $radgivere Liste med array( rolle, oppdrag ).
	 */
	public static function godkjenn_plan( $id, array $radgivere, array $svar, $kommentar ) {
		if ( 'plan' !== self::venter_pa( $id ) ) {
			throw new Exception( __( 'Arbeidsplanen venter ikke på godkjenning.', 'virtuell-skolestab' ) );
		}
		$plan     = self::plan( $id );
		$utredere = array_keys( SKS_Roller::utredere() );
		$gamle    = array();
		foreach ( $plan['radgivere'] as $r ) {
			$gamle[ $r['rolle'] ] = $r;
		}
		$nye = array();
		foreach ( $radgivere as $r ) {
			$rolle = sanitize_key( $r['rolle'] ?? '' );
			if ( ! in_array( $rolle, $utredere, true ) || isset( $nye[ $rolle ] ) ) {
				continue;
			}
			$oppdrag      = trim( sanitize_textarea_field( (string) ( $r['oppdrag'] ?? '' ) ) );
			$nye[ $rolle ] = array(
				'rolle'       => $rolle,
				'begrunnelse' => isset( $gamle[ $rolle ] ) ? $gamle[ $rolle ]['begrunnelse'] : __( 'Lagt til av saksbehandleren.', 'virtuell-skolestab' ),
				'oppdrag'     => '' !== $oppdrag ? $oppdrag : self::generelt_oppdrag(),
			);
		}
		if ( ! $nye ) {
			throw new Exception( __( 'Velg minst én rådgiver.', 'virtuell-skolestab' ) );
		}

		$fjernet = array_diff( array_keys( $gamle ), array_keys( $nye ) );
		$lagt    = array_diff( array_keys( $nye ), array_keys( $gamle ) );
		$endret  = array();
		foreach ( $nye as $rolle => $r ) {
			if ( isset( $gamle[ $rolle ] ) && trim( $gamle[ $rolle ]['oppdrag'] ) !== $r['oppdrag'] ) {
				$endret[] = $rolle;
			}
		}
		$navn   = function ( $roller ) {
			return implode( ', ', array_map( array( 'SKS_Roller', 'navn' ), $roller ) );
		};
		$deler = array();
		if ( $fjernet ) {
			$deler[] = sprintf( __( 'tok bort %s', 'virtuell-skolestab' ), $navn( $fjernet ) );
		}
		if ( $lagt ) {
			$deler[] = sprintf( __( 'la til %s', 'virtuell-skolestab' ), $navn( $lagt ) );
		}
		if ( $endret ) {
			$deler[] = sprintf( __( 'endret oppdraget til %s', 'virtuell-skolestab' ), $navn( $endret ) );
		}
		self::lagre_dialog( $id, $svar, $kommentar );

		$plan['radgivere'] = array_values( $nye );
		$plan['godkjent']  = $deler
			? sprintf( __( 'Saksbehandleren godkjente planen og %s.', 'virtuell-skolestab' ), implode( ', ', $deler ) )
			: __( 'Saksbehandleren godkjente planen uten endringer.', 'virtuell-skolestab' );
		update_post_meta( $id, '_sks_plan', $plan );
		self::skriv_arbeidsplan( $id );
		SKS_Sak::sett_oppgave(
			$id,
			'godkjenning',
			array(
				'status' => 'ferdig',
				'start'  => time(),
				'slutt'  => time(),
			)
		);
	}

	/**
	 * Saksbehandleren ber om en ny plan. Svarene og kommentaren går med til skolesjefen.
	 */
	public static function ny_plan( $id, array $svar, $kommentar ) {
		if ( 'plan' !== self::venter_pa( $id ) ) {
			throw new Exception( __( 'Arbeidsplanen kan ikke lages på nytt nå.', 'virtuell-skolestab' ) );
		}
		self::lagre_dialog( $id, $svar, $kommentar );
		delete_post_meta( $id, '_sks_plan' );
		SKS_Sak::nullstill_oppgave( $id, 'plan' );
	}

	/* ------------------------------------------------------------------ */
	/* Utredning, kvalitetssikring, utkast, kontroll og revisjon           */
	/* ------------------------------------------------------------------ */

	private static function oppdrag_for( $id, $rolle ) {
		foreach ( self::plan( $id )['radgivere'] as $r ) {
			if ( $r['rolle'] === $rolle ) {
				return $r['oppdrag'];
			}
		}
		return '';
	}

	private static function steg_radgiver( $id, $rolle ) {
		// Rollene overlater noe til hverandre og må vite hvem som faktisk er med.
		$andre   = array_diff( wp_list_pluck( self::plan( $id )['radgivere'], 'rolle' ), array( $rolle ) );
		$med     = $andre ? 'Disse rådgiverne er også med i saken: ' . implode( ', ', array_map( array( 'SKS_Roller', 'navn' ), $andre ) ) . '.' : 'Du er den eneste rådgiveren i saken.';
		$deler   = self::grunnlag( $id );
		$deler[] = array( 'text' => "\n\n## Oppdrag fra skolesjefen\n\n" . self::oppdrag_for( $id, $rolle ) . "\n\n{$med}\n\nSkriv notatet ditt nå." );
		$svar    = self::rolle( $id, $rolle, $deler, true );
		if ( in_array( $rolle, SKS_Roller::APNER_SIDER, true ) ) {
			$svar['tekst'] = rtrim( $svar['tekst'] ) . self::apnede_sider( $svar, __( 'Ingen. Lovtekst og veiledere fra nettet er da i beste fall kontrollert mot søketreff.', 'virtuell-skolestab' ) );
		}
		SKS_Sak::skriv( $id, 'notater/' . $rolle . '.md', self::med_kilder( $svar ) );
		return $svar;
	}

	private static function steg_kvalitet( $id ) {
		$plan     = self::plan( $id );
		$roller   = wp_list_pluck( $plan['radgivere'], 'rolle' );
		$oppgave  = "\n\n## Oppgaven din nå: kontroller notatene\n\n";
		$oppgave .= "Alle rådgiverne har levert. Kontroller notatene: Har påstandene kilder? Stemmer tallene på tvers av notatene og med dokumentene? Motsier rådgiverne hverandre? Har de svart på det du ba om?\n\n";
		$oppgave .= 'Hvis noe er uklart, kan du sende en rådgiver tilbake med ett presist oppfølgingsspørsmål. Gjør det bare når svaret vil gjøre dokumentet bedre. Du kan stille høyst ' . self::MAKS_OPPFOLGING . " oppfølgingsspørsmål i alt, høyst ett per rådgiver. Det er helt i orden å ikke stille noen.\n\n";
		$oppgave .= "Svar med JSON. Feltet «vurdering» skal være en kort vurdering av notatene i Markdown, til arbeidsplanen. Feltet «oppfolging» er listen over oppfølgingsspørsmål, og kan være tom.\n";

		$skjema = array(
			'type'       => 'object',
			'properties' => array(
				'vurdering'  => array( 'type' => 'string' ),
				'oppfolging' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'rolle'    => array(
								'type' => 'string',
								'enum' => $roller,
							),
							'sporsmal' => array( 'type' => 'string' ),
						),
						'required'   => array( 'rolle', 'sporsmal' ),
					),
				),
			),
			'required'   => array( 'vurdering', 'oppfolging' ),
		);

		$deler   = self::grunnlag( $id );
		$deler[] = array( 'text' => "\n\n## Arbeidsplanen din\n\n" . SKS_Sak::les( $id, 'arbeidsplan.md' ) );
		$deler[] = array( 'text' => "\n\n## Notatene fra staben\n" . self::notater_tekst( $id ) );
		$deler[] = array( 'text' => $oppgave );
		$svar    = self::skolesjef( $id, $deler, $skjema );
		$data    = self::tolk_json_trygt( $id, 'kvalitet', $svar['tekst'] );
		if ( ! $data ) {
			// Uten gyldig JSON bruker vi svaret som vurdering og går videre uten oppfølging.
			$data = array( 'vurdering' => $svar['tekst'] );
		}

		$oppfolging = array();
		$liste      = self::forste( $data, array( 'oppfolging', 'oppfølging', 'oppfolgingssporsmal', 'followups', 'sporsmal' ) );
		foreach ( self::som_liste( $liste ) as $o ) {
			if ( ! is_array( $o ) ) {
				continue;
			}
			$rolle    = self::finn_rolle( (string) self::forste( $o, array( 'rolle', 'role', 'id', 'radgiver', 'navn', 'name' ) ), $roller );
			$sporsmal = trim( (string) self::forste( $o, array( 'sporsmal', 'spørsmål', 'question', 'tekst' ) ) );
			if ( $rolle && '' !== $sporsmal && ! isset( $oppfolging[ $rolle ] ) ) {
				$oppfolging[ $rolle ] = array(
					'rolle'    => $rolle,
					'sporsmal' => $sporsmal,
				);
			}
		}
		$oppfolging = array_values( array_slice( $oppfolging, 0, self::MAKS_OPPFOLGING, true ) );

		$md = "## Kvalitetssikring av notatene\n\n" . trim( (string) self::forste( $data, array( 'vurdering', 'assessment', 'tekst' ) ) ) . "\n";
		if ( $oppfolging ) {
			$md .= "\n### Oppfølgingsspørsmål\n\n";
			foreach ( $oppfolging as $o ) {
				$md .= '- ' . SKS_Roller::navn( $o['rolle'] ) . ': ' . $o['sporsmal'] . "\n";
			}
		}
		// Kjøres steget på nytt, erstatter vi den forrige kvalitetssikringen.
		$plan_md = (string) SKS_Sak::les( $id, 'arbeidsplan.md' );
		$plan_md = preg_replace( '/\n## Kvalitetssikring av notatene\n.*$/s', '', $plan_md );
		SKS_Sak::skriv( $id, 'arbeidsplan.md', rtrim( $plan_md ) . "\n\n" . $md );
		foreach ( (array) ( self::kvalitet( $id )['oppfolging'] ?? array() ) as $gammel ) {
			SKS_Sak::nullstill_oppgave( $id, 'oppfolging:' . $gammel['rolle'] );
		}
		update_post_meta( $id, '_sks_kvalitet', array( 'oppfolging' => $oppfolging ) );
		return $svar;
	}

	private static function steg_oppfolging( $id, $rolle ) {
		$sporsmal = '';
		foreach ( self::kvalitet( $id )['oppfolging'] as $o ) {
			if ( $o['rolle'] === $rolle ) {
				$sporsmal = $o['sporsmal'];
			}
		}
		$notat   = (string) SKS_Sak::les( $id, 'notater/' . $rolle . '.md' );
		$deler   = self::grunnlag( $id );
		$deler[] = array( 'text' => "\n\n## Oppdraget du fikk fra skolesjefen\n\n" . self::oppdrag_for( $id, $rolle ) );
		$deler[] = array( 'text' => "\n\n## Notatet du leverte\n\n" . $notat );
		$deler[] = array( 'text' => "\n\n## Oppfølgingsspørsmål fra skolesjefen\n\n{$sporsmal}\n\nSvar med et kort tillegg til notatet, i Markdown. Ikke gjenta notatet." );
		$svar    = self::rolle( $id, $rolle, $deler, true );

		// Fjern et eventuelt tidligere tillegg før vi legger til det nye.
		$notat   = preg_replace( '/\n## Tillegg etter oppfølgingsspørsmål\n.*$/s', '', $notat );
		$tillegg = "\n\n## Tillegg etter oppfølgingsspørsmål\n\n**Spørsmål fra skolesjefen:** {$sporsmal}\n\n" . self::med_kilder( $svar );
		SKS_Sak::skriv( $id, 'notater/' . $rolle . '.md', rtrim( $notat ) . $tillegg );
		return $svar;
	}

	private static function steg_utkast( $id ) {
		// Kontrollørene bestemmes nå, når staben er endelig.
		delete_post_meta( $id, '_sks_kontrollorer' );
		update_post_meta( $id, '_sks_kontrollorer', self::beregn_kontrollorer( $id ) );
		$b        = SKS_Sak::bestilling( $id );
		$oppgave  = "\n\n## Oppgaven din nå: skriv utkastet\n\n";
		$oppgave .= 'Skriv utkastet til ' . mb_strtolower( $b['leveranse'] ) . " på grunnlag av sakens dokumenter og notatene fra staben.\n\n";
		$oppgave .= "Følg malen under. Den er laget for denne typen dokument, men du kan ta bort deler som ikke er relevante, og legge til mellomtitler saken trenger. Teksten i hakeparentes er veiledning til deg og skal ikke stå i dokumentet.\n\n";
		$oppgave .= "Fyll ut det du vet fra bestillingen. Opplysninger du ikke har, som saksbehandler og arkivsaksnummer, lar du stå i hakeparentes, for eksempel [navn].\n\n";
		$oppgave .= "Når du bruker opplysninger fra et rådgivernotat, skal kilden rådgiveren oppga, følge med, men ikke rådgiveren eller notatet. Er opplysningen merket med «" . SKS_Kildekontroll::MERKE . "», følger merket også med. Er noe usikkert eller faglig omstridt, skal det komme fram som et spørsmål i saken, ikke som en uenighet mellom rådgivere. Dokumentet skal ikke vise til staben. Se regelen om at vurderingene er kommunens egne.\n\n";
		if ( $b['standpunkt'] ?? '' ) {
			$oppgave .= "Administrasjonen har et foreløpig standpunkt. Prøv det mot det utredningen viser, med de sterkeste argumentene imot. Holder det, bygger anbefalingen på det. Holder det ikke, skriver du den anbefalingen det er grunnlag for.\n\n";
		}
		$oppgave .= "Notatene fra staben er ofte skrevet som lister. Skriv innholdet om til sammenhengende tekst under overskriftene, slik reglene for formen sier. Særlig vurderingen skal være løpende prosa der argumentene veies mot hverandre.\n\n";
		$oppgave .= "Svar bare med selve dokumentet i Markdown, uten innledning eller kommentarer.\n\n### Malen\n\n" . SKS_Roller::mal( $b['leveranse'] ) . "\n";

		$deler   = self::grunnlag( $id );
		$deler[] = array( 'text' => "\n\n## Arbeidsplanen din\n\n" . SKS_Sak::les( $id, 'arbeidsplan.md' ) );
		$deler[] = array( 'text' => "\n\n## Notatene fra staben\n" . self::notater_tekst( $id ) );
		$deler[] = array( 'text' => $oppgave );
		list( $svar, $utkast ) = self::skolesjef_med_kontroll(
			$id,
			$deler,
			null,
			'utkast',
			'',
			function ( $svar, $steg ) use ( $id ) {
				$tekst = self::rens_markdown( $svar['tekst'] );
				self::tolk_json_trygt( $id, $steg, $svar['tekst'] );
				return array( $tekst, $tekst );
			}
		);
		SKS_Sak::skriv( $id, 'utkast.md', $utkast );
		return $svar;
	}

	/* ------------------------------------------------------------------ */
	/* Kontroll av at dokumentet er helt                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Ser etter tegn på at modellen har kortet ned dokumentet i stedet for å skrive det helt,
	 * for eksempel bare «...» eller «resten er uendret».
	 *
	 * @return array|null Null når dokumentet ser helt ut, ellers array( 'tekst' => forklaring, 'hard' => bool ).
	 *                    «hard» betyr at dokumentet ikke kan brukes. Et dokument som bare er mye kortere
	 *                    enn forrige versjon, kan være en ønsket forenkling og godtas etter et nytt forsøk.
	 */
	private static function ufullstendig( $dokument, $forrige = '' ) {
		$tekst = trim( (string) $dokument );
		$ren   = trim( preg_replace( '/[\s#*_>|\-.…]+/u', ' ', $tekst ) );
		if ( mb_strlen( $ren ) < 80 ) {
			return array(
				'tekst' => __( 'dokumentet var tomt eller bare et plassholdertegn som «...»', 'virtuell-skolestab' ),
				'hard'  => true,
			);
		}
		if ( preg_match( '/^[ \t>*-]*(?:\.{3,}|…|\[\s*(?:\.{3}|…)\s*\]|\(\s*(?:\.{3}|…)\s*\))[ \t]*$/mu', $tekst ) ) {
			return array(
				'tekst' => __( 'dokumentet hadde linjer med bare «...» der teksten skulle stått', 'virtuell-skolestab' ),
				'hard'  => true,
			);
		}
		$henvisning = '/\b(?:resten av|øvrige deler av|resterende del(?:er)? av|de øvrige delene av)\s+(?:dokumentet|teksten|saken|saksframlegget|høringssvaret|uttalelsen|notatet|vurderingen|utkastet)\b[^.\n]{0,40}\b(?:uendret|uendra|som før|som i utkastet|som tidligere|beholdes)/iu';
		$linje      = '/^[ \t>*-]*[\[(]\s*(?:uendret|uendra|som før|som i utkastet|tekst som før|resten)[^\])\n]{0,80}[\])][ \t]*$/miu';
		if ( preg_match( $henvisning, $tekst ) || preg_match( $linje, $tekst ) ) {
			return array(
				'tekst' => __( 'dokumentet viste til deler som ikke var tatt med, for eksempel «resten er uendret»', 'virtuell-skolestab' ),
				'hard'  => true,
			);
		}
		$lengde = mb_strlen( trim( (string) $forrige ) );
		if ( $lengde > 2000 && mb_strlen( $tekst ) < 0.4 * $lengde ) {
			return array(
				'tekst' => sprintf( __( 'dokumentet var mye kortere enn forrige versjon (%1$d mot %2$d tegn)', 'virtuell-skolestab' ), mb_strlen( $tekst ), $lengde ),
				'hard'  => false,
			);
		}
		return null;
	}

	/**
	 * Kaller skolesjefen og kontrollerer at dokumentet er helt. Er det ikke det, får skolesjefen
	 * ett nytt forsøk med beskjed om hva som var galt.
	 *
	 * @param callable $tolk Får svaret og stegnavnet og returnerer array( dokumenttekst, resultat ).
	 * @return array array( svar, resultat ).
	 */
	private static function skolesjef_med_kontroll( $id, array $deler, $skjema, $steg, $forrige, callable $tolk ) {
		$svar    = self::skolesjef( $id, $deler, $skjema );
		$res     = $tolk( $svar, $steg );
		$problem = self::ufullstendig( $res[0], $forrige );
		if ( ! $problem ) {
			return array( $svar, $res[1] );
		}
		$siste                    = count( $deler ) - 1;
		$deler[ $siste ]['text'] .= "\n\n## Viktig\n\nDet forrige svaret ditt kunne ikke brukes, fordi {$problem['tekst']}. Skriv hele dokumentet fra første til siste linje, også delene som ikke er endret. Ikke bruk «...», «[...]» eller henvisninger som «resten er uendret».\n";
		$nytt                     = self::skolesjef( $id, $deler, $skjema );
		$res                      = $tolk( $nytt, $steg . '-nytt-forsok' );
		$nytt                     = self::summer_bruk( $svar, $nytt );
		$problem                  = self::ufullstendig( $res[0], $forrige );
		if ( $problem && $problem['hard'] ) {
			throw new Exception( sprintf( __( 'Skolesjefen leverte ikke hele dokumentet to ganger på rad (%s). Prøv steget på nytt. Skjer det igjen, kan en modell som skriver lengre svar hjelpe.', 'virtuell-skolestab' ), $problem['tekst'] ) );
		}
		return array( $nytt, $res[1] );
	}

	private static function steg_kontroll( $id, $rolle ) {
		// Motpartsleseren skal kontrollere tallene mot kildene og trenger dokumentene.
		$motpart = 'kontroll-motpartsleser' === $rolle;
		$deler   = self::grunnlag( $id, $motpart );
		// Pragmatikeren trenger notatene for å skille lovkrav fra god praksis.
		if ( $motpart || 'kontroll-pragmatiker' === $rolle ) {
			$deler[] = array( 'text' => "\n\n## Notatene staben skrev\n" . self::notater_tekst( $id ) );
		}
		$beskjed = $motpart && ! empty( SKS_Sak::bestilling( $id )['kildekontroll'] ) ? ' Kildekontrolløren skal lese dokumentet etterpå.' : '';
		$deler[] = array( 'text' => "\n\n## Utkastet du skal lese\n\n" . SKS_Sak::les( $id, 'utkast.md' ) . "\n\nLes utkastet og svar med funnene dine." . $beskjed );
		$svar    = self::rolle( $id, $rolle, $deler, $motpart );
		SKS_Sak::skriv( $id, 'notater/' . $rolle . '.md', self::med_kilder( $svar ) );
		return $svar;
	}

	/**
	 * Henter dokumentet ut av et JSON-svar, eller bruker hele svaret når modellen svarte med Markdown.
	 */
	/** Utkastet og kontrollørenes merknader, når den gjeldende versjonen ikke kan brukes. */
	private static function utkast_med_merknader( $id ) {
		$t = "### Utkastet ditt\n\n" . SKS_Sak::les( $id, 'utkast.md' );
		foreach ( self::kontrollorer( $id ) as $k ) {
			$merknad = SKS_Sak::les( $id, 'notater/' . $k . '.md' );
			if ( $merknad ) {
				$t .= "\n\n### Innvendinger fra " . SKS_Roller::navn( $k ) . "\n\n" . $merknad;
			}
		}
		return $t;
	}

	/** Tolker for skolesjef_med_kontroll: dokumentet og hele JSON-svaret. */
	private static function dokument_tolker( $id ) {
		return function ( $svar, $steg ) use ( $id ) {
			try {
				$res = self::dokument_fra_svar( $id, $steg, $svar );
			} catch ( Exception $e ) {
				// Et tomt svar behandles som et ufullstendig dokument, slik at skolesjefen får et nytt forsøk.
				$res = array( '', array() );
			}
			return array( $res[0], $res );
		};
	}

	private static function dokument_fra_svar( $id, $steg, array $svar ) {
		self::logg_svar( $id, $steg, $svar['tekst'] );
		$deler = self::seksjoner( $svar['tekst'] );
		if ( isset( $deler['dokument'] ) ) {
			$data     = array(
				'behandling' => $deler['behandling'] ?? '',
				'melding'    => $deler['melding'] ?? '',
			);
			$dokument = $deler['dokument'];
			if ( '' === trim( $dokument ) ) {
				throw new Exception( __( 'Skolesjefen leverte ikke noe ferdig dokument. Prøv steget på nytt.', 'virtuell-skolestab' ) );
			}
			return array( self::rens_markdown( $dokument ), $data );
		}
		// Eldre svarformat: JSON med feltene dokument, behandling og melding.
		$data     = self::tolk_json_tekst( $svar['tekst'] );
		$dokument = (string) self::forste( $data, array( 'dokument', 'document', 'saksframlegg', 'tekst', 'text' ) );
		if ( '' === trim( $dokument ) && ! $data && preg_match( '/^\s*#/', $svar['tekst'] ) ) {
			$dokument = $svar['tekst'];
		}
		if ( '' === trim( $dokument ) ) {
			throw new Exception( __( 'Skolesjefen leverte ikke noe ferdig dokument. Prøv steget på nytt.', 'virtuell-skolestab' ) );
		}
		return array( self::rens_markdown( $dokument ), is_array( $data ) ? $data : array() );
	}

	/**
	 * Beskjed til skolesjefen eller klarspråkrådgiveren om setninger som viser til staben.
	 * Tom når det ikke er noen.
	 */
	private static function stabsomtale_beskjed( $dokument ) {
		$funn = SKS_Roller::stabsomtale( $dokument );
		if ( ! $funn ) {
			return '';
		}
		return "### Setninger som ser ut til å vise til staben\n\nDokumentet skal ikke nevne rådgiverne, kontrollørene eller notatene deres. Skriv om setningene under slik at vurderingen står som kommunens egen, men behold innholdet, kildene og eventuell usikkerhet. La en setning stå bare hvis den gjelder virkelige personer eller instanser i saken.\n\n> " . implode( "\n>\n> ", $funn ) . "\n\n";
	}

	/**
	 * Sier fra til saksbehandleren i meldingen når det gjeldende dokumentet fortsatt ser ut til
	 * å vise til staben. Merknaden byttes ut hver gang dokumentene lages.
	 */
	private static function merk_stabsomtale( $id ) {
		$start   = '**Se over før saken sendes ut:**';
		$melding = (string) SKS_Sak::les( $id, 'melding.md' );
		$ny      = rtrim( explode( $start, $melding )[0] );
		$funn    = SKS_Roller::stabsomtale( self::gjeldende_tekst( $id ) );
		if ( $funn ) {
			$ny .= "\n\n" . $start . " Dokumentet ser fortsatt ut til å vise til de virtuelle rådgiverne. Skriv om disse setningene, eller be om en endring:\n\n- " . implode( "\n- ", $funn );
		}
		if ( rtrim( $melding ) !== $ny ) {
			SKS_Sak::skriv( $id, 'melding.md', ltrim( $ny ) . "\n" );
		}
	}

	private static function steg_revisjon( $id ) {
		$kontrollorer = self::kontrollorer( $id );
		$oppgave      = "\n\n## Oppgaven din nå: rett utkastet og ferdigstill\n\n";
		$oppgave     .= 'Gå gjennom innvendingene fra kontrollørene (' . implode( ', ', array_map( array( 'SKS_Roller', 'navn' ), $kontrollorer ) ) . "). Rett det som bør rettes. Det kontrollørene sier må rettes, skal rettes, med mindre innvendingen er feil. Innvendinger du ikke tar til følge, skal du begrunne. Merknadene kommer som lister, men rettelsene skal skrives inn i den løpende teksten, slik reglene for formen sier.\n\n";
		if ( in_array( 'kontroll-pragmatiker', $kontrollorer, true ) ) {
			$oppgave .= "Motpartsleseren og pragmatikeren trekker ofte i hver sin retning. Det som er lovkrav, og det som skal til for at saken er godt nok opplyst, går foran forenkling. Ellers velger du den enkleste løsningen som er faglig forsvarlig. Si i behandlingen hvordan du har veid dem mot hverandre der de er uenige.\n\n";
		}

		$deler   = self::grunnlag( $id, false );
		$deler[] = array( 'text' => "\n\n## Notatene fra staben\n" . self::notater_tekst( $id ) );
		$deler[] = array( 'text' => "\n\n## Utkastet ditt\n\n" . SKS_Sak::les( $id, 'utkast.md' ) );
		foreach ( $kontrollorer as $k ) {
			$deler[] = array( 'text' => "\n\n## Innvendinger fra " . SKS_Roller::navn( $k ) . "\n\n" . SKS_Sak::les( $id, 'notater/' . $k . '.md' ) );
		}

		$oppgave .= "Rettelsene skal ikke vise til kontrollørene eller rådgiverne i selve dokumentet. Hva du har gjort med innvendingene, hører hjemme i behandlingen og meldingen.\n\n";
		$oppgave .= self::stabsomtale_beskjed( SKS_Sak::les( $id, 'utkast.md' ) );
		$oppgave .= self::svarformat(
			array(
				'DOKUMENT'   => 'hele det ferdige dokumentet i Markdown, fra tittelen til siste linje, også delene du ikke har endret',
				'BEHANDLING' => 'en Markdown-liste over hva du har rettet, og hvilke innvendinger du ikke har tatt til følge, og hvorfor',
				'MELDING'    => 'en kort melding til saksbehandleren i Markdown: hva som er levert, hvilke rådgivere som deltok, om anbefalingen avviker fra administrasjonens foreløpige standpunkt og i så fall hvorfor, og hva saksbehandleren selv bør kontrollere før saken sendes ut, særlig tall, lovhenvisninger og sitater',
			)
		);
		$deler[]  = array( 'text' => $oppgave );
		list( $svar, $res )      = self::skolesjef_med_kontroll( $id, $deler, null, 'revisjon', (string) SKS_Sak::les( $id, 'utkast.md' ), self::dokument_tolker( $id ) );
		list( $dokument, $data ) = $res;
		SKS_Sak::skriv( $id, 'dokument.md', $dokument );
		SKS_Sak::skriv( $id, 'melding.md', trim( (string) self::forste( $data, array( 'melding', 'message' ) ) ) . "\n" );

		$plan_md = (string) SKS_Sak::les( $id, 'arbeidsplan.md' );
		$plan_md = preg_replace( '/\n## Behandling av kontrollørenes innvendinger\n.*$/s', '', $plan_md );
		SKS_Sak::skriv( $id, 'arbeidsplan.md', rtrim( $plan_md ) . "\n\n## Behandling av kontrollørenes innvendinger\n\n" . trim( (string) self::forste( $data, array( 'behandling', 'endringer', 'changes' ) ) ) . "\n" );
		return $svar;
	}

	/* ------------------------------------------------------------------ */
	/* Kildekontrollen                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Lar kildekontrolløren slå opp kildene i en tekst, og lagrer merknadene.
	 *
	 * @param string $dokument Teksten, eller tom når den er lastet opp som fil i en egen kildekontroll.
	 * @param string $forrige  Forrige versjon av dokumentet, når bare endringene er nye.
	 * @return array array( svar, resultat ), der resultatet er det SKS_Kildekontroll::tolk() gir, med «merk».
	 */
	private static function kontroller_kilder( $id, $dokument, $logg, $forrige = '' ) {
		$nett  = (bool) SKS_Innstillinger::hent( 'nettsok' );
		$egen  = self::er_kildekontroll( $id );
		$notat = (string) SKS_Sak::les( $id, SKS_Kildekontroll::NOTAT );
		$deler = self::grunnlag( $id );
		if ( ! $egen ) {
			$deler[] = array( 'text' => "\n\n## Notatene fra staben\n\nNotatene viser hvor opplysningene kommer fra, men er ikke selv en kilde.\n" . self::notater_tekst( $id ) );
		}
		if ( '' !== $notat ) {
			$deler[] = array( 'text' => "\n\n## Merknadene dine fra forrige kontroll\n\n" . $notat );
		}
		if ( '' !== $forrige ) {
			$deler[] = array( 'text' => "\n\n## Forrige versjon av dokumentet\n\n" . $forrige );
		}
		if ( '' !== $dokument ) {
			$deler[] = array( 'text' => "\n\n## Dokumentet du skal kontrollere\n\n" . $dokument );
		}

		$oppgave = "\n\n## Oppgaven din nå: kontroller kildene\n\n";
		if ( $egen ) {
			$fil      = (string) ( SKS_Sak::bestilling( $id )['kontrollfil'] ?? '' );
			$oppgave .= '' !== $fil ? "Teksten du skal kontrollere, er dokumentet «{$fil}» blant sakens dokumenter. De andre dokumentene er kilder du kan kontrollere mot.\n\n" : "Teksten du skal kontrollere, står under «Dokumentet du skal kontrollere». Sakens dokumenter er kilder du kan kontrollere mot.\n\n";
			$oppgave .= "Teksten er ikke skrevet av staben, og ingen skolesjef skal rette den. Skriv derfor til saksbehandleren som ba om kontrollen. «Stanset» betyr her at teksten har feil som må rettes før den brukes.\n\n";
		} elseif ( '' !== $notat ) {
			$oppgave .= "Du har kontrollert dokumentet før, og det er endret siden. Kontroller det som er endret, og alle nye opplysninger. Vurderinger av opplysninger som står uendret, kan du beholde. Lever hele notatet på nytt med oppdatert tabell og konklusjon.\n\n";
		} else {
			$oppgave .= "Slå opp kildene i dokumentet over, slik rollen din beskriver.\n\n";
		}
		if ( $nett ) {
			$oppgave .= "Et søketreff er ikke nok til å bekrefte noe. Åpne siden og finn stedet i teksten. Får du ikke åpnet den, er vurderingen «Ikke tilgjengelig».\n\n";
		} else {
			$oppgave .= "Nettsøk er slått av, så du kan bare kontrollere mot sakens dokumenter. Kilder utenfor dem får vurderingen «Ikke tilgjengelig», aldri «Ikke funnet» eller «Bekreftet», og de er ikke i seg selv grunn til å stanse dokumentet.\n\n";
		}
		$format   = array( 'KONTROLL' => 'hele notatet i Markdown. Den første linjen er konklusjonen, og deretter kommer delene rollen din beskriver, med tabellen til slutt' );
		if ( ! $egen ) {
			$format['MERK'] = 'en liste med ett utdrag på hver linje for opplysningene som er «Ikke tilgjengelig», «Mangler kilde» eller ikke kontrollert. Utdraget er noen ord eller en setning kopiert ordrett fra dokumentet og slutter der opplysningen slutter, for der settes merket «' . SKS_Kildekontroll::MERKE . '» inn automatisk. Er det ingen, lar du det stå tomt';
			if ( false !== strpos( $dokument, SKS_Kildekontroll::MERKE ) ) {
				$format['BEKREFTET'] = 'en liste med ett utdrag på hver linje for opplysningene som alt er merket med «' . SKS_Kildekontroll::MERKE . '» i dokumentet, og som du nå har bekreftet. Utdraget er teksten rett foran merket, kopiert ordrett. Da blir merket fjernet';
			}
		}
		$deler[] = array( 'text' => $oppgave . self::svarformat( $format ) );

		$svar = self::rolle( $id, SKS_Kildekontroll::ROLLE, $deler, true );
		self::logg_svar( $id, $logg, $svar['tekst'] );
		$s   = self::seksjoner( $svar['tekst'] );
		$res = SKS_Kildekontroll::tolk( $s['kontroll'] ?? $svar['tekst'], $nett, ! empty( $svar['avkortet'] ) );
		if ( ! $res ) {
			throw new Exception( __( 'Kildekontrolløren svarte uten en gyldig konklusjon. Prøv steget på nytt.', 'virtuell-skolestab' ) );
		}
		$res['merk']      = array_filter( array_map( 'trim', explode( "\n", $s['merk'] ?? '' ) ) );
		$res['bekreftet'] = array_filter( array_map( 'trim', explode( "\n", $s['bekreftet'] ?? '' ) ) );

		$md = 'Konklusjon: ' . SKS_Kildekontroll::navn( $res['konklusjon'] ) . "\n\n" . $res['notat'];
		if ( ! $nett ) {
			$md .= "\n\n> " . __( 'Nettsøk er slått av i innstillingene. Kontrollen gjelder derfor bare det som kan kontrolleres mot sakens dokumenter.', 'virtuell-skolestab' );
		} else {
			$md .= self::apnede_sider( $svar, __( 'Ingen. Opplysninger med kilder på nettet er da i beste fall kontrollert mot søketreff, også når tabellen sier «Bekreftet».', 'virtuell-skolestab' ) );
		}
		SKS_Sak::skriv( $id, SKS_Kildekontroll::NOTAT, self::med_kilder( array_merge( $svar, array( 'tekst' => $md, 'avkortet' => false ) ) ) );
		return array( $svar, $res );
	}

	private static function steg_kildekontroll( $id, $runde ) {
		$dokument           = (string) SKS_Sak::les( $id, 'dokument.md' );
		list( $svar, $res ) = self::kontroller_kilder( $id, $dokument, 'kildekontroll-' . $runde );
		if ( SKS_Kildekontroll::STANSET !== $res['konklusjon'] && ! self::er_kildekontroll( $id ) ) {
			list( $dokument, $res['merket'] ) = SKS_Kildekontroll::merk( SKS_Kildekontroll::fjern_merke( $dokument, $res['bekreftet'] ), $res['merk'] );
			SKS_Sak::skriv( $id, 'dokument.md', $dokument );
		}
		unset( $res['notat'] );
		$k                      = self::kilder( $id );
		$k['runder'][ $runde ] = $res;
		update_post_meta( $id, '_sks_kilder', $k );
		return $svar;
	}

	/** Skolesjefen retter dokumentet etter en kontroll som stanset det. */
	private static function steg_kilderetting( $id, $runde ) {
		$dokument = (string) SKS_Sak::les( $id, 'dokument.md' );
		$rad      = (string) ( self::kilder( $id )['ekstra'][ $runde - SKS_Kildekontroll::MAKS_RUNDER ] ?? '' );
		$deler    = self::grunnlag( $id );
		$deler[]  = array( 'text' => "\n\n## Dokumentet ditt\n\n" . $dokument );
		$deler[]  = array( 'text' => "\n\n## Merknadene fra kildekontrolløren\n\n" . SKS_Sak::les( $id, SKS_Kildekontroll::NOTAT ) );
		$oppgave  = "\n\n## Oppgaven din nå: rett etter kildekontrollen\n\n";
		$oppgave .= "Kildekontrolløren har stanset dokumentet. Rett det som står under «Må rettes», etter det originalen sier. Kan en påstand ikke rettes, stryker du den. Du skal ikke lete fram en annen kilde for å beholde den.\n\n";
		$oppgave .= "Se deretter om vurderingen, anbefalingen og forslaget til vedtak fortsatt har dekning. Har de ikke det, endrer du dem også. La resten av dokumentet stå som det er, og ikke ta inn nye tall, sitater eller henvisninger som ikke står i merknadene eller i sakens dokumenter. Dokumentet skal ikke vise til kildekontrolløren.\n\n";
		if ( '' !== $rad ) {
			$oppgave .= "Saksbehandleren har sett på feilene og skriver dette til deg. Følg det:\n\n> " . str_replace( "\n", "\n> ", $rad ) . "\n\n";
		}
		$oppgave .= self::svarformat(
			array(
				'DOKUMENT'   => 'hele det rettede dokumentet i Markdown, fra tittelen til siste linje, også delene du ikke har endret',
				'BEHANDLING' => 'en Markdown-liste over hva du har rettet eller strøket, og om det fikk følger for vurderingen eller anbefalingen',
			)
		);
		$deler[]                 = array( 'text' => $oppgave );
		list( $svar, $res )      = self::skolesjef_med_kontroll( $id, $deler, null, 'kilderetting-' . $runde, $dokument, self::dokument_tolker( $id ) );
		list( $dokument, $data ) = $res;
		SKS_Sak::skriv( $id, 'dokument.md', $dokument );

		$tittel  = "## Retting etter kildekontrollen, runde {$runde}";
		$plan_md = (string) SKS_Sak::les( $id, 'arbeidsplan.md' );
		$plan_md = explode( "\n" . $tittel . "\n", $plan_md )[0];
		SKS_Sak::skriv( $id, 'arbeidsplan.md', rtrim( $plan_md ) . "\n\n" . $tittel . "\n\n" . trim( (string) self::forste( $data, array( 'behandling', 'endringer', 'changes' ) ) ) . "\n" );
		return $svar;
	}

	/**
	 * Saksbehandleren bestemmer hva som skal skje med et dokument kildekontrolløren har stanset:
	 * en ny runde med råd til skolesjefen, eller å gå videre på eget ansvar.
	 */
	public static function avgjor_kilder( $id, $handling, $rad ) {
		if ( 'kilder' !== self::venter_pa( $id ) ) {
			throw new Exception( __( 'Kildekontrollen venter ikke på deg nå.', 'virtuell-skolestab' ) );
		}
		$k = self::kilder( $id );
		if ( 'ny-runde' === $handling ) {
			$rad = trim( $rad );
			if ( '' === $rad ) {
				throw new Exception( __( 'Skriv hva skolesjefen skal gjøre med opplysningene.', 'virtuell-skolestab' ) );
			}
			$k['ekstra'][] = $rad;
		} elseif ( 'slipp' === $handling ) {
			$siste                                      = max( array_keys( $k['runder'] ) );
			list( $dokument, $k['runder'][ $siste ]['merket'] ) = SKS_Kildekontroll::merk( (string) SKS_Sak::les( $id, 'dokument.md' ), $k['runder'][ $siste ]['merk'] );
			SKS_Sak::skriv( $id, 'dokument.md', $dokument );
			$k['sluppet'] = true;
		} else {
			throw new Exception( __( 'Ukjent valg.', 'virtuell-skolestab' ) );
		}
		update_post_meta( $id, '_sks_kilder', $k );
	}

	private static function steg_klarsprak( $id ) {
		// Teksten skrives under markørlinjer, ikke i JSON (se seksjoner()).
		$skjema = null;
		$deler  = array(
			array( 'text' => 'Målform: ' . self::malform( $id ) . "\n\n## Teksten du skal gå gjennom\n\n" . SKS_Sak::les( $id, 'dokument.md' ) ),
			array( 'text' => "\n\nSe også etter formen. Punktlister som inneholder vurderinger eller begrunnelser, skriver du om til løpende tekst med tydelige overganger, og lange deler kan få informative mellomtitler. Lister som ramser opp likeverdige ting, som vedtakspunkter, vilkår og vedlegg, lar du stå. Innholdet skal ikke endres. Forslaget til vedtak skal stå ordrett. Bør det skrives klarere, foreslår du ny ordlyd i listen over endringene. Tall, sitater, lovhenvisninger, kilder og merkingen «" . SKS_Kildekontroll::MERKE . "» skal stå nøyaktig som før, for de er kontrollert og blir ikke slått opp på nytt.\n\n" . self::stabsomtale_beskjed( SKS_Sak::les( $id, 'dokument.md' ) ) . self::svarformat(
				array(
					'TEKST'     => 'hele den språkvaskede teksten i Markdown, fra tittelen til siste linje',
					'ENDRINGER' => 'en kort Markdown-liste over endringene, der du markerer alt du er usikker på om endrer meningen',
				)
			) ),
		);
		$inn = (string) SKS_Sak::les( $id, 'dokument.md' );
		if ( self::ufullstendig( $inn ) ) {
			throw new Exception( __( 'Det ferdige dokumentet er tomt eller ufullstendig, så det er ingenting å språkvaske. Kjør steget «Skolesjefen retter og ferdigstiller» på nytt først.', 'virtuell-skolestab' ) );
		}
		$tolk = function ( $svar ) use ( $id ) {
			self::logg_svar( $id, 'klarsprak', $svar['tekst'] );
			$deler = self::seksjoner( $svar['tekst'] );
			if ( isset( $deler['tekst'] ) ) {
				return array( $deler['tekst'], array( 'endringer' => $deler['endringer'] ?? '' ) );
			}
			$data  = self::tolk_json_tekst( $svar['tekst'] );
			$tekst = (string) self::forste( $data, array( 'tekst', 'text', 'dokument' ) );
			if ( '' === trim( $tekst ) && ! $data && preg_match( '/^\s*#/', $svar['tekst'] ) ) {
				$tekst = $svar['tekst'];
			}
			return array( $tekst, $data );
		};
		$svar                   = self::rolle( $id, 'radgiver-klarsprak', $deler, false, $skjema );
		list( $tekst, $data )   = $tolk( $svar );
		$problem                = self::ufullstendig( $tekst, $inn );
		if ( $problem ) {
			$deler[1]['text']    .= "\n\nDet forrige svaret ditt kunne ikke brukes, fordi {$problem['tekst']}. Lever hele teksten fra første til siste linje.";
			$nytt                 = self::rolle( $id, 'radgiver-klarsprak', $deler, false, $skjema );
			$svar                 = self::summer_bruk( $svar, $nytt );
			list( $tekst, $data ) = $tolk( $nytt );
			if ( self::ufullstendig( $tekst, $inn ) ) {
				// Språkvasken er et tillegg. Heller enn å stoppe saken beholdes teksten slik skolesjefen skrev den.
				$tekst = $inn;
				$data  = array( 'endringer' => __( 'Språkvasken kunne ikke brukes, fordi klarspråkrådgiveren ikke leverte hele teksten. Dokumentet er beholdt slik skolesjefen skrev det.', 'virtuell-skolestab' ) );
			}
		}
		$endringer           = trim( (string) self::forste( $data, array( 'endringer', 'changes' ) ) );
		list( $tekst, $satt ) = self::bevar_vedtak( $inn, self::rens_markdown( $tekst ) );
		if ( $satt ) {
			$endringer .= "\n\n" . __( 'Merk: Forslaget til vedtak var endret i språkvasken. Det er satt tilbake til den ordlyden skolesjefen skrev, fordi det er teksten det skal stemmes over.', 'virtuell-skolestab' );
		}
		SKS_Sak::skriv( $id, 'dokument-klarsprak.md', $tekst );
		SKS_Sak::skriv( $id, 'notater/klarsprak-endringer.md', "# Endringer i språkvasken\n\n" . $endringer . "\n" );
		return $svar;
	}

	/**
	 * Setter forslaget til vedtak tilbake til den opprinnelige ordlyden hvis det er endret.
	 *
	 * @return array array( tekst, ble noe satt tilbake? )
	 */
	public static function bevar_vedtak( $for, $etter ) {
		$monster = '/^(#{1,6})[ \t]+(?:Forslag|Framlegg)[ \t]+til[ \t]+(?:vedtak|innstilling|tilråding)[^\n]*\n(.*?)(?=^#{1,6}[ \t]|\z)/msiu';
		if ( ! preg_match( $monster, $for, $a ) || ! preg_match( $monster, $etter, $b, PREG_OFFSET_CAPTURE ) ) {
			return array( $etter, false );
		}
		$flat = function ( $t ) {
			return trim( preg_replace( '/\s+/u', ' ', $t ) );
		};
		if ( $flat( $a[2] ) === $flat( $b[2][0] ) ) {
			return array( $etter, false );
		}
		return array( substr( $etter, 0, $b[2][1] ) . rtrim( $a[2] ) . "\n\n" . substr( $etter, $b[2][1] + strlen( $b[2][0] ) ), true );
	}

	/* ------------------------------------------------------------------ */
	/* Endringer og versjoner                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Teksten saksbehandleren ser som gjeldende dokument.
	 */
	public static function gjeldende_tekst( $id ) {
		return (string) SKS_Sak::les( $id, SKS_Sak::finnes( $id, 'dokument-klarsprak.md' ) ? 'dokument-klarsprak.md' : 'dokument.md' );
	}

	private static function legg_til_versjon( $id, $nr, $type, $instruks, $endringer, $tekst ) {
		SKS_Sak::skriv( $id, 'versjoner/v' . (int) $nr . '.md', $tekst );
		$versjoner   = self::versjoner( $id );
		$versjoner[] = array(
			'nr'        => (int) $nr,
			'tid'       => time(),
			'type'      => $type,
			'instruks'  => $instruks,
			'endringer' => $endringer,
		);
		update_post_meta( $id, '_sks_versjoner', $versjoner );
	}

	private static function neste_versjonsnummer( $id ) {
		$hoyest = 0;
		foreach ( self::versjoner( $id ) as $v ) {
			$hoyest = max( $hoyest, (int) $v['nr'] );
		}
		foreach ( self::endringer( $id ) as $e ) {
			$hoyest = max( $hoyest, (int) $e['nr'] );
		}
		return $hoyest + 1;
	}

	/**
	 * Saksbehandleren ber skolesjefen om endringer i det ferdige dokumentet.
	 */
	public static function be_om_endring( $id, $instruks, $klarsprak, array $samtale = array(), $kildekontroll = false ) {
		if ( self::er_kildekontroll( $id ) ) {
			throw new Exception( __( 'En kildekontroll kan ikke endres. Start en ny kontroll med den rettede teksten.', 'virtuell-skolestab' ) );
		}
		if ( ! self::er_ferdig( $id ) ) {
			throw new Exception( __( 'Dokumentet er ikke ferdig ennå.', 'virtuell-skolestab' ) );
		}
		// En endring som har stoppet, erstattes av den nye forespørselen.
		$beholdt = array();
		foreach ( self::endringer( $id ) as $e ) {
			$nokkel = 'endring:' . (int) $e['nr'];
			if ( 'feil' === self::status( $id, $nokkel ) ) {
				SKS_Sak::nullstill_oppgave( $id, $nokkel );
				continue;
			}
			$beholdt[] = $e;
		}
		update_post_meta( $id, '_sks_endringer', $beholdt );
		if ( self::endring_pagar( $id ) ) {
			throw new Exception( __( 'Skolesjefen arbeider allerede med en endring. Vent til den er ferdig.', 'virtuell-skolestab' ) );
		}
		$instruks = trim( $instruks );
		if ( '' === $instruks ) {
			throw new Exception( __( 'Skriv hva skolesjefen skal endre.', 'virtuell-skolestab' ) );
		}
		$endringer   = self::endringer( $id );
		$nr          = self::neste_versjonsnummer( $id );
		$endringer[] = array(
			'nr'        => $nr,
			'instruks'  => $instruks,
			'klarsprak' => (bool) $klarsprak,
			'kildekontroll' => (bool) $kildekontroll,
			'tid'       => time(),
		);
		// Svar fra samtalen som saksbehandleren viser til, kopieres inn, slik at endringen
		// står seg også om spørsmålet senere fjernes fra samtalen.
		$vist = '' !== trim( implode( '', $samtale ) ) ? SKS_Samtale::for_endring( $id, $samtale ) : '';
		if ( '' !== $vist ) {
			$endringer[ count( $endringer ) - 1 ]['samtale'] = $vist;
		}
		update_post_meta( $id, '_sks_endringer', $endringer );
		return $nr;
	}

	private static function steg_endring( $id, $nr ) {
		$endring = null;
		foreach ( self::endringer( $id ) as $e ) {
			if ( (int) $e['nr'] === $nr ) {
				$endring = $e;
			}
		}
		if ( ! $endring ) {
			throw new Exception( 'Ukjent endring.' );
		}
		$forrige = max( wp_list_pluck( self::versjoner( $id ), 'nr' ) ?: array( 1 ) );

		$oppgave  = "\n\n## Oppgaven din nå: gjør endringene saksbehandleren ber om\n\n";
		$oppgave .= "Saksbehandleren har lest det ferdige dokumentet (versjon {$forrige}) og ber om disse endringene:\n\n> " . str_replace( "\n", "\n> ", $endring['instruks'] ) . "\n\n";
		if ( ! empty( $endring['samtale'] ) ) {
			$oppgave .= "Saksbehandleren viser til disse svarene fra samtalen om saken. Bruk dem som grunnlag for endringene, men bare så langt saksbehandleren ber om:\n\n" . $endring['samtale'] . "\n";
		}
		$oppgave .= "Gjør endringene, og la resten av dokumentet stå som det er. Hold på kildene, og ikke finn opp nye tall, lovhenvisninger eller sitater. Hvis en endring krever opplysninger du ikke har, eller vil gjøre saken faglig uforsvarlig eller ubalansert, gjør du det du kan og sier fra i meldingen. Følg reglene for formen på dokumentet, med mindre saksbehandleren uttrykkelig ber om noe annet.\n\n";
		$deler   = self::grunnlag( $id );
		$deler[] = array( 'text' => "\n\n## Notatene fra staben\n" . self::notater_tekst( $id ) );
		$gjeldende = self::gjeldende_tekst( $id );
		$brukbar   = ! self::ufullstendig( $gjeldende );
		$oppgave  .= self::stabsomtale_beskjed( $gjeldende );
		$oppgave  .= self::svarformat(
			array(
				'DOKUMENT'   => 'hele det endrede dokumentet i Markdown, fra tittelen til siste linje, også delene du ikke har endret',
				'BEHANDLING' => 'en kort Markdown-liste over endringene du har gjort',
				'MELDING'    => 'en kort melding til saksbehandleren om endringene, og om det er noe du ikke kunne gjøre',
			)
		);
		if ( ! $brukbar && '' !== trim( (string) SKS_Sak::les( $id, 'utkast.md' ) ) ) {
			// Den gjeldende versjonen kan ikke brukes. Da bygger skolesjefen på utkastet og kontrollørenes merknader.
			$deler[] = array( 'text' => "\n\n## Gjeldende versjon av dokumentet (versjon {$forrige})\n\nDen gjeldende versjonen er ufullstendig og kan ikke brukes. Skriv derfor hele dokumentet på nytt ut fra utkastet ditt og kontrollørenes merknader under, og gjør i tillegg endringene saksbehandleren ber om.\n\n" . self::utkast_med_merknader( $id ) );
		} else {
			$deler[] = array( 'text' => "\n\n## Gjeldende versjon av dokumentet (versjon {$forrige})\n\n" . $gjeldende );
		}
		$deler[]  = array( 'text' => $oppgave );
		list( $svar, $res )      = self::skolesjef_med_kontroll( $id, $deler, null, 'endring-' . $nr, $brukbar ? $gjeldende : '', self::dokument_tolker( $id ) );
		list( $dokument, $data ) = $res;
		SKS_Sak::skriv( $id, 'dokument.md', $dokument );
		$behandling = trim( (string) self::forste( $data, array( 'behandling', 'endringer', 'changes' ) ) );
		$melding    = trim( (string) self::forste( $data, array( 'melding', 'message' ) ) );

		$kildemelding = '';
		if ( ! empty( $endring['kildekontroll'] ) ) {
			// Dokumentet er levert før, så kontrollen stanser ikke endringen. Saksbehandleren får beskjed i meldingen.
			try {
				list( $kontroll, $k ) = self::kontroller_kilder( $id, $dokument, 'endring-' . $nr . '-kilder', $gjeldende );
				$svar                 = self::summer_bruk( $svar, $kontroll );
				list( $dokument, $k['merket'] ) = SKS_Kildekontroll::merk( SKS_Kildekontroll::fjern_merke( $dokument, $k['bekreftet'] ), $k['merk'] );
				SKS_Sak::skriv( $id, 'dokument.md', $dokument );
				$kildemelding = "\n\n" . SKS_Kildekontroll::melding( $k, 'endring' );
			} catch ( Throwable $e ) {
				$kildemelding = "\n\n**" . __( 'Kildekontrollen:', 'virtuell-skolestab' ) . '** ' . sprintf( __( 'Kildene i den nye versjonen er ikke kontrollert, fordi kontrollen stoppet (%s).', 'virtuell-skolestab' ), $e->getMessage() );
			}
		}
		if ( ! empty( $endring['klarsprak'] ) ) {
			$klar = self::steg_klarsprak( $id );
			$svar = self::summer_bruk( $svar, $klar );
		} else {
			SKS_Sak::slett_fil( $id, 'dokument-klarsprak.md' );
		}
		self::legg_til_versjon( $id, $nr, 'endring', $endring['instruks'], $behandling, self::gjeldende_tekst( $id ) );
		SKS_Sak::skriv( $id, 'melding.md', ( '' !== $melding ? $melding : sprintf( __( 'Versjon %d er klar.', 'virtuell-skolestab' ), $nr ) ) . $kildemelding . "\n" );
		self::steg_dokumenter( $id );
		return $svar;
	}


	/* ------------------------------------------------------------------ */
	/* Samtale med staben (sakstypen uten dokument)                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Stegene i et svar: skolesjefen vurderer om staben trengs, rådgiverne gir innspill
	 * (samtidig), og skolesjefen skriver svaret. Et direkte spørsmål til en rådgiver eller
	 * kontrollør er ett steg.
	 *
	 * @return array Nøklene i rekkefølge.
	 */
	public static function samtale_steg( array $e ) {
		$p = 'samtale:' . (int) $e['nr'] . ':';
		if ( 'skolesjef' !== $e['rolle'] ) {
			return array( $p . 'direkte' );
		}
		$steg = array( $p . 'vurder' );
		foreach ( (array) ( $e['innspill'] ?? array() ) as $i ) {
			$steg[] = $p . 'innspill:' . $i['rolle'];
		}
		if ( ! empty( $e['innspill'] ) ) {
			$steg[] = $p . 'svar';
		}
		return $steg;
	}

	public static function samtale_status( $id, $nokkel ) {
		return self::status( $id, $nokkel );
	}

	private static function samtale_neste( $id ) {
		foreach ( SKS_Samtale::liste( $id ) as $e ) {
			// Et steg som har stoppet, kan prøves igjen, så det regnes fortsatt som neste steg.
			if ( 'kjorer' !== $e['status'] && empty( $e['feil_nokkel'] ) ) {
				continue;
			}
			$steg  = self::samtale_steg( $e );
			$ut    = array();
			$p     = 'samtale:' . (int) $e['nr'] . ':';
			$forst = $p . 'vurder';
			if ( in_array( $forst, $steg, true ) && ! self::ferdig( $id, $forst ) ) {
				return array( $forst );
			}
			foreach ( $steg as $n ) {
				if ( false !== strpos( $n, ':innspill:' ) && ! self::ferdig( $id, $n ) ) {
					$ut[] = $n;
				}
			}
			if ( $ut ) {
				return $ut;
			}
			foreach ( $steg as $n ) {
				if ( ! self::ferdig( $id, $n ) ) {
					return array( $n );
				}
			}
		}
		return array();
	}

	/** Fellesteksten om hva en samtale er. */
	private static function samtale_ramme() {
		return "Dette er en samtale, ikke en sak. Saksbehandleren drøfter et spørsmål med skolesjefen og staben, og det skal ikke skrives noe dokument. Svar som en erfaren kollega: ærlig, konkret og faglig forankret. Si fra når du er uenig med saksbehandleren eller ser forhold saksbehandleren ikke har nevnt. Trenger du opplysninger for å svare godt, spør du saksbehandleren tilbake. Vis til kilder for tall, lovhenvisninger og sitater, og ikke finn opp noe. Er du usikker, sier du det.\n\n";
	}

	private static function samtale_grunnlag( $id, array $e ) {
		$deler   = self::grunnlag( $id );
		$tidl    = array_filter(
			SKS_Samtale::liste( $id ),
			function ( $x ) use ( $e ) {
				return (int) $x['nr'] < (int) $e['nr'];
			}
		);
		$samtale = SKS_Samtale::som_tekst( array_slice( array_values( $tidl ), -10 ), 6000 );
		if ( '' !== $samtale ) {
			$deler[] = array( 'text' => "\n\n## Samtalen så langt\n\n" . $samtale );
		}
		$deler[] = array( 'text' => "\n\n## Saksbehandlerens nye spørsmål\n\n> " . str_replace( "\n", "\n> ", $e['sporsmal'] ) . "\n" );
		return $deler;
	}

	private static function steg_samtale( $id, $nokkel ) {
		$deler = explode( ':', $nokkel, 4 );
		$nr    = (int) ( $deler[1] ?? 0 );
		$hva   = $deler[2] ?? '';
		$e     = SKS_Samtale::hent_raa( $id, $nr );
		if ( ! $e ) {
			throw new Exception( __( 'Fant ikke spørsmålet.', 'virtuell-skolestab' ) );
		}
		switch ( $hva ) {
			case 'vurder':
				return self::samtale_vurder( $id, $e );
			case 'innspill':
				return self::samtale_innspill( $id, $e, $deler[3] ?? '' );
			case 'svar':
				return self::samtale_svar( $id, $e );
			case 'direkte':
				return self::samtale_direkte( $id, $e );
		}
		throw new Exception( 'Ukjent steg.' );
	}

	private static function samtale_vurder( $id, array $e ) {
		$tillatte = SKS_Samtale::tillatte_radgivere( $id );
		$liste    = '';
		foreach ( $tillatte as $r ) {
			$rolle  = SKS_Roller::hent( $r );
			$liste .= '- ' . $r . ' (' . $rolle['navn'] . '): ' . ( $rolle['beskrivelse'] ?? '' ) . "\n";
		}
		$maks     = SKS_Samtale::MAKS_INNSPILL;
		$oppgave  = "\n\n## Oppgaven din nå: vurder om du trenger staben\n\n" . self::samtale_ramme();
		$oppgave .= "Avgjør om du kan svare godt alene, eller om du trenger innspill fra rådgivere. Spør bare når et fagfelt faktisk trengs for å svare, og høyst {$maks} rådgivere. Et enkelt spørsmål, et oppfølgingsspørsmål eller et spørsmål du allerede har grunnlag for i samtalen, svarer du på selv.\n\nRådgiverne du kan spørre:\n\n{$liste}\n";
		$oppgave .= self::svarformat(
			array(
				'STAB' => 'en JSON-liste over rådgiverne du vil spørre, med feltene «rolle» (id-en fra listen) og «sporsmal» (det du vil vite fra rådgiveren, kort og presist). Er listen tom, skriver du []',
				'SVAR' => 'svaret ditt til saksbehandleren i Markdown, bare hvis listen er tom. Ellers lar du delen stå tom, for da skriver du svaret når innspillene er kommet',
			)
		);
		$deler   = self::samtale_grunnlag( $id, $e );
		$deler[] = array( 'text' => $oppgave );
		$svar    = self::skolesjef( $id, $deler );
		self::logg_svar( $id, 'samtale-' . (int) $e['nr'] . '-vurder', $svar['tekst'] );

		$seks     = self::seksjoner( $svar['tekst'] );
		$stab     = self::tolk_json_tekst( $seks['stab'] ?? '' );
		if ( is_array( $stab ) && isset( $stab['rolle'] ) ) {
			$stab = array( $stab );
		} elseif ( is_array( $stab ) && ! self::er_liste( $stab ) ) {
			foreach ( $stab as $v ) {
				if ( is_array( $v ) && self::er_liste( $v ) ) {
					$stab = $v;
					break;
				}
			}
		}
		$innspill = array();
		foreach ( self::som_liste( $stab ) as $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$rolle    = self::finn_rolle( (string) self::forste( $s, array( 'rolle', 'role', 'id', 'radgiver', 'navn' ) ), $tillatte );
			$sporsmal = trim( (string) self::forste( $s, array( 'sporsmal', 'spørsmål', 'question', 'tekst' ) ) );
			if ( $rolle && ! isset( $innspill[ $rolle ] ) ) {
				$innspill[ $rolle ] = array(
					'rolle'    => $rolle,
					'sporsmal' => '' !== $sporsmal ? $sporsmal : $e['sporsmal'],
				);
			}
		}
		$innspill = array_values( array_slice( $innspill, 0, $maks, true ) );
		$tekst    = trim( (string) ( $seks['svar'] ?? '' ) );
		if ( ! $seks ) {
			// Svarte skolesjefen uten markørlinjer, er hele svaret svaret til saksbehandleren.
			$tekst = trim( (string) $svar['tekst'] );
		}
		if ( ! $innspill && '' === $tekst ) {
			throw new Exception( __( 'Skolesjefen svarte ikke. Prøv igjen.', 'virtuell-skolestab' ) );
		}
		$svar['tekst'] = $tekst;
		$e['bruk']     = self::summer_bruk( array( 'bruk' => $e['bruk'] ?? array() ), $svar )['bruk'];
		if ( $innspill ) {
			$e['innspill'] = $innspill;
		} else {
			$e['svar']   = trim( self::med_kilder( $svar ) );
			$e['status'] = 'ferdig';
			$e['slutt']  = time();
		}
		SKS_Samtale::lagre( $id, $e );
		return $svar;
	}

	private static function samtale_innspill( $id, array $e, $rolle ) {
		$oppdrag = '';
		foreach ( (array) ( $e['innspill'] ?? array() ) as $i ) {
			if ( $i['rolle'] === $rolle ) {
				$oppdrag = $i['sporsmal'];
			}
		}
		if ( '' === $oppdrag ) {
			throw new Exception( 'Ukjent rådgiver.' );
		}
		$deler   = self::samtale_grunnlag( $id, $e );
		$deler[] = array( 'text' => "\n\n## Skolesjefen ber deg om et innspill\n\n{$oppdrag}\n\n" . self::samtale_ramme() . 'Skriv et kort innspill fra ditt fagfelt til skolesjefen, i Markdown. Ikke skriv et fullt notat. Svar på det skolesjefen spør om, og nevn kort det viktigste ellers som saksbehandleren bør vite fra ditt fagfelt.' );
		$svar    = self::rolle( $id, $rolle, $deler, true );
		self::logg_svar( $id, 'samtale-' . (int) $e['nr'] . '-' . $rolle, $svar['tekst'] );
		if ( '' === trim( (string) $svar['tekst'] ) ) {
			throw new Exception( __( 'Innspillet var tomt. Prøv igjen.', 'virtuell-skolestab' ) );
		}
		// Rådgiverne arbeider samtidig, så hvert innspill lagres i sin egen fil. Skolesjefen
		// samler dem i oppføringen når svaret skrives.
		SKS_Sak::skriv( $id, SKS_Samtale::innspill_fil( (int) $e['nr'], $rolle ), trim( self::med_kilder( $svar ) ) );
		return $svar;
	}

	private static function samtale_svar( $id, array $e ) {
		$innspill = '';
		$bruk     = array( 'bruk' => array() );
		foreach ( (array) $e['innspill'] as $k => $i ) {
			$tekst                      = (string) SKS_Sak::les( $id, SKS_Samtale::innspill_fil( (int) $e['nr'], $i['rolle'] ) );
			$e['innspill'][ $k ]['svar'] = $tekst;
			$innspill                  .= "\n\n### Innspill fra " . SKS_Roller::navn( $i['rolle'] ) . "\n\nDu spurte: {$i['sporsmal']}\n\n" . ( '' !== $tekst ? $tekst : '[Innspillet mangler.]' ) . "\n";
			$o                          = SKS_Sak::oppgave( $id, 'samtale:' . (int) $e['nr'] . ':innspill:' . $i['rolle'] );
			$bruk                       = self::summer_bruk( $bruk, array( 'bruk' => (array) ( $o['bruk'] ?? array() ) ) );
		}
		$deler   = self::samtale_grunnlag( $id, $e );
		$deler[] = array( 'text' => "\n\n## Innspillene fra staben\n" . $innspill );
		$deler[] = array( 'text' => "\n\n## Oppgaven din nå: skriv svaret til saksbehandleren\n\n" . self::samtale_ramme() . "Skriv svaret ditt på saksbehandlerens spørsmål på grunnlag av innspillene. Det skal gå fram hva hver rådgiver mener, og hvor de er uenige. Du kan være uenig med en rådgiver, men da sier du det og begrunner det. Svar i Markdown, i løpende tekst og så kort som spørsmålet tillater. Er noe uavklart, eller bør saksbehandleren ta stilling til noe, sier du det til slutt." );
		$svar    = self::skolesjef( $id, $deler );
		self::logg_svar( $id, 'samtale-' . (int) $e['nr'] . '-svar', $svar['tekst'] );
		if ( '' === trim( (string) $svar['tekst'] ) ) {
			throw new Exception( __( 'Svaret var tomt. Prøv igjen.', 'virtuell-skolestab' ) );
		}
		SKS_Samtale::oppdater(
			$id,
			(int) $e['nr'],
			function ( $x ) use ( $svar, $e, $bruk ) {
				$x['innspill'] = $e['innspill'];
				$x['svar']     = trim( self::med_kilder( $svar ) );
				$x['status']   = 'ferdig';
				$x['slutt']    = time();
				$x['bruk']     = self::summer_bruk( self::summer_bruk( array( 'bruk' => $x['bruk'] ?? array() ), $bruk ), $svar )['bruk'];
				return $x;
			}
		);
		return $svar;
	}

	private static function samtale_direkte( $id, array $e ) {
		$rolle   = $e['rolle'];
		$deler   = self::samtale_grunnlag( $id, $e );
		$deler[] = array( 'text' => "\n\n## Oppgaven din nå: svar saksbehandleren\n\n" . self::samtale_ramme() . 'Saksbehandleren spør deg direkte. Svar fra din rolle og ditt fagfelt, i Markdown, i løpende tekst og så kort som spørsmålet tillater.' );
		$svar    = self::rolle( $id, $rolle, $deler, true );
		self::logg_svar( $id, 'samtale-' . (int) $e['nr'] . '-direkte', $svar['tekst'] );
		if ( '' === trim( (string) $svar['tekst'] ) ) {
			throw new Exception( __( 'Svaret var tomt. Prøv igjen.', 'virtuell-skolestab' ) );
		}
		SKS_Samtale::oppdater(
			$id,
			(int) $e['nr'],
			function ( $x ) use ( $svar ) {
				$x['svar']   = trim( self::med_kilder( $svar ) );
				$x['status'] = 'ferdig';
				$x['slutt']  = time();
				$x['bruk']   = self::summer_bruk( array( 'bruk' => $x['bruk'] ?? array() ), $svar )['bruk'];
				return $x;
			}
		);
		return $svar;
	}

	/* ------------------------------------------------------------------ */
	/* Spørsmål til staben                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Svarer på et spørsmål fra saksbehandleren om arbeidet som er gjort. Svaret lagres
	 * bare i samtalen (SKS_Samtale) og endrer ingenting i saken.
	 *
	 * @param array $tidligere Tidligere spørsmål og svar i samtalen.
	 */
	public static function svar_pa_sporsmal( $id, $rolle, $sporsmal, array $tidligere, $nr ) {
		$sjef      = 'skolesjef' === $rolle;
		$kontroll  = in_array( $rolle, self::alle_kontrollorer( $id ), true );
		$kilder    = SKS_Kildekontroll::ROLLE === $rolle;
		$klarsprak = 'radgiver-klarsprak' === $rolle;
		$motpart   = 'kontroll-motpartsleser' === $rolle;
		$versjoner = self::versjoner( $id );
		$versjon   = $versjoner ? (int) max( wp_list_pluck( $versjoner, 'nr' ) ) : 1;

		// Kontrollørene uten behov for kildene og klarspråkrådgiveren får ikke dokumentene.
		$deler = self::grunnlag( $id, ! ( $klarsprak || ( $kontroll && ! $motpart && ! $kilder ) ) );

		if ( $sjef ) {
			$deler[] = array( 'text' => "\n\n## Arbeidsplanen din, med kvalitetssikringen og behandlingen av innvendingene\n\n" . SKS_Sak::les( $id, 'arbeidsplan.md' ) );
			$deler[] = array( 'text' => "\n\n## Notatene fra staben\n" . self::notater_tekst( $id ) );
			foreach ( self::alle_kontrollorer( $id ) as $k ) {
				$deler[] = array( 'text' => "\n\n## Innvendinger fra " . SKS_Roller::navn( $k ) . "\n\n" . SKS_Sak::les( $id, 'notater/' . $k . '.md' ) );
			}
			if ( count( $versjoner ) > 1 ) {
				$historikk = '';
				foreach ( $versjoner as $v ) {
					if ( 'original' === $v['type'] ) {
						continue;
					}
					$historikk .= '- Versjon ' . (int) $v['nr'] . ': ' . $v['instruks'] . "\n";
				}
				$deler[] = array( 'text' => "\n\n## Endringer saksbehandleren har bedt om etter første versjon\n\n" . $historikk );
			}
		} elseif ( $kontroll ) {
			$deler[] = array( 'text' => "\n\n## Notatene staben skrev\n" . self::notater_tekst( $id ) );
			if ( ! $kilder ) {
				$deler[] = array( 'text' => "\n\n## Utkastet du leste\n\n" . SKS_Sak::les( $id, 'utkast.md' ) );
			}
			$deler[] = array( 'text' => "\n\n## Innvendingene du leverte\n\n" . SKS_Sak::les( $id, 'notater/' . $rolle . '.md' ) );
			$plan_md = (string) SKS_Sak::les( $id, 'arbeidsplan.md' );
			if ( preg_match( '/\n## Behandling av kontrollørenes innvendinger\n(.*)$/s', $plan_md, $m ) ) {
				$deler[] = array( 'text' => "\n\n## Slik behandlet skolesjefen innvendingene\n" . $m[1] );
			}
		} elseif ( $klarsprak ) {
			$deler[] = array( 'text' => "\n\n## Endringene du gjorde i språkvasken\n\n" . SKS_Sak::les( $id, 'notater/klarsprak-endringer.md' ) );
		} else {
			$oppdrag = self::oppdrag_for( $id, $rolle );
			if ( '' !== $oppdrag ) {
				$deler[] = array( 'text' => "\n\n## Oppdraget du fikk fra skolesjefen\n\n" . $oppdrag );
			}
			$deler[] = array( 'text' => "\n\n## Notatet du leverte\n\n" . SKS_Sak::les( $id, 'notater/' . $rolle . '.md' ) );
		}

		$deler[] = array( 'text' => "\n\n## Det ferdige dokumentet slik det står nå (versjon {$versjon})\n\n" . self::gjeldende_tekst( $id ) );

		$samtale = SKS_Samtale::som_tekst( array_slice( $tidligere, -8 ), 6000 );
		if ( '' !== $samtale ) {
			$deler[] = array( 'text' => "\n\n## Tidligere spørsmål og svar i samtalen om saken\n\n" . $samtale );
		}

		$oppgave  = "\n\n## Spørsmål fra saksbehandleren\n\n> " . str_replace( "\n", "\n> ", $sporsmal ) . "\n\n";
		$oppgave .= "Saksbehandleren har lest arbeidet og stiller deg et spørsmål. Det er ikke en bestilling av endringer, og ingenting i saken blir endret av svaret ditt.\n\n";
		$oppgave .= "Svar på spørsmålet fra din rolle, så kort og konkret som spørsmålet tillater. Vis til hvor i dokumentet, notatene eller sakens dokumenter svaret bygger på. Ikke skriv dokumentet eller notatet på nytt, og ikke lever en ny versjon. Hvis svaret ditt tilsier at dokumentet bør endres, sier du hva som bør endres og hvorfor, slik at saksbehandleren kan bestemme det. Er du usikker, eller har du ikke grunnlag for å svare, sier du det. Ikke finn opp tall, lovhenvisninger eller sitater.\n\n";
		if ( $sjef ) {
			$oppgave .= "Du husker ikke hva du tenkte da du skrev dokumentet. Når saksbehandleren spør hvorfor du valgte noe, bygger du svaret på det som står i arbeidsplanen, notatene og behandlingen av innvendingene. Gir du en begrunnelse i ettertid som ikke står der, sier du det.\n\n";
		} elseif ( $kilder ) {
			$oppgave .= "Du slo opp kildene i det ferdige dokumentet, og merknadene dine står over. Du kan slå opp kilder på nytt når spørsmålet krever det. Svar i vanlig tekst, uten konklusjonslinje og tabell.\n\n";
		} elseif ( $kontroll ) {
			$oppgave .= "Du leste utkastet. Det ferdige dokumentet er skolesjefens revisjon etter innvendingene fra kontrollørene, så du kan også vurdere hvordan innvendingene dine er fulgt opp.\n\n";
		} elseif ( $klarsprak ) {
			$oppgave .= "Du har gått gjennom språket i dokumentet. Svar ut fra språket og formen, ikke det faglige innholdet.\n\n";
		} else {
			$oppgave .= "Notatet ditt er det du leverte. Du kan utdype og presisere det. Mener du nå noe annet enn i notatet, sier du det tydelig.\n\n";
		}
		$oppgave .= 'Svar i Markdown. Skriv løpende tekst, og bruk lister bare for likeverdige ting som skal ramses opp.';
		$deler[]  = array( 'text' => $oppgave );

		$svar = $sjef ? self::skolesjef( $id, $deler ) : self::rolle( $id, $rolle, $deler, ! $klarsprak );
		self::logg_svar( $id, 'sporsmal-' . (int) $nr, $svar['tekst'] );
		if ( '' === trim( (string) $svar['tekst'] ) ) {
			throw new Exception( __( 'Svaret var tomt. Prøv å stille spørsmålet på nytt.', 'virtuell-skolestab' ) );
		}
		$svar['tekst'] = trim( self::med_kilder( $svar ) );
		return $svar;
	}

	/**
	 * Gjør en tidligere versjon til gjeldende versjon (som en ny versjon).
	 */
	public static function gjenopprett( $id, $fra ) {
		if ( self::endring_pagar( $id ) ) {
			throw new Exception( __( 'Vent til skolesjefen er ferdig med endringen.', 'virtuell-skolestab' ) );
		}
		$tekst = SKS_Sak::les( $id, 'versjoner/v' . (int) $fra . '.md' );
		if ( null === $tekst ) {
			throw new Exception( __( 'Fant ikke versjonen.', 'virtuell-skolestab' ) );
		}
		$nr = self::neste_versjonsnummer( $id );
		SKS_Sak::slett_fil( $id, 'dokument-klarsprak.md' );
		SKS_Sak::skriv( $id, 'dokument.md', $tekst );
		self::legg_til_versjon( $id, $nr, 'gjenopprettet', sprintf( __( 'Gjenopprettet versjon %d', 'virtuell-skolestab' ), $fra ), '', $tekst );
		SKS_Sak::skriv( $id, 'melding.md', sprintf( __( 'Versjon %1$d er en kopi av versjon %2$d.', 'virtuell-skolestab' ), $nr, $fra ) . "\n" );
		self::steg_dokumenter( $id );
		return $nr;
	}

	/**
	 * Markdown slik den lastes ned: sideskift blir skillelinjer, og fargemarkørene i
	 * risikotabellene fra eldre ROS-saker (som bare Word og blokken forstår) fjernes.
	 */
	public static function md_til_nedlasting( $md ) {
		$md = str_replace( array( "\r\n", "\r" ), "\n", (string) $md );
		$md = preg_replace( '/^[ \t]*<<<SIDESKIFT>>>[ \t]*$/m', '---', $md );
		$md = preg_replace( '/\{\{(?:lav|middels|hoy)\}\}/', '', $md );
		return rtrim( $md ) . "\n";
	}

	/**
	 * Markdown-fil for én versjon.
	 */
	public static function versjon_md( $id, $nr ) {
		$nr = (int) $nr;
		$md = SKS_Sak::les( $id, 'versjoner/v' . $nr . '.md' );
		if ( null === $md ) {
			throw new Exception( __( 'Fant ikke versjonen.', 'virtuell-skolestab' ) );
		}
		$b   = SKS_Sak::bestilling( $id );
		$fil = 'ut/' . sanitize_title( remove_accents( $b['leveranse'] ?: 'dokument' ) ) . '-versjon-' . $nr . '.md';
		SKS_Sak::skriv( $id, $fil, self::md_til_nedlasting( $md ) );
		return $fil;
	}

	/**
	 * Word-fil for én versjon, laget ved behov.
	 */
	public static function versjon_docx( $id, $nr ) {
		$nr  = (int) $nr;
		$md  = SKS_Sak::les( $id, 'versjoner/v' . $nr . '.md' );
		if ( null === $md ) {
			throw new Exception( __( 'Fant ikke versjonen.', 'virtuell-skolestab' ) );
		}
		$b   = SKS_Sak::bestilling( $id );
		$fil = 'ut/' . sanitize_title( remove_accents( $b['leveranse'] ?: 'dokument' ) ) . '-versjon-' . $nr . '.docx';
		if ( ! SKS_Sak::finnes( $id, $fil ) ) {
			SKS_Docx::lag( $md, SKS_Sak::sti( $id, $fil ), $b['tittel'] );
		}
		return $fil;
	}

	/**
	 * Lager Word-dokumentene og en ZIP-fil med alt.
	 */
	private static function steg_dokumenter( $id ) {
		$b      = SKS_Sak::bestilling( $id );
		$slug   = sanitize_title( remove_accents( $b['leveranse'] ? $b['leveranse'] : 'dokument' ) );
		$tittel = $b['tittel'];
		$filer  = array();
		if ( self::er_kildekontroll( $id ) ) {
			$md = "# " . sprintf( __( 'Kildekontroll: %s', 'virtuell-skolestab' ), $tittel ) . "\n\n" . SKS_Sak::les( $id, SKS_Kildekontroll::NOTAT );
			SKS_Docx::lag( $md, SKS_Sak::sti( $id, 'ut/kildekontroll.docx' ), $tittel );
			SKS_Sak::skriv( $id, 'ut/kildekontroll.md', self::md_til_nedlasting( $md ) );
			update_post_meta(
				$id,
				'_sks_utfiler',
				array(
					array(
						'fil'     => 'ut/kildekontroll.docx',
						'md'      => 'ut/kildekontroll.md',
						'etikett' => __( 'Rapporten fra kildekontrollen (Word)', 'virtuell-skolestab' ),
					),
				)
			);
			return array( 'bruk' => array() );
		}

		// Første gang: det ferdige dokumentet blir versjon 1.
		if ( ! self::versjoner( $id ) ) {
			self::legg_til_versjon( $id, 1, 'original', '', '', self::gjeldende_tekst( $id ) );
			$runde = self::siste_kilderunde( $id );
			if ( $runde ) {
				SKS_Sak::skriv( $id, 'melding.md', rtrim( (string) SKS_Sak::les( $id, 'melding.md' ) ) . "\n\n" . SKS_Kildekontroll::melding( $runde, self::kilder( $id )['sluppet'] ? 'sluppet' : 'sak' ) . "\n" );
			}
		}
		self::merk_stabsomtale( $id );
		$antall  = count( self::versjoner( $id ) );
		$versjon = $antall > 1 ? sprintf( __( ', versjon %d', 'virtuell-skolestab' ), max( wp_list_pluck( self::versjoner( $id ), 'nr' ) ) ) : '';

		$lag = function ( $md, $filnavn, $doktittel, $etikett ) use ( $id, &$filer ) {
			SKS_Docx::lag( $md, SKS_Sak::sti( $id, 'ut/' . $filnavn ), $doktittel );
			// Den samme teksten som Markdown-fil, til dem som vil arbeide videre med den i andre verktøy.
			$md_fil = 'ut/' . preg_replace( '/\.docx$/', '.md', $filnavn );
			SKS_Sak::skriv( $id, $md_fil, self::md_til_nedlasting( $md ) );
			$filer[] = array(
				'fil'     => 'ut/' . $filnavn,
				'md'      => $md_fil,
				'etikett' => $etikett,
			);
		};

		$lag( SKS_Sak::les( $id, 'dokument.md' ), $slug . '.docx', $tittel, sprintf( __( '%1$s%2$s (Word)', 'virtuell-skolestab' ), $b['leveranse'], $versjon ) );
		if ( SKS_Sak::finnes( $id, 'dokument-klarsprak.md' ) ) {
			$lag( SKS_Sak::les( $id, 'dokument-klarsprak.md' ), $slug . '-klarsprak.docx', $tittel, sprintf( __( '%1$s%2$s, språkvasket (Word)', 'virtuell-skolestab' ), $b['leveranse'], $versjon ) );
		} else {
			SKS_Sak::slett_fil( $id, 'ut/' . $slug . '-klarsprak.docx' );
		}

		// ROS-saker fra før versjon 1.9.0 har to ekstra Word-filer. De lages ikke lenger, men
		// skal fortsatt kunne lastes ned når saken får en ny versjon.
		$eldre = array(
			'sporsmal-til-leverandoren'     => __( 'Spørsmål til leverandøren, fra før endringene (Word)', 'virtuell-skolestab' ),
			'pastander-som-ma-kontrolleres' => __( 'Påstander som må kontrolleres, fra før endringene (Word)', 'virtuell-skolestab' ),
		);
		foreach ( $eldre as $navn => $etikett ) {
			if ( SKS_Sak::finnes( $id, 'ut/' . $navn . '.docx' ) ) {
				$filer[] = array(
					'fil'     => 'ut/' . $navn . '.docx',
					'md'      => 'ut/' . $navn . '.md',
					'etikett' => $etikett,
				);
			}
		}

		$notater = "# Notater fra staben\n\n*" . $tittel . "*\n";
		foreach ( self::plan( $id )['radgivere'] as $r ) {
			$notater .= "\n<<<SIDESKIFT>>>\n\n# " . SKS_Roller::navn( $r['rolle'] ) . "\n\n" . self::senk_overskrifter( (string) SKS_Sak::les( $id, 'notater/' . $r['rolle'] . '.md' ) );
		}
		$lag( $notater, 'radgivernotater.docx', __( 'Notater fra staben', 'virtuell-skolestab' ), __( 'Rådgivernotatene (Word)', 'virtuell-skolestab' ) );

		$kontroll = "# Kontrollørenes merknader\n\n*" . $tittel . "*\n";
		foreach ( self::alle_kontrollorer( $id ) as $k ) {
			$kontroll .= "\n<<<SIDESKIFT>>>\n\n# " . SKS_Roller::navn( $k ) . "\n\n" . self::senk_overskrifter( (string) SKS_Sak::les( $id, 'notater/' . $k . '.md' ) );
		}
		if ( SKS_Sak::finnes( $id, 'notater/klarsprak-endringer.md' ) ) {
			$kontroll .= "\n<<<SIDESKIFT>>>\n\n" . SKS_Sak::les( $id, 'notater/klarsprak-endringer.md' );
		}
		$lag( $kontroll, 'kontrollnotater.docx', __( 'Kontrollørenes merknader', 'virtuell-skolestab' ), __( 'Kontrollørenes merknader (Word)', 'virtuell-skolestab' ) );
		$lag( SKS_Sak::les( $id, 'arbeidsplan.md' ), 'arbeidsplan.docx', __( 'Arbeidsplan', 'virtuell-skolestab' ), __( 'Skolesjefens arbeidsplan (Word)', 'virtuell-skolestab' ) );

		// ZIP med alt, også Markdown-filene og alle versjonene, slik at saken kan arkiveres samlet.
		$zipnavn = 'ut/' . $slug . '-alle-dokumenter.zip';
		$zip     = new ZipArchive();
		if ( true !== $zip->open( SKS_Sak::sti( $id, $zipnavn ), ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			throw new Exception( __( 'Klarte ikke å lage ZIP-filen.', 'virtuell-skolestab' ) );
		}
		foreach ( $filer as $f ) {
			$zip->addFile( SKS_Sak::sti( $id, $f['fil'] ), ( '.docx' === substr( $f['fil'], -5 ) ? 'word/' : '' ) . basename( $f['fil'] ) );
		}
		$md_filer = array(
			'dokument.md'           => $slug . '.md',
			'dokument-klarsprak.md' => $slug . '-klarsprak.md',
			'utkast.md'             => 'utkast.md',
			'arbeidsplan.md'        => 'arbeidsplan.md',
			'melding.md'            => 'melding-fra-skolesjefen.md',
		);
		foreach ( $md_filer as $kilde => $mal ) {
			if ( SKS_Sak::finnes( $id, $kilde ) ) {
				$zip->addFile( SKS_Sak::sti( $id, $kilde ), 'markdown/' . $mal );
			}
		}
		foreach ( glob( SKS_Sak::mappe( $id ) . '/notater/*.md' ) as $notat ) {
			$zip->addFile( $notat, 'markdown/notater/' . basename( $notat ) );
		}
		foreach ( glob( SKS_Sak::mappe( $id ) . '/versjoner/*.md' ) as $v ) {
			$zip->addFile( $v, 'markdown/versjoner/' . basename( $v ) );
		}
		$zip->close();
		$filer[] = array(
			'fil'     => $zipnavn,
			'etikett' => __( 'Alle dokumentene samlet (ZIP)', 'virtuell-skolestab' ),
		);

		update_post_meta( $id, '_sks_utfiler', $filer );
		return array( 'bruk' => array() );
	}

	/* ------------------------------------------------------------------ */
	/* Tolkning av svar                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Tolker JSON uten å kaste feil. Råsvaret lagres i saksmappen (logg/) slik at det kan
	 * undersøkes hvis noe går galt.
	 */
	private static function tolk_json_trygt( $id, $steg, $tekst ) {
		self::logg_svar( $id, $steg, $tekst );
		return self::tolk_json_tekst( $tekst );
	}

	private static function logg_svar( $id, $steg, $tekst ) {
		try {
			SKS_Sak::skriv( $id, 'logg/' . $steg . '-svar.txt', (string) $tekst );
		} catch ( Throwable $e ) {
			unset( $e );
		}
	}

	private static function tolk_json_tekst( $tekst ) {
		try {
			$data = SKS_Gemini::tolk_json( (string) $tekst );
		} catch ( Throwable $e ) {
			return array();
		}
		// Noen modeller pakker svaret inn i et ekstra objekt, for eksempel {"svar": {...}}.
		while ( 1 === count( $data ) && is_array( reset( $data ) ) && ! self::er_liste( reset( $data ) ) ) {
			$data = reset( $data );
		}
		return $data;
	}

	/**
	 * Deler et svar i delene som begynner med markørlinjer som ===DOKUMENT===.
	 *
	 * Lange dokumenter skrives som vanlig Markdown under en markørlinje og ikke inne i JSON.
	 * Noen modeller gir opp når et langt dokument skal pakkes inn i et JSON-felt, og leverer
	 * bare skjelettet med «...» i feltene.
	 *
	 * @return array Navnet på delen med små bokstaver => innholdet. Tom hvis svaret ikke har markører.
	 */
	private static function seksjoner( $tekst ) {
		$tekst = str_replace( array( "\r\n", "\r" ), "\n", (string) $tekst );
		$tekst = preg_replace( '/^\s*```(?:markdown|md|text)?\s*\n(?=\s*={3})/u', '', $tekst );
		$deler = preg_split( '/^[ \t*#]*={3,}[ \t]*([A-Za-zÆØÅæøå]+)[ \t]*={3,}[ \t*]*$/mu', $tekst, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( count( $deler ) < 3 ) {
			return array();
		}
		$ut = array();
		for ( $i = 1; $i < count( $deler ); $i += 2 ) {
			$innhold = trim( $deler[ $i + 1 ] ?? '' );
			$innhold = preg_replace( '/\n```\s*$/', '', $innhold );
			$ut[ mb_strtolower( trim( $deler[ $i ] ) ) ] = trim( $innhold );
		}
		return $ut;
	}

	/**
	 * Forklaringen av svarformatet med markørlinjer.
	 *
	 * @param array $deler Navn => hva som skal stå under markørlinjen.
	 */
	private static function svarformat( array $deler ) {
		$t      = "Svar ikke med JSON. Svaret skal ha flere deler, og hver del begynner med en markørlinje som står alene på linjen.";
		$forste = true;
		foreach ( $deler as $navn => $innhold ) {
			$t     .= ( $forste ? ' Begynn svaret med linjen ' : ' Skriv deretter linjen ' ) . "==={$navn}=== og under den {$innhold}.";
			$forste = false;
		}
		return $t . " Skriv ingenting før den første markørlinjen.\n";
	}

	/**
	 * Første verdi som finnes blant nøklene (uavhengig av store og små bokstaver).
	 */
	private static function forste( $data, array $nokler ) {
		if ( ! is_array( $data ) ) {
			return null;
		}
		$smaa = array();
		foreach ( $data as $k => $v ) {
			$smaa[ mb_strtolower( (string) $k ) ] = $v;
		}
		foreach ( $nokler as $n ) {
			if ( isset( $smaa[ $n ] ) && '' !== $smaa[ $n ] ) {
				return $smaa[ $n ];
			}
		}
		return null;
	}

	private static function er_liste( $verdi ) {
		return is_array( $verdi ) && array_keys( $verdi ) === range( 0, count( $verdi ) - 1 );
	}

	/**
	 * Gjør både lister og objekter av typen {"radgiver-juss": "oppdrag"} om til en liste.
	 */
	private static function som_liste( $verdi ) {
		if ( ! is_array( $verdi ) ) {
			return array();
		}
		if ( self::er_liste( $verdi ) ) {
			return $verdi;
		}
		$ut = array();
		foreach ( $verdi as $k => $v ) {
			$ut[] = is_array( $v ) ? $v + array( 'rolle' => $k ) : array(
				'rolle'   => $k,
				'oppdrag' => (string) $v,
			);
		}
		return $ut;
	}

	/**
	 * Leser rådgiverne fra skolesjefens plan, også når feltnavn eller rollenavn avviker litt.
	 */
	private static function les_radgivere( $data, array $utredere, array $valgte ) {
		$liste = self::forste( $data, array( 'radgivere', 'rådgivere', 'radgiverne', 'rådgiverne', 'advisors', 'oppdrag', 'roller', 'stab' ) );
		if ( null === $liste && self::er_liste( $data ) ) {
			$liste = $data;
		}
		$generelt = __( 'Vurder saken ut fra ditt fagområde, og svar på de spørsmålene i bestillingen som hører til fagområdet ditt.', 'virtuell-skolestab' );
		$ut       = array();
		foreach ( self::som_liste( $liste ) as $r ) {
			if ( is_string( $r ) ) {
				$r = array( 'rolle' => $r );
			}
			if ( ! is_array( $r ) ) {
				continue;
			}
			$rolle = self::finn_rolle( (string) self::forste( $r, array( 'rolle', 'role', 'id', 'radgiver', 'rådgiver', 'navn', 'name' ) ), $utredere );
			if ( ! $rolle || isset( $ut[ $rolle ] ) || ( $valgte && ! in_array( $rolle, $valgte, true ) ) ) {
				continue;
			}
			$oppdrag      = trim( (string) self::forste( $r, array( 'oppdrag', 'oppgave', 'assignment', 'task', 'sporsmal', 'beskrivelse' ) ) );
			$ut[ $rolle ] = array(
				'rolle'       => $rolle,
				'begrunnelse' => trim( (string) self::forste( $r, array( 'begrunnelse', 'reason', 'hvorfor' ) ) ),
				'oppdrag'     => '' !== $oppdrag ? $oppdrag : $generelt,
			);
		}
		return $ut;
	}

	private static function normaliser( $tekst ) {
		$tekst = mb_strtolower( (string) $tekst );
		$tekst = strtr( $tekst, array( 'æ' => 'ae', 'ø' => 'o', 'å' => 'a', 'é' => 'e' ) );
		$tekst = preg_replace( '/[^a-z0-9]+/', ' ', $tekst );
		return trim( preg_replace( '/\s+/', ' ', $tekst ) );
	}

	/**
	 * Finner rolle-ID-en for et rollenavn som «radgiver-juss», «juss», «Juridisk rådgiver» eller «Økonomi».
	 */
	private static function finn_rolle( $tekst, array $tillatte ) {
		$t = self::normaliser( $tekst );
		if ( '' === $t ) {
			return null;
		}
		$kort = trim( preg_replace( '/^(radgiver|raadgiver|kontroll)\s*/', '', $t ) );
		foreach ( $tillatte as $id ) {
			$idn    = self::normaliser( $id );
			$idkort = trim( preg_replace( '/^(radgiver|kontroll)\s*/', '', $idn ) );
			if ( $t === $idn || $kort === $idkort || $kort === self::normaliser( SKS_Roller::navn( $id ) ) ) {
				return $id;
			}
		}
		$stammer = array(
			'radgiver-okonomi'              => array( 'okonom', 'budsjett', 'finans' ),
			'radgiver-juss'                 => array( 'juss', 'jur', 'rett', 'lov' ),
			'radgiver-skolefaglig'          => array( 'skolefag', 'pedagogisk', 'laereplan' ),
			'radgiver-spesialpedagogikk'    => array( 'spesialped', 'ppt', 'tilrettelagt' ),
			'radgiver-personvern'           => array( 'personvern', 'informasjonssikkerhet', 'gdpr' ),
			'radgiver-barnerett-skolemiljo' => array( 'barnerett', 'barns rett', 'barns beste', 'skolemiljo', 'barnekonvensjon' ),
			'radgiver-personal'             => array( 'personal', 'arbeidsrett', 'hr' ),
			'radgiver-samfunnsplan'         => array( 'samfunnsplan', 'befolkning', 'areal', 'skolebygg' ),
			'radgiver-kvalitet-data'        => array( 'kvalitet', 'resultat', 'statistikk', 'data' ),
			'radgiver-flersprakelige'       => array( 'flersprak', 'minoritet', 'sprakopplaering', 'nyankom' ),
		);
		foreach ( $stammer as $id => $ord ) {
			if ( ! in_array( $id, $tillatte, true ) ) {
				continue;
			}
			foreach ( $ord as $o ) {
				if ( preg_match( '/(^| )' . preg_quote( $o, '/' ) . '/', $kort ) ) {
					return $id;
				}
			}
		}
		return null;
	}

	private static function summer_bruk( array $a, array $b ) {
		foreach ( array( 'inn', 'ut', 'tenk', 'sok', 'bufret' ) as $k ) {
			$b['bruk'][ $k ] = (int) ( $a['bruk'][ $k ] ?? 0 ) + (int) ( $b['bruk'][ $k ] ?? 0 );
		}
		return $b;
	}

	/**
	 * Fjerner kodeblokkgjerder som modellen av og til pakker Markdown inn i.
	 */
	private static function rens_markdown( $tekst ) {
		$tekst = trim( (string) $tekst );
		if ( preg_match( '/^```(?:markdown|md)?\s*\n(.*)\n```$/s', $tekst, $m ) ) {
			$tekst = $m[1];
		}
		return trim( $tekst ) . "\n";
	}

	/**
	 * Senker alle overskrifter ett nivå, slik at notatene passer under en felles overskrift.
	 */
	private static function senk_overskrifter( $md ) {
		return preg_replace( '/^(#{1,5}) /m', '#$1 ', $md );
	}
}

class SKS_Opptatt extends Exception {}
