<?php
/**
 * Kurage 安全書類台帳 — 書類の印刷（ブラウザで印刷する。用紙は書類ごとに A4 縦・横）。
 * 書式は、法令の記載事項（建設業法施行規則第14条の2・第14条の4・第14条の6 など）と、全建統一様式の書類の名称・番号に合わせた独自のもの。
 * 全建統一様式の写しではない（kanzen_seido.php の kz_forms と data/NOTICE.md）。
 * MIT License / (c) 株式会社エクスブリッジ
 */

function kz_print_head(string $title, string $size): void
{
    kz_head($title);
    echo '<style>@page{size:' . h($size) . ';margin:9mm 10mm}'
       . '.pf{max-width:' . (str_contains($size, 'landscape') ? '1100px' : '780px') . ';margin:0 auto;padding:14px;background:#fff}'
       . '.pf h1{text-align:center;font-size:19px;letter-spacing:.2em;margin:0 0 6px}.pf .sub{text-align:center;font-size:11px;color:#444;margin:0 0 8px}'
       . '.pf .hd{display:flex;justify-content:space-between;gap:12px;font-size:11.5px;margin:0 0 6px;flex-wrap:wrap}.pf .hd b{font-size:12.5px}'
       . 'table.f{border-collapse:collapse;width:100%;margin:0 0 8px;font-size:11px;line-height:1.45}table.f th,table.f td{border:1px solid #333;padding:3px 5px;vertical-align:top;word-break:break-word}table.f th{background:#eee;font-weight:700;white-space:normal;font-size:10.5px;text-align:left}'
       . 'table.f th.v{width:9.5em}table.f td.c,table.f th.c{text-align:center}table.f.sm{font-size:9.5px}table.f td.d{white-space:nowrap;font-variant-numeric:tabular-nums}table.f.sm th{font-size:9px}table.f td.n{text-align:right;white-space:nowrap}'
       . '.blk{break-inside:avoid;page-break-inside:avoid}.pb{break-before:page;page-break-before:always}.ft{font-size:9px;color:#555;margin-top:6px}.sign{display:inline-block;min-width:9em;border-bottom:1px solid #333;height:1.6em}'
       . '.tz{display:flex;gap:10px;align-items:flex-start;flex-wrap:wrap}.tz .col{flex:1 1 210px;min-width:0}.box{border:1.2px solid #333;padding:4px 6px;font-size:10px;line-height:1.4;margin:0 0 6px;background:#fff;break-inside:avoid}.box b{font-size:11px}.box .t{font-size:9px;font-weight:900;background:#eee;padding:0 4px;margin-right:4px}'
       . '.ind{border-left:1.2px solid #333;padding-left:9px;margin-left:8px}.prime{border-width:2px;max-width:640px;margin:0 auto 10px}'
       . '@media print{.pf{padding:0;max-width:none}body{font-size:10pt}}'
       . '</style>';
    echo '<div class="pf"><p class="noprint" style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn" onclick="print()">印刷する</button><button class="btn gray" onclick="history.length>1?history.back():close()">戻る</button><span class="mut">用紙：' . h(str_replace(array('A4 portrait', 'A4 landscape'), array('A4 縦', 'A4 横'), $size)) . '（印刷の設定で「背景のグラフィック」を入れると見出しの色が出ます）</span></p>';
}
function kz_print_foot(string $form): void
{
    $f = kz_forms()[$form];
    echo '<p class="ft">' . h($f['name']) . ($f['zenken'] ? '（全建統一様式では' . h($f['zenken']) . 'に当たる書類。この書式は ' . KZ_NAME . ' の独自の書式）' : '（' . KZ_NAME . ' の書式）') . ($f['basis'] ? '・' . h($f['basis']) : '') . '・印刷 ' . h(kz_now()) . '</p></div></body></html>';
}
function kz_ymd(string $d): string { return $d === '' ? '' : kz_wareki($d); }
function kz_pd(string $a, string $b): string { return ($a || $b) ? kz_ymd($a) . ' 〜 ' . kz_ymd($b) : ''; }
function kz_ins_co(array $co): string { return '健康保険：' . ($co['ins_health'] ?: '未確認') . '　厚生年金保険：' . ($co['ins_pension'] ?: '未確認') . '　雇用保険：' . ($co['ins_employ'] ?: '未確認'); }
function kz_parent_name(array $c): string
{
    if (empty($c['parent_id'])) return (string)(kz_prime()['name'] ?? KZ_ORG_NAME);
    $p = kz_contract((int)$c['parent_id']); return (string)($p['cname'] ?? '');
}

function kz_page_print(): void
{
    $f = (string)($_GET['f'] ?? ''); $forms = kz_forms(); if (!isset($forms[$f])) { kz_404(); return; }
    $scope = $forms[$f]['scope']; $size = $forms[$f]['size'];
    $site = kz_site((int)($_GET['site'] ?? 0)); $c = kz_contract((int)($_GET['contract'] ?? 0)); $id = (int)($_GET['id'] ?? 0);
    if (kz_portal() && !in_array($f, array('meibo', 'saishita', 'sharyo', 'kikai', 'chosa', 'kaki'), true)) { kz_404('この書類は元請の画面から印刷します'); return; }
    if (($scope === 'site' || $scope === 'date') && !$site) { kz_404('現場を選んでください'); return; }
    if (($scope === 'contract' || $scope === 'worker') && (!$c || !kz_can_contract((int)$c['id']))) { kz_404('下請を選んでください'); return; }
    $fn = 'kz_form_' . $f;
    $fn($site, $c, $id, $size);
}

