<?php
/**
 * Kobling til utvidelsen AI Engine (Meow Apps).
 *
 * AI Engine lagrer innstillingene i valget «mwai_options». Hvert miljø i «ai_envs» har
 * id, name, type (google, openai, anthropic, azure, openrouter, mistral …) og apikey.
 * Standardmodellen ligger i «ai_default_env»/«ai_default_model», og den raske
 * standardmodellen i «ai_fast_default_env»/«ai_fast_default_model».
 *
 * Gemini-miljøer kjøres direkte mot Gemini-API-et med nøkkelen fra AI Engine, fordi
 * skolestaben da får Files API, JSON-skjema og store=false. Alle andre miljøer kjøres
 * gjennom AI Engines eget spørre-API (Meow_MWAI_Query_Text), slik at OpenAI, Anthropic og
 * de andre leverandørene virker uten egen klient.
 */

defined( 'ABSPATH' ) || exit;

class SKS_AI_Engine {

	const STANDARD = '';
	const RASK     = '__rask';
	const SKILLE   = '::';

	const TYPENAVN = array(
		'google'     => 'Google',
		'openai'     => 'OpenAI',
		'azure'      => 'Azure (OpenAI)',
		'anthropic'  => 'Anthropic',
		'openrouter' => 'OpenRouter',
		'mistral'    => 'Mistral',
		'xai'        => 'xAI',
		'perplexity' => 'Perplexity',
		'replicate'  => 'Replicate',
		'custom'     => 'Egendefinert',
		'ollama'     => 'Ollama',
		'huggingface' => 'Hugging Face',
		'sakana'     => 'Sakana',
	);

	/** @var array Modellister per miljø i denne forespørselen. */
	private static $modellbuffer = array();

	/** @var array AI Engines rå modellinformasjon per miljø. */
	private static $rabuffer = array();

	public static function er_aktiv() {
		return defined( 'MWAI_VERSION' );
	}

	public static function versjon() {
		return defined( 'MWAI_VERSION' ) ? MWAI_VERSION : null;
	}

	private static function kjerne() {
		global $mwai_core;
		return ( isset( $mwai_core ) && is_object( $mwai_core ) ) ? $mwai_core : null;
	}

	private static function valg() {
		$kjerne = self::kjerne();
		if ( $kjerne && method_exists( $kjerne, 'get_all_options' ) ) {
			$valg = $kjerne->get_all_options();
		} else {
			$valg = get_option( 'mwai_options', array() );
		}
		return is_array( $valg ) ? $valg : array();
	}

	/* ------------------------------------------------------------------ */
	/* Miljøer og modeller                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Alle miljøene i AI Engine.
	 *
	 * @return array Liste med array( id, navn, type, typenavn, har_nokkel ).
	 */
	public static function miljoer() {
		if ( ! self::er_aktiv() ) {
			return array();
		}
		$ut = array();
		foreach ( (array) ( self::valg()['ai_envs'] ?? array() ) as $m ) {
			if ( empty( $m['id'] ) || empty( $m['type'] ) ) {
				continue;
			}
			$ut[] = array(
				'id'         => (string) $m['id'],
				'navn'       => (string) ( $m['name'] ?? $m['id'] ),
				'type'       => (string) $m['type'],
				'typenavn'   => self::TYPENAVN[ $m['type'] ] ?? ucfirst( (string) $m['type'] ),
				// Egendefinerte og lokale miljøer kan virke uten nøkkel.
				'har_nokkel' => '' !== trim( (string) ( $m['apikey'] ?? '' ) ) || in_array( $m['type'], array( 'custom', 'ollama' ), true ),
			);
		}
		return $ut;
	}

	public static function miljo( $id ) {
		foreach ( (array) ( self::valg()['ai_envs'] ?? array() ) as $m ) {
			if ( ( $m['id'] ?? null ) === $id ) {
				return $m;
			}
		}
		return null;
	}

