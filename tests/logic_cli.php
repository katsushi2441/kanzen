<?php
/**
 * 論理の試験（画面を開かずに関数を呼ぶ）。  php tests/logic_cli.php
 * データは outputs/test_logic/（毎回作り直す）。デモの見本を入れて、期限と点検・階層・CSV・MCP・下請の入力画面の権限・印刷を確かめる。
 */
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(function (int $no, string $msg, string $file, int $line) { if (str_starts_with($msg, 'Cannot modify header') || str_contains($msg, 'headers already sent')) return true; throw new ErrorException($msg . ' (' . basename($file) . ':' . $line . ')', 0, $no, $file, $line); });
$root = dirname(__DIR__);
$dir = $root . '/outputs/test_logic';
if (is_dir($dir)) exec('rm -rf ' . escapeshellarg($dir));
mkdir($dir, 0700, true);
define('KZ_DATA_DIR', $dir);
define('KZ_PASS', 'x');
define('KZ_ORG_NAME', '試験建設');
require $root . '/public/kanzen.php';

$n = 0; $bad = array();
function ok(string $what, $got, $want): void
{
    global $n, $bad; $n++;
    $g = $got === $want;
    echo ($g ? '  OK  ' : '  NG  ') . $what . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ($g ? '' : '（答え ' . json_encode($want, JSON_UNESCAPED_UNICODE) . '）') . "\n";
    if (!$g) $bad[] = $what;
}
$D = fn(string $rel) => date('Y-m-d', strtotime($rel));

echo "■ 小さな部品\n";
ok('日付 2026/4/1', kz_date('2026/4/1'), '2026-04-01');
ok('日付 令和8年4月1日', kz_date('令和8年4月1日'), '2026-04-01');
ok('日付 昭和60年4月1日', kz_date('昭和60年4月1日'), '1985-04-01');
ok('日付 平成元年1月8日', kz_date('平成元年1月8日'), '1989-01-08');
ok('日付 19850401', kz_date('19850401'), '1985-04-01');
ok('日付 全角 ２０２６年４月１日', kz_date('２０２６年４月１日'), '2026-04-01');
ok('日付 無い日 2025-02-30', kz_date('2025-02-30'), '');
ok('和暦 2027-04-01', kz_wareki('2027-04-01'), '令和9年4月1日');
ok('和暦 2019-04-30 は平成', kz_wareki('2019-04-30'), '平成31年4月30日');
ok('和暦 1985-04-01', kz_wareki('1985-04-01'), '昭和60年4月1日');
ok('年齢（誕生日の前日）', kz_age('2000-12-22', '2026-12-21'), 25);
ok('年齢（誕生日の当日）', kz_age('2000-12-21', '2026-12-21'), 26);
ok('許可の満了日 2021-04-10 → 2026-04-09', kz_permit_expiry('2021-04-10'), '2026-04-09');
ok('許可の満了日 2020-02-29 → 2025-02-27（kkensetsu と同じ）', kz_permit_expiry('2020-02-29'), '2025-02-27');
ok('許可の満了日 月初 2021-05-01 → 2026-04-30', kz_permit_expiry('2021-05-01'), '2026-04-30');
ok('CCUS ID 14桁', kz_ccus_ok('12345678901234'), true);
ok('CCUS ID 13桁は形が違う', kz_ccus_ok('1234567890123'), false);

echo "■ 入力欄の読み取り\n";
[$v, $e] = kz_read(kz_spec('worker'), array('name' => '試験 太郎', 'birth' => '昭和60年4月1日', 'blood' => 'A', 'exp_years' => '１２', 'foreman' => '1', 'ins_health' => 'でたらめ'), array('ccus' => 'worker'));
ok('生年月日を揃える', $v['birth'], '1985-04-01');
ok('経験年数（全角）', $v['exp_years'], 12.0);
ok('職長の印', $v['foreman'], 1);
ok('選ぶ欄にない値は空', $v['ins_health'], '');
ok('エラーなし', $e, '');
[, $e] = kz_read(kz_spec('worker'), array('name' => ''));
ok('氏名は必須', $e, '氏名を入れてください。');
[, $e] = kz_read(kz_spec('worker'), array('name' => 'a', 'health_on' => '去年'));
ok('読めない日付はエラー', $e, '健康診断を受けた日は 2026-04-01 のように入れてください。');
[, $e] = kz_read(kz_spec('worker'), array('name' => 'a', 'ccus_id' => '123'), array('ccus' => 'worker'));
ok('CCUS ID の形', $e, 'CCUS 技能者ID は14桁の数字で入れてください（中身の照会はしません）。');

