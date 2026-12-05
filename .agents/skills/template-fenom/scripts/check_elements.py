#!/usr/bin/env python3
"""Проверка файловых элементов MODX (Fenom) для скилла template-fenom.

Использование:
    python3 check_elements.py <путь к core/elements> [--modx-templates modx.json] [--structure structure.yaml]
                              [--ownership ownership.yaml] [--legacy-dir legacy]

Что проверяет:
  * все ссылки {include 'file:...'}, {extends 'file:...'}, @FILE ... ведут на существующие файлы;
  * MODX-теги [[...]] в .tpl (их нужно обосновать);
  * {$.php...} (работает только при pdotools_fenom_php = true);
  * фигурные скобки в <script>/<style> вне {ignore} (Fenom может принять их за теги);
  * сверка с шаблонами MODX, если передан JSON-список шаблонов, выгруженных через MCP:
      [{"id": 1, "templatename": "Home - Page", "content": "{include 'file:templates/home/home_page.tpl'}"}, ...]
  * сверка с structure.yaml (по полю name шаблонов), если передан файл;
  * с --ownership: строгая проверка (одна строка include) только для шаблонов, чей владелец
    template-fenom и которые не legacy; остальные шаблоны MODX показываются как legacy и не считаются ошибкой.
Папка legacy (по умолчанию <элементы>/legacy) — дословно перенесённые старые элементы с MODX-тегами:
их не проверяют на MODX-теги и фигурные скобки, и они не считаются точками входа.

Только стандартная библиотека Python; ничего не изменяет, только читает и печатает отчёт.
Код выхода: 0 — ошибок нет (предупреждения возможны), 1 — есть ошибки.
"""
import argparse
import json
import os
import re
import sys

REF_RE = re.compile(r"""\{\s*(include|extends)\s+['"]file:([^'"]+)['"]""")
FILE_RE = re.compile(r"""@FILE\s+([^'"\s]+)""")
MODX_TAG_RE = re.compile(r"\[\[[^\]]*\]\]")
PHP_RE = re.compile(r"\{\$\.php\.")
SCRIPT_RE = re.compile(r"<(script|style)\b[^>]*>(.*?)</\1>", re.S | re.I)
IGNORE_RE = re.compile(r"\{ignore\}.*?\{/ignore\}", re.S)
# Fenom считает тегом "{" без пробела после, кроме "{{"? — проверяем просто "{" + непробельный символ,
# не являющийся началом корректного Fenom-тега внутри скрипта.
FENOM_LIKE_RE = re.compile(r"\{(?![\s*])(?!\$|/|if|else|elseif|foreach|set|include|ignore|var|'|\")")
INCLUDE_LINE_RE = re.compile(r"""^\s*\{\s*include\s+['"]file:([^'"]+)['"]\s*\}\s*$""")


def rel(path, base):
    return os.path.relpath(path, base).replace(os.sep, "/")


def scan(elements):
    files = {}
    for root, _, names in os.walk(elements):
        for n in names:
            if n.endswith(".tpl"):
                p = os.path.join(root, n)
                with open(p, encoding="utf-8", errors="replace") as fh:
                    files[rel(p, elements)] = fh.read()
    return files


def line_of(text, pos):
    return text.count("\n", 0, pos) + 1


def read_ownership(path):
    """templates из ownership.yaml: {имя: {"owner": ..., "legacy": bool, "file": ...}}."""
    try:
        import yaml
        data = yaml.safe_load(open(path, encoding="utf-8")) or {}
        return {str(k): (v or {}) for k, v in (data.get("templates") or {}).items()}
    except ImportError:
        res, cur = {}, None
        for line in open(path, encoding="utf-8"):
            m = re.match(r"^(\w+):", line)
            if m:
                cur = m.group(1)
                continue
            m = re.match(r"""^\s{2}["']?(.+?)["']?\s*:\s*\{(.*)\}""", line)
            if m and cur == "templates":
                body = m.group(2)
                owner = re.search(r"owner:\s*([\w\-]+)", body)
                res[m.group(1)] = {"owner": owner.group(1) if owner else None,
                                   "legacy": bool(re.search(r"legacy:\s*true", body))}
        return res


