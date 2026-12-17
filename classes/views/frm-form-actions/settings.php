<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$single_action_attrs = array(
	'href'  => 'javascript:void(0)',
	'role'  => 'button',
	'class' => 'frm_single_action frm_inactive_action frm_show_upgrade button frm-button-secondary frm-button-sm frm-with-icon frm-ml-auto-force',
);
?>
<p class="howto">
	<?php esc_html_e( 'Add form actions to your form to perform tasks when an entry is created, updated, imported, and more.', 'formidable' ); ?>
</p>

<div id="frm_email_addon_menu" class="frm-mt-md">
	<div class="frm-h-stack frm-mb-lg">
		<div class="frm-style-tabs-wrapper" data-filter-target="#frm_notification_settings">
			<div class="frm-tabs-delimiter"><span class="frm-tabs-active-underline"></span></div>
			<div class="frm-tabs-navs">
				<ul class="frm-h-stack-xs frm-children-px-sm" aria-label="<?php esc_attr_e( 'Action categories', 'formidable' ); ?>">
					<li class="frm-active" data-filter="my_actions"><?php esc_html_e( 'My Actions', 'formidable' ); ?></li>
					<li data-filter="all"><?php esc_html_e( 'All Actions', 'formidable' ); ?></li>
				</ul>
			</div>
		</div>

		<?php
		FrmAppHelper::show_search_box(
			array(
				'input_id'    => 'actions',
				'placeholder' => __( 'Search Actions', 'formidable' ),
				'tosearch'    => 'frm-action',
				'class'       => 'frm-ml-auto-force',
			)
		);
		?>
	</div>

	<div id="frm-actions-filter-content" class="frm_hidden" data-group="all" data-active-filter="all">
		<?php
		foreach ( $groups as $group_key => $group ) {
			// Handle my_actions group with sections
			if ( 'my_actions' === $group_key && isset( $group['sections'] ) ) {
				?>
				<div data-group="catalog-sections">
					<?php
					foreach ( $group['sections'] as $section_key => $section ) {
						// Skip section if it has no actions
						if ( empty( $section['actions'] ) ) {
							continue;
						}
						?>
						<div data-section="<?php echo esc_attr( $section_key ); ?>">
							<?php if ( ! empty( $section['name'] ) ) { ?>
								<h3 class="frm-group-heading"><?php echo esc_html( $section['name'] ); ?></h3>
							<?php } ?>

							<?php
							if ( ! isset( $section['actions'] ) ) {
								$section['actions'] = array();
							}

							$icon_atts = isset( $group['color'] ) ? array( 'style' => '--primary-700:' . $group['color'] ) : array();
							?>
							<ul class="frm_actions_list frm-list-grid-layout frm-m-0">
								<?php
								foreach ( $action_controls as $action_control ) {
									if ( ! in_array( $action_control->id_base, $section['actions'], true ) ) {
										continue;
									}

									FrmFormActionsController::show_action_icon_link( $action_control, $allowed );
								}

								// Build array of installed action IDs to skip in second loop
								$installed_action_ids = array_column( $action_controls, 'id_base' );

								foreach ( $section['actions'] as $action ) {
									// Skip if action is already installed (shown in first loop)
									if ( in_array( $action, $installed_action_ids, true ) ) {
										continue;
									}

									$icon_atts = array();

									if ( isset( $group['color'] ) ) {
										$icon_atts = array(
											'style' => '--primary-700:' . $group['color'],
										);
									}

									$action_icon = $group['icon'] ?? 'frmfont frm_plus_icon';

									$single_action_attrs['data-upgrade'] = sprintf(
										/* translators: %s: Name of form action */
										__( '%s form actions', 'formidable' ),
										$action
									);
									$single_action_attrs['data-medium']     = 'settings-' . $action;
									$single_action_attrs['data-actiontype'] = $action;
									/* translators: %s: Form action name. */
									$single_action_attrs['aria-label'] = sprintf( __( 'Upgrade to use %s', 'formidable' ), $action );

									// Set limit for payment actions only if not installed
									if ( in_array( $action, array( 'paypal', 'stripe', 'square' ), true ) ) {
										// Check if this action is already installed
										$action_is_installed = false;

										foreach ( $action_controls as $action_control ) {
											if ( $action_control->id_base === $action ) {
												$action_is_installed = true;
												break;
											}
										}

										// Only set limit if action is not installed
										if ( ! $action_is_installed ) {
											$single_action_attrs['data-limit'] = 1;
										}
									}
									?>
										<li class="frm-card-item frm-card-item--outlined frm-action frm-not-installed frm-action-locked frm-group-<?php echo esc_attr( $group_key ); ?>">
											<div class="frm-h-stack-xs frm-w-full">
												<span class="frm-border-icon">
													<?php FrmAppHelper::icon_by_class( $action_icon, $icon_atts ); ?>
												</span>

												<div class="frm-flex-col frm-min-w-0">
													<h3 class="frm-h-stack-xs frm-text-md frm-capitalize">
														<?php FrmAppHelper::icon_by_class( 'frmfont frm_lock_icon frm_svg15', array( 'aria-label' => __( 'Lock icon', 'formidable' ) ) ); ?>
														<span class="frm-font-medium frm-truncate"><?php echo esc_html( $action ); ?></span>
														<?php
														if ( ! empty( $section['new_actions'] ) && in_array( $action, $section['new_actions'], true ) ) {
															FrmAppHelper::show_pill_text();
														}
														?>
													</h3>
												</div>

												<a <?php FrmAppHelper::array_to_html_params( $single_action_attrs, true ); ?>>
													<span><?php esc_html_e( 'Upgrade', 'formidable' ); ?></span>
												</a>
											</div>
										</li>
									<?php
								}//end foreach
								?>
							</ul>
						</div>
						<?php
					}//end foreach
					?>
				</div>
				<?php
				continue;
			}//end if

			if ( empty( $group['actions'] ) ) {
				continue;
			}
			?>
			<div data-group="<?php echo esc_attr( $group_key ); ?>">
				<?php if ( ! empty( $group['name'] ) ) { ?>
					<h3 class="frm-group-heading"><?php echo esc_html( $group['name'] ); ?></h3>
				<?php } ?>

				<?php
				$icon_atts = isset( $group['color'] ) ? array( 'style' => '--primary-700:' . $group['color'] ) : array();
				?>
				<ul class="frm_actions_list frm-list-grid-layout frm-m-0">
					<?php
					foreach ( $action_controls as $action_control ) {
						if ( ! in_array( $action_control->id_base, $group['actions'], true ) ) {
							continue;
						}

						FrmFormActionsController::show_action_icon_link( $action_control, $allowed );
					}

					// Build array of installed action IDs to skip in second loop
					$installed_action_ids = array_column( $action_controls, 'id_base' );

					foreach ( $group['actions'] as $action ) {
						// Skip if action is already installed (shown in first loop)
						if ( in_array( $action, $installed_action_ids, true ) ) {
							continue;
						}

						$icon_atts = array();

						if ( isset( $group['color'] ) ) {
							$icon_atts = array(
								'style' => '--primary-700:' . $group['color'],
							);
						}

						$action_icon = $group['icon'] ?? 'frmfont frm_plus_icon';

						$single_action_attrs['data-upgrade'] = sprintf(
							/* translators: %s: Name of form action */
							__( '%s form actions', 'formidable' ),
							$action
						);
						$single_action_attrs['data-medium']     = 'settings-' . $action;
						$single_action_attrs['data-actiontype'] = $action;
						/* translators: %s: Form action name. */
						$single_action_attrs['aria-label'] = sprintf( __( 'Upgrade to use %s', 'formidable' ), $action );

						// Set limit for payment actions only if not installed
						if ( in_array( $action, array( 'paypal', 'stripe', 'square' ), true ) ) {
							// Check if this action is already installed
							$action_is_installed = false;

							foreach ( $action_controls as $action_control ) {
								if ( $action_control->id_base === $action ) {
									$action_is_installed = true;
									break;
								}
							}

							// Only set limit if action is not installed
							if ( ! $action_is_installed ) {
								$single_action_attrs['data-limit'] = 1;
							}
						}
						?>
							<li class="frm-card-item frm-card-item--outlined frm-action frm-not-installed frm-action-locked frm-group-<?php echo esc_attr( $group_key ); ?>">
								<div class="frm-h-stack-xs frm-w-full">
									<span class="frm-border-icon">
										<?php FrmAppHelper::icon_by_class( $action_icon, $icon_atts ); ?>
									</span>

									<div class="frm-flex-col frm-min-w-0">
										<h3 class="frm-h-stack-xs frm-text-md frm-capitalize">
											<?php FrmAppHelper::icon_by_class( 'frmfont frm_lock_icon frm_svg15', array( 'aria-label' => __( 'Lock icon', 'formidable' ) ) ); ?>
											<span class="frm-font-medium frm-truncate"><?php echo esc_html( $action ); ?></span>
											<?php
											if ( ! empty( $group['new_actions'] ) && in_array( $action, $group['new_actions'], true ) ) {
												FrmAppHelper::show_pill_text();
											}
											?>
										</h3>
									</div>

									<a <?php FrmAppHelper::array_to_html_params( $single_action_attrs, true ); ?>>
										<span><?php esc_html_e( 'Upgrade', 'formidable' ); ?></span>
									</a>
								</div>
							</li>
						<?php
					}//end foreach
					?>
				</ul>
			</div>
		<?php
		}//end foreach
		?>

		<p id="frm-actions-no-results" role="status" class="frm_hidden frm-mt-0">
			<?php esc_html_e( 'No actions found. Try a different search term.', 'formidable' ); ?>
		</p>
	</div>
