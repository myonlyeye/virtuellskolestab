<?php
/**
 * Sakstypen «ROS og DPIA av et digitalt verktøy».
 *
 * Skolesjefen skriver selve teksten i en mal med markører som [[RISIKOTABELL]], og leverer
 * risikoene, DPIA-kriteriene og listene som strukturerte data. Tabellene lages her, slik at
 * nummerering, risikotall og farger alltid blir riktige.
 *
 * Inndelingen og kriteriene bygger på kommunens eget verktøy «ROS og DPIA for skolen».
 * Standardmalen brukes når saksbehandleren ikke laster opp en egen mal.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Ros {

	const SAKSTYPE  = 'ros-dpia';
	const LEVERANSE = 'ROS og DPIA';

	/** Staben som foreslås i skjemaet. */
	const STAB = array( 'radgiver-personvern', 'radgiver-informasjonssikkerhet', 'radgiver-juss', 'radgiver-skolefaglig', 'radgiver-barnerett-skolemiljo' );

	const KONTROLLORER = array( 'kontroll-motpartsleser', 'kontroll-pragmatiker' );

	const MARKORER = array( 'KRITERIER', 'RISIKOTABELL', 'RISIKOMATRISE', 'TILTAKSPLAN', 'UAVKLART' );

	const SYSTEMTYPER = array( 'Læringsplattform', 'Digitalt læremiddel', 'Vurdering og prøver', 'Kommunikasjon skole–hjem', 'Skoleadministrativt system', 'KI-verktøy', 'Spesialpedagogikk og tilrettelegging', 'Samhandling og lagring', 'Annet' );

	public static function er_ros( $bestilling ) {
		return is_array( $bestilling ) && isset( $bestilling['sakstype'] ) && self::SAKSTYPE === $bestilling['sakstype'];
	}

	/**
	 * Kriteriene i Personvernrådets retningslinjer (WP248), som Datatilsynet bygger på.
	 */
	public static function kriterier() {
		return array(
			'evaluering'     => array( 'Evaluering eller poengsetting', 'For eksempel læringsanalyse som rangerer, kategoriserer eller forutsier elevenes prestasjoner.' ),
			'automatisk'     => array( 'Automatiserte avgjørelser med rettslig eller tilsvarende betydelig virkning', 'Systemet tar avgjørelser om eleven uten at et menneske vurderer saken.' ),
			'monitorering'   => array( 'Systematisk monitorering', 'For eksempel logging av aktivitet, skjermovervåking eller kartlegging av nettbruk.' ),
			'saerlige'       => array( 'Særlige kategorier eller opplysninger av svært personlig karakter', 'Helse, spesialundervisning, skolemiljøsaker, barnevern og lignende.' ),
			'skala'          => array( 'Behandling i stor skala', 'Mange elever, mange typer opplysninger, lang lagringstid eller stort geografisk omfang.' ),
			'sammenstilling' => array( 'Sammenstilling av datasett', 'Opplysninger fra flere kilder eller systemer kobles sammen.' ),
			'sarbare'        => array( 'Sårbare registrerte', 'Barn regnes som sårbare registrerte. Kriteriet er nesten alltid oppfylt i grunnskolen.' ),
			'innovativ'      => array( 'Innovativ bruk eller ny teknologi', 'For eksempel kunstig intelligens, biometri eller ny bruk av kjent teknologi.' ),
			'hindrer'        => array( 'Behandlingen hindrer de registrerte i å utøve en rettighet eller bruke en tjeneste', 'For eksempel at eleven ikke har noe alternativ til å bruke tjenesten.' ),
		);
	}

	public static function kategorier() {
		return array(
			'Konfidensialitet'     => 'Uautorisert tilgang til opplysninger (konfidensialitet)',
			'Integritet'           => 'Uønsket endring av opplysninger (integritet)',
			'Tilgjengelighet'      => 'Tap av opplysninger eller tilgang (tilgjengelighet)',
			'Personvernprinsipper' => 'Personvernprinsipper og rettigheter',
		);
	}

	public static function anbefalinger() {
		return array(
			'ta-i-bruk'  => 'kan tas i bruk',
			'med-tiltak' => 'kan tas i bruk når tiltakene i tiltaksplanen er gjennomført',
			'avklaring'  => 'må avklares med leverandøren før kommunen tar stilling',
			'ikke'       => 'bør ikke tas i bruk',
		);
	}

	/* ------------------------------------------------------------------ */
	/* Malen og instruksene                                                */
	/* ------------------------------------------------------------------ */

	public static function mal() {
		return <<<'MAL'
# ROS og DPIA: [navn på verktøyet]

Behandlingsansvarlig: [kommune]
Leverandør: [leverandør]
Ansvarlig for vurderingen: [navn]
Personvernombud: [navn]
Dato: [dato]

## Sammendrag og anbefaling

[Hva verktøyet er og skal brukes til, de viktigste risikoene og hva staben anbefaler. Høyst et halvt ark.]

## 1 Beskrivelse av verktøyet og behandlingen

[Formål og pedagogisk behov, hvem som bruker verktøyet og på hvilke trinn, innlogging og integrasjoner. Hvilke opplysninger som behandles og om hvem, hvor de lagres, hvem som har tilgang, og hvor lenge de lagres. Beskriv livsløpet fra innsamling til sletting.]

## 2 Leverandøren og databehandleravtalen

[Leverandørens rolle, status for databehandleravtalen, underleverandører, lagring og overføring ut av EØS, og om leverandøren bruker opplysningene til egne formål, for eksempel til å trene KI-modeller.]

## 3 Behov for DPIA

[[KRITERIER]]

[Kort begrunnelse for konklusjonen.]

## 4 Rettslig grunnlag

[Behandlingsgrunnlag etter artikkel 6, supplerende grunnlag i norsk lov og eventuelt unntak etter artikkel 9.]

## 5 Nødvendighet og forholdsmessighet

[Er verktøyet nødvendig for formålet, og finnes det alternativer som griper mindre inn i personvernet? Dataminimering, formålsbegrensning, informasjon til elever og foresatte, rettighetene til de registrerte, barnets beste og elevmedvirkning, reklame og innebygd personvern.]

## 6 Risikovurdering

[Kort om de viktigste funnene.]

[[RISIKOTABELL]]

[[RISIKOMATRISE]]

## 7 Tiltaksplan

[[TILTAKSPLAN]]

## 8 Restrisiko og anbefaling

[Samlet vurdering av restrisikoen etter tiltak, og anbefalingen.]

## 9 Involvering, personvernombudets råd og godkjenning

Involvering av de registrerte: [for eksempel elevråd, FAU og tillitsvalgte]
Personvernombudets råd: [råd og dato]
Beslutning: [godkjent, godkjent med vilkår eller ikke godkjent]
Godkjent av: [navn og rolle]
Neste revisjon: [dato]

## 10 Forutsetninger og forhold som ikke er avklart

[[UAVKLART]]
MAL;
	}

	/**
	 * Forklaringen av feltene i JSON-svaret, felles for utkast, revisjon og endringer.
	 */
	/**
	 * Forklaringen av svarformatet. Teksten skrives som Markdown under ===DOKUMENT===, og
	 * de strukturerte opplysningene som JSON under ===DATA===. Et langt dokument inne i et
	 * JSON-felt får noen modeller til å gi opp og levere bare «...».
	 *
	 * @param array $ekstra Flere deler etter DATA, navn => hva som skal stå der.
	 */
	public static function feltinstruks( array $ekstra = array() ) {
		$kriterier = '';
		foreach ( self::kriterier() as $id => $k ) {
			$kriterier .= "  - `{$id}`: {$k[0]}. {$k[1]}\n";
		}
		$anbefalinger = '';
		foreach ( self::anbefalinger() as $id => $tekst ) {
			$anbefalinger .= "`{$id}` ({$tekst}), ";
		}
		$tillegg = '';
		foreach ( $ekstra as $navn => $innhold ) {
			$tillegg .= " Skriv deretter linjen ==={$navn}=== og under den {$innhold}.";
		}
		return "Svar ikke med ren JSON. Svaret skal ha flere deler, og hver del begynner med en markørlinje som står alene på linjen. Begynn svaret med linjen ===DOKUMENT=== og skriv under den hele teksten i Markdown, fra tittelen til siste linje, men uten tabellene. Sett markørene " . implode( ', ', array_map( function ( $m ) {
				return '[[' . $m . ']]';
			}, self::MARKORER ) ) . " alene på hver sin linje der tabellene skal stå. Tabellene lages av opplysningene i DATA, så du skal ikke skrive dem selv eller gjenta innholdet deres i teksten. Skriv deretter linjen ===DATA=== og under den JSON med feltene som er forklart under." . $tillegg . " Skriv ingenting før den første markørlinjen.\n\n"
			. "Feltene i DATA:\n\n"
			. "- «risikoer»: risikoregisteret. Hver risiko er en uønsket hendelse med «kategori» (Konfidensialitet, Integritet, Tilgjengelighet eller Personvernprinsipper), «hendelse», «arsak» (årsak og sårbarhet), «konsekvens» (for elevene og de andre registrerte, eller for opplæringen når hendelsen bare rammer driften), «eksisterende» (tiltak kommunen allerede har), «s» og «k» (sannsynlighet og konsekvens før nye tiltak, fra 1 til 4), «tiltak» (nye tiltak), «ansvarlig» (en rolle, for eksempel systemeier eller rektor, ikke et navn) og «rs» og «rk» (sannsynlighet og konsekvens etter de nye tiltakene). Sannsynlighet: 1 lite sannsynlig, 2 mindre sannsynlig, 3 sannsynlig, 4 svært sannsynlig. Konsekvens: 1 ubetydelig, 2 moderat, 3 alvorlig, 4 svært alvorlig. Slå sammen like risikoer fra notatene, og ta bare med risikoer som er reelle for dette verktøyet. Et kort register med konkrete risikoer er bedre enn et langt med generelle. List risikoene etter kategori i rekkefølgen konfidensialitet, integritet, tilgjengelighet og personvernprinsipper. De nummereres R1, R2 og så videre i den rekkefølgen, og du kan bruke numrene når du viser til dem i teksten.\n"
			. "- «kriterier»: vurderingen av hvert DPIA-kriterium med «kriterium», «oppfylt» (true eller false) og en kort «begrunnelse». Kriteriene er:\n{$kriterier}"
			. '- «anbefaling»: én av ' . rtrim( $anbefalinger, ', ' ) . ".\n"
			. "- «leverandorsporsmal»: konkrete spørsmål kommunen bør sende leverandøren, skrevet slik at de kan sendes som de er. Ta med det som må avklares for at vurderingen skal holde.\n"
			. "- «uavklart»: påstander og forutsetninger i vurderingen som staben ikke har kunnet kontrollere, for eksempel opplysninger fra leverandørens nettside, det rådgiverne husker om regelverket, eller antakelser om hvordan verktøyet skal brukes. Hver har «pastand», «hvorfor» (hvorfor den ikke er kontrollert) og «avklaring» (hvordan den kan kontrolleres).\n";
	}

	/* ------------------------------------------------------------------ */
	/* Tolkning av svaret                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Første verdi som finnes blant nøklene (uavhengig av store og små bokstaver).
	 */
	private static function felt( $data, array $nokler ) {
		if ( ! is_array( $data ) ) {
			return null;
		}
		$smaa = array();
		foreach ( $data as $k => $v ) {
			$smaa[ mb_strtolower( (string) $k ) ] = $v;
		}
		foreach ( $nokler as $n ) {
			if ( array_key_exists( $n, $smaa ) ) {
				return $smaa[ $n ];
			}
		}
		return null;
	}

	private static function tekst( $v ) {
		if ( is_array( $v ) ) {
			$v = implode( ' ', array_filter( array_map( 'strval', array_filter( $v, 'is_scalar' ) ) ) );
		}
		return trim( (string) $v );
	}

	private static function skala( $v ) {
		$n = (int) round( (float) $v );
		return ( $n >= 1 && $n <= 4 ) ? $n : 0;
	}

	private static function kategori( $v ) {
		$v = mb_strtolower( self::tekst( $v ) );
		if ( 0 === strpos( $v, 'konf' ) || false !== strpos( $v, 'uautorisert' ) ) {
			return 'Konfidensialitet';
		}
		if ( 0 === strpos( $v, 'integ' ) || false !== strpos( $v, 'endring' ) ) {
			return 'Integritet';
		}
		if ( 0 === strpos( $v, 'tilgj' ) || false !== strpos( $v, 'tap av' ) ) {
			return 'Tilgjengelighet';
		}
		return 'Personvernprinsipper';
	}

	private static function liste( $v ) {
		if ( ! is_array( $v ) ) {
			return array();
		}
		return array_values( $v );
	}

	/**
	 * Gjør skolesjefens svar om til en ROS-struktur. Felt som mangler i svaret, hentes fra
	 * den forrige versjonen, slik at en endring i teksten ikke sletter risikoregisteret.
	 *
	 * @return array|null Null hvis svaret ikke har noe dokument.
	 */
	public static function normaliser( $data, $forrige = null ) {
		$forrige = is_array( $forrige ) ? $forrige : array();
		$mal     = self::tekst( self::felt( $data, array( 'dokument', 'document', 'tekst', 'text', 'mal' ) ) );
		if ( '' === $mal ) {
			return null;
		}
		$ros = array(
			'mal'                => $mal,
			'risikoer'           => array(),
			'kriterier'          => array(),
			'anbefaling'         => '',
			'leverandorsporsmal' => array(),
			'uavklart'           => array(),
		);

		foreach ( self::liste( self::felt( $data, array( 'risikoer', 'risikoregister', 'risks', 'risiko' ) ) ) as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$hendelse = self::tekst( self::felt( $r, array( 'hendelse', 'uønsket hendelse', 'event', 'tittel' ) ) );
			if ( '' === $hendelse ) {
				continue;
			}
			$ros['risikoer'][] = array(
				'kategori'     => self::kategori( self::felt( $r, array( 'kategori', 'kat', 'category' ) ) ),
				'hendelse'     => $hendelse,
				'arsak'        => self::tekst( self::felt( $r, array( 'arsak', 'årsak', 'cause' ) ) ),
				'konsekvens'   => self::tekst( self::felt( $r, array( 'konsekvens', 'consequence' ) ) ),
				'eksisterende' => self::tekst( self::felt( $r, array( 'eksisterende', 'eksisterende tiltak' ) ) ),
				's'            => self::skala( self::felt( $r, array( 's', 'sannsynlighet' ) ) ),
				'k'            => self::skala( self::felt( $r, array( 'k', 'konsekvensgrad' ) ) ),
				'tiltak'       => self::tekst( self::felt( $r, array( 'tiltak', 'nye tiltak', 'measures' ) ) ),
				'ansvarlig'    => self::tekst( self::felt( $r, array( 'ansvarlig', 'owner' ) ) ),
				'rs'           => self::skala( self::felt( $r, array( 'rs', 'restsannsynlighet' ) ) ),
				'rk'           => self::skala( self::felt( $r, array( 'rk', 'restkonsekvens' ) ) ),
			);
		}
		if ( ! $ros['risikoer'] && ! empty( $forrige['risikoer'] ) ) {
			$ros['risikoer'] = $forrige['risikoer'];
		}
		// Risikoene sorteres etter kategori, slik at nummereringen følger tabellene.
		$rekke = array_flip( array_keys( self::kategorier() ) );
		$plass = array();
		foreach ( $ros['risikoer'] as $i => $x ) {
			$plass[ $i ] = $rekke[ $x['kategori'] ] * 1000 + $i;
		}
		array_multisort( $plass, SORT_NUMERIC, $ros['risikoer'] );

		$alle = self::kriterier();
		$krit = self::felt( $data, array( 'kriterier', 'dpia-kriterier', 'criteria' ) );
		if ( is_array( $krit ) ) {
			foreach ( $krit as $nokkel => $k ) {
				if ( is_string( $k ) && isset( $alle[ $k ] ) ) {
					$ros['kriterier'][ $k ] = array(
						'oppfylt'     => true,
						'begrunnelse' => '',
					);
					continue;
				}
				if ( ! is_array( $k ) ) {
					continue;
				}
				$id = self::tekst( self::felt( $k, array( 'kriterium', 'id', 'criterion' ) ) );
				if ( '' === $id && is_string( $nokkel ) ) {
					$id = $nokkel;
				}
				if ( ! isset( $alle[ $id ] ) ) {
					continue;
				}
				$oppfylt               = self::felt( $k, array( 'oppfylt', 'fulfilled', 'ja' ) );
				$ros['kriterier'][ $id ] = array(
					'oppfylt'     => true === $oppfylt || 1 === $oppfylt || in_array( mb_strtolower( (string) $oppfylt ), array( 'true', 'ja', 'yes', '1' ), true ),
					'begrunnelse' => self::tekst( self::felt( $k, array( 'begrunnelse', 'reason' ) ) ),
				);
			}
		} elseif ( ! empty( $forrige['kriterier'] ) ) {
			$ros['kriterier'] = $forrige['kriterier'];
		}

		$anbefaling        = self::tekst( self::felt( $data, array( 'anbefaling', 'recommendation' ) ) );
		$ros['anbefaling'] = isset( self::anbefalinger()[ $anbefaling ] ) ? $anbefaling : (string) ( $forrige['anbefaling'] ?? '' );

		$sporsmal = self::felt( $data, array( 'leverandorsporsmal', 'leverandørspørsmål', 'sporsmal_til_leverandor', 'sporsmal' ) );
		if ( is_array( $sporsmal ) ) {
			foreach ( $sporsmal as $s ) {
				$s = is_array( $s ) ? self::tekst( self::felt( $s, array( 'sporsmal', 'spørsmål', 'tekst', 'question' ) ) ) : self::tekst( $s );
				if ( '' !== $s ) {
					$ros['leverandorsporsmal'][] = $s;
				}
			}
		} else {
			$ros['leverandorsporsmal'] = (array) ( $forrige['leverandorsporsmal'] ?? array() );
		}

		$uavklart = self::felt( $data, array( 'uavklart', 'uavklarte', 'ukontrollert', 'unverified' ) );
		if ( is_array( $uavklart ) ) {
			foreach ( $uavklart as $u ) {
				$u = is_array( $u ) ? $u : array( 'pastand' => $u );
				$p = self::tekst( self::felt( $u, array( 'pastand', 'påstand', 'claim', 'tekst' ) ) );
				if ( '' !== $p ) {
					$ros['uavklart'][] = array(
						'pastand'   => $p,
						'hvorfor'   => self::tekst( self::felt( $u, array( 'hvorfor', 'why' ) ) ),
						'avklaring' => self::tekst( self::felt( $u, array( 'avklaring', 'hvordan', 'how' ) ) ),
					);
				}
			}
		} else {
			$ros['uavklart'] = (array) ( $forrige['uavklart'] ?? array() );
		}
		return $ros;
	}

	/* ------------------------------------------------------------------ */
	/* Tabellene                                                           */
	/* ------------------------------------------------------------------ */

	public static function niva( $r ) {
		if ( ! $r ) {
			return '';
		}
		return $r <= 3 ? 'lav' : ( $r <= 6 ? 'middels' : 'høy' );
	}

	/** Markør for fargen i en tabellcelle. Word-filen og blokken forstår den. */
	private static function farge( $r ) {
		$n = self::niva( $r );
		return $n ? '{{' . ( 'høy' === $n ? 'hoy' : $n ) . '}}' : '';
	}

	private static function celle( $t ) {
		$t = str_replace( array( "\r\n", "\r" ), "\n", (string) $t );
		$t = str_replace( '|', '/', $t );
		return str_replace( "\n", '<br>', trim( $t ) );
	}

	private static function tabell( array $hode, array $rader ) {
		$md = '| ' . implode( ' | ', $hode ) . " |\n|" . str_repeat( '---|', count( $hode ) ) . "\n";
		foreach ( $rader as $rad ) {
			$md .= '| ' . implode( ' | ', array_map( array( __CLASS__, 'celle' ), $rad ) ) . " |\n";
		}
		return $md;
	}

	private static function risiko( array $x ) {
		return $x['s'] * $x['k'];
	}

	private static function restrisiko( array $x ) {
		return ( $x['rs'] && $x['rk'] ) ? $x['rs'] * $x['rk'] : 0;
	}

	public static function kriterier_md( array $ros ) {
		$rader  = array();
		$antall = 0;
		foreach ( self::kriterier() as $id => $k ) {
			$v       = $ros['kriterier'][ $id ] ?? array( 'oppfylt' => false, 'begrunnelse' => '' );
			$antall += $v['oppfylt'] ? 1 : 0;
			$rader[] = array( $k[0], $v['oppfylt'] ? 'Ja' : 'Nei', $v['begrunnelse'] );
		}
		$md = self::tabell( array( 'Kriterium', 'Oppfylt', 'Begrunnelse' ), $rader ) . "\n";
		if ( $antall >= 2 ) {
			$md .= "{$antall} av kriteriene er oppfylt. Da skal det som hovedregel gjennomføres en DPIA etter personvernforordningen artikkel 35.\n";
		} elseif ( 1 === $antall ) {
			$md .= "Ett av kriteriene er oppfylt. Ett kriterium kan være nok til at det trengs en DPIA når risikoen for elevene er høy.\n";
		} else {
			$md .= "Ingen av kriteriene er oppfylt. Det trengs trolig ingen DPIA, men vurderingen bør dokumenteres.\n";
		}
		$md .= "\n*Kriteriene kommer fra Personvernrådets retningslinjer (WP248), som Datatilsynet bygger på.*\n";
		return $md;
	}

	public static function risikotabell_md( array $ros ) {
		$r = $ros['risikoer'];
		if ( ! $r ) {
			return "Ingen risikoer er registrert.\n";
		}
		$md  = "Sannsynlighet (S) og konsekvens (K) er vurdert fra 1 til 4, og konsekvensen er vurdert ut fra hva hendelsen betyr for de registrerte. Risiko (R) er sannsynlighet ganget med konsekvens: 1–3 er lav, 4–6 middels og 8–16 høy. Restrisiko (RR) er risikoen etter at de nye tiltakene er gjennomført.\n";
		foreach ( self::kategorier() as $kat => $tittel ) {
			$rader = array();
			foreach ( $r as $i => $x ) {
				if ( $x['kategori'] !== $kat ) {
					continue;
				}
				$rr      = self::restrisiko( $x );
				$rader[] = array(
					'R' . ( $i + 1 ),
					'**' . $x['hendelse'] . '**' . ( '' !== $x['arsak'] ? "\n" . $x['arsak'] : '' ),
					$x['konsekvens'],
					$x['s'] ?: '',
					$x['k'] ?: '',
					self::risiko( $x ) ? self::farge( self::risiko( $x ) ) . self::risiko( $x ) : '',
					$x['tiltak'],
					$rr ? self::farge( $rr ) . $rr : '',
				);
			}
			if ( $rader ) {
				$md .= "\n### {$tittel}\n\n" . self::tabell( array( 'ID', 'Uønsket hendelse og årsak', 'Konsekvens', 'S', 'K', 'R', 'Nye tiltak', 'RR' ), $rader );
			}
		}
		$eksisterende = array();
		foreach ( $r as $i => $x ) {
			if ( '' !== $x['eksisterende'] ) {
				$eksisterende[] = array( 'R' . ( $i + 1 ), $x['eksisterende'] );
			}
		}
		if ( $eksisterende ) {
			$md .= "\n### Tiltak kommunen allerede har\n\n" . self::tabell( array( 'ID', 'Eksisterende tiltak' ), $eksisterende );
		}
		return $md;
	}

	public static function risikomatrise_md( array $ros ) {
		$md = "\n### Risikobildet før og etter tiltak\n";
		foreach ( array( false, true ) as $etter ) {
			$celler = array();
			foreach ( $ros['risikoer'] as $i => $x ) {
				$s = $etter && self::restrisiko( $x ) ? $x['rs'] : $x['s'];
				$k = $etter && self::restrisiko( $x ) ? $x['rk'] : $x['k'];
				if ( $s && $k ) {
					$celler[ $s . '-' . $k ][] = 'R' . ( $i + 1 );
				}
			}
			$s_navn = array( 4 => 'S4 Svært sannsynlig', 3 => 'S3 Sannsynlig', 2 => 'S2 Mindre sannsynlig', 1 => 'S1 Lite sannsynlig' );
			$rader  = array();
			foreach ( $s_navn as $s => $navn ) {
				$rad = array( '**' . $navn . '**' );
				for ( $k = 1; $k <= 4; $k++ ) {
					$rad[] = self::farge( $s * $k ) . implode( ' ', $celler[ $s . '-' . $k ] ?? array() );
				}
				$rader[] = $rad;
			}
			$md .= "\n**" . ( $etter ? 'Etter tiltak' : 'Før tiltak' ) . "**\n\n" . self::tabell( array( '', 'K1 Ubetydelig', 'K2 Moderat', 'K3 Alvorlig', 'K4 Svært alvorlig' ), $rader );
		}
		return $md;
	}

	public static function tiltaksplan_md( array $ros ) {
		$rader = array();
		foreach ( $ros['risikoer'] as $i => $x ) {
			if ( '' !== $x['tiltak'] ) {
				$rader[] = array( 'R' . ( $i + 1 ), $x['tiltak'], $x['ansvarlig'] ?: '[ansvarlig]', '[frist]', 'Ikke startet' );
			}
		}
		return $rader ? self::tabell( array( 'ID', 'Tiltak', 'Ansvarlig', 'Frist', 'Status' ), $rader ) : "Ingen nye tiltak er foreslått.\n";
	}

	public static function uavklart_md( array $ros ) {
		if ( ! $ros['uavklart'] ) {
			return "Staben har ikke registrert noen uavklarte forhold. Kontroller likevel tall, lovhenvisninger og opplysninger om leverandøren før vurderingen godkjennes.\n";
		}
		$rader = array();
		foreach ( $ros['uavklart'] as $u ) {
			$rader[] = array( $u['pastand'], $u['hvorfor'], $u['avklaring'] );
		}
		$md = self::tabell( array( 'Påstand eller forutsetning', 'Hvorfor den ikke er kontrollert', 'Hvordan den kan avklares' ), $rader );
		if ( $ros['leverandorsporsmal'] ) {
			$md .= "\nSpørsmålene staben foreslår å sende leverandøren, står i et eget dokument.\n";
		}
		return $md;
	}

	/**
	 * Setter tabellene inn i teksten og legger til merknaden om at dette er et utkast.
	 */
	public static function render( array $ros ) {
		$md      = str_replace( array( "\r\n", "\r" ), "\n", $ros['mal'] );
		$tabeller = array(
			'KRITERIER'     => array( 'Behov for DPIA', self::kriterier_md( $ros ) ),
			'RISIKOTABELL'  => array( 'Risikovurdering', self::risikotabell_md( $ros ) ),
			'RISIKOMATRISE' => array( 'Risikobildet', self::risikomatrise_md( $ros ) ),
			'TILTAKSPLAN'   => array( 'Tiltaksplan', self::tiltaksplan_md( $ros ) ),
			'UAVKLART'      => array( 'Forutsetninger og forhold som ikke er avklart', self::uavklart_md( $ros ) ),
		);
		$mangler = '';
		foreach ( $tabeller as $markor => $t ) {
			$monster = '/^[ \t]*\[\[' . $markor . '\]\][ \t]*$/m';
			if ( preg_match( $monster, $md ) ) {
				$md = preg_replace_callback(
					$monster,
					function () use ( $t ) {
						return "\n" . trim( $t[1] ) . "\n";
					},
					$md,
					1
				);
				$md = preg_replace( $monster, '', $md );
			} else {
				$mangler .= "\n## {$t[0]}\n\n" . trim( $t[1] ) . "\n";
			}
		}
		// Markører modellen har skrevet inne i et avsnitt, fjernes.
		$md = preg_replace( '/\[\[(?:' . implode( '|', self::MARKORER ) . ')\]\]/', '', $md );
		$md = rtrim( $md ) . "\n" . $mangler;

		$anbefaling = self::anbefalinger()[ $ros['anbefaling'] ] ?? '';
		$merknad    = "> **Utkast laget med KI-støtte.** Ansvaret for vurderingen ligger hos kommunen som behandlingsansvarlig, og personvernombudet skal gi råd før verktøyet tas i bruk. Det som står under forutsetninger og forhold som ikke er avklart, må kontrolleres."
			. ( $anbefaling ? ' Staben mener at verktøyet ' . $anbefaling . '.' : '' ) . "\n";
		// Merknaden står rett før den første underoverskriften.
		if ( preg_match( '/^## /m', $md, $m, PREG_OFFSET_CAPTURE ) ) {
			$md = substr( $md, 0, $m[0][1] ) . $merknad . "\n" . substr( $md, $m[0][1] );
		} else {
			$md = $merknad . "\n" . $md;
		}
		return preg_replace( "/\n{3,}/", "\n\n", trim( $md ) ) . "\n";
	}

	/* ------------------------------------------------------------------ */
	/* Egne dokumenter                                                     */
	/* ------------------------------------------------------------------ */

	public static function leverandorsporsmal_dok( array $ros, array $b ) {
		$verktoy = $b['verktoy'] ?: $b['tittel'];
		$md      = "# Spørsmål til leverandøren\n\n";
		$md     .= 'Gjelder: ' . $verktoy . ( ! empty( $b['leverandor'] ) ? "\nLeverandør: " . $b['leverandor'] : '' ) . ( ! empty( $b['kommune'] ) ? "\nFra: " . $b['kommune'] : '' ) . "\n\n";
		$md     .= "Kommunen vurderer personvernkonsekvensene og risikoen ved å ta i bruk {$verktoy} i skolen. For at vurderingen skal bli riktig, ber vi om svar på spørsmålene under. Vis gjerne til punktet i databehandleravtalen, personvernerklæringen eller sikkerhetsdokumentasjonen svaret bygger på.\n\n";
		if ( ! $ros['leverandorsporsmal'] ) {
			return $md . "Staben har ikke foreslått noen spørsmål.\n";
		}
		foreach ( $ros['leverandorsporsmal'] as $i => $s ) {
			$md .= ( $i + 1 ) . '. ' . str_replace( "\n", ' ', $s ) . "\n";
		}
		return $md;
	}

	public static function uavklart_dok( array $ros, array $b ) {
		$md  = "# Påstander og forutsetninger som må kontrolleres\n\n*" . ( $b['verktoy'] ?: $b['tittel'] ) . "*\n\n";
		$md .= "Listen viser det staben ikke har kunnet kontrollere. Gå gjennom den før vurderingen sendes til personvernombudet.\n\n";
		return $md . self::uavklart_md( $ros );
	}
}
