#!/usr/bin/env python3
"""e-Gov 法令API v2 から法令の全文（XML 入りの JSON）を取って outputs/egov/<法令ID>.json に置く。
  /usr/bin/python3 scripts/egov_fetch.py [法令ID ...]   （省くと khoutei が使う法令を全部）"""
import pathlib
import sys
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / "outputs" / "egov"
LAWS = {
    "325AC0000000201": "建築基準法",
    "325CO0000000338": "建築基準法施行令",
    "325M50004000040": "建築基準法施行規則",
    "339AC0000000170": "電気事業法",
    "407M50000400077": "電気事業法施行規則",
    "332AC0000000177": "水道法",
    "332CO0000000336": "水道法施行令",
    "332M50000100045": "水道法施行規則",
    "345AC1000000020": "建築物における衛生的環境の確保に関する法律",
    "345CO0000000304": "建築物における衛生的環境の確保に関する法律施行令",
    "346M50000100002": "建築物における衛生的環境の確保に関する法律施行規則",
    "323AC1000000186": "消防法",
    "336CO0000000037": "消防法施行令",
    "336M50000008006": "消防法施行規則",
    "358AC1000000043": "浄化槽法",
    "359M50000100017": "環境省関係浄化槽法施行規則",
    "347M50002000032": "労働安全衛生規則",
    "347CO0000000318": "労働安全衛生法施行令",
    "347M50002000034": "クレーン等安全規則",
    "347M50002000035": "ゴンドラ安全規則",
    "347M50002000033": "ボイラー及び圧力容器安全規則",
    "347M50002000036": "有機溶剤中毒予防規則",
    "347M50002000039": "特定化学物質障害予防規則",
    "354M50002000018": "粉じん障害防止規則",
}
OLD = {}


def fetch(law_id, old=False):
    d = OUT / "old" if old else OUT
    d.mkdir(parents=True, exist_ok=True)
    req = urllib.request.Request(f"https://laws.e-gov.go.jp/api/2/law_data/{law_id}?law_full_text_format=xml&response_format=json",
                                 headers={"User-Agent": "khoutei-verify/0.1"})
    (d / f"{law_id}.json").write_bytes(urllib.request.urlopen(req, timeout=90).read())


if __name__ == "__main__":
    for i in sys.argv[1:] or LAWS:
        fetch(i)
        print(i, LAWS.get(i, ""))
    if not sys.argv[1:]:
        for i in OLD:
            fetch(i, old=True)
            print(i, OLD[i])
