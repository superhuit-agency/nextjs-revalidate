# A site adds its own headers, encrypted at rest, and basic auth is one of them

Decided while triaging #228, for v2.2.0. Amends ADRs 0023, 0039 and 0042.

A front-end can sit behind a protection that lets a request through only if it
carries a given header: Vercel's Deployment Protection, Cloudflare Access, a
proxy. The plugin could send none, so every delivery was answered 401 before it
reached the route. The one protection it did support, basic auth, had its
credentials in the **revalidate domain** (ADR 0042), where the settings screen
shows the password in clear.

## The decision

**A setting holds a list of extra headers**, as names and values, sent with every
request to the front-end, probes and followed redirects included.

**Any name but two.** `X-Nextjs-Revalidate-Secret` and `Content-Type` are the
plugin's. `Authorization` is allowed: when a site defines it, the secret moves to
`X-Nextjs-Revalidate-Secret`, as ADR 0042 already does for basic auth. The secret
is still in exactly one header, and the contract stays version 2.

**Credentials leave the domain.** The upgrade, and any later save of a domain
holding some, turn them into an `Authorization: Basic …` extra header and strip
them from the domain. The request sent is the same. Credentials typed into the
domain replace an existing `Authorization`, and a notice says so; if the same save
also changes that header, the domain is refused.

**The extra header wins over a URL's credentials.** Without an `Authorization`
extra header, credentials in a URL — a site not migrated yet, or a `Location`
naming its own — are sent as ADRs 0039 and 0042 say.

**Values are encrypted in the database**, with the sodium functions WordPress
bundles. The key comes from an optional `wp-config.php` constant, or else from
WordPress's salts. Reading tries the constant, then the salts, so a constant added
later locks nothing out; the next save writes with the constant. Names are stored
in clear, so that a notice can name a header it cannot read.

**A value is never stored in clear.** If encryption fails, a save refuses the row,
and the upgrade leaves the credentials in the domain and tries again later.

**A value that cannot be decrypted stops the site's revalidations.** Every one is
refused, probes included, and a notice names the headers to type again. Sending
without them would trade a clear cause for an unexplained 401 — or let a staging
site running a copy of production's database reach production's front-end.

**A saved value is never sent back to the browser**, not even in the page's source.

## Considered options

**A constant or a filter instead of a setting.** Keeps the values out of the
database. Rejected because it needs file access, which the operator who types the
domain and the secret may not have.

**Keep credentials in the domain, beside the setting.** Rejected: it keeps the
password on screen, and leaves two places that can contradict each other. That
contradiction is why ADR 0042 rejected a setting; moving the credentials out of
the domain removes it.

**Hash the values.** Not possible: the plugin has to send them.

**Encrypt the revalidate secret too.** Rejected. It only lets its holder trigger
revalidations, while every site has one, so a change of salts would stop every
site instead of only those with extra headers. It is to be hidden from the
browser as these values are, separately.

## Consequences

**Encryption protects a copy of the database, and nothing more.** Whoever can read
`wp-config.php` or run PHP on the site can read the values. Where WordPress keeps
its salts in the database, because `wp-config.php` defines none, a copy of the
database holds the key as well, unless the constant is defined.

**Rotating the salts makes the values unreadable**, on a site without the constant.
Some security plugins rotate them on a schedule; the constant is for those sites.
The settings screen says when values still depend on the salts.

**Rolling back to 2.1 loses basic auth** until the credentials are typed into the
domain again.

**Code can still supply the headers**, through WordPress's own `pre_option_` filter.
Such values are in clear, so a read has to tell them from encrypted ones. The
plugin itself never writes one.

## Amended before v2.2.0 was released

**A value in clear is encrypted on the next admin request.** The settings, and so
the encryption, are registered on `admin_init`. A write from WP-CLI, cron or a
REST request skips it, and left the value in clear for good.

**A header code supplies with an empty or invalid name or value is an unreadable
header.** It used to be left out of the request in silence: an environment
variable that was not set gave the unexplained 401 this record set out to avoid.
A header reserved for the plugin is still ignored.

**Credentials found in the domain by the upgrade replace a stored
`Authorization`**, as typed ones do. Keeping the stored one assumed it was the one
being sent. After a rollback it is not: 2.1 sends the domain's credentials, so
upgrading again threw away the ones in use.

**A block editor screen is handed the unreadable header notice**, because core
hides `admin_notices` there. The degraded notice yields to it everywhere: a refusal
never enters the failure window, so what that says is out of date.
