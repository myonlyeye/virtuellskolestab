=== Virtuell skolestab ===
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.12.1
License: GPLv2 or later

En skolesjef med en stab av KI-rådgivere som utreder saker fra oppvekstsektoren, med modellene som er satt opp i AI Engine.

== Beskrivelse ==

Blokken «Virtuell skolestab» gir innloggede brukere et skjema der de laster opp sakens dokumenter og gir skolesjefen et oppdrag. Deretter går saken gjennom den samme arbeidsgangen som i Claude-utvidelsen «Virtuell skolestab»:

1. Skolesjefen leser saken, lager en arbeidsplan og gir rådgiverne hvert sitt oppdrag. Saken kan stoppe her, slik at saksbehandleren svarer på inntil tre spørsmål fra skolesjefen, endrer oppdragene og tar bort eller legger til rådgivere før staben settes i gang.
2. Rådgiverne utreder parallelt (økonomi, juss, skolefag, spesialpedagogikk, personvern, informasjonssikkerhet, barns rettigheter og skolemiljø, personal, samfunnsplan, kvalitet og data, flerspråklige elever).
3. Skolesjefen kvalitetssikrer notatene og kan sende inntil tre rådgivere tilbake med oppfølgingsspørsmål.
4. Skolesjefen skriver utkastet etter malen for leveransen: saksframlegg, uttalelse, høringssvar eller notat.
5. Motpartsleseren og den folkevalgte leseren går gjennom utkastet. Pragmatikeren leser også utkastet når personvern eller informasjonssikkerhet er med i staben, eller når saksbehandleren ber om det.
6. Skolesjefen retter, begrunner det som ikke er tatt til følge, og ferdigstiller.
7. Er det krysset av for kildekontroll, slår kildekontrolløren opp kildene i det ferdige dokumentet. Er en kilde ikke å finne, eller sier den noe annet, retter skolesjefen dokumentet før det leveres.
8. Klarspråkrådgiveren kan gå gjennom språket til slutt.
9. Etterpå kan saksbehandleren be skolesjefen om endringer. Hver endring blir en ny versjon som kan sammenlignes med den forrige, lastes ned som Word-fil eller gjøres til gjeldende igjen.
10. Resultatet lastes ned som Word-dokumenter (dokumentet, rådgivernotatene, kontrollørenes merknader og arbeidsplanen) og som en ZIP-fil med alt, også Markdown.

Rolleinstruksene er de samme som i Claude-utvidelsen.

= Personvern og informasjonssikkerhet =

Personvernrådgiveren vurderer om behandlingen er lovlig og hvilken risiko den gir for elevene. Rådgiveren for informasjonssikkerhet vurderer trusler, sårbarheter og tiltak for konfidensialitet, integritet og tilgjengelighet. Er begge med, viser personvernrådgiveren til sikkerhetsnotatet i stedet for å gjenta det.

= Kildekontrolløren =

Kildekontrolløren slår opp lovhenvisninger, tall, sitater, forskning og rapporter og ser om kildene finnes, og om de sier det dokumentet bruker dem til. Hver opplysning får vurderingen bekreftet, avvik, ikke funnet, ikke tilgjengelig eller mangler kilde. Er noe galt, stanses dokumentet, og skolesjefen retter. Er det fortsatt stanset etter to rettinger, bestemmer saksbehandleren hva som skal skje. Opplysninger som ikke lot seg kontrollere, merkes med «(ikke kontrollert mot kilde)» i dokumentet.

Med «Kontroller kilder» øverst i skjemaet kan du også få kontrollert en tekst du har fra før. Da får du en rapport, og teksten blir ikke endret.

Kontrollen krever at nettsøk er slått på i innstillingene. Uten nettsøk kan den bare kontrollere mot dokumentene i saken. Med Claude og Gemini kan kildekontrolløren åpne nettsidene, og rapporten viser hvilke sider som ble åpnet. Noen nettsteder slipper ikke slike verktøy inn, og da blir vurderingen «ikke tilgjengelig».

= Pragmatikeren =

