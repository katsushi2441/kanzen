#!/usr/bin/env bash
# 手元で画面を試す: tests/serve_local.sh ポート [demo]
# ポートは決める前に ss -ltn で空きを確かめる（18300番台→18400番台の空きの最若番号）。常駐させない。試験が終わったら止める。
# outputs/local/ に public の写し（シンボリックリンク）と試験用の設定を置いて php -S で開く。データは outputs/local/kanzen_data（demo のときは outputs/local_demo/）
set -euo pipefail
cd "$(dirname "$0")/.."
port=${1:?ポート}; d=outputs/local${2:+_$2}; mkdir -p "$d"
for f in kanzen.php kanzen_seido.php kanzen_print.php kanzen_portal.php kanzen-mascot.png; do ln -sf "$PWD/public/$f" "$d/$f"; done
ln -sfn "$PWD/demo/demo_seed" "$d/demo_seed"
ln -sf "$PWD/demo/index.php" "$d/index.php"
[ -f outputs/kanzen-ogp.png ] && ln -sf "$PWD/outputs/kanzen-ogp.png" "$d/kanzen-ogp.png"
if [ "${2:-}" = demo ]; then
  printf "<?php\ndefine('KZ_DEMO', true);\ndefine('KZ_ORG_NAME', 'くらげ建設（デモ・架空）');\n" > "$d/kanzen_config.php"
else
  printf "<?php\ndefine('KZ_API_TOKEN', 'testtoken123');\ndefine('KZ_PASS', 'localtest');\ndefine('KZ_ORG_NAME', '試験建設株式会社');\n" > "$d/kanzen_config.php"
fi
exec php -d upload_max_filesize=10M -d post_max_size=20M -S 127.0.0.1:$port -t "$d"
