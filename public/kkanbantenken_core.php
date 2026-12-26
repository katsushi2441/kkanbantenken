<?php
/**
 * 看板点検台帳 — 入力欄・許可と点検の期限・自治体の決まりの当てはめ・点検と異常の決まり・報告・集計・CSV・AI の窓口の中身。
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);

/* ================= 入力欄の決まり ================= */
/** k=列 l=見出し t=text|date|setym|select|textarea|check|num o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 g=見出し max=数の上限 */
function kt_spec(string $t): array
{
    $no = array('' => '（未確認）'); $first = fn(array $a) => array_map(fn($x) => $x[0], $a); $sel = array('' => '（選ぶ）'); $nomemo = '社内のメモ（お客様・報告・CSV・AI には出ません）';
    $open = array('k' => 'open_ok', 'l' => '「安全です」「落ちません」などの約束になる言葉を読み直した', 't' => 'check', 'w' => 1, 'help' => 'お客様に出る欄にそれらしい言葉があると、ここに印を付けるまで保存しません');
    $memo = array('k' => 'memo', 'l' => $nomemo, 'w' => 1);
    $S = array(
        'rule' => array(
            array('k' => 'name', 'l' => '自治体の名前', 'req' => 1, 'ph' => '例：名古屋市', 'w' => 2), array('k' => 'office', 'l' => '窓口・電話', 'w' => 2),
            array('g' => '許可', 'k' => 'permit_m', 'l' => '許可の期間（か月）', 't' => 'num', 'max' => 120, 'w' => 3, 'help' => '新しい許可の満了日の案に使います'), array('k' => 'apply_d', 'l' => '更新の申請は、満了の何日前までか', 't' => 'num', 'max' => 365, 'w' => 3, 'help' => '決まりが無ければ空のまま'), array('k' => 'before_m', 'l' => '申請に使える点検は、何か月以内か', 't' => 'num', 'max' => 36, 'w' => 3, 'help' => '決まりが無ければ空のまま'),
            array('k' => 'permit_note', 'l' => '許可の期間のただし書き', 't' => 'textarea', 'w' => 2), array('k' => 'apply_note', 'l' => '申請のしかた', 't' => 'textarea', 'w' => 2),
            array('g' => '点検', 'k' => 'every', 'l' => '全部の看板の点検の間隔', 't' => 'select', 'o' => array('' => '（決まりが無い・未確認）') + $first(kt_every()), 'w' => 2), array('k' => 'pro_m', 'l' => '有資格者の点検の間隔', 't' => 'select', 'o' => array('' => '（決まりが無い・未確認）') + $first(kt_every()), 'w' => 2),
            array('k' => 'pro_h', 'l' => '有資格者の点検が要る高さ（m を超えるもの）', 't' => 'num', 'max' => 100, 'w' => 2), array('k' => 'pro_a', 'l' => '有資格者の点検が要る表示面積（㎡を超えるもの）', 't' => 'num', 'max' => 1000, 'w' => 2, 'help' => '高さと面積は、どちらかを超えたら「要る」と見ます'),
            array('k' => 'pro_note', 'l' => '範囲のただし書き（対象外など）', 't' => 'textarea', 'w' => 2), array('k' => 'who', 'l' => '点検できる人（資格）', 't' => 'textarea', 'w' => 2), array('k' => 'attach', 'l' => '申請に付けるもの', 't' => 'textarea', 'w' => 1),
            array('g' => 'どこで確かめたか', 'k' => 'src', 'l' => '出どころ（条例の名前と条・ページの URL など）', 'req' => 1, 't' => 'textarea', 'w' => 2), array('k' => 'checked_on', 'l' => '確かめた日', 't' => 'date', 'req' => 1, 'w' => 2),
        ),
        'client' => array(
            array('k' => 'name', 'l' => 'お客様の名前', 'req' => 1, 'ph' => '例：見本食堂', 'w' => 2), array('k' => 'kana', 'l' => 'ふりがな', 'w' => 2),
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => $no + kt_client_kinds(), 'w' => 3), array('k' => 'person', 'l' => '窓口の人', 'ph' => '例：店長・管理の担当', 'w' => 3), array('k' => 'tel', 'l' => '電話番号', 'w' => 3), array('k' => 'email', 'l' => 'メール', 'w' => 2), array('k' => 'address', 'l' => '住所', 'w' => 2),
            array('g' => '契約', 'k' => 'contract', 'l' => '契約の中身（メモ。報告には出ません）', 'ph' => '例：年1回の点検と報告書・直しは別の見積もり', 'w' => 1), array('k' => 'contract_from', 'l' => '契約の始まり', 't' => 'date', 'w' => 3), array('k' => 'contract_to', 'l' => '契約の終わり', 't' => 'date', 'w' => 3),
            array('k' => 'note', 'l' => $nomemo, 't' => 'textarea', 'w' => 1),
        ),
        'site' => array(
            array('k' => 'name', 'l' => '建物・店の名前', 'req' => 1, 'ph' => '例：見本食堂 本店', 'w' => 2), array('k' => 'address', 'l' => '所在地', 'w' => 2),
            array('k' => 'rule_id', 'l' => 'どの自治体の決まりか', 't' => 'select', 'o' => $no + kt_rule_options(), 'w' => 2, 'help' => '「自治体の決まり」で入れたものから選びます。選ぶと、許可と点検の期限を出せます'), array('k' => 'fire', 'l' => '防火地域か', 't' => 'select', 'o' => $no + kt_yn(), 'w' => 2),
            array('k' => 'owner', 'l' => '建物の持ち主（借りている店のとき）', 'w' => 2, 'help' => '看板の付いた壁が誰のものかで、直しを決める人が変わります'), array('k' => 'state', 'l' => 'いま', 't' => 'select', 'o' => array('use' => '受け持っている', 'end' => '終わった'), 'w' => 2),
            array('g' => '点検', 'k' => 'every', 'l' => '看板会社の点検の間隔（契約の値）', 't' => 'select', 'o' => array('' => '（自治体の決まりと同じ）') + $first(kt_every()), 'w' => 2, 'help' => '自治体の間隔より長くは扱いません（短いほうで期限を出します）'), array('k' => 'start_on', 'l' => '最初の点検の期限', 't' => 'date', 'w' => 2),
            array('g' => 'お店の目視', 'k' => 'look_every', 'l' => '間隔（お客様と決めた値）', 't' => 'select', 'o' => $no + $first(kt_look_every()), 'w' => 2), array('k' => 'look_by', 'l' => '見る人', 'ph' => '例：店長・開店の当番', 'w' => 2),
            array('k' => 'hurry_rule', 'l' => '落ちるおそれを見たときの決めごと（連絡先・その場でしてよいこと）', 't' => 'textarea', 'ph' => '例：店長に電話し、下の通路をコーンで空ける。外す・切るのは、店長の返事をもらってから', 'w' => 1),
            array('k' => 'note', 'l' => $nomemo, 't' => 'textarea', 'ph' => '例：高所作業車は朝7時まで・電源は裏の分電盤', 'w' => 1),
        ),
        'item' => array(
            array('k' => 'no', 'l' => '看板の番号', 'req' => 1, 'ph' => '例：1', 'w' => 3), array('k' => 'name', 'l' => '名前', 'req' => 1, 'ph' => '例：正面の袖看板', 'w' => 3), array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => $no + kt_kinds(), 'w' => 3),
            array('k' => 'place', 'l' => '付いている場所', 'ph' => '例：南側の壁 2〜3階', 'w' => 2), array('k' => 'size', 'l' => '大きさ', 'ph' => '例：幅0.9m × 高さ3.6m × 厚さ0.25m', 'w' => 2),
            array('k' => 'h', 'l' => '高さ（m）', 't' => 'num', 'max' => 200, 'w' => 3, 'help' => '自治体の測り方で'), array('k' => 'area', 'l' => '表示面積の合計（㎡）', 't' => 'num', 'max' => 5000, 'w' => 3, 'help' => '自治体の測り方で'), array('k' => 'light', 'l' => '照明', 't' => 'select', 'o' => $no + kt_lights(), 'w' => 3),
            array('g' => '取り付け方', 'k' => 'fix', 'l' => 'どう付いているか', 't' => 'select', 'o' => $no + kt_fixes(), 'w' => 3), array('k' => 'wall', 'l' => '付いている所の材料', 't' => 'select', 'o' => $no + kt_walls(), 'w' => 3), array('k' => 'fix_note', 'l' => '金物・本数など（図面や写真で分かる分だけ）', 'w' => 3),
            array('g' => '作った会社と年', 'k' => 'own', 'l' => 'どこが作ったか', 't' => 'select', 'o' => $no + kt_owns(), 'w' => 3, 'help' => '当社の看板を当社が点検するときは、報告書にそう書きます'), array('k' => 'builder', 'l' => '作った・付けた会社', 'w' => 3), array('k' => 'set_ym', 'l' => '付けた年月', 't' => 'setym', 'ph' => '2015-04（年だけでも）', 'w' => 3),
            array('g' => '許可と確認', 'k' => 'permit', 'l' => '屋外広告物の許可が要るか', 't' => 'select', 'o' => $no + kt_yn(), 'w' => 3), array('k' => 'permit_why', 'l' => '要らないときは、その理由と確かめた先', 'w' => 3), array('k' => 'road', 'l' => '道路の上に出ているか', 't' => 'select', 'o' => $no + kt_yn(), 'w' => 3),
            array('k' => 'kakunin', 'l' => '工作物の確認（高さ4mを超えるとき）', 't' => 'select', 'o' => $no + kt_kakunin(), 'w' => 3), array('k' => 'pro', 'l' => '有資格者の点検が要るか', 't' => 'select', 'o' => array('' => '（自治体の高さ・面積から出す）') + kt_yn(), 'w' => 3), array('k' => 'pro_why', 'l' => '自分で決めたときの理由', 'w' => 3),
            array('g' => 'いま', 'k' => 'state', 'l' => '看板の状態', 't' => 'select', 'o' => kt_item_states(), 'w' => 3), array('k' => 'removed_on', 'l' => '撤去した・移した日', 't' => 'date', 'w' => 3), array('k' => 'why', 'l' => 'その理由', 'w' => 3),
            array('k' => 'note', 'l' => $nomemo, 't' => 'textarea', 'w' => 1),
        ),
        'permit' => array(
            array('k' => 'kind', 'l' => '許可の種類', 't' => 'select', 'o' => kt_permit_kinds(), 'w' => 3), array('k' => 'no', 'l' => '許可の番号', 'ph' => '例：7指令第000号', 'w' => 3), array('k' => 'state', 'l' => 'いま', 't' => 'select', 'o' => kt_permit_states(), 'w' => 3),
            array('k' => 'from_on', 'l' => '許可の始まり', 't' => 'date', 'w' => 3), array('k' => 'to_on', 'l' => '満了の日', 't' => 'date', 'w' => 3, 'help' => '許可書に書いてある日を入れます。空なら「未確認」と出ます'), array('k' => 'applied_on', 'l' => '更新を申請した日', 't' => 'date', 'w' => 3),
            array('k' => 'holder', 'l' => '許可を受けた人・広告主', 'w' => 3), array('k' => 'manager', 'l' => '届け出た管理者', 'w' => 3), array('k' => 'office', 'l' => '許可をした所', 'ph' => '例：見本市 屋外広告物の窓口', 'w' => 3),
            array('k' => 'note', 'l' => $nomemo, 't' => 'textarea', 'w' => 1),
        ),
        'look' => array(array('k' => 'done_on', 'l' => '見た日', 't' => 'date', 'req' => 1, 'w' => 2), array('k' => 'memo', 'l' => 'ひとこと（看板会社にも見えます）', 'w' => 2, 'ph' => '例：きのうの強風のあとに見た')),
        'insp' => array(
            array('k' => 'done_on', 'l' => '点検した日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => $first(kt_insp_kinds()), 'req' => 1, 'w' => 3), array('k' => 'person', 'l' => '点検した人', 'req' => 1, 'w' => 3),
            array('k' => 'way', 'l' => 'どこから見たか', 't' => 'select', 'o' => $sel + kt_ways(), 'req' => 1, 'w' => 3), array('k' => 'qual', 'l' => '資格の名前と番号（報告書にこのとおり出ます）', 'w' => 3, 'help' => '有資格者の点検では必須です'), array('k' => 'org', 'l' => '点検した会社（当社なら空）', 'w' => 3),
        ),
        'insp2' => array(
            array('g' => '見立てと次にすること', 'k' => 'judge', 'l' => '点検した人の見立て', 't' => 'select', 'o' => $sel + $first(kt_judges()), 'req' => 1, 'w' => 2, 'help' => '条例に合っているかの判定ではありません'), array('k' => 'next_on', 'l' => '次に見る日', 't' => 'date', 'w' => 2, 'help' => '「経過を見る」では必ず入れます。空なら点検の間隔から出します'),
            array('k' => 'why', 'l' => '見立ての理由', 't' => 'textarea', 'w' => 1, 'help' => '印と見立てが食い違うとき（「直しが要る」があるのに使い続ける、など）は、理由が要ります'),
            array('k' => 'findings', 'l' => '看板のようすと、次にすることの説明（報告に載ります）', 't' => 'textarea', 'w' => 1), $memo, $open,
        ),
        'find' => array(
            array('k' => 'found_on', 'l' => '見つけた日・連絡を受けた日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'source', 'l' => 'どこから', 't' => 'select', 'o' => $sel + kt_find_from(), 'req' => 1, 'w' => 3), array('k' => 'state', 'l' => '進み具合', 't' => 'select', 'o' => kt_find_states(), 'w' => 3),
            array('k' => 'what', 'l' => '異常のようす（報告に載ります）', 't' => 'textarea', 'req' => 1, 'w' => 1),
            array('g' => 'すぐの手当て', 'k' => 'hurry', 'l' => '落ちる・倒れるおそれがあると見た', 't' => 'check', 'w' => 2), array('k' => 'safe_on', 'l' => '手当てをした日', 't' => 'date', 'w' => 2), array('k' => 'safe', 'l' => 'した手当て（下を空けた・縛った・外した・電気を切った など）と、した人', 'w' => 1, 'help' => 'おそれがあると見たときは、手当てが入るまでホームの一番上に出続けます'),
            array('g' => 'お客様とのやりとり', 'k' => 'told_on', 'l' => 'お客様に伝えた日', 't' => 'date', 'w' => 3), array('k' => 'told_to', 'l' => '伝えた相手', 'w' => 3), array('k' => 'reply', 'l' => 'お客様の返事', 'w' => 3),
            array('g' => 'すること', 'k' => 'fix', 'l' => '直し方', 't' => 'select', 'o' => array('' => '（未定）') + kt_fix_kinds(), 'w' => 3), array('k' => 'doer', 'l' => 'だれが直すか', 't' => 'select', 'o' => array('' => '（未定）') + kt_doers(), 'w' => 3), array('k' => 'doer_name', 'l' => '直す人・会社と資格', 'w' => 3, 'help' => '照明・電気の直しでは、電気工事の資格も書きます'),
            array('k' => 'basis', 'l' => '直しが要ると考えた根拠（写真・測った値・図面）', 't' => 'textarea', 'w' => 1, 'help' => '点検をした当社が直すときは必須です。報告書に載ります'), array('k' => 'other_ok', 'l' => 'ほかの会社にも頼めることを、お客様に伝えた', 't' => 'check', 'w' => 2), array('k' => 'plan_on', 'l' => '予定の日', 't' => 'date', 'w' => 2),
            array('g' => 'したこと', 'k' => 'done_on', 'l' => '終わった日', 't' => 'date', 'w' => 2), array('k' => 'seen_by', 'l' => '直したあとに見て確かめた人', 'w' => 2),
            array('k' => 'result', 'l' => 'したこと・結果（報告に載ります）', 't' => 'textarea', 'w' => 1, 'help' => '「済み」にするには、終わった日・この欄・確かめた人が要ります'), $memo, $open,
        ),
    );
    return $S[$t];
}
/** お客様に出る欄に、約束になってしまう言葉があるか。読み直した印（open_ok）があれば通す。 */
function kt_guard(array $texts, bool $ok): string
{
    if ($ok) return '';
    foreach ($texts as $l => $t) { $w = kt_overclaim((string)$t); if ($w !== '') return '「' . $l . '」に、約束と受け取られる言葉（' . $w . '）があります。点検は見た範囲のことで、落ちないとは言い切れません。「見た範囲で、気になる所は見つかりませんでした」のように直すか、読み直した印を付けて、もう一度保存してください。'; }
    return '';
}
/** 「近い」とみる日数など（会社で決める値。法令や条例の値ではない）。戻り値 [初めの値, 下限, 上限, 見出し]。 */
function kt_soon_spec(): array { return array('permit' => array(120, 1, 365, '許可の満了が「近い」とみる日数'), 'insp' => array(45, 1, 180, '点検の期限が「近い」とみる日数'), 'look' => array(7, 0, 60, 'お店の目視を、過ぎてから待つ日数'), 'reply' => array(14, 1, 90, 'お客様の返事を「待ちすぎ」とみる日数'), 'rule' => array(365, 30, 1000, '自治体の決まりを、確かめ直す間隔（日）'), 'contract' => array(60, 1, 180, '契約の終わりが「近い」とみる日数')); }
function kt_soon(string $what): int { [$d, $lo, $hi] = kt_soon_spec()[$what]; $r = kt_set('soon_' . $what); return $r !== '' && (int)$r >= $lo && (int)$r <= $hi ? (int)$r : $d; }

