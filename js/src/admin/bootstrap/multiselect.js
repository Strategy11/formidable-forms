/*!
 * Checkbox dropdowns for multiple selects, as the jQuery plugin $.fn.multiselect.
 *
 * Based on Bootstrap Multiselect v2.0.0, Copyright (c) 2012 - 2022 David Stutz.
 * Apache License 2.0 and BSD 3-Clause License, https://github.com/davidstutz/bootstrap-multiselect
 */

/**
 * Only what Formidable and its add-ons use is kept: building the dropdown from the select's options
 * and optgroups, single and multiple selection, the button text, the onInitialized, onDropdownShown and
 * onChange callbacks, and the refresh and rebuild methods. The markup is the same as Bootstrap
 * Multiselect builds, plus aria-disabled on a disabled option, which can no longer be picked.
 */

const MULTISELECT_DEFAULTS = {
	buttonContainer: '<div class="btn-group" />',
	nonSelectedText: 'None selected',
	nSelectedText: 'selected',
	numberDisplayed: 3,
	onChange() {},
	onDropdownShown() {},
	onInitialized() {},
	templates: {
		button: '<button type="button" class="multiselect form-select dropdown-toggle" data-bs-toggle="dropdown"><span class="multiselect-selected-text"></span></button>',
		popupContainer: '<div class="multiselect-container dropdown-menu"></div>',
		option: '<button type="button" class="multiselect-option dropdown-item"></button>',
	},
};

const SELECTED_CLASS = 'active';

/**
 * @param {string} html
 * @return {Element} The first element in the markup.
 */
function fromHTML( html ) {
	const wrapper = document.createElement( 'div' );
	wrapper.innerHTML = html;
	return wrapper.firstElementChild;
}

// Like jQuery's addClass, which takes a space separated list and ignores an empty one.
function addClass( element, classes ) {
	const classNames = ( classes || '' ).split( /\s+/ ).filter( Boolean );
	if ( classNames.length ) {
		element.classList.add( ...classNames );
	}
}

/**
 * Mark a menu item as selected or not, then as disabled or not, as Bootstrap Multiselect's refresh does.
 *
 * @param {HTMLElement}      item
 * @param {HTMLInputElement} input
 * @param {boolean}          selected
 * @param {boolean}          disabled
 * @return {void}
 */
function setItemState( item, input, selected, disabled ) {
	input.checked = selected;
	item.classList.toggle( SELECTED_CLASS, selected );
	input.disabled = disabled;
	item.classList.toggle( 'disabled', disabled );
	if ( disabled ) {
		item.setAttribute( 'aria-disabled', 'true' );
	} else {
		item.removeAttribute( 'aria-disabled' );
	}
}

// The menu item label falls back to the text when the label attribute is empty, the button text does not.
const getLabel = element => element.getAttribute( 'label' ) || element.textContent;

const getSelectedLabel = element => element.hasAttribute( 'label' ) ? element.getAttribute( 'label' ) : element.textContent;

// jQuery's :disabled, which, unlike the browser's, ignores a disabled select around the option.
const isDisabledOption = option => option.disabled || ( 'OPTGROUP' === option.parentNode?.nodeName && option.parentNode.disabled );