echo "■ デモの見本を入れる\n";
$db = kz_db();
require $root . '/demo/demo_seed/seed.php';
kz_demo_seed_run($db);
ok('会社の数', (int)kz_one('SELECT COUNT(*) n FROM companies')['n'], 9);
ok('作業員の数（20人程度）', (int)kz_one('SELECT COUNT(*) n FROM workers')['n'], 22);
$s1 = (int)kz_one("SELECT id FROM sites WHERE name LIKE '%共同住宅%'")['id']; $s2 = (int)kz_one("SELECT id FROM sites WHERE public_work = 1")['id'];
$tree = kz_tree($s1);
ok('木の順（次数）', array_map(fn($c) => $c['tier'] . ':' . mb_substr($c['cname'], 0, 4), $tree), array('1:海月躯体', '2:くらげ鉄', '3:見本圧接', '2:有限会社', '1:海月電設', '1:くらげ設', '2:海月ダク'));
ok('3次まである', max(array_column($tree, 'tier')), 3);
$cid = fn(string $name) => (int)kz_one('SELECT c.id FROM contracts c JOIN companies m ON m.id = c.company_id WHERE m.name LIKE ?', array('%' . $name . '%'))['id'];
ok('kz_tier（見本圧接は3次）', kz_tier(kz_get('contracts', $cid('見本圧接'))), 3);
ok('施工体制台帳の目安（建築一式・1次の合計 8,700万円）', str_contains(kz_taicho_need(kz_site($s1))[1], '80,000,000 円以上'), true);
ok('公共工事は金額にかかわらず', str_contains(kz_taicho_need(kz_site($s2))[1], '金額にかかわらず'), true);

echo "■ 期限と点検\n";
$perm = array(); foreach (kz_due_permits() as $x) $perm[mb_substr($x['c']['name'], 0, 6)] = $x['lv'];
ok('建設業許可（鉄筋は近い・型枠は過ぎた・ダクトは日付なし・許可なしは出さない）', $perm, array('くらげ鉄筋工' => 'near', '有限会社くら' => 'over', '海月ダクト（' => 'none'));
$hl = array(); foreach (kz_due_health() as $x) $hl[$x['w']['name']] = $x['lv'];
ksort($hl);
ok('健康診断（1年を過ぎた・近い・日付なし）', $hl, array('沖野 誠司' => 'near', '浜辺 陸' => 'over', '藻谷 純' => 'none', '貝原 誠' => 'none'));
$ql = array(); foreach (kz_due_quals() as $q) $ql[] = $q['wname'] . ':' . $q['lv'];
sort($ql);
ok('資格の期限', $ql, array('沖野 誠司:near', '浅瀬 悠:over', '潮田 進:near'));
[$ico, $iwk] = kz_due_insurance();
ok('社会保険（会社）', array_map(fn($x) => mb_substr($x['c']['name'], 0, 5) . ':' . implode('・', $x['ng']), $ico), array('海月ダクト:雇用保険（未加入）'));
ok('社会保険（人）', array_map(fn($x) => $x['w']['name'] . ':' . implode('・', $x['ng']), $iwk), array('小波 健太:雇用保険（未加入）'));
ok('書類で受け付けていない下請（確認待ちが先）', array_map(fn($c) => $c['doc_status'], kz_due_docs()), array('teishutsu', 'teishutsu', 'modoshi', 'mitei', 'mitei'));
ok('新規入場者教育の記録が無い人', array_column(kz_due_edu(), 'wname'), array('汐見 勇', '小波 健太'));
$vv = array(); foreach (kz_due_vehicles() as $x) $vv[] = $x['what'] . ':' . $x['lv'];
sort($vv);
ok('車両の期限', $vv, array('任意保険:near', '自賠責保険:over', '車検:over'));

