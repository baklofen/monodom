#!/usr/bin/env bash
# Генерация картинки моделью из [images] в .agents/agents/models.toml — для Claude Code и Codex
# (в OpenCode есть встроенный generate_image). Ключ OPENROUTER_API_KEY — из .env, не выводится.
#   bash scripts/gen-image.sh <назначение|id модели> "<промпт>" <путь.png> [референс.png ...]
set -euo pipefail
cd "$(dirname "$0")/.."
purpose="${1:?назначение: default|photo|banner|vector|edit|draft или id модели}"; prompt="${2:?промпт}"; out="${3:?путь для файла}"; shift 3
[ "${DRY_RUN:-}" = 1 ] || {
	key="${OPENROUTER_API_KEY:-$(sed -n 's/^OPENROUTER_API_KEY=//p' .env 2>/dev/null | tail -n 1 | tr -d "\"'")}"
	[ -n "$key" ] || { echo "gen-image: нет OPENROUTER_API_KEY в .env" >&2; exit 1; }
	export OPENROUTER_API_KEY="$key"; }
mkdir -p "$(dirname "$out")"
python3 - "$purpose" "$prompt" "$out" "$@" <<'PY'
import base64, json, mimetypes, os, sys, tomllib, urllib.request
purpose, prompt, out, refs = sys.argv[1], sys.argv[2], sys.argv[3], sys.argv[4:]
models = tomllib.load(open(".agents/agents/models.toml", "rb")).get("images", {})
model = models.get(purpose, purpose).removeprefix("openrouter/")
content = [{"type": "text", "text": prompt}]
for r in refs:
    mime = mimetypes.guess_type(r)[0] or "image/png"
    content.append({"type": "image_url", "image_url": {"url": f"data:{mime};base64," + base64.b64encode(open(r, "rb").read()).decode()}})
body = {"model": model, "messages": [{"role": "user", "content": content}], "modalities": ["image", "text"]}
if os.environ.get("DRY_RUN") == "1":
    print(json.dumps({**body, "messages": [{"role": "user", "content": [c if c["type"] == "text" else "<image>" for c in content]}]}, ensure_ascii=False)); sys.exit()
req = urllib.request.Request("https://openrouter.ai/api/v1/chat/completions", json.dumps(body).encode(),
    {"Authorization": "Bearer " + os.environ["OPENROUTER_API_KEY"], "Content-Type": "application/json"})
msg = json.load(urllib.request.urlopen(req, timeout=300))["choices"][0]["message"]
imgs = msg.get("images") or []
if not imgs: sys.exit("gen-image: модель не вернула картинку: " + (msg.get("content") or "")[:200])
open(out, "wb").write(base64.b64decode(imgs[0]["image_url"]["url"].split(",", 1)[1]))
print(out + " (" + model + ")")
PY
