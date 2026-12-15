/**
 * The dashboard inbox, the inbox banner, and the email sign-up form shown in an empty inbox.
 */

const { fadeOut, postAjax } = require( './ajax' );

const EMAIL_REGEX = /^(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/i;

/**
 * Show an error under the email sign-up input until the next key press.
 *
 * @param {string} type The error type: "empty" or "invalid".
 * @return {void}
 */
function handleEmailAddressError( type ) {
	const $error = jQuery( '#frm_leave_email_error' );
	$error.removeClass( 'frm_hidden' ).attr( 'frm-error', type );

	jQuery( '#frm_leave_email' ).one( 'keyup', function() {
		$error.addClass( 'frm_hidden' );
	} );
}

/**
 * Load the API email sign-up form into #frmapi-email-form.
 *
 * @return {void}
 */
function loadApiEmailForm() {
	const formContainer = document.getElementById( 'frmapi-email-form' );
	jQuery.ajax( {
		dataType: 'json',
		url: formContainer.getAttribute( 'data-url' ),
		success( json ) {
			let form = json.renderedHtml;
			form = form.replace( /<link\b[^>]*(formidableforms.css|action=frmpro_css)[^>]*>/gi, '' );
			formContainer.innerHTML = form;
		}
	} );
}

function addMyEmailAddress() {
	const email = document.getElementById( 'frm_leave_email' ).value.trim();
	if ( '' === email ) {
		handleEmailAddressError( 'empty' );
		return;
	}

	if ( EMAIL_REGEX.test( email ) === false ) {
		handleEmailAddressError( 'invalid' );
		return;
	}

	const $hiddenForm = jQuery( '#frmapi-email-form' ).find( 'form' );
	const $hiddenEmailField = $hiddenForm.find( '[type="email"]' ).not( '.frm_verify' );
	if ( ! $hiddenEmailField.length ) {
		return;
	}

	const emptyInbox = document.getElementById( 'frm_empty_inbox' );
	if ( emptyInbox ) {
		document.getElementById( 'frm-add-my-email-address' ).remove();

		const emailWrapper = document.getElementById( 'frm_leave_email_wrapper' );
		if ( emailWrapper ) {
			emailWrapper.classList.add( 'frm_hidden' );
			const spinner = frmDom.span( { className: 'frm-wait frm_spinner' } );
			spinner.style.visibility = 'visible';
			spinner.style.float = 'none';
			spinner.style.width = 'unset';
			emailWrapper.parentElement.insertBefore(
				spinner,
				emailWrapper.nextElementSibling
			);
		}
	}

	$hiddenEmailField.val( email );
	jQuery.ajax( {
		type: 'POST',
		url: $hiddenForm.attr( 'action' ),
		data: `${ $hiddenForm.serialize() }&action=frm_forms_preview`
	} ).done( function( data ) {
		const message = jQuery( data ).find( '.frm_message' ).text().trim();
		if ( ! message.includes( 'Thanks!' ) ) {
			handleEmailAddressError( 'invalid' );
			return;
		}

		const apiForm = document.getElementById( 'frmapi-email-form' );
		const spinner = apiForm.parentElement.querySelector( '.frm_spinner' );
		if ( spinner ) {
			spinner.remove();
		}

		const showSuccessMessage = wp.hooks.applyFilters( 'frm_thank_you_on_signup', true );
		if ( showSuccessMessage ) {
			const { __ } = wp.i18n;
			// Handle successful form submission.
			// handle the Active Campaign form on the inbox page.
			document.getElementById( 'frm_leave_email_wrapper' ).replaceWith(
				frmDom.span( __( 'Thank you for signing up!', 'formidable' ) )
			);
		}
	} );
}

/**
 * Listen for click events for an API-loaded email collection form.
 *
 * This is used for the Active Campaign sign-up form in the inbox page (when there are no messages).
 */
function initAddMyEmailAddress() {
	jQuery( document ).on(
		'click',
		'#frm-add-my-email-address',
		event => {
			event.preventDefault();
			addMyEmailAddress();
		}
	);

	const emptyInbox = document.getElementById( 'frm_empty_inbox' );
	const leaveEmailInput = document.getElementById( 'frm_leave_email' );

	if ( emptyInbox && leaveEmailInput ) {
		const leaveEmailModal = document.getElementById( 'frm-leave-email-modal' );
		leaveEmailModal.classList.remove( 'frm_hidden' );
		leaveEmailModal.querySelector( '.frm_modal_footer' ).classList.add( 'frm_hidden' );

		leaveEmailInput.addEventListener(
			'keyup',
			event => {
				if ( 'Enter' === event.key ) {
					const button = document.getElementById( 'frm-add-my-email-address' );
					if ( button ) {
						button.click();
					}
				}
			}
		);
	}
}

function inboxInit() {
	jQuery( '.frm_inbox_dismiss' ).on( 'click', function( e ) {
		const message = this.parentNode.parentNode;
		const key = message.getAttribute( 'data-message' );
		const href = this.getAttribute( 'href' );
		const dismissedMessage = message.cloneNode( true );
		const dismissedMessagesWrapper = document.querySelector( '.frm-dismissed-inbox-messages' );

		if ( 'free_templates' === key && ! this.classList.contains( 'frm_inbox_dismiss' ) ) {
			return;
		}

		e.preventDefault();

		const data = {
			action: 'frm_inbox_dismiss',
			key,
			nonce: frmGlobal.nonce
		};

		const isInboxSlideIn = 'frm_inbox_slide_in' === message.id;
		if ( isInboxSlideIn ) {
			message.classList.remove( 's11-fadein' );
			message.classList.add( 's11-fadeout' );
			message.addEventListener( 'animationend', () => message.remove(), { once: true } );
		}

		postAjax(
			data,
			() => {
				if ( isInboxSlideIn ) {
					return;
				}

				if ( href !== '#' ) {
					window.location = href;
					return true;
				}

				fadeOut(
					message,
					() => {
						if ( dismissedMessagesWrapper ) {
							dismissedMessage.classList.remove( 'frm-fade' );
							dismissedMessage.querySelector( '.frm-inbox-message-heading .frm_inbox_dismiss' )?.remove();
							dismissedMessagesWrapper.append( dismissedMessage );
						}
						if ( 1 === message.parentNode.querySelectorAll( '.frm-inbox-message-container' ).length ) {
							document.getElementById( 'frm_empty_inbox' ).classList.remove( 'frm_hidden' );
							message.parentNode.closest( '.frm-active' ).classList.add( 'frm-empty-inbox' );
							loadApiEmailForm();
						}
						message.remove();
					}
				);
			}
		);
	} );

	if ( false === document.getElementById( 'frm_empty_inbox' )?.classList.contains( 'frm_hidden' ) ) {
		loadApiEmailForm();
	}
}

function inboxBannerInit() {
	const banner = document.getElementById( 'frm_banner' );
	if ( ! banner ) {
		return;
	}

	const dismissButton = banner.querySelector( '.frm-banner-dismiss' );
	document.addEventListener(
		'click',
		function( event ) {
			if ( event.target !== dismissButton ) {
				return;
			}

			const data = {
				action: 'frm_inbox_dismiss',
				key: banner.dataset.key,
				nonce: frmGlobal.nonce
			};
			postAjax(
				data,
				function() {
					jQuery( banner ).fadeOut(
						400,
						function() {
							banner.remove();
						}
					);
				}
			);
		}
	);
}

module.exports = {
	addMyEmailAddress,
	inboxBannerInit,
	inboxInit,
	initAddMyEmailAddress,
	loadApiEmailForm,
};
