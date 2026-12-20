<?php
/**
 * 論理の試験（画面を開かずに関数を呼ぶ）。  php tests/logic_cli.php
 * データは outputs/test_logic/（毎回作り直す）。周期・期限・一度だけの検査・会社の周期の注意・報告（建築基準法 第12条と消防）・年間の予定・業者への依頼・CSV・MCP を確かめ、
 * 最後に「php tests/logic_cli.php demo」を別に動かして、デモの見本が思ったとおりに出るかを確かめる。
 */
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(function (int $no, string $msg, string $file, int $line) { if (str_starts_with($msg, 'Cannot modify header') || str_contains($msg, 'headers already sent')) return true; throw new ErrorException($msg . ' (' . basename($file) . ':' . $line . ')', 0, $no, $file, $line); });
$root = dirname(__DIR__);
$demo = ($argv[1] ?? '') === 'demo';
$dir = $root . '/outputs/test_logic' . ($demo ? '_demo' : '');
if (is_dir($dir)) exec('rm -rf ' . escapeshellarg($dir));
mkdir($dir, 0700, true);
define('KH_DATA_DIR', $dir);
define('KH_PASS', 'x');
define('KH_ORG_NAME', '試験ビル管理');
require $root . '/public/khoutei.php';

$n = 0; $bad = array();
function ok(string $what, $got, $want): void
{
    global $n, $bad; $n++;
    $g = $got === $want;
    echo ($g ? '  OK  ' : '  NG  ') . $what . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ($g ? '' : '（答え ' . json_encode($want, JSON_UNESCAPED_UNICODE) . '）') . "\n";
    if (!$g) $bad[] = $what;
}
$M = fn(int $m, int $d = 0) => date('Y-m-d', strtotime(kh_add_months(kh_today(), $m) . ' ' . ($d >= 0 ? '+' : '') . $d . ' days'));
function fin(): void { global $n, $bad; echo "\n確かめた数: {$n}  違い: " . ($bad ? implode('・', $bad) : 'なし') . "\n"; exit($bad ? 1 : 0); }

if ($demo) {
    echo "■ デモの見本\n";
    require $root . '/demo/demo_seed/seed.php';
    kh_demo_seed_run(kh_db());
    ok('拠点は2つ（ビル1棟・工場1か所）', count(kh_all('SELECT id FROM sites')), 2);
    $cats = array_column(kh_all('SELECT DISTINCT category FROM equips'), 'category'); sort($cats);
    foreach (array('jusui', 'shoukouki', 'denki', 'shoubou', 'fork', 'kyokuhai', 'jouka') as $c) ok('見本に ' . kh_cat($c), in_array($c, $cats, true), true);
    ok('フォークリフトは2台', (int)kh_one("SELECT COUNT(*) n FROM equips WHERE category = 'fork'")['n'], 2);
    $by = array(); foreach (kh_due(true) as $x) $by[$x['p']['ename'] . '|' . kh_plan_name($x['p'])] = $x['n'];
    ok('フォークリフト2号機の年次は期限切れ', $by['フォークリフト2号機|フォークリフトの定期自主検査（1年・特定自主検査）']['lv'], 'over');
    ok('フォークリフト2号機の月次も期限切れ', $by['フォークリフト2号機|フォークリフトの定期自主検査（1月）']['lv'], 'over');
    ok('フォークリフト1号機の年次は先（9か月前に実施）', $by['フォークリフト1号機|フォークリフトの定期自主検査（1年・特定自主検査）']['lv'], 'ok');
    ok('受水槽の水槽の掃除（毎年1回）は期限切れ', $by['受水槽|簡易専用水道の水槽の掃除']['lv'], 'over');
    ok('防火シャッターは近い', $by['防火シャッター（1階 店舗部分）|防火設備の定期検査']['lv'], 'near');
    ok('浄化槽の保守点検（3か月・会社の定め）は近い', $by['浄化槽（合併処理・50人槽）|浄化槽の保守点検']['lv'], 'near');
    ok('浄化槽の保守点検の周期は会社の定め', $by['浄化槽（合併処理・50人槽）|浄化槽の保守点検']['src'], 'company');
    ok('第二工場の消防の機器点検（6か月）は期限切れ', $by['消防用設備等（自動火災報知設備・消火器）|消防用設備等の点検（機器点検）']['lv'], 'over');
    ok('クレーン検査証は記録の次の予定日（4か月後）', $by['天井クレーン（2.8t）|クレーン検査証の有効期間（性能検査）']['next'], $M(4));
    ok('特定建築物の定期調査は会社の周期（36か月）で30か月前から → 6か月後', $by['建物本体（敷地・構造）|特定建築物の定期調査']['next'], kh_add_months($M(-30), 36));
    $rp = kh_due_reports();
    ok('建築基準法 第12条の報告がまだ：エレベーター', array_map(fn($r) => $r['ename'], $rp['each']), array('乗用エレベーター1号機'));
    $fr = array(); foreach ($rp['fire'] as $f) $fr[$f['site']['name']] = $f;
    ok('くらげビル（特定防火対象物）は1年に1回', $fr['くらげビル（見本）']['months'], 12);
    ok('くらげビルの消防の報告は期限切れ（最後の報告が22か月前）', $fr['くらげビル（見本）']['lv'], 'over');
    ok('くらげビルの最後の報告のあと、報告した日が空の消防の点検は3件', $fr['くらげビル（見本）']['unreported'], 3);
    ok('第二工場（その他）は3年に1回で先', array($fr['くらげ工業 第二工場（見本）']['months'], $fr['くらげ工業 第二工場（見本）']['lv']), array(36, 'ok'));
    ok('指摘があって処置がまだ：エレベーター', array_map(fn($r) => $r['ename'], kh_open_findings()), array('乗用エレベーター1号機'));
    $rq = kh_requests(date('Y-m'));
    ok('今月の依頼に見本機械整備（フォークリフトの期限切れ）', in_array('見本機械整備（架空）', array_map(fn($g) => $g['v']['name'] ?? '', $rq), true), true);
    $sc = kh_schedule((int)date('Y'));
    ok('年間の予定に行がある', count($sc) >= 30, true);
    ok('会社の周期の注意は無い（見本は条文の範囲内）', array_values(array_filter(array_map(fn($x) => $x['n']['warn'], kh_due(true)))), array());
    fin();
}

