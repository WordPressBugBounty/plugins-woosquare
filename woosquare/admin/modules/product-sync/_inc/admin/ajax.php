<?php
/**
 * Woosquare_Plus v1.0 by wpexperts.io
 *
 * @package Woosquare_Plus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Check synchronization start conditions.
 *
 * This function checks if the conditions required to start a synchronization process are met.
 *
 * @return mixed Returns true if conditions are met, or a message if conditions are not met.
 */
function check_sync_start_conditions() {
	if ( empty( get_transient( 'is_sandbox' ) ) ) {
		if ( ! get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ) ) {
			return 'Invalid square access token';
		}
	} elseif ( ! empty( get_transient( 'is_sandbox' ) ) ) {
		if ( ! get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ) ) {
			return 'Invalid square access token';
		}
	}
	if ( get_option( 'woo_square_running_sync' ) && ( time() - (int) get_option( 'woo_square_running_sync_time' ) ) < ( 20 * 60 ) ) {
		return 'There is another Synchronization process running. Please try again later. Or <a href="' . admin_url( 'admin.php?page=square-item-sync&terminate_sync=true' ) . '" > terminate now </a>';
	}

	return true;
}

/**
 * Require WooCommerce management capability for product sync AJAX handlers.
 *
 * @return void
 */
function woosquare_product_sync_require_manage_woocommerce() {
	// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce core capability.
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Cheatin&#8217; huh?', 'woosquare-square' ) );
	}
}

/**
 * Database Direct Write: Save square_to_woo data to wp_options table
 *
 * @param array $data Data to save.
 * @param int   $expiration Expiration time in seconds (default: 1000).
 * @return bool Success status.
 */
function woo_square_save_square_to_woo( $data, $expiration = 1000 ) {
	// Serialize data first
	$serialized_data = maybe_serialize( $data );
	$is_compressed   = false;

	// Compress data if gzip is available and data is large (>100KB)
	if ( function_exists( 'gzcompress' ) && strlen( $serialized_data ) > 100000 ) {
		$compressed = gzcompress( $serialized_data, 6 );
		if ( false !== $compressed ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Used for data compression storage, not code obfuscation
			$serialized_data = base64_encode( $compressed );
			$is_compressed   = true;
		}
	}

	// Store data with expiration timestamp
	// If compressed, store as string. If not, WordPress will auto-serialize the array.
	$option_data = array(
		'data'       => $is_compressed ? $serialized_data : $data,
		'expiration' => time() + $expiration,
		'compressed' => $is_compressed,
	);

	// Use update_option (auto-serializes if data is array, no autoload)
	return update_option( 'woosquare_square_to_woo', $option_data, false );
}

/**
 * Database Direct Read: Get square_to_woo data from wp_options table
 *
 * @return array|false Data array or false if not found/expired.
 */
function woo_square_get_square_to_woo() {
	$option_data = get_option( 'woosquare_square_to_woo', false );

	if ( false === $option_data ) {
		return false;
	}

	// Check if expired
	if ( isset( $option_data['expiration'] ) && time() > (int) $option_data['expiration'] ) {
		woo_square_delete_square_to_woo();
		return false;
	}

	if ( ! isset( $option_data['data'] ) ) {
		return false;
	}

	// Decompress if compressed
	if ( isset( $option_data['compressed'] ) && $option_data['compressed'] && function_exists( 'gzuncompress' ) ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Used for data decompression, not code obfuscation
		$decoded = base64_decode( $option_data['data'] );
		if ( false !== $decoded ) {
			$uncompressed = gzuncompress( $decoded );
			if ( false !== $uncompressed ) {
				return maybe_unserialize( $uncompressed );
			}
		}
	}

	return maybe_unserialize( $option_data['data'] );
}

/**
 * Database Direct Delete: Delete square_to_woo data from wp_options table
 *
 * @return bool Success status.
 */
function woo_square_delete_square_to_woo() {
	return delete_option( 'woosquare_square_to_woo' );
}

/**
 * Gets non-synchronized WooCommerce data.
 *
 * This function gets all WooCommerce data that has not yet been synchronized with Square.
 */
function woo_square_plugin_get_non_sync_woo_data() {
	if ( ! isset( $_REQUEST['woosquare_popup_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['woosquare_popup_nonce'] ) ), 'my_woosquare_ajax_nonce' ) ) {
		exit();
	}
	woosquare_product_sync_require_manage_woocommerce();
	$check_flag  = check_sync_start_conditions();
	$total_pages = 0;
	$limit       = 0;
	if ( true !== $check_flag ) {
		die( wp_json_encode( array( 'error' => $check_flag ) ) );
	}
	$square = new Square( get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ), get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) ), WOOSQU_PLUS_APPID );

	$synchronizer = new WooToSquareSynchronizer( $square );

	$square_to_woo_synchronizer = new SquareToWooSynchronizer( $square );

	// for display.
	$add_products      = array();
	$update_products   = array();
	$delete_products   = array();
	$add_categories    = array();
	$update_categories = array();
	$delete_categories = array();
	// display all products in update.
	$one_products_update_checkbox = false;

	// 1-get un-syncronized categories ( having is_square_sync = 0 or key not exists ).
	$categories = get_transient( 'getUnsynchronizedCategories' );
	if ( ! $categories ) {

		$categories = $synchronizer->get_unsynchronized_categories();
		set_transient( 'getUnsynchronizedCategories', $categories, 2400 );
	}

	$square_categories = get_transient( 'getCategoriesSquareIds' );
	if ( ! $square_categories ) {
		$square_categories = $synchronizer->get_categories_square_ids( $categories );
		set_transient( 'getCategoriesSquareIds', $square_categories, 2400 );
	}
	$target_categories = array();
	$excluded_products = array();

	// merge add and update categories.
	foreach ( $categories as $cat ) {
		if ( ! isset( $square_categories[ $cat->term_id ] ) ) {      // add.
			$target_categories[ $cat->term_id ]['action']    = 'add';
			$target_categories[ $cat->term_id ]['square_id'] = null;
			$add_categories[]                                = array(
				'woo_id'       => $cat->term_id,
				'checkbox_val' => $cat->term_id,
				'name'         => $cat->name,
			);
		} else {                                          // update.
			$target_categories[ $cat->term_id ]['action']    = 'update';
			$target_categories[ $cat->term_id ]['square_id'] = $square_categories[ $cat->term_id ];
			$update_categories[]                             = array(
				'woo_id'       => $cat->term_id,
				'checkbox_val' => $cat->term_id,
				'name'         => $cat->name,
			);
		}

		$target_categories[ $cat->term_id ]['name'] = $cat->name;
	}
	$square_categories = $square_to_woo_synchronizer->get_square_categories();

	// check for new category that not exist in square.
	if ( ! empty( $target_categories ) ) {
		foreach ( $target_categories as $cats ) {
			if ( ! empty( $cats['square_id'] ) ) {
				$woosyncsquid[] = $cats['square_id'];
			}
		}
		if ( ! empty( $square_categories ) ) {
			foreach ( $square_categories as $squcat ) {
				$squsync[] = $squcat->id;
			}
		}
	}

	if ( ! empty( $woosyncsquid ) && ! empty( $squsync ) ) {
		foreach ( array_diff( $woosyncsquid, $squsync ) as $unique ) {
			foreach ( $target_categories as $ky => $trcat ) {
				if ( $trcat['square_id'] === $unique ) {
					$target_categories[ $ky ]['square_id'] = '';
					$target_categories[ $ky ]['action']    = 'add';
				}
			}
		}
	}

	// 2-get un-syncronized products ( having is_square_sync = 0 or key not exists ).
	$products = get_transient( 'getUnsynchronizedProducts' );

	if ( ! $products ) {

		$products = $synchronizer->get_unsynchronized_products();
		set_transient( 'allwooproducts', $products, 2400 );
		set_transient( 'getUnsynchronizedProducts', $products, 2400 );

	}

	$square_poducts = get_transient( 'getProductsSquareIds' );

	if ( ! $square_poducts ) {

		$square_poducts = $synchronizer->get_products_square_ids( $products, $excluded_products );

		set_transient( 'getProductsSquareIds', $square_poducts, 2400 );
	}

	$square_items = get_transient( 'square_items_cache' );

	if ( ! $square_items ) {
		$square_items = $square_to_woo_synchronizer->get_square_items();
		set_transient( 'square_items_cache', $square_items, 2400 ); // Cache for 2400 seconds.
	}

	$target_products = array();

	$total = count( $products );
	if ( session_status() === PHP_SESSION_NONE ) {
		woosquare_maybe_start_session();
	}
	if ( empty( $_GET['page'] ) ) {
		$_SESSION = array();
	}

	if ( $total > 199 ) {
		$page        = ! empty( $_GET['page'] ) ? (int) $_GET['page'] : 1;
		$total       = count( $products ); // total items in array.
		$limit       = 199; // per page.
		$total_pages = ceil( $total / $limit ); // calculate total pages.
		$page        = max( $page, 1 ); // get 1 page when $_GET['page'] <= 0.
		$page        = min( $page, $total_pages ); // get last page when $_GET['page'] > $total_pages.
		$offset      = ( $page - 1 ) * $limit;
		if ( $offset < 0 ) {
			$offset = 0;
		}

		$products   = array_slice( $products, $offset, $limit );
		$countcount = count( $products ) + $offset;
	}

	// merge add and update items.
	foreach ( $products as $product ) {

		// skip simple products with empty sku.

		$product_id = $product->ID; // the ID of the product to check.
		$_product   = wc_get_product( $product_id );

		$product_display_name = '';
		if ( $_product instanceof WC_Product ) {
			$product_display_name = $_product->get_name();
		}
		if ( '' === $product_display_name && ! empty( $product->post_title ) ) {
			$product_display_name = $product->post_title;
		}
		if ( '' === $product_display_name ) {
			$product_display_name = get_the_title( $product_id );
		}

		if ( WC_Product_Factory::get_product_type( $product_id ) === 'simple' ) {
			// do stuff for simple products.
			$sku = get_post_meta( $product->ID, '_sku', true );
			if ( empty( $sku ) ) {
				$sku_missin_inside_product[] = array(
					'woo_id'                    => $product->ID,
					'checkbox_val'              => $product->ID,
					'name'                      => $product_display_name,
					'sku_missin_inside_product' => 'sku_missin_inside_product',
				);

			}
		} elseif ( WC_Product_Factory::get_product_type( $product_id ) === 'variable' ) {
			$tickets   = new WC_Product_Variable( $product_id );
			$variables = $tickets->get_available_variations();

			if ( ! empty( $variables ) ) {
				foreach ( $variables as $var_checkin ) {

					if ( empty( $var_checkin['sku'] ) ) {
						$sku_missin_inside_product[] = array(
							'woo_id'                    => $product->ID,
							'checkbox_val'              => $product->ID,
							'name'                      => $product_display_name . ' variations of "' . $var_checkin['attributes']['attribute_var1'] . '" sku missing kindly click here update it.',
							'sku_missin_inside_product' => 'sku_missin_inside_product',
						);
						break;
					}
				}
			}

			// do stuff for variable.
		}

		if ( in_array( $product->ID, $excluded_products, true ) ) {
			continue;
		}

		$modifier_value = get_post_meta( $product->ID, 'product_modifier_group_name', true );

		$modifier_set_name = array();

		if ( ! empty( $modifier_value ) ) {

			if ( ! empty( $modifier_value ) ) {
				$kkey = 0;

				foreach ( $modifier_value as $mod ) {

					$mod = ( explode( '_', $mod ) );

					if ( ! empty( $mod[2] ) ) {

						global $wpdb;
						$get_var = 'get_var';
						$rcount  = $wpdb->$get_var( 'SELECT modifier_set_unique_id FROM ' . $wpdb->prefix . "woosquare_modifier WHERE modifier_id = '$mod[2]' " );

						$get_results  = 'get_results';
						$raw_modifier = $wpdb->$get_results( "SELECT * FROM {$wpdb->prefix}woosquare_modifier WHERE modifier_id = '$mod[2]';" );

						foreach ( $raw_modifier as $raw ) {
								$mod_ids = '';
							if ( ! empty( $raw->modifier_set_unique_id ) ) {
								$mod_ids = $raw->modifier_set_unique_id;
							} else {
								$mod_ids = $raw->modifier_id;
							}

							$modifier_set_name[ $kkey ] = $raw->modifier_set_name . '|' . $raw->modifier_set_unique_id . '|' . $raw->modifier_id . '|' . $raw->modifier_public . '|' . $raw->modifier_version . '|' . $raw->modifier_slug;
							++$kkey;

						}
					}
				}
			}
		} else {
			$modifier_set_name = array();
		}

		if ( isset( $square_poducts[ $product->ID ] ) ) {     // update.
			$target_products[ $product->ID ]['action']    = 'update';
			$target_products[ $product->ID ]['square_id'] = $square_poducts[ $product->ID ];
			$update_products[]                            = array(
				'woo_id'            => $product->ID,
				'checkbox_val'      => $product->ID,
				'name'              => $product_display_name,
				'modifier_set_name' => $modifier_set_name,
				'direction'         => 'woo_to_square',
			);

		} else {                                       // add.
			$target_products[ $product->ID ]['action']    = 'add';
			$target_products[ $product->ID ]['square_id'] = null;
			$add_products[]                               = array(
				'woo_id'            => $product->ID,
				'checkbox_val'      => $product->ID,
				'name'              => $product_display_name,
				'modifier_set_name' => $modifier_set_name,
				'direction'         => 'woo_to_square',
			);
		}

		$target_products[ $product->ID ]['name'] = $product_display_name;
	}

	// 4-get all square items simplified.
	$square_items_modified = array();
	if ( $square_items ) {
		$square_items_modified = $synchronizer->simplify_square_items_object( $square_items );
	}
	set_transient( 'square_itemsss', $square_items_modified, 4800 );

	$woo_to_square_target_categories['woo_to_square']['target_categories'] = $target_categories;
	set_transient( 'woo_to_square_target_categories', $woo_to_square_target_categories, 1000 );

	$woo_to_square_target_products = array(
		'woo_to_square' => array(
			'target_products' => $target_products,
		),
	);
	set_transient( 'woo_to_square_target_products', $woo_to_square_target_products, 1000 );

	$_SESSION['woo_to_square']['square_items'] = $square_items_modified;
	$category_checked                          = get_option( 'woo_square_listsaved_categoryChecked', false );

	ob_start();
	include plugin_dir_path( __DIR__ ) . '../views/partials/pop-up.php';
	$data = ob_get_clean();

	if ( empty( $offset ) ) {
		$offset = 0;
	}

	echo wp_json_encode(
		array(
			'data'       => $data,
			'offset'     => $offset,
			'totalPages' => $total_pages,
			'totalitems' => $total,
			'count'      => isset( $countcount ) ? $countcount : 0,
			'limit'      => $limit,
		)
	);
	die();
}

