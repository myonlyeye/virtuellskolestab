<?php
// Gjør en kopi av den nyeste ferdige saken om til en ROS-sak slik versjon 1.8.0 lagret dem.
// Brukes av ui-nysak.py for å se at eldre saker fortsatt kan åpnes.
$_SERVER['HTTP_HOST'] = 'localhost:8080';
require __DIR__ . '/wp/wp-load.php';
$sak = 0;
foreach ( get_posts( array( 'post_type' => 'sks_sak', 'post_status' => 'any', 'numberposts' => -1 ) ) as $p ) {
	if ( SKS_Sak::finnes( $p->ID, 'dokument.md' ) && SKS_Orkestrering::er_ferdig( $p->ID ) ) {
		$sak = $p->ID;
		break;
	}
}
if ( ! $sak ) {
	exit( "Fant ingen ferdig sak. Kjør flyt.py først.\n" );
}
$b = SKS_Sak::bestilling( $sak );
$b = array_merge( $b, array( 'sakstype' => 'ros-dpia', 'leveranse' => 'ROS og DPIA', 'verktoy' => 'Lesesenteret Pluss', 'leverandor' => 'Lesesenteret AS', 'systemtype' => 'Digitalt læremiddel', 'brukere' => 'Elever', 'kjent' => 'Feide', 'mal' => '' ) );
update_post_meta( $sak, '_sks_bestilling', $b );
$md = "# ROS og DPIA: Lesesenteret Pluss\n\nVurderingen er oppdiktet og brukes bare i testen av eldre saker i skolestaben.\n\n| ID | Hendelse | R |\n|---|---|---|\n| R1 | Elever glemmer å logge ut | {{hoy}}9 |\n";
SKS_Sak::slett_fil( $sak, 'dokument-klarsprak.md' );
SKS_Sak::skriv( $sak, 'dokument.md', $md );
foreach ( SKS_Orkestrering::versjoner( $sak ) as $v ) {
	SKS_Sak::skriv( $sak, 'versjoner/v' . (int) $v['nr'] . '.md', $md );
}
echo $sak;
