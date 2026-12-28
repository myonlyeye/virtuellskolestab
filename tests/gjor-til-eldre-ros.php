<?php
// Gjør en ferdig sak om til en ROS-sak slik de så ut før sakstypen ble fjernet i versjon 1.9.0.
// Brukes av eldre-ros.py. Kjøres med: php gjor-til-eldre-ros.php <sak-id>
$_SERVER['HTTP_HOST'] = 'localhost:8080';
require __DIR__ . '/wp/wp-load.php';
$id = (int) ( $argv[1] ?? 0 );
$b  = SKS_Sak::bestilling( $id );
if ( ! $b ) {
	fwrite( STDERR, "Fant ikke saken.\n" );
	exit( 1 );
}
$b = array_merge(
	$b,
	array(
		'sakstype'   => 'ros-dpia',
		'leveranse'  => 'ROS og DPIA',
		'tittel'     => 'ROS og DPIA: Lesesenteret Pluss',
		'verktoy'    => 'Lesesenteret Pluss',
		'leverandor' => 'Lesesenteret AS',
		'systemtype' => 'Digitalt læremiddel',
		'brukere'    => 'Elever og lærere på 5.–7. trinn',
		'kjent'      => 'Feide',
		'mal'        => '',
	)
);
update_post_meta( $id, '_sks_bestilling', $b );
wp_update_post( array( 'ID' => $id, 'post_title' => $b['tittel'] ) );
$md = "# ROS og DPIA: Lesesenteret Pluss\n\n## Risikovurdering\n\n| Nr. | Hendelse | Risiko |\n|---|---|---|\n| R1 | Elevdata brukes til produktutvikling | {{hoy}}9 |\n| R2 | Tjenesten er nede | {{lav}}2 |\n";
SKS_Sak::skriv( $id, 'dokument.md', $md );
SKS_Sak::skriv( $id, 'ros.json', wp_json_encode( array( 'mal' => $md ) ) );
SKS_Sak::slett_fil( $id, 'dokument-klarsprak.md' );
// De to ekstra Word-filene som ROS-sakene fikk.
foreach ( array( 'sporsmal-til-leverandoren' => '# Spørsmål til leverandøren', 'pastander-som-ma-kontrolleres' => '# Påstander som må kontrolleres' ) as $navn => $tekst ) {
	SKS_Docx::lag( $tekst . "\n\n- Hvor lagres elevdataene?\n", SKS_Sak::sti( $id, 'ut/' . $navn . '.docx' ), 'ROS' );
	SKS_Sak::skriv( $id, 'ut/' . $navn . '.md', $tekst . "\n" );
}
echo "Saken $id ser nå ut som en eldre ROS-sak.\n";
