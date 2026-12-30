<?php

namespace NextJsRevalidate\Integrations;

use NextJsRevalidate\Abstracts\Base;
use NextJsRevalidate\Change;
use NextJsRevalidate\Interfaces\Hookable;
use NextJsRevalidate\Traits\WhenPluginsLoaded;
use NextJsRevalidate\Logger;

// Exit if accessed directly.
defined( 'ABSPATH' ) or die( 'Cheatin&#8217; uh?' );

/**
 * The Redirection integration: a redirect changes, its source path revalidates.
 * A regex redirect names no path, so its change says only that redirects changed.
 *
 * A headless front-end resolves a redirect *inside* the cached page of the
 * source path — it asks WordPress "is there a redirect for this path?" while
 * rendering, and caches the answer with the page. So creating, editing,
 * deleting, enabling or disabling a redirect leaves that path answering as it
 * did before, until its cache entry expires on its own. Revalidating the source
 * path is what makes the front-end ask again.
 *
 * Supported, never required: when the Redirection plugin is not there, this
 * registers no hooks at all and the plugin behaves exactly as it did before.
 *
 * See `docs/adr/0014-redirect-changes-revalidate-the-source-path.md`.
 *
 * @property-read \NextJsRevalidate\PendingChanges $pendingChanges The pending
 *                changes of this request, reached through `Base`.
 */
class Redirection extends Base implements Hookable {
	use WhenPluginsLoaded;


	/**
	 * Register the integration's hooks.
	 *
	 * Whether Redirection is there cannot be asked while the plugins are still
	 * being loaded — nothing decides which of the two loads first — so the
	 * question is deferred to `plugins_loaded`, by which time every plugin has
	 * declared itself. Registration assumes no admin context: redirects are
	 * saved through Redirection's own REST routes, where the admin side hooks
	 * never fire.
	 *
	 * Called by the composition root like every other Hookable's, but by name
	 * rather than through the registration loop: this one asks a question the
	 * others do not — whether the plugin it integrates with is installed — and
	 * answers it after everything else has registered.
	 *
	 * @return void
	 */
	public function register_hooks(): void {

		$this->when_plugins_loaded( [$this, 'register_redirect_hooks'] );
	}

	/**
	 * Listen to Redirection's own actions, if Redirection is what this site runs.
	 *
	 * Its post slug monitor needs nothing of its own: it creates its redirects
	 * through the same code path, which fires the same action.
	 *
	 * @return void
	 */
	public function register_redirect_hooks() {

		if ( ! $this->is_redirection_active() ) return;

		add_action( 'redirection_redirect_updated', [$this, 'on_redirect_updated'], 10, 2 );
		add_action( 'redirection_redirect_deleted', [$this, 'on_redirect_deleted'] );
		add_action( 'redirection_redirect_enabled', [$this, 'on_redirect_enabled'] );
		add_action( 'redirection_redirect_disabled', [$this, 'on_redirect_disabled'] );
	}

	/**
	 * Whether the Redirection plugin is running on this site.
	 *
	 * A runtime check and nothing more: this plugin declares no dependency on
	 * Redirection, and an absent integration is inert rather than fatal.
	 *
	 * @return bool
	 */
	private function is_redirection_active() {
		return defined( 'REDIRECTION_VERSION' );
	}

	/**
	 * A redirect was created or updated.
	 *
	 * The second argument is the redirect as it now is, always. The first is
	 * the redirect's id when it comes from Redirection's create call site, and
	 * — on versions before 5.9.0 — the *previous* state of the redirect when it
	 * comes from its update one. That is upstream's API rather than something
	 * to normalise away, so the argument is read for whatever it turns out to
	 * be.
	 *
	 * When the previous state is there it matters: a changed source leaves two
	 * paths stale — the one that should stop redirecting, and the one that
	 * should start — and the previous state is the only thing that knows the
	 * first of them.
	 *
	 * @param mixed $previous The redirect's id, or its state before the update.
	 * @param mixed $redirect The redirect, as it is now.
	 *
	 * @return void
	 */
	public function on_redirect_updated( $previous = null, $redirect = null ) {

		if ( $this->is_redirect( $previous ) ) $this->report_change_of( $previous );

		$this->report_change_of( $redirect );
	}

