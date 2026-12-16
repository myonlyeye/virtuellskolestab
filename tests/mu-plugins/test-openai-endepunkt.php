<?php
// Bare for testing: send AI Engines OpenAI-kall til den falske tjeneren.
add_filter( 'mwai_openai_endpoint', function () { return 'http://127.0.0.1:8090/openai/v1'; } );
// AI Engine laster opp filer til en fast adresse hos OpenAI; send også dem til testtjeneren.
add_filter( 'pre_http_request', function ( $svar, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://api.openai.com/v1' ) ) {
		return $svar;
	}
	return wp_remote_request( str_replace( 'https://api.openai.com/v1', 'http://127.0.0.1:8090/openai/v1', $url ), $args );
}, 10, 3 );
add_filter( 'mwai_anthropic_endpoint', function () { return 'http://127.0.0.1:8090/anthropic/v1'; } );
