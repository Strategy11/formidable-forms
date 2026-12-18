/*!
 * Admin dropdown menus and tooltips, with the window.bootstrap API add-ons use.
 *
 * Based on Bootstrap v5.0.2, MIT License, Copyright 2011-2021 The Bootstrap Authors.
 * https://github.com/twbs/bootstrap/blob/main/LICENSE
 */

/**
 * Only the Dropdown and Tooltip components are kept, with the options and methods Formidable and its
 * add-ons use. They add the same classes, attributes and inline styles, and fire the same jQuery and
 * native show/shown/hide/hidden events, as Bootstrap 5.0.2. Not kept: the other components, the html,
 * sanitize, selector, template, boundary and popperConfig tooltip options, and the dropdown
 * popperConfig and boundary options.
 */

const { createPopper } = require( './popper' );

const VERSION = '5.0.2';
const CLASS_NAME_SHOW = 'show';
const CLASS_NAME_FADE = 'fade';
const SELECTOR_DATA_TOGGLE = '[data-bs-toggle="dropdown"]';
const SELECTOR_MENU = '.dropdown-menu';
const SELECTOR_VISIBLE_ITEMS = '.dropdown-menu .dropdown-item:not(.disabled):not(:disabled)';
const ESCAPE_KEY = 'Escape';
const SPACE_KEY = 'Space';
const TAB_KEY = 'Tab';
const ARROW_UP_KEY = 'ArrowUp';
const ARROW_DOWN_KEY = 'ArrowDown';
const RIGHT_MOUSE_BUTTON = 2;
const MAX_UID = 1000000;
const TRANSITION_PADDING = 5;

const isRTL = () => document.documentElement.dir === 'rtl';

const getjQuery = () => window.jQuery && ! document.body.hasAttribute( 'data-bs-no-jquery' ) ? window.jQuery : null;

const isElement = obj => !! obj && 'object' === typeof obj && undefined !== ( obj.jquery ? obj[ 0 ] : obj ).nodeType;

/**
 * @param {Element|jQuery|string} obj An element, a jQuery object or a selector.
 * @return {Element|null} The element.
 */
function getElement( obj ) {
	if ( isElement( obj ) ) {
		return obj.jquery ? obj[ 0 ] : obj;
	}
	return 'string' === typeof obj && obj.length > 0 ? document.querySelector( obj ) : null;
}

const isVisible = element => isElement( element ) && element.getClientRects().length > 0 && 'visible' === getComputedStyle( element ).getPropertyValue( 'visibility' );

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

function normalizeData( value ) {
	if ( 'true' === value ) {
		return true;
	}
	if ( 'false' === value ) {
		return false;
	}
	if ( value === Number( value ).toString() ) {
		return Number( value );
	}
	if ( '' === value || 'null' === value ) {
		return null;
	}
	return value;
}

/**
 * Options from data-bs-* attributes, with data-bs-original-title read as originalTitle.
 *
 * @param {HTMLElement} element
 * @return {Object} The options.
 */
function getDataAttributes( element ) {
	const attributes = {};
	Object.keys( element.dataset ).filter( key => key.startsWith( 'bs' ) ).forEach( key => {
		const pureKey = key.replace( /^bs/, '' );
		attributes[ pureKey.charAt( 0 ).toLowerCase() + pureKey.slice( 1 ) ] = normalizeData( element.dataset[ key ] );
	} );
	return attributes;
}

/**
 * Fire a namespaced event the way Bootstrap does: as a jQuery event first, when jQuery is loaded,
 * then as a native event unless a jQuery handler stopped it.
 *
 * @param {Element} element
 * @param {string}  event   The namespaced name, like show.bs.dropdown.
 * @param {Object}  [args]  Extra event properties, like relatedTarget.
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
	Object.keys( args || {} ).forEach( key => {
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
		function( event ) {
			for ( let { target } = event; target && target !== this; target = target.parentNode ) {
				if ( target.matches?.( selector ) ) {
					event.delegateTarget = target;
					handler.call( target, event );
					return;
				}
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
 * Run a callback once the element's CSS transition ends, or right away when it is not animated.
 *
 * @param {Function}    callback
 * @param {HTMLElement} element
 * @param {boolean}     isAnimated
 * @return {void}
 */
