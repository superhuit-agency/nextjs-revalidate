<?php
/**
 * A redirect changes, its source path revalidates — issue #9.
 *
 * The seam is the pending changes: each test arranges a redirect, fires the
 * event Redirection fires, and asserts which redirect changes the request then
 * holds. Nothing here asserts that a class was constructed, that a hook was
 * added, or how the source path was derived — renaming the handler or
 * restructuring the normalisation should break none of it.
 *
 * The one behaviour this file cannot reach is what happens on a site *without*
 * Redirection: it is loaded here and a process cannot unload it. That is
 * asserted in `tests/redirect-integration-registration-test.php` instead.
 *
 * @package NextJsRevalidate
 */

namespace NextJsRevalidate\Tests;

use NextJsRevalidate\Change;
use NextJsRevalidate\Settings;
use Red_Group;
use Red_Item;

class RedirectRevalidationTest extends PendingChangesTestCase {

	/**
	 * The group the fixture redirects belong to. Redirection stores every
	 * redirect in one.
	 *
	 * @var int
	 */
	private $group_id;

	public function set_up() {
		parent::set_up();

		if ( ! class_exists( Red_Item::class ) ) {
			$this->markTestSkipped( 'The Redirection plugin is not installed in this environment.' );
		}

		// A source path is reported in the trailing slash form the site's
		// permalinks take, so what that form is has to be the test's decision
		// rather than whatever the environment was left holding.
		$this->set_permalink_structure( '/%postname%/' );

		$this->reset_redirects();
		$this->reset_log();

		$group = Red_Group::create( 'Redirect revalidation tests', 1 );
		$this->assertNotFalse( $group, 'Redirection has no tables on this site: see tests/integration/bootstrap.php.' );

		$this->group_id = $group->get_id();
	}

	/**
	 * Redirects outlive the rollback: `reset_redirects()` truncates their table,
	 * and a `TRUNCATE` commits the transaction the test runs in — so they are
	 * cleared here, after it.
	 */
	public function tear_down() {
		parent::tear_down();

		$this->reset_redirects();
		$this->reset_log();
	}

	// Creating
	// ====

	/**
	 * The everyday case: a redirect an editor creates makes the front-end
	 * rebuild the path it redirects from.
	 */
	public function test_creating_a_redirect_revalidates_its_source_path() {
		$this->configure_site();

		$this->create_redirect( [ 'url' => '/about-us' ] );

		$this->assertReportsRedirects(
			[ '/about-us/' ],
			'A redirect change, not a path change: "the redirect at this path changed" is a different fact to a front-end.'
		);
	}

	/**
	 * A disabled redirect resolves to nothing, so the answer the front-end
	 * already holds for its source is the right one. Redirection's monitor
	 * creates its redirects disabled, which makes this an everyday case rather
	 * than a hypothetical.
	 */
	public function test_a_redirect_created_disabled_revalidates_nothing() {
		$this->configure_site();

		$this->create_redirect( [ 'url' => '/a-trashed-page', 'status' => 'disabled' ] );

		$this->assertNoPendingChanges();
	}

	/**
	 * A regular expression source matches an unbounded set of paths, so none
	 * can be named: the change says redirects changed, and nothing else — never
	 * a revalidate all.
	 */
	public function test_creating_a_regex_redirect_reports_that_redirects_changed() {
		$this->configure_site();

		$this->create_redirect( [ 'url' => '/blog/(.*)', 'regex' => 1 ] );

		$this->assertPendingChanges( [ [ 'subject' => 'redirects' ] ] );
	}

	public function test_a_regex_redirect_created_disabled_reports_nothing_and_is_logged() {
		$this->configure_site();
		$this->enable_logs();

		$this->create_redirect( [ 'url' => '/blog/(.*)', 'regex' => 1, 'status' => 'disabled' ] );

		$this->assertNoPendingChanges();
		$this->assertStringContainsString( '(source: /blog/(.*)) — it is disabled', $this->log() );
	}

	public function test_editing_a_regex_redirect_reports_that_redirects_changed() {
		$redirect = $this->arrange_redirect( [ 'url' => '/blog/(.*)', 'regex' => 1 ] );

		$this->configure_site();
		$redirect->update( $this->redirect_details( [
			'url'         => '/blog/(.*)',
			'regex'       => 1,
			'action_data' => [ 'url' => '/the-new-destination/' ],
		] ) );

		$this->assertPendingChanges( [ Change::redirects() ] );
	}