	/**
	 * A redirect was deleted. The front-end still redirects that path until it
	 * is asked to rebuild it.
	 *
	 * @param mixed $redirect The redirect that was deleted.
	 * @return void
	 */
	public function on_redirect_deleted( $redirect = null ) {
		$this->report_change_of( $redirect );
	}

	/**
	 * A redirect was enabled. Only its id travels with the action, so the
	 * redirect is loaded to find its source.
	 *
	 * @param mixed $id The redirect's id.
	 * @return void
	 */
	public function on_redirect_enabled( $id = null ) {
		$this->report_change_of( $this->get_redirect( $id ) );
	}

	/**
	 * A redirect was disabled.
	 *
	 * By the time this fires the redirect is already stored as disabled, so
	 * asking whether it is enabled would answer "no" for every one of them —
	 * that it stopped being enabled is precisely the change the front-end has
	 * not heard about yet. So that question is not asked here.
	 *
	 * @param mixed $id The redirect's id.
	 * @return void
	 */
	public function on_redirect_disabled( $id = null ) {
		$this->report_change_of( $this->get_redirect( $id ), false );
	}

	/**
	 * Report what a redirect's change leaves stale: its source path, or, for a
	 * regex redirect, that redirects changed.
	 *
	 * @param mixed $redirect        The redirect that changed.
	 * @param bool  $require_enabled Optional. Whether the redirect has to be
	 *                               enabled to be a candidate. Default true.
	 *
	 * @return bool Whether a change was accepted into the pending changes.
	 */
	private function report_change_of( $redirect, $require_enabled = true ) {

		if ( ! $this->is_redirect( $redirect ) ) return false;

		$source = $redirect->get_url();
		$id     = $redirect->get_id();

		// A disabled redirect resolves to nothing, so the answer the front-end
		// holds is already the right one.
		if ( $require_enabled && ! $redirect->is_enabled() ) {
			$this->log_skip( $id, $source, 'it is disabled, so the front-end resolves nothing for it' );
			return false;
		}

		// A regular expression source matches an unbounded set of paths, so none
		// can be named: the change says only that redirects changed. It never
		// escalates to a revalidate all, which would turn a per rule checkbox
		// into a site wide stampede, and the redirect filter, which decides on a
		// path, is not asked.
		if ( $redirect->is_regex() ) {
			return true === $this->pendingChanges->report( Change::redirects() );
		}

		$path = $this->source_path( $source );
		if ( '' === $path ) {
			$this->log_skip( $id, $source, 'it names no path of this site to rebuild' );
			return false;
		}

		/**
		 * Filters whether the given redirect source path is revalidated.
		 *
		 * The escape hatch for a site whose front-end resolves redirects some
		 * other way — from build time configuration, from middleware, from
		 * anywhere a per path revalidation does not reach: return false and the
		 * path is left alone, without the site giving up the revalidations it
		 * does want.
		 *
		 * Applied last, and to every event that reports a source path —
		 * create, update, delete, enable and disable alike, because all five
		 * arrive here. It is asked once per path rather than once per event, so
		 * an update that changes a redirect's source puts the path that stops
		 * redirecting and the one that starts to it independently.
		 *
		 * It declines where the post save filter also admits: a redirect the
		 * rules above turned away has already returned, so returning true
		 * cannot resurrect it. A regex redirect is never put to it: there is no
		 * path to hand over. `nextjs_revalidate_change` is what drops its
		 * change. See ADR 0014.
		 *
		 * @param bool   $should_revalidate Whether to revalidate the source path.
		 * @param string $path              The source path, normalised.
		 * @param object $redirect          The redirect the path is the source of.
		 */
		if ( ! apply_filters( 'nextjs_revalidate_should_revalidate_redirect', true, $path, $redirect ) ) {
			$this->log_skip( $id, $source, 'a filter declined the revalidation of ' . $path );
			return false;
		}

		// A bulk operation fires these actions once per redirect, and several
		// redirects can share one source, so the same path arrives here many
		// times over. It costs one change however often it does: identical
		// changes merge in the pending changes. Remembering the paths here
		// instead would be a second answer to the same question, and one that
		// outlives the changes it describes — a path reported, delivered at the
		// cap, and made stale again within one long running process would be
		// skipped on the strength of the revalidation that already happened.
		//
		// No `is_configured()` guard either: the pending changes refuse an
		// unconfigured site at the door, and log the refusal.
		//
		// The source already names a path from the *domain* root: Redirection
		// matches its redirects against the request uri, and its post slug
		// monitor stores the path component of a post's permalink, so on a site
		// served from a directory that directory is part of every source it
		// holds. That is exactly what a change's `uri` is, so the path is
		// reported as it stands rather than composed into anything.
		return true === $this->pendingChanges->report( Change::redirect( $path ) );
	}

