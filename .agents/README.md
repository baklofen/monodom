# Набор агентов для сайтов на MODX

Переносимый набор: скиллы (как работать), агенты (кто работает, на какой модели, с какими правами),
протокол (как агенты передают работу) и шаблоны нового проекта. Один источник — три клиента:
OpenCode, Claude Code, Codex.

```
.agents/
├── skills/<скилл>/SKILL.md     # знания и порядок работы (общие для всех клиентов)
│   ├── reference/              # редкие режимы (existing, migration, MODX 2) — читаются по ссылке
│   └── scripts/                # скрипты скилла
├── agents/<агент>.md           # ИСТОЧНИК агентов: роль, скиллы, зона записи, режим
├── agents/models.toml          # модели всех агентов для каждого клиента — менять только здесь
├── kit/build-agents.py         # сборка агентов под OpenCode / Claude Code / Codex
├── kit/install.sh              # перенос набора в другой проект
├── kit/templates/              # AGENTS.md и служебные файлы для нового проекта
└── archive/                    # отключённые скиллы (migrate-modx) — агенты их не видят
```

Сгенерированное (не править руками, пересобирается):
`.opencode/agents/*.md`, `.claude/agents/*.md`, `.codex/agents/*.toml`, ссылка `.claude/skills → .agents/skills`.

## Агенты

Состав — строка `Состав:` в `AGENTS.md`, после смены — `python3 .agents/kit/build-agents.py`.

**`lite`** (по умолчанию: визитка, корпоративный сайт) — 5 агентов. Агенты с полем `lite:` во frontmatter
сливаются в указанного: скиллы и зоны объединяются, описание — из `lite_description`.

| Агент | Скиллы |
|---|---|
| `modx-lead` (главный) | — |
| `frontend-developer` | frontend-master |
| `modx-developer` | architect-modx, template-fenom, backend-master, content-modx |
| `qa-engineer` | qa-modx, audit-modx, seo-modx |
| `devops-engineer` | admin-modx, deploy-modx |

В `lite` агент не ставит задачи самому себе: следующий шаг своей зоны делает в том же запуске
(протокол, раздел 4).

**`full`** (магазин, интеграции, existing/migration) — 9 агентов:

| Агент | Скиллы (`to:` в задаче) | Зона записи |
|---|---|---|
| `modx-lead` (главный) | — | задачи, планы, решения, deploy-backlog |
| `modx-architect` | architect-modx | `docs/modx-architecture/` |
| `frontend-developer` | frontend-master | `templates/*/src/` |
| `modx-developer` | template-fenom | `core/elements/{templates,chunks}`, ownership |
| `backend-developer` | backend-master | `core/elements/{snippets,plugins,lib,cron}`, `docs/backend/` |
| `content-manager` | content-modx | `content/`, `assets/images/` |
| `seo-manager` | seo-modx | `docs/seo/` |
| `qa-engineer` | qa-modx, audit-modx | `docs/qa/`, `docs/agents/inventory/` |
| `devops-engineer` | admin-modx, deploy-modx | `project.yaml`, `infra/`, `scripts/`, релизы, бэкапы |

Модели — в `agents/models.toml` (раздел «Модели»), в этой таблице не дублируются.
Все агенты пишут ещё в `docs/agents/tasks/`. Журналов агентов нет: итог — «Результат» задачи. Изменения в MODX (через MCP) зоной файлов
не ограничиваются — их держит скилл и протокол.

## Как пользоваться

- **OpenCode**: выберите агента `modx-lead` (Tab) и опишите задачу — он поставит задачи и раздаст их агентам.
  Можно и напрямую: «используй backend-developer для задачи <id>».
  Сделать координатора агентом по умолчанию — `"default_agent": "modx-lead"` в `opencode.json`.
- **Claude Code**: `claude --agent modx-lead` или «используй агента qa-engineer…». Скиллы — через ссылку `.claude/skills`.
- **Codex**: координатор — основная сессия (читает AGENTS.md); агентов вызывайте по имени
  (`backend_developer`, …): «spawn backend_developer для задачи <id>».

## Права

| | OpenCode | Claude Code | Codex |
|---|---|---|---|
| Запись только в свою зону | да, настройками | нет — правило в тексте агента | нет — правило в тексте агента |
| `.env*` не читать | да | правило в тексте | правило в тексте |
| ssh/scp/rsync | запрещены, у devops — с подтверждением | правило | правило |
| sudo, apt, git commit/push, rm -rf, сборка образов | с подтверждением | по правам сессии | по sandbox сессии |

В Claude Code и Codex жёстче ограничить можно только на уровне сессии (`.claude/settings.json`,
sandbox и approval в Codex) — это общая настройка, не на агента.

## Модели

В OpenCode — любые модели любых подключённых провайдеров (облачные, OpenRouter, локальные): у каждого агента
своя, id `провайдер/модель` из `opencode models`, пустое значение — модель текущей сессии. Нужна поддержка
вызова инструментов. Claude Code — только модели Claude, Codex — только OpenAI.

