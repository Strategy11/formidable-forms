/*!
 * Positioning for admin tooltips and dropdown menus.
 *
 * Based on @popperjs/core v2.11.8, MIT License, Copyright (c) 2019 Federico Zivolo.
 * https://github.com/popperjs/popper-core/blob/master/LICENSE.md
 */

/**
 * Only what Bootstrap's tooltip and dropdown ask of Popper is kept: absolute positioning, the default
 * modifiers in their default order, and the offset, fallbackPlacements and arrow options. Each update
 * writes the same inline styles and data-popper-* attributes, in the same order, as Popper does, so the
 * markup does not change. Not kept: the modifier API, virtual elements, the fixed strategy, the auto
 * placement, padding and the other modifier options.
 */

const TOP = 'top';
const BOTTOM = 'bottom';
const RIGHT = 'right';
const LEFT = 'left';
const START = 'start';
const END = 'end';
const BASE_PLACEMENTS = [ TOP, BOTTOM, RIGHT, LEFT ];
const OPPOSITE_SIDE = { left: RIGHT, right: LEFT, bottom: TOP, top: BOTTOM };
const OPPOSITE_VARIATION = { start: END, end: START };
const UNSET_SIDES = { top: 'auto', right: 'auto', bottom: 'auto', left: 'auto' };
const PASSIVE = { passive: true };
const { max, min, round } = Math;

const getWindow = node => {
	if ( ! node ) {
		return window;
	}
	if ( node.toString() === '[object Window]' ) {
		return node;
	}
	return node.ownerDocument?.defaultView || window;
};

const isElement = node => node instanceof getWindow( node ).Element || node instanceof Element;

const isHTMLElement = node => node instanceof getWindow( node ).HTMLElement || node instanceof HTMLElement;

const isShadowRoot = node => node instanceof getWindow( node ).ShadowRoot || node instanceof ShadowRoot;

const getNodeName = element => element ? ( element.nodeName || '' ).toLowerCase() : null;

const getDocumentElement = element => ( ( isElement( element ) ? element.ownerDocument : element.document ) || window.document ).documentElement;

const getComputedStyle = element => getWindow( element ).getComputedStyle( element );

// Popper reads the client hints brands first. Those never name Safari or Firefox, so the user agent gives the same answers.
const getUAString = () => navigator.userAgent;

// Safari reports visual viewport offsets differently from every other browser.
const isLayoutViewport = () => ! /^((?!chrome|android).)*safari/i.test( getUAString() );

function getBoundingClientRect( element, includeScale = false ) {
	const clientRect = element.getBoundingClientRect();
	let scaleX = 1;
	let scaleY = 1;

	if ( includeScale && isHTMLElement( element ) ) {
		scaleX = element.offsetWidth > 0 ? round( clientRect.width ) / element.offsetWidth || 1 : 1;
		scaleY = element.offsetHeight > 0 ? round( clientRect.height ) / element.offsetHeight || 1 : 1;
	}

	const x = clientRect.left / scaleX;
	const y = clientRect.top / scaleY;
	const width = clientRect.width / scaleX;
	const height = clientRect.height / scaleY;

	return { width, height, top: y, right: x + width, bottom: y + height, left: x, x, y };
}

function getWindowScroll( node ) {
	const win = getWindow( node );
	return { scrollLeft: win.pageXOffset, scrollTop: win.pageYOffset };
}

function getNodeScroll( node ) {
	if ( node === getWindow( node ) || ! isHTMLElement( node ) ) {
		return getWindowScroll( node );
	}
	return { scrollLeft: node.scrollLeft, scrollTop: node.scrollTop };
}

const getWindowScrollBarX = element => getBoundingClientRect( getDocumentElement( element ) ).left + getWindowScroll( element ).scrollLeft;

function isScrollParent( element ) {
	const { overflow, overflowX, overflowY } = getComputedStyle( element );
	return /auto|scroll|overlay|hidden/.test( overflow + overflowY + overflowX );
}

