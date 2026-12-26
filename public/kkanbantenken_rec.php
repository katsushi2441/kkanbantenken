<?php
/**
 * 看板点検台帳 — 記録の画面（お店の目視・点検・異常と直し・報告書）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);

function kt_filter(string $p, int $sid, string $ym): string { $o = '<form class="bar"><input type="hidden" name="p" value="' . $p . '"><select name="site" aria-label="建物"><option value="0">すべての建物</option>'; foreach (kt_site_rows() as $s) $o .= '<option value="' . $s['id'] . '"' . ((int)$s['id'] === $sid ? ' selected' : '') . '>' . h($s['name']) . '</option>'; return $o . '</select><input type="text" name="ym" value="' . h($ym) . '" placeholder="年月（2026-04）" aria-label="年月" style="max-width:170px"><button class="btn sm">しぼる</button></form>'; }
/** 同じ画面から2回送られたとき（once の重なり）は、1回目だけを残す。$f が書き、true なら書けた。 */
function kt_write_once(string $table, bool $new, string $once, callable $f): bool
{
    try { kt_tx($f); return true; } catch (PDOException $e) { if ($new && kt_one("SELECT id FROM $table WHERE once = ?", array($once))) return false; throw $e; }
}

/* ----- お店の目視 ----- */
function kt_look_can(array $d): bool { return kt_office() || (kt_shop() && $d['done_on'] >= kt_add_days(kt_today(), -1)); }
function kt_look_table(array $ds): string
{
    return kt_table(array('見た日', '建物・店', '印', '見た人'), array_map(function ($d) {
        $m = kt_json($d['marks']); $b = count(array_filter($m, fn($x) => $x['m'] === 'bad')); $n = count(kt_items((int)$d['site_id'], true)); $i = count($m);
        return array('<a href="' . h(kt_u('look', array('id' => $d['id']))) . '"><b class="nw">' . h($d['done_on']) . '</b></a>', h($d['sname']), ($b ? kt_tag('ng', '気になる ' . $b) : kt_tag('ok', '変わりなし')) . '<br><span class="mut">見た看板 ' . $i . ' 枚' . ($i < $n ? '・見ていない ' . ($n - $i) : '') . '</span>' . ($d['memo'] !== '' ? '<br><span class="mut">' . h($d['memo']) . '</span>' : ''), h($d['person']));
    }, $ds), '目視の記録はまだありません。', true);
}
function kt_page_looks(): void
{
    $ym = kt_ym(kt_get_s('ym')); $sid = kt_get_i('site'); $w = '1=1'; $a = array(); if ($ym !== '') { $w .= ' AND substr(d.done_on, 1, 7) = ?'; $a[] = $ym; } if ($sid) { $w .= ' AND d.site_id = ?'; $a[] = $sid; } $ds = kt_look_rows($w, $a, 200); kt_begin('お店の目視', 'looks', kt_office() ? kt_a('CSV に書き出す', 'csv', array('t' => 'looks')) : '');
    echo '<p class="mut">お店の人が、下から見て変わりが無いかを確かめた記録です。看板会社の点検や、有資格者の点検の代わりにはなりません。</p>' . kt_filter('looks', $sid, $ym) . '<div class="card">' . kt_look_table($ds) . (count($ds) === 200 ? '<p class="mut">新しい 200 件までを出しています。建物か年月でしぼってください。</p>' : '') . '</div>'; kt_foot();
}
/** お店の目視を入れる・見る。まとめて「変わりなし」にするボタンは、わざと置いていない。 */
function kt_page_look(int $id): void
{
    $v0 = $id ? (kt_look_rows('d.id = ' . $id)[0] ?? null) : null; $s = $id && !$v0 ? null : kt_site($v0 ? (int)$v0['site_id'] : kt_get_i('site')); if (!$s) { kt_404($id ? '記録が見つかりません' : '建物・店が見つかりません'); return; } $sid = (int)$s['id']; $me = kt_me(); $src = kt_src(); $err = ''; $del = kt_post() && isset($_POST['del']);
    if (!$v0 && !kt_office() && !kt_shop()) { kt_404('目視を入れるのは、お店の人です', 403); return; } if (!$v0 && ($s['cend'] !== '' || $s['state'] !== 'use')) { kt_404('この建物の受け持ちは終わっています', 409); return; }
    if (kt_post() && $v0 && !kt_look_can($v0)) { kt_404('この記録は、看板会社の事務の人だけが直せます（お店の人が直せるのは、きのうまでの記録です）', 403); return; }
    $once = kt_once($src); $back = kt_u('site', array('id' => $sid)); $marks = $v0 ? kt_json($v0['marks']) : array(); $v = $v0 ?? array('done_on' => kt_today(), 'memo' => '', 'person' => $me['name']);
    if ($del && $v0) {
        if (!kt_office()) { kt_404('記録を消せるのは、看板会社の事務の人だけです', 403); return; } $fs = kt_all('SELECT * FROM finds WHERE src = ?', array('look:' . $id));
        if (array_filter($fs, 'kt_find_touched')) $err = 'この目視から作った異常に、やりとりの記録が入っているので消せません。';
        else { kt_tx(function () use ($id, $fs) { foreach ($fs as $f) kt_delete_find((int)$f['id']); kt_delete_files('look', $id); kt_exec('DELETE FROM looks WHERE id = ?', array($id)); }); kt_flash('記録を消しました。'); kt_go($back); return; }
    } elseif (kt_post()) {
        if (!$v0 && kt_one('SELECT id FROM looks WHERE once = ?', array($once))) { kt_flash('この記録は、もう保存されています。'); kt_go($back); return; }
        [$n, $err] = kt_read(kt_spec('look'), $_POST); [$m, $e] = kt_read_marks($sid, $_POST['mk'] ?? null); $n['person'] = kt_post_s('person', 60); if ($err === '') $err = $n['person'] === '' ? '見た人を入れてください。' : ($n['done_on'] > kt_today() ? '見た日が、今日より後になっています。' : $e);
        if ($err === '') {
            $n['marks'] = (string)json_encode((object)$m, JSON_UNESCAPED_UNICODE); $msg = '';
            if (!kt_write_once('looks', !$v0, $once, function () use (&$id, &$msg, $v0, $n, $sid, $once, $me) { if ($v0) kt_update('looks', $id, $n); else $id = kt_insert('looks', $n + array('site_id' => $sid, 'user_id' => (int)$me['id'], 'once' => $once)); $msg = kt_sync_look($id); })) { kt_flash('この記録は、もう保存されています。'); kt_go($back); return; }
            $fe = kt_save_files('look', $id, (int)$s['client_id']); $bad = count(array_filter($m, fn($x) => $x['m'] === 'bad')); kt_flash('目視を保存しました。' . ($fe !== '' ? '【写真】' . $fe . ' ' : '') . $msg . ($bad ? '落ちそう・倒れそうと思ったら、返事を待たずに下を空け、看板会社に電話してください。' : '')); kt_go($back); return;
        }
    }
    if ($src && !$del) {
        $v = kt_shown(kt_spec('look'), $src, $v); $v['person'] = is_string($src['person'] ?? null) ? mb_substr($src['person'], 0, 60) : $v['person']; $marks = array();
        foreach (is_array($src['mk'] ?? null) ? $src['mk'] : array() as $k => $x) if (is_array($x)) $marks[(int)$k] = array('m' => is_string($x['m'] ?? null) ? $x['m'] : '', 'p' => is_array($x['p'] ?? null) ? $x['p'] : array(), 't' => is_string($x['t'] ?? null) ? $x['t'] : '');
    }
    $can = !$v0 || kt_look_can($v0); $ts = array_values(array_filter(kt_items($sid), fn($t) => isset($marks[(int)$t['id']]) || ($t['state'] === 'use' && $can))); kt_begin(($can ? ($v0 ? 'お店の目視を直す' : 'お店の目視を入れる') : 'お店の目視の記録') . '　' . $s['name'], 'looks', $v0 ? '' : kt_a('用紙を印刷', 'print', array('f' => 'sheet', 'site' => $sid)), $err); echo kt_kept($src);
    if (!$can) { echo '<div class="card"><p><b>' . h($v['done_on']) . '</b>　見た人 ' . h($v['person']) . '</p>' . ($v['memo'] !== '' ? '<div class="info">' . h($v['memo']) . '</div>' : '') . kt_table(array('看板', '印'), array_map(fn($t) => array(kt_ilink($t), h(kt_mark_text($marks[(int)$t['id']]))), $ts), '') . '<h3>写真</h3>' . kt_files_block('look', $id) . '</div>'; kt_foot(); return; }
    $pts = kt_look_points(); echo '<div class="card"><details class="box" open><summary>見る所</summary><ul>'; foreach ($pts as $x) echo '<li><b>' . h($x[0]) . '</b>：' . h($x[1]) . '</li>'; echo '</ul><p class="mut">下から見るだけです。はしごに上る・看板を揺する・カバーを開けることはしません。</p></details><div class="info">印を付けない看板は「見ていない」と残り、変わりなしには数えません。落ちそう・倒れそうと思ったら、記録より先に、下を空けて看板会社に電話してください。</div>';
    echo '<form method="post" enctype="multipart/form-data" data-once>' . kt_csrf() . '<input type="hidden" name="once" value="' . h($once) . '">' . kt_fields(kt_spec('look'), $v) . '<label class="f" for="person">見た人 <span class="req">*</span></label><input type="text" id="person" name="person" value="' . h($v['person']) . '" style="max-width:320px;margin-bottom:12px">';
    foreach ($ts as $t) {
        $k = (int)$t['id']; $m = $marks[$k] ?? array('m' => ''); $op = kt_finds(0, $k);
        echo '<div class="it" data-item="' . $k . '"><b id="l_' . $k . '">' . h(kt_iname($t)) . ' <span class="mut">' . h($t['place']) . '</span> ' . kt_red_tag($k) . '</b>' . ($op ? '<p class="mut">まだ済んでいない異常：' . h(mb_strimwidth($op[0]['what'], 0, 90, '…')) . '</p>' : '') . '<div class="seg" style="grid-template-columns:repeat(3,minmax(0,1fr))" role="radiogroup" aria-labelledby="l_' . $k . '">';
        foreach (array('ok' => '変わりなし', 'bad' => '気になる', '' => '見ていない') as $x => $l) echo '<label><input type="radio" name="mk[' . $k . '][m]" value="' . $x . '" data-k="' . ($x ?: 'na') . '"' . (($m['m'] ?? '') === $x ? ' checked' : '') . '><span>' . $l . '</span></label>'; echo '</div><div class="more"' . (($m['m'] ?? '') === 'bad' ? '' : ' hidden') . '>';
        foreach ($pts as $pk => $x) echo '<label class="c"><input type="checkbox" name="mk[' . $k . '][p][]" value="' . $pk . '"' . (in_array($pk, $m['p'] ?? array(), true) ? ' checked' : '') . '> <span>' . h($x[0]) . '</span></label>'; echo '<textarea name="mk[' . $k . '][t]" aria-label="' . h($t['name']) . 'のようす" placeholder="どこが・どうなっているか">' . h($m['t'] ?? '') . '</textarea></div></div>';
    }
    echo kt_photo_field('例：右下の角') . '<p class="save bar" style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form>'; if ($v0) echo '<h3>付いている写真</h3>' . kt_files_block('look', $id) . (kt_office() ? '<form method="post" onsubmit="return confirm(\'この記録と写真を消します。元に戻せません。\')" style="margin-top:14px">' . kt_csrf() . '<button class="btn gray sm" name="del" value="1">この記録を消す</button></form>' : '');
    echo '</div>' . kt_shrink_js() . kt_once_js() . '<script>document.querySelectorAll(".it").forEach(function(d){d.addEventListener("change",function(e){if(e.target.type==="radio")d.querySelector(".more").hidden=e.target.value!=="bad"})})</script>'; kt_foot();
}

