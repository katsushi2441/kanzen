<?php
/**
 * Kurage 安全書類台帳 — 下請の入力画面（?k=<会社ごとのトークン>）。
 * 下請は、ログインなしで自分の会社・作業員・車両・持込機械・火気使用願・再下請を入れ、「提出する」を押す。元請が確かめて受け付けるか差し戻す。
 * 開けるのは、トークンの下請の契約と、その下請が直接工事を出した会社（再下請）の分だけ。提出したあとは、差し戻されるまで直せない。
 * MIT License / (c) 株式会社エクスブリッジ
 */

/** いま開いている下請の契約（下請の入力画面のときだけ。元請の画面では null）。 */
function kz_portal(?array $set = null): ?array
{
    static $c = null;
    if ($set !== null) $c = $set ?: null;
    return $c;
}
function kz_portal_editable(): bool { $c = kz_portal(); return !$c || in_array($c['doc_status'], array('mitei', 'modoshi'), true); }
/** この契約を開いてよいか（元請はすべて。下請は自分の契約と、自分が直接工事を出した契約）。 */
function kz_can_contract(int $cid): bool
{
    $p = kz_portal(); if (!$p) return true;
    if ($cid === (int)$p['id']) return true;
    $c = kz_get('contracts', $cid);
    return $c && (int)$c['parent_id'] === (int)$p['id'];
}
function kz_can_company(int $id): bool
{
    $p = kz_portal(); if (!$p) return true;
    if ($id === (int)$p['company_id']) return true;
    return (bool)kz_one('SELECT id FROM contracts WHERE parent_id = ? AND company_id = ?', array((int)$p['id'], $id));
}
function kz_portal_top(): void
{
    $c = kz_portal();
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(kz_u()) . '"><img src="kanzen-mascot.png" width="32" height="36" alt="Kurage"><span>安全書類の提出<small>' . h($c['cname']) . '（' . h(KZ_ORG_NAME) . ' の現場）</small></span></a></div></header><div class="wrap">';
    if (KZ_DEMO) echo '<div class="demo">これはデモの下請の入力画面です。架空の会社の見本で、あなた専用です。</div>';
}
function kz_portal_route(string $p): void
{
    $k = (string)($_GET['k'] ?? '');
    $c = preg_match('/^[a-f0-9]{32}$/', $k) ? kz_one('SELECT c.*, m.name cname, s.name sname, s.status sstatus FROM contracts c JOIN companies m ON m.id = c.company_id JOIN sites s ON s.id = c.site_id WHERE c.token = ?', array($k)) : null;
    if (!$c) { usleep(300000); http_response_code(404); kz_head('URL が違います｜' . KZ_NAME); echo '<div class="wrap"><div class="card" style="max-width:560px;margin:30px auto"><h1>この URL では開けません</h1><p>URL が途中で切れているか、元請が URL を作り直した可能性があります。元請の担当者に、新しい URL を聞いてください。</p></div></div></body></html>'; return; }
    kz_portal($c);
    $id = (int)($_GET['id'] ?? 0);
    switch ($p) {
        case 'company_edit': kz_page_company_edit($id); break;
        case 'contract_edit': kz_page_contract_edit($id); break;
        case 'worker_edit': kz_page_worker_edit($id); break;
        case 'crew_edit': kz_page_crew_edit($id); break;
        case 'row_edit': kz_page_row_edit((string)($_GET['t'] ?? ''), $id); break;
        case 'import': kz_page_import((int)($_GET['contract'] ?? 0)); break;
        case 'csv': kz_page_csv(); break;
        case 'print': kz_page_print(); break;
        default: kz_portal_home();
    }
}
/** 提出の前に確かめること（足りない欄）。止めはしない。 */
function kz_portal_checks(array $c): array
{
    $o = array(); $co = kz_get('companies', (int)$c['company_id']);
    if ($co['permit_no'] === '' && $co['permit_kind'] !== '許可なし') $o[] = '会社の建設業許可番号が空です（許可が無いときは「一般・特定」で「許可なし」を選ぶ）。';
    foreach (array('ins_health' => '健康保険', 'ins_pension' => '厚生年金保険', 'ins_employ' => '雇用保険') as $k => $t) if ($co[$k] === '') $o[] = '会社の' . $t . 'の加入状況が未確認です。';
    if ($c['chief_name'] === '') $o[] = '主任技術者が空です。';
    $crew = kz_crew((int)$c['id']);
    if (!$crew) $o[] = '作業員がまだいません。';
    foreach ($crew as $w) {
        $miss = array(); if ($w['birth'] === '') $miss[] = '生年月日'; if ($w['health_on'] === '') $miss[] = '健康診断日'; if ($w['ins_health'] === '' || $w['ins_pension'] === '' || $w['ins_employ'] === '') $miss[] = '社会保険';
        if ($miss) $o[] = $w['name'] . '：' . implode('・', $miss) . 'が空です。';
    }
    return $o;
}
function kz_portal_home(): void
{
    $c = kz_portal(); $msg = ''; $err = '';
    if (kz_post()) {
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度押してください。';
        elseif (($_POST['act'] ?? '') === 'submit' && kz_portal_editable()) {
            kz_update('contracts', (int)$c['id'], array('doc_status' => 'teishutsu', 'submitted_at' => kz_now()));
            $msg = '提出しました。元請が確かめます。直したいことが出てきたら、元請に差し戻してもらってください。';
            $c = kz_one('SELECT c.*, m.name cname, s.name sname FROM contracts c JOIN companies m ON m.id = c.company_id JOIN sites s ON s.id = c.site_id WHERE c.id = ?', array((int)$c['id'])); kz_portal($c);
        }
    }
    $s = kz_site((int)$c['site_id']); $prime = kz_prime(); $checks = kz_portal_checks($c);
    kz_head('安全書類の提出｜' . $c['cname']); kz_top('');
    echo kz_msgs($msg, $err) . '<div class="card"><div class="bar"><h1 style="margin:0">安全書類の提出</h1>' . kz_status_tag($c['doc_status']) . '</div>'
       . '<dl class="meta" style="margin-top:8px"><dt>現場</dt><dd><b>' . h($s['name']) . '</b>（' . h($s['place']) . '）</dd><dt>工期</dt><dd>' . h($s['start_on']) . '〜' . h($s['end_on']) . '</dd><dt>元請</dt><dd>' . h($prime['name'] ?? KZ_ORG_NAME) . '</dd><dt>御社</dt><dd>' . h($c['cname']) . '（' . kz_tier($c) . '次）</dd>'
       . ($s['doc_place'] ? '<dt>再下請負通知書の提出場所</dt><dd>' . h($s['doc_place']) . '</dd>' : '') . '</dl>';
    if ($c['doc_status'] === 'modoshi') echo '<div class="err"><b>元請から差し戻されました。</b>理由：' . h($c['return_note']) . '<br>直してから、もう一度「提出する」を押してください。</div>';
    if ($c['doc_status'] === 'teishutsu') echo '<div class="info">提出済みです（' . h($c['submitted_at']) . '）。元請が確かめています。この間は直せません。</div>';
    if ($c['doc_status'] === 'uketsuke') echo '<div class="ok-msg">元請が受け付けました（' . h($c['accepted_at']) . '）。変更があるときは、元請に連絡して差し戻してもらってください。</div>';
    echo '<p class="mut">この画面の URL は御社専用です。ほかの人に渡さないでください。入れた内容は元請の台帳に入り、施工体制台帳・作業員名簿などの書類に使われます。作業員の住所・電話・家族の連絡先は、緊急のときのために元請が見られます。</p></div>';
    echo kz_contract_body($c);
    if (kz_portal_editable()) {
        echo '<div class="card"><h2>提出する</h2>';
        if ($checks) echo '<div class="note"><b>空の欄があります（このまま提出もできます）。</b><br>' . implode('<br>', array_map('h', $checks)) . '</div>';
        echo '<form method="post">' . kz_csrf() . '<button class="btn" name="act" value="submit" onclick="return confirm(\'提出します。提出したあとは、元請が差し戻すまで直せません。よいですか？\')">元請に提出する</button></form></div>';
    }
    echo '<div class="card"><h2>御社の書類を印刷する</h2><p>';
    foreach (array('meibo' => '作業員名簿', 'saishita' => '再下請負通知書', 'sharyo' => '工事・通勤用車両届', 'kikai' => '持込機械等使用届') as $f => $t) echo '<a class="btn gray sm" target="_blank" href="' . h(kz_u('print', array('f' => $f, 'contract' => $c['id']))) . '">' . h($t) . '</a> ';
    echo '</p></div>';
    kz_foot();
}
