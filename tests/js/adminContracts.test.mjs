import assert from 'node:assert/strict';
import { test } from 'node:test';
import { actions, filters, loadAdmin } from './adminHarness.mjs';

/*
 * admin.js hands its helpers to the page scripts (builder.js, form-settings.js, global-settings.js,
 * import-export.js) and to Pro and add-ons through window.frmAdminBuild. These lists pin every name
 * those scripts read, so moving code out of admin.js cannot drop one without a failing test.
 */

const PUBLIC_API = [
	'addMyEmailAddress',
	'adjustConditionalLogicOptionOrders',
	'applyZebraStriping',
	'callBuilderFeature',
	'clearSettingsBox',
	'confirmLinkClick',
	'customCSSInit',
	'deleteField',
	'downloadXML',
	'ensureFieldPreview',
	'ensureFieldSettings',
	'exportInit',
	'fieldUpdated',
	'fillDropdownOpts',
	'getAppendedLogicRow',
	'getChoiceNewValueAndLabel',
	'getFieldList',
	'getFieldsInRow',
	'getNewRowId',
	'globalSettingsInit',
	'hasBuilderFeature',
	'hooks',
	'inboxBannerInit',
	'inboxInit',
	'infoModal',
	'init',
	'initModal',
	'initTablistKeyboard',
	'installNewForm',
	'loadApiEmailForm',
	'maybeCollapseSettings',
	'moveFieldSettings',
	'offsetModalY',
	'panelInit',
	'pendingFieldHasLogic',
	'purifyHtml',
	'refreshWhenFieldSettingsLoad',
	'registerBuilderFeature',
	'settings',
	'settingsInit',
	'showSaveAndReloadModal',
	'solutionInit',
	'styleInit',
	'syncLayoutClasses',
	'syncTablistState',
	'toggleAddonState',
	'triggerLogicRowEvent',
	'triggerRemoveLogic',
];

const BUILDER_SHARED = [
	'$newFields',
	'addFormNameModalEvents',
	'addImageToOption',
	'adjustConditionalLogicOptionOrders',
	'adjustVisibilityValuesForEveryoneValues',
	'adminState',
	'builderForm',
	'builderPage',
	'callBuilderFeature',
	'clearSettingsBox',
	'confirmLinkClick',
	'countFieldTypeInForm',
	'deleteAllSelectedFieldGroups',
	'deleteTooltips',
	'deselectFields',
	'ensureFieldSettings',
	'fieldUpdated',
	'fieldsContainer',
	'fillDropdownOpts',
	'frmAdminJs',
	'getAppendedLogicRow',
	'getChoiceNewValueAndLabel',
	'getClassForBlock',
	'getEvenClassForSize',
	'getFieldIdsToDelete',
	'getFieldList',
	'getFieldsInRow',
	'getImageLabel',
	'getInputForIcon',
	'getLayoutClasses',
	'getMultipleOpts',
	'getNewRowId',
	'getSVGHref',
	'hideActiveFieldSettings',
	'hydrateBuilderSelect',
	'hydrateBuilderSelectsIn',
	'imagesAsOptions',
	'infoModal',
	'initModal',
	'initiateMultiselect',
	'isProductField',
	'makeTabbable',
	'markBuilderInitialized',
	'maybeHideQuantityProductFieldOption',
	'maybeHideShortcodes',
	'maybeRemoveMultiselectPopup',
	'moveFieldSettings',
	'popAllProductFields',
	'popProductFields',
	'preFormSave',
	'prepareLoadedFieldMarkup',
	'purifyHtml',
	'removeImageFromOption',
	'renumberPageBreaks',
	'showNameYourFormModal',
	'showSaveAndReloadModal',
	'showingLabelWithImage',
	'syncLayoutClasses',
	'triggerLogicRowEvent',
	'triggerSubmit',
	'unselectFieldGroups',
	'updateFieldGroupControls',
	'updateShortcodesPopupPosition',
	'usingSeparateValues',
	'validateRangeSettings',
];

const FORM_SETTINGS_SHARED = [
	'addFormNameModalEvents',
	'addImageToOption',
	'adjustVisibilityValuesForEveryoneValues',
	'adminState',
	'checkActiveAction',
	'clickTab',
	'div',
	'fieldUpdated',
	'frmAdminJs',
	'getAppendedLogicRow',
	'getNewRowId',
	'infoModal',
	'initAutocomplete',
	'initiateMultiselect',
	'isAtLimitForActionType',
	'maybeHideShortcodes',
	'preFormSave',
	'removeImageFromOption',
	'showInputIcon',
	'showNameYourFormModal',
	'triggerChange',
	'triggerLogicRowEvent',
	'triggerSubmit',
];