/* ---------- 施工体制台帳作成建設工事の通知（様式第2号に当たる） ---------- */
function kz_form_tsuchi(array $s, $c, int $id, string $size): void
{
    $pr = kz_prime();
    kz_print_head('施工体制台帳作成建設工事の通知_' . $s['name'], $size);
    echo '<div class="hd"><span>下請負人 各位</span><span>' . h(kz_ymd(kz_today())) . '</span></div><h1>施工体制台帳作成建設工事の通知</h1>'
       . '<p style="font-size:12px;margin:14px 0">この建設工事は、施工体制台帳を作成する工事です。この工事を請け負った下請負人の方は、その工事の一部を他の建設業を営む者に請け負わせたときは、その都度、遅滞なく、再下請負通知書を下の場所に提出してください（建設業法第24条の8第2項・施行規則第14条の4）。</p>'
       . '<table class="f"><tr><th class="v">作成建設業者の商号</th><td><b>' . h($pr['name'] ?? KZ_ORG_NAME) . '</b></td></tr><tr><th class="v">許可番号</th><td>' . h($pr['permit_no'] ?? '') . '</td></tr>'
       . '<tr><th class="v">工事名称</th><td>' . h($s['name']) . '</td></tr><tr><th class="v">工事場所</th><td>' . h($s['place']) . '</td></tr><tr><th class="v">工期</th><td>' . h(kz_pd((string)$s['start_on'], (string)$s['end_on'])) . '</td></tr>'
       . '<tr><th class="v">再下請負通知書を提出する場所</th><td><b>' . h($s['doc_place']) . '</b></td></tr><tr><th class="v">担当</th><td>現場代理人 ' . h($s['agent']) . '</td></tr></table>'
       . '<p style="font-size:11px">再下請負通知書の様式は、元請から渡す書式（' . KZ_NAME . ' の下請の入力画面から印刷できる再下請負通知書）を使ってください。下請負人が、さらに下の下請負人に工事を出すときは、この通知と同じことを下の下請負人に書面で知らせてください（施行規則第14条の4第2項）。</p>'
       . '<p style="font-size:11px">この通知は、作成建設業者に当たることになったときに下請負人に知らせ、工事現場の見やすい場所に掲げるものです（施行規則第14条の3第1項）。</p>';
    kz_print_foot('tsuchi');
}

/* ---------- 施工体制台帳（様式第3号に当たる） ---------- */
function kz_form_taicho(array $s, $c, int $id, string $size): void
{
    $pr = kz_prime() ?: array('name' => KZ_ORG_NAME, 'permit_no' => '', 'permit_trades' => '', 'ins_health' => '', 'ins_pension' => '', 'ins_employ' => '');
    kz_print_head('施工体制台帳_' . $s['name'], $size);
    echo '<div class="hd"><span><b>' . h($pr['name']) . '</b>　許可番号 ' . h($pr['permit_no']) . '</span><span>作成 ' . h(kz_ymd(kz_today())) . '</span></div><h1>施工体制台帳</h1>';
    echo '<table class="f blk"><tr><th colspan="2">作成建設業者</th></tr><tr><th class="v">商号</th><td><b>' . h($pr['name']) . '</b></td></tr><tr><th class="v">許可番号・許可業種</th><td>' . h($pr['permit_no']) . '<br>' . h($pr['permit_trades']) . '</td></tr>'
       . '<tr><th class="v">健康保険等の加入状況</th><td>' . h(kz_ins_co($pr)) . '</td></tr></table>';
    echo '<table class="f blk"><tr><th colspan="2">請け負った建設工事</th></tr><tr><th class="v">工事名称</th><td><b>' . h($s['name']) . '</b></td></tr><tr><th class="v">工事の内容</th><td>' . h($s['content']) . '</td></tr><tr><th class="v">工期</th><td>' . h(kz_pd((string)$s['start_on'], (string)$s['end_on'])) . '</td></tr>'
       . '<tr><th class="v">発注者・住所</th><td>' . h($s['client_name']) . '<br>' . h($s['client_address']) . '</td></tr><tr><th class="v">契約日</th><td>' . h(kz_ymd((string)$s['contract_on'])) . '</td></tr>'
       . '<tr><th class="v">契約した営業所</th><td>' . h($s['office']) . '　' . h($s['office_address']) . '</td></tr>'
       . '<tr><th class="v">発注者の監督員</th><td>' . h($s['supervisor']) . ($s['supervisor_notice'] ? '<br>権限・意見の申出の方法：' . h($s['supervisor_notice']) : '') . '</td></tr>'
       . '<tr><th class="v">現場代理人</th><td>' . h($s['agent']) . ($s['agent_notice'] ? '<br>権限・意見の申出の方法：' . h($s['agent_notice']) : '') . '</td></tr>'
       . '<tr><th class="v">' . h($s['chief_kind'] ?: '主任技術者・監理技術者') . '</th><td>' . h($s['chief_name']) . '（' . ((int)$s['chief_fulltime'] ? '専任' : '非専任') . '）<br>資格：' . h($s['chief_qual']) . '</td></tr>'
       . '<tr><th class="v">監理技術者補佐</th><td>' . h($s['assistant']) . ($s['assistant_qual'] ? '　資格：' . h($s['assistant_qual']) : '') . '</td></tr>'
       . '<tr><th class="v">専門技術者</th><td>' . h($s['other_engineer']) . ($s['other_work'] ? '　管理する工事：' . h($s['other_work']) : '') . ($s['other_qual'] ? '　資格：' . h($s['other_qual']) : '') . '</td></tr>'
       . '<tr><th class="v">統括安全衛生責任者</th><td>' . h($s['safety_head']) . ($s['safety_sub'] ? '　元方安全衛生管理者：' . h($s['safety_sub']) : '') . '</td></tr>'
       . '<tr><th class="v">工事に従事する者</th><td>作成建設業者の作業員は、別紙の作業員名簿による。</td></tr>'
       . '<tr><th class="v">一号特定技能外国人・外国人技能実習生の従事の状況</th><td style="height:1.8em"></td></tr></table>';
    foreach (kz_tree((int)$s['id']) as $i => $x) {
        $co = kz_get('companies', (int)$x['company_id']); $n = count(kz_crew((int)$x['id']));
        echo '<table class="f blk"><tr><th colspan="2">下請負人　' . $x['tier'] . '次　' . h($x['cname']) . '</th></tr>'
           . '<tr><th class="v">商号・住所</th><td><b>' . h($co['name']) . '</b>　代表者 ' . h($co['rep_name']) . '<br>' . h($co['address']) . '</td></tr>'
           . '<tr><th class="v">許可番号・請け負った工事の許可業種</th><td>' . h($co['permit_no'] ?: ($co['permit_kind'] === '許可なし' ? '許可なし' : '')) . '　' . h($x['trade']) . '</td></tr>'
           . '<tr><th class="v">健康保険等の加入状況</th><td>' . h(kz_ins_co($co)) . '</td></tr>'
           . '<tr><th class="v">工事名称・内容</th><td>' . h($s['name']) . '<br>' . h($x['work_content']) . '</td></tr><tr><th class="v">工期</th><td>' . h(kz_pd((string)$x['start_on'], (string)$x['end_on'])) . '</td></tr>'
           . '<tr><th class="v">注文者・下請契約を結んだ日</th><td>' . h(kz_parent_name($x)) . '　' . h(kz_ymd((string)$x['contract_on'])) . '</td></tr>'
           . (empty($x['parent_id']) ? '<tr><th class="v">契約した作成建設業者の営業所</th><td>' . h($s['office']) . '　' . h($s['office_address']) . '</td></tr>' : '')
           . '<tr><th class="v">注文者の監督員</th><td>' . h($x['supervisor']) . '</td></tr><tr><th class="v">現場代理人</th><td>' . h($x['agent']) . '</td></tr>'
           . '<tr><th class="v">主任技術者</th><td>' . h($x['chief_name']) . '（' . ((int)$x['chief_fulltime'] ? '専任' : '非専任') . '）　資格：' . h($x['chief_qual']) . '</td></tr>'
           . '<tr><th class="v">専門技術者</th><td>' . h($x['other_engineer']) . ($x['other_work'] ? '　管理する工事：' . h($x['other_work']) : '') . ($x['other_qual'] ? '　資格：' . h($x['other_qual']) : '') . '</td></tr>'
           . '<tr><th class="v">安全衛生責任者・職長</th><td>' . h($x['safety_resp']) . '　' . h($x['foreman']) . '</td></tr>'
           . '<tr><th class="v">工事に従事する者</th><td>添付の作業員名簿のとおり（' . $n . '人）</td></tr>'
           . '<tr><th class="v">一号特定技能外国人・外国人技能実習生の従事の状況</th><td>' . h($x['foreign_work'] ?: '未確認') . '</td></tr></table>';
    }
    echo '<p style="font-size:10.5px">工事に従事する者の事項は、添付の作業員名簿に書いたとおりで、台帳の記載を省いている（施行規則第14条の5第1項）。添付する書類（請負契約書の写し・技術者の資格と雇用を示す書面など：施行規則第14条の2第2項）は、この台帳と一緒に綴じる。</p>';
    kz_print_foot('taicho');
}

