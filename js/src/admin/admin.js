/**
 * Builds window.frmAdminBuild, loaded on every Formidable admin screen.
 *
 * This file only wires modules together and routes each screen to its init. The code lives in:
 * - shared/       Helpers used on more than one screen (modals, tabs, toggles, tooltips, field
 *                 selection and deletion, form actions, inbox, templates, page chrome...).
 * - builder/      The form builder, loaded through builder.js and the frmAdminBuilder filter.
 * - settings/     Field setting validation.
 * - form-settings.js, global-settings.js, import-export.js, styles.js: one script per screen,
 *                 each listening for the action its init below fires.
 */

/**
 * Internal dependencies
 */
// Dropdowns, tooltips and multiselects come first, so window.bootstrap is there for everything below.
const { installBootstrap } = require( './bootstrap' );
installBootstrap();

const { checkActiveAction, isAtLimitForActionType } = require( './formActions' );
const { validateField } = require( './settings/validateField' );
const { getRangeSettingsDefaults, validateNumberRangeSetting, validateStepSetting, validateRangeSettings } = require( './settings/validateRangeSettings' );
const { initShowBoxIconSwap } = require( './showBoxIconSwap' );
const { hydrateBuilderSelect, hydrateBuilderSelectsIn } = require( './sharedSelectOptions' );
const { renderDropdownPreview } = require( './fieldPreview' );
// Fields that are still waiting for their preview, either over ajax or from page data.
const { UNRENDERED_FIELD_SELECTOR } = require( './fieldPreviewSelectors' );
const { maybeCollapseSettings } = require( './collapsibleSettings' );

const { toggleAddonState, initAddonButtons } = require( './shared/addons' );
const { convertBootstrapMarkup } = require( './shared/bootstrapCompat' );
const { initCopyShortcodeButtons } = require( './shared/copyShortcode' );
const { removeWPUnload, stopPropagation, triggerChange, triggerEvent, triggerSubmit } = require( './shared/events' );
const { createFieldDeletion, getFieldIdsToDelete, renumberPageBreaks } = require( './shared/fieldDeletion' );
const { getChoiceNewValueAndLabel, isProductField } = require( './shared/fields' );
const { createFieldSelection, makeTabbable, prepareLoadedFieldMarkup } = require( './shared/fieldSelection' );
const { createFormSave, preFormSave } = require( './shared/formSave' );
const { focusSearchBox } = require( './shared/formSwitcher' );
const { addImageToOption, removeImageFromOption } = require( './shared/imageOptions' );
const { addMyEmailAddress, inboxBannerInit, inboxInit, initAddMyEmailAddress, loadApiEmailForm } = require( './shared/inbox' );
const { createInsertPanel, maybeAddFieldSelection } = require( './shared/insertPanel' );
const { getAppendedLogicRow, getNewRowId, triggerLogicRowEvent } = require( './shared/logicRows' );
const { createModals, offsetModalY, showSaveAndReloadModal } = require( './shared/modals' );
const { addMultiselectLabelListener, adjustVisibilityValuesForEveryoneValues, initiateMultiselect } = require( './shared/multiselect' );
const { addAdminFooterLinks, addEmbedIdsFilter, applyZebraStriping, initDismissibleWarnings, initDropdowns, initSaleBanner, initShortcodeBox, initSmallScreenNotice } = require( './shared/pageChrome' );
const { createTabs, initTablistKeyboard, syncTablistState } = require( './shared/tabs' );
const { installNewForm, installTemplate, trashTemplate } = require( './shared/templates' );
const { hideShowItem, initSelectDependencies, toggleFormOpts, toggleItem } = require( './shared/toggles' );
const { deleteTooltips, initTooltips } = require( './shared/tooltips' );
const { createWidgets, initAutocomplete } = require( './shared/widgets' );

require( './license' );
require( './shared/legacyGlobals' );

// Copy buttons can appear on any Formidable admin screen, so listen before any screen init runs.
initCopyShortcodeButtons();

