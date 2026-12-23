<?php
/**
 * Kurage 法定点検台帳（建物・設備）（khoutei）
 *
 * ビル・工場・施設を持つ会社の総務・施設管理の担当者、ビル管理会社が、拠点（建物）と設備の台帳を作り、
 * 法令で決まった点検（建築基準法 第12条の定期調査・検査、自家用電気工作物、簡易専用水道、建築物衛生法、消防用設備等、浄化槽、
 * フォークリフト・クレーンなどの定期自主検査）の予定と記録、報告の期限を管理する。印刷と CSV、業者への依頼の下書き、AI（MCP）の窓口。
 * 周期と期限は条文で確かめた値（または会社が入れた特定行政庁・保安規程の定め）から出した目安で、最終判断は管理者・点検業者・所管の行政が行う。
 * 日常点検（設備の QR を撮って点検表を開く）は Kurage 点検（ktenken）の受け持ちで、この台帳は法定点検の予定・記録・報告を受け持つ。
 *
 *   ?p=            ホーム          ?p=equips   拠点と設備      ?p=site&id=  拠点      ?p=equip&id=  設備（点検の予定と記録）
 *   ?p=due         期限の一覧      ?p=schedule 年間の予定      ?p=reports   報告      ?p=requests   業者への依頼     ?p=vendors 業者
 *   ?p=print&f=    印刷（年間の予定・点検記録簿・業者への依頼）     ?p=rules  決まりと出どころ
 *
 * 置くもの: khoutei.php / khoutei_seido.php / khoutei_print.php / khoutei-mascot.png / khoutei_config.php
 * データ : khoutei_data/（SQLite と、写真・PDF。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/khoutei_seido.php';
require __DIR__ . '/khoutei_print.php';
define('KH_HOME', PHP_SAPI === 'cli' && !getenv('KH_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(KH_HOME . '/khoutei_config.php')) require KH_HOME . '/khoutei_config.php';
function kh_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
kh_def('KH_ORG_NAME', '株式会社サンプル');   // 画面と印刷に出す会社の名前
kh_def('KH_PASS', '');                        // 入る合言葉（空のままでは入れない。デモを除く）
kh_def('KH_DATA_DIR', KH_HOME . '/khoutei_data');
kh_def('KH_DEMO', false);                     // デモ（訪問者ごとに別のデータを作り、2日で消す）
kh_def('KH_API_TOKEN', '');                   // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
kh_def('KH_UPLOAD_MB', KH_DEMO ? 3 : 10);     // 写真・PDF の1ファイルの上限（MB）
kh_def('KH_BRAND_COLOR', '#2a5d8f');
const KH_NAME = 'Kurage 法定点検台帳';

/* ================= 共通 ================= */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function kh_self(): string { return PHP_SAPI === 'cli' && !getenv('KH_WEB_TEST') ? 'khoutei.php' : (string)strtok((string)($_SERVER['REQUEST_URI'] ?? 'khoutei.php'), '?'); }
function kh_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return kh_self() . ($q ? '?' . http_build_query($q) : ''); }
function kh_https(): bool { return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function kh_now(): string { return date('Y-m-d H:i:s'); }
function kh_today(): string { return date('Y-m-d'); }
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・平成・昭和・20260401）。読めなければ ''。 */
function kh_date(string $s): string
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
function kh_days(string $from, string $to): int { return (int)round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400); }
/** 月を足す。足した先の月に同じ日が無ければ、その月の最後の日にする。 */
function kh_add_months(string $ymd, int $months): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return '';
    $t = (int)$m[2] - 1 + $months; $y = (int)$m[1] + intdiv($t, 12); $t %= 12; if ($t < 0) { $t += 12; $y--; }
    $mo = $t + 1; $d = min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y)));
    return sprintf('%04d-%02d-%02d', $y, $mo, $d);
}
/** 周期を足す（$e = array(数, 'm'|'d')）。 */
function kh_add(string $ymd, array $e): string
{
    if ($ymd === '') return '';
    if ($e[1] === 'd') return date('Y-m-d', strtotime($ymd . ' 12:00 +' . (int)$e[0] . ' days'));
    return kh_add_months($ymd, (int)$e[0]);
}
function kh_every_months(array $e): float { return $e[1] === 'd' ? $e[0] / 30.4 : (float)$e[0]; }

