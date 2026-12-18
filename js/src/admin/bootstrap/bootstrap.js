/*!
 * Admin dropdown menus and tooltips, with the window.bootstrap API add-ons use.
 *
 * Based on Bootstrap v5.0.2, MIT License, Copyright 2011-2021 The Bootstrap Authors.
 * https://github.com/twbs/bootstrap/blob/main/LICENSE
 */

/**
 * Only what Formidable and its add-ons use is kept. Dropdowns: the data-bs-toggle="dropdown" data API,
 * data-bs-display="static", the --bs-position: end menu alignment and the show/shown/hide/hidden
 * events. Tooltips: the placement, container, title and trigger options, and the show, hide and
 * dispose methods. Both keep getInstance, getOrCreateInstance and their jQuery plugin. They add the
 * same classes, attributes and inline styles as Bootstrap 5.0.2.
 *
 * Added for keyboard users: Enter and Space open a dropdown toggle that is not a button, Home and End
 * move to the first and last menu item, and Escape closes an open tooltip.
 */

const { createPopper } = require( './popper' );

const CLASS_NAME_SHOW = 'show';
const CLASS_NAME_FADE = 'fade';
const SELECTOR_DATA_TOGGLE = '[data-bs-toggle="dropdown"]';
const SELECTOR_MENU = '.dropdown-menu';
const SELECTOR_VISIBLE_ITEMS = '.dropdown-menu .dropdown-item:not(.disabled):not(:disabled)';
// Not text fields, which keep the arrow keys for themselves.
const SELECTOR_FOCUSABLE_ITEM = 'a[href], button:not(:disabled), [tabindex]:not([tabindex="-1"])';
const ESCAPE_KEY = 'Escape';
const TAB_KEY = 'Tab';
const ARROW_UP_KEY = 'ArrowUp';
const ARROW_DOWN_KEY = 'ArrowDown';
const HOME_KEY = 'Home';
const END_KEY = 'End';
const RIGHT_MOUSE_BUTTON = 2;
const MAX_UID = 1000000;
const TRANSITION_PADDING = 5;
const TOOLTIP_TEMPLATE = '<div class="tooltip" role="tooltip"><div class="tooltip-arrow"></div><div class="tooltip-inner"></div></div>';
const TOOLTIP_FALLBACK_PLACEMENTS = [ 'top', 'right', 'bottom', 'left' ];

const isRTL = () => document.documentElement.dir === 'rtl';

const getjQuery = () => window.jQuery && ! document.body.hasAttribute( 'data-bs-no-jquery' ) ? window.jQuery : null;

/**
 * @param {Element|jQuery|string} obj An element, a jQuery object or a selector.
 * @return {Element|null} The element.
 */
function getElement( obj ) {
	if ( obj?.jquery ) {
		return obj[ 0 ] || null;
	}
	if ( obj?.nodeType ) {
		return obj;
	}
	return 'string' === typeof obj && obj.length > 0 ? document.querySelector( obj ) : null;
}

const isVisible = element => element.getClientRects().length > 0 && 'visible' === getComputedStyle( element ).getPropertyValue( 'visibility' );

function isDisabled( element ) {
	if ( ! element || element.nodeType !== Node.ELEMENT_NODE || element.classList.contains( 'disabled' ) ) {
		return true;
	}
	if ( undefined !== element.disabled ) {
		return element.disabled;
	}
	return element.hasAttribute( 'disabled' ) && 'false' !== element.getAttribute( 'disabled' );
}

const noop = () => {};

// iOS only bubbles clicks from elements with a mouse listener, so give the body's children one while a menu is open.
function toggleTouchListeners( add ) {
	if ( 'ontouchstart' in document.documentElement ) {
		[ ...document.body.children ].forEach( element => element[ add ? 'addEventListener' : 'removeEventListener' ]( 'mouseover', noop ) );
	}
}

/**
 * Fire a namespaced event the way Bootstrap does: as a jQuery event first, when jQuery is loaded,
 * then as a native event unless a jQuery handler stopped it.
 *
 * @param {Element} element
 * @param {string}  event   The namespaced name, like show.bs.dropdown.
 * @param {Object}  args    Extra event properties, like relatedTarget.
 * @return {Event} The native event.
 */
