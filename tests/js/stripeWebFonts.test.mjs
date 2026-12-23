/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { test } from 'node:test';
import { pathToFileURL } from 'node:url';

const require = createRequire( import.meta.url );
const scriptPath = require.resolve( '../../stripe/js/frmstrp.js' );
const NativePromise = Promise;
const nativeSetTimeout = setTimeout;
let initialization = 0;

class FakeFontFaceRule {
	/**
	 * @param {Object} props CSS descriptors by property name.
	 */
	constructor( props ) {
		this.style = { getPropertyValue: name => props[ name ] || '' };
	}
}

/**
 * @param {Object} props CSS descriptors by property name.
 * @return {FakeFontFaceRule} A fake `@font-face` rule.
 */
function fontFace( props ) {
	return new FakeFontFaceRule( props );
}

/**
 * @param {string} href Stylesheet URL.
 * @return {Object} A stylesheet whose rules can't be read, like a cross-origin one.
 */
function crossOriginSheet( href ) {
	return {
		href,
		get cssRules() {
			throw new Error( 'SecurityError' );
		}
	};
}

/**
 * Capture the options sent to stripe.elements() by running the real Link initialization.
 *
 * @param {Object}        args
 * @param {string}        args.fontFamily  The style's font stack.
 * @param {Array<Object>} args.styleSheets The page's stylesheets.
 * @param {Array<string>} args.pageFonts   Families the page loads as web fonts.
 * @param {Object}        args.fontSizes   Font file sizes in bytes by URL.
 * @param {boolean}       args.fetchFails  Whether reading a font file from the site fails.
 * @param {boolean}       args.fetchHangs  Whether reading a font file from the site never finishes. Timers then run right away.
 * @param {boolean}       args.pageChange  Whether a frmPageChanged event fires while the first load waits for a font file.
 * @return {Promise<{options: Object, async: boolean, fetched: Array<string>, mounts: number, timers: Array<number>, retried: Array<Object>}>} The options, whether they were sent after a font file was read, how often the elements were created, and the options of each retry without web fonts.
 */
