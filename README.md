# Events Extension (`events-extension`)

Мини-плагин WordPress для управления событиями на **нативных API ядра WordPress** — без ACF, Pods, Metaboxes, Composer в рантайме и без jQuery.

## Требования

- **WordPress:** 7.2+
- **PHP:** 8.3+

## Возможности

- Кастомный тип записей `event` (`has_archive => false`, чтобы не перехватывать обычную страницу `/events/` с шорткодом `[events_list]`; одиночные события доступны по `/events/<slug>/`, поддержка REST API и блочного редактора).
- Права доступа к управлению событиями **только у Администратора и Редактора** (`capability_type => 'page'`, `map_meta_cap => true`, единый шлюз `Post_Type::user_can_manage()`).
- Нативный метабокс **«Детали события»** в админке:
  - `event_date` — дата события (хранится в ISO `Y-m-d` для точной SQL-сортировки и фильтрации, выводится в `дд.мм.гггг` с учётом часового пояса WordPress).
  - `event_place` — место проведения / адрес.
  - `event_coords` — необязательные координаты `lat,lng` для точного маркера на карте.
- Колонки **«Дата события»** (сортируемая) и **«Место проведения»** в таблице списка событий `wp-admin`.
- Шорткод `[events_list]` с выводом только ближайших опубликованных событий (`event_date >= сегодня` по часовому поясу WP), отсортированных по `(event_date ASC, ID ASC)`.
- Кнопка **«Показать больше»** с AJAX-подгрузкой следующих событий через `wp_ajax_evext_load_more` / `wp_ajax_nopriv_evext_load_more`, защищённая `wp_nonce`, на чистом `fetch` (vanilla JS, без jQuery).
- Встроенные **Яндекс.Карты** или **Google Maps** через lazy-loaded `<iframe>` (API-ключ не требуется) + внешняя ссылка «Открыть на карте».
- Условное подключение CSS/JS строго на страницах с шорткодом и стратегия `defer`.
- Отложенный `flush_rewrite_rules()` на активации (паттерн без гонок и с безопасной поддержкой multisite).

## Установка

1. Скопируйте папку `events-extension` в `wp-content/plugins/`.
2. Активируйте плагин **Events Extension** в `wp-admin → Плагины`.
3. Создайте события в разделе **События** и добавьте шорткод `[events_list]` на нужную страницу.

## Использование шорткода

```text
[events_list]
[events_list per_page="3" map="yandex"]
[events_list per_page="6" map="google"]
[events_list per_page="3" map="none"]
```

| Атрибут | По умолчанию | Допустимые значения | Описание |
|---|---|---|---|
| `per_page` | `3` | `1..20` | Количество событий при первичном выводе и за один AJAX-запрос. |
| `map` | `yandex` | `yandex`, `google`, `none` | Провайдер встроенной карты в карточке события. |

## Архитектура (WordPress Codex / WPCS)

```text
events-extension/
├── events-extension.php           # Бутстрап, константы, защищённая загрузка, rewrite flush
├── uninstall.php                  # Очистка служебных опций при удалении плагина
├── includes/
│   ├── class-post-type.php        # CPT event, register_post_meta, ACL, метабокс, колонки админки
│   ├── class-frontend.php         # Шорткод [events_list], WP_Query, даты, карты, рендер, ассеты
│   └── class-ajax.php             # AJAX-эндпоинт evext_load_more с проверкой nonce
├── assets/
│   ├── css/frontend.css           # Минимальные стили (CSS-переменные, логические свойства, RTL)
│   └── js/frontend.js             # Подгрузка через fetch без jQuery
├── .github/workflows/ci.yml       # Синтаксическая проверка php -l (PHP 8.3 / 8.4)
├── phpcs.xml.dist                 # Конфиг WPCS + PHPCompatibilityWP
├── AGENTS.md                      # Автономные правила репозитория для AI-агентов
└── .agents/skills/wp-plugin-codex/SKILL.md
```

## AJAX-контракт

- **Endpoint:** `admin-ajax.php` (`POST`)
- **Action:** `evext_load_more`
- **Поля запроса:** `action`, `nonce` (`evext_load_more`), `page` (`>= 2`), `per_page` (`1..20`), `map` (`yandex|google|none`)
- **Ответ `200`:**
  ```json
  {
    "success": true,
    "data": {
      "html": "<article class=\"evext-card\">...</article>",
      "hasMore": false,
      "nextPage": 3,
      "loadedCount": 2
    }
  }
  ```
- **Ответ `403`:** при неверном или протухшем nonce.

## Хуки расширения

| Хук | Тип | Описание |
|---|---|---|
| `evext_init` | action | Срабатывает после инициализации всех модулей плагина. |
| `evext_user_can_manage` | filter | Переопределяет права доступа к управлению событиями `( bool $allowed, int $post_id )`. |
| `evext_upcoming_query_args` | filter | Изменяет аргументы `WP_Query` ближайших событий `( array $args, int $paged, int $per_page )`. |
| `evext_map_provider` | filter | Переопределяет провайдер карты `( string $provider )`. |
| `evext_map_embed_url` | filter | Переопределяет embed URL карты `( string $url, string $provider, string $place, string $coords )`. |
| `evext_event_card_html` | filter | Кастомизирует HTML карточки события `( string $html, WP_Post $post, string $map_provider )`. |
| `evext_ajax_load_more` | action | Срабатывает после формирования AJAX-ответа `( int $page, int $count, string $map_provider )`. |

## Проверки кода

```bash
find . -name '*.php' -not -path './vendor/*' -exec php -l {} +
phpcs --standard=phpcs.xml.dist
```

## Лицензия

GPL-2.0-or-later
