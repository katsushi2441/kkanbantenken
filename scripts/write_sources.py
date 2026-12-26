#!/usr/bin/env python3
"""public/kkanbantenken_seido.php の決まり・法令の版・出どころを docs/03_sources.md に書き出す: /usr/bin/python3 scripts/write_sources.py"""
import json
import pathlib
import subprocess

R = pathlib.Path(__file__).resolve().parent.parent
S = json.loads(subprocess.run(["php", "-r", f"require '{R}/public/kkanbantenken_seido.php'; echo json_encode(array('d' => KT_CHECKED_ON, 'r' => kt_rule_rows(), 'a' => kt_ask_rows(), 'l' => kt_laws(), 's' => kt_sources(), 'i' => array_values(kt_points())));"], capture_output=True, text=True, check=True).stdout)
o = [f"# 法令・指針・自治体の決まりの出どころ\n\n確かめた日: {S['d']}。画面の「決まりと出どころ」と同じ中身です（`scripts/write_sources.py` で `public/kkanbantenken_seido.php` から書き出し）。\n\n## 決まり\n"]
o += [f"- **{t}**：{x}（{b}）" for t, x, b in S["r"]]
o += ["\n## この台帳では決められないこと（確かめる先）\n"] + [f"- {a} → {b}" for a, b in S["a"]]
o += ["\n## 点検の項目と、もとにしたところ\n"] + [f"- {x['t']}：{x['ex']}（{x['b']}）" for x in S["i"]]
o += ["\n## 法令の版（e-Gov 法令API v2）\n"] + [f"- [{x['name']}](https://laws.e-gov.go.jp/law/{x['id']})（{x['num']}）`{x['ver']}`" for x in S["l"]]
o += ["\n## 指針・自治体の公表物\n"] + [f"- [{t}]({u})" for t, u in S["s"]]
(R / "docs" / "03_sources.md").write_text("\n".join(o) + "\n", encoding="utf-8")
print("ok")
