<?php
/**
 * 看板点検台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた kkanbantenken.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI ができるのは、読むことと、点検の記録・異常・報告書のまとめの下書きを作ることだけ。下書きは人が台帳の画面で確かめるまで、記録・期限・報告に入らない。
 * お客様の連絡先と所在地・社内のメモ・写真・使う人の一覧は、サーバーの側で出さない。
 *
 * サーバー側の準備: kkanbantenken_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KT_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add kkanbantenken \
 *     -e KKANBAN_URL=https://example.co.jp/kanban/kkanbantenken.php \
 *     -e KKANBAN_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/kkanbantenken_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KKANBAN_URL') ?: '';
$TOKEN = getenv('KKANBAN_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KKANBAN_URL と KKANBAN_TOKEN を環境変数で渡してください。\n例: claude mcp add kkanbantenken -e KKANBAN_URL=https://example.co.jp/kanban/kkanbantenken.php -e KKANBAN_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KKANBAN_URL は https:// で指定してください（合言葉とお客様の情報が平文で流れるため）。\n");
    exit(1);
}

function kt_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KKANBAN-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KKANBAN_URL が kkanbantenken.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$int = fn(string $d) => ['type' => 'integer', 'description' => $d];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$en = fn(array $e, string $d) => ['type' => 'string', 'enum' => $e, 'description' => $d];
$T = [
    'summary' => ['概要：建物と看板の数、許可・点検・有資格者の点検の期限を過ぎた、近い、未確認の数、落ちるおそれがあるのに手当てがまだの異常、AI の下書きの数。', $S([])],
    'sites' => ['建物・店の一覧（お客様の名前・自治体・点検の間隔・お店の目視のいま）。連絡先と所在地は出さない。', $S([])],
    'items' => ['1つの建物の看板の一覧（番号・種類・高さ・面積・付けた年月・許可・期限・最後の見立て）。撤去した看板も入る。', $S(['site_id' => $int('建物の id')], ['site_id'])],
    'item' => ['1枚の看板の許可・点検の記録・異常と直しの履歴。', $S(['item_id' => $int('看板の id')], ['item_id'])],
    'permits' => ['許可の期限を過ぎた・近い・未確認のものと、更新の前にそろえるもののいま。申請が通ることを示すものではない。', $S(['all' => ['type' => 'boolean', 'description' => 'まだ先のものも読む']])],
    'due' => ['点検の期限と、有資格者の点検の期限を過ぎた・近い・未確認の看板。', $S(['site_id' => $int('建物の id。省くと全部')])],
    'finds' => ['異常と直し。初めは済んでいないものだけ。may_fall は、落ちる・倒れるおそれがあると人が見たもの。', $S(['site_id' => $int('建物の id。省くと全部'), 'include_done' => ['type' => 'boolean', 'description' => '済んだもの・直さないものも読む']])],
    'looks' => ['1つの建物の、お店の人の目視（新しい40回）。印の無い看板は「見ていない」。', $S(['site_id' => $int('建物の id')], ['site_id'])],
    'report' => ['1つの建物の、期間の報告書の材料。', $S(['site_id' => $int('建物の id'), 'from' => $str('期間の始まり（2026-04-01）'), 'to' => $str('期間の終わり')], ['site_id', 'from', 'to'])],
    'draft_inspection' => ['点検の記録の下書きを作る。人が台帳の画面で確かめるまで記録にならない。見ていない項目は推し量らず、checks に入れない（未確認のまま残る）。写真だけから、さびの深さや落ちるかどうかを決めない。', $S(['item_id' => $int('看板の id'), 'done_on' => $str('点検した日（2026-04-01・今日まで）'), 'kind' => $en(['me', 'pro', 'deep', 'rinji'], 'me=目で見る点検・pro=有資格者の点検（資格と、近づいて見たことが要る）・deep=詳しい調査・rinji=強風や地震のあと'), 'way' => $en(['ground', 'roof', 'ladder', 'lift', 'cam'], 'どこから見たか。ground=地上・roof=屋上や窓・ladder=はしごや脚立・lift=高所作業車や足場・cam=カメラやドローン'), 'person' => $str('点検した人'), 'qual' => $str('点検した人の資格の名前と番号（本人が書いたとおりに）'), 'org' => $str('点検した会社（自社なら省く）'),
        'checks' => ['type' => 'object', 'description' => '見た項目だけ。ok=良好・watch=経過を見る・fix=直しが要る（watch と fix は notes が要る）・nosee=見られない・na=該当する部分が無い。katamuki=傾き kiso=基礎と根元 sabi=鉄骨のさび tsugi=骨組みのつなぎ目 bolt=ボルト anchor=アンカーと取付プレート yousetsu=溶接とコーキング kabe=付いている壁や柱 banmen=表示面の板 yogore=汚れとはがれ osae=側板と押さえ soko=底と水抜き穴 tentou=点灯 kigu=照明器具 denki=配線と分電盤 fuzoku=飾りと振れ止め hirai=避雷針 sonota=そのほか', 'additionalProperties' => ['type' => 'string', 'enum' => ['ok', 'watch', 'fix', 'nosee', 'na']]],
        'notes' => ['type' => 'object', 'description' => '項目ごとのようす。キーは checks と同じ', 'additionalProperties' => ['type' => 'string']], 'judge' => $en(['keep', 'watch', 'fix', 'deep', 'hurry'], '点検した人の見立て。keep=いまのまま使う・watch=経過を見る（next_on が要る）・fix=直すことを提案・deep=詳しい調査に回す・hurry=人を近づけない、すぐ手当て'), 'why' => $str('見立ての理由'), 'next_on' => $str('次に見る日'), 'findings' => $str('看板のようすと次にすること（報告に載る。安全・落ちないとは書かない）'), 'by' => $str('下書きを作った者の名前')], ['item_id', 'done_on', 'kind', 'way', 'person', 'checks', 'judge'])],
    'draft_finding' => ['異常の下書きを作る（通行人の電話やメールの中身をまとめるときなど）。人が確かめるまで一覧に入らない。連絡した人の名前や電話番号は入れない。', $S(['item_id' => $int('看板の id（建物の全体なら省いて site_id）'), 'site_id' => $int('建物の id'), 'found_on' => $str('見つけた日・連絡を受けた日'), 'source' => $en(['look', 'insp', 'call', 'storm', 'city', 'other'], 'look=お店の目視・insp=点検・call=通行人や近所・storm=強風や地震のあと・city=役所・other=そのほか'), 'what' => $str('異常のようす'), 'may_fall' => ['type' => 'boolean', 'description' => '落ちる・倒れるおそれがあると人が言っているときだけ true'], 'person' => $str('見つけた人（役割だけ）'), 'by' => $str('下書きを作った者の名前')], ['found_on', 'source', 'what'])],
    'draft_report' => ['報告書の「お客様へのまとめ」の下書きを作る。人が画面で確かめるまで報告書に入らない。未確認のことを「問題なし」と書かない。', $S(['site_id' => $int('建物の id'), 'from' => $str('期間の始まり（2026-04-01）'), 'to' => $str('期間の終わり'), 'comment' => $str('まとめ'), 'by' => $str('下書きを作った者の名前')], ['site_id', 'from', 'to', 'comment'])],
    'rules' => ['自治体ごとの決まりの表（この会社が入れた値・確かめた日・出どころ）と、法令の決まり、確かめる先。', $S([])],
];
$TOOLS = []; $MAP = []; foreach ($T as $k => $x) { $TOOLS[] = ['name' => 'kt_' . $k, 'description' => $x[0], 'inputSchema' => $x[1]]; $MAP['kt_' . $k] = $k; }

function reply($id, array $result): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }
function reply_err($id, int $code, string $msg): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $m = json_decode($line, true);
    if (!is_array($m)) { reply_err(null, -32700, 'Parse error'); continue; }
    $id = $m['id'] ?? null;
    $method = (string)($m['method'] ?? '');
    if ($id === null) { continue; }   // 通知（notifications/initialized など）には返事をしない
    switch ($method) {
        case 'initialize':
            reply($id, ['protocolVersion' => (string)($m['params']['protocolVersion'] ?? '2025-06-18'), 'capabilities' => ['tools' => new stdClass()],
                'serverInfo' => ['name' => 'kkanbantenken', 'version' => '0.1.0'],
                'instructions' => '看板会社が、お客様の看板を1枚ずつ点検し、許可の期限を見張る台帳の窓口です。記録は点検した人が見た範囲のことで、看板が落ちないことの証明でも、条例に合っていることの判定でもありません。「未確認」「見られない」「見ていない」は異常が無いという意味ではないので、そのまま伝えてください。許可の期間・点検が要る看板・点検できる人は自治体で違います。ある自治体の決まりを、ほかの自治体の決まりとして説明しないでください。落ちるおそれの話が出たら、下書きを作るより先に、下を空けて電話で伝えるよう促してください。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = kt_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