/* ----- 看板会社の点検 ----- */
function kt_can_edit(array $v): bool { return kt_office() || (!kt_shop() && $v['status'] === '' && (int)$v['user_id'] === (int)kt_me()['id'] && $v['done_on'] >= kt_add_days(kt_today(), -KT_EDIT_DAYS)); }
function kt_insp_table(array $vs, bool $who): string
{
    return kt_table(array_merge(array('点検した日'), $who ? array('看板') : array(), array('見立て', '気になる所', '点検した人')), array_map(function ($v) use ($who) {
        $t = $who ? kt_item((int)$v['item_id']) : null; $r = kt_result($v); $nt = kt_json($v['notes']); $nf = count(kt_files('insp', (int)$v['id'])); $d = '<b class="nw">' . h($v['done_on']) . '</b>'; $f = array(); foreach ($r['found'] as $k => $l) $f[] = $l . (isset($nt[$k]) ? '（' . mb_strimwidth($nt[$k], 0, 80, '…') . '）' : ''); $mu = fn(string $x) => $x !== '' ? '<br><span class="mut">' . h($x) . '</span>' : '';
        return array_merge(array((kt_can_edit($v) ? '<a href="' . h(kt_u('insp_edit', array('id' => $v['id']))) . '">' . $d . '</a>' : $d) . $mu(kt_insp_kinds()[$v['kind']][0] ?? '') . $mu(kt_ways()[$v['way']] ?? '') . ($v['status'] === 'draft' ? '<br>' . kt_tag('draft', 'AI の下書き') : '')), $who ? array(kt_ilink($t) . $mu($t['sname'])) : array(), array(kt_judge_tag($v['judge']) . ($v['next_on'] !== '' ? $mu('次 ' . $v['next_on']) : ''), h($r['text']) . $mu(implode('、', $f)) . ($nf && !kt_shop() ? $mu('写真 ' . $nf) : ''), h($v['person']) . $mu($v['qual']) . $mu($v['org'])));
    }, $vs), '点検の記録はまだありません。', true);
}
function kt_page_insps(): void
{
    $ym = kt_ym(kt_get_s('ym')); $sid = kt_get_i('site'); $w = '1=1'; $a = array(); if ($ym !== '') { $w .= ' AND substr(v.done_on, 1, 7) = ?'; $a[] = $ym; } if ($sid) { $w .= ' AND i.site_id = ?'; $a[] = $sid; } $vs = kt_all("SELECT v.* FROM insps v JOIN items i ON i.id = v.item_id WHERE $w ORDER BY v.done_on DESC, v.id DESC LIMIT 300", $a);
    kt_begin('点検の記録', 'insps', kt_office() ? kt_a('CSV に書き出す', 'csv', array('t' => 'insps')) : ''); echo kt_filter('insps', $sid, $ym) . '<div class="card">' . kt_insp_table($vs, true) . (count($vs) === 300 ? '<p class="mut">新しい 300 件までを出しています。建物か年月でしぼってください。</p>' : '') . '</div>'; kt_foot();
}
/** きょうの回りで、まだ点検していない看板。 */
function kt_walk_left(int $site, string $since, int $not = 0): array { return array_values(array_filter(kt_items($site, true), fn($t) => (int)$t['id'] !== $not && !kt_one("SELECT id FROM insps WHERE item_id = ? AND status = '' AND done_on >= ?", array((int)$t['id'], $since)))); }
function kt_page_walk(): void
{
    $s = kt_site(kt_get_i('site')); if (!$s) { kt_404('建物・店が見つかりません'); return; } $sid = (int)$s['id']; $since = kt_date(kt_get_s('since')) ?: kt_today(); $l = kt_walk_left($sid, $since); $all = kt_items($sid, true); $ids = array_column($l, 'id'); kt_begin('順に点検する　' . $s['name'], 'sites', kt_a('点検の用紙', 'print', array('f' => 'sheet', 'site' => $sid)));
    echo '<div class="card"><p>' . h($since) . ' からの点検：<b>' . (count($all) - count($l)) . '</b> / ' . count($all) . ' 枚</p>' . ($l ? '<p>' . kt_a('次の看板：' . kt_iname($l[0]), 'insp_edit', array('item' => $l[0]['id'], 'walk' => $since), 'btn') . '</p>' : ($all ? '<div class="ok-msg">この建物の看板は、ひととおり入れました。</div>' : '')) . '<form class="bar"><input type="hidden" name="p" value="walk"><input type="hidden" name="site" value="' . $sid . '"><label class="mut">この日からの点検を数える <input type="text" name="since" value="' . h($since) . '" style="width:150px"></label><button class="btn gray sm">変える</button></form></div>';
    echo kt_card('看板', kt_table(array('看板', '前の見立て', ''), array_map(function ($t) use ($ids, $since) { $v = kt_last_insp((int)$t['id']); return array(kt_ilink($t) . ' ' . kt_red_tag((int)$t['id']) . '<br><span class="mut">' . h($t['place']) . '</span>', $v ? kt_judge_tag($v['judge']) . '<br><span class="mut">' . h($v['done_on']) . '</span>' : kt_tag('unknown', 'まだ点検していない'), in_array($t['id'], $ids, true) ? kt_a('点検を入れる', 'insp_edit', array('item' => $t['id'], 'walk' => $since), 'btn sm') : kt_tag('ok', '入れた')); }, $all), '受け持っている看板はありません。', true)); kt_foot();
}
function kt_page_insp_edit(int $id): void
{
    $v0 = $id ? kt_get('insps', $id) : null; $t = $id && !$v0 ? null : kt_item($v0 ? (int)$v0['item_id'] : kt_get_i('item')); if (!$t) { kt_404($id ? '記録が見つかりません' : '看板が見つかりません'); return; } $iid = (int)$t['id']; $of = kt_office(); $err = ''; $draft = $v0 && $v0['status'] === 'draft'; $walk = kt_date(kt_get_s('walk')); $me = kt_me(); $src = kt_src(); $del = kt_post() && isset($_POST['del']);
    if ($v0 && !kt_can_edit($v0)) { kt_404('この記録は、事務の人だけが直せます（点検の担当が直せるのは、自分が入れた ' . KT_EDIT_DAYS . '日以内の記録です）', 403); return; } if (!$v0 && kt_off($t) !== '') { kt_404('この看板は「' . kt_off($t) . '」なので、点検を入れられません', 409); return; }
    $prev = kt_last_insp($iid, $id); $v = $v0 ?? array('done_on' => kt_today(), 'kind' => 'me', 'way' => '', 'person' => $me['name'], 'qual' => $me['qual'], 'checks' => '{}', 'notes' => '{}'); $once = kt_once($src); $back = kt_u('item', array('id' => $iid)); $sp = array_merge(kt_spec('insp'), kt_spec('insp2'));
    if ($del && $v0) {
        if (!$of) { kt_404('記録を消せるのは、事務の人だけです', 403); return; } $f = kt_all('SELECT * FROM finds WHERE src = ?', array('insp:' . $id));
        if (array_filter($f, 'kt_find_touched')) $err = 'この点検から作った異常に、やりとりの記録が入っているので消せません。';
        else { kt_tx(function () use ($id, $f) { foreach ($f as $x) kt_delete_find((int)$x['id']); kt_delete_files('insp', $id); kt_exec('DELETE FROM insps WHERE id = ?', array($id)); }); kt_flash('記録を消しました。'); kt_go($back); return; }
    } elseif (kt_post()) {
        if (!$v0 && kt_one('SELECT id FROM insps WHERE once = ?', array($once))) { kt_flash('この記録は、もう保存されています。'); kt_go($back); return; }
        [$n, $err] = kt_read($sp, $_POST); $n += kt_read_checks($_POST['ck'] ?? null, $_POST['nt'] ?? null); if ($err === '') $err = kt_check_insp($n, $t);
        if ($err === '') {
            $n['status'] = ''; if (!$v0 || $draft) $n['user_id'] = (int)$me['id']; $msg = '';
            if (!kt_write_once('insps', !$v0, $once, function () use (&$id, &$msg, $v0, $n, $iid, $once) { if ($v0) kt_update('insps', $id, $n); else $id = kt_insert('insps', $n + array('item_id' => $iid, 'once' => $once)); $msg = kt_sync_insp($id); })) { kt_flash('この記録は、もう保存されています。'); kt_go($back); return; }
            $fe = kt_save_files('insp', $id, (int)$t['client_id']); kt_flash(trim(kt_iname($t) . ' の点検を保存しました。' . kt_result(kt_get('insps', $id))['text'] . '。' . ($fe !== '' ? '【写真】' . $fe . ' ' : '') . $msg)); $to = $back;
            if ($walk !== '' && $n['judge'] !== 'hurry') { $l = kt_walk_left((int)$t['site_id'], $walk, $iid); $to = $l && isset($_POST['next']) ? kt_u('insp_edit', array('item' => $l[0]['id'], 'walk' => $walk)) : kt_u('walk', array('site' => $t['site_id'], 'since' => $walk)); } kt_go($to); return;
        }
    }
    if ($src && !$del) $v = kt_read_checks($src['ck'] ?? null, $src['nt'] ?? null) + kt_shown($sp, $src, $v); $ck = kt_json((string)$v['checks']); $nt = kt_json((string)$v['notes']); $pc = $prev ? kt_json((string)$prev['checks']) : array(); $pn = $prev ? kt_json((string)$prev['notes']) : array(); kt_head('点検の記録｜' . KT_NAME); kt_top('insps'); echo kt_msgs(kt_flash(), '') . kt_kept($src);
    echo '<p class="mut"><a href="' . h($back) . '">' . h($t['sname'] . '　' . kt_iname($t)) . '</a>　' . h($t['place']) . ($walk !== '' ? '　残り ' . count(kt_walk_left((int)$t['site_id'], $walk)) . ' 枚' : '') . '</p><div class="card"><h1>' . h(kt_iname($t)) . '　' . ($v0 ? '点検の記録を直す' : '点検を入れる') . '</h1>' . kt_msgs('', $err);
    if ($draft) echo '<div class="note">これは AI の下書き（' . h($v0['draft_by']) . '）です。中身を確かめて「確かめて記録にする」を押すまで、期限・報告・異常の一覧に入りません。</div>'; if ($t['own'] === 'own') echo '<div class="info">当社が作った・付けた看板です。直しをすすめるときは、根拠（写真・測った値・図面）を残し、ほかの会社にも頼めることをお客様に伝えます。悪い所が当社の作り方によるときも、そのまま書きます。報告書には、当社が付けた看板であることが載ります。</div>'; if ($t['note'] !== '') echo '<div class="note">社内のメモ：' . nl2br(h($t['note'])) . '</div>';
    [$np, $nw] = kt_need_pro($t); $rl = kt_rule((int)$t['rule_id']); echo '<div class="info">有資格者の点検：<b>' . array('yes' => '要る', 'no' => '要らない', 'unknown' => '未確認')[$np] . '</b>（' . h($nw) . '）' . ($rl && $rl['who'] !== '' ? '<br>点検できる人（' . h($rl['name']) . '）：' . h($rl['who']) : '') . ($rl && $rl['attach'] !== '' ? '<br>申請に付けるもの：' . h($rl['attach']) : '') . '<br>落ちるおそれを見たとき：' . ($t['hurry_rule'] !== '' ? nl2br(h($t['hurry_rule'])) : '決めごとが未入力です。下を空け、すぐお客様に電話します。') . '</div>'; if ($prev) echo '<div class="info">前の点検（' . h($prev['done_on']) . '）：' . h(kt_judges()[$prev['judge']][0] ?? '') . '・' . h(kt_result($prev)['text']) . ($prev['findings'] !== '' ? '<br>' . nl2br(h($prev['findings'])) : '') . '</div>';
    $op = kt_finds(0, $iid); if ($op) echo '<div class="note">まだ済んでいない異常：' . h(implode('／', array_map(fn($f) => mb_strimwidth($f['what'], 0, 80, '…'), $op))) . '</div>';
    echo '<form method="post" enctype="multipart/form-data" data-once>' . kt_csrf() . '<input type="hidden" name="once" value="' . h($once) . '">' . kt_fields(kt_spec('insp'), $v) . '<p class="mut" style="margin-top:10px">押していない項目は「未確認」のまま残り、良好には数えません。その看板に無い部分は「無い部分」を選びます。さびの深さや傾きの限度の数値は、この台帳に入っていません。</p>';
    $g = ''; foreach (kt_points() as $k => $x) {
        $cur = (string)($ck[$k] ?? ''); $pm = (string)($pc[$k] ?? ''); if ($x['g'] !== $g) { $g = $x['g']; echo '<h3 class="g">' . h($g) . '</h3>'; }
        echo '<div class="it" data-k="' . $k . '"><b id="l_' . $k . '">' . h($x['t']) . ' <span class="mut">' . h($x['ex']) . '</span></b>' . ($pm === 'fix' || $pm === 'watch' ? '<p class="mut">前の点検：' . h(kt_marks()[$pm][0]) . (isset($pn[$k]) ? '（' . h($pn[$k]) . '）' : '') . '</p>' : '') . '<div class="seg s6" role="radiogroup" aria-labelledby="l_' . $k . '">';
        foreach (kt_marks() as $m => $z) echo '<label><input type="radio" name="ck[' . $k . ']" value="' . $m . '" data-k="' . $z[1] . '"' . ($cur === (string)$m ? ' checked' : '') . '><span>' . $z[0] . '</span></label>';
        echo '</div><textarea name="nt[' . $k . ']" aria-label="' . h($x['t']) . 'のようす" placeholder="どこが・どのくらい（見られなかったときは理由）"' . (in_array($cur, array('watch', 'fix', 'nosee'), true) || isset($nt[$k]) ? '' : ' hidden') . '>' . h($nt[$k] ?? '') . '</textarea></div>';
    }
    echo kt_fields(kt_spec('insp2'), $v) . kt_photo_field('例：上のブラケット・右', true, true, $v0 ? '' : 'zen') . '<p class="mut">全景・表示面・取り付け部・気になる所を撮ります。種類ごとに、保存したあとも足せます。</p>' . '<p class="save bar" style="margin-top:14px">' . ($walk !== '' && !$v0 ? '<button class="btn" name="next" value="1">保存して次の看板へ</button><button class="btn gray" name="save" value="1">保存して一覧へ</button>' : '<button class="btn" name="save" value="1">' . ($draft ? '確かめて記録にする' : '保存する') . '</button>') . '</p></form>';
    if ($v0) echo '<h3>付いている写真</h3>' . kt_files_block('insp', $id) . ($of ? '<form method="post" onsubmit="return confirm(\'この記録と写真を消します。元に戻せません。\')" style="margin-top:14px">' . kt_csrf() . '<button class="btn gray sm" name="del" value="1">' . ($draft ? 'この下書きを捨てる' : 'この記録を消す') . '</button></form>' : '');
    echo '</div>' . kt_shrink_js() . kt_once_js() . '<script>document.querySelectorAll(".it").forEach(function(d){d.addEventListener("change",function(e){if(e.target.type!=="radio")return;var t=d.querySelector("textarea");t.hidden=!(["watch","fix","nosee"].indexOf(e.target.value)>=0||t.value!=="")})})</script>'; kt_foot();
}