	public function test_disabling_and_enabling_a_regex_redirect_report_that_redirects_changed() {
		$switched_off = $this->arrange_redirect( [ 'url' => '/off/(.*)', 'regex' => 1 ] );
		$switched_on  = $this->arrange_redirect( [ 'url' => '/on/(.*)', 'regex' => 1, 'status' => 'disabled' ] );

		$this->configure_site();
		$switched_off->disable();

		$this->assertPendingChanges( [ Change::redirects() ] );

		$this->reset_pending_changes();
		$switched_on->enable();

		$this->assertPendingChanges( [ Change::redirects() ] );
	}

	/**
	 * Any number of regex redirects in one request is one change, beside one per
	 * distinct literal path, and the delivery's log line names it.
	 */
	public function test_a_bulk_operation_over_regex_redirects_costs_one_redirects_change() {
		$redirects = [];
		foreach ( [ [ '/a/(.*)', 1 ], [ '/campaign', 0 ], [ '/b/(.*)', 1 ], [ '/campaign', 0 ], [ '/c/(.*)', 1 ] ] as [ $url, $regex ] ) {
			$redirects[] = $this->arrange_redirect( [ 'url' => $url, 'regex' => $regex ] );
		}

		$this->configure_site();
		$this->enable_logs();
		foreach ( $redirects as $redirect ) {
			$redirect->delete();
		}

		$this->assertPendingChanges( [ Change::redirects(), Change::redirect( '/campaign/' ) ] );

		add_filter(
			'pre_http_request',
			function () {
				return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 204, 'message' => 'No Content' ], 'cookies' => [] ];
			}
		);
		$this->pending_changes()->deliver();

		$this->assertStringContainsString( '2 changes (redirects, redirect)', $this->log() );
	}

	public function test_the_change_filter_can_drop_a_regex_redirect_change() {
		$this->configure_site();

		$seen = [];
		add_filter(
			'nextjs_revalidate_change',
			function ( $change ) use ( &$seen ) {
				$seen[] = $change;
				return 'redirects' === $change['subject'] ? false : $change;
			}
		);

		$this->create_redirect( [ 'url' => '/blog/(.*)', 'regex' => 1 ] );

		$this->assertSame( [ Change::redirects() ], $seen, 'The filter is asked about the change it drops.' );
		$this->assertNoPendingChanges();
	}

	/**
	 * A conditional match type still has one literal source, and the answer for
	 * that path genuinely changed for some visitors.
	 */
	public function test_a_non_url_match_type_with_a_literal_source_is_revalidated() {
		$this->configure_site();

		$this->create_redirect( [
			'url'         => '/seen-by-one-browser',
			'match_type'  => 'agent',
			'action_data' => [ 'agent' => 'Firefox', 'url_from' => '/somewhere-else/' ],
		] );

		$this->assertReportsRedirects( [ '/seen-by-one-browser/' ] );
	}

	// Deleting, disabling, enabling
	// ====

	public function test_deleting_a_redirect_revalidates_its_source_path() {
		$redirect = $this->arrange_redirect( [ 'url' => '/deleted' ] );

		$this->configure_site();
		$redirect->delete();

		$this->assertReportsRedirects( [ '/deleted/' ] );
	}

	public function test_disabling_a_redirect_revalidates_its_source_path() {
		$redirect = $this->arrange_redirect( [ 'url' => '/switched-off' ] );

		$this->configure_site();
		$redirect->disable();

		$this->assertReportsRedirects(
			[ '/switched-off/' ],
			'Disabling is an off switch, not a delayed one: the redirect reads as disabled by the time we hear about it.'
		);
	}

	public function test_enabling_a_redirect_revalidates_its_source_path() {
		$redirect = $this->arrange_redirect( [ 'url' => '/switched-on', 'status' => 'disabled' ] );

		$this->configure_site();
		$redirect->enable();

		$this->assertReportsRedirects( [ '/switched-on/' ] );
	}

	/**
	 * The same rules as on the way in, asked again on the way out: a regex
	 * redirect names no path however it leaves.
	 */
	public function test_deleting_a_regex_redirect_reports_that_redirects_changed() {
		$redirect = $this->arrange_redirect( [ 'url' => '/blog/(.*)', 'regex' => 1 ] );

		$this->configure_site();
		$redirect->delete();

		$this->assertPendingChanges( [ Change::redirects() ] );
	}

	/**
	 * A disabled redirect was resolving to nothing already, so deleting it
	 * changes nothing the front-end holds for its source.
	 */
	public function test_deleting_a_redirect_that_was_already_disabled_revalidates_nothing() {
		$redirect = $this->arrange_redirect( [ 'url' => '/never-resolved', 'status' => 'disabled' ] );

		$this->configure_site();
		$redirect->delete();

		$this->assertNoPendingChanges();
	}

	/**
	 * Enabling and disabling carry only the redirect's id, so the handler that
	 * receives one has to load the redirect to find its source at all.
	 *
	 * Asserted by firing the actions the way Redirection fires them — with an
	 * id and nothing else — over a redirect this test never hands over. The
	 * tests above go through `enable()` and `disable()`, which is the everyday
	 * route; this one is what stops the id from arriving unread.
	 */
	public function test_enabling_and_disabling_work_from_the_id_alone() {
		$switched_on  = $this->arrange_redirect( [ 'url' => '/switched-on-by-id' ] );
		$switched_off = $this->arrange_redirect( [ 'url' => '/switched-off-by-id' ] );

		$this->configure_site();

		// Both fixtures are stored enabled, which is the state each action
		// leaves behind: enabling writes `enabled` before it fires, and the
		// disable handler must not consult the flag at all — that the redirect
		// has stopped being enabled is the change the front-end has not heard.
		do_action( 'redirection_redirect_enabled', $switched_on->get_id() );
		do_action( 'redirection_redirect_disabled', $switched_off->get_id() );

		$this->assertReportsRedirects( [ '/switched-on-by-id/', '/switched-off-by-id/' ] );
	}

	/**
	 * An id no redirect answers to — a selection bulk-deleted in one tab and
	 * bulk-disabled in another is enough to produce one.
	 */
	public function test_an_id_no_redirect_answers_to_revalidates_nothing() {
		$this->configure_site();

		do_action( 'redirection_redirect_enabled', 987654 );
		do_action( 'redirection_redirect_disabled', 987654 );

		$this->assertNoPendingChanges();
	}

	// Updating
	// ====

	public function test_updating_a_redirect_revalidates_its_source_path() {
		$redirect = $this->arrange_redirect( [ 'url' => '/moved-target' ] );

		$this->configure_site();
		$redirect->update( $this->redirect_details( [
			'url'         => '/moved-target',
			'action_data' => [ 'url' => '/the-new-destination/' ],
		] ) );

		$this->assertReportsRedirects( [ '/moved-target/' ] );
	}

	/**
	 * Changing a source leaves two paths stale: the one that should stop
	 * redirecting and the one that should start.
	 *
	 * The previous state is what knows the first of them, and it only ever
	 * reaches us through the action's first argument — which carries it on some
	 * versions of Redirection and the redirect's id on others. The action is
	 * fired here with the previous state, which is the case that has something
	 * to prove; the version that passes an id is the case above.
	 */
	public function test_an_update_carrying_the_previous_state_revalidates_the_old_source_too() {
		$redirect = $this->arrange_redirect( [ 'url' => '/the-old-source' ] );
		$previous = Red_Item::get_by_id( $redirect->get_id() );

		$redirect->update( $this->redirect_details( [ 'url' => '/the-new-source' ] ) );

		$this->configure_site();
		do_action( 'redirection_redirect_updated', $previous, Red_Item::get_by_id( $redirect->get_id() ) );

		$this->assertReportsRedirects( [ '/the-old-source/', '/the-new-source/' ] );
	}

	/**
	 * The two sides of an edit are put to the rules independently, so a source
	 * edited into a regular expression frees the path it stopped redirecting
	 * from, and says that redirects changed for the paths that cannot be named.
	 */
	public function test_a_source_edited_into_a_regular_expression_reports_both_sides() {
		$this->configure_site();

		$this->redirect_edited(
			$this->redirect_row( [ 'url' => '/a-literal-source' ] ),
			$this->redirect_row( [ 'url' => '/a-literal-source/(.*)', 'regex' => 1 ] )
		);

		$this->assertPendingChanges( [ Change::redirect( '/a-literal-source/' ), Change::redirects() ] );
	}

	/**
	 * And the other way round: there is no single path to free, and there is
	 * one to start redirecting.
	 */
	public function test_a_regular_expression_source_edited_into_a_literal_path_reports_both_sides() {
		$this->configure_site();

		$this->redirect_edited(
			$this->redirect_row( [ 'url' => '/blog/(.*)', 'regex' => 1 ] ),
			$this->redirect_row( [ 'url' => '/blog-home' ] )
		);

		$this->assertPendingChanges( [ Change::redirects(), Change::redirect( '/blog-home/' ) ] );
	}

	/**
	 * A disabled redirect resolves to nothing on either side of the edit, so
	 * the answers the front-end holds for both paths are already right.
	 */
	public function test_editing_a_disabled_redirect_revalidates_nothing() {
		$this->configure_site();

		$this->redirect_edited(
			$this->redirect_row( [ 'url' => '/an-old-source', 'status' => 'disabled' ] ),
			$this->redirect_row( [ 'url' => '/a-new-source', 'status' => 'disabled' ] )
		);

		$this->assertNoPendingChanges();
	}

	/**
	 * An edit that left the source alone hands one path over twice, and costs
	 * one change — identical changes merge in the pending changes, which is
	 * where this is decided. Asserted here rather than in the standalone suite
	 * because only the real pending changes can answer it.
	 */
	public function test_an_edit_that_leaves_the_source_alone_costs_one_revalidation() {
		$this->configure_site();

		$this->redirect_edited(
			$this->redirect_row( [ 'url' => '/an-unchanged-source' ] ),
			$this->redirect_row( [ 'url' => '/an-unchanged-source' ] )
		);

		$this->assertReportsRedirects( [ '/an-unchanged-source/' ] );
	}

	// The source path
	// ====

	public function test_a_source_stored_with_a_query_string_revalidates_only_its_path() {
		$this->configure_site();

		$this->redirect_updated( $this->redirect_row( [ 'url' => '/a-page?ref=newsletter' ] ) );

		$this->assertReportsRedirects( [ '/a-page/' ] );
	}

	public function test_a_source_stored_with_a_domain_revalidates_only_its_path() {
		$this->configure_site();

		$this->redirect_updated( $this->redirect_row( [ 'url' => 'https://an-old-domain.test/a-page/' ] ) );

		$this->assertReportsRedirects( [ '/a-page/' ] );
	}

	public function test_a_source_that_names_no_path_revalidates_nothing() {
		$this->configure_site();

		$this->redirect_updated( $this->redirect_row( [ 'url' => '/' ] ) );
		$this->redirect_updated( $this->redirect_row( [ 'url' => '' ] ) );

		$this->assertNoPendingChanges();
	}

	/**
	 * The site's own convention, whichever way it goes: the front-end keys on
	 * the exact path string, so a source has to arrive in the form the rest of
	 * the site's post permalinks take.
	 */
	public function test_the_source_path_follows_a_site_whose_permalinks_carry_no_trailing_slash() {
		$this->set_permalink_structure( '/%postname%' );
		$this->configure_site();

		$this->create_redirect( [ 'url' => '/about-us/' ] );

		$this->assertReportsRedirects( [ '/about-us' ] );
	}

	/**
	 * A source names a path from the *domain* root: Redirection matches its
	 * redirects against the request uri, and its monitor stores the path
	 * component of a post's permalink, so a site served from a subdirectory
	 * has that directory in every source it holds. The change's `uri` — a path
	 * from the domain root — names it once — a second helping would revalidate a path the
	 * front-end has nothing behind, and under ADR 0004 nothing retries it.
	 */
	public function test_a_site_served_from_a_subdirectory_names_that_directory_once() {
		$origin = home_url();

		// Served from a directory for the length of this test only. Filtered
		// rather than stored, because `set_up()` truncates Redirection's table,
		// which commits the transaction its options would otherwise roll back —
		// while a filter is taken back down whatever the test does.
		add_filter(
			'pre_option_home',
			function () use ( $origin ) {
				return $origin . '/blog';
			}
		);

		$this->configure_site();

		$this->create_redirect( [ 'url' => '/blog/about-us' ] );

		$this->assertReportsRedirects(
			[ (string) wp_parse_url( $origin . '/blog/about-us/', PHP_URL_PATH ) ],
			'The directory is named once, as the source names it.'
		);
	}

	// Bulk operations
	// ====

	/**
	 * A bulk operation fires the per redirect actions in a loop. It is absorbed
	 * rather than capped — but identical changes merge, so a path several
	 * redirects share costs one change.
	 */
	public function test_a_bulk_operation_costs_one_revalidation_per_distinct_source_path() {
		$redirects = [];
		foreach ( range( 1, 12 ) as $i ) {
			$redirects[] = $this->arrange_redirect( [
				'url'        => 0 === $i % 2 ? '/campaign' : '/campaign-legacy',
				'match_type' => 0 === $i % 3 ? 'agent' : 'url',
			] );
		}

		$this->configure_site();
		foreach ( $redirects as $redirect ) {
			$redirect->delete();
		}

		$this->assertReportsRedirects( [ '/campaign-legacy/', '/campaign/' ] );
	}

	/**
	 * The deduplication above, isolated: every redirect in the batch shares one
	 * source, and the batch costs exactly one change.
	 *
	 * Asserted rather than inherited, and asserted *here* rather than against
	 * the pending changes directly, because this is the one place a single
	 * click in wp-admin can produce an unbounded run of changes. The
	 * integration hands the same path over once per redirect on purpose — it
	 * keeps no memory of what it has seen, see ADR 0014 — so what collapses
	 * them is `PendingChanges::report()`, which merges a change identical to
	 * one it already holds. Asserted through Redirection's own bulk-shaped
	 * calls, which only this suite can make.
	 */
	public function test_a_bulk_operation_over_redirects_sharing_a_source_revalidates_it_exactly_once() {
		$redirects = [];
		foreach ( range( 1, 25 ) as $i ) {
			$redirects[] = $this->arrange_redirect( [ 'url' => '/campaign' ] );
		}

		$this->configure_site();
		foreach ( $redirects as $redirect ) {
			$redirect->disable();
		}

		$this->assertReportsRedirects(
			[ '/campaign/' ],
			'25 redirects sharing one source cost more than one change: the pending changes are no longer merging them.'
		);
	}

	/**
	 * And nothing is capped or collapsed above a threshold: N distinct source
	 * paths cost N entries, whatever N is.
	 *
	 * The number is deliberately larger than any round figure someone would
	 * reach for as a limit. A cap would silently drop revalidations ADR 0004
	 * guarantees no retry for, and collapsing above a threshold would
	 * reintroduce the site-wide stampede ADR 0014 rejected — neither failure
	 * shows up in a batch of three.
	 */
	public function test_a_bulk_delete_over_distinct_sources_is_not_capped() {
		$paths     = [];
		$redirects = [];

		foreach ( range( 1, 120 ) as $i ) {
			$paths[]     = "/offer-$i/";
			$redirects[] = $this->arrange_redirect( [ 'url' => "/offer-$i" ] );
		}

		// More distinct paths than the pending changes' own cap, so the first
		// `PendingChanges::CAP` of them are sent mid-request: caught here, and
		// answered, rather than asked of a front-end that is not there.
		$sent = [];
		add_filter(
			'pre_http_request',
			function ( $preempt, $args ) use ( &$sent ) {
				$body = json_decode( $args['body'] ?? '', true );
				$sent = array_merge( $sent, $body['changes'] ?? [] );

				return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 204, 'message' => 'No Content' ], 'cookies' => [] ];
			},
			10,
			2
		);

		$this->configure_site();
		foreach ( $redirects as $redirect ) {
			$redirect->delete();
		}

		$this->assertSame(
			array_map( [ Change::class, 'redirect' ], $paths ),
			array_merge( $sent, $this->pending_changes()->pending() ),
			'A bulk delete reports one change per distinct source path, uncapped.'
		);
	}

	// The site has the last word
	// ====

	public function test_the_filter_can_decline_a_redirect_revalidation() {
		$this->configure_site();

		add_filter(
			'nextjs_revalidate_should_revalidate_redirect',
			function ( $should_revalidate, $path ) {
				return '/handled-by-the-front-end/' === $path ? false : $should_revalidate;
			},
			10,
			2
		);

		$this->create_redirect( [ 'url' => '/handled-by-the-front-end' ] );
		$this->create_redirect( [ 'url' => '/an-ordinary-redirect' ] );

		$this->assertReportsRedirects( [ '/an-ordinary-redirect/' ] );
	}

	// Assertions
	// ====

	/**
	 * Assert the request holds exactly these redirect changes, one per source
	 * path, in the order they were reported.
	 *
	 * @param string[] $uris    The source paths, from the domain root.
	 * @param string   $message Optional.
	 *
	 * @return void
	 */
	private function assertReportsRedirects( array $uris, $message = '' ) {
		$this->assertPendingChanges( array_map( [ Change::class, 'redirect' ], $uris ), $message );
	}

	// Fixtures
	// ====

	/**
	 * The details Redirection needs to store a redirect, with anything the test
	 * cares about on top.
	 *
	 * @param array $details What this redirect is about.
	 * @return array
	 */
	private function redirect_details( array $details = [] ) {
		return array_merge(
			[
				'url'         => '/a-source-path',
				'match_type'  => 'url',
				'action_type' => 'url',
				'action_data' => [ 'url' => '/a-destination/' ],
				'group_id'    => $this->group_id,
			],
			$details
		);
	}

	/**
	 * Create a redirect through Redirection's own API, which fires its own
	 * create action on the way.
	 *
	 * @param array $details What this redirect is about.
	 * @return Red_Item
	 */
	private function create_redirect( array $details = [] ) {
		$redirect = Red_Item::create( $this->redirect_details( $details ) );

		$this->assertNotWPError( $redirect, 'The fixture redirect could not be created.' );

		return $redirect;
	}

	/**
	 * A redirect that exists before the test's event, and that reported nothing
	 * on its way in.
	 *
	 * An unconfigured site refuses every revalidation, which is what leaves the
	 * pending changes empty for the event the test is actually about — creating
	 * the fixture *after* configuring the site would report its source too, and
	 * identical changes merge into one either way, so the assertion could not
	 * tell the two apart.
	 *
	 * @param array $details What this redirect is about.
	 * @return Red_Item
	 */
	private function arrange_redirect( array $details = [] ) {
		$this->unconfigure_site();

		return $this->create_redirect( $details );
	}

	/**
	 * A redirect as Redirection would have read it back from its table, without
	 * the sanitising its API does on the way in.
	 *
	 * How a source is *stored* is the point of the tests that use this: a row
	 * can hold a query string or a domain, whether it was written by an import,
	 * by an older version of Redirection, or by hand.
	 *
	 * @param array $values The stored values.
	 * @return Red_Item
	 */
	private function redirect_row( array $values = [] ) {
		return new Red_Item( array_merge(
			[
				'id'          => 1,
				'url'         => '/a-source-path',
				'regex'       => 0,
				'status'      => 'enabled',
				'match_type'  => 'url',
				'action_type' => 'url',
				'action_code' => 301,
				'group_id'    => $this->group_id,
			],
			$values
		) );
	}

	/**
	 * Fire the action Redirection fires when a redirect is created or updated,
	 * as its create call site does: the redirect's id, then the redirect.
	 *
	 * @param Red_Item $redirect The redirect as it now is.
	 * @return void
	 */
	private function redirect_updated( $redirect ) {
		do_action( 'redirection_redirect_updated', $redirect->get_id(), $redirect );
	}

	/**
	 * Fire the same action as its update call site does on the versions of
	 * Redirection that carry the previous state: the redirect as it was, then
	 * the redirect as it now is.
	 *
	 * The rows are built rather than saved because what an edit *was* is not
	 * something Redirection keeps: by the time it has stored the new state, the
	 * old one exists only in the argument it hands over.
	 *
	 * @param Red_Item $previous The redirect as it was before the edit.
	 * @param Red_Item $now      The redirect as it is after it.
	 *
	 * @return void
	 */
	private function redirect_edited( $previous, $now ) {
		do_action( 'redirection_redirect_updated', $previous, $now );
	}

	/**
	 * Empty Redirection's redirect table.
	 *
	 * Written as a query rather than through Redirection's API on purpose:
	 * deleting a redirect through the API fires the action this file is about,
	 * so a teardown that used it would report the very paths the next test
	 * asserts on. The groups are left where they are — they are not what a test
	 * arranges, and the tables outlive the class.
	 *
	 * @return void
	 */
	private function reset_redirects() {
		global $wpdb;

		if ( ! class_exists( Red_Item::class ) ) return;

		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}redirection_items`" );
	}
}
