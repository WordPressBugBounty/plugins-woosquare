<?php
/**
 * WC Shop Sync Dashboard module.
 *
 * @package Woosquare_Plus
 * @subpackage Dashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard page controller and helpers.
 */
class WooSquare_Dashboard {

	/**
	 * Option key for last connection check timestamp.
	 */
	const LAST_CHECK_OPTION = 'woosquare_dashboard_last_connection_check';

	/**
	 * Dashboard admin page slug.
	 */
	const DASHBOARD_SLUG = 'wc-shop-sync-dashboard';

	/**
	 * Setup wizard admin page slug (placeholder until wizard ships).
	 */
	const SETUP_WIZARD_SLUG = 'wc-shop-sync-setup-wizard';

	/**
	 * Nonce action for dashboard AJAX refresh.
	 */
	const DASHBOARD_NONCE_ACTION = 'woosquare_dashboard_nonce';

	/**
	 * Option key for per-day dashboard sync activity rollup (does not alter sync logs table).
	 */
	const SYNC_ACTIVITY_OPTION = 'woosquare_dashboard_sync_activity';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 100 );
		add_action( 'admin_menu', array( __CLASS__, 'register_hidden_wizard_page' ), 99 );
		add_action( 'wp_ajax_woosquare_dashboard_refresh_stats', array( __CLASS__, 'ajax_refresh_stats' ) );
	}

	/**
	 * AJAX: return fresh stat card data for dashboard live refresh.
	 *
	 * @return void
	 */
	public static function ajax_refresh_stats() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'woosquare' ) ), 403 );
		}
		check_ajax_referer( self::DASHBOARD_NONCE_ACTION, 'nonce' );

		$is_connected = self::is_square_connected();
		wp_send_json_success(
			array(
				'stat_cards' => self::get_stat_cards( $is_connected ),
			)
		);
	}

	/**
	 * Whether the current admin screen is dashboard or setup-wizard (loads dashboard + wizard assets).
	 *
	 * Uses the same hook matching and forged-query block as shared admin enqueues.
	 *
	 * @param string $hook_suffix Admin hook suffix.
	 * @return bool
	 */
	private static function is_dashboard_screen( $hook_suffix ) {
		$slugs = array(
			self::DASHBOARD_SLUG,
			self::SETUP_WIZARD_SLUG,
		);

		if ( class_exists( 'Woosquare_Plus_Admin' ) ) {
			return Woosquare_Plus_Admin::is_plugin_admin_screen_for_slugs( $hook_suffix, $slugs );
		}

		$allowed_hooks = array(
			'toplevel_page_' . self::DASHBOARD_SLUG,
			'square-settings_page_' . self::DASHBOARD_SLUG,
			'admin_page_' . self::SETUP_WIZARD_SLUG,
		);

		if ( in_array( $hook_suffix, $allowed_hooks, true ) ) {
			return true;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen instanceof WP_Screen && in_array( $screen->id, $allowed_hooks, true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Public wrapper for dashboard screen detection (used by setup wizard assets).
	 *
	 * @param string $hook_suffix Admin hook suffix.
	 * @return bool
	 */
	public static function is_dashboard_admin_hook( $hook_suffix ) {
		return self::is_dashboard_screen( $hook_suffix );
	}

	/**
	 * Hidden admin page for setup wizard entry (shell until wizard is built).
	 *
	 * @return void
	 */
	public static function register_hidden_wizard_page() {
		add_submenu_page(
			null,
			__( 'Setup Wizard', 'woosquare' ),
			__( 'Setup Wizard', 'woosquare' ),
			'manage_options',
			self::SETUP_WIZARD_SLUG,
			array( __CLASS__, 'render_setup_wizard_placeholder' )
		);
	}

	/**
	 * Whether Square is connected with a selected location.
	 *
	 * @return bool
	 */
	public static function is_square_connected() {
		$suffix = get_transient( 'is_sandbox' );

		return ! empty( get_option( 'woo_square_access_token_cauth' . $suffix ) )
			&& ! empty( get_option( 'woo_square_location_id' . $suffix ) );
	}

	/**
	 * Whether to show the Pro upgrade banner.
	 *
	 * @return bool
	 */
	public static function should_show_pro_banner() {
		if ( defined( 'WOOSQU_PLUS_LABEL' ) && 'WC Shop Sync Pro' === WOOSQU_PLUS_LABEL ) {
			return false;
		}

		if ( function_exists( 'woosquare_fs' ) ) {
			$fs = woosquare_fs();
			if ( is_object( $fs ) ) {
				if ( method_exists( $fs, 'can_use_premium_code' ) && $fs->can_use_premium_code() ) {
					return false;
				}
				if ( method_exists( $fs, 'is_free_plan' ) && ! $fs->is_free_plan() ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Pro upgrade URL.
	 *
	 * @return string
	 */
	public static function get_upgrade_url() {
		if ( function_exists( 'woosquare_fs' ) ) {
			$fs = woosquare_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'get_upgrade_url' ) ) {
				return $fs->get_upgrade_url();
			}
		}

		return 'https://wcshopsync.com/pricing/?utm_source=plugin&utm_medium=dashboard';
	}

	/**
	 * Assets base URL for dashboard images.
	 *
	 * @return string
	 */
	public static function images_url() {
		return trailingslashit( plugins_url( 'images', __FILE__ ) );
	}

	/**
	 * WC Settings page URL (Square connect flow lives there).
	 *
	 * @return string
	 */
	public static function get_wc_settings_url() {
		return admin_url( 'admin.php?page=square-settings' );
	}

	/**
	 * Setup wizard admin URL.
	 *
	 * @return string
	 */
	public static function get_setup_wizard_url() {
		return admin_url( 'admin.php?page=' . self::SETUP_WIZARD_SLUG );
	}

	/**
	 * Resolve selected Square location display name.
	 *
	 * @return string
	 */
	public static function get_location_name() {
		$suffix      = get_transient( 'is_sandbox' );
		$location_id = get_option( 'woo_square_location_id' . $suffix );
		$locations   = get_option( 'woo_square_locations' . $suffix );

		if ( empty( $location_id ) || empty( $locations ) || ! is_array( $locations ) ) {
			return '';
		}

		foreach ( $locations as $location_row ) {
			if ( ! is_array( $location_row ) ) {
				continue;
			}
			foreach ( $location_row as $id => $label ) {
				if ( (string) $id === (string) $location_id ) {
					$name = is_string( $label ) ? $label : '';
					$name = preg_replace( '/\s*\|\s*.*$/', '', $name );
					return trim( $name );
				}
			}
		}

		return '';
	}

	/**
	 * Square business name for current environment.
	 *
	 * @return string
	 */
	public static function get_business_name() {
		$suffix = get_transient( 'is_sandbox' );
		$name   = get_option( 'woo_square_business_name' . $suffix );

		if ( empty( $name ) ) {
			$name = get_option( 'woo_square_business_name' );
		}

		return is_string( $name ) ? $name : '';
	}

	/**
	 * Human-readable last connection check string.
	 *
	 * @return string
	 */
	public static function get_last_connection_check_label() {
		$timestamp = (int) get_option( self::LAST_CHECK_OPTION, 0 );

		if ( $timestamp <= 0 ) {
			return __( 'Just now', 'woosquare' );
		}

		return sprintf(
			/* translators: %s: human-readable time difference */
			__( '%s ago', 'woosquare' ),
			human_time_diff( $timestamp, time() )
		);
	}

	/**
	 * Touch last-connection-check timestamp when dashboard loads connected.
	 *
	 * @return void
	 */
	public static function touch_connection_check() {
		if ( self::is_square_connected() ) {
			update_option( self::LAST_CHECK_OPTION, time(), false );
		}
	}

	/**
	 * Current environment label.
	 *
	 * @return string
	 */
	public static function get_environment_label() {
		return ( 'sandbox' === get_transient( 'is_sandbox' ) )
			? __( 'Sandbox', 'woosquare' )
			: __( 'Production', 'woosquare' );
	}

	/**
	 * Support resource links.
	 *
	 * @return array<int, array{label:string,url:string}>
	 */
	public static function get_support_links() {
		return array(
			array(
				'label' => __( 'Documentation', 'woosquare' ),
				'url'   => 'https://apiexperts.io/documentation/woosquare-plus/?utm_source=WordPress&utm_medium=Dashboard&utm_campaign=Documentation',
			),
			array(
				'label' => __( 'Contact support', 'woosquare' ),
				'url'   => 'https://objectsws.atlassian.net/servicedesk/customer/portal/5/group/38/create/32',
			),
			array(
				'label' => __( 'Report a bug', 'woosquare' ),
				'url'   => 'https://objectsws.atlassian.net/servicedesk/customer/portal/5/group/38/create/32',
			),
			array(
				'label' => __( 'Troubleshooting', 'woosquare' ),
				'url'   => 'https://apiexperts.io/documentation/woosquare-plus/?utm_source=WordPress&utm_medium=Dashboard&utm_campaign=Troubleshooting#troubleshooting',
			),
		);
	}

	/**
	 * Connection health rows for the dashboard table.
	 *
	 * @param array<string, mixed> $context Dashboard context.
	 * @return array<int, array{label:string,value:string,pill:bool}>
	 */
	public static function get_health_rows( $context ) {
		$rows = array(
			array(
				'label' => __( 'Square Business', 'woosquare' ),
				'value' => ! empty( $context['business_name'] ) ? $context['business_name'] : '—',
				'pill'  => false,
			),
			array(
				'label' => __( 'Square Location', 'woosquare' ),
				'value' => ! empty( $context['location_name'] ) ? $context['location_name'] : '—',
				'pill'  => false,
			),
			array(
				'label' => __( 'Last Connection Check', 'woosquare' ),
				'value' => $context['last_check'],
				'pill'  => false,
			),
			array(
				'label' => __( 'Square Currency', 'woosquare' ),
				'value' => ! empty( $context['currency'] ) ? $context['currency'] : '—',
				'pill'  => true,
			),
			array(
				'label' => __( 'WooCommerce Currency', 'woosquare' ),
				'value' => ! empty( $context['woo_currency'] ) ? $context['woo_currency'] : '—',
				'pill'  => true,
			),
			array(
				'label' => __( 'Current Environment', 'woosquare' ),
				'value' => $context['environment'],
				'pill'  => false,
			),
		);

		return $rows;
	}

	/**
	 * Top summary stat cards.
	 *
	 * @param bool $is_connected Whether Square is connected.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_stat_cards( $is_connected ) {
		$images = self::images_url();
		$empty  = array(
			'value'    => '--',
			'subtext'  => __( 'no info.', 'woosquare' ),
			'gateways' => array(),
		);

		if ( ! $is_connected ) {
			return array(
				array(
					'icon'  => $images . 'sync-activity.png',
					'title' => __( 'Product sync activity today', 'woosquare' ),
				) + $empty,
				array(
					'icon'  => $images . 'last-sync-icon.png',
					'title' => __( 'Last sync', 'woosquare' ),
				) + $empty,
				array(
					'icon'  => $images . 'last-sync-issue.png',
					'title' => __( 'Sync issues in the last 24 hours', 'woosquare' ),
				) + $empty,
				array(
					'icon'  => $images . 'connected-gateway-icons.png',
					'title' => __( 'Connected payment gateways', 'woosquare' ),
				) + $empty,
			);
		}

		$sync_stats = self::get_sync_log_stats();
		$gateways   = self::get_enabled_payment_gateways();

		$created      = (int) $sync_stats['created'];
		$updated      = (int) $sync_stats['updated'];
		$total        = $created + $updated;
		$has_sync_log = ( '--' !== $sync_stats['last_sync_label'] );

		return array(
			array(
				'icon'     => $images . 'sync-activity.png',
				'title'    => __( 'Product sync activity today', 'woosquare' ),
				'value'    => $has_sync_log || $total > 0
					? sprintf(
						/* translators: %d: number of synced items */
						_n( '%d item', '%d items', $total, 'woosquare' ),
						$total
					)
					: '--',
				'subtext'  => $has_sync_log || $total > 0
					? sprintf(
						/* translators: 1: created count, 2: updated count */
						__( '%1$d created · %2$d updated', 'woosquare' ),
						$created,
						$updated
					)
					: __( 'no info.', 'woosquare' ),
				'gateways' => array(),
			),
			array(
				'icon'     => $images . 'last-sync-icon.png',
				'title'    => __( 'Last sync', 'woosquare' ),
				'value'    => $sync_stats['last_sync_label'],
				'subtext'  => $sync_stats['last_sync_direction'],
				'gateways' => array(),
			),
			array(
				'icon'     => $images . 'last-sync-issue.png',
				'title'    => __( 'Sync issues in the last 24 hours', 'woosquare' ),
				'value'    => $has_sync_log ? (string) (int) $sync_stats['issues_24h'] : '--',
				'subtext'  => $has_sync_log ? __( 'Listed under issues', 'woosquare' ) : __( 'no info.', 'woosquare' ),
				'gateways' => array(),
			),
			array(
				'icon'     => $images . 'connected-gateway-icons.png',
				'title'    => __( 'Connected payment gateways', 'woosquare' ),
				'value'    => empty( $gateways ) ? '--' : '',
				'subtext'  => empty( $gateways ) ? __( 'no info.', 'woosquare' ) : __( 'Enabled Payment gateways', 'woosquare' ),
				'gateways' => $gateways,
			),
		);
	}

	/**
	 * Normalized environment key used in sync logs (matches square-sync-logs module).
	 *
	 * @return string
	 */
	private static function get_log_environment() {
		return ( 'sandbox' === get_transient( 'is_sandbox' ) ) ? 'sandbox' : '';
	}

	/**
	 * Storage bucket key for rollup option (production vs sandbox).
	 *
	 * @return string
	 */
	private static function get_activity_env_bucket() {
		return ( 'sandbox' === self::get_log_environment() ) ? 'sandbox' : 'production';
	}

	/**
	 * Site-local calendar date (Y-m-d) for "today" on the dashboard card.
	 *
	 * @return string
	 */
	private static function get_site_today_date_key() {
		return current_time( 'Y-m-d' );
	}

	/**
	 * UTC MySQL datetime for the start of the current site-local day (matches stored log_time).
	 *
	 * @return string
	 */
	private static function get_site_today_start_gmt() {
		$local_midnight = self::get_site_today_date_key() . ' 00:00:00';

		return get_gmt_from_date( $local_midnight, 'Y-m-d H:i:s' );
	}

	/**
	 * Count add/update operations from a manual sync session transient payload.
	 *
	 * @param mixed $data Session transient from product sync.
	 * @return array{created:int,updated:int}
	 */
	private static function count_session_sync_totals( $data ) {
		$created = 0;
		$updated = 0;

		if ( ! is_array( $data ) ) {
			return array(
				'created' => 0,
				'updated' => 0,
			);
		}

		foreach ( $data as $sync_pro ) {
			if ( ! is_array( $sync_pro ) ) {
				continue;
			}
			$sync_key = key( $sync_pro );
			if ( 'add' === $sync_key ) {
				++$created;
			} elseif ( 'update' === $sync_key ) {
				++$updated;
			}
		}

		return array(
			'created' => $created,
			'updated' => $updated,
		);
	}

	/**
	 * Merge completed manual sync totals into today's dashboard rollup.
	 *
	 * @param int $created Items added in the session.
	 * @param int $updated Items updated in the session.
	 * @return void
	 */
	private static function merge_daily_sync_rollup( $created, $updated ) {
		$created = max( 0, (int) $created );
		$updated = max( 0, (int) $updated );

		if ( 0 === $created && 0 === $updated ) {
			return;
		}

		$bucket = self::get_activity_env_bucket();
		$date   = self::get_site_today_date_key();
		$store  = get_option( self::SYNC_ACTIVITY_OPTION, array() );

		if ( ! is_array( $store ) ) {
			$store = array();
		}
		if ( ! isset( $store[ $bucket ] ) || ! is_array( $store[ $bucket ] ) ) {
			$store[ $bucket ] = array();
		}
		if ( ! isset( $store[ $bucket ][ $date ] ) || ! is_array( $store[ $bucket ][ $date ] ) ) {
			$store[ $bucket ][ $date ] = array(
				'created' => 0,
				'updated' => 0,
			);
		}

		$store[ $bucket ][ $date ]['created'] += $created;
		$store[ $bucket ][ $date ]['updated'] += $updated;

		// Keep a small rolling window per environment.
		foreach ( $store as $env_key => $days ) {
			if ( ! is_array( $days ) ) {
				unset( $store[ $env_key ] );
				continue;
			}
			ksort( $days );
			while ( count( $days ) > 14 ) {
				array_shift( $days );
			}
			$store[ $env_key ] = $days;
		}

		update_option( self::SYNC_ACTIVITY_OPTION, $store, false );
	}

	/**
	 * Today's rollup totals for the active environment, if recorded.
	 *
	 * @return array{created:int,updated:int}|null
	 */
	private static function get_today_sync_rollup() {
		$store  = get_option( self::SYNC_ACTIVITY_OPTION, array() );
		$bucket = self::get_activity_env_bucket();
		$date   = self::get_site_today_date_key();

		if ( ! is_array( $store ) || empty( $store[ $bucket ][ $date ] ) || ! is_array( $store[ $bucket ][ $date ] ) ) {
			return null;
		}

		return array(
			'created' => max( 0, (int) $store[ $bucket ][ $date ]['created'] ),
			'updated' => max( 0, (int) $store[ $bucket ][ $date ]['updated'] ),
		);
	}

	/**
	 * Record manual sync session stats for the dashboard card (called before sync log flush).
	 *
	 * Does not modify Square Sync Logs module rows or UI behavior.
	 *
	 * @param string $session_transient_name Transient name without prefix.
	 * @return void
	 */
	public static function record_manual_sync_activity_from_transient( $session_transient_name ) {
		if ( ! is_string( $session_transient_name ) || '' === $session_transient_name ) {
			return;
		}

		$data = get_transient( $session_transient_name );
		if ( empty( $data ) || ! is_array( $data ) ) {
			return;
		}

		$totals = self::count_session_sync_totals( $data );
		self::merge_daily_sync_rollup( $totals['created'], $totals['updated'] );
	}

	/**
	 * Option key suffix for the active Square environment.
	 *
	 * @return string
	 */
	private static function get_settings_suffix() {
		return self::get_log_environment();
	}

	/**
	 * Sum all numeric matches from sync log message fragments.
	 *
	 * @param string $message Log message.
	 * @param string $pattern Regex pattern with one numeric capture group.
	 * @return int
	 */
	private static function sum_message_counts( $message, $pattern ) {
		if ( ! is_string( $message ) || '' === $message ) {
			return 0;
		}

		if ( ! preg_match_all( $pattern, $message, $matches ) || empty( $matches[1] ) ) {
			return 0;
		}

		$total = 0;
		foreach ( $matches[1] as $count ) {
			$total += (int) $count;
		}

		return $total;
	}

	/**
	 * Read sync log stats for dashboard cards.
	 *
	 * @return array{created:int,updated:int,last_sync_label:string,last_sync_direction:string,issues_24h:int}
	 */
	private static function get_sync_log_stats() {
		$defaults = array(
			'created'             => 0,
			'updated'             => 0,
			'last_sync_label'     => '--',
			'last_sync_direction' => __( 'no info.', 'woosquare' ),
			'issues_24h'          => 0,
		);

		$table = self::get_sync_logs_table_name();
		if ( '' === $table ) {
			return $defaults;
		}

		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$environment = self::get_log_environment();
		$today_start = self::get_site_today_start_gmt();
		$since_24h   = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$rollup      = self::get_today_sync_rollup();
		$created     = 0;
		$updated     = 0;
		$used_rollup = false;

		if ( null !== $rollup ) {
			$created     = $rollup['created'];
			$updated     = $rollup['updated'];
			$used_rollup = true;
		}

		if ( ! $used_rollup ) {
			$messages = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT message FROM {$table} WHERE log_time >= %s AND enviroment = %s",
					$today_start,
					$environment
				)
			);

			if ( is_array( $messages ) ) {
				foreach ( $messages as $message ) {
					$created += self::sum_message_counts( $message, '/Added\s+(\d+)/i' );
					$updated += self::sum_message_counts( $message, '/Updated\s+(\d+)/i' );
				}
			}
		}

		$last_sync = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT log_time, sync_direction FROM {$table} WHERE enviroment = %s ORDER BY log_time DESC LIMIT 1",
				$environment
			)
		);

		$last_sync_label     = '--';
		$last_sync_direction = __( 'no info.', 'woosquare' );

		if ( is_object( $last_sync ) && ! empty( $last_sync->log_time ) ) {
			$timestamp = strtotime( $last_sync->log_time . ' UTC' );
			if ( $timestamp ) {
				$last_sync_label = ( wp_date( 'Y-m-d', $timestamp ) === self::get_site_today_date_key() )
					? sprintf(
						/* translators: %s: time */
						__( 'Today at %s', 'woosquare' ),
						wp_date( get_option( 'time_format' ), $timestamp )
					)
					: wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
			}

			if ( 'woo_to_square' === $last_sync->sync_direction ) {
				$last_sync_direction = __( 'Synchronize Woo To Square', 'woosquare' );
			} elseif ( 'square_to_woo' === $last_sync->sync_direction ) {
				$last_sync_direction = __( 'Synchronize Square To Woo', 'woosquare' );
			}
		}

		$issues_24h = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE log_time >= %s AND enviroment = %s AND (status LIKE %s OR status LIKE %s)",
				$since_24h,
				$environment,
				'%Failed%',
				'%Partially%'
			)
		);

		// phpcs:enable

		return array(
			'created'             => $created,
			'updated'             => $updated,
			'last_sync_label'     => $last_sync_label,
			'last_sync_direction' => $last_sync_direction,
			'issues_24h'          => $issues_24h,
		);
	}

	/**
	 * Sync logs table name if available.
	 *
	 * @return string
	 */
	private static function get_sync_logs_table_name() {
		if ( ! defined( 'WOO_SQUARE_ITEM_SYNC_LOGS_TABLE' ) ) {
			return '';
		}

		global $wpdb;

		$table   = $wpdb->prefix . WOO_SQUARE_ITEM_SYNC_LOGS_TABLE;
		$get_var = 'get_var';

		if ( $wpdb->$get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return '';
		}

		return $table;
	}

	/**
	 * Append a gateway icon when its WooCommerce settings are enabled.
	 *
	 * Icons live in admin/modules/dashboard/images/.
	 *
	 * @param array<int, array{label:string,icon:string}> $gateways Gateway list.
	 * @param string                                      $option_key Settings option name.
	 * @param string                                      $label      Gateway label.
	 * @param string                                      $icon_file  Image filename in dashboard/images.
	 * @return void
	 */
	private static function add_enabled_gateway( &$gateways, $option_key, $label, $icon_file ) {
		$settings = get_option( $option_key, array() );

		if ( ! is_array( $settings ) || empty( $settings['enabled'] ) || 'yes' !== $settings['enabled'] ) {
			return;
		}

		$gateways[] = array(
			'label' => $label,
			'icon'  => plugins_url( 'images/' . ltrim( $icon_file, '/' ), __FILE__ ),
		);
	}

	/**
	 * Enabled payment gateways for the dashboard card.
	 *
	 * @return array<int, array{label:string,icon:string}>
	 */
	private static function get_enabled_payment_gateways() {
		$suffix   = self::get_settings_suffix();
		$gateways = array();

		self::add_enabled_gateway( $gateways, 'woocommerce_square_plus' . $suffix . '_settings', 'Square', 'Debit-Card.png' );
		self::add_enabled_gateway( $gateways, 'woocommerce_square_google_pay' . $suffix . '_settings', 'Google Pay', 'google-pay.png' );
		self::add_enabled_gateway( $gateways, 'woocommerce_square_apple_pay' . $suffix . '_settings', 'Apple Pay', 'apply-pay.png' );
		self::add_enabled_gateway( $gateways, 'woocommerce_square_ach_payment' . $suffix . '_settings', 'ACH Payment', 'ach-pay.png' );
		self::add_enabled_gateway( $gateways, 'woocommerce_square_after_pay' . $suffix . '_settings', 'After Pay', 'after-pay.png' );
		self::add_enabled_gateway( $gateways, 'woocommerce_square_cash_app_pay' . $suffix . '_settings', 'Cash App Pay', 'cashapp.png' );

		$main = get_option( 'woocommerce_square_plus' . $suffix . '_settings', array() );
		if ( is_array( $main ) && ! empty( $main['enabled'] ) && 'yes' === $main['enabled'] ) {
			if ( ! empty( $main['express_checkout_enabled'] ) && 'yes' === $main['express_checkout_enabled'] ) {
				$gateways[] = array(
					'label' => 'Express Checkout',
					'icon'  => plugins_url( 'images/express-checkout.png', __FILE__ ),
				);
			}
			if ( ! empty( $main['gift_card_enabled'] ) && 'yes' === $main['gift_card_enabled'] ) {
				$gateways[] = array(
					'label' => 'Square Gift Card',
					'icon'  => plugins_url( 'images/gift-card-pay.png', __FILE__ ),
				);
			}
		}

		return $gateways;
	}

	/**
	 * Pro feature cards for free users.
	 *
	 * @return array<int, array{icon:string,title:string,description:string}>
	 */
	public static function get_pro_features() {
		$base = self::images_url();

		return array(
			array(
				'icon'        => $base . 'real-time-sync.png',
				'title'       => __( 'Real-Time Product Sync', 'woosquare' ),
				'description' => __( 'Push product changes to Square the moment they are saved in WooCommerce.', 'woosquare' ),
			),
			array(
				'icon'        => $base . 'order-sync-feature.png',
				'title'       => __( 'Order Sync', 'woosquare' ),
				'description' => __( 'Record Square transactions as WooCommerce orders automatically.', 'woosquare' ),
			),
			array(
				'icon'        => $base . 'customer-sync-feature.png',
				'title'       => __( 'Customer Sync', 'woosquare' ),
				'description' => __( 'Keep WooCommerce customers and Square profiles matched by email.', 'woosquare' ),
			),
			array(
				'icon'        => $base . 'save-cards-checkout.png',
				'title'       => __( 'Save Cards at Checkout', 'woosquare' ),
				'description' => __( 'Store cards on file with Square for faster repeat purchases.', 'woosquare' ),
			),
			array(
				'icon'        => $base . 'sq-modifier.png',
				'title'       => __( 'Square Modifiers', 'woosquare' ),
				'description' => __( 'Map Square modifier lists onto WooCommerce product add-ons.', 'woosquare' ),
			),
			array(
				'icon'        => $base . 'sq-loyalty.png',
				'title'       => __( 'Square Loyalty', 'woosquare' ),
				'description' => __( 'Let customers earn and redeem Square Loyalty points at checkout.', 'woosquare' ),
			),
			array(
				'icon'        => $base . 'real-time-stock.png',
				'title'       => __( 'Real-Time Stock Updates', 'woosquare' ),
				'description' => __( 'Mirror inventory counts between Square locations and WooCommerce.', 'woosquare' ),
			),
			array(
				'icon'        => $base . 'express-checkout-dashboard.png',
				'title'       => __( 'Express Checkout', 'woosquare' ),
				'description' => __( 'Show Google Pay & Apple Pay express buttons on product and cart pages.', 'woosquare' ),
			),
		);
	}

	/**
	 * Dashboard CSS version (filemtime for cache busting after deploy).
	 *
	 * @return string
	 */
	private static function get_css_version() {
		$css_path = __DIR__ . '/css/dashboard.css';

		if ( file_exists( $css_path ) ) {
			return (string) filemtime( $css_path );
		}

		return defined( 'WOOSQUARE_VERSION' ) ? WOOSQUARE_VERSION : '1.0.0';
	}

	/**
	 * Enqueue dashboard assets on dashboard screen only.
	 *
	 * @param string $hook_suffix Admin hook suffix.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! self::is_dashboard_screen( $hook_suffix ) ) {
			return;
		}

		if ( class_exists( 'Woosquare_Plus_Admin' ) ) {
			Woosquare_Plus_Admin::enqueue_sora_font_assets( $hook_suffix );
		}

		wp_enqueue_style(
			'woosquare-dashboard',
			plugin_dir_url( __FILE__ ) . 'css/dashboard.css',
			array( 'woosquare-sora-font' ),
			self::get_css_version()
		);

		$js_path = __DIR__ . '/js/dashboard.js';
		wp_enqueue_script(
			'woosquare-dashboard',
			plugin_dir_url( __FILE__ ) . 'js/dashboard.js',
			array( 'jquery' ),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : self::get_css_version(),
			true
		);
	}

	/**
	 * Guarantee dashboard CSS is printed on the page callback.
	 *
	 * @return void
	 */
	private static function ensure_styles_loaded() {
		$handle = 'woosquare-dashboard';

		if ( ! wp_style_is( $handle, 'registered' ) ) {
			if ( class_exists( 'Woosquare_Plus_Admin' ) ) {
				Woosquare_Plus_Admin::enqueue_sora_font_assets();
			}

			wp_register_style(
				$handle,
				plugin_dir_url( __FILE__ ) . 'css/dashboard.css',
				array( 'woosquare-sora-font' ),
				self::get_css_version()
			);
		}

		if ( ! wp_style_is( $handle, 'enqueued' ) ) {
			wp_enqueue_style( $handle );
		}

		wp_print_styles( $handle );
	}

	/**
	 * Render main dashboard page.
	 *
	 * @return void
	 */
	public static function render_page() {
		self::ensure_styles_loaded();

		$is_connected     = self::is_square_connected();
		$last_check_label = self::get_last_connection_check_label();
		$suffix           = get_transient( 'is_sandbox' );

		if ( $is_connected ) {
			$square = new Square(
				get_option( 'woo_square_access_token' . $suffix ),
				get_option( 'woo_square_location_id' . $suffix ),
				WOOSQU_PLUS_APPID
			);

			if ( ! get_option( 'woo_square_account_currency_code' ) ) {
				$square->get_currency_code();
			}
		}

		$dashboard_data = array(
			'is_connected'     => $is_connected,
			'show_pro_banner'  => self::should_show_pro_banner(),
			'wc_settings_url'  => self::get_wc_settings_url(),
			'setup_wizard_url' => self::get_setup_wizard_url(),
			'upgrade_url'      => self::get_upgrade_url(),
			'business_name'    => self::get_business_name(),
			'location_name'    => self::get_location_name(),
			'last_check'       => $last_check_label,
			'currency'         => get_option( 'woo_square_account_currency_code' ),
			'woo_currency'     => get_option( 'woocommerce_currency' ),
			'environment'    => self::get_environment_label(),
			'support_links'    => self::get_support_links(),
			'pro_features'     => self::get_pro_features(),
			'stat_cards'       => self::get_stat_cards( $is_connected ),
			'health_rows'      => self::get_health_rows(
				array(
					'business_name' => self::get_business_name(),
					'location_name' => self::get_location_name(),
					'last_check'    => $last_check_label,
					'currency'      => get_option( 'woo_square_account_currency_code' ),
					'woo_currency'  => get_option( 'woocommerce_currency' ),
					'environment'   => self::get_environment_label(),
				)
			),
			'images_url'       => self::images_url(),
			'square_logo'      => self::images_url() . 'square-health-connection-icon.png',
		);

		self::touch_connection_check();

		include __DIR__ . '/views/dashboard-page.php';

		WooSquare_Setup_Wizard::render_modal();
	}

	/**
	 * Setup wizard placeholder (wizard UI ships in a later task).
	 *
	 * @return void
	 */
	public static function render_setup_wizard_placeholder() {
		self::ensure_styles_loaded();

		$is_connected    = self::is_square_connected();
		$wc_settings_url = self::get_wc_settings_url();
		$dashboard_url   = admin_url( 'admin.php?page=' . self::DASHBOARD_SLUG );

		include __DIR__ . '/views/setup-wizard-placeholder.php';
	}
}
