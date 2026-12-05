#!/usr/bin/env bash
# Импорт существующего сайта MODX (2.x/3.x) с хостинга в dev-окружение.
# Запускается на ХОСТЕ из корня проекта (или откуда угодно — сам перейдёт в него).
#
#   scripts/import-site.sh [опции] <архив файлов .tgz|.tar.gz|.zip> <дамп .sql|.sql.gz>
#
# Опции:
#   --force           перезаписать непустые site/ и базу (сначала бэкап в backups/)
#   --charset=NAME    кодировка дампа (по умолчанию — из SET NAMES в дампе, иначе utf8mb4)
#   --dry-run         только проверки (файлы, защита от перезаписи), ничего не менять
#
# Что делает:
#   1. Защита: если site/ не пуст или в базе есть таблицы — стоп без --force.
#      С --force: дамп текущей базы и архив site/ в backups/.
#   2. Распаковывает архив (корень может быть вложен в папку; вынесенный core/ тоже ищется),
#      кладёт сайт в site/, импортирует дамп в контейнер db.
#   3. Перенастраивает копию под dev (scripts/lib/import-dev-config.php): config.inc.php,
#      config.core.php (корень, менеджер, connectors), site_url/http_host/base_url контекста web.
#   4. Чистит core/cache/, отдаёт файлы APP_UID:APP_GID, печатает версии MODX/PHP
#      и список изменений «только для dev» (для docs/agents/dev-only.txt).
#
# Секреты не печатаются: пароль БД берётся из окружения контейнеров (.env).
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
cd "$PROJECT_DIR"

FORCE=0
DRY_RUN=0
CHARSET=""
FILES_ARCHIVE=""
DB_DUMP=""

usage() {
	sed -n '2,21p' "$0" | sed 's/^# \{0,1\}//'
	exit "${1:-2}"
}

die() { echo "ОШИБКА: $*" >&2; exit 1; }
log() { echo "==> $*"; }

for arg in "$@"; do
	case "$arg" in
		--force) FORCE=1 ;;
		--dry-run) DRY_RUN=1 ;;
		--charset=*) CHARSET="${arg#--charset=}" ;;
		-h|--help) usage 0 ;;
		-*) echo "Неизвестная опция: $arg" >&2; usage ;;
		*)
			if [ -z "$FILES_ARCHIVE" ]; then FILES_ARCHIVE="$arg"
			elif [ -z "$DB_DUMP" ]; then DB_DUMP="$arg"
			else echo "Лишний аргумент: $arg" >&2; usage
			fi ;;
	esac
done

if [ -z "$FILES_ARCHIVE" ] || [ -z "$DB_DUMP" ]; then usage; fi
[ -f "$FILES_ARCHIVE" ] || die "нет файла архива: $FILES_ARCHIVE"
[ -f "$DB_DUMP" ] || die "нет файла дампа: $DB_DUMP"
FILES_ARCHIVE="$(cd "$(dirname "$FILES_ARCHIVE")" && pwd)/$(basename "$FILES_ARCHIVE")"
DB_DUMP="$(cd "$(dirname "$DB_DUMP")" && pwd)/$(basename "$DB_DUMP")"

case "$FILES_ARCHIVE" in
	*.tgz|*.tar.gz|*.zip) ;;
	*) die "архив файлов должен быть .tgz, .tar.gz или .zip" ;;
esac
case "$DB_DUMP" in
	*.sql|*.sql.gz) ;;
	*) die "дамп должен быть .sql или .sql.gz" ;;
esac

[ "$(id -u)" -ne 0 ] || die "не запускай от root: файлы в site/ должны принадлежать пользователю"
[ -f .env ] || die "нет .env (cp .env.example .env)"

# .env читаем только ради несекретных значений; пароль в командах не используется.
set -a
# shellcheck disable=SC1091
. ./.env
set +a
: "${APP_DOMAIN:?APP_DOMAIN не задан в .env}"
MYSQL_DATABASE="${MYSQL_DATABASE:-modx}"
APP_UID="${APP_UID:-$(id -u)}"
APP_GID="${APP_GID:-$(id -g)}"
case "$MYSQL_DATABASE" in
	*[!A-Za-z0-9_]*) die "MYSQL_DATABASE должен состоять из латиницы, цифр и _" ;;
esac

