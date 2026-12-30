<?php
/**
 * What a routing setting reports, through WordPress's own option functions —
 * NextJsRevalidate\RoutingSettings.
 *
 * A routing setting added, updated to a different value, or deleted reports one
 * revalidate all of the whole site, however many of them one request saves
 * (ADR 0044). What only this suite can see is which of WordPress's option hooks
 * fire, and when: an update to the value an option already holds fires none of
 * them.
 *
 * @package NextJsRevalidate
 */

namespace NextJsRevalidate\Tests;

use NextJsRevalidate\Change;

class RoutingSettingsChangeTest extends PendingChangesTestCase {

	public function set_up() {
		parent::set_up();

		$this->configure_site();
		$this->reset_pending_changes();
	}

	public function tear_down() {
		remove_all_filters( 'nextjs_revalidate_change' );
		remove_all_filters( 'nextjs_revalidate_routing_setting_options' );
		$this->reset_log();

		parent::tear_down();
	}

	/**
	 * Each routing setting WordPress owns, with a value it holds on the test
	 * site and a different one `sanitize_option()` keeps as it is.
	 */
	public function routing_settings() {
		return [
			'permalink_structure' => [ 'permalink_structure', '/%postname%/', '/%year%/%postname%/' ],
			'category_base'       => [ 'category_base', 'topics', 'subjects' ],
			'tag_base'            => [ 'tag_base', 'keywords', 'labels' ],
			'show_on_front'       => [ 'show_on_front', 'posts', 'page' ],
			'page_on_front'       => [ 'page_on_front', 12, 42 ],
			'page_for_posts'      => [ 'page_for_posts', 12, 42 ],
			'posts_per_page'      => [ 'posts_per_page', 10, 3 ],
		];
	}

	// Updated
	// ====

	/**
	 * @dataProvider routing_settings
	 */
	public function test_updating_a_routing_setting_reports_a_revalidate_all( $option, $before, $after ) {
		update_option( $option, $before );
		$this->reset_pending_changes();

		update_option( $option, $after );

		$this->assertPendingChanges( [ Change::all() ], "$option did not report a revalidate all." );
	}

	/**
	 * WordPress fires no update hook for an identical value.
	 *
	 * @dataProvider routing_settings
	 */
	public function test_updating_a_routing_setting_to_the_value_it_holds_reports_nothing( $option, $before ) {
		update_option( $option, $before );
		$this->reset_pending_changes();

		update_option( $option, $before );

		$this->assertNoPendingChanges( "$option reported a change for the value it already held." );
	}

	/**
	 * The Reading screen saves four of them in one request.
	 */
	public function test_saving_the_reading_screen_is_one_revalidate_all() {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', 42 );
		update_option( 'page_for_posts', 43 );
		update_option( 'posts_per_page', 3 );

		$this->assertPendingChanges( [ Change::all() ] );
	}

	/**
	 * A routing setting and a site setting saved together are two different
	 * facts: neither is folded into the other.
	 */
	public function test_a_routing_setting_and_a_site_setting_report_one_change_each() {
		update_option( 'blogname', 'A new title' );
		update_option( 'posts_per_page', 3 );

		$this->assertPendingChanges( [ Change::settings(), Change::all() ] );
	}

	/**
	 * Through WordPress's own permalink API, as the Permalinks screen saves it.
	 */
	public function test_saving_the_permalinks_screen_is_one_revalidate_all() {
		global $wp_rewrite;

		$wp_rewrite->set_permalink_structure( '/%year%/%monthnum%/%postname%/' );
		$wp_rewrite->set_category_base( 'topics' );
		$wp_rewrite->set_tag_base( 'keywords' );

		$this->assertPendingChanges( [ Change::all() ] );
	}

	// Added and deleted
	// ====

	/**
	 * @dataProvider routing_settings
	 */
	public function test_adding_a_routing_setting_reports_a_revalidate_all( $option, $before ) {
		delete_option( $option );
		$this->reset_pending_changes();

		add_option( $option, $before );

		$this->assertPendingChanges( [ Change::all() ], "Adding $option did not report a revalidate all." );
	}

	/**
	 * @dataProvider routing_settings
	 */
	public function test_deleting_a_routing_setting_reports_a_revalidate_all( $option, $before ) {
		update_option( $option, $before );
		$this->reset_pending_changes();

		delete_option( $option );

		$this->assertPendingChanges( [ Change::all() ], "Deleting $option did not report a revalidate all." );
	}

	// What is not a routing setting
	// ====

	/**
	 * A rewrite flush, from whatever cause, is not a routing setting: plugins
	 * flush on activation and on registering a post type.
	 */
	public function test_flushing_the_rewrite_rules_reports_nothing() {
		flush_rewrite_rules();
		delete_option( 'rewrite_rules' );

		$this->assertNoPendingChanges();
	}

	public function test_an_option_that_is_not_a_routing_setting_reports_nothing() {
		update_option( 'admin_email', 'someone-else@example.test' );

		$this->assertNoPendingChanges();
	}

	// The options a site names
	// ====

