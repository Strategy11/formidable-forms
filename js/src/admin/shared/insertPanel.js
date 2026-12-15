/**
 * The "insert field / shortcode" side panel (#frm_adv_info) used on the builder, form settings
 * and view settings pages: shortcode insertion, the ids/keys switch and the custom HTML tab.
 */

const { showElement } = require( './toggles' );

const HTML_FIELD_IDS = [ 'after_html', 'before_html', 'submit_html', 'field_custom_html' ];

/**
 * For reverse compatibility. Check for fields that were
 * using the old sidebar.
 * @param {string} parentClass The parent CSS class selector.
 */
function maybeAddFieldSelection( parentClass ) {
	let i;
	const missingClass = jQuery( `${ parentClass } :not(.frm_has_shortcodes) .frm_not_email_message, ${ parentClass } :not(.frm_has_shortcodes) .frm_not_email_to, ${ parentClass } :not(.frm_has_shortcodes) .frm_not_email_subject` );
	for ( i = 0; i < missingClass.length; i++ ) {
		missingClass[ i ].parentNode.classList.add( 'frm_has_shortcodes' );
	}
}

function toggleAllowedHTML( input ) {
	let { id } = input;
	if ( id === undefined || id.includes( '-search-input' ) ) {
		return;
	}

	jQuery( '#frm-adv-info-tab' ).attr( 'data-fills', id.trim() );
	if ( input.classList.contains( 'field_custom_html' ) ) {
		id = 'field_custom_html';
	}

	if ( HTML_FIELD_IDS.includes( id ) ) {
		jQuery( `.frm_code_list li:not(.show_${ id })` ).addClass( 'frm_hidden' );
		jQuery( `.frm_code_list li.show_${ id }` ).removeClass( 'frm_hidden' );
	}
}

function toggleKeyID( switchTo, e ) {
	e.stopPropagation();
	jQuery( '.frm_code_list .frmids, .frm_code_list .frmkeys' ).addClass( 'frm_hidden' );
	jQuery( `.frm_code_list .${ switchTo }` ).removeClass( 'frm_hidden' );
	jQuery( '.frmids, .frmkeys' ).removeClass( 'current' );
	jQuery( `.${ switchTo }` ).addClass( 'current' );
}

/**
 * @param {Object}           deps
 * @param {HTMLElement|null} deps.builderPage       The builder page wrapper, when on the builder.
 * @param {Function}         deps.insertCode        Inserts a clicked shortcode.
 * @param {Function}         deps.insertFieldCode   Inserts a field shortcode from a dropdown.
 * @param {Function}         deps.maybeShowModal    Opens the shortcode modal for an input.
 * @param {Function}         deps.resetLogicBuilder Resets the conditional shortcode builder.
 * @param {Function}         deps.setLogicExample   Updates the conditional shortcode example.
 * @param {Function}         deps.showInputIcon     Adds the shortcode icon to inputs.
 * @param {Function}         deps.showShortcodes    Opens the shortcode popup.
 * @return {Object} panelInit.
 */
function createInsertPanel( { builderPage, insertCode, insertFieldCode, maybeShowModal, resetLogicBuilder, setLogicExample, showInputIcon, showShortcodes } ) {
	function panelInit() {
		jQuery( '.frm_wrap, #postbox-container-1' ).on( 'click', '.frm_insert_code', insertCode );
		jQuery( document ).on( 'change', '.frm_insert_val', function() {
			insertFieldCode( jQuery( this ).data( 'target' ), jQuery( this ).val() );
			jQuery( this ).val( '' );
		} );

		jQuery( document ).on( 'click change', '[name="frm-id-key-condition"]', resetLogicBuilder );
		jQuery( document ).on( 'keyup change', '.frm-build-logic', setLogicExample );

		showInputIcon();
		jQuery( document ).on( 'frmElementAdded', function( event, parentEle ) {
			/* This is here for add-ons to trigger */
			showInputIcon( parentEle );
		} );
		jQuery( document ).on( 'mousedown', '.frm-show-box', showShortcodes );

		const settingsPage = document.getElementById( 'form_settings_page' );
		const viewPage = document.body.classList.contains( 'post-type-frm_display' );
		const insertFieldsTab = document.getElementById( 'frm_insert_fields_box_tab' );

		if ( settingsPage || viewPage || builderPage ) {
			jQuery( document ).on( 'focusin', 'form input, form textarea', function( e ) {
				let htmlTab;
				e.stopPropagation();
				maybeShowModal( this );

				if ( jQuery( this ).is( ':not(:submit, input[type=button], .frm-search-input, input[type=checkbox])' ) ) {
					if ( jQuery( e.target ).closest( '#frm_adv_info' ).length ) {
						// Don't trigger for fields inside of the modal.
						return;
					}

					if ( settingsPage || builderPage ) {
						/* form settings page */
						htmlTab = jQuery( '#frm_html_tab' );
						if ( jQuery( this ).closest( '#html_settings' ).length > 0 ) {
							htmlTab.show();
							htmlTab.siblings().hide();
							jQuery( '#frm_html_tab a' ).trigger( 'click' );
							toggleAllowedHTML( this );
						} else {
							showElement( jQuery( '.frm-category-tabs li' ) );
							insertFieldsTab.click();
							htmlTab.hide();
							htmlTab.siblings().show();
						}
					} else if ( viewPage ) {
						const event = new CustomEvent( 'frm_legacy_views_handle_field_focus' );
						event.frmData = { idAttrValue: this.id };
						document.dispatchEvent( event );
					}
				}
			} );
		}

		jQuery( '.frm_wrap, #postbox-container-1' ).on( 'mousedown', '#frm_adv_info a, .frm_field_list a', function( e ) {
			e.preventDefault();
		} );

		const customPanel = jQuery( '#frm_adv_info' );
		customPanel.on( 'click', '.subsubsub a.frmids', function( e ) {
			toggleKeyID( 'frmids', e );
		} );
		customPanel.on( 'click', '.subsubsub a.frmkeys', function( e ) {
			toggleKeyID( 'frmkeys', e );
		} );
	}

	return { panelInit };
}

module.exports = {
	createInsertPanel,
	maybeAddFieldSelection,
	toggleAllowedHTML,
};
