#!/usr/bin/env python3
"""一次情報との突き合わせ：kanzen_seido.php と印刷の書式が頼っている条文を e-Gov 法令API v2 から取り、言葉と版を確かめる。
  python3 tests/verify_egov.py          （取ったものは outputs/egov/ に置く。--cache で手元のものを使う）
版（law_revision_id）が kanzen_seido.php と違えば NG にする（新しい版が出たら条文を読み直して、seido と data/NOTICE.md を直す）。
"""
import base64
import json
import pathlib
import re
import sys
import urllib.request
import xml.etree.ElementTree as ET

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / "outputs" / "egov"; OUT.mkdir(parents=True, exist_ok=True)
CACHE = "--cache" in sys.argv
SEIDO = (ROOT / "public" / "kanzen_seido.php").read_text(encoding="utf-8")
errors, n = [], [0]


def load(law_id):
    f = OUT / f"{law_id}.json"
    if not (CACHE and f.exists()):
        req = urllib.request.Request(f"https://laws.e-gov.go.jp/api/2/law_data/{law_id}?law_full_text_format=xml&response_format=json", headers={"User-Agent": "kanzen-verify/0.1"})
        f.write_bytes(urllib.request.urlopen(req, timeout=60).read())
    d = json.loads(f.read_text(encoding="utf-8"))
    return d["revision_info"]["law_revision_id"], ET.fromstring(base64.b64decode(d["law_full_text"]))


def text(e):
    out = []
    def walk(x):
        if x.tag == "Rt":
            return
        if x.text: out.append(x.text)
        for c in x: walk(c)
        if x.tail and x is not e: out.append(x.tail)
    walk(e)
    return re.sub(r"\s+", "", "".join(out))


def art(root, num):
    for a in root.find(".//MainProvision").iter("Article"):
        if a.get("Num") == num:
            return text(a)
    return ""


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        errors.append(what)


def ver_in_seido(const, rev):
    m = re.search(const + r"\s*=\s*'([^']+)'", SEIDO)
    return bool(m) and m.group(1) == rev


print("■ 建設業法施行規則")
rev, r = load("324M50004000014")
check(f"版が kanzen_seido.php と同じ（{rev}）", ver_in_seido("KZ_EGOV_KISOKU_VER", rev))
a = art(r, "14_2")
for w in ("許可を受けて営む建設業の種類", "健康保険等の加入状況", "建設工事の名称、内容及び工期", "当該請負契約を締結した営業所の名称及び所在地", "監理技術者補佐", "氏名、生年月日及び年齢", "職種", "被共済者", "安全衛生に関する教育を受けているときは、その内容",
          "建設工事に係る知識及び技術又は技能に関する資格", "建設工事に従事する者が希望しない場合においては、（６）に掲げるものを除く", "一号特定技能外国人", "外国人技能実習生", "その者の許可番号及びその請け負つた建設工事に係る許可を受けた建設業の種類"):
    check(f"第14条の2 に「{w}」", w in a)
a = art(r, "14_3")
check("第14条の3：作成建設業者の商号又は名称を通知", "作成建設業者の商号又は名称" in a)
check("第14条の3：再下請負通知書を提出すべき場所", "提出すべき場所" in a)
check("第14条の3：工事現場の見やすい場所に掲げる", "当該工事現場の見やすい場所に掲げ" in a)
a = art(r, "14_4")
check("第14条の4：再下請負通知人の商号又は名称及び住所並びに許可番号", "再下請負通知人" in a and "許可番号" in a)
check("第14条の4第3項：請負契約書の写しを添付（公共工事以外は請負代金の額を除く）", "請負代金の額に係る部分を除く" in a)
a = art(r, "14_5")
check("第14条の5第1項：添付書類に書いてあれば記載を省略できる", "当該事項の記載を省略することができる" in a)
check("第14条の5第3項：商号又は名称、許可番号及び施工体制台帳である旨を明示", "商号又は名称、許可番号及び施工体制台帳である旨を明示" in a)
a = art(r, "14_6")
for w in ("代表者の氏名", "一般建設業又は特定建設業の別", "許可番号", "特定専門工事", "現にその請け負つた建設工事を施工しているもの", "系統的に表示"):
    check(f"第14条の6 に「{w}」", w in a)
a = art(r, "14_7")
check("第14条の7：目的物の引渡しをするまで備え置く", "引渡しをするまで" in a)
a = art(r, "5")
check("第5条：更新の申請は有効期間満了の日前三十日まで", "三十日前まで" in a)

print("■ 建設業法")
rev, r = load("324AC0000000100")
check(f"版が kanzen_seido.php と同じ（{rev}）", ver_in_seido("KZ_EGOV_HOU_VER", rev))
check("第3条第3項：五年ごとに更新", "五年ごとにその更新を受けなければ" in art(r, "3"))
a = art(r, "24_8")
check("第24条の8：特定建設業者・施工体制台帳・施工体系図", "特定建設業者" in a and "施工体制台帳" in a and "施工体系図" in a)
check("第24条の8第2項：下請負人が他の建設業を営む者に請け負わせたとき通知", "他の建設業を営む者に請け負わせたときは" in a)

print("■ 建設業法施行令")
rev, r = load("331CO0000000273")
check(f"版が kanzen_seido.php と同じ（{rev}）", ver_in_seido("KZ_EGOV_REI_VER", rev))
a = art(r, "7_4")
check("第7条の4：五千万円（建築一式工事は八千万円）", "五千万円" in a and "建築一式工事である場合においては、八千万円" in a)
check("seido の金額（50000000・80000000）", "KZ_TAICHO_YEN = 50000000" in SEIDO and "KZ_TAICHO_YEN_KENCHIKU = 80000000" in SEIDO)

print("■ 公共工事の入札及び契約の適正化の促進に関する法律")
rev, r = load("412AC0000000127")
a = art(r, "15")
check("第15条：「特定建設業者」を「建設業者」と読み替え", "「特定建設業者」とあるのは「建設業者」と" in a)
check("第15条：「下請契約を締結した」と読み替え（金額の条件が無い）", "「下請契約を締結した」" in a)
check("第15条：公衆が見やすい場所", "公衆が見やすい場所" in a)
check("第15条第2項：施工体制台帳の写しを発注者に提出", "写しを発注者に提出" in a)

print("■ 労働安全衛生規則")
rev, r = load("347M50002000032")
check("第44条：一年以内ごとに一回", "一年以内ごとに一回" in art(r, "44"))
check("第45条：六月以内ごとに一回", "六月以内ごとに一回" in art(r, "45"))
check("seido の健康診断の日数（365）", "KZ_HEALTH_DAYS_LAW = 365" in SEIDO)

print(f"\n確かめた数: {n[0]}  違い: " + ("・".join(errors) if errors else "なし"))
sys.exit(1 if errors else 0)
