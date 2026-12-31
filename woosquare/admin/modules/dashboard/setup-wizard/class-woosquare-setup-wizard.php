<?php
/**
 * Setup wizard controller — reuses existing WC Shop Sync options and handlers.
 *
 * @package Woosquare_Plus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard modal setup wizard.
 */
class WooSquare_Setup_Wizard {

	const COMPLETED_OPTION = 'woosquare_setup_wizard_completed';
	const NONCE_ACTION     = 'woosquare_wizard_nonce';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 110 );

		foreach ( array( 'get_state', 'save_location', 'refresh_locations', 'disconnect', 'save_payments', 'complete', 'render_step', 'render_partial', 'sync_status' ) as $action ) {
			add_action( 'wp_ajax_woosquare_wizard_' . $action, array( __CLASS__, 'ajax_' . $action ) );
		}
	}

	/**
	 * @param string $hook_suffix Admin hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! WooSquare_Dashboard::is_dashboard_admin_hook( $hook_suffix ) ) {
			return;
		}

		$base = plugin_dir_url( __FILE__ );
		$css  = __DIR__ . '/css/setup-wizard.css';
		$js   = __DIR__ . '/js/setup-wizard.js';
		$ver  = file_exists( $css ) ? (string) filemtime( $css ) : WOOSQUARE_VERSION;

		wp_enqueue_style( 'woosquare-setup-wizard', $base . 'css/setup-wizard.css', array( 'woosquare-dashboard' ), $ver );
		wp_enqueue_script( 'woosquare-setup-wizard', $base . 'js/setup-wizard.js', array( 'jquery' ), file_exists( $js ) ? (string) filemtime( $js ) : $ver, true );

		wp_localize_script(
			'woosquare-setup-wizard',
			'woosquareWizard',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( self::NONCE_ACTION ),
				'moduleNonce' => wp_create_nonce( 'my_woosquare_ajax_nonce' ),
				'modeNonce'   => wp_create_nonce( 'sandbox-mode-checker' ),
				'pricingUrl'      => WooSquare_Dashboard::get_upgrade_url(),
				'imagesUrl'       => WooSquare_Dashboard::images_url(),
				'dashboardNonce'  => wp_create_nonce( WooSquare_Dashboard::DASHBOARD_NONCE_ACTION ),
				'autoOpen'    => self::should_auto_open(),
				'initialStep' => self::get_initial_step_from_request(),
			)
		);
	}

	/**
	 * @return bool
	 */
	private static function should_auto_open() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['wizard'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['wizard'] ) );
	}

	/**
	 * @return string
	 */
	private static function get_initial_step_from_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : 'connect';
		return in_array( $step, self::get_step_keys(), true ) ? $step : 'connect';
	}

	/**
	 * @return string
	 */
	private static function env_suffix() {
		return get_transient( 'is_sandbox' );
	}

	/**
	 * Ensure checkout title/description exist; keep existing non-empty values.
	 *
	 * @param array $settings `woocommerce_square_plus*_settings`.
	 * @return array
	 */
	private static function ensure_main_gateway_checkout_labels( array $settings ) {
		if ( '' === trim( (string) ( $settings['title'] ?? '' ) ) ) {
			$settings['title'] = __( 'Credit card (Square)', 'woosquare' );
		}
		if ( '' === trim( (string) ( $settings['description'] ?? '' ) ) ) {
			$settings['description'] = __( 'Pay with your credit card via Square.', 'woosquare' );
		}

		return $settings;
	}

	/**
	 * @return bool
	 */
	public static function is_pro_plan() {
		return ! WooSquare_Dashboard::should_show_pro_banner();
	}

	/**
	 * @return bool
	 */
	public static function is_token_connected() {
		return ! empty( get_option( 'woo_square_access_token_cauth' . self::env_suffix() ) );
	}

	/**
	 * Masked Square connection identifier for display (never expose full token).
	 *
	 * @return string
	 */
	public static function get_masked_connection_id() {
		$suffix = self::env_suffix();
		$auth   = get_option( 'woo_square_auth_response' . $suffix, array() );
		if ( is_array( $auth ) && ! empty( $auth['merchant_id'] ) ) {
			$id = (string) $auth['merchant_id'];
			if ( strlen( $id ) > 8 ) {
				return str_repeat( '•', 8 ) . substr( $id, -4 );
			}
			return $id;
		}

		$token = get_option( 'woo_square_access_token_cauth' . $suffix );
		if ( $token && strlen( $token ) > 8 ) {
			return str_repeat( '•', 12 ) . substr( $token, -4 );
		}

		return '';
	}

	/**
	 * @return string
	 */
	public static function get_connect_error_message() {
		$notice = get_option( 'woo_square_auth_notice' . self::env_suffix(), '' );
		return is_string( $notice ) ? $notice : '';
	}

	/**
	 * @return bool
	 */
	public static function has_currency_mismatch() {
		$woo = get_option( 'woocommerce_currency' );
		$sq  = get_option( 'woo_square_account_currency_code' );
		return $woo && $sq && $woo !== $sq;
	}

	/**
	 * @return array<string, bool>
	 */
	public static function get_module_flags() {
		$modules = get_option( 'activate_modules_woosquare_plus' . self::env_suffix(), array() );
		if ( ! is_array( $modules ) ) {
			$modules = array();
		}

		return array(
			'products' => ! empty( $modules['items_sync']['module_activate'] ),
			'payments' => ! empty( $modules['woosquare_payment']['module_activate'] ),
		);
	}

	/**
	 * @param array<string, bool>|null $flags Module flags.
	 * @return array<int, string>
	 */
	public static function get_steps( $flags = null ) {
		if ( null === $flags ) {
			$flags = self::get_module_flags();
		}

		$steps = array( 'connect', 'location', 'modules' );
		if ( ! empty( $flags['products'] ) ) {
			$steps[] = 'products';
		}
		if ( ! empty( $flags['payments'] ) ) {
			$steps[] = 'payments';
		}
		$steps[] = 'review';

		return $steps;
	}

	/**
	 * @return array<int, string>
	 */
	public static function get_step_keys() {
		return array( 'connect', 'location', 'modules', 'products', 'payments', 'review' );
	}

	/**
	 * @return string
	 */
	public static function get_connect_url() {
		$redirect = add_query_arg(
			array(
				'woosquare_sandbox' => ( 'sandbox' === self::env_suffix() ),
				'page'              => WooSquare_Dashboard::DASHBOARD_SLUG,
				'wizard'            => '1',
				'step'              => 'connect',
				'app_name'          => WOOSQU_PLUS_APPNAME,
				'plug'              => WOOSQU_PLUS_PLUGIN_NAME,
			),
			admin_url( 'admin.php' )
		);

		$redirect = wp_nonce_url( $redirect, 'connect_woosquare', 'wc_woosquare_token_nonce' );

		return add_query_arg(
			array(
				'redirect' => rawurlencode( rawurlencode( $redirect ) ),
				'scopes'   => apply_filters( 'custom_scopes_filter', WOOSQU_PLUS_SCOPES ),
			),
			WOOSQU_PLUS_CONNECTURL . '/login/'
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_locations_list() {
		$raw      = get_option( 'woo_square_locations' . self::env_suffix(), array() );
		$selected = get_option( 'woo_square_location_id' . self::env_suffix() );
		$list     = array();

		if ( ! is_array( $raw ) ) {
			return $list;
		}

		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			foreach ( $row as $id => $label ) {
				$name   = is_string( $label ) ? preg_replace( '/\s*\|\s*.*$/', '', $label ) : '';
				$list[] = array(
					'id'       => (string) $id,
					'name'     => trim( (string) $name ),
					'currency' => get_option( 'woo_square_account_currency_code' ),
					'selected' => ( (string) $id === (string) $selected ),
				);
			}
		}

		return $list;
	}

	/**
	 * @return bool
	 */
	public static function is_sync_running() {
		return get_option( 'woo_square_running_sync' )
			&& ( time() - (int) get_option( 'woo_square_running_sync_time' ) ) < ( 20 * MINUTE_IN_SECONDS );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_payment_state() {
		$suffix = self::env_suffix();
		$main   = get_option( 'woocommerce_square_plus' . $suffix . '_settings', array() );
		if ( ! is_array( $main ) ) {
			$main = array();
		}

		$gateway_on = static function ( $base ) use ( $suffix ) {
			$opt = get_option( $base . $suffix . '_settings', array() );
			return is_array( $opt ) && ! empty( $opt['enabled'] ) && 'yes' === $opt['enabled'];
		};

		return array(
			'square'           => ! empty( $main['enabled'] ) && 'yes' === $main['enabled'],
			'google_pay'       => $gateway_on( 'woocommerce_square_google_pay' ),
			'apple_pay'        => $gateway_on( 'woocommerce_square_apple_pay' ),
			'ach_payment'      => $gateway_on( 'woocommerce_square_ach_payment' ),
			'after_pay'        => $gateway_on( 'woocommerce_square_after_pay' ),
			'cash_app_pay'     => $gateway_on( 'woocommerce_square_cash_app_pay' ),
			'express_checkout' => ! empty( $main['express_checkout_enabled'] ) && 'yes' === $main['express_checkout_enabled'],
			'gift_card'        => ! empty( $main['gift_card_enabled'] ) && 'yes' === $main['gift_card_enabled'],
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function build_state() {
		$flags       = self::get_module_flags();
		$suffix      = self::env_suffix();
		$location_id = get_option( 'woo_square_location_id' . $suffix );
		$connected   = self::is_token_connected();

		$connect_error = self::get_connect_error_message();

		return array(
			'steps'               => self::get_steps( $flags ),
			'isPro'               => self::is_pro_plan(),
			'environment'         => ( 'sandbox' === $suffix ) ? 'sandbox' : 'production',
			'connected'           => $connected,
			'connectError'        => $connect_error,
			'maskedConnectionId'  => $connected ? self::get_masked_connection_id() : '',
			'businessName'        => WooSquare_Dashboard::get_business_name(),
			'locationId'          => $location_id ? (string) $location_id : '',
			'locationName'        => WooSquare_Dashboard::get_location_name(),
			'locations'           => self::get_locations_list(),
			'currencyMismatch'    => self::has_currency_mismatch(),
			'squareCurrency'      => get_option( 'woo_square_account_currency_code' ),
			'wooCurrency'         => get_option( 'woocommerce_currency' ),
			'modules'             => $flags,
			'payments'            => self::get_payment_state(),
			'syncRunning'         => self::is_sync_running(),
			'completed'           => (bool) get_option( self::COMPLETED_OPTION, false ),
			'connectUrl'          => self::get_connect_url(),
			'canContinueConnect'  => $connected,
			'canContinueLocation' => $connected && ! empty( $location_id ) && ! self::has_currency_mismatch(),
		);
	}

	/**
	 * @return void
	 */
	private static function verify_ajax() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'woosquare' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
	}

	/**
	 * @return void
	 */
	public static function ajax_get_state() {
		self::verify_ajax();
		wp_send_json_success( self::build_state() );
	}

	/**
	 * @return void
	 */
	public static function ajax_save_location() {
		self::verify_ajax();

		$location_id = isset( $_POST['location_id'] ) ? sanitize_text_field( wp_unslash( $_POST['location_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in verify_ajax().
		if ( '' === $location_id ) {
			wp_send_json_error( array( 'message' => __( 'Select a location.', 'woosquare' ) ) );
		}

		$suffix = self::env_suffix();
		update_option( 'woo_square_location_id' . $suffix, $location_id );

		if ( class_exists( 'Square' ) && get_option( 'woo_square_access_token' . $suffix ) ) {
			$square = new Square(
				get_option( 'woo_square_access_token' . $suffix ),
				$location_id,
				WOOSQU_PLUS_APPID
			);
			$square->get_currency_code();
		}

		wp_send_json_success( self::build_state() );
	}

	/**
	 * @return void
	 */
	public static function ajax_refresh_locations() {
		self::verify_ajax();

		$suffix = self::env_suffix();
		$token  = get_option( 'woo_square_access_token' . $suffix );

		if ( ! $token || ! class_exists( 'Square' ) ) {
			wp_send_json_error( array( 'message' => __( 'Connect Square first.', 'woosquare' ) ) );
		}

		$square  = new Square( $token, get_option( 'woo_square_location_id' . $suffix ), WOOSQU_PLUS_APPID );
		$results = $square->get_all_locations();
		$rows    = array();

		if ( ! empty( $results['locations'] ) ) {
			foreach ( $results['locations'] as $location ) {
				if ( empty( $location['id'] ) || 'ACTIVE' !== ( $location['status'] ?? '' ) ) {
					continue;
				}
				$caps = '';
				if ( ! empty( $location['capabilities'] ) ) {
					$caps = ' | ' . implode( ',', $location['capabilities'] ) . ' ENABLED';
				}
				$rows[] = array( $location['id'] => ( $location['name'] ?? '' ) . str_replace( '_', ' ', $caps ) );
			}
			update_option( 'woo_square_locations' . $suffix, $rows );
		}

		wp_send_json_success( self::build_state() );
	}

	/**
	 * @return void
	 */
	public static function ajax_disconnect() {
		self::verify_ajax();

		$suffix = self::env_suffix();
		$token  = get_option( 'woo_square_access_token' . $suffix );

		if ( $token && defined( 'WOOSQU_PLUS_CONNECTURL' ) ) {
			$headers      = array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json;',
			);
			$redirect_url = wp_nonce_url(
				add_query_arg(
					array(
						'page'   => WooSquare_Dashboard::DASHBOARD_SLUG,
						'wizard' => '1',
						'step'   => 'connect',
					),
					admin_url( 'admin.php' )
				),
				'connect_woosquare',
				'wc_woosquare_token_nonce'
			);

			wp_remote_post(
				WOOSQU_PLUS_CONNECTURL,
				array(
					'body'      => array(
						'header'   => $headers,
						'action'   => 'revoke_token',
						'site_url' => rawurlencode( $redirect_url ),
					),
					'timeout'   => 45,
					'sslverify' => false,
				)
			);
		}

		delete_option( 'woo_square_access_token' . $suffix );
		delete_option( 'woo_square_location_id' . $suffix );
		delete_option( 'woo_square_location_id_free' . $suffix );
		delete_option( 'woo_square_access_token_cauth' . $suffix );
		delete_option( 'woo_square_locations' . $suffix );
		delete_option( 'woo_square_locations_free' . $suffix );
		delete_option( 'woo_square_business_name' . $suffix );
		delete_option( 'woo_square_business_name_free' . $suffix );

		wp_send_json_success( self::build_state() );
	}

	/**
	 * @return void
	 */
	public static function ajax_save_payments() {
		self::verify_ajax();

		$payload = isset( $_POST['payments'] ) ? wp_unslash( $_POST['payments'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified in verify_ajax().
		if ( ! is_array( $payload ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid payment data.', 'woosquare' ) ) );
		}

		$suffix = self::env_suffix();
		$yesno  = static function ( $key ) use ( $payload ) {
			return ! empty( $payload[ $key ] ) ? 'yes' : 'no';
		};

		$main = get_option( 'woocommerce_square_plus' . $suffix . '_settings', array() );
		if ( ! is_array( $main ) ) {
			$main = array();
		}
		$main['enabled']                  = $yesno( 'square' );
		$main['express_checkout_enabled'] = $yesno( 'express_checkout' );
		$main['gift_card_enabled']        = $yesno( 'gift_card' );
		$main                             = self::ensure_main_gateway_checkout_labels( $main );
		update_option( 'woocommerce_square_plus' . $suffix . '_settings', $main );

		$map = array(
			'google_pay'   => 'woocommerce_square_google_pay',
			'apple_pay'    => 'woocommerce_square_apple_pay',
			'ach_payment'  => 'woocommerce_square_ach_payment',
			'after_pay'    => 'woocommerce_square_after_pay',
			'cash_app_pay' => 'woocommerce_square_cash_app_pay',
		);

		foreach ( $map as $key => $option_base ) {
			$settings = get_option( $option_base . $suffix . '_settings', array() );
			if ( ! is_array( $settings ) ) {
				$settings = array();
			}
			$settings['enabled'] = $yesno( $key );
			update_option( $option_base . $suffix . '_settings', $settings );
		}

		wp_send_json_success( self::build_state() );
	}

	/**
	 * @return void
	 */
	public static function ajax_complete() {
		self::verify_ajax();
		update_option( self::COMPLETED_OPTION, true, false );
		wp_send_json_success(
			array(
				'redirect' => admin_url( 'admin.php?page=' . WooSquare_Dashboard::DASHBOARD_SLUG ),
			)
		);
	}

	/**
	 * @return void
	 */
	public static function ajax_render_step() {
		self::verify_ajax();

		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : 'connect'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in verify_ajax().
		if ( ! in_array( $step, self::get_step_keys(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid step.', 'woosquare' ) ) );
		}

		ob_start();
		self::render_step_view( $step, self::build_state() );
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/**
	 * @param string               $step Step key.
	 * @param array<string, mixed> $wizard_data State.
	 * @return void
	 */
	public static function render_step_view( $step, $wizard_data ) {
		$file = __DIR__ . '/views/step-' . $step . '.php';
		if ( file_exists( $file ) && is_array( $wizard_data ) ) {
			include $file;
		}
	}

	/**
	 * @return void
	 */
	public static function ajax_sync_status() {
		self::verify_ajax();
		wp_send_json_success(
			array(
				'syncRunning' => self::is_sync_running(),
			)
		);
	}

	/**
	 * @return array<int, string>
	 */
	public static function get_allowed_partials() {
		return array(
			'disconnect-confirm',
			'view-all-settings-products',
			'view-all-settings-payments',
			'access-all-modules',
			'exit-confirm',
			'exit-wizard-confirm',
		);
	}

	/**
	 * @return void
	 */
	public static function ajax_render_partial() {
		self::verify_ajax();

		$partial = isset( $_POST['partial'] ) ? sanitize_key( wp_unslash( $_POST['partial'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in verify_ajax().
		if ( ! in_array( $partial, self::get_allowed_partials(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid partial.', 'woosquare' ) ) );
		}

		$file = __DIR__ . '/views/partials/' . $partial . '.php';
		if ( ! file_exists( $file ) ) {
			wp_send_json_error( array( 'message' => __( 'Partial not found.', 'woosquare' ) ) );
		}

		$wizard_data = self::build_state();
		ob_start();
		include $file;
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/**
	 * @return void
	 */
	public static function render_modal() {
		include __DIR__ . '/views/modal-shell.php';
	}
}
