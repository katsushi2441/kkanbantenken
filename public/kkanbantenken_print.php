<?php
/**
 * 看板点検台帳 — 印刷（独自の書式）。お客様への点検の報告書・看板の履歴・許可の更新の申請に写す資料・点検の用紙。
 * 社内のメモと連絡先は、どの印刷にも出さない。押さなかった項目は「未確認」と印刷し、良好のようには書かない。
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
function kt_print_head(string $title, bool $land = false): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: SAMEORIGIN'); if (!KT_DEMO) header('X-Robots-Tag: noindex');
    $w = $land ? '277mm' : '190mm'; $c = h(KT_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . (!KT_DEMO ? '<meta name="robots" content="noindex">' : '') . '<title>' . h($title) . '</title><style>'
       . '@page{size:A4 ' . ($land ? 'landscape' : 'portrait') . ';margin:10mm}*{box-sizing:border-box}body{margin:0;font-family:"Hiragino Sans","Noto Sans JP","Noto Sans CJK JP","Yu Gothic",sans-serif;color:#000;font-size:9.5pt;line-height:1.5;background:#e9edf4}'
       . '.sheet{background:#fff;max-width:' . $w . ';margin:12px auto;padding:9mm;box-shadow:0 1px 4px rgba(0,0,0,.15)}h1{font-size:15pt;text-align:center;margin:0 0 3mm;letter-spacing:.08em}h2{font-size:11pt;margin:4mm 0 2mm;border-left:4px solid ' . $c . ';padding-left:2mm;break-after:avoid}h3{font-size:9.5pt;margin:2mm 0 1mm;break-after:avoid}'
       . 'table{border-collapse:collapse;width:100%;margin:0 0 3mm}tr{break-inside:avoid}th,td{border:1px solid #000;padding:1.2mm 1.6mm;vertical-align:top;text-align:left;word-break:break-word}th{background:#e6edf8;font-weight:700;font-size:8.5pt}thead{display:table-header-group}'
       . '.un{font-weight:700;text-decoration:underline}.foot{font-size:8pt;color:#333;margin-top:3mm;border-top:1px solid #999;padding-top:2mm}.bar{max-width:' . $w . ';margin:10px auto 0;display:flex;gap:8px;flex-wrap:wrap;padding:0 6px}.bar button,.bar a{font-size:14px;padding:7px 14px;border-radius:8px;border:1px solid ' . $c . ';background:#fff;color:#1d3f78;text-decoration:none;cursor:pointer}'
       . '.to{font-size:12pt;border-bottom:1px solid #000;display:inline-block;padding:0 8mm 1mm 0;margin-bottom:2mm}.from{text-align:right;font-size:9.5pt}.box{border:1px solid #000;padding:2mm 3mm;margin:0 0 3mm;white-space:pre-wrap}.ph{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:3mm;margin:0 0 3mm}.ph figure{margin:0;break-inside:avoid}.ph img{width:100%;height:42mm;object-fit:contain;background:#f2f4f3;border:1px solid #999}.ph figcaption{font-size:8pt}.nw{white-space:nowrap}'
       . '@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.bar{display:none}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}@media(max-width:760px){.sheet{padding:4mm;margin:6px}.scroll{overflow-x:auto}.scroll table{min-width:640px}.ph{grid-template-columns:repeat(2,minmax(0,1fr))}}</style></head><body>'
       . '<div class="bar"><button onclick="print()">印刷する</button><a href="' . h(kt_u()) . '">台帳に戻る</a></div><div class="sheet">';
}
function kt_print_foot(string $more = ''): void { echo '<p class="foot">' . ($more !== '' ? h($more) . '<br>' : '') . h(kt_disclaimer()) . '</p></div></body></html>'; }
function kt_un(string $s, string $w = '未確認'): string { return $s !== '' ? nl2br(h($s)) : '<span class="un">' . h($w) . '</span>'; }
function kt_ptable(array $head, array $rows, string $empty): string
{
    if (!$rows) return '<p>' . h($empty) . '</p>'; $o = '<div class="scroll"><table><thead><tr>'; foreach ($head as $x) $o .= '<th>' . h($x) . '</th>'; $o .= '</tr></thead><tbody>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach ($r as $c) $o .= '<td>' . $c . '</td>'; $o .= '</tr>'; } return $o . '</tbody></table></div>';
}
function kt_page_print(int $id): void
{
    $f = kt_get_s('f'); $s = kt_site(kt_get_i('site')); if ($f === 'sheet' && $s) { kt_print_sheet($s); return; } if ($f === 'item' && ($t = kt_item($id))) { kt_print_item($t); return; }
    if ($f === 'renew') { if (!kt_office()) { kt_404('申請の資料は、事務の人だけが開けます', 403); return; } $p = kt_permits('p.id = ' . $id)[0] ?? null; if ($p && $p['kind'] === 'koukoku') { kt_print_renew($p); return; } }
    if ($f === 'report' && $s) {
        $a = kt_date(kt_get_s('from')); $b = kt_date(kt_get_s('to')); if (!kt_office() && !kt_shop()) { kt_404('報告書は、事務の人だけが開けます', 403); return; }
        if (kt_shop() && !kt_one("SELECT id FROM reports WHERE site_id = ? AND d_from = ? AND d_to = ? AND sent_on <> ''", array((int)$s['id'], $a, $b))) { kt_404('この報告書は、まだ届いていません', 403); return; }
        if ($a !== '' && $b !== '' && $a <= $b) { kt_print_report($s, $a, $b); return; }
    }
    kt_404('印刷するものが見つかりません');
}
/** 項目ごとの見たこと。未確認・見られないも、そのまま出す。 */
function kt_print_checks(array $v): string
{
    $ck = kt_json($v['checks']); $nt = kt_json($v['notes']); $rows = array();
    foreach (kt_points() as $k => $x) { $m = (string)($ck[$k] ?? ''); $l = h(kt_marks()[$m][2]); $rows[] = array(h($x['g']), h($x['t']), (in_array($m, array('fix', 'watch'), true) ? '<b>' . $l . '</b>' : ($m === '' || $m === 'nosee' ? '<span class="un">' . $l . '</span>' : $l)) . (isset($nt[$k]) ? '<br>' . nl2br(h($nt[$k])) : '')); } return kt_ptable(array('区分', '見た項目', '見たこと'), $rows, '');
}
function kt_print_doer(array $f): string { return $f['doer'] === '' ? '<span class="un">未定</span>' : ($f['doer'] === 'own' ? '点検をした会社（' . h(KT_ORG_NAME) . '）' : h(kt_doers()[$f['doer']])) . ($f['doer_name'] !== '' ? '<br>' . h($f['doer_name']) : ''); }
/** 異常と直し。点検をした会社が直すときは、根拠と、ほかの会社にも頼めることを必ず印刷する（点検と直しの利益が重なるため）。 */
function kt_print_finds(array $a): string
{
    return kt_ptable(array('見つけた日', '異常・したこと', 'だれが直すか', '進み具合'), array_map(function ($f) {
        return array('<span class="nw">' . h($f['found_on']) . '</span><br>' . h(kt_find_from()[$f['source']] ?? ''), nl2br(h($f['what'])) . ((int)$f['hurry'] ? '<br><b>落ちる・倒れるおそれがあると見た</b>　手当て：' . ($f['safe_on'] !== '' ? h($f['safe_on'] . ' ' . $f['safe']) : '<span class="un">まだ</span>') : '') . ($f['fix'] !== '' ? '<br>直し方：' . h(kt_fix_kinds()[$f['fix']]) : '') . ($f['basis'] !== '' ? '<br>根拠：' . nl2br(h($f['basis'])) : '') . ($f['result'] !== '' ? '<br>結果：' . nl2br(h($f['result'])) . ($f['seen_by'] !== '' ? '（確かめた人 ' . h($f['seen_by']) . '）' : '') : '') . ($f['doer'] === 'own' ? '<br><b>点検をした会社が行う直しです。ほかの会社に頼むこともできます。</b>' : ''), kt_print_doer($f), h(kt_find_states()[$f['state']] ?? '') . '<br><span class="nw">' . h($f['state'] === 'done' ? $f['done_on'] : ($f['plan_on'] !== '' ? '予定 ' . $f['plan_on'] : '')) . '</span>');
    }, $a), '記録はありません。');
}
function kt_print_photos(string $o, int $id, string $d = ''): string { $r = ''; foreach (kt_files($o, $id, true) as $f) if ($f['mime'] === 'image/jpeg') $r .= '<figure><img src="' . h(kt_u('file', array('id' => $f['id']))) . '" alt=""><figcaption>' . h(trim((kt_photo_tags()[$f['tag']] ?? '') . ' ' . $f['caption'] . ' ' . $d)) . '</figcaption></figure>'; return $r !== '' ? '<div class="ph">' . $r . '</div>' : ''; }
function kt_print_size(array $t): string { return kt_un($t['size'], '大きさは未確認') . '<br>高さ ' . kt_un($t['h'] !== '' ? $t['h'] . ' m' : '') . '・表示面積 ' . kt_un($t['area'] !== '' ? $t['area'] . ' ㎡' : ''); }
function kt_print_permit(?array $p, array $t): string { if ($t['permit'] === 'no') return '許可は要らない（' . h($t['permit_why']) . '）'; return $p ? h($p['no'] !== '' ? $p['no'] : '番号は未確認') . '<br><span class="nw">' . ($p['to_on'] !== '' ? h($p['to_on']) . ' まで' : '<span class="un">満了の日は未確認</span>') . '</span>' . ($p['state'] === 'applied' ? '<br>更新を申請した' : '') : '<span class="un">' . ($t['permit'] === 'yes' ? '許可の記録が無い' : '要るか未確認') . '</span>'; }
function kt_print_insp_head(array $v, array $t, ?array $prev): string
{
    return '<table><tr><th style="width:42mm">点検した日・種類</th><td>' . h($v['done_on'] . '　' . (kt_insp_kinds()[$v['kind']][0] ?? '') . '　' . (kt_ways()[$v['way']] ?? '')) . '</td></tr><tr><th>点検した人・資格</th><td>' . h($v['person']) . '　' . ($v['qual'] !== '' ? h($v['qual']) : '（資格の記入なし）') . '　' . h($v['org'] ?: KT_ORG_NAME) . '</td></tr><tr><th>作った・付けた会社</th><td>' . kt_un($t['builder']) . ($t['own'] === 'own' ? '<b>（点検をした会社が作った・付けた看板）</b>' : '') . '</td></tr><tr><th>見立て</th><td><b>' . h(kt_judges()[$v['judge']][0]) . '</b>' . ($v['why'] !== '' ? '<br>理由：' . nl2br(h($v['why'])) : '') . ($prev ? '<br>前の点検（' . h($prev['done_on']) . '）：' . h(kt_judges()[$prev['judge']][0] ?? '') : '') . '</td></tr></table>' . ($v['findings'] !== '' ? '<div class="box">' . h($v['findings']) . '</div>' : '');
}
function kt_print_report(array $s, string $a, string $b): void
{
    $m = kt_report_data((int)$s['id'], $a, $b); kt_print_head('看板の点検の報告 ' . $s['name'] . ' ' . $a); $c = kt_get('clients', (int)$s['client_id']); $r = kt_rule((int)$s['rule_id']);
    echo '<h1>看板の点検の報告書</h1><div class="to">' . h($c['name']) . '　御中</div><p class="from">' . h(KT_ORG_NAME) . (KT_ORG_TEL !== '' ? '　' . h(KT_ORG_TEL) : '') . (KT_ORG_NOTE !== '' ? '<br>' . h(KT_ORG_NOTE) : '') . '<br>作成日 ' . h(kt_today()) . '</p><table><tr><th style="width:42mm">建物・店</th><td>' . h($s['name']) . ($s['address'] !== '' ? '（' . h($s['address']) . '）' : '') . '</td></tr><tr><th>報告の期間</th><td>' . h($a) . ' 〜 ' . h($b) . '</td></tr><tr><th>点検した看板</th><td><b>' . $m['seen'] . ' 枚</b>' . ($m['own'] ? '（うち、点検をした会社が作った・付けた看板 ' . $m['own'] . ' 枚）' : '') . '</td></tr><tr><th>お店の目視</th><td>' . $m['looks'] . ' 回' . ($m['bad'] ? '（「気になる」の印 のべ ' . $m['bad'] . '）' : '') . '</td></tr><tr><th>期限のもとにした決まり</th><td>' . ($r ? h($r['name'] . '（確かめた日 ' . $r['checked_on'] . '）') : '<span class="un">自治体の決まりは未確認</span>') . '</td></tr></table>';
    if (($m['report']['comment'] ?? '') !== '') echo '<div class="box">' . h($m['report']['comment']) . '</div>'; $j = array(); foreach (kt_judges() as $k => $x) $j[] = array('<b>' . h($x[0]) . '</b>', '<span class="nw">' . $m['judge'][$k] . ' 枚</span>', h($x[2])); echo '<h2>点検した人の見立てのまとめ</h2>' . kt_ptable(array('見立て（次にすること）', '枚数', '中身'), $j, '') . ($m['blank'] ? '<p><span class="un">未確認・見られなかった項目が、のべ ' . $m['blank'] . ' あります</span>（看板ごとの表に出しています）。</p>' : '');
    $no = array_filter($m['items'], fn($x) => !$x['v'] && $x['t']['state'] === 'use'); if ($no) echo '<p><span class="un">この期間に点検していない看板：' . count($no) . ' 枚</span>（' . h(implode('、', array_map(fn($x) => kt_iname($x['t']), $no))) . '）。いまのようすは分かりません。</p>';
    echo '<h2>看板の一覧</h2>' . kt_ptable(array('番号・名前', '大きさ', '見立て', '気になる所', '次の点検', '有資格者の点検', '許可'), array_map(function ($x) {
        $t = $x['t']; $v = $x['v']; $d = fn(array $q) => $q['st'] === 'unknown' ? '<span class="un">未確認</span>' : ($q['st'] === 'na' ? '—' : '<span class="nw">' . h($q['date']) . '</span>'); $gone = '<b>【' . h(kt_item_states()[$t['state']]) . ' <span class="nw">' . h($t['removed_on']) . '</span>】</b>'; $red = array_filter($x['finds'], 'kt_find_red');
        return array('<b>' . h(kt_iname($t)) . '</b><br>' . h($t['place']) . ($t['state'] !== 'use' ? '<br>' . $gone : '') . ($red ? '<br><b>【落ちるおそれ・手当てがまだ】</b>' : ''), kt_print_size($t), $v ? h(kt_judges()[$v['judge']][0]) . '<br><span class="nw">' . h($v['done_on']) . '</span>' : ($t['state'] !== 'use' ? '—' : '<span class="un">点検していない</span>'), $v ? h(implode('、', $x['r']['found']) ?: $x['r']['text']) : '—', $d(kt_due($t)), $d(kt_pro_due($t)), $t['state'] !== 'use' ? '—' : kt_print_permit($x['permit'], $t));
    }, $m['items']), '看板はありません。');
    if ($m['place']) echo '<h2>建物の全体で見つかった異常</h2>' . kt_print_finds($m['place']);
    foreach ($m['items'] as $x) {
        $t = $x['t']; $v = $x['v']; if (!$v && !$x['finds']) continue; echo '<h2>' . h(kt_iname($t)) . ($t['place'] !== '' ? '（' . h($t['place']) . '）' : '') . '</h2>'; if ($v) echo kt_print_insp_head($v, $t, $x['prev']) . kt_print_checks($v) . kt_print_photos('insp', (int)$v['id'], $v['done_on']);
        if ($x['finds']) { echo '<h3>異常と直し</h3>' . kt_print_finds($x['finds']); foreach ($x['finds'] as $w) echo kt_print_photos('find', (int)$w['id'], $w['done_on'] ?: $w['found_on']); }
    }
    kt_print_foot('自治体へ出す報告書の様式ではありません。許可の申請には、自治体の様式を使ってください。');
}
/** 許可の更新の申請書に写すための資料。自治体の様式ではない。 */
function kt_print_renew(array $p): void
{
    $t = kt_item((int)$p['item_id']); $s = kt_site((int)$t['site_id']); $r = kt_rule((int)$p['rule_id']); $v = kt_last_pro((int)$t['id']) ?? kt_last_insp((int)$t['id']); kt_print_head('許可の更新の資料 ' . $t['sname'] . ' ' . kt_iname($t));
    echo '<h1>許可の更新の申請に写す資料</h1><p><b>自治体の様式ではありません。</b>この中身を、' . h($r ? $r['name'] : '自治体') . 'の申請書と点検報告書の様式に写して使います。　作成日 ' . h(kt_today()) . '　' . h(KT_ORG_NAME) . '</p><table><tr><th style="width:42mm">看板</th><td>' . h($t['sname'] . '　' . kt_iname($t)) . '　' . h(kt_kinds()[$t['kind']] ?? '') . '　' . h($t['place']) . '</td></tr><tr><th>所在地</th><td>' . kt_un($s['address']) . '</td></tr><tr><th>大きさ</th><td>' . kt_print_size($t) . '</td></tr><tr><th>付けた年月・付けた会社</th><td>' . kt_un($t['set_ym']) . '・' . kt_un($t['builder']) . '</td></tr><tr><th>いまの許可</th><td>' . kt_un($p['no'], '番号は未確認') . '　' . h($p['from_on'] . ' 〜 ' . $p['to_on']) . '</td></tr><tr><th>許可を受けた人・管理者</th><td>' . kt_un($p['holder']) . '・' . kt_un($p['manager']) . '</td></tr><tr><th>期限</th><td>' . h(kt_due_text(kt_permit_due($p))) . '<br>' . h(kt_permit_due($p)['why']) . '</td></tr></table>';
    echo '<h2>そろえるもの</h2>' . kt_ptable(array('もの', 'いま', '中身'), array_map(fn($x) => array(h($x[0]), $x[1] === null ? '<span class="un">決まりが未入力</span>' : ($x[1] ? 'そろった' : '<b>まだ</b>'), h($x[2])), kt_renew_list($p)), ''); if ($r) echo '<div class="box">申請に付けるもの：' . h($r['attach'] ?: '未確認') . "\n点検できる人：" . h($r['who'] ?: '未確認') . "\n確かめた日：" . h($r['checked_on'] . '（' . $r['src'] . '）') . '</div>';
    if ($v) echo '<h2>点検の結果</h2>' . kt_print_insp_head($v, $t, null) . kt_print_checks($v) . kt_print_photos('insp', (int)$v['id'], $v['done_on']); $f = array_values(array_filter(kt_finds(0, (int)$t['id'], false), fn($x) => kt_find_open($x) || ($v && $x['done_on'] >= $v['done_on']))); if ($f) { echo '<h2>異常と直し</h2>' . kt_print_finds($f); foreach ($f as $w) echo kt_print_photos('find', (int)$w['id'], $w['done_on'] ?: $w['found_on']); } kt_print_foot();
}
function kt_print_item(array $t): void
{
    $id = (int)$t['id']; kt_print_head('看板の履歴 ' . $t['sname'] . ' ' . kt_iname($t));
    echo '<h1>看板の履歴　' . h(kt_iname($t)) . '</h1><p>' . h($t['cname'] . '　' . $t['sname']) . '　' . h($t['place']) . '　作成日 ' . h(kt_today()) . '　' . h(KT_ORG_NAME) . '</p><table><tr><th>種類</th><td>' . kt_un(kt_kinds()[$t['kind']] ?? '') . '</td><th>付けた年月</th><td>' . kt_un($t['set_ym']) . '</td></tr><tr><th>大きさ</th><td>' . kt_print_size($t) . '</td><th>作った・付けた会社</th><td>' . kt_un($t['builder']) . '</td></tr><tr><th>取り付け方</th><td>' . kt_un(kt_fixes()[$t['fix']] ?? '') . '・' . kt_un(kt_walls()[$t['wall']] ?? '') . '<br>' . h($t['fix_note']) . '</td><th>照明</th><td>' . kt_un(kt_lights()[$t['light']] ?? '') . '</td></tr><tr><th>道路の上に出ているか</th><td>' . kt_un(kt_yn()[$t['road']] ?? '') . '</td><th>工作物の確認</th><td>' . kt_un(kt_kakunin()[$t['kakunin']] ?? '') . '</td></tr><tr><th>いま</th><td colspan="3">' . h(trim(kt_item_states()[$t['state']] . ' ' . $t['removed_on'] . ' ' . $t['why'])) . '</td></tr></table>';
    echo '<h2>許可の履歴</h2>' . ($t['permit'] === 'no' ? '<p>屋外広告物の許可は要らない（' . h($t['permit_why']) . '）</p>' : '') . kt_ptable(array('種類', '番号', '期間', 'いま'), array_map(fn($p) => array(h(kt_permit_kinds()[$p['kind']]), kt_un($p['no']), '<span class="nw">' . h($p['from_on'] . ' 〜 ' . $p['to_on']) . '</span>', h(kt_permit_states()[$p['state']])), kt_permits('p.item_id = ' . $id)), '許可の記録はありません。');
    echo '<h2>点検の履歴</h2>' . kt_ptable(array('点検した日', '種類・見た所', '点検した人・資格', '見立て', '気になる所', '説明'), array_map(function ($v) { $r = kt_result($v); $n = count($r['blank']) + count($r['nosee']); return array('<span class="nw">' . h($v['done_on']) . '</span>', h(kt_insp_kinds()[$v['kind']][0] ?? '') . '<br>' . h(kt_ways()[$v['way']] ?? ''), h($v['person']) . ($v['qual'] !== '' ? '<br>' . h($v['qual']) : ''), h(kt_judges()[$v['judge']][0] ?? ''), h(implode('、', $r['found']) ?: $r['text']) . ($r['found'] && $n ? '<br><span class="un">未確認・見られない ' . $n . '</span>' : ''), nl2br(h($v['findings']))); }, kt_all("SELECT * FROM insps WHERE item_id = ? AND status = '' ORDER BY done_on DESC, id DESC", array($id))), '点検の記録はありません。');
    echo '<h2>異常と直しの履歴</h2>' . kt_print_finds(kt_finds(0, $id, false)) . kt_print_photos('item', $id); kt_print_foot();
}
/** 点検の用紙（手で書く。横向き。1枚の看板に1行）。 */
function kt_print_sheet(array $s): void
{
    kt_print_head('点検の用紙 ' . $s['name'], true); $pt = kt_points(); echo '<style>th{white-space:nowrap;padding-left:3px;padding-right:3px;text-align:center}</style><h1>看板の点検の用紙　' . h($s['name']) . '</h1><p>点検した日（　　　　年　　月　　日）　点検した人・資格（　　　　　　　　　　　　）　見た所（ 地上 ・ 屋上や窓 ・ はしご ・ 高所作業車 ・ カメラ ）</p><p>○＝良好　△＝経過を見る　×＝直しが要る　／＝無い部分　見＝見られない　空欄＝未確認</p>';
    $n = 1; $k = array(); foreach ($pt as $x) $k[] = $n++ . ' ' . $x['t']; echo '<p>' . h(implode('　', $k)) . '</p>' . kt_ptable(array_merge(array('番号・名前'), array_map('strval', range(1, count($pt))), array('ようす（番号と、どこが・どのくらい）')), array_map(function ($t) use ($pt) { $f = kt_finds(0, (int)$t['id']); return array_merge(array('<b>' . h(kt_iname($t)) . '</b><br>' . h($t['place'])), array_fill(0, count($pt), '　'), array(($f ? '前から：' . h(mb_strimwidth($f[0]['what'], 0, 60, '…')) : '') . '<br><br>')); }, kt_items((int)$s['id'], true)), '受け持っている看板はありません。');
    echo '<p>写真：全景・表示面・取り付け部・気になる所（通行人の顔と車のナンバーを写さない）。落ちるおそれを見たら、用紙に書くより先に、下を空けてお客様に伝える' . ($s['hurry_rule'] !== '' ? '（' . h(rtrim($s['hurry_rule'], '。')) . '）' : '') . '。見ていない所は空けたままにする。</p>'; kt_print_foot();
}
