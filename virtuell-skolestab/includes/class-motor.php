<?php
/**
 * Velger hvilken motor og modell skolesjefen og rådgiverne bruker, og sender forespørselen.
 *
 * Modellene og nøklene hentes alltid fra AI Engine:
 * - Google-miljø: Gemini direkte med nøkkelen fra AI Engine (filopplasting, nettsøk og JSON-skjema).
 * - Alle andre miljøer (OpenAI, Anthropic …): gjennom AI Engines spørre-API.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Motor {

	/**
	 * Motoren for skolesjefen («skolesjef») eller rådgiverne og kontrollørene («radgiver»).
	 *
	 * @return array kilde (gemini|ai-engine|feil), env, type, modell, nokkel, miljonavn, feil
	 */
	public static function for( $hvem ) {
		$hvem  = 'skolesjef' === $hvem ? 'skolesjef' : 'radgiver';
		$innst = SKS_Innstillinger::alle();

		if ( ! SKS_AI_Engine::er_aktiv() ) {
			return array(
				'kilde' => 'feil',
				'feil'  => __( 'Skolestaben bruker modellene i AI Engine, men AI Engine er ikke aktivert.', 'virtuell-skolestab' ),
			);
		}
		$m = SKS_AI_Engine::loes( (string) $innst[ 'aie_modell_' . $hvem ] );
		if ( ! $m ) {
			return array(
				'kilde' => 'feil',
				'feil'  => __( 'Fant ikke modellen eller miljøet i AI Engine. Velg modell på nytt under Innstillinger → Virtuell skolestab.', 'virtuell-skolestab' ),
			);
		}
		$m['kilde'] = 'google' === $m['type'] ? 'gemini' : 'ai-engine';
		return $m;
	}

	/**
	 * Hva som mangler før staben kan arbeide, eller tom tekst.
	 */
	public static function feil() {
		foreach ( array( 'skolesjef', 'radgiver' ) as $hvem ) {
			$m = self::for( $hvem );
			if ( 'feil' === $m['kilde'] ) {
				return $m['feil'];
			}
			if ( '' === $m['modell'] ) {
				return __( 'Ingen modell er valgt. Velg modell under Innstillinger → Virtuell skolestab.', 'virtuell-skolestab' );
			}
			$uten_nokkel_ok = in_array( $m['type'], array( 'custom', 'ollama' ), true );
			if ( '' === $m['nokkel'] && ! $uten_nokkel_ok ) {
				return sprintf( __( 'Miljøet «%s» i AI Engine har ingen API-nøkkel. Legg den inn under AI Engine → Settings → AI Environments.', 'virtuell-skolestab' ), $m['miljonavn'] );
			}
		}
		return '';
	}

	/**
	 * For eksempel «gemini-4-argon (Google, AI Engine-miljøet «Gemini»)».
	 */
	public static function beskriv( $hvem ) {
		$m = self::for( $hvem );
		if ( 'feil' === $m['kilde'] ) {
			return $m['feil'];
		}
		return sprintf(
			/* translators: 1: modell, 2: leverandør, 3: miljø */
			__( '%1$s (%2$s, AI Engine-miljøet «%3$s»)', 'virtuell-skolestab' ),
			$m['modell'],
			SKS_AI_Engine::TYPENAVN[ $m['type'] ] ?? $m['type'],
			$m['miljonavn']
		);
	}

	/**
	 * Sender en forespørsel for saken.
	 *
	 * @param int    $id   Saken.
	 * @param string $hvem skolesjef eller radgiver.
	 * @param array  $a    system, deler (array( 'text' => … ) eller array( 'dokument' => indeks );
	 *                     tekst merket 'felles' => true er likt for alle forespørslene i saken og
	 *                     legges først, slik at leverandøren kan bufre det), json_skjema, nettsok, tenkning,
	 *                     apne_sider (hvor mange nettsider modellen kan åpne; 0 betyr at den bare kan søke).
	 */
	public static function generer( $id, $hvem, array $a ) {
		$m = self::for( $hvem );
		if ( 'feil' === $m['kilde'] ) {
			throw new Exception( $m['feil'] );
		}
		$dokumenter = SKS_Sak::dokumenter( $id );

		if ( 'gemini' === $m['kilde'] ) {
			$filer = null;
			$deler = array();
			foreach ( $a['deler'] as $del ) {
				if ( isset( $del['dokument'] ) ) {
					$filer = null === $filer ? SKS_Sak::gemini_filer( $id, $m['nokkel'] ) : $filer;
					if ( isset( $filer[ $del['dokument'] ] ) ) {
						$deler[] = array(
							'fileData' => array(
								'mimeType' => $filer[ $del['dokument'] ]['mime'],
								'fileUri'  => $filer[ $del['dokument'] ]['uri'],
							),
						);
					}
				} else {
					$deler[] = array( 'text' => $del['text'] );
				}
			}
			$svar = ( new SKS_Gemini( $m['nokkel'] ) )->generer(
				array(
					'modell'      => $m['modell'],
					// Gemini har ikke noe nivå over «high».
					'tenkning'    => 'max' === ( $a['tenkning'] ?? '' ) ? 'high' : ( $a['tenkning'] ?? '' ),
					'system'      => $a['system'] ?? '',
					'deler'       => $deler,
					'json_skjema' => $a['json_skjema'] ?? null,
					'nettsok'     => ! empty( $a['nettsok'] ),
					'apne_sider'  => ! empty( $a['nettsok'] ) ? (int) ( $a['apne_sider'] ?? 0 ) : 0,
				)
			);
			$svar['motor'] = $m;
			return $svar;
		}

		// AI Engine: felles tekst i systeminstruksen (som AI Engine bufrer hos Anthropic, og
		// som kommer først hos OpenAI), resten i meldingen, PDF-er og bilder som vedlegg.
		$system = (string) ( $a['system'] ?? '' );
		$tekst  = '';
		$filer  = array();
		foreach ( $a['deler'] as $del ) {
			if ( isset( $del['dokument'] ) ) {
				$dok = $dokumenter[ $del['dokument'] ] ?? null;
				if ( $dok ) {
					$filer[] = array(
						'sti'  => SKS_Sak::sti( $id, 'kilder/' . $dok['fil'] ),
						'mime' => $dok['mime'],
					);
				}
			} elseif ( ! empty( $del['felles'] ) ) {
				$system .= $del['text'];
			} else {
				$tekst .= $del['text'];
			}
		}
		if ( ! empty( $a['json_skjema'] ) ) {
			$tekst .= "\n\nSvar bare med gyldig JSON, uten kodeblokk og uten tekst før eller etter. JSON-en skal følge dette skjemaet:\n"
				. wp_json_encode( $a['json_skjema'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) . "\n";
		}
		$svar          = SKS_AI_Engine::generer(
			$m,
			array(
				'system'   => $system,
				'tekst'    => '' !== trim( $tekst ) ? $tekst : __( 'Løs oppgaven over.', 'virtuell-skolestab' ),
				'filer'    => $filer,
				'json'     => ! empty( $a['json_skjema'] ),
				'nettsok'  => ! empty( $a['nettsok'] ) && empty( $a['json_skjema'] ),
				'apne_sider' => ! empty( $a['nettsok'] ) ? (int) ( $a['apne_sider'] ?? 0 ) : 0,
				'tenkning' => $a['tenkning'] ?? '',
			)
		);
		$svar['motor'] = $m;
		return $svar;
	}
}
