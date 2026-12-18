import frmStyleDependentUpdaterComponent from './components/dependent-updater-component';

/**
 * Reduces a typed value to the characters WordPress keeps in a post slug.
 * Strips accents first so it agrees with PHP's sanitize_title(), which
 * transliterates them (é to e) instead of dropping the letter outright.
 *
 * @param {string} name The typed class name.
 * @return {string} The sanitized class name.
 */
const sanitizeStyleClassName = name => name
	.normalize( 'NFD' )
	.replace( /[̀-ͯ]/g, '' )
	.toLowerCase()
	.replace( /[^a-z0-9_-]+/g, '-' );

/**
 * Represents the frmStyleOptions class.
 *
 * @class
 */
class frmStyleOptions {
	cssEditorInstance = null;

	cssInlineStyleElement = null;

	cssEditorOptions = {
		retryLimit: 5, // Stop after 5 retries.
		retryInterval: 500, // Retry every 500ms.
		retryCount: 0, // Count the number of retries.
	};

	constructor() {
		this.init();
		this.initHover();
		this.initCustomCSSEditorInstance();
	}

	/**
	 * Init the dependent
	 */
	init() {
		this.initControlLabels();
		this.initCopyStatus();
		this.initColorPickerDependentUpdaterComponents();
		this.initStyleClassRename();
		this.toggleVisibilityOfCustomCSSEditor();
	}

	/**
	 * Includes the visible setting heading in the names of its value and unit controls.
	 *
	 * @since 7.0
	 * @return {void}
	 */
	initControlLabels() {
		document.querySelectorAll( '.frm-style-item-heading' ).forEach( heading => {
			const targetId = heading.dataset.sliderLabelFor || heading.htmlFor;
			const target = document.getElementById( targetId );
			const component = target?.closest( '.frm-style-component' );
			if ( ! component ) {
				return;
			}

			const name = heading.textContent.trim();
			const radioGroup = component.querySelector( '.frm-radio-container' );
			if ( radioGroup ) {
				radioGroup.setAttribute( 'role', 'group' );
				radioGroup.setAttribute( 'aria-label', name );
				return;
			}

			component.querySelectorAll( 'input[aria-label], select[aria-label]' ).forEach( control => {
				const label = control.getAttribute( 'aria-label' );
				control.setAttribute( 'aria-label', control.id === targetId ? name : `${ name } ${ label }` );
			} );
		} );
	}

	/**
	 * Creates the live region that announces a copy.
	 * The tooltip is drawn with a pseudo element, which screen readers don't read, and the region
	 * has to be in the document before its text changes for the change to be announced.
	 *
	 * @return {void}
	 */
	initCopyStatus() {
		this.copyStatus = document.createElement( 'span' );
		this.copyStatus.className = 'screen-reader-text';
		this.copyStatus.setAttribute( 'role', 'status' );
		document.body.append( this.copyStatus );
	}

	/**
	 * Initializes renaming of the style class.
	 * The class is editable in both the quick settings and the advanced settings. Only the quick
	 * settings input is submitted, so every input mirrors whichever one is being typed in.
	 * The warning only appears once the name actually changes.
	 *
	 * @return {void}
	 */
	initStyleClassRename() {
		const components = document.querySelectorAll( '.frm-style-class-component' );
		const inputs = [ ...document.querySelectorAll( '.frm-style-class-input' ) ];

		if ( ! inputs.length ) {
			return;
		}

		const originalName = inputs[ 0 ].value;
		const descriptions = document.querySelectorAll( '.frm-style-class-description' );

		const setName = name => {
			inputs.forEach( input => {
				if ( input.value !== name ) {
					input.value = name;
				}
			} );
			descriptions.forEach( description => description.classList.toggle( 'frm_hidden', name === originalName ) );
		};

		inputs.forEach( input => {
			input.addEventListener( 'input', () => {
				// An empty sanitized value saves as the unchanged original slug (get_post_name_to_save()),
				// so keep the field showing that instead of a blank value nothing will actually save as.
				setName( sanitizeStyleClassName( input.value ) || originalName );
			} );

			input.addEventListener( 'keydown', event => {
				if ( 'Escape' === event.key ) {
					setName( originalName );
					return;
				}

				if ( 'Enter' === event.key ) {
					// Don't submit the whole style form from this input.
					event.preventDefault();
				}
			} );
		} );

		components.forEach( component => {
			const copyButton = component.querySelector( '.frm-style-class-copy' );
			const input = component.querySelector( '.frm-style-class-input' );
			const confirmCopy = this.initCopyTooltip( copyButton );

			copyButton?.addEventListener( 'click', () => {
				this.copyToClipboard( `.frm_style_${ input.value }`, copyButton, confirmCopy );
			} );
		} );
	}

