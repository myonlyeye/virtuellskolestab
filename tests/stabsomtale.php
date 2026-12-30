<?php
// Prøver SKS_Roller::stabsomtale() på setninger som skal og ikke skal slå ut.
// Kjøres av stabsomtale.py. Avslutter med feilkode hvis noe er galt.
$_SERVER['HTTP_HOST'] = 'localhost:8080';
require __DIR__ . '/wp/wp-load.php';
$skal = array(
	'Rådgiver for barnets rettigheter og skolemiljø har påpekt at elevene må høres.',
	'Skolefaglig rådgiver har i tillegg pekt på at gruppene blir mindre.',
	'Dette støttes av juridisk rådgiver, som anbefaler en ny vurdering.',
	'Den økonomiske rådgiveren mener at anslaget er usikkert.',
	'Rådgiveren for informasjonssikkerhet viser til § 15.',
	'Personvernrådgiveren er uenig.',
	'Rådgiverne er delt i synet på saken.',
	'Kilde: notat fra økonomi.',
	'| Skyss | 400 000 kr | Rådgivernotat |',
	'Motpartsleseren har innvendt at tallene er gamle.',
	'Kildekontrolløren fant ikke rapporten.',
	'Skulefagleg rådgjevar har peikt på dette.',
	'Staben har vurdert tre alternativer.',
);
$skal_ikke = array(
	'I behandlingen av saken kom det fram at elevene ikke er hørt.',
	'Vi ser at elevtallet faller.',
	'Kilde: notat fra kommunedirektøren, 12.11.2026.',
	'Rådgiverne ved ungdomsskolen følger opp elevene.',
	'Skolen har en rådgiver i hel stilling.',
	'En rådgiver i barnevernet deltar i møtene.',
	'PPT har uttalt at tilbudet er forsvarlig.',
	'De folkevalgte leser saken før møtet.',
	'Statsforvalteren har gitt en skolefaglig vurdering og juridisk veiledning.',
	'Kontroller tallene mot GSI.',
);
$feil = 0;
foreach ( array( 1 => $skal, 0 => $skal_ikke ) as $ventet => $liste ) {
	foreach ( $liste as $s ) {
		if ( count( SKS_Roller::stabsomtale( "# Tittel\n\nEn vanlig setning. " . $s . " En til.\n" ) ) !== $ventet ) {
			echo '  FEIL (' . ( $ventet ? 'skulle slått ut' : 'skulle ikke slått ut' ) . "): $s\n";
			$feil++;
		}
	}
}
echo '1 gjenkjenning: ' . ( count( $skal ) + count( $skal_ikke ) - $feil ) . ' av ' . ( count( $skal ) + count( $skal_ikke ) ) . " riktige\n";
exit( $feil ? 1 : 0 );
