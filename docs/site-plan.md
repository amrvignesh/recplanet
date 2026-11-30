# RecPlanet on WordPress: the plan

> **Historical.** This is the plan written before the build, in September 2026. The site has been live since 10 October 2026 and some details changed along the way (for example: no spatial index, facilities are typed tags, maps use OpenFreeMap with Google Embed only). For how things are now, read the [README](../README.md) and [CLAUDE.md](../CLAUDE.md); where this plan and the code disagree, the code is right.

Written 20 September 2026 from the live-site audit and the database sample. Companion documents: `migration/findings-2026-09-20.md` (what the data holds) and the approved visual direction at https://claude.ai/artifact/PrvwWn555ESYLCUAeH6AJk.

## 1. What we are building

One custom WordPress theme plus one companion plugin, hosted on WordPress.com Business, replacing a Drupal 6 site that holds 67,435 hand-made park records, a photo contest, and a blog. (Confirmed 21 September 2026 after considering theme-only.)

The plugin holds the data model (parks, photos, contests, the counter, the search index, the importer) so it survives a theme change. The theme holds the look and the templates.

Principles that decide the hard calls:

- **The record is the product.** Every park page must look complete with the data most records have: a name, a place, an acreage, three activities and a paragraph. Only 741 parks have a picture and 2,406 a website, so those are bonuses, never the layout's spine.
- **Keep every URL that ranks.** 66,320 parks live at `/{state}/{city}/{slug}` and stay there.
- **Editorial-only parks.** Members vote, upload photos and enter contests. Nobody but editors adds or edits parks.
- **The counter is a sum, not a number.** It is always recomputed from published parks, never typed in.

## 2. Content model

### `park` (custom post type, 67,435 records)

| Field | Source in Drupal | Notes |
|---|---|---|
| title | node.title | |
| body | node_revisions.body | inline styles stripped; keep p, a, br, strong, em, ul, ol, li |
| acreage | field_pacreage_value | decimal(20,2), stored in the index table too |
| website | field_parkweb_value | 2,406 records |
| legacy_nid, legacy_path | node.nid, url_alias.dst | for redirects and re-runnable import |
| street, postal | location | |
| lat, lon | location | spatial index in the custom table |
| verified_on | node.changed | shown as "last checked"; updated by the freshness tap |
| meta description | nodewords | where present |

Taxonomies on `park`:

| Taxonomy | Shape | Source | Count |
|---|---|---|---|
| `activity` | flat | field_pactivities, fixed list | 45 terms |
| `facility` | flat | parsed from Park Tags | ~80 terms after merging variants |
| `steward` | two-level: level (city, county, state, federal, tribal, other) then name | field_pownership, pattern-normalised | ~4,900 names |
| `place` | four-level: country > state > county > city | location + county parsed from Park Tags | ~50 countries, 52 states, ~200 counties, thousands of cities |

Why `place` is a taxonomy and not just meta: it gives us real archive pages for every city, county, state and country, with counts and acre roll-ups, and WordPress handles the hierarchy and the URLs.

### `photo` (custom post type)

Merges the old `photo_contest` (254) and `upload_park_picture` (59) types into one.

| Field | Notes |
|---|---|
| image | featured image |
| park | relation to a `park`, optional but encouraged; EXIF location suggests the nearest park on upload |
| contributor | WordPress user, or a legacy display name for migrated photos |
| contest | relation to a `contest`, optional |
| caption, taken_on | |
| status | pending (default on upload) → published (after approval) |
| votes, score | cached counts from the votes table |

### `contest` (custom post type)

Title, description and rules, prizes, opens_at, closes_at, voting_closes_at, status (draft, open, voting, closed), winners (photo relations), cover photo. Contest archive lists past contests with their winners. The 254 migrated photos go into one archived contest, "Photo contest 2012 to 2024", with their vote totals frozen.

### Posts and pages

The 80 blog posts become ordinary posts with their 193 tags and images. Pages: About, How this was built (method), Contest rules, Contact, Privacy. The other Drupal pages were plumbing for the old finder and are dropped.

### Custom tables (companion plugin)

