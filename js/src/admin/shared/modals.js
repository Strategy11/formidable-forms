/**
 * The shared jQuery UI dialogs: the confirm modal (data-frmverify links), the info modal,
 * the bulk delete confirmation and the "Save and Reload" modal.
 */

function offsetModalY( $modal, amount ) {
	const position = {
		my: 'top',
		at: `top+${ amount }`,
		of: window
	};
	frmDom.modal.setPosition( $modal, position );
}

function saveAndReloadFormBuilder() {
	const submitButton = document.getElementById( 'frm_submit_side_top' );
	if ( submitButton.classList.contains( 'frm_submit_ajax' ) ) {
		submitButton.setAttribute( 'data-new-addon-installed', true );
	}
	submitButton.click();
}

/**
 * Shows 'Save and Reload' modal with the given message.
 *
 * @since 6.16.3
 *
 * @param {string} message
 * @return {void}
 */
function showSaveAndReloadModal( message ) {
	const { __ } = wp.i18n;
	if ( message === undefined ) {
		message = __( 'You are changing the field type. Not all field settings will appear as expected until you reload the page. Would you like to reload the page now?', 'formidable' );
	}

	const modalContent = frmDom.div( message );
	modalContent.style.padding = 'var(--gap-md)';

	const continueButton = frmDom.modal.footerButton( {
		text: __( 'Save and Reload', 'formidable' ),
		buttonType: 'primary'
	} );
	frmDom.util.onClickPreventDefault( continueButton, saveAndReloadFormBuilder );

	const cancelButton = frmDom.modal.footerButton( {
		text: __( 'Cancel', 'formidable' ),
		buttonType: 'cancel'
	} );
	cancelButton.classList.add( 'dismiss' );

	frmDom.modal.maybeCreateModal(
		'frmSaveAndReloadModal',
		{
			title: __( 'Save and Reload?', 'formidable' ),
			content: modalContent,
			footer: frmDom.div( {
				children: [ cancelButton, continueButton ]
			} )
		}
	);
}

/**
 * @param {Object}   deps
 * @param {Function} deps.initModal  Sets up a jQuery UI dialog.
 * @param {Function} deps.purifyHtml Cleans HTML before it is shown.
 * @return {Object} The modal helpers.
 */
