const { outsideEntryFields } = require( './events' );

/**
 * Install and activate buttons for add-ons (.frm-install-addon, .frm-activate-addon, .frm-solution-multiple).
 */

function toggleAddonState( clicked, action ) {
	const addonState = require( '../addon-state' );
	addonState.toggleAddonState( clicked, action );
}

/**
 * Build a click handler that runs an add-on ajax action for the clicked button.
 *
 * @param {string} action The ajax action, like frm_install_addon.
 * @return {Function} The click handler. It reads the button from `this`.
 */
function addonClickHandler( action ) {
	return function( e ) {
		e.preventDefault();
		toggleAddonState( this, action );
	};
}

/**
 * Listen for clicks on the add-on install and activate buttons.
 *
 * @return {void}
 */
function initAddonButtons() {
	jQuery( document ).on( 'click', '.frm-install-addon', outsideEntryFields( addonClickHandler( 'frm_install_addon' ) ) );
	jQuery( document ).on( 'click', '.frm-activate-addon', outsideEntryFields( addonClickHandler( 'frm_activate_addon' ) ) );
	jQuery( document ).on( 'click', '.frm-solution-multiple', outsideEntryFields( addonClickHandler( 'frm_multiple_addons' ) ) );
}

module.exports = {
	addonClickHandler,
	initAddonButtons,
	toggleAddonState,
};