/**
 * Handles AJAX request to save WooSquare lists.
 *
 * This function verifies the AJAX nonce, sanitizes input, deletes existing options,
 * updates options with provided product and category lists, and returns a success response.
 *
 * @return void
 */
function woo_square_listsaved() {
	if ( ! isset( $_POST['ajaxnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ajaxnonce'] ) ), 'my_woosquare_ajax_nonce' ) ) {
		wp_die( esc_html( __( 'Cheatin&#8217; huh?', 'woosquare-square' ) ) );
	}
	woosquare_product_sync_require_manage_woocommerce();

	$saveto = isset( $_REQUEST['saveto'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['saveto'] ) ) : '';
	delete_option( 'woo_square_listsaved_products_' . $saveto );
	delete_option( 'woo_square_listsaved_categories_' . $saveto );

	// Handle products.
	if ( ! empty( $_REQUEST['products'] ) ) {
		$products_raw = sanitize_text_field( wp_unslash( $_REQUEST['products'] ) ); // Remove slashes.

		// If products is expected to be an array (like an array of product IDs), sanitize each element.
		if ( is_array( $products_raw ) ) {
			$products = array_map( 'sanitize_text_field', $products_raw );
		} else {
			// If it's a single value, sanitize it directly.
			$products = sanitize_text_field( $products_raw );
		}

		// Ensure it's an array.
		if ( is_string( $products_raw ) ) {
			$products_raw = json_decode( $products_raw, true );
		}

		if ( ! is_array( $products_raw ) ) {
			$products_raw = explode( ',', $products_raw );
		}

		update_option( 'woo_square_listsaved_products_' . $saveto, $products_raw );
	}

	// Handle categories.
	if ( ! empty( $_REQUEST['categories'] ) ) {
		// Sanitize the categories input immediately.
		$categories_raw = sanitize_text_field( wp_unslash( $_REQUEST['categories'] ) ); // Remove slashes.

		// If categories are expected to be an array of values, sanitize each item.
		if ( is_array( $categories_raw ) ) {
			$categories_raw = array_map( 'sanitize_text_field', $categories_raw );
		} else {
			// If it's a single value, sanitize it directly.
			$categories_raw = sanitize_text_field( $categories_raw );
		}

		// Ensure it's an array.
		if ( is_string( $categories_raw ) ) {
			$categories_raw = json_decode( $categories_raw, true );
		}

		if ( ! is_array( $categories_raw ) ) {
			$categories_raw = explode( ',', $categories_raw );
		}

		// Update the option.
		update_option( 'woo_square_listsaved_categories_' . $saveto, $categories_raw );
	}
	$category_checked = '';
	if ( isset( $_REQUEST['categoryChecked'] ) ) {
		$category_checked = sanitize_text_field( wp_unslash( $_REQUEST['categoryChecked'] ) );
	}
		update_option( 'woo_square_listsaved_categoryChecked', $category_checked );

	echo '1';
	die();
}


/**
 * Handles AJAX request to get products by selected categories.
 *
 * This function verifies the AJAX nonce, checks the caller type (WooCommerce or Square),
 * retrieves products based on selected categories, and returns the product IDs.
 * It also sets a transient with the selected categories.
 *
 * @return void
 */
function woo_square_get_data_by_category() {
	if ( ! isset( $_POST['ajaxnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ajaxnonce'] ) ), 'my_woosquare_ajax_nonce' ) ) {
		wp_die( esc_html( __( 'Cheatin&#8217; huh?', 'woosquare-square' ) ) );
	}
	woosquare_product_sync_require_manage_woocommerce();
	if ( isset( $_POST['selected_categories'] ) ) {
		$selected_categories = array_map( 'sanitize_text_field', wp_unslash( $_POST['selected_categories'] ) );
		$caller              = isset( $_POST['caller'] ) ? sanitize_text_field( wp_unslash( $_POST['caller'] ) ) : '';
		if ( 'woo' === $caller || 'listsaved_woo' === $caller ) {
			$woo_to_square_target_products = get_transient( 'allwooproducts' );

			if ( isset( $woo_to_square_target_products ) ) {
				foreach ( $woo_to_square_target_products as $key => $target_product ) {
					$product = wc_get_product( $target_product->ID );
					$terms   = get_the_terms( $target_product->ID, 'product_cat' );

					if ( is_array( $terms ) ) {
						foreach ( $terms as $term ) {
							$product_with_category[ $target_product->ID ][] = $term->term_id;
						}
					}
				}
				foreach ( $selected_categories as $selected_category ) {
					$selected_category = (int) $selected_category;
					foreach ( $product_with_category as $pro_id => $pro ) {
						if ( in_array( $selected_category, $pro, true ) ) {
									$pro_cat[] = $pro_id;
						}
					}
				}
			}
		} elseif ( 'square' === $caller || 'listsaved_square' === $caller ) {
			$square_to_woo = woo_square_get_square_to_woo();
			if ( isset( $square_to_woo['square_to_woo']['target_products'] ) ) {
				foreach ( $square_to_woo['square_to_woo']['target_products'] as $key => $target_product ) {
					if ( isset( $target_product->category ) ) {
						$product_with_category[ $key ][] = $target_product->category->id;
					}
				}
				foreach ( $selected_categories as $selected_category ) {
					$selected_category = $selected_category;
					foreach ( $product_with_category as $pro_id => $pro ) {
						if ( in_array( $selected_category, $pro, true ) ) {
							$pro_cat[] = $pro_id;
						}
					}
				}
			}
		}
		$pro_cat[]['checked_items'] = get_option( 'listsaved_woo' === $caller ? 'woo_square_listsaved_products_wooco' : 'woo_square_listsaved_products_square' );

		set_transient( 'selected_sync_categories', $selected_categories, 1200 );
	}
	if ( isset( $pro_cat ) ) {
		echo wp_json_encode( $pro_cat );
	}
	die();
}

/**
 * Starts a manual WooCommerce to Square sync.
 *
 * This function starts a manual sync of all WooCommerce data to Square.
 *
 * @return void
 */
function woo_square_plugin_start_manual_woo_to_square_sync() {
	woosquare_product_sync_require_manage_woocommerce();

	$check_flag = check_sync_start_conditions();
	if ( true !== $check_flag ) {
		die( esc_html( $check_flag ) );
	}
	$woo_to_square_target_categories = get_transient( 'woo_to_square_target_categories' );
	update_option( 'woo_square_running_sync', 'manual' );
	update_option( 'woo_square_running_sync_time', time() );
	if ( session_status() === PHP_SESSION_NONE ) {
		woosquare_maybe_start_session();
	}
	unset( $_SESSION['woo_product_sync_log'] );
	unset( $_SESSION['woo_product_sync_log_id'] );
	unset( $_SESSION['woo_product_delete_log'] );
	unset( $_SESSION['woo_delete_product_log_id'] );
	delete_transient( 'woo_product_delete_log' );
	delete_transient( 'woo_delete_product_log_id' );
	delete_transient( 'woo_product_delete_log_transient' );
	if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
		WooSquare_Sync_Logs::clear_session_log_transients(
			array(
				'woo_product_sync_log_transient',
				'woo_product_sync_log_id_transient',
				'woo_product_delete_log_transient',
				'woo_delete_product_log_id_transient',
			)
		);
	} else {
		delete_transient( 'woo_product_sync_log_transient' );
		delete_transient( 'woo_product_sync_log_id_transient' );
		delete_transient( 'woo_delete_product_log_id_transient' );
	}

	$woo_to_square_target_categories['woo_to_square']['target_products']['parent_id'] =
		isset( $woo_to_square_target_categories['woo_to_square']['target_categories']['parent_id'] ) ? $woo_to_square_target_categories['woo_to_square']['target_categories']['parent_id'] : '';

	echo '1';
	die();
}

/**
 * Synchronize a WooCommerce category to Square.
 *
 * This function handles the synchronization of a WooCommerce category to Square based on the provided parameters.
 *
 * @return void Outputs the result of the synchronization process.
 */
function woo_square_plugin_sync_woo_category_to_square() {
	if ( ! isset( $_POST['ajaxnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ajaxnonce'] ) ), 'my_woosquare_ajax_nonce' ) ) {
		wp_die( esc_html( __( 'Cheatin&#8217; huh?', 'woosquare-square' ) ) );
	}
	woosquare_product_sync_require_manage_woocommerce();
	if ( session_status() === PHP_SESSION_NONE ) {
		woosquare_maybe_start_session();
	}
	$woo_to_square_target_categories = get_transient( 'woo_to_square_target_categories' );
	if ( ! empty( $_POST['id'] ) ) {
		$cat_id = sanitize_text_field( wp_unslash( $_POST['id'] ) );
	}

	$woo_product_sync_log_transientt = get_transient( 'woo_product_sync_log_transient' );
	if ( empty( $woo_product_sync_log_transientt ) ) {
		$arr = array();
		set_transient( 'woo_product_sync_log_transient', $arr, 300 );
	}

	$woo_product_sync_log_transientt = get_transient( 'woo_product_sync_log_transient' );

	$action_type = $woo_to_square_target_categories['woo_to_square']['target_categories'][ $cat_id ]['action'];

	$square              = new Square( get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ), get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) ), WOOSQU_PLUS_APPID );
	$square_synchronizer = new WooToSquareSynchronizer( $square );
	$result              = false;

	switch ( $action_type ) {
		case 'add':
			$category = get_term_by( 'id', $cat_id, 'product_cat' );
			$result   = $square_synchronizer->add_category( $category );
			if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
				$woo_product_sync_log_transient = WooSquare_Sync_Logs::merge_sync_log_transient(
					$woo_product_sync_log_transientt,
					$cat_id,
					$result['pro_status'],
					$result
				);
				set_transient( 'woo_product_sync_log_transient', $woo_product_sync_log_transient, 300 );
				$woo_product_sync_log_id_transient = get_transient( 'woo_product_sync_log_id_transient' );
				$woosquare_sync_log                = new WooSquare_Sync_Logs();
				$log_id                            = $woosquare_sync_log->log_data_request( $woo_product_sync_log_transient, $woo_product_sync_log_id_transient, 'woo_to_square', 'category' );
				if ( ! empty( $log_id ) ) {
					WooSquare_Sync_Logs::save_session_log_id( 'woo_product_sync_log_id_transient', $log_id );
				}
			}
			if ( true === $result['status'] ) {
				update_option( "is_square_sync_{$cat_id}", 1 );
			}

			$action = Helpers::ACTION_ADD;
			break;

		case 'update':
			$category = get_term_by( 'id', $cat_id, 'product_cat' );

			$category->term_id = $cat_id;
			$result            = $square_synchronizer->edit_category( $category, $woo_to_square_target_categories['woo_to_square']['target_categories'][ $cat_id ]['square_id'] );
			if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
				$woo_product_sync_log_transient = WooSquare_Sync_Logs::merge_sync_log_transient(
					$woo_product_sync_log_transientt,
					$cat_id,
					$result['pro_status'],
					$result
				);
				set_transient( 'woo_product_sync_log_transient', $woo_product_sync_log_transient, 300 );
				$woo_product_sync_log_id_transient = get_transient( 'woo_product_sync_log_id_transient' );
				$woosquare_sync_log                = new WooSquare_Sync_Logs();
				$log_id                            = $woosquare_sync_log->log_data_request( $woo_product_sync_log_transient, $woo_product_sync_log_id_transient, 'woo_to_square', 'category' );
				if ( ! empty( $log_id ) ) {
					WooSquare_Sync_Logs::save_session_log_id( 'woo_product_sync_log_id_transient', $log_id );
				}
			}
			if ( true === $result['status'] ) {
				update_option( "is_square_sync_{$cat_id}", 1 );
			}
			$action = Helpers::ACTION_UPDATE;
			break;

		case 'delete':
			$item_square_id                    = isset( $woo_to_square_target_categories['woo_to_square']['target_categories'][ $cat_id ]['square_id'] ) ?
			$woo_to_square_target_categories['woo_to_square']['target_categories'][ $cat_id ]['square_id'] : null;
			$woo_product_delete_log_transientt = get_transient( 'woo_product_delete_log_transient' );
			if ( empty( $woo_product_delete_log_transientt ) ) {
				$arr = array();
				set_transient( 'woo_product_delete_log_transient', $arr, 300 );
			}

			$woo_product_delete_log_transientt = get_transient( 'woo_product_delete_log_transient' );
			if ( $item_square_id ) {
				$result = $square_synchronizer->delete_category( $item_square_id );

				// delete category from plugin delete table.
				if ( true === $result || ( 'NOT_FOUND' === $result['errors'][0]['code'] ) ) {
					global $wpdb;
					$session_category_name = isset( $_SESSION['woo_to_square']['target_categories'][ $cat_id ]['name'] ) ? sanitize_text_field( wp_unslash( $_SESSION['woo_to_square']['target_categories'][ $cat_id ]['name'] ) ) : '';
					$delt_pro_array        = array(
						'name'    => $session_category_name,
						'status'  => 'deleted',
						'item'    => 'category',
						'message' => __( 'Successfully Deleted', 'woosquare' ),
					);
					if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
						$woo_product_delete_log_transient[ $cat_id ]['delete'] = $delt_pro_array;
						$woo_product_delete_log_transient                      = array_merge( $woo_product_delete_log_transientt, $woo_product_delete_log_transient );
						set_transient( 'woo_product_delete_log_transient', $woo_product_delete_log_transient, 300 );
						$woo_delete_product_log_id_transient = get_transient( 'woo_delete_product_log_id_transient' );

						$woosquare_sync_log = new WooSquare_Sync_Logs();

						$log_id = $woosquare_sync_log->delete_product_log_data_request( $woo_product_delete_log_transient, $woo_delete_product_log_id_transient, 'category', 'woo_to_square' );
						if ( ! empty( $log_id ) ) {
								set_transient( 'woo_delete_product_log_id_transient', $log_id, 300 );
						}
					}

					$result = true;

				}
			}

			$action = Helpers::ACTION_DELETE;
			break;
	}

	// log
	// check if response returned is bool or error response message.
	$message = null;
	if ( ! is_bool( $result['status'] ) ) {
		$message = $result['message'];
		$result  = false;

	}

	echo esc_html( $result['status'] );
	die();
}

