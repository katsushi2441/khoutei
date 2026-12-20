#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・/usr/bin/python3）。
デモの置き場（tests/serve_local.sh <ポート> demo）か、公開したデモの URL（https://proto.exbridge.jp/khoutei/khoutei.php）:
  説明のページ → ホーム（見本）→ 拠点と設備 → 設備を足す → 当てはまる法定点検を予定に足す → 点検の記録（PDF を付ける）
  → 会社の周期の予定 → 期限の一覧 → 年間の予定 → 報告 → 業者への依頼（下書き）→ 設備の CSV の取り込み → CSV の書き出し
  → 印刷（点検記録簿・年間予定・依頼の一覧。PNG と PDF）→ 決まりと出どころ → スマホ幅
普通の置き場（tests/serve_local.sh <ポート>・合言葉 localtest・AI の窓口の合言葉 testtoken123）も --plain で:
  ログイン前は入れない → noindex → ログイン → AI の窓口（?api=mcp）を合言葉あり・なしで
  /usr/bin/python3 tests/e2e.py http://127.0.0.1:18408/khoutei.php --plain http://127.0.0.1:18409/khoutei.php
撮影は outputs/shots/、印刷は outputs/print/（PNG と PDF）。
"""
import json
import pathlib
import re
import sys
import urllib.request

from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
argv = sys.argv[1:]
PLAIN = None
if "--plain" in argv:
    i = argv.index("--plain"); PLAIN = argv[i + 1]; del argv[i:i + 2]
URL = argv[0] if argv else "http://127.0.0.1:18408/khoutei.php"
LP = URL.rsplit("/", 1)[0] + "/"
SHOTS = ROOT / "outputs" / "shots"; SHOTS.mkdir(parents=True, exist_ok=True)
PRINT = ROOT / "outputs" / "print"; PRINT.mkdir(parents=True, exist_ok=True)
PDF = ROOT / "outputs" / "e2e_report.pdf"
PDF.write_bytes(b"%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n")
errors, n = [], [0]


def check(what, got, want):
    n[0] += 1
    ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}: {got!r}" + ("" if ok else f"（答え {want!r}）"))
    if not ok:
        errors.append(what)


def no_overflow(page):
    """ページが横にはみ出さない（横に送れる表の箱 .scroll-x の中は除く。body の overflow-x:hidden で隠れた分も数える）。"""
    return page.evaluate("""() => { const w = window.innerWidth;
        if (document.scrollingElement.scrollWidth > w + 1 || document.body.scrollWidth > w + 1) return false;
        return ![...document.querySelectorAll('body *')].some(e => !e.closest('.scroll-x') && e.getBoundingClientRect().right > w + 2); }""")


def mcp(url, token, cmd, args=None):
    req = urllib.request.Request(url + "?api=mcp", data=json.dumps({"cmd": cmd, "args": args or {}}).encode(), method="POST",
                                 headers={"Content-Type": "application/json", **({"X-KHOUTEI-Token": token} if token else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read())
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP", accept_downloads=True, user_agent="Mozilla/5.0 (X11; Linux x86_64) Chrome/130 e2e-browser")
    page = ctx.new_page()
    page.on("pageerror", lambda e: errors.append(f"JS: {e}"))
    page.on("dialog", lambda d: d.accept())

    def dl(url):
        with page.expect_download() as d:
            page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); a.remove(); }", url)
        return pathlib.Path(d.value.path()).read_text(encoding="utf-8-sig")

    def body():
        return page.inner_text("body")

    def save():
        page.click("button:has-text('保存')")
        page.wait_for_load_state()

    print("■ 説明のページ")
    r = page.goto(LP)
    check("説明のページ 200", r.status, 200)
    check("題名に法定点検", "法定点検" in page.title(), True)
    check("noindex が無い", page.locator('meta[name="robots"]').get_attribute("content"), "index,follow,max-image-preview:large")
    check("OGP 画像", page.locator('meta[property="og:image"]').get_attribute("content").endswith("khoutei-ogp.png"), True)
    check("周期の表に受水槽の清掃", "受水槽の清掃" in body() or "受水槽" in body(), True)
    check("Kurage 点検への案内", "Kurage 点検" in body(), True)
    check("「無料」と書いていない", "無料" in body().replace("登録無料", ""), False)  # proto の共通の誘導枠（販売代理店の募集「登録無料」）は製品の文ではない
    check("横にはみ出さない", no_overflow(page), True)
    page.screenshot(path=str(SHOTS / "e2e_01_lp.png"), full_page=True)

    print("■ ホーム（見本）")
    r = page.goto(URL)
    t = body()
    check("デモの注意", "これはデモです" in t, True)
    check("デモの画面は noindex を出さない", r.headers.get("x-robots-tag"), None)
    check("期限が過ぎた見本（フォークリフト2号機）", "フォークリフト2号機" in t, True)
    check("Kurage 点検への案内", "Kurage 点検" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_02_home.png"), full_page=True)

    print("■ 拠点と設備（見本）")
    page.click("nav.tabs >> text=拠点と設備")
    t = body()
    check("見本の拠点が2つ", "くらげビル（見本）" in t and "くらげ工業 第二工場（見本）" in t, True)
    check("見本の設備（浄化槽）", "浄化槽（合併処理・50人槽）" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_03_equips.png"), full_page=True)
    page.click("text=乗用エレベーター1号機")
    t = body()
    check("エレベーターに定期検査の予定", "昇降機" in t, True)
    check("指摘あり（要是正）の見本", "指摘あり" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_04_equip_ev.png"), full_page=True)

    print("■ 設備を足す → 法定点検を予定に足す → 記録")
    page.goto(URL + "?p=equip_edit")
    page.select_option("#f_site_id", label="くらげ工業 第二工場（見本）"); page.select_option("#f_category", "fork")
    page.fill("#f_name", "試験 フォークリフト3号機（e2e）"); page.fill("#f_mgmt_no", "FL-903"); page.fill("#f_maker", "見本機械（架空）"); page.fill("#f_installed_on", "令和7年3月1日")
    page.select_option("#f_vendor_id", label="見本機械整備（架空）")
    page.screenshot(path=str(SHOTS / "e2e_05_equip_form.png"), full_page=True)
    save()
    t = body()
    check("設備の画面に移った", "試験 フォークリフト3号機（e2e）" in t, True)
    check("設置日を揃えた（和暦→西暦）", "2025-03-01" in t, True)
    check("当てはまる法定点検の候補（年次）", "フォークリフトの定期自主検査（1年・特定自主検査）" in t, True)
    equip_url = page.url
    m = re.search(r"[?&]id=(\d+)", equip_url)
    equip_id = m.group(1) if m else ""
    page.click("button[name=add_kind][value=fork_nen]"); page.wait_for_load_state()
    page.click("button[name=add_kind][value=fork_tsuki]"); page.wait_for_load_state()
    t = body()
    check("予定に足した（候補の欄が「予定にある」）", t.count("予定にある") >= 2, True)
    page.locator("a:has-text('＋ 点検の記録を入れる')").first.click(); page.wait_for_load_state()
    check("記録の画面に根拠", "安衛則 第151条の21" in body(), True)
    page.fill("#f_done_on", "2026-03-10"); page.fill("#f_vendor_name", "見本機械整備（架空）"); page.fill("#f_inspector", "試験 検査員（e2e）")
    page.select_option("#f_result", "nashi"); page.fill("#f_sticker_ym", "2026-03")
    page.set_input_files("input[name=file]", str(PDF))
    page.screenshot(path=str(SHOTS / "e2e_06_record_form.png"), full_page=True)
    save()
    t = body()
    check("記録が入った（実施日）", "2026-03-10" in t, True)
    check("次の期限の目安＝1年後の 2027-03-10", "2027-03-10" in t, True)
    check("報告書の PDF が付いた", page.locator("a[href*='p=file']:has-text('PDF')").count() >= 1, True)
    page.screenshot(path=str(SHOTS / "e2e_07_equip_new.png"), full_page=True)

    print("■ 会社の周期の予定（その他・6か月）")
    page.click("text=＋ 予定を足す（種類を選ぶ）")
    page.select_option("#f_kind", "sonota"); page.fill("#f_label", "タイヤとチェーンの社内点検（e2e）"); page.fill("#f_every_n", "6"); page.select_option("#f_every_u", "m")
    page.fill("#f_start_on", "2026-01-15"); page.fill("#f_basis_note", "社内の決まり（試験）")
    save()
    t = body()
    check("会社の周期の予定が入った", "タイヤとチェーンの社内点検（e2e）" in t, True)
    check("記録が無いときは起点の日（2026-01-15）を初回の予定として、過ぎたと出す", "初回の予定（起点の日）" in t and "2026-01-15" in t, True)
    check("会社の定めの周期と出どころを出す", "6か月ごと（会社の定め：社内の決まり（試験））" in t, True)
    check("周期を入れたら「周期を入れてください」を出さない", "会社で決めた周期を入れてください" in t, False)

    print("■ 期限の一覧")
    page.click("nav.tabs >> text=期限の一覧")
    t = body()
    check("期限が過ぎた見本（受水槽）", "受水槽" in t, True)
    check("期限が過ぎた見本（フォークリフト2号機）", "フォークリフト2号機" in t, True)
    check("足した会社の周期の予定", "タイヤとチェーンの社内点検（e2e）" in t, True)
    check("指摘があって処置がまだの欄（エレベーター）", "乗用エレベーター1号機" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_08_due.png"), full_page=True)

    print("■ 年間の予定")
    page.click("nav.tabs >> text=年間の予定")
    t = body()
    check("年間の予定の表", "点検の予定" in t and "12月" in t, True)
    check("記録の印（済）がある", page.locator("table.cal .mk.done").count() > 0, True)
    check("過ぎた印（過）がある", page.locator("table.cal .mk.over").count() > 0, True)
    page.screenshot(path=str(SHOTS / "e2e_09_schedule.png"), full_page=True)

    print("■ 報告")
    page.click("nav.tabs >> text=報告")
    t = body()
    check("建築基準法 第12条の報告がまだの見本（エレベーター）", "乗用エレベーター1号機" in t, True)
    check("消防の報告の欄にくらげビル", "くらげビル（見本）" in t, True)
    check("報告書は作らないと書いてある", "報告書そのものの作成と提出は、この台帳ではしません" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_10_reports.png"), full_page=True)
    before = page.locator("input[name='ids[]']").count()
    page.locator("input[name='ids[]']").nth(0).uncheck() if before > 1 else None
    page.fill("input[name=reported_on]", "2026-12-10"); page.fill("input[name=report_to]", "架空市 建築指導課（試験）")
    page.click("button:has-text('報告した日を入れる')"); page.wait_for_load_state()
    check("報告した日を入れると一覧が減る（印を外した1件は残る）", page.locator("input[name='ids[]']").count(), 1 if before > 1 else 0)

    print("■ 業者への依頼（下書き・送らない）")
    page.click("nav.tabs >> text=業者への依頼")
    t = body()
    check("送らないと書いてある", "このシステムからは送りません" in t, True)
    drafts = page.locator("textarea.draft")
    check("下書きがある", drafts.count() > 0, True)
    check("下書きは書き換えられない（readonly）", drafts.first.get_attribute("readonly") is not None, True)
    check("送信のボタンが無い", page.locator("button:has-text('送信'), button:has-text('送る')").count(), 0)
    check("下書きに見本の業者", "（架空）" in drafts.first.input_value(), True)
    page.screenshot(path=str(SHOTS / "e2e_11_requests.png"), full_page=True)

    print("■ 設備の CSV を取り込む")
    page.goto(URL + "?p=import")
    page.fill("textarea[name=csv_text]", "拠点,設備の種類,設備の名前,場所,メーカー,管理番号,点検を頼む業者\nくらげ工業 第二工場（見本）,フォークリフト,試験 フォークリフト4号機（CSV）,倉庫,見本機械（架空）,FL-904,見本機械整備（架空）\n試験 第三倉庫（e2e）,局所排気装置・プッシュプル型換気装置・除じん装置,試験 除じん装置（CSV）,研磨室,,DC-01,\n")
    page.click("button:has-text('取り込む')")
    t = body()
    check("CSV を取り込んだ（2件）", "設備を 2 件足し" in t, True)
    page.fill("textarea[name=csv_text]", "拠点,設備の名前,場所,管理番号\nくらげ工業 第二工場（見本）,試験 フォークリフト4号機（CSV）,第2倉庫,FL-904\n")
    page.click("button:has-text('取り込む')")
    check("管理番号が同じ設備は上書き", "1 件を直しました" in body(), True)
    page.goto(URL + "?p=equips")
    check("拠点を名前で作った", "試験 第三倉庫（e2e）" in body(), True)

    print("■ CSV の書き出し")
    csv = dl(URL + "?p=csv&t=equips")
    check("設備の CSV の見出し", csv.splitlines()[0].startswith("拠点,設備の種類,設備の名前"), True)
    check("設備の CSV に試験のフォークリフト", "試験 フォークリフト3号機（e2e）" in csv and "第2倉庫" in csv, True)
    csv = dl(URL + "?p=csv&t=records")
    check("記録の CSV に保存の期限の目安", "保存の期限の目安" in csv.splitlines()[0], True)
    check("記録の CSV に 2026-03-10 の記録", "2026-03-10" in csv, True)
    csv = dl(URL + "?p=csv&t=due")
    check("期限の CSV に行がある", len(csv.splitlines()) > 5, True)
    csv = dl(URL + "?p=csv&t=schedule")
    check("年間の予定の CSV に行がある", len(csv.splitlines()) > 5, True)

    print("■ 印刷")
    for name, u, landscape in (("kirokubo", URL + f"?p=print&f=equip&id={equip_id}", False), ("nenkan", URL + "?p=print&f=schedule", True), ("irai", URL + "?p=print&f=requests", False)):
        r = page.goto(u)
        check(f"印刷 {name} 200", r.status, 200)
        page.screenshot(path=str(PRINT / f"{name}.png"), full_page=True)
        page.pdf(path=str(PRINT / f"{name}.pdf"), format="A4", landscape=landscape, print_background=True, prefer_css_page_size=True)
    page.goto(URL + f"?p=print&f=equip&id={equip_id}")
    t = body()
    check("点検記録簿に法令の様式ではない注意", "様式" in t, True)
    check("点検記録簿に記録", "2026-03-10" in t and "試験 検査員（e2e）" in t, True)
    page.goto(URL + "?p=due")
    page.emulate_media(media="print")
    page.pdf(path=str(PRINT / "due.pdf"), format="A4", print_background=True)
    page.screenshot(path=str(PRINT / "due.png"), full_page=True)
    page.emulate_media(media="screen")

    print("■ 決まりと出どころ")
    page.goto(URL + "?p=rules")
    t = body()
    check("e-Gov の版を出す", "347M50002000032_20261001_508M60000100116" in t, True)
    check("告示は未確認と出す", "未確認" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_12_rules.png"), full_page=True)

    print("■ デモで AI の窓口は開かない")
    st, js = mcp(URL, "testtoken123", "summary")
    check("デモの窓口は 404", st, 404)

    print("■ スマホ幅（390px）")
    m = b.new_context(viewport={"width": 390, "height": 844}, locale="ja-JP", device_scale_factor=2, is_mobile=True, user_agent="Mozilla/5.0 (iPhone) e2e-mobile")
    mp = m.new_page()
    for name, u in (("lp", LP), ("home", URL), ("equips", URL + "?p=equips"), ("due", URL + "?p=due"), ("schedule", URL + "?p=schedule"), ("reports", URL + "?p=reports"), ("requests", URL + "?p=requests"), ("rules", URL + "?p=rules")):
        mp.goto(u)
        check(f"スマホで横にはみ出さない（{name}）", no_overflow(mp), True)
        mp.screenshot(path=str(SHOTS / f"e2e_m_{name}.png"), full_page=True)
    mp.goto(URL + "?p=equips"); mp.locator("table a:has-text('受水槽')").first.click()
    check("スマホで横にはみ出さない（equip）", no_overflow(mp), True)
    mp.screenshot(path=str(SHOTS / "e2e_m_equip.png"), full_page=True)
    m.close()

    if PLAIN:
        print("■ 普通の置き場（合言葉）")
        pc = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP")
        pp = pc.new_page()
        r = pp.goto(PLAIN)
        check("ログインの画面", "合言葉" in pp.inner_text("body"), True)
        check("noindex（見出し）", "noindex" in (r.headers.get("x-robots-tag") or ""), True)
        check("noindex（meta）", "noindex" in (pp.locator('meta[name="robots"]').get_attribute("content") or ""), True)
        pp.goto(PLAIN + "?p=equips")
        check("入る前は台帳を見せない", "ログアウト" not in pp.inner_text("body") and "拠点（建物）" not in pp.inner_text("body"), True)
        pp.fill("input[name=pass]", "違う合言葉"); pp.click("button:has-text('入る')")
        check("違う合言葉では入れない", "合言葉" in pp.inner_text("body") and "ログアウト" not in pp.inner_text("body"), True)
        pp.fill("input[name=pass]", "localtest"); pp.click("button:has-text('入る')")
        check("入れた", "ログアウト" in pp.inner_text("body"), True)
        check("はじめての案内", "はじめに" in pp.inner_text("body"), True)
        pp.screenshot(path=str(SHOTS / "e2e_20_plain_home.png"), full_page=True)
        pp.goto(PLAIN + "?p=site_edit")
        pp.fill("#f_name", "窓口 試験ビル"); pp.select_option("#f_fire_class", "tokutei"); pp.click("button:has-text('保存')"); pp.wait_for_load_state()
        pp.goto(PLAIN + "?p=equip_edit")
        pp.select_option("#f_site_id", label="窓口 試験ビル"); pp.select_option("#f_category", "jusui"); pp.fill("#f_name", "窓口 受水槽"); pp.click("button:has-text('保存')"); pp.wait_for_load_state()
        pp.click("button[name=add_kind][value=jusui_souji]"); pp.wait_for_load_state()
        pp.locator("a:has-text('＋ 点検の記録を入れる')").first.click(); pp.wait_for_load_state()
        pp.fill("#f_done_on", "2025-11-01"); pp.click("button:has-text('保存')"); pp.wait_for_load_state()

        print("■ AI の窓口（MCP）")
        st, js = mcp(PLAIN, "", "summary")
        check("合言葉なしは 401", st, 401)
        st, js = mcp(PLAIN, "wrong", "summary")
        check("違う合言葉は 401", st, 401)
        st, js = mcp(PLAIN, "testtoken123", "summary")
        check("合言葉ありは 200", st, 200)
        check("概要：設備1・期限切れ1（受水槽の清掃・毎年1回）", (js["result"]["equipment"], js["result"]["overdue"]), (1, 1))
        st, js = mcp(PLAIN, "testtoken123", "due")
        check("期限に窓口 受水槽", st == 200 and any(x["equipment"] == "窓口 受水槽" for x in js["result"]["plans"]), True)
        st, js = mcp(PLAIN, "testtoken123", "equipment", {"site": "窓口"})
        check("設備を返す", st == 200 and len(js["result"]["equipment"]) == 1, True)
        st, js = mcp(PLAIN, "testtoken123", "records")
        check("記録を返す", st == 200 and js["result"]["records"][0]["done_on"] == "2025-11-01", True)
        st, js = mcp(PLAIN, "testtoken123", "requests", {"month": "2027-01"})
        check("依頼を返す（送らない）", st == 200 and "送" in js["result"]["note"], True)
        st, js = mcp(PLAIN, "testtoken123", "requests", {"month": "2027/1"})
        check("月の書き方が違うと 400", st, 400)
        st, js = mcp(PLAIN, "testtoken123", "rules")
        check("決まりを返す", st == 200 and len(js["result"]["kinds"]) >= 30, True)
        st, js = mcp(PLAIN, "testtoken123", "nope")
        check("知らない命令は 400", st, 400)
        pc.close()

    b.close()

print(f"\n確かめた数: {n[0]}  違い: {len(errors)}")
for e in errors:
    print("  NG:", e)
sys.exit(1 if errors else 0)
