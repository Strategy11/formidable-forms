/**
 * Tabs: the anchor tabs on settings pages and in the builder sidebar, and radio-backed tablists.
 */

/**
 * Hides the tab panels in a container, apart from the one the clicked tab points at.
 * The active panel is matched by its literal id or class name so the tab href is never
 * turned into a selector.
 *
 * @since 6.34
 * @param {HTMLElement} container Element holding the tab panels as direct children.
 * @param {string}      targetId  Tab anchor with the leading # removed.
 * @return {void}
 */
function hideOtherTabPanels( container, targetId ) {
	Array.from( container.children ).forEach( child => {
		if ( child.classList.contains( 'tabs-panel' ) && child.id !== targetId && ! child.classList.contains( targetId ) ) {
			child.style.display = 'none';
		}
	} );
}

/**
 * Shows a tab panel.
 * Panels are also hidden by the frm_hidden class in the markup, so the inline display has to be
 * set to a visible value. Clearing it would leave that class rule in charge and the panel empty.
 *
 * @since 6.34
 * @param {HTMLElement} panel Tab panel to show.
 * @return {void}
 */
function showTabPanel( panel ) {
	panel.style.display = 'block';
}

/**
 * Syncs aria-selected and the roving tabindex of a radio-backed tablist with its checked radio.
 * The Tab stop is the checked tab, or the first visible tab when the checked one is hidden.
 *
 * @param {HTMLElement} tablist
 * @return {void}
 */
function syncTablistState( tablist ) {
	const tabs = Array.from( tablist.querySelectorAll( 'label[role="tab"]' ) );
	const visibleTabs = tabs.filter( label => ! label.classList.contains( 'frm_hidden' ) );
	const tabStop = visibleTabs.find( label => label.control.checked ) || visibleTabs[ 0 ];

	tabs.forEach( label => {
		label.setAttribute( 'aria-selected', label.control.checked ? 'true' : 'false' );
		label.setAttribute( 'tabindex', label === tabStop ? '0' : '-1' );
	} );
}

/**
 * Adds Enter, Space, arrow, Home and End key support to a tablist of radio labels.
 *
 * @param {HTMLElement} tablist
 * @return {void}
 */
function initTablistKeyboard( tablist ) {
	tablist.addEventListener( 'keydown', function( event ) {
		const tabs = Array.from( tablist.querySelectorAll( 'label[role="tab"]:not(.frm_hidden)' ) );
		const index = tabs.indexOf( event.target.closest( 'label' ) );
		if ( -1 === index ) {
			return;
		}

		let target;
		switch ( event.key ) {
			case 'Enter':
			case ' ':
				target = tabs[ index ];
				break;
			case 'ArrowRight':
				target = tabs[ ( index + 1 ) % tabs.length ];
				break;
			case 'ArrowLeft':
				target = tabs[ ( index + tabs.length - 1 ) % tabs.length ];
				break;
			case 'Home':
				target = tabs[ 0 ];
				break;
			case 'End':
				target = tabs[ tabs.length - 1 ];
				break;
			default:
				return;
		}

		event.preventDefault();
		target.focus();
		target.click();
	} );
}

/* Global settings page */
function loadSettingsTab( anchor ) {
	const holder = anchor.replace( '#', '' );
	const holderContainer = jQuery( `.frm_${ holder }_ajax` );
	if ( holderContainer.length ) {
		jQuery.ajax( {
			type: 'POST', url: ajaxurl,
			data: {
				action: 'frm_settings_tab',
				tab: holder.replace( '_settings', '' ),
				nonce: frmGlobal.nonce
			},
			success( html ) {
				holderContainer.replaceWith( html );
			}
		} );
	}
}

/**
 * @param {Object}   deps
 * @param {Function} deps.clearSettingsBox Hides the selected field's settings in the builder.
 * @param {Function} deps.hideShortcodes   Closes the shortcode popup.
 * @return {Object} The tab click handlers.
 */