/**
 * Synchronize a WooCommerce product to Square.
 *
 * This function handles the synchronization of a WooCommerce product to Square based on the provided parameters.
 *
 * @return void Outputs the result of the synchronization process.
 */
function woo_square_plugin_sync_woo_product_to_square() {
	ob_start();
	$result = false;
	if ( ! isset( $_POST['ajaxnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ajaxnonce'] ) ), 'my_woosquare_ajax_nonce' ) ) {
		ob_end_clean();
		wp_die( esc_html( __( 'Cheatin&#8217; huh?', 'woosquare-square' ) ) );
	}
	woosquare_product_sync_require_manage_woocommerce();
	if ( session_status() === PHP_SESSION_NONE ) {
		woosquare_maybe_start_session();
	}
	if ( ! empty( $_POST['id'] ) ) {
		$product_id = sanitize_text_field( wp_unslash( $_POST['id'] ) );
	}

	$square              = new Square( get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ), get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) ), WOOSQU_PLUS_APPID );
	$square_synchronizer = new WooToSquareSynchronizer( $square );

	if ( ! strcmp( $product_id, 'modifier_set_end' ) ) {
		unset( $_SESSION['modifier_name_array'] );
		unset( $_SESSION['session_key_count'] );
		unset( $_SESSION['product_loop_id'] );
	}

	if ( strcmp( $product_id, 'modifier_set_end' ) ) {
		if ( strpos( $product_id, 'add_modifier' ) ) {
			// create modifier.

			$result = $square_synchronizer->woo_square_plugin_sync_woo_modifier_to_square_modifier( $product_id );

		} elseif ( strpos( $product_id, '_modifier' ) ) {
			// if update modifier.
			$result = $square_synchronizer->woo_square_plugin_sync_woo_modifier_to_square_modifier( $product_id );
		} else {
			$woo_to_square_target_products = get_transient( 'woo_to_square_target_products' );
			if ( ! is_array( $woo_to_square_target_products ) || ! isset( $woo_to_square_target_products['woo_to_square']['target_products'][ $product_id ] ) ) {
				$result = false;
			}
			$action_type = '';
			if ( is_array( $woo_to_square_target_products ) && isset( $woo_to_square_target_products['woo_to_square']['target_products'][ $product_id ]['action'] ) ) {
				$action_type = $woo_to_square_target_products['woo_to_square']['target_products'][ $product_id ]['action'];
			}

			$result = false;

			if ( ! strcmp( $action_type, 'delete' ) ) {

				// delete.
				$item_square_id = null;
				if ( is_array( $woo_to_square_target_products ) && isset( $woo_to_square_target_products['woo_to_square']['target_products'][ $product_id ]['square_id'] ) ) {
					$item_square_id = $woo_to_square_target_products['woo_to_square']['target_products'][ $product_id ]['square_id'];
				}

				if ( $item_square_id ) {
					if ( ! get_option( 'disable_auto_delete' ) ) {
						$result = $square_synchronizer->delete_product_or_get( $item_square_id, 'DELETE' );
					}
				}
				$_SESSION['productid']       = $product_id;
				$_SESSION['product_loop_id'] = $product_id;
				$action                      = Helpers::ACTION_DELETE;

			} else {   // add/update.

				$post = get_post( $product_id );

				$woo_product_sync_log_transientt = get_transient( 'woo_product_sync_log_transient' );
				if ( empty( $woo_product_sync_log_transientt ) ) {
					$arr = array();
					set_transient( 'woo_product_sync_log_transient', $arr, 300 );
				}

				$woo_product_sync_log_transientt = get_transient( 'woo_product_sync_log_transient' );
				if ( ! strpos( $product_id, 'modifier' ) && ! strpos( $product_id, 'add_modifier' ) ) {
					$product_square_id = $square_synchronizer->check_sku_in_square( $post, get_transient( 'square_itemsss' ) );

					if ( ! $product_square_id ) {
						// not exist in square so check in woo this product already updated.
						$product_square_id = get_post_meta( $post->ID, 'square_id', true );
						if ( $product_square_id ) {
								$exploded_product_square_id = explode( '-', $product_square_id );
							if ( count( $exploded_product_square_id ) === 5 ) {

								$product = wc_get_product( $post->ID );

								$response = array();

								$method = 'POST';
								$url    = 'https://connect.squareup' . get_transient( 'is_sandbox' ) . '.com/v2/catalog/search';

								$headers = array(
									'Authorization'  => 'Bearer ' . get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ), // Use verbose mode in cURL to determine the format you want for this header.
									'Content-Type'   => 'application/json;',
									'Square-Version' => '2020-12-16',
								);

								$args     = array(
									'object_types' =>
									array(
										0 => 'ITEM',
										1 => 'ITEM_VARIATION',
									),
									'include_related_objects' => true,
									'query'        =>
									array(
										'text_query' =>
											array(
												'keywords' =>
													array(
														0 => $product->get_sku(),
													),
											),
									),
								);
								$response = $square->wp_remote_woosquare( $url, $args, $method, $headers, $response );
								if ( ! empty( $response['response'] ) ) {
									if ( 200 === $response['response']['code'] && 'OK' === $response['response']['message'] ) {
										$square_product = json_decode( $response['body'], false );
									}
								}
								if ( ! empty( $square_product->related_objects ) ) {
									foreach ( $square_product->related_objects as $obj ) {
										if ( 'ITEM' === $obj->type && $product_square_id === $obj->catalog_v1_ids[0]->catalog_v1_id ) {
											$product_square_id = $obj->id;
										}
									}
								}
							} else {
								$product_square_id = '';
							}
						}
					}

					$result = $square_synchronizer->add_product( $post, $product_square_id );
					
					if ( class_exists( 'WooSquare_Sync_Logs' ) && is_array( $result ) ) {
						if ( isset( $result['pro_status'] ) ) {
							$woo_product_sync_log_transient = WooSquare_Sync_Logs::merge_sync_log_transient(
								$woo_product_sync_log_transientt,
								$product_id,
								$result['pro_status'],
								$result
							);
						}
						set_transient( 'woo_product_sync_log_transient', $woo_product_sync_log_transient, 300 );
						$woo_product_sync_log_id_transient = get_transient( 'woo_product_sync_log_id_transient' );
						$woosquare_sync_log                = new WooSquare_Sync_Logs();
						$log_id                            = $woosquare_sync_log->log_data_request( $woo_product_sync_log_transient, $woo_product_sync_log_id_transient, 'woo_to_square', 'product' );
						if ( ! empty( $log_id ) ) {
							WooSquare_Sync_Logs::save_session_log_id( 'woo_product_sync_log_id_transient', $log_id );
						}
					}
					// update post meta.
					if ( is_array( $result ) && isset( $result['status'] ) && true === $result['status'] ) {
						update_post_meta( $product_id, 'is_square_sync', 1 );
					}
					$action = ( ! strcmp( $action_type, 'update' ) ) ? Helpers::ACTION_UPDATE :
					Helpers::ACTION_ADD;

					$_SESSION['productid']       = $product_id;
					$_SESSION['product_loop_id'] = $product_id;
				}
			}
		}

		// log the process.
		// check if response returned is bool or error response message.
		$message = null;
		if ( is_array( $result ) && array_key_exists( 'status', $result ) && ! is_bool( $result['status'] ) ) {
			$message = isset( $result['message'] ) ? $result['message'] : null;
			$result  = false;
		}
	}

	$sync_success = ( is_array( $result ) && ! empty( $result['status'] ) ) || true === $result;
	ob_end_clean();
	echo $sync_success ? '1' : '0';
	die();
}

/**
 * Deletes specific WooCommerce synchronization transients.
 *
 * This function removes the transients 'getProductsSquareIds' and
 * 'getUnsynchronizedProducts' used for manual WooCommerce synchronization.
 * It then outputs '1' and terminates script execution.
 *
 * @return void
 */
function delete_manual_woo_sync_transients() {
	if ( ! isset( $_POST['ajaxnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ajaxnonce'] ) ), 'my_woosquare_ajax_nonce' ) ) {
		wp_die( esc_html__( 'Cheatin&#8217; huh?', 'woosquare' ) );
	}
	woosquare_product_sync_require_manage_woocommerce();
	delete_transient( 'getProductsSquareIds' );
	delete_transient( 'getUnsynchronizedProducts' );
	delete_transient( 'square_itemsss' );
	delete_transient( 'square_items_cache' );
	delete_transient( 'allwooproducts' );
	delete_transient( 'getUnsynchronizedCategories' );
	delete_transient( 'getCategoriesSquareIds' );
	delete_transient( 'woo_to_square_target_categories' );
	delete_transient( 'woo_to_square_target_products' );
	delete_transient( 'selected_sync_categories' );
	if ( session_status() === PHP_SESSION_NONE ) {
		woosquare_maybe_start_session();
	}
	unset( $_SESSION['woo_to_square'] );
	unset( $_SESSION['square_to_woo'] );
	echo '1';
	die();
}

/**
 * Terminate a manual WooCommerce to Square synchronization process.
 *
 * This function stops a manual synchronization process from WooCommerce to Square if it was started manually.
 * It updates synchronization flags and session data accordingly to terminate the synchronization.
 *
 * @return void Outputs a result indicating the successful termination of the synchronization.
 */