dc() { docker compose "$@"; }
# mysql в контейнере db: пароль root — из окружения самого контейнера.
# shellcheck disable=SC2016  # $… раскрывается внутри контейнера, не на хосте
db_mysql() { dc exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot "$@"' mysql "$@"; }
# shellcheck disable=SC2016
db_dump() { dc exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot "$@"' mysqldump "$@"; }

docker info >/dev/null 2>&1 || die "Docker недоступен (пользователь в группе docker?)"

log "Поднимаю db и web"
dc up -d --wait db web >/dev/null

# --- 1. Защита от перезаписи ---
SITE_FILES="$(find site -mindepth 1 -maxdepth 1 ! -name .gitkeep 2>/dev/null | head -n 5 || true)"
DB_TABLES="$(db_mysql -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${MYSQL_DATABASE}'")"
DB_TABLES="${DB_TABLES//[^0-9]/}"

echo "site/: $( [ -n "$SITE_FILES" ] && echo 'не пуст' || echo 'пуст' ); база ${MYSQL_DATABASE}: ${DB_TABLES:-0} таблиц"

if [ -n "$SITE_FILES" ] || [ "${DB_TABLES:-0}" -gt 0 ]; then
	if [ "$FORCE" -ne 1 ]; then
		echo "Сайт или база уже есть — импорт их ЗАМЕНИТ. Остановлено." >&2
		echo "Повтори с --force: перед заменой будут сделаны бэкапы в backups/." >&2
		exit 3
	fi
fi

if [ "$DRY_RUN" -eq 1 ]; then
	echo "--dry-run: проверки пройдены, ничего не изменено."
	exit 0
fi

TS="$(date +%Y%m%d-%H%M%S)"
mkdir -p backups
WORK="$(mktemp -d "$PROJECT_DIR/backups/.import-$TS.XXXX")"
trap 'rm -rf "$WORK"' EXIT

# --- 2. Распаковка (до любых изменений: битый архив не должен стереть site/) ---
log "Распаковываю архив"
mkdir -p "$WORK/x"
case "$FILES_ARCHIVE" in
	*.zip) unzip -q "$FILES_ARCHIVE" -d "$WORK/x" ;;
	*) tar -xzf "$FILES_ARCHIVE" -C "$WORK/x" ;;
esac

# Корень сайта — самая неглубокая папка с config.core.php и index.php
SRC_ROOT=""
while IFS= read -r f; do
	d="$(dirname "$f")"
	if [ -f "$d/index.php" ]; then SRC_ROOT="$d"; break; fi
done < <(find "$WORK/x" -name config.core.php -printf '%d %p\n' | sort -n | cut -d' ' -f2-)
[ -n "$SRC_ROOT" ] || die "в архиве не найден корень MODX (config.core.php + index.php)"
echo "Корень сайта в архиве: ${SRC_ROOT#"$WORK/x"}/"

SRC_CORE="$SRC_ROOT/core"
if [ ! -f "$SRC_CORE/config/config.inc.php" ]; then
	# core вынесен за корень — ищем в архиве
	found="$(find "$WORK/x" -path '*/core/config/config.inc.php' | head -n 1)"
	[ -n "$found" ] || die "в архиве нет core/config/config.inc.php (core вынесен и не попал в архив?)"
	SRC_CORE="$(dirname "$(dirname "$found")")"
	echo "core/ вынесен за корень, найден: ${SRC_CORE#"$WORK/x"}/ — кладу в site/core/"
fi

# Кодировка дампа
read_dump_head() {
	case "$DB_DUMP" in
		*.gz) gzip -dc "$DB_DUMP" | head -c 20000 || true ;;
		*) head -c 20000 "$DB_DUMP" ;;
	esac
}
if [ -z "$CHARSET" ]; then
	CHARSET="$(read_dump_head | grep -oiE 'SET NAMES [a-z0-9_]+' | head -n 1 | awk '{print $3}' || true)"
	CHARSET="${CHARSET:-utf8mb4}"
fi
case "$CHARSET" in
	*[!A-Za-z0-9_]*) die "некорректная кодировка: $CHARSET" ;;
esac
echo "Кодировка дампа: $CHARSET"

# --- Бэкап текущего состояния (только с --force) ---
if [ -n "$SITE_FILES" ] || [ "${DB_TABLES:-0}" -gt 0 ]; then
	if [ "${DB_TABLES:-0}" -gt 0 ]; then
		log "Бэкап базы → backups/db-$TS.sql.gz"
		db_dump --single-transaction --quick --routines --default-character-set=utf8mb4 "$MYSQL_DATABASE" | gzip > "backups/db-$TS.sql.gz"
		gzip -t "backups/db-$TS.sql.gz"
	fi
	if [ -n "$SITE_FILES" ]; then
		log "Бэкап site/ → backups/site-$TS.tgz (без core/cache)"
		tar -czf "backups/site-$TS.tgz" --exclude=./core/cache -C site .
	fi
fi

# --- Файлы ---
log "Кладу файлы в site/"
mkdir -p site
dc exec -T -u root web sh -c 'find /var/www/html -mindepth 1 -delete'
cp -a "$SRC_ROOT"/. site/
if [ "$SRC_CORE" != "$SRC_ROOT/core" ]; then
	rm -rf site/core
	cp -a "$SRC_CORE" site/core