class Multiselect {
	/**
	 * @param {HTMLSelectElement} select
	 * @param {Object}            options
	 */
	constructor( select, options ) {
		const $ = window.jQuery;

		this.$select = $( select );
		this.select = select;
		this.options = {
			...MULTISELECT_DEFAULTS,
			...options,
			templates: { ...MULTISELECT_DEFAULTS.templates, ...options?.templates },
		};
		// Only for input ids, so it needs to be unique on the page, not unpredictable.
		// eslint-disable-next-line sonarjs/pseudo-random
		this.multiselectId = `${ Math.random().toString( 36 ).slice( 2 ) }_0`;
		this.optionTemplate = fromHTML( this.options.templates.option );
		[ 'onChange', 'onDropdownShown', 'onInitialized' ].forEach( name => {
			this.options[ name ] = this.options[ name ].bind( this );
		} );

		this.container = fromHTML( this.options.buttonContainer );
		this.$container = $( this.container );
		this.$container.on( 'shown.bs.dropdown', this.options.onDropdownShown );

		this.button = fromHTML( this.options.templates.button );
		this.$button = $( this.button );
		this.button.classList.add( 'custom-select' );
		if ( select.disabled ) {
			this.button.disabled = true;
			this.button.classList.add( 'disabled' );
		}
		this.button.classList.add( 'text-center' );
		// Keep the tab index from the select.
		const tabindex = select.getAttribute( 'tabindex' );
		if ( tabindex ) {
			this.button.setAttribute( 'tabindex', tabindex );
		}
		this.container.prepend( this.button );

		this.popupContainer = fromHTML( this.options.templates.popupContainer );
		this.$popupContainer = $( this.popupContainer );
		this.$popupContainer.on( 'touchstart click', event => event.stopPropagation() );
		this.$popupContainer.on( 'change', '.multiselect-option input', event => this.onInputChange( event ) );
		this.$popupContainer.on( 'touchstart click', '.multiselect-option, .multiselect-group', event => this.onOptionClick( event ) );
		this.container.append( this.popupContainer );

		// Focus the option again after Enter, since the click blurs it.
		this.$container.on( 'keydown.multiselect', event => {
			const current = document.activeElement;
			if ( 'Enter' === event.key && current.matches( '.multiselect-option:not(.disabled)' ) && this.container.contains( current ) ) {
				setTimeout( () => current.focus(), 1 );
			}
		} );

		this.buildDropdownOptions();
		this.updateButtonText();

		const wrapper = fromHTML( '<span class="multiselect-native-select" />' );
		select.parentNode?.insertBefore( wrapper, select );
		wrapper.append( select );
		select.after( this.container );

		// The browser writes a style set through jQuery's hide() to the attribute only when it is read.
		// Reading it first keeps style ahead of tabindex in the markup, as Bootstrap Multiselect leaves it.
		select.getAttribute( 'style' );
		select.tabIndex = -1;

		this.$select.data( 'multiselect', this );
		this.options.onInitialized( this.$select, this.$container );
	}

	/**
	 * Add a menu item for each option and optgroup.
	 *
	 * @return {void}
	 */
	buildDropdownOptions() {
		this.multiple = this.select.multiple;
		this.optionsById = new Map();
		[ ...this.select.children ].forEach( element => {
			if ( 'OPTGROUP' === element.nodeName ) {
				this.createOptgroup( element );
			} else if ( 'OPTION' === element.nodeName ) {
				this.createOptionValue( element, false );
			}
		} );
	}

	onInputChange( event ) {
		const input = event.target;
		const { checked } = input;
		const option = this.optionsById.get( input.id );

		input.closest( '.multiselect-option' ).classList.toggle( SELECTED_CLASS, checked );
		option.selected = checked;

		if ( checked && ! this.multiple ) {
			// Single selection, so clear the others and close the menu.
			this.popupContainer.querySelectorAll( 'input' ).forEach( otherInput => {
				if ( otherInput !== input ) {
					otherInput.closest( '.dropdown-item' )?.classList.remove( SELECTED_CLASS );
					otherInput.checked = false;
				}
			} );
			this.$button.trigger( 'click' );
		}

		this.options.onChange( window.jQuery( option ), checked );
		this.$select.trigger( 'change' );
		this.updateButtonText();
	}

	onOptionClick( event ) {
		event.stopPropagation();

		const { target } = event;
		if ( 'INPUT' !== target.nodeName ) {
			const checkbox = target.closest( '.multiselect-option' )?.querySelector( '.form-check-input' );
			if ( checkbox && ! checkbox.disabled && ( this.multiple || ! checkbox.checked ) ) {
				checkbox.checked = ! checkbox.checked;
				window.jQuery( checkbox ).trigger( 'change' );
			}
			event.preventDefault();
		}

		window.jQuery( target ).trigger( 'blur' );
	}

