/**
 * Keep the Validation Messages section available while any of its rows apply,
 * even when the accordion itself is collapsed.
 *
 * @param {HTMLElement} row A setting whose visibility changed.
 */
export function updateValidationSection( row ) {
	const box = row.closest( '.frm_validation_box' );
	if ( box ) {
		box.parentElement.classList.toggle( 'frm_hidden', ! box.querySelector( ':scope > :not(.frm_hidden)' ) );
	}
}

function updateRow( row, control ) {
	const selected = control.type !== 'checkbox' || control.checked;
	const expected = row.dataset.frmSettingValue;
	const matches = expected === undefined ? control.value !== '' : control.value === expected;
	const visible = selected && matches;
	row.classList.toggle( 'frm_hidden', ! visible );
	updateValidationSection( row );
}

const selectWithDependencies = '.frm-single-settings[data-fid] select.frm_select_with_dependency';

// Older add-ons declare target IDs on the options of a select.
function updateSelectTargets( select ) {
	const panel = select.closest( '.frm-single-settings' );
	const selected = select.options[ select.selectedIndex ]?.dataset.dependency;
	select.querySelectorAll( 'option[data-dependency]:not([data-dependency-skip])' ).forEach( option => {
		const { dependency } = option.dataset;
		if ( ! dependency.startsWith( '#' ) ) {
			return;
		}
		const target = document.getElementById( dependency.slice( 1 ) );
		if ( target && panel.contains( target ) ) {
			target.classList.toggle( 'frm_hidden', selected !== dependency );
		}
	} );
}

function updateDependentSettings( { target } ) {
	if ( ! target.matches( 'input[type="checkbox"], input[type="radio"]:checked, select' ) ) {
		return;
	}
	if ( target.matches( selectWithDependencies ) ) {
		updateSelectTargets( target );
	}
	const panel = target.closest( '.frm-single-settings[data-fid]' );
	panel?.querySelectorAll( '[data-frm-setting-control]' ).forEach( row => {
		if ( row.dataset.frmSettingControl === target.name ) {
			updateRow( row, target );
		}
	} );
}

/**
 * Deferred settings may inherit unsaved values from controls in the placeholder.
 *
 * @param {HTMLElement} panel The mounted field settings.
 */
export function syncSettingDependencies( panel ) {
	panel.querySelectorAll( selectWithDependencies ).forEach( updateSelectTargets );
	const rows = panel.querySelectorAll( '[data-frm-setting-control]' );
	if ( ! rows.length ) {
		return;
	}
	const controls = new Map();
	panel.querySelectorAll( 'input[type="checkbox"], input[type="radio"]:checked, select' ).forEach( control => {
		controls.set( control.name, control );
	} );
	rows.forEach( row => {
		const control = controls.get( row.dataset.frmSettingControl );
		if ( control ) {
			updateRow( row, control );
		}
	} );
}

/**
 * Pro also bundles this listener for sites running an older Lite release.
 */
export function setupBuilderSettingDependencies() {
	const builder = document.getElementById( 'frm_builder_page' );
	if ( ! builder || builder.dataset.frmSettingDependenciesReady ) {
		return;
	}
	builder.dataset.frmSettingDependenciesReady = '1';
	builder.querySelectorAll( selectWithDependencies ).forEach( updateSelectTargets );
	builder.addEventListener( 'change', updateDependentSettings );
	wp.hooks.addAction( 'frm_field_settings_loaded', 'formidable-setting-dependencies', syncSettingDependencies );
}
