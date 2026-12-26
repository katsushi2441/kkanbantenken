#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・Pillow・/usr/bin/python3）。どちらか片方だけでもよい。関係しない部分は並べて流す（合わせて1分ほど）。
  tests/serve_local.sh 18410          （普通の置き場。同じホストに a/・b/・c/・d/ の4つ。最初の登録の合言葉 setup-a、AI の窓口 testtoken-a）
  tests/serve_local.sh 18412 demo     （デモの置き場。見本が入る。リポジトリだけ）
  /usr/bin/python3 tests/e2e.py --plain http://127.0.0.1:18410 --demo http://127.0.0.1:18412
撮影は outputs/shots/、印刷は outputs/print/（PNG と PDF）。もう一度流すときは serve_local.sh からやり直す（入れたデータと、間違いの数えが残るため）。"""
import argparse
import concurrent.futures as cf
import datetime
import io
import json
import os
import pathlib
import re
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
import zipfile

from PIL import Image
from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
ap = argparse.ArgumentParser(); ap.add_argument("--plain"); ap.add_argument("--demo"); ap.add_argument("--part"); A = ap.parse_args()
SHOTS = ROOT / "outputs" / "shots"; PRINT = ROOT / "outputs" / "print"; TMP = ROOT / "outputs" / "e2e_tmp"
for d in (SHOTS, PRINT, TMP):
    d.mkdir(parents=True, exist_ok=True)
errors, n = [], [0]
UA = "Mozilla/5.0 (X11; Linux x86_64) Chrome/130 e2e-browser"
TODAY = datetime.date.today(); D = lambda k: (TODAY + datetime.timedelta(days=k)).isoformat()


def check(what, got, want=True):
    n[0] += 1; ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}" + ("" if ok else f": {got!r}（答え {want!r}）"))
    if not ok:
        errors.append(what)


def no_overflow(page):
    return page.evaluate("""() => { const w = window.innerWidth; if (document.scrollingElement.scrollWidth > w + 1 || document.body.scrollWidth > w + 1) return false;
        return ![...document.querySelectorAll('body *')].some(e => !e.closest('.scroll-x,.scroll') && e.getBoundingClientRect().right > w + 2); }""")


def whole(page):
    b = page.content(); return "</html>" in b and not re.search(r"(Warning|Notice|Deprecated|Fatal error)</b>|Uncaught", b)


def mcp(url, token, cmd, args=None):
    req = urllib.request.Request(url + "?api=mcp", data=json.dumps({"cmd": cmd, "args": args or {}}).encode(), headers={"Content-Type": "application/json", **({"X-KKANBAN-Token": token} if token else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read())["result"]
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


def raw(url, data=None, headers=None):
    class NoRedir(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *a, **k):
            return None
    try:
        r = urllib.request.build_opener(NoRedir).open(urllib.request.Request(url, data=urllib.parse.urlencode(data).encode() if data is not None else None, headers=headers or {}), timeout=60)
    except urllib.error.HTTPError as e:
        r = e
    return r.status, r.headers, r.read().decode("utf-8", "replace")


def at_once(png, jobs):
    """同時に送る。"""
    go = threading.Event(); poke = threading.Thread(target=lambda: [raw(png) for _ in iter(lambda: go.wait(0.2), True)], daemon=True); poke.start()
    with cf.ThreadPoolExecutor(12) as ex:
        res = list(ex.map(lambda f: f(), jobs))
    go.set(); poke.join(); return res


def photo(name, size=(2000, 1000)):
    """場所の情報（GPS）入りの JPEG を作る。"""
    im = Image.new("RGB", size, "#9fc4d6"); ex = Image.Exif(); ex[0x010E] = "GPS-SECRET-PLACE"; ex.get_ifd(0x8825).update({1: "N", 2: (35.0, 10.0, 30.0), 3: "E", 4: (136.0, 54.0, 20.0)}); f = TMP / name; im.save(f, exif=ex, quality=85); return f


class Run:
    def __init__(self, p):
        self.br = p.chromium.launch()

    def ctx(self, w=1280, h=900, **k):
        c = self.br.new_context(viewport={"width": w, "height": h}, locale="ja-JP", accept_downloads=True, user_agent=UA, **k); g = c.new_page()
        g.on("pageerror", lambda e: errors.append(f"JS: {e}")); g.on("dialog", lambda d: d.accept()); return c, g


def press(loc):
    """押して、次の画面が開くまで待つ（前の画面を読んでしまわないように）。"""
    with loc.page.expect_navigation():
        loc.click()


def login(page, u, name, pw):
    page.goto(u); page.fill("#login", name); page.fill("#pass", pw); press(page.locator("button[name=enter]"))


def first_user(page, u, setup, name, pw):
    page.goto(u); page.fill("#setup", setup); page.fill("#name", "試験 " + name); page.fill("#login", name); page.fill("#pass", pw); press(page.locator("button[name=enter]"))


def add_user(page, u, name, pw, role="tech", client=""):
    page.goto(u + "?p=user_edit"); page.fill("#name", "担当 " + name); page.fill("#login", name); page.select_option("#role", role); client and page.select_option("#client_id", str(client)); page.fill("#pass", pw); press(page.locator("form button.btn", has_text="保存する"))


def csv(page, url):
    with page.expect_download() as d:
        page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); a.remove(); }", url)
    return pathlib.Path(d.value.path()).read_text(encoding="utf-8-sig")


def save(page):
    press(page.locator("button[name=save]").first)


def mark(page, item, m):
    page.locator(f"input[name='ck[{item}]'][value='{m}']").check(force=True)


def tid(page):
    return re.search(r"id=(\d+)", page.url)[1]


def make_client(page, u, name):
    page.goto(u + "?p=client_edit"); page.fill("#f_name", name); save(page); return tid(page)


def make_rule(page, u, name="A市", **v):
    page.goto(u + "?p=rule_edit"); page.fill("#f_name", name); page.fill("#f_src", "試験の条例 第1条"); page.fill("#f_checked_on", D(0))
    for k, x in v.items():
        page.select_option("#f_" + k, x) if k in ("every", "pro_m") else page.fill("#f_" + k, x)
    save(page); page.goto(u + "?p=rules"); return re.search(r"id=(\d+)", page.locator("a", has_text=name).first.get_attribute("href"))[1]


def make_site(page, u, client, name, rule="", every="y1", look="m1"):
    page.goto(u + f"?p=site_edit&client={client}"); page.fill("#f_name", name); rule and page.select_option("#f_rule_id", rule); page.select_option("#f_every", every); page.select_option("#f_look_every", look); save(page); return tid(page)


def make_item(page, u, site, no, name="袖看板", **v):
    page.goto(u + f"?p=item_edit&site={site}"); page.fill("#f_no", no); page.fill("#f_name", name); page.select_option("#f_kind", "sode")
    for k, x in v.items():
        page.select_option("#f_" + k, x) if k in ("own", "permit", "road") else page.fill("#f_" + k, x)
    save(page); return tid(page)


def lookm(page, item, m):
    page.locator(f"input[name='mk[{item}][m]'][value='{m}']").check(force=True)


def cookies(ctx, path):
    return "; ".join(f"{c['name']}={c['value']}" for c in ctx.cookies() if c["path"] == path)


def hidden(page, sel):
    return {x.get_attribute("name"): x.get_attribute("value") for x in page.locator(sel + " input[type=hidden]").all()}


PW = "kanban-mimawari-1"


# ---------------------------------------------------------------- 普通の置き場 a：入れて、直して、出す
def part_work(r, P):
    U = P + "/a/kkanbantenken.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); print("■ 最初の登録")
    page.goto(U); check("初めは、最初の人の登録が出る", "最初の人を登録する" in T()); first_user(page, U, "wrong", "ichiko", PW); check("登録の合言葉が違えば登録できない", "最初の登録の合言葉が違います" in T())
    page.fill("#setup", "setup-a"); page.fill("#pass", "short"); press(page.locator("button[name=enter]")); check("短い合言葉を断る", "10文字以上" in T().replace(" ", "")); page.fill("#setup", "setup-a"); page.fill("#pass", PW); press(page.locator("button[name=enter]")); check("事務の人で入れる", "ホーム" in T() and "試験 ichiko" in T())
    print("■ 自治体の決まり"); page.goto(U + "?p=rules"); press(page.locator("button[value=nagoya]")); check("見本を写せる・確かめるように言う", "見本を写しました" in T() and "使う前に" in T()); check("同じ見本は、もう出ない", page.locator("button[value=nagoya]").count(), 0); press(page.locator("a", has_text="名古屋市")); check("写した値が欄に入る", (page.input_value("#f_permit_m"), page.input_value("#f_every"), page.input_value("#f_pro_h"), page.input_value("#f_pro_a")), ("36", "y1", "4", "10")); page.fill("#f_src", ""); save(page); check("出どころが無ければ断る", "出どころ" in page.inner_text(".err"))
    ru = make_rule(page, U, "A市", permit_m="24", apply_d="10", every="y1", pro_m="y2", pro_h="4", pro_a="10", before_m="3", who="屋外広告士（試験）", attach="全景の写真"); check("自治体を足せる", "24 か月" in T() and "満了の 10 日前" in T())
    print("■ お客様 → 建物 → 看板"); page.goto(U + "?p=client_edit"); page.fill("#f_name", '<b>試験</b> 食堂"\''); page.fill("#f_tel", "090-SECRET-TEL"); page.fill("#f_note", "社内だけのメモ"); save(page); check("タグが効かない（XSS）", "<b>試験</b> 食堂" in T() and page.locator("h1 b").count() == 0); c = tid(page)
    page.goto(U + f"?p=site_edit&client={c}"); page.fill("#f_name", "試験の本店"); page.select_option("#f_rule_id", ru); page.fill("#f_start_on", "2026-02-30"); save(page); check("無い日付を断る", "暦に無いか読めない日付" in T()); check("入れた値は残る", page.input_value("#f_start_on"), "2026-02-30"); page.fill("#f_start_on", "令和8年1月10日"); page.fill("#f_note", "社内だけの連絡"); page.select_option("#f_look_every", "m1"); save(page); s = tid(page); check("建物を足せる", "試験の本店" in T() and "A市" in T())
    t1 = make_item(page, U, s, "1", "正面の袖看板", h="7.2", area="6.48", own="own", permit="yes", road="yes"); t = T(); check("看板を足せる・和暦の期限・有資格者の点検が要ると出る", "2026-01-10" in t and "過ぎた" in t and "高さが 4m を超える" in t); check("許可と占用の抜けを知らせる", "いまの許可の記録がありません" in t and "道路の占用の許可の記録がありません" in t and "工作物の確認" in t)
    page.goto(U + f"?p=item_edit&site={s}"); page.fill("#f_no", "1"); page.fill("#f_name", "x"); save(page); check("同じ番号を断る", "同じ番号の看板" in T()); page.fill("#f_no", "2"); page.fill("#f_set_ym", "むかし"); save(page); check("読めない年月を断る", page.input_value("#f_set_ym") == "むかし" and page.locator(".err").count() == 1); page.fill("#f_set_ym", "平成24年4月"); page.select_option("#f_permit", "no"); save(page); check("許可が要らないには、理由と確かめた先が要る", "確かめた先を書いて" in T()); page.fill("#f_permit_why", "窓口で確かめた"); press(page.locator("button[name=more]")); check("続けて次の看板を足せる", page.input_value("#f_no"), ""); page.fill("#f_no", "3"); page.fill("#f_name", "切り文字"); page.fill("#f_h", "3"); page.fill("#f_area", "1"); save(page); t3 = tid(page); check("範囲の外なら、要らないと理由つきで出る", "範囲の外" in T()); page.goto(U + f"?p=site&id={s}"); t2 = re.search(r"id=(\d+)", page.locator("a", has_text="No.2").first.get_attribute("href"))[1]; page.goto(U + f"?p=item&id={t2}"); check("和暦の付けた年月・高さが無ければ未確認", "2012-04" in T() and "高さ・表示面積が未入力" in T())
    print("■ 許可と更新"); page.goto(U + f"?p=permit_edit&item={t1}"); page.fill("#f_no", "試験第1号"); page.fill("#f_from_on", D(-700)); page.fill("#f_to_on", D(30)); page.set_input_files("input[name='photo[]']", str(PRINT / "dummy.pdf")); page.check("input[name=noface]"); save(page); t = T(); check("許可を足せる・締め切りは満了の10日前", "試験第1号" in t and D(20) in t and "いまの許可の記録がありません" not in t); page.goto(U + f"?p=permit_edit&item={t1}"); page.fill("#f_no", "二重"); save(page); check("同じ種類の有効な許可を二重に入れない", "有効な許可がもうあります" in T()); page.goto(U + "?p=permits"); press(page.locator("a", has_text="更新の準備").first); pu = page.url; check("更新の準備：点検がまだ・申請が通るとは言わない", "まだありません" in T() and "申請が通ることを示すものではありません" in T())
    print("■ 点検の記録"); page.goto(U + f"?p=insp_edit&item={t1}"); check("初めは、どの項目も未確認・点検できる人が出る", page.locator(".seg input:checked").evaluate_all("a => a.every(x => x.value === '')") and "屋外広告士（試験）" in T()); page.fill("#f_done_on", D(1)); mark(page, "katamuki", "ok"); page.select_option("#f_way", "ground"); page.select_option("#f_judge", "keep"); save(page); check("先の日付を断る", "今日より後" in T()); check("選んだ印は残る", page.locator("input[name='ck[katamuki]'][value=ok]").is_checked())
    page.fill("#f_done_on", D(-1)); page.select_option("#f_kind", "pro"); page.fill("#f_qual", ""); save(page); check("有資格者の点検には資格が要る", "資格の名前と番号" in page.inner_text(".err")); page.fill("#f_qual", "屋外広告士 第9号"); save(page); check("地上から見ただけでは、有資格者の点検にならない", "近づいて見る" in page.inner_text(".err")); page.select_option("#f_way", "lift"); mark(page, "anchor", "fix"); check("直しが要るを押すと、ようすの欄が出る", page.locator("textarea[name='nt[anchor]']").is_visible()); page.select_option("#f_judge", "hurry"); save(page); check("ようすが無いと断る", "どこが・どのくらい" in T()); page.fill("textarea[name='nt[anchor]']", "右上の取付プレートが浮いている（試験）"); page.fill("#f_findings", "安全です"); save(page); check("約束になる言葉を断る", "約束と受け取られる言葉" in T())
    page.fill("#f_findings", "下を空け、締め直しをお勧めします"); page.fill("#f_memo", "社内だけのメモ"); page.set_input_files("input[name='photo[]']", [str(photo("a.jpg"))]); page.wait_for_timeout(600); save(page); t = T(); check("保存できる・異常ができ、下を空けるように言う", "点検を保存しました" in t and "「異常と直し」に1件を足しました" in t and "下を空けてください" in t); check("顔とナンバーが写っていない印が無い写真は、保存しない", "通行人の顔と車のナンバー" in t); page.goto(U); check("ホームの一番上に、手当てがまだと出る", page.locator(".stat b").first.inner_text() == "1" and "手当てがまだのもの" in T())
    page.goto(U + "?p=insps"); press(page.locator("a[href*='p=insp_edit&id=']").first); iu = page.url; check("写真は付いていない", page.locator(".photos img").count(), 0)
    for tag, nm in (("zen", "a.jpg"), ("men", "b.jpg")):
        page.goto(iu); page.set_input_files("input[name='photo[]']", str(photo(nm, (2000, 1000) if tag == "zen" else (800, 600)))); page.select_option("select[name=ptag]", tag); page.check("input[name=noface]"); page.fill("input[name=cap]", "右上"); page.wait_for_timeout(700); save(page)
    page.goto(iu); check("印を付けると、写真が付く", page.locator(".photos img").count(), 2); check("直しても、異常は増えない", (page.goto(U + "?p=finds") and page.locator("a", has_text="開く").count()), 1); page.goto(pu); t = T(); check("更新の準備：写真はそろい、未確認と直しが残る", "付いています" in t and "未確認の項目が 16" in t and "済んでいない異常が 1 件" in t); page.goto(iu)
    src = urllib.parse.urljoin(page.url, page.locator(".photos img").first.get_attribute("src")); b = page.request.get(src).body(); im = Image.open(io.BytesIO(b)); check("写真の場所の情報（GPS）が落ちている", b"GPS-SECRET" not in b and not im.getexif()); check("小さくしてある", max(im.size) <= 1600); check("写真は、入らないと見られない", "ログイン" in raw(src)[2])
    fake = TMP / "fake.png"; fake.write_text("<?php echo 1;"); page.goto(U + f"?p=item&id={t1}"); page.set_input_files("input[name='photo[]']", str(fake)); page.check("input[name=noface]"); page.wait_for_timeout(300); press(page.locator("button", has_text="ファイルを足す")); check("中身が画像でないファイルを断る", "選んで" in T())
    page.goto(U + f"?p=insp_edit&item={t3}"); f = {**hidden(page, "form[data-once]"), "done_on": D(-2), "kind": "me", "way": "ground", "judge": "keep", "person": "一子", "ck[katamuki]": "ok"}; ck = cookies(ctx, "/a/"); res = at_once(P + "/a/kkanbantenken-mascot.png", [lambda: raw(U + f"?p=insp_edit&item={t3}", f, {"Cookie": ck})[0]] * 6); page.goto(U + f"?p=item&id={t3}"); check("同じ画面から6回同時に送っても、記録は1つ", (set(res), page.locator("a[href*='p=insp_edit&id=']").count()), ({302}, 1)); check("一部しか見ていないと分かる", "見た 1 項目は良好（未確認 17）" in T())
    print("■ 異常と直し"); page.goto(U + "?p=finds"); press(page.locator("a", has_text="開く").first); fu = page.url; page.select_option("#f_state", "watch"); save(page); check("手当てが無いまま、経過を見るにできない", "手当て" in page.inner_text(".err")); page.fill("#f_safe_on", D(0)); save(page); check("手当ては日付と中身の両方", "日付と中身の両方" in T()); page.fill("#f_safe", "下をコーンで空けた（試験）"); page.select_option("#f_state", "ok"); page.fill("#f_reply", "頼む"); page.select_option("#f_doer", "own"); save(page); check("点検した会社が直すには、根拠と説明が要る", "点検と直しの利益が重なる" in T()); page.fill("#f_basis", "写真と測った値"); page.check("#f_other_ok"); page.fill("#f_told_on", D(0)); page.select_option("#f_fix", "shime"); save(page); check("保存できる", "直すと決まった" in T()); page.goto(U); check("手当てが入ると、一番上から消える", page.locator(".stat b").first.inner_text(), "0")
    page.goto(fu); page.select_option("#f_state", "done"); page.fill("#f_done_on", D(0)); page.fill("#f_result", "プレートを締め直した"); save(page); check("済みには、確かめた人が要る", "確かめた人の3つ" in T()); page.fill("#f_seen_by", "店長"); save(page); check("済みになる", "済み" in T() and "保存しました" in T()); page.goto(pu); check("更新の準備：直しがそろう", "済んでいない異常はありません" in T()); press(page.locator("a", has_text="次の許可を足す")); nd = (datetime.date.today() + datetime.timedelta(days=31)); check("次の許可の始まりは、満了の次の日の案", page.input_value("#f_from_on"), nd.isoformat()); check("案だと言う", "許可書の日付に直して" in T()); page.fill("#f_no", "試験第2号"); save(page); t = T(); check("前の許可は「次の許可に替わった」になる", "試験第2号" in t and "次の許可に替わった" in t)
    print("■ 順に点検する"); page.goto(U + f"?p=walk&site={s}&since={D(-2)}"); check("残りの数", "2 / 3 枚" in T()); press(page.locator("a.btn", has_text="次の看板")); page.select_option("#f_way", "ground"); mark(page, "kiso", "fix"); page.fill("textarea[name='nt[kiso]']", "基礎が割れている（試験）"); page.select_option("#f_judge", "fix"); press(page.locator("button[name=next]")); check("全部終わると、終わりと出る", "ひととおり入れました" in T())
    print("■ お店の目視（事務が代わりに入れる）"); page.goto(U + f"?p=look&site={s}"); check("初めは、どれも「見ていない」", page.locator(".seg input:checked").evaluate_all("a => a.every(x => x.value === '')")); check("まとめて変わりなしにするボタンは無い", page.locator("button", has_text="まとめて").count(), 0); save(page); check("印が無ければ断る", "印が1つもありません" in T()); lookm(page, t1, "ok"); lookm(page, t2, "bad"); save(page); check("気になるは、中身が要る", "見た所を選ぶか" in T()); page.locator(f"input[name='mk[{t2}][p][]'][value=katamuki]").check(); page.fill(f"textarea[name='mk[{t2}][t]']", "ぐらつく（試験）"); save(page); check("保存でき、異常に入る", "目視を保存しました" in T() and "異常 1 件" in T()); page.goto(U + "?p=looks"); check("見ていない数が残る", "見ていない 1" in T())
    print("■ 台帳から外した看板"); ks = ("items", "permits", "looks", "insps", "finds"); page.goto(U + f"?p=permit_edit&item={t2}"); page.fill("#f_no", "試験第3号"); page.fill("#f_from_on", D(-3)); save(page); b0 = {k: csv(page, U + f"?p=csv&t={k}") for k in ks}; page.goto(U + "?p=stats"); st0 = page.locator(".stat").all_inner_texts(); page.goto(U + f"?p=item_edit&id={t2}"); press(page.locator("button[name=del]")); check("記録のある看板は消せない", "記録のある看板は消せません" in T()); page.select_option("#f_state", "gone"); save(page); check("撤去した日が要る", "その日を今日までの日付で" in T()); page.fill("#f_removed_on", D(0)); page.fill("#f_why", "改装"); save(page); check("期限から外れる・許可が有効のままだと知らせる", "点検を入れる" not in T() and "許可の記録が「有効」のままです" in T()); check("撤去した看板に点検を入れられない", page.goto(U + f"?p=insp_edit&item={t2}").status, 409)
    page.goto(U + "?p=stats"); st1 = page.locator(".stat").all_inner_texts(); check("集計は、いまある数と撤去の数だけが変わる", ([x for x, y in zip(st0, st1) if x != y], len(st1)), ([st0[0], st0[1]], len(st0))); b1 = {k: csv(page, U + f"?p=csv&t={k}") for k in ks}; check("CSV の行が減らない・中身が残る", [k for k in ks if len(b0[k].splitlines()) != len(b1[k].splitlines())] + [w for w, k in (("ぐらつく（試験）", "looks"), ("基礎が割れている（試験）", "insps"), ("撤去した", "items"), ("試験第3号", "permits")) if w not in b1[k]], [])
    print("■ 報告書・CSV"); page.goto(U + f"?p=report&site={s}&from={D(-40)}&to={D(0)}"); page.fill("#cm", "問題ありません"); press(page.locator("button[name=save]")); check("まとめの約束の言葉を断る", "約束と受け取られる" in T()); page.fill("#cm", "3枚を点検しました（試験のまとめ）"); press(page.locator("button[name=save]")); press(page.locator("a", has_text="報告書を印刷する")); t = T(); check("報告書", [x for x in ("試験のまとめ", "右上の取付プレートが浮いている（試験）", "屋外広告士 第9号", "屋外広告業の登録 見本第1号", "証明でも", "未確認", "撤去した", "ほかの会社に頼むこともできます", "ぐらつく（試験）", "A市") if x not in t], []); check("報告書に、連絡先・社内のメモが出ない", [x for x in ("SECRET", "社内だけ") if x in t], [])
    for k in ("items", "permits", "looks", "insps", "finds", "due", "clients", "rules"):
        x = csv(page, U + f"?p=csv&t={k}"); check(f"CSV {k}", len(x.splitlines()) >= 2 and "社内だけ" not in x)
    f = TMP / "in.csv"; f.write_text("お客様,建物・店,看板の番号,名前,種類\n新しい店,新しい店 本店,1,袖看板,袖看板（突き出し）\n新しい店,新しい店 本店,2,壁,かべ\n", encoding="utf-8"); page.goto(U + "?p=import"); page.set_input_files("input[name=csv]", str(f)); press(page.locator("button", has_text="読み込む")); check("読めない行があれば入れない・行の番号を言う", "3 行目：種類「かべ」" in T()); f.write_text(f.read_text().replace("かべ", "壁面看板"), encoding="utf-8"); page.set_input_files("input[name=csv]", str(f)); press(page.locator("button", has_text="読み込む")); check("CSV で看板が入る", "看板を 2 枚足し" in T())
    print("■ AI の窓口"); check("合言葉が違うと断る", mcp(U, "bad", "summary")[0], 401); q = mcp(U, "testtoken-a", "summary"); check("概要", (q[0], q[1]["items"]), (200, 4)); st, q = mcp(U, "testtoken-a", "draft_inspection", {"item_id": int(t1), "done_on": D(0), "person": "AI", "kind": "me", "way": "ground", "judge": "keep", "checks": {"katamuki": "ok"}, "findings": "下書きの文"}); check("下書きを作れる", st, 200); page.goto(U); check("ホームに下書きが出る", "AI の下書き" in T()); page.goto(U + f"?p=insp_edit&id={q['draft_id']}"); save(page); check("人が確かめて記録になる", "点検を保存しました" in T() and "AI の下書き" not in T())
    e = {**os.environ, "KKANBAN_URL": U, "KKANBAN_TOKEN": "testtoken-a"}; o = subprocess.run(["php", str(ROOT / "public/kkanbantenken_mcp.php")], input="\n".join(json.dumps(x) for x in ({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {}}, {"jsonrpc": "2.0", "id": 2, "method": "tools/list"}, {"jsonrpc": "2.0", "id": 3, "method": "tools/call", "params": {"name": "kt_sites", "arguments": {}}})) + "\n", capture_output=True, text=True, env=e, timeout=60).stdout.splitlines(); check("手元のブリッジ", (len(o), len(json.loads(o[1])["result"]["tools"]), "試験の本店" in o[2]), (3, 13, True))


# ---------------------------------------------------------------- 普通の置き場 b・c：2社分を置いても混ざらない・役割・書きかけ・停止・回数の上限・契約の終わり
def part_role(r, P):
    B, C = P + "/b/kkanbantenken.php", P + "/c/kkanbantenken.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); print("■ 2社分を同じホストに置く"); first_user(page, B, "setup-b", "boss", PW); ru = make_rule(page, B, "B市", permit_m="24", pro_h="4"); k1 = make_client(page, B, "Bの食堂"); s1 = make_site(page, B, k1, "Bの本店", ru); t1 = make_item(page, B, s1, "1"); k2 = make_client(page, B, "Bの薬局"); s2 = make_site(page, B, k2, "Bの薬局 駅前", ru, "m6"); t2 = make_item(page, B, s2, "1", "薬局の袖看板", own="own"); t3 = make_item(page, B, s2, "2", "薬局の壁看板")
    for t in (t1, t2):
        page.goto(B + f"?p=permit_edit&item={t}"); page.fill("#f_no", f"B第{t}号"); page.fill("#f_to_on", D(40)); save(page)
    c2, p2 = r.ctx(); first_user(p2, C, "setup-c", "boss", PW); make_site(p2, C, make_client(p2, C, "Cの店"), "Cの本店"); cb = [c for c in ctx.cookies() if c["name"].startswith("kkanban_")]; cc = [c for c in c2.cookies() if c["name"].startswith("kkanban_")]
    page.goto(C); check("b に入った画面で c を開いても、入っていない", "ログイン" in page.inner_text("h1")); check("Cookie の名前と届く範囲が別", (cb[0]["name"] != cc[0]["name"], cb[0]["path"], cc[0]["path"]), (True, "/b/", "/c/"))
    x = raw(C + "?p=clients", headers={"Cookie": f"{cc[0]['name']}={cb[0]['value']}"})[2]; check("b の印を c の名前で送っても入れない（名前も合言葉も同じ人）", "Bの食堂" not in x and "Cの店" not in x and "ログイン" in x); x = raw(B + "?p=clients", headers={"Cookie": f"{cb[0]['name']}={cc[0]['value']}"})[2]; check("c の印を b の名前で送っても入れない", "Bの食堂" not in x and "ログイン" in x); check("AI の合言葉も別", (mcp(C, "testtoken-b", "summary")[0], mcp(C, "testtoken-c", "summary")[1]["sites"]), (401, 1)); check("データが混ざらない", "Bの本店" not in (p2.goto(C + "?p=sites") and p2.inner_text("body")))
    print("■ 点検の担当"); add_user(page, B, "genba", PW + "g"); check("人を足せる", "担当 genba" in T()); c3, g = r.ctx(390, 844, is_mobile=True, has_touch=True); G = lambda: g.inner_text("body"); login(g, B, "genba", PW + "g"); check("点検の担当で入れる", "きょうの点検" in G() and "お客様" not in g.inner_text("nav"))
    no = ("clients", f"client&id={k1}", "client_edit", f"client_end&id={k1}", f"export&id={k1}", f"site_edit&id={s1}", f"item_edit&id={t1}", "permits", f"permit_edit&item={t1}", "renew&id=1", "rule_edit", "due", "stats", f"report&site={s1}", "users", "user_edit", "import", "csv&t=items", "settings", f"print&f=report&site={s1}&from=2026-01-01&to=2026-12-31", "print&f=renew&id=1"); check("事務だけの画面を、サーバーで断る（点検の担当）", {q: g.goto(B + "?p=" + q).status for q in no}, {q: 403 for q in no}); g.goto(B + "?p=rules"); check("自治体の決まりは読めるが、写せない", "B市" in G() and g.locator("button[name=sample]").count() == 0); g.goto(B); tok = g.locator("input[name=csrf]").first.get_attribute("value"); raw(B + "?p=rules", {"csrf": tok, "sample": "tokyo"}, {"Cookie": cookies(c3, "/b/")}); g.goto(B + "?p=rules"); check("見本の写しを直接送っても、増えない", "東京都" in G(), False)
    g.goto(B + f"?p=insp_edit&item={t1}"); g.select_option("#f_way", "ladder"); mark(g, "sabi", "fix"); g.fill("textarea[name='nt[sabi]']", "柱のさび"); g.select_option("#f_judge", "fix"); check("スマホ幅 点検", no_overflow(g)); save(g); check("点検を入れられる・名前が残る", "担当 genba" in G() and "点検を保存しました" in G()); g.goto(B + "?p=insps"); press(g.locator("a[href*='p=insp_edit&id=']").first); iu = g.url; f = {**hidden(g, "form[data-once]"), "del": "1"}; check("消すボタンは無く、送っても消せない", (g.locator("button[name=del]").count(), raw(iu, f, {"Cookie": cookies(c3, "/b/")})[0]), (0, 403))
    page.goto(B + f"?p=insp_edit&item={t2}"); page.select_option("#f_way", "ground"); mark(page, "katamuki", "ok"); page.select_option("#f_judge", "keep"); save(page); page.goto(B + f"?p=item&id={t2}"); q = page.locator("a[href*='p=insp_edit&id=']").first.get_attribute("href").split("?")[1]; check("ほかの人の記録は直せない", g.goto(B + "?" + q).status, 403)
    print("■ お店の人"); add_user(page, B, "tencho", PW + "s", "shop", k2); c5, e = r.ctx(390, 844, is_mobile=True, has_touch=True); E = lambda: e.inner_text("body"); login(e, B, "tencho", PW + "s"); check("自分の会社だけが見える", "Bの薬局 駅前" in E() and "Bの本店" not in E()); ng = tuple(q for q in no if not q.startswith(("report", "print", "permits"))) + ("rules", f"insp_edit&item={t2}", f"walk&site={s2}", "insps", "find_edit&id=1"); check("看板会社だけの画面を断る（お店の人）", {q: e.goto(B + "?p=" + q).status for q in ng}, {q: 403 for q in ng}); no = (f"site&id={s1}", f"item&id={t1}", f"look&site={s1}", f"print&f=item&id={t1}", f"print&f=sheet&site={s1}", f"print&f=report&site={s1}&from=2026-01-01&to=2026-12-31"); check("ほかのお客様は、番号を打っても開けない", {q: e.goto(B + "?p=" + q).status for q in no}, {q: 404 for q in no}); check("ほかのお客様の異常には返事できない", e.goto(B + "?p=find_reply&id=1").status, 404); e.goto(B + "?p=permits"); check("許可は、自分の会社の分だけ", f"B第{t2}号" in E() and f"B第{t1}号" not in E()); check("申請に写す資料は開けない", e.goto(B + "?p=print&f=renew&id=2").status in (403, 404))
    e.goto(B + f"?p=look&site={s2}"); lookm(e, t2, "bad"); e.locator(f"input[name='mk[{t2}][p][]'][value=kake]").check(); e.fill(f"textarea[name='mk[{t2}][t]']", "カバーのねじが無い"); check("スマホ幅 お店の目視", no_overflow(e)); save(e); check("目視を入れられる", "目視を保存しました" in E()); page.goto(B + "?p=finds"); check("看板会社に伝わる", "カバーのねじが無い" in T()); press(page.locator("tr", has_text="カバー").locator("a", has_text="開く")); page.select_option("#f_state", "told"); page.fill("#f_told_on", D(0)); page.fill("#f_memo", "社内だけのメモ"); page.fill("#f_basis", "写真"); save(page)
    e.goto(B); press(e.locator("a", has_text="返事をする").first); check("返事の画面に、ほかにも頼めると出る・社内のメモは出ない", "ほかの会社にも頼めます" in E() and "社内だけ" not in E()); e.select_option("#f_ans", "no"); save(e); check("直さないには理由が要る", "理由を書いて" in E()); e.select_option("#f_ans", "other"); save(e); page.goto(B + "?p=finds"); check("返事が会社に届く", "直すと決まった" in T() and "ほかの会社" in T())
    e.goto(B + "?p=find_new"); e.select_option("#f_at", f"i{t3}"); e.select_option("#f_source", "storm"); e.fill("#f_what", "板の端が浮いている"); save(e); check("異常を連絡できる・待たずに下を空けると言う", "伝わりました" in E() and "下を空け" in E() and "浮いている" in E())
    page.goto(B + f"?p=report&site={s2}"); href = page.locator("a[href*='f=report']").get_attribute("href").split("?")[1]; check("送る前の報告書は開けない", e.goto(B + "?" + href).status, 403); page.fill("input[name=sent_on]", D(0)); press(page.locator("button[name=sent]")); check("送ると、お店の人が開ける", e.goto(B + "?" + href).status == 200 and "Bの薬局" in E() and "社内だけ" not in E() and "自治体の様式を使って" in E())
    print("■ 入力の途中でログインが切れても、書いた内容が残る"); once = lambda c: c.clear_cookies()
    e.goto(B + f"?p=look&site={s2}"); lookm(e, t2, "ok"); lookm(e, t3, "bad"); e.fill(f"textarea[name='mk[{t3}][t]']", "=途中の<b>言葉</b>\"'"); e.fill("#f_memo", "ひとことも残る"); once(c5); save(e); check("入り直しの画面が出る（401）", "入り直しが必要です" in E() and "預かっています" in E()); e.fill("#login", "tencho"); e.fill("#pass", "machigai-machigai"); press(e.locator("button[name=enter]")); check("合言葉をまちがえても、まだ預かっている", e.locator("input[name=keep]").count(), 1); e.fill("#login", "tencho"); e.fill("#pass", PW + "s"); press(e.locator("button[name=enter]")); check("元の画面に戻り、印も言葉も残っている", (f"site={s2}" in e.url, e.locator(f"input[name='mk[{t2}][m]'][value=ok]").is_checked(), e.input_value(f"textarea[name='mk[{t3}][t]']"), e.input_value("#f_memo"), e.locator("#kept").count()), (True, True, "=途中の<b>言葉</b>\"'", "ひとことも残る", 1)); save(e); check("そのまま保存できる", "目視を保存しました" in E())
    g.goto(B + f"?p=insp_edit&item={t1}"); g.select_option("#f_way", "roof"); mark(g, "kiso", "fix"); g.fill("textarea[name='nt[kiso]']", "書きかけの基礎"); g.fill("#f_findings", "書きかけの説明"); once(c3); save(g); g.fill("#login", "genba"); g.fill("#pass", PW + "g"); press(g.locator("button[name=enter]")); check("点検の書きかけ", (g.locator("input[name='ck[kiso]'][value=fix]").is_checked(), g.input_value("textarea[name='nt[kiso]']"), g.input_value("#f_findings"), g.input_value("#f_way")), (True, "書きかけの基礎", "書きかけの説明", "roof"))
    for u, sel in ((f"?p=item_edit&id={t1}", "#f_note"), ("?p=find_edit&id=1", "#f_what"), (f"?p=permit_edit&item={t3}", "#f_note"), (f"?p=rule_edit&id={ru}", "#f_who"), (f"?p=site_edit&id={s1}", "#f_hurry_rule"), (f"?p=client_edit&id={k1}", "#f_note"), (f"?p=report&site={s1}", "#cm")):
        page.goto(B + u); page.fill(sel, "書きかけ"); once(ctx); save(page); page.fill("#login", "boss"); page.fill("#pass", PW); press(page.locator("button[name=enter]")); check(f"書きかけ {u.split('&')[0]}", page.input_value(sel) if page.locator(sel).count() else T()[:80], "書きかけ")
    page.goto(B + f"?p=client_edit&id={k1}"); page.fill("#f_note", "別の窓で入り直し"); w = ctx.new_page(); once(ctx); login(w, B, "boss", PW); check("別の窓で入り直したあと、前の窓から送っても残る", (save(page), page.input_value("#f_note"))[1], "別の窓で入り直し"); w.close()
    x = raw(B + "?p=login", {"login": "boss", "pass": PW, "enter": "1", "keep": '{"name":"外から"}', "back": f"p=client_edit&id={k1}"}, {"Origin": "https://evil.example"}); check("よその画面から送られた書きかけは受け取らない", x[0] == 302 and "client_edit" not in x[1].get("Location", ""))
    print("■ 停止・合言葉の変更"); g.goto(B + f"?p=insp_edit&item={t1}"); g.select_option("#f_way", "ground"); mark(g, "katamuki", "ok"); g.select_option("#f_judge", "keep"); page.goto(B + f"?p=item&id={t1}"); n0 = page.locator("a[href*='p=insp_edit&id=']").count(); page.goto(B + "?p=users"); press(page.locator("tr", has_text="genba").locator("a")); page.uncheck("input[name=active]"); press(page.locator("form button.btn", has_text="保存する")); save(g); check("停止した人の、開いたままの画面から保存できない", "入り直しが必要です" in G()); page.goto(B + f"?p=item&id={t1}"); check("記録は増えていない", page.locator("a[href*='p=insp_edit&id=']").count(), n0); g.goto(B); check("停止した人の画面は、ログインに戻る", "ログイン" in g.inner_text("h1")); login(g, B, "genba", PW + "g"); check("停止した人は入れない", "いまは使えない人" in G())
    page.goto(B + "?p=user_edit&id=1"); page.uncheck("input[name=active]"); press(page.locator("form button.btn", has_text="保存する")); check("最後の事務の人は停止できない", "入れる事務の人が、ほかにいません" in T()); c4, h = r.ctx(); login(h, B, "boss", PW); check("別の端末でも入れる", "ホーム" in h.inner_text("body")); page.goto(B + "?p=password"); page.fill("#old", PW); page.fill("#new", PW + "-new"); page.fill("#new2", PW + "-new"); press(page.locator("form button", has_text="変える")); check("合言葉を変えた本人は、そのまま使える", "合言葉を変えました" in T()); h.goto(B); check("ほかの端末は入り直し", "ログイン" in h.inner_text("h1")); login(h, B, "boss", PW); check("古い合言葉では入れない", "合言葉が違う" in h.inner_text("body"))
    print("■ 契約の終わり"); x = csv(page, B + f"?p=csv&t=looks&client={k2}"); check("そのお客様の分だけの CSV", "Bの薬局" in x and "Bの食堂" not in x)
    with page.expect_download() as d:
        page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); }", B + f"?p=export&id={k2}")
    z = zipfile.ZipFile(d.value.path()); zt = "".join(z.read(k).decode("utf-8-sig") for k in z.namelist() if k.endswith(".csv")); check("ZIP が開ける・そのお客様の分だけ", (z.testzip(), len(z.namelist()) >= 7, "Bの薬局" in zt, "Bの食堂" in zt, "社内だけ" in zt), (None, True, True, False, False)); y0 = {k: csv(page, B + f"?p=csv&t={k}&client={k1}") for k in ("items", "permits", "insps", "finds")}
    page.goto(B + f"?p=client_end&id={k2}"); check("終える前は、消すボタンが無い", page.locator("button[name=erase]").count(), 0); e.goto(B); press(page.locator("button[name=end]")); check("終えると、お店の人の開いたままの画面が止まる", "ログイン" in (e.goto(B + f"?p=site&id={s2}") and e.inner_text("h1"))); login(e, B, "tencho", PW + "s"); check("受け持ちが終わったお店の人は入れない", "いまは使えない人" in E()); page.fill("#nm", "Bの薬"); page.check("input[name=sure]"); press(page.locator("button[name=erase]")); check("名前が違えば消さない", "何も消していません" in T()); page.fill("#nm", "Bの薬局"); press(page.locator("button[name=erase]")); check("渡した印が無ければ消さない", "何も消していません" in T()); page.fill("#nm", "Bの薬局"); page.check("input[name=sure]"); press(page.locator("button[name=erase]")); check("そのお客様の分だけを消せる", "を消しました" in T() and page.goto(B + f"?p=item&id={t2}").status == 404 and "tencho" not in (page.goto(B + "?p=users") and T())); check("ほかのお客様の記録は変わらない", {k: csv(page, B + f"?p=csv&t={k}&client={k1}") for k in y0}, y0)
    print("■ 偽の送信・回数の上限"); check("印の無い送信を断る", raw(B + "?p=settings", {"insp": "5"}, {"Cookie": cookies(ctx, "/b/")})[0], 400); check("外から設定とデータが読めない作り（.htaccess）", "Require all denied" in (ROOT / "public/.htaccess").read_text() and (ROOT / "outputs/local/b/kkanbantenken_data/.htaccess").is_file())
    res = at_once(P + "/c/kkanbantenken-mascot.png", [lambda: raw(C + "?p=login", {"login": "boss", "pass": "bad", "enter": "1"})[0]] * 40); check("ログインの間違いは、40本を同時に送っても10回まで・500 にならない", (res.count(200), res.count(429)), (10, 30)); check("止まっているあいだは、正しい合言葉でも入れない", raw(C + "?p=login", {"login": "boss", "pass": PW, "enter": "1"})[0], 429); check("もう入っている人は、そのまま使える", "Cの本店" in (p2.goto(C + "?p=sites") and p2.inner_text("body"))); res = at_once(P + "/c/kkanbantenken-mascot.png", [lambda: mcp(C, "bad", "summary")[0]] * 20); check("AI の窓口も10回まで（前の1回と合わせて）", (res.count(401), res.count(429)), (9, 11))
    D3 = P + "/d/kkanbantenken.php"; res = at_once(P + "/d/kkanbantenken-mascot.png", [lambda: raw(D3)[0]] * 12); check("初めての日に、12人が同時に開いても壊れない", set(res), {200}); res = at_once(P + "/d/kkanbantenken-mascot.png", [(lambda i: lambda: raw(D3 + "?p=login", {"setup": "setup-d", "name": "人", "login": f"hito{i}", "pass": PW, "enter": "1"})[0])(i) for i in range(6)]); check("最初の人の登録を同時に送っても、1人だけ", (res.count(302), 500 in res), (1, False))


# ---------------------------------------------------------------- デモ
def part_demo_pc(r, P):
    U = P + "/kkanbantenken.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); print("■ デモ（PC の画面）")
    for name, q in {"home": "", "clients": "?p=clients", "client": "?p=client&id=1", "client_end": "?p=client_end&id=4", "sites": "?p=sites", "site": "?p=site&id=1", "walk": "?p=walk&site=1", "item": "?p=item&id=1", "item_edit": "?p=item_edit&id=1", "permits": "?p=permits", "permit": "?p=permit_edit&id=2", "next_permit": "?p=permit_edit&item=1&from=2", "renew": "?p=renew&id=2", "rules": "?p=rules", "rule": "?p=rule_edit&id=1", "insp": "?p=insp_edit&item=1", "insps": "?p=insps", "looks": "?p=looks", "look": "?p=look&site=2", "finds": "?p=finds&all=1", "find": "?p=find_edit&id=2", "due": "?p=due", "stats": "?p=stats", "report": "?p=report&site=1", "users": "?p=users", "import": "?p=import", "settings": "?p=settings", "seido": "?p=seido"}.items():
        s = page.goto(U + q); check(f"開く {name}", s.status == 200 and whole(page)); page.screenshot(path=str(SHOTS / f"{name}.png"), full_page=True)
    check("デモは noindex を付けない", (page.locator("meta[name=robots]").count(), page.goto(U).headers.get("x-robots-tag")), (0, None)); t = T() + (page.goto(U + "?p=due") and T()); check("見本に、過ぎた・近い・未確認・返事待ち・手当てがまだ・下書きの例がある", [w for w in ("過ぎた", "あと", "未確認", "手当てがまだ", "AI の下書き", "更新を申請した") if w not in t] + ([] if "返事待ち" in (page.goto(U + "?p=finds") and T()) else ["返事待ち"]), []); check("デモでは AI の窓口は閉じている", mcp(U, "x", "summary")[0], 404); check("デモでは人を足せない", page.goto(U + "?p=user_edit").status, 404)
    page.goto(U + "?p=report&site=1"); press(page.locator("button[name=adopt]")); check("AI の下書きを、確かめて報告書に入れられる", "下書きを確かめて" in T() and "袖看板" in page.input_value("#cm")); page.goto(U + "?p=look&site=2"); lookm(page, 5, "ok"); save(page); check("デモで目視を保存できる", "目視を保存しました" in T())
    for role, w in (("tech", "きょうの点検"), ("shop", "お店の看板")):
        page.goto(U); press(page.locator(f"button[value={role}]")); check(f"役割を切り替えられる {role}", w in page.inner_text("h1")); page.screenshot(path=str(SHOTS / f"home_{role}.png"), full_page=True)
    check("お店の人には、ほかの会社が見えない", "見本第一ビル" not in T() and "見本食堂 本店" in T())


def part_demo_paper(r, P):
    U = P + "/kkanbantenken.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); print("■ デモ（説明のページ・印刷・スマホ）"); page.goto(P + "/"); ld = json.loads(page.locator('script[type="application/ld+json"]').inner_text()); check("JSON-LD", sorted(x["@type"] for x in ld["@graph"]), ["BreadcrumbList", "FAQPage", "SoftwareApplication", "WebPage"])
    check("説明のページ", "看板点検台帳" in page.title() and "無料" not in T() and not re.search(r"\d円", T())); page.screenshot(path=str(SHOTS / "lp.png"), full_page=True); page.goto(U + "?p=report&site=1"); q = page.locator("a[href*='f=report']").get_attribute("href").split("?p=print&")[1]
    for name, q in {"houkoku": q, "rireki": "f=item&id=1", "koushin": "f=renew&id=2", "youshi": "f=sheet&site=1"}.items():
        s = page.goto(U + "?p=print&" + q); t = T(); check(f"印刷 {name}（断りが付き、連絡先が出ない）", s.status == 200 and whole(page) and "証明でも" in t and "000-1111" not in t); page.screenshot(path=str(PRINT / f"{name}.png"), full_page=True); page.pdf(path=str(PRINT / f"{name}.pdf"), prefer_css_page_size=True)
    c2, p2 = r.ctx(); p2.goto(U + "?p=client_edit"); p2.fill("#f_name", "ほかの訪問者"); save(p2); page.goto(U + "?p=clients"); check("訪問者ごとに別のデータ", "ほかの訪問者" in T(), False)
    c3, m = r.ctx(390, 844, is_mobile=True, has_touch=True, device_scale_factor=2)
    for name, q in {"home": "", "site": "?p=site&id=1", "item": "?p=item&id=1", "insp": "?p=insp_edit&item=1", "walk": "?p=walk&site=1", "finds": "?p=finds", "find": "?p=find_edit&id=2", "permits": "?p=permits", "permit": "?p=permit_edit&id=2", "renew": "?p=renew&id=2", "rules": "?p=rules", "rule": "?p=rule_edit&id=1", "seido": "?p=seido", "report": "?p=report&site=1", "look": "?p=look&site=2", "due": "?p=due", "stats": "?p=stats", "client_end": "?p=client_end&id=4", "item_edit": "?p=item_edit&id=1"}.items():
        m.goto(U + q); check(f"スマホ幅 {name}", no_overflow(m)); m.screenshot(path=str(SHOTS / f"mobile_{name}.png"), full_page=True)
    m.goto(U); press(m.locator("button[value=shop]")); check("お店の人の画面に切り替えられる", "お店の看板" in m.inner_text("h1") and m.goto(U + "?p=clients").status == 403); m.goto(U); check("スマホ幅 お店の人のホーム", no_overflow(m)); m.screenshot(path=str(SHOTS / "mobile_shop.png"), full_page=True); check("選ぶボタンは、指で押せる大きさ", m.goto(U + "?p=look&site=2") and min(m.locator(".seg label span").evaluate_all("a => a.map(x => x.getBoundingClientRect().height)")) >= 40); m.goto(P + "/"); check("スマホ幅 説明のページ", no_overflow(m))


(PRINT / "dummy.pdf").write_bytes(b"%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n")
PARTS = {"work": (part_work, "plain"), "role": (part_role, "plain"), "demo_pc": (part_demo_pc, "demo"), "demo_paper": (part_demo_paper, "demo")}
if A.part:
    f, k = PARTS[A.part]; png = getattr(A, k).rstrip("/") + ("/a" if k == "plain" else "") + "/kkanbantenken-mascot.png"
    # php -S は、接続の取り合いに負けた働き手が次の接続まで待つことがある（製品ではなく試験用サーバーの癖）。画像を取り続けて起こす
    threading.Thread(target=lambda: [raw(png) for _ in iter(lambda: time.sleep(0.4), 1)], daemon=True).start()
    with sync_playwright() as p:
        run = Run(p)
        try:
            f(run, getattr(A, k).rstrip("/"))
        except Exception as e:  # noqa: BLE001 途中で止まったら NG に数える
            errors.append(f"途中で止まった：{type(e).__name__} {str(e)[:600]}")
        run.br.close()
    print(f"@@{n[0]} {json.dumps(errors, ensure_ascii=False)}", flush=True); os._exit(1 if errors else 0)
t0 = time.time(); go = [k for k, v in PARTS.items() if getattr(A, v[1])]; url = [x for k in ("plain", "demo") if getattr(A, k) for x in (f"--{k}", getattr(A, k))]
ps = {k: subprocess.Popen([sys.executable, __file__, "--part", k, *url], stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True) for k in go}; total, bad = 0, []
for k, x in ps.items():
    o = x.communicate()[0]; m = re.search(r"^@@(\d+) (.*)$", o, re.M); print(f"===== {k}\n" + re.sub(r"^@@.*\n?", "", o, flags=re.M))
    if m:
        total += int(m[1]); bad += [f"{k}: {e}" for e in json.loads(m[2])]
    else:
        bad.append(f"{k}: 結果が出なかった")
print(f"{'NG ' + str(len(bad)) if bad else 'OK'}（{total} 件・{time.time() - t0:.0f}秒）")
for e in bad:
    print("  NG:", e)
sys.exit(1 if bad else 0)