	/**
	 * Add the menu item for an option.
	 *
	 * @param {HTMLOptionElement} element
	 * @param {boolean}           isGroupOption
	 * @return {void}
	 */
	createOptionValue( element, isGroupOption ) {
		const labelContent = getLabel( element );
		const item = this.optionTemplate.cloneNode( true );
		const id = `multiselect_${ this.multiselectId }_${ this.optionsById.size }`;

		addClass( item, element.getAttribute( 'class' ) );
		if ( isGroupOption ) {
			item.classList.add( 'multiselect-group-option-indented' );
		}

		element.dataset.multiselectid = id;
		this.optionsById.set( id, element );

		const wrapper = document.createElement( 'span' );
		wrapper.className = 'form-check';
		const label = document.createElement( 'label' );
		label.className = 'form-check-label';
		label.textContent = labelContent;
		const input = document.createElement( 'input' );
		input.className = 'form-check-input';
		input.setAttribute( 'type', this.multiple ? 'checkbox' : 'radio' );
		input.value = element.value;
		input.setAttribute( 'id', id );
		label.setAttribute( 'for', id );
		wrapper.append( input, label );
		item.prepend( wrapper );
		item.setAttribute( 'title', element.getAttribute( 'title' ) || labelContent );

		this.popupContainer.append( item );
		// Disabled before selected, unlike refresh, for the same class order as Bootstrap Multiselect.
		if ( isDisabledOption( element ) ) {
			input.disabled = true;
			item.classList.add( 'disabled' );
			item.setAttribute( 'aria-disabled', 'true' );
		}
		input.checked = element.selected;
		if ( element.selected ) {
			item.classList.add( SELECTED_CLASS );
		}
	}

	createOptgroup( group ) {
		const groupOption = fromHTML( '<span class=\'multiselect-group dropdown-item-text\'></span>' );
		groupOption.textContent = ` ${ group.label }`;
		addClass( groupOption, group.getAttribute( 'class' ) );

		if ( group.disabled ) {
			groupOption.classList.add( 'disabled' );
		}

		this.popupContainer.append( groupOption );
		group.querySelectorAll( 'option' ).forEach( option => this.createOptionValue( option, true ) );
	}

	/**
	 * Update the checkboxes from the select's selected and disabled options.
	 *
	 * @return {void}
	 */
	refresh() {
		const inputs = new Map();
		this.popupContainer.querySelectorAll( '.multiselect-option input' ).forEach( input => inputs.set( input.value, input ) );

		[ ...this.select.options ].forEach( option => {
			const input = inputs.get( option.value );
			if ( input ) {
				setItemState( input.closest( '.multiselect-option' ), input, option.selected, isDisabledOption( option ) );
			}
		} );

		this.updateButtonText();
	}

	/**
	 * Build the menu again, after the select's options change.
	 *
	 * @return {void}
	 */
	rebuild() {
		// Through jQuery, so any data or handlers on the old items are cleaned up too.
		this.$popupContainer.empty();
		this.select.querySelectorAll( 'option, optgroup' ).forEach( element => element.removeAttribute( 'data-multiselectid' ) );
		this.buildDropdownOptions();
		this.updateButtonText();
	}

	getSelected() {
		return window.jQuery( this.select.selectedOptions );
	}

	buttonText( selectedOptions ) {
		const { options } = this;
		if ( 0 === selectedOptions.length ) {
			return options.nonSelectedText;
		}
		if ( 0 !== options.numberDisplayed && selectedOptions.length > options.numberDisplayed ) {
			return `${ selectedOptions.length } ${ options.nSelectedText }`;
		}
		return this.buttonTitle( selectedOptions );
	}

	buttonTitle( selectedOptions ) {
		if ( 0 === selectedOptions.length ) {
			return this.options.nonSelectedText;
		}
		return selectedOptions.toArray().map( getSelectedLabel ).join( ', ' );
	}

	/**
	 * Show the selected options on the button, in its text and its title.
	 *
	 * @return {void}
	 */
	updateButtonText() {
		const selectedOptions = this.getSelected();
		this.container.querySelectorAll( '.multiselect .multiselect-selected-text' ).forEach( text => {
			text.textContent = this.buttonText( selectedOptions );
		} );
		this.container.querySelectorAll( '.multiselect' ).forEach( button => button.setAttribute( 'title', this.buttonTitle( selectedOptions ) ) );
		this.$button.trigger( 'change' );
	}
}

/**
 * Add $.fn.multiselect: $( select ).multiselect( options ), or $( select ).multiselect( 'refresh' ).
 *
 * @return {void}
 */
function initMultiselect() {
	const $ = window.jQuery;
	if ( ! $ ) {
		return;
	}

	$.fn.multiselect = function( option ) {
		return this.each( function() {
			const data = $( this ).data( 'multiselect' ) || new Multiselect( this, 'object' === typeof option && option );
			if ( 'string' === typeof option ) {
				data[ option ]();
			}
		} );
	};
	$.fn.multiselect.Constructor = Multiselect;
}

module.exports = {
	initMultiselect,
};
