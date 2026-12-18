/*!
 * Checkbox dropdowns for multiple selects, as the jQuery plugin $.fn.multiselect.
 *
 * Based on Bootstrap Multiselect v2.0.0, Copyright (c) 2012 - 2022 David Stutz.
 * Apache License 2.0 and BSD 3-Clause License, https://github.com/davidstutz/bootstrap-multiselect
 */

/**
 * Only what Formidable and its add-ons use is kept: building the dropdown from the select's options
 * and optgroups, single and multiple selection, the button text, the init, change and dropdown
 * callbacks, and the refresh, rebuild, enable and disable methods. The markup is the same as
 * Bootstrap Multiselect builds. Not kept: filtering, select all, reset buttons, clickable and
 * collapsible optgroups, shift-click ranges, dividers, width syncing, the data provider and the
 * select, deselect and destroy methods.
 */

const MULTISELECT_DEFAULTS = {
	buttonClass: 'custom-select',
	buttonContainer: '<div class="btn-group" />',
	selectedClass: 'active',
	nonSelectedText: 'None selected',
	nSelectedText: 'selected',
	allSelectedText: 'All selected',
	numberDisplayed: 3,
	disabledText: '',
	delimiterText: ', ',
	onChange() {},
	onDropdownShow() {},
	onDropdownHide() {},
	onDropdownShown() {},
	onDropdownHidden() {},
	onInitialized() {},
	templates: {
		button: '<button type="button" class="multiselect form-select dropdown-toggle" data-bs-toggle="dropdown"><span class="multiselect-selected-text"></span></button>',
		popupContainer: '<div class="multiselect-container dropdown-menu"></div>',
		option: '<button type="button" class="multiselect-option dropdown-item"></button>',
	},
};

const CALLBACKS = [ 'onChange', 'onDropdownShow', 'onDropdownHide', 'onDropdownShown', 'onDropdownHidden', 'onInitialized' ];
const CHANGE_SELECTOR = '> *:not(.multiselect-group) input[type="checkbox"], > *:not(.multiselect-group) input[type="radio"]';
const ENTER_KEY_CODE = 13;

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
	if ( element && classNames.length ) {
		element.classList.add( ...classNames );
	}
}

// The menu item label falls back to the text when the label attribute is empty, the button text does not.
const getLabel = element => element.getAttribute( 'label' ) || element.textContent;

const getSelectedLabel = element => element.hasAttribute( 'label' ) ? element.getAttribute( 'label' ) : element.textContent;

// jQuery's :disabled, which, unlike the browser's, ignores a disabled select around the option.
const isDisabledOption = element => window.jQuery( element ).is( ':disabled' );

