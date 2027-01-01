### Versionhistory

#### Version 1.39.0:

    1. Calculators on wide screens (from 75rem, 1200 px): inputs on the left, the result on the right instead
       of below. The result stays in view while scrolling if nothing follows it in the box. Applies to tool
       boxes in the post with exactly one form that has a number, date or time field, directly followed by
       the result. At most two fields side by side; fields of groups with units at least 13rem wide, fields
       next to a select start a new line earlier instead of being squeezed. A result with a drawing gets at
       least 40rem, so drawings whose text shrinks with them do not get smaller
    2. Unchanged: several forms (tabs), other structures, text-only inputs, results with code (pre,
       textarea) or tables of 4 or more columns, and results with a drawing when the form has a select
       (long option texts would be cut off). Browsers without :has() keep the old layout. The selector sits
       in :where(), so layouts of single tools keep precedence
    3. tests/tools-wide.test.js: every rule of the block uses the same selector with these exceptions, one
       sticky rule, 40rem for drawings

#### Version 1.38.0:

    1. Web app: loading screen on iPhone and iPad (Toolbox > Settings > Loading screen of the app). Own logo -
       also a wide one with lettering, SVG too -, its size (20 to 80 % of the shorter side, default 30 %) and the
       background at start. Without an own logo the image of the symbol, without one the site icon. Safari only
       shows a startup image of exactly the size of the screen: every page names one per screen size
       (functions/tools/app-launch-screens.json, iPads also landscape), the server composes them on request with
       GD at ?djs_app=launch. Only the logo is stored (options "djs_app_launch" and "djs_app_launch_file"), built
       by the browser when saving and uploaded as a PNG file. Without GD the settings page points it out
    2. Android builds its loading screen itself from the symbol and the background, it has no place for another
       logo. It shows only the inner two thirds of the maskable symbol there: "Automatic" now keeps a transparent
       image within 60 % instead of 80 %, so the loading screen shows it completely (iPhone and iPad stay at 80 %).
       Saving the settings once rebuilds the symbols
    3. Preview of the loading screen on Android and iPhone; the preview of the symbol on Android shows the part
       the home screen really shows
    4. Symbols and logo: the small details every page needs for its head (version, source, signature) are stored
       apart from the images and autoloaded ("djs_app_icons", "djs_app_launch") - before, every page loaded the
       option with all symbols (about 170 KB). The images ("djs_app_icon_files", "djs_app_launch_file") are only
       read by ?djs_app=icon and ?djs_app=launch. Sets saved by 1.37.0 keep working until the next save
    5. Translated into German, docs/APP.md
    6. Tests: list of screens, startup images with GD, logo upload (tests/tool-app.test.php), storage of symbols
       and logo, also sets of 1.37.0, and the head of the pages (tests/app-store.test.php), preview and logo
       (tests/app-icon.test.js)

#### Version 1.37.0:

    1. Web app: own symbol for the home screen of smartphones and tablets and for the app on computers
       (Toolbox > Settings > Web app). Any image of the media library, SVG too. When saving, the browser
       builds every size the devices need from it (192 and 512 for computers, 512 maskable for Android,
       180 for iPhone and iPad) and uploads them as PNG files; the server checks each one and keeps the set
       in the option "djs_app_icons" (not autoloaded), delivered at ?djs_app=icon. With a preview of how
       the symbol looks on Android, iPhone/iPad and computers
    2. Background of the symbol (colour picker) and size of the image in it: "Automatic" keeps a transparent
       image within the safe zone of Android, an image without transparent parts reaches the edge
    3. Colour of the bar and background at start of the app: they come before the colours of the theme
    4. With an own symbol, the apple-touch-icon of WordPress is replaced. iPhone and iPad cannot show an
       SVG site icon - the settings page points this out. An SVG site icon is listed in the manifest with
       "sizes": "any" instead of sizes that do not exist
    5. Settings fields know images (media library) and colours (colour picker of WordPress). Colour fields
       report every change as "input" and "change" - without looping when they are cleared
    6. Translated into German, docs/APP.md
    7. Tests: symbols (tests/tool-app.test.php, tests/app-icon.test.js), image and colour fields
       (tests/solutions.test.php, tests/image-fields.test.js, tests/color-fields.test.js)

#### Version 1.36.0:

    1. Services: new field "Image background" with the colour picker of WordPress. It fills the image of the
       card where the featured image is transparent, for example behind a logo. Empty (the default): the card
       shows through as before. DJS-Wallstreet-Pro 3.84.0 shows it
    2. The fields of the meta boxes know a third kind besides text and checkbox: colours. Only a hex colour
       is saved ("#rgb", "#rrggbb"), anything else means no colour
    3. Translated into German
    4. Tests: colour field (tests/security.test.php)

#### Version 1.35.2:

    1. .htaccess: Git data, tests and command line scripts are no longer delivered by Apache (404).
       Before, .git/config could be read where the plugin is a Git working copy, and the tests
       could be run by visitors

#### Version 1.35.1:

    1. Fixed: a video that its provider does not allow to be embedded no longer has a player in the index
       of the media library. The poster wall links to its page instead. Until now this only worked for
       posts with several videos
    2. Fixed: the short text of an entry ended after a date or an abbreviation ("On 6.", "Prof.")
    3. The index of the media library rebuilds itself once
    4. User guide: videos at Facebook that may not be embedded (needs Extensions 1.32.0)
    5. Tests: locked video (tests/media.test.php), short text (tests/solutions.test.php)

#### Version 1.35.0:

    1. Media library: videos at Facebook have a player for the evening programme and the poster wall.
       Needs Extensions 1.31.0. The running time comes from the shortcode or from the field "Running time
       in minutes" of the entry, Facebook does not tell it
    2. The index of the media library rebuilds itself once
    3. Tests: address of the player (tests/media.test.php)

