<?php
// Lager de samme dokumentene som stab.py, men med PHP-klassene i WordPress-utvidelsen.
define( 'ABSPATH', __DIR__ );
define( 'SKS_MAPPE', dirname( __DIR__, 2 ) . '/virtuell-skolestab/' );
function __( $t ) {
	return $t;
}
function apply_filters( $n, $v ) {
	return $v;
}
foreach ( array( 'docx', 'ros', 'orkestrering' ) as $k ) {
	require SKS_MAPPE . "includes/class-{$k}.php";
}
$ut = $argv[1];
SKS_Docx::lag( file_get_contents( __DIR__ . '/eksempel.md' ), "{$ut}/eksempel-php.docx", "Tittel & 'test'" );
$data             = json_decode( file_get_contents( __DIR__ . '/ros-data.json' ), true );
$data['dokument'] = file_get_contents( __DIR__ . '/ros-tekst.md' );
$ros              = SKS_Ros::normaliser( $data );
$sak              = array( 'tittel' => 'T', 'verktoy' => 'Fjellapp', 'leverandor' => 'Fjellapp AS', 'kommune' => 'Fjellbygda' );
file_put_contents( "{$ut}/ros-php.md", SKS_Ros::render( $ros ) );
file_put_contents( "{$ut}/lev-php.md", SKS_Ros::leverandorsporsmal_dok( $ros, $sak ) );
file_put_contents( "{$ut}/uavklart-php.md", SKS_Ros::uavklart_dok( $ros, $sak ) );
SKS_Docx::lag( SKS_Ros::render( $ros ), "{$ut}/ros-php.docx", 'ROS' );

$m = new ReflectionMethod( 'SKS_Orkestrering', 'ufullstendig' );
$m->setAccessible( true );
$svar = array();
foreach ( json_decode( file_get_contents( "{$ut}/dokumenter.json" ), true ) as $d ) {
	$r      = $m->invoke( null, $d[0], $d[1] );
	$svar[] = $r ? ( $r['hard'] ? 'feil' : 'merk' ) : 'helt';
}
file_put_contents( "{$ut}/ufullstendig-php.json", json_encode( $svar ) );
