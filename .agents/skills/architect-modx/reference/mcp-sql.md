# architect-modx — чтение сайта через SQL (запасной путь)

Перенесено из SKILL.md (раздел 7) дословно. Нужно, только если у MCP нет инструментов
для шаблонов/TV/ресурсов и он умеет лишь SQL-запросы. Только чтение.

| Что | Какие поля нужны |
|---|---|
| Привязки TV к шаблонам | пары tmplvarid → templateid (таблица `modx_site_tmplvar_templates`) |

Если инструмент MCP можно вызвать только для SQL, читай таблицы `modx_categories`, `modx_site_templates`, `modx_site_tmplvars`, `modx_site_tmplvar_templates`, `modx_site_content` (префикс таблиц может отличаться, см. `table_prefix`).
