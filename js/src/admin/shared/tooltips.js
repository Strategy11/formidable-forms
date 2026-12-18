/**
 * Bootstrap tooltips on .frm_bstooltip and .frm_help, loaded on first hover.
 */

/**
 * Resolves a `data-tip-key` (set by `FrmAppHelper::get_tooltip_attr()` on the form builder
 * page) into the element's real `title` attribute, looked up from `frm_admin_js.tooltips`.
 * No-op for an element that already carries its own `title` (every other admin page).
 *
 * @param {HTMLElement} element
 * @return {void}
 */
function resolveDeferredTooltip( element ) {
	if ( ! element.hasAttribute( 'data-tip-key' ) ) {
		return;
	}

	const key = element.getAttribute( 'data-tip-key' );
	element.removeAttribute( 'data-tip-key' );

	const text = window.frm_admin_js && frm_admin_js.tooltips && frm_admin_js.tooltips[ key ];
	if ( text ) {
		element.setAttribute( 'title', text );
	}
}

function deleteTooltips() {
	document.querySelectorAll( '.tooltip' ).forEach( tooltip => tooltip.remove() );
}

/**
 * Load a tooltip for a single element.
 *
 * @since 6.26
 *
 * @param {HTMLElement} element
 * @param {boolean}     show
 */
function loadTooltip( element, show = false ) {
	let tooltipTarget = element;

	resolveDeferredTooltip( tooltipTarget );

	// Bootstrap 5 does not allow tooltips on dropdown triggers, so move the tooltip to the parent element.
	if ( tooltipTarget.hasAttribute( 'data-toggle' ) || tooltipTarget.hasAttribute( 'data-bs-toggle' ) ) {
		tooltipTarget.parentElement.setAttribute( 'title', tooltipTarget.getAttribute( 'title' ) );
		tooltipTarget.removeAttribute( 'title' );
		tooltipTarget.classList.remove( 'frm_bstooltip' );
		tooltipTarget.parentElement.classList.add( 'frm_bstooltip' );
		tooltipTarget = tooltipTarget.parentElement;
	}

	const tooltip = new bootstrap.Tooltip( tooltipTarget );

	if ( show ) {
		deleteTooltips();
		tooltip.show();
	}
}

/**
 * Resolve every tooltip in the page wrap and load each one on its first hover or keyboard focus.
 *
 * @param {jQuery} wrapClass The page wrap.
 * @return {void}
 */
function initTooltips( wrapClass ) {
	// Resolve every tooltip trigger already in the DOM now, so an SVG-only icon carries a
	// real accessible name from page-ready instead of only from the first mouse hover.
	wrapClass.find( '[data-tip-key]' ).each( function() {
		resolveDeferredTooltip( this );
	} );

	wrapClass.on( 'mouseenter.frm focusin.frm', '.frm_bstooltip, .frm_help', function() {
		// Once loaded, the tooltip shows and hides itself.
		if ( ! bootstrap.Tooltip.getInstance( this ) ) {
			loadTooltip( this, true );
		}
	} );
}

module.exports = {
	deleteTooltips,
	initTooltips,
	resolveDeferredTooltip,
};
