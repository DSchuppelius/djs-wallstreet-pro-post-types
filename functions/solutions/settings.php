<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : settings.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Fehler und Loesungen > Einstellungen. Felder, Pruefung und Ausgabe: functions/plugin/settings-fields.php.

const DJS_SOLUTION_SETTINGS_PAGE = "djs-solution-settings";

add_action("admin_menu", function (): void {
    add_submenu_page(
        "edit.php?post_type=" . SOLUTION_POST_TYPE,
        esc_html__("Settings for errors and solutions", DJS_POSTTYPE_PLUGIN),
        esc_html__("Settings", DJS_POSTTYPE_PLUGIN),
        "manage_options",
        DJS_SOLUTION_SETTINGS_PAGE,
        "djs_solution_settings_page"
    );
}, 20);

// Die Ansichten (select) setzt das Theme um; es kennt dieselben Werte (djs_solution_view).
function djs_solution_settings_fields(): array {
    $fields = [
        "overview" => [
            "title" => __("Overview", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "solution_archive_title" => ["text", __("Title", DJS_POSTTYPE_PLUGIN), ""],
                "solution_archive_intro" => ["textarea", __("Introduction", DJS_POSTTYPE_PLUGIN), __("Shown above the search field.", DJS_POSTTYPE_PLUGIN)],
                "solution_overview_style" => ["select", __("View", DJS_POSTTYPE_PLUGIN), __("The view the overview opens with. Visitors can switch to the other one there.", DJS_POSTTYPE_PLUGIN), [
                    "search" => __("Search field: paste the message, the matching entry is on top; below it all entries by system", DJS_POSTTYPE_PLUGIN),
                    "log" => __("Event log: list on the left, cause and short solution on the right", DJS_POSTTYPE_PLUGIN),
                ]],
            ],
        ],
        "single" => [
            "title" => __("Single entry", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "solution_help_url" => ["text", __("Address for \"Still not working?\"", DJS_POSTTYPE_PLUGIN), __("Page on which visitors can ask for help, e.g. /kontakt/. Empty: the page \"kontakt\" or \"contact\" of this site, if there is one. A single hyphen (-): do not show the box.", DJS_POSTTYPE_PLUGIN)],
                "solution_help_text" => ["text", __("Sentence in this box", DJS_POSTTYPE_PLUGIN), __("For example what you offer. Empty: only the button.", DJS_POSTTYPE_PLUGIN)],
                "solution_comments_open" => ["checkbox", __("Open comments on all entries", DJS_POSTTYPE_PLUGIN), __("Regardless of the setting \"Allow comments\" at the single entry. Comments on entries are never closed because of their age.", DJS_POSTTYPE_PLUGIN)],
            ],
        ],
        "urls" => [
            "title" => __("Addresses", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "solution_slug" => ["slug", __("Overview and entries", DJS_POSTTYPE_PLUGIN), __("Changing an address changes the links of all entries of this site.", DJS_POSTTYPE_PLUGIN)],
                "solution_system_slug" => ["slug", __("Systems", DJS_POSTTYPE_PLUGIN), ""],
            ],
        ],
    ];
    // Nur auf den weiteren Seiten eines Netzwerks: Die Hauptseite ist selbst der Einstieg.
    if (is_multisite() && !is_main_site()) {
        $fields["network"] = [
            "title" => __("Network", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "solution_hub" => ["select", __("Breadcrumbs of an entry lead to", DJS_POSTTYPE_PLUGIN), __("The shared overview is used as soon as the main site shows the entries of all sites. Until then the breadcrumbs lead to the overview of this site.", DJS_POSTTYPE_PLUGIN), [
                    "main" => __("the shared overview on the main site of the network", DJS_POSTTYPE_PLUGIN),
                    "own" => __("the overview of this site", DJS_POSTTYPE_PLUGIN),
                ]],
            ],
        ];
    }
    return $fields;
}