	/**
	 * Initialize the custom CSS editor instance.
	 *
	 * @return {void}
	 */
	initCustomCSSEditorInstance() {
		if ( null !== this.cssEditorInstance || this.cssEditorOptions.retryCount >= this.cssEditorOptions.retryLimit ) {
			return;
		}

		if ( window.frm_single_style_custom_css_wp_editor === undefined || window.frm_single_style_custom_css_wp_editor.codemirror === undefined ) {
			setTimeout( () => {
				this.cssEditorOptions.retryCount++;
				this.initCustomCSSEditorInstance();
			}, 500 );
			return;
		}

		this.cssEditorInstance = window.frm_single_style_custom_css_wp_editor.codemirror;
		this.onCssEditorReady();
	}

	/**
	 * Get the inline style element.
	 *
	 * @return {HTMLElement} The inline style element.
	 */
	getInlineStyleElement() {
		if ( null !== this.cssInlineStyleElement ) {
			return this.cssInlineStyleElement;
		}

		this.cssInlineStyleElement = document.createElement( 'style' );
		document.head.append( this.cssInlineStyleElement );
		return this.cssInlineStyleElement;
	}

	/**
	 * On the CSS editor ready, add an event listener to the editor to update the inline style element.
	 *
	 * @return {void}
	 */
	onCssEditorReady() {
		const cssScope = document.getElementById( 'frm_style_class_custom_css' )?.dataset?.cssScope;
		if ( null === cssScope ) {
			return;
		}
		const sanitizedCssScope = CSS.escape( cssScope );

		this.cssEditorInstance.on( 'change', editor => {
			// eslint-disable-next-line sonarjs/super-linear-regex -- regex kept as-is, not refactored
			const value = editor.getValue().replace( /<[^>]*>/g, '' ).trim();
			this.getInlineStyleElement().textContent = `.${ sanitizedCssScope } { ${ value } }`;
		} );
	}

	/**
	 * Initializes the color picker dependent updater components.
	 * Retrieves the components and elements, and adds them to the elements array.
	 * Adds an action hook for the frm_style_options_color_change event.
	 */
	initColorPickerDependentUpdaterComponents() {
		const components = document.querySelectorAll( '.frm-style-dependent-updater-component.frm-colorpicker' );
		const elements = [];

		components.forEach( component => {
			const element = component.querySelector( 'input.hex' );
			const id = element !== undefined ? element.getAttribute( 'id' ) : null;

			if ( null !== id ) {
				elements.push( {
					id,
					dependentUpdaterClass: new frmStyleDependentUpdaterComponent( component, 'colorpicker' )
				} );
			}
		} );

		wp.hooks.addAction( 'frm_style_options_color_change', 'formidable', ( { event, value } ) => {
			const id = event.target.getAttribute( 'id' );

			elements.forEach( element => {
				if ( element.id === id ) {
					element.dependentUpdaterClass.updateAllDependentElements( value );
				}
			} );
		} );
	}

	/**
	 * Initializes the hover functionality for the style options.
	 * Creates a hover element and appends it to the settingsWrapper.
	 * Adds event listeners for mouseover and click events.
	 */
	initHover() {
		const settingsWrapper = document.querySelector( '.frm-right-panel .styling_settings .accordion-container' );
		if ( ! settingsWrapper ) {
			return;
		}
		const hoverElement = document.createElement( 'div' );
		hoverElement.classList.add( 'frm_hidden' );
		hoverElement.classList.add( 'frm-style-settings-hover' );
		settingsWrapper.append( hoverElement );

		const styleOptionsMenu = settingsWrapper.querySelector( ':scope > ul' );

		styleOptionsMenu.querySelectorAll( ':scope > li' ).forEach( item => {
			item.querySelector( 'h3' ).addEventListener( 'mouseover', event => {
				hoverElement.style.transform = `translateY(${ event.target.closest( 'li' ).offsetTop }px)`;
				hoverElement.classList.add( 'frm-animating' );
				hoverElement.classList.remove( 'frm_hidden' );
				setTimeout( () => {
					hoverElement.classList.remove( 'frm-animating' );
				}, 250 );
			} );
		} );

		const accordionitems = document.querySelectorAll( '#frm_style_sidebar .accordion-section h3' );
		accordionitems.forEach( item => {
			item.addEventListener( 'click', () => {
				hoverElement.classList.add( 'frm_hidden' );
			} );
		} );
	}