| Table | Purpose |
|---|---|
| `rp_park_index` | one row per published park: post_id, lat, lon, POINT with SPATIAL index, acreage, country, state, county, city, activity bits, facility bits. Every map, near-me and roll-up query hits this, never postmeta. |
| `rp_acre_rollup` | scope (world, country, state, county, city, steward), scope_id, park_count, acres. Recomputed for the affected scopes whenever a park is published, unpublished, deleted or its acreage or place changes. |
| `rp_acre_ledger` | the public feed: post_id, delta_acres, event (added, corrected, removed), created_at. |
| `rp_votes` | photo_id, user_id, value, created_at, unique on (photo_id, user_id). |
| `rp_freshness` | park_id, user_id or IP hash, answer (yes/no), note, created_at, read_at. The "no" rows are the Corrections inbox. |
| `rp_messages` | contact form messages: name, email, subject, message, park_id, created_at, read_at. Every message is kept here and emailed; nothing depends on email arriving. |
| `rp_redirects` | old_path → new_path, hit count. Generated by the importer. |

## 3. The acre counter

**Definition.** `SUM(acreage)` over published parks, read from `rp_acre_rollup` where scope = world. Never a stored constant.

**Keeping it current.** On every park save, publish, unpublish, delete or trash, the plugin recomputes the roll-ups for that park's world, country, state, county, city and steward scopes and appends a ledger row. A nightly job re-sums everything from scratch and logs any drift, so a missed hook can never leave the number wrong for more than a day.

**What the visitor sees.**

| Layer | Content |
|---|---|
| Headline number | World total, 4,744,108,374.74 acres, as on the old site. Moves when any park is added. |
| Second line | United States, 828,975,859.79 acres, and the rest of the world, with Antarctica's 3.46 billion named so the headline stays honest. |
| Ledger | the last twenty ledger rows: "+22.43 acres, Towne Lake Park, Irving TX, today". |
| Growth chart | acres over time from the park publish dates; 2010 import, the quiet decade, the 2020 to 2026 surge. |
| Acre ribbon | on every park, city, county, state and country page: world > country > state > county > city > this place, from the roll-up table. |

Decided 21 September 2026: the world total stays the headline, as on the old site.

**Embeddable counter.** A REST endpoint `/wp-json/recplanet/v1/counter` returns the roll-ups as JSON with a five-minute cache. A one-line script tag renders the counter on any other site and links back.

## 4. URLs

### Kept exactly

- `/{state}/{city}/{park-slug}` for the 66,320 US parks that already have this shape.
- `/blog/{slug}` for posts (currently `/{slug}`; a redirect covers the old form).

### New

| Page | URL |
|---|---|
| City | `/{state}/{city}` (returns 404 today) |
| County | `/{state}/county/{county}` |
| State | `/{state}` |
| Country | `/world/{country}` |
| World park | `/world/{country}/{slug}` |
| Facility in a place | `/{state}/{city}/playgrounds`, `/{state}/playgrounds` |
| Activity in a place | `/activities/fishing`, `/activities/fishing/{state}`, `/activities/fishing/{state}/{city}` |
| Steward | `/managed-by/{slug}` |
| Contest | `/contest`, `/contest/{slug}`, `/photos/{slug}` |
| Atlas | `/atlas` |

### Redirected (generated by the importer into `rp_redirects`)

Every URL that answered on the old site answers on the new one (decided 23 September 2026: no broken links). The old Park Tag pages (49,784 of them, "City State Facility" mostly) go to the city page narrowed to that facility or activity (`/mi/kalamazoo/skate-parks/`), or the state page narrowed, or the one park with that name, or a city, state or county page, or, for stray tags, a site search. The raw `taxonomy/term/N` paths get the same targets; `node/N` resolves by the Drupal node id kept on every imported record; member pages, member blogs, feed and track suffixes and the old page aliases are mapped in code. Old image paths under `sites/default/files/` cannot be redirected: WordPress.com answers image requests before WordPress runs.


| Old shape | Count | New target |
|---|---|---|
| `category/park-tags/{city-state-facility}` | 50,309 | the facility-in-place page when the tag parses, else the city or state page |
| two-segment park aliases (`{state}/{slug}`, `{city}/{slug}`) | 1,684 | the park's new canonical URL |
| one-segment park aliases | 211 | the park's new canonical URL |
| aliases containing `[location-province_0]` | 75 | the park's new canonical URL |
| 75 US aliases whose state segment disagrees with the location | 75 | keep the old path as the redirect source, canonical from the location record |
| blog posts at `/{slug}` | 80 | `/blog/{slug}` |
| photo contest entries at `/{slug}` | 254 | `/photos/{slug}` |
| `user/*`, `users/*`, forum | all | home |