function afterTransition( callback, element, isAnimated ) {
	if ( ! isAnimated ) {
		callback();
		return;
	}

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

const Data = {
	set( element, key, instance ) {
		const instanceMap = instances.get( element ) || new Map();
		if ( ! instanceMap.has( key ) && instanceMap.size ) {
			console.error( `Bootstrap doesn't allow more than one instance per element. Bound instance: ${ [ ...instanceMap.keys() ][ 0 ] }.` );
			return;
		}
		instanceMap.set( key, instance );
		instances.set( element, instanceMap );
	},
	get( element, key ) {
		return instances.get( element )?.get( key ) || null;
	},
	remove( element, key ) {
		const instanceMap = instances.get( element );
		instanceMap?.delete( key );
		if ( instanceMap && ! instanceMap.size ) {
			instances.delete( element );
		}
	},
};

class BaseComponent {
	constructor( element ) {
		this._element = getElement( element );
		this._listeners = [];
		if ( this._element ) {
			Data.set( this._element, this.constructor.DATA_KEY, this );
		}
	}

	_on( type, handler ) {
		this._element.addEventListener( type, handler );
		this._listeners.push( [ type, handler ] );
	}

	dispose() {
		Data.remove( this._element, this.constructor.DATA_KEY );
		this._listeners.forEach( ( [ type, handler ] ) => this._element.removeEventListener( type, handler ) );
		Object.getOwnPropertyNames( this ).forEach( propertyName => {
			this[ propertyName ] = null;
		} );
	}

	static getInstance( element ) {
		return Data.get( element, this.DATA_KEY );
	}

	static getOrCreateInstance( element, config = {} ) {
		return this.getInstance( element ) || new this( element, 'object' === typeof config ? config : null );
	}

	static get VERSION() {
		return VERSION;
	}

	static get DATA_KEY() {
		return `bs.${ this.NAME }`;
	}

	static get EVENT_KEY() {
		return `.${ this.DATA_KEY }`;
	}
}

const DROPDOWN_DEFAULTS = {
	offset: [ 0, 2 ],
	reference: 'toggle',
	display: 'dynamic',
	autoClose: true,
};

class Dropdown extends BaseComponent {
	constructor( element, config ) {
		super( element );
		this._popper = null;
		this._config = { ...DROPDOWN_DEFAULTS, ...getDataAttributes( this._element ), ...config };
		this._menu = this._getMenuElement();
		this._inNavbar = null !== this._element.closest( '.navbar' );
		this._on( 'click', event => {
			event.preventDefault();
			this.toggle();
		} );
	}

	static get NAME() {
		return 'dropdown';
	}

	static get Default() {
		return DROPDOWN_DEFAULTS;
	}

	toggle() {
		if ( isDisabled( this._element ) ) {
			return;
		}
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

		const parent = this._element.parentNode;
		const relatedTarget = { relatedTarget: this._element };

		if ( trigger( this._element, 'show.bs.dropdown', relatedTarget ).defaultPrevented ) {
			return;
		}

		if ( this._inNavbar ) {
			this._menu.setAttribute( 'data-bs-popper', 'none' );
		} else if ( 'static' === this._config.display ) {
			// Bootstrap still runs Popper here, with its style writes turned off, so it changes nothing.
			this._menu.setAttribute( 'data-bs-popper', 'static' );
		} else {
			let referenceElement = this._element;
			if ( 'parent' === this._config.reference ) {
				referenceElement = parent;
			} else if ( isElement( this._config.reference ) ) {
				referenceElement = getElement( this._config.reference );
			}
			this._popper = createPopper( referenceElement, this._menu, {
				placement: this._getPlacement(),
				offset: this._getOffset(),
			} );
		}

		if ( ! parent.closest( '.navbar-nav' ) ) {
			toggleTouchListeners( true );
		}

		this._element.focus();
		this._element.setAttribute( 'aria-expanded', true );
		this._menu.classList.toggle( CLASS_NAME_SHOW );
		this._element.classList.toggle( CLASS_NAME_SHOW );
		trigger( this._element, 'shown.bs.dropdown', relatedTarget );
	}

	hide() {
		if ( isDisabled( this._element ) || ! this._menu.classList.contains( CLASS_NAME_SHOW ) ) {
			return;
		}
		this._completeHide( { relatedTarget: this._element } );
	}

	dispose() {
		this._popper?.destroy();
		super.dispose();
	}

	update() {
		this._inNavbar = null !== this._element.closest( '.navbar' );
		this._popper?.update();
	}

	_completeHide( relatedTarget ) {
		if ( trigger( this._element, 'hide.bs.dropdown', relatedTarget ).defaultPrevented ) {
			return;
		}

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
	}

	_getPlacement() {
		const { classList } = this._element.parentNode;
		const start = isRTL() ? 'end' : 'start';
		const end = isRTL() ? 'start' : 'end';

		if ( classList.contains( 'dropend' ) ) {
			return isRTL() ? 'left-start' : 'right-start';
		}
		if ( classList.contains( 'dropstart' ) ) {
			return isRTL() ? 'right-start' : 'left-start';
		}

		// Trimmed because custom properties can include spaces.
		const isEnd = 'end' === getComputedStyle( this._menu ).getPropertyValue( '--bs-position' ).trim();
		const base = classList.contains( 'dropup' ) ? 'top' : 'bottom';
		return `${ base }-${ isEnd ? end : start }`;
	}

	_getOffset() {
		const { offset } = this._config;
		return 'string' === typeof offset ? offset.split( ',' ).map( value => Number.parseInt( value, 10 ) ) : offset;
	}

	_selectMenuItem( { key, target } ) {
		const items = [ ...this._menu.querySelectorAll( SELECTOR_VISIBLE_ITEMS ) ].filter( isVisible );
		if ( ! items.length ) {
			return;
		}

		// When the target is not an item, like when the menu just opened, Arrow Up goes to the last item.
		let index = items.indexOf( target );
		if ( -1 === index ) {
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
		if ( event && ( RIGHT_MOUSE_BUTTON === event.button || ( 'keyup' === event.type && TAB_KEY !== event.key ) ) ) {
			return;
		}

		document.querySelectorAll( SELECTOR_DATA_TOGGLE ).forEach( toggle => {
			const context = Dropdown.getInstance( toggle );
			if ( ! context || false === context._config.autoClose || ! context._element.classList.contains( CLASS_NAME_SHOW ) ) {
				return;
			}

			const relatedTarget = { relatedTarget: context._element };

			if ( event ) {
				const composedPath = event.composedPath();
				const isMenuTarget = composedPath.includes( context._menu );
				if (
					composedPath.includes( context._element ) ||
					( 'inside' === context._config.autoClose && ! isMenuTarget ) ||
					( 'outside' === context._config.autoClose && isMenuTarget )
				) {
					return;
				}

				// Tabbing through the menu, or using a field in it, keeps it open.
				if ( context._menu.contains( event.target ) && ( ( 'keyup' === event.type && TAB_KEY === event.key ) || /input|select|option|textarea|form/i.test( event.target.tagName ) ) ) {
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
	 * Arrow keys move through the menu items and Escape closes the menu. Called with the toggle or the menu as this.
	 *
	 * @param {KeyboardEvent} event
	 * @return {void}
	 */
	static dataApiKeydownHandler( event ) {
		const isTextInput = /input|textarea/i.test( event.target.tagName );
		const isArrowKey = ARROW_UP_KEY === event.key || ARROW_DOWN_KEY === event.key;
		if ( isTextInput ? SPACE_KEY === event.key || ( ESCAPE_KEY !== event.key && ( ! isArrowKey || event.target.closest( SELECTOR_MENU ) ) ) : ! isArrowKey && ESCAPE_KEY !== event.key ) {
			return;
		}

		const isActive = this.classList.contains( CLASS_NAME_SHOW );
		if ( ! isActive && ESCAPE_KEY === event.key ) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		if ( isDisabled( this ) ) {
			return;
		}

		const getToggleButton = () => {
			if ( this.matches( SELECTOR_DATA_TOGGLE ) ) {
				return this;
			}
			for ( let sibling = this.previousElementSibling; sibling; sibling = sibling.previousElementSibling ) {
				if ( sibling.matches( SELECTOR_DATA_TOGGLE ) ) {
					return sibling;
				}
			}
		};

		if ( ESCAPE_KEY === event.key ) {
			getToggleButton().focus();
			Dropdown.clearMenus();
			return;
		}

		if ( ! isActive ) {
			getToggleButton().click();
		}
		Dropdown.getInstance( getToggleButton() )._selectMenuItem( event );
	}
}

const TOOLTIP_DEFAULTS = {
	animation: true,
	template: '<div class="tooltip" role="tooltip"><div class="tooltip-arrow"></div><div class="tooltip-inner"></div></div>',
	trigger: 'hover focus',
	title: '',
	delay: 0,
	placement: 'top',
	offset: [ 0, 0 ],
	container: false,
	fallbackPlacements: [ 'top', 'right', 'bottom', 'left' ],
	customClass: '',
};

const HOVER_STATE_SHOW = 'show';
const HOVER_STATE_OUT = 'out';

// Bootstrap's mouseenter and mouseleave: mouseover and mouseout that ignore moves between children.
const isEnterOrLeave = ( event, element ) => ! event.relatedTarget || ( event.relatedTarget !== element && ! element.contains( event.relatedTarget ) );

class Tooltip extends BaseComponent {
	constructor( element, config ) {
		super( element );
		this._isEnabled = true;
		this._timeout = 0;
		this._hoverState = '';
		this._activeTrigger = {};
		this._popper = null;
		this._config = this._getConfig( config );
		this.tip = null;
		this._setListeners();
	}

	static get NAME() {
		return 'tooltip';
	}

	static get Default() {
		return TOOLTIP_DEFAULTS;
	}

	enable() {
		this._isEnabled = true;
	}

	disable() {
		this._isEnabled = false;
	}

	toggleEnabled() {
		this._isEnabled = ! this._isEnabled;
	}

	toggle( event ) {
		if ( ! this._isEnabled ) {
			return;
		}

		if ( event ) {
			this._activeTrigger.click = ! this._activeTrigger.click;
			if ( this._isWithActiveTrigger() ) {
				this._enter();
			} else {
				this._leave();
			}
			return;
		}

		if ( this.getTipElement().classList.contains( CLASS_NAME_SHOW ) ) {
			this._leave();
			return;
		}
		this._enter();
	}

	dispose() {
		clearTimeout( this._timeout );
		this.tip?.remove();
		this._popper?.destroy();
		super.dispose();
	}

	show() {
		if ( 'none' === this._element.style.display ) {
			throw new Error( 'Please use show on visible elements' );
		}

		if ( ! ( this.isWithContent() && this._isEnabled ) ) {
			return;
		}

		const showEvent = trigger( this._element, 'show.bs.tooltip' );
		const root = this._element.getRootNode();
		const isInTheDom = root instanceof ShadowRoot ? root.contains( this._element ) : this._element.ownerDocument.documentElement.contains( this._element );

		if ( showEvent.defaultPrevented || ! isInTheDom ) {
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
		this.setContent();

		if ( this._config.animation ) {
			tip.classList.add( CLASS_NAME_FADE );
		}

		const placement = 'function' === typeof this._config.placement ? this._config.placement.call( this, tip, this._element ) : this._config.placement;
		const attachment = this._getAttachment( placement );
		this._addAttachmentClass( attachment );

		Data.set( tip, this.constructor.DATA_KEY, this );

		if ( ! this._element.ownerDocument.documentElement.contains( this.tip ) ) {
			this._config.container.append( tip );
			trigger( this._element, 'inserted.bs.tooltip' );
		}

		if ( this._popper ) {
			this._popper.update();
		} else {
			this._popper = createPopper( this._element, tip, {
				placement: attachment,
				offset: this._getOffset(),
				fallbackPlacements: this._config.fallbackPlacements,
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

		const customClass = 'function' === typeof this._config.customClass ? this._config.customClass() : this._config.customClass;
		if ( customClass ) {
			tip.classList.add( ...customClass.split( ' ' ) );
		}

		toggleTouchListeners( true );

		const complete = () => {
			const prevHoverState = this._hoverState;
			this._hoverState = null;
			trigger( this._element, 'shown.bs.tooltip' );
			if ( HOVER_STATE_OUT === prevHoverState ) {
				this._leave();
			}
		};

		afterTransition( complete, this.tip, this.tip.classList.contains( CLASS_NAME_FADE ) );
	}

	hide() {
		if ( ! this._popper ) {
			return;
		}

		const tip = this.getTipElement();
		const complete = () => {
			if ( this._isWithActiveTrigger() ) {
				return;
			}
			if ( HOVER_STATE_SHOW !== this._hoverState ) {
				tip.remove();
			}
			this._cleanTipClass();
			this._element.removeAttribute( 'aria-describedby' );
			trigger( this._element, 'hidden.bs.tooltip' );
			if ( this._popper ) {
				this._popper.destroy();
				this._popper = null;
			}
		};

		if ( trigger( this._element, 'hide.bs.tooltip' ).defaultPrevented ) {
			return;
		}

		tip.classList.remove( CLASS_NAME_SHOW );
		toggleTouchListeners( false );
		this._activeTrigger.click = false;
		this._activeTrigger.focus = false;
		this._activeTrigger.hover = false;
		afterTransition( complete, this.tip, this.tip.classList.contains( CLASS_NAME_FADE ) );
		this._hoverState = '';
	}

	update() {
		this._popper?.update();
	}

	isWithContent() {
		return Boolean( this.getTitle() );
	}

	getTipElement() {
		if ( ! this.tip ) {
			const element = document.createElement( 'div' );
			element.innerHTML = this._config.template;
			this.tip = element.firstElementChild;
		}
		return this.tip;
	}

	setContent() {
		const tip = this.getTipElement();
		const inner = tip.querySelector( '.tooltip-inner' );
		if ( inner ) {
			inner.textContent = this.getTitle();
		}
		tip.classList.remove( CLASS_NAME_FADE, CLASS_NAME_SHOW );
	}

	getTitle() {
		const title = this._element.getAttribute( 'data-bs-original-title' );
		if ( title ) {
			return title;
		}
		return 'function' === typeof this._config.title ? this._config.title.call( this._element ) : this._config.title;
	}

	updateAttachment( attachment ) {
		if ( 'right' === attachment ) {
			return 'end';
		}
		if ( 'left' === attachment ) {
			return 'start';
		}
		return attachment;
	}

	_getOffset() {
		const { offset } = this._config;
		return 'string' === typeof offset ? offset.split( ',' ).map( value => Number.parseInt( value, 10 ) ) : offset;
	}

	_addAttachmentClass( attachment ) {
		this.getTipElement().classList.add( `bs-tooltip-${ this.updateAttachment( attachment ) }` );
	}

	_getAttachment( placement ) {
		if ( 'right' === placement ) {
			return isRTL() ? 'left' : 'right';
		}
		if ( 'left' === placement ) {
			return isRTL() ? 'right' : 'left';
		}
		return placement;
	}

	_setListeners() {
		this._config.trigger.split( ' ' ).forEach( triggerName => {
			if ( 'click' === triggerName ) {
				this._on( 'click', event => this.toggle( event ) );
			} else if ( 'hover' === triggerName ) {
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

		if ( this.getTipElement().classList.contains( CLASS_NAME_SHOW ) || HOVER_STATE_SHOW === this._hoverState ) {
			this._hoverState = HOVER_STATE_SHOW;
			return;
		}

		clearTimeout( this._timeout );
		this._hoverState = HOVER_STATE_SHOW;

		if ( ! this._config.delay.show ) {
			this.show();
			return;
		}

		this._timeout = setTimeout( () => {
			if ( HOVER_STATE_SHOW === this._hoverState ) {
				this.show();
			}
		}, this._config.delay.show );
	}

	_leave( event ) {
		if ( event ) {
			this._activeTrigger[ 'focusout' === event.type ? 'focus' : 'hover' ] = this._element.contains( event.relatedTarget );
		}

		if ( this._isWithActiveTrigger() ) {
			return;
		}

		clearTimeout( this._timeout );
		this._hoverState = HOVER_STATE_OUT;

		if ( ! this._config.delay.hide ) {
			this.hide();
			return;
		}

		this._timeout = setTimeout( () => {
			if ( HOVER_STATE_OUT === this._hoverState ) {
				this.hide();
			}
		}, this._config.delay.hide );
	}

	_isWithActiveTrigger() {
		return Object.values( this._activeTrigger ).some( Boolean );
	}

	_getConfig( config ) {
		const merged = {
			...TOOLTIP_DEFAULTS,
			...getDataAttributes( this._element ),
			... 'object' === typeof config && config ? config : {},
		};

		merged.container = false === merged.container ? document.body : getElement( merged.container );

		if ( 'number' === typeof merged.delay ) {
			merged.delay = { show: merged.delay, hide: merged.delay };
		}
		merged.delay = merged.delay || {};

		if ( 'number' === typeof merged.title ) {
			merged.title = merged.title.toString();
		}

		return merged;
	}

	_cleanTipClass() {
		const tip = this.getTipElement();
		[ ...tip.classList ].filter( className => className.startsWith( 'bs-tooltip' ) ).forEach( className => tip.classList.remove( className ) );
	}

	_handlePopperPlacementChange( state ) {
		this.tip = state.elements.popper;
		this._cleanTipClass();
		this._addAttachmentClass( this._getAttachment( state.placement ) );
	}
}

/**
 * The jQuery plugin for a component: $( el ).tooltip( 'show' ) or $( el ).dropdown( options ).
 *
 * @param {Function} Component Dropdown or Tooltip.
 * @return {Function} The plugin, called with a jQuery collection as this.
 */
const createJQueryInterface = Component => function( config ) {
	return this.each( function() {
		const data = Component.getOrCreateInstance( this, config );
		if ( 'string' === typeof config ) {
			if ( undefined === data[ config ] ) {
				throw new TypeError( `No method named "${ config }"` );
			}
			data[ config ]();
		}
	} );
};

Dropdown.jQueryInterface = createJQueryInterface( Dropdown );
Tooltip.jQueryInterface = createJQueryInterface( Tooltip );

/**
 * Start listening for dropdown toggles, and add $.fn.dropdown and $.fn.tooltip once the page loads.
 *
 * @return {void}
 */
function initDataApi() {
	delegate( 'keydown', SELECTOR_DATA_TOGGLE, Dropdown.dataApiKeydownHandler );
	delegate( 'keydown', SELECTOR_MENU, Dropdown.dataApiKeydownHandler );
	document.addEventListener( 'click', Dropdown.clearMenus );
	document.addEventListener( 'keyup', Dropdown.clearMenus );
	delegate( 'click', SELECTOR_DATA_TOGGLE, function( event ) {
		event.preventDefault();
		Dropdown.getOrCreateInstance( this );
	} );

	const addJQueryPlugins = () => {
		const $ = getjQuery();
		if ( ! $ ) {
			return;
		}
		[ Dropdown, Tooltip ].forEach( Component => {
			const name = Component.NAME;
			const previous = $.fn[ name ];
			$.fn[ name ] = Component.jQueryInterface;
			$.fn[ name ].Constructor = Component;
			$.fn[ name ].noConflict = () => {
				$.fn[ name ] = previous;
				return Component.jQueryInterface;
			};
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
