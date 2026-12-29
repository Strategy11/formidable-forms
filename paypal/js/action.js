( function() {
	const actions = document.getElementById( 'frm_notification_settings' );
	if ( ! actions ) {
		return;
	}

	jQuery( actions ).on( 'change', 'select[name*="[post_content][paypal_layout]"]', onLayoutChange );
	jQuery( actions ).on( 'change', 'select.frm_trans_type', onPaymentTypeChange );

	function onLayoutChange() {
		const settings = this.closest( '.frm_form_action_settings' );
		if ( settings ) {
			toggleButtonSettings( settings );
		}
	}

	function onPaymentTypeChange() {
		const settings = this.closest( '.frm_form_action_settings' );
		if ( ! settings ) {
			return;
		}

		const layoutSetting = settings.querySelector( '.frm_paypal_layout_setting' );
		if ( layoutSetting ) {
			layoutSetting.classList.toggle( 'frm_hidden', 'recurring' === this.value );
		}

		toggleButtonSettings( settings );
	}

	/**
	 * Hide the PayPal button settings only when no PayPal buttons will render.
	 *
	 * Subscriptions always render PayPal buttons, so a saved Card only layout
	 * does not hide the button settings for a recurring payment. Nothing changes
	 * while another gateway is selected.
	 *
	 * @since 7.2
	 *
	 * @param {HTMLElement} settings The form action settings container.
	 * @return {void}
	 */
	function toggleButtonSettings( settings ) {
		const buttonSettings = settings.querySelector( '.frm_paypal_button_settings' );
		if ( ! buttonSettings || ! settings.querySelector( 'input[name*="[post_content][gateway]"][value="paypal"]:checked' ) ) {
			return;
		}

		const layout = settings.querySelector( 'select[name*="[post_content][paypal_layout]"]' );
		const type = settings.querySelector( 'select.frm_trans_type' );
		const isCardOnly = layout && 'card_only' === layout.value;
		const isRecurring = type && 'recurring' === type.value;

		buttonSettings.classList.toggle( 'frm_hidden', Boolean( isCardOnly && ! isRecurring ) );
	}
}() );
