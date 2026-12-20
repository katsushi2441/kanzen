<?php
// デモのトップ：Kurage 安全書類台帳 の説明。台帳の画面は kanzen.php（名前は仮。公開の前に名前と URL を決める）
$base = is_file(__DIR__ . '/kanzen_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);   // 手元の試験ではリンクで置くので、開いた場所の表を読む
require $base . '/kanzen_seido.php';
$url = 'https://proto.exbridge.jp/kanzen/';   // 仮。デプロイのときに決めた名前に直す
$kapp = '';   // kappstore の商品ID（出品したら入れる）
$title = 'グリーンファイル（安全書類）の台帳システム｜施工体制台帳・作業員名簿・再下請負通知書（Kurage 安全書類台帳）';
$desc = '建設工事の安全書類（グリーンファイル）を台帳で管理するシステムのデモです。現場ごとに下請を次数つきで登録し、施工体制台帳・再下請負通知書・施工体系図・作業員名簿・新規入場者調査票・持込機械等使用届・工事通勤用車両届・火気使用願を印刷。下請は会社ごとの URL から作業員を入力し、元請が受け付けます。建設業許可・健康診断・資格の期限、社会保険の未加入、KY活動とヒヤリハットの記録まで。';
$share = '【Kurage 安全書類台帳】グリーンファイル（施工体制台帳・作業員名簿・再下請負通知書・施工体系図）を台帳から印刷。下請は専用の URL から入力、元請が受け付け。期限と社会保険の点検、KY活動・ヒヤリハットの記録も。';
$faq = array(
    array('施工体制台帳はどんなときに作りますか？', '特定建設業者が発注者から直接請け負った工事で、下請契約の請負代金の総額が5,000万円以上（建築一式工事は8,000万円以上）になるときです（建設業法第24条の8第1項・施行令第7条の4）。公共工事では、下請契約を結んだら金額にかかわらず作り、写しを発注者に出します（入札契約適正化法第15条）。このシステムは1次の下請代金の合計から目安を出しますが、最終判断は人が行います。'),
    array('施工体制台帳に書くことは決まっていますか？', '建設業法施行規則第14条の2に決まっています。元請の許可業種と健康保険等の加入状況、工事の名称・内容・工期、発注者との契約、監督員・現場代理人・技術者、下請負人ごとの商号・許可番号・加入状況・工事の内容と工期・技術者、工事に従事する者の氏名・生年月日・年齢・職種・社会保険・中退共の被共済者か・安全衛生の教育・資格などです。このシステムの印刷は、この記載事項に沿って作っています。'),
    array('全建統一様式で印刷できますか？', '全建統一様式（一般社団法人 全国建設業協会・改訂6版・令和6年10月）は、全建が書籍として頒布している様式です。このシステムの印刷は、全建統一様式の書類の名称と番号（施工体制台帳＝様式第3号、作業員名簿＝様式第5号 など）に合わせ、法令の記載事項を満たすように作った独自の書式で、全建の様式の写しではありません。元請や発注者が様式を決めているときは、その様式に合わせた印刷をご相談ください。'),
    array('下請はどうやって入力しますか？', '元請が下請を登録すると、会社ごとに推測できない URL ができます。下請の担当者はその URL を開き、ログインなしで自分の会社・作業員・車両・持込機械・火気使用願、さらに下の再下請の会社を入力して「提出する」を押します。元請が内容を確かめて受け付けるか、理由を書いて差し戻します。'),
    array('CCUS（建設キャリアアップシステム）と連携しますか？', '連携しません。作業員ごとに CCUS 技能者ID、会社ごとに事業者ID を記録する欄があり、作業員名簿に印刷するだけです。CCUS への照会や就業履歴の登録はしません。'),
    array('期限と点検では何を見ますか？', '建設業許可の満了日（許可日から5年目の前日）、健康診断を受けた日から1年（初めは365日。設定で変えられます）、資格・免許の期限、会社と作業員の社会保険の未加入・未確認、下請の書類の未提出・差し戻し、新規入場者教育の記録が無い人、車両の自賠責保険・任意保険・車検の期限です。入れた日付から出した目安で、法令に合っているかの最終判断は人が行います。'),
    array('データはどこに置かれますか？', '自社のサーバーやレンタルサーバーに置いた PHP と SQLite のファイルに入ります。外部のクラウドサービスへは送りません（KY 活動の AI の下書きを社外の AI サービスにつないだときは、作業の内容と場所の文だけが送られます。AI は使わなくても動きます）。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 安全書類台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）',
          'url' => $url, 'image' => $url . 'kanzen-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(
        array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'),
        array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 安全書類台帳', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>kanzen-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>kanzen-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#1f6f43;--bd:#164f30;--ink:#18211c;--mut:#5c6861;--line:#dde5df;--paper:#f6f9f6}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}a{color:var(--bd)}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#e6f2ea;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #c9d3cc}
.pshare .btn.xb{background:#18211c;color:#fff;border-color:#18211c}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(24,33,28,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c3630}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e6f2ea;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#eef4f0}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c3630}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
[hidden]{display:none!important}
@media(max-width:760px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:170px}}
</style><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 安全書類台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">建設工事の安全書類（グリーンファイル）に</span>
    <h1>施工体制台帳も作業員名簿も、下請が入れた台帳から印刷する。</h1>
    <p class="lead">現場ごとに下請を次数つきで登録すると、会社ごとの入力画面の URL ができます。下請が自分で会社と作業員・車両・持込機械を入れて提出し、元請が確かめて受け付けたら、施工体制台帳・再下請負通知書・施工体系図・作業員名簿をそのまま印刷できます。建設業許可や健康診断の期限、社会保険の未加入も一覧で追えます。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-kanzen'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-kanzen') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="kanzen.php">デモを開く</a></div>
    <p class="hint">デモには、架空の建設会社の見本（現場2か所・下請は3次まで8社・作業員22人・車両・持込機械・KY活動・ヒヤリハット）が入っています。下請の入力画面も、下請の画面の URL から試せます（あなた専用で、2日で消えます）。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage-mascot-cutout.png" width="240" height="240" alt="Kurage のマスコット">
</div>

<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">施工体制</span><h3>下請の階層を次数つきで</h3><p>元請の現場の下に1次・2次・3次と下請をつなぎ、工事の内容・工期・契約日・現場代理人・主任技術者・安全衛生責任者・職長を記録します。</p></div>
  <div class="card"><span class="tag">作業員名簿</span><h3>作業員の台帳</h3><p>氏名・生年月日・血液型・職種・健康診断日・社会保険・建退共・資格／免許／技能講習／特別教育と期限・CCUS 技能者ID の欄。CSV で取り込み・書き出し。</p></div>
  <div class="card"><span class="tag">下請の入力</span><h3>会社ごとの URL から提出</h3><p>下請はログインなしで入力して提出。元請は受け付けるか、理由を書いて差し戻します。再下請の会社も下請自身が足せます。</p></div>
  <div class="card"><span class="tag">書類の印刷</span><h3>A4 縦・横で印刷</h3><p>施工体制台帳・施工体制台帳作成建設工事の通知・再下請負通知書・下請負業者編成表・施工体系図・作業員名簿・新規入場者調査票・新規入場時等教育実施報告書・持込機械等使用届・工事・通勤用車両届・火気使用願。</p></div>
  <div class="card"><span class="tag">期限と点検</span><h3>許可・健診・資格・保険</h3><p>建設業許可の満了日、健康診断から1年、資格の期限、社会保険の未加入・未確認、書類の未提出、新規入場者教育の記録が無い人、車両の保険と車検。CSV・印刷。</p></div>
  <div class="card"><span class="tag">KY・ヒヤリハット</span><h3>毎日の安全の記録</h3><p>KY活動（作業・危険・対策・写真）とヒヤリハット（型・原因・対策）を記録して印刷。KY の危険と対策は AI の下書き〔任意〕も使えます。Claude などから読む窓口（MCP）つき。</p></div>
</div></section>

<section><h2>施工体制台帳と条文</h2>
<div class="scroll-x"><table><tr><th>こと</th><th>決まり（短くしたもの）</th><th>根拠</th></tr>
<?php foreach (kz_taicho_rules() as $r): ?><tr><td><?= e($r['what']) ?></td><td><?= e($r['rule']) ?></td><td><?= e($r['basis']) ?></td></tr>
<?php endforeach; ?></table></div>
<p class="hint">条文は e-Gov 法令検索（<a href="<?= e(KZ_EGOV_KISOKU_URL) ?>" target="_blank" rel="noopener">建設業法施行規則</a>・<a href="<?= e(KZ_EGOV_HOU_URL) ?>" target="_blank" rel="noopener">建設業法</a>）で確かめて写しています。目安です。最終判断は人が行います。</p>
</section>

<section><h2>印刷できる書類</h2>
<div class="scroll-x"><table><tr><th>書類</th><th>全建統一様式での番号</th><th>用紙</th></tr>
<?php foreach (kz_forms() as $f): ?><tr><td><?= e($f['name']) ?></td><td><?= e($f['zenken'] ?: '（独自）') ?></td><td><?= e(str_replace(array('A4 portrait', 'A4 landscape'), array('A4 縦', 'A4 横'), $f['size'])) ?></td></tr>
<?php endforeach; ?></table></div>
<p class="hint">書式は、法令の記載事項と、全建統一様式（<?= e(KZ_ZENKEN_VER) ?>）の書類の名称・番号に合わせた独自のものです。全建統一様式の写しではありません。</p>
</section>

<section><h2>使い方</h2><div class="steps">
  <div class="card"><h3>現場と1次の下請を登録する</h3><p>工事名称・工期・発注者・技術者を入れ、1次の下請を足します。下請ごとに入力画面の URL ができます。</p></div>
  <div class="card"><h3>下請に URL を渡す</h3><p>下請が会社と作業員・車両・持込機械・再下請を入れて提出します。元請は中身を見て受け付けるか差し戻します。</p></div>
  <div class="card"><h3>書類を印刷し、期限を追う</h3><p>施工体制台帳・施工体系図・作業員名簿を印刷し、期限と点検の一覧で健診・資格・許可・保険を追います。</p></div>
</div></section>

<section><h2>できないこと</h2><div class="grid2">
  <div class="card rule"><h3>法令の判断はしません</h3><p>期限と点検は入れた日付から出した目安です。施工体制台帳が要るか、社会保険の加入が要るかなどの最終判断は人が行います。</p></div>
  <div class="card rule"><h3>CCUS とは連携しません</h3><p>建設キャリアアップシステムの ID は記録して名簿に出すだけで、照会や就業履歴の登録はしません。電子申請や発注者のシステムへの提出もしません。</p></div>
</div></section>

<section><h2>よくあるご質問</h2>
<?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details>
<?php endforeach; ?>
</section>

<section><div class="card" style="text-align:center"><h2 style="margin-bottom:6px">自社の現場で使いたい方へ</h2>
<p>PHP が動く社内のサーバーやレンタルサーバーに置くだけで動くシステムです。ソースコードごとお渡しするので、月額はかかりません。今お使いの作業員名簿（Excel など）の取り込み、元請・発注者が決めている様式に合わせた印刷、設置までご相談いただけます。建設業許可の期限は <a href="https://kurage.exbridge.jp/kkensetsu.php/">Kurage 建設業許可 期限管理</a> でも管理できます。</p>
<p class="btns" style="justify-content:center;margin-top:12px"><?php if ($kapp !== ''): ?><a class="btn" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=kanzen-demo">導入版を見る</a><?php endif; ?><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=kanzen-demo&amp;subject=<?= rawurlencode('「Kurage 安全書類台帳」の導入について') ?>#form">導入について相談する</a></p></div></section>
</main>
<footer><a href="https://proto.exbridge.jp/">デモ一覧</a>　｜　<a href="https://exbridge.jp/">株式会社エクスブリッジ</a>
<p style="margin:6px 0">これはデモです。デモの会社・現場・人名は架空の見本です。</p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script></footer>
<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=b.dataset.copy,ok=b.parentNode.querySelector(".ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();done()}}});</script>
</body></html>