async function getElementsOptions( { fontFamily, styleSheets = [], pageFonts = [], fontSizes = {}, fetchFails = false, fetchHangs = false, pageChange = false } ) {
	let resolveOptions;
	const optionsSent = new Promise( resolve => {
		resolveOptions = resolve;
	} );
	const fetched = [];
	const timers = [];
	let mounts = 0;
	let retryOptions = false;
	const retried = [];
	const captured = new Error( 'Stripe options captured' );
	const card = {
		parentElement: null,
		closest: () => null
	};
	const intent = { value: '1', getAttribute: () => null };
	const form = {
		querySelector: selector => '.frm-card-element' === selector ? card : intent,
		// The form has no submit buttons, so disableSubmit() finds nothing to disable.
		querySelectorAll: selector => selector.includes( 'submit' ) ? [] : [ intent ]
	};
	const document = {
		baseURI: 'https://site.test/shop/',
		fonts: pageFonts.map( family => ( { family } ) ),
		styleSheets,
		getElementsByClassName: () => [ card ],
		querySelector: selector => '.frm-card-element' === selector ? card : form
	};
	// The rest of the script's setup runs when the elements are created asynchronously, so every jQuery method is chainable.
	const selection = new Proxy( {}, {
		get: ( target, name ) => {
			if ( 'ready' === name ) {
				return callback => callback();
			}
			if ( 'on' === name ) {
				return ( eventName, ...args ) => {
					// The first load has started when the handler is added, so this runs before its font file is read.
					if ( pageChange && 'frmPageChanged' === eventName ) {
						args.at( -1 )();
					}
					return selection;
				};
			}
			return () => selection;
		}
	} );
	const Stripe = () => ( {
		elements: options => {
			// Every call here throws, so a call with web fonts is followed by the retry without them. Count each creation once.
			if ( options.fonts?.length || ! retryOptions ) {
				mounts++;
			}
			if ( options.fonts?.length ) {
				retryOptions = true;
			} else if ( retryOptions ) {
				retried.push( options );
			}
			resolveOptions( options );
			// Stop at the Stripe API boundary before mounting unrelated iframe controls.
			throw captured;
		}
	} );
	class FileReader {
		readAsDataURL() {
			this.result = 'data:font/woff2;base64,QUJD';
			this.onload();
		}
	}
	// When a font file is read first, the elements are created in a Promise.all() callback, so catch the capture error there.
	class TestPromise extends NativePromise {
		static all( list ) {
			const all = NativePromise.all( list );
			return {
				// The script only calls then() on the result, and the capture error has to be caught inside it.
				// eslint-disable-next-line unicorn/no-thenable
				then: callback => all.then( values => {
					try {
						callback( values );
					} catch ( error ) {
						assert.equal( error, captured );
					}
				} )
			};
		}
	}
	const globals = {
		Promise: TestPromise,
		document,
		window: {
			location: { protocol: 'https:', origin: 'https://site.test' },
			getComputedStyle: () => ( { backgroundColor: '' } )
		},
		jQuery: () => selection,
		Stripe,
		CSSFontFaceRule: FakeFontFaceRule,
		FileReader,
		fetch: url => {
			fetched.push( url );
			if ( fetchHangs ) {
				return new NativePromise( () => {} );
			}
			return Promise.resolve( { ok: ! fetchFails, status: fetchFails ? 404 : 200, blob: () => Promise.resolve( { size: fontSizes[ url ] || 3 } ) } );
		},
		frmFrontForm: { triggerCustomEvent: () => {} },
		frm_stripe_vars: {
			settings: [],
			appearanceRules: {
				'.Input': { color: '#000000', backgroundColor: '#ffffff', fontFamily },
				'.Label': { fontFamily }
			}
		}
	};
	if ( fetchHangs ) {
		globals.setTimeout = ( callback, delay ) => {
			timers.push( delay );
			return nativeSetTimeout( callback, 0 );
		};
	}
	const previous = new Map( Object.keys( globals ).map( name => [ name, Object.getOwnPropertyDescriptor( globalThis, name ) ] ) );
	Object.assign( globalThis, globals );
	let isAsync = true;
	try {
		await import( `${ pathToFileURL( scriptPath ).href }?fonts=${ initialization++ }` ).catch( error => {
			assert.equal( error, captured );
			isAsync = false;
		} );
		const timeout = new Promise( ( resolve, reject ) => nativeSetTimeout( () => reject( new Error( 'stripe.elements() was not called' ) ), 1000 ) );
		const options = await Promise.race( [ optionsSent, timeout ] );
		await new Promise( resolve => setImmediate( resolve ) );
		return { options, async: isAsync, fetched, mounts, timers, retried };
	} finally {
		// Node loads the script as CommonJS and caches it when it finishes without throwing, so the next test would not run it again.
		delete require.cache[ scriptPath ];
		for ( const [ name, descriptor ] of previous ) {
			if ( descriptor ) {
				Object.defineProperty( globalThis, name, descriptor );
			} else {
				delete globalThis[ name ];
			}
		}
	}
}

test( 'Stripe gets a Google Fonts stylesheet once and keeps its families in the rules', async () => {
	const href = 'https://fonts.googleapis.com/css2?family=Lobster&family=Open+Sans:wght@400;700&display=swap';
	const { options, async } = await getElementsOptions( {
		fontFamily: 'Lobster, "Open Sans", serif',
		styleSheets: [ crossOriginSheet( href ), crossOriginSheet( 'https://cdn.test/theme.css' ) ],
		pageFonts: [ 'Lobster', 'Open Sans' ]
	} );
	assert.deepEqual( options.fonts, [ { cssSrc: href } ] );
	assert.equal( options.appearance.rules[ '.Input' ].fontFamily, 'Lobster, "Open Sans", serif' );
	assert.equal( options.appearance.rules[ '.Label' ].fontFamily, 'Lobster, "Open Sans", serif' );
	assert.equal( async, false );
} );

