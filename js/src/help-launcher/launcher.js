/**
 * Internal dependencies
 */
import { session, post } from './storage';

/**
 * The prompts that can live in the corner, in the order they get it: the tour first, then an inbox
 * message, then the feedback survey. Only one is open at a time; the others wait behind the Help button.
 */
const PROMPTS = {
	tour: () => document.querySelector( '#frm-welcome-tour .frm-checklist' ),
	promo: () => document.getElementById( 'frm-launcher-promo' ),
	survey: () => document.getElementById( 'frm-plugin-feedback' )
};

const LATER_KEYS = {
	tour: 'frm_launcher_tour_later',
	promo: 'frm_launcher_promo_later',
	survey: 'frm_launcher_survey_later'
};

// Set when "Setup checklist" is picked on a page without it, so it opens on the page it continues on.
const TOUR_OPEN_KEY = 'frm_launcher_tour_open';

const OPEN_CLASS = 'is-launcher-open';

/**
 * Sets up the Help button, its menu and the prompts it hosts.
 *
 * @param {HTMLElement} root     The launcher element.
 * @param {Object}      settings Launcher settings.
 * @param {Object|null} whatsNew The What's new modal, if this release has one.
 * @return {void}
 */
export function initializeLauncher( root, settings, whatsNew ) {
	const button = root.querySelector( '.frm-launcher__button' );
	const badge = root.querySelector( '.frm-launcher__badge' );
	const chip = root.querySelector( '.frm-launcher__chip' );
	const menu = root.querySelector( '.frm-launcher__menu' );
	const panelFor = name => 'menu' === name ? menu : PROMPTS[ name ]?.();

	let open = null;
	// The prompt that was showing when Help opened. Closing Help without picking anything brings it back.
	let returnTo = null;

	/**
	 * Where the tour stands: from the checklist on this page, or from the saved state on other pages.
	 *
	 * @return {Object|null} Progress, or null when there's no tour.
	 */
	const tourProgress = () => {
		const list = PROMPTS.tour();
		if ( ! list ) {
			const saved = settings.tour;
			return saved ? { away: true, text: `${ saved.done }/${ saved.total }`, done: saved.done, total: saved.total } : null;
		}
		if ( list.querySelector( '.frm-checklist__completed' ) ) {
			return { finished: true, text: '' };
		}
		const total = list.querySelectorAll( '.frm-checklist__step' ).length;
		const done = list.querySelectorAll( '.frm-checklist__step--completed' ).length;
		return { text: `${ done }/${ total }`, done, total };
	};

	const whatsNewUnseen = () => !! whatsNew && ! whatsNew.isSeen();

	// Only touch the DOM when something changed, so the page watcher below doesn't wake itself up.
	const setText = ( node, text ) => {
		if ( node.textContent !== text ) {
			node.textContent = text;
		}
	};
	const setHidden = ( node, hidden ) => {
		if ( node && node.hidden !== hidden ) {
			node.hidden = hidden;
		}
	};

	const paint = () => {
		const tour = tourProgress();
		const promo = PROMPTS.promo();
		const survey = PROMPTS.survey();

		setHidden( menu.querySelector( '[data-group="prompts"]' ), ! tour && ! promo && ! survey );
		setHidden( menu.querySelector( '[data-open="tour"]' ), ! tour );
		setHidden( menu.querySelector( '[data-open="promo"]' ), ! promo );
		setHidden( menu.querySelector( '[data-open="survey"]' ), ! survey );
		setText( menu.querySelector( '[data-tour-pill]' ), tour && ! tour.finished ? tour.text : '' );
		setHidden( menu.querySelector( '[data-whats-new-dot]' ), ! whatsNewUnseen() );

		// What's waiting behind the button, only while it's closed: tour progress first, otherwise a dot.
		const tourRunning = !! tour && ! tour.finished;
		const text = ! open && tourRunning ? tour.text : '';
		const dot = ! open && ! tourRunning && ( !! promo || !! survey || whatsNewUnseen() );
		setHidden( badge, ! dot );
		setText( chip, text );
	};

	const show = name => {
		Object.keys( PROMPTS ).concat( 'menu' ).forEach( key => {
			panelFor( key )?.classList.toggle( OPEN_CLASS, key === name );
		} );
		open = name && panelFor( name ) ? name : null;
		root.classList.toggle( 'is-open', !! open );
		// Only the menu turns the button into a close button; with a prompt open, Help stays one click away.
		root.classList.toggle( 'is-menu', 'menu' === open );
		// The tour's pointer belongs to the open checklist: tucked away, it hides too.
		document.body.classList.toggle( 'frm-launcher-tour-away', 'tour' !== open );
		button.setAttribute( 'aria-expanded', String( 'menu' === open ) );
		// The checklist's own collapsed state isn't used any more: the button is the collapse now.
		PROMPTS.tour()?.classList.remove( 'frm-checklist--collapsed' );
		paint();
	};

	// Closing a prompt from its header or the button means "later", not "never".
	const tuckAway = () => {
		if ( LATER_KEYS[ open ] ) {
			session.set( LATER_KEYS[ open ], '1' );
		}
		show( null );
	};

	const closeMenu = () => {
		const back = returnTo;
		returnTo = null;
		show( back );
	};

	const menuItems = () => [ ...menu.querySelectorAll( '[role="menuitem"]' ) ].filter( item => ! item.hidden && ! item.closest( '[hidden]' ) );

	button.addEventListener( 'click', event => {
		if ( 'menu' === open ) {
			closeMenu();
			return;
		}
		returnTo = open;
		show( 'menu' );
		// Keyboard users land in the menu (the menu sits before the button in the page).
		// A mouse click has a detail of 1 or more: focus stays on the button, so no item looks picked before the pointer gets there.
		if ( 0 === event.detail ) {
			menuItems()[ 0 ]?.focus( { preventScroll: true } );
		}
	} );

	// With the menu open from a click, the arrow keys still reach it from the button.
	button.addEventListener( 'keydown', event => {
		if ( 'menu' !== open || ! [ 'ArrowDown', 'ArrowUp' ].includes( event.key ) ) {
			return;
		}
		event.preventDefault();
		const items = menuItems();
		items[ 'ArrowDown' === event.key ? 0 : items.length - 1 ]?.focus( { preventScroll: true } );
	} );

	// One highlight at a time: once the keyboard is in the menu, the pointer moves the focus with it.
	// Only a pointer that really moves: browsers also send a move when the menu opens under a resting pointer,
	// and that shouldn't pull focus off the first item.
	// Two numbers instead of a string: this runs on every pointer move of every admin page, so it allocates nothing.
	let pointerX = -1;
	let pointerY = -1;
	document.addEventListener( 'pointermove', event => {
		const moved = event.clientX !== pointerX || event.clientY !== pointerY;
		pointerX = event.clientX;
		pointerY = event.clientY;
		if ( ! moved || ! menu.contains( event.target ) ) {
			return;
		}
		const item = event.target.closest( '[role="menuitem"]' );
		if ( item && menu.contains( document.activeElement ) && item !== document.activeElement ) {
			item.focus( { preventScroll: true } );
		}
	} );

	menu.addEventListener( 'click', event => {
		const opener = event.target.closest( '[data-open]' );
		if ( opener ) {
			const name = opener.dataset.open;
			// The checklist only lives on the page of its current step: go there and open it.
			if ( 'tour' === name && ! PROMPTS.tour() && settings.tour ) {
				session.set( TOUR_OPEN_KEY, '1' );
				window.location.href = settings.tour.url;
				return;
			}
			returnTo = null;
			session.remove( LATER_KEYS[ name ] );
			show( name );
			return;
		}

		const link = event.target.closest( 'a.frm-launcher__item' );
		if ( ! link ) {
			return;
		}
		// Picked a link: the prompt stays tucked away so it doesn't cover what they opened. It comes back on the next page.
		returnTo = null;
		show( null );
		if ( 'whats-new' === link.dataset.modal && whatsNew ) {
			event.preventDefault();
			whatsNew.open();
		}
	} );

	// The inbox message: its X dismisses it (it stays on the Dashboard), and so does following its link.
	const promo = PROMPTS.promo();
	if ( promo ) {
		promo.addEventListener( 'click', event => {
			if ( ! event.target.closest( '[data-dismiss]' ) ) {
				return;
			}
			post( settings, 'frm_inbox_dismiss', { key: promo.dataset.key } );
			show( null );
			setTimeout( () => {
				promo.remove();
				paint();
			}, 200 );
		} );
	}

	document.addEventListener( 'keydown', event => {
		if ( 'Escape' === event.key && 'menu' === open ) {
			closeMenu();
			button.focus();
		}
	} );

	// Menu keys: arrows and Home/End move between items, Tab leaves the menu back to the button.
	menu.addEventListener( 'keydown', event => {
		const items = menuItems();
		const index = items.indexOf( document.activeElement );
		const moves = {
			ArrowDown: index + 1,
			ArrowUp: index - 1,
			Home: 0,
			End: items.length - 1,
		};
		if ( event.key in moves ) {
			event.preventDefault();
			items[ ( moves[ event.key ] + items.length ) % items.length ]?.focus();
		} else if ( 'Tab' === event.key ) {
			event.preventDefault();
			closeMenu();
			button.focus();
		}
	} );

	document.addEventListener( 'mousedown', event => {
		if ( 'menu' === open && ! root.contains( event.target ) ) {
			closeMenu();
		}
	} );

	// The checklist header used to collapse it in place; now it tucks it into the button.
	document.addEventListener(
		'click',
		event => {
			if ( event.target.closest( '#frm-welcome-tour .frm-checklist__header' ) ) {
				event.stopImmediatePropagation();
				tuckAway();
			}
		},
		true
	);

	whatsNew?.onSeen( paint );

	// First in line wins. The survey also waits while the tour is still running on another page.
	const nextPrompt = () => Object.keys( PROMPTS ).find(
		name => PROMPTS[ name ]() && ! session.get( LATER_KEYS[ name ] ) && ( 'survey' !== name || ! settings.tour )
	) || null;

	// A prompt that finishes (answered, dismissed) removes itself; the corner then follows the queue.
	// Busy pages like the builder change the DOM constantly, so the check runs at most once a frame.
	let frame = 0;
	const sync = () => {
		frame = 0;
		if ( open && 'menu' !== open && ! panelFor( open ) ) {
			show( nextPrompt() );
		} else {
			paint();
		}
	};
	new MutationObserver( records => {
		if ( frame || records.every( record => root.contains( record.target ) ) ) {
			return;
		}
		frame = requestAnimationFrame( sync );
	} ).observe( document.body, { childList: true, subtree: true } );

	// Asked for from the menu on another page: open it here, even if it was put off before.
	// The request is used up either way, so it can't force the checklist open on some later page.
	if ( session.get( TOUR_OPEN_KEY ) ) {
		session.remove( TOUR_OPEN_KEY );
		if ( PROMPTS.tour() ) {
			session.remove( LATER_KEYS.tour );
		}
	}

	// One prompt per page.
	show( nextPrompt() );
}
