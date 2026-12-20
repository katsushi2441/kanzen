<?php
/**
 * Kurage 安全書類台帳 — 制度の決まりと書類の一覧（e-Gov 法令API と全建の書籍案内で確かめたことだけを持つ。tests/verify_egov.py が条文と突き合わせる）。
 * 数・期限を変えるときは、条文を確かめてから data/NOTICE.md の版も直す。
 * MIT License / (c) 株式会社エクスブリッジ
 */

/* ---------- 出どころ ---------- */
const KZ_EGOV_KISOKU_URL = 'https://laws.e-gov.go.jp/law/324M50004000014';   // 建設業法施行規則
const KZ_EGOV_KISOKU_VER = '324M50004000014_20261001_508M60000800082';
const KZ_EGOV_HOU_URL = 'https://laws.e-gov.go.jp/law/324AC0000000100';      // 建設業法
const KZ_EGOV_HOU_VER = '324AC0000000100_20261218_508AC0000000098';
const KZ_EGOV_REI_URL = 'https://laws.e-gov.go.jp/law/331CO0000000273';      // 建設業法施行令
const KZ_EGOV_REI_VER = '331CO0000000273_20260401_507CO0000000412';
const KZ_EGOV_NYUSATSU_URL = 'https://laws.e-gov.go.jp/law/412AC0000000127'; // 公共工事の入札及び契約の適正化の促進に関する法律
const KZ_EGOV_ANEI_URL = 'https://laws.e-gov.go.jp/law/347M50002000032';     // 労働安全衛生規則
const KZ_ZENKEN_BOOK_URL = 'https://www.zenken-net.or.jp/book/book_d.php?id=176';
const KZ_ZENKEN_VER = '全建統一様式 改訂6版（令和6年10月）';

/* ---------- 法令で確かめた数 ---------- */
const KZ_TAICHO_YEN = 50000000;          // 施工体制台帳を作る下請代金の総額（建設業法施行令第7条の4 本文）
const KZ_TAICHO_YEN_KENCHIKU = 80000000; // 同ただし書（発注者から直接請け負った工事が建築一式工事のとき）
const KZ_PERMIT_YEARS = 5;               // 建設業許可は5年ごとに更新（建設業法第3条第3項）
const KZ_HEALTH_DAYS_LAW = 365;          // 定期健康診断は1年以内ごとに1回（労働安全衛生規則第44条第1項）

/** 施工体制台帳が要る場合（条文を短くしたもの）。 */
function kz_taicho_rules(): array
{
    return array(
        array('what' => '施工体制台帳・施工体系図を作る', 'rule' => '特定建設業者が発注者から直接請け負い、下請代金の総額が5,000万円以上（建築一式工事は8,000万円以上）になるとき', 'basis' => '建設業法第24条の8第1項・第4項、施行令第7条の4'),
        array('what' => '公共工事のとき', 'rule' => '下請契約を結んだら、金額にかかわらず作る（「特定建設業者」は「建設業者」と読み替え）。台帳の写しを発注者に出し、施工体系図は工事関係者と公衆が見やすい場所に掲げる', 'basis' => '入札契約適正化法第15条'),
        array('what' => '再下請負通知', 'rule' => '台帳を作る工事の下請負人が、さらに他の建設業を営む者に請け負わせたとき、その都度、遅滞なく作成建設業者に通知する', 'basis' => '建設業法第24条の8第2項、施行規則第14条の4'),
        array('what' => '下請負人への通知', 'rule' => '作成建設業者に当たることになったら、遅滞なく、下請負人に「作成建設業者の商号」と「再下請負通知が要ること・書類を出す場所」を書面で知らせ、現場の見やすい場所に掲げる', 'basis' => '施行規則第14条の3'),
        array('what' => '備え置く期間', 'rule' => '目的物の引渡しまで（請負契約の債権債務が消えたときは、そのときまで）', 'basis' => '施行規則第14条の7'),
    );
}

/* ---------- 書類（印刷） ---------- */
/**
 * 印刷できる書類。zenken は全建統一様式（改訂6版・令和6年10月）の様式番号と名称で、全建の書籍案内（KZ_ZENKEN_BOOK_URL）で確かめた。
 * 書式（欄の並び）は独自。全建の様式の欄と1つずつ突き合わせてはいない（README・data/NOTICE.md）。
 * scope: site＝現場ごと / contract＝下請の契約ごと / worker＝作業員ごと / date＝現場と日付 / row＝記録1件
 */
