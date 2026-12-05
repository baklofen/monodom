# miniShop3

Проверено на версиях: — (записи перенесены из скиллов; при первой работе с пакетом укажи версию)

## Сервис и классы
- Модели — `MiniShop3\Model\…` (`msProduct`, `msCategory`). Код и примеры из miniShop2 не переносить: события,
  модели и получение сервиса другие.
- `class_key` ресурсов — полное имя класса: `MiniShop3\Model\msProduct`, `MiniShop3\Model\msCategory`;
  в `where` — полное имя или `LIKE`.

## События
- `msOnBeforeAddToCart`, `msOnAddToCart`, `msOnChangeInCart`, `msOnBeforeCreateOrder`, `msOnCreateOrder`,
  `msOnChangeOrderStatus`, `msOnGetProductPrice`, `msOnGetCartCost`, `msOnGetDeliveryCost` и др. Параметры не
  сверены — сверь с `core/components/minishop3/` и допиши таблицу.

## Сниппеты и параметры
- `msProducts` и др. Если проект вызывает их под своими именами — это обёртки, а не переименование.
- TV в строке: префикс у сниппетов miniShop3 пустой (у `pdoResources` — `tv.`); задавай `tvPrefix` явно.

## Ловушки
- Цена, артикул, вес, остатки, опции — в данных товара, а не в TV.
- Обработчики корзины и заказа подменяются классом через настройку: свой класс-наследник в библиотеке проекта.