#### Version 1.34.0:

    1. Media library: the running time of a post with several videos is that of all its parts together,
       until now it was only that of the first. DJS-Wallstreet-Pro 3.76.0 shows the number of parts next
       to it and plays them one after the other in the evening programme. Needs Extensions 1.30.0, which
       reads the facts of every video
    2. "Available until" names the day on which the first part disappears; the entry only counts as gone
       after its last one. A part that no longer exists does not count
    3. Film tips still take the running time of their trailer, whatever else is in the post
    4. The index of the media library rebuilds itself once
    5. Tests: running time, deadline and missing parts (tests/media.test.php)

#### Version 1.33.0:

    1. Media library: videos of ZDF, 3sat, ARTE and ARD can be played outside their own page as well,
       until now only those of YouTube. DJS-Wallstreet-Pro 3.75.0 uses this for the evening programme;
       film tips of these broadcasters show their player on the poster wall
    2. The index of the media library rebuilds itself once
    3. Tests: addresses of the players (tests/media.test.php)

#### Version 1.32.0:

    1. Waveforms of the recordings: "Find files" hands the waveform the browser has already drawn for
       a file over to the new entry. Until now it was thrown away, and the entry showed bars of equal
       height until somebody opened the list of entries often enough
    2. One visit to the list of entries (or "Take over posts") now draws all missing waveforms, two
       files at a time, instead of 40 per visit. A notice counts along; leaving the page loses nothing
    3. They are saved in packs of 25. Before, every single one made the server rebuild the index of the
       media library and empty the page cache
    4. Fixed: files the browser cannot read stayed at the head of the list and could keep the others
       from ever getting their turn. They are named once and skipped from then on
    5. Tests: reading, packs, unreadable files (tests/media-wave.test.js), checks before saving
       (tests/media.test.php)

#### Version 1.31.0:

    1. Media library, five kinds with a page each: shows (the overview as before), film tips, own
       videos, music and sounds, at /mediathek/filmtipps/, /eigene-videos/, /musik/ and /geraeusche/.
       The kind comes from a new field "Kind", from the kind of the topic (Media Library > Topics,
       inherited by subtopics; "filme" is film tips, "tv", "sfx" and "ausschnitt" are quotes), from a
       playlist or the tag "musik" of a taken-over post (music), a recording (sounds), an own video file or a video of an
       own channel (setting "My channels"). Pages are rendered by DJS-Wallstreet-Pro 3.70.0 or newer
    2. Playlists of Spotify are recognised (embed or link) and become entries of the kind music;
       "Take over posts" suggests them as well and files them under "Mit dem Rad > ..." by category.
       Recordings tagged "wav" are no longer left out
    3. Quotes from film and television: sounds in a topic of that kind. The film or series goes into
       "Channel or series"; "Missing" names it when it is empty
    4. Entries without video, recording or playlist (such as links to a website) leave the overview;
       "Missing" names "Video or recording". They can be taken back under "Already taken over"
    5. Setting "Also from the network": entries of other sites of the network in the given topics
       appear here as well and keep their address (e.g. the bike playlists on my-velo.net)
    6. New field "Place" for own videos and recordings; the date of an own file comes from the file
    7. Media Library > Find files: sound files in uploads that are no entry yet, also those WordPress
       never registered. Listen, waveform, length, title from the file, topic per file or for all
       selected; the selected ones are taken into the media where they are and become drafts
    8. A recording in a folder with a space in its name knows its running time again
    9. Tests for the kinds, playlists, the network and finding files; manual (German):
       docs/MEDIATHEK.md

#### Version 1.30.1:

    1. Guides, sheet to print: every step shows its whole text. So far it ended after 420 characters,
       sometimes in the middle of a sentence, and a step that only consists of a long list stayed
       empty. Notes (quotes) and commands or settings of up to 15 lines are printed as well; only
       longer listings, pictures and tables are left out

#### Version 1.30.0:

    1. New content type "Media library": videos of ZDF, 3sat, ARTE, ARD and YouTube or of your own,
       and recordings. Written like a post; running time, channel, deadline and whether the video
       still exists come from DJS-Wallstreet-Pro Extensions 1.28.0 or newer, four fields correct
       them. Overview at /mediathek/ (shelf, evening programme or catalog), recordings at
       /mediathek/geraeusche/, sorted by topic; all addresses can be changed. Overview and entry are
       rendered by DJS-Wallstreet-Pro 3.66.0 or newer; with another theme the settings say so.
       Manual (German): docs/MEDIATHEK.md
    2. Videos that no longer exist leave the overview, their pages stay reachable. The list in the
       admin says what is missing: new address, running time, topic
    3. Media Library > Take over posts: turns posts that present a video or a recording into entries in
       place. ID, content, comments, pictures and categories stay, the old address redirects (301).
       The topic is suggested from category and tags and can be changed before anything happens.
       Taking it back restores the address
    4. Waveform of every recording, calculated once in the browser when the list is opened in the
       admin
    5. Index across a network: a short head per site (number of entries, address of the overview).
       Pages that only need to know whether there are entries no longer read all of them
    6. A paragraph that only consists of an address is no text: summary and meta description skip it
    7. Tests for the media library; what the tests need for taking over posts exists once

#### Version 1.29.0:

    1. New content type "Guides": an instruction to tick off, written like a post. Every subheading
       becomes a step (numbers in front of it are dropped), a section such as "Das brauchst du" or
       "Voraussetzungen" the list of things to have ready, sections such as "Fazit" stay text. A link
       to a tool of the toolbox unfolds the tool within the step, a paragraph "Notieren: ..." becomes
       fields to fill in (text, date, number, choice). Overview at /ratgeber/, guides below it, sorted
       by area; both addresses can be changed. Overview and guide are rendered by DJS-Wallstreet-Pro
       3.65.0 or newer; with another theme the settings say so. Manual (German): docs/RATGEBER.md
    2. Guides > Take over posts: turns posts into guides in place. ID, content, comments, pictures and
       categories stay, the old address redirects (301), also its comment pages and its feed. The list
       shows the recognised steps before anything changes; only posts that look like instructions are
       ticked. Taking it back restores the address
    3. Every site of a network keeps its own guides, a site can show those of all sites. With a further
       language the main language decides what is a step, and ticks are valid in every language
    4. What Errors & Solutions and Guides have in common - registration, fields, catalog, settings,
       taking over posts - exists once (functions/entries/). Nothing changes for existing entries
    5. Areas of guides get an icon like the areas of the toolbox and the systems
    6. Tests for guides, recognised steps and the shared parts

