# audit-modx — снимок prod

Перенесено из SKILL.md (раздел 2.2) дословно. Читать, когда есть prod-сервер (`Сервер:` в AGENTS.md) и нужен снимок `prod`.

### 2.2. prod

Только чтение, только по разрешению (раздел 0). Доступ — из AGENTS.md (`Сервер:`, `Корень сайта на сервере:`), секреты — из файла `Секреты деплоя:`.

```bash
scp <скилл>/scripts/modx_inventory.php <сервер>:/tmp/modx_inventory.php
ssh <сервер> 'php /tmp/modx_inventory.php <корень на сервере> /tmp/inv-prod && tar czf /tmp/inv-prod.tgz -C /tmp inv-prod'
scp <сервер>:/tmp/inv-prod.tgz /tmp/ && tar xzf /tmp/inv-prod.tgz -C docs/agents/inventory/ && mv docs/agents/inventory/inv-prod docs/agents/inventory/prod
ssh <сервер> 'rm -rf /tmp/modx_inventory.php /tmp/inv-prod /tmp/inv-prod.tgz'
```

- Хостинг может резать частые SSH-подключения: объединяй команды в одну сессию (`ssh <сервер> 'cmd1 && cmd2'`), загрузку и выгрузку — по возможности одним `scp`. SSH недоступен — попроси человека включить, на FTP сам не переходи.
- Проверки по HTTP (страницы prod) — `curl -s --compressed`: без него длинные ответы с некоторых машин обрываются сетью.
- Проверь, что `php` в консоли сервера той же версии, что у сайта (`php -v` и `meta.json`). На хостингах в консоли часто другая версия; нужная обычно доступна как `php7.4`, `/opt/php74/bin/php` и т. п.
- Если доступа по SSH нет (только FTP и панель хостинга), снимок prod скриптом не снять. Тогда: через `MCP prod` (если подключён) прочитай только то, что нужно для задачи, и отметь в `meta`, что снимок частичный; либо попроси человека выгрузить базу, и `deploy-modx` развернёт её на временной копии.
