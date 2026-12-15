<?php

/**
 * @group spam
 */
class test_FrmSpamCheckDenylistWholeInEmails extends FrmUnitTest {

	private $form_id;

	private $text_field_id;

	private $email_field_id;

	public function setUp(): void {
		parent::setUp();

		$this->form_id = $this->factory->form->create(
			array(
				'form_key' => 'test_form_spam_whole_in_emails',
			)
		);

		$fields              = FrmField::getAll( array( 'form_id' => $this->form_id ) );
		$this->text_field_id = (int) $fields[0]->id;

		$this->email_field_id = $this->factory->field->create(
			array(
				'type'    => 'email',
				'form_id' => $this->form_id,
			)
		);
	}

	/**
	 * Runs one denylist word against a submission with the given email and text values.
	 *
	 * @param string $word            The denylist word.
	 * @param string $email           The email field value.
	 * @param string $text            The text field value.
	 * @param bool   $whole_in_emails Whether the denylist matches whole words in email addresses.
	 *
	 * @return bool
	 */
	private function check_word_with( $word, $email, $text = 'a clean message', $whole_in_emails = true ) {
		$spam_check = new FrmSpamCheckDenylist(
			array(
				'form_id'   => $this->form_id,
				'item_meta' => array(
					$this->email_field_id => $email,
					$this->text_field_id  => $text,
				),
			)
		);

		$denylist = array(
			'words'           => array( $word ),
			'whole_in_emails' => $whole_in_emails,
		);

		$this->set_private_property( $spam_check, 'denylist', array( $denylist ) );
		return $this->run_private_method( array( $spam_check, 'check_values' ) );
	}

	/**
	 * A word that runs on into the letters of an email address does not flag it,
	 * but the same word in any other value still does.
	 */
	public function test_whole_in_emails_skips_words_inside_an_address() {
		$this->assertFalse( $this->check_word_with( 'ugg', 'hugg@example.com' ) );
		$this->assertFalse( $this->check_word_with( 'informatik', 'max@schmidtinformatik.de' ) );

		// The word is whole when the address separates it with punctuation.
		$this->assertTrue( $this->check_word_with( 'ugg', 'ugg@example.com' ) );
		$this->assertTrue( $this->check_word_with( 'informatik', 'max@it-informatik.de' ) );

		// Outside an email address a line is still matched anywhere, as WordPress does.
		$this->assertTrue( $this->check_word_with( 'ugg', 'hugg@example.com', 'cheap uggboots' ) );
		$this->assertTrue( $this->check_word_with( 'ambien', 'jane@example.com', 'Auditoria medioambiental' ) );

		// A denylist without the option still matches inside the address.
		$this->assertTrue( $this->check_word_with( 'ugg', 'hugg@example.com', 'a clean message', false ) );
	}

	/**
	 * A line holding an @ has to match the whole name or domain label next to it,
	 * and a line whose edge is punctuation is its own boundary.
	 */
	public function test_whole_in_emails_lines_with_an_at_or_punctuation() {
		$this->assertFalse( $this->check_word_with( '123@', 'jane123@example.com' ) );
		$this->assertFalse( $this->check_word_with( '123@', 'jane.123@example.com' ) );
		$this->assertTrue( $this->check_word_with( '123@', '123@example.com' ) );

		$this->assertTrue( $this->check_word_with( '@gmai.', 'jane@gmai.com' ) );
		$this->assertFalse( $this->check_word_with( '@gmai.', 'jane@gmail.com' ) );
	}

	/**
	 * The bundled comment denylist is the one that matches whole words in email
	 * addresses. The partial domain list still matches anywhere.
	 */
	public function test_bundled_comment_denylist_matches_whole_in_emails() {
		$spam_check    = new FrmSpamCheckDenylist(
			array(
				'form_id'   => $this->form_id,
				'item_meta' => array(),
			)
		);
		$denylist_data = $this->run_private_method( array( $spam_check, 'get_denylist_array' ) );

		$this->assertStringEndsWith( 'splorp-wp-comment.txt', $denylist_data[1]['file'] );
		$this->assertTrue( $denylist_data[1]['whole_in_emails'] );
		$this->assertArrayNotHasKey( 'whole_in_emails', $denylist_data[0] );
	}
}