/* ---------- 下請負業者編成表（様式第1号－乙に当たる） ---------- */
function kz_form_hensei(array $s, $c, int $id, string $size): void
{
    $pr = kz_prime();
    kz_print_head('下請負業者編成表_' . $s['name'], $size);
    echo '<div class="hd"><span>工事名称 <b>' . h($s['name']) . '</b>　工期 ' . h(kz_pd((string)$s['start_on'], (string)$s['end_on'])) . '</span><span>元請 ' . h($pr['name'] ?? KZ_ORG_NAME) . '　' . h(kz_ymd(kz_today())) . '</span></div><h1>下請負業者編成表</h1>';
    echo '<table class="f"><tr><th>次数</th><th>会社名・代表者</th><th>注文者</th><th>工事の内容（業種）</th><th>工期</th><th>許可番号</th><th>主任技術者</th><th>安全衛生責任者・職長</th><th class="c">作業員</th></tr>';
    foreach (kz_tree((int)$s['id']) as $x) echo '<tr><td class="c" style="white-space:nowrap">' . str_repeat('　', $x['tier'] - 1) . $x['tier'] . '次</td><td><b>' . h($x['cname']) . '</b><br>' . h($x['rep_name']) . '</td><td>' . h(kz_parent_name($x)) . '</td><td>' . h($x['work_content']) . ($x['trade'] ? '<br>（' . h($x['trade']) . '）' : '') . '</td><td>' . h(kz_pd((string)$x['start_on'], (string)$x['end_on'])) . '</td><td>' . h($x['permit_no']) . '</td><td>' . h($x['chief_name']) . '</td><td>' . h($x['safety_resp']) . '<br>' . h($x['foreman']) . '</td><td class="n">' . count(kz_crew((int)$x['id'])) . '人</td></tr>';
    echo '</table>';
    kz_print_foot('hensei');
}

