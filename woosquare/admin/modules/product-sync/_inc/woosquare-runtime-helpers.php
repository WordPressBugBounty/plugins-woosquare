<?php
/**
 * Runtime helpers for WC Shop Sync (sessions, order payment ids).
 *
 * @package Woosquare_Plus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'woosquare_maybe_start_session' ) ) {
	/**
	 * Start a PHP session only when safe and none is active (avoids duplicate session_start notices).
	 *
	 * @return bool True when a session is active after the call.
	 */
	function woosquare_maybe_start_session() {
		if ( headers_sent() ) {
			return PHP_SESSION_ACTIVE === session_status();
		}
		if ( PHP_SESSION_NONE === session_status() ) {
			session_start();
		}
		return PHP_SESSION_ACTIVE === session_status();
	}
}

if ( ! function_exists( 'woosquare_unset_gift_session_amount' ) ) {
	/**
	 * Clear legacy gift-card PHP session amount without starting a new session.
	 */
	function woosquare_unset_gift_session_amount() {
		if ( PHP_SESSION_ACTIVE === session_status() && isset( $_SESSION['sq_square_gift_amount'] ) ) {
			unset( $_SESSION['sq_square_gift_amount'] );
		}
	}
}

if ( ! function_exists( 'woosquare_resolve_square_modifier_set_name' ) ) {
	/**
	 * Resolve a Square modifier list display name from item modifier_list_info (with or without mod_sets).
	 *
	 * @param object|array $mod   Square modifier list info entry.
	 * @param wpdb|null    $wpdb  Optional database handle for lookup by modifier_list_id.
	 * @return string Modifier set name or empty string.
	 */
	function woosquare_resolve_square_modifier_set_name( $mod, $wpdb = null ) {
		if ( empty( $mod ) ) {
			return '';
		}
		if ( is_array( $mod ) ) {
			$mod = json_decode( wp_json_encode( $mod ) );
		}
		if ( ! is_object( $mod ) ) {
			return '';
		}
		if ( ! empty( $mod->mod_sets ) && ! empty( $mod->mod_sets->name ) ) {
			return (string) $mod->mod_sets->name;
		}
		if ( ! empty( $mod->name ) ) {
			return (string) $mod->name;
		}
		if ( ! empty( $mod->modifier_list_id ) && $wpdb instanceof wpdb ) {
			$list_id = trim( (string) $mod->modifier_list_id );
			if ( '' !== $list_id ) {
				$name = $wpdb->get_var(
					$wpdb->prepare(
						'SELECT modifier_set_name FROM ' . $wpdb->prefix . 'woosquare_modifier WHERE modifier_set_unique_id = %s LIMIT 1',
						$list_id
					)
				);
				if ( is_string( $name ) && '' !== $name ) {
					return $name;
				}
			}
		}
		return '';
	}
}

if ( ! function_exists( 'woosquare_square_modifier_list_version' ) ) {
	/**
	 * Read modifier list version from Square modifier_list_info entry.
	 *
	 * @param object|array $mod Square modifier list info entry.
	 * @return int Version or 0.
	 */
	function woosquare_square_modifier_list_version( $mod ) {
		if ( empty( $mod ) ) {
			return 0;
		}
		if ( is_array( $mod ) ) {
			$mod = json_decode( wp_json_encode( $mod ) );
		}
		if ( is_object( $mod ) && isset( $mod->version ) ) {
			return (int) $mod->version;
		}
		return 0;
	}
}

if ( ! function_exists( 'woosquare_set_order_square_payment_id' ) ) {
	/**
	 * Persist Square payment id on an order (plugin meta + WC transaction id getter).
	 *
	 * @param WC_Order $order          Order object.
	 * @param string   $transaction_id Square payment id.
	 */
	function woosquare_set_order_square_payment_id( $order, $transaction_id ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return;
		}
		$transaction_id = (string) $transaction_id;
		if ( '' === $transaction_id ) {
			return;
		}
		$order->add_meta_data( 'woosquare_transaction_id', $transaction_id, true );
		$order->set_transaction_id( $transaction_id );
	}
}

