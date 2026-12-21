#!/usr/bin/env python3
"""一次情報との突き合わせ：khoutei_seido.php の周期・範囲・報告・記録の保存を、e-Gov 法令API v2 の条文と版で確かめる。
  /usr/bin/python3 tests/verify_egov.py          （e-Gov から取り直して outputs/egov/ に置く）
  /usr/bin/python3 tests/verify_egov.py --cache  （手元に取ってあるものを使う）
版（law_revision_id）が khoutei_seido.php と違えば NG にする（新しい版が出たら条文を読み直して、seido と data/NOTICE.md を直す）。
"""
import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))
from egov_fetch import LAWS, fetch  # noqa: E402
from egov_text import article, load, txt  # noqa: E402

EG = ROOT / "outputs" / "egov"
if "--cache" not in sys.argv:
    for i in LAWS:
        fetch(i)

php = subprocess.run(["php", "-r", "require '" + str(ROOT / "public" / "khoutei_seido.php") + "'; echo json_encode(array('laws' => kh_laws(), 'k' => kh_kinds(), 'fc' => kh_fire_classes(), 'jp' => kh_jouka_periods()), JSON_UNESCAPED_UNICODE);"],
                     capture_output=True, text=True, check=True)
S = json.loads(php.stdout)
K, FC = S["k"], S["fc"]
bad, n = [], [0]


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        bad.append(what)


def flat(s):
    return re.sub(r"\s+", "", s)


ROOTS = {}


def law(key):
    lid = S["laws"][key]["id"]
    if key not in ROOTS:
        d, r = load(EG / f"{lid}.json")
        ROOTS[key] = (d["revision_info"]["law_revision_id"], r)
    return ROOTS[key][1]


def art(key, num):
    a = article(law(key), num)
    return flat(txt(a)) if a is not None else ""


def para(key, num, p):
    a = article(law(key), num)
    if a is None:
        return ""
    for x in a.iter("Paragraph"):
        if x.get("Num") == str(p):
            return flat(txt(x))
    return ""


def has(key, num, *words, p=None):
    t = para(key, num, p) if p else art(key, num)
    return all(w in t for w in words)


def every(key):
    return K[key]["every"]


print("■ 版（khoutei_seido.php の kh_laws と e-Gov の現行の版）")
for k, l in S["laws"].items():
    law(k)
    check(f"{l['name']}：{ROOTS[k][0]}", ROOTS[k][0] == l["ver"])
used = {k["law"] for k in K.values() if k["law"]}
check("点検の種類が使う法令はすべて kh_laws にある", used <= set(S["laws"]))

print("■ 建築基準法 第12条（定期調査・検査）")
check("法第12条第1項：特定建築物の敷地・構造・建築設備を定期に一級建築士・二級建築士・建築物調査員に調査させ、特定行政庁に報告", has("kijun", "12", "定期に", "一級建築士若しくは二級建築士又は建築物調査員資格者証", "特定行政庁に報告しなければならない", p=1) and K["tatemono_chosa"]["report_each"])
check("法第12条第3項：特定建築設備等（昇降機・特定建築物の昇降機以外の建築設備等）を定期に建築設備等検査員などに検査させ、特定行政庁に報告", has("kijun", "12", "昇降機及び特定建築物の昇降機以外の建築設備等", "建築設備等検査員資格者証", "特定行政庁に報告しなければならない", p=3) and all(K[x]["report_each"] for x in ("shoukouki", "kenchiku_setsubi", "bouka")))
check("建基則第5条第1項：おおむね六月から三年までの間隔をおいて特定行政庁が定める時期（tatemono_chosa range 6〜36・周期は会社が入れる）", has("kijunki", "5", "おおむね六月から三年までの間隔をおいて特定行政庁が定める時期", p=1) and K["tatemono_chosa"]["range"] == [6, 36] and every("tatemono_chosa") is None)
check("建基則第5条第3項：別記第三十六号の二様式・第三十六号の三様式", has("kijunki", "5", "別記第三十六号の二様式", "別記第三十六号の三様式", p=3) and "第36号の2" in K["tatemono_chosa"]["report"])
t = para("kijunki", "6", 1)
check("建基則第6条第1項：建築設備又は防火設備、おおむね六月から一年まで（大臣が定める項目は一年から三年まで）・特定行政庁が定める時期（range 6〜36）",
      all(w in t for w in ("建築設備又は防火設備", "おおむね六月から一年まで", "一年から三年まで", "特定行政庁が定める時期")) and all(K[x]["range"] == [6, 36] and every(x) is None for x in ("shoukouki", "kenchiku_setsubi", "bouka")))
