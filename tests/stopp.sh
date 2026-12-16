#!/usr/bin/env bash
# Stopper tjenerne som tests/start.sh startet.
cd "$(dirname "$0")"
for f in .pid-mock .pid-wp; do
	[ -f "$f" ] && kill "$(cat "$f")" 2>/dev/null; rm -f "$f"
done
echo "Stoppet."
