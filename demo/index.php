<?php
// デモのトップ：Kurage 法定点検台帳（建物・設備）の説明。台帳の画面は khoutei.php
$base = is_file(__DIR__ . '/khoutei_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);   // 手元の試験ではリンクで置くので、開いた場所の表を読む
require $base . '/khoutei_seido.php';
$url = 'https://proto.exbridge.jp/khoutei/';
$kapp = '72da437104c8ba49';
$title = '法定点検の台帳システム｜建物・設備の定期点検の予定と記録・報告の期限（Kurage 法定点検台帳）';
$desc = '建物と設備の法定点検（建築基準法 第12条の定期調査・検査、自家用電気工作物、受水槽、建築物衛生法、消防用設備等、浄化槽、フォークリフトの特定自主検査、クレーン、局所排気装置など）を台帳で管理するシステムのデモです。拠点・設備ごとに点検の予定を立て、次の期限・期限切れ・年間の予定・報告がまだの点検を一覧に出し、業者ごとの来月の依頼の下書きまで画面に出します。印刷と CSV の入出力つき。';
$share = '【Kurage 法定点検台帳】建物・設備の法定点検の予定と記録、期限切れ、報告がまだの点検、業者への依頼の下書きを1つの台帳に。周期は e-Gov で確かめた条文の値だけ。';
$K = kh_kinds();
$L = kh_laws();
$faq = array(
    array('どの法定点検を管理できますか？', '建築基準法 第12条の特定建築物の定期調査と、昇降機・建築設備・防火設備の定期検査、電気事業法の保安規程による自家用電気工作物の点検、水道法の簡易専用水道（受水槽）の清掃と検査、建築物衛生法の空気環境の測定・貯水槽の清掃・排水設備の掃除・大掃除・ねずみ等の防除、消防法 第17条の3の3の消防用設備等の点検、浄化槽法の保守点検・清掃・法定検査、安衛則のフォークリフトと車両系建設機械の定期自主検査、クレーン・移動式クレーン・ゴンドラ・ボイラーの定期自主検査と検査証の有効期間、局所排気装置の定期自主検査、足場の点検です。ほかの点検も「その他」として周期を入れて管理できます。'),
    array('点検の周期はどう決めていますか？', '条文に周期が書いてあるもの（受水槽の清掃は毎年1回以上、空気環境の測定は2月以内ごとに1回、フォークリフトの年次は1年を超えない期間ごとに1回など）は、e-Gov 法令API で現行の版を取り、試験で条文の言葉と突き合わせた値を最初から入れています。建築基準法の定期調査・検査のように特定行政庁が時期を定めるもの、自家用電気工作物のように保安規程で決めるもの、消防用設備等のように告示で期間が定まるものは、会社で周期を入れます。条文の値も、会社の決まりに合わせて変えられます。'),
    array('消防署への点検結果報告書は作れますか？', '作りません。報告書の様式は消防庁長官が定めるもので（消防則 第31条の6第5項）、この台帳では扱いません。点検の記録と、報告した日、次の報告の目安（特定防火対象物は1年に1回、その他は3年に1回。消防則 第31条の6第3項）を一覧に出します。'),
    array('建築基準法 第12条の報告はどう管理しますか？', '定期調査・定期検査の記録ごとに、特定行政庁へ報告した日を入れます。報告した日が空いている記録を「報告がまだ」の一覧に出し、まとめて報告した日を入れられます。報告書そのもの（別記第36号の2様式など）は点検業者が作るものとして、この台帳では作りません。'),
    array('業者への点検の依頼はどうしますか？', '来月に期限が来る点検を業者ごとにまとめ、依頼のメールの下書きを画面に出します。下書きはコピーして、ふだんお使いのメールから送ってください。この台帳からメールは送りません。'),
    array('日常点検も記録できますか？', '日々の点検表は当社の「Kurage 点検」で付け、法定点検の予定・記録・報告はこの台帳で、と分けて使う作りです。この台帳は年に数回から月に1回ほどの法定の点検と、その報告・記録の保存を受け持ちます。'),
    array('点検の報告書や写真を残せますか？', '点検の記録ごとに、業者の報告書の PDF や写真（JPEG・PNG）を付けられます。設備の台帳にも、銘板の写真や図面の PDF を付けられます。ファイルは自社のサーバーに置き、外部のクラウドサービスへは送りません。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 法定点検台帳（建物・設備）', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）',
          'url' => $url, 'image' => $url . 'khoutei-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(
        array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'),
        array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 法定点検台帳（建物・設備）', 'item' => $url))),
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
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>khoutei-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>khoutei-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#2a5d8f;--bd:#1d4469;--ink:#18202a;--mut:#5a6572;--line:#dbe3ec;--paper:#f5f8fb}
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
.eyebrow{display:inline-block;background:#e4edf6;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #c9d3de}
.pshare .btn.xb{background:#18202a;color:#fff;border-color:#18202a}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(24,32,42,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c3540}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e4edf6;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#edf2f8}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c3540}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
[hidden]{display:none!important}
@media(max-width:760px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:170px}}
</style><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 法定点検台帳（建物・設備）</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">ビル・工場の法定点検の予定と記録に</span>
    <h1>法定点検の期限も、報告がまだの点検も、1つの台帳で追う。</h1>
    <p class="lead">拠点と設備を登録し、設備の種類に当てはまる法定点検を予定に足すと、次の期限、期限切れと間近の点検、月ごとの年間の予定が並びます。点検の結果と業者の報告書を記録に残し、特定行政庁や消防署への報告がまだのものを一覧にし、来月の点検を業者ごとにまとめて依頼の下書きを出します。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-khoutei'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-khoutei') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="khoutei.php">デモを開く</a></div>
    <p class="hint">デモには、架空の中規模ビルと工場の見本（受水槽・エレベーター・キュービクル・消防用設備等・フォークリフト2台・局所排気装置・浄化槽・天井クレーン、点検業者8社、期限切れと報告がまだの例）が入っています。あなた専用で、2日で消えます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage-mascot-cutout.png" width="240" height="240" alt="Kurage のマスコット">
</div>

<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">拠点・設備の台帳</span><h3>どこに、どの設備が</h3><p>ビル・工場などの拠点ごとに設備を登録し、メーカー・型式・設置日・管理番号、銘板の写真や図面の PDF を残します。設備は CSV で取り込めます。</p></div>
  <div class="card"><span class="tag">法定点検の決まり</span><h3>条文で確かめた周期</h3><p>設備の種類を選ぶと、当てはまる法定点検の候補が出ます。条文に周期があるものは最初から入り、特定行政庁や保安規程で決まるものは会社で周期を入れます。</p></div>
  <div class="card"><span class="tag">期限の一覧</span><h3>期限切れと間近の点検</h3><p>前回の点検の日から次の期限を出し、期限切れ・30日以内・指摘が直っていないものを一覧にします。検査証の有効期限や検査標章も同じ一覧で追えます。</p></div>
  <div class="card"><span class="tag">年間の予定</span><h3>月ごとの点検の表</h3><p>拠点ごと・年ごとに、どの月にどの点検が来るかを表にします。A4横で印刷でき、CSV でも書き出せます。</p></div>
  <div class="card"><span class="tag">報告</span><h3>報告がまだの点検</h3><p>建築基準法 第12条の定期調査・検査は記録ごとに、消防用設備等は拠点ごとに前回の報告から、報告がまだのものを出します。報告した日はまとめて入れられます。</p></div>
  <div class="card"><span class="tag">業者への依頼・AI</span><h3>来月の依頼の下書き</h3><p>来月に期限が来る点検を業者ごとにまとめ、依頼のメールの下書きを画面に出します（送信はしません）。Claude などから読む MCP の窓口は読むだけです。</p></div>
</div></section>

<section><h2>条文に周期がある点検（e-Gov で確かめた値）</h2>
<div class="scroll-x"><table><tr><th>点検</th><th>周期</th><th>記録の保存</th><th>根拠</th></tr>
<?php foreach ($K as $k): if (empty($k['every'])) continue; ?><tr><td><?= e($k['name']) ?></td><td><?= e(kh_every_label($k['every'])) ?><?= !empty($k['yearly']) ? '（毎年1回）' : '' ?>ごと</td><td><?= !empty($k['keep']) ? (int)$k['keep'] . '年' : '—' ?></td><td><?= e($k['basis']) ?></td></tr>
<?php endforeach; ?></table></div>
<p class="hint">e-Gov 法令API で各法令の現行の版を取り、周期・保存年数・報告先を試験で条文の言葉と突き合わせています。</p>
</section>

<section><h2>会社で周期を入れる点検</h2>
<div class="scroll-x"><table><tr><th>点検</th><th>決め方</th><th>根拠</th></tr>
<?php foreach ($K as $key => $k): if (!empty($k['every']) || empty($k['law'])) continue; ?><tr><td><?= e($k['name']) ?></td><td><?= e($k['every_note']) ?></td><td><?= e($k['basis']) ?></td></tr>
<?php endforeach; ?></table></div>
<p class="hint">表示はどれも目安です。最終判断は建物の管理者・点検業者・所管の行政（特定行政庁・消防署・保健所・労働基準監督署など）が行います。</p>
</section>

<section><h2>使い方</h2><div class="steps">
  <div class="card"><h3>拠点・設備・業者を入れる</h3><p>拠点と設備（CSV でも）、点検を頼んでいる業者を登録します。設備の画面から、当てはまる法定点検を予定に足します。</p></div>
  <div class="card"><h3>点検の結果を記録する</h3><p>点検の日・業者・結果・指摘と是正、報告した日を入れ、業者の報告書の PDF や写真を付けます。</p></div>
  <div class="card"><h3>期限と報告を追う</h3><p>期限の一覧と年間の予定で次の点検を追い、来月の依頼の下書きを業者に送り、報告がまだのものを片づけます。</p></div>
</div></section>

<section><h2>できないこと</h2><div class="grid2">
  <div class="card rule"><h3>点検の要否や合否は判定しません</h3><p>どの設備が法定点検の対象になるか、点検の結果が良いかどうかは、管理者・点検業者・所管の行政が判断します。台帳の候補と期限は目安です。</p></div>
  <div class="card rule"><h3>報告書の作成と提出はしません</h3><p>特定行政庁への定期報告書や、消防署への点検結果報告書の様式は作りません。報告がまだの点検を一覧にし、報告した日を記録します。印刷する記録簿は独自の書式です。</p></div>
</div></section>

<section><h2>よくあるご質問</h2>
<?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details>
<?php endforeach; ?>
</section>

<section><div class="card" style="text-align:center"><h2 style="margin-bottom:6px">自社の建物・工場で使いたい方へ</h2>
<p>PHP が動く社内のサーバーやレンタルサーバーに置くだけで動くシステムです。ソースコードごとお渡しするので、月額はかかりません。今お使いの設備の一覧（Excel など）の取り込みや、設置までご相談いただけます。日々の点検表は <a href="https://proto.exbridge.jp/ktenken/">Kurage 点検</a> と組み合わせて使えます。</p>
<p class="btns" style="justify-content:center;margin-top:12px"><?php if ($kapp !== ''): ?><a class="btn" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=khoutei-demo">導入版を見る</a><?php endif; ?><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=khoutei-demo&amp;subject=<?= rawurlencode('「Kurage 法定点検台帳（建物・設備）」の導入について') ?>#form">導入について相談する</a></p></div></section>
</main>
<footer><a href="https://proto.exbridge.jp/">デモ一覧</a>　｜　<a href="https://exbridge.jp/">株式会社エクスブリッジ</a>
<p style="margin:6px 0">これはデモです。デモの会社・建物・業者・点検の結果は架空の見本です。</p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script></footer>
<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=b.dataset.copy,ok=b.parentNode.querySelector(".ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();done()}}});</script>
</body></html>
