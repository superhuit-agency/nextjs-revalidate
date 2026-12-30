<?php
/**
 * The extra headers through core's own option writes — issue #228, ADR 0045.
 *
 * The rules, the encryption and what is sent are pinned by
 * `tests/extra-headers-test.php`, which needs no WordPress. What only this
 * suite can see is what that script imitates: core's two passes through the
 * sanitize callback on a first save (#21989), the real `pre_option_` filter, the
 * bundled sodium functions and salts, and the upgrade against a real database.
 *
 * @package NextJsRevalidate
 */

namespace NextJsRevalidate\Tests;

use NextJsRevalidate\ExtraHeaders;
use NextJsRevalidate\Settings;

class ExtraHeadersTest extends \WP_UnitTestCase {

	const OPTIONS = [
		Settings::SETTINGS_DOMAIN_NAME,
		Settings::SETTINGS_ENDPOINT_PATH_NAME,
		Settings::SETTINGS_SECRET_NAME,
		Settings::SETTINGS_ALLOW_REVALIDATE_ALL_NAME,
		Settings::SETTINGS_DEBUG,
		Settings::SETTINGS_EXTRA_HEADERS_NAME,
	];

	/** @var Settings */
	private $settings;

	public function set_up() {
		parent::set_up();

		$this->settings = \NextJsRevalidate::init()->settings;
		$this->settings->register_settings();
		delete_option( Settings::SETTINGS_EXTRA_HEADERS_NAME );
		$GLOBALS['wp_settings_errors'] = [];
	}

	public function tear_down() {
		foreach ( self::OPTIONS as $name ) unregister_setting( Settings::SETTINGS_GROUP, $name );
		$GLOBALS['wp_settings_errors'] = [];

		parent::tear_down();
	}

	public function test_a_first_save_stores_a_value_that_decrypts_to_what_was_typed() {
		update_option( Settings::SETTINGS_EXTRA_HEADERS_NAME, [ ':rows' => [ [ 'name' => 'X-Token', 'value' => 'n0t-in-clear' ] ] ] );

		$this->assertSame( [ 'X-Token' => 'n0t-in-clear' ], $this->settings->extra_headers );
		$this->assertStringNotContainsString( 'n0t-in-clear', $this->raw( Settings::SETTINGS_EXTRA_HEADERS_NAME ) );
		$this->assertFalse( ExtraHeaders::supplied_by_code() );

		ob_start();
		ExtraHeaders::render();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'value saved', $html );
		$this->assertStringNotContainsString( 'n0t-in-clear', $html );
	}

	public function test_a_refused_row_is_reported_once_and_escaped() {
		update_option( Settings::SETTINGS_EXTRA_HEADERS_NAME, [ ':rows' => [ [ 'name' => '<b>', 'value' => 'x' ] ] ] );

		$errors = get_settings_errors( Settings::SETTINGS_EXTRA_HEADERS_NAME );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( '&lt;b&gt;', $errors[0]['message'] );
		$this->assertSame( [], $this->settings->extra_headers );
	}

	public function test_the_upgrade_moves_the_domains_credentials_to_a_header() {
		unregister_setting( Settings::SETTINGS_GROUP, Settings::SETTINGS_DOMAIN_NAME );
		update_option( Settings::SETTINGS_DOMAIN_NAME, 'https://runbook:p%40ss@staging.test' );
		$this->settings->register_settings();

		$this->settings->migrate_db();

		$this->assertSame( 'https://staging.test', get_option( Settings::SETTINGS_DOMAIN_NAME ) );
		$this->assertSame( [ 'Authorization' => 'Basic ' . base64_encode( 'runbook:p@ss' ) ], $this->settings->extra_headers );
	}

	public function test_headers_supplied_through_pre_option_are_read_and_never_written() {
		update_option( Settings::SETTINGS_EXTRA_HEADERS_NAME, [ 'X-Stored' => 'stored' ] );
		$row = $this->raw( Settings::SETTINGS_EXTRA_HEADERS_NAME );

		$supply = function () { return [ 'X-Code' => 'fr0m-code' ]; };
		add_filter( 'pre_option_' . Settings::SETTINGS_EXTRA_HEADERS_NAME, $supply );

		$this->assertSame( [ 'X-Code' => 'fr0m-code' ], $this->settings->extra_headers );
		update_option( Settings::SETTINGS_EXTRA_HEADERS_NAME, null );
		$this->assertSame( $row, $this->raw( Settings::SETTINGS_EXTRA_HEADERS_NAME ) );

		remove_filter( 'pre_option_' . Settings::SETTINGS_EXTRA_HEADERS_NAME, $supply );
	}

	private function raw( $name ) {
		global $wpdb;

		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}
}