function woo_square_plugin_terminate_manual_woo_sync() {
	woosquare_product_sync_require_manage_woocommerce();

	// stop synchronization if only started manually.
	if ( ! strcmp( get_option( 'woo_square_running_sync' ), 'manual' ) ) {
		update_option( 'woo_square_running_sync', false );
		update_option( 'woo_square_running_sync_time', 0 );
	}

	delete_transient( 'getUnsynchronizedProducts' );
	delete_transient( 'getProductsSquareIds' );
	delete_transient( 'getUnsynchronizedCategories' );
	delete_transient( 'getCategoriesSquareIds' );
	$woo_to_square_target_products = get_transient( 'woo_to_square_target_products' );
	$woo_product_sync_log_snapshot = get_transient( 'woo_product_sync_log_transient' );
	$has_session_log               = is_array( $woo_product_sync_log_snapshot ) && ! empty( $woo_product_sync_log_snapshot );
	// Ensure function is not called twice; allow finalize when session log exists (legacy paths missing target map).
	if ( ! isset( $woo_to_square_target_products['woo_to_square'] ) && ! $has_session_log ) {
		return;
	}

	if ( class_exists( 'WooSquare_Dashboard' ) ) {
		WooSquare_Dashboard::record_manual_sync_activity_from_transient( 'woo_product_sync_log_transient' );
	}

	if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
		WooSquare_Sync_Logs::flush_manual_sync_log_from_transient(
			'woo_product_sync_log_transient',
			'woo_product_sync_log_id_transient',
			'woo_to_square'
		);
		WooSquare_Sync_Logs::clear_session_log_transients(
			array(
				'woo_product_sync_log_transient',
				'woo_product_sync_log_id_transient',
				'woo_product_delete_log_transient',
				'woo_delete_product_log_id_transient',
			)
		);
	}

	delete_transient( 'woo_to_square_target_products' );

	echo '1';
	die();
}

/**
 * Gets non-synchronized Square data.
 *
 * This function gets all Square data that has not yet been synchronized with WooCommerce.
 */
function woo_square_plugin_get_non_sync_square_data() {
	if ( ! isset( $_REQUEST['woosquare_popup_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['woosquare_popup_nonce'] ) ), 'my_woosquare_ajax_nonce' ) ) {
		exit();
	}
	woosquare_product_sync_require_manage_woocommerce();

	delete_transient( 'selected_sync_categories' );
	$check_flag = check_sync_start_conditions();
	if ( true !== $check_flag ) {
		die( wp_json_encode( array( 'error' => $check_flag ) ) );
	}

	$square = new Square( get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ), get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) ), WOOSQU_PLUS_APPID );

	$synchronizer = new SquareToWooSynchronizer( $square );

	// for display.
	$add_products      = array();
	$update_products   = array();
	$delete_products   = array();
	$add_categories    = array();
	$update_categories = array();
	$delete_categories = array();
	// display only one checkbox in update.
	$one_products_update_checkbox = true;

	// 1-get all square categories ( having is_square_sync = 0 or key not exists ).
	$square_categories = $synchronizer->get_square_categories();

	$synch_square_ids = array();

	if ( ! empty( (array) $square_categories ) ) {
		// get previously linked categories to woo.
		$woo_square_cats = $synchronizer->get_unsync_woo_square_categories_ids( $square_categories, $synch_square_ids );

	} else {
		$square_categories = array();
		$woo_square_cats   = array();
	}

	$target_categories = array();
	// merge add and update categories.
	foreach ( $square_categories as $cat ) {
		if ( ! isset( $woo_square_cats[ $cat->id ] ) ) {      // add.
			$target_categories[ $cat->id ]['action']  = 'add';
			$target_categories[ $cat->id ]['woo_id']  = null;
			$target_categories[ $cat->id ]['name']    = $cat->category_data->name;
			$target_categories[ $cat->id ]['version'] = $cat->version;

			// for display.
			$add_categories[] = array(
				'woo_id'       => null,
				'checkbox_val' => $cat->id,
				'name'         => $cat->category_data->name,
			);

		} else {                                       // update.

			$target_categories[ $cat->id ]['action']   = 'update';
			$target_categories[ $cat->id ]['woo_id']   = $woo_square_cats[ $cat->id ][0];
			$target_categories[ $cat->id ]['name']     = $woo_square_cats[ $cat->id ][1];
			$target_categories[ $cat->id ]['new_name'] = $cat->category_data->name;
			$target_categories[ $cat->id ]['version']  = $cat->version;

			// for display.

			if ( is_array( $woo_square_cats[ $cat->id ] ) ) {
				$update_categories[] = array(
					'woo_id'       => $woo_square_cats[ $cat->id ][0],
					'checkbox_val' => $cat->id,
					'array'        => $woo_square_cats[ $cat->id ],
					'name'         => $woo_square_cats[ $cat->id ][1],
				);
			}
		}
	}

	// 2-get square products

	$target_products  = array();
	$session_products = array();

	// OPTIMIZATION: Check cache first before making API calls
	$square_items = get_transient( 'square_items_cache' );
	if ( ! $square_items ) {
		$square_items = $synchronizer->get_square_items();
		set_transient( 'square_items_cache', $square_items, 2400 ); // Cache for 40 minutes
	}

	$skipped_products    = array();
	$new_square_products = array();
	if ( $square_items ) {
		// get new square products and an array of products skipped from add/update actions.
		$new_square_products = $synchronizer->get_new_products( $square_items, $skipped_products );
	}

	if ( isset( $_REQUEST['optionsaved'] ) ) { // phpcs:ignore
		$new_square_products = $square_items;
	}

	$session_products = array();
	if ( ! empty( $new_square_products['sku_misin_squ_woo_pro'] ) ) {
		foreach ( $new_square_products['sku_misin_squ_woo_pro'] as $sku_missin ) {
			$sku_missin_inside_product[] = array(
				'woo_id'                         => null,
				'name'                           => '"' . $sku_missin->name . '" from square',
				'sku_misin_squ_woo_pro_variable' => 'sku_misin_squ_woo_pro_variable',
				'checkbox_val'                   => $sku_missin->id,
			);
		}
		unset( $new_square_products['sku_misin_squ_woo_pro'] );

	}
	if ( ! empty( $new_square_products['sku_misin_squ_woo_pro_variable'] ) ) {
		foreach ( $new_square_products['sku_misin_squ_woo_pro_variable'] as $sku_missin ) {
			$sku_missin_inside_product[] = array(
				'woo_id'                         => null,
				'name'                           => '"' . $sku_missin->name . '" from square variations',
				'checkbox_val'                   => $sku_missin->id,
				'sku_misin_squ_woo_pro_variable' => 'sku_misin_squ_woo_pro_variable',
			);
		}
		unset( $new_square_products['sku_misin_squ_woo_pro_variable'] );
	}

	$variats_ids = array();
	if ( isset( $new_square_products['variats_ids'] ) && is_array( $new_square_products['variats_ids'] ) ) {
		$variats_ids = $new_square_products['variats_ids'];
		unset( $new_square_products['variats_ids'] );
	} elseif ( is_array( $new_square_products ) ) {
		// Fallback: build variation IDs from current product payload.
		foreach ( $new_square_products as $possible_product ) {
			if ( is_object( $possible_product ) && isset( $possible_product->variations ) && is_array( $possible_product->variations ) ) {
				foreach ( $possible_product->variations as $possible_variation ) {
					if ( isset( $possible_variation->id ) && ! empty( $possible_variation->id ) ) {
						$variats_ids[] = array(
							'id' => $possible_variation->id,
						);
					}
				}
			}
		}
	}
	if ( ! empty( $variats_ids ) ) {
		$variats_ids = array_values( array_unique( $variats_ids, SORT_REGULAR ) );
	}

	foreach ( $new_square_products as $key => $product ) {

		$target_products[ $product->id ]['action'] = 'add';
		$target_products[ $product->id ]['woo_id'] = null;
		$target_products[ $product->id ]['name']   = $product->name;
		if ( ! empty( $product->modifier_list_info ) ) {
			foreach ( $product->modifier_list_info as $key => $mod_val ) {

				$target_products[ $product->id ]['modifier_set_name'][ $key ] = $mod_val['mod_sets']['name'];

			}
		}

		// store whole returned response in session.
		$session_products[ $product->id ] = $product;

		if ( ! empty( $product->modifier_list_info ) ) {
			$kkey              = 0;
			$modifier_set_name = array();
			foreach ( $product->modifier_list_info as  $mod_val ) {
				$mod_name                   = str_replace( ' - ', ' ', $mod_val['mod_sets']['name'] );
				$modifier_set_name[ $kkey ] = $mod_name . '|' . $mod_val['modifier_list_id'] . '|' . $mod_val['version'];
				++$kkey;
			}
		}

		if ( ! empty( $product->modifier_list_info ) ) {
			// for display.
			$add_products[] = array(
				'woo_id'            => null,
				'name'              => $product->name,
				'checkbox_val'      => $product->id,
				'modifier_set_name' => $modifier_set_name,

			);
		} else {

			$add_products[] = array(
				'woo_id'       => null,
				'name'         => $product->name,
				'checkbox_val' => $product->id,

			);
		}
	}

	// construct session array.
	if ( session_status() === PHP_SESSION_NONE ) {
		woosquare_maybe_start_session();
	}
	$square_to_woo                                       = array();
	$square_to_woo['square_to_woo']['target_categories'] = $target_categories;
	$square_to_woo['square_to_woo']['target_products']   = $session_products;
	$square_to_woo['square_to_woo']['target_products']['skipped_products'] = $skipped_products;

	// Save to database instead of transient (with memory optimization)
	woo_square_save_square_to_woo( $square_to_woo, 1000 );

	$square_inventory_array = array();
	$square_inventory       = new stdClass();

	$woo_square_location_id = get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) );
	$newvariations          = array();
	if ( is_array( $variats_ids ) ) {

			$variant_ids_chunks = array_chunk( $variats_ids, 899 );
			$square_inventories = array();
		foreach ( $variant_ids_chunks as $key => $value ) {
			$square_inventories[ $key ] = $synchronizer->get_square_inventory( $value );

			foreach ( $square_inventories[ $key ] as $vari ) {

				if ( $vari->location_id === $woo_square_location_id ) {
					$newvariations[] = $vari;

				}
			}
		}

		set_transient( $woo_square_location_id . 'transient_' . __FUNCTION__, $newvariations, 300 );
	}

	$square_inventory->counts = $newvariations;

	if ( ! empty( $square_inventory->counts ) ) {
		$square_inventory_array = $synchronizer->convert_square_inventory_to_associative( $square_inventory->counts );

	}

	$category_checked = get_option( 'woo_square_listsaved_categoryChecked', false );

	set_transient( 'square_inventory', $square_inventory_array, 2400 );

	ob_start();
	include plugin_dir_path( __DIR__ ) . '../views/partials/pop-up.php';
	$data = ob_get_clean();
	echo wp_json_encode( array( 'data' => $data ) );

	die();
}

/**
 * Synchronize Square categories to WooCommerce.
 *
 * This function is responsible for synchronizing Square categories to WooCommerce. It processes Square category information,
 * updates or creates corresponding entries in the WordPress database, and maintains session data.
 *
 * @return void Outputs the result of the synchronization process.
 */
function woo_square_plugin_start_manual_square_to_woo_sync() {
	woosquare_product_sync_require_manage_woocommerce();

	$check_flag = check_sync_start_conditions();
	if ( true !== $check_flag ) {
		die( esc_html( $check_flag ) );
	}

	$square_to_woo = woo_square_get_square_to_woo();
	update_option( 'woo_square_running_sync', 'manual' );
	update_option( 'woo_square_running_sync_time', time() );

	if ( session_status() === PHP_SESSION_NONE ) {
		woosquare_maybe_start_session();
	}
	unset( $_SESSION['square_product_sync_log'] );
	unset( $_SESSION['square_product_sync_add_log'] );
	unset( $_SESSION['square_product_sync_update_log'] );
	unset( $_SESSION['square_product_delete_sync_log'] );
	unset( $_SESSION['delete_product_log_id'] );
	unset( $_SESSION['woo_product_sync_log'] );
	unset( $_SESSION['woo_product_sync_log_id'] );
	unset( $_SESSION['woo_product_delete_log'] );
	unset( $_SESSION['woo_delete_product_log_id'] );
	unset( $_SESSION['log_id'] );
	delete_transient( 'woo_product_delete_log' );
	delete_transient( 'woo_product_delete_log_id_transient' );
	delete_transient( 'woo_product_delete_log_transient' );
	delete_transient( 'woo_delete_product_log_id' );

	if ( class_exists( 'WooSquare_Utils' ) ) {
		WooSquare_Utils::delete_square_to_woo_manual_update_items_catalog();
	}

	if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
		WooSquare_Sync_Logs::clear_session_log_transients(
			array(
				'square_product_sync_log_transient',
				'square_product_sync_log_id_transient',
				'square_product_delete_sync_log_transient',
				'square_product_delete_sync_log_id_transient',
			)
		);
	} else {
		delete_transient( 'square_product_sync_log_transient' );
		delete_transient( 'square_product_sync_log_id_transient' );
	}

	if ( ! empty( $square_to_woo['square_to_woo']['target_categories']['parent_id'] ) ) {
		$square_to_woo['square_to_woo']['target_products']['parent_id'] = $square_to_woo['square_to_woo']['target_categories']['parent_id'];
	}

	echo '1';
	die();
}

/**
 * Synchronize Square products to WooCommerce.
 *
 * This function is responsible for synchronizing Square products to WooCommerce. It processes Square product information,
 * updates or creates corresponding entries in the WordPress database, and maintains session data.
 *
 * @return void Outputs the result of the synchronization process.
 */