	/**
	 * Har AI Engine minst ett miljø som kan brukes?
	 */
	public static function har_brukbart_miljo() {
		foreach ( self::miljoer() as $m ) {
			if ( $m['har_nokkel'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Tekstmodellene i et miljø, slik AI Engine kjenner dem. For Google-miljøer kan listen
	 * suppleres med modellene Google selv oppgir for nøkkelen ($live = true).
	 *
	 * @return array modell-ID => visningsnavn
	 */
	public static function modeller( $env_id, $live = false ) {
		$buffernokkel = $env_id . ( $live ? '|live' : '' );
		if ( isset( self::$modellbuffer[ $buffernokkel ] ) ) {
			return self::$modellbuffer[ $buffernokkel ];
		}
		$miljo = self::miljo( $env_id );
		$ut    = array();
		if ( ! $miljo ) {
			return $ut;
		}

		foreach ( self::ra_modeller( $env_id ) as $m ) {
			if ( self::er_tekstmodell( $m ) ) {
				$ut[ (string) $m['model'] ] = (string) ( $m['name'] ?? $m['model'] );
			}
		}

		if ( $live && 'google' === $miljo['type'] && ! empty( $miljo['apikey'] ) ) {
			foreach ( self::google_live( $miljo['apikey'] ) as $id ) {
				if ( ! isset( $ut[ $id ] ) ) {
					$ut[ $id ] = $id;
				}
			}
		}
		self::$modellbuffer[ $buffernokkel ] = $ut;
		return $ut;
	}

	/**
	 * Modellene AI Engine kjenner for miljøet, med pris, grenser og egenskaper.
	 */
	private static function ra_modeller( $env_id ) {
		if ( isset( self::$rabuffer[ $env_id ] ) ) {
			return self::$rabuffer[ $env_id ];
		}
		$miljo = self::miljo( $env_id );
		$liste = array();
		try {
			$kjerne = self::kjerne();
			if ( $kjerne && class_exists( 'Meow_MWAI_Engines_Factory' ) ) {
				$motor = Meow_MWAI_Engines_Factory::get( $kjerne, $env_id );
				if ( $motor && method_exists( $motor, 'get_models' ) ) {
					$liste = (array) $motor->get_models();
				}
			}
		} catch ( Throwable $e ) {
			$liste = array();
		}
		// Reserve: modellene AI Engine har lagret i miljøet.
		if ( ! $liste && $miljo && ! empty( $miljo['models'] ) ) {
			$liste = (array) $miljo['models'];
		}
		self::$rabuffer[ $env_id ] = $liste;
		return $liste;
	}

	/**
	 * Informasjonen AI Engine har om én modell, eller null.
	 */
	public static function modellinfo( $env_id, $modell ) {
		foreach ( self::ra_modeller( $env_id ) as $m ) {
			if ( ( $m['model'] ?? null ) === $modell ) {
				return $m;
			}
		}
		return null;
	}

	private static function er_tekstmodell( $m ) {
		if ( empty( $m['model'] ) ) {
			return false;
		}
		$tags     = (array) ( $m['tags'] ?? array() );
		$features = (array) ( $m['features'] ?? array() );
		if ( array_intersect( $tags, array( 'embedding', 'image-generation', 'video-generation', 'tts', 'realtime', 'transcription', 'moderation' ) ) ) {
			return false;
		}
		if ( $features && ! in_array( 'completion', $features, true ) ) {
			return false;
		}
		if ( $tags && ! in_array( 'chat', $tags, true ) && ! in_array( 'core', $tags, true ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Modellene Google oppgir for nøkkelen, mellomlagret i seks timer.
	 */
	private static function google_live( $nokkel ) {
		$buffer = 'sks_gm_' . md5( $nokkel );
		$liste  = get_transient( $buffer );
		if ( is_array( $liste ) ) {
			return $liste;
		}
		try {
			$liste = array_values(
				array_filter(
					( new SKS_Gemini( $nokkel ) )->modeller(),
					function ( $id ) {
						return ! preg_match( '/embedding|imagen|veo|-tts|aqa|-image|live|transcribe/i', $id );
					}
				)
			);
		} catch ( Throwable $e ) {
			return array();
		}
		set_transient( $buffer, $liste, 6 * HOUR_IN_SECONDS );
		return $liste;
	}

	/* ------------------------------------------------------------------ */
	/* Valg av modell                                                      */
	/* ------------------------------------------------------------------ */

	public static function valgverdi( $env_id, $modell ) {
		return $env_id . self::SKILLE . $modell;
	}

	/**
	 * AI Engines standardmodell eller raske standardmodell som array( env, modell ), eller null.
	 */
	public static function standardvalg( $rask = false ) {
		$valg   = self::valg();
		$env    = (string) ( $valg[ $rask ? 'ai_fast_default_env' : 'ai_default_env' ] ?? '' );
		$modell = (string) ( $valg[ $rask ? 'ai_fast_default_model' : 'ai_default_model' ] ?? '' );
		if ( '' === $modell ) {
			return null;
		}
		if ( '' === $env || ! self::miljo( $env ) ) {
			// AI Engine bruker da det første miljøet.
			$alle = self::miljoer();
			if ( ! $alle ) {
				return null;
			}
			$env = $alle[0]['id'];
		}
		return array( $env, $modell );
	}

	/**
	 * Gjør et lagret valg om til miljø og modell.
	 *
	 * @param string $valg  '', '__rask' eller 'miljø::modell'. Eldre versjoner lagret bare modellnavnet.
	 * @return array|null array( 'env', 'type', 'modell', 'nokkel', 'miljonavn' )
	 */
	public static function loes( $valg ) {
		if ( ! self::er_aktiv() ) {
			return null;
		}
		$par = null;
		if ( self::RASK === $valg ) {
			$par = self::standardvalg( true );
			$par = $par ? $par : self::standardvalg( false );
		} elseif ( self::STANDARD === $valg ) {
			$par = self::standardvalg( false );
		} elseif ( false !== strpos( $valg, self::SKILLE ) ) {
			$par = explode( self::SKILLE, $valg, 2 );
		} else {
			// Fra versjon 1.1: bare modellnavn. Finn miljøet som har modellen.
			$onsket = (string) SKS_Innstillinger::hent( 'aie_miljo' );
			foreach ( self::miljoer() as $m ) {
				if ( ( '' === $onsket || $onsket === $m['id'] ) && isset( self::modeller( $m['id'] )[ $valg ] ) ) {
					$par = array( $m['id'], $valg );
					break;
				}
			}
			if ( ! $par && 0 === strpos( $valg, 'gemini' ) ) {
				foreach ( self::miljoer() as $m ) {
					if ( 'google' === $m['type'] ) {
						$par = array( $m['id'], $valg );
						break;
					}
				}
			}
		}
		if ( ! $par ) {
			return null;
		}
		$miljo = self::miljo( $par[0] );
		if ( ! $miljo ) {
			return null;
		}
		return array(
			'env'       => (string) $miljo['id'],
			'type'      => (string) $miljo['type'],
			'modell'    => (string) $par[1],
			'nokkel'    => trim( (string) ( $miljo['apikey'] ?? '' ) ),
			'miljonavn' => (string) ( $miljo['name'] ?? $miljo['id'] ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Kjøring gjennom AI Engine                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Kjører en tekstforespørsel gjennom AI Engine.
	 *
	 * @param array $motor Fra loes().
	 * @param array $a     system, tekst, filer (liste med array( sti, mime )), json, nettsok, tenkning, apne_sider.
	 * @return array Samme form som SKS_Gemini::generer().
	 */
	public static function generer( array $motor, array $a ) {
		$kjerne = self::kjerne();
		if ( ! $kjerne || ! class_exists( 'Meow_MWAI_Query_Text' ) ) {
			throw new Exception( __( 'AI Engine er ikke tilgjengelig.', 'virtuell-skolestab' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}
		$sporring = new Meow_MWAI_Query_Text( $a['tekst'] );
		$sporring->set_env_id( $motor['env'] );
		$sporring->set_model( $motor['modell'] );
		if ( method_exists( $sporring, 'set_scope' ) ) {
			$sporring->set_scope( 'virtuell-skolestab' );
		}
		if ( ! empty( $a['system'] ) ) {
			$sporring->set_instructions( $a['system'] );
		}
		foreach ( (array) ( $a['filer'] ?? array() ) as $fil ) {
			$sporring->add_file( Meow_MWAI_Query_DroppedFile::from_path( $fil['sti'], 'analysis', $fil['mime'] ) );
		}
		if ( ! empty( $a['json'] ) ) {
			$sporring->set_response_format( 'json' );
		}
		// Uten grense bruker AI Engine 4 096 tokens for Claude, som er for lite til et helt
		// saksframlegg. Vi ber om mer, men ikke mer enn modellen tåler.
		$maks = (int) apply_filters( 'sks_maks_svartokens', 32000, $motor );
		$info = self::modellinfo( $motor['env'], $motor['modell'] );
		if ( ! empty( $info['maxCompletionTokens'] ) ) {
			$maks = min( $maks, (int) $info['maxCompletionTokens'] );
		}
		if ( $maks > 0 && method_exists( $sporring, 'set_max_tokens' ) ) {
			$sporring->set_max_tokens( $maks );
		}
		// AI Engine sender ikke tenkenivået til Claude. Der legger vi inn adaptiv tenkning og
		// effort selv. For OpenAI og andre bruker AI Engine nivået modellen støtter nærmest.
		$claude = 'anthropic' === $motor['type'] && ! empty( $a['tenkning'] );
		if ( ! empty( $a['tenkning'] ) && ! $claude && method_exists( $sporring, 'set_reasoning' ) ) {
			try {
				$sporring->set_reasoning( $a['tenkning'] );
			} catch ( Throwable $e ) {
				unset( $e );
			}
		}
		if ( ! empty( $a['nettsok'] ) ) {
			$sporring->set_tools( array( 'web_search' ) );
		}
		$sporring = apply_filters( 'sks_ai_engine_sporring', $sporring, $motor, $a );

		$filter = null;
		if ( $claude ) {
			$innsats = (string) $a['tenkning'];
			$filter  = function ( $kropp ) use ( $innsats ) {
				if ( is_array( $kropp ) ) {
					$kropp['thinking']      = array( 'type' => 'adaptive' );
					$kropp['output_config'] = array_merge( is_array( $kropp['output_config'] ?? null ) ? $kropp['output_config'] : array(), array( 'effort' => $innsats ) );
					// Med tenkning godtar Claude ikke egne verdier for temperatur og sampling.
					unset( $kropp['temperature'], $kropp['top_p'], $kropp['top_k'] );
				}
				return $kropp;
			};
			add_filter( 'mwai_anthropic_body', $filter, 20 );
		}
		// AI Engine gir Claude nettsøk, men ikke verktøyet som åpner sidene. Det legges til her.
		$apne  = 'anthropic' === $motor['type'] && ! empty( $a['nettsok'] ) && ! empty( $a['apne_sider'] );
		$apnet = null;
		$egne  = array();
		if ( $apne ) {
			$apnet = array();
			$egne  = array(
				'mwai_anthropic_body' => function ( $kropp ) use ( $a ) {
					if ( is_array( $kropp ) ) {
						$kropp['tools'][] = array(
							'type'               => 'web_fetch_20250910',
							'name'               => 'web_fetch',
							'max_uses'           => (int) $a['apne_sider'],
							'max_content_tokens' => 40000,
						);
					}
					return $kropp;
				},
				// Rollene slår opp mange sider i én forespørsel og trenger mer enn de fem minuttene AI Engine gir.
				'http_request_args'   => function ( $args ) {
					$args['timeout'] = max( 900, (int) ( $args['timeout'] ?? 0 ) );
					return $args;
				},
				// AI Engine gir oss bare teksten. Her noterer vi hvilke sider som faktisk ble åpnet.
				'http_response'       => function ( $respons ) use ( &$apnet ) {
					$data = is_array( $respons ) ? json_decode( (string) wp_remote_retrieve_body( $respons ), true ) : null;
					foreach ( (array) ( $data['content'] ?? array() ) as $blokk ) {
						if ( 'web_fetch_tool_result' === ( $blokk['type'] ?? '' ) && 'web_fetch_result' === ( $blokk['content']['type'] ?? '' ) && ! empty( $blokk['content']['url'] ) ) {
							$apnet[] = (string) $blokk['content']['url'];
						}
					}
					return $respons;
				},
			);
			foreach ( $egne as $navn => $f ) {
				add_filter( $navn, $f, 21 );
			}
		}
		try {
			while ( true ) {
				try {
					$svar = $kjerne->run_query( $sporring );
					break;
				} catch ( Throwable $e ) {
					if ( $apne && preg_match( '/web_fetch/i', $e->getMessage() ) ) {
						// Modellen eller kontoen kan ikke åpne sider. Da får rollen klare seg med søket.
						remove_filter( 'mwai_anthropic_body', $egne['mwai_anthropic_body'], 21 );
						$apne = false;
						continue;
					}
					// Eldre Claude-modeller kjenner ikke effort eller adaptiv tenkning. Da prøver vi uten.
					if ( $filter && preg_match( '/effort|thinking|output_config|adaptive/i', $e->getMessage() ) ) {
						remove_filter( 'mwai_anthropic_body', $filter, 20 );
						$filter = null;
						continue;
					}
					throw $e;
				}
			}
		} catch ( Throwable $e ) {
			throw new Exception( sprintf( __( 'AI Engine (%1$s, %2$s): %3$s', 'virtuell-skolestab' ), $motor['miljonavn'], $motor['modell'], wp_strip_all_tags( $e->getMessage() ) ) );
		} finally {
			if ( $filter ) {
				remove_filter( 'mwai_anthropic_body', $filter, 20 );
			}
			foreach ( $egne as $navn => $f ) {
				remove_filter( $navn, $f, 21 );
			}
		}
		$tekst = is_string( $svar->result ?? null ) ? $svar->result : '';
		if ( '' === trim( $tekst ) ) {
			throw new Exception( sprintf( __( 'AI Engine ga et tomt svar fra %s.', 'virtuell-skolestab' ), $motor['modell'] ) );
		}
		$bruk = is_array( $svar->usage ?? null ) ? $svar->usage : array();
		return array(
			'tekst'    => $tekst,
			'kilder'   => array(),
			'apnet'    => null === $apnet ? null : array_values( array_unique( $apnet ) ),
			'avkortet' => ! empty( $svar->truncated ),
			'modell'   => ! empty( $svar->model ) ? (string) $svar->model : $motor['modell'],
			'bruk'     => array(
				'inn'    => (int) ( $bruk['prompt_tokens'] ?? 0 ),
				'ut'     => (int) ( $bruk['completion_tokens'] ?? 0 ),
				'tenk'   => 0,
				'sok'    => 0,
				'bufret' => (int) ( $bruk['cached_tokens'] ?? 0 ),
			),
		);
	}
}
