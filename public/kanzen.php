<?php
/**
 * Kurage 安全書類台帳（グリーンファイル）（kanzen）
 *
 * 建設工事の元請が、現場ごとに下請（次数つき）・作業員・車両・持込機械を台帳にし、
 * 施工体制台帳・再下請負通知書・施工体系図・作業員名簿などの安全書類を印刷する。下請は会社ごとの URL から自分で入力し、元請が受け付ける。
 * 期限と点検（建設業許可・健康診断・資格・社会保険・書類の未提出）、KY 活動・ヒヤリハット・新規入場者教育の記録、CSV、AI（MCP）の窓口。
 * 法令の判断はしない（画面の点検は目安。最終判断は人）。CCUS（建設キャリアアップシステム）とは連携しない（ID を記録するだけ）。
 *
 *   ?p=            ホーム                ?p=sites       現場            ?p=site&id=     現場（下請の階層・書類）
 *   ?p=contract&id= 下請の契約（作業員・車両・機械・火気・受け付け）    ?p=companies  会社        ?p=workers   作業員
 *   ?p=ky          KY 活動               ?p=hiyari      ヒヤリハット    ?p=edu          新規入場者教育
 *   ?p=due         期限と点検（印刷・CSV） ?p=print&f=    書類の印刷      ?k=<トークン>   下請の入力画面
 *
 * 置くもの: kanzen.php / kanzen_seido.php / kanzen_print.php / kanzen_portal.php / kanzen-mascot.png / kanzen_config.php
 * データ : kanzen_data/（SQLite と写真。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring（AI の下書きには curl）
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/kanzen_seido.php';
require __DIR__ . '/kanzen_print.php';
require __DIR__ . '/kanzen_portal.php';
define('KZ_HOME', PHP_SAPI === 'cli' && !getenv('KZ_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(KZ_HOME . '/kanzen_config.php')) require KZ_HOME . '/kanzen_config.php';
function kz_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
kz_def('KZ_ORG_NAME', 'サンプル建設株式会社');   // 画面と印刷に出す会社の名前（元請）
kz_def('KZ_PASS', '');                            // 入る合言葉（空のままでは入れない。デモを除く）
kz_def('KZ_DATA_DIR', KZ_HOME . '/kanzen_data');
kz_def('KZ_DEMO', false);                         // デモ（訪問者ごとに別のデータを作り、2日で消す）
kz_def('KZ_MAX_MB', 8);                           // 写真の上限（MB）
kz_def('KZ_AI_URL', '');                          // KY の危険の下書きに使う AI（OpenAI 互換の /v1/chat/completions）。空なら AI のボタンを出さない
kz_def('KZ_AI_KEY', '');
kz_def('KZ_AI_MODEL', '');
kz_def('KZ_API_TOKEN', '');                       // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
kz_def('KZ_BRAND_COLOR', '#1f6f43');
const KZ_NAME = 'Kurage 安全書類台帳';

/* ================= 共通 ================= */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function kz_self(): string { return strtok((string)($_SERVER['REQUEST_URI'] ?? '/kanzen.php'), '?'); }
/** 画面の URL。下請の入力画面にいるときは、トークン（k）を付けたまま動く。 */
function kz_u(string $p = '', array $q = array()): string
{
    $q = ($p !== '' ? array('p' => $p) : array()) + $q;
    if (kz_portal()) $q = array('k' => kz_portal()['token']) + $q;
    return kz_self() . ($q ? '?' . http_build_query($q) : '');
}
function kz_https(): bool { return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function kz_now(): string { return date('Y-m-d H:i:s'); }
function kz_today(): string { return date('Y-m-d'); }
function kz_num($s): ?float
{
    $s = trim(mb_convert_kana((string)$s, 'as', 'UTF-8')); $s = str_replace(array(',', '円', '−', '－'), array('', '', '-', '-'), $s);
    return $s === '' || !is_numeric($s) ? null : (float)$s;
}
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・平成・昭和）。読めなければ ''。 */
function kz_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    if ($s === '') return '';
    $era = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988, '昭和' => 1925, 'S' => 1925);
    if (preg_match('/^(令和|平成|昭和|R|H|S)\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = ($m[2] === '元' ? 1 : (int)$m[2]) + $era[$m[1]]; $mo = (int)$m[3]; $d = (int)$m[4]; }
    elseif (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
/** 和暦（2027-04-01 → 令和9年4月1日）。 */
function kz_wareki(string $ymd): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return $ymd;
    $y = (int)$m[1]; $md = (int)$m[2] . '月' . (int)$m[3] . '日';
    if ($ymd >= '2019-05-01') return '令和' . ($y - 2018 === 1 ? '元' : $y - 2018) . '年' . $md;
    if ($ymd >= '1989-01-08') return '平成' . ($y - 1988 === 1 ? '元' : $y - 1988) . '年' . $md;
    return '昭和' . ($y - 1925) . '年' . $md;
}
function kz_days(string $from, string $to): int { return (int)round((strtotime($to) - strtotime($from)) / 86400); }
/** 満年齢（基準日の時点）。 */
function kz_age(string $birth, string $on = ''): ?int
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birth)) return null;
    $on = $on ?: kz_today(); $a = (int)substr($on, 0, 4) - (int)substr($birth, 0, 4);
    if (substr($on, 5) < substr($birth, 5)) $a--;
    return $a;
}
/** 建設業許可の有効期間の満了日：許可日から5年目を経過する日の前日（建設業法第3条第3項。kkensetsu と同じ数え方）。 */
function kz_permit_expiry(string $permit): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $permit, $m)) return '';
    $y = (int)$m[1] + KZ_PERMIT_YEARS; $mo = (int)$m[2]; $d = min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y)));
    return date('Y-m-d', mktime(0, 0, 0, $mo, $d - 1, $y));
}
function kz_company_expiry(array $c): string { return (string)($c['permit_expiry'] ?: kz_permit_expiry((string)$c['permit_date'])); }
/** CCUS 技能者ID の形（14桁の数字）だけを確かめる。中身の照会はしない（CCUS とは連携しない）。 */
function kz_ccus_ok(string $s): bool { return $s === '' || (bool)preg_match('/^\d{14}$/', $s); }
function kz_token(): string { return bin2hex(random_bytes(16)); }

/* ================= 入力欄の決まり（画面・下請の入力・CSV で同じものを使う） ================= */
/**
 * 欄の書き方: k=列 l=見出し t=text|date|select|textarea|num|check o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明
 */
function kz_spec(string $t): array
{
    $S = array(
        'company' => array(
            array('k' => 'name', 'l' => '会社名（商号）', 'req' => 1, 'w' => 2), array('k' => 'rep_name', 'l' => '代表者', 'w' => 2),
            array('k' => 'address', 'l' => '住所', 'w' => 2), array('k' => 'tel', 'l' => '電話', 'w' => 2),
            array('k' => 'permit_no', 'l' => '建設業許可番号', 'ph' => '例：愛知県知事 許可（般-5）第12345号', 'w' => 2), array('k' => 'permit_kind', 'l' => '一般・特定', 't' => 'select', 'o' => array('' => '', '一般' => '一般建設業', '特定' => '特定建設業', '許可なし' => '許可なし'), 'w' => 2),
            array('k' => 'permit_trades', 'l' => '許可を受けた建設業の種類', 'ph' => '例：とび・土工工事業、鉄筋工事業', 'w' => 1),
            array('k' => 'permit_date', 'l' => '許可年月日', 't' => 'date', 'w' => 2), array('k' => 'permit_expiry', 'l' => '有効期間の満了日', 't' => 'date', 'w' => 2, 'help' => '空なら許可年月日から数えます（5年目の前日）'),
            array('k' => 'ins_health', 'l' => '健康保険', 't' => 'select', 'o' => kz_ins_company(), 'w' => 3), array('k' => 'ins_pension', 'l' => '厚生年金保険', 't' => 'select', 'o' => kz_ins_company(), 'w' => 3), array('k' => 'ins_employ', 'l' => '雇用保険', 't' => 'select', 'o' => kz_ins_company(), 'w' => 3),
            array('k' => 'taikyo', 'l' => '建退共の加入', 't' => 'select', 'o' => kz_yesno(), 'w' => 3), array('k' => 'ccus_id', 'l' => 'CCUS 事業者ID（記録だけ）', 'w' => 3), array('k' => 'contact', 'l' => '担当者・連絡先', 'w' => 3),
            array('k' => 'note', 'l' => 'メモ', 't' => 'textarea', 'w' => 1),
        ),
        'site' => array(
            array('k' => 'name', 'l' => '工事名称', 'req' => 1, 'w' => 1), array('k' => 'content', 'l' => '工事の内容', 'w' => 2), array('k' => 'place', 'l' => '工事場所', 'w' => 2),
            array('k' => 'start_on', 'l' => '工期（始め）', 't' => 'date', 'w' => 3), array('k' => 'end_on', 'l' => '工期（終わり）', 't' => 'date', 'w' => 3), array('k' => 'status', 'l' => '状態', 't' => 'select', 'o' => array('施工中' => '施工中', '着工前' => '着工前', '完了' => '完了（引渡し済み）'), 'w' => 3),
            array('k' => 'client_name', 'l' => '発注者', 'w' => 2), array('k' => 'client_address', 'l' => '発注者の住所', 'w' => 2),
            array('k' => 'contract_on', 'l' => '発注者との契約日', 't' => 'date', 'w' => 3), array('k' => 'office', 'l' => '契約した営業所', 'w' => 3), array('k' => 'office_address', 'l' => '営業所の所在地', 'w' => 3),
            array('k' => 'kenchiku', 'l' => '建築一式工事', 't' => 'check', 'w' => 3), array('k' => 'public_work', 'l' => '公共工事', 't' => 'check', 'w' => 3), array('k' => 'doc_place', 'l' => '再下請負通知書を出す場所', 'ph' => '例：現場事務所', 'w' => 3),
            array('k' => 'supervisor', 'l' => '発注者の監督員', 'w' => 2), array('k' => 'supervisor_notice', 'l' => '監督員の権限・意見の申出の方法', 'w' => 2),
            array('k' => 'agent', 'l' => '現場代理人', 'w' => 2), array('k' => 'agent_notice', 'l' => '現場代理人の権限・意見の申出の方法', 'w' => 2),
            array('k' => 'chief_kind', 'l' => '主任技術者・監理技術者', 't' => 'select', 'o' => kz_chief_kinds(), 'w' => 3), array('k' => 'chief_name', 'l' => '技術者の氏名', 'w' => 3), array('k' => 'chief_fulltime', 'l' => '専任', 't' => 'check', 'w' => 3),
            array('k' => 'chief_qual', 'l' => '技術者の資格', 'ph' => '例：1級建築施工管理技士・監理技術者資格者証 第○号', 'w' => 1),
            array('k' => 'assistant', 'l' => '監理技術者補佐（置くとき）', 'w' => 2), array('k' => 'assistant_qual', 'l' => '監理技術者補佐の資格', 'w' => 2),
            array('k' => 'other_engineer', 'l' => '専門技術者（置くとき）', 'w' => 3), array('k' => 'other_work', 'l' => '専門技術者が管理する工事の内容', 'w' => 3), array('k' => 'other_qual', 'l' => '専門技術者の資格', 'w' => 3),
            array('k' => 'safety_head', 'l' => '統括安全衛生責任者', 'w' => 2), array('k' => 'safety_sub', 'l' => '元方安全衛生管理者', 'w' => 2),
            array('k' => 'note', 'l' => 'メモ', 't' => 'textarea', 'w' => 1),
        ),
        'contract' => array(
            array('k' => 'work_content', 'l' => '請け負った工事の内容', 'req' => 1, 'w' => 2), array('k' => 'trade', 'l' => '工事の業種（許可業種）', 'ph' => '例：鉄筋工事業', 'w' => 2),
            array('k' => 'contract_on', 'l' => '注文者との契約日', 't' => 'date', 'w' => 3), array('k' => 'start_on', 'l' => '工期（始め）', 't' => 'date', 'w' => 3), array('k' => 'end_on', 'l' => '工期（終わり）', 't' => 'date', 'w' => 3),
            array('k' => 'amount', 'l' => '請負代金（円・任意）', 't' => 'num', 'w' => 3, 'help' => '施工体制台帳が要るかの目安に、1次の合計を出します'), array('k' => 'supervisor', 'l' => '注文者の監督員', 'w' => 3), array('k' => 'agent', 'l' => '現場代理人', 'w' => 3),
            array('k' => 'chief_name', 'l' => '主任技術者', 'w' => 3), array('k' => 'chief_qual', 'l' => '主任技術者の資格', 'w' => 3), array('k' => 'chief_fulltime', 'l' => '専任', 't' => 'check', 'w' => 3),
            array('k' => 'other_engineer', 'l' => '専門技術者（置くとき）', 'w' => 3), array('k' => 'other_work', 'l' => '専門技術者が管理する工事の内容', 'w' => 3), array('k' => 'other_qual', 'l' => '専門技術者の資格', 'w' => 3),
            array('k' => 'safety_resp', 'l' => '安全衛生責任者', 'w' => 3), array('k' => 'foreman', 'l' => '職長', 'w' => 3), array('k' => 'tokutei', 'l' => '特定専門工事に当たるか', 't' => 'select', 'o' => kz_yesno(), 'w' => 3),
            array('k' => 'foreign_work', 'l' => '一号特定技能外国人・外国人技能実習生の従事', 't' => 'select', 'o' => kz_yesno(), 'w' => 2), array('k' => 'note', 'l' => 'メモ', 'w' => 2),
        ),
        'worker' => array(
            array('k' => 'name', 'l' => '氏名', 'req' => 1, 'w' => 3), array('k' => 'kana', 'l' => 'フリガナ', 'w' => 3), array('k' => 'birth', 'l' => '生年月日', 't' => 'date', 'ph' => '例：1985-04-01・昭和60年4月1日', 'w' => 3),
            array('k' => 'blood', 'l' => '血液型', 't' => 'select', 'o' => kz_blood(), 'w' => 3), array('k' => 'rh', 'l' => 'Rh', 't' => 'select', 'o' => kz_rh(), 'w' => 3), array('k' => 'job', 'l' => '職種', 'ph' => '例：鉄筋工', 'w' => 3),
            array('k' => 'address', 'l' => '現住所', 'w' => 2), array('k' => 'phone', 'l' => '電話', 'w' => 2),
            array('k' => 'emergency', 'l' => '家族の連絡先（氏名・続柄・電話）', 'w' => 2), array('k' => 'hired_on', 'l' => '雇入年月日', 't' => 'date', 'w' => 3), array('k' => 'exp_years', 'l' => '経験年数', 't' => 'num', 'w' => 3),
            array('k' => 'health_on', 'l' => '健康診断を受けた日', 't' => 'date', 'w' => 3), array('k' => 'special_on', 'l' => '特殊健康診断を受けた日（受けるとき）', 't' => 'date', 'w' => 3), array('k' => 'special_kind', 'l' => '特殊健康診断の種類', 'w' => 3),
            array('k' => 'ins_health', 'l' => '健康保険', 't' => 'select', 'o' => kz_ins_health(), 'w' => 3), array('k' => 'ins_pension', 'l' => '年金保険', 't' => 'select', 'o' => kz_ins_pension(), 'w' => 3), array('k' => 'ins_employ', 'l' => '雇用保険', 't' => 'select', 'o' => kz_ins_employ(), 'w' => 3),
            array('k' => 'employ_no4', 'l' => '雇用保険の被保険者番号（下4桁）', 'w' => 3), array('k' => 'taikyo', 'l' => '建退共の被共済者', 't' => 'select', 'o' => kz_yesno(), 'w' => 3), array('k' => 'chutaikyo', 'l' => '中退共の被共済者', 't' => 'select', 'o' => kz_yesno(), 'w' => 3),
            array('k' => 'ccus_id', 'l' => 'CCUS 技能者ID（14桁・記録だけ）', 'w' => 3), array('k' => 'foreman', 'l' => '職長', 't' => 'check', 'w' => 3), array('k' => 'safety_resp', 'l' => '安全衛生責任者', 't' => 'check', 'w' => 3),
            array('k' => 'foreigner', 'l' => '外国人の在留資格（該当するとき）', 't' => 'select', 'o' => array('' => '', '一号特定技能' => '一号特定技能', '技能実習' => '技能実習', 'その他' => 'その他'), 'w' => 3), array('k' => 'note', 'l' => 'メモ', 'w' => 2),
        ),
        'vehicle' => array(
            array('k' => 'kind', 'l' => '工事用・通勤用', 't' => 'select', 'o' => kz_vehicle_kinds(), 'w' => 3), array('k' => 'plate', 'l' => '登録番号（ナンバー）', 'req' => 1, 'w' => 3), array('k' => 'car', 'l' => '車種・型式', 'w' => 3),
            array('k' => 'owner', 'l' => '所有者', 'w' => 3), array('k' => 'driver_id', 'l' => '運転者', 't' => 'worker', 'w' => 3), array('k' => 'license', 'l' => '運転者の免許の種類', 'w' => 3),
            array('k' => 'jibai_until', 'l' => '自賠責保険の期限', 't' => 'date', 'w' => 3), array('k' => 'nin_company', 'l' => '任意保険の会社', 'w' => 3), array('k' => 'nin_until', 'l' => '任意保険の期限', 't' => 'date', 'w' => 3),
            array('k' => 'nin_cover', 'l' => '任意保険の補償（対人・対物など）', 'w' => 2), array('k' => 'shaken_until', 'l' => '車検の期限', 't' => 'date', 'w' => 2),
            array('k' => 'use_from', 'l' => '使う期間（始め）', 't' => 'date', 'w' => 3), array('k' => 'use_to', 'l' => '使う期間（終わり）', 't' => 'date', 'w' => 3), array('k' => 'route', 'l' => '通勤の経路・駐車場所', 'w' => 3),
            array('k' => 'note', 'l' => 'メモ', 'w' => 1),
        ),
        'machine' => array(
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => kz_machine_kinds(), 'w' => 3), array('k' => 'name', 'l' => '機械の名称', 'req' => 1, 'ph' => '例：バックホウ・電気溶接機', 'w' => 3), array('k' => 'maker', 'l' => 'メーカー', 'w' => 3),
            array('k' => 'model', 'l' => '型式・能力', 'w' => 3), array('k' => 'serial', 'l' => '管理番号・製造番号', 'w' => 3), array('k' => 'operator_id', 'l' => '運転者・取扱者', 't' => 'worker', 'w' => 3),
            array('k' => 'license', 'l' => '運転・取扱の資格', 'w' => 3), array('k' => 'carry_on', 'l' => '持ち込む日', 't' => 'date', 'w' => 3), array('k' => 'out_on', 'l' => '搬出の予定日', 't' => 'date', 'w' => 3),
            array('k' => 'inspected_on', 'l' => '持ち込む前の点検日', 't' => 'date', 'w' => 3), array('k' => 'inspector', 'l' => '点検者', 'w' => 3), array('k' => 'self_check_on', 'l' => '特定自主検査・年次点検の日（あるとき）', 't' => 'date', 'w' => 3),
            array('k' => 'insurance', 'l' => '保険（あるとき）', 'w' => 2), array('k' => 'note', 'l' => 'メモ', 'w' => 2),
        ),
        'fire' => array(
            array('k' => 'use_from', 'l' => '使う日（始め）', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'use_to', 'l' => '使う日（終わり）', 't' => 'date', 'w' => 3), array('k' => 'hours', 'l' => '時間', 'ph' => '例：8:30〜17:00', 'w' => 3),
            array('k' => 'place', 'l' => '場所', 'req' => 1, 'w' => 2), array('k' => 'work', 'l' => '作業の内容', 'w' => 2),
            array('k' => 'fire_kind', 'l' => '火気の種類', 't' => 'select', 'o' => array('' => '') + kz_fire_kinds(), 'w' => 3), array('k' => 'fire_resp', 'l' => '火元責任者', 'w' => 3), array('k' => 'watcher', 'l' => '火気の監視人', 'w' => 3),
            array('k' => 'extinguisher', 'l' => '消火器などの準備', 'w' => 2), array('k' => 'measures', 'l' => '養生・可燃物の片付けなど', 'w' => 2),
            array('k' => 'approved_by', 'l' => '許可した人（元請）', 'w' => 3, 'prime' => 1), array('k' => 'approved_on', 'l' => '許可した日', 't' => 'date', 'w' => 3, 'prime' => 1), array('k' => 'note', 'l' => 'メモ', 'w' => 3),
        ),
        'ky' => array(
            array('k' => 'held_on', 'l' => '日付', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'contract_id', 'l' => '会社（下請）', 't' => 'contract', 'w' => 3), array('k' => 'weather', 'l' => '天候', 'w' => 3),
            array('k' => 'work', 'l' => '今日の作業', 'req' => 1, 'w' => 2), array('k' => 'place', 'l' => '作業の場所', 'w' => 2),
            array('k' => 'leader', 'l' => 'リーダー（職長）', 'w' => 3), array('k' => 'members', 'l' => '参加した人', 'w' => 3, 'ph' => '例：山田・佐藤・鈴木'), array('k' => 'goal', 'l' => '行動目標・指差し呼称', 'w' => 3),
            array('k' => 'note', 'l' => 'メモ', 'w' => 1),
        ),
        'hiyari' => array(
            array('k' => 'happened_on', 'l' => '日付', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'hour', 'l' => '時刻', 'ph' => '例：10:30', 'w' => 3), array('k' => 'contract_id', 'l' => '会社（下請）', 't' => 'contract', 'w' => 3),
            array('k' => 'place', 'l' => '場所', 'w' => 3), array('k' => 'person', 'l' => '体験した人', 'w' => 3), array('k' => 'kind', 'l' => '型', 't' => 'select', 'o' => kz_hiyari_kinds(), 'w' => 3),
            array('k' => 'work', 'l' => 'していた作業', 'w' => 1), array('k' => 'what', 'l' => '何が起きたか（ヒヤリとしたこと）', 't' => 'textarea', 'req' => 1, 'w' => 1),
            array('k' => 'cause', 'l' => '原因と思うこと', 't' => 'textarea', 'w' => 2), array('k' => 'measure', 'l' => '対策', 't' => 'textarea', 'w' => 2),
            array('k' => 'reported_by', 'l' => '報告した人', 'w' => 2), array('k' => 'note', 'l' => 'メモ', 'w' => 2),
        ),
        'crew' => array(
            array('k' => 'entered_on', 'l' => '入場日', 't' => 'date', 'w' => 3), array('k' => 'edu_on', 'l' => '新規入場者教育の日', 't' => 'date', 'w' => 3), array('k' => 'edu_by', 'l' => '教育した人', 'w' => 3),
            array('k' => 'edu_content', 'l' => '教育の内容', 'w' => 2, 'ph' => '例：現場の決まり・危険箇所・避難経路・緊急連絡'), array('k' => 'left_on', 'l' => '退場日', 't' => 'date', 'w' => 2),
        ),
    );
    return $S[$t];
}
function kz_tables(): array
{
    return array('company' => 'companies', 'site' => 'sites', 'contract' => 'contracts', 'worker' => 'workers', 'vehicle' => 'vehicles', 'machine' => 'machines', 'fire' => 'fires', 'ky' => 'ky', 'hiyari' => 'hiyari', 'crew' => 'crew');
}

