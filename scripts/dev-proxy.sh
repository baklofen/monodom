#!/usr/bin/env bash
# Общий прокси и слоты проектов на машине (несколько сайтов одновременно).
#
#   bash scripts/dev-proxy.sh init      # этот проект: слот, COMPOSE_PROJECT_NAME, порты в .env, запись в реестр
#   bash scripts/dev-proxy.sh up        # поднять общий прокси (~/modx-proxy), если не запущен
#   bash scripts/dev-proxy.sh status    # прокси, реестр проектов, занятые порты
#   bash scripts/dev-proxy.sh ca        # экспорт корневого CA прокси в ./caddy-root.crt
#
# Слот N (0–9) задаёт порты: web 127.0.0.1:8N80, phpMyAdmin 8N81, browser-sync 3N00, MySQL 127.0.0.1:33N6.
# Слот 0 — прежние порты по умолчанию (8080, 8081, 3000, 3306).
# Реестр: ~/modx-proxy/projects.tsv (слот, проект compose, домен, папка). Каталог — MODX_PROXY_DIR.
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
PROXY_DIR="${MODX_PROXY_DIR:-$HOME/modx-proxy}"
REG="$PROXY_DIR/projects.tsv"
NET="modx-proxy"
# Имя стека прокси задаётся явно: install.sh экспортирует COMPOSE_PROJECT_NAME проекта, а у Compose
# переменная окружения важнее `name:` в файле — без -p прокси искался бы (и создавался) под именем проекта.
pcompose() { env -u COMPOSE_PROJECT_NAME docker compose -p modx-proxy -f "$PROXY_DIR/docker-compose.yml" "$@"; }