Pragmatikeren er motvekten til motpartsleseren. Pragmatikeren sorterer det som står i utkastet, i lovkrav, risikobaserte tiltak og god praksis, og foreslår hva som kan strykes eller forenkles, og hvor arbeidet er godt nok. Lovkrav skal alltid stå, og kostnader er ikke i seg selv grunn til å droppe et tiltak. Skolesjefen veier motpartsleseren og pragmatikeren mot hverandre i revisjonen.

== Installasjon ==

1. Last opp mappen virtuell-skolestab til wp-content/plugins/ eller installer ZIP-filen under Utvidelser → Legg til ny.
2. Aktiver utvidelsen.
3. Installer og aktiver AI Engine (Meow Apps). Legg til minst ett miljø med API-nøkkel under AI Engine → Settings → AI Environments, og trykk «Refresh Models».
4. Velg modell og tenkenivå for skolesjefen og for rådgiverne under Innstillinger → Virtuell skolestab, og trykk «Test modellene».
5. Legg blokken «Virtuell skolestab» på en side (eller bruk kortkoden [virtuell_skolestab]).

== Innstillinger ==

* Modell for skolesjefen og for rådgiverne og kontrollørene, valgt blant alle miljøene i AI Engine (Google, OpenAI, Anthropic, Mistral, OpenRouter og andre), eller AI Engines standardmodell eller raske standardmodell. Google-modeller kjøres direkte mot Gemini med nøkkelen fra AI Engine. Andre modeller kjøres gjennom AI Engines spørre-API, og bruken vises da i AI Engines statistikk.
* Tenkenivå for skolesjefen og for rådgiverne: modellens standard, lav, middels, høy eller maks. Nivået oversettes for hver leverandør: thinkingLevel for Gemini (maks blir høy), reasoning effort for OpenAI og effort med adaptiv tenkning for Claude. Avviser en eldre Claude-modell effort, kjøres forespørselen på nytt uten.
* Nettsøk for rådgiverne og motpartsleseren (for lovtekst, veiledere og statistikk).
* Høyst antall rådgivere per sak, og hvor mange som arbeider samtidig.
* Hvem som kan bruke staben, filgrenser og automatisk sletting av gamle saker.

Forespørsler direkte til Gemini sendes alltid med store=false, slik at Google blir bedt om ikke å lagre dem.

== Bufring ==

Alle forespørsler i en sak begynner med det samme: felles instruks, dokumentene og bestillingen. Rollen og oppgaven kommer til slutt. Da kan Gemini, OpenAI og Claude bufre dokumentene, slik at de ikke må leses på nytt for hver rådgiver. Den første rådgiveren starter noen sekunder før de andre, slik at bufferen er fylt når de neste starter.

== Personvern og sikkerhet ==

* Dokumentene sendes til språkmodellen som er valgt (Google Gemini eller en annen modell gjennom AI Engine). Brukeren må bekrefte at de ikke inneholder personopplysninger om enkeltelever eller enkeltansatte, eller at det er avklart at de kan sendes. Kommunen bør ha en databehandleravtale med leverandøren av språkmodellen og ha vurdert personvernkonsekvensene før staben tas i bruk med reelle saker.
* Når en Google-modell brukes, lastes PDF-er og bilder opp til Gemini Files API, der de ligger i inntil 48 timer. De slettes der når saken slettes.
* Saksmappene ligger i wp-content/uploads/virtuell-skolestab/ med tilfeldige navn og sperres med .htaccess. På nginx gjelder ikke .htaccess. Flytt da mappen ut av webroten:
  define( 'SKS_LAGRINGSMAPPE', '/sti/utenfor/webroten/skolestab' );
* Hver bruker ser bare sine egne saker. Administratorer kan se alle.
* Besøkende som ikke er logget inn, kan slippes til under Innstillinger → Virtuell skolestab. Det er slått av som standard. Sakene deres knyttes til nettleseren med informasjonskapselen sks_gjest (HttpOnly, SameSite=Lax), og bare samme nettleser ser dem. Forespørsler som endrer noe, må komme fra blokken. Det er en grense for antall nye saker per besøkende per døgn (per nettleser og per IP-adresse). Besøkende bruker API-nøkkelen nettstedet har satt opp. Bruker du AI Engine Pro med egne grenser for gjester, gjelder de også her.
* Nedlasting går gjennom REST-API-et med tilgangskontroll.

