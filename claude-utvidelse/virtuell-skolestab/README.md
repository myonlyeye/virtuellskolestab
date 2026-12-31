# Virtuell skolestab for Claude

En skolesjef med en fast stab av rådgivere og kontrollører som utreder saker fra oppvekstsektoren. Utvidelsen følger WordPress-utvidelsen med samme versjonsnummer: rollene, malene og skrivereglene er de samme.

## Ferdighetene

- `skolesjef` leder arbeidet fra arbeidsplan til ferdig dokument, og tar imot endringer og spørsmål etterpå.
- `samtale` lar deg drøfte et spørsmål med staben uten at det skrives noe dokument.
- `kildekontroll` slår opp kildene i en tekst brukeren har fra før.
- `ny-sak` gjør klar en saksmappe med bestilling.
- `epost-oppdrag` behandler oppdrag som er sendt på e-post til stabens egen Google-konto. Den trenger koblingene til Gmail og Google Disk.

Staben har elleve rådgivere, fire kontrollører og en klarspråkrådgiver. Kildekontrolløren leser til slutt og kan stanse leveransen. Her er den med i alle saker. I WordPress-utvidelsen krysser saksbehandleren av for om den skal være med.

## Modell og tenkenivå

Rådgiverne, kontrollørene og klarspråkrådgiveren bruker Opus på middels nivå, uansett hva som er valgt i samtalen. Skolesjefen skal bruke Opus på høyt nivå, men arbeider i selve samtalen og kan bare styres delvis herfra. Modellen gjelder når du starter med `/virtuell-skolestab:skolesjef`, og nivået gjelder til skolesjefen har svart. Velg derfor Opus og høyt nivå i samtalen når du arbeider med en sak.

## Bruk

I Claude Code og i Cowork arbeider rådgiverne som egne agenter, flere samtidig. Start med `/virtuell-skolestab:ny-sak`, legg dokumentene i `kilder/`, og sett i gang skolesjefen med `/virtuell-skolestab:skolesjef`. I vanlig chat gjør skolesjefen rådgivernes arbeid selv, én rolle om gangen, etter de samme instruksene.

Word-filene lages av `skills/skolesjef/scripts/stab.py`, som bare trenger Python.

## Data

Utvidelsen sender ikke noe videre på egen hånd, bortsett fra når `epost-oppdrag` svarer på e-post. Rådgiverne kan søke på nettet etter lovtekst, statistikk og veiledere. Legg ikke inn personopplysninger om enkeltelever eller enkeltansatte uten at det er avklart. Kontroller alltid lovhenvisninger, tall og sitater før en sak sendes ut.
