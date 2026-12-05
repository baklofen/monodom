#!/usr/bin/env python3
"""Анализ снимка MODX, снятого modx_inventory.php. Только чтение снимка.

Использование:
    python3 analyze.py <папка снимка> [--ownership docs/agents/ownership.yaml]

Пишет в папку снимка:
    usage.json  — кто кого вызывает, неиспользуемые элементы, id ресурсов в коде
    README.md   — сводка для людей и агентов
    risks.md    — что требует внимания (безопасность, Fenom, MODX 3, legacy)
Только стандартная библиотека Python.
"""
import argparse
import json
import os
import re
import sys
from collections import Counter, defaultdict

# --- шаблоны поиска ссылок в коде элементов ---
P = {
    "modx_chunk": re.compile(r"\[\[!?\$([\w\-.]+)"),
    "modx_snippet": re.compile(r"\[\[!?([A-Za-z_][\w\-.]*)(?=[?\]&\s`])"),
    "modx_field": re.compile(r"\[\[!?\*([\w\-.]+)"),
    "fenom_snippet": re.compile(r"""['"]!?([\w\-.]+)['"]\s*\|\s*snippet"""),
    "fenom_chunk_mod": re.compile(r"""['"]([\w\-.]+)['"]\s*\|\s*chunk"""),
    "php_snippet": re.compile(r"""(?:runSnippet|getSnippet)\(\s*['"]!?([\w\-.]+)['"]"""),
    "php_chunk": re.compile(r"""(?:getChunk|parseChunk)\(\s*['"]([\w\-.]+)['"]"""),
    "tpl_param_php": re.compile(r"""['"](?:tpl\w*|\w+Tpl|\w+_tpl)['"]\s*=>\s*['"]([\w\-.]+)['"]"""),
    "tpl_param_modx": re.compile(r"""&(?:tpl\w*|\w+Tpl|\w+_tpl)=`([\w\-.]+)`"""),
    "file_include": re.compile(r"""\{\s*(?:include|extends)\s+['"]file:([^'"]+)['"]"""),
    "at_file": re.compile(r"""@FILE[:\s]+([^\s'"`]+)"""),
    "fenom_tv": re.compile(r"""\|\s*resource\s*:\s*['"]([\w\-.]+)['"]"""),
    "include_tvs": re.compile(r"""includeTVs['"]?\s*(?:=>|=)\s*['"`]([\w\-., ]+)['"`]"""),
}
ID_PATTERNS = [
    re.compile(r"\[\[~(\d+)"),
    re.compile(r"\b(\d+)\s*\|\s*url\b"),
    re.compile(r"""(?:parents|resources|startId|id)['"]?\s*(?:=>|=)\s*['"`]?(\d{1,6})\b"""),
    re.compile(r"makeUrl\(\s*(\d+)"),
]
RESERVED_MODX = {"++", "*", "$", "+", "%", "~", "#", "-"}
DANGER = re.compile(r"\b(eval|assert|shell_exec|exec|system|passthru|proc_open|popen|base64_decode|gzinflate|str_rot13|create_function)\s*\(")
RAW_SQL = re.compile(r"""->(?:query|exec)\(\s*["'][^"']*["']\s*\.\s*\$_(?:GET|POST|REQUEST|COOKIE)""")
HEAVY_EVENTS = {"OnWebPagePrerender", "OnHandleRequest", "OnLoadWebDocument", "OnPageNotFound", "OnWebPageInit", "OnMODXInit"}
# признаки кода под MODX 2, которые стоит проверить при переходе на 3
M3 = [
    (re.compile(r"""getObject\(\s*['"]mod\w+['"]|getCollection\(\s*['"]mod\w+['"]|newObject\(\s*['"]mod\w+['"]|newQuery\(\s*['"]mod\w+['"]"""), "имена классов строкой без namespace ('modResource')"),
    (re.compile(r"getService\("), "$modx->getService() — в MODX 3 сервисы через $modx->services"),
    (re.compile(r"loadClass\("), "$modx->loadClass()"),
    (re.compile(r"\bmodProcessor\b|\bmodObjectGetListProcessor\b|\bmodObject\w*Processor\b"), "классы процессоров MODX 2"),
    (re.compile(r"runProcessor\("), "runProcessor() — пути процессоров в MODX 3 другие"),
    (re.compile(r"(?<![\\\w])xPDO::"), "xPDO:: без namespace (в MODX 3 \\xPDO\\xPDO)"),
    (re.compile(r"model/modx/|MODX_CORE_PATH\s*\.\s*['\"]model/"), "пути core/model/modx"),
    (re.compile(r"addPackage\("), "addPackage() — в MODX 3 часто через namespace и bootstrap"),
]


