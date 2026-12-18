/**
 * Keep a dropdown menu or tooltip next to the element that opened it.
 *
 * The popup is fixed to the viewport, so no overflow: hidden or scrolling ancestor can cut it off,
 * and it stays where it is in the markup, so its styles, event handlers and tab order do not change.
 * It follows its trigger when the page or any panel scrolls, and when the window, the popup or the
 * trigger is resized. The first placement that fits in the viewport is used, and the popup then slides
 * along its side to stay on screen without leaving its trigger.
 */

const OPPOSITE = { top: 'bottom', bottom: 'top', left: 'right', right: 'left', start: 'end', end: 'start' };
const CAPTURE = { capture: true, passive: true };
const POPUP_STYLES = [ 'position', 'inset', 'margin', 'boxSizing', 'width', 'transform', 'visibility' ];
const ARROW_STYLES = [ 'position', 'left', 'top', 'transform' ];

const CLIPS = /auto|scroll|hidden|clip/;
const clips = css => CLIPS.test( css.overflowX + css.overflowY );

const clamp = ( value, min, max ) => Math.max( Math.min( value, max ), min );

/**
 * The placements to try when the preferred one does not fit: bottom-start tries bottom-end, then
 * top-start, then top-end. A side without an alignment only tries the opposite side.
 *
 * @param {string} placement
 * @return {string[]} The fallback placements.
 */
function getFallbackPlacements( placement ) {
	const [ side, align ] = placement.split( '-' );
	if ( ! align ) {
		return [ OPPOSITE[ side ] ];
	}
	return [ `${ side }-${ OPPOSITE[ align ] }`, `${ OPPOSITE[ side ] }-${ align }`, `${ OPPOSITE[ side ] }-${ OPPOSITE[ align ] }` ];
}

/**
 * The area the popup can be seen in: the viewport, or less when a transformed ancestor clips it.
 *
 * @param {HTMLElement} popup
 * @param {Object}      origin Where the popup's box starts with no transform. Not 0, 0 when an ancestor places fixed elements.
 * @return {Object} The top, right, bottom and left edges.
 */
function getBounds( popup, origin ) {
	const { clientWidth, clientHeight } = document.documentElement;
	const bounds = { top: 0, right: clientWidth, bottom: clientHeight, left: 0 };
	if ( ! origin.left && ! origin.top ) {
		return bounds;
	}

	// A transformed ancestor places fixed elements from its own box, and clips them unless its overflow is visible.
	for ( let element = popup.parentElement; element && element !== document.body; element = element.parentElement ) {
		const css = getComputedStyle( element );
		if ( 'none' === css.transform && 'none' === css.filter && 'none' === css.perspective && ! /paint|layout|strict|content/.test( css.contain ) && ! /transform|perspective|filter/.test( css.willChange ) ) {
			continue;
		}
		if ( clips( css ) ) {
			const rect = element.getBoundingClientRect();
			bounds.top = Math.max( bounds.top, rect.top + element.clientTop );
			bounds.left = Math.max( bounds.left, rect.left + element.clientLeft );
			bounds.bottom = Math.min( bounds.bottom, rect.top + element.clientTop + element.clientHeight );
			bounds.right = Math.min( bounds.right, rect.left + element.clientLeft + element.clientWidth );
		}
		break;
	}
	return bounds;
}

/**
 * Whether the trigger is out of sight, scrolled out of a panel that clips it or out of the viewport.
 * Its popup is then hidden, so it does not float over the panel's header or the rest of the page.
 *
 * @param {Element} reference
 * @param {DOMRect} rect      The reference's rect.
 * @return {boolean} True when none of it can be seen.
 */
