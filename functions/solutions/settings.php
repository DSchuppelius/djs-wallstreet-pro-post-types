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

require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "entries/class-entry-settings.php";

// Fehler und Loesungen > Einstellungen (DJS_Entry_Settings)

const DJS_SOLUTION_SETTINGS_PAGE = "djs-solution-settings";

(new DJS_Entry_Settings([
    "type" => SOLUTION_POST_TYPE,
    "page" => DJS_SOLUTION_SETTINGS_PAGE,
    "name" => "djs_solution",
    "scope" => "solution_catalog_scope",
    "title" => static fn(): string => __("Settings for errors and solutions", DJS_POSTTYPE_PLUGIN),
    "fields" => "djs_solution_settings_fields",
    "index" => "djs_solutions_index",
    "notice" => "djs_solution_theme_notice",
]))->hooks();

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
    return $fields + DJS_Entry_Settings::hub_section("solution_hub", __("Breadcrumbs of an entry lead to", DJS_POSTTYPE_PLUGIN));
}

// Uebersicht und Einzelseite gestaltet das Theme. Ohne dessen Unterstuetzung fehlen Meldung und Loesung.
function djs_solution_theme_notice(): void {
    if (!current_theme_supports("djs-solutions")) { ?>
        <div class="notice notice-warning"><p><?php esc_html_e("The active theme does not show errors and solutions yet. This needs DJS-Wallstreet-Pro 3.64.0 or newer; without it, pages only show the content of an entry, not its message, cause and short solution.", DJS_POSTTYPE_PLUGIN); ?></p></div>
    <?php }
}
