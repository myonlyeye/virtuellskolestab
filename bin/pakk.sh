#!/usr/bin/env bash
# Lager dist/virtuell-skolestab-<versjon>.zip, som lastes opp under Utvidelser → Legg til ny i WordPress.
set -euo pipefail
cd "$(dirname "$0")/.."
versjon="$(sed -n 's/^ \* Version: *//p' virtuell-skolestab/virtuell-skolestab.php | tr -d '[:space:]')"
mkdir -p dist
rm -f "dist/virtuell-skolestab-${versjon}.zip"
zip -qr "dist/virtuell-skolestab-${versjon}.zip" virtuell-skolestab -x '*.DS_Store'
echo "dist/virtuell-skolestab-${versjon}.zip"