function isElementScaled( element ) {
	const rect = element.getBoundingClientRect();
	const scaleX = round( rect.width ) / element.offsetWidth || 1;
	const scaleY = round( rect.height ) / element.offsetHeight || 1;
	return scaleX !== 1 || scaleY !== 1;
}

/**
 * The rect of the reference relative to the popper's offset parent, including transforms.
 *
 * @param {Element}        element
 * @param {Element|Window} offsetParent
 * @return {Object} The x, y, width and height.
 */
function getCompositeRect( element, offsetParent ) {
	const isOffsetParentAnElement = isHTMLElement( offsetParent );
	const documentElement = getDocumentElement( offsetParent );
	const rect = getBoundingClientRect( element, isOffsetParentAnElement && isElementScaled( offsetParent ) );
	let scroll = { scrollLeft: 0, scrollTop: 0 };
	let offsets = { x: 0, y: 0 };

	if ( getNodeName( offsetParent ) !== 'body' || isScrollParent( documentElement ) ) {
		scroll = getNodeScroll( offsetParent );
	}

	if ( isOffsetParentAnElement ) {
		offsets = getBoundingClientRect( offsetParent, true );
		offsets.x += offsetParent.clientLeft;
		offsets.y += offsetParent.clientTop;
	} else if ( documentElement ) {
		offsets.x = getWindowScrollBarX( documentElement );
	}

	return {
		x: rect.left + scroll.scrollLeft - offsets.x,
		y: rect.top + scroll.scrollTop - offsets.y,
		width: rect.width,
		height: rect.height,
	};
}

/**
 * The layout size of an element, ignoring transforms.
 *
 * @param {HTMLElement} element
 * @return {Object} The x, y, width and height.
 */
function getLayoutRect( element ) {
	const clientRect = getBoundingClientRect( element );
	let width = element.offsetWidth;
	let height = element.offsetHeight;

	if ( Math.abs( clientRect.width - width ) <= 1 ) {
		( { width } = clientRect );
	}
	if ( Math.abs( clientRect.height - height ) <= 1 ) {
		( { height } = clientRect );
	}

	return { x: element.offsetLeft, y: element.offsetTop, width, height };
}

function getParentNode( element ) {
	if ( getNodeName( element ) === 'html' ) {
		return element;
	}
	return element.assignedSlot || element.parentNode || ( isShadowRoot( element ) ? element.host : null ) || getDocumentElement( element );
}

function getScrollParent( node ) {
	if ( [ 'html', 'body', '#document' ].includes( getNodeName( node ) ) ) {
		return node.ownerDocument.body;
	}
	if ( isHTMLElement( node ) && isScrollParent( node ) ) {
		return node;
	}
	return getScrollParent( getParentNode( node ) );
}

/**
 * Every scroll parent up to the window, which is what scroll listeners are added to.
 *
 * @param {Element} element
 * @param {Array}   list
 * @return {Array} The scroll parents.
 */
function listScrollParents( element, list = [] ) {
	const scrollParent = getScrollParent( element );
	const isBody = scrollParent === element.ownerDocument?.body;
	const win = getWindow( scrollParent );
	const target = isBody ? [ win ].concat( win.visualViewport || [], isScrollParent( scrollParent ) ? scrollParent : [] ) : scrollParent;
	const updatedList = list.concat( target );
	return isBody ? updatedList : updatedList.concat( listScrollParents( getParentNode( target ) ) );
}

function getTrueOffsetParent( element ) {
	if ( ! isHTMLElement( element ) || getComputedStyle( element ).position === 'fixed' ) {
		return null;
	}
	return element.offsetParent;
}

// offsetParent is null for fixed elements, while absolute elements return the containing block.
function getContainingBlock( element ) {
	const isFirefox = /firefox/i.test( getUAString() );
	let currentNode = getParentNode( element );

	if ( isShadowRoot( currentNode ) ) {
		currentNode = currentNode.host;
	}

	while ( isHTMLElement( currentNode ) && ! [ 'html', 'body' ].includes( getNodeName( currentNode ) ) ) {
		const css = getComputedStyle( currentNode );
		if (
			css.transform !== 'none' ||
			css.perspective !== 'none' ||
			css.contain === 'paint' ||
			[ 'transform', 'perspective' ].includes( css.willChange ) ||
			( isFirefox && css.willChange === 'filter' ) ||
			( isFirefox && css.filter && css.filter !== 'none' )
		) {
			return currentNode;
		}
		currentNode = currentNode.parentNode;
	}

	return null;
}

