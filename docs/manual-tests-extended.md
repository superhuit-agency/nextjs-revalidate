# Manual tests — the extended pass

Everything the [core pass](manual-tests.md) leaves out. **No step appears in both
files**: if you want the whole picture, run the core pass and then this one.

Run a part of this document when you have touched its ground, and the whole of it
before a release that changes anything structural — the lifecycle, the settings,
the migrations, or how a revalidation is composed and sent.

Why this document exists and what belongs in it:
[ADR 0012](adr/0012-a-third-testing-idiom.md). Agents changing code:
[`agents/manual-tests.md`](agents/manual-tests.md).

The conventions are the core pass's: **never commit ticked boxes**, sections
state their preconditions in full, and every step names its oracle.

---

# Part 1 — Single site, beyond the core pass

**Precondition for every section in this part: the spine of the core pass** —
sections 1 and 2 of [`manual-tests.md`](manual-tests.md). A configured site, logs
on, revalidate all allowed for `post` and `page`, one published post and one
published page.

## A. Endpoint composition

- [ ] **Clear the revalidate path, leaving it empty, save.** Expect the field to
      show its placeholder `/api/revalidate`, not an empty box with no hint.
- [ ] **Update a post.** Expect `❌ Failed to revalidate 1 change (post)` in the
      log naming `http_404` — the dev server serves revalidations at
      `/revalidate` only, so the default path composing to `/api/revalidate` is
      *expected* to 404 here. That the request went to `/api/revalidate` at all is
      what this proves.
- [ ] **Type the path without its leading slash** — `revalidate` — save, update a
      post. Expect a success, `✅ Revalidated 1 change (post)`: exactly one slash
      is inserted between the domain and the path.
- [ ] **Put a trailing slash on the domain** — `http://host.docker.internal:8083/`
      — save, update a post. Expect a success, and the post change in the
      revalidate server console: a `//revalidate` would not have been served.
- [ ] **Type the path with a trailing slash** — `/revalidate/` — save. Expect
      the field to keep the slash. Update a post: expect `✅ Revalidated 1 change
      (post)`.
- [ ] **Set the path to `/trailing-slash`**, which the dev server answers with a
      308 to `/revalidate/`, as a Next.js app with `trailingSlash: true` does.
      Update a post. Expect `✅ Revalidated 1 change (post)`, and the post change
      in the revalidate server console: the redirect was followed with the same
      `POST`, body and secret.
- [ ] **Set the path to `/moved-permanently`**, answered with a 301. Update a
      post. Expect `❌ Failed to revalidate 1 change (post)` naming `http_301`,
      and nothing in the console: a 301 is not followed.
- [ ] **Set the domain to `ftp://host.docker.internal:8083` and save.** (The
      field is `type="url"`, so the browser itself stops a value with no scheme
      at all; `ftp://` gets past it.) Expect a single error notice on the
      settings screen, "The revalidate domain was not saved: it must be a web
      address starting with http:// or https://, such as https://example.com.",
      no "Settings saved." notice, and the domain field still showing the domain
      held before the save.
- [ ] **Put the front-end behind basic auth**: set the domain to
      `http://runbook:p%40ss@host.docker.internal:8083` and the path to
      `/behind-basic-auth`, which the dev server answers 401 unless the request
      carries `Authorization: Basic` for `runbook` / `p@ss`. Save. Expect the
      domain field to show `http://host.docker.internal:8083`, and **Extra
      headers** to list `Authorization` as "value saved". Then on **Probe** send
      a probe of `/runbook-post/`. Expect the success notice "The front-end
      rebuilt http://localhost:8080/runbook-post/." and
      `= Revalidating (v2): {"subject":"path","uri":"/runbook-post/"}` in the
      console: the credentials went as basic auth, decoded, and the secret in
      its own header.
- [ ] **Update a post, with logs on.** Expect `✅ Revalidated 1 change (post)`
      in the log and the post change in the console.
- [ ] **Type other credentials into the domain** —
      `http://runbook:wrong@host.docker.internal:8083` — and save. Expect the
      notice "The credentials typed in the revalidate domain replaced the
      Authorization extra header.", then probe: expect "The front-end did not
      rebuild … The front-end answered 401. (http_401)".
- [ ] **Type credentials into the domain again, tick Remove on the
      `Authorization` row, and save once.** Expect the error "The revalidate
      domain was not saved: its credentials are sent as the Authorization extra
      header, which this save also changes. Do one or the other.", and the row
      gone.
- [ ] **Restore the path to `/revalidate` and the domain to its seeded value.**
- [ ] **Set the path to `/behind-bypass`, save, and probe.** Expect
      "The front-end answered 401. (http_401)".
- [ ] **Under Extra headers, add `x-vercel-protection-bypass` with the value
      `runbook-bypass`, save.** Expect the row to read "value saved", an empty
      value field, and a note that the values depend on the site's WordPress
      salts. View the page's source: expect no `runbook-bypass`. Probe again:
      expect the success notice.
- [ ] **Press "Add header" twice.** Expect two more empty rows, the cursor in
      the newest name field, and no save. Name them `X-Test-1` and `X-Test-2`,
      give each a value, and save: expect both to read "value saved". Then tick
      Remove on both and save.
- [ ] **Add a second header `Content-Type` with any value, and save.** Expect
      `The extra header “Content-Type” was not saved: the plugin sets that header
      itself.`, and the bypass header still listed.
- [ ] **Make the value unreadable**:
      `npx wp-env run cli wp option patch update nextjs_revalidate-extra_headers x-vercel-protection-bypass encrypted bm90LWEtdmFsdWU=`,
      then load any wp-admin screen. Expect an error notice naming
      `x-vercel-protection-bypass` and advising a revalidate all. Probe: expect
      nothing in the console, and a notice naming the header. Open a post in the
      block editor: expect the same notice there, and not dismissible.
- [ ] **Tick Remove on that row, save, and restore the path to `/revalidate`.**
      Expect the notice gone and a probe to succeed.

- [ ] **With the seeded secret saved, save the Next.js API tab without typing
      one.** View the page's source: expect no `my-super-secret`, and the field
      still reading "value saved". Then probe `/runbook-post/`: expect the
      success notice — the blank field kept the secret.

## B. The probe

Precondition: spine state, with the seeded API settings — section A restores
them at its end, so run this after it or check the Next.js API tab first.

- [ ] **Settings → Next.js Revalidate → Probe.** Expect the fourth tab holding a
      path field showing `/`, a "Send probe" button, and the note that a probe
      uses the *saved* settings.
- [ ] **Type `/runbook-post/` and press Send probe.** Expect
      `= Revalidating (v2): {"subject":"path","uri":"/runbook-post/"}` in the
      revalidate server console — one v2 request carrying one **path** change;
      a probe is a real revalidation, not a dry run — and a success notice on
      the settings screen: "The front-end rebuilt
      http://localhost:8080/runbook-post/."
