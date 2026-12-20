<?php
/**
 * Kurage 法定点検台帳（建物・設備）— 制度の決まり（e-Gov 法令API v2 で条文を確かめた値だけを持つ。tests/verify_egov.py が条文と版を突き合わせる）。
 * 周期・報告・記録の保存を変えるときは、条文を読み直してから data/NOTICE.md の版も直す。
 * 「一年以内ごとに一回」「一年を超えない期間ごとに一回」は、前回の日から1年後の同じ日を次の期限の目安とする（月末は月の最後の日に寄せる）。
 * 「毎年一回以上」（水道法施行規則・浄化槽法）は暦の年ごとの決まりだが、この台帳は前回から1年後を目安として出す（画面にそう書く）。
 * 周期が特定行政庁・保安規程・告示で決まるものは、条文で確かめた範囲だけを書き、周期は会社が入れる。
 * MIT License / (c) 株式会社エクスブリッジ
 */

/* ---------- 出どころ（e-Gov の法令ID と、確かめた版） ---------- */
function kh_laws(): array
{
    return array(
        'kijun'    => array('name' => '建築基準法', 'short' => '建基法', 'id' => '325AC0000000201', 'ver' => '325AC0000000201_20261124_508AC0000000023'),
        'kijunrei' => array('name' => '建築基準法施行令', 'short' => '建基令', 'id' => '325CO0000000338', 'ver' => '325CO0000000338_20261124_508CO0000000355'),
        'kijunki'  => array('name' => '建築基準法施行規則', 'short' => '建基則', 'id' => '325M50004000040', 'ver' => '325M50004000040_20261124_508M60000800088'),
        'denki'    => array('name' => '電気事業法', 'short' => '電事法', 'id' => '339AC0000000170', 'ver' => '339AC0000000170_20261202_508AC0000000068'),
        'denkiki'  => array('name' => '電気事業法施行規則', 'short' => '電事則', 'id' => '407M50000400077', 'ver' => '407M50000400077_20261202_508M60000400086'),
        'suido'    => array('name' => '水道法', 'short' => '水道法', 'id' => '332AC0000000177', 'ver' => '332AC0000000177_20250701_507AC0000000051'),
        'suidorei' => array('name' => '水道法施行令', 'short' => '水道令', 'id' => '332CO0000000336', 'ver' => '332CO0000000336_20250401_506CO0000000102'),
        'suidoki'  => array('name' => '水道法施行規則', 'short' => '水道則', 'id' => '332M50000100045', 'ver' => '332M50000100045_20260917_508M60001800001'),
        'bil'      => array('name' => '建築物における衛生的環境の確保に関する法律', 'short' => '建築物衛生法', 'id' => '345AC1000000020', 'ver' => '345AC1000000020_20250601_504AC0000000068'),
        'bilrei'   => array('name' => '建築物における衛生的環境の確保に関する法律施行令', 'short' => '建築物衛生法施行令', 'id' => '345CO0000000304', 'ver' => '345CO0000000304_20250416_507CO0000000180'),
        'bilki'    => array('name' => '建築物における衛生的環境の確保に関する法律施行規則', 'short' => '建築物衛生法施行規則', 'id' => '346M50000100002', 'ver' => '346M50000100002_20261001_508M60000100107'),
        'shoubou'  => array('name' => '消防法', 'short' => '消防法', 'id' => '323AC1000000186', 'ver' => '323AC1000000186_20261218_508AC0000000098'),
        'shoubourei' => array('name' => '消防法施行令', 'short' => '消防令', 'id' => '336CO0000000037', 'ver' => '336CO0000000037_20251001_507CO0000000085'),
        'shoubouki' => array('name' => '消防法施行規則', 'short' => '消防則', 'id' => '336M50000008006', 'ver' => '336M50000008006_20260626_508M60000008081'),
        'jouka'    => array('name' => '浄化槽法', 'short' => '浄化槽法', 'id' => '358AC1000000043', 'ver' => '358AC1000000043_20261218_508AC0000000098'),
        'joukaki'  => array('name' => '環境省関係浄化槽法施行規則', 'short' => '浄化槽法施行規則', 'id' => '359M50000100017', 'ver' => '359M50000100017_20260831_508M60001000023'),
        'anei'     => array('name' => '労働安全衛生規則', 'short' => '安衛則', 'id' => '347M50002000032', 'ver' => '347M50002000032_20261001_508M60000100116'),
        'crane'    => array('name' => 'クレーン等安全規則', 'short' => 'クレーン則', 'id' => '347M50002000034', 'ver' => '347M50002000034_20260401_508M60000100003'),
        'gondola'  => array('name' => 'ゴンドラ安全規則', 'short' => 'ゴンドラ則', 'id' => '347M50002000035', 'ver' => '347M50002000035_20260401_508M60000100003'),
        'boiler'   => array('name' => 'ボイラー及び圧力容器安全規則', 'short' => 'ボイラー則', 'id' => '347M50002000033', 'ver' => '347M50002000033_20260401_508M60000100003'),
        'yuki'     => array('name' => '有機溶剤中毒予防規則', 'short' => '有機則', 'id' => '347M50002000036', 'ver' => '347M50002000036_20261001_508M60000100116'),
        'tokka'    => array('name' => '特定化学物質障害予防規則', 'short' => '特化則', 'id' => '347M50002000039', 'ver' => '347M50002000039_20261001_508M60000100116'),
        'funjin'   => array('name' => '粉じん障害防止規則', 'short' => '粉じん則', 'id' => '354M50002000018', 'ver' => '354M50002000018_20261001_508M60000100116'),
    );
}
function kh_law_url(string $k): string { return 'https://laws.e-gov.go.jp/law/' . kh_laws()[$k]['id']; }

