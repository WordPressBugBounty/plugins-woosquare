<?php
/**
 * Freemius Initialization — Free (WP.org) build. CI copies to square-freemius.php.
 *
 * @package Woosquare_Plus
 */

if ( ! function_exists( 'woosquare_fs' ) ) {
	/**
	 * Create a helper function for easy SDK access.
	 */
	function woosquare_fs() {
		global $woosquare_fs;

		if ( ! isset( $woosquare_fs ) ) {
			require_once __DIR__ . '/freemius/start.php';

			$woosquare_fs = fs_dynamic_init(
				array(
					'id'                  => '1378',
					'slug'                => 'woosquare',
					'type'                => 'plugin',
					'public_key'          => 'pk_823382e5b579047e3a8bb6fa6790d',
					'is_premium'          => false,
					'has_premium_version' => true,
					'has_addons'          => false,
					'has_paid_plans'      => true,
					'menu'                => array(
						'slug'       => 'square-settings',
						'first-path' => 'admin.php?page=wc-shop-sync-dashboard',
						'contact'    => false,
						'support'    => false,
					),
				)
			);
		}

		return $woosquare_fs;
	}

	woosquare_fs();

	/**
	 * @return string
	 */
	function woosquare_fs_dashboard_admin_url() {
		$slug = class_exists( 'WooSquare_Dashboard' ) ? WooSquare_Dashboard::DASHBOARD_SLUG : 'wc-shop-sync-dashboard';

		return admin_url( 'admin.php?page=' . $slug );
	}

	/**
	 * @param string $url Default Freemius URL.
	 * @return string
	 */
	function woosquare_fs_dashboard_redirect_url( $url ) {
		return woosquare_fs_dashboard_admin_url();
	}

	woosquare_fs()->add_filter( 'after_connect_url', 'woosquare_fs_dashboard_redirect_url' );
	woosquare_fs()->add_filter( 'after_pending_connect_url', 'woosquare_fs_dashboard_redirect_url' );
	woosquare_fs()->add_filter( 'after_skip_url', 'woosquare_fs_dashboard_redirect_url' );
	woosquare_fs()->add_filter( 'after_delegation_url', 'woosquare_fs_dashboard_redirect_url' );

	/**
	 * Free activate → Dashboard (WP-1251).
	 *
	 * @return void
	 */
	function woosquare_fs_redirect_on_free_activation() {
		if ( ! is_admin() || is_network_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		$fs = woosquare_fs();
		if ( ! is_object( $fs ) || ! method_exists( $fs, 'is_plugin_activation' ) || ! $fs->is_plugin_activation() ) {
			return;
		}

		delete_transient( 'fs_plugin_woosquare_activated' );
		wp_safe_redirect( woosquare_fs_dashboard_admin_url() );
		exit;
	}

	add_action( 'admin_init', 'woosquare_fs_redirect_on_free_activation', 20 );

	do_action( 'woosquare_fs_loaded' );
}
