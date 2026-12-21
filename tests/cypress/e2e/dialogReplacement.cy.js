// The wrapper the dialog script puts around the test email modal.
const getDialog = () => cy.get( '#frm-send-test-email-modal' ).closest( '.ui-dialog' );

// The dialog covers the overlay's centre. Check the exposed right edge instead.
const getExposedOverlay = () => cy.get( '.ui-widget-overlay' ).should( $overlay => {
	const doc = $overlay[ 0 ].ownerDocument;
	const { clientWidth, clientHeight } = doc.documentElement;
	expect( doc.elementFromPoint( clientWidth - 2, clientHeight / 2 ) ).to.equal( $overlay[ 0 ] );
} );

describe( 'Formidable modals without the jQuery UI dialog', () => {
	beforeEach( cy.login );

	it( 'loads js/admin/dialog.js in place of jQuery UI dialog, and a modal opens, centres and closes', () => {
		cy.visit( '/wp-admin/admin.php?page=formidable-settings&t=email_settings' );

		cy.get( 'script[src*="/js/admin/dialog.js"]' ).should( 'have.length', 1 );
		cy.get( 'script[src*="jquery/ui/dialog"]' ).should( 'not.exist' );
		cy.get( 'script[src*="jquery/ui/button"]' ).should( 'not.exist' );
		cy.get( 'script[src*="jquery/ui/resizable"]' ).should( 'not.exist' );
		cy.window().its( 'jQuery.ui.dialog.prototype.isFormidableDialog' ).should( 'be.true' );

		cy.get( '#frm-send-test-email' ).focus().click();

		getDialog().should( 'be.visible' ).and( 'have.class', 'frm-dialog' ).and( $dialog => {
			const { left, right, top } = $dialog[ 0 ].getBoundingClientRect();
			const { clientWidth } = $dialog[ 0 ].ownerDocument.documentElement;

			expect( Math.abs( left - ( clientWidth - right ) ), 'centred horizontally' ).to.be.lessThan( 2 );
			expect( top, 'inside the viewport' ).to.be.at.least( 0 );
			expect( $dialog[ 0 ].getBoundingClientRect().width ).to.equal( 400 );
		} );
		getDialog().should( 'have.attr', 'aria-modal', 'true' );
		getDialog().find( '.ui-dialog-titlebar' ).should( 'have.class', 'frm_hidden' );
		getExposedOverlay();
		cy.get( '#wpwrap' ).should( 'have.class', 'frm_overlay' );
		cy.focused().should( $focused => {
			expect( $focused.closest( '.ui-dialog' ), 'focus moves into the modal' ).to.have.length( 1 );
		} );

		cy.focused().type( '{esc}' );

		cy.get( '#frm-send-test-email-modal' ).should( 'not.be.visible' );
		cy.get( '.ui-widget-overlay' ).should( 'not.exist' );
		cy.get( '#wpwrap' ).should( 'not.have.class', 'frm_overlay' );
		cy.focused().should( 'have.id', 'frm-send-test-email' );

		// Clicking the overlay closes it too. Its right edge, since the admin bar covers the top.
		cy.get( '#frm-send-test-email' ).click();
		// Cypress checks the covered centre even for a right-edge click. The helper verifies the hit target.
		getExposedOverlay().click( 'right', { force: true } );
		cy.get( '#frm-send-test-email-modal' ).should( 'not.be.visible' );
	} );
} );
