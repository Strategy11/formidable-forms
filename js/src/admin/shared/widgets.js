/**
 * Remove buttons (data-removeid) for logic rows, form actions and other repeatable rows, and the
 * collapsible widgets that form actions are drawn in.
 */

const { checkActiveAction } = require( '../formActions' );
const { triggerLogicRowEvent } = require( './logicRows' );
const { uncheckToggleOnElementRemoval } = require( './toggles' );

const PAYMENT_ACTIONS = [ 'stripe', 'square', 'paypal' ];

function initAutocomplete( container ) {
	frmDom.autocomplete.initSelectionAutocomplete( container );
}

/**
 * Checks if an event on a form action header should open or close the action.
 *
 * A click triggered on the header itself only loads the settings, so code that loads an action
 * before copying it does not open it. A click inside the header, or Enter or Space on it, toggles it.
 * Clicks on the duplicate and delete icons and on the on/off toggle do not.
 *
 * @since x.x
 *
 * @param {Event}       event  The click or keydown event.
 * @param {HTMLElement} header The form action's .widget-top element.
 * @return {boolean} True if the action should open or close.
 */
function shouldToggleFormAction( event, header ) {
	if ( 'keydown' === event.type ) {
		return true;
	}

	const { target } = event;

	if ( ! target || target === header || 'function' !== typeof target.closest || ! header.contains( target ) ) {
		return false;
	}

	return ! target.closest( '.frm_email_icons, .frm_toggle' );
}

/**
 * @since 6.31
 *
 * @param {string} deletedType
 *
 * @return {void}
 */
function maybeEnableOtherPaymentActions( deletedType ) {
	if ( 'payment' !== deletedType ) {
		return;
	}

	PAYMENT_ACTIONS.forEach( action => checkActiveAction( action ) );
}

function afterActionRemoved( type ) {
	checkActiveAction( type );
	maybeEnableOtherPaymentActions( type );

	if ( ! document.querySelector( '.frm_form_action_settings' ) ) {
		document.querySelector( '.frm-no-actions-message' )?.classList.remove( 'frm_hidden' );
	}

	wp.hooks.doAction( 'frm_after_action_removed', { type } );
}

/**
 * @param {Object}   deps
 * @param {Function} deps.confirmLinkClick    Opens the confirm modal for a data-frmverify link.
 * @param {Function} deps.fieldUpdated        Marks the form as changed.
 * @param {Function} deps.initiateMultiselect Sets up multiselect dropdowns.
 * @param {Function} deps.popCalcFields       Fills the calculation field lists.
 * @param {Function} deps.showInputIcon       Adds the shortcode icon to inputs.
 * @return {Object} The remove and widget handlers.
 */
