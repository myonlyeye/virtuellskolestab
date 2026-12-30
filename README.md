# Virtuell skolestab

En WordPress-utvidelse der en virtuell skolesjef og stab av rådgivere og kontrollører utreder og skriver saksdokumenter for oppvekstsektoren: saksframlegg, uttalelser, høringssvar og notater. Saksbehandleren kan også drøfte et spørsmål med staben uten at det skrives noe dokument, og gjøre samtalen om til en sak etterpå. En kildekontrollør kan slå opp kildene i dokumentet før det leveres, eller i en tekst saksbehandleren har fra før.

Skolesjefen lager en arbeidsplan og gir rådgiverne oppdrag. Rådgiverne skriver hvert sitt notat, og skolesjefen skriver utkastet. Kontrollørene leser utkastet kritisk før skolesjefen ferdigstiller dokumentet. Saksbehandleren kan be om endringer, stille staben spørsmål om arbeidet og laste ned dokumentene som Word eller Markdown.

Utvidelsen henter språkmodellene fra [AI Engine](https://wordpress.org/plugins/ai-engine/) og virker med Claude, Gemini og OpenAI. Alt som lages, er utkast som saksbehandleren må kontrollere.

## Installere

Kjør `bin/pakk.sh` og last opp zip-filen fra `dist/` under Utvidelser → Legg til ny → Last opp i WordPress. AI Engine må være installert og satt opp med minst én modell. Innstillingene ligger under Innstillinger → Virtuell skolestab, og blokken heter «Virtuell skolestab».

## Utvikle og teste

Se `CLAUDE.md` for hvordan utvidelsen er bygd opp, `docs/beslutninger.md` for hvorfor den er bygd slik, og `tests/` for testmiljøet:

```bash
tests/oppsett.sh && tests/start.sh && tests/kjor-tester.sh
```

## Lisens

GPL. Se `LICENSE`.
