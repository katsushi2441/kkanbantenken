<?php
/**
 * 看板点検台帳（kkanbantenken）
 *
 * 看板会社が、お客様（店・ビル）の看板を1枚ずつ台帳にし、許可の番号と期限、点検の記録、異常と直し、お客様へ出す報告書、許可の更新の前にそろえるものを1つにまとめる。
 * 許可の期間・点検が要る看板・点検できる人は自治体で違うので、自治体ごとの決まりの表に人が入れた値で期限を出す。
 * 記録は、点検した人が見た範囲をそのまま残す。看板が落ちないことの証明でも、条例に合っていることの判定でもない。
 *
 *   ?p=           ホーム          ?p=sites 建物と看板   ?p=site&id=    ?p=item&id= 看板    ?p=permits 許可の期限   ?p=permit_edit   ?p=renew&id= 更新の準備
 *   ?p=insp_edit&item=／&id= 点検   ?p=insps   ?p=walk&site= 順に点検する   ?p=look&site=／&id= お店の目視   ?p=looks   ?p=finds／find_edit／find_new／find_reply 異常と直し
 *   ?p=due 点検の期限   ?p=rules／rule_edit 自治体の決まり   ?p=seido 決まりと出どころ   ?p=stats   ?p=report&site=   ?p=clients／client／client_end（契約の終わり・書き出し・消去）   ?p=users
 *
 * 入る人は1人ずつ登録する（事務・点検の担当・お店の人）。お店の人に見えるのは、自分の会社の分だけ。
 *
 * 置くもの: kkanbantenken.php / _lib / _core / _rec / _seido / _print / kkanbantenken-mascot.png / kkanbantenken_config.php
 * データ : kkanbantenken_data/（SQLite と写真・PDF。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring・GD
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
define('KT_HOME', PHP_SAPI === 'cli' && !getenv('KT_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
require __DIR__ . '/kkanbantenken_seido.php';
require __DIR__ . '/kkanbantenken_lib.php';
require __DIR__ . '/kkanbantenken_core.php';
require __DIR__ . '/kkanbantenken_rec.php';
require __DIR__ . '/kkanbantenken_print.php';
if (is_file(KT_HOME . '/kkanbantenken_config.php')) require KT_HOME . '/kkanbantenken_config.php';
function kt_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
kt_def('KT_ORG_NAME', '株式会社サンプル看板');       // 画面と報告書に出す会社の名前
kt_def('KT_ORG_TEL', '');                            // 報告書に出す電話番号
kt_def('KT_ORG_NOTE', '');                           // 報告書に出す屋外広告業の登録番号・資格など（書いたとおりに出す）
kt_def('KT_SETUP_PASS', '');                         // 最初の1人を登録するときだけ使う合言葉（空のままでは登録できない）
kt_def('KT_DATA_DIR', KT_HOME . '/kkanbantenken_data');
kt_def('KT_DEMO', false);                            // デモ（訪問者ごとに別のデータを作り、2日で消す）
kt_def('KT_API_TOKEN', '');                          // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
kt_def('KT_FILE_MAX_MB', 10);
kt_def('KT_BRAND_COLOR', '#2b5fb3');
const KT_EDIT_DAYS = 7;                              // 点検の担当が、自分の点検を直せる日数（それより前は事務が直す）
const KT_PASS_MIN = 10;                              // 合言葉の最低の文字数

/* ================= 入口 ================= */
/** 役割ごとに開ける画面。ここに無い画面は、サーバー側で断る。 */
function kt_role_pages(string $r): array
{
    $all = array('', 'sites', 'site', 'item', 'looks', 'look', 'finds', 'file', 'print', 'seido', 'role', 'password', 'logout');
    if ($r === 'tech') return array_merge($all, array('walk', 'insps', 'insp_edit', 'find_edit', 'file_add', 'rules'));
    return $r === 'shop' ? array_merge($all, array('find_new', 'find_reply', 'report', 'permits')) : array();
}
if (PHP_SAPI !== 'cli' || getenv('KT_WEB_TEST')) {
    if (($_GET['api'] ?? '') === 'mcp') { kt_api_mcp(); exit; }
    kt_session_start();
    $p = kt_get_s('p'); $id = kt_get_i('id');
    if ($p === 'login' || !kt_in()) { kt_page_login(); exit; }
    if (kt_post() && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { kt_404('送った写真が大きすぎて、受け取れませんでした。枚数を減らして、もう一度送ってください（記録は保存されていません）', 413); exit; }
    if (kt_post() && !kt_csrf_ok()) {   // 別の画面で入り直したあとに、開いたままの画面から送られた。書いた内容は捨てずに、欄へ戻す
        $k = kt_keep_pack(); if ($k !== '') { $b = kt_back((string)($_SERVER['QUERY_STRING'] ?? '')); kt_keep_set($b, $k); kt_go(kt_self() . '?' . $b); exit; }
        kt_404('画面が古くなっています。前の画面を開き直して、もう一度送ってください', 400); exit;
    }
    $pages = array('' => 'home') + array_combine($x = array('clients', 'client', 'client_edit', 'client_end', 'export', 'sites', 'site', 'site_edit', 'item', 'item_edit', 'permits', 'permit_edit', 'renew', 'rules', 'rule_edit', 'looks', 'look', 'walk', 'insps', 'insp_edit', 'finds', 'find_edit', 'find_new', 'find_reply', 'due', 'stats', 'report', 'users', 'user_edit', 'password', 'import', 'csv', 'print', 'file', 'file_edit', 'file_add', 'settings', 'seido', 'role', 'logout'), $x);
    if (!isset($pages[$p]) || ($p === 'role' && !KT_DEMO) || (KT_DEMO && in_array($p, array('user_edit', 'password', 'logout'), true))) kt_404();
    elseif (!kt_office() && !in_array($p, kt_role_pages(kt_me()['role']), true)) kt_404(kt_shop() ? 'この画面は、看板会社の人だけが開けます' : 'この画面は、事務の人だけが開けます', 403);
    else ('kt_page_' . $pages[$p])($id);
    exit;
}

/* ----- 入る・出る ----- */
function kt_page_role(): void { if (kt_post()) { $r = is_string($_POST['role'] ?? null) ? $_POST['role'] : ''; $_SESSION['kt_demo_role'] = isset(kt_roles()[$r]) ? $r : 'office'; } kt_go(kt_u()); }
function kt_page_logout(): void { if (kt_post()) { $_SESSION = array(); session_regenerate_id(true); } kt_go(kt_u()); }
/** ログイン。使う人がまだ1人もいないときだけ、設定の合言葉で最初の事務の人を登録する。入力の途中で切れたときは、書いた内容を持ったまま入り直せる。 */
function kt_page_login(): void
{
    if (KT_DEMO) { kt_go(kt_u()); return; }
    $err = ''; $first = kt_count('SELECT COUNT(*) FROM users') === 0; $login = kt_post_s('login', 40); $name = kt_post_s('name', 60); $pass = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : ''; $keep = ''; $back = '';
    if (kt_post() && !isset($_POST['enter'])) {
        http_response_code(401); $keep = kt_keep_pack(); $back = kt_back((string)($_SERVER['QUERY_STRING'] ?? ''));
        $err = $keep !== '' ? '入り直しが必要です。書いた内容は、この画面が預かっています。入ると、元の画面に戻して見せます（写真は選び直してください）。' : '入り直しが必要です。送った内容は保存されていません（使う人の停止・合言葉の変更・時間切れのときに出ます）。';
    } elseif (kt_post()) {
        $keep = is_string($_POST['keep'] ?? null) && strlen($_POST['keep']) < 400000 && kt_same_origin() ? $_POST['keep'] : ''; $back = kt_back(is_string($_POST['back'] ?? null) ? $_POST['back'] : '');
        $in = function (array $u) use ($keep, $back): void { kt_enter($u); if ($keep !== '') kt_keep_set($back, $keep); };
        if (!kt_gate('login_fail.json', $first ? '' : $login)) { http_response_code(429); $err = '間違いが続いたため、しばらく止めています。10分ほどたってから入ってください。'; }
        elseif ($first) {
            if (KT_SETUP_PASS === '') $err = '最初の登録の合言葉（KT_SETUP_PASS）が設定されていません。kkanbantenken_config.php に書いてください。';
            elseif (!hash_equals((string)KT_SETUP_PASS, is_string($_POST['setup'] ?? null) ? $_POST['setup'] : '')) { $err = '最初の登録の合言葉が違います。'; usleep(400000); }
            elseif (!preg_match('/^[A-Za-z0-9._@-]{2,40}$/', $login) || $name === '') $err = '入るときの名前（半角の英数字 2文字以上）と、表示する名前を入れてください。';
            elseif (($e = kt_pass_check($pass, $login)) !== '') $err = $e;
            else {
                kt_exec("INSERT INTO users (login, name, role, hash, stamp, created_at, updated_at) SELECT ?, ?, 'office', ?, ?, ?, ? WHERE NOT EXISTS (SELECT 1 FROM users)", array($login, $name, password_hash($pass, PASSWORD_DEFAULT), kt_new_stamp(), kt_now(), kt_now())); $u = kt_one('SELECT * FROM users WHERE login = ?', array($login));
                if ($u && password_verify($pass, $u['hash'])) { kt_gate('login_fail.json', '', true); $in($u); kt_flash('最初の人を登録しました。KT_SETUP_PASS は、もう使いません。設定ファイルから消してかまいません。'); kt_go(kt_u()); return; } $err = 'もう登録されています。入り直してください。';
            }
        } else {
            $u = kt_one('SELECT * FROM users WHERE login = ? COLLATE NOCASE', array($login)); $ok = password_verify($pass, $u['hash'] ?? '$2y$10$abcdefghijklmnopqrstuuW5p4y0G5C1xqGq9N0S7b0m2QkL5xj6K') && $u;   // 名前が無いときも同じだけ計算する
            if ($ok && (int)$u['active'] === 1 && kt_client_ok($u)) {
                kt_gate('login_fail.json', $login, true); if (password_needs_rehash($u['hash'], PASSWORD_DEFAULT)) { $u['hash'] = password_hash($pass, PASSWORD_DEFAULT); kt_exec('UPDATE users SET hash = ? WHERE id = ?', array($u['hash'], (int)$u['id'])); }
                kt_exec('UPDATE users SET last_at = ? WHERE id = ?', array(kt_now(), (int)$u['id'])); $in($u); kt_go($keep !== '' && $back !== '' ? kt_self() . '?' . $back : kt_u()); return;
            }
            $err = '名前か合言葉が違うか、いまは使えない人です。'; usleep(400000);
        }
    }
    kt_head(($first ? '最初の登録' : 'ログイン') . '｜' . KT_NAME); kt_top('login');
    echo '<div class="card" style="max-width:460px;margin:30px auto"><h1>' . ($first ? '最初の人を登録する' : 'ログイン') . '</h1>' . kt_msgs('', $err) . '<form method="post" action="' . h(kt_u('login')) . '">' . ($keep !== '' ? '<input type="hidden" name="keep" value="' . h($keep) . '"><input type="hidden" name="back" value="' . h($back) . '">' : '') . ($first ? '<p class="mut">まだ誰も登録されていません。設定ファイルの KT_SETUP_PASS を入れて、事務の人を1人登録します。</p><label class="f" for="setup">最初の登録の合言葉（KT_SETUP_PASS）</label><input type="password" id="setup" name="setup" autocomplete="off"><label class="f" for="name">表示する名前</label><input type="text" id="name" name="name" value="' . h($name) . '">' : '')
       . '<label class="f" for="login">入るときの名前</label><input type="text" id="login" name="login" value="' . h($login) . '" autocomplete="username" autocapitalize="none"><label class="f" for="pass">合言葉' . ($first ? '（' . KT_PASS_MIN . '文字以上）' : '') . '</label><input type="password" id="pass" name="pass" autocomplete="' . ($first ? 'new' : 'current') . '-password"><p style="margin-top:12px"><button class="btn" name="enter" value="1">' . ($first ? '登録して入る' : '入る') . '</button></p></form></div>'; kt_foot();
}

/* ----- 使う人 ----- */
function kt_page_users(): void
{
    $cn = array_column(kt_all('SELECT id, name, end_on FROM clients'), null, 'id'); kt_begin('使う人', 'x', KT_DEMO ? '' : kt_a('人を足す', 'user_edit', array(), 'btn sm'));
    echo '<div class="card">' . kt_table(array('名前', '入るときの名前', '役割', 'いま', '最後に入った時', ''), array_map(function ($u) use ($cn) {
        $c = $cn[(int)$u['client_id']] ?? null;
        return array('<b>' . h($u['name']) . '</b>' . ($u['qual'] !== '' ? '<br><span class="mut">' . h($u['qual']) . '</span>' : ''), h($u['login']), h(kt_roles()[$u['role']]) . ($c ? '<br><span class="mut">' . h($c['name']) . '</span>' : ''), (int)$u['active'] ? ($c && $c['end_on'] !== '' ? kt_tag('gray', '受け持ちが終わり、入れない') : kt_tag('ok', '使える')) : kt_tag('gray', '停止'), h(substr($u['last_at'], 0, 16)) ?: '—', KT_DEMO ? '' : kt_a('直す・停止する', 'user_edit', array('id' => $u['id'])));
    }, kt_all("SELECT * FROM users ORDER BY active DESC, CASE role WHEN 'office' THEN 0 WHEN 'tech' THEN 1 ELSE 2 END, id")), 'まだいません。', true)
       . '<p class="mut">停止した人、合言葉や役割を変えた人は、開いたままの画面でも次の操作から入り直しになります。</p><p class="mut">事務は全部の画面、点検の担当は点検と異常の記録、お店の人は自分の会社の看板の目視・異常の連絡と返事・許可の期限・届いた報告書を見ることができます。</p></div>'; kt_foot();
}
function kt_page_user_edit(int $id): void
{
    $u = $id ? kt_get('users', $id) : array('login' => '', 'name' => '', 'role' => 'tech', 'active' => 1, 'client_id' => 0, 'qual' => ''); if (!$u) { kt_404('人が見つかりません'); return; } $err = '';
    if (kt_post()) {
        $r = kt_post_s('role'); $n = array('login' => kt_post_s('login', 40), 'name' => kt_post_s('name', 60), 'role' => isset(kt_roles()[$r]) ? $r : 'shop', 'client_id' => 0, 'qual' => kt_post_s('qual', 120), 'active' => isset($_POST['active']) ? 1 : 0); $pass = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : '';
        if ($n['role'] === 'shop') { $n['client_id'] = (int)kt_post_s('client_id', 12); $n['qual'] = ''; }
        if (!preg_match('/^[A-Za-z0-9._@-]{2,40}$/', $n['login'])) $err = '入るときの名前は、半角の英数字と . _ @ - で、2〜40文字にしてください。'; elseif ($n['name'] === '') $err = '表示する名前を入れてください。';
        elseif (kt_one('SELECT id FROM users WHERE login = ? COLLATE NOCASE AND id <> ?', array($n['login'], $id))) $err = '同じ「入るときの名前」の人がいます。';
        elseif ($n['role'] === 'shop' && !kt_get('clients', $n['client_id'])) $err = 'お店の人には、どのお客様（会社・店）の人かを選んでください。';
        elseif (!$id && $pass === '') $err = '最初の合言葉を入れてください。'; elseif ($pass !== '' && ($e = kt_pass_check($pass, $n['login'])) !== '') $err = $e;
        elseif ($id && $u['role'] === 'office' && (int)$u['active'] && ($n['role'] !== 'office' || !$n['active']) && !kt_other_office($id)) $err = '入れる事務の人が、ほかにいません。先に別の事務の人を足してください。';
        if ($err === '') {
            if ($pass !== '') $n['hash'] = password_hash($pass, PASSWORD_DEFAULT); if (!$id || $pass !== '' || $n['role'] !== $u['role'] || $n['client_id'] !== (int)$u['client_id'] || $n['active'] !== (int)$u['active']) $n['stamp'] = kt_new_stamp();
            if ($id) kt_update('users', $id, $n); else $id = kt_insert('users', $n); if ($id === (int)kt_me()['id'] && isset($n['stamp']) && $n['active']) $_SESSION['kt_in']['fp'] = kt_fp(kt_get('users', $id));
            kt_flash('保存しました。' . (isset($n['stamp']) ? '前の画面が開いたままでも、入り直しになります。' : '')); kt_go(kt_u('users')); return;
        }
        $u = $n + $u;
    }
    kt_begin($id ? '使う人を直す' : '使う人を足す', 'x', '', $err);
    echo '<div class="card"><form method="post">' . kt_csrf() . '<div class="fg"><div class="w2"><label class="f" for="name">表示する名前（記録と報告に出ます）</label><input type="text" id="name" name="name" value="' . h($u['name']) . '"></div><div class="w2"><label class="f" for="login">入るときの名前（半角の英数字）</label><input type="text" id="login" name="login" value="' . h($u['login']) . '" autocomplete="off" autocapitalize="none"></div><div class="w2"><label class="f" for="role">役割</label><select id="role" name="role">';
    foreach (kt_roles() as $k => $l) echo '<option value="' . $k . '"' . ($u['role'] === $k ? ' selected' : '') . '>' . h($l) . '</option>'; echo '</select></div><div class="w2" id="w_c"><label class="f" for="client_id">お客様（お店の人だけ）</label><select id="client_id" name="client_id"><option value="0">（選ぶ）</option>';
    foreach (kt_all("SELECT id, name FROM clients WHERE end_on = '' ORDER BY kana, name") as $c) echo '<option value="' . $c['id'] . '"' . ((int)$u['client_id'] === (int)$c['id'] ? ' selected' : '') . '>' . h($c['name']) . '</option>';
    echo '</select><p class="mut" style="margin:2px 0 0">このお客様の建物と看板だけが見えます</p></div><div class="w2" id="w_q"><label class="f" for="qual">点検の資格（報告書にこのとおり出ます）</label><input type="text" id="qual" name="qual" value="' . h($u['qual']) . '" placeholder="例：資格の名前と番号"></div><div class="w2"><label class="f" for="pass">' . ($id ? '新しい合言葉（変えるときだけ）' : '最初の合言葉') . '</label><input type="password" id="pass" name="pass" autocomplete="new-password"><p class="mut" style="margin:2px 0 0">' . KT_PASS_MIN . '文字以上。本人は、あとから「自分の合言葉」で変えられます</p></div><div class="w1"><label class="c"><input type="checkbox" name="active" value="1"' . ((int)$u['active'] ? ' checked' : '') . '> <span>使える（印を外すと停止。開いたままの画面も止まります）</span></label></div></div><p style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form><p class="mut">記録に名前が残るので、人は消せません。辞めた人は停止にします。</p></div>'
       . '<script>(function(){var r=document.getElementById("role");function g(){document.getElementById("w_c").hidden=r.value!=="shop";document.getElementById("w_q").hidden=r.value==="shop"}r.addEventListener("change",g);g()})()</script>'; kt_foot();
}
function kt_page_password(): void
{
    $err = ''; $u = kt_me(); $g = fn(string $k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    if (kt_post()) {
        if (!kt_gate('login_fail.json', $u['login'])) { http_response_code(429); $err = '間違いが続いたため、しばらく止めています。10分ほどたってからやり直してください。'; }
        elseif (!password_verify($g('old'), $u['hash'])) { $err = 'いまの合言葉が違います。'; usleep(400000); }
        else {
            kt_gate('login_fail.json', $u['login'], true); $err = $g('new') !== $g('new2') ? '新しい合言葉の2つの欄が違います。' : kt_pass_check($g('new'), $u['login']);
            if ($err === '') { kt_update('users', (int)$u['id'], array('hash' => password_hash($g('new'), PASSWORD_DEFAULT), 'stamp' => kt_new_stamp())); kt_enter(kt_get('users', (int)$u['id'])); kt_flash('合言葉を変えました。ほかの端末で開いている画面は、入り直しになります。'); kt_go(kt_u()); return; }
        }
    }
    kt_begin('自分の合言葉を変える', 'x', '', $err); echo '<div class="card" style="max-width:460px"><form method="post">' . kt_csrf();
    foreach (array('old' => 'いまの合言葉', 'new' => '新しい合言葉（' . KT_PASS_MIN . '文字以上）', 'new2' => '新しい合言葉（もう一度）') as $k => $l) echo '<label class="f" for="' . $k . '">' . $l . '</label><input type="password" id="' . $k . '" name="' . $k . '" autocomplete="' . ($k === 'old' ? 'current' : 'new') . '-password">'; echo '<p style="margin-top:12px"><button class="btn">変える</button></p></form></div>'; kt_foot();
}

/* ----- ホーム ----- */
function kt_ilink(array $t, string $id = 'id'): string { return '<a href="' . h(kt_u('item', array('id' => $t[$id]))) . '"><b>' . h('No.' . ($t['ino'] ?? $t['no']) . ' ' . ($t['iname'] ?? $t['name'])) . '</b></a>'; }
/** 落ちるおそれがあると見て、手当てがまだの看板に出す札。 */
function kt_red_tag(int $item): string { return array_filter(kt_finds(0, $item), 'kt_find_red') ? kt_tag('over', '落ちるおそれ・手当てがまだ') : ''; }
function kt_look_cell(array $s): string { $d = kt_look_due($s); if ($d['st'] === 'na' || $d['st'] === 'unknown') return kt_tag('gray', $d['why']); return kt_tag($d['st'], array('over' => '間があいている', 'near' => '次に見る日', 'ok' => '記録あり')[$d['st']]) . '<br><span class="mut">' . h('最後 ' . $d['last']) . '</span>'; }
function kt_site_stat(int $site): array { $o = array('n' => 0, 'over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); foreach (kt_items($site, true) as $t) { $o['n']++; $o[kt_due($t)['st']]++; } return $o; }
function kt_stat_tags(array $s): string { return trim(($s['over'] ? kt_tag('over', '過ぎた ' . $s['over']) . ' ' : '') . ($s['near'] ? kt_tag('near', '近い ' . $s['near']) . ' ' : '') . ($s['unknown'] ? kt_tag('unknown', '未確認 ' . $s['unknown']) : '')) ?: ($s['n'] ? kt_tag('ok', 'まだ先') : '—'); }
function kt_site_table(array $ss): string
{
    return kt_table(array('建物・店', '看板', '点検の期限', 'お店の目視', ''), array_map(function ($s) {
        $x = kt_site_stat((int)$s['id']); $on = $s['state'] === 'use' && $s['cend'] === ''; $sf = kt_shop(); $red = count(array_filter(kt_finds((int)$s['id']), 'kt_find_red'));
        return array('<a href="' . h(kt_u('site', array('id' => $s['id']))) . '"><b>' . h($s['name']) . '</b></a><br><span class="mut">' . h(($sf || $s['cname'] === $s['name'] ? '' : $s['cname'] . '・') . (kt_rule((int)$s['rule_id'])['name'] ?? '自治体の決まりが未選択')) . '</span>', $x['n'] . ' 枚' . ($red ? '<br>' . kt_tag('over', '手当てがまだ ' . $red) : ''), $on ? kt_stat_tags($x) : '—', kt_look_cell($s),
            $on ? '<span class="bar">' . ($sf || kt_office() ? kt_a('目視を入れる', 'look', array('site' => $s['id']), $sf ? 'btn sm' : 'btn ghost sm') : '') . ($sf ? '' : kt_a('順に点検する', 'walk', array('site' => $s['id']), 'btn sm')) . '</span>' : '');
    }, $ss), '建物はまだありません。', true);
}
function kt_page_home(): void
{
    $of = kt_office(); $sf = kt_shop(); $ss = kt_site_rows(KT_LIVE); $over = 0; foreach ($ss as $s) $over += kt_site_stat((int)$s['id'])['over']; $pr = $of || $sf ? kt_permit_rows() : array();
    $fs = array_values(array_filter(kt_finds(), fn($f) => $f['cend'] === '')); $red = array_values(array_filter($fs, 'kt_find_red')); $told = array_values(array_filter($fs, fn($f) => $f['state'] === 'told'));
    kt_begin($sf ? 'お店の看板　' . kt_today() : ($of ? 'ホーム' : 'きょうの点検　' . kt_today()), '', $of ? kt_a('看板を CSV で入れる', 'import') : ($sf ? kt_a('異常を連絡する', 'find_new', array(), 'btn sm') : ''));
    $b = fn(string $p, int $n, string $l, bool $ng) => '<a class="stat" href="' . h(kt_u($p)) . '"><b' . ($ng && $n ? ' class="ng"' : '') . '>' . $n . '</b><span>' . h($l) . '</span></a>'; $pn = count(array_filter($pr, fn($x) => $x[0] < 2));
    echo '<div class="grid4">' . $b('finds', count($red), '落ちるおそれ・手当てがまだ', true) . ($of || $sf ? $b('permits', $pn, '許可の期限が近い・過ぎた', true) : $b('insps', count(array_filter($fs, fn($f) => $f['state'] === 'ok')), '直すと決まった異常', false)) . $b($of ? 'due' : 'sites', $over, '点検の期限を過ぎた看板', true) . ($sf ? $b('finds', count($told), 'こちらの返事を待っている異常', true) : $b('finds', count($fs), 'まだ済んでいない異常', false)) . '</div>';
    if (!$ss) echo '<div class="info">' . ($of ? 'はじめに「自治体の決まり」を入れ、お客様 → 建物・店 → 看板の順に足します。看板が多いときは CSV でまとめて入れられます。' : '看板会社の事務の人に、建物と看板を入れてもらってください。') . '</div>';
    if ($red) echo kt_card('落ちる・倒れるおそれがあると見て、手当てがまだのもの', '<div class="err">下を空ける・縛る・外す・電気を切るなどの手当てを先にして、「すぐの手当て」に書いてください。</div>' . kt_find_table($red, true)); if ($sf && $told) echo kt_card('返事を待っている異常', kt_find_table($told, true));
    $np = array_values(array_filter($pr, fn($x) => $x[0] < 2)); if ($np) echo kt_card('許可の期限（近い・過ぎた）', kt_permit_table(array_slice($np, 0, 10))); echo kt_card('建物と看板', kt_site_table($ss));
    if (!$of) { $go = array_values(array_filter($fs, fn($f) => $f['state'] === 'ok')); if ($go) echo kt_card('直すと決まった異常', kt_find_table($go, true)); kt_foot(); return; }
    $l = ''; $li = function (string $p, array $q, string $t, string $by) use (&$l): void { $l .= '<li><a href="' . h(kt_u($p, $q)) . '">' . h($t) . '</a> <span class="mut">' . h($by) . '</span></li>'; };
    foreach (kt_all("SELECT v.id, v.done_on, v.draft_by, i.no, i.name FROM insps v JOIN items i ON i.id = v.item_id WHERE v.status = 'draft' ORDER BY v.id DESC") as $r) $li('insp_edit', array('id' => $r['id']), $r['done_on'] . ' 点検の記録：' . kt_iname($r), $r['draft_by']);
    foreach (kt_finds(0, 0, false, 0, true) as $r) $li('find_edit', array('id' => $r['id']), $r['found_on'] . ' 異常：' . $r['sname'] . ' ' . kt_fname($r), $r['draft_by']);
    foreach (kt_all("SELECT r.*, s.name sname FROM reports r JOIN sites s ON s.id = r.site_id WHERE r.draft <> '' ORDER BY r.id DESC") as $r) $li('report', array('site' => $r['site_id'], 'from' => $r['d_from'], 'to' => $r['d_to']), '報告書のまとめ：' . $r['sname'] . '（' . $r['d_from'] . '〜' . $r['d_to'] . '）', $r['draft_by']);
    if ($l !== '') echo kt_card('AI の下書き（まだ記録になっていません）', '<ul>' . $l . '</ul>'); $al = array(); $t = kt_today();
    foreach ($fs as $x) {
        $n = $x['sname'] . ' ' . kt_fname($x); $q = array('id' => $x['id']);
        if ($x['state'] === 'plan') $al[] = array('お客様にまだ伝えていません：' . $n, 'find_edit', $q); elseif ($x['state'] === 'told' && ($d = kt_days($x['told_on'], $t)) >= kt_soon('reply')) $al[] = array('返事を ' . $d . '日 待っています：' . $n, 'find_edit', $q); elseif ($x['state'] === 'ok' && $x['plan_on'] !== '' && $x['plan_on'] < $t) $al[] = array('直す予定の日（' . $x['plan_on'] . '）を過ぎています：' . $n, 'find_edit', $q);
    }
    foreach (kt_items(0, true) as $i) foreach (kt_permit_gaps($i) as $g) $al[] = array($g . '：' . $i['sname'] . ' ' . kt_iname($i), 'item', array('id' => $i['id']));
    foreach ($ss as $s) { if (!kt_rule((int)$s['rule_id'])) $al[] = array('どの自治体の決まりかが未選択です：' . $s['name'], 'site_edit', array('id' => $s['id'])); if (kt_look_due($s)['st'] === 'over') $al[] = array('お店の目視の間があいています：' . $s['name'], 'looks', array('site' => $s['id'])); }
    foreach (kt_all('SELECT * FROM rules') as $r) if (kt_days($r['checked_on'], $t) > kt_soon('rule')) $al[] = array('決まりを確かめた日から ' . kt_days($r['checked_on'], $t) . '日たっています。条例や様式が変わっていないかを確かめてください：' . $r['name'], 'rule_edit', array('id' => $r['id']));
    foreach (kt_all("SELECT * FROM clients WHERE contract_to <> '' AND end_on = ''") as $c) { $x = kt_days($t, $c['contract_to']); if ($x <= kt_soon('contract')) $al[] = array('契約の終わり ' . $c['contract_to'] . ($x < 0 ? '（過ぎています）' : '（あと' . $x . '日）') . '：' . $c['name'], 'client', array('id' => $c['id'])); }
    if ($al) { $l = ''; foreach (array_slice($al, 0, 15) as $x) $l .= '<li><a href="' . h(kt_u($x[1], $x[2])) . '">' . h($x[0]) . '</a></li>'; echo kt_card('確かめること', '<ul>' . $l . '</ul>' . (count($al) > 15 ? '<p class="mut">ほか ' . (count($al) - 15) . ' 件</p>' : '')); } kt_foot();
}

/* ----- 編集の画面の共通 ----- */
/** いま送られた内容か、預かっていた書きかけ。どちらも無ければ null。 */
function kt_src(): ?array { return kt_post() ? $_POST : kt_keep_take(); }
function kt_kept(?array $src): string { return $src !== null && !kt_post() ? '<div class="note" id="kept">' . KT_KEEP_NOTE . '</div>' : ''; }
/** 欄に出す値。送られた（預かった）内容があれば、打ったとおりに重ねる。 */
function kt_shown(array $sp, ?array $src, array $v): array { return $src !== null ? kt_raw($sp, $src) + $v : $v; }

/* ----- お客様・契約の終わり ----- */
function kt_page_clients(): void
{
    kt_begin('お客様', 'clients', kt_a('お客様を足す', 'client_edit', array(), 'btn sm'));
    echo '<div class="card">' . kt_table(array('お客様', '建物・店', '点検の期限', '契約の終わり'), array_map(function ($c) {
        $ss = kt_all('SELECT * FROM sites WHERE client_id = ? ORDER BY name', array((int)$c['id'])); $x = array('n' => 0, 'over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); foreach ($ss as $s) foreach (kt_site_stat((int)$s['id']) as $k => $n) $x[$k] += $n;
        return array('<a href="' . h(kt_u('client', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a><br><span class="mut">' . h(kt_client_kinds()[$c['kind']] ?? '') . '</span>', h(implode('・', array_column($ss, 'name'))) . '（いまある看板 ' . $x['n'] . ' 枚）', $c['end_on'] !== '' ? kt_tag('gray', $c['end_on'] . ' に終わった') : kt_stat_tags($x), kt_u_na($c['contract_to']));
    }, kt_all("SELECT * FROM clients ORDER BY CASE WHEN end_on = '' THEN 0 ELSE 1 END, kana, name")), 'お客様はまだありません。', true) . '</div>'; kt_foot();
}
function kt_page_client(int $id): void
{
    $c = kt_get('clients', $id); if (!$c) { kt_404('お客様が見つかりません'); return; } kt_begin($c['name'], 'clients', ($c['end_on'] === '' ? kt_a('建物・店を足す', 'site_edit', array('client' => $id), 'btn sm') . kt_a('直す', 'client_edit', array('id' => $id)) : '') . kt_a('契約の終わり・書き出し', 'client_end', array('id' => $id)));
    echo '<div class="card">' . ($c['end_on'] !== '' ? '<div class="note">' . h($c['end_on']) . ' に受け持ちを終えました。お店の人は入れません。</div>' : '') . '<dl class="meta"><dt>種類</dt><dd>' . kt_u_na(kt_client_kinds()[$c['kind']] ?? '') . '</dd><dt>窓口</dt><dd>' . kt_u_na($c['person']) . '</dd><dt>連絡先</dt><dd>' . kt_u_na(implode('　', array_filter(array($c['tel'], $c['email'], $c['address']), 'strlen'))) . '</dd><dt>契約の中身</dt><dd>' . kt_u_na($c['contract']) . '</dd><dt>契約の期間</dt><dd>' . kt_u_na($c['contract_from']) . ' 〜 ' . kt_u_na($c['contract_to']) . '</dd><dt>社内のメモ</dt><dd>' . (nl2br(h($c['note'])) ?: '—') . '</dd></dl></div>' . kt_card('建物・店', kt_site_table(kt_site_rows('s.client_id = ' . $id)));
    echo kt_card('このお客様で入れる人', kt_table(array('名前', '入るときの名前', 'いま'), array_map(fn($u) => array(h($u['name']), h($u['login']), (int)$u['active'] ? kt_tag('ok', '使える') : kt_tag('gray', '停止')), kt_all("SELECT * FROM users WHERE role = 'shop' AND client_id = ?", array($id))), 'お店の人はまだ登録していません。フッターの「使う人」から足します。', true)); kt_foot();
}
function kt_page_client_edit(int $id): void
{
    $v = $id ? kt_get('clients', $id) : array(); if ($v === null) { kt_404('お客様が見つかりません'); return; } $err = ''; $sp = kt_spec('client'); $src = kt_src();
    if (kt_post() && isset($_POST['del']) && $id) {
        if (kt_one('SELECT id FROM sites WHERE client_id = ?', array($id)) || kt_one('SELECT id FROM users WHERE client_id = ?', array($id))) $err = '建物か、お店の人の登録があるお客様は、ここでは消せません。契約が終わったときは「契約の終わり・書き出し」から消します。'; else { kt_exec('DELETE FROM clients WHERE id = ?', array($id)); kt_flash('お客様を消しました。'); kt_go(kt_u('clients')); return; }
    } elseif (kt_post()) {
        [$n, $err] = kt_read($sp, $_POST); if ($err === '' && $n['contract_from'] !== '' && $n['contract_to'] !== '' && $n['contract_to'] < $n['contract_from']) $err = '契約の終わりが、始まりより前になっています。';
        if ($err === '') { if ($id) kt_update('clients', $id, $n); else $id = kt_insert('clients', $n); kt_flash('保存しました。'); kt_go(kt_u('client', array('id' => $id))); return; }
    }
    kt_edit_form($id ? 'お客様を直す' : 'お客様を足す', $sp, kt_shown($sp, isset($_POST['del']) ? null : $src, $v), $err, $id ? 'このお客様を消す' : '', 'clients', '', '', kt_kept($src));
}
/** 契約の終わり：受け持ちを終える → そのお客様の分だけを書き出す → そのお客様の分だけを消す。 */
function kt_page_client_end(int $id): void
{
    $c = kt_get('clients', $id); if (!$c) { kt_404('お客様が見つかりません'); return; } $err = '';
    if (kt_post()) {
        if (isset($_POST['end'])) { $d = kt_date(kt_post_s('end_on')); if ($d === '' || $d > kt_today()) $err = '受け持ちを終えた日を、今日までの日付で入れてください。'; else { kt_update('clients', $id, array('end_on' => $d)); kt_log($id, '受け持ちを終えた（' . $d . '）'); kt_flash('受け持ちを終えました。お店の人は、開いたままの画面も次の操作から入れません。期限の一覧からも外れます。'); } }
        elseif (isset($_POST['undo'])) { kt_update('clients', $id, array('end_on' => '')); kt_log($id, '受け持ちに戻した'); kt_flash('受け持ちに戻しました。'); }
        elseif (isset($_POST['erase'])) {
            if ($c['end_on'] === '') $err = '先に、受け持ちを終えてください。'; elseif (kt_post_s('name') !== $c['name']) $err = 'お客様の名前が、登録と同じではありません。何も消していません。'; elseif (!isset($_POST['sure'])) $err = '書き出して渡したことの印がありません。何も消していません。';
            else { kt_erase_client($id); kt_flash('「' . $c['name'] . '」の記録・写真・お店の人の登録を消しました。ほかのお客様の記録は変わっていません。サーバーの控え（バックアップ）に残っている分は、別に消してください。'); kt_go(kt_u('clients')); return; }
        }
        if ($err === '') { kt_go(kt_u('client_end', array('id' => $id))); return; }
    }
    kt_begin('契約の終わり・書き出し　' . $c['name'], 'clients', kt_a('お客様へ戻る', 'client', array('id' => $id)), $err); $l = ''; foreach (kt_client_size($id) as $k => $n) $l .= '<dt>' . h($k) . '</dt><dd>' . $n . '</dd>';
    echo '<div class="card"><h2>1. 受け持ちを終える</h2>' . ($c['end_on'] !== '' ? '<p>' . kt_tag('gray', $c['end_on'] . ' に終わった') . '</p><form method="post">' . kt_csrf() . '<button class="btn gray sm" name="undo" value="1">受け持ちに戻す</button></form>' : '<p class="mut">終えると、このお客様のお店の人は入れなくなり、許可と点検の期限の一覧から外れます。記録は残ります。</p><form method="post" class="bar">' . kt_csrf() . '<label class="mut">終えた日 <input type="text" name="end_on" value="' . h(kt_post_s('end_on') ?: kt_today()) . '" style="width:150px"></label><button class="btn sm" name="end" value="1">受け持ちを終える</button></form>') . '</div>';
    $b = ''; foreach (kt_csv_names() as $t => $n) if (!in_array($t, array('template', 'due', 'rules'), true)) $b .= kt_a($n, 'csv', array('t' => $t, 'client' => $id));
    echo '<div class="card"><h2>2. このお客様の分だけを書き出す</h2><dl class="meta">' . $l . '</dl><p class="bar" style="margin-top:10px">' . kt_a('まとめて ZIP にする（CSV・写真・書類）', 'export', array('id' => $id), 'btn sm') . '</p><p class="bar">' . $b . '</p><p class="mut">社内のメモは入りません。お客様に渡す前に、写真に人の顔や車のナンバーが写っていないかをもう一度確かめてください。</p></div>';
    echo '<div class="card"><h2>3. このお客様の分だけを消す</h2><p>点検の記録と報告書は、看板を撤去するまで残すよう求める自治体があります（例：大阪府の記入要領）。消す前に、書き出したものをお客様に渡し、自治体の決まりと契約書の決めごとを確かめてください。</p>' . ($c['end_on'] === '' ? '<p class="mut">先に、受け持ちを終えてください。</p>' : '<form method="post" onsubmit="return confirm(\'このお客様の記録と写真を全部消します。元に戻せません。\')">' . kt_csrf() . '<label class="f" for="nm">確かめのため、お客様の名前を入れてください：' . h($c['name']) . '</label><input type="text" id="nm" name="name" autocomplete="off" style="max-width:420px"><br><label class="c"><input type="checkbox" name="sure" value="1"> <span>書き出したものをお客様に渡した（または、渡さなくてよいことを契約書で確かめた）</span></label><p style="margin-top:8px"><button class="btn gray" name="erase" value="1">このお客様の分だけを消す</button></p></form>') . '</div>';
    $lg = kt_all('SELECT * FROM logs WHERE client_id = ? ORDER BY id DESC LIMIT 20', array($id)); if ($lg) echo kt_card('このお客様の操作の記録', kt_table(array('時', '人', 'したこと'), array_map(fn($x) => array(h(substr($x['at'], 0, 16)), h($x['who']), h($x['act'])), $lg), '', true)); kt_foot();
}
function kt_page_export(int $id): void
{
    $c = kt_get('clients', $id); if (!$c) { kt_404('お客様が見つかりません'); return; } $f = kt_client_zip($id); kt_log($id, '記録を ZIP で書き出した');
    header('Content-Type: application/zip'); header('X-Robots-Tag: noindex'); header('Cache-Control: private, no-store'); header('Content-Length: ' . filesize($f)); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode(KT_NAME . '_' . $c['name'] . '_' . date('Ymd') . '.zip')); readfile($f); @unlink($f);
}

/* ----- 建物・店 ----- */
function kt_page_sites(): void
{
    kt_begin('建物と看板', 'sites', kt_office() ? kt_a('看板を CSV で入れる', 'import') . kt_a('CSV に書き出す', 'csv', array('t' => 'items')) : ''); $a = kt_site_rows(); $on = fn($s) => $s['state'] === 'use' && $s['cend'] === ''; $live = array_values(array_filter($a, $on)); $end = array_values(array_filter($a, fn($s) => !$on($s)));
    echo '<div class="card">' . kt_site_table($live) . (kt_office() ? '<p class="mut">建物・店は、お客様の画面の「建物・店を足す」から足します。</p>' : '') . '</div>' . ($end ? '<details class="box"><summary>受け持ちが終わった建物・店（' . count($end) . '）</summary>' . kt_site_table($end) . '</details>' : ''); kt_foot();
}
function kt_page_site(int $id): void
{
    $s = kt_site($id); if (!$s) { kt_404('建物・店が見つかりません'); return; } $of = kt_office(); $sf = kt_shop(); $ts = kt_items($id); $live = array_values(array_filter($ts, fn($t) => $t['state'] === 'use')); $gone = array_values(array_filter($ts, fn($t) => $t['state'] !== 'use')); $on = $s['state'] === 'use' && $s['cend'] === ''; $q = array('site' => $id); $r = kt_rule((int)$s['rule_id']);
    kt_begin($s['name'], 'sites', ($on && !$sf ? kt_a('順に点検する', 'walk', $q, 'btn sm') : '') . ($on && ($sf || $of) ? kt_a('お店の目視を入れる', 'look', $q, $sf ? 'btn sm' : 'btn ghost sm') : '') . kt_a('点検の用紙', 'print', array('f' => 'sheet') + $q) . ($of && $on ? kt_a('看板を足す', 'item_edit', $q) . kt_a('報告書', 'report', $q) . kt_a('建物を直す', 'site_edit', array('id' => $id)) : ''));
    echo '<div class="card"><dl class="meta"><dt>お客様</dt><dd>' . ($of ? '<a href="' . h(kt_u('client', array('id' => $s['client_id']))) . '">' . h($s['cname']) . '</a>' : h($s['cname'])) . '</dd><dt>所在地</dt><dd>' . kt_u_na($s['address']) . '</dd><dt>建物の持ち主</dt><dd>' . kt_u_na($s['owner']) . '</dd><dt>自治体の決まり</dt><dd>' . ($r ? ($of ? '<a href="' . h(kt_u('rule_edit', array('id' => $r['id']))) . '">' . h($r['name']) . '</a>' : h($r['name'])) . ' <span class="mut">（確かめた日 ' . h($r['checked_on']) . '）</span>' : kt_tag('unknown', '未選択')) . '</dd><dt>防火地域</dt><dd>' . kt_u_na(kt_yn()[$s['fire']] ?? '') . '</dd><dt>看板会社の点検</dt><dd>' . h(kt_every()[$s['every']][0] ?? '自治体の決まりと同じ') . '</dd><dt>お店の目視</dt><dd>' . kt_u_na(kt_look_every()[$s['look_every']][0] ?? '') . ($s['look_by'] !== '' ? '（' . h($s['look_by']) . '）' : '') . '　' . kt_look_cell($s) . '</dd><dt>落ちるおそれを見たとき</dt><dd>' . ($s['hurry_rule'] !== '' ? nl2br(h($s['hurry_rule'])) : kt_tag('unknown', '決めごとが未入力')) . '</dd></dl>' . ($s['note'] !== '' && !$sf ? '<div class="note">社内のメモ：' . nl2br(h($s['note'])) . '</div>' : '') . '</div>';
    $f = kt_finds($id); if ($f) echo kt_card('まだ済んでいない異常', kt_find_table($f, true)); echo kt_card('看板（' . count($live) . ' 枚）', kt_item_table($live)); if ($gone) echo '<details class="box"><summary>撤去した・移した看板（' . count($gone) . ' 枚。記録は残っています）</summary>' . kt_item_table($gone) . '</details>';
    $d = kt_look_rows('d.site_id = ' . $id, array(), 7); echo kt_card('最近のお店の目視', kt_look_table($d) . (count($d) === 7 ? '<p>' . kt_a('全部を見る', 'looks', $q) . '</p>' : '')) . '<div class="card"><h2>図面・書類</h2>' . kt_files_block('site', $id) . ($sf ? '' : kt_upload_form('site', $id, '説明（例：看板の配置図）')) . '</div>'; kt_foot();
}
function kt_item_table(array $ts): string
{
    return kt_table(array('看板', '最後の見立て', '次の点検', '有資格者の点検', '許可の満了'), array_map(function ($t) {
        $v = kt_last_insp((int)$t['id']); $n = count(kt_finds(0, (int)$t['id'])); $p = kt_live_permit((int)$t['id'], 'koukoku');
        return array(kt_ilink($t) . ' ' . kt_red_tag((int)$t['id']) . '<br><span class="mut">' . h(implode('・', array_filter(array(kt_kinds()[$t['kind']] ?? '', $t['place'], $t['set_ym'] !== '' ? $t['set_ym'] . ' 設置' : ''), 'strlen'))) . '</span>' . ($n ? '<br>' . kt_tag('near', '済んでいない異常 ' . $n) : ''), $v ? kt_judge_tag($v['judge']) . '<br><span class="mut">' . h($v['done_on'] . '　' . kt_result($v)['text']) . '</span>' : kt_tag('unknown', 'まだ点検していない'), kt_due_cell(kt_due($t)), kt_due_cell(kt_pro_due($t)), $t['permit'] === 'no' ? kt_tag('gray', '許可が要らない') : ($p ? kt_due_cell(kt_permit_due($p)) : kt_tag('unknown', $t['permit'] === 'yes' ? '許可の記録が無い' : '要るか未確認')));
    }, $ts), '看板はまだありません。', true);
}
function kt_page_site_edit(int $id): void
{
    $v = $id ? kt_get('sites', $id) : array('client_id' => kt_get_i('client'), 'state' => 'use'); $c = $v ? kt_get('clients', (int)$v['client_id']) : null; if (!$c || $c['end_on'] !== '') { kt_404($c ? 'このお客様の受け持ちは終わっています' : 'お客様か建物が見つかりません', $c ? 409 : 404); return; } $err = ''; $sp = kt_spec('site'); $cid = (int)$v['client_id']; $src = kt_src();
    if (kt_post() && isset($_POST['del']) && $id) {
        if (kt_one('SELECT id FROM items WHERE site_id = ?', array($id)) || kt_one('SELECT id FROM looks WHERE site_id = ?', array($id)) || kt_one('SELECT id FROM finds WHERE site_id = ?', array($id))) $err = '看板か記録のある建物は消せません。受け持ちが終わった建物は、「いま」を「終わった」にしてください。';
        else { kt_delete_files('site', $id); kt_exec('DELETE FROM reports WHERE site_id = ?', array($id)); kt_exec('DELETE FROM sites WHERE id = ?', array($id)); kt_flash('建物を消しました。'); kt_go(kt_u('client', array('id' => $cid))); return; }
    } elseif (kt_post()) {
        [$n, $err] = kt_read($sp, $_POST); if ($err === '' && kt_one('SELECT id FROM sites WHERE client_id = ? AND name = ? AND id <> ?', array($cid, $n['name'], $id))) $err = 'このお客様に、同じ名前の建物があります。';
        if ($err === '') { if ($id) kt_update('sites', $id, $n); else $id = kt_insert('sites', $n + array('client_id' => $cid)); kt_flash('保存しました。'); kt_go(kt_u('site', array('id' => $id))); return; }
    }
    kt_edit_form($id ? '建物・店を直す' : '建物・店を足す', $sp, kt_shown($sp, isset($_POST['del']) ? null : $src, $v), $err, $id ? 'この建物を消す' : '', 'sites', $c['name'], '', kt_kept($src));
}

/* ----- 看板・部品 ----- */
function kt_page_item(int $id): void
{
    $t = kt_item($id); if (!$t) { kt_404('看板が見つかりません'); return; } $of = kt_office(); $sf = kt_shop(); $on = kt_off($t) === ''; $q = array('item' => $id);
    kt_begin(kt_iname($t), 'sites', ($on && !$sf ? kt_a('点検を入れる', 'insp_edit', $q, 'btn sm') : '') . ($on && $sf ? kt_a('異常を連絡する', 'find_new', $q, 'btn sm') : '') . (!$sf ? kt_a('異常を足す', 'find_edit', $q) : '') . kt_a('看板の履歴を印刷', 'print', array('f' => 'item', 'id' => $id)) . ($of ? kt_a('直す', 'item_edit', array('id' => $id)) : ''));
    if (kt_red_tag($id) !== '') echo '<div class="err"><b>落ちる・倒れるおそれがあると見た異常に、手当てがまだ入っていません。</b>下を空け、「異常と直し」にした手当てを書いてください。</div>'; $g = kt_permit_gaps($t); if ($g && !$sf) echo '<div class="note">' . implode('<br>', array_map('h', $g)) . '</div>';
    echo '<div class="card"><p class="mut"><a href="' . h(kt_u('site', array('id' => $t['site_id']))) . '">' . h($t['sname']) . '</a>　' . h($t['place']) . '</p><dl class="meta"><dt>種類・大きさ</dt><dd>' . kt_u_na(kt_kinds()[$t['kind']] ?? '') . '・' . kt_u_na($t['size']) . '</dd><dt>高さ・表示面積</dt><dd>' . kt_u_na($t['h'] !== '' ? $t['h'] . ' m' : '') . '・' . kt_u_na($t['area'] !== '' ? $t['area'] . ' ㎡' : '') . '</dd><dt>取り付け方</dt><dd>' . kt_u_na(kt_fixes()[$t['fix']] ?? '') . '・' . kt_u_na(kt_walls()[$t['wall']] ?? '') . ($t['fix_note'] !== '' ? '　' . h($t['fix_note']) : '') . '</dd><dt>照明</dt><dd>' . kt_u_na(kt_lights()[$t['light']] ?? '') . '</dd><dt>作った会社・付けた年月</dt><dd>' . kt_u_na($t['builder']) . ($t['own'] === 'own' ? ' ' . kt_tag('gray', $sf ? '点検の会社が作った・付けた' : '当社が作った・付けた') : '') . '・' . kt_u_na($t['set_ym']) . '</dd><dt>道路の上に出ているか</dt><dd>' . kt_u_na(kt_yn()[$t['road']] ?? '') . '</dd><dt>工作物の確認</dt><dd>' . kt_u_na(kt_kakunin()[$t['kakunin']] ?? '') . '</dd><dt>状態</dt><dd>' . h(trim(kt_item_states()[$t['state']] . ' ' . $t['removed_on']) . ($t['why'] !== '' ? '（' . $t['why'] . '）' : '')) . '</dd><dt>次の点検</dt><dd>' . kt_due_cell(kt_due($t)) . '</dd><dt>有資格者の点検</dt><dd>' . kt_due_cell(kt_pro_due($t)) . '</dd></dl>' . ($t['note'] !== '' && !$sf ? '<div class="note">社内のメモ：' . nl2br(h($t['note'])) . '</div>' : '') . '</div>';
    echo '<div class="card"><h2>許可' . ($of ? '　' . kt_a('許可を足す', 'permit_edit', $q) : '') . '</h2>' . ($t['permit'] === 'no' ? '<p>屋外広告物の許可は要らない（' . h($t['permit_why'] ?: '理由が未入力') . '）</p>' : '') . kt_permit_table(array_map(fn($p) => array(0, '', $p, kt_permit_due($p)), kt_permits('p.item_id = ' . $id)), false) . '</div>';
    echo kt_card('異常と直し', kt_find_table(kt_finds(0, $id, false), false)) . kt_card('点検の記録', kt_insp_table(kt_all('SELECT * FROM insps WHERE item_id = ?' . ($sf ? " AND status = ''" : '') . ' ORDER BY done_on DESC, id DESC', array($id)), false));
    $l = array(); foreach (kt_look_rows('d.site_id = ' . (int)$t['site_id'], array(), 60) as $d) { $m = kt_json($d['marks'])[$id] ?? null; if ($m) $l[] = array('<a href="' . h(kt_u('look', array('id' => $d['id']))) . '"><b class="nw">' . h($d['done_on']) . '</b></a>', $m['m'] === 'bad' ? kt_tag('ng', '気になる') . '<br>' . h(mb_substr(kt_mark_text($m), 5)) : kt_tag('ok', '変わりなし'), h($d['person'])); }
    echo kt_card('お店の目視（最近）', kt_table(array('日', '印', '見た人'), array_slice($l, 0, 10), 'この看板の目視の記録は、最近の分にありません。', true)) . '<div class="card"><h2>写真・書類</h2>' . kt_files_block('item', $id) . ($sf ? '' : kt_upload_form('item', $id, '説明（例：取り付けの図面・確認済証）')) . '</div>'; kt_foot();
}
/** 記録（点検・異常・許可・目視の印）がある看板か。ある看板は消せない。 */
function kt_item_has_rec(int $id, int $site): bool
{
    foreach (array('insps', 'finds', 'permits') as $x) if (kt_one("SELECT id FROM $x WHERE item_id = ?", array($id))) return true;
    foreach (kt_all('SELECT marks FROM looks WHERE site_id = ?', array($site)) as $d) if (isset(kt_json($d['marks'])[$id])) return true; return false;
}
function kt_page_item_edit(int $id): void
{
    $v = $id ? kt_get('items', $id) : array('site_id' => kt_get_i('site'), 'state' => 'use'); $s = $v ? kt_site((int)$v['site_id']) : null; if (!$s) { kt_404('建物か看板が見つかりません'); return; } if (!$id && $s['cend'] !== '') { kt_404('このお客様の受け持ちは終わっています', 409); return; } $err = ''; $sp = kt_spec('item'); $sid = (int)$s['id']; $src = kt_src();
    if (kt_post() && isset($_POST['del']) && $id) {
        if (kt_item_has_rec($id, $sid)) $err = '記録のある看板は消せません。撤去したときは「看板の状態」を「撤去した」にしてください（過去の記録は、集計・CSV・報告書に残ります）。'; else { kt_delete_files('item', $id); kt_exec('DELETE FROM items WHERE id = ?', array($id)); kt_flash('看板を消しました。'); kt_go(kt_u('site', array('id' => $sid))); return; }
    } elseif (kt_post()) {
        [$n, $err] = kt_read($sp, $_POST); if ($err === '' && kt_one('SELECT id FROM items WHERE site_id = ? AND no = ? AND id <> ?', array($sid, $n['no'], $id))) $err = 'この建物に、同じ番号の看板があります（撤去した看板の番号は使い回せません）。';
        if ($err === '' && $n['state'] !== 'use' && ($n['removed_on'] === '' || $n['removed_on'] > kt_today())) $err = '撤去した・移したときは、その日を今日までの日付で入れてください。'; if ($err === '' && $n['state'] === 'use' && $n['removed_on'] !== '') $err = '撤去した・移した日が入っています。「看板の状態」を選び直してください。';
        if ($err === '' && $n['permit'] === 'no' && $n['permit_why'] === '') $err = '許可が要らないときは、その理由と確かめた先を書いてください。'; if ($err === '' && $n['pro'] !== '' && $n['pro_why'] === '') $err = '有資格者の点検が要るかを自分で決めたときは、理由を書いてください。'; if ($err === '') { $new = !$id; if ($id) kt_update('items', $id, $n); else $id = kt_insert('items', $n + array('site_id' => $sid)); kt_flash('保存しました。' . ($n['state'] !== 'use' && kt_live_permit($id, 'koukoku') ? '許可の記録が「有効」のままです。取り下げ・除却の届けが要るかを窓口で確かめ、許可の「いま」を直してください。' : '')); kt_go(isset($_POST['more']) && $new ? kt_u('item_edit', array('site' => $sid)) : kt_u('item', array('id' => $id))); return; }
    }
    $v = kt_shown($sp, isset($_POST['del']) ? null : $src, $v); kt_begin($id ? '看板を直す' : '看板を足す', 'sites', '', $err);
    echo kt_kept($src) . '<div class="card"><p class="mut">' . h($s['name']) . '</p><form method="post">' . kt_csrf() . kt_fields($sp, $v) . '<p class="bar" style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button>' . ($id ? '' : '<button class="btn gray" name="more" value="1">保存して次の看板を足す</button>') . '</p></form>' . ($id ? '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。よろしいですか？\')">' . kt_csrf() . '<button class="btn gray sm" name="del" value="1">この看板を消す（記録が無いときだけ）</button></form>' : '') . '</div>'; kt_foot();
}

/* ----- 許可・更新の準備 ----- */
/** $rows は [_, _, 許可, 期限] の並び。 */
function kt_permit_table(array $rows, bool $who = true): string
{
    return kt_table(array_merge($who ? array('看板') : array(), array('許可', '期限', 'いま', '')), array_map(function ($x) use ($who) {
        [, , $p, $d] = $x; $of = kt_office(); return array_merge($who ? array(kt_ilink($p, 'item_id') . '<br><span class="mut">' . h($p['sname']) . '</span>') : array(), array('<b>' . h(kt_permit_kinds()[$p['kind']]) . '</b><br><span class="mut">' . h($p['no'] !== '' ? $p['no'] : '番号は未確認') . '</span>' . ($p['from_on'] . $p['to_on'] !== '' ? '<br><span class="mut nw">' . h($p['from_on'] . ' 〜 ' . $p['to_on']) . '</span>' : ''), in_array($p['state'], array('renewed', 'ended'), true) ? '—' : kt_due_cell($d), h(kt_permit_states()[$p['state']]), $of ? '<span class="bar">' . ($p['kind'] === 'koukoku' && in_array($p['state'], array('live', 'applied'), true) && $d['st'] !== 'na' ? kt_a('更新の準備', 'renew', array('id' => $p['id']), 'btn sm') : '') . kt_a('直す', 'permit_edit', array('id' => $p['id'])) . '</span>' : ''));
    }, $rows), '許可の記録はまだありません。', true);
}
function kt_page_permits(): void
{
    $r = kt_permit_rows(); kt_begin('許可の期限', 'permits', kt_office() ? kt_a('CSV に書き出す', 'csv', array('t' => 'permits')) : ''); echo '<p class="mut">期限は、許可書の満了の日と、自治体の表に入れた申請の締め切りから出しています。手続きをする前に、窓口で確かめてください。</p><div class="card">' . kt_permit_table(array_slice($r, 0, 400)) . '</div>';
    if (kt_office()) { $g = array(); foreach (kt_items(0, true) as $t) foreach (kt_permit_gaps($t) as $x) $g[] = array(kt_ilink($t) . '<br><span class="mut">' . h($t['sname']) . '</span>', h($x)); if ($g) echo kt_card('許可について確かめること', kt_table(array('看板', '足りないこと'), array_slice($g, 0, 200), '', true)); } kt_foot();
}
function kt_page_permit_edit(int $id): void
{
    $v = $id ? kt_get('permits', $id) : array('item_id' => kt_get_i('item'), 'kind' => 'koukoku', 'state' => 'live'); $t = $v ? kt_item((int)$v['item_id']) : null; if (!$t) { kt_404('看板か許可が見つかりません'); return; } $err = ''; $sp = kt_spec('permit'); $iid = (int)$t['id']; $src = kt_src(); $to = kt_u('item', array('id' => $iid)); $old = kt_get_i('from'); $r = kt_rule((int)$t['rule_id']);
    if (!$id && $old && ($o = kt_get('permits', $old)) && (int)$o['item_id'] === $iid) { $fr = $o['to_on'] !== '' ? kt_add_days($o['to_on'], 1) : ''; $v = array('from_on' => $fr, 'to_on' => $fr !== '' && $r && $r['permit_m'] !== '' ? kt_add_days(kt_add_months($fr, (int)round((float)$r['permit_m'])), -1) : '', 'kind' => $o['kind'], 'holder' => $o['holder'], 'manager' => $o['manager'], 'office' => $o['office']) + $v; } else $old = 0;
    if (kt_post() && isset($_POST['del']) && $id) { kt_log((int)$t['client_id'], '許可の行を消した：' . kt_iname($t) . ' ' . $v['no']); kt_delete_files('permit', $id); kt_exec('DELETE FROM permits WHERE id = ?', array($id)); kt_flash('許可の行を消しました。'); kt_go($to); return; }
    if (kt_post()) {
        [$n, $err] = kt_read($sp, $_POST); if ($err === '') $err = kt_check_permit($n); if ($err === '' && in_array($n['state'], array('live', 'applied'), true) && $n['kind'] !== 'other' && kt_one("SELECT id FROM permits WHERE item_id = ? AND kind = ? AND state IN ('live', 'applied') AND id NOT IN (?, ?)", array($iid, $n['kind'], $id, $old))) $err = 'この看板には、同じ種類の有効な許可がもうあります。先に、前の許可の「いま」を「次の許可に替わった」か「終わった」にしてください。';
        if ($err === '') { kt_tx(function () use (&$id, $n, $iid, $old, $t) { if ($id) kt_update('permits', $id, $n); else $id = kt_insert('permits', $n + array('item_id' => $iid)); if ($old) kt_update('permits', $old, array('state' => 'renewed')); if ($n['kind'] === 'koukoku' && kt_get('items', $iid)['permit'] === '') kt_update('items', $iid, array('permit' => 'yes')); kt_log((int)$t['client_id'], '許可：' . kt_iname($t) . ' ' . $n['no'] . ' ' . kt_permit_states()[$n['state']]); }); $fe = kt_save_files('permit', $id, (int)$t['client_id']); kt_flash('許可を保存しました。' . ($fe !== '' ? '【ファイル】' . $fe : '')); kt_go($to); return; }
    }
    $v = kt_shown($sp, isset($_POST['del']) ? null : $src, $v); kt_begin($id ? '許可を直す' : ($old ? '次の許可を足す' : '許可を足す'), 'permits', '', $err); echo kt_kept($src) . '<div class="card"><p class="mut">' . h($t['sname'] . '　' . kt_iname($t)) . '</p>' . ($r ? '<div class="info">' . h($r['name'] . 'の表：許可の期間 ' . ($r['permit_m'] !== '' ? $r['permit_m'] . ' か月' : '未入力') . ($r['permit_note'] !== '' ? '。' . $r['permit_note'] : '')) . '</div>' : '') . ($old ? '<div class="note">日付は、前の許可の満了の日と自治体の表から出した案です。許可書の日付に直してから保存してください。</div>' : '');
    echo '<form method="post" enctype="multipart/form-data">' . kt_csrf() . kt_fields($sp, $v) . kt_photo_field('説明（例：許可書）', true, false) . '<p style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form>' . ($id ? '<h3>付いているファイル</h3>' . kt_files_block('permit', $id) . '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。\')" style="margin-top:12px">' . kt_csrf() . '<button class="btn gray sm" name="del" value="1">この行を消す（まちがえて入れたとき）</button></form>' : '') . '</div>' . kt_shrink_js(); kt_foot();
}
/** 許可の更新の準備。そろっているか・まだかを並べる。条例に合っているかの判定はしない。 */
function kt_page_renew(int $id): void
{
    $p = kt_permits('p.id = ' . $id)[0] ?? null; if (!$p || $p['kind'] !== 'koukoku') { kt_404('屋外広告物の許可が見つかりません'); return; } $r = kt_rule((int)$p['rule_id']); $t = kt_item((int)$p['item_id']); kt_begin('許可の更新の準備　' . kt_iname($t), 'permits', kt_a('申請に写す資料を印刷', 'print', array('f' => 'renew', 'id' => $id), 'btn sm') . kt_a('次の許可を足す', 'permit_edit', array('item' => $t['id'], 'from' => $id)));
    echo '<div class="card"><p><a href="' . h(kt_u('item', array('id' => $t['id']))) . '">' . h($t['sname'] . '　' . kt_iname($t)) . '</a></p><dl class="meta"><dt>許可の番号</dt><dd>' . kt_u_na($p['no']) . '</dd><dt>許可の期間</dt><dd>' . h($p['from_on'] . ' 〜 ') . kt_u_na($p['to_on']) . '</dd><dt>期限</dt><dd>' . kt_due_cell(kt_permit_due($p)) . '</dd></dl></div>';
    echo kt_card('そろえるもの', kt_table(array('もの', 'いま', '中身'), array_map(fn($x) => array('<b>' . h($x[0]) . '</b>', $x[1] === null ? kt_tag('unknown', '決まりが未入力') : kt_tag($x[1] ? 'ok' : 'ng', $x[1] ? 'そろった' : 'まだ'), h($x[2])), kt_renew_list($p)), '', true) . '<p class="mut">この一覧は台帳の記録と、自治体の表に入れた値だけを見ています。申請が通ることを示すものではありません。</p>');
    echo kt_card('自治体の決まり', $r ? '<dl class="meta"><dt>自治体</dt><dd>' . h($r['name']) . '</dd><dt>窓口</dt><dd>' . kt_u_na($r['office']) . '</dd><dt>申請のしかた</dt><dd>' . kt_u_na($r['apply_note']) . '</dd><dt>点検できる人</dt><dd>' . kt_u_na($r['who']) . '</dd><dt>付けるもの</dt><dd>' . kt_u_na($r['attach']) . '</dd><dt>確かめた日・出どころ</dt><dd>' . h($r['checked_on'] . '　' . $r['src']) . '</dd></dl><p>' . kt_a('この表を直す', 'rule_edit', array('id' => $r['id'])) . '</p>' : '<p>' . kt_tag('unknown', '未選択') . ' 建物の「どの自治体の決まりか」を選んでください。</p>'); kt_foot();
}

/* ----- 自治体の決まり ----- */
function kt_page_rules(): void
{
    $of = kt_office(); if (kt_post() && $of) { $k = kt_post_s('sample', 20); $x = kt_rule_samples()[$k] ?? null; if ($x && !kt_one('SELECT id FROM rules WHERE name = ?', array($x['name']))) { kt_insert('rules', $x); kt_flash($x['name'] . 'の見本を写しました。使う前に、窓口か最新の手引きで確かめ、確かめた日を直してください。'); } kt_go(kt_u('rules')); return; }
    $rs = kt_all('SELECT * FROM rules ORDER BY name'); kt_begin('自治体の決まり', 'rules', $of ? kt_a('自治体を足す', 'rule_edit', array(), 'btn sm') . kt_a('CSV に書き出す', 'csv', array('t' => 'rules')) : ''); echo '<div class="info">許可の期間・点検が要る看板・点検できる人は、自治体で違います。ここに入れた値だけで期限を出し、空の欄は「未確認」と出します。条例や様式は変わるので、確かめた日と出どころを必ず残します。</div>';
    echo '<div class="card">' . kt_table(array('自治体', '許可', '点検', '点検できる人', '確かめた日'), array_map(function ($r) use ($of) {
        $e = fn(string $k) => kt_every()[$r[$k]][0] ?? ''; $c = array_filter(array($r['pro_h'] !== '' ? '高さ ' . $r['pro_h'] . 'm を超える' : '', $r['pro_a'] !== '' ? '面積 ' . $r['pro_a'] . '㎡ を超える' : '')); $m = fn(string $x) => $x !== '' ? '<br><span class="mut">' . h($x) . '</span>' : ''; $n = '<b>' . h($r['name']) . '</b>';
        return array(($of ? '<a href="' . h(kt_u('rule_edit', array('id' => $r['id']))) . '">' . $n . '</a>' : $n) . $m($r['office']), ($r['permit_m'] !== '' ? h($r['permit_m']) . ' か月' : kt_tag('unknown', '未確認')) . $m($r['permit_note']) . $m($r['apply_d'] !== '' ? '満了の ' . $r['apply_d'] . ' 日前までに申請' : $r['apply_note']), '全部の看板：' . ($e('every') !== '' ? h($e('every')) : '<span class="mut">決まりが無い・未確認</span>') . '<br>有資格者：' . ($e('pro_m') !== '' ? h($e('pro_m') . ($c ? '（' . implode('か、', $c) . '）' : '')) : '<span class="mut">決まりが無い・未確認</span>') . $m($r['before_m'] !== '' ? '申請の前 ' . $r['before_m'] . ' か月以内の点検' : ''), h($r['who']), '<span class="nw">' . h($r['checked_on']) . '</span>' . (kt_days($r['checked_on'], kt_today()) > kt_soon('rule') ? '<br>' . kt_tag('near', '確かめ直す') : '') . $m($r['src']));
    }, $rs), 'まだありません。下の見本を写すか、「自治体を足す」から入れてください。', true) . '</div>'; $have = array_column($rs, 'name');
    if ($of) { $b = ''; foreach (kt_rule_samples() as $k => $x) if (!in_array($x['name'], $have, true)) $b .= '<button class="btn ghost sm" style="white-space:normal" name="sample" value="' . $k . '">' . h($x['name']) . 'の見本を写す</button> '; if ($b !== '') echo kt_card('見本', '<p>' . KT_CHECKED_ON . ' に、自治体のページと要綱・手引きで確かめたものです。写したあとは、あなたの表として直せます。</p><form method="post" class="bar">' . kt_csrf() . $b . '</form>'); } kt_foot();
}
function kt_page_rule_edit(int $id): void
{
    $v = $id ? kt_get('rules', $id) : array(); if ($v === null) { kt_404('自治体の決まりが見つかりません'); return; } $err = ''; $sp = kt_spec('rule'); $src = kt_src();
    if (kt_post() && isset($_POST['del']) && $id) { if (kt_one('SELECT id FROM sites WHERE rule_id = ?', array((string)$id))) $err = 'この決まりを使っている建物があるので消せません。'; else { kt_exec('DELETE FROM rules WHERE id = ?', array($id)); kt_flash('消しました。'); kt_go(kt_u('rules')); return; } }
    elseif (kt_post()) { [$n, $err] = kt_read($sp, $_POST); if ($err === '' && $n['checked_on'] > kt_today()) $err = '確かめた日が、今日より後になっています。'; if ($err === '' && kt_one('SELECT id FROM rules WHERE name = ? AND id <> ?', array($n['name'], $id))) $err = '同じ名前の自治体があります。'; if ($err === '') { if ($id) kt_update('rules', $id, $n); else $id = kt_insert('rules', $n); kt_flash('保存しました。許可と点検の期限は、この値で出し直しています。'); kt_go(kt_u('rules')); return; } }
    kt_edit_form($id ? '自治体の決まりを直す' : '自治体の決まりを足す', $sp, kt_shown($sp, isset($_POST['del']) ? null : $src, $v), $err, $id ? 'この自治体を消す' : '', 'rules', '条例・規則・要綱・手引きに書いてあることを、そのまま入れます。分からない欄は空のままにしてください。', '', kt_kept($src));
}

/* ----- 期限・集計 ----- */
function kt_page_due(): void
{
    $r = kt_due_rows(); kt_begin('点検の期限', 'due', kt_a('CSV に書き出す', 'csv', array('t' => 'due'))); echo '<div class="card">' . kt_table(array('看板', '建物・店', '次の点検', '次の有資格者の点検', ''), array_map(fn($x) => array(kt_ilink($x[2]) . ' ' . kt_red_tag((int)$x[2]['id']), h($x[2]['sname']) . '<br><span class="mut">' . h($x[2]['cname']) . '</span>', kt_due_cell($x[3]), kt_due_cell($x[4]), kt_a('点検を入れる', 'insp_edit', array('item' => $x[2]['id']))), array_slice($r, 0, 400)), '受け持っている看板はありません。', true) . (count($r) > 400 ? '<p class="mut">400 枚までを出しています。全部は CSV で書き出せます。</p>' : '') . '</div>'; kt_foot();
}
function kt_page_stats(): void
{
    $now = (int)substr(kt_today(), 0, 4); $y = kt_get_i('y') ?: $now; if ($y < 1990 || $y > $now) $y = $now; $c = kt_get_i('client'); $s = kt_stats($y, $c); kt_begin('集計　' . $y . '年', 'stats'); echo '<form class="bar"><input type="hidden" name="p" value="stats"><select name="y" aria-label="年">'; for ($i = $now; $i >= $now - 9; $i--) echo '<option value="' . $i . '"' . ($i === $y ? ' selected' : '') . '>' . $i . '年</option>';
    echo '</select><select name="client" aria-label="お客様"><option value="0">すべてのお客様</option>'; foreach (kt_all('SELECT id, name FROM clients ORDER BY kana, name') as $x) echo '<option value="' . $x['id'] . '"' . ((int)$x['id'] === $c ? ' selected' : '') . '>' . h($x['name']) . '</option>'; echo '</select><button class="btn sm">見る</button></form><p class="mut">' . h($s['from'] . ' 〜 ' . $s['to']) . '。台帳から外した看板（撤去・移設）の記録も、その年の分に入っています。</p>';
    $b = fn(int $n, string $l) => '<span class="stat"><b>' . $n . '</b><span>' . h($l) . '</span></span>'; echo '<div class="grid4">' . $b($s['items'], 'いまある看板') . $b($s['gone'], 'この年に撤去・移した看板') . $b($s['insps'], '点検（件）') . $b($s['seen'], '点検した看板（枚）') . $b($s['renew'], 'この年に始まった許可') . $b($s['looks'], 'お店の目視（回）') . $b($s['finds'], '見つかった異常') . $b($s['done'], '済んだ直し') . '</div>';
    $k = fn(array $a, array $n, string $j = '') => array_map(fn($x, $v) => array(h(is_array($n[$x] ?? '') ? ($n[$x][$j] ?? $n[$x][0]) : ($n[$x] ?? '未確認')), (string)$v), array_keys($a), $a);
    echo '<div class="grid2">' . kt_card('点検の種類', kt_table(array('種類', '件'), $k($s['ikind'], kt_insp_kinds()), '')) . kt_card('点検した人の見立て', kt_table(array('見立て', '件'), $k($s['judge'], kt_judges()), '')) . kt_card('点検で気になった項目', kt_table(array('項目', '件'), $k(array_filter($s['points']), kt_points(), 't'), 'まだありません。')) . kt_card('直した人', kt_table(array('だれが', '済み'), $k($s['doer'], kt_doers()), '') . '<p class="mut">点検をした当社が直した件数を分けて出すのは、点検と直しの利益が重なっていないかを、お客様と一緒に見るためです。</p>') . '</div>';
    echo kt_card('看板の種類ごと', kt_table(array('種類', '台帳にある看板（撤去したものも）', 'いまある', 'この年の異常'), array_map(fn($x, $v) => array(h(kt_kinds()[$x] ?? '未確認'), (string)$v[0], (string)$v[1], (string)$v[2]), array_keys($s['kind']), $s['kind']), 'まだありません。')); kt_foot();
}

/* ----- 決まり・設定・CSV ----- */
function kt_page_seido(): void
{
    kt_begin('決まりと出どころ', 'x'); echo '<div class="card"><div class="note">' . h(kt_disclaimer()) . '</div>' . kt_table(array('決まり', '中身', '出どころ'), array_map(fn($r) => array('<b>' . h($r[0]) . '</b>', h($r[1]), '<span class="mut">' . h($r[2]) . '</span>'), kt_rule_rows()), '', true) . '</div>' . kt_card('この台帳では決められないこと（確かめる先）', kt_table(array('確かめること', '確かめる先'), array_map(fn($r) => array(h($r[0]), h($r[1])), kt_ask_rows()), '', true)) . kt_card('点検の種類', kt_table(array('種類', 'だれが', '中身'), array_map(fn($x) => array_map('h', $x), array_values(kt_insp_kinds())), '', true) . '<p class="mut">お店の人の目視は、これとは別の「気づくための記録」です。点検の代わりにはなりません。</p>');
    echo kt_card('見る項目と、もとにしたところ', kt_table(array('区分', '項目', '見るときの言葉', 'もとにしたところ'), array_map(fn($x) => array(h($x['g']), '<b>' . h($x['t']) . '</b>', h($x['ex']), '<span class="mut">' . h($x['b']) . '</span>'), array_values(kt_points())), '', true)); $l = ''; foreach (kt_laws() as $x) $l .= '<li><a href="https://laws.e-gov.go.jp/law/' . h($x['id']) . '" rel="noopener">' . h($x['name']) . '</a>（' . h($x['num']) . '）<br><span class="mut">' . h($x['ver']) . '</span></li>'; $s = ''; foreach (kt_sources() as $x) $s .= '<li><a href="' . h($x[1]) . '" rel="noopener">' . h($x[0]) . '</a></li>'; echo kt_card('確かめた法令の版・公表物（' . KT_CHECKED_ON . '）', '<ul>' . $l . '</ul><ul>' . $s . '</ul>'); kt_foot();
}
function kt_page_settings(): void
{
    $err = ''; if (kt_post()) { $n = array(); foreach (kt_soon_spec() as $k => [$d, $lo, $hi, $l]) { $x = kt_int(kt_post_s($k)); if ($x === null || $x < $lo || $x > $hi) { $err = $l . 'は ' . $lo . '〜' . $hi . ' の整数で入れてください。'; break; } $n[$k] = $x; } if ($err === '') { foreach ($n as $k => $x) kt_set('soon_' . $k, (string)$x); kt_flash('保存しました。'); kt_go(kt_u('settings')); return; } }
    kt_begin('設定', 'x', '', $err); echo '<div class="card"><p class="mut">会社で決める値です（法令や条例の値ではありません）。</p><form method="post">' . kt_csrf(); foreach (kt_soon_spec() as $k => [$d, $lo, $hi, $l]) echo '<label class="f" for="s_' . $k . '">' . h($l) . '（' . $lo . '〜' . $hi . '）</label><input type="text" id="s_' . $k . '" name="' . $k . '" value="' . h(kt_post() ? kt_post_s($k) : (string)kt_soon($k)) . '" inputmode="numeric" style="max-width:140px">';
    echo '<p style="margin-top:14px"><button class="btn">保存する</button></p></form></div>' . kt_card('会社の名前など', '<p>サーバーの kkanbantenken_config.php で決めます：KT_ORG_NAME（会社の名前）・KT_ORG_TEL（電話）・KT_ORG_NOTE（報告書に出す屋外広告業の登録や資格）・KT_API_TOKEN（AI の窓口）・KT_FILE_MAX_MB・KT_DATA_DIR・KT_BRAND_COLOR。使う人は「使う人」で足します。</p>'); $b = ''; foreach (kt_csv_names() as $t => $l) if ($t !== 'template') $b .= kt_a($l, 'csv', array('t' => $t)); echo kt_card('CSV', '<p class="mut">社内のメモは、どの CSV にも出しません。撤去した看板の記録も入ります。</p><p class="bar">' . $b . kt_a('看板を CSV で入れる', 'import') . '</p>'); kt_foot();
}
function kt_page_csv(): void { $t = kt_get_s('t'); $c = kt_get_i('client'); $r = $c ? kt_get('clients', $c) : null; if (!isset(kt_csv_names()[$t]) || ($c && !$r)) { kt_404(); return; } $o = kt_csv_out(kt_csv_names()[$t] . ($r ? '_' . $r['name'] : '')); kt_csv_rows($t, function (array $x) use ($o) { kt_put($o, $x); }, $c); fclose($o); }
function kt_page_import(): void
{
    $err = ''; if (kt_post()) { $f = $_FILES['csv'] ?? array(); if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $f['size'] > 5 * 1048576) $err = 'CSV ファイル（5MB まで）を選んでください。'; else { [$a, $u, $e, $sk] = kt_import((string)file_get_contents($f['tmp_name'])); if ($e) $err = "読めない行があるので、何も入れていません。\n" . implode("\n", $e); else { kt_flash('看板を ' . $a . ' 枚足し、' . $u . ' 枚を直しました。' . ($sk ? '読まなかった列：' . mb_strimwidth(implode('・', $sk), 0, 120, '…') . '。' : '')); kt_go(kt_u('sites')); return; } } }
    kt_begin('看板を CSV で入れる', 'sites', '', $err); echo '<div class="card"><p>見出しの行は、見本のとおりにしてください。お客様と建物が無ければ作ります。同じ建物・同じ番号の看板があれば、入っている欄だけを直します（空の欄は前の値を残します）。1行でも読めなければ、何も入れません。UTF-8 と Shift_JIS を読めます。</p><p>' . kt_a('見本の CSV', 'csv', array('t' => 'template')) . '</p><form method="post" enctype="multipart/form-data">' . kt_csrf() . '<input type="file" name="csv" accept=".csv,text/csv" aria-label="CSV"><p style="margin-top:12px"><button class="btn">読み込む</button></p></form></div>'; kt_foot();
}

/* ----- ファイル ----- */
/** 見てよいファイルか。お店の人は、自分のお客様で「報告書に載せる」になっているものだけ。 */
function kt_file_ok(array $f): bool { $s = kt_scope(); return $s === 0 || ($s === (int)$f['client_id'] && (int)$f['pub'] === 1); }
function kt_page_file(int $id): void
{
    $f = kt_get('files', $id); $path = $f ? kt_dir() . '/files/' . basename((string)$f['path']) : ''; if (!$f || !kt_file_ok($f) || !is_file($path)) { kt_404('ファイルが見つかりません'); return; }
    header('Content-Type: ' . (in_array($f['mime'], array('image/jpeg', 'application/pdf'), true) ? $f['mime'] : 'application/octet-stream')); header('X-Content-Type-Options: nosniff'); header('X-Robots-Tag: noindex'); header('Cache-Control: private, no-store'); header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($f['mime'] === 'application/pdf' ? 'document_' . $id . '.pdf' : 'photo_' . $id . '.jpg')); readfile($path);
}
function kt_owner_url(string $o, int $id): string { return kt_u(array('site' => 'site', 'item' => 'item', 'insp' => 'insp_edit', 'find' => 'find_edit', 'look' => 'look', 'permit' => 'permit_edit')[$o] ?? '', array('id' => $id)); }
function kt_page_file_edit(int $id): void { $f = kt_get('files', $id); if (!$f || !kt_post()) { kt_404(); return; } if (isset($_POST['del'])) { @unlink(kt_dir() . '/files/' . basename((string)$f['path'])); kt_exec('DELETE FROM files WHERE id = ?', array($id)); } else kt_update('files', $id, array('pub' => ($_POST['pub'] ?? '') === '1' ? 1 : 0)); kt_go(kt_owner_url($f['owner'], (int)$f['owner_id'])); }
function kt_page_file_add(int $id): void { $o = kt_get_s('o'); $r = $o === 'site' ? kt_site($id) : ($o === 'item' ? kt_item($id) : null); if (!kt_post() || !$r) { kt_404(); return; } $e = kt_save_files($o, $id, (int)$r['client_id']); kt_flash($e !== '' ? $e : 'ファイルを置きました。'); kt_go(kt_owner_url($o, $id)); }
function kt_upload_form(string $o, int $id, string $ph): string { return '<form method="post" enctype="multipart/form-data" action="' . h(kt_u('file_add', array('o' => $o, 'id' => $id))) . '">' . kt_csrf() . kt_photo_field($ph, true) . '<p style="margin-top:8px"><button class="btn sm">ファイルを足す</button></p></form>' . kt_shrink_js(); }

/* ================= デモの見本 ================= */
function kt_demo_seed(PDO $db): void { $f = KT_HOME . '/demo_seed/seed.php'; if (is_file($f)) { require $f; kt_demo_seed_run($db); } }
