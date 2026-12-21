<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : media.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "entries/class-entry-type.php";

// "Mediathek" als eigener Inhaltstyp: vorgestellte Videos (ZDF, 3sat, ARTE, ARD, YouTube, Facebook oder eigene) und
// Tonaufnahmen. Jede Seite des Netzwerks pflegt ihre eigenen; den gemeinsamen Katalog baut
// functions/media/catalog.php, was ein Eintrag traegt, liest functions/media/fields.php aus seinem Inhalt. Laufzeit,
// Sender und Frist eines Videos kennt DJS-Wallstreet-Pro Extensions (ab 1.28.0).

function djs_media_type(): DJS_Entry_Type {
    static $type = null;
    return $type ??= new DJS_Entry_Type([
        "type" => MEDIA_POST_TYPE,
        "taxonomy" => MEDIA_TAXONOMY,
        "slug" => ["media_slug", "mediathek"],
        "area_slug" => ["media_topic_slug", "mediathek-thema"],
        "feature" => "djs-media",
        "sum" => "djs_media_rewrite_sum",
        "comments" => "media_comments_open",
        "index" => "djs_media_index",
        "catalog" => "djs_media_catalog",
        "search" => static fn(): array => [DJS_MEDIA_META_PREFIX . "keywords", DJS_MEDIA_META_PREFIX . "source"],
        "rules" => static fn(): string => implode("|", array_map("djs_media_section_slug", array_keys(djs_media_sections()))),
    ]);
}

function djs_media_slug(): string {
    return djs_media_type()->slug();
}

// Adresse der Uebersicht, auf Wunsch mit gewaehltem Thema. Ein Plugin fuer Mehrsprachigkeit setzt darin die
// Adresse der aufgerufenen Sprache ein.
function djs_media_archive_url(string $topic = ""): string {
    return djs_media_type()->archive_url("djs_media_archive_url", "area", $topic);
}

/* -------------------------------------------------------------------------
 *  Seiten der Arten: /mediathek/filmtipps/, /mediathek/musik/ ... (functions/media/sections.php)
 * ---------------------------------------------------------------------- */

// Parameter der Hauptabfrage: die Art der Unterseite ("films", "own", "music", "sounds")
const DJS_MEDIA_PAGE_VAR = "djs_media_page";

function djs_media_sounds_slug(): string {
    return djs_media_section_slug("sounds");
}

function djs_media_sounds_url(): string {
    return djs_media_section_url("sounds");
}

function djs_media_is_sounds_page(): bool {
    return djs_media_page_section() === "sounds";
}

add_filter("query_vars", static fn(array $vars): array => array_merge($vars, [DJS_MEDIA_PAGE_VAR]));

// Die Adressen sind vergeben: Ein Eintrag mit einem dieser Kurznamen waere nicht erreichbar.
add_filter("wp_unique_post_slug_is_bad_flat_slug", static fn($bad, $slug, $post_type) => $post_type === MEDIA_POST_TYPE && in_array($slug, array_filter(array_map("djs_media_section_slug", array_keys(djs_media_sections()))), true) ? true : $bad, 10, 3);

// Eine Art ohne Eintraege hat keine Seite (404). Zeigt die Uebersicht keine Sendungen, gibt es aber andere Arten,
// fuehrt sie zur ersten davon - etwa auf einer Seite, die nur die Musik einer anderen Seite des Netzwerks mitzeigt.
add_action("wp", function (): void {
    $section = djs_media_page_section();
    if (is_admin() || $section === "" || is_tax(MEDIA_TAXONOMY)) {
        return;
    }
    $counts = djs_media_section_counts();
    if ($counts[$section] > 0) {
        return;
    }
    // Die Uebersicht selbst: Mit Parametern (Thema, Ansicht) zeigt das Theme, was sie verlangen; ganz ohne Eintraege
    // antwortet sie mit 404 (DJS_Entry_Type::no_empty_overview).
    if ($section === "shows") {
        $first = array_key_first(array_filter($counts));
        if ($first !== null && !djs_media_request_has_args()) {
            wp_safe_redirect(djs_media_section_url($first), 302);
            exit;
        }
        return;
    }
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    nocache_headers();
});

// Hat die Anfrage Parameter (Ansicht, Thema, Seite)? Dann zeigt die Uebersicht, was sie verlangt.
function djs_media_request_has_args(): bool {
    return (string) wp_parse_url((string) ($_SERVER["REQUEST_URI"] ?? ""), PHP_URL_QUERY) !== "";
}

/* -------------------------------------------------------------------------
 *  Anmeldung
 * ---------------------------------------------------------------------- */