def load(path, default=None):
    try:
        with open(path, encoding="utf-8") as fh:
            return json.load(fh)
    except FileNotFoundError:
        return default


def read_ownership(path):
    """Простое чтение ownership.yaml: {тип: {имя: owner}}. PyYAML, если есть, иначе регэкспы."""
    if not path or not os.path.isfile(path):
        return {}
    try:
        import yaml  # noqa
        data = yaml.safe_load(open(path, encoding="utf-8")) or {}
        return {k: {n: (v or {}).get("owner") for n, v in (data.get(k) or {}).items()} for k in data}
    except Exception:
        res, cur = {}, None
        for line in open(path, encoding="utf-8"):
            m = re.match(r"^(\w+):", line)
            if m:
                cur = m.group(1)
                res[cur] = {}
                continue
            m = re.match(r"""^\s{2}["']?(.+?)["']?\s*:\s*\{.*owner:\s*([\w\-]+)""", line)
            if m and cur:
                res[cur][m.group(1)] = m.group(2)
        return res


def classify(el, packages):
    sf = (el.get("static_file") or "").replace("\\", "/")
    m = re.search(r"components/([\w\-]+)/", sf)
    if m:
        return "package:" + m.group(1)
    top = (el.get("category") or "").split("/")[0]
    norm = lambda s: re.sub(r"[^a-z0-9]", "", s.lower())
    for p in packages:
        if top and norm(top) and norm(top) == norm(p):
            return "package:" + p
    return "custom"


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("snapshot")
    ap.add_argument("--ownership")
    a = ap.parse_args()
    d = a.snapshot
    meta = load(os.path.join(d, "meta.json"))
    if not meta:
        print("Нет meta.json — это не снимок modx_inventory.php")
        return 1
    system = load(os.path.join(d, "system.json"), {})
    elements = load(os.path.join(d, "elements.json"), [])
    tvs = load(os.path.join(d, "tvs.json"), [])
    resources = load(os.path.join(d, "resources.json"), [])
    own = read_ownership(a.ownership)
    own_key = {"template": "templates", "chunk": "chunks", "snippet": "snippets", "plugin": "plugins"}

    packages = sorted({p.get("package_name") for p in system.get("packages", []) if p.get("installed")} - {None})
    names = defaultdict(set)
    for e in elements:
        names[e["type"]].add(e["name"])
    tv_names = {t["name"] for t in tvs}

    uses = defaultdict(lambda: defaultdict(set))   # (type:name) -> kind -> {targets}
    ids_in_code = defaultdict(set)
    risks = defaultdict(list)
    m3 = defaultdict(set)
    fenom_risk = {}

    for e in elements:
        key = f"{e['type']}:{e['name']}"
        e["class"] = classify(e, packages)
        owner = own.get(own_key[e["type"]], {}).get(e["name"])
        e["owner"] = owner or ("package" if e["class"].startswith("package") else "legacy")
        code = ""
        if e.get("dump"):
            try:
                code = open(os.path.join(d, e["dump"]), encoding="utf-8", errors="replace").read()
            except FileNotFoundError:
                pass
        if not code:
            continue
        for kind, rx in P.items():
            for m in rx.finditer(code):
                for v in re.split(r"\s*,\s*", m.group(1)):
                    if v and v not in RESERVED_MODX:
                        uses[key][kind].add(v)
        for rx in ID_PATTERNS:
            for m in rx.finditer(code):
                if int(m.group(1)) > 0:
                    ids_in_code[key].add(int(m.group(1)))
        if e["class"] != "custom":
            continue
        if e["type"] in ("snippet", "plugin"):
            for m in DANGER.finditer(code):
                risks["security"].append(f"{key}: {m.group(1)}() — проверить, нет ли вредоносного кода")
            if RAW_SQL.search(code):
                risks["security"].append(f"{key}: SQL склеивается с $_GET/$_POST")
            if meta.get("modx_major") == 2:
                for rx, label in M3:
                    if rx.search(code):
                        m3[key].add(label)
        if e["type"] == "plugin":
            heavy = [ev["event"] for ev in e.get("events", []) if ev["event"] in HEAVY_EVENTS]
            if heavy and not e.get("disabled"):
                risks["performance"].append(f"{key}: выполняется на каждой странице ({', '.join(heavy)})")
        if e["type"] in ("template", "chunk"):
            stripped = re.sub(r"\{ignore\}.*?\{/ignore\}", "", code, flags=re.S)
            hits = [m.start() for m in re.finditer(r"\{(?=[^\s])", stripped)]
            if hits:
                fenom_risk[key] = len(hits)

    # что используется
    used = defaultdict(set)
    for src, kinds in uses.items():
        for kind, targets in kinds.items():
            for t in targets:
                if kind in ("modx_chunk", "fenom_chunk_mod", "php_chunk", "tpl_param_php", "tpl_param_modx"):
                    used["chunk"].add(t)
                elif kind in ("modx_snippet", "fenom_snippet", "php_snippet"):
                    used["snippet"].add(t)
                elif kind in ("modx_field", "fenom_tv", "include_tvs"):
                    used["tv"].add(t)
    tpl_count = Counter(r.get("template") for r in resources if not r.get("deleted"))
    custom_elements = [e for e in elements if e["class"] == "custom"]
    custom = defaultdict(set)
    for e in custom_elements:
        custom[e["type"]].add(e["name"])
    unused = {
        "template": sorted(n for n in custom["template"] if not tpl_count.get(n)),
        "chunk": sorted(n for n in custom["chunk"] if n not in used["chunk"]),
        "snippet": sorted(n for n in custom["snippet"] if n not in used["snippet"]),
        "tv": sorted(n for n in tv_names if n not in used["tv"]),
    }
    missing = {
        "chunk": sorted(used["chunk"] - names["chunk"]),
        "snippet": sorted(used["snippet"] - names["snippet"]),
    }

    usage = {
        "uses": {k: {kind: sorted(v) for kind, v in kinds.items()} for k, kinds in uses.items()},
        "unused_custom": unused,
        "referenced_but_missing": missing,
        "resource_ids_in_code": {k: sorted(v) for k, v in ids_in_code.items()},
        "templates_resource_count": dict(tpl_count),
        "elements": [{k: e.get(k) for k in ("type", "id", "name", "category", "class", "owner", "static", "static_file")} for e in elements],
    }
    with open(os.path.join(d, "usage.json"), "w", encoding="utf-8") as fh:
        json.dump(usage, fh, ensure_ascii=False, indent=2)

    # ---- README.md ----
    settings_changed = [s for s in system.get("settings", []) if s.get("editedon")]
    out = []
    w = out.append
    w(f"# Снимок сайта MODX\n")
    w(f"- Снят: {meta.get('created')}\n- MODX: {meta.get('modx_version')} (ветка {meta.get('modx_major')}), PHP {meta.get('php')}")
    w(f"- site_url: {meta.get('site_url')}\n- Код элементов в снимке: {'да' if meta.get('with_code') else 'нет'}\n")
    w("## Пакеты\n\n| Пакет | Версия | Установлен |\n|---|---|---|")
    for p in system.get("packages", []):
        w(f"| {p.get('package_name')} | {p.get('version')} | {p.get('installed') or 'нет'} |")
    w("\n## Контексты\n")
    for c in system.get("contexts", []):
        w(f"- {c['key']} — {c.get('name') or ''}")
    w(f"\n## Изменённые системные настройки ({len(settings_changed)})\n")
    w("Настройки, у которых есть дата изменения (меняли после установки).\n\n| Ключ | Значение | namespace |\n|---|---|---|")
    for s in settings_changed:
        val = str(s.get("value"))
        val = val if len(val) < 60 else val[:57] + "…"
        w(f"| {s['key']} | `{val}` | {s.get('namespace')} |")
    w("\n## Элементы\n\n| Тип | Всего | Пакетов | Своих | из них legacy |\n|---|---|---|---|---|")
    for t in ("template", "chunk", "snippet", "plugin"):
        all_t = [e for e in elements if e["type"] == t]
        cu = [e for e in all_t if e["class"] == "custom"]
        w(f"| {t} | {len(all_t)} | {len(all_t) - len(cu)} | {len(cu)} | {sum(1 for e in cu if e['owner'] == 'legacy')} |")
    w(f"\nTV: {len(tvs)}. Ресурсов: {len(resources)} (в корзине: {sum(1 for r in resources if r.get('deleted'))}).\n")
    w("## Шаблоны и число ресурсов\n\n| Шаблон | Ресурсов | Статичный | Владелец |\n|---|---|---|---|")
    for e in sorted((e for e in elements if e["type"] == "template"), key=lambda e: -tpl_count.get(e["name"], 0)):
        w(f"| {e['name']} | {tpl_count.get(e['name'], 0)} | {'да' if e.get('static') else 'нет'} | {e['owner']} |")
    w("\n## Дерево разделов (ресурсы с дочерними)\n")
    children = Counter(r["parent"] for r in resources)
    for r in resources:
        if children.get(r["id"]) and not r.get("deleted"):
            w(f"- [{r['id']}] {r['pagetitle']} — `{r.get('uri')}` [{r.get('template')}], дочерних: {children[r['id']]}")
    with open(os.path.join(d, "README.md"), "w", encoding="utf-8") as fh:
        fh.write("\n".join(out) + "\n")

    # ---- risks.md ----
    r = ["# Что требует внимания\n", "Автоматический разбор: это кандидаты на проверку, а не вердикты.\n"]
    r.append(f"## Безопасность ({len(risks['security'])})\n")
    r += [f"- {x}" for x in risks["security"]] or ["- нет находок"]
    r.append(f"\n## Производительность ({len(risks['performance'])})\n")
    r += [f"- {x}" for x in risks["performance"]] or ["- нет находок"]
    r.append(f"\n## Ссылки на несуществующие элементы\n")
    r += [f"- {t}: {', '.join(v)}" for t, v in missing.items() if v] or ["- нет"]
    r.append("\n## Неиспользуемые свои элементы (по поиску в коде; проверь вызовы из контента и пакетов)\n")
    r += [f"- {t}: {', '.join(v)}" for t, v in unused.items() if v] or ["- нет"]
    r.append(f"\n## id ресурсов в коде ({len(ids_in_code)} элементов)\n")
    r += [f"- {k}: {', '.join(map(str, sorted(v)))}" for k, v in sorted(ids_in_code.items())] or ["- нет"]
    r.append(f"\n## Риск для Fenom: «{{» без пробела в своих шаблонах и чанках ({len(fenom_risk)})\n")
    r.append("Если включить pdotools_fenom_parser, эти места Fenom попытается разобрать как теги.\n")
    r += [f"- {k}: {n}" for k, n in sorted(fenom_risk.items(), key=lambda x: -x[1])] or ["- нет"]
    if meta.get("modx_major") == 2:
        r.append(f"\n## Код, который стоит проверить при переходе на MODX 3 ({len(m3)})\n")
        r += [f"- {k}: {'; '.join(sorted(v))}" for k, v in sorted(m3.items())] or ["- нет находок"]
    legacy = [e for e in custom_elements if e["owner"] == "legacy"]
    r.append(f"\n## Legacy: свои элементы без владельца ({len(legacy)})\n")
    r += [f"- {e['type']}: {e['name']}{' (статичный: ' + e['static_file'] + ')' if e.get('static') else ''}" for e in legacy] or ["- нет"]
    with open(os.path.join(d, "risks.md"), "w", encoding="utf-8") as fh:
        fh.write("\n".join(r) + "\n")

    print(f"Готово: {d}/README.md, risks.md, usage.json")
    print(f"Безопасность: {len(risks['security'])}, legacy: {len(legacy)}, риск Fenom: {len(fenom_risk)}" +
          (f", к проверке для MODX 3: {len(m3)}" if meta.get("modx_major") == 2 else ""))
    return 0


if __name__ == "__main__":
    sys.exit(main())
