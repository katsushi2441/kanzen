#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・/usr/bin/python3）。
デモの置き場（tests/serve_local.sh <ポート> demo）:
  説明のページ → ホーム → 現場 → 下請を足す → 下請の入力画面（会社・作業員・車両・機械・火気・再下請・提出）
  → 元請が差し戻す → 下請が出し直す → 元請が受け付ける → CSV の取り込み・書き出し → KY（写真つき）→ ヒヤリハット
  → 新規入場者教育 → 期限と点検 → 全部の書類の印刷（スクリーンショットと PDF）→ スマホ幅
普通の置き場（tests/serve_local.sh <ポート>・合言葉 localtest・AI の窓口の合言葉 testtoken123）も --plain で:
  ログイン → noindex → AI の窓口（?api=mcp）を合言葉あり・なしで → URL の違う下請の入力画面
  /usr/bin/python3 tests/e2e.py http://127.0.0.1:18402/kanzen.php --plain http://127.0.0.1:18403/kanzen.php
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
URL = argv[0] if argv else "http://127.0.0.1:18402/kanzen.php"
LP = URL.rsplit("/", 1)[0] + "/"
SHOTS = ROOT / "outputs" / "shots"; SHOTS.mkdir(parents=True, exist_ok=True)
PRINT = ROOT / "outputs" / "print"; PRINT.mkdir(parents=True, exist_ok=True)
errors, n = [], [0]


def check(what, got, want):
    n[0] += 1
    ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}: {got!r}" + ("" if ok else f"（答え {want!r}）"))
    if not ok:
        errors.append(what)


def no_overflow(page):
    return page.evaluate("document.scrollingElement.scrollWidth <= window.innerWidth + 1")


