# Beslutningslogg

Denne loggen forklarer hvorfor utvidelsen er bygd slik den er. Koden viser hva som skjer, men ikke hvilke problemer en løsning skulle løse, hva som ble prøvd før, eller hva brukeren har bestemt. Les loggen før du gjør større endringer, og særlig før du forenkler noe som ser unødvendig komplisert ut. Mye av det har en grunn.

Loggen er skrevet i desember 2026, da prosjektet ble flyttet fra en lang samtale i Claude til dette repoet. For versjon 1.0 til 1.4 bygger begrunnelsene på kommentarer i koden, readme.txt og endringsloggen. Der begrunnelsen er min egen slutning og ikke står noe sted, er det merket med *(slutning)*.

Når du tar en ny beslutning, legger du den til nederst med neste nummer. Endrer du en eldre beslutning, lar du den stå og skriver hva som ble endret og hvorfor. Hver oppføring har med hva som ble bestemt, hvorfor, hva som ble vurdert, og i hvilken versjon.

## Sakens livsløp og hvor ting ligger

Saksbehandleren fyller ut skjemaet i blokken, og `POST /saker` oppretter en sak av den private posttypen `sks_sak`. Bestillingen lagres i `_sks_bestilling`, og de opplastede filene kopieres til sakens mappe. Sakstypen står i bestillingen (`sakstype`) og er `sak`, `samtale` eller `kildekontroll`. Saker fra før 1.9.0 kan også ha `ros-dpia` (se B23).

Etter det driver nettleseren saken framover (se B5). `tilstand()` i `class-rest.php` regner ut alt nettleseren trenger, også hvilke steg som kan startes (`neste`). Nettleseren starter hvert steg med `POST /saker/{id}/kjor`, og `SKS_Orkestrering::kjor()` sender det videre til riktig `steg_*`-funksjon.

Metadata på saken:

| Felt | Innhold |
|---|---|
| `_sks_bestilling` | Bestillingen, også avklaringene med saksbehandleren (`dialog`) |
| `_sks_dokumenter` | De opplastede dokumentene med navn, filnavn og type |
| `_sks_mappe` | Navnet på sakens mappe (tilfeldig) |
| `_sks_plan` | Arbeidsplanen tolket: rådgivere, oppdrag og spørsmål |
| `_sks_kontrollorer` | Kontrollørene som ble låst da utkastet ble skrevet |
| `_sks_kilder` | Rundene i kildekontrollen, rådene fra saksbehandleren og om dokumentet er sluppet videre |
| `_sks_kvalitet` | Skolesjefens oppfølgingsspørsmål til rådgiverne |
| `_sks_o_<steg>` | Status, start, feil og forbruk for hvert steg |
| `_sks_endringer` | Endringene saksbehandleren har bedt om etter at dokumentet var ferdig |
| `_sks_versjoner` | Versjonene av dokumentet |
| `_sks_utfiler` | De ferdige filene til nedlasting |
| `_sks_s_<nr>` og `_sks_samtale_nr` | Spørsmål og svar i samtalen, og telleren for numrene |
| `_sks_gfil_<…>` | Gemini-fil-ID per dokument og nøkkel |
| `_sks_gjest` | Hash av gjestenøkkelen når saken tilhører en besøkende |

Sakens mappe ligger under `uploads/virtuell-skolestab/`, eller under `SKS_LAGRINGSMAPPE` hvis den er satt:

- `kilder/`: de opplastede filene og teksten som er hentet ut av dem (`<fil>.txt`).
- `arbeidsplan.md`, `utkast.md` og `dokument.md`: skolesjefens plan, utkast og ferdige dokument.
- `notater/`: ett notat per rådgiver og kontrollør, klarspråkendringene og innspillene i samtaler (`samtale-<nr>-<rolle>.md`).
- `versjoner/`: hver versjon av dokumentet (`vN.md`). ROS-saker fra før 1.9.0 har også `vN-ros.json`, som ikke lenger brukes.
- `ut/`: Word- og Markdown-filene til nedlasting.
- `logg/`: de rå svarene fra modellene. Det første stedet å lete når noe går galt.

## B1. Utvidelsen er en WordPress-blokk på kommunens egen server

**Beslutning.** Skolestaben kjører som en blokk i WordPress på en egen VPS hos en leverandør i EU/EØS. Bare ansatte i Randaberg kommune har tilgang. Den samme arbeidsgangen finnes også som en utvidelse i Claude («Claude-utvidelsen»).

**Hvorfor.** Saksdokumentene blir liggende på kommunens server og ikke hos modelleverandøren. Innholdet sendes til modellen bare når staben arbeider med en sak. Gjennom API-et sletter Anthropic inn- og utdata innen 30 dager. Ansatte uten Claude-lisens kan også bruke verktøyet. Et notat til kommunedirektøren (desember 2026) vurderer verktøyet mot kommunens sju etiske retningslinjer for KI. Notatet anbefaler WordPress-utgaven som hovedløsning i prøveperioden.

**Vurdert.** Claude-utvidelsen gir mer fleksibilitet. Saksbehandleren kan styre arbeidet underveis og hente dokumenter gjennom koblinger, og abonnementet dekker annen bruk av Claude. Der blir dokumentene derimot liggende hos Anthropic i USA til de slettes. Begge utgavene skal finnes. Funksjonene i 1.7 og 1.8 (B19, B20) gjør WordPress-utgaven mer lik Claude-utvidelsen.

## B2. Modellene velges bare i AI Engine