WordPress.com has no server-level redirect map, so the plugin resolves redirects on the 404 path with one indexed lookup, which is fast and the standard approach there.

### Sitemaps

67,000 parks plus tens of thousands of place and facility pages need a sitemap index; WordPress core caps each sitemap file at 2,000 URLs and handles the index. Today only 5,178 URLs are in the sitemap. This alone should be the largest search-traffic change of the project.

### SEO: how every old address survives, and what improves (decided 26 September 2026)

1. Park URLs are character-for-character the old ones, with no trailing slash, because that is how every inbound link was written. Requests with a slash 301 to the exact address; core's own canonical redirect is switched off for parks so it cannot bounce old links the other way.
2. Every other old address 301s in one hop to the canonical form of its target: place and facility pages end with a slash, parks do not, searches keep their query. Redirect targets are normalised at redirect time so no chain forms.
3. Missing pages send a real 404. Thin place pages (fewer than three parks) carry noindex. Sort and page parameters point their canonical at the base page.
4. Duplicate place terms are merged (same name under the same parent is one place; the oldest term stays, children and parks move to it), so one city has one page and one set of links. Country and state URL segments come from the code in term meta, never from a slug that WordPress had to make unique.
5. Sitemaps: WordPress core sitemaps (Jetpack's module is switched off because it omits custom post types and taxonomy pages), listing parks, photos, contests, posts, pages, places, activities, facilities and tags, never users.
6. Every featured image carries alt text (the park's or photo's title); the importer and the member upload set it, `wp recplanet import alts` backfills.
7. Titles carry the figures people search for (state and city counts, acres), descriptions come from the old meta description where there was one, BreadcrumbList, ItemList, WebSite and Organization schema are emitted, and the web fonts and logo no longer block the first paint.

Launch checklist on production: search-engine visibility on, robots.txt allowing, `/wp-sitemap.xml` submitted in Search Console, the Google Maps key restricted to the production referrer, then the sequence `places`, `rebuild`, `import redirects`, `import parkpaths`, `import alts` after the final park import.

## 5. Members, photos and the contest

Contest mechanics, restored from the old site's own contest page (5 October 2026): the photo prize goes to the first photo whose stars add up to the contest's target (3,000), and the voting prize goes automatically to the voter whose vote is the winning number in the contest (10,000). Every new vote in an open contest gets the next voter number, shown to the voter at once; the winning voter sees a claim code immediately and sends it through the contact page, and the editor is emailed. Target, winning number, a starting count and the voting prize are fields on the contest. One vote per connection per photo; anyone can vote; only members enter. Every vote is stored with its IP address (the server's own view of it, never a forwarding header a visitor could forge); a connection is that address, or the /64 network for IPv6, whoever is signed in and whatever the browser. The old site's 16,080 votes are rows too, imported with their addresses by `wp recplanet import votes`, so totals and voter numbers continue and an address that voted on the old site cannot vote on the same photo again. RecPlanet › Votes lists the busiest addresses and latest votes, removes an address's new votes with a recount, and blocks addresses. The manual draw remains for anything extra. Left out of the old page's text because they no longer fit: the park creation contest (members do not add parks, and park 50,000 is long past) and the requirement to prove ads are visible (the new site carries no ads).

Clarified 23 September 2026: the contest is for recreational photos of any subject (the old entries were sunsets, waterfalls, birds, an outhouse), taken in a park or other recreational area as the old rules say; naming the park is optional. Separately, a member can add a photo of a specific park from that park's page, and may tick to enter it in the contest too. Entries carry a title, a few words, and free tags (the old Contest Tags: Florida, water, sunset).

**Roles.** Administrator and Editor manage parks, contests and moderation. A custom `member` role can upload photos, vote, comment, and see their own dashboard. Members cannot create or edit parks. Registration asks for email confirmation; WordPress.com's Akismet plus a honeypot handles the spam that filled the old user table.

**Photo upload.** A front-end form: pick the image, pick the park (search as you type, with the nearest park suggested from the photo's EXIF location), caption, optional contest entry, a checkbox confirming the contributor holds the rights. The photo lands in "pending"; an editor approves from the normal WordPress list. Approved photos appear on the park page and in the contributor's gallery.

**Contest flow.** An editor creates a contest with dates and prizes. While open, members enter photos. When voting opens, any signed-in member can give each photo one vote; a member can change or withdraw their vote until voting closes. When closed, the editor confirms winners, the results page is published, and the winning photo becomes the home page hero for the following week with the photographer credited.

Decided 21 September 2026: as on the old site, visitors can vote without an account. Abuse control is one vote per photo per browser plus IP rate limiting; signed-in members' votes are tied to the account and can be changed until voting closes.

**Migration of the old contest.** 254 photos, their 16,084 votes summarised into a count and score per photo, contributor display names kept, all in one archived contest so the historical results stay visible.

## 6. Pages and templates

| Template | What it shows |
|---|---|
| Home | parallax hero with the counter, near-me with activity chips, hand-made band, acre ribbon, coverage, contest, journal, contribute |
| Park | acre ribbon, name, place, body, activity and facility chips, acreage with the human-scale comparison (1.75 acres is "about one and a third football fields"; Yellowstone is "2,700 Central Parks"; generated from acreage alone), steward, address and map, website, photos, "also in this city", provenance (added, last checked, "still accurate?" tap), suggest-a-correction |
| City, county, state, country | acre ribbon, count and acres, the map of places in it, facility chips that filter, list sortable by acres or name, sub-places |
| Facility in place, activity in place | the same list template with a lead paragraph generated from the numbers ("Where to fish in Maryland: 412 places across 1.2 million acres") |
| Atlas | full-screen map with clustering, viewport-bounded requests, filters for activity (any number at once; places with any of them), facility, steward (a type-ahead over the steward names and levels; those with places in view rank first) and size, "within 15 minutes" mode |
| Contest hub, contest single, photo single | open contests, past winners, entry form, voting |
| Blog list, single post | |
| Member dashboard | my photos and their status, my votes, my entries |
| Search | one box that matches parks, cities, states and activities as you type |
| About, Method, Contest rules, Contact | |

Mobile first throughout: the current site has no viewport tag, and most park searches happen outdoors on a phone.

## 7. First-release features (agreed 20 September)

1. Live counter with ledger feed and growth chart.
2. Acre ribbon on every page.
3. Human-scale comparisons on every park page. 1.75 acres is "about one and a third football fields". Yellowstone is "2,700 Central Parks". Generated from acreage alone, and it's the line people will quote and share.
4. Auto-generated share images per park, city and state.
5. Time-of-day and season in the hero scene.
6. Near-me with activity chips; the atlas.
7. Contest with photos pinned to parks; weekly winner hero takeover.
8. One-tap "still accurate?" freshness on every park.
9. Embeddable counter widget.
10. Activity-in-place and facility-in-place pages.

Second release: passport (visited parks and acres explored), day plan, city and state report cards with per-resident figures, spin-the-globe.

## 8. Search and maps on WordPress.com

- **Maps** (final, 21 September 2026, revised after Apple proved impractical): **Google Maps Embed API**, free and unlimited, for anything that is one place: the map with a pin on every park page, Street View, and an embedded directions panel; key restricted to the Embed API alone. **MapLibre GL JS with OpenFreeMap vector tiles**, no key, no account, no limit, for everything that shows our own data: the atlas (clustering with count and acres, activity lens, year scrubber, no-photo mode, drag-rectangle select-an-area, travel rings), and the city, county and state maps. The base map is styled in the brand colours through the style file. Fallback: Protomaps PMTiles hosted in our own uploads folder, same library, same code, switched by one URL. Travel time is a straight-line estimate. Bad coordinates are fixed once, editorially, with Nominatim at its one-request-per-second policy. No Apple, no Google metered APIs.
- **Near me**: browser geolocation, then a radius query on the spatial index, results ordered by distance, walking-time estimate from straight-line distance.
- **Search box**: park titles, place names and activity names from a small dedicated table with a FULLTEXT index; no external service.
- **Caching**: WordPress.com's page cache and CDN in front; the plugin caches roll-ups and API responses in the object cache with invalidation on park save.


### The atlas: map features (added 21 September 2026)

Demonstrated on real Texas data in the prototype (https://claude.ai/artifact/944CiAnYd9ZRUAkXNRfGEv, Atlas page):

- **Clusters that count acres.** Zoomed out, each cluster shows the number of places and the acres they hold. Click to open it.
- **Four views of the same data.** Places; acres, where dot size is acreage; managed by, coloured city / county / state / federal; density heat.
- **Activity lens.** Pick one activity and everything else fades; the in-view counts follow.
- **Put me here.** Tap the map to place yourself; rings show 15 minutes on foot, by bike or 30 by car; the list orders places by travel time.
- **Select an area.** Draw a box and get a counter for it: places, acres, what you can do there, who manages it, largest first. A counter for any neighbourhood.
- **Watch it grow.** A year scrubber from 2010 to 2026 with a play button; the map fills in as the records were added.
- **Contribute mode.** Show only places with no photo yet, so contest entries go where they fill a gap.
- **In-view counter** always shows places and acres for whatever is on screen with the current filters.
- **Live site**: the atlas on MapLibre with OpenFreeMap tiles in the brand colours, viewport-bounded data requests to our own endpoint, a shareable URL for any view; Google Embed for the single-park map, Street View and directions. Routed minutes, Google Places details and the 3D flyover are out of scope.

### The home page side companion (added 21 September 2026)

A hiker walks a trail down the right edge of the home page as the visitor scrolls, past trail markers that name each section and light up once passed; clicking a marker scrolls there. A road-trip car is the alternate; the theme can switch by page or season. Hidden below 1300px and for reduced-motion users.

## 9. Migration

### What to export from Drupal, and how

Table exports only, no joins. In phpMyAdmin: select the database, Export, Custom, tick these tables, SQL format, Go. Under 250 MB total.

`node`, `node_revisions`, `content_type_world_parks`, `content_field_pactivities`, `content_field_parkimage`, `content_type_photo_contest`, `content_type_upload_park_picture`, `content_field_park_picture`, `content_type_blogs`, `content_field_blog_image`, `content_field_node_image`, `location`, `location_instance`, `url_alias`, `term_data`, `term_hierarchy`, `term_node`, `vocabulary`, `content_node_field`, `content_node_field_instance`, `files`, `votingapi_vote`, `comments`, `nodewords`, `users` (only uid and name are used, for photo credits).

Plus the files folder `sites/default/files` over FTP, about 1.7 GB, mostly contest and park photos.

Skip everything else, in particular `watchdog`, `boost_cache`, `captcha_sessions`, `spam_*`, `sessions`, `cache_*`, `search_*`, `location_old`, `parks`, `migrate_*`.

### The importer

A WP-CLI command in the companion plugin, run over SSH on WordPress.com, reading the exported SQL loaded into a scratch database or parsed directly.

- Keyed on `legacy_nid`, so running it twice updates rather than duplicates.
- `--since=<timestamp>` re-imports only nodes changed after that time, for delta syncs during the build.
- Cleans HTML: strips `style`, `class`, `font`, `span` wrappers and Word artefacts; keeps paragraphs, links, lists, emphasis.
- Normalises ownership into steward level and name by pattern; unmatched values go to level "other" with a report.
- Backfills activities for the 16,124 parks that have none, from Park Tags (about 4,000, mostly Hunting on wildlife areas) and from the description text (about 800), as suggestions held in a review queue that the editor approves in bulk (decided 21 September 2026).
- Parses each Park Tag into place and facility; unparseable tags go to a report, not to the site.
- Takes the first location row when a park has two.
- Flags the 42 duplicate pairs, the 8 zero-coordinate parks, the 111 stateless US parks and the 989 acreage-less parks in a report for editorial review after import.
- Writes every old path into `rp_redirects`.
- Rebuilds `rp_park_index` and the roll-ups at the end.

### Cutover

1. Full import into the new site while it is still private. Review the reports, fix data, iterate on the importer.
2. Build and test the theme against real data.
3. Weekly delta imports so new parks keep flowing across.
4. Launch week: final delta, a one-day content freeze on the old site, DNS to WordPress.com, redirects live, sitemaps submitted, old site kept read-only for a month as a fallback.

## 10. Order of work

1. Companion plugin: post types, taxonomies, custom tables, counter, importer. Import real data.
2. Theme: home, park, place pages, atlas, search. Mobile first.
3. Members, photo upload, moderation, contest, voting.
4. Share images, freshness tap, embeddable counter, ledger and growth chart.
5. Redirects, sitemaps, structured data, performance pass.
6. Delta syncs, cutover rehearsal, launch.

### Place terms (fixed 23 September 2026)

WordPress keeps term slugs unique across a taxonomy, so the second Springfield gets a slug like `springfield-union-county`. Places are therefore found by name under their parent, and every place term carries `rp_slug`, the segment its URL uses, in term meta. Cities sit under their county when the record names one, else directly under the state, and a park with both carries both terms. `wp recplanet places` repairs any park that is on the wrong term.

### The admin side (completed 26 September 2026)

Parks: a Park details box (country, state, city required; county, address, acreage, coordinates, website, last verified), a Managed by box (one steward, found by typing among the thousands on file, or a new name added under its level), activities and facilities as alphabetical checklists, a coordinates map (click or drag a pin; Find by address through Google Geocoding with a server key; opens on the city's other parks), a postal code that fills city, county and state from parks already on file with that code, a slug made from the name even when the draft was saved first (`wp recplanet slugs` repairs old ones and redirects their addresses), the classic editor, list columns for city, state and acres, a state filter and a "missing" filter (acreage, coordinates, city, activities, suggestions, photo). Parks › Suggestions approves the backfill's proposals in bulk or per activity, in batches that never time out. Photos: a Photo details box (park with live search, contest, taken on, photographer), list columns with thumbnail, park, contest and rating, and a pending count on the menu; approving is publishing. Contests: a Contest details box (status, three dates, prizes, three winners picked from the entries by rating) and list columns. RecPlanet menu: Inbox and Corrections (each message with the sender's address and a block button; blocked addresses can neither vote nor write), Missing links (every address that reached the site and found nothing, with hits and referrer, turned into a redirect in one box; redirects added by hand listed with their hits), Data quality (the counter's numbers, each linking to the parks to fix, and a rebuild button), Prize draw, Settings. Member registration is on with the Member role as default; it must be on in production too. Members join at /join/ and sign in at /sign-in/ on the site's own pages (honeypot, timing, rate limit and captcha as on the contact form); core's login and registration links point there, lost-password and logout stay on core's screens. Members never see wp-admin or the admin bar: a member who lands there is sent to the contest page, while form handlers keep working.

## 10a. Settings held in the admin

A settings page in the plugin holds the Google Maps Platform API key (decided 21 September 2026: entered by the admin, never in code), the counter display options, contest defaults, the embed widget's allowed origins, and (added 23 September 2026) the contact form: the address messages go to and optional Cloudflare Turnstile keys.

### Inbox and corrections (added 23 September 2026)

A top-level RecPlanet menu in the admin holds the Inbox (contact messages) and Corrections (visitors who tapped "Something changed" on a park). Each shows an unread count on the menu, in the admin bar and in a dashboard widget; rows can be marked read, unread or deleted, one at a time or all at once. The contact form on /contact/ is the theme's own, not the Jetpack block: it stores the message, emails it with a reply-to header, and is guarded by a honeypot, a timing check, five messages an hour per visitor, and a captcha. The captcha is a signed arithmetic question by default, needing no outside account; entering Turnstile keys in the settings switches it to Cloudflare Turnstile.

## 11. Decisions still open

| Decision | Recommendation |
|---|---|
| The 16,264 parks with no activities | import as-is, show "activities not yet recorded", prioritise for editorial |
| The 1,601 parks with no description | import as-is, generate a one-line lead from place, steward and acreage |
| Contest cadence and prizes | monthly, prizes as today |

Signed off 21 September 2026: atlas features, hiker as default with the car as alternate, the inner pages, and the features sheet as first-release scope.
| Rights on migrated Flickr-sourced photos | owner to check before they are re-published |

## 12. Nothing more is needed from the old database for planning

Every remaining detail (vote totals, contest tags, the stored activity order, blog images, page texts) is read by the importer from the table exports listed above. No further ad-hoc queries.