test( 'Stripe gets @font-face rules for the style families with absolute URLs and descriptors', async () => {
	const { options, async, fetched } = await getElementsOptions( {
		fontFamily: '"Brand Sans", Arial, sans-serif',
		styleSheets: [
			{
				href: 'https://site.test/wp-content/themes/brand/style.css',
				cssRules: [
					fontFace( { 'font-family': '"Unused Font"', src: 'url(unused.woff2)' } ),
					{
						cssRules: [
							fontFace( {
								'font-family': '"Brand Sans"',
								src: 'url("https://cdn.test/brand.woff2") format("woff2"), url(fonts/brand.woff) format("woff")',
								'font-weight': '100 900',
								'font-style': 'italic',
								'unicode-range': 'U+0000-00FF',
								'font-display': 'swap'
							} )
						]
					}
				]
			}
		],
		pageFonts: [ 'Brand Sans', 'Unused Font' ]
	} );
	assert.deepEqual( options.fonts, [ {
		family: 'Brand Sans',
		src: 'url("https://cdn.test/brand.woff2") format("woff2"), url("https://site.test/wp-content/themes/brand/fonts/brand.woff") format("woff")',
		weight: '100 900',
		style: 'italic',
		unicodeRange: 'U+0000-00FF',
		display: 'swap'
	} ] );
	assert.equal( options.appearance.rules[ '.Input' ].fontFamily, '"Brand Sans", Arial, sans-serif' );
	assert.equal( async, false );
	assert.deepEqual( fetched, [] );
} );

test( 'Stripe gets a font file from this site as a data URL', async () => {
	const { options, async, fetched } = await getElementsOptions( {
		fontFamily: 'Pacifico, serif',
		styleSheets: [
			{
				href: null,
				cssRules: [ fontFace( { 'font-family': 'Pacifico', src: 'url("../fonts/pacifico.woff2") format("woff2"), url(../fonts/pacifico.woff)' } ) ]
			}
		],
		pageFonts: [ 'Pacifico' ]
	} );
	assert.equal( async, true );
	assert.deepEqual( fetched, [ 'https://site.test/fonts/pacifico.woff2' ] );
	assert.deepEqual( options.fonts, [ { family: 'Pacifico', src: 'url("data:font/woff2;base64,QUJD") format("woff2")' } ] );
	assert.equal( options.appearance.rules[ '.Input' ].fontFamily, 'Pacifico, serif' );
} );

test( 'Stripe gets the font file URL when reading it from this site fails', async () => {
	const { options } = await getElementsOptions( {
		fontFamily: 'Pacifico, serif',
		styleSheets: [ { href: null, cssRules: [ fontFace( { 'font-family': 'Pacifico', src: 'url(/fonts/pacifico.woff2)' } ) ] } ],
		pageFonts: [ 'Pacifico' ],
		fetchFails: true
	} );
	assert.deepEqual( options.fonts, [ { family: 'Pacifico', src: 'url("https://site.test/fonts/pacifico.woff2")' } ] );
} );

test( 'Stripe drops web fonts it gets no source for, and imported stylesheets are searched', async () => {
	const { options } = await getElementsOptions( {
		fontFamily: '"Kit Font", "Imported Font", Georgia',
		styleSheets: [
			crossOriginSheet( 'https://use.typekit.net/abc.css' ),
			{
				href: 'https://cdn.test/main.css',
				cssRules: [ { styleSheet: { href: 'https://cdn.test/fonts/imported.css', cssRules: [ fontFace( { 'font-family': 'Imported Font', src: 'url(imported.woff2)' } ) ] } } ]
			}
		],
		pageFonts: [ 'Kit Font', 'Imported Font' ]
	} );
	assert.deepEqual( options.fonts, [ { family: 'Imported Font', src: 'url("https://cdn.test/fonts/imported.woff2")' } ] );
	assert.equal( options.appearance.rules[ '.Input' ].fontFamily, '"Imported Font", Georgia' );
} );

test( 'Stripe gets no fonts when the style has no font stack', async () => {
	const { options, async } = await getElementsOptions( {
		fontFamily: '',
		styleSheets: [ crossOriginSheet( 'https://fonts.googleapis.com/css2?family=Lobster' ) ]
	} );
	assert.deepEqual( options.fonts, [] );
	assert.equal( async, false );
} );