function createTabs( { clearSettingsBox, hideShortcodes } ) {
	function clickNewTab() {
		/*jshint validthis:true */
		const href = this.getAttribute( 'href' );
		// A tab anchor always points at an in-page fragment (#anchor). Ignore anything else.
		if ( href === null || href.charAt( 0 ) !== '#' ) {
			return false;
		}

		const targetId = href.slice( 1 );

		const li = this.closest( 'li' );
		if ( li ) {
			li.classList.add( 'frm-tabs', 'active' );
			Array.from( li.parentNode.children ).forEach( sibling => {
				if ( sibling !== li && sibling.tagName === 'LI' ) {
					sibling.classList.remove( 'frm-tabs', 'active', 'starttab' );
				}
			} );
		}

		const container = this.closest( 'div' );
		if ( container ) {
			hideOtherTabPanels( container, targetId );
		}

		const tabContent = document.getElementById( targetId );
		if ( tabContent ) {
			showTabPanel( tabContent );
		}

		// clearSettingsBox would hide field settings when opening the fields modal and we want to skip it there.
		if ( this.id === 'frm_insert_fields_tab' && ! this.closest( '#frm_adv_info' ) ) {
			clearSettingsBox();
		}
		return false;
	}

	function clickTab( link, auto ) {
		link = jQuery( link );
		const href = link.attr( 'href' );
		// A tab anchor always points at an in-page fragment (#anchor). Ignore anything else.
		if ( href === undefined || href.charAt( 0 ) !== '#' ) {
			return;
		}

		const targetId = href.slice( 1 );

		const [ sectionLink ] = link;
		if ( sectionLink ) {
			sectionLink.closest( 'ul' )?.querySelectorAll( 'a[aria-current]' ).forEach( anchor => anchor.removeAttribute( 'aria-current' ) );
			sectionLink.setAttribute( 'aria-current', 'true' );
		}

		link.closest( 'li' ).addClass( 'frm-tabs active' ).siblings( 'li' ).removeClass( 'frm-tabs active starttab' );
		const [ container ] = link.closest( 'div' );
		if ( container?.querySelector( '.tabs-panel' ) ) {
			hideOtherTabPanels( container, targetId );
		} else if ( document.getElementById( 'form_global_settings' ) !== null ) {
			/* global settings */
			const ajax = link.data( 'frmajax' );
			link.closest( '.frm_wrap' ).find( '.tabs-panel, .hide_with_tabs' ).hide();
			if ( ajax !== undefined && ajax == '1' ) {
				loadSettingsTab( href );
			}
		} else {
			/* form settings page */
			jQuery( '#frm-categorydiv .tabs-panel, .hide_with_tabs' ).hide();
		}

		const targetEl = document.getElementById( targetId );
		if ( targetEl ) {
			showTabPanel( targetEl );
		}

		// A panel is not always given an id matching its tab anchor, so match on the class too.
		// getElementsByClassName takes a literal class name, never a selector built from href.
		Array.from( document.getElementsByClassName( targetId ) ).forEach( panel => showTabPanel( panel ) );

		hideShortcodes();

		if ( auto !== 'auto' ) {
			// Hide success message on tab change.
			jQuery( '.frm_updated_message' ).hide();
			jQuery( '.frm_warning_style:not(.frm_force_visible_warning)' ).hide();
		}

		if ( jQuery( link ).closest( '#frm_adv_info' ).length ) {
			return;
		}

		if ( jQuery( '.frm_form_settings' ).length ) {
			jQuery( '.frm_form_settings' ).attr( 'action', `?page=formidable&frm_action=settings&id=${ jQuery( '.frm_form_settings input[name="id"]' ).val() }&t=${ targetId }` );
		} else {
			jQuery( '.frm_settings_form' ).attr( 'action', `?page=formidable-settings&t=${ targetId }` );
		}
	}

	return {
		clickNewTab,
		clickTab,
	};
}

module.exports = {
	createTabs,
	hideOtherTabPanels,
	initTablistKeyboard,
	showTabPanel,
	syncTablistState,
};
