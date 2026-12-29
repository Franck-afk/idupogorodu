<?php
/**
 * Демо-контент для локального предпросмотра (не для продакшена).
 *
 * Запуск: wp eval-file bin/dev-preview/seed-demo.php
 *
 * Создаёт город Ижевск, площадки, рубрики, возрастные рейтинги и несколько
 * событий с датами относительно текущего дня, чтобы на главной были заполнены
 * секции «Сегодня», «В ближайшие выходные» и «Бесплатные события».
 *
 * @package IDPG_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Возвращает ID термина, создавая его при отсутствии.
 *
 * @param string $taxonomy Таксономия.
 * @param string $name     Название.
 * @param string $slug     Слаг.
 * @return int
 */
function idpg_seed_term( $taxonomy, $name, $slug ) {
	$existing = get_term_by( 'slug', $slug, $taxonomy );
	if ( $existing instanceof WP_Term ) {
		return (int) $existing->term_id;
	}

	$result = wp_insert_term( $name, $taxonomy, array( 'slug' => $slug ) );
	if ( is_wp_error( $result ) ) {
		return 0;
	}

	return (int) $result['term_id'];
}

$today_ts  = current_time( 'timestamp' );
$today     = gmdate( 'Y-m-d', $today_ts );
$dow       = (int) gmdate( 'N', $today_ts );
$friday_ts = $today_ts + ( $dow >= 5 ? 0 : 5 - $dow ) * DAY_IN_SECONDS;
$friday    = gmdate( 'Y-m-d', $friday_ts );
$saturday  = gmdate( 'Y-m-d', $friday_ts + DAY_IN_SECONDS );
$sunday    = gmdate( 'Y-m-d', $friday_ts + 2 * DAY_IN_SECONDS );
$week_ago  = gmdate( 'Y-m-d', $today_ts - 9 * DAY_IN_SECONDS );
$in_two_weeks = gmdate( 'Y-m-d', $today_ts + 17 * DAY_IN_SECONDS );
$in_ten_days  = gmdate( 'Y-m-d', $today_ts + 10 * DAY_IN_SECONDS );

$city_id = idpg_seed_term( 'city', 'Ижевск', 'izhevsk' );

$categories = array(
	'concerts'  => idpg_seed_term( 'event_category', 'Концерты', 'kontserty' ),
	'exhibits'  => idpg_seed_term( 'event_category', 'Выставки', 'vystavki' ),
	'theatre'   => idpg_seed_term( 'event_category', 'Театр', 'teatr' ),
	'shows'     => idpg_seed_term( 'event_category', 'Шоу', 'shou' ),
	'workshops' => idpg_seed_term( 'event_category', 'Мастер-классы', 'master-klassy' ),
	'fairs'     => idpg_seed_term( 'event_category', 'Ярмарки', 'yarmarki' ),
);

$ages = array(
	'0+'  => idpg_seed_term( 'age_rating', '0+', '0-plus' ),
	'6+'  => idpg_seed_term( 'age_rating', '6+', '6-plus' ),
	'12+' => idpg_seed_term( 'age_rating', '12+', '12-plus' ),
	'18+' => idpg_seed_term( 'age_rating', '18+', '18-plus' ),
);

$venues_data = array(
	'filarmoniya' => array(
		'title'    => 'Удмуртская государственная филармония',
		'address'  => 'ул. Пушкинская, 245',
		'phone'    => '+7 (3412) 43-32-99',
		'website'  => 'https://filarmoniya-udm.ru',
		'capacity' => '900',
		'hours'    => '[{"day":"Пн–Пт","time":"10:00–19:00"}]',
	),
	'museum'      => array(
		'title'    => 'Музей изобразительных искусств',
		'address'  => 'ул. Кирова, 128',
		'phone'    => '+7 (3412) 43-17-85',
		'website'  => 'https://uim-izh.ru',
		'capacity' => '300',
		'hours'    => '[{"day":"Вт–Вс","time":"10:00–18:00"}]',
	),
	'opera'       => array(
		'title'    => 'Театр оперы и балета',
		'address'  => 'ул. Пушкинская, 221',
		'phone'    => '+7 (3412) 68-32-22',
		'website'  => 'https://opera-udm.ru',
		'capacity' => '800',
		'hours'    => '[{"day":"Ежедневно","time":"10:00–20:00"}]',
	),
	'ice'         => array(
		'title'    => 'Ледовый дворец «Ижсталь»',
		'address'  => 'ул. Удмуртская, 222',
		'phone'    => '+7 (3412) 36-21-21',
		'website'  => 'https://ice-izh.ru',
		'capacity' => '2500',
		'hours'    => '[{"day":"Ежедневно","time":"09:00–21:00"}]',
	),
	'crafts'      => array(
		'title'    => 'Центр декоративно-прикладного искусства',
		'address'  => 'ул. Максима Горького, 83',
		'phone'    => '+7 (3412) 52-06-14',
		'website'  => 'https://udmcrafts.ru',
		'capacity' => '120',
		'hours'    => '[{"day":"Ср–Вс","time":"11:00–19:00"}]',
	),
	'fair'        => array(
		'title'    => 'Центральная площадь',
		'address'  => 'ул. Пушкинская, 245 (площадь)',
		'phone'    => '',
		'website'  => '',
		'capacity' => '5000',
		'hours'    => '[{"day":"Ежедневно","time":"10:00–21:00"}]',
	),
);