/* ================= 自治体の決まり ================= */
/** 選ぶ欄。表を作っている途中（まだ rules が無いとき）は空。 */
function kt_rule_options(): array { static $busy = false; if ($busy) return array(); $busy = true; try { $o = array(); foreach (kt_all('SELECT id, name FROM rules ORDER BY name') as $r) $o[(string)$r['id']] = $r['name']; return $o; } catch (PDOException $e) { return array(); } finally { $busy = false; } }
function kt_rule(int $id): ?array { return $id ? kt_get('rules', $id) : null; }
/**
 * 有資格者の点検が要るか。[yes|no|unknown, 理由]。人が決めた値が先。なければ、自治体の表に入っている高さ・面積だけで出す。
 * 自治体の表が無い・高さや面積が入っていないときは「未確認」で、要らないとは出さない。
 */
function kt_need_pro(array $t): array
{
    if ($t['pro'] !== '') return array($t['pro'], '台帳で決めた' . ($t['pro_why'] !== '' ? '（' . $t['pro_why'] . '）' : ''));
    $r = kt_rule((int)$t['rule_id']); if (!$r) return array('unknown', '自治体の決まりが選ばれていない'); $n = $r['name']; if ($r['pro_h'] === '' && $r['pro_a'] === '') return array('unknown', $n . 'の表に、高さも面積も入っていない'); $miss = array();
    foreach (array('h' => array('pro_h', '高さ', 'm'), 'area' => array('pro_a', '表示面積', '㎡')) as $k => [$x, $l, $u]) { if ($r[$x] === '') continue; if ($t[$k] === '') $miss[] = $l; elseif ((float)$t[$k] > (float)$r[$x]) return array('yes', $n . '：' . $l . 'が ' . $r[$x] . $u . ' を超える（' . $t[$k] . $u . '）'); }
    return $miss ? array('unknown', implode('・', $miss) . 'が未入力') : array('no', $n . '：高さ・面積が範囲の外' . ($r['pro_note'] !== '' ? '（ただし書きも確かめる）' : ''));
}

/* ================= 建物・看板（見てよい範囲を、ここで必ずしぼる） ================= */
/** お店の人には自分の会社だけ。SQL に足す条件。 */
function kt_sc(string $col = 'c.id'): string { $s = kt_scope(); return $s === 0 ? '' : ($s < 0 ? ' AND 0' : ' AND ' . $col . ' = ' . $s); }
const KT_LIVE = "s.state = 'use' AND c.end_on = ''";
function kt_site_rows(string $w = '1=1'): array { return kt_all('SELECT s.*, c.name cname, c.kind ckind, c.end_on cend FROM sites s JOIN clients c ON c.id = s.client_id WHERE 1=1' . kt_sc() . ' AND (' . $w . ') ORDER BY c.kana, c.name, s.name, s.id'); }
function kt_site(int $id): ?array { return $id ? (kt_site_rows('s.id = ' . $id)[0] ?? null) : null; }
const KT_ISQL = 'SELECT i.*, s.name sname, s.rule_id, s.fire, s.every severy, s.start_on, s.state sstate, s.client_id, s.hurry_rule, c.name cname, c.end_on cend FROM items i JOIN sites s ON s.id = i.site_id JOIN clients c ON c.id = s.client_id WHERE 1=1';
/** $live=true は、いま受け持っている看板だけ。撤去した看板も、false なら必ず返る。 */
function kt_items(int $site = 0, bool $live = false, int $client = 0): array
{
    $a = kt_all(KT_ISQL . kt_sc() . ($site ? ' AND i.site_id = ' . $site : '') . ($client ? ' AND c.id = ' . $client : '') . ($live ? " AND i.state = 'use' AND " . KT_LIVE : ''));
    usort($a, fn($x, $y) => ((int)$x['site_id'] <=> (int)$y['site_id']) ?: strnatcmp((string)$x['no'], (string)$y['no'])); return $a;
}
function kt_item(int $id): ?array { return $id ? kt_one(KT_ISQL . kt_sc() . ' AND i.id = ?', array($id)) : null; }
function kt_iname(array $t): string { return 'No.' . $t['no'] . ' ' . $t['name']; }
function kt_last_insp(int $item, int $not = 0): ?array { return kt_one("SELECT * FROM insps WHERE item_id = ? AND status = ''" . ($not ? ' AND id <> ' . $not : '') . ' ORDER BY done_on DESC, id DESC LIMIT 1', array($item)); }
function kt_last_pro(int $item): ?array { return kt_one("SELECT * FROM insps WHERE item_id = ? AND status = '' AND kind IN ('pro', 'deep') ORDER BY done_on DESC, id DESC LIMIT 1", array($item)); }

/* ================= 期限 ================= */
function kt_st(string $date, int $soon): string { $d = kt_days(kt_today(), $date); return $d < 0 ? 'over' : ($d <= $soon ? 'near' : 'ok'); }
function kt_na(string $w): array { return array('st' => 'na', 'date' => '', 'last' => '', 'why' => $w); }
function kt_unk(string $w, string $last = ''): array { return array('st' => 'unknown', 'date' => '', 'last' => $last, 'why' => $w); }
/** いま受け持っていない理由。受け持っていれば ''。 */
function kt_off(array $t): string { return $t['state'] !== 'use' ? (kt_item_states()[$t['state']] ?? '') : ($t['cend'] !== '' ? '契約が終わった' : ($t['sstate'] !== 'use' ? '受け持ちは終わった' : '')); }
/**
 * 看板会社の点検の期限。契約の間隔と自治体の間隔の短いほう。st=over|near|ok|unknown|na。
 * 強風・地震のあとの点検では期限は進まない。最後の記録の「次に見る日」が早ければ、そちら。
 */
