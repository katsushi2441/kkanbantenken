#!/usr/bin/env bash
# 手元で画面を試す: tests/serve_local.sh ポート [demo]
# ポートは決める前に ss -ltn で空きを確かめる。常駐させない。試験が終わったら止める。
# outputs/local/（demo は outputs/local_demo/）に public の写し（リンク）と試験用の設定を置いて php -S で開く。
# 普通のほうは a/・b/・c/・d/ の4つを同じホストに置き、2社分を置いてもログインが混ざらないこと、試す回数の上限、停止した人が止まることを並べて試せるようにする。
set -euo pipefail
cd "$(dirname "$0")/.."
port=${1:?ポート}; base=outputs/local${2:+_$2}; rm -rf "$base"
put() { mkdir -p "$1"; for f in kkanbantenken.php kkanbantenken_lib.php kkanbantenken_core.php kkanbantenken_rec.php kkanbantenken_seido.php kkanbantenken_print.php kkanbantenken-mascot.png; do ln -sf "$PWD/public/$f" "$1/$f"; done; }
if [ "${2:-}" = demo ] && [ -d demo ]; then   # 配布の zip には demo/ が無い
  put "$base"; ln -sfn "$PWD/demo/demo_seed" "$base/demo_seed"; ln -sf "$PWD/demo/index.php" "$base/index.php"; ln -sf "$PWD/demo/kkanbantenken_config.php" "$base/kkanbantenken_config.php"
  [ -f outputs/kkanbantenken-ogp.png ] && ln -sf "$PWD/outputs/kkanbantenken-ogp.png" "$base/kkanbantenken-ogp.png"
else
  for x in a b c d; do put "$base/$x"; printf "<?php\ndefine('KT_API_TOKEN', 'testtoken-$x');\ndefine('KT_SETUP_PASS', 'setup-$x');\ndefine('KT_ORG_NAME', '試験看板株式会社 $x');\ndefine('KT_ORG_NOTE', '屋外広告業の登録 見本第1号');\n" > "$base/$x/kkanbantenken_config.php"; done
fi
PHP_CLI_SERVER_WORKERS=8 exec php -d upload_max_filesize=16M -d post_max_size=40M -S 127.0.0.1:$port -t "$base"
