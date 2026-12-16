<?php
// Falsk Gemini-tjener for testing. Kjøres med: php -S 127.0.0.1:8090 mock-gemini.php
$logg = __DIR__ . '/mock-logg.jsonl';
$sti  = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$m    = $_SERVER['REQUEST_METHOD'];
$kropp = file_get_contents( 'php://input' );
header( 'Content-Type: application/json' );

function loggfor( $data ) {
	file_put_contents( __DIR__ . '/mock-logg.jsonl', json_encode( $data, JSON_UNESCAPED_UNICODE ) . "\n", FILE_APPEND | LOCK_EX );
}


function ros_data( $endret = false ) {
	$mal = "# ROS og DPIA: Lesesenteret Pluss\n\nBehandlingsansvarlig: Fjellbygda kommune\nLeverandør: Lesesenteret AS\nAnsvarlig for vurderingen: [navn]\nPersonvernombud: [navn]\nDato: [dato]\n\n## Sammendrag og anbefaling\n\nLesesenteret Pluss er et digitalt læremiddel for lesetrening på 5.–7. trinn. Den største risikoen er at leverandøren bruker elevdata til produktutvikling.\n\n## 1 Beskrivelse av verktøyet og behandlingen\n\nVerktøyet brukes av om lag 600 elever. Innlogging skjer med Feide.\n\n## 3 Behov for DPIA\n\n[[KRITERIER]]\n\nBarn er sårbare registrerte, og verktøyet bruker læringsanalyse.\n\n## 6 Risikovurdering\n\nDe viktigste risikoene gjelder bruk av data til egne formål og overføring til USA.\n\n[[RISIKOTABELL]]\n\n[[RISIKOMATRISE]]\n\n## 7 Tiltaksplan\n\n[[TILTAKSPLAN]]\n\n## 8 Restrisiko og anbefaling\n\n" . ( $endret ? 'Restrisikoen er lav når tiltakene er gjennomført, og verktøyet kan tas i bruk.' : 'Restrisikoen er akseptabel når tiltakene er gjennomført.' ) . "\n\n## 9 Involvering, personvernombudets råd og godkjenning\n\nInvolvering av de registrerte: [elevråd og FAU]\nPersonvernombudets råd: [råd og dato]\n";
	return array(
		'dokument' => $mal,
		'risikoer' => array(
			array( 'kategori' => 'Personvernprinsipper', 'hendelse' => 'Leverandøren bruker elevdata til produktutvikling', 'arsak' => 'Vilkårene åpner for «forbedring av tjenesten».', 'konsekvens' => 'Elevenes opplysninger brukes til formål foresatte ikke kjenner til.', 'eksisterende' => 'Databehandleravtale med kommunens mal.', 's' => 3, 'k' => 3, 'tiltak' => 'Krev at punkt 4.2 i vilkårene endres, og skru av datadeling i administrasjonspanelet.', 'ansvarlig' => 'systemeier', 'rs' => 1, 'rk' => 3 ),
			array( 'kategori' => 'konfidensialitet', 'hendelse' => 'Opplysninger kan nås fra USA', 'arsak' => 'Brukerstøtten ligger hos en underleverandør i USA.', 'konsekvens' => 'Opplysninger kan bli utlevert uten tilsvarende vern.', 's' => '3', 'k' => 3, 'tiltak' => 'Kontroller at underleverandøren er sertifisert under Data Privacy Framework.', 'ansvarlig' => 'personvernkoordinator', 'rs' => 2, 'rk' => 3 ),
			array( 'kategori' => 'Konfidensialitet', 'hendelse' => 'Elever glemmer å logge ut på delte nettbrett', 'arsak' => 'Nettbrettene deles mellom klassene.', 'konsekvens' => 'Neste elev kan se en annen elevs leselogg.', 's' => 3, 'k' => 2, 'tiltak' => 'Automatisk utlogging etter 15 minutter.', 'ansvarlig' => 'rektor', 'rs' => 2, 'rk' => 2 ),
			array( 'kategori' => 'Tilgjengelighet', 'hendelse' => 'Tjenesten er nede under kartleggingsprøver', 'arsak' => 'Ingen avtalt oppetid.', 'konsekvens' => 'Kartleggingen må flyttes, og elevene mister lesetid.', 's' => 2, 'k' => 2, 'tiltak' => 'Ha en plan for prøver på papir.', 'ansvarlig' => 'rektor', 'rs' => 2, 'rk' => 1 ),
			array( 'kategori' => 'Integritet', 'hendelse' => 'Feil i læringsanalysen gir feil nivå', 'arsak' => 'Algoritmen er ikke dokumentert.', 'konsekvens' => 'Eleven kan få for lette eller for vanskelige tekster.', 's' => 2, 'k' => 3, 'tiltak' => 'Læreren vurderer alltid nivået selv.', 'ansvarlig' => 'lærer', 'rs' => 1, 'rk' => 2 ),
			array( 'kategori' => 'Personvernprinsipper', 'hendelse' => 'Foresatte får ikke god nok informasjon', 'arsak' => 'Personvernerklæringen finnes bare på engelsk.', 'konsekvens' => 'Foresatte kan ikke bruke rettighetene sine.', 's' => 4, 'k' => 2, 'tiltak' => 'Lag et informasjonsskriv på norsk.', 'ansvarlig' => 'rektor', 'rs' => 1, 'rk' => 2 ),
		),
		'kriterier' => array(
			array( 'kriterium' => 'sarbare', 'oppfylt' => true, 'begrunnelse' => 'Elevene er barn.' ),
			array( 'kriterium' => 'evaluering', 'oppfylt' => true, 'begrunnelse' => 'Verktøyet plasserer elevene på lesenivå.' ),
			array( 'kriterium' => 'skala', 'oppfylt' => 'nei', 'begrunnelse' => 'Om lag 600 elever.' ),
		),
		'anbefaling' => $endret ? 'ta-i-bruk' : 'med-tiltak',
		'leverandorsporsmal' => array( 'Hvilke underleverandører har tilgang til elevdata, og hvor er de etablert?', 'Brukes elevdata til å trene KI-modeller eller til produktutvikling?' ),
		'uavklart' => array( array( 'pastand' => 'Leverandøren lagrer data i Irland.', 'hvorfor' => 'Står bare på nettsiden.', 'avklaring' => 'Be om bekreftelse i databehandleravtalen.' ) ),
	);
}


