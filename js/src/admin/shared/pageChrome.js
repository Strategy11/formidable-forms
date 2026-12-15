/**
 * Things around the page content on every Formidable admin screen: footer links, dismissible
 * warnings and banners, dropdowns, the shortcode box, striped tables and the embed modal ids.
 */

const { deleteTooltips } = require( './tooltips' );

/**
 * Adds footer links to the admin body content.
 *
 * @return {void}
 */
function addAdminFooterLinks() {
	const footerLinks = document.querySelector( '.frm-admin-footer-links' );
	const container = document.querySelector( '.frm_page_container' ) ?? document.getElementById( 'wpbody-content' );

	if ( ! footerLinks || ! container ) {
		return;
	}

	container.append( footerLinks );
	footerLinks.classList.remove( 'frm_hidden' );
}

/**
 * Apply zebra striping to a table while ignoring empty rows.
 *
 * @param {string} tableSelector The CSS selector for the table.
 * @param {string} emptyRowClass The class name used to identify empty rows.
 */
function applyZebraStriping( tableSelector, emptyRowClass ) {
	// Get all non-empty table rows within the specified table
	const rows = document.querySelectorAll( `${ tableSelector } tr${ emptyRowClass ? `:not(.${ emptyRowClass })` : '' }` );
	if ( rows.length < 1 ) {
		return;
	}

	let isOdd = true;
	rows.forEach( row => {
		// Clean old "frm-odd" or "frm-even" classes and add the appropriate new class
		row.classList.remove( 'frm-odd', 'frm-even' );
		row.classList.add( isOdd ? 'frm-odd' : 'frm-even' );

		isOdd = ! isOdd;
	} );

	const tables = document.querySelectorAll( tableSelector );
	tables.forEach( table => table.classList.add( 'frm-zebra-striping' ) );
}

/**
 * Close open dropdowns on an outside click, and clear tooltips when a dropdown opens.
 *
 * @return {void}
 */
function initDropdowns() {
	document.addEventListener( 'show.bs.dropdown', function() {
		// Fixes issues with tooltips lingering after a dropdown is shown.
		deleteTooltips();
	} );

	// Bootstrap dropdown button
	jQuery( '.wp-admin' ).on( 'click', function( e ) {
		const $target = jQuery( e.target );
		const $openDrop = jQuery( '.dropdown.open' );
		if ( $openDrop.length && ! $target.hasClass( 'dropdown' ) && ! $target.closest( '.dropdown' ).length ) {
			$openDrop.removeClass( 'open' );
		}
	} );
}

/**
 * Dismiss a warning message and send an AJAX request to update the dismissal state.
 *
 * @since 6.3
 *
 * @param {Event} event The event object associated with the click on the dismiss icon.
 */
function dismissWarningMessage( event ) {
	const { target } = event;

	const warningEl = target.closest( '.frm_warning_style' );
	jQuery( warningEl ).fadeOut( 400, () => warningEl.remove() );

	const { action } = target.dataset;
	const formData = new FormData();
	frmDom.ajax.doJsonPost( action, formData );
}

/**
 * Add event listener for dismissible warning messages.
 *
 * @return {void}
 */
function initDismissibleWarnings() {
	document.querySelectorAll( '.frm-warning-dismiss' ).forEach( dismissIcon => {
		frmDom.util.onClickPreventDefault( dismissIcon, dismissWarningMessage );
	} );
}

/**
 * The edit and cancel links for the shortcode box on the build, form settings, and view settings pages.
 *
 * @return {void}
 */
function initShortcodeBox() {
	const $shortCodeDiv = jQuery( document.getElementById( 'frm_shortcodediv' ) );
	if ( $shortCodeDiv.length < 1 ) {
		return;
	}

	jQuery( 'a.edit-frm_shortcode' ).on( 'click', function() {
		if ( $shortCodeDiv.is( ':hidden' ) ) {
			$shortCodeDiv.slideDown( 'fast' );
			this.style.display = 'none';
		}
		return false;
	} );

	jQuery( '.cancel-frm_shortcode', '#frm_shortcodediv' ).on( 'click', function() {
		$shortCodeDiv.slideUp( 'fast' );
		$shortCodeDiv.siblings( 'a.edit-frm_shortcode' ).show();
		return false;
	} );
}

/**
 * Pass the form id and key to the embed modal.
 *
 * @return {void}
 */
function addEmbedIdsFilter() {
	wp.hooks.addFilter(
		'frm_before_embed_modal',
		'formidable',
		( ids, { element, type } ) => {
			if ( 'form' !== type ) {
				return ids;
			}

			let formId;
			let formKey;
			const row = element.closest( 'tr' );

			if ( row ) {
				// Embed icon on form index.
				formId = parseInt( row.querySelector( '.column-id' ).textContent );
				formKey = row.querySelector( '.column-form_key' ).textContent;
			} else {
				// Embed button in form builder / form settings.
				formId = document.getElementById( 'form_id' ).value;

				const formKeyInput = document.getElementById( 'frm_form_key' );
				if ( formKeyInput ) {
					formKey = formKeyInput.value;
				} else {
					const previewDrop = document.getElementById( 'frm-previewDrop' );
					if ( previewDrop ) {
						formKey = previewDrop.nextElementSibling.querySelector( '.dropdown-item a' ).getAttribute( 'href' ).split( 'form=' )[ 1 ];
					}
				}
			}

			return [ formId, formKey ];
		}
	);
}

/**
 * The "proceed anyway" button on the small screen notice.
 *
 * @return {void}
 */
function initSmallScreenNotice() {
	const smallScreenProceedButton = document.getElementById( 'frm_small_screen_proceed_button' );
	if ( ! smallScreenProceedButton ) {
		return;
	}

	frmDom.util.onClickPreventDefault( smallScreenProceedButton, () => {
		document.getElementById( 'frm_small_device_message_container' )?.remove();
		frmDom.ajax.doJsonPost( 'small_screen_proceed', new FormData() );
	} );
}

/**
 * Open the sale banner link in a new tab, and dismiss the banner from its close button.
 *
 * @return {void}
 */
function initSaleBanner() {
	const saleBanner = document.getElementById( 'frm_sale_banner' );
	if ( ! saleBanner ) {
		return;
	}

	const { onClickPreventDefault } = frmDom.util;
	onClickPreventDefault( saleBanner, event => {
		const { target } = event;
		if ( target.closest( '.dismiss' ) ) {
			return;
		}
		window.open( saleBanner.getAttribute( 'data-url' ), '_blank', 'noopener' );
	} );

	const saleDismiss = saleBanner.querySelector( '.dismiss' );
	if ( saleDismiss ) {
		onClickPreventDefault( saleDismiss, () => {
			saleBanner.remove();

			const formData = new FormData();
			frmDom.ajax.doJsonPost( 'sale_banner_dismiss', formData );
		} );
	}
}

module.exports = {
	addAdminFooterLinks,
	addEmbedIdsFilter,
	applyZebraStriping,
	initDismissibleWarnings,
	initDropdowns,
	initSaleBanner,
	initShortcodeBox,
	initSmallScreenNotice,
};
