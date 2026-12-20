<?php
/**
 * Kurage 法定点検台帳 — 印刷（独自の書式）。
 * 年間の予定表（A4 横）・設備ごとの点検記録簿（A4 縦）・業者への依頼の一覧（A4 縦）。
 * 点検記録簿は、法令の様式（建築基準法の定期調査・検査の報告書、消防用設備等の点検結果報告書など）の写しではない。台帳に入れた事項を並べたもの。
 * MIT License / (c) 株式会社エクスブリッジ
 */
function kh_print_head(string $title, string $size): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    if (!KH_DEMO) header('X-Robots-Tag: noindex');
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . (!KH_DEMO ? '<meta name="robots" content="noindex">' : '') . '<title>' . h($title) . '</title><style>'
       . '@page{size:' . $size . ';margin:11mm}*{box-sizing:border-box}body{margin:0;font-family:"Hiragino Sans","Yu Gothic","Noto Sans JP","Noto Sans CJK JP",sans-serif;color:#000;font-size:9.5pt;line-height:1.45;background:#e9eef3}'
       . '.sheet{background:#fff;max-width:' . (str_contains($size, 'landscape') ? '277mm' : '190mm') . ';margin:12px auto;padding:9mm;box-shadow:0 1px 4px rgba(0,0,0,.15)}h1{font-size:14pt;text-align:center;margin:0 0 3mm;letter-spacing:.08em}h2{font-size:11pt;margin:4mm 0 1.5mm}'
       . 'table{border-collapse:collapse;width:100%;margin:0 0 3mm}th,td{border:1px solid #000;padding:1.2mm 1.6mm;vertical-align:top;text-align:left;word-break:break-word}th{background:#eef0f2;font-weight:700;white-space:nowrap;font-size:8.5pt}td.d{white-space:nowrap}'
       . 'table.cal th,table.cal td{text-align:center;padding:1mm .6mm;font-size:8pt}table.cal td.l{text-align:left;font-size:8pt;width:62mm}.mk{font-weight:700}.mk.over{color:#a00}.mut{color:#555}'
       . '.meta{display:flex;justify-content:space-between;font-size:8.5pt;margin:0 0 2mm}.foot{font-size:7.5pt;color:#333;margin-top:3mm}.bar{max-width:190mm;margin:10px auto 0;display:flex;gap:8px;font-family:sans-serif}.bar button,.bar a{font-size:14px;padding:7px 14px;border-radius:8px;border:1px solid #2a5d8f;background:#fff;color:#1d4469;text-decoration:none;cursor:pointer}'
       . '.sign{display:flex;gap:4mm;justify-content:flex-end;margin-top:3mm}.sign div{border:1px solid #000;width:24mm;height:18mm;font-size:8pt;text-align:center;padding-top:1mm}'
       . '@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.bar{display:none}.pb{page-break-after:always}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}'
       . '@media(max-width:760px){.sheet{padding:4mm;margin:6px}.scroll{overflow-x:auto}}'
       . '</style></head><body><div class="bar"><button onclick="print()">印刷する</button><a href="' . h(kh_u()) . '">台帳に戻る</a></div>';
}
function kh_page_print(): void
{
    $f = (string)($_GET['f'] ?? ''); $id = (int)($_GET['id'] ?? 0);
    if ($f === 'equip') { $e = kh_get('equips', $id); if (!$e) { kh_404(); return; } kh_print_equip($e); return; }
    if ($f === 'schedule') { kh_print_schedule((int)($_GET['y'] ?? date('Y')), (int)($_GET['site'] ?? 0)); return; }
    if ($f === 'requests') { kh_print_requests((string)($_GET['ym'] ?? date('Y-m', strtotime(date('Y-m-01') . ' +1 month')))); return; }
    kh_404();
}
/** 年間の予定表（A4 横）。 */
function kh_print_schedule(int $year, int $site): void
{
    if ($year < 2000 || $year > 2100) $year = (int)date('Y');
    $sc = $site ? kh_schedule($year, 'e.site_id = ?', array($site)) : kh_schedule($year);
    $sc = array_values(array_filter($sc, fn($x) => array_sum(array_map(fn($c) => count($c['done']) + count($c['plan']) + count($c['over']), $x['m'])) > 0));
    $s = $site ? kh_get('sites', $site) : null;
    kh_print_head($year . '年 点検の予定表｜' . KH_NAME, 'A4 landscape');
    echo '<div class="sheet"><h1>' . $year . '年 法定点検の予定表' . ($s ? '（' . h($s['name']) . '）' : '') . '</h1><div class="meta"><span>' . h(KH_ORG_NAME) . '</span><span>印刷した日 ' . h(kh_today()) . '</span></div>'
       . ($sc ? '<div class="scroll">' . kh_schedule_table($sc, $year, false) . '</div>' : '<p>この年の予定と記録がありません。</p>')
       . '<p class="foot">済＝その月に記録がある　過＝期限の目安が過ぎている　予＝次の期限の目安から周期で数えた予定（数字は回数）。周期は法令で決まるもの、または会社が入れた特定行政庁・保安規程などの定めです。目安で、最終判断は管理者・点検業者・所管の行政が行います。</p>'
       . '<div class="sign"><div>担当</div><div>管理者</div></div></div></body></html>';
}
/** 設備ごとの点検記録簿（A4 縦）。 */
function kh_print_equip(array $e): void
{
    $s = kh_get('sites', (int)$e['site_id']); $vd = kh_get('vendors', (int)$e['vendor_id']);
    kh_print_head('点検記録簿 ' . $e['name'] . '｜' . KH_NAME, 'A4 portrait');
    echo '<div class="sheet"><h1>設備の点検記録簿</h1><div class="meta"><span>' . h(KH_ORG_NAME) . '</span><span>印刷した日 ' . h(kh_today()) . '</span></div>'
       . '<table><tr><th>設備</th><td>' . h($e['name']) . '</td><th>種類</th><td>' . h(kh_cat((string)$e['category'])) . '</td></tr>'
       . '<tr><th>拠点・場所</th><td>' . h(($s['name'] ?? '') . '　' . $e['location']) . '</td><th>管理番号</th><td>' . h($e['mgmt_no']) . '</td></tr>'
       . '<tr><th>型式・メーカー</th><td>' . h(trim($e['model'] . '　' . $e['maker'])) . '</td><th>製造番号など</th><td>' . h($e['serial']) . '</td></tr>'
       . '<tr><th>設置日</th><td>' . h($e['installed_on']) . '</td><th>能力・容量</th><td>' . h($e['capacity']) . '</td></tr>'
       . '<tr><th>点検を頼む業者</th><td colspan="3">' . h($vd ? trim($vd['name'] . '　' . $vd['person'] . '　' . $vd['tel']) : '') . '</td></tr></table>';
    foreach (kh_all('SELECT * FROM plans WHERE equip_id = ? ORDER BY stopped, id', array((int)$e['id'])) as $p) {
        $k = kh_k((string)$p['kind']); $n = kh_plan_next($p); $rs = array_reverse(kh_records_of((int)$p['id']));
        echo '<h2>' . h(kh_plan_name($p)) . '</h2><table><tr><th>根拠</th><td>' . h($k['basis']) . '</td><th>周期</th><td>' . ($n['every'] ? h(kh_every_label($n['every'])) . 'ごと（' . ($n['src'] === 'company' ? '会社の定め' . ($p['basis_note'] !== '' ? '：' . h($p['basis_note']) : '') : '法令') . '）' : '—') . '</td></tr>'
           . '<tr><th>次の期限の目安</th><td colspan="3">' . h(($n['next'] ?: '—') . '（' . $n['note'] . '）') . '</td></tr>' . ($k['keep_note'] !== '' ? '<tr><th>記録</th><td colspan="3">' . h($k['keep_note']) . '</td></tr>' : '') . '</table>';
        echo '<div class="scroll"><table><tr><th>実施日</th><th>業者・実施した者</th><th>結果・指摘の内容</th><th>処置（終えた日）</th><th>報告した日</th></tr>';
        foreach ($rs as $r) echo '<tr><td class="d">' . h($r['done_on']) . ($r['sticker_ym'] !== '' ? '<br>標章 ' . h($r['sticker_ym']) : '') . '</td><td>' . h($r['vendor_name']) . '<br>' . h($r['inspector']) . '</td><td>' . h(kh_results()[$r['result']] ?? '') . ($r['findings'] !== '' ? '<br>' . nl2br(h($r['findings'])) : '') . '</td><td>' . nl2br(h($r['action'])) . ($r['action_on'] !== '' ? '<br>（' . h($r['action_on']) . '）' : '') . '</td><td class="d">' . h($k['report'] !== '' ? ($r['reported_on'] ?: 'まだ') : '—') . '</td></tr>';
        if (!$rs) echo '<tr><td colspan="5">記録がありません。</td></tr>';
        echo '</table></div>';
    }
    echo '<div class="sign"><div>担当</div><div>管理者</div></div>'
       . '<p class="foot">この点検記録簿は、台帳に入れた事項を並べた独自の書式です。法令の様式（建築基準法 第12条の報告書、消防用設備等の点検結果報告書、定期自主検査の記録など）の代わりにはなりません。業者から受け取った報告書・検査の記録は、あわせて保存してください。次の期限は目安で、最終判断は管理者・点検業者・所管の行政が行います。</p></div></body></html>';
}
/** 業者への依頼の一覧（A4 縦）。 */
function kh_print_requests(string $ym): void
{
    if (!preg_match('/^\d{4}-\d{2}$/', $ym)) $ym = date('Y-m', strtotime(date('Y-m-01') . ' +1 month'));
    kh_print_head('業者への依頼 ' . $ym . '｜' . KH_NAME, 'A4 portrait');
    echo '<div class="sheet"><h1>' . h(str_replace('-', '年', $ym)) . '月 点検の依頼の一覧</h1><div class="meta"><span>' . h(KH_ORG_NAME) . '</span><span>印刷した日 ' . h(kh_today()) . '</span></div>';
    $rq = kh_requests($ym);
    if (!$rq) echo '<p>この月に期限の目安が来る点検はありません。</p>';
    foreach ($rq as $g) {
        $v = $g['v'];
        echo '<h2>' . h($v['name'] ?? '業者が決まっていない点検') . ($v ? '　<span class="mut">' . h(trim($v['person'] . '　' . $v['tel'])) . '</span>' : '') . '</h2><table><tr><th>次の時期の目安</th><th>拠点・設備</th><th>点検</th><th>前回</th><th>日程</th></tr>';
        foreach ($g['items'] as $x) echo '<tr><td class="d">' . h($x['n']['next']) . ($x['n']['lv'] === 'over' ? '（過ぎている）' : '') . '</td><td>' . h($x['p']['sname'] . '　' . $x['p']['ename']) . '</td><td>' . h(kh_plan_name($x['p'])) . '</td><td class="d">' . h($x['n']['last']['done_on'] ?? '—') . '</td><td style="width:28mm"></td></tr>';
        echo '</table>';
    }
    echo '<p class="foot">次の時期は、前回の実施日と周期から出した目安です。</p></div></body></html>';
}