def load_structure_names(path):
    """Грубое чтение structure.yaml без PyYAML: имена шаблонов из секции templates."""
    names, keys = [], []
    in_templates = False
    with open(path, encoding="utf-8") as fh:
        for raw in fh:
            line = raw.rstrip("\n")
            if re.match(r"^templates:\s*$", line):
                in_templates = True
                continue
            if in_templates and re.match(r"^\S", line):
                in_templates = False
            if in_templates:
                m = re.match(r"^  - key:\s*(\S+)", line)
                if m:
                    keys.append(m.group(1).strip("'\""))
                m = re.match(r"^    name:\s*['\"]?(.+?)['\"]?\s*$", line)
                if m:
                    names.append(m.group(1))
    return list(zip(keys, names)) if len(keys) == len(names) else [(k, None) for k in keys]


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("elements")
    ap.add_argument("--modx-templates")
    ap.add_argument("--structure")
    ap.add_argument("--ownership")
    ap.add_argument("--legacy-dir", default="legacy")
    a = ap.parse_args()
    own = read_ownership(a.ownership) if a.ownership else None
    legacy_prefix = a.legacy_dir.strip("/") + "/"

    elements = os.path.abspath(a.elements)
    if not os.path.isdir(elements):
        print(f"Папка не найдена: {elements}")
        return 1
    files = scan(elements)
    errors, warnings = [], []
    referenced = set()

    for f, text in sorted(files.items()):
        is_legacy = f.startswith(legacy_prefix)
        for m in REF_RE.finditer(text):
            target = m.group(2)
            referenced.add(target)
            if target not in files:
                errors.append(f"{f}:{line_of(text, m.start())}: {m.group(1)} ведёт на несуществующий файл {target}")
        for m in FILE_RE.finditer(text):
            target = m.group(1)
            if target.startswith("/"):
                warnings.append(f"{f}:{line_of(text, m.start())}: @FILE с ведущим '/' ({target}) — пиши путь относительно core/elements без слеша")
                target = target.lstrip("/")
            referenced.add(target)
            if target not in files:
                errors.append(f"{f}:{line_of(text, m.start())}: @FILE ведёт на несуществующий файл {target}")
        if is_legacy:
            continue  # legacy переносится дословно: MODX-теги и скобки в нём ожидаемы
        for m in MODX_TAG_RE.finditer(text):
            warnings.append(f"{f}:{line_of(text, m.start())}: MODX-тег {m.group(0)[:60]} — нужен ли он? Если да, обоснуй в комментарии и в отчёте")
        for m in PHP_RE.finditer(text):
            warnings.append(f"{f}:{line_of(text, m.start())}: {{$.php...}} работает только при pdotools_fenom_php = true; лучше модификатор")
        for sm in SCRIPT_RE.finditer(text):
            body = IGNORE_RE.sub("", sm.group(2))
            if FENOM_LIKE_RE.search(body):
                warnings.append(f"{f}:{line_of(text, sm.start())}: в <{sm.group(1)}> есть '{{' без пробела — оберни код в {{ignore}}...{{/ignore}} или вынеси в файл")

    print(f"# Проверка файловых элементов\n\nПапка: {elements}\nФайлов .tpl: {len(files)}\n")

    if a.modx_templates:
        with open(a.modx_templates, encoding="utf-8") as fh:
            modx = json.load(fh)
        used_files = set()
        print("## Сверка с MODX\n")
        print("| id | Шаблон MODX | Файл | Состояние |\n|---|---|---|---|")
        for t in modx:
            content = (t.get("content") or "").strip()
            if own is not None:
                rec = own.get(t.get("templatename"))
                if not rec or rec.get("owner") != "template-fenom":
                    print(f"| {t.get('id')} | {t.get('templatename')} | — | legacy (нет владельца), не проверяется |")
                    continue
                if rec.get("legacy"):
                    print(f"| {t.get('id')} | {t.get('templatename')} | {rec.get('file', '—')} | забран дословно (legacy), статичный |")
                    continue
            m = INCLUDE_LINE_RE.match(content)
            if m:
                path = m.group(1)
                used_files.add(path)
                state = "ok" if path in files else "ФАЙЛА НЕТ ЛОКАЛЬНО"
                if path not in files:
                    errors.append(f"MODX шаблон id {t.get('id')} «{t.get('templatename')}» ссылается на {path}, файла нет")
            else:
                path = "—"
                state = "содержимое не одна строка include (правили в админке или статичный)"
                errors.append(f"MODX шаблон id {t.get('id')} «{t.get('templatename')}»: {state}")
            print(f"| {t.get('id')} | {t.get('templatename')} | {path} | {state} |")
        # точки входа: файлы templates/**, которые никто не подключает и не наследует
        entries = sorted(f for f in files if f.startswith("templates/") and f not in referenced)
        orphan = [f for f in entries if f not in used_files]
        if orphan:
            print("\n### Локальные файлы-шаблоны, которых нет в MODX\n")
            for f in orphan:
                print(f"- {f}")
                errors.append(f"Файл {f} похож на шаблон-точку входа, но в MODX нет шаблона с ним")
        print()

    if a.structure:
        pairs = load_structure_names(a.structure)
        print("## Шаблоны в structure.yaml\n")
        for key, name in pairs:
            print(f"- {key}: {name or '?'}")
        if a.modx_templates:
            modx_names = {t.get("templatename") for t in modx}
            struct_names = {n for _, n in pairs if n}
            for n in sorted(modx_names - struct_names):
                warnings.append(f"Шаблон MODX «{n}» не описан в structure.yaml — вопрос архитектору/разработчику")
        print()

    print("## Ошибки\n")
    print("\n".join(f"- {e}" for e in errors) or "- нет")
    print("\n## Предупреждения\n")
    print("\n".join(f"- {w}" for w in warnings) or "- нет")
    return 1 if errors else 0


if __name__ == "__main__":
    sys.exit(main())
