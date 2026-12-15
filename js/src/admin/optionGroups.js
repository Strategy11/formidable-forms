/**
 * WordPress dependencies
 */
const { __, sprintf } = wp.i18n;

/**
 * Option groups for dropdown fields in the form builder.
 *
 * An "Option groups" checkbox turns grouping on for a field. Turning it on puts every option in one
 * group; "Add Group" starts another. Each group shows as a block with a heading that can be renamed
 * and removed. Options move between groups by dragging them.
 *
 * Each option row carries a hidden group input, so a group is simply the run of rows that share a
 * name. The heading lives inside the first row of its run. "## Group name" lines in Bulk Edit still
 * read and write the same data.
 *
 * @since 7.2
 */

const BULK_EDIT_MARKER = '##';
const GROUP_INPUT_SELECTOR = ':scope > .frm-option-group-input';
const ENABLED_CLASS = 'frm-option-groups-on';
// Carried to the confirm modal's button, so its click knows which field to turn groups off for.
const TURN_OFF_ATTRIBUTE = 'data-optiongroupsoff';

const initializedLists = new WeakSet();
const groupHeads = new WeakMap();
let hoveredGroupHead;
const knownRows = new WeakSet();
const observers = new WeakMap();
const pendingNewGroup = new WeakMap();

/**
 * @param {HTMLElement} row An option list item.
 * @return {HTMLInputElement|null} The hidden group input, when the row supports groups.
 */
function getGroupInput( row ) {
	return row.querySelector( GROUP_INPUT_SELECTOR );
}

/**
 * @param {HTMLElement} row An option list item.
 * @return {string} The group name, or an empty string.
 */
function getGroup( row ) {
	return getGroupInput( row )?.value.trim() ?? '';
}

/**
 * @param {HTMLElement} row  An option list item.
 * @param {string}      name The new group name. Empty removes the option from its group.
 * @return {void}
 */
function setGroup( row, name ) {
	const input = getGroupInput( row );
	if ( input ) {
		input.value = name;
	}
}

/**
 * @param {HTMLElement} list The option list.
 * @return {HTMLElement[]} Every real option row, skipping the hidden template and drag clones.
 */
function getRows( list ) {
	return Array.from( list.children ).filter(
		row => row.matches( '.frm_single_option:not(.frm_option_template):not(.ui-sortable-helper)' ) && null !== getGroupInput( row )
	);
}

/**
 * @param {HTMLElement} list The option list.
 * @return {boolean} True when the list belongs to a field that supports groups.
 */
function supportsGroups( list ) {
	return null !== list.querySelector( '.frm-option-group-input' );
}

/**
 * @param {HTMLElement} list The option list.
 * @return {string} The field id.
 */
function getFieldId( list ) {
	return list.id.replace( 'frm_field_', '' ).replace( '_opts', '' );
}

/**
 * @param {HTMLElement} list The option list.
 * @return {string[]} Unique group names in the order they appear.
 */
function getGroupNames( list ) {
	return [ ...new Set( getRows( list ).map( getGroup ).filter( Boolean ) ) ];
}

/**
 * @param {HTMLElement} list The option list.
 * @return {boolean} Whether grouping is on for the field.
 */
function isEnabled( list ) {
	return list.classList.contains( ENABLED_CLASS );
}

/**
 * Splits the rows into runs of consecutive options that share a group.
 *
 * @param {HTMLElement} list The option list.
 * @return {Array<{group: string, rows: HTMLElement[]}>} The runs in order.
 */
function getRuns( list ) {
	const runs = [];
	let current = null;

	Array.from( list.children ).forEach( child => {
		if ( child.classList.contains( 'frm_option_template' ) || child.classList.contains( 'ui-sortable-helper' ) || child.classList.contains( 'ui-sortable-placeholder' ) ) {
			return;
		}

		// Rows without a group input, like "Other", always end a group.
		const group = getGroupInput( child ) ? getGroup( child ) : '';

		if ( ! current || current.group !== group ) {
			current = { group, rows: [] };
			runs.push( current );
		}
		current.rows.push( child );
	} );

	return runs;
}

/**
 * @param {HTMLElement} list The option list.
 * @param {HTMLElement} row  A row in the list.
 * @return {{group: string, rows: HTMLElement[]}|undefined} The run the row belongs to.
 */