add_action("admin_post_" . DJS_SOLUTION_SETTINGS_PAGE, function (): void {
    if (!current_user_can("manage_options")) {
        wp_die(esc_html__("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), 403);
    }
    check_admin_referer(DJS_SOLUTION_SETTINGS_PAGE);

    $options = get_option(DJS_TOOL_OPTIONS, []);
    $posted = isset($_POST["djs_solution"]) && is_array($_POST["djs_solution"]) ? wp_unslash($_POST["djs_solution"]) : [];
    $options = djs_settings_apply(djs_solution_settings_fields(), $posted, is_array($options) ? $options : []);
    $options["solution_catalog_scope"] = ($posted["solution_catalog_scope"] ?? "") === "network" ? "network" : "own";
    update_option(DJS_TOOL_OPTIONS, $options);

    // Adressen und Titel koennen sich geaendert haben: Index am Ende der Anfrage neu bauen.
    djs_solutions_index()->schedule();
    wp_safe_redirect(add_query_arg(["post_type" => SOLUTION_POST_TYPE, "page" => DJS_SOLUTION_SETTINGS_PAGE, "updated" => 1], admin_url("edit.php")));
    exit;
});

// Uebersicht und Einzelseite gestaltet das Theme. Ohne dessen Unterstuetzung fehlen Meldung und Loesung.
function djs_solution_theme_notice(): void {
    if (!current_theme_supports("djs-solutions")) { ?>
        <div class="notice notice-warning"><p><?php esc_html_e("The active theme does not show errors and solutions yet. This needs DJS-Wallstreet-Pro 3.64.0 or newer; without it, pages only show the content of an entry, not its message, cause and short solution.", DJS_POSTTYPE_PLUGIN); ?></p></div>
    <?php }
}

function djs_solution_settings_page(): void {
    if (!current_user_can("manage_options")) {
        return;
    }
    $scope = (string) djs_tool_setting("solution_catalog_scope", "own");
    $all = count(djs_solutions_index()->network());
    $own = count(djs_solutions_index()->entries()); ?>
    <div class="wrap djs-tool-admin">
        <h1><?php esc_html_e("Settings for errors and solutions", DJS_POSTTYPE_PLUGIN); ?></h1>
        <?php if (!empty($_GET["updated"])) { ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e("Settings saved.", DJS_POSTTYPE_PLUGIN); ?></p></div>
        <?php }
        djs_solution_theme_notice(); ?>

        <form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(DJS_SOLUTION_SETTINGS_PAGE); ?>">
            <?php wp_nonce_field(DJS_SOLUTION_SETTINGS_PAGE); ?>

            <h2><?php esc_html_e("Catalog", DJS_POSTTYPE_PLUGIN); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e("Which entries does this site show?", DJS_POSTTYPE_PLUGIN); ?></th>
                    <td>
                        <fieldset>
                            <label><input type="radio" name="djs_solution[solution_catalog_scope]" value="own" <?php checked($scope !== "network"); ?>> <?php esc_html_e("Only the entries of this site", DJS_POSTTYPE_PLUGIN); ?></label><br>
                            <label><input type="radio" name="djs_solution[solution_catalog_scope]" value="network" <?php checked($scope, "network"); ?> <?php disabled(!is_multisite()); ?>> <?php esc_html_e("The entries of all sites of the network", DJS_POSTTYPE_PLUGIN); ?></label>
                            <p class="description"><?php echo esc_html(sprintf(
                                /* translators: 1: number of entries of this site, 2: number of entries in the network */
                                __("Entries of this site: %1\$d. In the whole network: %2\$d.", DJS_POSTTYPE_PLUGIN), $own, $all)); ?></p>
                        </fieldset>
                    </td>
                </tr>
            </table>

            <?php djs_settings_sections(djs_solution_settings_fields(), "djs_solution", "djs-solution-"); ?>
            <?php submit_button(); ?>
        </form>
    </div>
<?php }