function trigger( element, event, args ) {
	const $ = getjQuery();
	let jQueryEvent;
	let bubbles = true;
	let nativeDispatch = true;
	let defaultPrevented = false;

	if ( $ ) {
		// jQuery handlers can stop or prevent the event, and holding its jQuery event is how that is read.
		// eslint-disable-next-line no-jquery/no-other-utils
		jQueryEvent = $.Event( event, args );
		$( element ).trigger( jQueryEvent );
		bubbles = ! jQueryEvent.isPropagationStopped();
		nativeDispatch = ! jQueryEvent.isImmediatePropagationStopped();
		defaultPrevented = jQueryEvent.isDefaultPrevented();
	}

	const evt = new CustomEvent( event, { bubbles, cancelable: true } );
	Object.keys( args ).forEach( key => {
		Object.defineProperty( evt, key, {
			get() {
				return args[ key ];
			},
		} );
	} );

	if ( defaultPrevented ) {
		evt.preventDefault();
	}
	if ( nativeDispatch ) {
		element.dispatchEvent( evt );
	}
	if ( evt.defaultPrevented && jQueryEvent ) {
		jQueryEvent.preventDefault();
	}

	return evt;
}

/**
 * Listen on the document in the capture phase for events from elements matching a selector, the way
 * Bootstrap's data API does, so a toggle's instance exists before the click reaches the toggle.
 *
 * @param {string}   type
 * @param {string}   selector
 * @param {Function} handler  Called with the matched element as this.
 * @return {void}
 */
function delegate( type, selector, handler ) {
	document.addEventListener(
		type,
		event => {
			const target = event.target.closest?.( selector );
			if ( target ) {
				event.delegateTarget = target;
				handler.call( target, event );
			}
		},
		true
	);
}

function getTransitionDuration( element ) {
	const { transitionDuration, transitionDelay } = window.getComputedStyle( element );
	if ( ! Number.parseFloat( transitionDuration ) && ! Number.parseFloat( transitionDelay ) ) {
		return 0;
	}
	return ( Number.parseFloat( transitionDuration.split( ',' )[ 0 ] ) + Number.parseFloat( transitionDelay.split( ',' )[ 0 ] ) ) * 1000;
}

/**
 * Run a callback once the element's CSS transition ends, or after its duration if that event never comes.
 *
 * @param {Function}    callback
 * @param {HTMLElement} element
 * @return {void}
 */
function afterTransition( callback, element ) {
	let called = false;
	const handler = ( { target } ) => {
		if ( target !== element ) {
			return;
		}
		called = true;
		element.removeEventListener( 'transitionend', handler );
		callback();
	};

	element.addEventListener( 'transitionend', handler );
	setTimeout( () => {
		if ( ! called ) {
			element.dispatchEvent( new Event( 'transitionend' ) );
		}
	}, getTransitionDuration( element ) + TRANSITION_PADDING );
}

// Bootstrap keeps one component instance per element.
const instances = new WeakMap();

class BaseComponent {
	constructor( element ) {
		this._element = getElement( element );
		this._listeners = [];
		const instanceMap = instances.get( this._element ) || new Map();
		if ( instanceMap.size && ! instanceMap.has( this.constructor.NAME ) ) {
			console.error( `Bootstrap doesn't allow more than one instance per element. Bound instance: bs.${ [ ...instanceMap.keys() ][ 0 ] }.` );
			return;
		}
		instances.set( this._element, instanceMap.set( this.constructor.NAME, this ) );
	}

	_on( type, handler ) {
		this._element.addEventListener( type, handler );
		this._listeners.push( [ type, handler ] );
	}

	dispose() {
		const instanceMap = instances.get( this._element );
		instanceMap?.delete( this.constructor.NAME );
		if ( instanceMap && ! instanceMap.size ) {
			instances.delete( this._element );
		}
		this._listeners.forEach( ( [ type, handler ] ) => this._element.removeEventListener( type, handler ) );
		Object.getOwnPropertyNames( this ).forEach( propertyName => {
			this[ propertyName ] = null;
		} );
	}

	static getInstance( element ) {
		return instances.get( getElement( element ) )?.get( this.NAME ) || null;
	}

