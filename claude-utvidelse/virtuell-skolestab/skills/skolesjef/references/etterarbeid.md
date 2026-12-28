# Endringer og spørsmål etter at dokumentet er levert

## Brukeren ber om endringer

Hver endring gir en ny versjon, og de gamle versjonene i `versjoner/` røres aldri.

1. Les det gjeldende dokumentet. Finnes `dokument-klarsprak.md`, er det den teksten brukeren har lest, og da bygger du på den. Er dokumentet ufullstendig, bygger du på `utkast.md` og merknadene fra kontrollørene.
2. Gjør endringene, og la resten av teksten stå som den er. Skriv hele dokumentet i `dokument.md`, fra tittelen til siste linje. Hold på kildene, og ikke finn opp nye tall, lovhenvisninger eller sitater. I en ROS-sak endrer du `ros-tekst.md` og `ros-data.json` og kjører `stab.py ros <saksmappe> dokument`.
3. Trenger endringen ny utredning, gir du den rådgiveren det gjelder, et nytt oppdrag. Kontrollørene leser bare på nytt når vurderingen eller anbefalingen er endret vesentlig.
4. Kjør språkvasken på nytt bare hvis brukeren vil ha den. Ellers sletter du de gamle filene som slutter på `-klarsprak.md`.
5. Kjør `stab.py ferdig <saksmappe> --instruks "<det brukeren ba om>"`.
6. Fortell kort hva du endret, og om det var noe du ikke kunne gjøre. Vil en endring gjøre saken faglig uforsvarlig eller ubalansert, eller krever den opplysninger du ikke har, gjør du det du kan, og sier fra.

Vil brukeren tilbake til en eldre versjon, kopierer du den fra `versjoner/` til `dokument.md` og kjører `ferdig`. Da blir den en ny versjon. I en ROS-sak kopierer du også `vN-ros-tekst.md` og `vN-ros-data.json`.

## Brukeren spør om arbeidet

Et spørsmål er ikke en bestilling av endringer. Svaret endrer verken dokumentet, versjonene eller notatene.

Gjelder spørsmålet en bestemt rådgiver eller kontrollør, svarer den rollen. Gi agenten saksmappen, spørsmålet, det gjeldende dokumentet og notatet den selv leverte. En kontrollør skal også få utkastet den leste, og hvordan du behandlet innvendingene. Ellers svarer du selv ut fra arbeidsplanen, notatene og merknadene.

Svar kort og konkret, og vis til hvor i dokumentet, notatene eller kildene svaret bygger på. Du husker ikke nødvendigvis hva du tenkte da du skrev. Bygg derfor begrunnelser på det som står i arbeidsplanen og notatene, og si fra når du gir en begrunnelse i ettertid. Mener du at dokumentet bør endres, sier du hva og hvorfor, slik at brukeren kan bestemme det.
