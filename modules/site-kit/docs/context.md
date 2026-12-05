# Site Kit module

What was the standalone SocialBUMP Site Kit plugin (last standalone release
1.2.6), now a module of SocialBUMP Tweaks, less its image pages, which are the
Image Management module (modules/images). Read the framework notes first, at the
plugin root in docs/context.md: menus, switches, saving, cards, popups, the
Updates page, the reporter and pushed updates all live there. This file covers
only what the Site Kit module does.

standalone-notes.md in this folder holds the standalone plugin's full notes, for
the detail on each feature and why it works the way it does. Its image sections
are copied into modules/images/docs/standalone-notes.md too. changes.md holds
Site Kit's release notes, shown read only on the Documentation page.

## What it does

Thirteen features in five groups. A group switched on gets its own page.

| Group | Features |
| --- | --- |
| Content | Excerpt Character Counter, Excerpts For Pages, Shortcodes In Excerpts, Force Gutenberg Page Refresh on Save |
| FAQ Settings (off until switched on) | one feature (faq-schema, needs ACF): FAQ fields on posts, FAQ post types as a library, FAQPage schema |
| SEO | Robots.txt |
| Admin Settings | Block Admin Access, Hide Toolbar On The Front End, SocialBUMP Admin Colour Scheme, Fix ACF CPT SVG Icons, Variables in WPCodeBox (needs WPCodeBox 2), Post Types for Add-ons (always on, a wide card) |
| Clamp Calculator | one feature (clamp-calculator): a table of fluid size variables, saved into Bricks (SocialBUMP category) or printed as :root CSS without Bricks |

FAQ Settings, Robots.txt and Clamp Calculator are the only features in their
groups and bring their own page, so the group page is that page. The Robots.txt page shows
whether or not the feature is on, with its own switch, which is the feature's
switch; saving it on also switches the SEO group on.

The WooCommerce group moved to the Woo Tweaks module (modules/woo-tweaks) in
October 2026. Site Kit's saved woo-* switches and settings are left in its
options; Woo Tweaks copied them once.

Each feature's own entry in standalone-notes.md ("Every module in detail")
still describes what it does and how.

## How it is built

| Path | What it is |
| --- | --- |
| module.php | the declaration: groups, ui_ready, menu, bar, prompt, boot |
| includes/class-sb-site-kit.php | SB_Site_Kit: settings, is_enabled and page slugs for the features |
| features/<slug>/feature.php | one per feature, the framework's feature shape |
| assets/css/site-kit.css | the FAQ Settings and Robots.txt pages' own styles |
| docs/ | these notes, the standalone notes and the changes archive |

module.php defines SB_SITE_KIT_PATH and SB_SITE_KIT_URL and loads SB_Site_Kit.
Its boot only adds site-kit.css on this module's pages; the framework's
admin.css and the SocialBUMP UI (assets/css/ui.css, ui.js) draw everything
shared. module.php sets 'ui_ready' => true, so all its pages, the FAQ
Settings and Robots.txt pages included, follow the user's dark mode. A
feature reads its card settings through SB_Site_Kit::setting( $id, $key ),
which asks sb_tweaks_module( 'site_kit' ), and falls back to the saved option while the module is not booted.

The menu slug stays sb-site-kit, below SB Bricks Tweaks, and group pages stay
sb-site-kit-<group>, because bookmarks and Admin Site Enhancements' menu setup
hold them. Settings stay in sb_tweaks_site_kit_features, _settings and _groups,
plus sb_tweaks_site_kit_faq and _faq_fields for the FAQ page, so no site needs
converting.

## Names that moved, and names that cannot

Moved, code only: SBSK_* classes to SB_Site_Kit_* (SBSK_FAQ to
SB_Site_Kit_FAQ and so on), class-sbsk-*.php to class-sb-site-kit-*.php, the
sbsk/ filters to sb_site_kit/ (faq/schema, post_types/never, robots_txt,
robots_txt/sitemap_url), sbsk_ functions to sb_site_kit_ (post_type_choices,
post_types, admin_access_roles, front_toolbar_roles, robots_save), the
admin-post and AJAX actions (sb_site_kit_faq_save, sb_site_kit_save_robots,
sb_site_kit_faq_fields, sb_site_kit_faq_clean), form field names, script globals
(sbSiteKitExcerptCounter, sbSiteKitRefreshOnSave, sbSiteKitRobotsDefaults), CSS
classes and handles from sbsk- to sb-site-kit-, and the text domain to
sb-tweaks. Shared screen parts (cards, sections, switches, fields, popups) use
the framework's sb-tweaks- classes. The analytics CSV names moved on again
with the WooCommerce features: they are sb_woo_analytics_csv and
sbWooAnalyticsCSV in the Woo Tweaks module now.