function woo_square_plugin_sync_square_category_to_woo() {
	if ( ! isset( $_POST['ajaxnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ajaxnonce'] ) ), 'my_woosquare_ajax_nonce' ) ) {
		wp_die( esc_html( __( 'Cheatin&#8217; huh?', 'woosquare-square' ) ) );
	}
	woosquare_product_sync_require_manage_woocommerce();
	$square_product_sync_log_transientt = get_transient( 'square_product_sync_log_transient' );

	if ( empty( $square_product_sync_log_transientt ) ) {
		$arr = array();
		set_transient( 'square_product_sync_log_transient', $arr, 300 );
	}

	$square_product_sync_log_transientt = get_transient( 'square_product_sync_log_transient' );
	if ( session_status() === PHP_SESSION_NONE ) {
		woosquare_maybe_start_session();
	}

	if ( ! empty( $_POST['id'] ) ) {
		$cat_id = sanitize_text_field( wp_unslash( $_POST['id'] ) );
	}
	$square_to_woo = woo_square_get_square_to_woo();
	if ( ! isset( $square_to_woo['square_to_woo']['target_categories'][ $cat_id ] ) ) {
		die();
	}
	$action_type = $square_to_woo['square_to_woo']['target_categories'][ $cat_id ]['action'];

	$square              = new Square( get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ), get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) ), WOOSQU_PLUS_APPID );
	$square_synchronizer = new SquareToWooSynchronizer( $square );
	$result              = false;

	switch ( $action_type ) {
		case 'add':
			$category          = new stdClass();
			$category->id      = $cat_id;
			$category->name    = $square_to_woo['square_to_woo']['target_categories'][ $cat_id ]['name'];
			$category->version = $square_to_woo['square_to_woo']['target_categories'][ $cat_id ]['version'];
			$result            = $square_synchronizer->add_category_to_woo( $category );

			if ( false !== $result['status'] ) {
				$category_id = $result['id'];
				update_option( "is_square_sync_{$category_id}", 1 );
				$target_id = $result['id'];

			}

			if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
				$square_product_sync_log_transient = WooSquare_Sync_Logs::merge_sync_log_transient(
					$square_product_sync_log_transientt,
					$result['id'],
					$result['pro_status'],
					$result
				);
				set_transient( 'square_product_sync_log_transient', $square_product_sync_log_transient, 300 );
				$square_product_sync_log_id_transient = get_transient( 'square_product_sync_log_id_transient' );
				$woosquare_sync_log                   = new WooSquare_Sync_Logs();
				$log_id                               = $woosquare_sync_log->log_data_request( $square_product_sync_log_transient, $square_product_sync_log_id_transient, 'square_to_woo', 'category' );
				if ( ! empty( $log_id ) ) {
					WooSquare_Sync_Logs::save_session_log_id( 'square_product_sync_log_id_transient', $log_id );
				}
			}
			$action = Helpers::ACTION_ADD;
			break;

		case 'update':
			$category          = new stdClass();
			$category->id      = $cat_id;
			$category->name    = $square_to_woo['square_to_woo']['target_categories'][ $cat_id ]['new_name'];
			$category->version = $square_to_woo['square_to_woo']['target_categories'][ $cat_id ]['version'];
			$result            = $square_synchronizer->update_woo_category(
				$category,
				$square_to_woo['square_to_woo']['target_categories'][ $cat_id ]['woo_id']
			);
			if ( false !== $result['status'] ) {
				update_option( "is_square_sync_{$result['id']}", 1 );
			}
			if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
				$square_product_sync_log_transient = WooSquare_Sync_Logs::merge_sync_log_transient(
					$square_product_sync_log_transientt,
					$result['id'],
					$result['pro_status'],
					$result
				);
				set_transient( 'square_product_sync_log_transient', $square_product_sync_log_transient, 300 );
				$square_product_sync_log_id_transient = get_transient( 'square_product_sync_log_id_transient' );

				$woosquare_sync_log = new WooSquare_Sync_Logs();
				$log_id             = $woosquare_sync_log->log_data_request( $square_product_sync_log_transient, $square_product_sync_log_id_transient, 'square_to_woo', 'category' );
				if ( ! empty( $log_id ) ) {
						WooSquare_Sync_Logs::save_session_log_id( 'square_product_sync_log_id_transient', $log_id );
				}
			}
			$target_id = $square_to_woo['square_to_woo']['target_categories'][ $cat_id ]['woo_id'];
			$action    = Helpers::ACTION_UPDATE;
			break;
		case 'delete':
			$woo_product_delete_log_transientt = get_transient( 'woo_product_delete_log_transient' );
			if ( empty( $woo_product_delete_log_transientt ) ) {
				$arr = array();
				set_transient( 'woo_product_delete_log_transient', $arr, 300 );
			}

			$woo_product_delete_log_transientt = get_transient( 'woo_product_delete_log_transient' );
			$category                          = new stdClass();
			$category->id                      = $cat_id;
			$category->name                    = $square_to_woo['square_to_woo']['target_categories'][ $cat_id ]['new_name'];
			$result                            = $square_synchronizer->delete_woo_category( $category );

			$woo_category_id = isset( $_SESSION['square_to_woo']['target_categories'][ $cat_id ]['woo_id'] ) ? sanitize_text_field( wp_unslash( $_SESSION['square_to_woo']['target_categories'][ $cat_id ]['woo_id'] ) ) : '';
			if ( false !== $result['status'] ) {
				$delt_pro_array = array(
					'name'    => $category->name,
					'status'  => 'deleted',
					'item'    => 'category',
					'message' => __( 'Successfully Deleted', 'woosquare' ),
				);
				if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
					$woo_product_delete_log_transient[ $woo_category_id ]['delete'] = $delt_pro_array;
					$woo_product_delete_log_transient                               = array_merge( $woo_product_delete_log_transientt, $woo_product_delete_log_transient );
					set_transient( 'woo_product_delete_log_transient', $woo_product_delete_log_transient, 300 );
					$woo_delete_product_log_id_transient = get_transient( 'woo_delete_product_log_id_transient' );
					if ( WooSquare_Sync_Logs::should_write_sync_log() ) {
						$woosquare_sync_log = new WooSquare_Sync_Logs();

						$log_id = $woosquare_sync_log->delete_product_log_data_request( $woo_product_delete_log_transient, $woo_delete_product_log_id_transient, 'category', 'square_to_woo' );
						if ( ! empty( $log_id ) ) {
								set_transient( 'woo_delete_product_log_id_transient', $log_id, 300 );
						}
					}
				}
			}
			$target_id = $woo_category_id;
			$action    = Helpers::ACTION_UPDATE;
			break;
	}

	echo esc_html( $result['status'] );
	die();
}

/**
 * Synchronize Square products to WooCommerce.
 *
 * This function is responsible for synchronizing Square products to WooCommerce. It processes Square product information,
 * updates or creates corresponding entries in the WordPress database, and maintains session data.
 *
 * @return void Outputs the result of the synchronization process.
 */
