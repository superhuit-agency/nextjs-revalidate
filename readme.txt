=== Next.js Revalidate ===
Contributors: kuuak
Tags: Next.js, Nextjs, Next, Cache, revalidate, Purge
Requires at least: 5.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.1.1
license: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

=== Description ===

Tells a Next.js front-end which WordPress content changed — posts, menus,
templates, redirects — so it can revalidate whatever it cached from it. Changes
are reported as they happen, on save, and on demand from the admin.

The plugin reports changes as WordPress sees them and never names the
front-end's cache tags: which cache entries a change expires is the front-end's
decision, made in one route handler.

Each request that changes something ends with one request to the front-end:

```
POST {revalidate domain}{revalidate path}
Authorization: Bearer <secret>
Content-Type: application/json

{ "version": 2, "changes": [ { "subject": "post", "id": 42, "type": "post", "before": { "uri": "/hello/" }, "after": { "uri": "/hello-world/" } } ] }
```

A site that sends `Authorization` as an extra header — basic auth is one — sends
it in place of the `Bearer` one, and the secret in `X-Nextjs-Revalidate-Secret`.

The subjects are `post`, `redirect`, `redirects`, `path`, `menu`, `templates` and `all`. Any
2xx answer is a success. The full contract — every field, when it is `null`, the
two rules that let it grow, and a reference Next.js route in TypeScript — is in
the plugin's README on GitHub:
https://github.com/superhuit-agency/nextjs-revalidate#the-front-end-contract

The domain and the secret are required. The revalidate path (default
`/api/revalidate`) is optional, for an app that routes its endpoint elsewhere.

**Extra headers** (optional) are names and values sent with every request to the
front-end, to get through a protection in front of it, such as
`x-vercel-protection-bypass`. A saved value is never shown again. Basic-auth
credentials typed into the revalidate domain are stored as an `Authorization`
extra header and stripped from the domain.

Values are encrypted in the database, with a key from the
`NEXTJS_REVALIDATE_ENCRYPTION_KEY` constant of `wp-config.php` when it is
defined, and from WordPress's salts otherwise. Without the constant, changing the
salts loses the values. A site holding a value it cannot decrypt refuses every
revalidation until it is typed again or removed.

Sites upgrading from 1.6.x had a single, fully-qualified revalidate URL. It is
split into a domain and a path automatically on the first admin request after
the upgrade, custom paths and all.

The saved secret is never sent back to the settings screen: leave its field
empty to keep it, or tick Remove to clear it. The log viewer shows it, and the
extra header values, as `***`. WordPress's own All Settings screen
(`/wp-admin/options.php`) still shows the secret, to administrators on a single
site and to super admins on a network.

**Upgrading from 1.x changes the request the front-end receives.** Deploy 2.0
together with the matching change to the Next.js route; see the 2.0.0 changelog
below.

== Integrations ==

An integration is a third-party plugin whose changes this plugin reacts to when
that plugin is present. This plugin supports an integration; it never requires
one. With that plugin absent nothing registers, no feature here needs it, and
the revalidation of the site's posts is unaffected either way.

= Redirection =

