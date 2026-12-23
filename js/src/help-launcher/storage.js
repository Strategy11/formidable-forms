/**
 * Session storage that never throws (private windows, storage turned off).
 * "Later" choices live here: they last for the browser tab, then the prompt comes back.
 */
export const session = {
	get: key => {
		try {
			return window.sessionStorage.getItem( key );
		} catch ( error ) {
			return null;
		}
	},
	set: ( key, value ) => {
		try {
			window.sessionStorage.setItem( key, value );
		} catch ( error ) {
			// Nothing to do, the prompt just comes back on the next page.
		}
	},
	remove: key => {
		try {
			window.sessionStorage.removeItem( key );
		} catch ( error ) {
			// Nothing to do.
		}
	}
};

/**
 * Posts an admin AJAX action.
 *
 * @param {Object} settings Launcher settings with ajaxUrl and nonce.
 * @param {string} action   The AJAX action.
 * @param {Object} data     Extra fields.
 * @return {Promise<Response>} The request.
 */
export function post( settings, action, data = {} ) {
	return fetch( settings.ajaxUrl, {
		method: 'POST',
		credentials: 'same-origin',
		// Keep the request alive when the click also leaves the page.
		keepalive: true,
		body: new URLSearchParams( { action, nonce: settings.nonce, ...data } )
	} );
}