	/**
	 * Sets up the tooltip on a copy control, and returns a function that confirms a copy in it.
	 *
	 * These are the same Bootstrap tooltips the rest of the admin uses. They render against the
	 * body, so the sidebar can neither clip them nor paint over them, which a tooltip built out
	 * of a pseudo element on the control cannot avoid.
	 *
	 * @param {HTMLElement} element The copy control.
	 * @return {Function} Call it to confirm a copy on that control.
	 */
	initCopyTooltip( element ) {
		const copiedTitle = element?.dataset.frmCopiedTip || '';
		const announce = text => {
			this.copyStatus.textContent = text;
		};

		if ( ! element ) {
			return () => announce( copiedTitle );
		}

		// Read this before Bootstrap moves it to data-bs-original-title.
		const defaultTitle = element.getAttribute( 'title' );
		const options = { container: 'body', placement: 'top', trigger: 'hover focus' };
		let tooltip = null;
		let showingCopied = false;

		// window.bootstrap comes from formidable_admin, which loads after this script.
		const createTooltip = () => {
			if ( window.bootstrap ) {
				tooltip = new window.bootstrap.Tooltip( element, options );
			}
		};
		if ( 'loading' === document.readyState ) {
			document.addEventListener( 'DOMContentLoaded', createTooltip );
		} else {
			createTooltip();
		}

		// Bootstrap 5.0 reads the title when the tooltip is built and has no setContent, so the
		// wording is changed by replacing the instance rather than by updating it in place.
		const retitle = title => {
			tooltip.dispose();
			element.setAttribute( 'title', title );
			tooltip = new window.bootstrap.Tooltip( element, options );
		};

		const reset = () => {
			if ( ! showingCopied ) {
				return;
			}
			showingCopied = false;
			retitle( defaultTitle );
			announce( '' );
		};

		element.addEventListener( 'mouseleave', reset );
		element.addEventListener( 'blur', reset );

		return () => {
			if ( ! tooltip ) {
				announce( copiedTitle );
				return;
			}
			showingCopied = true;
			retitle( copiedTitle );
			tooltip.show();
			announce( copiedTitle );
		};
	}

	/**
	 * Copies text to the clipboard, falling back when the Clipboard API is missing.
	 *
	 * @param {string}      text      The text to copy.
	 * @param {HTMLElement} element   Used to position the fallback input element.
	 * @param {Function}    onSuccess Called once the text is on the clipboard.
	 * @return {void}
	 */
	copyToClipboard( text, element, onSuccess ) {
		if ( ! navigator.clipboard || ! navigator.clipboard.writeText ) {
			if ( true === this.fallbackCopyToClipboard( text, element ) ) {
				onSuccess();
			}
			return;
		}

		navigator.clipboard.writeText( text ).then(
			onSuccess,
			() => {
				if ( true === this.fallbackCopyToClipboard( text, element ) ) {
					onSuccess();
				}
			}
		);
	}

	/**
	 * Toggle the visibility of the custom CSS editor.
	 *
	 * @return {void}
	 */
	toggleVisibilityOfCustomCSSEditor() {
		const toggle = document.getElementById( 'frm_enable_single_style_custom_css' );
		const editor = document.getElementById( 'frm_single_style_custom_css_editor' );
		if ( ! toggle || ! editor ) {
			return;
		}
		toggle.addEventListener( 'change', event => {
			editor.classList.toggle( 'frm_hidden', ! event.target.checked );
		} );
	}

	/**
	 * Copy to clipboard if the Clipboard API is not available.
	 *
	 * @param {string}      couponCode The string being copied to the clipboard.
	 * @param {HTMLElement} copyButton Used to position the temporary input element.
	 * @return {boolean} True if the copy was successful, false otherwise.
	 */
	fallbackCopyToClipboard( couponCode, copyButton ) {
		if ( 'function' !== typeof document.execCommand ) {
			return false;
		}

		let copySuccess;

		const temp = document.createElement( 'input' );
		temp.setAttribute( 'type', 'text' );
		temp.value = couponCode;

		copyButton.parentElement.append( temp );

		temp.focus();
		temp.select();
		temp.setSelectionRange( 0, 99999 );

		// Hide the input so it doesn't show up in the UI.
		temp.style.position = 'absolute';
		temp.style.left = '-9999px';
		temp.style.top = '-9999px';

		try {
			copySuccess = document.execCommand( 'copy' );
		} catch ( error ) {
			copySuccess = false;
		}

		temp.remove();

		return copySuccess;
	}
}

new frmStyleOptions();
