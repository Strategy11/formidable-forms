/**
 * The admin dropdown menus, tooltips and multiselect dropdowns, which used to come from Bootstrap,
 * Popper and Bootstrap Multiselect. Add-ons keep using them through window.bootstrap.Dropdown,
 * window.bootstrap.Tooltip, $.fn.dropdown, $.fn.tooltip and $.fn.multiselect.
 */

const { Dropdown, Tooltip, initDataApi } = require( './bootstrap' );
const { initMultiselect } = require( './multiselect' );

// Symbol.for is shared between bundles, so a page that loads two of them only sets this up once.
const INSTALLED = Symbol.for( 'formidable.bootstrap' );

/**
 * Add window.bootstrap, the dropdown listeners and the jQuery plugins.
 *
 * @since 7.3
 *
 * @return {void}
 */
function installBootstrap() {
	if ( window.bootstrap?.[ INSTALLED ] ) {
		return;
	}

	// Merged, so a page that also loads another plugin's Bootstrap keeps its other components.
	window.bootstrap = Object.assign( window.bootstrap || {}, { Dropdown, Tooltip, [ INSTALLED ]: true } );
	initDataApi();
	initMultiselect();
}

module.exports = {
	installBootstrap,
};