/* ---------- 再下請負通知書（様式第1号－甲に当たる） ---------- */
function kz_form_saishita($s, array $c, int $id, string $size): void
{
    $s = kz_site((int)$c['site_id']); $pr = kz_prime(); $co = kz_get('companies', (int)$c['company_id']);
    $kids = kz_all('SELECT c.*, m.name cname FROM contracts c JOIN companies m ON m.id = c.company_id WHERE c.parent_id = ? ORDER BY c.id', array((int)$c['id']));
    kz_print_head('再下請負通知書_' . $c['cname'], $size);
    echo '<div class="hd"><span>直近上位の注文者 ' . h(kz_parent_name($c)) . ' 経由　作成建設業者 <b>' . h($pr['name'] ?? KZ_ORG_NAME) . '</b> 御中</span><span>' . h(kz_ymd(kz_today())) . '</span></div><h1>再下請負通知書</h1>';
    echo '<table class="f blk"><tr><th colspan="2">再下請負通知人（' . kz_tier($c) . '次）</th></tr><tr><th class="v">商号・住所</th><td><b>' . h($co['name']) . '</b>　代表者 ' . h($co['rep_name']) . '<br>' . h($co['address']) . '　' . h($co['tel']) . '</td></tr><tr><th class="v">許可番号</th><td>' . h($co['permit_no']) . '</td></tr>'
       . '<tr><th class="v">請け負った工事の名称</th><td>' . h($s['name']) . '（' . h($c['work_content']) . '）</td></tr><tr><th class="v">注文者・下請契約を結んだ日</th><td>' . h(kz_parent_name($c)) . '　' . h(kz_ymd((string)$c['contract_on'])) . '</td></tr></table>';
    if (!$kids) echo '<p style="font-size:12px;border:1px solid #333;padding:8px">この会社が工事を出した会社（再下請負人）は、台帳に入っていません。</p>';
    foreach ($kids as $k) {
        $kc = kz_get('companies', (int)$k['company_id']);
        echo '<table class="f blk"><tr><th colspan="2">再下請負人（' . (kz_tier($c) + 1) . '次）　' . h($k['cname']) . '</th></tr>'
           . '<tr><th class="v">商号・住所</th><td><b>' . h($kc['name']) . '</b>　代表者 ' . h($kc['rep_name']) . '<br>' . h($kc['address']) . '</td></tr>'
           . '<tr><th class="v">許可番号・許可業種</th><td>' . h($kc['permit_no'] ?: ($kc['permit_kind'] === '許可なし' ? '許可なし' : '')) . '　' . h($k['trade']) . '</td></tr>'
           . '<tr><th class="v">健康保険等の加入状況</th><td>' . h(kz_ins_co($kc)) . '</td></tr>'
           . '<tr><th class="v">工事名称・内容</th><td>' . h($s['name']) . '<br>' . h($k['work_content']) . '</td></tr><tr><th class="v">工期</th><td>' . h(kz_pd((string)$k['start_on'], (string)$k['end_on'])) . '</td></tr>'
           . '<tr><th class="v">下請契約を結んだ日</th><td>' . h(kz_ymd((string)$k['contract_on'])) . '</td></tr><tr><th class="v">注文者の監督員</th><td>' . h($k['supervisor']) . '</td></tr><tr><th class="v">現場代理人</th><td>' . h($k['agent']) . '</td></tr>'
           . '<tr><th class="v">主任技術者</th><td>' . h($k['chief_name']) . '（' . ((int)$k['chief_fulltime'] ? '専任' : '非専任') . '）　資格：' . h($k['chief_qual']) . '</td></tr>'
           . '<tr><th class="v">専門技術者</th><td>' . h($k['other_engineer']) . ($k['other_work'] ? '　管理する工事：' . h($k['other_work']) : '') . '</td></tr>'
           . '<tr><th class="v">工事に従事する者</th><td>添付の作業員名簿のとおり（' . count(kz_crew((int)$k['id'])) . '人）</td></tr>'
           . '<tr><th class="v">一号特定技能外国人・外国人技能実習生の従事の状況</th><td>' . h($k['foreign_work'] ?: '未確認') . '</td></tr></table>';
    }
    echo '<p style="font-size:10.5px">再下請負通知書には、再下請負人と結んだ請負契約書の写し（公共工事以外は請負代金の額の部分を除く）を添付する（施行規則第14条の4第3項）。変更があったときは、変更があった日を付けて通知する（施行規則第14条の5第5項）。</p>';
    kz_print_foot('saishita');
}

/* ---------- 施工体系図（様式第4号に当たる） ---------- */
function kz_box(array $x): string
{
    return '<div class="box"><span class="t">' . $x['tier'] . '次</span><b>' . h($x['cname']) . '</b><br>代表者 ' . h($x['rep_name']) . '<br>' . h($x['permit_kind'] ?: '') . ' ' . h($x['permit_no'])
       . '<br>工事：' . h($x['work_content']) . '<br>工期：' . h(kz_pd((string)$x['start_on'], (string)$x['end_on'])) . '<br>特定専門工事：' . h($x['tokutei'] ?: '未確認')
       . '<br>主任技術者：' . h($x['chief_name']) . ($x['other_engineer'] ? '<br>専門技術者：' . h($x['other_engineer']) . '（' . h($x['other_work']) . '）' : '') . '<br>安全衛生責任者：' . h($x['safety_resp']) . '</div>';
}
function kz_form_taikeizu(array $s, $c, int $id, string $size): void
{
    $pr = kz_prime(); $all = !empty($_GET['all']);
    $tree = array_values(array_filter(kz_tree((int)$s['id']), fn($x) => $all || $x['end_on'] === '' || $x['end_on'] >= kz_today()));
    kz_print_head('施工体系図_' . $s['name'], $size);
    echo '<div class="hd"><span>' . ($all ? '終わった下請も含む' : '現に施工している下請（工期の終わりが今日以後か、空のもの）') . '</span><span>' . h(kz_ymd(kz_today())) . ' 現在</span></div><h1>施工体系図</h1>';
    echo '<div class="box prime"><b style="font-size:13px">' . h($pr['name'] ?? KZ_ORG_NAME) . '</b>（作成建設業者）　許可番号 ' . h($pr['permit_no'] ?? '') . '<br>工事名称：<b>' . h($s['name']) . '</b>　工期：' . h(kz_pd((string)$s['start_on'], (string)$s['end_on'])) . '<br>発注者：' . h($s['client_name'])
       . '<br>' . h($s['chief_kind'] ?: '主任技術者・監理技術者') . '：' . h($s['chief_name']) . ($s['assistant'] ? '　監理技術者補佐：' . h($s['assistant']) : '') . ($s['other_engineer'] ? '　専門技術者：' . h($s['other_engineer']) . '（' . h($s['other_work']) . '）' : '')
       . '<br>統括安全衛生責任者：' . h($s['safety_head']) . ($s['safety_sub'] ? '　元方安全衛生管理者：' . h($s['safety_sub']) : '') . '</div>';
    $kids = array(); foreach ($tree as $x) $kids[(int)($x['parent_id'] ?? 0)][] = $x;
    $draw = function (int $pid) use (&$draw, $kids): string { $o = ''; foreach ($kids[$pid] ?? array() as $x) { $o .= kz_box($x); if (!empty($kids[(int)$x['id']])) $o .= '<div class="ind">' . $draw((int)$x['id']) . '</div>'; } return $o; };
    echo '<div class="tz">'; foreach ($kids[0] ?? array() as $x) echo '<div class="col">' . kz_box($x) . (!empty($kids[(int)$x['id']]) ? '<div class="ind">' . $draw((int)$x['id']) . '</div>' : '') . '</div>'; echo '</div>';
    if (!$tree) echo '<p>現に施工している下請はありません。</p>';
    echo '<p style="font-size:10px">この図は工事現場の見やすい場所に掲げる（建設業法第24条の8第4項。公共工事は工事関係者と公衆が見やすい場所：入札契約適正化法第15条）。災害防止協議会の構成として使うときは、各社の安全衛生責任者の欄を確かめる。</p>';
    kz_print_foot('taikeizu');
}