- [ ] **Check the log.** Expect one line
      `🔎 Probe: ✅ Revalidated in 0.04s http://localhost:8080/runbook-post/`,
      and no `✅ Revalidated 1 change (path)` line after it: a probe is
      delivered on its own, while the operator waits, and never joins the
      request's pending changes to be sent a second time when it ends.
- [ ] **Reload the settings screen.** Expect the notice gone and **no** second
      line in the console: the answer comes back through a redirect, so a
      refresh does not quietly probe again.
- [ ] **Empty the field and probe.** Expect the home page —
      `{"subject":"path","uri":"/"}` in the console, `http://localhost:8080/`
      in the notice.
- [ ] **Paste the full permalink** `http://localhost:8080/runbook-page/` **and
      probe.** Expect exactly what typing `/runbook-page/` gives: only the path
      is kept.
- [ ] **Set the secret to `wrong-secret`, save, and probe again.** Expect an
      error notice naming both the message and the code: "The front-end did not
      rebuild http://localhost:8080/runbook-post/ — The front-end answered 401.
      (http_401)", and a `🔎 Probe: ❌ Failed to revalidate … http_401` line in
      the log.
- [ ] **Forget the failure window**
      (`npx wp-env run cli wp option delete nextjs_revalidate-failure_window`)
      **and probe three times with the wrong secret still saved.** Expect
      `wp option get nextjs_revalidate-failure_window` to still answer "could
      not be found", and no degraded notice anywhere: a probe is never
      evidence, so this button can neither trip its own alarm nor silence it.
- [ ] **Tick Remove beside the secret, save, and probe.** Expect an error notice "Nothing was
      sent for http://localhost:8080/runbook-post/. Next.js Revalidate is not
      configured for this site…", a `🔎 Probe: ⛔ Refused` line in the log, and
      **nothing at all** in the revalidate server console.
- [ ] **Restore the secret, save, and probe once more.** Expect the success
      notice again.

## C. Which posts revalidate, and at which path

The oracle is the revalidate server console, which prints each post change as
`= Revalidating (v2): {"subject":"post",…,"before":…,"after":…}`.

- [ ] **Publish a post with visibility Private.** Expect a post change with
      `"before":null` and its URI as the `after` — private posts are
      revalidatable.
- [ ] **Publish a post with a password.** Expect a post change.
- [ ] **Save a draft that has never been published.** Expect **no** post change
      in the console. It was never a candidate, so nothing is logged as refused
      either — absence here is correct, not a swallowed error.
- [ ] **Register a non-viewable post type and publish one:**
      ```sh
      npx wp-env run cli -- bash -c 'mkdir -p wp-content/mu-plugins && cat > wp-content/mu-plugins/njr-runbook-cpt.php <<PHP
      <?php register_post_type("njr_hidden", ["public"=>false,"show_ui"=>true,"label"=>"Hidden"]);
      PHP'
      ```
      Publish one from the new **Hidden** menu. Expect **no** post change.
- [ ] **Look at what the admin offers for Hidden.** Expect **no** Revalidate
      entry in the Hidden list's Bulk actions dropdown, and no **Hidden** switch
      under *Allow revalidate all options* in the settings: a post type the gate
      declines every post of is offered nothing.
- [ ] **Admit it with the filter.** Append to that mu-plugin
      `add_filter("nextjs_revalidate_should_revalidate_post", "__return_true");`
      and publish another Hidden post. Expect a post change with
      `"type":"njr_hidden"` — the site has the last word over the viewability
      gate. Expect the bulk action and the switch to be **still absent**: that
      filter answers about one post, so it widens the gate and not what the
      admin offers.
- [ ] **Make the post type viewable instead.** Append to that mu-plugin
      `add_filter("is_post_type_viewable", function($v, $pt) { return "njr_hidden" === $pt->name ? true : $v; }, 10, 2);`
      and reload the settings page. Expect a **Hidden** switch under *Allow
      revalidate all options*, and **Revalidate** in the Hidden list's Bulk
      actions — core's own filter moves the offer and the gate together. Then
      `npx wp-env run cli -- rm wp-content/mu-plugins/njr-runbook-cpt.php`.
- [ ] **Change a published post's slug and Update.** Expect **one** post change
      whose `before` holds the old path and whose `after` holds the new one. v1
      revalidated only the new permalink and left the old path cached; the
      `before` is what reaches it now.

## D. Row action and bulk action

- [ ] **Posts list → hover a published post.** Expect a **Revalidate** row
      action beside Edit and Trash.
- [ ] **Click it.** Expect to land back on the posts list with "“Runbook post”:
      the revalidation was sent to the front-end.", a post change in the console
      whose `before` and `after` are both `{"uri":"/runbook-post/","terms":[…]}`,
      the post's categories on both sides, and the
      query arg gone from the URL once the notice has been shown.
- [ ] **Hover a draft.** Expect **no** Revalidate action.
- [ ] **Select both published posts → Bulk actions → Revalidate → Apply.**
      Expect "2 posts: the revalidation was sent to the front-end." and **one**
      console line carrying two post changes, each with both sides its current
      URI.
- [ ] **Repeat the bulk action on the Pages list.** Expect the same, with
      `"type":"page"` and the page's path.
- [ ] **Trash a post from the row action and confirm the list still works.**
      Expect no PHP notice and no broken action column.

## E. Revalidate this page, from the admin bar

- [ ] **Open a published post in the block editor.** Expect an admin bar menu
      **Revalidate** with a **Revalidate this page** item under it.
- [ ] **Click it.** Expect to stay on the editor screen and see a block editor
      notice — dispatched to `core/notices`, not a classic notice strip —
      reading "“Runbook post”: the revalidation was sent to the front-end."
- [ ] **Reload the editor.** Expect the notice **not** to reappear: the query arg
      is dropped from the URL once shown.
- [ ] **Open a page in the classic editor context and repeat.** Expect the same,
      rendered as a classic notice.
- [ ] **Open a brand-new unsaved post.** Expect **no** Revalidate this page item —
      there is no permalink to revalidate.

## F. Revalidate all

The oracle is the **revalidate server console**: revalidate all is one change,
delivered in one v2 `POST`, and names no page.

- [ ] **Admin bar → Revalidate.** Expect items for **Posts** and **Pages**, and
      none for post types not ticked in the settings — nor **All**, which is
      offered only while *All post types* is ticked.
- [ ] **Click Posts.** Expect the notice "Revalidate all: the revalidation was
      sent to the front-end." — no page count — and **exactly one**
      `= Revalidating (v2): {"subject":"all","type":"post","taxonomies":[…]}` in
      the console, its `taxonomies` naming `category` and `post_tag`.
- [ ] **Click Pages.** Expect
      `= Revalidating (v2): {"subject":"all","type":"page","taxonomies":[]}` in
      the console: a page has no taxonomy, and still names its type.
