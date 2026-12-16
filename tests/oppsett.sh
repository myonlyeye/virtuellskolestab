#!/usr/bin/env bash
# Setter opp et lokalt testnettsted i tests/wp: WordPress med SQLite, AI Engine og utvidelsen,
# med falske modelltjenere i stedet for Gemini, Claude og OpenAI. Krever php (8.1 eller nyere),
# curl og unzip. Kjør på nytt etter å ha slettet tests/wp.
set -euo pipefail
cd "$(dirname "$0")"

WP_VERSJON="${WP_VERSJON:-7.1.5}"
AIE_VERSJON="${AIE_VERSJON:-3.9.7}"
SQLITE_VERSJON="${SQLITE_VERSJON:-3.1.3}"

if [ -e wp ]; then
	echo "tests/wp finnes allerede. Slett mappen hvis du vil sette opp testnettstedet på nytt."
	exit 1
fi

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

echo "Henter WordPress $WP_VERSJON, SQLite-integrasjonen $SQLITE_VERSJON og AI Engine $AIE_VERSJON ..."
curl -fsSL "https://wordpress.org/wordpress-${WP_VERSJON}.zip" -o "$tmp/wp.zip"
curl -fsSL "https://downloads.wordpress.org/plugin/sqlite-database-integration.${SQLITE_VERSJON}.zip" -o "$tmp/sqlite.zip"
curl -fsSL "https://downloads.wordpress.org/plugin/ai-engine.${AIE_VERSJON}.zip" -o "$tmp/aie.zip"

unzip -q "$tmp/wp.zip" -d "$tmp"
mv "$tmp/wordpress" wp
unzip -q "$tmp/sqlite.zip" -d wp/wp-content/plugins
unzip -q "$tmp/aie.zip" -d wp/wp-content/plugins
cp wp/wp-content/plugins/sqlite-database-integration/db.copy wp/wp-content/db.php
mkdir -p wp/wp-content/database wp/wp-content/mu-plugins
cp mu-plugins/*.php wp/wp-content/mu-plugins/
cp wp-config.php wp/wp-config.php
# Utvidelsen lenkes inn, så endringer i koden gjelder med en gang.
ln -s "$(cd .. && pwd)/virtuell-skolestab" wp/wp-content/plugins/virtuell-skolestab

php oppsett-installer.php
php oppsett-konfig.php
echo
echo "Ferdig. Start tjenerne med tests/start.sh og åpne http://localhost:8080/skolestaben/"
echo "Brukere: admin / passord123 (administrator) og saksbehandler / passord123 (forfatter)."
