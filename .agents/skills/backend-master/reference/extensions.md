# backend-master — формы, события компонентов, импорт и cron

### 4.3. Хуки форм (FormIt)
`hooks`, `preHooks`, `customValidators` — это обычные сниппеты. Хук получает `$hook`, `$fields = $hook->getValues()`, возвращает `true` или `false`, ошибки — через `$hook->addError('поле', 'текст')`. Подключение хука в вызове формы — это правка чанка/шаблона, она согласуется (раздел 0). Образец — `formGuard`.

- Проверку полей — в `hooks`, не в `preHooks`: `preHooks` выполняются и при показе формы (GET).
- Без `redirectTo` сниппет ничего не выводит; успех — в плейсхолдере `<placeholderPrefix>success`. Несколько форм на странице — у каждой свои `submitVar` и `placeholderPrefix`.
- После успеха — PRG: 303 на тот же URL и флаг в сессии, иначе F5 отправит письмо повторно.
- `emailFrom` — адрес на домене сайта, не e-mail посетителя (его — в `emailReplyTo`). Хук `spam` на форме без поля email пишет warning в лог. При сбое почты `error.email` бывает пробелом — проверяй через `trim`.
- На dev без sendmail доставку не проверить: проверка писем на prod — ручной шаг в `docs/agents/deploy-backlog.md`. Форма с файлом — до релиза сверь `upload_max_filesize` и `post_max_size` на prod.

### 4.4. События компонентов и подменяемые классы
- События MODX: `OnLoadWebDocument`, `OnWebPagePrerender`, `OnPageNotFound`, `OnHandleRequest`, `OnDocFormSave`, `OnBeforeDocFormSave`, `OnUserLogin`, `OnSiteRefresh` и др.
- События miniShop3: `msOnBeforeAddToCart`, `msOnAddToCart`, `msOnChangeInCart`, `msOnBeforeCreateOrder`, `msOnCreateOrder`, `msOnChangeOrderStatus`, `msOnGetProductPrice`, `msOnGetCartCost`, `msOnGetDeliveryCost` и др. (полный список и параметры сверь с `core/components/minishop3/`). Ими меняют цену, проверяют корзину, отправляют заказ во внешнюю систему.
- События mFilter (`OnMFilterInit` — свои типы фильтров, см. `mfilterExt`).
- Компоненты, которые позволяют подменить класс через настройку (обработчики корзины/заказа miniShop3, фильтры mFilter): пиши свой класс-наследник в библиотеке проекта. Само переключение настройки на твой класс — изменение системной настройки, его согласуй.

### 5.5. Импорт, cron и операции над данными
- Импорт и CLI не вызывают `OnDocFormSave` и другие события менеджера: индексы mSearch/mFilter сами не обновятся. Импорт переиндексирует созданное и изменённое сам и имеет режим `reindex`; после программного создания ресурсов — сброс кэша и проверка sitemap.
- Операция над данными кодом (импорт, скрытие, дедупликация, переиндекс) повторяется на prod режимом скрипта, а не копией базы: идемпотентно, с `dry=1` (показать, что изменится), обратимо (флаг + `restore`), шаг — в `docs/agents/deploy-backlog.md`.
- Перед изменением правил видимости или публикации (скрыть товары без остатка, без фото) перечисли зависимые места: подборки по id в TV, связанные товары, бестселлеры. У таких блоков — добор до нужного числа, пустую секцию не выводить.
- Cron: `php` в консоли хостинга может быть другой версии — запускай по полному пути (`PHP на сервере:` в AGENTS.md). Если crontab ставят только в панели — это ручной шаг в `deploy-backlog.md`; до него прогони скрипт вручную.
- Расширения PHP на prod бывают другой сборки (Imagick на ImageMagick 6, GD без WebP): проверяй `defined()`/`method_exists()` и при неподходящей сборке возвращай статус `unavailable` с причиной, а не фатальную ошибку. До релиза сверь на prod `php -m`, `Imagick::getVersion()`, `gd_info()`.