echo "■ 作業員名簿の CSV\n";
$csv = "\xEF\xBB\xBF氏名,フリガナ,生年月日,血液型,職種,健康診断日,健康保険,雇用保険,CCUS技能者ID,資格,入場日\n"
     . "試験 一郎,シケン イチロウ,昭和55年5月5日,O,鉄筋工,2026/10/1,国民健康保険,被保険者,12345678901234,\"特別教育:フルハーネス型墜落制止用器具;免許:大型自動車:2030-01-31\",2026-12-01\n"
     . "試験 二郎,,1990-01-01,X,,ことし,でたらめ,,123,,\n,,,,,,,,,,\n";
[$ws, $notes] = kz_parse_worker_csv($csv);
ok('読めた人数（氏名が空の行は飛ばす）', count($ws), 2);
ok('昭和の生年月日', $ws[0]['birth'], '1980-05-05');
ok('見出しの文字（国民健康保険）から選ぶ欄の値に', $ws[0]['ins_health'], '国民健康保険');
ok('資格を分ける', $ws[0]['_quals'], array(array('kind' => '特別教育', 'name' => 'フルハーネス型墜落制止用器具', 'expires_on' => ''), array('kind' => '免許', 'name' => '大型自動車', 'expires_on' => '2030-01-31')));
ok('読めない値は空にして注意を出す', array($ws[1]['health_on'], $ws[1]['ccus_id'], count($notes) >= 3), array('', '', true));
$sj = mb_convert_encoding("氏名,生年月日\n試験 三郎,1970-07-07\n", 'SJIS-win', 'UTF-8');
ok('Shift_JIS の CSV', kz_parse_worker_csv($sj)[0][0]['name'] ?? '', '試験 三郎');
$cB = $cid('海月電設');
[$a, $u] = kz_import_workers($cB, $ws);
ok('取り込み（足した・直した）', array($a, $u), array(2, 0));
[$a, $u] = kz_import_workers($cB, $ws);
ok('もう一度取り込むと上書き（人は増えない）', array($a, $u), array(0, 2));
ok('名簿の人数', count(kz_crew($cB)), 5);
ok('資格が入った', kz_quals_text((int)kz_one("SELECT id FROM workers WHERE name = '試験 一郎'")['id'], '免許'), '大型自動車（2030-01-31まで）');

echo "■ AI（MCP）の窓口（読むだけ）\n";
$r = kz_mcp_cmd('sites', array());
ok('現場の数', count($r['sites']), 2);
$r = kz_mcp_cmd('site', array('id' => $s1));
ok('現場の下請（3次まで）', max(array_column($r['subcontracts'], 'tier')), 3);
$r = kz_mcp_cmd('workers', array('site_id' => $s1, 'q' => '真砂'));
ok('作業員を探す', array_column($r['workers'], 'name'), array('真砂 良'));
ok('住所・電話は返さない', array_key_exists('address', $r['workers'][0]) || array_key_exists('phone', $r['workers'][0]), false);
$r = kz_mcp_cmd('due', array());
ok('期限の中身（CSV で足した2人の分も入る）', array(count($r['permits']), count($r['health_checks']), count($r['no_entry_education'])), array(3, 5, 3));
$r = kz_mcp_cmd('missing', array());
ok('未提出など', count($r['subcontracts']), 5);
ok('KY', count(kz_mcp_cmd('ky', array())['ky']), 2);
ok('知らない命令', kz_mcp_cmd('delete', array())['_code'] ?? 0, 400);

echo "■ 下請の入力画面の権限\n";
$cA = $cid('海月躯体'); $cA1 = $cid('くらげ鉄筋'); $cA1a = $cid('見本圧接');
kz_portal(kz_contract($cA));
ok('自分の契約は開ける', kz_can_contract($cA), true);
ok('自分が出した2次は開ける', kz_can_contract($cA1), true);
ok('孫（3次）は開けない', kz_can_contract($cA1a), false);
ok('ほかの1次は開けない', kz_can_contract($cB), false);
ok('2次の会社は開ける', kz_can_company((int)kz_get('contracts', $cA1)['company_id']), true);
ok('ほかの会社は開けない', kz_can_company((int)kz_get('contracts', $cB)['company_id']), false);
ok('受け付けた後は直せない', kz_portal_editable(), false);
kz_portal(kz_contract($cid('くらげ型枠')));
ok('差し戻しは直せる', kz_portal_editable(), true);
ok('URL にトークンが付く', str_contains(kz_u('worker_edit', array('id' => 1)), 'k=' . kz_portal()['token']), true);
kz_portal(array());
ok('元請の画面に戻る', kz_portal(), null);

