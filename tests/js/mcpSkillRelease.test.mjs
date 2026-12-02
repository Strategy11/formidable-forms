import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../js/admin/settings.js', import.meta.url ), 'utf8' );

/**
 * Run settings.js against a Global Settings page with the MCP panel and a pending release.
 *
 * @param {string} panelClass The class the server gives the MCP panel, frm_block or frm_hidden.
 * @return {Object} The page, with the MCP panel, the posted requests and a way to flush observers.
 */
function loadSettingsPage( panelClass ) {
	const requests = [];
	const observers = [];
	const tabLinkListeners = [];

	const panel = {
		id: 'mcp_settings',
		style: { display: '' },
		classes: new Set( [ 'tabs-panel', panelClass ] ),
		get classList() {
			return { contains: name => this.classes.has( name ) };
		}
	};

	const manualSkill = {
		dataset: { releasePending: '1' },
		open: false,
		replacedWith: null,
		closest: selector => '.tabs-panel' === selector ? panel : null,
		replaceWith( element ) {
			this.replacedWith = element;
		}
	};

	const tabLink = {
		addEventListener: ( type, listener ) => tabLinkListeners.push( listener )
	};

	class FakeMutationObserver {
		constructor( callback ) {
			this.callback = callback;
			this.connected = false;
			observers.push( this );
		}

		observe( target ) {
			this.connected = target === panel;
		}

		disconnect() {
			this.connected = false;
		}
	}

	const context = {
		window: {
			addEventListener() {},
			getComputedStyle: element => ( {
				display: element.style.display || ( element.classes.has( 'frm_hidden' ) ? 'none' : 'block' )
			} )
		},
		document: {
			addEventListener() {},
			getElementById: id => 'frm_mcp_manual_skill' === id ? manualSkill : null,
			querySelector: selector => selector.includes( '.frm-category-tabs a' ) ? tabLink : null,
			querySelectorAll: () => []
		},
		MutationObserver: FakeMutationObserver,
		FormData: class {},
		setTimeout() {},
		frmDom: {
			ajax: {
				doJsonPost: action => {
					requests.push( action );
					return Promise.resolve( { html: '<details id="frm_mcp_manual_skill"></details>' } );
				}
			},
			tag: () => ( {
				set innerHTML( html ) {
					this.content = { firstElementChild: { html, open: false } };
				}
			} )
		}
	};
	context.window.MutationObserver = FakeMutationObserver;

	runInNewContext( source, context );

	return {
		panel,
		manualSkill,
		requests,
		// Deliver attribute changes the way the browser does, to connected observers only.
		flushObservers: () => observers.filter( observer => observer.connected ).forEach( observer => observer.callback( [] ) ),
		clickTabLink: () => tabLinkListeners.forEach( listener => listener() )
	};
}

test( 'the release loads on load when the page opens on the MCP tab', async () => {
	const page = loadSettingsPage( 'frm_block' );
	await Promise.resolve();

	assert.deepEqual( page.requests, [ 'mcp_skill_release' ] );
} );

test( 'the release does not load while the MCP panel stays hidden', () => {
	const page = loadSettingsPage( 'frm_hidden' );
	page.flushObservers();

	assert.deepEqual( page.requests, [] );
} );

test( 'the release loads when the MCP panel is shown without a click on its tab link', () => {
	const page = loadSettingsPage( 'frm_hidden' );

	// What clickTab() does for any link pointing at the panel.
	page.panel.style.display = 'block';
	page.flushObservers();

	assert.deepEqual( page.requests, [ 'mcp_skill_release' ] );
} );

test( 'the release loads once however often the MCP panel is shown', () => {
	const page = loadSettingsPage( 'frm_hidden' );

	page.panel.style.display = 'block';
	page.flushObservers();
	page.panel.style.display = 'none';
	page.flushObservers();
	page.panel.style.display = 'block';
	page.flushObservers();
	page.clickTabLink();

	assert.deepEqual( page.requests, [ 'mcp_skill_release' ] );
} );

test( 'the returned markup replaces the download and keeps it open', async () => {
	const page = loadSettingsPage( 'frm_hidden' );

	page.panel.style.display = 'block';
	page.flushObservers();
	page.manualSkill.open = true;
	await new Promise( resolve => setImmediate( resolve ) );

	assert.equal( page.manualSkill.replacedWith.html, '<details id="frm_mcp_manual_skill"></details>' );
	assert.equal( page.manualSkill.replacedWith.open, true );
} );
