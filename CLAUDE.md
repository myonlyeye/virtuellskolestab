# Virtuell skolestab

En WordPress-utvidelse (en blokk) der en skolesjef og en stab av rådgivere og kontrollører skriver saksdokumenter for oppvekstsektoren ved hjelp av språkmodeller: saksframlegg, uttalelser, høringssvar og notater. Den har også en samtale med staben der det ikke skrives noe dokument. Den brukes i Randaberg kommune og kjører på en egen, lukket VPS i EU/EØS. Bare ansatte har tilgang.

Brukeren er fagperson i oppvekstsektoren og ikke utvikler. Forklar endringer i vanlig språk. Si tydelig fra om noe er usikkert eller ikke testet.

## Språk og skrivemåte

All tekst skrives på norsk bokmål som er tenkt på norsk og ikke oversatt fra engelsk. Det gjelder grensesnittet, instruksene til modellene, kommentarene i koden, endringsloggen og svarene til brukeren.

- Skriv løpende prosa med tydelige overganger. Bruk lister bare til likeverdige ting som skal ramses opp.
- Ikke bruk substantiverte overskriftsfraser som «det som holder» eller «den harde saken».
- Unngå anglisismer og substantivsyke. Bruk fagtermer som finnes i norsk faglitteratur, og forklar dem heller enn å lage nye.
- Navn på klasser, funksjoner, variabler, CSS-klasser og REST-ruter er norske (`steg_utkast`, `kontrollorer`, `sks-samtale`). Bruk ikke æ, ø og å i identifikatorer (`radgiver`, `sporsmal`, `oppfolging`). Hold fast ved dette.
- Endringsloggen i `virtuell-skolestab/readme.txt` skrives for brukeren, ikke for utviklere.

## Les beslutningsloggen

`docs/beslutninger.md` forklarer hvorfor utvidelsen er bygd slik den er, hva som er prøvd før, og hva brukeren har bestemt. Les den før større endringer, og særlig før du forenkler noe som ser unødvendig komplisert ut. Når du tar en ny beslutning som en senere utvikler bør kjenne til, legger du den til der.

## Flere tråder samtidig

Hent alltid de andre grenene (`git fetch origin`) og se etter åpne pull requests før du begynner. I desember 2026 fjernet to tråder den samme sakstypen hver for seg, og begge kalte resultatet 1.9.0.

## Mappene

- `virtuell-skolestab/` er selve utvidelsen. Det er bare denne mappen som lastes opp til WordPress.
- `claude-utvidelse/virtuell-skolestab/` er den samme staben som utvidelse i Claude. Agentene, malen og filene i `references/` som gjelder roller og skriveregler, lages av `bin/bygg-claude-utvidelse.php` og skal ikke endres for hånd (se B25 i beslutningsloggen). Oppdrag på e-post finnes bare her (B26).
- `tests/` er testmiljøet: en falsk modelltjener, oppsett av et lokalt WordPress og testskriptene.
- `docs/` har beslutningsloggen.
- `bin/pakk.sh` lager `dist/virtuell-skolestab-<versjon>.zip` til opplasting. `bin/pakk-claude.sh` lager pakken til Claude.

## Slik er utvidelsen bygd opp

Filene i `virtuell-skolestab/includes/`:

- `class-orkestrering.php` er kjernen. Den inneholder fasene, stegene, instruksene til modellene og tolkingen av svarene.
- `class-rest.php` har REST-rutene under `virtuell-skolestab/v1`. `tilstand()` er alt nettleseren får vite om en sak.
- `class-sak.php` lagrer sakene som en privat posttype, `sks_sak`. Filene til hver sak ligger i en egen mappe under `uploads/virtuell-skolestab/`, med undermappene `kilder`, `notater`, `ut`, `logg` og `versjoner`.
- `class-samtale.php` håndterer spørsmål til staben i ferdige saker og sakstypen `samtale`.
- `class-kildekontroll.php` tolker svaret fra kildekontrolløren, merker opplysninger i dokumentet og skriver beskjeden til saksbehandleren. Stegene ligger i `class-orkestrering.php`. Sakstypen `kildekontroll` kontrollerer en tekst staben ikke har skrevet (B27).
- `class-roller.php`, `roller-data.php` og `roller-tillegg.php` inneholder skolesjefen, rådgiverne og kontrollørene med instruksene sine. Felles skriveregler står i `felles_regler()` og `formregel()`, oppbygningen av notatene i `notatform()` og malene i `maler()`. Skriv ikke paragrafnumre, tall eller datoer som kan bli endret, i instruksene (B28).
- `class-motor.php`, `class-ai-engine.php` og `class-gemini.php` står for modellkallene. Alt går gjennom oppsettet i AI Engine, og utvidelsen har ingen egne API-nøkler. Google-miljøer kalles direkte med Gemini-API-et, alltid med `store: false`. Claude får adaptiv tenkning og `output_config.effort` gjennom filteret `mwai_anthropic_body`. Hvis modellen avviser det, gjøres kallet på nytt uten filteret.
- `class-docx.php` lager Word-filene, `class-tekstuttrekk.php` henter tekst ut av opplastede filer, og `class-gjest.php` styrer gjestetilgangen.
- `assets/app.js` er hele grensesnittet, skrevet i ren JavaScript uten byggesteg. Hjelperen `h()` lager DOM-elementer, og `tegn()` tegner siden på nytt og tar vare på rulleposisjon, fokus og markering. Ruller et felt seg tilbake til toppen, mangler det sannsynligvis et `data-rulle`-attributt.

