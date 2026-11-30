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