check("建基則第6条第3項：昇降機 第三十六号の四・五、建築設備 第三十六号の六・七、防火設備 第三十六号の八・九", has("kijunki", "6", "別記第三十六号の四様式", "別記第三十六号の六様式", "別記第三十六号の八様式", "別記第三十六号の九様式", p=3))
check("建基令第16条第3項：第百二十九条の三第一項各号の昇降機・防火設備", has("kijunrei", "16", "第百二十九条の三第一項各号に掲げる昇降機", "防火設備", p=3))

print("■ 電気事業法（自家用電気工作物）")
check("法第42条第1項：保安規程を定め、使用の開始前に届け出る", has("denki", "42", "保安規程を定め", "使用", "開始前に、主務大臣に届け出なければならない", p=1))
check("法第43条第1項：主任技術者を選任", has("denki", "43", "主任技術者を選任しなければならない", p=1))
check("電事則第50条第3項第3号：巡視、点検及び検査に関すること（周期は保安規程・会社が入れる）", has("denkiki", "50", "保安のための巡視、点検及び検査に関すること", p=3) and every("denki_tenken") is None)
check("電事則第50条第3項第7号：保安についての記録に関すること", has("denkiki", "50", "保安についての記録に関すること", p=3))
check("電事則第52条第2項：保安管理業務を委託する契約（外部委託）・承認", has("denkiki", "52", "保安管理業務", "委託契約", "承認", p=2))
check("電事則第53条第2項第5号：点検を、別に告示する頻度で行う（告示は未確認と書く）", has("denkiki", "53", "点検を、別に告示する頻度で行うこと", p=2) and "未確認" in K["denki_tenken"]["every_note"])

print("■ 水道法（簡易専用水道）")
check("法第3条第7項：水道事業の用に供する水道から供給を受ける水のみを水源・政令で定める基準以下を除く", has("suido", "3", "水道事業の用に供する水道から供給を受ける水のみを水源とするもの", "政令で定める基準以下のものを除く", p=7))
check("水道令第2条：水槽の有効容量の合計が十立方メートル（10立方メートルを超えるもの、と書く）", has("suidorei", "2", "水槽の有効容量の合計が十立方メートル") and "10立方メートルを超える" in K["jusui_souji"]["every_note"])
check("法第34条の2第1項・第2項：基準に従い管理・定期に検査を受ける", has("suido", "34_2", "国土交通省令で定める基準に従い", p=1) and has("suido", "34_2", "定期に", "登録を受けた者の検査を受けなければならない", p=2))
check("水道則第55条第1号：水槽の掃除を毎年一回以上定期に（jusui_souji 12か月・yearly）", has("suidoki", "55", "水槽の掃除を毎年一回以上定期に行うこと") and every("jusui_souji") == [12, "m"] and K["jusui_souji"].get("yearly"))
check("水道則第56条第1項：検査は毎年一回以上定期に（jusui_kensa 12か月・yearly）", has("suidoki", "56", "毎年一回以上定期に行う", p=1) and every("jusui_kensa") == [12, "m"] and K["jusui_kensa"].get("yearly"))