	static getOrCreateInstance( element, config ) {
		return this.getInstance( element ) || new this( element, 'object' === typeof config ? config : null );
	}
}

// The open menus, so a click does not have to look through every toggle on the page.
const openDropdowns = new Set();

class Dropdown extends BaseComponent {
	static NAME = 'dropdown';

	constructor( element, config ) {
		super( element );
		this._popper = null;
		this._display = config?.display || this._element.dataset.bsDisplay || 'dynamic';
		this._menu = this._getMenuElement();
		this._on( 'click', event => {
			event.preventDefault();
			this.toggle();
		} );
	}

	toggle() {
		if ( this._element.classList.contains( CLASS_NAME_SHOW ) ) {
			this.hide();
			return;
		}
		this.show();
	}

	show() {
		if ( isDisabled( this._element ) || this._menu.classList.contains( CLASS_NAME_SHOW ) ) {
			return;
		}

		const relatedTarget = { relatedTarget: this._element };
		if ( trigger( this._element, 'show.bs.dropdown', relatedTarget ).defaultPrevented ) {
			return;
		}

		if ( 'static' === this._display ) {
			this._menu.setAttribute( 'data-bs-popper', 'static' );
		} else {
			this._popper = createPopper( this._element, this._menu, {
				placement: this._getPlacement(),
				offset: [ 0, 2 ],
			} );
		}

		toggleTouchListeners( true );
		this._element.focus();
		this._element.setAttribute( 'aria-expanded', true );
		this._menu.classList.toggle( CLASS_NAME_SHOW );
		this._element.classList.toggle( CLASS_NAME_SHOW );
		openDropdowns.add( this );
		trigger( this._element, 'shown.bs.dropdown', relatedTarget );
	}

	hide() {
		if ( isDisabled( this._element ) || ! this._menu.classList.contains( CLASS_NAME_SHOW ) ) {
			return;
		}
		this._completeHide( { relatedTarget: this._element } );
	}

	dispose() {
		openDropdowns.delete( this );
		this._popper?.destroy();
		super.dispose();
	}

	_completeHide( relatedTarget ) {
		if ( trigger( this._element, 'hide.bs.dropdown', relatedTarget ).defaultPrevented ) {
			return;
		}

		openDropdowns.delete( this );
		toggleTouchListeners( false );
		this._popper?.destroy();
		this._menu.classList.remove( CLASS_NAME_SHOW );
		this._element.classList.remove( CLASS_NAME_SHOW );
		this._element.setAttribute( 'aria-expanded', 'false' );
		this._menu.removeAttribute( 'data-bs-popper' );
		trigger( this._element, 'hidden.bs.dropdown', relatedTarget );
	}

	_getMenuElement() {
		for ( let sibling = this._element.nextElementSibling; sibling; sibling = sibling.nextElementSibling ) {
			if ( sibling.matches( SELECTOR_MENU ) ) {
				return sibling;
			}
		}
		return null;
	}

	// Menus open below their toggle, lined up with its start, or with its end when the CSS sets --bs-position: end.
	_getPlacement() {
		// Trimmed because custom properties can include spaces.
		const isEnd = 'end' === getComputedStyle( this._menu ).getPropertyValue( '--bs-position' ).trim();
		return isEnd === isRTL() ? 'bottom-start' : 'bottom-end';
	}

	_selectMenuItem( { key, target } ) {
		// Formidable's menu items are often a div around the link or button, so that is what gets focus.
		const items = [ ...this._menu.querySelectorAll( SELECTOR_VISIBLE_ITEMS ) ]
			.filter( isVisible )
			.map( item => item.matches( SELECTOR_FOCUSABLE_ITEM ) ? item : item.querySelector( SELECTOR_FOCUSABLE_ITEM ) )
			.filter( Boolean );
		if ( ! items.length ) {
			return;
		}

		let index = items.indexOf( target );
		if ( HOME_KEY === key ) {
			index = 0;
		} else if ( END_KEY === key ) {
			index = items.length - 1;
		} else if ( -1 === index ) {
			// When the target is not an item, like when the menu just opened, Arrow Up goes to the last item.
			index = ARROW_DOWN_KEY === key ? 0 : items.length - 1;
		} else {
			index += ARROW_DOWN_KEY === key ? 1 : -1;
		}
		items[ Math.max( 0, Math.min( index, items.length - 1 ) ) ].focus();
	}

