# MODX 3 Dev Environment (Docker)

Изолированное окружение для разработки сайтов на MODX 3: контейнеры вместо
локальной установки PHP/MySQL/nginx, плюс набор скриптов, которые
разворачивают сайт (ядро, пакеты, настройки, структуру) из одного
декларативного файла `project.yaml`, без ручных кликов в админке.

Основная целевая платформа — **Debian в VM (UTM на macOS) или на VPS**.
Docker Engine работает напрямую на Linux-ядре, а с macOS сайт открывается по
домену через `/etc/hosts` и Caddy с локальным HTTPS.

Этот файл написан так, чтобы его могли прочитать и ты сам (для справки),
и AI-агент — и после прочтения самостоятельно продолжить работу:
создать/поправить `project.yaml` и `.env` под конкретное ТЗ, запустить
разворачивание, прочитать ошибки и исправить их.

---

## 0. Установка Docker на Debian

Если Docker ещё не установлен:

```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/debian $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
  | sudo tee /etc/apt/sources.list.d/docker.list >/dev/null
sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
sudo usermod -aG docker "$USER"
```

После `usermod` нужно перелогиниться (или выполнить `newgrp docker`), чтобы
команды `docker` работали без `sudo`. Проверка:

```bash
docker info
docker compose version
```

> Нужен именно **Docker Compose v2** (команда `docker compose`, а не
> `docker-compose`). Плагин `docker-compose-plugin` из официального
> репозитория уже содержит `--wait`, который используется в `install.sh`.
>
> Если в репозитории Docker ещё нет пакетов для кодового имени `trixie`,
> замени `$(. /etc/os-release && echo "$VERSION_CODENAME")` на `bookworm` —
> Docker для Debian 12 совместим с Debian 13.

### Конфигурация `.env`

Домен, порты, пароли и UID/GID хранятся в `.env`. Файл **не коммитится**
(см. `.gitignore`); в Git лежит только шаблон `.env.example`.

Первый запуск:

```bash
cp .env.example .env
chmod 600 .env
# отредактируй .env: APP_DOMAIN, MYSQL_ROOT_PASSWORD, MODX_ADMIN_PASSWORD, порты
./install.sh
```

Основные переменные:

| Переменная | Назначение |
|---|---|
| `APP_DOMAIN` | Домен сайта, например `dev.client-5.local` |
| `APP_BIND_IP` | IP, на котором публикуются порты (`0.0.0.0` или IP VM) |
| `CADDY_HTTP_PORT` / `CADDY_HTTPS_PORT` | Внешние порты сайта |
| `PHPMYADMIN_PORT` | Порт phpMyAdmin |
| `WEB_DEBUG_PORT` | Порт отладочного HTTP на `127.0.0.1` |
| `PREVIEW_PORT` | Порт browser-sync сервиса `node` (`docker compose run --service-ports node npx gulp`) |
| `PHP_VERSION` | Версия PHP образа `web` (`php:<версия>-fpm`, по умолчанию `8.2`; для MODX 2 — `7.4`/`8.0`) |
| `NODE_VERSION` | Версия образа `node` для сборки вёрстки (по умолчанию `20`) |
| `MYSQL_PORT` | Порт MySQL на `127.0.0.1` |
| `APP_UID` / `APP_GID` | UID/GID хоста для прав на `./site` |
| `MYSQL_ROOT_PASSWORD` | Пароль MySQL root (он же используется MODX и phpMyAdmin) |
| `MYSQL_DATABASE` | Имя базы MODX |
| `MYSQL_USER` | Пользователь БД для MODX (сейчас `root`) |
| `MODX_ADMIN_USER` | Логин администратора MODX |
| `MODX_ADMIN_EMAIL` | Email администратора MODX |
| `MODX_ADMIN_PASSWORD` | Пароль администратора MODX |
| `MODX_MANAGER_FOLDER` | Кастомный URL админки |
| `MODX_HTTP_HOST` / `MODX_SITE_URL` | Необязательные override для URL |
| `MODX_MCP_TOKEN` / `MODX_MCP_SITE_URL` | Токен и адрес MCP-сервера dev-сайта (раздел 10) |

`table_prefix` по умолчанию остаётся литералом в `project.yaml`. Если нужен
из `.env`, добавь `MODX_TABLE_PREFIX` и используй `${MODX_TABLE_PREFIX}`.

> Сейчас БД работает под `root`. Если понадобится отдельный пользователь,
> это потребует правок `docker-compose.yml` (`MYSQL_USER`/`MYSQL_PASSWORD`)
> и `scripts/lib/config.php`.

`project.yaml` — конфиг системы (версия MODX, пакеты, настройки) плюс
стартовая заготовка структуры (раздел 3). Секретов и домена там нет:
значения, зависящие от окружения, задаются через `${VAR}` из `.env`.

> `docker compose config` подставляет значения из `.env` и печатает пароли.
> Не публикуй его вывод.

#### Подстановка `${VAR}` в `project.yaml`

Любое строковое значение в `project.yaml` может ссылаться на переменную из
`.env`:

```yaml
admin:
  username: ${MODX_ADMIN_USER}
  email: ${MODX_ADMIN_EMAIL}
  password: ${MODX_ADMIN_PASSWORD}

site:
  http_host: ${APP_DOMAIN}

settings:
  site_url: https://${APP_DOMAIN}/
```