A headless front-end resolves a redirect inside the cached page of the path it
redirects *from*, so a redirect change leaves that path answering as it did
before until its cache entry expires. With the
[Redirection](https://wordpress.org/plugins/redirection/) plugin active, this
plugin reports a `redirect` change for the redirect's source path whenever a
redirect changes. A regex redirect reports `redirects` instead, see below. The
changes that trigger a report:

1. A redirect is created.
2. A redirect is edited.
3. A redirect is deleted.
4. A redirect is enabled.
5. A redirect is disabled.

Installing Redirection switches the behaviour on, and removing it switches it off
again; neither can break the revalidation of posts, and there is no setting to
turn the integration on or off.

Editing a redirect's *source* revalidates the path that stops redirecting as well
as the new one, on Redirection versions whose update action carries the
redirect's previous state. Redirection 5.9.0 and later pass the redirect's id
instead, where only the new source path is revalidated and the old one keeps
redirecting until its own cache entry expires.

Only an enabled redirect is reported. Disabling one is the single exception that
does not ask whether it is enabled, because that it stopped being enabled is
itself the change the front-end has not heard about yet.

**A redirect whose source is a regular expression reports
`{ "subject": "redirects" }`.** It matches an unbounded set of paths, so none can
be named: the change says only that redirects changed, and the front-end expires
what it cached from redirect lookups, cached 404s included. Any number of them in
one request is one change, and it never escalates to a revalidate all. One gap:
on Redirection 5.9.0 and later, a regex source edited into a literal one reports
the new path only.

Reasons a redirect reports nothing, each recorded in the plugin's log file and
nowhere else, and only while **Enable logs** is switched on under the **Debug**
tab of *Settings → Next.js Revalidate* — the file's path is shown beneath that
switch:

1. The redirect is disabled. Creating, editing, deleting or enabling one that is
   stored as disabled changes nothing the front-end resolves for its source;
   disabling one is the exception, and does revalidate.
2. Its source names no path to rebuild — it is empty, it is not a URL a path can
   be read out of, or it is the bare site root.
3. A filter declined that path. See below.
4. The site is unconfigured, so the change is refused: the revalidate domain
   or the secret is missing, nothing is sent, and nothing will be until both
   are filled in.

Each of them is one line of the same shape, so the whole set is one grep away:

```
[2026-04-28 11:04:07]	[INFO]	[Redirection.php] ↪️ Redirect #12 not revalidated (source: ^/blog/(.*)) — it is disabled, so the front-end resolves nothing for it
```

A redirect that *is* revalidated writes no line at that point. Its change is
sent when the request that saved it ends, and the log line — revalidated, or
failed — comes from that delivery.

A bulk operation — deleting, enabling or disabling many redirects at once, or an
import creating them — reaches this plugin once per redirect, and reports one
change per **distinct** source path: redirects sharing a source cost a single
change. Regex redirects add one `redirects` change between them. Nothing is
capped. The changes are sent when the request that made them
ends — in one request to the front-end, or in several of up to 100 changes each
when a long request, such as an import, produces more.

== Filters ==

= nextjs_revalidate_should_revalidate_redirect =

Filters whether a redirect's source path is revalidated. Return `false` to leave
the path alone — the escape hatch for a site whose front-end resolves redirects
some other way, from build-time configuration, from middleware, or from anywhere
a per-path revalidation does not reach. A site can decline a redirect
revalidation this way without deactivating the plugin or losing the revalidation
of its posts. It is not asked about a regex redirect, which has no path: drop
its `redirects` change with `nextjs_revalidate_change`.

```php
add_filter( 'nextjs_revalidate_should_revalidate_redirect', function( $should_revalidate, $path, $redirect ) {
	if ( 0 === strpos( $path, '/legacy/' ) ) return false;
	return $should_revalidate;
}, 10, 3 );
```

It receives whether the path is to be revalidated, the normalised source path,
and the redirect itself as Redirection's own `Red_Item`. It is applied last and
asked once per path, so an edit that changes a redirect's source puts the old
path and the new one to it separately, and either can be declined on its own.

The filter declines; it cannot admit. A redirect that was never a candidate — a
disabled one that was edited, say — returns before the filter is reached, so
returning `true` there revalidates nothing.

= nextjs_revalidate_log_max_size =

Filters the size, in bytes, at which the log file is rotated: a line written to
a log at or past it first renames the log to its one archive beside it,
replacing the previous archive, and then starts a new log. The default is 5 MB.
Return `0` or less to never rotate. An integer written as a string of digits,
such as `'1048576'`, counts as one; anything else, such as `'10MB'`, falls back
to the default. Asked only as a line is written, so a site with logging off
never rotates.

```php
add_filter( 'nextjs_revalidate_log_max_size', function( $bytes ) {
	return 20 * MB_IN_BYTES;
} );
```

== Changelog ==

= Unreleased =

* Added: a regex redirect in Redirection reports `{ "subject": "redirects" }`
  when it is created, edited or deleted while enabled, and when it is enabled or
  disabled, so the front-end can expire its redirect lookups and cached 404s.
* Act on it: a site that declines every redirect with
  `nextjs_revalidate_should_revalidate_redirect` now receives this change, as
  that filter is not asked about it. To drop it, return `false` from
  `nextjs_revalidate_change` when `$change['subject']` is `redirects`.
* Added: the `nextjs_revalidate_routing_setting_options` filter, with which a
  site names its own options that move paths, such as `woocommerce_permalinks`,
  so changing one revalidates the whole site, or removes one of WordPress's.
* Added: extra headers, a list of names and values sent with every request to the
  front-end, encrypted in the database, so a front-end behind Vercel Deployment
  Protection, Cloudflare Access or a proxy can be revalidated without code.
* Changed: basic-auth credentials leave the revalidate domain. The upgrade, and
  any later save, turn them into an `Authorization` extra header. The request
  sent is the same.
* Changed: the warning for a 401 or 403 names both causes, the secret and a
  protection in front of the front-end.
* Changed: the saved revalidate secret is no longer sent back to the settings
  screen. A blank field keeps it, and a Remove control clears it. The log viewer
  redacts it and the extra header values. WordPress's All Settings screen
  (`/wp-admin/options.php`) still shows it to administrators (super admins on a
  network).
* Act on it: rolling back to 2.1 loses basic auth until the credentials are typed
  into the revalidate domain again. On a site whose salts change, define
  `NEXTJS_REVALIDATE_ENCRYPTION_KEY` in `wp-config.php`.

= 2.1.1 =

* Fixed: changing a routing setting — the permalink structure, the category or
  tag base, the front page or the posts page, the posts per page, or Polylang's
  default language and URL modifications — reports a revalidate all of the whole
  site, so the front-end stops serving the paths it moved. Saving the Permalinks
  or the Reading screen, or Polylang's URL modifications, reported nothing, and a
  change of Polylang's default language only a settings change. With no timer
  on the front-end, pages cached at old paths stayed stale until an operator ran
  revalidate all.
* Act on it: a front-end that added the front page options (`show_on_front`,
  `page_on_front`, `page_for_posts`) to `nextjs_revalidate_site_setting_options`
  as a stopgap may remove them. Keeping them only adds a settings change beside
  the revalidate all.

= 2.1.0 =

New subjects and fields in the request to the front-end, which a route written
for 2.0 ignores. The contract version stays 2. A site whose revalidate domain has
basic-auth credentials has to read the secret from a new header: see the first
two entries. The full notes are in CHANGELOG.md on GitHub.

* Fixed: a front-end behind basic auth, with its credentials in the revalidate
  domain, is reached again. Since 2.0.0 the secret's `Authorization: Bearer`
  header took the place of the credentials, so such a front-end answered every
  delivery 401. For a domain with credentials, the plugin now sends them as
  `Authorization: Basic`, and the secret in `X-Nextjs-Revalidate-Secret`. A
  307 or a 308 to the front-end's own origin whose `Location` is an absolute
  URL, as a proxy rewriting `Location` sends it, now keeps the credentials too,
  as a `Location` that is a path already did. A domain without credentials
  sends what 2.0 sent.
* Act on it: a revalidate domain that still has credentials its front-end no
  longer checks gets a 401 from 2.1.0, because the secret is no longer in
  `Authorization` there. Before upgrading, update the route to read
  `X-Nextjs-Revalidate-Secret` first, as the README's reference route does, or
  take the credentials out of the domain.
* Fixed: a Simple Custom Post Order drag and drop is read the way that plugin
  reads it, by hand, rather than with `parse_str()`. On a host whose
  `max_input_vars` is lower than the number of posts dragged, `parse_str()`
  stopped at the limit with a warning: printed with `display_errors` on, it broke
  the drag and drop's answer, and the posts past the limit were never reported.
  A list whose `[]` arrives percent-encoded is read too.
* Fixed: the Simple Custom Post Order and Nested Pages integrations read a
  reorder request only when it carries the plugin's own nonce. They looked up
  every post a drag and drop named before the plugin checked its nonce, so any
  logged-in user, a subscriber included, could have as many posts looked up as
  one request named, although the plugin then refused it.
* Fixed: trashing or permanently deleting a parent page reports each descendant
  whose URI that moved, from its old URI to its new one, as a save that renames
  or moves the parent already did. Before, only the parent was reported, and
  deleting a parent already in the trash reported nothing.
* Fixed: revalidate all, opened with no referer such as from a bookmarked
  link, raised an `Undefined array key "post"` warning. Where warnings are
  displayed, it broke the redirect back and left a page of warnings instead of
  the notice.
* Added: a `term` change. Creating, editing or deleting a term of a
  revalidatable taxonomy reports its slug and archive URI before and after,
  with each descendant whose archive moved, and the default term a delete moved
  posts into. A term's change never reports the posts in it: tag whatever shows
  a term with that term's tag. The reference route tags it `term:{id}`.
* Added: `terms` on each side of a post change — the post's terms in
  revalidatable taxonomies — so the front-end reaches the archives a post
  joined and the ones it left. A post's terms written with no save, by an
  import, a plugin or Polylang's synchronisation, are now reported as that
  post's change.
* Added: the Debug tab shows the end of the log file while logging is on — its
  last 200 lines, with how many lines the file holds and how big it is. Refresh
  reads it again without reloading the page, and Live refresh does so every
  five seconds. With logging off the tab is unchanged.
* Added: the log file is rotated at 5 MB, keeping one archive. A line written
  to a log at or past the limit first renames it to
  `nextjs-revalidate-<suffix>.1.log` beside it, replacing the previous archive,
  then starts a new log. The `nextjs_revalidate_log_max_size` filter changes the
  limit; `0` or less never rotates. The Debug tab's viewer continues into the
  archive when the log is short.
* Changed: with Polylang, its `language` taxonomy is no longer revalidated as
  a taxonomy. A language is a site setting, reported as a settings change, so it
  is not reported as a term, not listed in a post's terms, and no longer named
  by revalidate all of a post type. The Polylang integration declines it through
  the `nextjs_revalidate_should_revalidate_taxonomy` filter, which a site can
  use to admit it again.

= 2.0.0 =

2.0 changes the request the plugin sends to the front-end, and nothing else a
site's PHP relies on. Deploy it together with the matching change to the Next.js
route. The full notes are in CHANGELOG.md on GitHub.

* Changed (breaking): the request to the front-end. 1.x sent
  `GET {url}?path=…&secret=…` once per path; 2.0 sends one `POST` per request
  that changed something, with the secret in an `Authorization: Bearer` header
  and a JSON body `{ "version": 2, "changes": [ … ] }` describing what changed —
  a post (before and after), a redirect, a path, a menu, the templates, or a
  revalidate all. Which cache tags a change expires is the front-end's decision.
  Any 2xx is a success, and the timeout is five seconds. A `uri` is always a
  path, without a query string. See the README's front-end contract and its
  reference route.
* Removed: the FSE revalidate path and "Revalidate on FSE update" settings — the
  templates are reported on the one route like every other change — and the "On
  menu update" post-type switches — a menu save reports one menu change. Their
  stored values are deleted on upgrade.
* Retired: the `nextjs_revalidate_purge_action_permalink` filter. A post change
  carries no permalink to rewrite, so it is no longer applied, and a site still
  hooking it is told so under `WP_DEBUG`. Move the callback to the new
  `nextjs_revalidate_change` filter, which can alter or drop any change.
* Deprecated until 3.0: `nextjs_revalidate_purge_url()` for
  `nextjs_revalidate_path()`, `nextjs_revalidate_schedule_purge_url()` for
  `nextjs_revalidate_schedule_path()`, and the
  `nextjs_revalidate_purge_should_revalidate_post_on_save` filter for
  `nextjs_revalidate_should_revalidate_post`. The old names still work, and warn
  under `WP_DEBUG`. `$priority` is accepted and ignored.
* Removed: the revalidation queue, its table, its cron and its Queue tab.
  Changes are sent when the request that produced them ends. On upgrade, each
  site's queue table is dropped and its cron unscheduled; paths still waiting in
  it are dropped rather than sent, and their number is written to the log. A
  deploy starts the front-end's cache afresh, so none of them is stale there.
* Added: a block menu saved, trashed, restored or deleted in the Site Editor
  reports a menu change, carrying its post ID. 1.x reported nothing for one.
* Added: a site setting saved — the site title, the tagline, the date and time
  formats, the site icon, the site language — reports a settings change, and so
  do Yoast SEO's SEO defaults and Polylang's languages when those plugins are
  active. The `nextjs_revalidate_site_setting_options` filter decides which
  options count. 1.x reported none of these.
* Added: renaming or moving a parent page reports every descendant whose URI
  moved. With Polylang's synchronisation on, a save reports the post's
  translations too. The
  `nextjs_revalidate_dependent_posts` filter adds a post whose permalink a theme
  builds from another, and `nextjs_revalidate_post()` reports one a term moved.
* Added: Nested Pages and Simple Custom Post Order integrations. A drag and drop
  reports each post it reordered or moved under another parent, and ticking or
  unticking a type in Simple Custom Post Order's settings reports that type.
* Added: the site logo and Polylang's string translations are site settings, and
  `nextjs_revalidate_site_setting_options` takes a prefix ending in `*` for
  options stored once per language.
* Changed: the admin says "Revalidate" where it said "Purge", in English and in
  French, and the plugin is named Next.js Revalidate.
= 1.7.0 =

* Added: the Redirection integration. Creating, editing, deleting, enabling or
  disabling a redirect enqueues a revalidation of its source path, so a headless
  front-end stops serving the cached page that resolved the old answer. Editing a
  source revalidates the old path as well as the new one, on Redirection versions
  whose update action carries the redirect's previous state. Redirects whose
  source is a regular expression are skipped. Redirection is supported and never
  required: with it absent the plugin is unchanged.
* Added: the `nextjs_revalidate_should_revalidate_redirect` filter, for a site
  whose front-end resolves redirects some other way.
* Added: the `nextjs_revalidate_show_unconfigured_notice` filter, for a site
  that is unconfigured on purpose, such as a network's staging subsite. Returning
  `false` hides the unconfigured notice on every admin screen, and hides the
  degraded notice in the block editor, where it stands in for the unconfigured
  one. The site still refuses and logs every revalidation, and a configured
  site's notices are unchanged.
* Changed: the plugin now requires WordPress 5.6, not 5.0. `wp_after_insert_post`
  — the hook a save revalidates from — has only existed since 5.6, so on 5.0
  through 5.5 the plugin activated and showed every admin screen, and saving a
  post silently revalidated nothing. The declared requirement now matches what
  the code needs, and from WordPress 5.2 on, WordPress itself refuses the
  activation below it.
* Fixed: permanently deleting a post now revalidates its path. Only trashing did
  before, so a post deleted outright — "Delete Permanently", `wp_delete_post()`,
  or `wp post delete` on a custom post type — left the front-end serving its
  cached page indefinitely. A post already in the trash is unchanged: trashing it
  revalidated that page, so emptying the trash enqueues nothing.
* Fixed: unpublishing a post to Pending Review, re-scheduling it to a future
  date, or moving it to a status an editorial workflow plugin registers now
  revalidates its page. Only draft and trash did before, so the front-end kept
  serving the page indefinitely. A private post moved out of private is covered
  the same way.
* Changed: the REST routes answer a failure status when nothing was queued. Every
  failed request answered 207 Multi-Status before, which is a success class — so
  a deploy hook or a CI job checking the status was told a revalidation it never
  got was fine. A request in which nothing was accepted now answers 400 when the
  items were unreadable, 503 when the site is unconfigured and 500 when a queue
  write failed; 207 is left to a batch in which some items were accepted and some
  were not, and a request whose items were all accepted still answers 200. The
  routes are documented in the README for the first time. An entry of a batch's
  `items` that is not an object is now reported as an item with no path rather
  than skipped, so it can no longer vanish from a batch that answered 200.
* Fixed: the revalidation queue's table is now created on standard MySQL. Its
  unique key was declared over a `TEXT` column with no prefix length, which only
  MariaDB accepts — everywhere else the `CREATE TABLE` was refused outright, the
  site was left with no queue table at all, and every revalidation it enqueued
  failed silently. The key now sits on a fixed-width hash of the permalink, so
  the deduplication the queue depends on means the same thing on every database.
  An existing table is migrated to that shape on the first admin request or the
  first revalidation after the upgrade, whichever comes first, carrying whatever
  it was holding; a site that never managed to create one gets it there too. A
  table that cannot be created or migrated is now reported in the log. Two
  permalinks differing only in case are now queued as the two paths they are.
* Fixed: the settings are now cleaned up when they are saved. They used to be
  stored exactly as typed, so a domain pasted in with a trailing space, or a
  secret copied out of a `.env` file with its line break, left a site that looked
  configured and failed every revalidation with nothing on screen saying why.
  The domain, the paths and the secret are trimmed, and a pasted `?query` or
  `#fragment` is dropped from the domain and the paths. A domain that is not an
  `http://` or `https://` address is not saved: the settings screen says so,
  and the domain saved before is kept. The secret is read trimmed wherever it is
  used — sent to both endpoints, and checked on the REST routes — so a secret
  saved with whitespace before this release works without being saved again.
