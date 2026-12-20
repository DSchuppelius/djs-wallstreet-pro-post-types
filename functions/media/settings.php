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

// Mediathek > Einstellungen (DJS_Entry_Settings)

const DJS_MEDIA_SETTINGS_PAGE = "djs-media-settings";

(new DJS_Entry_Settings([
    "type" => MEDIA_POST_TYPE,
    "page" => DJS_MEDIA_SETTINGS_PAGE,
    "name" => "djs_media",
    "scope" => "media_catalog_scope",
    "title" => static fn(): string => __("Settings for the media library", DJS_POSTTYPE_PLUGIN),
    "fields" => "djs_media_settings_fields",
    "index" => "djs_media_index",
    "notice" => "djs_media_theme_notice",
]))->hooks();

// Die Ansichten (select) setzt das Theme um; es kennt dieselben Werte (DJS_MEDIA_VIEWS).
function djs_media_settings_fields(): array {
    return [
        "overview" => [
            "title" => __("Overview", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "media_archive_title" => ["text", __("Title", DJS_POSTTYPE_PLUGIN), ""],
                "media_archive_intro" => ["textarea", __("Introduction", DJS_POSTTYPE_PLUGIN), __("Shown above the videos.", DJS_POSTTYPE_PLUGIN)],
                "media_view" => ["select", __("View", DJS_POSTTYPE_PLUGIN), __("The view the overview opens with. Visitors can switch to the other two.", DJS_POSTTYPE_PLUGIN), [
                    "shelf" => __("Shelf: one board per topic, the thicker the spine, the longer the video", DJS_POSTTYPE_PLUGIN),
                    "evening" => __("Evening programme: videos that fit into the time at hand, new every day", DJS_POSTTYPE_PLUGIN),
                    "catalog" => __("Catalog: list with search and filters", DJS_POSTTYPE_PLUGIN),
                ]],
                "media_evening_skip" => ["text", __("Not in the evening programme", DJS_POSTTYPE_PLUGIN), __("Slugs of topics separated by commas, e.g. for trailers. Videos of less than eight minutes are never part of it.", DJS_POSTTYPE_PLUGIN)],
                "media_provider_text" => ["checkbox", __("Show the short text of the provider", DJS_POSTTYPE_PLUGIN), __("For videos without a text of your own: the first sentences with which ZDF, ARTE, ARD or YouTube describe the video.", DJS_POSTTYPE_PLUGIN)],
            ],
        ],
    ] + djs_media_section_settings() + [
        "kinds" => [
            "title" => __("Recognising the kinds", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "media_own_channels" => ["textarea", __("My channels", DJS_POSTTYPE_PLUGIN), __("Names of your own channels at YouTube and other providers, one per line, as the provider writes them. Their videos appear under the own videos.", DJS_POSTTYPE_PLUGIN)],
                "media_music_tags" => ["text", __("Music by tag", DJS_POSTTYPE_PLUGIN), __("Slugs of tags separated by commas. Entries with one of them appear under music, like every playlist of a music service. Empty: musik.", DJS_POSTTYPE_PLUGIN)],
                "media_network_topics" => ["text", __("Also from the network", DJS_POSTTYPE_PLUGIN), __("Slugs of topics of other sites of the network separated by commas, e.g. mit-dem-rad. Their entries appear here as well and keep their address.", DJS_POSTTYPE_PLUGIN)],
            ],
        ],
        "single" => [
            "title" => __("Single entry", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "media_comments_open" => ["checkbox", __("Open comments on all entries", DJS_POSTTYPE_PLUGIN), __("Regardless of the setting \"Allow comments\" at the single entry. Comments on entries are never closed because of their age.", DJS_POSTTYPE_PLUGIN)],
            ],
        ],
        "urls" => [
            "title" => __("Addresses", DJS_POSTTYPE_PLUGIN),
            "fields" => [
                "media_slug" => ["slug", __("Overview and entries", DJS_POSTTYPE_PLUGIN), __("Changing an address changes the links of all entries of this site.", DJS_POSTTYPE_PLUGIN)],
                "media_topic_slug" => ["slug", __("Topics", DJS_POSTTYPE_PLUGIN), ""],
                "media_films_slug" => ["slug", __("Film tips (below the overview)", DJS_POSTTYPE_PLUGIN), ""],
                "media_own_slug" => ["slug", __("Own videos (below the overview)", DJS_POSTTYPE_PLUGIN), ""],
                "media_music_slug" => ["slug", __("Music (below the overview)", DJS_POSTTYPE_PLUGIN), ""],
                "media_sounds_slug" => ["slug", __("Sounds (below the overview)", DJS_POSTTYPE_PLUGIN), ""],
            ],
        ],
    ] + DJS_Entry_Settings::hub_section("media_hub", __("Breadcrumbs of an entry lead to", DJS_POSTTYPE_PLUGIN));
}

// Je Art mit eigener Seite: Titel und Einleitung. Die Felder der Geraeusche heissen wie vor den Arten.
function djs_media_section_settings(): array {
    $out = [];
    foreach (djs_media_sections() as $section => $info) {
        if ($info["slug"] === null) {
            continue;
        }
        $out["section_" . $section] = [
            /* translators: %s: kind of media, e.g. "Music" */
            "title" => sprintf(__("Page: %s", DJS_POSTTYPE_PLUGIN), $info["label"]),
            "fields" => [
                "media_" . $section . "_title" => ["text", __("Title", DJS_POSTTYPE_PLUGIN), ""],
                "media_" . $section . "_intro" => ["textarea", __("Introduction", DJS_POSTTYPE_PLUGIN), ""],
            ],
        ];
    }
    return $out;
}

// Themen, die nicht ins Abendprogramm kommen: [Kurzname, ...]
function djs_media_evening_skip(): array {
    return array_values(array_filter(array_map("sanitize_title", explode(",", (string) djs_tool_setting("media_evening_skip", "")))));
}

function djs_media_theme_notice(): void {
    if (!current_theme_supports("djs-media")) { ?>
        <div class="notice notice-warning"><p><?php esc_html_e("The active theme does not show the media library yet. This needs DJS-Wallstreet-Pro 3.66.0 or newer; without it, the overview is a plain list of posts.", DJS_POSTTYPE_PLUGIN); ?></p></div>
    <?php }
    if (!function_exists("djs_video_post_facts")) { ?>
        <div class="notice notice-warning"><p><?php esc_html_e("Running time, channel and deadline of the videos come from the plugin DJS-Wallstreet-Pro Extensions, version 1.28.0 or newer. Without it, the library does not notice either when a video disappears.", DJS_POSTTYPE_PLUGIN); ?></p></div>
    <?php }
}
