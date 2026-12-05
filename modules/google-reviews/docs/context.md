# Google Reviews module

## What it does

Pulls a site's Google reviews from Outscraper into the sbgr_review post type
and keeps them up to date: business lookup, more than one business, a preview
before importing, full syncs in batches with a progress popup, scheduled syncs
(hourly to weekly, or manual), moving reviews Google has deleted to the bin,
business details and links, a backup file with restore, a danger zone reset,
the [sb-reviews] shortcode with a Shortcodes page, and Elementor dynamic tags
and query filters. Only 5 star reviews are usually shown on the front end;
the rating is stored for filtering.

## Where it came from

The WPCodeBox snippet SocialBUMP Google Reviews (snippet 36 on
epoxyflooringco.com.au, about 6,000 lines), built in stages from August 2026.
Sam asked on 17 November 2026 for it to become part of SocialBUMP Tweaks,
using the framework's look and pages, and built on the hub. He chose a module
over a standalone plugin, which would have meant a second copy of the
framework.

## Names that cannot change

Saved on epoxyflooringco.com.au and in its Elementor pages, so kept exactly as
the snippet had them:

- Post type sbgr_review, taxonomy sbgr_rating (terms 1 to 5).
- Fields: sbgr_review_id, sbgr_rating, sbgr_timestamp, sbgr_author_image,
  sbgr_author_url, sbgr_author_reviews, sbgr_owner_answer, sbgr_review_link,
  sbgr_review_images, sbgr_source, sbgr_place_id. Plain post meta through
  register_post_meta, no ACF (Sam: fine as long as Admin Columns Pro can use
  them, which reads plain custom fields).
- Options sbgr_settings, sbgr_data, sbgr_queue, sbgr_pending_fetch,
  sbgr_full_live_ids, sbgr_preview_count, sbgr_rating_terms_seeded, and the
  sbgr_* transients.
- The cron event sbgr_scheduled_sync.
- The shortcode tag sb-reviews.
- Elementor tags sbgr-review-field, sbgr-review-stat, sbgr-review-avatar, and
  the query IDs five_star_reviews and five_star_reviews_all.

## Moving a site from the snippet

Switch snippet 36 off in WPCodeBox, switch Google Reviews on on the Modules
page, then paste the Outscraper key on Settings. Everything else carries
over. While the snippet is still on, the module loads nothing (both would
register the post type and schedule the sync) and says why on its pages and
the plugins screen: sbgr_Module::snippet_running() looks for the snippet's
sb_reviews_settings(), at plugins_loaded 999, after WPCodeBox has run.

## The Outscraper key

sbgr_Key (includes/class-sbgr-key.php). Pasted on the Settings page, kept in
the option sbgr_api_key encrypted with the site's auth salt (AES-256-CBC),
the same way SocialBUMP Tweaks keeps its GitHub token. The page shows only
"Saved, ending abcd". A copied database can't read it on another site (the
page says so), so a site built from the hub needs its own key. SBGR_API_KEY
in wp-config.php wins over the saved key. The snippet had the key written
into its code; the repo is public, so it can't be in the module.

## How it is built