	/**
	 * Close every open menu, except the one an event came from.
	 *
	 * @param {Event} [event]
	 * @return {void}
	 */
	static clearMenus( event ) {
		if ( ! openDropdowns.size || ( event && ( RIGHT_MOUSE_BUTTON === event.button || ( 'keyup' === event.type && TAB_KEY !== event.key ) ) ) ) {
			return;
		}

		const composedPath = event?.composedPath();
		[ ...openDropdowns ].forEach( context => {
			// Bootstrap only closes menus whose toggle is still in the page.
			if ( ! context._element.isConnected ) {
				openDropdowns.delete( context );
				return;
			}

			const relatedTarget = { relatedTarget: context._element };

			if ( event ) {
				if ( composedPath.includes( context._element ) ) {
					return;
				}

				// Tabbing through the menu, or using a field in it, keeps it open.
				if ( context._menu.contains( event.target ) && ( 'keyup' === event.type || /input|select|option|textarea|form/i.test( event.target.tagName ) ) ) {
					return;
				}

				if ( 'click' === event.type ) {
					relatedTarget.clickEvent = event;
				}
			}

			context._completeHide( relatedTarget );
		} );
	}

	/**
	 * Enter and Space open a toggle that is not a button. Arrow keys, Home and End move through the
	 * menu items, and Escape closes the menu. Called with the toggle or the menu as this.
	 *
	 * @param {KeyboardEvent} event
	 * @return {void}
	 */
	static dataApiKeydownHandler( event ) {
		const { key, target } = event;

		// The browser already clicks a button on Enter and Space, and a link on Enter.
		if ( ( ' ' === key || 'Enter' === key ) && this.matches( SELECTOR_DATA_TOGGLE ) && ! /^(button|input|select|textarea)$/i.test( target.tagName ) && ! ( 'Enter' === key && target.closest( 'a[href]' ) ) ) {
			event.preventDefault();
			this.click();
			return;
		}

		const isActive = this.classList.contains( CLASS_NAME_SHOW );
		const isArrowKey = ARROW_UP_KEY === key || ARROW_DOWN_KEY === key;
		const isEdgeKey = HOME_KEY === key || END_KEY === key;
		if ( /input|textarea/i.test( target.tagName ) ? ESCAPE_KEY !== key && ( ! isArrowKey || target.closest( SELECTOR_MENU ) ) : ! isArrowKey && ESCAPE_KEY !== key && ! ( isEdgeKey && isActive ) ) {
			return;
		}

		if ( ! isActive && ESCAPE_KEY === key ) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		if ( isDisabled( this ) ) {
			return;
		}

		let toggle = this;
		while ( toggle && ! toggle.matches( SELECTOR_DATA_TOGGLE ) ) {
			toggle = toggle.previousElementSibling;
		}

		if ( ESCAPE_KEY === key ) {
			toggle.focus();
			Dropdown.clearMenus();
			return;
		}

		if ( ! isActive ) {
			toggle.click();
		}
		Dropdown.getInstance( toggle )._selectMenuItem( event );
	}
}

const HOVER_STATE_SHOW = 'show';
const HOVER_STATE_OUT = 'out';

// The tooltips on screen, so Escape can close them.
const shownTooltips = new Set();

// Bootstrap's mouseenter and mouseleave: mouseover and mouseout that ignore moves between children.
const isEnterOrLeave = ( event, element ) => ! event.relatedTarget || ( event.relatedTarget !== element && ! element.contains( event.relatedTarget ) );

class Tooltip extends BaseComponent {
	static NAME = 'tooltip';

	constructor( element, config ) {
		super( element );
		const { dataset } = this._element;
		this._hoverState = '';
		this._activeTrigger = {};
		this._popper = null;
		this._config = {
			placement: dataset.bsPlacement || 'top',
			title: dataset.bsTitle || '',
			trigger: dataset.bsTrigger || 'hover focus',
			container: dataset.bsContainer || false,
			...config,
		};
		this._config.container = false === this._config.container ? document.body : getElement( this._config.container );
		this.tip = null;
		this._setListeners();
	}