env_get() { [ -f "$PROJECT_DIR/.env" ] && sed -n "s/^$1=//p" "$PROJECT_DIR/.env" | tail -n 1 | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/" || true; }
env_set() {
	if grep -q "^$1=" "$PROJECT_DIR/.env"; then sed -i "s|^$1=.*|$1=$2|" "$PROJECT_DIR/.env"
	else printf '%s=%s\n' "$1" "$2" >> "$PROJECT_DIR/.env"; fi
}
port_busy() { ss -ltnH "sport = :$1" 2>/dev/null | grep -q .; }

ensure_dir() {
	mkdir -p "$PROXY_DIR"
	[ -f "$REG" ] || printf '# слот\tпроект\tдомен\tпапка\n' > "$REG"
	cp "$PROJECT_DIR/infra/proxy/docker-compose.yml" "$PROXY_DIR/docker-compose.yml.new"
	if [ -f "$PROXY_DIR/docker-compose.yml" ] && ! cmp -s "$PROXY_DIR/docker-compose.yml" "$PROXY_DIR/docker-compose.yml.new"; then
		echo "dev-proxy: $PROXY_DIR/docker-compose.yml отличается от шаблона этого проекта — оставлен как есть (новый — .new)" >&2
	else
		mv "$PROXY_DIR/docker-compose.yml.new" "$PROXY_DIR/docker-compose.yml"
	fi
}

cmd_up() {
	ensure_dir
	docker network inspect "$NET" >/dev/null 2>&1 || docker network create "$NET" >/dev/null
	if [ -n "$(pcompose ps -q caddy 2>/dev/null)" ]; then
		echo "Прокси уже запущен ($PROXY_DIR)."; return
	fi
	for p in 80 443; do
		if port_busy "$p"; then
			local who
			who="$(docker ps --filter "publish=$p" --format '{{.Names}}' | paste -sd, -)"
			if [ -n "$who" ]; then echo "dev-proxy: порт $p занят контейнером $who." >&2
			else echo "dev-proxy: порт $p занят процессом вне Docker (ss -ltnp)." >&2; fi
			echo "  Это не общий прокси: остановите его (старый Caddy проекта — docker compose --profile standalone rm -sf caddy в его папке) и повторите." >&2
			exit 1
		fi
	done
	pcompose up -d
	echo "Прокси запущен: $PROXY_DIR"
}

cmd_init() {
	[ -f "$PROJECT_DIR/.env" ] || { echo "dev-proxy: нет .env (cp .env.example .env)" >&2; exit 1; }
	ensure_dir
	local name domain slot used
	name="$(env_get COMPOSE_PROJECT_NAME)"
	[ -n "$name" ] || name="$(basename "$PROJECT_DIR" | tr '[:upper:]' '[:lower:]' | tr -c 'a-z0-9_\n-' '-')"
	domain="$(env_get APP_DOMAIN)"
	slot="$(awk -F'\t' -v d="$PROJECT_DIR" '$4==d {print $1}' "$REG")"
	if [ -z "$slot" ]; then
		if awk -F'\t' -v n="$name" '!/^#/ && $2==n {f=1} END{exit !f}' "$REG"; then
			echo "dev-proxy: проект compose «$name» уже есть в реестре с другой папкой — задайте COMPOSE_PROJECT_NAME в .env" >&2; exit 1
		fi
		if awk -F'\t' -v d="$domain" '!/^#/ && $3==d {f=1} END{exit !f}' "$REG"; then
			echo "dev-proxy: домен $domain уже занят другим проектом (реестр $REG)" >&2; exit 1
		fi
		slot="$(env_get DEV_SLOT)"
		used="$(awk -F'\t' '!/^#/ {print $1}' "$REG")"
		if [ -z "$slot" ] || grep -qx "$slot" <<<"$used"; then
			slot=""
			for n in 1 2 3 4 5 6 7 8 9 0; do grep -qx "$n" <<<"$used" || { slot="$n"; break; }; done
		fi
		[ -n "$slot" ] || { echo "dev-proxy: свободных слотов нет" >&2; exit 1; }
		printf '%s\t%s\t%s\t%s\n' "$slot" "$name" "$domain" "$PROJECT_DIR" >> "$REG"
	fi
	env_set COMPOSE_PROJECT_NAME "$name"
	env_set DEV_SLOT "$slot"
	env_set WEB_DEBUG_PORT "8${slot}80"
	env_set PHPMYADMIN_PORT "8${slot}81"
	env_set PREVIEW_PORT "3${slot}00"
	env_set MYSQL_PORT "33${slot}6"
	echo "Проект: $name, слот $slot, домен $domain"
	echo "Порты: web 127.0.0.1:8${slot}80, phpMyAdmin 8${slot}81, browser-sync 3${slot}00, MySQL 127.0.0.1:33${slot}6"
	if [ -z "$(env -u COMPOSE_PROJECT_NAME docker compose -p "$name" ps -q 2>/dev/null)" ]; then
		for p in "8${slot}80" "8${slot}81" "33${slot}6"; do port_busy "$p" && echo "  ВНИМАНИЕ: порт $p уже занят" >&2; done
	fi
	echo "Дальше: bash scripts/dev-proxy.sh up, затем docker compose up -d (или ./install.sh)."
}

cmd_status() {
	echo "Прокси ($PROXY_DIR):"
	pcompose ps --format '  {{.Name}} {{.Status}}' 2>/dev/null || echo "  не запущен"
	echo "Проекты:"
	[ -f "$REG" ] && column -t -s $'\t' "$REG" | sed 's/^/  /' || echo "  реестра нет"
	echo "Запущенные стеки:"
	docker compose ls --format table 2>/dev/null | sed 's/^/  /'
}

cmd_ca() {
	pcompose cp caddy:/data/caddy/pki/authorities/local/root.crt "$PROJECT_DIR/caddy-root.crt"
	echo "CA: $PROJECT_DIR/caddy-root.crt — один на все проекты (README, раздел 1 и 10)."
}

case "${1:-status}" in
	init) cmd_init ;;
	up) cmd_up ;;
	status) cmd_status ;;
	ca) cmd_ca ;;
	*) echo "usage: $0 init|up|status|ca" >&2; exit 2 ;;
esac
