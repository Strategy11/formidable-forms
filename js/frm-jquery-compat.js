/**
 * Keep jQuery event handlers working with formidable.js, which does not use jQuery.
 *
 * This loads only when jQuery is on the page. It routes the frmFrontForm event helpers
 * through jQuery, as formidable.js did before it dropped jQuery:
 * - Handlers bound with jQuery get the extra arguments, like
 *   jQuery( document ).on( 'frmFormComplete', function( event, form, response ) {} ).
 * - Lite's handlers still run for events triggered with jQuery, like
 *   jQuery( field ).trigger( 'change' ) or jQuery( document ).trigger( 'frmAfterAddRow' ).
 * - jQuery( document ).off( 'submit.formidable' ) still removes Lite's submit handler.
 *
 * @since x.x
 *
 * @param {Function} $ jQuery.
 */
( function( $ ) {
	'use strict';

	if ( ! $ || ! window.frmFrontForm || 'function' !== typeof window.frmFrontForm.setEventAdapter ) {
		return;
	}

	/**
	 * Arguments that jQuery handlers got as jQuery objects before formidable.js dropped jQuery.
	 * formidable.js passes elements, so wrap them again for those handlers.
	 */
	const legacyArgs = {
		frmAddFieldError: args => [ $( args[ 0 ] ), ...args.slice( 1 ) ]
	};

	/**
	 * Check if an event type is a browser event, like change or click, rather than a custom one.
	 *
	 * @param {HTMLElement|Document|Window} element The element the event is triggered on.
	 * @param {string}                      type    The event type.
	 * @return {boolean} True for a browser event.
	 */
	function isBrowserEvent( element, type ) {
		return `on${ type }` in element;
	}

	window.frmFrontForm.setEventAdapter( {
		on( elements, events, selector, handler ) {
			$( elements ).on( events, selector || null, handler );
		},

		off( elements, events, selector, handler ) {
			$( elements ).off( events, selector, handler );
		},

		trigger( element, type, args, props ) {
			const jQueryArgs = legacyArgs[ type ] ? legacyArgs[ type ]( args ) : args;
			$( element ).trigger( $.Event( type, props ), jQueryArgs );

			if ( isBrowserEvent( element, type ) ) {
				// jQuery triggered browser events this way before, so keep it to jQuery handlers and the element's own method.
				return;
			}

			// Let native listeners hear custom events too. jQuery skips its own handlers while
			// jQuery.event.triggered names the type, so they do not run twice.
			$.event.triggered = type;
			try {
				window.frmFrontForm.dispatchNativeEvent( element, type, args, props );
			} finally {
				$.event.triggered = undefined;
			}
		}
	} );
}( window.jQuery ) );
