<?php
/**
 * デモの見本（訪問者ごとの置き場を作るときに1回だけ入れる）。
 * 会社・現場・人名・番号はすべて架空。許可番号・CCUS ID・電話番号は見本の値で、実在のものではない。
 * 日付は見本を開いた日から数える（期限が近い・過ぎたものが、いつ開いても出るように）。
 */
function kz_demo_seed_run(PDO $db): void
{
    $d = fn(string $rel) => date('Y-m-d', strtotime($rel));
    $co = fn(array $v) => kz_insert('companies', $v + array('address' => '○○県○○市（見本）', 'ins_health' => '加入', 'ins_pension' => '加入', 'ins_employ' => '加入', 'taikyo' => '有', 'note' => '見本の会社'));
    $prime = $co(array('is_prime' => 1, 'name' => 'くらげ建設株式会社（架空）', 'rep_name' => '海野 太郎', 'tel' => '000-000-0000', 'permit_no' => '○○県知事 許可（特-4）第00001号（見本）', 'permit_kind' => '特定', 'permit_trades' => '建築工事業、土木工事業', 'permit_date' => $d('-2 years'), 'ccus_id' => '', 'contact' => '工事部 波田'));
    $A = $co(array('name' => '海月躯体工業株式会社（架空）', 'rep_name' => '磯部 健', 'tel' => '000-000-0101', 'permit_no' => '○○県知事 許可（般-3）第00101号（見本）', 'permit_kind' => '一般', 'permit_trades' => 'とび・土工工事業、コンクリート工事業', 'permit_date' => $d('-3 years')));
    $A1 = $co(array('name' => 'くらげ鉄筋工業株式会社（架空）', 'rep_name' => '浜口 誠', 'tel' => '000-000-0102', 'permit_no' => '○○県知事 許可（般-1）第00102号（見本）', 'permit_kind' => '一般', 'permit_trades' => '鉄筋工事業', 'permit_date' => $d('-5 years +21 days')));
    $A1a = $co(array('name' => '見本圧接（架空）', 'rep_name' => '潮田 進', 'tel' => '000-000-0103', 'permit_kind' => '許可なし', 'ins_health' => '加入', 'ins_pension' => '加入', 'ins_employ' => '適用除外', 'taikyo' => '有', 'note' => '見本の会社（個人事業）'));
    $A2 = $co(array('name' => '有限会社くらげ型枠（架空）', 'rep_name' => '岬 剛', 'tel' => '000-000-0104', 'permit_no' => '○○県知事 許可（般-1）第00104号（見本）', 'permit_kind' => '一般', 'permit_trades' => '大工工事業', 'permit_date' => $d('-5 years -9 days')));
    $B = $co(array('name' => '海月電設株式会社（架空）', 'rep_name' => '沖田 光', 'tel' => '000-000-0201', 'permit_no' => '○○県知事 許可（般-4）第00201号（見本）', 'permit_kind' => '一般', 'permit_trades' => '電気工事業、電気通信工事業', 'permit_date' => $d('-1 year')));
    $C = $co(array('name' => 'くらげ設備工業株式会社（架空）', 'rep_name' => '浦川 修', 'tel' => '000-000-0301', 'permit_no' => '○○県知事 許可（般-2）第00301号（見本）', 'permit_kind' => '一般', 'permit_trades' => '管工事業', 'permit_date' => $d('-4 years')));
    $C1 = $co(array('name' => '海月ダクト（架空）', 'rep_name' => '汐見 勇', 'tel' => '000-000-0302', 'permit_no' => '', 'permit_kind' => '', 'ins_employ' => '未加入', 'taikyo' => '無'));
    $P = $co(array('name' => 'くらげ塗装株式会社（架空）', 'rep_name' => '湊 明', 'tel' => '000-000-0401', 'permit_no' => '○○県知事 許可（般-2）第00401号（見本）', 'permit_kind' => '一般', 'permit_trades' => '塗装工事業、防水工事業', 'permit_date' => $d('-2 years -100 days')));

    $s1 = kz_insert('sites', array('name' => '（仮称）くらげ町三丁目共同住宅新築工事（架空）', 'content' => '鉄筋コンクリート造5階建て共同住宅（見本）の新築', 'place' => '○○県○○市くらげ町三丁目（見本）', 'start_on' => $d('-3 months'), 'end_on' => $d('+9 months'), 'status' => '施工中',
        'client_name' => 'くらげ不動産株式会社（架空）', 'client_address' => '○○県○○市（見本）', 'contract_on' => $d('-4 months'), 'office' => '本店', 'office_address' => '○○県○○市（見本）', 'kenchiku' => 1, 'public_work' => 0, 'doc_place' => '現場事務所（2階）',
        'supervisor' => '見本 監督', 'supervisor_notice' => '契約書の定めによる（見本）', 'agent' => '波田 二郎', 'agent_notice' => '契約書の定めによる（見本）', 'chief_kind' => '監理技術者', 'chief_name' => '波田 二郎', 'chief_fulltime' => 1, 'chief_qual' => '1級建築施工管理技士・監理技術者資格者証（見本）',
        'assistant' => '', 'assistant_qual' => '', 'other_engineer' => '', 'other_work' => '', 'other_qual' => '', 'safety_head' => '波田 二郎', 'safety_sub' => '渚 三郎', 'note' => '見本の現場'));
    $s2 = kz_insert('sites', array('name' => 'くらげ市立図書館 外壁改修工事（架空）', 'content' => '外壁の塗装と防水の改修（見本）', 'place' => '○○県くらげ市（見本）', 'start_on' => $d('-1 month'), 'end_on' => $d('+2 months'), 'status' => '施工中',
        'client_name' => 'くらげ市（架空）', 'contract_on' => $d('-40 days'), 'office' => '本店', 'kenchiku' => 0, 'public_work' => 1, 'doc_place' => '現場事務所', 'agent' => '渚 三郎', 'chief_kind' => '主任技術者', 'chief_name' => '渚 三郎', 'chief_fulltime' => 0, 'chief_qual' => '2級建築施工管理技士（見本）', 'safety_head' => '渚 三郎', 'note' => '見本の現場（公共工事）'));

    $ct = function (int $site, int $company, ?int $parent, array $v, string $st, string $note = '') use ($d): int {
        return kz_insert('contracts', $v + array('site_id' => $site, 'company_id' => $company, 'parent_id' => $parent, 'token' => kz_token(), 'doc_status' => $st, 'return_note' => $note, 'contract_on' => $d('-80 days'), 'start_on' => $d('-70 days'), 'end_on' => $d('+6 months'), 'chief_fulltime' => 0, 'tokutei' => '無', 'foreign_work' => '無',
            'submitted_at' => $st !== 'mitei' ? kz_now() : null, 'accepted_at' => $st === 'uketsuke' ? kz_now() : null));
    };
    $cA = $ct($s1, $A, null, array('work_content' => '仮設・土工・躯体のコンクリート工事', 'trade' => 'とび・土工工事業', 'amount' => 48000000, 'agent' => '磯部 健', 'chief_name' => '磯部 健', 'chief_qual' => '1級土木施工管理技士（見本）', 'chief_fulltime' => 1, 'safety_resp' => '磯部 健', 'foreman' => '貝塚 大'), 'uketsuke');
    $cA1 = $ct($s1, $A1, $cA, array('work_content' => '鉄筋の加工・組立て', 'trade' => '鉄筋工事業', 'agent' => '浜口 誠', 'chief_name' => '浜口 誠', 'chief_qual' => '1級鉄筋施工技能士（見本）', 'safety_resp' => '浜口 誠', 'foreman' => '真砂 良', 'tokutei' => '有'), 'teishutsu');
    $cA1a = $ct($s1, $A1a, $cA1, array('work_content' => '鉄筋のガス圧接', 'trade' => '鉄筋工事業', 'chief_name' => '', 'safety_resp' => '潮田 進', 'foreman' => '潮田 進', 'start_on' => $d('-20 days'), 'end_on' => $d('+4 months')), 'mitei');
    $cA2 = $ct($s1, $A2, $cA, array('work_content' => '型枠の組立て・解体', 'trade' => '大工工事業', 'agent' => '岬 剛', 'chief_name' => '岬 剛', 'chief_qual' => '型枠施工技能士（見本）', 'safety_resp' => '岬 剛', 'foreman' => '藻谷 純', 'tokutei' => '有'), 'modoshi', '作業員2名（藻谷・貝原）の健康診断日が空です。入れてから出し直してください。');
    $cB = $ct($s1, $B, null, array('work_content' => '電気設備工事', 'trade' => '電気工事業', 'amount' => 21000000, 'agent' => '沖田 光', 'chief_name' => '沖田 光', 'chief_qual' => '第一種電気工事士・1級電気工事施工管理技士（見本）', 'safety_resp' => '沖田 光', 'foreman' => '珊瑚 匠', 'start_on' => $d('-30 days')), 'uketsuke');
    $cC = $ct($s1, $C, null, array('work_content' => '給排水衛生・空調設備工事', 'trade' => '管工事業', 'amount' => 18000000, 'agent' => '浦川 修', 'chief_name' => '浦川 修', 'chief_qual' => '1級管工事施工管理技士（見本）', 'safety_resp' => '浦川 修', 'foreman' => '島田 渉', 'start_on' => $d('-25 days')), 'teishutsu');
    $cC1 = $ct($s1, $C1, $cC, array('work_content' => '空調ダクトの取付け', 'trade' => '管工事業', 'chief_name' => '', 'safety_resp' => '汐見 勇', 'foreman' => '汐見 勇', 'start_on' => $d('-5 days')), 'mitei');
    $cP = $ct($s2, $P, null, array('work_content' => '外壁の塗装・防水', 'trade' => '塗装工事業', 'amount' => 9800000, 'agent' => '湊 明', 'chief_name' => '湊 明', 'chief_qual' => '1級塗装技能士（見本）', 'safety_resp' => '湊 明', 'foreman' => '湊 明', 'start_on' => $d('-25 days'), 'end_on' => $d('+2 months')), 'uketsuke');

    $n = 0;
    $wk = function (int $company, int $contract, string $name, string $kana, string $birth, string $blood, string $job, array $x, array $quals, string $entered, string $edu) use (&$n, $d): int {
        $n++;
        $id = kz_insert('workers', $x + array('company_id' => $company, 'name' => $name, 'kana' => $kana, 'birth' => $birth, 'blood' => $blood, 'rh' => '+', 'job' => $job, 'address' => '○○県○○市（見本）', 'phone' => sprintf('000-0000-%04d', $n), 'emergency' => '見本（家族）000-0000-' . sprintf('%04d', 5000 + $n),
            'hired_on' => $d('-' . (3 + $n % 9) . ' years'), 'exp_years' => 5 + $n % 17, 'health_on' => $d('-' . (40 + $n * 9) . ' days'), 'special_on' => '', 'special_kind' => '', 'ins_health' => '健康保険', 'ins_pension' => '厚生年金', 'ins_employ' => '被保険者', 'employ_no4' => sprintf('%04d', 1000 + $n * 7),
            'taikyo' => '有', 'chutaikyo' => '無', 'ccus_id' => sprintf('900000000000%02d', $n), 'foreman' => 0, 'safety_resp' => 0, 'foreigner' => '', 'note' => '見本の作業員'));
        foreach ($quals as $i => $q) kz_exec('INSERT INTO worker_quals (worker_id, kind, name, number, got_on, expires_on, sort) VALUES (?,?,?,?,?,?,?)', array($id, $q[0], $q[1], '', $q[3] ?? '', $q[2] ?? '', $i));
        kz_insert('crew', array('contract_id' => $contract, 'worker_id' => $id, 'entered_on' => $entered, 'edu_on' => $edu, 'edu_by' => $edu ? '渚 三郎' : '', 'edu_content' => $edu ? '現場の決まり・危険な場所・避難の経路・緊急の連絡先・作業の手順' : '', 'left_on' => ''));
        return $id;
    };
    $FH = array('特別教育', 'フルハーネス型墜落制止用器具を用いて行う作業'); $TM = array('技能講習', '玉掛け'); $SK = array('職長教育', '職長・安全衛生責任者教育');
    $e1 = $d('-68 days'); $e2 = $d('-28 days');
    $wA = array();
    $wA[] = $wk($A, $cA, '貝塚 大', 'カイヅカ ダイ', '1978-05-12', 'A', 'とび工', array('foreman' => 1, 'safety_resp' => 1), array($FH, $SK, array('技能講習', '足場の組立て等作業主任者'), $TM), $e1, $e1);
    $wA[] = $wk($A, $cA, '磯辺 翔', 'イソベ ショウ', '1990-11-03', 'O', 'とび工', array(), array($FH, $TM, array('技能講習', '小型移動式クレーン運転')), $e1, $e1);
    $wA[] = $wk($A, $cA, '浜辺 陸', 'ハマベ リク', '1999-02-20', 'B', '土工', array('health_on' => $d('-14 months')), array($FH, array('技能講習', '車両系建設機械（整地・運搬・積込み用及び掘削用）運転')), $e1, $e1);
    $wA[] = $wk($A, $cA, '沖野 誠司', 'オキノ セイジ', '1968-08-30', 'A', '土工', array('health_on' => $d('-350 days')), array($FH, array('免許', '大型自動車', $d('+15 days'))), $e1, $e1);
    $wA[] = $wk($A, $cA, '渦潮 海斗', 'ウズシオ カイト', '2003-04-09', 'AB', 'コンクリート工', array(), array($FH), $e2, $e2);
    $w = $wk($A1, $cA1, '真砂 良', 'マサゴ リョウ', '1975-01-15', 'O', '鉄筋工', array('foreman' => 1, 'safety_resp' => 1), array($SK, $TM, array('資格', '1級鉄筋施工技能士')), $e1, $e1);
    $wk($A1, $cA1, '珊瑚 一樹', 'サンゴ カズキ', '1988-07-07', 'A', '鉄筋工', array(), array($FH, $TM), $e1, $e1);
    $wk($A1, $cA1, '入江 拓', 'イリエ タク', '1995-12-01', 'B', '鉄筋工', array(), array($FH), $e1, $e1);
    $wk($A1, $cA1, '浅瀬 悠', 'アサセ ユウ', '2001-09-18', 'O', '鉄筋工', array(), array($FH, array('特別教育', '研削といしの取替え等の業務', $d('-10 days'))), $e2, $e2);
    $wk($A1a, $cA1a, '潮田 進', 'シオタ ススム', '1971-03-25', 'A', '圧接工', array('ins_health' => '建設国保', 'ins_pension' => '国民年金', 'ins_employ' => '適用除外', 'foreman' => 1, 'safety_resp' => 1), array(array('資格', '手動ガス圧接技量資格 2種', $d('+25 days')), array('技能講習', 'ガス溶接')), $d('-18 days'), $d('-18 days'));
    $wk($A2, $cA2, '藻谷 純', 'モタニ ジュン', '1983-06-11', 'B', '型枠大工', array('foreman' => 1, 'health_on' => ''), array($SK, $FH, array('技能講習', '型枠支保工の組立て等作業主任者')), $e1, $e1);
    $wk($A2, $cA2, '貝原 誠', 'カイハラ マコト', '1992-10-22', 'A', '型枠大工', array('health_on' => ''), array($FH), $e1, $e1);
    $wk($A2, $cA2, '岩礁 太一', 'ガンショウ タイチ', '1986-04-04', 'O', '型枠大工', array(), array($FH, array('特別教育', '丸のこ等取扱作業従事者')), $e1, $e1);
    $wB1 = $wk($B, $cB, '珊瑚 匠', 'サンゴ タクミ', '1980-02-14', 'A', '電工', array('foreman' => 1, 'safety_resp' => 1), array($SK, array('資格', '第一種電気工事士'), array('技能講習', '高所作業車運転')), $d('-29 days'), $d('-29 days'));
    $wk($B, $cB, '灯台 光輝', 'トウダイ コウキ', '1997-05-30', 'O', '電工', array(), array(array('資格', '第二種電気工事士'), array('特別教育', '低圧電気取扱業務'), $FH), $d('-29 days'), $d('-29 days'));
    $wk($B, $cB, '帆立 優', 'ホタテ ユウ', '2004-08-08', 'B', '電工見習い', array('ccus_id' => ''), array(array('特別教育', '低圧電気取扱業務')), $d('-10 days'), $d('-10 days'));
    $wC1 = $wk($C, $cC, '島田 渉', 'シマダ ワタル', '1979-12-24', 'A', '配管工', array('foreman' => 1, 'safety_resp' => 1), array($SK, array('技能講習', 'ガス溶接'), array('資格', '1級配管技能士')), $d('-24 days'), $d('-24 days'));
    $wk($C, $cC, '鳴門 輝', 'ナルト ヒカル', '1993-03-03', 'O', '配管工', array(), array($FH, array('特別教育', 'アーク溶接等の業務')), $d('-24 days'), $d('-24 days'));
    $wk($C1, $cC1, '汐見 勇', 'シオミ イサム', '1985-09-09', 'B', 'ダクト工', array('foreman' => 1, 'safety_resp' => 1, 'ins_employ' => '適用除外', 'taikyo' => '無'), array($FH), $d('-4 days'), '');
    $wk($C1, $cC1, '小波 健太', 'コナミ ケンタ', '2000-01-27', 'A', 'ダクト工', array('ins_employ' => '未加入', 'taikyo' => '無', 'ccus_id' => ''), array(), $d('-4 days'), '');
    $wk($P, $cP, '湊 明', 'ミナト アキラ', '1974-07-19', 'O', '塗装工', array('foreman' => 1, 'safety_resp' => 1), array($SK, array('技能講習', '有機溶剤作業主任者'), array('資格', '1級塗装技能士')), $d('-25 days'), $d('-25 days'));
    $wk($P, $cP, '岸辺 葵', 'キシベ アオイ', '1996-11-11', 'A', '塗装工', array('special_on' => $d('-5 months'), 'special_kind' => '有機溶剤'), array($FH, array('特別教育', 'ゴンドラの操作')), $d('-25 days'), $d('-25 days'));

    // 車両・持込機械・火気
    kz_insert('vehicles', array('contract_id' => $cA, 'kind' => '工事', 'plate' => '○○ 100 あ 00-01（見本）', 'car' => '4t ダンプ', 'owner' => '海月躯体工業（架空）', 'driver_id' => $wA[3], 'license' => '大型', 'jibai_until' => $d('+8 months'), 'nin_company' => '見本損保', 'nin_until' => $d('+10 days'), 'nin_cover' => '対人無制限・対物無制限', 'shaken_until' => $d('+8 months'), 'use_from' => $d('-60 days'), 'use_to' => $d('+5 months'), 'route' => '', 'note' => ''));
    kz_insert('vehicles', array('contract_id' => $cB, 'kind' => '通勤', 'plate' => '○○ 500 さ 00-02（見本）', 'car' => 'ライトバン', 'owner' => '海月電設（架空）', 'driver_id' => $wB1, 'license' => '普通', 'jibai_until' => $d('+1 year'), 'nin_company' => '見本損保', 'nin_until' => $d('+9 months'), 'nin_cover' => '対人無制限・対物無制限', 'shaken_until' => $d('+1 year'), 'use_from' => $d('-30 days'), 'use_to' => $d('+6 months'), 'route' => '国道○号 → 現場北側の第2駐車場（見本）', 'note' => ''));
    kz_insert('vehicles', array('contract_id' => $cC, 'kind' => '通勤', 'plate' => '○○ 300 た 00-03（見本）', 'car' => '軽トラック', 'owner' => '島田 渉', 'driver_id' => $wC1, 'license' => '普通', 'jibai_until' => $d('-3 days'), 'nin_company' => '見本共済', 'nin_until' => $d('+4 months'), 'nin_cover' => '対人無制限・対物1億円', 'shaken_until' => $d('-3 days'), 'use_from' => $d('-24 days'), 'use_to' => $d('+6 months'), 'route' => '第2駐車場（見本）', 'note' => ''));
    kz_insert('machines', array('contract_id' => $cA, 'kind' => '建機', 'name' => 'バックホウ', 'maker' => '見本重機', 'model' => '0.25m³ 級（見本）', 'serial' => 'BH-001', 'operator_id' => $wA[2], 'license' => '車両系建設機械運転技能講習', 'carry_on' => $d('-60 days'), 'out_on' => $d('+40 days'), 'inspected_on' => $d('-61 days'), 'inspector' => '貝塚 大', 'self_check_on' => $d('-5 months'), 'insurance' => '見本損保（動産総合）', 'note' => ''));
    kz_insert('machines', array('contract_id' => $cA1, 'kind' => '電動', 'name' => '鉄筋切断機', 'maker' => '見本工機', 'model' => 'D25 まで（見本）', 'serial' => 'RC-12', 'operator_id' => $w, 'license' => '', 'carry_on' => $d('-55 days'), 'out_on' => '', 'inspected_on' => $d('-56 days'), 'inspector' => '真砂 良', 'self_check_on' => '', 'insurance' => '', 'note' => ''));
    kz_insert('machines', array('contract_id' => $cB, 'kind' => '建機', 'name' => '高所作業車', 'maker' => '見本リース', 'model' => '作業床高さ 10m 級（見本）', 'serial' => 'AWP-7', 'operator_id' => $wB1, 'license' => '高所作業車運転技能講習', 'carry_on' => $d('-7 days'), 'out_on' => $d('+30 days'), 'inspected_on' => $d('-8 days'), 'inspector' => '珊瑚 匠', 'self_check_on' => $d('-3 months'), 'insurance' => '', 'note' => ''));
    kz_insert('fires', array('contract_id' => $cA1a, 'use_from' => $d('-3 days'), 'use_to' => $d('+20 days'), 'hours' => '8:30〜17:00', 'place' => '3階 スラブ上', 'work' => '柱・梁の鉄筋のガス圧接', 'fire_kind' => 'ガスバーナー', 'fire_resp' => '潮田 進', 'watcher' => '真砂 良', 'extinguisher' => '粉末消火器 2本・水バケツ', 'measures' => '下階への火花の養生、可燃物の片付け', 'approved_by' => '波田 二郎', 'approved_on' => $d('-4 days'), 'note' => ''));
    kz_insert('fires', array('contract_id' => $cC, 'use_from' => $d('+2 days'), 'use_to' => $d('+2 days'), 'hours' => '9:00〜15:00', 'place' => '1階 機械室', 'work' => '配管の溶接', 'fire_kind' => '溶接', 'fire_resp' => '島田 渉', 'watcher' => '鳴門 輝', 'extinguisher' => '粉末消火器 1本', 'measures' => 'スパッタシートで養生', 'approved_by' => '', 'approved_on' => '', 'note' => ''));

    // KY 活動・ヒヤリハット
    kz_insert('ky', array('site_id' => $s1, 'contract_id' => $cA1, 'held_on' => $d('today'), 'weather' => '晴れ', 'work' => '3階の柱・梁の鉄筋の組立て', 'place' => '3階 スラブ上（見本）', 'leader' => '真砂 良', 'members' => '真砂・珊瑚・入江・浅瀬', 'goal' => '開口部よし！ 親綱よし！',
        'hazards' => json_encode(array(array('hazard' => 'スラブの開口部の近くで後ろに下がり、開口部から落ちる', 'measure' => '開口部に手すりとふたをして、作業の前に確かめる'), array('hazard' => '鉄筋を担いで歩き、足元の鉄筋につまずいて転ぶ', 'measure' => '通路を決めて、端材を片付けてから運ぶ'), array('hazard' => '吊り荷の下に入り、落ちてきた鉄筋に当たる', 'measure' => '吊り荷の下に入らない。合図者を1人決める')), JSON_UNESCAPED_UNICODE), 'ai_used' => 0, 'photo' => '', 'note' => '見本の記録'));
    kz_insert('ky', array('site_id' => $s1, 'contract_id' => $cB, 'held_on' => $d('-1 day'), 'weather' => 'くもり', 'work' => '2階の天井の配線', 'place' => '2階 住戸内（見本）', 'leader' => '珊瑚 匠', 'members' => '珊瑚・灯台・帆立', 'goal' => '脚立の天板に乗らない',
        'hazards' => json_encode(array(array('hazard' => '脚立の天板に乗って作業し、バランスを崩して落ちる', 'measure' => '天板に乗らない。高さが足りなければ可搬式作業台を使う'), array('hazard' => '活線に触れて感電する', 'measure' => '作業の前にブレーカーを切り、検電器で確かめる')), JSON_UNESCAPED_UNICODE), 'ai_used' => 0, 'photo' => '', 'note' => '見本の記録'));
    kz_insert('hiyari', array('site_id' => $s1, 'contract_id' => $cA, 'happened_on' => $d('-6 days'), 'hour' => '10:20', 'place' => '北側の搬入口（見本）', 'person' => '浜辺 陸', 'kind' => '激突され', 'work' => 'バックホウの誘導', 'what' => 'バックホウが旋回したとき、後ろにいた作業員にバケットが近づき、あと少しで当たるところだった。', 'cause' => '旋回の範囲に立入禁止の表示が無く、誘導者が死角にいた。', 'measure' => '旋回の範囲をコーンとバーで囲い、誘導者はオペレーターから見える位置に立つ。', 'reported_by' => '貝塚 大', 'photo' => '', 'note' => '見本の記録'));
    kz_insert('hiyari', array('site_id' => $s1, 'contract_id' => $cA2, 'happened_on' => $d('-2 days'), 'hour' => '14:05', 'place' => '2階 外周（見本）', 'person' => '岩礁 太一', 'kind' => '飛来・落下', 'work' => '型枠の解体', 'what' => '外した桟木を手すりに立てかけたところ、風で外側に倒れ、下の通路に落ちかけた。', 'cause' => '仮置きの場所を決めておらず、幅木の無いところに立てかけた。', 'measure' => '仮置きの場所を内側に決め、外周には幅木とネットを付ける。', 'reported_by' => '藻谷 純', 'photo' => '', 'note' => '見本の記録'));
    kz_set('demo_seeded', kz_now());
}
