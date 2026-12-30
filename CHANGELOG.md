# Changelog

What changed in each release of Next.js Revalidate, newest first, and what a
site has to do about it. Releases before 2.0.0 are listed in the changelog of
[`readme.txt`](readme.txt).

## 2.2.0

Contract version **2**, unchanged.

- **Added:** a **regex redirect** in Redirection reports
  `{ "subject": "redirects" }` when it is created, edited or deleted while
  enabled, and when it is enabled or disabled, so the front-end can expire its
  redirect lookups and cached 404s
  ([ADR 0014](docs/adr/0014-redirect-changes-revalidate-the-source-path.md),
  #207).
- **Act on it:** a site that declines every redirect with
  `nextjs_revalidate_should_revalidate_redirect` now receives this change, as
  that filter is not asked about it. To drop it, return `false` from
  `nextjs_revalidate_change` when `$change['subject']` is `redirects`.
- **Added:** **extra headers**, a per-site list of names and values sent with
  every request to the front-end, probes and followed redirects included, so a
  front-end behind Vercel Deployment Protection, Cloudflare Access or a proxy can
  be revalidated without code. Values are encrypted in the database and never
  shown again. A value that cannot be read refuses every revalidation, and a
  notice, in the block editor too, names the header
  ([ADR 0045](docs/adr/0045-a-site-adds-its-own-headers-encrypted-at-rest.md),
  #228).
- **Added:** the `nextjs_revalidate_routing_setting_options` filter, with which a
  site names its own **routing settings**, such as `woocommerce_permalinks`, so
  that changing one reports a revalidate all, or removes one of WordPress's
  ([ADR 0044](docs/adr/0044-a-routing-setting-reports-a-revalidate-all.md),
  #223).
- **Changed:** basic-auth credentials leave the **revalidate domain**. The
  upgrade, and any later save, turn them into an `Authorization` extra header.
  The request sent is the same.
- **Changed:** the warning for a 401 or 403 names both causes, the secret and a
  protection in front of the front-end.
- **Changed:** the saved revalidate secret is no longer sent back to the settings
  screen. A blank field keeps it, and a **Remove** control clears it. The log
  viewer redacts it and the extra header values; the log file is unchanged.
  WordPress's All Settings screen (`/wp-admin/options.php`) still shows the
  secret, to administrators on a single site and to super admins on a network
  (#229).
- **Act on it:** rolling back to 2.1 loses basic auth until the credentials are
  typed into the revalidate domain again. On a site whose salts change, define
  `NEXTJS_REVALIDATE_ENCRYPTION_KEY` in `wp-config.php`.

## 2.1.1

Contract version **2**, unchanged: a routing setting reports the `all` change
an operator's revalidate all already sends.

- **Fixed:** changing a **routing setting** reports a revalidate all of the
  whole site, `{ "subject": "all" }`, so the front-end stops serving the paths
  it moved. WordPress's are `permalink_structure`, `category_base`, `tag_base`,
  `show_on_front`, `page_on_front`, `page_for_posts` and `posts_per_page`:
  saving the Permalinks or the Reading screen reported nothing. Polylang's are
  `default_lang`, `hide_default`, `force_lang`, `rewrite`, `domains` and
  `redirect_lang`: its URL modifications reported nothing, and a change of
  default language only a `settings` change, which does not fix the paths it
  moves. Since a front-end caches until a change expires its entries, with no
  timer, pages cached at old paths, "not found" answers cached at paths that now
  hold content, and listings paginated by the old page size stayed stale until
  an operator ran revalidate all. One `all` is reported per request however
  many routing settings were saved, and Polylang's are compared, before
  delivery, with what its option held, so a save from its settings page, its
  REST route or its Languages screen is caught
  ([ADR 0044](docs/adr/0044-a-routing-setting-reports-a-revalidate-all.md),
  #172).
- **Act on it:** a front-end that added `show_on_front`, `page_on_front` or
  `page_for_posts` to
  [`nextjs_revalidate_site_setting_options`](README.md#nextjs_revalidate_site_setting_options)
  as [ADR 0037](docs/adr/0037-a-settings-change-reports-what-every-page-renders.md)'s
  stopgap may remove them. Keeping them only adds a `settings` change beside the
  `all`.

## 2.1.0

Contract version **2**, unchanged: everything added below is a new subject or a
new field, which a front-end written for 2.0 ignores (rule 1 of the
[front-end contract](README.md#two-rules)) — except on a site whose revalidate
domain has basic-auth credentials, which has to read the secret from a new
header (the **Act on it** entry below).

- **Fixed:** a front-end behind basic auth, with its credentials in the
  revalidate domain (`https://user:pass@staging.example.com`), is reached again.
  Since 2.0.0 every request carried `Authorization: Bearer <secret>`, which
  replaced the `Authorization: Basic` header the transport would have built from
  the domain's credentials — on the fsockopen transport they were never sent at
  all — so the front-end answered every delivery and every probe 401. For a
  domain with credentials, the plugin now sends them itself as
  `Authorization: Basic`, percent-decoded, and the secret, bare, in
  `X-Nextjs-Revalidate-Secret`, on every hop of a followed redirect. A 307 or a
  308 to the same origin whose `Location` is an absolute URL — the shape a proxy
  rewriting `Location` answers with — now keeps the domain's credentials too, as
  one whose `Location` is a path already did; a `Location` naming credentials of
  its own keeps them, and a redirect to another origin is still not followed
  (#184). A domain without credentials sends exactly what 2.0 sent
  ([ADR 0042](docs/adr/0042-a-domain-with-credentials-moves-the-secret-to-its-own-header.md),
  #199). The README's reference route reads `X-Nextjs-Revalidate-Secret` first,
  then `Authorization: Bearer`.
- **Act on it:** a revalidate domain that **still has credentials its front-end
  no longer checks** — basic auth lifted, or never checked on the revalidate
  route — worked on 2.0, because `Bearer` reached a route that read only
  `Authorization`. From 2.1.0 its secret arrives in
  `X-Nextjs-Revalidate-Secret`, and that route answers 401. **Before
  upgrading**, either update the route to read the new header, as the
  [front-end contract](README.md#the-request) says, or take the credentials out
  of the domain.
- **Fixed:** a Simple Custom Post Order drag and drop is read whole. Its list of
  posts was read with `parse_str()`, which stops at `max_input_vars` and warns
  as it does. On a host whose limit is lower than the number of posts dragged,
  the warning — printed with `display_errors` on — broke the JSON the drag and
  drop answers with, and the posts past the limit were never reported. The list
  is now read by hand, the way Simple Custom Post Order 2.8.9 reads it, so the
  posts reported are the ones it writes; a list whose `[]` arrives
  percent-encoded is read too (#186).
- **Fixed:** a reorder request is read only when it carries the plugin's own
  nonce. The Simple Custom Post Order and Nested Pages integrations read the
  posts a drag and drop names, and looked each one up, before the plugin checked
  its nonce. Any logged-in user, a subscriber included, could send one request
  naming as many posts as they liked and have every one looked up, although the
  plugin then refused it. Each integration now checks the nonce the plugin is
  about to check first, and reads nothing when it fails; the plugin still
  answers the request its own way (#187).
- **Fixed:** trashing or deleting a parent reports the descendants it moves.
  Trashing a page adds `__trashed` to its slug, and deleting one reattaches its
  children to its own parent, so every descendant's URI changes — `/about/team/`
  becomes `/about__trashed/team/`, then `/team/` — without a save of its own.
  Only the parent was reported, and deleting a parent already in the trash
  reported nothing. Each descendant whose URI moved is now reported as its own
  `post` change, from its old URI to its new one, as a save that renames or
  moves a parent already did (#144).
- **Fixed:** revalidate all with no referer sends you back instead of printing a
  warning. It redirects back to the screen it came from, and to the posts list
  when the browser sends no referer — a link opened in a new tab with
  `noreferrer`, a bookmarked action URL. On that fallback it read a post it
  never names, raising an `Undefined array key "post"` warning; where warnings
  are displayed, it was printed before the redirect, which then failed, leaving
  a page of warnings where the notice should have been (#200).
- **Added:** a `term` change. Creating, editing or deleting a term of a
  revalidatable taxonomy reports its slug and the URI of its archive before and
  after — `null` before a creation and after a delete, equal sides for a name
  or description edit. Changing a term's slug or parent, or deleting it, also
  reports each descendant whose archive moved, and a delete that moved posts
  into *Uncategorized*, or another taxonomy's default term, reports that term
  once. A term's change never reports the posts in it: **tag whatever shows a
  term with that term's tag**, so one change reaches it all. 2.0 reported no
  term at all, and a term's archive stayed stale until somebody ran revalidate
  all ([ADR 0040](docs/adr/0040-a-term-reports-itself-and-a-post-the-terms-it-is-in.md)).
  The README's reference route tags a term's archive, and every entry showing
  it, `term:{id}`, and expires `uris` too when the term's URI moved.
- **Added:** `terms` on each side of a `post` change — the post's terms in
  revalidatable taxonomies, as `{ id, taxonomy, slug }`, sorted by taxonomy then
  ID — so a front-end reaches the archives a post joined and the ones it left.
  A publish now reaches the archives of the post's categories, and a move from
  one category to another reaches both. Every producer of a post change carries
  them; one with no record of the terms before lists the current ones on both
  sides. A post's terms written with no save — `wp_set_object_terms()`,
  `wp_add_object_terms()`, `wp_remove_object_terms()`, from an import, a plugin
  or Polylang's synchronisation — are now reported as that post's change, with
  equal URIs; 2.0 reported nothing for them. The posts a term's delete moves are
  still not reported: the term's own change covers them. The reference route
  expires `term:{id}` for every term on either side of a post change.
- **Added:** the Debug tab shows the end of the log file while logging is on:
  its last 200 lines, with how many lines the file holds and how big it is.
  **Refresh** reads it again without reloading the page, and **Live refresh**
  does so every five seconds. Nothing to do: with logging off the tab is
  unchanged.
- **Added:** the log file is rotated at 5 MB, keeping one archive
  ([ADR 0041](docs/adr/0041-the-log-rotates-at-a-size-and-keeps-one-archive.md)).
  A line written to a log at or past the limit first renames it to
  `nextjs-revalidate-<suffix>.1.log` beside it, replacing the previous archive,
  and then starts a new log. The new
  [`nextjs_revalidate_log_max_size`](README.md#nextjs_revalidate_log_max_size)
  filter changes the limit, in bytes; `0` or less never rotates. A site whose
  log is already over 5 MB has it archived by its first line under 2.1.0. The
  Debug tab's viewer continues into the archive when the log is short, and
  uninstalling leaves both files behind.
- **Changed:** with Polylang, its `language` taxonomy is no longer a
  revalidatable taxonomy. A language is a site setting, already reported as a
  `settings` change; as a taxonomy it would have put a `term` change next to
  that one, and listed every translated post's language in its `terms`, so
  every save would have expired whatever carries the language's term. The
  Polylang integration declines it through
  `nextjs_revalidate_should_revalidate_taxonomy`, so revalidate all of a post
  type no longer names `language` in its `taxonomies`, as 2.0 did. A site that
  does tag pages with a language's term can admit it again from a later
  priority of that filter.

## 2.0.0

2.0 changes the request the plugin sends to the front-end, and nothing else a
site's PHP relies on
([ADR 0035](docs/adr/0035-v2-breaks-the-wire-and-nothing-else.md)). **Deploy it
together with the matching change to your Next.js route**: a route written for
1.x cannot read the request 2.0 sends.

### Breaking: the request to the front-end

1.x asked the front-end to revalidate one path at a time:

```
GET {revalidate URL}?path=/hello-world/&secret=my-super-secret-string
```

2.0 reports **changes** — what happened to which WordPress subject — and leaves
which cache tags they expire to the front-end
([ADR 0033](docs/adr/0033-the-plugin-reports-changes-not-tags.md)):

```http
POST {revalidate domain}{revalidate path}
Authorization: Bearer <secret>
Content-Type: application/json

{ "version": 2, "changes": [ { "subject": "post", "id": 42, "type": "post", "before": { "uri": "/hello/" }, "after": { "uri": "/hello-world/" } } ] }
```

- **The secret travels in the `Authorization` header**, never in the URL.
- **Seven subjects** — `post`, `redirect`, `path`, `menu`, `templates`,
  `settings` and `all` —
  each with the fields the README's
  [front-end contract](README.md#the-front-end-contract) lists. A post change
  carries where the post was before and where it is after, so a slug change now
  reaches the old path too.
- **A `uri` is a path**, for every subject. 1.x sent a post's permalink with
  its query string; 2.0 sends only its path, so a post on plain permalinks,
  `/?p=42`, is reported at `/`. A private post is reported at its page even
  when it changes with nobody logged in — from cron or WP-CLI — where 1.x sent
  the `?p=` link core hands out there.
- **One route for everything.** A saved FSE template or a switched theme is a
  `templates` change on the same route, not a request to a second endpoint.
- **Revalidate all is one change**, and a menu save is one change, rather than a
  request per page.
- **Any 2xx is a success**, where 1.x wanted a 200. A 4xx, a 5xx, or no
  answer within **five seconds** — down from sixty — is a failure.
- **Only a 307 or a 308 to the same origin is followed.** 1.x followed any
  redirect, to anywhere; 2.0 follows one that keeps the method, the body and
  the scheme, host and port, and records any other 3xx as a failure. A route
  served only at `/api/revalidate/` — `trailingSlash: true` — is still reached,
  and a path typed with its trailing slash now keeps it, which saves the round
  trip.
- **Changes are sent when the WordPress request that produced them ends**, in
  one request, or in several of up to 100 changes for a long one such as an
  import. Nothing waits for cron.

The README carries the whole contract, the two rules that let it grow without
breaking you, and a [reference route](examples/next/app/api/revalidate/route.ts)
in TypeScript to copy.

### Removed settings

Three settings are gone, and their stored values are deleted from every site on
the first admin request after the upgrade:

- **FSE revalidate path** (`nextjs_revalidate-fse_endpoint_path`) — there is one
  route now, the **Revalidate path**.
- **Revalidate on FSE update** (`nextjs_revalidate-revalidate-on-fse-save`) — a
  template change is always reported; a front-end that does not cache templates
  ignores it.
- The post-type switches of the **On menu update** tab
  (`nextjs_revalidate-revalidate-on-menu-save`) — a menu save reports one `menu`
  change, so there is no longer a revalidate all per menu save to bound.

### Retired: the `nextjs_revalidate_purge_action_permalink` filter

It rewrote or declined the permalink the row action, the bulk action and the
admin bar entry revalidated. A post change is keyed by the post's ID and carries
no permalink to rewrite, so the filter is **no longer applied**; a site still
hooking it gets a `_deprecated_hook()` notice under `WP_DEBUG` naming the
replacement. This is the one PHP change 2.0 can ask of a site.

Move the callback to **`nextjs_revalidate_change`**, which receives every change
before it is sent — from every entry point, not only those three — and returns
it, altered or not, or `false` to drop it:

```php
// 1.x
add_filter( 'nextjs_revalidate_purge_action_permalink', function( $permalink, $post_id ) {
	return 123 === $post_id ? false : $permalink;
}, 10, 2 );

// 2.0
add_filter( 'nextjs_revalidate_change', function( $change ) {
	if ( 'post' === $change['subject'] && 123 === $change['id'] ) return false;
	return $change;
} );
```

### Deprecated, until 3.0

The 1.x names keep working, as wrappers around the 2.0 ones, and warn under
`WP_DEBUG`:

| 1.x | 2.0 |
| --- | --- |
| `nextjs_revalidate_purge_url( $url, $priority )` | `nextjs_revalidate_path( $url )` — `$priority` is accepted and ignored |
| `nextjs_revalidate_schedule_purge_url( $datetime, $url )` | `nextjs_revalidate_schedule_path( $datetime, $url )` |
| the `nextjs_revalidate_purge_should_revalidate_post_on_save` filter | `nextjs_revalidate_should_revalidate_post`, asked by every entry point as it always was |

The inbound REST routes are unchanged, under `nextjs-revalidate/v1`; `priority`
is still accepted there, and ignored.

### Dropped: the revalidation queue, and whatever it still held

The queue, its table, its cron and its **Queue** tab are gone
([ADR 0034](docs/adr/0034-changes-are-delivered-when-the-request-ends.md)). On
the first admin request after the upgrade — on a network, for every site at
once — the plugin drops each site's `{prefix}revalidate_queue` table and
unschedules its cron. **Paths still waiting in the queue are dropped, not
sent.** Their number is written to the log file when logging is on:

```
🗑️ Upgraded to 2.0: dropped the revalidation queue, and the 12 path(s) still waiting in it
```

That is safe because 2.0 ships with a front-end deploy, and a Next.js deploy
starts from an empty cache: every path still queued is already fresh on the new
front-end. A site upgrading straight from 1.6.x is migrated the same way, with
its single revalidate URL split into a domain and a path in the same request.

### Also in 2.0.0

- **Added:** the `nextjs_revalidate_change` filter, above.
- **Added:** a block menu — the `wp_navigation` post the Site Editor saves —
  saved, trashed, restored or permanently deleted reports a `menu` change with
  its post ID and no locations. 1.x reported nothing for one: `wp_navigation` is
  not viewable, and the post gate still declines it. A classic menu's change is
  unchanged. The README's reference route now tags a menu `menu:{id}` rather
  than `menu:{location}`, so one mapping covers both kinds.
- **Added:** a site setting saved — the site title, the tagline, the date and
  time formats, the timezone, the site address, the site icon, the site
  language — reports one `settings` change per request. The
  `nextjs_revalidate_site_setting_options` filter decides which options count.
  New Yoast SEO and Polylang integrations add their SEO defaults, and their
  language list and default language. 1.x reported none of these. The README's
  reference route tags FSE templates `templates` and site settings `settings`,
  where it tagged templates `options`.
- **Added:** a save that moves other posts' pages reports them too. Renaming or
  moving a parent page reports every descendant whose URI moved, from the URI it
  had to the one it has; the new `nextjs_revalidate_dependent_posts` filter adds
  a post whose permalink a theme builds from another, and the new
  `nextjs_revalidate_post( $post_id, $before_url )` reports one whose permalink
  a term moved. With Polylang's synchronisation on, every save reports the
  post's translations too, since Polylang writes them with direct SQL
  ([ADR 0038](docs/adr/0038-a-save-reports-the-posts-it-moves.md)).
- **Added:** Nested Pages and Simple Custom Post Order integrations. A drag and
  drop reports each post it reordered or, in Nested Pages, moved under another
  parent — both write with direct SQL, and saved nothing a save hook could see.
  Ticking or unticking a type in Simple Custom Post Order's settings reports that
  type whole.
- **Added:** `site_logo` is a site setting, and so are Polylang's string
  translations — the translated site title and tagline among them. An entry of
  `nextjs_revalidate_site_setting_options` ending in `*` names every option
  starting with it, for options stored once per language.
- **Changed:** the admin says **Revalidate** where it said **Purge** — the row
  action, the bulk action, the admin bar menu and its entries, and their
  notices, which now say that a revalidation was sent rather than counting pages
  left to purge. A revalidate all the `nextjs_revalidate_change` filter dropped
  says that nothing was sent. The admin's own query args lose the word too, so
  `nextjs-revalidate-purged` is now `nextjs-revalidate-revalidated`. The French
  translation follows.
- **Changed:** the plugin is named **Next.js Revalidate**.