function djs_media_register(): void {
    foreach (array_keys(djs_media_sections()) as $section) {
        $slug = djs_media_section_slug($section);
        if ($slug !== "") {
            add_rewrite_rule("^" . preg_quote(djs_media_slug(), "~") . "/" . preg_quote($slug, "~") . "/?$", "index.php?post_type=" . MEDIA_POST_TYPE . "&" . DJS_MEDIA_PAGE_VAR . "=" . $section, "top");
        }
    }
    djs_media_type()->register([
        "labels" => [
            "name" => esc_html__("Media Library", DJS_POSTTYPE_PLUGIN),
            "singular_name" => esc_html__("Video or recording", DJS_POSTTYPE_PLUGIN),
            "menu_name" => esc_html__("Media Library", DJS_POSTTYPE_PLUGIN),
            "add_new" => esc_html__("Add New", DJS_POSTTYPE_PLUGIN),
            "add_new_item" => esc_html__("Add New Entry", DJS_POSTTYPE_PLUGIN),
            "edit_item" => esc_html__("Edit Entry", DJS_POSTTYPE_PLUGIN),
            "new_item" => esc_html__("New Entry", DJS_POSTTYPE_PLUGIN),
            "all_items" => esc_html__("All Entries", DJS_POSTTYPE_PLUGIN),
            "view_item" => esc_html__("View Entry", DJS_POSTTYPE_PLUGIN),
            "search_items" => esc_html__("Search Entries", DJS_POSTTYPE_PLUGIN),
            "not_found" => esc_html__("No entries found", DJS_POSTTYPE_PLUGIN),
            "not_found_in_trash" => esc_html__("No entries found in Trash", DJS_POSTTYPE_PLUGIN),
            "archives" => esc_html__("Media Library", DJS_POSTTYPE_PLUGIN),
        ],
        "menu_icon" => "dashicons-format-video",
    ], [
        "labels" => [
            "name" => esc_html__("Topics", DJS_POSTTYPE_PLUGIN),
            "singular_name" => esc_html__("Topic", DJS_POSTTYPE_PLUGIN),
            "menu_name" => esc_html__("Topics", DJS_POSTTYPE_PLUGIN),
            "all_items" => esc_html__("All Topics", DJS_POSTTYPE_PLUGIN),
            "edit_item" => esc_html__("Edit Topic", DJS_POSTTYPE_PLUGIN),
            "add_new_item" => esc_html__("Add New Topic", DJS_POSTTYPE_PLUGIN),
            "parent_item" => esc_html__("Parent Topic", DJS_POSTTYPE_PLUGIN),
            "search_items" => esc_html__("Search Topics", DJS_POSTTYPE_PLUGIN),
        ],
    ]);
}
add_action("init", "djs_media_register");
djs_media_type()->hooks();

// Ohne eigenen Textauszug: der Anfang des Fliesstexts, sonst der Kurztext des Anbieters.
add_filter("get_the_excerpt", function ($excerpt, $post = null) {
    $post = get_post($post);
    if (!$post instanceof WP_Post || $post->post_type !== MEDIA_POST_TYPE || trim((string) $excerpt) !== "" || post_password_required($post)) {
        return $excerpt;
    }
    return esc_html(djs_media_summary($post));
}, 9, 2);

// Strukturierte Daten der Einzelseite. VideoObject nur mit eigenem Beitragsbild: Suchmaschinen verlangen dort ein
// Bild, und das des Anbieters zeigt die Seite nicht.
add_action("wp_head", function (): void {
    $post = get_queried_object();
    if (is_singular(MEDIA_POST_TYPE) && $post instanceof WP_Post) {
        echo djs_tool_json_ld_tag(djs_media_schema($post));
    }
});

function djs_media_schema(WP_Post $post): array {
    $hub = djs_media_hub();
    $url = (string) get_permalink($post);
    $open = !djs_tool_is_protected($post);
    $facts = $open ? djs_media_facts($post) : [];
    $sound = ($facts["kind"] ?? "") === "sound" && $facts["file"] !== "";
    $image = (string) get_the_post_thumbnail_url($post, "large");
    $video = ($facts["kind"] ?? "") === "video" && !in_array($facts["state"], ["gone", "none"], true) && $image !== "";
    $author = trim((string) get_the_author_meta("display_name", (int) $post->post_author));
    $title = djs_tool_plain_text(get_the_title($post));
    $seconds = (int) ($facts["seconds"] ?? 0);
    $data = [
        "@context" => "https://schema.org",
        "@type" => $sound ? "AudioObject" : ($video ? "VideoObject" : "Article"),
        ($sound || $video ? "name" : "headline") => $title,
        "url" => $url,
        "mainEntityOfPage" => $url,
        "description" => $open ? djs_media_summary($post) : "",
        "inLanguage" => get_bloginfo("language"),
        "datePublished" => get_post_time("c", true, $post),
        "dateModified" => get_post_modified_time("c", true, $post),
        "isAccessibleForFree" => $open,
        "isPartOf" => [
            "@type" => "CollectionPage",
            "name" => $hub["title"] ?? (string) djs_tool_setting("media_archive_title", ""),
            "url" => $hub["url"] ?? djs_media_archive_url(),
        ],
        "author" => $author !== "" ? ["@type" => "Person", "name" => $author, "url" => home_url("/")] : "",
        "image" => $image,
    ];
    if ($sound || $video) {
        $data += [
            "uploadDate" => get_post_time("c", true, $post),
            "duration" => $seconds > 0 ? "PT" . intdiv($seconds, 60) . "M" . $seconds % 60 . "S" : "",
            "thumbnailUrl" => $video ? $image : "",
            "contentUrl" => $facts["file"],
            "expires" => $facts["until"],
            "sameAs" => $facts["link"],
        ];
    }
    return array_filter($data, static fn($value): bool => $value !== "" && $value !== []);
}