#### Version 1.28.1:

    1. Errors & Solutions on a site with several languages (DJS-Wallstreet-Pro Multilingual 0.11.0):
       taking over a translated post keeps its translation. Labelled paragraphs move into the
       fields, and DJS_Solution_Text::translated() finds the same paragraphs in the translation,
       whatever their label is called there
    2. Matching tools of an entry are found under the address of every language. With a further
       language in the address a single tool was missing from the translated entry
    3. Redirects of old addresses also work for the translated name of a post (filter
       djs_tool_redirect_path) and for posts that do not exist in the requested language. An old
       address of a further language leads straight to the entry in that language; before, it took
       a detour to the main language and ended there (also old addresses of converted tools)
    4. Codes of events read "Event 4012" in an English entry, not "Ereignis 4012"
    5. Meta description and structured data of a translated entry without a short solution took the
       first sentences of the German content; now those of the translation
    6. Settings of toolbox and Errors & Solutions: the text that comes with the plugin is no longer
       stored when the form is saved. Stored, it stayed in the language of the person who saved it;
       as a default it follows the language of the page
    7. DJS_Network_Index::post_type() names the content type of an index

#### Version 1.28.0:

    1. New content type "Errors & Solutions": an error message with code, cause, short solution and
       steps, sorted by system (Windows, Linux > Debian ...). Every site of a network keeps its own
       entries, a site can show those of all sites. Overview at /loesungen/, entries below it; both
       addresses can be changed. An existing page at the address keeps it as long as there is no
       entry. Overview and entry are rendered by DJS-Wallstreet-Pro 3.64.0 or newer; with another
       theme the settings say so
    2. Errors & Solutions > Take over posts: turns posts into entries in place. ID, comments,
       pictures, revisions and categories stay, the old address redirects (301), also its comment
       pages and its feed. Labelled paragraphs ("Meldung:", "Ursache:", "Hinweis:", "Quelle:")
       move into the fields; posts without such labels keep their content character by character. Nothing is
       lost: paragraphs with links or pictures stay, command blocks are left alone, the original
       content is kept. Taking it back restores the post; an entry edited in the meantime keeps its
       edits, its fields become paragraphs again
    3. Matching tools of an entry come from the toolbox, for a known kind of code (Windows error,
       event ID, SMTP) on their own. The search of WordPress finds entries by message and code
    4. With a password, message, cause, solution and source appear nowhere: not in the catalog, the
       REST API, the structured data or the search
    5. DJS_Network_Index: the index of entries across a network as a building block for further
       content types, with hooks for translations. Settings pages share fields, checks and output
       (functions/plugin/settings-fields.php)
    6. Redirects of old addresses run before WordPress guesses an address from the beginning of the
       name - that could lead to another post with a similar name. This also applies to the
       addresses of converted tools
    7. Tests: solution-text, solutions, solution-lookups; German translation for all new texts

#### Version 1.27.5:

    1. Paths of the plugin's images no longer carry a double slash: DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI
       already ends with "/", the defaults for the feature and testimonial backgrounds and the menu
       icons of the post types added another one (".../assets//images/testimonial-bg.jpg" in the
       HTML of the start page). A value already saved in the Customizer keeps its address
    2. tests/paths.test.php: no path behind a constant that ends with "/" starts with another one;
       the constants are read from functions.php

#### Version 1.27.4:

    1. Web app: when the browser supports the app, <html> carries the class djs-app-capable before
       the first paint - set by the inline script in the head that already holds the app's
       settings, with the same condition as djs-app.js (a test keeps both equal). DJS-Wallstreet-Pro
       3.60.1 shows the button "App & offline" with it right away; until now it appeared only once
       the script had run and pushed the content of the toolbox down (layout shift). djs-app.js
       sets the class as well, for pages from a cache that still carry the old inline script
    2. Tests: the throttle of the view counter was checked with addresses from the ranges for
       documentation (2001:db8::/32). PHP up to 8.2 treats them as reserved, so nothing was
       throttled and two checks failed under PHP 8.0-8.2. The tests use public addresses now; the
       plugin itself did not change

#### Version 1.27.3:

    1. Accent styles of the theme (DJS-Wallstreet-Pro 3.53.0 or newer, any style but "Classic"):
       result cards, key figure tiles, tool notices and the output tables and code blocks of older
       tools no longer have a coloured edge on the left. Cards and notices keep their meaning: the
       state (ok, bad, warn, off) or the level (notice, strict, danger) colours the whole 1px
       border instead. With the classic style and with other themes nothing changes
    2. tests/accent-style.test.js: every rule with a coloured left edge has its counterpart

#### Version 1.27.2:

    1. Theme layout manager: new home page section "profile" (company or person, theme 3.49.0 or
       newer). It is switched off until it is dragged to "Enable"; older themes ignore it

#### Version 1.27.1:

    1. Page cache: collected emptying no longer uses a cron event. 1.27.0 scheduled it on the site
       where the tool was saved; with WP-Cron switched off and wp-cron.php called only for some
       sites of the network, the cache would never have been emptied after a change on the others.
       Now the first change notes the time for the whole network (network option
       djs_tools_purge_due), and the first request WordPress answers after it - on any site,
       whatever kind - empties once. Delay and filters as before

