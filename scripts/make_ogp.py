#!/usr/bin/env python3
"""デモの OGP 画像（1200×630）を作る: /usr/bin/python3 scripts/make_ogp.py → outputs/kanzen-ogp.png
看板は検索の言葉（グリーンファイル）をいちばん大きく。マスコットは public/kanzen-mascot.png をそのまま（変形させない）。"""
import base64, pathlib
from playwright.sync_api import sync_playwright
ROOT = pathlib.Path(__file__).resolve().parent.parent
m = base64.b64encode((ROOT / "public" / "kanzen-mascot.png").read_bytes()).decode()
html = f"""<!doctype html><html lang="ja"><meta charset="utf-8"><style>
body{{margin:0;width:1200px;height:630px;background:#f6f9f6;font-family:"Noto Sans CJK JP","Noto Sans JP",sans-serif;color:#18211c}}
.w{{position:absolute;inset:0;padding:64px 70px;border-top:18px solid #1f6f43}}
.k{{font-size:118px;font-weight:900;line-height:1.1;color:#164f30;letter-spacing:.02em}}
.s{{font-size:40px;font-weight:800;margin-top:26px;line-height:1.45}}
.b{{position:absolute;left:70px;bottom:56px;font-size:34px;font-weight:900;display:flex;align-items:center;gap:14px}}
.b small{{font-size:24px;font-weight:700;color:#5c6861}}
img{{position:absolute;right:70px;bottom:50px;height:300px;width:auto}}
</style><div class="w"><div class="k">グリーンファイル</div><div class="s">施工体制台帳・作業員名簿・<br>再下請負通知書を台帳から印刷</div>
<div class="b">Kurage 安全書類台帳<small>株式会社エクスブリッジ</small></div><img src="data:image/png;base64,{m}" alt=""></div></html>"""
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(viewport={"width": 1200, "height": 630}); pg.set_content(html)
    (ROOT / "outputs").mkdir(exist_ok=True); pg.screenshot(path=str(ROOT / "outputs" / "kanzen-ogp.png")); b.close()
print(ROOT / "outputs" / "kanzen-ogp.png")