print("■ 建築物衛生法")
check("令第1条：店舗又は事務所など・延べ面積三千平方メートル以上（特定建築物）", has("bilrei", "1", "三千平方メートル以上", "店舗又は事務所"))
check("法第4条第1項：建築物環境衛生管理基準に従って維持管理", has("bil", "4", "建築物環境衛生管理基準", p=1))
check("規則第3条の2第3号：二月以内ごとに一回、定期に測定（bil_kuuki 2か月）", has("bilki", "3_2", "二月以内ごとに一回、定期に、測定すること") and every("bil_kuuki") == [2, "m"])
t = art("bilki", "3_18")
check("規則第3条の18：冷却塔・加湿装置・排水受けの点検 一月以内ごとに一回（bil_reikyaku 1か月）", t.count("一月以内ごとに一回") >= 3 and every("bil_reikyaku") == [1, "m"])
check("規則第3条の18第5号：冷却塔・冷却水の水管・加湿装置の清掃 一年以内ごとに一回（bil_reikyaku_seisou 12か月）", "冷却塔、冷却水の水管及び加湿装置の清掃を、それぞれ一年以内ごとに一回" in t and every("bil_reikyaku_seisou") == [12, "m"])
t = para("bilki", "4", 1)
check("規則第4条第1項第3号イ：水質検査 六月以内ごとに一回（bil_suishitsu 6か月）", "六月以内ごとに一回、定期に、行うこと" in t and every("bil_suishitsu") == [6, "m"])
check("規則第4条第1項第7号：遊離残留塩素の検査及び貯水槽の清掃を、それぞれ七日以内、一年以内ごとに一回（bil_chosui 12か月）", "遊離残留塩素の検査及び貯水槽の清掃を、それぞれ七日以内、一年以内ごとに一回" in t and every("bil_chosui") == [12, "m"])
check("規則第4条の3第1項：排水に関する設備の掃除 六月以内ごとに一回（bil_haisui 6か月）", has("bilki", "4_3", "排水に関する設備の掃除を、六月以内ごとに一回", p=1) and every("bil_haisui") == [6, "m"])
check("規則第4条の5第1項：大掃除を、六月以内ごとに一回（bil_souji 6か月）", has("bilki", "4_5", "大掃除を、六月以内ごとに一回、定期に、統一的に", p=1) and every("bil_souji") == [6, "m"])
check("規則第4条の5第2項第1号：ねずみ等の調査 六月以内ごとに一回（bil_nezumi 6か月）", has("bilki", "4_5", "ねずみ等による被害の状況について、六月以内ごとに一回、定期に、統一的に調査", p=2) and every("bil_nezumi") == [6, "m"])
check("規則第20条：帳簿書類を五年間保存（建築物衛生法の種類は keep=5）", has("bilki", "20", "五年間保存しなければならない", p=2) and all(K[x]["keep"] == 5 for x in K if x.startswith("bil_")))

print("■ 消防法")
check("法第17条の3の3：定期に、消防設備士・資格を有する者に点検させ（その他は自ら点検）、消防長又は消防署長に報告", has("shoubou", "17_3_3", "定期に", "消防設備士免状の交付を受けている者", "自ら点検し", "消防長又は消防署長に報告しなければならない"))
check("消防則第31条の6第1項：一年以内で消防庁長官が定める期間ごと（周期は会社が入れる・range 1〜12）", has("shoubouki", "31_6", "一年以内で消防庁長官が定める期間ごとに行う", p=1) and every("shoubou") is None and K["shoubou"]["range"] == [1, 12])
t = para("shoubouki", "31_6", 3)
check("消防則第31条の6第3項第1号：(1)〜(4)項・(5)項イ・(6)項・(9)項イ・(16)項イ・(16の2)項・(16の3)項 一年に一回（tokutei 12か月）", "（一）項から（四）項まで、（五）項イ、（六）項、（九）項イ、（十六）項イ、（十六の二）項及び（十六の三）項に掲げる防火対象物一年に一回" in t and FC["tokutei"]["months"] == 12)
check("消防則第31条の6第3項第2号：(5)項ロ・(7)項・(8)項・(9)項ロ・(10)〜(15)項・(16)項ロ・(17)項・(18)項 三年に一回（sonota 36か月）", "（五）項ロ、（七）項、（八）項、（九）項ロ、（十）項から（十五）項まで、（十六）項ロ、（十七）項及び（十八）項までに掲げる防火対象物三年に一回" in t and FC["sonota"]["months"] == 36)
check("消防則第31条の6第3項：維持台帳に記録", "維持台帳" in t and "維持台帳" in K["shoubou"]["keep_note"])
check("消防則第31条の6第5項：点検の方法と報告書の様式は消防庁長官が定める（この台帳は作らない）", has("shoubouki", "31_6", "点検の結果についての報告書の様式は、消防庁長官が定める", p=5))
check("消防令第36条第2項第1号：(1)〜(4)項・(5)項イ・(6)項・(9)項イ・(16)項イ等で延べ面積千平方メートル以上は消防設備士等", has("shoubourei", "36", "延べ面積が千平方メートル以上のもの", p=2) and "1,000平方メートル以上" in K["shoubou"]["who"])

