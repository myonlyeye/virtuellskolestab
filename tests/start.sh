#!/usr/bin/env bash
# Starter den falske modelltjeneren (port 8090) og WordPress (port 8080) i bakgrunnen.
# Stopp dem med tests/stopp.sh.
set -euo pipefail
cd "$(dirname "$0")"
[ -d wp ] || { echo "Kjør tests/oppsett.sh først."; exit 1; }
./stopp.sh >/dev/null 2>&1 || true
nohup php -S 127.0.0.1:8090 mock-gemini.php > mock.out 2>&1 &
echo $! > .pid-mock
PHP_CLI_SERVER_WORKERS=8 nohup php -S localhost:8080 -t wp router.php > wp.out 2>&1 &
echo $! > .pid-wp
for i in $(seq 1 20); do
	if curl -s -o /dev/null http://localhost:8080/; then
		echo "WordPress kjører på http://localhost:8080/skolestaben/ og modell-attrappen på http://127.0.0.1:8090"
		exit 0
	fi
	sleep 0.5
done
echo "WordPress svarte ikke. Se tests/wp.out."
exit 1