#### Version 1.27.0:

    1. Catalog of the network: the finished catalog (duplicates removed, areas fitted in,
       translated, sorted) is stored per site and language and reused until a tool or an area
       changes anywhere in the network. Before, every page built it again from the raw index of
       all sites - measured on a network with 2700 tools: about 90 ms of every page that does not
       come from the page cache. Filter djs_tools_cache_catalog (false) switches it off
    2. Sorting the catalog builds the values to compare once per tool instead of with every
       comparison (same order as before, 30 to 48 ms less with 2600 tools)
    3. djs_tools_menu_tree() builds the menu once per request - the theme asks several times
    4. Page cache: changes to the catalog are collected. The first one schedules a single cron
       event that empties the cache once, ten minutes later (filter djs_tools_purge_delay, seconds;
       0 = at once as before). Before, every saved tool emptied the page cache of the whole
       network - while tools were built one after the other hardly any page ever came from the
       cache. The catalog itself is current at once; cached pages show a new tool up to ten
       minutes later. The action djs_tools_catalog_changed now runs when the cache is emptied
    5. Tests: tests/catalog-cache.test.php (order of the faster sort, stored catalog per language,
       state of the network, layout of the entries, nothing before init, collected emptying)

#### Version 1.26.2:

    1. Call-out area: from 3.48.3 on the theme offers its settings itself (Template settings >
       Call-to-Action area, also without this plugin) and says so with
       add_theme_support("djs-wallstreet-pro-callout"). The plugin then leaves them out and offers
       them under Services only for older themes. Before, the area the theme shows could only be set
       while this plugin was active. Every mix of versions shows the settings exactly once
    2. Files are included with their full path (__DIR__). A bare file name is looked up in the
       current working directory first: WP-CLI run in the theme folder found the theme's files
    3. Tests: tests/includes.test.php fails on any include with a relative path;
       tests/customizer-defaults.test.php checks the call-out area with an older theme, with the
       theme support and without the theme

#### Version 1.26.1:

    1. Customizer defaults only from the setup: every setting in wallstreet_pro_options is registered
       with option_setting() (functions/customizer/customizer-posttypes.php), which takes the
       default from plugin_setup_data.php - for the call-out area, which the plugin only offers in
       the Customizer, from the setup of the theme. Before, every registration brought its own
       value, and four contradicted what the website shows while nothing is saved: the button of
       the call-out area ("Purchase Now" instead of "See All Features"), the description of the
       partners (an old text), the link of "All projects" ("#" - without a link the website shows
       no button) and the icon of the second feature. The theme sets the same defaults itself since
       3.48.2; with an older theme they are right now as well. Without the theme DJS-Wallstreet-Pro
       the call-out settings have no default
    2. Icon of the second feature: "fa-paper-plane" instead of "fa-paper-plane-o". The name from
       Font Awesome 4 only showed once the v4 shims of the theme had loaded, after the page; now it
       is the solid icon like the other two, as the Customizer showed it all along
    3. Removed: get_title() and get_description() of the client and partner settings (they only
       supplied defaults) and the translations of the three texts no longer used
    4. Test: tests/customizer-defaults.test.php - every option comes from option_setting() with
       the value of its setup, switches have true/false, selections one of their choices, the
       call-out area has no default without the theme

#### Version 1.26.0:

    1. Icons that stayed empty: the theme shows icons with the font Material Icons. Names from
       Material Symbols (pulmonology, cardiology ...) or Font Awesome (fa-lightbulb, stored as
       "falightbulb") are not in it and appeared as empty boxes - on the network 44 tools, and the
       area "Gesundheit und Sport" took its icon from such a tool. The catalog now resolves every
       icon to a name of the font: as it is, from a table of similar icons, without a Font Awesome
       prefix or style suffix; an unknown name falls back to the default of the kind. Indexes other
       sites built with an older version are resolved when the network catalog is put together;
       index version 11 rebuilds the index of each site on its next visit
    2. Icon field of a tool: warns while typing when a name is not in the font and says what will
       be saved ("pulmonology" -> "air"); saving stores the resolved name. The list of tools shows
       the resolved icon, a former foreign name names itself in the tooltip until the next save
    3. New: icon of an area under Tools > Areas, when adding and editing, with the same picker, and
       as a column in the list. The area card of the theme shows it; without one the first tool of
       the area with an icon provides it as before. Across the network the main site's icon wins,
       otherwise the first one found. Term meta _djs_tool_area_icon (also via REST); update_term_meta
       and update_post_meta store icons resolved, whatever the way (sanitize_callback)
    4. Data: functions/tools/material-icons.json (all 2193 names of the font; node
       bin/material-icons.js reads them from the WOFF2 file of the theme), functions/tools/
       icon-aliases.json (296 foreign names). Tests: tests/tool-icons.test.php and
       tests/tool-icons.test.js - the list equals the font, PHP and the editor resolve the same
       cases (tests/icon-cases.json), the icon field in a simulated admin page

#### Version 1.25.1:

    1. Web app and Content-Security-Policy: on the live sites "Save offline" only said "not
       possible right now" - the server's policy (worker-src blob:, default-src 'none' without
       manifest-src) forbids the service worker and the manifest. New check under Tools > Site
       Health ("Web app and Content-Security-Policy"): it requests the start page and the service
       worker of the site and names the missing sources (worker-src 'self', manifest-src 'self',
       connect-src 'self'). Guide: docs/APP.md, section Content-Security-Policy
    2. The service worker follows its own Content-Security-Policy: requests of a service worker
       are checked against connect-src, not script-src/style-src/font-src like the page's. It
       reads the policy when it installs, keeps it (store "meta") and only takes over what it may
       fetch itself - a font or library from a server outside connect-src would otherwise fail on
       the page. A policy that blocks the site itself stops the installation
    3. djs-app.js: if the browser refuses the service worker, nothing stays switched on - before,
       the page kept "Save offline" on (and the button said "Delete saved pages") and tried again
       on every page. enable() answers { ok: false, error: "blocked" | "failed" | "unsupported" };
       a failed installation no longer leaves enable() waiting forever
    4. Tests: tests/djs-app.test.js (script of the page with a simulated browser), CSP matching in
       tests/djs-app-sw.test.js and tests/tool-app.test.php