window.frmAdminBuildJS = function() {
	const frmAdminJs = frm_admin_js;
	const builderScreen = wp.hooks.applyFilters( 'frmAdminBuilder', null );
	const { div } = frmDom;

	const fieldsContainer = document.getElementById( 'frm-show-fields' );
	const $newFields = jQuery( fieldsContainer );
	const builderForm = document.getElementById( 'new_fields' );
	const adminState = {
		fieldsUpdated: 0,
		thisFormId: 0,
		activeSettingsPanel: null,
	};
	const thisForm = document.getElementById( 'form_id' );

	if ( thisForm ) {
		adminState.thisFormId = thisForm.value;
	}

	const builderPage = document.getElementById( 'frm_builder_page' );

	/**
	 * Builder features whose code lives outside Lite core, keyed by feature name.
	 * Pro registers its own versions. With an older Pro, Lite's compat bundle registers the original code.
	 *
	 * @since x.x
	 * @type {Map<string, Object>}
	 */
	const builderFeatures = new Map();

	/**
	 * Calls that buildInit makes on a feature when the builder starts. A feature that registers
	 * after buildInit already ran gets the same call when it registers.
	 *
	 * @since x.x
	 * @type {Object<string, string>}
	 */
	const BUILDER_FEATURE_INIT_CALLS = {
		page_section_chrome: 'toggleSectionHolder',
	};
	let builderInitialized = false;

	/**
	 * Register the code for a builder feature. The first registration for a key wins.
	 *
	 * @since x.x
	 * @param {string} key  The feature key, like 'calc_box'.
	 * @param {Object} impl An object of functions. It binds its own event handlers when it registers.
	 * @return {boolean} True when this impl was registered.
	 */
	function registerBuilderFeature( key, impl ) {
		if ( 'string' !== typeof key || ! impl || 'object' !== typeof impl || builderFeatures.has( key ) ) {
			return false;
		}

		builderFeatures.set( key, impl );

		const initCall = BUILDER_FEATURE_INIT_CALLS[ key ];
		if ( builderInitialized && initCall ) {
			callBuilderFeature( key, initCall );
		}

		return true;
	}

	/**
	 * @since x.x
	 * @param {string} key The feature key.
	 * @return {boolean} True when code is registered for the feature.
	 */
	function hasBuilderFeature( key ) {
		return builderFeatures.has( key );
	}

	/**
	 * Call a function of a registered builder feature.
	 *
	 * @since x.x
	 * @param {string} key    The feature key.
	 * @param {string} fnName The function name in the registered impl.
	 * @param {...*}   fnArgs Arguments for the function.
	 * @return {*} The function's return value, or undefined when nothing is registered.
	 */
	function callBuilderFeature( key, fnName, ...fnArgs ) {
		const impl = builderFeatures.get( key );
		if ( ! impl || 'function' !== typeof impl[ fnName ] ) {
			return;
		}
		return impl[ fnName ]( ...fnArgs );
	}

	const {
		clearSettingsBox,
		deselectFields,
		ensureFieldSettings,
		getDefaultFieldSettings,
		hideActiveFieldSettings,
		maybeRemoveMultiselectPopup,
		moveFieldSettings,
		unselectFieldGroups,
	} = createFieldSelection( { adminState, builderForm, builderPage, builderScreen, fieldsContainer } );
	const {
		getClassForBlock,
		getEvenClassForSize,
		getFieldsInRow,
		getLayoutClasses,
		syncLayoutClasses,
		updateFieldGroupControls,
	} = require( './fieldLayout' )( { UNRENDERED_FIELD_SELECTOR, adminState, builderPage, ensureFieldSettings, makeTabbable, moveFieldSettings } );
	const {
		getFieldList,
		popAllProductFields,
		popProductFields,
	} = require( './calculationFields' )();

	const {
		adjustConditionalLogicOptionOrders,
		fillDropdownOpts,
		getImageLabel,
		getMultipleOpts,
		imagesAsOptions,
		purifyHtml,
		showingLabelWithImage,
		usingSeparateValues,
	} = require( './fieldChoices' )( { callBuilderFeature, ensureFieldSettings, frmAdminJs, isProductField, builderScreen, renderDropdownPreview } );
	const {
		initModal,
		initUpgradeModal,
		populateUpgradeTab,
		showBasicModal,
		showInputIcon,
	} = require( './upgradeDialogs' )( { maybeAddFieldSelection } );
	const {
		checkContextualShortcode,
		getContextualShortcodes,
		getInputForIcon,
		getSVGHref,
		hideShortcodes,
		insertCode,
		insertFieldCode,
		maybeHideShortcodes,
		maybeShowModal,
		resetLogicBuilder,
		setLogicExample,
		showShortcodes,
		updateShortcodesPopupPosition,
	} = require( './shortcodes' )( { builderPage, frmAdminJs, triggerChange, triggerEvent } );
	const searchContent = require( './search' )( checkContextualShortcode );

	frmAdminJs.contextualShortcodes = getContextualShortcodes();

	const { confirmClick, confirmLinkClick, infoModal, initBulkDeleteConfirm } = createModals( { initModal, purifyHtml } );
	const { addFormNameModalEvents, fieldUpdated, showNameYourFormModal } = createFormSave( { adminState, initModal } );
	const { clickNewTab, clickTab } = createTabs( { clearSettingsBox, hideShortcodes } );
	const { bindFormActionsKeyboardHandlers, clickWidget, removeThisTag } = createWidgets( { callBuilderFeature, confirmLinkClick, fieldUpdated, initiateMultiselect, showInputIcon } );
	const {
		countFieldTypeInForm,
		deleteAllSelectedFieldGroups,
		deleteField,
		deleteFieldConfirmed,
		maybeHideQuantityProductFieldOption,
	} = createFieldDeletion( { $newFields, adminState, builderScreen, callBuilderFeature, fieldsContainer, getDefaultFieldSettings, popAllProductFields, syncLayoutClasses } );
	const { panelInit } = createInsertPanel( { builderPage, insertCode, insertFieldCode, maybeShowModal, resetLogicBuilder, setLogicExample, showInputIcon, showShortcodes } );

	/**
	 * Delegated handlers for links and buttons that can appear on any Formidable screen.
	 *
	 * @return {void}
	 */
	function bindSharedHandlers() {
		const wrapClass = jQuery( '.wrap, .frm_wrap' );
		const confirmModal = document.getElementById( 'frm_confirm_modal' );

		jQuery( confirmModal ).on( 'click', '[data-deletefield]', deleteFieldConfirmed );
		jQuery( confirmModal ).on( 'click', '[data-removeid]', removeThisTag );
		jQuery( confirmModal ).on( 'click', '[data-trashtemplate]', trashTemplate );

		wrapClass.on( 'click', '.frm_remove_tag, .frm_remove_form_action', removeThisTag );
		wrapClass.on( 'click', 'a[data-frmverify]', confirmClick );
		wrapClass.on( 'click', 'a[data-frmtoggle]', toggleItem );
		wrapClass.on( 'click', 'a[data-frmhide], a[data-frmshow]', hideShowItem );
		wrapClass.on( 'change', 'input[data-frmhide], input[data-frmshow]', hideShowItem );
		wrapClass.on( 'click', '.widget-top,a.widget-action', clickWidget );
		bindFormActionsKeyboardHandlers( wrapClass );

		initTooltips( wrapClass );
		initBulkDeleteConfirm();
	}

	/**
	 * The tab links on settings pages and in the builder sidebar.
	 *
	 * @return {void}
	 */
	function bindTabs() {
		jQuery( document ).on( 'click', '#frm-nav-tabs a', clickNewTab );
		jQuery( '.post-type-frm_display .frm-nav-tabs a, .frm-category-tabs a' ).on( 'click', function() {
			const showUpgradeTab = this.classList.contains( 'frm_show_upgrade_tab' );
			if ( this.classList.contains( 'frm_noallow' ) && ! showUpgradeTab ) {
				return;
			}

			if ( showUpgradeTab && this.classList.contains( 'frm_show_expired_modal' ) ) {
				wp.hooks.doAction( 'frm_show_expired_modal', this );
				return false;
			}

			if ( showUpgradeTab ) {
				populateUpgradeTab( this );
			}

			clickTab( this );
			return false;
		} );
		clickTab( jQuery( '.frm-category-tabs .starttab a' ), 'auto' );
	}

	/**
	 * Search boxes: the entries form filter and the .frm-auto-search inputs.
	 *
	 * @return {void}
	 */
	function bindSearch() {
		// submit the search form with dropdown
		jQuery( document ).on( 'click', '#frm-fid-search-menu a', function() {
			const val = this.id.replace( 'fid-', '' );
			jQuery( 'select[name="fid"]' ).val( val );
			triggerSubmit( document.getElementById( 'posts-filter' ) );
			return false;
		} );

		jQuery( '.frm_select_box' ).on( 'click focus', function() {
			this.select();
		} );

		jQuery( document ).on( 'input search change', '.frm-auto-search:not(#frm-form-templates-page #template-search-input)', searchContent );
		jQuery( document ).on( 'focusin click', '.frm-auto-search', stopPropagation );
		const autoSearch = jQuery( '.frm-auto-search' );
		if ( autoSearch.val() !== '' ) {
			autoSearch.trigger( 'keyup' );
		}
	}

	return {
		...builderScreen?.createBuilder( {
			adminState,
			callBuilderFeature,
			markBuilderInitialized() {
				builderInitialized = true;
			},
			$newFields,
			addFormNameModalEvents,
			addImageToOption,
			adjustConditionalLogicOptionOrders,
			adjustVisibilityValuesForEveryoneValues,
			builderForm,
			builderPage,
			clearSettingsBox,
			confirmLinkClick,
			countFieldTypeInForm,
			deleteAllSelectedFieldGroups,
			deleteTooltips,
			deselectFields,
			ensureFieldSettings,
			fieldUpdated,
			fieldsContainer,
			fillDropdownOpts,
			frmAdminJs,
			getAppendedLogicRow,
			getChoiceNewValueAndLabel,
			getClassForBlock,
			getEvenClassForSize,
			getFieldIdsToDelete,
			getFieldList,
			getFieldsInRow,
			getImageLabel,
			getInputForIcon,
			getLayoutClasses,
			getMultipleOpts,
			getNewRowId,
			getSVGHref,
			hideActiveFieldSettings,
			hydrateBuilderSelect,
			hydrateBuilderSelectsIn,
			imagesAsOptions,
			infoModal,
			initModal,
			initiateMultiselect,
			isProductField,
			makeTabbable,
			maybeHideQuantityProductFieldOption,
			maybeHideShortcodes,
			maybeRemoveMultiselectPopup,
			moveFieldSettings,
			popAllProductFields,
			popProductFields,
			preFormSave,
			prepareLoadedFieldMarkup,
			purifyHtml,
			removeImageFromOption,
			renumberPageBreaks,
			showNameYourFormModal,
			showSaveAndReloadModal,
			showingLabelWithImage,
			syncLayoutClasses,
			triggerLogicRowEvent,
			triggerSubmit,
			unselectFieldGroups,
			updateFieldGroupControls,
			updateShortcodesPopupPosition,
			usingSeparateValues,
			validateRangeSettings,
		} ),
		init() {
			require( './livePreview' ).initLivePreview( { refreshFieldPreview: window.frmAdminBuild.refreshFieldPreview } );
			initAddMyEmailAddress();
			addAdminFooterLinks();
			initDropdowns();
			jQuery( '#frm_bs_dropdown:not(.open) a' ).on( 'click', focusSearchBox );

			if ( adminState.thisFormId === undefined ) {
				adminState.thisFormId = jQuery( document.getElementById( 'form_id' ) ).val();
			}

			initDismissibleWarnings();

			frmAdminBuild.inboxBannerInit();

			if ( $newFields.length > 0 ) {
				// only load this on the form builder page
				frmAdminBuild.buildInit();
			} else if ( document.getElementById( 'frm_notification_settings' ) !== null ) {
				// only load on form settings page
				frmAdminBuild.settingsInit();
			} else if ( document.getElementById( 'frm_styling_form' ) !== null ) {
				// load styling settings js
				frmAdminBuild.styleInit();
			} else if ( document.getElementById( 'form_global_settings' ) !== null ) {
				// global settings page
				frmAdminBuild.globalSettingsInit();
			} else if ( document.getElementById( 'frm_export_xml' ) !== null ) {
				// import/export page
				frmAdminBuild.exportInit();
			} else if ( null !== document.querySelector( '.frm-inbox-wrapper' ) ) {
				// Dashboard page inbox.
				frmAdminBuild.inboxInit();
			} else if ( document.getElementById( 'frm-welcome' ) !== null ) {
				// Solution install page
				frmAdminBuild.solutionInit();
			} else {
				initAutocomplete();

				jQuery( '[data-frmprint]' ).on( 'click', function() {
					window.print();
					return false;
				} );
			}

			jQuery( document ).on( 'change', 'select[data-toggleclass], input[data-toggleclass]', toggleFormOpts );
			initSelectDependencies();

			const $advInfo = jQuery( document.getElementById( 'frm_adv_info' ) );
			if ( $advInfo.length > 0 || jQuery( '.frm_field_list' ).length > 0 ) {
				// only load on the form, form settings, and view settings pages
				frmAdminBuild.panelInit();
			}

			bindSharedHandlers();
			initUpgradeModal();
			frmDom.util.documentOn( 'click', '[data-modal-title]', showBasicModal );

			// used on build, form settings, and view settings
			initShortcodeBox();

			bindTabs();
			bindSearch();

			// Initialize Formidable Connection.
			FrmFormsConnect.init();

			initAddonButtons();

			// prevent annoying confirmation message from WordPress
			jQuery( 'button, input[type=submit]' ).on( 'click', removeWPUnload );

			addMultiselectLabelListener();
			addEmbedIdsFilter();
			initSmallScreenNotice();
			initSaleBanner();
		},

		settingsInit() {
			wp.hooks.doAction( 'frmAdminFormSettingsInit', {
				addFormNameModalEvents,
				addImageToOption,
				adjustVisibilityValuesForEveryoneValues,
				adminState,
				checkActiveAction,
				clickTab,
				div,
				fieldUpdated,
				frmAdminJs,
				getAppendedLogicRow,
				getNewRowId,
				infoModal,
				initAutocomplete,
				initiateMultiselect,
				isAtLimitForActionType,
				maybeHideShortcodes,
				preFormSave,
				removeImageFromOption,
				showInputIcon,
				showNameYourFormModal,
				triggerChange,
				triggerLogicRowEvent,
				triggerSubmit,
			} );
		},

		panelInit,
		inboxInit,

		solutionInit() {
			jQuery( document ).on( 'submit', '#frm-new-template', installTemplate );
		},

		styleInit() {
			const $previewWrapper = jQuery( '.frm_image_preview_wrapper' );
			$previewWrapper.on( 'click', '.frm_choose_image_box', addImageToOption );
			$previewWrapper.on( 'click', '.frm_remove_image_option', removeImageFromOption );

			wp.hooks.doAction( 'frm_style_editor_init' );
		},

		customCSSInit() {
			console.warn( 'Calling frmAdminBuild.customCSSInit is deprecated.' );
		},

		globalSettingsInit() {
			wp.hooks.doAction( 'frmAdminGlobalSettingsInit', {
				adminState,
				confirmLinkClick,
				fieldUpdated,
				initTablistKeyboard,
				initiateMultiselect,
				installNewForm,
				syncTablistState,
			} );
		},

		exportInit() {
			wp.hooks.doAction( 'frmAdminImportExportInit', searchContent, initiateMultiselect );
		},

		inboxBannerInit,

		/* remove conditional logic if the field doesn't exist */
		triggerRemoveLogic( fieldID, metaName ) {
			jQuery( `#frm_logic_${ fieldID }_${ metaName } .frm_remove_tag` ).trigger( 'click' );
		},

		downloadXML( controller, ids, isTemplate ) {
			let url = `${ ajaxurl }?action=frm_${ controller }_xml&ids=${ ids }`;
			if ( isTemplate !== null ) {
				url = `${ url }&is_template=${ isTemplate }`;
			}
			location.href = url;
		},

		/**
		 * @since 5.0.04
		 */
		hooks: {
			applyFilters( hookName, ...args ) {
				return wp.hooks.applyFilters( hookName, ...args );
			},
			addFilter( hookName, callback, priority ) {
				return wp.hooks.addFilter( hookName, 'formidable', callback, priority );
			},
			doAction( hookName, ...args ) {
				return wp.hooks.doAction( hookName, ...args );
			},
			addAction( hookName, callback, priority ) {
				return wp.hooks.addAction( hookName, 'formidable', callback, priority );
			}
		},

		/**
		 * @since 6.32
		 */
		settings: {
			validate: {
				validateField,
				getRangeSettingsDefaults,
				validateNumberRangeSetting,
				validateStepSetting,
				validateRangeSettings,
			},
		},

		clearSettingsBox,
		deleteField,
		moveFieldSettings,
		syncLayoutClasses,
		ensureFieldPreview( fieldId ) {
			return builderScreen?.renderFieldPreviewNow( fieldId ) ?? null;
		},
		pendingFieldHasLogic: builderScreen?.pendingFieldHasLogic,
		refreshWhenFieldSettingsLoad: builderScreen?.refreshWhenFieldSettingsLoad,
		registerBuilderFeature,
		hasBuilderFeature,
		callBuilderFeature,
		getFieldList,
		ensureFieldSettings,
		getNewRowId,
		getFieldsInRow,
		triggerLogicRowEvent,
		getAppendedLogicRow,
		getChoiceNewValueAndLabel,
		fieldUpdated,
		syncTablistState,
		initTablistKeyboard,
		applyZebraStriping,
		initModal,
		infoModal,
		offsetModalY,
		adjustConditionalLogicOptionOrders,
		installNewForm,
		toggleAddonState,
		purifyHtml,
		loadApiEmailForm,
		addMyEmailAddress,
		fillDropdownOpts,
		showSaveAndReloadModal,
		confirmLinkClick,
		maybeCollapseSettings,
	};
};

window.frmAdminBuild = frmAdminBuildJS();

jQuery( document ).ready(
	() => {
		frmAdminBuild.init();
		initShowBoxIconSwap();
		convertBootstrapMarkup();
	}
);