/* ---------- 設備の種類（台帳の分類。点検の種類の候補を絞るのに使う） ---------- */
function kh_categories(): array
{
    return array(
        'tatemono' => '建物（敷地・構造）', 'shoukouki' => '昇降機（エレベーター・エスカレーター）', 'kenchiku_setsubi' => '建築設備（換気・排煙・非常照明・給排水）', 'bouka' => '防火設備（防火扉・防火シャッター）',
        'denki' => '自家用電気工作物（受変電設備・キュービクル・非常用発電機）', 'shoubou' => '消防用設備等', 'jusui' => '受水槽・貯水槽', 'eisei' => '空気環境・給排水・清掃・防除（建築物衛生法）',
        'jouka' => '浄化槽', 'fork' => 'フォークリフト', 'kensetsu' => '車両系建設機械', 'crane' => 'クレーン', 'mcrane' => '移動式クレーン', 'gondola' => 'ゴンドラ', 'boiler' => 'ボイラー',
        'kyokuhai' => '局所排気装置・プッシュプル型換気装置・除じん装置', 'ashiba' => '足場', 'sonota' => 'その他',
    );
}

/* ---------- 点検の種類 ---------- */
/**
 * 点検の種類ごとの決まり。
 *   name     … 画面の名前　cat … 当てはまる設備の種類　law … kh_laws のキー　basis … 根拠の条（短く）
 *   every    … 法令で決まる周期 array(数, 'm'|'d')。null は「会社が入れる」（特定行政庁・保安規程・告示などで決まる）
 *   every_note … 周期の書き方（条文の言葉を短くしたもの）　range … 会社が入れるときに条文で確かめた範囲（月） array(下限, 上限)
 *   yearly   … 「毎年一回（以上）」の決まり（暦の年。台帳は前回から1年後を目安に出す）
 *   who      … 点検する人（条文の言葉を短く）　report … 報告の決まり（''＝定期の報告の決まりなし）　report_each … 点検のたびに報告する
 *   report_cycle … 報告の周期の型（'fire'＝防火対象物の区分で1年か3年）
 *   keep     … 記録の保存年数（0＝条文で確かめていない・決まりなし）　keep_note … 保存の言葉
 *   sticker  … 特定自主検査（検査標章を貼る）　once … 一度だけの検査 array(起点から何月を経過した日, 何月間)
 */