/* ---------- 作業員名簿（様式第5号に当たる） ---------- */
function kz_form_meibo($s, array $c, int $id, string $size): void
{
    $s = kz_site((int)$c['site_id']); $pr = kz_prime(); $crew = kz_crew((int)$c['id']);
    kz_print_head('作業員名簿_' . $c['cname'], $size);
    echo '<div class="hd"><span>元請 <b>' . h($pr['name'] ?? KZ_ORG_NAME) . '</b>　工事名称 ' . h($s['name']) . '</span><span>' . h(kz_ymd(kz_today())) . '</span></div><h1>作業員名簿</h1>'
       . '<div class="hd"><span>事業所の名称 <b>' . h($c['cname']) . '</b>（' . kz_tier($c) . '次）　注文者 ' . h(kz_parent_name($c)) . '</span><span>安全衛生責任者 ' . h($c['safety_resp']) . '</span></div>';
    $cols = array(2.4, 8.4, 5, 6.2, 3.6, 6, 11.5, 6.2, 6.2, 5.6, 3.6, 10, 8.3, 7.8, 6.2, 7.4);
    echo '<table class="f sm" style="table-layout:fixed"><colgroup>' . implode('', array_map(fn($w) => '<col style="width:' . $w . '%">', $cols)) . '</colgroup><tr><th class="c">No</th><th>氏名<br>フリガナ</th><th>職種</th><th>生年月日<br>年齢</th><th>血液型</th><th>雇入年月日<br>経験年数</th><th>現住所・電話<br>家族の連絡先</th><th>健康診断日<br>特殊健康診断</th><th>健康保険<br>年金保険</th><th>雇用保険<br>番号下4桁</th><th>建退共<br>中退共</th><th>特別教育・職長教育</th><th>技能講習</th><th>免許・資格</th><th>入場日<br>教育日</th><th>CCUS<br>技能者ID</th></tr>';
    foreach ($crew as $i => $w) {
        $age = kz_age((string)$w['birth']);
        echo '<tr class="blk"><td class="c">' . ($i + 1) . '</td><td><b>' . h($w['name']) . '</b>' . ((int)$w['foreman'] ? '（職長）' : '') . ((int)$w['safety_resp'] ? '（安責）' : '') . '<br>' . h($w['kana']) . '</td><td>' . h($w['job']) . ($w['foreigner'] ? '<br>' . h($w['foreigner']) : '') . '</td>'
           . '<td>' . h($w['birth']) . '<br>' . ($age !== null ? $age . '歳' : '') . '</td><td class="c">' . h($w['blood'] . ($w['rh'] ? ' Rh' . $w['rh'] : '')) . '</td><td class="d">' . h($w['hired_on']) . '<br>' . ($w['exp_years'] !== null && $w['exp_years'] !== '' ? h(rtrim(rtrim(number_format((float)$w['exp_years'], 1), '0'), '.')) . '年' : '') . '</td>'
           . '<td>' . h($w['address']) . '<br>' . h($w['phone']) . '<br>' . h($w['emergency']) . '</td><td class="d">' . h($w['health_on']) . ($w['special_on'] ? '<br>' . h($w['special_on']) . ' ' . h($w['special_kind']) : '') . '</td>'
           . '<td>' . h($w['ins_health']) . '<br>' . h($w['ins_pension']) . '</td><td>' . h($w['ins_employ']) . '<br>' . h($w['employ_no4']) . '</td><td>' . h($w['taikyo']) . '<br>' . h($w['chutaikyo']) . '</td>'
           . '<td>' . h(implode('、', array_filter(array(kz_quals_text((int)$w['id'], '特別教育'), kz_quals_text((int)$w['id'], '職長教育'))))) . '</td><td>' . h(kz_quals_text((int)$w['id'], '技能講習')) . '</td><td>' . h(implode('、', array_filter(array(kz_quals_text((int)$w['id'], '免許'), kz_quals_text((int)$w['id'], '資格'), kz_quals_text((int)$w['id'], 'その他'))))) . '</td>'
           . '<td class="d">' . h($w['entered_on']) . '<br>' . h($w['edu_on']) . '</td><td style="word-break:break-all">' . h($w['ccus_id']) . '</td></tr>';
    }
    if (!$crew) echo '<tr><td colspan="16" class="c">作業員がいません</td></tr>';
    echo '</table><p style="font-size:9.5px">年齢は印刷した日の満年齢。資格の欄は本人が希望しないときは書かない（施行規則第14条の2第1項第4号チ）。CCUS 技能者ID は記録した値で、CCUS への照会はしていない。</p>';
    kz_print_foot('meibo');
}

