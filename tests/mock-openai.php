<?php
// Kalles fra mock-gemini.php. $sti, $m, $kropp er satt.
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if ( 'POST' === $m && '/openai/v1/files' === $sti ) {
	$navn = $_FILES['file']['name'] ?? '?';
	loggfor( array( 'type' => 'openai-fil', 'navn' => $navn, 'bytes' => $_FILES['file']['size'] ?? 0, 'formal' => $_POST['purpose'] ?? null ) );
	echo json_encode( array( 'id' => 'file-' . substr( md5( $navn . microtime() ), 0, 8 ), 'object' => 'file', 'filename' => $navn, 'purpose' => $_POST['purpose'] ?? 'user_data' ) );
	return;
}
if ( 'DELETE' === $m && preg_match( '#^/openai/v1/files/#', $sti ) ) { echo '{"deleted":true}'; return; }
if ( 'POST' === $m && '/openai/v1/responses' === $sti ) {
	$req   = json_decode( $kropp, true );
	$tekst = '';
	$filer = 0;
	$innhold = $req['input'];
	if ( is_string( $innhold ) ) { $tekst = $innhold; }
	foreach ( (array) ( is_array( $innhold ) ? $innhold : array() ) as $melding ) {
		foreach ( (array) ( is_array( $melding['content'] ?? null ) ? $melding['content'] : array( array( 'type' => 'input_text', 'text' => $melding['content'] ?? '' ) ) ) as $c ) {
			if ( isset( $c['text'] ) ) { $tekst .= $c['text']; }
			if ( ( $c['type'] ?? '' ) === 'input_file' ) { $filer++; }
		}
	}
	$system = $req['instructions'] ?? '';
	$start  = microtime( true );
	list( $steg, $svar, $kilder ) = lag_svar( $tekst, $system, false !== strpos( $tekst, '"endringer"' ) || false !== strpos( $tekst, '===TEKST===' ) );
	$svar = til_markorformat( $tekst, $svar );
	loggfor( array( 'type' => 'openai', 'steg' => $steg, 'modell' => $req['model'] ?? null, 'nokkel' => $auth, 'filer' => $filer, 'json' => $req['text']['format']['type'] ?? null, 'verktoy' => array_column( (array) ( $req['tools'] ?? array() ), 'type' ), 'reasoning' => $req['reasoning']['effort'] ?? null, 'system_start' => mb_substr( $system, 0, 50 ), 'start' => round( $start, 2 ), 'slutt' => round( microtime( true ), 2 ), 'store' => $req['store'] ?? 'mangler' ) );
	echo json_encode( array(
		'id' => 'resp_' . substr( md5( microtime() ), 0, 10 ), 'object' => 'response', 'status' => 'completed', 'model' => $req['model'],
		'output' => array( array( 'type' => 'message', 'id' => 'msg_1', 'role' => 'assistant', 'status' => 'completed', 'content' => array( array( 'type' => 'output_text', 'text' => $svar, 'annotations' => array() ) ) ) ),
		'usage' => array( 'input_tokens' => 9000, 'output_tokens' => 700, 'total_tokens' => 9700 ),
	), JSON_UNESCAPED_UNICODE );
	return;
}
http_response_code( 404 );
echo json_encode( array( 'error' => array( 'message' => "Ukjent OpenAI-sti $m $sti" ) ) );