function til_markorformat( $tekst, $svar ) {
	$ber_dok   = false !== strpos( $tekst, '===DOKUMENT===' );
	$ber_tekst = false !== strpos( $tekst, '===TEKST===' );
	if ( ! $ber_dok && ! $ber_tekst ) {
		return $svar;
	}
	$d = json_decode( $svar, true );
	if ( ! is_array( $d ) ) {
		return $svar;
	}
	while ( 1 === count( $d ) && is_array( reset( $d ) ) ) {
		$d = reset( $d );
	}
	if ( $ber_tekst ) {
		return "===TEKST===\n" . ( $d['tekst'] ?? '' ) . "\n===ENDRINGER===\n" . ( $d['endringer'] ?? '' ) . "\n";
	}
	$ut  = "===DOKUMENT===\n" . ( $d['dokument'] ?? '' ) . "\n";
	$rest = $d;
	unset( $rest['dokument'], $rest['behandling'], $rest['melding'] );
	if ( false !== strpos( $tekst, '===DATA===' ) ) {
		$ut .= "===DATA===\n```json\n" . json_encode( $rest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) . "\n```\n";
	}
	foreach ( array( 'behandling' => 'BEHANDLING', 'melding' => 'MELDING' ) as $k => $m ) {
		if ( isset( $d[ $k ] ) ) {
			$ut .= "==={$m}===\n" . $d[ $k ] . "\n";
		}
	}
	return $ut;
}

