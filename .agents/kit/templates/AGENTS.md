# AGENTS.md — <Название проекта>

<!-- Заполни <угловые скобки>, ненужные строки удали. Строки «Ключ: значение» скиллы читают дословно —
     ключи не переименовывай; значения пока нет — `<пока не указан>`. Этот комментарий потом удали. -->

Значения этого проекта для агентов. Общие правила — `docs/agents/PROTOCOL.md` (читать по разделам);
этот файл важнее протокола и скиллов.

## Проект

Режим: new                       # new | existing | migration
Состав: lite                     # lite — визитка/корпоративный; full — магазин, интеграции, existing/migration
Первый релиз: не было            # не было | ГГГГ-ММ-ДД — до первого релиза «Изменения для деплоя» не ведутся
MODX: 3.2.4-pl
Протокол агентов: docs/agents/PROTOCOL.md
Агенты: .agents/README.md (модели — .agents/agents/models.toml; сборка — python3 .agents/kit/build-agents.py; меняет modx-lead после «да» человека)
Текущее состояние: docs/agents/tasks/_INDEX.md
Git: A                           # A — репозиторий ваш | B — репозиторий клиента (PROTOCOL.md, раздел 14)

## О сайте

Клиент: <компания, чем занимается, 1–2 предложения>
Тип сайта: <визитка | корпоративный | каталог | магазин | лендинг>
Цель сайта: <заявки | продажи | ...>
Аудитория: <кто приходит и что ищет>
Языки: ru

## Исходные материалы

ТЗ: docs/brief/tz.md
Решения по сайту: docs/brief/decisions.md (важнее ТЗ)
Референсы: docs/brief/references/ (скриншоты к задачам вёрстки — docs/screenshots/)
Вёрстка: templates/v1
Контент: content/ (`content/pages/<alias>.md`, `content/<раздел>/<alias>.md`, картинки — `content/images/<раздел>/`)
Кто пишет тексты: <клиент даёт готовые | content-modx по задаче>; готовый текст в content/ приоритетнее
Генерация изображений: нет        # нет | заглушки до фото клиента | иллюстрации и фоны (скилл media-modx; только по просьбе)
Логотип и фирменные файлы: docs/brief/brand/
Внешние API: <нет | сервис, документация в docs/<…>/, ключ в .env: <ИМЯ_ПЕРЕМЕННОЙ>>
Старый сайт: <URL или нет; права на контент и фото — <чьи>>
Доступы: .env, .env.deploy (не в git, не выводить)

Чего нет в ТЗ и решениях — вопрос человеку; разделы, поля и тексты не придумывать.

## Стек и пакеты

Шаблонизатор: Fenom (pdoTools)
Пакеты обязательные: pdoTools, FormIt, MIGX
Пакеты дополнительно: <ClientConfig, miniShop3, mFilter, mSearch, ... — или «нет»>
Пакеты только dev: MODX3MCP (не деплоится, docs/agents/dev-only.txt)
Пакеты запрещены: miniShop2 и пакеты под него (msearch2, mFilter2, msOptionsPrice2 и т.п.)
Версии пакетов: в project.yaml
ЧПУ: да (friendly_urls, use_alias_path, транслитерация alias)
Язык менеджера: ru

## SEO и качество

URL: латиница, транслит, без .html, со слешем в конце у разделов
Мета: longtitle → title, description → meta description; пусто — оставить пустым и показать в отчёте
Обязательно: sitemap.xml, robots.txt, canonical (фильтры — на категорию), Open Graph, 404, BreadcrumbList, Organization<, Product>
Производительность: webp + srcset, lazy-load, шрифты локально
Доступность: alt, контраст, фокус, семантика заголовков
Браузеры: последние 2 версии Chrome, Firefox, Safari, Edge; мобильная от 360px

## Окружения

Домен dev: <dev.example.ru>
Проект Compose: <имя — COMPOSE_PROJECT_NAME в .env>
Слот dev: <N — порты 8N80/8N81/3N00/33N6; выдаёт bash scripts/dev-proxy.sh init>
Прокси dev: ~/modx-proxy (общий для всех проектов машины; PROTOCOL.md, раздел 15)
MCP dev: modx-dev (opencode.json / .mcp.json проекта)
Домен: <example.ru>
Сервер: <хостинг/VPS; SSH — `ssh <алиас>` | FTP>
Корень сайта на сервере: <~/public_html>, менеджер — </manager-папка/>
Клон git на сервере: <нет | ~/<repo> (sparse checkout `site/`, только чтение)>
Выкладка файлов: <git: push → на сервере git pull в клон → rsync из клона по списку релиза | rsync с dev-машины по списку релиза>
Бэкапы на сервере: <~/backups (вне корня сайта)>
Новая версия на сервере: <пока не указана>
PHP на сервере: <веб — 8.x; CLI и cron — полный путь, например /usr/bin/php8.3>
MySQL prod: <с сервера (хост/порт/сокет) | напрямую с dev-машины>
Секреты деплоя: .env.deploy
MCP prod: <нет | modx-prod — только чтение для всех, кроме deploy-modx>
Ограничения хостинга: <нет | например: частые SSH-подключения режутся — объединять команды>

## Пути

Корень сайта: site/
Элементы MODX: core/elements
Legacy-элементы: core/elements/legacy
Источник элементов: 1 (Filesystem, basePath пустой = корень сайта; static_file — от корня сайта)
Сниппеты: core/elements/snippets/
Плагины: core/elements/plugins/
Библиотека бэкенда: core/elements/lib/
Документация бэкенда: docs/backend/
Категория бэкенда: Backend
Архитектура MODX: docs/modx-architecture/
Изображения контента: assets/images/ (источник 1; загрузки не в git — в «Изменения для деплоя» как file)
Префикс: <prj_ — системные настройки проекта; ключи ClientConfig — cc_>
Миграция: docs/agents/migration/  # только для Режим: migration

Вёрстка: templates/v1
Исходники: templates/v1/src
Сборка: templates/v1/build
Команда сборки: docker compose run --rm node npx gulp prod
Ассеты MODX: /assets/templates/v1/

## Решения и ограничения проекта

<!-- технические решения, чтобы агенты их не пересматривали; продуктовые — в decisions.md -->

- Вёрстку правит только `frontend-master`; `template-fenom` в `templates/v1/src` не пишет.
- Чанки, сниппеты, плагины — статичные файлы в `core/elements`; шаблон в MODX — одна строка
  `{include 'file:templates/…'}`. В базе код элементов не правится.
- Параметры, которые меняет менеджер (e-mail заявок, контакты, соцсети, счётчики), — в ClientConfig.

## Окружение dev

Сайт в Docker, агенты на хосте. Docker — только `docker compose` из корня проекта (PROTOCOL.md, раздел 15). Сайт в контейнере: /var/www/html (= site/). Скрипты: /scripts, конфиг: /project.yaml.
PHP, composer: docker compose exec -T -u www-data web <команда>
mysql: docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot <база>'
Сервисы: web (php-fpm + nginx), db (MySQL 8.0), phpmyadmin, node (только docker compose run); HTTPS — общий прокси, свой caddy — только --profile standalone
Пайплайн: ./install.sh [--from=N | --only=N,M]; импорт с хостинга — scripts/import-site.sh (README)
Вёрстка: docker compose run --rm node npm ci | npx gulp prod (без watch)
project.yaml: агенты ведут секции modx, db, admin, paths, site, packages, settings, settings_new; структура — в structure.yaml