function kt_due(array $t): array
{
    if (($o = kt_off($t)) !== '') return kt_na($o); $id = (int)$t['id']; $r = kt_rule((int)$t['rule_id']); $c = kt_every()[$t['severy']] ?? null; $g = $r ? (kt_every()[$r['every']] ?? null) : null; $e = $c && $g ? ($g[1] < $c[1] ? $g : $c) : ($c ?? $g);
    $last = (string)(kt_one("SELECT MAX(done_on) d FROM insps WHERE item_id = ? AND status = '' AND kind <> 'rinji'", array($id))['d'] ?? ''); $a = $last !== '' ? ($e ? kt_add_months($last, $e[1]) : '') : (string)$t['start_on'];
    $why = $e ? $e[0] . '（' . ($e === $c ? '契約' : $r['name'] . 'の決まり') . '）・' . ($last !== '' ? '前の点検 ' . $last : '最初の点検') : ''; $n = kt_last_insp($id); $b = (string)($n['next_on'] ?? ''); $any = (string)($n['done_on'] ?? '');
    if ($b !== '' && ($a === '' || $b < $a)) { $a = $b; $why = $any . ' の点検で決めた日（' . (kt_judges()[$n['judge']][0] ?? '') . '）'; }
    return $a === '' ? kt_unk($e ? '前の点検も、最初の期限も入っていない' : '点検の間隔が決まっていない', $any) : array('st' => kt_st($a, kt_soon('insp')), 'date' => $a, 'last' => $any, 'why' => $why);
}
/** 有資格者の点検の期限。要るかどうかが未確認なら、期限も未確認。 */
function kt_pro_due(array $t): array
{
    if (($o = kt_off($t)) !== '') return kt_na($o); [$n, $w] = kt_need_pro($t); $l = kt_last_pro((int)$t['id']); $last = (string)($l['done_on'] ?? ''); if ($n === 'no') return kt_na('要らない（' . $w . '）'); if ($n === 'unknown') return kt_unk('要るか未確認：' . $w, $last);
    $r = kt_rule((int)$t['rule_id']); $e = $r ? (kt_every()[$r['pro_m']] ?? null) : null; if (!$e) return kt_unk('要る。間隔が自治体の表に入っていない', $last); if ($last === '') return kt_unk('要る（' . $w . '）。前の有資格者の点検の記録が無い');
    $a = kt_add_months($last, $e[1]); return array('st' => kt_st($a, kt_soon('insp')), 'date' => $a, 'last' => $last, 'why' => $e[0] . '（' . $r['name'] . '）・前 ' . $last . '。' . $w);
}
/** 許可の期限。更新の申請の締め切りが表にあれば、そちらを期限にする。 */
function kt_permit_due(array $p): array
{
    if (in_array($p['state'], array('renewed', 'ended'), true)) return kt_na(kt_permit_states()[$p['state']]); if (($o = kt_off(array('state' => $p['istate']) + $p)) !== '') return kt_na($o);
    if ($p['kind'] === 'kakunin') return kt_na('期限のない記録'); if ($p['to_on'] === '') return kt_unk('満了の日が未入力（許可書で確かめる）'); if ($p['state'] === 'applied') return array('st' => $p['to_on'] < kt_today() ? 'over' : 'near', 'date' => $p['to_on'], 'last' => '', 'why' => '満了の日。更新を申請した ' . $p['applied_on'] . '・許可書を待っている');
    $r = $p['kind'] === 'koukoku' ? kt_rule((int)$p['rule_id']) : null; $d = $r && $r['apply_d'] !== '' ? kt_add_days($p['to_on'], -(int)round((float)$r['apply_d'])) : ''; $a = $d ?: $p['to_on'];
    return array('st' => kt_st($a, kt_soon('permit')), 'date' => $a, 'last' => '', 'why' => $d !== '' ? '更新の申請の締め切り（満了 ' . $p['to_on'] . ' の ' . $r['apply_d'] . '日前・' . $r['name'] . '）' : '満了の日。申請の締め切りは窓口で確かめる');
}
function kt_permits(string $w = '1=1', int $client = 0): array { return kt_all('SELECT p.*, i.no ino, i.name iname, i.state istate, i.site_id, i.kind ikind, s.name sname, s.state sstate, s.rule_id, s.client_id, c.name cname, c.end_on cend FROM permits p JOIN items i ON i.id = p.item_id JOIN sites s ON s.id = i.site_id JOIN clients c ON c.id = s.client_id WHERE ' . $w . kt_sc() . ($client ? ' AND c.id = ' . $client : '') . " ORDER BY CASE p.state WHEN 'live' THEN 0 WHEN 'applied' THEN 0 ELSE 1 END, p.to_on DESC, p.id DESC"); }
function kt_live_permit(int $item, string $kind): ?array { return kt_permits("p.item_id = $item AND p.kind = '" . $kind . "' AND p.state IN ('live', 'applied')")[0] ?? null; }
function kt_permit_rows(int $client = 0): array { $o = array(); $ord = array('over' => 0, 'near' => 1, 'unknown' => 2, 'ok' => 3); foreach (kt_permits("p.state IN ('live', 'applied') AND p.kind <> 'kakunin' AND i.state = 'use' AND " . KT_LIVE, $client) as $p) { $d = kt_permit_due($p); $o[] = array($ord[$d['st']] ?? 9, $d['date'], $p, $d); } usort($o, fn($a, $b) => array($a[0], $a[1]) <=> array($b[0], $b[1])); return $o; }
/** 許可について、台帳で足りないこと。[文, 種類] */
function kt_permit_gaps(array $t): array
{
    if (kt_off($t) !== '') return array(); $o = array(); $id = (int)$t['id'];
    if ($t['permit'] === '') $o[] = '屋外広告物の許可が要るか、まだ確かめていません'; elseif ($t['permit'] === 'yes' && !kt_live_permit($id, 'koukoku')) $o[] = '許可が要る看板なのに、いまの許可の記録がありません';
    if ($t['road'] === 'yes' && !kt_live_permit($id, 'senyou')) $o[] = '道路の上に出ているのに、道路の占用の許可の記録がありません'; if ($t['h'] !== '' && (float)$t['h'] > 4 && $t['kakunin'] === '') $o[] = '高さが4mを超えています。工作物の確認の書類があるかを確かめてください（当たるかは建築の窓口へ）'; return $o;
}
/** 許可の更新の前にそろえるもの。[見出し, そろったか（true|false|null=決まりが未入力）, 説明] */
function kt_renew_list(array $p): array
{
    $t = kt_item((int)$p['item_id']); $r = kt_rule((int)$p['rule_id']); [$np, $nw] = kt_need_pro($t); $v = $np === 'no' ? kt_last_insp((int)$t['id']) : kt_last_pro((int)$t['id']); $o = array(); $dl = kt_permit_due($p)['date'] ?: $p['to_on']; $from = $r && $r['before_m'] !== '' && $dl !== '' ? kt_add_months($dl, -(int)round((float)$r['before_m'])) : '';
    if (!$v) $o[] = array($np === 'no' ? '点検の記録' : '有資格者の点検の記録', false, $np === 'unknown' ? '要るか未確認：' . $nw : 'まだありません'); elseif ($from === '') $o[] = array('点検の記録', null, $v['done_on'] . ' の点検。何か月以内の点検が使えるかは、自治体の表に入っていません'); else { $lim = kt_add_months(kt_today() < $dl ? kt_today() : $dl, -(int)round((float)$r['before_m'])); $o[] = array('点検の記録', $v['done_on'] >= $lim, $v['done_on'] . ' の点検。申請の前 ' . $r['before_m'] . ' か月以内のものが要ります' . ($v['done_on'] >= $lim ? '（' . kt_add_months($v['done_on'], (int)round((float)$r['before_m'])) . ' までに申請する）' : '（締め切りに合わせるなら ' . $from . ' から後に点検する）')); }
    if ($v) { $bk = kt_result($v)['blank']; $o[] = array('全部の項目を見たか', !$bk, $bk ? '未確認の項目が ' . count($bk) . ' あります' : '未確認の項目はありません'); $tg = array(); foreach (kt_files('insp', (int)$v['id']) as $f) $tg[$f['tag']] = 1; $m = array_filter(array(isset($tg['zen']) ? '' : '全景', isset($tg['men']) ? '' : '表示面')); $o[] = array('全景と表示面の写真', !$m, $m ? implode('・', $m) . 'の写真が、この点検にありません' : '付いています'); }
    $f = array_filter(kt_finds(0, (int)$t['id']), fn($x) => $x['state'] !== 'watch'); $o[] = array('直しが終わったか', !$f, $f ? '済んでいない異常が ' . count($f) . ' 件あります' : '済んでいない異常はありません'); return $o;
}
/** お店の目視の期限（建物ごと）。間隔はお客様と決めた値。 */
function kt_look_due(array $s): array
{
    if ($s['state'] !== 'use' || $s['cend'] !== '') return kt_na('受け持ちは終わった'); $e = kt_look_every()[$s['look_every']] ?? null; $last = (string)(kt_one('SELECT MAX(done_on) d FROM looks WHERE site_id = ?', array((int)$s['id']))['d'] ?? ''); if (!$e || $last === '') return kt_unk($e ? '目視の記録がまだ無い' : '間隔を決めていない', $last);
    $a = kt_add_days($last, $e[1]); $n = kt_days(kt_today(), $a); return array('st' => $n < -kt_soon('look') ? 'over' : ($n <= 0 ? 'near' : 'ok'), 'date' => $a, 'last' => $last, 'why' => $e[0] . '・前の記録 ' . $last);
}
function kt_due_rows(int $client = 0): array
{
    $o = array(); $ord = array('over' => 0, 'near' => 1, 'unknown' => 2, 'ok' => 3, 'na' => 9);
    foreach (kt_items(0, true, $client) as $t) { $d = kt_due($t); $q = kt_pro_due($t); $k = min($ord[$d['st']], $ord[$q['st']]); $dt = array_filter(array($d['date'], $q['date'])); $o[] = array($k, $dt ? min($dt) : '', $t, $d, $q); }
    usort($o, fn($a, $b) => array($a[0], $a[1], $a[2]['sname']) <=> array($b[0], $b[1], $b[2]['sname']) ?: strnatcmp($a[2]['no'], $b[2]['no'])); return $o;
}

