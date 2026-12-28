# Feltene i ros-data.json

Filen er ett JSON-objekt med disse feltene. Skriptet lager tabellene, fargene og nummereringen av dem.

- «risikoer»: risikoregisteret. Hver risiko er en uønsket hendelse med «kategori» (Konfidensialitet, Integritet, Tilgjengelighet eller Personvernprinsipper), «hendelse», «arsak» (årsak og sårbarhet), «konsekvens» (for elevene og de andre registrerte, eller for opplæringen når hendelsen bare rammer driften), «eksisterende» (tiltak kommunen allerede har), «s» og «k» (sannsynlighet og konsekvens før nye tiltak, fra 1 til 4), «tiltak» (nye tiltak), «ansvarlig» (en rolle, for eksempel systemeier eller rektor, ikke et navn) og «rs» og «rk» (sannsynlighet og konsekvens etter de nye tiltakene). Sannsynlighet: 1 lite sannsynlig, 2 mindre sannsynlig, 3 sannsynlig, 4 svært sannsynlig. Konsekvens: 1 ubetydelig, 2 moderat, 3 alvorlig, 4 svært alvorlig. Slå sammen like risikoer fra notatene, og ta bare med risikoer som er reelle for dette verktøyet. Et kort register med konkrete risikoer er bedre enn et langt med generelle. List risikoene etter kategori i rekkefølgen konfidensialitet, integritet, tilgjengelighet og personvernprinsipper. De nummereres R1, R2 og så videre i den rekkefølgen, og du kan bruke numrene når du viser til dem i teksten.
- «kriterier»: vurderingen av hvert DPIA-kriterium med «kriterium», «oppfylt» (true eller false) og en kort «begrunnelse». Kriteriene er:
  - `evaluering`: Evaluering eller poengsetting. For eksempel læringsanalyse som rangerer, kategoriserer eller forutsier elevenes prestasjoner.
  - `automatisk`: Automatiserte avgjørelser med rettslig eller tilsvarende betydelig virkning. Systemet tar avgjørelser om eleven uten at et menneske vurderer saken.
  - `monitorering`: Systematisk monitorering. For eksempel logging av aktivitet, skjermovervåking eller kartlegging av nettbruk.
  - `saerlige`: Særlige kategorier eller opplysninger av svært personlig karakter. Helse, spesialundervisning, skolemiljøsaker, barnevern og lignende.
  - `skala`: Behandling i stor skala. Mange elever, mange typer opplysninger, lang lagringstid eller stort geografisk omfang.
  - `sammenstilling`: Sammenstilling av datasett. Opplysninger fra flere kilder eller systemer kobles sammen.
  - `sarbare`: Sårbare registrerte. Barn regnes som sårbare registrerte. Kriteriet er nesten alltid oppfylt i grunnskolen.
  - `innovativ`: Innovativ bruk eller ny teknologi. For eksempel kunstig intelligens, biometri eller ny bruk av kjent teknologi.
  - `hindrer`: Behandlingen hindrer de registrerte i å utøve en rettighet eller bruke en tjeneste. For eksempel at eleven ikke har noe alternativ til å bruke tjenesten.
- «anbefaling»: én av `ta-i-bruk` (kan tas i bruk), `med-tiltak` (kan tas i bruk når tiltakene i tiltaksplanen er gjennomført), `avklaring` (må avklares med leverandøren før kommunen tar stilling), `ikke` (bør ikke tas i bruk).
- «leverandorsporsmal»: konkrete spørsmål kommunen bør sende leverandøren, skrevet slik at de kan sendes som de er. Ta med det som må avklares for at vurderingen skal holde.
- «uavklart»: påstander og forutsetninger i vurderingen som staben ikke har kunnet kontrollere, for eksempel opplysninger fra leverandørens nettside, det rådgiverne husker om regelverket, eller antakelser om hvordan verktøyet skal brukes. Hver har «pastand», «hvorfor» (hvorfor den ikke er kontrollert) og «avklaring» (hvordan den kan kontrolleres).