/* ---------- 新規入場者調査票（参考様式第3号に当たる） ---------- */
function kz_form_chosa($s, array $c, int $id, string $size): void
{
    $w = kz_one('SELECT w.*, r.entered_on, r.edu_on, r.edu_by, r.edu_content FROM crew r JOIN workers w ON w.id = r.worker_id WHERE r.contract_id = ? AND w.id = ?', array((int)$c['id'], (int)($_GET['worker'] ?? 0)));
    if (!$w) { kz_404('この下請の名簿にいない作業員です'); return; }
    $s = kz_site((int)$c['site_id']); $age = kz_age((string)$w['birth']);
    kz_print_head('新規入場者調査票_' . $w['name'], $size);
    echo '<div class="hd"><span>' . h(kz_prime()['name'] ?? KZ_ORG_NAME) . '　' . h($s['name']) . '</span><span>' . h(kz_ymd($w['entered_on'] ?: kz_today())) . '</span></div><h1>新規入場者調査票</h1>';
    echo '<table class="f"><tr><th class="v">会社名（次数）</th><td colspan="3">' . h($c['cname']) . '（' . kz_tier($c) . '次）</td></tr>'
       . '<tr><th class="v">フリガナ<br>氏名</th><td>' . h($w['kana']) . '<br><b style="font-size:14px">' . h($w['name']) . '</b></td><th class="v">生年月日・年齢</th><td>' . h(kz_ymd((string)$w['birth'])) . '<br>' . ($age !== null ? $age . '歳' : '') . '</td></tr>'
       . '<tr><th class="v">職種</th><td>' . h($w['job']) . ((int)$w['foreman'] ? '（職長）' : '') . '</td><th class="v">血液型</th><td>' . h($w['blood'] . ($w['rh'] ? ' Rh' . $w['rh'] : '')) . '</td></tr>'
       . '<tr><th class="v">雇入年月日</th><td>' . h(kz_ymd((string)$w['hired_on'])) . '</td><th class="v">経験年数</th><td>' . h((string)$w['exp_years']) . '</td></tr>'
       . '<tr><th class="v">現住所・電話</th><td colspan="3">' . h($w['address']) . '　' . h($w['phone']) . '</td></tr><tr><th class="v">家族の連絡先</th><td colspan="3">' . h($w['emergency']) . '</td></tr>'
       . '<tr><th class="v">健康診断を受けた日</th><td>' . h(kz_ymd((string)$w['health_on'])) . '</td><th class="v">特殊健康診断</th><td>' . h(kz_ymd((string)$w['special_on'])) . ' ' . h($w['special_kind']) . '</td></tr>'
       . '<tr><th class="v">社会保険</th><td colspan="3">健康保険 ' . h($w['ins_health'] ?: '未確認') . '　年金保険 ' . h($w['ins_pension'] ?: '未確認') . '　雇用保険 ' . h($w['ins_employ'] ?: '未確認') . ($w['employ_no4'] ? '（下4桁 ' . h($w['employ_no4']) . '）' : '') . '</td></tr>'
       . '<tr><th class="v">建退共・中退共</th><td colspan="3">建退共 ' . h($w['taikyo'] ?: '未確認') . '　中退共 ' . h($w['chutaikyo'] ?: '未確認') . '</td></tr>';
    foreach (kz_qual_kinds() as $k => $t) { $q = kz_quals_text((int)$w['id'], $k); if ($q !== '') echo '<tr><th class="v">' . h($t) . '</th><td colspan="3">' . h($q) . '</td></tr>'; }
    echo '<tr><th class="v">CCUS 技能者ID</th><td colspan="3">' . h($w['ccus_id']) . '</td></tr><tr><th class="v">入場日</th><td>' . h(kz_ymd((string)$w['entered_on'])) . '</td><th class="v">新規入場者教育</th><td>' . h(kz_ymd((string)$w['edu_on'])) . '<br>' . h($w['edu_by']) . '</td></tr>'
       . '<tr><th class="v">教育の内容</th><td colspan="3">' . h($w['edu_content']) . '</td></tr></table>';
    echo '<table class="f" style="width:auto;margin-left:auto"><tr><th>本人の確認</th><td style="width:12em;height:2.6em"></td><th>元請の確認</th><td style="width:12em"></td></tr></table>';
    kz_print_foot('chosa');
}

/* ---------- 新規入場時等教育実施報告書（様式第7号に当たる） ---------- */
function kz_form_kyoiku(array $s, $c, int $id, string $size): void
{
    $d = kz_date((string)($_GET['date'] ?? '')); if ($d === '') { kz_404('教育の日を選んでください'); return; }
    $rows = kz_all('SELECT w.*, r.edu_by, r.edu_content, m.name cname, c.id cid FROM crew r JOIN workers w ON w.id = r.worker_id JOIN contracts c ON c.id = r.contract_id JOIN companies m ON m.id = c.company_id WHERE c.site_id = ? AND r.edu_on = ? ORDER BY m.name, w.name', array((int)$s['id'], $d));
    kz_print_head('新規入場時等教育実施報告書_' . $d, $size);
    $by = implode('・', array_unique(array_filter(array_column($rows, 'edu_by')))); $ct = implode(' ／ ', array_unique(array_filter(array_column($rows, 'edu_content'))));
    echo '<div class="hd"><span>' . h(kz_prime()['name'] ?? KZ_ORG_NAME) . '</span><span>' . h(kz_ymd(kz_today())) . '</span></div><h1>新規入場時等教育実施報告書</h1>'
       . '<table class="f"><tr><th class="v">工事名称</th><td>' . h($s['name']) . '</td></tr><tr><th class="v">実施日</th><td><b>' . h(kz_ymd($d)) . '</b></td></tr><tr><th class="v">教育した人</th><td>' . h($by) . '</td></tr><tr><th class="v">教育の内容</th><td>' . h($ct) . '</td></tr></table>'
       . '<table class="f"><tr><th class="c">No</th><th>会社名</th><th>氏名</th><th>職種</th><th class="c">年齢</th><th>本人の確認</th></tr>';
    foreach ($rows as $i => $w) echo '<tr><td class="c">' . ($i + 1) . '</td><td>' . h($w['cname']) . '</td><td>' . h($w['name']) . '</td><td>' . h($w['job']) . '</td><td class="c">' . h((string)kz_age((string)$w['birth'], $d)) . '</td><td style="width:9em"></td></tr>';
    if (!$rows) echo '<tr><td colspan="6" class="c">この日の教育の記録はありません</td></tr>';
    echo '</table>';
    kz_print_foot('kyoiku');
}