/* ================= お店の目視 ================= */
/** 送られた印を読む。知らない看板・項目・値は捨てる。戻り値 [印, エラー]。 */
function kt_read_marks(int $site, $in): array
{
    $o = array(); $err = ''; $ps = kt_look_points();
    foreach (kt_items($site) as $t) {
        $id = (int)$t['id']; $x = is_array($in) && is_array($in[$id] ?? null) ? $in[$id] : array(); $m = $x['m'] ?? ''; if (!in_array($m, array('ok', 'bad'), true)) continue;
        $s = is_string($x['t'] ?? null) ? mb_substr(trim(mb_scrub($x['t'], 'UTF-8')), 0, 600) : ''; $p = array_values(array_intersect(array_keys($ps), is_array($x['p'] ?? null) ? $x['p'] : array()));
        if ($m === 'bad' && $s === '' && !$p && $err === '') $err = kt_iname($t) . '：「気になる」のときは、見た所を選ぶか、ようすを書いてください。'; $o[$id] = array('m' => $m) + ($m === 'bad' ? array('p' => $p, 't' => $s) : array());
    }
    return array($o, $err !== '' ? $err : ($o ? '' : '印が1つもありません。見た看板に印を付けてください。'));
}
function kt_mark_text(array $m): string { if (($m['m'] ?? '') === 'ok') return '変わりなし'; if (($m['m'] ?? '') !== 'bad') return '見ていない'; $p = array(); foreach ($m['p'] ?? array() as $k) if (isset(kt_look_points()[$k])) $p[] = kt_look_points()[$k][0]; return trim('気になる：' . implode('・', $p) . (($m['t'] ?? '') !== '' ? ' ' . $m['t'] : '')); }
function kt_look_rows(string $w = '1=1', array $a = array(), int $lim = 0): array { return kt_all('SELECT d.*, s.name sname, s.client_id, c.name cname FROM looks d JOIN sites s ON s.id = d.site_id JOIN clients c ON c.id = s.client_id WHERE ' . $w . kt_sc() . ' ORDER BY d.done_on DESC, d.id DESC' . ($lim ? ' LIMIT ' . $lim : ''), $a); }
/** 「気になる」から、異常の行を作る。同じ看板の同じ所がまだ済んでいなければ、増やさない。戻り値は知らせの言葉。 */
function kt_sync_look(int $did): string
{
    $d = kt_get('looks', $did); $new = $dup = $keep = 0; $src = 'look:' . $did; $marks = kt_json($d['marks']);
    foreach (kt_all('SELECT * FROM finds WHERE src = ?', array($src)) as $f) if (($marks[(int)$f['item_id']]['m'] ?? '') !== 'bad') { if (kt_find_touched($f)) $keep++; else kt_delete_find((int)$f['id']); }
    foreach ($marks as $iid => $m) {
        if ($m['m'] !== 'bad') continue; $iid = (int)$iid; $what = trim(mb_substr(kt_mark_text($m), mb_strlen('気になる：'))); $pt = array_map(fn($k) => 'l_' . $k, $m['p']); $mine = kt_one('SELECT * FROM finds WHERE src = ? AND item_id = ?', array($src, $iid));
        if ($mine) { if (!kt_find_touched($mine)) kt_update('finds', (int)$mine['id'], array('what' => $what, 'points' => json_encode($pt), 'found_on' => $d['done_on'])); continue; }
        $same = false; foreach (kt_all("SELECT points FROM finds WHERE item_id = ? AND status = '' AND state NOT IN ('done', 'no')", array($iid)) as $o) if ($pt && !array_diff($pt, kt_json($o['points']))) $same = true; if ($same) { $dup++; continue; }
        kt_insert('finds', array('site_id' => (int)$d['site_id'], 'item_id' => $iid, 'src' => $src, 'points' => json_encode($pt), 'person' => $d['person'], 'found_on' => $d['done_on'], 'source' => 'look', 'state' => 'plan', 'what' => $what)); $new++;
    }
    return ($new ? '看板会社に伝わりました（異常 ' . $new . ' 件）。' : '') . ($dup ? '同じ所の異常がまだ済んでいないので、増やしていないものが ' . $dup . ' 件あります。' : '') . ($keep ? 'やりとりの記録がある異常は、印を変えても残しています（' . $keep . ' 件）。' : '');
}

/* ================= 看板会社の点検 ================= */
/** 点検の中身を数える。押していない項目は「未確認」で、良好に数えない。 */
function kt_result(array $v): array
{
    $ck = kt_json((string)$v['checks']); $o = array('fix' => array(), 'watch' => array(), 'ok' => array(), 'nosee' => array(), 'na' => array(), 'blank' => array()); foreach (kt_points() as $k => $x) { $m = (string)($ck[$k] ?? ''); $o[isset($o[$m]) ? $m : 'blank'][$k] = $x['t']; }
    $o['found'] = $o['fix'] + $o['watch']; $r = array_filter(array($o['nosee'] ? '見られない ' . count($o['nosee']) : '', $o['blank'] ? '未確認 ' . count($o['blank']) : '')); $tail = $r ? '（' . implode('・', $r) . '）' : '';
    $o['text'] = $o['found'] ? implode('・', array_filter(array($o['fix'] ? '直しが要る ' . count($o['fix']) : '', $o['watch'] ? '経過を見る ' . count($o['watch']) : ''))) . $tail : ($o['ok'] ? '見た ' . count($o['ok']) . ' 項目は良好' . $tail : '未確認' . $tail); return $o;
}
function kt_read_checks($ck, $nt): array
{
    $c = array(); $n = array(); foreach (kt_points() as $k => $x) { $m = is_array($ck) ? ($ck[$k] ?? '') : ''; if (is_string($m) && $m !== '' && isset(kt_marks()[$m])) $c[$k] = $m; $t = is_array($nt) ? ($nt[$k] ?? '') : ''; if (is_string($t) && trim($t) !== '') $n[$k] = mb_substr(trim(mb_scrub($t, 'UTF-8')), 0, 600); }
    return array('checks' => (string)json_encode((object)$c), 'notes' => (string)json_encode((object)$n, JSON_UNESCAPED_UNICODE));
}
/** 点検の記録の確かめ。戻り値はエラーの言葉。 */
function kt_check_insp(array $v, array $t): string
{
    if ($v['done_on'] > kt_today()) return '点検した日が、今日より後になっています。'; if ($t['removed_on'] !== '' && $v['done_on'] > $t['removed_on']) return 'この看板は ' . $t['removed_on'] . ' に無くなっています。点検した日を確かめてください。';
    $r = kt_result($v); $nt = kt_json($v['notes']); if (!$r['ok'] && !$r['found'] && !$r['nosee']) return '点検の項目が1つも選ばれていません。見た項目を選んでください。';
    foreach ($r['found'] as $k => $l) if (($nt[$k] ?? '') === '') return '「' . $l . '」が「' . kt_marks()[isset($r['fix'][$k]) ? 'fix' : 'watch'][0] . '」になっています。どこが・どのくらいかを書いてください。';
    if (in_array($v['kind'], array('pro', 'deep'), true) && trim($v['qual']) === '') return '「' . kt_insp_kinds()[$v['kind']][0] . '」では、点検した人の資格の名前と番号を書いてください。どの資格がよいかは、自治体の決まりで確かめます。';
    if ($v['kind'] === 'pro' && $v['way'] === 'ground') return '有資格者の点検は、近づいて見る・触る・たたく点検です。地上から見ただけのときは、種類を「目で見る点検」にしてください。';
    if ($v['next_on'] !== '' && $v['next_on'] <= $v['done_on']) return '「次に見る日」は、点検した日より後の日付で入れてください。'; if ($v['judge'] === 'watch' && $v['next_on'] === '') return '「経過を見る」のときは、次に見る日を入れてください。';
    if ($v['judge'] === 'keep' && $r['found'] && trim($v['why']) === '') return '気になる項目があるのに「いまのまま使う」になっています。理由を「見立ての理由」に書いてください。'; if ($v['judge'] === 'watch' && $r['fix'] && trim($v['why']) === '') return '「直しが要る」項目があるのに「経過を見る」になっています。理由を書いてください。';
    if (in_array($v['judge'], array('fix', 'hurry'), true) && !$r['found'] && trim($v['why']) === '') return '見立てのもとになった項目を選ぶか、理由を書いてください。';
    $x = array('看板のようす' => $v['findings'], '見立ての理由' => $v['why']); foreach ($nt as $k => $s) $x[kt_points()[$k]['t']] = $s; return kt_guard($x, (bool)(int)$v['open_ok']);
}
/** 見立てから、異常の行を作る。まだ済んでいない行があれば増やさない。 */
function kt_sync_insp(int $vid): string
{
    $v = kt_get('insps', $vid); if (!$v || $v['status'] !== '') return ''; $iid = (int)$v['item_id']; $t = kt_item($iid); $src = 'insp:' . $vid; $msg = ''; $r = kt_result($v); $nt = kt_json($v['notes']); $need = in_array($v['judge'], array('fix', 'deep', 'hurry'), true); $use = $r['fix'] ?: $r['found'];
    $l = array(); foreach ($use as $k => $x) $l[] = $x . '：' . ($nt[$k] ?? ''); $what = $l ? implode('、', $l) : ($v['why'] !== '' ? $v['why'] : kt_judges()[$v['judge']][0]); $mine = kt_one('SELECT * FROM finds WHERE src = ?', array($src)); $hu = $v['judge'] === 'hurry' ? 1 : 0;
    $val = array('what' => $what, 'points' => json_encode(array_keys($use)), 'fix' => $v['judge'] === 'deep' ? 'chousa' : '', 'found_on' => $v['done_on'], 'open_ok' => (int)$v['open_ok'], 'hurry' => $hu);
    if ($mine && !$need) { if (kt_find_touched($mine)) $msg .= '前の見立てで作った異常の行は、やりとりの記録があるので残しています。'; else kt_delete_find((int)$mine['id']); }
    elseif ($mine) { if (!kt_find_touched($mine)) kt_update('finds', (int)$mine['id'], $val); elseif ($hu && !(int)$mine['hurry']) kt_update('finds', (int)$mine['id'], array('hurry' => 1)); }
    elseif ($need) {
        $same = null; foreach (kt_all("SELECT * FROM finds WHERE item_id = ? AND status = '' AND state NOT IN ('done', 'no')", array($iid)) as $o) if ($use && !array_diff(array_keys($use), kt_json($o['points']))) $same = $o;
        if ($same) { $msg .= '同じ所の異常がまだ済んでいないので、「異常と直し」は増やしていません。'; if ($hu && !(int)$same['hurry']) { kt_update('finds', (int)$same['id'], array('hurry' => 1, 'safe_on' => '', 'safe' => '')); $msg .= 'その行に「落ちる・倒れるおそれ」の印を付けました。'; } }
        else { kt_insert('finds', $val + array('site_id' => (int)$t['site_id'], 'item_id' => $iid, 'src' => $src, 'person' => $v['person'], 'source' => 'insp', 'state' => 'plan')); $msg .= '「異常と直し」に1件を足しました。'; }
    }
    return $msg . ($hu ? 'すぐにお客様へ伝え、下を空けてください。した手当てを「異常と直し」に書きます。' : '');
}