function kz_forms(): array
{
    return array(
        'tsuchi'   => array('name' => '施工体制台帳作成建設工事の通知', 'zenken' => '様式第2号', 'basis' => '施行規則第14条の3', 'scope' => 'site', 'size' => 'A4 portrait'),
        'taicho'   => array('name' => '施工体制台帳', 'zenken' => '様式第3号', 'basis' => '施行規則第14条の2', 'scope' => 'site', 'size' => 'A4 portrait'),
        'hensei'   => array('name' => '下請負業者編成表', 'zenken' => '様式第1号－乙', 'basis' => '', 'scope' => 'site', 'size' => 'A4 landscape'),
        'saishita' => array('name' => '再下請負通知書', 'zenken' => '様式第1号－甲', 'basis' => '施行規則第14条の4', 'scope' => 'contract', 'size' => 'A4 portrait'),
        'taikeizu' => array('name' => '施工体系図', 'zenken' => '様式第4号（工事作業所災害防止協議会兼施工体系図）', 'basis' => '施行規則第14条の6', 'scope' => 'site', 'size' => 'A4 landscape'),
        'meibo'    => array('name' => '作業員名簿', 'zenken' => '様式第5号', 'basis' => '施行規則第14条の2第1項第4号チ', 'scope' => 'contract', 'size' => 'A4 landscape'),
        'kyoiku'   => array('name' => '新規入場時等教育実施報告書', 'zenken' => '様式第7号', 'basis' => '', 'scope' => 'date', 'size' => 'A4 portrait'),
        'chosa'    => array('name' => '新規入場者調査票', 'zenken' => '参考様式第3号', 'basis' => '', 'scope' => 'worker', 'size' => 'A4 portrait'),
        'kikai'    => array('name' => '持込機械等使用届', 'zenken' => '様式第9号・参考様式第5号', 'basis' => '', 'scope' => 'contract', 'size' => 'A4 landscape'),
        'sharyo'   => array('name' => '工事・通勤用車両届', 'zenken' => '参考様式第7号', 'basis' => '', 'scope' => 'contract', 'size' => 'A4 landscape'),
        'kaki'     => array('name' => '火気使用願', 'zenken' => '参考様式第8号', 'basis' => '', 'scope' => 'row', 'size' => 'A4 portrait'),
        'ky'       => array('name' => 'KY活動表（危険予知活動）', 'zenken' => '', 'basis' => '', 'scope' => 'row', 'size' => 'A4 portrait'),
        'hiyari'   => array('name' => 'ヒヤリハット報告書', 'zenken' => '', 'basis' => '', 'scope' => 'row', 'size' => 'A4 portrait'),
    );
}

/* ---------- 選ぶ欄 ---------- */
function kz_ins_company(): array { return array('' => '（未確認）', '加入' => '加入', '未加入' => '未加入', '適用除外' => '適用除外'); }
function kz_ins_health(): array { return array('' => '（未確認）', '健康保険' => '健康保険（協会けんぽ・健保組合）', '建設国保' => '国民健康保険組合（建設国保など）', '国民健康保険' => '国民健康保険', '適用除外' => '適用除外', '未加入' => '未加入'); }
function kz_ins_pension(): array { return array('' => '（未確認）', '厚生年金' => '厚生年金', '国民年金' => '国民年金', '受給者' => '年金受給者', '未加入' => '未加入'); }
function kz_ins_employ(): array { return array('' => '（未確認）', '被保険者' => '雇用保険の被保険者', '日雇特例' => '日雇特例被保険者', '適用除外' => '適用除外（事業主・役員など）', '未加入' => '未加入'); }
function kz_yesno(): array { return array('' => '（未確認）', '有' => '有', '無' => '無'); }
function kz_blood(): array { return array('' => '', 'A' => 'A', 'B' => 'B', 'O' => 'O', 'AB' => 'AB'); }
function kz_rh(): array { return array('' => '', '+' => 'Rh+', '-' => 'Rh-'); }
function kz_qual_kinds(): array { return array('免許' => '免許', '技能講習' => '技能講習', '特別教育' => '特別教育', '資格' => '資格・検定', '職長教育' => '職長・安全衛生責任者教育', 'その他' => 'その他'); }
function kz_doc_status(): array { return array('mitei' => '未提出', 'teishutsu' => '提出済み（確認待ち）', 'modoshi' => '差し戻し', 'uketsuke' => '受け付けた'); }
function kz_chief_kinds(): array { return array('' => '', '主任技術者' => '主任技術者', '監理技術者' => '監理技術者'); }
function kz_hiyari_kinds(): array { return array('' => '', '墜落・転落' => '墜落・転落', '転倒' => '転倒', '激突' => '激突', '飛来・落下' => '飛来・落下', '崩壊・倒壊' => '崩壊・倒壊', '激突され' => '激突され', 'はさまれ・巻き込まれ' => 'はさまれ・巻き込まれ', '切れ・こすれ' => '切れ・こすれ', '感電' => '感電', '火災' => '火災', '交通事故' => '交通事故', '動作の反動・無理な動作' => '動作の反動・無理な動作', 'その他' => 'その他'); }
function kz_fire_kinds(): array { return array('溶接' => '溶接', '溶断' => '溶断', 'ガスバーナー' => 'ガスバーナー', 'グラインダー' => 'グラインダー（火花）', '電熱器具' => '電熱器具', 'ジェットヒーター' => 'ジェットヒーター・暖房', 'その他' => 'その他'); }
function kz_machine_kinds(): array { return array('建機' => '移動式クレーン・車両系建設機械等', '電動' => '電動工具・電気溶接機等'); }
function kz_vehicle_kinds(): array { return array('工事' => '工事用', '通勤' => '通勤用'); }