/* ----- 異常と直し ----- */
function kt_find_table(array $a, bool $who): string
{
    $c = array('done' => 'ok', 'no' => 'gray'); $sf = kt_shop();
    return kt_table(array_merge($who ? array('看板') : array(), array('見つけた日', '異常・したこと', '進み具合', '')), array_map(function ($f) use ($who, $c, $sf) {
        $act = $sf ? ($f['state'] === 'told' ? kt_a('返事をする', 'find_reply', array('id' => $f['id']), 'btn sm') : '') : kt_a('開く', 'find_edit', array('id' => $f['id'])); $day = $f['state'] === 'done' ? $f['done_on'] : ($f['plan_on'] !== '' ? '予定 ' . $f['plan_on'] : ($f['told_on'] !== '' ? '伝えた ' . $f['told_on'] : '')); $doer = $f['doer'] !== '' ? '・' . ($sf && $f['doer'] === 'own' ? '点検をした会社' : kt_doers()[$f['doer']]) : '';
        return array_merge($who ? array(($f['item_id'] ? kt_ilink($f, 'item_id') : '<b>建物の全体</b>') . '<br><span class="mut">' . h($f['sname']) . '</span>') : array(), array('<span class="nw">' . h($f['found_on']) . '</span><br>' . '<span class="mut">' . h(kt_find_from()[$f['source']] ?? '') . '</span>' . ((int)$f['hurry'] ? '<br>' . (kt_find_red($f) ? kt_tag('over', '落ちるおそれ・手当てがまだ') : kt_tag('near', '落ちるおそれ・手当て済み')) : ''), h(mb_strimwidth($f['what'], 0, 160, '…')) . ($f['fix'] !== '' || $doer !== '' ? '<br><span class="mut">' . h((kt_fix_kinds()[$f['fix']] ?? '直し方は未定') . $doer) . '</span>' : '') . ($f['result'] !== '' ? '<br><span class="mut">結果：' . h(mb_strimwidth($f['result'], 0, 160, '…')) . '</span>' : ''), kt_tag($c[$f['state']] ?? 'near', $sf && $f['state'] === 'plan' ? '看板会社が確かめ中' : (kt_find_states()[$f['state']] ?? '')) . '<br><span class="mut nw">' . h($day) . '</span>', $act));
    }, $a), '異常の記録はありません。', true);
}
function kt_page_finds(): void
{
    $all = kt_get_s('all') === '1'; $a = kt_finds(kt_get_i('site'), 0, !$all); kt_begin('異常と直し', 'finds', (kt_shop() ? kt_a('異常を連絡する', 'find_new', array(), 'btn sm') : '') . kt_a($all ? '済んでいないものだけ' : '済んだものも出す', 'finds', $all ? array() : array('all' => 1)) . (kt_office() ? kt_a('CSV に書き出す', 'csv', array('t' => 'finds')) : '')); echo '<div class="card">' . kt_find_table(array_slice($a, 0, 300), true) . (count($a) > 300 ? '<p class="mut">300 件までを出しています。</p>' : '') . '</div>'; kt_foot();
}
function kt_page_find_edit(int $id): void
{
    $w0 = $id ? kt_find($id) : null; $iid = $w0 ? (int)$w0['item_id'] : kt_get_i('item'); $t = $iid ? kt_item($iid) : null; $s = $id && !$w0 ? null : kt_site($w0 ? (int)$w0['site_id'] : ($t ? (int)$t['site_id'] : kt_get_i('site'))); if (!$s || ($iid && !$t)) { kt_404('看板か記録が見つかりません'); return; } $draft = $w0 && $w0['status'] === 'draft'; if ($draft && !kt_office()) { kt_404('AI の下書きは、事務の人が確かめます', 403); return; }
    $v = $w0 ?? array('state' => 'plan', 'found_on' => kt_today(), 'source' => ''); $err = ''; $sp = kt_spec('find'); $src = kt_src(); $once = kt_once($src); $back = $t ? kt_u('item', array('id' => $iid)) : kt_u('site', array('id' => $s['id']));
    if (kt_post() && isset($_POST['del']) && $w0) { if (!kt_office()) { kt_404('記録を消せるのは、事務の人だけです', 403); return; } kt_log((int)$s['client_id'], '異常の行を消した：' . $w0['what']); kt_delete_find($id); kt_flash('消しました。'); kt_go($back); return; }
    if (kt_post()) {
        if (!$w0 && kt_one('SELECT id FROM finds WHERE once = ?', array($once))) { kt_flash('もう保存されています。'); kt_go($back); return; } [$n, $err] = kt_read($sp, $_POST); if ($err === '') $err = kt_check_find($n);
        if ($err === '') {
            $n['status'] = ''; if (!kt_write_once('finds', !$w0, $once, function () use (&$id, $w0, $n, $s, $iid, $once) { if ($w0) kt_update('finds', $id, $n); else $id = kt_insert('finds', $n + array('site_id' => (int)$s['id'], 'item_id' => $iid ?: null, 'person' => kt_me()['name'], 'once' => $once)); })) { kt_flash('もう保存されています。'); kt_go($back); return; }
            $fe = kt_save_files('find', $id, (int)$s['client_id']); $w1 = kt_get('finds', $id); kt_flash('保存しました。' . ($fe !== '' ? '【ファイル】' . $fe : '') . (kt_find_red($w1) ? '落ちるおそれの手当てが、まだ入っていません。下を空け、した手当てを書いてください。' : '') . ($n['state'] === 'done' && $n['fix'] === 'tekkyo' && $t && $t['state'] === 'use' ? '看板の状態がまだ「ある」です。「直す」で「撤去した」にし、除却の届けが要るかを窓口で確かめてください。' : '')); kt_go($back); return;
        }
    }
    $v = kt_shown($sp, $src, $v); kt_begin($w0 ? '異常と直しの記録' : '異常を足す', 'finds', '', $err); echo kt_kept($src) . '<p class="mut"><a href="' . h($back) . '">' . h($s['name'] . '　' . ($t ? kt_iname($t) : '建物の全体')) . '</a>　' . ($t && $t['own'] === 'own' ? kt_tag('gray', '当社が作った・付けた') : '') . ($w0 && $w0['person'] !== '' ? '　見つけた人 ' . h($w0['person']) : '') . '</p><div class="card">' . ($draft ? '<div class="note">これは AI の下書き（' . h($w0['draft_by']) . '）です。中身を確かめて「確かめて記録にする」を押すまで、異常の一覧に入りません。</div>' : '');
    if ($v['source'] === 'call') echo '<div class="note">連絡してくれた人の名前や電話番号は、ここに書きません（報告書とお客様の画面に出ます）。</div>';
    echo '<form method="post" enctype="multipart/form-data" data-once>' . kt_csrf() . '<input type="hidden" name="once" value="' . h($once) . '">' . kt_fields($sp, $v) . kt_photo_field('例：締め直したボルト', true) . '<p style="margin-top:14px"><button class="btn" name="save" value="1">' . ($draft ? '確かめて記録にする' : '保存する') . '</button></p></form>';
    if ($w0) echo '<h3>付いているファイル</h3>' . kt_files_block('find', $id) . (kt_office() ? '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。\')" style="margin-top:12px">' . kt_csrf() . '<button class="btn gray sm" name="del" value="1">' . ($draft ? 'この下書きを捨てる' : 'この行を消す') . '</button></form>' : ''); echo '</div>' . kt_shrink_js() . kt_once_js(); kt_foot();
}
/** お店の人が、目視とは別に異常を連絡する（通行人から言われた・強風のあとなど）。 */
function kt_page_find_new(): void
{
    if (!kt_shop()) { kt_404('異常は、看板の画面の「異常を足す」から入れてください', 403); return; } $ts = kt_items(0, true); $err = ''; $src = kt_src(); $once = kt_once($src); $o = array('' => '（選ぶ）'); foreach (kt_site_rows(KT_LIVE) as $s) { $o['s' . $s['id']] = $s['name'] . '：建物の全体'; foreach ($ts as $t) if ((int)$t['site_id'] === (int)$s['id']) $o['i' . $t['id']] = $s['name'] . '：' . kt_iname($t); }
    $f = array_column(kt_spec('find'), null, 'k'); $f['source']['o'] = array_intersect_key($f['source']['o'], array_flip(array('look', 'call', 'storm', 'other', ''))); $sp = array(array('k' => 'at', 'l' => 'どの看板か', 't' => 'select', 'o' => $o, 'req' => 1, 'w' => 1), $f['found_on'], $f['source'], $f['what']); $v = array('at' => kt_get_i('item') ? 'i' . kt_get_i('item') : '', 'found_on' => kt_today());
    if (kt_post()) {
        if (kt_one('SELECT id FROM finds WHERE once = ?', array($once))) { kt_flash('もう届いています。'); kt_go(kt_u('finds')); return; } [$n, $err] = kt_read($sp, $_POST); if ($err === '' && $n['found_on'] > kt_today()) $err = '日付が、今日より後になっています。';
        if ($err === '') {
            $at = $n['at']; unset($n['at']); $k = (int)substr($at, 1); $t = $at[0] === 'i' ? kt_item($k) : null; $id = 0;
            if (!kt_write_once('finds', true, $once, function () use (&$id, $n, $t, $k, $once) { $id = kt_insert('finds', $n + array('site_id' => $t ? (int)$t['site_id'] : $k, 'item_id' => $t ? $k : null, 'state' => 'plan', 'person' => kt_me()['name'], 'once' => $once, 'open_ok' => 1)); })) { kt_flash('もう届いています。'); kt_go(kt_u('finds')); return; }
            $fe = kt_save_files('find', $id, kt_scope()); kt_flash('看板会社に伝わりました。' . ($fe !== '' ? '【写真】' . $fe : '') . '落ちそう・倒れそうと思ったら、返事を待たずに下を空け、看板会社に電話してください。'); kt_go(kt_u('finds')); return;
        }
    }
    kt_begin('異常を連絡する', 'finds', '', $err); echo kt_kept($src) . '<div class="card"><form method="post" enctype="multipart/form-data" data-once>' . kt_csrf() . '<input type="hidden" name="once" value="' . h($once) . '">' . kt_fields($sp, kt_shown($sp, $src, $v)) . kt_photo_field('例：右下の角', false, false, 'ijo') . '<p style="margin-top:14px"><button class="btn" name="save" value="1">連絡する</button></p></form></div>' . kt_shrink_js() . kt_once_js(); kt_foot();
}
/** お客様の返事。直すか・どこに頼むかを決めるのはお客様。 */
function kt_page_find_reply(int $id): void
{
    $f = kt_find($id); if (!$f || $f['status'] !== '') { kt_404('異常の記録が見つかりません'); return; } if (!kt_shop()) { kt_404('お客様の返事は、お店の人が入れます', 403); return; } if ($f['state'] !== 'told') { kt_404('いまは返事を待っている異常ではありません', 409); return; } $t = $f['item_id'] ? kt_item((int)$f['item_id']) : null; $err = ''; $src = kt_src();
    $sp = array(array('k' => 'ans', 'l' => '返事', 't' => 'select', 'req' => 1, 'o' => array('' => '（選ぶ）', 'shop' => '直す：自分たちで行う', 'own' => '直す：看板会社に頼む', 'other' => '直す：ほかの会社に頼む・見積もりを取る', 'watch' => '様子を見る', 'no' => '直さない'), 'w' => 2), array('k' => 'plan_on', 'l' => '予定の日（決まっていれば）', 't' => 'date', 'w' => 2), array('k' => 'text', 'l' => 'ひとこと（直さないときは理由）', 't' => 'textarea', 'w' => 1));
    if (kt_post()) {
        [$n, $err] = kt_read($sp, $_POST); if ($err === '' && $n['ans'] === 'no' && $n['text'] === '') $err = '直さないときは、理由を書いてください。';
        if ($err === '') { $r = kt_me()['name'] . '（' . kt_today() . '）：' . $sp[0]['o'][$n['ans']] . ($n['text'] !== '' ? ' ' . $n['text'] : ''); $d = isset(kt_doers()[$n['ans']]); kt_update('finds', $id, array('reply' => mb_substr($r, 0, 600), 'state' => $d ? 'ok' : $n['ans'], 'plan_on' => $n['plan_on'] ?: $f['plan_on']) + ($d ? array('doer' => $n['ans']) : array())); kt_log(kt_scope(), '異常への返事：' . $r); kt_flash('返事を伝えました。'); kt_go(kt_u('finds')); return; }
    }
    kt_begin('異常への返事', 'finds', '', $err); echo kt_kept($src) . '<div class="card"><p><b>' . h(kt_site((int)$f['site_id'])['name'] . '　' . ($t ? kt_iname($t) : '建物の全体')) . '</b>（' . h($f['found_on']) . '）</p><p>' . nl2br(h($f['what'])) . '</p>' . ($f['basis'] !== '' ? '<p class="mut">直しが要ると考えた根拠：' . nl2br(h($f['basis'])) . '</p>' : '') . '<div class="info">' . ($t && $t['own'] === 'own' ? 'この看板は、点検をした会社が作った・付けたものです。直しは、ほかの会社にも頼めます。見積もりを比べてから決めてもかまいません。' : '直しは、点検をした会社のほかにも頼めます。') . '</div><form method="post">' . kt_csrf() . kt_fields($sp, kt_shown($sp, $src, array())) . '<p style="margin-top:14px"><button class="btn" name="save" value="1">返事をする</button></p></form><h3>写真</h3>' . kt_files_block('find', $id) . '</div>'; kt_foot();
}