- [ ] **Tick *All post types* under Allow revalidate all, save, then admin
      bar → Revalidate → All.** Expect `= Revalidating (v2): {"subject":"all"}`
      in the console — no type, no taxonomies — and
      `✅ Revalidated 1 change (all)` in the log. Untick it afterwards.
- [ ] **Drop every change with the filter, then click Posts:**
      ```sh
      npx wp-env run cli -- bash -c 'mkdir -p wp-content/mu-plugins && cat > wp-content/mu-plugins/njr-runbook-drop.php <<PHP
      <?php add_filter("nextjs_revalidate_change", "__return_false");
      PHP'
      ```
      Expect the warning notice "Revalidate all: nothing was sent, this site's
      nextjs_revalidate_change filter dropped it." and nothing in the console.
      Then `npx wp-env run cli -- rm wp-content/mu-plugins/njr-runbook-drop.php`.
- [ ] **Untick `page` in the settings, save, reopen the admin bar.** Expect the
      Pages item gone. Re-tick it afterwards.
- [ ] **As a subscriber, open the admin bar.** Expect no Revalidate menu.

## G. Menu save

Precondition: two menu locations, registered by a mu-plugin whatever the theme:

```sh
npx wp-env run cli -- bash -c 'mkdir -p wp-content/mu-plugins && cat > wp-content/mu-plugins/njr-runbook-menus.php <<PHP
<?php add_action("after_setup_theme", function() { register_nav_menus(["primary" => "Primary", "footer" => "Footer"]); });
PHP'
```

The oracle is the **revalidate server console**. There is no setting: every
menu save reports one `menu` change.

- [ ] **Appearance → Menus → create a menu "Runbook menu", add the page, and
      Save Menu with no display location ticked.** Expect
      `= Revalidating (v2): {"subject":"menu","id":N,"locations":[]}` in the
      console for the save — one line per request, never one per page.
- [ ] **Tick both display locations, Primary and Footer, and Save Menu.** Expect
      `{"subject":"menu","id":N,"locations":[…]}` with the same N, its
      `locations` naming `primary` and `footer`, and
      `✅ Revalidated 1 change (menu)` in the log.
- [ ] **Tick Remove beside the secret, save, and save the menu again.** Expect
      `⛔ Refused a menu change — site not configured (missing: secret)` in the
      log and **no** request in the console. Restore the secret, then
      `npx wp-env run cli -- rm wp-content/mu-plugins/njr-runbook-menus.php`.

## H. FSE update

Precondition: a **block theme**, so the site editor exists. Note which theme is
active — `npx wp-env run cli wp theme list --status=active --field=name` — and
activate a block one if it is not; `npx wp-env run cli wp theme list` shows what
is installed, and the bundled Twenty Twenty-Four and later are block themes.
Restore the theme that was active when the section is done.

The oracle here is the **revalidate server console**: an FSE change is a
**templates change**, delivered with the request's pending changes in one v2
`POST`, and it names no page. Expect `= Revalidating (v2): {"subject":"templates"}`.

- [ ] **Appearance → Editor → Patterns → a template part (Footer) → move a block
      → Save.** Expect **exactly one** `= Revalidating (v2): {"subject":"templates"}`
      in the console — one request, carrying one change — and
      `✅ Revalidated 1 change (templates)` in the log. Not two: the site
      editor's save reaches more than one hook, and identical changes merge.
- [ ] **Edit a template (Editor → Templates → Single) and Save.** Expect one
      templates change.
- [ ] **Reset that template to its theme default** — Editor → Templates → the
      template's ⋮ → **Reset**. Expect one templates change: the reset *deletes*
      the database post, and there is no save to hook.
- [ ] **Switch themes**: activate another installed theme, then switch back.
      Expect one templates change per switch — every template changed at once.
- [ ] **Save an ordinary post.** Expect a post change and **no** templates
      change: a post has not touched the snapshot.
- [ ] **Save a classic menu** (Appearance → Menus). Expect a `menu` change
      and **no** templates change. Menu items are fetched at request time by
      the front-end and are deliberately not in the snapshot.
- [ ] **Tick Remove beside the secret, save, and edit a template part.** Expect
      `⛔ Refused a templates change — site not configured (missing: secret)` in
      the log and **no** request in the console. Restore the secret.

## I. Scheduled purge

- [ ] **Schedule a post for two minutes from now and publish.** Expect **no**
      immediate revalidation of its path — it is not published yet.
- [ ] **Confirm the schedule is recorded**:
      `npx wp-env run cli wp option get nextjs-revalidate-scheduled_purges`.
      Expect an entry carrying the post's future timestamp.
- [ ] **Confirm the cron is set**:
      `npx wp-env run cli wp cron event list | grep scheduled_purges`.
- [ ] **Wait for the time to pass and load an admin page.** Expect
      `{"subject":"path","uri":…}` for the now-published path in the
      revalidate server console — a due scheduled purge is reported as a
      **path** change by the cron request that finds it due — and the option
      entry gone.

## J. The log file

- [ ] **Read the path under Enable logs on the Debug tab.** Expect it to end
      `wp-content/uploads/nextjs-revalidate/nextjs-revalidate-<suffix>.log`.
- [ ] **Request the log over HTTP**:
      `curl -sI http://localhost:8080/wp-content/uploads/nextjs-revalidate/<filename>`.
      Expect `403 Forbidden` — the `.htaccess` denying it on Apache. wp-env is
      Apache; this proves nothing about nginx, which is what the suffix is for.
- [ ] **Request an upload beside it**: add any image to the Media Library, then
      `curl -sI` its URL. Expect `200 OK`. A `403` means a guard landed in
      uploads itself and the site no longer serves its own media.
- [ ] **Turn logging off** on the Debug tab, save, update a post.
      Expect the revalidation to still happen (console) and **no new lines** in
      the file. Every line the plugin can write passes through that one setting.
- [ ] **Turn logging back on** and confirm new lines appear.
- [ ] **Update a post and read its success line.** Expect
      `[timestamp]\t[INFO]\t[PendingChanges.php] ✅ Revalidated 1 change (post)`.
- [ ] **Break the secret, update a post, read the failure line.** Expect
      `[ERROR]` and `❌ Failed to revalidate 1 change (post) — http_401: The
      front-end answered 401.` — the code and message the front-end actually
      produced, not a generic failure. Restore the secret.
- [ ] **Delete the log file and load wp-admin.** Expect no warning: on a site
      that has never logged, its absence is the normal state. The next logged
      line recreates it.

### The log viewer

Precondition: logs on, and a few lines in the log — update a post twice, and
break the secret for a third so one line is an `[ERROR]`. Restore the secret.

- [ ] **Open the Debug tab.** Expect a **Log** row under **Enable logs**: the
      status line `Showing the last N of N lines (size) — refreshed HH:MM:SS`
      over a monospace box scrolled to its last line, the `[ERROR]` line in red
      and no other line coloured, and a long line wrapped rather than scrolling
      sideways.
