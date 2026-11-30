module.exports = function createCalculationFields() {

	function getFieldList( fieldType ) {
		let i;
		const fields = [];
		const allFields = document.querySelectorAll( 'li.frm_field_box' );
		const checkType = fieldType !== undefined;

		for ( i = 0; i < allFields.length; i++ ) {
			// data-ftype is better (than data-type) because of fields loaded by AJAX - which might not be ready yet
			if ( checkType && allFields[ i ].getAttribute( 'data-ftype' ) !== fieldType ) {
				continue;
			}

			const fieldId = allFields[ i ].getAttribute( 'data-fid' );
			if ( fieldId ) {
				fields.push( {
					fieldId,
					fieldName: getPossibleValue( `frm_name_${ fieldId }` ),
					fieldType: getPossibleValue( `field_options_type_${ fieldId }` ),
					fieldKey: getPossibleValue( `field_options_field_key_${ fieldId }` )
				} );
			}
		}

		return wp.hooks.applyFilters( 'frm_admin_get_field_list', fields, fieldType, allFields );
	}

	function popProductFields( field ) {
		let i;
		let checked;
		let id;
		const options = [];
		let current = getCurrentProductFields( field );
		const fName = field.getAttribute( 'data-frmfname' );
		const products = getFieldList( 'product' );
		const quantities = getFieldList( 'quantity' );
		const isSelect = field.tagName === 'SELECT'; // for reverse compatibility.
		// whether we have just 1 product and 1 quantity field & should therefore attach the latter to the former
		const auto = 1 === quantities.length && 1 === products.length;

		if ( isSelect ) {
			// This fallback can be removed after 4.05.
			current = field.getAttribute( 'data-frmcurrent' );
		}

		for ( i = 0; i < products.length; i++ ) {
			// let's be double sure it's string, else indexOf will fail
			id = products[ i ].fieldId.toString();
			checked = auto || current.includes( id );
			if ( isSelect ) {
				// This fallback can be removed after 4.05.
				checked = checked ? ' selected' : '';
				options.push( `<option value="${ id }"${ checked }>${ products[ i ].fieldName }</option>` );
			} else {
				checked = checked ? ' checked' : '';
				options.push( '<label class="frm6">' );
				options.push( `<input type="checkbox" name="${ fName }" value="${ id }"${ checked }> ${ products[ i ].fieldName }` );
				options.push( '</label>' );
			}
		}

		field.innerHTML = options.join( '' );
	}

	function getCurrentProductFields( prodFieldOpt ) {
		const products = prodFieldOpt.querySelectorAll( '[type="checkbox"]:checked' );
		const idsArray = [];

		for ( let i = 0; i < products.length; i++ ) {
			idsArray.push( products[ i ].value );
		}

		return idsArray;
	}

	function popAllProductFields() {
		const opts = document.querySelectorAll( '.frmjs_prod_field_opt' );
		for ( let i = 0; i < opts.length; i++ ) {
			popProductFields( opts[ i ] );
		}
	}

	/**
	 * If the element doesn't exist, use a blank value.
	 * @param {string} id The element ID to look up.
	 */
	function getPossibleValue( id ) {
		const field = document.getElementById( id );
		if ( field ) {
			return field.value;
		}
		return '';
	}

	return {
		getFieldList,
		popAllProductFields,
		popProductFields,
	};
};
