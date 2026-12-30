---
name: kildekontroll
description: Kontrollerer kildene i en tekst brukeren har fra før, uten at det blir en sak for staben. Slår opp lovhenvisninger, tall, sitater, forskning og rapporter, og ser om kildene finnes og sier det teksten bruker dem til. Bruk når brukeren vil vite om kildene i et dokument, et notat, en rapport eller en tekst fra en språkmodell holder. Trigger på «sjekk kildene», «kontroller kildene», «kildekontroll», «finnes denne rapporten», «stemmer henvisningene» og «er kildene oppdiktet».
---

# Kildekontroll av en tekst

Brukeren vil ha kontrollert kildene i en tekst staben ikke har skrevet. Teksten skal ikke skrives om, og det skal ikke lages noen sak.

## Slik gjør du det

1. Finn teksten. Den kan være limt inn, lastet opp eller ligge i en fil. Er det uklart hvilken tekst brukeren mener, spør du.
2. Lag mappen `kildekontroll-<kort navn>/` der brukeren arbeider, med undermappene `kilder/` og `notater/`. Lagre teksten uendret som `dokument.md`, eller kopier filen dit. Dokumenter brukeren har lagt ved som kilder, kopierer du til `kilder/`.
3. Gi oppdraget til agenten `kontroll-kilder`. Oppdraget sier hvilken mappe og hvilken fil det gjelder, at teksten ikke er skrevet av staben, at det ikke finnes noen saksbestilling eller noen notater fra rådgivere, og at merknadene skal være skrevet til brukeren.
4. Les `notater/kontroll-kilder.md`. Se om tabellen og konklusjonen stemmer overens. Er en kilde ikke funnet, skal konklusjonen være «Stanset».
5. Fortell brukeren hva kontrollen viste: konklusjonen, det som må rettes, og det brukeren må kontrollere selv. Gi brukeren filen med alle merknadene.

«Stanset» betyr her at teksten har feil som må rettes før den brukes. Rett bare teksten hvis brukeren ber om det. Rett da etter det originalen sier, eller stryk påstanden, og let ikke etter en annen kilde for å beholde den.

Er teksten lang, sier du fra om at kontrollen tar tid. Får du ikke startet agenten, gjør du kontrollen selv etter instruksen til `kontroll-kilder` i `../skolesjef/references/roller.md`. Har du ikke tilgang til nettet, kan du bare kontrollere mot dokumentene du har fått. Si det til brukeren.

Kontrollen kan overse feil. Be brukeren ta stikkprøver av det som betyr mest.
