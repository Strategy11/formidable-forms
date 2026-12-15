/**
 * Selecting and deselecting fields in the builder, and moving their settings into the sidebar.
 *
 * Keep this file CommonJS (require/module.exports). moveFieldSettings is called both with `new`
 * and as a plain function, and the plain call sets properties on `this`. An ES module runs in
 * strict mode, where that `this` is undefined and the call would throw.
 */

const { resolveDeferredTooltip } = require( './tooltips' );

function makeTabbable( element, ariaLabel ) {
	element.setAttribute( 'tabindex', 0 );
	element.setAttribute( 'role', 'button' );
	if ( ariaLabel !== undefined ) {
		element.setAttribute( 'aria-label', ariaLabel );
	}
}

/**
 * Resolve shared markup attributes for a field preview or its newly inserted settings.
 *
 * @since 7.0
 * @param {HTMLElement} element The inserted preview or settings panel.
 * @return {void}
 */
function prepareLoadedFieldMarkup( element ) {
	element.querySelectorAll( '[data-toggle]' ).forEach( toggle => toggle.setAttribute( 'data-bs-toggle', toggle.getAttribute( 'data-toggle' ) ) );
	element.querySelectorAll( '.frm-dropdown-menu' ).forEach( dropdownMenu => dropdownMenu.classList.add( 'dropdown-menu' ) );
	element.querySelectorAll( '[data-tip-key]' ).forEach( resolveDeferredTooltip );
}

function maybeRemoveMultiselectPopup() {
	document.getElementById( 'frm_field_multiselect_popup' )?.remove();
}

/**
 * @param {Object}           deps
 * @param {Object}           deps.adminState      Shared admin state.
 * @param {HTMLElement|null} deps.builderForm     The builder's settings form (#new_fields).
 * @param {HTMLElement|null} deps.builderPage     The builder page wrapper.
 * @param {Object|null}      deps.builderScreen   builder.js's helpers, or null when the builder is not loaded.
 * @param {HTMLElement|null} deps.fieldsContainer The field list (#frm-show-fields).
 * @return {Object} The selection helpers.
 */
function createFieldSelection( { adminState, builderForm, builderPage, builderScreen, fieldsContainer } ) {
	/**
	 * Prepare deferred settings before selection or another interaction reads their inputs.
	 *
	 * @since 7.0
	 * @param {string} fieldId Numeric field ID.
	 * @return {HTMLElement|null} The field settings panel, if the field has loaded.
	 */
	function ensureFieldSettings( fieldId ) {
		if ( builderScreen ) {
			return builderScreen.ensureFieldSettings( fieldId, prepareLoadedFieldMarkup );
		}
		return document.getElementById( `frm-single-settings-${ fieldId }` );
	}

	/**
	 * Get the settings panel shown when no field is selected.
	 *
	 * The builder stores it when it initializes, but a tab can be clicked before that
	 * happens. Look it up on the page instead of assuming it is already stored.
	 *
	 * @since 7.2
	 * @return {HTMLElement|null} The default field settings panel, or null when the page has none.
	 */
	function getDefaultFieldSettings() {
		if ( ! adminState.defaultFieldSettings ) {
			adminState.defaultFieldSettings = document.querySelector( '#frm-options-panel > .frm-single-settings' );
		}
		return adminState.defaultFieldSettings;
	}

	/**
	 * Hide the previous selection without searching every field's settings.
	 *
	 * @since 7.1
	 * @return {void}
	 */
	function hideActiveFieldSettings() {
		adminState.activeSettingsPanel?.classList.add( 'frm_hidden' );
		adminState.activeSettingsPanel = null;
		getDefaultFieldSettings()?.classList.add( 'frm_hidden' );
	}

	function unselectFieldGroups( event ) {
		if ( event !== undefined ) {
			const { target } = event.originalEvent;
			if ( null !== target.closest( '#frm-show-fields' ) ) {
				return;
			}
			if ( null !== target.closest( '.frm-merge-fields-into-row' ) ) {
				// Also true when the target is the merge button itself.
				return;
			}
			if ( target.classList.contains( 'frm-custom-field-group-layout' ) || target.classList.contains( 'frm-cancel-custom-field-group-layout' ) ) {
				return;
			}
		}
		jQuery( fieldsContainer.querySelectorAll( '.frm-selected-field-group' ) ).removeClass( 'frm-selected-field-group' );
		jQuery( document ).off( 'click', unselectFieldGroups );
		maybeRemoveMultiselectPopup();
	}

	function deselectFields( preventFieldGroups ) {
		fieldsContainer.querySelectorAll( 'li.ui-state-default.selected' ).forEach( field => field.classList.remove( 'selected' ) );
		builderPage.querySelectorAll( '.frm-show-field-settings.selected' ).forEach( field => field.classList.remove( 'selected' ) );
		if ( ! preventFieldGroups ) {
			unselectFieldGroups();
		}
	}

	function clearSettingsBox( preventFieldGroups ) {
		hideActiveFieldSettings();
		getDefaultFieldSettings()?.classList.remove( 'frm_hidden' );
		deselectFields( preventFieldGroups );
	}

	/**
	 * Move the settings to the sidebar the first time they are changed or selected.
	 * Keep the end marker at the end of the form.
	 *
	 * @param {HTMLElement|null|undefined} singleField The field settings element to move. Undefined when this is called like new moveFieldSettings().
	 */
	function moveFieldSettings( singleField ) {
		const self = this;

		if ( singleField === null ) {
			// The field may have not been loaded yet via ajax.
			return;
		}

		this.fragment = document.createDocumentFragment();

		this.initOnceInAllInstances = function() {
			if ( moveFieldSettings.prototype.endMarker !== undefined ) {
				return;
			}
			// perform a single search in the DOM and use it across all moveFieldSettings instances
			moveFieldSettings.prototype.endMarker = document.getElementById( 'frm-end-form-marker' );
		};

		this.append = function( field ) {
			const classname = field ? field.parentElement.classList : '';
			if ( ! field || ( ! classname.contains( 'frm_field_box' ) && ! classname.contains( 'divider_section_only' ) ) ) {
				return;
			}
			self.fragment.append( field );
		};

		this.moveFields = function() {
			builderForm.insertBefore( self.fragment, moveFieldSettings.prototype.endMarker );
		};

		this.initOnceInAllInstances();

		// Move the field if function is called as function with a singleField passed as arg.
		// In this particular case only 1 field is needed to be moved so the field will get instantly moved.
		// "singleField" may be undefined when it's called as a constructor instead of a function. Use the constructor to add multiple fields which are passed through "append" and move these all at once via "moveFields".
		if ( singleField !== undefined ) {
			this.append( singleField );
			this.moveFields();
			return;
		}

		return {
			append: this.append,
			moveFields: this.moveFields
		};
	}

	return {
		clearSettingsBox,
		deselectFields,
		ensureFieldSettings,
		getDefaultFieldSettings,
		hideActiveFieldSettings,
		maybeRemoveMultiselectPopup,
		moveFieldSettings,
		unselectFieldGroups,
	};
}

module.exports = {
	createFieldSelection,
	makeTabbable,
	prepareLoadedFieldMarkup,
};