#### Version 1.25.0:

    1. New: web app. Visitors can install the website like an app - it opens without the browser
       bar, straight into the toolbox - and save pages for use without a network: the start page
       of the toolbox, their remembered tools and every page they open afterwards. Saved tools
       work offline completely, the calculators run in the browser. Pages come from the network
       first; only when it is missing, slow (4 s) or broken the saved copy steps in, and a page
       not saved yet shows an offline page listing what is saved
    2. Nothing is stored on a device before a visitor installs the app or switches on "Save
       offline". Switching off deletes everything and unregisters the service worker
    3. Toolbox > Settings > Web app: switch off (also clears the devices on their next visit),
       name and short name. The symbol is the site icon; without one the plugin brings its own
    4. Three addresses at the start address of the site, no rewrite rules: ?djs_app=manifest
       (in the language of the address), ?djs_app=sw (always at the root), ?djs_app=offline.
       Pages that must not be saved say so with the header X-DJS-App-Cache: no (logged in,
       preview, search, cart ...) - this also works behind a page cache
    5. For themes: window.djsApp (install, enable, disable, pin, status), event djs-app:change,
       classes djs-app-offline and djs-app-standalone on <html>; filters djs_app_*.
       DJS-Wallstreet-Pro 3.41.0 builds the buttons. Guide: docs/APP.md
    6. Tests: tests/djs-app-sw.test.js (node --test), tests/tool-app.test.php
#### Version 1.24.4:

    1. Tool hits: the limit of one counted hit per tool and address in 30 minutes only applies to
       addresses of visitors. A private or reserved address (10/8, 172.16/12, 192.168/16, fc00::/7,
       loopback, link-local) belongs to a proxy or cache in front of the site as long as the filter
       djs_tools_hits_client_ip does not return the forwarded address - all visitors would then
       share one address and every tool would count only once per 30 minutes

#### Version 1.24.3:

    Security fixes (review of 2026-12-11). On a multisite only super admins may add script or
    raw HTML; several places let lower roles - or even anonymous visitors - get around that.
    1. Fixed: every request (front end, wp-login, admin-ajax, REST) with tag_ID, action and
       taxonomy in its POST data renamed, re-slugged and re-described the portfolio category of
       that ID - without login, nonce or capability check (create_portfolio_taxonomy). The block
       is gone; WordPress itself saves the categories (edit-tags.php with nonce and capability).
    2. Fixed: the structured data (JSON-LD) of a tool page could end its <script>: title, short
       text, search terms or the author's display name with "&lt;/script&gt;" became a real
       "</script>" followed by any markup (stored XSS for authors, and for contributors via the
       preview). Now encoded with JSON_HEX_TAG and JSON_HEX_AMP (djs_tool_json_ld_tag).
    3. Fixed: the detail boxes of sliders, services, portfolio, team, testimonials, clients and
       partners checked the capability on the post being saved but wrote to the post named in
       the form (post_ID): saving an own post - e.g. via the bulk action "Move to Trash" - could
       overwrite the fields of other users' posts, such as the button link of the home page
       slider. Now only the saved post is written, with a nonce bound to it and edit_post; text
       fields missing from the request stay as they are. The page/post fields page_description
       and content_*_layout (no box of this plugin writes them) are no longer taken from the
       request; they remain editable as custom fields.
    4. Fixed: the theme layout manager printed the stored section names unescaped into the
       Customizer. The settings now keep only known section names (djs_sanitize_front_page_sections)
       and the output is escaped.
    5. Fixed: password-protected tools showed the start of their text to everybody - in the
       structured data, in the catalog index (cards and menus on every site of the network,
       REST route of the theme) and in the translated language fields. Short text and search
       terms are now left out for them (djs_tool_public_fields, djs_tool_public_i18n); the
       catalog index is rebuilt once (index version 10).
    6. Fixed: for tools without an excerpt the generated excerpt was plain text with decoded
       HTML entities, returned where WordPress expects HTML - "&amp;lt;img onerror&amp;gt;" in the
       content became a real <img onerror>. It is now escaped.
    7. The open hit counter route (/wp-json/djs/v1/tools/<id>/hit) counts a tool at most once
       per network (IPv4 address, IPv6 /64) and half hour - scripts can no longer push a tool
       into "Popular" or make every request write the database. Only an irreversible keyed hash
       is kept until the lock expires. Filters: djs_tools_hits_throttle (seconds, 0 = off),
       djs_tools_hits_client_ip (address of the visitor behind a proxy).
    8. The external address of a tool (redirects the tool's own address with 301 and appears in
       the network catalog) can only be set or changed by users who may edit other users' tools
       (editors); for authors the field is read-only.
    9. Every PHP file loaded by WordPress stops when it is requested directly (ABSPATH guard);
       the test files run only on the command line.
       Test: tests/security.test.php

#### Version 1.24.2:

    1. Fixed: on a translated tool page the structured data (WebApplication / Dataset) carried the
       description and the keywords of the main language, while name and inLanguage were already
       translated. Both now come from the language fields of the catalog index (the translated
       short text and search terms, as in the catalog itself; new djs_tool_language_fields()).
       Without a translated short text the description stays as before; without translated
       search terms there are no keywords. Pages in the main language are unchanged.

#### Version 1.24.1:

    1. Fixed: the key figure tiles of the building calculators (djs-bk.js) split a number with a
       space as thousands separator (French, Polish, Swedish) at that space: "885 × 2 005 mm" became
       "885 × 2" with the unit "005 mm". The tiles now know the thousands separator of the page
       (djs-number.js); German and English pages split exactly as before.
       Test: tests/djs-bk.test.js

