<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : settings.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Toolbox > Einstellungen: alles, was Uebersicht, Einzelseite, Startseite, Menue und
// Adressen der Tools betrifft, an einer Stelle. Die Werte liegen weiter in der gemeinsamen
// Option wallstreet_pro_options; die Reihenfolge der Bereiche in einer eigenen Option.

const DJS_TOOL_SETTINGS_PAGE = "djs-tool-settings";
const DJS_TOOL_OPTIONS = "wallstreet_pro_options";

add_action("admin_menu", function (): void {
    add_submenu_page(
        "edit.php?post_type=" . TOOL_POST_TYPE,
        esc_html__("Toolbox settings", DJS_POSTTYPE_PLUGIN),
        esc_html__("Settings", DJS_POSTTYPE_PLUGIN),
        "manage_options",
        DJS_TOOL_SETTINGS_PAGE,
        "djs_tool_settings_page"
    );
});

function djs_tool_settings_url(array $args = []): string {
    return add_query_arg(array_merge(["post_type" => TOOL_POST_TYPE, "page" => DJS_TOOL_SETTINGS_PAGE], $args), admin_url("edit.php"));
}

// Felder: Schluessel => [Art, Beschriftung, Hilfetext, bei "select" die Auswahl (Wert => Beschriftung)]
// Die Darstellungen (select) setzt das Theme um; es kennt dieselben Werte (djs_tool_style).
function djs_tool_settings_fields(): array {
    // Farben der App ohne eigene Einstellung: was das Theme vorgibt (Filter djs_app_site)
    $app = function_exists("djs_app_site_defaults") ? djs_app_site_defaults() : [];
    $app_color = static function (string $key) use ($app): string {
        $color = DJS_Tool_App::color((string) ($app[$key] ?? ""));
        /* translators: %s: colour as hex value, e.g. #2793ff */
        return $color !== "" ? sprintf(__("Empty: %s, given by the theme.", DJS_POSTTYPE_PLUGIN), $color) : __("Empty: no colour.", DJS_POSTTYPE_PLUGIN);
    };
    $fields = [
        "overview" => [
            "title" => __("Overview", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "tool_archive_title" => ["text", __("Title of the toolbox", DJS_POSTTYPE_PLUGIN), ""],
                "tool_archive_intro" => ["textarea", __("Introduction of the toolbox", DJS_POSTTYPE_PLUGIN), __("Shown above the search field.", DJS_POSTTYPE_PLUGIN)],
                "tool_data_title" => ["text", __("Title of the databox", DJS_POSTTYPE_PLUGIN), ""],
                "tool_data_intro" => ["textarea", __("Introduction of the databox", DJS_POSTTYPE_PLUGIN), ""],
                "tool_data_license" => ["text", __("Licence of the tables", DJS_POSTTYPE_PLUGIN), __("Address of the licence under which the tables of the databox may be used, e.g. https://creativecommons.org/licenses/by/4.0/ or a page of your own such as /nutzungshinweise/. Passed on to search engines with every table (structured data, \"license\"); empty: no statement.", DJS_POSTTYPE_PLUGIN)],
                "tool_overview_style" => ["select", __("Layout of toolbox and databox", DJS_POSTTYPE_PLUGIN), __("The page templates \"Tools: list\", \"Tools: tiles\", \"Tools: tabs\" and \"Tools: hub\" show an overview on any page, regardless of this setting.", DJS_POSTTYPE_PLUGIN), [
                    "list" => __("List: one box with links per area", DJS_POSTTYPE_PLUGIN),
                    "tiles" => __("Tiles: image or icon and short text, grouped by area", DJS_POSTTYPE_PLUGIN),
                    "tabs" => __("Tabs: tiles, one tab per area", DJS_POSTTYPE_PLUGIN),
                    "hub" => __("Hub: search, popular and remembered tools, one card per area - for many tools (theme 3.21.0 or newer)", DJS_POSTTYPE_PLUGIN),
                ]],
            ],
        ],
        "single" => [
            "title" => __("Single tool", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "tool_single_layout" => ["select", __("Layout", DJS_POSTTYPE_PLUGIN), __("Default for all tools of this site. A single tool can deviate: editor, \"Template\".", DJS_POSTTYPE_PLUGIN), [
                    "full" => __("Full width", DJS_POSTTYPE_PLUGIN),
                    "sidebar" => __("With sidebar", DJS_POSTTYPE_PLUGIN),
                    "narrow" => __("Narrow, centered column", DJS_POSTTYPE_PLUGIN),
                    "bare" => __("Without padding (embedded applications, wide tables)", DJS_POSTTYPE_PLUGIN),
                ]],
                "tool_show_meta" => ["checkbox", __("Show author and date below the tool", DJS_POSTTYPE_PLUGIN), ""],
                "tool_comments_open" => ["checkbox", __("Open comments on all tools", DJS_POSTTYPE_PLUGIN), __("Regardless of the age of a tool and of the setting \"Allow comments\" at the single tool. Without this, comments follow the setting at each tool (editor: Discussion; list: Quick Edit).", DJS_POSTTYPE_PLUGIN)],
            ],
        ],
        "notice" => [
            "title" => __("Notice below the tools", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "tool_notice_off" => ["checkbox", __("Do not show the notice \"without guarantee\" below the tools", DJS_POSTTYPE_PLUGIN), __("By default every single tool and table ends with a short notice: results without guarantee, errors possible, check before use.", DJS_POSTTYPE_PLUGIN)],
                "tool_notice_style" => ["select", __("Form of the notice", DJS_POSTTYPE_PLUGIN), __("The tile is always visible. The symbol only shows the text after a click - in print the notice is added below the tool. Needs a theme that supports the notice (DJS-Wallstreet-Pro from 3.19.0); other themes show it at the end of the content.", DJS_POSTTYPE_PLUGIN), [
                    "tile" => __("Tile of its own below the tool", DJS_POSTTYPE_PLUGIN),
                    "icon" => __("Red symbol in the upper right corner of the tool, the text opens as a dialog", DJS_POSTTYPE_PLUGIN),
                    "both" => __("Both: symbol and tile", DJS_POSTTYPE_PLUGIN),
                ]],
                "tool_notice_text" => ["textarea", __("Text of the notice", DJS_POSTTYPE_PLUGIN), __("Empty: the default text.", DJS_POSTTYPE_PLUGIN)],
                "tool_notice_strict_text" => ["textarea", __("Text of the stronger notice", DJS_POSTTYPE_PLUGIN), __("For tools in areas where safety is at stake. Empty: the default text (does not replace planning or advice by a qualified professional).", DJS_POSTTYPE_PLUGIN)],
                "tool_notice_strict_areas" => ["text", __("Areas with the stronger notice", DJS_POSTTYPE_PLUGIN), sprintf(
                    /* translators: %s: comma-separated list of area slugs */
                    __("Slugs of areas or sub-areas, separated by commas; an area includes its sub-areas. Empty: %s. A single hyphen (-): no area.", DJS_POSTTYPE_PLUGIN),
                    DJS_TOOL_NOTICE_STRICT_AREAS
                )],
                "tool_notice_url" => ["text", __("Link to the terms of use", DJS_POSTTYPE_PLUGIN), __("Address of the page with the detailed terms for using the tools, e.g. /nutzungshinweise/. Shown as a link at the end of the notice; empty: no link.", DJS_POSTTYPE_PLUGIN)],
            ],
        ],
        "hits" => [
            "title" => __("Popular tools", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "tool_count_hits" => ["checkbox", __("Count the views of the tools", DJS_POSTTYPE_PLUGIN), __("Basis for the list of the most viewed tools. Counted is only \"one more view of this tool today\" - no IP address, no cookie, nothing about the visitor. Editors and bots are not counted; the values of the last 30 days are kept.", DJS_POSTTYPE_PLUGIN)],
            ],
        ],
        "home" => [
            "title" => __("Homepage section", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "tool_home_title" => ["text", __("Title", DJS_POSTTYPE_PLUGIN), ""],
                "tool_home_description" => ["text", __("Description", DJS_POSTTYPE_PLUGIN), ""],
                "tool_home_style" => ["select", __("Layout", DJS_POSTTYPE_PLUGIN), __("The carousel shows four tools side by side (fewer on small screens) and flips through the rest - it needs a number below of more than four, otherwise the tools appear as tiles. With \"Areas\", the number below counts areas instead of tools.", DJS_POSTTYPE_PLUGIN), [
                    "tiles" => __("Tiles: a selection of tools", DJS_POSTTYPE_PLUGIN),
                    "carousel" => __("Carousel: a selection of tools to flip through", DJS_POSTTYPE_PLUGIN),
                    "areas" => __("Areas: one card per area with its first tools", DJS_POSTTYPE_PLUGIN),
                ]],
                "tool_home_count" => ["number", __("Number of tools", DJS_POSTTYPE_PLUGIN), __("Tools marked \"Show in menu\" come first. Enable the section \"tools\" in the Customizer (Theme layout manager).", DJS_POSTTYPE_PLUGIN)],
                "tool_home_order" => ["select", __("Order of the tools", DJS_POSTTYPE_PLUGIN), __("For tiles and carousel. \"Most viewed\" needs the counting of views (Popular tools); tools without views follow in the usual order.", DJS_POSTTYPE_PLUGIN), [
                    "menu" => __("Tools marked \"Show in menu\" first", DJS_POSTTYPE_PLUGIN),
                    "popular" => __("Most viewed tools first", DJS_POSTTYPE_PLUGIN),
                ]],
                // Schluessel mit Buchstaben: rein numerische wuerde PHP zu Zahlen machen, der Abgleich beim Speichern ist streng
                "tool_home_autoplay" => ["select", __("Carousel: flip automatically", DJS_POSTTYPE_PLUGIN), __("Pauses while the pointer or the keyboard focus is on the carousel, and visitors can stop it with a pause button. Does not run for visitors who have asked their system for reduced motion.", DJS_POSTTYPE_PLUGIN), [
                    "off" => __("Off", DJS_POSTTYPE_PLUGIN),
                    "4s" => __("Every 4 seconds", DJS_POSTTYPE_PLUGIN),
                    "6s" => __("Every 6 seconds", DJS_POSTTYPE_PLUGIN),
                    "10s" => __("Every 10 seconds", DJS_POSTTYPE_PLUGIN),
                ]],
            ],
        ],
        "menu" => [
            "title" => __("Menu", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "tool_menu_per_area" => ["number", __("Maximum number of tools per area", DJS_POSTTYPE_PLUGIN), __("Give a menu item the CSS class djs-toolbox-menu or djs-databox-menu; its dropdown is then filled automatically.", DJS_POSTTYPE_PLUGIN)],
            ],
        ],
        "app" => [
            "title" => __("Web app", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "tool_app_off" => ["checkbox", __("Do not offer the website as an app", DJS_POSTTYPE_PLUGIN), __("By default visitors can install the website like an app: it opens without the browser bar, straight into the toolbox. They can also save pages for use without a network - the start page of the toolbox, their remembered tools and every page they open afterwards. Nothing is stored on a device before a visitor installs the app or switches on \"Save offline\". Switching off here also deletes the saved pages on the devices the next time they open the website (at the latest an hour later).", DJS_POSTTYPE_PLUGIN)],
                "tool_app_name" => ["text", __("Name of the app", DJS_POSTTYPE_PLUGIN), __("Shown when installing and in the list of apps. Empty: the title of the toolbox and the name of the website.", DJS_POSTTYPE_PLUGIN)],
                "tool_app_short_name" => ["text", __("Name below the symbol", DJS_POSTTYPE_PLUGIN), __("At most about 12 characters, longer names are shortened. Empty: the title of the toolbox.", DJS_POSTTYPE_PLUGIN)],
                "tool_app_icon" => ["image", __("Symbol of the app", DJS_POSTTYPE_PLUGIN), __("Shown on the home screen of smartphones and tablets and for the app on computers. Square, at least 512 × 512 pixels; SVG works too. When saving, every size the devices need is built from it. Empty: the site icon (Customizer > Site Identity), without one the symbol of the plugin.", DJS_POSTTYPE_PLUGIN)],
                "tool_app_icon_bg" => ["color", __("Background of the symbol", DJS_POSTTYPE_PLUGIN), __("Fills the transparent parts of the image on iPhone, iPad and Android - iPhone and iPad would show them black. Computers show the image without background. Empty: the background at start (below), without one white.", DJS_POSTTYPE_PLUGIN)],
                // Schluessel mit Prozentzeichen: rein numerische wuerde PHP zu Zahlen machen (siehe tool_home_autoplay)
                "tool_app_icon_size" => ["select", __("Size of the image in the symbol", DJS_POSTTYPE_PLUGIN), __("On iPhone, iPad and Android. Android cuts the symbol into a circle or another shape, on its loading screen even into the inner two thirds: \"Automatic\" keeps the image within the part that every shape shows there, an image without transparent parts reaches the edge of the symbol.", DJS_POSTTYPE_PLUGIN), [
                    "auto" => __("Automatic", DJS_POSTTYPE_PLUGIN),
                    "100%" => "100 %",
                    "90%" => "90 %",
                    "80%" => "80 %",
                    "70%" => "70 %",
                    "60%" => "60 %",
                ]],
                "tool_app_theme_color" => ["color", __("Colour of the bar", DJS_POSTTYPE_PLUGIN), __("Status bar and title bar of the app.", DJS_POSTTYPE_PLUGIN) . " " . $app_color("theme_color")],
            ],
        ],
        // Ladebildschirm: Android baut ihn selbst aus Symbol und Hintergrund, iPhone und iPad zeigen Startbilder
        // (functions/tools/app.php, Abschnitt Ladebildschirm)
        "app_launch" => [
            "title" => __("Loading screen of the app", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "tool_app_background_color" => ["color", __("Background at start", DJS_POSTTYPE_PLUGIN), __("Fills the screen while the app starts, on every device.", DJS_POSTTYPE_PLUGIN) . " " . $app_color("background_color")],
                "tool_app_launch" => ["image", __("Logo on the loading screen", DJS_POSTTYPE_PLUGIN), __("Shown in the middle of the loading screen on iPhone and iPad - also a wide logo with lettering; SVG works too. When saving, it is prepared for every screen size. Empty: the image of the symbol of the app, without one the site icon. Android builds its loading screen itself from the symbol of the app and the background - it has no place for another logo.", DJS_POSTTYPE_PLUGIN)],
                "tool_app_launch_size" => ["select", __("Size of the logo", DJS_POSTTYPE_PLUGIN), __("Width of the logo in relation to the shorter side of the screen, on iPhone and iPad. 30 % is about as big as Android shows the symbol.", DJS_POSTTYPE_PLUGIN), [
                    "20%" => "20 %",
                    "30%" => "30 %",
                    "40%" => "40 %",
                    "50%" => "50 %",
                    "60%" => "60 %",
                    "70%" => "70 %",
                    "80%" => "80 %",
                ]],
            ],
        ],
        "urls" => [
            "title" => __("Addresses", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "tool_slug" => ["slug", __("Toolbox", DJS_POSTTYPE_PLUGIN), __("Changing an address changes the links of all tools of this site.", DJS_POSTTYPE_PLUGIN)],
                "tool_data_slug" => ["slug", __("Databox", DJS_POSTTYPE_PLUGIN), ""],
                "tool_area_slug" => ["slug", __("Areas", DJS_POSTTYPE_PLUGIN), ""],
            ],
        ],
    ];
    // Nur auf den weiteren Seiten eines Netzwerks: Die Hauptseite ist selbst der Einstieg.
    if (is_multisite() && !is_main_site()) {
        $fields["network"] = [
            "title" => __("Network", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "tool_hub" => ["select", __("Breadcrumbs of a tool lead to", DJS_POSTTYPE_PLUGIN), __("The shared toolbox is used as soon as the main site shows the tools of all sites. Until then the breadcrumbs lead to the toolbox of this site.", DJS_POSTTYPE_PLUGIN), [
                    "main" => __("the shared toolbox on the main site of the network", DJS_POSTTYPE_PLUGIN),
                    "own" => __("the toolbox of this site", DJS_POSTTYPE_PLUGIN),
                ]],
            ],
        ];
    }
    return $fields;
}

