<?php
/**
 * The revalidate secret on the settings screen — issue #229, ADR 0045: it is
 * never sent back to the browser, and a save of the screen keeps it unless a
 * value is typed or Remove is ticked.
 *
 * What only this suite can see: the fields the screen really registers, and
 * core's own option writes through the registered sanitize callback, the second
 * pass on a first save (#21989) included.
 *
 * @package NextJsRevalidate
 */

namespace NextJsRevalidate\Tests;

use NextJsRevalidate\Settings;

class SecretFieldTest extends \WP_UnitTestCase {

	const SECRET = 's3cr3t &/+"<x>';

	/** @var Settings */
	private $settings;

	public function set_up() {
		parent::set_up();

		$this->settings = \NextJsRevalidate::init()->settings;
		$this->settings->register_settings();
	}

	public function tear_down() {
		unset( $_POST['option_page'], $_POST[ Settings::SETTINGS_SECRET_NAME ] );
		foreach ( get_registered_settings() as $name => $args ) {
			if ( Settings::SETTINGS_GROUP === $args['group'] ) unregister_setting( Settings::SETTINGS_GROUP, $name );
		}
		unset( $GLOBALS['wp_settings_sections'][ Settings::PAGE_NAME ], $GLOBALS['wp_settings_fields'][ Settings::PAGE_NAME ] );

		parent::tear_down();
	}

	public function test_the_field_never_holds_a_saved_secret() {
		update_option( Settings::SETTINGS_SECRET_NAME, self::SECRET );

		$html = $this->field();

		foreach ( [ self::SECRET, esc_attr( self::SECRET ), urlencode( self::SECRET ), rawurlencode( self::SECRET ) ] as $spelling ) {
			$this->assertStringNotContainsString( $spelling, $html );
		}
		$this->assertStringContainsString( 'value saved', $html );
		$this->assertStringContainsString( 'name="nextjs_revalidate-secret[value]" value=""', $html );
		$this->assertStringContainsString( 'name="nextjs_revalidate-secret[remove]"', $html );
	}

	public function test_with_no_secret_saved_the_field_is_an_empty_one() {
		delete_option( Settings::SETTINGS_SECRET_NAME );

		$html = $this->field();

		$this->assertStringContainsString( 'name="nextjs_revalidate-secret[value]" value=""', $html );
		$this->assertStringNotContainsString( 'value saved', $html );
		$this->assertStringNotContainsString( '[remove]', $html );
	}

	public function test_a_blank_field_keeps_the_saved_secret() {
		update_option( Settings::SETTINGS_SECRET_NAME, self::SECRET );

		$this->save_form( [ 'value' => '' ] );
		$this->assertSame( self::SECRET, $this->settings->secret );

		$this->save_form( [ 'value' => "  \n" ] );
		$this->assertSame( self::SECRET, $this->settings->secret );
	}

	public function test_a_field_missing_from_the_form_keeps_the_saved_secret() {
		update_option( Settings::SETTINGS_SECRET_NAME, self::SECRET );

		// What `options.php` saves for a registered setting the form left out.
		$_POST['option_page'] = Settings::SETTINGS_GROUP;
		update_option( Settings::SETTINGS_SECRET_NAME, null );

		$this->assertSame( self::SECRET, $this->settings->secret );
	}

	public function test_a_typed_value_replaces_the_secret_trimmed() {
		update_option( Settings::SETTINGS_SECRET_NAME, self::SECRET );

		$this->save_form( [ 'value' => "  another one \n" ] );

		$this->assertSame( 'another one', get_option( Settings::SETTINGS_SECRET_NAME ) );
	}

	public function test_a_first_save_stores_the_typed_value() {
		delete_option( Settings::SETTINGS_SECRET_NAME );

		$this->save_form( [ 'value' => ' first ' ] );

		$this->assertSame( 'first', get_option( Settings::SETTINGS_SECRET_NAME ) );
	}

	public function test_remove_clears_the_secret_and_the_site_is_unconfigured() {
		update_option( Settings::SETTINGS_SECRET_NAME, self::SECRET );

		$this->save_form( [ 'value' => '', 'remove' => '1' ] );

		$this->assertSame( '', get_option( Settings::SETTINGS_SECRET_NAME ) );
		$this->assertContains( 'secret', $this->settings->missing_settings() );
	}

	public function test_a_blank_save_with_no_secret_saved_stays_unconfigured() {
		delete_option( Settings::SETTINGS_SECRET_NAME );

		$this->save_form( [ 'value' => '' ] );

		$this->assertContains( 'secret', $this->settings->missing_settings() );
	}

	/**
	 * @dataProvider empty_values
	 */
	public function test_an_empty_value_written_by_code_clears_the_secret( $empty ) {
		update_option( Settings::SETTINGS_SECRET_NAME, self::SECRET );

		update_option( Settings::SETTINGS_SECRET_NAME, $empty );

		$this->assertSame( '', $this->settings->secret );
	}

	public function empty_values() {
		return [ 'empty string' => [ '' ], 'null' => [ null ], 'false' => [ false ] ];
	}

	/** A save of the settings screen, as `options.php` makes it. */
	private function save_form( array $posted ) {
		$_POST['option_page']                        = Settings::SETTINGS_GROUP;
		$_POST[ Settings::SETTINGS_SECRET_NAME ] = $posted;

		update_option( Settings::SETTINGS_SECRET_NAME, $posted );
	}

	/** The secret's field, as the settings screen registers and prints it. */
	private function field() {
		require_once ABSPATH . 'wp-admin/includes/template.php';

		$this->settings->register_fields();
		$field = $GLOBALS['wp_settings_fields'][ Settings::PAGE_NAME ]['nextjs-revalidate-section']['revalidate-secret'];

		ob_start();
		call_user_func( $field['callback'], $field['args'] );

		return ob_get_clean();
	}
}
