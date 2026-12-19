<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : guide.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "entries/class-entry-type.php";

// "Ratgeber" als eigener Inhaltstyp: eine Anleitung in Schritten zum Abhaken. Jede Seite des Netzwerks
// pflegt ihre eigenen; den gemeinsamen Katalog baut functions/guides/catalog.php, die Schritte liest
// DJS_Guide_Text aus dem Inhalt, das Verhalten (Adressen, Suche, Kommentare) beschreibt DJS_Entry_Type.

function djs_guide_type(): DJS_Entry_Type {
    static $type = null;
    return $type ??= new DJS_Entry_Type([
        "type" => GUIDE_POST_TYPE,
        "taxonomy" => GUIDE_TAXONOMY,
        "slug" => ["guide_slug", "ratgeber"],
        "area_slug" => ["guide_area_slug", "ratgeber-bereich"],
        "feature" => "djs-guides",
        "sum" => "djs_guide_rewrite_sum",
        "comments" => "guide_comments_open",
        "index" => "djs_guides_index",
        "catalog" => "djs_guides_catalog",
        "search" => static fn(): array => [DJS_GUIDE_META_PREFIX . "keywords"],
    ]);
}

function djs_guide_slug(): string {
    return djs_guide_type()->slug();
}

// Adresse der Uebersicht, auf Wunsch mit gewaehltem Bereich. Ein Plugin fuer Mehrsprachigkeit setzt darin die
// Adresse der aufgerufenen Sprache ein.
function djs_guide_archive_url(string $area = ""): string {
    return djs_guide_type()->archive_url("djs_guide_archive_url", "area", $area);
}

function djs_guide_register(): void {
    djs_guide_type()->register([
        "labels" => [
            "name" => esc_html__("Guides", DJS_POSTTYPE_PLUGIN),
            "singular_name" => esc_html__("Guide", DJS_POSTTYPE_PLUGIN),
            "menu_name" => esc_html__("Guides", DJS_POSTTYPE_PLUGIN),
            "add_new" => esc_html__("Add New", DJS_POSTTYPE_PLUGIN),
            "add_new_item" => esc_html__("Add New Guide", DJS_POSTTYPE_PLUGIN),
            "edit_item" => esc_html__("Edit Guide", DJS_POSTTYPE_PLUGIN),
            "new_item" => esc_html__("New Guide", DJS_POSTTYPE_PLUGIN),
            "all_items" => esc_html__("All Guides", DJS_POSTTYPE_PLUGIN),
            "view_item" => esc_html__("View Guide", DJS_POSTTYPE_PLUGIN),
            "search_items" => esc_html__("Search Guides", DJS_POSTTYPE_PLUGIN),
            "not_found" => esc_html__("No guides found", DJS_POSTTYPE_PLUGIN),
            "not_found_in_trash" => esc_html__("No guides found in Trash", DJS_POSTTYPE_PLUGIN),
            "archives" => esc_html__("Guides", DJS_POSTTYPE_PLUGIN),
        ],
        "menu_icon" => "dashicons-editor-ol",
    ], [
        "labels" => [
            "name" => esc_html__("Areas", DJS_POSTTYPE_PLUGIN),
            "singular_name" => esc_html__("Area", DJS_POSTTYPE_PLUGIN),
            "menu_name" => esc_html__("Areas", DJS_POSTTYPE_PLUGIN),
            "all_items" => esc_html__("All Areas", DJS_POSTTYPE_PLUGIN),
            "edit_item" => esc_html__("Edit Area", DJS_POSTTYPE_PLUGIN),
            "add_new_item" => esc_html__("Add New Area", DJS_POSTTYPE_PLUGIN),
            "parent_item" => esc_html__("Parent Area", DJS_POSTTYPE_PLUGIN),
            "search_items" => esc_html__("Search Areas", DJS_POSTTYPE_PLUGIN),
        ],
    ]);
}
add_action("init", "djs_guide_register");
djs_guide_type()->hooks();