| File | What it is |
| --- | --- |
| module.php | the declaration: pages only (Businesses, Settings, Shortcodes), the reviews list first in the nav |
| includes/class-sbgr-module.php | sbgr_Module: boot, the snippet check, loading the parts, menu order, banner, styles and admin.js (with sbgrAdmin: ajax address and nonces) |
| includes/class-sbgr-key.php | sbgr_Key: the encrypted key and its card |
| includes/sbgr-screens.php | the three pages, built on the framework: bar, cards, sections, toasts, dropdowns, small switches, save button |
| includes/sbgr-acp.php | Admin Columns Pro: registers the review column types and their Google Reviews group |
| includes/sbgr-acp-columns.php | those column types (rating, review date, business, source, reply, reviewer's review count), read in only when ACP 7 asks |
| includes/sbgr-post-type.php | post type, taxonomy, fields, list columns, sorting, filters, Review Details box |
| includes/sbgr-data.php | sbgr_settings(), sbgr_data() and the per business figures |
| includes/sbgr-pages.php | deletion checks and their actions (the page drawing is gone) |
| includes/sbgr-api.php | Outscraper calls, the Add business popup's search (wp_ajax_sbgr_lookup) and add (admin_post_sbgr_add_businesses), stats, fetching, inserting, syncing |
| includes/sbgr-queue.php | full syncs in batches, backup and restore (the page drawing is gone) |
| includes/sbgr-elementor.php | Elementor dynamic tags |
| includes/sbgr-shortcodes.php | [sb-reviews] and the list of shortcodes the Shortcodes page shows |
| includes/sbgr-schedule.php | scheduled syncs, review links, Elementor query filters |
| features/reviews-*/feature.php | the three pages, each always on, drawn by sbgr_screen_*() |
| assets/admin.js | copy buttons, the Add business popup, and the framework's confirm popup and progress window for remove business, check removed reviews, full sync and reset |
| assets/admin.css | only what the framework has no class for: business cards, stats, detail lists, shortcode chips, review list columns, stars, the Review Details box |

The sbgr-*.php files started as the snippet's code split at its own section
breaks, with these changes:

- Functions renamed: sb_reviews_* to sbgr_*, sb_review_* to sbgr_review_*,
  sb_register_review_* to sbgr_register_*, and the Elementor tag classes to
  sbgr_Review_*_Tag (Sam: code names start sbgr_, lower case).
- The submenus it added are gone: the framework draws the menu, banner and
  nav. Page addresses are admin.php?page=sb-google-reviews-businesses,
  -settings and -shortcodes; the reviews list is
  edit.php?post_type=sbgr_review, under the module's menu.
- All of the snippet's page drawing was taken out (17 November 2026, Sam:
  "make it a native addon"): sbgr_confirm_modal, sbgr_businesses_page,
  sbgr_render_businesses, sbgr_settings_page, sbgr_render_lookup,
  sbgr_render_preview, sbgr_render_progress, sbgr_render_backup,
  sbgr_render_fetching, sbgr_render_danger, sbgr_shortcodes_page,
  sbgr_admin_body_class and sbgr_copy_script, and the inline styles in the
  post type file. sbgr-admin.php was left empty and deleted. The pages are
  now sbgr-screens.php; the form actions, nonces and saved names did not
  change.
- The API helper reads sbgr_Key::get().
- Lookup fix (Sam: searching on Businesses sent him to Settings): the snippet
  sent the lookup back to Settings. Since replaced by the popup below.

## Add business popup (17 November 2026)

Sam: Add business opens a popup, searches by AJAX, and adds one or more
ticked businesses. The popup is SBTweaksConfirm.open() with a search box in
its body. Each search posts to wp_ajax_sbgr_lookup (one Outscraper call), which
keeps the results for the user for 10 minutes in the transient
sbgr_lookup_results_{user}, keyed by Place ID, and returns a short list.
Businesses already connected show as Already added. Add posts only the ticked
Place IDs to admin_post_sbgr_add_businesses, which reads each one's details
from the kept results (never from the browser) through sbgr_add_business()
and sbgr_place_changes(), then returns to Businesses with sbgr_msg=added or
add_expired. sbgr_place_changes() is shared with the stats refresh, as both
call the same endpoint. The old in-page lookup, sbgr_handle_lookup and
sbgr_choose_business are gone.

## Admin Columns Pro (17 November 2026)

Sam wanted ACP's Add Filter for star ratings (3 or more, 2 or less). The
list's built in columns come from WordPress hooks, which ACP shows but cannot
filter, so only Reviewer was offered. The module now adds ACP column types in
a Google Reviews group, on the review list only: Star rating (number filter,
stars in the list, the number in exports), Review date (date filter on
sbgr_timestamp), Business (pick a connected business), Source (Google or
Manual), Reply (set or not) and Reviewer's reviews (number). They extend
ACP 7's AdvancedColumnFactory through the ac/column/types filter; ACP 6 or
older would not see them. For the review text itself, ACP's own Content
column filters.

