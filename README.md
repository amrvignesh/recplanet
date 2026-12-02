# RecPlanet

The code behind **https://recplanet.com**, a database of parks and public lands (about 68,800 places, 4.7 billion acres, each entered by hand since 2008), with an acre counter, a map atlas, a photo contest and a blog. Founded by Taylor Marshall in 2008.

The site ran on Drupal 6 until 2026. This repository rebuilt it as **one WordPress theme plus one companion plugin**, imported the old data, and has been live since **10 October 2026**.

Start here, then read [CLAUDE.md](CLAUDE.md) for how to work on it (deploying, rules, platform quirks).

---

## At a glance

| | |
|---|---|
| Live site | https://recplanet.com |
| Hosting | WordPress.com **Business** plan (Atomic): PHP 8.4, WordPress 7.x, WP-CLI, SSH. No server config, no custom Nginx, no Redis you manage. |
| Code | [`recplanet-core/`](recplanet-core/) plugin (data, URLs, admin, REST, importer) and [`recplanet-theme/`](recplanet-theme/) theme (templates, CSS, JS) |
| Other plugins on the site | Jetpack (stats, security, **Jetpack Search** answers WordPress search), Jetpack Boost (concatenates CSS/JS into `/_jb_static/`), **Site Kit by Google** (AdSense, Analytics, Search Console, PageSpeed) |
| Maps | MapLibre GL JS 4.7.1 + **OpenFreeMap** vector tiles (`liberty` style, no key) for the atlas, World Parks and the park editor's picker; **Google Maps Embed API** (free) on park and place pages. No metered Google APIs, by decision. |
| Database | WordPress tables + custom `wp_rp_*` tables (below). No spatial index (WordPress.com refuses it); lat/lng B-tree indexes instead. |
| Git | `main` on `github.com/amrvignesh/recplanet`. Line endings forced to LF (`.gitattributes`). |

## Repository layout

```
recplanet-core/          companion plugin: owns the data; survives a theme change
  recplanet-core.php     bootstrap: requires every class, calls ::init() on plugins_loaded, activation/cron
  inc/helpers.php        constants (post types, taxonomies, the 45 ACTIVITIES, STEWARD_LEVELS), table(), legacy_slug()
  inc/class-*.php        one class per concern (table below)
  inc/cli/               `wp recplanet …` importer and maintenance commands
  readme.md              plugin reference: what it registers, REST, CLI
recplanet-theme/         the theme: draws what the plugin holds
  functions.php          enqueues, main-query tweaks (search, archives), ads loader in <head>
  inc/queries.php        reads against the index/roll-up tables (rp_index_rows, rp_index_sum, rp_place_where…)
  inc/template-tags.php  output helpers (rp_park_row, rp_crumbs, pagers, rp_ad_slot…)
  inc/seo.php            titles, descriptions, canonicals, prev/next, JSON-LD, noindex for thin pages
  inc/upload.php         member photo upload
  *.php                  templates (table below)
  template-parts/        hero, ledger, growth chart, upload form, footer panorama, home trail
  assets/css/            main.css (everything), atlas.css
  assets/js/             main.js (site-wide), atlas.js (/atlas/), world-map.js (/world/)
docs/site-plan.md        the original plan (Sept 2026). Historical: the code is the truth where they differ.
migration/               Drupal 6 audit and import tooling (Python/shell); README explains sampling the old DB.
                         Big exports (samples/, *.sql, *.zip) are git-ignored.
```

### Plugin classes (`recplanet-core/inc/`)