function getOffsetParent( element ) {
	const win = getWindow( element );
	let offsetParent = getTrueOffsetParent( element );

	while ( offsetParent && [ 'table', 'td', 'th' ].includes( getNodeName( offsetParent ) ) && getComputedStyle( offsetParent ).position === 'static' ) {
		offsetParent = getTrueOffsetParent( offsetParent );
	}

	if ( offsetParent && ( getNodeName( offsetParent ) === 'html' || ( getNodeName( offsetParent ) === 'body' && getComputedStyle( offsetParent ).position === 'static' ) ) ) {
		return win;
	}

	return offsetParent || getContainingBlock( element ) || win;
}

function getViewportRect( element ) {
	const win = getWindow( element );
	const html = getDocumentElement( element );
	const { visualViewport } = win;
	let width = html.clientWidth;
	let height = html.clientHeight;
	let x = 0;
	let y = 0;

	if ( visualViewport ) {
		( { width, height } = visualViewport );
		if ( isLayoutViewport() ) {
			x = visualViewport.offsetLeft;
			y = visualViewport.offsetTop;
		}
	}

	return { width, height, x: x + getWindowScrollBarX( element ), y };
}

function contains( parent, child ) {
	if ( parent.contains( child ) ) {
		return true;
	}

	const rootNode = child.getRootNode?.();
	if ( rootNode && isShadowRoot( rootNode ) ) {
		let next = child;
		do {
			if ( next && parent.isSameNode( next ) ) {
				return true;
			}
			next = next.parentNode || next.host;
		} while ( next );
	}

	return false;
}

const rectToClientRect = rect => ( {
	...rect,
	left: rect.x,
	top: rect.y,
	right: rect.x + rect.width,
	bottom: rect.y + rect.height,
} );

function getInnerBoundingClientRect( element ) {
	const rect = getBoundingClientRect( element );
	rect.top = rect.top + element.clientTop;
	rect.left = rect.left + element.clientLeft;
	rect.bottom = rect.top + element.clientHeight;
	rect.right = rect.left + element.clientWidth;
	rect.width = element.clientWidth;
	rect.height = element.clientHeight;
	rect.x = rect.left;
	rect.y = rect.top;
	return rect;
}

/**
 * The overflow containers that clip an element, other than the body.
 *
 * @param {Element} element
 * @return {Element[]} The clipping parents.
 */
function getClippingParents( element ) {
	const clippingParents = listScrollParents( getParentNode( element ) );
	const canEscapeClipping = [ 'absolute', 'fixed' ].includes( getComputedStyle( element ).position );
	const clipperElement = canEscapeClipping && isHTMLElement( element ) ? getOffsetParent( element ) : element;

	if ( ! isElement( clipperElement ) ) {
		return [];
	}

	return clippingParents.filter( clippingParent => isElement( clippingParent ) && contains( clippingParent, clipperElement ) && getNodeName( clippingParent ) !== 'body' );
}

/**
 * The area an element can be seen in: the viewport, cut down by every clipping parent.
 *
 * @param {Element} element
 * @return {Object} The client rect.
 */
function getClippingRect( element ) {
	const clippingParents = [ ...getClippingParents( element ), 'viewport' ];
	const getRect = clippingParent => 'viewport' === clippingParent ? rectToClientRect( getViewportRect( element ) ) : getInnerBoundingClientRect( clippingParent );
	const clippingRect = clippingParents.reduce( ( accRect, clippingParent ) => {
		const rect = getRect( clippingParent );
		accRect.top = max( rect.top, accRect.top );
		accRect.right = min( rect.right, accRect.right );
		accRect.bottom = min( rect.bottom, accRect.bottom );
		accRect.left = max( rect.left, accRect.left );
		return accRect;
	}, getRect( clippingParents[ 0 ] ) );

	clippingRect.width = clippingRect.right - clippingRect.left;
	clippingRect.height = clippingRect.bottom - clippingRect.top;
	clippingRect.x = clippingRect.left;
	clippingRect.y = clippingRect.top;
	return clippingRect;
}

