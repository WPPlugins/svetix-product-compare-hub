<?php
/**
 * Attribute schema: the groups and attributes that describe every product
 * (defined by the site owner under Products > Attributes). The schema drives
 * the product edit screen, the spec sheet, the comparison table, the card
 * badges and the catalog filters.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Schema {

	const OPTION_KEY = 'svpcx_schema';

	/** Attribute types available in the schema editor. */
	const TYPES = array( 'text', 'number', 'multi', 'yesno', 'longtext' );

	private static $instance = null;
	private $cache = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Translates a runtime label (attribute label, group title, sample
	 * category name) when a translation exists for it, otherwise returns it
	 * unchanged. Default labels are stored in English, so community language
	 * packs translate them; labels typed by the site owner are shown as typed.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function label( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return $text;
		}
		return translate( $text, 'svetix-product-compare-hub' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
	}

	/**
	 * Icons available for attribute groups (key => label). Markup in SVPCX_Render::icon().
	 *
	 * @return array
	 */
	public static function group_icons() {
		return array(
			'info'     => __( 'Info', 'svetix-product-compare-hub' ),
			'display'  => __( 'Screen', 'svetix-product-compare-hub' ),
			'chip'     => __( 'Chip / performance', 'svetix-product-compare-hub' ),
			'camera'   => __( 'Camera', 'svetix-product-compare-hub' ),
			'battery'  => __( 'Battery', 'svetix-product-compare-hub' ),
			'signal'   => __( 'Connectivity', 'svetix-product-compare-hub' ),
			'shield'   => __( 'Design / durability', 'svetix-product-compare-hub' ),
			'sparkles' => __( 'Features', 'svetix-product-compare-hub' ),
			'audio'    => __( 'Audio', 'svetix-product-compare-hub' ),
			'box'      => __( 'Box / package', 'svetix-product-compare-hub' ),
			'ruler'    => __( 'Dimensions', 'svetix-product-compare-hub' ),
			'tag'      => __( 'Tag / price', 'svetix-product-compare-hub' ),
			'leaf'     => __( 'Eco / materials', 'svetix-product-compare-hub' ),
			'bolt'     => __( 'Power', 'svetix-product-compare-hub' ),
		);
	}

	/**
	 * Attribute types (key => label).
	 *
	 * @return array
	 */
	public static function type_labels() {
		return array(
			'text'     => __( 'Text', 'svetix-product-compare-hub' ),
			'number'   => __( 'Number (+ unit)', 'svetix-product-compare-hub' ),
			'multi'    => __( 'List of values (comma separated)', 'svetix-product-compare-hub' ),
			'yesno'    => __( 'Yes / No', 'svetix-product-compare-hub' ),
			'longtext' => __( 'Long text', 'svetix-product-compare-hub' ),
		);
	}

	/**
	 * Current schema (groups with attributes), defaults when never saved.
	 *
	 * @return array
	 */
	public function get_groups() {
		if ( null === $this->cache ) {
			$saved       = get_option( self::OPTION_KEY, array() );
			$this->cache = ( is_array( $saved ) && ! empty( $saved ) ) ? $this->sanitize( $saved ) : $this->defaults();
		}
		return $this->cache;
	}

	/**
	 * Flat list of attributes: key => attribute (with 'group' key added).
	 *
	 * @return array
	 */
	public function get_attributes() {
		$out = array();
		foreach ( $this->get_groups() as $group ) {
			foreach ( $group['attributes'] as $attr ) {
				$attr['group']  = $group['key'];
				$out[ $attr['key'] ] = $attr;
			}
		}
		return $out;
	}

	/**
	 * Attributes that feed the catalog filters.
	 *
	 * @return array key => attribute.
	 */
	public function get_filterable() {
		return array_filter(
			$this->get_attributes(),
			function ( $a ) {
				return ! empty( $a['filter'] ) && 'longtext' !== $a['type'];
			}
		);
	}

	/**
	 * Attributes shown as small badges in the catalog card.
	 *
	 * @return array key => attribute.
	 */
	public function get_card_attributes() {
		return array_filter(
			$this->get_attributes(),
			function ( $a ) {
				return ! empty( $a['card'] ) && 'longtext' !== $a['type'];
			}
		);
	}

	public function get_attribute( $key ) {
		$all = $this->get_attributes();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Saves the schema (already sanitized) and clears the cache.
	 *
	 * @param array $groups Groups.
	 */
	public function save_groups( $groups ) {
		$groups = $this->sanitize( $groups );
		update_option( self::OPTION_KEY, $groups );
		$this->cache = $groups;
	}

	/**
	 * Seeds the default schema on a fresh installation. The labels are stored
	 * in English (source language) so they can be translated on the fly for
	 * every site language by label().
	 */
	public function maybe_seed_defaults() {
		$existing = get_option( self::OPTION_KEY, array() );
		if ( ! empty( $existing ) ) {
			return;
		}
		$switched = function_exists( 'switch_to_locale' ) && 'en_US' !== determine_locale() && switch_to_locale( 'en_US' );
		update_option( self::OPTION_KEY, $this->defaults() );
		if ( $switched ) {
			restore_previous_locale();
		}
	}

	/**
	 * Normalizes a schema array coming from the editor form or the database.
	 * Unknown types fall back to "text"; keys are made unique.
	 *
	 * @param array $groups Raw groups.
	 * @return array
	 */
	public function sanitize( $groups ) {
		$out       = array();
		$used_keys = array();
		$used_grp  = array();
		$icons     = array_keys( self::group_icons() );

		foreach ( (array) $groups as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$title = isset( $group['title'] ) ? sanitize_text_field( $group['title'] ) : '';
			if ( '' === $title ) {
				continue;
			}
			$gkey = isset( $group['key'] ) ? sanitize_key( $group['key'] ) : '';
			if ( '' === $gkey ) {
				$gkey = sanitize_key( str_replace( '-', '_', sanitize_title( $title ) ) );
			}
			if ( '' === $gkey ) {
				$gkey = 'group';
			}
			$base = $gkey;
			$n    = 2;
			while ( isset( $used_grp[ $gkey ] ) ) {
				$gkey = $base . '_' . $n++;
			}
			$used_grp[ $gkey ] = true;

			$icon = isset( $group['icon'] ) && in_array( $group['icon'], $icons, true ) ? $group['icon'] : 'info';

			$attrs = array();
			if ( ! empty( $group['attributes'] ) && is_array( $group['attributes'] ) ) {
				foreach ( $group['attributes'] as $attr ) {
					if ( ! is_array( $attr ) ) {
						continue;
					}
					$label = isset( $attr['label'] ) ? sanitize_text_field( $attr['label'] ) : '';
					if ( '' === $label ) {
						continue;
					}
					$key = isset( $attr['key'] ) ? sanitize_key( $attr['key'] ) : '';
					if ( '' === $key ) {
						$key = sanitize_key( str_replace( '-', '_', sanitize_title( $label ) ) );
					}
					if ( '' === $key ) {
						$key = 'attr';
					}
					$base = $key;
					$n    = 2;
					while ( isset( $used_keys[ $key ] ) ) {
						$key = $base . '_' . $n++;
					}
					$used_keys[ $key ] = true;

					$type = isset( $attr['type'] ) && in_array( $attr['type'], self::TYPES, true ) ? $attr['type'] : 'text';

					$attrs[] = array(
						'key'    => $key,
						'label'  => $label,
						'type'   => $type,
						'unit'   => isset( $attr['unit'] ) ? sanitize_text_field( $attr['unit'] ) : '',
						'filter' => empty( $attr['filter'] ) ? 0 : 1,
						'card'   => empty( $attr['card'] ) ? 0 : 1,
					);
				}
			}

			$out[] = array(
				'key'        => $gkey,
				'title'      => $title,
				'icon'       => $icon,
				'attributes' => $attrs,
			);
		}

		return $out;
	}

	/**
	 * Default schema for a new installation: a general-purpose set of groups
	 * that fits most electronics and consumer products. Everything can be
	 * renamed, removed or extended from Products > Attributes.
	 *
	 * @return array
	 */
	public function defaults() {
		$a = function ( $key, $label, $type = 'text', $unit = '', $filter = 0, $card = 0 ) {
			return compact( 'key', 'label', 'type', 'unit', 'filter', 'card' );
		};

		return array(
			array(
				'key'        => 'display',
				'title'      => __( 'Display', 'svetix-product-compare-hub' ),
				'icon'       => 'display',
				'attributes' => array(
					$a( 'display_size', __( 'Screen size', 'svetix-product-compare-hub' ), 'number', '"', 0, 1 ),
					$a( 'display_type', __( 'Screen type', 'svetix-product-compare-hub' ), 'text', '', 1, 0 ),
					$a( 'display_resolution', __( 'Resolution', 'svetix-product-compare-hub' ), 'text', '', 0, 0 ),
					$a( 'display_refresh', __( 'Refresh rate', 'svetix-product-compare-hub' ), 'number', 'Hz', 0, 0 ),
				),
			),
			array(
				'key'        => 'performance',
				'title'      => __( 'Performance', 'svetix-product-compare-hub' ),
				'icon'       => 'chip',
				'attributes' => array(
					$a( 'processor', __( 'Processor', 'svetix-product-compare-hub' ), 'text', '', 0, 0 ),
					$a( 'ram', __( 'Memory (RAM)', 'svetix-product-compare-hub' ), 'multi', 'GB', 1, 1 ),
					$a( 'storage', __( 'Storage', 'svetix-product-compare-hub' ), 'multi', 'GB', 1, 1 ),
					$a( 'os', __( 'Operating system', 'svetix-product-compare-hub' ), 'text', '', 1, 0 ),
				),
			),
			array(
				'key'        => 'battery',
				'title'      => __( 'Battery & charging', 'svetix-product-compare-hub' ),
				'icon'       => 'battery',
				'attributes' => array(
					$a( 'battery_capacity', __( 'Battery capacity', 'svetix-product-compare-hub' ), 'number', 'mAh', 0, 0 ),
					$a( 'battery_life', __( 'Battery life', 'svetix-product-compare-hub' ), 'text', '', 0, 1 ),
					$a( 'charging', __( 'Charging', 'svetix-product-compare-hub' ), 'text', '', 0, 0 ),
					$a( 'wireless_charging', __( 'Wireless charging', 'svetix-product-compare-hub' ), 'yesno', '', 1, 0 ),
				),
			),
			array(
				'key'        => 'connectivity',
				'title'      => __( 'Connectivity', 'svetix-product-compare-hub' ),
				'icon'       => 'signal',
				'attributes' => array(
					$a( 'wifi', __( 'Wi-Fi', 'svetix-product-compare-hub' ), 'text', '', 0, 0 ),
					$a( 'bluetooth', __( 'Bluetooth', 'svetix-product-compare-hub' ), 'text', '', 0, 0 ),
					$a( 'ports', __( 'Ports', 'svetix-product-compare-hub' ), 'text', '', 0, 0 ),
					$a( 'cellular', __( 'Mobile network', 'svetix-product-compare-hub' ), 'text', '', 1, 0 ),
				),
			),
			array(
				'key'        => 'audio',
				'title'      => __( 'Audio', 'svetix-product-compare-hub' ),
				'icon'       => 'audio',
				'attributes' => array(
					$a( 'speakers', __( 'Speakers', 'svetix-product-compare-hub' ), 'text', '', 0, 0 ),
					$a( 'noise_cancelling', __( 'Active noise cancelling', 'svetix-product-compare-hub' ), 'yesno', '', 1, 0 ),
					$a( 'codecs', __( 'Audio codecs', 'svetix-product-compare-hub' ), 'text', '', 0, 0 ),
				),
			),
			array(
				'key'        => 'design',
				'title'      => __( 'Design & durability', 'svetix-product-compare-hub' ),
				'icon'       => 'shield',
				'attributes' => array(
					$a( 'dimensions', __( 'Dimensions', 'svetix-product-compare-hub' ), 'text', '', 0, 0 ),
					$a( 'weight', __( 'Weight', 'svetix-product-compare-hub' ), 'number', 'g', 0, 1 ),
					$a( 'materials', __( 'Materials', 'svetix-product-compare-hub' ), 'text', '', 0, 0 ),
					$a( 'water_resistance', __( 'Water resistance', 'svetix-product-compare-hub' ), 'text', '', 1, 0 ),
					$a( 'warranty', __( 'Warranty', 'svetix-product-compare-hub' ), 'text', '', 0, 0 ),
				),
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Value helpers                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Meta key holding the filter index of an attribute (one meta row per value).
	 *
	 * @param string $key Attribute key.
	 * @return string
	 */
	public static function filter_meta_key( $key ) {
		return '_svpcx_f_' . sanitize_key( $key );
	}

	/**
	 * Splits a raw "multi" value into clean items.
	 *
	 * @param string|array $raw Raw value.
	 * @return array
	 */
	public static function split_multi( $raw ) {
		if ( is_array( $raw ) ) {
			$parts = $raw;
		} else {
			$parts = preg_split( '/\s*[,;\n]\s*/', (string) $raw );
		}
		$parts = array_map( 'trim', (array) $parts );
		$parts = array_filter( $parts, 'strlen' );
		return array_values( array_unique( $parts ) );
	}

	/**
	 * Formats a stored value for display, according to the attribute type.
	 *
	 * @param array        $attr  Attribute definition.
	 * @param string|array $value Stored value.
	 * @return string Plain text (not escaped).
	 */
	public static function format_value( $attr, $value ) {
		$unit = isset( $attr['unit'] ) ? trim( (string) $attr['unit'] ) : '';
		$with_unit = function ( $v ) use ( $unit ) {
			$v = trim( (string) $v );
			if ( '' === $v || '' === $unit ) {
				return $v;
			}
			// 1024 GB reads better as 1 TB (same for MB -> GB).
			if ( is_numeric( $v ) && $v >= 1024 && 0 === ( (int) $v % 1024 ) ) {
				if ( 'GB' === $unit ) {
					return ( (int) $v / 1024 ) . ' TB';
				}
				if ( 'MB' === $unit ) {
					return ( (int) $v / 1024 ) . ' GB';
				}
			}
			// Units that read as symbols stick to the number (6.7"), words get a space (12 GB).
			return preg_match( '/^["\'%°]/', $unit ) ? $v . $unit : $v . ' ' . $unit;
		};

		switch ( isset( $attr['type'] ) ? $attr['type'] : 'text' ) {
			case 'yesno':
				if ( '' === (string) $value ) {
					return '';
				}
				return ( '1' === (string) $value || 'yes' === $value || true === $value ) ? __( 'Yes', 'svetix-product-compare-hub' ) : __( 'No', 'svetix-product-compare-hub' );
			case 'multi':
				$parts = self::split_multi( $value );
				return implode( ' / ', array_map( $with_unit, $parts ) );
			case 'number':
				return $with_unit( $value );
			default:
				return trim( (string) ( is_array( $value ) ? implode( ', ', $value ) : $value ) );
		}
	}

	/**
	 * Short version for the catalog card: a "multi" attribute shows its
	 * range (min–max) instead of every value.
	 *
	 * @param array        $attr  Attribute definition.
	 * @param string|array $value Stored value.
	 * @return string
	 */
	public static function format_value_short( $attr, $value ) {
		if ( 'multi' === $attr['type'] ) {
			$parts = self::split_multi( $value );
			if ( count( $parts ) > 1 ) {
				$numeric = array_filter( $parts, 'is_numeric' );
				if ( count( $numeric ) === count( $parts ) ) {
					$unit = trim( (string) $attr['unit'] );
					return min( $parts ) . '–' . max( $parts ) . ( '' !== $unit ? ' ' . $unit : '' );
				}
			}
		}
		return self::format_value( $attr, $value );
	}

	/**
	 * Distinct filter values for an attribute, formatted, sorted (numerically
	 * when possible), across all published products.
	 *
	 * @param array $attr Attribute definition.
	 * @return array value => label.
	 */
	public static function filter_values( $attr ) {
		global $wpdb;
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s AND p.post_status = 'publish' AND pm.meta_value <> ''",
				self::filter_meta_key( $attr['key'] ),
				SVPCX_POST_TYPE
			)
		);
		$rows = array_values( array_unique( array_map( 'trim', (array) $rows ) ) );
		$all_numeric = ! empty( $rows ) && count( array_filter( $rows, 'is_numeric' ) ) === count( $rows );
		if ( $all_numeric ) {
			usort( $rows, function ( $x, $y ) { return $x <=> $y; } );
		} else {
			natcasesort( $rows );
			$rows = array_values( $rows );
		}
		$out = array();
		foreach ( $rows as $v ) {
			if ( 'yesno' === $attr['type'] ) {
				$out[ $v ] = '1' === $v ? __( 'Yes', 'svetix-product-compare-hub' ) : __( 'No', 'svetix-product-compare-hub' );
			} elseif ( 'multi' === $attr['type'] || 'number' === $attr['type'] ) {
				$out[ $v ] = self::format_value( array_merge( $attr, array( 'type' => 'number' ) ), $v );
			} else {
				$out[ $v ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Rewrites the filter index meta of a product from its stored attributes.
	 *
	 * @param int   $post_id Product ID.
	 * @param array $attrs   key => value.
	 */
	public static function write_filter_index( $post_id, $attrs ) {
		$schema = self::instance()->get_attributes();
		foreach ( $schema as $key => $attr ) {
			$meta_key = self::filter_meta_key( $key );
			delete_post_meta( $post_id, $meta_key );
			if ( empty( $attr['filter'] ) || ! isset( $attrs[ $key ] ) ) {
				continue;
			}
			$value  = $attrs[ $key ];
			$values = 'multi' === $attr['type'] ? self::split_multi( $value ) : array( trim( (string) $value ) );
			foreach ( $values as $v ) {
				if ( '' !== $v ) {
					add_post_meta( $post_id, $meta_key, $v );
				}
			}
		}
	}

	/**
	 * Rebuilds the filter index of every product (after the schema changes).
	 */
	public static function rebuild_filter_index() {
		$ids = get_posts(
			array(
				'post_type'      => SVPCX_POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$attrs = get_post_meta( $id, '_svpcx_attrs', true );
			self::write_filter_index( $id, is_array( $attrs ) ? $attrs : array() );
		}
	}
}