$venue_ids = array();
foreach ( $venues_data as $slug => $data ) {
	$existing = get_page_by_path( $slug, OBJECT, 'venue' );
	if ( $existing instanceof WP_Post ) {
		$venue_ids[ $slug ] = (int) $existing->ID;
		continue;
	}

	$venue_id = wp_insert_post(
		array(
			'post_type'    => 'venue',
			'post_status'  => 'publish',
			'post_title'   => $data['title'],
			'post_name'    => $slug,
			'post_content' => '<p>' . $data['title'] . ' — площадка в центре Ижевска.</p>',
		)
	);
	if ( is_wp_error( $venue_id ) ) {
		continue;
	}

	$venue_ids[ $slug ] = (int) $venue_id;
	update_post_meta( $venue_id, '_idpg_venue_address', $data['address'] );
	update_post_meta( $venue_id, '_idpg_venue_phone', $data['phone'] );
	update_post_meta( $venue_id, '_idpg_venue_website', $data['website'] );
	update_post_meta( $venue_id, '_idpg_venue_capacity', $data['capacity'] );
	update_post_meta( $venue_id, '_idpg_venue_hours_json', $data['hours'] );

	if ( $city_id ) {
		wp_set_object_terms( $venue_id, array( $city_id ), 'city' );
	}
}

$events = array(
	array(
		'title'      => 'Новогодний концерт «Зимние огни»',
		'slug'       => 'novogodniy-kontsert-zimnie-ogni',
		'content'    => '<p>Большой праздничный концерт с оркестром и солистами филармонии. Прозвучат признанные хиты, новогодние мелодии и премьера симфонической сюиты.</p><p>В программе — классика, джазовые аранжировки и сюрприз от ударной группы.</p>',
		'start'      => $today,
		'end'        => '',
		'time'       => '19:00',
		'venue'      => 'filarmoniya',
		'cat'        => 'concerts',
		'age'        => '12+',
		'price_from' => '800',
		'price_to'   => '1500',
		'free'       => 'no',
	),
	array(
		'title'      => 'Выставка «Город в акварели»',
		'slug'       => 'vystavka-gorod-v-akvareli',
		'content'    => '<p>Более 120 акварелей и графических листов художников Удмуртии: городские пейзажи, дворики, набережная и лица горожан.</p><p>Экспозиция объединяет работы разных поколений авторов и дополнена интерактивной картой города.</p>',
		'start'      => $week_ago,
		'end'        => $in_two_weeks,
		'time'       => '',
		'all_day'    => 'yes',
		'venue'      => 'museum',
		'cat'        => 'exhibits',
		'age'        => '6+',
		'price_from' => '',
		'price_to'   => '',
		'free'       => 'yes',
	),
	array(
		'title'      => 'Спектакль «Снежная королева»',
		'slug'       => 'spektakl-snezhnaya-koroleva',
		'content'    => '<p>Музыкальная сказка по мотивам произведения Ганса Христиана Андерсена. Яркие декорации, живой оркестр и знакомые с детства герои.</p>',
		'start'      => $saturday,
		'end'        => '',
		'time'       => '18:00',
		'venue'      => 'opera',
		'cat'        => 'theatre',
		'age'        => '6+',
		'price_from' => '500',
		'price_to'   => '1200',
		'free'       => 'no',
	),
	array(
		'title'      => 'Ледовое шоу «Морозко»',
		'slug'       => 'ledovoe-shou-morozko',
		'content'    => '<p>Семейное ледовое шоу с участием титулованных фигуристов, акробатических номеров и масштабных проекций.</p>',
		'start'      => $sunday,
		'end'        => '',
		'time'       => '17:00',
		'venue'      => 'ice',
		'cat'        => 'shows',
		'age'        => '0+',
		'price_from' => '900',
		'price_to'   => '2500',
		'free'       => 'no',
	),
	array(
		'title'      => 'Мастер-класс по валянию из шерсти',
		'slug'       => 'master-klass-valyanie-iz-shersti',
		'content'    => '<p>Создадим новогоднее панно в технике мокрого валяния. Материалы и инструменты предоставляются.</p><p>Подойдёт начинающим, занятие ведёт мастер народных художественных промыслов.</p>',
		'start'      => $friday,
		'end'        => '',
		'time'       => '12:00',
		'venue'      => 'crafts',
		'cat'        => 'workshops',
		'age'        => '12+',
		'price_from' => '',
		'price_to'   => '',
		'free'       => 'yes',
	),
	array(
		'title'      => 'Новогодняя ярмарка на Центральной площади',
		'slug'       => 'novogodnyaya-yarmarka',
		'content'    => '<p>Праздничные ряды с изделиями мастеров, горячим чаем и уличной едой. Для детей — карусель и аниматоры.</p><p>Ярмарка работает ежедневно до конца праздников.</p>',
		'start'      => $today,
		'end'        => $in_ten_days,
		'time'       => '',
		'all_day'    => 'yes',
		'venue'      => 'fair',
		'cat'        => 'fairs',
		'age'        => '0+',
		'price_from' => '',
		'price_to'   => '',
		'free'       => 'yes',
	),
);