Литеральные значения остаются как есть. Так ты сам решаешь, что держать в
`.env`, а что — прямо в YAML. Если `${VAR}` указан, а переменной нет,
`loadProjectConfig()` завершится с понятной ошибкой. Подстановка работает
во всех секциях, которые читают скрипты пайплайна.
Если нужен литеральный `${...}` (например, JS-шаблон), напиши `$${...}`.

### Переход с Podman

Если на машине ещё запущен старый Podman-стек, останови его, чтобы освободить
порты `80`/`443`/`8080`/`8081`/`3306`/`5173`/`3000`:

```bash
podman-compose down
# при необходимости
podman machine stop modx-dev
```

Файлы сайта в `./site` — bind-mount, они не пропадут. База данных в старом
volume Podman не переносится автоматически; если данные нужны, сделай дамп
`mysqldump` до остановки. В остальном достаточно установить Docker и выполнить
`./install.sh`.

---

## 1. Архитектура

Если VM запущена в UTM на macOS, Docker работает внутри Debian-VM, а macOS
обращается к ней по локальному IP:

```
macOS (браузер)
 └─ /etc/hosts: 192.168.64.3 dev.client-5.local
     └─ Debian VM (UTM) / VPS
         └─ Docker Engine
             ├─ modx-proxy-caddy-1      общий прокси машины: HTTPS :80/:443, один локальный CA
             ├─ контейнер db            MySQL 8.0
             ├─ контейнер phpmyadmin    веб-клиент для БД
             ├─ контейнер web           php-fpm + nginx + Composer + Gitify
             └─ сервис node (tools)     сборка вёрстки gulp, только `docker compose run`
```

ИИ-агенты (Claude Code, Codex, OpenCode) работают **на хосте**, не в
контейнерах: читают и правят файлы проекта, а PHP, composer и mysql
вызывают через контейнеры (`docker compose exec -T -u www-data web …`).
Правила для агентов — в `AGENTS.md` и `docs/agents/PROTOCOL.md` (раздел 10),
инструкция для человека — `GUIDE.md`.

HTTPS на 80/443 держит **общий прокси** `~/modx-proxy` (caddy-docker-proxy) — один на все проекты
машины. Сервис `web` каждого проекта подключён к сети `modx-proxy` и метками `caddy.*` объявляет свой
домен; прокси подхватывает его сам. Сам `web` слушает обычный HTTP. Свой Caddy проекта остался в профиле
`standalone` — только если общий прокси не нужен.

### 1.1. Несколько проектов одновременно

Каждый проект — свой стек Compose (`COMPOSE_PROJECT_NAME`), своя база (`<проект>_db_data`), свой
**слот** портов и свой домен; HTTPS и CA — общие.

```bash
cp .env.example .env               # APP_DOMAIN, пароли
bash scripts/dev-proxy.sh init     # слот, COMPOSE_PROJECT_NAME и порты в .env, запись в ~/modx-proxy/projects.tsv
./install.sh                       # сам поднимет общий прокси (dev-proxy.sh up), если он не запущен
bash scripts/dev-proxy.sh status   # прокси, реестр проектов, запущенные стеки
```

| Слот N | web (отладка) | phpMyAdmin | browser-sync | MySQL |
|---|---|---|---|---|
| формула | `127.0.0.1:8N80` | `8N81` | `3N00` | `127.0.0.1:33N6` |
| 0 | 8080 | 8081 | 3000 | 3306 |
| 2 | 8280 | 8281 | 3200 | 3326 |

- Домен проекта на macOS — строка `<IP машины> <APP_DOMAIN>` в `/etc/hosts`; CA доверяется **один раз**
  (`bash scripts/dev-proxy.sh ca`), новым проектам ничего не нужно.
- Память: стек ≈ 1–1,5 ГБ. Простаивающий проект — `docker compose stop` в его папке (база сохраняется).
- Не выполнять `docker … prune`, `docker stop/rm <контейнер>`: задевают чужие проекты (prune удаляет тома
  баз остановленных стеков). Агентам это запрещено (`docs/agents/PROTOCOL.md`, раздел 15).
- Переход старого проекта со своим Caddy: скопировать `docker-compose.yml`, `install.sh`, `.env.example`,
  `scripts/dev-proxy.sh`, `infra/proxy/` из шаблона → `DEV_SLOT=0` в `.env` (прежние порты) →
  `bash scripts/dev-proxy.sh init` → перенести CA (`docker run --rm -v <проект>_caddy_data:/from:ro
  -v modx-proxy_caddy_data:/to alpine sh -c 'mkdir -p /to/caddy && cp -a /from/caddy/pki /to/caddy/'` после
  `docker compose -f ~/modx-proxy/docker-compose.yml create`) → `docker compose --profile standalone rm -sf caddy`
  → `bash scripts/dev-proxy.sh up` → `docker compose up -d`. С тем же CA доверять заново не нужно.
  Откат: `docker compose -f ~/modx-proxy/docker-compose.yml stop`, затем `docker compose --profile standalone up -d caddy`.

### Доступ с macOS

VM в UTM имеет IP `192.168.64.3` (проверь в VM: `ip -4 addr`). На macOS
добавь домен в `/etc/hosts`:

```bash
sudo sh -c 'echo "192.168.64.3 dev.client-5.local" >> /etc/hosts'
sudo dscacheutil -flushcache; sudo killall -HUP mDNSResponder
```