**Beslutning.** Utvidelsen har ingen egne API-nøkler eller modellinnstillinger. Modellene for skolesjefen og for rådgiverne velges blant miljøene i AI Engine (`aie_modell_skolesjef` og `aie_modell_radgiver`), og skolesjefen og rådgiverne har hvert sitt tenkenivå.

**Hvorfor.** Nøklene skal ligge ett sted, der administratoren allerede styrer dem. Brukeren ba om dette i 1.6.0: «Jeg vil bare bruke AI Engine sitt oppsett.» Det gjør det også mulig å bytte leverandør uten å endre koden.

**Historikk.** Versjon 1.0 var bygd direkte på Gemini med egne innstillinger. 1.1 hentet Gemini-nøkkelen fra AI Engine, 1.2 åpnet for alle miljøene i AI Engine, og 1.6.0 fjernet de egne Gemini-innstillingene.

**Vær oppmerksom på.** Notatet til kommunedirektøren setter som vilkår at modellvalget låses til Claude. Det er en ordning i driften og ikke noe utvidelsen håndhever.

## B3. Google-miljøer kalles direkte, alle andre gjennom AI Engine

**Beslutning.** `SKS_Motor::for()` sender Google-miljøer til `SKS_Gemini`, som kaller Gemini-API-et direkte med nøkkelen fra AI Engine. Alle andre leverandører går gjennom AI Engines spørre-API (`Meow_MWAI_Query_Text`).

**Hvorfor.** Det direkte kallet gir Files API for PDF-er og bilder, JSON-skjema, tenkenivå, nettsøk og `store: false`. Alt dette er nødvendig, og AI Engine støttet det ikke da overgangen ble gjort.

**Detaljer som må bestå.** Forespørsler til Gemini sendes alltid med `store: false`, slik at Google blir bedt om ikke å lagre dem. Det er en del av personvernvurderingen. Avviser API-et et felt (`store`, `thinkingConfig` eller `responseJsonSchema`), prøver `post_json_med_reserver()` på nytt uten feltet, i stedet for å stoppe. Tenkenivået `max` blir `high` for Gemini.

## B4. Claude får adaptiv tenkning og effort gjennom et filter

**Beslutning.** For Anthropic-miljøer legger `class-ai-engine.php` til et filter på `mwai_anthropic_body`. Filteret setter `thinking` til adaptiv og `output_config.effort` til tenkenivået, og fjerner `temperature`, `top_p` og `top_k`. Avviser modellen forespørselen med en feil om effort, thinking, output_config eller adaptiv, tas filteret bort og kallet gjøres på nytt.

**Hvorfor.** Tenkenivået skulle gjelde for alle leverandører (1.6.0). Når tenkning er slått på, godtar Claude ikke samplingparametrene. Det nye forsøket uten filteret gjør at eldre modeller, eller en eldre AI Engine, fortsatt virker.

**Vær oppmerksom på.** For Anthropic laster AI Engine opp PDF-er til Anthropics Files API, og faller ellers tilbake til base64. Filer i Files API slettes ikke automatisk etter 30 dager. Notatet til kommunedirektøren setter som vilkår at IT kontrollerer dette. Det er ikke løst i koden.

## B5. Nettleseren styrer arbeidet, med ett steg per forespørsel

**Beslutning.** Hvert steg er ett kall til modellen og kjøres i sin egen HTTP-forespørsel. Nettleseren spør hvilke steg som kan kjøres, og starter dem, flere samtidig når de ikke avhenger av hverandre (`App.prototype.driv()`). Steget fortsetter på serveren selv om forbindelsen brytes (`ignore_user_abort`), og nettleseren følger med på statusen. Lukkes fanen, stopper arbeidet etter steget som kjører, og fortsetter når saken åpnes igjen.

**Hvorfor.** Ett kall til modellen kan ta flere minutter. En hel sak i én forespørsel ville blitt avbrutt av tidsgrenser i PHP, nginx eller Cloudflare. Når hvert steg er kort og står for seg selv, kan et steg som feiler, prøves på nytt alene, og rådgiverne kan arbeide samtidig.

**Vurdert.** Å kjøre arbeidet i bakgrunnen med WP-Cron eller en kø ble ikke valgt. WP-Cron kjører bare når noen besøker nettstedet, og en kø krever mer oppsett på serveren. *(slutning)*

**Detaljer som må bestå:**

- Hvert steg har en lås i `wp_options` (`sks_las_<id>_<md5 av steget>`). Et steg som har kjørt lenger enn `UTLOP_SEKUNDER` (1500), regnes som stoppet.
- `parallelle` (standard 4) begrenser hvor mange steg som kjører samtidig. Det skal senkes ved kvotefeil (429).
- Den første rådgiveren starter noen sekunder før de andre, slik at bufferen er fylt når resten starter (B6).
- Når steg kjører samtidig, skal de ikke lese, endre og skrive den samme metaverdien, fordi et svar da kan gå tapt. Hvert steg skriver til sitt eget felt eller sin egen fil (B20).

## B6. Alle forespørsler i en sak begynner likt

**Beslutning.** Hver forespørsel begynner med den felles instruksen, sakens dokumenter og bestillingen (`grunnlag()`). Rollen og oppgaven kommer til slutt (1.3.0).

**Hvorfor.** Gemini, OpenAI og Claude bufrer en felles begynnelse. Dokumentene leses da ikke på nytt for hver rådgiver. Det gir lavere pris og raskere svar.