	dispose() {
		shownTooltips.delete( this );
		this.tip?.remove();
		this._popper?.destroy();
		super.dispose();
	}

	show() {
		if ( 'none' === this._element.style.display ) {
			throw new Error( 'Please use show on visible elements' );
		}

		const title = this.getTitle();
		if ( ! title || ! this._element.isConnected ) {
			return;
		}

		const tip = this.getTipElement();
		let tipId = 'tooltip';
		do {
			// Only an id for aria-describedby, so it needs to be unique on the page, not unpredictable.
			// eslint-disable-next-line sonarjs/pseudo-random
			tipId += Math.floor( Math.random() * MAX_UID );
		} while ( document.getElementById( tipId ) );

		tip.setAttribute( 'id', tipId );
		this._element.setAttribute( 'aria-describedby', tipId );
		tip.querySelector( '.tooltip-inner' ).textContent = title;
		// Removed first so the class order is the same as Bootstrap leaves it when a tip is shown again.
		tip.classList.remove( CLASS_NAME_FADE, CLASS_NAME_SHOW );
		tip.classList.add( CLASS_NAME_FADE );

		const placement = this._getAttachment( this._config.placement );
		this._addAttachmentClass( placement );

		if ( ! tip.isConnected ) {
			this._config.container.append( tip );
		}

		if ( this._popper ) {
			this._popper.update();
		} else {
			this._popper = createPopper( this._element, tip, {
				placement,
				offset: [ 0, 0 ],
				fallbackPlacements: TOOLTIP_FALLBACK_PLACEMENTS,
				arrow: '.tooltip-arrow',
				onUpdate: state => this._handlePopperPlacementChange( state ),
				onFirstUpdate: state => {
					if ( state.options.placement !== state.placement ) {
						this._handlePopperPlacementChange( state );
					}
				},
			} );
		}

		tip.classList.add( CLASS_NAME_SHOW );
		shownTooltips.add( this );
		toggleTouchListeners( true );

		afterTransition( () => {
			if ( this._isDisposed() ) {
				return;
			}
			const prevHoverState = this._hoverState;
			this._hoverState = null;
			if ( HOVER_STATE_OUT === prevHoverState ) {
				this._leave();
			}
		}, tip );
	}

	hide() {
		if ( ! this._popper ) {
			return;
		}

		const tip = this.getTipElement();
		tip.classList.remove( CLASS_NAME_SHOW );
		shownTooltips.delete( this );
		toggleTouchListeners( false );
		this._activeTrigger = {};
		afterTransition( () => {
			if ( this._isDisposed() || this._isWithActiveTrigger() ) {
				return;
			}
			if ( HOVER_STATE_SHOW !== this._hoverState ) {
				tip.remove();
			}
			this._cleanTipClass();
			this._element.removeAttribute( 'aria-describedby' );
			this._popper?.destroy();
			this._popper = null;
		}, tip );
		this._hoverState = '';
	}

	getTipElement() {
		if ( ! this.tip ) {
			const element = document.createElement( 'div' );
			element.innerHTML = TOOLTIP_TEMPLATE;
			this.tip = element.firstElementChild;
		}
		return this.tip;
	}

	getTitle() {
		return this._element.getAttribute( 'data-bs-original-title' ) || this._config.title;
	}

	// Bootstrap names the classes for the left and right sides by start and end.
	_addAttachmentClass( attachment ) {
		this.getTipElement().classList.add( `bs-tooltip-${ { right: 'end', left: 'start' }[ attachment ] || attachment }` );
	}

	_getAttachment( placement ) {
		if ( isRTL() && ( 'right' === placement || 'left' === placement ) ) {
			return 'right' === placement ? 'left' : 'right';
		}
		return placement;
	}

	_setListeners() {
		this._config.trigger.split( ' ' ).forEach( triggerName => {
			if ( 'hover' === triggerName ) {
				this._on( 'mouseover', event => isEnterOrLeave( event, this._element ) && this._enter( event ) );
				this._on( 'mouseout', event => isEnterOrLeave( event, this._element ) && this._leave( event ) );
			} else if ( 'focus' === triggerName ) {
				this._on( 'focusin', event => this._enter( event ) );
				this._on( 'focusout', event => this._leave( event ) );
			}
		} );
		this._fixTitle();
	}