fi

# --- База ---
log "Импортирую дамп в базу ${MYSQL_DATABASE}"
db_mysql -e "DROP DATABASE IF EXISTS \`${MYSQL_DATABASE}\`; CREATE DATABASE \`${MYSQL_DATABASE}\` CHARACTER SET ${CHARSET};"
case "$DB_DUMP" in
	*.gz) gzip -dc "$DB_DUMP" | db_mysql --default-character-set="$CHARSET" "$MYSQL_DATABASE" ;;
	*) db_mysql --default-character-set="$CHARSET" "$MYSQL_DATABASE" < "$DB_DUMP" ;;
esac

# --- 3. Перенастройка под dev ---
log "Перенастраиваю конфиги и контекст web под dev"
RESULT="$(dc exec -T -u www-data web php /scripts/lib/import-dev-config.php)"
getv() { printf '%s\n' "$RESULT" | sed -n "s/^$1=//p"; }

# --- 4. Кэш и владелец ---
log "Чищу core/cache/ и выставляю владельца ${APP_UID}:${APP_GID}"
# shellcheck disable=SC2016
dc exec -T -u root web sh -c 'rm -rf /var/www/html/core/cache/* && chown -R "$1:$2" /var/www/html' sh "$APP_UID" "$APP_GID"

MODX_VERSION="$(getv MODX_VERSION)"
PHP_MIN="$(getv PHP_MIN)"
MANAGER="$(getv MANAGER_FOLDER)"
CONNECTORS="$(getv CONNECTORS_FOLDER)"
CTX_OTHER="$(getv CTX_OTHER)"
ENV_PHP="${PHP_VERSION:-8.2}"

echo
echo "================ Итог импорта ================"
echo "MODX:          ${MODX_VERSION:-не определена}"
echo "Префикс таблиц: $(getv TABLE_PREFIX)   кодировка БД: $(getv DB_CHARSET)"
echo "Менеджер:      https://${APP_DOMAIN}/${MANAGER}/"
echo "PHP в образе:  ${ENV_PHP} (PHP_VERSION в .env)"
case "$MODX_VERSION" in
	2.*)
		echo "PHP для сайта: MODX 2.8.x работает на PHP 7.2–8.0 (часть пакетов под MODX 2 не работает на 8.x)."
		case "$ENV_PHP" in
			7.*|8.0) ;;
			*) echo "ВНИМАНИЕ: MODX 2 на PHP ${ENV_PHP} — вероятны ошибки. Поставь PHP_VERSION=7.4 (или 8.0) в .env и пересобери web:"
			   echo "  docker compose build web && docker compose up -d web" ;;
		esac ;;
	3.*)
		echo "PHP для сайта: не ниже ${PHP_MIN:-7.4} (composer platform_check)."
		if [ -n "$PHP_MIN" ] && [ "$(printf '%s\n%s\n' "$PHP_MIN" "$ENV_PHP" | sort -V | head -n 1)" != "$PHP_MIN" ]; then
			echo "ВНИМАНИЕ: PHP_VERSION=${ENV_PHP} ниже требуемой ${PHP_MIN}. Поправь .env и пересобери web."
		fi ;;
esac
if [ -n "$CTX_OTHER" ]; then
	echo "ВНИМАНИЕ: у других контекстов свои домены (${CTX_OTHER}) — не менялись, реши вручную."
fi

echo
echo "--- Изменено только для dev (в docs/agents/dev-only.txt, при следующем pull повторить) ---"
echo "file:core/config/config.inc.php   # $(getv CONFIG_CHANGED)"
IFS=',' read -r -a core_files <<< "$(getv CORE_FILES)"
for f in "${core_files[@]}"; do [ -n "$f" ] && echo "file:$f"; done
IFS=',' read -r -a ctx <<< "$(getv CTX_CHANGED)"
for c in "${ctx[@]}"; do [ -n "$c" ] && echo "setting:$c"; done
echo "# очищен core/cache/; connectors: ${CONNECTORS}/"

# .gitignore из архива могут скрыть core/elements или assets/templates от git проекта
if git -C "$PROJECT_DIR" rev-parse --is-inside-work-tree >/dev/null 2>&1; then
	hidden="$(git -C "$PROJECT_DIR" check-ignore -v site/core/elements/x.tpl site/assets/templates/x.css 2>/dev/null | grep -v '^\.gitignore:' || true)"
	if [ -n "$hidden" ]; then
		echo
		echo "ВНИМАНИЕ: .gitignore из архива сайта скрывают от git элементы/ассеты:"
		printf '%s\n' "$hidden"
		echo "Поправь или удали эти .gitignore (правила для site/ — в .gitignore проекта)."
	fi
fi
echo
echo "Проверь: curl -sI https://${APP_DOMAIN}/ и вход в менеджер."
