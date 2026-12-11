/**
 * Find the element a dropdown option points to. A bad selector finds nothing instead of throwing.
 *
 * @since 7.2
 *
 * @param {string} selector The option's data-dependency.
 * @return {Element|null} The element, if there is one.
 */
function dependencyElement( selector ) {
	try {
		return document.querySelector( selector );
	} catch ( error ) {
		return null;
	}
}

/**
 * Show the element each option of a dependency dropdown points to, and hide the rest.
 *
 * @since 7.2
 *
 * @param {HTMLSelectElement} select The select element whose dependencies need to be managed.
 * @return {void}
 */
export function toggleSelectDependencies( select ) {
	const selectedOption = select.options[ select.selectedIndex ];
	select.querySelectorAll( 'option[data-dependency]:not([data-dependency-skip])' ).forEach( option => {
		dependencyElement( option.dataset.dependency )?.classList.toggle( 'frm_hidden', selectedOption !== option );
	} );
}

/**
 * Apply the dependencies of every dependency dropdown in a container.
 *
 * @since 7.2
 *
 * @param {Document|HTMLElement|undefined} container The page, or a panel added to it later.
 * @return {void}
 */
export function toggleSelectDependenciesIn( container ) {
	container?.querySelectorAll( 'select.frm_select_with_dependency' ).forEach( toggleSelectDependencies );
}
