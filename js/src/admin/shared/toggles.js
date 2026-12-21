/**
 * Show and hide elements from data attributes: data-frmtoggle, data-frmhide, data-frmshow,
 * data-toggleclass and select options with data-dependency.
 */

const { toggleSelectDependencies, toggleSelectDependenciesIn } = require( '../selectDependencies' );

function showElement( element ) {
	if ( ! element[ 0 ] ) {
		return;
	}
	element[ 0 ].style.display = '';
}

function isUncheckedCheckbox( element ) {
	return 'INPUT' === element.nodeName && 'checkbox' === element.type && ! element.checked;
}

function toggleItem( e ) {
	/*jshint validthis:true */
	const toggle = this.getAttribute( 'data-frmtoggle' );
	const text = this.getAttribute( 'data-toggletext' );
	const $items = jQuery( toggle );

	e.preventDefault();

	$items.toggle();

	if ( text !== null && text !== '' ) {
		this.setAttribute( 'data-toggletext', this.innerHTML );
		this.textContent = text;
	}

	return false;
}

/**
 * Toggle a class on target elements when an anchor is clicked, or when a radio or checkbox has been selected.
 *
 * @param {Event} e Event with either the change or click type.
 * @return {false|void} False for links, to prevent default behavior.
 */
function hideShowItem( e ) {
	/*jshint validthis:true */
	let hide = this.getAttribute( 'data-frmhide' );
	let show = this.getAttribute( 'data-frmshow' );
	const uncheckList = this.getAttribute( 'data-frmuncheck' );
	const uncheckListArray = uncheckList ? uncheckList.split( ',' ) : [];

	// Flip unchecked checkboxes so an off value undoes the on value.
	if ( isUncheckedCheckbox( this ) ) {
		if ( hide !== null ) {
			show = hide;
			hide = null;
		} else if ( show !== null ) {
			hide = show;
			show = null;
		}
	}

	e.preventDefault();

	const toggleClass = this.getAttribute( 'data-toggleclass' ) || 'frm_hidden';

	if ( hide !== null ) {
		jQuery( hide ).addClass( toggleClass );
	}

	if ( show !== null ) {
		jQuery( show ).removeClass( toggleClass );
	}

	const current = this.parentNode.querySelectorAll( 'a.current' );
	if ( current !== null ) {
		for ( let i = 0; i < current.length; i++ ) {
			current[ i ].classList.remove( 'current' );
		}
		this.classList.add( 'current' );
	}

	if ( uncheckListArray.length ) {
		uncheckListArray.forEach( function( uncheckItem ) {
			const uncheckItemElement = document.querySelector( uncheckItem );
			if ( uncheckItemElement ) {
				uncheckItemElement.checked = false;
			}
		} );
	}

	// Links stop here so the page doesn't jump. Inputs keep bubbling so
	// delegated listeners on the same setting, like data-frmpreview and the
	// unsaved changes flag, still see the change.
	if ( 'A' === this.nodeName ) {
		return false;
	}
}

/**
 * Uncheck any data-toggleclass toggle that controls the given hidden element.
 *
 * @since 6.31
 *
 * @param {string} hideSelector CSS selector for the element being removed.
 * @return {void}
 */
function uncheckToggleOnElementRemoval( hideSelector ) {
	const hiddenEl = document.querySelector( hideSelector );
	if ( ! hiddenEl ) {
		return;
	}

	for ( const cls of hiddenEl.classList ) {
		const toggle = document.querySelector( `input[data-toggleclass="${ cls }"]` );
		if ( toggle?.checked ) {
			toggle.checked = false;
			return;
		}
	}
}

function toggleFormOpts() {
	/*jshint validthis:true */
	const changedOpt = jQuery( this );
	let val = changedOpt.val();
	if ( changedOpt.attr( 'type' ) === 'checkbox' ) {
		if ( this.checked === false ) {
			val = '';
		}
	}

	const toggleClass = changedOpt.data( 'toggleclass' );
	if ( val === '' ) {
		jQuery( `.${ toggleClass }` ).hide();
	} else {
		jQuery( `.${ toggleClass }` ).show();
		jQuery( `.hide_${ toggleClass }_${ val }` ).hide();
	}
}

/**
 * Initializes and manages the visibility of dependent elements based on the selected options in dropdowns with the 'frm_select_with_dependency' class.
 * It sets up initial visibility at page load and updates it on each dropdown change.
 *
 * @since 6.9
 *
 * @return {void}
 */
function initSelectDependencies() {
	// Initial setup: Show dependencies based on the current selection in each dropdown
	toggleSelectDependenciesIn( document );

	// Update dependencies visibility on dropdown change
	frmDom.util.documentOn( 'change', 'select.frm_select_with_dependency', event => toggleSelectDependencies( event.target ) );

	// Large forms load additional field settings after page load.
	wp.hooks.addAction( 'frm_field_settings_loaded', 'formidable-select-dependencies', toggleSelectDependenciesIn );
}

module.exports = {
	hideShowItem,
	initSelectDependencies,
	isUncheckedCheckbox,
	showElement,
	toggleDependencyVisibility: toggleSelectDependencies,
	toggleFormOpts,
	toggleItem,
	uncheckToggleOnElementRemoval,
};
