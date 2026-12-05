#!/usr/bin/env python3
"""Собирает агентов для OpenCode, Claude Code и Codex из .agents/agents/.

Источник: .agents/agents/<имя>.md (frontmatter + роль) и .agents/agents/models.toml.
Результат (не править руками — перезапишется):
  .opencode/agents/<имя>.md   — OpenCode: модель, права по зонам, режим primary/subagent
  .claude/agents/<имя>.md     — Claude Code: модель, предзагрузка скиллов
  .codex/agents/<имя>.toml    — Codex: модель и усилие (права Codex задаёт родительская сессия)
  .claude/skills -> ../.agents/skills (ссылка, если папки ещё нет)

Состав команды — строка `Состав: lite | full` в AGENTS.md (или --team). В lite агенты с полем `lite: <агент>`
сливаются в указанного агента: его скиллы и зона записи объединяются, описание берётся из `lite_description`.

Запуск из корня проекта: python3 .agents/kit/build-agents.py [--team lite|full] [--profile openrouter|direct] [--only opencode,claude,codex]
"""
import argparse
import os
import re
import sys
import tomllib

ROOT = os.getcwd()
SRC = os.path.join(ROOT, ".agents", "agents")
MARK = "СГЕНЕРИРОВАНО .agents/kit/build-agents.py"

COMMON_SHELL_DENY = ["docker compose down -v*", "docker-compose down -v*", "cat .env*", "cat */.env*",
                     # несколько проектов на машине (PROTOCOL.md, раздел 15): не задевать чужие стеки
                     "docker system prune*", "docker volume prune*", "docker network prune*",
                     "docker container prune*", "docker image prune*", "docker volume rm *", "docker network rm *",
                     "docker stop *", "docker kill *", "docker rm *", "docker restart *",
                     "docker compose -p *", "docker compose --project-name *"]
COMMON_SHELL_ASK = ["sudo *", "apt *", "apt-get *", "npm -g *", "npm install -g *", "npm i -g *",
                    "git commit*", "git push*", "rm -rf *", "docker compose build*", "docker-compose build*",
                    "docker compose down*", "docker-compose down*"]
REMOTE_CMDS = ["ssh *", "scp *", "rsync *", "sftp *", "lftp *"]
ENV_READ_DENY = [".env", ".env.*", "**/.env", "**/.env.*"]
# Общая область «не читать» (PROTOCOL.md, раздел 10) — для всех агентов. В OpenCode действует на read;
# grep и glob проверяют шаблон, а не путь, поэтому для них это правило текста.
COMMON_READ_DENY = ["site/core/src/*", "site/core/model/*", "site/core/vendor/*", "site/core/cache/*",
                    "site/core/packages/*", "site/core/lexicon/*", "site/core/docs/*", "site/core/config/*",
                    "site/manager/*", "site/connectors/*", "site/setup/*", "site/assets/components/*",
                    "site/assets/templates/*", "*/node_modules/*", "node_modules/*", ".git/*", "backups/*",
                    "tmp/*", "infra/*", ".agents/archive/*", "GUIDE.md"]


def parse_agent(path):
    text = open(path, encoding="utf-8").read()
    if not text.startswith("---\n"):
        sys.exit(f"{path}: нет frontmatter")
    end = text.index("\n---\n", 4)
    meta = {}
    for line in text[4:end].splitlines():
        if not line.strip() or line.lstrip().startswith("#"):
            continue
        key, _, val = line.partition(":")
        val = val.strip()
        if val.startswith("[") and val.endswith("]"):
            val = [v.strip() for v in val[1:-1].split(",") if v.strip()]
        meta[key.strip()] = val
    meta["body"] = text[end + 5:].strip() + "\n"
    for k in ("name", "description", "mode"):
        if not meta.get(k):
            sys.exit(f"{path}: нет поля {k}")
    meta.setdefault("skills", [])
    meta.setdefault("edit", [])
    meta.setdefault("subagents", [])
    meta.setdefault("shell_ask", [])
    meta.setdefault("read_deny", [])
    meta.setdefault("remote", "deny")
    meta["roles"] = [meta["body"]]
    return meta


