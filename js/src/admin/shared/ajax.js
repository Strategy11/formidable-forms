/**
 * Legacy admin-ajax helpers. New code should use frmDom.ajax instead.
 */

/**
 * POST to admin-ajax and pass the response, parsed as JSON when it can be, to a callback.
 *
 * @param {Object|string} data    The request data, as an object or an encoded query string.
 * @param {Function}      success Called with the response when the request succeeds.
 * @return {XMLHttpRequest} The request.
 */
function postAjax( data, success ) {
	let response;

	const xmlHttp = new XMLHttpRequest();
	const params = typeof data === 'string' ? data : Object.keys( data ).map(
		function( k ) {
			return `${ encodeURIComponent( k ) }=${ encodeURIComponent( data[ k ] ) }`;
		}
	).join( '&' );

	xmlHttp.open( 'post', ajaxurl, true );
	xmlHttp.onreadystatechange = function() {
		if ( xmlHttp.readyState > 3 && xmlHttp.status === 200 ) {
			response = xmlHttp.responseText;
			try {
				response = JSON.parse( response );
			} catch ( e ) {
				// The response may not be JSON, so just return it.
			}
			success( response );
		}
	};
	xmlHttp.setRequestHeader( 'X-Requested-With', 'XMLHttpRequest' );
	xmlHttp.setRequestHeader( 'Content-type', 'application/x-www-form-urlencoded' );
	xmlHttp.send( params );
	return xmlHttp;
}

/**
 * Serialize form data with vanilla JS.
 *
 * @param {HTMLElement} form The form element to serialize.
 * @return {Object} The values, keyed by input name. name[key] inputs are nested and repeated names become arrays.
 */
function formToData( form ) {
	let subKey;
	let i;
	const object = {};
	const formData = form.elements;

	for ( i = 0; i < formData.length; i++ ) {
		const input = formData[ i ];
		let key = input.name;
		const { value } = input;
		// eslint-disable-next-line sonarjs/super-linear-regex -- regex kept as-is, not refactored
		const names = key.match( /(.*)\[(.*)\]/ );

		if ( ( input.type === 'radio' || input.type === 'checkbox' ) && ! input.checked ) {
			continue;
		}

		if ( names !== null ) {
			key = names[ 1 ];
			subKey = names[ 2 ];
			if ( ! Reflect.has( object, key ) ) {
				object[ key ] = {};
			}
			object[ key ][ subKey ] = value;
			continue;
		}

		// Reflect.has in favor of: object.hasOwnProperty(key)
		if ( ! Reflect.has( object, key ) ) {
			object[ key ] = value;
			continue;
		}
		if ( ! Array.isArray( object[ key ] ) ) {
			object[ key ] = [ object[ key ] ];
		}
		object[ key ].push( value );
	}

	return object;
}

/**
 * Fade an element out with the frm-fade class, then run a callback.
 *
 * @param {HTMLElement} element The element to fade.
 * @param {Function}    success Called once the fade has finished.
 * @return {void}
 */
function fadeOut( element, success ) {
	element.classList.add( 'frm-fade' );
	setTimeout( success, 1000 );
}

module.exports = {
	fadeOut,
	formToData,
	postAjax,
};
