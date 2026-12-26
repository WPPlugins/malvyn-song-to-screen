/**
 * Malvyn Song to Screen — settings page behaviour: colour
 * picker init and the "Test connection" button (AJAX to
 * msts_test_connection).
 */
( function ( $ ) {
	'use strict';

	$( function () {
		if ( $.fn.wpColorPicker ) {
			$( '.msts-color-picker' ).wpColorPicker();
		}

		var $button = $( '#msts-test-connection' );
		var $result = $( '#msts-test-result' );
		if ( ! $button.length || ! window.mstsAdmin ) {
			return;
		}

		$button.on( 'click', function () {
			$result
				.removeClass( 'msts-test-ok msts-test-error' )
				.text( window.mstsAdmin.strings.testing );
			$button.prop( 'disabled', true );

			$.post( window.mstsAdmin.ajaxUrl, {
				action: 'msts_test_connection',
				nonce: window.mstsAdmin.nonce
			} )
				.done( function ( payload ) {
					if ( payload && payload.success ) {
						$result
							.addClass( 'msts-test-ok' )
							.text(
								'Connected: ' +
									payload.data.account_name +
									' — ' +
									payload.data.balance_credits +
									' credits'
							);
					} else {
						$result
							.addClass( 'msts-test-error' )
							.text(
								( payload && payload.data && payload.data.message ) ||
									window.mstsAdmin.strings.failed
							);
					}
				} )
				.fail( function () {
					$result.addClass( 'msts-test-error' ).text( window.mstsAdmin.strings.failed );
				} )
				.always( function () {
					$button.prop( 'disabled', false );
				} );
		} );
	} );
} )( jQuery );