Домен задаётся в `.env` (`APP_DOMAIN`); в примере — `dev.client-5.local`.
Сайт открывается по `https://dev.client-5.local`. TLS терминирует Caddy,
который проксирует запросы в контейнер `web`.

| Что | URL |
|---|---|
| Сайт | https://dev.client-5.local |
| Админка MODX | https://dev.client-5.local/\<manager_folder из project.yaml\> |
| phpMyAdmin | http://192.168.64.3:8081 |
| browser-sync вёрстки (раздел 6) | http://192.168.64.3:3000 |

Если IP VM изменится (DHCP), поправь `/etc/hosts`. Лучше настроить
статический IP в VM.

#### Доверие сертификату Caddy на macOS

Общий прокси использует собственный локальный CA — один на все проекты машины. После первого
запуска экспортируй его корневой сертификат (это нужно сделать один раз):

```bash
bash scripts/dev-proxy.sh ca
```

Скопируй `caddy-root.crt` на macOS (например, через `scp` или общую папку) и
добавь в системное хранилище:

```bash
sudo security add-trusted-cert -d -r trustRoot \
  -k /Library/Keychains/System.keychain caddy-root.crt
```

Chrome/Safari используют системное хранилище; в Firefox включи
`security.enterprise_roots.enabled` или импортируй сертификат вручную.

> Если `dev.client-5.local` не резолвится из-за mDNS, замени домен на
> `dev.client-5.test` в `/etc/hosts`, `project.yaml`, `infra/site.conf` и
> `infra/Caddyfile`.

> Для удалённого VPS без UTM та же схема работает, но вместо `192.168.64.3`
> нужен публичный IP/домен и открытые 80/443, либо SSH-туннель.

### Файлы сайта — bind-mount, не volume

Папка `./site` на хосте примонтирована в контейнер `web` как
`/var/www/html`. Это значит:
- файлы, которые правит агент/редактор на хосте, сразу видны в контейнере;
- файлы, которые создают CLI-скрипты (composer, MODX-инсталлятор) внутри
  контейнера, сразу видны на хосте.

Данные MySQL, наоборот, живут в **именованном volume** (`db_data`), а не в
bind-mount — так надёжнее и быстрее.

### Права на файлы (важно для Linux)

В rootful Docker контейнер работает от root, и без дополнительной настройки
файлы в `./site` принадлежали бы root. Поэтому:
- `Dockerfile` принимает build-аргументы `APP_UID`/`APP_GID` и делает
  `www-data` пользователем с UID/GID хоста;
- `install.sh` берёт `APP_UID`/`APP_GID` из `.env` (или `id -u`/`id -g`,
  если они не заданы) и передаёт их при сборке;
- в конце пайплайна (и даже при ошибке) `install.sh` делает
  `chown -R $APP_UID:$APP_GID /var/www/html`.

Если запускаешь `docker compose build` вручную под другим пользователем,
задай переменные явно:

```bash
APP_UID="$(id -u)" APP_GID="$(id -g)" docker compose build web
```

---

## 2. Структура проекта

```
<project>/
├── .env.example             # шаблон переменных окружения (в Git)
├── .env                     # локальные секреты/порты (не в Git)
├── .gitignore
├── AGENTS.md                # пути и правила проекта для ИИ-агентов
├── GUIDE.md                # инструкция для человека (агентам закрыт)
├── .agents/                 # набор агентов: skills/, agents/, kit/, archive/ (раздел 10, .agents/README.md)
├── .opencode/ .claude/ .codex/  # агенты, собранные build-agents.py (не править руками)
├── docs/agents/             # протокол агентов: задачи, владельцы, снимки, релизы
├── docs/brief/              # ТЗ, решения человека, референсы, фирменные файлы
├── content/                 # готовые тексты и картинки для content-modx
├── docker-compose.yml       # db + phpmyadmin + web + caddy + node (tools)
├── infra/
│   ├── Dockerfile           # образ web: php-fpm (PHP_VERSION), nginx, composer, Gitify
│   ├── Caddyfile            # HTTPS-прокси для dev-домена
│   ├── site.conf            # конфиг nginx для сайта
│   └── supervisord.conf     # управляет nginx + php-fpm в одном контейнере
├── site/                    # файлы MODX-сайта (bind-mount в /var/www/html)
├── templates/v1/            # исходники вёрстки (gulp), сборка → site/assets/templates/v1/
├── scripts/                 # CLI-пайплайн разворачивания (см. раздел 4)
│   └── import-site.sh       # импорт существующего сайта с хостинга (раздел 9)
├── backups/                 # дампы и архивы перед заменой (не в Git)
├── project.yaml             # конфиг конкретного сайта (см. раздел 3)
├── project.example.yaml     # эталон/образец со всеми секциями и комментариями
├── install.sh               # обёртка: поднимает контейнеры и запускает весь пайплайн
└── README.md                # этот файл
```

---

## 3. `project.yaml` — конфиг системы и заготовка структуры

Один файл описывает систему (версию MODX, пакеты, настройки) и стартовую
заготовку структуры (категории, элементы, TV, дерево ресурсов). Секреты,
домен и порты — в `.env`.

