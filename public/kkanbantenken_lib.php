<?php
/**
 * 看板点検台帳 — 共通の部品（日付・入力欄・データの置き場・ログイン・画面の枠・写真・CSV）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function kt_self(): string { return (string)strtok((string)($_SERVER['REQUEST_URI'] ?? '/kkanbantenken.php'), '?'); }
function kt_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return kt_self() . ($q ? '?' . http_build_query($q) : ''); }
function kt_https(): bool { return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && $_SERVER['HTTPS'] !== '') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'; }
function kt_path(): string { return rtrim(str_replace('\\', '/', dirname(kt_self())), '/') . '/'; }
function kt_now(): string { return date('Y-m-d H:i:s'); }
function kt_today(): string { return defined('KT_TODAY') ? KT_TODAY : date('Y-m-d'); }
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・20260401）。読めない・暦に無い日付は ''。 */
function kt_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    $era = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988, '昭和' => 1925, 'S' => 1925);
    $rng = array(2018 => array('2019-05-01', '9999-12-31'), 1988 => array('1989-01-08', '2019-04-30'), 1925 => array('1926-12-25', '1989-01-07'));
    if (preg_match('/^(令和|平成|昭和|R|H|S)\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})\s*日?$/u', $s, $m)) {
        $b = $era[$m[1]]; $y = ($m[2] === '元' ? 1 : (int)$m[2]) + $b; $mo = (int)$m[3]; $d = (int)$m[4];
        if (!checkdate($mo, $d, $y)) return '';
        $r = sprintf('%04d-%02d-%02d', $y, $mo, $d); return $r >= $rng[$b][0] && $r <= $rng[$b][1] ? $r : '';
    }
    if (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})\s*日?$/u', $s, $m) || preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return $y >= 1900 && checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
function kt_ym(string $s): string { return preg_match('/^(\d{4})-(\d{2})$/', $s, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 12 && (int)$m[1] >= 2000 ? $s : ''; }
function kt_days(string $from, string $to): int { return (int)round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400); }
function kt_add_days(string $ymd, int $n): string { return $ymd === '' ? '' : date('Y-m-d', strtotime($ymd . ' 12:00 ' . ($n >= 0 ? '+' : '') . $n . ' days')); }
/** 月を足す。足した先の月に同じ日が無ければ、その月の最後の日にする。 */
function kt_add_months(string $ymd, int $months): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return '';
    $t = (int)$m[1] * 12 + (int)$m[2] - 1 + $months; $y = intdiv($t, 12); $mo = $t % 12 + 1;
    return sprintf('%04d-%02d-%02d', $y, $mo, min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y))));
}
function kt_month_end(string $ymd): string { return date('Y-m-t', strtotime(substr($ymd, 0, 7) . '-01 12:00')); }
/** 設置した年月（2012・2012-04・平成24年4月・2012年4月）。戻り値は YYYY か YYYY-MM。読めなければ null、空は ''。 */
function kt_setym(string $s): ?string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8')); if ($s === '') return '';
    if (preg_match('/^(\d{4})\s*年?$/u', $s, $m)) return (int)$m[1] >= 1900 && (int)$m[1] <= (int)substr(kt_today(), 0, 4) ? $m[1] : null;
    if (preg_match('/^(令和|平成|昭和|R|H|S)\s*(\d{1,2}|元)\s*年?$/u', $s, $m)) { $y = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988, '昭和' => 1925, 'S' => 1925)[$m[1]] + ($m[2] === '元' ? 1 : (int)$m[2]); return $y <= (int)substr(kt_today(), 0, 4) ? (string)$y : null; }
    $d = kt_date(preg_replace('/\s*月$/u', '', $s) . (str_contains($s, '年') ? '月1日' : '-1')); return $d !== '' && $d <= kt_today() ? substr($d, 0, 7) : null;
}
/** 整数の入力（全角も）。読めなければ null。 */
function kt_int(string $s): ?int { $s = trim(mb_convert_kana($s, 'as', 'UTF-8')); return preg_match('/^\d{1,5}$/', $s) ? (int)$s : null; }

/** 小数2けたまでの数（高さ・面積など）。空は ''、読めなければ null。 */
function kt_num(string $s, float $max): ?string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8')); if ($s === '') return '';
    if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $s) || (float)$s <= 0 || (float)$s > $max) return null;
    return rtrim(rtrim(sprintf('%.2f', (float)$s), '0'), '.');
}

