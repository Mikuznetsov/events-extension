<?php
/**
 * Идемпотентный WP-CLI сидер тестовых событий для Events Extension.
 *
 * Запуск из корня WordPress (LocalWP Site Shell):
 * wp eval-file wp-content/plugins/events-extension/tools/seed-demo.php
 *
 * Скрипт работает строго под WP-CLI и не доступен через HTTP.
 *
 * @package Events_Extension
 */

declare(strict_types=1);

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$evext_today = wp_date( 'Y-m-d' );
$evext_today = is_string( $evext_today ) ? $evext_today : gmdate( 'Y-m-d' );

/**
 * Набор тестовых событий:
 * - 1 в прошлом (не должно попадать в [events_list]);
 * - 1 на текущую дату (с координатами);
 * - 10 будущих (включая пары с одинаковой датой на стыках страниц: 3 + 3 + 3 + 2).
 *
 * @var array<int, array{title: string, date: string, place: string, coords: string}>
 */
$evext_demo_events = array(
	array(
		'title'  => 'Прошедший митап (скрыто)',
		'date'   => '2026-01-10',
		'place'  => 'Москва, Тверская 1',
		'coords' => '',
	),
	array(
		'title'  => 'Встреча сегодня',
		'date'   => $evext_today,
		'place'  => 'Москва, Красная площадь',
		'coords' => '55.7539, 37.6208',
	),
	array(
		'title'  => 'Воркшоп WP 7.2 — поток А',
		'date'   => '2026-12-28',
		'place'  => 'Санкт-Петербург, Невский пр., 28',
		'coords' => '',
	),
	array(
		'title'  => 'Воркшоп WP 7.2 — поток Б',
		'date'   => '2026-12-28',
		'place'  => 'Казань, ул. Баумана, 15',
		'coords' => '55.7903, 49.1144',
	),
	array(
		'title'  => 'Новогодний хакатон',
		'date'   => '2027-01-15',
		'place'  => 'Новосибирск, Красный пр., 25',
		'coords' => '',
	),
	array(
		'title'  => 'Конференция PHP 8.3+',
		'date'   => '2027-02-05',
		'place'  => 'Екатеринбург, пр. Ленина, 33',
		'coords' => '',
	),
	array(
		'title'  => 'Весенний митап WP',
		'date'   => '2027-02-20',
		'place'  => 'Сочи, ул. Навагинская, 9',
		'coords' => '43.5855, 39.7231',
	),
	array(
		'title'  => 'Оптимизация SQL и HPOS',
		'date'   => '2027-03-01',
		'place'  => 'Москва, Берсеневская наб., 6',
		'coords' => '',
	),
	array(
		'title'  => 'Разбор Block Themes (FSE)',
		'date'   => '2027-03-01',
		'place'  => 'Санкт-Петербург, Лиговский пр., 30',
		'coords' => '59.9277, 30.3607',
	),
	array(
		'title'  => 'PHP 8.4 в проде',
		'date'   => '2027-03-18',
		'place'  => 'Нижний Новгород, Б. Покровская, 2',
		'coords' => '',
	),
	array(
		'title'  => 'Безопасность REST и AJAX',
		'date'   => '2027-04-04',
		'place'  => 'Самара, ул. Куйбышева, 90',
		'coords' => '',
	),
	array(
		'title'  => 'Финальный демо-день',
		'date'   => '2027-04-22',
		'place'  => 'Краснодар, ул. Красная, 122',
		'coords' => '45.0355, 38.9753',
	),
);

$evext_created = 0;
$evext_skipped = 0;

foreach ( $evext_demo_events as $evext_event ) {
	$existing = get_posts(
		array(
			'post_type'      => 'event',
			'post_status'    => 'any',
			'title'          => $evext_event['title'],
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);

	if ( ! empty( $existing ) ) {
		WP_CLI::log( sprintf( 'Skipped (exists #%d): %s', (int) $existing[0], $evext_event['title'] ) );
		++$evext_skipped;
		continue;
	}

	$post_id = wp_insert_post(
		array(
			'post_type'   => 'event',
			'post_status' => 'publish',
			'post_title'  => $evext_event['title'],
		),
		true
	);

	if ( is_wp_error( $post_id ) ) {
		WP_CLI::warning( sprintf( 'Failed to create "%s": %s', $evext_event['title'], $post_id->get_error_message() ) );
		continue;
	}

	update_post_meta( $post_id, 'event_date', $evext_event['date'] );
	update_post_meta( $post_id, 'event_place', $evext_event['place'] );

	if ( '' !== $evext_event['coords'] ) {
		update_post_meta( $post_id, 'event_coords', $evext_event['coords'] );
	}

	WP_CLI::log( sprintf( 'Created #%d: %s (%s)', $post_id, $evext_event['title'], $evext_event['date'] ) );
	++$evext_created;
}

// Создаём тестовую страницу /events/, если её ещё нет.
$evext_page = get_page_by_path( 'events', OBJECT, 'page' );

if ( ! $evext_page ) {
	$page_id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_name'    => 'events',
			'post_title'   => 'События (Yandex)',
			'post_content' => '[events_list per_page="3" map="yandex"]',
		),
		true
	);

	if ( ! is_wp_error( $page_id ) ) {
		WP_CLI::log( sprintf( 'Created demo page #%d: /events/', $page_id ) );
	}
} else {
	WP_CLI::log( sprintf( 'Demo page already exists (#%d): /events/', (int) $evext_page->ID ) );
}

WP_CLI::success(
	sprintf( 'Done. Created: %d, skipped (already existed): %d.', $evext_created, $evext_skipped )
);