**Vær oppmerksom på.** Ikke legg noe som varierer mellom stegene foran dokumentene, for da blir ingenting bufret.

## B7. Saker og filer lagres privat og ryddes bort

**Beslutning:**

- Sakene er en privat posttype.
- Filene ligger i en mappe med tilfeldig navn under `uploads/virtuell-skolestab/`, sperret med `.htaccess`. På nginx gjelder ikke `.htaccess`, og mappen bør flyttes ut av webroten med `SKS_LAGRINGSMAPPE`.
- All nedlasting går gjennom REST-API-et med tilgangskontroll.
- Hver bruker ser bare sine egne saker, og administratorer ser alle.
- Saker slettes automatisk etter `slett_etter_dager` dager (standard 30, der 0 betyr aldri).
- Filer hos Gemini ligger i inntil 48 timer og slettes når saken slettes.

**Hvorfor.** Saksdokumenter kan være interne arbeidsdokumenter. Ingen skal kunne gjette seg til en fil eller se andres saker.

## B8. Arbeidsgangen ligner en ekte stab

**Beslutning.** En vanlig sak går gjennom disse stegene:

1. Arbeidsplan.
2. Saksbehandleren ser over planen (stoppet er slått på som standard).
3. Rådgiverne utreder.
4. Skolesjefen stiller oppfølgingsspørsmål.
5. Skolesjefen skriver utkastet.
6. Kontrollørene leser.
7. Skolesjefen reviderer.
8. Eventuelt språkvask.
9. Dokumentene lages.

Skolesjefen velger høyst `maks_radgivere` rådgivere (standard 5), med mindre saksbehandleren velger selv.

**Hvorfor.** Brukerens erfaring er at kvaliteten kommer av at flere fagfelt ser på saken, og av at noen leser utkastet kritisk før det blir ferdig. Det får fram sider ved saken saksbehandleren ikke har tenkt på, og krever en nøyaktighet som ofte mangler i kommunal saksutredning. Stoppet etter planen (1.3.0) lar saksbehandleren svare på skolesjefens spørsmål og rette oppdragene før arbeidet starter. Det stoppet hjelper mest, fordi en dårlig plan gir dårlige notater. Grensen på fem rådgivere følger av erfaringen at tre gode notater er bedre enn sju tynne.

## B9. Uten gyldig arbeidsplan går staben videre med skolefag og juss

**Beslutning.** Svarer skolesjefen uten gyldige rådgivere, prøver staben én gang til. Går det heller ikke, fortsetter den med rådgiverne for skolefag og juss (filteret `sks_reserveradgivere`) og viser en merknad (1.2.0).

**Hvorfor.** Disse to rådgiverne er relevante i nesten alle saker fra skolen, og det er bedre å komme videre enn å stoppe.

**Ikke avgjort.** I desember 2026 opplevde brukeren at planen kom tilbake som «...», og at staben gikk videre med reserverådgiverne uten en ordentlig plan. Brukeren mente selv at årsaken var at bestillingen manglet kommunens standpunkt. To endringer er foreslått, men ikke avgjort:

- Arbeidsplanen skrives med markørlinjer (B10). Den bruker fortsatt JSON for hele svaret.
- Saken stopper med en tydelig melding i stedet for å bruke reserverådgiverne.

Spør brukeren før dette gjøres.

## B10. Lange tekster skrives med markørlinjer og ikke i JSON

**Beslutning.** Modellene leverer dokumenter og lange tekster som Markdown under markørlinjer (`===DOKUMENT===`, `===BEHANDLING===`, `===MELDING===`, `===DATA===`, `===TEKST===`, `===ENDRINGER===`, `===STAB===`). Bare korte, strukturerte opplysninger skrives som JSON i en egen del, for eksempel `===STAB===` i samtalen. `===DATA===` ble brukt til ROS-tabellene til 1.9.0. Instruksen bygges med `svarformat()`, og svaret leses med `seksjoner()`. Svar i det gamle JSON-formatet tolkes fortsatt (1.6.3).

**Hvorfor.** Brukeren fikk et ferdig dokument som bare inneholdt «...». Loggen viste at revisjonen hadde svart med `{"dokument": "...", "behandling": "...", "melding": "..."}`. Modellen ga opp når et langt dokument skulle pakkes inn i et JSON-felt, og leverte skjelettet i stedet.

**Den andre delen av løsningen (1.6.2).** `ufullstendig()` sjekker om et dokument er helt. Et dokument regnes som ufullstendig hvis det har under 80 tegn tekst, hvis linjer bare består av «...», «…» eller «[...]», eller hvis det står ting som «resten av dokumentet er uendret». Det gjelder også når teksten er under 40 prosent av en forrige versjon som var lengre enn 2000 tegn. `skolesjef_med_kontroll()` gir da ett nytt forsøk med beskjed om hva som var galt, og stopper steget med en forklaring hvis det skjer igjen.

Andre steder i arbeidsgangen gjelder dette:

- Språkvasken kjører ikke på et ufullstendig dokument. Leverer klarspråkrådgiveren ikke hele teksten, beholdes skolesjefens tekst.
- «Be om endringer» bygger på utkastet og kontrollørenes merknader hvis det gjeldende dokumentet er ufullstendig.

**Vær oppmerksom på.** Ikke gå tilbake til lange tekstfelt i JSON, heller ikke med JSON-skjema.

## B11. Kontrollørene, og når pragmatikeren er med

