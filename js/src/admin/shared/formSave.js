/**
 * Saving a form from the builder or settings: the unsaved changes prompt, the save button state,
 * and the "Name your form" modal shown for a form made from a template.
 */

const { removeWPUnload } = require( './events' );
const { offsetModalY } = require( './modals' );

/**
 * Updates the format input based on the selected format type from dropdowns during the form save process.
 *
 * @since 6.9
 *
 * @return {void}
 */
function adjustFormatInputBeforeSave() {
	const formatTypes = document.querySelectorAll( '.frm_format_dropdown, .frm_phone_type_dropdown' );
	const valueMap = {
		none: '',
		international: 'international',
		currency: 'currency',
		number: 'number'
	};

	formatTypes.forEach( formatType => {
		const { value } = formatType;
		if ( value in valueMap ) {
			const formatInput = document.getElementById( `frm_format_${ formatType.dataset.fieldId }` );
			formatInput.value = valueMap[ value ];
		}
	} );
}

function preFormSave( b ) {
	removeWPUnload();
	if ( jQuery( 'form.inplace_form' ).length ) {
		jQuery( '.inplace_save, .postbox' ).trigger( 'click' );
	}

	if ( b.classList.contains( 'frm_button_submit' ) ) {
		b.classList.add( 'frm_loading_form' );
	} else {
		b.classList.add( 'frm_loading_button' );
	}
	b.setAttribute( 'aria-busy', 'true' );

	adjustFormatInputBeforeSave();
}

/**
 * @param {Object}   deps
 * @param {Object}   deps.adminState Shared admin state. Its fieldsUpdated flag marks unsaved changes.
 * @param {Function} deps.initModal  Sets up a jQuery UI dialog.
 * @return {Object} The save helpers.
 */
function createFormSave( { adminState, initModal } ) {
	const currentURL = new URL( window.location.href );
	const urlParams = currentURL.searchParams;

	function confirmExit( event ) {
		if ( adminState.fieldsUpdated ) {
			event.preventDefault();
			event.returnValue = '';
		}
	}

	function fieldUpdated() {
		if ( ! adminState.fieldsUpdated ) {
			adminState.fieldsUpdated = 1;
			window.addEventListener( 'beforeunload', confirmExit );
		}
	}

	/**
	 * Returns true if 'Name Your Form' modal should be displayed.
	 *
	 * @return {boolean} True if the modal should be displayed.
	 */
	function shouldShowNameYourFormNameModal() {
		const formNameInput = document.getElementById( 'frm_form_name' );
		if ( formNameInput && formNameInput.value.trim() !== '' ) {
			return false;
		}

		return 'true' === urlParams.get( 'new_template' ) && document.querySelector( '#frm_top_bar #frm_bs_dropdown .frm_bstooltip' )?.textContent.trim() === frm_admin_js.noTitleText;
	}

	/**
	 * Display a modal dialog for naming a new form template, if applicable.
	 *
	 * @return {boolean} True if the modal is successfully initialized and displayed; false otherwise.
	 */
	function showNameYourFormModal() {
		// Exit early if the 'new_template' URL parameter is not set to 'true'
		if ( ! shouldShowNameYourFormNameModal() ) {
			return false;
		}

		const modalWidget = initModal( '#frm-form-templates-modal', '440px' );
		if ( ! modalWidget ) {
			return false;
		}

		// Set the vertical offset for the modal and open it
		offsetModalY( modalWidget, '72px' );
		frmDom.modal.open( modalWidget );

		return true;
	}

	/**
	 * Handles the click event on the save form name button.
	 *
	 * @return {void}
	 */
	function onSaveFormNameButton() {
		const newFormName = document.getElementById( 'frm_new_form_name_input' ).value.trim();

		// Prepare FormData for the POST request
		const formData = new FormData();
		formData.append( 'form_id', urlParams.get( 'id' ) );
		formData.append( 'form_name', newFormName );

		// Perform the POST request
		frmDom.ajax.doJsonPost( 'rename_form', formData ).then( data => {
			// Remove the 'new_template' parameter from the URL and update the browser history
			urlParams.delete( 'new_template' );
			currentURL.search = urlParams.toString();
			history.replaceState( {}, '', currentURL.toString() );

			if ( null !== document.getElementById( 'frm_notification_settings' ) ) {
				document.getElementById( 'frm_form_name' ).value = newFormName;
				document.getElementById( 'frm_form_key' ).value = data.form_key;
			}

			// Trigger the 'Save' button click using jQuery
			jQuery( '#frm-publishing' ).find( '.frm_button_submit' ).trigger( 'click' );
		} );
	}

	/**
	 * Manages event handling for the 'Name your form' modal.
	 *
	 * Attaches click and keydown event listeners to the save button and input field.
	 *
	 * @return {void}
	 */
	function addFormNameModalEvents() {
		const saveFormNameButton = document.getElementById( 'frm-save-form-name-button' );
		const newFormNameInput = document.getElementById( 'frm_new_form_name_input' );

		// Attach click event listener
		frmDom.util.onClickPreventDefault( saveFormNameButton, onSaveFormNameButton );

		// Attach keydown event listener
		newFormNameInput.addEventListener( 'keydown', function( event ) {
			if ( event.key === 'Enter' ) {
				onSaveFormNameButton();
			}
		} );
	}

	return {
		addFormNameModalEvents,
		fieldUpdated,
		showNameYourFormModal,
	};
}

module.exports = {
	createFormSave,
	preFormSave,
};