function getRunOf( list, row ) {
	return getRuns( list ).find( ( { rows } ) => rows.includes( row ) );
}

/**
 * Lets the rest of the builder know the options changed. A change event on an option input makes
 * the builder mark the form as edited and redraw the field preview in the new order.
 *
 * @param {HTMLElement} list The option list.
 * @return {void}
 */
function optionsChanged( list ) {
	const [ firstRow ] = getRows( list );

	if ( firstRow ) {
		getGroupInput( firstRow ).dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	frmAdminBuild.adjustConditionalLogicOptionOrders( getFieldId( list ) );
}

/**
 * @param {HTMLElement[]} rows     The rows in the group run.
 * @param {number}        position The group's place among the field's groups, starting at 1.
 * @return {HTMLElement} The heading shown at the top of a group block.
 */
function buildGroupHeader( rows, position ) {
	const { div, tag, svg, setAttributes } = frmDom;
	const nameInput = tag( 'input', { className: 'frm-option-group-name' } );
	setAttributes( nameInput, { type: 'text' } );

	const removeButton = tag( 'button', {
		className: 'frm-option-group-remove',
		child: svg( { href: '#frm_delete_icon' } ),
	} );
	setAttributes( removeButton, {
		type: 'button',
		title: __( 'Remove group. Its options join the group above, or the group below when it is the first group.', 'formidable' ),
	} );

	const header = div( {
		className: 'frm-option-group-header',
		children: [
			nameInput,
			removeButton,
		],
	} );
	updateGroupHeader( header, rows, position );

	return header;
}

/**
 * Points an existing heading at the group its row now starts.
 *
 * Headings are updated in place rather than rebuilt, so a heading control that has focus, such as a
 * name that was just renamed with Enter or Tab, keeps it.
 *
 * @param {HTMLElement}   header   The heading shown at the top of a group block.
 * @param {HTMLElement[]} rows     The rows in the group run.
 * @param {number}        position The group's place among the field's groups, starting at 1.
 * @return {void}
 */
function updateGroupHeader( header, rows, position ) {
	const group = getGroup( rows[ 0 ] );
	const nameInput = header.querySelector( '.frm-option-group-name' );

	nameInput.dataset.group = group;
	if ( nameInput.value !== group ) {
		nameInput.value = group;
	}

	// Each name field needs its own label. The position stays the same while the name is typed.
	nameInput.setAttribute(
		'aria-label',
		sprintf(
			/* translators: %d: The group's position in the field, starting at 1. */
			__( 'Group %d name', 'formidable' ),
			position
		)
	);

	header.querySelector( '.frm-option-group-remove' ).setAttribute(
		'aria-label',
		sprintf(
			/* translators: %s: Option group name. */
			__( 'Remove group %s', 'formidable' ),
			group
		)
	);
}

/**
 * Redraws the group blocks for a list.
 *
 * @param {HTMLElement} list The option list.
 * @return {void}
 */
function render( list ) {
	const enabled = isEnabled( list );
	const staleHeaders = new Set( list.querySelectorAll( ':scope > li > .frm-option-group-header' ) );

	const runs = getRuns( list );
	const groupedRuns = runs.filter( run => '' !== run.group );
	list.classList.toggle( 'frm-option-groups-single', groupedRuns.length < 2 );
	let position = 0;

	runs.forEach( run => {
		const { group, rows } = run;
		const inGroup = enabled && '' !== group;

		rows.forEach( ( row, index ) => {
			if ( inGroup ) {
				groupHeads.set( row, rows[ 0 ] );
			}
			row.classList.toggle( 'frm-option-group-hover', row === hoveredGroupHead && inGroup && 0 === index );
			row.classList.toggle( 'frm-option-in-group', inGroup );
			row.classList.toggle( 'frm-option-group-first', inGroup && 0 === index );
			row.classList.toggle( 'frm-option-group-last', inGroup && rows.length - 1 === index );
		} );

		if ( ! inGroup ) {
			return;
		}

		position++;
		const header = rows[ 0 ].querySelector( ':scope > .frm-option-group-header' );
		if ( header ) {
			updateGroupHeader( header, rows, position );
			staleHeaders.delete( header );
		} else {
			// First in the row, so keyboard focus reaches the heading before the options it heads.
			rows[ 0 ].prepend( buildGroupHeader( rows, position ) );
		}
	} );

	staleHeaders.forEach( header => header.remove() );
	syncControls( list );
}

/**
 * Keeps the checkbox and the "Add Group" link in step with the list.
 *
 * @param {HTMLElement} list The option list.
 * @return {void}
 */
function syncControls( list ) {
	const { checkbox, addLink } = getControls( list );
	checkbox.checked = isEnabled( list );
	addLink.parentElement.hidden = ! isEnabled( list );
}

/**
 * The "Option groups" checkbox and the "Add Group" link. They sit with the field's other option
 * settings: the checkbox beside "Use separate values", the link beside 'Add "Other"'.
 *
 * @param {HTMLElement} list The option list.
 * @return {{checkbox: HTMLInputElement, addLink: HTMLElement}} The controls, created when missing.
 */
function getControls( list ) {
	const fieldId = getFieldId( list );
	const container = list.parentElement;
	let checkbox = document.getElementById( `frm-option-groups-enable-${ fieldId }` );
	let addLink = document.getElementById( `frm-option-groups-add-${ fieldId }` );

	if ( ! checkbox ) {
		const { tag, span, svg, setAttributes } = frmDom;
		checkbox = tag( 'input', { id: `frm-option-groups-enable-${ fieldId }`, className: 'frm-option-groups-enable' } );
		checkbox.type = 'checkbox';
		// The same tooltip icon FrmAppHelper::tooltip_icon() prints beside the other option settings.
		const tooltip = span( { className: 'frm-flex frm_help', child: svg( { href: '#frm_tooltip_icon', classList: [ 'frm_tooltip_icon' ] } ) } );
		setAttributes( tooltip, {
			title: __( 'Sort the options under headings. Each group shows as a labeled section in the dropdown.', 'formidable' ),
			'data-placement': 'right',
			'data-container': 'body',
		} );
		const label = tag( 'label', {
			className: 'frm-h-stack-xs',
			children: [ checkbox, span( __( 'Option groups', 'formidable' ) ), tooltip ],
		} );
		setAttributes( label, { for: checkbox.id } );
		// Full width, and no top margin: the options area is a grid, so margins don't merge and the
		// setting above already leaves the gap.
		const setting = tag( 'p', { className: 'frm12 frm_form_field frm-mb-sm frm-option-groups-setting', child: label } );

		// Beside the other option settings, or right above the list without them.
		// The query returns the settings and the list in page order, so the ones before the list come first.
		const inOrder = Array.from( container.querySelectorAll( `:scope > p.frm_form_field, #${ list.id }` ) );
		const siblings = inOrder.slice( 0, inOrder.indexOf( list ) );
		const anchor = siblings.find( p => p.classList.contains( 'frm_sep_val_select' ) ) ?? siblings[ siblings.length - 1 ];
		if ( anchor ) {
			anchor.after( setting );
		} else {
			container.insertBefore( setting, container.firstChild );
		}
	}

	if ( ! addLink ) {
		const { tag, svg } = frmDom;
		addLink = tag( 'a', {
			id: `frm-option-groups-add-${ fieldId }`,
			className: 'frm-small-add frm-option-groups-add',
			children: [ svg( { href: '#frm_plus1_icon', classList: [ 'frm_add_tag', 'frm_svg13' ] } ), __( 'Add Group', 'formidable' ) ],
		} );
		addLink.href = '#';
		addLink.setAttribute( 'role', 'button' );

		// Its own row right under the groups. The 'Add "Other"' row shares its width with "Generate with AI".
		list.after( frmDom.div( { className: 'frm-option-groups-add-row frm12 frm_form_field frm-flex frm-justify-end', child: addLink } ) );
	}

	return { checkbox, addLink };
}

/**
 * @param {HTMLElement} list The option list.
 * @return {string} "Group N", unused in this field.
 */
function nextGroupName( list ) {
	const names = new Set( getGroupNames( list ) );
	let number = names.size + 1;
	/* translators: %d: Group number. */
	const name = n => sprintf( __( 'Group %d', 'formidable' ), n );
	while ( names.has( name( number ) ) ) {
		number++;
	}
	return name( number );
}

/**
 * Turns grouping on or off. On puts every option in one group; off removes every group.
 *
 * @param {HTMLElement} list    The option list.
 * @param {boolean}     enabled Whether grouping should be on.
 * @return {void}
 */
function setEnabled( list, enabled ) {
	list.classList.toggle( ENABLED_CLASS, enabled );
	const rows = getRows( list );

	if ( enabled ) {
		if ( ! rows.some( row => '' !== getGroup( row ) ) ) {
			const name = nextGroupName( list );
			// Leave a blank first option, like an empty "choose" entry, above the groups.
			const firstLabeled = rows.findIndex( row => '' !== ( row.querySelector( 'input[name$="[label]"]' )?.value.trim() ?? '' ) );
			rows.slice( Math.max( firstLabeled, 0 ) ).forEach( row => setGroup( row, name ) );
		}
	} else {
		rows.forEach( row => setGroup( row, '' ) );
	}

	render( list );
	optionsChanged( list );
}

/**
 * Asks before turning grouping off, since that erases every group name. The checkbox stays on until
 * the modal's confirm button is clicked, so cancelling leaves the groups as they were.
 *
 * @param {HTMLElement}      list     The option list.
 * @param {HTMLInputElement} checkbox The "Option groups" checkbox that was just unchecked.
 * @return {void}
 */
function confirmTurnOff( list, checkbox ) {
	checkbox.checked = true;

	const link = frmDom.tag( 'a' );
	link.setAttribute( 'data-frmverify', __( 'Turning off option groups removes every group name. The options stay in the field.', 'formidable' ) );
	link.setAttribute( 'data-frmverify-btn', 'frm-button-red' );
	link.setAttribute( TURN_OFF_ATTRIBUTE, getFieldId( list ) );
	frmAdminBuild.confirmLinkClick( link );
}

/**
 * Turns grouping off once the confirm modal opened by confirmTurnOff() is confirmed.
 *
 * @param {MouseEvent} event The click event.
 * @return {void}
 */
function maybeTurnOffConfirmed( event ) {
	const button = event.target.closest?.( '#frm-confirmed-click' );
	const fieldId = button?.getAttribute( TURN_OFF_ATTRIBUTE );
	if ( ! fieldId ) {
		return;
	}

	// The modal gives its button the link's missing href, so don't follow it.
	event.preventDefault();
	button.removeAttribute( TURN_OFF_ATTRIBUTE );

	const list = document.getElementById( `frm_field_${ fieldId }_opts` );
	if ( list && initializedLists.has( list ) ) {
		setEnabled( list, false );
	}
}

/**
 * Starts a new group at the end with one empty option, and puts the cursor in its name.
 *
 * @param {HTMLElement} list The option list.
 * @return {void}
 */
function addGroup( list ) {
	const rows = getRows( list );
	const last = rows[ rows.length - 1 ];
	const add = last?.querySelector( '.frm_add_opt' );
	if ( ! add ) {
		return;
	}

	const name = nextGroupName( list );
	pendingNewGroup.set( list, name );

	// The builder adds the option right after this row; the list observer then gives it the new group.
	add.click();

	window.setTimeout( () => {
		const input = Array.from( list.querySelectorAll( '.frm-option-group-name' ) ).find( el => el.value === name );
		input?.focus();
		input?.select();
	}, 0 );
}

/**
 * Removes a group. Its options join the group above, or the one below for the first group.
 *
 * @param {HTMLElement} list The option list.
 * @param {HTMLElement} row  A row in the group.
 * @return {void}
 */
function removeGroup( list, row ) {
	const runs = getRuns( list ).filter( run => '' !== run.group );
	const index = runs.findIndex( run => run.rows.includes( row ) );
	if ( index < 0 || runs.length < 2 ) {
		return;
	}

	const target = runs[ index - 1 ] ?? runs[ index + 1 ];
	const { rows } = runs[ index ];
	rows.forEach( groupRow => setGroup( groupRow, target.group ) );

	if ( index > 0 ) {
		target.rows[ target.rows.length - 1 ].after( ...rows );
	} else {
		target.rows[ 0 ].before( ...rows );
	}

	ignoreOwnMoves( list );
	render( list );
	optionsChanged( list );
	// The heading sits on the first row of the merged group, which is a moved row when the first group was removed.
	getRunOf( list, target.rows[ 0 ] )?.rows[ 0 ].querySelector( '.frm-option-group-name' )?.focus();
}

/**
 * Renames every option in the group run that a heading belongs to.
 *
 * This runs on change only. Renaming the rows while typing would merge the group into a neighbouring
 * group as soon as the typed text matched its name, and later keystrokes would rename both groups.
 *
 * @param {HTMLInputElement} nameInput The heading's name input.
 * @return {void}
 */
function renameGroupFromHeader( nameInput ) {
	const list = nameInput.closest( '.frm_sortable_field_opts' );
	const oldName = nameInput.dataset.group;
	const newName = nameInput.value.trim();

	if ( '' === newName || newName === oldName ) {
		// An empty name keeps the saved one.
		nameInput.value = oldName;
		return;
	}

	const runs = getRuns( list );
	const index = runs.findIndex( ( { rows } ) => rows.includes( nameInput.closest( 'li' ) ) );
	const run = runs[ index ];

	// A group is a run of rows with the same name, so sharing a name with a group next to it would merge the two.
	if ( run && [ runs[ index - 1 ], runs[ index + 1 ] ].some( neighbor => neighbor?.group === newName ) ) {
		nameInput.value = oldName;
		wp.a11y?.speak(
			sprintf(
				/* translators: %s: Option group name. */
				__( 'The group next to this one is already named %s. Choose a different name.', 'formidable' ),
				newName
			),
			'assertive'
		);
		return;
	}

	run?.rows.forEach( row => setGroup( row, newName ) );

	nameInput.dataset.group = newName;

	render( list );
	optionsChanged( list );
}

/**
 * Removing a group moves its options next to the group they join, with their new group already set,
 * so the list observer must not treat that like a single option being dragged next to another group.
 * Dropping its pending records does that.
 *
 * @param {HTMLElement} list The option list.
 * @return {void}
 */
function ignoreOwnMoves( list ) {
	observers.get( list )?.takeRecords();
}

/**
 * Gives new and moved options a sensible group after the list changes.
 *
 * An option added with a row's "+" button joins that row's group, or the group "Add Group" is
 * starting. An option dragged between two options that agree takes their group. Otherwise it keeps
 * its group when it is still next to it, or joins the group above it.
 *
 * @param {HTMLElement}      list    The option list.
 * @param {MutationRecord[]} records The list changes.
 * @return {boolean} True when a group was changed.
 */
function adoptGroupsForAddedRows( list, records ) {
	let changed = false;
	const rows = getRows( list );

	records.forEach( record => {
		record.addedNodes.forEach( node => {
			if ( 1 !== node.nodeType || ! rows.includes( node ) ) {
				return;
			}

			const index = rows.indexOf( node );
			const previousRow = rows[ index - 1 ];
			const nextRow = rows[ index + 1 ];
			const previousGroup = previousRow ? getGroup( previousRow ) : '';
			let group = getGroup( node );

			if ( ! knownRows.has( node ) ) {
				if ( pendingNewGroup.has( list ) ) {
					group = pendingNewGroup.get( list );
					pendingNewGroup.delete( list );
					changed = makePlaceholderUnique( rows, node ) || changed;
				} else {
					group = '' === group ? previousGroup : group;
				}
			} else {
				// At either end of the list, the only neighbor decides.
				const above = previousRow ? previousGroup : getGroup( nextRow ?? node );
				const below = nextRow ? getGroup( nextRow ) : above;

				if ( above === below || ( group !== above && group !== below ) ) {
					group = above;
				}
			}

			if ( group !== getGroup( node ) ) {
				setGroup( node, group );
				changed = true;
			}

			knownRows.add( node );
		} );
	} );

	return changed;
}

/**
 * Numbers the placeholder option "Add Group" starts a group with, like "New Option 2", when another
 * option already uses it. Every new option starts as "New Option", so two new groups would otherwise
 * save two options with the same value.
 *
 * @param {HTMLElement[]} rows The option rows in the list.
 * @param {HTMLElement}   row  The new option row.
 * @return {boolean} True when the placeholder was changed.
 */
function makePlaceholderUnique( rows, row ) {
	let changed = false;

	[ 'label', 'value' ].forEach( key => {
		const selector = `input[name$="[${ key }]"]`;
		const input = row.querySelector( selector );
		if ( ! input || '' === input.value ) {
			return;
		}

		const taken = new Set( rows.filter( other => other !== row ).map( other => other.querySelector( selector )?.value ) );
		const base = input.value;
		let value = base;
		let number = 1;
		while ( taken.has( value ) ) {
			number++;
			value = `${ base } ${ number }`;
		}

		if ( value !== base ) {
			input.value = value;
			changed = true;

			if ( 'value' === key ) {
				// The row's default value radio or checkbox submits the saved value, so keep it in step.
				const defaultInput = row.querySelector( 'input[name^="default_value_"]' );
				if ( defaultInput ) {
					defaultInput.value = value;
				}
			}
		}
	} );

	return changed;
}

/**
 * @param {HTMLElement} list The option list.
 * @return {void}
 */
function rememberRows( list ) {
	getRows( list ).forEach( row => knownRows.add( row ) );
}

/**
 * @param {HTMLElement} list The option list.
 * @return {void}
 */
function initList( list ) {
	if ( initializedLists.has( list ) || ! supportsGroups( list ) ) {
		return;
	}

	initializedLists.add( list );
	rememberRows( list );
	list.classList.toggle( ENABLED_CLASS, getRows( list ).some( row => '' !== getGroup( row ) ) );
	getControls( list );
	render( list );

	// Mutation callbacks already arrive batched, once per task, so the list can be redrawn right away.
	// Rendering only changes the rows' contents, which this observer does not watch.
	const observer = new MutationObserver( records => {
		// Wait until jQuery UI finishes a drag.
		if ( list.querySelector( ':scope > .ui-sortable-placeholder' ) ) {
			return;
		}

		const changed = adoptGroupsForAddedRows( list, records );
		render( list );
		if ( changed ) {
			optionsChanged( list );
		}
	} );
	observer.observe( list, { childList: true } );
	observers.set( list, observer );
}

/**
 * @param {HTMLElement} container An element that may contain option lists.
 * @return {void}
 */
export function initOptionGroupLists( container ) {
	container?.querySelectorAll( '.frm_sortable_field_opts' ).forEach( initList );
}

/**
 * Adds a "## Group name" line to the Bulk Edit Options text each time the group changes.
 *
 * @param {HTMLElement} row        The option row.
 * @param {string}      label      The option label.
 * @param {Object}      groupState Holds the previous exported group name.
 * @return {string} The escaped label with any required group heading.
 */
export function formatBulkOptionLabel( row, label, groupState ) {
	const input = getGroupInput( row );
	if ( ! input ) {
		return label;
	}

	// The importer trims option lines before recognizing group markers.
	const escaped = label.replace( /^(\s*)(\\*##(?=[ \t]|$))/, '$1\\$2' );
	const group = input.value.trim();
	if ( group === groupState.previous ) {
		return escaped;
	}

	groupState.previous = group;
	const line = '' === group ? BULK_EDIT_MARKER : `${ BULK_EDIT_MARKER } ${ group }`;
	return `${ line }\r\n${ escaped }`;
}

/**
 * Shows how to write groups in Bulk Edit when the field being edited supports them.
 *
 * @param {Event} event The click event.
 * @return {void}
 */
function maybeShowBulkEditHint( event ) {
	const link = event.target.closest?.( 'a.frm-bulk-edit-link' );
	const textarea = document.getElementById( 'frm_bulk_options' );

	if ( ! link || ! textarea ) {
		return;
	}

	const fieldId = link.closest( '[data-fid]' )?.dataset.fid;
	const list = document.getElementById( `frm_field_${ fieldId }_opts` );
	let hint = document.getElementById( 'frm-option-groups-bulk-hint' );

	if ( ! hint ) {
		hint = frmDom.tag( 'p', {
			id: 'frm-option-groups-bulk-hint',
			className: 'howto',
			text: __( 'To group options, add a line like "## Fruits" before them. A line with only "##" ends the group. To use a group heading as an option label, prefix it with a backslash.', 'formidable' ),
		} );
		textarea.after( hint );
	}

	// WordPress gives .howto display block, which would override the hidden attribute.
	hint.classList.toggle( 'frm_hidden', ! list || ! supportsGroups( list ) );
}

/**
 * @param {HTMLElement} target A clicked or focused element.
 * @return {HTMLElement|null} The option list it belongs to, including its checkbox and "Add Group" link.
 */
function findList( target ) {
	const inList = target.closest( '.frm_sortable_field_opts' );
	if ( inList ) {
		return inList;
	}

	const control = target.closest( '.frm-option-groups-enable, .frm-option-groups-add' );
	if ( ! control ) {
		return null;
	}

	const fieldId = control.id.replace( /^frm-option-groups-(enable|add)-/, '' );
	return document.getElementById( `frm_field_${ fieldId }_opts` );
}

/**
 * A group's options are separate rows, so hovering any of them marks the group's first row, which
 * holds the heading. That shows the name field and the remove button.
 *
 * @param {MouseEvent} event The mouseover event.
 * @return {void}
 */
function markHoveredGroup( event ) {
	const row = event.target.closest( '.frm-option-in-group' );
	const first = groupHeads.get( row );
	if ( first === hoveredGroupHead ) {
		return;
	}

	hoveredGroupHead?.classList.remove( 'frm-option-group-hover' );
	first?.classList.add( 'frm-option-group-hover' );
	hoveredGroupHead = first;
}

/**
 * @param {Event} event The click event.
 * @return {void}
 */
function handleClick( event ) {
	const { target } = event;
	const list = findList( target );

	if ( ! list || ! initializedLists.has( list ) ) {
		return;
	}

	const row = target.closest( 'li' );

	if ( target.closest( '.frm-option-groups-add' ) ) {
		event.preventDefault();
		addGroup( list );
	} else if ( target.closest( '.frm-option-group-remove' ) ) {
		removeGroup( list, row );
	}
}

/**
 * @param {KeyboardEvent} event The keydown event.
 * @return {void}
 */
function handleKeydown( event ) {
	const { target } = event;

	if ( 'Enter' === event.key && target.matches( '.frm-option-group-name' ) ) {
		// Don't submit the builder form. Commit the name without moving focus away from it.
		event.preventDefault();
		target.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	} else if ( ' ' === event.key && target.matches( '.frm-option-groups-add' ) ) {
		// A link with role="button" must also respond to Space. Without this the page scrolls instead.
		event.preventDefault();
		target.click();
	}
}

/**
 * @since 7.2
 *
 * @return {void}
 */
export function setupOptionGroups() {
	const builder = document.getElementById( 'frm_builder_page' );
	if ( ! builder ) {
		return;
	}

	// Capture, because the builder stops the click from bubbling once the modal opens.
	document.addEventListener( 'click', maybeShowBulkEditHint, true );
	// The confirm modal sits outside the builder, and its buttons close it before a click bubbles.
	document.addEventListener( 'click', maybeTurnOffConfirmed, true );

	builder.addEventListener( 'click', handleClick );
	builder.addEventListener( 'keydown', handleKeydown );
	builder.addEventListener( 'mouseover', markHoveredGroup );
	builder.addEventListener( 'mouseleave', markHoveredGroup );
	builder.addEventListener( 'change', event => {
		if ( event.target.matches( '.frm-option-group-name' ) ) {
			renameGroupFromHeader( event.target );
		} else if ( event.target.matches( '.frm-option-groups-enable' ) ) {
			// Turning groups on or off is the edit; the builder doesn't need to see the checkbox itself.
			event.stopPropagation();
			const list = findList( event.target );
			if ( ! list || ! initializedLists.has( list ) ) {
				return;
			}

			if ( ! event.target.checked && getGroupNames( list ).length > 0 ) {
				confirmTurnOff( list, event.target );
				return;
			}

			setEnabled( list, event.target.checked );
		}
	} );
}

/**
 * Refreshes groups after Bulk Edit replaces the option rows.
 *
 * @since 7.2
 *
 * @param {string} fieldId The field whose options were replaced.
 * @return {void}
 */
export function refreshOptionGroups( fieldId ) {
	const list = document.getElementById( `frm_field_${ fieldId }_opts` );
	if ( ! list ) {
		return;
	}

	observers.get( list )?.takeRecords();
	rememberRows( list );
	initList( list );
	list.classList.toggle( ENABLED_CLASS, getRows( list ).some( row => '' !== getGroup( row ) ) );
	render( list );
}