/* ================= 異常と直し ================= */
function kt_find_touched(array $w): bool { if ($w['state'] !== 'plan') return true; foreach (array('told_on', 'told_to', 'reply', 'plan_on', 'done_on', 'doer', 'doer_name', 'basis', 'result', 'memo', 'seen_by', 'safe_on', 'safe') as $k) if ((string)$w[$k] !== '') return true; return kt_files('find', (int)$w['id']) !== array(); }
function kt_find_open(array $w): bool { return !in_array($w['state'], array('done', 'no'), true); }
/** 落ちるおそれがあると見て、まだ手当てが入っていない。 */
function kt_find_red(array $w): bool { return (int)$w['hurry'] === 1 && $w['safe_on'] === '' && kt_find_open($w); }
function kt_delete_find(int $id): void { kt_delete_files('find', $id); kt_exec('DELETE FROM finds WHERE id = ?', array($id)); }
/** 異常の一覧。撤去した看板のものも必ず入る。 */
function kt_finds(int $site = 0, int $item = 0, bool $open = true, int $client = 0, bool $draft = false): array
{
    return kt_all('SELECT f.*, i.no, i.name iname, i.place, i.own, i.state istate, s.name sname, s.client_id, c.name cname, c.end_on cend FROM finds f JOIN sites s ON s.id = f.site_id JOIN clients c ON c.id = s.client_id LEFT JOIN items i ON i.id = f.item_id WHERE f.status = ' . ($draft ? "'draft'" : "''") . kt_sc() . ($site ? ' AND f.site_id = ' . $site : '') . ($item ? ' AND f.item_id = ' . $item : '') . ($client ? ' AND c.id = ' . $client : '') . ($open ? " AND f.state NOT IN ('done', 'no')" : '')
        . " ORDER BY CASE WHEN f.state IN ('done', 'no') THEN 1 ELSE 0 END, f.hurry DESC, f.found_on DESC, f.id DESC");
}
function kt_find(int $id): ?array { $f = $id ? kt_get('finds', $id) : null; return $f && kt_site((int)$f['site_id']) ? $f : null; }
function kt_fname(array $f): string { return $f['item_id'] ? 'No.' . $f['no'] . ' ' . $f['iname'] : '建物の全体'; }
function kt_check_find(array $v): string
{
    foreach (array('found_on' => '見つけた日', 'told_on' => 'お客様に伝えた日', 'done_on' => '終わった日', 'safe_on' => '手当てをした日') as $k => $l) { if ($v[$k] !== '' && $v[$k] > kt_today()) return $l . 'が、今日より後になっています（これからの予定は「予定の日」へ）。'; if ($v[$k] !== '' && $v[$k] < $v['found_on']) return $l . 'が、見つけた日より前になっています。'; }
    if (($v['safe_on'] !== '') !== (trim($v['safe']) !== '')) return 'すぐの手当ては、日付と中身の両方を入れてください。'; if ((int)$v['hurry'] && in_array($v['state'], array('watch', 'no'), true) && $v['safe_on'] === '') return '落ちる・倒れるおそれがあると見た異常です。手当て（下を空ける・外すなど）を入れてから、進み具合を変えてください。';
    if ($v['state'] === 'told' && $v['told_on'] === '') return '「お客様の返事待ち」にするときは、お客様に伝えた日を入れてください。'; if ($v['state'] === 'ok' && (trim($v['reply']) === '' || $v['doer'] === '')) return '「直すと決まった」にするときは、お客様の返事と、だれが直すかを入れてください。';
    if ($v['doer'] === 'own' && in_array($v['state'], array('ok', 'done'), true) && (trim($v['basis']) === '' || !(int)$v['other_ok'])) return '点検をした当社が直すときは、直しが要ると考えた根拠を書き、「ほかの会社にも頼めることを、お客様に伝えた」に印を付けてください（点検と直しの利益が重なるため、報告書に載せます）。';
    if ($v['state'] === 'done' && ($v['done_on'] === '' || trim($v['result']) === '' || trim($v['seen_by']) === '')) return '「済み」にするには、終わった日・したこと・直したあとに見て確かめた人の3つを入れてください。'; if ($v['state'] === 'done' && $v['fix'] === 'denki' && trim($v['doer_name']) === '') return '照明・電気の直しを「済み」にするには、直した人と電気工事の資格を書いてください（電気工事は、資格のある人が行います）。';
    if ($v['state'] !== 'done' && $v['done_on'] !== '') return '終わった日が入っています。進み具合を「済み」にしてください。'; if ($v['state'] === 'no' && trim($v['reply']) === '' && trim($v['result']) === '') return '「直さない」にするときは、お客様の返事か、理由を書いてください。';
    return kt_guard(array('異常のようす' => $v['what'], '根拠' => $v['basis'], 'したこと・結果' => $v['result'], '手当て' => $v['safe']), (bool)(int)$v['open_ok']);
}
function kt_check_permit(array $v): string
{
    if ($v['from_on'] !== '' && $v['to_on'] !== '' && $v['to_on'] < $v['from_on']) return '満了の日が、始まりより前になっています。'; if ($v['applied_on'] !== '' && $v['applied_on'] > kt_today()) return '更新を申請した日が、今日より後になっています。'; if ($v['state'] === 'applied' && $v['applied_on'] === '') return '「更新を申請した」にするときは、申請した日を入れてください。'; return '';
}

/* ================= 報告書・集計 ================= */
/** 期間の報告の中身。看板ごとに、期間の中のいちばん新しい点検と、期間に済んだ直し、いま残っている異常。期間の途中で撤去した看板も入る。 */
function kt_report_data(int $site, string $from, string $to): array
{
    $o = array('items' => array(), 'seen' => 0, 'own' => 0, 'judge' => array_fill_keys(array_keys(kt_judges()), 0), 'blank' => 0, 'looks' => 0, 'bad' => 0, 'report' => kt_one('SELECT * FROM reports WHERE site_id = ? AND d_from = ? AND d_to = ?', array($site, $from, $to))); $ds = kt_look_rows('d.site_id = ? AND d.done_on BETWEEN ? AND ?', array($site, $from, $to)); $o['looks'] = count($ds);
    $marks = array(); foreach ($ds as $d) foreach (kt_json($d['marks']) as $k => $m) $marks[(int)$k][] = $m['m']; $all = kt_finds($site, 0, false); $in = fn(string $d) => $d !== '' && $d >= $from && $d <= $to; $hit = fn($f) => $in($f['found_on']) || $in($f['done_on']) || (kt_find_open($f) && $f['found_on'] <= $to); $o['place'] = array_values(array_filter($all, fn($f) => !$f['item_id'] && $hit($f)));
    foreach (kt_items($site) as $t) {
        $id = (int)$t['id']; $vs = kt_all("SELECT * FROM insps WHERE item_id = ? AND status = '' AND done_on BETWEEN ? AND ? ORDER BY done_on DESC, id DESC", array($id, $from, $to)); $fs = array_values(array_filter($all, fn($f) => (int)$f['item_id'] === $id && $hit($f))); $mk = $marks[$id] ?? array(); if ($t['state'] !== 'use' && !$vs && !$fs && !$mk && !$in($t['removed_on'])) continue;
        $v = $vs[0] ?? null; $r = $v ? kt_result($v) : null; if ($v) { $o['seen']++; if ($t['own'] === 'own') $o['own']++; $o['judge'][$v['judge']]++; $o['blank'] += count($r['blank']) + count($r['nosee']); } $bad = count(array_keys($mk, 'bad', true)); $o['bad'] += $bad;
        $o['items'][] = array('t' => $t, 'v' => $v, 'r' => $r, 'n' => count($vs), 'finds' => $fs, 'permit' => kt_live_permit($id, 'koukoku'), 'look_n' => count($mk), 'look_bad' => $bad, 'prev' => $v ? kt_one("SELECT * FROM insps WHERE item_id = ? AND status = '' AND (done_on < ? OR (done_on = ? AND id < ?)) ORDER BY done_on DESC, id DESC LIMIT 1", array($id, $v['done_on'], $v['done_on'], (int)$v['id'])) : null);
    }
    return $o;
}
function kt_report_save(int $site, string $from, string $to, array $v): void { $r = kt_one('SELECT id FROM reports WHERE site_id = ? AND d_from = ? AND d_to = ?', array($site, $from, $to)); $r ? kt_update('reports', (int)$r['id'], $v) : kt_insert('reports', array('site_id' => $site, 'd_from' => $from, 'd_to' => $to) + $v); }
/** 報告の期間。初めは、いちばん新しい点検の月の1日から末日まで。 */
function kt_report_range(int $site): array
{
    $f = kt_date(kt_get_s('from')); $t = kt_date(kt_get_s('to')); if ($f !== '' && $t !== '' && $f <= $t) return array($f, $t);
    $m = (string)(kt_one("SELECT MAX(v.done_on) d FROM insps v JOIN items i ON i.id = v.item_id WHERE i.site_id = ? AND v.status = ''", array($site))['d'] ?? '') ?: kt_today(); return array(substr($m, 0, 7) . '-01', kt_month_end($m));
}
/** 1年（1月〜12月）の集計。台帳から外した（撤去した・移した）看板の記録も、その年の分に必ず入る。 */
function kt_stats(int $y, int $client = 0): array
{
    $a = $y . '-01-01'; $b = $y . '-12-31'; $w = ($client ? ' AND c.id = ' . $client : '') . kt_sc(); $J = ' JOIN sites s ON s.id = i.site_id JOIN clients c ON c.id = s.client_id'; $in = fn($d) => $d >= $a && $d <= $b; $o = array('from' => $a, 'to' => $b);
    $o['items'] = kt_count("SELECT COUNT(*) FROM items i$J WHERE i.state = 'use'$w"); $o['gone'] = kt_count("SELECT COUNT(*) FROM items i$J WHERE i.state <> 'use' AND i.removed_on BETWEEN ? AND ?$w", array($a, $b)); $o['looks'] = count(kt_look_rows('d.done_on BETWEEN ? AND ?' . ($client ? ' AND c.id = ' . $client : ''), array($a, $b)));
    $vs = kt_all("SELECT v.*, i.kind ikind FROM insps v JOIN items i ON i.id = v.item_id$J WHERE v.status = '' AND v.done_on BETWEEN ? AND ?$w", array($a, $b)); $o['insps'] = count($vs); $o['seen'] = count(array_unique(array_column($vs, 'item_id'))); $o['ikind'] = array_fill_keys(array_keys(kt_insp_kinds()), 0); $o['judge'] = array_fill_keys(array_keys(kt_judges()), 0); $o['points'] = array_fill_keys(array_keys(kt_points()), 0); foreach ($vs as $v) { $o['ikind'][$v['kind']]++; $o['judge'][$v['judge']]++; foreach (kt_result($v)['found'] as $k => $_) $o['points'][$k]++; }
    $all = kt_finds(0, 0, false, $client); $new = array_filter($all, fn($f) => $in($f['found_on'])); $done = array_filter($all, fn($f) => $f['state'] === 'done' && $in($f['done_on'])); $o['finds'] = count($new); $o['done'] = count($done); $o['hurry'] = count(array_filter($new, fn($f) => (int)$f['hurry'])); $o['doer'] = array_fill_keys(array_keys(kt_doers()), 0); foreach ($done as $f) if (isset($o['doer'][$f['doer']])) $o['doer'][$f['doer']]++;
    $o['renew'] = kt_count("SELECT COUNT(*) FROM permits p JOIN items i ON i.id = p.item_id$J WHERE p.from_on BETWEEN ? AND ?$w", array($a, $b));
    $o['kind'] = array(); foreach (kt_all("SELECT i.kind, COUNT(*) n, SUM(CASE WHEN i.state = 'use' THEN 1 ELSE 0 END) u FROM items i$J WHERE 1=1$w GROUP BY i.kind ORDER BY n DESC") as $k) $o['kind'][$k['kind']] = array((int)$k['n'], (int)$k['u'], 0); foreach ($new as $f) if ($f['item_id'] && ($k = kt_get('items', (int)$f['item_id']))) $o['kind'][$k['kind']][2]++; return $o;
}