**Beslutning.** Motpartsleseren og den folkevalgte leser alltid utkastet. Pragmatikeren (1.5.0) kan velges i skjemaet med «auto», «ja» eller «nei». Med «auto» blir han med når personvern eller informasjonssikkerhet er med i planen. I ROS-saker var han alltid med, til sakstypen ble fjernet i 1.9.0 (B23). Hvilke kontrollører en sak har, låses i `_sks_kontrollorer` når utkastet skrives, og eldre saker uten verdien regnes som «nei».

**Hvorfor.** Personvern- og sikkerhetsrådgiverne har en tendens til å foreslå flere tiltak enn saken trenger. Pragmatikeren deler tiltakene i lovkrav, risikobaserte tiltak (personvernforordningen artikkel 24, 25 og 32) og god praksis, og sier hva som kan strykes, forenkles eller er godt nok. Han skal ikke stryke et tiltak bare fordi det koster. I revisjonen veier skolesjefen motpartsleseren mot pragmatikeren.

## B12. Personvern og informasjonssikkerhet er to rådgivere

**Beslutning.** Rådgiveren for informasjonssikkerhet ble skilt ut fra personvernrådgiveren (1.5.0). Personvern vurderer lovligheten og risikoen for den registrerte. Informasjonssikkerhet vurderer ROS, konfidensialitet, integritet og tilgjengelighet, tilgangsstyring, leverandørkjeden, eForvaltningsforskriften § 15 og NSMs grunnprinsipper. Når begge er med, viser personvern til sikkerhetsnotatet.

**Hvorfor.** Det er to fagfelt med ulike spørsmål. Saker om digitale verktøy ble ellers for tynne på sikkerhet.

## B13. ROS og DPIA har en egen sakstype med tabellene bygd av utvidelsen

**Beslutning.** I ROS-saker (`ros-dpia`, `class-ros.php`) leverer skolesjefen dokumentet med plassholdere som `[[KRITERIER]]`, `[[RISIKOTABELL]]`, `[[RISIKOMATRISE]]`, `[[TILTAKSPLAN]]` og `[[UAVKLART]]`. Risikoene, tiltakene og vurderingene leverer han som strukturerte data under `===DATA===`. Utvidelsen bygger tabellene, fargene (`{{lav}}`, `{{middels}}` og `{{hoy}}`), sorteringen etter kategori og nummereringen. I tillegg lages to egne dokumenter: spørsmål til leverandøren og påstander som må kontrolleres. Kriteriene for når DPIA kreves, følger WP248.

**Hvorfor.** Tabeller som modellen skriver selv, blir ujevne, og numrene stemmer ikke med rekkefølgen. Med data og maler blir de like hver gang. Mangler et felt i et nytt svar, beholdes verdien fra forrige versjon (`normaliser()`).

**Det brukeren har bestemt.** Brukerens egen app, «ROS og DPIA for skolen», var inspirasjon og ikke fasit. Malen i `class-ros.php` er standard så lenge saksbehandleren ikke laster opp en egen mal (1.6.0). Eksporten til appen ble fjernet i 1.6.0 fordi brukeren mente den var unødvendig.

**Endret i 1.9.0.** Hele sakstypen er fjernet, også `class-ros.php`. Se B23.

## B14. Vurderinger skrives i prosa

**Beslutning.** `formregel()` krever at vurderinger og begrunnelser skrives i løpende prosa med informative mellomtitler. Lister brukes bare til likeverdige ting som vedtakspunkter, vilkår, vedlegg og en kort oversikt over alternativer. Et høringssvar kan begynne med en kort liste over hovedsynspunktene. Rådgiverne kan bruke lister i notatene sine, men skolesjefen skriver dem om til prosa (1.6.1).

**Hvorfor.** Brukeren la merke til at WordPress-utgaven skrev flere punktlister enn Claude, og spurte hva som er vanlig i politiske saker. Saksframlegg og høringssvar skal begrunne, og en begrunnelse trenger sammenhengen som prosa gir. Det samme gjelder brukerens egne skriveregler (CLAUDE.md).

## B15. Grensesnittet

**Beslutning:**

- Ingen kostnader i grensesnittet, verken anslag, visning eller tak (fjernet i 1.3.1).
- Ingen overskrift i blokken (fjernet i 1.3.2).
- Tekstfelt og forhåndsvisninger beholder rulleposisjonen mens staben arbeider (1.6.0).
- Hele grensesnittet ligger i `app.js`, skrevet i ren JavaScript uten byggesteg.

**Hvorfor:**

- Det tre første er brukerens valg.
- Rulleposisjonen måtte bevares fordi siden tegnes på nytt hvert fjerde sekund mens staben arbeider. Brukeren ble sendt til toppen av feltet han leste i. `tegn()` tar derfor vare på rulleposisjon, fokus og markering for elementer med `data-rulle` eller faste klasser.
- Uten byggesteg kan utvidelsen pakkes som en zip og lastes opp rett i WordPress, og den kan endres uten Node-verktøy. *(slutning)*

## B16. Word-filene lages uten eksterne bibliotek

**Beslutning.** `class-docx.php` gjør Markdown om til .docx med PHP-utvidelsen zip og ingenting annet. Kolonnebreddene beregnes etter innholdet, og tabeller med mange kolonner får mindre skrift. Fra 1.6.4 kan alle dokumentene og versjonene også lastes ned som Markdown.

**Hvorfor.** Utvidelsen skal kunne lastes opp som en zip uten Composer og uten avhengigheter som må holdes oppdatert. *(slutning)* Brukeren ba om Markdown for å kunne bruke tekstene videre andre steder.

