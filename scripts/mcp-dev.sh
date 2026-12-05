#!/usr/bin/env bash
# MCP-сервер MODX для dev-сайта (stdio). Запускается MCP-клиентом на ХОСТЕ
# (Claude Code — через .mcp.json, имя сервера modx-dev).
#
# Секрет не хранится в конфиге клиента: MODX_MCP_SITE_URL и MODX_MCP_TOKEN
# читаются из .env проекта (только эти две переменные, без source всего файла).
# Сертификат локального CA Caddy — NODE_EXTRA_CA_CERTS (Node не использует
# системное хранилище сертификатов).
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
MODX_MCP_VERSION="${MODX_MCP_VERSION:-v1.2.4}"

env_get() { sed -n "s/^$1=//p" "$PROJECT_DIR/.env" | tail -n 1 | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/"; }

[ -f "$PROJECT_DIR/.env" ] || { echo "mcp-dev: нет $PROJECT_DIR/.env" >&2; exit 1; }
MODX_MCP_SITE_URL="$(env_get MODX_MCP_SITE_URL)"
MODX_MCP_TOKEN="$(env_get MODX_MCP_TOKEN)"
if [ -z "$MODX_MCP_SITE_URL" ] || [ -z "$MODX_MCP_TOKEN" ]; then
	echo "mcp-dev: в .env нет MODX_MCP_SITE_URL / MODX_MCP_TOKEN (README, раздел 10)" >&2
	exit 1
fi
export MODX_MCP_SITE_URL MODX_MCP_TOKEN

CA="${NODE_EXTRA_CA_CERTS:-/usr/local/share/ca-certificates/caddy-modx-dev.crt}"
[ -f "$CA" ] && export NODE_EXTRA_CA_CERTS="$CA"

# npx: из PATH или из fnm (alias default) — Node 18+
if ! command -v npx >/dev/null 2>&1 && [ -x "$HOME/.local/share/fnm/aliases/default/bin/npx" ]; then
	PATH="$HOME/.local/share/fnm/aliases/default/bin:$PATH"
fi
command -v npx >/dev/null 2>&1 || { echo "mcp-dev: нужен Node.js 18+ с npx" >&2; exit 1; }

exec npx -y "github:rumata-estor/modx3-mcp#${MODX_MCP_VERSION}"
