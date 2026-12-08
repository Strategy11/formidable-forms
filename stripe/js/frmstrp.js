( function() {
	const SETUP_INTENT_PREFIX = 'seti_';
	let stripeRequiresHttps = false;
	let thisForm = false;
	let formID = 0;
	let event = false;
	let frmstripe;
	let running = 100;
	let elements;
	let isStripeLink = false;
	let linkAuthenticationElementIsComplete = false;
	let linkAuthenticationElementIsEmpty = true;
	let stripeLinkElementIsComplete = false;
	let linkSubmitController = false;
	let failedPaymentCleanupPending = false;
	let priceChangedTimer = 0;
	let webFontSources = false;
	let stripeLinkLoads = 0;
	// The fonts option the first Stripe Link mount used, so a remount does not read the font files again.
	let stripeLinkFonts;
	// The intent input the Stripe Link elements are mounted against.
	let mountedIntentInput = false;
	// What the first Stripe Link mount put in place, so a switch to another intent can mount new
	// elements into the same targets instead of rearranging the form again.
	let stripeLinkMount = false;
	let linkAuthElement = false;
	let linkPaymentElement = false;
	// The mapped Email field, its input and the Stripe email mount, used to show errors under the Stripe email.
	let linkEmailMount = false;
	// The billing details last sent to the Payment Element, so an unchanged value is not sent again.
	let lastBillingDetails = '';
	let billingDetailsTimer = 0;
	// Forms already listening for name and address changes, so a remount does not add a second listener.
	const formsListeningForBillingDetails = new WeakSet();

	// How long to wait after the last keystroke in a mapped name or address field before updating Stripe.
	const BILLING_DETAILS_DELAY = 300;

	const triggerCustomEvent = function( el, eventName, data ) {
		frmFrontForm.triggerCustomEvent( el, eventName, data );
	};

	/**
	 * @param {Event} e
	 */
	function validateForm( e ) {
		thisForm = this;
		formID = jQuery( thisForm ).find( 'input[name="form_id"]' ).val();

		if ( shouldProcessForm() ) {
			e.preventDefault();
			if ( stripeRequiresHttps ) {
				showHttpsError();
				return;
			}
			event = e;
			processForm();
			return;
		}

		frmFrontForm.submitFormManual( e, thisForm );

		return false;
	}

	/**
	 * @return {boolean} True if form should be processed by Stripe.
	 */
	function shouldProcessForm() {
		if ( formID != frm_stripe_vars.form_id ) {
			return false;
		}

		if ( ! currentActionTypeShouldBeProcessed() ) {
			return false;
		}

		const ccField = jQuery( getCardElement( thisForm ) );
		if ( ccField.length && ! ccField.is( ':hidden' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Get the Payment field element Stripe renders into.
	 *
	 * A form can have a Payment field for each gateway, like one for a Stripe action
	 * and one for a PayPal action, each shown by conditional logic. Stripe has to
	 * use the field its own action is set to, or it renders into the other
	 * gateway's field.
	 *
	 * @since x.x
	 *
	 * @param {Document|HTMLElement} root The document or form to look in.
	 * @return {HTMLElement|null} The card element, or null when there is none.
	 */
	function getCardElement( root ) {
		let cardElement = null;

		each( [ getActiveStripeSetting() ].concat( getStripeSettings() ), function( setting ) {
			const fieldId = setting ? parseInt( setting.credit_card, 10 ) : 0;
			if ( fieldId ) {
				cardElement = root.querySelector( `#frm_field_${ fieldId }_container .frm-card-element` );
			}
			return ! cardElement;
		} );

		return cardElement || root.querySelector( '.frm-card-element' );
	}

	/**
	 * Check if conditional logic is hiding the Stripe Payment field, or the section it is in.
	 * While it is hidden there is nothing for Stripe to collect, so Stripe must not hold the
	 * submit button disabled. Another gateway's Payment field may be the one showing.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} form
	 * @return {boolean} True if the Stripe Payment field is conditionally hidden.
	 */
	function paymentFieldIsConditionallyHidden( form ) {
		const cardElement = form ? getCardElement( form ) : null;
		const fieldContainer = cardElement ? cardElement.closest( '.frm_form_field' ) : null;

		if ( ! fieldContainer ) {
			return false;
		}

		if ( 'none' === fieldContainer.style.display ) {
			return true;
		}

		const parentSection = fieldContainer.closest( '.frm_section_heading' );
		return Boolean( parentSection ) && 'none' === parentSection.style.display;
	}

	/**
	 * Toggle the submit button as conditional logic shows or hides the Stripe Payment field.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} form
	 * @param {HTMLElement} cardElement
	 * @return {void}
	 */
	function listenForFieldMutations( form, cardElement ) {
		const fieldContainer = cardElement.closest( '.frm_form_field' );
		if ( ! fieldContainer ) {
			return;
		}

		const observer = new MutationObserver( handleMutations );
		observer.observe( fieldContainer, { attributes: true, attributeFilter: [ 'style' ] } );

		const section = fieldContainer.closest( '.frm_section_heading' );
		if ( section ) {
			observer.observe( section, { attributes: true, attributeFilter: [ 'style' ] } );
		}

		function handleMutations() {
			if ( failedPaymentCleanupPending ) {
				// The failed-payment cleanup enables submit when it finishes.
				return;
			}

			if ( ! submitButtonIsConditionallyDisabled( form ) && ( paymentFieldIsConditionallyHidden( form ) || readyToSubmitStripeLink( form ) ) ) {
				thisForm = form;
				running = 0;
				enableSubmit();
				return;
			}

			disableSubmit( form );
		}
	}

	/**
	 * @return {boolean} True if current action type should be processed.
	 */
	function currentActionTypeShouldBeProcessed() {
		const action = jQuery( thisForm ).find( 'input[name="frm_action"]' ).val();

		if ( 'object' !== typeof window.frmProForm || 'function' !== typeof window.frmProForm.currentActionTypeShouldBeProcessed ) {
			return 'create' === action;
		}

		return window.frmProForm.currentActionTypeShouldBeProcessed(
			action,
			{
				thisForm
			}
		);
	}

	function processForm() {
		const $form = jQuery( thisForm );

		// Run javascript validation.
		$form.addClass( 'frm_js_validate' );

		if ( ! validateFormSubmit( $form ) ) {
			return;
		}

		frmFrontForm.showSubmitLoading( $form );
		const meta = addName( $form );

		addAddressMeta( meta );

		if ( ! isStripeLink ) {
			return;
		}

		stripeLinkSubmit( $form.get( 0 ), meta );
	}

	/**
	 * Submit a form for Stripe link.
	 * First it forces a form submission (with AJAX) so create an entry before calling confirmSetup/confirmPayment.
	 * confirmSetup gets called for a recurring payment and confirmPayment is called for one-time payments.
	 * In both cases they redirect to the return url which uses the frmstrplinkreturn AJAX action.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {Element} object
	 * @param {Object}  meta
	 * @return {void}
	 */
	function stripeLinkSubmit( object, meta ) {
		object.classList.add( 'frm_trigger_event_on_submit', 'frm_ajax_submit' );

		// Replace the previous listener even when validation did not trigger a submit event.
		if ( linkSubmitController ) {
			linkSubmitController.abort();
		}

		linkSubmitController = new AbortController();
		object.addEventListener( 'frmSubmitEvent', confirmPayment, { once: true, signal: linkSubmitController.signal } );
		running = 0;
		submitForm();

		function confirmPayment( event ) {
			if ( ! checkEventDataForError( event ) ) {
				return;
			}

			reloadOnBackForward();

			let params = {
				elements,
				confirmParams: {
					return_url: getReturnUrl()
				}
			};

			params = addBillingDetailsToParams( params, meta );

			// A setup intent has to be confirmed with confirmSetup and a payment intent with
			// confirmPayment, so the mounted intent decides, not whether any action is recurring.
			const confirmFunction = isSetupIntentMounted() ? 'confirmSetup' : 'confirmPayment';
			const billingDetails = params.confirmParams.payment_method_data.billing_details;

			if ( 'confirmPayment' === confirmFunction && billingDetails.address?.line1?.trim() && billingDetails.name?.trim() ) {
				params.confirmParams.shipping = billingDetails;
			}

			frmstripe[ confirmFunction ]( params ).then( handleConfirmPromise );
		}

		function getReturnUrl() {
			const url = new URL( frm_stripe_vars.ajax );

			url.searchParams.append( 'action', 'frmstrplinkreturn' );
			return url.toString();
		}

		function handleConfirmPromise( result ) {
			if ( result.error ) {
				handleConfirmPaymentError( result.error );
			}
		}

		function handleConfirmPaymentError( error ) {
			running--;

			const fieldset = jQuery( object ).find( '.frm_form_field' );
			fieldset.removeClass( 'frm_doing_ajax' );

			// Don't show validation_error here as those are added automatically to the email and postal code fields, etc.
			if ( 'card_error' === error.type || 'invalid_request_error' === error.type || 'form_submit_error' === error.type ) {
				const cardErrors = object.querySelector( '.frm-card-errors' );
				if ( cardErrors ) {
					cardErrors.textContent = error.message;
				}
			}

			// Keep submit disabled until the failed records are cleaned up.
			// Otherwise a fast retry could create a payment row that the cleanup then marks as failed.
			failedPaymentCleanupPending = true;
			const afterCleanup = () => {
				failedPaymentCleanupPending = false;
				enableSubmit();
				object.classList.remove( 'frm_loading_form' );
			};
			checkFailedPayment( object, error ).then( afterCleanup, afterCleanup );
		}

		/**
		 * Check the event content for any possible errors.
		 * Some types of errors will appear here, like the errors added when calling FrmStrpLiteActionsController::trigger_gateway.
		 *
		 * @since 6.10
		 *
		 * @param {CustomEvent} event
		 * @return {boolean} True if no errors found in event data.
		 */
		function checkEventDataForError( event ) {
			if ( ! event.frmData || ! event.frmData.content.length || ! event.frmData.content.includes( '<div class="frm_error_style' ) ) {
				return true;
			}

			const element = document.createElement( 'div' );
			element.innerHTML = event.frmData.content;

			const error = element.querySelector( '.frm_error_style' );
			if ( error ) {
				handleConfirmPaymentError( {
					type: 'form_submit_error',
					message: error.textContent
				} );
				return false;
			}

			return true;
		}
	}

	/**
	 * Add address values to the payment meta when an address field is mapped in the payment action.
	 *
	 * @since 6.34
	 *
	 * @param {Object} cardObject
	 * @return {void}
	 */
	function addAddressMeta( cardObject ) {
		let addressID = '';

		each(
			getStripeSettings(),
			function( setting ) {
				if ( setting.address ) {
					addressID = setting.address;
				}
			}
		);

		if ( '' === addressID ) {
			return;
		}

		let prefix = '';
		let addressContainer = document.querySelector( `#frm_field_${ addressID }_container, .frm_field_${ addressID }_container` );

		if ( ! addressContainer ) {
			const line1Input = document.querySelector( `input[name="item_meta[${ addressID }][line1]"]` );
			if ( line1Input ) {
				prefix = `${ addressID }][`;
				addressContainer = line1Input.parentNode;
			}
		}

		if ( ! addressContainer ) {
			return;
		}

		addValToRequest( addressContainer, `${ prefix }line1`, cardObject, 'address_line1' );
		addValToRequest( addressContainer, `${ prefix }line2`, cardObject, 'address_line2' );
		addValToRequest( addressContainer, `${ prefix }city`, cardObject, 'address_city' );
		addValToRequest( addressContainer, `${ prefix }state`, cardObject, 'address_state' );
		addValToRequest( addressContainer, `${ prefix }zip`, cardObject, 'address_zip' );

		const countryDropdown = addressContainer.querySelector( `select[name$="[${ prefix }country]"]` );
		if ( ! countryDropdown ) {
			return;
		}

		const countryOption = countryDropdown.querySelector( `option[value="${ countryDropdown.value }"]` );
		if ( countryOption?.getAttribute( 'data-code' ) ) {
			cardObject.address_country = countryOption.getAttribute( 'data-code' );
		}
	}

	/**
	 * Add a single address input value to the card object if it is filled.
	 *
	 * @since 6.34
	 *
	 * @param {Element} container
	 * @param {string}  inputName
	 * @param {Object}  cardObject
	 * @param {string}  objectName
	 * @return {void}
	 */
	function addValToRequest( container, inputName, cardObject, objectName ) {
		const input = container.querySelector( `input[name$="[${ inputName }]"], select[name$="[${ inputName }]"]` );
		if ( input?.value ) {
			cardObject[ objectName ] = input.value;
		}
	}

	/**
	 * Add billing details built from the payment meta to the confirm params.
	 *
	 * @since 6.34
	 *
	 * @param {Object} params
	 * @param {Object} meta
	 * @return {Object} The confirm params with billing details included.
	 */
	function addBillingDetailsToParams( params, meta ) {
		params.confirmParams.payment_method_data = {
			billing_details: convertToAddressObject( meta )
		};
		return params;
	}

	/**
	 * Convert flat address_* meta keys to the nested address object Stripe expects.
	 *
	 * @since 6.34
	 *
	 * @param {Object} meta
	 * @return {Object} Billing details with a nested address object.
	 */
	function convertToAddressObject( meta ) {
		const newMeta = { address: {} };

		Object.keys( meta ).forEach(
			function( key ) {
				if ( 'address_zip' === key ) {
					newMeta.address.postal_code = meta[ key ];
				} else if ( 0 === key.indexOf( 'address_' ) ) {
					newMeta.address[ key.replace( 'address_', '' ) ] = meta[ key ];
				} else {
					newMeta[ key ] = meta[ key ];
				}
			}
		);

		return newMeta;
	}

	/**
	 * Get the intent input the payment element should be mounted to.
	 *
	 * A form creates one intent per intent type, so there can be a payment intent and a setup intent
	 * on the same form, and confirming the wrong one charges the wrong thing. Only the server can
	 * read the actions' conditional logic, so it marks the paying action's intent with data-active.
	 *
	 * The fallbacks cover an intent rendered without data-active: the first input whose action is a
	 * known Stripe action, then the first input.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} form
	 * @param {number}      formId
	 * @return {HTMLElement|false} The intent input, or false when the form has none.
	 */
	function getIntentInputToMount( form, formId ) {
		const inputs = form.querySelectorAll( `input[name="frmintent${ formId }[]"]` );

		if ( ! inputs.length ) {
			return false;
		}

		const active = form.querySelector( `input[name="frmintent${ formId }[]"][data-active="1"]` );

		if ( active ) {
			return active;
		}

		let matched = false;

		each( inputs, function( input ) {
			if ( getSettingForAction( input.getAttribute( 'data-action' ) ) ) {
				matched = input;
				return false;
			}
		} );

		return matched || inputs[ 0 ];
	}

	/**
	 * Get the payment action settings for an action id.
	 *
	 * @since x.x
	 *
	 * @param {string|number} actionId
	 * @return {Object|false} The action settings, or false when no Stripe action has this id.
	 */
	function getSettingForAction( actionId ) {
		if ( ! actionId ) {
			return false;
		}

		let matched = false;

		each( getStripeSettings(), function( setting ) {
			if ( parseInt( setting.id, 10 ) === parseInt( actionId, 10 ) ) {
				matched = setting;
				return false;
			}
		} );

		return matched;
	}

	/**
	 * Get the settings for the action the mounted intent was priced for.
	 *
	 * @since x.x
	 *
	 * @return {Object|false} The action settings, or false when there are no Stripe actions.
	 */
	function getActiveStripeSetting() {
		const setting = mountedIntentInput && getSettingForAction( mountedIntentInput.getAttribute( 'data-action' ) );

		return setting || getStripeSettings()[ 0 ] || false;
	}

	/**
	 * Check if the mounted intent is a setup intent.
	 *
	 * @since x.x
	 *
	 * @return {boolean} True when a setup intent is mounted.
	 */
	function isSetupIntentMounted() {
		if ( mountedIntentInput ) {
			return mountedIntentInput.value.startsWith( SETUP_INTENT_PREFIX );
		}

		return isRecurring();
	}

	/**
	 * Check if the stripe setting is for a recurring payment.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @return {boolean} True if payment is recurring.
	 */
	function isRecurring() {
		let isRecurring = false;

		each(
			getStripeSettings(),
			function( setting ) {
				if ( 'recurring' === setting.one ) {
					isRecurring = true;
					return false;
				}
			}
		);

		return isRecurring;
	}

	/**
	 * @param {Object} $form
	 * @return {boolean} false if there are errors.
	 */
	function validateFormSubmit( $form ) {
		const errors = frmFrontForm.validateFormSubmit( $form );
		const keys = Object.keys( errors );

		if ( 1 === keys.length && errors[ keys[ 0 ] ] === '' ) {
			// Pop the empty error that gets added by invisible recaptcha.
			keys.pop();
		}

		return 0 === keys.length;
	}

	function addName( $form ) {
		let firstNameID = '';
		let lastNameID = '';

		const cardObject = {};
		const { settings } = frm_stripe_vars;

		/**
		 * Gets first, middle or last name from the given field.
		 *
		 * @param {number|HTMLElement} field        Field ID or Field element.
		 * @param {string}             subFieldName Subfield name.
		 * @return {string} Name field value.
		 */
		const getNameFieldValue = function( field, subFieldName ) {
			if ( 'object' !== typeof field ) {
				field = document.getElementById( `frm_field_${ field }_container` );
			}

			if ( ! field || 'object' !== typeof field || 'function' !== typeof field.querySelector ) {
				return '';
			}

			const subFieldEl = field.querySelector( `.frm_combo_inputs_container .frm_form_subfield-${ subFieldName } input` );
			if ( ! subFieldEl ) {
				return '';
			}

			return subFieldEl.value;
		};

		for ( let i = 0; i < settings.length; i++ ) {
			firstNameID = settings[ i ].first_name;
			lastNameID = settings[ i ].last_name;
		}

		/**
		 * Returns a name field container or element.
		 *
		 * @param {number}      fieldID
		 * @param {string}      type    Either 'container' or 'field'
		 * @param {object|null} $form
		 * @return {HTMLElement|null} Name field container or element.
		 */
		function getNameFieldItem( fieldID, type, $form = null ) {
			const queryForNameFieldIsFound = 'object' === typeof window.frmProForm && 'function' === typeof window.frmProForm.queryForNameField;

			if ( type === 'container' ) {
				return queryForNameFieldIsFound
					? window.frmProForm.queryForNameField( fieldID, 'container' )
					: document.querySelector( `#frm_field_${ fieldID }_container, .frm_field_${ fieldID }_container` );
			}

			return queryForNameFieldIsFound
				? window.frmProForm.queryForNameField( fieldID, 'field', $form[ 0 ] )
				: $form[ 0 ].querySelector( `#frm_field_${ fieldID }_container input, input[name="item_meta[${ fieldID }]"], .frm_field_${ fieldID }_container input` );
		}

		if ( firstNameID !== '' ) {
			const firstFieldContainer = getNameFieldItem( firstNameID, 'container' );
			if ( firstFieldContainer?.querySelector( '.frm_combo_inputs_container' ) ) { // This is a name field.
				cardObject.name = getNameFieldValue( firstFieldContainer, 'first' );
			} else {
				const firstField = getNameFieldItem( firstNameID, 'field', $form );
				if ( firstField?.value ) {
					cardObject.name = firstField.value;
				}
			}
		}

		if ( lastNameID !== '' ) {
			const lastFieldContainer = getNameFieldItem( lastNameID, 'container' );
			if ( lastFieldContainer?.querySelector( '.frm_combo_inputs_container' ) ) { // This is a name field.
				cardObject.name = `${ cardObject.name } ${ getNameFieldValue( lastFieldContainer, 'last' ) }`;
			} else {
				const lastField = getNameFieldItem( lastNameID, 'field', $form );
				if ( lastField?.value ) {
					cardObject.name = `${ cardObject.name } ${ lastField.value }`;
				}
			}
		}

		return cardObject;
	}

	function submitForm() {
		if ( running > 0 ) {
			return;
		}
		frmFrontForm.submitFormManual( event, thisForm );
	}

	function enableSubmit() {
		if ( running > 0 ) {
			return;
		}

		thisForm.classList.add( 'frm_loading_form' );
		frmFrontForm.removeSubmitLoading( jQuery( thisForm ), 'enable', 0 );

		triggerCustomEvent( document, 'frmStripeLiteEnableSubmit', { form: thisForm } );
	}

	function getPriceFields() {
		const priceFields = [];

		function checkStripeSettingForPriceFields( setting ) {
			if ( -1 !== setting.fields ) {
				each( setting.fields, addFieldDataToPriceFieldsArray );
			}

			// Conditional logic fields decide which action is paying, so a change to one of them can
			// change the intent or the amount even when no action uses a shortcode amount.
			if ( setting.logic_fields ) {
				each( setting.logic_fields, addFieldDataToPriceFieldsArray );
			}
		}

		function addFieldDataToPriceFieldsArray( field ) {
			if ( isNaN( field ) ) {
				priceFields.push( `field_${ field }` );
			} else {
				priceFields.push( field );
			}
		}

		each( getStripeSettings(), checkStripeSettingForPriceFields );

		return priceFields;
	}

	/**
	 * Get all variables from frm_stripe_vars.settings that match the Stripe gateway.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @return {Array} Array of Stripe settings.
	 */
	function getStripeSettings() {
		const stripeSettings = [];
		each(
			frm_stripe_vars.settings,
			function( setting ) {
				if ( setting.gateways.includes( 'stripe' ) ) {
					stripeSettings.push( setting );
				}
			}
		);
		return stripeSettings;
	}

	// Update price intent on change.
	function priceChanged( _, field, fieldId ) {
		const price = getPriceFields();
		let run = price.includes( fieldId ) || price.includes( field.id );
		if ( ! run ) {
			for ( let i = 0; i < price.length; i++ ) {
				if ( field.id.indexOf( price[ i ] ) === 0 ) {
					run = true;
				}
			}
		}
		if ( run ) {
			clearTimeout( priceChangedTimer );
			priceChangedTimer = setTimeout( updateIntentAmount( field ), 600 );
		}
	}

	/**
	 * Get a callback that sends the current form values so the intent amount can be updated.
	 * The call is skipped when the form has no intents to update.
	 *
	 * @since 6.35
	 *
	 * @param {Element} field The price field that changed.
	 * @return {Function} Callback for the debounce timer.
	 */
	function updateIntentAmount( field ) {
		return function() {
			const form = jQuery( field ).closest( 'form' );
			const formId = form.find( '[name="form_id"]' ).val();

			if ( ! form.find( `[name^="frmintent${ formId }"]` ).length ) {
				// There are no intents to update.
				return;
			}

			const data = {
				action: 'frm_strp_amount',
				form: JSON.stringify( form.serializeArray() ),
				nonce: frm_stripe_vars.nonce
			};
			postAjax( data, response => {
				handleAmountResponse( response, form.get( 0 ) );
			} );
		};
	}

	/**
	 * Handle the response from the amount update request.
	 *
	 * The response says which action each intent is priced for, and which intent is the one being
	 * paid. When conditional logic moves the payment to the other intent, the elements are mounted
	 * again against it. Otherwise the elements re-read the intent when its amount changed.
	 *
	 * @since x.x
	 *
	 * @param {Object|string} response
	 * @param {HTMLElement}   form
	 * @return {void}
	 */
	function handleAmountResponse( response, form ) {
		if ( ! response?.success || ! response.data?.intents ) {
			return;
		}

		let amountChanged = false;
		let activeInput = false;

		each( response.data.intents, function( intent ) {
			if ( ! intent?.id ) {
				return;
			}

			const input = getIntentInputForSecret( form, intent.id );

			if ( ! input ) {
				return;
			}

			if ( intent.action ) {
				input.setAttribute( 'data-action', intent.action );
			}

			if ( undefined !== intent.active ) {
				input.setAttribute( 'data-active', intent.active ? '1' : '0' );

				if ( intent.active ) {
					activeInput = input;
				}
			}

			if ( intent.changed ) {
				amountChanged = true;
			}
		} );

		if ( ! isStripeLink ) {
			return;
		}

		if ( activeInput && activeInput !== mountedIntentInput ) {
			// Conditional logic moved the payment onto the other intent. New elements read the new
			// amount themselves, so there is nothing left for fetchUpdates() to do.
			remountStripeLinkElements( activeInput );
			return;
		}

		if ( amountChanged && elements ) {
			elements.fetchUpdates();
		}
	}

	/**
	 * Find the intent input holding a client secret.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} form
	 * @param {string}      clientSecret
	 * @return {HTMLElement|false} The matching input, or false when there is none.
	 */
	function getIntentInputForSecret( form, clientSecret ) {
		let matched = false;

		each( form.querySelectorAll( '[name^="frmintent"]' ), function( input ) {
			if ( input.value === clientSecret ) {
				matched = input;
				return false;
			}
		} );

		return matched;
	}

	function postAjax( data, success ) {
		const xmlHttp = new XMLHttpRequest();
		const params = typeof data === 'string' ? data : Object.keys( data ).map(
			function( k ) {
				return `${ encodeURIComponent( k ) }=${ encodeURIComponent( data[ k ] ) }`;
			}
		).join( '&' );

		xmlHttp.open( 'post', frm_stripe_vars.ajax, true );
		xmlHttp.onreadystatechange = function() {
			let response;
			if ( xmlHttp.readyState > 3 && xmlHttp.status === 200 ) {
				response = xmlHttp.responseText;
				if ( response !== '' ) {
					try {
						response = JSON.parse( response );
					} catch ( error ) {
						response = '';
					}
				}
				success( response );
			}
		};
		xmlHttp.setRequestHeader( 'X-Requested-With', 'XMLHttpRequest' );
		xmlHttp.setRequestHeader( 'Content-type', 'application/x-www-form-urlencoded' );
		xmlHttp.send( params );
		return xmlHttp;
	}

	function loadElements() {
		if ( stripeRequiresHttps ) {
			showHttpsError();
			return;
		}

		if ( document.getElementsByClassName( 'frm-card-element' ).length ) {
			maybeLoadStripeLink();
		}
	}

	/**
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @return {boolean} True if stripe link loads successfully.
	 */
	function maybeLoadStripeLink() {
		const stripeLinkForm = document.querySelector( 'form.frm_stripe_link_form' );
		if ( ! stripeLinkForm ) {
			return false;
		}

		const formId = parseInt( stripeLinkForm.querySelector( 'input[name="form_id"]' ).value );
		const intentField = getIntentInputToMount( stripeLinkForm, formId );

		if ( ! intentField ) {
			return false;
		}

		mountedIntentInput = intentField;

		disableSubmit( stripeLinkForm );
		loadStripeLinkElements( intentField.value );

		triggerCustomEvent(
			document,
			'frmStripeLiteLoad',
			{
				form: stripeLinkForm
			}
		);

		return true;
	}

	/**
	 * Disable submit button for a target form.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {Element} form
	 * @return {void}
	 */
	function disableSubmit( form ) {
		if ( paymentFieldIsConditionallyHidden( form ) ) {
			// There is nothing for Stripe to collect, so it has no reason to block the submit button.
			return;
		}

		jQuery( form ).find( 'input[type="submit"],input[type="button"],button[type="submit"]' ).not( '.frm_prev_page' ).attr( 'disabled', 'disabled' );
		triggerCustomEvent( document, 'frmStripeLiteDisableSubmit', { form } );
	}

	/**
	 * Load elements for Stripe link (a Link Authentication Element and a Payment Element).
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {string} clientSecret
	 * @return {void}
	 */
	function loadStripeLinkElements( clientSecret ) {
		const cardElement = getCardElement( document );
		if ( ! cardElement ) {
			return;
		}

		const appearance = getStripeAppearance( cardElement );

		// A frmPageChanged event while a font file is read starts another load, and only the latest one mounts.
		const load = ++stripeLinkLoads;
		const mountElements = fonts => {
			if ( load !== stripeLinkLoads ) {
				return;
			}

			stripeLinkFonts = fonts;
			elements = frmstripe.elements( { clientSecret, appearance, fonts } );
			isStripeLink = true;

			insertAuthenticationElement( cardElement );
			insertPaymentElement( cardElement );

			const form = cardElement.closest( 'form' );
			if ( form ) {
				listenForFieldMutations( form, cardElement );
			}

			triggerCustomEvent(
				document,
				'frmStripeLiteLoadElements',
				{ cardElement }
			);
		};

		const fonts = getStripeFonts();
		if ( fonts.some( font => font instanceof Promise ) ) {
			// Wait for this site's font files to be read, so they can be passed to Stripe.
			Promise.all( fonts ).then( mountElements );
		} else {
			mountElements( fonts );
		}
	}

	/**
	 * Customize the Stripe elements using the Stripe Appearance API.
	 *
	 * @since x.x Moved out of loadStripeLinkElements() so a remount reuses the same appearance.
	 *
	 * @param {HTMLElement} cardElement
	 * @return {Object} The appearance settings for Stripe Elements.
	 */
	function getStripeAppearance( cardElement ) {
		const backdrop = getBackdropColor( cardElement );
		const appearance = {
			theme: 'stripe',
			variables: {
				fontSizeBase: frm_stripe_vars.baseFontSize,
				colorText: maybeAdjustColorForStripe( frm_stripe_vars.appearanceRules[ '.Input' ].color, backdrop ),
				colorBackground: maybeAdjustColorForStripe( frm_stripe_vars.appearanceRules[ '.Input' ].backgroundColor, backdrop ),
				fontSmooth: 'auto'
			},
			rules: getAppearanceRules()
		};

		const primaryColor = frm_stripe_vars.appearanceRules[ '.Input:focus' ]?.borderColor;
		if ( primaryColor ) {
			appearance.variables.colorPrimary = maybeAdjustColorForStripe( primaryColor, backdrop );
		}

		addContainerBackgrounds( appearance.rules, backdrop );

		return appearance;
	}

	/**
	 * Mount the Stripe Link elements against a different intent.
	 *
	 * Stripe ties an Elements group to one client secret, so the only way to follow a switch between
	 * a payment intent and a setup intent is to destroy the elements and build them again. The email
	 * already typed is carried across, since the rebuilt Link Authentication Element starts empty.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} input The intent input to mount instead.
	 * @return {void}
	 */
	function remountStripeLinkElements( input ) {
		if ( ! stripeLinkMount || ! input?.value ) {
			return;
		}

		const email = stripeLinkMount.emailInput?.value || '';

		each( [ linkAuthElement, linkPaymentElement ], function( element ) {
			if ( element && 'function' === typeof element.destroy ) {
				element.destroy();
			}
		} );

		linkAuthElement = false;
		linkPaymentElement = false;

		// The new elements start empty, so the form is not ready to submit until they are complete
		// again. Leaving these true would let a submit through with no payment method.
		linkAuthenticationElementIsComplete = false;
		stripeLinkElementIsComplete = false;
		disableSubmit( stripeLinkMount.cardElement.closest( 'form' ) );

		mountedIntentInput = input;
		elements = frmstripe.elements( { clientSecret: input.value, appearance: getStripeAppearance( stripeLinkMount.cardElement ), fonts: stripeLinkFonts } );

		createAuthenticationElement( email );
		createPaymentElement();
	}

	/**
	 * Match the boxes Stripe draws around payment methods to the form background.
	 * Without this, the stripe theme fills them with colorBackground, the same color as the inputs.
	 * A background set with the frm_stripe_appearance_rules filter is kept.
	 *
	 * @since x.x
	 *
	 * @param {Object}        rules    Appearance rules to add to.
	 * @param {Array<number>} backdrop RGB channels of the background behind the payment field.
	 * @return {void}
	 */
	function addContainerBackgrounds( rules, backdrop ) {
		const backgroundColor = `rgb(${ backdrop.join( ', ' ) })`;

		[ '.AccordionItem', '.Block', '.Tab' ].forEach( selector => {
			if ( rules[ selector ]?.backgroundColor ) {
				return;
			}
			rules[ selector ] = { ...rules[ selector ], backgroundColor };
		} );
	}

	/**
	 * Stripe doesn't support RGBA so blend it over the backdrop and convert it to HEX.
	 * Dropping the alpha instead turns a transparent field background into a solid one.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {string}        color
	 * @param {Array<number>} backdrop RGB channels that the color is blended over.
	 * @return {string} Converted color value.
	 */
	function maybeAdjustColorForStripe( color, backdrop = [ 255, 255, 255 ] ) {
		if ( 0 !== color.indexOf( 'rgba' ) ) {
			return color;
		}

		const rgba = color.replace( /^rgba?\(|\)$/g, '' ).trim().split( /[\s,/]+/ );
		const alpha = getColorAlpha( rgba[ 3 ] );
		const rgb = getColorChannelsForStripe( rgba );
		const hex = rgb.map( ( channel, i ) => Math.round( ( alpha * channel ) + ( ( 1 - alpha ) * backdrop[ i ] ) ).toString( 16 ).padStart( 2, '0' ) );

		return `#${ hex.join( '' ) }`;
	}

	/**
	 * Normalize numeric and percentage alpha values to the range Stripe colors need.
	 *
	 * @since 7.1
	 *
	 * @param {string} rawAlpha CSS alpha component.
	 * @return {number} Alpha between zero and one, defaulting to one.
	 */
	function getColorAlpha( rawAlpha = '' ) {
		const parsed = parseFloat( rawAlpha );
		const alpha = rawAlpha.endsWith( '%' ) ? parsed / 100 : parsed;
		return isNaN( alpha ) ? 1 : Math.max( 0, Math.min( 1, alpha ) );
	}

	/**
	 * Normalize RGB percentages and sRGB values to byte channels.
	 *
	 * @since 7.1
	 *
	 * @param {Array<string>} channels CSS color components.
	 * @param {boolean}       isSRGB   Whether numeric channels use the zero to one scale.
	 * @return {Array<number>} RGB channels between zero and 255.
	 */
	function getColorChannelsForStripe( channels, isSRGB = false ) {
		return channels.slice( 0, 3 ).map( channel => {
			const value = parseFloat( channel );
			const scaled = channel.endsWith( '%' ) ? value / 100 * 255 : value * ( isSRGB ? 255 : 1 );
			return Math.round( Math.max( 0, Math.min( 255, scaled ) ) );
		} );
	}

	/**
	 * Get the RGB channels of the first solid background behind an element.
	 * A partly transparent ancestor is skipped, so the result is approximate there.
	 *
	 * @since 7.1
	 *
	 * @param {Element} element
	 * @return {Array<number>} RGB channels, white when no ancestor has a solid background.
	 */
	function getBackdropColor( element ) {
		for ( let parent = element.parentElement; parent; parent = parent.parentElement ) {
			const color = window.getComputedStyle( parent ).backgroundColor;
			const match = color.match( /^(rgba?\(|color\(srgb )([^)]+)\)$/ );
			if ( ! match ) {
				continue;
			}
			const channels = match[ 2 ].trim().split( /[\s,/]+/ );
			if ( 1 !== getColorAlpha( channels[ 3 ] ) ) {
				continue;
			}
			const isSRGB = match[ 1 ].startsWith( 'color(' );
			return getColorChannelsForStripe( channels, isSRGB );
		}
		return [ 255, 255, 255 ];
	}

	/**
	 * The Authentication Element includes an email field that works with the Payment element.
	 * If the email matches a Stripe link account, this field will also include the 6 digit code prompt for using your linked credit card instead.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {Element} cardElement
	 * @return {void}
	 */
	function insertAuthenticationElement( cardElement ) {
		let emailInput;

		let addAboveCardElement = true;
		const emailField = checkForEmailField();
		const authenticationMountTarget = createMountTarget( 'frm-link-authentication-element' );

		if ( false !== emailField ) {
			if ( 'hidden' === emailField.getAttribute( 'type' ) ) {
				emailInput = emailField;
			} else {
				addAboveCardElement = false;
				emailInput = emailField.querySelector( 'input' );
				replaceEmailField( emailField, emailInput, authenticationMountTarget );
			}
		}

		if ( addAboveCardElement ) {
			// If no email field is found, add the email field above the credit card.
			const cardFieldContainer = cardElement.closest( '.frm_form_field' );
			cardFieldContainer.parentNode.insertBefore( authenticationMountTarget, cardFieldContainer );

			triggerCustomEvent(
				document,
				'frmStripeLiteAddAuthElementAboveCardElement',
				{
					cardElement,
					cardFieldContainer,
					authenticationMountTarget
				}
			);
		}

		linkEmailMount = {
			emailField,
			emailInput,
			authenticationMountTarget
		};

		const defaultEmailValue = false !== emailField ? getSettingFieldValue( emailField ) : '';

		// Everything above rearranges the form and must happen once. Creating the Stripe element is
		// separate because switching to another intent has to do it again against the same targets.
		stripeLinkMount = {
			cardElement,
			emailInput,
			authenticationMountTarget
		};

		createAuthenticationElement( defaultEmailValue );
	}

	/**
	 * Create and mount the Link Authentication Element against the current intent.
	 *
	 * @since x.x
	 *
	 * @param {string} defaultEmailValue
	 * @return {void}
	 */
	function createAuthenticationElement( defaultEmailValue ) {
		const { cardElement, emailInput, authenticationMountTarget } = stripeLinkMount;

		linkAuthElement = elements.create(
			'linkAuthentication',
			{
				defaultValues: {
					email: defaultEmailValue
				}
			}
		);
		linkAuthElement.mount( '.frm-link-authentication-element' );
		linkAuthElement.on( 'change', getAuthenticationChangeHandler( cardElement, emailInput ) );
		linkAuthElement.on( 'blur', validateLinkAuthenticationElement );

		/**
		 * Stripe does not support the red required asterisk that we show on our other fields.
		 * So we add one ourselves positioned absolute on top of the iframe.
		 */
		linkAuthElement.on( 'ready', function() {
			authenticationMountTarget.style.position = 'relative';

			if ( authenticationMountTarget.querySelector( '.frm_required' ) ) {
				// Remounting against another intent fires 'ready' again, and the asterisk from the
				// previous mount is still there.
				return;
			}

			const requiredIndicator = document.createElement( 'span' );
			requiredIndicator.textContent = getEmailRequiredIndicator( cardElement );
			requiredIndicator.className = 'frm_required';
			requiredIndicator.style.position = 'absolute';
			requiredIndicator.style.fontSize = 'var(--font-size)';
			requiredIndicator.style.top = '-4px';
			requiredIndicator.style.left = `${ getEmailAsteriskOffset() }px`;
			requiredIndicator.style.padding = 'var(--label-padding)';
			requiredIndicator.style.paddingLeft = '0';
			requiredIndicator.setAttribute( 'aria-hidden', 'true' );
			authenticationMountTarget.append( requiredIndicator );
		} );
	}

	/**
	 * Get the required indicator for the Stripe email, matching the mapped Email field.
	 * An optional field has an empty indicator, so fall back to another field in the form, then '*'.
	 *
	 * @since x.x
	 *
	 * @param {Element} cardElement
	 * @return {string} The indicator text.
	 */
	function getEmailRequiredIndicator( cardElement ) {
		const { emailField } = linkEmailMount;
		const form = cardElement.closest( 'form' );
		const indicators = [];

		if ( emailField && 'hidden' !== emailField.getAttribute( 'type' ) ) {
			indicators.push( emailField.querySelector( '.frm_required' ) );
		}
		if ( form ) {
			indicators.push( ...form.querySelectorAll( '.frm_primary_label .frm_required' ) );
		}

		for ( const indicator of indicators ) {
			const text = indicator ? indicator.textContent.trim() : '';
			if ( text ) {
				return text;
			}
		}

		return '*';
	}

	/**
	 * Show a Formidable error under the Stripe email when it is left empty or invalid.
	 * Stripe only outlines the input inside its iframe, which is not announced to screen readers.
	 *
	 * @since x.x
	 *
	 * @return {void}
	 */
	function validateLinkAuthenticationElement() {
		if ( linkAuthenticationElementIsComplete ) {
			removeLinkAuthenticationError();
			return;
		}

		const { emailInput } = linkEmailMount;
		const messageType = linkAuthenticationElementIsEmpty ? 'reqmsg' : 'invmsg';
		let message = emailInput?.dataset?.[ messageType ] || '';

		if ( ! message ) {
			message = linkAuthenticationElementIsEmpty ? frm_stripe_vars.email_blank_msg : frm_stripe_vars.email_invalid_msg;
		}

		showLinkAuthenticationError( message );
	}

	/**
	 * Get the field container that holds errors for the Stripe email.
	 *
	 * @since x.x
	 *
	 * @return {Element} The field container to add the error to.
	 */
	function getLinkAuthenticationErrorContainer() {
		const { emailField, authenticationMountTarget } = linkEmailMount;
		if ( emailField?.classList?.contains( 'frm_form_field' ) ) {
			return emailField;
		}
		return authenticationMountTarget;
	}

	/**
	 * Add or replace the error under the Stripe email, using the markup Formidable uses for field errors.
	 * The input is inside Stripe's iframe and cannot point to the error with aria-describedby,
	 * so the error always gets role="alert" to be announced.
	 *
	 * @since x.x
	 *
	 * @param {string} message
	 * @return {void}
	 */
	function showLinkAuthenticationError( message ) {
		const container = getLinkAuthenticationErrorContainer();
		const { emailInput } = linkEmailMount;
		const existing = container.querySelector( ':scope > .frm_error' );

		if ( existing && existing.textContent === message ) {
			// Inserting the same alert again would repeat the announcement on every blur.
			return;
		}

		removeLinkAuthenticationError();

		const error = document.createElement( 'div' );
		error.className = 'frm_error';
		error.id = emailInput?.id ? `frm_error_${ emailInput.id }` : 'frm_error_field_stripe_link_email';
		error.setAttribute( 'role', 'alert' );
		error.setAttribute( 'data-frm-error', '' );
		error.textContent = message;

		container.classList.add( 'frm_blank_field' );
		container.append( error );
	}

	/**
	 * Remove the error under the Stripe email.
	 *
	 * @since x.x
	 *
	 * @return {void}
	 */
	function removeLinkAuthenticationError() {
		if ( ! linkEmailMount ) {
			return;
		}

		const container = getLinkAuthenticationErrorContainer();
		const error = container.querySelector( ':scope > .frm_error' );

		container.classList.remove( 'frm_blank_field' );
		if ( error ) {
			error.remove();
		}
	}

	/**
	 * Get the appearance rules to send to Stripe.
	 * Fonts are limited to families the Stripe iframe can render, so the page can measure the same Label text.
	 *
	 * @since 7.0
	 *
	 * @return {Object} Appearance rules.
	 */
	function getAppearanceRules() {
		const rules = Object.assign( {}, frm_stripe_vars.appearanceRules );
		[ '.Input', '.Label' ].forEach( selector => {
			if ( rules[ selector ]?.fontFamily ) {
				rules[ selector ] = Object.assign( {}, rules[ selector ], { fontFamily: removeWebFonts( rules[ selector ].fontFamily ) } );
			}
		} );
		return rules;
	}

	/**
	 * Remove families that the page loads as web fonts from a font stack, unless they are passed to Stripe.
	 * The Stripe iframe only loads the web fonts from getWebFontSources(), so it falls back to the rest of the stack for others.
	 *
	 * @since 6.35
	 *
	 * @param {string} fontFamily
	 * @return {string} The font stack without web fonts.
	 */
	function removeWebFonts( fontFamily ) {
		const webFonts = Array.from( document.fonts, font => normalizeFontFamily( font.family ) );
		const stripeFonts = getWebFontSources().map( source => source.family );
		const families = fontFamily.split( ',' ).filter( family => {
			const name = normalizeFontFamily( family );
			return name && ( stripeFonts.includes( name ) || ! webFonts.includes( name ) );
		} );
		return families.length ? families.map( family => family.trim() ).join( ', ' ) : 'sans-serif';
	}

	/**
	 * @since x.x
	 *
	 * @param {string} family A font family name, quoted or not.
	 * @return {string} The lowercase family name without quotes.
	 */
	function normalizeFontFamily( family ) {
		return family.trim().replace( /^['"]|['"]$/g, '' ).toLowerCase();
	}

	/**
	 * Get the families in the form style's Input and Label font stacks.
	 *
	 * @since x.x
	 *
	 * @return {Array<string>} Normalized family names.
	 */
	function getStyleFontFamilies() {
		const families = [];
		[ '.Input', '.Label' ].forEach( selector => {
			const fontFamily = frm_stripe_vars.appearanceRules[ selector ]?.fontFamily || '';
			fontFamily.split( ',' ).forEach( family => families.push( normalizeFontFamily( family ) ) );
		} );
		return families.filter( Boolean );
	}

	/**
	 * Get the page's web fonts that the form style uses, as Stripe font sources.
	 * The Stripe iframe can't use fonts loaded by the page, so they are passed to stripe.elements() with the fonts option.
	 * Same-site stylesheets are read for their `@font-face` rules. Cross-origin ones can't be read, so only Google Fonts and Bunny Fonts stylesheets are passed, as CSS URLs.
	 *
	 * @since x.x
	 *
	 * @return {Array<{family: string, font: Object}>} Each source and the normalized family name it loads.
	 */
	function getWebFontSources() {
		if ( webFontSources ) {
			return webFontSources;
		}

		const families = getStyleFontFamilies();
		webFontSources = [];
		if ( families.length ) {
			Array.from( document.styleSheets ).forEach( sheet => addSheetFontSources( sheet, families, webFontSources ) );
		}
		return webFontSources;
	}

	/**
	 * Get the fonts option for stripe.elements().
	 *
	 * @since x.x
	 *
	 * @return {Array<Object|Promise<Object>>} Stripe font sources, with a promise for each font file read from this site.
	 */
	function getStripeFonts() {
		// A stylesheet that loads several families is one source, so it is only passed once.
		const fonts = Array.from( new Set( getWebFontSources().map( source => source.font ) ) );
		return fonts.map( maybeInlineFontFile );
	}

	/**
	 * Pass a font file from this site to Stripe as a data URL.
	 * The Stripe iframe loads font files cross-origin, so a file served without a CORS header that allows js.stripe.com would not load.
	 * The page has usually loaded the file already, so it comes from the browser cache.
	 *
	 * @since x.x
	 *
	 * @param {Object} font A Stripe font source.
	 * @return {Object|Promise<Object>} The font source, unchanged when the file is on another site or can't be read within 3 seconds.
	 */
	function maybeInlineFontFile( font ) {
		const match = font.src?.match( /url\("([^"]+)"\)(\s*format\([^)]*\))?/ );
		if ( ! match || new URL( match[ 1 ] ).origin !== window.location.origin ) {
			return font;
		}

		const read = fetch( match[ 1 ] )
			.then( response => response.ok ? response.blob() : Promise.reject( response.status ) )
			.then( blob => new Promise( ( resolve, reject ) => {
				const reader = new FileReader();
				reader.onload = () => resolve( reader.result );
				reader.onerror = reject;
				reader.readAsDataURL( blob );
			} ) )
			.then( dataUrl => Object.assign( {}, font, { src: `url("${ dataUrl }")${ match[ 2 ] || '' }` } ) )
			.catch( () => font );

		// The elements wait for the file, so a stalled request falls back to the URL instead of leaving the submit button disabled.
		let timer;
		const timeout = new Promise( resolve => {
			timer = setTimeout( () => resolve( font ), 3000 );
		} );
		return Promise.race( [ read, timeout ] ).finally( () => clearTimeout( timer ) );
	}

	/**
	 * Add the font sources for the given families from a stylesheet.
	 *
	 * @since x.x
	 *
	 * @param {CSSStyleSheet}                         sheet
	 * @param {Array<string>}                         families Normalized family names to look for.
	 * @param {Array<{family: string, font: Object}>} sources  The list to add to.
	 * @return {void}
	 */
	function addSheetFontSources( sheet, families, sources ) {
		let rules;
		try {
			rules = sheet.cssRules;
		} catch ( e ) {
			// A cross-origin stylesheet can't be read, but Stripe can load a font service's CSS itself.
			const font = { cssSrc: sheet.href };
			getFontServiceFamilies( sheet.href ).filter( family => families.includes( family ) ).forEach( family => {
				sources.push( { family, font } );
			} );
			return;
		}

		addRuleFontSources( rules, sheet.href || document.baseURI, families, sources );
	}

	/**
	 * Add the font sources for the given families from a list of CSS rules, including nested and imported rules.
	 *
	 * @since x.x
	 *
	 * @param {CSSRuleList}                           rules
	 * @param {string}                                baseUrl  The URL relative font file paths are resolved against.
	 * @param {Array<string>}                         families Normalized family names to look for.
	 * @param {Array<{family: string, font: Object}>} sources  The list to add to.
	 * @return {void}
	 */
	function addRuleFontSources( rules, baseUrl, families, sources ) {
		Array.from( rules ).forEach( rule => {
			if ( rule.styleSheet ) {
				addSheetFontSources( rule.styleSheet, families, sources );
				return;
			}

			if ( ! ( rule instanceof CSSFontFaceRule ) ) {
				if ( rule.cssRules ) {
					addRuleFontSources( rule.cssRules, baseUrl, families, sources );
				}
				return;
			}

			const family = normalizeFontFamily( rule.style.getPropertyValue( 'font-family' ) );
			const src = rule.style.getPropertyValue( 'src' );
			if ( ! src || ! families.includes( family ) ) {
				return;
			}

			const font = {
				family: rule.style.getPropertyValue( 'font-family' ).trim().replace( /^['"]|['"]$/g, '' ),
				// Stripe loads the font from its own iframe, so relative paths have to be made absolute.
				src: src.replace( /url\((['"]?)([^'")]+)\1\)/g, ( match, quote, url ) => `url("${ new URL( url, baseUrl ).href }")` )
			};
			const descriptors = {
				weight: 'font-weight',
				style: 'font-style',
				unicodeRange: 'unicode-range',
				display: 'font-display'
			};
			Object.keys( descriptors ).forEach( key => {
				const value = rule.style.getPropertyValue( descriptors[ key ] ).trim();
				if ( value ) {
					font[ key ] = value;
				}
			} );
			sources.push( { family, font } );
		} );
	}

	/**
	 * Get the families a Google Fonts or Bunny Fonts stylesheet URL loads.
	 *
	 * @since x.x
	 *
	 * @param {string|null} href Stylesheet URL.
	 * @return {Array<string>} Normalized family names, empty for any other URL.
	 */
	function getFontServiceFamilies( href ) {
		let url;
		try {
			url = new URL( href );
		} catch ( e ) {
			return [];
		}

		if ( 'https:' !== url.protocol || ! [ 'fonts.googleapis.com', 'fonts.bunny.net' ].includes( url.hostname ) ) {
			return [];
		}

		// The css2 API repeats the family parameter, the older css API separates families with a pipe.
		const families = [];
		url.searchParams.getAll( 'family' ).forEach( param => {
			param.split( '|' ).forEach( family => families.push( normalizeFontFamily( family.split( ':' )[ 0 ] ) ) );
		} );
		return families;
	}

	/**
	 * Create a temporary label element to determine the width of the Email label.
	 * The asterisk is positioned after the label that Stripe renders inside of the iframe.
	 * The label is styled from the same appearance rules that Stripe uses, so it does not inherit page styles.
	 * The probe text is the English word, so the offset can be off when Stripe renders a localized label.
	 *
	 * @since 6.35
	 *
	 * @return {number} The label width in pixels.
	 */
	function getEmailAsteriskOffset() {
		const rules = getAppearanceRules()[ '.Label' ] || {};
		const label = document.createElement( 'span' );
		label.innerHTML = 'Email&nbsp;';

		Object.assign(
			label.style,
			{
				position: 'absolute',
				visibility: 'hidden',
				whiteSpace: 'nowrap',
				fontFamily: rules.fontFamily || 'system-ui, sans-serif',
				fontSize: rules.fontSize,
				fontWeight: rules.fontWeight,
				padding: rules.padding,
				letterSpacing: 'normal',
				textTransform: 'none'
			}
		);

		document.body.append( label );
		const labelWidth = label.getBoundingClientRect().width;
		label.remove();

		return labelWidth;
	}

	/**
	 * Get a handler to listen for Authentication element changes.
	 * This is used to sync an email value to a hidden email input if one is mapped to the Stripe setting.
	 * This is also used to toggle conversational buttons based of whether the event is "complete" or not.
	 * In a non-conversational form we need to check if the authentication element is complete as well.
	 * If we do not, the button could still be disabled after everything is filled out if we fill out the email last.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {Element} cardElement
	 * @param {Element} emailInput
	 * @return {Function} Authentication change handler function.
	 */
	function getAuthenticationChangeHandler( cardElement, emailInput ) {
		function syncEmailInput( emailValue ) {
			if ( 'string' === typeof emailValue && emailValue.length ) {
				emailInput.value = emailValue;
			}
		}

		return function( event ) {
			linkAuthenticationElementIsComplete = event.complete;
			linkAuthenticationElementIsEmpty = event.empty;

			if ( linkAuthenticationElementIsComplete ) {
				// Clear an error from an earlier blur as soon as the email is valid.
				removeLinkAuthenticationError();
			}

			if ( linkAuthenticationElementIsComplete && emailInput !== undefined ) {
				syncEmailInput( event.value.email );
			}

			const form = cardElement.closest( 'form' );

			if (
				'object' === typeof window.frmChatForm &&
				'function' === typeof frmChatForm.maybeHandleAuthenticationChange &&
				frmChatForm.maybeHandleAuthenticationChange( form, event.complete )
			) {
				// Allow conversational forms to override behaviour and exit early.
				return;
			}

			if ( readyToSubmitStripeLink( form ) ) {
				thisForm = form;
				running = 0;
				enableSubmit();
			} else {
				disableSubmit( form );
			}
		};
	}

	/**
	 * Hide email field and put the Stripe link authentication element to be used in its place.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {Element} emailField
	 * @param {Element} emailInput
	 * @param {Element} authenticationMountTarget
	 * @return {void}
	 */
	function replaceEmailField( emailField, emailInput, authenticationMountTarget ) {
		emailInput.before( authenticationMountTarget );
		emailInput.type = 'hidden';
		const emailLabel = emailField.querySelector( '.frm_primary_label' );

		if ( emailLabel ) {
			// Authentication elements include an Email label already, so hide the Formidable label.
			emailLabel.style.display = 'none';
		}
	}

	/**
	 * Returns the layout for the Stripe Link elements.
	 *
	 * @since 6.21
	 *
	 * @return {string} Layout type for Stripe elements.
	 */
	function getLayout() {
		const settings = getActiveStripeSetting();
		return settings?.layout || 'tabs';
	}

	/**
	 * The Payment element for Stripe link includes credit card, country, and postal code.
	 * When a new Stripe link account is being set up, it will also include an additional block underneath that asks for Phone Number and Full Name.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {Element} cardElement
	 * @return {void}
	 */
	function insertPaymentElement( cardElement ) {
		// Add the payment element above the credit card field.
		// With Stripe Link this is used instead of a Credit Card field (it still includes Credit Card fields).
		cardElement.parentNode.insertBefore( createMountTarget( 'frm-payment-element' ), cardElement );

		createPaymentElement();
		listenForBillingDetailsChanges( cardElement.closest( 'form' ) );
	}

	/**
	 * Create and mount the Payment Element against the current intent.
	 *
	 * Separate from insertPaymentElement() so it can run again when the form switches to a
	 * different intent, reusing the mount target the first mount inserted.
	 *
	 * @since x.x
	 *
	 * @return {void}
	 */
	function createPaymentElement() {
		const { cardElement } = stripeLinkMount;
		const billingDetails = getBillingDetailsDefault();

		linkPaymentElement = elements.create(
			'payment',
			{
				layout: {
					type: getLayout()
				},
				defaultValues: {
					billingDetails
				}
			}
		);
		lastBillingDetails = JSON.stringify( billingDetails );
		linkPaymentElement.mount( '.frm-payment-element' );
		linkPaymentElement.on( 'change', handlePaymentElementChange );

		function handlePaymentElementChange( event ) {
			stripeLinkElementIsComplete = event.complete;
			toggleButtonsOnPaymentElementChange( cardElement );
			triggerCustomEvent(
				document,
				'frmStripeLitePaymentElementChange',
				{
					complete: event.complete
				}
			);
		}
	}

	/**
	 * Keep the Payment Element's name and country in step with the mapped form fields.
	 * Stripe only reads defaultValues when the element is created, so send them again on change.
	 *
	 * @since x.x
	 *
	 * @param {Element} form
	 * @return {void}
	 */
	function listenForBillingDetailsChanges( form ) {
		if ( ! form || formsListeningForBillingDetails.has( form ) ) {
			return;
		}

		formsListeningForBillingDetails.add( form );

		const handler = changeEvent => {
			if ( ! isBillingDetailsInput( changeEvent.target ) ) {
				return;
			}
			clearTimeout( billingDetailsTimer );
			billingDetailsTimer = setTimeout( updateBillingDetails, BILLING_DETAILS_DELAY );
		};

		form.addEventListener( 'input', handler );
		form.addEventListener( 'change', handler );
	}

	/**
	 * Check if an input belongs to a field mapped to the Stripe name or address settings.
	 *
	 * @since x.x
	 *
	 * @param {Element} input
	 * @return {boolean} True if the input is in a mapped field.
	 */
	function isBillingDetailsInput( input ) {
		const fieldContainer = 'function' === typeof input?.closest ? input.closest( '.frm_form_field' ) : null;
		if ( ! fieldContainer ) {
			return false;
		}

		// A name or address field is a combo field, so check the outer container too.
		const outerContainer = fieldContainer.parentElement ? fieldContainer.parentElement.closest( '.frm_form_field' ) : null;

		return [ 'first_name', 'last_name', 'address' ].some( settingKey => {
			const settingField = checkForStripeSettingField( settingKey );
			return settingField && ( settingField === fieldContainer || settingField === outerContainer );
		} );
	}

	/**
	 * Send the current name and country to the Payment Element.
	 *
	 * @since x.x
	 *
	 * @return {void}
	 */
	function updateBillingDetails() {
		const billingDetails = getBillingDetailsDefault();
		const serialized = JSON.stringify( billingDetails );

		if ( ! linkPaymentElement || serialized === lastBillingDetails ) {
			return;
		}

		lastBillingDetails = serialized;
		// Stripe merges update() options shallowly, so the whole billingDetails object is sent each time.
		linkPaymentElement.update( { defaultValues: { billingDetails } } );
	}

	/**
	 * Get the billing details to prefill in the Payment Element.
	 *
	 * @since x.x
	 *
	 * @return {Object} Name, phone and, when known, the address country.
	 */
	function getBillingDetailsDefault() {
		const billingDetails = {
			name: getFullNameValueDefault(),
			phone: ''
		};
		const country = getCountryCodeDefault();

		if ( country ) {
			billingDetails.address = { country };
		}

		return billingDetails;
	}

	/**
	 * Get the two letter code of the country picked in the mapped Address field.
	 *
	 * @since x.x
	 *
	 * @return {string} The country code, or an empty string if there is none.
	 */
	function getCountryCodeDefault() {
		const addressField = checkForStripeSettingField( 'address' );
		if ( ! addressField || 'hidden' === addressField.getAttribute( 'type' ) ) {
			return '';
		}

		const countryDropdown = addressField.querySelector( 'select[name$="[country]"]' );
		if ( ! countryDropdown?.selectedOptions.length ) {
			return '';
		}

		return countryDropdown.selectedOptions[ 0 ].getAttribute( 'data-code' ) || '';
	}

	/**
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {Element} cardElement
	 * @return {void}
	 */
	function toggleButtonsOnPaymentElementChange( cardElement ) {
		const form = cardElement.closest( '.frm-show-form' );

		if (
			'object' === typeof window.frmChatForm &&
			'function' === typeof frmChatForm.maybeHandlePaymentChange &&
			frmChatForm.maybeHandlePaymentChange( form, stripeLinkElementIsComplete )
		) {
			// Allow conversational forms to override behaviour and exit early.
			return;
		}

		// Handle final question or non-conversational form.
		if ( readyToSubmitStripeLink( form ) ) {
			thisForm = form;
			running = 0;
			enableSubmit();
		} else {
			disableSubmit( form );
		}
	}

	/**
	 * The submit button toggles enabled/disabled based on if the payment element is "complete" or not.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {Element} form
	 * @return {boolean} True if ready to submit Stripe link.
	 */
	function readyToSubmitStripeLink( form ) {
		if ( ! linkAuthenticationElementIsComplete || ! stripeLinkElementIsComplete ) {
			return false;
		}

		return ! submitButtonIsConditionallyDisabled( form );
	}

	/**
	 * Check if a Pro conditional logic rule is disabling the submit button.
	 *
	 * @since x.x
	 *
	 * @param {Element} form
	 * @return {boolean} True if Pro is active and its rule disables the submit button.
	 */
	function submitButtonIsConditionallyDisabled( form ) {
		if ( 'object' !== typeof window.frmProForm || 'function' !== typeof window.frmProForm.submitButtonIsConditionallyDisabled ) {
			return false;
		}

		return window.frmProForm.submitButtonIsConditionallyDisabled( form );
	}

	/**
	 * Check Stripe settings for first name and last name fields for the default "Full Name" value for Stripe Link's payment element.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @return {string} Full name value for Stripe.
	 */
	function getFullNameValueDefault() {
		const nameValues = [];
		const firstNameField = checkForStripeSettingField( 'first_name' );
		if ( false !== firstNameField ) {
			nameValues.push( getNameSettingFieldValue( firstNameField, 'first' ) );
		}
		const lastNameField = checkForStripeSettingField( 'last_name' );
		if ( false !== lastNameField ) {
			nameValues.push( getNameSettingFieldValue( lastNameField, 'last' ) );
		}
		return nameValues.filter( Boolean ).join( ' ' );
	}

	/**
	 * Get a mapped name value. A Name field holds both parts, so read the matching sub field.
	 *
	 * @since x.x
	 *
	 * @param {Element} field        Field container or hidden input.
	 * @param {string}  subFieldName 'first' or 'last'.
	 * @return {string} The name, or the field value when it is not a Name field.
	 */
	function getNameSettingFieldValue( field, subFieldName ) {
		const subFieldInput = 'hidden' !== field.getAttribute( 'type' ) ? field.querySelector( `.frm_combo_inputs_container .frm_form_subfield-${ subFieldName } input` ) : null;
		return subFieldInput ? subFieldInput.value : getSettingFieldValue( field );
	}

	/**
	 * Get value for a form field. It may be a field container or a hidden input if it's a field from another page.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {Element} field
	 * @return {string} Field value.
	 */
	function getSettingFieldValue( field ) {
		return 'hidden' === field.getAttribute( 'type' )
			? field.value
			: field.querySelector( 'input' ).value;
	}

	/**
	 * Check Stripe settings and DOM for a mapped email field.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @return {Element|false} Email field element or false.
	 */
	function checkForEmailField() {
		return checkForStripeSettingField( 'email' );
	}

	/**
	 * @param {string} settingKey supports 'first_name', 'last_name', 'address', and 'email'.
	 * @return {Element|false} Setting field element or false.
	 */
	function checkForStripeSettingField( settingKey ) {
		let settingField = false;

		each( getStripeSettings(), checkStripeSettingForField );

		function checkStripeSettingForField( currentSetting ) {
			if ( 'string' !== typeof currentSetting[ settingKey ] || ! currentSetting[ settingKey ].length ) {
				return;
			}

			const currentSettingValue = currentSetting[ settingKey ];
			const settingIsWrappedAsShortcode = '[' === currentSettingValue[ 0 ] && ']' === currentSettingValue[ currentSettingValue.length - 1 ];

			let currentFieldId;
			let fieldMatchByKey;

			if ( settingIsWrappedAsShortcode ) {
				// Email is wrapped as a shortcode.
				currentFieldId = currentSettingValue.substr( 1, currentSettingValue.length - 2 );

				if ( isNaN( currentFieldId ) ) {
					// If it is not a number, try as a field key.
					fieldMatchByKey = document.getElementById( `field_${ currentFieldId }` );
				}
			} else {
				// First name and last name are not wrapped as shortcodes.
				currentFieldId = currentSettingValue;
			}

			const fieldContainer = fieldMatchByKey
				? fieldMatchByKey.closest( '.frm_form_field' )
				: document.getElementById( `frm_field_${ currentFieldId }_container` );

			if ( ! fieldContainer ) {
				let hiddenInput = document.querySelector( `input[name="item_meta[${ currentFieldId }]"]` );

				if ( ! hiddenInput ) {
					if ( 'first_name' === settingKey ) {
						hiddenInput = document.querySelector( `input[name="item_meta[${ currentFieldId }][first]"]` );
					} else if ( 'last_name' === settingKey ) {
						hiddenInput = document.querySelector( `input[name="item_meta[${ currentFieldId }][last]"]` );
					}
				}

				if ( hiddenInput ) {
					settingField = hiddenInput;
					return false;
				}

				return;
			}

			settingField = fieldContainer;
			return false;
		}

		return settingField;
	}

	/**
	 * Handle frmPageChanged events.
	 *
	 * @since 6.35
	 *
	 * @return {void}
	 */
	function onPageChange() {
		loadElements();
		runConditionalLogicOnPaymentFailure();
	}

	/**
	 * The frmPageChanged event is triggered when a payment fails when submitting with AJAX.
	 * When the payment fails, we run conditional logic.
	 * Otherwise fields may be visible when they should be hidden.
	 *
	 * @since 6.35
	 *
	 * @return {void}
	 */
	function runConditionalLogicOnPaymentFailure() {
		if ( ! document.querySelector( '.frm_error_style' ) ) {
			return;
		}

		if ( 'undefined' === typeof __frmHideOrShowFields || 'object' !== typeof window.frmProForm ) {
			return;
		}

		window.frmProForm.hideOrShowFields( __frmHideOrShowFields, 'pageLoad' );
	}

	/**
	 * Create and return a new element to use for mounting a Stripe element to.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {string} className
	 * @return {Element} New mount target element.
	 */
	function createMountTarget( className ) {
		const newElement = document.createElement( 'div' );
		newElement.className = `${ className } frm_form_field form-field`;
		return newElement;
	}

	/**
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param {Array|NodeList} items
	 * @param {Function}       callback
	 * @return {void}
	 */
	function each( items, callback ) {
		const { length } = items;
		for ( let index = 0; index < length; index++ ) {
			if ( false === callback( items[ index ], index ) ) {
				break;
			}
		}
	}

	/**
	 * Check for Price fields on load and possibly update the intent's price.
	 * This is required when a Stripe action uses a shortcode amount when
	 * the amount never changes after load.
	 *
	 * @return {void}
	 */
	function checkPriceFieldsOnLoad() {
		each(
			getPriceFields(),
			function( fieldId ) {
				const fieldContainer = document.getElementById( `frm_field_${ fieldId }_container` );
				if ( ! fieldContainer ) {
					return;
				}

				const input = fieldContainer.querySelector( 'input[name^=item_meta]' );
				if ( input && '' !== input.value ) {
					priceChanged( null, input, fieldId );
				}
			}
		);
	}

	/**
	 * Explain why live Stripe payments cannot load on an HTTP page.
	 *
	 * @since 7.0
	 *
	 * @return {void}
	 */
	function showHttpsError() {
		document.querySelectorAll( '.frm-show-form' ).forEach( form => {
			const formId = form.querySelector( 'input[name="form_id"]' );
			if ( ! formId || formId.value !== String( frm_stripe_vars.form_id ) ) {
				return;
			}

			form.querySelectorAll( '.frm-card-errors' ).forEach( error => {
				error.textContent = frm_stripe_vars.https_error;
			} );
		} );
	}

	/**
	 * Reuse the intent returned by confirmation, or retrieve its status directly from Stripe.
	 * A failed lookup is not evidence that a payment failed.
	 *
	 * @since 7.0
	 *
	 * @param {string} secret The intent's client secret.
	 * @param {Object} error  The confirmation error, which may include the failed intent.
	 * @return {Promise<string|false>} The client secret when the intent has failed.
	 */
	async function getFailedIntentSecret( secret, error ) {
		const isSetupIntent = secret.startsWith( SETUP_INTENT_PREFIX );
		const errorIntent = isSetupIntent ? error.setup_intent : error.payment_intent;
		let intent = errorIntent;

		if ( ! intent || intent.client_secret !== secret ) {
			const retrieve = isSetupIntent ? 'retrieveSetupIntent' : 'retrievePaymentIntent';
			let result;

			try {
				result = await frmstripe[ retrieve ]( secret );
			} catch {
				// Leave records alone when Stripe cannot tell us whether this intent failed.
				return false;
			}

			intent = isSetupIntent ? result.setupIntent : result.paymentIntent;
		}

		if ( ! intent || intent.client_secret !== secret ) {
			return false;
		}

		if ( 'canceled' === intent.status ) {
			return secret;
		}

		return 'requires_payment_method' === intent.status &&
			( intent.last_payment_error || intent.last_setup_error ) ? secret : false;
	}

	/**
	 * Only ask PHP to clean up intents Stripe.js reports as failed.
	 * PHP still verifies the current Stripe state before changing any records.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLFormElement} form  The form whose payment attempt failed.
	 * @param {Object}          error The confirmation or form submission error.
	 * @return {Promise<void>} Resolves once the cleanup request has finished, or right away when there is nothing to clean up.
	 */
	async function checkFailedPayment( form, error ) {
		if ( 'form_submit_error' === error.type ) {
			return;
		}

		const formId = form.querySelector( '[name="form_id"]' ).value;
		const inputName = `frmintent${ formId }[]`;
		const inputs = form.querySelectorAll( `input[name="${ inputName }"]` );
		const secrets = [ ...new Set( Array.from( inputs, input => input.value ) ) ];
		const failedInputs = [];

		for ( const secret of secrets ) {
			const failedSecret = await getFailedIntentSecret( secret, error );

			if ( failedSecret ) {
				failedInputs.push( { name: inputName, value: failedSecret } );
			}
		}

		if ( ! failedInputs.length ) {
			return;
		}

		const data = {
			action: 'frm_failed_payment',
			form: JSON.stringify( [ { name: 'form_id', value: formId }, ...failedInputs ] ),
			nonce: frm_stripe_vars.nonce
		};
		const xmlHttp = postAjax( data, () => {} );
		await new Promise( resolve => xmlHttp.addEventListener( 'loadend', resolve ) );
	}

	/**
	 * Reload on back/forward so the form gets a fresh payment intent and an empty card field.
	 * Registered after submitting, not on load, since a restored page only needs this once an intent is used.
	 *
	 * @return {void}
	 */
	function reloadOnBackForward() {
		window.onpageshow = function( event ) {
			// Force the form to reload on back button after submitting.
			if ( event.persisted || ( window.performance && window.performance.getEntriesByType( 'navigation' )[ 0 ].type === 'back_forward' ) ) {
				window.location.reload();
			}
		};
	}

	jQuery( document ).ready(
		function() {
			const stripeParams = {
				locale: frm_stripe_vars.locale,
				stripeAccount: frm_stripe_vars.account_id
			};

			stripeRequiresHttps = window.location.protocol === 'http:' && frm_stripe_vars.publishable_key.startsWith( 'pk_live_' );
			if ( ! stripeRequiresHttps ) {
				frmstripe = Stripe( frm_stripe_vars.publishable_key, stripeParams );
			}
			loadElements();
			jQuery( document ).on( 'frmPageChanged', onPageChange );
			jQuery( document ).off( 'submit.formidable', '.frm-show-form' );
			jQuery( document ).on( 'submit.frmstrp', '.frm-show-form', validateForm );
			jQuery( document ).on( 'frmFieldChanged', priceChanged );
			checkPriceFieldsOnLoad();
		}
	);

	window.frmStripeLiteForm = {
		readyToSubmitStripeLink,
		paymentFieldIsConditionallyHidden,
		processForm( _, e, form ) {
			event = e;
			thisForm = form;
			processForm();
		}
	};
}() );