print("■ 浄化槽法")
check("法第7条第1項：設置後等の水質検査（指定検査機関）", has("jouka", "7", "環境省令で定める期間内", "指定検査機関", p=1))
check("浄化槽法施行規則第4条第1項：使用開始後三月を経過した日から五月間（jouka_7jou once 3・5）", has("joukaki", "4", "使用開始後三月を経過した日から五月間", p=1) and K["jouka_7jou"]["once"] == [3, 5])
check("法第10条第1項：毎年一回（環境省令で定める場合は環境省令で定める回数）、保守点検及び清掃（jouka_seisou 12か月・yearly）", has("jouka", "10", "毎年一回（環境省令で定める場合にあつては、環境省令で定める回数）", "浄化槽の保守点検及び浄化槽の清掃", p=1) and every("jouka_seisou") == [12, "m"] and K["jouka_seisou"].get("yearly"))
check("法第11条第1項：毎年一回、指定検査機関の行う水質に関する検査（jouka_kensa 12か月）", has("jouka", "11", "毎年一回", "指定検査機関の行う水質に関する検査", p=1) and every("jouka_kensa") == [12, "m"])
check("浄化槽法施行規則第5条第1項：最初の保守点検は使用開始の直前", has("joukaki", "5", "最初の保守点検を、浄化槽の使用開始の直前に行う", p=1))
check("浄化槽法施行規則第5条第8項：保守点検・清掃の記録を三年間保存（keep=3）", has("joukaki", "5", "三年間保存しなければならない", p=8) and K["jouka_hoshu"]["keep"] == 3 and K["jouka_seisou"]["keep"] == 3)
t = para("joukaki", "6", 2)
jp = S["jp"]
want = {"二〇人以下の浄化槽四月": [4, "m"], "二一人以上五〇人以下の浄化槽三月": [3, "m"], "活性汚泥方式一週": [7, "d"], "凝集槽を有する浄化槽一週": [7, "d"], "流量調整槽を有する浄化槽（一に掲げるものを除く。）二週": [14, "d"], "一及び二に掲げる浄化槽以外の浄化槽三月": [3, "m"]}
check("浄化槽法施行規則第6条第2項の表：4月・3月・1週・1週・2週・3月（kh_jouka_periods と同じ順）", all(w in t for w in want) and list(jp.values()) == list(want.values()) and every("jouka_hoshu") is None)
check("浄化槽法施行規則第7条：全ばっ気方式は、おおむね六月ごとに一回以上", has("joukaki", "7", "全ばつ気方式の浄化槽にあつては、おおむね六月ごとに一回以上"))

print("■ 労働安全衛生規則（フォークリフト・車両系建設機械・足場）")
check("第151条の21：フォークリフト 一年を超えない期間ごとに一回（fork_nen 12か月）", has("anei", "151_21", "一年を超えない期間ごとに一回、定期に", p=1) and every("fork_nen") == [12, "m"])
check("第151条の22：一月を超えない期間ごとに一回（fork_tsuki 1か月）", has("anei", "151_22", "一月を超えない期間ごとに一回、定期に", p=1) and every("fork_tsuki") == [1, "m"])
check("第151条の23：記録を三年間保存（keep=3）", has("anei", "151_23", "三年間保存しなければならない") and K["fork_nen"]["keep"] == 3 and K["fork_tsuki"]["keep"] == 3)
check("第151条の24：特定自主検査は第151条の21の自主検査・検査標章（sticker）", has("anei", "151_24", "第百五十一条の二十一に規定する自主検査とする", p=1) and has("anei", "151_24", "検査標章をはり付けなければならない", p=5) and K["fork_nen"].get("sticker"))
check("第167条：車両系建設機械 一年以内ごとに一回（kensetsu_nen 12か月）", has("anei", "167", "一年以内ごとに一回、定期に", p=1) and every("kensetsu_nen") == [12, "m"])
check("第168条：一月以内ごとに一回（kensetsu_tsuki 1か月）", has("anei", "168", "一月以内ごとに一回、定期に", p=1) and every("kensetsu_tsuki") == [1, "m"])
check("第169条：記録を三年間保存", has("anei", "169", "三年間保存しなければならない") and K["kensetsu_nen"]["keep"] == 3)
check("第169条の2：特定自主検査は第167条の自主検査・検査標章", has("anei", "169_2", "第百六十七条に規定する自主検査とする", p=1) and has("anei", "169_2", "検査標章をはり付けなければならない", p=8) and K["kensetsu_nen"].get("sticker"))
check("第567条第1項：その日の作業を開始する前に点検（ashiba は周期で数えない）", has("anei", "567", "その日の作業を開始する前に", p=1) and K["ashiba"].get("nocycle") and every("ashiba") is None)
check("第567条第2項：悪天候・中震以上の地震・組立て・一部解体・変更の後", has("anei", "567", "強風、大雨、大雪等の悪天候若しくは中震以上の地震又は足場の組立て、一部解体若しくは変更の後", p=2))
check("第567条第3項：足場を使用する作業を行う仕事が終了するまでの間、保存", has("anei", "567", "足場を使用する作業を行う仕事が終了するまでの間、これを保存しなければならない", p=3))
check("第568条：つり足場の点検（その日の作業を開始する前）", has("anei", "568", "つり足場における作業を行うときは", "その日の作業を開始する前に"))