> **Кто что ведёт.** Секции `modx`, `db`, `admin`, `paths`, `site`,
> `packages`, `settings`, `settings_new` — конфиг системы, его ведёт агент
> `admin-modx`. Секции `categories`, `elements`, `chunks`, `snippets`,
> `templates`, `tvs`, `resources` (шаги 30–60) — **заготовка для первого
> разворота нового сайта**. Дальше структуру ведут агенты: `architect-modx`
> в `structure.yaml`, а в MODX её создают `template-fenom` и `content-modx`
> через MCP. Скрипты 30–60 остаются рабочими, но после старта агенты эти
> секции не обновляют, и сайт может от них отличаться — это нормально.
Эталон со всеми секциями и построчными комментариями —
**`project.example.yaml`**, прочитай его перед тем, как создавать новый
`project.yaml`.

Кратко, что в нём есть:

| Секция | За что отвечает | Какой скрипт использует |
|---|---|---|
| `modx`, `db`, `admin`, `paths`, `site` | Установка ядра MODX, advanced-режим с кастомным адресом админки | `10-install-modx.php` |
| `packages` | Список пакетов: `base` (на каждый сайт) + `project` (под конкретный заказ) | `20-install-packages.php` |
| `settings` | Значения существующих системных настроек (site_name, friendly_urls и т.д.); неизвестный ключ — ошибка | `25-apply-settings.php` |
| `settings_new` | Новые настройки: `ключ: {value, namespace, area, xtype}` | `25-apply-settings.php` |
| `categories` | Дерево категорий произвольной вложенности | `30-create-categories.php` |
| `elements`, `chunks`, `snippets`, `templates` | Чанки/сниппеты/шаблоны, статичные файлы или inline-контент | `40-create-elements.php` |
| `tvs` | TV с привязкой к категориям и доступом по конкретным шаблонам | `50-create-tvs.php` |
| `resources` | Дерево страниц сайта произвольной вложенности | `60-create-resources.php` |

Значения в `project.yaml` можно писать литералами или ссылаться на `.env`
через `${VAR}`. В примере домен (`site.http_host`), admin-данные и
`paths.manager_folder` берутся из `.env`; `db.table_prefix` остаётся
литералом. `site_url` создаётся через `settings_new` из `site.http_host` и
`CADDY_HTTPS_PORT`, если не задан явно.

**Пакеты.** Элемент `packages.base`/`packages.project` — строка (`pdoTools`,
последняя версия с modx.com) или объект `{name, version, provider}`.
`version` — хвост сигнатуры с релизом (`"3.0.2-pl"`): Gitify v2 ищет пакет
по точной сигнатуре `pdotools-3.0.2-pl`. Ограничение Gitify: понизить
версию он не умеет — если стоит более новая, пакет пропускается.

**Пакеты из других репозиториев (modstore.pro и т.п.).** Нужны логин и ключ
репозитория. Ключ — строка из личного кабинета, выдаётся для домена сайта.

```yaml
# project.yaml
packages:
  project:
    - { name: miniShop2, provider: modstore.pro }
  providers:
    modstore.pro:
      service_url: https://modstore.pro/extras/
      username: ${MODSTORE_USERNAME}
      api_key: ${MODSTORE_API_KEY}
```

```sh
# .env (не коммитится)
MODSTORE_USERNAME=you@example.com
MODSTORE_API_KEY=<ключ>
```

Затем `./install.sh --only=20`. Шаг 20 создаёт или обновляет поставщика в
базе MODX (по имени) с логином и ключом из `.env`, после чего Gitify ставит
пакеты; в `site/.gitify` и в файлы ключ не пишется. Пустой логин или ключ —
ошибка до установки. Платные пакеты ставятся только на домен, на который
куплена лицензия; у prod свой `.env` с ключом prod-домена. Поставщик с ключом —
настройка окружения: в «Изменения для деплоя» он не записывается.

**Версия MODX.** `modx.version: "^3"` подходит для нового сайта. Для
существующего проекта версию фиксируй точно (`"3.1.2"`). Если сайт уже установлен, изменение
`.env` не применится к `core/config/config.inc.php` автоматически — см.
раздел 8.

---

## 4. Пайплайн разворачивания

### Полный список шагов (в порядке выполнения)

```
10-install-modx.php       установка ядра MODX 3 (advanced, кастомная админка)
20-install-packages.php   пакеты через Gitify v2 (base + project)
25-apply-settings.php     системные настройки
30-create-categories.php  дерево категорий
40-create-elements.php    чанки, сниппеты, шаблоны
50-create-tvs.php         TV + доступ по шаблонам
60-create-resources.php   дерево ресурсов (страниц)
```

Каждый шаг читает `project.yaml` отдельно и **идемпотентен**: повторный
запуск безопасен — существующие объекты обновляются, а не дублируются.
Шаги 30→40→50→60 имеют зависимости друг от друга (TV ссылаются на
категории и шаблоны, ресурсы — на шаблоны), поэтому порядок важен при
первом развороте с нуля.

### Как запустить всё сразу

Перед первым запуском создай `.env` из `.env.example` (см. раздел 0).

```bash
./install.sh
```

Это собирает образ, поднимает контейнеры (если ещё не подняты) и прогоняет
весь пайплайн по порядку через оркестратор `scripts/run.php`.

### Частичный запуск

```bash
./install.sh --from=40     # начать с шага 40 и дальше (ядро/пакеты уже стоят)
./install.sh --only=30,40  # прогнать только конкретные шаги
```