- [ ] **Update a post, then click Refresh.** Expect the new line at the bottom,
      the refreshed time moved on, and the page not reloaded — the API tab's
      fields keep anything typed into them.
- [ ] **Delete the log file, then click Refresh.** Expect `Nothing has been
      logged yet`, and no file recreated at the path under **Enable logs** by
      the viewing.
- [ ] **Turn logging off and save.** Expect the Debug tab as it was before the
      viewer: the switch and the path under it, and no **Log** row.
- [ ] **Turn logging back on, reload, and tick Live refresh.** Expect the
      refreshed time to move on every five seconds, and a post updated in
      another tab to appear within five seconds. Reload: the box is unticked.
- [ ] **Scroll the box up while live refresh is on, and update a post.** Expect
      the box to stay where you scrolled it. Scroll back to the bottom: the next
      new line is followed.
- [ ] **With live refresh on, switch to another browser tab for a minute.**
      Expect no `admin-ajax.php` requests for `nextjs_revalidate_log_tail` while
      it is hidden (the browser's network panel), and a refresh as soon as you
      come back.
- [ ] **With live refresh on, turn logging off in another tab and save.** Expect
      the toggle to untick itself within five seconds, with `Live refresh
      stopped: logging has been switched off.` beside it, and the box replaced
      by the note that logging is off. No further requests follow.

### Log rotation

Precondition: logs on, and the log at the path under **Enable logs** already
holding a few lines.

- [ ] **Shrink the limit to 2 KB and fill the log:**
      ```sh
      npx wp-env run cli -- bash -c 'mkdir -p wp-content/mu-plugins && cat > wp-content/mu-plugins/njr-runbook-log-size.php <<PHP
      <?php add_filter("nextjs_revalidate_log_max_size", function () { return 2048; });
      PHP'
      ```
      Then update a post until the log passes 2 KB, about fifteen times. Expect a
      `nextjs-revalidate-<suffix>.1.log` beside the log in
      `wp-content/uploads/nextjs-revalidate/`, holding the older lines, and a log
      that restarted with the line written after the rotation.
- [ ] **Keep updating until it rotates again.** Expect still exactly one
      `.1.log` — `ls` the directory — now holding the lines the first rotation
      left in the log.
- [ ] **Request the archive over HTTP**:
      `curl -sI http://localhost:8080/wp-content/uploads/nextjs-revalidate/<archive filename>`.
      Expect `403 Forbidden`, as for the log.
- [ ] **Open the Debug tab right after a rotation.** Expect the status line
      `Showing the last N lines (M in the log, K from the archive)`, the
      archived lines above a separator reading "The log archive ends here, and
      the log starts below.", and the log's lines under it. Expect no `.1.log`
      to change by viewing or refreshing.
- [ ] **Remove the mu-plugin:**
      `npx wp-env run cli -- rm wp-content/mu-plugins/njr-runbook-log-size.php`.

## K. Who sees the notices

Create a subscriber once:
`npx wp-env run cli wp user create sub sub@example.com --role=subscriber --user_pass=sub`

- [ ] **Tick Remove beside the secret and save, then load wp-admin as the
      subscriber.** Expect **no**
      unconfigured notice — it is shown only to users who can edit posts or
      manage options.
- [ ] **Break the secret, fail three times, then load wp-admin as the
      subscriber.** Expect the degraded notice, ending "Please contact a site
      administrator." instead of offering a settings link.
- [ ] **As the subscriber, load the posts list.** Expect no Revalidate row
      action and no Revalidate bulk action. Restore the secret afterwards.

A site that is unconfigured on purpose can silence its notice with the
`nextjs_revalidate_show_unconfigured_notice` filter. The steps below run as the
administrator.

- [ ] **Set the secret to `wrong-secret` and update a post three times, then
      clear the revalidate domain and open the post in the block editor.**
      Expect the degraded notice in the block editor, standing in for the
      unconfigured notice that core hides there. This is the baseline the next
      step silences.
- [ ] **Silence the notice, then reload the post in the block editor:**
      ```sh
      npx wp-env run cli -- bash -c 'mkdir -p wp-content/mu-plugins && cat > wp-content/mu-plugins/njr-runbook-silence.php <<PHP
      <?php add_filter("nextjs_revalidate_show_unconfigured_notice", "__return_false");
      PHP'
      ```
      Expect **no** degraded notice in the block editor.
- [ ] **Load the Dashboard, the posts list and the Next.js Revalidate settings
      screen.** Expect **no** unconfigured notice and **no** degraded notice on
      any of them.
- [ ] **Remove the filter and reload the Dashboard:**
      `npx wp-env run cli -- rm wp-content/mu-plugins/njr-runbook-silence.php`.
      Expect the unconfigured notice back. Restore the domain and the secret
      afterwards.

## L. The French translation

- [ ] **Settings → General → Site Language → Français, save.**
- [ ] **Load the Next.js Revalidate settings screen.** Expect tab labels, field
      labels and help text in French.
- [ ] **Trigger the unconfigured notice, then the degraded notice.** Expect both
      in French, with the numbers correctly placed in the degraded one.
- [ ] **Check the admin bar and the row action.** Expect "Revalider cette page" and
      a "Revalider"-style row action label, not "Purger".
- [ ] **Restore English and restore the secret.**

## M. The Redirection integration in bulk

Precondition: Redirection active (installed from `.wp-env.json`), its setup
wizard completed once, and no redirects left from the core pass. Single
redirects are the core pass's section 6; a bulk route is the only thing that
fires those same per-redirect actions in a loop, and nothing automated reaches
Redirection's own bulk screen.

- [ ] **Tools → Redirection → add five enabled redirects**, from `/bulk-a/`,
      `/bulk-b/`, `/bulk-c/` and twice from `/bulk-dup/` — two rules sharing one
      source, which is the case the rest of this section is about.
- [ ] **Select all five → Bulk Actions → Disable → Apply.** Expect **one**
      `= Revalidating (v2): …` line in the revalidate server console, carrying
      **four** `{"subject":"redirect",…}` changes — one per distinct source —
      and `✅ Revalidated 4 changes (redirect ×4)` in the log. The two
      redirects sharing `/bulk-dup/` cost one change between them.
- [ ] **Select all five → Bulk Actions → Enable → Apply.** Expect one request
      carrying four redirect changes again: a bulk route reaches this plugin
      once per redirect whichever way the switch went.
- [ ] **Select all five → Bulk Actions → Delete → Apply.** Expect one request
      carrying four redirect changes once more: nothing is capped above a
      threshold and nothing escalates to a revalidate all. The count is
      bounded by the rules that existed.
- [ ] **Add two regex redirects, `^/bulk-regex-a/(.*)` and
      `^/bulk-regex-b/(.*)`, then select both → Bulk Actions → Disable → Apply.**
      Expect one request carrying exactly one `{"subject":"redirects"}`, and
      `✅ Revalidated 1 change (redirects)` in the log.
- [ ] **Select both → Bulk Actions → Delete → Apply.** Expect **no** request in
      the console, and two log lines saying "it is disabled, so the front-end
      resolves nothing for it".

## N. Site settings and routing settings

Precondition: Yoast SEO and Polylang active (installed and activated from
`.wp-env.json`), Polylang with **no** language yet. Nothing automated reaches
the screens below — WordPress's General and Permalinks settings, Yoast's
settings app and Polylang's Languages screen each save in their own way, and
Polylang writes its option only once the request is over.

The oracle is the **revalidate server console**: every site setting save below
that reports anything reports one `= Revalidating (v2): {"subject":"settings"}`
line, and `✅ Revalidated 1 change (settings)` in the log; every routing setting
save reports one `{"subject":"all"}` line, and `✅ Revalidated 1 change (all)`.

- [ ] **Settings → General → change both the Site Title and the Tagline, then
      Save Changes.** Expect **one** `{"subject":"settings"}` request for the
      save, not one per field.
- [ ] **Save Changes again without changing anything.** Expect **no** request in
      the console.
- [ ] **Settings → Permalinks → choose "Day and name", and Save Changes.**
      Expect **one** `{"subject":"all"}` request, and `✅ Revalidated 1 change
      (all)` in the log: the permalink structure is a routing setting, not a
      site setting. Put back what it was before going on, which logs another.
- [ ] **Yoast SEO → Settings → General → Site basics → change the title
      separator, and Save changes.** Expect one `{"subject":"settings"}`
      request.
- [ ] **Languages → Languages → add English.** Expect one request carrying
      `{"subject":"settings"}` and `{"subject":"all"}` — the first language
      becomes the default language — and no `term` change: Polylang's
      `language` taxonomy is a site setting, never reported as a taxonomy.
- [ ] **Add French.** Expect one request carrying `{"subject":"settings"}` and
      a `term` change creating `uncategorized-fr` — the French translation of
      the default category, which Polylang adds with the language. Still no
      change for the language itself.
- [ ] **Click the star beside French**, making it the default language. Expect
      `{"subject":"all"}` in the request, and no `settings` change — Polylang
      writes its option after this plugin has delivered, so a missing `all`
      here means the change was not found before delivery.
- [ ] **Languages → Settings → URL modifications → toggle "Hide URL language
      information for default language", and Save.** Expect **one**
      `{"subject":"all"}` request, and `✅ Revalidated 1 change (all)` in the
      log: that switch moves paths, and Polylang saves it only into memory
      during the request. Toggle it back and Save, which logs another.
- [ ] **Languages → Translations → translate the Site Title into French, and
      Save Changes.** Expect one `{"subject":"settings"}` request: Polylang keeps
      string translations in the language's term meta, not in an option.
- [ ] **Delete both languages, French first.** Expect one request for each
      deletion, carrying `{"subject":"settings"}` and `{"subject":"all"}`: each
      deletes the default language, which moves the default to the other one,
      then to none. Before going on, the post's permalink must carry no language
      prefix again; if it does, a language is left behind.

## O. Reorders, and synchronised translations

Precondition: spine state, and Polylang with **no** language — section N's end
state. Nested Pages and Simple Custom Post Order are not in `.wp-env.json`, so
that the core pass runs without them; install them for this section:

```sh
npx wp-env run cli wp plugin install wp-nested-pages simple-custom-post-order --activate
```

Then, before the first step: two published pages with no parent, "About" and
"Team"; Settings → SCPOrder with Posts ticked; and at least two published posts.

The automated suite drives both plugins' AJAX handlers with the body their
scripts are believed to send, and Polylang's synchronisation through its model.
What only this section reaches is the body their screens really send, and
Polylang's admin setting its synchronisation up. The oracle is the **revalidate
server console**.

- [ ] **Nested Pages → drag "Team" under "About", and wait for its "updated"
      message.** Expect one request carrying
      `{"subject":"post",…,"before":{"uri":"/team/","terms":[]},"after":{"uri":"/about/team/","terms":[]}}`.
- [ ] **Drag "Team" back to the top level.** Expect one request carrying its
      change from `/about/team/` to `/team/`.
- [ ] **Posts → drag a published post above another one.** Expect one request
      carrying a `{"subject":"post",…}` change for each post whose place
      changed, both sides its URI.
- [ ] **Settings → SCPOrder → untick Posts → Update.** Expect one request
      carrying `{"subject":"all","type":"post",…}`.
- [ ] **Tick Posts again → Update.** Expect the same request again.

Then, for the last step: Polylang with English and French, Languages → Settings
→ Synchronization with "Page parent" ticked, and French translations of "About"
and "Team", "À propos" and "Équipe".

- [ ] **Edit "Team" → Page Attributes → Parent: About → Update.** Expect one
      request carrying "Team"'s change **and** "Équipe"'s, from `/fr/equipe/` to
      `/fr/a-propos/equipe/` — Polylang moved the translation with direct SQL.
- [ ] **Edit "Team"'s content → Update.** Expect one request carrying "Team"'s
      change **and** "Équipe"'s, both sides `/fr/a-propos/equipe/` — anything
      synchronised, and a save reports its translations where they stand.

Teardown: delete both languages, then deactivate and delete both plugins:

```sh
npx wp-env run cli wp plugin uninstall --deactivate wp-nested-pages simple-custom-post-order
```

## P. Uninstallation

Run this last in Part 1 — it destroys the site's plugin data.

**Never click Delete on this plugin in wp-admin, and never run
`wp plugin delete` on it.** wp-env mounts this checkout as the plugin's
directory, `.git` included. WordPress cannot remove the mount point, so it
reports "could not be deleted" — but only after deleting every file inside it:
the working tree and the repository, history and unpushed commits with it.
Uninstall it with `--skip-delete`, which runs the same uninstall and leaves the
files alone.

- [ ] **Deactivate and uninstall, keeping the files**:
      `npx wp-env run cli wp plugin uninstall --deactivate --skip-delete nextjs-revalidate`.
      Expect `Success: Uninstalled 1 of 1 plugins.`
- [ ] **Expect every option gone.** Check `nextjs_revalidate-domain`,
      `-endpoint_path`, `-secret`, `-extra_headers`, `-allow_revalidate_all`,
      `nextjs_revalidate-debug`, `nextjs_revalidate-db_version`,
      `nextjs_revalidate-log_suffix`, `nextjs_revalidate-failure_window`,
      `nextjs-revalidate-scheduled_purges`. Expect all "could not be found".
- [ ] **List `wp-content/uploads/nextjs-revalidate/`.** Expect the log and, if
      the rotation steps in J ran, its `.1.log` archive still there, with the
      guards: both are the operator's evidence, and uninstalling keeps them.
- [ ] **Restore the install**:
      `npx wp-env run cli wp plugin activate nextjs-revalidate`, then
      `npm run stop && npm start`, whose start script seeds the settings
      again.

---

# Part 2 — The network stack

Precondition: Part 1 finished and `npm run stop` run. This stack is raised by an
override file, never by editing `.wp-env.json`.

## Q. Setup

- [ ] **`cp config/wp-env.multisite.json .wp-env.override.json`.**
- [ ] **`npx wp-env destroy`** and confirm. The install has to be rebuilt as a
      network; starting over the single-site database will not convert it.
- [ ] **`npm start`**, then confirm it is a network:
      `npx wp-env run cli wp core is-installed --network` exits 0.
- [ ] **Confirm the main site is configured** — `afterstart.sh` seeds it, and
      only it. Create a second site:
      `npx wp-env run cli wp site create --slug=second --title="Second"`.

## R. Network activation sets up every site

Precondition: Q done, plugin **not** yet network-activated, at least two sites.

- [ ] **Network Admin → Plugins → Network Activate "Next.js Revalidate".**
      Expect no error.
- [ ] **Expect a DB version on every site**:
      `npx wp-env run cli wp option get nextjs_revalidate-db_version --url=localhost:8080/second`.
      Expect a version string, not "could not be found".

## S. A site created after activation

Precondition: Q done, plugin network-active.

- [ ] **Network Admin → Sites → Add New**, slug `third`.
- [ ] **Expect its settings defined** without anyone visiting the new site:
      `npx wp-env run cli wp option list --search='nextjs_revalidate-*' --url=localhost:8080/third`
      lists the settings' rows. Setup is eager; there is no lazy fallback that
      would create them on first use.
- [ ] **Load its wp-admin.** Expect the unconfigured notice — no domain, no
      secret. A newly created site starting unconfigured is by design.

## T. Settings are per site

Precondition: Q done, main site configured, `second` not.

- [ ] **Configure `second`** with the same domain and secret, through its own
      Settings screen at `http://localhost:8080/second/wp-admin`.
- [ ] **Change the main site's secret to something else.** Expect `second`'s
      secret unchanged.
- [ ] **Publish a post on `second`.** Expect a post change in the console whose
      `after` is `second`'s URI — `{"uri":"/second/<slug>/","terms":[…]}` — and
      `✅ Revalidated 1 change (post)` in `second`'s log: it travelled with
      `second`'s secret, not the main site's.
- [ ] **Expect a separate log file** for `second`, at the path its own Debug
      tab reports: beneath `wp-content/uploads/sites/2/nextjs-revalidate/`, and
      under a different filename from the main site's.
- [ ] **Open `second`'s Debug tab.** Expect its log viewer to show `second`'s
      lines — the post published above — and none of the main site's.
- [ ] **Break the main site's secret and fail three times.** Expect the degraded
      notice on the main site and **not** on `second` — the failure window is per
      site. Restore the main site's secret.

## U. An update migrates every site, without visiting any

Precondition: R done, plugin network-active, at least two sites. The update is
faked rather than performed: what triggers the sweep is the swept version
differing from the running one, so a Composer or git deploy that never runs
WordPress's updater reaches this the same way a real update does.

- [ ] **Rewind the network and `second` only**, leaving `second` a site whose
      code an update has reached and whose data it has not:
      ```sh
      npx wp-env run cli wp site option delete nextjs_revalidate-swept_version
      npx wp-env run cli wp option delete nextjs_revalidate-db_version --url=localhost:8080/second
      npx wp-env run cli wp option update nextjs_revalidate-allow_purge_all --format=json '["post"]' --url=localhost:8080/second
      ```
- [ ] **Load the main site's wp-admin, and nothing of `second`'s.** Expect
      `second` migrated anyway:
      `wp option get nextjs_revalidate-allow_revalidate_all --url=localhost:8080/second`
      returns `["post"]`, and `nextjs_revalidate-allow_purge_all` is gone. Nobody
      opened that site's admin, which is the whole of what this proves.
- [ ] **Expect the network stamped**:
      `npx wp-env run cli wp site option get nextjs_revalidate-swept_version`
      returns the running version — a network-wide value, not one per site.
- [ ] **Reload the main site's wp-admin three or four times.** Expect the swept
      version unchanged and nothing re-migrated: once per network per release,
      not once per admin request.
- [ ] **Clear the swept version and fake a large network**:
      ```sh
      npx wp-env run cli wp site option delete nextjs_revalidate-swept_version
      npx wp-env run cli -- bash -c 'mkdir -p wp-content/mu-plugins && cat > wp-content/mu-plugins/njr-large-network.php <<PHP
      <?php add_filter("wp_is_large_network", "__return_true");
      PHP'
      ```
- [ ] **Load wp-admin as a super admin.** Expect a warning notice reading
      `cannot migrate the … sites of this network in a single request`, naming
      the number of sites, and `wp site option get nextjs_revalidate-swept_version`
      still "could not be found" — a sweep reaches every site or it does not
      start, and it says which it did.
- [ ] **Log in as a plain site administrator** — any user without super admin —
      and load the same screen. Expect **no** such notice: nobody but a super
      admin can act on it.
- [ ] **Remove the filter** —
      `npx wp-env run cli -- rm wp-content/mu-plugins/njr-large-network.php` —
      and reload wp-admin as a super admin. Expect the notice gone and the swept
      version stamped.

## V. A large network declines rather than truncates

Precondition: Q done. This simulates a large network with a filter; it cannot be
reached otherwise without ten thousand sites.

- [ ] **Network-deactivate the plugin**, then install the filter:
      ```sh
      npx wp-env run cli -- bash -c 'mkdir -p wp-content/mu-plugins && cat > wp-content/mu-plugins/njr-large-network.php <<PHP
      <?php add_filter("wp_is_large_network", "__return_true");
      PHP'
      ```
- [ ] **Attempt Network Activate.** Expect a **refusal** naming the site count
      and telling you to activate on each site individually — not a partial
      activation, and not a silent one.
- [ ] **Go back and check the Plugins screen.** Expect the plugin still inactive.
      A network the sweep could not cover is a network the plugin does not claim
      to have set up.
- [ ] **Activate on a single site instead**, from that site's own Plugins screen.
      Expect it to succeed — the refusal exists to leave that door open. Then
      `npx wp-env run cli -- rm wp-content/mu-plugins/njr-large-network.php`.

## W. Network deactivation and uninstallation

Precondition: Q done, plugin network-active, all sites set up.

- [ ] **Network Deactivate.** Expect the settings kept on **every** site, and the
      failure window cleared on every site.
- [ ] **Network Activate, then uninstall it, keeping the files** — never Delete,
      for the reason at the top of section P:
      `npx wp-env run cli wp plugin uninstall --deactivate --skip-delete nextjs-revalidate`.
      Expect every site's options gone — check `second` explicitly,
      not just the main site. A site is torn down at the same depth on a network
      as it would be alone.
- [ ] **Expect the network's own record gone too**:
      `npx wp-env run cli wp site option get nextjs_revalidate-swept_version`
      returns "could not be found". Left behind, a reinstall would read it and
      sweep nothing.

## X. Teardown

- [ ] **`npm run stop`.**
- [ ] **`rm .wp-env.override.json`.** Not optional: wp-env merges it over
      `.wp-env.json`, so a leftover silently makes every later `wp-env start` a
      network — including the next core pass.
- [ ] **`npx wp-env destroy`** and confirm, so Part 3 starts from nothing.

---

# Part 3 — The upgraded stacks

The only stacks that upgrade a real released build in place. Two releases are
raised in turn: 1.6.9, the only one that can exercise the migration ledger's
backfill — a fresh install never can: it is stamped with the current DB version
at setup, which is precisely what the backfill exists to avoid needing — and
1.7.0, the last release with a ledger of its own. Both hold a revalidation queue,
with paths still waiting in it, which the upgrade to 2.0 drops.

## Y. Raise a real 1.6.9 site

- [ ] **Confirm the release asset URL.** Open the v1.6.9 release on GitHub and
      copy the zip's download URL. Do not assume the filename.
- [ ] **Write the override**, replacing the local plugin mount with that zip:
      ```sh
      cat > .wp-env.override.json <<'JSON'
      {
        "plugins": [
          "https://github.com/superhuit-agency/nextjs-revalidate/releases/download/v1.6.9/nextjs-revalidate-v1.6.9.zip",
          "https://downloads.wordpress.org/plugin/redirection.zip"
        ]
      }
      JSON
      ```
- [ ] **`npx wp-env destroy`**, then **`npm start`**, then confirm the Plugins
      screen shows **1.6.9**. If it shows anything else the working tree is still
      mounted and nothing below tests an upgrade. Activate it.

## Z. A 1.6.9 site, configured the old way

- [ ] **Set the legacy single URL option** — the shape 1.6.9 stores:
      ```sh
      npx wp-env run cli wp option update nextjs_revalidate-url http://host.docker.internal:8083/revalidate
      npx wp-env run cli wp option update nextjs_revalidate-secret my-super-secret
      npx wp-env run cli wp option update nextjs_revalidate-debug --format=json '{"enable-logs":"on"}'
      npx wp-env run cli wp rewrite structure /%postname%/ --hard
      ```
- [ ] **Confirm there is no ledger yet**:
      `npx wp-env run cli wp option get nextjs_revalidate-db_version`. Expect
      "could not be found" — this is what makes it a genuine pre-ledger site.
- [ ] **Publish a post and confirm 1.6.9 revalidates it.** Expect
      `= Revalidating: /…/` in the dev server console. Enter the upgrade from a
      *working* site, so that a broken one afterwards means something.
- [ ] **Leave an entry waiting in 1.6.9's queue**, so the upgrade has a row to
      drop rather than an empty table:
      ```sh
      npx wp-env run cli wp db query "INSERT INTO wp_revalidate_queue (permalink, priority) VALUES ('http://localhost:8080/left-waiting/', 7)"
      ```
      Expect `wp db query "SELECT permalink, priority FROM wp_revalidate_queue"`
      to list it at priority 7. A row inserted this way schedules no drain, so it
      sits until something else does.
- [ ] **Schedule a drain an hour out**, as 1.6.9 leaves one behind whenever its
      queue is not empty:
      `npx wp-env run cli wp cron event schedule nextjs_revalidate-queue '+1 hour'`.
      Expect `wp cron event list` to list `nextjs_revalidate-queue`. Do it last
      in this section, and stop the site next.

## AA. The upgrade from 1.6.9

- [ ] **`npm run stop`, `rm .wp-env.override.json`, `npm start`.** The working
      tree is now mounted into the same plugin directory over the same database.
      Do **not** destroy — destroying is what makes this not an upgrade. Confirm
      the Plugins screen lists **Next.js Revalidate** with the description
      "Tells a Next.js front-end which WordPress content changed…", not 1.6.9's.
- [ ] **Load any wp-admin screen.** Migration runs on `admin_init`, so one admin
      page load is the whole trigger.
- [ ] **Expect the ledger stamped**:
      `wp option get nextjs_revalidate-db_version` returns the running version.
- [ ] **Expect the URL split**: `nextjs_revalidate-domain` is
      `http://host.docker.internal:8083`, `nextjs_revalidate-endpoint_path` is
      `/revalidate`, `wp option get nextjs_revalidate-url` is gone, and the
      secret is untouched.
- [ ] **Open the settings screen.** Expect the domain and path fields populated
      with the split values — the operator should not have to retype anything.
- [ ] **Expect the 1.6.9 log moved, not lost**:
      `npx wp-env run cli -- ls -a wp-content/uploads` shows no
      `nextjs-revalidate.log`, and `tail` of the path under **Enable logs** on
      the Debug tab shows the lines 1.6.9 wrote in Y.
- [ ] **Expect the queue dropped**:
      `npx wp-env run cli wp db query "SHOW TABLES LIKE 'wp_revalidate_queue'"`
      returns nothing.
- [ ] **Read the log.** Expect, after 1.6.9's lines,
      `🗑️ Upgraded to 2.0: dropped the revalidation queue, and the 1 path(s) still waiting in it`
      — the entry left waiting in X is counted, not silently lost.
- [ ] **Expect the drain unscheduled**: `npx wp-env run cli wp cron event list`
      lists no `nextjs_revalidate-queue`.
- [ ] **Expect the setting v2 removed gone**:
      `npx wp-env run cli wp option list --search='nextjs_revalidate-*' --fields=option_name`
      lists no `nextjs_revalidate-revalidate-on-menu-save`.
- [ ] **Reload wp-admin several times.** Expect the ledger to stay put, nothing
      re-migrated, and still exactly one `🗑️ Upgraded to 2.0` line in the log.
- [ ] **Edit a template part** (section H has how — this needs a block theme).
      Expect one `= Revalidating (v2): {"subject":"templates"}` in the console,
      sent to the `/revalidate` path the split carried over: an upgraded site
      reports its templates like a new one, with no FSE switch to turn on — v2
      removed it.

## AB. Backfill from an older shape

Precondition: AA done. This rewinds the ledger to fake a site that predates it.

- [ ] **Rewind to a pre-1.5.0 shape**:
      ```sh
      npx wp-env run cli wp option delete nextjs_revalidate-db_version
      npx wp-env run cli wp option update nextjs_revalidate-allow_purge_all --format=json '["post"]'
      ```
- [ ] **Load wp-admin.** Expect the legacy option carried to its new name —
      `wp option get nextjs_revalidate-allow_revalidate_all` returns `["post"]`,
      and `nextjs_revalidate-allow_purge_all` is gone — and the ledger stamped
      afterwards.
- [ ] **Rewind again with a 1.5.0-shaped fingerprint**:
      `wp option update nextjs-revalidate-queue --format=json '[]'`, delete the
      ledger, load wp-admin. Expect the option deleted — 1.6.0 stopped using
      it — and the ledger stamped.

## AC. Raise a real 1.7.0 site

Precondition: AB done and `npm run stop` run. This replaces the upgraded 1.6.9
site with a new one.

- [ ] **Confirm the release asset URL.** Open the v1.7.0 release on GitHub and
      copy the zip's download URL. Do not assume the filename.
- [ ] **Write the override**, replacing the local plugin mount with that zip:
      ```sh
      cat > .wp-env.override.json <<'JSON'
      {
        "plugins": [
          "https://github.com/superhuit-agency/nextjs-revalidate/releases/download/v1.7.0/nextjs-revalidate-v1.7.0.zip",
          "https://downloads.wordpress.org/plugin/redirection.zip"
        ]
      }
      JSON
      ```
- [ ] **`npx wp-env destroy`**, then **`npm start`**, then confirm the Plugins
      screen shows **1.7.0** with the description "Next.js plugin allows you to
      purge & re-build the cached pages…". If it shows anything else the working
      tree is still mounted and nothing below tests an upgrade. Activate it.

## AD. A 1.7.0 site, with what v2 removed

Precondition: AC done. `npm start` has seeded the domain, path, secret and logs,
under the names 1.7.0 already reads.

- [ ] **Publish a post and confirm 1.7.0 revalidates it.** Expect
      `= Revalidating: /…/` in the dev server console after a page load or two —
      1.7.0 drains its queue on cron. Enter the upgrade from a *working* site.
- [ ] **Save the three settings v2 removed, on 1.7.0's own settings screen**:
      on Next.js API set **FSE revalidate path** to `/revalidate-fse`, on **On
      menu update** tick `page`, on **On FSE update** turn the switch on, and
      save. Expect
      `npx wp-env run cli wp option list --search='nextjs_revalidate-*' --fields=option_name,option_value`
      to list `nextjs_revalidate-fse_endpoint_path`,
      `nextjs_revalidate-revalidate-on-menu-save` and
      `nextjs_revalidate-revalidate-on-fse-save` holding those values.
- [ ] **Leave two entries waiting in 1.7.0's queue** — its rows carry a hash of
      the permalink beside it:
      ```sh
      npx wp-env run cli wp db query "INSERT INTO wp_revalidate_queue (permalink, permalink_hash, priority) VALUES ('http://localhost:8080/left-a/', SHA2('http://localhost:8080/left-a/', 256), 10), ('http://localhost:8080/left-b/', SHA2('http://localhost:8080/left-b/', 256), 10)"
      ```
      Expect `wp db query "SELECT COUNT(*) FROM wp_revalidate_queue"` to return 2.
- [ ] **Schedule a drain an hour out**:
      `npx wp-env run cli wp cron event schedule nextjs_revalidate-queue '+1 hour'`.
      Expect `wp cron event list` to list `nextjs_revalidate-queue`. Do it last
      in this section, and stop the site next.

## AE. The upgrade from 1.7.0

- [ ] **`npm run stop`, `rm .wp-env.override.json`, `npm start`.** Do **not**
      destroy. Confirm the Plugins screen lists **Next.js Revalidate** with the
      description "Tells a Next.js front-end which WordPress content changed…" —
      the description, not the version number, is what tells the working tree
      from 1.7.0.
- [ ] **Load any wp-admin screen.**
- [ ] **Expect the queue dropped**:
      `npx wp-env run cli wp db query "SHOW TABLES LIKE 'wp_revalidate_queue'"`
      returns nothing.
- [ ] **Read the log.** Expect
      `🗑️ Upgraded to 2.0: dropped the revalidation queue, and the 2 path(s) still waiting in it`.
- [ ] **Expect the drain unscheduled**: `npx wp-env run cli wp cron event list`
      lists no `nextjs_revalidate-queue`.
- [ ] **Expect the three removed settings gone**:
      `npx wp-env run cli wp option list --search='nextjs_revalidate-*' --fields=option_name`
      lists none of `nextjs_revalidate-fse_endpoint_path`,
      `nextjs_revalidate-revalidate-on-fse-save` or
      `nextjs_revalidate-revalidate-on-menu-save`, and still lists the domain,
      endpoint path and secret.
- [ ] **Expect the ledger stamped**:
      `wp option get nextjs_revalidate-db_version` returns the running version.
- [ ] **Reload wp-admin several times.** Expect still exactly one
      `🗑️ Upgraded to 2.0` line in the log: once the queue is gone there is
      nothing left for the upgrade to find.
- [ ] **Edit a template part** (section H has how). Expect one
      `= Revalidating (v2): {"subject":"templates"}` in the console: sent to the
      single `/revalidate` path, not to the `/revalidate-fse` the site held —
      which the dev server does not serve, so a templates change sent there
      shows nothing.

## AF. Teardown

- [ ] **`npm run stop`**, then **`ls .wp-env.override.json`** and expect it
      absent.
- [ ] **`npx wp-env destroy`** and confirm, so Part 4 starts from nothing.

---

# Part 4 — A WordPress below the floor

The only stack that can show the **WordPress floor** refused rather than
declared. `tests/wordpress-floor-test.php` holds the number in every file that
states it; what it cannot hold is core reading that number and declining the
activation, which it does from 5.2 on (ADR 0028). Run this part when the floor
moves.

## AG. Raise a 5.5 site

- [ ] **Write the override**, pinning core to the release just below the floor,
      a PHP it runs on, and only this plugin — Redirection's current release
      needs a newer WordPress than this:
      ```sh
      cat > .wp-env.override.json <<'JSON'
      {
        "core": "WordPress/WordPress#5.5",
        "phpVersion": "7.4",
        "plugins": [ "." ]
      }
      JSON
      ```
- [ ] **`npx wp-env destroy`**, then **`npm start`**, then confirm the release:
      `npx wp-env run cli wp core version` prints `5.5`, or a `5.5.x`.

## AH. The activation is refused

- [ ] **Plugins → Activate "Next.js Revalidate"**, deactivating it first if
      wp-env left it active. Expect a WordPress error page reading "Current
      WordPress version (5.5…) does not meet minimum requirements for Next.js
      Revalidate. The plugin requires WordPress 5.6." — the number from the
      header, and not `5.6.0`.
- [ ] **Back to Plugins.** Expect the plugin listed as inactive, and no
      **Settings → Next.js Revalidate** entry.

## AI. Teardown

- [ ] **`npm run stop`**, then **`rm .wp-env.override.json`** — a leftover pins
      every later `wp-env start` to 5.5.
- [ ] **`npx wp-env destroy`** and confirm.
- [ ] **`git status`.** Expect a clean tree, with no ticked boxes in either
      runbook.