/* ================= CSV ================= */
function kt_csv_names(): array { return array('items' => '看板の台帳', 'permits' => '許可の記録', 'insps' => '点検の記録', 'finds' => '異常と直し', 'looks' => 'お店の目視', 'due' => '点検の期限', 'clients' => 'お客様', 'rules' => '自治体の決まり', 'template' => '看板の取り込みの見本'); }
function kt_import_cols(): array { return array('cname' => 'お客様', 'sname' => '建物・店', 'no' => '看板の番号', 'name' => '名前', 'kind' => '種類', 'place' => '付いている場所', 'size' => '大きさ', 'h' => '高さ（m）', 'area' => '表示面積（㎡）', 'light' => '照明', 'fix' => '取り付け方', 'wall' => '付いている所の材料', 'own' => 'どこが作ったか', 'builder' => '作った・付けた会社', 'set_ym' => '付けた年月', 'permit' => '許可が要るか', 'road' => '道路の上に出ているか', 'permit_no' => '許可の番号', 'permit_from' => '許可の始まり', 'permit_to' => '満了の日'); }
/** CSV の中身。社内のメモは読まない。撤去した看板・終わった契約の記録も、消すまでは必ず出る。$client でそのお客様の分だけにする。 */
function kt_csv_rows(string $t, callable $put, int $client = 0): void
{
    $nx = fn($a, $k) => $a[$k] ?? '未確認'; $st = fn($x) => array('over' => '過ぎた', 'near' => '近い', 'ok' => 'まだ先', 'unknown' => '未確認', 'na' => '対象外')[$x] ?? ''; $cw = $client ? ' AND c.id = ' . $client : ''; $dt = fn(array $d) => $d['date'] !== '' ? $d['date'] : ($d['st'] === 'na' ? '対象外' : '未確認');
    if ($t === 'template') { $put(array_values(kt_import_cols())); $put(array('見本食堂', '見本食堂 本店', '1', '正面の袖看板', '袖看板（突き出し）', '南側の壁 2〜3階', '幅0.9m × 高さ3.6m', '7.2', '6.48', '中から照らす（LED）', 'アンカーボルトで壁・床へ', '鉄筋コンクリート', '当社が作った・付けた', '株式会社サンプル看板', '2016-04', 'はい', 'はい', '見本第000号', '2025-04-01', '2027-03-31')); }
    elseif ($t === 'clients') { $put(array('お客様', 'ふりがな', '種類', '窓口', '電話番号', 'メール', '住所', '契約の始まり', '契約の終わり', '受け持ちを終えた日', 'いまある看板の数')); foreach (kt_all('SELECT * FROM clients c WHERE 1=1' . $cw . kt_sc() . ' ORDER BY kana, name') as $c) $put(array($c['name'], $c['kana'], $nx(kt_client_kinds(), $c['kind']), $c['person'], $c['tel'], $c['email'], $c['address'], $c['contract_from'], $c['contract_to'], $c['end_on'], kt_count("SELECT COUNT(*) FROM items i JOIN sites s ON s.id = i.site_id WHERE s.client_id = ? AND i.state = 'use'", array((int)$c['id'])))); }
    elseif ($t === 'rules') { $sp = kt_spec('rule'); $put(array_column($sp, 'l')); foreach (kt_all('SELECT * FROM rules ORDER BY name') as $r) $put(array_map(fn($f) => isset($f['o']) ? ($r[$f['k']] !== '' ? $f['o'][$r[$f['k']]] : '') : $r[$f['k']], $sp)); }
    elseif ($t === 'items') {
        $put(array_merge(array_values(kt_import_cols()), array('看板の状態', '撤去した・移した日', 'その理由', '自治体', '有資格者の点検が要るか', '工作物の確認', '最後の点検', '最後の見立て', '次の点検', '次の有資格者の点検')));
        foreach (kt_items(0, false, $client) as $x) { $v = kt_last_insp((int)$x['id']); $p = kt_live_permit((int)$x['id'], 'koukoku'); $put(array($x['cname'], $x['sname'], $x['no'], $x['name'], kt_kinds()[$x['kind']] ?? '', $x['place'], $x['size'], $x['h'], $x['area'], kt_lights()[$x['light']] ?? '', kt_fixes()[$x['fix']] ?? '', kt_walls()[$x['wall']] ?? '', kt_owns()[$x['own']] ?? '', $x['builder'], $x['set_ym'], kt_yn()[$x['permit']] ?? '', kt_yn()[$x['road']] ?? '', $p['no'] ?? '', $p['from_on'] ?? '', $p['to_on'] ?? '', kt_item_states()[$x['state']], $x['removed_on'], $x['why'], kt_rule((int)$x['rule_id'])['name'] ?? '未確認', array('yes' => '要る', 'no' => '要らない', 'unknown' => '未確認')[kt_need_pro($x)[0]], $nx(kt_kakunin(), $x['kakunin']), $v['done_on'] ?? '', $v ? kt_judges()[$v['judge']][0] : 'まだ点検していない', $dt(kt_due($x)), $dt(kt_pro_due($x)))); }
    } elseif ($t === 'permits') { $put(array('お客様', '建物・店', '看板の番号', '名前', '看板の状態', '許可の種類', '許可の番号', '許可の始まり', '満了の日', 'いま', '更新を申請した日', '許可を受けた人', '管理者', '許可をした所', '期限', '期限の理由')); foreach (kt_permits('1=1', $client) as $p) { $d = kt_permit_due($p); $put(array($p['cname'], $p['sname'], $p['ino'], $p['iname'], kt_item_states()[$p['istate']], kt_permit_kinds()[$p['kind']], $p['no'], $p['from_on'], $p['to_on'], kt_permit_states()[$p['state']], $p['applied_on'], $p['holder'], $p['manager'], $p['office'], $d['date'], $d['why'])); } }
    elseif ($t === 'looks') {
        $put(array('お客様', '建物・店', '見た日', '見た人', '看板の番号', '名前', '看板の状態', '印', '気になる所', 'ようす', 'その日のひとこと')); $its = array(); foreach (kt_items(0, false, $client) as $x) $its[(int)$x['site_id']][(int)$x['id']] = $x;
        foreach (array_reverse(kt_look_rows('1=1' . $cw)) as $d) { $mk = kt_json($d['marks']); foreach ($its[(int)$d['site_id']] ?? array() as $id => $x) { $m = $mk[$id] ?? null; if (!$m && (($x['state'] !== 'use' && $x['removed_on'] !== '' && $x['removed_on'] < $d['done_on']) || substr((string)$x['created_at'], 0, 10) > $d['done_on'])) continue; $put(array($d['cname'], $d['sname'], $d['done_on'], $d['person'], $x['no'], $x['name'], kt_item_states()[$x['state']], array('ok' => '変わりなし', 'bad' => '気になる')[$m['m'] ?? ''] ?? '見ていない', implode('・', array_map(fn($k) => kt_look_points()[$k][0] ?? '', $m['p'] ?? array())), $m['t'] ?? '', $d['memo'])); } }
    } elseif ($t === 'insps') {
        $it = kt_points(); $put(array_merge(array('お客様', '建物・店', '看板の番号', '名前', '看板の状態', '点検した日', '種類', 'どこから見たか', '点検した人', '資格', '点検した会社', '結果'), array_column($it, 't'), array('ようす', '見立て', '見立ての理由', '次に見る日', '説明', '状態')));
        foreach (kt_all('SELECT v.*, i.no, i.name iname, i.state istate, s.name sname, c.name cname FROM insps v JOIN items i ON i.id = v.item_id JOIN sites s ON s.id = i.site_id JOIN clients c ON c.id = s.client_id WHERE 1=1' . $cw . kt_sc() . ' ORDER BY v.done_on, v.id') as $v) { $ck = kt_json($v['checks']); $nt = kt_json($v['notes']); $m = $n = array(); foreach ($it as $k => $i) { $m[] = kt_marks()[$ck[$k] ?? ''][0]; if (isset($nt[$k])) $n[] = $i['t'] . '：' . $nt[$k]; } $put(array_merge(array($v['cname'], $v['sname'], $v['no'], $v['iname'], kt_item_states()[$v['istate']], $v['done_on'], kt_insp_kinds()[$v['kind']][0] ?? '', kt_ways()[$v['way']] ?? '', $v['person'], $v['qual'], $v['org'] ?: KT_ORG_NAME, kt_result($v)['text']), $m, array(implode('／', $n), kt_judges()[$v['judge']][0] ?? '', $v['why'], $v['next_on'], $v['findings'], $v['status'] === 'draft' ? 'AI の下書き' : ''))); }
    } elseif ($t === 'finds') { $put(array('お客様', '建物・店', '看板の番号', '名前', '看板の状態', '見つけた日', 'どこから', '見つけた人', '異常のようす', '落ちるおそれ', '手当てをした日', 'した手当て', '進み具合', '伝えた日', '伝えた相手', 'お客様の返事', '直し方', 'だれが直すか', '直す人・会社と資格', '根拠', 'ほかの会社にも頼めると伝えた', '予定の日', '終わった日', '確かめた人', 'したこと・結果')); foreach (kt_finds(0, 0, false, $client) as $f) $put(array($f['cname'], $f['sname'], $f['no'] ?? '', $f['iname'] ?? '建物の全体', $f['item_id'] ? kt_item_states()[$f['istate']] : '', $f['found_on'], kt_find_from()[$f['source']] ?? '', $f['person'], $f['what'], (int)$f['hurry'] ? 'はい' : '', $f['safe_on'], $f['safe'], kt_find_states()[$f['state']] ?? '', $f['told_on'], $f['told_to'], $f['reply'], kt_fix_kinds()[$f['fix']] ?? '', kt_doers()[$f['doer']] ?? '', $f['doer_name'], $f['basis'], (int)$f['other_ok'] ? 'はい' : '', $f['plan_on'], $f['done_on'], $f['seen_by'], $f['result'])); }
    elseif ($t === 'due') { $put(array('お客様', '建物・店', '看板の番号', '名前', '次の点検', '状態', '理由', '次の有資格者の点検', '状態', '理由')); foreach (kt_due_rows($client) as $r) $put(array($r[2]['cname'], $r[2]['sname'], $r[2]['no'], $r[2]['name'], $dt($r[3]), $st($r[3]['st']), $r[3]['why'], $dt($r[4]), $st($r[4]['st']), $r[4]['why'])); }
}
/** 看板の CSV を読む。1行でも読めなければ何も入れない。戻り値 [足した数, 直した数, エラーの配列, 読まなかった見出し]。空の欄は、前の値を消さない。 */
function kt_import(string $csv): array
{
    if (str_starts_with($csv, "\xEF\xBB\xBF")) $csv = substr($csv, 3); if (!mb_check_encoding($csv, 'UTF-8')) { if (!mb_check_encoding($csv, 'SJIS-win')) return array(0, 0, array('文字コードを読めません。UTF-8 か Shift_JIS で保存してください。'), array()); $csv = mb_convert_encoding($csv, 'UTF-8', 'SJIS-win'); }
    $f = fopen('php://temp', 'r+'); fwrite($f, $csv); rewind($f); $cols = kt_import_cols(); $head = array_map(fn($x) => trim((string)$x), fgetcsv($f, 0, ',', '"', '') ?: array()); $at = array(); foreach ($cols as $k => $l) { $i = array_search($l, $head, true); if ($i !== false) $at[$k] = $i; } $skip = array_values(array_filter(array_diff($head, $cols), 'strlen'));
    foreach (array('cname', 'sname', 'no', 'name') as $k) if (!isset($at[$k])) return array(0, 0, array('見出しの行に「' . $cols[$k] . '」がありません。'), $skip);
    $opt = array('kind' => kt_kinds(), 'light' => kt_lights(), 'fix' => kt_fixes(), 'wall' => kt_walls(), 'own' => kt_owns(), 'permit' => kt_yn(), 'road' => kt_yn()); $err = array(); $add = 0; $upd = 0; $line = 1; $seen = array(); $db = kt_db(); $db->exec('BEGIN IMMEDIATE');
    while (($r = fgetcsv($f, 0, ',', '"', '')) !== false) {
        $line++; if (count($r) === 1 && trim((string)$r[0]) === '') continue; if ($line > 5001) { $err[] = '1度に入れられるのは 5,000 行までです。'; break; } $v = array(); $e = '';
        foreach ($at as $k => $i) { $x = trim((string)($r[$i] ?? '')); $v[$k] = mb_substr(preg_match("/^'[\s\x{3000}]*[=+\-@＝＋－＠|%]/u", $x) ? substr($x, 1) : $x, 0, 300); } foreach (array('cname', 'sname', 'no', 'name') as $k) if ($v[$k] === '' && !$e) $e = '「' . $cols[$k] . '」が空です';
        foreach ($opt as $k => $o) if (!$e && ($v[$k] ?? '') !== '') { $x = array_search($v[$k], $o, true); if ($x === false) $e = $cols[$k] . '「' . $v[$k] . '」は、' . implode('・', $o) . ' のどれかにしてください'; else $v[$k] = $x; }
        if (!$e && ($v['set_ym'] ?? '') !== '') { $x = kt_setym($v['set_ym']); if ($x === null) $e = $cols['set_ym'] . '「' . $v['set_ym'] . '」は、2015・2015-04・平成27年4月 のように入れてください'; else $v['set_ym'] = $x; }
        foreach (array('h' => 200, 'area' => 5000) as $k => $mx) if (!$e && ($v[$k] ?? '') !== '') { $x = kt_num($v[$k], $mx); if ($x === null) $e = $cols[$k] . '「' . $v[$k] . '」は、' . $mx . ' までの数で入れてください'; else $v[$k] = $x; }
        foreach (array('permit_from', 'permit_to') as $k) if (!$e && ($v[$k] ?? '') !== '') { $x = kt_date($v[$k]); if ($x === '') $e = $cols[$k] . '「' . $v[$k] . '」は、暦に無いか読めない日付です'; else $v[$k] = $x; }
        $key = $v['cname'] . "\0" . $v['sname'] . "\0" . $v['no']; if (!$e && isset($seen[$key])) $e = $seen[$key] . ' 行目と同じ建物・番号です'; $seen[$key] = $line;
        if (!$e) {
            $c = kt_all('SELECT id, end_on FROM clients WHERE name = ?', array($v['cname'])); $n = array_filter(array_diff_key($v, array_flip(array('cname', 'sname', 'no', 'permit_no', 'permit_from', 'permit_to'))), fn($x) => $x !== ''); $pm = array_filter(array('no' => $v['permit_no'] ?? '', 'from_on' => $v['permit_from'] ?? '', 'to_on' => $v['permit_to'] ?? ''), 'strlen');
            if (count($c) > 1) $e = '同じ名前のお客様が2つあります。画面から入れてください'; elseif ($c && $c[0]['end_on'] !== '') $e = 'このお客様の受け持ちは終わっています';
            else {
                $cid = $c ? (int)$c[0]['id'] : kt_insert('clients', array('name' => $v['cname'])); $s = kt_one('SELECT id FROM sites WHERE client_id = ? AND name = ?', array($cid, $v['sname'])); $sid = $s ? (int)$s['id'] : kt_insert('sites', array('client_id' => $cid, 'name' => $v['sname'], 'state' => 'use')); $t = kt_one('SELECT id FROM items WHERE site_id = ? AND no = ?', array($sid, $v['no']));
                if ($t) { $tid = (int)$t['id']; kt_update('items', $tid, $n); $upd++; } else { $tid = kt_insert('items', $n + array('site_id' => $sid, 'no' => $v['no'], 'state' => 'use')); $add++; }
                if ($pm) { $q = kt_one("SELECT id FROM permits WHERE item_id = ? AND kind = 'koukoku' AND state IN ('live', 'applied') ORDER BY id DESC LIMIT 1", array($tid)); $x = $q ? array_merge(kt_get('permits', (int)$q['id']), $pm) : $pm + array('from_on' => '', 'to_on' => ''); if ($x['from_on'] !== '' && $x['to_on'] !== '' && $x['to_on'] < $x['from_on']) $e = '満了の日が、始まりより前になっています'; elseif ($q) kt_update('permits', (int)$q['id'], $pm); else kt_insert('permits', $pm + array('item_id' => $tid, 'kind' => 'koukoku', 'state' => 'live')); }
            }
        }
        if ($e) { $err[] = $line . ' 行目：' . $e; if (count($err) >= 20) break; }
    }
    if ($line === 1) $err[] = '中身の行がありません。'; if ($err) { $db->exec('ROLLBACK'); return array(0, 0, $err, $skip); } $db->exec('COMMIT'); return array($add, $upd, array(), $skip);
}