function woo_square_plugin_sync_square_product_to_woo() {
	if ( ! isset( $_POST['ajaxnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ajaxnonce'] ) ), 'my_woosquare_ajax_nonce' ) ) {
		wp_die( esc_html( __( 'Cheatin&#8217; huh?', 'woosquare-square' ) ) );
	}
	woosquare_product_sync_require_manage_woocommerce();
	global $wpdb;
	if ( session_status() === PHP_SESSION_NONE ) {
		woosquare_maybe_start_session();
	}
	$result = false;  // default value for returned response.

	if ( ! empty( $_POST['id'] ) ) {
		$prod_square_id = sanitize_text_field( wp_unslash( $_POST['id'] ) );
	}

	$square_to_woo = woo_square_get_square_to_woo();

	if ( ! strcmp( $prod_square_id, 'modifier_set_end' ) ) {
		if ( ! empty( $_SESSION['session_key_count'] ) && ! empty( $_SESSION['modifier_name_array'] ) && ! empty( $_SESSION['product_loop_id'] ) ) {
			$session_product_loop_id     = isset( $_SESSION['product_loop_id'] ) ? sanitize_text_field( wp_unslash( $_SESSION['product_loop_id'] ) ) : '';
			$session_modifier_name_array = isset( $_SESSION['modifier_name_array'] ) && is_array( $_SESSION['modifier_name_array'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_SESSION['modifier_name_array'] ) )
			: array();

			update_post_meta( $session_product_loop_id, 'product_modifier_group_name', $session_modifier_name_array );
		}
		unset( $_SESSION['modifier_name_array'] );
		unset( $_SESSION['session_key_count'] );
		unset( $_SESSION['product_loop_id'] );
		echo '1';
		die();
	}

	if ( strcmp( $prod_square_id, 'modifier_set_end' ) ) {

		if ( ! strcmp( $prod_square_id, 'update_products' ) ) {
			$square = new Square( get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ), get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) ), WOOSQU_PLUS_APPID );

			$synchronizer = new SquareToWooSynchronizer( $square );
			$square_items = $synchronizer->get_square_items();

			// get all woocommerce products.
			$meta_query = 'meta_query';
			$args       = array(
				'post_type'      => 'product',
				'posts_per_page' => -1,
				$meta_query      => array(
					array(
						'key'     => 'square_id', // Only get products that have a Square ID (synced products).
						'compare' => 'EXISTS',
					),
				),
			);

			// delete those product which is not exist square but exist in woocommerce.....
			$woocommerce_products = get_posts( $args );

			if ( $woocommerce_products ) {
				foreach ( $woocommerce_products as $product ) {

					$square_id = get_post_meta( $product->ID, 'square_id', true );
					if ( session_status() === PHP_SESSION_NONE ) {
						woosquare_maybe_start_session();
					}
					$_SESSION['productid'] = $product->ID;
					if ( ! empty( $square_items->modifier_list_info ) ) {
						woo_square_plugin_sync_square_modifier_to_woo( $product->ID, $square_items );
					}
					if ( ! empty( $square_id ) && ! empty( $square_items ) ) {

						$product->existinsquare = false;
						foreach ( $square_items as $square_item ) {
							if ( $square_id === $square_item->id ) {
									$product->existinsquare = true;
							}
						}
						if ( ! $product->existinsquare ) {
							if ( ! get_option( 'disable_auto_delete' ) ) {
								$square_product_delete_sync_log_transientt = get_transient( 'square_product_delete_sync_log_transient' );
								if ( empty( $square_product_delete_sync_log_transientt ) ) {
									$arr = array();
									set_transient( 'square_product_delete_sync_log_transient', $arr, 300 );
								}

								$square_product_delete_sync_log_transientt = get_transient( 'square_product_delete_sync_log_transient' );
								$delt_pro                                  = wc_get_product( $product->ID );
								$sku                                       = $delt_pro->get_sku();
								if ( isset( $delt_pro ) && 'variable' === $delt_pro->get_type() ) {
									$product_variation_skus = '';
									$variations             = $delt_pro->get_available_variations();
									$variations_id          = wp_list_pluck( $variations, 'variation_id' );
									foreach ( $variations_id as $var_id ) {
										$product_var             = wc_get_product( $var_id );
										$product_variation_skus .= $product_var->get_sku() . ', ';
									}
									$sku = $product_variation_skus;
								}
								$delt_pro_array = array(
									'name'    => $delt_pro->get_name(),
									'sku'     => $sku,
									'status'  => 'deleted',
									'message' => __( 'Successfully Deleted', 'woosquare' ),
								);
								wp_delete_post( $product->ID, true );

								if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
									$square_product_delete_sync_log_transient[ $product->ID ]['delete'] = $delt_pro_array;
									$square_product_delete_sync_log_transient                           = array_merge( $square_product_delete_sync_log_transientt, $square_product_delete_sync_log_transient );
									set_transient( 'square_product_delete_sync_log_transient', $square_product_delete_sync_log_transient, 300 );
									$square_product_delete_sync_log_id_transient = get_transient( 'square_product_delete_sync_log_id_transient' );
									$woosquare_sync_log                          = new WooSquare_Sync_Logs();
									$log_id                                      = $woosquare_sync_log->delete_product_log_data_request( $square_product_delete_sync_log_transient, $square_product_delete_sync_log_id_transient, 'product', 'square_to_woo' );
									if ( ! empty( $log_id ) ) {
										set_transient( 'square_product_delete_sync_log_id_transient', $log_id, 300 );
									}
								}
							}
						}
					}
				}
			}

			// delete those modifiers which is not exist square but exist in woocommerce.....

			if ( ! get_option( 'disable_auto_delete' ) ) {
				$woo_square_location_id           = get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) );
				$token                            = get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) );
				$woocommerce_square_plus_settings = get_option( 'woocommerce_square_plus' . get_transient( 'is_sandbox' ) . '_settings' );

				$url             = 'https://connect.squareup' . get_transient( 'is_sandbox' ) . '.com/v2/catalog/list';
				$headers         = array(
					'Authorization' => 'Bearer ' . $token, // Use verbose mode in cURL to determine the format you want for this header.
					'Content-Type'  => 'application/json',
					'types'         => 'MODIFIER_LIST',
				);
				$response        = array();
				$method          = 'GET';
				$args            = array( 'types' => 'MODIFIER_LIST' );
				$response        = $square->wp_remote_woosquare( $url, $args, $method, $headers, $response );
				$modifier_object = json_decode( $response['body'], true );
				foreach ( $modifier_object as $square_mods ) {
					$mod_ids[] = $square_mods['id'];
				}
				$get_results           = 'get_results';
				$woocommerce_modifiers = $wpdb->$get_results( 'SELECT * FROM ' . $wpdb->prefix . 'woosquare_modifier' );
				if ( ! empty( $woocommerce_modifiers ) ) {
					foreach ( $woocommerce_modifiers as $woo_mod ) {

						if ( ! empty( $mod_ids ) ) {
							if ( ! in_array( $woo_mod->modifier_set_unique_id, $mod_ids, true ) ) {
								$terms = get_terms(
									array(
										'taxonomy'   => 'pm_' . $woo_mod->modifier_slug . '_' . $woo_mod->modifier_id,
										'hide_empty' => false,
									)
								);

								foreach ( $terms as $term ) {
												wp_delete_term( $term->term_id, 'pm_' . $woo_mod->modifier_slug . '_' . $woo_mod->modifier_id );
								}
								$get_results = 'get_results';
								$wpdb->$get_results( 'DELETE FROM ' . $wpdb->prefix . "woosquare_modifier WHERE modifier_slug = '$woo_mod->modifier_slug'" );
							}
						}
					}
				}
			}

			if ( $square_items ) {
				global $wpdb;

				// Fetch WooCommerce products that are already synced with Square.
				$meta_query           = 'meta_query';
				$args                 = array(
					'post_type'      => 'product',
					'posts_per_page' => -1,
					$meta_query      => array(
						array(
							'key'     => 'square_id', // Ensures only synced products are considered.
							'compare' => 'EXISTS',
						),
					),
				);
				$get_posts            = 'get_posts';
				$woocommerce_products = $get_posts( $args );
				$existing_square_ids  = array();

				if ( $woocommerce_products ) {
					foreach ( $woocommerce_products as $product ) {
						$square_id = get_post_meta( $product->ID, 'square_id', true );
						if ( ! empty( $square_id ) ) {
							$existing_square_ids[ $square_id ] = $product->ID; // Store mapped IDs.
						}
					}
				}

				// Filter Square items to keep only the ones that exist in WooCommerce.
				$filtered_square_items = array();
				foreach ( $square_items as $square_item ) {
					if ( isset( $square_item->id ) && array_key_exists( $square_item->id, $existing_square_ids ) ) {
						$filtered_square_items[] = $square_item; // Add only existing products.
					}
				}

				// Add inventory data to filtered Square items.
				$keys                                   = array_keys( $filtered_square_items );
				$last_key                               = array_pop( $keys );
				$filtered_square_items[ $last_key + 1 ] = get_transient( 'square_inventory' );

				$new_modifier              = array();
				$new_categories            = array();
				$popup_selected_categories = get_transient( 'selected_sync_categories' );

				foreach ( $filtered_square_items as $key => $val ) {
					if ( isset( $val->id ) ) {
						if ( isset( $popup_selected_categories ) && ! empty( $popup_selected_categories ) ) {
							foreach ( $popup_selected_categories as $selected_category ) {
								if ( isset( $val->category->id ) && $val->category->id === $selected_category ) {
									array_push( $new_modifier, $val );
								}
							}
						} else {
							array_push( $new_modifier, $val );
						}
					} else {
						$new_categories = $val;
					}
				}

				$new_format  = array( $new_categories );
				$after_merge = array_merge( $new_modifier, $new_format );

				// CHECK FOR SKU MISSING ITEM SKIP FROM POPUP.
				$newarr = array();
				foreach ( $after_merge as $key => $variable ) {
					if ( is_object( $variable ) && isset( $variable->variations ) && is_array( $variable->variations ) ) {
						foreach ( $variable->variations as $variants ) {
							if ( ! property_exists( $variants, 'sku' ) ) {
								unset( $after_merge[ $key ] );
							}
						}
					}
					if ( ! empty( $after_merge[ $key ] ) ) {
						$newarr[] = $after_merge[ $key ];
					}
				}

				if ( class_exists( 'WooSquare_Utils' ) ) {
					WooSquare_Utils::store_square_to_woo_manual_update_items_catalog( $newarr );
				}

				echo wp_json_encode( $newarr );
				die();
			}
		}

		if ( ! strpos( $prod_square_id, 'modifier' ) ) {

			// add product action.
			$square_product_sync_log_transientt = get_transient( 'square_product_sync_log_transient' );

			if ( empty( $square_product_sync_log_transientt ) ) {
				$arr = array();
				set_transient( 'square_product_sync_log_transient', $arr, 300 );
			}

			$square_product_sync_log_transientt = get_transient( 'square_product_sync_log_transient' );

			if ( ! isset( $square_to_woo['square_to_woo']['target_products'][ $prod_square_id ] ) ) {
				die();
			}

			$square              = new Square( get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ), get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) ), WOOSQU_PLUS_APPID );
			$square_synchronizer = new SquareToWooSynchronizer( $square );

			if ( count( $square_to_woo['square_to_woo']['target_products'][ $prod_square_id ]->variations ) <= 1 ) {  // simple product.
				$id = $square_synchronizer->insert_simple_product_to_woo( $square_to_woo['square_to_woo']['target_products'][ $prod_square_id ], get_transient( 'square_inventory' ) );
			} else {
				$id = $square_synchronizer->insert_variable_product_to_woo( $square_to_woo['square_to_woo']['target_products'][ $prod_square_id ], get_transient( 'square_inventory' ) );
			}

			$action = Helpers::ACTION_ADD;
			$result = ( false !== $id['id'] ) ? Helpers::TARGET_STATUS_SUCCESS : Helpers::TARGET_STATUS_FAILURE;

			if ( ! empty( $id['id'] ) && is_numeric( $id['id'] ) ) {
				update_post_meta( $id['id'], 'is_square_sync', 1 );
			}
			if ( session_status() === PHP_SESSION_NONE ) {
				woosquare_maybe_start_session();
			}
			if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
				$square_product_sync_log_transient = WooSquare_Sync_Logs::merge_sync_log_transient(
					$square_product_sync_log_transientt,
					$id['id'],
					$id['pro_status'],
					$id
				);
				set_transient( 'square_product_sync_log_transient', $square_product_sync_log_transient, 300 );
				$square_product_sync_log_id_transient = get_transient( 'square_product_sync_log_id_transient' );
				$woosquare_sync_log                   = new WooSquare_Sync_Logs();
				$log_id                               = $woosquare_sync_log->log_data_request( $square_product_sync_log_transient, $square_product_sync_log_id_transient, 'square_to_woo', 'product' );
				if ( ! empty( $log_id ) ) {
					WooSquare_Sync_Logs::save_session_log_id( 'square_product_sync_log_id_transient', $log_id );
				}
			}
			$_SESSION['productid']       = $id['id'];
			$_SESSION['product_loop_id'] = $id['id'];

		} else {

			if ( session_status() === PHP_SESSION_NONE ) {
				woosquare_maybe_start_session();
			}
			$current_product_id = isset( $_SESSION['productid'] ) ? sanitize_text_field( wp_unslash( $_SESSION['productid'] ) ) : '';
			if ( ! empty( $current_product_id ) && ! empty( $prod_square_id ) ) {
				$id                          = woo_square_plugin_sync_square_modifier_to_woo( $current_product_id, $prod_square_id );
				$_SESSION['product_loop_id'] = $current_product_id;
			}

			$action = Helpers::ACTION_ADD;
			$result = '1';

		}
	}

	echo esc_html( $result );
	die();
}

/**
 * Synchronize Square modifiers to WooCommerce.
 *
 * This function is responsible for synchronizing Square modifiers to WooCommerce. It processes the Square modifiers
 * information, updates or creates corresponding entries in the WordPress database, and maintains session data.
 *
 * @param int    $current_product_id The ID of the current product.
 * @param object $prod_square_id     The Square product ID containing modifier information.
 *
 * @return bool Returns true after successfully synchronizing Square modifiers to WooCommerce.
 */
function woo_square_plugin_sync_square_modifier_to_woo( $current_product_id, $prod_square_id ) {

	global $wpdb;

	// FIX: Extract product ID if it's an array
	if ( is_array( $current_product_id ) ) {
		$current_product_id = isset( $current_product_id['id'] ) ? $current_product_id['id'] : ( isset( $current_product_id[0] ) ? $current_product_id[0] : 0 );
	}
	
	// Update Modifier.
	
	// FIX: Initialize session if needed, but use product-specific array
	if ( session_status() === PHP_SESSION_NONE ) {
		woosquare_maybe_start_session();
	}

	// FIX: Reset modifier array for each product to avoid contamination
	$modifier_update = array();
	$kkey            = 0;

	$get_row = 'get_row'; 
	$prepare = 'prepare';
	$get_var = 'get_var';
	$queryy  = 'query';
	if ( isset( $prod_square_id->modifier_list_info ) ) {

		if ( count( $prod_square_id->modifier_list_info ) >= 1 ) {

			foreach ( $prod_square_id->modifier_list_info as $key => $mod ) {

				if ( gettype( $mod ) === 'array' ) {
					$mod = json_decode( wp_json_encode( $mod ) );
				}

				// FIX: Check enabled status - handle boolean true, integer 1, or string "1"
				$is_enabled = ! empty( $mod->enabled ) && ( 1 === (int) $mod->enabled || true === $mod->enabled || '1' === (string) $mod->enabled );
				
				if ( ! empty( $mod ) && $is_enabled ) {

					$mod_set_name = function_exists( 'woosquare_resolve_square_modifier_set_name' )
						? woosquare_resolve_square_modifier_set_name( $mod, $wpdb )
						: '';
					if ( '' === $mod_set_name ) {
						continue;
					}
					$mod_version    = function_exists( 'woosquare_square_modifier_list_version' )
						? woosquare_square_modifier_list_version( $mod )
						: 0;
					$modifiers_data = null;
					if ( ! empty( $mod->mod_sets ) && isset( $mod->mod_sets->modifiers ) ) {
						$modifiers_data = $mod->mod_sets->modifiers;
					}

					$rowcount = $wpdb->$get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . "woosquare_modifier WHERE modifier_set_unique_id = '$mod->modifier_list_id '" );

					$modifier_public = '0';
					$modifier_option = '0';
					if ( ( $rowcount < 1 ) ) {
						$mod_name = $mod_set_name;

						$modifier = array(
							'modifier_set_name'      => $mod_set_name,
							'modifier_slug'          => $mod_set_name,
							'modifier_public'        => $modifier_public,
							'modifier_option'        => $modifier_option,
							'modifier_set_unique_id' => $mod->modifier_list_id,
							'modifier_version'       => $mod_version,
						);
						$insert   = 'insert';
						$wpdb->$insert( $wpdb->prefix . 'woosquare_modifier', $modifier );

						$lastid  = $wpdb->insert_id;
						$methode = 'inserted';

						// FIX: Pass modifiers data to store on_by_default
						woo_square_plugin_sync_square_modifier_child_to_woo( $lastid, $mod_set_name, $mod->modifier_list_id, $methode, $mod_set_name, $current_product_id, $modifiers_data );
						$mod_name = str_replace( ' ', '-', strtolower( $mod_set_name ) );

						// FIX: Remove session usage, use local array only
						$modifier_update[ $kkey ] = 'pm_' . $mod_name . '_' . $lastid;
						++$kkey;

					} elseif ( $rowcount >= 1 ) {
						$modifer_change = $wpdb->$get_row( 'SELECT modifier_set_name,modifier_version  FROM ' . $wpdb->prefix . "woosquare_modifier WHERE modifier_set_unique_id = '$mod->modifier_list_id ' " );

						$mod_name = $mod_set_name;

						if ( is_object( $modifer_change ) && $mod_name !== $modifer_change->modifier_set_name ) {
							$query      = 'UPDATE ' . $wpdb->prefix . 'woosquare_modifier SET modifier_set_name = %s, modifier_version = %d WHERE modifier_set_unique_id = %d';
							$parameters = array( $mod_name, $mod_version, $mod->modifier_list_id );
							$wpdb->$queryy( $wpdb->$prepare( $query, $parameters ) );
						}

						$modifer_id = $wpdb->$get_row( 'SELECT modifier_id,modifier_slug FROM ' . $wpdb->prefix . "woosquare_modifier WHERE modifier_set_unique_id = '$mod->modifier_list_id' " );
						if ( ! is_object( $modifer_id ) || empty( $modifer_id->modifier_id ) ) {
							continue;
						}

						$methode = 'insert_updated';

						// FIX: Pass modifiers data to store on_by_default
						woo_square_plugin_sync_square_modifier_child_to_woo( $modifer_id->modifier_id, $mod_name, $mod->modifier_list_id, $methode, $modifer_id->modifier_slug, $current_product_id, $modifiers_data );

						// FIX: Use Square modifier name instead of database slug to ensure correct modifier is saved
						$mod_name_from_square = str_replace( ' ', '-', strtolower( $mod_set_name ) );

						// FIX: Remove session usage, use local array only
						$modifier_update[ $kkey ] = 'pm_' . $mod_name_from_square . '_' . $modifer_id->modifier_id;
						++$kkey;
					}
				}
			}
			
			// FIX: Update product meta with only this product's modifiers (outside the loop)
			if ( ! empty( $modifier_update ) ) {
				// FIX: Ensure product ID is integer before saving
				$product_id_to_save = is_numeric( $current_product_id ) ? (int) $current_product_id : 0;
				if ( $product_id_to_save > 0 ) {
					update_post_meta( $product_id_to_save, 'product_modifier_group_name', $modifier_update );
				}
			}
		}
	} else {
		// Create Modifier.

		$modifier_name = explode( '_', $prod_square_id );

		$modifier_set_name = str_replace( '-', ' ', $modifier_name[0] );
		$modifier_set_id   = $modifier_name[1];

		if ( ! empty( $modifier_set_name ) && ! empty( $modifier_set_id ) ) {

			$rowcount        = $wpdb->$get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . "woosquare_modifier WHERE modifier_set_unique_id = '$modifier_set_id' " );
			$modifier_public = '0';
			$modifier_option = '0';

			if ( ( $rowcount < 1 ) ) {

				$modifier = array(
					'modifier_set_name'      => $modifier_set_name,
					'modifier_slug'          => $modifier_set_name,
					'modifier_public'        => $modifier_public,
					'modifier_option'        => $modifier_option,
					'modifier_set_unique_id' => $modifier_set_id,
					'modifier_version'       => $modifier_name[2],
				);
				$insert   = 'insert';
				$wpdb->$insert( $wpdb->prefix . 'woosquare_modifier', $modifier );
				$lastid  = $wpdb->insert_id;
				$methode = 'inserted';

				woo_square_plugin_sync_square_modifier_child_to_woo( $lastid, $modifier_set_name, $modifier_set_id, $methode, $modifier_set_name, $current_product_id, null );
				// FIX: Remove session usage
				$modifier_update[] = 'pm_' . str_replace( ' ', '-', strtolower( $modifier_set_name ) ) . '_' . $lastid;
			} elseif ( $rowcount >= 1 ) {

				$modifer_change = $wpdb->$get_row( 'SELECT modifier_set_name,modifier_version FROM ' . $wpdb->prefix . "woosquare_modifier WHERE modifier_set_unique_id = '$modifier_set_id' " );
				if ( $modifier_set_name !== $modifer_change->modifier_set_name ) {
					$query      = 'UPDATE ' . $wpdb->prefix . 'woosquare_modifier SET modifier_set_name=%s, modifier_version=%d WHERE modifier_set_unique_id=%d';
					$parameters = array( $modifier_set_name, $modifier_name[2], $modifier_set_id );
					$wpdb->$queryy( $wpdb->$prepare( $query, $parameters ) );
				}
				$modifer_id = $wpdb->$get_row( 'SELECT modifier_id,modifier_slug FROM ' . $wpdb->prefix . "woosquare_modifier WHERE modifier_set_unique_id = '$modifier_set_id' " );

				$methode = 'insert_updated';
				woo_square_plugin_sync_square_modifier_child_to_woo( $modifer_id->modifier_id, $modifier_set_name, $modifier_set_id, $methode, $modifer_id->modifier_slug, $current_product_id, null );
				// FIX: Remove session usage
				$modifier_update[] = 'pm_' . str_replace( ' ', '-', strtolower( $modifer_id->modifier_slug ) ) . '_' . $modifer_id->modifier_id;
			}
			
			// FIX: Update product meta
			if ( ! empty( $modifier_update ) ) {
				update_post_meta( $current_product_id, 'product_modifier_group_name', $modifier_update );
			}
		}
	}

	wp_schedule_single_event( time(), 'woocommerce_flush_rewrite_rules' );
	delete_transient( 'wsm_modifier' );
	WC_Cache_Helper::invalidate_cache_group( 'woosquare-modifier' );

	return true;
}

