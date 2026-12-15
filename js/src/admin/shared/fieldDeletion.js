/**
 * Deleting fields from the builder, and the section, page break and product field upkeep that follows.
 */

const { deleteTooltips } = require( './tooltips' );

/**
 * Moves open modals out of the field options form.
 *
 * When a modal is open, it is moved in the DOM and appended to the parent element of the modal trigger input. That
 * creates a problem since deleting the field also deletes the modal and this function fixes that problem.
 *
 * @since 6.22
 *
 * @param {Object} settings
 * @return {void}
 */
function moveOpenModalsOutOfFieldOptions( settings ) {
	if ( ! settings.length ) {
		return;
	}

	settings[ 0 ].querySelectorAll( '.frm-inline-modal[data-fills]' ).forEach( modal => {
		modal.classList.add( 'frm_hidden' );
		modal.removeAttribute( 'data-fills' );
		modal.closest( 'form' ).append( modal );
	} );
}

/**
 * Gets all fields removed by a deletion, including section children and related fields.
 *
 * @since 7.0
 *
 * @param {string[]} fieldIds The selected field IDs.
 * @return {string[]} The complete list of field IDs to delete.
 */
function getFieldIdsToDelete( fieldIds ) {
	const ids = new Set( fieldIds );
	fieldIds.forEach( fieldId => {
		const field = document.getElementById( `frm_field_id_${ fieldId }` );
		if ( field?.classList.contains( 'edit_field_type_divider' ) ) {
			field.querySelectorAll( 'li.frm_field_box[data-fid]' ).forEach( child => {
				ids.add( child.dataset.fid );
			} );
		}
	} );

	return [ ...new Set( wp.hooks.applyFilters( 'frm_delete_field_ids', [ ...ids ] ) ) ];
}

// Number the pages and hide/show the first page as needed.
function renumberPageBreaks() {
	const pages = document.getElementsByClassName( 'frm-page-num' );

	if ( pages.length > 1 ) {
		document.getElementById( 'frm-fake-page' ).style.display = 'block';
		for ( let i = 0; i < pages.length; i++ ) {
			// Hide previous button on page 1
			pages[ i ].parentNode.parentNode.parentNode.classList.toggle( 'frm-first-page', i === 1 );
			pages[ i ].textContent = i + 1;
		}
	} else {
		document.getElementById( 'frm-fake-page' ).style.display = 'none';
	}

	wp.hooks.doAction( 'frm_renumber_page_breaks', pages );
}

/**
 * @param {Object}           deps
 * @param {jQuery}           deps.$newFields              The field list.
 * @param {Object}           deps.adminState              Shared admin state.
 * @param {Object|null}      deps.builderScreen           builder.js's helpers, or null when the builder is not loaded.
 * @param {HTMLElement|null} deps.fieldsContainer         The field list element.
 * @param {Function}         deps.getDefaultFieldSettings Gets the panel shown when no field is selected.
 * @param {Function}         deps.getFieldsInRow          Gets the fields in a row.
 * @param {Function}         deps.infoModal               Shows a message in a modal.
 * @param {Function}         deps.popAllProductFields     Refreshes the product field dropdowns.
 * @param {Function}         deps.syncLayoutClasses       Resizes the fields left in a row.
 * @return {Object} The deletion helpers.
 */
