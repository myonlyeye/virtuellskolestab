#!/usr/bin/env bash
# Lager dist/virtuell-skolestab-claude-<versjon>.zip, som lastes opp som utvidelse (plugin) i Claude.
set -euo pipefail
cd "$(dirname "$0")/.."
php bin/bygg-claude-utvidelse.php
versjon="$(sed -n 's/.*"version": *"\([^"]*\)".*/\1/p' claude-utvidelse/virtuell-skolestab/.claude-plugin/plugin.json)"
fil="$PWD/dist/virtuell-skolestab-claude-${versjon}.zip"
mkdir -p dist
rm -f "$fil"
(cd claude-utvidelse/virtuell-skolestab && zip -qr "$fil" . -x '*.DS_Store' '*__pycache__*')
echo "dist/$(basename "$fil")"
