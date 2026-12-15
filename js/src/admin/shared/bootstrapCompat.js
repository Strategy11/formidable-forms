/**
 * Convert Bootstrap 3 dropdown markup, still printed by older add-ons and views, to Bootstrap 5.
 */

function convertBootstrapUl( ul ) {
	let html = ul.outerHTML;
	html = html.replace( '<ul ', '<div ' );
	html = html.replace( '</ul>', '</div>' );
	html = html.replaceAll( '<li>', '<div class="dropdown-item">' );
	html = html.replaceAll( '<li class="', '<div class="dropdown-item ' );
	html = html.replaceAll( '</li>', '</div>' );
	ul.outerHTML = html;
}

function convertOldBootstrapDropdownsToBootstrap5( frmDropdownMenu ) {
	frmDropdownMenu.classList.add( 'dropdown-menu' );

	const toggle = frmDropdownMenu.querySelector( '.frm-dropdown-toggle' );
	if ( toggle ) {
		if ( ! toggle.hasAttribute( 'role' ) ) {
			toggle.setAttribute( 'role', 'button' );
		}
		if ( ! toggle.hasAttribute( 'tabindex' ) ) {
			toggle.setAttribute( 'tabindex', 0 );
		}
	}

	// Convert <li> and <ul> tags.
	if ( 'UL' === frmDropdownMenu.tagName ) {
		convertBootstrapUl( frmDropdownMenu );
	}
}

/**
 * Convert every old dropdown and data-toggle attribute in the page.
 *
 * @return {void}
 */
function convertBootstrapMarkup() {
	document.querySelectorAll( '.frm-dropdown-menu' ).forEach( convertOldBootstrapDropdownsToBootstrap5 );
	document.querySelector( '.preview.dropdown .frm-dropdown-toggle' )?.setAttribute( 'data-bs-toggle', 'dropdown' );

	// Bootstrap 5 uses data-bs-toggle instead of data-toggle.
	document.querySelectorAll( '[data-toggle]' ).forEach( toggle => toggle.setAttribute( 'data-bs-toggle', toggle.getAttribute( 'data-toggle' ) ) );
}

module.exports = {
	convertBootstrapMarkup,
	convertBootstrapUl,
};