#### Version 1.24.0:

    1. New number module (assets/js/djs-number.js, window.djsNumber): numbers in the notation of
       the page language, with the separators of Intl.NumberFormat. Read back a displayed value
       (parse), rewrite a typed amount (normalize), trim zeros after the decimal mark (trimZeros,
       stripIfInteger), set the decimal mark or thousands separators by hand (plain, fixed,
       decimal, group, ungroup), search numbers in text (pattern) and show fixed numbers of the
       source in the page language (localize). On a German page every function returns exactly
       what the German expression it replaces returned. Loaded in the head on every tool and
       wherever the content calls it (filter djs_number_enqueue). Guide: docs/ZAHLEN.md
    2. Tools > Numbers in tools: switches the scripts of existing tools to the number module. A
       file names the exact changes per tool; they apply only inside scripts and only if each
       one occurs as often as the file says. Dry run first; the old content stays with the tool
       and can be restored. Only for users who may write scripts (unfiltered_html)
    3. Fixed: result tables sorted numbers only in German notation; on a page in another
       language numeric columns were not sortable or sorted wrongly. They now read the notation
       of the page (and technical notation with a point)
    4. Calculators without AngularJS (calc.js): text fields read the notation of the page.
       Changed: "1.500" in a text field on a German page is now 1500 (was 1.5)
    5. Tests: tests/djs-number.test.js (node --test), tests/tool-numbers.test.php

#### Version 1.23.2:

    1. Fixed: the look module of the building calculators (djs-bk.js) recognized check marks,
       tiles, the gauge and the tabs by the German text and therefore lost most of them on
       translated tools. On a translated page it now tests its patterns against the source
       text, which DJS-Wallstreet-Pro Multilingual (0.9.6 or later) hands over. Nothing changes
       on pages in the main language
    2. The module's own labels (highest load, percent, extras, results, inputs) are translatable

#### Version 1.23.1:

    1. Fixed: on a multilingual site, entries that refer to a tool of another site of the
       network (external address) led to the tool in the main language even if it exists in the
       requested language. Cards, menu, search, related tools and the direct address of the
       entry now lead to the language version; a title or short text that is not translated at
       the entry itself comes from the tool. Without a language version nothing changes
    2. Fixed: "most used first" counted translated tools as never used in a further language
    3. New functions: djs_tools_language_url() (address of a tool of the network in the
       requested language), djs_tools_network_index()

#### Version 1.23.0:

    1. Tool catalog: language fields. A plugin for multilingual sites (DJS-Wallstreet-Pro
       Multilingual) supplies translated titles, short texts, addresses and area names when the
       index is built (filters djs_tools_index_i18n, djs_tools_area_i18n, djs_tools_site_i18n)
       and names the requested language (filter djs_tools_language). Overview, menu, search and
       related tools then show translated tools in that language, also those of other sites of
       a network; tools without a translation stay as they are and lead to the main language
    2. The index is always built in the main language of the site (actions
       djs_tools_index_before_build, djs_tools_index_after_build); the titles of toolbox and
       databox come from the stored option, so that a rebuild started by a page in another
       language does not store translated titles
    3. Address of toolbox and databox: filter djs_tool_archive_url
    4. Share bar: the labels "Copy link with inputs", "Link copied" and "Print" follow the
       language of the page (were fixed German)

#### Version 1.22.3:

    1. Notice boxes: the red level "djs-tool-notice--gefahr" has a bright red background, a red
       frame and a soft glow, so that it stands out clearly from the yellow level

#### Version 1.22.2:

    1. Notice boxes: red level "djs-tool-notice--gefahr" for boxes in the content of a tool.
       Tools that already carry the class appeared yellow (--strict) or blue until now

#### Version 1.22.1:

    1. Dataset "license": without the setting "Licence of the tables" the page with the terms
       of use is named ("Link to the terms of use" of the notice), if there is one

#### Version 1.22.0:

    1. Structured data of a table (Dataset): the databox is named as its catalogue
       (includedInDataCatalog, DataCatalog). Before, isPartOf pointed to a CollectionPage, which
       Google's Search Console reported as an invalid object type. Calculators (WebApplication)
       keep isPartOf
    2. Dataset: "creator" - the author of the table (filter djs_tool_dataset_creator)
    3. Dataset: "license" - new setting "Licence of the tables" (Toolbox > Settings > Overview):
       address of a licence or of a page of your own; empty: no statement

#### Version 1.21.0:

    1. Tools: every entry of the catalogue carries the time it was published - the theme
       (DJS-Wallstreet-Pro 3.22.0 or newer) shows the newest tools with it. The index of
       every site rebuilds itself on its next visit

#### Version 1.20.0:

    1. Tools: new choice "Hub" for the layout of toolbox and databox (Toolbox > Settings) -
       search over the whole catalogue, popular, remembered and recently used tools, one
       card per area; made for sites with many tools. Needs theme DJS-Wallstreet-Pro 3.21.0
       or newer, an older theme keeps showing the list
    2. Share bar (djs-share.js): after the browser's back button the tools calculate once
       more, because the browser restores the field values only after the scripts in the
       content have run

#### Version 1.19.2:

    1. Building calculators (djs-bk.js): the page keeps its position when a choice tile is
       clicked and the form below changes its height (no jump any more)
    2. Building calculators (djs-bk.css): a locked choice is not shown as active

#### Version 1.19.1:

    1. Building calculators (djs-bk.js): the look is synchronised again when the visitor
       returns to the page (back button, restored form values) and shortly after loading

#### Version 1.19.0:

    1. Tools: notice "without guarantee" on every single tool and table - results without
       guarantee, errors possible, check before use. One text for all tools of the site, no
       tool has to be touched. In areas where safety is at stake (default: statik,
       dach-und-fundament, bau-und-ausbau, haustechnik, tiefbau-und-wasser, elektroinstallation,
       gesundheit-und-sport) a stronger text is shown: does not replace planning or advice by
       a qualified professional
    2. Tools: settings for the notice (Toolbox > Settings > Notice below the tools) - form
       (tile of its own below the tool, red symbol in the upper right corner with the text in
       a dialog, or both), both texts, the areas with the stronger text, a link to a page with
       the detailed terms of use, and a switch to turn the notice off
    3. Tools: a theme places the notice itself with djs_tool_notice() and turns off the
       fallback with the filter djs_tool_notice_in_content; without that the notice is added
       to the end of the content. Further filters: djs_tool_notice, djs_tool_notice_strict

