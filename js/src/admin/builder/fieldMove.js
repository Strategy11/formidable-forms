const { describeFieldName } = require( '../formOutline' );

/**
 * Move fields and rows without dragging them.
 *
 * Dragging is out of reach for screen reader and keyboard users, so every field gets three
 * other ways to move: Move up and Move down in its More Options menu, and a Move dialog that
 * opens from the move icon (or Move To… in the menu). The dialog picks a field to move next
 * to from a native select, so a long form takes a few keystrokes rather than one per field.
 * Every move is checked against the same rules as a drop, and the result is announced.
 *
 * @since x.x
 *
 * @param {Object}   shared                The shared builder dependencies.
 * @param {Function} shared.getFieldsInRow Get the fields in a row.
 * @param {Object}   builder               The builder modules and state.
 * @return {Object} The move handlers.
 */
module.exports = function createFieldMove( { getFieldsInRow }, builder ) {
	const { __, _n, sprintf } = wp.i18n;
	const { div, tag } = frmDom;

	const MODAL_ID = 'frm-move-field-modal';
	const FIELD_SELECTOR = 'li.form-field[data-fid]:not(.edit_field_type_end_divider)';
	const POSITION_ABOVE = 'above';
	const POSITION_BELOW = 'below';
	const POSITION_BEFORE = 'before';
	const POSITION_AFTER = 'after';
	// Let the focus move be spoken before the result of the move.
	const ANNOUNCE_DELAY = 150;

	const typeNames = new Map();

	let statusRegion = null;

	function getFieldsList() {
		return document.getElementById( 'frm-show-fields' );
	}

	function getAllFields() {
		return Array.from( getFieldsList().querySelectorAll( FIELD_SELECTOR ) );
	}

	function getFieldLabel( field ) {
		return describeFieldName( field ).label;
	}

	function getTypeName( field ) {
		const type = field.dataset.type || field.dataset.ftype || '';
		if ( ! typeNames.has( type ) ) {
			const button = document.querySelector( `#frm-insert-fields .frm_t${ type } span` );
			typeNames.set( type, button ? button.textContent.trim() : type );
		}
		return typeNames.get( type );
	}

	/**
	 * The row (li.frm_field_box) that holds a field.
	 *
	 * @param {HTMLElement} field The field's list item.
	 * @return {HTMLElement} The row.
	 */
	function getRow( field ) {
		return field.parentElement.closest( 'li.frm_field_box' );
	}

	function getRowFields( row ) {
		return getFieldsInRow( jQuery( row.firstElementChild ) ).get();
	}

	function isPageBreak( field ) {
		return 'break' === ( field.dataset.type || field.dataset.ftype );
	}

	function getSectionName( field ) {
		const section = field.parentElement.closest( 'li.edit_field_type_divider' );
		return section ? getFieldLabel( section ) : '';
	}

	/**
	 * Say where a field is, in words: its number, page, section, row and the field before it.
	 *
	 * @param {HTMLElement} field The field's list item.
	 * @return {string} The description.
	 */
	function describePosition( field ) {
		const fields = getAllFields();
		const index = fields.indexOf( field );
		const pageCount = fields.filter( isPageBreak ).length + 1;
		const parts = [
			/* translators: %1$d: Field number, %2$d: Number of fields. */
			sprintf( __( 'field %1$d of %2$d', 'formidable' ), index + 1, fields.length ),
		];

		if ( pageCount > 1 ) {
			const page = fields.slice( 0, index ).filter( isPageBreak ).length + 1;
			/* translators: %1$d: Page number, %2$d: Number of pages. */
			parts.push( sprintf( __( 'page %1$d of %2$d', 'formidable' ), page, pageCount ) );
		}

		const sectionName = getSectionName( field );
		if ( sectionName ) {
			/* translators: %s: Section name. */
			parts.push( sprintf( __( 'in section %s', 'formidable' ), quote( sectionName ) ) );
		}

		const rowFields = getRowFields( getRow( field ) );
		if ( rowFields.length > 1 ) {
			parts.push(
				sprintf(
					/* translators: %1$d: Column number, %2$d: Number of fields in the row. */
					__( 'column %1$d of %2$d in its row', 'formidable' ),
					rowFields.indexOf( field ) + 1,
					rowFields.length
				)
			);
		}

		if ( index > 0 ) {
			/* translators: %s: Name of the field before this one. */
			parts.push( sprintf( __( 'after %s', 'formidable' ), quote( getFieldLabel( fields[ index - 1 ] ) ) ) );
		} else {
			parts.push( __( 'at the top of the form', 'formidable' ) );
		}

		return parts.join( ', ' );
	}

	function quote( text ) {
		/* translators: %s: A field name, put in quotes. */
		return sprintf( __( '"%s"', 'formidable' ), text );
	}

	/**
	 * Say something to screen readers through a polite live region.
	 *
	 * @param {string} message The message.
	 * @return {void}
	 */
	function announce( message ) {
		if ( ! statusRegion ) {
			statusRegion = div( { id: 'frm-move-field-status', className: 'screen-reader-text' } );
			statusRegion.setAttribute( 'role', 'status' );
			statusRegion.setAttribute( 'aria-live', 'polite' );
			document.body.append( statusRegion );
		}

		statusRegion.textContent = '';
		setTimeout( () => {
			statusRegion.textContent = message;
		}, ANNOUNCE_DELAY );
	}

	/**
	 * Work out where a placeholder goes for a move, and whether the builder allows it there.
	 *
	 * @param {HTMLElement} moving   The field or row being moved.
	 * @param {HTMLElement} target   The field to move next to.
	 * @param {string}      position Above, below, before or after.
	 * @return {Object|false} The list, and the element to insert before, or false when not allowed.
	 */
	function getDestination( moving, target, position ) {
		if ( target === moving || moving.contains( target ) ) {
			return false;
		}

		const targetRow = getRow( target );
		let list;
		let before;

		if ( POSITION_ABOVE === position || POSITION_BELOW === position ) {
			list = targetRow.parentElement;
			before = POSITION_ABOVE === position ? targetRow : targetRow.nextElementSibling;
		} else {
			if ( moving.classList.contains( 'frm_field_box' ) && ! moving.classList.contains( 'form-field' ) ) {
				// A whole row cannot go inside another row.
				return false;
			}
			list = target.parentElement;
			before = POSITION_BEFORE === position ? target : target.nextElementSibling;
		}

		if ( before === moving ) {
			before = moving.nextElementSibling;
		}

		const listIndex = before ? Array.prototype.indexOf.call( list.children, before ) : list.children.length;
		if ( ! builder.dragDrop.allowDrop( moving, list, null, listIndex ) ) {
			return false;
		}

		return { list, before };
	}

	/**
	 * Move a field or a row and say where it ended up.
	 *
	 * @param {HTMLElement} moving      The field or row being moved.
	 * @param {Object}      destination From getDestination().
	 * @param {HTMLElement} focusField  The field to focus and describe after the move.
	 * @return {void}
	 */
	function moveTo( moving, destination, focusField ) {
		const placeholder = tag( 'li', { className: 'frm-move-field-placeholder' } );
		destination.list.insertBefore( placeholder, destination.before );
		builder.dragDrop.moveFieldWithoutDragging( moving, placeholder );

		if ( moving === focusField && moving.parentElement.matches( '#frm-show-fields, ul.start_divider' ) ) {
			// Give a field that left its row a row of its own now, rather than after the debounced clean up.
			builder.fieldActions.wrapFieldLiInPlace( moving );
		}

		// Wait for the drop clean up to wrap the field in a row before describing where it is.
		setTimeout( () => {
			focusMoveControl( focusField );
			if ( moving === focusField ) {
				/* translators: %1$s: Field name, %2$s: Where the field is now. */
				announce( sprintf( __( '%1$s moved. It is now %2$s.', 'formidable' ), quote( getFieldLabel( focusField ) ), describePosition( focusField ) ) );
				return;
			}
			/* translators: %1$s: Field name, %2$s: Where the field is now. */
			announce( sprintf( __( 'Row moved. %1$s is now %2$s.', 'formidable' ), quote( getFieldLabel( focusField ) ), describePosition( focusField ) ) );
		}, 0 );
	}

	function focusMoveControl( field ) {
		field.scrollIntoView( { block: 'center' } );
		const control = field.querySelector( ':scope > .frm-field-action-icons .frm-move, .frm-field-action-icons .frm-move' );
		( control || field ).focus();
	}

	/**
	 * Move a field, or its whole row, one step up or down in its list.
	 *
	 * A field that shares a row first steps out into a row of its own.
	 *
	 * @param {HTMLElement} field     The field the menu belongs to.
	 * @param {boolean}     moveRow   Whether to move the field's whole row.
	 * @param {number}      direction -1 for up, 1 for down.
	 * @return {void}
	 */
	function moveStep( field, moveRow, direction ) {
		const row = getRow( field );
		const sharesRow = getRowFields( row ).length > 1;
		const moving = moveRow ? row : field;

		let before;
		if ( ! moveRow && sharesRow ) {
			before = direction < 0 ? row : row.nextElementSibling;
		} else {
			const sibling = getSiblingRow( row, direction );
			if ( ! sibling ) {
				announce( direction < 0 ? __( 'Already at the top. Use Move To… to move it out of this section or page.', 'formidable' ) : __( 'Already at the bottom. Use Move To… to move it out of this section or page.', 'formidable' ) );
				return;
			}
			before = direction < 0 ? sibling : sibling.nextElementSibling;
		}

		const list = row.parentElement;
		const listIndex = before ? Array.prototype.indexOf.call( list.children, before ) : list.children.length;
		if ( ! builder.dragDrop.allowDrop( moving, list, null, listIndex ) ) {
			announce( direction < 0 ? __( 'This cannot move up.', 'formidable' ) : __( 'This cannot move down.', 'formidable' ) );
			return;
		}

		moveTo( moving, { list, before }, field );
	}

	function getSiblingRow( row, direction ) {
		let sibling = direction < 0 ? row.previousElementSibling : row.nextElementSibling;
		while ( sibling && ( ! sibling.matches( 'li.frm_field_box' ) || sibling.classList.contains( 'edit_field_type_end_divider' ) || ! sibling.querySelector( FIELD_SELECTOR ) ) ) {
			sibling = direction < 0 ? sibling.previousElementSibling : sibling.nextElementSibling;
		}
		return sibling;
	}

	/**
	 * Build the select that lists every field to move next to, grouped by page.
	 *
	 * @param {HTMLElement} field The field being moved.
	 * @return {HTMLSelectElement} The select.
	 */
	function getTargetSelect( field ) {
		const select = tag( 'select', { id: 'frm-move-field-target' } );
		const fragment = document.createDocumentFragment();
		const fields = getAllFields();
		const hasPages = fields.some( isPageBreak );
		let group = fragment;
		let page = 1;

		if ( hasPages ) {
			group = getPageGroup( page );
			fragment.append( group );
		}

		fields.forEach( ( target, index ) => {
			if ( hasPages && isPageBreak( target ) ) {
				++page;
				group = getPageGroup( page );
				fragment.append( group );
			}

			const option = tag( 'option', {
				/* translators: %1$d: Field number, %2$s: Field name, %3$s: Field type. */
				text: sprintf( __( '%1$d. %2$s (%3$s)', 'formidable' ), index + 1, getFieldLabel( target ), getTypeName( target ) ),
			} );
			option.value = target.dataset.fid;
			if ( target === field ) {
				/* translators: %s: The option text. */
				option.textContent = sprintf( __( '%s, the field being moved', 'formidable' ), option.textContent );
			}
			group.insertBefore( option, null );
		} );

		select.append( fragment );
		return select;
	}

	function getPageGroup( page ) {
		const group = tag( 'optgroup' );
		/* translators: %d: Page number. */
		group.label = sprintf( __( 'Page %d', 'formidable' ), page );
		return group;
	}

	function getLabeledControl( labelText, control ) {
		const label = tag( 'label', { text: labelText } );
		label.setAttribute( 'for', control.id );
		return tag( 'p', {
			className: 'frm_form_field frm-mb-sm',
			children: [ label, control ],
		} );
	}

	function getPositionSelect() {
		const select = tag( 'select', { id: 'frm-move-field-position' } );
		[
			[ POSITION_ABOVE, __( 'Above, in a new row', 'formidable' ) ],
			[ POSITION_BELOW, __( 'Below, in a new row', 'formidable' ) ],
			[ POSITION_BEFORE, __( 'In the same row, before', 'formidable' ) ],
			[ POSITION_AFTER, __( 'In the same row, after', 'formidable' ) ],
		].forEach( ( [ value, text ] ) => {
			const option = tag( 'option', { text } );
			option.value = value;
			select.add( option );
		} );
		return select;
	}

	function getScopeFieldset( rowSize ) {
		const legend = tag( 'legend', { className: 'frm-mb-xs', text: __( 'What to move', 'formidable' ) } );
		const fieldset = tag( 'fieldset', {
			className: 'frm-mb-sm',
			children: [
				legend,
				getScopeRadio( 'field', __( 'Only this field', 'formidable' ), true ),
				/* translators: %d: Number of fields in the row. */
				getScopeRadio( 'row', sprintf( _n( 'The whole row (%d field)', 'The whole row (%d fields)', rowSize, 'formidable' ), rowSize ), false ),
			],
		} );
		return fieldset;
	}

	function getScopeRadio( value, text, checked ) {
		const input = tag( 'input' );
		input.type = 'radio';
		input.name = 'frm-move-field-scope';
		input.value = value;
		input.checked = checked;
		return tag( 'label', {
			className: 'frm-flex frm-items-center frm-gap-xs frm-mb-2xs',
			children: [ input, document.createTextNode( text ) ],
		} );
	}

	/**
	 * Open the Move dialog for a field, or for a whole row.
	 *
	 * @param {HTMLElement} field   The field to move.
	 * @param {boolean}     moveRow Whether to start with the whole row selected.
	 * @return {void}
	 */
	function openMoveDialog( field, moveRow ) {
		const row = getRow( field );
		const rowSize = getRowFields( row ).length;
		const fieldName = getFieldLabel( field );

		const current = tag( 'p', {
			id: `${ MODAL_ID }-current`,
			className: 'frm-mb-sm',
			/* translators: %s: Where the field is now. */
			text: sprintf( __( 'Currently %s.', 'formidable' ), describePosition( field ) ),
		} );

		const positionSelect = getPositionSelect();
		const targetSelect = getTargetSelect( field );
		const error = tag( 'p', { id: `${ MODAL_ID }-error`, className: 'frm_error_style frm_hidden' } );
		error.setAttribute( 'role', 'alert' );

		const children = [ current ];
		if ( rowSize > 1 ) {
			children.push( getScopeFieldset( rowSize ) );
		}
		children.push(
			getLabeledControl( __( 'Place it', 'formidable' ), positionSelect ),
			getLabeledControl( __( 'Next to this field', 'formidable' ), targetSelect ),
			error
		);

		const content = div( {
			className: 'frm_wrap frm-fields frm-p-md',
			children,
		} );

		selectCurrentPlace( field, row, positionSelect, targetSelect );

		const getMoving = () => {
			const scope = content.querySelector( 'input[name="frm-move-field-scope"]:checked' );
			return ( moveRow || scope?.value === 'row' ) && rowSize > 1 ? row : field;
		};

		if ( moveRow && rowSize > 1 ) {
			content.querySelector( 'input[value="row"]' ).checked = true;
		}

		const syncAvailability = () => {
			const moving = getMoving();
			const position = positionSelect.value;
			Array.from( targetSelect.options ).forEach( option => {
				const target = document.getElementById( `frm_field_id_${ option.value }` );
				option.disabled = ! target || ! getDestination( moving, target, position );
			} );
			hideError();
		};

		const hideError = () => {
			error.classList.add( 'frm_hidden' );
			error.textContent = '';
			targetSelect.removeAttribute( 'aria-invalid' );
			targetSelect.removeAttribute( 'aria-describedby' );
		};

		const showError = message => {
			error.textContent = message;
			error.classList.remove( 'frm_hidden' );
			targetSelect.setAttribute( 'aria-invalid', 'true' );
			targetSelect.setAttribute( 'aria-describedby', error.id );
		};

		positionSelect.addEventListener( 'change', syncAvailability );
		content.addEventListener( 'change', event => {
			if ( 'frm-move-field-scope' === event.target.name ) {
				syncAvailability();
			}
		} );
		targetSelect.addEventListener( 'change', hideError );

		const cancelButton = tag( 'button', {
			className: 'button button-secondary frm-button-secondary frm-modal-cancel dismiss',
			text: __( 'Cancel', 'formidable' ),
		} );
		cancelButton.type = 'button';

		const moveButton = tag( 'button', {
			className: 'button button-primary frm-button-primary',
			text: __( 'Move', 'formidable' ),
		} );
		moveButton.type = 'button';

		const submit = event => {
			event.preventDefault();
			const target = document.getElementById( `frm_field_id_${ targetSelect.value }` );
			const moving = getMoving();
			const destination = target && getDestination( moving, target, positionSelect.value );
			if ( ! destination ) {
				showError( __( 'The field cannot go there. Choose another field or position.', 'formidable' ) );
				targetSelect.focus();
				return;
			}

			moved = true;
			jQuery( `#${ MODAL_ID }` ).dialog( 'close' );
			moveTo( moving, destination, field );
		};

		let moved = false;
		moveButton.addEventListener( 'click', submit );

		const title = moveRow && rowSize > 1
			? __( 'Move row', 'formidable' )
			/* translators: %s: Field name. */
			: sprintf( __( 'Move %s', 'formidable' ), quote( fieldName ) );

		// The dialog is rebuilt on each open, since the fields and the row it was opened for change.
		removeMoveDialog();
		const modal = frmDom.modal.maybeCreateModal( MODAL_ID, {
			title,
			content,
			footer: div( { children: [ cancelButton, moveButton ] } ),
			descriptionId: current.id,
		} );
		labelCloseIcon( modal );

		jQuery( modal ).one( 'dialogclose', () => {
			if ( ! moved ) {
				// The menu item that opened the dialog is gone, so return to the field.
				setTimeout( () => focusMoveControl( field ), 0 );
			}
		} );

		syncAvailability();
		positionSelect.focus();
	}

	/**
	 * Start the dialog on where the field is now, such as "in the same row, after <the field beside it>".
	 *
	 * @param {HTMLElement}       field          The field being moved.
	 * @param {HTMLElement}       row            The field's row.
	 * @param {HTMLSelectElement} positionSelect The position select.
	 * @param {HTMLSelectElement} targetSelect   The field select.
	 * @return {void}
	 */
	function selectCurrentPlace( field, row, positionSelect, targetSelect ) {
		const rowFields = getRowFields( row );
		const column = rowFields.indexOf( field );
		let neighbour;
		let position;

		if ( rowFields.length > 1 ) {
			neighbour = rowFields[ column - 1 ] || rowFields[ column + 1 ];
			position = column > 0 ? POSITION_AFTER : POSITION_BEFORE;
		} else {
			const fields = getAllFields();
			const index = fields.indexOf( field );
			neighbour = fields[ index - 1 ] || fields[ index + 1 ];
			position = index > 0 ? POSITION_BELOW : POSITION_ABOVE;
		}

		if ( neighbour ) {
			targetSelect.value = neighbour.dataset.fid;
			positionSelect.value = position;
		}
	}

	/**
	 * Keep the close icon that every other modal shows, and give it a name and keyboard access.
	 *
	 * @param {HTMLElement} modal The dialog.
	 * @return {void}
	 */
	function labelCloseIcon( modal ) {
		const closeIcon = modal.querySelector( '.frm_modal_top a.dismiss' );
		if ( ! closeIcon ) {
			return;
		}
		closeIcon.href = '#';
		closeIcon.setAttribute( 'role', 'button' );
		closeIcon.setAttribute( 'aria-label', __( 'Close', 'formidable' ) );
		closeIcon.querySelector( 'svg' )?.setAttribute( 'aria-hidden', 'true' );
		closeIcon.addEventListener( 'keydown', event => {
			if ( ' ' === event.key ) {
				event.preventDefault();
				closeIcon.click();
			}
		} );
	}

	function removeMoveDialog() {
		const modal = document.getElementById( MODAL_ID );
		if ( ! modal ) {
			return;
		}
		const $modal = jQuery( modal );
		if ( $modal.dialog( 'instance' ) ) {
			$modal.dialog( 'destroy' );
		}
		modal.remove();
	}

	function getFieldFromEvent( event ) {
		return event.target.closest( 'li.form-field' );
	}

	/**
	 * A press on a move icon that didn't turn into a drag opens the Move dialog.
	 *
	 * @param {Event} event The click event.
	 * @return {void}
	 */
	function clickMoveIcon( event ) {
		event.preventDefault();
		event.stopPropagation();

		const groupControls = event.target.closest( '#frm_field_group_controls' );
		if ( groupControls ) {
			const [ firstField ] = getRowFields( groupControls.closest( 'li.frm_field_box' ) );
			if ( firstField ) {
				openMoveDialog( firstField, true );
			}
			return;
		}

		const field = getFieldFromEvent( event );
		if ( field ) {
			openMoveDialog( field, false );
		}
	}

	function getGroupMenuField() {
		const row = builder.fieldActions.getActiveHoverRow();
		return row ? getRowFields( row.closest( 'li.frm_field_box' ) )[ 0 ] : null;
	}

	/**
	 * Handle Move Up, Move Down and Move To… in a field's or row's More Options menu.
	 *
	 * @param {Event} event The click event.
	 * @return {void}
	 */
	function clickMenuItem( event ) {
		const item = event.target.closest( 'a' );
		const isGroup = item.className.endsWith( '_field_group' );
		const field = isGroup ? getGroupMenuField() : getFieldFromEvent( event );
		event.preventDefault();
		if ( ! field ) {
			return;
		}

		builder.fieldActions.closeOpenFieldDropdowns();

		if ( item.classList.contains( `frm_move_to${ isGroup ? '_field_group' : '_field' }` ) ) {
			openMoveDialog( field, isGroup );
			return;
		}

		const direction = item.classList.contains( `frm_move_up${ isGroup ? '_field_group' : '_field' }` ) ? -1 : 1;
		moveStep( field, isGroup, direction );
	}

	return {
		clickMenuItem,
		clickMoveIcon,
		getDestination,
		moveStep,
		openMoveDialog,
	};
};
