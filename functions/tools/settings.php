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
                "tool_app_off" => ["checkbox", __("Do not offer the website as an app", DJS_POSTTYPE_PLUGIN), __("By default visitors can install the website like an app: it opens without the browser bar, straight into the toolbox. They can also save pages for use without a network - the start page of the toolbox, their remembered tools and every page they open afterwards. Nothing is stored on a device before a visitor installs the app or switches on \"Save offline\". The symbol of the app is the site icon (Customizer > Site Identity); without one the plugin brings its own. Switching off here also deletes the saved pages on the devices the next time they open the website (at the latest an hour later).", DJS_POSTTYPE_PLUGIN)],
                "tool_app_name" => ["text", __("Name of the app", DJS_POSTTYPE_PLUGIN), __("Shown when installing and in the list of apps. Empty: the title of the toolbox and the name of the website.", DJS_POSTTYPE_PLUGIN)],
                "tool_app_short_name" => ["text", __("Name below the symbol", DJS_POSTTYPE_PLUGIN), __("At most about 12 characters, longer names are shortened. Empty: the title of the toolbox.", DJS_POSTTYPE_PLUGIN)],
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

    foreach (djs_tool_settings_fields() as $section) {
        foreach ($section["fields"] as $key => $field) {
            $type = $field[0];
            $value = $posted[$key] ?? "";
            if ($type === "select") {
                $choices = array_keys($field[3] ?? []);
                $options[$key] = in_array((string) $value, $choices, true) ? (string) $value : (string) ($choices[0] ?? "");
            } elseif ($type === "checkbox") {
                $options[$key] = !empty($value);
            } elseif ($type === "number") {
                $options[$key] = max(1, absint($value));
            } elseif ($type === "slug") {
                $slug = sanitize_title((string) $value);
                if ($slug !== "") {
                    $options[$key] = $slug;
                }
            } elseif ($type === "textarea") {
                $options[$key] = wp_kses_post((string) $value);
            } else {
                $options[$key] = sanitize_text_field((string) $value);
            }
        }
    }
    $options["tool_catalog_scope"] = ($posted["tool_catalog_scope"] ?? "") === "network" ? "network" : "own";
    update_option(DJS_TOOL_OPTIONS, $options);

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
    wp_safe_redirect(djs_tool_settings_url(["updated" => 1]));
    exit;
});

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

            <?php foreach (djs_tool_settings_fields() as $section) { ?>
                <h2><?php echo esc_html($section["title"]); ?></h2>
                <table class="form-table" role="presentation">
                    <?php foreach ($section["fields"] as $key => $field) {
                        [$type, $label, $help] = $field;
                        $id = "djs-tool-" . $key;
                        $name = "djs_tool[" . $key . "]";
                        $value = djs_tool_setting($key, ""); ?>
                        <tr>
                            <th scope="row"><?php if ($type !== "checkbox") { ?><label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label><?php } ?></th>
                            <td>
                                <?php if ($type === "checkbox") { ?>
                                    <label><input type="checkbox" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="1" <?php checked((bool) $value); ?>> <?php echo esc_html($label); ?></label>
                                <?php } elseif ($type === "select") { ?>
                                    <select id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>">
                                        <?php foreach (($field[3] ?? []) as $choice => $choice_label) { ?>
                                            <option value="<?php echo esc_attr((string) $choice); ?>" <?php selected((string) $value, (string) $choice); ?>><?php echo esc_html($choice_label); ?></option>
                                        <?php } ?>
                                    </select>
                                <?php } elseif ($type === "textarea") { ?>
                                    <textarea class="large-text" rows="3" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>"><?php echo esc_textarea((string) $value); ?></textarea>
                                <?php } elseif ($type === "number") { ?>
                                    <input type="number" class="small-text" min="1" max="50" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) (int) $value); ?>">
                                <?php } elseif ($type === "slug") { ?>
                                    <code><?php echo esc_html(home_url("/")); ?></code><input type="text" class="regular-text code" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) $value); ?>"><code>/</code>
                                <?php } else { ?>
                                    <input type="text" class="regular-text" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) $value); ?>">
                                <?php } ?>
                                <?php if ($help !== "") { ?>
                                    <p class="description"><?php echo esc_html($help); ?></p>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                </table>
            <?php } ?>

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