/**
 * Syncs a Square modifier child to WooCommerce.
 *
 * @param int    $lastid     The ID of the last synchronized Square modifier.
 * @param string $modifier_set_name The name of the Square modifier set.
 * @param int    $modifier_set_id The ID of the Square modifier set.
 * @param string $methode        The sync method (insert, update, or delete).
 * @param string $modifier_slug   The slug of the Square modifier.
 *
 * @return bool True if the sync was successful, false otherwise.
 */
function woo_square_plugin_sync_square_modifier_child_to_woo( $lastid, $modifier_set_name, $modifier_set_id, $methode, $modifier_slug, $product_id = null, $square_modifiers_data = null ) {

	$modifier_set_name = (string) $modifier_set_name;
	if ( '' === $modifier_set_name || empty( $modifier_set_id ) || empty( $lastid ) ) {
		return false;
	}

	$square          = new Square( get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ), get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) ), WOOSQU_PLUS_APPID );
	$synchronizer    = new SquareToWooSynchronizer( $square );
	$square_modifier = $synchronizer->get_square_modifier();

	if ( ! empty( $square_modifier ) ) {
		if ( 'inserted' === $methode ) {

			foreach ( $square_modifier as $key => $modifier ) {

				// Condition check   ID come from same.
				if ( 'MODIFIER_LIST' === $modifier['type'] && $modifier_set_id === $modifier['id'] ) {

					$modifiers = array();
					if ( ! empty( $modifier['modifier_list_data']['modifiers'] ) && is_array( $modifier['modifier_list_data']['modifiers'] ) ) {
						$modifiers = $modifier['modifier_list_data']['modifiers'];
					}
					$modifier_set_ordinal = isset( $modifier['modifier_list_data']['ordinal'] ) ? $modifier['modifier_list_data']['ordinal'] : '';

					foreach ( $modifiers as $mod ) {

						if ( empty( $mod['modifier_data']['name'] ) || empty( $mod['id'] ) ) {
							continue;
						}

							$texonomy = 'pm_' . strtolower( str_replace( ' ', '-', $modifier_set_name ) ) . '_' . ( $lastid );

							$parent_term = term_exists( $modifier_set_name, $texonomy ); // array is returned if taxonomy is given.

							register_taxonomy( $texonomy, 'product', array( 'hierarchical' => false ) );
							$term = wp_insert_term(
								$mod['modifier_data']['name'], // the term.
								$texonomy,
								array(
									'description' => $mod['id'],
								)
							);
						if ( is_wp_error( $term ) || empty( $term['term_id'] ) ) {
							continue;
						}
							$amount  = isset( $mod['modifier_data']['price_money']['amount'] ) ? ( $mod['modifier_data']['price_money']['amount'] / 100 ) : 0;
							$ordinal = isset( $mod['modifier_data']['ordinal'] ) ? $mod['modifier_data']['ordinal'] : '';
							update_term_meta( $term['term_id'], 'term_meta_price', sanitize_text_field( $amount ) );
							update_term_meta( $term['term_id'], 'term_meta_version', sanitize_text_field( $mod['version'] ) );
							update_term_meta( $term['term_id'], 'term_meta_ordinal', sanitize_text_field( $ordinal ) );

							update_term_meta( $term['term_id'], 'term_meta_set_name_ordinal', sanitize_text_field( $modifier_set_ordinal ) );
							
							// FIX: Store on_by_default from Square data
							$on_by_default = false;
						if ( ! empty( $square_modifiers_data ) && is_array( $square_modifiers_data ) ) {
							foreach ( $square_modifiers_data as $sq_mod ) {
								if ( isset( $sq_mod->modifier_data->id ) && $sq_mod->modifier_data->id === $mod['id'] ) {
									$on_by_default = isset( $sq_mod->modifier_data->on_by_default ) ? (bool) $sq_mod->modifier_data->on_by_default : false;
									break;
								}
							}
						}
							// Also check in the API response if not found in passed data
						if ( ! $on_by_default && isset( $mod['modifier_data']['on_by_default'] ) ) {
							$on_by_default = (bool) $mod['modifier_data']['on_by_default'];
						}
							update_term_meta( $term['term_id'], 'term_meta_on_by_default', $on_by_default ? '1' : '0' );

					}
				}
			}
		} elseif ( 'insert_updated' === $methode ) {

			global $wpdb;

			$texonomy    = 'pm_' . strtolower( str_replace( ' ', '-', $modifier_slug ) ) . '_' . ( $lastid );
			$get_results = 'get_results';
			$term_query  = $wpdb->$get_results( ( 'SELECT term_id FROM ' . $wpdb->prefix . "term_taxonomy WHERE taxonomy = '$texonomy'" ) );

			if ( ! empty( $term_query ) ) {
				foreach ( $term_query as $term ) {
					$old_object = get_term_by( 'id', $term->term_id, $texonomy );
					$old_term   = get_term( 'id', $term->term_id, $texonomy );

					foreach ( $square_modifier as $key => $modifier ) {

						if ( 'MODIFIER_LIST' === $modifier['type'] && $modifier_set_id === $modifier['id'] ) {

							foreach ( $modifier['modifier_list_data'] as $key => $modex ) {
								if ( isset( $modex ) && is_array( $modex ) ) {
									foreach ( $modex as $mod ) {

										$mod_str = strtolower( str_replace( ' ', '-', $mod['modifier_data']['name'] ) );

										if ( isset( $modifier['modifier_list_data']['ordinal'] ) ) {
												$modifier_set_ordinal = $modifier['modifier_list_data']['ordinal'];
										}

										if ( isset( $old_object ) && isset( $old_object->description ) && $mod['id'] === $old_object->description ) {

											register_taxonomy( $texonomy, 'product', array( 'hierarchical' => false ) );

											$args = array(
												'name' => $mod['modifier_data']['name'],
												'description' => $mod['id'],
											);

											$term = wp_update_term(
												$old_object->term_id,
												$texonomy,
												$args
											);

													$amount  = ( $mod['modifier_data']['price_money']['amount'] / 100 );
													$ordinal = ( $mod['modifier_data']['ordinal'] );

													$old_amount               = get_term_meta( $old_object->term_id, 'term_meta_price', true );
													$old_ordinal              = get_term_meta( $old_object->term_id, 'term_meta_ordinal', true );
													$old_modifier_set_ordinal = get_term_meta( $modifier['id'], 'term_meta_set_name_ordinal', true );
													$old_version              = get_term_meta( $old_object->term_id, 'term_meta_version', true );

											if ( $old_amount !== $amount ) {
												update_term_meta( $old_object->term_id, 'term_meta_price', sanitize_text_field( $amount ) );
											}

											if ( $old_ordinal !== $ordinal ) {
												update_term_meta( $old_object->term_id, 'term_meta_ordinal', sanitize_text_field( $ordinal ) );
											}

											update_term_meta( $old_object->term_id, 'term_meta_set_name_ordinal', sanitize_text_field( $modifier_set_ordinal ) );

											if ( $old_version !== $mod['version'] ) {
												update_term_meta( $old_object->term_id, 'term_meta_version', sanitize_text_field( $mod['version'] ) );
											}
											
											// FIX: Update on_by_default
											$on_by_default = false;
											if ( ! empty( $square_modifiers_data ) && is_array( $square_modifiers_data ) ) {
												foreach ( $square_modifiers_data as $sq_mod ) {
													if ( isset( $sq_mod->modifier_data->id ) && $sq_mod->modifier_data->id === $mod['id'] ) {
														$on_by_default = isset( $sq_mod->modifier_data->on_by_default ) ? (bool) $sq_mod->modifier_data->on_by_default : false;
														break;
													}
												}
											}
											if ( ! $on_by_default && isset( $mod['modifier_data']['on_by_default'] ) ) {
												$on_by_default = (bool) $mod['modifier_data']['on_by_default'];
											}
											update_term_meta( $old_object->term_id, 'term_meta_on_by_default', $on_by_default ? '1' : '0' );
										} else {

											$mod_id         = $mod['id'];
											$get_var        = 'get_var';
											$rowcount_child = $wpdb->$get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . "term_taxonomy WHERE description = '$mod_id' " );
											if ( $rowcount_child < 1 ) {

												register_taxonomy( $texonomy, 'product', array( 'hierarchical' => false ) );
												$term = wp_insert_term(
													$mod['modifier_data']['name'], // the term.
													$texonomy,
													array(
														'description' => $mod['id'],
													)
												);

												if ( ! $term->errors ) {
													$amount  = $mod['modifier_data']['price_money']['amount'] / 100;
													$ordinal = $mod['modifier_data']['ordinal'];
													update_term_meta( $term['term_id'], 'term_meta_price', sanitize_text_field( $amount ) );
													update_term_meta( $term['term_id'], 'term_meta_ordinal', sanitize_text_field( $ordinal ) );

													update_term_meta( $term['term_id'], 'term_meta_set_name_ordinal', sanitize_text_field( $modifier_set_ordinal ) );
													update_term_meta( $term['term_id'], 'term_meta_version', sanitize_text_field( $mod['version'] ) );

													// FIX: Store on_by_default for new terms
													$on_by_default = false;
													if ( ! empty( $square_modifiers_data ) && is_array( $square_modifiers_data ) ) {
														foreach ( $square_modifiers_data as $sq_mod ) {
															if ( isset( $sq_mod->modifier_data->id ) && $sq_mod->modifier_data->id === $mod['id'] ) {
																$on_by_default = isset( $sq_mod->modifier_data->on_by_default ) ? (bool) $sq_mod->modifier_data->on_by_default : false;
																break;
															}
														}
													}
													if ( ! $on_by_default && isset( $mod['modifier_data']['on_by_default'] ) ) {
														$on_by_default = (bool) $mod['modifier_data']['on_by_default'];
													}
													update_term_meta( $term['term_id'], 'term_meta_on_by_default', $on_by_default ? '1' : '0' );

												}
											}
										}
									}
								}
							}
						}
					} //insert if not exist.

				}
			}
		}

		return true;

	}
}