if ( ! function_exists( 'woosquare_get_order_square_payment_id' ) ) {
	/**
	 * Resolve Square payment id from order without reading internal _transaction_id meta directly.
	 *
	 * @param WC_Order $order               Order object.
	 * @param bool     $allow_wcsr_fallback Include _wcsr_square_transaction_id fallback.
	 * @return string Payment id or empty string.
	 */
	function woosquare_get_order_square_payment_id( $order, $allow_wcsr_fallback = true ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return '';
		}
		$candidates = array(
			(string) $order->get_meta( 'woosquare_transaction_id', true ),
			(string) $order->get_meta( 'square_payment_id', true ),
			(string) $order->get_transaction_id(),
		);
		foreach ( $candidates as $candidate ) {
			if ( '' !== $candidate ) {
				return $candidate;
			}
		}
		if ( $allow_wcsr_fallback ) {
			return (string) $order->get_meta( '_wcsr_square_transaction_id', true );
		}
		return '';
	}
}

if ( ! defined( 'WOOSQUARE_GIFT_CARD_SESSION_KEY' ) ) {
	define( 'WOOSQUARE_GIFT_CARD_SESSION_KEY', 'woosquare_sq_gift_card_checkout' );
}

if ( ! function_exists( 'woosquare_gift_card_legacy_transients_clear' ) ) {
	/**
	 * Remove legacy site-wide gift card transients (not used as authority after WP-1174).
	 */
	function woosquare_gift_card_legacy_transients_clear() {
		delete_transient( 'sq_gift_card_data' );
		delete_transient( 'woosquare_giftcard_fees' );
		delete_transient( 'squ_add_gift_box' );
		delete_transient( 'squ_giftfee_session' );
		delete_transient( 'squ_giftfee' );
		delete_transient( 'sq_payment_id_box' );
		delete_transient( 'add_gift_box' );
	}
}

if ( ! function_exists( 'woosquare_gift_card_session_get' ) ) {
	/**
	 * Gift card checkout state bound to the current WC session.
	 *
	 * @return array<string, mixed>
	 */
	function woosquare_gift_card_session_get() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return array();
		}
		$data = WC()->session->get( WOOSQUARE_GIFT_CARD_SESSION_KEY, array() );
		return is_array( $data ) ? $data : array();
	}
}

if ( ! function_exists( 'woosquare_gift_card_session_set' ) ) {
	/**
	 * Persist gift card checkout state for the current WC session.
	 *
	 * @param array<string, mixed> $data Session payload.
	 */
	function woosquare_gift_card_session_set( $data ) {
		if ( ! function_exists( 'WC' ) || ! WC()->session || ! is_array( $data ) ) {
			return;
		}
		WC()->session->set( WOOSQUARE_GIFT_CARD_SESSION_KEY, $data );
	}
}

if ( ! function_exists( 'woosquare_gift_card_session_clear' ) ) {
	/**
	 * Clear gift card checkout state for the current WC session.
	 */
	function woosquare_gift_card_session_clear() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->__unset( WOOSQUARE_GIFT_CARD_SESSION_KEY );
		}
		woosquare_gift_card_legacy_transients_clear();
	}
}

if ( ! function_exists( 'woosquare_gift_card_set_apply_enabled' ) ) {
	/**
	 * Toggle whether the authorized gift card amount should apply to this cart.
	 *
	 * @param bool $enabled Apply discount when true.
	 */
	function woosquare_gift_card_set_apply_enabled( $enabled ) {
		$data = woosquare_gift_card_session_get();
		if ( empty( $data['payment_id'] ) ) {
			return;
		}
		$data['apply_enabled'] = (bool) $enabled;
		woosquare_gift_card_session_set( $data );
	}
}

if ( ! function_exists( 'woosquare_gift_card_is_apply_enabled' ) ) {
	/**
	 * Whether gift card discount is active for the current cart session.
	 *
	 * @return bool
	 */
	function woosquare_gift_card_is_apply_enabled() {
		$data = woosquare_gift_card_session_get();
		return ! empty( $data['payment_id'] ) && ! empty( $data['apply_enabled'] );
	}
}

