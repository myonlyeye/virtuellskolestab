<?php
// Setter opp AI Engine med falske nøkler, innstillingene for skolestaben og siden med blokken.
// Kjøres av oppsett.sh etter oppsett-installer.php. Alle modellkall går til mock-gemini.php.
$_SERVER['HTTP_HOST'] = 'localhost:8080';
require __DIR__ . '/wp/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user( 1 );

// Aktiveringskrokene til utvidelsen (posttype, roller og så videre).
foreach ( array( 'ai-engine/ai-engine.php', 'virtuell-skolestab/virtuell-skolestab.php' ) as $p ) {
	do_action( 'activate_' . $p );
}

$modell = function ( $id, $navn ) {
	return array(
		'model' => $id,
		'name'  => $navn,
		'tags'  => array( 'core', 'chat', 'functions', 'vision', 'files', 'thinking' ),
	);
};
$o            = get_option( 'mwai_options', array() );
$o            = is_array( $o ) ? $o : array();
$o['ai_envs'] = array(
	array( 'id' => 'oai1', 'name' => 'OpenAI (kommunen)', 'type' => 'openai', 'apikey' => 'sk-test-openai' ),
	array(
		'id'     => 'gem1',
		'name'   => 'Gemini (kommunen)',
		'type'   => 'google',
		'apikey' => 'test-nokkel',
		'models' => array( $modell( 'gemini-4-argon', 'Gemini 4 Argon' ), $modell( 'gemini-3.8-flash', 'Gemini 3.8 Flash' ) ),
	),
	array( 'id' => 'ant1', 'name' => 'Claude (kommunen)', 'type' => 'anthropic', 'apikey' => 'sk-ant-test' ),
);
$o['ai_default_env']        = 'gem1';
$o['ai_default_model']      = 'gemini-4-argon';
$o['ai_fast_default_env']   = 'gem1';
$o['ai_fast_default_model'] = 'gemini-3.8-flash';
update_option( 'mwai_options', $o );
global $mwai_core;
if ( $mwai_core && method_exists( $mwai_core, 'get_all_options' ) ) {
	$mwai_core->get_all_options( true );
}

$s = array_merge(
	SKS_Innstillinger::standard(),
	array(
		'aie_modell_skolesjef' => 'gem1::gemini-4-argon',
		'aie_modell_radgiver'  => 'gem1::gemini-3.8-flash',
		'tenkning_skolesjef'   => 'high',
		'tenkning_radgiver'    => 'medium',
		'nettsok'              => 1,
		'maks_radgivere'       => 5,
		'parallelle'           => 4,
		'stopp_etter_plan'     => 1,
		'gjester'              => 1,
		'gjest_saker_per_dogn' => 2,
	)
);
update_option( 'sks_innstillinger', $s );

if ( ! get_page_by_path( 'skolestaben' ) ) {
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Skolestaben',
			'post_name'    => 'skolestaben',
			'post_content' => '<!-- wp:virtuell-skolestab/skolestab {"tittel":"Virtuell skolestab"} /-->',
		)
	);
}
flush_rewrite_rules();
echo "Testnettstedet er satt opp.\n";