const getBasePlacement = placement => placement.split( '-' )[ 0 ];

const getVariation = placement => placement.split( '-' )[ 1 ];

const getMainAxisFromPlacement = placement => [ TOP, BOTTOM ].includes( placement ) ? 'x' : 'y';

const getOppositePlacement = placement => placement.replace( /left|right|bottom|top/g, matched => OPPOSITE_SIDE[ matched ] );

const getOppositeVariationPlacement = placement => placement.replace( /start|end/g, matched => OPPOSITE_VARIATION[ matched ] );

const within = ( minValue, value, maxValue ) => max( minValue, min( value, maxValue ) );

function computeOffsets( reference, element, placement ) {
	const basePlacement = getBasePlacement( placement );
	const variation = getVariation( placement );
	const commonX = reference.x + ( reference.width / 2 ) - ( element.width / 2 );
	const commonY = reference.y + ( reference.height / 2 ) - ( element.height / 2 );
	let offsets;

	switch ( basePlacement ) {
		case TOP:
			offsets = { x: commonX, y: reference.y - element.height };
			break;
		case BOTTOM:
			offsets = { x: commonX, y: reference.y + reference.height };
			break;
		case RIGHT:
			offsets = { x: reference.x + reference.width, y: commonY };
			break;
		case LEFT:
			offsets = { x: reference.x - element.width, y: commonY };
			break;
		default:
			offsets = { x: reference.x, y: reference.y };
	}

	const mainAxis = getMainAxisFromPlacement( basePlacement );
	const len = mainAxis === 'y' ? 'height' : 'width';

	if ( START === variation ) {
		offsets[ mainAxis ] = offsets[ mainAxis ] - ( ( reference[ len ] / 2 ) - ( element[ len ] / 2 ) );
	} else if ( END === variation ) {
		offsets[ mainAxis ] = offsets[ mainAxis ] + ( ( reference[ len ] / 2 ) - ( element[ len ] / 2 ) );
	}

	return offsets;
}

/**
 * How far each side of the popper, or of the reference, is outside its clipping area.
 * Positive means overflowing.
 *
 * @param {Object}  state
 * @param {Object}  options
 * @param {string}  [options.placement]
 * @param {string}  [options.elementContext] 'popper' or 'reference'.
 * @param {boolean} [options.altBoundary]    Measure against the other element's clipping area.
 * @return {Object} The overflow of each side.
 */
function detectOverflow( state, { placement = state.placement, elementContext = 'popper', altBoundary = false } = {} ) {
	const altContext = 'popper' === elementContext ? 'reference' : 'popper';
	const popperRect = state.rects.popper;
	const clippingClientRect = getClippingRect( state.elements[ altBoundary ? altContext : elementContext ] );
	const referenceClientRect = getBoundingClientRect( state.elements.reference );
	const popperClientRect = rectToClientRect( { ...popperRect, ...computeOffsets( referenceClientRect, popperRect, placement ) } );
	const elementClientRect = 'popper' === elementContext ? popperClientRect : referenceClientRect;
	const overflowOffsets = {
		top: clippingClientRect.top - elementClientRect.top,
		bottom: elementClientRect.bottom - clippingClientRect.bottom,
		left: clippingClientRect.left - elementClientRect.left,
		right: elementClientRect.right - clippingClientRect.right,
	};

	// Offsets only apply to the popper.
	const offsetData = state.modifiersData.offset;
	if ( 'popper' === elementContext && offsetData ) {
		const offset = offsetData( placement );
		Object.keys( overflowOffsets ).forEach( key => {
			const multiply = [ RIGHT, BOTTOM ].includes( key ) ? 1 : -1;
			const axis = [ TOP, BOTTOM ].includes( key ) ? 'y' : 'x';
			overflowOffsets[ key ] += offset[ axis ] * multiply;
		} );
	}

	return overflowOffsets;
}