echo "■ 日付と周期\n";
ok('令和の日付', kh_date('令和8年4月1日'), '2026-04-01');
ok('全角とスラッシュ', kh_date('２０２６/４/１'), '2026-04-01');
ok('読めない日付は空', kh_date('あした'), '');
ok('月を足す（月末は月の最後の日）', kh_add_months('2026-08-31', 6), '2027-02-28');
ok('2か月（空気環境の測定）', kh_add('2026-01-31', array(2, 'm')), '2026-03-31');
ok('7日（浄化槽の保守点検の表）', kh_add('2026-12-28', array(7, 'd')), '2027-01-04');
ok('周期の言葉（12か月）', kh_every_label(array(12, 'm')), '1年');
ok('周期の言葉（14日）', kh_every_label(array(14, 'd')), '2週');
ok('周期の言葉（2か月）', kh_every_label(array(2, 'm')), '2か月');

echo "■ 決まり（条文で確かめた周期）\n";
$K = kh_kinds();
ok('フォークリフト 1年（安衛則 第151条の21）', $K['fork_nen']['every'], array(12, 'm'));
ok('フォークリフト 1月（安衛則 第151条の22）', $K['fork_tsuki']['every'], array(1, 'm'));
ok('空気環境の測定 2月以内ごと', $K['bil_kuuki']['every'], array(2, 'm'));
ok('貯水槽の清掃 1年以内ごと', $K['bil_chosui']['every'], array(12, 'm'));
ok('ねずみ等の調査 6月以内ごと', $K['bil_nezumi']['every'], array(6, 'm'));
ok('局所排気装置（有機則）1年以内ごと', $K['kyokuhai_yuki']['every'], array(12, 'm'));
ok('クレーン検査証 2年', $K['crane_kensashou']['every'], array(24, 'm'));
ok('ボイラー検査証 1年', $K['boiler_kensashou']['every'], array(12, 'm'));
ok('特定建築物の定期調査は会社が入れる（範囲 6〜36か月）', array($K['tatemono_chosa']['every'], $K['tatemono_chosa']['range']), array(null, array(6, 36)));
ok('消防用設備等の点検は会社が入れる（1年以内）', array($K['shoubou']['every'], $K['shoubou']['range']), array(null, array(1, 12)));
ok('自家用電気工作物は会社が入れる', $K['denki_tenken']['every'], null);
ok('防火対象物の区分：特定は12か月・その他は36か月', array(kh_fire_classes()['tokutei']['months'], kh_fire_classes()['sonota']['months']), array(12, 36));
ok('記録の保存：安衛 3年・建築物衛生法 5年・浄化槽 3年', array($K['fork_nen']['keep'], $K['bil_kuuki']['keep'], $K['jouka_hoshu']['keep']), array(3, 5, 3));
foreach ($K as $key => $k) if ($key !== 'sonota' && $k['law'] !== '' && !isset(kh_laws()[$k['law']])) ok('法令のキー ' . $key, false, true);
ok('点検の種類はすべて法令のキーがある', true, true);

