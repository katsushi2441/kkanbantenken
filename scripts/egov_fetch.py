#!/usr/bin/env python3
"""e-Gov 法令API v2 から法令の全文（XML 入りの JSON）を取って outputs/egov/<法令ID>.json に置く。
  /usr/bin/python3 scripts/egov_fetch.py [法令ID ...]   （省くと kkanbantenken が使う法令を全部）"""
import concurrent.futures as cf
import pathlib
import sys
import urllib.request

OUT = pathlib.Path(__file__).resolve().parent.parent / "outputs" / "egov"
LAWS = {
    "324AC0000000189": "屋外広告物法",
    "325AC0000000201": "建築基準法",
    "325CO0000000338": "建築基準法施行令",
    "327AC1000000180": "道路法",
    "327CO0000000479": "道路法施行令",
    "129AC0000000089": "民法",
    "406AC0000000085": "製造物責任法",
    "335AC0000000139": "電気工事士法",
    "335M50000400097": "電気工事士法施行規則",
    "347M50002000032": "労働安全衛生規則",
}


def fetch(law_id):
    OUT.mkdir(parents=True, exist_ok=True)
    req = urllib.request.Request(f"https://laws.e-gov.go.jp/api/2/law_data/{law_id}?law_full_text_format=xml&response_format=json", headers={"User-Agent": "law-verify/0.1"})
    (OUT / f"{law_id}.json").write_bytes(urllib.request.urlopen(req, timeout=120).read())


def fetch_all(ids):
    with cf.ThreadPoolExecutor(3) as ex:
        list(ex.map(fetch, ids))


if __name__ == "__main__":
    fetch_all(sys.argv[1:] or LAWS); print("ok")