function createFieldDeletion( { $newFields, adminState, builderScreen, fieldsContainer, getDefaultFieldSettings, getFieldsInRow, infoModal, popAllProductFields, syncLayoutClasses } ) {
	function countFieldTypeInForm( type ) {
		return fieldsContainer.querySelectorAll( `li.form-field[data-ftype="${ type }"]` ).length;
	}

	/**
	 * @since 6.27
	 *
	 * @param {string} type
	 * @return {void}
	 */
	function maybeEnableFieldButtonAtLimit( type ) {
		const button = document.getElementById( type );

		if ( ! button || ! button.dataset.limit ) {
			return;
		}

		// Subtract one because the field has not really been removed from the page yet.
		const fieldTypeCount = countFieldTypeInForm( type ) - 1;
		if ( fieldTypeCount < button.dataset.limit ) {
			button.classList.remove( 'frm_at_limit' );
		}
	}

	/**
	 * Checks if there is only submit field in the form builder.
	 *
	 * @return {boolean} True if only the submit field exists.
	 */
	function hasOnlySubmitField() {
		// If there are at least 2 rows, return false.
		if ( $newFields.get( 0 ).childElementCount > 1 ) {
			return false;
		}

		const childUl = $newFields.get( 0 ).firstElementChild.firstElementChild;

		// Use query instead of children because there might be a div inside this ul.
		const childLi = childUl.querySelectorAll( 'li.frm_field_box' );

		// If there are at least 2 items in the row, return false.
		if ( childLi.length > 1 ) {
			return false;
		}

		return childLi[ 0 ].classList.contains( 'edit_field_type_submit' );
	}

	function maybeHideQuantityProductFieldOption() {
		const hide = $newFields.find( 'li.edit_field_type_product' ).length <= 1;
		document.querySelectorAll( '.frmjs_prod_field_opt_cont' ).forEach( opt => opt.classList.toggle( 'frm_hidden', hide ) );
	}

	function toggleOneSectionHolder( $section ) {
		if ( ! $section.length ) {
			return;
		}

		const $rows = $section.find( 'ul.frm_sorting' );
		let sectionHasFields = false;
		const { length } = $rows;
		for ( let index = 0; index < length; ++index ) {
			if ( 0 !== getFieldsInRow( jQuery( $rows.get( index ) ) ).length ) {
				sectionHasFields = true;
				break;
			}
		}

		const noSectionFields = $section.parent().children( '.frm_no_section_fields' ).get( 0 );
		noSectionFields.classList.toggle( 'frm_block', ! sectionHasFields );
	}

	function toggleSectionHolder() {
		document.querySelectorAll( '.start_divider' ).forEach( divider => toggleOneSectionHolder( jQuery( divider ) ) );
	}

	function deleteField( fieldId ) {
		jQuery.ajax( {
			type: 'POST',
			url: ajaxurl,
			data: {
				action: 'frm_delete_field',
				field_id: fieldId,
				nonce: frmGlobal.nonce
			},
			error( xhr ) {
				const message = xhr.responseJSON?.data?.message;
				if ( message ) {
					infoModal( message );
				}
			},
			success() {
				builderScreen?.forgetField( fieldId );
				const $thisField = jQuery( document.getElementById( `frm_field_id_${ fieldId }` ) );
				const settings = jQuery( `#frm-single-settings-${ fieldId }` );

				// Remove settings from sidebar.
				if ( settings.is( ':visible' ) ) {
					document.querySelector( '.frm-settings-panel .frm-tabs-navs ul > li:first-child' )?.click();
					getDefaultFieldSettings()?.classList.remove( 'frm_hidden' );
				}

				moveOpenModalsOutOfFieldOptions( settings );
				if ( adminState.activeSettingsPanel === settings[ 0 ] ) {
					adminState.activeSettingsPanel = null;
				}
				settings.remove();

				$thisField.fadeOut( 'slow', function() {
					const $section = $thisField.closest( '.start_divider' );
					const type = $thisField.data( 'type' );
					const $adjacentFields = $thisField.siblings( 'li.form-field' );
					let $liWrapper;

					if ( ! $adjacentFields.length ) {
						if ( $thisField.is( '.edit_field_type_end_divider' ) ) {
							$adjacentFields.length = $thisField.closest( 'li.form-field' ).siblings();
						} else {
							$liWrapper = $thisField.closest( 'ul.frm_sorting' ).parent();
						}
					}

					$thisField.remove();
					if ( type === 'break' ) {
						renumberPageBreaks();
					} else if ( type === 'product' ) {
						maybeHideQuantityProductFieldOption();
						// a product field attached to a quantity field earlier might be the one deleted, so re-populate
						popAllProductFields();
					}

					if ( $adjacentFields.length ) {
						syncLayoutClasses( $adjacentFields.first() );
					} else {
						$liWrapper.remove();
					}

					if ( jQuery( '#frm-show-fields li' ).length === 0 || hasOnlySubmitField() ) {
						adminState.formEditorContainer.classList.remove( 'frm-has-fields' );
						adminState.formEditorContainer.classList.add( 'frm-empty-fields' );
					} else if ( $section.length ) {
						toggleOneSectionHolder( $section );
					}

					// prevent "More Options" tooltips from staying around after their target field is deleted.
					deleteTooltips();
				} );

				if ( $thisField.length ) {
					maybeEnableFieldButtonAtLimit( $thisField.data( 'type' ) );
					wp.hooks.doAction( 'frm_after_delete_field', $thisField[ 0 ] );
				}
			}
		} );
	}

	function deleteAllSelectedFieldGroups( deleteFieldIds ) {
		deleteFieldIds.forEach( fieldId => deleteField( fieldId ) );
		toggleSectionHolder();
	}

	/**
	 * Delete the field named by the confirm button's data-deletefield, with its section children.
	 * Runs as the click handler of the confirm modal's button, which is `this`.
	 *
	 * @return {void}
	 */
	function deleteFieldConfirmed() {
		/*jshint validthis:true */
		deleteAllSelectedFieldGroups( getFieldIdsToDelete( [ String( this.getAttribute( 'data-deletefield' ) ) ] ) );
	}

	return {
		countFieldTypeInForm,
		deleteAllSelectedFieldGroups,
		deleteField,
		deleteFieldConfirmed,
		maybeHideQuantityProductFieldOption,
		toggleOneSectionHolder,
		toggleSectionHolder,
	};
}

module.exports = {
	createFieldDeletion,
	getFieldIdsToDelete,
	renumberPageBreaks,
};
