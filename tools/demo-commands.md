# WP-CLI команды для тестирования Events Extension

Все команды ниже безопасны для Windows `cmd.exe` (LocalWP Site Shell) — без bash-комментариев `#` и без одинарных кавычек вокруг JSON.

## 1. Быстрый старт (идемпотентный сидер в одну команду)

Активирует плагин, сбрасывает rewrite rules (важно после `has_archive => false`), создаёт 12 тестовых событий (1 в прошлом, 1 сегодня, 10 будущих с совпадающими датами для проверки 3 кликов пагинации `3 + 3 + 3 + 2`) и страницу `/events/` если её ещё нет. Повторный запуск не плодит дубли.

```bat
wp plugin activate events-extension
wp rewrite flush
wp eval-file wp-content/plugins/events-extension/tools/seed-demo.php
```

## 2. Добавить одно событие вручную

Замени `<ID>` на номер поста, который вернёт `wp post create`.

```bat
wp post create --post_type=event --post_status=publish --post_title="Название события"
wp post meta update <ID> event_date 2027-05-10
wp post meta update <ID> event_place "Москва, ул. Тверская, 1"
wp post meta update <ID> event_coords "55.7558, 37.6173"
```

## 3. Добавить 6 будущих событий (проверка 3 кликов «Показать больше»)

Добавляет 6 записей, включая пару на одну дату `2027-03-01` на стыке страниц.

```bat
wp eval "$items=[['Весенний митап WP','2027-02-20','Сочи, ул. Навагинская, 9','43.5855, 39.7231'],['Оптимизация SQL и HPOS','2027-03-01','Москва, Берсеневская наб., 6',''],['Разбор Block Themes (FSE)','2027-03-01','Санкт-Петербург, Лиговский пр., 30','59.9277, 30.3607'],['PHP 8.4 в проде','2027-03-18','Нижний Новгород, Б. Покровская, 2',''],['Безопасность REST и AJAX','2027-04-04','Самара, ул. Куйбышева, 90',''],['Финальный демо-день','2027-04-22','Краснодар, ул. Красная, 122','45.0355, 38.9753']]; foreach($items as $i){$id=wp_insert_post(['post_type'=>'event','post_status'=>'publish','post_title'=>$i[0]]); update_post_meta($id,'event_date',$i[1]); update_post_meta($id,'event_place',$i[2]); if($i[3]) update_post_meta($id,'event_coords',$i[3]); echo 'Created #'.$id.PHP_EOL;}"
```

## 4. Создать тестовые страницы с шорткодом

```bat
wp post create --post_type=page --post_status=publish --post_name="events" --post_title="События (Yandex)" --post_content="[events_list per_page=3 map=yandex]"
wp post create --post_type=page --post_status=publish --post_name="events-google" --post_title="События (Google)" --post_content="[events_list per_page=3 map=google]"
wp post create --post_type=page --post_status=publish --post_name="events-no-map" --post_title="События (без карт)" --post_content="[events_list per_page=3 map=none]"
```

## 5. Проверка созданных событий и мета-полей

```bat
wp post list --post_type=event --fields=ID,post_title,post_status
wp post meta list <ID>
```

## 6. Полная очистка всех событий `event`

ВНИМАНИЕ: удаляет все записи типа `event` безвозвратно (минуя корзину).

```bat
wp eval "$ids=get_posts(['post_type'=>'event','post_status'=>'any','numberposts'=>-1,'fields'=>'ids']); foreach($ids as $id){wp_delete_post($id,true);} echo 'Deleted: '.count($ids).PHP_EOL;"
```