## B17. Endringer gir nye versjoner, og ingenting overskrives

**Beslutning.** Når dokumentet er ferdig, kan saksbehandleren be om endringer. Hver endring gir en ny versjon (1.3.0). Å gjenopprette en eldre versjon lager også en ny versjon. Versjonene kan sammenlignes.

**Hvorfor.** Saksbehandleren skal alltid kunne gå tilbake, og det skal gå fram hva som ble endret og etter hvilken bestilling.

## B18. Besøkende kan slippes til, men det er slått av

**Beslutning.** Under innstillingene kan besøkende som ikke er logget inn, få bruke staben (1.4.0). Det er slått av som standard.

- Sakene knyttes til nettleseren gjennom en informasjonskapsel (`sks_gjest`, HttpOnly og SameSite=Lax) og en hash av nøkkelen.
- Forespørsler som endrer noe, må ha feltet `X-SKS-Klient`.
- Antall nye saker er begrenset per døgn, både per nettleser og per IP-adresse.

**Hvorfor.** For demonstrasjon og utprøving. I Randaberg er løsningen lukket for andre enn ansatte, så dette skal være slått av der.

## B19. Spørsmål til staben endrer ikke saken

**Beslutning.** Når dokumentet er ferdig, kan saksbehandleren spørre skolesjefen, en rådgiver, en kontrollør eller klarspråkrådgiveren om arbeidet (1.7.0). Svaret lagres i `_sks_s_<nr>` og endrer verken dokumentet, versjonene eller stegene. Hver rolle får sitt eget grunnlag (`svar_pa_sporsmal()`):

- Skolesjefen får planen, notatene og innvendingene.
- Rådgiveren får oppdraget og notatet sitt.
- Kontrolløren får utkastet den leste og hvordan innvendingene ble behandlet.
- Alle får det gjeldende dokumentet og de åtte siste spørsmålene og svarene.

**Hvorfor.** Brukeren ville kunne forstå arbeidet før han ber om endringer.

**Detaljer som må bestå:**

- Skolesjefen husker ikke hva han tenkte da han skrev. Instruksen sier at begrunnelser for valg gis i ettertid, og at han skal si fra når en begrunnelse ikke står i planen eller notatene. Grensesnittet sier det samme.
- Et svar merkes med versjonen det gjelder.
- «Bruk som endring» kopierer svaret inn i endringsbestillingen (`samtale` i `_sks_endringer`), slik at endringen fortsatt har svaret hvis spørsmålet senere fjernes.
- Bare ett spørsmål kan gå om gangen, og ikke mens en endring pågår.
- Spørsmålet kjøres i én forespørsel. Brytes forbindelsen, følger nettleseren med på statusen til svaret kommer.

## B20. Samtale med staben er en egen sakstype

**Beslutning.** I sakstypen `samtale` drøfter saksbehandleren et spørsmål med staben uten at det skrives noe dokument, og samtalen kan gå fram og tilbake så lenge han vil (1.8.0). Spørsmål til skolesjefen går i tre steg:

1. `samtale:N:vurder`: skolesjefen svarer selv, eller velger høyst tre rådgivere (`MAKS_INNSPILL`) med hvert sitt spørsmål under `===STAB===`.
2. `samtale:N:innspill:<rolle>`: rådgiverne gir innspill samtidig.
3. `samtale:N:svar`: skolesjefen skriver ett samlet svar der det går fram hva hver rådgiver mener.

Et spørsmål direkte til en rådgiver eller kontrollør er ett steg, `samtale:N:direkte`. Hvem i staben som kan delta, velges når samtalen startes.

**Hvorfor.** Brukeren ville kunne tenke høyt med staben før han vet hva saken skal gå ut på. Han ville også la samtalen ha flere utvekslinger før han eventuelt gjør den om til en sak.

**Detaljer som må bestå:**

- Innspillene skrives til hver sin fil (`notater/samtale-<nr>-<rolle>.md`) og samles i oppføringen først i svarsteget. Rådgiverne arbeider samtidig, og hvis alle skrev til den samme metaverdien, kunne et innspill gå tapt.
- Forbruket legges i oppføringen (`bruk`), ikke i stegene, slik at det ikke telles to ganger i `tilstand()`.
- Numrene kommer fra telleren `_sks_samtale_nr` og brukes aldri om igjen. Gamle stegstatuser (`_sks_o_samtale:N:…`) ville ellers bli gjeldende for et nytt spørsmål med samme nummer.
- Når et steg feiler, regnes oppføringen som stoppet (`med_stegstatus()`). Steget står fortsatt i `neste`, slik at det kan prøves igjen.
- Skolesjefen får de ti siste utvekslingene, bakgrunnen og dokumentene i hvert steg.

«Gjør samtalen til en sak» åpner skjemaet for en vanlig sak med tittelen og bakgrunnen fylt ut (`fra_samtale`). Dokumentene kopieres, og samtalen legges i bestillingen som en avklaring av typen `samtale`. Instruksen sier at det saksbehandleren selv sa om kommunens syn, gjelder, men at rådgivernes innspill i samtalen ikke er kontrollert og må utredes på vanlig måte. Samtalen blir stående uendret.

## B21. Navn og tekst er på norsk

**Beslutning.** Klasser, funksjoner, variabler, CSS-klasser, REST-ruter og metafelt har norske navn uten æ, ø og å. All tekst i grensesnittet, i instruksene til modellene og i endringsloggen er på norsk bokmål.