/* ----- 報告書 ----- */
function kt_page_report(): void
{
    if (kt_shop()) {
        $a = kt_all("SELECT r.*, s.name sname FROM reports r JOIN sites s ON s.id = r.site_id JOIN clients c ON c.id = s.client_id WHERE r.sent_on <> ''" . kt_sc() . ' ORDER BY r.sent_on DESC, r.id DESC'); kt_begin('届いた報告書', 'report');
        echo '<div class="card">' . kt_table(array('建物・店', '期間', '届いた日', ''), array_map(fn($r) => array('<b>' . h($r['sname']) . '</b>', h($r['d_from'] . ' 〜 ' . $r['d_to']), h($r['sent_on']), kt_a('開く', 'print', array('f' => 'report', 'site' => $r['site_id'], 'from' => $r['d_from'], 'to' => $r['d_to']), 'btn sm')), $a), '届いた報告書はまだありません。', true) . '<p class="mut">報告書は、開いた時の記録から作ります。渡された時の中身を残すときは、印刷の画面から PDF に保存してください。</p></div>'; kt_foot(); return;
    }
    $s = kt_site(kt_get_i('site')); $err = '';
    if (!$s) {
        kt_begin('報告書', 'report'); echo '<div class="card"><p>建物・店を選びます。</p>' . kt_table(array('建物・店', '最後の点検', '最後に送った報告', ''), array_map(function ($x) { $m = kt_one("SELECT MAX(v.done_on) d FROM insps v JOIN items i ON i.id = v.item_id WHERE i.site_id = ? AND v.status = ''", array((int)$x['id'])); $r = kt_one('SELECT MAX(sent_on) d FROM reports WHERE site_id = ?', array((int)$x['id'])); return array('<b>' . h($x['name']) . '</b><br><span class="mut">' . h($x['cname']) . '</span>', h((string)($m['d'] ?? '')) ?: '—', h((string)($r['d'] ?? '')) ?: '—', kt_a('報告書を作る', 'report', array('site' => $x['id']), 'btn sm')); }, kt_site_rows()), '建物はまだありません。', true) . '</div>'; kt_foot(); return;
    }
    $sid = (int)$s['id']; [$f, $to] = kt_report_range($sid); $q = array('site' => $sid, 'from' => $f, 'to' => $to); $m = kt_report_data($sid, $f, $to); $r = $m['report']; $cm = (string)($r['comment'] ?? ''); $df = (string)($r['draft'] ?? ''); $sent = (string)($r['sent_on'] ?? ''); $src = kt_src();
    if (kt_post()) {
        $t = kt_post_s('comment', 4000);
        if (isset($_POST['drop'])) { kt_report_save($sid, $f, $to, array('draft' => '', 'draft_by' => '')); kt_flash('下書きを捨てました。'); }
        elseif (isset($_POST['sent'])) { $x = kt_post_s('sent_on'); $d = kt_date($x); if ($x !== '' && ($d === '' || $d > kt_today() || $d < $f)) $err = '送った日「' . mb_substr($x, 0, 30) . '」は、報告の期間の始まりから今日までの日付で入れてください。'; else { kt_report_save($sid, $f, $to, array('sent_on' => $d)); kt_flash($d !== '' ? '送った日を保存しました。お店の人の「届いた報告書」に出ます。' : '送った日を消しました。お店の人には出ません。'); } }
        else { $err = kt_guard(array('まとめ' => $t), isset($_POST['open_ok'])); if ($err === '') { kt_report_save($sid, $f, $to, array('comment' => $t) + (isset($_POST['adopt']) ? array('draft' => '', 'draft_by' => '') : array())); kt_flash(isset($_POST['adopt']) ? '下書きを確かめて、報告書のまとめにしました。' : 'まとめを保存しました。'); } elseif (isset($_POST['adopt'])) $df = $t; else $cm = $t; }
        if ($err === '') { kt_go(kt_u('report', $q)); return; }
    } elseif ($src && is_string($src['comment'] ?? null)) $cm = mb_substr($src['comment'], 0, 4000);
    kt_begin('報告書　' . $s['name'], 'report', kt_a('報告書を印刷する', 'print', array('f' => 'report') + $q, 'btn sm'), $err); $ok = '<label class="c"><input type="checkbox" name="open_ok" value="1"> <span>「安全です」「落ちません」などの約束になる言葉を読み直した</span></label>';
    echo kt_kept($src) . '<form class="bar noprint"><input type="hidden" name="p" value="report"><input type="hidden" name="site" value="' . $sid . '"><label class="mut">期間 <input type="text" name="from" value="' . h($f) . '" style="width:140px" aria-label="期間の始まり"></label><span>〜</span><input type="text" name="to" value="' . h($to) . '" style="width:140px" aria-label="期間の終わり"><button class="btn sm">見る</button></form>';
    $j = array(); foreach ($m['judge'] as $k => $n) if ($n) $j[] = kt_judge_tag($k) . ' ' . $n . ' 枚'; $nt = count(array_filter($m['items'], fn($x) => !$x['v'] && $x['t']['state'] === 'use'));
    echo kt_card('この期間の中身', '<p>点検した看板 <b>' . $m['seen'] . ' 枚</b>' . ($m['own'] ? '（うち当社が作った・付けた看板 ' . $m['own'] . ' 枚）' : '') . ($nt ? '　' . kt_tag('unknown', 'この期間に点検していない看板 ' . $nt . ' 枚') : '') . '　お店の目視 ' . $m['looks'] . ' 回</p><p>' . (implode('　', $j) ?: 'この期間の点検の記録はありません。') . '</p>' . ($m['blank'] ? '<p class="mut">未確認・見られなかった項目が、のべ ' . $m['blank'] . ' あります（報告書にもそう出ます）。</p>' : ''));
    if ($df !== '') echo kt_card('AI の下書き', '<div class="note">' . h($r['draft_by'] ?? '') . ' の下書きです。確かめて直し、押すまで報告書に入りません。</div><form method="post">' . kt_csrf() . '<textarea name="comment" aria-label="AI の下書き" style="min-height:120px">' . h($df) . '</textarea>' . $ok . '<p class="bar" style="margin-top:8px"><button class="btn sm" name="adopt" value="1">確かめて報告書に入れる</button><button class="btn gray sm" name="drop" value="1">捨てる</button></p></form>');
    echo kt_card('まとめと送った日', '<form method="post">' . kt_csrf() . '<label class="f" for="cm">お客様へのまとめ（報告書のはじめに載ります）</label><textarea id="cm" name="comment" style="min-height:110px">' . h($cm) . '</textarea>' . $ok . '<p style="margin-top:8px"><button class="btn sm" name="save" value="1">保存する</button></p></form><form method="post" class="bar">' . kt_csrf() . '<label class="mut">送った日 <input type="text" name="sent_on" value="' . h($sent) . '" placeholder="' . h(kt_today()) . '" style="width:140px"></label><button class="btn gray sm" name="sent" value="1">送った日を保存</button><span class="mut">保存すると、お店の人が開けるようになります。</span></form>');
    echo kt_card('看板ごとの中身', kt_table(array('看板', '見立て', '気になる所', 'お店の目視', '載る写真'), array_map(fn($x) => array(kt_ilink($x['t']), $x['v'] ? kt_judge_tag($x['v']['judge']) : ($x['t']['state'] === 'use' ? kt_tag('unknown', '点検していない') : kt_tag('gray', kt_item_states()[$x['t']['state']])), $x['v'] ? h(implode('、', $x['r']['found']) ?: $x['r']['text']) : '—', $x['look_n'] ? $x['look_n'] . ' 回' . ($x['look_bad'] ? '（気になる ' . $x['look_bad'] . '）' : '') : '—', $x['v'] ? count(kt_files('insp', (int)$x['v']['id'], true)) . ' 枚' : '—'), $m['items']), '看板はまだありません。', true)); kt_foot();
}