/* ================= 契約が終わったお客様：その相手の分だけを書き出す・消す ================= */
/** このお客様の記録の数。 */
function kt_client_size(int $c): array { $J = ' JOIN items i ON i.id = x.item_id JOIN sites s ON s.id = i.site_id WHERE s.client_id = ?'; $S = ' x JOIN sites s ON s.id = x.site_id WHERE s.client_id = ?'; $n = fn(string $q) => kt_count('SELECT COUNT(*) FROM ' . $q, array($c)); return array('建物・店' => $n('sites WHERE client_id = ?'), '看板（撤去したものも）' => $n('items' . $S), '許可の記録' => $n('permits x' . $J), '点検の記録' => $n('insps x' . $J), '異常と直し' => $n('finds' . $S), 'お店の目視' => $n('looks' . $S), '写真・書類' => $n('files WHERE client_id = ?'), 'お店の人の登録' => $n("users WHERE role = 'shop' AND client_id = ?")); }
/** そのお客様の分だけを消す。ほかのお客様には触れない。写真のファイルも消し、消した領域を上書きして詰める。 */
function kt_erase_client(int $c): void
{
    $db = kt_db(); $db->exec('PRAGMA secure_delete=ON'); $paths = array_column(kt_all('SELECT path FROM files WHERE client_id = ?', array($c)), 'path'); $S = 'SELECT id FROM sites WHERE client_id = ?'; $I = 'SELECT i.id FROM items i JOIN sites s ON s.id = i.site_id WHERE s.client_id = ?';
    kt_tx(function () use ($c, $S, $I) { foreach (array("DELETE FROM permits WHERE item_id IN ($I)", "DELETE FROM insps WHERE item_id IN ($I)", "DELETE FROM finds WHERE site_id IN ($S)", "DELETE FROM looks WHERE site_id IN ($S)", "DELETE FROM reports WHERE site_id IN ($S)", "DELETE FROM items WHERE site_id IN ($S)", 'DELETE FROM files WHERE client_id = ?', 'DELETE FROM sites WHERE client_id = ?', "DELETE FROM users WHERE role = 'shop' AND client_id = ?", 'DELETE FROM logs WHERE client_id = ?', 'DELETE FROM clients WHERE id = ?') as $q) kt_exec($q, array($c)); });
    foreach ($paths as $p) @unlink(kt_dir() . '/files/' . basename((string)$p)); try { $db->exec('VACUUM'); $db->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetchAll(); } catch (PDOException $e) { /* ほかの人が使っているときは、次の消去で詰まる。行はもう消えている */ }
}
/** ZIP に1つ足す（縮めずに入れる。サーバーに ZIP の部品が無くても動く）。$z は array('f' => 書き先, 'c' => 目次, 'n' => 数)。 */
function kt_zip_add(array &$z, string $name, string $data): void
{
    $t = getdate(); $dt = pack('vv', $t['hours'] << 11 | $t['minutes'] << 5 | $t['seconds'] >> 1, ($t['year'] - 1980) << 9 | $t['mon'] << 5 | $t['mday']); $n = strlen($data); $h = pack('vvv', 20, 0x0800, 0) . $dt . pack('VVV', crc32($data), $n, $n) . pack('vv', strlen($name), 0); $at = ftell($z['f']);
    fwrite($z['f'], "PK\x03\x04" . $h . $name); fwrite($z['f'], $data); $z['c'] .= "PK\x01\x02" . pack('v', 20) . $h . pack('vvvVV', 0, 0, 0, 0, $at) . $name; $z['n']++;
}
/** そのお客様の分だけを ZIP にする（CSV・写真・書類）。戻り値はファイルの場所。 */
function kt_client_zip(int $c): string
{
    $f = (string)tempnam(sys_get_temp_dir(), 'ktz'); $z = array('f' => fopen($f, 'wb'), 'c' => '', 'n' => 0);
    foreach (kt_csv_names() as $t => $l) if ($t !== 'template' && !in_array($t, array('due', 'rules'), true)) { $o = fopen('php://temp', 'r+'); fwrite($o, "\xEF\xBB\xBF"); kt_csv_rows($t, function (array $r) use ($o) { kt_put($o, $r); }, $c); rewind($o); kt_zip_add($z, $l . '.csv', (string)stream_get_contents($o)); fclose($o); }
    $h = fopen('php://temp', 'r+'); fwrite($h, "\xEF\xBB\xBF"); kt_put($h, array('ファイル', '付いている記録', '番号', '何の写真か', '説明'));
    foreach (kt_all('SELECT * FROM files WHERE client_id = ? ORDER BY id', array($c)) as $x) { $p = kt_dir() . '/files/' . basename($x['path']); if (!is_file($p)) continue; $n = '写真・書類/' . $x['id'] . (str_ends_with($p, '.pdf') ? '.pdf' : '.jpg'); kt_zip_add($z, $n, (string)file_get_contents($p)); kt_put($h, array($n, array('site' => '建物・店', 'item' => '看板', 'insp' => '点検', 'find' => '異常と直し', 'look' => 'お店の目視', 'permit' => '許可')[$x['owner']] ?? '', $x['owner_id'], kt_photo_tags()[$x['tag']] ?? '', $x['caption'])); }
    rewind($h); kt_zip_add($z, '写真・書類の一覧.csv', (string)stream_get_contents($h)); fclose($h); $at = ftell($z['f']); fwrite($z['f'], $z['c'] . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $z['n'], $z['n'], strlen($z['c']), $at, 0)); fclose($z['f']); return $f;
}

