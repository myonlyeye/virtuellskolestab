<?php
/**
 * Klient for Gemini-API-et (generateContent og Files API) uten eksterne bibliotek.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Gemini {

	/** @var string */
	private $nokkel;

	/** @var string */
	private $base;

	public function __construct( $nokkel = null ) {
		$this->nokkel = null === $nokkel ? SKS_Innstillinger::api_nokkel() : $nokkel;
		$base         = defined( 'SKS_GEMINI_BASE_URL' ) ? SKS_GEMINI_BASE_URL : 'https://generativelanguage.googleapis.com';
		$this->base   = rtrim( apply_filters( 'sks_gemini_base_url', $base ), '/' );
	}

	/**
	 * Genererer tekst.
	 *
	 * @param array $a {
	 *   modell, system, deler (liste med Gemini-parts), json_skjema (array|null),
	 *   nettsok (bool), apne_sider (int), tenkning ('', low, medium, high), maks_tokens (int|null)
	 * }
	 * @return array{tekst:string,kilder:array,bruk:array,avkortet:bool,modell:string}
	 * @throws Exception Ved feil fra API-et.
	 */
	public function generer( array $a ) {
		if ( '' === trim( (string) $this->nokkel ) ) {
			throw new Exception( SKS_Innstillinger::mangler_nokkel_tekst() );
		}
		$modell = preg_replace( '#^models/#', '', $a['modell'] );

		$kropp = array(
			'contents'         => array(
				array(
					'role'  => 'user',
					'parts' => array_values( $a['deler'] ),
				),
			),
			'generationConfig' => array(),
		);
		if ( ! empty( $a['system'] ) ) {
			$kropp['systemInstruction'] = array( 'parts' => array( array( 'text' => $a['system'] ) ) );
		}
		if ( ! empty( $a['tenkning'] ) ) {
			$kropp['generationConfig']['thinkingConfig'] = array( 'thinkingLevel' => $a['tenkning'] );
		}
		if ( ! empty( $a['maks_tokens'] ) ) {
			$kropp['generationConfig']['maxOutputTokens'] = (int) $a['maks_tokens'];
		}
		if ( ! empty( $a['json_skjema'] ) ) {
			$kropp['generationConfig']['responseMimeType']   = 'application/json';
			$kropp['generationConfig']['responseJsonSchema'] = $a['json_skjema'];
		}
		if ( ! empty( $a['nettsok'] ) ) {
			$kropp['tools'] = array( array( 'googleSearch' => new stdClass() ) );
			// Søket gir bare utdrag. Roller som bygger på ordlyden, må kunne åpne sidene og lese dem.
			if ( ! empty( $a['apne_sider'] ) ) {
				$kropp['tools'][] = array( 'urlContext' => new stdClass() );
			}
		}
		// Be Google om ikke å lagre forespørslene.
		$kropp['store'] = false;
		if ( empty( $kropp['generationConfig'] ) ) {
			unset( $kropp['generationConfig'] );
		}
		$kropp = apply_filters( 'sks_gemini_foresporsel', $kropp, $a );

		$url  = $this->base . '/v1beta/models/' . rawurlencode( $modell ) . ':generateContent';
		$svar = $this->post_json_med_reserver( $url, $kropp );

		return $this->tolk_svar( $svar, $modell );
	}

	/**
	 * Sender forespørselen. Hvis API-et avviser et felt det ikke kjenner (for eksempel
	 * store, tenkenivå eller JSON-skjema på en eldre modell), prøver vi igjen uten feltet.
	 */
	private function post_json_med_reserver( $url, array $kropp ) {
		$uten_apning = function ( &$k ) {
			$k['tools'] = array_slice( (array) ( $k['tools'] ?? array() ), 0, 1 );
		};
		$reserver = array(
			'url_context'        => $uten_apning,
			'urlContext'         => $uten_apning,
			'store'              => function ( &$k ) {
				unset( $k['store'] );
			},
			'thinking'           => function ( &$k ) {
				unset( $k['generationConfig']['thinkingConfig'] );
			},
			'responseJsonSchema' => function ( &$k ) {
				unset( $k['generationConfig']['responseJsonSchema'] );
			},
			'response_json_schema' => function ( &$k ) {
				unset( $k['generationConfig']['responseJsonSchema'] );
			},
		);
		for ( $forsok = 0; $forsok < 5; $forsok++ ) {
			try {
				return $this->post_json( $url, $kropp );
			} catch ( SKS_Gemini_Feil $e ) {
				if ( 400 !== $e->status ) {
					throw $e;
				}
				$fant = false;
				foreach ( $reserver as $ord => $fjern ) {
					if ( false !== stripos( $e->getMessage(), $ord ) ) {
						$fjern( $kropp );
						unset( $reserver[ $ord ] );
						$fant = true;
						break;
					}
				}
				if ( ! $fant ) {
					throw $e;
				}
			}
		}
		throw new Exception( 'Gemini avviste forespørselen.' );
	}

	/**
	 * POST med JSON og nye forsøk ved kvotefeil og serverfeil.
	 */
	private function post_json( $url, $kropp ) {
		$ventetider = apply_filters( 'sks_gemini_ventetider', array( 5, 20, 45 ) );
		$forsok     = 0;
		while ( true ) {
			$svar = wp_remote_post(
				$url,
				array(
					'timeout' => apply_filters( 'sks_gemini_timeout', 600 ),
					'headers' => array(
						'Content-Type'   => 'application/json',
						'x-goog-api-key' => $this->nokkel,
					),
					'body'    => wp_json_encode( $kropp, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ),
				)
			);
			if ( is_wp_error( $svar ) ) {
				if ( $forsok < count( $ventetider ) ) {
					sleep( $ventetider[ $forsok++ ] );
					continue;
				}
				throw new Exception( sprintf( __( 'Fikk ikke kontakt med Gemini: %s', 'virtuell-skolestab' ), $svar->get_error_message() ) );
			}
			$kode = (int) wp_remote_retrieve_response_code( $svar );
			$data = json_decode( wp_remote_retrieve_body( $svar ), true );
			if ( $kode >= 200 && $kode < 300 ) {
				return is_array( $data ) ? $data : array();
			}
			$melding = isset( $data['error']['message'] ) ? $data['error']['message'] : wp_remote_retrieve_body( $svar );
			if ( in_array( $kode, array( 429, 500, 502, 503, 504 ), true ) && $forsok < count( $ventetider ) ) {
				$vent = $ventetider[ $forsok++ ];
				$etter = (int) wp_remote_retrieve_header( $svar, 'retry-after' );
				if ( $etter > 0 && $etter <= 120 ) {
					$vent = $etter;
				}
				sleep( $vent );
				continue;
			}
			throw new SKS_Gemini_Feil( self::forklar( $kode, $melding ), $kode );
		}
	}

	private static function forklar( $kode, $melding ) {
		$melding = wp_strip_all_tags( (string) $melding );
		if ( 429 === $kode ) {
			return sprintf( __( 'Gemini-kvoten er brukt opp for øyeblikket (429). Vent litt, eller senk antallet rådgivere som arbeider samtidig. Melding: %s', 'virtuell-skolestab' ), $melding );
		}
		if ( 400 === $kode && false !== stripos( $melding, 'api key' ) ) {
			return __( 'Gemini godtok ikke API-nøkkelen. Kontroller nøkkelen i innstillingene.', 'virtuell-skolestab' );
		}
		if ( 404 === $kode ) {
			return sprintf( __( 'Fant ikke modellen. Kontroller modellnavnet i innstillingene. Melding: %s', 'virtuell-skolestab' ), $melding );
		}
		return sprintf( __( 'Gemini svarte med feil %1$d: %2$s', 'virtuell-skolestab' ), $kode, $melding );
	}

	private function tolk_svar( array $data, $modell ) {
		if ( empty( $data['candidates'][0] ) ) {
			$grunn = isset( $data['promptFeedback']['blockReason'] ) ? $data['promptFeedback']['blockReason'] : 'ukjent';
			throw new Exception( sprintf( __( 'Gemini ga ikke noe svar (grunn: %s).', 'virtuell-skolestab' ), $grunn ) );
		}
		$kandidat = $data['candidates'][0];
		$tekst    = '';
		if ( ! empty( $kandidat['content']['parts'] ) ) {
			foreach ( $kandidat['content']['parts'] as $del ) {
				if ( ! empty( $del['thought'] ) ) {
					continue;
				}
				if ( isset( $del['text'] ) ) {
					$tekst .= $del['text'];
				}
			}
		}
		$slutt = isset( $kandidat['finishReason'] ) ? $kandidat['finishReason'] : '';
		if ( '' === trim( $tekst ) ) {
			throw new Exception( sprintf( __( 'Gemini ga et tomt svar (finishReason: %s).', 'virtuell-skolestab' ), $slutt ? $slutt : 'ukjent' ) );
		}

		$kilder = array();
		if ( ! empty( $kandidat['groundingMetadata']['groundingChunks'] ) ) {
			foreach ( $kandidat['groundingMetadata']['groundingChunks'] as $bit ) {
				if ( ! empty( $bit['web']['uri'] ) ) {
					$kilder[ $bit['web']['uri'] ] = array(
						'uri'   => $bit['web']['uri'],
						'tittel' => isset( $bit['web']['title'] ) ? $bit['web']['title'] : $bit['web']['uri'],
					);
				}
			}
		}
		// Sidene modellen faktisk fikk åpnet, slik Google oppgir dem.
		$apnet = array();
		foreach ( (array) ( $kandidat['urlContextMetadata']['urlMetadata'] ?? array() ) as $side ) {
			if ( ! empty( $side['retrievedUrl'] ) && 'URL_RETRIEVAL_STATUS_SUCCESS' === ( $side['urlRetrievalStatus'] ?? '' ) ) {
				$apnet[] = $side['retrievedUrl'];
			}
		}
		$bruk = isset( $data['usageMetadata'] ) ? $data['usageMetadata'] : array();
		return array(
			'tekst'    => $tekst,
			'kilder'   => array_values( $kilder ),
			'apnet'    => array_values( array_unique( $apnet ) ),
			'avkortet' => 'MAX_TOKENS' === $slutt,
			'modell'   => isset( $data['modelVersion'] ) ? $data['modelVersion'] : $modell,
			'bruk'     => array(
				'inn'   => (int) ( $bruk['promptTokenCount'] ?? 0 ),
				'ut'    => (int) ( $bruk['candidatesTokenCount'] ?? 0 ),
				'tenk'  => (int) ( $bruk['thoughtsTokenCount'] ?? 0 ),
				'sok'   => isset( $kandidat['groundingMetadata']['webSearchQueries'] ) ? count( (array) $kandidat['groundingMetadata']['webSearchQueries'] ) : 0,
				'bufret' => (int) ( $bruk['cachedContentTokenCount'] ?? 0 ),
			),
		);
	}

	/**
	 * Tolker et JSON-svar robust, også når modellen har pakket det inn i kodeblokk.
	 */
	public static function tolk_json( $tekst ) {
		$tekst = trim( $tekst );
		$tekst = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $tekst );
		$data  = json_decode( $tekst, true );
		if ( is_array( $data ) ) {
			return $data;
		}
		$start = strpos( $tekst, '{' );
		$slutt = strrpos( $tekst, '}' );
		if ( false !== $start && false !== $slutt && $slutt > $start ) {
			$data = json_decode( substr( $tekst, $start, $slutt - $start + 1 ), true );
			if ( is_array( $data ) ) {
				return $data;
			}
		}
		throw new Exception( __( 'Skolesjefen svarte ikke i det formatet som var bedt om. Prøv steget på nytt.', 'virtuell-skolestab' ) );
	}

	/**
	 * Laster opp en fil til Gemini Files API og venter til den er klar.
	 *
	 * @return array{uri:string,name:string,mime:string}
	 */
	public function last_opp_fil( $sti, $mime, $visningsnavn ) {
		$storrelse = filesize( $sti );
		$start     = wp_remote_post(
			$this->base . '/upload/v1beta/files',
			array(
				'timeout' => 60,
				'headers' => array(
					'x-goog-api-key'                      => $this->nokkel,
					'X-Goog-Upload-Protocol'              => 'resumable',
					'X-Goog-Upload-Command'               => 'start',
					'X-Goog-Upload-Header-Content-Length' => (string) $storrelse,
					'X-Goog-Upload-Header-Content-Type'   => $mime,
					'Content-Type'                        => 'application/json',
				),
				'body'    => wp_json_encode( array( 'file' => array( 'display_name' => mb_substr( $visningsnavn, 0, 120 ) ) ) ),
			)
		);
		if ( is_wp_error( $start ) ) {
			throw new Exception( sprintf( __( 'Opplasting til Gemini feilet: %s', 'virtuell-skolestab' ), $start->get_error_message() ) );
		}
		$opplastings_url = wp_remote_retrieve_header( $start, 'x-goog-upload-url' );
		if ( ! $opplastings_url ) {
			$data = json_decode( wp_remote_retrieve_body( $start ), true );
			$msg  = isset( $data['error']['message'] ) ? $data['error']['message'] : wp_remote_retrieve_response_code( $start );
			throw new Exception( sprintf( __( 'Gemini tok ikke imot filen: %s', 'virtuell-skolestab' ), $msg ) );
		}
		$svar = wp_remote_post(
			$opplastings_url,
			array(
				'timeout' => 300,
				'headers' => array(
					'Content-Length'        => (string) $storrelse,
					'X-Goog-Upload-Offset'  => '0',
					'X-Goog-Upload-Command' => 'upload, finalize',
				),
				'body'    => file_get_contents( $sti ), // phpcs:ignore WordPress.WP.AlternativeFunctions
			)
		);
		if ( is_wp_error( $svar ) ) {
			throw new Exception( sprintf( __( 'Opplasting til Gemini feilet: %s', 'virtuell-skolestab' ), $svar->get_error_message() ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $svar ), true );
		if ( empty( $data['file']['uri'] ) ) {
			$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : wp_remote_retrieve_body( $svar );
			throw new Exception( sprintf( __( 'Gemini tok ikke imot filen: %s', 'virtuell-skolestab' ), $msg ) );
		}
		$fil = $data['file'];

		// Vent til filen er behandlet.
		$frist = time() + 120;
		while ( isset( $fil['state'] ) && 'PROCESSING' === $fil['state'] && time() < $frist ) {
			sleep( 2 );
			$sjekk = wp_remote_get(
				$this->base . '/v1beta/' . $fil['name'],
				array(
					'timeout' => 30,
					'headers' => array( 'x-goog-api-key' => $this->nokkel ),
				)
			);
			if ( ! is_wp_error( $sjekk ) ) {
				$ny = json_decode( wp_remote_retrieve_body( $sjekk ), true );
				if ( is_array( $ny ) && isset( $ny['state'] ) ) {
					$fil = array_merge( $fil, $ny );
				}
			}
		}
		if ( isset( $fil['state'] ) && 'FAILED' === $fil['state'] ) {
			throw new Exception( sprintf( __( 'Gemini klarte ikke å lese filen %s.', 'virtuell-skolestab' ), $visningsnavn ) );
		}
		return array(
			'uri'  => $fil['uri'],
			'name' => $fil['name'],
			'mime' => isset( $fil['mimeType'] ) ? $fil['mimeType'] : $mime,
		);
	}

	public function slett_fil( $navn ) {
		if ( ! $navn || ! $this->nokkel ) {
			return;
		}
		wp_remote_request(
			$this->base . '/v1beta/' . $navn,
			array(
				'method'   => 'DELETE',
				'timeout'  => 10,
				'blocking' => false,
				'headers'  => array( 'x-goog-api-key' => $this->nokkel ),
			)
		);
	}

	/**
	 * Lister modeller som støtter generateContent.
	 */
	public function modeller() {
		$svar = wp_remote_get(
			$this->base . '/v1beta/models?pageSize=200',
			array(
				'timeout' => 20,
				'headers' => array( 'x-goog-api-key' => $this->nokkel ),
			)
		);
		if ( is_wp_error( $svar ) ) {
			throw new Exception( $svar->get_error_message() );
		}
		$kode = (int) wp_remote_retrieve_response_code( $svar );
		$data = json_decode( wp_remote_retrieve_body( $svar ), true );
		if ( 200 !== $kode ) {
			$melding = isset( $data['error']['message'] ) ? $data['error']['message'] : (string) $kode;
			throw new Exception( self::forklar( $kode, $melding ) );
		}
		$ut = array();
		foreach ( (array) ( $data['models'] ?? array() ) as $m ) {
			if ( in_array( 'generateContent', (array) ( $m['supportedGenerationMethods'] ?? array() ), true ) ) {
				$ut[] = preg_replace( '#^models/#', '', $m['name'] );
			}
		}
		return $ut;
	}
}

class SKS_Gemini_Feil extends Exception {
	/** @var int */
	public $status;

	public function __construct( $melding, $status ) {
		parent::__construct( $melding );
		$this->status = (int) $status;
	}
}
