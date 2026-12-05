#!/usr/bin/env python3
"""Сравнение страниц двух копий сайта (prod и dev/next) после миграции или крупного релиза.

Использование:
    python3 compare_sites.py --a https://example.ru --b http://example.test \
        (--urls список.txt | --resources inventory/base/resources.json [--per-template 5]) \
        [--out отчёт.md] [--insecure] [--timeout 20]

Что сравнивается для каждого адреса: код ответа, <title>, первый <h1>, число ссылок и
форм, сходство видимого текста (0–100 %). Ничего не отправляет, кроме GET-запросов.
Только стандартная библиотека Python.
"""
import argparse
import difflib
import html
import json
import random
import re
import ssl
import sys
import urllib.error
import urllib.request
from collections import defaultdict

TAG = re.compile(r"<[^>]+>")
DROP = re.compile(r"<(script|style|noscript|svg)\b.*?</\1>", re.S | re.I)
TITLE = re.compile(r"<title[^>]*>(.*?)</title>", re.S | re.I)
H1 = re.compile(r"<h1[^>]*>(.*?)</h1>", re.S | re.I)


def fetch(url, timeout, ctx):
    req = urllib.request.Request(url, headers={"User-Agent": "compare-sites/1.0"})
    try:
        with urllib.request.urlopen(req, timeout=timeout, context=ctx) as r:
            return r.status, r.read().decode(r.headers.get_content_charset() or "utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace") if e.fp else ""
    except Exception as e:  # сеть, таймаут, DNS
        return f"ошибка: {type(e).__name__}", ""


def clean(s):
    return re.sub(r"\s+", " ", html.unescape(TAG.sub(" ", s or ""))).strip()


def facts(body):
    t = TITLE.search(body)
    h = H1.search(body)
    text = clean(DROP.sub(" ", body))
    return {
        "title": clean(t.group(1)) if t else "",
        "h1": clean(h.group(1)) if h else "",
        "links": len(re.findall(r"<a\s", body, re.I)),
        "forms": len(re.findall(r"<form\b", body, re.I)),
        "text": text,
    }


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--a", required=True, help="эталон, обычно prod")
    ap.add_argument("--b", required=True, help="проверяемая копия: dev или next")
    ap.add_argument("--urls")
    ap.add_argument("--resources")
    ap.add_argument("--per-template", type=int, default=5)
    ap.add_argument("--out")
    ap.add_argument("--insecure", action="store_true", help="не проверять сертификат (самоподписанный на dev)")
    ap.add_argument("--timeout", type=int, default=20)
    o = ap.parse_args()

    paths = []
    if o.urls:
        paths = [l.strip() for l in open(o.urls, encoding="utf-8") if l.strip() and not l.startswith("#")]
    elif o.resources:
        res = json.load(open(o.resources, encoding="utf-8"))
        by_tpl = defaultdict(list)
        for r in res:
            if r.get("published") and not r.get("deleted") and r.get("context_key") == "web":
                by_tpl[r.get("template")].append(r.get("uri") or "")
        random.seed(1)
        for tpl, uris in sorted(by_tpl.items(), key=lambda x: str(x[0])):
            uris = sorted(uris)
            paths += uris if len(uris) <= o.per_template else [uris[0]] + random.sample(uris[1:], o.per_template - 1)
        paths = sorted(set(paths))
    else:
        print("Нужен --urls или --resources")
        return 2

    ctx = ssl.create_default_context()
    if o.insecure:
        ctx.check_hostname = False
        ctx.verify_mode = ssl.CERT_NONE

    rows, bad = [], 0
    for p in paths:
        p = p.lstrip("/")
        sa, ba = fetch(f"{o.a.rstrip('/')}/{p}", o.timeout, ctx)
        sb, bb = fetch(f"{o.b.rstrip('/')}/{p}", o.timeout, ctx)
        fa, fb = facts(ba), facts(bb)
        sim = round(difflib.SequenceMatcher(None, fa["text"][:20000], fb["text"][:20000], autojunk=False).ratio() * 100)
        problems = []
        if sa != sb:
            problems.append(f"код {sa} → {sb}")
        if fa["title"] != fb["title"]:
            problems.append("title")
        if fa["h1"] != fb["h1"]:
            problems.append("h1")
        if fa["forms"] != fb["forms"]:
            problems.append(f"формы {fa['forms']} → {fb['forms']}")
        if abs(fa["links"] - fb["links"]) > max(3, fa["links"] * 0.1):
            problems.append(f"ссылки {fa['links']} → {fb['links']}")
        if sim < 95:
            problems.append(f"текст {sim}%")
        bad += bool(problems)
        rows.append((p or "/", sa, sb, sim, "; ".join(problems) or "ок"))

    out = [f"# Сравнение страниц\n", f"- A (эталон): {o.a}", f"- B: {o.b}", f"- Страниц: {len(rows)}, с отличиями: {bad}\n",
           "| URI | A | B | Текст | Отличия |", "|---|---|---|---|---|"]
    out += [f"| {p} | {a} | {b} | {s}% | {pr} |" for p, a, b, s, pr in sorted(rows, key=lambda r: r[4] == "ок")]
    text = "\n".join(out) + "\n"
    if o.out:
        open(o.out, "w", encoding="utf-8").write(text)
    print(text if not o.out else f"Готово: {o.out}. Страниц: {len(rows)}, с отличиями: {bad}")
    return 1 if bad else 0


if __name__ == "__main__":
    sys.exit(main())