	// Move the title to data-bs-original-title, so the browser does not show its own tooltip too.
	_fixTitle() {
		const title = this._element.getAttribute( 'title' );
		if ( title || 'string' !== typeof this._element.getAttribute( 'data-bs-original-title' ) ) {
			this._element.setAttribute( 'data-bs-original-title', title || '' );
			if ( title && ! this._element.getAttribute( 'aria-label' ) && ! this._element.textContent ) {
				this._element.setAttribute( 'aria-label', title );
			}
			this._element.setAttribute( 'title', '' );
		}
	}

	_enter( event ) {
		if ( event ) {
			this._activeTrigger[ 'focusin' === event.type ? 'focus' : 'hover' ] = true;
		}

		const isShown = this.getTipElement().classList.contains( CLASS_NAME_SHOW ) || HOVER_STATE_SHOW === this._hoverState;
		this._hoverState = HOVER_STATE_SHOW;
		if ( ! isShown ) {
			this.show();
		}
	}

	_leave( event ) {
		if ( event ) {
			this._activeTrigger[ 'focusout' === event.type ? 'focus' : 'hover' ] = this._element.contains( event.relatedTarget );
		}

		if ( ! this._isWithActiveTrigger() ) {
			this._hoverState = HOVER_STATE_OUT;
			this.hide();
		}
	}

	// The fade ends after dispose when the styler swaps a copy tooltip for a new one, and dispose clears every property.
	_isDisposed() {
		return null === this._element;
	}

	_isWithActiveTrigger() {
		return Object.values( this._activeTrigger ).some( Boolean );
	}

	_cleanTipClass() {
		const tip = this.getTipElement();
		[ ...tip.classList ].filter( className => className.startsWith( 'bs-tooltip' ) ).forEach( className => tip.classList.remove( className ) );
	}

	_handlePopperPlacementChange( state ) {
		this._cleanTipClass();
		this._addAttachmentClass( this._getAttachment( state.placement ) );
	}
}

/**
 * The jQuery plugin for a component: $( el ).tooltip( 'show' ) or $( el ).dropdown( 'toggle' ).
 *
 * @param {Function} Component Dropdown or Tooltip.
 * @return {Function} The plugin, called with a jQuery collection as this.
 */
const createJQueryInterface = Component => function( config ) {
	return this.each( function() {
		const data = Component.getOrCreateInstance( this, config );
		if ( 'string' === typeof config ) {
			if ( 'function' !== typeof data[ config ] ) {
				throw new TypeError( `No method named "${ config }"` );
			}
			data[ config ]();
		}
	} );
};

/**
 * Start listening for dropdown toggles and Escape, and add $.fn.dropdown and $.fn.tooltip once the page loads.
 *
 * @return {void}
 */
function initDataApi() {
	delegate( 'keydown', `${ SELECTOR_DATA_TOGGLE }, ${ SELECTOR_MENU }`, Dropdown.dataApiKeydownHandler );
	delegate( 'click', SELECTOR_DATA_TOGGLE, function( event ) {
		event.preventDefault();
		Dropdown.getOrCreateInstance( this );
	} );
	document.addEventListener( 'click', Dropdown.clearMenus );
	document.addEventListener( 'keyup', Dropdown.clearMenus );

	// Escape closes any tooltip, so it can be dismissed without moving the pointer or focus.
	document.addEventListener( 'keydown', event => {
		if ( ESCAPE_KEY === event.key ) {
			shownTooltips.forEach( tooltip => tooltip.hide() );
		}
	} );

	const addJQueryPlugins = () => {
		const $ = getjQuery();
		if ( ! $ ) {
			return;
		}
		[ Dropdown, Tooltip ].forEach( Component => {
			$.fn[ Component.NAME ] = createJQueryInterface( Component );
			$.fn[ Component.NAME ].Constructor = Component;
		} );
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', addJQueryPlugins );
	} else {
		addJQueryPlugins();
	}
}

module.exports = {
	Dropdown,
	Tooltip,
	initDataApi,
};