function createWidgets( { confirmLinkClick, fieldUpdated, initiateMultiselect, popCalcFields, showInputIcon } ) {
	function removeThisTag() {
		/*jshint validthis:true */
		if ( parseInt( this.getAttribute( 'data-skip-frm-js' ) ) || confirmLinkClick( this ) === false ) {
			return;
		}

		const deleteButton = jQuery( this );
		const id = deleteButton.attr( 'data-removeid' );
		let show = deleteButton.attr( 'data-showlast' ) ?? '';
		let hide = deleteButton.attr( 'data-hidelast' ) ?? '';
		let removeMore = deleteButton.attr( 'data-removemore' );

		if ( show !== '' ) {
			if ( deleteButton.closest( '.frm_add_remove' ).find( '.frm_remove_tag:visible' ).length > 1 ) {
				show = '';
				hide = '';
			}
		} else if ( id.indexOf( 'frm_postmeta_' ) === 0 ) {
			if ( jQuery( '#frm_postmeta_rows .frm_postmeta_row' ).length < 2 ) {
				show = '.frm_add_postmeta_row.button';
			}
			const $lastOtherRow = jQuery( '.frm_toggle_cf_opts' ).length ? jQuery( `#frm_postmeta_rows .frm_postmeta_row:not(#${ id })` ).last() : [];
			if ( $lastOtherRow.length ) {
				if ( show !== '' ) {
					show += ',';
				}
				show += `#${ $lastOtherRow.attr( 'id' ) } .frm_toggle_cf_opts`;
			}
		}

		const fadeEle = document.getElementById( id );
		const $fadeEle = jQuery( fadeEle );
		const logicRowsContainer = fadeEle?.classList.contains( 'frm_logic_row' ) ? fadeEle.closest( '[id^="frm_logic_row_"]' ) : null;
		$fadeEle.fadeOut( 300, function() {
			if ( fadeEle.classList.contains( 'frm_form_action_settings' ) ) {
				const nextRow = fadeEle.nextElementSibling || fadeEle.previousElementSibling;
				const focusTarget = nextRow?.querySelector( '.widget-action' ) || document.querySelector( '.js-frm-browse-actions' );
				focusTarget?.focus();
			}
			$fadeEle.remove();
			fieldUpdated();

			if ( logicRowsContainer ) {
				triggerLogicRowEvent( 'frm_logic_row_removed', fadeEle, logicRowsContainer, deleteButton.get( 0 ) );
			}

			if ( hide !== '' ) {
				jQuery( hide ).hide();
				uncheckToggleOnElementRemoval( hide );
			}

			if ( show !== '' ) {
				jQuery( `${ show } a,${ show }` ).removeClass( 'frm_hidden' ).fadeIn( 'slow' );
			}

			const actionSettings = this.closest( '.frm_form_action_settings' );
			if ( actionSettings ) {
				afterActionRemoved( actionSettings.querySelector( '.frm_action_name' ).value );
			}
			document.querySelector( '.tooltip' )?.remove();
		} );

		if ( removeMore !== undefined ) {
			removeMore = jQuery( removeMore );
			removeMore.fadeOut( 400, function() {
				removeMore.remove();
			} );
		}

		if ( show !== '' ) {
			jQuery( this ).closest( '.frm_logic_rows' ).fadeOut( 'slow' );
		}

		/**
		 * Fires after a tag element has been removed in the admin interface.
		 *
		 * @param {string}      id      The ID of the removed element
		 * @param {HTMLElement} fadeEle The removed element that was faded out
		 */
		wp.hooks.doAction( 'frm_admin_tag_removed', id, fadeEle );

		return false;
	}

	function clickWidget( event, b ) {
		/*jshint validthis:true */
		if ( b === undefined ) {
			b = this;
		}

		popCalcFields( b, false );

		const cont = jQuery( b ).closest( '.frm_form_action_settings' );
		const { target } = event;

		if ( cont.length && target !== undefined ) {
			const { className } = target.parentElement;
			if ( 'string' === typeof className ) {
				if ( className.includes( 'frm_email_icons' ) || className.includes( 'frm_toggle' ) ) {
					// clicking on delete icon shouldn't open it
					event.stopPropagation();
					return;
				}
			}
		}

		let inside = cont.children( '.widget-inside' );

		if ( cont.length && inside.find( 'p, div, table' ).length < 1 ) {
			const actionId = cont.find( 'input[name$="[ID]"]' ).val();
			const actionType = cont.find( 'input[name$="[post_excerpt]"]' ).val();
			if ( actionType ) {
				inside.html( '<span class="frm-wait frm_spinner"></span>' );
				cont.find( '.spinner' ).fadeIn( 'slow' );
				jQuery.ajax( {
					type: 'POST',
					url: ajaxurl,
					data: {
						action: 'frm_form_action_fill',
						action_id: actionId,
						action_type: actionType,
						nonce: frmGlobal.nonce
					},
					success( html ) {
						inside.html( html );
						initiateMultiselect();
						showInputIcon( `#${ cont.attr( 'id' ) }` );
						initAutocomplete( inside );
						jQuery( b ).trigger( 'frm-action-loaded' );

						/**
						 * Fires after filling form action content when opening.
						 *
						 * @since 5.5.4
						 *
						 * @param {Object} insideElement JQuery object of form action inside element.
						 */
						wp.hooks.doAction( 'frm_filled_form_action', inside );
					}
				} );
			}
		}

		jQuery( b ).closest( '.frm_field_box' ).siblings().find( '.widget-inside' ).slideUp( 'fast' );

		if ( cont.length && shouldToggleFormAction( event, b ) ) {
			toggleFormAction( cont );
			return;
		}

		if ( ( b.className !== undefined && b.className.includes( 'widget-action' ) ) || jQuery( b ).closest( '.start_divider' ).length < 1 ) {
			return;
		}

		inside = jQuery( b ).closest( 'div.widget' ).children( '.widget-inside' );
		if ( inside.is( ':hidden' ) ) {
			inside.slideDown( 'fast' );
		} else {
			inside.slideUp( 'fast' );
		}
	}

	/**
	 * Opens a closed form action, or closes an open one.
	 *
	 * @since x.x
	 *
	 * @param {jQuery} $action The form action's .widget element.
	 * @return {void}
	 */
	function toggleFormAction( $action ) {
		const $inside = $action.children( '.widget-inside' );
		const $toggleButton = $action.find( '.widget-top button.widget-action' );

		// Set aria-expanded before the animation so screen readers announce the new state.
		if ( $inside.is( ':hidden' ) ) {
			$toggleButton.attr( 'aria-expanded', 'true' );
			$inside.slideDown( 'fast', () => $action.addClass( 'open' ) );
			return;
		}

		$toggleButton.attr( 'aria-expanded', 'false' );
		$inside.slideUp( 'fast', () => $action.removeClass( 'open' ) );
	}

	/**
	 * Adds keyboard support for form action widgets and their icons.
	 *
	 * @since 6.31
	 *
	 * @param {jQuery} wrapClass Delegated jQuery scope for the current page wrap.
	 * @return {void}
	 */
	function bindFormActionsKeyboardHandlers( wrapClass ) {
		// Expand/collapse the widget on Enter or Space when the header itself is focused.
		wrapClass.on( 'keydown', '.widget-top', event => {
			// Ignore keys bubbling up from focusable descendants (toggle, delete, duplicate, arrow button).
			if ( event.currentTarget !== event.target ) {
				return;
			}

			if ( event.key === 'Enter' || event.key === ' ' ) {
				event.preventDefault();
				clickWidget( event, event.currentTarget );
			}
		} );

		/**
		 * Builds a delegated keydown handler that forwards a specific key to a native click.
		 *
		 * @param {string} key The `KeyboardEvent.key` value that should activate the target.
		 * @return {Function} jQuery event handler.
		 */
		const activateOnKey = key => event => {
			if ( event.key !== key ) {
				return;
			}

			event.preventDefault();
			event.currentTarget.click();
		};

		// `<a>` icons activate on Enter natively, so only Space needs to be wired up.
		wrapClass.on( 'keydown', '.frm_actions_list .frm_single_action, .frm_form_action_settings .frm_duplicate_form_action, .frm_form_action_settings .frm_remove_form_action', activateOnKey( ' ' ) );

		// The post-status toggle's label already handles Space, so only Enter needs to be wired up.
		wrapClass.on( 'keydown', '.frm_form_action_settings .frm_toggle', activateOnKey( 'Enter' ) );
	}

	return {
		bindFormActionsKeyboardHandlers,
		clickWidget,
		removeThisTag,
	};
}

module.exports = {
	createWidgets,
	initAutocomplete,
	shouldToggleFormAction,
};
