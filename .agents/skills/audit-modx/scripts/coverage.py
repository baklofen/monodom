#!/usr/bin/env python3
"""Сверка: все ли изменения на dev записаны в задачах. Только чтение.

Использование:
    python3 coverage.py <diff.json base→dev> <папка задач> [--tasks id1,id2] [--dev-only dev-only.txt] [--out файл.md]

diff.json — результат `diff.py base dev --json`. Из задач берутся блоки yaml
в разделе «Изменения для деплоя» (формат PROTOCOL.md, раздел 5).
По умолчанию учитываются задачи в статусе done без заполненного release.

Результат:
  * изменения на dev, которых нет ни в одной задаче (неучтённые — их не будет на prod);
  * записи в задачах, которых не видно на dev (не применены или ключ записан неверно).
"""
import argparse
import json
import os
import re
import sys

FRONT = re.compile(r"^---\s*\n(.*?)\n---\s*\n", re.S)
SECTION = re.compile(r"^##\s+Изменения для деплоя\s*$(.*?)(?=^##\s|\Z)", re.S | re.M)
FENCE = re.compile(r"```(?:ya?ml)?\s*\n(.*?)```", re.S)


def parse_front(text):
    m = FRONT.match(text)
    res = {}
    if m:
        for line in m.group(1).splitlines():
            if ":" in line and not line.startswith(" "):
                k, v = line.split(":", 1)
                res[k.strip()] = v.split("#", 1)[0].strip()
    return res


def parse_changes(block):
    try:
        import yaml
        data = yaml.safe_load(block) or {}
        return [{"op": c.get("op"), "type": c.get("type"), "key": str(c.get("key"))} for c in data.get("changes", []) or []]
    except ImportError:
        pass
    items, cur = [], None
    for line in block.splitlines():
        m = re.match(r"^\s*-\s+op:\s*(\w+)", line)
        if m:
            cur = {"op": m.group(1), "type": None, "key": None}
            items.append(cur)
            continue
        m = re.match(r"""^\s+(type|key):\s*["']?(.*?)["']?\s*$""", line)
        if m and cur is not None:
            cur[m.group(1)] = m.group(2)
    return items


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("diff")
    ap.add_argument("tasks_dir")
    ap.add_argument("--tasks", help="только эти id через запятую")
    ap.add_argument("--dev-only", help="файл со списком «тип:ключ» изменений только для dev; * в конце — префикс")
    ap.add_argument("--out")
    o = ap.parse_args()
    dev_only = []
    if o.dev_only and os.path.isfile(o.dev_only):
        dev_only = [l.split("#", 1)[0].strip() for l in open(o.dev_only, encoding="utf-8")]
        dev_only = [l for l in dev_only if l]

    def is_dev_only(c):
        k = f"{c['type']}:{c['key']}"
        return any(k == p or (p.endswith("*") and k.startswith(p[:-1])) for p in dev_only)
    diff = json.load(open(o.diff, encoding="utf-8"))
    only = set(o.tasks.split(",")) if o.tasks else None

    recorded = {}
    for name in sorted(os.listdir(o.tasks_dir)):
        if not name.endswith(".md") or name.startswith("_"):
            continue
        text = open(os.path.join(o.tasks_dir, name), encoding="utf-8").read()
        front = parse_front(text)
        tid = front.get("id") or name[:-3]
        if only is not None:
            if tid not in only:
                continue
        elif front.get("status") != "done" or front.get("release"):
            continue
        blocks = []
        sec = SECTION.search(text)
        if sec:
            blocks += FENCE.findall(sec.group(1))
        extra = os.path.join(o.tasks_dir, f"{tid}.changes.yaml")
        if os.path.isfile(extra):  # большие партии записей выносятся в отдельный файл
            blocks.append(open(extra, encoding="utf-8").read())
        for block in blocks:
            for c in parse_changes(block):
                recorded.setdefault((c["type"], c["key"]), []).append(tid)

    seen = {(c["type"], c["key"]) for c in diff}
    # в diff изменения элементов-ресурсов TV-значений лежат в resource; tv_template — в tv
    alias = {"tv_template": "tv", "tv_value": "resource", "file": None}
    skipped = [c for c in diff if is_dev_only(c)]
    uncovered = [c for c in diff if (c["type"], c["key"]) not in recorded and not is_dev_only(c)]
    missing = []
    for (t, k), tids in recorded.items():
        t2 = alias.get(t, t)
        if t2 is None:
            continue
        if (t2, k) not in seen:
            missing.append({"type": t, "key": k, "tasks": tids})

    out = ["# Полнота записей в задачах\n", f"Изменений на dev: {len(diff)}. Записей в задачах: {len(recorded)}.\n",
           f"## Неучтённые изменения на dev ({len(uncovered)})\n",
           "Их нет ни в одной задаче: на prod они не попадут. Нужно решение: дописать в задачу или признать изменением только для dev.\n"]
    out += [f"- {c['op']} {c['type']} `{c['key']}` {('— ' + c['note']) if c.get('note') else ''}" for c in uncovered] or ["- нет"]
    out += [f"\n## Только для dev, пропущено по списку ({len(skipped)})\n"]
    out += [f"- {c['type']} `{c['key']}`" for c in skipped] or ["- нет"]
    out += [f"\n## Записано в задачах, но не видно на dev ({len(missing)})\n",
            "Изменение не применено на dev или ключ записан не так, как в снимке.\n"]
    out += [f"- {m['type']} `{m['key']}` — задачи: {', '.join(m['tasks'])}" for m in missing] or ["- нет"]
    text = "\n".join(out) + "\n"
    if o.out:
        open(o.out, "w", encoding="utf-8").write(text)
    print(text)
    return 1 if uncovered or missing else 0


if __name__ == "__main__":
    sys.exit(main())
