/**
 * Formidable dialog.
 *
 * A drop-in replacement for the jQuery UI dialog widget, so Formidable admin screens no longer
 * load jQuery UI dialog and the button, controlgroup, checkboxradio, resizable, draggable and
 * mouse widgets it pulls in. It registers itself as $.ui.dialog through the jQuery UI widget
 * factory, so every existing caller keeps working unchanged: jQuery( modal ).dialog( options ),
 * .dialog( 'open' | 'close' | 'option' | 'widget' | 'isOpen' | 'moveToTop' | 'destroy' ), the
 * open, close, beforeClose and focus callbacks, and the dialogopen, dialogclose,
 * dialogbeforeclose and dialogfocus events. The markup and classes match jQuery UI, so the
 * existing CSS and selectors such as .ui-dialog, .ui-widget-overlay and .ui-dialog-titlebar
 * still apply.
 *
 * Dragging and resizing are not supported. Every Formidable dialog turns both off, so the
 * draggable and resizable options are accepted and ignored.
 *
 * If the real jQuery UI dialog has already loaded, this file does nothing. If it loads later,
 * it takes over $.ui.dialog for new dialogs, and dialogs created here keep working because the
 * widget factory calls methods on each dialog's own instance.
 *
 * Adapted from jQuery UI Dialog 1.14.2, https://jqueryui.com
 * Copyright OpenJS Foundation and other contributors. Released under the MIT license.
 * https://jquery.org/license
 *
 * @since x.x
 */

