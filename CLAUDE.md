# Working on RecPlanet

Read [README.md](README.md) first: what the site is, how the code is laid out, the data model and the URL map. This file is how to work on it safely.

## The one thing to remember

**The SSH site is production.** `recplanet.wordpress.com@ssh.wp.com` (`~/htdocs`) serves https://recplanet.com directly. There is no staging copy (recplanet.wpcomstaging.com now 301s to the live site). Every file copied there is live immediately.

- **Ask the user before each deploy or server change**, every change round. An earlier "go ahead" does not carry over to new work. Read-only checks over SSH are fine once access for the round is agreed.
- Moving site content (publishing, drafting, deleting pages/posts, changing options) is a production change too: ask first, and prefer reversible actions (draft, not delete).

## Deploying

There is no PHP on the developer's Windows machine and Docker is usually off, so **the server's `php -l` is the only lint**.

```sh
SSH='ssh -i ~/.ssh/recplanet_wpcom -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=20 recplanet.wordpress.com@ssh.wp.com'
F="recplanet-core/inc/class-x.php recplanet-theme/single-rp_park.php"     # repo-relative paths
tar czf - $F | base64 -w0 | $SSH "mkdir -p ~/rp-stage && cd ~/rp-stage && base64 -d | tar xzf - \
  && for f in \$(find . -name '*.php'); do php -l \$f || exit 1; done \
  && cd ~/htdocs/wp-content && tar czf ~/rp-backup-YYYYMMDD.tgz <the same files under plugins/ and themes/> \
  && cp … (into plugins/recplanet-core/ and themes/recplanet-theme/) && rm -rf ~/rp-stage \
  && cd ~/htdocs && wp cache flush && wp edge-cache purge --domain=recplanet.com --yes"
```

- Binary streams over this SSH shell arrive corrupted: always pipe tar through `base64` both ways. `scp`/SFTP is rooted in `htdocs` and is not used.
- Plain `ssh recplanet.wordpress.com@ssh.wp.com` is refused; the key `~/.ssh/recplanet_wpcom` is required.
- Back up the files you replace to `~/rp-backup-YYYYMMDD[b,c…].tgz` and tell the user where.
- After changing rewrite rules: `wp rewrite flush`. After changing CSS/JS: bump `RP_THEME_VERSION` in `recplanet-theme/functions.php` (Jetpack Boost bundles by version).
- Always purge both caches: `wp cache flush` (memcached page cache) and `wp edge-cache purge --domain=recplanet.com --yes`. Test with `?nocache=$RANDOM` on URLs.
- Then verify on the live site with `curl` (status codes, counts, markup) and say plainly what could not be checked without a browser or a login.

## Git

- Commit only when asked or as the agreed end of a deploy round. Commits carry **only the user's git identity: no `Co-Authored-By` or other Claude/AI attribution lines**, whatever a tool default suggests.
- Messages are plain sentences about what changed for the site's visitors or editors (see `git log`).
- `.gitattributes` forces LF, but some working-copy files are CRLF (e.g. `single-rp_park.php`). Scripted edits must match the file's line endings.
- Pushing to GitHub happens only when the user asks.

## Platform quirks (WordPress.com Atomic)