def read_team():
    path = os.path.join(ROOT, "AGENTS.md")
    if os.path.isfile(path):
        m = re.search(r"^Состав:\s*(lite|full)\b", open(path, encoding="utf-8").read(), re.M)
        if m:
            return m.group(1)
    return "full"


def merge_team(agents, team):
    by_name = {a["name"]: a for a in agents}
    if team != "lite":
        return agents
    for a in agents:
        target = a.get("lite")
        if not target:
            continue
        if target not in by_name:
            sys.exit(f"{a['name']}: lite-цель {target} не найдена")
        t = by_name[target]
        t["skills"] += [x for x in a["skills"] if x not in t["skills"]]
        t["edit"] += [x for x in a["edit"] if x not in t["edit"]]
        t["roles"] += a["roles"]
        t["read_deny"] = [x for x in t["read_deny"] if x in a["read_deny"]]  # запрет — только общий для всех слитых
        if a["remote"] != "deny":
            t["remote"] = a["remote"]
    for a in agents:
        if a.get("lite_description"):
            a["description"] = a["lite_description"]
    kept = [a for a in agents if not a.get("lite")]
    names = {a["name"] for a in kept}
    for a in kept:
        a["subagents"] = [x for x in a["subagents"] if x in names]
    return kept


def team_text(agents, team):
    lines = [f"## Команда (состав `{team}`)", "", "| Агент | Скиллы (`to:` задачи) | Зона |", "|---|---|---|"]
    for a in agents:
        if a["mode"] == "primary":
            continue
        lines.append(f"| `{a['name']}` | " + ", ".join(f"`{x}`" for x in a["skills"]) + f" | {a['description']} |")
    lines.append("")
    lines.append("Задачу со скиллом из таблицы отдавай агенту этой строки.")
    return "\n".join(lines)


def images_text(images, when):
    rows = [f"- {k} — {when[k]}: `{v}`" if when.get(k) else f"- {k}: `{v}`" for k, v in images.items()]
    return ("\n\n## Модели изображений\n\n`generate_image`, параметр `model` — по назначению картинки (скилл `media-modx`); "
            "назначение неочевидно — в списке для человека дай два варианта:\n" + "\n".join(rows) + "\n")


def body_text(a, agents, team, images=None, when=None):
    if a["mode"] == "primary":
        return a["body"].replace("{{TEAM}}", team_text(agents, team))
    skills = ", ".join(f"`{x}`" for x in a["skills"])
    head = (f"Ты — {a['description']}\n\n"
            f"Скиллы: {skills}. Загрузи только скилл текущей задачи (по её `to:`) и следуй ему.\n"
            "`AGENTS.md` уже в контексте (если нет — прочитай один раз). Задача — из запроса родителя или "
            "`docs/agents/tasks/_INDEX.md` (`to:` — твой скилл, `depends_on` выполнены). Протокол "
            "`docs/agents/PROTOCOL.md` — только разделы, на которые ссылается скилл.\n\n"
            "## Роли\n\n" + "\n".join("- " + r.strip().replace("\n", " ") for r in a["roles"]) + "\n\n"
            "Итог родителю коротко: что сделано, файлы, как проверено, изменения для деплоя, вопросы к человеку.\n")
    if images and "media-modx" in a["skills"]:
        head += images_text(images, when or {})
    return head