Kept, because posts have them saved: the FAQ fields' ACF keys,
field_sbsk_faq_questions, field_sbsk_faq_question, field_sbsk_faq_answer and
group_sbsk_faq_questions, and the related FAQ group and field keys
group_sbsk_faq_related_<n> and field_sbsk_faq_related_<n>. The field names
(faq_questions, faq_question, faq_answer, sb_tweaks_faq_related_<post type>)
never changed. The admin colour scheme's slug stays socialbump, since each
user's choice is saved under it.

A snippet on a client site that used an sbsk/ hook needs the new name before
the site moves over. Check each site's snippets for sbsk/ first.

## Popups

Every question goes through the framework's popup (SBTweaksConfirm, from
confirm.js). Delete FAQ content on the FAQ Settings page used to fall back to
the browser's own confirm when the popup had not loaded; it now does nothing
instead, since confirm.js loads on every module page. Its result shows as a
toast (SBTweaksUI.toast): the number of posts cleaned, or "Not deleted. Try
again." on a failure.

## The standalone plugin

The module replaced socialbump-site-kit/socialbump-site-kit.php. While both
existed, the framework switched the plugin off on a client site and the module
waited out any request it loaded in on the hub. That is history now (see the
last section). The module's admin bar entry (id site-kit) joins the SocialBUMP
item while the module is on.

Its image code is the Image Management module, which copied the image settings
across once. See modules/images/docs/context.md.

Not ported, because the framework or the hub already does them: Publishing,
the Documentation panel, Transfer, Updates, the shared admin bar, Overview and
Cards classes, Site Kit's own progress and popup scripts, and the run once
conversions: SBSK_Convert, which moved the sbsk_ option names to
sb_tweaks_site_kit_ and records it in sb_tweaks_site_kit_scheme, and the two
image ones, which Image Management's migrate covers. Before a site moves over,
check it has sb_tweaks_site_kit_scheme; a site without it still has its
settings under the old sbsk_ names.

## Standalone Site Kit retired (October 2026)

The module no longer has 'replaces' => socialbump-site-kit: no site was left on
the standalone plugin, and it was deleted from the hub. Its description no
longer mentions it. standalone-notes.md and changes.md stay as its history.

## Clamp Calculator (December 2026)

Sam, 5 December 2026: fluid sizes kept as Bricks variables, set up the way
Core Framework did it. A table of variables, each a name and two sizes in px,
and you never see the clamp() itself. Change 250 to 300, or a screen width,
save, and Bricks has the new value. Group tools ("Clamp Calculator"), feature
clamp-calculator, the only one in its group, so the group page is its page:
sb-site-kit-tools. On by default: it only adds a page.

The first version (same day) was a one-off calculator with a Copy button and
a picker to write into any Bricks variable. Sam didn't want that: no clamp
code on screen and no way to overwrite a variable this page didn't make.

- features/clamp-calculator/: feature.php (registers the save on
  admin_init), class-sb-site-kit-clamp.php (SB_Site_Kit_Clamp: the page, the
  defaults, the clamp() and the save), assets/clamp.js (adding and removing
  rows, name tidying, checks before saving). Styles are in
  assets/css/site-kit.css under Clamp Calculator.
- Settings: root font size, smallest and largest screen, in px. Until they're
  saved they come from SB_Site_Kit_Clamp::defaults(): root 10 with Bricks (its
  frontend CSS sets html to 62.5%), 16 without; screens from the Bricks
  variables min-screen-width and max-screen-width (px or rem), else Bricks'
  Style Manager (bricks/get-style-manager), else 380 and 1366. A line under
  the fields always gives the defaults and where they come from, with a
  link that opens the Bricks builder on the home page (?bricks=run) in a new
  tab, since the Style Manager and Variables only open in the builder (Sam,
  5 December 2026). A field that differs from its default has a blue border
  (is-custom, set by the page on load and as you type). Reset to defaults
  puts the three fields back (greyed out while they match); it's saved like
  any other change.
- Variables: rows of name (no leading --; lowercase, spaces become -), size at
  the smallest screen and size at the largest. The column headings read
  "At 380px" and follow the settings as you type. Add variable adds a row;
  the X removes one, asking first (SBTweaksConfirm, danger) when it's already
  in Bricks. Save changes is the usual sb-save--clean button with save-state.js.
- Stored in SB_Site_Kit::SETTINGS_OPTION under clamp-calculator: root,
  min_screen, max_screen, category (the Bricks category id) and vars (id,
  name, min, max). That list of ids is what the page owns.