- SSH sessions drop after ~20 minutes or on network blips: run long jobs as idempotent batches from a local retry loop (`migration/import-batches.sh`), never `nohup`.
- WP-CLI has 512 MB; the memcached object cache grows per post touched. Loops over many posts must call `wp_suspend_cache_addition(true)` and `RP\Index::free_memory()` every few hundred rows.
- `WP::handle_404()` returns early when the query is already flagged 404 in `pre_get_posts`, so `Rewrites::legacy_redirect()` sends the 404 status itself.
- **Jetpack Search answers the main search query**: at most 100 a page, and it 404s any page starting past the 1,000th result. The theme pages search with its own `?per=`/`?pg=` and keeps the posts query's `paged` under that depth (`functions.php`, `index.php`).
- **WordPress.com's comment layer** (Jetpack Comments / "Verbum", from the `wpcomsh` mu-plugin) takes over the comment form and can switch `comment_registration` off for Facebook sign-ins. `RP\Comments::early()` forces `enable_verbum_commenting` off before `plugins_loaded`; keep it there.
- **Place terms need `rp_level`, `rp_code` and `rp_slug` term meta** or their pages count 0, link as `?rp_place=` and 404 at the pretty URL. The term's own slug may carry a suffix (`rushville-ny`); the URL segment is `rp_slug`. `Taxonomies::ensure_place_meta()` fills them in on every save and assignment (it fixed 45 hand-made terms on 2026-12-01), so places made on the Places screen or over REST are fine; still check after a bulk import.
- **A park can have several stewards.** The main one is the first listed: `Taxonomies::park_stewards()` orders them by the order they were given (`rp_steward` is registered with `sort`, so assignments record it), then by which the description names first. The index (`steward_term`), the park page's level chip and the editor's picker all use it; steward pages, the atlas filter and the park page's list read every assigned steward.
- **When a park changes place or steward, both the old and the new place are recounted** (`Index::upsert()` → `Counter::park_left()`).
- **Don't trust `get_terms( 'child_of' )` on `rp_place`**: core's cached hierarchy (option `rp_place_children`) went stale during the import and hid 1,518 cities. It was rebuilt on 2026-11-30 (`delete_option( 'rp_place_children' )`), but read parent links from `term_taxonomy` where it matters (see the A–Z directory in `taxonomy-rp_place.php`), and rebuild it after any bulk import.
- The database refuses spatial indexes; lat/lng B-tree indexes are the design.
- `wp --user=1` fails: the admin's user ID is not 1.
- Image paths get a platform 404 before WordPress runs, so they cannot be redirected.

## Product rules (decided with the owner; don't undo without asking)

- **Parks are editorial-only.** Members vote, upload photos and enter contests; only editors add or edit parks.
- **No editorial bookkeeping on visitor pages**: no "added on", "last checked", surveyor names or growth charts outside the About page.
- **The acre counter is always a sum** over published parks (`park_index` → `acre_rollup`), never a typed number. The headline is the world total, Antarctica included.
- **Keep every old URL working**: park paths are the old Drupal paths exactly; anything else old must 301 (redirect table, `legacy_redirect`).
- No forum. Voting is open to visitors without an account, one vote per photo per connection.
- **Members get no email but account confirmation, email verification and two-factor messages** (decided 2026-11-30). No "your post / comment is live" mails, no newsletters; outcomes show on `/write/` and `/account/`. Mail to the site's own address (new submissions, contact messages) is fine. The voter-prize winner emails in `class-draw.php` predate this rule and are still on; ask before changing them.
- **Deleting an account never deletes content**: it moves to a new unique anonymous account (`RP\Account::anonymise()`).
- **Members' posts and comments go live only after an editor approves them.** Posts: pending until published, editable by the member only while pending. Comments: members only, on posts and parks (not photos), every one held. Keep those rules in code, not in the Discussion settings.
- Maps stay free: OpenFreeMap + MapLibre, Google **Embed** only. No metered Google Maps APIs or billing account.
- Brand: lime `#88B500`, sky `#0FB8E6`/`#00A7F4`, orange `#E85305`, hill greens `#2F6B3A`/`#4E8C3A`/`#9ED36A`, ink `#131313`; Bricolage Grotesque, Nunito Sans, Caveat (tagline only).
- **Ads must stay non-aggressive and within AdSense policy**: no ads in pop-ups/dialogs, none next to the voting stars, never two side ads touching, no wording that ties prizes to seeing ads (the old "AdBlock users will not receive prizes" line was removed). See README › Ads.
- The owner dislikes many small manual steps: batch questions, give exact click paths when something must be done in an outside dashboard (AdSense, Search Console).

## Privacy

Treat the user's and owner's personal details as private. Never send them to outside services (search queries, APIs, headers). Public facts already on the site (the founder's name, the AdSense publisher ID in `/ads.txt`) are fine in code and docs.

## Checking your work

- The site has ~68,800 parks and ~8,700 place pages, so check samples, not single pages: e.g. compare every activity button's count with its page, curl a few hundred random sitemap URLs, and test page 1, a middle page and the last page of lists.
- Useful public probes: `/wp-json/wp/v2/rp_park?per_page=1` (X-WP-Total header), `/wp-sitemap.xml`, `/?s=…`, `/random/`.
- Server-side reads: `wp option get …`, `wp post list …`, `wp eval '…'`.