	public function test_an_option_the_filter_adds_reports_a_revalidate_all_when_added_updated_and_deleted() {
		$this->name_routing_settings( 'woocommerce_permalinks' );

		add_option( 'woocommerce_permalinks', [ 'product_base' => 'product' ] );
		$this->assertPendingChanges( [ Change::all() ], 'Adding it did not report a revalidate all.' );
		$this->reset_pending_changes();

		update_option( 'woocommerce_permalinks', [ 'product_base' => 'shop' ] );
		$this->assertPendingChanges( [ Change::all() ], 'Updating it did not report a revalidate all.' );
		$this->reset_pending_changes();

		delete_option( 'woocommerce_permalinks' );
		$this->assertPendingChanges( [ Change::all() ], 'Deleting it did not report a revalidate all.' );
	}

	public function test_updating_an_added_option_to_the_value_it_holds_reports_nothing() {
		$this->name_routing_settings( 'woocommerce_permalinks' );
		update_option( 'woocommerce_permalinks', [ 'product_base' => 'shop' ] );
		$this->reset_pending_changes();

		update_option( 'woocommerce_permalinks', [ 'product_base' => 'shop' ] );

		$this->assertNoPendingChanges();
	}

	public function test_an_added_option_saved_with_a_wordpress_one_is_one_revalidate_all() {
		$this->name_routing_settings( 'woocommerce_permalinks' );

		update_option( 'posts_per_page', 3 );
		update_option( 'woocommerce_permalinks', [ 'product_base' => 'shop' ] );

		$this->assertPendingChanges( [ Change::all() ] );
	}

	public function test_a_wordpress_option_the_filter_removes_reports_nothing() {
		add_filter( 'nextjs_revalidate_routing_setting_options', function ( $option_names ) {
			return array_diff( $option_names, [ 'posts_per_page' ] );
		} );

		update_option( 'posts_per_page', 3 );

		$this->assertNoPendingChanges();
	}

	public function test_the_filter_receives_wordpress_seven_routing_settings() {
		$received = null;
		add_filter( 'nextjs_revalidate_routing_setting_options', function ( $option_names ) use ( &$received ) {
			$received = $option_names;
			return $option_names;
		} );

		update_option( 'an_unrelated_option', 'a value' );

		$this->assertSame( array_column( $this->routing_settings(), 0 ), $received );
	}

	public function test_an_entry_ending_in_a_star_names_every_option_with_that_prefix() {
		$this->name_routing_settings( 'cpt_slug_*' );

		update_option( 'cpt_slug_book', 'books' );

		$this->assertPendingChanges( [ Change::all() ] );
	}

	public function test_a_bare_star_names_no_option() {
		$this->name_routing_settings( '*' );

		update_option( 'an_unrelated_option', 'a value' );

		$this->assertNoPendingChanges();
	}

	/**
	 * Unlike the site settings, which name nothing then: a permalink change that
	 * went unreported would leave the whole site stale.
	 *
	 * @dataProvider not_a_list
	 */
	public function test_a_filter_returning_no_list_keeps_wordpress_routing_settings( $returned ) {
		add_filter( 'nextjs_revalidate_routing_setting_options', function () use ( $returned ) {
			return $returned;
		} );

		update_option( 'permalink_structure', '/%year%/%postname%/' );

		$this->assertPendingChanges( [ Change::all() ] );
	}

	public function not_a_list() {
		return [
			'null'   => [ null ],
			'false'  => [ false ],
			'string' => [ 'permalink_structure' ],
		];
	}

	public function test_an_empty_list_names_nothing() {
		add_filter( 'nextjs_revalidate_routing_setting_options', '__return_empty_array' );

		update_option( 'permalink_structure', '/%year%/%postname%/' );

		$this->assertNoPendingChanges();
	}

	public function test_entries_that_are_not_strings_are_ignored() {
		add_filter( 'nextjs_revalidate_routing_setting_options', function () {
			return [ null, 42, true, [ 'nested' ], new \stdClass(), 'woocommerce_permalinks', 'cpt_slug_*' ];
		} );

		update_option( 'an_unrelated_option', 'a value' );
		$this->assertNoPendingChanges();

		update_option( 'woocommerce_permalinks', [ 'product_base' => 'shop' ] );
		$this->assertPendingChanges( [ Change::all() ], 'The exact entry did not work.' );
		$this->reset_pending_changes();

		update_option( 'cpt_slug_book', 'books' );
		$this->assertPendingChanges( [ Change::all() ], 'The prefix entry did not work.' );
	}

	public function test_a_callback_added_late_still_counts() {
		update_option( 'woocommerce_permalinks', 'product' );
		$this->assertNoPendingChanges();

		$this->name_routing_settings( 'woocommerce_permalinks' );
		update_option( 'woocommerce_permalinks', 'shop' );

		$this->assertPendingChanges( [ Change::all() ] );
	}

	private function name_routing_settings( string $entry ) {
		add_filter( 'nextjs_revalidate_routing_setting_options', function ( $option_names ) use ( $entry ) {
			$option_names[] = $entry;
			return $option_names;
		} );
	}

	// Through the pending changes
	// ====

	public function test_the_change_filter_can_drop_the_revalidate_all() {
		add_filter( 'nextjs_revalidate_change', function ( $change ) {
			return Change::ALL === $change['subject'] ? false : $change;
		} );

		update_option( 'posts_per_page', 3 );

		$this->assertNoPendingChanges();
	}

	public function test_an_unconfigured_site_refuses_the_revalidate_all() {
		$this->unconfigure_site();
		$this->enable_logs();

		update_option( 'posts_per_page', 3 );

		$this->assertNoPendingChanges();
		$this->assertStringContainsString( 'all change — site not configured', $this->log() );
	}
}