echo "■ 予定と期限\n";
$sid = kh_insert('sites', array('name' => '試験ビル', 'fire_class' => 'tokutei', 'bil_tokutei' => 1));
$sid2 = kh_insert('sites', array('name' => '試験工場', 'fire_class' => ''));
$vid = kh_insert('vendors', array('name' => '試験点検（架空）', 'person' => '試験 太郎', 'email' => 'test@example.com'));
$e1 = kh_insert('equips', array('site_id' => $sid, 'category' => 'fork', 'name' => '試験フォーク', 'vendor_id' => $vid, 'status' => ''));
$pl = fn(int $e, string $kind, array $v = array()) => kh_insert('plans', $v + array('equip_id' => $e, 'kind' => $kind, 'label' => '', 'every_n' => '', 'every_u' => 'm', 'start_on' => '', 'vendor_id' => null, 'basis_note' => '', 'stopped' => 0, 'note' => ''));
$rec = fn(int $p, string $on, array $v = array()) => kh_insert('records', $v + array('plan_id' => $p, 'done_on' => $on, 'result' => 'nashi', 'next_on' => '', 'reported_on' => '', 'action_on' => ''));
$p1 = $pl($e1, 'fork_nen');
$n1 = kh_plan_next(kh_get('plans', $p1));
ok('記録も起点も無い → 記録が無い', $n1['lv'], 'none');
kh_update('plans', $p1, array('start_on' => $M(0, 10)));
$n1 = kh_plan_next(kh_get('plans', $p1));
ok('起点の日だけ → 起点の日が初回の予定', array($n1['next'], $n1['lv']), array($M(0, 10), 'near'));
$rec($p1, $M(-13));
$n1 = kh_plan_next(kh_get('plans', $p1));
ok('13か月前に実施 → 1年後は過ぎた', array($n1['next'], $n1['lv']), array($M(-1), 'over'));
$rec($p1, $M(-2));
$n1 = kh_plan_next(kh_get('plans', $p1));
ok('いちばん新しい記録から数える（2か月前 → 10か月後）', array($n1['next'], $n1['lv'], $n1['src']), array($M(10), 'ok', 'law'));
$p2 = $pl($e1, 'fork_tsuki'); $rec($p2, $M(-1, 20));
ok('月次：1か月から20日過ぎ → あと20日で近い', kh_plan_next(kh_get('plans', $p2))['lv'], 'near');
kh_update('plans', $p2, array('stopped' => 1));
ok('休む予定は期限の一覧に出ない', count(array_filter(kh_due(true), fn($x) => (int)$x['p']['id'] === $p2)), 0);
kh_update('plans', $p2, array('stopped' => 0));
kh_update('equips', $e1, array('status' => 'kyushi'));
ok('休止の設備は期限の一覧に出ない', count(kh_due(true)), 0);
kh_update('equips', $e1, array('status' => ''));

