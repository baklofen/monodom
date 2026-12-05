# pdoTools

Проверено на версиях: 3.x (записи перенесены из скиллов; уточни точную версию при первой работе)

## Сервис и классы
- 3.x: сервис через `$modx->services`, классы в namespace. Сложная выборка — `pdoFetch`, а не свой SQL.

## События
- `pdoToolsOnFenomInit` — свой модификатор: `$fenom->addModifier('имя', function ($value) { … });`.

## Сниппеты и параметры
- `prepareSnippet` у `pdoResources`/`pdoPage`/`msProducts` — сниппет получает `$row` до вывода в чанк.
- TV в строке `pdoResources` — префикс `tv.` (`includeTVs`, `tvPrefix` задавать явно).
- `scheme` из `pdoPage` протекает во вложенный `pdoFetch`. Усечённой пагинации «…» нет — свой чанк.

## Настройки
- `pdotools_fenom_parser` (Fenom в страницах), `pdotools_fenom_default` (в чанках), `pdotools_elements_path`
  (корень для `file:` и `@FILE`), `pdotools_fenom_php` (`{$.php}`).

## Ловушки
- При `pdotools_fenom_parser = 1` готовый HTML парсится ещё раз: `{ignore}` уже снят, inline-JS с `{a`
  даёт пустую страницу с кодом 200. JS — во внешних файлах или пробел после каждой `{`.
- `{$id | url}` и `{$link}` в pdoMenu в MODX 3 могут выйти относительными — `scheme` явно или ведущий `/`.
- В `{for}` обязателен `to=`; `|ucfirst` переводит остаток строки в нижний регистр; чанк без Fenom-тегов не
  парсится — `{* … *}` попадёт в HTML.
