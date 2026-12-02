<?php
namespace Careframe;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( __NAMESPACE__ . '\Settings', false ) ) {
	class Settings {
		public static function get( string $key, $default = null ) {
			$fixture = \cf_test_fixture();
			$map     = array(
				'business_name' => $fixture['name'] ?? '',
				'phone'         => $fixture['phone'] ?? '',
				'address'       => $fixture['address'] ?? '',
			);
			return $map[ $key ] ?? $default;
		}

		public static function hours(): array {
			return \cf_test_fixture()['hours'] ?? array();
		}
	}
}