echo "■ 会社の周期と注意\n";
$e2 = kh_insert('equips', array('site_id' => $sid, 'category' => 'shoukouki', 'name' => '試験エレベーター', 'status' => ''));
$p3 = $pl($e2, 'shoukouki');
ok('昇降機は周期が未設定', kh_plan_next(kh_get('plans', $p3))['lv'], 'noevery');
ok('周期が未設定のものは期限の一覧に出る', count(array_filter(kh_due(), fn($x) => (int)$x['p']['id'] === $p3)), 1);
kh_update('plans', $p3, array('every_n' => '12')); $rec($p3, $M(-6), array('reported_on' => ''));
$n3 = kh_plan_next(kh_get('plans', $p3));
ok('会社の周期 12か月 → 6か月後', array($n3['next'], $n3['src'], $n3['warn']), array($M(6), 'company', ''));
kh_update('plans', $p3, array('every_n' => '48'));
ok('48か月は条文の範囲（36か月まで）を超える注意', str_contains(kh_plan_next(kh_get('plans', $p3))['warn'], '範囲'), true);
kh_update('plans', $p3, array('every_n' => '12'));
kh_update('plans', $p1, array('every_n' => '18'));
ok('法令の周期（1年）より長い会社の周期は注意', str_contains(kh_plan_next(kh_get('plans', $p1))['warn'], '法令の周期'), true);
kh_update('plans', $p1, array('every_n' => '6'));
ok('法令より短い会社の周期は注意なし・6か月で数える', array(kh_plan_next(kh_get('plans', $p1))['warn'], kh_plan_next(kh_get('plans', $p1))['next']), array('', $M(4)));
kh_update('plans', $p1, array('every_n' => ''));
$p4 = $pl($e2, 'sonota', array('every_n' => '14', 'every_u' => 'd')); $rec($p4, $M(0, -3));
ok('日の周期（14日）', kh_plan_next(kh_get('plans', $p4))['next'], $M(0, 11));
$e3 = kh_insert('equips', array('site_id' => $sid2, 'category' => 'jouka', 'name' => '試験浄化槽', 'status' => ''));
$p5 = $pl($e3, 'jouka_7jou', array('start_on' => $M(-4)));
$n5 = kh_plan_next(kh_get('plans', $p5));
ok('第7条の検査：使用開始の4か月前 → 期限は使用開始の8か月後の前の日', $n5['next'], date('Y-m-d', strtotime(kh_add_months(kh_add_months($M(-4), 3), 5) . ' -1 day')));
$rec($p5, $M(0, -1));
ok('第7条の検査は一度だけ（済み）', kh_plan_next(kh_get('plans', $p5))['lv'], 'done');
$p6 = $pl($e3, 'jouka_seisou'); $rec($p6, $M(-12, -1));
ok('浄化槽の清掃（毎年1回）を前回から1年で数える', kh_plan_next(kh_get('plans', $p6))['lv'], 'over');
ok('数え方に「毎年1回」の言葉', str_contains(kh_plan_next(kh_get('plans', $p6))['note'], '毎年1回'), true);
$p7 = $pl($e3, 'jouka_hoshu');
ok('浄化槽の保守点検は周期が未設定（表から会社が選ぶ）', kh_plan_next(kh_get('plans', $p7))['lv'], 'noevery');
$e4 = kh_insert('equips', array('site_id' => $sid2, 'category' => 'ashiba', 'name' => '試験足場', 'status' => ''));
$p8 = $pl($e4, 'ashiba');
ok('足場は周期で数えない', kh_plan_next(kh_get('plans', $p8))['lv'], 'nocycle');
$e5 = kh_insert('equips', array('site_id' => $sid, 'category' => 'crane', 'name' => '試験クレーン', 'status' => ''));
$p9 = $pl($e5, 'crane_kensashou'); $rec($p9, $M(-20), array('next_on' => $M(1, 5)));
ok('記録の「次の予定日」が周期より先に効く', kh_plan_next(kh_get('plans', $p9))['next'], $M(1, 5));