def mcp(url, token, cmd, args=None):
    req = urllib.request.Request(url + "?api=mcp", data=json.dumps({"cmd": cmd, "args": args or {}}).encode(), method="POST",
                                 headers={"Content-Type": "application/json", **({"X-KANZEN-Token": token} if token else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read())
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


def png(path):
    """KY の写真の代わりに、小さな PNG を作る（Pillow）。"""
    from PIL import Image, ImageDraw
    im = Image.new("RGB", (320, 200), (230, 242, 234)); d = ImageDraw.Draw(im); d.rectangle([20, 20, 300, 180], outline=(31, 111, 67), width=6)
    im.save(path)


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

    print("■ 説明のページ")
    r = page.goto(LP)
    check("説明のページ 200", r.status, 200)
    check("題名にグリーンファイル", "グリーンファイル" in page.title(), True)
    check("noindex が無い", page.locator('meta[name="robots"]').get_attribute("content"), "index,follow,max-image-preview:large")
    check("横にはみ出さない", no_overflow(page), True)
    page.screenshot(path=str(SHOTS / "e2e_01_lp.png"), full_page=True)

    print("■ ホーム（見本）")
    page.goto(URL)
    t = body()
    check("デモの注意", "これはデモです" in t, True)
    check("見本の現場", "くらげ町三丁目共同住宅" in t, True)
    r = page.goto(URL)
    check("デモの画面は noindex を出さない", r.headers.get("x-robots-tag"), None)
    page.screenshot(path=str(SHOTS / "e2e_02_home.png"), full_page=True)

    print("■ 現場")
    page.click("text=（仮称）くらげ町三丁目共同住宅新築工事（架空）")
    site_url = page.url
    site_id = re.search(r"id=(\d+)", site_url).group(1)
    check("下請が7社", page.locator("table.tree tr").count() - 1, 7)
    check("施工体制台帳の目安", "80,000,000 円以上" in body(), True)
    page.screenshot(path=str(SHOTS / "e2e_03_site.png"), full_page=True)

    print("■ 下請を足す（1次・新しい会社）")
    page.click("text=＋ 下請を足す")
    page.select_option("select[name=company_id]", "new")
    page.fill("input[name=new_company]", "試験内装株式会社（e2e）")
    page.fill("#f_work_content", "内装の仕上げ")
    page.fill("#f_trade", "内装仕上工事業")
    page.fill("#f_amount", "3,500,000")
    page.fill("#f_contract_on", "令和8年12月1日")
    page.click("button:has-text('保存')")
    check("下請の画面に移った", "下請の入力画面" in body(), True)
    check("契約日を揃えた（和暦→西暦）", "2026-12-01" in body(), True)
    contract_url = page.url
    portal = page.locator("code.url a").inner_text()
    check("入力画面の URL（32桁のトークン）", bool(re.search(r"\?k=[0-9a-f]{32}$", portal)), True)
    check("書類は未提出", page.locator(".tag.mitei").count() >= 1, True)

    print("■ 下請の入力画面")
    page.goto(portal)
    check("入力画面が開く", "安全書類の提出" in body(), True)
    r = page.goto(portal)
    check("下請の入力画面は noindex", r.headers.get("x-robots-tag"), "noindex")
    page.click("text=会社の情報を直す")
    page.fill("#f_rep_name", "試験 代表")
    page.fill("#f_permit_no", "○○県知事 許可（般-6）第99999号（試験）")
    page.select_option("#f_permit_kind", "一般")
    page.fill("#f_permit_date", "2022-04-01")
    for k in ("ins_health", "ins_pension", "ins_employ"):
        page.select_option(f"#f_{k}", "加入")
    page.click("button:has-text('保存')")
    check("会社を直した", "試験 代表" in body(), True)
    page.click("text=＋ 作業員を足す")
    page.fill("#f_name", "試験 花子")
    page.fill("#f_kana", "シケン ハナコ")
    page.fill("#f_birth", "平成2年5月3日")
    page.select_option("#f_blood", "A")
    page.fill("#f_job", "内装工")
    page.fill("#f_health_on", "2026-06-01")
    page.select_option("#f_ins_health", "健康保険"); page.select_option("#f_ins_pension", "厚生年金"); page.select_option("#f_ins_employ", "被保険者")
    page.fill("#f_ccus_id", "1234 5678 9012 34")
    page.locator("select[name='q_kind[]']").nth(0).select_option("特別教育")
    page.locator("input[name='q_name[]']").nth(0).fill("フルハーネス型墜落制止用器具を用いて行う作業")
    page.locator("select[name='q_kind[]']").nth(1).select_option("免許")
    page.locator("input[name='q_name[]']").nth(1).fill("普通自動車")
    page.locator("input[name='q_exp[]']").nth(1).fill(f"2027-01-05")
    page.screenshot(path=str(SHOTS / "e2e_04_worker_form.png"), full_page=True)
    page.click("button:has-text('保存')")
    check("作業員が名簿に入った", "試験 花子" in body(), True)
    check("教育の記録なしと出る", "教育の記録なし" in body(), True)
    page.click("a.btn:has-text('＋ 足す') >> nth=0")
    page.select_option("#f_kind", "通勤"); page.fill("#f_plate", "○○ 500 わ 99-99（試験）"); page.fill("#f_car", "軽バン")
    page.select_option("#f_driver_id", label="試験 花子"); page.fill("#f_jibai_until", "2027-08-01"); page.fill("#f_nin_until", "2027-08-01")
    page.click("button:has-text('保存')")
    check("車両が入った", "軽バン" in body(), True)
    page.click("a.btn:has-text('＋ 足す') >> nth=1")
    page.fill("#f_name", "電動丸のこ"); page.fill("#f_model", "165mm（試験）"); page.fill("#f_inspected_on", "2026-12-20")
    page.click("button:has-text('保存')")
    check("持込機械が入った", "電動丸のこ" in body(), True)
    page.click("a.btn:has-text('＋ 足す') >> nth=2")
    page.fill("#f_use_from", "2026-12-24"); page.fill("#f_place", "1階 共用廊下"); page.fill("#f_work", "床材の加熱圧着")
    check("下請の画面に許可の欄は出ない", page.locator("#f_approved_by").count(), 0)
    page.click("button:has-text('保存')")
    check("火気使用願が入った（許可待ち）", "許可待ち" in body(), True)
    page.click("text=＋ 再下請を足す")
    page.fill("input[name=new_company]", "試験クロス（e2e・2次）")
    page.fill("#f_work_content", "クロス貼り")
    page.click("button:has-text('保存')")
    check("再下請が入った", "試験クロス（e2e・2次）" in body(), True)
    check("再下請の入力画面の URL が出る", page.locator("code.url").count() >= 1, True)
    page.screenshot(path=str(SHOTS / "e2e_05_portal.png"), full_page=True)
    page.click("button:has-text('元請に提出する')")
    check("提出した", "提出しました" in body(), True)
    check("提出後は直せない（足すボタンが消える）", page.locator("text=＋ 作業員を足す").count(), 0)

    print("■ 元請が差し戻す → 下請が出し直す → 受け付ける")
    page.goto(contract_url)
    check("確認待ち", page.locator(".tag.teishutsu").count() >= 1, True)
    page.fill("input[name=return_note]", "主任技術者の欄が空です（e2e）")
    page.click("button:has-text('差し戻す')")
    check("差し戻した", "差し戻しました" in body(), True)
    page.goto(portal)
    check("下請の画面に理由が出る", "主任技術者の欄が空です（e2e）" in body(), True)
    page.click("text=契約の内容 >> xpath=.. >> text=直す")
    page.fill("#f_chief_name", "試験 主任"); page.click("button:has-text('保存')")
    page.click("button:has-text('元請に提出する')")
    page.goto(contract_url)
    page.click("button:has-text('内容を確かめて受け付ける')")
    check("受け付けた", page.locator(".tag.uketsuke").count() >= 1, True)
    page.screenshot(path=str(SHOTS / "e2e_06_contract.png"), full_page=True)

    print("■ 作業員名簿の CSV")
    cid = re.search(r"id=(\d+)", contract_url).group(1)
    page.goto(URL + f"?p=import&contract={cid}")
    page.fill("textarea[name=csv_text]", "氏名,フリガナ,生年月日,血液型,職種,健康診断日,健康保険,年金保険,雇用保険,資格,入場日\n試験 次郎,シケン ジロウ,1988/8/8,O,内装工,2026-11-11,健康保険,厚生年金,被保険者,技能講習:玉掛け,2026-12-20\n試験 三郎,,昭和50年1月2日,B,内装工,,,,,,\n")
    page.click("button:has-text('取り込む')")
    check("CSV を取り込んだ", "作業員を 2 人足し" in body(), True)
    csv = dl(URL + f"?p=csv&t=meibo&contract={cid}")
    check("CSV の見出し", csv.splitlines()[0].startswith("氏名,フリガナ,生年月日,血液型"), True)
    check("CSV に3人", len([l for l in csv.splitlines()[1:] if l.strip()]), 3)

    print("■ KY 活動（写真つき）")
    photo = ROOT / "outputs" / "e2e_photo.png"; png(photo)
    page.goto(URL + f"?p=ky_edit&site={site_id}")
    page.fill("#f_work", "内装の床材の張り付け"); page.fill("#f_place", "1階 共用廊下"); page.fill("#f_goal", "足元よし！")
    page.locator("input[name='hz[]']").nth(0).fill("床材を運ぶとき、段差につまずいて転ぶ")
    page.locator("input[name='ms[]']").nth(0).fill("通路を片付け、段差に印を付ける")
    page.set_input_files("input[name=photo]", str(photo))
    page.click("button:has-text('保存')")
    check("KY の一覧に出た", "内装の床材の張り付け" in body(), True)
    page.click("text=内装の床材の張り付け")
    check("写真が出る", page.locator("img[alt='KY の写真']").count(), 1)
    ky_url = page.url

    print("■ ヒヤリハット")
    page.goto(URL + f"?p=hiyari_edit&site={site_id}")
    page.fill("#f_what", "脚立から降りるとき、最後の段を踏み外しかけた（e2e）"); page.select_option("#f_kind", "墜落・転落"); page.fill("#f_measure", "降りるときは脚立の方を向く")
    page.click("button:has-text('保存')")
    check("ヒヤリハットの一覧に出た", "最後の段を踏み外しかけた" in body(), True)
    check("型ごとの数", "墜落・転落 1件" in body(), True)

    print("■ 新規入場者教育")
    page.goto(URL + f"?p=edu&site={site_id}")
    page.fill("input[name=edu_on]", "2026-12-21")
    page.click("button:has-text('印を付けた人に教育の記録を入れる')")
    check("教育の記録を入れた", bool(re.search(r"\d+ 人に教育の記録を入れました", body())), True)
    check("報告書の日付のボタン", page.locator("a.btn:has-text('2026-12-21')").count(), 1)

    print("■ 期限と点検")
    page.goto(URL + "?p=due")
    t = body()
    check("建設業許可の欄（e2e で足した許可番号の無い2次も入る）", "建設業許可の満了が近い・過ぎた・日付が無い会社（4）" in t, True)
    check("健康診断の欄（e2e で足した日付の無い人も入る）", "健康診断から1年たつ・たった・日付が無い人（5）" in t, True)
    check("教育の記録が無い人は0になった", "新規入場者教育の記録が無い人（0）" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_07_due.png"), full_page=True)
    due = dl(URL + "?p=csv&t=due")
    check("まとめての CSV", due.splitlines()[0], "区分,状態・期限,残りの日数,会社,人・車両,中身,現場")

    print("■ 書類の印刷（PNG と PDF）")
    first = page.evaluate("""() => fetch(location.pathname + '?p=site&id=%s').then(r => r.text())""" % site_id)
    ca = re.findall(r"p=contract&amp;id=(\d+)", first)[0]
    cpage = page.evaluate("u => fetch(u).then(r => r.text())", URL + f"?p=contract&id={ca}")
    w1 = re.search(r"f=chosa&amp;contract=\d+&amp;worker=(\d+)", cpage).group(1)
    fire = re.search(r"f=kaki&amp;id=(\d+)", page.evaluate("u => fetch(u).then(r => r.text())", URL + f"?p=contract&id={cid}")).group(1)
    ky_id = re.search(r"id=(\d+)", ky_url).group(1)
    hy_id = re.search(r"f=hiyari&amp;id=(\d+)", page.evaluate("u => fetch(u).then(r => r.text())", URL + "?p=hiyari")).group(1)
    forms = {"tsuchi": f"site={site_id}", "taicho": f"site={site_id}", "hensei": f"site={site_id}", "taikeizu": f"site={site_id}", "saishita": f"contract={ca}", "meibo": f"contract={ca}",
             "chosa": f"contract={ca}&worker={w1}", "kyoiku": f"site={site_id}&date=2026-12-21", "kikai": f"contract={ca}", "sharyo": f"contract={ca}", "kaki": f"id={fire}", "ky": f"id={ky_id}", "hiyari": f"id={hy_id}"}
    land = {"hensei", "taikeizu", "meibo", "kikai", "sharyo"}
    for f, q in forms.items():
        page.goto(URL + f"?p=print&f={f}&{q}")
        page.emulate_media(media="print")
        w, h = (1123, 794) if f in land else (794, 1123)
        page.set_viewport_size({"width": w, "height": h})
        page.screenshot(path=str(PRINT / f"{f}.png"), full_page=True)
        page.pdf(path=str(PRINT / f"{f}.pdf"), prefer_css_page_size=True, print_background=True)
        pdfb = (PRINT / f"{f}.pdf").read_bytes()
        pages = len(re.findall(rb"/Type\s*/Page[^s]", pdfb))
        box = re.search(rb"/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)", pdfb)
        orient = "横" if box and float(box.group(1)) > float(box.group(2)) else "縦"
        check(f"印刷 {f}（{pages}枚・{orient}）", orient, "横" if f in land else "縦")
        page.emulate_media(media="screen")
    page.set_viewport_size({"width": 1280, "height": 900})

    print("■ スマホ幅")
    page.set_viewport_size({"width": 390, "height": 844})
    for name, u in (("home", URL), ("site", site_url), ("contract", contract_url), ("portal", portal), ("due", URL + "?p=due"), ("worker", URL + "?p=workers"), ("lp", LP)):
        page.goto(u)
        check(f"スマホで横にはみ出さない（{name}）", no_overflow(page), True)
        page.screenshot(path=str(SHOTS / f"e2e_m_{name}.png"), full_page=False)
    page.set_viewport_size({"width": 1280, "height": 900})

    print("■ 決まりと出どころ")
    page.goto(URL + "?p=rules")
    check("条文の版が出る", "324M50004000014_20261001_508M60000800082" in body(), True)
    check("全建統一様式の版が出る", "改訂6版（令和6年10月）" in body(), True)

    if PLAIN:
        print("■ 普通の置き場（合言葉・AI の窓口）")
        c2 = b.new_context(locale="ja-JP"); p2 = c2.new_page()
        r = p2.goto(PLAIN)
        check("ログインの画面", "ログイン" in p2.inner_text("body"), True)
        check("普通の置き場は noindex", r.headers.get("x-robots-tag"), "noindex")
        p2.fill("input[name=pass]", "まちがい"); p2.click("button:has-text('入る')")
        check("合言葉が違う", "合言葉が違います" in p2.inner_text("body"), True)
        p2.fill("input[name=pass]", "localtest"); p2.click("button:has-text('入る')")
        check("入れた", "安全書類の台帳" in p2.inner_text("body"), True)
        st, j = mcp(PLAIN, None, "sites")
        check("AI の窓口：合言葉なしは 401", st, 401)
        st, j = mcp(PLAIN, "testtoken123", "sites")
        check("AI の窓口：合言葉ありは 200", (st, j.get("ok")), (200, True))
        st, j = mcp(PLAIN, "testtoken123", "due")
        check("AI の窓口：期限", "permits" in j.get("result", {}), True)
        st, j = mcp(PLAIN, "testtoken123", "nope")
        check("AI の窓口：知らない命令は 400", st, 400)
        r = p2.goto(PLAIN + "?k=" + "0" * 32)
        check("URL の違う下請の入力画面は 404", r.status, 404)
        c2.close()
    b.close()

print(f"\n確かめた数: {n[0]}  違い: " + ("・".join(errors) if errors else "なし"))
sys.exit(1 if errors else 0)