### Nettleseren styrer arbeidet

Serveren gjør ett steg om gangen. `tilstand()` forteller hvilke steg som er klare (`neste`), og `App.prototype.driv()` i `app.js` starter dem med `POST /saker/{id}/kjor` og kjører flere samtidig. Hvert steg har en lås i `wp_options` og en tidsgrense, `UTLOP_SEKUNDER`. Statusen ligger i postmeta: `_sks_o_<nøkkel>` for steg og `_sks_s_<nr>` for spørsmål i samtalen. Når to steg kjører samtidig, skal ikke begge lese, endre og skrive den samme metaverdien. Da skriver hvert steg til sin egen fil, slik innspillene i en samtale gjør.

En vanlig sak går gjennom disse fasene: `plan`, eventuelt `godkjenning`, `utredning` (rådgiverne), `kvalitet` (oppfølgingsspørsmål), `utkast`, `kontroll`, `revisjon`, eventuelt `kildekontroll` (`kildekontroll:N` og `kilderetting:N`, ett steg om gangen), eventuelt `klarsprak`, og til slutt `dokumenter`. Endringer etter at dokumentet er ferdig, lagres som nye versjoner.

I en samtale svarer skolesjefen i stegene `samtale:N:vurder`, `samtale:N:innspill:<rolle>` (høyst tre samtidig) og `samtale:N:svar`. Et direkte spørsmål til en rådgiver eller kontrollør er ett steg, `samtale:N:direkte`.

### Svarformatet fra modellene

Lange tekster skal ikke ligge inne i JSON. Modellen svarer med markørlinjer som `===DOKUMENT===`, `===BEHANDLING===`, `===MELDING===`, `===DATA===` og `===STAB===`. Instruksen bygges med `svarformat()`, og svaret leses med `seksjoner()`. Grunnen er at modellene noen ganger leverte et JSON-skjelett med «...» i hvert felt i stedet for teksten. `ufullstendig()` og `skolesjef_med_kontroll()` fanger slike svar og ber om et nytt forsøk. Ikke gå tilbake til lange tekstfelt i JSON.

## Det brukeren har bestemt

- Grensesnittet skal ikke vise kostnader eller ha sideoverskrift.
- Modellene velges bare i AI Engine. Skolesjefen og rådgiverne har hvert sitt tenkenivå.
- Sakstypen ROS og DPIA (`ros-dpia`) ble fjernet i versjon 1.9.0 og skal lages i en egen utvidelse. Ikke legg den inn igjen. ROS-saker fra før det åpnes som vanlige saker. Fargemarkørene `{{lav}}`, `{{middels}}` og `{{hoy}}` i tabellene og de to ekstra Word-filene i `steg_dokumenter()` er beholdt for de sakene, og `tests/eldre-ros.py` tester dem.
- Vurderingene skrives i løpende prosa med informative mellomtitler, ikke i punktlister.
- Dokumentet som skal ut, skal ikke vise til de virtuelle rådgiverne eller kontrollørene. Vurderingene står som kommunens egne. Regelen ligger i `avsenderregel()`, og `stabsomtale()` finner setninger som bryter den (B24).
- Forslaget til vedtak skal stå ordrett gjennom språkvasken (`bevar_vedtak()`), og anbefalingen skal følge av utredningen, også når den går imot administrasjonens foreløpige standpunkt (B28).
- I Claude-utvidelsen bruker rådgiverne og kontrollørene Opus på middels nivå og skolesjefen Opus på høyt nivå. Agentenes innstilling står i `bin/bygg-claude-utvidelse.php` (B29).
- Kildekontrolløren kan krysses av i skjemaet, og kildekontroll finnes også som egen funksjon i WordPress. I Claude-utvidelsen er kontrollen alltid med (B27).
- Skolesjefen er ikke en fasit. Instruksene ber om kilder og om tydelig beskjed om usikkerhet, og de forbyr oppdiktede tall, lovhenvisninger og sitater.
- Ekte saksdokumenter og personopplysninger skal aldri inn i repoet. Eksempelfilene i `tests/` er oppdiktet (Fjellbygda).

