<?php
// Prøver rolleinstruksene, malene og vernet av forslaget til vedtak uten modell. Kjøres av roller.py.
$_SERVER['HTTP_HOST'] = 'localhost:8080';
require __DIR__ . '/wp/wp-load.php';
$feil  = 0;
$sjekk = function ( $navn, $ok, $info = '' ) use ( &$feil ) {
	echo '  ' . ( $ok ? 'ok   ' : 'FEIL ' ) . $navn . ( $ok ? '' : ' ' . $info ) . "\n";
	$feil += $ok ? 0 : 1;
};
$uten = array();
$uten_grense = array();
foreach ( SKS_Roller::utredere() as $id => $r ) {
	if ( 1 !== substr_count( $r['instruks'], '**Må avklares:**' ) ) { $uten[] = $id; }
	if ( ! preg_match( '/Grenser mot andre:|overlater|Rådgiveren for informasjonssikkerhet/u', $r['instruks'] ) ) { $uten_grense[] = $id; }
}
$sjekk( 'elleve rådgivere har den felles oppbygningen én gang', 11 === count( SKS_Roller::utredere() ) && ! $uten, implode( ', ', $uten ) );
$sjekk( 'alle rådgiverne har grenser mot de andre', ! $uten_grense, implode( ', ', $uten_grense ) );
$sjekk( 'kontrollørene har ikke fått oppbygningen til et notat', false === strpos( SKS_Roller::hent( 'kontroll-kilder' )['instruks'], '**Må avklares:**' ) );
$alt = SKS_Roller::felles_regler() . implode( "\n", wp_list_pluck( SKS_Roller::alle(), 'instruks' ) );
$sjekk( 'ingen viser til Skoleporten som kilde', ! preg_match( '/(?:eller|fra) Skoleporten/', $alt ) );
$sjekk( 'kildelisten har forskning og Datatilsynet', false !== strpos( SKS_Roller::felles_regler(), 'Datatilsynet' ) && false !== strpos( SKS_Roller::felles_regler(), 'forskning' ) );
$sjekk( 'roller med nett blir bedt om å merke det som ikke er kontrollert', false !== strpos( SKS_Roller::rolle_tekst( 'radgiver-okonomi', true ), 'ikke kontrollert mot kilde' ) );
$sjekk( 'bare roller som kan åpne sider, får vite at de kan det', false !== strpos( SKS_Roller::rolle_tekst( 'radgiver-juss', true, true ), 'åpne nettsidene' ) && false === strpos( SKS_Roller::rolle_tekst( 'radgiver-okonomi', true ), 'åpne nettsidene' ) );
$sjekk( 'hver leveranse har sin egen mal', array_keys( SKS_Roller::maler() ) === array( 'Saksframlegg', 'Høringssvar', 'Uttalelse', 'Notat' ) && ! array_diff( SKS_Rest::LEVERANSER, array_keys( SKS_Roller::maler() ) ) );
$sjekk( 'eldre leveranser får malen for saksframlegg', SKS_Roller::mal( 'ROS og DPIA' ) === SKS_Roller::saksframlegg_mal() );

$for = "# Sak\n\n## Forslag til vedtak\n\n1. Skolen legges ned.\n2. Elevene flyttes.\n\n## Sammendrag\n\nTung tekst.\n";
list( $t, $satt ) = SKS_Orkestrering::bevar_vedtak( $for, "# Sak\n\n## Forslag til vedtak\n\n1. Vi legger ned skolen.\n\n## Sammendrag\n\nLett tekst.\n" );
$sjekk( 'endret vedtak settes tilbake, og resten av språkvasken beholdes', $satt && $t === "# Sak\n\n## Forslag til vedtak\n\n1. Skolen legges ned.\n2. Elevene flyttes.\n\n## Sammendrag\n\nLett tekst.\n" );
list( , $satt ) = SKS_Orkestrering::bevar_vedtak( $for, str_replace( 'Tung', 'Lett', $for ) );
$sjekk( 'uendret vedtak røres ikke', ! $satt );
list( $t, $satt ) = SKS_Orkestrering::bevar_vedtak( "# Høringssvar\n\nTekst.\n", "# Høringssvar\n\nAnnen.\n" );
$sjekk( 'dokumenter uten vedtak røres ikke', ! $satt && "# Høringssvar\n\nAnnen.\n" === $t );
list( $t, $satt ) = SKS_Orkestrering::bevar_vedtak( "### Framlegg til vedtak\nEin.\n", "### Framlegg til vedtak\nTo.\n" );
$sjekk( 'nynorsk og vedtak sist i dokumentet', $satt && false !== strpos( $t, 'Ein.' ) && false === strpos( $t, 'To.' ) );
exit( $feil ? 1 : 0 );