def zone_text(a, enforced):
    lines = ["## Зона записи", ""]
    lines.append("Писать можно только сюда" + (" (остальное запрещено настройками агента):" if enforced
                 else " — настройки этого клиента запись не ограничивают, соблюдай зону сам:"))
    lines += [f"- `{p}`" for p in a["edit"]]
    lines.append("")
    lines.append("Вне зоны — задача владельцу. Секреты (`.env*`) не читать и не выводить.")
    lines.append("")
    lines.append("## Зона чтения")
    lines.append("")
    lines.append("Не читать и не искать (grep, glob, find) — общая область протокола (раздел 10)"
                 + (" и ещё:" if a["read_deny"] else "."))
    lines += [f"- `{p}`" for p in a["read_deny"]]
    lines.append("")
    lines.append("Нет доступа на чтение или файл вне зоны — значит, это не твоя зона: не обходи через shell "
                 "(`cat`, `grep -r`), а спроси родителя или поставь задачу владельцу.")
    if a["remote"] == "deny":
        lines.append("Команды на серверы (ssh, scp, rsync) — не твоя зона.")
    else:
        lines.append("Команды на серверы (ssh, scp, rsync) — только после явного «да» человека.")
    return "\n".join(lines) + "\n"


def q(s):
    return '"' + str(s).replace("\\", "\\\\").replace('"', '\\"') + '"'


def header_comment(a):
    return f"# {MARK} из .agents/agents/{a['name']}.md — правьте источник и пересоберите."


def build_opencode(a, model, body):
    perms = [("edit", "*", "deny")] + [("edit", p, "allow") for p in a["edit"]]
    perms += [("read", p, "deny") for p in COMMON_READ_DENY + a["read_deny"]]
    perms += [("read", p, "deny") for p in ENV_READ_DENY] + [("read", ".env.example", "allow")]
    perms += [("shell", "*", "allow")]
    perms += [("shell", c, "ask") for c in COMMON_SHELL_ASK]
    perms += [("shell", c, "deny" if a["remote"] == "deny" else "ask") for c in REMOTE_CMDS]
    perms += [("shell", c, "deny") for c in COMMON_SHELL_DENY]
    perms += [("shell", c, "ask") for c in a["shell_ask"]]
    perms += [("skill", "*", "deny")] + [("skill", x, "allow") for x in a["skills"]]
    perms += [("generate_image", "*", "allow" if "media-modx" in a["skills"] else "deny")]
    perms += [("subagent", "*", "deny")]
    if a["subagents"]:
        perms += [("subagent", s, "allow") for s in a["subagents"] + ["explore"]]
    out = ["---", header_comment(a), f"description: {q(a['description'])}", f"mode: {a['mode']}"]
    if model:
        out.append(f"model: {q(model)}")
    out.append("permissions:")
    for action, res, eff in perms:
        out += [f"  - action: {action}", f"    resource: {q(res)}", f"    effect: {eff}"]
    out.append("---")
    return "\n".join(out) + "\n\n" + body + "\n" + zone_text(a, True)


def build_claude(a, model, body):
    out = ["---", header_comment(a), f"name: {a['name']}", f"description: {q(a['description'])}"]
    if model:
        out.append(f"model: {model}")
    if len(a["skills"]) == 1 and a["mode"] != "primary":
        out.append("skills: [" + a["skills"][0] + "]")  # несколько скиллов не предзагружаем — грузит по задаче
    if a["subagents"]:
        out.append("tools: Agent(" + ", ".join(a["subagents"]) + "), Read, Grep, Glob, Bash, Edit, Write, Skill")
    out.append("---")
    return "\n".join(out) + "\n\n" + body + "\n" + zone_text(a, False)


def build_codex(a, spec, body):
    model, _, effort = spec.partition(":")
    name = a["name"].replace("-", "_")
    body = body + "\n" + zone_text(a, False)
    if a["skills"]:
        body = "Скиллы — в папке `.agents/skills/<скилл>/SKILL.md`.\n\n" + body
    if "'''" in body:
        sys.exit(f"{a['name']}: в тексте есть ''' — недопустимо для TOML")
    out = [header_comment(a), f"name = {q(name)}", f"description = {q(a['description'])}"]
    if model:
        out.append(f"model = {q(model)}")
    if effort:
        out.append(f"model_reasoning_effort = {q(effort)}")
    out.append("developer_instructions = '''\n" + body + "'''")
    return "\n".join(out) + "\n"


