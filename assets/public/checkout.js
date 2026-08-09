( function ( $ ) {
	'use strict';

	var config = window.customerClubWalletCheckout || {};
	var busy = false;

	$( document.body ).on( 'click', '[data-wallet-checkout] [data-wallet-action]', function () {
		var button = this;
		var panel = button.closest( '[data-wallet-checkout]' );
		var status = panel ? panel.querySelector( '[data-wallet-status]' ) : null;

		if ( ! panel || busy ) {
			return;
		}

		busy = true;
		panel.classList.add( 'is-loading' );
		if ( status ) {
			status.textContent = config.working || '';
		}

		$.post( config.ajaxUrl, {
			action: 'customer_club_wallet_apply_balance',
			nonce: config.nonce,
			mode: button.getAttribute( 'data-wallet-action' ) || 'apply'
		} ).done( function ( response ) {
			if ( response && response.success ) {
				$( document.body ).trigger( 'update_checkout' );
			} else if ( status ) {
				status.textContent = response && response.data && response.data.message ? response.data.message : config.failed;
			}
		} ).fail( function () {
			if ( status ) {
				status.textContent = config.failed || '';
			}
		} ).always( function () {
			busy = false;
			panel.classList.remove( 'is-loading' );
		} );
	} );
}( jQuery ) );