if ( ! function_exists( 'woosquare_gift_card_discount_cents' ) ) {
	/**
	 * Authorized gift card amount in the smallest currency unit.
	 *
	 * This is the Square authorization stored on the session. Cart total is not
	 * read here because this runs inside woocommerce_cart_calculate_fees.
	 *
	 * @return int Amount in smallest currency unit.
	 */
	function woosquare_gift_card_discount_cents() {
		if ( ! woosquare_gift_card_is_apply_enabled() ) {
			return 0;
		}
		$data = woosquare_gift_card_session_get();
		return isset( $data['amount_cents'] ) ? max( 0, (int) $data['amount_cents'] ) : 0;
	}
}

if ( ! function_exists( 'woosquare_gift_card_sync_apply_from_checkout_fields' ) ) {
	/**
	 * Update apply flag from checkout POST (ignore client-supplied amounts).
	 *
	 * @param array<string, mixed> $fields Parsed checkout fields.
	 */
	function woosquare_gift_card_sync_apply_from_checkout_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return;
		}
		if ( isset( $fields['add_gift_box'] ) && '' !== (string) $fields['add_gift_box'] ) {
			woosquare_gift_card_set_apply_enabled( true );
		} elseif ( array_key_exists( 'add_gift_box', $fields ) ) {
			woosquare_gift_card_set_apply_enabled( false );
		}
	}
}
if ( ! function_exists( 'woosquare_stocksync_signature_key_option_name' ) ) {
	/**
	 * Option name for the Square stock webhook signature key (per sandbox mode).
	 *
	 * @return string
	 */
	function woosquare_stocksync_signature_key_option_name() {
		return 'woo_square_stocksync_webhook_signature_key' . get_transient( 'is_sandbox' );
	}
}

if ( ! function_exists( 'woosquare_stocksync_get_notification_url' ) ) {
	/**
	 * Canonical notification URL shown in product sync settings.
	 *
	 * @return string
	 */
	function woosquare_stocksync_get_notification_url() {
		return site_url( '/wc-api/square_stock_sync/' );
	}
}