| File | What it does |
|---|---|
| `class-post-types.php` | `rp_park` (editorial-only), `rp_photo`, `rp_contest` |
| `class-taxonomies.php` | `rp_activity` (45 fixed), `rp_facility` (typed tags), `rp_steward` (level › name), `rp_place` (country › state › county › city); `place_terms()` builds a park's place chain |
| `class-tables.php` | creates/upgrades the custom tables (`maybe_upgrade()` on every load) |
| `class-index.php` | keeps `wp_rp_park_index` in step with park posts: one row per published park |
| `class-counter.php` | acre roll-ups per scope, the ledger, `Counter::get()` / `payload()`, nightly re-sum (`rp_nightly_rebuild`, 03:15) |
| `class-rewrites.php` | every URL shape (see URLs), park/place permalinks, legacy redirects on 404, `/random/`, sitemap taxonomy list |
| `class-sitemaps.php` | adds `wp-sitemap-lists-1.xml` (photo and contest archives) and `wp-sitemap-filters-N.xml` (place × activity/facility pages with ≥ 3 places, rebuilt daily into the object cache) |
| `class-rest.php` | `/wp-json/recplanet/v1/…` (see REST) |
| `class-votes.php`, `class-votes-admin.php` | 1–5 star photo ratings, one per photo per connection (IP, /64 for IPv6), stored with the IP; RecPlanet › Votes to remove and block |
| `class-draw.php` | Contests › Prize draw: the voter prize, run by hand |
| `class-contest-admin.php`, `class-photo-admin.php` | contest and photo edit screens; approving a photo = publishing it |
| `class-park-admin.php` | the park editor's Park details box, map picker, address lookup, steward picker, Facilities tag box; **the address follows the name and place**: renaming a published park or changing its state or city moves it to `state/city/name` (stored as `rp_legacy_path`) with a 301 from the old one (`move_address()`), and the box offers "Move it" when they no longer match |
| `class-hubs.php` | RecPlanet › Hub pages: editor-written intros for any place page (`/al/hunting/`), draft or published, in the option `rp_hub_intros`; also the "At a glance" facts (stewards, places) for narrowed pages |
| `class-freshness.php` | "Is this still right?" on park pages → RecPlanet › Corrections |
| `class-messages.php` | contact form storage, Inbox and Corrections screens |
| `class-members.php`, `class-roles.php` | `/join/` and `/sign-in/` on site pages; `rp_member` role (caps added after launch go through `Roles::maybe_upgrade()`, versioned by `rp_roles_version`); members never see wp-admin |
| `class-member-posts.php` | members write blog posts at `/write/` (`rp_write_posts`): saved as `pending`, editable or withdrawable only while pending; image-only uploads ≤ 20 MB, own media only; editors emailed on submission, the author on approve (publish) or decline (trash); pending count on the Posts menu |
| `class-account.php` | `/account/` for members: name, email (switches only after the link sent to the new address is opened), password, and self-service deletion, which moves everything the member added to a new unique "Anonymous member" account (no role, no email) before removing them; editors and admins cannot delete themselves there. Also keeps core's password/email-change notices and comment notifications away from members |
| `class-comments.php` | comments: members only, every one held for an editor (forced regardless of Discussion settings), 10 an hour; open on posts and parks, closed on photos; Jetpack's comment form off; commenter emailed on approval |
| `class-settings.php` | RecPlanet › Settings (maps keys, counter, contest, message board, home text, contact/Turnstile, **Ads**, embed origins); `/ads.txt` |
| `class-tools-admin.php` | park list columns/filters, Activity suggestions, Data quality, Missing links (404 log + redirect box) |
| `class-human-scale.php` | "about one and a third football fields" copy from acreage |

### Theme templates (`recplanet-theme/`)

