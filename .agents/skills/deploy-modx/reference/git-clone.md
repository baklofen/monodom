# deploy-modx: выкладка файлов через git-клон на сервере

Для проектов, где в AGENTS.md заполнено `Клон git на сервере:`. Дополняет SKILL.md, раздел 4.5: общий порядок (собрать → сверить → показать → «да» → бэкап → выложить → проверить → записать) тот же. Здесь — только команды. Хостинг режет частые SSH — объединяй команды в одну сессию.

Плейсхолдеры: `<алиас ssh>` — `Сервер:`, `<клон>` — `Клон git на сервере:`, `<корень>` — `Корень сайта на сервере:`, `<бэкапы>` — `Бэкапы на сервере:`, `<php>` — путь к php CLI из `PHP на сервере:`, `<домен>` — `Домен:`.

## Схема

```
dev ──commit/push (по просьбе человека)──▶ git remote ──git fetch / merge --ff-only──▶ <клон> (sparse: site/)
                                                                                        │ rsync --files-from (список релиза)
загрузки вне git (assets/images и т. п.) ──rsync с dev-машины (список file)──────────▶ <корень>
база dev ── не переносится; изменения базы — точечно (MCP prod / скрипты / SQL), SKILL.md 4.5, шаг 4
```

Клон — **только для чтения**: в нём ничего не правится и не коммитится. На prod попадает только `site/`, агентские файлы и `.env*` в клон не попадают.

## Разовая настройка клона

```bash
ssh <алиас ssh> 'set -e
git init <клон> && cd <клон>
git remote add origin <remote>          # deploy key на сервере — только чтение
git config core.sparseCheckout true
echo "site/" > .git/info/sparse-checkout
git fetch origin main
git checkout -b main --track origin/main
mkdir -p <бэкапы>'
```

Сверка prod с git (ожидается пустой вывод или объяснимые отличия):

```bash
ssh <алиас ssh> 'rsync -rnc --itemize-changes <клон>/site/ <корень>/'
```

Файлы только prod (`core/config/`, `config.core.php`, `.htaccess`, `core/cache/`, `core/components/`, `core/packages/`, `assets/components/`) в сверке — ожидаемые отличия. Остальные отличия не перезаписывай: покажи человеку (правка на prod мимо dev или ошибка выкладки). Коммит, совпавший с prod, — тег `base` (на dev, push по просьбе человека).

## Релиз

0. На dev: задачи `done`; коммит и push — по просьбе человека; агентских файлов в коммите нет (`git status`).
1. **Список файлов** — на сервере, до merge:
   ```bash
   ssh <алиас ssh> 'cd <клон> && OLD=$(git rev-parse HEAD) && git fetch origin main &&
     git diff --name-status $OLD origin/main -- site/; echo "OLD=$OLD"'
   ```
   `A`/`M` → список выкладки (без префикса `site/`), `D` → список удалений (только если удаление есть в задаче), `R` — в оба. Сверь со списком релиза: лишнее (не из задач) — стоп. `OLD` запиши в релиз — нужен для отката. Список положи в `<бэкапы>/<релиз>.list`.
2. **Бэкап** (до любой записи), одной сессией:
   ```bash
   <пароль из секретов> | ssh <алиас ssh> 'IFS= read -r MYSQL_PWD; export MYSQL_PWD;
     mysqldump --single-transaction --quick --routines --no-tablespaces --default-character-set=utf8mb4 \
       -h <host> -u <user> <db> | gzip > <бэкапы>/db-<релиз>.sql.gz && gzip -t <бэкапы>/db-<релиз>.sql.gz &&
     cd <корень> && tar czf <бэкапы>/files-<релиз>.tar.gz --ignore-failed-read -T <бэкапы>/<релиз>.list &&
     ls -la <бэкапы>/db-<релиз>.sql.gz <бэкапы>/files-<релиз>.tar.gz'
   ```
   Пароль — через stdin в `MYSQL_PWD`, не в аргументах и не в выводе. Если доступа к базе нет — стоп, попроси человека (исправить секреты или сделать дамп в панели хостинга). На тесном диске держи несколько последних наборов, удаляй только свои старые.
3. **Файлы из git**:
   ```bash
   ssh <алиас ssh> 'cd <клон> && git merge --ff-only origin/main &&
     rsync -a --checksum --files-from=<бэкапы>/<релиз>.list <клон>/site/ <корень>/'
   ```
   Без `--delete`. `merge` не fast-forward — стоп (в клоне правили руками). Удаления — `rm` по списку `D`, каждый путь проверь глазами (только код проекта: `core/elements/`, `assets/templates/` и т. п.).
4. **Файлы вне git** (загрузки из `file` задач) — с dev-машины:
   ```bash
   rsync -av --checksum --files-from=<список> site/ <алиас ssh>:<корень>/
   ```
5. **База** — SKILL.md 4.5, шаг 4.
6. **Кэш**: через MCP prod или `rm -rf <корень>/core/cache/*` кроме `logs/`; кэш ClientConfig — отдельно.
7. **Проверка**:
   ```bash
   curl -s --compressed -o /dev/null -w '%{http_code} %{time_total}s %{size_download}\n' https://<домен>/<uri>
   ssh <алиас ssh> 'tail -n 50 <корень>/core/cache/logs/error.log;
     cd <корень> && ls -a | grep -E -i "agents|claude|codex|opencode|mcp|^docs$|^content$|\.env" || echo clean'
   ```
   `--compressed` обязателен; первый запрос к некэшированной странице может идти 30–60 с — повтори, прежде чем считать ошибкой.
8. Тег `release-<id>` на выложенный коммит (на dev, push по просьбе человека), запись в релиз.

## Откат

- Файлы: `ssh <алиас ssh> 'tar xzf <бэкапы>/files-<релиз>.tar.gz -C <корень>'`; новые файлы релиза (`A`) — удалить по списку; клон — `git reset --hard <OLD>` (клон только для чтения, это не правка кода).
- База — SKILL.md, раздел 7: точечно обратными операциями; полный откат из дампа — только с «да» и предупреждением о потере заказов и правок после бэкапа, перед ним — дамп текущего состояния.

## Cron

`<php>` по полному пути (в консоли `php` бывает другой версии): `<расписание> <php> <корень>/core/elements/<скрипт>.php`. Скрипт сначала прогони вручную той же командой. Crontab по SSH недоступен — шаг человеку в панели хостинга (`deploy-backlog.md`).
