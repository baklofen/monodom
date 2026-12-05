# Контент сайта

Отсюда `content-modx` берёт готовые тексты и картинки и создаёт по ним ресурсы на dev.
Тексты агент не переписывает и не дополняет: что лежит здесь, то и попадёт на сайт.

## Структура

```
content/
├── pages/<alias>.md            # отдельные страницы: О компании, Контакты, Политика...
├── <раздел>/<alias>.md         # элементы раздела: services/, news/, projects/...
└── images/<раздел>/<файл>      # исходные картинки; на сайт они попадают в assets/images/<раздел>/
```

Имя файла становится alias ресурса, если в frontmatter alias не задан.
У новостей впереди дата: `news/2026-11-15-otkrytie-ofisa.md`.

## Формат файла

```markdown
---
pagetitle: Монтаж кровли
longtitle: Монтаж кровли под ключ в Москве        # title страницы (необязательно)
description: Монтаж кровли любой сложности...      # meta description (необязательно)
introtext: Короткий анонс для карточки              # необязательно
menutitle: Кровля                                   # необязательно
alias: montazh-krovli                               # необязательно
parent: uslugi                                      # раздел (uri или ключ из structure.yaml)
template: Service                                   # шаблон из structure.yaml (необязательно)
published: true
tv:                                                 # поля TV из structure.yaml
  service_price: от 1 200 ₽/м²
  service_image: images/services/krovlya.jpg        # путь от content/
---

Текст страницы в Markdown. Заголовки, списки, ссылки и картинки
(`![alt](images/services/krovlya-2.jpg)`) переводятся в HTML.
```

Пустые поля (`description`, `introtext`) агент оставит пустыми и перечислит в отчёте.
Сочинить их он может только по отдельной задаче.