| Template | Page |
|---|---|
| `front-page.php` + `template-parts/hero.php` | home: counter hero (`#hero`), near me, newest places, coverage, contest, journal |
| `single-rp_park.php` | a park |
| `taxonomy-rp_place.php` | country, state, county, city pages, also narrowed to an activity/facility; hub intro on top, "At a glance" boxes on narrowed pages, and on state pages every city A to Z |
| `taxonomy.php` | activity, facility and steward ("Managed by") pages |
| `index.php` | blog list **and search results** (places from the index + cities, activities, posts) |
| `page-atlas.php` | `/atlas/`, the full-screen map (`assets/js/atlas.js`) |
| `page-world.php` | `/world/`, live world map (`world-map.js`), US choropleth, country list |
| `page-acre-counter.php` | `/acre-counter/` by country › state › city, 100 places a page |
| `page-states.php`, `page-activities.php`, `page-blog-tags.php`, `page-about.php`, `page-contact.php`, `page-join.php`, `page-sign-in.php` | the named pages (assigned as page templates) |
| `page-account.php` | `/account/` (page ID 422, "Your account"): details, password, what the member has added (photos, posts, comments with status), delete account |
| `page-write.php` | `/write/`: members write a post (classic editor with Add Media, cover photo, tags, park) and see "Your posts" with status |
| `comments.php` | the comment list and form for posts and parks; signed-out visitors get "Join free / Sign in" |
| `single-rp_photo.php`, `single-rp_contest.php`, `archive-rp_contest.php` | photos (with star voting and the vote window) and contests |

## Data model

**Posts.** `rp_park` (~68,800 published; meta `rp_acreage`, `rp_website`, `rp_street`, `rp_postal`, `rp_lat`, `rp_lng`, `rp_country`, `rp_state`, `rp_county`, `rp_city`, `rp_verified_on`, `rp_legacy_nid`, `rp_legacy_path`, `rp_meta_description`, `rp_activity_suggestions`). The classic editor is used for parks. `rp_photo` (~313), `rp_contest`, ordinary posts (~82) and pages.

**Custom tables** (`RP\table('name')` → `wp_rp_name`). Every map, list, count and search reads these, never postmeta in a loop.

| Table | Holds |
|---|---|
| `park_index` | one row per published park: post_id, title, lat, lng, acres, country (lower-case code), state (upper-case code), county and city (names), steward_term, steward_level, `activity_bits` (bit *i* = `ACTIVITIES[i]`), has_photo, published_year |
| `acre_rollup` | count and acres per scope: world, country, state, county, city, steward |
| `acre_ledger` | the "newest places" feed |
| `votes` | photo ratings with IP and voter number (16,080 imported from the old site) |
| `freshness` | "still right?" answers |
| `messages` | contact form |
| `misses` | 404s that found nothing (Missing links screen) |
| `redirects` | old Drupal path → new path (~50,000), with hit counts |

**Activities vs facilities.** Activities are the old site's fixed list of 45, stored as bits in the index (and as `rp_activity` terms). Facilities are free tags (`rp_facility`, ~1,080 terms) typed comma-separated in the park editor. Many share a slug (swimming, playground…); a URL slug resolves to the **activity first** (`Rewrites::filter_term()`).

**Places.** `rp_place` terms form country › state › county › city. A park is on its city term (or county/state when that is all it has) plus its county term. County pages count only parks whose record names the county; cities filed under a county are not added in (an open question for the owner).

## URLs

