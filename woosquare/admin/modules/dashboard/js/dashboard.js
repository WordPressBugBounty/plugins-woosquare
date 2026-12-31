/**
 * WC Shop Sync Dashboard — admin notice placement on dashboard screens.
 */
( function ( $ ) {
	'use strict';

	function relocateAdminNotices() {
		var $wrap = $( '.woosquare-dashboard-wrap' );
		var $slot = $( '#woosquare-dashboard-admin-notices' );
		if ( ! $wrap.length || ! $slot.length ) {
			return;
		}
		$wrap.children( '.notice, .updated, .error' ).appendTo( $slot );
	}

	$( relocateAdminNotices );
	$( window ).on( 'load', relocateAdminNotices );
}( jQuery ) );