function createModals( { initModal, purifyHtml } ) {
	function confirmModal( link ) {
		const $info = initModal( '#frm_confirm_modal', '400px' );
		const continueButton = document.getElementById( 'frm-confirmed-click' );

		if ( $info === false ) {
			return false;
		}

		// The confirm button is hidden when showLimitModal is called,
		// so make sure it is visible every time we open the modal.
		if ( continueButton ) {
			continueButton.style.display = 'block';
		}

		const verify = link.getAttribute( 'data-frmverify' );
		const btnClass = verify ? link.getAttribute( 'data-frmverify-btn' ) : '';
		const $confirmMessage = jQuery( '.frm-confirm-msg' );
		$confirmMessage.empty();

		if ( verify ) {
			$confirmMessage.append( document.createTextNode( verify ) );
			if ( btnClass ) {
				continueButton?.classList.add( btnClass );
			}
		}

		const dataAtts = link.dataset;

		if ( continueButton ) {
			for ( const i of Object.keys( continueButton.dataset ) ) {
				continueButton.removeAttribute( `data-${ i }` );
			}

			for ( const i in dataAtts ) {
				if ( i !== 'frmverify' ) {
					continueButton.setAttribute( `data-${ i }`, dataAtts[ i ] );
				}
			}
		}

		/**
		 * Triggers the pre-open action for a confirmation modal. This action passes
		 * relevant modal information and associated link to any listening hooks.
		 *
		 * @param {Object}      options       An object containing modal elements and data.
		 * @param {HTMLElement} options.$info The HTML element containing modal information.
		 * @param {string}      options.link  The link associated with the modal action.
		 */
		wp.hooks.doAction( 'frmAdmin.beforeOpenConfirmModal', { $info, link } );

		frmDom.modal.open( $info );
		continueButton?.setAttribute( 'href', link.getAttribute( 'href' ) || link.getAttribute( 'data-href' ) );
		return false;
	}

	function confirmLinkClick( link ) {
		const message = link.getAttribute( 'data-frmverify' );
		const loadedFrom = link.getAttribute( 'data-loaded-from' );

		if ( message === null || link.id === 'frm-confirmed-click' ) {
			return true;
		}

		if ( 'entries-list' === loadedFrom ) {
			return wp.hooks.applyFilters( 'frm_on_multiple_entries_delete', { link, initModal } );
		}

		return confirmModal( link );
	}

	function confirmClick( e ) {
		/*jshint validthis:true */
		e.stopPropagation();
		e.preventDefault();
		confirmLinkClick( this );
	}

	/**
	 * Initializes an info modal.
	 *
	 * @since 6.31 The first param can be an array of args.
	 *
	 * @param {Array|string}     msg   The message or the modal data (title, msg, actionUrl, actionText, closeText).
	 * @param {string|undefined} width The width (include the unit) of the modal. This is optional. Default is `400px`.
	 */
	function infoModal( msg, width ) {
		const { __ } = wp.i18n;
		const $info = initModal( '#frm_info_modal', width || '400px' );

		if ( $info === false ) {
			return false;
		}

		if ( 'string' === typeof msg ) {
			msg = { msg };
		}

		msg = {
			title: '',
			msg: __( 'Are you sure?', 'formidable' ),
			img: '',
			closeText: __( 'Got it!', 'formidable' ),
			actionUrl: '',
			actionText: '',
			noCenter: false,
			...msg,
		};

		const [ modal ] = $info;
		const titleEl = modal.querySelector( '.info-modal-title' );
		titleEl.textContent = msg.title || '';
		titleEl.classList.toggle( 'frm_hidden', ! msg.title );

		if ( msg.msg ) {
			modal.querySelector( '.frm-info-msg' ).innerHTML = purifyHtml( msg.msg );
		}

		modal.querySelector( '.info-modal-img' ).src = msg.img;
		modal.querySelector( '.info-modal-img-wrapper' ).classList.toggle( 'frm_hidden', ! msg.img );

		const closeBtn = document.getElementById( 'frm-info-click' );
		if ( msg.closeText ) {
			closeBtn.textContent = msg.closeText;
		}

		// Change the close button to primary or secondary.
		const hasAction = Boolean( msg.actionUrl );
		closeBtn.classList.toggle( 'button-primary', ! hasAction );
		closeBtn.classList.toggle( 'frm-button-primary', ! hasAction );
		closeBtn.classList.toggle( 'button-secondary', hasAction );
		closeBtn.classList.toggle( 'frm-button-secondary', hasAction );

		const actionBtn = modal.querySelector( '.info-modal-action-link' );

		if ( hasAction ) {
			actionBtn.href = msg.actionUrl;
			if ( msg.actionText ) {
				actionBtn.textContent = msg.actionText;
			}
		}

		// Show or hide the action btn.
		actionBtn.classList.toggle( 'frm_hidden', ! hasAction );

		// Handle alignment.
		modal.querySelector( '.info-modal-inside' ).classList.toggle( 'frmcenter', ! msg.noCenter );
		modal.querySelector( '.info-modal-buttons' ).classList.toggle( 'frmright', msg.noCenter );

		frmDom.modal.open( $info );
		return false;
	}

	/**
	 * Ask for confirmation before the list tables' bulk delete action runs.
	 *
	 * @return {void}
	 */
	function initBulkDeleteConfirm() {
		let doAction = false;
		let confirmedBulkDelete = false;

		jQuery( document ).on( 'click', '#doaction, #doaction2', function( event ) {
			const isTop = this.id === 'doaction';
			const suffix = isTop ? 'top' : 'bottom';
			const bulkActionSelector = document.getElementById( `bulk-action-selector-${ suffix }` );
			const confirmBulkDelete = document.getElementById( `confirm-bulk-delete-${ suffix }` );

			if ( bulkActionSelector && confirmBulkDelete ) {
				doAction = this;

				if ( ! confirmedBulkDelete && bulkActionSelector.value === 'bulk_delete' ) {
					event.preventDefault();
					confirmLinkClick( confirmBulkDelete );
					return false;
				}
			} else {
				doAction = false;
			}
		} );

		jQuery( document ).on( 'click', '#frm-confirmed-click', function( event ) {
			if ( doAction === false || event.target.classList.contains( 'frm-btn-inactive' ) ) {
				return;
			}

			if ( this.getAttribute( 'href' ) === 'confirm-bulk-delete' ) {
				event.preventDefault();
				confirmedBulkDelete = true;
				doAction.click();
				return false;
			}
		} );
	}

	return {
		confirmClick,
		confirmLinkClick,
		infoModal,
		initBulkDeleteConfirm,
	};
}

module.exports = {
	createModals,
	offsetModalY,
	showSaveAndReloadModal,
};