/* ================= 入力欄の決まり ================= */
/** k=列 l=見出し t=text|date|select|textarea|check|site|vendor|num o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 */
function kh_spec(string $t): array
{
    $cats = array('' => '（選ぶ）') + kh_categories();
    $fc = array(); foreach (kh_fire_classes() as $k => $v) $fc[$k] = $v['label'];
    $kinds = array('' => '（選ぶ）'); foreach (kh_kinds() as $k => $v) $kinds[$k] = $v['name'];
    $S = array(
        'site' => array(
            array('k' => 'name', 'l' => '拠点（建物）の名前', 'req' => 1, 'ph' => '例：本社ビル・第二工場', 'w' => 2), array('k' => 'address', 'l' => '所在地', 'w' => 2),
            array('k' => 'use_kind', 'l' => '用途', 'ph' => '例：事務所・店舗・工場', 'w' => 3), array('k' => 'floors', 'l' => '階数', 'ph' => '例：地上8階・地下1階', 'w' => 3), array('k' => 'area', 'l' => '延べ面積（平方メートル）', 'ph' => '例：5200', 'w' => 3),
            array('k' => 'fire_class', 'l' => '防火対象物の区分（消防用設備等の点検の報告の周期）', 't' => 'select', 'o' => $fc, 'w' => 1, 'help' => '消防法施行令 別表第一の項で決まります。分からないときは所轄の消防署か点検業者に確かめてください'),
            array('k' => 'bil_tokutei', 'l' => '建築物衛生法の特定建築物（届け出ている）', 't' => 'check', 'w' => 1, 'help' => '店舗・事務所などの用途の延べ面積が3,000平方メートル以上の建築物など（建築物衛生法施行令 第1条）。印を付けると、この拠点の設備に空気環境の測定などの予定を足しやすくなります'),
            array('k' => 'manager', 'l' => '管理の担当', 'w' => 3), array('k' => 'tel', 'l' => '電話', 'w' => 3), array('k' => 'note', 'l' => 'メモ', 'w' => 3),
        ),
        'vendor' => array(
            array('k' => 'name', 'l' => '業者の名前', 'req' => 1, 'w' => 2), array('k' => 'person', 'l' => '担当の方', 'w' => 2),
            array('k' => 'tel', 'l' => '電話', 'w' => 3), array('k' => 'email', 'l' => 'メール', 'w' => 3), array('k' => 'field', 'l' => '受け持ち', 'ph' => '例：昇降機・消防設備', 'w' => 3),
            array('k' => 'note', 'l' => 'メモ（契約・資格など）', 't' => 'textarea', 'w' => 1),
        ),
        'equip' => array(
            array('k' => 'site_id', 'l' => '拠点（建物）', 't' => 'site', 'req' => 1, 'w' => 2), array('k' => 'category', 'l' => '設備の種類', 't' => 'select', 'o' => $cats, 'req' => 1, 'w' => 2),
            array('k' => 'name', 'l' => '設備の名前', 'req' => 1, 'ph' => '例：乗用エレベーター1号機・受水槽', 'w' => 2), array('k' => 'location', 'l' => '場所', 'ph' => '例：屋上・B1 機械室', 'w' => 2),
            array('k' => 'model', 'l' => '型式', 'w' => 3), array('k' => 'maker', 'l' => 'メーカー', 'w' => 3), array('k' => 'mgmt_no', 'l' => '管理番号', 'w' => 3),
            array('k' => 'serial', 'l' => '製造番号・検査証の番号', 'w' => 3), array('k' => 'installed_on', 'l' => '設置日（使用開始日）', 't' => 'date', 'w' => 3), array('k' => 'capacity', 'l' => '能力・容量', 'ph' => '例：有効容量18立方メートル・最大荷重2.5t', 'w' => 3),
            array('k' => 'vendor_id', 'l' => '点検を頼む業者', 't' => 'vendor', 'w' => 2), array('k' => 'status', 'l' => '状態', 't' => 'select', 'o' => array('' => '使っている', 'kyushi' => '休止している', 'tekkyo' => '撤去した'), 'w' => 2, 'help' => '休止・撤去にすると期限の一覧から外れます'),
            array('k' => 'note', 'l' => 'メモ', 't' => 'textarea', 'w' => 1),
        ),
        'plan' => array(
            array('k' => 'kind', 'l' => '点検の種類', 't' => 'select', 'o' => $kinds, 'req' => 1, 'w' => 2), array('k' => 'label', 'l' => '呼び名（任意）', 'ph' => '例：機器点検・総合点検・月次点検', 'w' => 2),
            array('k' => 'every_n', 'l' => '周期（会社の定め）', 't' => 'num', 'ph' => '例：12', 'w' => 3, 'help' => '空なら法令の周期で数えます。特定行政庁・保安規程・告示で決まるものは、ここに入れてください'), array('k' => 'every_u', 'l' => '周期の単位', 't' => 'select', 'o' => kh_units(), 'w' => 3), array('k' => 'start_on', 'l' => '起点の日（初回の予定）', 't' => 'date', 'w' => 3, 'help' => '記録が無いときは、この日を最初の予定にします'),
            array('k' => 'vendor_id', 'l' => '頼む業者（空なら設備の業者）', 't' => 'vendor', 'w' => 2), array('k' => 'basis_note', 'l' => '周期の出どころ（会社の定めのとき）', 'ph' => '例：○○市の定期報告の時期（3年ごと）・保安規程 第○条', 'w' => 2),
            array('k' => 'stopped', 'l' => 'この予定を休む（期限の一覧から外す）', 't' => 'check', 'w' => 1),
            array('k' => 'note', 'l' => 'メモ', 'w' => 1),
        ),
        'record' => array(
            array('k' => 'done_on', 'l' => '実施日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'vendor_name', 'l' => '実施した業者', 'w' => 3), array('k' => 'inspector', 'l' => '実施した者（資格）', 'ph' => '例：見本 太郎（一級建築士）', 'w' => 3),
            array('k' => 'result', 'l' => '結果', 't' => 'select', 'o' => kh_results(), 'w' => 3), array('k' => 'next_on', 'l' => '次の予定日（指定があるとき）', 't' => 'date', 'w' => 3, 'help' => '空なら周期で目安を出します。検査証の満了日・特定行政庁の指定の日など'), array('k' => 'sticker_ym', 'l' => '検査標章の年月（特定自主検査）', 'ph' => '例：2026年11月', 'w' => 3),
            array('k' => 'findings', 'l' => '指摘の内容', 't' => 'textarea', 'w' => 2), array('k' => 'action', 'l' => '指摘への処置（補修・交換など）', 't' => 'textarea', 'w' => 2),
            array('k' => 'action_on', 'l' => '処置を終えた日', 't' => 'date', 'w' => 3), array('k' => 'reported_on', 'l' => '報告した日', 't' => 'date', 'w' => 3), array('k' => 'report_to', 'l' => '報告先', 'ph' => '例：○○市 建築指導課・○○消防署', 'w' => 3),
            array('k' => 'note', 'l' => 'メモ', 'w' => 1),
        ),
    );
    return $S[$t];
}

/* ================= データの置き場 ================= */
function kh_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KH_DEMO) return $id;
    $c = (string)($_COOKIE['kh_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KH_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('kh_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(kh_self())), '/') . '/', 'secure' => kh_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function kh_dir(): string
{
    $d = KH_DATA_DIR . (KH_DEMO ? '/demo/' . kh_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (KH_DEMO) kh_demo_sweep();
    }
    if (!is_file(KH_DATA_DIR . '/.htaccess')) @file_put_contents(KH_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function kh_rmtree(string $d): void
{
    foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? kh_rmtree($f) : @unlink($f);
    @rmdir($d);
}
function kh_demo_sweep(): void { foreach (glob(KH_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) kh_rmtree($d); }
/** 欄の決まりから列を作る（足りない列は足す）。 */
function kh_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) {
        if (in_array($f['k'], $have, true)) continue;
        $t = $f['t'] ?? 'text';
        $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $f['k'] . ' ' . (in_array($t, array('check', 'site', 'vendor'), true) ? 'INTEGER' : "TEXT NOT NULL DEFAULT ''"));
    }
}
function kh_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = kh_dir() . '/khoutei.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA journal_mode=' . (KH_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    kh_ensure_table($db, 'sites', kh_spec('site'), '');
    kh_ensure_table($db, 'vendors', kh_spec('vendor'), '');
    kh_ensure_table($db, 'equips', kh_spec('equip'), '');
    kh_ensure_table($db, 'plans', kh_spec('plan'), 'equip_id INTEGER NOT NULL REFERENCES equips(id) ON DELETE CASCADE');
    kh_ensure_table($db, 'records', kh_spec('record'), 'plan_id INTEGER NOT NULL REFERENCES plans(id) ON DELETE CASCADE');
    $db->exec("CREATE TABLE IF NOT EXISTS files (id INTEGER PRIMARY KEY AUTOINCREMENT, owner TEXT NOT NULL, owner_id INTEGER NOT NULL, name TEXT NOT NULL DEFAULT '', stored TEXT NOT NULL, mime TEXT NOT NULL, size INTEGER NOT NULL DEFAULT 0, created_at TEXT, updated_at TEXT)");
    if (!in_array('updated_at', array_column($db->query('PRAGMA table_info(files)')->fetchAll(), 'name'), true)) $db->exec('ALTER TABLE files ADD COLUMN updated_at TEXT');
    $db->exec('CREATE INDEX IF NOT EXISTS e_s ON equips(site_id); CREATE INDEX IF NOT EXISTS p_e ON plans(equip_id); CREATE INDEX IF NOT EXISTS r_p ON records(plan_id); CREATE INDEX IF NOT EXISTS f_o ON files(owner, owner_id)');
    if ($new && KH_DEMO) kh_demo_seed($db);
    if (KH_DEMO) @touch(kh_dir());
    return $db;
}
function kh_one(string $sql, array $a = array()): ?array { $s = kh_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function kh_all(string $sql, array $a = array()): array { $s = kh_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function kh_exec(string $sql, array $a = array()): void { kh_db()->prepare($sql)->execute($a); }
function kh_set(string $k, ?string $v = null): string
{
    if ($v !== null) { kh_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(kh_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
function kh_soon_days(): int { $v = (int)kh_set('soon_days'); return $v > 0 ? $v : 30; }
function kh_insert(string $table, array $v): int
{
    $v += array('created_at' => kh_now(), 'updated_at' => kh_now());
    kh_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)kh_db()->lastInsertId();
}
function kh_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = kh_now();
    kh_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function kh_get(string $table, int $id): ?array { return $id ? kh_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }
function kh_k(string $kind): array { return kh_kinds()[$kind] ?? array('name' => $kind, 'cat' => array(), 'law' => '', 'basis' => '', 'every' => null, 'every_note' => '', 'who' => '', 'report' => '', 'report_each' => false, 'keep' => 0, 'keep_note' => ''); }
function kh_cat(string $c): string { return kh_categories()[$c] ?? $c; }
/** 予定の呼び名（点検の種類＋呼び名）。 */
function kh_plan_name(array $p): string { return kh_k((string)$p['kind'])['name'] . ($p['label'] !== '' ? '（' . $p['label'] . '）' : ''); }
function kh_records_of(int $plan_id): array { return kh_all('SELECT * FROM records WHERE plan_id = ? ORDER BY done_on DESC, id DESC', array($plan_id)); }
function kh_files_of(string $owner, int $id): array { return kh_all('SELECT * FROM files WHERE owner = ? AND owner_id = ? ORDER BY id', array($owner, $id)); }
/** 期限を数える予定（休止の予定、休止・撤去の設備を除く）。拠点・設備の名前つき。 */
function kh_active_plans(string $where = '', array $a = array()): array
{
    return kh_all("SELECT p.*, e.name ename, e.category, e.site_id, e.location, e.mgmt_no, e.vendor_id evendor, s.name sname, s.fire_class FROM plans p JOIN equips e ON e.id = p.equip_id JOIN sites s ON s.id = e.site_id WHERE IFNULL(p.stopped, 0) = 0 AND e.status = ''" . ($where !== '' ? ' AND ' . $where : '') . ' ORDER BY s.name, e.name, p.id', $a);
}

/* ================= 周期と期限の目安 ================= */
/** 予定の周期（会社の定めがあればそれ、無ければ法令の周期）。戻り値: [周期|null, 'company'|'law'|'']。 */
function kh_plan_every(array $p): array
{
    if ((int)$p['every_n'] > 0) return array(array((int)$p['every_n'], ($p['every_u'] ?? 'm') === 'd' ? 'd' : 'm'), 'company');
    $k = kh_k((string)$p['kind']);
    return $k['every'] ? array($k['every'], 'law') : array(null, '');
}
/** 会社の周期が、条文の範囲・法令の周期と合っているかの注意（合っていれば ''）。 */
function kh_every_warn(array $p): string
{
    [$e, $src] = kh_plan_every($p); $k = kh_k((string)$p['kind']);
    if ($src !== 'company' || !$e) return '';
    $m = kh_every_months($e);
    if ($k['every'] && $m > kh_every_months($k['every']) + 0.01) return '会社の周期（' . kh_every_label($e) . '）が法令の周期（' . kh_every_label($k['every']) . '）より長くなっています';
    if (!empty($k['range'])) {
        if ($m > $k['range'][1] + 0.01) return '会社の周期（' . kh_every_label($e) . '）が条文の範囲（' . kh_every_label(array($k['range'][1], 'm')) . 'まで）を超えています';
        if ($m < $k['range'][0] - 0.01 && $k['range'][0] > 1) return '会社の周期（' . kh_every_label($e) . '）が条文の範囲（おおむね' . kh_every_label(array($k['range'][0], 'm')) . 'から）より短くなっています。特定行政庁の定めを確かめてください';
    }
    return '';
}
function kh_level(string $date, int $soon): string { if ($date === '') return ''; $n = kh_days(kh_today(), $date); return $n < 0 ? 'over' : ($n <= $soon ? 'near' : ''); }
/**
 * 予定1件の次の期限の目安。
 * 戻り値: ['next' => Y-m-d|'', 'every' => 周期|null, 'src' => company|law|'', 'last' => 記録|null, 'lv' => over|near|ok|none|noevery|nocycle|done|'', 'note' => 言葉, 'warn' => 言葉]
 */
function kh_plan_next(array $p): array
{
    $k = kh_k((string)$p['kind']);
    [$e, $src] = kh_plan_every($p);
    $last = kh_one('SELECT * FROM records WHERE plan_id = ? ORDER BY done_on DESC, id DESC LIMIT 1', array((int)$p['id']));
    $out = array('next' => '', 'every' => $e, 'src' => $src, 'last' => $last, 'lv' => '', 'note' => '', 'warn' => kh_every_warn($p));
    if (!empty($k['nocycle'])) return array('lv' => 'nocycle', 'note' => '作業開始前などに点検するもので、周期では数えません') + $out;
    if (!empty($k['once'])) {
        if ($last) return array('lv' => 'done', 'note' => '一度だけの検査で、済んでいます（' . $last['done_on'] . '）') + $out;
        if ($p['start_on'] === '') return array('lv' => 'none', 'note' => '起点の日（使用開始の日）を入れると、検査の期間の目安を出します') + $out;
        $from = kh_add_months((string)$p['start_on'], $k['once'][0]); $to = date('Y-m-d', strtotime(kh_add_months($from, $k['once'][1]) . ' 12:00 -1 day'));
        return array('next' => $to, 'lv' => kh_level($to, kh_soon_days()) ?: 'ok', 'note' => $from . ' から ' . $to . ' までに受ける（使用開始後' . $k['once'][0] . '月を経過した日から' . $k['once'][1] . '月間）') + $out;
    }
    if ($last && $last['next_on'] !== '') { $next = (string)$last['next_on']; $note = '記録に入れた次の予定日'; }
    elseif (!$e) return array('lv' => 'noevery', 'note' => '周期を入れてください（' . ($k['range'] ? '条文の範囲：' . kh_every_label(array($k['range'][0], 'm')) . '〜' . kh_every_label(array($k['range'][1], 'm')) : '法令の周期が無い種類') . '）') + $out;
    elseif ($last) { $next = kh_add((string)$last['done_on'], $e); $note = kh_every_label($e) . 'ごと（' . ($src === 'company' ? '会社の定め' : '法令') . (!empty($k['yearly']) && $src === 'law' ? '・毎年1回を前回から1年で数えた目安' : '') . '）'; }
    elseif ($p['start_on'] !== '') { $next = (string)$p['start_on']; $note = '初回の予定（起点の日）'; }
    else return array('lv' => 'none', 'note' => '点検の記録がありません（前回の実施日を入れるか、起点の日を入れてください）') + $out;
    return array('next' => $next, 'lv' => kh_level($next, kh_soon_days()) ?: 'ok', 'note' => $note) + $out;
}
/** 期限が過ぎた・近い・記録が無い・周期が無い予定（$all なら全部）。 */
function kh_due(bool $all = false, string $where = '', array $a = array()): array
{
    $out = array();
    foreach (kh_active_plans($where, $a) as $p) {
        $n = kh_plan_next($p);
        if ($all || in_array($n['lv'], array('over', 'near', 'none', 'noevery'), true)) $out[] = array('p' => $p, 'n' => $n);
    }
    $rank = array('over' => 0, 'none' => 1, 'noevery' => 2, 'near' => 3, 'ok' => 4, 'done' => 5, 'nocycle' => 6, '' => 7);
    usort($out, fn($x, $y) => array($rank[$x['n']['lv']] ?? 9, (string)$x['n']['next']) <=> array($rank[$y['n']['lv']] ?? 9, (string)$y['n']['next']));
    return $out;
}
/** 指摘があって、処置を終えた日が入っていない記録。 */
function kh_open_findings(): array
{
    return kh_all("SELECT r.*, p.kind, p.label, p.equip_id, e.name ename, s.name sname FROM records r JOIN plans p ON p.id = r.plan_id JOIN equips e ON e.id = p.equip_id JOIN sites s ON s.id = e.site_id WHERE r.result IN ('ari','shiyou_teishi') AND r.action_on = '' ORDER BY r.done_on");
}
/**
 * 報告がまだのもの。
 *   each … 点検のたびに報告する種類（建築基準法 第12条）で、報告した日が空の記録
 *   fire … 消防用設備等の報告（拠点ごと。最後に報告した日＋1年か3年）
 */
function kh_due_reports(): array
{
    $each = array();
    foreach (kh_all("SELECT r.*, p.kind, p.label, p.equip_id, e.name ename, s.name sname FROM records r JOIN plans p ON p.id = r.plan_id JOIN equips e ON e.id = p.equip_id JOIN sites s ON s.id = e.site_id WHERE r.reported_on = '' ORDER BY r.done_on") as $r)
        if (!empty(kh_k((string)$r['kind'])['report_each'])) $each[] = $r;
    return array('each' => $each, 'fire' => kh_fire_reports());
}
/** 消防用設備等の点検の結果の報告（拠点ごと）。戻り値: [['site' => 拠点, 'months' => 1年か3年, 'last' => 最後に報告した日, 'next' => 次の報告の目安, 'lv' => ..., 'unreported' => 報告した日が空の点検の数]] */
function kh_fire_reports(): array
{
    $out = array();
    foreach (kh_all("SELECT DISTINCT s.* FROM sites s JOIN equips e ON e.site_id = s.id JOIN plans p ON p.equip_id = e.id WHERE p.kind = 'shoubou' AND IFNULL(p.stopped, 0) = 0 AND e.status = '' ORDER BY s.name") as $s) {
        $months = (int)(kh_fire_classes()[$s['fire_class']]['months'] ?? 0);
        $last = (string)(kh_one("SELECT MAX(r.reported_on) d FROM records r JOIN plans p ON p.id = r.plan_id JOIN equips e ON e.id = p.equip_id WHERE e.site_id = ? AND p.kind = 'shoubou' AND r.reported_on <> ''", array((int)$s['id']))['d'] ?? '');
        $first = (string)(kh_one("SELECT MIN(r.done_on) d FROM records r JOIN plans p ON p.id = r.plan_id JOIN equips e ON e.id = p.equip_id WHERE e.site_id = ? AND p.kind = 'shoubou'", array((int)$s['id']))['d'] ?? '');
        $un = (int)kh_one("SELECT COUNT(*) n FROM records r JOIN plans p ON p.id = r.plan_id JOIN equips e ON e.id = p.equip_id WHERE e.site_id = ? AND p.kind = 'shoubou' AND r.reported_on = '' AND r.done_on > ?", array((int)$s['id'], $last))['n'];
        if (!$months) { $out[] = array('site' => $s, 'months' => 0, 'last' => $last, 'next' => '', 'lv' => 'noclass', 'unreported' => $un); continue; }
        if ($last !== '') { $next = kh_add_months($last, $months); $lv = kh_level($next, kh_soon_days()) ?: 'ok'; }
        else { $next = ''; $lv = $first !== '' ? 'none' : ''; }
        $out[] = array('site' => $s, 'months' => $months, 'last' => $last, 'next' => $next, 'lv' => $lv, 'unreported' => $un);
    }
    return $out;
}
/** 記録の保存の期限の目安（条文で確かめた年数があるものだけ）。 */
function kh_keep_until(array $r, string $kind): string { $y = (int)kh_k($kind)['keep']; return $y > 0 && $r['done_on'] !== '' ? kh_add_months((string)$r['done_on'], $y * 12) : ''; }
/**
 * 年間の予定（1年分・月ごと）。予定ごとに、その年の記録（済）と、次の期限の目安から周期で先へ数えた予定（予）を月に置く。
 * 戻り値: [['p' => 予定, 'n' => kh_plan_next, 'm' => [1..12 => ['done' => [日付], 'plan' => [日付], 'over' => [日付]]]]]
 */
function kh_schedule(int $year, string $where = '', array $a = array()): array
{
    $out = array(); $y0 = sprintf('%04d-01-01', $year); $y1 = sprintf('%04d-12-31', $year);
    foreach (kh_active_plans($where, $a) as $p) {
        $n = kh_plan_next($p); $m = array();
        for ($i = 1; $i <= 12; $i++) $m[$i] = array('done' => array(), 'plan' => array(), 'over' => array());
        foreach (kh_all('SELECT done_on FROM records WHERE plan_id = ? AND done_on BETWEEN ? AND ?', array((int)$p['id'], $y0, $y1)) as $r) $m[(int)substr((string)$r['done_on'], 5, 2)]['done'][] = $r['done_on'];
        $d = (string)$n['next']; $guard = 0;
        while ($d !== '' && $d <= $y1 && $guard++ < 400) {
            if ($d >= $y0) $m[(int)substr($d, 5, 2)][$d < kh_today() ? 'over' : 'plan'][] = $d;
            if (!$n['every']) break;
            $d = kh_add($d, $n['every']);
        }
        $out[] = array('p' => $p, 'n' => $n, 'm' => $m);
    }
    return $out;
}
/**
 * 業者への依頼：その月に期限の目安が来る予定（と、過ぎている予定）を業者ごとにまとめる。
 * 戻り値: [vendor_id => ['v' => 業者|null, 'items' => [['p' =>, 'n' =>]]]]
 */
function kh_requests(string $ym): array
{
    $out = array(); $end = date('Y-m-t', strtotime($ym . '-01'));
    foreach (kh_due(true) as $x) {
        $nx = (string)$x['n']['next'];
        if ($nx === '' || $nx > $end || ($nx < $ym . '-01' && $x['n']['lv'] !== 'over')) continue;
        $vid = (int)($x['p']['vendor_id'] ?: $x['p']['evendor']);
        $out[$vid] = $out[$vid] ?? array('v' => kh_get('vendors', $vid), 'items' => array());
        $out[$vid]['items'][] = $x;
    }
    ksort($out);
    if (isset($out[0])) { $z = $out[0]; unset($out[0]); $out[0] = $z; }   // 業者が決まっていないものは最後
    return $out;
}
/** 業者へのメールの下書き（画面に出すだけ。送らない）。 */
function kh_request_text(?array $v, array $items, string $ym): string
{
    [$y, $m] = array_map('intval', explode('-', $ym));
    $t = ($v ? $v['name'] . ($v['person'] !== '' ? "\n" . $v['person'] . ' 様' : ' ご担当者様') : '（業者名） ご担当者様') . "\n\n"
       . 'いつもお世話になっております。' . KH_ORG_NAME . "です。\n" . $y . '年' . $m . "月に時期を迎える次の点検について、実施の日程のご調整をお願いいたします。\n\n";
    foreach ($items as $i => $x) {
        $p = $x['p']; $n = $x['n'];
        $t .= ($i + 1) . '. ' . $p['sname'] . '　' . $p['ename'] . ($p['location'] !== '' ? '（' . $p['location'] . '）' : '') . "\n"
            . '   ' . kh_plan_name($p) . "\n"
            . '   前回 ' . ($n['last']['done_on'] ?? '記録なし') . '／次の時期の目安 ' . ($n['next'] ?: '—') . ($n['lv'] === 'over' ? '（過ぎています）' : '') . "\n";
    }
    return $t . "\nご都合のよい日をいくつかお知らせください。点検の結果の報告書は、PDF でいただけると助かります。\nよろしくお願いいたします。\n";
}

/* ================= 写真・PDF ================= */
/** 送られたファイルを確かめて置く。戻り値は [files の id（0 は失敗）, エラー]。 */
function kh_store_upload(array $f, string $owner, int $owner_id): array
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return array(0, '');
    if ($f['error'] !== UPLOAD_ERR_OK) return array(0, 'ファイルを受け取れませんでした（大きすぎる可能性があります）。');
    if ((int)$f['size'] > KH_UPLOAD_MB * 1024 * 1024) return array(0, 'ファイルが大きすぎます（' . KH_UPLOAD_MB . 'MB まで）。');
    $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 8);
    $types = array('%PDF' => array('application/pdf', 'pdf'), "\xFF\xD8\xFF" => array('image/jpeg', 'jpg'), "\x89PNG" => array('image/png', 'png'));
    $t = null; foreach ($types as $sig => $tt) if (str_starts_with($head, $sig)) $t = $tt;
    if (!$t) return array(0, '写真（JPEG・PNG）か PDF だけを置けます。');
    $dir = kh_dir() . '/files'; if (!is_dir($dir)) mkdir($dir, 0700, true);
    $stored = bin2hex(random_bytes(12)) . '.' . $t[1];
    if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $stored) && !@rename($f['tmp_name'], $dir . '/' . $stored)) return array(0, 'ファイルを保存できませんでした。khoutei_data/ に書けるか確かめてください。');
    $name = mb_substr(preg_replace('/[\x00-\x1f\/\\\\]/u', '', (string)$f['name']) ?: ('file.' . $t[1]), 0, 120);
    $id = kh_insert('files', array('owner' => $owner, 'owner_id' => $owner_id, 'name' => $name, 'stored' => $stored, 'mime' => $t[0], 'size' => (int)$f['size']));
    return array($id, '');
}
function kh_delete_file(int $id): void { $f = kh_get('files', $id); if (!$f) return; @unlink(kh_dir() . '/files/' . basename((string)$f['stored'])); kh_exec('DELETE FROM files WHERE id = ?', array($id)); }
function kh_delete_files_of(string $owner, int $id): void { foreach (kh_files_of($owner, $id) as $f) kh_delete_file((int)$f['id']); }
function kh_page_file(int $id): void
{
    $f = kh_get('files', $id); $path = $f ? kh_dir() . '/files/' . basename((string)$f['stored']) : '';
    if (!$f || !is_file($path)) { http_response_code(404); echo '見つかりません'; return; }
    header('Content-Type: ' . $f['mime']); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=600');
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode((string)$f['name'])); header('Content-Length: ' . filesize($path));
    readfile($path);
}
function kh_files_html(array $fs, bool $del = false): string
{
    if (!$fs) return '';
    $o = '<div class="files">';
    foreach ($fs as $f) {
        $u = h(kh_u('file', array('id' => $f['id'])));
        $o .= '<div class="file">' . (str_starts_with((string)$f['mime'], 'image/') ? '<a href="' . $u . '" target="_blank"><img src="' . $u . '" alt="' . h($f['name']) . '" loading="lazy"></a>' : '<a class="pdf" href="' . $u . '" target="_blank">PDF</a>')
            . '<span>' . h(mb_strimwidth((string)$f['name'], 0, 34, '…')) . '</span>' . ($del ? '<button class="btn gray sm" name="del_file" value="' . (int)$f['id'] . '" onclick="return confirm(\'このファイルを消しますか？\')">消す</button>' : '') . '</div>';
    }
    return $o . '</div>';
}