- The value, SB_Site_Kit_Clamp::clamp(), in rem:
  clamp(MIN, calc(MIN + (MAX - MIN) * ((100vw - SMALL) / (LARGE - SMALL))), MAX).
  A size that shrinks as the screen grows keeps the sum, bounds swapped. Up to
  four decimals, so 1366px at a 10px root is 136.6 (the hand-made
  auto-map-height on bricks.socialbump.com.au used 136).
- Saving (admin-post sb_site_kit_save_clamp, manage_options, nonce) rewrites
  every row, so a settings change recalculates them all. In order: checks
  (both screens, every row named with both sizes, no name twice), then
  against Bricks: a name any other Bricks variable has is refused, and a row
  of ours that someone moved out of the SocialBUMP category is refused. Only
  then is anything written: the SocialBUMP category, made the first time
  (bricks/set-global-variable-categories with the full list plus the new
  one), every row in one bricks/set-global-variables, then rows taken out
  deleted with bricks/delete-global-variable (its itemOwnership and
  allowOrphans true, which Bricks requires for every delete), only while
  they're still in the SocialBUMP category. A refused save goes back to the
  page with the message as a toast and what was typed still in the fields
  (a transient per user). The page checks names, sizes and clashes before it
  sends too, from the list of every other Bricks variable name.
- Every Bricks write goes through Bricks' own abilities (WordPress Abilities
  API), never Bricks' options. Bricks can switch them off in its settings;
  the page then says so and shows nothing to save.
- Without Bricks (Sam, 5 December 2026): the same page and table, defaults
  16px root and 380px to 1366px. Saving only keeps the rows in the setting,
  and the feature's boot (SB_Site_Kit_Clamp::boot(), only while the feature
  is on) prints them as one :root rule, worked out from the saved settings,
  in an inline style (handle sb-site-kit-clamp-vars) on wp_enqueue_scripts
  and enqueue_block_assets, so the front end and the block editor both have
  them. With Bricks it prints nothing; Bricks has them.
- Each row has a copy button that copies var(--name), for pasting into CSS
  (mostly for sites without Bricks), with a toast to say so.
- Not checked yet (5 December 2026): whether Bricks rebuilds its CSS file
  after a variable is saved this way.

## Variables in WPCodeBox (December 2026)

Sam, 5 December 2026. features/wpcodebox-variables, Admin Settings, on by
default, unavailable without WPCodeBox 2. Built first in the Bricks module the
same day and moved here, so it works without Bricks too.

What it suggests: on a Bricks site every palette colour
(bricks/list-color-palettes; the name from raw var(--primary), else
--bricks-color-<id>; disabled palettes left out) and every global variable
(bricks/list-global-variables, the Clamp Calculator's among them). Without
Bricks: the Clamp Calculator's variables while that feature is on. Either way,
with Core Framework active, its variables too (older sites still take text
sizes and spacing from it): every --name: value in the stylesheet it writes,
uploads/core-framework/css/core_framework.css, the first for each name,
labelled Core Framework; a name Bricks also has keeps the Bricks entry.

WPCodeBox's editor only suggests Bricks palette colours by id
(var(--bricks-color-<id>), after "color:") and never Bricks variables. Two
ways in, in SB_Site_Kit_WPCodeBox_Variables::script()
(admin_print_footer_scripts on toplevel_page_wpcodebox2 and
tools_page_wpcodebox2):

1. Fallback, the first version: WPCodeBox's Automatic.css list. With ACSS
   active, frontend.php loads dist/ACSS_Variables.js, a fixed file setting
   window.WPCB_ACSS_INSTALLED = true and window.WPCB_ACSS_VARS ([{ action:
   '--name', description }]); the editor offers each anywhere in CSS or SCSS,
   inserts var(--name) and labels it "ACSS (description)". The ACSS plugin
   itself has no WPCodeBox code (checked in ACSS 4.0.3). Sam saw this work on
   the hub on 5 December 2026, without palette colours.
2. Our own Monaco completion provider. WPCodeBox loads Monaco with
   @monaco-editor's loader, which leaves it on window.monaco. The script
   waits for it (every 150ms, up to a minute), registers a provider for css,
   scss and less, and puts the ACSS list back as it was (empty, or ACSS's
   own) so nothing shows twice. It offers the variables after "--", inside
   var(, or while typing a value on a line that starts "property:" (Sam, 5
   December 2026: typing text finds --text-m; selectors like .btn:hover and
   &:hover don't match). Inside var( it inserts only the name, otherwise
   var(--name). Typing a value matches on the name without its dashes. The
   label carries the palette or category, the detail the value; colours are
   kind Color with the value as documentation, for a swatch.

The first version is saved in uploads/sbx-backups (wv-).
Sam confirmed the Monaco suggestions on the hub on 5 December 2026: typing
--prim lists the palette colours with their palette name and no ACSS label.