#### Version 1.18.2:

    1. Tools: look of the building calculators (djs-bk.js) - picture buttons that head a group
       with further fields get a group of their own in front of it, with the name of the
       choice as its legend; the remaining fields stay in their group next to it. A group
       whose fields are all hidden disappears and comes back with its fields

#### Version 1.18.1:

    1. Tools: the share bar script (djs-share.js) is loaded on every single tool, no longer
       only where the content already calls it. Before, the file never arrived on a tool that
       still carried its own buttons - so it could not be checked before switching the tools
       over. The script does nothing until the content calls it. On pages and posts it is
       still loaded only where the content calls it

#### Version 1.18.0:

    1. Tools: share bar below the tools - buttons "Link mit Eingaben kopieren" (the link
       carries the current inputs and restores them when opened) and "Drucken". Password,
       file and hidden fields never get into the link, on password tools there is no link
       button at all. Script assets/js/djs-share.js, loaded only where the content calls it:
       (window.djsShareQ = window.djsShareQ || []).push({}) - options strikt and keinLink,
       filter djs_tool_share_enqueue. The styles (.djs-share) are already in djs-tools.css

#### Version 1.17.0:

    1. Tools: look of the building calculators - picture buttons instead of select fields,
       tiles for the key figures, tabs for inputs and results, check marks in test rows and a
       gauge for the utilisation (drawn with djs-draw if it is loaded). Script
       assets/js/djs-bk.js and styles assets/css/djs-bk.css, loaded on every single tool
       (filter djs_tool_bk_enqueue). The script sits in the footer, so the content calls it
       through the queue: (window.djsBKq = window.djsBKq || []).push(["root-id", {...}])

#### Version 1.16.0:

    1. Tools: result tables of the calculators (table.djs-pt in .djs-sb__out) can be sorted by
       a click on the column head (ascending - descending - as calculated) and saved as CSV,
       like the tables of the theme's databox. The tables are built anew with every run of the
       calculator, so the theme's table tools never saw them. A column is only sortable if
       all its values are numbers with the same unit, dates or text; a total row at the end
       stays at the bottom, the chosen order survives a new run. Script
       assets/js/djs-tool-tables.js, loaded only where the content has a result area
       (filter djs_tool_tables_enqueue); class no-tools leaves a table alone

#### Version 1.15.1:

    1. Tools: select fields in groups get more room from 62rem on - they are wider than number
       fields and every line is filled completely; a group with a select field and at least
       three fields takes a line of its own. Date groups, --kurz and --eng stay as they are

#### Version 1.15.0:

    1. Tools: groups in input forms - <fieldset class="djs-sb__group"> with a legend holds the
       fields that belong together, the width follows the number of fields. Variants --zeile,
       --breit, --weit, --eng, --kurz and --date (day, month, year)
    2. Tools: select fields in groups are twice as wide from 62rem on, long options are cut off
       less often. Date groups keep day, month and year in one line

#### Version 1.14.1:

    1. Page cache: when the catalog of tools changes (tool saved, deleted, moved to another
       area, settings of the toolbox), the page cache of WP-Optimize is emptied - the catalog
       stands on the toolbox, the homepage and in the menu of every page, also on the other
       sites of a network. Saving without a change leaves the cache alone. Other caches can
       hook into the action djs_tools_catalog_changed (filter djs_tools_purge_page_cache)

#### Version 1.14.0:

    1. Tool: new field "Search terms" - words under which a tool is also found in the search of
       the toolbox and in the search suggestions (synonyms, abbreviations), without being
       shown on the page. Up to 300 characters; also readable and writable via the REST API
       (field djs_tool_keywords). The catalog carries it as keywords (used by the theme from
       3.14.0); the structured data of the tool lists them as "keywords"
    2. The index of every site is rebuilt once on its next page view (new format)

#### Version 1.13.0:

    1. Description of a tool without a short text (excerpt): taken from the running text of the
       content in whole sentences (new function djs_tool_summary). Before, the beginning of the
       content was cut off after a fixed number of words - in the middle of a sentence and
       including the labels of the form fields. Used for the catalog, the structured data and
       the excerpt that the theme and the Open Graph plugins read (meta description,
       og:description). A short text entered by hand is used unchanged
    2. List of tools: new filter "Without short text" with the number of tools concerned
    3. The index of every site is rebuilt once on its next page view (new descriptions)

#### Version 1.12.0:

    1. Homepage section of the toolbox: new setting "Carousel: flip automatically" (off, every
       4, 6 or 10 seconds; Toolbox > Settings > Homepage section). Used by the theme from 3.12.0

#### Version 1.11.1:

    1. Toolbox > Settings > Homepage section: the help text of "Layout" explains the carousel -
       four tools side by side, flipping through the rest, and only with a number of more
       than four (otherwise the tools appear as tiles)

#### Version 1.11.0:

    1. Homepage section of the toolbox: new setting "Order of the tools" (Toolbox > Settings >
       Homepage section) - tools marked "Show in menu" first (as before) or the most viewed
       tools first. Used by the theme from 3.11.0 for tiles and carousel

#### Version 1.10.0:

    1. Views of the tools are counted (functions/tools/hits.php) - the basis for a list of the
       most viewed tools. The page of a tool reports its view by script to the REST route
       djs/v1/tools/<id>/hit, which also works behind a page cache. Stored is only "one more
       view of this tool today": no IP address, no cookie, nothing about the visitor. Editors,
       previews and bots are not counted, reloading within a browser session counts once
    2. Daily values of the last 30 days per site in a network option (push principle like the
       catalog). With a persistent object cache the views are collected there and written to
       the option hourly by cron; without one they are written directly
    3. New function djs_tools_popular() returns the most viewed tools of the catalog (by kind
       and area, across the network by address); djs_tools_hits_of() the views of one entry
    4. List of tools: new column "Views" (last 30 days). New setting Toolbox > Settings >
       Popular tools to switch the counting off (filter djs_tools_hits_enabled)