== Drift ==

Hvert steg er én forespørsel til språkmodellen og kjøres i sin egen HTTP-forespørsel, styrt fra nettleseren. Steget fortsetter på serveren selv om en mellomtjener (for eksempel nginx eller Cloudflare) avbryter forbindelsen, og nettleseren følger med på status. Lukkes fanen, stopper arbeidsgangen etter steget som kjører, og fortsetter når saken åpnes igjen.

Serveren må tillate at PHP kjører i flere minutter per forespørsel (set_time_limit) og utgående HTTPS til leverandørene som brukes. PHP-utvidelsen zip trengs for Word-filene.

Utviklerkroker: sks_roller, sks_kontrollorer, sks_gemini_foresporsel, sks_gemini_base_url, sks_gemini_timeout, sks_gemini_ventetider, sks_lagringsmappe, sks_maks_tegn_per_dokument og sks_docx_bunntekst.

== Viktig ==

Alt som kommer fra staben er utkast. Kontroller alltid tall, lovhenvisninger og sitater før en sak sendes ut.

== Endringer ==

= 1.12.1 =
* Ingen endringer i WordPress-utvidelsen, så du trenger ikke å oppdatere den. I Claude-utvidelsen bruker rådgiverne nå Opus på middels nivå og skolesjefen Opus på høyt nivå. I WordPress velger du fortsatt modellene i AI Engine.

= 1.12.0 =
* Arbeidsinstruksene til alle rollene er gått gjennom. Skoleporten, som er lagt ned, og begrepet spesialundervisning er byttet ut, og juristen ser etter om reglene er endret eller skal endres.
* Rådgiverne for juss, personvern og barns rettigheter kan nå åpne nettsidene de finner, og ikke bare søke. Notatene deres viser hvilke sider som ble åpnet. Arbeidet deres kan derfor ta litt lengre tid.
* Alle rådgiverne merker det de ikke har fått kontrollert, med «(ikke kontrollert mot kilde)». Merket følger med inn i dokumentet. Kildekontrolløren tar det bort når den har bekreftet opplysningen.
* Notatene er bygd opp likt: kort svar, svar på hvert spørsmål, usikkerhet og det som må avklares. Rådgiverne vet hvem andre som er med, og hva de skal overlate til hverandre.
* Skolesjefen veier argumentene før den konkluderer. Administrasjonens foreløpige standpunkt blir prøvd kritisk. Viser utredningen noe annet, følger anbefalingen utredningen, og du får beskjed i meldingen. Er du uenig, kan du be om en endring.
* Egne maler for høringssvar, uttalelse og notat.
* Økonomi skiller mellom engangskostnader og årlige kostnader. Informasjonssikkerhet skriver ikke lenger full risikoanalyse i vanlige saker. Barns rettigheter skriver aldri at barn er hørt uten at det står i dokumentene.
* Den folkevalgte leseren ser om hvert vedtakspunkt kan stemmes over og gjennomføres. Pragmatikeren foreslår ikke å stryke motargumenter, kilder eller usikkerhet. Motpartsleseren overlater tall og henvisninger til kildekontrolløren når den er med.
* Språkvasken endrer ikke forslaget til vedtak. Skjer det likevel, settes den opprinnelige ordlyden tilbake.

= 1.11.0 =
* Ny kontrollør: Kildekontrolløren slår opp lovhenvisninger, tall, sitater og rapporter i det ferdige dokumentet. Du krysser av i skjemaet for om den skal være med. Avkryssingen er slått på fra start.
* Finnes ikke en kilde, eller sier den noe annet enn dokumentet, stanses dokumentet. Skolesjefen retter eller stryker opplysningen, og kildekontrolløren leser på nytt. Er dokumentet fortsatt stanset etter tre kontroller, velger du selv: Gi skolesjefen beskjed om hva som skal gjøres, eller lag dokumentet likevel.
* Opplysninger som ikke lot seg kontrollere, blir merket med «(ikke kontrollert mot kilde)» i dokumentet og ført opp i meldingen til deg. Ta bort merket når du har kontrollert dem.
* Nytt valg øverst i skjemaet: «Kontroller kilder». Lim inn eller last opp en tekst du har fra før, og få en rapport om kildene i den. Teksten blir ikke endret.
* Ber du om endringer i et ferdig dokument, kan du krysse av for at den nye versjonen også skal kontrolleres.
* En sak med kildekontroll tar lengre tid og bruker mer av modellen enn en sak uten.
* Versjon 1.10.0 fantes bare som utvidelse i Claude. De to utgavene følger nå hverandre igjen.