function popperOffsets( state ) {
	state.modifiersData.popperOffsets = computeOffsets( state.rects.reference, state.rects.popper, state.placement );
}

function offsetModifier( state ) {
	const [ skidding = 0, distance = 0 ] = state.options.offset || [];
	const getOffset = placement => {
		const basePlacement = getBasePlacement( placement );
		const signedDistance = ( distance || 0 ) * ( [ LEFT, TOP ].includes( basePlacement ) ? -1 : 1 );
		return [ LEFT, RIGHT ].includes( basePlacement ) ? { x: signedDistance, y: skidding || 0 } : { x: skidding || 0, y: signedDistance };
	};
	const { x, y } = getOffset( state.placement );

	state.modifiersData.popperOffsets.x += x;
	state.modifiersData.popperOffsets.y += y;
	state.modifiersData.offset = getOffset;
}

/**
 * Moves the popper to a fallback placement when it does not fit.
 *
 * @param {Object} state
 * @return {void}
 */
function flip( state ) {
	if ( state.modifiersData.flip._skip ) {
		return;
	}

	const preferredPlacement = state.options.placement;
	const isBasePlacement = getBasePlacement( preferredPlacement ) === preferredPlacement;
	const oppositePlacement = getOppositePlacement( preferredPlacement );
	let { fallbackPlacements } = state.options;
	if ( ! fallbackPlacements ) {
		fallbackPlacements = isBasePlacement ? [ oppositePlacement ] : [ getOppositeVariationPlacement( preferredPlacement ), oppositePlacement, getOppositeVariationPlacement( oppositePlacement ) ];
	}

	const placements = [ preferredPlacement, ...fallbackPlacements ];
	const referenceRect = state.rects.reference;
	const popperRect = state.rects.popper;
	const checksMap = new Map();
	let [ firstFittingPlacement ] = placements;
	let makeFallbackChecks = true;

	for ( const placement of placements ) {
		const basePlacement = getBasePlacement( placement );
		const isStartVariation = getVariation( placement ) === START;
		const isVertical = [ TOP, BOTTOM ].includes( basePlacement );
		const len = isVertical ? 'width' : 'height';
		const overflow = detectOverflow( state, { placement } );
		let mainVariationSide;
		if ( isVertical ) {
			mainVariationSide = isStartVariation ? RIGHT : LEFT;
		} else {
			mainVariationSide = isStartVariation ? BOTTOM : TOP;
		}

		if ( referenceRect[ len ] > popperRect[ len ] ) {
			mainVariationSide = getOppositePlacement( mainVariationSide );
		}

		const altVariationSide = getOppositePlacement( mainVariationSide );
		const checks = [ overflow[ basePlacement ] <= 0, overflow[ mainVariationSide ] <= 0, overflow[ altVariationSide ] <= 0 ];

		if ( checks.every( Boolean ) ) {
			firstFittingPlacement = placement;
			makeFallbackChecks = false;
			break;
		}

		checksMap.set( placement, checks );
	}

	// Nothing fits, so use the placement that passes the most checks, in order.
	for ( let i = 3; makeFallbackChecks && i > 0; i-- ) {
		const fittingPlacement = placements.find( placement => checksMap.get( placement )?.slice( 0, i ).every( Boolean ) );
		if ( fittingPlacement ) {
			firstFittingPlacement = fittingPlacement;
			makeFallbackChecks = false;
		}
	}

	if ( state.placement !== firstFittingPlacement ) {
		state.modifiersData.flip._skip = true;
		state.placement = firstFittingPlacement;
		state.reset = true;
	}
}

/**
 * Keeps the popper inside its clipping area along its main axis, while staying next to its reference.
 *
 * @param {Object} state
 * @return {void}
 */
