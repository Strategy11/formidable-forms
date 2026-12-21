/**
 * Small event helpers shared by every admin screen.
 */

function triggerSubmit( form ) {
	const button = form.ownerDocument.createElement( 'input' );
	button.style.display = 'none';
	button.type = 'submit';
	form.append( button );
	button.click();
	button.remove();
}

function triggerChange( element ) {
	jQuery( element ).trigger( 'change' );
}

/**
 * Dispatch a plain event that does not bubble and can be cancelled.
 *
 * @param {HTMLElement} element The element to dispatch on.
 * @param {string}      event   The event type.
 * @return {void}
 */
function triggerEvent( element, event ) {
	element.dispatchEvent( new Event( event, { bubbles: false, cancelable: true } ) );
}

function stopPropagation( e ) {
	e.stopPropagation();
}

/**
 * Entry fields can contain form-author CSS classes. Keep admin command handlers
 * outside the editable form content, while allowing the entry sidebar and header.
 *
 * @param {Function} handler Admin control handler.
 * @return {Function} Delegated event handler.
 */
function outsideEntryFields( handler ) {
	return function( event ) {
		if ( ! event.target.closest( '#form_entries_page .frm-fields' ) ) {
			return handler.call( this, event );
		}
	};
}

/**
 * Remove the WordPress "leave site?" prompts before a Formidable form is submitted.
 *
 * @return {void}
 */
function removeWPUnload() {
	window.onbeforeunload = null;
	const $window = jQuery( window );
	$window.off( 'beforeunload.widgets' );
	$window.off( 'beforeunload.edit-post' );
}

module.exports = {
	outsideEntryFields,
	removeWPUnload,
	stopPropagation,
	triggerChange,
	triggerEvent,
	triggerSubmit,
};