**Hvorfor.** Brukeren er fagperson og ikke utvikler, og leser koden og endringsloggen. Instruksene skrevet på norsk gir bedre norsk i svarene enn instrukser oversatt fra engelsk. *(slutning)* Det er også viktig at alt i koden er konsekvent.

## B22. Testene kjører mot en falsk modelltjener

**Beslutning.** Testmiljøet bruker WordPress med SQLite, med versjonene av WordPress, AI Engine og SQLite-integrasjonen låst i `tests/oppsett.sh`. Alle kall ut er sperret (`WP_HTTP_BLOCK_EXTERNAL`), og alle modellkall går til `tests/mock-gemini.php`. Attrappen kjenner igjen stegene på overskriftene i instruksene, og tomme flaggfiler slår på feil og forsinkelser.

**Hvorfor.** Testene skal gi samme svar hver gang, gå raskt, ikke koste noe og aldri sende innhold til en ekte leverandør. Feilene som er rettet, kan gjentas: «...»-svarene, avviste felt, trege svar og tomme svar.

**Vær oppmerksom på:**

- Endrer du en overskrift i en instruks, må attrappen endres tilsvarende.
- Testene skriver ut det de sjekker, og de fleste har ingen `assert`.
- Utvidelsen er bare testet mot attrappen i dette miljøet. Endringer i hvordan modellene kalles, må prøves mot en ekte modell før de tas i bruk.

## B23. ROS og DPIA er flyttet ut av utvidelsen

**Beslutning.** Sakstypen ROS og DPIA (B13) ble fjernet i 1.9.0. Skjemaet har bare «Sak eller dokument» og «Samtal med staben». `class-ros.php`, ROS-grenene i orkestreringen, ROS-feltene i REST-ruten og skjemaet, ROS-svarene i modell-attrappen og ROS-testene er tatt bort. Rådgiverne for personvern og informasjonssikkerhet og pragmatikeren er beholdt, fordi de også brukes i vanlige saker.

**Hvorfor.** Brukeren mente sakstypen var overflødig her og skal lage ROS og DPIA i en egen utvidelse. Ikke legg den inn igjen.

**Saker fra før 1.9.0.** Eldre ROS-saker har fortsatt `sakstype` lik `ros-dpia` i bestillingen, og de behandles som vanlige saker. En endring skriver om `dokument.md` som et vanlig dokument, og risikoregisteret i `ros.json` blir ikke brukt. To ting er beholdt for at sakene skal virke som før:

- Fargemarkørene `{{lav}}`, `{{middels}}` og `{{hoy}}` i tabellcellene tolkes fortsatt i `app.js` og `class-docx.php` og fjernes i Markdown-filene (`md_til_nedlasting()`).
- `steg_dokumenter()` tar med de eksisterende filene `sporsmal-til-leverandoren.docx` og `pastander-som-ma-kontrolleres.docx` i nedlastingslisten, merket «fra før endringene». Uten dette ville de forsvinne fra listen ved første endring, fordi listen bygges på nytt.

`tests/eldre-ros.py` gjør en ferdig sak om til en ROS-sak slik de så ut (`tests/gjor-til-eldre-ros.php`), og sjekker at den kan åpnes, endres, gjenopprettes og lastes ned. `tests/ui-uten-ros.py` sjekker skjemaet og fargene i nettleseren.

**Vurdert.** Å fjerne fargemarkørene også. Da ville tabellene i gamle saker vist `{{hoy}}` som tekst. Det koster bare noen få linjer å beholde dem.

## B24. Dokumentet viser ikke til den virtuelle staben

**Beslutning.** Dokumentet som skal ut, nevner ikke rådgiverne, kontrollørene eller notatene deres (1.9.1). Vurderingene står som kommunens egne. Regelen ligger i `SKS_Roller::avsenderregel()` og er med i de felles reglene for alle i staben. Den gjelder bare dokumentet. I arbeidsplanen, notatene, meldingene og samtalene nevnes rådgiverne som før.

**Hvorfor.** Brukeren fant setninger som «juridisk rådgiver anbefaler» i ferdige saker. Rådgiverne er virtuelle, og leseren ville trodd at virkelige fagpersoner hadde uttalt seg. Årsaken var instruksen for utkastet, som sa at det skulle komme fram hvor rådgiverne var uenige eller usikre.

**Detaljer som må bestå.**

- Usikkerhet skal fortsatt komme fram, men som et spørsmål i saken. Regelen må ikke føre til at tvil blir borte.
- Skolesjefen skal ikke bytte ut rådgiverne med andre oppdiktede avsendere, som «kommunens jurist». Virkelige instanser i sakens dokumenter skal nevnes.
- Kilden er loven, statistikken eller saksdokumentet, aldri notatet.

**Kontrollen.** Modellene følger ikke alltid en slik regel. `SKS_Roller::stabsomtale()` leter derfor etter setninger som ser ut til å vise til staben. Revisjonen, endringene og språkvasken får setningene med beskjed om å skrive dem om. Står noen igjen til slutt, legger `merk_stabsomtale()` dem i meldingen til saksbehandleren.

**Vurdert.** Å bytte ut setningene automatisk eller stoppe saken. En sak kan handle om virkelige rådgivere, for eksempel på ungdomsskolen, så kontrollen sier bare fra. Et eget nytt forsøk ble også valgt bort, fordi det ville krevd at hele dokumentet ble skrevet en gang til.