function preventOverflow( state ) {
	const overflow = detectOverflow( state );
	const variation = getVariation( state.placement );
	const mainAxis = getMainAxisFromPlacement( getBasePlacement( state.placement ) );
	const { popperOffsets: offsets } = state.modifiersData;
	const referenceRect = state.rects.reference;
	const popperRect = state.rects.popper;
	const mainSide = mainAxis === 'y' ? TOP : LEFT;
	const altSide = mainAxis === 'y' ? BOTTOM : RIGHT;
	const len = mainAxis === 'y' ? 'height' : 'width';
	const offset = offsets[ mainAxis ];
	const additive = -popperRect[ len ] / 2;
	const minLen = variation === START ? referenceRect[ len ] : popperRect[ len ];
	const maxLen = variation === START ? -popperRect[ len ] : -referenceRect[ len ];
	const arrowElement = state.elements.arrow;
	const arrowRect = arrowElement ? getLayoutRect( arrowElement ) : { width: 0, height: 0 };
	// Keep the arrow inside the reference when the reference is small and near an edge.
	const arrowLen = within( 0, referenceRect[ len ], arrowRect[ len ] );
	const minOffset = ! variation ? ( referenceRect[ len ] / 2 ) - additive - arrowLen : minLen - arrowLen;
	const maxOffset = ! variation ? ( -referenceRect[ len ] / 2 ) + additive + arrowLen : maxLen + arrowLen;
	const arrowOffsetParent = arrowElement && getOffsetParent( arrowElement );
	let clientOffset = 0;
	if ( arrowOffsetParent ) {
		clientOffset = ( mainAxis === 'y' ? arrowOffsetParent.clientTop : arrowOffsetParent.clientLeft ) || 0;
	}
	const offsetModifierValue = state.modifiersData.offset?.( state.placement )[ mainAxis ] ?? 0;
	const tetherMin = offset + minOffset - offsetModifierValue - clientOffset;
	const tetherMax = offset + maxOffset - offsetModifierValue;
	const preventedOffset = within( min( offset + overflow[ mainSide ], tetherMin ), offset, max( offset - overflow[ altSide ], tetherMax ) );

	offsets[ mainAxis ] = preventedOffset;
	state.modifiersData.preventOverflow = { x: 0, y: 0, [ mainAxis ]: preventedOffset - offset };
}

function arrow( state ) {
	const arrowElement = state.elements.arrow;
	const offsets = state.modifiersData.popperOffsets;
	const axis = getMainAxisFromPlacement( getBasePlacement( state.placement ) );
	const len = axis === 'y' ? 'height' : 'width';

	if ( ! arrowElement ) {
		return;
	}

	const arrowRect = getLayoutRect( arrowElement );
	const endDiff = state.rects.reference[ len ] + state.rects.reference[ axis ] - offsets[ axis ] - state.rects.popper[ len ];
	const startDiff = offsets[ axis ] - state.rects.reference[ axis ];
	const arrowOffsetParent = getOffsetParent( arrowElement );
	let clientSize = 0;
	if ( arrowOffsetParent ) {
		clientSize = ( axis === 'y' ? arrowOffsetParent.clientHeight : arrowOffsetParent.clientWidth ) || 0;
	}
	// Keep the arrow inside the popper when the reference center is outside of it.
	const center = ( clientSize / 2 ) - ( arrowRect[ len ] / 2 ) + ( ( endDiff / 2 ) - ( startDiff / 2 ) );
	const offset = within( 0, center, clientSize - arrowRect[ len ] );

	state.modifiersData.arrow = { [ axis ]: offset, centerOffset: offset - center };
}

const NO_OFFSETS = { x: 0, y: 0 };

const getSideOffsets = ( overflow, rect, preventedOffsets = NO_OFFSETS ) => ( {
	top: overflow.top - rect.height - preventedOffsets.y,
	right: overflow.right - rect.width + preventedOffsets.x,
	bottom: overflow.bottom - rect.height + preventedOffsets.y,
	left: overflow.left - rect.width - preventedOffsets.x,
} );

const isAnySideFullyClipped = overflow => [ TOP, RIGHT, BOTTOM, LEFT ].some( side => overflow[ side ] >= 0 );

