<?php
/**
 * Kurage 法定点検台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた khoutei.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI は読むだけ：概要、期限（過ぎた・近い・記録が無い・周期が未設定、指摘への処置がまだ、報告がまだ）、設備と点検の予定、点検の記録、年間の予定、業者への依頼、制度の決まり。
 * 登録・変更・削除と、業者へのメールの送信はできない（決めるのは人）。
 *
 * サーバー側の準備: khoutei_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KH_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add khoutei \
 *     -e KHOUTEI_URL=https://example.co.jp/setsubi/khoutei.php \
 *     -e KHOUTEI_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/khoutei_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Claude Code は標準入力をソケットでつなぐ。PHP の default_socket_timeout（60秒）で黙って終わらないようにする
ini_set('default_socket_timeout', '-1');
stream_set_timeout(STDIN, 86400 * 365);

$URL = getenv('KHOUTEI_URL') ?: '';
$TOKEN = getenv('KHOUTEI_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KHOUTEI_URL と KHOUTEI_TOKEN を環境変数で渡してください。\n例: claude mcp add khoutei -e KHOUTEI_URL=https://example.co.jp/setsubi/khoutei.php -e KHOUTEI_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KHOUTEI_URL は https:// で指定してください（合言葉が平文で流れるため）。\n");
    exit(1);
}

function kh_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KHOUTEI-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KHOUTEI_URL が khoutei.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$int = fn(string $d) => ['type' => 'integer', 'description' => $d];
$TOOLS = [
    ['name' => 'kh_summary', 'description' => '概要：拠点・設備・予定の数、期限が過ぎた・近い・記録が無い点検の数、建築基準法 第12条の報告がまだの記録の数、消防用設備等の報告の時期（拠点ごと）、指摘への処置がまだの数。', 'inputSchema' => $S([])],
    ['name' => 'kh_due', 'description' => '期限の一覧：期限が過ぎた・近い・記録が無い・周期が未設定の点検（拠点・設備・点検の種類・根拠・前回・次の目安）、指摘があって処置がまだの記録、報告した日が空の建築基準法 第12条の調査・検査。', 'inputSchema' => $S([])],
    ['name' => 'kh_equipment', 'description' => '設備の台帳と、設備ごとの点検の予定（周期・前回・次の目安）。site で拠点の名前を絞れる。', 'inputSchema' => $S(['site' => $str('拠点の名前の一部。省くと全部')])],
    ['name' => 'kh_records', 'description' => '点検の記録（実施日・業者・結果・指摘・処置・報告した日・保存の期限の目安）。新しい順に300件まで。equipment_id で設備を絞れる。', 'inputSchema' => $S(['equipment_id' => $int('設備の id（kh_equipment で分かる）。省くと全部')])],
    ['name' => 'kh_schedule', 'description' => '年間の予定：設備と点検ごとに、月ごとの記録（済）・過ぎた目安・周期で数えた予定。', 'inputSchema' => $S(['year' => $int('年（例 2027）。省くと今年')])],
    ['name' => 'kh_requests', 'description' => '業者への依頼：指定した月に期限の目安が来る点検（と過ぎている点検）を業者ごとにまとめたもの。メールは送らない。', 'inputSchema' => $S(['month' => $str('2027-01 のような年月。省くと来月')])],
    ['name' => 'kh_rules', 'description' => '制度の決まり：点検の種類ごとの根拠の条・周期・点検する人・報告・記録の保存と、確かめた法令の版。', 'inputSchema' => $S([])],
];
$MAP = ['kh_summary' => 'summary', 'kh_due' => 'due', 'kh_equipment' => 'equipment', 'kh_records' => 'records', 'kh_schedule' => 'schedule', 'kh_requests' => 'requests', 'kh_rules' => 'rules'];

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
                'serverInfo' => ['name' => 'khoutei', 'version' => '0.1.0'],
                'instructions' => 'Kurage 法定点検台帳（建物・設備の法定点検の予定と記録・報告の期限の台帳）を読むだけの窓口です。来月までに期限が来る点検を洗い出す、報告がまだの調査・検査を数える、業者ごとに依頼する点検をまとめる、といった使い方をします。期限は条文の周期（または会社が入れた特定行政庁・保安規程などの定め）から出した目安なので、法令に合っているかを断定せず、最終判断は管理者・点検業者・所管の行政が行うと伝えてください。登録・変更と、業者へのメールの送信はできません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = kh_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
