<?php

namespace NextJsRevalidate;

use NextJsRevalidate\Abstracts\Base;
use NextJsRevalidate\Interfaces\Hookable;

// Exit if accessed directly.
defined( 'ABSPATH' ) or die( 'Cheatin&#8217; uh?' );

/**
 * The **routing settings** WordPress stores as options, as a producer of
 * revalidate all changes.
 *
 * A routing setting decides which content lives at which path: the permalink
 * structure, the category and tag bases, the front page and the posts page,
 * the posts per page. One reports a revalidate all of the whole site when it is
 * added, updated to a different value, or deleted — whether or not the new
 * value moves a path in practice; however many a request saves, the pending
 * changes hold one.
 *
 * Not a site setting: expiring the tag every page carries does not fix pages
 * cached at paths that no longer hold them, "not found" answers cached at
 * paths that now do, or listings paginated by the old page size. A rewrite
 * flush from any other cause is not one either — plugins flush on activation
 * and on registering a post type.
 *
 * Which options are routing settings is what
 * `nextjs_revalidate_routing_setting_options` returns: WordPress's own by
 * default, to which a site adds an option of its own that moves paths, such as
 * `woocommerce_permalinks`, or from which it removes one.
 *
 * Polylang's routing settings are its integration's to report. See
 * `docs/adr/0044-a-routing-setting-reports-a-revalidate-all.md`.
 *
 * @property PendingChanges $pendingChanges The pending changes, from the composition root.
 */
class RoutingSettings extends Base implements Hookable {

	/**
	 * The routing settings WordPress owns.
	 */
	const OPTIONS = [
		'permalink_structure',
		'category_base',
		'tag_base',
		'show_on_front',
		'page_on_front',
		'page_for_posts',
		'posts_per_page',
	];

	public function register_hooks(): void {
		// WordPress fires none of these for an update to the value an option
		// already holds, so an unchanged save reports nothing on its own.
		add_action( 'added_option',   [$this, 'on_option_change'], 10, 1 );
		add_action( 'updated_option', [$this, 'on_option_change'], 10, 1 );
		add_action( 'deleted_option', [$this, 'on_option_change'], 10, 1 );
	}

	/**
	 * An option was added, updated to a different value, or deleted.
	 *
	 * @param mixed $option The option's name.
	 * @return void
	 */
	public function on_option_change( $option ) {
		if ( ! is_string( $option ) || ! self::is_routing_setting( $option ) ) return;

		$this->pendingChanges->report( Change::all() );
	}

	/**
	 * Whether an option is a routing setting.
	 *
	 * The list is read every time an option changes rather than once at load,
	 * so a filter added late still counts.
	 *
	 * @param string $option The option's name.
	 * @return bool
	 */
	private static function is_routing_setting( string $option ): bool {

		/**
		 * Filters which options are routing settings: values that decide which
		 * content lives at which path, whose change reports a revalidate all.
		 *
		 * Add an option that moves paths; remove one of WordPress's own that
		 * moves none on your front-end. An entry ending in `*` names every
		 * option starting with what comes before it; a bare `*` names none.
		 *
		 * @param string[] $option_names The routing setting options, and prefixes.
		 */
		$filtered = apply_filters( 'nextjs_revalidate_routing_setting_options', self::OPTIONS );

		// Unlike the site settings, which name nothing then: a callback that
		// returns no list must not silently stop a permalink change from being
		// reported, which would leave the whole site stale.
		/** @var mixed $options */
		$options = $filtered;
		if ( ! is_array( $options ) ) $options = self::OPTIONS;

		return SiteSettings::is_named( $option, $options );
	}
}