const isVisible = element => !! ( element.offsetWidth || element.offsetHeight || element.getClientRects().length );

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
		this.internalIdCount = 0;
		this.options.multiple = select.hasAttribute( 'multiple' );
		CALLBACKS.forEach( name => {
			this.options[ name ] = this.options[ name ].bind( this );
		} );

		this.buildContainer();
		this.buildButton();
		this.buildDropdown();
		this.buildDropdownOptions();
		this.updateButtonText();

		this.options.wasDisabled = select.disabled;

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

	buildContainer() {
		this.container = fromHTML( this.options.buttonContainer );
		this.$container = window.jQuery( this.container );
		this.$container.on( 'show.bs.dropdown', this.options.onDropdownShow );
		this.$container.on( 'hide.bs.dropdown', this.options.onDropdownHide );
		this.$container.on( 'shown.bs.dropdown', this.options.onDropdownShown );
		this.$container.on( 'hidden.bs.dropdown', this.options.onDropdownHidden );
	}

	buildButton() {
		this.button = fromHTML( this.options.templates.button );
		this.$button = window.jQuery( this.button );
		addClass( this.button, this.options.buttonClass );

		if ( this.select.disabled ) {
			this.disable();
		}

		this.button.classList.add( 'text-center' );

		// Keep the tab index from the select.
		const tabindex = this.select.getAttribute( 'tabindex' );
		if ( tabindex ) {
			this.button.setAttribute( 'tabindex', tabindex );
		}

		this.container.prepend( this.button );
	}

	buildDropdown() {
		this.popupContainer = fromHTML( this.options.templates.popupContainer );
		this.$popupContainer = window.jQuery( this.popupContainer );
		this.$popupContainer.on( 'touchstart click', event => event.stopPropagation() );
		this.container.append( this.popupContainer );
	}

	/**
	 * Add a menu item for each option and optgroup, and the listeners that keep the select in sync.
	 *
	 * @return {void}
	 */
	buildDropdownOptions() {
		[ ...this.select.children ].forEach( element => {
			const tag = element.tagName.toLowerCase();
			if ( 'optgroup' === tag ) {
				this.createOptgroup( element );
			} else if ( 'option' === tag ) {
				this.createOptionValue( element, false );
			}
		} );

		this.$popupContainer.off( 'change', CHANGE_SELECTOR );
		this.$popupContainer.on( 'change', CHANGE_SELECTOR, event => this.onInputChange( event ) );

		this.$popupContainer.off( 'touchstart click', '.multiselect-option, .multiselect-all, .multiselect-group' );
		this.$popupContainer.on( 'touchstart click', '.multiselect-option, .multiselect-all, .multiselect-group', event => this.onOptionClick( event ) );

		// Focus the option again after Enter, since the click blurs it.
		this.$container.off( 'keydown.multiselect' ).on( 'keydown.multiselect', event => {
			if ( ENTER_KEY_CODE !== event.keyCode ) {
				return;
			}
			const items = [ ...this.container.querySelectorAll( '.multiselect-option:not(.disabled), .multiselect-group:not(.disabled), .multiselect-all' ) ].filter( isVisible );
			const current = items.at( items.indexOf( document.activeElement ) );
			setTimeout( () => current?.focus(), 1 );
		} );
	}

	onInputChange( event ) {
		const input = event.target;
		const checked = input.checked || false;
		const item = input.closest( '.multiselect-option' );
		const $option = this.getOptionById( input.getAttribute( 'id' ) );

		if ( checked ) {
			addClass( item, this.options.selectedClass );
		} else {
			item?.classList.remove( this.options.selectedClass );
		}

		if ( checked ) {
			$option.prop( 'selected', true );

			if ( ! this.options.multiple ) {
				// Single selection, so clear the others and close the menu.
				this.container.querySelectorAll( 'input' ).forEach( otherInput => {
					if ( otherInput !== input ) {
						otherInput.closest( '.dropdown-item' )?.classList.remove( this.options.selectedClass );
						otherInput.checked = false;
					}
				} );
				[ ...this.select.options ].forEach( option => {
					if ( option !== $option[ 0 ] ) {
						option.selected = false;
					}
				} );
				this.$button.trigger( 'click' );
			}
		} else {
			$option.prop( 'selected', false );
		}

		this.options.onChange( $option, checked );
		this.$select.trigger( 'change' );
		this.updateButtonText();
	}

	onOptionClick( event ) {
		event.stopPropagation();

		const $target = window.jQuery( event.target );

		if ( ! $target.is( 'input' ) ) {
			const $checkbox = $target.closest( '.multiselect-option, .multiselect-all' ).find( '.form-check-input' );
			if ( $checkbox.length && ( this.options.multiple || ! $checkbox.prop( 'checked' ) ) ) {
				$checkbox.prop( 'checked', ! $checkbox.prop( 'checked' ) );
				$checkbox.trigger( 'change' );
			}
			event.preventDefault();
		}

		$target.trigger( 'blur' );
	}

	/**
	 * Add the checkbox or radio and its label to a menu item.
	 *
	 * @param {HTMLElement} item
	 * @param {string}      labelContent
	 * @param {string}      value
	 * @param {string}      title
	 * @param {string}      inputType    checkbox or radio.
	 * @param {string}      id
	 * @return {HTMLInputElement} The input.
	 */
	createCheckbox( item, labelContent, value, title, inputType, id ) {
		const wrapper = document.createElement( 'span' );
		wrapper.className = 'form-check';

		const label = fromHTML( '<label class="form-check-label" />' );
		label.textContent = labelContent;
		wrapper.append( label );

		const checkbox = fromHTML( '<input class="form-check-input"/>' );
		checkbox.setAttribute( 'type', inputType );
		checkbox.value = value;
		wrapper.prepend( checkbox );

		checkbox.setAttribute( 'id', id );
		label.setAttribute( 'for', id );

		item.prepend( wrapper );
		item.setAttribute( 'title', title || labelContent );

		return checkbox;
	}

	createOptionValue( element, isGroupOption ) {
		const label = getLabel( element );
		const option = fromHTML( this.options.templates.option );

		addClass( option, element.getAttribute( 'class' ) );
		if ( isGroupOption ) {
			option.classList.add( 'multiselect-group-option-indented' );
		}

		const checkbox = this.createCheckbox(
			option,
			label,
			element.value,
			element.getAttribute( 'title' ),
			this.options.multiple ? 'checkbox' : 'radio',
			this.createAndApplyUniqueId( element )
		);

		this.popupContainer.append( option );

		if ( isDisabledOption( element ) ) {
			checkbox.disabled = true;
			addClass( checkbox.closest( '.dropdown-item' ), 'disabled' );
		}

		checkbox.checked = element.selected;

		if ( element.selected ) {
			addClass( checkbox.closest( '.dropdown-item' ), this.options.selectedClass );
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
		const inputs = {};
		this.popupContainer.querySelectorAll( '.multiselect-option input' ).forEach( input => {
			inputs[ input.value ] = input;
		} );

		[ ...this.select.options ].forEach( option => {
			const input = inputs[ option.value ];
			const item = input?.closest( '.multiselect-option' );
			if ( ! input ) {
				return;
			}

			input.checked = option.selected;
			if ( option.selected ) {
				addClass( item, this.options.selectedClass );
			} else {
				item?.classList.remove( this.options.selectedClass );
			}

			if ( isDisabledOption( option ) ) {
				input.disabled = true;
				addClass( item, 'disabled' );
			} else {
				input.disabled = false;
				item?.classList.remove( 'disabled' );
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
		this.internalIdCount = 0;
		this.$popupContainer.html( '' );
		this.select.querySelectorAll( 'option, optgroup' ).forEach( element => element.removeAttribute( 'data-multiselectid' ) );
		this.options.multiple = this.select.hasAttribute( 'multiple' );
		this.buildDropdownOptions();
		this.updateButtonText();
	}

	enable() {
		this.select.disabled = false;
		this.button.disabled = false;
		this.button.classList.remove( 'disabled' );
		this.updateButtonText();
	}

	disable() {
		this.select.disabled = true;
		this.button.disabled = true;
		this.button.classList.add( 'disabled' );
		this.$select.data( 'disabled-by-option', null );
		this.updateButtonText();
	}

	getSelected() {
		return window.jQuery( [ ...this.select.options ].filter( option => option.selected ) );
	}

	getOptionById( id ) {
		return id ? this.$select.find( `option[data-multiselectid=${ id }], optgroup[data-multiselectid=${ id }]` ) : null;
	}

	buttonText( selectedOptions ) {
		const { options } = this;
		if ( options.disabledText.length > 0 && this.select.disabled ) {
			return options.disabledText;
		}
		if ( 0 === selectedOptions.length ) {
			return options.nonSelectedText;
		}
		if ( options.allSelectedText && selectedOptions.length === this.select.options.length && 1 !== this.select.options.length && options.multiple ) {
			return `${ options.allSelectedText } (${ selectedOptions.length })`;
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
		return selectedOptions.toArray().map( getSelectedLabel ).join( this.options.delimiterText );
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
		if ( this.container.contains( this.button ) ) {
			this.$button.trigger( 'change' );
		}
	}

	createAndApplyUniqueId( element ) {
		const id = `multiselect_${ this.multiselectId }_${ this.internalIdCount++ }`;
		element.dataset.multiselectid = id;
		return id;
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

	$.fn.multiselect = function( option, parameter, extraOptions ) {
		return this.each( function() {
			let data = $( this ).data( 'multiselect' );
			if ( ! data ) {
				data = new Multiselect( this, 'object' === typeof option && option );
			}
			if ( 'string' === typeof option ) {
				data[ option ]( parameter, extraOptions );
			}
		} );
	};
	$.fn.multiselect.Constructor = Multiselect;
}

module.exports = {
	initMultiselect,
};