## Testene

Testene kjører mot et lokalt WordPress med SQLite. Alle modellkall går til `tests/mock-gemini.php`, en falsk modelltjener som svarer forutsigbart på hvert steg. Den leser også `mock-anthropic.php` og `mock-openai.php`.

```bash
tests/oppsett.sh      # én gang: henter WordPress, SQLite-integrasjonen og AI Engine, og setter opp nettstedet
tests/start.sh        # starter modell-attrappen (port 8090) og WordPress (port 8080)
tests/kjor-tester.sh  # REST-testene i riktig rekkefølge
tests/stopp.sh
```

Brukerne er `admin` og `saksbehandler`, begge med passordet `passord123`. Siden med blokken er `http://localhost:8080/skolestaben/`. Utvidelsen er lenket inn i testnettstedet, så endringer i koden gjelder med en gang.

Testskriptene skriver ut det de sjekker, og de fleste har ingen `assert`. Les derfor utskriften og ikke bare om skriptet krasjet. Nettlesertestene (`ui-*.py` og `mdui.py`) bruker Playwright med Chromium og lagrer skjermbilder i `tests/`. Se på bildene når du endrer grensesnittet.

Modell-attrappen kjenner igjen stegene på overskriftene i instruksene, for eksempel `## Oppgaven din nå: …`. Endrer du en slik overskrift, må `mock-gemini.php` endres på samme måte. Tomme filer i `tests/` slår på feil og forsinkelser:

- `treg` og `treg-sporsmal` gir trege svar.
- `prikker` gir svar med «...».
- `langt-notat` gir et langt rådgivernotat.
- `sporsmal-feil` og `samtale-feil-juss` gir tomme svar.
- `tom-plan` og `darlig-plan` gir en mangelfull arbeidsplan.
- `nevner-radgivere` gjør at skolesjefen viser til rådgiverne i dokumentet.
- `kilder-stans`, `kilder-stans-alltid`, `kilder-forbehold` og `kilder-ugyldig` styrer hva kildekontrolløren svarer.
- `merker-kilde` gjør at dokumentet har en opplysning som er merket som ikke kontrollert, og `endrer-vedtak` at språkvasken endrer forslaget til vedtak.
- `avvis-apning` gjør at modellen ikke kan åpne nettsider.
- `avvis-store` gjør at modellen avviser `store`.
- `claude-uten-effort` gjør at Claude-attrappen avviser `effort`.

`python3 tests/claude-utvidelse/test.py` kontrollerer at Claude-utvidelsen er oppdatert og gir de samme dokumentene som WordPress-utvidelsen. Den trenger ikke testnettstedet.

Når du legger til en funksjon, skal du lage en test for den på samme måte, og helst også en test i nettleseren.

## Ny versjon

1. Øk versjonsnummeret i `virtuell-skolestab/virtuell-skolestab.php`, både i `Version:` og i `SKS_VERSJON`, og i `Stable tag` i `readme.txt`.
2. Skriv en ny del i endringsloggen i `readme.txt`.
3. Kjør `php -l` på PHP-filene, `node --check virtuell-skolestab/assets/app.js` og testene.
4. Øk versjonsnummeret i `claude-utvidelse/virtuell-skolestab/.claude-plugin/plugin.json`, kjør `php bin/bygg-claude-utvidelse.php`, og ta stilling til om ferdighetene i Claude-utvidelsen må endres på samme måte.
5. Lag pakken med `bin/pakk.sh`. Brukeren laster den opp i WordPress under Utvidelser → Legg til ny → Last opp, og velger å erstatte den gamle versjonen.

## Forslag som ikke er avgjort

Arbeidsplanen bruker fortsatt JSON for hele svaret. Det er foreslått at den går over til markørlinjer som resten. Det er også foreslått at saken stopper med en tydelig melding når planen ikke kan leses, i stedet for å velge rådgivere selv. Brukeren har ikke svart på dette, så spør før du gjør det.
