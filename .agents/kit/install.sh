#!/usr/bin/env bash
# Переносит набор агентов (скиллы, агенты, протокол, шаблоны) в другой проект.
#
#   bash .agents/kit/install.sh /путь/к/новому/проекту          # новый проект: всё + шаблоны
#   bash .agents/kit/install.sh /путь/к/проекту --update        # обновить только набор, данные проекта не трогать
#
# Копирует:            .agents/{skills,agents,kit,archive}, docs/agents/PROTOCOL.md,
#                      docs/agents/tasks/_TEMPLATE.md, docs/agents/releases/_TEMPLATE.md
# Только для нового:   AGENTS.md, docs/agents/tasks/_INDEX.md, deploy-backlog.md, ownership.yaml,
#                      dev-only.txt, docs/brief/decisions.md — из .agents/kit/templates/ (существующие не перезаписывает)
# При --update не затираются: выжимки API пакетов (.agents/skills/backend-master/reference/packages/, сливаются)
# и .agents/agents/models.toml (модели проекта).
# Затем собирает агентов для OpenCode, Claude Code и Codex (build-agents.py).
set -euo pipefail

SRC="$(cd "$(dirname "$0")/../.." && pwd)"
DST="${1:-}"
MODE="${2:-}"
[ -n "$DST" ] || { echo "Укажите папку проекта: bash .agents/kit/install.sh /путь [--update]"; exit 1; }
mkdir -p "$DST"
DST="$(cd "$DST" && pwd)"
[ "$SRC" != "$DST" ] || { echo "Источник и цель совпадают"; exit 1; }

echo "Набор: $SRC → $DST"
mkdir -p "$DST/.agents" "$DST/docs/agents/tasks" "$DST/docs/agents/releases" "$DST/docs/agents/inventory"

# Выжимки API пакетов накапливаются в каждом проекте: при обновлении не затираем их, а сливаем.
PKG="skills/backend-master/reference/packages"
KEEP=""
MODELS=""
[ "$MODE" = "--update" ] && [ -f "$DST/.agents/agents/models.toml" ] && { MODELS="$(mktemp)"; cp "$DST/.agents/agents/models.toml" "$MODELS"; }
if [ -d "$DST/.agents/$PKG" ]; then
  KEEP="$(mktemp -d)"
  cp -r "$DST/.agents/$PKG/." "$KEEP/"
fi

for d in skills agents kit archive; do
  [ -d "$SRC/.agents/$d" ] || continue
  rm -rf "$DST/.agents/$d"
  cp -r "$SRC/.agents/$d" "$DST/.agents/$d"
  echo "  .agents/$d"
done

# models.toml — выбор проекта: при --update остаётся прежним; новую секцию [images] добавляем из набора.
if [ -n "$MODELS" ]; then
  if ! grep -q '^\[images_when\]' "$MODELS"; then
    if grep -q '^\[images\]' "$MODELS"; then
      printf '\n' >> "$MODELS"; sed -n '/^# Когда брать модель/,$p' "$SRC/.agents/agents/models.toml" >> "$MODELS"
      echo "  models.toml: добавлена секция [images_when]"
    fi
  fi
  if ! grep -q '^\[images\]' "$MODELS"; then
    printf '\n' >> "$MODELS"; sed -n '/^# Модели генерации картинок/,$p' "$SRC/.agents/agents/models.toml" >> "$MODELS"
    echo "  models.toml: добавлена секция [images]"
  fi
  cp "$MODELS" "$DST/.agents/agents/models.toml"; rm -f "$MODELS"
  echo "  models.toml проекта сохранён"
fi

if [ -n "$KEEP" ]; then
  mkdir -p "$DST/.agents/$PKG"
  for f in "$KEEP"/*.md; do
    [ -e "$f" ] || continue
    n="$(basename "$f")"
    if [ ! -e "$DST/.agents/$PKG/$n" ]; then
      cp "$f" "$DST/.agents/$PKG/$n"
      echo "  выжимка проекта сохранена: $PKG/$n"
    elif ! cmp -s "$f" "$DST/.agents/$PKG/$n"; then
      cp "$f" "$DST/.agents/$PKG/$n"
      cp "$SRC/.agents/$PKG/$n" "$DST/.agents/$PKG/$n.upstream"
      echo "  ВНИМАНИЕ: $PKG/$n различается — оставлена версия проекта, версия набора в $n.upstream (слейте вручную)"
    fi
  done
  rm -rf "$KEEP"
fi
cp "$SRC/docs/agents/PROTOCOL.md" "$DST/docs/agents/PROTOCOL.md"
cp "$SRC/docs/agents/tasks/_TEMPLATE.md" "$DST/docs/agents/tasks/_TEMPLATE.md"
cp "$SRC/docs/agents/releases/_TEMPLATE.md" "$DST/docs/agents/releases/_TEMPLATE.md"
echo "  docs/agents/PROTOCOL.md, шаблоны задачи и релиза"

if [ "$MODE" != "--update" ]; then
  T="$SRC/.agents/kit/templates"
  (cd "$T" && find . -type f) | while read -r f; do
    f="${f#./}"
    if [ -e "$DST/$f" ]; then
      echo "  пропущен (уже есть): $f"
    else
      mkdir -p "$DST/$(dirname "$f")"
      cp "$T/$f" "$DST/$f"
      echo "  $f"
    fi
  done
  mkdir -p "$DST/docs/agents/plans"
  touch "$DST/docs/agents/inventory/.gitkeep" "$DST/docs/agents/plans/.gitkeep"
fi

(cd "$DST" && python3 .agents/kit/build-agents.py)

cat <<EOF

Готово. Дальше:
  1. Заполните AGENTS.md (строки <…>, Состав: lite|full) и docs/brief/tz.md.
  2. Модели — .agents/agents/models.toml, затем: python3 .agents/kit/build-agents.py
  3. MCP dev — opencode.json / .mcp.json (как в исходном проекте), окружение Docker — по README исходного проекта.
  4. Git: B — добавьте в .gitignore строки из .agents/kit/gitignore.txt (PROTOCOL.md, раздел 14).
EOF
