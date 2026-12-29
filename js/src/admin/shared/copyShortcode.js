/**
 * Copy buttons for shortcodes, shared by every Formidable admin screen.
 *
 * Print a button with `FrmAppHelper::copy_shortcode_button()`, or build one with the
 * `frm-copy-shortcode` class and a `data-frm-copy` attribute that holds the text to copy.
 * The older `frm_gc_copy_shortcode` class from the Gated Content action still works.
 *
 * One delegated listener handles every button, including buttons added after the page
 * loads. The button is a real `<button>`, so Enter and Space reach the same click handler.
 *
 * @since 7.3
 */

const COPY_BUTTON_SELECTOR = '.frm-copy-shortcode, .frm_gc_copy_shortcode';
const COPIED_CLASS = 'is-copied';
const COPIED_STATE_DURATION = 1600;

/**
 * The timer that restores each button after its "copied" state, so a second click restarts it.
 *
 * @type {WeakMap<HTMLElement, number>}
 */
const resetTimers = new WeakMap();

let isListening = false;

/**
 * Copies text with the textarea and execCommand fallback, for browsers that block the Clipboard API.
 *
 * @since 7.3
 *
 * @param {string}      text   The text to copy.
 * @param {HTMLElement} button The copy button, used to place the temporary textarea.
 * @return {boolean} True when the browser reports the copy worked.
 */
function copyWithFallback( text, button ) {
	const textarea = frmDom.tag( 'textarea' );
	textarea.value = text;
	textarea.setAttribute( 'readonly', '' );
	textarea.style.cssText = 'position:fixed;opacity:0;';
	button.after( textarea );
	textarea.select();

	let copied = false;
	try {
		copied = document.execCommand( 'copy' );
	} catch ( error ) {
		copied = false;
	}

	textarea.remove();
	// Selecting the textarea moved focus away, so put it back on the button.
	button.focus();

	return copied;
}

/**
 * Copies text to the clipboard.
 *
 * @since 7.3
 *
 * @param {string}      text   The text to copy.
 * @param {HTMLElement} button The copy button.
 * @return {Promise<boolean>} True when the text reached the clipboard.
 */
async function copyText( text, button ) {
	if ( navigator.clipboard?.writeText ) {
		try {
			await navigator.clipboard.writeText( text );
			return true;
		} catch ( error ) {
			// Access was denied, so try the fallback below.
		}
	}

	return copyWithFallback( text, button );
}

/**
 * Shows the "copied" state on a button, announces it, and restores the button afterwards.
 *
 * Adds `.is-copied` so the CSS swaps the copy icon for a check mark, and swaps the
 * accessible name, which the tooltip reads, to the copied label.
 *
 * @since 7.3
 *
 * @param {HTMLElement} button The copy button.
 * @return {void}
 */
function showCopied( button ) {
	const { __ } = wp.i18n;
	const copiedLabel = button.dataset.copiedLabel || __( 'Copied!', 'formidable' );

	// Remember the real label once, so a second click during the copied state cannot overwrite it.
	if ( undefined === button.dataset.frmCopyLabel ) {
		button.dataset.frmCopyLabel = button.getAttribute( 'aria-label' ) ?? '';
	}

	button.classList.add( COPIED_CLASS );
	button.setAttribute( 'aria-label', copiedLabel );
	// A changed aria-label is not reliably read out, so announce the result too.
	wp.a11y?.speak( copiedLabel );

	clearTimeout( resetTimers.get( button ) );
	resetTimers.set(
		button,
		setTimeout( () => {
			button.classList.remove( COPIED_CLASS );
			if ( button.dataset.frmCopyLabel ) {
				button.setAttribute( 'aria-label', button.dataset.frmCopyLabel );
			} else {
				button.removeAttribute( 'aria-label' );
			}
			delete button.dataset.frmCopyLabel;
			resetTimers.delete( button );
		}, COPIED_STATE_DURATION )
	);
}

/**
 * Copies the `data-frm-copy` text of the button that was clicked, if any.
 *
 * @since 7.3
 *
 * @param {Event} event The click event.
 * @return {Promise<void>}
 */
async function handleCopyClick( event ) {
	const button = event.target.closest?.( COPY_BUTTON_SELECTOR );
	if ( ! button || undefined === button.dataset.frmCopy ) {
		return;
	}

	event.preventDefault();

	if ( await copyText( button.dataset.frmCopy, button ) ) {
		showCopied( button );
	}
}

/**
 * Starts listening for clicks on copy buttons. Safe to call more than once.
 *
 * @since 7.3
 *
 * @return {void}
 */
function initCopyShortcodeButtons() {
	if ( isListening ) {
		return;
	}

	isListening = true;
	document.addEventListener( 'click', handleCopyClick );
}

module.exports = {
	COPY_BUTTON_SELECTOR,
	handleCopyClick,
	initCopyShortcodeButtons,
	showCopied,
};
