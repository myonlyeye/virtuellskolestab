<?php
/**
 * Samtalen om saken: saksbehandleren stiller skolesjefen, en rådgiver eller en kontrollør
 * spørsmål om arbeidet som er gjort. Svarene lagres i saken, men endrer verken dokumentet,
 * versjonene eller stegene.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Samtale {

	const MAKS_LENGDE = 3000;

	/** Sakstypen for en samtale med staben uten dokument. */
	const SAKSTYPE = 'samtale';

	/** Hvor mange rådgivere skolesjefen kan hente innspill fra i ett svar. */
	const MAKS_INNSPILL = 3;

	public static function innspill_fil( $nr, $rolle ) {
		return 'notater/samtale-' . (int) $nr . '-' . sanitize_key( $rolle ) . '.md';
	}

	/**
	 * Rådgiverne skolesjefen kan hente inn i en samtale: dem saksbehandleren valgte, ellers alle.
	 */
	public static function tillatte_radgivere( $id ) {
		$valgte = (array) ( SKS_Sak::bestilling( $id )['radgivere'] ?? array() );
		$alle   = array_keys( SKS_Roller::utredere() );
		$ut     = $valgte ? array_values( array_intersect( $valgte, $alle ) ) : $alle;
		return $ut ? $ut : $alle;
	}

	/**
	 * Status for en oppføring i en samtale med staben, ut fra stegene. Stopper et steg,
	 * har oppføringen stoppet.
	 */
	private static function med_stegstatus( $id, array $e ) {
		if ( 'kjorer' !== $e['status'] ) {
			return $e;
		}
		foreach ( SKS_Orkestrering::samtale_steg( $e ) as $n ) {
			if ( 'feil' === SKS_Orkestrering::samtale_status( $id, $n ) ) {
				$o                = SKS_Sak::oppgave( $id, $n );
				$e['status']      = 'feil';
				$e['feil']        = $o && ! empty( $o['feil'] ) ? $o['feil'] : __( 'Steget svarte ikke og ble stoppet.', 'virtuell-skolestab' );
				$e['feil_nokkel'] = $n;
				return $e;
			}
		}
		$steg = SKS_Orkestrering::samtale_steg( $e );
		$alle = true;
		foreach ( $steg as $n ) {
			$alle = $alle && 'ferdig' === SKS_Orkestrering::samtale_status( $id, $n );
		}
		if ( $alle && ( 'skolesjef' !== $e['rolle'] || ! empty( $e['innspill'] ) ) ) {
			// Alle stegene er ferdige, men svaret ble ikke lagret.
			$e['status'] = 'feil';
			$e['feil']   = __( 'Svaret ble ikke lagret. Fjern spørsmålet og still det på nytt.', 'virtuell-skolestab' );
		}
		return $e;
	}

	/**
	 * Alle spørsmål og svar i saken, i rekkefølge.
	 */
	public static function liste( $id ) {
		wp_cache_delete( $id, 'post_meta' );
		$samtale = SKS_Orkestrering::er_samtale( $id );
		$ut      = array();
		foreach ( get_post_meta( $id ) as $nokkel => $verdier ) {
			if ( 0 !== strpos( $nokkel, '_sks_s_' ) ) {
				continue;
			}
			$e = maybe_unserialize( $verdier[0] );
			if ( ! is_array( $e ) ) {
				continue;
			}
			if ( $samtale ) {
				// Hvert steg har sin egen tidsgrense.
				$e = self::med_stegstatus( $id, $e );
			} elseif ( 'kjorer' === $e['status'] && time() - (int) $e['start'] > SKS_Orkestrering::UTLOP_SEKUNDER ) {
				$e['status'] = 'feil';
				$e['feil']   = __( 'Svaret kom ikke, og spørsmålet ble stoppet.', 'virtuell-skolestab' );
			}
			$ut[] = $e;
		}
		usort(
			$ut,
			function ( $a, $b ) {
				return (int) $a['nr'] - (int) $b['nr'];
			}
		);
		return $ut;
	}

	/** Oppføringen slik den er lagret, uten status utledet fra stegene. */
	public static function hent_raa( $id, $nr ) {
		wp_cache_delete( $id, 'post_meta' );
		$e = get_post_meta( $id, '_sks_s_' . (int) $nr, true );
		return is_array( $e ) ? $e : null;
	}

	public static function hent( $id, $nr ) {
		foreach ( self::liste( $id ) as $e ) {
			if ( (int) $e['nr'] === (int) $nr ) {
				return $e;
			}
		}
		return null;
	}

	public static function lagre( $id, array $e ) {
		unset( $e['feil_nokkel'] );
		update_post_meta( $id, '_sks_s_' . (int) $e['nr'], $e );
	}

	/**
	 * Leser oppføringen på nytt fra databasen, endrer den og lagrer den.
	 */
	public static function oppdater( $id, $nr, callable $endre ) {
		wp_cache_delete( $id, 'post_meta' );
		$e = get_post_meta( $id, '_sks_s_' . (int) $nr, true );
		if ( ! is_array( $e ) ) {
			throw new Exception( __( 'Fant ikke spørsmålet.', 'virtuell-skolestab' ) );
		}
		self::lagre( $id, $endre( $e ) );
	}

	private static function neste_nr( $id ) {
		$liste  = self::liste( $id );
		$hoyest = max( (int) get_post_meta( $id, '_sks_samtale_nr', true ), $liste ? (int) max( wp_list_pluck( $liste, 'nr' ) ) : 0 );
		update_post_meta( $id, '_sks_samtale_nr', $hoyest + 1 );
		return $hoyest + 1;
	}

	public static function pagar( $id ) {
		foreach ( self::liste( $id ) as $e ) {
			if ( 'kjorer' === $e['status'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Hvem saksbehandleren kan spørre: skolesjefen, rådgiverne i arbeidsplanen,
	 * kontrollørene og klarspråkrådgiveren når de har levert noe.
	 */
	public static function roller( $id ) {
		if ( SKS_Orkestrering::er_kildekontroll( $id ) ) {
			return array();
		}
		if ( SKS_Orkestrering::er_samtale( $id ) ) {
			$ut = array(
				array(
					'rolle' => 'skolesjef',
					'navn'  => __( 'Skolesjefen', 'virtuell-skolestab' ),
					'type'  => 'skolesjef',
				),
			);
			foreach ( self::tillatte_radgivere( $id ) as $r ) {
				$ut[] = array(
					'rolle' => $r,
					'navn'  => SKS_Roller::navn( $r ),
					'type'  => 'radgiver',
				);
			}
			foreach ( array( 'kontroll-motpartsleser', 'kontroll-folkevalgt', 'kontroll-pragmatiker', SKS_Kildekontroll::ROLLE ) as $k ) {
				if ( SKS_Roller::finnes( $k ) ) {
					$ut[] = array(
						'rolle' => $k,
						'navn'  => SKS_Roller::navn( $k ),
						'type'  => 'kontroll',
					);
				}
			}
			return $ut;
		}
		$ut   = array(
			array(
				'rolle' => 'skolesjef',
				'navn'  => __( 'Skolesjefen', 'virtuell-skolestab' ),
				'type'  => 'skolesjef',
			),
		);
		$plan = SKS_Orkestrering::plan( $id );
		foreach ( (array) ( $plan['radgivere'] ?? array() ) as $r ) {
			if ( SKS_Sak::finnes( $id, 'notater/' . $r['rolle'] . '.md' ) ) {
				$ut[] = array(
					'rolle' => $r['rolle'],
					'navn'  => SKS_Roller::navn( $r['rolle'] ),
					'type'  => 'radgiver',
				);
			}
		}
		foreach ( SKS_Orkestrering::alle_kontrollorer( $id ) as $k ) {
			if ( SKS_Sak::finnes( $id, 'notater/' . $k . '.md' ) ) {
				$ut[] = array(
					'rolle' => $k,
					'navn'  => SKS_Roller::navn( $k ),
					'type'  => 'kontroll',
				);
			}
		}
		if ( SKS_Sak::finnes( $id, 'notater/klarsprak-endringer.md' ) && SKS_Roller::finnes( 'radgiver-klarsprak' ) ) {
			$ut[] = array(
				'rolle' => 'radgiver-klarsprak',
				'navn'  => SKS_Roller::navn( 'radgiver-klarsprak' ),
				'type'  => 'klarsprak',
			);
		}
		return $ut;
	}

	/**
	 * Tom tekst når saksbehandleren kan spørre nå, ellers forklaringen på hvorfor ikke.
	 */
	public static function hindring( $id ) {
		if ( SKS_Orkestrering::er_samtale( $id ) ) {
			// Ingen dokument å vente på. Bare ett spørsmål om gangen.
		} elseif ( ! SKS_Orkestrering::er_ferdig( $id ) ) {
			return __( 'Du kan stille spørsmål når dokumentet er ferdig.', 'virtuell-skolestab' );
		}
		if ( ! SKS_Orkestrering::er_samtale( $id ) && SKS_Orkestrering::endring_pagar( $id ) ) {
			return __( 'Vent til skolesjefen er ferdig med endringen.', 'virtuell-skolestab' );
		}
		if ( self::pagar( $id ) ) {
			return __( 'Vent til svaret på forrige spørsmål er kommet.', 'virtuell-skolestab' );
		}
		if ( count( self::liste( $id ) ) >= (int) apply_filters( 'sks_maks_sporsmal', 50 ) ) {
			return __( 'Saken har nådd grensen for antall spørsmål.', 'virtuell-skolestab' );
		}
		return '';
	}

	/**
	 * Stiller et spørsmål og venter på svaret. Spørsmålet lagres før modellen kalles,
	 * slik at nettleseren kan følge med hvis forbindelsen brytes.
	 */
	public static function spor( $id, $rolle, $sporsmal ) {
		$sporsmal = trim( (string) $sporsmal );
		if ( '' === $sporsmal ) {
			throw new Exception( __( 'Skriv spørsmålet ditt.', 'virtuell-skolestab' ) );
		}
		if ( ! in_array( $rolle, wp_list_pluck( self::roller( $id ), 'rolle' ), true ) ) {
			throw new Exception( __( 'Den du vil spørre, har ikke deltatt i saken.', 'virtuell-skolestab' ) );
		}

		// Spørsmål som stoppet, fjernes når et nytt stilles.
		foreach ( self::liste( $id ) as $e ) {
			if ( 'feil' === $e['status'] ) {
				self::slett( $id, $e['nr'] );
			}
		}
		$hindring = self::hindring( $id );
		if ( '' !== $hindring ) {
			throw new Exception( $hindring );
		}

		if ( SKS_Orkestrering::er_samtale( $id ) ) {
			// I en samtale med staben kjører nettleseren stegene ett for ett (se SKS_Orkestrering::neste()).
			$e = array(
				'nr'       => self::neste_nr( $id ),
				'rolle'    => $rolle,
				'sporsmal' => $sporsmal,
				'svar'     => '',
				'status'   => 'kjorer',
				'start'    => time(),
				'versjon'  => 0,
			);
			self::lagre( $id, $e );
			return $e;
		}

		$las = 'sks_las_' . $id . '_samtale';
		if ( ! add_option( $las, time(), '', false ) ) {
			if ( time() - (int) get_option( $las ) < SKS_Orkestrering::UTLOP_SEKUNDER ) {
				throw new SKS_Opptatt( __( 'Vent til svaret på forrige spørsmål er kommet.', 'virtuell-skolestab' ) );
			}
			update_option( $las, time(), false );
		}

		$tidligere = self::liste( $id );
		$nr        = self::neste_nr( $id );
		$versjoner = SKS_Orkestrering::versjoner( $id );
		$e         = array(
			'nr'       => $nr,
			'rolle'    => $rolle,
			'sporsmal' => $sporsmal,
			'svar'     => '',
			'status'   => 'kjorer',
			'start'    => time(),
			'versjon'  => $versjoner ? (int) max( wp_list_pluck( $versjoner, 'nr' ) ) : 1,
		);
		self::lagre( $id, $e );

		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}
		register_shutdown_function(
			function () use ( $id, $nr, $las ) {
				$e = get_post_meta( $id, '_sks_s_' . $nr, true );
				if ( is_array( $e ) && 'kjorer' === $e['status'] ) {
					$feil        = error_get_last();
					$e['status'] = 'feil';
					$e['feil']   = $feil ? sprintf( __( 'Spørsmålet ble avbrutt av serveren: %s', 'virtuell-skolestab' ), $feil['message'] ) : __( 'Spørsmålet ble avbrutt av serveren.', 'virtuell-skolestab' );
					$e['slutt']  = time();
					update_post_meta( $id, '_sks_s_' . $nr, $e );
				}
				delete_option( $las );
			}
		);

		try {
			$svar       = SKS_Orkestrering::svar_pa_sporsmal( $id, $rolle, $sporsmal, $tidligere, $nr );
			$e['svar']   = $svar['tekst'];
			$e['status'] = 'ferdig';
			$e['bruk']   = isset( $svar['bruk'] ) ? $svar['bruk'] : array();
			$e['modell'] = isset( $svar['modell'] ) ? $svar['modell'] : '';
		} catch ( Throwable $t ) {
			$e['status'] = 'feil';
			$e['feil']   = $t->getMessage();
		}
		$e['slutt'] = time();
		self::lagre( $id, $e );
		delete_option( $las );
		return $e;
	}

	public static function slett( $id, $nr ) {
		$e = self::hent( $id, $nr );
		if ( ! $e ) {
			throw new Exception( __( 'Fant ikke spørsmålet.', 'virtuell-skolestab' ) );
		}
		if ( 'kjorer' === $e['status'] ) {
			throw new Exception( __( 'Vent til svaret er kommet.', 'virtuell-skolestab' ) );
		}
		// Forbruket skal fortsatt telle med i saken.
		if ( ! empty( $e['bruk'] ) ) {
			$sum = SKS_Sak::oppgave( $id, 'tidligere' );
			$sum = $sum ? $sum : array(
				'status' => 'ferdig',
				'bruk'   => array(),
			);
			foreach ( (array) $e['bruk'] as $k => $v ) {
				$sum['bruk'][ $k ] = (int) ( $sum['bruk'][ $k ] ?? 0 ) + (int) $v;
			}
			SKS_Sak::sett_oppgave( $id, 'tidligere', $sum );
		}
		foreach ( SKS_Orkestrering::samtale_steg( $e ) as $n ) {
			delete_post_meta( $id, '_sks_o_' . $n );
		}
		foreach ( (array) ( $e['innspill'] ?? array() ) as $i ) {
			SKS_Sak::slett_fil( $id, self::innspill_fil( $nr, $i['rolle'] ) );
		}
		delete_post_meta( $id, '_sks_s_' . (int) $nr );
	}

	public static function rollenavn( $rolle ) {
		return 'skolesjef' === $rolle ? __( 'Skolesjefen', 'virtuell-skolestab' ) : SKS_Roller::navn( $rolle );
	}

	/**
	 * Spørsmål og svar som Markdown, til modellen og til nedlasting.
	 *
	 * @param array $liste Oppføringene som skal tas med.
	 * @param int   $maks  Største lengde på hvert svar (0 = hele).
	 */
	public static function som_tekst( array $liste, $maks = 0 ) {
		$t = '';
		foreach ( $liste as $e ) {
			if ( 'ferdig' !== $e['status'] ) {
				continue;
			}
			$svar = trim( (string) $e['svar'] );
			if ( $maks > 0 && mb_strlen( $svar ) > $maks ) {
				$svar = mb_substr( $svar, 0, $maks ) . "\n\n[Svaret er forkortet her.]";
			}
			$t .= '### ' . ( (int) $e['versjon'] > 0
				? sprintf( __( 'Spørsmål %1$d til %2$s (om versjon %3$d)', 'virtuell-skolestab' ), (int) $e['nr'], mb_strtolower( self::rollenavn( $e['rolle'] ) ), (int) $e['versjon'] )
				: sprintf( __( 'Spørsmål %1$d til %2$s', 'virtuell-skolestab' ), (int) $e['nr'], mb_strtolower( self::rollenavn( $e['rolle'] ) ) ) ) . "\n\n";
			if ( ! empty( $e['innspill'] ) ) {
				$t .= '*' . sprintf( __( 'Skolesjefen hentet innspill fra %s.', 'virtuell-skolestab' ), implode( ', ', array_map( array( 'SKS_Roller', 'navn' ), wp_list_pluck( $e['innspill'], 'rolle' ) ) ) ) . "*\n\n";
			}
			$t .= '**' . __( 'Saksbehandleren:', 'virtuell-skolestab' ) . '** ' . $e['sporsmal'] . "\n\n";
			$t .= '**' . self::rollenavn( $e['rolle'] ) . ':**' . "\n\n" . $svar . "\n\n";
		}
		return $t;
	}

	/**
	 * Svarene saksbehandleren viser til i en endringsbestilling.
	 */
	public static function for_endring( $id, array $nr ) {
		$nr    = array_map( 'intval', $nr );
		$valgt = array_filter(
			self::liste( $id ),
			function ( $e ) use ( $nr ) {
				return in_array( (int) $e['nr'], $nr, true );
			}
		);
		return self::som_tekst( array_values( $valgt ) );
	}

	/**
	 * Lager samtalen som Markdown-fil og returnerer den relative stien.
	 */
	public static function md_fil( $id ) {
		$liste = self::liste( $id );
		if ( ! $liste ) {
			throw new Exception( __( 'Samtalen er tom.', 'virtuell-skolestab' ) );
		}
		$b   = SKS_Sak::bestilling( $id );
		$samtale = SKS_Orkestrering::er_samtale( $id );
		$md      = '# ' . sprintf( $samtale ? __( 'Samtale med staben: %s', 'virtuell-skolestab' ) : __( 'Spørsmål til staben: %s', 'virtuell-skolestab' ), $b['tittel'] ) . "\n\n";
		if ( $samtale ) {
			$md .= '' !== trim( (string) $b['oppdrag'] ) ? "## Bakgrunn\n\n" . $b['oppdrag'] . "\n\n## Samtalen\n\n" : '';
		} else {
			$md .= __( 'Svarene er vurderinger av arbeidet og har ikke endret dokumentet.', 'virtuell-skolestab' ) . "\n\n";
		}
		$md .= self::som_tekst( $liste );
		if ( $samtale ) {
			// Innspillene fra rådgiverne tas med til slutt.
			$innspill = '';
			foreach ( $liste as $e ) {
				foreach ( (array) ( $e['innspill'] ?? array() ) as $i ) {
					if ( ! empty( $i['svar'] ) ) {
						$innspill .= '### ' . sprintf( __( 'Spørsmål %1$d: %2$s', 'virtuell-skolestab' ), (int) $e['nr'], SKS_Roller::navn( $i['rolle'] ) ) . "\n\n*" . $i['sporsmal'] . "*\n\n" . $i['svar'] . "\n\n";
					}
				}
			}
			if ( '' !== $innspill ) {
				$md .= '## ' . __( 'Innspillene fra staben', 'virtuell-skolestab' ) . "\n\n" . $innspill;
			}
		}
		$fil = $samtale ? 'ut/samtale-med-staben.md' : 'ut/sporsmal-til-staben.md';
		SKS_Sak::skriv( $id, $fil, rtrim( $md ) . "\n" );
		return $fil;
	}

	/**
	 * Til blokken.
	 */
	public static function for_visning( $id ) {
		$ut = array();
		foreach ( self::liste( $id ) as $e ) {
			$ut[] = array(
				'nr'        => (int) $e['nr'],
				'rolle'     => $e['rolle'],
				'rollenavn' => self::rollenavn( $e['rolle'] ),
				'sporsmal'  => $e['sporsmal'],
				'svar'      => $e['svar'],
				'status'    => $e['status'],
				'feil'      => $e['feil'] ?? null,
				'start'     => (int) $e['start'],
				'slutt'     => isset( $e['slutt'] ) ? (int) $e['slutt'] : null,
				'versjon'   => (int) $e['versjon'],
				'feil_nokkel' => $e['feil_nokkel'] ?? null,
				'innspill'  => self::innspill_for_visning( $id, $e ),
				'vurdert'   => 'skolesjef' === $e['rolle'] && SKS_Orkestrering::er_samtale( $id ) && 'ferdig' === SKS_Orkestrering::samtale_status( $id, 'samtale:' . (int) $e['nr'] . ':vurder' ),
			);
		}
		return $ut;
	}

	private static function innspill_for_visning( $id, array $e ) {
		$ut = array();
		foreach ( (array) ( $e['innspill'] ?? array() ) as $i ) {
			$nokkel = 'samtale:' . (int) $e['nr'] . ':innspill:' . $i['rolle'];
			$o      = SKS_Sak::oppgave( $id, $nokkel );
			$svar   = $i['svar'] ?? null;
			if ( null === $svar ) {
				$svar = SKS_Sak::les( $id, self::innspill_fil( (int) $e['nr'], $i['rolle'] ) );
			}
			$ut[] = array(
				'rolle'     => $i['rolle'],
				'rollenavn' => SKS_Roller::navn( $i['rolle'] ),
				'sporsmal'  => $i['sporsmal'],
				'svar'      => $svar,
				'status'    => SKS_Orkestrering::samtale_status( $id, $nokkel ),
				'start'     => $o && isset( $o['start'] ) ? (int) $o['start'] : null,
			);
		}
		return $ut;
	}

	/**
	 * Statusen for stegene i en samtale, til nettleseren (som styrer kjøringen).
	 */
	public static function oppgaver( $id ) {
		$ut = array();
		if ( ! SKS_Orkestrering::er_samtale( $id ) ) {
			return $ut;
		}
		foreach ( self::liste( $id ) as $e ) {
			if ( ! in_array( $e['status'], array( 'kjorer', 'feil' ), true ) ) {
				continue;
			}
			foreach ( SKS_Orkestrering::samtale_steg( $e ) as $n ) {
				$o        = SKS_Sak::oppgave( $id, $n );
				$ut[ $n ] = array(
					'nokkel' => $n,
					'status' => SKS_Orkestrering::samtale_status( $id, $n ),
					'start'  => $o && isset( $o['start'] ) ? (int) $o['start'] : null,
					'feil'   => $o['feil'] ?? null,
				);
			}
		}
		return $ut;
	}

	public static function fase_tekst( $id ) {
		foreach ( self::liste( $id ) as $e ) {
			if ( 'feil' === $e['status'] ) {
				return __( 'Stoppet: svaret på spørsmålet ditt', 'virtuell-skolestab' );
			}
			if ( 'kjorer' === $e['status'] ) {
				return 'skolesjef' === $e['rolle'] ? __( 'Skolesjefen svarer', 'virtuell-skolestab' ) : sprintf( __( '%s svarer', 'virtuell-skolestab' ), self::rollenavn( $e['rolle'] ) );
			}
		}
		return __( 'Samtale', 'virtuell-skolestab' );
	}

	public static function bruk( $id ) {
		$sum = array();
		foreach ( self::liste( $id ) as $e ) {
			foreach ( (array) ( $e['bruk'] ?? array() ) as $k => $v ) {
				$sum[ $k ] = (int) ( $sum[ $k ] ?? 0 ) + (int) $v;
			}
		}
		return $sum;
	}
}
