# RecPlanet Core (companion plugin)

Owns the data. The theme draws it.

## What it registers

| Thing | Name | Notes |
|---|---|---|
| Post type | `rp_park` | editorial-only; URLs `/{state}/{city}/{slug}` and `/world/{country}/{slug}` |
| Post type | `rp_photo` | members upload; pinned to a park and optionally a contest |
| Post type | `rp_contest` | dates, prizes, winners |
| Taxonomy | `rp_activity` | the 45 fixed values, seeded on activation; also stored as bits in `park_index.activity_bits` |
| Taxonomy | `rp_facility` | parsed from the old Park Tags at import (~1,080 terms now); editors type them comma-separated in a tag box. A slug shared with an activity resolves to the activity in place URLs. |
| Taxonomy | `rp_steward` | level (city, county, state, federal, tribal, other) > name. The park edit screen's Managed by box finds one by typing or adds a new name under its level; a steward saved without a level (the Stewards screen) is adopted under the level its name implies. `wp recplanet stewards` repairs any left over. `/managed-by/city-of-austin/` redirects to the real slug `city-city-of-austin`. |
| Taxonomy | `rp_place` | country > state > county > city; drives the city and state pages |
| Role | `rp_member` | upload photos, vote, enter contests; cannot touch parks |

Custom tables (prefix `wp_rp_`, created and upgraded by `class-tables.php`): `park_index` (one row per published park; lat/lng B-tree indexes, since WordPress.com refuses spatial ones), `acre_rollup`, `acre_ledger`, `votes`, `freshness`, `messages`, `misses` (404 log), `redirects`.

Sitemaps (`class-sitemaps.php`): core's sitemaps plus `lists` (photo and contest archives) and `filters` (every country, state and city page narrowed to an activity or facility with at least 3 places, built once a day into the object cache). Steward pages are switched on in `Rewrites::init()`.

Admin screens: RecPlanet › Inbox, Corrections, Votes, Data quality, Missing links, Settings; Parks › Activity suggestions; Contests › Prize draw.

## The counter

`RP\Counter::payload()` returns the world, US, Antarctica and rest-of-world totals, the last twenty ledger rows and the headline choice. It is always a sum over `park_index`, recomputed for the affected scopes on every park save and re-summed nightly (`rp_nightly_rebuild`). Drift is recorded and shown on the settings page.

REST: `GET /wp-json/recplanet/v1/counter` (cached five minutes, CORS for the embed widget), `/embed.js`, `/places?bbox=w,s,e,n&limit=&activity=&activity_mode=&steward=&min_acres=&year=&no_photo=` (up to 5000, largest first; activity: one name or a comma list, places with any of them, `activity_mode=all` for every one; steward: level slugs and/or steward term ids, comma-separated), `/near?lat=&lng=&km=`, `/stewards?q=&bbox=` (type-ahead for the atlas), `/photos/{id}/rating` (1–5 stars), `POST /parks/{id}/freshness`, `/contact` and `/contact/challenge`, `/join`, `/draw/me`, and editor-only `/admin/center`, `/admin/postal`, `/admin/geocode` (the park editor's map and postal-code helpers).

## Settings

RecPlanet › Settings (the old Settings › RecPlanet address forwards there): Google Maps key, Map ID and server geocoding key; counter headline; contest and photo defaults and the message after a vote; header message board; home page text; contact form and Cloudflare Turnstile keys; **Ads** (admins with `unfiltered_html` only: ads.txt, a loader script that is skipped when Site Kit places AdSense, and the `sidebar`, `sidebar_2` and `park_page_bottom` slots); embed origins. `/ads.txt` is answered by `Settings::ads_txt()`.

## Importing from Drupal 6

1. Load the exported Drupal tables into the WordPress database with the prefix `d6_` (phpMyAdmin: import the SQL, then rename, or edit the dump's table names first).
2. Copy `sites/default/files` somewhere the server can read.
3. Over SSH:

```
wp recplanet import parks --files=/path/to/files            # first run, all parks
wp recplanet import parks --since=2026-09-01                 # later runs, only what changed
wp recplanet import photos --files=/path/to/files
wp recplanet import blogs
wp recplanet import redirects                                # the 50,309 category/... aliases
wp recplanet backfill                                        # propose activities where there are none
wp recplanet approve --activity=Hunting                      # or --all
wp recplanet rebuild                                         # index and roll-ups from scratch
wp recplanet report                                          # data-quality counts
```

Maintenance commands, all safe to re-run:

```
wp recplanet places      # put every park on its place term and give every place its URL segment
wp recplanet stewards    # move stewards saved without a level under their level, re-index their parks
wp recplanet slugs       # parks whose slug is their post ID get one from their name (old address redirects)
```

Run long ones in batches from a local retry loop (`migration/import-batches.sh`): WordPress.com SSH sessions drop after about 20 minutes.

Everything is keyed on the Drupal `nid` (post meta `rp_legacy_nid`), so every command can be run again without duplicating anything. `--dry-run` on `import parks` counts without writing.