function isReferenceHidden( reference, rect ) {
	const { clientWidth, clientHeight } = document.documentElement;
	if ( rect.bottom <= 0 || rect.top >= clientHeight || rect.right <= 0 || rect.left >= clientWidth ) {
		return true;
	}
	for ( let element = reference.parentElement; element && element !== document.body; element = element.parentElement ) {
		const css = getComputedStyle( element );
		if ( ! clips( css ) ) {
			continue;
		}
		const clip = element.getBoundingClientRect();
		if ( rect.bottom <= clip.top || rect.top >= clip.bottom || rect.right <= clip.left || rect.left >= clip.right ) {
			return true;
		}
		if ( 'fixed' === css.position ) {
			break;
		}
	}
	return false;
}

/**
 * Where the popup goes for a placement, in viewport coordinates.
 *
 * @param {string}  placement A side, top, right, bottom or left, with an optional -start or -end alignment.
 * @param {DOMRect} reference The trigger's rect.
 * @param {Object}  size      The popup's width and height.
 * @param {number}  distance  The gap between the trigger and the popup.
 * @return {Object} The x and y.
 */
function getPosition( placement, reference, size, distance ) {
	const [ side, align ] = placement.split( '-' );
	const isVertical = 'top' === side || 'bottom' === side;
	const main = {
		top: reference.top - size.height - distance,
		bottom: reference.bottom + distance,
		left: reference.left - size.width - distance,
		right: reference.right + distance,
	}[ side ];
	const start = isVertical ? reference.left : reference.top;
	const end = isVertical ? reference.right : reference.bottom;
	const length = isVertical ? size.width : size.height;

	let cross = ( ( start + end ) / 2 ) - ( length / 2 );
	if ( 'start' === align ) {
		cross = start;
	} else if ( 'end' === align ) {
		cross = end - length;
	}
	return isVertical ? { x: cross, y: main } : { x: main, y: cross };
}

/**
 * Pick the first placement that fits, else the first whose side fits once it slides along it, else
 * the one that overflows its side the least.
 *
 * @param {string[]} placements
 * @param {DOMRect}  reference
 * @param {Object}   size
 * @param {Object}   bounds
 * @param {number}   distance
 * @return {Object} The placement, and its x and y.
 */
function choosePlacement( placements, reference, size, bounds, distance ) {
	const candidates = placements.map( placement => {
		const { x, y } = getPosition( placement, reference, size, distance );
		const overflow = {
			top: bounds.top - y,
			right: x + size.width - bounds.right,
			bottom: y + size.height - bounds.bottom,
			left: bounds.left - x,
		};
		return {
			placement,
			x,
			y,
			sideOverflow: Math.max( 0, overflow[ placement.split( '-' )[ 0 ] ] ),
			fits: Object.values( overflow ).every( value => value <= 0 ),
		};
	} );

	return candidates.find( candidate => candidate.fits ) ||
		candidates.find( candidate => ! candidate.sideOverflow ) ||
		candidates.reduce( ( best, candidate ) => candidate.sideOverflow < best.sideOverflow ? candidate : best );
}

/**
 * Position a popup next to a reference element, and keep it there.
 *
 * @param {Element}     reference                    The element that opened the popup.
 * @param {HTMLElement} popup                        The dropdown menu or tooltip.
 * @param {Object}      options
 * @param {string}      options.placement            Top, right, bottom or left, with an optional -start or -end.
 * @param {number}      [options.distance]           The gap between the trigger and the popup, in pixels.
 * @param {string[]}    [options.fallbackPlacements] Placements to try when it does not fit.
 * @param {string}      [options.arrow]              A selector for an arrow inside the popup, pointed at the trigger.
 * @param {Function}    [options.onUpdate]           Called with the placement used, after each update.
 * @return {Object} The instance, with update() and destroy().
 */
