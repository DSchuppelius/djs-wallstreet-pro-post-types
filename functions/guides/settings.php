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

// Ratgeber > Einstellungen (DJS_Entry_Settings)

const DJS_GUIDE_SETTINGS_PAGE = "djs-guide-settings";

(new DJS_Entry_Settings([
    "type" => GUIDE_POST_TYPE,
    "page" => DJS_GUIDE_SETTINGS_PAGE,
    "name" => "djs_guide",
    "scope" => "guide_catalog_scope",
    "title" => static fn(): string => __("Settings for guides", DJS_POSTTYPE_PLUGIN),
    "fields" => "djs_guide_settings_fields",
    "index" => "djs_guides_index",
    "notice" => "djs_guide_theme_notice",
]))->hooks();

// Die Ansichten (select) setzt das Theme um; es kennt dieselben Werte (DJS_GUIDE_VIEWS).
function djs_guide_settings_fields(): array {
    return [
        "overview" => [
            "title" => __("Overview", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "guide_archive_title" => ["text", __("Title", DJS_POSTTYPE_PLUGIN), ""],
                "guide_archive_intro" => ["textarea", __("Introduction", DJS_POSTTYPE_PLUGIN), __("Shown above the guides.", DJS_POSTTYPE_PLUGIN)],
            ],
        ],
        "single" => [
            "title" => __("Single guide", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "guide_view" => ["select", __("View", DJS_POSTTYPE_PLUGIN), __("The view a guide opens with. Visitors can switch to the other one and to the sheet for printing.", DJS_POSTTYPE_PLUGIN), [
                    "route" => __("Route: all steps one below the other along a line", DJS_POSTTYPE_PLUGIN),
                    "bench" => __("Workbench: one large step at a time", DJS_POSTTYPE_PLUGIN),
                ]],
                "guide_help_title" => ["text", __("Title of the box next to the steps", DJS_POSTTYPE_PLUGIN), ""],
                "guide_help_text" => ["text", __("Sentence in this box", DJS_POSTTYPE_PLUGIN), __("For example what you offer. Empty: only the button.", DJS_POSTTYPE_PLUGIN)],
                "guide_help_button" => ["text", __("Label of the button", DJS_POSTTYPE_PLUGIN), ""],
                "guide_help_url" => ["text", __("Address of the button", DJS_POSTTYPE_PLUGIN), __("Page on which visitors can ask for help, e.g. /kontakt/. Empty: the page \"kontakt\" or \"contact\" of this site, if there is one. A single hyphen (-): do not show the box.", DJS_POSTTYPE_PLUGIN)],
                "guide_comments_open" => ["checkbox", __("Open comments on all guides", DJS_POSTTYPE_PLUGIN), __("Regardless of the setting \"Allow comments\" at the single guide. Comments on guides are never closed because of their age.", DJS_POSTTYPE_PLUGIN)],
            ],
        ],
        "urls" => [
            "title" => __("Addresses", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "guide_slug" => ["slug", __("Overview and guides", DJS_POSTTYPE_PLUGIN), __("Changing an address changes the links of all guides of this site.", DJS_POSTTYPE_PLUGIN)],
                "guide_area_slug" => ["slug", __("Areas", DJS_POSTTYPE_PLUGIN), ""],
            ],
        ],
    ] + DJS_Entry_Settings::hub_section("guide_hub", __("Breadcrumbs of a guide lead to", DJS_POSTTYPE_PLUGIN));
}

// Schritte zum Abhaken gestaltet das Theme. Ohne dessen Unterstuetzung erscheint ein Ratgeber als normaler Text.
function djs_guide_theme_notice(): void {
    if (!current_theme_supports("djs-guides")) { ?>
        <div class="notice notice-warning"><p><?php esc_html_e("The active theme does not show guides yet. This needs DJS-Wallstreet-Pro 3.65.0 or newer; without it, a guide looks like a normal post, without steps to tick off.", DJS_POSTTYPE_PLUGIN); ?></p></div>
    <?php }
}
