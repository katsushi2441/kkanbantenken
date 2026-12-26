#!/usr/bin/env python3
"""一次情報との突き合わせ：kkanbantenken_seido.php の決まりの文と自治体の見本を、e-Gov 法令API v2 の条文と版、国土交通省・名古屋市・東京都・大阪府・業界の団体の公表物で確かめる。
  /usr/bin/python3 tests/verify_egov.py          （取り直して outputs/ に置く。pdftotext が要る）
  /usr/bin/python3 tests/verify_egov.py --cache  （手元に取ってあるものを使う）
版（law_revision_id）が kkanbantenken_seido.php と違えば NG にする（条文を読み直して、seido を直す）。"""
import html
import json
import pathlib
import re
import subprocess
import sys
import unicodedata
import urllib.request
import zipfile

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))
from egov_fetch import LAWS, fetch_all  # noqa: E402
from egov_text import article, load, txt  # noqa: E402

EG = ROOT / "outputs" / "egov"; GOV = ROOT / "outputs" / "gov"; GOV.mkdir(parents=True, exist_ok=True)
php = subprocess.run(["php", "-r", "require '" + str(ROOT / "public" / "kkanbantenken_seido.php") + "'; echo json_encode(array('laws' => kt_laws(), 'src' => kt_sources(), 'rules' => kt_rule_rows(), 'items' => kt_points(), 'smp' => kt_rule_samples()), JSON_UNESCAPED_UNICODE);"], capture_output=True, text=True, check=True)
S = json.loads(php.stdout); bad, n = [], [0]
KEYS = ["gl.pdf", "shishin.docx", "mlit.html", "ngo.html", "ngo_youkou.pdf", "ngo_r6.html", "ngo_kei.html", "tokyo.pdf", "tokyo_form.pdf", "osaka.html", "osaka_youryou.pdf", "osaka_leaf.docx", "kijun.pdf", "guide.pdf"]
assert len(KEYS) == len(S["src"]), "出どころの数が変わった。KEYS を直す"


def get(u):
    return urllib.request.urlopen(urllib.request.Request(u, headers={"User-Agent": "Mozilla/5.0 (law verify)"}), timeout=300).read()


if "--cache" not in sys.argv:
    fetch_all(LAWS)
    for k, (_, u) in zip(KEYS, S["src"]):
        (GOV / k).write_bytes(get(u))


def flat(k):
    p = GOV / k
    if k.endswith(".pdf"):
        s = subprocess.run(["pdftotext", str(p), "-"], capture_output=True, text=True, check=True).stdout
    elif k.endswith(".docx"):
        s = re.sub(r"<[^>]+>", "", zipfile.ZipFile(p).read("word/document.xml").decode("utf-8"))
    else:
        s = html.unescape(re.sub(r"<[^>]+>", "", re.sub(r"(?s)<(script|style).*?</\1>", "", p.read_text(encoding="utf-8", errors="replace"))))
    return re.sub(r"\s+", "", unicodedata.normalize("NFKC", s))


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        bad.append(what)


def has(what, text, *words):
    miss = [w for w in words if unicodedata.normalize("NFKC", w) not in text]
    check(what + (f"（無い: {miss}）" if miss else ""), not miss)


print("■ 法令の版（e-Gov）")
R = {}
for x in S["laws"]:
    d, r = load(EG / f"{x['id']}.json"); R[x["id"]] = r; i = d["revision_info"]
    check(f"{x['name']} の版が {x['ver']}・いま施行されている", i["law_revision_id"] == x["ver"] and i.get("current_revision_status") == "CurrentEnforced")


def art(law, num):
    a = article(R[law], num); return unicodedata.normalize("NFKC", re.sub(r"\s+", "", txt(a))) if a is not None else ""


