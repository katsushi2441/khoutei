<?php
/**
 * デモの見本（訪問者ごとの置き場を作るときに1回だけ入れる）。
 * 会社・建物・業者・点検した人の名前はすべて架空。点検の結果も見本で、実在の点検の記録ではない。
 * 日付は見本を開いた日から数える（期限が近い・過ぎたものが、いつ開いても出るように）。
 * 会社の定めの周期（特定行政庁の報告の時期・保安規程・消防の点検の期間）は、見本の会社が入れた値の例で、法令の値ではない。
 */
function kh_demo_seed_run(PDO $db): void
{
    $M = fn(int $months, int $days = 0) => date('Y-m-d', strtotime(kh_add_months(kh_today(), $months) . ' ' . ($days >= 0 ? '+' : '') . $days . ' days'));
    kh_set('soon_days', '30');
    $vendor = fn(string $name, string $person, string $field) => kh_insert('vendors', array('name' => $name, 'person' => $person, 'tel' => '000-0000-0000（見本）', 'email' => '', 'field' => $field, 'note' => '見本の業者（架空）'));
    $v1 = $vendor('見本建築事務所（架空）', '見本 建一', '特定建築物の定期調査・建築設備・防火設備');
    $v2 = $vendor('くらげ昇降機サービス（架空）', '見本 昇', '昇降機');
    $v3 = $vendor('見本電気管理事務所（架空）', '見本 電太', '自家用電気工作物（保安管理業務の委託先）');
    $v4 = $vendor('見本防災設備（架空）', '見本 消子', '消防用設備等');
    $v5 = $vendor('見本ビルメンテナンス（架空）', '見本 衛', '受水槽・空気環境・清掃・防除');
    $v6 = $vendor('見本機械整備（架空）', '見本 機助', 'フォークリフト（特定自主検査）・クレーン');
    $v7 = $vendor('見本浄化槽管理（架空）', '見本 浄', '浄化槽の保守点検・清掃');
    $v8 = $vendor('見本環境設備（架空）', '見本 排', '局所排気装置');

    $sa = kh_insert('sites', array('name' => 'くらげビル（見本）', 'address' => '架空市中央1丁目（見本）', 'use_kind' => '事務所・店舗', 'floors' => '地上8階・地下1階', 'area' => '5200', 'fire_class' => 'tokutei', 'bil_tokutei' => 1, 'manager' => '総務部 見本 管理（架空）', 'tel' => '000-0000-0000', 'note' => '1階は店舗、2〜8階は事務所（見本）'));
    $sb = kh_insert('sites', array('name' => 'くらげ工業 第二工場（見本）', 'address' => '架空市港町5丁目（見本）', 'use_kind' => '工場', 'floors' => '地上2階', 'area' => '3100', 'fire_class' => 'sonota', 'bil_tokutei' => 0, 'manager' => '工場長 見本 工（架空）', 'tel' => '000-0000-0000', 'note' => '塗装・組立の工場（見本）'));

    $eq = fn(int $site, string $cat, string $name, array $v) => kh_insert('equips', $v + array('site_id' => $site, 'category' => $cat, 'name' => $name, 'location' => '', 'model' => '', 'maker' => '', 'mgmt_no' => '', 'serial' => '', 'installed_on' => '', 'capacity' => '', 'vendor_id' => null, 'status' => '', 'note' => ''));
    $pl = fn(int $e, string $kind, array $v = array()) => kh_insert('plans', $v + array('equip_id' => $e, 'kind' => $kind, 'label' => '', 'every_n' => '', 'every_u' => 'm', 'start_on' => '', 'vendor_id' => null, 'basis_note' => '', 'stopped' => 0, 'note' => ''));
    $rec = function (int $plan, string $on, array $v = array()): int {
        return kh_insert('records', $v + array('plan_id' => $plan, 'done_on' => $on, 'vendor_name' => '', 'inspector' => '', 'result' => 'nashi', 'next_on' => '', 'sticker_ym' => '', 'findings' => '', 'action' => '', 'action_on' => '', 'reported_on' => '', 'report_to' => '', 'note' => '見本の記録'));
    };
    $vn = fn(int $id) => (string)kh_get('vendors', $id)['name'];

    /* ----- くらげビル ----- */
    $a1 = $eq($sa, 'tatemono', '建物本体（敷地・構造）', array('location' => '全体', 'installed_on' => '2004-03-31', 'vendor_id' => $v1, 'note' => '鉄骨鉄筋コンクリート造（見本）'));
    $p = $pl($a1, 'tatemono_chosa', array('every_n' => '36', 'basis_note' => '架空市の定期報告の時期（3年ごと）を入れた例（見本）'));
    $rec($p, $M(-30), array('vendor_name' => $vn($v1), 'inspector' => '見本 建一（一級建築士・架空）', 'result' => 'keibi', 'findings' => '外壁タイルの一部に浮き（見本）', 'action' => '経過観察。次回の大規模修繕で張り替え（見本）', 'action_on' => $M(-29), 'reported_on' => $M(-29), 'report_to' => '架空市 建築指導課（見本）'));

    $a2 = $eq($sa, 'shoukouki', '乗用エレベーター1号機', array('location' => '中央', 'model' => 'P-11-CO-60（見本）', 'maker' => '見本エレベーター（架空）', 'mgmt_no' => 'EV-01', 'installed_on' => '2004-03-31', 'capacity' => '積載量 750kg・定員11名（見本）', 'vendor_id' => $v2));
    $p = $pl($a2, 'shoukouki', array('every_n' => '12', 'basis_note' => '架空市の定めを入れた例（見本）'));
    $rec($p, $M(-13), array('vendor_name' => $vn($v2), 'inspector' => '見本 昇（昇降機等検査員・架空）', 'reported_on' => $M(-13, 10), 'report_to' => '架空市 建築指導課（見本）'));
    $rec($p, $M(-1), array('vendor_name' => $vn($v2), 'inspector' => '見本 昇（昇降機等検査員・架空）', 'result' => 'ari', 'findings' => '主索（ワイヤロープ）の摩耗が進んでいる。取替えを要する（見本）', 'action' => '取替えの見積を依頼中（見本）'));

    $a3 = $eq($sa, 'bouka', '防火シャッター（1階 店舗部分）', array('location' => '1階', 'mgmt_no' => 'FS-01〜04', 'capacity' => '4か所（見本）', 'vendor_id' => $v1));
    $p = $pl($a3, 'bouka', array('every_n' => '12', 'basis_note' => '架空市の定めを入れた例（見本）'));
    $rec($p, $M(-12, 15), array('vendor_name' => $vn($v1), 'inspector' => '見本 建一（防火設備検査員・架空）', 'reported_on' => $M(-12, 25), 'report_to' => '架空市 建築指導課（見本）'));

    $a4 = $eq($sa, 'kenchiku_setsubi', '建築設備（換気・排煙・非常用の照明・給排水）', array('location' => '全体', 'vendor_id' => $v1));
    $p = $pl($a4, 'kenchiku_setsubi', array('every_n' => '12', 'basis_note' => '架空市の定めを入れた例（見本）'));
    $rec($p, $M(-6), array('vendor_name' => $vn($v1), 'inspector' => '見本 建一（建築設備検査員・架空）', 'reported_on' => $M(-6, 12), 'report_to' => '架空市 建築指導課（見本）'));

    $a5 = $eq($sa, 'jusui', '受水槽', array('location' => '地下1階 機械室', 'model' => 'FRP パネル水槽（見本）', 'mgmt_no' => 'WT-01', 'capacity' => '有効容量 18立方メートル（見本）', 'vendor_id' => $v5));
    $p = $pl($a5, 'jusui_souji'); $rec($p, $M(-13), array('vendor_name' => $vn($v5), 'inspector' => '見本 衛（貯水槽清掃作業監督者・架空）'));
    $p = $pl($a5, 'jusui_kensa'); $rec($p, $M(-10), array('vendor_name' => '見本水質検査センター（架空）', 'inspector' => '見本 検（架空）'));
    $p = $pl($a5, 'bil_chosui'); $rec($p, $M(-13), array('vendor_name' => $vn($v5), 'inspector' => '見本 衛（架空）'));
    $p = $pl($a5, 'bil_suishitsu'); $rec($p, $M(-5), array('vendor_name' => '見本水質検査センター（架空）'));

    $a6 = $eq($sa, 'eisei', '空気調和設備・排水設備・清掃・防除（建築物衛生法）', array('location' => '全体', 'vendor_id' => $v5, 'note' => '建築物環境衛生管理技術者：見本 衛生（架空）'));
    $p = $pl($a6, 'bil_kuuki'); $rec($p, $M(-4), array('vendor_name' => $vn($v5))); $rec($p, $M(-2), array('vendor_name' => $vn($v5), 'result' => 'keibi', 'findings' => '5階の一部で二酸化炭素の含有率が高め（見本）', 'action' => '外気の取入れ量を調整した（見本）', 'action_on' => $M(-2, 5)));
    $p = $pl($a6, 'bil_reikyaku'); $rec($p, $M(0, -20), array('vendor_name' => $vn($v5)));
    $p = $pl($a6, 'bil_reikyaku_seisou'); $rec($p, $M(-7), array('vendor_name' => $vn($v5)));
    $p = $pl($a6, 'bil_haisui'); $rec($p, $M(-4), array('vendor_name' => $vn($v5)));
    $p = $pl($a6, 'bil_souji'); $rec($p, $M(-5, -10), array('vendor_name' => $vn($v5)));
    $p = $pl($a6, 'bil_nezumi'); $rec($p, $M(-3), array('vendor_name' => $vn($v5)));

    $a7 = $eq($sa, 'denki', '受変電設備（キュービクル）', array('location' => '屋上', 'model' => '高圧受電 6.6kV・300kVA（見本）', 'mgmt_no' => 'CB-01', 'installed_on' => '2004-03-31', 'vendor_id' => $v3));
    $p = $pl($a7, 'denki_tenken', array('label' => '月次点検', 'every_n' => '1', 'basis_note' => '保安規程 第○条（見本）'));
    $rec($p, $M(-1, -12), array('vendor_name' => $vn($v3), 'inspector' => '見本 電太（電気管理技術者・架空）')); $rec($p, $M(0, -12), array('vendor_name' => $vn($v3), 'inspector' => '見本 電太（電気管理技術者・架空）'));
    $p = $pl($a7, 'denki_tenken', array('label' => '年次点検', 'every_n' => '12', 'basis_note' => '保安規程 第○条（見本）'));
    $rec($p, $M(-8), array('vendor_name' => $vn($v3), 'inspector' => '見本 電太（電気管理技術者・架空）', 'result' => 'keibi', 'findings' => '変圧器の絶縁油の劣化の兆し（見本）', 'action' => '次回の年次点検で油の分析をする（見本）', 'action_on' => $M(-8, 3)));

    $a8 = $eq($sa, 'shoubou', '消防用設備等（自動火災報知設備・屋内消火栓・誘導灯・消火器）', array('location' => '全体', 'vendor_id' => $v4));
    $kiki = $pl($a8, 'shoubou', array('label' => '機器点検', 'every_n' => '6', 'basis_note' => '消防庁長官が定める期間を会社が入れた例（見本）'));
    $sougou = $pl($a8, 'shoubou', array('label' => '総合点検', 'every_n' => '12', 'basis_note' => '消防庁長官が定める期間を会社が入れた例（見本）'));
    $rec($sougou, $M(-23), array('vendor_name' => $vn($v4), 'inspector' => '見本 消子（消防設備士・架空）', 'reported_on' => $M(-22), 'report_to' => '架空消防署（見本）'));
    $rec($kiki, $M(-17), array('vendor_name' => $vn($v4), 'inspector' => '見本 消子（消防設備士・架空）'));
    $rec($sougou, $M(-11), array('vendor_name' => $vn($v4), 'inspector' => '見本 消子（消防設備士・架空）', 'result' => 'ari', 'findings' => '3階の感知器1個が作動しない（見本）', 'action' => '感知器を取り替えた（見本）', 'action_on' => $M(-11, 14)));
    $rec($kiki, $M(-5), array('vendor_name' => $vn($v4), 'inspector' => '見本 消子（消防設備士・架空）'));

    /* ----- 第二工場 ----- */
    $b1 = $eq($sb, 'denki', '受変電設備（キュービクル）', array('location' => '敷地北側', 'model' => '高圧受電 6.6kV・200kVA（見本）', 'mgmt_no' => 'F2-CB-01', 'vendor_id' => $v3));
    $p = $pl($b1, 'denki_tenken', array('label' => '月次点検', 'every_n' => '1', 'basis_note' => '保安規程 第○条（見本）')); $rec($p, $M(0, -5), array('vendor_name' => $vn($v3)));
    $p = $pl($b1, 'denki_tenken', array('label' => '年次点検', 'every_n' => '12', 'basis_note' => '保安規程 第○条（見本）')); $rec($p, $M(-10), array('vendor_name' => $vn($v3)));

    $b2 = $eq($sb, 'shoubou', '消防用設備等（自動火災報知設備・消火器）', array('location' => '全体', 'vendor_id' => $v4));
    $p = $pl($b2, 'shoubou', array('label' => '機器点検', 'every_n' => '6', 'basis_note' => '消防庁長官が定める期間を会社が入れた例（見本）')); $rec($p, $M(-6, -7), array('vendor_name' => $vn($v4), 'reported_on' => $M(-6, 5), 'report_to' => '架空消防署（見本）'));
    $p = $pl($b2, 'shoubou', array('label' => '総合点検', 'every_n' => '12', 'basis_note' => '消防庁長官が定める期間を会社が入れた例（見本）')); $rec($p, $M(-6, -7), array('vendor_name' => $vn($v4), 'reported_on' => $M(-6, 5), 'report_to' => '架空消防署（見本）'));

    $f1 = $eq($sb, 'fork', 'フォークリフト1号機', array('location' => '出荷場', 'model' => 'FB15（見本）', 'maker' => '見本産業車両（架空）', 'mgmt_no' => 'FL-01', 'serial' => 'X123456（見本）', 'installed_on' => '2019-06-01', 'capacity' => '最大荷重 1.5t・バッテリー式（見本）', 'vendor_id' => $v6));
    $p = $pl($f1, 'fork_nen'); $rec($p, $M(-9), array('vendor_name' => $vn($v6), 'inspector' => '見本機械整備（登録検査業者・架空）', 'sticker_ym' => date('Y年n月', strtotime($M(-9)))));
    $p = $pl($f1, 'fork_tsuki'); $rec($p, $M(-1, -20), array('inspector' => '工場 見本 運（架空）')); $rec($p, $M(0, -20), array('inspector' => '工場 見本 運（架空）'));
    $f2 = $eq($sb, 'fork', 'フォークリフト2号機', array('location' => '資材置場', 'model' => 'FD25（見本）', 'maker' => '見本産業車両（架空）', 'mgmt_no' => 'FL-02', 'installed_on' => '2016-04-01', 'capacity' => '最大荷重 2.5t・ディーゼル（見本）', 'vendor_id' => $v6));
    $p = $pl($f2, 'fork_nen'); $rec($p, $M(-13), array('vendor_name' => $vn($v6), 'inspector' => '見本機械整備（登録検査業者・架空）', 'sticker_ym' => date('Y年n月', strtotime($M(-13))), 'result' => 'keibi', 'findings' => 'タイヤの摩耗（見本）', 'action' => 'タイヤを交換した（見本）', 'action_on' => $M(-12)));
    $p = $pl($f2, 'fork_tsuki'); $rec($p, $M(-1, -5), array('inspector' => '工場 見本 運（架空）'));

    $k1 = $eq($sb, 'kyokuhai', '局所排気装置（塗装ブース）', array('location' => '塗装場', 'model' => '側方吸引型フード（見本）', 'mgmt_no' => 'LEV-01', 'vendor_id' => $v8, 'note' => 'トルエン・キシレンを含む塗料を使う（見本）'));
    $p = $pl($k1, 'kyokuhai_yuki'); $rec($p, $M(-10), array('vendor_name' => $vn($v8), 'inspector' => '見本 排（架空）'));

    $j1 = $eq($sb, 'jouka', '浄化槽（合併処理・50人槽）', array('location' => '敷地南側', 'model' => '分離接触ばっ気方式（見本）', 'mgmt_no' => 'ST-01', 'capacity' => '処理対象人員 50人（見本）', 'vendor_id' => $v7));
    $p = $pl($j1, 'jouka_hoshu', array('every_n' => '3', 'basis_note' => '浄化槽法施行規則 第6条第2項の表（分離接触ばっ気方式・21人以上50人以下）')); $rec($p, $M(-5, -20), array('vendor_name' => $vn($v7), 'inspector' => '見本 浄（浄化槽管理士・架空）')); $rec($p, $M(-2, -20), array('vendor_name' => $vn($v7), 'inspector' => '見本 浄（浄化槽管理士・架空）'));
    $p = $pl($j1, 'jouka_seisou'); $rec($p, $M(-9), array('vendor_name' => $vn($v7)));
    $p = $pl($j1, 'jouka_kensa'); $rec($p, $M(-7), array('vendor_name' => '見本浄化槽検査センター（指定検査機関・架空）'));

    $c1 = $eq($sb, 'crane', '天井クレーン（2.8t）', array('location' => '組立場', 'model' => 'ホイスト式（見本）', 'mgmt_no' => 'CR-01', 'serial' => '検査証 第○号（見本）', 'capacity' => 'つり上げ荷重 2.8t（見本）', 'vendor_id' => $v6));
    $p = $pl($c1, 'crane_nen'); $rec($p, $M(-8), array('vendor_name' => $vn($v6)));
    $p = $pl($c1, 'crane_tsuki'); $rec($p, $M(0, -15), array('inspector' => '工場 見本 運（架空）'));
    $p = $pl($c1, 'crane_kensashou'); $rec($p, $M(-20), array('vendor_name' => '見本性能検査協会（登録性能検査機関・架空）', 'next_on' => $M(4), 'note' => '性能検査に合格。検査証の有効期間の満了日を次の予定日に入れた（見本）'));
}
