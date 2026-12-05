# FormIt

Проверено на версиях: — (записи перенесены из скиллов; при первой работе с пакетом укажи версию)

## Сниппеты и параметры
- `hooks`, `preHooks`, `customValidators` — обычные сниппеты: `$hook`, `$fields = $hook->getValues()`, вернуть
  `true`/`false`, ошибка — `$hook->addError('поле', 'текст')`.
- Без `redirectTo` сниппет ничего не выводит; успех — плейсхолдер `<placeholderPrefix>success`. Несколько форм
  на странице — у каждой свои `submitVar` и `placeholderPrefix`.

## Ловушки
- Проверку полей — в `hooks`, не в `preHooks`: `preHooks` выполняются и при показе формы (GET).
- После успеха — PRG (303 на тот же URL и флаг в сессии), иначе F5 отправит письмо повторно.
- `emailFrom` — адрес на домене сайта; e-mail посетителя — в `emailReplyTo`.
- Хук `spam` на форме без поля email пишет warning в лог. При сбое почты `error.email` бывает пробелом — `trim`.
