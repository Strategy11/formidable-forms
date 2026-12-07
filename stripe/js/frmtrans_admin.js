( function() {
	function toggleSub() {
		const val = this.value;
		const show = val === 'recurring';
		slideOpts( this, show, '.frm_trans_sub_opts' );
		toggleOpts( this, ! show, '.frm_gateway_no_recur' );

		if ( ! show ) {
			hideOtherGatewayRows( jQuery( this ).closest( '.frm_form_action_settings' ) );
		}

		// Hiding the selected gateway would leave the tablist without a Tab stop.
		const tablist = this.closest( '.frm_form_action_settings' ).querySelector( '.frm-long-icon-buttons[role="tablist"]' );
		if ( tablist ) {
			frmAdminBuild.syncTablistState( tablist );
		}
	}

	function slideOpts( opt, show, c ) {
		const opts = jQuery( opt ).closest( '.frm_form_action_settings' ).find( c );
		if ( show ) {
			opts.slideDown( 'fast' );
		} else {
			opts.slideUp( 'fast' );
		}
	}

	function toggleOpts( opt, show, c ) {
		const opts = jQuery( opt ).closest( '.frm_form_action_settings' ).find( c );
		if ( show ) {
			opts.css( 'display', '' );
			opts.removeClass( 'frm_hidden' );
		} else {
			opts.css( 'display', 'none' );
			opts.addClass( 'frm_hidden' );
		}
	}

	function hideOtherGatewayRows( settings ) {
		const selected = settings.find( 'input[name$="[gateway]"]:checked' ).val();

		settings.find( '.frm_gateway_no_recur' ).each(
			( i, row ) => {
				if ( /\bshow_(stripe|square|paypal)\b/.test( row.className ) && ! row.classList.contains( `show_${ selected }` ) ) {
					row.style.display = 'none';
				}
			}
		);
	}

	function toggleGateway() {
		const gateway = this.value;
		const { checked } = this;

		toggleOpts( this, checked, `.show_${ gateway }` );

		const gateways = [ 'stripe', 'square', 'paypal' ];
		const toggleOff = gateways.filter( g => g !== gateway );

		const settings = jQuery( this ).closest( '.frm_form_action_settings' );
		const showClass = `show_${ settings.find( '.frm_gateway_opt input:checked' ).attr( 'value' ) }`;

		toggleOff.forEach(
			function( gateway ) {
				const gatewaySettings = settings.get( 0 ).querySelectorAll( `.show_${ gateway }` );
				gatewaySettings.forEach(
					setting => {
						if ( ! setting.classList.contains( showClass ) ) {
							setting.style.display = 'none';
						}
					}
				);
			}
		);

		frmAdminBuild.syncTablistState( this.closest( '[role="tablist"]' ) );

		wp.hooks.doAction( 'frm_trans_toggled_gateway', { gateway, checked, settings } );

		document.querySelectorAll( '.frm-billing-section-heading' ).forEach( function( el ) {
			el.textContent = gateway === 'paypal' ? el.dataset.billingLabel : el.dataset.customerLabel;
		} );
	}

	function initGatewayTablists( container ) {
		container.querySelectorAll( '.frm-long-icon-buttons[role="tablist"]' ).forEach(
			tablist => {
				if ( ! tablist.dataset.frmKeyboard ) {
					tablist.dataset.frmKeyboard = '1';
					frmAdminBuild.initTablistKeyboard( tablist );
				}
			}
		);
	}

	function frmTransLiteAdminJS() {
		return {
			init() {
				const actions = document.getElementById( 'frm_notification_settings' );
				if ( actions ) {
					initGatewayTablists( actions );
					wp.hooks.addAction( 'frm_filled_form_action', 'frmtrans', inside => initGatewayTablists( inside[ 0 ] ) );
					wp.hooks.addAction( 'frm_added_form_action', 'frmtrans', newAction => initGatewayTablists( newAction ) );
					jQuery( actions ).on( 'change', '.frm_trans_type', toggleSub );

					document.addEventListener(
						'change',
						function( event ) {
							if ( ! event.target || ! event.target.checked || 'radio' !== event.target.type ) {
								return;
							}

							if ( event.target.closest( '.frm-long-icon-buttons' ) && event.target.closest( '.frm_form_action_settings' ) ) {
								toggleGateway.call( event.target );
							}
						}
					);
				}

				document.querySelectorAll( '.frm_trans_ajax_link' ).forEach(
					link => link.addEventListener(
						'click',
						function( event ) {
							runAjaxLink.bind( link )( event );
						}
					)
				);
			}
		};
	}

	function runAjaxLink( e ) {
		e.preventDefault();

		const $link = jQuery( this );
		const handleConfirmedClick = e => {
			e.preventDefault();

			const href = $link.attr( 'href' );
			const loadingImage = document.createElement( 'span' );
			loadingImage.className = 'frm-loading-img';

			// The status region is in the page before the result arrives so screen readers announce the result.
			const statusRegion = document.createElement( 'span' );
			statusRegion.setAttribute( 'role', 'status' );
			statusRegion.append( loadingImage );

			$link.replaceWith( statusRegion );
			jQuery.ajax( {
				type: 'GET',
				url: href,
				data: {
					nonce: frm_trans_vars.nonce
				},
				success( html ) {
					jQuery( statusRegion ).html( html );

					const status = document.querySelector( '.frm-payment-status' );
					if ( status && href.includes( 'action=frm_trans_refund' ) && html.includes( 'frm_updated_message' ) ) {
						status.textContent = frm_trans_vars.refunded;
					}
				}
			} );
		};

		if ( ! e.currentTarget.dataset.frmverify ) {
			handleConfirmedClick( e );
			return;
		}

		jQuery( '#frm-confirmed-click' ).one( 'click', handleConfirmedClick );

		// Prevent handleConfirmedClick from triggering when the current modal is closed so that it won't be run by other elements.
		const unbindHandleConfirmedClick = e => {
			if ( e.target.matches( '.ui-widget-overlay, .dismiss' ) ) {
				jQuery( '#frm-confirmed-click' ).off( 'click', handleConfirmedClick );
				document.removeEventListener( 'click', unbindHandleConfirmedClick );
			}
		};

		document.addEventListener( 'click', unbindHandleConfirmedClick );
		return false;
	}

	jQuery( document ).ready( frmTransLiteAdminJS().init );
}() );
