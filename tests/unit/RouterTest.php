<?php
use Careframe\Directory\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase {

	private function rules(): array {
		return array(
			array( 'label' => 'MD any plan', 'when' => array( 'area' => array( 'maryland' ) ), 'then' => array( 'type' => 'url', 'url' => 'https://a.example' ) ),
			array( 'label' => 'MD Aetna', 'when' => array( 'area' => array( 'maryland' ), 'coverage' => array( 'aetna', 'cigna' ) ), 'then' => array( 'type' => 'url', 'url' => 'https://b.example' ) ),
			array( 'label' => 'Self-pay anywhere', 'when' => array( 'coverage' => array( 'self-pay' ) ), 'then' => array( 'type' => 'url', 'url' => 'https://c.example' ) ),
			array( 'label' => 'MD Aetna duplicate', 'when' => array( 'area' => array( 'maryland' ), 'coverage' => array( 'aetna' ) ), 'then' => array( 'type' => 'url', 'url' => 'https://d.example' ) ),
		);
	}

	public function test_most_specific_rule_wins_and_ties_go_to_the_first(): void {
		$this->assertSame( 'MD Aetna', Router::match( $this->rules(), array( 'area' => 'maryland', 'coverage' => 'aetna' ) )['label'] );
		$this->assertSame( 'MD any plan', Router::match( $this->rules(), array( 'area' => 'maryland', 'coverage' => 'medicaid' ) )['label'] );
		$this->assertSame( 'Self-pay anywhere', Router::match( $this->rules(), array( 'area' => 'virginia', 'coverage' => 'self-pay' ) )['label'] );
	}

	public function test_skipped_answer_never_satisfies_a_condition(): void {
		$this->assertSame( 'MD any plan', Router::match( $this->rules(), array( 'area' => 'maryland', 'coverage' => '' ) )['label'] );
		$this->assertNull( Router::match( $this->rules(), array( 'area' => '', 'coverage' => '' ) ) );
		$this->assertNull( Router::match( $this->rules(), array( 'area' => 'ohio', 'coverage' => 'aetna' ) ) );
	}

	public function test_rule_without_conditions_is_a_catch_all_with_lowest_priority(): void {
		$rules   = $this->rules();
		$rules[] = array( 'label' => 'Anything', 'when' => array(), 'then' => array( 'type' => 'providers' ) );
		$this->assertSame( 'Anything', Router::match( $rules, array( 'area' => 'ohio', 'coverage' => 'aetna' ) )['label'] );
		$this->assertSame( 'MD any plan', Router::match( $rules, array( 'area' => 'maryland' ) )['label'] );
	}

	public function test_empty_rule_list(): void {
		$this->assertNull( Router::match( array(), array( 'area' => 'maryland' ) ) );
	}
}
