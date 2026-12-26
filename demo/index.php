<?php
// デモのトップ：製品の説明。台帳の画面は kkanbantenken.php
$base = is_file(__DIR__ . '/kkanbantenken_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);
require $base . '/kkanbantenken_seido.php';
function kt_disclaimer_lp(): string { return 'この台帳は、点検した人が見た範囲の記録です。看板が落ちないことの証明でも、条例に合っていることの判定でもありません。直すか・外すかを決めるのは、看板の持ち主です。'; }
$url = 'https://proto.exbridge.jp/kkanbantenken/';
$kapp = 'd509cdc392a39ce2';   // Kurage App Store の商品の番号
$title = '看板の点検の管理システム｜看板台帳・屋外広告物の許可の更新期限・安全点検の記録と報告書（' . KT_NAME . '）';
$desc = '看板会社のための、看板の点検の管理システムのデモです。店やビルの看板を1枚ずつ台帳にし、屋外広告物の許可の番号と期限、目で見る点検と有資格者の点検、傷みと直し、写真、次の点検の期限、お客様に出す報告書とCSVまで。自治体ごとに違う決まりは、表に入れて使います。';
$share = '【' . KT_NAME . '】店やビルの看板を1枚ずつ台帳にし、許可の更新期限、安全点検の記録、直しの履歴、お客様への報告書までつなげるシステムのデモ。点検の間隔や資格は、自治体ごとに入れられます。';
$faq = array(
    array('看板の点検は、法律で義務づけられていますか？', '屋外広告物法には、点検の間隔の全国共通の数字はありません。許可の期間、点検が要る看板、点検できる人は、自治体の条例・規則・要綱で決まります。台帳では自治体ごとに決まりを入れ、建物ごとにどの決まりかを選びます。'),
    array('自治体の決まりは、はじめから入っていますか？', '名古屋市・東京都・大阪府の、確かめた日と出どころを付けた見本を写せます。写したあとは自分で直して使います。ほかの自治体は、窓口や手引きで確かめて入れます。'),
    array('看板の点検には、どんな資格が要りますか？', '自治体で違います。屋外広告士・建築士・電気工事士・点検の技能講習の修了者などを挙げる自治体がありますが、建築士を認めていない所もあります。台帳では「目で見る点検」と「有資格者の点検」を分け、有資格者の点検では資格の名前と番号が無いと保存できません。'),
    array('高さが4mを超える看板は、何が変わりますか？', '建築基準法の工作物として、確認の申請と構造の基準が当たることがあります（建築基準法 第88条、同施行令 第138条）。台帳では、高さが4mを超えるのに確認の書類が未入力の看板に、確かめるよう出ます。当たるかどうかは建築の窓口で確かめます。'),
    array('看板が安全かどうかを、システムやAIが判定しますか？', 'しません。点検した人が見た範囲の記録を残すシステムです。さびの深さや傾きの限度の数値も入っていません。目で見ただけでは分からない傷みは「詳しい調査に回す」に分け、専門の会社の報告書を付けます。'),
    array('屋外広告物の許可の更新は、どう管理しますか？', '許可の番号・期間・管理者を看板ごとに残し、満了の日と、自治体の表に入れた申請の締め切りから、近い順に並べます。更新の前には、使える点検か、全部の項目を見たか、全景と表示面の写真があるか、直しが残っていないかを1つの画面で確かめられます。'),
    array('自社が付けた看板を、自社で点検してもよいですか？', '点検できる人の条件は自治体で確かめます。台帳では、自社が付けた看板だと報告書に載ります。自社で直すときは、直しが要ると考えた根拠と、ほかの会社にも頼めることを伝えた印が無いと「直すと決まった」にできません。'),
    array('契約が終わったお客様の記録は、渡せますか？', 'そのお客様の分だけを CSV と写真の ZIP にまとめて書き出し、渡したあとでその分だけを消せます。ほかのお客様の記録は変わりません。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => KT_NAME, 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）', 'url' => $url, 'image' => $url . 'kkanbantenken-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'), array('@type' => 'ListItem', 'position' => 2, 'name' => KT_NAME, 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>kkanbantenken-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>kkanbantenken-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#2b5fb3;--bd:#1d437f;--ink:#1b2329;--mut:#55626c;--line:#d5deed;--paper:#f5f8fd}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}a{color:var(--bd)}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#e3ecfa;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #adc3e6}
.pshare .btn.xb{background:#1b2329;color:#fff;border-color:#1b2329}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(20,40,25,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c373f}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e3ecfa;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#e6eefb}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c373f}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
@media(max-width:820px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:150px}}</style><?php if (($_SERVER['HTTP_HOST'] ?? '') === 'proto.exbridge.jp'): ?><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script><?php endif; ?></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ"><?= e(KT_NAME) ?></a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">店やビルの看板を作り、付けている会社の方へ</span>
    <h1>看板の点検を、1枚ごとの台帳からお客様への報告書まで。</h1>
    <p class="lead">付けた看板を登録すると、許可の満了と次の点検が近い順に並びます。担当はスマホで点検し、お店の人は下から見た変わりの有無を付けます。傷みは「異常と直し」に入り、落ちるおそれがあるものは、手当てを書くまで一番上に残ります。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-kkanbantenken'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-kkanbantenken') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="kkanbantenken.php">デモを開く</a> <?php if ($kapp !== ''): ?><a class="btn xb" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=kkanbantenken-demo">導入版を見る</a><?php endif; ?></div>
    <p class="hint">架空の看板会社と、食堂・ビル・薬局の看板の見本が入っています。あなた専用で、2日で消えます。点検の担当と、お店の人の画面にも切り替えられます。</p>
  </div>
  <img class="mascot" src="kkanbantenken-mascot.png" width="240" height="240" alt="Kurage のマスコット">
</div>
<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">台帳</span><h3>店・ビルごとの看板台帳</h3><p>種類・大きさ・高さ・表示面積・付けた年・取り付け方・作った会社・写真を1枚ずつ残します。CSV でまとめて入れられます。</p></div>
  <div class="card"><span class="tag">許可</span><h3>許可の番号と更新の期限</h3><p>屋外広告物の許可、道路の占用、工作物の確認を分けて残します。更新の前にそろえるものと、申請に写す資料も出ます。</p></div>
  <div class="card"><span class="tag">自治体の決まり</span><h3>自分の自治体に合わせる表</h3><p>許可の期間、点検の間隔、対象の高さと面積、点検できる人を、出どころと確かめた日つきで入れます。</p></div>
  <div class="card"><span class="tag">点検</span><h3>目で見る点検と有資格者の点検</h3><p>基礎・骨組み・取り付け部・板面・照明の18項目に印を付けます。押していない項目は「未確認」と残り、良好に数えません。</p></div>
  <div class="card"><span class="tag">異常と直し</span><h3>見つけてから直るまで</h3><p>すぐの手当て、伝えた日、お客様の返事、直す会社、根拠、終わった日と確かめた人を追います。</p></div>
  <div class="card"><span class="tag">報告と書き出し</span><h3>お客様への報告書</h3><p>看板の一覧、見立て、写真、直し、許可の期限を1つに印刷します。撤去した看板の記録も、集計と CSV に残ります。</p></div>
</div></section>
<section><h2>3つの役割の画面</h2><div class="steps">
  <div class="card"><h3>事務</h3><p>お客様・看板・許可・期限・報告書・集計・CSV・使う人を受け持ちます。</p></div>
  <div class="card"><h3>点検の担当</h3><p>建物の看板を順に点検し、写真と異常を記録します。</p></div>
  <div class="card"><h3>お店の人</h3><p>自分の店の看板だけが見えます。下からの目視、異常の連絡と返事、届いた報告書を受け持ちます。</p></div>
</div></section>
<section><h2>決まりと出どころ</h2><div class="scroll-x"><table><tr><th>決まり</th><th>中身</th><th>出どころ</th></tr><?php foreach (kt_rule_rows() as $r): ?><tr><td><b><?= e($r[0]) ?></b></td><td><?= e($r[1]) ?></td><td><?= e($r[2]) ?></td></tr><?php endforeach; ?></table></div>
<p class="hint">確かめた日 <?= e(KT_CHECKED_ON) ?>。<?= e(kt_disclaimer_lp()) ?></p></section>
<section><h2>よくある質問</h2><?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details><?php endforeach; ?></section>
</main>
<footer>株式会社エクスブリッジ　<a href="https://exbridge.jp/">exbridge.jp</a></footer>
<script>document.querySelectorAll('.cp').forEach(function(b){b.addEventListener('click',function(){navigator.clipboard.writeText(b.dataset.copy).then(function(){var o=b.parentNode.querySelector('.ok');o.hidden=false;setTimeout(function(){o.hidden=true},2000)})})})</script>
</body></html>
