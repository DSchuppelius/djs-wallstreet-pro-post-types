# DJS-Wallstreet-Pro Post-Types

![Plugin](assets/images/screenshot.png)


## Developing

-   **Contributors:** DSchuppelius
-   **Version:** 1.38.0
-   **Requires at least:** 5.3
-   **Tested up to:** 6.0
-   **Requires PHP:** 5.6
-   **Requires MySQL:** 5.0
-   **License:** GNU General Public License v3 or later
-   **License URI:** http://www.gnu.org/licenses/gpl.html

## Description

A Plugin to load Post-Types for the theme DJS-Wallstreet-Pro.

## Numbers in the language of the page

`assets/js/djs-number.js` (`window.djsNumber`) reads and writes numbers the way the language of the
page writes them. Tools use it wherever they keep working with a number they have formatted. Guide (German):
[docs/ZAHLEN.md](docs/ZAHLEN.md). Existing tools are switched over under Tools > Numbers in tools.

## Web app

Visitors can install the website like an app (it opens in the toolbox) and save pages for use
without a network. Nothing is stored on a device before a visitor asks for it. The theme builds the
buttons from `window.djsApp`. Settings: Toolbox > Settings > Web app - name, symbol (any image of the media
library, SVG too; every size the devices need is built from it), colours, and the loading screen on iPhone and
iPad (own logo, composed with GD for every screen size). A Content-Security-Policy has to allow
`worker-src 'self'` and `manifest-src 'self'` - Tools > Site Health checks it. Guide (German): [docs/APP.md](docs/APP.md).

## Icons of tools and areas

Tools and areas show an icon of the font Material Icons, which the theme ships. A name the font does
not know stays an empty box - for example names from Material Symbols (`pulmonology`) or Font Awesome
(`fa-lightbulb`). `DJS_Tool_Icons` (`functions/tools/class-tool-icons.php`) brings every name to one of
the font: as it is, from the table of similar icons, without a Font Awesome prefix or style suffix -
or to none, then the default of the kind applies. The catalog resolves the icons of all sites, saving
stores the resolved name, and the editor warns while typing (`assets/js/admin/tool-icons.js`, same rules).

-   `functions/tools/material-icons.json`: every name of the font. When the theme gets a new version
    of the font, run `node bin/material-icons.js`; `tests/tool-icons.test.js` compares list and font.
-   `functions/tools/icon-aliases.json`: foreign name => name of the font. Every target has to be in
    the font, no key may be one of its names (the tests check both).
-   Areas get their own icon under Tools > Areas (term meta `_djs_tool_area_icon`, also via REST).
    `djs_tools_by_area()` returns it as `icon`; without one the first tool of the area with an icon
    provides it. In the network the main site wins, otherwise the first site that has one.

### Catalog of the network and page cache

A site that shows the tools of the whole network (`tool_catalog_scope` = network) keeps its finished
catalog - duplicates removed, areas fitted in, translated, sorted - in a transient per language
(`djs_tools_ready_<lang>`). It is valid for one state of the network
(`djs_tools_catalog_generation`, changes whenever the cache `djs_tools_catalog_network` is deleted,
by whomever) and one layout of the entries (`DJS_TOOLS_INDEX_VERSION`). Filter
`djs_tools_cache_catalog` (false) switches it off.

A changed catalog empties the page cache (WP-Optimize: of all sites of the network; other caches
hook into the action `djs_tools_catalog_changed`). This is collected: the first change notes for
the whole network from when on to empty (network option `djs_tools_purge_due`, ten minutes later),
and the first request WordPress answers after that - on any site of the network: a page that is not
cached, the admin, REST, wp-cron.php - empties once for everything changed until then. No cron
event is involved, so it does not matter for which sites wp-cron.php is called. Filter
`djs_tools_purge_delay` sets the seconds, 0 empties at once; filter `djs_tools_purge_page_cache`
(false) leaves WP-Optimize alone. The catalog itself is current at once - only cached pages show a
new tool that much later.

## Errors & Solutions

The content type `wallstreet_solution` describes an error: message, code, cause, short solution, what
to watch out for, as-of date, origin and matching tools are fields, the steps are the content. Entries
are sorted by system (`wallstreet_solution_system`, with an icon like the areas of the toolbox). The
theme renders overview and entry if it announces `add_theme_support("djs-solutions")`
(DJS-Wallstreet-Pro 3.64.0 or newer). Guide (German): [docs/LOESUNGEN.md](docs/LOESUNGEN.md).

-   **Fields** (`functions/solutions/fields.php`): `djs_solution_fields()` is the only list - form, REST
    field `djs_solution`, saving and index follow it. The values are plain text; commands between
    backticks become `<code>` (`DJS_Solution_Text::format()`), everything else is escaped.
-   **Index of the network** (`DJS_Network_Index`, `functions/network/`): every site writes its entries
    ready to use into a network option, reading needs no `switch_to_blog()`. Made for any content type:
    name, layout version, two functions for entries and site, `watch()`. Multilingual plugins hook in
    once for all of them (`djs_network_index_before_build`, `djs_network_index_after_build`,
    `djs_network_index_i18n`, `djs_network_index_site_i18n`). `djs_solutions_catalog()` reads it.
-   **Taking over posts** (Errors & Solutions > Take over posts): a post becomes an entry in place - ID,
    comments, pictures and revisions stay, the old address redirects (301, also comment pages and feed).
    `DJS_Solution_Text` moves paragraphs labelled "Meldung:", "Ursache:", "Hinweis:" or "Quelle:" into the fields and
    leaves everything else untouched. The step can be taken back, edited entries keep their edits.