print("■ クレーン等安全規則")
check("第2条第4号：主として一般公衆の用に供されるエレベーターは適用しない（建物のエレベーターは建築基準法 第12条で扱う）", has("crane", "2", "主として一般公衆の用に供されるエレベーター"))
check("第34条：クレーン 設置した後、一年以内ごとに一回（crane_nen 12か月）", has("crane", "34", "設置した後、一年以内ごとに一回、定期に", p=1) and every("crane_nen") == [12, "m"])
check("第35条：一月以内ごとに一回（crane_tsuki 1か月）", has("crane", "35", "一月以内ごとに一回、定期に", p=1) and every("crane_tsuki") == [1, "m"])
check("第38条：自主検査と点検（第36条を除く）の結果を三年間保存", has("crane", "38", "第三十六条の点検を除く", "三年間保存しなければならない") and K["crane_nen"]["keep"] == 3)
check("第10条：クレーン検査証の有効期間は二年（crane_kensashou 24か月）", has("crane", "10", "クレーン検査証の有効期間は、二年とする") and every("crane_kensashou") == [24, "m"])
check("第43条：性能検査の結果で二年未満又は二年を超え三年以内", has("crane", "43", "二年未満又は二年を超え三年以内の期間を定めて有効期間を更新することができる"))
check("第40条：クレーンの性能検査は各部分の構造及び機能の点検と荷重試験（crane_kensashou の根拠）", has("crane", "40", "性能検査においては", "荷重試験を行うものとする") and "第40条" in K["crane_kensashou"]["basis"])
check("第81条：移動式クレーンの性能検査は各部分の構造及び機能の点検と荷重試験（mcrane_kensashou の根拠）", has("crane", "81", "性能検査においては", "荷重試験を行なうものとする") and "第81条" in K["mcrane_kensashou"]["basis"])
check("第76条：移動式クレーン 一年以内ごとに一回（mcrane_nen 12か月）", has("crane", "76", "設置した後、一年以内ごとに一回、定期に", p=1) and every("mcrane_nen") == [12, "m"])
check("第77条：一月以内ごとに一回（mcrane_tsuki 1か月）", has("crane", "77", "一月以内ごとに一回、定期に", p=1) and every("mcrane_tsuki") == [1, "m"])
check("第79条：三年間保存", has("crane", "79", "三年間保存しなければならない") and K["mcrane_nen"]["keep"] == 3)
check("第60条：移動式クレーン検査証の有効期間は二年（mcrane_kensashou 24か月）", has("crane", "60", "移動式クレーン検査証の有効期間は、二年とする", p=1) and every("mcrane_kensashou") == [24, "m"])

