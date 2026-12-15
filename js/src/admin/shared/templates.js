/**
 * Install a form from a template (solution install page, new form modal), and trash a custom template.
 */

const { fadeOut, formToData, postAjax } = require( './ajax' );

function nextInstallStep( thisStep ) {
	thisStep.classList.add( 'frm_grey' );
	thisStep.nextElementSibling.classList.remove( 'frm_grey' );
}

function showInstallFormErrorModal( message ) {
	const { __ } = wp.i18n;
	const modalContent = frmDom.div( message );
	modalContent.style.padding = '20px 40px';
	const modal = frmDom.modal.maybeCreateModal(
		'frmInstallFormErrorModal',
		{
			title: __( 'Unable to install template', 'formidable' ),
			content: modalContent
		}
	);
	modal.classList.add( 'frm_common_modal' );
}

function installNewForm( form, action, button, template = {} ) {
	const { formData = formToData( form ), link = form.elements.link.value, skipAddonCheck, setUp } = template;
	const formName = formData.template_name;
	const formDesc = formData.template_desc;

	let data = {
		action,
		xml: link,
		name: formName,
		desc: formDesc,
		form: JSON.stringify( formData ),
		nonce: frmGlobal.nonce
	};

	if ( skipAddonCheck ) {
		data.skip_addon_check = 1;
	}

	const hookName = 'frm_before_install_new_form';
	const filterArgs = { formData };
	data = wp.hooks.applyFilters( hookName, data, filterArgs );

	postAjax( data, function( response ) {
		if ( response.missing_addons?.length ) {
			const { showTemplateDependencies } = require( '../template-dependencies' );
			showTemplateDependencies( response.missing_addons, button, ( skip, addonsSetUp ) => {
				button.classList.add( 'frm_loading_button' );
				installNewForm( form, action, button, { formData, link, skipAddonCheck: skip, setUp: addonsSetUp } );
			}, setUp );
		} else if ( response.redirect !== undefined ) {
			const { redirect } = response;
			if ( form.elements.redirect === undefined ) {
				window.location = redirect;
			} else {
				const href = document.getElementById( 'frm-redirect-link' );
				if ( link !== undefined && href ) {
					// Show the next installation step.
					href.setAttribute( 'href', redirect );
					href.classList.remove( 'frm_grey', 'disabled' );
					nextInstallStep( form.parentNode.parentNode );
					button.classList.add( 'frm_grey', 'disabled' );
				}
			}
		} else {
			jQuery( '.spinner' ).css( 'visibility', 'hidden' );

			// Show response.message
			if ( 'string' === typeof response.message ) {
				showInstallFormErrorModal( response.message );
			}
		}
		button.classList.remove( 'frm_loading_button' );
	} );
}

function installTemplate( e ) {
	/*jshint validthis:true */
	const action = this.elements.type.value;
	const button = this.querySelector( 'button' );
	e.preventDefault();
	button.classList.add( 'frm_loading_button' );
	installNewForm( this, action, button );
}

function trashTemplate( e ) {
	/*jshint validthis:true */
	const id = this.getAttribute( 'data-id' );
	e.preventDefault();

	const data = {
		action: 'frm_forms_trash',
		id,
		nonce: frmGlobal.nonce
	};
	postAjax( data, function() {
		const card = document.getElementById( `frm-template-custom-${ id }` );
		fadeOut( card, function() {
			card.remove();
		} );
	} );
}

module.exports = {
	installNewForm,
	installTemplate,
	trashTemplate,
};