print("■ 条文")
KK, KJ, KR, DR, DE, MP, SZ, DK, DS, AN = (x["id"] for x in S["laws"])
has("屋外広告物法 第3条・第4条・第5条 条例・許可・維持の方法の基準", art(KK, "3") + art(KK, "4") + art(KK, "5"), "条例で定めるところにより", "都道府県知事の許可を受けなければならない", "維持の方法の基準")
has("屋外広告物法 第27条・第28条 指定都市・中核市・任された市町村", art(KK, "27") + art(KK, "28"), "指定都市", "中核市", "景観行政団体", "条例で定めるところにより")
check("屋外広告物法の本則に、点検の間隔も許可の期間の数字も無い", not re.search(r"点検", "".join(art(KK, str(i)) for i in range(1, 35))))
has("建築基準法 第88条 工作物への準用", art(KJ, "88"), "広告塔", "政令で指定するもの", "第六条", "第二十条")
has("同 施行令 第138条第1項 高さ4m超", art(KR, "138"), "高さが四メートルを超える広告塔、広告板、装飾塔、記念塔")
has("同 施行令 第141条 構造の基準", art(KR, "141"), "広告塔")
has("建築基準法 第64条 防火地域の看板", art(KJ, "64"), "防火地域内にある看板、広告塔", "建築物の屋上に設けるもの", "高さ三メートルを超えるもの", "不燃材料で造り、又は覆わなければならない")
has("道路法 第32条 占用の許可", art(DR, "32"), "広告塔", "道路管理者の許可を受けなければならない")
has("道路法 第39条の8 占用した物の維持管理", art(DR, "39_8"), "国土交通省令で定める基準に従い", "維持管理")
has("同 施行令 第7条 看板・アーチ", art(DE, "7"), "看板", "アーチ")
has("民法 第717条", art(MP, "717"), "土地の工作物の設置又は保存に瑕疵がある", "占有者", "損害の発生を防止するのに必要な注意をしたときは、所有者", "求償権")
has("製造物責任法 第3条", art(SZ, "3"), "引き渡したものの欠陥", "生命、身体又は財産")
has("電気工事士法 第3条・同施行規則 第2条の2 ネオン工事", art(DK, "3") + art(DS, "2_2"), "特種電気工事資格者", "ネオン工事")
has("労働安全衛生規則 第518条", art(AN, "518"), "高さが二メートル以上", "作業床を設けなければならない", "防網を張り", "墜落による労働者の危険を防止する")