function hide( state ) {
	const referenceOverflow = detectOverflow( state, { elementContext: 'reference' } );
	const popperAltOverflow = detectOverflow( state, { altBoundary: true } );

	state.attributes.popper = {
		...state.attributes.popper,
		'data-popper-reference-hidden': isAnySideFullyClipped( getSideOffsets( referenceOverflow, state.rects.reference ) ),
		'data-popper-escaped': isAnySideFullyClipped( getSideOffsets( popperAltOverflow, state.rects.popper, state.modifiersData.preventOverflow ) ),
	};
}

/**
 * Turns offsets into the inline styles Popper writes: a GPU transform, with the sides the popper is
 * anchored to set to 0 and the others to auto.
 *
 * @param {Object}  options
 * @param {Element} options.popper
 * @param {Object}  options.popperRect
 * @param {string}  options.placement  The base placement.
 * @param {string}  options.variation
 * @param {Object}  options.offsets
 * @param {string}  options.position
 * @param {boolean} options.adaptive   Anchor to the bottom or right side when that is where the popper grows from.
 * @return {Object} The styles.
 */
function mapToStyles( { popper, popperRect, placement, variation, offsets, position, adaptive } ) {
	let { x = 0, y = 0 } = offsets;
	const hasX = Object.prototype.hasOwnProperty.call( offsets, 'x' );
	const hasY = Object.prototype.hasOwnProperty.call( offsets, 'y' );
	let sideX = LEFT;
	let sideY = TOP;

	if ( adaptive ) {
		let offsetParent = getOffsetParent( popper );
		let heightProp = 'clientHeight';
		let widthProp = 'clientWidth';

		if ( offsetParent === getWindow( popper ) ) {
			offsetParent = getDocumentElement( popper );
			if ( getComputedStyle( offsetParent ).position !== 'static' && position === 'absolute' ) {
				heightProp = 'scrollHeight';
				widthProp = 'scrollWidth';
			}
		}

		if ( placement === TOP || ( ( placement === LEFT || placement === RIGHT ) && variation === END ) ) {
			sideY = BOTTOM;
			y -= offsetParent[ heightProp ] - popperRect.height;
		}

		if ( placement === LEFT || ( ( placement === TOP || placement === BOTTOM ) && variation === END ) ) {
			sideX = RIGHT;
			x -= offsetParent[ widthProp ] - popperRect.width;
		}
	}

	// Round to the nearest subpixel the screen can show.
	const dpr = getWindow( popper ).devicePixelRatio || 1;
	x = round( x * dpr ) / dpr || 0;
	y = round( y * dpr ) / dpr || 0;

	return {
		position,
		... adaptive && UNSET_SIDES,
		[ sideY ]: hasY ? '0' : '',
		[ sideX ]: hasX ? '0' : '',
		transform: ( window.devicePixelRatio || 1 ) <= 1 ? `translate(${ x }px, ${ y }px)` : `translate3d(${ x }px, ${ y }px, 0)`,
	};
}

function computeStyles( state ) {
	const commonStyles = {
		placement: getBasePlacement( state.placement ),
		variation: getVariation( state.placement ),
		popper: state.elements.popper,
		popperRect: state.rects.popper,
	};

	state.styles.popper = {
		...state.styles.popper,
		...mapToStyles( { ...commonStyles, offsets: state.modifiersData.popperOffsets, position: 'absolute', adaptive: true } ),
	};

	if ( state.modifiersData.arrow ) {
		state.styles.arrow = {
			...state.styles.arrow,
			...mapToStyles( { ...commonStyles, offsets: state.modifiersData.arrow, position: 'absolute', adaptive: false } ),
		};
	}

	state.attributes.popper = { ...state.attributes.popper, 'data-popper-placement': state.placement };
}

function applyStyles( state ) {
	Object.keys( state.elements ).forEach( name => {
		const element = state.elements[ name ];
		const attributes = state.attributes[ name ] || {};

		if ( ! isHTMLElement( element ) ) {
			return;
		}

		Object.assign( element.style, state.styles[ name ] || {} );
		Object.keys( attributes ).forEach( attribute => {
			const value = attributes[ attribute ];
			if ( false === value ) {
				element.removeAttribute( attribute );
			} else {
				element.setAttribute( attribute, true === value ? '' : value );
			}
		} );
	} );
}