/* ================= データの置き場 ================= */
function kz_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KZ_DEMO) return $id;
    $c = (string)($_COOKIE['kz_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KZ_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('kz_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(kz_self())), '/') . '/', 'secure' => kz_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function kz_dir(): string
{
    $d = KZ_DATA_DIR . (KZ_DEMO ? '/demo/' . kz_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (KZ_DEMO) kz_demo_sweep();
    }
    // フォルダを人が先に作った場合も、外から読めない設定を置く
    if (!is_file(KZ_DATA_DIR . '/.htaccess')) @file_put_contents(KZ_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function kz_rmtree(string $d): void
{
    foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? kz_rmtree($f) : @unlink($f);
    @rmdir($d);
}
function kz_demo_sweep(): void
{
    foreach (glob(KZ_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) kz_rmtree($d);
}
/** 欄の決まりから列を作る（足りない列は足す。古いデータを残したまま新しい欄を増やせる）。 */
function kz_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) {
        if (in_array($f['k'], $have, true)) continue;
        $t = $f['t'] ?? 'text';
        $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $f['k'] . ' ' . ($t === 'num' ? 'REAL' : (in_array($t, array('check', 'worker', 'contract'), true) ? 'INTEGER' : "TEXT NOT NULL DEFAULT ''")));
    }
}
function kz_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = kz_dir() . '/kanzen.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA journal_mode=' . (KZ_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    kz_ensure_table($db, 'companies', kz_spec('company'), 'is_prime INTEGER NOT NULL DEFAULT 0');
    kz_ensure_table($db, 'sites', kz_spec('site'), '');
    kz_ensure_table($db, 'contracts', kz_spec('contract'), 'site_id INTEGER NOT NULL REFERENCES sites(id) ON DELETE CASCADE, company_id INTEGER NOT NULL REFERENCES companies(id), parent_id INTEGER REFERENCES contracts(id) ON DELETE CASCADE, token TEXT NOT NULL UNIQUE, doc_status TEXT NOT NULL DEFAULT \'mitei\', return_note TEXT NOT NULL DEFAULT \'\', submitted_at TEXT, accepted_at TEXT');
    kz_ensure_table($db, 'workers', kz_spec('worker'), 'company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE');
    $db->exec('CREATE TABLE IF NOT EXISTS worker_quals (id INTEGER PRIMARY KEY AUTOINCREMENT, worker_id INTEGER NOT NULL REFERENCES workers(id) ON DELETE CASCADE, kind TEXT NOT NULL, name TEXT NOT NULL, number TEXT NOT NULL DEFAULT \'\', got_on TEXT NOT NULL DEFAULT \'\', expires_on TEXT NOT NULL DEFAULT \'\', sort INTEGER NOT NULL DEFAULT 0)');
    kz_ensure_table($db, 'crew', kz_spec('crew'), 'contract_id INTEGER NOT NULL REFERENCES contracts(id) ON DELETE CASCADE, worker_id INTEGER NOT NULL REFERENCES workers(id) ON DELETE CASCADE, UNIQUE(contract_id, worker_id)');
    foreach (array('vehicle' => 'vehicles', 'machine' => 'machines', 'fire' => 'fires') as $s => $t) kz_ensure_table($db, $t, kz_spec($s), 'contract_id INTEGER NOT NULL REFERENCES contracts(id) ON DELETE CASCADE');
    kz_ensure_table($db, 'ky', kz_spec('ky'), 'site_id INTEGER NOT NULL REFERENCES sites(id) ON DELETE CASCADE, hazards TEXT NOT NULL DEFAULT \'[]\', photo TEXT NOT NULL DEFAULT \'\', ai_used INTEGER NOT NULL DEFAULT 0');
    kz_ensure_table($db, 'hiyari', kz_spec('hiyari'), 'site_id INTEGER NOT NULL REFERENCES sites(id) ON DELETE CASCADE, photo TEXT NOT NULL DEFAULT \'\'');
    $db->exec('CREATE INDEX IF NOT EXISTS c_site ON contracts(site_id); CREATE INDEX IF NOT EXISTS w_comp ON workers(company_id); CREATE INDEX IF NOT EXISTS q_w ON worker_quals(worker_id); CREATE INDEX IF NOT EXISTS cr_c ON crew(contract_id)');
    if ($new && KZ_DEMO) kz_demo_seed($db);
    if (KZ_DEMO) @touch(kz_dir());
    return $db;
}
function kz_one(string $sql, array $a = array()): ?array { $s = kz_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function kz_all(string $sql, array $a = array()): array { $s = kz_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function kz_exec(string $sql, array $a = array()): void { kz_db()->prepare($sql)->execute($a); }
function kz_set(string $k, ?string $v = null): string
{
    if ($v !== null) { kz_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(kz_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
function kz_soon_days(): int { $v = (int)kz_set('soon_days'); return $v > 0 ? $v : 30; }
// 建設業許可は「近い」の日数と90日の長いほう（期限と点検の一覧・会社の画面・会社の一覧で同じにする）
function kz_permit_soon_days(): int { return max(kz_soon_days(), 90); }
function kz_health_days(): int { $v = (int)kz_set('health_days'); return $v > 0 ? $v : KZ_HEALTH_DAYS_LAW; }
/** 1行を入れる・直す（列は欄の決まりにあるものと、渡した追加の列だけ）。 */
function kz_insert(string $table, array $v): int
{
    $v += array('created_at' => kz_now(), 'updated_at' => kz_now());
    kz_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)kz_db()->lastInsertId();
}
function kz_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = kz_now();
    kz_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function kz_get(string $table, int $id): ?array { return $id ? kz_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }
function kz_prime(): ?array { return kz_one('SELECT * FROM companies WHERE is_prime = 1 ORDER BY id LIMIT 1'); }
function kz_site(int $id): ?array { return kz_get('sites', $id); }
function kz_sites(bool $active = false): array { return kz_all('SELECT * FROM sites' . ($active ? " WHERE status <> '完了'" : '') . ' ORDER BY (status = \'完了\'), id DESC'); }
function kz_contract(int $id): ?array { return $id ? kz_one('SELECT c.*, m.name cname, s.name sname FROM contracts c JOIN companies m ON m.id = c.company_id JOIN sites s ON s.id = c.site_id WHERE c.id = ?', array($id)) : null; }
/** 現場の下請を、次数つきの木の順に並べる（1次＝元請から直接）。 */
function kz_tree(int $site_id): array
{
    $all = kz_all('SELECT c.*, m.name cname, m.rep_name, m.permit_no, m.permit_kind, m.address caddr FROM contracts c JOIN companies m ON m.id = c.company_id WHERE c.site_id = ? ORDER BY c.id', array($site_id));
    $kids = array(); foreach ($all as $c) $kids[(int)($c['parent_id'] ?? 0)][] = $c;
    $out = array();
    // 次数に上限は置かない。親子が輪になったデータでも止まるよう、たどった契約を覚えておく
    $seen = array();
    $walk = function (int $pid, int $tier) use (&$walk, &$out, &$seen, $kids): void { foreach ($kids[$pid] ?? array() as $c) { $cid = (int)$c['id']; if (isset($seen[$cid])) continue; $seen[$cid] = true; $c['tier'] = $tier; $out[] = $c; $walk($cid, $tier + 1); } };
    $walk(0, 1);
    return $out;
}
function kz_tier(array $c): int { $t = 1; $seen = array((int)($c['id'] ?? 0) => true); while (!empty($c['parent_id'])) { $pid = (int)$c['parent_id']; if (isset($seen[$pid])) break; $seen[$pid] = true; $c = kz_get('contracts', $pid); if (!$c) break; $t++; } return $t; }
function kz_crew(int $contract_id): array
{
    return kz_all('SELECT w.*, r.id crew_id, r.entered_on, r.edu_on, r.edu_by, r.edu_content, r.left_on FROM crew r JOIN workers w ON w.id = r.worker_id WHERE r.contract_id = ? ORDER BY w.foreman DESC, w.kana, w.name', array($contract_id));
}
function kz_quals(int $worker_id): array { return kz_all('SELECT * FROM worker_quals WHERE worker_id = ? ORDER BY sort, id', array($worker_id)); }
function kz_quals_text(int $worker_id, string $kind = ''): string
{
    $o = array(); foreach (kz_quals($worker_id) as $q) if ($kind === '' || $q['kind'] === $kind) $o[] = $q['name'] . ($q['expires_on'] ? '（' . $q['expires_on'] . 'まで）' : '');
    return implode('、', $o);
}
function kz_ins_label(array $w): string { return implode('・', array_filter(array($w['ins_health'], $w['ins_pension'], $w['ins_employ']))) ?: '未確認'; }

/* ================= 期限と点検（目安） ================= */
function kz_level(string $date, int $soon): string { if ($date === '') return ''; $n = kz_days(kz_today(), $date); return $n < 0 ? 'over' : ($n <= $soon ? 'near' : ''); }
/** 建設業許可：満了日を過ぎた・近い・許可の欄が空（元請・現場に入っている会社）。 */
function kz_due_permits(): array
{
    $out = array();
    foreach (kz_all('SELECT * FROM companies ORDER BY is_prime DESC, name') as $c) {
        if ($c['permit_kind'] === '許可なし') continue;
        $exp = kz_company_expiry($c);
        if ($exp === '') { $out[] = array('c' => $c, 'exp' => '', 'lv' => 'none'); continue; }
        $lv = kz_level($exp, kz_permit_soon_days()); if ($lv) $out[] = array('c' => $c, 'exp' => $exp, 'lv' => $lv);
    }
    return $out;
}
/** 健康診断：受けた日から設定の日数（初めは365日）を過ぎた・近い・日付が無い作業員（いま現場に入っている人）。 */
function kz_due_health(): array
{
    $out = array(); $days = kz_health_days();
    foreach (kz_active_workers() as $w) {
        if ($w['health_on'] === '') { $out[] = array('w' => $w, 'next' => '', 'lv' => 'none'); continue; }
        $next = date('Y-m-d', strtotime($w['health_on'] . ' +' . $days . ' days')); $lv = kz_level($next, kz_soon_days());
        if ($lv) $out[] = array('w' => $w, 'next' => $next, 'lv' => $lv);
    }
    return $out;
}
/** いま現場（完了でない）に入っていて、退場していない作業員（会社名つき・重複なし）。 */
function kz_active_workers(): array
{
    return kz_all("SELECT DISTINCT w.*, m.name cname FROM workers w JOIN companies m ON m.id = w.company_id JOIN crew r ON r.worker_id = w.id JOIN contracts c ON c.id = r.contract_id JOIN sites s ON s.id = c.site_id WHERE s.status <> '完了' AND (r.left_on = '' OR r.left_on > ?) ORDER BY m.name, w.name", array(kz_today()));
}
function kz_due_quals(): array
{
    return array_values(array_filter(array_map(fn($q) => $q + array('lv' => kz_level((string)$q['expires_on'], kz_soon_days())),
        kz_all("SELECT q.*, w.name wname, w.id wid, m.name cname FROM worker_quals q JOIN workers w ON w.id = q.worker_id JOIN companies m ON m.id = w.company_id WHERE q.expires_on <> '' ORDER BY q.expires_on")), fn($q) => $q['lv'] !== ''));
}
/** 社会保険：未加入・未確認の会社と、未加入の作業員（いま現場にいる人）。 */
function kz_due_insurance(): array
{
    $co = array(); foreach (kz_all('SELECT * FROM companies ORDER BY is_prime DESC, name') as $c) { $ng = array(); foreach (array('ins_health' => '健康保険', 'ins_pension' => '厚生年金保険', 'ins_employ' => '雇用保険') as $k => $t) if ($c[$k] === '未加入' || $c[$k] === '') $ng[] = $t . ($c[$k] === '' ? '（未確認）' : '（未加入）'); if ($ng) $co[] = array('c' => $c, 'ng' => $ng); }
    $wk = array(); foreach (kz_active_workers() as $w) { $ng = array(); foreach (array('ins_health' => '健康保険', 'ins_pension' => '年金保険', 'ins_employ' => '雇用保険') as $k => $t) if ($w[$k] === '未加入' || $w[$k] === '') $ng[] = $t . ($w[$k] === '' ? '（未確認）' : '（未加入）'); if ($ng) $wk[] = array('w' => $w, 'ng' => $ng); }
    return array($co, $wk);
}
/** 書類：受け付けていない下請（未提出・差し戻し・確認待ち）。 */
function kz_due_docs(): array
{
    return kz_all("SELECT c.*, m.name cname, s.name sname FROM contracts c JOIN companies m ON m.id = c.company_id JOIN sites s ON s.id = c.site_id WHERE s.status <> '完了' AND c.doc_status <> 'uketsuke' ORDER BY CASE c.doc_status WHEN 'teishutsu' THEN 0 WHEN 'modoshi' THEN 1 ELSE 2 END, s.id, c.id");
}
/** 新規入場者教育の記録が無い人（入場日が今日まで）。 */
function kz_due_edu(): array
{
    return kz_all("SELECT w.name wname, w.id wid, r.*, c.id cid, m.name cname, s.name sname, s.id sid FROM crew r JOIN workers w ON w.id = r.worker_id JOIN contracts c ON c.id = r.contract_id JOIN companies m ON m.id = c.company_id JOIN sites s ON s.id = c.site_id WHERE s.status <> '完了' AND r.edu_on = '' AND r.entered_on <> '' AND r.entered_on <= ? AND (r.left_on = '' OR r.left_on > ?) ORDER BY r.entered_on", array(kz_today(), kz_today()));
}
/** 車両：自賠責・任意保険・車検の期限が過ぎた・近い。 */
function kz_due_vehicles(): array
{
    $out = array();
    foreach (kz_all("SELECT v.*, m.name cname, s.name sname FROM vehicles v JOIN contracts c ON c.id = v.contract_id JOIN companies m ON m.id = c.company_id JOIN sites s ON s.id = c.site_id WHERE s.status <> '完了'") as $v)
        foreach (array('jibai_until' => '自賠責保険', 'nin_until' => '任意保険', 'shaken_until' => '車検') as $k => $t) { $lv = kz_level((string)$v[$k], kz_soon_days()); if ($lv) $out[] = array('v' => $v, 'what' => $t, 'date' => $v[$k], 'lv' => $lv); }
    return $out;
}
/** 1次の下請代金の合計と、施工体制台帳が要るかの目安（施行令第7条の4・入札契約適正化法第15条）。 */
function kz_taicho_need(array $s): array
{
    $sum = (float)(kz_one('SELECT SUM(amount) n FROM contracts WHERE site_id = ? AND parent_id IS NULL', array((int)$s['id']))['n'] ?? 0);
    $line = (int)$s['kenchiku'] ? KZ_TAICHO_YEN_KENCHIKU : KZ_TAICHO_YEN;
    if ((int)$s['public_work']) return array($sum, '公共工事なので、下請契約を結んだら金額にかかわらず作ります（入札契約適正化法第15条）。');
    if ($sum <= 0) return array($sum, '1次の請負代金が入っていないので、金額での目安は出せません。');
    return array($sum, $sum >= $line ? '1次の下請代金の合計が ' . number_format($line) . ' 円以上です。元請が特定建設業者なら施工体制台帳が要ります（建設業法第24条の8・施行令第7条の4）。' : '1次の下請代金の合計は ' . number_format($line) . ' 円未満です（公共工事でなければ、金額の条件には当たりません）。');
}

/* ================= 画面の共通部品 ================= */
function kz_head(string $title, string $page = ''): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    $robots = !KZ_DEMO || kz_portal();   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(KZ_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#164f30;--ink:#18211c;--mut:#5c6861;--line:#dde5df;--paper:#f6f9f6;--soft:#e6f2ea}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:17px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #c9d3cc}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px}.btn.ng{background:#b42318}.btn[disabled]{opacity:.5}'
       . '.tag{display:inline-block;border-radius:99px;padding:0 9px;font-size:11.5px;font-weight:800;white-space:nowrap}.tag.mitei{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}.tag.teishutsu{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.tag.modoshi{background:#fdeaea;color:#8f1d1d;border:1px solid #eab6b6}.tag.uketsuke{background:#e7f6ee;color:#0a5c3b;border:1px solid #a9d9bf}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.none{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok{background:#e7f6ee;color:#0a5c3b;border:1px solid #a9d9bf}'
       . 'input[type=text],input[type=password],input[type=search],input[type=file],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:center;margin:28px 12px 2px 0;font-size:14.5px;font-weight:700}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#eef4f0;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}'
       . 'table.inp td{padding:4px}table.inp input,table.inp select{padding:6px 8px;font-size:15px;border-radius:8px}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#eef6f1;border:1px solid #b9d9c5;color:#14462b;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f6ee;border:1px solid #9ed3b6;color:#0a5c3b;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.warn{color:#a11d1d;font-size:12.5px;font-weight:700}.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto}.bar input[type=search]{max-width:320px}'
       . '.tree td.t{white-space:nowrap}.tier{display:inline-block;min-width:3.2em;font-size:11.5px;font-weight:900;color:var(--bd);background:var(--soft);border-radius:6px;padding:0 6px;text-align:center}'
       . 'code.url{display:block;word-break:break-all;background:#f3f6f4;border:1px solid var(--line);border-radius:8px;padding:6px 9px;font-size:12.5px}'
       . 'details.box{background:#f6faf7;border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}label.c{margin-top:8px}}'
       . '@media print{header.top,.noprint,footer,.demo{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}
function kz_top(string $on = ''): void
{
    if (kz_portal()) { kz_portal_top(); return; }
    $tabs = array('' => 'ホーム', 'sites' => '現場', 'companies' => '会社', 'workers' => '作業員', 'edu' => '新規入場者教育', 'ky' => 'KY活動', 'hiyari' => 'ヒヤリハット', 'due' => '期限と点検');
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(kz_u()) . '"><img src="kanzen-mascot.png" width="32" height="36" alt="Kurage"><span>' . KZ_NAME . '<small>' . h(KZ_ORG_NAME) . '</small></span></a>';
    if ($on !== 'login') { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(kz_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (KZ_DEMO) echo '<div class="demo">これはデモです。入っているのは架空の建設会社と現場の見本のデータで、あなた専用です（ほかの人には見えません）。2日たつと消えます。下請を足したり、書類を印刷したりして試せます。</div>';
}
function kz_foot(): void
{
    echo '<p class="mut noprint" style="margin-top:16px">期限と点検の表示は、入れた日付と決まった日数から出した<b>目安</b>です。法令に合っているかの最終判断は人が行います。条文の出どころは <a href="' . h(kz_u('rules')) . '">決まりと出どころ</a> に載せています。CCUS（建設キャリアアップシステム）とは連携していません（ID を記録するだけです）。</p>';
    echo '</div><footer>' . KZ_NAME;
    if (!KZ_DEMO && kz_in() && !kz_portal()) echo '　<a href="' . h(kz_u('settings')) . '">設定</a>　<a href="' . h(kz_u('logout')) . '">ログアウト</a>';
    if (KZ_DEMO && !kz_portal()) echo '<p style="margin:6px 0">これはデモです。<a href="./#ref=kanzen-demo-foot">製品の説明を見る</a></p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    echo '</footer></body></html>';
}
function kz_csrf(): string { if (empty($_SESSION['kz_csrf'])) $_SESSION['kz_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['kz_csrf']) . '">'; }
function kz_csrf_ok(): bool { return isset($_SESSION['kz_csrf'], $_POST['csrf']) && hash_equals((string)$_SESSION['kz_csrf'], (string)$_POST['csrf']); }
// ログインの印は、置いたフォルダと合言葉から作る（同じホストに複数置いても混ざらない・合言葉を変えると入り直し）
function kz_fp(): string { return hash('sha256', __DIR__ . "\0" . (string)KZ_PASS); }
function kz_in(): bool { return KZ_DEMO || (isset($_SESSION['kz_in']) && hash_equals(kz_fp(), (string)$_SESSION['kz_in'])); }
function kz_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function kz_go(string $url): void { header('Location: ' . $url); }
function kz_404(string $why = '見つかりません'): void { http_response_code(404); kz_head($why . '｜' . KZ_NAME); kz_top(''); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(kz_u()) . '">はじめの画面へ</a></div>'; kz_foot(); }
function kz_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . h($err) . '</div>' : ''); }
function kz_status_tag(string $s): string { return '<span class="tag ' . h($s) . '">' . h(kz_doc_status()[$s] ?? $s) . '</span>'; }
function kz_lv(string $lv, string $date): string
{
    if ($lv === 'none') return '<span class="lv none">日付が無い</span>';
    $n = kz_days(kz_today(), $date);
    return '<b>' . h($date) . '</b><br>' . ($n < 0 ? '<span class="lv over">' . (-$n) . '日過ぎた</span>' : '<span class="lv near">あと' . $n . '日</span>');
}

/* ----- 欄を描く・読む ----- */
/** 欄の決まりから入力欄を描く。$ctx['contract'] があれば「作業員を選ぶ」欄にその下請の作業員を出す。 */
function kz_fields(array $spec, array $v, array $ctx = array()): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        if (!empty($f['prime']) && kz_portal()) continue;   // 元請だけが入れる欄（火気の許可など）
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : '');
        if ($t === 'check') { $o .= '<div class="' . $w . '"><label class="c"><input type="checkbox" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> ' . $lab . '</label></div>'; continue; }
        $o .= '<div class="' . $w . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if ($t === 'select' || $t === 'worker' || $t === 'contract') {
            $opts = $f['o'] ?? array();
            if ($t === 'worker') { $opts = array('' => '（選ぶ）'); foreach (!empty($ctx['contract']) ? kz_crew((int)$ctx['contract']) : array() as $x) $opts[(string)$x['id']] = $x['name']; }
            if ($t === 'contract') { $opts = array('' => '（元請・全体）'); foreach (!empty($ctx['site']) ? kz_tree((int)$ctx['site']) : array() as $x) $opts[(string)$x['id']] = $x['tier'] . '次 ' . $x['cname']; }
            $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($opts as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>';
        } elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : '') . '>' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($t === 'num' && $val !== '' ? rtrim(rtrim(number_format((float)$val, 2, '.', ''), '0'), '.') : $val) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : ($t === 'date' ? ' placeholder="2026-04-01"' : '')) . ($t === 'date' || $t === 'num' ? ' inputmode="' . ($t === 'num' ? 'decimal' : 'text') . '"' : '') . '>';
        if (!empty($f['help'])) $o .= '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>';
        $o .= '</div>';
    }
    return $o . '</div>';
}
/** 送られた値を欄の決まりで読む。日付は Y-m-d に揃える。戻り値は [値, エラー]。 */
function kz_read(array $spec, array $src, array $ctx = array()): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        if (!empty($f['prime']) && kz_portal()) continue;
        $k = $f['k']; $t = $f['t'] ?? 'text'; $raw = trim((string)($src[$k] ?? ''));
        if ($t === 'check') { $v[$k] = !empty($src[$k]) ? 1 : 0; continue; }
        if ($t === 'num') { $n = kz_num($raw); if ($raw !== '' && $n === null && !$err) $err = $f['l'] . 'は数字で入れてください。'; $v[$k] = $n; continue; }
        if ($t === 'worker' || $t === 'contract') { $v[$k] = (int)$raw ?: null; continue; }
        if ($t === 'date' && $raw !== '') { $d = kz_date($raw); if ($d === '' && !$err) $err = $f['l'] . 'は 2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) $raw = '';
        if (!empty($f['req']) && $raw === '' && !$err) $err = $f['l'] . 'を入れてください。';
        $v[$k] = mb_substr($raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    if (isset($v['ccus_id'])) { $v['ccus_id'] = preg_replace('/[\s-]/', '', mb_convert_kana((string)$v['ccus_id'], 'n', 'UTF-8')); if (!$err && ($ctx['ccus'] ?? '') === 'worker' && !kz_ccus_ok($v['ccus_id'])) $err = 'CCUS 技能者ID は14桁の数字で入れてください（中身の照会はしません）。'; }
    return array($v, $err);
}

/* ================= 入口 ================= */
if (PHP_SAPI !== 'cli' || getenv('KZ_WEB_TEST')) {
    session_name('kanzen_' . substr(hash('sha256', __DIR__), 0, 12)); session_start();
    $p = (string)($_GET['p'] ?? '');
    if (($_GET['api'] ?? '') === 'mcp') { kz_api_mcp(); exit; }
    if (isset($_GET['k'])) { kz_portal_route($p); exit; }
    if ($p === 'login' || !kz_in()) { kz_page_login(); exit; }
    $id = (int)($_GET['id'] ?? 0);
    switch ($p) {
        case 'settings': kz_page_settings(); break;
        case 'rules': kz_page_rules(); break;
        case 'sites': kz_page_sites(); break;
        case 'site': kz_page_site($id); break;
        case 'site_edit': kz_page_site_edit($id); break;
        case 'contract': kz_page_contract($id); break;
        case 'contract_edit': kz_page_contract_edit($id); break;
        case 'companies': kz_page_companies(); break;
        case 'company_edit': kz_page_company_edit($id); break;
        case 'workers': kz_page_workers(); break;
        case 'worker_edit': kz_page_worker_edit($id); break;
        case 'crew_edit': kz_page_crew_edit($id); break;
        case 'row_edit': kz_page_row_edit((string)($_GET['t'] ?? ''), $id); break;
        case 'ky': kz_page_ky(); break;
        case 'ky_edit': kz_page_ky_edit($id); break;
        case 'hiyari': kz_page_hiyari(); break;
        case 'hiyari_edit': kz_page_hiyari_edit($id); break;
        case 'photo': kz_page_photo((string)($_GET['t'] ?? ''), $id); break;
        case 'edu': kz_page_edu(); break;
        case 'due': kz_page_due(); break;
        case 'print': kz_page_print(); break;
        case 'csv': kz_page_csv(); break;
        case 'import': kz_page_import((int)($_GET['contract'] ?? 0)); break;
        case 'logout': $_SESSION = array(); kz_go(kz_u()); break;
        default: kz_page_home();
    }
}

/* ================= 画面 ================= */
function kz_page_login(): void
{
    $err = '';
    if (kz_post()) {
        if (KZ_PASS !== '' && hash_equals((string)KZ_PASS, (string)($_POST['pass'] ?? ''))) { session_regenerate_id(true); $_SESSION['kz_in'] = kz_fp(); kz_go(kz_u()); return; }
        $err = KZ_PASS === '' ? '合言葉（KZ_PASS）が設定されていません。kanzen_config.php に書いてください。' : '合言葉が違います。';
        usleep(600000);
    }
    kz_head('ログイン｜' . KZ_NAME); kz_top('login');
    echo '<div class="card" style="max-width:420px;margin:30px auto"><h1>ログイン</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . '<form method="post"><label class="f">合言葉</label><input type="password" name="pass" autocomplete="current-password" autofocus><p style="margin-top:12px"><button class="btn">入る</button></p></form>'
       . '<p class="mut">下請の方は、元請から届いた URL（会社ごとの入力画面）を開いてください。</p></div>';
    kz_foot();
}

function kz_page_home(): void
{
    $sites = kz_sites(true); $prime = kz_prime();
    $perm = kz_due_permits(); $hl = kz_due_health(); $ql = kz_due_quals(); [$ico, $iwk] = kz_due_insurance(); $docs = kz_due_docs(); $edu = kz_due_edu(); $veh = kz_due_vehicles();
    $nw = count(kz_active_workers()); $sub = count(array_filter($docs, fn($c) => $c['doc_status'] === 'teishutsu'));
    kz_head('ホーム｜' . KZ_NAME); kz_top('');
    echo '<div class="card"><h1>安全書類の台帳</h1><p class="mut">現場ごとに下請（次数つき）・作業員・車両・持込機械を台帳にし、施工体制台帳・再下請負通知書・施工体系図・作業員名簿などを印刷します。下請には会社ごとの入力画面の URL を渡し、出てきた内容を元請が確かめて受け付けます。</p>';
    if (!$prime) echo '<div class="note">はじめに「会社」で自社（元請）を登録し、「元請（自社）」に印を付けてください。施工体制台帳の元請の欄に使います。</div>';
    $st = fn(string $href, int $n, string $label, bool $bad = true) => '<a class="stat" href="' . h($href) . '"><b' . ($n && $bad ? ' class="ng"' : '') . '>' . $n . '</b><span>' . $label . '</span></a>';
    echo '<div class="grid4" style="margin-top:8px">' . $st(kz_u('sites'), count($sites), '施工中・着工前の現場', false) . $st(kz_u('workers'), $nw, '現場に入っている作業員', false)
       . $st(kz_u('due') . '#docs', $sub, '下請から出てきて確認待ちの書類') . $st(kz_u('due') . '#docs', count($docs) - $sub, '未提出・差し戻しの下請')
       . $st(kz_u('due') . '#permit', count($perm), '建設業許可の満了が近い・過ぎた・日付が無い会社') . $st(kz_u('due') . '#health', count($hl), '健康診断から1年たつ・たった・日付が無い人')
       . $st(kz_u('due') . '#qual', count($ql), '期限が近い・過ぎた資格') . $st(kz_u('due') . '#ins', count($ico) + count($iwk), '社会保険が未加入・未確認（会社と人）')
       . $st(kz_u('due') . '#edu', count($edu), '新規入場者教育の記録が無い人') . $st(kz_u('due') . '#veh', count($veh), '車両の保険・車検の期限が近い・過ぎた')
       . '</div></div>';
    echo '<div class="card"><div class="bar"><h2 style="margin:0">現場</h2><span style="flex:1"></span><a class="btn sm" href="' . h(kz_u('site_edit')) . '">＋ 現場を足す</a></div>';
    if (!$sites) echo '<p class="mut" style="margin-top:8px">現場がまだありません。</p>';
    else {
        echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>工事名称</th><th>工期</th><th class="n">下請</th><th class="n">作業員</th><th>書類</th></tr>';
        foreach ($sites as $s) {
            $tr = kz_tree((int)$s['id']); $cnt = array_count_values(array_column($tr, 'doc_status'));
            $nwk = (int)kz_one('SELECT COUNT(*) n FROM crew r JOIN contracts c ON c.id = r.contract_id WHERE c.site_id = ?', array((int)$s['id']))['n'];
            echo '<tr><td><a href="' . h(kz_u('site', array('id' => $s['id']))) . '"><b>' . h($s['name']) . '</b></a><br><span class="mut">' . h($s['place']) . '</span></td><td>' . h($s['start_on']) . '〜' . h($s['end_on']) . '</td><td class="n">' . count($tr) . '</td><td class="n">' . $nwk . '</td><td>';
            foreach (kz_doc_status() as $k => $t) if (!empty($cnt[$k])) echo kz_status_tag($k) . ' ' . $cnt[$k] . ' ';
            echo '</td></tr>';
        }
        echo '</table></div>';
    }
    echo '</div>';
    if ($docs) {
        echo '<div class="card"><h2>下請の書類（受け付けていないもの）</h2><div class="scroll-x"><table><tr><th>状態</th><th>会社</th><th>現場</th></tr>';
        foreach (array_slice($docs, 0, 12) as $c) echo '<tr><td>' . kz_status_tag($c['doc_status']) . '</td><td><a href="' . h(kz_u('contract', array('id' => $c['id']))) . '">' . h($c['cname']) . '</a>' . ($c['return_note'] && $c['doc_status'] === 'modoshi' ? '<br><span class="mut">差し戻しの理由：' . h($c['return_note']) . '</span>' : '') . '</td><td>' . h($c['sname']) . '</td></tr>';
        echo '</table></div></div>';
    }
    kz_foot();
}

function kz_page_settings(): void
{
    $msg = '';
    if (kz_post() && kz_csrf_ok()) {
        foreach (array('soon_days', 'health_days') as $k) { $n = (int)($_POST[$k] ?? 0); if ($n > 0 && $n < 3650) kz_set($k, (string)$n); }
        $msg = '保存しました。';
    }
    kz_head('設定｜' . KZ_NAME); kz_top('');
    echo '<div class="card" style="max-width:720px"><h1>設定</h1>' . kz_msgs($msg, '') . '<form method="post">' . kz_csrf()
       . '<label class="f">「近い」とみる日数（資格・車両の保険・健康診断）</label><input type="text" name="soon_days" value="' . kz_soon_days() . '" inputmode="numeric"><p class="mut">建設業許可は、この日数と90日の長いほうで「近い」とみます（更新の申請は満了の30日前まで：建設業法施行規則第5条。kkensetsu と同じ）。</p>'
       . '<label class="f">健康診断の間隔（日）</label><input type="text" name="health_days" value="' . kz_health_days() . '" inputmode="numeric"><p class="mut">初めは365日（定期健康診断は1年以内ごとに1回：労働安全衛生規則第44条第1項）。深夜業など特定業務の人は6月以内ごと（同第45条第1項）なので、現場の決まりに合わせて変えてください。</p>'
       . '<p style="margin-top:12px"><button class="btn">保存</button></p></form>'
       . '<h2 style="margin-top:18px">会社の名前・合言葉・AI</h2><p class="mut">kanzen_config.php に書きます（KZ_ORG_NAME・KZ_PASS・KZ_AI_URL・KZ_API_TOKEN）。</p></div>';
    kz_foot();
}

function kz_page_rules(): void
{
    kz_head('決まりと出どころ｜' . KZ_NAME); kz_top('');
    echo '<div class="card"><h1>決まりと出どころ</h1><p class="mut">条文を短くしたものです。目安で、最終判断は人が行います。条文は e-Gov 法令検索で確かめてください。</p><div class="scroll-x"><table><tr><th>こと</th><th>決まり（短くしたもの）</th><th>根拠</th></tr>';
    foreach (kz_taicho_rules() as $r) echo '<tr><td><b>' . h($r['what']) . '</b></td><td>' . h($r['rule']) . '</td><td>' . h($r['basis']) . '</td></tr>';
    echo '<tr><td><b>建設業許可の有効期間</b></td><td>5年ごとに更新を受けないと効力を失う。この台帳は、許可日から5年目の前日を満了日として出す</td><td>建設業法第3条第3項</td></tr>';
    echo '<tr><td><b>定期健康診断</b></td><td>常時使用する労働者に1年以内ごとに1回（特定業務従事者は6月以内ごと）。この台帳は設定の日数で「1年たった」を出す</td><td>労働安全衛生規則第44条・第45条</td></tr>';
    echo '</table></div><h2 style="margin-top:14px">施工体制台帳に書くこと（建設業法施行規則第14条の2）</h2><ul class="mut"><li>作成建設業者：許可を受けた建設業の種類・健康保険等の加入状況</li><li>請け負った工事：名称・内容・工期、発注者と契約した日・発注者・契約した営業所、監督員・現場代理人（権限と意見の申出の方法）、主任技術者または監理技術者（資格・専任か）、監理技術者補佐、専門技術者</li><li>工事に従事する者：氏名・生年月日・年齢、職種、社会保険の加入等の状況、中小企業退職金共済法の被共済者か、安全衛生に関する教育の内容、資格（本人が希望しないときは資格を除く）</li><li>一号特定技能外国人・外国人技能実習生の従事の状況</li><li>下請負人：商号・住所、許可番号と許可業種、健康保険等の加入状況、請け負った工事の名称・内容・工期・契約日、監督員・現場代理人・主任技術者・専門技術者、作業員の事項</li></ul>'
       . '<p class="mut">出どころ：<a href="' . h(KZ_EGOV_KISOKU_URL) . '" target="_blank" rel="noopener">建設業法施行規則</a>（' . h(KZ_EGOV_KISOKU_VER) . '）・<a href="' . h(KZ_EGOV_HOU_URL) . '" target="_blank" rel="noopener">建設業法</a>（' . h(KZ_EGOV_HOU_VER) . '）・<a href="' . h(KZ_EGOV_REI_URL) . '" target="_blank" rel="noopener">建設業法施行令</a>（' . h(KZ_EGOV_REI_VER) . '）・<a href="' . h(KZ_EGOV_NYUSATSU_URL) . '" target="_blank" rel="noopener">入札契約適正化法</a>・<a href="' . h(KZ_EGOV_ANEI_URL) . '" target="_blank" rel="noopener">労働安全衛生規則</a></p>'
       . '<h2 style="margin-top:14px">書類の書式について</h2><p class="mut">印刷の書式は、法令の記載事項と、全建統一様式（' . h(KZ_ZENKEN_VER) . '・一般社団法人 全国建設業協会）の様式の名称・番号に合わせて作った独自のものです。全建統一様式そのものの写しではありません。様式の名称と番号は <a href="' . h(KZ_ZENKEN_BOOK_URL) . '" target="_blank" rel="noopener">全建の書籍案内</a> で確かめています。元請や発注者が様式を決めているときは、そちらに従ってください。</p>'
       . '<div class="scroll-x"><table><tr><th>書類</th><th>全建統一様式での番号</th><th>法令</th><th>用紙</th></tr>';
    foreach (kz_forms() as $f) echo '<tr><td>' . h($f['name']) . '</td><td>' . h($f['zenken'] ?: '（独自）') . '</td><td>' . h($f['basis']) . '</td><td>' . h(str_replace(array('portrait', 'landscape'), array('縦', '横'), $f['size'])) . '</td></tr>';
    echo '</table></div></div>';
    kz_foot();
}

/* ----- 現場 ----- */
function kz_page_sites(): void
{
    kz_head('現場｜' . KZ_NAME); kz_top('sites');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">現場</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kz_u('site_edit')) . '">＋ 現場を足す</a></div><div class="scroll-x" style="margin-top:8px"><table><tr><th>工事名称</th><th>発注者</th><th>工期</th><th>状態</th><th class="n">下請</th></tr>';
    foreach (kz_sites() as $s) echo '<tr><td><a href="' . h(kz_u('site', array('id' => $s['id']))) . '"><b>' . h($s['name']) . '</b></a><br><span class="mut">' . h($s['place']) . '</span></td><td>' . h($s['client_name']) . '</td><td>' . h($s['start_on']) . '〜' . h($s['end_on']) . '</td><td>' . h($s['status']) . '</td><td class="n">' . (int)kz_one('SELECT COUNT(*) n FROM contracts WHERE site_id = ?', array((int)$s['id']))['n'] . '</td></tr>';
    echo '</table></div></div>';
    kz_foot();
}
function kz_page_site_edit(int $id): void
{
    $s = kz_site($id); if ($id && !$s) { kz_404(); return; }
    $err = ''; $v = $s ?: array('status' => '施工中', 'agent' => '', 'doc_place' => '現場事務所');
    if (kz_post()) {
        [$v, $err] = kz_read(kz_spec('site'), $_POST);
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $s) { kz_exec('DELETE FROM sites WHERE id = ?', array($id)); kz_go(kz_u('sites')); return; }
        if (!$err) { if ($s) kz_update('sites', $id, $v); else $id = kz_insert('sites', $v); kz_go(kz_u('site', array('id' => $id))); return; }
    }
    kz_head(($s ? '現場を直す' : '現場を足す') . '｜' . KZ_NAME); kz_top('sites');
    echo '<div class="card"><h1>' . ($s ? '現場を直す' : '現場を足す') . '</h1>' . kz_msgs('', $err) . '<form method="post">' . kz_csrf() . kz_fields(kz_spec('site'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($s ? kz_u('site', array('id' => $id)) : kz_u('sites')) . '">戻る</a>'
       . ($s ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この現場と、下請・作業員の入場の記録・KY・ヒヤリハットを消します。会社と作業員の台帳は残ります。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kz_foot();
}
function kz_site_links(int $sid): string
{
    $o = array();
    foreach (kz_forms() as $k => $f) if ($f['scope'] === 'site') $o[] = '<a class="btn gray sm" target="_blank" href="' . h(kz_u('print', array('f' => $k, 'site' => $sid))) . '">' . h($f['name']) . '</a>';
    return implode(' ', $o);
}
function kz_page_site(int $id): void
{
    $s = kz_site($id); if (!$s) { kz_404(); return; }
    $tree = kz_tree($id); $prime = kz_prime(); [$sum, $need] = kz_taicho_need($s);
    kz_head($s['name'] . '｜' . KZ_NAME); kz_top('sites');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(kz_u('sites')) . '">← 現場</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($s['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(kz_u('site_edit', array('id' => $id))) . '">直す</a></div>'
       . '<dl class="meta" style="margin-top:8px"><dt>工事場所</dt><dd>' . h($s['place']) . '</dd><dt>工期</dt><dd>' . h($s['start_on']) . '〜' . h($s['end_on']) . '（' . h($s['status']) . '）</dd><dt>発注者</dt><dd>' . h($s['client_name']) . '</dd><dt>元請</dt><dd>' . h($prime['name'] ?? '（会社で元請に印を付ける）') . '</dd>'
       . '<dt>' . h($s['chief_kind'] ?: '技術者') . '</dt><dd>' . h($s['chief_name']) . ((int)$s['chief_fulltime'] ? '（専任）' : '') . '</dd><dt>現場代理人</dt><dd>' . h($s['agent']) . '</dd><dt>統括安全衛生責任者</dt><dd>' . h($s['safety_head']) . '</dd></dl>'
       . '<div class="info">' . h($need) . ($sum > 0 ? '（1次の合計 ' . number_format($sum) . ' 円）' : '') . ' 目安です。</div></div>';
    echo '<div class="card"><div class="bar"><h2 style="margin:0">下請（次数の順）</h2><span style="flex:1"></span><a class="btn sm" href="' . h(kz_u('contract_edit', array('site' => $id))) . '">＋ 下請を足す</a></div>';
    if (!$tree) echo '<p class="mut" style="margin-top:8px">下請がまだありません。「＋ 下請を足す」で1次の会社から入れます。2次から下は、ここで足すか、下請の入力画面から下請自身が足せます。</p>';
    else {
        echo '<div class="scroll-x" style="margin-top:8px"><table class="tree"><tr><th>次数</th><th>会社・工事の内容</th><th>工期</th><th class="n">作業員</th><th>書類</th></tr>';
        foreach ($tree as $c) {
            $n = (int)kz_one('SELECT COUNT(*) n FROM crew WHERE contract_id = ?', array((int)$c['id']))['n'];
            echo '<tr><td class="t"><span style="display:inline-block;width:' . (($c['tier'] - 1) * 1.2) . 'em"></span><span class="tier">' . $c['tier'] . '次</span></td><td><a href="' . h(kz_u('contract', array('id' => $c['id']))) . '"><b>' . h($c['cname']) . '</b></a><br><span class="mut">' . h($c['work_content']) . ($c['trade'] ? '（' . h($c['trade']) . '）' : '') . '</span></td><td>' . h($c['start_on']) . '〜' . h($c['end_on']) . '</td><td class="n">' . $n . '</td><td>' . kz_status_tag($c['doc_status']) . '</td></tr>';
        }
        echo '</table></div>';
    }
    echo '</div><div class="card"><h2>書類を印刷する（現場ごと）</h2><p class="noprint">' . kz_site_links($id) . '</p>'
       . '<p class="mut">下請ごとの書類（再下請負通知書・作業員名簿・持込機械等使用届・工事・通勤用車両届）は、下請の画面から印刷します。新規入場時等教育実施報告書は「新規入場者教育」から日付を選んで印刷します。</p></div>';
    $ky = kz_all('SELECT * FROM ky WHERE site_id = ? ORDER BY held_on DESC LIMIT 5', array($id)); $hy = kz_all('SELECT * FROM hiyari WHERE site_id = ? ORDER BY happened_on DESC LIMIT 5', array($id));
    echo '<div class="grid2"><div class="card" style="margin:0"><div class="bar"><h2 style="margin:0">KY活動</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(kz_u('ky_edit', array('site' => $id))) . '">＋ 記録する</a></div><ul>';
    foreach ($ky as $k) echo '<li><a href="' . h(kz_u('ky_edit', array('id' => $k['id']))) . '">' . h($k['held_on']) . ' ' . h($k['work']) . '</a></li>';
    echo '</ul></div><div class="card" style="margin:0"><div class="bar"><h2 style="margin:0">ヒヤリハット</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(kz_u('hiyari_edit', array('site' => $id))) . '">＋ 記録する</a></div><ul>';
    foreach ($hy as $k) echo '<li><a href="' . h(kz_u('hiyari_edit', array('id' => $k['id']))) . '">' . h($k['happened_on']) . ' ' . h(mb_strimwidth((string)$k['what'], 0, 60, '…')) . '</a></li>';
    echo '</ul></div></div>';
    kz_foot();
}

/* ----- 下請の契約 ----- */
function kz_company_opts($cur, bool $prime = false): string
{
    $o = '<option value="">（会社を選ぶ）</option><option value="new">＋ 新しい会社を足す（下の欄に会社名）</option>';
    foreach (kz_all('SELECT id, name FROM companies' . ($prime ? '' : ' WHERE is_prime = 0') . ' ORDER BY name') as $c) $o .= '<option value="' . (int)$c['id'] . '"' . ((string)$cur === (string)$c['id'] ? ' selected' : '') . '>' . h($c['name']) . '</option>';
    return $o;
}
function kz_page_contract_edit(int $id): void
{
    $c = kz_contract($id); if ($id && !$c) { kz_404(); return; }
    if ($c && !kz_can_contract((int)$c['id'])) { kz_404('この下請は開けません'); return; }
    $site_id = $c ? (int)$c['site_id'] : (int)($_GET['site'] ?? 0); $s = kz_site($site_id); if (!$s) { kz_404(); return; }
    $parent_fixed = kz_portal() && !$c ? (int)kz_portal()['id'] : null;   // 下請の画面から足すときは、自分の下（再下請）に決まる
    $err = ''; $v = $c ?: array('parent_id' => $parent_fixed ?? (int)($_GET['parent'] ?? 0), 'company_id' => '', 'start_on' => $s['start_on'], 'end_on' => $s['end_on']);
    $own = kz_portal() && $c && (int)$c['id'] === (int)kz_portal()['id'];
    if (kz_post()) {
        [$r, $err] = kz_read(kz_spec('contract'), $_POST); $v = $r + array('parent_id' => $parent_fixed ?? ((int)($_POST['parent_id'] ?? 0) ?: null), 'company_id' => (string)($_POST['company_id'] ?? ''));
        if ($own || ($c && kz_portal())) { $v['parent_id'] = $c['parent_id']; $v['company_id'] = (string)$c['company_id']; }
        $newname = trim((string)($_POST['new_company'] ?? ''));
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (kz_portal() && !kz_portal_editable()) $err = '提出したあとは直せません。直すときは元請に差し戻してもらってください。';
        elseif (!empty($_POST['delete']) && $c && !$own) { kz_exec('DELETE FROM contracts WHERE id = ?', array($id)); kz_go(kz_portal() ? kz_u() : kz_u('site', array('id' => $site_id))); return; }
        if (!$err && $v['company_id'] === 'new' && $newname === '') $err = '新しい会社の名前を入れてください。';
        if (!$err && $v['company_id'] !== 'new' && !kz_get('companies', (int)$v['company_id'])) $err = '会社を選んでください。';
        if (!$err && kz_portal() && $v['company_id'] !== 'new' && !kz_can_company((int)$v['company_id'])) $err = '下請の画面からは、新しい会社として足してください。';
        if (!$err && $v['parent_id']) { $pc = kz_get('contracts', (int)$v['parent_id']); if (!$pc || (int)$pc['site_id'] !== $site_id || ($c && (int)$pc['id'] === $id)) $err = '注文者（上の次数の会社）を選び直してください。'; elseif ($c && kz_is_below((int)$pc['id'], $id)) $err = '自分より下の会社を注文者にはできません。'; }
        if (!$err) {
            if ($v['company_id'] === 'new') $v['company_id'] = kz_insert('companies', array('name' => mb_substr($newname, 0, 200)));
            $row = $r + array('parent_id' => $v['parent_id'] ?: null, 'company_id' => (int)$v['company_id']);
            if ($c) kz_update('contracts', $id, $row); else $id = kz_insert('contracts', $row + array('site_id' => $site_id, 'token' => kz_token(), 'doc_status' => 'mitei'));
            kz_go(kz_portal() ? kz_u() : kz_u('contract', array('id' => $id))); return;
        }
    }
    kz_head(($c ? '下請の契約を直す' : '下請を足す') . '｜' . KZ_NAME); kz_top('sites');
    echo '<div class="card"><h1>' . ($c ? '下請の契約を直す' : (kz_portal() ? '再下請の会社を足す' : '下請を足す')) . '</h1><p class="mut">現場：' . h($s['name']) . '</p>' . kz_msgs('', $err) . '<form method="post">' . kz_csrf();
    if (!$own && !($c && kz_portal())) {
        echo '<div class="fg"><div class="w2"><label class="f">会社 <span class="req">*</span></label><select name="company_id">' . (kz_portal() ? '<option value="new" selected>＋ 新しい会社を足す</option>' : kz_company_opts($v['company_id'])) . '</select></div><div class="w2"><label class="f">新しい会社の名前（足すとき）</label><input type="text" name="new_company" value="' . h($_POST['new_company'] ?? '') . '"></div>';
        if ($parent_fixed === null) {
            echo '<div class="w1"><label class="f">注文者（この会社に工事を出す会社）</label><select name="parent_id"><option value="">元請（1次として足す）</option>';
            foreach (kz_tree($site_id) as $x) if (!$c || ((int)$x['id'] !== $id && !kz_is_below((int)$x['id'], $id))) echo '<option value="' . (int)$x['id'] . '"' . ((int)$v['parent_id'] === (int)$x['id'] ? ' selected' : '') . '>' . $x['tier'] . '次 ' . h($x['cname']) . '（' . h($x['work_content']) . '）</option>';
            echo '</select></div>';
        }
        echo '</div>';
    } else echo '<p><b>' . h($c['cname']) . '</b>（' . kz_tier($c) . '次）</p>';
    echo kz_fields(kz_spec('contract'), $v) . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kz_portal() ? kz_u() : ($c ? kz_u('contract', array('id' => $id)) : kz_u('site', array('id' => $site_id)))) . '">戻る</a>'
       . ($c && !$own ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この下請と、その下の次数の下請・入場の記録・車両・機械・火気の記録を消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kz_foot();
}
/** $cid が $top の下（子・孫…）にあるか。 */
function kz_is_below(int $cid, int $top): bool
{
    $c = kz_get('contracts', $cid); $n = 0;
    while ($c && !empty($c['parent_id']) && $n++ < 12) { if ((int)$c['parent_id'] === $top) return true; $c = kz_get('contracts', (int)$c['parent_id']); }
    return false;
}
function kz_portal_url(array $c): string
{
    $base = (kz_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . kz_self();
    return $base . '?k=' . $c['token'];
}
/** 下請1社の中身（元請の画面と下請の入力画面で同じものを出す）。 */
function kz_contract_body(array $c): string
{
    $co = kz_get('companies', (int)$c['company_id']); $crew = kz_crew((int)$c['id']); $cid = (int)$c['id']; $ed = !kz_portal() || kz_portal_editable();
    $kids = kz_all('SELECT c.*, m.name cname FROM contracts c JOIN companies m ON m.id = c.company_id WHERE c.parent_id = ? ORDER BY c.id', array($cid));
    $exp = kz_company_expiry($co);
    $o = '<div class="card"><div class="bar"><h2 style="margin:0">会社</h2><span style="flex:1"></span>' . ($ed ? '<a class="btn gray sm" href="' . h(kz_u('company_edit', array('id' => $co['id']))) . '">会社の情報を直す</a>' : '') . '</div>'
       . '<dl class="meta" style="margin-top:8px"><dt>会社名</dt><dd><b>' . h($co['name']) . '</b>（代表者 ' . h($co['rep_name']) . '）</dd><dt>住所・電話</dt><dd>' . h($co['address']) . '　' . h($co['tel']) . '</dd>'
       . '<dt>建設業許可</dt><dd>' . h($co['permit_no'] ?: '（未入力）') . ' ' . h($co['permit_kind']) . ($exp ? '<br><span class="mut">満了日 ' . h($exp) . '</span> ' . (($lv = kz_level($exp, kz_permit_soon_days())) ? kz_lv($lv, $exp) : '') : '') . '</dd>'
       . '<dt>社会保険</dt><dd>健康保険 ' . h($co['ins_health'] ?: '未確認') . '・厚生年金保険 ' . h($co['ins_pension'] ?: '未確認') . '・雇用保険 ' . h($co['ins_employ'] ?: '未確認') . '</dd><dt>建退共</dt><dd>' . h($co['taikyo'] ?: '未確認') . '</dd></dl></div>';
    $o .= '<div class="card"><div class="bar"><h2 style="margin:0">契約の内容</h2><span style="flex:1"></span>' . ($ed ? '<a class="btn gray sm" href="' . h(kz_u('contract_edit', array('id' => $cid))) . '">直す</a>' : '') . '</div><dl class="meta" style="margin-top:8px">'
       . '<dt>工事の内容</dt><dd>' . h($c['work_content']) . ($c['trade'] ? '（' . h($c['trade']) . '）' : '') . '</dd><dt>工期</dt><dd>' . h($c['start_on']) . '〜' . h($c['end_on']) . '</dd><dt>契約日</dt><dd>' . h($c['contract_on']) . '</dd>'
       . '<dt>現場代理人</dt><dd>' . h($c['agent']) . '</dd><dt>主任技術者</dt><dd>' . h($c['chief_name']) . ($c['chief_qual'] ? '（' . h($c['chief_qual']) . '）' : '') . ((int)$c['chief_fulltime'] ? '・専任' : '') . '</dd><dt>安全衛生責任者</dt><dd>' . h($c['safety_resp']) . '</dd><dt>職長</dt><dd>' . h($c['foreman']) . '</dd></dl></div>';
    // 作業員
    $o .= '<div class="card"><div class="bar"><h2 style="margin:0">作業員（' . count($crew) . '人）</h2><span style="flex:1"></span>'
       . ($ed ? '<a class="btn sm" href="' . h(kz_u('worker_edit', array('company' => $co['id'], 'contract' => $cid))) . '">＋ 作業員を足す</a><a class="btn gray sm" href="' . h(kz_u('import', array('contract' => $cid))) . '">CSV で取り込む</a>' : '')
       . '<a class="btn gray sm" href="' . h(kz_u('csv', array('t' => 'meibo', 'contract' => $cid))) . '">CSV</a><a class="btn gray sm" target="_blank" href="' . h(kz_u('print', array('f' => 'meibo', 'contract' => $cid))) . '">作業員名簿を印刷</a></div>';
    if ($crew) {
        $o .= '<div class="scroll-x" style="margin-top:8px"><table><tr><th>氏名</th><th>職種</th><th class="n">年齢</th><th>健康診断</th><th>社会保険</th><th>入場日・教育</th><th></th></tr>';
        foreach ($crew as $w) {
            $hn = $w['health_on'] ? date('Y-m-d', strtotime($w['health_on'] . ' +' . kz_health_days() . ' days')) : ''; $hl = $w['health_on'] ? kz_level($hn, kz_soon_days()) : 'none';
            $o .= '<tr><td><a href="' . h(kz_u('worker_edit', array('id' => $w['id'], 'contract' => $cid))) . '"><b>' . h($w['name']) . '</b></a>' . ((int)$w['foreman'] ? ' <span class="tier">職長</span>' : '') . '<br><span class="mut">' . h($w['kana']) . '</span></td><td>' . h($w['job']) . '</td><td class="n">' . h((string)kz_age((string)$w['birth'])) . '</td>'
               . '<td>' . h($w['health_on']) . ($hl ? '<br>' . ($hl === 'none' ? '<span class="lv none">日付が無い</span>' : '<span class="lv ' . $hl . '">' . ($hl === 'over' ? '1年を過ぎた' : 'もうすぐ1年') . '</span>') : '') . '</td>'
               . '<td>' . h(kz_ins_label($w)) . (in_array('未加入', array($w['ins_health'], $w['ins_pension'], $w['ins_employ']), true) ? '<br><span class="warn">未加入がある</span>' : '') . '</td>'
               . '<td>' . h($w['entered_on']) . '<br>' . ($w['edu_on'] ? '<span class="mut">教育 ' . h($w['edu_on']) . '</span>' : '<span class="warn">教育の記録なし</span>') . '</td>'
               . '<td class="noprint">' . ($ed ? '<a class="btn gray sm" href="' . h(kz_u('crew_edit', array('id' => $w['crew_id']))) . '">入場・教育</a> ' : '') . '<a class="btn gray sm" target="_blank" href="' . h(kz_u('print', array('f' => 'chosa', 'contract' => $cid, 'worker' => $w['id']))) . '">調査票</a></td></tr>';
        }
        $o .= '</table></div>';
    } else $o .= '<p class="mut" style="margin-top:8px">作業員がまだいません。</p>';
    $o .= '</div>';
    // 車両・機械・火気
    foreach (array('vehicle' => array('vehicles', '車両（工事用・通勤用）', 'sharyo', '工事・通勤用車両届'), 'machine' => array('machines', '持込機械', 'kikai', '持込機械等使用届'), 'fire' => array('fires', '火気使用願', '', '')) as $t => $x) {
        $rows = kz_all('SELECT * FROM ' . $x[0] . ' WHERE contract_id = ? ORDER BY id', array($cid));
        $o .= '<div class="card"><div class="bar"><h2 style="margin:0">' . h($x[1]) . '（' . count($rows) . '）</h2><span style="flex:1"></span>' . ($ed ? '<a class="btn gray sm" href="' . h(kz_u('row_edit', array('t' => $t, 'contract' => $cid))) . '">＋ 足す</a>' : '')
           . ($x[2] && $rows ? '<a class="btn gray sm" target="_blank" href="' . h(kz_u('print', array('f' => $x[2], 'contract' => $cid))) . '">' . h($x[3]) . 'を印刷</a>' : '') . '</div>';
        if ($rows) {
            $o .= '<ul style="margin:8px 0 0">';
            foreach ($rows as $r) {
                $label = $t === 'vehicle' ? ($r['kind'] . '用 ' . $r['plate'] . ' ' . $r['car']) : ($t === 'machine' ? ($r['name'] . ' ' . $r['model'] . '（' . (kz_machine_kinds()[$r['kind']] ?? '') . '）') : ($r['use_from'] . ' ' . $r['place'] . ' ' . $r['work']));
                $o .= '<li><a href="' . h(kz_u('row_edit', array('t' => $t, 'id' => $r['id']))) . '">' . h($label) . '</a>' . ($t === 'fire' ? ' ' . ($r['approved_on'] ? '<span class="tag uketsuke">許可 ' . h($r['approved_on']) . '</span>' : '<span class="tag teishutsu">許可待ち</span>') . ' <a class="mut" target="_blank" href="' . h(kz_u('print', array('f' => 'kaki', 'id' => $r['id']))) . '">印刷</a>' : '') . '</li>';
            }
            $o .= '</ul>';
        }
        $o .= '</div>';
    }
    // 再下請
    $o .= '<div class="card"><div class="bar"><h2 style="margin:0">この会社が工事を出した会社（再下請・' . count($kids) . '）</h2><span style="flex:1"></span>' . ($ed ? '<a class="btn gray sm" href="' . h(kz_u('contract_edit', array('site' => $c['site_id'], 'parent' => $cid))) . '">＋ 再下請を足す</a>' : '')
       . ($kids ? '<a class="btn gray sm" target="_blank" href="' . h(kz_u('print', array('f' => 'saishita', 'contract' => $cid))) . '">再下請負通知書を印刷</a>' : '') . '</div>';
    if ($kids) {
        $o .= '<div class="scroll-x" style="margin-top:8px"><table><tr><th>会社</th><th>工事の内容</th><th>書類</th>' . (kz_portal() ? '<th>その会社の入力画面の URL</th>' : '') . '</tr>';
        foreach ($kids as $k) $o .= '<tr><td>' . (kz_portal() ? h($k['cname']) : '<a href="' . h(kz_u('contract', array('id' => $k['id']))) . '">' . h($k['cname']) . '</a>') . '</td><td>' . h($k['work_content']) . '</td><td>' . kz_status_tag($k['doc_status']) . '</td>' . (kz_portal() ? '<td><code class="url">' . h(kz_portal_url($k)) . '</code></td>' : '') . '</tr>';
        $o .= '</table></div>';
    } else $o .= '<p class="mut" style="margin-top:8px">ありません。工事の一部を他の会社に出したら足してください（再下請負通知が要ります：建設業法第24条の8第2項）。</p>';
    return $o . '</div>';
}
function kz_page_contract(int $id): void
{
    $c = kz_contract($id); if (!$c) { kz_404(); return; }
    $msg = ''; $err = '';
    if (kz_post()) {
        $act = (string)($_POST['act'] ?? '');
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度やってください。';
        elseif ($act === 'accept') { kz_update('contracts', $id, array('doc_status' => 'uketsuke', 'accepted_at' => kz_now(), 'return_note' => '')); $msg = '受け付けました。'; }
        elseif ($act === 'return') { $note = trim((string)($_POST['return_note'] ?? '')); if ($note === '') $err = '差し戻しの理由を書いてください（下請の画面に出ます）。'; else { kz_update('contracts', $id, array('doc_status' => 'modoshi', 'return_note' => mb_substr($note, 0, 1000), 'accepted_at' => null)); $msg = '差し戻しました。下請の入力画面に理由が出ます。'; } }
        elseif ($act === 'token') { kz_update('contracts', $id, array('token' => kz_token())); $msg = '入力画面の URL を作り直しました。前の URL は使えなくなりました。'; }
        $c = kz_contract($id);
    }
    kz_head($c['cname'] . '｜' . KZ_NAME); kz_top('sites');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(kz_u('site', array('id' => $c['site_id']))) . '">← ' . h($c['sname']) . '</a></p>' . kz_msgs($msg, $err);
    echo '<div class="card"><div class="bar"><h1 style="margin:0">' . h($c['cname']) . '</h1><span class="tier">' . kz_tier($c) . '次</span>' . kz_status_tag($c['doc_status']) . '</div>'
       . ($c['submitted_at'] ? '<p class="mut">下請が提出した日時：' . h($c['submitted_at']) . ($c['accepted_at'] ? '・受け付けた日時：' . h($c['accepted_at']) : '') . '</p>' : '')
       . '<h3>下請の入力画面</h3><p class="mut">この URL を下請の担当者に渡すと、ログインなしで、自分の会社・作業員・車両・持込機械・火気使用願・再下請を入れて提出できます。URL を知っている人は誰でも開けるので、メールなどで本人だけに渡してください。</p><code class="url"><a href="' . h(kz_portal_url($c)) . '" target="_blank" rel="noopener">' . h(kz_portal_url($c)) . '</a></code>'
       . '<form method="post" class="bar noprint" style="margin-top:10px">' . kz_csrf() . '<button class="btn sm" name="act" value="accept"' . ($c['doc_status'] === 'uketsuke' ? ' disabled' : '') . '>内容を確かめて受け付ける</button>'
       . '<input type="text" name="return_note" placeholder="差し戻しの理由（例：作業員の健康診断日を入れてください）" style="max-width:420px"><button class="btn gray sm" name="act" value="return">差し戻す</button>'
       . '<span style="flex:1"></span><button class="btn gray sm" name="act" value="token" onclick="return confirm(\'入力画面の URL を作り直します。前の URL は使えなくなります。よいですか？\')">URL を作り直す</button></form>'
       . ($c['doc_status'] === 'modoshi' && $c['return_note'] ? '<div class="note">差し戻しの理由：' . h($c['return_note']) . '</div>' : '') . '</div>';
    echo kz_contract_body($c);
    kz_foot();
}

/* ----- 会社 ----- */
function kz_page_companies(): void
{
    kz_head('会社｜' . KZ_NAME); kz_top('companies');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">会社</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kz_u('company_edit')) . '">＋ 会社を足す</a><a class="btn gray sm" href="' . h(kz_u('csv', array('t' => 'companies'))) . '">CSV</a></div>'
       . '<p class="mut" style="margin-top:6px">建設業許可の期限は <a href="https://kurage.exbridge.jp/kkensetsu.php/" target="_blank" rel="noopener">Kurage 建設業許可 期限管理（kkensetsu）</a> と同じ数え方（許可日から5年目の前日が満了日）です。</p>'
       . '<div class="scroll-x"><table><tr><th>会社名</th><th>建設業許可</th><th>満了日</th><th>社会保険（健・年・雇）</th><th class="n">作業員</th></tr>';
    foreach (kz_all('SELECT m.*, (SELECT COUNT(*) FROM workers w WHERE w.company_id = m.id) nw FROM companies m ORDER BY is_prime DESC, name') as $c) {
        $exp = kz_company_expiry($c); $lv = $exp ? kz_level($exp, kz_permit_soon_days()) : '';
        echo '<tr><td><a href="' . h(kz_u('company_edit', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a>' . ((int)$c['is_prime'] ? ' <span class="tag uketsuke">元請（自社）</span>' : '') . '</td><td>' . h($c['permit_no']) . '<br><span class="mut">' . h($c['permit_trades']) . '</span></td><td>' . ($lv ? kz_lv($lv, $exp) : h($exp)) . '</td>'
           . '<td>' . h(($c['ins_health'] ?: '？') . '・' . ($c['ins_pension'] ?: '？') . '・' . ($c['ins_employ'] ?: '？')) . '</td><td class="n"><a href="' . h(kz_u('workers', array('company' => $c['id']))) . '">' . (int)$c['nw'] . '</a></td></tr>';
    }
    echo '</table></div></div>';
    kz_foot();
}
function kz_page_company_edit(int $id): void
{
    $c = kz_get('companies', $id); if ($id && !$c) { kz_404(); return; }
    if (kz_portal() && (!$c || !kz_can_company($id))) { kz_404('この会社は開けません'); return; }
    $err = ''; $v = $c ?: array();
    if (kz_post()) {
        [$v, $err] = kz_read(kz_spec('company'), $_POST);
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (kz_portal() && !kz_portal_editable()) $err = '提出したあとは直せません。';
        elseif (!kz_portal() && !empty($_POST['delete']) && $c) {
            if (kz_one('SELECT id FROM contracts WHERE company_id = ? LIMIT 1', array($id))) $err = 'この会社は現場の下請に入っているので消せません。先に現場から外してください。';
            else { kz_exec('DELETE FROM companies WHERE id = ?', array($id)); kz_go(kz_u('companies')); return; }
        }
        if (!$err) {
            if (!kz_portal()) { $v['is_prime'] = !empty($_POST['is_prime']) ? 1 : 0; if ($v['is_prime']) kz_exec('UPDATE companies SET is_prime = 0'); }
            if ($c) kz_update('companies', $id, $v); else $id = kz_insert('companies', $v);
            kz_go(kz_portal() ? kz_u() : kz_u('companies')); return;
        }
    }
    kz_head(($c ? '会社の情報を直す' : '会社を足す') . '｜' . KZ_NAME); kz_top('companies');
    echo '<div class="card"><h1>' . ($c ? '会社の情報を直す' : '会社を足す') . '</h1>' . kz_msgs('', $err) . '<form method="post">' . kz_csrf() . kz_fields(kz_spec('company'), $v)
       . (!kz_portal() ? '<label class="c" style="margin-top:12px"><input type="checkbox" name="is_prime" value="1"' . (!empty($v['is_prime']) ? ' checked' : '') . '> 元請（自社）。施工体制台帳の作成建設業者の欄に使う</label>' : '')
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kz_portal() ? kz_u() : kz_u('companies')) . '">戻る</a>'
       . ($c && !kz_portal() ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この会社と作業員を消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kz_foot();
}

/* ----- 作業員 ----- */
function kz_page_workers(): void
{
    $q = trim((string)($_GET['q'] ?? '')); $cid = (int)($_GET['company'] ?? 0);
    $sql = 'SELECT w.*, m.name cname FROM workers w JOIN companies m ON m.id = w.company_id WHERE 1'; $a = array();
    if ($cid) { $sql .= ' AND w.company_id = ?'; $a[] = $cid; }
    if ($q !== '') { $sql .= ' AND (w.name LIKE ? OR w.kana LIKE ? OR w.job LIKE ? OR m.name LIKE ? OR w.ccus_id LIKE ?)'; array_push($a, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%"); }
    $rows = kz_all($sql . ' ORDER BY m.name, w.kana, w.name LIMIT 500', $a);
    kz_head('作業員｜' . KZ_NAME); kz_top('workers');
    echo '<div class="card"><h1>作業員</h1><form method="get" class="bar"><input type="hidden" name="p" value="workers"><input type="search" name="q" value="' . h($q) . '" placeholder="氏名・フリガナ・職種・会社・CCUS ID"><select name="company"><option value="">すべての会社</option>';
    foreach (kz_all('SELECT id, name FROM companies ORDER BY name') as $c) echo '<option value="' . (int)$c['id'] . '"' . ($cid === (int)$c['id'] ? ' selected' : '') . '>' . h($c['name']) . '</option>';
    echo '</select><button class="btn gray sm">探す</button>' . ($cid ? '<a class="btn sm" href="' . h(kz_u('worker_edit', array('company' => $cid))) . '">＋ この会社に作業員を足す</a>' : '') . '</form>';
    echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>氏名</th><th>会社</th><th>職種</th><th class="n">年齢</th><th>血液型</th><th>健康診断</th><th>資格・免許・特別教育</th><th>CCUS 技能者ID</th></tr>';
    foreach ($rows as $w) echo '<tr><td><a href="' . h(kz_u('worker_edit', array('id' => $w['id']))) . '"><b>' . h($w['name']) . '</b></a><br><span class="mut">' . h($w['kana']) . '</span></td><td>' . h($w['cname']) . '</td><td>' . h($w['job']) . '</td><td class="n">' . h((string)kz_age((string)$w['birth'])) . '</td><td>' . h($w['blood'] . ($w['rh'] ? ' Rh' . $w['rh'] : '')) . '</td><td>' . h($w['health_on']) . '</td><td style="max-width:300px">' . h(kz_quals_text((int)$w['id'])) . '</td><td>' . h($w['ccus_id']) . '</td></tr>';
    echo '</table></div><p class="mut">' . count($rows) . ' 人' . (count($rows) >= 500 ? '（500人まで出しています）' : '') . '</p></div>';
    kz_foot();
}
function kz_page_worker_edit(int $id): void
{
    $w = kz_get('workers', $id); if ($id && !$w) { kz_404(); return; }
    $company = $w ? (int)$w['company_id'] : (int)($_GET['company'] ?? 0); $contract = (int)($_GET['contract'] ?? 0);
    if (!kz_get('companies', $company)) { kz_404('会社を選んでから足してください'); return; }
    if (kz_portal() && (!kz_can_company($company) || ($contract && !kz_can_contract($contract)))) { kz_404('この作業員は開けません'); return; }
    if ($contract && (int)(kz_get('contracts', $contract)['company_id'] ?? 0) !== $company) $contract = 0;
    $err = ''; $v = $w ?: array(); $quals = $w ? kz_quals($id) : array();
    if (kz_post()) {
        [$v, $err] = kz_read(kz_spec('worker'), $_POST, array('ccus' => 'worker'));
        $quals = array(); $qk = (array)($_POST['q_kind'] ?? array());
        foreach ($qk as $i => $k) { $name = trim((string)($_POST['q_name'][$i] ?? '')); if ($name === '') continue; $ex = trim((string)($_POST['q_exp'][$i] ?? '')); $got = trim((string)($_POST['q_got'][$i] ?? ''));
            if (($ex !== '' && kz_date($ex) === '') || ($got !== '' && kz_date($got) === '')) { $err = $err ?: '資格の日付は 2026-04-01 のように入れてください（' . $name . '）。'; }
            $quals[] = array('kind' => isset(kz_qual_kinds()[$k]) ? $k : 'その他', 'name' => mb_substr($name, 0, 120), 'number' => mb_substr(trim((string)($_POST['q_no'][$i] ?? '')), 0, 60), 'got_on' => kz_date($got), 'expires_on' => kz_date($ex)); }
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (kz_portal() && !kz_portal_editable()) $err = '提出したあとは直せません。';
        elseif (!empty($_POST['delete']) && $w) { if ($contract && kz_portal()) kz_exec('DELETE FROM crew WHERE contract_id = ? AND worker_id = ?', array($contract, $id)); else kz_exec('DELETE FROM workers WHERE id = ?', array($id)); kz_go(kz_back($contract)); return; }
        if (!$err && !$w && $v['birth'] !== '' && kz_one('SELECT id FROM workers WHERE company_id = ? AND name = ? AND birth = ?', array($company, $v['name'], $v['birth']))) $err = '同じ会社に、同じ氏名・生年月日の人がもういます。';
        if (!$err) {
            $db = kz_db(); $db->beginTransaction();
            if ($w) kz_update('workers', $id, $v); else $id = kz_insert('workers', $v + array('company_id' => $company));
            kz_exec('DELETE FROM worker_quals WHERE worker_id = ?', array($id));
            foreach ($quals as $i => $q) kz_exec('INSERT INTO worker_quals (worker_id, kind, name, number, got_on, expires_on, sort) VALUES (?,?,?,?,?,?,?)', array($id, $q['kind'], $q['name'], $q['number'], $q['got_on'], $q['expires_on'], $i));
            if ($contract && !kz_one('SELECT id FROM crew WHERE contract_id = ? AND worker_id = ?', array($contract, $id))) kz_insert('crew', array('contract_id' => $contract, 'worker_id' => $id, 'entered_on' => kz_date((string)($_POST['entered_on'] ?? '')), 'edu_on' => '', 'edu_by' => '', 'edu_content' => '', 'left_on' => ''));
            $db->commit();
            kz_go(kz_back($contract)); return;
        }
    }
    $in_crew = $contract && $w && kz_one('SELECT id FROM crew WHERE contract_id = ? AND worker_id = ?', array($contract, $id));
    kz_head(($w ? '作業員を直す' : '作業員を足す') . '｜' . KZ_NAME); kz_top('workers');
    echo '<div class="card"><h1>' . ($w ? '作業員を直す' : '作業員を足す') . '</h1><p class="mut">会社：' . h(kz_get('companies', $company)['name']) . '</p>' . kz_msgs('', $err) . '<form method="post">' . kz_csrf() . kz_fields(kz_spec('worker'), $v);
    if ($contract && !$in_crew) echo '<div class="fg"><div class="w3"><label class="f">この現場への入場日</label><input type="text" name="entered_on" value="' . h($_POST['entered_on'] ?? kz_today()) . '"></div></div>';
    echo '<h3>資格・免許・技能講習・特別教育</h3><p class="mut">作業員名簿に出します。期限のあるものは期限を入れると「期限と点検」に出ます。施工体制台帳の資格の欄は、本人が希望しないときは書きません（施行規則第14条の2第1項第2号チ）。</p><div class="scroll-x"><table class="inp" id="qt"><tr><th>種類</th><th>名称</th><th>番号</th><th>取った日</th><th>期限</th></tr>';
    $rows = array_merge($quals, array_fill(0, 3, array('kind' => '特別教育', 'name' => '', 'number' => '', 'got_on' => '', 'expires_on' => '')));
    foreach ($rows as $q) {
        echo '<tr><td><select name="q_kind[]">'; foreach (kz_qual_kinds() as $k => $t) echo '<option value="' . h($k) . '"' . ($q['kind'] === $k ? ' selected' : '') . '>' . h($t) . '</option>'; echo '</select></td>';
        echo '<td><input type="text" name="q_name[]" value="' . h($q['name']) . '" placeholder="例：玉掛け"></td><td><input type="text" name="q_no[]" value="' . h($q['number']) . '"></td><td><input type="text" name="q_got[]" value="' . h($q['got_on']) . '"></td><td><input type="text" name="q_exp[]" value="' . h($q['expires_on']) . '"></td></tr>';
    }
    echo '</table></div><p class="mut">足りないときは、保存すると空の行が3つ増えます。</p>';
    echo '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kz_back($contract)) . '">戻る</a>'
       . ($w ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'' . (kz_portal() && $contract ? 'この現場の名簿から外しますか？' : 'この作業員を台帳から消しますか？（すべての現場の名簿からも外れます）') . '\')">' . (kz_portal() && $contract ? '名簿から外す' : '消す') . '</button>' : '') . '</p></form></div>';
    kz_foot();
}
function kz_back(int $contract): string { return kz_portal() ? kz_u() : ($contract ? kz_u('contract', array('id' => $contract)) : kz_u('workers')); }
function kz_page_crew_edit(int $id): void
{
    $r = kz_one('SELECT r.*, w.name wname FROM crew r JOIN workers w ON w.id = r.worker_id WHERE r.id = ?', array($id)); if (!$r || !kz_can_contract((int)$r['contract_id'])) { kz_404(); return; }
    $err = ''; $v = $r;
    if (kz_post()) {
        [$v, $err] = kz_read(kz_spec('crew'), $_POST);
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (kz_portal() && !kz_portal_editable()) $err = '提出したあとは直せません。';
        elseif (!empty($_POST['delete'])) { kz_exec('DELETE FROM crew WHERE id = ?', array($id)); kz_go(kz_back((int)$r['contract_id'])); return; }
        if (!$err) { kz_update('crew', $id, $v); kz_go(kz_back((int)$r['contract_id'])); return; }
    }
    kz_head('入場と教育｜' . KZ_NAME); kz_top('sites');
    echo '<div class="card"><h1>入場と新規入場者教育：' . h($r['wname']) . '</h1>' . kz_msgs('', $err) . '<form method="post">' . kz_csrf() . kz_fields(kz_spec('crew'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kz_back((int)$r['contract_id'])) . '">戻る</a><span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この現場の名簿から外しますか？\')">名簿から外す</button></p></form></div>';
    kz_foot();
}

/* ----- 車両・持込機械・火気使用願 ----- */
function kz_page_row_edit(string $t, int $id): void
{
    $names = array('vehicle' => '車両', 'machine' => '持込機械', 'fire' => '火気使用願'); if (!isset($names[$t])) { kz_404(); return; }
    $table = kz_tables()[$t]; $r = kz_get($table, $id); if ($id && !$r) { kz_404(); return; }
    $cid = $r ? (int)$r['contract_id'] : (int)($_GET['contract'] ?? 0); $c = kz_contract($cid); if (!$c || !kz_can_contract($cid)) { kz_404(); return; }
    $err = ''; $v = $r ?: array('kind' => $t === 'vehicle' ? '通勤' : ($t === 'machine' ? '電動' : ''), 'use_from' => '', 'fire_resp' => $c['foreman']);
    if (kz_post()) {
        [$v, $err] = kz_read(kz_spec($t), $_POST);
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (kz_portal() && !kz_portal_editable() && $t !== 'fire') $err = '提出したあとは直せません。';
        elseif (kz_portal() && $t === 'fire' && $r && $r['approved_on']) $err = '元請が許可した火気使用願は直せません。新しく出してください。';
        elseif (!empty($_POST['delete']) && $r) { kz_exec('DELETE FROM ' . $table . ' WHERE id = ?', array($id)); kz_go(kz_back($cid)); return; }
        foreach (array('driver_id', 'operator_id') as $k) if (!$err && !empty($v[$k]) && !kz_one('SELECT id FROM crew WHERE contract_id = ? AND worker_id = ?', array($cid, (int)$v[$k]))) $v[$k] = null;
        if (!$err) { if ($r) kz_update($table, $id, $v); else kz_insert($table, $v + array('contract_id' => $cid)); kz_go(kz_back($cid)); return; }
    }
    kz_head($names[$t] . '｜' . KZ_NAME); kz_top('sites');
    echo '<div class="card"><h1>' . h($names[$t]) . ($r ? 'を直す' : 'を足す') . '</h1><p class="mut">' . h($c['cname']) . '・' . h($c['sname']) . '</p>' . kz_msgs('', $err) . '<form method="post">' . kz_csrf() . kz_fields(kz_spec($t), $v, array('contract' => $cid))
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kz_back($cid)) . '">戻る</a>' . ($r ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kz_foot();
}

/* ----- KY 活動・ヒヤリハット ----- */
function kz_site_filter(string $p, int $sid): string
{
    $o = '<form method="get" class="bar"><input type="hidden" name="p" value="' . h($p) . '"><select name="site" onchange="this.form.submit()"><option value="">すべての現場</option>';
    foreach (kz_sites() as $s) $o .= '<option value="' . (int)$s['id'] . '"' . ($sid === (int)$s['id'] ? ' selected' : '') . '>' . h($s['name']) . '</option>';
    return $o . '</select><noscript><button class="btn gray sm">切り替える</button></noscript></form>';
}
function kz_page_ky(): void
{
    $sid = (int)($_GET['site'] ?? 0);
    $rows = kz_all('SELECT k.*, s.name sname, m.name cname FROM ky k JOIN sites s ON s.id = k.site_id LEFT JOIN contracts c ON c.id = k.contract_id LEFT JOIN companies m ON m.id = c.company_id' . ($sid ? ' WHERE k.site_id = ?' : '') . ' ORDER BY k.held_on DESC, k.id DESC LIMIT 300', $sid ? array($sid) : array());
    kz_head('KY活動｜' . KZ_NAME); kz_top('ky');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">KY活動（危険予知）</h1><span style="flex:1"></span>' . kz_site_filter('ky', $sid) . '<a class="btn sm" href="' . h(kz_u('ky_edit', $sid ? array('site' => $sid) : array())) . '">＋ 記録する</a><a class="btn gray sm" href="' . h(kz_u('csv', array('t' => 'ky'))) . '">CSV</a></div>'
       . '<div class="scroll-x" style="margin-top:8px"><table><tr><th>日付</th><th>作業</th><th>現場・会社</th><th>危険と対策</th><th></th></tr>';
    foreach ($rows as $k) {
        $hz = json_decode((string)$k['hazards'], true) ?: array();
        echo '<tr><td>' . h($k['held_on']) . '</td><td><a href="' . h(kz_u('ky_edit', array('id' => $k['id']))) . '"><b>' . h($k['work']) . '</b></a><br><span class="mut">' . h($k['place']) . '</span></td><td>' . h($k['sname']) . '<br><span class="mut">' . h($k['cname'] ?: '元請・全体') . '</span></td><td>' . count($hz) . ' 件' . ($hz ? '<br><span class="mut">' . h(mb_strimwidth((string)$hz[0]['hazard'], 0, 50, '…')) . '</span>' : '') . '</td><td><a class="btn gray sm" target="_blank" href="' . h(kz_u('print', array('f' => 'ky', 'id' => $k['id']))) . '">印刷</a></td></tr>';
    }
    echo '</table></div></div>';
    kz_foot();
}
/** AI に作業の内容から、危険と対策の下書きを頼む（OpenAI 互換）。下書きは保存しない。人が直してから保存する。 */
function kz_ai_ky(string $work, string $place): array
{
    if (KZ_AI_URL === '') throw new RuntimeException('AI の設定（KZ_AI_URL）がありません。');
    $sys = "あなたは建設現場の朝礼で行う危険予知（KY）活動の記録を手伝います。渡された作業の内容と場所から、起こりうる危険と、その対策の下書きを作ります。\n"
         . "決まり:\n- 危険は「〜して〜になる」の形で、具体的な動作と結果を書く。対策は現場で今日できる行動を書く。\n- 法令の条文番号や数値の基準は書かない（確かめられないため）。\n- 3〜5件。\n"
         . '- 出力は次の形の JSON だけ: {"items":[{"hazard":"脚立の天板に乗って作業し、バランスを崩して落ちる","measure":"天板に乗らない。2人1組で脚立を押さえる"}],"goal":"行動目標（短く）"}';
    $body = array('model' => KZ_AI_MODEL, 'temperature' => 0.2, 'max_tokens' => 900, 'messages' => array(array('role' => 'system', 'content' => $sys), array('role' => 'user', 'content' => '作業の内容：' . mb_substr($work, 0, 500) . "\n場所：" . mb_substr($place, 0, 200))));
    if (str_starts_with((string)KZ_AI_MODEL, 'gemma4')) $body['think'] = false;
    $ch = curl_init(KZ_AI_URL);
    curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => array_values(array_filter(array('Content-Type: application/json', KZ_AI_KEY !== '' ? 'Authorization: Bearer ' . KZ_AI_KEY : '')))));
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $e = curl_error($ch); curl_close($ch);
    if ($res === false) throw new RuntimeException('AI につながりません：' . $e);
    $txt = trim((string)(json_decode((string)$res, true)['choices'][0]['message']['content'] ?? ''));
    if ($code >= 400 || $txt === '') throw new RuntimeException('AI から下書きが返りませんでした（HTTP ' . $code . '）。');
    if (!preg_match('/\{.*\}/su', $txt, $m) || !is_array($j = json_decode($m[0], true))) throw new RuntimeException('AI の答えを読めませんでした。もう一度押すか、手で入れてください。');
    $items = array(); foreach ((array)($j['items'] ?? array()) as $it) if (is_array($it) && trim((string)($it['hazard'] ?? '')) !== '') $items[] = array('hazard' => mb_substr(trim((string)$it['hazard']), 0, 300), 'measure' => mb_substr(trim((string)($it['measure'] ?? '')), 0, 300));
    return array('items' => array_slice($items, 0, 8), 'goal' => mb_substr(trim((string)($j['goal'] ?? '')), 0, 120));
}
function kz_photo_save(string $t, int $id, ?array $f): string
{
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if ($f['error'] !== UPLOAD_ERR_OK) return '写真を受け取れませんでした（大きすぎるかもしれません）。';
    if ($f['size'] > KZ_MAX_MB * 1048576) return '写真は ' . KZ_MAX_MB . 'MB までです。';
    $info = @getimagesize($f['tmp_name']); $ext = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp')[$info[2] ?? 0] ?? '';
    if ($ext === '') return '写真は JPEG・PNG・WebP にしてください。';
    $dir = kz_dir() . '/photos'; if (!is_dir($dir)) mkdir($dir, 0700, true);
    foreach (glob($dir . '/' . $t . '_' . $id . '.*') ?: array() as $old) @unlink($old);
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $t . '_' . $id . '.' . $ext) && !copy($f['tmp_name'], $dir . '/' . $t . '_' . $id . '.' . $ext)) return '写真を保存できませんでした。';
    kz_update($t, $id, array('photo' => $t . '_' . $id . '.' . $ext));
    return '';
}
function kz_page_photo(string $t, int $id): void
{
    if (!in_array($t, array('ky', 'hiyari'), true)) { kz_404(); return; }
    $r = kz_get($t, $id); $f = $r && $r['photo'] ? kz_dir() . '/photos/' . basename((string)$r['photo']) : '';
    if (!$f || !is_file($f)) { http_response_code(404); return; }
    header('Content-Type: ' . (array('jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp')[pathinfo($f, PATHINFO_EXTENSION)] ?? 'application/octet-stream')); header('Cache-Control: private, max-age=300'); header('X-Content-Type-Options: nosniff');
    readfile($f);
}
function kz_page_ky_edit(int $id): void
{
    $k = kz_get('ky', $id); if ($id && !$k) { kz_404(); return; }
    $sid = $k ? (int)$k['site_id'] : (int)($_GET['site'] ?? $_POST['site_id'] ?? 0); if (!$sid && ($ss = kz_sites(true))) $sid = (int)$ss[0]['id'];
    $s = kz_site($sid); if (!$s) { kz_404('先に現場を足してください'); return; }
    $err = ''; $msg = ''; $v = $k ?: array('held_on' => kz_today()); $hz = $k ? (json_decode((string)$k['hazards'], true) ?: array()) : array(); $ai = $k ? (int)$k['ai_used'] : 0;
    if (kz_post()) {
        [$v, $err] = kz_read(kz_spec('ky'), $_POST); $hz = array();
        foreach ((array)($_POST['hz'] ?? array()) as $i => $hh) { $hh = trim((string)$hh); $mm = trim((string)($_POST['ms'][$i] ?? '')); if ($hh !== '' || $mm !== '') $hz[] = array('hazard' => mb_substr($hh, 0, 300), 'measure' => mb_substr($mm, 0, 300)); }
        $ai = (int)($_POST['ai_used'] ?? 0);
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度やってください。';
        elseif (($_POST['act'] ?? '') === 'ai') {
            $err = '';
            if (trim((string)($_POST['work'] ?? '')) === '') $err = '先に「今日の作業」を入れてください。';
            else { try { $d = kz_ai_ky((string)$_POST['work'], (string)($_POST['place'] ?? '')); $hz = array_merge(array_values(array_filter($hz, fn($x) => $x['hazard'] !== '')), $d['items']); if ($d['goal'] !== '' && ($v['goal'] ?? '') === '') $v['goal'] = $d['goal']; $ai = 1; $msg = 'AI の下書きを ' . count($d['items']) . ' 件入れました。現場に合わせて直してから保存してください（まだ保存していません）。'; } catch (Throwable $e) { $err = $e->getMessage(); } }
        } elseif (!empty($_POST['delete']) && $k) { kz_exec('DELETE FROM ky WHERE id = ?', array($id)); kz_go(kz_u('ky')); return; }
        elseif (!$err) {
            if ($v['contract_id'] && (int)(kz_get('contracts', (int)$v['contract_id'])['site_id'] ?? 0) !== $sid) $v['contract_id'] = null;
            $row = $v + array('hazards' => json_encode($hz, JSON_UNESCAPED_UNICODE), 'ai_used' => $ai);
            if ($k) kz_update('ky', $id, $row); else $id = kz_insert('ky', $row + array('site_id' => $sid));
            $perr = kz_photo_save('ky', $id, $_FILES['photo'] ?? null);
            kz_go($perr === '' ? kz_u('ky', array('site' => $sid)) : kz_u('ky_edit', array('id' => $id, 'perr' => $perr))); return;
        }
    }
    if (isset($_GET['perr'])) $err = (string)$_GET['perr'];
    kz_head('KY活動の記録｜' . KZ_NAME); kz_top('ky');
    echo '<div class="card"><h1>KY活動の記録</h1><p class="mut">現場：' . h($s['name']) . '</p>' . kz_msgs($msg, $err) . '<form method="post" enctype="multipart/form-data">' . kz_csrf() . '<input type="hidden" name="site_id" value="' . $sid . '"><input type="hidden" name="ai_used" value="' . $ai . '">' . kz_fields(kz_spec('ky'), $v, array('site' => $sid));
    echo '<h3>危険と対策</h3><div class="scroll-x"><table class="inp"><tr><th>どんな危険があるか</th><th>対策（私たちはこうする）</th></tr>';
    foreach (array_merge($hz, array_fill(0, max(2, 4 - count($hz)), array('hazard' => '', 'measure' => ''))) as $x) echo '<tr><td><input type="text" name="hz[]" value="' . h($x['hazard']) . '"></td><td><input type="text" name="ms[]" value="' . h($x['measure']) . '"></td></tr>';
    echo '</table></div>';
    if (KZ_AI_URL !== '') echo '<p style="margin-top:8px"><button class="btn ghost sm" name="act" value="ai" formnovalidate>AI に危険と対策の下書きを頼む</button> <span class="mut">今日の作業と場所から下書きを作ります。現場を見ているのは人なので、必ず直してから保存してください。</span></p>';
    if ($ai) echo '<p class="mut">この記録には AI の下書きを使っています。</p>';
    echo '<label class="f">写真（任意・JPEG／PNG／WebP・' . KZ_MAX_MB . 'MB まで）</label><input type="file" name="photo" accept="image/jpeg,image/png,image/webp">' . ($k && $k['photo'] ? '<p style="margin-top:6px"><img src="' . h(kz_u('photo', array('t' => 'ky', 'id' => $id))) . '" alt="KY の写真" style="max-height:200px;border-radius:8px"></p>' : '');
    echo '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn" name="act" value="save">保存</button><a class="btn gray" href="' . h(kz_u('ky', array('site' => $sid))) . '">戻る</a>' . ($k ? '<a class="btn gray" target="_blank" href="' . h(kz_u('print', array('f' => 'ky', 'id' => $id))) . '">印刷</a><span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kz_foot();
}
function kz_page_hiyari(): void
{
    $sid = (int)($_GET['site'] ?? 0);
    $rows = kz_all('SELECT k.*, s.name sname, m.name cname FROM hiyari k JOIN sites s ON s.id = k.site_id LEFT JOIN contracts c ON c.id = k.contract_id LEFT JOIN companies m ON m.id = c.company_id' . ($sid ? ' WHERE k.site_id = ?' : '') . ' ORDER BY k.happened_on DESC, k.id DESC LIMIT 300', $sid ? array($sid) : array());
    $kinds = array_count_values(array_filter(array_column($rows, 'kind')));
    kz_head('ヒヤリハット｜' . KZ_NAME); kz_top('hiyari');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">ヒヤリハットの記録</h1><span style="flex:1"></span>' . kz_site_filter('hiyari', $sid) . '<a class="btn sm" href="' . h(kz_u('hiyari_edit', $sid ? array('site' => $sid) : array())) . '">＋ 記録する</a><a class="btn gray sm" href="' . h(kz_u('csv', array('t' => 'hiyari'))) . '">CSV</a></div>';
    if ($kinds) { arsort($kinds); echo '<p class="mut" style="margin-top:6px">型ごとの数：'; foreach ($kinds as $kk => $n) echo h($kk) . ' ' . $n . '件　'; echo '</p>'; }
    echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>日付</th><th>何が起きたか</th><th>型</th><th>現場・会社</th><th>対策</th><th></th></tr>';
    foreach ($rows as $k) echo '<tr><td>' . h($k['happened_on']) . '<br><span class="mut">' . h($k['hour']) . '</span></td><td><a href="' . h(kz_u('hiyari_edit', array('id' => $k['id']))) . '">' . h(mb_strimwidth((string)$k['what'], 0, 90, '…')) . '</a></td><td>' . h($k['kind']) . '</td><td>' . h($k['sname']) . '<br><span class="mut">' . h($k['cname'] ?: '元請・全体') . '</span></td><td>' . h(mb_strimwidth((string)$k['measure'], 0, 60, '…')) . '</td><td><a class="btn gray sm" target="_blank" href="' . h(kz_u('print', array('f' => 'hiyari', 'id' => $k['id']))) . '">印刷</a></td></tr>';
    echo '</table></div></div>';
    kz_foot();
}
function kz_page_hiyari_edit(int $id): void
{
    $k = kz_get('hiyari', $id); if ($id && !$k) { kz_404(); return; }
    $sid = $k ? (int)$k['site_id'] : (int)($_GET['site'] ?? $_POST['site_id'] ?? 0); if (!$sid && ($ss = kz_sites(true))) $sid = (int)$ss[0]['id'];
    $s = kz_site($sid); if (!$s) { kz_404('先に現場を足してください'); return; }
    $err = isset($_GET['perr']) ? (string)$_GET['perr'] : ''; $v = $k ?: array('happened_on' => kz_today());
    if (kz_post()) {
        [$v, $err] = kz_read(kz_spec('hiyari'), $_POST);
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $k) { kz_exec('DELETE FROM hiyari WHERE id = ?', array($id)); kz_go(kz_u('hiyari')); return; }
        if (!$err) {
            if ($v['contract_id'] && (int)(kz_get('contracts', (int)$v['contract_id'])['site_id'] ?? 0) !== $sid) $v['contract_id'] = null;
            if ($k) kz_update('hiyari', $id, $v); else $id = kz_insert('hiyari', $v + array('site_id' => $sid));
            $perr = kz_photo_save('hiyari', $id, $_FILES['photo'] ?? null);
            kz_go($perr === '' ? kz_u('hiyari', array('site' => $sid)) : kz_u('hiyari_edit', array('id' => $id, 'perr' => $perr))); return;
        }
    }
    kz_head('ヒヤリハットの記録｜' . KZ_NAME); kz_top('hiyari');
    echo '<div class="card"><h1>ヒヤリハットの記録</h1><p class="mut">現場：' . h($s['name']) . '。だれのせいかを決めるためではなく、同じことを起こさないための記録です。</p>' . kz_msgs('', $err) . '<form method="post" enctype="multipart/form-data">' . kz_csrf() . '<input type="hidden" name="site_id" value="' . $sid . '">' . kz_fields(kz_spec('hiyari'), $v, array('site' => $sid))
       . '<label class="f">写真（任意）</label><input type="file" name="photo" accept="image/jpeg,image/png,image/webp">' . ($k && $k['photo'] ? '<p style="margin-top:6px"><img src="' . h(kz_u('photo', array('t' => 'hiyari', 'id' => $id))) . '" alt="ヒヤリハットの写真" style="max-height:200px;border-radius:8px"></p>' : '')
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kz_u('hiyari', array('site' => $sid))) . '">戻る</a>' . ($k ? '<a class="btn gray" target="_blank" href="' . h(kz_u('print', array('f' => 'hiyari', 'id' => $id))) . '">印刷</a><span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kz_foot();
}

/* ----- 新規入場者教育 ----- */
function kz_page_edu(): void
{
    $sid = (int)($_GET['site'] ?? $_POST['site'] ?? 0); if (!$sid && ($ss = kz_sites(true))) $sid = (int)$ss[0]['id'];
    $s = kz_site($sid); $msg = ''; $err = '';
    if ($s && kz_post()) {
        $ids = array_map('intval', (array)($_POST['crew'] ?? array())); $on = kz_date((string)($_POST['edu_on'] ?? ''));
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度やってください。';
        elseif (!$ids) $err = '教育した人に印を付けてください。';
        elseif ($on === '') $err = '教育の日を 2026-04-01 のように入れてください。';
        else {
            $n = 0; foreach ($ids as $cid) { $r = kz_one('SELECT r.id FROM crew r JOIN contracts c ON c.id = r.contract_id WHERE r.id = ? AND c.site_id = ?', array($cid, $sid)); if ($r) { kz_update('crew', $cid, array('edu_on' => $on, 'edu_by' => mb_substr(trim((string)($_POST['edu_by'] ?? '')), 0, 100), 'edu_content' => mb_substr(trim((string)($_POST['edu_content'] ?? '')), 0, 300))); $n++; } }
            $msg = $n . ' 人に教育の記録を入れました。';
        }
    }
    kz_head('新規入場者教育｜' . KZ_NAME); kz_top('edu');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">新規入場者教育</h1><span style="flex:1"></span>' . kz_site_filter('edu', $sid) . '</div>' . kz_msgs($msg, $err);
    if (!$s) { echo '<p class="mut">先に現場を足してください。</p></div>'; kz_foot(); return; }
    $rows = kz_all('SELECT r.*, w.name wname, w.job, m.name cname FROM crew r JOIN workers w ON w.id = r.worker_id JOIN contracts c ON c.id = r.contract_id JOIN companies m ON m.id = c.company_id WHERE c.site_id = ? ORDER BY (r.edu_on <> \'\'), r.entered_on, m.name, w.name', array($sid));
    $dates = kz_all("SELECT r.edu_on, COUNT(*) n FROM crew r JOIN contracts c ON c.id = r.contract_id WHERE c.site_id = ? AND r.edu_on <> '' GROUP BY r.edu_on ORDER BY r.edu_on DESC", array($sid));
    echo '<p class="mut">現場に入る人に、現場の決まり・危険な場所・避難の経路などを教えた記録です。印を付けた人に、同じ日・同じ内容の記録をまとめて入れます。</p><form method="post">' . kz_csrf() . '<input type="hidden" name="site" value="' . $sid . '">'
       . '<div class="scroll-x"><table><tr><th></th><th>氏名</th><th>会社</th><th>職種</th><th>入場日</th><th>教育の日・教育した人</th></tr>';
    foreach ($rows as $r) echo '<tr><td><input type="checkbox" name="crew[]" value="' . (int)$r['id'] . '"' . ($r['edu_on'] === '' ? ' checked' : '') . '></td><td><b>' . h($r['wname']) . '</b></td><td>' . h($r['cname']) . '</td><td>' . h($r['job']) . '</td><td>' . h($r['entered_on']) . '</td><td>' . ($r['edu_on'] ? h($r['edu_on']) . '<br><span class="mut">' . h($r['edu_by']) . '</span>' : '<span class="warn">記録なし</span>') . '</td></tr>';
    echo '</table></div><div class="fg"><div class="w3"><label class="f">教育の日</label><input type="text" name="edu_on" value="' . h(kz_today()) . '"></div><div class="w3"><label class="f">教育した人</label><input type="text" name="edu_by" value="' . h($s['safety_sub'] ?: $s['agent']) . '"></div><div class="w3"><label class="f">内容</label><input type="text" name="edu_content" value="現場の決まり・危険な場所・避難の経路・緊急の連絡先・作業の手順"></div></div>'
       . '<p style="margin-top:10px"><button class="btn">印を付けた人に教育の記録を入れる</button></p></form></div>';
    echo '<div class="card"><h2>新規入場時等教育実施報告書を印刷する</h2>';
    if ($dates) { echo '<p>'; foreach ($dates as $d) echo '<a class="btn gray sm" target="_blank" href="' . h(kz_u('print', array('f' => 'kyoiku', 'site' => $sid, 'date' => $d['edu_on']))) . '">' . h($d['edu_on']) . '（' . (int)$d['n'] . '人）</a> '; echo '</p>'; }
    else echo '<p class="mut">教育の記録がまだありません。</p>';
    echo '</div>';
    kz_foot();
}

/* ----- 期限と点検 ----- */
function kz_page_due(): void
{
    $perm = kz_due_permits(); $hl = kz_due_health(); $ql = kz_due_quals(); [$ico, $iwk] = kz_due_insurance(); $docs = kz_due_docs(); $edu = kz_due_edu(); $veh = kz_due_vehicles();
    kz_head('期限と点検｜' . KZ_NAME); kz_top('due');
    $csv = fn(string $t) => '<a class="btn gray sm noprint" href="' . h(kz_u('csv', array('t' => $t))) . '">CSV</a>';
    $hd = fn(string $id, string $t, int $n, string $c) => '<div class="card" id="' . $id . '"><div class="bar"><h2 style="margin:0">' . h($t) . '（' . $n . '）</h2><span style="flex:1"></span>' . $c . '</div>';
    echo '<div class="card"><div class="bar"><h1 style="margin:0">期限と点検</h1><span style="flex:1"></span><button class="btn gray sm noprint" onclick="print()">印刷</button><a class="btn gray sm noprint" href="' . h(kz_u('csv', array('t' => 'due'))) . '">まとめて CSV</a></div><p class="mut" style="margin-top:6px">' . h(KZ_ORG_NAME) . '・' . h(kz_today()) . ' 現在。「近い」は ' . kz_soon_days() . '日以内（建設業許可は ' . kz_permit_soon_days() . '日以内）、健康診断は ' . kz_health_days() . '日で「1年たった」とみます（設定）。完了した現場は数えません。目安です。</p></div>';
    echo $hd('docs', '下請の書類で受け付けていないもの', count($docs), $csv('due_docs'));
    if ($docs) { echo '<div class="scroll-x"><table><tr><th>状態</th><th>会社</th><th>現場</th><th>差し戻しの理由</th></tr>'; foreach ($docs as $c) echo '<tr><td>' . kz_status_tag($c['doc_status']) . '</td><td><a href="' . h(kz_u('contract', array('id' => $c['id']))) . '">' . h($c['cname']) . '</a></td><td>' . h($c['sname']) . '</td><td>' . h($c['doc_status'] === 'modoshi' ? $c['return_note'] : '') . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('permit', '建設業許可の満了が近い・過ぎた・日付が無い会社', count($perm), $csv('due_permit'));
    if ($perm) { echo '<div class="scroll-x"><table><tr><th>満了日</th><th>会社</th><th>許可番号</th></tr>'; foreach ($perm as $x) echo '<tr><td>' . kz_lv($x['lv'], $x['exp']) . '</td><td><a href="' . h(kz_u('company_edit', array('id' => $x['c']['id']))) . '">' . h($x['c']['name']) . '</a></td><td>' . h($x['c']['permit_no']) . '</td></tr>'; echo '</table></div><p class="mut">更新の申請は満了の30日前まで（建設業法施行規則第5条）。期限の管理は <a href="https://kurage.exbridge.jp/kkensetsu.php/" target="_blank" rel="noopener">Kurage 建設業許可 期限管理</a> でもできます。</p>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('health', '健康診断から1年たつ・たった・日付が無い人', count($hl), $csv('due_health'));
    if ($hl) { echo '<div class="scroll-x"><table><tr><th>次の目安</th><th>氏名</th><th>会社</th><th>受けた日</th></tr>'; foreach ($hl as $x) echo '<tr><td>' . kz_lv($x['lv'], $x['next']) . '</td><td><a href="' . h(kz_u('worker_edit', array('id' => $x['w']['id']))) . '">' . h($x['w']['name']) . '</a></td><td>' . h($x['w']['cname']) . '</td><td>' . h($x['w']['health_on']) . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('qual', '期限が近い・過ぎた資格・免許', count($ql), $csv('due_qual'));
    if ($ql) { echo '<div class="scroll-x"><table><tr><th>期限</th><th>資格</th><th>氏名</th><th>会社</th></tr>'; foreach ($ql as $q) echo '<tr><td>' . kz_lv($q['lv'], (string)$q['expires_on']) . '</td><td>' . h($q['kind'] . '：' . $q['name']) . '</td><td><a href="' . h(kz_u('worker_edit', array('id' => $q['wid']))) . '">' . h($q['wname']) . '</a></td><td>' . h($q['cname']) . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('ins', '社会保険が未加入・未確認', count($ico) + count($iwk), $csv('due_ins'));
    if ($ico || $iwk) {
        echo '<div class="scroll-x"><table><tr><th>会社・人</th><th>未加入・未確認</th></tr>';
        foreach ($ico as $x) echo '<tr><td><a href="' . h(kz_u('company_edit', array('id' => $x['c']['id']))) . '"><b>' . h($x['c']['name']) . '</b></a>（会社）</td><td>' . h(implode('・', $x['ng'])) . '</td></tr>';
        foreach ($iwk as $x) echo '<tr><td><a href="' . h(kz_u('worker_edit', array('id' => $x['w']['id']))) . '">' . h($x['w']['name']) . '</a>（' . h($x['w']['cname']) . '）</td><td>' . h(implode('・', $x['ng'])) . '</td></tr>';
        echo '</table></div><p class="mut">適用除外かどうかは、事業所の形や本人の働き方で決まります。台帳は書いてあるとおりに出すだけで、加入が要るかの判断はしません。</p>';
    } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('edu', '新規入場者教育の記録が無い人', count($edu), $csv('due_edu'));
    if ($edu) { echo '<div class="scroll-x"><table><tr><th>入場日</th><th>氏名</th><th>会社</th><th>現場</th></tr>'; foreach ($edu as $r) echo '<tr><td>' . h($r['entered_on']) . '</td><td>' . h($r['wname']) . '</td><td><a href="' . h(kz_u('contract', array('id' => $r['cid']))) . '">' . h($r['cname']) . '</a></td><td><a href="' . h(kz_u('edu', array('site' => $r['sid']))) . '">' . h($r['sname']) . '</a></td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('veh', '車両の保険・車検の期限が近い・過ぎた', count($veh), $csv('due_veh'));
    if ($veh) { echo '<div class="scroll-x"><table><tr><th>期限</th><th>中身</th><th>車両</th><th>会社・現場</th></tr>'; foreach ($veh as $x) echo '<tr><td>' . kz_lv($x['lv'], (string)$x['date']) . '</td><td>' . h($x['what']) . '</td><td><a href="' . h(kz_u('row_edit', array('t' => 'vehicle', 'id' => $x['v']['id']))) . '">' . h($x['v']['plate']) . '</a> ' . h($x['v']['car']) . '</td><td>' . h($x['v']['cname']) . '<br><span class="mut">' . h($x['v']['sname']) . '</span></td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>';
    kz_foot();
}

/* ----- CSV ----- */
/** 作業員名簿の CSV の列（取り込みと書き出しで同じ）。 */
function kz_worker_csv_cols(): array
{
    return array('氏名' => 'name', 'フリガナ' => 'kana', '生年月日' => 'birth', '血液型' => 'blood', 'Rh' => 'rh', '職種' => 'job', '雇入年月日' => 'hired_on', '経験年数' => 'exp_years', '現住所' => 'address', '電話' => 'phone', '家族の連絡先' => 'emergency',
        '健康診断日' => 'health_on', '特殊健康診断日' => 'special_on', '特殊健康診断の種類' => 'special_kind', '健康保険' => 'ins_health', '年金保険' => 'ins_pension', '雇用保険' => 'ins_employ', '雇用保険番号下4桁' => 'employ_no4', '建退共' => 'taikyo', '中退共' => 'chutaikyo',
        'CCUS技能者ID' => 'ccus_id', '職長' => 'foreman', '安全衛生責任者' => 'safety_resp', '外国人の在留資格' => 'foreigner', '資格' => '_quals', '入場日' => '_entered', '新規入場者教育日' => '_edu');
}
function kz_csv_out(string $name): mixed
{
    header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv'));
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o;
}
function kz_page_csv(): void
{
    $t = (string)($_GET['t'] ?? '');
    if ($t === 'meibo') {
        $c = kz_contract((int)($_GET['contract'] ?? 0)); if (!$c || !kz_can_contract((int)$c['id'])) { kz_404(); return; }
        $o = kz_csv_out('作業員名簿_' . $c['cname']); $cols = kz_worker_csv_cols(); fputcsv($o, array_keys($cols));
        foreach (kz_crew((int)$c['id']) as $w) {
            $row = array(); foreach ($cols as $k) $row[] = match ($k) { '_quals' => implode(';', array_map(fn($q) => $q['kind'] . ':' . $q['name'] . ($q['expires_on'] ? ':' . $q['expires_on'] : ''), kz_quals((int)$w['id']))), '_entered' => $w['entered_on'], '_edu' => $w['edu_on'], 'foreman', 'safety_resp' => (int)$w[$k] ? '1' : '', default => (string)$w[$k] };
            fputcsv($o, $row);
        }
        fclose($o); return;
    }
    if (kz_portal()) { kz_404(); return; }
    $map = array('companies' => '会社', 'ky' => 'KY活動', 'hiyari' => 'ヒヤリハット', 'due' => '期限と点検', 'due_docs' => '書類の未提出', 'due_permit' => '建設業許可の期限', 'due_health' => '健康診断', 'due_qual' => '資格の期限', 'due_ins' => '社会保険', 'due_edu' => '新規入場者教育', 'due_veh' => '車両の期限');
    if (!isset($map[$t])) { kz_404(); return; }
    $o = kz_csv_out($map[$t]);
    if ($t === 'companies') {
        $sp = kz_spec('company'); fputcsv($o, array_merge(array('ID', '元請'), array_column($sp, 'l'), array('満了日（数えたもの）')));
        foreach (kz_all('SELECT * FROM companies ORDER BY is_prime DESC, name') as $c) fputcsv($o, array_merge(array($c['id'], (int)$c['is_prime'] ? '元請' : ''), array_map(fn($f) => (string)$c[$f['k']], $sp), array(kz_company_expiry($c))));
    } elseif ($t === 'ky') {
        fputcsv($o, array('日付', '現場', '会社', '作業', '場所', '天候', 'リーダー', '参加した人', '危険／対策', '行動目標', 'AIの下書き'));
        foreach (kz_all('SELECT k.*, s.name sname, m.name cname FROM ky k JOIN sites s ON s.id = k.site_id LEFT JOIN contracts c ON c.id = k.contract_id LEFT JOIN companies m ON m.id = c.company_id ORDER BY k.held_on DESC') as $k)
            fputcsv($o, array($k['held_on'], $k['sname'], $k['cname'], $k['work'], $k['place'], $k['weather'], $k['leader'], $k['members'], implode("\n", array_map(fn($x) => $x['hazard'] . '／' . $x['measure'], json_decode((string)$k['hazards'], true) ?: array())), $k['goal'], (int)$k['ai_used'] ? '使った' : ''));
    } elseif ($t === 'hiyari') {
        fputcsv($o, array('日付', '時刻', '現場', '会社', '場所', '体験した人', '型', 'していた作業', '何が起きたか', '原因', '対策', '報告した人'));
        foreach (kz_all('SELECT k.*, s.name sname, m.name cname FROM hiyari k JOIN sites s ON s.id = k.site_id LEFT JOIN contracts c ON c.id = k.contract_id LEFT JOIN companies m ON m.id = c.company_id ORDER BY k.happened_on DESC') as $k)
            fputcsv($o, array($k['happened_on'], $k['hour'], $k['sname'], $k['cname'], $k['place'], $k['person'], $k['kind'], $k['work'], $k['what'], $k['cause'], $k['measure'], $k['reported_by']));
    } else {
        fputcsv($o, array('区分', '状態・期限', '残りの日数', '会社', '人・車両', '中身', '現場'));
        $all = $t === 'due'; $dl = fn(string $d) => $d !== '' ? (string)kz_days(kz_today(), $d) : '';
        if ($all || $t === 'due_docs') foreach (kz_due_docs() as $c) fputcsv($o, array('書類', kz_doc_status()[$c['doc_status']], '', $c['cname'], '', $c['doc_status'] === 'modoshi' ? '差し戻しの理由：' . $c['return_note'] : '', $c['sname']));
        if ($all || $t === 'due_permit') foreach (kz_due_permits() as $x) fputcsv($o, array('建設業許可', $x['exp'] ?: '日付が無い', $dl($x['exp']), $x['c']['name'], '', $x['c']['permit_no'], ''));
        if ($all || $t === 'due_health') foreach (kz_due_health() as $x) fputcsv($o, array('健康診断', $x['next'] ?: '日付が無い', $dl($x['next']), $x['w']['cname'], $x['w']['name'], '受けた日 ' . $x['w']['health_on'], ''));
        if ($all || $t === 'due_qual') foreach (kz_due_quals() as $q) fputcsv($o, array('資格', $q['expires_on'], $dl((string)$q['expires_on']), $q['cname'], $q['wname'], $q['kind'] . '：' . $q['name'], ''));
        if ($all || $t === 'due_ins') { [$ico, $iwk] = kz_due_insurance(); foreach ($ico as $x) fputcsv($o, array('社会保険', '', '', $x['c']['name'], '', implode('・', $x['ng']), '')); foreach ($iwk as $x) fputcsv($o, array('社会保険', '', '', $x['w']['cname'], $x['w']['name'], implode('・', $x['ng']), '')); }
        if ($all || $t === 'due_edu') foreach (kz_due_edu() as $r) fputcsv($o, array('新規入場者教育', '記録なし', '', $r['cname'], $r['wname'], '入場日 ' . $r['entered_on'], $r['sname']));
        if ($all || $t === 'due_veh') foreach (kz_due_vehicles() as $x) fputcsv($o, array('車両', $x['date'], $dl((string)$x['date']), $x['v']['cname'], $x['v']['plate'], $x['what'], $x['v']['sname']));
    }
    fclose($o);
}
/** CSV の行（引用符の中の改行も1つの欄として読む）。 */
function kz_csv_rows(string $text): array
{
    if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'SJIS-win');
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $f = fopen('php://memory', 'r+'); fwrite($f, $text); rewind($f); $rows = array();
    while (($r = fgetcsv($f)) !== false) { if ($r === array(null) || implode('', array_map('trim', array_map('strval', $r))) === '') continue; $rows[] = array_map(fn($x) => trim((string)$x), $r); }
    fclose($f); return $rows;
}
/** 作業員名簿の CSV を読む（1行目は見出し。知らない見出しは飛ばす）。戻り値は [作業員の配列, 注意]。 */
function kz_parse_worker_csv(string $text): array
{
    $rows = kz_csv_rows($text); if (!$rows) return array(array(), array('CSV に行がありません。'));
    $cols = kz_worker_csv_cols(); $head = array_map(fn($x) => trim(str_replace(array('（', '）'), array('(', ')'), $x)), array_shift($rows)); $idx = array();
    foreach ($head as $i => $hname) if (isset($cols[$hname])) $idx[$i] = $cols[$hname];
    if (!in_array('name', $idx, true)) return array(array(), array('1行目に「氏名」の見出しがありません。'));
    $spec = array(); foreach (kz_spec('worker') as $f) $spec[$f['k']] = $f;
    $out = array(); $notes = array();
    foreach ($rows as $n => $r) {
        $w = array('_quals' => array());
        foreach ($idx as $i => $k) {
            $val = (string)($r[$i] ?? '');
            if ($k === '_quals') { foreach (preg_split('/[;；]/u', $val) as $q) { $p = array_map('trim', explode(':', str_replace('：', ':', $q))); if (($p[0] ?? '') === '') continue; if (count($p) === 1) array_unshift($p, 'その他'); $w['_quals'][] = array('kind' => isset(kz_qual_kinds()[$p[0]]) ? $p[0] : 'その他', 'name' => mb_substr($p[1] ?? '', 0, 120), 'expires_on' => kz_date($p[2] ?? '')); } continue; }
            if ($k === '_entered' || $k === '_edu') { $w[$k] = kz_date($val); continue; }
            $t = $spec[$k]['t'] ?? 'text';
            if ($t === 'date') { $d = kz_date($val); if ($val !== '' && $d === '') $notes[] = ($n + 2) . '行目：' . $spec[$k]['l'] . '「' . $val . '」を日付として読めませんでした（空にしました）'; $val = $d; }
            elseif ($t === 'check') $val = in_array($val, array('1', '○', '〇', 'はい', '有', 'true'), true) ? 1 : 0;
            elseif ($t === 'num') $val = kz_num($val);
            elseif ($t === 'select') { if (!array_key_exists($val, $spec[$k]['o'])) { $hit = array_search($val, $spec[$k]['o'], true); if ($hit === false && $val !== '') $notes[] = ($n + 2) . '行目：' . $spec[$k]['l'] . '「' . $val . '」は選ぶ欄にないので空にしました'; $val = $hit === false ? '' : $hit; } }
            if ($k === 'ccus_id') { $val = preg_replace('/[\s-]/', '', mb_convert_kana($val, 'n', 'UTF-8')); if (!kz_ccus_ok($val)) { $notes[] = ($n + 2) . '行目：CCUS 技能者ID「' . $val . '」が14桁でないので空にしました'; $val = ''; } }
            $w[$k] = is_string($val) ? mb_substr($val, 0, 300) : $val;
        }
        if (($w['name'] ?? '') === '') { $notes[] = ($n + 2) . '行目：氏名が無いので飛ばしました'; continue; }
        $out[] = $w;
    }
    return array($out, $notes);
}
/** 作業員を下請の名簿に取り込む（同じ会社の同じ氏名・生年月日は上書き）。戻り値は [足した, 直した]。 */
function kz_import_workers(int $contract_id, array $ws): array
{
    $c = kz_get('contracts', $contract_id); $added = 0; $upd = 0; $db = kz_db(); $db->beginTransaction();
    foreach ($ws as $w) {
        $quals = $w['_quals'] ?? array(); $ent = $w['_entered'] ?? ''; $edu = $w['_edu'] ?? ''; unset($w['_quals'], $w['_entered'], $w['_edu']);
        $old = kz_one('SELECT id FROM workers WHERE company_id = ? AND name = ? AND birth = ?', array((int)$c['company_id'], $w['name'], $w['birth'] ?? ''));
        if ($old) { $id = (int)$old['id']; kz_update('workers', $id, $w); $upd++; } else { $id = kz_insert('workers', $w + array('company_id' => (int)$c['company_id'])); $added++; }
        if ($quals) { kz_exec('DELETE FROM worker_quals WHERE worker_id = ?', array($id)); foreach ($quals as $i => $q) kz_exec('INSERT INTO worker_quals (worker_id, kind, name, expires_on, sort) VALUES (?,?,?,?,?)', array($id, $q['kind'], $q['name'], $q['expires_on'], $i)); }
        $cr = kz_one('SELECT id FROM crew WHERE contract_id = ? AND worker_id = ?', array($contract_id, $id));
        if (!$cr) kz_insert('crew', array('contract_id' => $contract_id, 'worker_id' => $id, 'entered_on' => $ent, 'edu_on' => $edu, 'edu_by' => '', 'edu_content' => '', 'left_on' => ''));
        else { $u = array(); if ($ent !== '') $u['entered_on'] = $ent; if ($edu !== '') $u['edu_on'] = $edu; if ($u) kz_update('crew', (int)$cr['id'], $u); }
    }
    $db->commit();
    return array($added, $upd);
}
function kz_page_import(int $cid): void
{
    $c = kz_contract($cid); if (!$c || !kz_can_contract($cid)) { kz_404(); return; }
    $msg = ''; $err = ''; $notes = array();
    if (kz_post()) {
        $text = (string)($_POST['csv_text'] ?? ''); $f = $_FILES['csv'] ?? null;
        if ($f && $f['error'] === UPLOAD_ERR_OK) $text = (string)file_get_contents($f['tmp_name']);
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度やってください。';
        elseif (kz_portal() && !kz_portal_editable()) $err = '提出したあとは取り込めません。';
        else {
            [$ws, $notes] = kz_parse_worker_csv($text);
            if (!$ws) $err = $notes ? implode(' ', $notes) : '取り込める行がありませんでした。';
            else { [$a, $u] = kz_import_workers($cid, $ws); $msg = '作業員を ' . $a . ' 人足し、' . $u . ' 人を直しました（同じ氏名・生年月日の人は上書き）。'; }
        }
    }
    kz_head('作業員名簿の CSV を取り込む｜' . KZ_NAME); kz_top('workers');
    echo '<div class="card"><h1>作業員名簿の CSV を取り込む</h1><p class="mut">' . h($c['cname']) . '・' . h($c['sname']) . '</p>' . kz_msgs($msg, $err);
    if ($notes && $msg) echo '<div class="note">' . implode('<br>', array_map('h', $notes)) . '</div>';
    echo '<p>1行目は見出しです。使える見出し：' . h(implode('・', array_keys(kz_worker_csv_cols()))) . '。氏名だけあれば取り込めます。日付は 2026-04-01・2026/4/1・昭和60年4月1日 などで読めます。資格は「種類:名称:期限」を ; で区切ります（例：特別教育:フルハーネス型墜落制止用器具;免許:大型特殊自動車:2031-05-20）。Excel で保存した Shift_JIS の CSV も読めます。この画面の「CSV」で書き出したものは、そのまま取り込めます。</p>'
       . '<form method="post" enctype="multipart/form-data">' . kz_csrf() . '<label class="f">CSV ファイル</label><input type="file" name="csv" accept=".csv,text/csv"><label class="f">または貼る</label><textarea name="csv_text" placeholder="氏名,フリガナ,生年月日,血液型,職種,健康診断日"></textarea>'
       . '<p style="margin-top:10px;display:flex;gap:8px"><button class="btn">取り込む</button><a class="btn gray" href="' . h(kz_back($cid)) . '">戻る</a></p></form></div>';
    kz_foot();
}

/* ================= AI（MCP）の窓口：読むだけ ================= */
function kz_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE); };
    $tok = (string)KZ_API_TOKEN;
    if ($tok === '' || KZ_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（KZ_API_TOKEN が空）')); return; }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    $ff = kz_dir() . '/mcp_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($ff) ? (json_decode((string)file_get_contents($ff), true) ?: array()) : array();
    $mine = array_values(array_filter($fails[$ip] ?? array(), fn($t) => $t > $now - 600));
    if (count($mine) >= 10) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    $sent = (string)($_SERVER['HTTP_X_KANZEN_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals($tok, $sent)) { $mine[] = $now; $fails[$ip] = $mine; @file_put_contents($ff, json_encode($fails), LOCK_EX); usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = kz_mcp_cmd((string)($in['cmd'] ?? ''), is_array($in['args'] ?? null) ? $in['args'] : array());
    if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; }
    $out(200, array('ok' => true, 'result' => $res));
}
/** MCP の命令（試験から直接呼べるように分けてある）。個人の住所・電話・家族の連絡先は返さない。 */
function kz_mcp_cmd(string $cmd, array $a): array
{
    $note = '期限と点検は、入れた日付と決まった日数から出した目安。法令に合っているかの最終判断は人。CCUS とは連携していない（ID は記録だけ）。';
    $worker = fn(array $w) => array('id' => (int)$w['id'], 'name' => $w['name'], 'company' => $w['cname'] ?? null, 'job' => $w['job'], 'age' => kz_age((string)$w['birth']), 'blood' => trim($w['blood'] . ' ' . ($w['rh'] ? 'Rh' . $w['rh'] : '')) ?: null, 'health_check_on' => $w['health_on'] ?: null,
        'insurance' => array('health' => $w['ins_health'] ?: null, 'pension' => $w['ins_pension'] ?: null, 'employment' => $w['ins_employ'] ?: null), 'kentaikyo' => $w['taikyo'] ?: null, 'ccus_id' => $w['ccus_id'] ?: null,
        'qualifications' => array_map(fn($q) => array('kind' => $q['kind'], 'name' => $q['name'], 'expires_on' => $q['expires_on'] ?: null), kz_quals((int)$w['id'])));
    $company = fn(array $c) => array('id' => (int)$c['id'], 'name' => $c['name'], 'prime' => (bool)(int)$c['is_prime'], 'permit_no' => $c['permit_no'] ?: null, 'permit_kind' => $c['permit_kind'] ?: null, 'permit_trades' => $c['permit_trades'] ?: null, 'permit_expiry' => kz_company_expiry($c) ?: null,
        'insurance' => array('health' => $c['ins_health'] ?: null, 'pension' => $c['ins_pension'] ?: null, 'employment' => $c['ins_employ'] ?: null), 'kentaikyo' => $c['taikyo'] ?: null);
    if ($cmd === 'sites') return array('sites' => array_map(fn($s) => array('id' => (int)$s['id'], 'name' => $s['name'], 'place' => $s['place'], 'period' => $s['start_on'] . '〜' . $s['end_on'], 'status' => $s['status'], 'client' => $s['client_name'], 'subcontracts' => count(kz_tree((int)$s['id']))), kz_sites()));
    if ($cmd === 'site') {
        $s = kz_site((int)($a['id'] ?? 0)); if (!$s) return array('_error' => '現場が見つかりません', '_code' => 404);
        return array('id' => (int)$s['id'], 'name' => $s['name'], 'content' => $s['content'], 'place' => $s['place'], 'period' => $s['start_on'] . '〜' . $s['end_on'], 'status' => $s['status'], 'client' => $s['client_name'], 'chief' => trim($s['chief_kind'] . ' ' . $s['chief_name']), 'agent' => $s['agent'], 'public_work' => (bool)(int)$s['public_work'], 'taicho_guide' => kz_taicho_need($s)[1],
            'subcontracts' => array_map(fn($c) => array('contract_id' => (int)$c['id'], 'tier' => $c['tier'], 'company' => $c['cname'], 'parent_contract_id' => $c['parent_id'] ? (int)$c['parent_id'] : null, 'work' => $c['work_content'], 'period' => $c['start_on'] . '〜' . $c['end_on'], 'chief_engineer' => $c['chief_name'] ?: null, 'doc_status' => kz_doc_status()[$c['doc_status']], 'workers' => count(kz_crew((int)$c['id']))), kz_tree((int)$s['id'])), 'note' => $note);
    }
    if ($cmd === 'companies') { $q = '%' . trim((string)($a['q'] ?? '')) . '%'; return array('companies' => array_map($company, kz_all('SELECT * FROM companies WHERE name LIKE ? OR permit_no LIKE ? ORDER BY is_prime DESC, name LIMIT 300', array($q, $q)))); }
    if ($cmd === 'workers') {
        $sql = 'SELECT DISTINCT w.*, m.name cname FROM workers w JOIN companies m ON m.id = w.company_id LEFT JOIN crew r ON r.worker_id = w.id LEFT JOIN contracts c ON c.id = r.contract_id WHERE 1'; $p = array();
        if (!empty($a['site_id'])) { $sql .= ' AND c.site_id = ?'; $p[] = (int)$a['site_id']; }
        if (!empty($a['company_id'])) { $sql .= ' AND w.company_id = ?'; $p[] = (int)$a['company_id']; }
        if (trim((string)($a['q'] ?? '')) !== '') { $sql .= ' AND (w.name LIKE ? OR w.kana LIKE ? OR w.job LIKE ?)'; $q = '%' . trim((string)$a['q']) . '%'; array_push($p, $q, $q, $q); }
        return array('workers' => array_map($worker, kz_all($sql . ' ORDER BY m.name, w.name LIMIT 300', $p)), 'note' => '住所・電話・家族の連絡先は返さない');
    }
    if ($cmd === 'due') {
        [$ico, $iwk] = kz_due_insurance();
        return array('today' => kz_today(), 'soon_days' => kz_soon_days(), 'health_days' => kz_health_days(),
            'permits' => array_map(fn($x) => array('company' => $x['c']['name'], 'expiry' => $x['exp'] ?: null, 'state' => $x['lv'] === 'none' ? '日付が無い' : ($x['lv'] === 'over' ? '過ぎた' : '近い'), 'days_left' => $x['exp'] ? kz_days(kz_today(), $x['exp']) : null), kz_due_permits()),
            'health_checks' => array_map(fn($x) => array('worker' => $x['w']['name'], 'company' => $x['w']['cname'], 'last' => $x['w']['health_on'] ?: null, 'next_guide' => $x['next'] ?: null, 'state' => $x['lv'] === 'none' ? '日付が無い' : ($x['lv'] === 'over' ? '1年を過ぎた' : 'もうすぐ1年')), kz_due_health()),
            'qualifications' => array_map(fn($q) => array('worker' => $q['wname'], 'company' => $q['cname'], 'qualification' => $q['kind'] . '：' . $q['name'], 'expires_on' => $q['expires_on'], 'days_left' => kz_days(kz_today(), (string)$q['expires_on'])), kz_due_quals()),
            'insurance_companies' => array_map(fn($x) => array('company' => $x['c']['name'], 'issues' => $x['ng']), $ico), 'insurance_workers' => array_map(fn($x) => array('worker' => $x['w']['name'], 'company' => $x['w']['cname'], 'issues' => $x['ng']), $iwk),
            'no_entry_education' => array_map(fn($r) => array('worker' => $r['wname'], 'company' => $r['cname'], 'site' => $r['sname'], 'entered_on' => $r['entered_on']), kz_due_edu()),
            'vehicles' => array_map(fn($x) => array('plate' => $x['v']['plate'], 'company' => $x['v']['cname'], 'what' => $x['what'], 'date' => $x['date']), kz_due_vehicles()), 'note' => $note);
    }
    if ($cmd === 'missing') return array('subcontracts' => array_map(fn($c) => array('contract_id' => (int)$c['id'], 'company' => $c['cname'], 'site' => $c['sname'], 'doc_status' => kz_doc_status()[$c['doc_status']], 'return_note' => $c['doc_status'] === 'modoshi' ? $c['return_note'] : null, 'submitted_at' => $c['submitted_at']), kz_due_docs()));
    if ($cmd === 'ky') return array('ky' => array_map(fn($k) => array('id' => (int)$k['id'], 'date' => $k['held_on'], 'site' => $k['sname'], 'work' => $k['work'], 'place' => $k['place'], 'hazards' => json_decode((string)$k['hazards'], true) ?: array(), 'goal' => $k['goal'], 'ai_draft_used' => (bool)(int)$k['ai_used']), kz_all('SELECT k.*, s.name sname FROM ky k JOIN sites s ON s.id = k.site_id ORDER BY k.held_on DESC LIMIT ' . max(1, min(200, (int)($a['limit'] ?? 50))))));
    if ($cmd === 'hiyari') return array('hiyari' => array_map(fn($k) => array('id' => (int)$k['id'], 'date' => $k['happened_on'], 'site' => $k['sname'], 'kind' => $k['kind'], 'work' => $k['work'], 'what' => $k['what'], 'cause' => $k['cause'], 'measure' => $k['measure']), kz_all('SELECT k.*, s.name sname FROM hiyari k JOIN sites s ON s.id = k.site_id ORDER BY k.happened_on DESC LIMIT ' . max(1, min(200, (int)($a['limit'] ?? 50))))));
    return array('_error' => '知らない cmd です: ' . $cmd, '_code' => 400);
}

/* ================= デモの見本 ================= */
function kz_demo_seed(PDO $db): void
{
    $f = KZ_HOME . '/demo_seed/seed.php';
    if (is_file($f)) { require $f; kz_demo_seed_run($db); }
}
