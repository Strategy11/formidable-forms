/**
 * The Manage Styles tab renders each form's style dropdown with only its assigned option,
 * and copies the full option list from the #frm_style_assignment_options template the first
 * time the dropdown is focused or pressed. Only a dropdown that was changed gets a name, so
 * untouched rows are not submitted.
 */

const ROW_SELECT = '#manage_styles_settings tr:contains("Test Form") select[data-name]';

const openManageStyles = () => {
	cy.visit( '/wp-admin/admin.php?page=formidable-settings' );
	cy.get( '.frm-category-tabs' ).contains( 'a', 'Manage Styles' ).click();
	cy.get( '#manage_styles_settings' ).should( 'be.visible' );
};

const getTemplateOptionCount = () => cy.get( '#frm_style_assignment_options' ).then( $template => {
	return $template[ 0 ].content.querySelectorAll( 'option' ).length;
} );

describe( 'Manage Styles form assignment dropdowns', () => {
	before( () => {
		cy.login();
		cy.visit( '/wp-admin/admin.php?page=formidable' );
		cy.createNewForm();
	} );

	beforeEach( () => {
		cy.login();
		cy.viewport( 1280, 720 );
	} );

	after( () => {
		cy.login();
		cy.visit( '/wp-admin/admin.php?page=formidable' );
		cy.deleteForm();
	} );

	it( 'fills the list on demand, keeps the value, and submits only the changed row', () => {
		openManageStyles();

		getTemplateOptionCount().then( templateCount => {
			expect( templateCount ).to.be.greaterThan( 1 );

			cy.log( 'First render holds only the assigned option, with no name' );
			cy.get( ROW_SELECT ).find( 'option' ).should( 'have.length', 1 );
			cy.get( ROW_SELECT ).should( 'not.have.attr', 'name' );

			cy.log( 'Pressing the dropdown fills in the full list' );
			cy.get( ROW_SELECT ).trigger( 'pointerdown' );
			cy.get( ROW_SELECT ).find( 'option' ).should( 'have.length', templateCount );
			cy.get( ROW_SELECT ).should( 'not.have.attr', 'name' );

			cy.log( 'Changing the dropdown names it, other rows stay unnamed' );
			cy.get( ROW_SELECT ).select( 'Styling disabled' );
			cy.get( ROW_SELECT ).should( 'have.attr', 'name' ).and( 'match', /^style\[\d+\]$/ );
			cy.get( '#manage_styles_settings select[data-name][name]' ).should( 'have.length', 1 );
		} );

		cy.get( '#frm-publishing .button-primary' ).click();
		cy.get( '.frm_updated_message, .notice-success' ).should( 'exist' );

		openManageStyles();

		getTemplateOptionCount().then( templateCount => {
			cy.log( 'The saved assignment renders as the single option' );
			cy.get( ROW_SELECT ).find( 'option' ).should( 'have.length', 1 );
			cy.get( ROW_SELECT ).should( 'have.value', '' ).find( 'option' ).should( 'contain', 'Styling disabled' );

			cy.log( 'Focusing the dropdown fills in the full list and keeps the saved value' );
			cy.get( ROW_SELECT ).focus();
			cy.get( ROW_SELECT ).find( 'option' ).should( 'have.length', templateCount );
			cy.get( ROW_SELECT ).should( 'have.value', '' );
			cy.get( ROW_SELECT ).find( 'option:selected' ).should( 'contain', 'Styling disabled' );
			cy.get( ROW_SELECT ).should( 'not.have.attr', 'name' );

			cy.log( 'Focusing again does not duplicate the options' );
			cy.get( ROW_SELECT ).blur();
			cy.get( ROW_SELECT ).focus();
			cy.get( ROW_SELECT ).find( 'option' ).should( 'have.length', templateCount );
		} );
	} );
} );
