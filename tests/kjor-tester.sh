#!/usr/bin/env bash
# Kjører testene mot REST-API-et. Tjenerne må gå (tests/start.sh).
# Nettlesertestene (ui-*.py, mdui.py) kjøres hver for seg og krever Playwright med Chromium.
set -uo pipefail
cd "$(dirname "$0")"
rm -f treg treg-sporsmal langt-notat prikker sporsmal-feil samtale-feil-juss tom-plan darlig-plan avvis-store nevner-radgivere kilder-stans kilder-stans-alltid kilder-forbehold kilder-ugyldig avvis-apning merker-kilde endrer-vedtak
feil=0
# Rekkefølgen betyr noe: samtaletestene bruker saken fra flyt.py, og mdtest.py den siste ferdige saken.
for t in flyt.py samtaletest.py samtaletest2.py mdtest.py samtaleflyt.py eldre-ros.py stabsomtale.py kildekontroll.py roller.py; do
	echo "=== $t"
	if ! timeout 400 python3 "$t"; then
		echo "!!! $t feilet"
		feil=$((feil + 1))
	fi
done
echo
[ "$feil" -eq 0 ] && echo "Alle testene gikk gjennom." || echo "$feil test(er) feilet."
exit "$feil"