	/**
	 * The path a redirect source names, in the form post permalinks take on
	 * this site.
	 *
	 * A source can be stored as a bare path, with a query string, or as the
	 * full url someone pasted; all three name one path, and the query string
	 * and the domain are dropped to find it. The site's trailing slash
	 * convention is applied last because the front-end keys on the exact path
	 * string while Redirection matches either form — an unnormalised path would
	 * report a change that silently matches nothing, and under ADR 0004
	 * nothing retries it.
	 *
	 * @param mixed $source The redirect's source, as Redirection stored it.
	 * @return string The path, or an empty string when the source names none.
	 */
	private function source_path( $source ) {

		if ( ! is_string($source) ) return '';

		$source = trim( $source );
		if ( '' === $source ) return '';

		$path = wp_parse_url( $source, PHP_URL_PATH );
		if ( ! is_string($path) || '' === $path ) return '';

		$path = user_trailingslashit( '/' . ltrim( $path, '/' ) );

		// The bare site root is not a source path this integration acts on.
		return '/' === $path ? '' : $path;
	}

	/**
	 * The redirect of the given id, when there is one.
	 *
	 * @param mixed $id The redirect's id.
	 * @return object|null
	 */
	private function get_redirect( $id ) {

		// Redirection requires this class from its own main file, so it is there
		// whenever the constant these hooks registered on is — the check is what
		// keeps that true for anything else that fires the action. The class is
		// named rather than referenced statically because PHPStan analyses this
		// plugin on its own, where `Red_Item` is a class that does not exist.
		if ( ! class_exists( 'Red_Item' ) ) return null;

		$redirect = call_user_func( ['Red_Item', 'get_by_id'], intval( $id ) );

		return $this->is_redirect( $redirect ) ? $redirect : null;
	}

	/**
	 * Whether the given value is a redirect this integration can read.
	 *
	 * Asked of the object rather than of its class on purpose. Redirection is
	 * moving its classes into a namespace, keeping the old names as aliases,
	 * and what this integration depends on is the handful of methods below
	 * rather than where the class ended up.
	 *
	 * @param mixed $value
	 * @return bool
	 */
	private function is_redirect( $value ) {

		if ( ! is_object($value) ) return false;

		foreach ( ['get_id', 'get_url', 'is_regex', 'is_enabled'] as $method ) {
			if ( ! method_exists( $value, $method ) ) return false;
		}

		return true;
	}

	/**
	 * Record a redirect that reported nothing, and why.
	 *
	 * The only place a skip is reported: the redirect is saved through
	 * Redirection's own REST routes from an admin that never reloads the page,
	 * so an admin notice would surface on some later, unrelated screen.
	 *
	 * @param int    $id     The redirect's id.
	 * @param mixed  $source The redirect's source.
	 * @param string $why    Why nothing was reported for it.
	 *
	 * @return void
	 */
	private function log_skip( $id, $source, $why ) {
		Logger::log(
			sprintf(
				'↪️ Redirect #%d not revalidated (source: %s) — %s',
				$id,
				is_string($source) ? $source : gettype($source),
				$why
			),
			__FILE__
		);
	}
}
