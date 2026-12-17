/**
 * Collapsible settings headings, shared by the form builder and other screens.
 *
 * The Views editor calls frmAdminBuild.maybeCollapseSettings, so this has to load on every
 * Formidable admin screen, not only with the builder bundle.
 */

/**
 * Add slide animation CSS variables to the element
 *
 * @param {HTMLElement} element The element to add CSS variables to
 * @return {void}
 */
function addSlideAnimationCssVars( element ) {
	if ( ! element ) {
		return;
	}

	let height = element.scrollHeight;
	if ( height <= 0 ) {
		return;
	}

	height += 250;
	element.style.setProperty( '--slide-height', `${ height }px` );
	element.style.setProperty( '--slide-time', `${ Math.ceil( height * 0.8 ) }ms` );
}

/**
 * Toggles the settings below a clicked heading.
 *
 * @return {void}
 */
function maybeCollapseSettings() {
	/*jshint validthis:true */

	// Restore animation that may have been disabled by showFieldOptions.
	if ( this.nextElementSibling ) {
		this.nextElementSibling.style.animation = '';
	}

	this.classList.toggle( 'frm-collapsed' );

	// Toggles the "aria-expanded" attribute
	const expanded = this.getAttribute( 'aria-expanded' ) === 'true' || false;
	this.setAttribute( 'aria-expanded', ! expanded );

	addSlideAnimationCssVars( this.nextElementSibling );
}

module.exports = { addSlideAnimationCssVars, maybeCollapseSettings };