echo "■ 報告\n";
$rp = kh_due_reports();
ok('昇降機の報告がまだ（報告した日が空）', count(array_filter($rp['each'], fn($r) => (int)$r['plan_id'] === $p3)), 1);
ok('フォークリフトは報告の種類ではない', count(array_filter($rp['each'], fn($r) => (int)$r['plan_id'] === $p1)), 0);
$e6 = kh_insert('equips', array('site_id' => $sid, 'category' => 'shoubou', 'name' => '試験消防設備', 'status' => ''));
$p10 = $pl($e6, 'shoubou', array('label' => '機器点検', 'every_n' => '6'));
$rec($p10, $M(-13), array('reported_on' => $M(-13, 5)));
$rec($p10, $M(-7));
$fr = array(); foreach (kh_due_reports()['fire'] as $f) $fr[$f['site']['name']] = $f;
ok('特定防火対象物の報告は最後の報告から1年 → 過ぎた', array($fr['試験ビル']['next'], $fr['試験ビル']['lv'], $fr['試験ビル']['unreported']), array(kh_add_months($M(-13, 5), 12), 'over', 1));
kh_update('sites', $sid, array('fire_class' => 'sonota'));
$fr = array(); foreach (kh_due_reports()['fire'] as $f) $fr[$f['site']['name']] = $f;
ok('その他の防火対象物は3年 → 先', array($fr['試験ビル']['months'], $fr['試験ビル']['lv']), array(36, 'ok'));
$e7 = kh_insert('equips', array('site_id' => $sid2, 'category' => 'shoubou', 'name' => '試験工場の消防設備', 'status' => ''));
$p11 = $pl($e7, 'shoubou', array('every_n' => '12'));
$fr = array(); foreach (kh_due_reports()['fire'] as $f) $fr[$f['site']['name']] = $f;
ok('区分が未設定の拠点は「区分が未設定」', $fr['試験工場']['lv'], 'noclass');

echo "■ 記録の保存の期限\n";
ok('フォークリフトの記録は3年', kh_keep_until(array('done_on' => '2026-05-10'), 'fork_nen'), '2029-05-10');
ok('建築物衛生法の帳簿は5年', kh_keep_until(array('done_on' => '2026-05-10'), 'bil_kuuki'), '2031-05-10');
ok('保存の年数を確かめていない種類は空', kh_keep_until(array('done_on' => '2026-05-10'), 'shoukouki'), '');

echo "■ 指摘と処置\n";
$r = $rec($p3, $M(0, -2), array('result' => 'ari', 'findings' => '試験の指摘'));
ok('指摘ありで処置がまだ', in_array($r, array_map(fn($x) => (int)$x['id'], kh_open_findings()), true), true);
kh_update('records', $r, array('action_on' => kh_today()));
ok('処置を終えた日を入れると消える', in_array($r, array_map(fn($x) => (int)$x['id'], kh_open_findings()), true), false);

echo "■ 年間の予定\n";
$y = (int)date('Y');
$e8 = kh_insert('equips', array('site_id' => $sid, 'category' => 'eisei', 'name' => '試験空調', 'status' => ''));
$p12 = $pl($e8, 'bil_kuuki'); $rec($p12, sprintf('%04d-01-15', $y));
$sc = array(); foreach (kh_schedule($y) as $x) $sc[(int)$x['p']['id']] = $x;
ok('1月に記録（済）', $sc[$p12]['m'][1]['done'], array(sprintf('%04d-01-15', $y)));
$marks = 0; foreach ($sc[$p12]['m'] as $c) $marks += count($c['plan']) + count($c['over']);
ok('2か月ごとの予定が1年に5つ（3・5・7・9・11月）', $marks, 5);
ok('3月15日に目安', array_merge($sc[$p12]['m'][3]['plan'], $sc[$p12]['m'][3]['over']), array(sprintf('%04d-03-15', $y)));
$p13 = $pl($e8, 'sonota', array('every_n' => '7', 'every_u' => 'd')); $rec($p13, sprintf('%04d-01-01', $y));
$sc = array(); foreach (kh_schedule($y) as $x) $sc[(int)$x['p']['id']] = $x;
$cnt = 0; foreach ($sc[$p13]['m'] as $c) $cnt += count($c['plan']) + count($c['over']);
ok('7日ごとの予定は1年に52前後', $cnt >= 51 && $cnt <= 53, true);

echo "■ 業者への依頼\n";
kh_update('plans', $p1, array('every_n' => ''));
$rq = kh_requests(date('Y-m', strtotime($M(10) )));
ok('10か月後の月にフォークリフトの年次が試験点検に入る', isset($rq[$vid]) && in_array($p1, array_map(fn($x) => (int)$x['p']['id'], $rq[$vid]['items']), true), true);
$t = kh_request_text($rq[$vid]['v'], $rq[$vid]['items'], date('Y-m', strtotime($M(10))));
ok('下書きに業者の担当者', str_contains($t, '試験 太郎 様'), true);
ok('下書きに設備の名前', str_contains($t, '試験フォーク'), true);
ok('下書きに会社の名前', str_contains($t, '試験ビル管理'), true);
$rq0 = kh_requests(date('Y-m'));
ok('業者が決まっていない点検は最後（キー 0）', array_key_last($rq0) === 0 || !isset($rq0[0]), true);