</div>

<div data-group="my_actions">
	<div id="frm-current-form-actions">
		<?php FrmFormActionsController::list_actions( $form, $values ); ?>
	</div>
	<button type="button" class="frm-add-action-row js-frm-browse-actions">
		<?php FrmAppHelper::icon_by_class( 'frmfont frm_plus_icon', array( 'aria-hidden' => 'true' ) ); ?>
		<?php esc_html_e( 'Add Action', 'formidable' ); ?>
	</button>
	<?php if ( $show_payment_setup ) { ?>
		<section class="frm-payment-setup frm-mt-md" aria-labelledby="frm-payment-setup-heading">
			<h3 id="frm-payment-setup-heading"><?php esc_html_e( 'Accept payments with your forms', 'formidable' ); ?></h3>
			<p><?php esc_html_e( 'Choose a gateway to connect with Formidable Lite. Setup opens in a new tab.', 'formidable' ); ?></p>
			<div class="frm-payment-setup-links">
				<?php
				$gateways = array(
					'stripe' => 'Stripe',
					'square' => 'Square',
					'paypal' => 'PayPal Commerce',
				);
				foreach ( $gateways as $gateway => $gateway_name ) {
					?>
					<a class="frm-card-item frm-card-item--outlined frm-payment-gateway-link" href="<?php echo esc_url( admin_url( 'admin.php?page=formidable-settings&t=' . $gateway . '_settings' ) ); ?>" target="_blank" rel="noopener">
						<?php FrmAppHelper::icon_by_class( 'frmfont frm_' . $gateway . '_icon frm-payment-gateway-logo' ); ?>
						<?php echo esc_html( $gateway_name ); ?>
						<?php FrmAppHelper::icon_by_class( 'frmfont frm_arrow_right_icon frm-payment-gateway-arrow' ); ?>
					</a>
				<?php } ?>
			</div>
		</section>
	<?php
	}//end if
 ?>
</div>

<?php
FrmTipsHelper::pro_tip( 'get_form_action_tip', 'p' );