/* ---------- 持込機械等使用届（様式第9号・参考様式第5号に当たる） ---------- */
function kz_form_kikai($s, array $c, int $id, string $size): void
{
    $s = kz_site((int)$c['site_id']); $rows = kz_all('SELECT m.*, w.name opname FROM machines m LEFT JOIN workers w ON w.id = m.operator_id WHERE m.contract_id = ? ORDER BY m.kind, m.id', array((int)$c['id']));
    kz_print_head('持込機械等使用届_' . $c['cname'], $size);
    echo '<div class="hd"><span>' . h(kz_prime()['name'] ?? KZ_ORG_NAME) . ' 御中　工事名称 ' . h($s['name']) . '</span><span>' . h(kz_ymd(kz_today())) . '</span></div><h1>持込機械等使用届</h1>'
       . '<div class="hd"><span>届け出る会社 <b>' . h($c['cname']) . '</b>（' . kz_tier($c) . '次）</span><span>職長 ' . h($c['foreman']) . '</span></div>'
       . '<table class="f sm"><tr><th>区分</th><th>機械の名称</th><th>メーカー・型式・能力</th><th>管理番号</th><th>持ち込む日<br>搬出予定</th><th>持込前の点検日<br>点検者</th><th>特定自主検査・年次点検</th><th>運転者・取扱者<br>資格</th><th>保険</th><th>元請の確認</th></tr>';
    foreach ($rows as $m) echo '<tr><td>' . h(kz_machine_kinds()[$m['kind']] ?? '') . '</td><td><b>' . h($m['name']) . '</b></td><td>' . h($m['maker']) . '<br>' . h($m['model']) . '</td><td>' . h($m['serial']) . '</td><td>' . h($m['carry_on']) . '<br>' . h($m['out_on']) . '</td><td>' . h($m['inspected_on']) . '<br>' . h($m['inspector']) . '</td><td>' . h($m['self_check_on']) . '</td><td>' . h($m['opname']) . '<br>' . h($m['license']) . '</td><td>' . h($m['insurance']) . '</td><td style="width:6em"></td></tr>';
    if (!$rows) echo '<tr><td colspan="10" class="c">持込機械の記録はありません</td></tr>';
    echo '</table><p style="font-size:10px">持ち込む前に点検し、点検の結果を確かめてから使う。運転・取扱の資格は、免許証・修了証の写しで確かめる。</p>';
    kz_print_foot('kikai');
}

/* ---------- 工事・通勤用車両届（参考様式第7号に当たる） ---------- */
function kz_form_sharyo($s, array $c, int $id, string $size): void
{
    $s = kz_site((int)$c['site_id']); $rows = kz_all('SELECT v.*, w.name dname FROM vehicles v LEFT JOIN workers w ON w.id = v.driver_id WHERE v.contract_id = ? ORDER BY v.kind, v.id', array((int)$c['id']));
    kz_print_head('工事・通勤用車両届_' . $c['cname'], $size);
    echo '<div class="hd"><span>' . h(kz_prime()['name'] ?? KZ_ORG_NAME) . ' 御中　工事名称 ' . h($s['name']) . '</span><span>' . h(kz_ymd(kz_today())) . '</span></div><h1>工事・通勤用車両届</h1>'
       . '<div class="hd"><span>届け出る会社 <b>' . h($c['cname']) . '</b>（' . kz_tier($c) . '次）</span></div>'
       . '<table class="f sm"><tr><th>区分</th><th>登録番号</th><th>車種・型式</th><th>所有者</th><th>運転者<br>免許の種類</th><th>自賠責保険の期限</th><th>任意保険<br>会社・期限</th><th>任意保険の補償</th><th>車検の期限</th><th>使う期間</th><th>通勤の経路・駐車場所</th></tr>';
    foreach ($rows as $v) echo '<tr><td>' . h($v['kind']) . '用</td><td><b>' . h($v['plate']) . '</b></td><td>' . h($v['car']) . '</td><td>' . h($v['owner']) . '</td><td>' . h($v['dname']) . '<br>' . h($v['license']) . '</td><td>' . h($v['jibai_until']) . '</td><td>' . h($v['nin_company']) . '<br>' . h($v['nin_until']) . '</td><td>' . h($v['nin_cover']) . '</td><td>' . h($v['shaken_until']) . '</td><td>' . h(kz_pd((string)$v['use_from'], (string)$v['use_to'])) . '</td><td>' . h($v['route']) . '</td></tr>';
    if (!$rows) echo '<tr><td colspan="11" class="c">車両の記録はありません</td></tr>';
    echo '</table><p style="font-size:10px">保険証券・車検証の写しで期限を確かめる。期限が切れた車両は現場に入れない。</p>';
    kz_print_foot('sharyo');
}

