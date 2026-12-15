/**
 * Helpers for repeatable rows: conditional logic rows, and any row list that numbers its rows by id.
 */

/**
 * Tell other scripts that a conditional logic row was added or removed.
 *
 * The event is dispatched on the document. Its frmData (also in detail) holds the row, the
 * rows container (#frm_logic_row_{id}), the clicked element, the logic type ("field" or
 * "action") and the ID of the field or form action the logic belongs to.
 *
 * @since 7.0
 *
 * @param {string}           eventName          "frm_logic_row_added" or "frm_logic_row_removed".
 * @param {HTMLElement}      row                The condition row. It is detached from the page once removed.
 * @param {HTMLElement}      logicRowsContainer The element that holds the condition rows.
 * @param {HTMLElement|null} trigger            The element that was clicked to add or remove the row.
 * @return {void}
 */
function triggerLogicRowEvent( eventName, row, logicRowsContainer, trigger ) {
	const frmData = {
		row,
		container: logicRowsContainer,
		trigger: trigger || null,
		type: logicRowsContainer.closest( '.frm_form_action_settings' ) ? 'action' : 'field',
		id: logicRowsContainer.id.replace( 'frm_logic_row_', '' )
	};
	const event = new CustomEvent( eventName, { detail: frmData } );
	event.frmData = frmData;
	document.dispatchEvent( event );
}

/**
 * Get the condition row that was just appended to a rows container.
 *
 * The new row is the container's last child. A ".frm_logic_row:last-child" query would find the
 * last row of the first group instead when an add-on wraps rows in groups.
 *
 * @since 7.0
 *
 * @param {HTMLElement} logicRowsContainer The element that holds the condition rows.
 * @return {HTMLElement|null} The new row.
 */
function getAppendedLogicRow( logicRowsContainer ) {
	const lastChild = logicRowsContainer.lastElementChild;
	return lastChild?.classList.contains( 'frm_logic_row' ) ? lastChild : null;
}

/**
 * Get the number for a new row: one more than the highest number in the existing row ids.
 *
 * @param {HTMLElement[]|NodeList} rows         The existing rows.
 * @param {string}                 replace      The id prefix to strip before reading the number.
 * @param {number}                 defaultValue The number to use when there are no numbered rows. Default 0.
 * @return {number} The new row number.
 */
function getNewRowId( rows, replace, defaultValue ) {
	// Rows are not always in number order, for example when an add-on moves them, so use the highest number.
	const numbers = Array.from( rows )
		.map( row => parseInt( row.id.replace( replace, '' ), 10 ) )
		.filter( number => ! Number.isNaN( number ) );

	if ( ! numbers.length ) {
		return defaultValue !== undefined ? defaultValue : 0;
	}
	return Math.max( ...numbers ) + 1;
}

module.exports = {
	getAppendedLogicRow,
	getNewRowId,
	triggerLogicRowEvent,
};