test( 'Stripe gets each family from an older Google Fonts URL that separates families with a pipe', async () => {
	const href = 'https://fonts.googleapis.com/css?family=Lobster|Open+Sans:400,700';
	const { options } = await getElementsOptions( {
		fontFamily: '"Open Sans", serif',
		styleSheets: [ crossOriginSheet( href ) ],
		pageFonts: [ 'Lobster', 'Open Sans' ]
	} );
	assert.deepEqual( options.fonts, [ { cssSrc: href } ] );
	assert.equal( options.appearance.rules[ '.Input' ].fontFamily, '"Open Sans", serif' );
} );

test( 'Stripe gets the font file URL when reading it from this site stalls', async () => {
	const { options, async, timers } = await getElementsOptions( {
		fontFamily: 'Pacifico, serif',
		styleSheets: [ { href: null, cssRules: [ fontFace( { 'font-family': 'Pacifico', src: 'url(/fonts/pacifico.woff2)' } ) ] } ],
		pageFonts: [ 'Pacifico' ],
		fetchHangs: true
	} );
	assert.equal( async, true );
	assert.deepEqual( timers, [ 3000 ] );
	assert.deepEqual( options.fonts, [ { family: 'Pacifico', src: 'url("https://site.test/fonts/pacifico.woff2")' } ] );
} );

test( 'Stripe elements are created once when the page changes while a font file is read', async () => {
	const { options, fetched, mounts } = await getElementsOptions( {
		fontFamily: 'Pacifico, serif',
		styleSheets: [ { href: null, cssRules: [ fontFace( { 'font-family': 'Pacifico', src: 'url(/fonts/pacifico.woff2)' } ) ] } ],
		pageFonts: [ 'Pacifico' ],
		pageChange: true
	} );
	assert.equal( fetched.length, 2 );
	assert.equal( mounts, 1 );
	assert.deepEqual( options.fonts, [ { family: 'Pacifico', src: 'url("data:font/woff2;base64,QUJD")' } ] );
} );

test( 'Stripe creates the elements again without web fonts when it rejects a font source', async () => {
	const { options, retried } = await getElementsOptions( {
		fontFamily: 'Pacifico, serif',
		styleSheets: [ { href: null, cssRules: [ fontFace( { 'font-family': 'Pacifico', src: 'url(https://cdn.test/fonts/pacifico.woff2)' } ) ] } ],
		pageFonts: [ 'Pacifico' ]
	} );
	assert.equal( options.fonts.length, 1 );
	assert.equal( retried.length, 1 );
	assert.deepEqual( retried[ 0 ].fonts, [] );
	assert.equal( retried[ 0 ].clientSecret, options.clientSecret );
} );

for ( const [ description, sizes, families, expected ] of [
	[ 'skips oversized Inter', [ 800 ], [ 'Inter' ], [] ],
	[ 'limits the combined size of files', [ 300, 300 ], [ 'Inter', 'Lato' ], [ 'Inter' ] ],
	[ 'accepts a file exactly at the limit', [ 384 ], [ 'Inter' ], [ 'Inter' ] ],
	[ 'keeps a family with a smaller file', [ 400, 10 ], [ 'Lato', 'Lato' ], [ 'Lato' ] ]
] ) {
	test( `Stripe ${ description }`, async () => {
		const fontSizes = {};
		const cssRules = families.map( ( family, index ) => {
			const url = `https://site.test/fonts/${ index }.woff2`;
			fontSizes[ url ] = sizes[ index ] * 1024;
			return fontFace( { 'font-family': family, src: `url(${ url })` } );
		} );
		const { options } = await getElementsOptions( {
			fontFamily: [ ...new Set( families ), 'serif' ].join( ', ' ),
			styleSheets: [ { href: null, cssRules } ],
			pageFonts: families,
			fontSizes
		} );
		assert.deepEqual( options.fonts.map( font => font.family ), expected );
		assert.ok( options.fonts.every( font => font.src.startsWith( 'url("data:' ) ) );
		assert.equal( options.appearance.rules[ '.Input' ].fontFamily, [ ...expected, 'serif' ].join( ', ' ) );
	} );
}