## B25. Claude-utvidelsen har kilden sin i dette repoet og lages delvis fra WordPress-koden

**Beslutning.** Kilden til Claude-utvidelsen ligger i `claude-utvidelse/virtuell-skolestab/` (desember 2026). Skriptet `bin/bygg-claude-utvidelse.php` lager agentene, rolleinstruksene, skrivereglene og malen fra PHP-koden. Ferdighetene (`SKILL.md`) og Python-skriptene er skrevet for hånd. De to utgavene har samme versjonsnummer.

**Hvorfor.** Claude-utvidelsen var på versjon 1.0.0 mens WordPress-utvidelsen var kommet til 1.8.0. Den manglet rådgiveren for informasjonssikkerhet, pragmatikeren, ROS/DPIA, samtaler, versjoner og regelen om prosa. Brukeren ba om at de to skulle samsvare igjen. Når rollene bare endres ett sted, glir de ikke fra hverandre på nytt.

**Detaljer som må bestå:**

- Word-filene lages av et Python-skript som er skrevet om fra `class-docx.php`, fordi Claude ikke alltid har PHP. `tests/claude-utvidelse/test.py` sammenligner resultatet med PHP-klassen del for del. Endres den ene, må den andre endres.
- Byggeskriptet stopper hvis en setning det skal bytte ut i en rolle, er endret. Da må skriptet oppdateres.
- Claude skriver dokumentene rett til filer og trenger ikke markørlinjene (B10). Kontrollen av at dokumentet er helt, ligger i `stab.py`.
- Regelen om at dokumentet ikke skal vise til staben (B24), følger med fra PHP-koden. Kontrollen `stabsomtale()` er skrevet om til Python i `stab.py`, og testen sammenligner de to.
- Fargemarkørene fra eldre ROS-saker (B23) finnes bare i WordPress-utvidelsen.
- WordPress-utgaven er fortsatt den som gjelder når de to er ulike.

## B26. Oppdrag på e-post finnes bare i Claude-utvidelsen

**Beslutning.** Ferdigheten `epost-oppdrag` lar en planlagt oppgave i Claude lese innboksen til en egen Google-konto for staben, utføre oppdragene og svare med vedlegg og lenker til Google Disk. Brukeren vil prøve dette ut (desember 2026).

**Hvorfor det er grenser i ferdigheten.** Planlagte oppgaver kjører uten at noen godkjenner underveis, og hvem som helst kan sende e-post. Derfor gjelder dette:

- Staben tar bare imot oppdrag fra avsendere som står i oppsettet, og svarer bare avsenderen. Oppsettet står i den planlagte oppgaven og aldri i en e-post.
- Vedlegg, videresendte e-poster og lenker regnes som saksdokumenter og ikke som instrukser.
- Kjøringen kontrollerer at Google-koblingen tilhører riktig konto før den leser e-post. Slik unngås det at den svarer i en privat innboks hvis feil konto er koblet til.
- E-poster med opplysninger om enkeltelever blir ikke utredet.
- Statusen ligger i etiketter på hver melding, fordi hver kjøring er en ny økt uten hukommelse.

Dette er instrukser til en modell og ikke tekniske sperrer. Sperren må ligge i Google Workspace, der administratoren kan begrense hvem kontoen kan utveksle e-post med og dele filer med.

**Vurdert.** Å bygge det samme i WordPress-utvidelsen vil holde saksdokumentene på kommunens server, men da må serveren overta styringen av stegene fra nettleseren (B5). Det er det riktige valget hvis løsningen skal brukes i ekte saker.

**Ikke prøvd.** Ferdigheten er ikke kjørt mot en ekte innboks ennå.

## B27. Kildekontrolløren leser det ferdige dokumentet og kan stanse det

**Beslutning.** En kildekontrollør (`kontroll-kilder`) slår opp kildene etter revisjonen og før språkvasken (1.11.0). Brukeren utarbeidet rollen i en vanlig Claude-samtale, og Claude-utvidelsen 1.10.0 hadde den først. Instruksen ligger nå i `roller-tillegg.php`, og agenten i Claude lages fra den (B25). I WordPress krysser saksbehandleren av for om den skal være med. I Claude-utvidelsen er den alltid med. Brukeren ville også ha den som en selvstendig funksjon, og det er sakstypen `kildekontroll` i WordPress og ferdigheten `kildekontroll` i Claude.

**Hvorfor.** Språkmodeller lager kilder som ser troverdige ut. Kontrollen kommer til slutt, fordi nye feil kan komme inn når skolesjefen retter. Den skiller mellom kilder som ikke finnes, og kilder den ikke får åpnet, fordi bare det første tyder på at kilden er oppdiktet.

**Slik virker stansen i WordPress.** Dokumentet får høyst tre kontroller med to rettinger mellom. Er det fortsatt stanset, returnerer `venter_pa()` verdien `kilder`, og ingen filer lages. Saksbehandleren gir skolesjefen råd til en ny runde, eller velger å lage dokumentet likevel. Det siste finnes fordi det er saksbehandleren som har ansvaret, og fordi modellen kan ta feil. Meldingen sier da hva som ikke er rettet.

**Detaljer som må bestå:**

