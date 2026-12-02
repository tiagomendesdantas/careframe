<?php
use Careframe\Crm\Dispatcher;
use Careframe\Crm\Hubspot;
use Careframe\Crm\Webhook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The parts of the connectors that decide what leaves the site, tested without WordPress.
 */
final class CrmConnectorsTest extends TestCase {

	#[DataProvider( 'urls' )]
	public function test_webhook_url_rules( string $url, bool $allowed ): void {
		$this->assertSame( $allowed, Webhook::is_allowed_url( $url ) );
	}

	public static function urls(): array {
		return array(
			'https endpoint'            => array( 'https://hooks.example.com/catch/123', true ),
			'https with port and query' => array( 'https://n8n.example.org:5678/webhook/abc?x=1', true ),
			'http to localhost'         => array( 'http://localhost:9911/', true ),
			'http to loopback'          => array( 'http://127.0.0.1:9911/hook', true ),
			'plain http elsewhere'      => array( 'http://hooks.example.com/catch/123', false ),
			'http to a lookalike host'  => array( 'http://localhost.example.com/', false ),
			'credentials in the url'    => array( 'https://user:pass@hooks.example.com/', false ),
			'other scheme'              => array( 'ftp://hooks.example.com/', false ),
			'javascript scheme'         => array( 'javascript:alert(1)', false ),
			'no scheme'                 => array( 'hooks.example.com/catch', false ),
			'empty'                     => array( '', false ),
		);
	}

	public function test_hubspot_gets_name_and_phone_from_the_contact(): void {
		$properties = Hubspot::properties(
			array(
				'contact' => array(
					'email' => 'ana@example.org',
					'name'  => '  Ana  Maria   Souza ',
					'phone' => '+1 410 555 0100',
				),
			)
		);
		$this->assertSame(
			array(
				'lastname'  => 'Souza',
				'firstname' => 'Ana Maria',
				'phone'     => '+1 410 555 0100',
			),
			$properties
		);
	}

	public function test_a_single_word_name_is_a_first_name(): void {
		$this->assertSame( array( 'firstname' => 'Ana' ), Hubspot::properties( array( 'contact' => array( 'name' => 'Ana' ) ) ) );
		$this->assertSame( array(), Hubspot::properties( array( 'contact' => array( 'name' => '   ' ) ) ) );
	}

	public function test_hubspot_never_receives_form_answers_that_were_not_mapped(): void {
		$properties = Hubspot::properties(
			array(
				'contact' => array( 'email' => 'ana@example.org', 'name' => 'Ana Souza', 'phone' => '' ),
				'fields'  => array(
					'support_needs' => 'Needs overnight respite; history of seizures',
					'county'        => 'Carroll',
				),
				'context' => array( 'form' => 'Referral' ),
				'hubspot' => array( 'county' => 'Carroll' ),
			)
		);
		$this->assertSame(
			array(
				'lastname'  => 'Souza',
				'firstname' => 'Ana',
				'county'    => 'Carroll',
			),
			$properties
		);
		$this->assertStringNotContainsString( 'seizures', json_encode( $properties ) );
	}

	public function test_hubspot_map_is_cleaned(): void {
		$properties = Hubspot::properties(
			array(
				'contact' => array(),
				'hubspot' => array(
					'Lead Source!'  => 'Website',
					'email'         => 'someone-else@example.org',
					''              => 'dropped',
					'services'      => array( 'Respite', 'Transport' ),
					'newsletter'    => true,
					'empty_value'   => '  ',
					'nested'        => array( 'a' => array( 'b' ) ),
					'object_value'  => new stdClass(),
					'firstname'     => 'Override',
				),
			)
		);
		$this->assertSame(
			array(
				'leadsource' => 'Website',
				'services'   => 'Respite;Transport',
				'newsletter' => 'true',
				'firstname'  => 'Override',
			),
			$properties
		);
	}

	#[DataProvider( 'hubspot_errors' )]
	public function test_hubspot_error_lines_never_quote_the_response( int $code, string $body, string $expected_start ): void {
		$line = Hubspot::describe_error( $code, $body );
		$this->assertStringStartsWith( $expected_start, $line );
		$this->assertStringNotContainsString( 'ana@example.org', $line );
		$this->assertStringNotContainsString( 'Property values were not valid', $line );
	}

	public static function hubspot_errors(): array {
		$validation = '{"status":"error","message":"Property values were not valid: [{\"isValid\":false,\"message\":\"Email address ana@example.org is invalid\"}]","category":"VALIDATION_ERROR"}';
		return array(
			'validation error'       => array( 400, $validation, 'HTTP 400 VALIDATION_ERROR' ),
			'rate limit (errorType)' => array( 429, '{"status":"error","message":"You have reached your daily limit.","errorType":"RATE_LIMIT"}', 'HTTP 429 RATE_LIMIT' ),
			'bad token'              => array( 401, '{"status":"error","message":"Authentication credentials not found for ana@example.org","category":"INVALID_AUTHENTICATION"}', 'HTTP 401 INVALID_AUTHENTICATION' ),
			'category is free text'  => array( 400, '{"category":"contact ana@example.org rejected"}', 'HTTP 400.' ),
			'body is html'           => array( 502, '<html>Bad gateway ana@example.org</html>', 'HTTP 502' ),
			'empty body'             => array( 500, '', 'HTTP 500' ),
		);
	}

	public function test_backoff_schedule_matches_the_documentation(): void {
		$this->assertSame( array( 60, 300, 1800, 7200, 43200 ), Dispatcher::BACKOFF );
	}
}
