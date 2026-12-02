<?php
use Careframe\Forms\Schema;
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase {

	private function referral(): array {
		return Schema::normalise(
			array(
				'fields'   => array(
					array( 'type' => 'heading', 'label' => 'About you' ),
					array( 'key' => 'referrer_type', 'type' => 'radio', 'label' => 'I am a', 'required' => true, 'sensitive' => false, 'options' => array( 'Family member', 'Coordinator', 'Hospital' ) ),
					array( 'key' => 'referrer_name', 'type' => 'text', 'label' => 'Your name', 'required' => true, 'sensitive' => false, 'role' => 'name', 'crm' => true ),
					array( 'key' => 'referrer_email', 'type' => 'email', 'label' => 'Your email', 'required' => true, 'sensitive' => false, 'role' => 'email', 'crm' => true, 'hubspot' => 'Email' ),
					array( 'key' => 'agency', 'type' => 'text', 'label' => 'Agency', 'required' => true, 'sensitive' => false, 'crm' => true, 'hubspot' => 'company', 'show_if' => array( 'field' => 'referrer_type', 'op' => 'is_not', 'value' => 'Family member' ) ),
					array( 'key' => 'discharge_date', 'type' => 'date', 'label' => 'Discharge date', 'required' => true, 'show_if' => array( 'field' => 'referrer_type', 'op' => 'is', 'value' => 'Hospital' ) ),
					array( 'type' => 'step', 'label' => 'The person' ),
					array( 'key' => 'person_name', 'type' => 'text', 'label' => 'Name of the person', 'required' => true ),
					array( 'key' => 'services', 'type' => 'checkboxes', 'label' => 'Services requested', 'required' => true, 'options' => "Respite\nPersonal supports\nTransportation" ),
					array( 'key' => 'respite_hours', 'type' => 'number', 'label' => 'Respite hours per week', 'show_if' => array( 'field' => 'services', 'op' => 'is', 'value' => 'Respite' ) ),
					array( 'key' => 'needs', 'type' => 'textarea', 'label' => 'Support needs' ),
					array( 'key' => 'documents', 'type' => 'file', 'label' => 'Documents' ),
					array( 'key' => 'bogus', 'type' => 'iframe', 'label' => 'Dropped' ),
				),
				'settings' => array( 'statuses' => "New referral\nUnder review\nAccepted / pending start", 'retention_days' => '99999', 'crm' => 1 ),
			)
		);
	}

	private function valid_input(): array {
		return array(
			'referrer_type'  => 'Coordinator',
			'referrer_name'  => ' Dana Whitfield ',
			'referrer_email' => 'dana@agency.example',
			'agency'         => 'County Coordination',
			'person_name'    => 'J. R.',
			'services'       => array( 'Respite', 'Transportation' ),
			'respite_hours'  => '12',
			'needs'          => "Line one\nLine two",
		);
	}

	public function test_normalise_drops_unknown_types_and_defaults_fields_to_sensitive(): void {
		$schema = $this->referral();
		$keys   = array_column( $schema['fields'], 'key' );
		$this->assertNotContains( 'bogus', $keys );
		$by_key = array_column( $schema['fields'], null, 'key' );
		$this->assertTrue( $by_key['person_name']['sensitive'], 'a field with no flag must default to sensitive' );
		$this->assertFalse( $by_key['referrer_name']['sensitive'] );
		$this->assertSame( array( 'Respite', 'Personal supports', 'Transportation' ), $by_key['services']['options'] );
		$this->assertSame( 'email', $by_key['referrer_email']['hubspot'] );
		$this->assertSame( 3650, $schema['settings']['retention_days'] );
		$this->assertSame(
			array( 'new-referral' => 'New referral', 'under-review' => 'Under review', 'accepted-pending-start' => 'Accepted / pending start' ),
			$schema['settings']['statuses']
		);
	}

	public function test_normalise_makes_keys_unique_and_removes_forward_or_self_conditions(): void {
		$schema = Schema::normalise(
			array(
				'fields' => array(
					array( 'type' => 'text', 'label' => 'Name', 'show_if' => array( 'field' => 'later', 'value' => 'x' ) ),
					array( 'type' => 'text', 'label' => 'Name' ),
					array( 'key' => 'later', 'type' => 'text', 'label' => 'Later', 'show_if' => array( 'field' => 'later', 'value' => 'x' ) ),
					array( 'type' => 'text', 'label' => '<script>alert(1)</script>Safe' ),
				),
			)
		);
		$this->assertSame( array( 'name', 'name_2', 'later', 'safe' ), array_column( $schema['fields'], 'key' ) );
		$this->assertArrayNotHasKey( 'show_if', $schema['fields'][0] );
		$this->assertArrayNotHasKey( 'show_if', $schema['fields'][2] );
		$this->assertSame( 'Safe', $schema['fields'][3]['label'] );
	}

	public function test_valid_submission_passes_and_is_sanitised(): void {
		$result = Schema::validate( $this->referral(), $this->valid_input() );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( 'Dana Whitfield', $result['values']['referrer_name'] );
		$this->assertSame( "Line one\nLine two", $result['values']['needs'] );
		$this->assertArrayNotHasKey( 'discharge_date', $result['values'], 'a hidden field is not collected' );
	}

	public function test_hidden_fields_are_ignored_even_when_posted_and_never_required(): void {
		$input                   = $this->valid_input();
		$input['referrer_type']  = 'Family member';
		$input['agency']         = 'Injected';
		$input['discharge_date'] = '2026-01-01';
		$result                  = Schema::validate( $this->referral(), $input );
		$this->assertSame( array(), $result['errors'] );
		$this->assertArrayNotHasKey( 'agency', $result['values'] );
		$this->assertArrayNotHasKey( 'discharge_date', $result['values'] );
	}

	public function test_conditionally_shown_required_field_is_enforced(): void {
		$input                  = $this->valid_input();
		$input['referrer_type'] = 'Hospital';
		$result                 = Schema::validate( $this->referral(), $input );
		$this->assertSame( array( 'discharge_date' ), array_keys( $result['errors'] ) );

		$input['discharge_date'] = '2026-02-30';
		$this->assertArrayHasKey( 'discharge_date', Schema::validate( $this->referral(), $input )['errors'] );

		$input['discharge_date'] = '2026-02-27';
		$this->assertSame( array(), Schema::validate( $this->referral(), $input )['errors'] );
	}

	public function test_condition_on_a_multi_choice_field_uses_membership(): void {
		$input             = $this->valid_input();
		$input['services'] = array( 'Transportation' );
		$result            = Schema::validate( $this->referral(), $input );
		$this->assertArrayNotHasKey( 'respite_hours', $result['values'] );
	}

	public function test_a_field_depending_on_a_hidden_field_is_hidden_too(): void {
		$schema = Schema::normalise(
			array(
				'fields' => array(
					array( 'key' => 'a', 'type' => 'radio', 'label' => 'A', 'options' => array( 'yes', 'no' ) ),
					array( 'key' => 'b', 'type' => 'text', 'label' => 'B', 'show_if' => array( 'field' => 'a', 'value' => 'yes' ) ),
					array( 'key' => 'c', 'type' => 'text', 'label' => 'C', 'required' => true, 'show_if' => array( 'field' => 'b', 'op' => 'any' ) ),
				),
			)
		);
		$result = Schema::validate( $schema, array( 'a' => 'no', 'b' => 'posted anyway', 'c' => '' ) );
		$this->assertSame( array(), $result['errors'] );
		$this->assertFalse( $result['visible']['c'] );
	}

	public function test_required_choices_and_invalid_values_are_rejected(): void {
		$input = array(
			'referrer_type'  => 'Admin',
			'referrer_name'  => '',
			'referrer_email' => 'not-an-email',
			'person_name'    => str_repeat( 'x', 400 ),
			'services'       => array( 'Everything' ),
			'respite_hours'  => 'many',
		);
		$errors = Schema::validate( $this->referral(), $input )['errors'];
		foreach ( array( 'referrer_type', 'referrer_name', 'referrer_email', 'person_name', 'services' ) as $key ) {
			$this->assertArrayHasKey( $key, $errors, $key );
		}
		$this->assertArrayNotHasKey( 'respite_hours', $errors, 'hidden because no valid service was chosen' );
	}

	public function test_markup_and_array_injection_are_neutralised(): void {
		$input                  = $this->valid_input();
		$input['referrer_name'] = array( 'not', 'a', 'string' );
		$input['needs']         = '<img src=x onerror=alert(1)>Needs help <b>daily</b>';
		$result                 = Schema::validate( $this->referral(), $input );
		$this->assertArrayHasKey( 'referrer_name', $result['errors'] );
		$this->assertSame( 'Needs help daily', $result['values']['needs'] );
	}

	public function test_file_rules(): void {
		$limits = array( 'max_bytes' => 1000, 'extensions' => array( 'pdf', 'png' ), 'max_files' => 2 );
		$ok     = array( 'name' => 'plan.PDF', 'size' => 900, 'error' => 0 );

		$result = Schema::validate( $this->referral(), $this->valid_input(), array( 'documents' => array( $ok, array( 'name' => '', 'size' => 0, 'error' => 4 ) ) ), $limits );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( array( 0 ), $result['values']['documents'] );

		$bad_type = Schema::validate( $this->referral(), $this->valid_input(), array( 'documents' => array( array( 'name' => 'shell.php', 'size' => 10, 'error' => 0 ) ) ), $limits );
		$this->assertArrayHasKey( 'documents', $bad_type['errors'] );

		$double = Schema::validate( $this->referral(), $this->valid_input(), array( 'documents' => array( array( 'name' => 'plan.pdf.php', 'size' => 10, 'error' => 0 ) ) ), $limits );
		$this->assertArrayHasKey( 'documents', $double['errors'] );

		$too_big = Schema::validate( $this->referral(), $this->valid_input(), array( 'documents' => array( array( 'name' => 'a.pdf', 'size' => 1001, 'error' => 0 ) ) ), $limits );
		$this->assertArrayHasKey( 'documents', $too_big['errors'] );

		$too_many = Schema::validate( $this->referral(), $this->valid_input(), array( 'documents' => array( $ok, $ok, $ok ) ), $limits );
		$this->assertArrayHasKey( 'documents', $too_many['errors'] );
	}

	public function test_entries_split_by_sensitivity_and_keep_labels(): void {
		$schema  = $this->referral();
		$values  = Schema::validate( $schema, $this->valid_input() )['values'];
		$entries = Schema::entries( $schema, $values );

		$this->assertSame( array( 'referrer_type', 'referrer_name', 'referrer_email', 'agency' ), array_keys( $entries['public'] ) );
		$this->assertSame( array( 'person_name', 'services', 'respite_hours', 'needs' ), array_keys( $entries['sealed'] ) );
		$this->assertSame( 'Name of the person', $entries['sealed']['person_name']['label'] );
		$this->assertStringNotContainsString( 'J. R.', json_encode( $entries['public'] ) );
	}

	public function test_crm_payload_carries_only_ticked_fields(): void {
		$schema  = $this->referral();
		$values  = Schema::validate( $schema, $this->valid_input() )['values'];
		$payload = Schema::crm_payload( $schema, $values );

		$this->assertSame( array( 'email' => 'dana@agency.example', 'name' => 'Dana Whitfield', 'phone' => '' ), $payload['contact'] );
		$this->assertSame( array( 'agency' => 'County Coordination' ), $payload['fields'] );
		$this->assertSame( array( 'email' => 'dana@agency.example', 'company' => 'County Coordination' ), $payload['hubspot'] );
		$encoded = json_encode( $payload );
		foreach ( array( 'J. R.', 'Respite', 'Line one' ) as $sensitive ) {
			$this->assertStringNotContainsString( $sensitive, $encoded );
		}
	}

	public function test_role_value_and_flags(): void {
		$schema = $this->referral();
		$values = Schema::validate( $schema, $this->valid_input() )['values'];
		$this->assertSame( 'dana@agency.example', Schema::role_value( $schema, $values, 'email' ) );
		$this->assertSame( '', Schema::role_value( $schema, $values, 'phone' ) );
		$this->assertTrue( Schema::has_sensitive( $schema ) );
		$this->assertTrue( Schema::has_files( $schema ) );
	}

	public function test_is_not_waits_for_an_answer(): void {
		$schema = Schema::normalise(
			array(
				'fields' => array(
					array( 'key' => 'for_whom', 'type' => 'radio', 'label' => 'For', 'options' => array( 'Myself', 'My child' ) ),
					array( 'key' => 'patient', 'type' => 'text', 'label' => 'Patient', 'required' => true, 'show_if' => array( 'field' => 'for_whom', 'op' => 'is_not', 'value' => 'Myself' ) ),
				),
			)
		);
		$this->assertFalse( Schema::validate( $schema, array() )['visible']['patient'], 'no answer yet: hidden' );
		$this->assertSame( array(), Schema::validate( $schema, array() )['errors'] );
		$this->assertFalse( Schema::validate( $schema, array( 'for_whom' => 'Myself' ) )['visible']['patient'] );
		$result = Schema::validate( $schema, array( 'for_whom' => 'My child' ) );
		$this->assertTrue( $result['visible']['patient'] );
		$this->assertArrayHasKey( 'patient', $result['errors'] );
	}
}