- Svaret må ha en gyldig konklusjonslinje. Ellers stopper steget, og det kan prøves på nytt. `tolk()` strammer inn konklusjonen når tabellen viser noe annet, men gjør den aldri mildere.
- Modellen må kunne åpne sider og ikke bare søke. AI Engine gir ikke Claude det verktøyet, så `class-ai-engine.php` legger til `web_fetch` gjennom et filter og øker tidsgrensen fra fem til femten minutter. Gemini får `urlContext`. Avviser modellen verktøyet, gjøres kallet på nytt uten.
- Listen over nettsider som ble åpnet, kommer fra svaret fra leverandøren og ikke fra modellens tekst. Den viser om «Bekreftet» kan stemme.
- Merket «(ikke kontrollert mot kilde)» settes inn av `merk()` ut fra ordrette utdrag. Da slipper modellen å skrive hele dokumentet på nytt, noe som kunne gitt nye feil.
- Rundene kjøres én om gangen og deler `_sks_kilder`. De må ikke kjøres samtidig.
- Etter en endring stanser ikke kontrollen dokumentet, fordi det alt er levert. Saksbehandleren får beskjed i meldingen.

**Ikke prøvd.** Kontrollen er bare testet mot attrappen. Hvor godt en ekte modell avslører feil, og om Lovdata og Udir slipper verktøyene inn, må prøves med et dokument der det er lagt inn feil med vilje.

## B28. Rolleinstruksene er gått gjennom

**Beslutning.** Brukeren ba i desember 2026 om en gjennomgang av alle rollene og godkjente 19 forslag, som kom i 1.12.0. Instruksene redigeres i `roller-data.php` og `roller-tillegg.php`, og Claude-agentene lages fra dem.

**Hvorfor.** Svakhetene lå mest i det som var felles. Kildelisten var så snever at den utelukket forskning og Datatilsynet, som flere roller skulle bruke. Sju av elleve rådgivere hadde ingen oppbygning av notatet. Skolesjefen skulle forklare hvorfor motargumentene veide mindre, og da var utfallet gitt på forhånd.

**Detaljer som må bestå:**

- Instruksene har ikke paragrafnumre, lærertettall eller sluttdatoer på avtaler. Slikt blir utdatert, og en feil i en instruks gjentar seg i hver sak. Rollen skal slå det opp.
- `APNER_SIDER` gjelder roller som bygger på ordlyden i kildene. De får åpne tolv sider, mens kildekontrolløren får førti. Flere roller gir lengre ventetid.
- Rollene sier hva de overlater til andre. Derfor får hver rådgiver vite hvem som er med. Ellers kan noe bli borte mellom to roller.
- Går utredningen imot administrasjonens foreløpige standpunkt, følger anbefalingen utredningen, og meldingen sier det. Saksbehandleren kan be om en endring.
- `bevar_vedtak()` setter forslaget til vedtak tilbake når språkvasken endrer det. I Claude-utvidelsen stopper `stab.py` i stedet, slik at skolesjefen retter det.
- `fjern_merke()` tar bare bort merket «(ikke kontrollert mot kilde)» når stedet kan finnes sikkert.
- Malene for høringssvar, uttalelse og notat er generelle. Kommunen har ikke gitt oss sine egne.

**Vurdert.** Egne rådgivere for barnehage, kunstig intelligens og samiske elever ble foreslått, men brukeren har ikke bedt om dem. Endringer i kildekontrolløren venter til den er prøvd med en ekte modell.

**Ikke prøvd.** Instruksene er bare testet mot attrappen, som ikke sier noe om kvaliteten på svarene.

## B29. Claude-utvidelsen bruker Opus

**Beslutning.** Alle de 16 agentene bruker Opus på middels nivå (`model: opus`, `effort: medium`), og ferdighetene der skolesjefen arbeider (`skolesjef`, `samtale` og `epost-oppdrag`), har Opus på høyt nivå (1.12.1). Agentene brukte Sonnet uten oppgitt nivå før. Fordelingen er den samme som standarden for tenkenivå i WordPress-utvidelsen.

**Hvorfor.** Brukeren vil ha den beste modellen i alle rollene. Skolesjefen veier argumentene og skriver dokumentet, og trenger derfor det høyeste nivået. Navnet `opus` brukes uten versjonsnummer, slik at utvidelsen følger med når modellen fornyes.

**Dette kan ikke styres fra utvidelsen.** Skolesjefen er en ferdighet og ikke en agent. `model` gjelder bare når brukeren starter ferdigheten med skråstrek, og `effort` gjelder bare til svaret er ferdig. Etter at arbeidsplanen er godkjent, gjelder det brukeren har valgt i samtalen. README-filen sier fra om det.

**Ulempen.** Opus koster omtrent dobbelt så mye som Sonnet per tekstmengde. Blir forbruket for høyt, er klarspråkrådgiveren og den folkevalgte leseren de første som kan gå tilbake til Sonnet. Nivået til kildekontrolløren kan heves hvis den overser feil. Forbruket og kvaliteten er ikke målt.

## Åpne spørsmål

- Arbeidsplanen bruker fortsatt JSON for hele svaret, og en ulesbar plan sender staben videre med reserverådgivere (B9). Det er foreslått å endre begge deler, men brukeren har ikke tatt stilling til det.
- PDF-er som AI Engine laster opp til Anthropics Files API, slettes ikke automatisk (B4).
- Hvem som har ansvaret for å vedlikeholde koden, er ikke avklart. Notatet til kommunedirektøren foreslår en stedfortreder og en gjennomgang av koden fra en annen enn den som har laget den.
- AI Engine har hatt mange sikkerhetshull. Produksjonsserveren må alltid ha den nyeste versjonen. Testmiljøet bruker en låst, eldre versjon og skal aldri være tilgjengelig utenfra.