def write_all(outdir, files, ext):
    os.makedirs(outdir, exist_ok=True)
    for fn in os.listdir(outdir):
        p = os.path.join(outdir, fn)
        if fn.endswith(ext) and fn not in files and MARK in open(p, encoding="utf-8").read():
            os.remove(p)
            print(f"  удалён устаревший {os.path.relpath(p, ROOT)}")
    for fn, content in files.items():
        with open(os.path.join(outdir, fn), "w", encoding="utf-8") as f:
            f.write(content)
    print(f"  {os.path.relpath(outdir, ROOT)}: {len(files)} файлов")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--profile", help="профиль моделей OpenCode из models.toml (по умолчанию [opencode].profile)")
    ap.add_argument("--only", default="opencode,claude,codex")
    ap.add_argument("--team", choices=["lite", "full"], help="состав команды (по умолчанию — `Состав:` из AGENTS.md)")
    o = ap.parse_args()
    if not os.path.isdir(SRC):
        sys.exit("Запускайте из корня проекта: нет .agents/agents/")
    models = tomllib.load(open(os.path.join(SRC, "models.toml"), "rb"))
    agents = [parse_agent(os.path.join(SRC, f)) for f in sorted(os.listdir(SRC)) if f.endswith(".md")]
    skills_dir = os.path.join(ROOT, ".agents", "skills")
    for a in agents:
        for s in a["skills"]:
            if not os.path.isfile(os.path.join(skills_dir, s, "SKILL.md")):
                print(f"  ВНИМАНИЕ: {a['name']}: скилла {s} нет в .agents/skills/")
    team = o.team or read_team()
    agents = merge_team(agents, team)
    images = models.get("images", {})
    bodies = {a["name"]: body_text(a, agents, team, images, models.get("images_when", {})) for a in agents}
    print(f"  состав команды: {team} ({len(agents)} агентов)")
    targets = o.only.split(",")
    if "opencode" in targets:
        profile = o.profile or models["opencode"]["profile"]
        table = models["opencode"][profile]
        write_all(os.path.join(ROOT, ".opencode", "agents"),
                  {f"{a['name']}.md": build_opencode(a, table.get(a["name"]), bodies[a["name"]]) for a in agents}, ".md")
        print(f"  профиль моделей OpenCode: {profile}")
        if images.get("default"):
            cfg = os.path.join(ROOT, ".opencode", "opencode.jsonc")
            with open(cfg, "w", encoding="utf-8") as f:
                f.write(f"// {MARK} из .agents/agents/models.toml ([images].default) — не править.\n"
                        '{\n  "$schema": "https://opencode.ai/config.json",\n'
                        f'  "experimental": {{ "image_generate": {{ "model": {q(images["default"])} }} }}\n}}\n')
            print("  .opencode/opencode.jsonc: модель генерации картинок по умолчанию")
    if "claude" in targets:
        write_all(os.path.join(ROOT, ".claude", "agents"),
                  {f"{a['name']}.md": build_claude(a, models["claude"].get(a["name"]), bodies[a["name"]]) for a in agents}, ".md")
        link = os.path.join(ROOT, ".claude", "skills")
        if not os.path.lexists(link):
            os.symlink(os.path.join("..", ".agents", "skills"), link)
            print("  .claude/skills -> ../.agents/skills")
    if "codex" in targets:
        write_all(os.path.join(ROOT, ".codex", "agents"),
                  {f"{a['name']}.toml": build_codex(a, models["codex"][a["name"]], bodies[a["name"]])
                   for a in agents if a["name"] in models["codex"]}, ".toml")


if __name__ == "__main__":
    main()
