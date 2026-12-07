/**
 * This script file handles style settings in the Lite plugin.
 * Pro-specific features are in the style-settings.js file in Pro.
 */
( function() {
	'use strict';

	if ( ! document.getElementById( 'frm_active_style_form' ) ) {
		return;
	}

	const { __, sprintf } = wp.i18n;
	const state = {
		showingSampleForm: document.getElementById( 'frm_active_style_form' ).classList.contains( 'frm_hidden' ), // boolean
		unsavedChanges: false, // boolean
		autoId: 0, // Number
		// Track the value of the selected style ID on page (on the list page).
		// This is tracked to determine if there are actually unsaved changes.
		// This way when you switch back to the initial value it doesn't count as a change.
		initialSelectedStyleValue: false // String|false
	};
	const { div, span, a, labelledTextInput, tag, svg, success } = frmDom;
	const { onClickPreventDefault } = frmDom.util;
	const { maybeCreateModal, footerButton } = frmDom.modal;
	const { doJsonPost } = frmDom.ajax;

	const isListPage = document.getElementsByClassName( 'frm-style-card' ).length > 0;
	if ( isListPage ) {
		initListPage();
	}

	/**
	 * Focus the visible control when a styler heading labels a hidden toggle or radio input.
	 * Radio headings focus the selected option without changing the setting.
	 *
	 * @since 7.0
	 *
	 * @return {void}
	 */
	function initLabelFocus() {
		document.getElementById( 'frm_style_sidebar' ).addEventListener( 'click', event => {
			const label = event.target.closest( 'label.frm-style-item-heading' );
			const input = label?.control;
			if ( ! input || input.disabled || ! [ 'radio', 'checkbox' ].includes( input.type ) ) {
				return;
			}

			let target;
			if ( 'checkbox' === input.type ) {
				target = input.parentElement.querySelector( '[role="switch"]' );
			} else {
				const component = input.closest( '.frm-radio-component' );
				const radio = component?.querySelector( 'input:checked' ) || input;
				const option = radio.nextElementSibling;
				target = option.querySelector( '[role="radio"]' ) || option;
				event.preventDefault();
			}

			target?.focus();
		} );
	}

	/**
	 * The "Quick Settings" swatches (Primary, Field Text, Field Border, Button Text) each summarize a single
	 * underlying setting, but have no name attribute of their own, so they can't be found and updated by the
	 * main reset loop in syncEditPageAfterResetAction(). This maps the setting key to that swatch's fixed id.
	 *
	 * @type {Object<string, string>}
	 */
	const QUICK_SETTINGS_SWATCH_IDS = {
		submit_bg_color: 'frm_style_qsettings_submit_bg_color',
		text_color: 'frm_style_qsettings_text_color',
		border_color: 'frm_style_qsettings_border_color',
		submit_text_color: 'frm_style_qsettings_submit_text_color'
	};

	initCommonEventListeners();
	initLabelFocus();
	initPreview();
	fixWpAuthModal();

	/**
	 * These are shared events for both the edit/list views like the sample form toggle.
	 * This includes preview events, but also the update button click event handling for both views.
	 *
	 * @return {void}
	 */
	function initCommonEventListeners() {
		document.addEventListener( 'click', handleCommonClickEvents );
		window.addEventListener( 'beforeunload', maybeConfirmExit );
		disablePreviewSubmitButtons();
	}

	/**
	 * Initialize common functions required for the preview in both the edit and list views.
	 *
	 * @return {void}
	 */
	function initPreview() {
		initFloatingLabels();
		fillMissingSignatureValidationFunction();
		setSelectPlaceholderColor();

		// Remove .wp-core-ui from the body so the preview can avoid it.
		// Then add it back where we want to use admin styles (the sidebar, otherwise inputs appear short).
		document.body.classList.remove( 'wp-core-ui' );
		document.getElementById( 'frm_style_sidebar' ).classList.add( 'wp-core-ui' );

		jQuery( document ).on( 'input change', 'input[data-frmrange]', initSliderPreview );

		initOptionLayoutPreview();
	}

	/**
	 * Sync the radio/checkbox option layout (alignment) style settings to the preview form in real time.
	 *
	 * The layout is applied to the front end through a container class, so changing the style setting
	 * does not re-render the preview form. This swaps the container class on preview fields that use the
	 * style setting. The styler preview marks those fields with .frm-default-option-align, so fields with
	 * their own alignment override are left untouched.
	 *
	 * @return {void}
	 */
	function initOptionLayoutPreview() {
		bindOptionLayoutSelect( document.getElementById( 'frm_radio_align' ), '.frm_radio' );
		bindOptionLayoutSelect( document.getElementById( 'frm_check_align' ), '.frm_checkbox' );
	}

	/**
	 * Listen for changes on an option layout style setting and update the preview to match.
	 *
	 * @param {HTMLSelectElement|null} select         The style setting dropdown.
	 * @param {string}                 optionSelector The single option selector ('.frm_radio' or '.frm_checkbox').
	 * @return {void}
	 */
	function bindOptionLayoutSelect( select, optionSelector ) {
		if ( ! select ) {
			return;
		}

		select.addEventListener( 'change', () => {
			updatePreviewOptionLayout( optionSelector, select.value );
		} );
	}

	/**
	 * Replace the alignment container class on preview fields that are using the style setting.
	 *
	 * @param {string} optionSelector The single option selector ('.frm_radio' or '.frm_checkbox').
	 * @param {string} newAlign       The newly selected style alignment value.
	 * @return {void}
	 */
	function updatePreviewOptionLayout( optionSelector, newAlign ) {
		const newClass = optionLayoutAlignToClass( newAlign );

		if ( ! newClass ) {
			return;
		}

		const activeForm = document.getElementById( 'frm_active_style_form' );
		if ( ! activeForm ) {
			return;
		}

		const alignClasses = [ 'vertical_radio', 'horizontal_radio', 'frm_two_col', 'frm_three_col', 'frm_four_col' ];
		const containers = new Set();

		activeForm.querySelectorAll( optionSelector ).forEach( option => {
			const container = option.closest( '.frm_form_field' );

			// Only fields using the style setting (no override) are marked in the styler preview.
			if ( container?.classList.contains( 'frm-default-option-align' ) ) {
				containers.add( container );
			}
		} );

		containers.forEach( container => {
			container.classList.remove( ...alignClasses );
			container.classList.add( newClass );
		} );
	}

	/**
	 * Map an option layout style value to its front-end container class.
	 *
	 * @param {string} align The style alignment value.
	 * @return {string} The matching container class.
	 */
	function optionLayoutAlignToClass( align ) {
		if ( 'inline' === align ) {
			return 'horizontal_radio';
		}

		if ( 'block' === align ) {
			return 'vertical_radio';
		}

		return align;
	}

	/**
	 * Initialize the slider functionality in the style preview.
	 *
	 * @param {HTMLElement} event
	 * @return {void}
	 */
	function initSliderPreview( event ) {
		const wrapper = event.target.closest( '.frm_range_container' );
		if ( null === wrapper ) {
			return;
		}
		wrapper.querySelector( '.frm_range_value' ).innerHTML = parseInt( this.value, 10 );
	}

	/**
	 * Add the wp-core-ui class to the #wp-auth-check-wrap element.
	 * As this style isn't included on the body for the styler, the close button on the auth modal wasn't getting styled properly.
	 *
	 * @return {void}
	 */
	function fixWpAuthModal() {
		const authWrap = document.getElementById( 'wp-auth-check-wrap' );
		if ( authWrap ) {
			authWrap.classList.add( 'wp-core-ui' );
		}
	}

	/**
	 * @return {void}
	 */
	function initListPage() {
		document.addEventListener( 'click', handleClickEventsForListPage );
		// The dropdown options are added on the first open, so there is no longer a filter from Pro to wait for here.
		addHamburgerMenusToCards();
		initDatepickerSample();

		const enableToggle = document.getElementById( 'frm_enable_styling' );
		const styleIdInput = getStyleIdInput();
		state.initialSelectedStyleValue = styleIdInput.value;

		enableToggle.addEventListener( 'change', handleEnableStylingToggleChange );

		syncPreviewFormLabelPositionsWithActiveStyle();
		initStyleCardPagination();
	}

	/**
	 * Update label position in preview on list page.
	 * On the edit page this is handled with the initPosClass function instead.
	 */
	function syncPreviewFormLabelPositionsWithActiveStyle() {
		const activeCard = getActiveCard();
		if ( activeCard ) {
			changeLabelPositionsInPreview( activeCard.dataset.labelPosition );
		}
	}

	/**
	 * Handle pagination click events.
	 *
	 * @return {void}
	 */
	function initStyleCardPagination() {
		document.querySelectorAll( '.frm-style-card-pagination' ).forEach(
			pagination => {
				const wrapper = pagination.closest( '.frm-style-card-wrapper' );
				const showAllAnchor = pagination.querySelector( '.frm-show-all-styles' );
				let showingAll = false;

				onClickPreventDefault(
					showAllAnchor,
					() => {
						showingAll = ! showingAll;

						if ( showingAll ) {
							wrapper.querySelectorAll( '.frm-style-card' ).forEach(
								card => card.classList.remove( 'frm_hidden' )
							);
							showAllAnchor.textContent = __( 'Show less', 'formidable' );
							return;
						}

						wrapper.querySelectorAll( '.frm-style-card:nth-child(3) ~ .frm-style-card' ).forEach(
							card => card.classList.add( 'frm_hidden' )
						);
						const hiddenCount = wrapper.querySelectorAll( '.frm-style-card.frm_hidden' ).length;
						/* translators: %d: The number of hidden items to show. */
						showAllAnchor.textContent = sprintf( __( 'Show all (%d)', 'formidable' ), hiddenCount );
					}
				);
			}
		);
	}

	/**
	 * @param {string} labelPosition
	 * @return {void} Changes the label position in the preview.
	 */
	function changeLabelPositionsInPreview( labelPosition ) {
		const input = tag( 'input' );
		input.value = labelPosition;
		setPosClass.bind( input )();
	}

	/**
	 * @return {HTMLElement} The active style card.
	 */
	function getActiveCard() {
		return document.querySelector( '.frm-active-style-card' );
	}

	/**
	 * When Formidable styling is disabled, the list of styles fades out.
	 * The style ID value associated with the selected style card gets cleared.
	 * This is because disabling styles is linked to the custom_style option as well.
	 *
	 * @param {Event} event
	 * @return {void}
	 */
	function handleEnableStylingToggleChange( event ) {
		const stylesEnabled = event.target.checked;

		document.querySelectorAll( '.frm-style-card-wrapper' ).forEach(
			cardWrapper => cardWrapper.classList.toggle( 'frm-styles-enabled', stylesEnabled )
		);

		if ( ! stylesEnabled ) {
			const styleIdInput = getStyleIdInput();
			styleIdInput.value = '0';
			trackListPageChange();
			toggleFormidableStylingInPreviewForms( false );
			return;
		}

		toggleFormidableStylingInPreviewForms( true );

		// Click the active card so the style id input properly syncs.
		// In Pro, templates use a templateKey attribute so we don't always want card.dataset.styleId
		// There is no need to call trackListPageChange as it happens in the click event.
		const card = document.querySelector( '.frm-active-style-card' );
		if ( card ) {
			card.click();
		}
	}

	/**
	 * Track unsaved changes on the list page.
	 * All settings on the list page are mapped to the value of the styleIdInput.
	 * We track the value on load with state.initialSelectedStyleValue.
	 * Only consider unsaved changes on the page when this variable is no longer set to the original value.
	 *
	 * @return {void}
	 */
	function trackListPageChange() {
		const styleIdInput = getStyleIdInput();
		state.unsavedChanges = styleIdInput.value !== state.initialSelectedStyleValue;
	}

	/**
	 * @param {boolean} on
	 * @return {void}
	 */
	function toggleFormidableStylingInPreviewForms( on ) {
		const preview = document.getElementById( 'frm_style_preview' );
		const activeCard = getActiveCard();

		let selector = '.frm_forms';
		if ( ! on ) {
			selector += '.with_frm_style';
		}

		preview.querySelectorAll( selector ).forEach(
			formParent => {
				formParent.classList.toggle( 'with_frm_style', on );
				formParent.classList.toggle( activeCard.dataset.classname, on );
			}
		);
	}

	/**
	 * @return {HTMLElement} The style ID input element.
	 */
	function getStyleIdInput() {
		return document.getElementById( 'frm_style_list_form' ).querySelector( '[name="style_id"]' );
	}

	/**
	 * @param {Event} event
	 * @return {void}
	 */
	function handleCommonClickEvents( event ) {
		const { target } = event;

		if ( 'frm_toggle_sample_form' === target.id || target.closest( '#frm_toggle_sample_form' ) ) {
			toggleSampleForm();
			return;
		}

		if ( 'frm_submit_side_top' === target.id || target.closest( '#frm_submit_side_top' ) || 'frm-style-advanced-settings-button' === target.id || target.closest( 'a#frm_style_back_to_quick_settings' ) ) {
			switchAdvancedSettingsFormAction( target );
			handleUpdateClick();
			return;
		}

		if ( target.classList.contains( 'frm-edit-style' ) || null !== target.closest( '.frm-edit-style' ) || 'frm_edit_style' === target.id ) {
			modifyStylerUrl( target );
		}
	}

	/**
	 * This function is used to update the form action when switching from the advanced settings and quick-settings.
	 *
	 * @param {Object} target The submit button event target
	 * @return {void}
	 */
	function switchAdvancedSettingsFormAction( target ) {
		const form = document.querySelector( '#frm_styling_form' );
		if ( ! form ) {
			return;
		}
		if ( target.closest( 'a#frm_style_back_to_quick_settings' ) ) {
			form.action = form.action.replace( '&section=advanced-settings', '' );
			return;
		}
		if ( 'frm-style-advanced-settings-button' === target.id ) {
			form.action += '&section=advanced-settings';
		}
	}

	/**
	 * @return {void}
	 */
	function disablePreviewSubmitButtons() {
		const preview = document.getElementById( 'frm_style_preview' );
		preview.querySelectorAll( 'form' ).forEach(
			form => form.addEventListener(
				'submit',
				/**
				 * Prevent form submit event.
				 *
				 * @param {Event} event
				 * @return {false} Prevents the default action and stops the event from bubbling.
				 */
				event => {
					event.preventDefault();
					event.stopPropagation();
					return false;
				}
			)
		);
	}

	/**
	 * @param {Event} event
	 * @return {void}
	 */
	function handleClickEventsForListPage( event ) {
		const { target } = event;

		if ( target.classList.contains( 'frm-style-card' ) || target.closest( '.frm-style-card' ) ) {
			handleStyleCardClick( event );
		}
	}

	/**
	 * When a style card is clicked, the preview is updated.
	 * If the Update button is clicked after selecting a style card, the active card will be saved as the target form's style.
	 *
	 * @param {Event} event
	 * @return {void}
	 */
	function handleStyleCardClick( event ) {
		const { target } = event;

		if ( target.closest( '.dropdown' ) ) {
			// Ignore the hamburger menu inside of the card.
			return;
		}

		const card = target.classList.contains( 'frm-style-card' ) ? target : target.closest( '.frm-style-card' );
		const cardIsLocked = card.classList.contains( 'frm-locked-style' );

		if ( cardIsLocked ) {
			maybeCreateStyleTemplateModal( card );
			return; // Exit early as we're not actually selecting a locked template for preview.
		}

		const previewArea = document.getElementById( 'frm_style_preview' );
		const activeCard = document.querySelector( '.frm-active-style-card' );
		const sampleForm = document.getElementById( 'frm_sample_form' ).querySelector( '.frm_forms' );
		const styleIdInput = getStyleIdInput();

		disableLabelTransitions();

		activeCard.classList.remove( 'frm-active-style-card' );
		card.classList.add( 'frm-active-style-card' );

		const form = previewArea.querySelector( 'form' );
		if ( form ) {
			// If you do not have a valid form selected, form may be null.
			form.parentNode.classList.remove( activeCard.dataset.classname );
			form.parentNode.classList.add( card.dataset.classname );
		}

		sampleForm.classList.remove( activeCard.dataset.classname );
		sampleForm.classList.add( card.dataset.classname );

		// cardIsLocked is always false here due to early return above.
		styleIdInput.value = card.dataset.styleId;
		trackListPageChange();

		setTimeout( enableLabelTransitions, 1 );

		// We want to toggle the edit button so you can only leave the page to edit the style if it's active (to avoid unsaved changes).
		const editButton = document.getElementById( 'frm_edit_style' );
		const showEditButton = null !== card.querySelector( '.frm-style-card-info' ); // Only the "Applied style" has card info.
		editButton.classList.toggle( 'frm_hidden', ! showEditButton );

		changeLabelPositionsInPreview( card.dataset.labelPosition );

		// Trigger an action here so Pro can handle template preview updates on card click.
		const hookName = 'frm_style_card_click';
		const hookArgs = { card, styleIdInput };
		wp.hooks.doAction( hookName, hookArgs );
	}

	/**
	 * @param {HTMLElement} card
	 * @return {HTMLElement} The modal element.
	 */
	function maybeCreateStyleTemplateModal( card ) {
		const titleElement = card.querySelector( '.frm-style-card-title' );
		const templateTitle = titleElement.textContent;
		const modal = maybeCreateModal(
			'frm_style_template_modal',
			{
				content: getStyleTemplateModalContent( card ),
				footer: getStyleTemplateModalFooter( card )
			}
		);
		modal.querySelector( '.frm-modal-title' ).textContent = templateTitle;
		return modal;
	}

	/**
	 * @param {HTMLElement} card
	 * @return {HTMLElement} The modal content element.
	 */
	function getStyleTemplateModalContent( card ) {
		const children = [];

		children.push(
			div( {
				className: 'frm_warning_style',
				children: [
					span(
						/* translators: %s: The required license type (ie. Plus, Business, or Elite) */
						sprintf( __( 'Access to this style requires the %s plan.', 'formidable' ), card.dataset.requires )
					),
					a( {
						text: getUpgradeNowText(),
						href: card.dataset.upgradeUrl,
						target: '_blank'
					} )
				]
			} )
		);

		return div( { children } );
	}

	/**
	 * @param {HTMLElement} card
	 * @return {HTMLElement} The modal footer element.
	 */
	function getStyleTemplateModalFooter( card ) {
		const viewDemoSiteButton = footerButton( {
			text: __( 'Learn More', 'formidable' ),
			buttonType: 'secondary'
		} );
		viewDemoSiteButton.href = card.dataset.upgradeUrl;
		viewDemoSiteButton.target = '_blank';

		const primaryActionButton = footerButton( {
			text: getUpgradeNowText(),
			buttonType: 'primary'
		} );

		primaryActionButton.classList.remove( 'dismiss' );
		primaryActionButton.setAttribute( 'href', card.dataset.upgradeUrl );
		primaryActionButton.target = '_blank';

		return div( {
			children: [ viewDemoSiteButton, primaryActionButton ]
		} );
	}

	/**
	 * @return {string} The upgrade now text.
	 */
	function getUpgradeNowText() {
		return __( 'Upgrade Now', 'formidable' );
	}

	/**
	 * Track an unsaved change on the edit page.
	 * This is included in the frmStylerFunctions global so unsaved changes can be tracked in Pro as well.
	 *
	 * @return {void}
	 */
	function trackUnsavedChange() {
		state.unsavedChanges = true;
	}

	/**
	 * Possibly prevent leaving the page if there are unsaved changes.
	 *
	 * @param {Event} event
	 * @return {void}
	 */
	function maybeConfirmExit( event ) {
		if ( ! state.unsavedChanges ) {
			return;
		}

		event.preventDefault();
		event.returnValue = '';
	}

	/**
	 * Floating labels have a transition style. Turn it off temporarily when switching between cards to avoid a transition between two different style classes.
	 *
	 * @return {void}
	 */
	function disableLabelTransitions() {
		setLabelTransitionStyle( 'none' );
	}

	/**
	 * @return {void}
	 */
	function enableLabelTransitions() {
		setLabelTransitionStyle( '' );
	}

	/**
	 * @param {string} value
	 * @return {void}
	 */
	function setLabelTransitionStyle( value ) {
		document.getElementById( 'frm_style_preview' ).querySelectorAll( '.frm_inside_container' ).forEach(
			container => container.querySelector( 'label' ).style.transition = value
		);
	}

	/**
	 * @return {void}
	 */
	function toggleSampleForm() {
		state.showingSampleForm = ! state.showingSampleForm;
		document.getElementById( 'frm_active_style_form' ).classList.toggle( 'frm_hidden', state.showingSampleForm );
		document.getElementById( 'frm_toggle_sample_form' ).querySelector( 'span' ).textContent = state.showingSampleForm ? __( 'View my form', 'formidable' ) : __( 'View sample form', 'formidable' );
	}

	/**
	 * @return {void}
	 */
	function handleUpdateClick() {
		state.unsavedChanges = false; // Prevent the saved changes pop up from triggering when submitting the form.

		const form = document.getElementById( 'frm_styling_form' );
		if ( form ) {
			// Submitting for an "edit" view.
			form.submit();
			return;
		}

		document.getElementById( 'frm_submit_side_top' ).classList.add( 'frm_loading_button' );

		// Submit the "list" view (assign a style to a form).
		document.getElementById( 'frm_style_list_form' ).submit();
	}

	/**
	 * Maybe modify an anchor's URL on click.
	 * If the sample form toggle is active, we want to pass that as a query parameter so we know to default to the sample form on load.
	 *
	 * @param {HTMLElement} clickTarget
	 * @return {void}
	 */
	function modifyStylerUrl( clickTarget ) {
		if ( ! state.showingSampleForm ) {
			// Don't change the URL if it is not a sample form.
			return;
		}

		const anchor = clickTarget.hasAttribute( 'href' ) ? clickTarget : clickTarget.querySelector( 'a[href]' );
		anchor.setAttribute( 'href', `${ anchor.getAttribute( 'href' ) }&sample=1` );
	}

	/**
	 * Add menu dropdowns to style cards dynamically on load.
	 *
	 * @return {void}
	 */
	function addHamburgerMenusToCards() {
		const cards = Array.from( document.getElementsByClassName( 'frm-style-card' ) );
		cards.forEach( card => maybeAddMenuToCard( card ) );
	}

	/**
	 * @param {HTMLElement} card
	 * @return {void}
	 */
	function maybeAddMenuToCard( card ) {
		if ( ! shouldAddMenuToCard( card ) ) {
			return;
		}

		const styleName = card.querySelector( '.frm-style-card-title' )?.textContent;
		card.append( getHamburgerMenu( card.dataset, styleName ) );
	}

	/**
	 * Avoid adding a menu to an upsell card or a template card.
	 *
	 * @param {HTMLElement} card
	 * @return {boolean} Whether to add a menu to the card.
	 */
	function shouldAddMenuToCard( card ) {
		return 'frm_template_style_cards_wrapper' !== card.parentNode.id || ! card.classList.contains( 'frm-locked-style' );
	}

	/**
	 * @return {void}
	 */
	function addHamburgerMenuForEditPage() {
		const styleName = document.getElementById( 'frm_style_name' );
		if ( ! styleName ) {
			return;
		}

		const styleId = document.getElementById( 'frm_styling_form' ).querySelector( 'input[name="ID"]' ).value;

		const hamburgerMenu = getHamburgerMenu( { styleId } );
		hamburgerMenu.classList.add( 'alignright' );
		styleName.parentNode.insertBefore( hamburgerMenu, styleName );
	}

	/**
	 * @param {string} [styleName] The style's own name, when known.
	 * @return {string} The dropdown toggle's accessible name for a style card.
	 */
	function getStyleOptionsLabel( styleName ) {
		if ( ! styleName ) {
			return __( 'Style Options', 'formidable' );
		}

		/* translators: %s: The style's name. */
		return sprintf( __( 'Style options for %s', 'formidable' ), styleName );
	}

	/**
	 * Get a dropdown and the "hamburger" stacked dot menu trigger for a single style card.
	 *
	 * @param {DOMStringMap} data        {
	 *     @type {string} editUrl
	 *     @type {string} styleId
	 *     @type {string} labelPosition
	 *     @type {string} classname
	 * }
	 * @param {string}       [styleName] The style's own name, when known, so the trigger's
	 *                                   accessible name distinguishes it from other cards' triggers.
	 * @return {HTMLElement} The hamburger menu element.
	 */
	function getHamburgerMenu( data, styleName ) {
		const label = getStyleOptionsLabel( styleName );
		const hamburgerMenu = a( {
			className: 'frm-dropdown-toggle dropdown-toggle',
			children: [
				svg( { href: '#frm_thick_more_vert_icon' } ),
				span( { className: 'screen-reader-text', text: label } )
			]
		} );
		hamburgerMenu.setAttribute( 'data-bs-toggle', 'dropdown' );
		hamburgerMenu.setAttribute( 'role', 'button' );

		// Style cards sit inside several overflow: hidden ancestors, which Popper treats
		// as clipping parents and then positions from a broken rectangle. Static display
		// opts out of Popper so the menu is placed by CSS, matching the More Options
		// dropdown in admin.js.
		hamburgerMenu.setAttribute( 'data-bs-display', 'static' );
		hamburgerMenu.setAttribute( 'tabindex', 0 );

		const isTemplate = data.templateKey !== undefined;

		const dropdownMenu = div( {
			// Use dropdown-menu-right to avoid an overlapping issue with the card to the right (where the # of forms would appear above the menu).
			className: 'frm-dropdown-menu frm-style-options-menu frm-p-1'
		} );

		const isRtl = document.body.classList.contains( 'rtl' );
		dropdownMenu.classList.add( `dropdown-menu-${ isRtl ? 'left' : 'right' }` );

		dropdownMenu.setAttribute( 'role', 'menu' );

		// Static display has no flip of its own, so open upwards when the menu would
		// otherwise run past the bottom of the panel it scrolls in.
		hamburgerMenu.addEventListener( 'shown.bs.dropdown', () => {
			const scroller = hamburgerMenu.closest( '#frm_style_sidebar' ) || document.documentElement;

			// Measure from the default downward position. The class survives the close,
			// so leaving it on would measure the already-corrected menu, conclude it
			// fits, and drop it back below — every second open would be wrong.
			dropdownMenu.classList.remove( 'frm-dropdown-menu-above' );

			const overflowsBelow = dropdownMenu.getBoundingClientRect().bottom > scroller.getBoundingClientRect().bottom;
			dropdownMenu.classList.toggle( 'frm-dropdown-menu-above', overflowsBelow );
		} );

		fillDropdownMenuOnFirstOpen( hamburgerMenu, dropdownMenu, data, isTemplate );

		return div( {
			className: 'dropdown frm_wrap', // The .frm_wrap class prevents a blue outline on the active dropdown trigger.
			children: [ hamburgerMenu, dropdownMenu ]
		} );
	}

	/**
	 * Add the options to a style card dropdown the first time that dropdown is opened.
	 *
	 * The options are built through the frm_style_card_dropdown_options filter, and Pro registers its
	 * callback while its own script file runs. Adding the options while the page loads raced that file,
	 * so a request for it that was slow to come back left every card holding the Lite only options.
	 * Waiting for the first open takes the script order out of it, since Pro has always registered the
	 * filter by the time a card can be clicked.
	 *
	 * @since 6.35
	 *
	 * @param {HTMLElement}  hamburgerMenu The dropdown trigger.
	 * @param {HTMLElement}  dropdownMenu  The dropdown to add the options to.
	 * @param {DOMStringMap} data          The dataset of the style card, or an object with the style ID on the edit page.
	 * @param {boolean}      isTemplate    Whether the card is for a style template.
	 * @return {void}
	 */
	function fillDropdownMenuOnFirstOpen( hamburgerMenu, dropdownMenu, data, isTemplate ) {
		const fillDropdownMenu = () => {
			if ( dropdownMenu.children.length ) {
				return;
			}

			const options = getDropdownMenuOptions( data, isTemplate );
			dropdownMenu.append( ...options.map( wrapDropdownItem ) );
		};

		// Bootstrap fires this on the trigger before it measures and positions the dropdown.
		hamburgerMenu.addEventListener( 'show.bs.dropdown', fillDropdownMenu );

		// Fall back to the click in case the dropdown is ever opened without Bootstrap. Listen in the
		// capture phase so the options are in place before Bootstrap's own delegated handler runs.
		hamburgerMenu.addEventListener( 'click', fillDropdownMenu, true );
	}

	/**
	 * Get the options for a single style card dropdown.
	 *
	 * @since 6.35
	 *
	 * @param {DOMStringMap} data       The dataset of the style card, or an object with the style ID on the edit page.
	 * @param {boolean}      isTemplate Whether the card is for a style template.
	 * @return {Array} The dropdown options, each an object with an anchor and a type.
	 */
	function getDropdownMenuOptions( data, isTemplate ) {
		let dropdownMenuOptions = [];

		if ( isListPage ) {
			const applyOption = a( {
				text: isTemplate ? __( 'Install and apply', 'formidable' ) : __( 'Apply', 'formidable' )
			} );
			addIconToOption( applyOption, 'frm_save_icon' );
			dropdownMenuOptions.push( { anchor: applyOption, type: 'apply' } );
			onClickPreventDefault( applyOption, handleApplyOptionClick );
		}

		if ( ! isTemplate ) {
			if ( 'string' === typeof data.editUrl ) {
				// The Edit option is not included on the Edit page.
				const editOption = a( {
					text: __( 'Edit', 'formidable' ),
					href: data.editUrl
				} );
				addIconToOption( editOption, 'frm_pencil_icon' );
				dropdownMenuOptions.push( { anchor: editOption, type: 'edit' } );
			}

			const resetOption = a( {
				text: __( 'Reset to Defaults', 'formidable' )
			} );
			addIconToOption( resetOption, 'frm_repeater_icon' );
			onClickPreventDefault( resetOption, () => confirmResetStyle( data.styleId ) );

			dropdownMenuOptions.push(
				{ anchor: getRenameOption( data.styleId ), type: 'rename' },
				{ anchor: resetOption, type: 'reset' }
			);
		}

		const hookName = 'frm_style_card_dropdown_options';
		const hookArgs = { data, addIconToOption, isTemplate };
		dropdownMenuOptions = wp.hooks.applyFilters( hookName, dropdownMenuOptions, hookArgs );

		if ( isListPage && ! isTemplate ) {
			maybeAddDuplicateUpsell( dropdownMenuOptions );
		}

		return dropdownMenuOptions;
	}

	/**
	 * @param {Array} dropdownMenuOptions
	 * @return {void}
	 */
	function maybeAddDuplicateUpsell( dropdownMenuOptions ) {
		let duplicateOptionExists = false;
		for ( let i = 0; i < dropdownMenuOptions.length; ++i ) {
			if ( dropdownMenuOptions[ i ].type === 'duplicate' ) {
				duplicateOptionExists = true;
				break;
			}
		}

		if ( duplicateOptionExists ) {
			return;
		}

		const duplicateUpsell = a( {
			text: __( 'Duplicate', 'formidable' ),
			className: 'frm_noallow'
		} );
		addIconToOption( duplicateUpsell, 'frm_clone_icon' );
		onClickPreventDefault( duplicateUpsell, () => document.getElementById( 'frm_new_style_trigger' ).click() );
		const upsellOption = { anchor: duplicateUpsell, type: 'duplicate' };
		dropdownMenuOptions.splice( 3, 0, upsellOption );
	}

	/**
	 * @param {Event} event
	 * @return {void}
	 */
	function handleApplyOptionClick( event ) {
		const option = event.target;
		const card = option.closest( '.frm-style-card' );
		if ( ! card ) {
			return;
		}

		card.click();
		handleUpdateClick();
	}

	/**
	 * @param {string} styleId
	 * @return {HTMLElement} The rename option element.
	 */
	function getRenameOption( styleId ) {
		const renameOption = a( __( 'Rename', 'formidable' ) );
		addIconToOption( renameOption, 'frm_signature2_icon' );

		let titleTarget;

		// Depending on the page we're pulling the text from an existing element on the page.
		if ( isListPage ) {
			titleTarget = getCardByStyleId( styleId ).querySelector( '.frm-style-card-title' );
		} else {
			titleTarget = document.getElementById( 'frm_style_name' );
		}

		onClickPreventDefault(
			renameOption,
			() => {
				const styleName = titleTarget.textContent;
				stylerModal(
					'frm_rename_style_modal',
					{
						title: __( 'Rename style', 'formidable' ),
						content: getStyleInputNameModalContent( 'rename', styleName ),
						footer: getRenameStyleModalFooter( styleId )
					}
				);
			}
		);

		return renameOption;
	}

	/**
	 * @param {string} id
	 * @param {Object} args
	 * @return {HTMLElement} The modal element.
	 */
	function stylerModal( id, args ) {
		const modal = maybeCreateModal( id, args );
		// Include both wp-core-ui and frm-white-body on the modal.
		// Without wp-core-ui, the vertical alignment of the primary button is wrong.
		// Without frm-white-body, cancel buttons in the modal do not get styled properly.
		modal.classList.add( 'frm_common_modal', 'wp-core-ui', 'frm-white-body' );
		return modal;
	}

	/**
	 * Get modal content with just a "Style Name" input.
	 * This is used for New style, Duplicate style, and for Rename style.
	 *
	 * @param {string}           context
	 * @param {string|undefined} value
	 * @return {HTMLElement} The modal content element.
	 */
	function getStyleInputNameModalContent( context, value ) {
		// Create a form so we can listen to Enter key presses that trigger a form submit event.
		const form = tag(
			'form',
			{
				child: labelledTextInput( `frm_${ context }_style_name_input`, __( 'Style name', 'formidable' ), 'style_name' )
			}
		);
		form.addEventListener(
			'submit',
			/**
			 * @param {Event} event
			 * @return {false} Prevents the default action and stops the event from bubbling.
			 */
			event => {
				// Prevent the form in the modal from submitting and trigger the click button in the modal footer instead.
				event.preventDefault();

				const modal = form.closest( '.frm-dialog' );
				modal.querySelector( '.frm_modal_footer .frm-button-primary' ).click();

				return false;
			}
		);
		const content = div( { child: form } );
		content.style.padding = '20px';
		content.querySelector( 'label' ).style.lineHeight = 1.5;

		const styleNameInput = content.querySelector( 'input' );
		styleNameInput.addEventListener(
			'input',
			() => {
				const footerSubmitButton = styleNameInput.closest( '.frm_modal_content' ).nextElementSibling.querySelector( '.frm-button-primary' );
				if ( '' === styleNameInput.value ) {
					footerSubmitButton.setAttribute( 'disabled', 'disabled' );
					footerSubmitButton.classList.remove( 'dismiss' );
				} else {
					footerSubmitButton.removeAttribute( 'disabled' );
					footerSubmitButton.classList.add( 'dismiss' );
				}
			}
		);

		if ( 'string' === typeof value ) {
			styleNameInput.value = value;
		}

		return content;
	}

	/**
	 * @param {string} styleId
	 * @return {HTMLElement} The modal footer element.
	 */
	function getRenameStyleModalFooter( styleId ) {
		const cancelButton = footerButton( { text: __( 'Cancel', 'formidable' ), buttonType: 'cancel' } );
		cancelButton.classList.add( 'dismiss' );

		const renameButton = footerButton( { text: __( 'Rename style', 'formidable' ), buttonType: 'primary' } );
		onClickPreventDefault( renameButton, () => renameStyle( styleId ) );

		return div( {
			children: [ cancelButton, renameButton ]
		} );
	}

	/**
	 * Call frm_rename_style action when the rename style button is clicked in rename modal.
	 *
	 * @param {string} styleId
	 * @return {void}
	 */
	function renameStyle( styleId ) {
		const styleNameInput = document.getElementById( 'frm_rename_style_name_input' );
		const newStyleName = styleNameInput.value;

		if ( '' === newStyleName ) {
			// Avoid setting an empty name.
			// The button gets disabled on an input event when the name is empty.
			return;
		}

		if ( ! styleId || '0' === String( styleId ) ) {
			// A new or duplicated style has no ID yet, so there is nothing to rename on the server.
			// Update the post_title input (which overrides $_GET['style_name'] on save) and the
			// visible style name instead of calling the rename_style endpoint.
			const postTitleInput = document.querySelector( 'input[name="frm_style_setting[post_title]"]' );
			if ( postTitleInput ) {
				postTitleInput.value = newStyleName;
			}

			const styleNameElement = document.getElementById( 'frm_style_name' );
			if ( styleNameElement ) {
				styleNameElement.textContent = newStyleName;
			}

			success( __( 'Style has been renamed successfully', 'formidable' ) );
			return;
		}

		const formData = new FormData();
		formData.append( 'style_id', styleId );
		formData.append( 'style_name', newStyleName );
		doJsonPost( 'rename_style', formData ).then(
			/**
			 * Sync the page with the new name of renamed style after successfully making a POST request.
			 *
			 * If on the list page, update the style card after renaming a style.
			 * On the edit page, update the style name element instead.
			 *
			 * @return {void}
			 */
			() => {
				success( __( 'Style has been renamed successfully', 'formidable' ) );

				if ( isListPage ) {
					updateStyleNameInCard( styleId, newStyleName );
					return;
				}

				const titleSpan = document.getElementById( 'frm_style_name' );
				titleSpan.textContent = newStyleName;
			}
		);
	}

	/**
	 * @param {string} styleId
	 * @param {string} newStyleName
	 * @return {void}
	 */
	function updateStyleNameInCard( styleId, newStyleName ) {
		const card = getCardByStyleId( styleId );
		const titleElement = card.querySelector( '.frm-style-card-title' );
		titleElement.textContent = newStyleName;

		const toggleLabel = card.querySelector( '.frm-dropdown-toggle .screen-reader-text' );
		if ( toggleLabel ) {
			toggleLabel.textContent = getStyleOptionsLabel( newStyleName );
		}
	}

	/**
	 * @param {string} styleId
	 * @return {HTMLElement} The card element.
	 */
	function getCardByStyleId( styleId ) {
		const defaultCard = document.querySelector( `#frm_default_style_cards_wrapper > div[data-style-id="${ styleId }"]` );
		if ( defaultCard ) {
			return defaultCard;
		}
		return Array.from( document.getElementById( 'frm_custom_style_cards_wrapper' ).children ).find( card => card.dataset.styleId === styleId );
	}

	/**
	 * @param {HTMLElement} option
	 * @param {string}      iconId
	 * @return {void}
	 */
	function addIconToOption( option, iconId ) {
		const icon = frmDom.svg( { href: `#${ iconId }` } );
		option.insertBefore( icon, option.firstChild );
	}

	/**
	 * @param {string} styleId
	 * @return {void}
	 */
	function confirmResetStyle( styleId ) {
		stylerModal(
			'frm_reset_style_modal',
			{
				title: __( 'Reset style', 'formidable' ),
				content: getResetStyleModalContent(),
				footer: getResetStyleModalFooter( styleId )
			}
		);
	}

	/**
	 * @return {HTMLElement} The modal content element.
	 */
	function getResetStyleModalContent() {
		const content = div( __( 'Reset this style back to the default?', 'formidable' ) );
		content.style.padding = '20px';
		return content;
	}

	/**
	 * @param {string} styleId
	 * @return {HTMLElement} The modal footer element.
	 */
	function getResetStyleModalFooter( styleId ) {
		const cancelButton = footerButton( {
			text: __( 'Cancel', 'formidable' ),
			buttonType: 'cancel'
		} );
		cancelButton.classList.add( 'dismiss' );
		const resetButton = footerButton( {
			text: __( 'Reset style', 'formidable' ),
			buttonType: 'primary'
		} );
		onClickPreventDefault( resetButton, () => resetStyle( styleId ) );
		return div( { children: [ cancelButton, resetButton ] } );
	}

	/**
	 * Handle reset dropdown action.
	 * This function handles the front end routing for the reset action as reset works differently for edit and list views.
	 *
	 * @param {string} styleId
	 * @return {void}
	 */
	function resetStyle( styleId ) {
		if ( isListPage ) {
			resetStyleOnListPage( styleId );
			return;
		}
		resetStyleOnEditPage( styleId );
	}

	/**
	 * Make a POST request to reset the style then reload the CSS and reset the card styles.
	 *
	 * @param {string} styleId
	 * @return {void}
	 */
	function resetStyleOnListPage( styleId ) {
		const formData = new FormData();
		formData.append( 'style_id', styleId );
		formData.append( 'persist', '1' );
		doJsonPost( 'settings_reset', formData ).then(
			response => {
				const card = getCardByStyleId( styleId );
				card.classList.remove( 'frm-dark-style' );
				if ( 'string' === typeof response.style ) {
					card.style = response.style;
				}
				reloadCSSAfterStyleReset();
				showStyleResetSuccessMessage();
			}
		);
	}

	function showStyleResetSuccessMessage() {
		success( __( 'Style has been reset successfully', 'formidable' ) );
	}

	/**
	 * Reset the style in-page (without actually updating it).
	 *
	 * @param {string} styleId
	 * @return {void}
	 */
	function resetStyleOnEditPage( styleId ) {
		jQuery.ajax( {
			type: 'POST',
			url: ajaxurl,
			data: {
				action: 'frm_settings_reset',
				nonce: frmGlobal.nonce,
				style_id: styleId
			},
			success: syncEditPageAfterResetAction
		} );
	}

	/**
	 * Handle reset success on edit page.
	 * This function sets all styling inputs to default values.
	 *
	 * @todo Stop triggering change events with jQuery. And remove the other jQuery as well.
	 *
	 * @param {Object} response
	 * @return {void}
	 */
	function syncEditPageAfterResetAction( response ) {
		// eslint-disable-next-line sonarjs/super-linear-regex -- regex kept as-is, not refactored
		let defaultValues = response.replace( /^\s+|\s+$/g, '' );
		if ( defaultValues.indexOf( '{' ) === 0 ) {
			defaultValues = JSON.parse( defaultValues );
		}

		for ( const key of Object.keys( defaultValues ) ) {
			let targetInput = document.querySelector( `input[name$="[${ key }]"], select[name$="[${ key }]"]` );
			if ( ! targetInput ) {
				continue;
			}

			if ( 'radio' === targetInput.getAttribute( 'type' ) ) {
				// Reset the repeater icon dropdown.
				targetInput = document.querySelector( `input[name$="[${ key }]"][value="${ defaultValues[ key ] }"]` );
				if ( targetInput ) {
					targetInput.checked = true;
					jQuery( targetInput ).trigger( 'change' );
				}
				continue;
			}

			const isColor = targetInput.classList.contains( 'hex' );
			// Default hex colors have no leading '#'. Add it like syncQuickSettingsSwatch so the color picker can read the value.
			targetInput.value = isColor ? addColorHash( defaultValues[ key ] ) : defaultValues[ key ];

			if ( isColor ) {
				// Trigger a change event so the color pickers sync. Otherwise they stay the same color after reset.
				targetInput.dispatchEvent( new Event( 'frm:color-sync' ) );
			}

			syncQuickSettingsSwatch( key, defaultValues[ key ] );
		}

		resetCustomCSSEditor();
		jQuery( '#frm_submit_style, #frm_auto_width' ).prop( 'checked', false );
		jQuery( document.getElementById( 'frm_fieldset' ) ).trigger( 'change' );
		showStyleResetSuccessMessage();
	}

	/**
	 * Sync a "Quick Settings" summary swatch (see QUICK_SETTINGS_SWATCH_IDS) to a reset setting's new value.
	 * Without this, a swatch keeps showing its pre-reset color even though the underlying setting did reset.
	 *
	 * @param {string} key
	 * @param {string} value
	 * @return {void}
	 */
	function syncQuickSettingsSwatch( key, value ) {
		const swatchId = QUICK_SETTINGS_SWATCH_IDS[ key ];
		if ( ! swatchId ) {
			return;
		}

		const swatch = document.getElementById( swatchId );
		if ( ! swatch ) {
			return;
		}

		// Stored hex colors have no leading '#'. PHP adds it at render time (FrmStylesHelper::get_color_output()); match that here.
		swatch.value = addColorHash( value );
		swatch.dispatchEvent( new Event( 'frm:color-sync' ) );
	}

	/**
	 * Prepend '#' to a hex color saved without it. This matches FrmStylesHelper::add_color_hash_if_needed.
	 *
	 * @since 7.1
	 *
	 * @param {string} value The color value.
	 * @return {string} The color, with a '#' when it is a hex color without one.
	 */
	function addColorHash( value ) {
		const trimmed = String( value ).trim();
		return /^(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test( trimmed ) ? `#${ trimmed }` : trimmed;
	}

	/**
	 * Reset the custom CSS editor.
	 *
	 * @return {void}
	 */
	function resetCustomCSSEditor() {
		const checkbox = document.getElementById( 'frm_enable_single_style_custom_css' );
		const editorWrapper = document.getElementById( 'frm_single_style_custom_css_editor' );
		if ( ! checkbox || ! editorWrapper ) {
			return;
		}
		checkbox.checked = false;
		editorWrapper.classList.add( 'frm_hidden' );
	}

	/**
	 * Reload Formidable CSS after a style is reset so the preview updates immediately without needing to reload the page.
	 *
	 * @return {void}
	 */
	function reloadCSSAfterStyleReset() {
		const style = document.getElementById( 'frm-custom-theme-css' );
		if ( ! style ) {
			return;
		}

		const newStyle = document.createElement( 'link' );
		newStyle.rel = 'stylesheet';
		newStyle.type = 'text/css';
		newStyle.href = `${ style.href }&key=${ getAutoId() }`; // Make the URL unique so the old stylesheet doesn't get picked up by cache.

		// Listen for the new style to load before removing the old style to avoid having no styles while the new style is loading.
		newStyle.addEventListener(
			'load',
			() => {
				style.remove();
				newStyle.id = 'frm-custom-theme-css'; // Assign the old ID to the new style so it can be removed in the next reset action.
			}
		);

		const head = document.getElementsByTagName( 'HEAD' )[ 0 ];
		head.append( newStyle );
	}

	/**
	 * @return {number} The auto ID.
	 */
	function getAutoId() {
		return ++state.autoId;
	}

	/**
	 * @param {Object}      data
	 * @param {HTMLElement} data.anchor
	 * @param {string}      data.type
	 * @return {HTMLElement} The dropdown item element.
	 */
	function wrapDropdownItem( { anchor, type } ) {
		return div( {
			className: `dropdown-item frm-${ type }-style`,
			child: anchor
		} );
	}

	/**
	 * This gets triggered through a hook called in frmAdminBuild.styleInit() from formidable_admin.js.
	 *
	 * @return {void}
	 */
	function initEditPage() {
		const { debounce } = frmDom.util;
		const debouncedChangeStyling = debounce( () => changeStyling(), 100 );
		const colorChange = ( event, value ) => {
			/**
			 * Fires on style colorpicker change.
			 *
			 * @param {Event}  data.event The color change event.
			 * @param {string} data.value New color value.
			 */
			wp.hooks.doAction( 'frm_style_options_color_change', { event, value } );
		};

		const debouncedTextSquishCheck = debounce( textSquishCheck, 300 );
		// Counts preview requests so a slow, outdated response cannot overwrite a newer preview.
		let stylingRequest = 0;
		// The request that is still waiting for new CSS, so it can be cancelled when a newer one replaces it.
		let pendingStylingRequest = null;
		initPosClass(); // It's important that this gets called before we add event listeners because it triggers change events.

		const livePreview = {
			settings: new Set( window.frmStyleLivePreview?.settings ),
			colorSettings: new Set( window.frmStyleLivePreview?.colorSettings ),
			baseFontSizeSettings: new Set( window.frmStyleLivePreview?.baseFontSizeSettings ),
			values: getStyleSettingValues(), // The setting values the preview currently reflects.
			vars: new Map(), // CSS variable name => { value, updateCount }.
			updateCount: 0
		};

		[ 'frm_field_height', 'frm_field_font_size', 'frm_field_pad' ].forEach( selector => {
			document.getElementById( selector ).addEventListener( 'change', debouncedTextSquishCheck );
		} );

		document.querySelectorAll( 'input.hex' ).forEach( input => {
			frmDom.colorPicker.init( input, {
				change( event ) {
					trackUnsavedChange();
					colorChange( event, input.value );
					updatePreview();
				}
			} );
		} );
		jQuery( '#frm_styling_form .styling_settings, #frm_styling_form .frm-field-shape, #frm_styling_form input[name="frm_style_setting[post_content][base_font_size]"]' ).on( 'input change', event => updatePreview( false, 'input' === event.type ) );

		// This is really only necessary for Pro. But if Pro is not up to date to initialize the datepicker in the sample form, it should still work because it's initialized here.
		initDatepickerSample();

		addHamburgerMenuForEditPage();

		document.getElementById( 'frm_styling_form' ).querySelectorAll( 'input, select' ).forEach(
			input => input.addEventListener( 'change', () => trackUnsavedChange() )
		);

		/**
		 * Update the preview after a style setting changes.
		 * When every changed setting only feeds a CSS variable, the variables are updated right away with JavaScript.
		 * Anything else requests new CSS from the server.
		 *
		 * @since 7.1
		 *
		 * @param {boolean} isRecheck True when called again after a change event that did not change any values yet.
		 * @param {boolean} isTyping  True when called from an input event, while a value may still be incomplete.
		 * @return {void}
		 */
		function updatePreview( isRecheck = false, isTyping = false ) {
			const values = getStyleSettingValues();
			let changedKeys = Object.keys( { ...livePreview.values, ...values } ).filter(
				key => livePreview.values[ key ] !== values[ key ]
			);

			if ( isTyping ) {
				// Keep showing the previous color until a hex color typed by hand is complete.
				const incompleteKeys = changedKeys.filter( key => isIncompleteHexColor( key, values[ key ] ) );
				if ( incompleteKeys.length ) {
					incompleteKeys.forEach( key => {
						values[ key ] = livePreview.values[ key ];
					} );
					changedKeys = changedKeys.filter( key => ! incompleteKeys.includes( key ) );
					if ( ! changedKeys.length ) {
						return;
					}
				}
			}

			if ( ! changedKeys.length ) {
				// Some components update their setting input after the change event, so check after it finishes.
				if ( true !== isRecheck ) {
					queueMicrotask( () => updatePreview( true ) );
				}
				return;
			}

			const previousValues = livePreview.values;
			livePreview.values = values;

			const liveKeys = changedKeys.filter( key => canUpdateLive( key, values, previousValues ) );
			if ( liveKeys.length !== changedKeys.length ) {
				debouncedChangeStyling();
			}

			if ( ! liveKeys.length ) {
				return;
			}

			livePreview.updateCount++;
			liveKeys.forEach( key => {
				const value = prepareLiveValue( key, values[ key ] );
				getCssVarNames( key, values ).forEach( name => {
					livePreview.vars.set( name, {
						value,
						updateCount: livePreview.updateCount
					} );
				} );
			} );
			renderLiveVars();

			if ( liveKeys.includes( 'text_color_disabled' ) ) {
				setSelectPlaceholderColor();
			}
		}

		/**
		 * Check for a color setting that holds part of a hex color, like #1 or #1234.
		 *
		 * @since 7.1
		 *
		 * @param {string}           key   The setting key.
		 * @param {string|undefined} value The setting value.
		 * @return {boolean} True if the value looks like a hex color that is still being typed.
		 */
		function isIncompleteHexColor( key, value ) {
			if ( ! livePreview.colorSettings.has( key ) || 'string' !== typeof value ) {
				return false;
			}

			const trimmed = value.trim();
			const digits = trimmed.replace( /^#/, '' );
			return '' !== trimmed && /^[0-9a-f]*$/i.test( digits ) && ! [ 3, 6, 8 ].includes( digits.length );
		}

		/**
		 * @since 7.1
		 *
		 * @return {HTMLElement[]} The inputs that are sent to the server when requesting new CSS.
		 */
		function getStyleInputs() {
			return Array.from( document.getElementById( 'frm_style_sidebar' ).querySelectorAll( 'input, select, textarea' ) ).filter(
				input => 'style_name' === input.name || 0 === input.name.indexOf( 'frm_style_setting[post_content]' )
			);
		}

		/**
		 * @since 7.1
		 *
		 * @return {Object} Style setting values keyed by setting name, plus the style_name value.
		 */
		function getStyleSettingValues() {
			const values = {};
			jQuery( getStyleInputs() ).serializeArray().forEach( ( { name, value } ) => {
				const key = name.replace( /^frm_style_setting\[post_content\]\[(.*)\]$/, '$1' );
				values[ key ] = value;
			} );
			return values;
		}

		/**
		 * Check if a setting can be updated without new CSS from the server.
		 *
		 * @since 7.1
		 * @since x.x Added the previousValues parameter.
		 *
		 * @param {string} key            The setting key.
		 * @param {Object} values         All current setting values.
		 * @param {Object} previousValues The setting values the preview reflected before this change.
		 * @return {boolean} True if the CSS variable can be set with JavaScript.
		 */
		function canUpdateLive( key, values, previousValues ) {
			if ( ! livePreview.settings.has( key ) ) {
				return false;
			}

			// The templates leave out some rules when a value is empty, so a change to or from an empty value needs the server.
			if ( ! isSafeLiveValue( values[ key ] ) || ! isSafeLiveValue( previousValues[ key ] ) ) {
				return false;
			}

			if ( switchesTemplateBranch( key, values[ key ] ) || switchesTemplateBranch( key, previousValues[ key ] ) ) {
				return false;
			}

			if ( usesFieldShapeValue( key, values ) ) {
				return false;
			}

			// The server scales these font sizes from the base font size when it is in use.
			return ! livePreview.baseFontSizeSettings.has( key ) || ! usesBaseFontSize( values );
		}

		/**
		 * The CSS templates add or skip rules when these settings are set to auto, so those values need the server.
		 * This matches the checks for field_height, submit_width and submit_height in css/_single_theme.css.php.
		 *
		 * @since x.x
		 *
		 * @param {string} key   The setting key.
		 * @param {string} value The setting value.
		 * @return {boolean} True if the value changes which rules the template outputs.
		 */
		function switchesTemplateBranch( key, value ) {
			const autoSettings = [ 'field_height', 'submit_width', 'submit_height' ];
			return autoSettings.includes( key ) && 'auto' === value.trim();
		}

		/**
		 * This matches the field shape overrides in FrmStylesHelper::css_var_prepare_value.
		 *
		 * @since x.x
		 *
		 * @param {string} key    The setting key.
		 * @param {Object} values All current setting values.
		 * @return {boolean} True if the server replaces the setting value because of the field shape.
		 */
		function usesFieldShapeValue( key, values ) {
			const shape = values.field_shape_type;

			if ( 'border_radius' === key ) {
				return [ 'underline', 'regular', 'circle' ].includes( shape );
			}

			return [ 'field_border_width', 'border_width_error' ].includes( key ) && 'underline' === shape;
		}

		/**
		 * This matches the check in FrmStylesHelper::update_base_font_size.
		 *
		 * @since 7.1
		 *
		 * @param {Object} values All current setting values.
		 * @return {boolean} True if font sizes are scaled from the base font size.
		 */
		function usesBaseFontSize( values ) {
			const isEmpty = value => ! value || '0' === value;
			return ! isEmpty( values.base_font_size ) && ! isEmpty( values.use_base_font_size ) && 'false' !== values.use_base_font_size;
		}

		/**
		 * Values that the server would sanitize or skip are left to the server, so both ways of updating the preview always match.
		 *
		 * @since 7.1
		 *
		 * @param {string|undefined} value The setting value. It is undefined when the input is not submitted, like an unchecked checkbox.
		 * @return {boolean} True if the value can be used as is.
		 */
		function isSafeLiveValue( value ) {
			if ( 'string' !== typeof value ) {
				return false;
			}

			const trimmed = value.trim();
			if ( '' === trimmed || /[{}[\];<>&"'\\]|%[a-f0-9]{2}|function\(/i.test( trimmed ) ) {
				return false;
			}

			return trimmed.split( '(' ).length === trimmed.split( ')' ).length;
		}

		/**
		 * This matches the formatting in FrmStylesHelper::get_color_output.
		 *
		 * @since 7.1
		 *
		 * @param {string} key   The setting key.
		 * @param {string} value The setting value.
		 * @return {string} The value to use for the CSS variable.
		 */
		function prepareLiveValue( key, value ) {
			return livePreview.colorSettings.has( key ) ? addColorHash( value ) : value.trim();
		}

		/**
		 * This matches the variable names from FrmStylesHelper::output_vars.
		 *
		 * @since 7.1
		 *
		 * @param {string} key The setting key.
		 * @return {string} The CSS variable name.
		 */
		function getCssVarName( key ) {
			return `--${ key.replace( /_/g, '-' ).replace( /[^a-zA-Z0-9_-]/g, '' ) }`;
		}

		/**
		 * Get every CSS variable that a setting sets.
		 * The auto width variable uses the field width unless automatic width is on, as in FrmStylesHelper::get_settings_for_output.
		 *
		 * @since x.x
		 *
		 * @param {string} key    The setting key.
		 * @param {Object} values All current setting values.
		 * @return {string[]} The CSS variable names.
		 */
		function getCssVarNames( key, values ) {
			const names = [ getCssVarName( key ) ];
			if ( 'field_width' === key && ( ! values.auto_width || '0' === values.auto_width ) ) {
				names.push( getCssVarName( 'auto_width' ) );
			}
			return names;
		}

		/**
		 * Write the CSS variables set with JavaScript to a style tag after #this_css, so they take priority over the last server response.
		 *
		 * @since 7.1
		 *
		 * @return {void}
		 */
		function renderLiveVars() {
			let styleTag = document.getElementById( 'frm_style_live_vars' );
			if ( ! styleTag ) {
				styleTag = tag( 'style', { id: 'frm_style_live_vars' } );
				document.getElementById( 'this_css' ).after( styleTag );
			}

			const styleName = livePreview.values.style_name;
			if ( ! livePreview.vars.size || ! styleName ) {
				styleTag.textContent = '';
				return;
			}

			styleTag.textContent = `.${ CSS.escape( styleName ) }.with_frm_style{}`;
			const [ rule ] = styleTag.sheet.cssRules;
			livePreview.vars.forEach( ( { value }, name ) => rule.style.setProperty( name, value ) );
		}

		/**
		 * Sends an AJAX POST request for new CSS to use for the preview.
		 * This is called through updatePreview when a changed style setting needs the server, using debouncedChangeStyling to avoid simultaneous requests.
		 *
		 * @return {void}
		 */
		function changeStyling() {
			const locStr = JSON.stringify( jQuery( getStyleInputs() ).serializeArray() );
			const request = ++stylingRequest;
			// The response includes every value sent, so it replaces the CSS variables set with JavaScript up to this point.
			const requestUpdateCount = livePreview.updateCount;

			// Its response would be ignored anyway, so cancel it to free the browser's connection for this one.
			pendingStylingRequest?.abort();

			pendingStylingRequest = jQuery.ajax( {
				type: 'POST',
				url: ajaxurl,
				data: {
					action: 'frm_change_styling',
					nonce: frmGlobal.nonce,
					frm_style_setting: locStr
				},
				success: css => {
					if ( request !== stylingRequest ) {
						return;
					}
					handleChangeStylingSuccess( css, requestUpdateCount );
					setSelectPlaceholderColor();
				},
				error: ( xhr, textStatus ) => {
					if ( 'abort' === textStatus ) {
						// A newer request replaced this one, and it already includes these values.
						return;
					}
					// These values were not applied, so the next change must send them to the server.
					livePreview.values = {};
				}
			} );
		}

		/**
		 * Update the CSS used for the preview on the edit page when a styling input has been updated.
		 *
		 * @param {string} css                The response from the frm_change_styling request.
		 * @param {number} requestUpdateCount The live preview update count when the request was sent.
		 * @return {void}
		 */
		function handleChangeStylingSuccess( css, requestUpdateCount ) {
			// Validate the string response. A valid output will include rules with .with_frm_style
			if ( ! css.includes( '.with_frm_style' ) ) {
				// Handle error (possibly a permission error, or an outdated nonce).
				alert( css );
				return;
			}
			document.getElementById( 'this_css' ).innerHTML = css;

			livePreview.vars.forEach( ( { updateCount }, name ) => {
				if ( updateCount <= requestUpdateCount ) {
					livePreview.vars.delete( name );
				}
			} );
			renderLiveVars();
		}

		/**
		 * Possibly pop up with a warning that "text will not display correctly if the field height is too small relative to the field padding and text size".
		 * This can be triggered when modifying font size, height, and padding.
		 *
		 * @return {void}
		 */
		function textSquishCheck() {
			if ( null !== frmDom.util.getCookie( 'frm-style-text-squish-check' ) ) {
				return;
			}
			const height = document.getElementById( 'frm_field_height' ).value.replace( /\D/g, '' );
			const paddingEntered = document.getElementById( 'frm_field_pad' ).value.split( ' ' );
			const paddingCount = paddingEntered.length;

			frmDom.util.setCookie( 'frm-style-text-squish-check', 1, 30 );

			// If too many or too few padding entries, leave now
			if ( paddingCount === 0 || paddingCount > 4 || height === '' ) {
				return;
			}

			const size = document.getElementById( 'frm_field_font_size' ).value.replace( /\D/g, '' );
			// Get the top and bottom padding from entered values
			const paddingTop = paddingEntered[ 0 ].replace( /\D/g, '' );
			let paddingBottom = paddingTop;
			if ( paddingCount >= 3 ) {
				paddingBottom = paddingEntered[ 2 ].replace( /\D/g, '' );
			}

			// Check if there is enough space for text
			const textSpace = height - size - paddingTop - paddingBottom - 3;
			if ( textSpace < 0 ) {
				frmAdminBuild.infoModal( frm_admin_js.css_invalid_size );
			}
		}

		/**
		 * When the Collapse icons are updated, sync the dropdown.
		 * Otherwise the previously selected value will still appear as the selected value.
		 *
		 * @return {void}
		 */
		jQuery( document ).on( 'change', '.frm-dropdown-menu input[type="radio"]', function() {
			trackUnsavedChange();

			const radio = this;
			const btnGrp = radio.closest( '.btn-group' );
			const btnId = btnGrp.getAttribute( 'id' );

			const select = document.getElementById( btnId.replace( '_select', '' ) );
			if ( select ) {
				select.value = radio.value;
			}

			jQuery( btnGrp ).children( 'button' ).html( `${ radio.nextElementSibling.innerHTML } <b class="caret"></b>` );

			const activeItem = btnGrp.querySelector( '.dropdown-item.active' );
			if ( activeItem ) {
				activeItem.classList.remove( 'active' );
			}

			radio.closest( '.dropdown-item' ).classList.add( 'active' );
		} );

		if ( frm_admin_js.requireAccordionTitleClickListener ) {
			document.querySelectorAll( '.styling_settings h3.accordion-section-title' ).forEach( el => {
				el.addEventListener( 'click', event => {
					if ( ! event.target.closest( 'button' ) ) {
						el.querySelector( 'button' ).click();
					}
				} );
			} );
		}
	}

	/**
	 * @param {HTMLElement} input
	 * @param {HTMLElement} container
	 * @return {void}
	 */
	function checkFloatingLabelsForStyles( input, container ) {
		if ( ! container ) {
			container = input.closest( '.frm_inside_container' );
		}

		const shouldFloatTop = input.value || document.activeElement === input;

		container.classList.toggle( 'frm_label_float_top', shouldFloatTop );

		if ( 'SELECT' !== input.tagName ) {
			return;
		}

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

	/**
	 * @return {void}
	 */
	function initPosClass() {
		const positionSetting = document.getElementById( 'frm_position' );

		jQuery( positionSetting ).on( 'change', setPosClass );

		// Trigger label position option on load.
		const changeEvent = document.createEvent( 'HTMLEvents' );
		changeEvent.initEvent( 'change', true, false );
		positionSetting.dispatchEvent( changeEvent );
	}

	/**
	 * Update label container classes when the label "Position" setting is changed.
	 *
	 * @return {void}
	 */
	function setPosClass() {
		/*jshint validthis:true */
		let { value } = this;
		if ( value === 'none' ) {
			value = 'top';
		} else if ( value === 'no_label' ) {
			value = 'none';
		}

		document.getElementById( 'frm_style_preview' ).querySelectorAll( '.frm_form_field.frm-default-label-position, #frm_sample_form .frm_form_field' ).forEach( container => {
			const input = container.querySelector( ':scope > input, :scope > select, :scope > textarea' ); // Fields that support floating label should have a directly child input/textarea/select.
			const shouldForceTopStyling = 'inside' === value && ( ! input || 'hidden' === input.type ); // We do not want file upload to use floating labels, or inline datepickers, which both use hidden inputs.
			const currentValue = shouldForceTopStyling ? 'top' : value;

			container.classList.remove( 'frm_top_container', 'frm_left_container', 'frm_right_container', 'frm_none_container', 'frm_inside_container' );
			container.classList.add( `frm_${ currentValue }_container` );

			if ( 'inside' === currentValue ) {
				checkFloatingLabelsForStyles( input, container );
			}
		} );
	}

	/**
	 * @return {void}
	 */
	function initFloatingLabels() {
		[ 'focus', 'blur', 'change' ].forEach(
			eventName => frmDom.util.documentOn(
				eventName,
				'#frm_style_preview .frm_inside_container > input, #frm_style_preview .frm_inside_container > textarea, #frm_style_preview .frm_inside_container > select',
				event => checkFloatingLabelsForStyles( event.target ),
				true
			)
		);
	}

	/**
	 * The signature add on expects that validateFormSubmit is callable.
	 * Without this, drawing in a signature field triggers a "Uncaught ReferenceError: frmFrontForm is not defined" error.
	 * We don't want the validation to actually triggr, so just fill in an empty function.
	 *
	 * @return {void}
	 */
	function fillMissingSignatureValidationFunction() {
		if ( window.__FRMSIG === undefined || window.frmFrontForm !== undefined ) {
			return;
		}

		window.frmFrontForm = { validateFormSubmit: () => {} };
	}

	/**
	 * Enable the datepicker in the sample form preview.
	 *
	 * @return {void}
	 */
	function initDatepickerSample() {
		// If flatpickr is defined, then is a recent version of Pro which handles the datepicker preview as it's a PRO feature.
		if ( 'undefined' !== typeof flatpickr ) {
			return;
		}

		const $sample = jQuery( '#datepicker_sample' );
		if ( $sample.length && 'function' === typeof $sample.datepicker ) {
			$sample.datepicker( { changeMonth: true, changeYear: true } );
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
		const changeSelectColor = select => {
			if ( select.options[ select.selectedIndex ]?.classList.contains( 'frm-select-placeholder' ) ) {
				select.style.setProperty( 'color', textColorDisabled, 'important' );
			} else {
				select.style.color = '';
			}
		};

		// Use a loop to iterate through each select element
		selects.forEach( select => {
			// Apply the color change to each select element
			changeSelectColor( select );

			// Add an event listener for future changes
			select.addEventListener( 'change', () => changeSelectColor( select ) );
		} );
	}

	// Hook into the styleInit function in formidable_admin.js
	wp.hooks.addAction( 'frm_style_editor_init', 'formidable', initEditPage );

	// Set a global object so these functions can be re-used in Pro.
	window.frmStylerFunctions = { getCardByStyleId, getStyleInputNameModalContent, trackUnsavedChange, stylerModal };
}() );
