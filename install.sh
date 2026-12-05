#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"

if [ "$(id -u)" -eq 0 ]; then
	echo "Не запускай install.sh от root: www-data и файлы в ./site получат UID 0." >&2
	echo "Запусти скрипт от своего пользователя (он должен быть в группе docker)." >&2
	exit 1
fi

if ! command -v docker >/dev/null 2>&1; then
	echo "Docker не установлен. Установи Docker Engine и плагин compose." >&2
	exit 1
fi

if ! docker compose version >/dev/null 2>&1; then
	echo "Не найден Docker Compose v2 (команда 'docker compose')." >&2
	echo "Установи плагин docker-compose-plugin." >&2
	exit 1
fi

if ! docker info >/dev/null 2>&1; then
	if id -nG "$USER" 2>/dev/null | grep -qw docker && ! id -nG | grep -qw docker; then
		echo "Пользователь $USER в группе docker, но эта сессия запущена до добавления в группу." >&2
		echo "  В этом окне: newgrp docker; навсегда: tmux kill-server и заново войти по SSH." >&2
	elif ! id -nG "$USER" 2>/dev/null | grep -qw docker; then
		echo "Пользователь $USER не в группе docker:" >&2
		echo "  sudo usermod -aG docker \"\$USER\"   # затем заново войти в систему" >&2
	else
		echo "Docker-демон недоступен. Запусти его: sudo systemctl start docker" >&2
	fi
	docker info >&2 || true
	exit 1
fi

if [ ! -f .env ]; then
	echo "Файл .env не найден. Создай его из шаблона и заполни:" >&2
	echo "  cp .env.example .env" >&2
	echo "  chmod 600 .env" >&2
	exit 1
fi

set -a
. ./.env
set +a

: "${APP_DOMAIN:?APP_DOMAIN не задан в .env}"
: "${MYSQL_ROOT_PASSWORD:?MYSQL_ROOT_PASSWORD не задан в .env}"

case "${MYSQL_ROOT_PASSWORD}" in
	change-me*) echo "Смени MYSQL_ROOT_PASSWORD в .env" >&2; exit 1 ;;
esac

if [ -n "${MODX_ADMIN_PASSWORD:-}" ]; then
	case "${MODX_ADMIN_PASSWORD}" in
		change-me*) echo "Смени MODX_ADMIN_PASSWORD в .env" >&2; exit 1 ;;
	esac
fi

# UID/GID хоста. Передаём их в сборку образа, чтобы www-data внутри
# контейнера совпадал с пользователем на хосте: файлы в ./site не будут
# принадлежать root (актуально для rootful Docker на Linux).
export APP_UID="${APP_UID:-$(id -u)}"
export APP_GID="${APP_GID:-$(id -g)}"

# CLI-шаги выполняются от root, поэтому в конце (и даже при ошибке)
# возвращаем владельца файлов пользователю хоста.
cleanup_ownership() {
	docker compose exec -T -u root web chown -R "${APP_UID}:${APP_GID}" /var/www/html >/dev/null 2>&1 || true
}
trap cleanup_ownership EXIT

if ! grep -q '^COMPOSE_PROJECT_NAME=.' .env; then
	echo "В .env нет COMPOSE_PROJECT_NAME — запусти: bash scripts/dev-proxy.sh init (слот и порты проекта)" >&2
	exit 1
fi
bash scripts/dev-proxy.sh up
docker compose up -d --build --wait

echo "Контейнеры запущены, запускаю пайплайн..."
docker compose exec -T web php /scripts/run.php /project.yaml "$@"

echo
bash scripts/dev-proxy.sh ca 2>/dev/null || true
echo "  CA общий для всех проектов: доверить один раз на хосте и на macOS (README, раздел 1)."
