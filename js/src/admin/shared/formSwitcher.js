/**
 * The form switcher dropdown in the top bar.
 */

const INITIAL_FORM_COUNT = 20;
const FORM_BATCH_SIZE = 200;

/**
 * Add switcher links after the menu is opened, yielding between batches.
 *
 * @since 7.0
 *
 * @return {void}
 */
function populateFormSwitcher() {
	const menu = document.querySelector( '#frm_bs_dropdown .frm-dropdown-menu' );
	const dataElement = document.getElementById( 'frm-form-switcher-data' );
	if ( ! menu || ! dataElement ) {
		return;
	}

	const forms = JSON.parse( dataElement.textContent );
	dataElement.remove();

	const searchBox = document.getElementById( 'dropform-search-input' );
	let index = 0;

	function addBatch( batchSize ) {
		const fragment = document.createDocumentFragment();
		const end = Math.min( index + batchSize, forms.length );
		const searchText = searchBox ? searchBox.value.toLowerCase() : '';

		for ( ; index < end; index++ ) {
			const form = forms[ index ];
			const link = frmDom.a( {
				className: 'frm-justify-between',
				children: [
					form.name,
					frmDom.span( { text: menu.dataset.idLabel.replace( '%d', form.id ) } ),
					frmDom.span( { className: 'frm_hidden', text: form.key } )
				]
			} );
			link.href = form.url;
			link.tabIndex = -1;
			const item = frmDom.tag( 'li', { className: 'frm-dropdown-form', child: link } );
			if ( searchText && ! item.textContent.toLowerCase().includes( searchText ) ) {
				item.classList.add( 'frm_hidden' );
			}
			fragment.append( item );
		}

		menu.append( fragment );
		if ( index < forms.length ) {
			setTimeout( () => addBatch( FORM_BATCH_SIZE ), 0 );
		}
	}

	addBatch( INITIAL_FORM_COUNT );
}

/**
 * Allow typing on form switcher click without an extra click to search.
 */
function focusSearchBox() {
	populateFormSwitcher();

	const searchBox = document.getElementById( 'dropform-search-input' );
	if ( searchBox ) {
		setTimeout( function() {
			searchBox.focus();
		}, 100 );
	}
}

module.exports = {
	focusSearchBox,
	populateFormSwitcher,
};