// Same order as Popper's default modifiers once they are sorted into their phases.
const MODIFIERS = [ popperOffsets, offsetModifier, flip, preventOverflow, arrow, hide, computeStyles, applyStyles ];

/**
 * Position an element next to a reference element and keep it there while the page scrolls or resizes.
 *
 * @param {Element}     reference
 * @param {HTMLElement} popper
 * @param {Object}      options
 * @param {string}      options.placement            One of top, bottom, left or right, with an optional -start or -end.
 * @param {Array}       [options.offset]             The skidding and distance, in pixels.
 * @param {Array}       [options.fallbackPlacements] Placements to try when it does not fit.
 * @param {string}      [options.arrow]              A selector for an arrow inside the popper.
 * @param {Function}    [options.onUpdate]           Called with the state after each update writes to the DOM.
 * @param {Function}    [options.onFirstUpdate]      Called with the state after the first update.
 * @return {Object} The instance, with update(), forceUpdate() and destroy().
 */
function createPopper( reference, popper, options ) {
	const state = {
		placement: options.placement,
		options,
		modifiersData: {},
		elements: { reference, popper },
		attributes: {},
		styles: {},
	};
	let isDestroyed = false;
	let pending;

	const arrowElement = options.arrow && popper.querySelector( options.arrow );
	if ( arrowElement && contains( popper, arrowElement ) ) {
		state.elements.arrow = arrowElement;
	}

	// The styles Popper sets before the first update, and clears again on destroy.
	const initialStyles = {
		popper: { position: 'absolute', left: '0', top: '0', margin: '0' },
		arrow: { position: 'absolute' },
		reference: {},
	};
	Object.assign( popper.style, initialStyles.popper );
	state.styles = initialStyles;
	if ( state.elements.arrow ) {
		Object.assign( state.elements.arrow.style, initialStyles.arrow );
	}

	const forceUpdate = () => {
		if ( isDestroyed ) {
			return;
		}

		state.rects = {
			reference: getCompositeRect( reference, getOffsetParent( popper ) ),
			popper: getLayoutRect( popper ),
		};
		state.reset = false;
		state.placement = options.placement;
		state.modifiersData = { flip: { _skip: false } };

		// A modifier sets state.reset to run them all again, as flip does when it picks another placement.
		let index = 0;
		while ( index < MODIFIERS.length ) {
			if ( state.reset ) {
				state.reset = false;
				index = 0;
				continue;
			}
			MODIFIERS[ index ]( state );
			index++;
		}

		options.onUpdate?.( state );
	};

	// Run at most once per tick.
	const update = () => {
		if ( ! pending ) {
			pending = Promise.resolve().then( () => {
				pending = undefined;
				forceUpdate();
				return state;
			} );
		}
		return pending;
	};

	const scrollParents = [ ...listScrollParents( reference ), ...listScrollParents( popper ) ];
	const win = getWindow( popper );
	scrollParents.forEach( scrollParent => scrollParent.addEventListener( 'scroll', update, PASSIVE ) );
	win.addEventListener( 'resize', update, PASSIVE );

	const destroy = () => {
		if ( isDestroyed ) {
			return;
		}

		Object.keys( state.elements ).forEach( name => {
			const element = state.elements[ name ];
			const styles = Object.prototype.hasOwnProperty.call( state.styles, name ) ? state.styles[ name ] : initialStyles[ name ];

			if ( ! isHTMLElement( element ) ) {
				return;
			}

			Object.keys( styles ).forEach( property => {
				element.style[ property ] = '';
			} );
			Object.keys( state.attributes[ name ] || {} ).forEach( attribute => element.removeAttribute( attribute ) );
		} );
		scrollParents.forEach( scrollParent => scrollParent.removeEventListener( 'scroll', update, PASSIVE ) );
		win.removeEventListener( 'resize', update, PASSIVE );
		isDestroyed = true;
	};

	update().then( () => {
		if ( ! isDestroyed ) {
			options.onFirstUpdate?.( state );
		}
	} );

	return { state, update, forceUpdate, destroy };
}

module.exports = {
	createPopper,
};