// Ohne eigenen Textauszug: der Anfang des Fliesstexts in ganzen Saetzen, ohne Befehle und Tabellen.
add_filter("get_the_excerpt", function ($excerpt, $post = null) {
    $post = get_post($post);
    if (!$post instanceof WP_Post || $post->post_type !== GUIDE_POST_TYPE || trim((string) $excerpt) !== "" || post_password_required($post)) {
        return $excerpt;
    }
    return esc_html(djs_guide_summary($post, 155));
}, 9, 2);

// Strukturierte Daten der Einzelseite. Ein Theme, das Ratgeber gestaltet, gibt sie dort aus, wo es die Schritte
// hat - in der aufgerufenen Sprache. Sonst kommen sie von hier, mit den Schritten aus dem gespeicherten Text.
add_action("wp_head", function (): void {
    $post = get_queried_object();
    if (is_singular(GUIDE_POST_TYPE) && $post instanceof WP_Post && !current_theme_supports("djs-guides")) {
        echo djs_tool_json_ld_tag(djs_guide_schema($post, djs_tool_is_protected($post) ? [] : djs_guide_read($post)));
    }
});

// $guide: das Ergebnis von djs_guide_read(); leer hinter einem Passwort.
function djs_guide_schema(WP_Post $post, array $guide): array {
    $hub = djs_guides_hub();
    $url = (string) get_permalink($post);
    $steps = [];
    $tools = [];
    foreach ($guide["steps"] ?? [] as $n => $step) {
        $anchor = $url . "#" . djs_guide_step_id($n);
        $steps[] = ["@type" => "HowToStep", "position" => $n + 1, "name" => $step["name"], "url" => $anchor,
            "text" => DJS_Guide_Text::shorten(DJS_Guide_Text::plain($step["html"]), 500) ?: $step["name"]];
        foreach ($step["tools"] as $tool) {
            $tools[(string) $tool["url"]] = ["@type" => "HowToTool", "name" => djs_tool_plain_text((string) $tool["title"]), "url" => (string) $tool["url"]];
        }
    }
    $needs = isset($guide["needs"]["html"]) ? DJS_Guide_Text::items($guide["needs"]["html"]) : [];
    $minutes = $guide ? (int) djs_guide_get($post->ID, "duration") : 0;
    $author = trim((string) get_the_author_meta("display_name", (int) $post->post_author));
    $data = [
        "@context" => "https://schema.org",
        // Ohne Schritte ist es ein Artikel
        "@type" => $steps ? "HowTo" : "Article",
        ($steps ? "name" : "headline") => djs_tool_plain_text(get_the_title($post)),
        "url" => $url,
        "mainEntityOfPage" => $url,
        "description" => $guide ? djs_guide_summary($post, 200) : "",
        "inLanguage" => get_bloginfo("language"),
        "datePublished" => get_post_time("c", true, $post),
        "dateModified" => get_post_modified_time("c", true, $post),
        "isAccessibleForFree" => !djs_tool_is_protected($post),
        "isPartOf" => [
            "@type" => "CollectionPage",
            "name" => $hub["title"] ?? (string) djs_tool_setting("guide_archive_title", ""),
            "url" => $hub["url"] ?? djs_guide_archive_url(),
        ],
        "totalTime" => $minutes > 0 ? "PT" . $minutes . "M" : "",
        "supply" => $steps ? array_map(static fn(string $name): array => ["@type" => "HowToSupply", "name" => $name], $needs) : [],
        "tool" => array_values($tools),
        "step" => $steps,
        "author" => $author !== "" ? ["@type" => "Person", "name" => $author, "url" => home_url("/")] : "",
        "image" => (string) get_the_post_thumbnail_url($post, "large"),
    ];
    return array_filter($data, static fn($value): bool => $value !== "" && $value !== []);
}

// Anker eines Schritts in der Seite; $n zaehlt ab 0.
function djs_guide_step_id(int $n): string {
    return "step-" . ($n + 1);
}