/**
 * Update the action for synchronizing Square items to WooCommerce.
 *
 * This function is responsible for updating the action for synchronizing Square items to WooCommerce.
 * It receives JSON data representing the items to import and their session targets. It processes
 * the items, checks if they are new or skipped products, and adds them to WooCommerce if needed.
 * Additionally, it updates relevant metadata and status.
 */
function update_square_to_woo_action() {
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'my_woosquare_ajax_nonce' ) ) {
		wp_die( esc_html( __( 'Cheatin&#8217; huh?', 'woosquare' ) ) );
	}
	// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce core capability.
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html( __( 'Cheatin&#8217; huh?', 'woosquare' ) ) );
	}

	$woo_product_sync_log_transientt = get_transient( 'woo_product_sync_log_transient' );
	if ( empty( $woo_product_sync_log_transientt ) ) {
		$arr = array();
		set_transient( 'woo_product_sync_log_transient', $arr, 300 );
	}

	$woo_product_sync_log_transientt = get_transient( 'woo_product_sync_log_transient' );
	if ( session_status() === PHP_SESSION_NONE ) {
		woosquare_maybe_start_session();
	}
	$json_items      = null;
	$session_targets = array();
	$item_source     = '';
	$square_item_id  = '';

	if ( ! empty( $_POST['square_item_id'] ) && class_exists( 'WooSquare_Utils' ) ) {
		$square_item_id = sanitize_text_field( wp_unslash( $_POST['square_item_id'] ) );
		$json_items     = WooSquare_Utils::get_square_to_woo_manual_update_item( $square_item_id );
		$item_source    = 'transient_catalog';
	} elseif ( ! empty( $_POST['import_js_item'] ) ) {
		// Legacy: full JSON in POST (may fail on hosts that truncate large form bodies).
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON must preserve HTML in product descriptions.
		$raw_import  = wp_unslash( $_POST['import_js_item'] );
		$json_items  = class_exists( 'WooSquare_Utils' )
			? WooSquare_Utils::decode_product_sync_json_object( $_POST['import_js_item'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: json_decode( $raw_import );
		$item_source = 'post_json';
	}

	if ( ! empty( $_POST['session_targets'] ) ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON structure must not strip HTML from nested product data.
		$session_targets = class_exists( 'WooSquare_Utils' )
			? WooSquare_Utils::decode_product_sync_json_array( $_POST['session_targets'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: json_decode( wp_unslash( $_POST['session_targets'] ), true );
		if ( ! is_array( $session_targets ) ) {
			$session_targets = array();
		}
	}
	$square       = new Square( get_option( 'woo_square_access_token' . get_transient( 'is_sandbox' ) ), get_option( 'woo_square_location_id' . get_transient( 'is_sandbox' ) ), WOOSQU_PLUS_APPID );
	$synchronizer = new SquareToWooSynchronizer( $square );

	// WP-1250: if manual-update catalog was cleared early, resolve item from Square list cache/API shape.
	if ( ! is_object( $json_items ) && '' !== $square_item_id && 'transient_catalog' === $item_source ) {
		$square_items_list = $synchronizer->get_square_items();
		if ( is_array( $square_items_list ) ) {
			foreach ( $square_items_list as $candidate ) {
				if ( is_object( $candidate ) && ! empty( $candidate->id ) && (string) $candidate->id === $square_item_id ) {
					$json_items = $candidate;
					break;
				}
			}
		}
	}

	if ( is_object( $json_items ) && class_exists( 'WooSquare_Utils' ) ) {
		if ( 'post_json' === $item_source && 'manual' === get_option( 'woo_square_running_sync' ) ) {
			$description_applied = WooSquare_Utils::apply_square_to_woo_manual_update_description_snapshot( $json_items );
			if ( ! $description_applied ) {
				$synchronizer->hydrate_square_product_description_from_catalog( $json_items );
			}
		}
		WooSquare_Utils::normalize_sync_product_description_object( $json_items );
	}

	if ( 'transient_catalog' === $item_source ) {
		$guard_pass = is_object( $json_items ) && ! empty( $json_items->id );
	} else {
		$guard_pass = is_object( $json_items )
			&& ( ! isset( $session_targets['target_products'][ $json_items->id ] ) )
			&& ( ! isset( $session_targets['target_products']['skipped_products'] ) );
	}

	// if not a new product or skipped product (has no skus).

	if ( $guard_pass ) {
		$square_product_sync_log_transientt = get_transient( 'square_product_sync_log_transient' );
		if ( empty( $square_product_sync_log_transientt ) ) {
			$arr = array();
			set_transient( 'square_product_sync_log_transient', $arr, 300 );
		}

		$id = $synchronizer->add_product_to_woo( $json_items, get_transient( 'square_inventory' ) );

		$woo_post_id = ( is_array( $id ) && isset( $id['id'] ) ) ? (int) $id['id'] : 0;

		if ( class_exists( 'WooSquare_Sync_Logs' ) && is_array( $id ) && ! empty( $woo_post_id ) ) {
			$square_product_sync_log_transientt = get_transient( 'square_product_sync_log_transient' );
			if ( ! is_array( $square_product_sync_log_transientt ) ) {
				$square_product_sync_log_transientt = array();
			}
			$pro_status = isset( $id['pro_status'] ) ? $id['pro_status'] : 'update';
			$square_product_sync_log_transientt[ $woo_post_id ][ $pro_status ] = $id;
			set_transient( 'square_product_sync_log_transient', $square_product_sync_log_transientt, 300 );
			$square_product_sync_log_id_transient = get_transient( 'square_product_sync_log_id_transient' );
			$woosquare_sync_log                   = new WooSquare_Sync_Logs();
			$log_id                               = $woosquare_sync_log->log_data_request( $square_product_sync_log_transientt, $square_product_sync_log_id_transient, 'square_to_woo', 'product' );
			if ( ! empty( $log_id ) ) {
						WooSquare_Sync_Logs::save_session_log_id( 'square_product_sync_log_id_transient', $log_id );
			}
		}

		if ( ! empty( $woo_post_id ) ) {
			echo esc_html( (string) $woo_post_id );
			update_post_meta( $woo_post_id, 'is_square_sync', 1 );
			$result_stat = Helpers::TARGET_STATUS_SUCCESS;
		} else {
			echo '0';
			$result_stat = Helpers::TARGET_STATUS_FAILURE;
			$result      = false;
		}
	}

	die();
}

/**
 * Terminate a manually started Square synchronization process.
 *
 * This function is responsible for terminating a Square synchronization process that was started manually.
 * It checks if the synchronization was started manually, updates relevant options, and ensures that the
 * function is not called twice. It also clears the session variable used to track the synchronization.
 */
function woo_square_plugin_terminate_manual_square_sync() {
	woosquare_product_sync_require_manage_woocommerce();
	// stop synchronization if only started manually.
	if ( ! strcmp( get_option( 'woo_square_running_sync' ), 'manual' ) ) {
		update_option( 'woo_square_running_sync', false );
		update_option( 'woo_square_running_sync_time', 0 );
	}
	$square_to_woo = woo_square_get_square_to_woo();

	// ensure function is not called twice.
	if ( ! isset( $square_to_woo['square_to_woo'] ) ) {
		return;
	}

	if ( class_exists( 'WooSquare_Dashboard' ) ) {
		WooSquare_Dashboard::record_manual_sync_activity_from_transient( 'square_product_sync_log_transient' );
	}

	if ( class_exists( 'WooSquare_Sync_Logs' ) ) {
		WooSquare_Sync_Logs::flush_manual_sync_log_from_transient(
			'square_product_sync_log_transient',
			'square_product_sync_log_id_transient',
			'square_to_woo'
		);
		WooSquare_Sync_Logs::clear_session_log_transients(
			array(
				'square_product_sync_log_transient',
				'square_product_sync_log_id_transient',
				'square_product_delete_sync_log_transient',
				'square_product_delete_sync_log_id_transient',
			)
		);
	}

	woo_square_delete_square_to_woo();
	if ( class_exists( 'WooSquare_Utils' ) ) {
		WooSquare_Utils::delete_square_to_woo_manual_update_items_catalog();
	}
	echo '1';
	die();
}

/**
 * Handle enabling or disabling sandbox mode for the WooCommerce Square integration.
 *
 * This function processes a request to enable or disable sandbox mode for the WooCommerce Square integration.
 * It verifies the nonce, updates the settings accordingly, and sets a notification message.
 * Additionally, it manages the 'is_sandbox' transient based on the selected mode.
 * This function is typically used in the plugin's settings page.
 */
function enable_mode_checker() {

	if ( ! isset( $_POST['mode_checker_nonce'] ) ||
		( function_exists( 'wp_verify_nonce' ) && ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mode_checker_nonce'] ) ), 'sandbox-mode-checker' ) )
	) {
		wp_die( esc_html( __( 'Cheatin&#8217; huh?', 'woosquare' ) ) );
	}
	$woocommerce_square_settings      = get_option( 'woocommerce_square_settings' );
	$woocommerce_square_plus_settings = get_option( 'woocommerce_square_plus' . get_transient( 'is_sandbox' ) . '_settings' );

	if ( $woocommerce_square_plus_settings ) { // If we are using plus.
		if ( ! empty( $_POST['action'] ) && 'enable_mode_checker' === $_POST['action'] && ! empty( $_POST['status'] ) && 'enable_sandbox' === $_POST['status'] ) {
			$woocommerce_square_plus_settings['enable_sandbox'] = 'yes';
			$msg = wp_json_encode(
				array(
					'status' => true,
					'msg'    => esc_html__( 'Sandbox Successfully Enabled!', 'woosquare' ),
				)
			);

			// Echo the message.
			echo wp_kses_post( $msg );

		} elseif ( ! empty( $_POST['action'] ) && 'enable_mode_checker' === $_POST['action'] && ! empty( $_POST['status'] ) && 'enable_production' === $_POST['status'] ) {

			$woocommerce_square_plus_settings['enable_sandbox'] = 'no';

			$msg = wp_json_encode(
				array(
					'status' => true,
					'msg'    => esc_html__( 'Production Successfully Enabled!', 'woosquare' ),
				)
			);

			// Echo the message.
			echo wp_kses_post( $msg );
		}
		update_option( 'woocommerce_square_plus' . get_transient( 'is_sandbox' ) . '_settings', $woocommerce_square_plus_settings );
		set_transient( 'woosquare_plus_notification', $msg, 12 * HOUR_IN_SECONDS );
	} elseif ( empty( $woocommerce_square_plus_settings ) ) {
		$woocommerce_square_plus_settings = array();
		if ( ! empty( $_POST['action'] ) && 'enable_mode_checker' === $_POST['action'] && ! empty( $_POST['status'] ) && 'enable_production' === $_POST['status'] ) {

			$woocommerce_square_plus_settings['enable_sandbox'] = 'no';
			$msg = wp_json_encode(
				array(
					'status' => true,
					'msg'    => esc_html__( 'Production Successfully Enabled!', 'woosquare' ),
				)
			);

			// Echo the message.
			echo wp_kses_post( $msg );
		} elseif ( ! empty( $_POST['action'] ) && 'enable_mode_checker' === $_POST['action'] && ! empty( $_POST['status'] ) && 'enable_sandbox' === $_POST['status'] ) {
			$woocommerce_square_plus_settings['enable_sandbox'] = 'yes';
			$msg = wp_json_encode(
				array(
					'status' => true,
					'msg'    => esc_html__( 'Sandbox Successfully Enabled!', 'woosquare' ),
				)
			);

			// Echo the message.
			echo wp_kses_post( $msg );
		}
		update_option( 'woocommerce_square_plus' . get_transient( 'is_sandbox' ) . '_settings', $woocommerce_square_plus_settings );
		set_transient( 'woosquare_plus_notification', $msg, 12 * HOUR_IN_SECONDS );
	}

	if ( ! empty( $_POST['action'] ) && 'enable_mode_checker' === $_POST['action'] && ! empty( $_POST['status'] ) && 'enable_production' === $_POST['status'] ) {
		set_transient( 'is_sandbox', '', 50000000 );
	} elseif ( ! empty( $_POST['action'] ) && 'enable_mode_checker' === $_POST['action'] && ! empty( $_POST['status'] ) && 'enable_sandbox' === $_POST['status'] ) {
		set_transient( 'is_sandbox', 'sandbox', 50000000 );
	}

	die();
}
