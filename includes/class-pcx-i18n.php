<?php
/**
 * Languages: the plugin ships in English, Italian, French, German and
 * Serbian. Visitors pick the language with a flag switcher (cookie based,
 * independent from the WordPress site language); the site owner decides
 * which languages are offered, the default one, the order, the labels and
 * the icons (Products > Settings > Languages).
 *
 * This file is loaded before 'plugins_loaded' so the locale filter is in
 * place when WordPress loads the plugin text domain.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_I18n {

	const COOKIE = 'svpcx_lang';
	const QUERY  = 'svpcx_lang';

	/** @var string|null Current language code (en, it, fr, de, sr). */
	private static $current = null;

	/** @var bool While true every plugin string is returned in English (used when seeding defaults). */
	private static $force_source = false;

	/** @var array|null Language settings cache. */
	private static $settings = null;

	/**
	 * Languages shipped with the plugin.
	 *
	 * @return array code => array( name, locale )
	 */
	public static function languages() {
		return array(
			'en' => array( 'name' => 'English', 'locale' => 'en_US' ),
			'it' => array( 'name' => 'Italiano', 'locale' => 'it_IT' ),
			'fr' => array( 'name' => 'Français', 'locale' => 'fr_FR' ),
			'de' => array( 'name' => 'Deutsch', 'locale' => 'de_DE' ),
			'sr' => array( 'name' => 'Srpski', 'locale' => 'sr_RS' ),
		);
	}

	/**
	 * Default language settings (stored inside the 'svpcx_settings' option under
	 * the 'languages' key so the demo reset and the defaults filter apply).
	 *
	 * @return array
	 */
	public static function default_settings() {
		$labels = array();
		$icons  = array();
		$order  = array();
		foreach ( self::languages() as $code => $lang ) {
			$labels[ $code ] = '';
			$icons[ $code ]  = '';
			$order[]         = $code;
		}
		return array(
			'enabled'        => $order,
			'order'          => $order,
			'default'        => 'auto',
			'labels'         => $labels,
			'icons'          => $icons,
			'show_switcher'  => 1,
			'switcher_style' => 'flags',
			'switcher_align' => 'right',
			'admin_language' => 'site',
		);
	}

	/**
	 * Language settings merged with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		if ( null !== self::$settings ) {
			return self::$settings;
		}
		$all = class_exists( 'SVPCX_Admin' ) ? SVPCX_Admin::get_settings() : get_option( 'svpcx_settings', array() );
		$s   = ( is_array( $all ) && isset( $all['languages'] ) && is_array( $all['languages'] ) ) ? $all['languages'] : array();
		self::$settings = self::sanitize_settings( $s );
		return self::$settings;
	}

	/** Clears the settings cache (after saving). */
	public static function flush_cache() {
		self::$settings = null;
	}

	/**
	 * Normalizes a language settings array (from the form or the database).
	 *
	 * @param array $s Raw settings.
	 * @return array
	 */
	public static function sanitize_settings( $s ) {
		$codes    = array_keys( self::languages() );
		$defaults = self::default_settings();
		$s        = wp_parse_args( is_array( $s ) ? $s : array(), $defaults );

		$order = array();
		foreach ( (array) $s['order'] as $code ) {
			if ( in_array( $code, $codes, true ) && ! in_array( $code, $order, true ) ) {
				$order[] = $code;
			}
		}
		foreach ( $codes as $code ) {
			if ( ! in_array( $code, $order, true ) ) {
				$order[] = $code;
			}
		}
		$enabled = array_values( array_intersect( $order, (array) $s['enabled'] ) );
		if ( empty( $enabled ) ) {
			$enabled = array( 'en' );
		}
		$default = $s['default'];
		if ( 'auto' !== $default && ! in_array( $default, $enabled, true ) ) {
			$default = 'auto';
		}
		$show_switcher = empty( $s['show_switcher'] ) ? 0 : 1;
		$labels = array();
		$icons  = array();
		foreach ( $codes as $code ) {
			$labels[ $code ] = isset( $s['labels'][ $code ] ) ? sanitize_text_field( $s['labels'][ $code ] ) : '';
			$icons[ $code ]  = isset( $s['icons'][ $code ] ) ? esc_url_raw( trim( (string) $s['icons'][ $code ] ) ) : '';
		}
		$admin = $s['admin_language'];
		if ( ! in_array( $admin, array_merge( array( 'site', 'switcher' ), $codes ), true ) ) {
			$admin = 'site';
		}
		return array(
			'enabled'        => $enabled,
			'order'          => $order,
			'default'        => $default,
			'labels'         => $labels,
			'icons'          => $icons,
			'show_switcher'  => $show_switcher,
			'switcher_style' => in_array( $s['switcher_style'], array( 'flags', 'flags_labels', 'labels' ), true ) ? $s['switcher_style'] : 'flags',
			'switcher_align' => in_array( $s['switcher_align'], array( 'left', 'center', 'right' ), true ) ? $s['switcher_align'] : 'right',
			'admin_language' => $admin,
		);
	}

	/**
	 * Enabled languages in display order.
	 *
	 * @return array code => array( name, locale, label, icon )
	 */
	public static function enabled_languages() {
		$s   = self::settings();
		$all = self::languages();
		$out = array();
		foreach ( $s['order'] as $code ) {
			if ( ! in_array( $code, $s['enabled'], true ) ) {
				continue;
			}
			$out[ $code ]          = $all[ $code ];
			$out[ $code ]['label'] = '' !== $s['labels'][ $code ] ? $s['labels'][ $code ] : $all[ $code ]['name'];
			$out[ $code ]['icon']  = $s['icons'][ $code ];
		}
		return $out;
	}

	/**
	 * Maps a WordPress locale (it_IT, de_CH, fr_BE, sr_RS…) to a plugin language code.
	 *
	 * @param string $locale Locale.
	 * @return string|null
	 */
	public static function code_from_locale( $locale ) {
		$prefix = strtolower( substr( (string) $locale, 0, 2 ) );
		return array_key_exists( $prefix, self::languages() ) ? $prefix : null;
	}

	/**
	 * Language chosen by the visitor (query string, then cookie), falling back
	 * to the default language of the settings.
	 *
	 * @return string
	 */
	public static function current() {
		if ( null !== self::$current ) {
			return self::$current;
		}
		$s       = self::settings();
		$enabled = $s['enabled'];
		$code    = '';

		if ( isset( $_REQUEST[ self::QUERY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$code = sanitize_key( wp_unslash( $_REQUEST[ self::QUERY ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		} elseif ( isset( $_COOKIE[ self::COOKIE ] ) ) {
			$code = sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		}
		if ( ! in_array( $code, $enabled, true ) ) {
			$code = $s['default'];
			if ( 'auto' === $code ) {
				$code = self::code_from_locale( get_locale() );
			}
			if ( ! $code || ! in_array( $code, $enabled, true ) ) {
				$code = $enabled[0];
			}
		}
		self::$current = $code;
		return $code;
	}

	/**
	 * Locale of the current language.
	 *
	 * @return string
	 */
	public static function current_locale() {
		$langs = self::languages();
		$code  = self::current();
		return isset( $langs[ $code ] ) ? $langs[ $code ]['locale'] : 'en_US';
	}

	/**
	 * Locale used for the plugin's own strings on the current request.
	 *
	 * @param string $locale WordPress locale.
	 * @return string
	 */
	public static function plugin_locale( $locale ) {
		if ( self::$force_source ) {
			return 'en_US';
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			$s = self::settings();
			if ( 'site' === $s['admin_language'] ) {
				return $locale;
			}
			if ( 'switcher' !== $s['admin_language'] ) {
				$langs = self::languages();
				return isset( $langs[ $s['admin_language'] ] ) ? $langs[ $s['admin_language'] ]['locale'] : $locale;
			}
		}
		return self::current_locale();
	}

	/**
	 * Hooks. Called at file load (before plugins_loaded).
	 */
	public static function boot() {
		add_filter( 'plugin_locale', array( __CLASS__, 'filter_plugin_locale' ), 10, 2 );
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_set_cookie' ), 1 );
		add_shortcode( 'svpcx_lang_switcher', array( __CLASS__, 'shortcode' ) );
	}

	public static function filter_plugin_locale( $locale, $domain ) {
		if ( SVPCX_TEXTDOMAIN !== $domain ) {
			return $locale;
		}
		return self::plugin_locale( $locale );
	}

	/**
	 * Remembers the language chosen through ?svpcx_lang=xx in a cookie (1 year).
	 */
	public static function maybe_set_cookie() {
		if ( ! isset( $_GET[ self::QUERY ] ) || headers_sent() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$code = sanitize_key( wp_unslash( $_GET[ self::QUERY ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! array_key_exists( $code, self::languages() ) ) {
			return;
		}
		$path = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
		setcookie( self::COOKIE, $code, time() + YEAR_IN_SECONDS, $path, defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '', is_ssl(), false );
		$_COOKIE[ self::COOKIE ] = $code;
	}

	/**
	 * Translates a runtime string (attribute labels, group titles, glossary
	 * entries…) when the plugin knows it, otherwise returns it unchanged.
	 * Default attribute/glossary names are stored in English and shown in the
	 * visitor's language; names typed by the site owner are shown as typed.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function t( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return $text;
		}
		return translate( $text, 'svetix-product-compare-hub' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
	}

	/**
	 * Runs a callback with every plugin string in English (source language).
	 * Used to seed default attributes/glossary so their names can later be
	 * translated on the fly for every visitor.
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	public static function with_source( $callback ) {
		self::$force_source = true;
		self::load_textdomain();
		$result = call_user_func( $callback );
		self::$force_source = false;
		self::load_textdomain();
		return $result;
	}

	/**
	 * (Re)loads the plugin text domain for the current language. When the
	 * language is English (no .mo file) an empty translation set is
	 * registered so WordPress does not fall back to the site language.
	 */
	public static function load_textdomain() {
		global $l10n;
		unload_textdomain( SVPCX_TEXTDOMAIN, true );
		// Placeholder first: reading the settings below may translate a default
		// value, which must not trigger WordPress' just-in-time loading.
		$l10n[ SVPCX_TEXTDOMAIN ] = new NOOP_Translations();
		$locale = self::plugin_locale( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() );
		$loaded = false;
		if ( 'en_US' !== $locale ) {
			$mofile = SVPCX_PLUGIN_DIR . 'languages/' . SVPCX_TEXTDOMAIN . '-' . $locale . '.mo';
			if ( file_exists( $mofile ) ) {
				// The file is read into a plain MO object: unlike the shared
				// translation controller it does not depend on the current
				// site locale, so the plugin can speak Italian on an English
				// site (and the other way round).
				if ( ! class_exists( 'MO' ) ) {
					require_once ABSPATH . WPINC . '/pomo/mo.php';
				}
				$mo = new MO();
				if ( $mo->import_from_file( $mofile ) ) {
					$l10n[ SVPCX_TEXTDOMAIN ] = $mo;
					$loaded                 = true;
				}
			}
		}
		if ( ! $loaded ) {
			// English (or missing file): register an empty set so WordPress
			// does not load the site language just-in-time instead.
			$l10n[ SVPCX_TEXTDOMAIN ] = new NOOP_Translations();
		}
	}

	/**
	 * Turns labels stored in a translated language back into their English
	 * source (only for strings the plugin knows). Used once when upgrading
	 * installations made before 1.1.0, whose defaults were stored translated.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function to_source( $text ) {
		static $reverse = null;
		if ( null === $reverse ) {
			$reverse = array();
			if ( ! class_exists( 'MO' ) ) {
				require_once ABSPATH . WPINC . '/pomo/mo.php';
			}
			foreach ( self::languages() as $lang ) {
				$file = SVPCX_PLUGIN_DIR . 'languages/' . SVPCX_TEXTDOMAIN . '-' . $lang['locale'] . '.mo';
				if ( ! file_exists( $file ) ) {
					continue;
				}
				$mo = new MO();
				if ( ! $mo->import_from_file( $file ) ) {
					continue;
				}
				foreach ( $mo->entries as $entry ) {
					if ( empty( $entry->translations[0] ) || '' === $entry->singular ) {
						continue;
					}
					$reverse[ $entry->translations[0] ] = $entry->singular;
				}
			}
		}
		$text = (string) $text;
		return isset( $reverse[ $text ] ) ? $reverse[ $text ] : $text;
	}

	/* ------------------------------------------------------------------ */
	/* Switcher                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Built-in flag (inline SVG) for a language.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function flag_svg( $code ) {
		$w = 'viewBox="0 0 24 16" width="24" height="16" aria-hidden="true" focusable="false"';
		switch ( $code ) {
			case 'it':
				return '<svg ' . $w . '><rect width="8" height="16" fill="#009246"/><rect x="8" width="8" height="16" fill="#fff"/><rect x="16" width="8" height="16" fill="#ce2b37"/></svg>';
			case 'fr':
				return '<svg ' . $w . '><rect width="8" height="16" fill="#0055a4"/><rect x="8" width="8" height="16" fill="#fff"/><rect x="16" width="8" height="16" fill="#ef4135"/></svg>';
			case 'de':
				return '<svg ' . $w . '><rect width="24" height="16" fill="#000"/><rect y="5.33" width="24" height="5.34" fill="#dd0000"/><rect y="10.67" width="24" height="5.33" fill="#ffce00"/></svg>';
			case 'sr':
				return '<svg ' . $w . '><rect width="24" height="16" fill="#c6363c"/><rect y="5.33" width="24" height="5.34" fill="#0c4076"/><rect y="10.67" width="24" height="5.33" fill="#fff"/></svg>';
			case 'en':
			default:
				return '<svg ' . $w . '><rect width="24" height="16" fill="#012169"/><path d="M0 0l24 16M24 0L0 16" stroke="#fff" stroke-width="3.2"/><path d="M0 0l24 16M24 0L0 16" stroke="#c8102e" stroke-width="1.6"/><path d="M12 0v16M0 8h24" stroke="#fff" stroke-width="5"/><path d="M12 0v16M0 8h24" stroke="#c8102e" stroke-width="3"/></svg>';
		}
	}

	/**
	 * Icon markup for a language: custom image if set, otherwise the built-in flag.
	 *
	 * @param string $code Code.
	 * @param string $icon Custom icon URL (may be empty).
	 * @param string $alt  Alt text.
	 * @return string
	 */
	public static function icon_html( $code, $icon = '', $alt = '' ) {
		if ( '' !== $icon ) {
			return '<img class="pcx-lang-icon" src="' . esc_url( $icon ) . '" alt="' . esc_attr( $alt ) . '" width="24" height="16" loading="lazy">';
		}
		return '<span class="pcx-lang-icon pcx-lang-flag">' . self::flag_svg( $code ) . '</span>';
	}

	/**
	 * URL of the current page with ?svpcx_lang=xx.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function switch_url( $code ) {
		if ( is_admin() ) {
			$url = admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE );
		} else {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			$url = '' !== $uri ? home_url( $uri ) : home_url( '/' );
		}
		$url = remove_query_arg( self::QUERY, $url );
		return add_query_arg( self::QUERY, $code, $url );
	}

	/**
	 * Flag switcher markup (empty when only one language is enabled or the
	 * switcher is disabled and $force is false).
	 *
	 * @param bool $force Render even when "show switcher" is off (shortcode).
	 * @param string $style Style override.
	 * @return string
	 */
	public static function switcher_html( $force = false, $style = '' ) {
		$s     = self::settings();
		$langs = self::enabled_languages();
		if ( count( $langs ) < 2 || ( ! $force && empty( $s['show_switcher'] ) ) ) {
			return '';
		}
		$style   = in_array( $style, array( 'flags', 'flags_labels', 'labels' ), true ) ? $style : $s['switcher_style'];
		$current = self::current();
		$out     = '<nav class="pcx-lang-switcher pcx-lang-style-' . esc_attr( $style ) . ' pcx-lang-align-' . esc_attr( $s['switcher_align'] ) . '" aria-label="' . esc_attr__( 'Language', 'svetix-product-compare-hub' ) . '" data-pcx-lang-switcher>';
		foreach ( $langs as $code => $lang ) {
			$is_current = $code === $current;
			$out       .= '<a class="pcx-lang-link' . ( $is_current ? ' is-current' : '' ) . '" href="' . esc_url( self::switch_url( $code ) ) . '" hreflang="' . esc_attr( $code ) . '" lang="' . esc_attr( $code ) . '" title="' . esc_attr( $lang['label'] ) . '" data-lang="' . esc_attr( $code ) . '"' . ( $is_current ? ' aria-current="true"' : '' ) . '>';
			if ( 'labels' !== $style ) {
				$out .= self::icon_html( $code, $lang['icon'], $lang['label'] );
			}
			if ( 'flags' !== $style ) {
				$out .= '<span class="pcx-lang-label">' . esc_html( $lang['label'] ) . '</span>';
			} else {
				$out .= '<span class="screen-reader-text pcx-sr-only">' . esc_html( $lang['label'] ) . '</span>';
			}
			$out .= '</a>';
		}
		return $out . '</nav>';
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'style' => '' ), $atts, 'svpcx_lang_switcher' );
		return self::switcher_html( true, $atts['style'] );
	}
}

SVPCX_I18n::boot();
