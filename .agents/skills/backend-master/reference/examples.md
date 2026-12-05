# backend-master — примеры

## Обёртка над сниппетом компонента (раздел 4.1)

```php
<?php
/**
 * newsLatest — последние новости раздела (обёртка над pdoResources).
 * Документация: docs/backend/snippets/newsLatest.md
 *
 * @var \MODX\Revolution\modX $modx
 * @var array $scriptProperties
 */

$defaults = [
    'parents'    => (int) $modx->getOption('newsId', $scriptProperties, 0),
    'limit'      => 3,
    'sortby'     => 'publishedon',
    'sortdir'    => 'DESC',
    'includeTVs' => 'news_item_cover',
    'tpl'        => '@FILE chunks/output/news.Row.tpl',
];

// Параметры вызова важнее значений по умолчанию
$props = array_merge($defaults, $scriptProperties);
unset($props['newsId']);

if (empty($props['parents'])) {
    $modx->log(\MODX\Revolution\modX::LOG_LEVEL_ERROR, '[newsLatest] Не передан newsId');
    return '';
}

return $modx->runSnippet('pdoResources', $props);
```