print("■ ゴンドラ安全規則・ボイラー及び圧力容器安全規則")
check("ゴンドラ則第21条：一月以内ごとに一回・三年間保存（gondola_tsuki 1か月）", has("gondola", "21", "一月以内ごとに一回、定期に", p=1) and has("gondola", "21", "三年間保存しなければならない", p=3) and every("gondola_tsuki") == [1, "m"] and K["gondola_tsuki"]["keep"] == 3)
check("ゴンドラ則第9条：検査証の有効期間は一年（gondola_kensashou 12か月）", has("gondola", "9", "検査証の有効期間は、一年とする", p=1) and every("gondola_kensashou") == [12, "m"])
check("ボイラー則第32条：使用を開始した後、一月以内ごとに一回・三年間保存（boiler_tsuki 1か月）", has("boiler", "32", "使用を開始した後、一月以内ごとに一回、定期に", p=1) and has("boiler", "32", "三年間保存しなければならない", p=3) and every("boiler_tsuki") == [1, "m"])
check("ボイラー則第37条：ボイラー検査証の有効期間は一年（boiler_kensashou 12か月）", has("boiler", "37", "ボイラー検査証の有効期間は、一年とする", p=1) and every("boiler_kensashou") == [12, "m"])
check("ボイラー則第38条第2項：一年未満又は一年を超え二年以内", has("boiler", "38", "一年未満又は一年を超え二年以内の期間を定めて有効期間を更新することができる", p=2))

print("■ 局所排気装置（有機則・特化則・粉じん則）")
check("有機則第20条第2項：一年以内ごとに一回（kyokuhai_yuki 12か月）", has("yuki", "20", "一年以内ごとに一回、定期に", p=2) and every("kyokuhai_yuki") == [12, "m"])
check("有機則第21条：三年間保存", has("yuki", "21", "三年間保存しなければならない") and K["kyokuhai_yuki"]["keep"] == 3)
check("特化則第30条第1項：一年以内ごとに一回（kyokuhai_tokka 12か月）", has("tokka", "30", "一年以内ごとに一回、定期に", p=1) and every("kyokuhai_tokka") == [12, "m"])
check("特化則第32条：三年間保存", has("tokka", "32", "三年間保存しなければならない") and K["kyokuhai_tokka"]["keep"] == 3)
check("粉じん則第17条第2項：一年以内ごとに一回（kyokuhai_funjin 12か月）", has("funjin", "17", "一年以内ごとに一回、定期に", p=2) and every("kyokuhai_funjin") == [12, "m"])
check("粉じん則第18条：三年間保存", has("funjin", "18", "三年間保存しなければならない") and K["kyokuhai_funjin"]["keep"] == 3)

print("■ 決まりの形（条文で確かめていない数を持たない）")
check("周期を持つ種類はすべて上で突き合わせた", {k for k, v in K.items() if v["every"]} == {"jusui_souji", "jusui_kensa", "bil_kuuki", "bil_reikyaku", "bil_reikyaku_seisou", "bil_suishitsu", "bil_chosui", "bil_haisui", "bil_souji", "bil_nezumi", "jouka_seisou", "jouka_kensa",
      "fork_nen", "fork_tsuki", "kensetsu_nen", "kensetsu_tsuki", "crane_nen", "crane_tsuki", "crane_kensashou", "mcrane_nen", "mcrane_tsuki", "mcrane_kensashou", "gondola_tsuki", "gondola_kensashou", "boiler_tsuki", "boiler_kensashou", "kyokuhai_yuki", "kyokuhai_tokka", "kyokuhai_funjin"})
check("保存の年数を持つ種類はすべて上で突き合わせた", {k for k, v in K.items() if v["keep"]} == {"bil_kuuki", "bil_reikyaku", "bil_reikyaku_seisou", "bil_suishitsu", "bil_chosui", "bil_haisui", "bil_souji", "bil_nezumi", "jouka_hoshu", "jouka_seisou",
      "fork_nen", "fork_tsuki", "kensetsu_nen", "kensetsu_tsuki", "crane_nen", "crane_tsuki", "mcrane_nen", "mcrane_tsuki", "gondola_tsuki", "boiler_tsuki", "kyokuhai_yuki", "kyokuhai_tokka", "kyokuhai_funjin"})
check("報告の種類は建築基準法 第12条の4つと消防だけ", {k for k, v in K.items() if v["report"]} == {"tatemono_chosa", "shoukouki", "kenchiku_setsubi", "bouka", "shoubou"})

print(f"\n確かめた数: {n[0]}  違い: " + ("・".join(bad) if bad else "なし"))
sys.exit(1 if bad else 0)
