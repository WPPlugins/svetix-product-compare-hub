<?php
/**
 * Technical glossary: the library of terms behind the "i" info popups shown
 * next to attributes (spec sheet, comparison table, filters). Editable from
 * Products > Glossary; each attribute can be linked to a term from
 * Products > Attributes.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Glossary {

	const OPTION_KEY = 'svpcx_glossary_terms';

	private static $instance = null;
	private $cache = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function get_terms() {
		if ( null === $this->cache ) {
			$saved       = get_option( self::OPTION_KEY, array() );
			$this->cache = is_array( $saved ) && ! empty( $saved ) ? $saved : $this->defaults();
		}
		return $this->cache;
	}

	public function get_term( $key ) {
		$terms = $this->get_terms();
		return isset( $terms[ $key ] ) ? $terms[ $key ] : null;
	}

	public function save_terms( $terms ) {
		update_option( self::OPTION_KEY, $terms );
		$this->cache = $terms;
	}

	public function maybe_seed_defaults() {
		$existing = get_option( self::OPTION_KEY, array() );
		if ( empty( $existing ) ) {
			update_option( self::OPTION_KEY, $this->defaults() );
		}
	}

	/**
	 * Default glossary: general terms that match the default attribute schema.
	 *
	 * @return array
	 */
	public function defaults() {
		return array(
			'release_date' => array(
				'label' => __( 'Release date', 'svetix-product-compare-hub' ),
				'text'  => __( 'The date the manufacturer made the product available for purchase. The catalog shows the most recent products first.', 'svetix-product-compare-hub' ),
			),
			'screen_size' => array(
				'label' => __( 'Screen size', 'svetix-product-compare-hub' ),
				'text'  => __( 'The diagonal of the screen measured in inches (1" = 2.54 cm). A bigger screen shows more content but makes the device larger and heavier.', 'svetix-product-compare-hub' ),
			),
			'oled' => array(
				'label' => __( 'OLED screen', 'svetix-product-compare-hub' ),
				'text'  => __( 'A screen technology where every pixel emits its own light. It delivers true blacks, vivid colors and high contrast, and saves energy when showing dark content. LCD/IPS screens use a backlight instead.', 'svetix-product-compare-hub' ),
			),
			'resolution' => array(
				'label' => __( 'Resolution', 'svetix-product-compare-hub' ),
				'text'  => __( 'The number of pixels that make up the image, width × height. More pixels on the same screen size mean sharper text and images.', 'svetix-product-compare-hub' ),
			),
			'refresh_rate' => array(
				'label' => __( 'Refresh rate', 'svetix-product-compare-hub' ),
				'text'  => __( 'How many times per second the screen redraws the image (Hz). Higher values such as 120 Hz make scrolling and animations look smoother than the classic 60 Hz.', 'svetix-product-compare-hub' ),
			),
			'processor' => array(
				'label' => __( 'Processor', 'svetix-product-compare-hub' ),
				'text'  => __( 'The "brain" of the device. It determines overall speed, graphics performance and energy efficiency. A newer or higher-tier processor usually means faster apps and better battery management.', 'svetix-product-compare-hub' ),
			),
			'ram' => array(
				'label' => __( 'Memory (RAM)', 'svetix-product-compare-hub' ),
				'text'  => __( 'The fast, temporary memory used to run the system and open apps. More RAM lets more apps stay open at the same time without reloading and keeps multitasking fluid.', 'svetix-product-compare-hub' ),
			),
			'storage' => array(
				'label' => __( 'Storage', 'svetix-product-compare-hub' ),
				'text'  => __( 'The internal space for apps, photos, videos and files. Unlike RAM, what is saved here stays even when the device is switched off.', 'svetix-product-compare-hub' ),
			),
			'battery' => array(
				'label' => __( 'Battery', 'svetix-product-compare-hub' ),
				'text'  => __( 'Battery capacity is measured in mAh (milliampere-hours): a higher number means more energy stored. Real battery life also depends on the screen, processor and how the product is used.', 'svetix-product-compare-hub' ),
			),
			'fast_charging' => array(
				'label' => __( 'Fast charging', 'svetix-product-compare-hub' ),
				'text'  => __( 'Charging at a higher power (measured in watts, W) to fill the battery faster. The charger must support the same standard to reach the maximum speed.', 'svetix-product-compare-hub' ),
			),
			'wireless_charging' => array(
				'label' => __( 'Wireless charging', 'svetix-product-compare-hub' ),
				'text'  => __( 'Charging by placing the device on a compatible pad, without plugging in a cable (usually the Qi standard). Slower than wired charging but more convenient.', 'svetix-product-compare-hub' ),
			),
			'wifi' => array(
				'label' => __( 'Wi-Fi', 'svetix-product-compare-hub' ),
				'text'  => __( 'Wireless network connection. Newer generations (Wi-Fi 6, 6E, 7) are faster and cope better with many devices connected at once, provided the router supports them too.', 'svetix-product-compare-hub' ),
			),
			'bluetooth' => array(
				'label' => __( 'Bluetooth', 'svetix-product-compare-hub' ),
				'text'  => __( 'Short-range wireless connection used for headphones, speakers, watches and other accessories. Newer versions offer better range, stability and energy efficiency.', 'svetix-product-compare-hub' ),
			),
			'usb_c' => array(
				'label' => __( 'USB-C', 'svetix-product-compare-hub' ),
				'text'  => __( 'The reversible universal connector used for charging and data transfer. The same plug can support different speeds and video output depending on the product.', 'svetix-product-compare-hub' ),
			),
			'5g' => array(
				'label' => __( '5G', 'svetix-product-compare-hub' ),
				'text'  => __( 'The fifth generation of mobile networks: faster downloads and lower latency than 4G/LTE, where the operator provides coverage.', 'svetix-product-compare-hub' ),
			),
			'anc' => array(
				'label' => __( 'Active noise cancelling (ANC)', 'svetix-product-compare-hub' ),
				'text'  => __( 'Microphones capture surrounding noise and the headphones produce an opposite sound wave that cancels it out, so you hear less of the environment even at low volume.', 'svetix-product-compare-hub' ),
			),
			'codec' => array(
				'label' => __( 'Audio codec', 'svetix-product-compare-hub' ),
				'text'  => __( 'The format used to send audio over Bluetooth (SBC, AAC, aptX, LDAC…). Higher-quality codecs preserve more detail, but both the source and the headphones must support them.', 'svetix-product-compare-hub' ),
			),
			'ip_rating' => array(
				'label' => __( 'Water and dust resistance (IP rating)', 'svetix-product-compare-hub' ),
				'text'  => __( 'An IP code such as IP67 or IP68 describes protection against dust (first digit) and water (second digit). Higher digits mean better protection, for example against immersion in fresh water.', 'svetix-product-compare-hub' ),
			),
			'warranty' => array(
				'label' => __( 'Warranty', 'svetix-product-compare-hub' ),
				'text'  => __( 'The period during which the manufacturer or seller repairs or replaces the product free of charge for defects that are not caused by misuse.', 'svetix-product-compare-hub' ),
			),
		);
	}
}