`agents/models.toml`: секции `[opencode.openrouter]` (сейчас), `[opencode.direct]` (прямые Anthropic и OpenAI;
проверьте id после подключения провайдера — `opencode models`), `[claude]`, `[codex]`.
Сменить профиль: `profile = "direct"` или `python3 .agents/kit/build-agents.py --profile direct`.

Дешёвые модели (Gemini Flash, GLM, Luna) хуже держат длинные скиллы. Если агент дважды сделал задачу слабо —
поднимите ему модель в `models.toml` и пересоберите.

### Сменить модель

Делает `modx-lead` по просьбе человека (или сам человек). В OpenCode у координатора правка `models.toml` и
команда сборки разрешены, сборка спрашивает подтверждение.

1. Проверить id: `opencode models` (или `opencode models <провайдер>`). Нет в списке — не подставлять похожий,
   спросить человека (провайдер не подключён или модель называется иначе). Для `[claude]` — `sonnet | opus |
   haiku | inherit`, для `[codex]` — `модель` или `модель:усилие`.
2. Показать человеку: агент, клиент (OpenCode / Claude Code / Codex), было → стало; получить «да».
3. Поправить строку агента в активном профиле (`[opencode].profile` → секция `[opencode.<профиль>]`), при
   необходимости — в `[claude]` и `[codex]`. Только `models.toml`, сгенерированные файлы руками не трогать.
4. `python3 .agents/kit/build-agents.py` — в выводе `состав команды: …`, число файлов по клиентам, без
   `ВНИМАНИЕ`. Проверить строку `model:` в `.opencode/agents/<агент>.md`.
5. Новая модель действует для новых запусков субагентов; у координатора — в новой сессии (или выбрать модель
   в текущей).

Состав (`Состав:` в AGENTS.md) и роли (`.agents/agents/*.md`) координатор не меняет: это решение человека,
затем та же пересборка.

## Изменить

- Роль, скиллы, зону агента — `.agents/agents/<агент>.md`, затем `python3 .agents/kit/build-agents.py`.
- Новый агент — новый файл там же + строка в `models.toml` (+ в `subagents:` у `modx-lead`; для `lite` — поле `lite: <агент>`, если он должен сливаться).
- Скилл — `.agents/skills/<скилл>/SKILL.md` (пересборка не нужна).
- Зона чтения агента — `read_deny:` в `.agents/agents/<агент>.md` (общий запрет — `COMMON_READ_DENY` в `kit/build-agents.py`), затем пересборка. В `lite` у слитого агента остаётся только запрет, общий для всех слитых.
- Правило для всех — `docs/agents/PROTOCOL.md`; для проекта — `AGENTS.md`.

## Перенос в новый проект

```bash
bash .agents/kit/install.sh /путь/к/новому/проекту            # новый: набор + шаблоны AGENTS.md и служебных файлов
bash .agents/kit/install.sh /путь/к/проекту --update          # обновить набор, данные проекта не трогать
```

Скиллы не знают о конкретном сайте: стек, пути и домены берут из `AGENTS.md`. Под проект правится только
`AGENTS.md`, `docs/brief/` и при желании `models.toml`.

Эталон набора — шаблон `modx-dev` (этот репозиторий): новый сайт — клон шаблона целиком (Docker-окружение +
набор); проект на другом окружении — `install.sh`. Шаблон `AGENTS.md` нового проекта — `kit/templates/AGENTS.md`
(в эталоне совпадает с корневым `AGENTS.md`).

### Перенос улучшений с боевого проекта в эталон

| Что | Как |
|---|---|
| `.agents/skills/`, `.agents/agents/`, `.agents/kit/`, `docs/agents/PROTOCOL.md`, шаблоны `_TEMPLATE.md` | копировать как есть, затем `grep` по названию клиента, домену, хостингу — проектного там быть не должно |
| `.agents/skills/backend-master/reference/packages/*.md` (выжимки API пакетов) | слить с эталоном по файлам: новые — копировать, общие — объединить записи с версиями; проверить, что нет домена, клиента, id ресурсов |
| `AGENTS.md` | не копировать: общие правила перенести вручную в `AGENTS.md` эталона с `<плейсхолдерами>`, затем `cp AGENTS.md .agents/kit/templates/AGENTS.md` |
| задачи, релизы, планы, `deploy-backlog.md`, `ownership.yaml`, `decisions.md`, ТЗ, `docs/backend/`, `docs/modx-architecture/`, `docs/qa/`, `content/` | не копировать; общие уроки из них — правилами в скиллы или протокол |
| `.claude/`, `.codex/`, `.opencode/` | не копировать: пересобрать `python3 .agents/kit/build-agents.py` (ссылка `.claude/skills` — относительная) |