foreach ( $events as $event ) {
	if ( get_page_by_path( $event['slug'], OBJECT, 'event' ) instanceof WP_Post ) {
		continue;
	}

	$venue_id = isset( $venue_ids[ $event['venue'] ] ) ? $venue_ids[ $event['venue'] ] : 0;

	$post_id = wp_insert_post(
		array(
			'post_type'    => 'event',
			'post_status'  => 'publish',
			'post_title'   => $event['title'],
			'post_name'    => $event['slug'],
			'post_content' => $event['content'],
			'post_excerpt' => wp_strip_all_tags( $event['content'] ),
		)
	);
	if ( is_wp_error( $post_id ) ) {
		continue;
	}

	update_post_meta( $post_id, '_idpg_start_date', $event['start'] );
	update_post_meta( $post_id, '_idpg_end_date', $event['end'] );
	update_post_meta( $post_id, '_idpg_all_day', isset( $event['all_day'] ) ? $event['all_day'] : 'no' );
	update_post_meta( $post_id, '_idpg_is_free', $event['free'] );
	update_post_meta( $post_id, '_idpg_currency', 'RUB' );
	update_post_meta( $post_id, '_idpg_price_from', $event['price_from'] );
	update_post_meta( $post_id, '_idpg_price_to', $event['price_to'] );
	update_post_meta( $post_id, '_idpg_ticket_status', 'in_sale' );
	update_post_meta( $post_id, '_idpg_ticket_type', 'external' );
	update_post_meta( $post_id, '_idpg_venue', $venue_id );
	update_post_meta( $post_id, '_idpg_address', $venue_id ? get_post_meta( $venue_id, '_idpg_venue_address', true ) : '' );
	update_post_meta( $post_id, '_idpg_views', (string) wp_rand( 40, 480 ) );

	if ( 'no' === $event['free'] ) {
		update_post_meta( $post_id, '_idpg_ticket_url', 'https://idupogorodu.ru/afisha/' . $event['slug'] . '/' );
	}

	if ( '' !== $event['time'] ) {
		update_post_meta(
			$post_id,
			'_idpg_sessions_json',
			wp_json_encode(
				array(
					array(
						'time'     => $event['time'],
						'price'    => $event['price_from'],
						'currency' => 'RUB',
						'url'      => '',
					),
				)
			)
		);
	}

	wp_set_object_terms( $post_id, $city_id ? array( $city_id ) : array(), 'city' );
	wp_set_object_terms( $post_id, ! empty( $categories[ $event['cat'] ] ) ? array( $categories[ $event['cat'] ] ) : array(), 'event_category' );
	wp_set_object_terms( $post_id, ! empty( $ages[ $event['age'] ] ) ? array( $ages[ $event['age'] ] ) : array(), 'age_rating' );
}