On the hub, the saved column set for the review list (wp_sb_admin_columns,
id 8) was switched from the built in Rating, Reply, Source, Business and
Reviewed columns to these, with new column IDs so WordPress's own column
output can't print twice. Backup of that row:
uploads/sbx-backups/acp-sbgr_review-row8-*.json. On a client site with ACP,
add the columns from the Google Reviews group in ACP's column settings.

The review list and edit screens also load the framework's ui.css now (kept
light, as the list is WordPress's), so the banner is styled. WordPress's own
Google Reviews heading is hidden there, as the banner names the page.

## Menu order

Reviews, Businesses, Settings, Shortcodes, Documentation, set by
sbgr_Module::order_menu. ASE's Admin Menu Organiser on the hub holds the same
order for sb-google-reviews (it labels the list "All Reviews"), so the two
agree. On a client site with ASE, if the order looks wrong, it is ASE's saved
order winning: reset that menu in ASE.

## Not done yet

- Bricks dynamic tags (agreed with Sam, 17 November 2026): per review inside a
  query loop (rating, stars, avatar at a size, date with a format, text with a
  length, reply, profile link and count, review link, photos), site wide
  (average, total, 5 star count, business name, write and read review links,
  per business), and query presets for 5 stars only and only with text.
- Read through every line of the ported code on the hub, not just its outline.
## Checked on the hub (17 November 2026)

- The ported files were made on the hub from the snippet by the same script
  as locally, and matched file for file (md5). The snippet copy used for it
  was deleted after, as it holds the Outscraper key.
- The module is discovered and was switched on on the hub. Post type,
  taxonomy, fields and the sync schedule hook register. The menu opens on the
  reviews list; the list, Add Review, Businesses, Settings, Shortcodes and
  Documentation all load with the banner and nav and no PHP notices.
- The key: saved encrypted (enc:, nothing readable in the option), read back,
  shown as Saved, ending ABCD with the key nowhere in the page; a key from
  another site's salt reads as unreadable. The test key was removed.
- With no key, Outscraper calls stop with "No Outscraper API key is saved".
- All 25 shortcodes on the Shortcodes page run with no PHP notices (no
  reviews held, so they return zeros and blanks).
- Not checked: anything that calls Outscraper (no key on the hub, and it
  spends credits), the Elementor tags and queries (no Elementor on the hub),
  the snippet check with the snippet actually running (read, not run), and
  the pages in a browser.
- Found while testing: the first cut of the snippet started one line late and
  dropped add_action( 'init', ... ) for the post type. Fixed; the post type
  file now starts at the snippet's line 10.

## Checked on the hub after the native rebuild (17 November 2026)

- Every file matched its local copy by md5 after install; the cleanup left
  each changed file with the expected md5; all PHP files lint clean; no file
  in the module still names a removed function, data-sbgr-confirm,
  window.confirm or button-link-delete.
- Businesses, Settings, Shortcodes and the reviews list load (200) with no
  PHP notices. Businesses shows the bar, Add business, the hidden lookup and
  the card for Epoxy Flooring Co Gold Coast, which Sam added through the
  fixed lookup. admin.js and sbgrAdmin load on the three pages.
- Not checked: the pages in a browser (look, popups, progress window), the
  syncs and checks themselves (they spend Outscraper credits), and the
  review edit screen with a real review (none held yet).
- Backup of the module before the rebuild:
  uploads/sbx-backups/google-reviews-20261117-031809.

## Checked on the hub after the popup and ACP work (17 November 2026)

- Every changed file matched its local copy by md5 and lints clean.
- Businesses, Settings, Shortcodes, the review list and Add Review load (200)
  with no PHP notices; ui.css loads on the review screens.
- The search: an empty search answers Type a business name and suburb; a bad
  nonce is refused (403). No real search was run (it spends a credit).
