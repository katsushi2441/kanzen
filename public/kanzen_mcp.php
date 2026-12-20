<?php
/**
 * Kurage 安全書類台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた kanzen.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI は読むだけ：現場と下請の階層、会社、作業員（住所・電話・家族の連絡先は返さない）、期限と点検、書類の未提出、KY 活動、ヒヤリハット。
 * 登録・変更・受け付け・差し戻しはできない（決めるのは人）。
 *
 * サーバー側の準備: kanzen_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KZ_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add kanzen \
 *     -e KANZEN_URL=https://example.co.jp/anzen/kanzen.php \
 *     -e KANZEN_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/kanzen_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KANZEN_URL') ?: '';
$TOKEN = getenv('KANZEN_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KANZEN_URL と KANZEN_TOKEN を環境変数で渡してください。\n例: claude mcp add kanzen -e KANZEN_URL=https://example.co.jp/anzen/kanzen.php -e KANZEN_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KANZEN_URL は https:// で指定してください（合言葉が平文で流れるため）。\n");
    exit(1);
}

function kz_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KANZEN-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KANZEN_URL が kanzen.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$int = fn(string $d) => ['type' => 'integer', 'description' => $d];
$TOOLS = [
    ['name' => 'kz_sites', 'description' => '現場（工事）の一覧。工事名称・場所・工期・状態・発注者・下請の数。', 'inputSchema' => $S([])],
    ['name' => 'kz_site', 'description' => '現場1件：工事の内容・技術者・施工体制台帳が要るかの目安と、下請の階層（次数・注文者・工事の内容・工期・主任技術者・書類の状態・作業員の数）。', 'inputSchema' => $S(['id' => $int('現場の ID（kz_sites で調べる）')], ['id'])],
    ['name' => 'kz_companies', 'description' => '会社（元請と下請）：建設業許可の番号・種類・満了日、社会保険と建退共の加入。q で会社名・許可番号を絞れる。', 'inputSchema' => $S(['q' => $str('会社名・許可番号の一部。省くと全部')])],
    ['name' => 'kz_workers', 'description' => '作業員：会社・職種・年齢・血液型・健康診断日・社会保険・建退共・CCUS 技能者ID（記録だけ）・資格と期限。住所・電話・家族の連絡先は返さない。', 'inputSchema' => $S(['site_id' => $int('現場の ID で絞る'), 'company_id' => $int('会社の ID で絞る'), 'q' => $str('氏名・フリガナ・職種の一部')])],
    ['name' => 'kz_due', 'description' => '期限と点検：建設業許可の満了が近い・過ぎた会社、健康診断から1年たつ人、資格の期限、社会保険の未加入・未確認、新規入場者教育の記録が無い人、車両の保険・車検の期限。', 'inputSchema' => $S([])],
    ['name' => 'kz_missing', 'description' => '下請の書類で受け付けていないもの（未提出・提出済みで確認待ち・差し戻しと理由）。', 'inputSchema' => $S([])],
    ['name' => 'kz_ky', 'description' => 'KY 活動（危険予知）の記録：日付・現場・作業・危険と対策・行動目標。', 'inputSchema' => $S(['limit' => $int('件数（初めは50）')])],
    ['name' => 'kz_hiyari', 'description' => 'ヒヤリハットの記録：日付・現場・型・していた作業・何が起きたか・原因・対策。', 'inputSchema' => $S(['limit' => $int('件数（初めは50）')])],
];
$MAP = ['kz_sites' => 'sites', 'kz_site' => 'site', 'kz_companies' => 'companies', 'kz_workers' => 'workers', 'kz_due' => 'due', 'kz_missing' => 'missing', 'kz_ky' => 'ky', 'kz_hiyari' => 'hiyari'];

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
                'serverInfo' => ['name' => 'kanzen', 'version' => '0.1.0'],
                'instructions' => 'Kurage 安全書類台帳（建設工事の元請が、現場ごとの下請の階層・作業員・車両・持込機械と、安全書類の提出状況を管理する台帳）を読むだけの窓口です。未提出の下請を洗い出す、健康診断や資格・建設業許可の期限が近い人や会社を探す、KY 活動やヒヤリハットの傾向を見る、といった使い方をします。期限と点検は入れた日付から出した目安なので、法令に合っているかを断定せず、最終判断は人が行うと伝えてください。CCUS とは連携していません。登録・変更・受け付けはできません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この道具は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = kz_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