/* ================= 画面の共通部品 ================= */
function kh_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    $robots = !KH_DEMO;   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(KH_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#1d4469;--ink:#17202a;--mut:#5a6672;--line:#dbe3ea;--paper:#f5f8fb;--soft:#e4edf6}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1180px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:16.5px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #c9d3dc}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px}.btn[disabled]{opacity:.5}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.none,.lv.bad{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near,.lv.noevery,.lv.warn{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok,.lv.good{background:#e6f1fa;color:#1d4469;border:1px solid #a9c9e6}.lv.gray{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}'
       . 'input[type=text],input[type=password],input[type=search],input[type=file],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:12px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#edf3f8;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}td.d{white-space:nowrap}'
       . 'table.cal td,table.cal th{text-align:center;padding:5px 3px;font-size:12px;border:1px solid var(--line)}table.cal td.l{text-align:left;min-width:190px;font-size:12.5px}table.cal td.now{background:#f3f8fd}.mk{display:inline-block;border-radius:5px;padding:0 5px;margin:1px;font-weight:800;font-size:11.5px}.mk.done{background:#e6f1fa;color:#1d4469}.mk.plan{background:#fff;border:1px solid #9bb7d1;color:#1d4469}.mk.over{background:#fdeaea;color:#a11d1d}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#edf4fb;border:1px solid #b9d2ea;color:#173a5c;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e6f1fa;border:1px solid #a9c9e6;color:#1d4469;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto;max-width:100%}.bar input[type=search]{max-width:320px}li{overflow-wrap:anywhere}'
       . 'details.box{background:#f6f9fc;border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
       . '.files{display:flex;gap:10px;flex-wrap:wrap;margin:8px 0}.file{display:flex;flex-direction:column;gap:4px;width:150px;font-size:12px;color:var(--mut)}.file img{width:150px;height:110px;object-fit:cover;border-radius:10px;border:1px solid var(--line)}.file a.pdf{display:flex;align-items:center;justify-content:center;width:150px;height:110px;border-radius:10px;border:1px solid var(--line);background:#f6f9fc;font-weight:900;text-decoration:none;font-size:20px}'
       . 'textarea.draft{min-height:260px;font-size:14px}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}.scroll-x>table{min-width:680px}}'
       . '@media print{header.top,.noprint,footer,.demo{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}
function kh_top(string $on = ''): void
{
    $tabs = array('' => 'ホーム', 'equips' => '拠点と設備', 'due' => '期限の一覧', 'schedule' => '年間の予定', 'reports' => '報告', 'requests' => '業者への依頼', 'vendors' => '業者');
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(kh_u()) . '"><img src="khoutei-mascot.png" width="32" height="36" alt="Kurage"><span>' . KH_NAME . '<small>' . h(KH_ORG_NAME) . '</small></span></a>';
    if ($on !== 'login') { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(kh_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (KH_DEMO) echo '<div class="demo">これはデモです。入っているのは架空のビル1棟と工場1か所の見本のデータで、あなた専用です（ほかの人には見えません）。2日たつと消えます。点検の記録を足したり、年間の予定や点検記録簿を印刷したりして試せます。</div>';
}
function kh_foot(): void
{
    echo '<p class="mut noprint" style="margin-top:16px">周期・期限・保存期間の表示は、入れた日付と、条文で確かめた周期（または会社が入れた特定行政庁・保安規程などの定め）から出した<b>目安</b>です。最終判断は管理者・点検業者・所管の行政が行います。条文の出どころは <a href="' . h(kh_u('rules')) . '">決まりと出どころ</a> に載せています。</p>';
    echo '</div><footer>' . KH_NAME;
    if (!KH_DEMO && kh_in()) echo '　<a href="' . h(kh_u('settings')) . '">設定</a>　<a href="' . h(kh_u('logout')) . '">ログアウト</a>';
    if (KH_DEMO) echo '　<a href="' . h(kh_u('settings')) . '">設定</a><p style="margin:6px 0">これはデモです。<a href="./#ref=khoutei-demo-foot">製品の説明を見る</a></p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    echo '</footer></body></html>';
}
function kh_csrf(): string { if (empty($_SESSION['kh_csrf'])) $_SESSION['kh_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['kh_csrf']) . '">'; }
function kh_csrf_ok(): bool { return isset($_SESSION['kh_csrf'], $_POST['csrf']) && hash_equals((string)$_SESSION['kh_csrf'], (string)$_POST['csrf']); }
/* 入った印は、置いた場所と合言葉に結び付ける（同じドメインに2つ置いても、片方の印でもう片方に入れない。合言葉を変えると前の印は使えない） */
function kh_sess_key(): string { return hash('sha256', __DIR__ . "\0" . (string)KH_PASS); }
function kh_in(): bool { return KH_DEMO || (KH_PASS !== '' && hash_equals(kh_sess_key(), (string)($_SESSION['kh_in'] ?? ''))); }
function kh_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function kh_go(string $url): void { header('Location: ' . $url); }
function kh_404(string $why = '見つかりません'): void { http_response_code(404); kh_head($why . '｜' . KH_NAME); kh_top(''); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(kh_u()) . '">はじめの画面へ</a></div>'; kh_foot(); }
function kh_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . h($err) . '</div>' : ''); }
/** 期限の表示。 */
function kh_lv(string $lv, string $date): string
{
    if ($lv === 'none') return '<span class="lv none">記録が無い</span>';
    if ($lv === 'noevery') return '<span class="lv noevery">周期が未設定</span>';
    if ($lv === 'nocycle') return '<span class="lv gray">周期で数えない</span>';
    if ($lv === 'done') return '<span class="lv gray">済み（一度だけ）</span>';
    if ($lv === 'noclass') return '<span class="lv noevery">区分が未設定</span>';
    if ($date === '') return '<span class="mut">—</span>';
    $n = kh_days(kh_today(), $date);
    return '<b>' . h($date) . '</b><br>' . ($n < 0 ? '<span class="lv over">' . (-$n) . '日過ぎた</span>' : ($lv === 'near' ? '<span class="lv near">あと' . $n . '日</span>' : '<span class="lv ok">あと' . $n . '日</span>'));
}
function kh_result_tag(string $r): string { return '<span class="lv ' . ($r === 'nashi' ? 'good' : ($r === '' ? 'gray' : ($r === 'keibi' ? 'warn' : 'bad'))) . '">' . h(kh_results()[$r] ?? $r) . '</span>'; }

/* ----- 欄を描く・読む ----- */
function kh_fields(array $spec, array $v, array $ctx = array()): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        $opts = $f['o'] ?? array();
        if ($k === 'kind' && !empty($ctx['kinds'])) $opts = $ctx['kinds'];
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : '');
        if ($t === 'check') { $o .= '<div class="' . $w . '"><label class="c"><input type="checkbox" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . (!empty($f['help']) ? '<p class="mut" style="margin:0 0 0 24px">' . h($f['help']) . '</p>' : '') . '</div>'; continue; }
        $o .= '<div class="' . $w . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if (in_array($t, array('select', 'site', 'vendor'), true)) {
            if ($t === 'site') { $opts = array('' => '（選ぶ）'); foreach (kh_all('SELECT id, name FROM sites ORDER BY name') as $x) $opts[(string)$x['id']] = $x['name']; }
            if ($t === 'vendor') { $opts = array('' => '（なし）'); foreach (kh_all('SELECT id, name FROM vendors ORDER BY name') as $x) $opts[(string)$x['id']] = $x['name']; }
            $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($opts as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>';
        } elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : '') . '>' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($val) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : ($t === 'date' ? ' placeholder="2026-04-01"' : '')) . ($t === 'date' || $t === 'num' ? ' inputmode="' . ($t === 'num' ? 'numeric' : 'text') . '" autocomplete="off"' : '') . '>';
        if (!empty($f['help'])) $o .= '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>';
        $o .= '</div>';
    }
    return $o . '</div>';
}
/** 送られた値を欄の決まりで読む。日付は Y-m-d に揃える。戻り値は [値, エラー]。 */
function kh_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $raw = trim((string)($src[$k] ?? ''));
        if ($t === 'check') { $v[$k] = !empty($src[$k]) ? 1 : 0; continue; }
        if (in_array($t, array('site', 'vendor'), true)) { $v[$k] = (int)$raw ?: null; if (!empty($f['req']) && !$v[$k] && !$err) $err = $f['l'] . 'を選んでください。'; continue; }
        if ($t === 'date' && $raw !== '') { $d = kh_date($raw); if ($d === '' && !$err) $err = $f['l'] . 'は 2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'num' && $raw !== '') { $raw = mb_convert_kana($raw, 'n', 'UTF-8'); if (!preg_match('/^\d{1,4}$/', $raw) && !$err) $err = $f['l'] . 'は数で入れてください。'; }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) $raw = '';
        if (!empty($f['req']) && $raw === '' && !$err) $err = $f['l'] . ($t === 'select' ? 'を選んでください。' : 'を入れてください。');
        $v[$k] = mb_substr($raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    return array($v, $err);
}

/* ================= 入口 ================= */
if (PHP_SAPI !== 'cli' || getenv('KH_WEB_TEST')) {
    session_set_cookie_params(array('lifetime' => 0, 'path' => rtrim(str_replace('\\', '/', dirname(kh_self())), '/') . '/', 'secure' => kh_https(), 'httponly' => true, 'samesite' => 'Lax'));
    session_name('khoutei'); session_start();
    $p = (string)($_GET['p'] ?? '');
    if (($_GET['api'] ?? '') === 'mcp') { kh_api_mcp(); exit; }
    if ($p === 'login' || !kh_in()) { kh_page_login(); exit; }
    $id = (int)($_GET['id'] ?? 0);
    switch ($p) {
        case 'settings': kh_page_settings(); break;
        case 'rules': kh_page_rules(); break;
        case 'equips': kh_page_equips(); break;
        case 'site': kh_page_site($id); break;
        case 'site_edit': kh_page_site_edit($id); break;
        case 'equip': kh_page_equip($id); break;
        case 'equip_edit': kh_page_equip_edit($id); break;
        case 'plan_edit': kh_page_plan_edit($id); break;
        case 'record_edit': kh_page_record_edit($id); break;
        case 'vendors': kh_page_vendors(); break;
        case 'vendor_edit': kh_page_vendor_edit($id); break;
        case 'due': kh_page_due(); break;
        case 'schedule': kh_page_schedule(); break;
        case 'reports': kh_page_reports(); break;
        case 'requests': kh_page_requests(); break;
        case 'print': kh_page_print(); break;
        case 'csv': kh_page_csv(); break;
        case 'import': kh_page_import(); break;
        case 'file': kh_page_file($id); break;
        case 'logout': $_SESSION = array(); kh_go(kh_u()); break;
        default: kh_page_home();
    }
}

/* ================= 画面 ================= */
function kh_page_login(): void
{
    $err = '';
    if (kh_post()) {
        if (KH_PASS !== '' && hash_equals((string)KH_PASS, (string)($_POST['pass'] ?? ''))) { session_regenerate_id(true); $_SESSION['kh_in'] = kh_sess_key(); kh_go(kh_u()); return; }
        $err = KH_PASS === '' ? '合言葉（KH_PASS）が設定されていません。khoutei_config.php に書いてください。' : '合言葉が違います。';
        usleep(600000);
    }
    kh_head('ログイン｜' . KH_NAME); kh_top('login');
    echo '<div class="card" style="max-width:420px;margin:30px auto"><h1>ログイン</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . '<form method="post"><label class="f">合言葉</label><input type="password" name="pass" autocomplete="current-password" autofocus><p style="margin-top:12px"><button class="btn">入る</button></p></form>'
       . '<p class="mut">合言葉は、設備の管理を受け持つ人にだけ伝えてください。</p></div>';
    kh_foot();
}

function kh_page_home(): void
{
    $due = kh_due(); $rp = kh_due_reports(); $of = kh_open_findings();
    $cnt = fn(string $lv) => count(array_filter($due, fn($x) => $x['n']['lv'] === $lv));
    $nf = count(array_filter($rp['fire'], fn($x) => in_array($x['lv'], array('over', 'near', 'none', 'noclass'), true)));
    kh_head('ホーム｜' . KH_NAME); kh_top('');
    echo '<div class="card"><h1>建物と設備の法定点検の台帳</h1><p class="mut">拠点（建物）と設備を台帳にし、設備ごとに法令で決まった点検の予定を置きます。点検の記録（実施日・業者・結果・指摘への処置・報告した日・報告書の PDF）を入れると、次の期限の目安と、報告がまだのものを一覧にします。</p>';
    if (!kh_one('SELECT id FROM equips LIMIT 1')) echo '<div class="note">はじめに「拠点と設備」で拠点（建物）を足し、設備を登録してください。設備の画面に、その種類に当てはまる法定点検が出るので、「予定に足す」で予定を置きます。設備は CSV でまとめて取り込めます。</div>';
    $st = fn(string $href, int $n, string $label, bool $bad = true) => '<a class="stat" href="' . h($href) . '"><b' . ($n && $bad ? ' class="ng"' : '') . '>' . $n . '</b><span>' . $label . '</span></a>';
    echo '<div class="grid4" style="margin-top:8px">'
       . $st(kh_u('equips'), (int)kh_one("SELECT COUNT(*) n FROM equips WHERE status = ''")['n'], '台帳の設備（拠点 ' . (int)kh_one('SELECT COUNT(*) n FROM sites')['n'] . '）', false)
       . $st(kh_u('due'), $cnt('over'), '期限が過ぎた点検') . $st(kh_u('due'), $cnt('near'), '期限が ' . kh_soon_days() . '日以内の点検')
       . $st(kh_u('due'), $cnt('none') + $cnt('noevery'), '記録が無い・周期が未設定の予定')
       . $st(kh_u('reports'), count($rp['each']), '報告した日が入っていない点検（建築基準法 第12条）')
       . $st(kh_u('reports') . '#fire', $nf, '消防用設備等の点検の報告が近い・過ぎた・まだの拠点')
       . $st(kh_u('due') . '#findings', count($of), '指摘があって処置がまだの記録')
       . $st(kh_u('requests'), array_sum(array_map(fn($x) => count($x['items']), kh_requests(date('Y-m', strtotime(date('Y-m-01') . ' +1 month'))))), '来月の業者への依頼（点検の数）', false)
       . '</div></div>';
    if ($due) {
        echo '<div class="card"><div class="bar"><h2 style="margin:0">期限が過ぎた・近い点検</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(kh_u('due')) . '">期限の一覧</a></div><div class="scroll-x" style="margin-top:8px"><table><tr><th>次の期限の目安</th><th>拠点・設備</th><th>点検</th><th>前回</th></tr>';
        foreach (array_slice($due, 0, 12) as $x) echo '<tr><td class="d">' . kh_lv($x['n']['lv'], (string)$x['n']['next']) . '</td><td><a href="' . h(kh_u('equip', array('id' => $x['p']['equip_id']))) . '"><b>' . h($x['p']['ename']) . '</b></a><br><span class="mut">' . h($x['p']['sname']) . '</span></td><td>' . h(kh_plan_name($x['p'])) . '<br><span class="mut">' . h($x['n']['note']) . '</span></td><td class="d">' . h($x['n']['last']['done_on'] ?? '—') . '</td></tr>';
        echo '</table></div></div>';
    }
    echo '<div class="card"><h2>日常点検は Kurage 点検で</h2><p class="mut">消火器・フォークリフトの始業前点検のような日常の見回りは、設備に貼った QR コードをスマホで撮ると点検表が開く <a href="https://proto.exbridge.jp/ktenken/" target="_blank" rel="noopener">Kurage 点検</a> で記録できます。この台帳は、法令で決まった点検の予定と記録・報告の期限を受け持ちます。</p></div>';
    kh_foot();
}

function kh_page_settings(): void
{
    $msg = '';
    if (kh_post() && kh_csrf_ok()) { $n = (int)($_POST['soon_days'] ?? 0); if ($n > 0 && $n < 400) kh_set('soon_days', (string)$n); $msg = '保存しました。'; }
    kh_head('設定｜' . KH_NAME); kh_top('');
    echo '<div class="card" style="max-width:720px"><h1>設定</h1>' . kh_msgs($msg, '') . '<form method="post">' . kh_csrf()
       . '<label class="f">「近い」とみる日数</label><input type="text" name="soon_days" value="' . kh_soon_days() . '" inputmode="numeric"><p class="mut">初めは30日です。業者の予約に時間がかかるときは長めにしてください。</p>'
       . '<p style="margin-top:12px"><button class="btn">保存</button></p></form>'
       . '<h2 style="margin-top:18px">会社の名前・合言葉・AI の窓口</h2><p class="mut">khoutei_config.php に書きます（KH_ORG_NAME・KH_PASS・KH_API_TOKEN）。</p></div>';
    kh_foot();
}

function kh_page_rules(): void
{
    kh_head('決まりと出どころ｜' . KH_NAME); kh_top('');
    echo '<div class="card"><h1>決まりと出どころ</h1><p class="mut">e-Gov 法令API で条文を確かめ、短くしたものです。目安で、最終判断は管理者・点検業者・所管の行政が行います。条文は e-Gov 法令検索で確かめてください。周期が特定行政庁・保安規程・告示で決まるものは、条文で確かめた範囲だけを書き、周期は会社が入れます。</p>';
    $groups = array();
    foreach (kh_kinds() as $key => $k) $groups[$k['law'] !== '' ? kh_laws()[$k['law']]['name'] : 'その他'][$key] = $k;
    foreach ($groups as $g => $ks) {
        echo '<h2 style="margin-top:14px">' . h($g) . '</h2><div class="scroll-x"><table><tr><th>点検の種類</th><th>周期</th><th>点検する人</th><th>報告</th><th>記録の保存</th></tr>';
        foreach ($ks as $k) echo '<tr><td><b>' . h($k['name']) . '</b><br><span class="mut">' . h($k['basis']) . '</span></td><td>' . ($k['every'] ? '<b>' . h(kh_every_label($k['every'])) . 'ごと</b><br>' : (!empty($k['nocycle']) ? '' : '<b>会社が入れる</b><br>')) . '<span class="mut">' . h($k['every_note']) . '</span></td><td>' . h($k['who'] ?: '—') . '</td><td>' . h($k['report'] ?: '定期の報告の決まりなし') . '</td><td>' . h($k['keep_note'] ?: ($k['keep'] ? $k['keep'] . '年' : '—')) . '</td></tr>';
        echo '</table></div>';
    }
    echo '<h2 style="margin-top:14px">浄化槽の保守点検の期間（浄化槽法施行規則 第6条第2項の表から）</h2><div class="scroll-x"><table><tr><th>処理方式・浄化槽の種類</th><th>期間ごとに1回以上</th></tr>';
    foreach (kh_jouka_periods() as $l => $e) echo '<tr><td>' . h($l) . '</td><td>' . h(kh_every_label($e)) . '</td></tr>';
    echo '</table></div><p class="mut">みなし浄化槽（単独処理）は同条第1項の表（全ばっ気方式で3月・2月・1月など）、環境大臣が定める浄化槽は環境大臣が定める回数です。</p>';
    echo '<h2 style="margin-top:14px">確かめていないもの（未確認）</h2><ul class="mut"><li>消防用設備等の点検の期間（消防庁長官の告示）と、点検結果報告書の様式。この台帳は報告書の様式を作りません</li><li>自家用電気工作物の保安管理業務を外部に委託するときの点検の頻度（告示）</li><li>建築基準法 第12条の調査・検査の項目と判定基準（国土交通大臣の告示）と、各特定行政庁が定める報告の時期</li><li>高圧ガス保安法の保安検査・定期自主検査</li></ul>';
    echo '<h2 style="margin-top:14px">確かめた法令と版</h2><ul class="mut">';
    foreach (kh_laws() as $k => $l) echo '<li><a href="' . h(kh_law_url($k)) . '" target="_blank" rel="noopener">' . h($l['name']) . '</a>（' . h($l['ver']) . '）</li>';
    echo '</ul></div>';
    kh_foot();
}

/* ----- 拠点と設備 ----- */
function kh_page_equips(): void
{
    $q = trim((string)($_GET['q'] ?? '')); $sid = (int)($_GET['site'] ?? 0); $cat = (string)($_GET['cat'] ?? ''); $all = !empty($_GET['all']);
    $sql = 'SELECT e.*, s.name sname, v.name vname FROM equips e JOIN sites s ON s.id = e.site_id LEFT JOIN vendors v ON v.id = e.vendor_id WHERE 1'; $p = array();
    if (!$all) $sql .= " AND e.status <> 'tekkyo'";
    if ($sid) { $sql .= ' AND e.site_id = ?'; $p[] = $sid; }
    if ($cat !== '') { $sql .= ' AND e.category = ?'; $p[] = $cat; }
    if ($q !== '') { $sql .= ' AND (e.name LIKE ? OR e.location LIKE ? OR e.mgmt_no LIKE ? OR e.model LIKE ? OR e.maker LIKE ?)'; $l = '%' . $q . '%'; array_push($p, $l, $l, $l, $l, $l); }
    $es = kh_all($sql . ' ORDER BY s.name, e.category, e.name', $p);
    $sites = kh_all('SELECT * FROM sites ORDER BY name');
    kh_head('拠点と設備｜' . KH_NAME); kh_top('equips');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">拠点（建物）</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kh_u('site_edit')) . '">＋ 拠点を足す</a></div>';
    if ($sites) {
        echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>拠点</th><th>用途・規模</th><th>防火対象物の区分</th><th class="n">設備</th><th>期限が過ぎた・近い</th></tr>';
        foreach ($sites as $s) {
            $d = kh_due(false, 'e.site_id = ?', array((int)$s['id']));
            $ov = count(array_filter($d, fn($x) => $x['n']['lv'] === 'over')); $nr = count(array_filter($d, fn($x) => $x['n']['lv'] === 'near'));
            echo '<tr><td><a href="' . h(kh_u('site', array('id' => $s['id']))) . '"><b>' . h($s['name']) . '</b></a><br><span class="mut">' . h($s['address']) . '</span></td><td>' . h(trim($s['use_kind'] . '　' . $s['floors'] . ($s['area'] !== '' ? '　延べ' . $s['area'] . '平方メートル' : ''))) . ((int)$s['bil_tokutei'] ? '<br><span class="lv gray">建築物衛生法の特定建築物</span>' : '') . '</td><td>' . h($s['fire_class'] === 'tokutei' ? '特定防火対象物（報告 1年に1回）' : ($s['fire_class'] === 'sonota' ? 'その他（報告 3年に1回）' : '未設定')) . '</td><td class="n">' . (int)kh_one("SELECT COUNT(*) n FROM equips WHERE site_id = ? AND status <> 'tekkyo'", array((int)$s['id']))['n'] . '</td><td>' . ($ov ? '<span class="lv over">過ぎた ' . $ov . '</span> ' : '') . ($nr ? '<span class="lv near">近い ' . $nr . '</span>' : '') . (!$ov && !$nr ? '<span class="mut">—</span>' : '') . '</td></tr>';
        }
        echo '</table></div>';
    } else echo '<p class="mut" style="margin-top:8px">拠点がまだありません。建物・工場ごとに足してください。</p>';
    echo '</div>';
    echo '<div class="card"><div class="bar"><h2 style="margin:0">設備</h2><span style="flex:1"></span>' . ($sites ? '<a class="btn sm" href="' . h(kh_u('equip_edit', $sid ? array('site' => $sid) : array())) . '">＋ 設備を足す</a>' : '') . '<a class="btn gray sm" href="' . h(kh_u('import')) . '">CSV で取り込む</a><a class="btn gray sm" href="' . h(kh_u('csv', array('t' => 'equips'))) . '">CSV</a></div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="equips"><input type="search" name="q" value="' . h($q) . '" placeholder="名前・場所・管理番号・型式・メーカー"><select name="site"><option value="">拠点（すべて）</option>';
    foreach ($sites as $s) echo '<option value="' . (int)$s['id'] . '"' . ($sid === (int)$s['id'] ? ' selected' : '') . '>' . h($s['name']) . '</option>';
    echo '</select><select name="cat"><option value="">種類（すべて）</option>';
    foreach (kh_categories() as $k => $l) echo '<option value="' . h($k) . '"' . ($cat === $k ? ' selected' : '') . '>' . h($l) . '</option>';
    echo '</select><label class="c" style="margin:0"><input type="checkbox" name="all" value="1"' . ($all ? ' checked' : '') . '> 撤去した設備も</label><button class="btn gray sm">絞る</button></form>';
    echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>設備</th><th>拠点・場所</th><th>種類</th><th>型式・管理番号</th><th>業者</th><th>次の期限（いちばん近いもの）</th></tr>';
    foreach ($es as $e) {
        $d = kh_due(true, 'p.equip_id = ?', array((int)$e['id'])); $first = null;
        foreach ($d as $x) if ($x['n']['next'] !== '' || in_array($x['n']['lv'], array('none', 'noevery'), true)) { $first = $x; break; }
        echo '<tr><td><a href="' . h(kh_u('equip', array('id' => $e['id']))) . '"><b>' . h($e['name']) . '</b></a>' . ($e['status'] !== '' ? ' <span class="lv gray">' . ($e['status'] === 'kyushi' ? '休止' : '撤去') . '</span>' : '') . '</td><td>' . h($e['sname']) . '<br><span class="mut">' . h($e['location']) . '</span></td><td>' . h(kh_cat((string)$e['category'])) . '</td><td>' . h($e['model']) . '<br><span class="mut">' . h($e['mgmt_no']) . '</span></td><td>' . h($e['vname'] ?? '') . '</td><td class="d">' . ($first ? kh_lv($first['n']['lv'], (string)$first['n']['next']) . '<br><span class="mut">' . h(kh_plan_name($first['p'])) . '</span>' : '<span class="mut">予定なし</span>') . '</td></tr>';
    }
    echo '</table></div>' . (!$es ? '<p class="mut">該当する設備がありません。</p>' : '') . '</div>';
    kh_foot();
}
function kh_page_site_edit(int $id): void
{
    $s = kh_get('sites', $id); if ($id && !$s) { kh_404(); return; }
    $err = ''; $v = $s ?: array();
    if (kh_post()) {
        [$v, $err] = kh_read(kh_spec('site'), $_POST);
        if (!kh_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $s) {
            if (kh_one('SELECT id FROM equips WHERE site_id = ? LIMIT 1', array($id))) $err = 'この拠点には設備があります。先に設備を消すか、別の拠点に移してください。';
            else { kh_exec('DELETE FROM sites WHERE id = ?', array($id)); kh_go(kh_u('equips')); return; }
        }
        if (!$err) { if ($s) kh_update('sites', $id, $v); else $id = kh_insert('sites', $v); kh_go(kh_u('site', array('id' => $id))); return; }
    }
    kh_head(($s ? '拠点を直す' : '拠点を足す') . '｜' . KH_NAME); kh_top('equips');
    echo '<div class="card"><h1>' . ($s ? '拠点を直す' : '拠点を足す') . '</h1>' . kh_msgs('', $err) . '<form method="post">' . kh_csrf() . kh_fields(kh_spec('site'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($s ? kh_u('site', array('id' => $id)) : kh_u('equips')) . '">戻る</a>'
       . ($s ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この拠点を消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kh_foot();
}
function kh_page_site(int $id): void
{
    $s = kh_get('sites', $id); if (!$s) { kh_404(); return; }
    $es = kh_all('SELECT e.*, v.name vname FROM equips e LEFT JOIN vendors v ON v.id = e.vendor_id WHERE e.site_id = ? ORDER BY e.category, e.name', array($id));
    $fc = kh_fire_classes()[$s['fire_class']] ?? kh_fire_classes()[''];
    kh_head($s['name'] . '｜' . KH_NAME); kh_top('equips');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(kh_u('equips')) . '">← 拠点と設備</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($s['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(kh_u('site_edit', array('id' => $id))) . '">直す</a><a class="btn gray sm" target="_blank" href="' . h(kh_u('print', array('f' => 'schedule', 'site' => $id))) . '">年間の予定を印刷</a></div>'
       . '<dl class="meta" style="margin-top:8px"><dt>所在地</dt><dd>' . h($s['address']) . '</dd><dt>用途・規模</dt><dd>' . h(trim($s['use_kind'] . '　' . $s['floors'] . ($s['area'] !== '' ? '　延べ' . $s['area'] . '平方メートル' : ''))) . '</dd><dt>防火対象物の区分</dt><dd>' . h($s['fire_class'] !== '' ? $fc['label'] . '（消防用設備等の点検の報告は ' . ($fc['months'] === 12 ? '1年に1回' : '3年に1回') . '）' : '未設定') . '</dd><dt>建築物衛生法</dt><dd>' . ((int)$s['bil_tokutei'] ? '特定建築物' : '—') . '</dd><dt>管理の担当</dt><dd>' . h(trim($s['manager'] . '　' . $s['tel'])) . '</dd></dl></div>';
    echo '<div class="card"><div class="bar"><h2 style="margin:0">設備（' . count($es) . '）</h2><span style="flex:1"></span><a class="btn sm" href="' . h(kh_u('equip_edit', array('site' => $id))) . '">＋ 設備を足す</a></div><div class="scroll-x" style="margin-top:8px"><table><tr><th>設備</th><th>種類</th><th>場所</th><th>業者</th><th class="n">点検の予定</th></tr>';
    foreach ($es as $e) echo '<tr><td><a href="' . h(kh_u('equip', array('id' => $e['id']))) . '"><b>' . h($e['name']) . '</b></a>' . ($e['status'] !== '' ? ' <span class="lv gray">' . ($e['status'] === 'kyushi' ? '休止' : '撤去') . '</span>' : '') . '</td><td>' . h(kh_cat((string)$e['category'])) . '</td><td>' . h($e['location']) . '</td><td>' . h($e['vname'] ?? '') . '</td><td class="n">' . (int)kh_one('SELECT COUNT(*) n FROM plans WHERE equip_id = ?', array((int)$e['id']))['n'] . '</td></tr>';
    echo '</table></div></div>';
    kh_foot();
}
/** 設備の種類に当てはまる点検の種類（「その他」を除く）。拠点が建築物衛生法の特定建築物でなければ、建築物衛生法の種類は後ろに回す。 */
function kh_kinds_for(string $cat): array { $o = array(); foreach (kh_kinds() as $k => $v) if ($k !== 'sonota' && in_array($cat, $v['cat'], true)) $o[$k] = $v; return $o; }
function kh_page_equip_edit(int $id): void
{
    $e = kh_get('equips', $id); if ($id && !$e) { kh_404(); return; }
    if (!kh_one('SELECT id FROM sites LIMIT 1')) { kh_go(kh_u('site_edit')); return; }
    $err = ''; $v = $e ?: array('site_id' => (int)($_GET['site'] ?? 0));
    if (kh_post()) {
        [$v, $err] = kh_read(kh_spec('equip'), $_POST);
        if (!kh_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $e) {
            foreach (kh_all('SELECT r.id FROM records r JOIN plans p ON p.id = r.plan_id WHERE p.equip_id = ?', array($id)) as $r) kh_delete_files_of('record', (int)$r['id']);
            kh_delete_files_of('equip', $id); kh_exec('DELETE FROM equips WHERE id = ?', array($id)); kh_go(kh_u('equips')); return;
        }
        if (!$err && !kh_get('sites', (int)$v['site_id'])) $err = '拠点を選んでください。';
        if (!$err) { if ($e) kh_update('equips', $id, $v); else $id = kh_insert('equips', $v); kh_go(kh_u('equip', array('id' => $id))); return; }
    }
    kh_head(($e ? '設備を直す' : '設備を足す') . '｜' . KH_NAME); kh_top('equips');
    echo '<div class="card"><h1>' . ($e ? '設備を直す' : '設備を足す') . '</h1>' . kh_msgs('', $err) . '<form method="post">' . kh_csrf() . kh_fields(kh_spec('equip'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($e ? kh_u('equip', array('id' => $id)) : kh_u('equips')) . '">戻る</a>'
       . ($e ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この設備と、点検の予定・記録・写真・PDF を消します。記録には保存の義務があるものがあります（3年・5年など）。撤去しただけなら「状態」を撤去にしてください。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kh_foot();
}
function kh_page_equip(int $id): void
{
    $e = kh_get('equips', $id); if (!$e) { kh_404(); return; }
    $msg = ''; $err = '';
    if (kh_post()) {
        if (!kh_csrf_ok()) $err = '画面を開き直してから、もう一度やってください。';
        elseif (!empty($_POST['add_kind']) && isset(kh_kinds()[$_POST['add_kind']])) { kh_insert('plans', array('equip_id' => $id, 'kind' => (string)$_POST['add_kind'], 'label' => '', 'every_n' => '', 'every_u' => 'm', 'start_on' => '', 'vendor_id' => null, 'basis_note' => '', 'stopped' => 0, 'note' => '')); $msg = '予定に足しました。前回の実施日を記録に入れると、次の期限の目安が出ます。'; }
        elseif (!empty($_POST['del_file'])) { $f = kh_get('files', (int)$_POST['del_file']); if ($f && $f['owner'] === 'equip' && (int)$f['owner_id'] === $id) kh_delete_file((int)$f['id']); $msg = '消しました。'; }
        elseif (isset($_FILES['file'])) { [$fid, $err] = kh_store_upload($_FILES['file'], 'equip', $id); if ($fid) $msg = '置きました。'; elseif ($err === '') $err = 'ファイルを選んでください。'; }
    }
    $s = kh_get('sites', (int)$e['site_id']); $vd = kh_get('vendors', (int)$e['vendor_id']);
    $plans = kh_all('SELECT * FROM plans WHERE equip_id = ? ORDER BY stopped, id', array($id));
    kh_head($e['name'] . '｜' . KH_NAME); kh_top('equips');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(kh_u('site', array('id' => $e['site_id']))) . '">← ' . h($s['name'] ?? '') . '</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($e['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(kh_u('equip_edit', array('id' => $id))) . '">直す</a><a class="btn gray sm" target="_blank" href="' . h(kh_u('print', array('f' => 'equip', 'id' => $id))) . '">点検記録簿を印刷</a></div>' . kh_msgs($msg, $err)
       . '<div class="grid2" style="margin-top:8px"><dl class="meta"><dt>種類</dt><dd>' . h(kh_cat((string)$e['category'])) . '</dd><dt>拠点・場所</dt><dd>' . h(($s['name'] ?? '') . '　' . $e['location']) . '</dd><dt>型式・メーカー</dt><dd>' . h(trim($e['model'] . '　' . $e['maker'])) . '</dd><dt>管理番号</dt><dd>' . h($e['mgmt_no']) . '</dd><dt>製造番号など</dt><dd>' . h($e['serial']) . '</dd><dt>設置日</dt><dd>' . h($e['installed_on']) . '</dd><dt>能力・容量</dt><dd>' . h($e['capacity']) . '</dd><dt>点検を頼む業者</dt><dd>' . ($vd ? '<a href="' . h(kh_u('vendor_edit', array('id' => $vd['id']))) . '">' . h($vd['name']) . '</a>' : '—') . '</dd>' . ($e['status'] !== '' ? '<dt>状態</dt><dd>' . ($e['status'] === 'kyushi' ? '休止している' : '撤去した') . '</dd>' : '') . '</dl>'
       . '<div><b style="font-size:13.5px">写真・書類（PDF）</b>' . '<form method="post">' . kh_csrf() . kh_files_html(kh_files_of('equip', $id), true) . '</form>'
       . '<form method="post" enctype="multipart/form-data" class="bar noprint">' . kh_csrf() . '<input type="file" name="file" accept="image/jpeg,image/png,application/pdf" style="max-width:300px"><button class="btn gray sm">置く</button></form><p class="mut">JPEG・PNG・PDF（' . KH_UPLOAD_MB . 'MB まで）。銘板の写真・検査証・取扱説明書など。</p></div></div>'
       . ($e['note'] !== '' ? '<p class="mut" style="margin-top:8px">' . nl2br(h($e['note'])) . '</p>' : '') . '</div>';
    echo '<div class="card"><div class="bar"><h2 style="margin:0">点検の予定と記録</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(kh_u('plan_edit', array('equip' => $id))) . '">＋ 予定を足す（種類を選ぶ）</a></div>';
    if (!$plans) echo '<p class="mut" style="margin-top:8px">点検の予定がまだありません。下の「この種類の設備に当てはまる法定点検」から足してください。</p>';
    foreach ($plans as $p) {
        $k = kh_k((string)$p['kind']); $n = kh_plan_next($p); $rs = kh_records_of((int)$p['id']); $pv = kh_get('vendors', (int)$p['vendor_id']);
        echo '<details class="box"' . ((int)$p['stopped'] ? '' : ' open') . '><summary><b>' . h(kh_plan_name($p)) . '</b>　' . ((int)$p['stopped'] ? '<span class="lv gray">休止</span>' : kh_lv($n['lv'], (string)$n['next'])) . '</summary>'
           . '<div class="grid2" style="margin-top:8px"><dl class="meta"><dt>根拠</dt><dd>' . h($k['basis']) . '</dd><dt>周期</dt><dd>' . ($n['every'] ? h(kh_every_label($n['every'])) . 'ごと（' . ($n['src'] === 'company' ? '会社の定め' . ($p['basis_note'] !== '' ? '：' . h($p['basis_note']) : '') : '法令') . '）' : (!empty($k['nocycle']) || !empty($k['once']) ? '—' : '<span class="lv noevery">未設定</span>')) . '</dd><dt>次の期限の目安</dt><dd>' . h($n['note']) . '</dd>' . ($k['report'] !== '' ? '<dt>報告</dt><dd>' . h($k['report']) . '</dd>' : '') . '<dt>頼む業者</dt><dd>' . h($pv['name'] ?? ($vd['name'] ?? '—')) . '</dd></dl>'
           . '<div class="mut">' . h(($k['every'] === null && $n['every']) && ($p['kind'] === 'sonota') ? '' : $k['every_note']) . ($k['who'] !== '' ? '<br>点検する人：' . h($k['who']) : '') . ($k['keep_note'] !== '' ? '<br>記録：' . h($k['keep_note']) : '') . '</div></div>';
        if ($n['warn'] !== '') echo '<div class="note">' . h($n['warn']) . '</div>';
        echo '<p class="noprint" style="margin:8px 0"><a class="btn sm" href="' . h(kh_u('record_edit', array('plan' => $p['id']))) . '">＋ 点検の記録を入れる</a> <a class="btn gray sm" href="' . h(kh_u('plan_edit', array('id' => $p['id']))) . '">予定を直す</a></p>';
        if ($rs) {
            echo '<div class="scroll-x"><table><tr><th>実施日</th><th>業者・実施した者</th><th>結果</th><th>指摘への処置</th><th>報告</th><th>報告書など</th><th>保存の期限の目安</th></tr>';
            foreach ($rs as $r) {
                $fs = kh_files_of('record', (int)$r['id']);
                echo '<tr><td class="d"><a href="' . h(kh_u('record_edit', array('id' => $r['id']))) . '">' . h($r['done_on']) . '</a>' . ($r['sticker_ym'] !== '' ? '<br><span class="mut">標章 ' . h($r['sticker_ym']) . '</span>' : '') . '</td><td>' . h($r['vendor_name']) . '<br><span class="mut">' . h($r['inspector']) . '</span></td><td>' . kh_result_tag((string)$r['result']) . ($r['findings'] !== '' ? '<br><span class="mut">' . h(mb_strimwidth((string)$r['findings'], 0, 70, '…')) . '</span>' : '') . '</td><td>' . h(mb_strimwidth((string)$r['action'], 0, 60, '…')) . ($r['action_on'] !== '' ? '<br><span class="mut">' . h($r['action_on']) . '</span>' : (in_array($r['result'], array('ari', 'shiyou_teishi'), true) ? '<br><span class="lv near">処置がまだ</span>' : '')) . '</td><td class="d">' . ($k['report'] !== '' ? h($r['reported_on'] ?: 'まだ') : '—') . '</td><td>' . implode(' ', array_map(fn($f) => '<a href="' . h(kh_u('file', array('id' => $f['id']))) . '" target="_blank">' . (str_starts_with((string)$f['mime'], 'image/') ? '写真' : 'PDF') . '</a>', $fs)) . '</td><td class="d">' . h(kh_keep_until($r, (string)$p['kind']) ?: '—') . '</td></tr>';
            }
            echo '</table></div>';
        }
        echo '</details>';
    }
    $have = array_column($plans, 'kind'); $cand = kh_kinds_for((string)$e['category']);
    if ($cand) {
        echo '<h3>この種類の設備に当てはまる法定点検</h3><p class="mut">当てはまるかどうか（規模・用途・特定行政庁の指定など）は、設備と建物の条件で決まります。足す前に確かめてください。</p><div class="scroll-x"><table><tr><th>点検の種類</th><th>周期</th><th>根拠</th><th></th></tr>';
        foreach ($cand as $key => $k) echo '<tr><td><b>' . h($k['name']) . '</b></td><td>' . ($k['every'] ? h(kh_every_label($k['every'])) . 'ごと' : (!empty($k['nocycle']) ? '作業開始前など' : (!empty($k['once']) ? '一度だけ' : '会社が入れる'))) . '</td><td class="mut">' . h($k['basis']) . '</td><td>' . (in_array($key, $have, true) ? '<span class="lv gray">予定にある</span>' : '<form method="post" class="noprint">' . kh_csrf() . '<button class="btn gray sm" name="add_kind" value="' . h($key) . '">予定に足す</button></form>') . '</td></tr>';
        echo '</table></div>';
    }
    echo '</div>';
    kh_foot();
}
function kh_page_plan_edit(int $id): void
{
    $p = kh_get('plans', $id); if ($id && !$p) { kh_404(); return; }
    $eid = $p ? (int)$p['equip_id'] : (int)($_GET['equip'] ?? 0); $e = kh_get('equips', $eid); if (!$e) { kh_404(); return; }
    $err = ''; $v = $p ?: array('every_u' => 'm');
    $kinds = array('' => '（選ぶ）'); foreach (kh_kinds_for((string)$e['category']) as $k => $x) $kinds[$k] = $x['name']; $kinds['sonota'] = kh_k('sonota')['name'];
    foreach (kh_kinds() as $k => $x) if (!isset($kinds[$k])) $kinds[$k] = $x['name'] . '（ほかの種類の設備の点検）';
    if (kh_post()) {
        [$v, $err] = kh_read(kh_spec('plan'), $_POST);
        if (!kh_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $p) { foreach (kh_records_of($id) as $r) kh_delete_files_of('record', (int)$r['id']); kh_exec('DELETE FROM plans WHERE id = ?', array($id)); kh_go(kh_u('equip', array('id' => $eid))); return; }
        if (!$err && $v['every_u'] === '') $v['every_u'] = 'm';
        if (!$err) { if ($p) kh_update('plans', $id, $v); else kh_insert('plans', $v + array('equip_id' => $eid)); kh_go(kh_u('equip', array('id' => $eid))); return; }
    }
    $k = isset($v['kind']) && $v['kind'] !== '' ? kh_k((string)$v['kind']) : null;
    kh_head(($p ? '点検の予定を直す' : '点検の予定を足す') . '｜' . KH_NAME); kh_top('equips');
    echo '<div class="card"><h1>' . ($p ? '点検の予定を直す' : '点検の予定を足す') . '</h1><p class="mut">' . h($e['name']) . '（' . h(kh_cat((string)$e['category'])) . '）</p>' . kh_msgs('', $err);
    if ($k) echo '<div class="info"><b>' . h($k['name']) . '</b>：' . h($k['every_note']) . ($k['every'] ? '（法令の周期 ' . h(kh_every_label($k['every'])) . '）' : '') . '</div>';
    if (($v['kind'] ?? '') === 'jouka_hoshu') { echo '<div class="info">浄化槽法施行規則 第6条第2項の表：'; foreach (kh_jouka_periods() as $l => $pe) echo h($l) . '＝' . h(kh_every_label($pe)) . '。'; echo '</div>'; }
    echo '<form method="post">' . kh_csrf() . kh_fields(kh_spec('plan'), $v, array('kinds' => $kinds))
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kh_u('equip', array('id' => $eid))) . '">戻る</a>'
       . ($p ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この予定と、結び付いた点検の記録・報告書を消します。止めるだけなら「この予定を休む」に印を付けてください。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kh_foot();
}
function kh_page_record_edit(int $id): void
{
    $r = kh_get('records', $id); if ($id && !$r) { kh_404(); return; }
    $pid = $r ? (int)$r['plan_id'] : (int)($_GET['plan'] ?? 0); $p = kh_get('plans', $pid); if (!$p) { kh_404(); return; }
    $e = kh_get('equips', (int)$p['equip_id']); $k = kh_k((string)$p['kind']);
    $vd = kh_get('vendors', (int)($p['vendor_id'] ?: $e['vendor_id']));
    $last = kh_one('SELECT * FROM records WHERE plan_id = ? ORDER BY done_on DESC LIMIT 1', array($pid));
    $err = ''; $msg = ''; $v = $r ?: array('done_on' => kh_today(), 'vendor_name' => $vd['name'] ?? ($last['vendor_name'] ?? ''), 'inspector' => $last['inspector'] ?? '', 'report_to' => $last['report_to'] ?? '');
    if (kh_post()) {
        if (!empty($_POST['del_file']) && $r && kh_csrf_ok()) { $f = kh_get('files', (int)$_POST['del_file']); if ($f && $f['owner'] === 'record' && (int)$f['owner_id'] === $id) kh_delete_file((int)$f['id']); kh_go(kh_u('record_edit', array('id' => $id))); return; }
        [$v, $err] = kh_read(kh_spec('record'), $_POST);
        if (!kh_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $r) { kh_delete_files_of('record', $id); kh_exec('DELETE FROM records WHERE id = ?', array($id)); kh_go(kh_u('equip', array('id' => $e['id']))); return; }
        if (!$err && $v['done_on'] > kh_today()) $err = '実施日が今日より後になっています。予定の日は「次の予定日」か、予定の「起点の日」に入れてください。';
        if (!$err) {
            if ($r) kh_update('records', $id, $v); else $id = kh_insert('records', $v + array('plan_id' => $pid));
            if (isset($_FILES['file'])) { [, $ferr] = kh_store_upload($_FILES['file'], 'record', $id); if ($ferr !== '') { $err = '記録は保存しました。ただしファイル：' . $ferr; $r = kh_get('records', $id); } }
            if (!$err) { kh_go(kh_u('equip', array('id' => $e['id']))); return; }
        }
    }
    kh_head(($r ? '点検の記録を直す' : '点検の記録を入れる') . '｜' . KH_NAME); kh_top('equips');
    echo '<div class="card"><h1>' . ($r ? '点検の記録を直す' : '点検の記録を入れる') . '</h1><p class="mut">' . h($e['name']) . '・' . h(kh_plan_name($p)) . '</p>' . kh_msgs($msg, $err)
       . '<div class="info">根拠：' . h($k['basis']) . '。' . ($k['keep_note'] !== '' ? '記録：' . h($k['keep_note']) . '。' : '') . ($k['report'] !== '' ? '報告：' . h($k['report']) . '。' : '') . ($k['sticker'] ?? false ? '特定自主検査なので、検査標章の年月を残せます。' : '') . '</div>'
       . '<form method="post" enctype="multipart/form-data">' . kh_csrf() . kh_fields(kh_spec('record'), $v)
       . '<label class="f">報告書・写真（PDF・JPEG・PNG、' . KH_UPLOAD_MB . 'MB まで）</label><input type="file" name="file" accept="application/pdf,image/jpeg,image/png">'
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kh_u('equip', array('id' => $e['id']))) . '">戻る</a>'
       . ($r ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この記録と報告書を消します。記録には保存の義務があるものがあります。消しますか？\')">消す</button>' : '') . '</p></form>';
    if ($r) echo '<h3>置いてある報告書など</h3><form method="post">' . kh_csrf() . (kh_files_html(kh_files_of('record', $id), true) ?: '<p class="mut">ありません。</p>') . '</form>';
    echo '</div>';
    kh_foot();
}

/* ----- 業者 ----- */
function kh_page_vendors(): void
{
    $vs = kh_all('SELECT * FROM vendors ORDER BY name');
    kh_head('業者｜' . KH_NAME); kh_top('vendors');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">点検を頼む業者</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kh_u('vendor_edit')) . '">＋ 業者を足す</a></div><div class="scroll-x" style="margin-top:8px"><table><tr><th>業者</th><th>担当の方</th><th>連絡先</th><th>受け持ち</th><th class="n">設備</th></tr>';
    foreach ($vs as $v) echo '<tr><td><a href="' . h(kh_u('vendor_edit', array('id' => $v['id']))) . '"><b>' . h($v['name']) . '</b></a></td><td>' . h($v['person']) . '</td><td>' . h($v['tel']) . '<br><span class="mut">' . h($v['email']) . '</span></td><td>' . h($v['field']) . '</td><td class="n">' . (int)kh_one('SELECT COUNT(*) n FROM equips WHERE vendor_id = ?', array((int)$v['id']))['n'] . '</td></tr>';
    echo '</table></div>' . (!$vs ? '<p class="mut">業者がまだありません。</p>' : '') . '</div>';
    kh_foot();
}
function kh_page_vendor_edit(int $id): void
{
    $vd = kh_get('vendors', $id); if ($id && !$vd) { kh_404(); return; }
    $err = ''; $v = $vd ?: array();
    if (kh_post()) {
        [$v, $err] = kh_read(kh_spec('vendor'), $_POST);
        if (!kh_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $vd) { kh_exec('UPDATE equips SET vendor_id = NULL WHERE vendor_id = ?', array($id)); kh_exec('UPDATE plans SET vendor_id = NULL WHERE vendor_id = ?', array($id)); kh_exec('DELETE FROM vendors WHERE id = ?', array($id)); kh_go(kh_u('vendors')); return; }
        if (!$err && $v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $err = 'メールの形が正しくありません。';
        if (!$err) { if ($vd) kh_update('vendors', $id, $v); else kh_insert('vendors', $v); kh_go(kh_u('vendors')); return; }
    }
    kh_head(($vd ? '業者を直す' : '業者を足す') . '｜' . KH_NAME); kh_top('vendors');
    echo '<div class="card"><h1>' . ($vd ? '業者を直す' : '業者を足す') . '</h1>' . kh_msgs('', $err) . '<form method="post">' . kh_csrf() . kh_fields(kh_spec('vendor'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kh_u('vendors')) . '">戻る</a>'
       . ($vd ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この業者を消します。設備と予定の「業者」は空になります。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kh_foot();
}

/* ----- 期限の一覧 ----- */
function kh_page_due(): void
{
    $sid = (int)($_GET['site'] ?? 0);
    $due = $sid ? kh_due(false, 'e.site_id = ?', array($sid)) : kh_due(); $of = kh_open_findings();
    kh_head('期限の一覧｜' . KH_NAME); kh_top('due');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">期限の一覧</h1><span style="flex:1"></span><form class="bar noprint" method="get"><input type="hidden" name="p" value="due"><select name="site" onchange="this.form.submit()"><option value="">拠点（すべて）</option>';
    foreach (kh_all('SELECT id, name FROM sites ORDER BY name') as $s) echo '<option value="' . (int)$s['id'] . '"' . ($sid === (int)$s['id'] ? ' selected' : '') . '>' . h($s['name']) . '</option>';
    echo '</select></form><button class="btn gray sm noprint" onclick="print()">印刷</button><a class="btn gray sm noprint" href="' . h(kh_u('csv', array('t' => 'due'))) . '">CSV</a></div><p class="mut" style="margin-top:6px">' . h(KH_ORG_NAME) . '・' . h(kh_today()) . ' 現在。「近い」は ' . kh_soon_days() . '日以内（設定）。休止の予定、休止・撤去の設備は数えません。</p></div>';
    echo '<div class="card"><h2>期限が過ぎた・近い・記録が無い・周期が未設定（' . count($due) . '）</h2>';
    if ($due) { echo '<div class="scroll-x"><table><tr><th>次の期限の目安</th><th>拠点・設備</th><th>点検</th><th>前回</th><th>数え方</th></tr>'; foreach ($due as $x) echo '<tr><td class="d">' . kh_lv($x['n']['lv'], (string)$x['n']['next']) . '</td><td><a href="' . h(kh_u('equip', array('id' => $x['p']['equip_id']))) . '"><b>' . h($x['p']['ename']) . '</b></a><br><span class="mut">' . h($x['p']['sname'] . '　' . $x['p']['location']) . '</span></td><td>' . h(kh_plan_name($x['p'])) . '<br><span class="mut">' . h(kh_k((string)$x['p']['kind'])['basis']) . '</span></td><td class="d">' . h($x['n']['last']['done_on'] ?? '—') . '</td><td class="mut">' . h($x['n']['note']) . ($x['n']['warn'] !== '' ? '<br><span class="lv warn">' . h($x['n']['warn']) . '</span>' : '') . '</td></tr>'; echo '</table></div>'; }
    else echo '<p class="mut">ありません。</p>';
    echo '</div><div class="card" id="findings"><h2>指摘があって処置がまだの記録（' . count($of) . '）</h2>';
    if ($of) { echo '<div class="scroll-x"><table><tr><th>実施日</th><th>拠点・設備</th><th>点検</th><th>指摘の内容</th></tr>'; foreach ($of as $r) echo '<tr><td class="d"><a href="' . h(kh_u('record_edit', array('id' => $r['id']))) . '">' . h($r['done_on']) . '</a></td><td>' . h($r['ename']) . '<br><span class="mut">' . h($r['sname']) . '</span></td><td>' . h(kh_plan_name($r)) . '<br>' . kh_result_tag((string)$r['result']) . '</td><td>' . h(mb_strimwidth((string)$r['findings'], 0, 120, '…')) . '</td></tr>'; echo '</table></div>'; }
    else echo '<p class="mut">ありません。</p>';
    echo '</div>';
    kh_foot();
}

/* ----- 年間の予定 ----- */
function kh_schedule_table(array $sc, int $year, bool $links = true): string
{
    $o = '<table class="cal"><tr><th>拠点・設備・点検</th>'; for ($m = 1; $m <= 12; $m++) $o .= '<th>' . $m . '月</th>'; $o .= '</tr>';
    $cur = (int)date('Y') === $year ? (int)date('n') : 0; $prev = '';
    foreach ($sc as $x) {
        $p = $x['p']; $head = $p['sname'] . '｜' . $p['ename'];
        $o .= '<tr><td class="l">' . ($head !== $prev ? '<b>' . ($links ? '<a href="' . h(kh_u('equip', array('id' => $p['equip_id']))) . '">' . h($p['ename']) . '</a>' : h($p['ename'])) . '</b> <span class="mut">' . h($p['sname']) . '</span><br>' : '') . h(kh_plan_name($p)) . ($x['n']['every'] ? ' <span class="mut">' . h(kh_every_label($x['n']['every'])) . '</span>' : '') . '</td>';
        $prev = $head;
        for ($m = 1; $m <= 12; $m++) {
            $c = $x['m'][$m]; $cell = '';
            $cnt = fn(array $a, string $cls, string $t) => $a ? '<span class="mk ' . $cls . '" title="' . h(implode('・', $a)) . '">' . $t . (count($a) > 1 ? count($a) : '') . '</span>' : '';
            $cell = $cnt($c['done'], 'done', '済') . $cnt($c['over'], 'over', '過') . $cnt($c['plan'], 'plan', '予');
            $o .= '<td' . ($m === $cur ? ' class="now"' : '') . '>' . $cell . '</td>';
        }
        $o .= '</tr>';
    }
    return $o . '</table>';
}
function kh_page_schedule(): void
{
    $year = (int)($_GET['y'] ?? date('Y')); if ($year < 2000 || $year > 2100) $year = (int)date('Y');
    $sid = (int)($_GET['site'] ?? 0);
    $sc = $sid ? kh_schedule($year, 'e.site_id = ?', array($sid)) : kh_schedule($year);
    $sc = array_values(array_filter($sc, fn($x) => array_sum(array_map(fn($c) => count($c['done']) + count($c['plan']) + count($c['over']), $x['m'])) > 0));
    kh_head('年間の予定｜' . KH_NAME); kh_top('schedule');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">' . $year . '年の点検の予定</h1><span style="flex:1"></span><a class="btn gray sm noprint" href="' . h(kh_u('schedule', array('y' => $year - 1, 'site' => $sid ?: null))) . '">← ' . ($year - 1) . '年</a><a class="btn gray sm noprint" href="' . h(kh_u('schedule', array('y' => $year + 1, 'site' => $sid ?: null))) . '">' . ($year + 1) . '年 →</a>'
       . '<form class="bar noprint" method="get"><input type="hidden" name="p" value="schedule"><input type="hidden" name="y" value="' . $year . '"><select name="site" onchange="this.form.submit()"><option value="">拠点（すべて）</option>';
    foreach (kh_all('SELECT id, name FROM sites ORDER BY name') as $s) echo '<option value="' . (int)$s['id'] . '"' . ($sid === (int)$s['id'] ? ' selected' : '') . '>' . h($s['name']) . '</option>';
    echo '</select></form><a class="btn gray sm noprint" target="_blank" href="' . h(kh_u('print', array('f' => 'schedule', 'y' => $year, 'site' => $sid ?: null))) . '">印刷</a><a class="btn gray sm noprint" href="' . h(kh_u('csv', array('t' => 'schedule', 'y' => $year))) . '">CSV</a></div>'
       . '<p class="mut" style="margin-top:6px"><span class="mk done">済</span> その月に記録がある　<span class="mk over">過</span> 期限の目安が過ぎている　<span class="mk plan">予</span> 次の期限の目安から周期で数えた予定（数字は回数）。1月ごとなどの短い周期は、毎月に並びます。</p>';
    echo $sc ? '<div class="scroll-x">' . kh_schedule_table($sc, $year) . '</div>' : '<p class="mut">この年の予定と記録がありません。</p>';
    echo '</div>';
    kh_foot();
}

/* ----- 報告 ----- */
function kh_page_reports(): void
{
    $msg = '';
    if (kh_post() && kh_csrf_ok()) {
        $d = kh_date((string)($_POST['reported_on'] ?? ''));
        if ($d !== '') {
            $ids = array_map('intval', (array)($_POST['ids'] ?? array())); $to = mb_substr(trim((string)($_POST['report_to'] ?? '')), 0, 200);
            foreach ($ids as $i) if ($i) kh_exec("UPDATE records SET reported_on = ?, report_to = CASE WHEN ? <> '' THEN ? ELSE report_to END, updated_at = ? WHERE id = ?", array($d, $to, $to, kh_now(), $i));
            $msg = count(array_filter($ids)) . '件の記録に、報告した日を入れました。';
        } else $msg = '報告した日を 2026-12-10 のように入れてください。';
    }
    $rp = kh_due_reports();
    kh_head('報告｜' . KH_NAME); kh_top('reports');
    echo '<div class="card"><h1>報告がまだのもの</h1>' . kh_msgs($msg, '') . '<p class="mut">建築基準法 第12条の定期調査・検査は、その結果を特定行政庁に報告します（報告の時期は特定行政庁が定めます）。消防用設備等の点検の結果は、防火対象物の区分に応じて1年に1回か3年に1回、消防長または消防署長に報告します。報告書そのものの作成と提出は、この台帳ではしません（消防の点検結果報告書の様式も作りません）。報告したら日付を入れてください。</p></div>';
    echo '<div class="card"><h2>建築基準法 第12条の調査・検査（報告した日が空の記録：' . count($rp['each']) . '）</h2>';
    if ($rp['each']) {
        echo '<form method="post">' . kh_csrf() . '<div class="scroll-x"><table><tr><th></th><th>実施日</th><th>拠点・設備</th><th>点検</th><th>結果</th></tr>';
        foreach ($rp['each'] as $r) echo '<tr><td><input type="checkbox" name="ids[]" value="' . (int)$r['id'] . '" checked></td><td class="d"><a href="' . h(kh_u('record_edit', array('id' => $r['id']))) . '">' . h($r['done_on']) . '</a></td><td>' . h($r['ename']) . '<br><span class="mut">' . h($r['sname']) . '</span></td><td>' . h(kh_plan_name($r)) . '</td><td>' . kh_result_tag((string)$r['result']) . '</td></tr>';
        echo '</table></div><div class="bar noprint" style="margin-top:8px"><input type="text" name="reported_on" placeholder="報告した日（2026-12-10）" style="max-width:220px"><input type="text" name="report_to" placeholder="報告先（任意）" style="max-width:260px"><button class="btn gray sm">印を付けた記録に、報告した日を入れる</button></div></form>';
    } else echo '<p class="mut">ありません。</p>';
    echo '</div><div class="card" id="fire"><h2>消防用設備等の点検の結果の報告（拠点ごと）</h2>';
    if ($rp['fire']) {
        echo '<div class="scroll-x"><table><tr><th>次の報告の目安</th><th>拠点</th><th>報告の周期</th><th>最後に報告した日</th><th class="n">報告した日が空の点検</th></tr>';
        foreach ($rp['fire'] as $f) echo '<tr><td class="d">' . ($f['lv'] === 'none' ? '<span class="lv none">報告の記録が無い</span>' : kh_lv($f['lv'], $f['next'])) . '</td><td><a href="' . h(kh_u('site', array('id' => $f['site']['id']))) . '">' . h($f['site']['name']) . '</a></td><td>' . ($f['months'] ? ($f['months'] === 12 ? '1年に1回（特定防火対象物）' : '3年に1回') : '<a href="' . h(kh_u('site_edit', array('id' => $f['site']['id']))) . '">拠点に防火対象物の区分を入れてください</a>') . '</td><td class="d">' . h($f['last'] ?: '—') . '</td><td class="n">' . (int)$f['unreported'] . '</td></tr>';
        echo '</table></div><p class="mut">報告した日は、消防用設備等の点検の記録の「報告した日」に入れます（いちばん新しい日を最後に報告した日とみます）。</p>';
    } else echo '<p class="mut">消防用設備等の点検の予定がありません。</p>';
    echo '</div>';
    kh_foot();
}

/* ----- 業者への依頼 ----- */
function kh_page_requests(): void
{
    $ym = (string)($_GET['ym'] ?? date('Y-m', strtotime(date('Y-m-01') . ' +1 month')));
    if (!preg_match('/^\d{4}-\d{2}$/', $ym)) $ym = date('Y-m', strtotime(date('Y-m-01') . ' +1 month'));
    $rq = kh_requests($ym);
    kh_head('業者への依頼｜' . KH_NAME); kh_top('requests');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">業者への依頼（' . h(str_replace('-', '年', $ym)) . '月）</h1><span style="flex:1"></span><form class="bar noprint" method="get"><input type="hidden" name="p" value="requests"><select name="ym" onchange="this.form.submit()">';
    for ($i = -1; $i <= 6; $i++) { $o = date('Y-m', strtotime(date('Y-m-01') . ' ' . ($i >= 0 ? '+' : '') . $i . ' month')); echo '<option value="' . $o . '"' . ($o === $ym ? ' selected' : '') . '>' . h(str_replace('-', '年', $o)) . '月</option>'; }
    echo '</select></form><a class="btn gray sm noprint" target="_blank" href="' . h(kh_u('print', array('f' => 'requests', 'ym' => $ym))) . '">印刷</a></div>'
       . '<p class="mut" style="margin-top:6px">その月に期限の目安が来る点検と、すでに過ぎている点検を、頼む業者ごとにまとめました。下のメールの文は下書きです。このシステムからは送りません。写して、ふだんのメールから送ってください。</p></div>';
    if (!$rq) echo '<div class="card"><p class="mut">この月に期限の目安が来る点検はありません。</p></div>';
    $n = 0;
    foreach ($rq as $vid => $g) {
        $v = $g['v']; $n++;
        echo '<div class="card"><div class="bar"><h2 style="margin:0">' . h($v['name'] ?? '業者が決まっていない点検') . '（' . count($g['items']) . '件）</h2><span style="flex:1"></span>' . ($v ? '<span class="mut">' . h(trim($v['person'] . '　' . $v['tel'] . '　' . $v['email'])) . '</span>' : '') . '</div>'
           . '<div class="scroll-x" style="margin-top:8px"><table><tr><th>次の時期の目安</th><th>拠点・設備</th><th>点検</th><th>前回</th></tr>';
        foreach ($g['items'] as $x) echo '<tr><td class="d">' . kh_lv($x['n']['lv'], (string)$x['n']['next']) . '</td><td><a href="' . h(kh_u('equip', array('id' => $x['p']['equip_id']))) . '">' . h($x['p']['ename']) . '</a><br><span class="mut">' . h($x['p']['sname']) . '</span></td><td>' . h(kh_plan_name($x['p'])) . '</td><td class="d">' . h($x['n']['last']['done_on'] ?? '—') . '</td></tr>';
        echo '</table></div>';
        if ($v) echo '<label class="f" for="draft' . $n . '">メールの下書き（送りません）</label><textarea class="draft" id="draft' . $n . '" readonly>' . h(kh_request_text($v, $g['items'], $ym)) . '</textarea><p class="noprint" style="margin-top:6px"><button class="btn gray sm" type="button" data-copy="draft' . $n . '">文を写す</button> <span class="mut cp-ok" hidden>写しました</span></p>';
        else echo '<p class="mut">設備か予定に「業者」を入れると、業者ごとの下書きが出ます。</p>';
        echo '</div>';
    }
    echo '<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=document.getElementById(b.dataset.copy),ok=b.parentNode.querySelector(".cp-ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t.value).then(done,function(){t.select();document.execCommand("copy");done()})}else{t.select();document.execCommand("copy");done()}}});</script>';
    kh_foot();
}

/* ----- CSV ----- */
function kh_equip_csv_cols(): array { return array('拠点' => 'site', '設備の種類' => 'category', '設備の名前' => 'name', '場所' => 'location', '型式' => 'model', 'メーカー' => 'maker', '管理番号' => 'mgmt_no', '製造番号' => 'serial', '設置日' => 'installed_on', '能力・容量' => 'capacity', '点検を頼む業者' => 'vendor', '状態' => 'status', 'メモ' => 'note'); }
function kh_csv_out(string $name)
{
    header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv'));
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o;
}
function kh_put($o, array $row): void { fputcsv($o, $row, ',', '"', '\\'); }
function kh_status_label(string $s): string { return array('' => '使っている', 'kyushi' => '休止している', 'tekkyo' => '撤去した')[$s] ?? $s; }
function kh_page_csv(): void
{
    $t = (string)($_GET['t'] ?? '');
    $map = array('equips' => '設備', 'records' => '点検の記録', 'due' => '期限の一覧', 'schedule' => '年間の予定');
    if (!isset($map[$t])) { kh_404(); return; }
    $o = kh_csv_out($map[$t]);
    if ($t === 'equips') {
        kh_put($o, array_keys(kh_equip_csv_cols()));
        foreach (kh_all('SELECT e.*, s.name sname, v.name vname FROM equips e JOIN sites s ON s.id = e.site_id LEFT JOIN vendors v ON v.id = e.vendor_id ORDER BY s.name, e.category, e.name') as $e)
            kh_put($o, array($e['sname'], kh_cat((string)$e['category']), $e['name'], $e['location'], $e['model'], $e['maker'], $e['mgmt_no'], $e['serial'], $e['installed_on'], $e['capacity'], $e['vname'] ?? '', kh_status_label((string)$e['status']), $e['note']));
    } elseif ($t === 'records') {
        kh_put($o, array('拠点', '設備', '管理番号', '点検の種類', '根拠', '実施日', '実施した業者', '実施した者', '結果', '指摘の内容', '処置', '処置を終えた日', '報告した日', '報告先', '検査標章の年月', '保存の期限の目安'));
        foreach (kh_all('SELECT r.*, p.kind, p.label, e.name ename, e.mgmt_no, s.name sname FROM records r JOIN plans p ON p.id = r.plan_id JOIN equips e ON e.id = p.equip_id JOIN sites s ON s.id = e.site_id ORDER BY r.done_on DESC') as $r)
            kh_put($o, array($r['sname'], $r['ename'], $r['mgmt_no'], kh_plan_name($r), kh_k((string)$r['kind'])['basis'], $r['done_on'], $r['vendor_name'], $r['inspector'], kh_results()[$r['result']] ?? '', $r['findings'], $r['action'], $r['action_on'], $r['reported_on'], $r['report_to'], $r['sticker_ym'], kh_keep_until($r, (string)$r['kind'])));
    } elseif ($t === 'due') {
        kh_put($o, array('状態', '次の期限の目安', '残りの日数', '拠点', '設備', '点検の種類', '前回', '数え方', '注意'));
        $st = array('over' => '過ぎた', 'near' => '近い', 'ok' => '先', 'none' => '記録が無い', 'noevery' => '周期が未設定', 'nocycle' => '周期で数えない', 'done' => '済み（一度だけ）');
        foreach (kh_due(true) as $x) kh_put($o, array($st[$x['n']['lv']] ?? '', $x['n']['next'], $x['n']['next'] !== '' ? (string)kh_days(kh_today(), (string)$x['n']['next']) : '', $x['p']['sname'], $x['p']['ename'], kh_plan_name($x['p']), $x['n']['last']['done_on'] ?? '', $x['n']['note'], $x['n']['warn']));
    } else {
        $year = (int)($_GET['y'] ?? date('Y'));
        $head = array('拠点', '設備', '点検の種類', '周期'); for ($m = 1; $m <= 12; $m++) $head[] = $m . '月'; kh_put($o, $head);
        foreach (kh_schedule($year) as $x) {
            $row = array($x['p']['sname'], $x['p']['ename'], kh_plan_name($x['p']), $x['n']['every'] ? kh_every_label($x['n']['every']) : '');
            for ($m = 1; $m <= 12; $m++) { $c = $x['m'][$m]; $row[] = implode(' ', array_merge(array_map(fn($d) => '済' . substr($d, 8), $c['done']), array_map(fn($d) => '過' . substr($d, 8), $c['over']), array_map(fn($d) => '予' . substr($d, 8), $c['plan']))); }
            kh_put($o, $row);
        }
    }
    fclose($o);
}
/** CSV の行（引用符の中の改行も1つの欄として読む）。Shift_JIS も読む。 */
function kh_csv_rows(string $text): array
{
    if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'SJIS-win');
    $text = (string)preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $f = fopen('php://memory', 'r+'); fwrite($f, $text); rewind($f); $rows = array();
    while (($r = fgetcsv($f, null, ',', '"', '\\')) !== false) { if ($r === array(null) || implode('', array_map('trim', array_map('strval', $r))) === '') continue; $rows[] = array_map(fn($x) => trim((string)$x), $r); }
    fclose($f); return $rows;
}
/** 設備の CSV を読む（1行目は見出し）。戻り値は [設備の配列, 注意]。 */
function kh_parse_equip_csv(string $text): array
{
    $rows = kh_csv_rows($text); if (!$rows) return array(array(), array('CSV に行がありません。'));
    $cols = kh_equip_csv_cols(); $head = array_shift($rows); $idx = array();
    foreach ($head as $i => $hn) if (isset($cols[$hn])) $idx[$i] = $cols[$hn];
    if (!in_array('name', $idx, true) || !in_array('site', $idx, true)) return array(array(), array('1行目に「拠点」と「設備の名前」の見出しが要ります。'));
    $cat = array_flip(kh_categories()); $stat = array('使っている' => '', '休止している' => 'kyushi', '休止' => 'kyushi', '撤去した' => 'tekkyo', '撤去' => 'tekkyo', '' => '');
    $out = array(); $notes = array();
    foreach ($rows as $n => $r) {
        $e = array();
        foreach ($idx as $i => $k) {
            $val = (string)($r[$i] ?? '');
            if ($k === 'installed_on') { $d = kh_date($val); if ($val !== '' && $d === '') $notes[] = ($n + 2) . '行目：「' . $val . '」を日付として読めませんでした（空にしました）'; $val = $d; }
            if ($k === 'category') { $c = $cat[$val] ?? (isset(kh_categories()[$val]) ? $val : ''); if ($val !== '' && $c === '') { $notes[] = ($n + 2) . '行目：設備の種類「' . $val . '」が分からないので「その他」にしました'; } $val = $c ?: 'sonota'; }
            if ($k === 'status') $val = $stat[$val] ?? '';
            $e[$k] = mb_substr($val, 0, 300);
        }
        if (($e['name'] ?? '') === '' || ($e['site'] ?? '') === '') { $notes[] = ($n + 2) . '行目：拠点か設備の名前が無いので飛ばしました'; continue; }
        $out[] = $e + array('category' => 'sonota');
    }
    return array($out, $notes);
}
/** 設備を取り込む（管理番号が同じ設備、管理番号が無ければ拠点と名前が同じ設備は上書き）。拠点・業者は名前で探し、無ければ作る。戻り値は [足した, 直した]。 */
function kh_import_equips(array $es): array
{
    $a = 0; $u = 0; $db = kh_db(); $db->beginTransaction();
    foreach ($es as $e) {
        $site = kh_one('SELECT id FROM sites WHERE name = ?', array($e['site'])); $sid = $site ? (int)$site['id'] : kh_insert('sites', array('name' => $e['site']));
        $vid = null;
        if (($e['vendor'] ?? '') !== '') { $v = kh_one('SELECT id FROM vendors WHERE name = ?', array($e['vendor'])); $vid = $v ? (int)$v['id'] : kh_insert('vendors', array('name' => $e['vendor'])); }
        $row = array('site_id' => $sid, 'vendor_id' => $vid); foreach (array('category', 'name', 'location', 'model', 'maker', 'mgmt_no', 'serial', 'installed_on', 'capacity', 'status', 'note') as $k) if (array_key_exists($k, $e)) $row[$k] = $e[$k];
        if (!array_key_exists('vendor', $e)) unset($row['vendor_id']);
        $old = ($e['mgmt_no'] ?? '') !== '' ? kh_one('SELECT id FROM equips WHERE mgmt_no = ?', array($e['mgmt_no'])) : kh_one('SELECT id FROM equips WHERE site_id = ? AND name = ?', array($sid, $e['name']));
        if ($old) { kh_update('equips', (int)$old['id'], $row); $u++; } else { kh_insert('equips', $row); $a++; }
    }
    $db->commit();
    return array($a, $u);
}
function kh_page_import(): void
{
    $msg = ''; $err = ''; $notes = array();
    if (kh_post()) {
        $text = (string)($_POST['csv_text'] ?? ''); $f = $_FILES['csv'] ?? null;
        if ($f && $f['error'] === UPLOAD_ERR_OK) $text = (string)file_get_contents($f['tmp_name']);
        if (!kh_csrf_ok()) $err = '画面を開き直してから、もう一度やってください。';
        else { [$es, $notes] = kh_parse_equip_csv($text); if (!$es) $err = $notes ? implode(' ', $notes) : '取り込める行がありませんでした。'; else { [$a, $u] = kh_import_equips($es); $msg = '設備を ' . $a . ' 件足し、' . $u . ' 件を直しました。'; } }
    }
    kh_head('設備の CSV を取り込む｜' . KH_NAME); kh_top('equips');
    echo '<div class="card"><h1>設備の CSV を取り込む</h1>' . kh_msgs($msg, $err);
    if ($notes && $msg) echo '<div class="note">' . implode('<br>', array_map('h', $notes)) . '</div>';
    echo '<p>1行目は見出しです。使える見出し：' . h(implode('・', array_keys(kh_equip_csv_cols()))) . '。「拠点」と「設備の名前」があれば取り込めます。拠点と業者は名前で探し、無ければ作ります。管理番号が同じ設備（管理番号が無ければ、同じ拠点で同じ名前の設備）は上書きします。設備の種類は画面の名前（例：' . h(kh_cat('fork')) . '）で書きます。Excel で保存した Shift_JIS の CSV も読めます。点検の予定は、取り込んだあと設備の画面で足します。</p>'
       . '<form method="post" enctype="multipart/form-data">' . kh_csrf() . '<label class="f">CSV ファイル</label><input type="file" name="csv" accept=".csv,text/csv"><label class="f">または貼る</label><textarea name="csv_text" placeholder="拠点,設備の種類,設備の名前,場所,型式,メーカー,管理番号"></textarea>'
       . '<p style="margin-top:10px;display:flex;gap:8px"><button class="btn">取り込む</button><a class="btn gray" href="' . h(kh_u('equips')) . '">戻る</a></p></form></div>';
    kh_foot();
}

/* ================= AI（MCP）の窓口：読むだけ ================= */
function kh_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE); };
    $tok = (string)KH_API_TOKEN;
    if ($tok === '' || KH_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（KH_API_TOKEN が空）')); return; }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    $ff = kh_dir() . '/mcp_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($ff) ? (json_decode((string)file_get_contents($ff), true) ?: array()) : array();
    $mine = array_values(array_filter($fails[$ip] ?? array(), fn($t) => $t > $now - 600));
    if (count($mine) >= 10) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    $sent = (string)($_SERVER['HTTP_X_KHOUTEI_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals($tok, $sent)) { $mine[] = $now; $fails[$ip] = $mine; @file_put_contents($ff, json_encode($fails), LOCK_EX); usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = kh_mcp_cmd((string)($in['cmd'] ?? ''), is_array($in['args'] ?? null) ? $in['args'] : array());
    if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; }
    $out(200, array('ok' => true, 'result' => $res));
}
function kh_mcp_plan(array $x): array
{
    $p = $x['p']; $n = $x['n'];
    return array('plan_id' => (int)$p['id'], 'site' => $p['sname'], 'equipment' => $p['ename'], 'equipment_id' => (int)$p['equip_id'], 'inspection' => kh_plan_name($p), 'basis' => kh_k((string)$p['kind'])['basis'],
        'interval' => $n['every'] ? kh_every_label($n['every']) . 'ごと（' . ($n['src'] === 'company' ? '会社の定め' : '法令') . '）' : null, 'last_done' => $n['last']['done_on'] ?? null, 'next_guide' => $n['next'] ?: null,
        'state' => array('over' => '過ぎた', 'near' => '近い', 'ok' => '先', 'none' => '記録が無い', 'noevery' => '周期が未設定', 'nocycle' => '周期で数えない', 'done' => '済み（一度だけ）')[$n['lv']] ?? '', 'how' => $n['note'], 'warning' => $n['warn'] ?: null);
}
/** MCP の命令（試験から直接呼べるように分けてある）。読むだけ。 */
function kh_mcp_cmd(string $cmd, array $a): array
{
    $note = '期限は、入れた日付と、条文で確かめた周期（または会社が入れた特定行政庁・保安規程などの定め）から出した目安。最終判断は管理者・点検業者・所管の行政。';
    if ($cmd === 'summary') {
        $d = kh_due(); $rp = kh_due_reports();
        return array('today' => kh_today(), 'org' => KH_ORG_NAME, 'sites' => (int)kh_one('SELECT COUNT(*) n FROM sites')['n'], 'equipment' => (int)kh_one("SELECT COUNT(*) n FROM equips WHERE status = ''")['n'], 'plans' => count(kh_active_plans()),
            'overdue' => count(array_filter($d, fn($x) => $x['n']['lv'] === 'over')), 'soon' => count(array_filter($d, fn($x) => $x['n']['lv'] === 'near')), 'no_record_or_no_interval' => count(array_filter($d, fn($x) => in_array($x['n']['lv'], array('none', 'noevery'), true))),
            'unreported_building_inspections' => count($rp['each']), 'fire_reports' => array_map(fn($f) => array('site' => $f['site']['name'], 'cycle_months' => $f['months'] ?: null, 'last_reported' => $f['last'] ?: null, 'next_guide' => $f['next'] ?: null), $rp['fire']),
            'open_findings' => count(kh_open_findings()), 'note' => $note);
    }
    if ($cmd === 'due') return array('today' => kh_today(), 'soon_days' => kh_soon_days(), 'plans' => array_map('kh_mcp_plan', kh_due()),
        'open_findings' => array_map(fn($r) => array('record_id' => (int)$r['id'], 'site' => $r['sname'], 'equipment' => $r['ename'], 'inspection' => kh_plan_name($r), 'done_on' => $r['done_on'], 'result' => kh_results()[$r['result']] ?? '', 'findings' => $r['findings']), kh_open_findings()),
        'unreported_building_inspections' => array_map(fn($r) => array('record_id' => (int)$r['id'], 'site' => $r['sname'], 'equipment' => $r['ename'], 'inspection' => kh_plan_name($r), 'done_on' => $r['done_on']), kh_due_reports()['each']), 'note' => $note);
    if ($cmd === 'equipment') {
        $sql = 'SELECT e.*, s.name sname, v.name vname FROM equips e JOIN sites s ON s.id = e.site_id LEFT JOIN vendors v ON v.id = e.vendor_id WHERE 1'; $p = array();
        if (trim((string)($a['site'] ?? '')) !== '') { $sql .= ' AND s.name LIKE ?'; $p[] = '%' . trim((string)$a['site']) . '%'; }
        return array('equipment' => array_map(fn($e) => array('id' => (int)$e['id'], 'site' => $e['sname'], 'name' => $e['name'], 'category' => kh_cat((string)$e['category']), 'location' => $e['location'], 'model' => $e['model'], 'maker' => $e['maker'], 'mgmt_no' => $e['mgmt_no'], 'installed_on' => $e['installed_on'] ?: null, 'capacity' => $e['capacity'], 'vendor' => $e['vname'], 'status' => kh_status_label((string)$e['status']),
            'plans' => array_map('kh_mcp_plan', kh_due(true, 'p.equip_id = ?', array((int)$e['id'])))), kh_all($sql . ' ORDER BY s.name, e.name LIMIT 500', $p)), 'note' => $note);
    }
    if ($cmd === 'records') {
        $sql = 'SELECT r.*, p.kind, p.label, e.name ename, s.name sname FROM records r JOIN plans p ON p.id = r.plan_id JOIN equips e ON e.id = p.equip_id JOIN sites s ON s.id = e.site_id WHERE 1'; $p = array();
        if ((int)($a['equipment_id'] ?? 0)) { $sql .= ' AND e.id = ?'; $p[] = (int)$a['equipment_id']; }
        return array('records' => array_map(fn($r) => array('id' => (int)$r['id'], 'site' => $r['sname'], 'equipment' => $r['ename'], 'inspection' => kh_plan_name($r), 'done_on' => $r['done_on'], 'vendor' => $r['vendor_name'], 'result' => kh_results()[$r['result']] ?? '', 'findings' => $r['findings'], 'action' => $r['action'], 'action_on' => $r['action_on'] ?: null, 'reported_on' => $r['reported_on'] ?: null, 'keep_until_guide' => kh_keep_until($r, (string)$r['kind']) ?: null),
            kh_all($sql . ' ORDER BY r.done_on DESC LIMIT 300', $p)), 'note' => $note);
    }
    if ($cmd === 'schedule') {
        $y = (int)($a['year'] ?? date('Y')); if ($y < 2000 || $y > 2100) $y = (int)date('Y');
        return array('year' => $y, 'rows' => array_map(function ($x) { $m = array(); foreach ($x['m'] as $i => $c) if ($c['done'] || $c['plan'] || $c['over']) $m[(string)$i] = array('done' => $c['done'], 'overdue_guide' => $c['over'], 'planned_guide' => $c['plan']); return array('site' => $x['p']['sname'], 'equipment' => $x['p']['ename'], 'inspection' => kh_plan_name($x['p']), 'months' => $m); }, kh_schedule($y)), 'note' => $note);
    }
    if ($cmd === 'requests') {
        $ym = (string)($a['month'] ?? date('Y-m', strtotime(date('Y-m-01') . ' +1 month'))); if (!preg_match('/^\d{4}-\d{2}$/', $ym)) return array('_error' => 'month は 2027-01 のように書いてください', '_code' => 400);
        return array('month' => $ym, 'vendors' => array_values(array_map(fn($g) => array('vendor' => $g['v']['name'] ?? '（業者が決まっていない）', 'items' => array_map('kh_mcp_plan', $g['items'])), kh_requests($ym))), 'note' => 'メールは送らない（下書きは画面に出す）。' . $note);
    }
    if ($cmd === 'rules') return array('kinds' => array_values(array_map(fn($k) => array('name' => $k['name'], 'basis' => $k['basis'], 'interval' => $k['every'] ? kh_every_label($k['every']) : null, 'interval_note' => $k['every_note'], 'who' => $k['who'] ?: null, 'report' => $k['report'] ?: null, 'record_keeping' => $k['keep_note'] ?: null), kh_kinds())),
        'laws' => array_values(array_map(fn($l) => $l['name'] . '（' . $l['ver'] . '）', kh_laws())));
    return array('_error' => '知らない cmd です: ' . $cmd, '_code' => 400);
}

/* ================= デモの見本 ================= */
function kh_demo_seed(PDO $db): void
{
    $f = KH_HOME . '/demo_seed/seed.php';
    if (is_file($f)) { require $f; kh_demo_seed_run($db); }
}
