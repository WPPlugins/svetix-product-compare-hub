<?php
/**
 * Sample catalog: 20 fictional products (laptops, headphones, smartwatches,
 * tablets) with invented brands and specifications, plus vector
 * illustrations generated on the fly (no third-party photos). Used on a
 * fresh installation, from Settings > Tools and by the demo build.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Demo_Data {

	const META_FLAG = '_svpcx_demo';
	const META_KEY  = '_svpcx_demo_key';

	/**
	 * Inserts the sample products when requested (option flag set on
	 * activation or from Settings > Tools). Runs on 'init' so taxonomies exist.
	 */
	/**
	 * Category names of the sample catalog, listed here so they are picked up
	 * for translation and shown in the visitor's language.
	 */
	public static function category_labels() {
		return array(
			'Laptops'      => __( 'Laptops', 'svetix-product-compare-hub' ),
			'Headphones'   => __( 'Headphones', 'svetix-product-compare-hub' ),
			'Smartwatches' => __( 'Smartwatches', 'svetix-product-compare-hub' ),
			'Tablets'      => __( 'Tablets', 'svetix-product-compare-hub' ),
		);
	}

	public static function maybe_seed_on_init() {
		if ( ! get_option( 'svpcx_seed_requested' ) ) {
			return;
		}
		delete_option( 'svpcx_seed_requested' );
		self::seed();
	}

	public static function count_samples() {
		return count(
			get_posts(
				array(
					'post_type'      => SVPCX_POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_key'       => self::META_FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			)
		);
	}

	/**
	 * Inserts every sample product not yet present (matched by title).
	 *
	 * @return int Number of products inserted.
	 */
	public static function seed() {
		$inserted = 0;
		foreach ( self::dataset() as $product ) {
			$existing = get_posts( array( 'post_type' => SVPCX_POST_TYPE, 'post_status' => 'any', 'title' => $product['title'], 'posts_per_page' => 1, 'fields' => 'ids' ) );
			if ( ! empty( $existing ) ) {
				continue;
			}
			self::insert_product( $product );
			$inserted++;
		}
		return $inserted;
	}

	/**
	 * Deletes every product flagged as sample (and empties the sample brands
	 * / categories that are left without products).
	 *
	 * @return int
	 */
	public static function remove_samples() {
		$ids = get_posts(
			array(
				'post_type'      => SVPCX_POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::META_FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( array( SVPCX_TAXONOMY_BRAND, SVPCX_TAXONOMY_CATEGORY ) as $tax ) {
			$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false ) );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				if ( 0 === (int) $term->count ) {
					wp_delete_term( $term->term_id, $tax );
				}
			}
		}
		return count( $ids );
	}

	/**
	 * Demo build reset: restores every sample product IN PLACE (same post ID,
	 * so comparisons and links opened by visitors keep working), re-creates
	 * the ones that were deleted and removes any product added by visitors.
	 */
	public static function restore_samples() {
		$keep = array();
		foreach ( self::dataset() as $product ) {
			$key      = sanitize_title( $product['title'] );
			$existing = get_posts(
				array(
					'post_type'      => SVPCX_POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);
			if ( empty( $existing ) ) {
				// Products seeded before the stable key existed: match by title.
				$existing = get_posts( array( 'post_type' => SVPCX_POST_TYPE, 'post_status' => 'any', 'title' => $product['title'], 'posts_per_page' => 1, 'fields' => 'ids' ) );
			}
			if ( ! empty( $existing ) ) {
				$post_id = (int) $existing[0];
				wp_update_post(
					array(
						'ID'           => $post_id,
						'post_status'  => 'publish',
						'post_title'   => $product['title'],
						'post_excerpt' => $product['excerpt'],
						'post_content' => $product['content'],
					)
				);
				self::write_product_data( $post_id, $product );
			} else {
				$post_id = self::insert_product( $product );
			}
			if ( $post_id ) {
				$keep[] = (int) $post_id;
			}
		}
		$all = get_posts( array( 'post_type' => SVPCX_POST_TYPE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
		foreach ( array_diff( $all, $keep ) as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( array( SVPCX_TAXONOMY_BRAND, SVPCX_TAXONOMY_CATEGORY ) as $tax ) {
			$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false ) );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					if ( 0 === (int) $term->count ) {
						wp_delete_term( $term->term_id, $tax );
					}
				}
			}
		}
	}

	/**
	 * Deletes ALL products (demo build reset).
	 */
	public static function remove_all_products() {
		$ids = get_posts( array( 'post_type' => SVPCX_POST_TYPE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( array( SVPCX_TAXONOMY_BRAND, SVPCX_TAXONOMY_CATEGORY ) as $tax ) {
			$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term_id ) {
					wp_delete_term( $term_id, $tax );
				}
			}
		}
	}

	private static function insert_product( $p ) {
		$post_id = wp_insert_post(
			array(
				'post_type'    => SVPCX_POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $p['title'],
				'post_excerpt' => $p['excerpt'],
				'post_content' => $p['content'],
			)
		);
		if ( ! $post_id || is_wp_error( $post_id ) ) {
			return 0;
		}
		self::write_product_data( $post_id, $p );
		return (int) $post_id;
	}

	/**
	 * Writes terms, meta, attributes and colors of a sample product.
	 */
	private static function write_product_data( $post_id, $p ) {
		wp_set_object_terms( $post_id, $p['brand'], SVPCX_TAXONOMY_BRAND );
		wp_set_object_terms( $post_id, $p['category'], SVPCX_TAXONOMY_CATEGORY );

		update_post_meta( $post_id, self::META_FLAG, '1' );
		update_post_meta( $post_id, self::META_KEY, sanitize_title( $p['title'] ) );
		update_post_meta( $post_id, '_svpcx_subtitle', $p['subtitle'] );
		update_post_meta( $post_id, '_svpcx_release_date', $p['release'] );
		update_post_meta( $post_id, '_svpcx_price', $p['price'] );
		update_post_meta( $post_id, '_svpcx_attrs', $p['attrs'] );
		update_post_meta( $post_id, '_svpcx_special', $p['highlights'] );
		SVPCX_Schema::write_filter_index( $post_id, $p['attrs'] );

		$colors = array();
		foreach ( $p['colors'] as $color ) {
			$colors[] = array(
				'name'   => $color[0],
				'slug'   => sanitize_title( $color[0] ),
				'hex'    => $color[1],
				'images' => array(
					self::svg_data_uri( $p['shape'], $color[1], 'front' ),
					self::svg_data_uri( $p['shape'], $color[1], 'alt' ),
				),
			);
		}
		update_post_meta( $post_id, '_svpcx_colors', $colors );
	}

	/* ------------------------------------------------------------------ */
	/* Dataset                                                              */
	/* ------------------------------------------------------------------ */

	private static function dataset() {
		$laptop = function ( $title, $brand, $subtitle, $release, $price, $attrs, $colors, $highlights, $excerpt, $content ) {
			return compact( 'title', 'brand', 'subtitle', 'release', 'price', 'attrs', 'colors', 'highlights', 'excerpt', 'content' ) + array( 'category' => 'Laptops', 'shape' => 'laptop' );
		};
		$head = function ( $title, $brand, $subtitle, $release, $price, $attrs, $colors, $highlights, $excerpt, $content ) {
			return compact( 'title', 'brand', 'subtitle', 'release', 'price', 'attrs', 'colors', 'highlights', 'excerpt', 'content' ) + array( 'category' => 'Headphones', 'shape' => 'headphones' );
		};
		$watch = function ( $title, $brand, $subtitle, $release, $price, $attrs, $colors, $highlights, $excerpt, $content ) {
			return compact( 'title', 'brand', 'subtitle', 'release', 'price', 'attrs', 'colors', 'highlights', 'excerpt', 'content' ) + array( 'category' => 'Smartwatches', 'shape' => 'watch' );
		};
		$tablet = function ( $title, $brand, $subtitle, $release, $price, $attrs, $colors, $highlights, $excerpt, $content ) {
			return compact( 'title', 'brand', 'subtitle', 'release', 'price', 'attrs', 'colors', 'highlights', 'excerpt', 'content' ) + array( 'category' => 'Tablets', 'shape' => 'tablet' );
		};

		return array(
			/* ---------------- Laptops (6) ---------------- */
			$laptop(
				'Nordlicht Aero 14', 'Nordlicht', 'Ultralight 14" laptop for people always on the move', '2026-03-12', '1,299 CHF',
				array( 'display_size' => '14', 'display_type' => 'OLED', 'display_resolution' => '2880 × 1800', 'display_refresh' => '120', 'processor' => 'Nordlicht N4 (10 cores)', 'ram' => '16, 32', 'storage' => '512, 1024', 'os' => 'Windows', 'battery_capacity' => '70', 'battery_life' => 'up to 18 h', 'charging' => '65 W USB-C', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 7', 'bluetooth' => '5.4', 'ports' => '2× USB-C, 1× USB-A, HDMI 2.1, jack', 'speakers' => '4 speakers, spatial audio', 'dimensions' => '312 × 220 × 14.9 mm', 'weight' => '1180', 'materials' => 'Magnesium alloy', 'warranty' => '2 years' ),
				array( array( 'Glacier Silver', '#C9D1DB' ), array( 'Deep Navy', '#1E2A44' ) ),
				array( 'Under 1.2 kg', 'Fanless silent mode', 'Backlit keyboard with 1.5 mm travel' ),
				'A 14-inch OLED laptop that weighs less than a bottle of water and lasts a full working day.',
				"The Aero 14 is built for travel: a magnesium chassis, an OLED screen that stays readable outdoors and a battery that comfortably covers a long day of meetings.\n\nThe keyboard keeps a full-size layout with 1.5 mm key travel, and the four-speaker system makes video calls sound natural."
			),
			$laptop(
				'Nordlicht Aero 16 Pro', 'Nordlicht', 'Creator laptop with 16" 4K screen and dedicated graphics', '2026-01-20', '2,499 CHF',
				array( 'display_size' => '16', 'display_type' => 'Mini-LED', 'display_resolution' => '3840 × 2400', 'display_refresh' => '165', 'processor' => 'Nordlicht N4 Pro (16 cores) + G8 graphics', 'ram' => '32, 64', 'storage' => '1024, 2048', 'os' => 'Windows', 'battery_capacity' => '99', 'battery_life' => 'up to 11 h', 'charging' => '140 W USB-C', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 7', 'bluetooth' => '5.4', 'ports' => '3× USB-C, 2× USB-A, HDMI 2.1, SD, jack', 'speakers' => '6 speakers', 'dimensions' => '356 × 250 × 18 mm', 'weight' => '2050', 'materials' => 'Aluminium', 'warranty' => '3 years' ),
				array( array( 'Space Grey', '#4B4F57' ), array( 'Frost', '#E4E8EC' ) ),
				array( 'Factory-calibrated 100% DCI-P3 screen', 'Full-size SD card reader', 'Two NVMe slots' ),
				'The Nordlicht workstation for video editors and 3D artists: a 16-inch Mini-LED panel and desktop-class graphics.',
				"Designed for heavy creative work, the Aero 16 Pro pairs a 16-core processor with dedicated graphics and up to 64 GB of memory.\n\nThe Mini-LED screen reaches 1000 nits for HDR grading, and the cooling system keeps fan noise low even under sustained load."
			),
			$laptop(
				'Vektra Slate 13', 'Vektra', 'Compact everyday laptop with all-day battery', '2025-09-05', '899 CHF',
				array( 'display_size' => '13.3', 'display_type' => 'IPS', 'display_resolution' => '2560 × 1600', 'display_refresh' => '60', 'processor' => 'Vektra V3 (8 cores)', 'ram' => '8, 16', 'storage' => '256, 512', 'os' => 'Windows', 'battery_capacity' => '58', 'battery_life' => 'up to 16 h', 'charging' => '45 W USB-C', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 6E', 'bluetooth' => '5.3', 'ports' => '2× USB-C, 1× USB-A, jack', 'speakers' => '2 speakers', 'dimensions' => '298 × 212 × 15.5 mm', 'weight' => '1250', 'materials' => 'Recycled aluminium', 'warranty' => '2 years' ),
				array( array( 'Sage', '#8FA98B' ), array( 'Graphite', '#3A3D42' ), array( 'Sand', '#D9C7A5' ) ),
				array( '50% recycled aluminium', 'Fingerprint reader in the power button', 'Fast charge: 50% in 30 minutes' ),
				'A no-nonsense 13-inch laptop for studying and office work, with a bright screen and long battery life.',
				"The Slate 13 focuses on the essentials: a sharp 2.5K screen, a quiet 8-core processor and a battery that lasts through lectures and commutes.\n\nIt ships in three colors and its chassis uses 50% recycled aluminium."
			),
			$laptop(
				'Vektra Slate 15 Touch', 'Vektra', '15.6" convertible with touch screen and pen support', '2025-11-14', '1,149 CHF',
				array( 'display_size' => '15.6', 'display_type' => 'IPS touch', 'display_resolution' => '1920 × 1200', 'display_refresh' => '60', 'processor' => 'Vektra V3 (8 cores)', 'ram' => '16', 'storage' => '512, 1024', 'os' => 'Windows', 'battery_capacity' => '63', 'battery_life' => 'up to 13 h', 'charging' => '65 W USB-C', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 6E', 'bluetooth' => '5.3', 'ports' => '2× USB-C, 2× USB-A, HDMI 2.0, jack', 'speakers' => '2 speakers', 'dimensions' => '357 × 235 × 17.9 mm', 'weight' => '1700', 'materials' => 'Aluminium and polycarbonate', 'warranty' => '2 years' ),
				array( array( 'Graphite', '#3A3D42' ), array( 'Ice Blue', '#B8D4E6' ) ),
				array( '360° hinge: laptop, tent and tablet modes', 'Pen included', 'Numeric keypad' ),
				'Flip it into a tablet to take notes, fold it into a tent to watch a film: the Slate 15 Touch adapts to how you work.',
				"A large 15.6-inch touch screen, a 360° hinge and the included pen turn the Slate 15 Touch into a digital notebook.\n\nThe keyboard includes a numeric keypad, and the two USB-A ports keep older accessories usable."
			),
			$laptop(
				'Aurion Forge 17', 'Aurion', 'Gaming laptop with 240 Hz screen and desktop-grade cooling', '2026-02-02', '2,199 CHF',
				array( 'display_size' => '17.3', 'display_type' => 'IPS', 'display_resolution' => '2560 × 1440', 'display_refresh' => '240', 'processor' => 'Aurion A9 (16 cores) + Forge X graphics', 'ram' => '32, 64', 'storage' => '1024, 2048', 'os' => 'Windows', 'battery_capacity' => '90', 'battery_life' => 'up to 7 h', 'charging' => '280 W barrel + 100 W USB-C', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 7', 'bluetooth' => '5.4', 'ports' => '2× USB-C, 3× USB-A, HDMI 2.1, Ethernet 2.5G, jack', 'speakers' => '4 speakers', 'dimensions' => '395 × 282 × 24 mm', 'weight' => '2800', 'materials' => 'Aluminium', 'warranty' => '2 years' ),
				array( array( 'Obsidian', '#17181C' ), array( 'Arctic White', '#F1F3F5' ) ),
				array( 'Per-key RGB keyboard', 'Vapor chamber cooling', 'MUX switch for direct graphics output' ),
				'A 17-inch gaming machine with a 240 Hz panel, desktop-class graphics and cooling that keeps its cool.',
				"The Forge 17 is Aurion's flagship gaming laptop. Its 240 Hz QHD panel and Forge X graphics are built for competitive play, while the vapor chamber keeps temperatures under control.\n\nA 2.5G Ethernet port and Wi-Fi 7 cover both wired and wireless setups."
			),
			$laptop(
				'Kestrel Note 14 Air', 'Kestrel', 'Affordable 14" laptop for school and home', '2025-08-18', '649 CHF',
				array( 'display_size' => '14', 'display_type' => 'IPS', 'display_resolution' => '1920 × 1200', 'display_refresh' => '60', 'processor' => 'Kestrel K2 (6 cores)', 'ram' => '8, 16', 'storage' => '256, 512', 'os' => 'Windows', 'battery_capacity' => '50', 'battery_life' => 'up to 12 h', 'charging' => '45 W USB-C', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 6', 'bluetooth' => '5.2', 'ports' => '1× USB-C, 2× USB-A, HDMI 1.4, jack', 'speakers' => '2 speakers', 'dimensions' => '322 × 214 × 17.5 mm', 'weight' => '1400', 'materials' => 'Polycarbonate', 'warranty' => '2 years' ),
				array( array( 'Mist Grey', '#B9BEC4' ), array( 'Coral', '#E88A7A' ) ),
				array( 'Spill-resistant keyboard', 'Webcam privacy shutter', 'Upgradeable memory and storage' ),
				'Everything a student needs at a fair price: a matte Full HD+ screen, a comfortable keyboard and a 12-hour battery.',
				"The Note 14 Air keeps the price down without cutting the essentials. Memory and storage can be upgraded later, and the keyboard is spill-resistant.\n\nA physical webcam shutter and a matte screen make it a sensible choice for classrooms."
			),

			/* ---------------- Headphones (5) ---------------- */
			$head(
				'Lumo Quiet 700', 'Lumo', 'Over-ear headphones with adaptive noise cancelling', '2026-04-08', '349 CHF',
				array( 'battery_life' => 'up to 40 h (ANC on)', 'charging' => 'USB-C, 10 min = 5 h', 'wireless_charging' => '0', 'bluetooth' => '5.4 (multipoint)', 'ports' => 'USB-C, 3.5 mm jack', 'speakers' => '40 mm drivers', 'noise_cancelling' => '1', 'codecs' => 'SBC, AAC, LDAC', 'weight' => '254', 'materials' => 'Protein leather, aluminium', 'water_resistance' => 'IPX4', 'warranty' => '2 years' ),
				array( array( 'Charcoal', '#2B2D31' ), array( 'Bone', '#E6E0D4' ), array( 'Moss', '#5E7A5B' ) ),
				array( 'Adaptive ANC with transparency mode', 'Connects to two devices at once', 'Foldable with hard case' ),
				'Lumo’s flagship over-ear headphones: adaptive noise cancelling, 40 hours of battery and a hard case in the box.',
				"The Quiet 700 adjusts noise cancelling to your surroundings automatically and switches to transparency mode with a touch.\n\nThey connect to two devices at the same time, fold flat into the included case and charge from USB-C."
			),
			$head(
				'Lumo Quiet Buds', 'Lumo', 'True wireless earbuds with noise cancelling', '2025-10-22', '179 CHF',
				array( 'battery_life' => '8 h + 24 h with case', 'charging' => 'USB-C, wireless', 'wireless_charging' => '1', 'bluetooth' => '5.3 (multipoint)', 'ports' => 'USB-C (case)', 'speakers' => '11 mm drivers', 'noise_cancelling' => '1', 'codecs' => 'SBC, AAC', 'weight' => '5.4', 'materials' => 'Polycarbonate', 'water_resistance' => 'IPX5', 'warranty' => '2 years' ),
				array( array( 'Charcoal', '#2B2D31' ), array( 'Cloud', '#F0F1F3' ), array( 'Lilac', '#C3B1E1' ) ),
				array( 'Wireless charging case', 'Wear detection: pauses when removed', 'Three sizes of ear tips' ),
				'Compact earbuds with real noise cancelling, a wireless charging case and up to 32 hours of total playtime.',
				"The Quiet Buds bring Lumo's noise cancelling to a pocket-sized format. Each bud weighs 5.4 g and is rated IPX5 against sweat and rain.\n\nThe case charges over USB-C or on any wireless pad."
			),
			$head(
				'Aurion Pulse Studio', 'Aurion', 'Studio-tuned wired and wireless headphones for producers', '2025-06-30', '299 CHF',
				array( 'battery_life' => 'up to 60 h', 'charging' => 'USB-C', 'wireless_charging' => '0', 'bluetooth' => '5.3', 'ports' => 'USB-C audio, 3.5 mm jack', 'speakers' => '45 mm planar drivers', 'noise_cancelling' => '0', 'codecs' => 'SBC, AAC, aptX Adaptive', 'weight' => '310', 'materials' => 'Steel headband, velour pads', 'water_resistance' => 'None', 'warranty' => '2 years' ),
				array( array( 'Black', '#111214' ) ),
				array( 'Planar magnetic drivers', 'Lossless audio over USB-C', 'Replaceable pads and cable' ),
				'Flat, honest sound for mixing and long listening sessions, with a 60-hour battery when you go wireless.',
				"The Pulse Studio uses planar magnetic drivers for a neutral, detailed sound. Plug in over USB-C for lossless audio, or go wireless with aptX Adaptive.\n\nPads and cables are user-replaceable."
			),
			$head(
				'Kestrel Move Sport', 'Kestrel', 'Open-ear sport earbuds that stay aware of traffic', '2026-05-15', '129 CHF',
				array( 'battery_life' => '10 h + 26 h with case', 'charging' => 'USB-C', 'wireless_charging' => '0', 'bluetooth' => '5.3', 'ports' => 'USB-C (case)', 'speakers' => '16 mm open drivers', 'noise_cancelling' => '0', 'codecs' => 'SBC, AAC', 'weight' => '9', 'materials' => 'Silicone, titanium wire', 'water_resistance' => 'IP55', 'warranty' => '2 years' ),
				array( array( 'Black', '#111214' ), array( 'Volt', '#C8F03C' ) ),
				array( 'Open design: hear your surroundings', 'Ear hooks for running and cycling', 'IP55 sweat and dust resistant' ),
				'Earbuds designed for runners and cyclists: an open fit that keeps you aware of traffic and hooks that never slip.',
				"The Move Sport sits outside the ear canal, so you keep hearing cars and people around you. Flexible titanium hooks hold them in place during any workout.\n\nThe case adds 26 hours of playtime."
			),
			$head(
				'Vektra Tone Mini', 'Vektra', 'Budget on-ear headphones with 50-hour battery', '2025-07-10', '69 CHF',
				array( 'battery_life' => 'up to 50 h', 'charging' => 'USB-C', 'wireless_charging' => '0', 'bluetooth' => '5.3', 'ports' => 'USB-C, 3.5 mm jack', 'speakers' => '32 mm drivers', 'noise_cancelling' => '0', 'codecs' => 'SBC, AAC', 'weight' => '165', 'materials' => 'Polycarbonate', 'water_resistance' => 'None', 'warranty' => '2 years' ),
				array( array( 'Black', '#111214' ), array( 'Rose', '#E7B4C0' ), array( 'Sky', '#9EC5E8' ) ),
				array( 'Foldable', 'Works wired when the battery is empty', 'Three bright colors' ),
				'Light, foldable on-ear headphones with a huge battery, at a price that makes them an easy second pair.',
				"The Tone Mini weighs 165 g, folds into a bag and runs for 50 hours on a charge. When the battery runs out, the 3.5 mm cable keeps the music going."
			),

			/* ---------------- Smartwatches (5) ---------------- */
			$watch(
				'Lumo Orbit 2', 'Lumo', 'Round smartwatch with AMOLED always-on display', '2026-03-27', '299 CHF',
				array( 'display_size' => '1.4', 'display_type' => 'AMOLED', 'display_resolution' => '466 × 466', 'display_refresh' => '60', 'processor' => 'Lumo W2', 'ram' => '2', 'storage' => '32', 'os' => 'Lumo OS', 'battery_capacity' => '480', 'battery_life' => 'up to 4 days', 'charging' => 'Wireless puck', 'wireless_charging' => '1', 'wifi' => 'Wi-Fi 5', 'bluetooth' => '5.3', 'cellular' => 'LTE (optional)', 'speakers' => 'Speaker and microphone', 'dimensions' => '45 × 45 × 11 mm', 'weight' => '47', 'materials' => 'Stainless steel, sapphire glass', 'water_resistance' => '5 ATM', 'warranty' => '2 years' ),
				array( array( 'Silver', '#C9CED4' ), array( 'Black', '#1B1C1F' ), array( 'Gold', '#D4B27A' ) ),
				array( 'Sapphire glass', 'ECG and blood oxygen sensors', 'Calls from the wrist with LTE' ),
				'A classic round watch face, a bright always-on AMOLED screen and four days of battery life.',
				"The Orbit 2 combines a stainless steel case and sapphire glass with the sensors expected from a modern smartwatch: heart rate, ECG, blood oxygen and sleep tracking.\n\nThe LTE version makes calls without a phone nearby."
			),
			$watch(
				'Lumo Orbit Lite', 'Lumo', 'Slim smartwatch with 10-day battery', '2025-09-19', '169 CHF',
				array( 'display_size' => '1.2', 'display_type' => 'AMOLED', 'display_resolution' => '390 × 390', 'display_refresh' => '60', 'processor' => 'Lumo W1', 'ram' => '1', 'storage' => '8', 'os' => 'Lumo OS Lite', 'battery_capacity' => '300', 'battery_life' => 'up to 10 days', 'charging' => 'Magnetic cable', 'wireless_charging' => '0', 'wifi' => 'None', 'bluetooth' => '5.3', 'cellular' => 'None', 'speakers' => 'None', 'dimensions' => '41 × 41 × 9.6 mm', 'weight' => '32', 'materials' => 'Aluminium', 'water_resistance' => '5 ATM', 'warranty' => '2 years' ),
				array( array( 'Black', '#1B1C1F' ), array( 'Rose Gold', '#D8A9A0' ) ),
				array( '10-day battery', 'Only 9.6 mm thin', '100+ sport modes' ),
				'A lighter, thinner Orbit that trades apps and calls for a battery that lasts a week and a half.',
				"The Orbit Lite is for people who want notifications, sleep and workout tracking without charging every night.\n\nAt 32 g and 9.6 mm, it disappears on the wrist."
			),
			$watch(
				'Aurion Trail X', 'Aurion', 'Rugged outdoor watch with dual-band GPS and offline maps', '2026-01-09', '449 CHF',
				array( 'display_size' => '1.43', 'display_type' => 'AMOLED', 'display_resolution' => '466 × 466', 'display_refresh' => '60', 'processor' => 'Aurion T3', 'ram' => '2', 'storage' => '32', 'os' => 'Aurion OS', 'battery_capacity' => '620', 'battery_life' => 'up to 14 days, 40 h GPS', 'charging' => 'Magnetic cable', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 5', 'bluetooth' => '5.3', 'cellular' => 'None', 'speakers' => 'Speaker and microphone', 'dimensions' => '48 × 48 × 13 mm', 'weight' => '64', 'materials' => 'Titanium, sapphire glass', 'water_resistance' => '10 ATM', 'warranty' => '2 years' ),
				array( array( 'Titanium', '#8E9399' ), array( 'Forest', '#3B5A45' ) ),
				array( 'Dual-band GPS', 'Offline topographic maps', 'Flashlight and barometric altimeter' ),
				'Built for mountains and trails: a titanium case, dual-band GPS and two weeks of battery.',
				"The Trail X keeps working where phones give up. Dual-band GPS stays accurate in valleys and forests, offline maps guide you without signal, and the 10 ATM case survives dives and storms."
			),
			$watch(
				'Vektra Pace', 'Vektra', 'Square fitness watch with training plans', '2025-11-03', '199 CHF',
				array( 'display_size' => '1.75', 'display_type' => 'AMOLED', 'display_resolution' => '390 × 450', 'display_refresh' => '60', 'processor' => 'Vektra P1', 'ram' => '1', 'storage' => '16', 'os' => 'Vektra OS', 'battery_capacity' => '350', 'battery_life' => 'up to 7 days', 'charging' => 'Magnetic cable', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 5', 'bluetooth' => '5.3', 'cellular' => 'None', 'speakers' => 'Speaker and microphone', 'dimensions' => '43 × 36 × 10.7 mm', 'weight' => '35', 'materials' => 'Aluminium', 'water_resistance' => '5 ATM', 'warranty' => '2 years' ),
				array( array( 'Black', '#1B1C1F' ), array( 'Blue', '#3B6FD1' ), array( 'Coral', '#E88A7A' ) ),
				array( 'Adaptive training plans', 'Running power on the wrist', 'Music storage for 300 songs' ),
				'A square-faced fitness watch that coaches you: adaptive training plans, running power and music without a phone.',
				"The Pace is Vektra's watch for runners and cyclists. It builds training plans that adapt to your recovery and stores music for phone-free workouts."
			),
			$watch(
				'Kestrel Band 5', 'Kestrel', 'Fitness band with two-week battery', '2025-05-20', '49 CHF',
				array( 'display_size' => '1.1', 'display_type' => 'AMOLED', 'display_resolution' => '126 × 294', 'display_refresh' => '60', 'processor' => 'Kestrel B1', 'ram' => '', 'storage' => '', 'os' => 'Kestrel Band OS', 'battery_capacity' => '180', 'battery_life' => 'up to 14 days', 'charging' => 'Magnetic cable', 'wireless_charging' => '0', 'wifi' => 'None', 'bluetooth' => '5.2', 'cellular' => 'None', 'speakers' => 'None', 'dimensions' => '46 × 18 × 11 mm', 'weight' => '22', 'materials' => 'Polycarbonate, silicone strap', 'water_resistance' => '5 ATM', 'warranty' => '2 years' ),
				array( array( 'Black', '#1B1C1F' ), array( 'Mint', '#A8E0C8' ), array( 'Orange', '#F0A05A' ) ),
				array( 'Two weeks of battery', 'Heart rate, sleep and stress tracking', 'Swappable straps in 12 colors' ),
				'The simplest way to track steps, sleep and heart rate — and to forget about the charger for two weeks.',
				"The Band 5 covers the basics of activity tracking in a 22 g package with a bright AMOLED display. Straps swap in seconds and come in twelve colors."
			),

			/* ---------------- Tablets (4) ---------------- */
			$tablet(
				'Nordlicht Tab 11 Pro', 'Nordlicht', '11" tablet with 120 Hz OLED and keyboard support', '2026-04-21', '849 CHF',
				array( 'display_size' => '11', 'display_type' => 'OLED', 'display_resolution' => '2560 × 1600', 'display_refresh' => '120', 'processor' => 'Nordlicht N4 (10 cores)', 'ram' => '8, 12', 'storage' => '256, 512', 'os' => 'Android', 'battery_capacity' => '8600', 'battery_life' => 'up to 14 h', 'charging' => '45 W USB-C', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 7', 'bluetooth' => '5.4', 'ports' => 'USB-C 3.2', 'cellular' => '5G (optional)', 'speakers' => '4 speakers', 'dimensions' => '254 × 166 × 5.9 mm', 'weight' => '480', 'materials' => 'Aluminium', 'water_resistance' => 'IP68', 'warranty' => '2 years' ),
				array( array( 'Graphite', '#3A3D42' ), array( 'Silver', '#C9CED4' ) ),
				array( 'Only 5.9 mm thin', 'Pen and keyboard cover available', 'IP68 water resistance' ),
				'A thin OLED tablet that turns into a laptop with the keyboard cover, and survives rain thanks to IP68.',
				"The Tab 11 Pro is Nordlicht's premium tablet: a 120 Hz OLED panel, four speakers and optional 5G.\n\nWith the keyboard cover and pen it replaces a laptop for notes, sketches and email."
			),
			$tablet(
				'Vektra Page 10', 'Vektra', 'Family tablet with kids mode and long battery', '2025-08-29', '329 CHF',
				array( 'display_size' => '10.4', 'display_type' => 'IPS', 'display_resolution' => '2000 × 1200', 'display_refresh' => '60', 'processor' => 'Vektra V2 (8 cores)', 'ram' => '4, 6', 'storage' => '64, 128', 'os' => 'Android', 'battery_capacity' => '7700', 'battery_life' => 'up to 13 h', 'charging' => '18 W USB-C', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 6', 'bluetooth' => '5.2', 'ports' => 'USB-C 2.0, microSD', 'cellular' => 'None', 'speakers' => '2 speakers', 'dimensions' => '246 × 155 × 7.4 mm', 'weight' => '470', 'materials' => 'Aluminium', 'water_resistance' => 'None', 'warranty' => '2 years' ),
				array( array( 'Grey', '#8E9399' ), array( 'Blue', '#3B6FD1' ) ),
				array( 'Kids mode with time limits', 'microSD slot up to 1 TB', 'Eye-care reading mode' ),
				'An affordable tablet for the whole family: kids mode, expandable storage and a 13-hour battery.',
				"The Page 10 is made for sofas and kitchens: a bright 10.4-inch screen, two speakers and a kids mode with time limits and content filters."
			),
			$tablet(
				'Aurion Canvas 13', 'Aurion', '13" drawing tablet with pressure-sensitive pen', '2026-02-16', '1,099 CHF',
				array( 'display_size' => '13', 'display_type' => 'OLED', 'display_resolution' => '2880 × 1920', 'display_refresh' => '120', 'processor' => 'Aurion A8 (12 cores)', 'ram' => '12, 16', 'storage' => '256, 512, 1024', 'os' => 'Android', 'battery_capacity' => '10200', 'battery_life' => 'up to 12 h', 'charging' => '65 W USB-C', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 7', 'bluetooth' => '5.4', 'ports' => 'USB-C 4', 'cellular' => 'None', 'speakers' => '4 speakers', 'dimensions' => '290 × 200 × 6.2 mm', 'weight' => '620', 'materials' => 'Aluminium', 'water_resistance' => 'None', 'warranty' => '2 years' ),
				array( array( 'Graphite', '#3A3D42' ) ),
				array( 'Pen with 8192 pressure levels included', 'Anti-glare etched glass', 'External display over USB-C 4' ),
				'A 13-inch OLED canvas for illustrators, with an included pen and glass that feels like paper.',
				"The Canvas 13 is a drawing tablet first: the pen offers 8192 pressure levels and tilt, and the etched glass adds friction for a paper-like feel.\n\nUSB-C 4 connects an external display for a two-screen setup."
			),
			$tablet(
				'Kestrel Tab 8 Mini', 'Kestrel', 'Compact 8" tablet for reading and travel', '2025-10-06', '199 CHF',
				array( 'display_size' => '8.4', 'display_type' => 'IPS', 'display_resolution' => '1920 × 1200', 'display_refresh' => '90', 'processor' => 'Kestrel K3 (8 cores)', 'ram' => '4, 8', 'storage' => '64, 128', 'os' => 'Android', 'battery_capacity' => '6000', 'battery_life' => 'up to 11 h', 'charging' => '18 W USB-C', 'wireless_charging' => '0', 'wifi' => 'Wi-Fi 6', 'bluetooth' => '5.2', 'ports' => 'USB-C 2.0, microSD, jack', 'cellular' => 'LTE (optional)', 'speakers' => '2 speakers', 'dimensions' => '202 × 126 × 7.8 mm', 'weight' => '310', 'materials' => 'Aluminium', 'water_resistance' => 'None', 'warranty' => '2 years' ),
				array( array( 'Grey', '#8E9399' ), array( 'Mint', '#A8E0C8' ) ),
				array( 'Fits in a jacket pocket', 'Headphone jack', 'Optional LTE' ),
				'A one-hand tablet for e-books, videos and maps on the road, with optional LTE and a headphone jack.',
				"The Tab 8 Mini weighs 310 g and fits in a jacket pocket. The 90 Hz screen keeps scrolling smooth, and the optional LTE keeps maps and email working while travelling."
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Illustrations                                                        */
	/* ------------------------------------------------------------------ */

	private static function adjust_hex( $hex, $percent ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$out = '#';
		foreach ( str_split( $hex, 2 ) as $part ) {
			$v = hexdec( $part );
			$v = $percent >= 0 ? $v + ( 255 - $v ) * $percent / 100 : $v + $v * $percent / 100;
			$out .= str_pad( dechex( (int) round( max( 0, min( 255, $v ) ) ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/**
	 * Vector illustration of a product family in a given color, encoded as
	 * a data URI so no image file has to be shipped or uploaded.
	 *
	 * @param string $shape laptop|headphones|watch|tablet.
	 * @param string $hex   Body color.
	 * @param string $side  front|alt.
	 * @return string
	 */
	public static function svg_data_uri( $shape, $hex, $side = 'front' ) {
		$light  = self::adjust_hex( $hex, 28 );
		$dark   = self::adjust_hex( $hex, -28 );
		$darker = self::adjust_hex( $hex, -48 );
		$uid    = substr( md5( $shape . $hex . $side ), 0, 6 );
		$w      = 800;
		$h      = 800;

		$defs  = '<defs>';
		$defs .= '<linearGradient id="b' . $uid . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $light . '"/><stop offset="0.55" stop-color="' . $hex . '"/><stop offset="1" stop-color="' . $dark . '"/></linearGradient>';
		$defs .= '<linearGradient id="s' . $uid . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#7C3AED"/><stop offset="0.5" stop-color="#4F46E5"/><stop offset="1" stop-color="#22D3EE"/></linearGradient>';
		$defs .= '<linearGradient id="g' . $uid . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ffffff" stop-opacity="0.35"/><stop offset="0.5" stop-color="#ffffff" stop-opacity="0"/></linearGradient>';
		$defs .= '</defs>';

		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $h . '">' . $defs;

		switch ( $shape ) {
			case 'laptop':
				if ( 'front' === $side ) {
					$svg .= '<rect x="110" y="140" width="580" height="380" rx="22" fill="url(#b' . $uid . ')" stroke="' . $darker . '" stroke-width="6"/>';
					$svg .= '<rect x="138" y="166" width="524" height="326" rx="10" fill="url(#s' . $uid . ')"/>';
					$svg .= '<polygon points="138,166 420,166 138,330" fill="url(#g' . $uid . ')"/>';
					$svg .= '<circle cx="400" cy="156" r="5" fill="#0b0b12" opacity=".8"/>';
					$svg .= '<path d="M60 540 h680 a14 14 0 0 1 14 14 v14 a30 30 0 0 1 -30 30 h-648 a30 30 0 0 1 -30 -30 v-14 a14 14 0 0 1 14 -14z" fill="' . $light . '" stroke="' . $darker . '" stroke-width="6"/>';
					$svg .= '<rect x="330" y="548" width="140" height="10" rx="5" fill="' . $darker . '" opacity=".5"/>';
				} else {
					$svg .= '<path d="M120 300 l560 0 l40 260 l-640 0 z" fill="url(#b' . $uid . ')" stroke="' . $darker . '" stroke-width="6"/>';
					$svg .= '<polygon points="120,300 420,300 160,460" fill="url(#g' . $uid . ')"/>';
					$svg .= '<circle cx="400" cy="430" r="26" fill="none" stroke="' . $darker . '" stroke-width="6" opacity=".7"/>';
					$svg .= '<path d="M60 560 h680 a14 14 0 0 1 14 14 v10 a30 30 0 0 1 -30 30 h-648 a30 30 0 0 1 -30 -30 v-10 a14 14 0 0 1 14 -14z" fill="' . $light . '" stroke="' . $darker . '" stroke-width="6"/>';
				}
				break;

			case 'headphones':
				if ( 'front' === $side ) {
					$svg .= '<path d="M180 470 v-120 a220 220 0 0 1 440 0 v120" fill="none" stroke="' . $darker . '" stroke-width="34" stroke-linecap="round"/>';
					$svg .= '<path d="M180 470 v-120 a220 220 0 0 1 440 0 v120" fill="none" stroke="url(#b' . $uid . ')" stroke-width="22" stroke-linecap="round"/>';
					$svg .= '<rect x="120" y="420" width="130" height="200" rx="46" fill="url(#b' . $uid . ')" stroke="' . $darker . '" stroke-width="6"/>';
					$svg .= '<rect x="550" y="420" width="130" height="200" rx="46" fill="url(#b' . $uid . ')" stroke="' . $darker . '" stroke-width="6"/>';
					$svg .= '<rect x="150" y="450" width="70" height="140" rx="30" fill="#15161a" opacity=".85"/>';
					$svg .= '<rect x="580" y="450" width="70" height="140" rx="30" fill="#15161a" opacity=".85"/>';
					$svg .= '<polygon points="120,420 250,420 120,520" fill="url(#g' . $uid . ')"/>';
				} else {
					$svg .= '<circle cx="400" cy="400" r="200" fill="url(#b' . $uid . ')" stroke="' . $darker . '" stroke-width="8"/>';
					$svg .= '<circle cx="400" cy="400" r="120" fill="#15161a" opacity=".9"/>';
					$svg .= '<circle cx="400" cy="400" r="40" fill="url(#s' . $uid . ')"/>';
					$svg .= '<polygon points="230,260 420,200 200,400" fill="url(#g' . $uid . ')"/>';
				}
				break;

			case 'watch':
				$svg .= '<rect x="330" y="60" width="140" height="180" rx="30" fill="' . $dark . '" stroke="' . $darker . '" stroke-width="6"/>';
				$svg .= '<rect x="330" y="560" width="140" height="180" rx="30" fill="' . $dark . '" stroke="' . $darker . '" stroke-width="6"/>';
				if ( 'front' === $side ) {
					$svg .= '<circle cx="400" cy="400" r="200" fill="url(#b' . $uid . ')" stroke="' . $darker . '" stroke-width="8"/>';
					$svg .= '<circle cx="400" cy="400" r="160" fill="#0b0b12"/>';
					$svg .= '<circle cx="400" cy="400" r="120" fill="none" stroke="url(#s' . $uid . ')" stroke-width="18" stroke-dasharray="560 200" stroke-linecap="round" transform="rotate(-90 400 400)"/>';
					$svg .= '<text x="400" y="418" text-anchor="middle" fill="#ffffff" font-family="Helvetica, Arial, sans-serif" font-size="54" font-weight="700">10:09</text>';
					$svg .= '<rect x="596" y="360" width="22" height="80" rx="8" fill="' . $darker . '"/>';
					$svg .= '<polygon points="230,260 400,200 220,400" fill="url(#g' . $uid . ')"/>';
				} else {
					$svg .= '<rect x="220" y="220" width="360" height="360" rx="90" fill="url(#b' . $uid . ')" stroke="' . $darker . '" stroke-width="8"/>';
					$svg .= '<circle cx="400" cy="400" r="70" fill="#15161a" opacity=".85"/>';
					$svg .= '<circle cx="400" cy="400" r="26" fill="url(#s' . $uid . ')" opacity=".9"/>';
					$svg .= '<polygon points="220,220 420,220 220,420" fill="url(#g' . $uid . ')"/>';
				}
				break;

			case 'tablet':
			default:
				if ( 'front' === $side ) {
					$svg .= '<rect x="110" y="170" width="580" height="460" rx="34" fill="url(#b' . $uid . ')" stroke="' . $darker . '" stroke-width="6"/>';
					$svg .= '<rect x="140" y="200" width="520" height="400" rx="16" fill="url(#s' . $uid . ')"/>';
					$svg .= '<polygon points="140,200 440,200 140,400" fill="url(#g' . $uid . ')"/>';
					$svg .= '<circle cx="400" cy="185" r="5" fill="#0b0b12" opacity=".8"/>';
				} else {
					$svg .= '<rect x="110" y="170" width="580" height="460" rx="34" fill="url(#b' . $uid . ')" stroke="' . $darker . '" stroke-width="6"/>';
					$svg .= '<rect x="150" y="205" width="90" height="90" rx="24" fill="' . $darker . '" opacity=".9"/>';
					$svg .= '<circle cx="180" cy="235" r="18" fill="#111116" stroke="' . $light . '" stroke-width="4"/>';
					$svg .= '<circle cx="215" cy="265" r="12" fill="#111116" stroke="' . $light . '" stroke-width="3"/>';
					$svg .= '<polygon points="110,170 460,170 110,470" fill="url(#g' . $uid . ')"/>';
				}
				break;
		}

		$svg .= '</svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}
}
