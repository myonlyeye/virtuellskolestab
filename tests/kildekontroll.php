<?php
// Prøver SKS_Kildekontroll uten modell: konklusjonen, delene av notatet og merkingen.
// Kjøres av kildekontroll.py. Med argumentet «claude» kjøres i stedet ett kall gjennom Claude-attrappen.
$_SERVER['HTTP_HOST'] = 'localhost:8080';
require __DIR__ . '/wp/wp-load.php';
$feil  = 0;
$sjekk = function ( $navn, $ok ) use ( &$feil ) {
	echo '  ' . ( $ok ? 'ok   ' : 'FEIL ' ) . $navn . "\n";
	$feil += $ok ? 0 : 1;
};
if ( 'claude' === ( $argv[1] ?? '' ) ) {
	$m    = SKS_AI_Engine::loes( 'ant1::claude-opus-5-5' );
	$kall = function () use ( $m ) {
		return SKS_AI_Engine::generer( $m, array( 'system' => 'x', 'tekst' => "## Oppgaven din nå: kontroller kildene\n", 'nettsok' => true, 'apne_sider' => 12, 'tenkning' => 'medium' ) );
	};
	$svar = $kall();
	$sjekk( 'Claude: siden som ble åpnet, er notert, og feilen er ikke med', array( 'https://lovdata.no/lov/2003-07-04-84' ) === $svar['apnet'] );
	touch( __DIR__ . '/avvis-apning' );
	touch( __DIR__ . '/claude-uten-effort' );
	$svar = $kall();
	unlink( __DIR__ . '/avvis-apning' );
	unlink( __DIR__ . '/claude-uten-effort' );
	$sjekk( 'Claude: uten åpning og effort gjøres kallet på nytt', array() === $svar['apnet'] && false !== strpos( $svar['tekst'], 'Konklusjon' ) );
	$sjekk( 'Claude: filtrene er ryddet bort', ! has_filter( 'http_response' ) && ! has_filter( 'mwai_anthropic_body' ) );
	exit( $feil ? 1 : 0 );
}
$t = function ( $konklusjon, $vurdering, $nett = true, $avkortet = false ) {
	return SKS_Kildekontroll::tolk( "Jeg begynner nå.\n{$konklusjon}\n\n## Må rettes\n\nIngen.\n\n**Må kontrolleres av saksbehandleren:** Tallet i GSI.\n\n- **Alle opplysningene:**\n\n| Opplysning | Kilde | Vurdering | Funn |\n|---|---|---|---|\n| Tall | GSI | **{$vurdering}** | side 2 |\n", $nett, $avkortet );
};
$sjekk( 'Klar og bekreftet gir klar', 'klar' === $t( 'Konklusjon: Klar', 'Bekreftet' )['konklusjon'] );
$sjekk( 'konklusjon med Markdown leses', 'stanset' === $t( '**`Konklusjon: Stanset`**', 'Avvik' )['konklusjon'] );
$sjekk( '«Klar med forbehold» leses ikke som «Klar»', 'forbehold' === $t( 'Konklusjon: Klar med forbehold.', 'Bekreftet' )['konklusjon'] );
$sjekk( 'Klar strammes inn når noe ikke er bekreftet', 'forbehold' === $t( 'Konklusjon: Klar', 'Mangler kilde' )['konklusjon'] );
$sjekk( 'en kilde som ikke er funnet, stanser alltid', 'stanset' === $t( 'Konklusjon: Klar med forbehold', 'Ikke funnet' )['konklusjon'] );
$sjekk( '… men ikke når nettsøk er slått av', 'forbehold' === $t( 'Konklusjon: Klar', 'Ikke funnet', false )['konklusjon'] );
$sjekk( 'avkortet svar kan ikke være klar', 'forbehold' === $t( 'Konklusjon: Klar', 'Bekreftet', true, true )['konklusjon'] );
$sjekk( 'svar uten konklusjon avvises', null === $t( 'Alt er i orden.', 'Bekreftet' ) );
$sjekk( '«Ingen» regnes som tomt', '' === $t( 'Konklusjon: Klar', 'Bekreftet' )['rettes'] );
$sjekk( 'delen til saksbehandleren hentes ut', 'Tallet i GSI.' === $t( 'Konklusjon: Klar', 'Bekreftet' )['kontrolleres'] );
$dok = "# Skolen har 118 elever\n\nSkolen har 112 elever. Loven sier det. Loven sier det.\n\n| Kost | 168 000 kr |\n";
list( $ny, $n ) = SKS_Kildekontroll::merk( $dok, array( '- Skolen har 112 elever.', 'Loven sier det.', 'Skolen har 118 elever', '168 000 kr', 'finnes ikke' ) );
$sjekk( 'merket settes foran punktum og i tabellcelle', 2 === $n && false !== strpos( $ny, 'Skolen har 112 elever (ikke kontrollert mot kilde). Loven' ) && false !== strpos( $ny, '| 168 000 kr (ikke kontrollert mot kilde) |' ) );
$sjekk( 'overskrifter og flertydige utdrag røres ikke', 2 === substr_count( $ny, 'ikke kontrollert' ) );
list( , $n ) = SKS_Kildekontroll::merk( $ny, array( 'Skolen har 112 elever', '168 000 kr' ) );
$sjekk( 'merket settes ikke to ganger', 0 === $n );
$borte = SKS_Kildekontroll::fjern_merke( $ny, array( '- Skolen har 112 elever.' ) );
$sjekk( 'merket fjernes når opplysningen er bekreftet', false !== strpos( $borte, 'Skolen har 112 elever. Loven' ) && 1 === substr_count( $borte, 'ikke kontrollert' ) );
$sjekk( '… men ikke når stedet ikke finnes', $ny === SKS_Kildekontroll::fjern_merke( $ny, array( 'Loven sier noe annet', '' ) ) );
exit( $feil ? 1 : 0 );