/* ================= AI（MCP）の窓口 ================= */
// 読むだけ＋下書きだけ。連絡先・所在地・社内のメモ・写真・使う人の一覧は、ここから出さない。
function kt_api_mcp(): void
{
    define('KT_MCP', true); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); }; $tok = (string)KT_API_TOKEN;
    if ($tok === '' || KT_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（KT_API_TOKEN が空）')); return; } if (!kt_post()) { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    if (!kt_gate('mcp_fail.json')) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; } if (!hash_equals($tok, (string)($_SERVER['HTTP_X_KKANBAN_TOKEN'] ?? ''))) { usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    kt_gate('mcp_fail.json', '', true); $in = json_decode((string)file_get_contents('php://input'), true); if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = kt_mcp_cmd(is_string($in['cmd'] ?? null) ? $in['cmd'] : '', is_array($in['args'] ?? null) ? $in['args'] : array()); if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; } $out(200, array('ok' => true, 'result' => $res));
}
function kt_mcp_due(array $d): array { return array('text' => kt_due_text($d), 'state' => $d['st'], 'date' => $d['date'] ?: null, 'why' => $d['why']); }
function kt_mcp_permit(array $p): array { return array('id' => (int)$p['id'], 'item_id' => (int)$p['item_id'], 'item' => 'No.' . $p['ino'] . ' ' . $p['iname'], 'site' => $p['sname'], 'kind' => kt_permit_kinds()[$p['kind']], 'number' => $p['no'] ?: null, 'from' => $p['from_on'] ?: null, 'to' => $p['to_on'] ?: null, 'state' => kt_permit_states()[$p['state']], 'due' => kt_mcp_due(kt_permit_due($p))); }
function kt_mcp_item(array $t): array { $v = kt_last_insp((int)$t['id']); [$n, $w] = kt_need_pro($t); return array('id' => (int)$t['id'], 'site_id' => (int)$t['site_id'], 'site' => $t['sname'], 'no' => $t['no'], 'name' => $t['name'], 'kind' => kt_kinds()[$t['kind']] ?? '未確認', 'place' => $t['place'], 'height_m' => $t['h'] !== '' ? (float)$t['h'] : null, 'area_m2' => $t['area'] !== '' ? (float)$t['area'] : null, 'installed' => $t['set_ym'] ?: null, 'made_by_us' => array('own' => true, 'other' => false)[$t['own']] ?? null, 'state' => kt_item_states()[$t['state']], 'permit_needed' => array('yes' => true, 'no' => false)[$t['permit']] ?? null, 'to_confirm' => kt_permit_gaps($t), 'qualified_inspection' => array('needed' => array('yes' => true, 'no' => false)[$n] ?? null, 'why' => $w, 'due' => kt_mcp_due(kt_pro_due($t))), 'last_inspected_on' => $v['done_on'] ?? null, 'last_opinion' => $v ? kt_judges()[$v['judge']][0] : null, 'due' => kt_mcp_due(kt_due($t))); }
function kt_mcp_insp(array $v): array { $ck = kt_json($v['checks']); $nt = kt_json($v['notes']); $c = array(); foreach (kt_points() as $k => $x) $c[$x['t']] = kt_marks()[$ck[$k] ?? ''][0] . (isset($nt[$k]) ? '：' . $nt[$k] : ''); return array('id' => (int)$v['id'], 'item_id' => (int)$v['item_id'], 'done_on' => $v['done_on'], 'kind' => kt_insp_kinds()[$v['kind']][0] ?? null, 'seen_from' => kt_ways()[$v['way']] ?? null, 'person' => $v['person'], 'qualification' => $v['qual'] ?: null, 'result' => kt_result($v)['text'], 'checks' => $c, 'opinion' => kt_judges()[$v['judge']][0] ?? null, 'reason' => $v['why'], 'next_on' => $v['next_on'] ?: null, 'findings' => $v['findings'], 'is_ai_draft' => $v['status'] === 'draft'); }
function kt_mcp_find(array $f): array { return array('id' => (int)$f['id'], 'item_id' => $f['item_id'] ? (int)$f['item_id'] : null, 'item' => kt_fname($f), 'site' => $f['sname'], 'found_on' => $f['found_on'], 'source' => kt_find_from()[$f['source']] ?? null, 'may_fall' => (bool)(int)$f['hurry'], 'first_aid_on' => $f['safe_on'] ?: null, 'first_aid' => $f['safe'], 'state' => kt_find_states()[$f['state']] ?? null, 'what' => $f['what'], 'told_on' => $f['told_on'] ?: null, 'reply' => $f['reply'], 'fix' => kt_fix_kinds()[$f['fix']] ?? null, 'done_by' => kt_doers()[$f['doer']] ?? null, 'planned_on' => $f['plan_on'] ?: null, 'done_on' => $f['done_on'] ?: null, 'result' => $f['result']); }
/** MCP の命令（試験から直接呼べるように分けてある）。 */
function kt_mcp_cmd(string $cmd, array $a): array
{
    $note = kt_disclaimer() . '安全・落ちない・条例に合っているとは書かないこと。'; $int = fn(string $k) => is_numeric($a[$k] ?? null) ? (int)$a[$k] : 0; $str = fn(string $k, int $n = 300) => is_scalar($a[$k] ?? null) ? mb_substr(trim(mb_scrub((string)$a[$k], 'UTF-8')), 0, $n) : ''; $bad = fn(string $e, int $c = 400) => array('_error' => $e, '_code' => $c); $by = $str('by', 60) ?: 'AI の窓口';
    if ($cmd === 'summary') { $r = kt_due_rows(); $p = kt_permit_rows(); $w = array_filter(kt_finds(), fn($f) => $f['cend'] === ''); $c = fn(array $x, int $i, string $s) => count(array_filter($x, fn($y) => $y[$i]['st'] === $s)); $one = fn(array $x, int $i) => array('overdue' => $c($x, $i, 'over'), 'soon' => $c($x, $i, 'near'), 'unknown' => $c($x, $i, 'unknown')); return array('today' => kt_today(), 'org' => KT_ORG_NAME, 'sites' => count(kt_site_rows(KT_LIVE)), 'items' => count($r), 'permits' => $one($p, 3), 'inspections' => $one($r, 3), 'qualified_inspections' => $one($r, 4), 'open_findings' => count($w), 'may_fall_without_first_aid' => count(array_filter($w, 'kt_find_red')), 'waiting_reply' => count(array_filter($w, fn($f) => $f['state'] === 'told')), 'ai_drafts_waiting' => kt_count("SELECT COUNT(*) FROM insps WHERE status = 'draft'") + kt_count("SELECT COUNT(*) FROM finds WHERE status = 'draft'") + kt_count("SELECT COUNT(*) FROM reports WHERE draft <> ''"), 'note' => $note); }
    if ($cmd === 'sites') return array('sites' => array_map(fn($s) => array('id' => (int)$s['id'], 'client' => $s['cname'], 'name' => $s['name'], 'municipality' => kt_rule((int)$s['rule_id'])['name'] ?? '未確認', 'inspection_every' => kt_every()[$s['every']][0] ?? null, 'shop_look' => kt_mcp_due(kt_look_due($s)), 'items' => count(kt_items((int)$s['id'], true))), kt_site_rows()), 'note' => $note);
    if ($cmd === 'items') return kt_site($int('site_id')) ? array('items' => array_map('kt_mcp_item', kt_items($int('site_id'))), 'note' => $note) : $bad('site_id の建物が見つかりません', 404);
    if ($cmd === 'item') { $t = kt_item($int('item_id')); return $t ? array('item' => kt_mcp_item($t), 'permits' => array_map('kt_mcp_permit', kt_permits('p.item_id = ' . (int)$t['id'])), 'inspections' => array_map('kt_mcp_insp', kt_all('SELECT * FROM insps WHERE item_id = ? ORDER BY done_on DESC, id DESC LIMIT 40', array((int)$t['id']))), 'findings' => array_map('kt_mcp_find', kt_finds(0, (int)$t['id'], false)), 'note' => $note) : $bad('item_id の看板が見つかりません', 404); }
    if ($cmd === 'due') return array('today' => kt_today(), 'items' => array_values(array_map(fn($x) => kt_mcp_item($x[2]), array_filter(kt_due_rows(), fn($x) => $x[0] < 3 && (!$int('site_id') || (int)$x[2]['site_id'] === $int('site_id'))))), 'note' => $note);
    if ($cmd === 'permits') return array('today' => kt_today(), 'permits' => array_map(fn($x) => kt_mcp_permit($x[2]) + array('prepare' => array_map(fn($y) => array('what' => $y[0], 'ready' => $y[1], 'detail' => $y[2]), $x[2]['kind'] === 'koukoku' ? kt_renew_list($x[2]) : array())), array_values(array_filter(kt_permit_rows(), fn($x) => !empty($a['all']) || $x[0] < 3))), 'note' => $note);
    if ($cmd === 'finds') return array('findings' => array_map('kt_mcp_find', kt_finds($int('site_id'), 0, empty($a['include_done']))), 'note' => $note);
    if ($cmd === 'looks') { $s = kt_site($int('site_id')); if (!$s) return $bad('site_id の建物が見つかりません', 404); $nm = array(); foreach (kt_items((int)$s['id']) as $t) $nm[(int)$t['id']] = kt_iname($t); return array('looks' => array_map(function ($d) use ($nm) { $m = array(); foreach (kt_json($d['marks']) as $k => $x) $m[$nm[(int)$k] ?? '?'] = kt_mark_text($x); return array('date' => $d['done_on'], 'person' => $d['person'], 'comment' => $d['memo'], 'marks' => $m); }, kt_look_rows('d.site_id = ' . (int)$s['id'], array(), 40)), 'note' => $note . '印の無い看板は「見ていない」。'); }
    if ($cmd === 'report' || $cmd === 'draft_report') {
        $s = kt_site($int('site_id')); if (!$s) return $bad('site_id の建物が見つかりません', 404); $f = kt_date($str('from')); $t = kt_date($str('to')); if ($f === '' || $t === '' || $f > $t) return $bad('from と to は 2026-04-01 の形で、期間の始まりと終わりを入れてください');
        if ($cmd === 'report') { $m = kt_report_data((int)$s['id'], $f, $t); $j = array(); foreach ($m['judge'] as $k => $n) $j[kt_judges()[$k][0]] = $n; return array('site' => $s['name'], 'from' => $f, 'to' => $t, 'inspected' => $m['seen'], 'inspected_made_by_us' => $m['own'], 'not_inspected' => count(array_filter($m['items'], fn($x) => !$x['v'] && $x['t']['state'] === 'use')), 'shop_looks' => $m['looks'], 'opinions' => $j, 'items' => array_map(fn($x) => array('item' => kt_mcp_item($x['t']), 'inspection' => $x['v'] ? kt_mcp_insp($x['v']) : null, 'findings' => array_map('kt_mcp_find', $x['finds'])), $m['items']), 'comment' => $m['report']['comment'] ?? '', 'sent_on' => ($m['report']['sent_on'] ?? '') ?: null, 'note' => $note); }
        $c = $str('comment', 4000); if ($c === '') return $bad('comment を入れてください'); $e = kt_guard(array('まとめ' => $c), false); if ($e !== '') return $bad($e); kt_report_save((int)$s['id'], $f, $t, array('draft' => $c, 'draft_by' => $by)); return array('review' => '「報告書」で人が「確かめて報告書に入れる」を押すまで、報告書に入りません。', 'path' => '?p=report&site=' . $s['id'] . '&from=' . $f . '&to=' . $t);
    }
    if ($cmd === 'draft_inspection') {
        $t = kt_item($int('item_id')); if (!$t) return $bad('item_id の看板が見つかりません', 404); if (($o = kt_off($t)) !== '') return $bad('この看板は「' . $o . '」なので、点検を入れられません'); $sp = array_merge(kt_spec('insp'), kt_spec('insp2')); $in = array(); foreach ($sp as $f) if (isset($a[$f['k']]) && !in_array($f['k'], array('open_ok', 'memo'), true)) $in[$f['k']] = $a[$f['k']];
        [$v, $e] = kt_read($sp, $in); if ($e !== '') return $bad($e); $v += kt_read_checks($a['checks'] ?? null, $a['notes'] ?? null); $e = kt_check_insp($v, $t); if ($e !== '') return $bad($e); $id = kt_insert('insps', $v + array('item_id' => (int)$t['id'], 'status' => 'draft', 'draft_by' => $by)); return array('draft_id' => $id, 'result' => kt_result($v)['text'], 'review' => 'ホームの「AI の下書き」で、人が中身を確かめて「確かめて記録にする」を押すまで、期限・報告・異常の一覧に入りません。', 'path' => '?p=insp_edit&id=' . $id, 'note' => $note);
    }
    if ($cmd === 'draft_finding') {
        $t = $int('item_id') ? kt_item($int('item_id')) : null; $s = kt_site($t ? (int)$t['site_id'] : $int('site_id')); if (!$s || ($int('item_id') && !$t)) return $bad('item_id か site_id が見つかりません', 404); if ($s['cend'] !== '') return $bad('このお客様の受け持ちは終わっています'); [$v, $e] = kt_read(kt_spec('find'), array('found_on' => $str('found_on'), 'source' => $str('source'), 'what' => $str('what', 4000), 'state' => 'plan', 'hurry' => !empty($a['may_fall']) ? '1' : '')); if ($e === '') $e = kt_check_find($v); if ($e !== '') return $bad($e);
        $id = kt_insert('finds', $v + array('site_id' => (int)$s['id'], 'item_id' => $t ? (int)$t['id'] : null, 'person' => $str('person', 60), 'status' => 'draft', 'draft_by' => $by)); return array('draft_id' => $id, 'review' => 'ホームの「AI の下書き」で、人が中身を確かめて「確かめて記録にする」を押すまで、異常の一覧に入りません。落ちるおそれがあるときは、下書きを待たずに電話で伝えてください。', 'path' => '?p=find_edit&id=' . $id, 'note' => $note);
    }
    if ($cmd === 'rules') { $sp = kt_spec('rule'); return array('municipalities' => array_map(function ($r) use ($sp) { $o = array('id' => (int)$r['id']); foreach ($sp as $f) $o[$f['l']] = isset($f['o']) ? ($r[$f['k']] !== '' ? $f['o'][$r[$f['k']]] : null) : ($r[$f['k']] !== '' ? $r[$f['k']] : null); return $o; }, kt_all('SELECT * FROM rules ORDER BY name')), 'rules' => array_map(fn($r) => array('title' => $r[0], 'text' => $r[1], 'basis' => $r[2]), kt_rule_rows()), 'ask' => array_map(fn($r) => array('what' => $r[0], 'where' => $r[1]), kt_ask_rows()), 'laws' => kt_laws(), 'sources' => kt_sources(), 'checked_on' => KT_CHECKED_ON, 'note' => $note); }
    return $bad('知らない cmd です: ' . mb_substr($cmd, 0, 40));
}