-   **Lookup tools** (filter `djs_solution_lookups`): pattern of a code => slug of the tool in the
    toolbox that explains it. The patterns have to work in PHP and JavaScript (`tests/lookup-cases.json`).
-   **Search:** WordPress' search also finds entries by the words and codes in their fields.
-   With a password, message, cause, solution and source appear nowhere - not in the index, the REST API,
    the structured data or the search.

## Guides

The content type `wallstreet_guide` is an instruction to tick off. It is written like a post: every subheading becomes
a step, a section such as "Das brauchst du" the list of things to have ready, a link to a tool of the toolbox unfolds
the tool within the step, a paragraph "Notieren: ..." becomes fields to fill in. Guides are sorted by area
(`wallstreet_guide_area`, with an icon). The theme renders overview and guide if it announces
`add_theme_support("djs-guides")` (DJS-Wallstreet-Pro 3.65.0 or newer). Guide (German):
[docs/RATGEBER.md](docs/RATGEBER.md).

-   **Steps** (`functions/guides/class-guide-text.php`): `DJS_Guide_Text::split()` reads them from the HTML, stored or
    rendered; the stored content is never changed. Which heading is a step is decided by the main language ("plan"),
    ids of steps and values come from it too - ticks of a visitor are valid in every language.
-   **One guide in its parts:** `djs_guide_read($post, $html)` adds tools and values per step.
-   **Taking over posts** (`functions/guides/migration.php`): in place, old address redirected, revertible. Actions
    `djs_guide_migrated`, `djs_guide_reverted`.
-   With a password neither steps nor text appear outside the page - not in the index, the REST API, the structured
    data or the search.

## Media library

The content type `wallstreet_media` presents a video (ZDF, 3sat, ARTE, ARD, YouTube, Facebook or a file of your own), a
recording or a playlist (Spotify). It is written like a post; running time, channel, deadline and whether the video still exists come from
DJS-Wallstreet-Pro Extensions 1.28.0 or newer (`djs_video_post_facts()`), four fields correct them. Entries are sorted by
topic (`wallstreet_media_topic`, with an icon). The theme renders overview, recordings and entry if it announces
`add_theme_support("djs-media")` (DJS-Wallstreet-Pro 3.66.0 or newer; the pages of the kinds 3.70.0). Guide (German):
[docs/MEDIATHEK.md](docs/MEDIATHEK.md).

-   **Facts of one entry:** `djs_media_facts($post)` (kind video/sound/stream, state, seconds, sender, source, until,
    link, play, file, made, text). It never asks a provider; a deadline in the past means the video is gone, also in an
    index built earlier; without video, recording or playlist the state is `none`.
-   **Kinds** (`functions/media/sections.php`): `djs_media_sections()` (shows, films, own, music, sounds, each with a page
    below the overview), `djs_media_section_of($post)` (field, kind of the topic, content), `djs_media_in_section()`,
    `djs_media_section_counts()`. Defaults of topics: filter `djs_media_topic_sections`; music services: filter
    `djs_media_streams`. `djs_media_borrowed()` adds entries of other sites in the topics of the setting "Also from the
    network".
-   **Catalog:** `djs_media_catalog()` holds what can be watched, `djs_media_videos()`, `djs_media_sounds()` its parts,
    `djs_media_vanished()` the entries whose video disappeared. Their pages stay. `djs_media_related()` finds entries of
    the same topic by the words of the title.
-   **Recordings** have a page of their own below the overview (`djs_media_sounds_url()`). Their waveform is calculated
    once in the browser of whoever opens the list in the admin (`functions/media/waves.php`).
-   **Finding files** (`functions/media/scan.php`): sound files in uploads that are no entry yet become drafts. Folders
    left out: filter `djs_media_scan_skip`.
-   **Taking over posts** (`functions/media/migration.php`): in place, old address redirected, revertible. The topic is
    suggested from category and tags (`functions/media/topics.php`, filter `djs_media_topic_rules`). Actions
    `djs_media_migrated`, `djs_media_reverted`.
-   **Large libraries:** `DJS_Network_Index` keeps a short head per site (number of entries, address of the overview).
    `any()` and `site()` read only that, so pages outside the library do not load its entries.

**Shared parts of these content types** (`functions/entries/`): registration and addresses (`DJS_Entry_Type`), fields with
form and REST field (`DJS_Entry_Fields`), catalog across the network (`catalog.php`), settings page
(`DJS_Entry_Settings`), taking over posts (`DJS_Entry_Takeover`).

Tests: `node --test "tests/*.test.js"` and `php tests/<name>.test.php` for tool-numbers, tool-app,
tool-icons, catalog-cache, security, customizer-defaults, solutions, solution-text, guides, guide-text, media, paths and includes
(no `include`/`require` with a relative path).

## Customizer

Settings in `wallstreet_pro_options` are registered with `option_setting()`
(`functions/customizer/customizer-posttypes.php`). Their default comes only from
`plugin_setup_data.php`. A setting without a key in either setup is a helper of the Customizer
(`layout_manager`, `layout_textbox_disable`).

The call-out area (`call_out_*`) belongs to the theme. From 3.48.3 on the theme offers it under
Template settings and declares `add_theme_support("djs-wallstreet-pro-callout")`; for older themes the
plugin offers it under Services, with the default from the setup of the theme.