if ( ! function_exists( 'woosquare_get_square_webhook_signature_header' ) ) {
	/**
	 * Read Square webhook HMAC header from the current request.
	 *
	 * @return string
	 */
	function woosquare_get_square_webhook_signature_header() {
		if ( isset( $_SERVER['HTTP_X_SQUARE_HMACSHA256_SIGNATURE'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SQUARE_HMACSHA256_SIGNATURE'] ) );
		}
		if ( function_exists( 'getallheaders' ) ) {
			$headers = getallheaders();
			if ( is_array( $headers ) ) {
				foreach ( $headers as $name => $value ) {
					if ( strtolower( (string) $name ) === 'x-square-hmacsha256-signature' ) {
						return sanitize_text_field( wp_unslash( (string) $value ) );
					}
				}
			}
		}
		return '';
	}
}

if ( ! function_exists( 'woosquare_verify_square_webhook_signature' ) ) {
	/**
	 * Verify Square webhook notification (notification URL + raw body).
	 *
	 * @param string $raw_body          Raw request body.
	 * @param string $signature_header  x-square-hmacsha256-signature value.
	 * @param string $signature_key     Subscription signature key.
	 * @return bool
	 */
	function woosquare_verify_square_webhook_signature( $raw_body, $signature_header, $signature_key ) {
		if ( '' === $signature_header || '' === $signature_key || '' === $raw_body ) {
			return false;
		}
		$candidate_urls = array_unique(
			array(
				woosquare_stocksync_get_notification_url(),
				untrailingslashit( woosquare_stocksync_get_notification_url() ),
				site_url( '/wc-api/square_stock_sync' ),
			)
		);
		foreach ( $candidate_urls as $notification_url ) {
			$payload = $notification_url . $raw_body;
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Square webhook HMAC encoding.
			$computed = base64_encode( hash_hmac( 'sha256', $payload, $signature_key, true ) );
			if ( hash_equals( $computed, $signature_header ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'woosquare_stocksync_get_signature_key' ) ) {
	/**
	 * Stored signature key for stock webhook verification.
	 *
	 * @return string
	 */
	function woosquare_stocksync_get_signature_key() {
		return (string) get_option( woosquare_stocksync_signature_key_option_name(), '' );
	}
}

if ( ! function_exists( 'woosquare_stocksync_retrieve_subscription_signature_key' ) ) {
	/**
	 * Fetch signature key for one subscription (list API often omits signature_key).
	 *
	 * @param string $subscription_id Square webhook subscription id.
	 * @param string $token           OAuth access token.
	 * @return string Signature key or empty string.
	 */
	function woosquare_stocksync_retrieve_subscription_signature_key( $subscription_id, $token ) {
		$subscription_id = sanitize_text_field( (string) $subscription_id );
		if ( '' === $subscription_id || '' === $token ) {
			return '';
		}
		$url      = 'https://connect.squareup' . get_transient( 'is_sandbox' ) . '.com/v2/webhooks/subscriptions/' . rawurlencode( $subscription_id );
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization'  => 'Bearer ' . $token,
					'Square-Version' => '2022-11-16',
					'Content-Type'   => 'application/json',
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}
		$decoded = json_decode( wp_remote_retrieve_body( $response ) );
		if ( empty( $decoded->subscription->signature_key ) ) {
			return '';
		}
		return sanitize_text_field( (string) $decoded->subscription->signature_key );
	}
}

if ( ! function_exists( 'woosquare_stocksync_ensure_signature_key' ) ) {
	/**
	 * Persist signature key from Square when missing (silent, no UI).
	 *
	 * @return string Signature key or empty string.
	 */
	function woosquare_stocksync_ensure_signature_key() {
		$option = woosquare_stocksync_signature_key_option_name();
		$key    = (string) get_option( $option, '' );
		if ( '' !== $key ) {
			return $key;
		}
		$token = get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) );
		if ( empty( $token ) ) {
			return '';
		}
		$url      = 'https://connect.squareup' . get_transient( 'is_sandbox' ) . '.com/v2/webhooks/subscriptions';
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization'  => 'Bearer ' . $token,
					'Square-Version' => '2022-11-16',
					'Content-Type'   => 'application/json',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return '';
		}
		$decoded = json_decode( wp_remote_retrieve_body( $response ) );
		if ( empty( $decoded->subscriptions ) || ! is_array( $decoded->subscriptions ) ) {
			return '';
		}
		$target_slash    = untrailingslashit( woosquare_stocksync_get_notification_url() );
		$target_trailing = woosquare_stocksync_get_notification_url();
		$fallback_key    = '';
		foreach ( $decoded->subscriptions as $subscription ) {
			if ( empty( $subscription->notification_url ) ) {
				continue;
			}
			$sub_url = (string) $subscription->notification_url;
			if ( false === strpos( $sub_url, 'square_stock_sync' ) ) {
				continue;
			}
			$key = '';
			if ( ! empty( $subscription->signature_key ) ) {
				$key = sanitize_text_field( (string) $subscription->signature_key );
			} elseif ( ! empty( $subscription->id ) ) {
				$key = woosquare_stocksync_retrieve_subscription_signature_key( (string) $subscription->id, $token );
			}
			if ( '' === $key ) {
				continue;
			}
			if ( $sub_url === $target_trailing || untrailingslashit( $sub_url ) === $target_slash ) {
				update_option( $option, $key );
				return $key;
			}
			if ( '' === $fallback_key ) {
				$fallback_key = $key;
			}
		}
		if ( '' !== $fallback_key ) {
			update_option( $option, $fallback_key );
			return $fallback_key;
		}
		return '';
	}
}

if ( ! function_exists( 'woosquare_stocksync_fetch_inventory_quantities' ) ) {
	/**
	 * Load on-hand quantities from Square Inventory API (aligned with product sync).
	 *
	 * @param array  $catalog_object_ids Square catalog object IDs.
	 * @param Square $square             Square client instance.
	 * @return array<string, int> Map of catalog_object_id => quantity.
	 */
	function woosquare_stocksync_fetch_inventory_quantities( $catalog_object_ids, $square ) {
		$catalog_object_ids = array_values( array_unique( array_filter( array_map( 'strval', $catalog_object_ids ) ) ) );
		if ( empty( $catalog_object_ids ) ) {
			return array();
		}
		$location_id = get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) );
		if ( empty( $location_id ) ) {
			return array();
		}
		$url        = 'https://connect.squareup' . get_transient( 'is_sandbox' ) . '.com/v2/inventory/counts/batch-retrieve';
		$headers    = array(
			'Authorization'  => 'Bearer ' . get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ),
			'Content-Type'   => 'application/json',
			'Square-Version' => '2020-12-16',
			'requesting'     => 'inventory',
		);
		$after_date = gmdate( 'Y-m-d', strtotime( '-06 month' ) ) . 'T00:00:00Z';
		$args       = array(
			'catalog_object_ids' => $catalog_object_ids,
			'states'             => array( 'IN_STOCK' ),
			'updated_after'      => $after_date,
			'location_ids'       => array( $location_id ),
		);
		$response   = $square->wp_remote_woosquare_v2( $url, $args, 'POST', $headers, array() );
		if ( empty( $response['response'] ) || 200 !== (int) $response['response']['code'] ) {
			return array();
		}
		$body = json_decode( $response['body'], false );
		$map  = woosquare_stocksync_inventory_counts_to_map( $body );
		if ( ! empty( $map ) ) {
			return $map;
		}
		unset( $args['states'], $args['updated_after'] );
		$response = $square->wp_remote_woosquare_v2( $url, $args, 'POST', $headers, array() );
		if ( empty( $response['response'] ) || 200 !== (int) $response['response']['code'] ) {
			return array();
		}
		$body = json_decode( $response['body'], false );
		return woosquare_stocksync_inventory_counts_to_map( $body );
	}
}