- Adding: with two fake places kept as a search, Add with both ticked plus one
  not in the search added exactly the two, filled their details and cleared
  the kept search. With no kept search nothing changed and add_expired showed.
  The settings were put back afterwards (one business, rating 4.8, 45 on
  Google, as before).
- ACP: with two test reviews (4 stars with a reply, 2 stars from 400 days
  ago), Add Filter offers Rating, Reply, Source, Business and Reviewed;
  rating 3 or more, 2 or less, has reply, no reply, source Manual, business
  empty and reviewed after 1 January 2026 each returned the right rows. The
  test reviews were deleted.
- Not checked: the pages and popup in a browser, ACP's between and within
  days filters (the value shape their UI sends was not known), and a real
  Outscraper search.

## Settings changes (17 November 2026, afternoon)

- Test fetch runs in the progress window (wp_ajax_sbgr_preview, nonce
  sbgr_preview): ask, spinner, then a report (asked, sent, new, held, with a
  reply, rating only, count per star). Close reloads Settings at #sbgr-preview.
- The Outscraper key card sits at the foot of Settings beside Reset
  everything once a key is saved; with no key, or one that can't be read, it
  is a section at the top (sbgr_Key::needs_attention()). Both carry
  id=sbgr-key.
- With no usable key, sbgr_key_banner() puts a warning that stays (not
  dismissible) at the top of Businesses, Shortcodes and the review screens,
  linking to Settings#sbgr-key. Settings itself shows the key section instead.
- Reset everything asks what to erase: reviews (with rating terms), businesses
  (and their stats in sbgr_data), sync settings, backup files and the key
  (not when set in wp-config.php). They post as sbgr_parts[]; businesses and
  sync settings share sbgr_settings, so either goes without the other. Erasing
  reviews but keeping businesses clears each business's newest_timestamp and
  last_sync so the next sync starts from the beginning. Sync work in progress
  is always cleared. The count in the popup leaves out WordPress auto-drafts.
- Checked: every page loads clean; with the key lifted the warning shows on
  Businesses and the review list with the link, and Settings shows the key
  section (the exact key was put back); a reset with nothing ticked is
  refused; a reset of sync settings only kept the businesses and the key.
  Not checked: the popups on screen.

## Sync in the progress window (17 November 2026)

Sam: every Sync button asks, then runs in the progress window with a bar, the
time and a report. includes/sbgr-sync.php, nonce sbgr_sync_job:

- sbgr_sync_start: mode new (newer than each business's newest review held)
  or all, for every business or one place_id. Keeps the job in the option
  sbgr_sync_job and sets sbgr_sync_lock. Refused while the old queue (restore
  from backup) or another sync is running. The bar's total is Google's count
  less what is held (new) or Google's count (all).
- sbgr_sync_step: one Outscraper request of Most reviews per request (10 to
  100), saved straight away; existing reviews go through
  sbgr_update_existing(). A business is done on a short or empty batch, no
  next page, or (all) having read Google's count.
- sbgr_sync_stop: Stop in the window keeps what was saved.
- At the end, a full read bins what Google no longer has, but only for a
  business read cleanly and at least 90% of Google's count. Newest review
  markers move on only for businesses read to the end, so a stopped sync
  fetches the rest next time. The backup is refreshed when anything came in.
- Buttons: Settings Sync reviews and Sync all, each card's Sync reviews
  (.sbgr-sync-run). The old admin-post sync handlers and the queue stay for
  the scheduled sync and restoring a backup.
- sbgr_update_existing() now treats nothing stored and 0 from Google as the
  same, so unchanged reviews aren't rewritten and reported as updated.
- Checked with a fake Outscraper (pre_http_request, one request) on a
  temporary business: new sync 45 in batches of 20, 20 and 5; a repeat found
  nothing new in one request; a full read of 44 binned the missing one; Stop
  after one batch kept the marker and cleared the job and lock; an unknown
  business is refused. Everything made for the test was removed and the
  settings, data and backup file restored. Not checked: a real Outscraper
  sync and the window on screen.
- The no key warning is marked inline: WordPress copies notices under every
  heading marker, and the review list has two.

## Full sync on the cards, and reviews kept with their business (17 Nov 2026)

- Each card's Actions menu has Full sync > Sync all N reviews (.sbgr-sync-run,
  data-mode all, data-place). On Settings, Sync all N sits in its own Full
  sync group of the bar with the red outline (sb-tweaks-button--danger).
  Both confirm in the danger tone with Sync all, and give the API units.