const GLOBAL_SETTINGS_SHARED = [
	'adminState',
	'confirmLinkClick',
	'fieldUpdated',
	'initTablistKeyboard',
	'initiateMultiselect',
	'installNewForm',
	'syncTablistState',
];

// Not functions: state, page elements and the jQuery wrapper.
const NOT_FUNCTIONS = [ '$newFields', 'adminState', 'builderForm', 'builderPage', 'fieldsContainer', 'frmAdminJs', 'hooks', 'settings' ];

/*
 * These run as event handlers or are called with .call(), and read the element from `this`.
 * An arrow function would lose it, so they must stay regular functions wherever they live.
 */
const USES_THIS = [ 'adjustVisibilityValuesForEveryoneValues', 'removeImageFromOption', 'moveFieldSettings' ];

let builderShared;
filters.frmAdminBuilder = [ () => ( {
	createBuilder( shared ) {
		builderShared = shared;
		return {};
	},
	pendingFieldHasLogic() {},
	refreshWhenFieldSettingsLoad() {},
} ) ];
const api = loadAdmin();

/**
 * The single payload object a page script received through a wp.hooks action.
 *
 * @param {string} name The action name.
 * @return {Object} The payload.
 */
function actionPayload( name ) {
	const action = actions.find( current => current.name === name );
	assert.ok( action, `${ name } was not fired.` );
	return action.args[ 0 ];
}

/**
 * Check an object has exactly the expected keys, each set, and functions where expected.
 *
 * @param {Object}   object   The object to check.
 * @param {string[]} expected The keys it must have.
 * @param {string}   label    Name used in failure messages.
 * @return {void}
 */
function assertContract( object, expected, label ) {
	assert.deepEqual( Object.keys( object ).toSorted(), [ ...expected ].toSorted(), `${ label } keys changed.` );
	expected.forEach( key => {
		assert.notEqual( object[ key ], undefined, `${ label }.${ key } is undefined.` );
		if ( ! NOT_FUNCTIONS.includes( key ) && 'div' !== key ) {
			assert.equal( typeof object[ key ], 'function', `${ label }.${ key } is not a function.` );
		}
		if ( USES_THIS.includes( key ) ) {
			assert.ok( object[ key ].prototype, `${ label }.${ key } must not be an arrow function.` );
		}
	} );
}

test( 'window.frmAdminBuild keeps every public key', () => {
	assertContract( api, PUBLIC_API, 'frmAdminBuild' );
	assert.deepEqual( Object.keys( api.hooks ).toSorted(), [ 'addAction', 'addFilter', 'applyFilters', 'doAction' ] );
	assert.deepEqual( Object.keys( api.settings.validate ).toSorted(), [ 'getRangeSettingsDefaults', 'validateField', 'validateNumberRangeSetting', 'validateRangeSettings', 'validateStepSetting' ] );
} );

test( 'the builder receives every helper it reads', () => {
	assert.ok( builderShared, 'createBuilder was not called.' );
	assertContract( builderShared, BUILDER_SHARED, 'createBuilder shared' );
} );

test( 'the form settings script receives every helper it reads', () => {
	api.settingsInit();
	assertContract( actionPayload( 'frmAdminFormSettingsInit' ), FORM_SETTINGS_SHARED, 'frmAdminFormSettingsInit' );
} );

test( 'the global settings script receives every helper it reads', () => {
	api.globalSettingsInit();
	assertContract( actionPayload( 'frmAdminGlobalSettingsInit' ), GLOBAL_SETTINGS_SHARED, 'frmAdminGlobalSettingsInit' );
} );

test( 'the import and export script receives search and multiselect set up', () => {
	api.exportInit();
	const { args } = actions.find( current => current.name === 'frmAdminImportExportInit' );
	assert.equal( args.length, 2 );
	args.forEach( arg => assert.equal( typeof arg, 'function' ) );
} );

test( 'the shared helpers are the same functions the public API exposes', () => {
	[ 'clearSettingsBox', 'confirmLinkClick', 'infoModal', 'initModal', 'moveFieldSettings', 'syncLayoutClasses', 'purifyHtml', 'fillDropdownOpts', 'showSaveAndReloadModal' ].forEach( key => {
		assert.equal( builderShared[ key ], api[ key ], `${ key } differs between the builder and frmAdminBuild.` );
	} );
	assert.equal( actionPayload( 'frmAdminGlobalSettingsInit' ).installNewForm, api.installNewForm );
} );

test( 'legacy window globals stay defined', () => {
	[ 'frm_show_div', 'frmCheckAll', 'frmCheckAllLevel', 'frmGetFieldValues', 'frmAdminBuildJS' ].forEach( name => {
		assert.equal( typeof window[ name ], 'function', `window.${ name } is missing.` );
	} );
} );