/* ================= データの置き場 ================= */
function kt_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KT_DEMO) return $id;
    $c = (string)($_COOKIE['kt_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KT_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('kt_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(kt_self())), '/') . '/', 'secure' => kt_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function kt_dir(): string
{
    $d = KT_DATA_DIR . (KT_DEMO ? '/demo/' . kt_sandbox() : '');
    if (!is_dir($d)) {
        @mkdir($d, 0700, true);
        if (KT_DEMO) kt_demo_sweep();
    }
    if (!is_file(KT_DATA_DIR . '/.htaccess')) @file_put_contents(KT_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function kt_rmtree(string $d): void
{
    foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? kt_rmtree($f) : @unlink($f);
    @rmdir($d);
}
function kt_demo_sweep(): void { foreach (glob(KT_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) kt_rmtree($d); }
function kt_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) if (!in_array($f['k'], $have, true)) $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $f['k'] . ' ' . (in_array($f['t'] ?? 'text', array('check', 'int'), true) ? 'INTEGER NOT NULL DEFAULT 0' : "TEXT NOT NULL DEFAULT ''"));
}
const KT_SCHEMA = 1;   // 表の形を変えたら1つ上げる
function kt_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = kt_dir() . '/kkanbantenken.sqlite';
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA busy_timeout=15000'); $db->exec('PRAGMA foreign_keys=ON');
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < KT_SCHEMA) {   // 表を作るのは、鍵を取った1人だけ（同時に開かれてもぶつからない）
        $h = fopen(kt_dir() . '/schema.lock', 'c'); if (!$h || !flock($h, LOCK_EX)) throw new RuntimeException('データの置き場に書けません');
        try { if ((int)$db->query('PRAGMA user_version')->fetchColumn() < KT_SCHEMA) kt_make_tables($db); } finally { flock($h, LOCK_UN); fclose($h); }
    }
    if (KT_DEMO) @touch(kt_dir());
    return $db;
}
function kt_make_tables(PDO $db): void
{
    $db->query('PRAGMA journal_mode=' . (KT_DEMO ? 'DELETE' : 'WAL'))->fetchAll();
    $new = !$db->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'users'")->fetchColumn();
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    // 使う人。client_id はお店の人だけに入る（自分の会社・店の看板だけが見える）。stamp は、合言葉・役割・停止を変えるたびに作り直す印（開いたままの画面を止めるため）
    $db->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, login TEXT NOT NULL UNIQUE, name TEXT NOT NULL, role TEXT NOT NULL, client_id INTEGER NOT NULL DEFAULT 0, qual TEXT NOT NULL DEFAULT '', hash TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1, stamp TEXT NOT NULL, last_at TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT)");
    kt_ensure_table($db, 'rules', kt_spec('rule'), '');
    kt_ensure_table($db, 'clients', kt_spec('client'), "end_on TEXT NOT NULL DEFAULT ''");
    kt_ensure_table($db, 'sites', kt_spec('site'), 'client_id INTEGER NOT NULL REFERENCES clients(id)');
    kt_ensure_table($db, 'items', kt_spec('item'), 'site_id INTEGER NOT NULL REFERENCES sites(id)');
    kt_ensure_table($db, 'permits', kt_spec('permit'), 'item_id INTEGER NOT NULL REFERENCES items(id)');
    kt_ensure_table($db, 'looks', kt_spec('look'), "site_id INTEGER NOT NULL REFERENCES sites(id), user_id INTEGER, person TEXT NOT NULL DEFAULT '', marks TEXT NOT NULL DEFAULT '{}', once TEXT UNIQUE");
    kt_ensure_table($db, 'insps', array_merge(kt_spec('insp'), kt_spec('insp2')), "item_id INTEGER NOT NULL REFERENCES items(id), user_id INTEGER, checks TEXT NOT NULL DEFAULT '{}', notes TEXT NOT NULL DEFAULT '{}', status TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT '', once TEXT UNIQUE");
    kt_ensure_table($db, 'finds', kt_spec('find'), "site_id INTEGER NOT NULL REFERENCES sites(id), item_id INTEGER REFERENCES items(id), src TEXT NOT NULL DEFAULT '', points TEXT NOT NULL DEFAULT '[]', person TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT '', once TEXT UNIQUE");
    $db->exec("CREATE TABLE IF NOT EXISTS reports (id INTEGER PRIMARY KEY AUTOINCREMENT, site_id INTEGER NOT NULL REFERENCES sites(id), d_from TEXT NOT NULL, d_to TEXT NOT NULL, comment TEXT NOT NULL DEFAULT '', draft TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT '', sent_on TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT, UNIQUE(site_id, d_from, d_to))");
    $db->exec("CREATE TABLE IF NOT EXISTS files (id INTEGER PRIMARY KEY AUTOINCREMENT, owner TEXT NOT NULL, owner_id INTEGER NOT NULL, client_id INTEGER NOT NULL, name TEXT NOT NULL, path TEXT NOT NULL, mime TEXT NOT NULL DEFAULT '', size INTEGER NOT NULL DEFAULT 0, caption TEXT NOT NULL DEFAULT '', tag TEXT NOT NULL DEFAULT '', pub INTEGER NOT NULL DEFAULT 0, created_at TEXT, updated_at TEXT)");
    $db->exec("CREATE TABLE IF NOT EXISTS logs (id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL, at TEXT NOT NULL, who TEXT NOT NULL, act TEXT NOT NULL)");
    $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS t_no ON items(site_id, no); CREATE INDEX IF NOT EXISTS s_c ON sites(client_id); CREATE INDEX IF NOT EXISTS i_t ON insps(item_id, done_on); CREATE INDEX IF NOT EXISTS d_s ON looks(site_id, done_on); CREATE INDEX IF NOT EXISTS w_t ON finds(site_id, item_id, state); CREATE INDEX IF NOT EXISTS p_t ON permits(item_id, state); CREATE INDEX IF NOT EXISTS f_o ON files(owner, owner_id); CREATE INDEX IF NOT EXISTS l_c ON logs(client_id)');
    if ($new && KT_DEMO) kt_demo_seed($db);
    $db->exec('PRAGMA user_version=' . KT_SCHEMA);
}
/** まとめて書く。途中で失敗したら、全部を元に戻す。 */
function kt_tx(callable $f) { $db = kt_db(); if ($db->inTransaction()) return $f(); $db->exec('BEGIN IMMEDIATE'); try { $r = $f(); $db->exec('COMMIT'); return $r; } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $x) { } throw $e; } }
function kt_log(int $client, string $act): void { kt_exec('INSERT INTO logs (client_id, at, who, act) VALUES (?, ?, ?, ?)', array($client, kt_now(), (string)(kt_me()['name'] ?? '設定'), mb_substr($act, 0, 300))); }
/** 数は数のまま渡す（文字として渡すと、式と比べたときに一致しない）。 */
function kt_stmt(string $sql, array $a): PDOStatement { $s = kt_db()->prepare($sql); foreach (array_values($a) as $i => $v) $s->bindValue($i + 1, $v, is_int($v) || is_bool($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR)); $s->execute(); return $s; }
function kt_one(string $sql, array $a = array()): ?array { return kt_stmt($sql, $a)->fetch() ?: null; }
function kt_all(string $sql, array $a = array()): array { return kt_stmt($sql, $a)->fetchAll(); }
function kt_exec(string $sql, array $a = array()): void { kt_stmt($sql, $a); }
function kt_count(string $sql, array $a = array()): int { return (int)array_values(kt_one($sql, $a) ?? array(0))[0]; }
function kt_set(string $k, ?string $v = null): string
{
    if ($v !== null) { kt_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(kt_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
function kt_insert(string $table, array $v): int
{
    $v += array('created_at' => kt_now(), 'updated_at' => kt_now());
    kt_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)kt_db()->lastInsertId();
}
function kt_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = kt_now();
    kt_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function kt_get(string $table, int $id): ?array { return $id ? kt_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }

/* ================= ログイン（1人ずつ） ================= */
function kt_new_stamp(): string { return bin2hex(random_bytes(12)); }
/** 入った印。置いたフォルダ・人・役割・合言葉のハッシュ・stamp から作り、開くたびに確かめる（同じホストに複数置いても混ざらない・停止や変更ですぐ止まる）。 */
function kt_fp(array $u): string { return hash('sha256', implode("\0", array(KT_HOME, realpath(KT_DATA_DIR) ?: KT_DATA_DIR, $u['id'], $u['role'], $u['client_id'], $u['hash'], $u['stamp']))); }
function kt_session_start(): void
{
    session_name('kkanban_' . substr(hash('sha256', KT_HOME . "\0" . KT_DATA_DIR), 0, 12));
    ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1'); ini_set('session.gc_maxlifetime', '28800');
    session_set_cookie_params(array('lifetime' => 0, 'path' => kt_path(), 'secure' => kt_https(), 'httponly' => true, 'samesite' => 'Lax'));
    session_start();
}
/** いま入っている人。毎回データベースを読み、停止・合言葉の変更・役割の変更があれば、入っていないものとする。 */
function kt_me(): ?array
{
    static $me = false, $key = ''; $k = serialize($_SESSION['kt_in'] ?? null); if ($me !== false && $k === $key) return $me; $key = $k;
    if (KT_DEMO) { $r = (string)($_SESSION['kt_demo_role'] ?? 'office'); if (!isset(kt_roles()[$r])) $r = 'office'; return $me = array('id' => array('office' => 1, 'tech' => 2, 'shop' => 3)[$r], 'name' => array('office' => '見本 一子', 'tech' => '見本 二郎', 'shop' => '見本 みどり（店長）')[$r], 'login' => 'demo', 'role' => $r, 'client_id' => $r === 'shop' ? 1 : 0, 'qual' => $r === 'tech' ? '（見本）屋外広告物点検技能講習修了 第000号' : ''); }
    $s = $_SESSION['kt_in'] ?? null; if (!is_array($s)) return $me = null; $u = kt_get('users', (int)($s['id'] ?? 0));
    if (!$u || (int)$u['active'] !== 1 || !hash_equals(kt_fp($u), (string)($s['fp'] ?? '')) || !kt_client_ok($u)) return $me = null;
    return $me = $u;
}
/** お店の人は、受け持ちが続いているあいだだけ入れる。 */
function kt_client_ok(array $u): bool { return $u['role'] !== 'shop' || kt_one("SELECT id FROM clients WHERE id = ? AND end_on = ''", array((int)$u['client_id'])) !== null; }
function kt_in(): bool { return kt_me() !== null; }
function kt_office(): bool { return (kt_me()['role'] ?? '') === 'office'; }
function kt_shop(): bool { return (kt_me()['role'] ?? '') === 'shop'; }
/** お店の人なら、自分の会社の番号。ほかは 0（全部見える）。入っていない人は -1（何も見えない）。 */
function kt_scope(): int { $m = kt_me(); return $m === null ? (PHP_SAPI === 'cli' || defined('KT_MCP') ? 0 : -1) : ($m['role'] === 'shop' ? (int)$m['client_id'] : 0); }
function kt_enter(array $u): void { session_regenerate_id(true); $_SESSION = array('kt_in' => array('id' => (int)$u['id'], 'fp' => kt_fp($u))); }
function kt_roles(): array { return array('office' => '事務', 'tech' => '点検の担当', 'shop' => 'お店の人'); }
/** 合言葉の決まり。戻り値はエラーの言葉。 */
function kt_pass_check(string $p, string $login): string
{
    if (mb_strlen($p) < KT_PASS_MIN) return '合言葉は ' . KT_PASS_MIN . ' 文字以上にしてください。'; if (strlen($p) > 72) return '合言葉が長すぎます（72バイトまで）。';
    return $login !== '' && mb_stripos($p, $login) !== false ? '合言葉に、入るときの名前を入れないでください。' : (count(array_unique(mb_str_split($p))) < 4 ? '同じ文字の繰り返しの合言葉は使えません。' : '');
}
/** ほかに、入れる事務の人がいるか（最後の1人を停止・変更させない）。 */
function kt_other_office(int $id): bool { return kt_count("SELECT COUNT(*) FROM users WHERE role = 'office' AND active = 1 AND id <> ?", array($id)) > 0; }
function kt_csrf(): string { if (empty($_SESSION['kt_csrf'])) $_SESSION['kt_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['kt_csrf']) . '">'; }
function kt_csrf_ok(): bool { return isset($_SESSION['kt_csrf'], $_POST['csrf']) && is_string($_POST['csrf']) && hash_equals((string)$_SESSION['kt_csrf'], $_POST['csrf']); }
function kt_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function kt_go(string $url): void { header('Location: ' . $url); }
/* ----- 入力の途中でログインが切れたとき、書いた内容を残す ----- */
/** 書いた内容を戻せる画面。 */
function kt_keep_pages(): array { return array('client_edit', 'site_edit', 'item_edit', 'permit_edit', 'rule_edit', 'look', 'insp_edit', 'find_edit', 'find_new', 'find_reply', 'report'); }
/** このサイトの画面から送られたものか（よそのページが送りつけた文を、書きかけとして残さない）。 */
function kt_same_origin(): bool { $o = (string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''); $p = parse_url($o); return is_array($p) && isset($p['host']) && strcasecmp($p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''), (string)($_SERVER['HTTP_HOST'] ?? '')) === 0; }
/** 送られた内容を、合言葉と写真を除いてまとめる。残せないときは ''。 */
function kt_keep_pack(): string { $a = array_diff_key($_POST, array_flip(array('csrf', 'pass', 'old', 'new', 'new2', 'setup', 'enter', 'keep', 'back', 'del', 'noface'))); $j = json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); return $a && kt_same_origin() && in_array(kt_get_s('p'), kt_keep_pages(), true) && is_string($j) && strlen($j) < 400000 ? $j : ''; }
/** 戻り先の決まった形（このファイルの中の画面だけ）。 */
function kt_back(string $q): string { parse_str($q, $a); $o = array(); foreach ($a as $k => $v) if (is_string($v) && preg_match('/^[a-z_]{1,12}$/', (string)$k) && preg_match('/^[A-Za-z0-9_-]{0,40}$/', $v)) $o[$k] = $v; return in_array($o['p'] ?? '', array('login', 'logout', 'password', 'user_edit', 'role', 'file', 'file_add', 'file_edit', 'client_end', 'csv', 'export'), true) ? '' : http_build_query($o); }
function kt_keep_set(string $back, string $json): void { $a = json_decode($json, true); if (is_array($a) && $a) $_SESSION['kt_keep'] = array('back' => kt_back($back), 'data' => $a); }
/** 欄に出し直すための、送られたままの文字（読めない日付なども、打ったとおりに戻す）。 */
function kt_raw(array $spec, array $src): array { $o = array(); foreach ($spec as $f) { $x = $src[$f['k']] ?? ''; $o[$f['k']] = is_scalar($x) ? mb_scrub((string)$x, 'UTF-8') : ''; } return $o; }
/** いまの画面に、戻す内容があれば返して消す。 */
function kt_keep_take(): ?array { $k = $_SESSION['kt_keep'] ?? null; if (kt_post() || !is_array($k) || ($k['back'] ?? '') !== kt_back((string)($_SERVER['QUERY_STRING'] ?? ''))) return null; unset($_SESSION['kt_keep']); return is_array($k['data']) ? $k['data'] : null; }
const KT_KEEP_NOTE = '書きかけの内容を戻しました。まだ保存していません。中身を確かめて、もう一度保存してください（写真は選び直してください）。';
/**
 * 合言葉を試す回数（10分で、同じ接続元から10回・同じ名前へ20回まちがえるまで）。確かめる前に1回と数え、合っていたら外す。
 * ファイルに鍵を掛けて読み書きするので、同時に何本送られても数え落とさない。false なら止めている。
 */
function kt_gate(string $file, string $login = '', bool $undo = false): bool
{
    $h = @fopen(kt_dir() . '/' . $file, 'c+'); if (!$h) return false;
    flock($h, LOCK_EX); $now = time(); $keys = array('ip:' . (string)($_SERVER['REMOTE_ADDR'] ?? '') => 10); if ($login !== '') $keys['login:' . hash('sha256', mb_strtolower($login))] = 20;
    $a = json_decode((string)stream_get_contents($h), true) ?: array();
    foreach ($a as $k => $ts) { $a[$k] = array_values(array_filter((array)$ts, fn($t) => $t > $now - 600)); if (!$a[$k]) unset($a[$k]); }
    $ok = true; foreach ($keys as $k => $max) if (count($a[$k] ?? array()) >= $max) $ok = false;
    if ($undo) { foreach ($keys as $k => $_) if (!empty($a[$k])) { array_pop($a[$k]); if (!$a[$k]) unset($a[$k]); } } elseif ($ok) foreach ($keys as $k => $_) $a[$k][] = $now;
    ftruncate($h, 0); rewind($h); fwrite($h, (string)json_encode($a)); fflush($h); flock($h, LOCK_UN); fclose($h);
    return $ok;
}

/* ================= 画面の共通部品 ================= */
function kt_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: SAMEORIGIN');
    $robots = !KT_DEMO;   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(KT_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#1d3f78;--ink:#1b2329;--mut:#55626c;--line:#d6deea;--paper:#f5f7fb;--soft:#e6edf8}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:16.5px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #ccd7de}.btn{max-width:100%}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px;white-space:nowrap}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.leak,.lv.trouble,.lv.notfixed,.lv.ng{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near,.lv.draft,.lv.unknown,.lv.hold{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok,.lv.fixed{background:#e7f5ea;color:#1c5e2c;border:1px solid #addcb7}.lv.gray,.lv.na{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}'
       . 'input[type=text],input[type=password],input[type=search],input[type=file],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:10px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}.fg h3.g{grid-column:span 6;border-top:1px dashed var(--line);padding-top:10px;margin:14px 0 0;color:var(--bd)}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#e9eff8;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}td.d{white-space:nowrap}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#eaf1fb;border:1px solid #b9cbe6;color:#1d3f78;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f5ea;border:1px solid #addcb7;color:#1c5e2c;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto;max-width:100%}.bar input[type=search]{max-width:320px}li{overflow-wrap:anywhere}'
       . '.photos{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px}.photos figure{margin:0;background:#f5f7fb;border:1px solid var(--line);border-radius:10px;padding:6px}.photos img{width:100%;height:130px;object-fit:cover;border-radius:6px;display:block}.photos figcaption{font-size:12.5px;color:var(--mut);margin-top:4px;word-break:break-all}.photos .pdf{display:flex;align-items:center;justify-content:center;height:130px;background:#fff;border:1px dashed var(--line);border-radius:6px;font-weight:900;color:var(--bd);text-decoration:none}'
       . '.it{border-top:1px solid var(--line);padding:10px 0}.it>b{display:block;margin-bottom:6px}.seg{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px}.seg.s6{grid-template-columns:repeat(6,minmax(0,1fr))}.seg label{position:relative;display:block}.seg input{position:absolute;opacity:0;width:100%;height:100%;margin:0;cursor:pointer}.seg span{display:flex;align-items:center;justify-content:center;text-align:center;min-height:46px;border:2px solid var(--line);border-radius:11px;padding:6px 5px;font-size:13.5px;font-weight:800;line-height:1.35;background:#fff;color:var(--mut)}.seg input:focus-visible+span{outline:3px solid #8fb0e0}.seg input:checked+span{border-color:#8a949b;background:#eef0f2;color:var(--ink)}.seg input[data-k=ok]:checked+span{border-color:#2f8a4a;background:#e7f5ea;color:#1c5e2c}.seg input[data-k=mid]:checked+span{border-color:#c98a00;background:#fff4d6;color:#7a5200}.seg input[data-k=bad]:checked+span{border-color:#c03b3b;background:#fdeaea;color:#a11d1d}.it textarea{min-height:54px;margin-top:8px}@media(max-width:760px){.seg,.seg.s6{grid-template-columns:repeat(3,minmax(0,1fr))}.save{position:sticky;bottom:0;background:#fff;padding:10px 0;margin:0;border-top:1px solid var(--line);z-index:3}.save .btn{flex:1}}'
       . 'details.box{background:#f8fafd;border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
       . '.nw{white-space:nowrap}.lnk{border:0;background:none;color:var(--mut);text-decoration:underline;font:inherit;cursor:pointer;padding:0}h3.g{color:var(--bd)}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}.scroll-x>table{min-width:680px}.scroll-x>table.stack{min-width:0}.stack,.stack tbody,.stack tr,.stack td{display:block}.stack tr:first-child{display:none}.stack tr{border-bottom:1px solid var(--line);padding:8px 0}.stack td{border:0;padding:3px 0}}'
       . '@media print{header.top,.noprint,footer,.demo,.owner-bar{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}
function kt_top(string $on = ''): void
{
    $r = kt_me()['role'] ?? ''; $me = $on !== 'login' ? kt_me() : null;
    $tabs = $r === 'office' ? array('' => 'ホーム', 'sites' => '建物と看板', 'permits' => '許可の期限', 'due' => '点検の期限', 'insps' => '点検の記録', 'looks' => 'お店の目視', 'finds' => '異常と直し', 'report' => '報告書', 'rules' => '自治体の決まり', 'stats' => '集計', 'clients' => 'お客様')
        : ($r === 'tech' ? array('' => 'きょうの点検', 'sites' => '建物と看板', 'insps' => '点検の記録', 'looks' => 'お店の目視', 'finds' => '異常と直し', 'rules' => '自治体の決まり') : array('' => 'ホーム', 'sites' => '建物と看板', 'looks' => '目視の記録', 'finds' => '異常と直し', 'permits' => '許可の期限', 'report' => '届いた報告書'));
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(kt_u()) . '"><img src="kkanbantenken-mascot.png" width="32" height="36" alt="Kurage"><span>' . KT_NAME . '<small>' . h(KT_ORG_NAME) . ($me ? '・' . h($me['name'] . '（' . kt_roles()[$me['role']] . '）') : '') . '</small></span></a>';
    if ($me) { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(kt_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (KT_DEMO) { echo '<div class="demo bar" style="justify-content:space-between"><span>これはデモです。入っているのは架空の看板会社・店・ビルの見本で、あなた専用です（ほかの人には見えません）。2日たつと消えます。</span><form method="post" class="bar" action="' . h(kt_u('role')) . '">' . kt_csrf(); foreach (kt_roles() as $k => $l) if ($k !== $r) echo '<button class="btn gray sm" name="role" value="' . $k . '">' . h($l) . 'の画面にする</button>'; echo '</form></div>'; }
}
/** 画面と印刷の下に必ず出す断り。 */
function kt_disclaimer(): string { return 'この台帳は、点検した人が見た範囲の記録です。看板が落ちない・倒れないことの証明でも、条例に合っていることの判定でもありません。「未確認」「見られない」は、異常が無いという意味ではありません。点検が要る看板・点検できる人・許可の期間は自治体で違うので、その自治体の窓口で確かめてください。'; }
function kt_foot(): void
{
    $me = http_response_code() === 200 || kt_in() ? kt_me() : null;
    echo '<p class="mut noprint" style="margin-top:16px">' . h(kt_disclaimer()) . ($me ? '確かめる先は <a href="' . h(kt_u('seido')) . '">決まりと出どころ</a> に載せています。' : '') . '</p></div><footer>' . KT_NAME;
    if ($me) echo '　<a href="' . h(kt_u('seido')) . '">決まりと出どころ</a>';
    if (kt_office()) echo '　<a href="' . h(kt_u('users')) . '">使う人</a>　<a href="' . h(kt_u('settings')) . '">設定</a>';
    if (!KT_DEMO && $me) echo '　<a href="' . h(kt_u('password')) . '">自分の合言葉</a>　<form method="post" action="' . h(kt_u('logout')) . '" style="display:inline">' . kt_csrf() . '<button class="lnk">ログアウト</button></form>';
    if (KT_DEMO) echo '<p style="margin:6px 0">これはデモです。<a href="./#ref=kkanbantenken-demo-foot">製品の説明を見る</a></p>';
    echo '</footer></body></html>';
}
function kt_404(string $why = '見つかりません', int $code = 404): void { http_response_code($code); kt_head($why . '｜' . KT_NAME); kt_top('x'); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(kt_u()) . '">はじめの画面へ</a></div>'; kt_foot(); }
function kt_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . nl2br(h($err)) . '</div>' : ''); }
function kt_tag(string $cls, string $text): string { return '<span class="lv ' . h($cls) . '">' . h($text) . '</span>'; }
function kt_flash(?string $s = null): string { if ($s !== null) { $_SESSION['kt_flash'] = $s; return ''; } $m = (string)($_SESSION['kt_flash'] ?? ''); unset($_SESSION['kt_flash']); return $m; }
/** 期限の文字（画面と印刷の両方で使う）。分からないものは「未確認」。 */
function kt_due_text(array $d): string
{
    if ($d['st'] === 'unknown') return '未確認'; if ($d['st'] === 'na') return $d['why'];
    $n = kt_days(kt_today(), $d['date']); return $d['date'] . '（' . ($n < 0 ? -$n . '日過ぎた' : 'あと' . $n . '日') . '）';
}
function kt_due_cell(array $d): string
{
    if ($d['st'] === 'na') { $x = explode('（', $d['why'], 2); return kt_tag('gray', $x[0]) . (isset($x[1]) ? '<br><span class="mut">' . h(mb_substr($x[1], 0, -1)) . '</span>' : ''); } $why = '<br><span class="mut">' . h($d['why']) . '</span>'; if ($d['st'] === 'unknown') return kt_tag('unknown', '未確認') . $why;
    $n = kt_days(kt_today(), $d['date']); return '<b class="nw">' . h($d['date']) . '</b> ' . kt_tag($d['st'], $n < 0 ? -$n . '日過ぎた' : 'あと' . $n . '日') . $why;
}
function kt_json(string $s): array { $a = json_decode($s, true); return is_array($a) ? $a : array(); }
function kt_judge_tag(string $j): string { $x = kt_judges()[$j] ?? null; return $x ? kt_tag($x[1], $x[0]) : kt_tag('unknown', '未確認'); }
function kt_u_na(string $x): string { return $x !== '' ? h($x) : kt_tag('unknown', '未確認'); }
function kt_get_i(string $k): int { return is_scalar($_GET[$k] ?? 0) ? (int)($_GET[$k] ?? 0) : 0; }
function kt_get_s(string $k): string { return is_string($_GET[$k] ?? '') ? ($_GET[$k] ?? '') : ''; }
function kt_post_s(string $k, int $n = 300): string { return is_string($_POST[$k] ?? '') ? mb_substr(trim(mb_scrub($_POST[$k] ?? '', 'UTF-8')), 0, $n) : ''; }
function kt_once(?array $src = null): string { $x = ($src ?? $_POST)['once'] ?? null; return is_string($x) && preg_match('/^[a-f0-9]{24}$/', $x) ? $x : bin2hex(random_bytes(12)); }
function kt_once_js(): string { return '<script>(function(){var f=document.querySelector("form[data-once]");if(!f)return;f.addEventListener("submit",function(e){if(f.dataset.sent){e.preventDefault();return}f.dataset.sent=1});addEventListener("pageshow",function(){delete f.dataset.sent})})()</script>'; }
function kt_begin(string $title, string $tab, string $btn = '', string $err = ''): void { kt_head($title . '｜' . KT_NAME); kt_top($tab); echo kt_msgs(kt_flash(), $err) . kt_h1($title, $btn); }
function kt_card(string $h, string $body): string { return '<div class="card"><h2>' . h($h) . '</h2>' . $body . '</div>'; }

function kt_fields(array $spec, array $v): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        if (!empty($f['g'])) $o .= '<h3 class="g" data-g="' . h($k) . '">' . h($f['g']) . '</h3>';
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : ''); $help = !empty($f['help']) ? '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>' : '';
        if ($t === 'check') { $o .= '<div class="' . $w . '" data-f="' . h($k) . '"><label class="c"><input type="checkbox" id="f_' . h($k) . '" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . $help . '</div>'; continue; }
        $o .= '<div class="' . $w . '" data-f="' . h($k) . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if ($t === 'select' || $t === 'ref') { $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($f['o'] ?? array('' => '（なし）') as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>'; }
        elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '">' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($val) . '" placeholder="' . h($f['ph'] ?? ($t === 'date' ? '2026-04-01' : '')) . '"' . ($t === 'num' ? ' inputmode="decimal"' : '') . ($t === 'date' ? ' autocomplete="off"' : '') . '>';
        $o .= $help . '</div>';
    }
    return $o . '</div>';
}
/** 送られた値を欄の決まりで読む。戻り値は [値, エラー]。読めない値は、黙って空にしない。 */
function kt_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $in = $src[$k] ?? ''; $in = is_scalar($in) ? (string)$in : '';
        if ($t === 'check') { $v[$k] = $in !== '' && $in !== '0' ? 1 : 0; continue; }
        $raw = trim(mb_scrub($in, 'UTF-8')); $e = '';
        if (!empty($f['req']) && $raw === '') $e = $f['l'] . ($t === 'select' ? 'を選んでください。' : 'を入れてください。');
        if ($t === 'date' && $raw !== '') { $d = kt_date($raw); if ($d === '') $e = $f['l'] . '「' . mb_substr($raw, 0, 30) . '」は、暦に無いか読めない日付です。2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'num' && $raw !== '') { $x = kt_num($raw, (float)$f['max']); if ($x === null) $e = $f['l'] . '「' . mb_substr($raw, 0, 30) . '」は、' . $f['max'] . ' までの数（小数は2けたまで）で入れてください。'; $raw = $x ?? $raw; }
        if ($t === 'setym' && $raw !== '') { $x = kt_setym($raw); if ($x === null) $e = $f['l'] . '「' . mb_substr($raw, 0, 30) . '」は、2012・2012-04・平成24年4月 のように、今日までの年月で入れてください。'; $raw = $x ?? $raw; }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) { $e = $f['l'] . 'の値が選ぶ欄にありません。'; $raw = ''; }
        if ($e !== '' && $err === '') $err = $e;
        $v[$k] = mb_substr((string)$raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    return array($v, $err);
}
function kt_h1(string $t, string $btn = ''): string { return '<div class="bar" style="justify-content:space-between"><h1>' . h($t) . '</h1><div class="bar noprint">' . $btn . '</div></div>'; }
function kt_a(string $label, string $p, array $q = array(), string $cls = 'btn ghost sm'): string { return '<a class="' . $cls . '" href="' . h(kt_u($p, $q)) . '">' . h($label) . '</a>'; }
/** $stack=true は、スマホで1行ずつ縦に並べる（押す所が画面の外に出ないように）。 */
function kt_table(array $head, array $rows, string $empty, bool $stack = false): string
{
    if (!$rows) return '<p class="mut">' . h($empty) . '</p>';
    $o = '<div class="scroll-x"><table' . ($stack ? ' class="stack"' : '') . '><tr>'; foreach ($head as $x) $o .= '<th>' . h($x) . '</th>'; $o .= '</tr>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach ($r as $c) $o .= '<td>' . $c . '</td>'; $o .= '</tr>'; }
    return $o . '</table></div>';
}
/** 登録と直しの共通の形。 */
function kt_edit_form(string $title, array $spec, array $v, string $err, string $del, string $tab, string $lead = '', string $extra = '', string $kept = ''): void
{
    kt_head($title . '｜' . KT_NAME); kt_top($tab);
    echo $kept . '<div class="card"><h1>' . h($title) . '</h1>' . ($lead !== '' ? '<p class="mut">' . h($lead) . '</p>' : '') . kt_msgs(kt_flash(), $err) . '<form method="post">' . kt_csrf() . kt_fields($spec, $v) . $extra . '<p style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form>'
       . ($del !== '' ? '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。よろしいですか？\')">' . kt_csrf() . '<button class="btn gray sm" name="del" value="1">' . h($del) . '</button></form>' : '') . '</div>';
    kt_foot();
}
/* ----- 写真・書類 ----- */
function kt_files(string $owner, int $id, bool $pub = false): array { return kt_all('SELECT * FROM files WHERE owner = ? AND owner_id = ?' . ($pub ? ' AND pub = 1' : '') . ' ORDER BY id', array($owner, $id)); }
/** 写真を読み直して書き出す。スマホの写真に入っている撮影の場所（GPS）などの情報は、ここで落ちる。長い辺は 1600px まで。戻り値はエラーの言葉。 */
function kt_photo_write(string $src, string $mime, string $dst): string
{
    $s = @getimagesize($src); if (!$s || $s[0] < 1 || $s[1] < 1) return '写真を読めませんでした。';
    if ($s[0] * $s[1] > 50000000) return '写真の画素数が大きすぎます（5,000万画素まで）。';
    @ini_set('memory_limit', '512M'); $im = $mime === 'image/png' ? @imagecreatefrompng($src) : @imagecreatefromjpeg($src); if (!$im) return '写真を読めませんでした。';
    $o = 1; if ($mime === 'image/jpeg' && function_exists('exif_read_data')) $o = (int)((@exif_read_data($src) ?: array())['Orientation'] ?? 1);
    $k = min(1, 1600 / max($s[0], $s[1])); $w = max(1, (int)round($s[0] * $k)); $h = max(1, (int)round($s[1] * $k));
    $n = imagecreatetruecolor($w, $h); imagefill($n, 0, 0, imagecolorallocate($n, 255, 255, 255)); imagecopyresampled($n, $im, 0, 0, 0, 0, $w, $h, $s[0], $s[1]); imagedestroy($im);
    $deg = array(3 => 180, 6 => -90, 8 => 90)[$o] ?? 0; if ($deg) { $r = imagerotate($n, $deg, 0); if ($r) $n = $r; }
    return imagejpeg($n, $dst, 82) ? '' : '写真を置けませんでした。';
}
/** アップロードされたファイルを置く。写真は JPEG に書き直す。PDF は図面・許可書・調査の報告書などの書類だけ。戻り値はエラーの言葉（'' なら置けた・送られていない）。 */
function kt_save_file(string $owner, int $id, int $client, array $f, string $caption = '', int $pub = 0, bool $noface = false, string $tag = ''): string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if ($f['error'] !== UPLOAD_ERR_OK) return 'ファイルを受け取れませんでした（大きすぎる可能性があります）。';
    $max = (KT_DEMO ? 3 : (int)KT_FILE_MAX_MB) * 1024 * 1024; if ($f['size'] > $max) return 'ファイルは ' . ($max / 1048576) . 'MB までです。';
    if (!$noface) return 'ファイルは保存していません。通行人の顔と車のナンバーが写っていないことを見て、印を付けてから、もう一度選んでください。';
    $w = $pub ? kt_overclaim($caption) : ''; if ($w !== '') return '写真の説明に、約束と受け取られる言葉（' . $w . '）があります。写真は置いていません。';
    $pdf = in_array($owner, array('site', 'item', 'find', 'permit', 'insp'), true); $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 8); $dir = kt_dir() . '/files'; if (!is_dir($dir)) mkdir($dir, 0700, true);
    $mime = str_starts_with($head, "\xFF\xD8\xFF") ? 'image/jpeg' : ($head === "\x89PNG\r\n\x1A\n" ? 'image/png' : ($pdf && str_starts_with($head, '%PDF-') ? 'application/pdf' : ''));
    if ($mime === '') return $pdf ? 'ファイルは PDF・JPEG・PNG を選んでください。' : '写真は JPEG か PNG を選んでください。';
    $name = bin2hex(random_bytes(12)) . ($mime === 'application/pdf' ? '.pdf' : '.jpg');
    if ($mime === 'application/pdf') { if (!copy($f['tmp_name'], $dir . '/' . $name)) return 'ファイルを置けませんでした。'; }
    else { $e = kt_photo_write($f['tmp_name'], $mime, $dir . '/' . $name); if ($e !== '') return $e; $mime = 'image/jpeg'; }
    kt_insert('files', array('owner' => $owner, 'owner_id' => $id, 'client_id' => $client, 'name' => mb_substr(basename((string)$f['name']), 0, 120), 'path' => $name, 'mime' => $mime, 'size' => (int)filesize($dir . '/' . $name), 'caption' => mb_substr(trim(mb_scrub($caption, 'UTF-8')), 0, 120), 'pub' => $pub, 'tag' => isset(kt_photo_tags()[$tag]) && $mime === 'image/jpeg' ? $tag : ''));
    return '';
}
/** 複数のファイル（name="photo[]"）をまとめて置く。 */
function kt_save_files(string $owner, int $id, int $client): string
{
    $files = $_FILES['photo'] ?? array(); if (!isset($files['name']) || !is_array($files['name'])) return ''; $errs = array(); $cap = kt_post_s('cap', 120); $pub = isset($_POST['pub']) ? 1 : 0; $nf = isset($_POST['noface']); $tg = kt_post_s('ptag', 10);
    foreach (array_keys($files['name']) as $i) { $e = kt_save_file($owner, $id, $client, array('name' => $files['name'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]), $cap, $pub, $nf, $tg); if ($e !== '') $errs[] = $e; }
    return implode(' ', array_unique($errs));
}
/** 写真の欄（どの画面でも同じ）。人の顔と車のナンバーが写っていないことを見た印が無い写真は、サーバーが受け取らない。 */
function kt_photo_field(string $ph, bool $pdf = false, bool $pub = true, string $tag = ''): string
{
    $o = '<h3 class="g" style="margin-top:14px">写真' . ($pdf ? '・書類' : '') . '</h3><div class="fg"><div class="w2"><label class="f" for="ptag">何の写真か（同じ種類をまとめて選びます）</label><select id="ptag" name="ptag"><option value="">（選ばない）</option>'; $cur = kt_post_s('ptag', 10) ?: $tag;
    foreach (kt_photo_tags() as $k => $l) $o .= '<option value="' . $k . '"' . ($cur === $k ? ' selected' : '') . '>' . h($l) . '</option>';
    return $o . '</select></div><div class="w2"><label class="f" for="cap">説明</label><input type="text" id="cap" name="cap" value="' . h(kt_post_s('cap', 120)) . '" placeholder="' . h($ph) . '"></div></div><div style="margin-top:8px"><input type="file" name="photo[]" multiple accept="image/jpeg,image/png' . ($pdf ? ',application/pdf' : '') . '" data-shrink aria-label="写真"><p class="mut shr" style="margin:4px 0"></p></div><label class="c"><input type="checkbox" name="noface" value="1"> <span>通行人の顔と車のナンバーが写っていないことを、1枚ずつ見た</span></label>' . ($pub ? '<label class="c"><input type="checkbox" name="pub" value="1" checked> <span>報告書に載せる</span></label>' : '<input type="hidden" name="pub" value="1">') . '<p class="mut">撮った場所の情報（GPS）は、保存のときに落とします。</p>';
}
function kt_files_block(string $owner, int $id): string
{
    $fs = kt_files($owner, $id); if (!$fs) return '<p class="mut">まだありません。</p>'; $o = '<div class="photos">';
    foreach ($fs as $f) {
        $u = h(kt_u('file', array('id' => $f['id']))); $n = h($f['caption'] !== '' ? $f['caption'] : ($f['mime'] === 'application/pdf' ? $f['name'] : '写真 ' . $f['id']));
        $o .= '<figure><a ' . ($f['mime'] === 'application/pdf' ? 'class="pdf" ' : '') . 'href="' . $u . '" target="_blank" rel="noopener">' . ($f['mime'] === 'application/pdf' ? 'PDF' : '<img src="' . $u . '" alt="' . $n . '" loading="lazy">') . '</a><figcaption>' . ($f['tag'] !== '' ? '<b>' . h(kt_photo_tags()[$f['tag']] ?? '') . '</b> ' : '') . $n . (in_array($owner, array('insp', 'find', 'item', 'look'), true) && $f['mime'] !== 'application/pdf' ? '<br>' . kt_tag((int)$f['pub'] ? 'ok' : 'gray', (int)$f['pub'] ? '報告書に載せる' : '社内だけ') : '') . '</figcaption>';
        if (kt_office()) $o .= '<form method="post" class="bar" action="' . h(kt_u('file_edit', array('id' => $f['id']))) . '">' . kt_csrf() . (in_array($owner, array('insp', 'find', 'item', 'look'), true) && $f['mime'] !== 'application/pdf' ? '<button class="btn gray sm" name="pub" value="' . ((int)$f['pub'] ? 0 : 1) . '">' . ((int)$f['pub'] ? '社内だけにする' : '報告書に載せる') . '</button>' : '') . '<button class="btn gray sm" name="del" value="1" onclick="return confirm(\'このファイルを消します。元に戻せません。\')">消す</button></form>';
        $o .= '</figure>';
    }
    return $o . '</div>';
}
function kt_delete_files(string $owner, int $id): void { foreach (kt_files($owner, $id) as $f) @unlink(kt_dir() . '/files/' . basename((string)$f['path'])); kt_exec('DELETE FROM files WHERE owner = ? AND owner_id = ?', array($owner, $id)); }
/** 送る前に、スマホの中で写真を小さくする（電波の弱い所でも送れるように）。できない端末では、そのまま送る。 */
function kt_shrink_js(): string
{
    return '<script>document.querySelectorAll("input[type=file][data-shrink]").forEach(function(el){el.addEventListener("change",async function(){if(el.dataset.busy||!window.createImageBitmap||!window.DataTransfer)return;var f=el.closest("form"),bs=f.querySelectorAll("button"),n=el.parentNode.querySelector(".shr");el.dataset.busy=1;bs.forEach(function(b){b.disabled=true});n.textContent="写真を準備しています…";try{var dt=new DataTransfer();for(var x of el.files){if(!/^image\/(jpeg|png)$/.test(x.type)){dt.items.add(x);continue}try{var b=await createImageBitmap(x,{imageOrientation:"from-image"}),k=Math.min(1,1600/Math.max(b.width,b.height)),c=document.createElement("canvas");c.width=Math.round(b.width*k);c.height=Math.round(b.height*k);var g=c.getContext("2d");g.fillStyle="#fff";g.fillRect(0,0,c.width,c.height);g.drawImage(b,0,0,c.width,c.height);var y=await new Promise(function(r){c.toBlob(r,"image/jpeg",0.82)});dt.items.add(y?new File([y],x.name.replace(/\.\w+$/,"")+".jpg",{type:"image/jpeg"}):x)}catch(e){dt.items.add(x)}}el.files=dt.files}catch(e){}n.textContent=el.files.length+" 枚";bs.forEach(function(b){b.disabled=false});delete el.dataset.busy})})</script>';
}

function kt_csv_out(string $name) { header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv')); $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o; }
/** 表計算で式として動く頭の文字（前に空白や改行があっても、全角でも）には ' を付ける。数だけの値はそのまま。 */
function kt_csv_cell($x): string { $x = (string)$x; return preg_match('/^[\s\x{3000}\x00-\x1F]*[=+\-@＝＋－＠|%]/u', $x) && !preg_match('/^-?\d+(\.\d+)?$/D', $x) || preg_match('/^[\t\r\n]/', $x) ? "'" . $x : $x; }
function kt_put($o, array $row): void { fputcsv($o, array_map('kt_csv_cell', $row), ',', '"', ''); }
