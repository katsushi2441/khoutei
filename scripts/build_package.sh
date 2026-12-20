#!/usr/bin/env bash
# 配布用の zip を作る（設定の見本・説明書つき。合言葉・データ・デモの設定と見本は入れない）
set -euo pipefail
cd "$(dirname "$0")/.."
out=outputs/kurage-houtei.zip; tmp=$(mktemp -d); d="$tmp/kurage-houtei"
mkdir -p "$d/docs"
cp public/khoutei.php public/khoutei_seido.php public/khoutei_print.php public/khoutei_mcp.php public/khoutei_config.php.example public/khoutei-mascot.png public/.htaccess README.md LICENSE "$d/"
cp data/NOTICE.md "$d/NOTICE.md"
cp docs/01_setup.md docs/02_ai_mcp.md "$d/docs/"
for f in khoutei.php khoutei_seido.php khoutei_print.php khoutei_mcp.php; do php -l "$d/$f" >/dev/null; done
[ ! -e "$d/khoutei_config.php" ] && [ ! -e "$d/khoutei_data" ] && [ ! -e "$d/demo_seed" ] || { echo "設定かデータが混ざった。止める" >&2; exit 1; }
if find "$d" -name '*.sqlite*' | grep -q .; then echo "データベースが混ざった。止める" >&2; exit 1; fi
if grep -rqE 'sk-[A-Za-z0-9]{20}|KH_API_TOKEN'"'"', *'"'"'[0-9a-f]{16}' "$d"; then echo "鍵らしい文字がある。止める" >&2; exit 1; fi
rm -f "$out"; (cd "$tmp" && zip -qr - kurage-houtei) > "$out"; rm -rf "$tmp"
unzip -l "$out" | tail -3