echo "■ 印刷（全部の書類を描いてみる）\n";
$fire = (int)kz_one('SELECT id FROM fires LIMIT 1')['id']; $ky = (int)kz_one('SELECT id FROM ky LIMIT 1')['id']; $hy = (int)kz_one('SELECT id FROM hiyari LIMIT 1')['id'];
$w1 = (int)kz_one('SELECT worker_id FROM crew WHERE contract_id = ? LIMIT 1', array($cA))['worker_id']; $eduday = (string)kz_one("SELECT edu_on FROM crew WHERE edu_on <> '' LIMIT 1")['edu_on'];
$cases = array('tsuchi' => array('site' => $s1), 'taicho' => array('site' => $s1), 'hensei' => array('site' => $s1), 'taikeizu' => array('site' => $s1), 'saishita' => array('contract' => $cA), 'meibo' => array('contract' => $cA), 'chosa' => array('contract' => $cA, 'worker' => $w1),
    'kyoiku' => array('site' => $s1, 'date' => $eduday), 'kikai' => array('contract' => $cA), 'sharyo' => array('contract' => $cA), 'kaki' => array('id' => $fire), 'ky' => array('id' => $ky), 'hiyari' => array('id' => $hy));
$want = array('tsuchi' => '再下請負通知書を提出する場所', 'taicho' => '健康保険等の加入状況', 'hensei' => '下請負業者編成表', 'taikeizu' => '見本圧接', 'saishita' => 'くらげ鉄筋工業', 'meibo' => '貝塚 大', 'chosa' => '新規入場者調査票',
    'kyoiku' => '本人の確認', 'kikai' => 'バックホウ', 'sharyo' => '4t ダンプ', 'kaki' => 'ガス圧接', 'ky' => '開口部', 'hiyari' => 'バックホウの誘導');
foreach ($cases as $f => $q) {
    $_GET = array('f' => $f) + $q; ob_start(); kz_page_print(); $html = ob_get_clean();
    ok('印刷 ' . $f, str_contains($html, $want[$f]) && str_contains($html, '@page'), true);
}
$_GET = array('f' => 'taicho', 'site' => $s1); ob_start(); kz_page_print(); $html = ob_get_clean();
ok('施工体制台帳に下請が7社', substr_count($html, '下請負人　'), 7);
ok('施工体制台帳の見出しに商号と許可番号（施行規則第14条の5第3項）', str_contains($html, 'くらげ建設株式会社（架空）</b>　許可番号'), true);
$_GET = array('f' => 'taikeizu', 'site' => $s1); ob_start(); kz_page_print(); $html = ob_get_clean();
ok('施工体系図の箱の数', substr_count($html, 'class="box"'), 7);

echo "■ 次数の制限なし（11次まで）\n";
$deep = kz_insert('sites', array('name' => '深い階層の試験'));
$co = kz_insert('companies', array('name' => '試験の下請'));
$pid = null; $last = 0;
for ($i = 1; $i <= 11; $i++) { $last = kz_insert('contracts', array('site_id' => $deep, 'company_id' => $co, 'parent_id' => $pid, 'token' => kz_token(), 'doc_status' => 'mitei')); $pid = $last; }
$tree = kz_tree($deep);
ok('11段の下請がすべて木に並ぶ', count($tree), 11);
ok('いちばん下は11次', end($tree)['tier'], 11);
ok('kz_tier も11次', kz_tier(kz_get('contracts', $last)), 11);
kz_exec('UPDATE contracts SET parent_id = ? WHERE id = ?', array($last, (int)$tree[0]['id']));
ok('親子が輪になっても止まる（kz_tier）', kz_tier(kz_get('contracts', $last)) <= 11, true);

echo "\n確かめた数: $n  違い: " . ($bad ? implode('・', $bad) : 'なし') . "\n";
exit($bad ? 1 : 0);
