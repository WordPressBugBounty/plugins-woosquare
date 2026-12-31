(function () {
	function showAndHideSyncDuration()
	{
		if (jQuery( "[name='woo_square_auto_sync']:checked" ).val() == "1") {
			jQuery( '.auto_sync_duration_div' ).show();
		} else {
			jQuery( '.auto_sync_duration_div' ).hide();
		}
	}

	function manualSync(event)
	{

		jQuery( '#woo_square_error' ).remove();
		var way = event.data.name;
		jQuery( "#manual_sync_" + way + "_btn" ).off( "click" );
		var button   = jQuery( "#manual_sync_" + way + "_btn" );
		var old_text = button.text();
		button.text( 'Processing ...' );
		button.attr( 'disabled', true );
		jQuery.ajax(
			{
				type: "GET",
				url: myAjax.ajaxurl,
				data: 'action=manual_sync&way=' + way,
				success: function (html) {
					if (html) {
						jQuery( '#manual_sync_wootosqu_btn' ).parents( '.welcome-panel' ).before( '<div id="woo_square_error" class="error"><p>' + html + '</p></div>' )
					}
					button.text( old_text );
					button.attr( 'disabled', false );
					jQuery( "#manual_sync_" + way + "_btn" ).on( "click", {name: way}, manualSync );
				}
			}
		);
	}

	function initPopup()
	{
		jQuery( "#sync-error,#sync-content-woo,#sync-content-square" ).html( '' );
		jQuery( "#sync-content,#sync-error,.cd-buttons.end,.cd-buttons.start" ).hide();
		jQuery( "#sync-loader" ).show();
		jQuery( '.cd-popup' ).addClass( 'is-visible' );
	}

	function processPopup()
	{
		jQuery( '.cd-buttons.start' ).hide();
		jQuery( '#sync-processing' ).text( 'Processing ...' ).prop( 'disabled', 'true' );
		jQuery( '.cd-buttons.end' ).show();

		// disable all checkboxes
		jQuery( "#sync-content input:checkbox" ).prop( 'disabled', 'true' );

	}

	function endPopup()
	{
		jQuery( '#sync-processing' ).text( 'Close' );
		jQuery( '#sync-processing' ).prop( 'disabled', false );

	}

	function show_woo_popup(action)
	{
		jQuery( '.cd-popup' ).css( "display", "block" );
		sync.caller = "woo";
		jQuery( '#start-process' ).data( "caller",sync.caller );
		initPopup();
		var customparams = '';
		var page         = 1;
		var limit;
		var totalPages;
		if (action == 'optionsaved') {
			customparams = '&optionsaved=true&from=woo';
		}
		getitems( myAjax,action,customparams,page,limit );
	}

	function getitems(myAjax,action,customparams,page,limit)
	{
		// Disable category checkboxes while loading products
		if (page == 1) {
			jQuery( '#sync-category input:checkbox[name="woo_square_category"]' ).prop( 'disabled', true );
		}

		jQuery.ajax(
			{
				type: "GET",
				url: myAjax.ajaxurl,
				data: 'action=get_non_sync_woo_data' + customparams+'&woosquare_popup_nonce='+myAjax.ajaxnonce,
				success: function (response) {

					// ensure last user ckick was on woo->square
					if (sync.caller === 'woo') {
						response = JSON.parse( response );
						if (response.error) {
							jQuery( "#sync-content, #sync-loader" ).hide();
							jQuery( "#sync-error" ).show().html( response.error );
							// Re-enable category checkboxes on error
							jQuery( '#sync-category input:checkbox[name="woo_square_category"]' ).prop( 'disabled', false );
							endPopup();
							return;
						} else if ( ! response.data) {
							// Re-enable category checkboxes if no data
							jQuery( '#sync-category input:checkbox[name="woo_square_category"]' ).prop( 'disabled', false );
							return;
						}
						// response = response.data;

						jQuery( "#sync-loader" ).hide();
						if (response.offset == 0) {
							jQuery( "#sync-content-" + sync.caller ).html( response.data );
							jQuery( ".cd-popup-container-loading p" ).html( response.count + '/' + response.totalitems );
						}
						jQuery( "#sync-content,.cd-buttons.start" ).show();
						if (page != 1) {
							var filtered = jQuery( jQuery.parseHTML( response.data ) );
							// Only append product items, not the headings
							var $responseSyncProduct = filtered.find( '#sync-product' );
							
							// Append items from .square-create if it exists
							var $createDiv = $responseSyncProduct.find( '.square-create' );
							if ( $createDiv.length > 0 && jQuery( '#sync-product .square-create' ).length > 0 ) {
								var createItems = $createDiv.html();
								if ( createItems ) {
									jQuery( createItems ).appendTo( '#sync-product .square-create' );
								}
							}
							
							// Append items from .square-update if it exists
							var $updateDiv = $responseSyncProduct.find( '.square-update' );
							if ( $updateDiv.length > 0 && jQuery( '#sync-product .square-update' ).length > 0 ) {
								var updateItems = $updateDiv.html();
								if ( updateItems ) {
									jQuery( updateItems ).appendTo( '#sync-product .square-update' );
								}
							}
							
							// Append items from .square-delete if it exists
							var $deleteDiv = $responseSyncProduct.find( '.square-delete' );
							if ( $deleteDiv.length > 0 && jQuery( '#sync-product .square-delete' ).length > 0 ) {
								var deleteItems = $deleteDiv.html();
								if ( deleteItems ) {
									jQuery( deleteItems ).appendTo( '#sync-product .square-delete' );
								}
							}
							
							jQuery( ".cd-popup-container-loading p" ).html( response.count + '/' + response.totalitems );
						}
						if (action == 'optionsaved') {
							var cusurl = '&optionsaved=true&from=woo';
							var btntxt = 'UPDATE';
							jQuery( '#start-process' ).text( btntxt ).delay( 3000 );
							jQuery( '#sync-product h3' ).hide();
							// Preference popup: keep full product list + PHP restored ticks.
							jQuery( '#sync-product .square-action' ).show();
							// jQuery('#sync-category h3').hide();
						} else {
							var cusurl = '';
							var btntxt = 'Start Synchronization';
							jQuery( '#start-process' ).text( btntxt ).delay( 3000 );
							
						}
						if (page < response.totalPages) {
							jQuery( '#start-process' ).text( 'PRODUCTS LOADING...' ).delay( 3000 );
							jQuery( '#start-process' ).attr( 'disabled', true );
							// Keep category checkboxes disabled while loading
							jQuery( '#sync-category input:checkbox[name="woo_square_category"]' ).prop( 'disabled', true );
							page         = page + 1;
							customparams = '';
							customparams = cusurl;
							customparams = customparams + '&limit=' + response.limit + '&page=' + page;

							getitems( myAjax,action,customparams,page,limit )
						} else {
							jQuery( '#start-process' ).text( btntxt ).delay( 3000 );
							jQuery( '#start-process' ).attr( 'disabled', false );
							// Re-enable category checkboxes when loading is complete
							jQuery( '#sync-category input:checkbox[name="woo_square_category"]' ).prop( 'disabled', false );
						}
					}
					
				},
				error: function() {
					// Re-enable category checkboxes on AJAX error
					jQuery( '#sync-category input:checkbox[name="woo_square_category"]' ).prop( 'disabled', false );
				}
			}
		);
    	
	}
	function show_square_popup(action)
	{
		jQuery( '.cd-popup' ).css( "display", "block" );
		sync.caller = "square";
		jQuery( '#start-process' ).data( "caller",sync.caller );
		initPopup();

		var customparams = '';
		if (action == 'optionsaved') {
			customparams = '&optionsaved=true&from=square';
		}
		jQuery.ajax(
			{
				type: "GET",
				url: myAjax.ajaxurl,
				data: 'action=get_non_sync_square_data' + customparams + '&woosquare_popup_nonce='+myAjax.ajaxnonce,
				success: function (response) {
					// ensure last user ckick was on square->woo
					if (sync.caller === 'square') {
						response = JSON.parse( response );
						if (response.error) {
							jQuery( "#sync-content, #sync-loader" ).hide();
							jQuery( "#sync-error" ).show().html( response.error );
							endPopup();
							return;
						} else if ( ! response.data) {
							return;
						}

						response = response.data;

						jQuery( "#sync-loader" ).hide();
						jQuery( "#sync-content-" + sync.caller ).html( response );
						jQuery( "#sync-content,.cd-buttons.start" ).show();
						if (action == 'optionsaved') {
							jQuery( '#start-process' ).text( 'UPDATE' ).delay( 3000 );
							jQuery( '#sync-product h3' ).hide();
							// Preference popup: show all products; PHP already set saved ticks.
							// Do NOT call changes_in_category() — it hides non-category products.
							jQuery( '#sync-product .square-action' ).show();
							// jQuery('#sync-category h3').hide();
						} else {
							jQuery( '#start-process' ).text( 'Start Synchronization' ).delay( 3000 );
							setTimeout(function(){
								if(jQuery('.category-toggle').prop('checked')){
									changes_in_category();
								}
							}, 600);
						}

					}
				}
			}
		);
	
		
	}

	var sync      = [];
	sync.product  = [];
	sync.category = [];
	sync.caller   = '';

	function startManualSync(caller)
	{
 
		processPopup();
		// if(caller == 'listsaved_square' || caller == 'listsaved_woo'){
		var sync      = [];
		sync.product  = [];
		sync.category = [];
		// }
		jQuery( '#sync-product input:checkbox[name="woo_square_product"]:checked' ).each(
			function () {
					if (jQuery(this).is(':visible')) {
						sync.product.push(jQuery(this).val());
					}
			}
		);
		jQuery( '#sync-category input:checkbox[name="woo_square_category"]:checked' ).each(
			function () {
					sync.category.push( jQuery( this ).val() );
			}
		);

		if (caller == 'listsaved_square' || caller == 'listsaved_woo') {
		    var checkbox = document.querySelector('.category-toggle');
            var checkboxChecked = checkbox.checked;

			var action   = 'listsaved';
			var method   = "POST";
			var ajAxdata = {
                action: action,
                products: JSON.stringify(sync.product),
                categories: JSON.stringify(sync.category),
                saveto: caller == 'listsaved_square' ? 'square' : 'wooco',
                ajaxnonce: myAjax.ajaxnonce,
                categoryChecked: checkboxChecked // Add the checkbox checked status (true/false)
            };
		} else {
			var action   = caller == 'woo' ? 'woo_to_square' : 'square_to_woo';
			var method   = "GET";
			var ajAxdata = 'action=' + "start_manual_" + action + "_sync";
		}

		jQuery.ajax(
			{
				type: method,
				url: myAjax.ajaxurl,
				data: ajAxdata,
				success: function (response) {
					if (response.trim() == '1') {
						if (caller == 'listsaved_square' || caller == 'listsaved_woo') {
							jQuery( "#sync-content" ).hide();
							jQuery( "#sync-error" ).show().html( "<span class=\"dashicons dashicons-yes right\"></span>Sync Preference Successfully Saved!" );
							jQuery( '#sync-processing' ).text( 'Close' );
							jQuery( '#sync-processing' ).prop( 'disabled', false );

						} else {
							syncCategoryOrProduct( caller, 'category',sync );
						}

					} else {
						jQuery( "#sync-content" ).hide();
						jQuery( "#sync-error" ).show().html( response );
					}
				},
				error: function (response) {
					jQuery( "#sync-content" ).hide();

					jQuery( "#sync-error" ).show().html( "Error occurred!" );
				}
			}
		);

	}

	let scrollHeight = 20;
	function syncCategoryOrProduct(caller, target,sync)
	{

		var currentProdId = sync[target].shift();

		if ( ! currentProdId) {
			if (target == 'category') {
				syncCategoryOrProduct( caller, 'product',sync );
			} else {
				terminateManualSync( jQuery( '#start-process' ).data( "caller" ) );
			}
			return;
		}
		var action = caller == 'woo' ? 'sync_woo_' + target + '_to_square' :
			'sync_square_' + target + '_to_woo';
		jQuery.ajax(
			{
				type: "POST",
				url: myAjax.ajaxurl,
				data: 'action=' + action + '&id=' + currentProdId + '&ajaxnonce='+myAjax.ajaxnonce,
				success: function (response) {
					if ( String( response ).trim() == '1' ) {
						if (target == 'category') {
							jQuery( '#sync-' + target + ' input:checkbox[name="woo_square_' + target + '"].woo_square_category[value="' + currentProdId + '"]' ).parent( 'div' ).append( '<span class="dashicons dashicons-yes right"></span>' ).addClass( 'sync-success' );

						} else {
							jQuery( '#sync-' + target + ' input:checkbox[name="woo_square_' + target + '"].woo_square_product[value="' + currentProdId + '"]' ).parent( 'div' ).append( '<span class="dashicons dashicons-yes right"></span>' ).addClass( 'sync-success' );

						}
						scrollHeight = scrollHeight + jQuery( '.square-action' ).height();

						jQuery( '.scrollwrap' ).animate( {scrollTop:scrollHeight + jQuery( '.sync-success' ).height()}, 'fast' );
					} else {
						if (currentProdId == "update_products") {
							var ress = JSON.parse( response );

							var len = ress.length - 1;
							if (ress.length > 0) {
								var i = 0;

								ajaxCall( ress, len, my_ajax_backend_scripts, i, caller, target, sync, currentProdId );
							} else {
								jQuery( '#sync-' + target + ' input:checkbox[name="woo_square_' + target + '"][value="' + currentProdId + '"]' ).parent( 'div' ).append( '<span class="dashicons dashicons-no-alt right"></span>' ).addClass( 'sync-failure' );
								syncCategoryOrProduct( caller, target, sync );
							}
						} else {
								jQuery( '#sync-' + target + ' input:checkbox[name="' + target + '"][value="' + currentProdId + '"]' ).parent( 'div' ).append( '<span class="dashicons dashicons-no-alt right"></span>' ).addClass( 'sync-failure' );
						}
					}

				},
				error: function (error) {
					jQuery( "#sync-" + target + " input:checkbox[name=woo_square_" + target + "][value=" + currentProdId + "]" ).parent( "div" ).append( "<span class='dashicons dashicons-no-alt right'></span>" ).addClass( 'sync-failure' );
				},
				complete: function () {
					// WP-1250: update_products runs a nested ajaxCall batch; do not advance/terminate here.
					if (currentProdId !== "update_products") {
						syncCategoryOrProduct( caller, target,sync );
					}
				}
			}
		);
	}

	function finishUpdateProductsBatch( caller, target, sync, updateProductsId, batchHadFailure )
	{
		var $checkbox = jQuery( '#sync-' + target + ' input:checkbox[name="woo_square_' + target + '"][value="' + updateProductsId + '"]' ).parent( 'div' );
		if ( batchHadFailure ) {
			$checkbox.append( '<span class="dashicons dashicons-no-alt right"></span>' ).addClass( 'sync-failure' );
		} else {
			$checkbox.append( '<span class="dashicons dashicons-yes right"></span>' ).addClass( 'sync-success' );
		}
		syncCategoryOrProduct( caller, target, sync );
	}

	function ajaxCall(ress, len, my_ajax_backend_scripts, i, caller, target, sync, updateProductsId, batchHadFailure )
	{
		if ( typeof batchHadFailure === 'undefined' ) {
			batchHadFailure = false;
		}
		if ( typeof updateProductsId === 'undefined' ) {
			updateProductsId = 'update_products';
		}

		if (ress[i] && ress[i].name) {
			jQuery.ajax(
				{
					type: "POST",
					url: my_ajax_backend_scripts.ajax_url,
					data: 'action=update_square_to_woo&square_item_id=' + encodeURIComponent( ress[i].id ) + '&nonce=' + encodeURIComponent( my_ajax_backend_scripts.nonce ),
				}
			).always(
				function (html) {
					var trimmed = ( html && String( html ).trim ) ? String( html ).trim() : '';
					var wooPostId = parseInt( trimmed, 10 );
					var itemOk = ! isNaN( wooPostId ) && wooPostId > 0;
					if ( ! itemOk ) {
						batchHadFailure = true;
					}

					jQuery( '#sync-processing' ).text( 'Processing ...' ).prop( 'disabled', 'true' );
					jQuery( '#sync-processing' ).prop( 'disabled', true );

					if (ress[i].name) {
						var rowClass = itemOk ? 'sync-success' : 'sync-failure';
						var iconClass = itemOk ? 'dashicons-yes' : 'dashicons-no-alt';
						jQuery( '<div class="square-action ' + rowClass + '"><input name="woo_square_product" type="checkbox" value="update_products" checked="" disabled="">' + ress[i].name + '<span class="dashicons ' + iconClass + ' right"></span> </div>' ).appendTo( '#sync-product .square-update' );
						scrollHeight = scrollHeight + jQuery( '.square-action' ).height();
						jQuery( '.scrollwrap' ).animate( {scrollTop:scrollHeight + jQuery( '.sync-success' ).height()}, 'fast' );

						i++;
						ajaxCall( ress, len, my_ajax_backend_scripts, i, caller, target, sync, updateProductsId, batchHadFailure );

					} else {
						jQuery( '#sync-processing' ).text( 'Close' );
						jQuery( '#sync-processing' ).prop( 'disabled', false );
					}
				}
			);
		} else {
			finishUpdateProductsBatch( caller, target, sync, updateProductsId, batchHadFailure );
		}
	}

	/*
	function ajaxDone(ress,len,my_ajax_backend_scripts){

	// if successful, place second call
	// if(parseInt(msg)==1){
		xReturn = ajaxCall(ress,len,my_ajax_backend_scripts);

		// Bind a callback to this *new* object
		xReturn.success(ajaxDone);
	// }
	} */

	function deleteManualSyncTransients(caller)
	{
		if (typeof myAjax === 'undefined') {
			return;
		}
		jQuery.ajax(
			{
				type: "POST",
				url: myAjax.ajaxurl,
				data: {
					action: 'delete_manual_woo_sync_transients',
					ajaxnonce: myAjax.ajaxnonce,
				},
			}
		);
	}

	function clearSquareCatalogCacheButton()
	{
		if (typeof myAjax === 'undefined') {
			return;
		}
		var $btn = jQuery( '#woosquare-clear-square-catalog-cache' );
		if ( ! $btn.length ) {
			return;
		}
		$btn.on(
			'click',
			function (e) {
				e.preventDefault();
				$btn.prop( 'disabled', true );
				jQuery.ajax(
					{
						type: 'POST',
						url: myAjax.ajaxurl,
						data: {
							action: 'delete_manual_woo_sync_transients',
							ajaxnonce: myAjax.ajaxnonce,
						},
					}
				).done(
					function (resp) {
						var ok = (resp === '1' || (typeof resp === 'string' && resp.trim() === '1'));
						if (ok) {
							window.alert( 'Catalog cache cleared. Open the sync popup again for a fresh list.');
						} else {
							window.alert( 'Could not clear cache. Please try again.');
						}
					}
				).fail(
					function () {
						window.alert( 'Request failed. Please try again.');
					}
				).always(
					function () {
						$btn.prop( 'disabled', false );
					}
				);
			}
		);
	}
 
  
	function toggleUpdateAction() {    
		// Sirf Square to WooCommerce direction mein hi apply karo
		var isSquareToWoo = (typeof sync !== 'undefined' && sync.caller === 'square');
		
		if (isSquareToWoo) {
			// Square to WooCommerce: category toggle checked ho to show, unchecked ho to hide
			if (jQuery('.category-toggle').is(':checked')) {
				jQuery('.square-action.update_products_action').show();
			} else {
				jQuery('.square-action.update_products_action').hide();
			}
		} else {
			// WooCommerce to Square: default behavior (always show)
			jQuery('.square-action.update_products_action').show();
		}
	}

	// Page load pe run karo
	toggleUpdateAction();

	// Checkbox toggle hone pe run karo
	jQuery(document).on('change', '.category-toggle', function () {
		toggleUpdateAction();
	});

	// Har AJAX complete hone ke baad bhi run karo
	jQuery(document).ajaxComplete(function (event, xhr, settings) {
		// Agar aapko sirf ek specific action pe run karna ho:
		if (settings.data && settings.data.indexOf("action=get_data_by_category") !== -1) {
			toggleUpdateAction();
		}
	});
	function terminateManualSync(caller)
	{
		jQuery.ajax(
			{
				type: "POST",
				url: myAjax.ajaxurl,
				data: 'action=terminate_manual_' + caller + '_sync',
				success: function (html) {
					endPopup();
				}
			}
		);
	}

	// Function to process array in chunks
	function processArrayInChunks(arr, chunkSize, callback)
	{
		for (var i = 0; i < arr.length; i += chunkSize) {
			callback( arr.slice( i, i + chunkSize ) );
		}
	}
	function get_data_by_category(categories, caller)
	{
		jQuery( '#sync-product .square-action' ).hide(); 
		jQuery.ajax(
			{
				type: 'POST',
				url: myAjax.ajaxurl,
				data: {
					action: 'get_data_by_category',
					selected_categories: categories,
					caller: caller,
					ajaxnonce: myAjax.ajaxnonce,
				},
				error: function (e) {
					jQuery( '#overlay' ).hide();
				},
				success: function (result) {
					// Cached selectors
					var $overlay               = jQuery( '#overlay' );
					var $syncProductCheckboxes = jQuery( '#sync-product input:checkbox[name="woo_square_product"]' );
					var $squareAction          = jQuery( '.square-action input[name="woo_square_product"]' );
					var chunkSize              = 10;
					// Check if Square to WooCommerce direction
					var isSquareToWoo = (caller === 'square' || (typeof sync !== 'undefined' && sync.caller === 'square'));
					
					// Hide overlay
					$overlay.hide();
					$squareAction.prop( "checked", false ).removeAttr( 'checked' );
					
					// Square to WooCommerce direction mein category toggle checked ho to update_products_action show karo
					if (isSquareToWoo && jQuery('.category-toggle').is(':checked')) {
						jQuery( '#sync-product .update_products_action' ).show();
					}
					
					if (result) {
						result = JSON.parse( result );
						if (Array.isArray( result )) {
								// Process result array in chunks
								
							let checkedItems = result[result.length - 1] && result[result.length - 1].checked_items ? result[result.length - 1].checked_items : []; // Get the checked_items array with fallback
                            let lastCheckedItem = Array.isArray(checkedItems) && checkedItems.length > 0 ? checkedItems[checkedItems.length - 1] : null;
							
							processArrayInChunks(
								result,
								chunkSize,
								function (chunk) {
									chunk.forEach(
										function (number) {
											$syncProductCheckboxes.each(
												function () {
													var $this = jQuery( this );
													if ($this.val() == number) {
														jQuery( '#square-action-' + number ).show();
														if (Array.isArray(checkedItems) && checkedItems.includes(number.toString())) {
														    jQuery( '#square-action-'+number).find('input[type="checkbox"]').prop('checked', true);
														}
														//$this.prop( "checked", true ).attr( 'checked', 'checked' );
														//$squareAction.filter( '.modifier_end' ).prop( 'checked', true );
													} else if ($this.val() == 'update_products') {
														// Sirf Square to WooCommerce direction mein hi show karo
														if (isSquareToWoo && jQuery('.category-toggle').is(':checked')) {
															jQuery( '#sync-product .update_products_action' ).show();
														}
														//$this.prop( "checked", true ).attr( 'checked', 'checked' );
													} 
												}
											);
										}
									);
								}
							);
							
							// Final check: Square to WooCommerce direction mein category toggle checked ho to update_products_action show karo
							if (isSquareToWoo && jQuery('.category-toggle').is(':checked')) {
								jQuery( '#sync-product .update_products_action' ).show();
							}
						}
					} else {
						jQuery( '#sync-product .square-action' ).show();
						$squareAction.removeAttr( 'checked' ).prop( "checked", false );
						$squareAction.filter( '.modifier_end' ).prop( 'checked', false );
					}
				}
			}
		);
	}

	function changes_in_category(){
		var selected_categories = [];
		jQuery( '#sync-category input:checkbox[name="woo_square_category"]:checked' ).each(
			function () {
				selected_categories.push( jQuery( this ).val() );
			}
		);
		
		if (jQuery('.category-toggle').prop('checked')) {
			jQuery( '#overlay' ).show();
			var caller = jQuery( '#start-process' ).data( "caller" );
			get_data_by_category( selected_categories, caller );
		}
	}

	// Bind events to the page
		jQuery( document ).ready(
		function (jQuery) {

			clearSquareCatalogCacheButton();

			jQuery( "#manual_sync_squtowoo_btn" ).on( "click", {name: 'squtowoo'}, show_square_popup );
			jQuery( "#manual_sync_wootosqu_btn" ).on( "click", {name: 'wootosqu'}, show_woo_popup );

			jQuery( document ).on(
				'change',
				'.woo_square_category' ,
				function (e) {
					// jQuery("[name='woo_square_category']").on('change', function(){
					changes_in_category();
				}
			)

			// pop-up
			// close popup
			jQuery( '.cd-popup' ).on(
				'click',
				function (event) {
					if (jQuery( event.target ).is( '.cd-popup-close' ) || jQuery( event.target ).is( '.cd-popup' )) {
						event.preventDefault();
						jQuery( this ).removeClass( 'is-visible' );

						deleteManualSyncTransients( jQuery( '#start-process' ).data( "caller" ) );

					}
				}
			);
			// close popup when clicking the esc keyboard button
			jQuery( document ).keyup(
				function (event) {
					if (event.which == '27') {
						jQuery( '.cd-popup' ).removeClass( 'is-visible' );
						// terminateManualSync(jQuery('#start-process').data("caller"));
					}
				}
			);

			// cron settings on change event
			jQuery( "[name='woo_square_auto_sync']" ).on(
				'change',
				function () {
					showAndHideSyncDuration();
				}
			);

			jQuery( ".woo_square_sync_preference" ).on(
				'click',
				function () {

					if (jQuery( "[name='woo_square_sync_preference']:checked" ).val() != 1) {
						if (jQuery( this ).val() == 0) {
							if (jQuery( "[name='woo_square_merging_option']:checked" ).val() == 1) {
									show_woo_popup( 'optionsaved' );
									jQuery( '#start-process' ).data( "caller",'listsaved_woo' );
							} else if (jQuery( "[name='woo_square_merging_option']:checked" ).val() == 2) {
									show_square_popup( 'optionsaved' );
									jQuery( '#start-process' ).data( "caller",'listsaved_square' );
							}

						}
					}

				}
			);
			jQuery( "[name='woo_square_sync_preference']" ).on(
				'change',
				function () {

					if (jQuery( this ).val() == 0) {
						if (jQuery( "[name='woo_square_merging_option']:checked" ).val() == 1) {
							show_woo_popup( 'optionsaved' );
							jQuery( '#start-process' ).data( "caller",'listsaved_woo' );
						} else if (jQuery( "[name='woo_square_merging_option']:checked" ).val() == 2) {
							show_square_popup( 'optionsaved' );
							jQuery( '#start-process' ).data( "caller",'listsaved_square' );
						}

					}
				}
			);


			function toggleEditListVisibility() {
				var selectedValue = jQuery('input[name="woo_square_sync_preference"]:checked').val();

				if (selectedValue === "1") {
					jQuery('.woosquare_edit_sync').hide();
				} else {
					jQuery('.woosquare_edit_sync').show();
				}
			}

			// Run on page load
			toggleEditListVisibility();

			// Run when radio buttons change
			jQuery('input[name="woo_square_sync_preference"]').on('change', function() {
				toggleEditListVisibility();
			}); 

			if (jQuery( "[name='sync_on_add_edit']:checked" ).val() != 1) {
				jQuery( '.pro_fields' ).fadeOut();
			} else {
				jQuery( '.pro_fields' ).fadeIn();
			}

			var radios = jQuery('input[name="sync_on_add_edit"]');

			if (!radios.is(':checked')) {
				radios.filter('[value="2"]').prop('checked', true);
			} 

			jQuery( "[name='sync_on_add_edit']" ).on(
				'change',
				function () {

					if (jQuery( this ).val() == 1) {
						jQuery( '.pro_fields' ).fadeIn();
					} else {
						jQuery( '.pro_fields' ).fadeOut();
					}
				}
			);
			jQuery( "[name='woo_square_merging_option']" ).on(
				'change',
				function () {
					var sync      = [];
					sync.product  = [];
					sync.category = [];

					jQuery( ".woo_square_merging_option" ).removeAttr( 'checked' );
					jQuery( this ).prop( 'checked', true );
				}
			);

			jQuery( '.cancel-process' ).on(
				'click',
				function (event) {
					event.preventDefault();
					jQuery( '.cd-popup' ).removeClass( 'is-visible' );
					terminateManualSync( jQuery( '#start-process' ).data( "caller" ) );
				}
			);

			jQuery( '#start-process' ).on(
				'click',
				function (event) {
					event.preventDefault();
					startManualSync( jQuery( '#start-process' ).data( "caller" ) );
					/* if(
					jQuery('#start-process').data("caller") == 'woo'
					||
					jQuery('#start-process').data("caller") == 'square'

					){
					startManualSync(jQuery('#start-process').data("caller"));
					} else if(jQuery('#start-process').data("caller") == 'listsaved'){

					startManualSync(jQuery('#start-process').data("caller"));
					} */
				}
			);

			jQuery( '#sync-processing' ).on(
				'click',
				function (event) {
					event.preventDefault();
					jQuery( '.cd-popup' ).removeClass( 'is-visible' );
					deleteManualSyncTransients( jQuery( '#start-process' ).data( "caller" ) );
				}
			);

			jQuery( '.collapse' ).on(
				'click',
				function () {
					jQuery( this ).siblings( '.grid-div' ).toggleClass( "hidden collapse-content-show" );
					jQuery( this ).children( ".dashicons" ).toggleClass( 'collapse-open' )
				}
			);

			showAndHideSyncDuration();

			// jQuery('.category-toggle').change(function() {
		jQuery( document ).on(
			'change',
			'.category-toggle' ,
			function (e) {
				e.preventDefault();
				if (this.checked) {
					jQuery( '.square-action input[name="woo_square_product"]' ).removeAttr( 'checked' );
					jQuery( 'square-action input[name="woo_square_product"]' ).prop( "checked", false );
					jQuery( '.square-action input[name="woo_square_product"].modifier_end' ).prop( 'checked', false );
					jQuery( '.square-action input[name="woo_square_category"]' ).removeAttr( 'checked' );
					jQuery( '.square-action input[name="woo_square_category"]' ).prop( "checked", false );
					jQuery( '.check:button' ).val( 'Check All' );
					jQuery( this ).val( 1 );
				} else {
					jQuery( '#sync-product .square-action' ).show();
					jQuery( '.square-action input[name="woo_square_category"]' ).attr( 'checked','checked' );
					jQuery( '.square-action input[name="woo_square_category"]' ).prop( "checked", true );
					jQuery( '.square-action input[name="woo_square_product"]' ).attr( 'checked','checked' );
					jQuery( '.square-action  input[name="woo_square_product"]' ).prop( "checked", true );
					jQuery( '.square-action input[name="woo_square_product"].modifier_end' ).prop( 'checked', true );
					jQuery( '.check:button' ).val( 'Uncheck All' );
					jQuery( this ).val( '' );
				}
			}
		);

		jQuery( document ).on(
			'click',
			'.check:button' ,
			function (evv) {
				evv.preventDefault();

				var chfrom = jQuery( this ).attr( 'class' ).split( ' ' );
				if ('extpro' == chfrom[7]) {
					var checkbox = jQuery( '.square-action input[name="woo_square_product"]' );
					if (checkbox.attr( 'checked' ) == 'checked') {
							jQuery( '.square-action input[name="woo_square_product"]' ).removeAttr( 'checked' );
						jQuery( 'square-action input[name="woo_square_product"]' ).prop( "checked", false );
						jQuery( '.square-action input[name="woo_square_product"].modifier_end' ).prop( 'checked', true );
						jQuery( this ).val( 'Check All' );

					} else if (checkbox.attr( 'checked' ) != 'checked') {
							jQuery( '.square-action input[name="woo_square_product"]' ).attr( 'checked','checked' );
						jQuery( '.square-action  input[name="woo_square_product"]' ).prop( "checked", true );
						jQuery( '.square-action input[name="woo_square_product"].modifier_end' ).prop( 'checked', true );
						jQuery( this ).val( 'Uncheck All' );
					}
				} else if ('extcat' == chfrom[7]) {

					var checkbox = jQuery( '.square-action input[name="woo_square_category"]' );
					if (checkbox.attr( 'checked' ) == 'checked') {
						jQuery( '.square-action input[name="woo_square_category"]' ).removeAttr( 'checked' );
						jQuery( '.square-action input[name="woo_square_category"]' ).prop( "checked", false );
						jQuery( this ).val( 'Check All' );
					} else if (checkbox.attr( 'checked' ) != 'checked') {
						jQuery( '.square-action input[name="woo_square_category"]' ).attr( 'checked','checked' );
						jQuery( '.square-action input[name="woo_square_category"]' ).prop( "checked", true );
						jQuery( this ).val( 'Uncheck All' );
					}
					changes_in_category();
				}
			}
		)

		jQuery( ".subsubsub li" ).each(
			function (index,key) {
				if (jQuery( this ).text().trim() == 'Square') {
					jQuery( this ).remove();

				}
				if (jQuery( this ).text().trim() == 'Square |') {
					jQuery( this ).remove();
				}

			}
		);

		var textt = jQuery( ".subsubsub li" ).last().html();
		if (textt) {
			var splittext = textt.split( '|' );

			jQuery( ".subsubsub li" ).last().html( splittext[0] );
		}


		}
	);

})();