= 1.9.1 =
* Det ferdige dokumentet skal ikke lenger vise til de virtuelle rådgiverne, for eksempel med «skolefaglig rådgiver har pekt på». Skolesjefen skriver vurderingene som kommunens egne og viser til lover, tall og saksdokumenter som kilder. Usikkerhet og faglig tvil skal fortsatt komme fram, men som spørsmål i saken.
* Virkelige instanser som har uttalt seg i sakens dokumenter, som PPT eller statsforvalteren, nevnes som før.
* Utvidelsen leter etter setninger som likevel viser til staben, og ber skolesjefen skrive dem om. Står noen igjen i det ferdige dokumentet, får du beskjed om hvilke i meldingen fra skolesjefen.
* Ber du om en endring i en eldre sak, blir skolesjefen samtidig bedt om å skrive om slike setninger der. Derfor kan sammenligningen mellom versjonene vise litt mer enn det du ba om.
* Rådgiverne nevnes fortsatt i arbeidsplanen, notatene, meldingene og samtalene, som bare er til internt bruk.

= 1.9.0 =
* Sakstypen «ROS og DPIA av et digitalt verktøy» er fjernet. Skjemaet har nå bare to valg: en vanlig sak og en samtale med staben. ROS og DPIA skal lages i en egen utvidelse.
* Rådgiverne for personvern og informasjonssikkerhet og pragmatikeren er beholdt. De kan fortsatt brukes i vanlige saker, for eksempel i et saksframlegg om et digitalt verktøy.
* ROS-saker som ble laget før denne versjonen, kan fortsatt åpnes og lastes ned, med fargene i risikotabellene. Ber du om en endring i en slik sak, behandler skolesjefen vurderingen som et vanlig dokument. Risikoregisteret lages ikke på nytt, og spørsmålene til leverandøren og påstandene som må kontrolleres, blir ikke oppdatert. De filene du allerede har, kan fortsatt lastes ned, merket «fra før endringene».

= 1.8.0 =
* Ny sakstype: Samtal med staben. Saksbehandleren drøfter et spørsmål med skolesjefen og staben uten at det skrives noe dokument, og samtalen kan gå fram og tilbake så lenge saksbehandleren vil.
* Skolesjefen vurderer hvert spørsmål og henter selv inn høyst tre rådgivere når spørsmålet trenger det. Rådgiverne gir korte innspill samtidig, og skolesjefen skriver ett samlet svar der det går fram hva hver av dem mener. Innspillene kan leses under svaret.
* Saksbehandleren kan også spørre en rådgiver eller en kontrollør direkte. Hvem i staben som kan delta, velges når samtalen startes.
* «Gjør samtalen til en sak» åpner skjemaet for en vanlig sak med tittelen og bakgrunnen fylt ut. Dokumentene følger med, og samtalen tas inn i bestillingen som avklaringer. Samtalen blir stående som den er.
* Samtalen kan lastes ned som Markdown, med innspillene fra staben til slutt.

= 1.7.0 =
* Spør staben: Når dokumentet er ferdig, kan saksbehandleren stille skolesjefen, en rådgiver, en kontrollør eller klarspråkrådgiveren spørsmål om arbeidet. Svarene lagres i en egen samtale i saken og endrer verken dokumentet, versjonene eller stegene.
* Den som spørres, får sitt eget grunnlag: skolesjefen arbeidsplanen, notatene og innvendingene, rådgiveren oppdraget og notatet sitt, kontrolløren utkastet den leste og hvordan innvendingene ble behandlet. Alle får det gjeldende dokumentet og de siste spørsmålene og svarene i samtalen.
* «Bruk som endring» legger svaret inn i endringsbestillingen. Skolesjefen får da svaret med som grunnlag for endringen.
* Svar som gjelder en eldre versjon, merkes. Spørsmål og svar kan fjernes enkeltvis, og samtalen kan lastes ned som Markdown.