function lag_svar( $tekst, $system, $er_klarsprak ) {
	$system = $system . "\n" . $tekst; // Rollen står nå til slutt i meldingen.
	$kilder = array();
	if ( false !== strpos( $tekst, '## Oppgaven din nå: vurder om du trenger staben' ) ) {
		file_put_contents( __DIR__ . '/siste-samtale-vurder.txt', $tekst );
		usleep( 1200000 );
		preg_match( '/## Saksbehandlerens nye spørsmål\n\n> (.*?)\n/s', $tekst, $q );
		if ( false !== stripos( $q[1] ?? '', 'enkelt' ) ) {
			return array( 'samtale-vurder', "===STAB===\n[]\n===SVAR===\nEt enkelt svar fra skolesjefen uten staben. Har du tenkt på foreldrenes syn?", array() );
		}
		preg_match_all( '/^- (radgiver-[a-z\-]+) \(/m', $tekst, $r );
		$valgt = array_slice( $r[1], 0, 2 );
		if ( in_array( 'radgiver-juss', $r[1], true ) && ! in_array( 'radgiver-juss', $valgt, true ) ) {
			$valgt[1] = 'radgiver-juss';
		}
		$liste = array_map( function ( $x ) { return array( 'rolle' => $x, 'sporsmal' => 'Hva sier ditt fagfelt om dette?' ); }, $valgt );
		return array( 'samtale-vurder', "===STAB===\n```json\n" . json_encode( $liste, JSON_UNESCAPED_UNICODE ) . "\n```\n===SVAR===\n", array() );
	}
	if ( false !== strpos( $tekst, '## Skolesjefen ber deg om et innspill' ) ) {
		$navn = preg_match_all( '/# Din rolle: ([^\n]+)/u', $system, $mm ) ? end( $mm[1] ) : 'ukjent';
		usleep( 'Juss' === $navn ? 2500000 : 1500000 );
		if ( 'Juss' === $navn && file_exists( __DIR__ . '/samtale-feil-juss' ) ) {
			return array( 'samtale-innspill', '', array() );
		}
		return array( 'samtale-innspill', "Innspill fra **{$navn}**: Dette må avklares med budsjettet for 2027 (økonomiplanen, ikke kontrollert).", array() );
	}
	if ( false !== strpos( $tekst, '## Oppgaven din nå: skriv svaret til saksbehandleren' ) ) {
		file_put_contents( __DIR__ . '/siste-samtale-svar.txt', $tekst );
		usleep( 1500000 );
		preg_match_all( '/### Innspill fra ([^\n]+)/u', $tekst, $mm );
		return array( 'samtale-svar', 'Samlet svar fra skolesjefen. ' . implode( ' og ', $mm[1] ) . " har gitt innspill, og de er enige om at budsjettet må avklares først.\n\nHvilket trinn tenker du å starte med?", array() );
	}
	if ( false !== strpos( $tekst, '## Oppgaven din nå: svar saksbehandleren' ) ) {
		$navn = preg_match_all( '/# Din rolle: ([^\n]+)/u', $system, $mm ) ? end( $mm[1] ) : 'ukjent';
		usleep( 1200000 );
		return array( 'samtale-direkte', "Direkte svar fra **{$navn}**. Samtalen så langt er med: " . ( false !== strpos( $tekst, '## Samtalen så langt' ) ? 'ja' : 'nei' ) . '.', array() );
	}
	if ( false !== strpos( $tekst, '## Spørsmål fra saksbehandleren' ) ) {
		file_put_contents( __DIR__ . '/siste-sporsmal.txt', $tekst );
		usleep( file_exists( __DIR__ . '/treg-sporsmal' ) ? 12000000 : 1500000 );
		if ( file_exists( __DIR__ . '/sporsmal-feil' ) ) {
			return array( 'sporsmal', '', array() );
		}
		$navn = preg_match_all( '/# Din rolle: ([^\n]+)/u', $system, $mm ) ? end( $mm[1] ) : 'ukjent';
		preg_match( '/## Spørsmål fra saksbehandleren\n\n> (.*?)\n\n/s', $tekst, $q );
		$ctx = array();
		foreach ( array( 'Det ferdige dokumentet slik det står nå', 'Tidligere spørsmål og svar', 'Notatet du leverte', 'Innvendingene du leverte', 'Slik behandlet skolesjefen', 'Arbeidsplanen din, med kvalitetssikringen', 'Endringene du gjorde i språkvasken', 'Du husker ikke hva du tenkte' ) as $k ) {
			if ( false !== strpos( $tekst, $k ) ) {
				$ctx[] = $k;
			}
		}
		$svar = "Svar fra **{$navn}** på «" . ( $q[1] ?? '?' ) . "».\n\nAlternativ B er valgt fordi elevtallet faller (notat fra økonomi). Jeg foreslår at vurderingen sier dette tydeligere i andre avsnitt.\n\nGrunnlag: " . implode( '; ', $ctx ) . '.';
		return array( 'sporsmal', $svar, array() );
	}
	if ( false !== strpos( $tekst, 'Oppgaven din nå: skriv utkastet til ROS og DPIA' ) ) {
		$steg = 'ros-utkast';
		usleep( 1500000 );
		$d = ros_data();
		$d['risikoer'] = array_slice( $d['risikoer'], 0, 4 );
		return array( $steg, json_encode( $d, JSON_UNESCAPED_UNICODE ), array() );
	}
	if ( false !== strpos( $tekst, 'Oppgaven din nå: rett utkastet og ferdigstill' ) && false !== strpos( $tekst, 'Utkastet ditt, slik du leverte det' ) ) {
		$steg = 'ros-revisjon';
		usleep( 1500000 );
		$d = ros_data();
		$d['behandling'] = "- Lagt til to risikoer etter innspill fra motpartsleseren.\n- Fjernet et avsnitt om ISO-sertifisering etter innspill fra pragmatikeren, fordi det er god praksis og ikke et krav.";
		$d['melding'] = "Vurderingen er klar. Personvernombudet må gi råd før verktøyet tas i bruk.";
		return array( $steg, json_encode( array( 'svar' => $d ), JSON_UNESCAPED_UNICODE ), array() );
	}
	if ( false !== strpos( $tekst, 'Gjeldende versjon av vurderingen' ) ) {
		$steg = 'ros-endring';
		usleep( 1000000 );
		$d = ros_data( true );
		unset( $d['risikoer'] ); // Tester at risikoene beholdes når modellen utelater dem.
		$d['behandling'] = '- Endret konklusjonen.';
		$d['melding'] = 'Konklusjonen er endret.';
		return array( $steg, json_encode( $d, JSON_UNESCAPED_UNICODE ), array() );
	}
	if ( false !== strpos( $tekst, 'Oppgaven din nå: fyll ut skjemaet til ROS- og DPIA-verktøyet' ) ) {
		$steg = 'ros-skjema';
		usleep( 800000 );
		return array( $steg, json_encode( array(
			'system' => array( 'kategori' => 'Digitalt læremiddel', 'art6' => 'e', 'formal' => 'Lesetrening på mellomtrinnet.', 'brukere' => array( 'Elever', 'Lærere', 'Ukjent' ), 'innlogging' => array( 'Feide' ), 'plattform' => array( 'Nettleser' ), 'registrerte' => array( 'Elever' ), 'kategorier' => array( 'Navn', 'Læringsanalyse, progresjon og bruksdata' ), 'saerlige' => array( 'Ingen' ), 'lagringssted' => 'Irland (ikke kontrollert)', 'nodvendighet' => 'Verktøyet dekker et reelt behov.', 'antall' => '600' ),
			'leverandor' => array( 'navn' => 'Lesesenteret AS', 'land' => 'Norge', 'dba' => 'signert', 'tredjeland' => 'ja', 'overforingsgrunnlag' => array( 'EU–US Data Privacy Framework' ), 'kiTrening' => 'uavklart', 'underleverandorer' => array( array( 'navn' => 'Support Inc.', 'tjeneste' => 'Brukerstøtte', 'land' => 'USA', 'grunnlag' => 'DPF' ) ), 'sjekk' => array( array( 'punkt' => 'instruks', 'svar' => 'ja', 'kommentar' => 'Punkt 3' ), array( 'punkt' => 'underlev', 'svar' => 'vetikke' ), array( 'punkt' => 'tull', 'svar' => 'ja' ) ) ),
		), JSON_UNESCAPED_UNICODE ), array() );
	}
	if ( false !== strpos( $tekst, 'Oppgaven din nå: les saken og lag arbeidsplanen' ) ) {
		$steg = 'plan';
		usleep( 1500000 );
		if ( file_exists( __DIR__ . '/tom-plan' ) ) {
			$svar = json_encode( array( 'arbeidsplan' => 'Jeg har lest saken.', 'radgivere' => array() ), JSON_UNESCAPED_UNICODE );
		} elseif ( file_exists( __DIR__ . '/darlig-plan' ) ) {
			$svar = "```json\n" . json_encode( array( 'svar' => array( 'plan' => 'Saken gjelder klage på standpunktkarakter.', 'rådgivere' => array(
				array( 'role' => 'Juridisk rådgiver', 'oppgave' => 'Vurder forskrift til opplæringslova kapittel 5.' ),
				array( 'navn' => 'Skolefag', 'oppdrag' => 'Vurder underveisvurderingen.' ),
				array( 'rolle' => 'Barns beste', 'oppdrag' => 'Elevmedvirkning.' ),
				array( 'rolle' => 'Astrologi', 'oppdrag' => 'Ugyldig.' ),
			) ) ), JSON_UNESCAPED_UNICODE ) . "\n```";
		} else $svar = json_encode( array(
			'arbeidsplan' => "Saken gjelder søknad om godkjenning av en ny privatskole i Fjellbygda. Den berører **elevtall og økonomi**, **regelverket i privatskolelova** og **skolestrukturen**.\n\nJeg forutsetter at kommunen skal gi uttalelse til Utdanningsdirektoratet.",
			'radgivere'   => array(
				array( 'rolle' => 'radgiver-okonomi', 'begrunnelse' => 'Saken avhenger av elevtall og kostnader.', 'oppdrag' => "Beregn hvordan elevtallet ved Fjellbygda skule påvirkes hvis 40 elever flytter til privatskolen.\n\n- Bruk elevtallene i notatet fra rådmannen.\n- Vis kostnaden per elev før og etter." ),
				array( 'rolle' => 'radgiver-juss', 'begrunnelse' => 'Uttalelsen må holde seg til privatskolelova.', 'oppdrag' => 'Gjør rede for hva kommunen kan legge vekt på etter privatskolelova § 2-1.' ),
				array( 'rolle' => 'radgiver-skolefaglig', 'begrunnelse' => 'Skolestrukturen blir berørt.', 'oppdrag' => 'Vurder konsekvensene for skolestrukturen og fagtilbudet.' ),
				array( 'rolle' => 'radgiver-klarsprak', 'begrunnelse' => 'Skal ikke være med.', 'oppdrag' => 'Ugyldig rolle i planen.' ),
			),
			'sporsmal'    => false !== strpos( $tekst, '«sporsmal»' ) && false === strpos( $tekst, 'Skolesjefen spurte' ) ? array( 'Hvilket utvalg skal behandle saken først?', 'Skal uttalelsen ta stilling til om skolen er ønsket, eller bare til konsekvensene?' ) : array(),
		), JSON_UNESCAPED_UNICODE );
	} elseif ( false !== strpos( $tekst, 'Oppgaven din nå: kontroller notatene' ) ) {
		$steg = 'kvalitet';
		usleep( 1000000 );
		$svar = json_encode( array(
			'vurdering'  => "Notatene er gode. Økonomens tall stemmer med rådmannens notat. Juristen bør presisere vurderingen av vesentlige negative konsekvenser.",
			'oppfolging' => array( array( 'rolle' => 'radgiver-juss', 'sporsmal' => 'Hva legger Udir vekt på når de vurderer «vesentlige negative konsekvenser»?' ) ),
		), JSON_UNESCAPED_UNICODE );
	} elseif ( false !== strpos( $tekst, 'Oppgaven din nå: skriv utkastet' ) ) {
		$steg = 'utkast';
		usleep( 2000000 );
		$svar = "```markdown\n# Uttalelse til søknad om godkjenning av Fjellbygda montessoriskole\n\nSaksbehandler: [navn]\nArkivsak: [nummer]\nUtvalg: Hovedutvalg for oppvekst – møtedato 14.01.2027\n\n## Forslag til vedtak\n\n1. Kommunestyret mener at etableringen vil få vesentlige negative konsekvenser for Fjellbygda skule.\n2. Kommunedirektøren får fullmakt til å sende uttalelsen.\n\n## Sammendrag\n\nUtkast.\n```";
	} elseif ( false !== strpos( $tekst, 'Oppgaven din nå: rett utkastet og ferdigstill' ) ) {
		if ( file_exists( __DIR__ . '/prikker' ) && false === strpos( $tekst, 'Det forrige svaret ditt kunne ikke brukes' ) ) {
			return array( 'revisjon-prikker', json_encode( array( 'dokument' => '...', 'behandling' => '- Rettet.', 'melding' => 'Klar.' ), JSON_UNESCAPED_UNICODE ), array() );
		}
		$steg = 'revisjon';
		usleep( 2000000 );
		$dok = "# Uttalelse til søknad om godkjenning av Fjellbygda montessoriskole\n\nSaksbehandler: [navn]\nArkivsak: [nummer]\nUtvalg: Hovedutvalg for oppvekst – møtedato 14.01.2027\nKommunestyret – møtedato 28.01.2027\n\n## Forslag til vedtak\n\n1. Kommunestyret mener at en etablering av Fjellbygda montessoriskole vil få **vesentlige negative konsekvenser** for Fjellbygda skule, jf. privatskolelova § 2-1 andre ledd.\n2. Kommunedirektøren får fullmakt til å sende uttalelsen til Utdanningsdirektoratet.\n\n## Sammendrag\n\nSøkeren vil starte en montessoriskole for 1.–7. trinn med inntil 60 elever. Fjellbygda skule har 118 elever (GSI 2025/26). Hvis 40 elever flytter, går kostnaden per elev opp fra 168 000 kr til 205 000 kr.\n\n## Saksopplysninger\n\n### Økonomi\n\n| Alternativ | Elever | Kostnad per elev |\n|---|---:|---:|\n| I dag | 118 | 168 000 kr |\n| Med privatskole | 78 | 205 000 kr |\n\nKilde: notat fra kommunedirektøren, 12.11.2026.\n\n### Regelverk\n\nEtter privatskolelova § 2-1 andre ledd kan departementet avslå søknaden hvis etableringen vil medføre vesentlige negative konsekvenser for vertskommunen. Se [Lovdata](https://lovdata.no/lov/2003-07-04-84/§2-1).\n\n## Vurdering\n\nArgumentene for etableringen er at foreldrene får et pedagogisk alternativ. Argumentene mot veier tyngre fordi …\n\n### Barns beste\n\n- Elevene som blir igjen, får færre medelever på trinnet.\n  - Fådelt undervisning kan bli nødvendig.\n- Elevene som velger privatskolen, får et tilbud foreldrene ønsker.\n\n### Alternativer\n\nKommunen kunne gitt en nøytral uttalelse.\n\n## Konklusjon\n\nAdministrasjonen anbefaler at kommunen uttaler seg negativt.\n\n## Vedlegg\n\n1. Søknad fra Fjellbygda montessoriskole SA\n2. Notat fra kommunedirektøren";
		$svar = json_encode( array(
			'dokument'   => $dok,
			'behandling' => "- Rettet: tallene i sammendraget stemmer nå med tabellen (motpartsleseren).\n- Ikke tatt til følge: forslaget om å ta inn et tredje alternativ, fordi det ikke er aktuelt etter loven.",
			'melding'    => "Uttalelsen er klar. **Økonomi, juss og skolefag** deltok.\n\nKontroller før saken sendes ut:\n\n- elevtallene mot GSI\n- ordlyden i privatskolelova § 2-1",
		), JSON_UNESCAPED_UNICODE );
	} elseif ( false !== strpos( $tekst, 'Oppgaven din nå: gjør endringene saksbehandleren ber om' ) ) {
		$steg = 'endring';
		usleep( 1500000 );
		preg_match( '/## Gjeldende versjon av dokumentet \(versjon \d+\)\n\n(.*?)\n\n(?:# Din rolle|## Oppgaven din nå)/s', $tekst, $mm );
		$dok = $mm[1] ?? 'mangler';
		$dok = str_replace( 'Argumentene for etableringen er at foreldrene får et pedagogisk alternativ. Argumentene mot veier tyngre fordi …', 'Foreldrene får et pedagogisk alternativ, men konsekvensene for Fjellbygda skule veier tyngre.', $dok );
		$dok = preg_replace( '/### Alternativer\n\n.*?\n\n/s', '', $dok );
		$svar = json_encode( array( 'dokument' => $dok, 'behandling' => "- Kortet ned vurderingen.\n- Fjernet avsnittet om alternativer.", 'melding' => 'Vurderingen er kortere, og alternativene er tatt ut.' ), JSON_UNESCAPED_UNICODE );
	} elseif ( $er_klarsprak ) {
		$steg = 'klarsprak';
		usleep( 1500000 );
		preg_match( '/## Teksten du skal gå gjennom\n\n(.*?)\n\n(?:# Din rolle|Svar med JSON)/s', $tekst, $mm );
		$svar = json_encode( array( 'tekst' => str_replace( 'medføre', 'føre til', $mm[1] ?? 'mangler' ), 'endringer' => "- «medføre» er byttet med «føre til»." ), JSON_UNESCAPED_UNICODE );
	} elseif ( false !== strpos( $tekst, 'Oppfølgingsspørsmål fra skolesjefen' ) ) {
		$steg = 'oppfolging';
		usleep( 1500000 );
		$svar = "Udir legger vekt på økonomiske og skolefaglige konsekvenser for kommunen (Udir-rundskriv, ikke kontrollert).";
	} elseif ( false !== strpos( $tekst, 'Utkastet du skal lese' ) ) {
		$steg = false !== strpos( $system, '# Din rolle: Pragmatikeren' ) ? 'kontroll-pragmatiker' : ( false !== strpos( $system, '# Din rolle: Motpartsleser' ) ? 'kontroll-motpart' : 'kontroll-folkevalgt' );
		usleep( 2500000 );
		$svar = 'kontroll-pragmatiker' === $steg ? "- **Kan strykes:** Avsnittet om ISO-sertifisering er god praksis, ikke et krav.\n- **Kan forenkles:** Tiltaket om logging kan slås sammen med tilgangsstyringen.\n- **Godt nok:** Beskrivelsen av behandlingen.\n\nDet viktigste er å korte ned risikoregisteret." : "## Må rettes\n\n1. Tallene i sammendraget stemmer ikke med tabellen.\n\n## Bør rettes\n\n- Forkortelsen GSI er ikke forklart.";
	} else {
		$steg = 'radgiver';
		usleep( file_exists( __DIR__ . '/treg' ) ? ( false !== strpos( $system, '# Din rolle: Juss' ) ? 2000000 : 25000000 ) : 3000000 );
		$navn = preg_match( '/# Din rolle: ([^\n]+)/u', $system, $mm ) ? $mm[1] : 'ukjent';
		$svar = "# Notat\n\n**Sammendrag:** Dette er notatet fra {$navn}.\n\nKostnaden per elev øker fra 168 000 kr til 205 000 kr (notat fra kommunedirektøren).";
		if ( file_exists( __DIR__ . '/langt-notat' ) ) {
			for ( $n = 1; $n <= 40; $n++ ) {
				$svar .= "\n\n## Avsnitt {$n}\n\nDette er avsnitt {$n} i notatet, med nok tekst til at feltet må rulles for å lese alt sammen.";
			}
		}
		$kilder = array(
			array( 'web' => array( 'uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/abc', 'title' => 'lovdata.no' ) ),
			array( 'web' => array( 'uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/def', 'title' => 'udir.no' ) ),
		);
	}

	return array( $steg, $svar, $kilder );
}