if ( ! function_exists( 'woosquare_stocksync_inventory_counts_to_map' ) ) {
	/**
	 * @param object|null $body Inventory batch-retrieve decoded body.
	 * @return array<string, int>
	 */
	function woosquare_stocksync_inventory_counts_to_map( $body ) {
		$map    = array();
		$counts = array();
		if ( is_object( $body ) && ! empty( $body->counts ) && is_array( $body->counts ) ) {
			$counts = $body->counts;
		} elseif ( is_array( $body ) ) {
			// wp_remote_woosquare_v2() may JSON-encode the counts array without a "counts" wrapper.
			$counts = $body;
		}
		if ( empty( $counts ) ) {
			return $map;
		}
		foreach ( $counts as $count ) {
			if ( ! is_object( $count ) ) {
				continue;
			}
			if ( empty( $count->catalog_object_id ) || ! isset( $count->quantity ) ) {
				continue;
			}
			$map[ (string) $count->catalog_object_id ] = wc_stock_amount( $count->quantity );
		}
		return $map;
	}
}

if ( ! function_exists( 'woosquare_stocksync_parse_body_quantities' ) ) {
	/**
	 * Quantities from webhook payload (used only after the request passed signature gate).
	 *
	 * @param object $post_data Decoded webhook JSON.
	 * @return array<string, int|string>
	 */
	function woosquare_stocksync_parse_body_quantities( $post_data ) {
		$map = array();
		if ( empty( $post_data->data->object->inventory_counts ) || ! is_iterable( $post_data->data->object->inventory_counts ) ) {
			return $map;
		}
		foreach ( $post_data->data->object->inventory_counts as $inventory ) {
			if ( empty( $inventory->catalog_object_id ) || ! isset( $inventory->quantity ) ) {
				continue;
			}
			if ( ! is_numeric( $inventory->quantity ) ) {
				continue;
			}
			$map[ (string) $inventory->catalog_object_id ] = wc_stock_amount( $inventory->quantity );
		}
		return $map;
	}
}

if ( ! function_exists( 'woosquare_stocksync_resolve_quantity' ) ) {
	/**
	 * Prefer Square Inventory API; fall back to signed webhook body for backward compatibility.
	 *
	 * @param string               $catalog_object_id Variation catalog id.
	 * @param array<string, mixed> $api_map           Quantities from Inventory API.
	 * @param array<string, mixed> $body_map          Quantities from verified webhook body.
	 * @param bool                 $allow_body_fallback Whether body fallback is permitted.
	 * @return int|null
	 */
	function woosquare_stocksync_resolve_quantity( $catalog_object_id, $api_map, $body_map, $allow_body_fallback ) {
		$id = (string) $catalog_object_id;
		if ( array_key_exists( $id, $api_map ) ) {
			return (int) $api_map[ $id ];
		}
		if ( $allow_body_fallback && array_key_exists( $id, $body_map ) ) {
			return (int) $body_map[ $id ];
		}
		return null;
	}
}
