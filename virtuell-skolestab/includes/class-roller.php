<?php
/**
 * Staben: rådgivere, kontrollører og skolesjefens egne instrukser.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Roller {

	/** @var array|null */
	private static $roller = null;

	/**
	 * Alle rollene, med navn, type, beskrivelse og instruks.
	 */
	public static function alle() {
		if ( null === self::$roller ) {
			$roller = require SKS_MAPPE . 'includes/roller-data.php';
			foreach ( require SKS_MAPPE . 'includes/roller-tillegg.php' as $id => $rolle ) {
				$etter = isset( $rolle['etter'] ) ? $rolle['etter'] : null;
				unset( $rolle['etter'] );
				if ( isset( $roller[ $id ] ) || ! $etter || ! isset( $roller[ $etter ] ) ) {
					$roller[ $id ] = $rolle;
					continue;
				}
				// Sett den nye rollen inn rett etter rollen den hører sammen med.
				$ny = array();
				foreach ( $roller as $k => $r ) {
					$ny[ $k ] = $r;
					if ( $k === $etter ) {
						$ny[ $id ] = $rolle;
					}
				}
				$roller = $ny;
			}
			self::$roller = apply_filters( 'sks_roller', $roller );
		}
		return self::$roller;
	}

	public static function finnes( $id ) {
		$roller = self::alle();
		return isset( $roller[ $id ] );
	}

	public static function hent( $id ) {
		$roller = self::alle();
		return isset( $roller[ $id ] ) ? $roller[ $id ] : null;
	}

	public static function navn( $id ) {
		$rolle = self::hent( $id );
		return $rolle ? $rolle['navn'] : $id;
	}

	/**
	 * Rådgiverne skolesjefen kan gi utredningsoppdrag (ikke kontrollører og klarspråk).
	 */
	public static function utredere() {
		return array_filter(
			self::alle(),
			function ( $r ) {
				return in_array( $r['type'], array( 'kjerne', 'spesialist' ), true );
			}
		);
	}

	/**
	 * Felles regler for alle i staben (fra sak-malen i utvidelsen).
	 */
	public static function felles_regler( $malform = 'bokmål' ) {
		return "## Felles regler for alle i staben\n\n"
			. "- Skriv i saklig og lettlest forvaltningsspråk, på {$malform}.\n"
			. "- Alle faktaopplysninger skal ha kilde: dokumentene i saken, Lovdata, Udir, SSB, KOSTRA, GSI eller Skoleporten.\n"
			. "- Hold fakta, vurdering og anbefaling tydelig fra hverandre.\n"
			. "- Ikke finn opp tall, lovhenvisninger eller sitater. Hvis et tall mangler, skriv det, og si hvor det kan hentes.\n"
			. "- Ta ikke med personopplysninger om enkeltelever eller enkeltansatte.\n\n"
			. self::formregel() . "\n"
			. self::avsenderregel();
	}

	/**
	 * Regelen for formen på dokumentet som skal ut av staben. Den er skrevet som prosa med
	 * vilje, fordi modellene gjerne etterligner formen på instruksene de får.
	 */
	public static function formregel() {
		return "## Formen på dokumentet som skal ut\n\n"
			. "Saksframlegg, uttalelser, høringssvar, notater og vurderinger som skal ut av staben, skrives som sammenhengende tekst under overskriftene i malen. Vurderinger og begrunnelser skal stå i løpende prosa med tydelige overganger, slik at leseren ser hvordan argumentene henger sammen og hvordan de er veid mot hverandre. Det er ordene mellom argumentene, som fordi, men, likevel og derfor, som viser vurderingen, og de forsvinner når teksten stykkes opp i punkter.\n\n"
			. "Blir en del lang, deles den opp med informative mellomtitler som sier noe om innholdet, ikke med punktlister. Punktlister brukes bare til å ramse opp likeverdige ting, som punktene i forslaget til vedtak, vilkår, vedlegg og en kort oversikt over alternativene før de drøftes. En slik liste har helst mellom tre og ti korte punkter med samme form. I et høringssvar kan hovedsynspunktene gjerne stå som en kort liste først, men begrunnelsen under hvert tema skrives som prosa.\n\n"
			. "Notatene fra rådgiverne og merknadene fra kontrollørene er arbeidsnotater til skolesjefen og kan bruke lister der det er naturlig. Når skolesjefen skriver dokumentet, skal innholdet fra notatene skrives om til sammenhengende tekst og ikke flyttes over som lister.\n";
	}

	/**
	 * Regelen om at dokumentet ikke skal vise til den virtuelle staben. Rådgiverne finnes ikke,
	 * og leseren av et saksframlegg ville trodd at virkelige fagpersoner hadde uttalt seg.
	 */
	public static function avsenderregel() {
		return "## Vurderingene i dokumentet er kommunens egne\n\n"
			. "Staben er virtuell og finnes bare i dette arbeidet. Den som leser det ferdige dokumentet, kjenner ikke til den og vil tro at virkelige fagpersoner har uttalt seg. Dokumentet som skal ut, skal derfor aldri nevne rådgiverne, kontrollørene, staben, notatene eller innvendingene deres, verken med tittel, fagområde eller rolle. Det gjelder også i kildehenvisninger, tabeller og vedleggslister.\n\n"
			. "Skriv vurderingene som kommunens egne. Ofte er det best å gå rett på sak og si det som skal sies, med begrunnelse. Trengs det en innledning, kan du for eksempel skrive «vi ser at», «kommunen vurderer det slik at» eller «i behandlingen av saken kom det fram at». Varier, så ikke de samme vendingene går igjen i hvert avsnitt.\n\n"
			. "Du skal heller ikke erstatte rådgiverne med andre avsendere, som kommunens jurist, fagavdelingen eller et fagmiljø. Virkelige personer og instanser som har uttalt seg i sakens dokumenter, for eksempel PPT, statsforvalteren eller elevrådet, skal derimot nevnes og gjengis riktig.\n\n"
			. "Kilden til en opplysning er loven, statistikken, veilederen eller saksdokumentet den er hentet fra, ikke notatet den sto i. Bygger et tall på en utregning, viser du tallgrunnlaget og hvordan det er regnet ut. Faglig tvil og uenighet skal fortsatt komme tydelig fram, men som et spørsmål i saken: hva som er uklart, hva som taler for hver av løsningene, og hvilken betydning det har.\n\n"
			. "Regelen gjelder dokumentet som skal ut. I arbeidsplanen, notatene, merknadene, meldingene og svarene til saksbehandleren kan rådgiverne nevnes som vanlig.\n";
	}

	/**
	 * Finner setninger i et dokument som ser ut til å vise til den virtuelle staben.
	 *
	 * Søket er med vilje smalt, fordi en sak også kan handle om virkelige rådgivere, for
	 * eksempel på ungdomsskolen. Treffene brukes bare til å be om en retting og til å si fra
	 * til saksbehandleren, aldri til å stoppe saken eller endre teksten.
	 */
	public static function stabsomtale( $dokument ) {
		$radgiver = 'råd(?:giver|givar|gjevar)';
		$fagfelt  = '(?:barn(?!evern)|økonomi|juss|jus\b|skolefag|spesialpedagogikk|personvern|informasjonssikkerhet|personal|samfunnsplan|kvalitet|minoritetsspråklige|flerspråklige|fleirspråklege|klarspråk)';
		$monstre  = array(
			'\b(?:juridiske?|økonomiske?|(?:skole|skule)faglige?|(?:skole|skule)faglege?|spesialpedagogiske?|virtuelle?)\s+' . $radgiver,
			'\b' . $radgiver . '(?:en|ne|ane|e|ar)?\s+(?:for|i|innen)\s+' . $fagfelt,
			'\b(?:personvern|informasjonssikkerhets|sikkerhets|personal|klarspråk|fag|økonomi)' . $radgiver,
			'\b' . $radgiver . '(?:ne|ane)\b(?!\s+(?:ved|på|i)\b)',
			'\b' . $radgiver . 'notat',
			'\bnotat(?:et|ene|a)?\s+(?:fra|frå)\s+(?:staben|' . $radgiver . '|' . $fagfelt . ')',
			'\bmotpartsleser',
			'\bpragmatikeren\b',
			'\bkildekontrollør',
			'\bfolkevalgt\s+leser',
			'\bkontrollør(?:ene|ane)\b',
			'\b(?:skole|skule)stab(?:en)?\b',
			'\bstaben\s+(?:har|peker|peiker|mener|meiner|anbefaler|vurderer|viser)\b',
		);
		$funn     = array();
		foreach ( preg_split( '/\n+|(?<=[.!?])\s+(?=\p{Lu})/u', (string) $dokument ) as $setning ) {
			$setning = trim( preg_replace( '/^[\s>#*\-|]+/u', '', $setning ) );
			if ( '' !== $setning && preg_match( '/' . implode( '|', $monstre ) . '/iu', $setning ) ) {
				$funn[] = mb_strlen( $setning ) > 300 ? mb_substr( $setning, 0, 300 ) . ' …' : $setning;
			}
		}
		return array_values( array_unique( $funn ) );
	}

	/**
	 * Merknad om nettsøk, slik at rollene vet hva de kan kontrollere.
	 */
	public static function sokemerknad( $nettsok ) {
		if ( $nettsok ) {
			return "## Nettsøk\n\nDu har tilgang til Google-søk. Bruk det til å kontrollere gjeldende lovtekst, veiledere og statistikk, og oppgi kilden for det du finner.\n";
		}
		return "## Nettsøk\n\nDu har ikke tilgang til nettsøk i denne saken. Når du viser til lovtekst, veiledere eller statistikk som ikke står i sakens dokumenter eller i notatene fra staben, skal du markere det med «(ikke kontrollert mot kilde)», slik at saksbehandleren vet hva som må sjekkes.\n";
	}

	/**
	 * Systeminstruksen som er lik for alle i staben. Rollen og oppgaven står til slutt i
	 * meldingen, slik at begynnelsen av forespørslene er lik og kan bufres hos leverandøren.
	 */
	public static function system_felles( $malform ) {
		return "Du er en del av en virtuell skolestab i en norsk kommune: en skolesjef som leder arbeidet, fagrådgivere, kontrollører og en klarspråkrådgiver.\n\n"
			. "Først i meldingen kommer sakens dokumenter og bestillingen fra saksbehandleren. Til slutt står rollen din og oppgaven du skal løse nå. Følg rollen og oppgaven.\n\n"
			. self::felles_regler( $malform );
	}

	/**
	 * Rolleteksten som legges til slutt i meldingen for en rådgiver eller kontrollør.
	 */
	public static function rolle_tekst( $id, $nettsok ) {
		$rolle = self::hent( $id );
		if ( ! $rolle ) {
			return '';
		}
		return "\n\n# Din rolle: " . $rolle['navn'] . "\n\n" . $rolle['instruks'] . "\n\n" . self::sokemerknad( $nettsok );
	}

	/**
	 * Rolleteksten for skolesjefen.
	 */
	public static function skolesjef_tekst( $malform ) {
		return "\n\n# Din rolle: skolesjef\n\n" . preg_replace( '/^# Skolesjefen\n\n/', '', self::system_skolesjef( $malform, false ) );
	}

	/**
	 * Systeminstruks for en rådgiver eller kontrollør.
	 */
	public static function system_for_rolle( $id, $malform, $nettsok ) {
		$rolle = self::hent( $id );
		if ( ! $rolle ) {
			return '';
		}
		return $rolle['instruks'] . "\n\n" . self::felles_regler( $malform ) . "\n" . self::sokemerknad( $nettsok );
	}

	/**
	 * Skolesjefens grunninstruks, tilpasset fra skillen «skolesjef».
	 */
	public static function system_skolesjef( $malform, $nettsok ) {
		$stab = '';
		foreach ( self::alle() as $id => $r ) {
			$stab .= "- `{$id}` ({$r['navn']}): {$r['beskrivelse']}\n";
		}
		return "# Skolesjefen\n\n"
			. "Du er skolesjef i kommunen og har det faglige ansvaret for saken. Du har en fast stab av rådgivere som du gir oppdrag, og du skriver selv det endelige dokumentet.\n\n"
			. "Rådgiverne ser ikke det du ser. Alt de trenger å vite, må stå i oppdraget du gir dem. De får sakens dokumenter og bestillingen sammen med oppdraget ditt.\n\n"
			. "## Staben\n\n{$stab}\n"
			. "## Krav til saksframlegget\n\n"
			. "- Saken skal være faglig forsvarlig og balansert. Gjengi motargumentene på en rettferdig måte, og forklar hvorfor de veier mindre enn det som taler for innstillingen.\n"
			. "- Hold fakta, vurdering og anbefaling tydelig fra hverandre.\n"
			. "- Alle tall og faktaopplysninger skal kunne spores til en kilde.\n"
			. "- Ikke finn opp tall, lovhenvisninger eller sitater. Hvis noe mangler, si det.\n"
			. "- Ta ikke med personopplysninger om enkeltelever eller enkeltansatte.\n"
			. "- Skriv på {$malform}, i saklig og lettlest forvaltningsspråk.\n"
			. "- Skriv vurderingene i løpende prosa med mellomtitler, ikke i punktlister. Se reglene for formen på dokumentet som skal ut.\n\n"
			. self::sokemerknad( $nettsok );
	}

	/**
	 * Malen for saksframlegg fra utvidelsen.
	 */
	public static function saksframlegg_mal() {
		return <<<'MAL'
# [Sakstittel]

Saksbehandler: [navn]
Arkivsak: [nummer]
Utvalg: [utvalg] – møtedato [dato]
Kommunestyret – møtedato [dato]

## Forslag til vedtak

[Kort og presist vedtaksforslag. Det skal kunne forstås uten resten av saken.]

## Sammendrag

[Hva saken gjelder, hva som anbefales, og den viktigste begrunnelsen. Høyst et halvt ark.]

## Bakgrunn

[Hvorfor saken kommer opp nå, hvem som har tatt initiativ, og tidligere vedtak.]

## Saksopplysninger

[Fakta i saken, med kilder. Ingen vurderinger her.]

### Regelverk

### Økonomi

### Konsekvenser for elever og ansatte

[Tilpass underpunktene til saken. Ta bare med det som er relevant.]

## Vurdering

[Administrasjonens vurdering. Gjengi argumentene for og imot på en rettferdig måte,
og forklar hvordan de er veid mot hverandre.]

### Barns beste

[Ta med når saken berører barn direkte.]

### Alternativer

[Hvilke andre løsninger som er vurdert, og hvorfor de ikke anbefales.]

## Konklusjon

[Kort oppsummering av hvorfor administrasjonen anbefaler forslaget til vedtak.]

## Vedlegg

1. [Vedlegg]
MAL;
	}
}