print("■ 国の公表物")
g, s = flat("gl.pdf"), flat("shishin.docx")
has("条例ガイドライン：点検（第19条の2）", g, "第十九条の二広告物の所有者等は", "登録試験機関", "点検をさせなければならない", "国都景歴第五一号")
has("条例ガイドライン：許可の更新のときに結果を出す", g, "許可の更新の申請を行う場合には、前項の点検の結果を知事に提出しなければならない")
has("安全点検の指針：平成29年7月・年1回程度・全景写真・補修前後", s, "平成29年7月", "点検を年1回程度実施させることが望ましい", "全景写真を添付させる", "補修前後のカラー写真")
print("■ 自治体の見本")
N, Y, N6, NK = flat("ngo.html"), flat("ngo_youkou.pdf"), flat("ngo_r6.html"), flat("ngo_kei.html"); m = S["smp"]
has("名古屋市：毎年1回・資格は問わない", N, "毎年1回、安全点検(通常点検)の実施が義務化", "点検者の点検資格は問いません")
has("名古屋市：3年に1度・4m超か10㎡超・許可の要らないものも", N, "3年に一度", "高さが4mを超えるもの", "10平方メートルを超えるもの", "許可不要の屋外広告物であっても", "対象外です", "直接塗装", "シート貼り", "投影する")
has("名古屋市：点検できる人", N, "屋外広告士", "建築士(木造建築士を除く)", "特定建築物調査員", "電気工事士", "第1種電気主任技術者", "点検技能講習")
has("名古屋市：要綱の日付・全景の写真", Y, "令和2年12月1日から施行", "全景"); has("名古屋市：許可の期間3年・1年も選べる", N6, "許可期間を3年とします", "許可の開始が令和6年10月以降", "1年の許可期間も選択できます"); has("名古屋市：継続の申請書は前月に管理者へ", NK, "許可期限の月の前月に管理者あてに送付", "全景写真")
check("名古屋市の見本の値", [m["nagoya"][k] for k in ("permit_m", "every", "pro_m", "pro_h", "pro_a")] == ["36", "y1", "y3", "4", "10"])
T, TF = flat("tokyo.pdf"), flat("tokyo_form.pdf")
has("東京都：2年以内・10日前まで・申請前3か月以内", T, "2年以内", "満了の日の10日前までに申請", "申請前3か月以内に、広告物等の点検を実施し"); has("東京都：管理者の確認と、その要件", T, "屋外広告物管理者による点検結果の確認を受けたものでなければなりません", "建築士法に規定する建築士", "ネオン工事に係る特種電気工事資格者", "屋外広告士"); has("東京都：18項目・3段階・対象の大きさ・令和8年4月1日", TF, "18項目", "良好・経過観察・要改善", "高さ4m超又は表示面積10m2超に限る", "アーチ及び装飾街路灯については、屋外広告物管理者", "令和8年4月1日改正施行規則を施行")
check("東京都の見本の値", [m["tokyo"][k] for k in ("permit_m", "apply_d", "before_m", "pro_h", "pro_a")] == ["24", "10", "3", "4", "10"])
O, OY, OL = flat("osaka.html"), flat("osaka_youryou.pdf"), flat("osaka_leaf.docx")
has("大阪府：4m超・除却まで保管・窓口", OY, "高さが4mを越える", "当該広告物が除却されるまでの間", "建築環境課"); has("大阪府：更新（2年）ごと・点検できる人・建築士は認められない", OL, "更新(2年)ごとに有資格者による点検の結果", "屋外広告士", "ネオン工事にかかる資格取得者", "建築士や地方自治体が行う", "点検資格者として認められなくなります"); has("大阪府：独自の条例の市がある・窓口", O, "大阪市", "堺市", "住環境推進グループ")
check("大阪府の見本の値", [m["osaka"][k] for k in ("permit_m", "pro_m", "pro_h", "pro_a", "every")] == ["24", "y2", "4", "", ""])
print("■ 点検の項目")
J = flat("kijun.pdf"); has("業界の点検基準（案）の日付", J, "平成28年11月30日", "日本屋外広告業団体連合会"); has("ガイドブックの日付と、持ち主の点検", flat("guide.pdf"), "2015.09", "オーナーさんのための看板の安全管理ガイドブック", "点検")
has("指針の項目が、台帳の項目に対応している", s, "全体の傾斜、ぐらつき", "支柱と根巻き", "塗装の老朽化", "溶接部・プレート", "ボルト、ナット、ビス", "アンカーボルト", "コーキング", "柱・壁・スラブ", "表示面板・切り文字", "側板、表示面板押さえ", "水抜き孔", "不点灯", "照明器具", "周辺機器", "付属部材", "避雷針")
src = (ROOT / "public" / "kkanbantenken_seido.php").read_text(encoding="utf-8"); check("限度の寸法・耐用年数の数字を入れていない", not re.search(r"[0-9０-９]+ ?(mm|ミリ|㎜)|耐用年数", src))
print("■ 書き出し"); doc = (ROOT / "docs" / "03_sources.md").read_text(encoding="utf-8")
check("docs/03_sources.md が画面の決まり・版・出どころと同じ", all(w in doc for w in [r[1] for r in S["rules"]] + [x["ver"] for x in S["laws"]] + [x[1] for x in S["src"]]))
print(f"\n{'NG ' + str(len(bad)) if bad else 'OK'}（{n[0]} 件）")
for b in bad:
    print("  NG:", b)
sys.exit(1 if bad else 0)