#### Version 1.9.1:

    1. Tool styles: sketches inside result cards are at most 48rem wide and centered, so their
       text no longer grows with the drawing on wide screens

#### Version 1.9.0:

    1. Tool: new field "Title in menu" - a short label for the dropdown of the menu (up to 60
       characters; empty: the title of the tool). Also readable and writable via the REST API
       (field djs_tool_menu_title). The catalog carries it as menu_title (used by the theme
       from 3.9.0)
    2. The index of every site is rebuilt once on its next page view (new format)

#### Version 1.8.0:

    1. Menu of the toolbox with sub-areas as a level of their own: new function
       djs_tools_menu_tree() returns per area the ticked tools without sub-area and one group
       per sub-area (used by the theme from 3.8.0). Sub-areas without a ticked tool are left out
    2. Tools of other sites of the network are sorted into the structure of this site: if a
       tool carries a top-level area that exists here only as a sub-area (same slug), it moves
       below the top-level area of that sub-area. Own entries stay as they are

#### Version 1.7.1:

    1. Shared styles for the tools: variants of single calculators added (port list, larger
       monospace input, monospace results, form with two columns), tables without a class in
       the old forms scroll within themselves on small screens

#### Version 1.7.0:

    1. Shared styles for the tools (assets/css/djs-tools.css): form, result cards, tables, share
       bar, print view and the old table forms of the AngularJS calculators. Until now every
       tool carried its own copy of these rules in its content; the copies can now be removed
    2. The stylesheet is loaded on every single tool, elsewhere only where the content uses
       the building blocks or an old form (filter djs_tools_style_enqueue)

#### Version 1.6.0:

    1. Base for calculators without AngularJS (assets/js/calc.js, guide: docs/RECHNER.md): the
       calculation is written as a formula in the HTML (data-djs-calc, data-calc), a simple
       calculator needs no JavaScript of its own. Formulas are evaluated by a small parser of
       their own, never by eval(). With copy button for results and a link that carries the
       current inputs (behind the #, they never reach the server)
    2. The script is loaded only on pages whose content contains such a calculator. Existing
       AngularJS calculators keep working unchanged

#### Version 1.5.0:

    1. Catalog: every entry carries the dimensions of its image and its smaller versions
       (srcset), so that the theme can load fitting images without layout shift - also for
       tools of other sites of the network
    2. Shared toolbox of a network: every site publishes the addresses and titles of its toolbox
       and databox. If the main site shows the tools of all sites, the other sites can link to
       it (djs_tools_hub, used by the theme from 3.4.0 for the breadcrumbs of a tool); new
       setting Toolbox > Settings > Network on the other sites to keep the own toolbox instead
    3. Structured data of a single tool: description without HTML entities, plus image, date
       of the last change and the toolbox it belongs to
    4. The index of every site is rebuilt once on its next page view (new format)

#### Version 1.4.0:

    1. Toolbox settings: three new choices for the layouts the theme offers
       1. Overview (toolbox and databox): list, tiles or tabs
       2. Single tool: full width, with sidebar, narrow or without padding - the default for all
          tools of a site; a single tool can deviate via its template in the editor
       3. Homepage section: tiles, carousel or one card per area
    2. Requires theme DJS-Wallstreet-Pro 3.3.0 for the new layouts; older themes keep showing
       the previous ones

#### Version 1.3.1:

    1. Network catalog: the same address is listed only once. A site that keeps link entries
       (external address) for the tools of another site no longer shows them twice once that
       site publishes the tools itself; the entry of the current site decides area, order and
       menu flag and takes over a missing image, short text or icon from the other entry

#### Version 1.3.0:

    1. Tools: reworked admin
       1. Tool details in the editor sidebar: kind as a switch, icon picker with preview,
          preview of the card
       2. List of tools: "Show in menu" as a switch per row, kind and menu flag in Quick Edit,
          filters for kind, area and "in menu only", columns for icon and address
       3. Toolbox > Settings replaces the section in the Customizer: catalog, overview, single
          tool, home page section, menu, addresses and the order of the areas
       4. Tools > Toolbox migration with tabs, status tiles, area suggestions, select all,
          a counter of the selection and a confirmation before converting
    2. Comments for tools: the content type supports comments; new setting "Open comments on all
       tools" (regardless of age and of the setting at the single tool); tools are never closed
       automatically by age
    3. Catalog: featured image of a tool, order of the areas adjustable per site
    4. New setting: show author and date below a tool (off by default)

#### Version 1.2.1:

    1. Tool catalog: the description of an area is part of the catalog (shown below the area
       in the overview); the index of every site is rebuilt on its next request
    2. New settings for the introduction of the toolbox and databox overview
    3. An overview without entries answers with 404 again instead of an empty page

#### Version 1.2.0:

    1. New content type "Tool" for calculators and reference tables (Toolbox / Databox)
       1. Hierarchical taxonomy "Area", fields for kind (calculator/table), "Show in menu",
          icon and an optional external address; block editor enabled
       2. Addresses /toolbox/<name>/ and /datenbox/ (slugs adjustable in the Customizer, rewrite
          rules are refreshed automatically). Pages that still live below /toolbox/ keep working
          until they are migrated
       3. Catalog across all sites of a multisite network: every site publishes its own entries
          to a network option, the catalog only reads them (setting "Which tools does this site show?")
       4. Tools > Toolbox migration: turns the existing tool pages into tools in place (dry run,
          undo, area and kind suggested from the former menu), redirects for old addresses
       5. Structured data (WebApplication / Dataset) on single tools, tools added to Jetpack sitemaps
    2. Layout manager: sections "content" and "tools" can be enabled

#### Version 1.0.0:
    released