| Shape | Page |
|---|---|
| `/{st}/{city}/{park}` | US park (the old site's exact paths, no trailing slash, kept for SEO). Exact legacy path wins over a same-named park elsewhere in the state. |
| `/{st}/{park}` | US park with no city |
| `/world/{cc}/{park}` | park outside the US |
| `/{st}/`, `/{st}/{city}/`, `/{st}/county/{county}/` | state, city, county pages |
| `/world/{cc}/`, `/world/{cc}/{province}/` | country, province pages |
| any place URL + `{activity-or-facility}/` | that place narrowed, e.g. `/tx/houston/playground/`, `/world/ca/hiking/`, `/ca/county/san-diego-county/tennis/` |
| `…/page/N/` | list pages (50 a page) |
| `/activities/{a}/`, `/facilities/{f}/`, `/managed-by/{steward}/` | archives (no index page at `/facilities/` or `/managed-by/`) |
| `/photos/…`, `/contest/…` | photos and contests |
| `/atlas/`, `/world/`, `/states/`, `/activities/`, `/acre-counter/`, `/blog/`, `/blog-tags/`, `/contact/`, `/join/`, `/sign-in/`, `/write/`, `/about-us/`, `/rules/` | named pages |
| `/?s=…&per=20|50|100|200&pg=N` | search (custom paging args, see CLAUDE.md for why) |
| `/random/` | a random park (302) |
| `/ads.txt`, `/wp-sitemap.xml`, `/robots.txt` | served by WordPress/plugin |

Rewrite rules live in `Rewrites::rules()`; **after changing them run `wp rewrite flush`**. Unknown paths go through `Rewrites::legacy_redirect()` (old Drupal URLs → 301) before a 404.

## REST (`/wp-json/recplanet/v1/`)

`counter` (cached, CORS for the embed), `embed.js`, `places?bbox=w,s,e,n&limit=&activity=&activity_mode=&steward=&min_acres=&year=&no_photo=` (max 5000, largest first), `near?lat=&lng=&km=`, `stewards?q=`, `photos/{id}/rating`, `parks/{id}/freshness`, `contact`, `contact/challenge`, `join`, `draw/me`, and editor-only `admin/center|postal|geocode`.

## SEO and sitemaps

- Core sitemaps at `/wp-sitemap.xml` (~116,000 URLs): parks, places, activities, facilities, stewards, post tags, posts, pages, photos, contests, plus the plugin's `lists` and `filters` providers. Paged lists, sort variants and search results are deliberately left out; search is `noindex`.
- `inc/seo.php` prints titles, descriptions, canonicals, rel prev/next and JSON-LD. Park descriptions are whole sentences of at most 155 characters (`rp_park_meta_description()`: the editor's `rp_meta_description` wins; rules/ordinances and phone lines are skipped); park titles always carry the acreage exactly as saved (0.44, 29.26) and shorten to about 65 characters by dropping place words first (`rp_park_seo_title()`); activity pages and narrowed place pages use search phrasing (`rp_activity_noun()`: "Public hunting land in Alabama", "Parks with public restrooms near you"). Singular pages keep their exact permalink as canonical and `og:url` (parks have no trailing slash).
- Internal links to named pages are always written with the trailing slash (`/atlas/`, `/contest/`…), so no link goes through a 301.
- Search Console, Analytics (`G-TKHV8N2YZK` via Google tag `GT-55JPTV2`) and AdSense are connected through **Site Kit**.

## Ads

- **Site Kit places the AdSense code** (publisher `pub-8870077280765756`, Auto ads). The theme's own loader (Settings › Ads) is skipped whenever Site Kit places it, so the script never loads twice.
- `/ads.txt` is served from Settings › Ads › ads.txt (else generated from the publisher ID).
- Manual slots, filled by pasting an AdSense `<ins>` unit under RecPlanet › Settings › Ads (empty = nothing printed): `sidebar` and `sidebar_2` (side columns of park, place and archive pages, always separated by a content box) and `park_page_bottom`. Each prints as `.ad` with an "Advertisement" label and reserved height.
- Deliberately **no** ad in the post-vote window (AdSense bans ads in pop-ups) and none beside the star rating. Anchor, vignette and side-rail formats are meant to be off in AdSense › Ads › By site › Overlay formats; that is an AdSense setting, not code.

## Owner-facing state worth knowing (30 November 2026)

- **Privacy Policy** (`/privacy-policy/`, the WordPress privacy page) and **Terms and Conditions** (`/terms-and-conditions/`) are published and linked from the footer. Both cover member posts and comments. The Terms still read "[STATE — to be filled in before publishing]" for the governing law: the owner has to fill it in.
- Members write posts at `/write/` (page "Write a post", template `page-write.php`); editors approve them under Posts › Pending and comments under Comments.
- Open question: whether county pages should include every place in the cities under them (today Harris County shows 85, Houston alone 430).
- Placeholder pages left by earlier plugins (GeoDirectory, UsersWP, sample page) and the demo "Hello world" post were moved to draft on 2026-11-17.

## Where the history is

Commit messages describe each change in plain sentences; `git log` is the changelog. `migration/findings-2026-09-20.md` holds the Drupal audit numbers; `docs/site-plan.md` the original plan.
