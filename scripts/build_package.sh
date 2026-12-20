#!/usr/bin/env bash
# 配布用の zip を作る（設定の見本・説明書つき。合言葉・データ・デモの設定と見本は入れない）
set -euo pipefail
cd "$(dirname "$0")/.."
out=outputs/kurage-anzen.zip; tmp=$(mktemp -d); d="$tmp/kurage-anzen"
mkdir -p "$d/docs"
cp public/kanzen.php public/kanzen_seido.php public/kanzen_print.php public/kanzen_portal.php public/kanzen_mcp.php public/kanzen_config.php.example public/kanzen-mascot.png public/.htaccess README.md LICENSE "$d/"
cp data/NOTICE.md "$d/NOTICE.md"
cp docs/01_setup.md docs/02_ai_mcp.md "$d/docs/"
for f in kanzen.php kanzen_seido.php kanzen_print.php kanzen_portal.php kanzen_mcp.php; do php -l "$d/$f" >/dev/null; done
[ ! -e "$d/kanzen_config.php" ] && [ ! -e "$d/kanzen_data" ] && [ ! -e "$d/demo_seed" ] || { echo "設定かデータが混ざった。止める" >&2; exit 1; }
if grep -rqE 'sk-[A-Za-z0-9]{20}|KZ_API_TOKEN'"'"', *'"'"'[0-9a-f]{16}' "$d"; then echo "鍵らしい文字がある。止める" >&2; exit 1; fi
rm -f "$out"; (cd "$tmp" && zip -qr - kurage-anzen) > "$out"; rm -rf "$tmp"
unzip -l "$out" | tail -3
