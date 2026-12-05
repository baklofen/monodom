# backend-master — MODX 2.x и старые версии пакетов

Перенесено из SKILL.md (разделы 5.1 и 6) дословно. Нужно только для сайтов на MODX 2.x.

Из раздела 5.1:

- Классы — по версии MODX из AGENTS.md: в MODX 3 с namespace (`\MODX\Revolution\modResource::class`, `$modx->getObject(modResource::class, $id)`), в MODX 2 — строкой без namespace (`$modx->getObject('modResource', $id)`). Подробнее — раздел 6.

Из раздела 6:

| Что | Как проверить и что делать |
|---|---|
| MODX 2.8 vs 3.x | MODX 3: классы в namespace `MODX\Revolution\…`, xPDO 3 (`\xPDO\xPDO`), процессоры — классы в `MODX\Revolution\Processors\…`, сервисы — через контейнер `$modx->services`. MODX 2: короткие имена классов строкой (`'modResource'`), `$modx->getService()`, `xPDO::`, процессоры по путям. Пиши под версию сайта; на MODX 2 не используй синтаксис PHP новее версии сервера (на старых хостингах бывает 7.0–7.4). Сверяйся с официальным руководством по переходу на MODX 3, а не с памятью. |
| pdoTools 2.x vs 3.x | В 3.x (MODX 3) сервис берётся через `$modx->services` и классы в namespace; в 2.x — `$modx->getService('pdoTools')`, `$modx->getService('pdoFetch')`. Посмотри версию пакета и пример в коде уже установленных сниппетов компонента (только чтение). |
| miniShop2 | Набор событий и способ получить сервис различаются между версиями. Сверь с версией пакета. |
