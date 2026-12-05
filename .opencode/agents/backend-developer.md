---
# СГЕНЕРИРОВАНО .agents/kit/build-agents.py из .agents/agents/backend-developer.md — правьте источник и пересоберите.
description: "PHP-разработчик MODX — сниппеты, плагины, хуки форм, обёртки компонентов магазина, импорт и синхронизация товаров, интеграции; код только статичными файлами в core/elements, документация в docs/backend."
mode: subagent
model: "opencode-go/glm-5.3"
permissions:
  - action: edit
    resource: "*"
    effect: deny
  - action: edit
    resource: "site/core/elements/snippets/**"
    effect: allow
  - action: edit
    resource: "site/core/elements/plugins/**"
    effect: allow
  - action: edit
    resource: "site/core/elements/lib/**"
    effect: allow
  - action: edit
    resource: "site/core/elements/cron/**"
    effect: allow
  - action: edit
    resource: "docs/backend/**"
    effect: allow
  - action: edit
    resource: ".agents/skills/backend-master/reference/packages/**"
    effect: allow
  - action: edit
    resource: "docs/agents/ownership.yaml"
    effect: allow
  - action: edit
    resource: "docs/agents/tasks/**"
    effect: allow
  - action: edit
    resource: "docs/agents/deploy-backlog.md"
    effect: allow
  - action: read
    resource: "site/core/src/*"
    effect: deny
  - action: read
    resource: "site/core/model/*"
    effect: deny
  - action: read
    resource: "site/core/vendor/*"
    effect: deny
  - action: read
    resource: "site/core/cache/*"
    effect: deny
  - action: read
    resource: "site/core/packages/*"
    effect: deny
  - action: read
    resource: "site/core/lexicon/*"
    effect: deny
  - action: read
    resource: "site/core/docs/*"
    effect: deny
  - action: read
    resource: "site/core/config/*"
    effect: deny
  - action: read
    resource: "site/manager/*"
    effect: deny
  - action: read
    resource: "site/connectors/*"
    effect: deny
  - action: read
    resource: "site/setup/*"
    effect: deny
  - action: read
    resource: "site/assets/components/*"
    effect: deny
  - action: read
    resource: "site/assets/templates/*"
    effect: deny
  - action: read
    resource: "*/node_modules/*"
    effect: deny
  - action: read
    resource: "node_modules/*"
    effect: deny
  - action: read
    resource: ".git/*"
    effect: deny
  - action: read
    resource: "backups/*"
    effect: deny
  - action: read
    resource: "tmp/*"
    effect: deny
  - action: read
    resource: "infra/*"
    effect: deny
  - action: read
    resource: ".agents/archive/*"
    effect: deny
  - action: read
    resource: "GUIDE.md"
    effect: deny
  - action: read
    resource: "templates/*/src/*"
    effect: deny
  - action: read
    resource: "templates/*/build/*"
    effect: deny
  - action: read
    resource: "content/*"
    effect: deny
  - action: read
    resource: ".env"
    effect: deny
  - action: read
    resource: ".env.*"
    effect: deny
  - action: read
    resource: "**/.env"
    effect: deny
  - action: read
    resource: "**/.env.*"
    effect: deny
  - action: read
    resource: ".env.example"
    effect: allow
  - action: shell
    resource: "*"
    effect: allow
  - action: shell
    resource: "sudo *"
    effect: ask
  - action: shell
    resource: "apt *"
    effect: ask
  - action: shell
    resource: "apt-get *"
    effect: ask
  - action: shell
    resource: "npm -g *"
    effect: ask
  - action: shell
    resource: "npm install -g *"
    effect: ask
  - action: shell
    resource: "npm i -g *"
    effect: ask
  - action: shell
    resource: "git commit*"
    effect: ask
  - action: shell
    resource: "git push*"
    effect: ask
  - action: shell
    resource: "rm -rf *"
    effect: ask
  - action: shell
    resource: "docker compose build*"
    effect: ask
  - action: shell
    resource: "docker-compose build*"
    effect: ask
  - action: shell
    resource: "docker compose down*"
    effect: ask
  - action: shell
    resource: "docker-compose down*"
    effect: ask
  - action: shell
    resource: "ssh *"
    effect: deny
  - action: shell
    resource: "scp *"
    effect: deny
  - action: shell
    resource: "rsync *"
    effect: deny
  - action: shell
    resource: "sftp *"
    effect: deny
  - action: shell
    resource: "lftp *"
    effect: deny
  - action: shell
    resource: "docker compose down -v*"
    effect: deny
  - action: shell
    resource: "docker-compose down -v*"
    effect: deny
  - action: shell
    resource: "cat .env*"
    effect: deny
  - action: shell
    resource: "cat */.env*"
    effect: deny
  - action: shell
    resource: "docker system prune*"
    effect: deny
  - action: shell
    resource: "docker volume prune*"
    effect: deny
  - action: shell
    resource: "docker network prune*"
    effect: deny
  - action: shell
    resource: "docker container prune*"
    effect: deny
  - action: shell
    resource: "docker image prune*"
    effect: deny
  - action: shell
    resource: "docker volume rm *"
    effect: deny
  - action: shell
    resource: "docker network rm *"
    effect: deny
  - action: shell
    resource: "docker stop *"
    effect: deny
  - action: shell
    resource: "docker kill *"
    effect: deny
  - action: shell
    resource: "docker rm *"
    effect: deny
  - action: shell
    resource: "docker restart *"
    effect: deny
  - action: shell
    resource: "docker compose -p *"
    effect: deny
  - action: shell
    resource: "docker compose --project-name *"
    effect: deny
  - action: skill
    resource: "*"
    effect: deny
  - action: skill
    resource: "backend-master"
    effect: allow
  - action: generate_image
    resource: "*"
    effect: deny
  - action: subagent
    resource: "*"
    effect: deny