echo "■ CSV（設備の取り込み）\n";
[$es, $notes] = kh_parse_equip_csv("拠点,設備の種類,設備の名前,場所,管理番号,設置日,点検を頼む業者\n試験ビル,フォークリフト,CSV フォーク,倉庫,CSV-1,令和3年4月1日,CSV 業者（架空）\n新しい拠点,わからない種類,CSV 何か,,CSV-2,あした,\n,フォークリフト,拠点なし,,,,\n");
ok('2行を読んだ（拠点の無い行は飛ばす）', count($es), 2);
ok('種類が分からないときは「その他」と注意', array($es[1]['category'], count($notes)), array('sonota', 3));
ok('和暦の設置日', $es[0]['installed_on'], '2021-04-01');
[$a, $u] = kh_import_equips($es);
ok('2件足した', array($a, $u), array(2, 0));
ok('拠点を名前で作った', (bool)kh_one("SELECT id FROM sites WHERE name = '新しい拠点'"), true);
ok('業者を名前で作った', (bool)kh_one("SELECT id FROM vendors WHERE name = 'CSV 業者（架空）'"), true);
[$es] = kh_parse_equip_csv("拠点,設備の名前,管理番号,場所\n試験ビル,CSV フォーク改,CSV-1,第2倉庫\n");
ok('管理番号が同じ設備は上書き', kh_import_equips($es), array(0, 1));
ok('上書きした場所', (string)kh_one("SELECT location FROM equips WHERE mgmt_no = 'CSV-1'")['location'], '第2倉庫');
ok('業者の列が無ければ業者を消さない', (int)kh_one("SELECT vendor_id FROM equips WHERE mgmt_no = 'CSV-1'")['vendor_id'] > 0, true);
ok('見出しが無いと失敗', kh_parse_equip_csv("名前\nx\n")[0], array());

echo "■ MCP（読むだけ）\n";
$s = kh_mcp_cmd('summary', array());
ok('summary に期限切れの数', is_int($s['overdue']), true);
$d = kh_mcp_cmd('due', array());
ok('due に予定の一覧', isset($d['plans'][0]['inspection']), true);
ok('due に根拠の条', isset($d['plans'][0]['basis']), true);
ok('equipment を拠点で絞れる', count(kh_mcp_cmd('equipment', array('site' => '試験工場'))['equipment']) >= 2, true);
ok('records を設備で絞れる（年次2件・月次1件）', count(kh_mcp_cmd('records', array('equipment_id' => $e1))['records']), 3);
ok('schedule は年を受け取る', kh_mcp_cmd('schedule', array('year' => $y))['year'], $y);
ok('requests は年月の形を確かめる', kh_mcp_cmd('requests', array('month' => 'x'))['_code'] ?? 0, 400);
ok('rules に点検の種類', count(kh_mcp_cmd('rules', array())['kinds']) >= 30, true);
ok('知らない cmd は 400', kh_mcp_cmd('delete', array())['_code'] ?? 0, 400);

echo "■ ファイル（報告書・写真）\n";
$tmp = tempnam(sys_get_temp_dir(), 'khf'); file_put_contents($tmp, "%PDF-1.4\n%%EOF\n");
[$fid, $ferr] = kh_store_upload(array('name' => '報告書.pdf', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)), 'record', 1);
ok('PDF を置ける', array($fid > 0, $ferr), array(true, ''));
ok('置いた PDF の形', kh_get('files', $fid)['mime'] ?? '', 'application/pdf');
$tmp = tempnam(sys_get_temp_dir(), 'khf'); file_put_contents($tmp, "<?php echo 1;");
ok('PDF・JPEG・PNG 以外は置けない', kh_store_upload(array('name' => 'x.pdf', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)), 'record', 1)[0], 0);
@unlink($tmp);
kh_delete_file($fid);
ok('消すと台帳から消える', kh_get('files', $fid), null);

passthru(PHP_BINARY . ' ' . escapeshellarg(__FILE__) . ' demo', $rc);
if ($rc !== 0) $bad[] = 'デモの見本';
fin();