add_action("admin_post_" . DJS_TOOL_SETTINGS_PAGE, function (): void {
    if (!current_user_can("manage_options")) {
        wp_die(esc_html__("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), 403);
    }
    check_admin_referer(DJS_TOOL_SETTINGS_PAGE);

    $options = get_option(DJS_TOOL_OPTIONS, []);
    $options = is_array($options) ? $options : [];
    $posted = isset($_POST["djs_tool"]) && is_array($_POST["djs_tool"]) ? wp_unslash($_POST["djs_tool"]) : [];

    $options = djs_settings_apply(djs_tool_settings_fields(), $posted, $options);
    $options["tool_catalog_scope"] = ($posted["tool_catalog_scope"] ?? "") === "network" ? "network" : "own";
    update_option(DJS_TOOL_OPTIONS, $options);

    // Symbole der App, gebaut im Browser aus dem gewaehlten Bild und hochgeladen (assets/js/admin/app-icon.js)
    $icons = djs_app_icon_uploads();
    $signature = isset($_POST["djs_app_icon_signature"]) && is_string($_POST["djs_app_icon_signature"]) ? wp_unslash($_POST["djs_app_icon_signature"]) : "";
    $icon_saved = djs_app_icon_save((int) ($options["tool_app_icon"] ?? 0), $icons, $signature);
    // Logo des Ladebildschirms, ebenso gebaut; ohne Bild dafuer faellt es weg
    $launch_signature = isset($_POST["djs_app_launch_signature"]) && is_string($_POST["djs_app_launch_signature"]) ? wp_unslash($_POST["djs_app_launch_signature"]) : "";
    $launch_source = djs_app_launch_source((int) ($options["tool_app_launch"] ?? 0), (int) ($options["tool_app_icon"] ?? 0));
    $launch_saved = djs_app_launch_save($launch_source, djs_app_launch_upload(), $launch_signature);

    $order = [];
    $rows = isset($_POST["djs_tool_area_order"]) && is_array($_POST["djs_tool_area_order"]) ? wp_unslash($_POST["djs_tool_area_order"]) : [];
    foreach ($rows as $slug => $number) {
        if ($number !== "" && is_numeric($number)) {
            $order[sanitize_title((string) $slug)] = (int) $number;
        }
    }
    update_option(DJS_TOOLS_AREA_ORDER_OPTION, $order, false);

    // Adressen koennen sich geaendert haben: Index mit den neuen Links am Ende der Anfrage neu bauen.
    djs_tools_schedule_rebuild();
    wp_safe_redirect(djs_tool_settings_url(["updated" => 1] + ($icon_saved === false ? ["icon_error" => 1] : []) + ($launch_saved === false ? ["launch_error" => 1] : [])));
    exit;
});

// Vorschau und Bau der Symbole der App: Was das Skript dafuer braucht
function djs_tool_settings_app_icon_script(): void {
    $js = "js/admin/app-icon.js";
    $set = djs_app_icon_set();
    wp_enqueue_script("djs-app-icon", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . $js, [], (string) @filemtime(DJS_POSTTYPE_PLUGIN_ASSETS_PATH . $js), true);
    wp_localize_script("djs-app-icon", "djsAppIcon", [
        "fields" => [
            "icon" => "djs-tool-tool_app_icon",
            "bg" => "djs-tool-tool_app_icon_bg",
            "size" => "djs-tool-tool_app_icon_size",
            "background" => "djs-tool-tool_app_background_color",
            "launch" => "djs-tool-tool_app_launch",
            "launchSize" => "djs-tool-tool_app_launch_size",
        ],
        "icons" => DJS_Tool_App::ICONS,
        // Hintergrund beim Start ohne eigene Einstellung (Theme); ohne einen Weiss
        "themeBackground" => DJS_Tool_App::color((string) (djs_app_site_defaults()["background_color"] ?? "")),
        // Woraus der gespeicherte Satz entstand: Bleiben Bild, Farbe und Groesse, wird beim Speichern nichts neu gebaut
        "signature" => $set ? (string) ($set["signature"] ?? "") : "",
        "launch" => [
            // Website-Icon fuer den Ladebildschirm, wenn weder dafuer noch fuer das Symbol ein Bild gewaehlt ist
            "siteIcon" => has_site_icon() ? (string) get_site_icon_url(512) : "",
            "edge" => DJS_Tool_App::LAUNCH_EDGE,
            "bytes" => DJS_Tool_App::LAUNCH_BYTES,
            // Kuerzeste Seite des groessten Bildschirms (Pixel): So gross muss das Logo bei 100 % sein
            "screen" => array_reduce(djs_app_launch_images(), static fn(int $max, array $image): int => max($max, min($image["width"], $image["height"])), 0),
            "signature" => (string) ((djs_app_launch_logo() ?? [])["signature"] ?? ""),
        ],
        "labels" => [
            "preview" => __("How the symbol looks", DJS_POSTTYPE_PLUGIN),
            "android" => __("Android", DJS_POSTTYPE_PLUGIN),
            "apple" => __("iPhone and iPad", DJS_POSTTYPE_PLUGIN),
            "computer" => __("Computer", DJS_POSTTYPE_PLUGIN),
            "launchPreview" => __("How the loading screen looks", DJS_POSTTYPE_PLUGIN),
            "building" => __("Building the symbols …", DJS_POSTTYPE_PLUGIN),
            "error" => __("No symbols could be built from this image: it cannot be loaded or read here. Choose another image - PNG, JPEG, WebP, or SVG with width and height.", DJS_POSTTYPE_PLUGIN),
            "launchBuilding" => __("Preparing the loading screen …", DJS_POSTTYPE_PLUGIN),
            "launchError" => __("No loading screen could be prepared from this image: it cannot be loaded or read here. Choose another image - PNG, JPEG, WebP, or SVG with width and height.", DJS_POSTTYPE_PLUGIN),
        ],
    ]);
}

function djs_tool_settings_page(): void {
    if (!current_user_can("manage_options")) {
        return;
    }
    $catalog = djs_tools_catalog();
    $areas = djs_tools_by_area($catalog);
    $order = get_option(DJS_TOOLS_AREA_ORDER_OPTION, []);
    $order = is_array($order) ? $order : [];
    $scope = (string) djs_tool_setting("tool_catalog_scope", "own"); ?>
    <div class="wrap djs-tool-admin">
        <h1><?php esc_html_e("Toolbox settings", DJS_POSTTYPE_PLUGIN); ?></h1>
        <?php if (!empty($_GET["updated"])) { ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e("Settings saved.", DJS_POSTTYPE_PLUGIN); ?></p></div>
        <?php } ?>
        <?php if (!empty($_GET["icon_error"])) { ?>
            <div class="notice notice-error"><p><?php esc_html_e("The symbol of the app could not be saved, the previous one stays. Please save again.", DJS_POSTTYPE_PLUGIN); ?></p></div>
        <?php } ?>
        <?php if (!empty($_GET["launch_error"])) { ?>
            <div class="notice notice-error"><p><?php esc_html_e("The logo of the loading screen could not be saved, the previous one stays. Please save again.", DJS_POSTTYPE_PLUGIN); ?></p></div>
        <?php } ?>
        <?php if (djs_app_enabled() && !DJS_Tool_App::launch_supported()) { ?>
            <div class="notice notice-warning"><p><?php esc_html_e("The server lacks the image library GD (with PNG). Without it, iPhone and iPad show a white screen instead of the loading screen while the app starts.", DJS_POSTTYPE_PLUGIN); ?></p></div>
        <?php } ?>
        <?php // Ein SVG als Website-Icon nehmen iPhone und iPad nicht fuer den Startbildschirm, Android nur zum Teil
        if (djs_app_enabled() && !djs_app_icon_set() && has_site_icon() && DJS_Tool_App::image_type((string) get_site_icon_url(512)) === "image/svg+xml") { ?>
            <div class="notice notice-warning"><p><?php esc_html_e("The site icon is an SVG. iPhone and iPad cannot show it on the home screen. Choose a symbol for the app below (Web app) - it can be the same SVG, the sizes the devices need are built from it.", DJS_POSTTYPE_PLUGIN); ?></p></div>
        <?php }
        djs_tool_settings_app_icon_script(); ?>

        <form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(DJS_TOOL_SETTINGS_PAGE); ?>">
            <?php wp_nonce_field(DJS_TOOL_SETTINGS_PAGE); ?>

            <h2><?php esc_html_e("Catalog", DJS_POSTTYPE_PLUGIN); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e("Which tools does this site show?", DJS_POSTTYPE_PLUGIN); ?></th>
                    <td>
                        <fieldset>
                            <label><input type="radio" name="djs_tool[tool_catalog_scope]" value="own" <?php checked($scope !== "network"); ?>> <?php esc_html_e("Only the tools of this site", DJS_POSTTYPE_PLUGIN); ?></label><br>
                            <label><input type="radio" name="djs_tool[tool_catalog_scope]" value="network" <?php checked($scope, "network"); ?> <?php disabled(!is_multisite()); ?>> <?php esc_html_e("The tools of all sites of the network", DJS_POSTTYPE_PLUGIN); ?></label>
                            <p class="description"><?php echo esc_html(sprintf(
                                /* translators: 1: number of tools in the catalog, 2: number of tools of this site */
                                __("The catalog currently contains %1\$d entries, %2\$d of them from this site.", DJS_POSTTYPE_PLUGIN),
                                count($catalog),
                                count(djs_tools_site_index())
                            )); ?></p>
                        </fieldset>
                    </td>
                </tr>
            </table>

            <?php djs_settings_sections(djs_tool_settings_fields(), "djs_tool", "djs-tool-"); ?>

            <h2><?php esc_html_e("Areas", DJS_POSTTYPE_PLUGIN); ?></h2>
            <p><?php esc_html_e("Order of the areas in the overview and in the menu: smaller numbers first, areas without a number follow alphabetically. The sentence below an area is its description.", DJS_POSTTYPE_PLUGIN); ?></p>
            <?php if (!$areas) { ?>
                <p><em><?php esc_html_e("No tools yet.", DJS_POSTTYPE_PLUGIN); ?></em></p>
            <?php } else { ?>
                <table class="widefat striped djs-tool-areas">
                    <thead>
                        <tr>
                            <th class="djs-tool-areas__order"><?php esc_html_e("Order", DJS_POSTTYPE_PLUGIN); ?></th>
                            <th><?php esc_html_e("Area", DJS_POSTTYPE_PLUGIN); ?></th>
                            <th><?php esc_html_e("Description", DJS_POSTTYPE_PLUGIN); ?></th>
                            <th><?php esc_html_e("Tools", DJS_POSTTYPE_PLUGIN); ?></th>
                            <th><?php esc_html_e("In menu", DJS_POSTTYPE_PLUGIN); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($areas as $slug => $area) {
                            $term = get_term_by("slug", (string) $slug, TOOL_TAXONOMY);
                            $in_menu = count(array_filter($area["tools"], static fn(array $tool): bool => !empty($tool["in_menu"]))); ?>
                            <tr>
                                <td class="djs-tool-areas__order"><input type="number" class="small-text" name="djs_tool_area_order[<?php echo esc_attr((string) $slug); ?>]" value="<?php echo esc_attr(isset($order[$slug]) ? (string) (int) $order[$slug] : ""); ?>" aria-label="<?php echo esc_attr(sprintf(__("Order of %s", DJS_POSTTYPE_PLUGIN), $area["name"])); ?>"></td>
                                <td><strong><?php echo esc_html($area["name"]); ?></strong></td>
                                <td>
                                    <?php echo $area["desc"] !== "" ? esc_html($area["desc"]) : "<em>" . esc_html__("No description", DJS_POSTTYPE_PLUGIN) . "</em>"; ?>
                                    <?php if ($term instanceof WP_Term) { ?>
                                        <br><a href="<?php echo esc_url((string) get_edit_term_link($term, TOOL_TAXONOMY, TOOL_POST_TYPE)); ?>"><?php esc_html_e("Edit area", DJS_POSTTYPE_PLUGIN); ?></a>
                                    <?php } elseif ((string) $slug !== DJS_TOOLS_NO_AREA) { ?>
                                        <br><span class="description"><?php esc_html_e("Maintained on another site of the network.", DJS_POSTTYPE_PLUGIN); ?></span>
                                    <?php } ?>
                                </td>
                                <td><?php echo count($area["tools"]); ?></td>
                                <td><?php echo (int) $in_menu; ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>

            <?php submit_button(); ?>
        </form>
    </div>
<?php }