/* ---------- 火気使用願（参考様式第8号に当たる） ---------- */
function kz_form_kaki($s, $c, int $id, string $size): void
{
    $r = kz_get('fires', $id); if (!$r || !kz_can_contract((int)$r['contract_id'])) { kz_404(); return; }
    $c = kz_contract((int)$r['contract_id']); $s = kz_site((int)$c['site_id']);
    kz_print_head('火気使用願_' . $r['use_from'], $size);
    echo '<div class="hd"><span>' . h(kz_prime()['name'] ?? KZ_ORG_NAME) . ' 御中</span><span>' . h(kz_ymd(substr((string)$r['created_at'], 0, 10))) . '</span></div><h1>火気使用願</h1>'
       . '<table class="f"><tr><th class="v">工事名称</th><td>' . h($s['name']) . '</td></tr><tr><th class="v">願い出る会社</th><td><b>' . h($c['cname']) . '</b>（' . kz_tier($c) . '次）</td></tr>'
       . '<tr><th class="v">使う日</th><td>' . h(kz_pd((string)$r['use_from'], (string)$r['use_to'])) . '</td></tr><tr><th class="v">時間</th><td>' . h($r['hours']) . '</td></tr>'
       . '<tr><th class="v">場所</th><td>' . h($r['place']) . '</td></tr><tr><th class="v">作業の内容</th><td>' . h($r['work']) . '</td></tr><tr><th class="v">火気の種類</th><td>' . h(kz_fire_kinds()[$r['fire_kind']] ?? $r['fire_kind']) . '</td></tr>'
       . '<tr><th class="v">火元責任者</th><td>' . h($r['fire_resp']) . '</td></tr><tr><th class="v">火気の監視人</th><td>' . h($r['watcher']) . '</td></tr><tr><th class="v">消火器などの準備</th><td>' . h($r['extinguisher']) . '</td></tr><tr><th class="v">養生・可燃物の片付けなど</th><td>' . h($r['measures']) . '</td></tr>'
       . '<tr><th class="v">作業の後の確かめ</th><td>火の始末を確かめた時刻 <span class="sign"></span>　確かめた人 <span class="sign"></span></td></tr></table>'
       . '<table class="f" style="width:auto;margin-left:auto"><tr><th>元請の許可</th><td style="width:14em;height:2.6em">' . h($r['approved_by']) . '</td><th>許可した日</th><td style="width:9em">' . h(kz_ymd((string)$r['approved_on'])) . '</td></tr></table>';
    kz_print_foot('kaki');
}

/* ---------- KY 活動表・ヒヤリハット報告書 ---------- */
function kz_form_ky($s, $c, int $id, string $size): void
{
    if (kz_portal()) { kz_404(); return; }
    $k = kz_get('ky', $id); if (!$k) { kz_404(); return; }
    $s = kz_site((int)$k['site_id']); $c = $k['contract_id'] ? kz_contract((int)$k['contract_id']) : null; $hz = json_decode((string)$k['hazards'], true) ?: array();
    kz_print_head('KY活動表_' . $k['held_on'], $size);
    echo '<div class="hd"><span>' . h($s['name']) . '</span><span>' . h(kz_ymd((string)$k['held_on'])) . '　天候 ' . h($k['weather']) . '</span></div><h1>KY活動表（危険予知活動）</h1>'
       . '<table class="f"><tr><th class="v">会社</th><td>' . h($c['cname'] ?? (kz_prime()['name'] ?? KZ_ORG_NAME)) . '</td></tr><tr><th class="v">今日の作業</th><td><b>' . h($k['work']) . '</b></td></tr><tr><th class="v">場所</th><td>' . h($k['place']) . '</td></tr><tr><th class="v">リーダー</th><td>' . h($k['leader']) . '</td></tr></table>'
       . '<table class="f"><tr><th class="c" style="width:2.5em">No</th><th>どんな危険があるか</th><th>対策（私たちはこうする）</th></tr>';
    foreach (array_pad($hz, max(4, count($hz)), array('hazard' => '', 'measure' => '')) as $i => $x) echo '<tr><td class="c">' . ($i + 1) . '</td><td style="height:2.4em">' . h($x['hazard']) . '</td><td>' . h($x['measure']) . '</td></tr>';
    echo '</table><table class="f"><tr><th class="v">行動目標・指差し呼称</th><td style="font-size:13px"><b>' . h($k['goal']) . '</b></td></tr><tr><th class="v">参加した人</th><td style="height:3.2em">' . h($k['members']) . '</td></tr>' . ($k['note'] ? '<tr><th class="v">メモ</th><td>' . h($k['note']) . '</td></tr>' : '') . '</table>';
    if ($k['photo']) echo '<p><img src="' . h(kz_u('photo', array('t' => 'ky', 'id' => $id))) . '" alt="" style="max-height:260px"></p>';
    if ((int)$k['ai_used']) echo '<p style="font-size:9.5px">危険と対策の一部は AI の下書きを人が直したもの。</p>';
    kz_print_foot('ky');
}
function kz_form_hiyari($s, $c, int $id, string $size): void
{
    if (kz_portal()) { kz_404(); return; }
    $k = kz_get('hiyari', $id); if (!$k) { kz_404(); return; }
    $s = kz_site((int)$k['site_id']); $c = $k['contract_id'] ? kz_contract((int)$k['contract_id']) : null;
    kz_print_head('ヒヤリハット報告書_' . $k['happened_on'], $size);
    echo '<div class="hd"><span>' . h($s['name']) . '</span><span>報告した人 ' . h($k['reported_by']) . '</span></div><h1>ヒヤリハット報告書</h1>'
       . '<table class="f"><tr><th class="v">日時</th><td>' . h(kz_ymd((string)$k['happened_on'])) . ' ' . h($k['hour']) . '</td></tr><tr><th class="v">場所</th><td>' . h($k['place']) . '</td></tr><tr><th class="v">会社</th><td>' . h($c['cname'] ?? '') . '</td></tr><tr><th class="v">体験した人</th><td>' . h($k['person']) . '</td></tr>'
       . '<tr><th class="v">型</th><td>' . h($k['kind']) . '</td></tr><tr><th class="v">していた作業</th><td>' . h($k['work']) . '</td></tr><tr><th class="v">何が起きたか</th><td style="white-space:pre-wrap;height:5em">' . h($k['what']) . '</td></tr>'
       . '<tr><th class="v">原因と思うこと</th><td style="white-space:pre-wrap;height:3.5em">' . h($k['cause']) . '</td></tr><tr><th class="v">対策</th><td style="white-space:pre-wrap;height:3.5em">' . h($k['measure']) . '</td></tr></table>';
    if ($k['photo']) echo '<p><img src="' . h(kz_u('photo', array('t' => 'hiyari', 'id' => $id))) . '" alt="" style="max-height:280px"></p>';
    echo '<table class="f" style="width:auto;margin-left:auto"><tr><th>職長の確認</th><td style="width:10em;height:2.6em"></td><th>元請の確認</th><td style="width:10em"></td></tr></table>';
    kz_print_foot('hiyari');
}