= 1.6.4 =
* Alle dokumentene kan lastes ned som Markdown-filer (.md) ved siden av Word-filene, og hver versjon kan lastes ned som Markdown. Sideskift blir skillelinjer, og fargemarkørene i risikotabellene fjernes.

= 1.6.3 =
* Lange dokumenter skrives ikke lenger inne i JSON. Skolesjefen og klarspråkrådgiveren skriver dokumentet som Markdown under markørlinjer (===DOKUMENT===, ===BEHANDLING=== og så videre). Noen modeller ga opp når et langt dokument skulle pakkes inn i et JSON-felt, og leverte bare «...». Svar i det gamle JSON-formatet tolkes fortsatt.

= 1.6.2 =
* Kontroll av at dokumentet er helt. Svarer skolesjefen med «...», «[...]» eller «resten er uendret» i stedet for hele dokumentet, får han ett nytt forsøk med beskjed om hva som var galt. Skjer det igjen, stopper steget med en forklaring.
* Språkvasken kjører ikke på et tomt dokument. Leverer klarspråkrådgiveren ikke hele teksten, beholdes teksten slik skolesjefen skrev den.
* Er det gjeldende dokumentet ufullstendig, bygger «Be om endringer» på utkastet og kontrollørenes merknader.

= 1.6.1 =
* Ny regel for formen: vurderinger og begrunnelser skrives i løpende prosa med informative mellomtitler. Punktlister brukes bare til oppramsing av likeverdige ting som vedtakspunkter, vilkår og vedlegg. Skolesjefen skriver notatene om til sammenhengende tekst, og klarspråkrådgiveren gjør om lister med vurderinger til prosa.

= 1.6.0 =
* Modeller og nøkler hentes bare fra AI Engine. De egne innstillingene for Gemini er fjernet.
* Tenkenivå for skolesjefen og for rådgiverne, også for Claude (effort med adaptiv tenkning) og OpenAI.
* Eksporten til verktøyet «ROS og DPIA for skolen» er fjernet.
* Tekstfelt og forhåndsvisninger beholder rulleposisjonen mens staben arbeider.

= 1.5.0 =
* Ny rådgiver for informasjonssikkerhet. Personvernrådgiveren er avgrenset mot den.
* Ny kontrollør, pragmatikeren, som foreslår forenklinger og skiller lovkrav fra god praksis. Kan velges i skjemaet for vanlige saker.
* Ny sakstype: ROS og DPIA av et digitalt verktøy, med risikoregister, fargede tabeller, tiltaksplan, spørsmål til leverandøren, liste over uavklarte forhold, støtte for kommunens egen mal og eksport til verktøyet «ROS og DPIA for skolen».
* Tabeller i Word-filene får kolonnebredder etter innholdet.

= 1.4.0 =
* Valg for å la besøkende som ikke er logget inn, bruke staben, med grense per døgn.

= 1.3.2 =
* Blokken viser ikke lenger overskriften «Virtuell skolestab».

= 1.3.1 =
* Fjernet kostnadsanslag, kostnadsvisning og kostnadstak.

= 1.3.0 =
* Stoppunkt etter arbeidsplanen med spørsmål fra skolesjefen, redigerbare oppdrag og valg av rådgivere.
* Endringer etter at dokumentet er ferdig, med versjoner, sammenligning og gjenoppretting.
* Felles begynnelse i alle forespørsler, slik at leverandørene kan bufre dokumentene.
* Høyere svargrense for Claude og andre modeller gjennom AI Engine.

= 1.2.0 =
* Alle miljøer og modeller i AI Engine kan velges, også OpenAI og Anthropic.
* Modellisten for Google hentes også direkte fra Google.
* PDF-er lastes opp til Gemini først når de trengs, og per nøkkel.
* Skolesjefens arbeidsplan tolkes mer tilgivende. Uten gyldige rådgivere prøver staben én gang til og går ellers videre med skolefag og juss.

= 1.1.0 =
* Henter Gemini-nøkkel og modellvalg fra AI Engine.

= 1.0.0 =
* Første versjon.
