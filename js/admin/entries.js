/**
 * Entries Page Script.
 *
 * Handles UI interactions on the Entries admin page.
 */

wp.domReady( () => {
	/**
	 * Internal dependencies
	 */
	const { applyZebraStriping, initModal } = window.frmAdminBuild;
	const { onClickPreventDefault } = frmDom.util;

	/**
	 * Applies zebra striping to the entry view page table.
	 */
	applyZebraStriping( '.frm-alt-table', 'frm-empty-row' );

	/**
	 * Manages the behavior of the 'Show Empty Fields' button.
	 *
	 * Handles the initialization and event binding for the button. It toggles
	 * the button's state between showing and hiding empty fields in the table and adjusts
	 * the zebra striping accordingly.
	 */
	manageShowEmptyFieldsButton();
	maybeInitEntriesListPage();
	maybeInitBulkDelete();

	/**
	 * Opens the "Not spam" modal on a spam entry.
	 */
	manageNotSpamModal();

	/**
	 * Enforce the maximum number of entries list columns dynamically.
	 *
	 * @since 6.24
	 *
	 * @return {void}
	 */
	function maybeInitEntriesListPage() {
		if ( ! document.body.classList.contains( 'frm-admin-page-entries' ) ) {
			return;
		}

		const screenOptionsWrapper = document.getElementById( 'screen-options-wrap' );
		if ( ! screenOptionsWrapper ) {
			return;
		}

		const maxSelectionsNote = frmDom.div( {
			className: 'frm_warning_style',
			text: wp.i18n.__( 'Only 10 columns can be selected at a time.', 'formidable' ),
		} );
		maxSelectionsNote.style.margin = 0;

		const legend = screenOptionsWrapper.querySelector( 'legend' );
		legend.parentNode.insertBefore( maxSelectionsNote, legend.nextElementSibling );

		const checkboxes = Array.from( screenOptionsWrapper.querySelectorAll( 'input[type="checkbox"]' ) );
		const maximumColumns = 10;
		const getSelectedCount = () => {
			return checkboxes.reduce( ( count, checkbox ) => {
				return checkbox.checked ? count + 1 : count;
			}, 0 );
		};
		const disableCheckboxesIfAtMax = () => {
			if ( getSelectedCount() >= maximumColumns ) {
				maxSelectionsNote.classList.remove( 'frm_hidden' );
				checkboxes.forEach( checkbox => {
					if ( ! checkbox.checked ) {
						checkbox.parentNode.classList.add( 'frm_noallow' );
						checkbox.disabled = true;
					}
				} );
			} else {
				maxSelectionsNote.classList.add( 'frm_hidden' );
			}
		};
		const addCheckboxListeners = () => {
			checkboxes.forEach(
				checkbox => {
					checkbox.addEventListener(
						'change',
						event => {
							if ( event.target.checked ) {
								disableCheckboxesIfAtMax();
							} else {
								maxSelectionsNote.classList.add( 'frm_hidden' );

								// Enable all checkboxes when a checkbox is unchecked.
								checkboxes.forEach(
									checkbox => {
										checkbox.parentNode.classList.remove( 'frm_noallow' );
										checkbox.disabled = false;
									}
								);
							}
						}
					);
				}
			);
		};

		disableCheckboxesIfAtMax();
		addCheckboxListeners();
	}

	/**
	 * Confirms bulk deletes, and offers to select every entry the list matches, not only the
	 * rows on this page.
	 *
	 * The server only sends frmBulkDeleteEntries when Lite handles bulk delete. With an older
	 * Pro active, Pro's own entries script does all of this instead.
	 *
	 * @since x.x
	 *
	 * @return {void}
	 */
	function maybeInitBulkDelete() {
		if ( 'undefined' === typeof frmBulkDeleteEntries ) {
			return;
		}

		const selectAll = createSelectAll( frmBulkDeleteEntries );

		postBulkDelete();

		wp.hooks.addFilter(
			'frm_on_multiple_entries_delete',
			'formidable',
			( { link } ) => openBulkDeleteModal( link, selectAll )
		);
	}

	/**
	 * The list's form uses GET so searching and paging keep their URLs. A delete changes data,
	 * so it is posted instead. The server redirects back to the list afterwards.
	 *
	 * @since x.x
	 *
	 * @return {void}
	 */
	function postBulkDelete() {
		const form = document.getElementById( 'posts-filter' );

		form?.addEventListener( 'submit', event => {
			const suffix = { doaction: 'top', doaction2: 'bottom' }[ event.submitter?.id ];
			const bulkAction = suffix ? document.getElementById( `bulk-action-selector-${ suffix }` ) : null;

			form.method = 'bulk_delete' === bulkAction?.value ? 'post' : 'get';
		} );
	}

	/**
	 * Selecting all sends a select_all flag and a nonce with the bulk action instead of entry
	 * ids. The server works out which entries the search matches, so the request stays the
	 * same size however many entries there are.
	 *
	 * @since x.x
	 *
	 * @param {Object} data The bulk delete script data.
	 * @return {Object} The selection, which reads as nothing selected when select all is not offered.
	 */
	function createSelectAll( data ) {
		const { __, _n, sprintf } = wp.i18n;
		const form = document.getElementById( 'posts-filter' );
		const table = form?.querySelector( '.wp-list-table' );
		const totalElement = document.getElementById( 'frm-entries-total' );
		const total = totalElement ? parseInt( totalElement.dataset.totalEntries, 10 ) || 0 : 0;
		const state = { on: false };
		const selection = {
			isOn: () => state.on,
			getTotal: () => total,
			isFilteredList: () => Boolean( data.isFilteredList ),
			getForm: () => form,
		};

		if ( ! data.selectAll || ! table ) {
			return selection;
		}

		const rowCheckboxSelector = 'input[name="item-action[]"]';
		const searchFieldNames = [ 's', 'fid' ];
		const searchAtLoad = searchFieldNames.map( name => form.elements[ name ]?.value );
		const bar = frmDom.div( { className: 'frm-select-all-entries' } );
		const selectAllField = createHiddenInput( 'select_all', '1' );

		bar.setAttribute( 'role', 'status' );
		bar.hidden = true;
		table.before( bar );

		function getRowCheckboxes() {
			return Array.from( document.querySelectorAll( rowCheckboxSelector ) );
		}

		function setOn( on ) {
			state.on = on;

			if ( on ) {
				form.append( selectAllField );
				return;
			}

			selectAllField.remove();
		}

		function clear() {
			table.querySelectorAll( 'input[type="checkbox"]' ).forEach( checkbox => {
				checkbox.checked = false;
			} );
			sync();
		}

		function renderBar( pageCount ) {
			const link = frmDom.tag( 'button', { className: 'frm-select-all-link' } );
			link.type = 'button';

			if ( state.on ) {
				link.textContent = __( 'Clear selection', 'formidable' );
				link.addEventListener( 'click', clear );
				bar.replaceChildren(
					selection.isFilteredList()
						/* translators: %d: number of entries. */
						? sprintf( _n( 'All %d matching entry is selected.', 'All %d matching entries are selected.', total, 'formidable' ), total )
						/* translators: %d: number of entries. */
						: sprintf( _n( 'All %d entry is selected.', 'All %d entries are selected.', total, 'formidable' ), total ),
					' ',
					link
				);
				return;
			}

			link.textContent = selection.isFilteredList()
				/* translators: %d: number of entries. */
				? sprintf( _n( 'Select all %d matching entry', 'Select all %d matching entries', total, 'formidable' ), total )
				/* translators: %d: number of entries. */
				: sprintf( _n( 'Select all %d entry', 'Select all %d entries', total, 'formidable' ), total );
			link.addEventListener( 'click', () => {
				setOn( true );
				sync();
			} );
			bar.replaceChildren(
				/* translators: %d: number of entries on this page. */
				sprintf( _n( 'All %d entry on this page is selected.', 'All %d entries on this page are selected.', pageCount, 'formidable' ), pageCount ),
				' ',
				link
			);
		}

		function sync() {
			const checkboxes = getRowCheckboxes();
			const allOnPage = checkboxes.length > 0 && checkboxes.every( checkbox => checkbox.checked );

			if ( ! allOnPage ) {
				setOn( false );
			}

			bar.hidden = ! allOnPage || total <= checkboxes.length;

			if ( ! bar.hidden ) {
				renderBar( checkboxes.length );
			}
		}

		// WordPress ticks the rows from the header checkbox without firing change events, so check after each click.
		table.addEventListener( 'click', event => {
			if ( event.target.matches( 'input[type="checkbox"]' ) ) {
				setTimeout( sync, 0 );
			}
		} );

		form.addEventListener( 'submit', event => {
			if ( ! state.on ) {
				return;
			}

			// Only Apply applies a bulk action. Searching or paging with every entry selected must not delete them.
			if ( ! [ 'doaction', 'doaction2' ].includes( event.submitter?.id ) ) {
				setOn( false );
				return;
			}

			// Pro checks this nonce for the select all bulk actions it adds, such as Export to CSV.
			form.append( createHiddenInput( 'select_all_nonce', data.selectAllNonce ) );

			// The search is what selects the entries, so send the one the list is showing, not text typed since.
			searchFieldNames.forEach( ( name, index ) => {
				if ( form.elements[ name ] ) {
					form.elements[ name ].value = searchAtLoad[ index ];
				}
			} );

			// The rows on this page are only part of the selection, so leave their ids out of the request.
			getRowCheckboxes().forEach( checkbox => {
				checkbox.disabled = true;
			} );
		} );

		return selection;
	}

	/**
	 * @since x.x
	 *
	 * @param {string} name
	 * @param {string} value
	 * @return {HTMLInputElement} A hidden input.
	 */
	function createHiddenInput( name, value ) {
		const input = frmDom.tag( 'input' );
		input.type = 'hidden';
		input.name = name;
		input.value = value;
		return input;
	}

	/**
	 * Asks the user to type DELETE ALL before the selected entries are deleted.
	 *
	 * Other plugins can add fields to the modal with the frm_bulk_delete_entries_confirm_fields
	 * filter. The value of each field that is filled in or ticked is sent with the bulk delete.
	 *
	 * @since x.x
	 *
	 * @param {HTMLElement} link      The hidden link that holds the confirmation message.
	 * @param {Object}      selectAll The select all state.
	 * @return {boolean} False, since the modal handles the click.
	 */
	function openBulkDeleteModal( link, selectAll ) {
		const { __, _n, sprintf } = wp.i18n;
		const $modal = initModal( '#frm_confirm_modal', '500px' );
		const wrapper = document.getElementById( 'frm_confirm_modal' );
		const copyWrapper = wrapper?.querySelector( '.frm-confirm-msg' );
		const confirmButton = document.getElementById( 'frm-confirmed-click' );
		const count = selectAll.isOn() ? selectAll.getTotal() : document.querySelectorAll( 'input[name="item-action[]"]:checked' ).length;

		if ( ! $modal || ! copyWrapper || ! confirmButton || 0 === count ) {
			return false;
		}

		const heading = 1 === count
			? __( 'Delete the entry?', 'formidable' )
			/* translators: %d: number of entries. */
			: sprintf( _n( 'Delete %d entry?', 'Delete %d entries?', count, 'formidable' ), count );
		const copy = frmDom.tag( 'span' );
		copy.innerHTML = link.dataset.frmverify;

		const confirmationInput = frmDom.tag( 'input', { className: 'frm-delete-confirmation-input' } );
		confirmationInput.type = 'text';
		confirmationInput.placeholder = __( 'Type in "DELETE ALL" to confirm', 'formidable' );

		const extraFields = frmDom.div( { className: 'frm-bulk-delete-extra-fields' } );

		/**
		 * Filters the extra fields shown in the bulk delete confirmation modal.
		 *
		 * @since x.x
		 *
		 * @param {HTMLElement[]} fields The elements to add below the confirmation input.
		 * @param {Object}        args   The selection: isSelectAll, isFilteredList and count.
		 */
		const fields = wp.hooks.applyFilters( 'frm_bulk_delete_entries_confirm_fields', [], {
			isSelectAll: selectAll.isOn(),
			isFilteredList: selectAll.isFilteredList(),
			count,
		} );
		extraFields.append( ...fields );

		copyWrapper.classList.add( 'frm-delete-all-entries-modal-confirmation' );
		copyWrapper.replaceChildren( frmDom.tag( 'h2', heading ), copy, confirmationInput, extraFields );

		const setActive = active => {
			confirmButton.classList.add( link.dataset.frmverifyBtn );
			confirmButton.classList.toggle( 'frm-btn-inactive', ! active );
			confirmButton.classList.toggle( 'dismiss', active );
			confirmButton.setAttribute( 'href', active ? link.getAttribute( 'href' ) : '#' );
		};

		let timeout = null;
		// Listen on input, not keydown, so a pasted or dropped value also enables the button.
		confirmationInput.addEventListener( 'input', () => {
			clearTimeout( timeout );
			timeout = setTimeout( () => {
				setActive( 'delete all' === confirmationInput.value.toLowerCase().trim() );
			}, 100 );
		} );

		const sendExtraFields = event => {
			if ( event.currentTarget.classList.contains( 'frm-btn-inactive' ) ) {
				return;
			}

			const form = selectAll.getForm();

			if ( ! form ) {
				return;
			}

			const values = document.createDocumentFragment();
			form.querySelectorAll( '.frm-bulk-delete-extra-value' ).forEach( input => input.remove() );
			extraFields.querySelectorAll( 'input[name], select[name], textarea[name]' ).forEach( field => {
				if ( [ 'checkbox', 'radio' ].includes( field.type ) && ! field.checked ) {
					return;
				}

				const input = createHiddenInput( field.name, field.value );
				input.classList.add( 'frm-bulk-delete-extra-value' );
				values.append( input );
			} );
			form.append( values );
		};

		// This runs before the confirm handler in admin.js, which submits the list's form.
		confirmButton.addEventListener( 'click', sendExtraFields );
		$modal.one( 'dialogclose', () => {
			// A check still pending after close would change the shared button after it was reset.
			clearTimeout( timeout );
			confirmButton.removeEventListener( 'click', sendExtraFields );
			confirmButton.classList.remove( 'frm-btn-inactive' );
		} );

		setActive( false );
		$modal.dialog( 'open' );

		return false;
	}

	function manageShowEmptyFieldsButton() {
		const showEmptyFieldsButton = document.getElementById( 'frm-entry-show-empty-fields' );

		// Early return if the button is not found in the DOM.
		if ( ! showEmptyFieldsButton ) {
			return;
		}

		if ( ! showEmptyFieldsButton.dataset.show ) {
			showEmptyFieldsButton.dataset.show = 'false';
		}

		onClickPreventDefault( showEmptyFieldsButton, () => {
			// Toggle button state and update table striping
			const newShowState = showEmptyFieldsButton.dataset.show === 'true' ? 'false' : 'true';
			showEmptyFieldsButton.dataset.show = newShowState;

			setTimeout( () => {
				applyZebraStriping( '.frm-alt-table', newShowState === 'true' ? '' : 'frm-empty-row' );
			}, newShowState === 'true' ? 0 : 200 );
		} );
	}

	function manageNotSpamModal() {
		const modal = document.getElementById( 'frm-not-spam-modal' );

		if ( ! modal ) {
			return;
		}

		const $modal = initModal( '#frm-not-spam-modal', '440px' );

		if ( ! $modal ) {
			return;
		}

		document.querySelectorAll( '.frm-open-not-spam-modal' ).forEach( link => {
			onClickPreventDefault( link, () => frmDom.modal.open( $modal ) );
		} );

		if ( modal.dataset.open ) {
			frmDom.modal.open( $modal );
		}
	}
} );