function kh_kinds(): array
{
    $tatemono_report = '特定行政庁に報告（建築基準法 第12条第1項）。報告書は別記第36号の2様式・定期調査報告概要書は第36号の3様式（特定行政庁が規則で様式を定めたときはその様式。建基則 第5条第3項）';
    $setsubi_report = '特定行政庁に報告（建築基準法 第12条第3項）。昇降機は別記第36号の4・第36号の5様式、建築設備は第36号の6・第36号の7様式、防火設備は第36号の8・第36号の9様式（特定行政庁が規則で様式を定めたときはその様式。建基則 第6条第3項）';
    $setsubi_range = '建築設備等の種類・用途・構造等に応じて、おおむね6月から1年まで（国土交通大臣が定める検査の項目は1年から3年まで）の間隔で特定行政庁が定める時期（建基則 第6条第1項）';
    $anei_rec = '検査年月日・方法・箇所・結果・実施者の氏名・補修等の措置の内容を記録し3年保存';
    return array(
        /* ----- 建築基準法 第12条 ----- */
        'tatemono_chosa' => array('name' => '特定建築物の定期調査', 'cat' => array('tatemono'), 'law' => 'kijun', 'basis' => '建築基準法 第12条第1項・建基則 第5条', 'every' => null,
            'every_note' => '建築物の用途・構造・延べ面積等に応じて、おおむね6月から3年までの間隔で特定行政庁が定める時期（建基則 第5条第1項）。特定行政庁の定めを入れてください', 'range' => array(6, 36),
            'who' => '一級建築士・二級建築士・建築物調査員', 'report' => $tatemono_report, 'report_each' => true, 'keep' => 0, 'keep_note' => ''),
        'shoukouki' => array('name' => '昇降機の定期検査', 'cat' => array('shoukouki'), 'law' => 'kijun', 'basis' => '建築基準法 第12条第3項・建基令 第16条第3項第1号・建基則 第6条', 'every' => null,
            'every_note' => $setsubi_range . '。特定行政庁の定めを入れてください', 'range' => array(6, 36),
            'who' => '一級建築士・二級建築士・建築設備等検査員', 'report' => $setsubi_report, 'report_each' => true, 'keep' => 0, 'keep_note' => ''),
        'kenchiku_setsubi' => array('name' => '建築設備の定期検査', 'cat' => array('kenchiku_setsubi'), 'law' => 'kijun', 'basis' => '建築基準法 第12条第3項・建基則 第6条', 'every' => null,
            'every_note' => $setsubi_range . '。特定行政庁の定めを入れてください', 'range' => array(6, 36),
            'who' => '一級建築士・二級建築士・建築設備等検査員', 'report' => $setsubi_report, 'report_each' => true, 'keep' => 0, 'keep_note' => ''),
        'bouka' => array('name' => '防火設備の定期検査', 'cat' => array('bouka'), 'law' => 'kijun', 'basis' => '建築基準法 第12条第3項・建基令 第16条第3項第2号・建基則 第6条', 'every' => null,
            'every_note' => $setsubi_range . '。特定行政庁の定めを入れてください', 'range' => array(6, 36),
            'who' => '一級建築士・二級建築士・建築設備等検査員', 'report' => $setsubi_report, 'report_each' => true, 'keep' => 0, 'keep_note' => ''),

        /* ----- 電気事業法 ----- */
        'denki_tenken' => array('name' => '自家用電気工作物の点検（保安規程による）', 'cat' => array('denki'), 'law' => 'denki', 'basis' => '電気事業法 第42条・電事則 第50条第3項第3号', 'every' => null,
            'every_note' => '巡視・点検・検査は保安規程に定める（電事則 第50条第3項第3号）。月次・年次など、保安規程で決めた周期を予定ごとに入れてください。保安管理業務を外部に委託するときの点検の頻度は告示で決まります（電事則 第53条第2項第5号。告示は未確認）', 'range' => null,
            'who' => '電気主任技術者（電気事業法 第43条）。保安管理業務の外部委託の承認を受けたときは委託先（電事則 第52条第2項）', 'report' => '', 'report_each' => false,
            'keep' => 0, 'keep_note' => '保安についての記録は保安規程に定める（電事則 第50条第3項第7号）。保存期間は保安規程によります'),

        /* ----- 水道法（簡易専用水道） ----- */
        'jusui_souji' => array('name' => '簡易専用水道の水槽の掃除', 'cat' => array('jusui'), 'law' => 'suido', 'basis' => '水道法 第34条の2第1項・水道則 第55条第1号', 'every' => array(12, 'm'), 'yearly' => true,
            'every_note' => '水槽の掃除を毎年1回以上定期に行う（水道則 第55条第1号）。簡易専用水道は、水道事業の水だけを水源とし、水槽の有効容量の合計が10立方メートルを超えるもの（水道法 第3条第7項・水道令 第2条）',
            'who' => '（条文に資格の定めなし）', 'report' => '', 'report_each' => false, 'keep' => 0, 'keep_note' => ''),
        'jusui_kensa' => array('name' => '簡易専用水道の管理の検査', 'cat' => array('jusui'), 'law' => 'suido', 'basis' => '水道法 第34条の2第2項・水道則 第56条', 'every' => array(12, 'm'), 'yearly' => true,
            'every_note' => '毎年1回以上定期に、地方公共団体の機関または国土交通大臣・環境大臣の登録を受けた者の検査を受ける（水道法 第34条の2第2項・水道則 第56条第1項）',
            'who' => '地方公共団体の機関・登録を受けた検査機関', 'report' => '', 'report_each' => false, 'keep' => 0, 'keep_note' => ''),

        /* ----- 建築物衛生法（特定建築物） ----- */
        'bil_kuuki' => array('name' => '空気環境の測定', 'cat' => array('eisei'), 'law' => 'bil', 'basis' => '建築物衛生法施行規則 第3条の2第3号', 'every' => array(2, 'm'),
            'every_note' => '空気調和設備・機械換気設備を設けている場合、浮遊粉じん・一酸化炭素・二酸化炭素などを2月以内ごとに1回、定期に測定', 'who' => '（条文に資格の定めなし）', 'report' => '', 'report_each' => false,
            'keep' => 5, 'keep_note' => '測定・検査の結果、設備の点検・整備の状況を帳簿書類に記載し5年保存（建築物衛生法施行規則 第20条）'),
        'bil_reikyaku' => array('name' => '冷却塔・加湿装置・排水受けの点検', 'cat' => array('eisei'), 'law' => 'bil', 'basis' => '建築物衛生法施行規則 第3条の18第2号〜第4号', 'every' => array(1, 'm'),
            'every_note' => '使用開始時と、使用を開始した後1月以内ごとに1回、定期に汚れの状況を点検（1月を超えて使わない期間は除く）', 'who' => '（条文に資格の定めなし）', 'report' => '', 'report_each' => false,
            'keep' => 5, 'keep_note' => '帳簿書類に記載し5年保存（建築物衛生法施行規則 第20条）'),
        'bil_reikyaku_seisou' => array('name' => '冷却塔・冷却水の水管・加湿装置の清掃', 'cat' => array('eisei'), 'law' => 'bil', 'basis' => '建築物衛生法施行規則 第3条の18第5号', 'every' => array(12, 'm'),
            'every_note' => 'それぞれ1年以内ごとに1回、定期に清掃', 'who' => '（条文に資格の定めなし）', 'report' => '', 'report_each' => false,
            'keep' => 5, 'keep_note' => '帳簿書類に記載し5年保存（建築物衛生法施行規則 第20条）'),
        'bil_suishitsu' => array('name' => '飲料水の水質検査（6月以内ごとの項目）', 'cat' => array('eisei', 'jusui'), 'law' => 'bil', 'basis' => '建築物衛生法施行規則 第4条第1項第3号イ', 'every' => array(6, 'm'),
            'every_note' => '水道・専用水道の水だけを水源とする場合、水質基準省令の決まった項目を6月以内ごとに1回、定期に検査（毎年の測定期間中に1回の項目は別。同号ロ）', 'who' => '（条文に資格の定めなし）', 'report' => '', 'report_each' => false,
            'keep' => 5, 'keep_note' => '帳簿書類に記載し5年保存（建築物衛生法施行規則 第20条）'),
        'bil_chosui' => array('name' => '貯水槽の清掃', 'cat' => array('eisei', 'jusui'), 'law' => 'bil', 'basis' => '建築物衛生法施行規則 第4条第1項第7号', 'every' => array(12, 'm'),
            'every_note' => '遊離残留塩素の検査は7日以内ごと、貯水槽の清掃は1年以内ごとに1回、定期に行う', 'who' => '（条文に資格の定めなし）', 'report' => '', 'report_each' => false,
            'keep' => 5, 'keep_note' => '帳簿書類に記載し5年保存（建築物衛生法施行規則 第20条）'),
        'bil_haisui' => array('name' => '排水に関する設備の掃除', 'cat' => array('eisei'), 'law' => 'bil', 'basis' => '建築物衛生法施行規則 第4条の3第1項', 'every' => array(6, 'm'),
            'every_note' => '6月以内ごとに1回、定期に掃除', 'who' => '（条文に資格の定めなし）', 'report' => '', 'report_each' => false,
            'keep' => 5, 'keep_note' => '帳簿書類に記載し5年保存（建築物衛生法施行規則 第20条）'),
        'bil_souji' => array('name' => '大掃除', 'cat' => array('eisei'), 'law' => 'bil', 'basis' => '建築物衛生法施行規則 第4条の5第1項', 'every' => array(6, 'm'),
            'every_note' => '日常の掃除のほか、大掃除を6月以内ごとに1回、定期に、統一的に行う', 'who' => '（条文に資格の定めなし）', 'report' => '', 'report_each' => false,
            'keep' => 5, 'keep_note' => '帳簿書類に記載し5年保存（建築物衛生法施行規則 第20条）'),
        'bil_nezumi' => array('name' => 'ねずみ等の調査（防除）', 'cat' => array('eisei'), 'law' => 'bil', 'basis' => '建築物衛生法施行規則 第4条の5第2項第1号', 'every' => array(6, 'm'),
            'every_note' => 'ねずみ等の発生場所・生息場所・侵入経路・被害の状況を6月以内ごとに1回、定期に、統一的に調査し、結果に基づいて必要な措置をとる', 'who' => '（条文に資格の定めなし）', 'report' => '', 'report_each' => false,
            'keep' => 5, 'keep_note' => '帳簿書類に記載し5年保存（建築物衛生法施行規則 第20条）'),

        /* ----- 消防法 ----- */
        'shoubou' => array('name' => '消防用設備等の点検', 'cat' => array('shoubou'), 'law' => 'shoubou', 'basis' => '消防法 第17条の3の3・消防則 第31条の6', 'every' => null,
            'every_note' => '種類と点検の内容に応じて、1年以内で消防庁長官が定める期間ごと（消防則 第31条の6第1項）。期間を定めた告示はこの台帳では確かめていないので、点検の内容ごとに予定を分けて周期を入れてください', 'range' => array(1, 12),
            'who' => '延べ面積1,000平方メートル以上の特定防火対象物などは消防設備士・消防設備点検資格者、その他は自ら点検できる（消防法 第17条の3の3・消防令 第36条第2項）',
            'report' => '点検の結果を維持台帳に記録し、消防長または消防署長に報告。特定防火対象物（令別表第一(1)〜(4)項・(5)項イ・(6)項・(9)項イ・(16)項イ・(16の2)項・(16の3)項）は1年に1回、その他は3年に1回（消防則 第31条の6第3項）',
            'report_each' => false, 'report_cycle' => 'fire', 'keep' => 0, 'keep_note' => '点検の結果は維持台帳に記録する（消防則 第31条の6第3項）。保存の年数は条文に無い'),

        /* ----- 浄化槽法 ----- */
        'jouka_hoshu' => array('name' => '浄化槽の保守点検', 'cat' => array('jouka'), 'law' => 'jouka', 'basis' => '浄化槽法 第10条第1項・浄化槽法施行規則 第5条・第6条', 'every' => null,
            'every_note' => '処理方式と処理対象人員で決まる期間ごとに1回以上（浄化槽法施行規則 第6条第2項の表：1週・2週・3月・4月など。みなし浄化槽は同条第1項の表）。最初の保守点検は使用開始の直前（同第5条第1項）。浄化槽の方式に合う期間を入れてください', 'range' => null,
            'who' => '登録を受けた保守点検業者・浄化槽管理士に委託できる（浄化槽法 第10条第3項）', 'report' => '', 'report_each' => false,
            'keep' => 3, 'keep_note' => '保守点検・清掃の記録を3年保存（浄化槽法施行規則 第5条第8項）'),
        'jouka_seisou' => array('name' => '浄化槽の清掃', 'cat' => array('jouka'), 'law' => 'jouka', 'basis' => '浄化槽法 第10条第1項・浄化槽法施行規則 第7条', 'every' => array(12, 'm'), 'yearly' => true,
            'every_note' => '毎年1回（全ばっ気方式の浄化槽は、おおむね6月ごとに1回以上。浄化槽法施行規則 第7条）', 'who' => '浄化槽清掃業者に委託できる（浄化槽法 第10条第3項）', 'report' => '', 'report_each' => false,
            'keep' => 3, 'keep_note' => '保守点検・清掃の記録を3年保存（浄化槽法施行規則 第5条第8項）'),
        'jouka_kensa' => array('name' => '浄化槽の定期検査（第11条の水質検査）', 'cat' => array('jouka'), 'law' => 'jouka', 'basis' => '浄化槽法 第11条第1項', 'every' => array(12, 'm'), 'yearly' => true,
            'every_note' => '毎年1回、指定検査機関の行う水質に関する検査を受ける', 'who' => '指定検査機関', 'report' => '', 'report_each' => false, 'keep' => 0, 'keep_note' => ''),
        'jouka_7jou' => array('name' => '浄化槽の設置後等の水質検査（第7条）', 'cat' => array('jouka'), 'law' => 'jouka', 'basis' => '浄化槽法 第7条第1項・浄化槽法施行規則 第4条第1項', 'every' => null, 'once' => array(3, 5),
            'every_note' => '新たに設置し、または構造・規模を変えた浄化槽は、使用開始後3月を経過した日から5月間に、指定検査機関の検査を受ける（一度だけ）。予定の「起点の日」に使用開始の日を入れてください', 'range' => null,
            'who' => '指定検査機関', 'report' => '', 'report_each' => false, 'keep' => 0, 'keep_note' => ''),

        /* ----- 労働安全衛生（定期自主検査・検査証） ----- */
        'fork_nen' => array('name' => 'フォークリフトの定期自主検査（1年・特定自主検査）', 'cat' => array('fork'), 'law' => 'anei', 'basis' => '安衛則 第151条の21・第151条の24', 'every' => array(12, 'm'),
            'every_note' => '1年を超えない期間ごとに1回、定期に（1年を超えて使わない期間は除き、使い始める際に行う）', 'who' => '厚生労働省令で定める資格を有する労働者、または登録を受けた検査業者（特定自主検査）',
            'report' => '', 'report_each' => false, 'sticker' => true, 'keep' => 3, 'keep_note' => $anei_rec . '（安衛則 第151条の23）。検査標章を見やすい箇所に貼る（同第151条の24第5項）'),
        'fork_tsuki' => array('name' => 'フォークリフトの定期自主検査（1月）', 'cat' => array('fork'), 'law' => 'anei', 'basis' => '安衛則 第151条の22', 'every' => array(1, 'm'),
            'every_note' => '1月を超えない期間ごとに1回、定期に（制動装置・クラッチ・操縦装置、荷役装置・油圧装置、ヘッドガード・バックレスト）', 'who' => '（事業者）', 'report' => '', 'report_each' => false,
            'keep' => 3, 'keep_note' => $anei_rec . '（安衛則 第151条の23）'),
        'kensetsu_nen' => array('name' => '車両系建設機械の定期自主検査（1年・特定自主検査）', 'cat' => array('kensetsu'), 'law' => 'anei', 'basis' => '安衛則 第167条・第169条の2', 'every' => array(12, 'm'),
            'every_note' => '1年以内ごとに1回、定期に（1年を超えて使わない期間は除く）', 'who' => '厚生労働省令で定める資格を有する労働者、または登録を受けた検査業者（特定自主検査）',
            'report' => '', 'report_each' => false, 'sticker' => true, 'keep' => 3, 'keep_note' => $anei_rec . '（安衛則 第169条）。検査標章を貼る（同第169条の2第8項）'),
        'kensetsu_tsuki' => array('name' => '車両系建設機械の定期自主検査（1月）', 'cat' => array('kensetsu'), 'law' => 'anei', 'basis' => '安衛則 第168条', 'every' => array(1, 'm'),
            'every_note' => '1月以内ごとに1回、定期に', 'who' => '（事業者）', 'report' => '', 'report_each' => false, 'keep' => 3, 'keep_note' => $anei_rec . '（安衛則 第169条）'),
        'crane_nen' => array('name' => 'クレーンの定期自主検査（1年）', 'cat' => array('crane'), 'law' => 'crane', 'basis' => 'クレーン則 第34条', 'every' => array(12, 'm'),
            'every_note' => '設置した後、1年以内ごとに1回、定期に。荷重試験を行う（検査証の更新の前後2月以内などは除く）', 'who' => '（事業者）', 'report' => '', 'report_each' => false,
            'keep' => 3, 'keep_note' => '自主検査と点検（作業開始前の点検を除く）の結果を記録し3年保存（クレーン則 第38条）'),
        'crane_tsuki' => array('name' => 'クレーンの定期自主検査（1月）', 'cat' => array('crane'), 'law' => 'crane', 'basis' => 'クレーン則 第35条', 'every' => array(1, 'm'),
            'every_note' => '1月以内ごとに1回、定期に（安全装置・警報装置・ブレーキ・クラッチ、ワイヤロープ、つり具、配線・コントローラーなど）', 'who' => '（事業者）', 'report' => '', 'report_each' => false,
            'keep' => 3, 'keep_note' => '結果を記録し3年保存（クレーン則 第38条）'),
        'crane_kensashou' => array('name' => 'クレーン検査証の有効期間（性能検査）', 'cat' => array('crane'), 'law' => 'crane', 'basis' => 'クレーン則 第10条・第40条・第43条', 'every' => array(24, 'm'),
            'every_note' => 'クレーン検査証の有効期間は2年（落成検査の結果で2年未満にできる。性能検査の結果で2年未満、または2年を超え3年以内で更新できる）。有効期間が違うときは「次の予定日」に満了日を入れてください', 'who' => '登録性能検査機関', 'report' => '', 'report_each' => false, 'keep' => 0, 'keep_note' => ''),
        'mcrane_nen' => array('name' => '移動式クレーンの定期自主検査（1年）', 'cat' => array('mcrane'), 'law' => 'crane', 'basis' => 'クレーン則 第76条', 'every' => array(12, 'm'),
            'every_note' => '設置した後、1年以内ごとに1回、定期に。荷重試験を行う', 'who' => '（事業者）', 'report' => '', 'report_each' => false,
            'keep' => 3, 'keep_note' => '自主検査の結果を記録し3年保存（クレーン則 第79条）'),
        'mcrane_tsuki' => array('name' => '移動式クレーンの定期自主検査（1月）', 'cat' => array('mcrane'), 'law' => 'crane', 'basis' => 'クレーン則 第77条', 'every' => array(1, 'm'),
            'every_note' => '1月以内ごとに1回、定期に', 'who' => '（事業者）', 'report' => '', 'report_each' => false, 'keep' => 3, 'keep_note' => '結果を記録し3年保存（クレーン則 第79条）'),
        'mcrane_kensashou' => array('name' => '移動式クレーン検査証の有効期間（性能検査）', 'cat' => array('mcrane'), 'law' => 'crane', 'basis' => 'クレーン則 第60条・第81条', 'every' => array(24, 'm'),
            'every_note' => '移動式クレーン検査証の有効期間は2年（製造検査・使用検査の結果で2年未満にできる）。有効期間が違うときは「次の予定日」に満了日を入れてください', 'who' => '登録性能検査機関', 'report' => '', 'report_each' => false, 'keep' => 0, 'keep_note' => ''),
        'gondola_tsuki' => array('name' => 'ゴンドラの定期自主検査（1月）', 'cat' => array('gondola'), 'law' => 'gondola', 'basis' => 'ゴンドラ則 第21条', 'every' => array(1, 'm'),
            'every_note' => '1月以内ごとに1回、定期に', 'who' => '（事業者）', 'report' => '', 'report_each' => false, 'keep' => 3, 'keep_note' => '結果を記録し3年保存（ゴンドラ則 第21条第3項）'),
        'gondola_kensashou' => array('name' => 'ゴンドラ検査証の有効期間（性能検査）', 'cat' => array('gondola'), 'law' => 'gondola', 'basis' => 'ゴンドラ則 第9条', 'every' => array(12, 'm'),
            'every_note' => '検査証の有効期間は1年', 'who' => '登録性能検査機関', 'report' => '', 'report_each' => false, 'keep' => 0, 'keep_note' => ''),
        'boiler_tsuki' => array('name' => 'ボイラーの定期自主検査（1月）', 'cat' => array('boiler'), 'law' => 'boiler', 'basis' => 'ボイラー則 第32条', 'every' => array(1, 'm'),
            'every_note' => '使用を開始した後、1月以内ごとに1回、定期に', 'who' => '（事業者）', 'report' => '', 'report_each' => false, 'keep' => 3, 'keep_note' => '結果を記録し3年保存（ボイラー則 第32条第3項）'),
        'boiler_kensashou' => array('name' => 'ボイラー検査証の有効期間（性能検査）', 'cat' => array('boiler'), 'law' => 'boiler', 'basis' => 'ボイラー則 第37条・第38条', 'every' => array(12, 'm'),
            'every_note' => 'ボイラー検査証の有効期間は1年（性能検査の結果で1年未満、または1年を超え2年以内で更新できる）。有効期間が違うときは「次の予定日」に満了日を入れてください', 'who' => '登録性能検査機関', 'report' => '', 'report_each' => false, 'keep' => 0, 'keep_note' => ''),
        'kyokuhai_yuki' => array('name' => '局所排気装置の定期自主検査（有機溶剤）', 'cat' => array('kyokuhai'), 'law' => 'yuki', 'basis' => '有機則 第20条', 'every' => array(12, 'm'),
            'every_note' => '1年以内ごとに1回、定期に（フード・ダクト・ファンの損傷、じんあいのたい積、吸気と排気の能力など）', 'who' => '（事業者）', 'report' => '', 'report_each' => false, 'keep' => 3, 'keep_note' => $anei_rec . '（有機則 第21条）'),
        'kyokuhai_tokka' => array('name' => '局所排気装置等の定期自主検査（特定化学物質）', 'cat' => array('kyokuhai'), 'law' => 'tokka', 'basis' => '特化則 第30条', 'every' => array(12, 'm'),
            'every_note' => '1年以内ごとに1回、定期に（局所排気装置・プッシュプル型換気装置・除じん装置など）', 'who' => '（事業者）', 'report' => '', 'report_each' => false, 'keep' => 3, 'keep_note' => $anei_rec . '（特化則 第32条）'),
        'kyokuhai_funjin' => array('name' => '局所排気装置等の定期自主検査（粉じん）', 'cat' => array('kyokuhai'), 'law' => 'funjin', 'basis' => '粉じん則 第17条', 'every' => array(12, 'm'),
            'every_note' => '1年以内ごとに1回、定期に（局所排気装置・プッシュプル型換気装置・除じん装置）', 'who' => '（事業者）', 'report' => '', 'report_each' => false, 'keep' => 3, 'keep_note' => $anei_rec . '（粉じん則 第18条）'),
        'ashiba' => array('name' => '足場の点検（作業開始前）', 'cat' => array('ashiba'), 'law' => 'anei', 'basis' => '安衛則 第567条・第568条', 'every' => null, 'nocycle' => true,
            'every_note' => 'その日の作業を開始する前に点検者を指名して点検する。強風・大雨・大雪などの悪天候、中震以上の地震、組立て・一部解体・変更の後は、決まった事項を点検する。周期では数えません（この台帳は記録だけ）', 'range' => null,
            'who' => '事業者が指名した点検者', 'report' => '', 'report_each' => false, 'keep' => 0, 'keep_note' => '悪天候・地震・組立て等の後の点検の結果と点検者の氏名、補修の内容を記録し、足場を使う仕事が終わるまで保存（安衛則 第567条第3項）'),

        /* ----- その他 ----- */
        'sonota' => array('name' => 'その他の点検（会社で決めたもの）', 'cat' => array_keys(kh_categories()), 'law' => '', 'basis' => '（会社の決まり・契約・メーカーの推奨など）', 'every' => null,
            'every_note' => '会社で決めた周期を入れてください', 'range' => null, 'who' => '', 'report' => '', 'report_each' => false, 'keep' => 0, 'keep_note' => ''),
    );
}
/** 防火対象物の区分（消防則 第31条の6第3項）。報告の周期（月）。 */
function kh_fire_classes(): array
{
    return array(
        '' => array('label' => '（選ぶ）', 'months' => 0),
        'tokutei' => array('label' => '特定防火対象物（令別表第一(1)〜(4)項・(5)項イ・(6)項・(9)項イ・(16)項イ・(16の2)項・(16の3)項）', 'months' => 12),
        'sonota' => array('label' => 'その他の防火対象物（令別表第一(5)項ロ・(7)項・(8)項・(9)項ロ・(10)〜(15)項・(16)項ロ・(17)項・(18)項）', 'months' => 36),
    );
}
/** 浄化槽の保守点検の期間（浄化槽法施行規則 第6条第2項の表。週は日で持つ）。画面の選ぶ欄の手がかり。 */
function kh_jouka_periods(): array
{
    return array(
        '分離接触ばっ気方式・嫌気ろ床接触ばっ気方式・脱窒ろ床接触ばっ気方式（処理対象人員20人以下）' => array(4, 'm'),
        '分離接触ばっ気方式・嫌気ろ床接触ばっ気方式・脱窒ろ床接触ばっ気方式（21人以上50人以下）' => array(3, 'm'),
        '活性汚泥方式' => array(7, 'd'),
        '回転板接触方式・接触ばっ気方式・散水ろ床方式（砂ろ過装置・活性炭吸着装置・凝集槽を有する）' => array(7, 'd'),
        '回転板接触方式・接触ばっ気方式・散水ろ床方式（スクリーンと流量調整タンク・流量調整槽を有する）' => array(14, 'd'),
        '回転板接触方式・接触ばっ気方式・散水ろ床方式（そのほか）' => array(3, 'm'),
    );
}

/* ---------- 選ぶ欄 ---------- */
function kh_results(): array { return array('' => '（未記入）', 'nashi' => '指摘なし', 'ari' => '指摘あり（要是正）', 'keibi' => '指摘あり（軽微・経過観察）', 'shiyou_teishi' => '使用を止めた'); }
function kh_units(): array { return array('m' => 'か月', 'd' => '日'); }
function kh_every_label(?array $e): string { if (!$e) return ''; if ($e[1] === 'd') return $e[0] % 7 === 0 ? ($e[0] / 7) . '週' : $e[0] . '日'; return $e[0] % 12 === 0 ? ($e[0] / 12) . '年' : $e[0] . 'か月'; }
