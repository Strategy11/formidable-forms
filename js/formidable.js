/* exported frmRecaptcha, frmAfterRecaptcha */

function frmFrontFormJS() {
	'use strict';

	let jsErrors = [];

	// Controls a field can hand focus to when an error summary link is clicked.
	const FOCUSABLE_FIELD_SELECTOR = 'input:not([type="hidden"]), select, textarea, button, [contenteditable="true"], [tabindex]:not([tabindex="-1"])';

	/**
	 * Triggers custom JS event.
	 *
	 * @since 5.5.3
	 *
	 * @param {HTMLElement} el        The HTML element.
	 * @param {string}      eventName Event name.
	 * @param {*}           data      The passed data.
	 */
	function triggerCustomEvent( el, eventName, data ) {
		if ( typeof window.CustomEvent !== 'function' ) {
			return;
		}

		const event = new CustomEvent( eventName );
		event.frmData = data;

		el.dispatchEvent( event );
	}

	/**********************************************
	 * jQuery replacements
	 *
	 * These helpers do what formidable.js used jQuery for. The event helpers
	 * follow jQuery's rules (delegation, namespaces, extra handler arguments,
	 * `return false`), so handlers written for jQuery keep working.
	 *
	 * When jQuery is on the page, js/frm-jquery-compat.js passes an adapter to
	 * setEventAdapter(). Events then go through jQuery, so handlers that Pro and
	 * add-ons bind with jQuery get the same arguments as before, and Lite's
	 * handlers still run for events triggered with jQuery.
	 *********************************************/

	/**
	 * Listeners added by onEvent() without an adapter, so offEvent() can remove them.
	 *
	 * @type {Array<Object>}
	 */
	let eventListeners = [];

	/**
	 * Extra handler arguments for events dispatched by triggerEvent().
	 *
	 * @type {WeakMap<Event, Array>}
	 */
	const eventArgs = new WeakMap();

	/**
	 * Routes onEvent(), offEvent() and triggerEvent() through another event system, like jQuery.
	 *
	 * @type {Object|null}
	 */
	let eventAdapter = null;

	// Events jQuery triggers by calling the element's own method, so the browser runs its default action.
	const METHOD_EVENTS = [ 'click', 'focus', 'blur' ];

	// Delegated focus and blur listen to the events that bubble, as jQuery does.
	const DELEGATED_EVENT_TYPES = {
		focus: 'focusin',
		blur: 'focusout'
	};

	/**
	 * Get the elements in an element, a jQuery object, an array, a NodeList or a selector.
	 *
	 * Pro and add-ons pass jQuery objects to the frmFrontForm API, so the API accepts any of these.
	 *
	 * @since x.x
	 *
	 * @param {*} value The element, collection or selector.
	 * @return {Array<HTMLElement|Document|Window>} The elements. Empty when there are none.
	 */
	function getElements( value ) {
		if ( ! value ) {
			return [];
		}

		if ( 'string' === typeof value ) {
			try {
				return Array.from( document.querySelectorAll( value ) );
			} catch ( e ) {
				return [];
			}
		}

		if ( value.nodeType || value === window ) {
			return [ value ];
		}

		if ( 'number' === typeof value.length ) {
			return Array.from( value ).filter( Boolean );
		}

		return [];
	}

	/**
	 * Get the first element in an element, a jQuery object, an array, a NodeList or a selector.
	 *
	 * @since x.x
	 *
	 * @param {*} value The element, collection or selector.
	 * @return {HTMLElement|undefined} The first element.
	 */
	function getElement( value ) {
		return getElements( value )[ 0 ];
	}

	/**
	 * Split an event string like 'submit.formidable change' into types and namespaces.
	 *
	 * @param {string} events Space separated event names, each with optional dot separated namespaces.
	 * @return {Array<Object>} Objects with a type and a namespaces array.
	 */
	function parseEventNames( events ) {
		return events.trim().split( /\s+/ ).filter( Boolean ).map( name => {
			const [ type, ...namespaces ] = name.split( '.' );
			return {
				type,
				namespaces: namespaces.filter( Boolean )
			};
		} );
	}

	/**
	 * Run a handler with jQuery's conventions: `this` is the element, extra arguments follow
	 * the event, and returning false prevents the default action and stops propagation.
	 *
	 * @param {Function}    handler The handler.
	 * @param {HTMLElement} element The element `this` should be.
	 * @param {Event}       event   The event.
	 * @return {void}
	 */
	function callEventHandler( handler, element, event ) {
		const result = handler.call( element, event, ...eventArgs.get( event ) || [] );
		if ( false === result ) {
			event.preventDefault();
			event.stopPropagation();
		}
	}

	/**
	 * Get the elements between the event target and the delegate element that match a selector,
	 * from the innermost out, as jQuery's delegated handlers do.
	 *
	 * @param {Event}       event    The event.
	 * @param {HTMLElement} root     The element the listener is on.
	 * @param {string}      selector The delegate selector.
	 * @return {Array<HTMLElement>} The matching elements.
	 */
	function getDelegateTargets( event, root, selector ) {
		const matches = [];

		// jQuery skips delegated clicks from buttons other than the main one, and clicks on disabled elements.
		if ( 'click' === event.type && event.button >= 1 ) {
			return matches;
		}

		for ( let current = event.target; current && current !== root; current = current.parentNode ) {
			if ( 1 !== current.nodeType || ( 'click' === event.type && true === current.disabled ) ) {
				continue;
			}

			if ( current.matches( selector ) ) {
				matches.push( current );
			}
		}

		return matches;
	}

	/**
	 * Add an event handler, like jQuery( element ).on( events, selector, handler ).
	 *
	 * Supports space separated events, namespaces ('submit.formidable'), delegation with a selector,
	 * extra arguments passed to triggerEvent(), and returning false from the handler.
	 *
	 * @since x.x
	 *
	 * @param {*}               target   The element(s) to listen on. Anything getElements() accepts.
	 * @param {string}          events   Space separated event names, each with optional namespaces.
	 * @param {string|Function} selector The delegate selector. Or the handler when there is no selector.
	 * @param {Function}        handler  The handler. `this` is the matched element.
	 * @return {void}
	 */
	function onEvent( target, events, selector, handler ) {
		if ( 'function' === typeof selector ) {
			handler = selector;
			selector = '';
		}

		const elements = getElements( target );

		if ( eventAdapter ) {
			eventAdapter.on( elements, events, selector, handler );
			return;
		}

		elements.forEach( element => {
			parseEventNames( events ).forEach( ( { type, namespaces } ) => {
				addNativeListener( { element, type, namespaces, selector, handler } );
			} );
		} );
	}

	/**
	 * Add a native listener for onEvent() and remember it for offEvent().
	 *
	 * @param {Object} entry The element, type, namespaces, selector and handler.
	 * @return {void}
	 */
	function addNativeListener( entry ) {
		const { element, selector, handler } = entry;
		const listenType = selector && DELEGATED_EVENT_TYPES[ entry.type ] ? DELEGATED_EVENT_TYPES[ entry.type ] : entry.type;

		entry.listenType = listenType;
		entry.listener = function( event ) {
			if ( ! selector ) {
				callEventHandler( handler, element, event );
				return;
			}

			for ( const match of getDelegateTargets( event, element, selector ) ) {
				callEventHandler( handler, match, event );
				if ( event.cancelBubble ) {
					break;
				}
			}
		};

		element.addEventListener( listenType, entry.listener );
		eventListeners.push( entry );
	}

	/**
	 * Remove event handlers, like jQuery( element ).off( events, selector, handler ).
	 *
	 * @since x.x
	 *
	 * @param {*}               target   The element(s) the handlers are on.
	 * @param {string}          events   Space separated event names and/or namespaces, like 'submit.formidable' or '.formidable'.
	 * @param {string|Function} selector The delegate selector the handlers were added with. Omit to match any.
	 * @param {Function}        handler  The handler to remove. Omit to remove every matching handler.
	 * @return {void}
	 */
	function offEvent( target, events, selector, handler ) {
		if ( 'function' === typeof selector ) {
			handler = selector;
			selector = undefined;
		}

		const elements = getElements( target );

		if ( eventAdapter ) {
			eventAdapter.off( elements, events, selector, handler );
			return;
		}

		const names = parseEventNames( events );
		eventListeners = eventListeners.filter( entry => {
			const matches = elements.includes( entry.element ) &&
				( undefined === selector || entry.selector === selector ) &&
				( ! handler || entry.handler === handler ) &&
				names.some( ( { type, namespaces } ) => ( ! type || type === entry.type ) && namespaces.every( namespace => entry.namespaces.includes( namespace ) ) );

			if ( matches ) {
				entry.element.removeEventListener( entry.listenType, entry.listener );
			}

			return ! matches;
		} );
	}

	/**
	 * Trigger an event, like jQuery( element ).trigger( type, args ).
	 *
	 * Handlers added with onEvent() get each item in args as an extra argument, as jQuery handlers do.
	 * Native listeners get args as event.detail. Properties in props are set on the event, like
	 * jQuery( element ).trigger( { type, selfTriggered: true } ).
	 *
	 * Click, focus and blur call the element's own method, as jQuery does, so the browser runs the default action.
	 *
	 * @since x.x
	 *
	 * @param {*}      target The element(s) to trigger the event on. Anything getElements() accepts.
	 * @param {string} type   The event type.
	 * @param {Array}  args   Extra arguments for the handlers.
	 * @param {Object} props  Properties to set on the event.
	 * @return {void}
	 */
	function triggerEvent( target, type, args = [], props = {} ) {
		getElements( target ).forEach( element => {
			if ( eventAdapter ) {
				eventAdapter.trigger( element, type, args, props );
				return;
			}

			if ( METHOD_EVENTS.includes( type ) && 'function' === typeof element[ type ] ) {
				element[ type ]();
				return;
			}

			dispatchNativeEvent( element, type, args, props );
		} );
	}

	/**
	 * Dispatch a bubbling, cancelable event with extra handler arguments and properties.
	 *
	 * The jQuery adapter uses this too, so native listeners get events triggered through jQuery.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement|Document|Window} element The element to dispatch the event on.
	 * @param {string}                      type    The event type.
	 * @param {Array}                       args    Extra arguments for the handlers. Also set as event.detail.
	 * @param {Object}                      props   Properties to set on the event.
	 * @return {Event} The dispatched event.
	 */
	function dispatchNativeEvent( element, type, args = [], props = {} ) {
		const event = new CustomEvent( type, {
			bubbles: true,
			cancelable: true,
			detail: args
		} );

		Object.keys( props ).forEach( key => {
			if ( ! ( key in event ) ) {
				event[ key ] = props[ key ];
			}
		} );

		eventArgs.set( event, args );
		element.dispatchEvent( event );

		return event;
	}

	/**
	 * Route the event helpers through another event system, like jQuery.
	 *
	 * Handlers already added natively move to the adapter, so the order they were added in does not matter.
	 *
	 * @since x.x
	 *
	 * @param {Object|null} adapter An object with on( elements, events, selector, handler ),
	 *                              off( elements, events, selector, handler ) and
	 *                              trigger( element, type, args, props ) methods. Null to go back to native events.
	 * @return {void}
	 */
	function setEventAdapter( adapter ) {
		const existing = eventListeners;

		eventListeners = [];
		existing.forEach( entry => entry.element.removeEventListener( entry.listenType, entry.listener ) );

		eventAdapter = adapter;

		existing.forEach( entry => {
			const events = [ entry.type, ...entry.namespaces ].join( '.' );
			onEvent( entry.element, events, entry.selector, entry.handler );
		} );
	}

	/**
	 * Run a function once the DOM is ready, like jQuery( document ).ready().
	 *
	 * The function runs asynchronously when the DOM is already ready, as with jQuery 3.
	 *
	 * @since x.x
	 *
	 * @param {Function} callback The function to run.
	 * @return {void}
	 */
	function onReady( callback ) {
		if ( 'loading' === document.readyState ) {
			document.addEventListener( 'DOMContentLoaded', () => callback(), { once: true } );
			return;
		}

		setTimeout( callback );
	}

	/**
	 * Fade an element in, like jQuery( element ).fadeIn( 'slow' ).
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} element  The element to show.
	 * @param {number}      duration The animation length in milliseconds. jQuery's 'slow' is 600.
	 * @return {void}
	 */
	function fadeIn( element, duration = 600 ) {
		if ( 'none' === getComputedStyle( element ).display ) {
			element.style.display = '';

			if ( 'none' === getComputedStyle( element ).display ) {
				// Hidden by a stylesheet, so set a display that shows it.
				element.style.display = 'block';
			}
		}

		if ( 'function' === typeof element.animate ) {
			element.animate( [ { opacity: 0 }, { opacity: 1 } ], { duration, easing: 'ease-in-out' } );
		}
	}

	// Script types the browser runs, as jQuery's rscriptType.
	const RUNNABLE_SCRIPT_TYPE = /^$|^module$|\/(?:java|ecma)script/i;

	// The comment or CDATA wrapper some inline scripts have, which jQuery strips before running them.
	const SCRIPT_WRAPPER = /^\s*<!(?:\[CDATA\[|--)|(?:\]\]|--)>\s*$/g;

	/**
	 * Replace an element with HTML and run the scripts in it, like
	 * jQuery( element ).replaceWith( jQuery.parseHTML( html, document, true ) ).
	 *
	 * Scripts run in order. An inline script after an external one waits for it to load, as with
	 * jQuery, which loaded external scripts synchronously.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} element The element to replace.
	 * @param {string}      html    The new markup.
	 * @return {Promise<Array<Node>>} The inserted top level nodes, once every script has run.
	 */
	async function replaceWithHtml( element, html ) {
		const template = document.createElement( 'template' );
		template.innerHTML = html;

		const nodes = Array.from( template.content.childNodes );
		const scripts = Array.from( template.content.querySelectorAll( 'script' ) );

		element.replaceWith( template.content );

		for ( const script of scripts ) {
			if ( script.isConnected && RUNNABLE_SCRIPT_TYPE.test( script.type || '' ) ) {
				// Scripts run in order, like the page would run them.
				await runScript( script );
			}
		}

		return nodes;
	}

	/**
	 * Run a script that was inserted as markup, which the browser does not run on its own.
	 *
	 * @param {HTMLScriptElement} script The inert script element.
	 * @return {Promise<void>} Resolves when the script has run, or failed to load.
	 */
	function runScript( script ) {
		return new Promise( resolve => {
			const runnable = document.createElement( 'script' );

			for ( const { name, value } of script.attributes ) {
				runnable.setAttribute( name, value );
			}

			if ( script.src ) {
				// Go on in a new task, since some environments skip a script added while another one's load event runs.
				const next = () => setTimeout( resolve );
				runnable.async = false;
				runnable.addEventListener( 'load', next );
				runnable.addEventListener( 'error', next );
			} else {
				runnable.textContent = script.textContent.replace( SCRIPT_WRAPPER, '' );
			}

			script.replaceWith( runnable );

			if ( ! script.src ) {
				resolve();
			}
		} );
	}

	/**
	 * Get the ID of the field that changed.
	 *
	 * @param {HTMLElement|jQuery} field
	 * @param {boolean}            fullID
	 * @return {string|number} Field ID.
	 */
	function getFieldId( field, fullID ) {
		let nameParts;
		let fieldId;
		let isRepeating = false;
		let fieldName = '';

		field = getElement( field );

		fieldName = field.name;

		if ( fieldName === undefined ) {
			fieldName = '';
		}

		if ( fieldName === '' ) {
			fieldName = field.getAttribute( 'data-name' );

			if ( fieldName === undefined ) {
				fieldName = '';
			}

			if ( fieldName !== '' && fieldName ) {
				return fieldName;
			}
			return 0;
		}

		nameParts = fieldName.replace( 'item_meta[', '' ).replace( '[]', '' ).split( ']' );
		//TODO: Fix this for checkboxes and address fields
		if ( nameParts.length < 1 ) {
			return 0;
		}
		nameParts = nameParts.filter( function( n ) {
			return n !== '';
		} );

		fieldId = nameParts[ 0 ];

		if ( nameParts.length === 1 ) {
			return fieldId;
		}

		if ( nameParts[ 1 ] === '[form' || nameParts[ 1 ] === '[row_ids' ) {
			return 0;
		}

		// Check if 'this' is in a repeating section
		if ( document.querySelector( `input[name="item_meta[${ fieldId }][form]"]` ) ) {
			// this is a repeatable section with name: item_meta[repeating-section-id][row-id][field-id]
			fieldId = nameParts[ 2 ].replace( '[', '' );
			isRepeating = true;
		}

		// Check if 'this' is an other text field and get field ID for it
		if ( 'other' === fieldId ) {
			if ( isRepeating ) {
				// name for other fields: item_meta[370][0][other][414]
				fieldId = nameParts[ 3 ].replace( '[', '' );
			} else {
				// Other field name: item_meta[other][370]
				fieldId = nameParts[ 1 ].replace( '[', '' );
			}
		}

		if ( fullID === true ) {
			// For use in the container div id
			if ( fieldId === nameParts[ 0 ] ) {
				fieldId = `${ fieldId }-${ nameParts[ 1 ].replace( '[', '' ) }`;
			} else {
				fieldId = `${ fieldId }-${ nameParts[ 0 ] }-${ nameParts[ 1 ].replace( '[', '' ) }`;

				// Inside a repeating section, every sub field of the same combo field would
				// otherwise collapse to this same key, since the sub field name is not part of
				// it above. Add it so each sub field still gets its own distinct key/container.
				const subFieldContainer = field.closest( '[data-sub-field-name]' );
				if ( subFieldContainer ) {
					fieldId += `-${ subFieldContainer.getAttribute( 'data-sub-field-name' ) }`;
				}
			}
		}

		return fieldId;
	}

	/**
	 * Disable the submit button for a given form.
	 *
	 * @since 2.03.02
	 *
	 * @param {HTMLElement|Object} object The form. This might be a jQuery object.
	 */
	function disableSubmitButton( object ) {
		const form = getElement( object );
		if ( ! form ) {
			return;
		}
		form.querySelectorAll( 'input[type="submit"], input[type="button"], button[type="submit"], button.frm_save_draft' ).forEach(
			button => button.disabled = true
		);
	}

	/**
	 * Enable the submit button for a given form.
	 *
	 * @since 2.03.02
	 *
	 * @param {HTMLElement} form
	 *
	 * @return {void}
	 */
	function enableSubmitButton( form ) {
		form.querySelectorAll( 'input[type="submit"], input[type="button"], button[type="submit"]' ).forEach(
			button => button.disabled = false
		);
	}

	/**
	 * Disable the save draft link for a given form.
	 *
	 * @since 4.04.03
	 *
	 * @param {HTMLElement|Object} object The form. This might be a jQuery object.
	 */
	function disableSaveDraft( object ) {
		const form = getElement( object );
		if ( ! form ) {
			return;
		}
		form.querySelectorAll( 'a.frm_save_draft' ).forEach(
			link => link.style.pointerEvents = 'none'
		);
	}

	/**
	 * Enable the save draft link for a given form object.
	 *
	 * @since 4.04.03
	 *
	 * @param {HTMLElement|Object} object The form. This might be a jQuery object.
	 */
	function enableSaveDraft( object ) {
		const form = getElement( object );
		if ( ! form ) {
			return;
		}
		form.querySelectorAll( '.frm_save_draft' ).forEach( saveDraftButton => {
			saveDraftButton.disabled = false;
			saveDraftButton.style.pointerEvents = '';
		} );
	}

	/**
	 * Validate form with JS.
	 *
	 * @param {HTMLElement|jQuery} object
	 * @return {Array} Errors.
	 */
	function validateForm( object ) {
		let errors = [];

		const vanillaJsObject = getElement( object );

		// Required field validation.
		vanillaJsObject?.querySelectorAll( '.frm_required_field' ).forEach(
			requiredField => {
				const isVisible = requiredField.offsetParent !== null;
				if ( ! isVisible ) {
					return;
				}

				requiredField.querySelectorAll( 'input, select, textarea' ).forEach(
					requiredInput => {
						if ( hasClass( requiredInput, 'frm_optional' ) || hasClass( requiredInput, 'ed_button' ) ) {
							// skip rich text field buttons.
							return;
						}

						errors = checkRequiredField( requiredInput, errors );
					}
				);
			}
		);

		vanillaJsObject?.querySelectorAll( '.frm_required_field .frm_combo_inputs_container' ).forEach(
			comboContainer => maybeCombineComboFieldErrors( comboContainer, errors )
		);

		vanillaJsObject?.querySelectorAll( 'input,select,textarea' ).forEach(
			field => {
				if ( '' === field.value ) {
					if ( 'number' === field.type ) {
						// A number field will return an empty string when it is invalid.
						checkValidity( field, errors );
					}

					const isConfirmationField = field.name && 0 === field.name.indexOf( 'item_meta[conf_' );
					if ( ! isConfirmationField ) {
						// Allow a blank confirmation field to still call validateFieldValue.
						// If we continue for a confirmation field there are issues with forms submitting with a blank confirmation field.
						return;
					}
				}

				validateFieldValue( field, errors, true );
				checkValidity( field, errors );
			}
		);

		// Invisible captchas are processed after validation.
		// We only want to validate a visible captcha on submit.
		if ( ! hasInvisibleRecaptcha( object ) ) {
			errors = validateRecaptcha( object, errors );
		}

		return errors;
	}

	/**
	 * Check the ValidityState interface for the field.
	 * If it is invalid, show an error for it.
	 *
	 * @param {HTMLElement} field
	 * @param {Array}       errors
	 * @return {void}
	 */
	function checkValidity( field, errors ) {
		if ( 'object' !== typeof field.validity || false !== field.validity.valid ) {
			return;
		}

		const fieldID = getFieldId( field, true );
		if ( errors[ fieldID ] === undefined ) {
			errors[ fieldID ] = getFieldValidationMessage( field, 'data-invmsg' );
		}

		if ( 'function' === typeof field.reportValidity ) {
			// This triggers an error pop up.
			field.reportValidity();
		}
	}

	/**
	 * @since 5.0.10
	 *
	 * @param {Object} element
	 * @param {string} targetClass
	 * @return {boolean} True if the element has the target class.
	 */
	function hasClass( element, targetClass ) {
		return element.classList && element.classList.contains( targetClass );
	}

	let submitPressed = false;
	const fieldsToValidateOnRelease = new Set();

	/**
	 * @param {HTMLElement} field
	 */
	function maybeValidateChange( field ) {
		if ( field.type === 'url' ) {
			maybeAddHttpsToUrl( field );
		}
		const form = field.closest( 'form' );
		if ( ! form ) {
			return;
		}

		if ( submitPressed ) {
			// Removing an error line moves Submit up, and a press that ends off the button is not a click.
			fieldsToValidateOnRelease.add( field );
			return;
		}

		validateChangedField( field, form );
	}

	/**
	 * Removing stale errors is universal. Adding errors only happens when JS validation is enabled.
	 *
	 * @param {HTMLElement} field
	 * @param {HTMLElement} form
	 */
	function validateChangedField( field, form ) {
		validateField( field, hasClass( form, 'frm_js_validate' ) );
	}

	/**
	 * @param {MouseEvent} event
	 */
	function onSubmitMouseDown( event ) {
		if ( 0 !== event.button || ! event.target.closest || ! event.target.closest( '.frm-show-form [type="submit"], .frm-show-form .frm_button_submit' ) ) {
			return;
		}

		submitPressed = true;
		document.addEventListener( 'mouseup', onSubmitMouseUp, { once: true, capture: true } );
	}

	function onSubmitMouseUp() {
		// Wait for the click event to be dispatched before the layout can change.
		setTimeout( () => {
			submitPressed = false;
			fieldsToValidateOnRelease.forEach( field => {
				const form = field.closest( 'form' );
				if ( form ) {
					validateChangedField( field, form );
				}
			} );
			fieldsToValidateOnRelease.clear();
		}, 0 );
	}

	/**
	 * @param {HTMLElement} field
	 */
	function maybeAddHttpsToUrl( field ) {
		const url = field.value;
		const matches = url.match( /^(https?|ftps?|mailto|news|feed|telnet):/ );
		if ( field.value !== '' && matches === null ) {
			field.value = `https://${ url }`;
		}
	}

	/**
	 * Validate a field with JS.
	 *
	 * Removing stale errors is universal. Adding errors only happens when JS validation is enabled.
	 *
	 * @since 6.32 Added the `addErrors` parameter.
	 *
	 * @param {HTMLElement} field
	 * @param {boolean}     addErrors Whether to add new errors. Defaults to `true`.
	 *
	 * @return {void}
	 */
	function validateField( field, addErrors = true ) {
		let errors;
		let key;

		errors = [];
		const fieldContainer = field.closest( '.frm_form_field' );

		if ( ! fieldContainer ) {
			// Hidden fields do not have a field container and do not require JS validation.
			return;
		}

		const comboContainer = field.closest( '.frm_combo_inputs_container' );
		if ( comboContainer && ( isRequiredComboField( comboContainer ) || comboFieldHasFieldError( comboContainer ) ) ) {
			validateComboField( comboContainer, field, addErrors );
			return;
		}

		if ( hasClass( fieldContainer, 'frm_required_field' ) && ! hasClass( field, 'frm_optional' ) ) {
			errors = checkRequiredField( field, errors );
		}

		if ( errors.length < 1 ) {
			validateFieldValue( field, errors, false );
		}

		const hasErrors = Object.keys( errors ).length > 0;

		if ( addErrors ) {
			removeFieldError( fieldContainer );
			if ( hasErrors ) {
				for ( key of Object.keys( errors ) ) {
					addFieldError( fieldContainer, key, errors );
				}
			}
		} else if ( ! hasErrors ) {
			// JS validation is off, so only remove existing errors once the field passes validation.
			removeFieldError( fieldContainer );
		}
	}

	/**
	 * Gets the container to show the error for a key in.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement} form
	 * @param {string}      key
	 * @return {HTMLElement|null} The container, or null if there is none.
	 */
	function getFieldContainerForErrorKey( form, key ) {
		const container = form.querySelector( `#frm_field_${ key }_container` );
		if ( container ) {
			return container;
		}

		// A sub field container in a repeater does not have an ID that matches its key, so look it up from its input.
		const inputs = Array.from( form.querySelectorAll( '.frm_combo_inputs_container' ) ).flatMap( getRequiredComboSubInputs );
		const input = inputs.find( subInput => key === getFieldId( subInput, true ) );
		return input ? input.closest( '.frm_form_field' ) : null;
	}

	/**
	 * Gets the sub field inputs of a combo field, such as name or address, that must be filled in.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement} comboContainer The .frm_combo_inputs_container element.
	 * @return {HTMLElement[]} Visible inputs that are not optional.
	 */
	function getRequiredComboSubInputs( comboContainer ) {
		return Array.from( comboContainer.querySelectorAll( 'input, select, textarea' ) ).filter(
			input => 'hidden' !== input.type && ! hasClass( input, 'frm_optional' ) && null !== input.offsetParent
		);
	}

	/**
	 * Gets the error key of the container for the whole combo field.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement} fieldContainer The container of the combo field.
	 * @return {string} The key, like '12' or '12-5-0' in a repeater.
	 */
	function getFieldContainerErrorKey( fieldContainer ) {
		return fieldContainer.id.replace( /^frm_field_/, '' ).replace( /_container$/, '' );
	}

	/**
	 * When every required sub field of a combo field is empty, replace the errors for each sub field
	 * with one error for the whole field. This matches the errors shown after submitting the form.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement}   comboContainer The .frm_combo_inputs_container element.
	 * @param {Object}        errors         Errors keyed by field container key, including the required errors of the sub fields. Updated in place.
	 * @param {HTMLElement[]} inputs         Optional. The required sub inputs. Defaults to a query of the combo field.
	 * @return {void}
	 */
	function maybeCombineComboFieldErrors( comboContainer, errors, inputs = getRequiredComboSubInputs( comboContainer ) ) {
		const fieldContainer = comboContainer.closest( '.frm_form_field' );
		if ( ! isRequiredComboField( comboContainer ) ) {
			return;
		}

		const allEmpty = inputs.length && inputs.every( input => getFieldId( input, true ) in errors );
		if ( ! allEmpty ) {
			return;
		}

		const fieldKey = getFieldContainerErrorKey( fieldContainer );
		let message = getComboFieldRequiredMessage( comboContainer, inputs[ 0 ] );

		inputs.forEach( input => {
			const key = getFieldId( input, true );
			if ( '' === message && errors[ key ] ) {
				// Fall back to the sub field message when the field has no message of its own.
				message = errors[ key ];
			}
			// An empty error still flags the sub field, without repeating the message under it.
			errors[ key ] = '';
		} );

		errors[ fieldKey ] = message;
	}

	/**
	 * Gets the required message for a whole combo field, wrapped in the custom error HTML when the
	 * form has any.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement} comboContainer The .frm_combo_inputs_container element.
	 * @param {HTMLElement} subInput       A sub field input of the combo field.
	 * @return {string} The message, or an empty string if there is none.
	 */
	function getComboFieldRequiredMessage( comboContainer, subInput ) {
		const message = comboContainer.getAttribute( 'data-reqmsg' );
		if ( ! message ) {
			return '';
		}

		return wrapErrorHtml( message, subInput, getComboFieldErrorKey( subInput ) );
	}

	/**
	 * Gets the key used in the error element ID for the whole combo field.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement} subInput A sub field input of the combo field.
	 * @return {string} The field HTML ID without its 'field_' prefix.
	 */
	function getComboFieldErrorKey( subInput ) {
		const subFieldContainer = subInput.closest( '[data-sub-field-name]' );
		const subFieldName = subFieldContainer ? subFieldContainer.getAttribute( 'data-sub-field-name' ) : '';
		// The sub input ID is the field HTML ID plus '_{sub field name}'.
		let errorKey = subInput.id.replace( /^field_/, '' );
		if ( subFieldName && errorKey.endsWith( `_${ subFieldName }` ) ) {
			errorKey = errorKey.slice( 0, -( subFieldName.length + 1 ) );
		}
		return errorKey;
	}

	/**
	 * @since 7.0
	 *
	 * @param {HTMLElement} comboContainer The .frm_combo_inputs_container element.
	 * @return {boolean} True if the combo field is required.
	 */
	function isRequiredComboField( comboContainer ) {
		const fieldContainer = comboContainer.closest( '.frm_form_field' );
		return null !== fieldContainer && hasClass( fieldContainer, 'frm_required_field' );
	}

	/**
	 * Checks if a combo field, or any of its sub fields, is currently showing a required-field
	 * error - either the combined error for the whole field, or a split-out error on one sub
	 * field (see validateComboField).
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement} comboContainer The .frm_combo_inputs_container element.
	 * @return {boolean} True if the field or one of its sub fields has an error.
	 */
	function comboFieldHasFieldError( comboContainer ) {
		const fieldContainer = comboContainer.closest( '.frm_form_field' );
		if ( fieldContainer && hasClass( fieldContainer, 'frm_blank_field' ) && null !== fieldContainer.querySelector( ':scope > .frm_error' ) ) {
			return true;
		}

		// A sub field keeps its own frm_blank_field flag once the whole-field error has already
		// been split into per sub field errors. Route through the combo-aware validation in that
		// state too, so blurring another still-blank sub field does not wipe its error.
		return null !== comboContainer.querySelector( '.frm_form_field.frm_blank_field' );
	}

	/**
	 * Validates every sub field of a combo field together, so an error for the whole field can
	 * change into errors for the sub fields that are still empty.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement} comboContainer The .frm_combo_inputs_container element.
	 * @param {HTMLElement} field          The sub field input that changed.
	 * @param {boolean}     addErrors      Whether to add new errors.
	 * @return {void}
	 */
	function validateComboField( comboContainer, field, addErrors ) {
		const fieldContainer = comboContainer.closest( '.frm_form_field' );
		const hadError = comboFieldHasFieldError( comboContainer );
		const inputs = getRequiredComboSubInputs( comboContainer );
		let errors = {};

		if ( isRequiredComboField( comboContainer ) ) {
			inputs.forEach( input => {
				errors = checkRequiredField( input, errors );
			} );
			maybeCombineComboFieldErrors( comboContainer, errors, inputs );
		}

		if ( ! ( getFieldId( field, true ) in errors ) ) {
			validateFieldValue( field, errors, false );
		}

		const fieldKey = getFieldContainerErrorKey( fieldContainer );
		const hasErrors = Object.keys( errors ).length > 0;
		if ( ! addErrors && hasErrors ) {
			// JS validation is off, so keep the existing errors until the whole field passes. Only
			// unflag the sub field that changed, once it is no longer part of an error.
			const subFieldContainer = field.closest( '.frm_form_field' );
			if ( subFieldContainer !== fieldContainer && ! ( fieldKey in errors ) && ! ( getFieldId( field, true ) in errors ) ) {
				removeFieldError( subFieldContainer );
			}

			if ( ! ( fieldKey in errors ) && hasClass( fieldContainer, 'frm_blank_field' ) ) {
				// The error for the whole field no longer applies. Keep the flags on the sub fields that still fail.
				const failing = inputs.filter( input => getFieldId( input, true ) in errors );
				removeComboFieldErrors( comboContainer, field, inputs, errors );
				failing.forEach( input => {
					input.closest( '.frm_form_field' ).classList.add( 'frm_blank_field' );
					input.setAttribute( 'aria-invalid', 'true' );
				} );
			}
			return;
		}

		removeComboFieldErrors( comboContainer, field, inputs, errors );

		if ( ! addErrors ) {
			return;
		}

		// Resolve each sub field's real container straight from its input, instead of by id
		// lookup - the id lookup can miss inside a repeating section, where a sub field
		// container's id does not necessarily include the repeating row (see getFieldId()).
		const subFieldContainers = {};
		inputs.forEach( input => {
			subFieldContainers[ getFieldId( input, true ) ] = input.closest( '.frm_form_field' );
		} );

		// The first time a combo field is validated, only flag the sub field that changed, not the
		// ones the person has not reached yet.
		const changedKey = getFieldId( field, true );
		const keys = Object.keys( errors ).filter( key => hadError || key === changedKey || key === fieldKey );

		const form = fieldContainer.closest( 'form' );
		keys.forEach( key => {
			const container = key === fieldKey ? fieldContainer : ( subFieldContainers[ key ] || ( form && getFieldContainerForErrorKey( form, key ) ) );
			if ( container ) {
				addFieldError( container, key, errors );
			}
		} );
	}

	/**
	 * Removes the errors a combo field validation is about to recompute: the error for the whole
	 * field, the error of the sub field that changed, and the error of any sub field that still
	 * fails. Other sub fields keep their errors, like a server error the client cannot recompute.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement}   comboContainer The .frm_combo_inputs_container element.
	 * @param {HTMLElement}   field          The sub field input that changed.
	 * @param {HTMLElement[]} inputs         The required sub inputs.
	 * @param {Object}        errors         Errors keyed by field container key.
	 * @return {void}
	 */
	function removeComboFieldErrors( comboContainer, field, inputs, errors ) {
		const fieldContainer = comboContainer.closest( '.frm_form_field' );
		const subFieldContainers = [ field.closest( '.frm_form_field' ) ];

		inputs.forEach( input => {
			if ( getFieldId( input, true ) in errors ) {
				subFieldContainers.push( input.closest( '.frm_form_field' ) );
			}
		} );
		subFieldContainers.filter( container => container && container !== fieldContainer ).forEach( removeFieldError );

		// Only the error placed on the field itself. The sub field errors inside it are handled above.
		fieldContainer.classList.remove( 'frm_blank_field', 'has-error' );
		fieldContainer.querySelectorAll( ':scope > .frm_error, :scope > [data-frm-error]' ).forEach( errorMessage => {
			removeElementFromInputDescribedBy( errorMessage );
			errorMessage.remove();
		} );

		// The error for the whole field flags every input, so unflag the ones without an error of their own.
		comboContainer.querySelectorAll( '[aria-invalid="true"]' ).forEach( input => {
			if ( null === input.closest( '.frm_form_field.frm_blank_field' ) ) {
				input.setAttribute( 'aria-invalid', 'false' );
			}
		} );
	}

	/**
	 * Validates a field value.
	 *
	 * @since 6.15 Added `onSubmit` parameter.
	 *
	 * @param {HTMLElement} field    Field input.
	 * @param {Object}      errors   Errors data.
	 * @param {boolean}     onSubmit Is `true` if the form is being submitted.
	 */
	function validateFieldValue( field, errors, onSubmit ) {
		if ( field.type === 'hidden' ) {
			// don't validate
		} else if ( field.type === 'number' ) {
			checkNumberField( field, errors );
		} else if ( field.type === 'email' ) {
			checkEmailField( field, errors, onSubmit );
		} else if ( field.type === 'password' ) {
			checkPasswordField( field, errors, onSubmit );
		} else if ( field.type === 'url' ) {
			checkUrlField( field, errors );
		} else if ( field.pattern !== null ) {
			checkPatternField( field, errors );
		}

		if ( 'tel' === field.type && shouldCheckConfirmField( field, onSubmit ) ) {
			confirmField( field, errors );
		}

		/**
		 * @since 6.15 Added `onSubmit` to the data.
		 */
		triggerCustomEvent( document, 'frm_validate_field_value', {
			field,
			errors,
			onSubmit
		} );
	}

	/**
	 * @param {HTMLElement} field
	 * @param {Array}       errors
	 * @return {Array} Errors
	 */
	function checkRequiredField( field, errors ) {
		let tempVal;
		let i;
		let placeholder;
		let val = '';
		let fieldID = '';
		let fileID = field.getAttribute( 'data-frmfile' );

		if ( field.type === 'hidden' && fileID === null && ! isAppointmentField( field ) && ! isInlineDatepickerField( field ) ) {
			return errors;
		}

		if ( field.type === 'checkbox' || field.type === 'radio' ) {
			document.querySelectorAll( `input[name="${ field.name }"]` ).forEach( function( input ) {
				const requiredField = input.closest( '.frm_required_field' );
				if ( ! requiredField ) {
					return;
				}

				const checkedInputs = requiredField.querySelectorAll( 'input:checked' );
				checkedInputs.forEach( function( checkedInput ) {
					val = checkedInput.value;
				} );
			} );
		} else if ( field.type === 'file' || fileID ) {
			if ( fileID === undefined ) {
				fileID = getFieldId( field, true );
				fileID = fileID.replace( 'file', '' );
			}

			if ( errors[ fileID ] === undefined ) {
				val = getFileVals( fileID );
			}
			fieldID = fileID;
		} else {
			if ( hasClass( field, 'frm_pos_none' ) ) {
				// skip hidden other fields
				return errors;
			}

			val = getFieldValue( field );

			if ( val === null ) {
				val = '';
			} else if ( typeof val !== 'string' ) {
				tempVal = val;
				val = '';
				for ( i = 0; i < tempVal.length; i++ ) {
					if ( tempVal[ i ] !== '' ) {
						val = tempVal[ i ];
					}
				}
			}

			if ( hasClass( field, 'frm_other_input' ) ) {
				fieldID = getFieldId( field, false );

				if ( val === '' ) {
					field = document.getElementById( field.id.replace( '-otext', '' ) );
				}
			} else {
				fieldID = getFieldId( field, true );
			}

			// Make sure fieldID is a string.
			// fieldID may be a number which doesn't include a .replace function.
			if ( 'function' !== typeof fieldID.replace ) {
				fieldID = fieldID.toString();
			}

			if ( hasClass( field, 'frm_time_select' ) ) {
				// set id for time field
				fieldID = fieldID.replace( '-H', '' ).replace( '-m', '' );
			} else if ( isSignatureField( field ) ) {
				if ( val === '' ) {
					const fieldContainer = field.closest( '.frm_form_field' );
					const outputField = fieldContainer ? fieldContainer.querySelector( `[name="${ field.getAttribute( 'name' ).replace( '[typed]', '[output]' ) }"]` ) : null;
					val = outputField ? outputField.value : '';
				}
				fieldID = fieldID.replace( '-typed', '' );
			}

			placeholder = field.getAttribute( 'data-frmplaceholder' );
			if ( placeholder !== null && val === placeholder ) {
				val = '';
			}
		}

		if ( val === '' ) {
			if ( fieldID === '' ) {
				fieldID = getFieldId( field, true );
			}
			if ( ! ( fieldID in errors ) ) {
				errors[ fieldID ] = getFieldValidationMessage( field, 'data-reqmsg' );
			}
		}

		return errors;
	}

	/**
	 * @param {HTMLElement} field
	 * @return {boolean} True if the input is a typed signature input.
	 */
	function isSignatureField( field ) {
		const name = field.getAttribute( 'name' );
		return 'string' === typeof name && '[typed]' === name.substr( -7 );
	}

	/**
	 * @param {HTMLElement} field
	 * @return {boolean} True if the field is a SSA appointment field.
	 */
	function isAppointmentField( field ) {
		return hasClass( field, 'ssa_appointment_form_field_appointment_id' );
	}

	/**
	 * @param {HTMLElement} field
	 * @return {boolean} True if the field is inline datepicker field.
	 */
	function isInlineDatepickerField( field ) {
		return 'hidden' === field.type && '_alt' === field.id.substr( -4 ) && hasClass( field.nextElementSibling, 'frm_date_inline' );
	}

	/**
	 * @param {string|number} fileID
	 * @return {string} File input value.
	 */
	function getFileVals( fileID ) {
		let val = '';
		const fileFields = document.querySelectorAll( `input[name="file${ fileID }"], input[name="file${ fileID }[]"], input[name^="item_meta[${ fileID }]"]` );

		fileFields.forEach( function( field ) {
			if ( val === '' ) {
				val = field.value;
			}
		} );
		return val;
	}

	/**
	 * @param {HTMLElement} field
	 * @param {Array}       errors
	 * @return {void}
	 */
	function checkUrlField( field, errors ) {
		let fieldID;
		const url = field.value;

		// Keep in sync with FrmFieldUrl::get_url_pattern(), but the international ranges differ by design:
		// JS matches UTF-16 code units, so it uses the u flag and a code point range where the PHP side
		// matches raw UTF-8 bytes. PHP must NOT gain /u: preg_match() returns false on malformed UTF-8.
		const pattern = field.hasAttribute( 'data-intl-domains' )
			? /^http(s)?:\/\/(?:localhost|[\da-z_\u0080-\u{10FFFF}\.-][\da-z_\u0080-\u{10FFFF}-]*\.[\da-z_\u0080-\u{10FFFF}\.-]+)(?=[\/?#:]|$)/iu
			: /^http(s)?:\/\/(?:localhost|[\da-z_\.-][\da-z_-]*\.[\da-z_\.-]+)(?=[\/?#:]|$)/i;

		if ( url !== '' && ! pattern.test( url ) ) {
			fieldID = getFieldId( field, true );
			if ( ! ( fieldID in errors ) ) {
				errors[ fieldID ] = getFieldValidationMessage( field, 'data-invmsg' );
			}
		}
	}

	/**
	 * Checks if the confirm field should be checked.
	 *
	 * @since 6.15
	 *
	 * @param {HTMLElement} field    Field input.
	 * @param {boolean}     onSubmit Is `true` if the form is being submitted.
	 * @return {boolean} True if we should confirm the field.
	 */
	function shouldCheckConfirmField( field, onSubmit ) {
		if ( onSubmit ) {
			// Always check on submitting.
			return true;
		}

		if ( 0 === field.id.indexOf( 'field_conf_' ) ) {
			// Always check if it's the confirm field.
			return true;
		}

		return false;
	}

	/**
	 * Check the email field for errors.
	 *
	 * @since 6.15 Added `onSubmit` parameter.
	 *
	 * @param {HTMLElement} field    Field input.
	 * @param {Object}      errors   Errors data.
	 * @param {boolean}     onSubmit Is `true` if the form is being submitted.
	 */
	function checkEmailField( field, errors, onSubmit ) {
		const fieldID = getFieldId( field, true );
		const pattern = /^(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/i;

		// validate the current field we're editing first
		if ( '' !== field.value && pattern.test( field.value ) === false ) {
			errors[ fieldID ] = getFieldValidationMessage( field, 'data-invmsg' );
		}

		if ( shouldCheckConfirmField( field, onSubmit ) ) {
			confirmField( field, errors );
		}
	}

	/**
	 * Check the password field for errors.
	 *
	 * @since 6.15 Added `onSubmit` parameter.
	 *
	 * @param {HTMLElement} field    Field input.
	 * @param {Object}      errors   Errors data.
	 * @param {boolean}     onSubmit Is `true` if the form is being submitted.
	 */
	function checkPasswordField( field, errors, onSubmit ) {
		if ( shouldCheckConfirmField( field, onSubmit ) ) {
			confirmField( field, errors );
		}
	}

	/**
	 * @param {HTMLElement} field
	 * @param {Array}       errors
	 * @return {void}
	 */
	function confirmField( field, errors ) {
		const fieldID = getFieldId( field, true );
		const strippedId = field.id.replace( 'conf_', '' );
		const strippedFieldID = fieldID.replace( 'conf_', '' );
		const confirmField = document.getElementById( strippedId.replace( 'field_', 'field_conf_' ) );

		if ( ! confirmField || errors[ `conf_${ strippedFieldID }` ] !== undefined ) {
			return;
		}

		if ( fieldID !== strippedFieldID ) {
			const firstField = document.getElementById( strippedId );
			const { value } = firstField;
			const confirmValue = confirmField.value;
			if ( value !== confirmValue ) {
				errors[ `conf_${ strippedFieldID }` ] = getFieldValidationMessage( confirmField, 'data-confmsg' );
			}
		} else {
			validateField( confirmField );
		}
	}

	/**
	 * @param {HTMLElement} field
	 * @param {Array}       errors
	 * @return {void}
	 */
	function checkNumberField( field, errors ) {
		let fieldID;
		const number = field.value;

		if ( number !== '' && isNaN( number / 1 ) !== false ) {
			fieldID = getFieldId( field, true );
			if ( ! ( fieldID in errors ) ) {
				errors[ fieldID ] = getFieldValidationMessage( field, 'data-invmsg' );
			}
		}
	}

	/**
	 * @param {HTMLElement} field
	 * @param {Array}       errors
	 * @return {void}
	 */
	function checkPatternField( field, errors ) {
		let fieldID;
		const text = field.value;
		let format = getFieldValidationMessage( field, 'pattern' );

		if ( format !== '' && text !== '' ) {
			fieldID = getFieldId( field, true );
			if ( ! ( fieldID in errors ) ) {
				if ( 'object' === typeof window.frmProForm && 'function' === typeof window.frmProForm.isIntlPhoneInput && window.frmProForm.isIntlPhoneInput( field ) ) {
					if ( ! window.frmProForm.validateIntlPhoneInput( field ) ) {
						errors[ fieldID ] = getFieldValidationMessage( field, 'data-invmsg' );
					}
				} else {
					format = new RegExp( `^${ format }$`, 'i' );
					if ( format.test( text ) === false ) {
						errors[ fieldID ] = getFieldValidationMessage( field, 'data-invmsg' );
					}
				}
			}
		}
	}

	/**
	 * Set color for select placeholders.
	 *
	 * @since 6.5.1
	 */
	function setSelectPlaceholderColor() {
		const selects = document.querySelectorAll( '.form-field select' );
		const styleElement = document.querySelector( '.with_frm_style' );
		const textColorDisabled = styleElement ? getComputedStyle( styleElement ).getPropertyValue( '--text-color-disabled' ).trim() : '';
		// Exit if there are no select elements or the textColorDisabled property is missing
		if ( ! selects.length || ! textColorDisabled ) {
			return;
		}

		// Function to change the color of a select element
		const changeSelectColor = function( select ) {
			if ( select.options[ select.selectedIndex ] && hasClass( select.options[ select.selectedIndex ], 'frm-select-placeholder' ) ) {
				select.style.setProperty( 'color', textColorDisabled, 'important' );
			} else {
				select.style.color = '';
			}
		};

		// Use a loop to iterate through each select element
		Array.prototype.forEach.call( selects, function( select ) {
			// Apply the color change to each select element
			changeSelectColor( select );

			// Add an event listener for future changes
			select.addEventListener( 'change', function() {
				changeSelectColor( select );
			} );
		} );
	}

	/**
	 * @param {HTMLElement|jQuery} object
	 *
	 * @return {HTMLElement|false} Captcha element if there is an invisible recaptcha.
	 */
	function hasInvisibleRecaptcha( object ) {
		if ( isGoingToPrevPage( object ) ) {
			return false;
		}

		const form = getElement( object );
		if ( ! form ) {
			return false;
		}

		const recaptcha = form.querySelector( '.frm-g-recaptcha[data-size="invisible"], .g-recaptcha[data-size="invisible"]' );
		if ( recaptcha ) {
			const recaptchaID = recaptcha.dataset.rid;
			// Google renders the default widget without assigning a data-rid.
			if ( typeof grecaptcha === 'undefined' || ( recaptchaID === undefined && ! recaptcha.classList.contains( 'g-recaptcha' ) ) ) {
				return false;
			}

			let alreadyChecked;
			try {
				alreadyChecked = grecaptcha.getResponse( recaptchaID );
			} catch ( e ) {
				return false;
			}
			if ( alreadyChecked.length === 0 ) {
				return recaptcha;
			}
		}

		return false;
	}

	/**
	 * @param {HTMLElement} invisibleRecaptcha
	 *
	 * @return {void}
	 */
	function executeInvisibleRecaptcha( invisibleRecaptcha ) {
		const recaptchaID = invisibleRecaptcha.dataset.rid;
		grecaptcha.reset( recaptchaID );
		grecaptcha.execute( recaptchaID );
	}

	function validateRecaptcha( form, errors ) {
		const formEl = getElement( form );
		if ( ! formEl ) {
			return errors;
		}

		const recaptcha = formEl.querySelector( '.frm-g-recaptcha' );
		if ( ! recaptcha ) {
			return errors;
		}

		const recaptchaID = recaptcha.dataset.rid;
		let response;

		try {
			response = grecaptcha.getResponse( recaptchaID );
		} catch ( e ) {
			// When reCAPTCHA cannot load and failures are saved as spam, let the server flag the entry.
			if ( recaptcha.dataset.saveAsSpam === '1' || formEl.querySelector( 'input[name="recaptcha_checked"]' ) ) {
				return errors;
			}
			response = '';
		}

		if ( response.length === 0 ) {
			const fieldContainer = recaptcha.closest( '.frm_form_field' );
			if ( fieldContainer?.id ) {
				const fieldID = fieldContainer.id.replace( 'frm_field_', '' ).replace( '_container', '' );
				errors[ fieldID ] = '';
			}
		}

		return errors;
	}

	/**
	 * @param {HTMLElement} field
	 * @param {string}      messageType
	 * @return {string} The error message to display.
	 */
	function getFieldValidationMessage( field, messageType ) {
		let msg = field.getAttribute( messageType );
		if ( null === msg ) {
			msg = '';
		}

		if ( '' !== msg && shouldWrapErrorHtmlAroundMessageType( messageType ) ) {
			msg = wrapErrorHtml( msg, field );
		}

		return msg;
	}

	/**
	 * @since 7.0 Added the `keyOverride` parameter.
	 *
	 * @param {string}      msg
	 * @param {HTMLElement} field
	 * @param {string}      keyOverride Optional. The key to use in the error element ID. Defaults to one based on the field.
	 * @return {string} The error HTML to use.
	 */
	function wrapErrorHtml( msg, field, keyOverride = '' ) {
		let errorHtml = field.getAttribute( 'data-error-html' );
		if ( null === errorHtml ) {
			return msg;
		}

		errorHtml = errorHtml.replace( /\+/g, '%20' );
		msg = decodeURIComponent( errorHtml ).replace( '[error]', msg );
		if ( keyOverride ) {
			return msg.replace( '[key]', keyOverride );
		}
		const fieldId = getFieldId( field, false );
		const split = fieldId.split( '-' );
		const fieldIdParts = field.id.split( '_' );
		fieldIdParts.shift(); // Drop the "field" value from the front.
		split[ 0 ] = fieldIdParts.join( '_' );
		const errorKey = split.join( '-' );
		return msg.replace( '[key]', errorKey );
	}

	function shouldWrapErrorHtmlAroundMessageType( type ) {
		return 'pattern' !== type;
	}

	/**
	 * Check if JS validation should happen.
	 *
	 * @param {HTMLElement|Object} object Form object.
	 * @return {boolean} True if validation is enabled and we are not saving a draft or going to a previous page.
	 */
	function shouldJSValidate( object ) {
		// Get the HTMLElement from a jQuery object.
		object = getElement( object );
		let validate = hasClass( object, 'frm_js_validate' );
		if ( validate && typeof frmProForm !== 'undefined' && ( frmProForm.savingDraft( object ) || frmProForm.goingToPreviousPage( object ) ) ) {
			validate = false;
		}

		return validate;
	}

	/**
	 * @param {HTMLElement} object
	 * @param {string}      action
	 * @return {void}
	 */
	function getFormErrors( object, action ) {
		const fieldsets = object.querySelectorAll( '.frm_form_field' );
		fieldsets.forEach( field => field.classList.add( 'frm_doing_ajax' ) );

		const data = new URLSearchParams();
		for ( const [ name, value ] of new FormData( object ) ) {
			// Keep uploads out of this URL-encoded request and preserve textarea line endings.
			if ( typeof value === 'string' ) {
				data.append( name, value.replace( /\r?\n/g, '\r\n' ) );
			}
		}
		data.append( 'action', `frm_entries_${ action }` );
		data.append( 'nonce', frm_js.nonce );

		const shouldTriggerEvent = object.classList.contains( 'frm_trigger_event_on_submit' );

		const doRedirect = response => {
			triggerEvent( document, 'frmBeforeFormRedirect', [ object, response ] );

			if ( ! response.openInNewTab ) {
				// We return here because we're redirecting there is no need to update content.
				window.location = response.redirect;
				return;
			}

			// We don't return here because we're opening in a new tab, the old tab will still update.
			const newTab = window.open( response.redirect, '_blank' );
			if ( ! newTab && response.fallbackMsg && response.content ) {
				response.content = response.content.trim().replace( /(<\/div><\/div>)$/, ` ${ response.fallbackMsg }</div></div>` );
			}
		};

		const success = function( response ) {
			response = response || {};

			let willRedirect = false;

			if ( response.redirect !== undefined ) {
				if ( shouldTriggerEvent ) {
					triggerCustomEvent( object, 'frmSubmitEvent' );
					return;
				}

				if ( response.delay ) {
					setTimeout( function() {
						doRedirect( response );
					}, 1000 * response.delay );
				} else {
					doRedirect( response );
				}

				willRedirect = true;
			}

			if ( 'string' === typeof response.content && response.content !== '' ) {
				// the form or success message was returned

				if ( shouldTriggerEvent ) {
					triggerCustomEvent( object, 'frmSubmitEvent', { content: response.content } );
					return;
				}

				removeSubmitLoading( object );
				if ( frm_js.offset != -1 ) {
					frmFrontForm.scrollMsg( object, false );
				}

				const formIdInput = object.querySelector( 'input[name="form_id"]' );
				const formID = formIdInput ? formIdInput.value : '';
				response.content = response.content.replace( / frm_pro_form /g, ' frm_pro_form frm_no_hide ' );
				const replaceContent = object.closest( '.frm_forms' );
				removeAddedScripts( replaceContent, formID );
				const delay = maybeSlideOut( replaceContent, response.content );

				setTimeout(
					async function() {
						afterFormSubmittedBeforeReplace( object, response );

						// Keep the field scripts returned with AJAX pages so their settings and libraries load.
						const insertedContent = replaceContent ? await replaceWithHtml( replaceContent, response.content ) : [];
						focusFormMessage( insertedContent );

						addUrlParam( response );

						if ( typeof frmThemeOverride_frmAfterSubmit === 'function' ) { // eslint-disable-line camelcase
							const pageOrderInput = document.querySelector( `input[name="frm_page_order_${ formID }"]` );
							const pageOrder = pageOrderInput ? pageOrderInput.value : '';
							const tempDiv = document.createElement( 'div' );
							tempDiv.innerHTML = response.content;
							const formReturnedInput = tempDiv.querySelector( 'input[name="form_id"]' );
							const formReturned = formReturnedInput ? formReturnedInput.value : '';
							frmThemeOverride_frmAfterSubmit( formReturned, pageOrder, response.content, object );
						}

						afterFormSubmitted( object, response );
					},
					delay
				);
			} else if ( response.errors !== undefined && Object.keys( response.errors ).length ) {
				// errors were returned
				removeSubmitLoading( object, 'enable' );

				//show errors
				let contSubmit = true;
				removeAllErrors();

				const formErrors = {};

				for ( const key of Object.keys( response.errors ) ) {
					const fieldContEl = object.querySelector( `#frm_field_${ key }_container` );

					if ( ! fieldContEl && isFormLevelErrorKey( key ) ) {
						// An error like 'spam' has no field to show on, and a page submit would only lose the message.
						formErrors[ key ] = response.errors[ key ];
						contSubmit = false;
						continue;
					}

					if ( fieldContEl ) {
						if ( ! isVisible( fieldContEl ) ) {
							openCollapsedSection( fieldContEl );
						}

						if ( isVisible( fieldContEl ) ) {
							addFieldError( fieldContEl, key, response.errors );
							contSubmit = false;
						}
					}
				}

				object.querySelectorAll( '.frm-g-recaptcha, .g-recaptcha, .h-captcha' ).forEach( function( captchaEl ) {
					const recaptchaID = captchaEl.dataset.rid;

					if ( typeof grecaptcha !== 'undefined' && grecaptcha ) {
						if ( recaptchaID ) {
							grecaptcha.reset( recaptchaID );
						} else {
							grecaptcha.reset();
						}
					}

					if ( typeof hcaptcha !== 'undefined' && hcaptcha ) {
						hcaptcha.reset();
					}
				} );

				if ( window.turnstile ) {
					object.querySelectorAll( '.frm-cf-turnstile' ).forEach(
						turnstileField => turnstileField.dataset.rid && turnstile.reset( turnstileField.dataset.rid )
					);
				}

				triggerEvent( document, 'frmFormErrors', [ object, response ] );

				fieldsets.forEach( field => field.classList.remove( 'frm_doing_ajax' ) );
				scrollToFirstField( object );

				if ( contSubmit ) {
					object.submit();
				} else {
					if ( response.error_message ) {
						object.insertAdjacentHTML( 'afterbegin', response.error_message );
					}
					addFormLevelErrors( object, formErrors );

					if ( Object.keys( formErrors ).length ) {
						const errorSummary = object.querySelector( '[data-frm-error-summary]' );

						if ( errorSummary ) {
							frmFrontForm.scrollMsg( errorSummary, object, true );
						}
					}

					checkForErrorsAndMaybeSetFocus();
				}
			} else if ( ! willRedirect ) { // Avoid double submission if redirecting to a page.
				// There may have been a plugin conflict, or the form is not set to submit with ajax.

				showFileLoading( object );

				object.submit();
			}
		};

		const error = function() {
			object.querySelectorAll( 'input[type="submit"], input[type="button"]' ).forEach(
				button => button.disabled = false
			);
			object.submit();
		};

		postToAjaxUrl( object, data, success, error );
	}

	/**
	 * Check if an AJAX error key is for the whole form, like 'spam' or 'form', rather than a field.
	 *
	 * @param {string} key
	 * @return {boolean} True when the key is not a field ID.
	 */
	function isFormLevelErrorKey( key ) {
		return ! /^\d/.test( key );
	}

	/**
	 * Show errors that belong to the whole form in the error summary at the top of the form.
	 *
	 * @param {HTMLElement}           form
	 * @param {Object<string,string>} formErrors
	 * @return {void}
	 */
	function addFormLevelErrors( form, formErrors ) {
		const summary = form.querySelector( '[data-frm-error-summary]' );

		if ( ! summary ) {
			return;
		}

		Object.keys( formErrors ).forEach( key => {
			summary.insertAdjacentHTML( 'beforeend', `<div id="${ key }_error">${ formErrors[ key ] }</div>` );
		} );
	}

	async function postToAjaxUrl( form, data, success, error ) {
		let ajaxUrl = frm_js.ajax_url;
		const action = form.getAttribute( 'action' );

		if ( 'string' === typeof action && action.includes( '?action=frm_forms_preview' ) ) {
			ajaxUrl = action.split( '?action=frm_forms_preview' )[ 0 ];
		}

		let result;
		try {
			const headers = { Accept: 'application/json' };
			if ( new URL( ajaxUrl, document.baseURI ).origin === window.location.origin ) {
				headers[ 'X-Requested-With' ] = 'XMLHttpRequest';
			}

			const response = await fetch( ajaxUrl, { method: 'POST', headers, body: data } );
			if ( ! response.ok ) {
				throw new Error( `HTTP ${ response.status }` );
			}
			result = await response.json();
		} catch {
			error();
			return;
		}

		success( result );
	}

	/**
	 * Move focus to the top-level success message after an AJAX submit, so screen reader
	 * users are notified it appeared. Scoped to `insertedContent` (the markup that just
	 * replaced the form) rather than a wider ancestor, so an unrelated `.frm_message`-classed
	 * element elsewhere on the page can never be focused instead.
	 *
	 * @since 7.0
	 *
	 * @param {Array<Node>} insertedContent The top level nodes of the markup that just replaced the form.
	 * @return {void}
	 */
	function focusFormMessage( insertedContent ) {
		let message;
		for ( const node of insertedContent ) {
			if ( node.nodeType !== 1 ) {
				continue;
			}
			message = node.matches( '.frm_message' ) ? node : node.querySelector( '.frm_message' );
			if ( message ) {
				break;
			}
		}
		if ( message ) {
			focusInput( message );
		}
	}

	function afterFormSubmitted( object, response ) {
		const tempDiv = document.createElement( 'div' );
		tempDiv.innerHTML = response.content;
		const formCompleted = tempDiv.querySelector( '.frm_message' );
		if ( formCompleted ) {
			triggerEvent( document, 'frmFormComplete', [ object, response ] );
		} else {
			triggerEvent( document, 'frmPageChanged', [ object, response ] );
		}
	}

	/**
	 * Trigger an event before the form is replaced with a success message.
	 *
	 * @since 6.9
	 *
	 * @param {HTMLElement} object   The form.
	 * @param {Object}      response The response from submitting the form with AJAX.
	 * @return {void}
	 */
	function afterFormSubmittedBeforeReplace( object, response ) {
		const tempDiv = document.createElement( 'div' );
		tempDiv.innerHTML = response.content;
		const formCompleted = tempDiv.querySelector( '.frm_message' );
		if ( formCompleted ) {
			triggerCustomEvent( document, 'frmFormCompleteBeforeReplace', { object, response } );
		}
	}

	/**
	 * Remove the elements between the form container and the AJAX end marker, like the scripts added after the form.
	 *
	 * @param {HTMLElement|null} formContainer The .frm_forms container.
	 * @param {string}           formID        The form ID.
	 * @return {void}
	 */
	function removeAddedScripts( formContainer, formID ) {
		const endSelector = `.frm_end_ajax_${ formID }`;
		const endReplace = document.querySelectorAll( endSelector );
		if ( ! endReplace.length ) {
			return;
		}

		let next = formContainer ? formContainer.nextElementSibling : null;
		while ( next && ! next.matches( endSelector ) ) {
			const after = next.nextElementSibling;
			next.remove();
			next = after;
		}

		endReplace.forEach( el => el.remove() );
	}

	/**
	 * Start the slide out animation when the new content slides in.
	 *
	 * @param {HTMLElement|null} oldContent The .frm_forms container being replaced.
	 * @param {string}           newContent The new markup.
	 * @return {number} How long to wait before replacing the content, in milliseconds.
	 */
	function maybeSlideOut( oldContent, newContent ) {
		let newClass = 'frm_slideout';
		if ( newContent.includes( ' frm_slide' ) ) {
			if ( newContent.includes( ' frm_going_back' ) ) {
				newClass += ' frm_going_back';
			}

			if ( oldContent ) {
				Array.from( oldContent.children ).forEach( child => {
					child.classList.remove( 'frm_going_back' );
					child.classList.add( ...newClass.split( ' ' ) );
				} );
			}
			return 300;
		}
		return 0;
	}

	function addUrlParam( response ) {
		let url;
		if ( history.pushState && response.page !== undefined ) {
			url = addQueryVar( 'frm_page', response.page );
			window.history.pushState( { html: response.html }, '', `?${ url }` );
		}
	}

	function addQueryVar( key, value ) {
		key = encodeURI( key );
		value = encodeURI( value );

		const kvp = document.location.search.substr( 1 ).split( '&' );

		let i = kvp.length;
		while ( i-- ) {
			const x = kvp[ i ].split( '=' );

			if ( x[ 0 ] == key ) {
				x[ 1 ] = value;
				kvp[ i ] = x.join( '=' );
				break;
			}
		}

		if ( i < 0 ) {
			kvp[ kvp.length ] = [ key, value ].join( '=' );
		}

		return kvp.join( '&' );
	}

	/**
	 * Resolve the per-form error-announcement config rendered by
	 * FrmFormsHelper::get_error_config_for_form() onto the form's `data-frm-error-config`
	 * attribute. Falls back to the page-global frm_js defaults (and no summary focus) when
	 * a form element isn't available, e.g. a `frm-show-form` div rendered without a `form`
	 * tag around it.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement|null} formEl
	 * @return {{includeAlertRole: boolean, focusFirstError: boolean, focusErrorSummary: boolean}} The resolved config.
	 */
	function getErrorConfigForForm( formEl ) {
		const fallback = {
			includeAlertRole: !! frm_js.include_alert_role,
			focusFirstError: !! frm_js.focus_first_error,
			focusErrorSummary: false,
		};

		if ( ! formEl || ! formEl.dataset.frmErrorConfig ) {
			return fallback;
		}

		// The config is static for the life of the page, so cache it on the form element
		// instead of re-parsing on every field error (submit, and every change-event
		// validation while the user is filling out the form).
		if ( ! formEl.frmErrorConfigCache ) {
			try {
				formEl.frmErrorConfigCache = JSON.parse( formEl.dataset.frmErrorConfig );
			} catch ( e ) {
				formEl.frmErrorConfigCache = fallback;
			}
		}

		return formEl.frmErrorConfigCache;
	}

	/**
	 * Inserts error HTML into a field's container, tagging every inserted top-level
	 * element with a data-frm-error attribute. removeFieldError()/removeAllErrors() rely
	 * on that attribute (rather than the frm_error class) to find and remove the visible
	 * error element again, since a site's own custom field HTML template can render the
	 * [error] placeholder without a frm_error class or id. This only covers the visible
	 * element — aria-describedby cleanup still depends on an id, which custom markup may
	 * not have.
	 *
	 * @param {HTMLElement} container
	 * @param {string}      errorHtml
	 * @return {void}
	 */
	function insertErrorHtml( container, errorHtml ) {
		const template = document.createElement( 'template' );
		template.innerHTML = errorHtml;
		Array.from( template.content.children ).forEach( el => el.setAttribute( 'data-frm-error', '' ) );
		container.append( template.content );
	}

	/**
	 * Open the collapsed section a field is in, so its error can show.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} fieldCont The field container.
	 * @return {void}
	 */
	function openCollapsedSection( fieldCont ) {
		const inCollapsedSection = fieldCont.closest( '.frm_toggle_container' );
		if ( ! inCollapsedSection ) {
			return;
		}

		let frmTrigger = inCollapsedSection.previousElementSibling;
		if ( frmTrigger && ! frmTrigger.classList.contains( 'frm_trigger' ) ) {
			// If the frmTrigger object is the section description, check to see if the previous element is the trigger
			frmTrigger = frmTrigger.previousElementSibling;
			if ( frmTrigger && ! frmTrigger.classList.contains( 'frm_trigger' ) ) {
				frmTrigger = null;
			}
		}

		if ( frmTrigger ) {
			// Pro binds the section toggle with jQuery, so trigger it the way jQuery handlers receive it.
			triggerEvent( frmTrigger, 'click' );
		}
	}

	function addFieldError( fieldCont, key, jsErrors ) {
		const container = getElement( fieldCont );

		if ( ! container || container.offsetParent === null ) {
			return;
		}

		container.classList.add( 'frm_blank_field' );
		const allInputs = container.querySelectorAll( 'input, select, textarea' );
		// Custom error HTML carries its own ID, so use that one for aria-describedby.
		const htmlId = 'string' === typeof jsErrors[ key ] && jsErrors[ key ].includes( '<div' ) ? jsErrors[ key ].match( /\bid="([^"]+)"/ ) : null;
		const id = htmlId ? htmlId[ 1 ] : getErrorElementId( key, allInputs[ 0 ] );
		// An error for a whole combo field, such as an address, does not apply to its optional sub fields.
		const inputs = Array.from( allInputs ).filter(
			input => ! hasClass( input, 'frm_optional' ) || input.closest( '.frm_form_field' ) === container
		);

		let describedBy;

		if ( typeof frmThemeOverride_frmPlaceError === 'function' ) { // eslint-disable-line camelcase
			frmThemeOverride_frmPlaceError( key, jsErrors );
		} else if ( '' === jsErrors[ key ] ) {
			// An empty error flags a combo sub field whose message is shown for the whole field.
		} else {
			let errorHtml;
			if ( jsErrors[ key ].includes( '<div' ) ) {
				errorHtml = jsErrors[ key ];
			} else {
				const config = getErrorConfigForForm( container.closest( '.frm-show-form' ) );
				const roleString = config.includeAlertRole ? 'role="alert"' : '';
				errorHtml = `<div class="frm_error" ${ roleString } id="${ id }">${ jsErrors[ key ] }</div>`;
			}
			insertErrorHtml( container, errorHtml );
			inputs.forEach( input => {
				describedBy = input.getAttribute( 'aria-describedby' );
				if ( ! describedBy ) {
					describedBy = id;
				} else if ( ! describedBy.includes( id ) && ! describedBy.includes( 'frm_error_field_' ) ) {
					const { errorFirst } = input.dataset;
					if ( errorFirst === '0' ) {
						describedBy = `${ describedBy } ${ id }`;
					} else {
						describedBy = `${ id } ${ describedBy }`;
					}
				}
				input.setAttribute( 'aria-describedby', describedBy );
			} );
		}

		inputs.forEach( input => {
			if ( [ 'radio', 'checkbox' ].includes( input.type ) ) {
				const group = input.closest( '[role="radiogroup"], [role="group"]' );
				if ( group ) {
					group.setAttribute( 'aria-invalid', 'true' );
				}
			} else {
				input.setAttribute( 'aria-invalid', 'true' );
			}
		} );

		triggerEvent( document, 'frmAddFieldError', [ container, key, jsErrors ] );
	}

	/**
	 * Get the ID to use for an error element added when submitting with AJAX.
	 *
	 * @param {string}      key
	 * @param {HTMLElement} input
	 * @return {string} The ID to use for the error element.
	 */
	function getErrorElementId( key, input ) {
		if ( isNaN( key ) || ! input || ! input.id ) {
			// If key isn't a number, assume it's already in the right format.
			return `frm_error_field_${ key }`;
		}
		return `frm_error_${ input.id }`;
	}

	/**
	 * Removes errors before validating with JS.
	 * This prevents issues with stale errors that has since been fixed.
	 *
	 * @param {HTMLElement|jQuery} fieldCont Field container element.
	 * @return {void}
	 */
	function removeFieldError( fieldCont ) {
		const container = getElement( fieldCont );
		if ( ! container ) {
			return;
		}

		const errorMessages = container.querySelectorAll( '.frm_error, [data-frm-error]' );
		const input = container.querySelector( 'input, select, textarea' );

		container.classList.remove( 'frm_blank_field', 'has-error' );

		if ( input ) {
			if ( 'true' === input.getAttribute( 'aria-invalid' ) ) {
				input.setAttribute( 'aria-invalid', 'false' );
			} else if ( [ 'radio', 'checkbox' ].includes( input.type ) ) {
				const group = input.closest( '[role="radiogroup"], [role="group"]' );
				if ( group ) {
					group.setAttribute( 'aria-invalid', 'false' );
				}
			}
		}

		errorMessages.forEach( errorMessage => {
			removeElementFromInputDescribedBy( errorMessage );
			errorMessage.remove();
		} );
	}

	/**
	 * Updates the aria-describedby attribute, removing the target element ID.
	 *
	 * @since 6.32
	 *
	 * @param {HTMLElement} el The target element that is removed from the aria-describedby data.
	 * @return {void}
	 */
	function removeElementFromInputDescribedBy( el ) {
		document.querySelectorAll( `[aria-describedby*="${ el.id }"]` ).forEach( input => {
			let ariaDescribedBy = input.getAttribute( 'aria-describedby' ).split( ' ' );
			ariaDescribedBy = ariaDescribedBy.filter( value => {
				const trimmedValue = value.trim();
				return trimmedValue && trimmedValue !== el.id;
			} );

			if ( ariaDescribedBy.length ) {
				input.setAttribute( 'aria-describedby', ariaDescribedBy.join( ' ' ) );
				return;
			}
			input.removeAttribute( 'aria-describedby' );
		} );
	}

	function removeAllErrors() {
		document.querySelectorAll( '.form-field' ).forEach( field => {
			field.classList.remove( 'frm_blank_field', 'has-error' );
		} );
		document.querySelectorAll( '.form-field .frm_error, .form-field [data-frm-error]' ).forEach( el => {
			removeElementFromInputDescribedBy( el );
			el.remove();
		} );
		document.querySelectorAll( '.frm_error_style' ).forEach( error => error.remove() );
	}

	/**
	 * @param {HTMLElement|Object} object Form object.
	 * @return {void}
	 */
	function scrollToFirstField( object ) {
		// Get the HTMLElement from a jQuery object.
		object = getElement( object );
		const field = object.querySelector( '.frm_blank_field' );
		if ( field ) {
			frmFrontForm.scrollMsg( field, object, true );
		}
	}

	function showSubmitLoading( object ) {
		showLoadingIndicator( object );
		disableSubmitButton( object );
		disableSaveDraft( object );
	}

	/**
	 * @param {HTMLElement|Object} object The form. This might be a jQuery object.
	 * @return {void}
	 */
	function showLoadingIndicator( object ) {
		getElements( object ).forEach( form => {
			if ( ! form.classList.contains( 'frm_loading_form' ) && ! form.classList.contains( 'frm_loading_prev' ) ) {
				addLoadingClass( form );
				triggerEvent( form, 'frmStartFormLoading' );
			}
		} );
	}

	/**
	 * @param {HTMLElement} form The form.
	 * @return {void}
	 */
	function addLoadingClass( form ) {
		const loadingClass = isGoingToPrevPage( form ) ? 'frm_loading_prev' : 'frm_loading_form';

		form.classList.add( loadingClass );
	}

	function isGoingToPrevPage( object ) {
		return typeof frmProForm !== 'undefined' && frmProForm.goingToPreviousPage( object );
	}

	/**
	 * Stop the loading state of a form.
	 *
	 * @param {HTMLElement|Object|undefined} object           The form to stop loading. Every loading form on the page when empty.
	 * @param {string|undefined}             enable           Pass 'enable' to enable the submit and save draft buttons.
	 * @param {number|undefined}             processesRunning The number of processes still running. Nothing changes while above 0.
	 * @return {void}
	 */
	function removeSubmitLoading( object, enable, processesRunning ) {
		if ( processesRunning > 0 ) {
			return;
		}

		getLoadingForms( object ).forEach( function( form ) {
			form.classList.remove( 'frm_loading_form', 'frm_loading_prev' );
			triggerEvent( form, 'frmEndFormLoading' );

			if ( enable === 'enable' ) {
				enableSubmitButton( form );
				enableSaveDraft( form );
			}
		} );
	}

	/**
	 * Get the loading forms that removeSubmitLoading() should stop.
	 *
	 * @since 7.2
	 *
	 * @param {HTMLElement|Object|undefined} object The form that finished loading.
	 * @return {HTMLElement[]} The passed form when it is loading, or every loading form when no form is passed.
	 */
	function getLoadingForms( object ) {
		const selector = '.frm_loading_form, .frm_loading_prev';
		const forms = getElements( object );

		if ( ! forms.length ) {
			return Array.from( document.querySelectorAll( selector ) );
		}

		return forms.filter( form => form.matches( selector ) );
	}

	function showFileLoading( object ) {
		const loading = document.getElementById( 'frm_loading' );
		if ( ! loading ) {
			return;
		}

		const fileInput = object.querySelector( 'input[type=file]' );
		const fileval = fileInput ? fileInput.value : '';
		if ( fileval !== '' ) {
			setTimeout( function() {
				fadeIn( loading );
			}, 2000 );
		}
	}

	/**********************************************
	 * General Helpers
	 *********************************************/

	/**
	 * Check if an element takes up space on the page, like jQuery's :visible selector.
	 *
	 * stripe/js/frmstrp.js has a copy of this function, since this one is not part of the frmFrontForm API.
	 * Keep the two the same.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} element The element to check.
	 * @return {boolean} True when the element has a width, a height or a client rect.
	 */
	function isVisible( element ) {
		return !! ( element.offsetWidth || element.offsetHeight || element.getClientRects().length );
	}

	/**
	 * Get the value of a form control, like jQuery's .val().
	 *
	 * A select skips a selected option that is disabled, or that is in a disabled optgroup.
	 * A multiple select returns an array of values. Carriage returns are removed from other values.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} field The input, select or textarea.
	 * @return {string|string[]|null} The value. Null for a single select with no usable selected option.
	 */
	function getFieldValue( field ) {
		if ( field.nodeName.toLowerCase() === 'select' ) {
			return getSelectValue( field );
		}

		const { value } = field;
		if ( typeof value === 'string' ) {
			return value.replace( /\r/g, '' );
		}

		return value === null || value === undefined ? '' : value;
	}

	/**
	 * Get the value of a select, like jQuery's .val().
	 *
	 * @since x.x
	 *
	 * @param {HTMLSelectElement} select The select element.
	 * @return {string|string[]|null} The selected value, or an array of values for a multiple select.
	 */
	function getSelectValue( select ) {
		const { options, selectedIndex: index } = select;
		const one = select.type === 'select-one';
		const values = one ? null : [];
		const max = one ? index + 1 : options.length;
		let i;

		if ( index < 0 ) {
			i = max;
		} else {
			i = one ? index : 0;
		}

		for ( ; i < max; i++ ) {
			const option = options[ i ];
			const parent = option.parentNode;
			const inDisabledGroup = parent.disabled && parent.nodeName.toLowerCase() === 'optgroup';

			if ( ( option.selected || i === index ) && ! option.disabled && ! inDisabledGroup ) {
				if ( one ) {
					return option.value;
				}
				values.push( option.value );
			}
		}

		return values;
	}

	/**
	 * Get the distance from the top of the document to an element, like jQuery's .offset().top.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} element The element to measure.
	 * @return {number} The top offset. 0 when the element is not rendered.
	 */
	function getOffsetTop( element ) {
		if ( ! element.getClientRects().length ) {
			return 0;
		}

		return element.getBoundingClientRect().top + element.ownerDocument.defaultView.pageYOffset;
	}

	function confirmClick() {
		/*jshint validthis:true */
		const message = this.dataset.frmconfirm;
		return confirm( message );
	}

	/**
	 * Check for -webkit-box-shadow css value for input:-webkit-autofill selector.
	 * If this is a match, the User is autofilling the input on a Webkit browser.
	 * We want to delete the Honeypot field, otherwise it will get triggered as spam on autocomplete.
	 */
	function onHoneypotFieldChange() {
		/*jshint validthis:true */
		const css = window.getComputedStyle( this ).boxShadow;
		if ( css?.match( /inset/ ) ) {
			this.remove();
		}
	}

	/**
	 * Focus on the first sub field when clicking to the primary label of combo field.
	 *
	 * @since 4.10.02
	 */
	function changeFocusWhenClickComboFieldLabel() {
		let label;

		const comboInputsContainer = document.querySelectorAll( '.frm_combo_inputs_container' );
		comboInputsContainer.forEach( function( inputsContainer ) {
			if ( ! inputsContainer.closest( '.frm_form_field' ) ) {
				return;
			}

			label = inputsContainer.closest( '.frm_form_field' ).querySelector( '.frm_primary_label' );
			if ( ! label ) {
				return;
			}

			label.addEventListener( 'click', function() {
				inputsContainer.querySelector( '.frm_form_field:first-child input, .frm_form_field:first-child select, .frm_form_field:first-child textarea' ).focus();
			} );
		} );
	}

	/**
	 * Sets focus on a the first subfield of a combo field that has an error.
	 *
	 * @since 6.16.3
	 *
	 * @param {HTMLElement} element
	 * @return {boolean} True if the focus was set on a combo field.
	 */
	function maybeFocusOnComboSubField( element ) {
		if ( 'FIELDSET' !== element.nodeName ) {
			return false;
		}
		if ( ! element.querySelector( '.frm_combo_inputs_container' ) ) {
			return false;
		}
		const comboSubfield = element.querySelector( '[aria-invalid="true"]' );
		if ( comboSubfield ) {
			focusInput( comboSubfield );
			return true;
		}
		return false;
	}

	function checkForErrorsAndMaybeSetFocus() {
		const errors = document.querySelectorAll( '.frm_form_field .frm_error, .frm_form_field [data-frm-error]' );
		if ( ! errors.length ) {
			return;
		}

		const formContainer = errors[ 0 ].closest( '.frm-show-form' );
		const config = getErrorConfigForForm( formContainer );

		if ( config.focusErrorSummary ) {
			const summary = formContainer ? formContainer.querySelector( '[data-frm-error-summary]' ) : null;
			if ( summary ) {
				summary.focus();
				return;
			}
			// No summary in the DOM (js_validate's client-side path never renders one): fall
			// through to the first-errored-field focus below.
		}

		if ( ! config.focusFirstError && ! config.focusErrorSummary ) {
			return;
		}

		if ( focusFieldErrorFromEvent( errors[ 0 ].closest( '.frm_form_field' ), errors[ 0 ], 'firstError' ) ) {
			return;
		}

		let element = errors[ 0 ];
		let timeoutCallback;
		do {
			element = element.previousSibling;
			if ( ! element ) {
				break;
			}
			if ( [ 'input', 'select', 'textarea' ].includes( element.nodeName.toLowerCase() ) ) {
				focusInput( element );
				break;
			}

			if ( maybeFocusOnComboSubField( element ) ) {
				break;
			}

			if ( element.classList !== undefined ) {
				if ( element.classList.contains( 'html-active' ) ) {
					timeoutCallback = function() {
						const textarea = element.querySelector( 'textarea' );
						if ( null !== textarea ) {
							textarea.focus();
						}
					};
				} else if ( element.classList.contains( 'tmce-active' ) ) {
					timeoutCallback = function() {
						tinyMCE.activeEditor.focus();
					};
				} else if ( element.classList.contains( 'frm_opt_container' ) ) {
					const firstInput = element.querySelector( 'input' );
					if ( firstInput ) {
						focusInput( firstInput );
						break;
					}
				}

				if ( 'function' === typeof timeoutCallback ) {
					setTimeout( timeoutCallback, 0 );
					break;
				}
			}
		} while ( element.previousSibling );
	}

	/**
	 * Focus a visible input, or possibly delay the focus event until the form has faded in.
	 *
	 * @since 6.16.3
	 *
	 * @param {HTMLElement} input
	 * @return {void}
	 */
	function focusInput( input ) {
		if ( input.offsetParent !== null ) {
			input.focus();
		} else {
			triggerCustomEvent( document, 'frmMaybeDelayFocus', { input } );
		}
	}

	/**
	 * Move focus into the field that an error summary link points at.
	 *
	 * The link targets the field container, not an input, because the ID of the input inside it
	 * varies by field type. Several types render no input matching the field key at all (name,
	 * address, time, star, scale, GDPR, ranking), and others render one that cannot take focus
	 * (the file field hides its input behind a dropzone, NPS and Likert use the field key on a
	 * wrapping div). Resolving the input here keeps every field type working, including types
	 * that come from add-ons.
	 *
	 * @since 7.0
	 *
	 * @param {Event} event Click event on the summary link.
	 * @return {void}
	 */
	function focusFieldFromErrorLink( event ) {
		const href = this.getAttribute( 'href' );

		if ( ! href || ! href.startsWith( '#' ) ) {
			return;
		}

		const container = document.getElementById( href.substring( 1 ) );

		if ( ! container ) {
			return;
		}

		event.preventDefault();
		container.scrollIntoView( { behavior: 'smooth', block: 'center' } );

		if ( focusFieldErrorFromEvent( container, container.querySelector( '.frm_error, [data-frm-error]' ), 'summaryLink' ) ) {
			return;
		}

		const input = getFocusableInputInField( container );

		if ( input ) {
			focusInput( input );
			return;
		}

		// Nothing inside can take focus, so focus the container instead. Its label is read out,
		// which is still better than leaving focus on the summary link.
		container.setAttribute( 'tabindex', '-1' );
		focusInput( container );
	}

	/**
	 * Let add-ons decide where focus goes for a field with an error, before the built-in rules run.
	 *
	 * Fires the frmFocusFieldError event on the document. A listener reads event.frmData and either:
	 * - sets frmData.input to the element to focus, and Formidable focuses it (waiting if it is hidden), or
	 * - moves focus itself and sets frmData.handled to true.
	 *
	 * When no listener responds, the built-in rules run as before, so add-ons that don't listen,
	 * and older add-on versions, keep working. Field types that live in add-ons can move their focus
	 * rules into a listener over time, while the built-in rule stays as the fallback for older versions.
	 *
	 * @since 7.2
	 *
	 * @param {HTMLElement|null} container Field container with the error.
	 * @param {HTMLElement|null} error     The error message element, when known.
	 * @param {string}           source    What is moving focus: 'firstError' after a submit, or 'summaryLink' for an error summary link.
	 * @return {boolean} True when a listener chose where focus goes.
	 */
	function focusFieldErrorFromEvent( container, error, source ) {
		if ( ! container ) {
			return false;
		}

		const data = {
			container,
			error,
			source,
			input: null,
			handled: false
		};
		triggerCustomEvent( document, 'frmFocusFieldError', data );

		if ( data.handled ) {
			return true;
		}

		if ( data.input instanceof HTMLElement ) {
			focusInput( data.input );
			return true;
		}

		return false;
	}

	/**
	 * Get the input an error summary link should move focus to.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement} container Field container.
	 * @return {HTMLElement|null} The input to focus, or null when the field has none.
	 */
	function getFocusableInputInField( container ) {
		const inputs = Array.from( container.querySelectorAll( FOCUSABLE_FIELD_SELECTOR ) ).filter( inputCanTakeFocus );

		if ( ! inputs.length ) {
			return null;
		}

		// A combo field such as name or address marks the sub field that failed validation, so
		// prefer it over the first sub field.
		const invalidInput = inputs.find( input => 'true' === input.getAttribute( 'aria-invalid' ) );

		if ( invalidInput ) {
			return invalidInput;
		}

		// Nothing is flagged, which is what a required field with several inputs looks like when
		// only some of them were filled in. Focus the first one still waiting on a value rather
		// than the first input of the field, which the user has usually already completed.
		return inputs.find( fieldInputIsEmpty ) || inputs[ 0 ];
	}

	/**
	 * Check if an input is still waiting on a value.
	 *
	 * Only inputs that carry their own value count. A checkbox or radio is empty until the group
	 * as a whole is answered, so the first one in a group is no more blank than the rest of it.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement} input The input to test.
	 * @return {boolean} True when the input has no value yet.
	 */
	function fieldInputIsEmpty( input ) {
		if ( 'BUTTON' === input.nodeName || [ 'button', 'checkbox', 'file', 'radio', 'submit' ].includes( input.type ) ) {
			return false;
		}

		return '' === String( input.value || '' ).trim();
	}

	/**
	 * Check that an input is able to receive focus, so a summary link never focuses something
	 * the user cannot see. A hidden or zero sized input is skipped in favour of the visible
	 * control that stands in for it, for example the dropzone button of a file field.
	 *
	 * @since 7.0
	 *
	 * @param {HTMLElement} input The input to test.
	 * @return {boolean} True when focusing the input would put the cursor somewhere visible.
	 */
	function inputCanTakeFocus( input ) {
		if ( input.disabled || 'hidden' === input.type ) {
			return false;
		}

		const rect = input.getBoundingClientRect();

		if ( ! rect.width && ! rect.height ) {
			return false;
		}

		return 'hidden' !== getComputedStyle( input ).visibility;
	}

	/**
	 * Does the same as jQuery( document ).on( 'event', 'selector', handler ).
	 *
	 * @since 5.4
	 *
	 * @param {string}           event    Event name.
	 * @param {string}           selector Selector.
	 * @param {Function}         handler  Handler.
	 * @param {boolean | Object} options  Options to be added to `addEventListener()` method. Default is `false`.
	 */
	function documentOn( event, selector, handler, options ) {
		if ( options === undefined ) {
			options = false;
		}

		document.addEventListener( event, function( e ) {
			let target;

			// loop parent nodes from the target to the delegation node.
			for ( target = e.target; target && target !== this; target = target.parentNode ) {
				if ( target.matches && target.matches( selector ) ) {
					handler.call( target, e );
					break;
				}
			}
		}, options );
	}

	function initFloatingLabels() {
		const selector = '.frm-show-form .frm_inside_container input, .frm-show-form .frm_inside_container select, .frm-show-form .frm_inside_container textarea';
		const floatClass = 'frm_label_float_top';

		const checkFloatLabel = function( input ) {
			const container = input.closest( '.frm_inside_container' );
			if ( ! container ) {
				return;
			}

			const shouldFloatTop = input.value || document.activeElement === input;

			container.classList.toggle( floatClass, shouldFloatTop );

			if ( 'SELECT' === input.tagName ) {
				const firstOpt = input.querySelector( 'option:first-child' );

				if ( shouldFloatTop ) {
					if ( firstOpt.hasAttribute( 'data-label' ) ) {
						firstOpt.textContent = firstOpt.getAttribute( 'data-label' );
						firstOpt.removeAttribute( 'data-label' );
					}
				} else if ( firstOpt.textContent ) {
					firstOpt.setAttribute( 'data-label', firstOpt.textContent );
					firstOpt.textContent = '';
				}
			}
		};

		const checkDropdownLabel = function() {
			document.querySelectorAll( `.frm-show-form .frm_inside_container:not(.${ floatClass }) select` ).forEach( function( input ) {
				const firstOpt = input.querySelector( 'option:first-child' );

				if ( firstOpt.textContent ) {
					firstOpt.setAttribute( 'data-label', firstOpt.textContent );
					firstOpt.textContent = '';
				}
			} );
		};

		[ 'focus', 'blur', 'change' ].forEach( function( eventName ) {
			documentOn(
				eventName,
				selector,
				function( event ) {
					checkFloatLabel( event.target );
				},
				true
			);
		} );

		const runOnLoad = function( firstLoad ) {
			if ( firstLoad && document.activeElement && [ 'INPUT', 'SELECT', 'TEXTAREA' ].includes( document.activeElement.tagName ) ) {
				checkFloatLabel( document.activeElement );
			} else if ( firstLoad ) {
				document.querySelectorAll( '.frm_inside_container' ).forEach(
					function( container ) {
						const input = container.querySelector( 'input, select, textarea' );
						if ( input && '' !== input.value ) {
							checkFloatLabel( input );
						}
					}
				);
			}

			checkDropdownLabel();
			calcProductsTotal();
		};

		runOnLoad( true );

		onEvent( document, 'frmPageChanged', () => runOnLoad() );

		document.addEventListener( 'frm_after_start_over', function( event ) {
			runOnLoad();
		} );
	}

	function shouldUpdateValidityMessage( target ) {
		if ( 'INPUT' !== target.nodeName ) {
			return false;
		}

		if ( ! target.dataset.invmsg ) {
			return false;
		}

		if ( 'text' !== target.getAttribute( 'type' ) ) {
			return false;
		}

		if ( target.classList.contains( 'frm_verify' ) ) {
			return false;
		}

		return true;
	}

	function maybeClearCustomValidityMessage( event, field ) {
		let key;
		let isInvalid = false;

		if ( ! shouldUpdateValidityMessage( field ) ) {
			return;
		}

		for ( key in field.validity ) {
			if ( 'customError' === key ) {
				continue;
			}
			if ( 'valid' !== key && field.validity[ key ] === true ) {
				isInvalid = true;
				break;
			}
		}

		if ( ! isInvalid ) {
			field.setCustomValidity( '' );
		}
	}

	/**
	 * Line up inline submit buttons with the inputs in the same row, then keep them lined up.
	 *
	 * @since 7.1
	 *
	 * @return {void}
	 */
	function initInlineSubmitAlignment() {
		let frameRequested = false;
		const scheduleAlignment = function() {
			if ( frameRequested ) {
				return;
			}
			frameRequested = true;
			window.requestAnimationFrame( function() {
				frameRequested = false;
				alignInlineSubmitButtons();
			} );
		};

		alignInlineSubmitButtons();
		window.addEventListener( 'load', scheduleAlignment );
		window.addEventListener( 'resize', scheduleAlignment );
		// Observe field sizes as well as the viewport, including forms revealed in popups.
		const observed = new Set();
		const resizeObserver = new ResizeObserver( scheduleAlignment );
		const observeFields = () => {
			for ( const element of observed ) {
				if ( ! element.isConnected ) {
					resizeObserver.unobserve( element );
					observed.delete( element );
				}
			}
			document.querySelectorAll( '.frm_inline_form .frm_fields_container > *' ).forEach( element => {
				if ( ! observed.has( element ) ) {
					observed.add( element );
					resizeObserver.observe( element );
				}
			} );
			scheduleAlignment();
		};

		observeFields();
		// AJAX validation and pagination replace nodes. Newly inserted forms need observers too.
		// Other DOM changes on the page, like a ticker or chat widget, are skipped without querying the document.
		const mutationObserver = new MutationObserver( mutations => {
			if ( mutations.some( mutation => isInlineFormMutation( mutation, observed ) ) ) {
				observeFields();
			}
		} );
		mutationObserver.observe( document.body, { childList: true, subtree: true } );

		if ( document.fonts?.ready ) {
			document.fonts.ready.then( scheduleAlignment );
		}
	}

	/**
	 * Check if a DOM change could add, remove, or move fields in an inline form.
	 *
	 * @since 7.1
	 *
	 * @param {MutationRecord} mutation The DOM change.
	 * @param {Set<Element>}   observed The fields that are watched for size changes.
	 * @return {boolean} True when the inline form fields need to be checked again.
	 */
	function isInlineFormMutation( mutation, observed ) {
		if ( mutation.target.closest?.( '.frm_inline_form' ) ) {
			return true;
		}

		for ( const node of mutation.addedNodes ) {
			if ( node.nodeType === Node.ELEMENT_NODE && ( node.matches( '.frm_inline_form' ) || node.querySelector( '.frm_inline_form' ) ) ) {
				return true;
			}
		}

		// A removed form leaves detached fields behind that should stop being observed.
		if ( mutation.removedNodes.length ) {
			for ( const element of observed ) {
				if ( ! element.isConnected ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The ::before spacer above an inline submit button copies the label size from the form style.
	 * A theme that restyles labels (for example `label { line-height: 1 }`) makes the real label
	 * taller or shorter than the spacer, so measure the difference and correct the spacer with it.
	 *
	 * @since 7.1
	 *
	 * @return {void}
	 */
	function alignInlineSubmitButtons() {
		document.querySelectorAll( '.with_frm_style.frm_inline_top .frm_fields_container > .frm_submit, .with_frm_style .frm_fields_container > .frm_submit.frm_inline_submit' ).forEach( alignInlineSubmitButton );
	}

	/**
	 * @since 7.1
	 *
	 * @param {HTMLElement} submitContainer The .frm_submit element.
	 * @return {void}
	 */
	function alignInlineSubmitButton( submitContainer ) {
		submitContainer.style.removeProperty( '--frm-inline-submit-offset' );

		const input = getInlineSubmitRowInput( submitContainer );

		if ( ! input ) {
			return;
		}

		// Previous and Submit can wrap onto two rows in a narrow cell, so line up the top row.
		const buttonTops = Array.from( submitContainer.children )
			.filter( child => child.matches( 'button, input[type="submit"], input[type="button"], .frm_prev_page' ) && child.getClientRects().length )
			.map( child => child.getBoundingClientRect().top );

		if ( ! buttonTops.length ) {
			return;
		}

		const offset = Math.round( ( input.getBoundingClientRect().top - Math.min( ...buttonTops ) ) * 100 ) / 100;

		if ( Math.abs( offset ) >= 0.5 ) {
			submitContainer.style.setProperty( '--frm-inline-submit-offset', `${ offset }px` );
		}
	}

	/**
	 * Get the input closest to the submit button when it sits in the same row as the button.
	 *
	 * @since 7.1
	 *
	 * @param {HTMLElement} submitContainer The .frm_submit element.
	 * @return {HTMLElement|null} The input, or null when the closest field is on another row.
	 */
	function getInlineSubmitRowInput( submitContainer ) {
		const submitTop = submitContainer.getBoundingClientRect().top;
		let sibling = submitContainer.previousElementSibling;

		while ( sibling ) {
			if ( sibling.classList.contains( 'frm_form_field' ) && sibling.getClientRects().length ) {
				const input = sibling.querySelector( 'input:not([type="hidden"]), select, textarea' );

				if ( input && input.getClientRects().length ) {
					// Fields wrap onto their own row on narrow screens, and then there is nothing to line up with.
					return Math.abs( sibling.getBoundingClientRect().top - submitTop ) < 1 ? input : null;
				}
			}
			sibling = sibling.previousElementSibling;
		}

		return null;
	}

	function maybeShowNewTabFallbackMessage() {
		if ( ! window.frmShowNewTabFallback ) {
			return;
		}

		const messageEl = document.querySelector( `#frm_form_${ frmShowNewTabFallback.formId }_container .frm_message` );
		if ( ! messageEl ) {
			return;
		}

		messageEl.insertAdjacentHTML( 'beforeend', ` ${ frmShowNewTabFallback.message }` );
	}

	function setCustomValidityMessage() {
		const forms = document.getElementsByClassName( 'frm-show-form' );
		const { length } = forms;

		for ( let index = 0; index < length; ++index ) {
			forms[ index ].addEventListener(
				'invalid',
				function( event ) {
					const { target } = event;

					if ( shouldUpdateValidityMessage( target ) ) {
						target.setCustomValidity( target.dataset.invmsg );
					}
				},
				true
			);
		}
	}

	function enableSubmitButtonOnBackButtonPress() {
		window.addEventListener( 'pageshow', function( event ) {
			if ( event.persisted ) {
				document.querySelectorAll( '.frm_loading_form, .frm_loading_prev' ).forEach(
					function( form ) {
						enableSubmitButton( form );
					}
				);
				removeSubmitLoading();
			}
		} );
	}

	/**
	 * Destroys the formidable generated global hcaptcha object since it wouldn't otherwise render.
	 */
	function destroyhCaptcha() {
		if ( ! ( 'hcaptcha' in window ) || ! document.querySelector( '.frm-show-form .h-captcha' ) ) {
			return;
		}
		window.hcaptcha = null;
	}

	/**
	 * @since 6.16.3
	 *
	 * @return {string} Unique key, used for duplicate checks.
	 */
	function getUniqueKey() {
		const uniqueKey = Array.from( window.crypto.getRandomValues( new Uint8Array( 8 ) ) )
			.map( b => b.toString( 16 ).padStart( 2, '0' ) )
			.join( '' );
		const timestamp = Date.now().toString( 16 );
		return `${ uniqueKey }-${ timestamp }`;
	}

	/**
	 * Animates the scroll position of the document.
	 *
	 * @since 6.20
	 *
	 * @param {number} start
	 * @param {number} end
	 * @param {number} duration
	 * @return {void}
	 */
	function animateScroll( start, end, duration ) {
		if ( ! ( 'performance' in window ) || ! ( 'requestAnimationFrame' in window ) ) {
			document.documentElement.scrollTop = end;
			return;
		}

		const startTime = performance.now();
		const step = currentTime => {
			const progress = Math.min( ( currentTime - startTime ) / duration, 1 );
			document.documentElement.scrollTop = start + ( ( end - start ) * progress );
			if ( progress < 1 ) {
				requestAnimationFrame( step );
			}
		};
		requestAnimationFrame( step );
	}

	/**
	 * Make sure that the captcha label for a reCAPTCHA or Turnstile field matches the response input ID.
	 * This is determined dynamically, so we check for the ID after the input is rendered.
	 * hCaptcha is handled separately, in the frmCaptcha function as it is not rendered explicitly.
	 *
	 * @since 6.25.1
	 *
	 * @param {HTMLElement} captcha
	 * @return {void}
	 */
	function maybeFixCaptchaLabel( captcha ) {
		const form = captcha.closest( 'form' );
		if ( ! form ) {
			return;
		}

		const label = form.querySelector( 'label[for="g-recaptcha-response"], label[for="cf-turnstile-response"]' );
		const captchaResponse = form.querySelector( '[name="g-recaptcha-response"], [name="cf-turnstile-response"]' );

		if ( label && captchaResponse ) {
			label.htmlFor = captchaResponse.id;
		}
	}

	/**
	 * Check to make sure the quantity field value is within the min and max values.
	 *
	 * @param {HTMLElement} input
	 * @return {number} The quantity value.
	 */
	function checkQuantityFieldMinMax( input ) {
		if ( '' === input.value ) {
			// Leave the value if it is empty.
			return 0;
		}

		const val = parseFloat( input.value ? input.value.trim() : 0 );
		if ( isNaN( val ) ) {
			return 0;
		}

		let max = input.hasAttribute( 'max' ) ? parseFloat( input.getAttribute( 'max' ) ) : 0;
		let min = input.hasAttribute( 'min' ) ? parseFloat( input.getAttribute( 'min' ) ) : 0;

		max = isNaN( max ) ? 0 : max;
		min = isNaN( min ) ? 0 : Math.max( 0, min );

		if ( val < min ) {
			input.value = min;
			return min;
		}

		if ( 0 !== max && val > max ) {
			input.value = max;
			return max;
		}

		return val;
	}

	function triggerChange( input, fieldKey ) {
		if ( fieldKey === undefined ) {
			fieldKey = 'dependent';
		}

		triggerEvent( input, 'change', [], {
			selfTriggered: true,
			frmTriggered: fieldKey
		} );
	}

	/**
	 * Recalculate the total price when a product field changes.
	 *
	 * Check dropdowns directly to avoid evaluating a delegated `:has` selector against every event ancestor.
	 * See https://github.com/Strategy11/formidable-pro/issues/3447.
	 *
	 * @since 7.2
	 *
	 * @param {Event} e The change event.
	 * @return {void}
	 */
	function onProductFieldChange( e ) {
		if ( 'SELECT' === this.tagName && ! this.querySelector( '[data-frmprice]' ) ) {
			return;
		}

		calcProductsTotal.call( this, e );
	}

	/**
	 * Calculates the total price.
	 *
	 * @param {Event|undefined} e The event object.
	 * @return {void}
	 */
	function calcProductsTotal( e ) {
		if ( 'object' === typeof frmProForm ) {
			// Pro is installed, use the Pro JS.
			return;
		}

		if ( typeof __FRMCURR === 'undefined' ) {
			return;
		}

		const totalFields = document.querySelectorAll( '[data-frmtotal]' );
		if ( ! totalFields.length ) {
			return;
		}

		const formTotals = [];

		totalFields.forEach( totalField => {
			let total = 0;
			const form = totalField.closest( 'form' );

			if ( ! form ) {
				return;
			}

			const formId = form.querySelector( 'input[name="form_id"]' ).value;
			const currency = getCurrency( formId );

			if ( undefined !== formTotals[ formId ] ) {
				total = formTotals[ formId ];
			} else {
				form.querySelectorAll( 'input[data-frmprice],select:has([data-frmprice])' ).forEach( function( input ) {
					let quantity = 0;
					let price = 0;
					const isSingle = 'hidden' === input.type;

					if ( input.tagName === 'SELECT' ) {
						if ( input.selectedIndex !== -1 ) {
							price = input.options[ input.selectedIndex ].getAttribute( 'data-frmprice' );
						}
					} else {
						if ( ! isSingle && ! input.matches( ':checked' ) ) {
							return;
						}
						price = input.getAttribute( 'data-frmprice' );
					}

					if ( ! price ) {
						price = 0;
					} else {
						price = preparePrice( price, currency );
						quantity = getQuantity( input );
						price = parseFloat( quantity ) * parseFloat( price );
					}

					if ( 'true' === input.getAttribute( 'data-frmdiscount' ) ) {
						price = price * -1;
					}

					total += price;
				} );

				formTotals[ formId ] = total;
			}

			total = isNaN( total ) ? 0 : total;

			// Set a decimal separator for currency if no default for it
			currency.decimal_separator = currency.decimal_separator.trim(); // first remove unnecessary space(s)
			if ( ! currency.decimal_separator.length ) {
				currency.decimal_separator = '.';
			}

			totalField.value = roundTotal( total, currency );
			total = normalizeTotal( total, currency );

			// because of e.g. fields that might be using this field for calculations
			triggerChange( totalField );

			total = formatCurrency( total, currency );
			const formatted = totalField.previousElementSibling;
			if ( formatted?.matches( '.frm_total_formatted' ) ) {
				// Use innerHTML so that currency symbols like Euros can render and not their encoded string value.
				formatted.innerHTML = total;
				return;
			}

			const formattedEls = totalField.closest( '.frm_form_field' ).querySelectorAll( '.frm_total_formatted' );
			formattedEls.forEach( formattedEl => {
				// Use innerHTML so that currency symbols like Euros can render and not their encoded string value.
				formattedEl.innerHTML = total;
			} );
		} );
	}

	/**
	 * Round total and maybe add trailing zeros so formatCurrency has a proper format to work with.
	 *
	 * @param {number} total    The total amount to normalize.
	 * @param {Object} currency The currency object containing decimal information.
	 * @return {string}         The normalized total amount.
	 */
	function normalizeTotal( total, currency ) {
		const isLargeTotal = total > Number.MAX_SAFE_INTEGER;

		total = roundTotal( total, currency );

		return maybeAddTrailingZeroToPrice( total, currency, isLargeTotal );
	}

	function roundTotal( total, currency ) {
		const isLargeTotal = total > Number.MAX_SAFE_INTEGER;

		if ( ! isLargeTotal ) {
			const { decimals } = currency;
			total = decimals > 0 ? round10( total, decimals ) : Math.ceil( total );
		}

		return total;
	}

	function round10( value, decimals ) {
		return Number( `${ Math.round( `${ value }e${ decimals }` ) }e-${ decimals }` );
	}

	/**
	 * Format a numeric value according to the specified currency format settings.
	 *
	 * @param {string} total    The numeric value to format.
	 * @param {Object} currency The currency formatting configuration.
	 * @return {string}         The formatted currency string.
	 */
	function formatCurrency( total, currency ) {
		total = maybeAddTrailingZeroToPrice( total, currency );
		if ( total.length && ( total[ total.length - 1 ] === '.' || total[ total.length - 1 ] === currency.decimal_separator ) ) {
			total = total.substr( 0, total.length - 1 );
		}

		total = maybeRemoveTrailingZerosFromPrice( total, currency );
		total = addThousands( total, currency );

		const leftSymbol = currency.symbol_left ? ( currency.symbol_left + currency.symbol_padding ) : '';
		const rightSymbol = currency.symbol_right ? ( currency.symbol_padding + currency.symbol_right ) : '';

		return `${ leftSymbol }${ total }${ rightSymbol }`;
	}

	/**
	 * Gets currency from form id.
	 *
	 * @param {number} formId Form ID.
	 * @return {Object}       Currency object.
	 */
	function getCurrency( formId ) {
		if ( undefined !== window.__FRMCURR && undefined !== window.__FRMCURR[ formId ] ) {
			return window.__FRMCURR[ formId ];
		}

		return {
			symbol_left: '$',
			symbol_right: '',
			symbol_padding: '',
			thousand_separator: ',',
			decimal_separator: '.',
			decimals: 2,
		};
	}

	/**
	 * Gets quantity.
	 *
	 * @param {HTMLElement} field The field element.
	 * @return {number} The quantity.
	 */
	function getQuantity( field ) {
		const fieldID = frmFrontForm.getFieldId( field, false );
		if ( ! fieldID ) {
			return 0;
		}

		const quantityField = getQuantityField( field, fieldID );
		if ( ! quantityField ) {
			// If there is no quantity field, assume 1.
			return 1;
		}

		return checkQuantityFieldMinMax( quantityField );
	}

	/**
	 * Gets quantity field.
	 *
	 * @param {HTMLElement} element The element.
	 * @param {number}      fieldID The field ID.
	 * @return {HTMLElement|null} The quantity field.
	 */
	function getQuantityField( element, fieldID ) {
		const quantityFields = element.closest( 'form' ).querySelectorAll( '[data-frmproduct]' );
		if ( ! quantityFields.length ) {
			return null;
		}

		fieldID = fieldID.toString();

		return Array.from( quantityFields ).find( element => {
			let ids;

			ids = JSON.parse( element.getAttribute( 'data-frmproduct' ).trim() );
			if ( '' === ids ) {
				return false;
			}

			// Convert to array if necessary because of existing fields that are already using single product fields.
			ids = 'string' === typeof ids ? [ ids ] : ids;
			return ids.includes( fieldID );
		} );
	}

	/**
	 * Prepare a price for calculation.
	 *
	 * @param {number|string} price    The price to prepare.
	 * @param {Object}        currency The currency object containing decimal information.
	 * @return {string}                The prepared price.
	 */
	function preparePrice( price, currency ) {
		if ( ! price ) {
			return 0;
		}
		price = `${ price }`; // convert to string just to be sure

		const regex = getRegexForPrice( currency );

		const matches = price.match( regex );
		if ( null === matches ) {
			return 0;
		}

		price = matches.length ? matches[ matches.length - 1 ] : 0;
		price = price.trim();

		// Fix issues with parsing Fr.15.00. The regex catches .15.00.
		// This checks for the leading decimal and removes it.
		if ( currency.decimal_separator === '.' && 3 === price.split( '.' ).length && price[ 0 ] === '.' ) {
			price = price.substr( 1 );
		}

		if ( price ) {
			price = maybeUseDecimal( price, currency );
			price = price.split( currency.thousand_separator ).join( '' ).replace( currency.decimal_separator, '.' );
		}

		return price;
	}

	/**
	 * @param {Object} currency The currency object.
	 * @return {RegExp} The regular expression object.
	 */
	function getRegexForPrice( currency ) {
		let regexString = '[0-9,.';

		if ( currency.thousand_separator !== '.' && currency.thousand_separator !== ',' ) {
			regexString += currency.thousand_separator;
		}
		if ( currency.decimal_separator !== '.' && currency.decimal_separator !== ',' ) {
			regexString += currency.decimal_separator;
		}

		regexString += ']*\\.?\\,?[0-9]+';

		return new RegExp( regexString, 'g' );
	}

	/**
	 * Maybe replace the decimal separator with the currency's decimal separator.
	 *
	 * @param {string} price    The price string.
	 * @param {Object} currency The currency object.
	 * @return {string}         The modified price string.
	 */
	function maybeUseDecimal( price, currency ) {
		let usedForDecimal;
		let priceParts;
		if ( '.' === currency.thousand_separator ) {
			priceParts = price.split( '.' );
			usedForDecimal = 2 === priceParts.length && 2 === priceParts[ 1 ].length;
			if ( usedForDecimal ) {
				price = price.replace( '.', currency.decimal_separator );
			}
		}
		return price;
	}

	/**
	 * Add trailing zeros to a price if necessary and replace the decimal separator.
	 *
	 * @param {number|string} price         The price to format.
	 * @param {Object}        currency      The currency object containing the decimal separator.
	 * @param {boolean}       [force=false] Whether to force processing even if the price is not a number.
	 * @return {string}                     The formatted price string.
	 */
	function maybeAddTrailingZeroToPrice( price, currency, force = false ) {
		if ( 'number' !== typeof price && ! force ) {
			return price;
		}

		price = String( price ); // first convert to string
		const pos = price.indexOf( '.' );

		if ( pos === -1 ) {
			price = `${ price }.`;

			for ( let n = 0; n < currency.decimals; ++n ) {
				price += '0';
			}
		} else {
			const decimalsString = price.substring( pos + 1 );
			if ( decimalsString.length < currency.decimals ) {
				if ( decimalsString.length < 2 ) {
					price += '0';
				}

				for ( let n = 2; n < currency.decimals; ++n ) {
					price += '0';
				}
			}
		}

		return price.replace( '.', currency.decimal_separator );
	}

	/**
	 * Format a numeric string by adding thousand separators.
	 *
	 * @param {string|number} price                      The numeric value to format.
	 * @param {Object}        options                    Formatting options.
	 * @param {string}        options.decimal_separator  Character used as decimal separator.
	 * @param {string}        options.thousand_separator Character used as thousand separator.
	 *
	 * @return {string} The price string with thousand separators.
	 */
	function addThousands( price, options ) {
		const split = options.decimal_separator === ''
			? [ price.toString() ]
			: price.split( options.decimal_separator );

		if ( options.thousand_separator ) {
			// eslint-disable-next-line sonarjs/super-linear-regex -- regex kept as-is, not refactored
			split[ 0 ] = split[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, options.thousand_separator );
		}

		return split.join( options.decimal_separator );
	}

	/**
	 * Maybe remove trailing zeros from a price string.
	 *
	 * @param {string} price    The price string.
	 * @param {Object} currency The currency data.
	 *
	 * @return {string} The price string with trailing zeros removed.
	 */
	function maybeRemoveTrailingZerosFromPrice( price, currency ) {
		const split = price.split( currency.decimal_separator );
		if ( 2 !== split.length || split[ 1 ].length <= currency.decimals ) {
			return price;
		}
		if ( 0 === currency.decimals ) {
			return split[ 0 ];
		}
		return `${ split[ 0 ] }${ currency.decimal_separator }${ split[ 1 ].substr( 0, currency.decimals ) }`;
	}

	return {
		init() {
			offEvent( document, 'submit.formidable', '.frm-show-form' );
			onEvent( document, 'submit.formidable', '.frm-show-form', frmFrontForm.submitForm );

			onEvent( document, 'change', '.frm-show-form input[name^="item_meta"], .frm-show-form select[name^="item_meta"], .frm-show-form textarea[name^="item_meta"]', frmFrontForm.fieldValueChanged );

			onEvent( document, 'change', '.frm_verify[id^=field_]', onHoneypotFieldChange );

			document.addEventListener( 'mousedown', onSubmitMouseDown, true );

			onEvent( document, 'click', 'a[data-frmconfirm]', confirmClick );

			checkForErrorsAndMaybeSetFocus();

			// Focus on the first sub field when clicking to the primary label of combo field.
			changeFocusWhenClickComboFieldLabel();

			// Move focus into the field when an error summary link is clicked.
			documentOn( 'click', '.frm_error_link', focusFieldFromErrorLink );

			initFloatingLabels();
			initInlineSubmitAlignment();
			maybeShowNewTabFallbackMessage();

			onEvent( document, 'frmAfterAddRow', setCustomValidityMessage );
			setCustomValidityMessage();
			onEvent( document, 'frmFieldChanged', maybeClearCustomValidityMessage );

			setSelectPlaceholderColor();

			// Elementor popup show event. Fix Elementor Popup && FF Captcha field conflicts
			onEvent( document, 'elementor/popup/show', frmRecaptcha );

			enableSubmitButtonOnBackButtonPress();
			onEvent( document, 'frmPageChanged', destroyhCaptcha );

			onEvent( document, 'frmAfterAddRow frmAfterRemoveRow', calcProductsTotal );
			onEvent( document, 'change', '[type="checkbox"][data-frmprice],[type="radio"][data-frmprice],[type="hidden"][data-frmprice],select', onProductFieldChange );
			onEvent( document, 'keyup change', '[data-frmproduct],[type="text"][data-frmprice]', calcProductsTotal );
			calcProductsTotal();
		},

		getFieldId,

		/**
		 * Render a captcha field.
		 *
		 * @param {HTMLElement} captcha
		 * @param {string}      captchaSelector
		 * @return {void}
		 */
		renderCaptcha( captcha, captchaSelector ) {
			const rendered = captcha.getAttribute( 'data-rid' ) !== null;
			if ( rendered ) {
				return;
			}

			const size = captcha.getAttribute( 'data-size' );
			const params = {
				sitekey: captcha.getAttribute( 'data-sitekey' ),
				size,
				theme: captcha.getAttribute( 'data-theme' )
			};

			if ( size === 'invisible' ) {
				const formID = captcha.closest( 'form' )?.querySelector( 'input[name="form_id"]' )?.value;

				const captchaLabel = captcha.closest( '.frm_form_field' )?.querySelector( '.frm_primary_label' );
				if ( captchaLabel ) {
					captchaLabel.style.display = 'none';
				}

				params.callback = function( token ) {
					frmFrontForm.afterRecaptcha( token, formID );
				};
			}

			const activeCaptcha = getSelectedCaptcha( captchaSelector );
			const captchaContainer = typeof turnstile !== 'undefined' && turnstile === activeCaptcha ? `#${ captcha.id }` : captcha.id;
			const captchaID = activeCaptcha.render( captchaContainer, params );

			captcha.setAttribute( 'data-rid', captchaID );

			maybeFixCaptchaLabel( captcha );
		},

		afterSingleRecaptcha() {
			const recaptcha = document.querySelector( '.frm-show-form .g-recaptcha' );
			const object = recaptcha ? recaptcha.closest( 'form' ) : null;
			frmFrontForm.submitFormNow( object );
		},

		afterRecaptcha( _, formID ) {
			const object = document.querySelector( `#frm_form_${ formID }_container form` );
			frmFrontForm.submitFormNow( object );
		},

		submitForm( e ) {
			frmFrontForm.submitFormManual( e, this );
		},

		/**
		 * @param {Event}       e
		 * @param {HTMLElement} object The form object that is being submitted.
		 * @return {void}
		 */
		submitFormManual( e, object ) {
			if ( document.body.classList.contains( 'wp-admin' ) && ! object.closest( '.frmapi-form' ) ) {
				return;
			}

			e.preventDefault();

			if ( typeof frmProForm !== 'undefined' && typeof frmProForm.submitAllowed === 'function' && ! frmProForm.submitAllowed( object ) ) {
				return;
			}

			const errors = frmFrontForm.validateFormSubmit( object );
			if ( Object.keys( errors ).length !== 0 ) {
				return;
			}

			const invisibleRecaptcha = hasInvisibleRecaptcha( object );

			if ( invisibleRecaptcha ) {
				showLoadingIndicator( object );
				executeInvisibleRecaptcha( invisibleRecaptcha );
			} else {
				showSubmitLoading( object );

				frmFrontForm.submitFormNow( object );
			}
		},

		submitFormNow( object ) {
			let hasFileFields;
			let antispamInput;
			const classList = object.className.trim().split( /\s+/gi );

			if ( object.hasAttribute( 'data-token' ) && null === object.querySelector( '[name="antispam_token"]' ) ) {
				// include the antispam token on form submit.
				antispamInput = document.createElement( 'input' );
				antispamInput.type = 'hidden';
				antispamInput.name = 'antispam_token';
				antispamInput.value = object.getAttribute( 'data-token' );
				object.append( antispamInput );
			}

			// Add a unique ID, used for duplicate checks.
			const uniqueIDInput = document.createElement( 'input' );
			uniqueIDInput.type = 'hidden';
			uniqueIDInput.name = 'unique_id';
			uniqueIDInput.value = getUniqueKey();
			object.append( uniqueIDInput );

			if ( classList.includes( 'frm_ajax_submit' ) ) {
				const fileInputs = object.querySelectorAll( 'input[type="file"]' );
				hasFileFields = Array.from( fileInputs ).filter( input => input.value ).length;
				if ( hasFileFields < 1 ) {
					const actionInput = object.querySelector( 'input[name="frm_action"]' );
					const action = actionInput ? actionInput.value : '';
					frmFrontForm.checkFormErrors( object, action );
				} else {
					object.submit();
				}
			} else {
				object.submit();
			}
		},

		/**
		 * @param {HTMLElement|Object} object Form object. This might be a jQuery object.
		 *
		 * @return {Array} List of errors.
		 */
		validateFormSubmit( object ) {
			const form = getElement( object );
			if ( typeof tinyMCE !== 'undefined' && form?.querySelector( '.wp-editor-wrap' ) ) {
				tinyMCE.triggerSave();
			}

			jsErrors = [];

			if ( shouldJSValidate( object ) ) {
				frmFrontForm.getAjaxFormErrors( object );

				if ( Object.keys( jsErrors ).length ) {
					frmFrontForm.addAjaxFormErrors( object );
				}
			}

			return jsErrors;
		},

		/**
		 * @param {HTMLElement|Object} object Form object. This might be a jQuery object.
		 * @return {Array} List of errors.
		 */
		getAjaxFormErrors( object ) {
			let customErrors;
			let key;
			const form = getElement( object );

			jsErrors = validateForm( object );
			if ( typeof frmThemeOverride_jsErrors === 'function' ) { // eslint-disable-line camelcase
				const actionInput = form ? form.querySelector( 'input[name="frm_action"]' ) : null;
				const action = actionInput ? actionInput.value : '';
				customErrors = frmThemeOverride_jsErrors( action, object );
				if ( Object.keys( customErrors ).length ) {
					for ( key of Object.keys( customErrors ) ) {
						jsErrors[ key ] = customErrors[ key ];
					}
				}
			}

			triggerCustomEvent( document, 'frm_get_ajax_form_errors', {
				formEl: object,
				errors: jsErrors
			} );

			return jsErrors;
		},

		/**
		 * @param {HTMLElement|Object} object Form object. This might be a jQuery object.
		 * @return {void}
		 */
		addAjaxFormErrors( object ) {
			let key;
			const form = getElement( object );
			removeAllErrors();

			for ( key of Object.keys( jsErrors ) ) {
				const fieldCont = form ? getFieldContainerForErrorKey( form, key ) : null;

				if ( fieldCont ) {
					addFieldError( fieldCont, key, jsErrors );
				} else {
					// we are unable to show the error, so remove it
					delete jsErrors[ key ];
				}
			}

			scrollToFirstField( object );
			checkForErrorsAndMaybeSetFocus();
		},

		checkFormErrors: getFormErrors,
		checkRequiredField,
		showSubmitLoading,
		removeSubmitLoading,

		scrollToID( id ) {
			frmFrontForm.scrollMsg( document.getElementById( id ), false );
		},

		/**
		 * Focus an element and scroll to it when it is out of view.
		 *
		 * @param {string|number|HTMLElement|jQuery} id      A field id when object is a form, a form id when object is undefined, or the element to scroll to.
		 * @param {HTMLElement|jQuery|false}         object  The form to find the field in. Undefined to scroll to the form container.
		 * @param {boolean|undefined}                animate True to animate the scroll.
		 * @return {false|undefined} False when the page scrolled.
		 */
		scrollMsg( id, object, animate ) {
			let newPos;
			let screenTop;
			let screenBottom;
			let scrollElement;
			let focusTarget;

			if ( object === undefined ) {
				scrollElement = document.getElementById( `frm_form_${ id }_container` );
				if ( ! scrollElement ) {
					return;
				}
			} else if ( typeof id === 'string' ) {
				const formEl = getElement( object );
				scrollElement = formEl ? formEl.querySelector( `#frm_field_${ id }_container` ) : null;
			} else {
				// This may be a jQuery object from an add-on.
				scrollElement = getElement( id );
				focusTarget = id;
			}

			if ( ! scrollElement ) {
				return;
			}

			if (
				! scrollElement.hasAttribute( 'data-frm-error-summary' ) ||
				getErrorConfigForForm( scrollElement.closest( '.frm-show-form' ) ).focusErrorSummary
			) {
				triggerEvent( focusTarget || scrollElement, 'focus' );
			}
			newPos = getOffsetTop( scrollElement );
			if ( ! newPos || frm_js.offset === '-1' ) {
				return;
			}
			newPos = newPos - frm_js.offset;

			const docMarginTop = getComputedStyle( document.documentElement ).marginTop;
			const bodyMarginTop = getComputedStyle( document.body ).marginTop;
			if ( docMarginTop || bodyMarginTop ) {
				newPos = newPos - parseInt( docMarginTop ) - parseInt( bodyMarginTop );
			}

			if ( newPos && window.innerHeight ) {
				screenTop = document.documentElement.scrollTop || document.body.scrollTop;
				screenBottom = screenTop + window.innerHeight;

				if ( newPos > screenBottom || newPos < screenTop ) {
					// Not in view
					if ( animate === undefined ) {
						document.documentElement.scrollTop = newPos;
					} else {
						animateScroll( screenTop, newPos, 500 );
					}
					return false;
				}
			}
		},

		fieldValueChanged( e ) {
			/*jshint validthis:true */

			const fieldId = frmFrontForm.getFieldId( this, false );
			if ( ! fieldId ) {
				return;
			}

			if ( e.frmTriggered && e.frmTriggered == fieldId ) {
				return;
			}

			triggerEvent( document, 'frmFieldChanged', [ this, fieldId, e ] );

			if ( e.selfTriggered !== true ) {
				maybeValidateChange( this );
			}
		},

		escapeHtml( text ) {
			console.warn( 'DEPRECATED: function frmFrontForm.escapeHtml in v6.17' );
			return text
				.replace( /&/g, '&amp;' )
				.replace( /</g, '&lt;' )
				.replace( />/g, '&gt;' )
				.replace( /"/g, '&quot;' )
				.replace( /'/g, '&#039;' );
		},

		triggerCustomEvent,
		documentOn,

		// jQuery replacements. Add-ons can use these to stop depending on jQuery.
		getElement,
		getElements,
		on: onEvent,
		off: offEvent,
		trigger: triggerEvent,
		dispatchNativeEvent,
		setEventAdapter,
		ready: onReady,
		fadeIn,
		replaceWithHtml
	};
}

window.frmFrontForm = frmFrontFormJS();

window.frmFrontForm.ready( function() {
	frmFrontForm.init();
} );

function frmRecaptcha() {
	frmCaptcha( '.frm-g-recaptcha' );
}

function frmHcaptcha() {
	frmCaptcha( '.h-captcha' );
}

function frmTurnstile() {
	frmCaptcha( '.frm-cf-turnstile' );
}

function frmCaptcha( captchaSelector ) {
	if ( '.h-captcha' === captchaSelector ) {
		// hCaptcha is still rendered implicitly, so we only want to handle the label and exit early.
		// Match the hcaptcha labels to the hcaptcha response fields.
		const captchaLabels = document.querySelectorAll( 'label[for="h-captcha-response"]' );
		if ( captchaLabels.length ) {
			captchaLabels.forEach( label => {
				const captchaResponse = label.closest( 'form' )?.querySelector( '[name="h-captcha-response"]' );
				if ( captchaResponse ) {
					label.htmlFor = captchaResponse.id;
				}
			} );
		}
		return;
	}

	const captchas = document.querySelectorAll( captchaSelector );
	for ( const captcha of captchas ) {
		const closestForm = captcha.closest( 'form' );
		const formIsVisible = closestForm && closestForm.offsetParent !== null;
		if ( ! formIsVisible ) {
			// If the form is not visible, try again later in 400ms.
			// This fixes issues where the form fades visible on page load.
			// Or when the form is inside of a modal.
			const interval = setInterval(
				function() {
					if ( closestForm && closestForm.offsetParent !== null ) {
						frmFrontForm.renderCaptcha( captcha, captchaSelector );
						clearInterval( interval );
					}
				},
				400
			);
			continue;
		}
		frmFrontForm.renderCaptcha( captcha, captchaSelector );
	}
}

function getSelectedCaptcha( captchaSelector ) {
	if ( captchaSelector === '.frm-g-recaptcha' ) {
		return grecaptcha;
	}
	if ( document.querySelector( '.frm-cf-turnstile' ) ) {
		return turnstile;
	}
	return hcaptcha;
}

function frmAfterRecaptcha( token ) {
	frmFrontForm.afterSingleRecaptcha( token );
}
