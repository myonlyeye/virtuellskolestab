<?php
/**
 * Kildekontrollen: tolker svaret fra kildekontrolløren og avgjør om dokumentet kan leveres.
 *
 * Kontrollen brukes på to måter. I en vanlig sak er den et eget steg etter revisjonen, når
 * saksbehandleren har krysset av for den. Som egen sakstype kontrollerer den en hvilken som helst
 * tekst. Stegene ligger i SKS_Orkestrering. Her ligger det som kan prøves uten en modell.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Kildekontroll {

	/** Sakstypen for en kontroll av en tekst staben ikke har skrevet. */
	const SAKSTYPE = 'kildekontroll';

	const ROLLE = 'kontroll-kilder';
	const NOTAT = 'notater/kontroll-kilder.md';

	/** Første kontroll og to nye runder etter retting. Deretter må saksbehandleren bestemme. */
	const MAKS_RUNDER = 3;

	const MERKE = '(ikke kontrollert mot kilde)';

	const STANSET   = 'stanset';
	const FORBEHOLD = 'forbehold';
	const KLAR      = 'klar';

	const DELER = array( 'Må rettes', 'Må kontrolleres av saksbehandleren', 'Alle opplysningene' );

	/**
	 * Leser konklusjonen og notatet.
	 *
	 * Modellen kan konkludere mildere enn tabellen den selv har fylt ut. Derfor strammes
	 * konklusjonen inn etter tabellen, men den lempes aldri på.
	 *
	 * @param string $tekst    Svaret fra modellen.
	 * @param bool   $nett     Hadde modellen tilgang til nettet? Uten nett kan ikke «ikke funnet» bety noe.
	 * @param bool   $avkortet Ble svaret avbrutt av lengdegrensen?
	 * @return array|null konklusjon, notat, rettes, kontrolleres – eller null uten gyldig konklusjon.
	 */
	public static function tolk( $tekst, $nett = true, $avkortet = false ) {
		$tekst = str_replace( array( "\r\n", "\r" ), "\n", (string) $tekst );
		if ( ! preg_match( '/^[ \t>#*_`-]*Konklusjon:[ \t*_`]*(Stanset|Klar med forbehold|Klar)[ \t*_`.]*$/miu', $tekst, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		$svar       = mb_strtolower( $m[1][0] );
		$konklusjon = 'stanset' === $svar ? self::STANSET : ( 'klar' === $svar ? self::KLAR : self::FORBEHOLD );
		$notat      = trim( substr( $tekst, $m[0][1] + strlen( $m[0][0] ) ) );

		$vurderinger = self::vurderinger( $notat );
		$grunner     = array();
		if ( self::STANSET !== $konklusjon && $nett && in_array( 'ikke funnet', $vurderinger, true ) ) {
			$konklusjon = self::STANSET;
			$grunner[]  = __( 'Tabellen har en kilde som ikke er funnet. Derfor er dokumentet stanset, selv om kildekontrolløren konkluderte mildere.', 'virtuell-skolestab' );
		}
		if ( self::KLAR === $konklusjon && array_diff( $vurderinger, array( 'bekreftet' ) ) ) {
			$konklusjon = self::FORBEHOLD;
			$grunner[]  = __( 'Tabellen har opplysninger som ikke er bekreftet. Derfor er konklusjonen endret fra «Klar» til «Klar med forbehold».', 'virtuell-skolestab' );
		}
		if ( $avkortet ) {
			$konklusjon = self::KLAR === $konklusjon ? self::FORBEHOLD : $konklusjon;
			$grunner[]  = __( 'Svaret ble avkortet fordi modellen nådde lengdegrensen. Kontrollen er derfor ikke fullstendig.', 'virtuell-skolestab' );
		}
		foreach ( $grunner as $g ) {
			$notat = "> {$g}\n\n" . $notat;
		}
		return array(
			'konklusjon'   => $konklusjon,
			'notat'        => $notat,
			'rettes'       => self::del( $notat, 'Må rettes' ),
			'kontrolleres' => self::del( $notat, 'Må kontrolleres av saksbehandleren' ),
		);
	}

	public static function navn( $konklusjon ) {
		$navn = array(
			self::STANSET   => 'Stanset',
			self::FORBEHOLD => 'Klar med forbehold',
			self::KLAR      => 'Klar',
		);
		return $navn[ $konklusjon ] ?? '';
	}

	/**
	 * Vurderingene i tabellen «Alle opplysningene», med små bokstaver.
	 */
	private static function vurderinger( $notat ) {
		$gyldige = array( 'bekreftet', 'avvik', 'ikke funnet', 'ikke tilgjengelig', 'mangler kilde' );
		$ut      = array();
		foreach ( explode( "\n", $notat ) as $linje ) {
			if ( 0 !== strpos( ltrim( $linje ), '|' ) ) {
				continue;
			}
			foreach ( explode( '|', $linje ) as $celle ) {
				$celle = mb_strtolower( trim( $celle, " \t*_`." ) );
				if ( in_array( $celle, $gyldige, true ) ) {
					$ut[] = $celle;
					break;
				}
			}
		}
		return $ut;
	}

	/**
	 * Teksten under én av overskriftene i notatet. Tom når det ikke står noe der.
	 */
	private static function del( $notat, $tittel ) {
		$foran = '[ \t]*(?:#{1,6}[ \t]*|[-*][ \t]+)?\*{0,2}';
		$titler = implode( '|', array_map( function ( $d ) {
			return preg_quote( $d, '/' );
		}, self::DELER ) );
		if ( ! preg_match( '/^' . $foran . preg_quote( $tittel, '/' ) . ':?\*{0,2}:?[ \t]*(.*?)(?=^' . $foran . '(?:' . $titler . ')\b|\z)/msu', $notat, $m ) ) {
			return '';
		}
		$tekst = trim( $m[1] );
		return preg_match( '/^[-*\s]*(?:ingen(?:ting)?|ikkje noko|–|-)?[.\s]*$/iu', $tekst ) ? '' : $tekst;
	}

	/**
	 * Setter merket etter hvert utdrag i dokumentet. Utdraget må stå ordrett og bare ett sted,
	 * ellers hoppes det over. Slik slipper modellen å skrive hele dokumentet på nytt.
	 *
	 * @return array array( dokument, antall merket ).
	 */
	public static function merk( $dokument, array $utdrag ) {
		$antall = 0;
		foreach ( $utdrag as $u ) {
			$u = trim( preg_replace( '/^[ \t]*(?:[-*]|\d+[.)])[ \t]+/u', '', (string) $u ), " \t«»\"" );
			if ( mb_strlen( $u ) < 4 || false !== strpos( $u, "\n" ) || 1 !== substr_count( $dokument, $u ) ) {
				continue;
			}
			$pos   = strpos( $dokument, $u );
			$start = strrpos( substr( $dokument, 0, $pos ), "\n" );
			$linje = ltrim( substr( $dokument, false === $start ? 0 : $start + 1 ) );
			$etter = substr( $dokument, $pos + strlen( $u ) );
			if ( 0 === strpos( $linje, '#' ) || preg_match( '/^[.,;:»"*_)\s]*' . preg_quote( self::MERKE, '/' ) . '/u', $etter ) ) {
				continue;
			}
			// Merket skal stå foran punktumet når utdraget er en hel setning.
			$slutt = preg_match( '/[.,;:]+$/u', $u, $m ) ? $m[0] : '';
			$uten  = '' !== $slutt ? substr( $u, 0, -strlen( $slutt ) ) : $u;
			$dokument = substr( $dokument, 0, $pos ) . $uten . ' ' . self::MERKE . $slutt . $etter;
			$antall++;
		}
		return array( $dokument, $antall );
	}

	/**
	 * Fjerner merket etter opplysninger kildekontrolløren har bekreftet. Rådgiverne kan ha satt det
	 * før kontrollen. Kan ikke stedet finnes sikkert, blir merket stående.
	 */
	public static function fjern_merke( $dokument, array $utdrag ) {
		foreach ( $utdrag as $u ) {
			$u = preg_replace( '/^[ \t]*(?:[-*]|\d+[.)])[ \t]+/u', '', (string) $u );
			$u = rtrim( trim( str_replace( self::MERKE, '', $u ), " \t«»\"" ), '.,;: ' );
			$med = $u . ' ' . self::MERKE;
			if ( mb_strlen( $u ) >= 4 && 1 === substr_count( $dokument, $med ) ) {
				$dokument = str_replace( $med, $u, $dokument );
			}
		}
		return $dokument;
	}

	/**
	 * Det saksbehandleren får vite om kontrollen i meldingen fra skolesjefen.
	 *
	 * @param array  $k    Resultatet fra tolk(), med «merket» (antall steder merket i dokumentet).
	 * @param string $hvor «sak», «sluppet» (saksbehandleren valgte å gå videre) eller «endring».
	 */
	public static function melding( array $k, $hvor = 'sak' ) {
		$t = '**' . __( 'Kildekontrollen:', 'virtuell-skolestab' ) . '** ';
		if ( self::KLAR === $k['konklusjon'] ) {
			return $t . __( 'Kildekontrolløren fant støtte i kildene for alle opplysningene den slo opp. Den er en språkmodell og kan overse feil, så ta gjerne noen stikkprøver.', 'virtuell-skolestab' );
		}
		if ( self::STANSET === $k['konklusjon'] ) {
			$t .= 'endring' === $hvor
				? __( 'Kildekontrolløren fant feil i den nye versjonen. Be om en endring til, eller rett selv, før saken sendes ut.', 'virtuell-skolestab' )
				: __( 'Kildekontrolløren stanset dokumentet, og du valgte å lage det likevel. Feilene under er ikke rettet.', 'virtuell-skolestab' );
			$t .= "\n\n" . ( '' !== $k['rettes'] ? $k['rettes'] : __( 'Se merknadene fra kildekontrolløren.', 'virtuell-skolestab' ) );
			$t .= '' !== $k['kontrolleres'] ? "\n\n" . __( 'Dette må du i tillegg kontrollere selv:', 'virtuell-skolestab' ) . "\n\n" . $k['kontrolleres'] : '';
		} else {
			$t .= __( 'Kildekontrolløren fant ingen feil, men noen opplysninger må du kontrollere selv.', 'virtuell-skolestab' );
			$t .= "\n\n" . ( '' !== $k['kontrolleres'] ? $k['kontrolleres'] : __( 'Se merknadene fra kildekontrolløren.', 'virtuell-skolestab' ) );
		}
		if ( ! empty( $k['merket'] ) ) {
			$t .= "\n\n" . sprintf( __( 'I dokumentet er %1$d av dem merket med «%2$s». Ta bort merket når du har kontrollert opplysningen.', 'virtuell-skolestab' ), (int) $k['merket'], self::MERKE );
		}
		return $t;
	}
}
