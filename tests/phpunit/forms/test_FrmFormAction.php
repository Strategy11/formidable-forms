<?php

/**
 * @group forms
 *
 * @covers FrmFormAction
 */
#[\PHPUnit\Framework\Attributes\Group( 'forms' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmFormAction::class )]
class test_FrmFormAction extends FrmUnitTest {

	public function test_update_callback() {
		$form_id               = $this->factory->form->create();
		$id_base               = 'email';
		$option_name           = 'frm_' . $id_base . '_action';
		$number                = -1;
		$new_post_id           = $this->factory->post->create(
			array(
				'post_type'    => FrmFormActionsController::$action_post_type,
				'menu_order'   => $form_id,
				'post_excerpt' => $id_base,
				'post_status'  => 'publish',
			)
		);
		$_POST[ $option_name ] = array(
			$number => array(
				'ID'          => $new_post_id,
				'post_status' => 'publish',
			),
		);
		$action                = new FrmFormAction( $id_base, 'Email' );
		$action_ids            = $action->update_callback( $form_id );

		$this->assertIsArray( $action_ids );
		$this->assertSame( array( $new_post_id ), $action_ids );
		$this->assertTrue( $action->updated );
	}

	public function test_update_callback_skips_query_when_nothing_posted() {
		$form_id = $this->factory->form->create();
		$action  = new FrmFormAction( 'email', 'Email' );
		unset( $_POST['frm_email_action'] );

		// Make sure a cached result cannot hide the query.
		FrmDb::cache_delete_group( 'frm_actions' );
		$queries = did_action( 'pre_get_posts' );

		$this->assertNull( $action->update_callback( $form_id ), 'Nothing should be saved when no settings are posted for the action type.' );
		$this->assertSame( 0, did_action( 'pre_get_posts' ) - $queries, 'Saved actions should not be queried when no settings are posted for the action type.' );
	}
}
