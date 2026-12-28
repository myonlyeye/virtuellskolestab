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
foreach ( array( 'docx', 'roller', 'orkestrering' ) as $k ) {
	require SKS_MAPPE . "includes/class-{$k}.php";
}
$ut = $argv[1];
SKS_Docx::lag( file_get_contents( __DIR__ . '/eksempel.md' ), "{$ut}/eksempel-php.docx", "Tittel & 'test'" );

$m = new ReflectionMethod( 'SKS_Orkestrering', 'ufullstendig' );
$m->setAccessible( true );
$svar = array();
foreach ( json_decode( file_get_contents( "{$ut}/dokumenter.json" ), true ) as $d ) {
	$r      = $m->invoke( null, $d[0], $d[1] );
	$svar[] = $r ? ( $r['hard'] ? 'feil' : 'merk' ) : 'helt';
}
file_put_contents( "{$ut}/ufullstendig-php.json", json_encode( $svar ) );
file_put_contents( "{$ut}/stabsomtale-php.json", json_encode( SKS_Roller::stabsomtale( file_get_contents( __DIR__ . '/stabsomtale.md' ) ) ) );