- The card's Sync reviews prompt says what it will do: anything after the
  newest review held (with the date), or all of them when none are held.
- Report: a new-only sync that finds nothing says 'nothing on Google newer
  than <date>' instead of 0 read, 0 new. The summary line counts new,
  updated and binned.
- Found: restoring a backup dropped which business each review belonged to
  (the file had no place_id per review), so restored reviews counted for no
  business, showed Held here 0, were never binned by a full read, and reset
  the newest marker to 0. Fixed: the backup writes place_id per review;
  restore keeps it, or works it out from the CID in the review's Google link
  (sbgr_place_from_link, sbgr_hex_to_dec, exact for 64-bit CIDs), then the
  file's business, then the only business connected. A sync tags the
  business before checking for an existing review, so a re-read repairs any
  review missing it. The 45 Gold Coast reviews on the hub were relinked by CID.
- Test lesson: a fake Outscraper must send review_img_urls and
  review_pagination_id like the real one, or a full read wipes photos on held
  reviews (it happened in testing; the 8 were put back from the backup file).

## Delete all reviews per business, backup first (17 Nov 2026)

- Card Actions: Delete all N reviews (.sbgr-wipe, shown when any are held)
  posts #sbgr-wipe-form to admin_post_sbgr_delete_reviews
  (sbgr_delete_business_reviews): deletes that business's reviews for good,
  keeps the business, refreshes the newest markers. Notice reviews_deleted.
- Delete all reviews and Remove business popups carry a 'Back up all
  reviews first (recommended)' box, ticked by default (backupBox() in
  admin.js). Ticked, the handler runs sbgr_export_backup() first, replacing
  the backup on Settings. Remove business now ends on notice biz_removed.
- Checked by calling the handler on throwaway reviews for a fake place:
  without the box only those went and the backup file was untouched; with it
  the backup was rewritten first with place_id on every review. The backup
  file and options were put back after.

## Short names, business="" and Bricks (18 Nov 2026)

- Check all reviews removed from the card menu: Sync all reviews does it with
  the 90% guard. The Status card's Published here warns, business by business,
  when any holds more Google reviews than Google shows.
- Each business has a short name (slug in sbgr_settings businesses), made
  from its name the first time sbgr_businesses() sees it without one and
  saved. Shown on its card with copy and change (admin_post_sbgr_business_slug:
  lowercase letters, numbers, hyphens; refused if empty or taken).
- sbgr_place_ref(): short name, Place ID or CID to a connected Place ID.
  sbgr_parse_places() uses it, so [sb-reviews] takes business="" (place_id=""
  still works), comma separated. A business that matches nothing shows nothing.
- includes/sbgr-bricks.php (Bricks 2.4.5): 14 tags in the picker's Google
  Reviews group (sbgr_bricks_tags()). Business tags take an optional
  business after a colon; review tags read the loop's review, or the post.
  Query type Google Reviews (sbgr_reviews) with Business, Lowest rating
  (default the Settings value), Only reviews with words, How many (10) and
  Order on container, block, div and section, after Query. Each review is
  set as the loop's post (as Bricks' Woo cart loop does), so Bricks' post
  tags work inside and Bricks restores the page's post after.
- Shortcodes page: business="" note and a Bricks dynamic data table when
  Bricks is active.
- Checked through Bricks' own Providers::render_tag/render_content and
  Frontend::render_data on the hub's home page. Not checked: the builder
  panel on screen.
