<?php
// Falsk Anthropic Messages API og Files API. Kalles fra mock-gemini.php.
if ( 'POST' === $m && '/anthropic/v1/files' === $sti ) {
	loggfor( array( 'type' => 'anthropic-fil', 'navn' => $_FILES['file']['name'] ?? '?', 'nokkel' => $_SERVER['HTTP_X_API_KEY'] ?? '' ) );
	echo json_encode( array( 'id' => 'file_' . substr( md5( microtime() ), 0, 8 ), 'type' => 'file', 'filename' => $_FILES['file']['name'] ?? 'x' ) );
	return;
}
if ( 'DELETE' === $m && preg_match( '#^/anthropic/v1/files/#', $sti ) ) { echo '{"id":"x","type":"file_deleted"}'; return; }
if ( 'POST' === $m && '/anthropic/v1/messages' === $sti ) {
	$req    = json_decode( $kropp, true );
	$system = '';
	foreach ( (array) ( is_array( $req['system'] ?? null ) ? $req['system'] : array( array( 'text' => $req['system'] ?? '' ) ) ) as $b ) {
		$system .= $b['text'] ?? '';
	}
	$tekst = '';
	$filer = 0;
	foreach ( $req['messages'] as $melding ) {
		foreach ( (array) ( is_array( $melding['content'] ) ? $melding['content'] : array( array( 'type' => 'text', 'text' => $melding['content'] ) ) ) as $c ) {
			if ( 'text' === ( $c['type'] ?? '' ) ) { $tekst .= $c['text']; }
			if ( 'document' === ( $c['type'] ?? '' ) ) { $filer++; }
		}
	}
	$start = microtime( true );
	if ( file_exists( __DIR__ . '/claude-uten-effort' ) && isset( $req['output_config']['effort'] ) ) {
		loggfor( array( 'type' => 'anthropic-avvist-effort' ) );
		http_response_code( 400 );
		echo json_encode( array( 'type' => 'error', 'error' => array( 'type' => 'invalid_request_error', 'message' => 'output_config.effort: Extra inputs are not permitted for this model' ) ) );
		return;
	}
	$apner = in_array( 'web_fetch', array_column( (array) ( $req['tools'] ?? array() ), 'name' ), true );
	if ( file_exists( __DIR__ . '/avvis-apning' ) && $apner ) {
		loggfor( array( 'type' => 'anthropic-avvist-apning' ) );
		http_response_code( 400 );
		echo json_encode( array( 'type' => 'error', 'error' => array( 'type' => 'invalid_request_error', 'message' => 'tools.1: web_fetch is not enabled for this organization' ) ) );
		return;
	}
	list( $steg, $svar, $kilder ) = lag_svar( $tekst, $system, false !== strpos( $tekst, '"endringer"' ) || false !== strpos( $tekst, '===TEKST===' ) );
	$svar = til_markorformat( $tekst, $svar );
	$prefiks = __DIR__ . '/prefiks-a-' . md5( $system . $req['model'] );
	$bufret  = file_exists( $prefiks ) ? 7000 : 0;
	touch( $prefiks );
	loggfor( array( 'type' => 'anthropic', 'steg' => $steg, 'modell' => $req['model'], 'nokkel' => $_SERVER['HTTP_X_API_KEY'] ?? '', 'max_tokens' => $req['max_tokens'] ?? null, 'filer' => $filer, 'system_cache' => isset( $req['system'][0]['cache_control'] ), 'verktoy' => array_column( (array) ( $req['tools'] ?? array() ), 'type' ), 'thinking' => $req['thinking']['type'] ?? null, 'effort' => $req['output_config']['effort'] ?? null, 'temperatur' => $req['temperature'] ?? null, 'bufret' => $bufret, 'start' => round( $start, 2 ) ) );
	$blokker = $apner ? array(
		array( 'type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_fetch', 'input' => array( 'url' => 'https://lovdata.no/lov/2003-07-04-84' ) ),
		array( 'type' => 'web_fetch_tool_result', 'tool_use_id' => 'srvtoolu_1', 'content' => array( 'type' => 'web_fetch_result', 'url' => 'https://lovdata.no/lov/2003-07-04-84', 'content' => array( 'type' => 'document' ) ) ),
		array( 'type' => 'web_fetch_tool_result', 'tool_use_id' => 'srvtoolu_2', 'content' => array( 'type' => 'web_fetch_tool_error', 'error_code' => 'url_not_accessible' ) ),
	) : array();
	echo json_encode( array(
		'id' => 'msg_' . substr( md5( microtime() ), 0, 10 ), 'type' => 'message', 'role' => 'assistant', 'model' => $req['model'],
		'content' => array_merge( isset( $req['thinking'] ) ? array( array( 'type' => 'thinking', 'thinking' => 'tenker …', 'signature' => 'x' ) ) : array(), $blokker, array( array( 'type' => 'text', 'text' => $svar ) ) ),
		'stop_reason' => 'end_turn',
		'usage' => array( 'input_tokens' => 3000, 'output_tokens' => 800, 'cache_read_input_tokens' => $bufret, 'cache_creation_input_tokens' => $bufret ? 0 : 7000 ),
	), JSON_UNESCAPED_UNICODE );
	return;
}
http_response_code( 404 );
echo json_encode( array( 'type' => 'error', 'error' => array( 'type' => 'not_found_error', 'message' => "Ukjent Anthropic-sti $m $sti" ) ) );