function positionPopup( reference, popup, options ) {
	const placements = [ options.placement, ... options.fallbackPlacements || getFallbackPlacements( options.placement ) ];
	const distance = options.distance || 0;
	const arrow = options.arrow ? popup.querySelector( options.arrow ) : null;
	let translate = { x: 0, y: 0 };
	let isFixed = false;
	let isDestroyed = false;
	let isPending = false;

	const forceUpdate = () => {
		if ( isDestroyed || ! popup.isConnected || ! reference.isConnected ) {
			return;
		}

		const { style } = popup;
		if ( ! isFixed ) {
			// Measured where the stylesheet puts it first, so a width in percent of its parent stays the same once fixed.
			style.boxSizing = 'border-box';
			style.width = `${ popup.getBoundingClientRect().width }px`;
			Object.assign( style, { position: 'fixed', inset: '0px auto auto 0px', margin: '0' } );
			isFixed = true;
		}

		const rect = popup.getBoundingClientRect();
		const origin = { left: rect.left - translate.x, top: rect.top - translate.y };
		const referenceRect = reference.getBoundingClientRect();
		style.visibility = isReferenceHidden( reference, referenceRect ) ? 'hidden' : '';
		const bounds = getBounds( popup, origin );
		const { placement, x, y } = choosePlacement( placements, referenceRect, rect, bounds, distance );

		// Slide along the side to stay on screen, but keep the trigger's middle, or the arrow, in reach.
		const isVertical = /^(top|bottom)/.test( placement );
		const axis = isVertical ? 'x' : 'y';
		const length = isVertical ? rect.width : rect.height;
		const referenceStart = isVertical ? referenceRect.left : referenceRect.top;
		const referenceLength = isVertical ? referenceRect.width : referenceRect.height;
		const arrowLength = arrow ? ( isVertical ? arrow.offsetWidth : arrow.offsetHeight ) : 0;
		const tether = Math.min( referenceLength / 2, arrowLength );
		let position = { x, y }[ axis ];
		position = clamp( position, isVertical ? bounds.left : bounds.top, ( isVertical ? bounds.right : bounds.bottom ) - length );
		position = clamp( position, referenceStart + tether - length, referenceStart + referenceLength - tether );

		// Round to the pixels the screen can show, so text stays sharp.
		const dpr = window.devicePixelRatio || 1;
		const round = value => Math.round( value * dpr ) / dpr;
		const target = isVertical ? { x: position, y } : { x, y: position };
		translate = { x: round( target.x - origin.left ), y: round( target.y - origin.top ) };
		style.transform = `translate(${ translate.x }px, ${ translate.y }px)`;

		if ( arrow ) {
			const offset = round( clamp( referenceStart + ( referenceLength / 2 ) - position - ( arrowLength / 2 ), 0, length - arrowLength ) );
			Object.assign( arrow.style, {
				position: 'absolute',
				left: isVertical ? '0' : '',
				top: isVertical ? '' : '0',
				transform: isVertical ? `translate(${ offset }px, 0px)` : `translate(0px, ${ offset }px)`,
			} );
		}

		options.onUpdate?.( placement );
	};

	// At most once per task, however many scroll and resize events come in.
	const update = () => {
		if ( ! isPending ) {
			isPending = true;
			queueMicrotask( () => {
				isPending = false;
				forceUpdate();
			} );
		}
	};

	const observer = window.ResizeObserver ? new ResizeObserver( update ) : null;
	observer?.observe( popup );
	observer?.observe( reference );
	// Scroll events do not bubble, so listening in the capture phase hears every scrolling panel too.
	document.addEventListener( 'scroll', update, CAPTURE );
	window.addEventListener( 'resize', update, CAPTURE );
	update();

	const destroy = () => {
		isDestroyed = true;
		observer?.disconnect();
		document.removeEventListener( 'scroll', update, CAPTURE );
		window.removeEventListener( 'resize', update, CAPTURE );
		POPUP_STYLES.forEach( property => {
			popup.style[ property ] = '';
		} );
		if ( arrow ) {
			ARROW_STYLES.forEach( property => {
				arrow.style[ property ] = '';
			} );
		}
	};

	return { update, destroy };
}

module.exports = {
	positionPopup,
};
