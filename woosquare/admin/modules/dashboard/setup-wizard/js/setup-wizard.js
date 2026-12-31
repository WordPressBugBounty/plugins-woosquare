( function ( $ ) {
	'use strict';

	if ( typeof woosquareWizard === 'undefined' ) {
		return;
	}

	var cfg = woosquareWizard;
	var state = null;
	var currentStep = 'connect';
	var dirty = false;
	var syncDirection = null;
	var defaultProductSyncDirection = 'wootosqu';
	var syncPollTimer = null;
	var syncInProgress = false;
	var dashboardConnectedOnOpen = null;

	var $root = $( '#woosquare-setup-wizard' );
	var $content = $( '#woosquare-wizard-content' );
	var $progress = $( '#woosquare-wizard-progress' );
	var $continue = $( '#woosquare-wizard-continue' );
	var $continueLabel = $( '#woosquare-wizard-continue-label' );
	var $back = $( '#woosquare-wizard-back' );
	var $skip = $( '#woosquare-wizard-skip' );
	var $submodal = $( '#woosquare-wizard-submodal' );
	var $loader = $( '#woosquare-wizard-loader' );

	function showWizardLoader() {
		$loader.prop( 'hidden', false ).attr( 'aria-hidden', 'false' );
	}

	function hideWizardLoader() {
		$loader.prop( 'hidden', true ).attr( 'aria-hidden', 'true' );
	}

	function post( action, data ) {
		return $.post( cfg.ajaxUrl, $.extend( { action: action, nonce: cfg.nonce }, data || {} ) );
	}

	/**
	 * Build payment save payload from wizard state (1/0 flags).
	 *
	 * @param {Object} overrides Optional key overrides (e.g. square: 1).
	 * @return {Object}
	 */
	function buildPaymentSavePayload( overrides ) {
		var payload = {};
		var payments = state && state.payments ? state.payments : {};
		Object.keys( payments ).forEach( function ( key ) {
			payload[ key ] = payments[ key ] ? 1 : 0;
		} );
		if ( overrides && typeof overrides === 'object' ) {
			Object.keys( overrides ).forEach( function ( key ) {
				payload[ key ] = overrides[ key ] ? 1 : 0;
			} );
		}
		if ( ! Object.prototype.hasOwnProperty.call( payload, 'square' ) ) {
			payload.square = 0;
		}
		return payload;
	}

	/**
	 * After Payment Gateway module is enabled in the wizard, turn on main Square gateway in settings.
	 *
	 * @return {jQuery.jqXHR}
	 */
	function enableSquareGatewayForWizardModule() {
		return post( 'woosquare_wizard_save_payments', {
			payments: buildPaymentSavePayload( { square: 1 } )
		} );
	}

	function stepIndex( step ) {
		return state && state.steps ? state.steps.indexOf( step ) : -1;
	}

	function markDirty() {
		dirty = true;
	}

	function clearDirty() {
		dirty = false;
	}

	function renderProgress() {
		if ( ! state || ! state.steps ) {
			return;
		}
		var html = '';
		var cur = stepIndex( currentStep );
		state.steps.forEach( function ( step, i ) {
			var done = i < cur;
			var active = i === cur;
			html += '<span class="woosquare-wizard-progress__item' + ( done ? ' is-done' : '' ) + ( active ? ' is-active' : '' ) + '">';
			html += done ? '&#10003;' : ( i + 1 );
			html += '</span>';
			if ( i < state.steps.length - 1 ) {
				html += '<span class="woosquare-wizard-progress__line' + ( done ? ' is-done' : '' ) + '"></span>';
			}
		} );
		$progress.html( html );
	}

	function updateFooter() {
		var idx = stepIndex( currentStep );
		$back.prop( 'disabled', idx <= 0 );
		$skip.toggle( currentStep === 'products' || currentStep === 'payments' );

		if ( currentStep === 'review' ) {
			$continueLabel.text( 'Complete Setup' );
			$continue.prop( 'disabled', false );
			return;
		}

		$continueLabel.text( 'Continue' );
		var disabled = false;
		if ( currentStep === 'connect' ) {
			disabled = ! state.canContinueConnect;
		} else if ( currentStep === 'location' ) {
			disabled = ! state.canContinueLocation;
		} else if ( currentStep === 'products' && ( state.syncRunning || syncInProgress ) ) {
			disabled = true;
		}
		$continue.prop( 'disabled', disabled );
	}

	function openPartial( partial ) {
		post( 'woosquare_wizard_render_partial', { partial: partial } ).done( function ( r ) {
			if ( ! r.success ) {
				return;
			}
			$submodal.html( r.data.html ).prop( 'hidden', false );
			$submodal.find( '[data-partial-close]' ).on( 'click', closePartial );
		} );
	}

	function closePartial() {
		$submodal.prop( 'hidden', true ).empty();
	}

	function openExitWizardConfirm( settingsUrl ) {
		post( 'woosquare_wizard_render_partial', { partial: 'exit-wizard-confirm' } ).done( function ( r ) {
			if ( ! r.success ) {
				return;
			}
			$submodal.html( r.data.html ).prop( 'hidden', false );
			$submodal.find( '#woosquare-wizard-exit-wizard-no' ).on( 'click', closePartial );
			$submodal.find( '#woosquare-wizard-exit-wizard-yes' ).on( 'click', function () {
				closePartial();
				clearDirty();
				closeWizard( { skipConnectionReload: !! settingsUrl } );
				if ( settingsUrl ) {
					window.location.href = settingsUrl;
				}
			} );
		} );
	}

	function openDisconnectConfirm() {
		post( 'woosquare_wizard_render_partial', { partial: 'disconnect-confirm' } ).done( function ( r ) {
			if ( ! r.success ) {
				return;
			}
			$submodal.html( r.data.html ).prop( 'hidden', false );
			$submodal.find( '#woosquare-wizard-disconnect-no' ).on( 'click', closePartial );
			$submodal.find( '#woosquare-wizard-disconnect-yes' ).on( 'click', function () {
				post( 'woosquare_wizard_disconnect' ).done( function ( res ) {
					if ( res.success ) {
						state = res.data;
						closePartial();
						clearDirty();
						loadStep( 'connect' );
					}
				} );
			} );
		} );
	}

	function tryCloseWizard() {
		openExitWizardConfirm();
	}

	function saveProductSelections() {
		var caller = syncDirection === 'wootosqu' ? 'listsaved_woo' : 'listsaved_square';
		var sync = collectSyncSelections();
		var categoryToggle = $( '#woosquare-wizard-sync-results .category-toggle' );
		return $.post( cfg.ajaxUrl, {
			action: 'listsaved',
			products: JSON.stringify( sync.product ),
			categories: JSON.stringify( sync.category ),
			saveto: caller === 'listsaved_square' ? 'square' : 'wooco',
			ajaxnonce: cfg.moduleNonce,
			categoryChecked: categoryToggle.length ? categoryToggle.is( ':checked' ) : false
		} );
	}

	function collectSyncSelections() {
		var sync = { product: [], category: [] };
		$( '#woosquare-wizard-sync-results #sync-product input:checkbox[name="woo_square_product"]:checked' ).each( function () {
			if ( $( this ).is( ':visible' ) ) {
				sync.product.push( $( this ).val() );
			}
		} );
		$( '#woosquare-wizard-sync-results #sync-category input:checkbox[name="woo_square_category"]:checked' ).each( function () {
			sync.category.push( $( this ).val() );
		} );
		return sync;
	}

	function refreshDashboardStats() {
		if ( ! cfg.dashboardNonce ) {
			return;
		}
		$.post( cfg.ajaxUrl, {
			action: 'woosquare_dashboard_refresh_stats',
			nonce: cfg.dashboardNonce
		} ).done( function ( r ) {
			if ( ! r.success || ! r.data.stat_cards ) {
				return;
			}
			r.data.stat_cards.forEach( function ( card, index ) {
				var $stat = $( '.woosquare-dashboard-stat-card' ).eq( index );
				if ( ! $stat.length ) {
					return;
				}
				if ( card.gateways && card.gateways.length ) {
					return;
				}
				$stat.find( '.woosquare-dashboard-stat-card__value' ).text( card.value );
				$stat.find( '.woosquare-dashboard-stat-card__subtext' ).text( card.subtext );
			} );
		} );
	}

	function updateSyncCount() {
		var sync = collectSyncSelections();
		var total = sync.product.length + sync.category.length;
		var $btn = $( '#woosquare-wizard-start-sync' );

		$( '#woosquare-wizard-sync-count' ).text( total + ' selected' );
		$btn
			.prop( 'disabled', total === 0 )
			.toggleClass( 'is-ready', total > 0 );
	}

	function normalizeSyncPanel( direction ) {
		var $results = $( '#woosquare-wizard-sync-results' );
		var $title = $results.find( '.pop-up-content > p' ).first();
		var titleText = $title.text().trim();
		if ( titleText ) {
			$( '#woosquare-wizard-sync-title' ).text( titleText );
		} else {
			$( '#woosquare-wizard-sync-title' ).text(
				direction === 'wootosqu'
					? 'Choose items to synchronize: WooCommerce to Square'
					: 'Choose items to synchronize: Square to WooCommerce'
			);
		}
		$( '#woosquare-wizard-sync-subtitle' ).text(
			'Pick the categories and products you want to include in the first sync.'
		);
		$( '#woosquare-wizard-sync-footer-hint' ).text(
			'Select a direction to fetch your latest products.'
		);
		$results.find( '.extcheck' ).val( 'Select/Unselect All' );
	}

	function bindSyncResults() {
		var $results = $( '#woosquare-wizard-sync-results' );
		$results.find( 'input:checkbox' ).off( 'change.wizard' ).on( 'change.wizard', function () {
			markDirty();
			updateSyncCount();
		} );
		$results.find( '.extcheck.extcat' ).off( 'click.wizard' ).on( 'click.wizard', function () {
			var $boxes = $results.find( '#sync-category input:checkbox[name="woo_square_category"]' );
			var allChecked = $boxes.length === $boxes.filter( ':checked' ).length;
			$boxes.prop( 'checked', ! allChecked );
			markDirty();
			updateSyncCount();
		} );
		$results.find( '.extcheck.extpro' ).off( 'click.wizard' ).on( 'click.wizard', function () {
			var $boxes = $results.find( '#sync-product input:checkbox[name="woo_square_product"]:visible' );
			var allChecked = $boxes.length === $boxes.filter( ':checked' ).length;
			$boxes.prop( 'checked', ! allChecked );
			markDirty();
			updateSyncCount();
		} );
		$results.find( '.category-toggle' ).off( 'change.wizard' ).on( 'change.wizard', function () {
			var caller = syncDirection === 'squtowoo' ? 'square' : 'woo';
			var selected = [];
			$results.find( '#sync-category input:checkbox[name="woo_square_category"]:checked' ).each( function () {
				selected.push( $( this ).val() );
			} );
			if ( $( this ).is( ':checked' ) && selected.length ) {
				wizardGetDataByCategory( selected, caller );
			}
		} );
		updateSyncCount();
	}

	function wizardGetDataByCategory( categories, caller ) {
		$.post( cfg.ajaxUrl, {
			action: 'get_data_by_category',
			selected_categories: categories,
			caller: caller,
			ajaxnonce: cfg.moduleNonce
		} );
	}

	function showSyncProcessingUI() {
		$( '#woosquare-wizard-sync-panel' ).prop( 'hidden', true );
		$( '#woosquare-wizard-sync-status' ).prop( 'hidden', false );
	}

	function hideSyncProcessingUI() {
		$( '#woosquare-wizard-sync-status' ).prop( 'hidden', true );
		$( '#woosquare-wizard-sync-panel' ).prop( 'hidden', false );
	}

	function showSyncError( message ) {
		var $err = $( '#woosquare-wizard-sync-error' );
		$err.text( message ).prop( 'hidden', false );
	}

	function loadSyncData( direction ) {
		syncDirection = direction;
		var action = direction === 'wootosqu' ? 'get_non_sync_woo_data' : 'get_non_sync_square_data';
		var $results = $( '#woosquare-wizard-sync-results' );
		var $empty = $( '#woosquare-wizard-sync-empty' );

		$( '#woosquare-wizard-sync-error' ).prop( 'hidden', true );
		$( '#woosquare-wizard-sync-subtitle' ).text( 'Loading categories and products…' );
		$results.hide().empty();
		$empty.show();
		$( '#woosquare-wizard-start-sync' ).prop( 'disabled', true ).removeClass( 'is-ready' );

		$.get( cfg.ajaxUrl, {
			action: action,
			woosquare_popup_nonce: cfg.moduleNonce
		} ).done( function ( response ) {
			var parsed;
			try {
				parsed = typeof response === 'string' ? JSON.parse( response ) : response;
			} catch ( e ) {
				showSyncError( 'Unable to load sync data.' );
				return;
			}
			if ( parsed.error ) {
				showSyncError( parsed.error );
				return;
			}
			if ( ! parsed.data ) {
				$( '#woosquare-wizard-sync-subtitle' ).text( 'No items found to synchronize.' );
				return;
			}
			$empty.hide();
			$results.html( parsed.data ).show();
			normalizeSyncPanel( direction );
			bindSyncResults();
			markDirty();
		} ).fail( function () {
			showSyncError( 'Unable to load sync data.' );
		} );
	}

	function syncCategoryOrProduct( caller, target, sync ) {
		var currentId = sync[ target ].shift();
		if ( ! currentId ) {
			if ( target === 'category' ) {
				syncCategoryOrProduct( caller, 'product', sync );
			} else {
				terminateWizardSync( caller );
			}
			return;
		}
		var action = caller === 'woo' ? 'sync_woo_' + target + '_to_square' : 'sync_square_' + target + '_to_woo';
		$.ajax( {
			type: 'POST',
			url: cfg.ajaxUrl,
			data: {
				action: action,
				id: currentId,
				ajaxnonce: cfg.moduleNonce
			},
			complete: function () {
				syncCategoryOrProduct( caller, target, sync );
			}
		} );
	}

	function terminateWizardSync( caller ) {
		$.post( cfg.ajaxUrl, { action: 'terminate_manual_' + caller + '_sync' } ).always( function () {
			syncInProgress = false;
			state.syncRunning = false;
			stopSyncPoll();
			hideSyncProcessingUI();
			refreshDashboardStats();
			refreshState( 'products' );
		} );
	}

	function startWizardSync() {
		if ( ! syncDirection ) {
			return;
		}
		var caller = syncDirection === 'wootosqu' ? 'woo' : 'square';
		var sync = collectSyncSelections();
		var action = caller === 'woo' ? 'woo_to_square' : 'square_to_woo';

		syncInProgress = true;
		state.syncRunning = true;
		showSyncProcessingUI();
		updateFooter();
		$( '#woosquare-wizard-start-sync' ).prop( 'disabled', true ).text( 'Processing…' );

		$.get( cfg.ajaxUrl, { action: 'start_manual_' + action + '_sync' } ).done( function ( response ) {
			if ( String( response ).trim() === '1' ) {
				startSyncPoll();
				syncCategoryOrProduct( caller, 'category', sync );
			} else {
				syncInProgress = false;
				state.syncRunning = false;
				hideSyncProcessingUI();
				showSyncError( response || 'Unable to start sync.' );
				$( '#woosquare-wizard-start-sync' ).text( 'Start Synchronization' );
				updateSyncCount();
				updateFooter();
			}
		} ).fail( function () {
			syncInProgress = false;
			state.syncRunning = false;
			hideSyncProcessingUI();
			showSyncError( 'Unable to start sync.' );
			$( '#woosquare-wizard-start-sync' ).text( 'Start Synchronization' );
			updateSyncCount();
			updateFooter();
		} );
	}

	function cancelWizardSync() {
		var caller = syncDirection === 'squtowoo' ? 'square' : 'woo';
		if ( ! syncDirection && state.syncRunning ) {
			caller = 'woo';
		}
		$.post( cfg.ajaxUrl, { action: 'terminate_manual_' + caller + '_sync' } ).done( function () {
			syncInProgress = false;
			state.syncRunning = false;
			stopSyncPoll();
			hideSyncProcessingUI();
			refreshDashboardStats();
			refreshState( 'products' );
		} );
	}

	function startSyncPoll() {
		stopSyncPoll();
		syncPollTimer = setInterval( function () {
			post( 'woosquare_wizard_sync_status' ).done( function ( r ) {
				if ( ! r.success ) {
					return;
				}
				var wasRunning = state.syncRunning;
				state.syncRunning = r.data.syncRunning;
				if ( wasRunning && ! state.syncRunning && ! syncInProgress ) {
					stopSyncPoll();
					refreshDashboardStats();
				}
				updateFooter();
			} );
		}, 2500 );
	}

	function stopSyncPoll() {
		if ( syncPollTimer ) {
			clearInterval( syncPollTimer );
			syncPollTimer = null;
		}
	}

	function bindProductsStep( $step ) {
		$step.find( '.woosquare-wizard-direction__btn' ).off( 'click' ).on( 'click', function () {
			$step.find( '.woosquare-wizard-direction__btn' ).removeClass( 'is-active' );
			$( this ).addClass( 'is-active' );
			loadSyncData( $( this ).data( 'direction' ) );
		} );

		$step.find( '#woosquare-wizard-start-sync' ).off( 'click' ).on( 'click', startWizardSync );
		$step.find( '#woosquare-wizard-cancel-sync' ).off( 'click' ).on( 'click', cancelWizardSync );

		if ( state.syncRunning ) {
			startSyncPoll();
			return;
		}

		var $defaultBtn = $step.find(
			'.woosquare-wizard-direction__btn[data-direction="' + defaultProductSyncDirection + '"]'
		);
		if ( $defaultBtn.length ) {
			$step.find( '.woosquare-wizard-direction__btn' ).removeClass( 'is-active' );
			$defaultBtn.addClass( 'is-active' );
			loadSyncData( defaultProductSyncDirection );
		}
	}

	function bindStepEvents() {
		var $step = $content.find( '[data-step="' + currentStep + '"]' );
		var num = stepIndex( currentStep ) + 1;
		var total = state.steps.length;
		$step.find( '.woosquare-wizard-step-num' ).text( num + ' OF ' + total );

		$step.find( '[data-env]' ).off( 'click' ).on( 'click', function () {
			var env = $( this ).data( 'env' );
			var status = env === 'sandbox' ? 'enable_sandbox' : 'enable_production';
			$step.find( '[data-env]' ).removeClass( 'is-active' );
			$( this ).addClass( 'is-active' );
			$step.find( '[data-env-note]' ).prop( 'hidden', true );
			$step.find( '[data-env-note="' + env + '"]' ).prop( 'hidden', false );
			showWizardLoader();
			$.post( cfg.ajaxUrl, {
				action: 'enable_mode_checker',
				status: status,
				mode_checker_nonce: cfg.modeNonce
			} ).done( function ( res ) {
				try {
					var parsed = typeof res === 'string' ? JSON.parse( res ) : res;
					if ( parsed.status ) {
						refreshState( currentStep, { skipLoader: true } );
						return;
					}
				} catch ( e ) {
					refreshState( currentStep, { skipLoader: true } );
					return;
				}
				hideWizardLoader();
			} ).fail( function () {
				hideWizardLoader();
			} );
		} );

		$step.find( '#woosquare-wizard-disconnect' ).off( 'click' ).on( 'click', openDisconnectConfirm );

		$step.find( '#woosquare-wizard-refresh-locations' ).off( 'click' ).on( 'click', function () {
			post( 'woosquare_wizard_refresh_locations' ).done( function ( r ) {
				if ( r.success ) {
					state = r.data;
					loadStep( 'location' );
				}
			} );
		} );

		$( document ).off( 'mousedown.woosquareLocationSelect' );

		var $locationSelect = $step.find( '#woosquare-wizard-location-select' );
		if ( $locationSelect.length ) {
			$locationSelect
				.off( 'blur change mousedown' )
				.on( 'mousedown', function () {
					$( this ).closest( '.woosquare-wizard-location-select-wrap' ).toggleClass( 'is-open' );
				} )
				.on( 'blur', function () {
					$( this ).closest( '.woosquare-wizard-location-select-wrap' ).removeClass( 'is-open' );
				} )
				.on( 'change', function () {
					var $select = $( this );
					var id = $select.val();

					$select.closest( '.woosquare-wizard-location-select-wrap' ).removeClass( 'is-open' );
					$select.toggleClass( 'has-value', !! id );

					if ( ! id ) {
						return;
					}
					post( 'woosquare_wizard_save_location', { location_id: id } ).done( function ( r ) {
						if ( r.success ) {
							state = r.data;
							updateFooter();
						}
					} );
				} );

			$( document ).on( 'mousedown.woosquareLocationSelect', function ( e ) {
				if ( ! $( e.target ).closest( '.woosquare-wizard-location-select-wrap' ).length ) {
					$( '.woosquare-wizard-location-select-wrap' ).removeClass( 'is-open' );
				}
			} );
		}

		$step.find( '.woosquare-wizard-location-card' ).off( 'click' ).on( 'click', function () {
			var id = $( this ).data( 'location-id' );
			post( 'woosquare_wizard_save_location', { location_id: id } ).done( function ( r ) {
				if ( r.success ) {
					state = r.data;
					$step.find( '.woosquare-wizard-location-card' ).removeClass( 'is-selected' );
					$( this ).addClass( 'is-selected' );
					updateFooter();
				}
			}.bind( this ) );
		} );

		$step.find( '.woosquare-wizard-module-toggle' ).off( 'change' ).on( 'change', function () {
			var id = $( this ).data( 'module-id' );
			var on = $( this ).is( ':checked' );
			$( this ).closest( '.woosquare-wizard-module-card' ).toggleClass( 'woosquare-wizard-module-card--highlight', on );
			$.post( cfg.ajaxUrl, {
				action: 'en_plugin',
				nonce: cfg.moduleNonce,
				pluginid: 'myonoffswitch_' + id,
				status: on ? 'enab' : 'disab'
			} ).done( function () {
				if ( 'woosquare_payment' === id && on ) {
					enableSquareGatewayForWizardModule().done( function ( r ) {
						if ( r.success ) {
							state = r.data;
						}
						refreshState( currentStep );
					} ).fail( function () {
						refreshState( currentStep );
					} );
					return;
				}
				refreshState( currentStep );
			} );
		} );

		$step.find( '[data-pro-link]' ).off( 'click' ).on( 'click', function () {
			window.open( cfg.pricingUrl, '_blank' );
		} );

		$step.find( '[data-wizard-exit-settings-url]' ).off( 'click' ).on( 'click', function () {
			openExitWizardConfirm( $( this ).attr( 'data-wizard-exit-settings-url' ) );
		} );

		$step.find( '[data-wizard-partial]' ).off( 'click' ).on( 'click', function () {
			openPartial( $( this ).data( 'wizard-partial' ) );
		} );

		$step.find( '.woosquare-wizard-payment-toggle' ).off( 'change' ).on( 'change', function () {
			var payload = {};
			$step.find( '.woosquare-wizard-payment-toggle' ).each( function () {
				payload[ $( this ).data( 'payment-key' ) ] = $( this ).is( ':checked' ) ? 1 : 0;
			} );
			post( 'woosquare_wizard_save_payments', { payments: payload } ).done( function ( r ) {
				if ( r.success ) {
					state = r.data;
					loadStep( 'payments' );
				}
			} );
		} );

		if ( currentStep === 'products' ) {
			bindProductsStep( $step );
		}
	}

	function loadStep( step, options ) {
		options = options || {};
		currentStep = step;
		if ( step !== 'products' ) {
			stopSyncPoll();
			syncInProgress = false;
			syncDirection = null;
		}
		if ( ! options.skipLoader ) {
			showWizardLoader();
		}
		post( 'woosquare_wizard_render_step', { step: step } ).done( function ( r ) {
			if ( ! r.success ) {
				return;
			}
			$content.html( r.data.html );
			renderProgress();
			bindStepEvents();
			updateFooter();
		} ).always( function () {
			hideWizardLoader();
		} );
	}

	function refreshState( step, options ) {
		options = options || {};
		if ( step && ! options.skipLoader ) {
			showWizardLoader();
		}
		post( 'woosquare_wizard_get_state' ).done( function ( r ) {
			if ( ! r.success ) {
				if ( step ) {
					hideWizardLoader();
				}
				return;
			}
			state = r.data;
			if ( step ) {
				if ( state.steps.indexOf( step ) === -1 ) {
					step = state.steps[ Math.max( 0, Math.min( stepIndex( currentStep ), state.steps.length - 1 ) ) ] || 'connect';
				}
				loadStep( step, { skipLoader: true } );
			} else {
				updateFooter();
			}
		} ).fail( function () {
			if ( step ) {
				hideWizardLoader();
			}
		} );
	}

	function openWizard( step ) {
		showWizardLoader();
		$root.prop( 'hidden', false ).attr( 'aria-hidden', 'false' );
		$( 'body' ).addClass( 'woosquare-wizard-open' );
		post( 'woosquare_wizard_get_state' ).done( function ( r ) {
			if ( ! r.success ) {
				hideWizardLoader();
				return;
			}
			state = r.data;
			dashboardConnectedOnOpen = !! state.connected;
			clearDirty();
			loadStep( step || state.steps[0] || 'connect', { skipLoader: true } );
		} ).fail( function () {
			hideWizardLoader();
		} );
	}

	function closeWizard( options ) {
		options = options || {};
		stopSyncPoll();
		syncInProgress = false;
		hideWizardLoader();
		$root.prop( 'hidden', true ).attr( 'aria-hidden', 'true' );
		$( 'body' ).removeClass( 'woosquare-wizard-open' );
		closePartial();
		clearDirty();

		if (
			! options.skipConnectionReload
			&& state
			&& null !== dashboardConnectedOnOpen
			&& !! state.connected !== dashboardConnectedOnOpen
		) {
			window.location.reload();
			return;
		}
		dashboardConnectedOnOpen = null;
	}

	function goNext() {
		if ( currentStep === 'review' ) {
			showWizardLoader();
			post( 'woosquare_wizard_complete' ).done( function ( r ) {
				if ( r.success ) {
					closeWizard();
					window.location.href = r.data.redirect;
					return;
				}
				hideWizardLoader();
			} ).fail( function () {
				hideWizardLoader();
			} );
			return;
		}
		var idx = stepIndex( currentStep );
		if ( idx >= 0 && idx < state.steps.length - 1 ) {
			loadStep( state.steps[ idx + 1 ] );
		}
	}

	function goBack() {
		var idx = stepIndex( currentStep );
		if ( idx > 0 ) {
			loadStep( state.steps[ idx - 1 ] );
		}
	}

	$( document ).ready( function () {
		$( '#woosquare-open-setup-wizard' ).on( 'click', function () {
			openWizard( 'connect' );
		} );

		$root.on( 'click', '[data-wizard-close]', function () {
			tryCloseWizard();
		} );

		$continue.on( 'click', goNext );
		$back.on( 'click', goBack );
		$skip.on( 'click', goNext );

		if ( cfg.autoOpen ) {
			openWizard( cfg.initialStep || 'connect' );
			if ( window.history.replaceState ) {
				var url = new URL( window.location.href );
				url.searchParams.delete( 'wizard' );
				url.searchParams.delete( 'step' );
				window.history.replaceState( {}, '', url.toString() );
			}
		}
	} );
}( jQuery ) );
