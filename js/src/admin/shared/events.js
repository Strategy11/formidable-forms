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
	removeWPUnload,
	stopPropagation,
	triggerChange,
	triggerEvent,
	triggerSubmit,
};
