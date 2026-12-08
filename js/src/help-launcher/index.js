/**
 * WordPress dependencies
 */
import domReady from '@wordpress/dom-ready';

/**
 * Internal dependencies
 */
import { initializeLauncher } from './launcher';
import { initializeWhatsNew } from './whatsNew';

domReady( () => {
	const root = document.getElementById( 'frm-launcher' );
	if ( ! root ) {
		return;
	}

	const settings = JSON.parse( root.dataset.settings || '{}' );
	const whatsNew = initializeWhatsNew( settings );
	initializeLauncher( root, settings, whatsNew );
} );
