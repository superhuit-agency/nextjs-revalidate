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
 * WordPress's own are always on the list. A site names its own — an option a
 * plugin or theme stores that moves paths, such as `woocommerce_permalinks` —
 * through `nextjs_revalidate_routing_setting_options`, which can add to the
 * list but not take from it.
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
	 * @param string $option The option's name.
	 * @return bool
	 */
	public static function is_routing_setting( string $option ): bool {
		return in_array( $option, self::options(), true );
	}

	/**
	 * The routing settings: WordPress's own, and those the site names.
	 *
	 * The list is read every time an option changes rather than once at load,
	 * so a filter added late — by a theme, or by a plugin waiting for
	 * `plugins_loaded` — still counts.
	 *
	 * @return string[]
	 */
	public static function options(): array {

		/**
		 * Filters which options are routing settings: values that decide which
		 * content lives at which path, whose change reports a revalidate all of
		 * the whole site.
		 *
		 * Add an option a plugin or theme stores that moves paths, such as
		 * `woocommerce_permalinks`. Names whole options only. WordPress's own
		 * stay routing settings whatever is returned: a front-end that must not
		 * rebuild on one drops the change through `nextjs_revalidate_change`.
		 *
		 * @param string[] $option_names The routing setting options WordPress owns.
		 */
		$filtered = apply_filters( 'nextjs_revalidate_routing_setting_options', self::OPTIONS );

		// The docblock above is what a callback is given, not what it is held
		// to return. One that returns something else must not fatal every
		// option write on the site: what is not a list names nothing beyond
		// WordPress's own, and what is not a name is dropped.
		/** @var mixed $names */
		$names = $filtered;
		if ( ! is_array( $names ) ) return self::OPTIONS;

		$options = self::OPTIONS;
		foreach ( $names as $name ) {
			if ( ! is_string( $name ) || '' === $name ) continue;
			if ( in_array( $name, $options, true ) ) continue;

			$options[] = $name;
		}

		return $options;
	}
}
