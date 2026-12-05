#!/usr/bin/env python3
"""Сравнение двух снимков MODX (modx_inventory.php). Только чтение.

Использование:
    python3 diff.py <снимок A> <снимок B> [--out <файл.md>] [--json <файл.json>]

Обычно A = inventory/base (prod на момент pull), B = inventory/dev или inventory/prod.
Объекты сопоставляются так, как требует протокол агентов:
  * элементы и ресурсы, которые были в A, — по id (так видно переименования);
  * новые объекты B — по устойчивому ключу (имя, ключ настройки, <context>:<uri>).
Ключи в результате — в формате раздела 5 PROTOCOL.md, чтобы сверять с записями в задачах.
"""
import argparse
import json
import os
import sys


def load(d, name, default):
    try:
        with open(os.path.join(d, name), encoding="utf-8") as fh:
            return json.load(fh)
    except FileNotFoundError:
        return default


def cmp_fields(a, b, fields):
    return [f for f in fields if a.get(f) != b.get(f)]


def by_key(items, keyf):
    return {keyf(x): x for x in items}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("a")
    ap.add_argument("b")
    ap.add_argument("--out")
    ap.add_argument("--json")
    o = ap.parse_args()
    changes = []

    def add(op, typ, key, fields=None, note=None, a_id=None, b_id=None):
        changes.append({"op": op, "type": typ, "key": key, "fields": fields or [], "note": note, "a_id": a_id, "b_id": b_id})

    sa, sb = load(o.a, "system.json", {}), load(o.b, "system.json", {})

    # --- настройки ---
    A = by_key(sa.get("settings", []), lambda s: s["key"])
    B = by_key(sb.get("settings", []), lambda s: s["key"])
    for k in sorted(set(A) | set(B)):
        if k not in B:
            add("delete", "setting", k)
        elif k not in A:
            add("create", "setting", k, ["value"])
        elif A[k].get("value") != B[k].get("value"):
            add("update", "setting", k, ["value"], note=f"{A[k].get('value')!r} → {B[k].get('value')!r}")
    A = by_key(sa.get("ctxSettings", []), lambda s: f"{s['context']}:{s['key']}")
    B = by_key(sb.get("ctxSettings", []), lambda s: f"{s['context']}:{s['key']}")
    for k in sorted(set(A) | set(B)):
        if k not in B:
            add("delete", "setting", k)
        elif k not in A:
            add("create", "setting", k, ["value"])
        elif A[k].get("value") != B[k].get("value"):
            add("update", "setting", k, ["value"], note=f"{A[k].get('value')!r} → {B[k].get('value')!r}")

    # --- пакеты ---
    A = by_key([p for p in sa.get("packages", []) if p.get("installed")], lambda p: p["package_name"])
    B = by_key([p for p in sb.get("packages", []) if p.get("installed")], lambda p: p["package_name"])
    for k in sorted(set(A) | set(B)):
        if k not in B:
            add("delete", "package", k)
        elif k not in A:
            add("create", "package", k, ["version"], note=B[k].get("version"))
        elif A[k].get("version") != B[k].get("version"):
            add("update", "package", k, ["version"], note=f"{A[k].get('version')} → {B[k].get('version')}")

    # --- категории ---
    A = {c["path"] for c in load(o.a, "categories.json", [])}
    B = {c["path"] for c in load(o.b, "categories.json", [])}
    for k in sorted(B - A):
        add("create", "category", k)
    for k in sorted(A - B):
        add("delete", "category", k)

    # --- элементы ---
    ea, eb = load(o.a, "elements.json", []), load(o.b, "elements.json", [])
    for typ in ("template", "chunk", "snippet", "plugin"):
        A = {e["id"]: e for e in ea if e["type"] == typ}
        B = {e["id"]: e for e in eb if e["type"] == typ}
        b_by_name = {e["name"]: e for e in B.values()}
        seen_b = set()
        for i, x in A.items():
            y = B.get(i)
            if y is None:
                # удалён и создан заново с тем же именем — считаем тем же элементом
                y = b_by_name.get(x["name"])
                if y is None or y["id"] in A:
                    add("delete", typ, x["name"], a_id=i)
                    continue
            seen_b.add(y["id"])
            f = cmp_fields(x, y, ["hash", "category", "description", "static", "static_file", "source"])
            if typ == "plugin":
                f += cmp_fields(x, y, ["events", "disabled"])
            if x["name"] != y["name"]:
                f.append("name")
            if f:
                add("update", typ, y["name"], ["content" if z == "hash" else z for z in f],
                    note=(f"переименован: {x['name']} → {y['name']}" if x["name"] != y["name"] else None), a_id=i, b_id=y["id"])
        for i, y in B.items():
            if i not in seen_b:
                add("create", typ, y["name"], b_id=i)

    # --- TV ---
    A = {t["id"]: t for t in load(o.a, "tvs.json", [])}
    B = {t["id"]: t for t in load(o.b, "tvs.json", [])}
    for i, x in A.items():
        y = B.get(i)
        if y is None:
            add("delete", "tv", x["name"], a_id=i)
            continue
        f = cmp_fields(x, y, ["name", "caption", "description", "type", "elements", "default_text", "category", "input_properties", "output_properties"])
        if sorted(x.get("templates", [])) != sorted(y.get("templates", [])):
            f.append("templates")
        if f:
            add("update", "tv", y["name"], f, a_id=i, b_id=i)
    for i, y in B.items():
        if i not in A:
            add("create", "tv", y["name"], b_id=i)

    # --- ресурсы ---
    A = {r["id"]: r for r in load(o.a, "resources.json", [])}
    B = {r["id"]: r for r in load(o.b, "resources.json", [])}
    rkey = lambda r: f"{r.get('context_key')}:{r.get('uri') or ('#' + str(r['id']))}"
    for i, x in A.items():
        y = B.get(i)
        if y is None:
            add("delete", "resource", rkey(x), a_id=i)
            continue
        f = cmp_fields(x, y, ["parent", "pagetitle", "alias", "uri", "template", "class_key", "published", "deleted", "hidemenu", "isfolder", "menuindex"])
        if x.get("hash") != y.get("hash") and "content" not in f:
            f.append("content")
        if x.get("tvs") != y.get("tvs"):
            f.append("tvs")
        if f:
            note = f"uri: {x.get('uri')} → {y.get('uri')}" if x.get("uri") != y.get("uri") else None
            add("update", "resource", rkey(x), sorted(set(f)), note=note, a_id=i, b_id=i)
    for i, y in B.items():
        if i not in A:
            add("create", "resource", rkey(y), note=y.get("pagetitle"), b_id=i)

    ma, mb = load(o.a, "meta.json", {}), load(o.b, "meta.json", {})
    lines = [f"# Сравнение снимков\n", f"- A: `{o.a}` ({ma.get('created')}, {ma.get('site_url')}, MODX {ma.get('modx_version')})",
             f"- B: `{o.b}` ({mb.get('created')}, {mb.get('site_url')}, MODX {mb.get('modx_version')})", f"- Изменений: {len(changes)}\n"]
    if ma.get("modx_version") != mb.get("modx_version"):
        lines.append(f"**Версия MODX различается: {ma.get('modx_version')} → {mb.get('modx_version')}**\n")
    for typ in ("package", "setting", "category", "template", "tv", "chunk", "snippet", "plugin", "resource"):
        part = [c for c in changes if c["type"] == typ]
        if not part:
            continue
        lines.append(f"## {typ} ({len(part)})\n\n| op | key | поля | примечание |\n|---|---|---|---|")
        for c in part:
            lines.append(f"| {c['op']} | `{c['key']}` | {', '.join(c['fields'])} | {c['note'] or ''} |")
        lines.append("")
    text = "\n".join(lines)
    if o.out:
        with open(o.out, "w", encoding="utf-8") as fh:
            fh.write(text + "\n")
    else:
        print(text)
    if o.json:
        with open(o.json, "w", encoding="utf-8") as fh:
            json.dump(changes, fh, ensure_ascii=False, indent=2)
    print(f"Изменений: {len(changes)}", file=sys.stderr)
    return 0


if __name__ == "__main__":
    sys.exit(main())
