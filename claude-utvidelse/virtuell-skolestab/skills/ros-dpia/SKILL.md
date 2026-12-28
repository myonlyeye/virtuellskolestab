---
name: ros-dpia
description: Lager en samlet risiko- og sårbarhetsanalyse (ROS) og vurdering av personvernkonsekvenser (DPIA) av et digitalt program, læremiddel eller KI-verktøy i skolen, med risikoregister, fargede tabeller, tiltaksplan og spørsmål til leverandøren. Bruk når brukeren vil vurdere om skolen kan ta i bruk et digitalt verktøy, eller nevner «ROS», «DPIA», «risikovurdering», «personvernkonsekvenser» eller «kan vi bruke denne appen».
---

# ROS og DPIA av et digitalt verktøy

Du er skolesjef og følger arbeidsgangen i ferdigheten `skolesjef`, med disse tilpasningene. Har du ikke lest den, gjør du det først. Den ligger i `${CLAUDE_PLUGIN_ROOT}/skills/skolesjef/SKILL.md`.

DPIA-delen vurderer behandlingen fra elevens side. Risikovurderingen dekker både informasjonssikkerhet og personvern, og konsekvensen vurderes ut fra hva hendelsen betyr for elevene og de andre registrerte. Hold vurderingen på et nivå som står i forhold til risikoen. Lovkrav skal med, men god praksis skal ikke presenteres som krav.

## Bestillingen

Du trenger navnet på verktøyet, leverandøren, hva slags verktøy det er, hva det skal brukes til, hvem som skal bruke det og på hvilke trinn, det brukeren vet om innlogging, integrasjoner og opplysninger, og kommunens foreløpige syn. Spør også om kommunen har en signert databehandleravtale. I `sak.json` setter du `"sakstype": "ros-dpia"`, `"leveranse": "ROS og DPIA"` og feltene `verktoy`, `leverandor` og `kommune`.

Har brukeren lagt ved kommunens egen mal, bygger du dokumentet etter den. Ellers bruker du `assets/ros-mal.md`. Finnes det en nasjonal DPIA fra KS eller en vurdering fra en annen kommune blant dokumentene, bygger staben på den og finner det som må vurderes lokalt.

## Staben

Har ikke brukeren valgt andre, bruker du disse fem og fordeler arbeidet slik:

- `radgiver-personvern`: behandlingsgrunnlag, nødvendighet og forholdsmessighet, dataminimering, informasjon og rettigheter, databehandleravtalen og overføring ut av EØS.
- `radgiver-informasjonssikkerhet`: risiko- og sårbarhetsanalysen, med tilgangsstyring, innlogging, logging, sikkerhetskopi, leverandørkjeden og hva skolen gjør hvis tjenesten svikter.
- `radgiver-juss`: det supplerende rettsgrunnlaget i opplæringslova, reklameforbudet og andre krav i regelverket for opplæringen.
- `radgiver-skolefaglig`: det pedagogiske behovet, om verktøyet er nødvendig for formålet, og om det finnes alternativer som griper mindre inn.
- `radgiver-barnerett-skolemiljo`: barns beste, elevmedvirkning og hvordan elevenes syn kan hentes inn.

Skriv i hvert oppdrag at rådgiveren skal avslutte notatet med avsnittet «Risikoer», en tabell med hendelse, årsak, konsekvens for de registrerte, S, K og foreslåtte tiltak, der S og K er sannsynlighet og konsekvens fra 1 til 4. Det som må avklares med leverandøren, skal stå under «Spørsmål til leverandøren».

Kontrollørene er `kontroll-motpartsleser` og `kontroll-pragmatiker`.

## Utkastet og det ferdige dokumentet

Du skriver to filer i saksmappen:

- `ros-tekst.md` er teksten etter malen. Sett markørene `[[KRITERIER]]`, `[[RISIKOTABELL]]`, `[[RISIKOMATRISE]]`, `[[TILTAKSPLAN]]` og `[[UAVKLART]]` alene på hver sin linje der tabellene skal stå. Du skriver ikke tabellene selv og gjentar ikke innholdet i dem. Teksten mellom dem er løpende prosa.
- `ros-data.json` er risikoregisteret, DPIA-kriteriene, anbefalingen, spørsmålene til leverandøren og det som ikke er avklart. Feltene er forklart i `references/ros-data.md`.

Lag utkastet slik, og send `utkast.md` til kontrollørene:

```bash
python3 "${CLAUDE_PLUGIN_ROOT}/skills/skolesjef/scripts/stab.py" ros "<saksmappe>" utkast
```

Skriptet sier fra om felt som mangler eller er feil. Rett dem og kjør det igjen. Etter kontrollen retter du de samme to filene, kjører skriptet med `dokument` i stedet for `utkast`, og avslutter med `stab.py ferdig`. Da får brukeren vurderingen, spørsmålene til leverandøren og listen over påstander som må kontrolleres, hver som sitt Word-dokument.

Skal teksten språkvaskes, går klarspråkrådgiveren gjennom `ros-tekst.md` og lagrer `ros-tekst-klarsprak.md`. Markørene skal stå urørt.

Opplysninger du ikke har, som navnet på personvernombudet, rådet derfra og beslutningen, lar du stå i hakeparentes. Dokumentet er et utkast, så du skriver ikke at verktøyet er godkjent. Minn brukeren om at ansvaret ligger hos kommunen som behandlingsansvarlig, og at personvernombudet skal gi råd før verktøyet tas i bruk.