### Запуск одного шага вручную (без оркестратора)

```bash
docker compose exec web bash
cd /scripts
php 60-create-resources.php /project.yaml
```

Если запускаешь шаг вручную от root, после выхода из контейнера верни
владельца файлов (команда выполняется на хосте):

```bash
docker compose exec web chown -R "$(id -u):$(id -g)" /var/www/html
```

---

## 5. Как работает обработка ошибок (важно для агента)

Каждый скрипт шагов 30-60 перед сохранением **валидирует все ссылки**
(имена категорий, шаблонов) и **только потом** что-либо создаёт/меняет в
базе. Если находит проблему:

- ничего из проблемного узла не сохраняется (ни частично, ни "временно
  без категории/шаблона");
- ошибка добавляется в список, выполнение **не прерывается на первой же
  ошибке** — собираются сразу все проблемы по всему файлу;
- в конце печатается сводка всех ошибок, и скрипт завершается с
  **ненулевым кодом возврата**.

Практическое следствие: если `./install.sh` или отдельный `php N-....php`
завершился с ошибкой — смотри в вывод, там будет явный список вида
`категория 'TV/SEO' не найдена` или `шаблон 'home' не найден (опечатка?)`.
Правь `project.yaml`, перезапускай — это безопасно благодаря
идемпотентности.

**Для агента**: если тебе поручили развернуть сайт по ТЗ —
1. открой `project.example.yaml`, пойми формат каждой секции;
2. скопируй `.env.example` в `.env` и заполни `APP_DOMAIN`,
   `MYSQL_ROOT_PASSWORD`, `MODX_ADMIN_USER`, `MODX_ADMIN_EMAIL`,
   `MODX_ADMIN_PASSWORD`, `MODX_MANAGER_FOLDER` (и порты, если нужны);
3. заполни/создай `project.yaml` под конкретное ТЗ (названия страниц,
   шаблонов, TV и т.д. — из текста задачи);
4. запусти `./install.sh`;
5. если код возврата ненулевой — прочитай сводку ошибок, поправь
   `project.yaml` или `.env` именно в тех местах, на которые указывает
   ошибка, и запусти снова;
6. не нужно ничего удалять/чистить вручную перед повторным запуском —
   скрипты сами обновляют существующие объекты.

---

## 6. Разработка вёрстки

Вёрстка (pug + scss + js, gulp) лежит в `templates/v1/`: исходники в
`src/`, статичные html-страницы для просмотра — в `build/`. Собирается в
отдельном сервисе `node` (profile `tools`): не в `web` и не на хосте.
Готовые ассеты gulp кладёт сразу в `site/assets/templates/v1/` (в MODX —
`/assets/templates/v1/`). Файлы создаются от `APP_UID:APP_GID`.

```bash
docker compose run --rm node npm ci          # зависимости (один раз и после правки package-lock.json)
docker compose run --rm node npx gulp prod   # разовая сборка: build/ + site/assets/templates/v1/
```

Для человека — dev-режим с browser-sync и пересборкой при изменениях
(открыть `http://<IP VM>:${PREVIEW_PORT}`, по умолчанию 3000):

```bash
docker compose run --rm --service-ports node npx gulp
```

> Агенты запускают только `npx gulp prod`: `npx gulp` без `prod` не
> завершается (watch).

> **arm64-хост** (VPS на ARM, Apple Silicon в VM): сервис `node` работает
> как `linux/amd64` через эмуляцию (`qemu-user-static` + `binfmt-support`
> на хосте), потому что у phantomjs-prebuilt и optipng-bin нет сборок под
> linux/arm64. Эмуляция медленнее: `npm ci` ~6 мин, `gulp prod` ~1 мин.
> На x86_64-хосте всё работает нативно, qemu не нужен.

## 7. Полезные команды

```bash
# проверить подстановку переменных (вывод содержит секреты — не публиковать)
docker compose config

# статус контейнеров
docker compose ps

# логи конкретного контейнера
docker compose logs -f web
docker compose -f ~/modx-proxy/docker-compose.yml logs -f caddy   # общий прокси

# экспорт корневого CA (для HTTPS на macOS), один на все проекты
bash scripts/dev-proxy.sh ca

# прокси, слоты и запущенные стеки машины
bash scripts/dev-proxy.sh status

# зайти в контейнер
docker compose exec web bash

# пересобрать образ (после правок Dockerfile/supervisord.conf/site.conf)
docker compose build --no-cache web
docker compose up -d --force-recreate web

# полный передёрг (контейнер + образ)
docker compose down
docker compose up -d --build

# остановить всё, НЕ удаляя базу
docker compose down

# остановить и удалить базу проекта (осторожно: данные пропадут; CA общего прокси не затрагивается)
docker compose down -v
```

---

## 8. Известные нюансы (из опыта настройки этого окружения)

- **`Dockerfile`** лежит в `infra/`, поэтому в `docker-compose.yml` сборка
  задана через `context: ./infra`. Если переименуешь файл обратно в
  `Containerfile`, добавь `dockerfile: Containerfile` — Docker это
  поддерживает, но `Dockerfile` привычнее.
- **UID/GID и права** — см. раздел 1. Если файлы в `site/` всё-таки стали
  root-овыми (например, после ручного запуска от root), исправь:
  `sudo chown -R "$USER:$USER" site` или просто перезапусти `./install.sh`.
- **`:Z` в монтированиях** — метка SELinux. На Debian SELinux обычно
  выключен, и Docker её игнорирует; на Fedora/RHEL она нужна. Убирать не
  обязательно.
- **`nginx.conf` нельзя подменять целиком** — подключается как
  `/etc/nginx/conf.d/default.conf` (а не `/etc/nginx/nginx.conf`), чтобы не
  затирать обязательную структуру главного конфига (`http {}`, `events {}`).
- **`fastcgi_param HTTP_HOST $http_host;`** обязателен в блоке
  `location ~ \.php$` — без него PHP не видит домен из запроса, и MODX
  генерирует ссылки на неправильный хост.
- **HTTPS за Caddy** — Caddy терминирует TLS и передаёт
  `X-Forwarded-Proto: https`; nginx через `map` выставляет `HTTPS=on` и
  `SERVER_PORT=443`. Если этого не сделать, MODX будет генерировать
  `http://`-ссылки.
- **Caddy и локальный CA** — Caddy использует собственный CA. После первого
  запуска экспортируй `root.crt` и добавь его в Keychain macOS (см. раздел 1).
  CA лежит в томе общего прокси (`modx-proxy_caddy_data`): `docker compose down -v` проекта его не
  трогает. Удалить этот том — значит доверять новый CA заново на хосте и macOS.
- **Caddy и порты <1024** — официальный образ обычно справляется сам; если в
  логах `permission denied` при bind 80/443, добавь сервису `caddy`
  `cap_add: [NET_BIND_SERVICE]` или запусти его от root.
- **UTM IP** — если IP VM изменится, обнови `/etc/hosts` на macOS (или
  настрой статический IP в VM). Caddy слушает `0.0.0.0`, поэтому в compose
  менять ничего не нужно.
- **Firewall в VM** — если включён `ufw`, разреши 80/443 с сети UTM:
  ```bash
  sudo ufw allow from 192.168.64.0/24 to any port 80 proto tcp
  sudo ufw allow from 192.168.64.0/24 to any port 443 proto tcp
  ```
- **`web` не публикует 80/443** — снаружи их держит Caddy. `127.0.0.1:8080`
  оставлен для отладки с самой VM; с macOS используй домен.
- **phpMyAdmin и browser-sync** — опубликованы на `APP_BIND_IP` (8081 и
  3000), чтобы открываться с macOS. Если не нужны снаружи VM, поставь
  `APP_BIND_IP=127.0.0.1`.
- **Composer 2.10+ блокирует пакеты с security advisories по умолчанию** —
  если при сборке падает ошибка про `policy.advisories.block`, это не
  баг конфигурации, а новая фича Composer; обходится через
  `composer config policy.advisories.block false` или точечным игнором
  конкретных advisory ID.
- **Gitify v2** (`modmore/gitify:^2`) — единственный протестированный
  здесь инструмент для `package:install` на MODX 3 (его более старые
  версии только под MODX 2). Требует `symfony/yaml:^5.4` именно этой
  мажорной версии — конфликтует с `^7.0`.
- **Статичные элементы** (`static_file` в `chunks`/`snippets`/`templates`)
  пишутся с `source = elements.default_source` (стандартный Filesystem,
  id 1, basePath пустой = корень сайта) и `static_file =
  core/elements/<путь>` — путь от корня сайта, одинаковый на dev и prod.
  Шаг 40 проверяет, что у источника пустой относительный basePath.
  `source = 0` не используется: MODX 3 (`modElement::getSourceFile`) ищет
  относительный путь от текущей папки процесса, а затем в
  `core/components/` — из менеджера и `connectors/` файл не находится;
  абсолютный путь ломается на сервере с другим корнем.
- **nginx в образе `web`** — `sites-enabled/default` из пакета Debian
  удаляется в Dockerfile, а `site.conf` объявлен `default_server`. Иначе
  дефолтный сервер перехватывает запросы и отдаёт 403.
- **Скрипты пайплайна — от root** (`docker compose exec -T web php /scripts/…`):
  они подключают `/root/.composer/vendor/autoload.php` (Gitify, symfony/yaml).
  Свои PHP-команды агенты запускают от `www-data` (`-u www-data`).
- **`docker compose down -v` удаляет volume с базой проекта.** Для
  повседневной остановки используй `docker compose down` без `-v`.
- **Уже установленный сайт** — `.env` и `${VAR}` применяются только на
  шаге установки. Если MODX уже стоит, изменение `MODX_ADMIN_USER`/
  `MODX_ADMIN_EMAIL`/`MODX_MANAGER_FOLDER` не обновит пользователя/URL:
  нужна переустановка (`./install.sh` на чистой БД) или ручная правка в
  MODX. Для домена/`site_url` поправь `site/core/config/config.inc.php`
  (`$http_host`) и настройку `site_url`, очисти `site/core/cache/`.
- **`${VAR}` в `project.yaml`** — подставляется из `.env` при запуске
  скриптов. Если переменная не задана, `loadProjectConfig()` завершится с
  ошибкой. Литеральные значения остаются как есть.
- **Что из `site/` в Git** — только `site/core/elements/` (статичные
  элементы) и `site/assets/templates/` (собранные ассеты): деплой берёт
  изменения файлов из `git diff`. Остальное, включая
  `core/config/config.inc.php` с паролем БД, игнорируется. Проверка:
  `git check-ignore -v site/core/config/config.inc.php .env` (игнорируются)
  и `git check-ignore site/core/elements/x.tpl` (пусто — не игнорируется).
- **`docker compose config` печатает секреты** — не публикуй его вывод.
- **Смена `APP_DOMAIN`/`CADDY_HTTPS_PORT`** — Caddy и `site_url` обновятся
  из `.env` при следующем запуске, но `$http_host` в уже установленном
  `core/config/config.inc.php` нужно поправить вручную или переустановить
  сайт.
- **Смена `MYSQL_ROOT_PASSWORD` при существующем volume** — старый пароль
  останется в БД; нужен `docker compose down -v` и переустановка (база не
  сохраняется) либо ручная смена пароля MySQL.
- **Значения с `$`/пробелами в `.env`** — бери в кавычки, иначе shell при
  `source` и Docker Compose интерпретируют их по-разному.

---

## 9. Импорт существующего сайта

Для работы с сайтом, который уже живёт на хостинге (режим `pull` агента
`deploy-modx`). Запускается **на хосте**:

```bash
scripts/import-site.sh [--force] [--charset=utf8] [--dry-run] <архив .tgz|.zip> <дамп .sql|.sql.gz>
```

- **Вход:** архив файлов сайта и дамп БД. Корень сайта в архиве может быть
  вложен в папку (ищется по `config.core.php` + `index.php`); `core/`,
  вынесенный за корень, тоже находится и кладётся в `site/core/`.
- **Защита:** если в `site/` есть файлы или в базе есть таблицы — скрипт
  останавливается (код 3). С `--force` сначала делает бэкап:
  `backups/db-<время>.sql.gz` и `backups/site-<время>.tgz`. `--dry-run` —
  только проверки, ничего не меняет.
- **Кодировка** дампа берётся из `SET NAMES` в дампе, иначе `utf8mb4`;
  можно задать `--charset=`.
- **Перенастройка под dev** (`scripts/lib/import-dev-config.php` в
  контейнере `web`, значения из `.env`):
  - `core/config/config.inc.php`: хост `db`, база/пользователь/пароль из
    `.env`, все пути под `/var/www/html/…`, URL от `/`, `$http_host` =
    `APP_DOMAIN`, `$https_port`;
  - `config.core.php` в корне, в папке менеджера и в `connectors/`;
  - `site_url`, `http_host`, `base_url` контекста `web` (SQL в базу dev,
    префикс таблиц — из `config.inc.php`). Другие контексты со своими
    доменами не меняются — скрипт их перечислит.
- Чистит `site/core/cache/`, отдаёт файлы `APP_UID:APP_GID`.
- **Печатает** версию MODX (2.x/3.x), требуемую версию PHP и предупреждает,
  если `PHP_VERSION` в `.env` не подходит (тогда поправь `.env` и
  `docker compose build web && docker compose up -d web`).
- В конце — список «Изменено только для dev» (`file:…`, `setting:web:…`)
  для `docs/agents/dev-only.txt`. При следующем pull это повторяется.

Пароль БД в командную строку хоста не попадает: mysql в контейнере `db`
берёт его из окружения контейнера.

Логин в менеджер после импорта — тот же, что на prod. Пайплайн
`./install.sh` для импортированного сайта не нужен: шаг 10 увидит
`config.inc.php` и пропустится, а шаги 30–60 — заготовка для нового сайта.

---

## 10. ИИ-агенты на хосте: AGENTS.md, скиллы, MCP

Агенты (Claude Code, Codex, OpenCode) запускаются **на хосте VPS** из корня
проекта. Сайт — в Docker. Правила:

- пути и параметры проекта — `AGENTS.md`; общие правила конвейера (задачи,
  «Изменения для деплоя», владельцы элементов, снимки, релизы) —
  `docs/agents/PROTOCOL.md`;
- PHP, composer, mysql — только через контейнеры:
  `docker compose exec -T -u www-data web <команда>` (скрипты пайплайна —
  от root, через `./install.sh`);
- на prod изменения выкладывает только `deploy-modx`; секреты сервера — в
  `.env.deploy` (не в Git);
- порядок работы с prod (Dev → prod) и что из агентских файлов идёт в Git —
  `docs/agents/PROTOCOL.md`, разделы 12 «Dev → prod» и 14 «Git и агентские файлы» (вариант — строка `Git:` в `AGENTS.md`).

### Хост

Нужны: `docker` (пользователь в группе `docker`), `git`, `python3` +
`python3-yaml` (скрипты `audit-modx`), `rsync`, `ssh`, `curl`, `unzip`,
`shellcheck` (по желанию) и **Node.js 18+ только для MCP** (`npx`; подойдёт
и Node из `fnm`). Глобальных npm-пакетов не нужно. Вёрстка на хосте не
собирается — сервис `node` (раздел 6). На arm64-хосте сервис `node` работает
в эмуляции `linux/amd64` (нужны `qemu-user-static` и `binfmt-support`):
в вёрстке есть пакеты с x86-бинарниками (phantomjs, optipng).

Домен dev должен резолвиться и на самом хосте, а сертификат Caddy —
быть доверенным (для `curl` без `-k` и для MCP):

```bash
echo "127.0.0.1 <APP_DOMAIN>" | sudo tee -a /etc/hosts
bash scripts/dev-proxy.sh ca      # ./caddy-root.crt — CA общего прокси, один на все проекты
sudo install -m 0644 caddy-root.crt /usr/local/share/ca-certificates/caddy-modx-dev.crt
sudo update-ca-certificates
```

Node не использует системное хранилище — для него
`NODE_EXTRA_CA_CERTS=/usr/local/share/ca-certificates/caddy-modx-dev.crt`
(его выставляет `scripts/mcp-dev.sh`). После `docker compose down -v` CA
Caddy пересоздаётся — повтори эти шаги.

### Скиллы и агенты

Что делает каждый скилл, как агенты передают друг другу работу и
примеры заданий — в **`GUIDE.md`**. Агенты (координатор `modx-lead` и
исполнители), их модели, права и сборка под клиентов — в **`.agents/README.md`**.

Скиллы MODX (`audit-modx`, `admin-modx`, `architect-modx`, `template-fenom`,
`backend-master`, `content-modx`, `frontend-master`, `seo-modx`, `qa-modx`,
`deploy-modx`) хранятся в проекте, в **`.agents/skills/<скилл>/`** (`SKILL.md`,
`reference/` — редкие режимы, `scripts/`) и коммитятся вместе с ним. Это
исходники: правки скиллов делаются здесь. Отключённые скиллы (`migrate-modx`)
лежат в `.agents/archive/` — агенты их не видят.

Агенты собираются из `.agents/agents/` одной командой (после clone и после
правки агентов или `models.toml`):

```bash
python3 .agents/kit/build-agents.py   # .opencode/agents, .claude/agents, .codex/agents, ссылка .claude/skills
```

| Клиент | Скиллы | Агенты |
|---|---|---|
| Codex | `.agents/skills/` — находит сам | `.codex/agents/*.toml` |
| OpenCode | `.agents/skills/` или `.claude/skills/` | `.opencode/agents/*.md` (координатор — Tab → `modx-lead`) |
| Claude Code | `.claude/skills` → ссылка на `.agents/skills` | `.claude/agents/*.md` (`claude --agent modx-lead`) |

**Модели.** В OpenCode агентам можно назначить **любые модели** любых провайдеров,
которые подключены в OpenCode: Anthropic, OpenAI, Google, OpenRouter, DeepSeek, GLM,
MiniMax, локальные (Ollama, LM Studio) и т. д. Модель задаётся для каждого агента
отдельно в `.agents/agents/models.toml` (секция `[opencode.<профиль>]`) в формате
`провайдер/модель` — точный id смотрите в `opencode models`. Пустое значение — агент
работает на модели текущей сессии. После правки — `python3 .agents/kit/build-agents.py`.
Ограничения: модель должна уметь вызывать инструменты (tool calling); слабые и дешёвые
модели хуже держат длинные скиллы — `modx-developer` (в составе `lite` у него четыре скилла),
`devops-engineer` и координатора `modx-lead` лучше отдавать сильным моделям. Состав команды
(`lite` — 5 агентов, `full` — 9) задаётся строкой `Состав:` в `AGENTS.md`. Claude Code работает только с моделями Claude, Codex —
только с моделями OpenAI (секции `[claude]` и `[codex]`).

Нужен Python 3.11+ (`tomllib`). Скрипты скиллов (`audit-modx/scripts/*.py`,
`template-fenom/scripts/*.py`, `deploy-modx/scripts/*.py`) запускаются на
хосте через `python3 -I`, `modx_inventory.php` — в контейнере `web` (см.
скилл `audit-modx`).

### MCP dev (`modx-dev`)

Пакет `modx3mcp` (релизы https://github.com/rumata-estor/modx3-mcp, для
MODX 2.8 — `modx2mcp`) ставится на dev как обычный транспортный пакет и
**не деплоится** (`docs/agents/dev-only.txt`):

```bash
# скачать modx3mcp-<версия>-pl.transport.zip и SHA256SUMS из релиза, сверить:
sha256sum -c --ignore-missing SHA256SUMS
cp modx3mcp-<версия>-pl.transport.zip site/core/packages/
docker compose exec -T -w /var/www/html web gitify package:install --local
```

Затем в менеджере (Компоненты → MODX MCP) или в системных настройках
namespace `modxmcp`: `modxmcp.enabled = 1`; на dev — пустой
`modxmcp.disabled_groups` (все группы). `require_https` остаётся включённым:
nginx передаёт PHP `HTTPS=on` за Caddy. Токен `modxmcp.api_token` и адрес
API — в `.env`:

```
MODX_MCP_SITE_URL=https://<APP_DOMAIN>/assets/components/modxmcp/api.php
MODX_MCP_TOKEN=<токен>
```

Claude Code подключает сервер из `.mcp.json` (scope project, в Git, без
секретов): `bash scripts/mcp-dev.sh` читает из `.env` только
`MODX_MCP_*`, ставит `NODE_EXTRA_CA_CERTS` и запускает
`npx -y github:rumata-estor/modx3-mcp#v1.2.4` (версия — `MODX_MCP_VERSION`).
При первом запуске `claude` в проекте подтверди сервер `modx-dev`
(или `/mcp`). Проверка: `claude mcp list` → `modx-dev … Connected`.
Для Codex/OpenCode используй ту же команду: `bash <проект>/scripts/mcp-dev.sh`.