/* eslint-disable no-jquery/no-is-empty-object -- This file replaces a jQuery UI widget, so it is written against the same jQuery API. */
( function( $ ) {
	if ( ! $ || ! $.widget || ! $.fn.position || $.ui?.dialog ) {
		return;
	}

	const ESCAPE = 27;
	const TAB = 9;

	// eslint-disable-next-line no-jquery/no-other-utils -- The jQuery UI widget factory is what makes this a drop-in replacement.
	$.widget( 'ui.dialog', {
		version: '1.14.2',

		/**
		 * Marks dialogs created by this file, as opposed to jQuery UI's own dialog. It is on the
		 * prototype because the widget factory copies static properties to a later definition.
		 *
		 * @since x.x
		 */
		isFormidableDialog: true,

		options: {
			appendTo: 'body',
			autoOpen: true,
			buttons: [],
			classes: {
				'ui-dialog': 'ui-corner-all',
				'ui-dialog-titlebar': 'ui-corner-all'
			},
			closeOnEscape: true,
			closeText: 'Close',
			dialogClass: '',
			draggable: false,
			hide: null,
			height: 'auto',
			maxHeight: null,
			maxWidth: null,
			minHeight: 150,
			minWidth: 150,
			modal: false,
			position: {
				my: 'center',
				at: 'center',
				of: window,
				collision: 'fit',

				// Ensure the titlebar is always visible.
				using( pos ) {
					const topOffset = $( this ).css( pos ).offset().top;
					if ( topOffset < 0 ) {
						$( this ).css( 'top', pos.top - topOffset );
					}
				}
			},
			resizable: false,
			show: null,
			title: null,
			uiDialogTitleHeadingLevel: 0,
			width: 300,

			// Callbacks. Dragging and resizing are not supported, so the drag and resize ones
			// are accepted and never called.
			beforeClose: null,
			close: null,
			drag: null,
			dragStart: null,
			dragStop: null,
			focus: null,
			open: null,
			resize: null,
			resizeStart: null,
			resizeStop: null
		},

		sizeRelatedOptions: {
			buttons: true,
			height: true,
			maxHeight: true,
			maxWidth: true,
			minHeight: true,
			minWidth: true,
			width: true
		},

		_create() {
			this.originalCss = {
				display: this.element[ 0 ].style.display,
				width: this.element[ 0 ].style.width,
				minHeight: this.element[ 0 ].style.minHeight,
				maxHeight: this.element[ 0 ].style.maxHeight,
				height: this.element[ 0 ].style.height
			};
			this.originalPosition = {
				parent: this.element.parent(),
				index: this.element.parent().children().index( this.element )
			};
			this.originalTitle = this.element.attr( 'title' );
			if ( null === this.options.title || undefined === this.options.title ) {
				if ( undefined !== this.originalTitle ) {
					this.options.title = this.originalTitle;
				}
			}

			// Dialogs can't be disabled.
			this.options.disabled = false;

			this._createWrapper();

			this.element
				.show()
				.removeAttr( 'title' )
				.appendTo( this.uiDialog );

			this._addClass( 'ui-dialog-content', 'ui-widget-content' );

			this._createTitlebar();
			this._createButtonPane();

			this._isOpen = false;

			this._trackFocus();
		},

		_init() {
			if ( this.options.autoOpen ) {
				this.open();
			}
		},

		_appendTo() {
			const element = this.options.appendTo;
			if ( element && ( element.jquery || element.nodeType ) ) {
				return $( element );
			}
			return this.document.find( element || 'body' ).eq( 0 );
		},

		_destroy() {
			const { originalPosition } = this;

			this._untrackInstance();
			this._destroyOverlay();

			this.element
				.removeUniqueId()
				.css( this.originalCss )
				.detach();

			this.uiDialog.remove();

			if ( this.originalTitle ) {
				this.element.attr( 'title', this.originalTitle );
			}

			const next = originalPosition.parent.children().eq( originalPosition.index );

			// Don't try to place the dialog next to itself.
			if ( next.length && next[ 0 ] !== this.element[ 0 ] ) {
				next.before( this.element );
			} else {
				originalPosition.parent.append( this.element );
			}
		},

		widget() {
			return this.uiDialog;
		},

		disable() {},
		enable() {},

		close( event ) {
			if ( ! this._isOpen || false === this._trigger( 'beforeClose', event ) ) {
				return;
			}

			this._isOpen = false;
			this._focusedElement = null;
			this._destroyOverlay();
			this._untrackInstance();

			if ( ! this.opener.filter( ':focusable' ).trigger( 'focus' ).length ) {
				// Hiding a focused element doesn't trigger blur in WebKit, so blur it here.
				$( this.document[ 0 ].activeElement ).trigger( 'blur' );
			}

			this._hide( this.uiDialog, this.options.hide, () => {
				this._trigger( 'close', event );
			} );
		},

		isOpen() {
			return this._isOpen;
		},

		moveToTop() {
			this._moveToTop();
		},

		_moveToTop( event, silent ) {
			let moved = false;
			const zIndices = this.uiDialog.siblings( '.ui-front:visible' ).map( function() {
				return Number( $( this ).css( 'z-index' ) );
			} ).get();
			const zIndexMax = Math.max( ...zIndices );

			if ( zIndexMax >= Number( this.uiDialog.css( 'z-index' ) ) ) {
				this.uiDialog.css( 'z-index', zIndexMax + 1 );
				moved = true;
			}

			if ( moved && ! silent ) {
				this._trigger( 'focus', event );
			}
			return moved;
		},

		open() {
			if ( this._isOpen ) {
				if ( this._moveToTop() ) {
					this._focusTabbable();
				}
				return;
			}

			this._isOpen = true;
			this.opener = $( this.document[ 0 ].activeElement );

			this._size();
			this._position();
			this._createOverlay();
			this._moveToTop( null, true );

			// Move the overlay to the top with the dialog, but only when opening, so modeless
			// dialogs opened later stack above it.
			if ( this.overlay ) {
				this.overlay.css( 'z-index', this.uiDialog.css( 'z-index' ) - 1 );
			}

			this._show( this.uiDialog, this.options.show, () => {
				this._focusTabbable();
				this._trigger( 'focus' );
			} );

			// Track the dialog as soon as it opens, in case focus moves outside it before
			// anything inside it is focused.
			this._makeFocusTarget();

			this._trigger( 'open' );
		},

		/**
		 * Focuses the first match of: the element focused last time, an [autofocus] element,
		 * a tabbable element in the content, then in the button pane, the close button, and
		 * finally the dialog itself.
		 *
		 * @return {void}
		 */
		_focusTabbable() {
			let hasFocus = this._focusedElement;
			if ( ! hasFocus ) {
				hasFocus = this.element.find( '[autofocus]' );
			}
			if ( ! hasFocus.length ) {
				hasFocus = this.element.find( ':tabbable' );
			}
			if ( ! hasFocus.length ) {
				hasFocus = this.uiDialogButtonPane.find( ':tabbable' );
			}
			if ( ! hasFocus.length ) {
				hasFocus = this.uiDialogTitlebarClose.filter( ':tabbable' );
			}
			if ( ! hasFocus.length ) {
				hasFocus = this.uiDialog;
			}
			hasFocus.eq( 0 ).trigger( 'focus' );
		},

		_restoreTabbableFocus() {
			const [ { activeElement } ] = this.document;
			const [ dialog ] = this.uiDialog;
			const isActive = dialog === activeElement || dialog.contains( activeElement );
			if ( ! isActive ) {
				this._focusTabbable();
			}
		},

		_keepFocus( event ) {
			event.preventDefault();
			this._restoreTabbableFocus();
		},

		_createWrapper() {
			this.uiDialog = $( '<div>' )
				.hide()
				.attr( {
					// Setting tabIndex makes the div focusable.
					tabIndex: -1,
					role: 'dialog',
					'aria-modal': this.options.modal ? 'true' : null
				} )
				.appendTo( this._appendTo() );

			this._addClass( this.uiDialog, 'ui-dialog', 'ui-widget ui-widget-content ui-front' );
			this.uiDialog.addClass( this.options.dialogClass );

			this._on( this.uiDialog, {
				keydown( event ) {
					if ( this.options.closeOnEscape && ! event.isDefaultPrevented() && ESCAPE === event.keyCode ) {
						event.preventDefault();
						this.close( event );
						return;
					}

					// Prevent tabbing out of dialogs.
					if ( TAB !== event.keyCode || event.isDefaultPrevented() ) {
						return;
					}
					const tabbables = this.uiDialog.find( ':tabbable' );
					const first = tabbables.first();
					const last = tabbables.last();

					if ( ( event.target === last[ 0 ] || event.target === this.uiDialog[ 0 ] ) && ! event.shiftKey ) {
						this._delay( () => {
							first.trigger( 'focus' );
						} );
						event.preventDefault();
					} else if ( ( event.target === first[ 0 ] || event.target === this.uiDialog[ 0 ] ) && event.shiftKey ) {
						this._delay( () => {
							last.trigger( 'focus' );
						} );
						event.preventDefault();
					}
				},
				mousedown( event ) {
					if ( this._moveToTop( event ) ) {
						this._focusTabbable();
					}
				}
			} );

			// An existing aria-describedby inside the content means it is already marked up.
			// Otherwise the whole content describes the dialog.
			if ( ! this.element.find( '[aria-describedby]' ).length ) {
				this.uiDialog.attr( {
					'aria-describedby': this.element.uniqueId().attr( 'id' )
				} );
			}
		},

		_createTitlebar() {
			this.uiDialogTitlebar = $( '<div>' );
			this._addClass( this.uiDialogTitlebar, 'ui-dialog-titlebar', 'ui-widget-header ui-helper-clearfix' );
			this._on( this.uiDialogTitlebar, {
				mousedown( event ) {
					// Don't prevent a click on the close button.
					if ( ! $( event.target ).closest( '.ui-dialog-titlebar-close' ).length ) {
						this.uiDialog.trigger( 'focus' );
					}
				}
			} );

			this.uiDialogTitlebarClose = $( '<button type="button"></button>' );

			// Hand the button to $.fn.button when a page has one, as jQuery UI does, so the
			// markup and the dialog's size match it. Otherwise build the markup jQuery UI's
			// button widget would give an icon-only button.
			if ( this._hasButtonPlugin() ) {
				this.uiDialogTitlebarClose.button( {
					label: $( '<a>' ).text( this.options.closeText ).html(),
					icon: 'ui-icon-closethick',
					showLabel: false
				} );
			} else {
				this.uiDialogTitlebarClose
					.addClass( 'ui-button ui-corner-all ui-widget ui-button-icon-only' )
					.attr( 'title', String( this.options.closeText ) );
				this._closeText();
			}

			this.uiDialogTitlebarClose.appendTo( this.uiDialogTitlebar );

			this._addClass( this.uiDialogTitlebarClose, 'ui-dialog-titlebar-close' );
			this._on( this.uiDialogTitlebarClose, {
				click( event ) {
					event.preventDefault();
					this.close( event );
				}
			} );

			const headingLevel = this.options.uiDialogTitleHeadingLevel;
			const titleTag = Number.isInteger( headingLevel ) && headingLevel > 0 && headingLevel <= 6 ? `h${ headingLevel }` : 'span';
			const uiDialogTitle = $( `<${ titleTag }>` ).uniqueId().prependTo( this.uiDialogTitlebar );
			this._addClass( uiDialogTitle, 'ui-dialog-title' );
			this._title( uiDialogTitle );

			this.uiDialogTitlebar.prependTo( this.uiDialog );

			this.uiDialog.attr( {
				'aria-labelledby': uiDialogTitle.attr( 'id' )
			} );
		},

		/**
		 * Whether the page has a $.fn.button plugin, jQuery UI's or another one such as Bootstrap's.
		 *
		 * @return {boolean} True when $.fn.button exists.
		 */
		_hasButtonPlugin() {
			return 'function' === typeof $.fn.button;
		},

		/**
		 * Labels the close button with the closeText option, as an icon followed by hidden text.
		 * Like jQuery UI, the tooltip keeps the text the dialog was created with.
		 *
		 * @return {void}
		 */
		_closeText() {
			const closeText = String( this.options.closeText );

			if ( this._hasButtonPlugin() ) {
				this.uiDialogTitlebarClose.button( {
					label: $( '<a>' ).text( closeText ).html()
				} );
				return;
			}

			this.uiDialogTitlebarClose
				.empty()
				.append(
					$( '<span>' ).addClass( 'ui-button-icon ui-icon ui-icon-closethick' ),
					$( '<span>' ).addClass( 'ui-button-icon-space' ).text( ' ' ),
					this.document[ 0 ].createTextNode( closeText )
				);
		},

		_title( title ) {
			if ( this.options.title ) {
				title.text( this.options.title );
			} else {
				title.html( '&#160;' );
			}
		},

		_createButtonPane() {
			this.uiDialogButtonPane = $( '<div>' );
			this._addClass( this.uiDialogButtonPane, 'ui-dialog-buttonpane', 'ui-widget-content ui-helper-clearfix' );

			this.uiButtonSet = $( '<div>' ).appendTo( this.uiDialogButtonPane );
			this._addClass( this.uiButtonSet, 'ui-dialog-buttonset' );

			this._createButtons();
		},

		/**
		 * Adds the buttons option as plain buttons. Both jQuery UI forms are accepted: an object
		 * of label: click handler, or an array of objects with text, click and other attributes.
		 *
		 * @return {void}
		 */
		_createButtons() {
			const { buttons } = this.options;

			// If we already have a button pane, remove it.
			this.uiDialogButtonPane.remove();
			this.uiButtonSet.empty();

			if ( ! buttons || $.isEmptyObject( buttons ) || ( Array.isArray( buttons ) && ! buttons.length ) ) {
				this._removeClass( this.uiDialog, 'ui-dialog-buttons' );
				return;
			}

			$.each( buttons, ( name, props ) => {
				const buttonProps = 'function' === typeof props ? { click: props, text: name } : props;
				const attributes = { type: 'button', ...buttonProps };
				const { click, text } = attributes;

				// Options that belong to the jQuery UI button widget, not to the element.
				[ 'click', 'text', 'icon', 'iconPosition', 'showLabel', 'icons' ].forEach( key => delete attributes[ key ] );

				$( '<button></button>' )
					.attr( attributes )
					.addClass( 'ui-button ui-corner-all ui-widget' )
					.text( 'string' === typeof text ? text : name )
					.appendTo( this.uiButtonSet )
					.on( 'click', ( ...args ) => {
						if ( 'function' === typeof click ) {
							click.apply( this.element[ 0 ], args );
						}
					} );
			} );
			this._addClass( this.uiDialog, 'ui-dialog-buttons' );
			this.uiDialogButtonPane.appendTo( this.uiDialog );
		},

		_trackFocus() {
			this._on( this.widget(), {
				focusin( event ) {
					this._makeFocusTarget();
					this._focusedElement = $( event.target );
				}
			} );
		},

		_makeFocusTarget() {
			this._untrackInstance();
			this._trackingInstances().unshift( this );
		},

		_untrackInstance() {
			const instances = this._trackingInstances();
			const index = instances.indexOf( this );
			if ( -1 !== index ) {
				instances.splice( index, 1 );
			}
		},

		_trackingInstances() {
			let instances = this.document.data( 'ui-dialog-instances' );
			if ( ! instances ) {
				instances = [];
				this.document.data( 'ui-dialog-instances', instances );
			}
			return instances;
		},

		_position() {
			// Show the dialog to get the actual offset in the position plugin.
			const isVisible = this.uiDialog.is( ':visible' );
			if ( ! isVisible ) {
				this.uiDialog.show();
			}
			this.uiDialog.position( this.options.position );
			if ( ! isVisible ) {
				this.uiDialog.hide();
			}
		},

		_setOptions( options ) {
			let resize = false;

			$.each( options, ( key, value ) => {
				this._setOption( key, value );
				if ( key in this.sizeRelatedOptions ) {
					resize = true;
				}
			} );

			if ( resize ) {
				this._size();
				this._position();
			}
		},

		_setOption( key, value ) {
			if ( 'disabled' === key ) {
				return;
			}

			if ( 'dialogClass' === key ) {
				this.uiDialog.removeClass( this.options.dialogClass ).addClass( value );
			}

			this._super( key, value );

			if ( 'appendTo' === key ) {
				this.uiDialog.appendTo( this._appendTo() );
			}

			if ( 'buttons' === key ) {
				this._createButtons();
			}

			if ( 'closeText' === key ) {
				this._closeText();
			}

			if ( 'position' === key ) {
				this._position();
			}

			if ( 'title' === key ) {
				this._title( this.uiDialogTitlebar.find( '.ui-dialog-title' ) );
			}

			if ( 'modal' === key ) {
				this.uiDialog.attr( 'aria-modal', value ? 'true' : null );
			}
		},

		_size() {
			const { options } = this;

			// Reset content sizing.
			this.element.show().css( {
				width: 'auto',
				minHeight: 0,
				maxHeight: 'none',
				height: 0
			} );

			if ( options.minWidth > options.width ) {
				options.width = options.minWidth;
			}

			// Measure the height of everything except the content.
			const nonContentHeight = this.uiDialog.css( {
				height: 'auto',
				width: options.width
			} ).outerHeight();
			const minContentHeight = Math.max( 0, options.minHeight - nonContentHeight );
			const maxContentHeight = 'number' === typeof options.maxHeight ? Math.max( 0, options.maxHeight - nonContentHeight ) : 'none';

			if ( 'auto' === options.height ) {
				this.element.css( {
					minHeight: minContentHeight,
					maxHeight: maxContentHeight,
					height: 'auto'
				} );
			} else {
				this.element.height( Math.max( 0, options.height - nonContentHeight ) );
			}
		},

		_allowInteraction( event ) {
			if ( $( event.target ).closest( '.ui-dialog' ).length ) {
				return true;
			}

			return Boolean( $( event.target ).closest( '.ui-datepicker' ).length );
		},

		_createOverlay() {
			if ( ! this.options.modal ) {
				return;
			}

			// Ignore focus changes caused by the event that is opening the dialog.
			let isOpening = true;
			this._delay( () => {
				isOpening = false;
			} );

			if ( ! this.document.data( 'ui-dialog-overlays' ) ) {
				// Keep focus inside the topmost modal dialog. This handler is shared by every
				// open modal dialog, so it is not added with _on().
				this.document.on( 'focusin.ui-dialog', event => {
					if ( isOpening ) {
						return;
					}

					const [ instance ] = this._trackingInstances();
					if ( instance && ! instance._allowInteraction( event ) ) {
						event.preventDefault();
						instance._focusTabbable();
					}
				} );
			}

			this.overlay = $( '<div>' ).appendTo( this._appendTo() );
			this._addClass( this.overlay, null, 'ui-widget-overlay ui-front' );
			this._on( this.overlay, {
				mousedown: '_keepFocus'
			} );
			this.document.data( 'ui-dialog-overlays', ( this.document.data( 'ui-dialog-overlays' ) || 0 ) + 1 );
		},

		_destroyOverlay() {
			if ( ! this.options.modal || ! this.overlay ) {
				return;
			}

			const overlays = this.document.data( 'ui-dialog-overlays' ) - 1;
			if ( ! overlays ) {
				this.document.off( 'focusin.ui-dialog' );
				this.document.removeData( 'ui-dialog-overlays' );
			} else {
				this.document.data( 'ui-dialog-overlays', overlays );
			}

			this.overlay.remove();
			this.overlay = null;
		}
	} );
}( window.jQuery ) );