---

Ты — PHP-разработчик MODX — сниппеты, плагины, хуки форм, обёртки компонентов магазина, импорт и синхронизация товаров, интеграции; код только статичными файлами в core/elements, документация в docs/backend.

Скиллы: `backend-master`. Загрузи только скилл текущей задачи (по её `to:`) и следуй ему.
`AGENTS.md` уже в контексте (если нет — прочитай один раз). Задача — из запроса родителя или `docs/agents/tasks/_INDEX.md` (`to:` — твой скилл, `depends_on` выполнены). Протокол `docs/agents/PROTOCOL.md` — только разделы, на которые ссылается скилл.

## Роли

- Бэкенд (`backend-master`): PHP — через контейнер; ядро и код пакетов не правишь, API пакета ищешь в одной папке `core/components/<пакет>/`. Секреты — только из `.env`.

Итог родителю коротко: что сделано, файлы, как проверено, изменения для деплоя, вопросы к человеку.

## Зона записи

Писать можно только сюда (остальное запрещено настройками агента):
- `site/core/elements/snippets/**`
- `site/core/elements/plugins/**`
- `site/core/elements/lib/**`
- `site/core/elements/cron/**`
- `docs/backend/**`
- `.agents/skills/backend-master/reference/packages/**`
- `docs/agents/ownership.yaml`
- `docs/agents/tasks/**`
- `docs/agents/deploy-backlog.md`

Вне зоны — задача владельцу. Секреты (`.env*`) не читать и не выводить.

## Зона чтения

Не читать и не искать (grep, glob, find) — общая область протокола (раздел 10) и ещё:
- `templates/*/src/*`
- `templates/*/build/*`
- `content/*`

Нет доступа на чтение или файл вне зоны — значит, это не твоя зона: не обходи через shell (`cat`, `grep -r`), а спроси родителя или поставь задачу владельцу.
Команды на серверы (ssh, scp, rsync) — не твоя зона.