// OpenAI (Responses API og Files API) for AI Engine.
if ( 0 === strpos( $sti, '/anthropic/v1/' ) ) {
	require __DIR__ . '/mock-anthropic.php';
	return;
}
if ( 0 === strpos( $sti, '/openai/v1/' ) ) {
	require __DIR__ . '/mock-openai.php';
	return;
}

if ( empty( $_SERVER['HTTP_X_GOOG_API_KEY'] ) && false === strpos( $sti, '/upload-bytes/' ) ) {
	http_response_code( 403 );
	echo json_encode( array( 'error' => array( 'message' => 'API key missing' ) ) );
	return;
}

if ( 'POST' === $m && '/upload/v1beta/files' === $sti ) {
	$id = substr( md5( $kropp . microtime() ), 0, 10 );
	header( 'x-goog-upload-url: http://127.0.0.1:8090/upload-bytes/' . $id );
	loggfor( array( 'type' => 'filstart', 'lengde' => $_SERVER['HTTP_X_GOOG_UPLOAD_HEADER_CONTENT_LENGTH'] ?? null, 'mime' => $_SERVER['HTTP_X_GOOG_UPLOAD_HEADER_CONTENT_TYPE'] ?? null, 'kropp' => json_decode( $kropp, true ) ) );
	echo '{}';
	return;
}
if ( 'POST' === $m && preg_match( '#^/upload-bytes/(\w+)$#', $sti, $t ) ) {
	loggfor( array( 'type' => 'filbytes', 'id' => $t[1], 'bytes' => strlen( $kropp ), 'start' => substr( $kropp, 0, 5 ), 'kommando' => $_SERVER['HTTP_X_GOOG_UPLOAD_COMMAND'] ?? null ) );
	echo json_encode( array( 'file' => array( 'name' => 'files/' . $t[1], 'uri' => 'https://generativelanguage.googleapis.com/v1beta/files/' . $t[1], 'mimeType' => 'application/pdf', 'state' => 'PROCESSING' ) ) );
	return;
}
if ( 'GET' === $m && preg_match( '#^/v1beta/files/(\w+)$#', $sti, $t ) ) {
	echo json_encode( array( 'name' => 'files/' . $t[1], 'state' => 'ACTIVE' ) );
	return;
}
if ( 'DELETE' === $m && preg_match( '#^/v1beta/files/(\w+)$#', $sti, $t ) ) {
	loggfor( array( 'type' => 'filslett', 'id' => $t[1] ) );
	echo '{}';
	return;
}
if ( 'GET' === $m && '/v1beta/models' === $sti ) {
	echo json_encode( array( 'models' => array(
		array( 'name' => 'models/gemini-3.8-flash', 'supportedGenerationMethods' => array( 'generateContent', 'countTokens' ) ),
		array( 'name' => 'models/gemini-4-argon', 'supportedGenerationMethods' => array( 'generateContent' ) ),
		array( 'name' => 'models/text-embedding-005', 'supportedGenerationMethods' => array( 'embedContent' ) ),
	) ) );
	return;
}
if ( 'POST' === $m && preg_match( '#^/v1beta/models/([^:]+):generateContent$#', $sti, $t ) ) {
	$req   = json_decode( $kropp, true );
	$tekst = '';
	$filer = 0;
	foreach ( $req['contents'][0]['parts'] as $p ) {
		if ( isset( $p['text'] ) ) { $tekst .= $p['text']; }
		if ( isset( $p['fileData'] ) ) { $filer++; }
	}
	$system = $req['systemInstruction']['parts'][0]['text'] ?? '';
	$start  = microtime( true );

	// Test av reserveløsningen: avvis «store» hvis flagget er satt.
	if ( file_exists( __DIR__ . '/avvis-store' ) && array_key_exists( 'store', $req ) ) {
		loggfor( array( 'type' => 'avviste-store' ) );
		http_response_code( 400 );
		echo json_encode( array( 'error' => array( 'code' => 400, 'message' => 'Invalid JSON payload received. Unknown name "store": Cannot find field.' ) ) );
		return;
	}
	// Test av ny forsøk: første kall til juristen får 503.
	if ( false !== strpos( $system . $tekst, '# Din rolle: Juss' ) && ! file_exists( __DIR__ . '/har-gitt-503' ) ) {
		touch( __DIR__ . '/har-gitt-503' );
		loggfor( array( 'type' => 'ga-503' ) );
		http_response_code( 503 );
		echo json_encode( array( 'error' => array( 'code' => 503, 'message' => 'The model is overloaded.' ) ) );
		return;
	}

	list( $steg, $svar, $kilder ) = lag_svar( $tekst, $system, isset( $req['generationConfig']['responseJsonSchema']['properties']['endringer'] ) || false !== strpos( $tekst, '===TEKST===' ) );
	$svar = til_markorformat( $tekst, $svar );
	loggfor( array(
		'type'       => 'generate',
		'nokkel'     => $_SERVER['HTTP_X_GOOG_API_KEY'] ?? '',
		'steg'       => $steg,
		'modell'     => $t[1],
		'start'      => round( $start, 2 ),
		'slutt'      => round( microtime( true ), 2 ),
		'store'      => array_key_exists( 'store', $req ) ? $req['store'] : 'mangler',
		'tenkning'   => $req['generationConfig']['thinkingConfig']['thinkingLevel'] ?? null,
		'json'       => isset( $req['generationConfig']['responseJsonSchema'] ),
		'sok'        => isset( $req['tools'] ),
		'filer'      => $filer,
		'tegn'       => strlen( $tekst ),
		'system_start' => mb_substr( $system, 0, 60 ),
		'har_dok_tekst' => false !== strpos( $tekst, 'Rektor ved Fjellbygda' ),
	) );

	$kandidat = array(
		'content'      => array( 'parts' => array( array( 'text' => 'tenker …', 'thought' => true ), array( 'text' => $svar ) ), 'role' => 'model' ),
		'finishReason' => 'STOP',
	);
	if ( $kilder ) {
		$kandidat['groundingMetadata'] = array( 'groundingChunks' => $kilder, 'webSearchQueries' => array( 'privatskolelova 2-1' ) );
	}
	$prefiks = __DIR__ . '/prefiks-' . md5( substr( $tekst, 0, 2000 ) . ( $req['systemInstruction']['parts'][0]['text'] ?? '' ) . $t[1] );
	$bufret  = file_exists( $prefiks ) ? 8000 : 0;
	touch( $prefiks );
	echo json_encode( array(
		'candidates'    => array( $kandidat ),
		'usageMetadata' => array_filter( array( 'promptTokenCount' => 12000, 'candidatesTokenCount' => 900, 'thoughtsTokenCount' => 1500, 'cachedContentTokenCount' => $bufret ) ),
		'modelVersion'  => $t[1],
	), JSON_UNESCAPED_UNICODE );
	return;
}
http_response_code( 404 );
echo json_encode( array( 'error' => array( 'message' => "Ukjent sti $m $sti" ) ) );
