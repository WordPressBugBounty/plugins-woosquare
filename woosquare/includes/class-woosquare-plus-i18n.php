<?php
/**
 * Define the internationalization functionality
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @link  wpexperts.io
 * @since 1.0.0
 *
 * @package    Woosquare_Plus
 * @subpackage Woosquare_Plus/includes
 */

/**
 * Define the internationalization functionality.
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @since      1.0.0
 * @package    Woosquare_Plus
 * @subpackage Woosquare_Plus/includes
 */
class Woosquare_Plus_I18n {



	/**
	 * Load the plugin text domain for translation.
	 *
	 * @since 1.0.0
	 */
	public function load_plugin_textdomain() {
		$languages_path = dirname( plugin_basename( __FILE__ ) ) . '/../languages/';
		load_plugin_textdomain( 'woosquare-plus', false, $languages_path );
		// Gateway and payment strings use the woosquare domain (WP 6.7+ — load on init, not just-in-time before init).
		load_plugin_textdomain( 'woosquare', false, $languages_path );
	}
}
