<?php
/**
 * Innstillinger: modeller og tenkenivå fra AI Engine, nettsøk, tilgang og opprydding.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Innstillinger {

	const VALG = 'sks_innstillinger';

	public static function standard() {
		return array(
			'aie_modell_skolesjef' => '',
			'aie_modell_radgiver' => '',
			'tenkning_skolesjef'  => 'high',
			'tenkning_radgiver'   => 'medium',
			'nettsok'             => 1,
			'maks_radgivere'      => 5,
			'parallelle'          => 4,
			'rettighet'           => 'edit_posts',
			'slett_etter_dager'   => 30,
			'maks_filstorrelse'   => 30,
			'maks_filer'          => 20,
			'stopp_etter_plan'    => 1,
			'gjester'             => 0,
			'gjest_saker_per_dogn' => 3,
		);
	}

	public static function alle() {
		$lagret = get_option( self::VALG, array() );
		return wp_parse_args( is_array( $lagret ) ? $lagret : array(), self::standard() );
	}

	public static function hent( $nokkel ) {
		$alle = self::alle();
		return isset( $alle[ $nokkel ] ) ? $alle[ $nokkel ] : null;
	}

	/**
	 * Gemini-nøkkelen fra AI Engine som brukes når en Google-modell kjøres direkte mot Gemini.
	 */
	public static function api_nokkel() {
		foreach ( array( 'skolesjef', 'radgiver' ) as $hvem ) {
			$m = SKS_Motor::for( $hvem );
			if ( 'gemini' === $m['kilde'] && '' !== $m['nokkel'] ) {
				return $m['nokkel'];
			}
		}
		return '';
	}

	/** Tenkenivåene i innstillingene. Motoren oversetter dem for hver leverandør. */
	public static function tenkenivaer() {
		return array(
			''       => __( 'Modellens standard', 'virtuell-skolestab' ),
			'low'    => __( 'Lav', 'virtuell-skolestab' ),
			'medium' => __( 'Middels', 'virtuell-skolestab' ),
			'high'   => __( 'Høy', 'virtuell-skolestab' ),
			'max'    => __( 'Maks', 'virtuell-skolestab' ),
		);
	}

	/**
	 * Modellnavnet for skolesjefen («skolesjef») eller rådgiverne («radgiver»).
	 */
	public static function modell( $hvem ) {
		$m = SKS_Motor::for( $hvem );
		return $m['modell'] ?? '';
	}

	public static function mangler_nokkel_tekst() {
		$feil = SKS_Motor::feil();
		return '' !== $feil ? $feil : __( 'Modellen er ikke satt opp i AI Engine.', 'virtuell-skolestab' );
	}

	public static function har_nokkel() {
		return '' === SKS_Motor::feil();
	}

	/**
	 * Kan den som besøker siden bruke staben? Innloggede brukere trenger rettigheten i
	 * innstillingene. Besøkende som ikke er logget inn, slipper til når det er slått på.
	 */
	public static function kan_bruke() {
		if ( is_user_logged_in() ) {
			return current_user_can( self::hent( 'rettighet' ) );
		}
		return (bool) self::hent( 'gjester' );
	}

	public static function meny() {
		add_options_page(
			__( 'Virtuell skolestab', 'virtuell-skolestab' ),
			__( 'Virtuell skolestab', 'virtuell-skolestab' ),
			'manage_options',
			'virtuell-skolestab',
			array( __CLASS__, 'side' )
		);
	}

	public static function registrer() {
		register_setting(
			'sks_innstillinger_gruppe',
			self::VALG,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'rens' ),
				'default'           => self::standard(),
			)
		);
	}

	public static function rens( $inn ) {
		$ut     = self::standard();
		$inn    = is_array( $inn ) ? $inn : array();

		// Felt som ikke vises (for eksempel når AI Engine mangler miljøer), beholder verdien de har.
		$gammel = self::alle();
		foreach ( array( 'aie_modell_skolesjef', 'aie_modell_radgiver' ) as $felt ) {
			$verdi       = isset( $inn[ $felt ] ) ? (string) $inn[ $felt ] : (string) $gammel[ $felt ];
			$ut[ $felt ] = SKS_AI_Engine::RASK === $verdi ? $verdi : preg_replace( '/[^a-z0-9.\-_\/:@]/i', '', $verdi );
		}
		foreach ( array( 'tenkning_skolesjef', 'tenkning_radgiver' ) as $felt ) {
			$verdi       = isset( $inn[ $felt ] ) ? (string) $inn[ $felt ] : (string) $gammel[ $felt ];
			$ut[ $felt ] = array_key_exists( $verdi, self::tenkenivaer() ) ? $verdi : $ut[ $felt ];
		}
		$ut['nettsok']           = empty( $inn['nettsok'] ) ? 0 : 1;
		$ut['maks_radgivere']    = max( 1, min( 11, (int) ( $inn['maks_radgivere'] ?? 5 ) ) );
		$ut['parallelle']        = max( 1, min( 11, (int) ( $inn['parallelle'] ?? 4 ) ) );
		$ut['slett_etter_dager'] = max( 0, min( 3650, (int) ( $inn['slett_etter_dager'] ?? 30 ) ) );
		$ut['maks_filstorrelse'] = max( 1, min( 400, (int) ( $inn['maks_filstorrelse'] ?? 30 ) ) );
		$ut['maks_filer']        = max( 1, min( 50, (int) ( $inn['maks_filer'] ?? 20 ) ) );
		$ut['stopp_etter_plan']  = empty( $inn['stopp_etter_plan'] ) ? 0 : 1;
		$ut['gjester']           = empty( $inn['gjester'] ) ? 0 : 1;
		$ut['gjest_saker_per_dogn'] = max( 0, min( 100, (int) ( $inn['gjest_saker_per_dogn'] ?? 3 ) ) );
		$rettighet               = isset( $inn['rettighet'] ) ? sanitize_key( $inn['rettighet'] ) : 'edit_posts';
		$ut['rettighet']         = in_array( $rettighet, array_keys( self::rettigheter() ), true ) ? $rettighet : 'edit_posts';
		return $ut;
	}

	public static function rettigheter() {
		return array(
			'read'           => __( 'Alle innloggede brukere (read)', 'virtuell-skolestab' ),
			'edit_posts'     => __( 'Bidragsytere og oppover (edit_posts)', 'virtuell-skolestab' ),
			'publish_posts'  => __( 'Forfattere og oppover (publish_posts)', 'virtuell-skolestab' ),
			'edit_pages'     => __( 'Redaktører og oppover (edit_pages)', 'virtuell-skolestab' ),
			'manage_options' => __( 'Bare administratorer (manage_options)', 'virtuell-skolestab' ),
		);
	}

	public static function side() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$v       = self::alle();
		$navn    = self::VALG;
		wp_enqueue_script( 'wp-api-fetch' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Virtuell skolestab', 'virtuell-skolestab' ); ?></h1>
			<p><?php esc_html_e( 'Skolesjefen og rådgiverne bruker modellene og API-nøklene som er satt opp i AI Engine (Google, OpenAI, Anthropic og andre). Legg blokken «Virtuell skolestab» på en side for å ta den i bruk, eller bruk kortkoden [virtuell_skolestab].', 'virtuell-skolestab' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'sks_innstillinger_gruppe' ); ?>
				<?php self::ai_engine_seksjon( $v, $navn ); ?>

				<h2><?php esc_html_e( 'Staben', 'virtuell-skolestab' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="sks-maks"><?php esc_html_e( 'Høyst antall rådgivere per sak', 'virtuell-skolestab' ); ?></label></th>
						<td><input type="number" id="sks-maks" min="1" max="11" name="<?php echo esc_attr( $navn ); ?>[maks_radgivere]" value="<?php echo esc_attr( $v['maks_radgivere'] ); ?>"> <span class="description"><?php esc_html_e( 'Gjelder når skolesjefen velger selv. Tre gode notater er bedre enn sju tynne.', 'virtuell-skolestab' ); ?></span></td>
					</tr>
					<tr>
						<th scope="row"><label for="sks-par"><?php esc_html_e( 'Rådgivere som arbeider samtidig', 'virtuell-skolestab' ); ?></label></th>
						<td><input type="number" id="sks-par" min="1" max="11" name="<?php echo esc_attr( $navn ); ?>[parallelle]" value="<?php echo esc_attr( $v['parallelle'] ); ?>"> <span class="description"><?php esc_html_e( 'Senk tallet hvis du får feil om kvoter (429) eller serveren blir treg.', 'virtuell-skolestab' ); ?></span></td>
					</tr>
				</table>

				<?php self::arbeidsgang_seksjon( $v, $navn ); ?>

				<h2><?php esc_html_e( 'Tilgang og lagring', 'virtuell-skolestab' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="sks-rett"><?php esc_html_e( 'Hvem kan bruke staben', 'virtuell-skolestab' ); ?></label></th>
						<td><select id="sks-rett" name="<?php echo esc_attr( $navn ); ?>[rettighet]">
							<?php foreach ( self::rettigheter() as $kap => $tekst ) : ?>
								<option value="<?php echo esc_attr( $kap ); ?>" <?php selected( $v['rettighet'], $kap ); ?>><?php echo esc_html( $tekst ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Besøkende uten innlogging', 'virtuell-skolestab' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $navn ); ?>[gjester]" value="1" <?php checked( $v['gjester'] ); ?>> <?php esc_html_e( 'La besøkende som ikke er logget inn, bruke staben', 'virtuell-skolestab' ); ?></label>
							<p><label><?php esc_html_e( 'Høyst antall nye saker per besøkende per døgn:', 'virtuell-skolestab' ); ?> <input type="number" min="0" max="100" name="<?php echo esc_attr( $navn ); ?>[gjest_saker_per_dogn]" value="<?php echo esc_attr( $v['gjest_saker_per_dogn'] ); ?>"></label> <span class="description"><?php esc_html_e( '0 betyr ingen grense.', 'virtuell-skolestab' ); ?></span></p>
							<p class="description"><?php esc_html_e( 'Besøkende bruker modellene og API-nøklene i AI Engine. Sakene deres knyttes til nettleseren med en informasjonskapsel, slik at ingen andre ser dem, og slettes etter tiden som er satt under. Grensen gjelder både per nettleser og per IP-adresse.', 'virtuell-skolestab' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sks-fil"><?php esc_html_e( 'Største fil (MB)', 'virtuell-skolestab' ); ?></label></th>
						<td><input type="number" id="sks-fil" min="1" max="400" name="<?php echo esc_attr( $navn ); ?>[maks_filstorrelse]" value="<?php echo esc_attr( $v['maks_filstorrelse'] ); ?>">
							<?php esc_html_e( 'Høyst antall filer per sak:', 'virtuell-skolestab' ); ?> <input type="number" min="1" max="50" name="<?php echo esc_attr( $navn ); ?>[maks_filer]" value="<?php echo esc_attr( $v['maks_filer'] ); ?>">
							<p class="description"><?php printf( esc_html__( 'Serveren tillater nå opplastinger på inntil %s.', 'virtuell-skolestab' ), esc_html( size_format( wp_max_upload_size() ) ) ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="sks-slett"><?php esc_html_e( 'Slett saker etter (dager)', 'virtuell-skolestab' ); ?></label></th>
						<td><input type="number" id="sks-slett" min="0" max="3650" name="<?php echo esc_attr( $navn ); ?>[slett_etter_dager]" value="<?php echo esc_attr( $v['slett_etter_dager'] ); ?>"> <span class="description"><?php esc_html_e( '0 betyr at sakene aldri slettes automatisk.', 'virtuell-skolestab' ); ?></span></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<script>
		( function () {
			var knapp = document.getElementById( 'sks-test' );
			if ( ! knapp ) {
				return;
			}
			var svar = document.getElementById( 'sks-test-svar' );
			knapp.addEventListener( 'click', function () {
				svar.textContent = '<?php echo esc_js( __( 'Tester …', 'virtuell-skolestab' ) ); ?>';
				wp.apiFetch( { path: '/virtuell-skolestab/v1/test', method: 'POST' } ).then( function ( r ) {
					svar.textContent = r.melding;
				} ).catch( function ( e ) {
					svar.textContent = e.message || 'Feil';
				} );
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * Valg av kilde og modeller fra AI Engine.
	 */
	private static function ai_engine_seksjon( array $v, $navn ) {
		$aktiv   = SKS_AI_Engine::er_aktiv();
		$miljoer = SKS_AI_Engine::miljoer();
		?>
		<h2><?php esc_html_e( 'Modeller fra AI Engine', 'virtuell-skolestab' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'AI Engine', 'virtuell-skolestab' ); ?></th>
				<td>
					<p class="description">
						<?php
						if ( ! $aktiv ) {
							esc_html_e( 'AI Engine er ikke aktivert. Skolestaben bruker modellene og nøklene i AI Engine, så installer og aktiver AI Engine (Meow Apps) og legg til et miljø med API-nøkkel under AI Engine → Settings → AI Environments.', 'virtuell-skolestab' );
						} elseif ( ! $miljoer ) {
							printf( esc_html__( 'AI Engine %s er aktivert, men har ingen miljøer. Legg dem til under AI Engine → Settings → AI Environments.', 'virtuell-skolestab' ), esc_html( SKS_AI_Engine::versjon() ) );
						} else {
							printf( esc_html__( 'AI Engine %s er aktivert. Google-modeller kjøres direkte mot Gemini med nøkkelen fra AI Engine. Modeller fra OpenAI, Anthropic og de andre leverandørene kjøres gjennom AI Engine.', 'virtuell-skolestab' ), esc_html( SKS_AI_Engine::versjon() ) );
						}
						?>
					</p>
				</td>
			</tr>
			<?php if ( $miljoer ) : ?>
				<?php
				$std   = SKS_AI_Engine::standardvalg();
				$rask  = SKS_AI_Engine::standardvalg( true );
				$lister = array();
				foreach ( $miljoer as $m ) {
					$lister[ $m['id'] ] = SKS_AI_Engine::modeller( $m['id'], true );
				}
				$tekst_for = function ( $par ) use ( $miljoer ) {
					if ( ! $par ) {
						return __( 'ikke satt i AI Engine', 'virtuell-skolestab' );
					}
					foreach ( $miljoer as $m ) {
						if ( $m['id'] === $par[0] ) {
							return $par[1] . ' – ' . $m['navn'];
						}
					}
					return $par[1];
				};
				foreach ( array( 'skolesjef' => __( 'Modell for skolesjefen', 'virtuell-skolestab' ), 'radgiver' => __( 'Modell for rådgiverne og kontrollørene', 'virtuell-skolestab' ) ) as $hvem => $etikett ) :
					$felt  = 'aie_modell_' . $hvem;
					$verdi = (string) $v[ $felt ];
					$losning = SKS_AI_Engine::loes( $verdi );
					// Eldre lagrede verdier (bare modellnavn) vises som miljø::modell.
					$vist = ( $losning && SKS_AI_Engine::STANDARD !== $verdi && SKS_AI_Engine::RASK !== $verdi ) ? SKS_AI_Engine::valgverdi( $losning['env'], $losning['modell'] ) : $verdi;
					$funnet = in_array( $vist, array( SKS_AI_Engine::STANDARD, SKS_AI_Engine::RASK ), true );
					?>
					<tr>
						<th scope="row"><label for="sks-aie-<?php echo esc_attr( $hvem ); ?>"><?php echo esc_html( $etikett ); ?></label></th>
						<td>
							<select id="sks-aie-<?php echo esc_attr( $hvem ); ?>" name="<?php echo esc_attr( $navn ); ?>[<?php echo esc_attr( $felt ); ?>]" style="max-width:100%">
								<option value="" <?php selected( $vist, '' ); ?>><?php echo esc_html( sprintf( __( 'AI Engines standardmodell (%s)', 'virtuell-skolestab' ), $tekst_for( $std ) ) ); ?></option>
								<option value="<?php echo esc_attr( SKS_AI_Engine::RASK ); ?>" <?php selected( $vist, SKS_AI_Engine::RASK ); ?>><?php echo esc_html( sprintf( __( 'AI Engines raske standardmodell (%s)', 'virtuell-skolestab' ), $tekst_for( $rask ? $rask : $std ) ) ); ?></option>
								<?php foreach ( $miljoer as $m ) : ?>
									<optgroup label="<?php echo esc_attr( $m['navn'] . ' (' . $m['typenavn'] . ')' . ( $m['har_nokkel'] ? '' : ' – ' . __( 'mangler nøkkel', 'virtuell-skolestab' ) ) ); ?>">
										<?php foreach ( $lister[ $m['id'] ] as $id => $visning ) : ?>
											<?php
											$verdi_her = SKS_AI_Engine::valgverdi( $m['id'], $id );
											$funnet    = $funnet || $verdi_her === $vist;
											?>
											<option value="<?php echo esc_attr( $verdi_her ); ?>" <?php selected( $vist, $verdi_her ); ?>><?php echo esc_html( $visning === $id ? $id : $visning . ' (' . $id . ')' ); ?></option>
										<?php endforeach; ?>
										<?php if ( ! $lister[ $m['id'] ] ) : ?>
											<option value="" disabled><?php esc_html_e( 'Ingen modeller. Trykk «Refresh Models» i AI Engine.', 'virtuell-skolestab' ); ?></option>
										<?php endif; ?>
									</optgroup>
								<?php endforeach; ?>
								<?php if ( ! $funnet && '' !== $vist ) : ?>
									<option value="<?php echo esc_attr( $vist ); ?>" selected><?php echo esc_html( str_replace( SKS_AI_Engine::SKILLE, ' – ', $vist ) ); ?></option>
								<?php endif; ?>
							</select>
							<p>
								<label><?php esc_html_e( 'Tenkning:', 'virtuell-skolestab' ); ?>
								<?php self::tenkevalg( $navn . '[tenkning_' . $hvem . ']', $v[ 'tenkning_' . $hvem ] ); ?></label>
							</p>
							<?php if ( 'skolesjef' === $hvem ) : ?>
								<p class="description"><?php esc_html_e( 'Skolesjefen planlegger, kvalitetssikrer og skriver. En sterk modell med høy tenkning gir best resultat her.', 'virtuell-skolestab' ); ?></p>
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'Rådgiverne utreder hver sin del, og kontrollørene leser utkastet. Middels tenkning holder som regel.', 'virtuell-skolestab' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"></th>
					<td><p class="description"><?php esc_html_e( 'Listen viser alle tekstmodellene i hvert miljø. For Google-miljøer hentes listen også direkte fra Google, slik at nye modeller kommer med selv om modellene ikke er oppdatert i AI Engine. Tenkenivået oversettes for hver leverandør: thinkingLevel for Gemini, reasoning effort for OpenAI og effort med adaptiv tenkning for Claude. «Maks» blir «Høy» for Gemini. Modeller som ikke kan tenke, kjøres uten tenkning.', 'virtuell-skolestab' ); ?></p></td>
				</tr>
			<?php endif; ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Nettsøk', 'virtuell-skolestab' ); ?></th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $navn ); ?>[nettsok]" value="1" <?php checked( $v['nettsok'] ); ?>> <?php esc_html_e( 'La rådgiverne, motpartsleseren og kildekontrolløren søke på nettet (for lovtekst, veiledere og statistikk), når modellen kan det. Uten nettsøk kan kildekontrolløren bare kontrollere mot sakens dokumenter.', 'virtuell-skolestab' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'I bruk nå', 'virtuell-skolestab' ); ?></th>
				<td>
					<p><?php echo esc_html( self::i_bruk_tekst() ); ?></p>
					<?php if ( $aktiv ) : ?>
						<p><button type="button" class="button" id="sks-test"><?php esc_html_e( 'Test modellene', 'virtuell-skolestab' ); ?></button>
						<span id="sks-test-svar" style="margin-left:8px"></span></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Arbeidsgangen.
	 */
	private static function arbeidsgang_seksjon( array $v, $navn ) {
		?>
		<h2><?php esc_html_e( 'Arbeidsgang', 'virtuell-skolestab' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Stopp etter arbeidsplanen', 'virtuell-skolestab' ); ?></th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $navn ); ?>[stopp_etter_plan]" value="1" <?php checked( $v['stopp_etter_plan'] ); ?>> <?php esc_html_e( 'Kryss av for dette som standard i skjemaet for nye saker. Saksbehandleren kan da svare på skolesjefens spørsmål og endre rådgivere og oppdrag før staben settes i gang.', 'virtuell-skolestab' ); ?></label></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Kort oppsummering av hvilke modeller skolestaben bruker.
	 */
	public static function i_bruk_tekst() {
		$feil = SKS_Motor::feil();
		if ( '' !== $feil ) {
			return $feil;
		}
		return sprintf(
			/* translators: 1: modell for skolesjefen, 2: modell for rådgiverne */
			__( 'Skolesjefen: %1$s. Rådgiverne og kontrollørene: %2$s.', 'virtuell-skolestab' ),
			SKS_Motor::beskriv( 'skolesjef' ),
			SKS_Motor::beskriv( 'radgiver' )
		);
	}

	private static function tenkevalg( $navn, $verdi ) {
		echo '<select name="' . esc_attr( $navn ) . '">';
		foreach ( self::tenkenivaer() as $k => $t ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $verdi, $k, false ) . '>' . esc_html( $t ) . '</option>';
		}
		echo '</select>';
	}
}
