/**
 * Internal dependencies
 */
import { post } from './storage';

/**
 * Sets up the What's new modal, if this release has one.
 *
 * @param {Object} settings Launcher settings.
 * @return {Object|null} open() and an onSeen( callback ) hook, or null without a modal.
 */
export function initializeWhatsNew( settings ) {
	const modal = document.getElementById( 'frm-whats-new' );
	if ( ! modal ) {
		return null;
	}

	document.body.append( modal );
	const dialog = modal.querySelector( '.frm-whats-new__dialog' );
	const listeners = [];
	let seen = ! settings.whatsNewDot;
	let lastFocus = null;
	let hideTimer = 0;

	const markSeen = () => {
		if ( seen ) {
			return;
		}
		seen = true;
		post( settings, 'frm_whats_new_seen' );
		listeners.forEach( callback => callback() );
	};

	const open = () => {
		// Reopened while closing: keep it from being hidden by the close that's still finishing.
		clearTimeout( hideTimer );
		lastFocus = document.activeElement;
		modal.hidden = false;
		document.documentElement.classList.add( 'frm-whats-new-open' );
		// Two frames, so the closed state paints before the open transition starts.
		requestAnimationFrame( () => requestAnimationFrame( () => modal.classList.add( 'is-open' ) ) );
		dialog.focus( { preventScroll: true } );
		markSeen();
	};

	const close = () => {
		modal.classList.remove( 'is-open' );
		document.documentElement.classList.remove( 'frm-whats-new-open' );
		hideTimer = setTimeout( () => {
			modal.hidden = true;
		}, 220 );
		// Opened from the Help menu, which has closed since: focus goes back to the Help button instead.
		const button = document.querySelector( '.frm-launcher__button' );
		const target = lastFocus && document.contains( lastFocus ) && ! lastFocus.closest( '.frm-launcher__menu' ) ? lastFocus : button;
		target?.focus( { preventScroll: true } );
		if ( target !== document.activeElement ) {
			button?.focus( { preventScroll: true } );
		}
	};

	modal.addEventListener( 'click', event => {
		if ( event.target.closest( '[data-close]' ) ) {
			close();
		}
	} );

	modal.addEventListener( 'keydown', event => {
		if ( 'Escape' === event.key ) {
			close();
			return;
		}
		if ( 'Tab' !== event.key ) {
			return;
		}
		// Keep focus inside the dialog.
		const focusable = [ ...modal.querySelectorAll( 'a[href], button' ) ];
		const [ first ] = focusable;
		const last = focusable[ focusable.length - 1 ];
		if ( event.shiftKey && ( document.activeElement === first || document.activeElement === dialog ) ) {
			event.preventDefault();
			last.focus();
		} else if ( ! event.shiftKey && document.activeElement === last ) {
			event.preventDefault();
			first.focus();
		}
	} );

	return {
		open,
		isSeen: () => seen,
		onSeen: callback => listeners.push( callback )
	};
}
