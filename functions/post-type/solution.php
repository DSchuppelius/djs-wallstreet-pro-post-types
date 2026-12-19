<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : solution.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "entries/class-entry-type.php";

// "Fehler und Loesungen" als eigener Inhaltstyp: eine Fehlermeldung, ihre Ursache und der Weg zur
// Behebung. Jede Seite des Netzwerks pflegt ihre eigenen Eintraege; den gemeinsamen Katalog baut
// functions/solutions/catalog.php, die Angaben beschreibt functions/solutions/fields.php, das Verhalten
// (Adressen, Suche, Kommentare) DJS_Entry_Type.

function djs_solution_type(): DJS_Entry_Type {
    static $type = null;
    return $type ??= new DJS_Entry_Type([
        "type" => SOLUTION_POST_TYPE,
        "taxonomy" => SOLUTION_TAXONOMY,
        "slug" => ["solution_slug", "loesungen"],
        "area_slug" => ["solution_system_slug", "loesungen-system"],
        "feature" => "djs-solutions",
        "sum" => "djs_solution_rewrite_sum",
        "comments" => "solution_comments_open",
        "index" => "djs_solutions_index",
        "catalog" => "djs_solutions_catalog",
        // Meldung, Fehlercode und Ursache stehen in Feldern
        "search" => "djs_solution_search_keys",
    ]);
}

function djs_solution_search_keys(): array {
    return array_map(static fn(string $key): string => DJS_SOLUTION_META_PREFIX . $key, array_merge(["code"], djs_solution_text_fields()));
}

function djs_solution_slug(): string {
    return djs_solution_type()->slug();
}

// Adresse der Uebersicht, auf Wunsch mit gewaehltem System. Ein Plugin fuer Mehrsprachigkeit setzt darin die
// Adresse der aufgerufenen Sprache ein.
function djs_solution_archive_url(string $system = ""): string {
    return djs_solution_type()->archive_url("djs_solution_archive_url", "system", $system);
}

function djs_solution_register(): void {
    djs_solution_type()->register([
        "labels" => [
            "name" => esc_html__("Errors & Solutions", DJS_POSTTYPE_PLUGIN),
            "singular_name" => esc_html__("Error & Solution", DJS_POSTTYPE_PLUGIN),
            "menu_name" => esc_html__("Errors & Solutions", DJS_POSTTYPE_PLUGIN),
            "add_new" => esc_html__("Add New", DJS_POSTTYPE_PLUGIN),
            "add_new_item" => esc_html__("Add New Entry", DJS_POSTTYPE_PLUGIN),
            "edit_item" => esc_html__("Edit Entry", DJS_POSTTYPE_PLUGIN),
            "new_item" => esc_html__("New Entry", DJS_POSTTYPE_PLUGIN),
            "all_items" => esc_html__("All Entries", DJS_POSTTYPE_PLUGIN),
            "view_item" => esc_html__("View Entry", DJS_POSTTYPE_PLUGIN),
            "search_items" => esc_html__("Search Entries", DJS_POSTTYPE_PLUGIN),
            "not_found" => esc_html__("No entries found", DJS_POSTTYPE_PLUGIN),
            "not_found_in_trash" => esc_html__("No entries found in Trash", DJS_POSTTYPE_PLUGIN),
            "archives" => esc_html__("Errors & Solutions", DJS_POSTTYPE_PLUGIN),
        ],
        "menu_icon" => "dashicons-sos",
    ], [
        "labels" => [
            "name" => esc_html__("Systems", DJS_POSTTYPE_PLUGIN),
            "singular_name" => esc_html__("System", DJS_POSTTYPE_PLUGIN),
            "menu_name" => esc_html__("Systems", DJS_POSTTYPE_PLUGIN),
            "all_items" => esc_html__("All Systems", DJS_POSTTYPE_PLUGIN),
            "edit_item" => esc_html__("Edit System", DJS_POSTTYPE_PLUGIN),
            "add_new_item" => esc_html__("Add New System", DJS_POSTTYPE_PLUGIN),
            "parent_item" => esc_html__("Parent System", DJS_POSTTYPE_PLUGIN),
            "search_items" => esc_html__("Search Systems", DJS_POSTTYPE_PLUGIN),
        ],
    ]);
}
add_action("init", "djs_solution_register");
djs_solution_type()->hooks();

// Ohne eigenen Textauszug: die kurze Loesung, sonst der Anfang des Fliesstexts (ohne Befehle und
// Tabellen). Meta-Beschreibung, Listen und geteilte Links bekommen so einen ganzen Satz.
add_filter("get_the_excerpt", function ($excerpt, $post = null) {
    $post = get_post($post);
    if (!$post instanceof WP_Post || $post->post_type !== SOLUTION_POST_TYPE || trim((string) $excerpt) !== "" || post_password_required($post)) {
        return $excerpt;
    }
    return esc_html(djs_solution_summary($post, 155));
}, 9, 2);

// Strukturierte Daten der Einzelseite. Die der Uebersicht gibt das Theme dort aus, wo es sie rendert.
add_action("wp_head", function (): void {
    $post = get_queried_object();
    if (is_singular(SOLUTION_POST_TYPE) && $post instanceof WP_Post) {
        echo djs_tool_json_ld_tag(djs_solution_schema($post));
    }
});

function djs_solution_schema(WP_Post $post): array {
    $fields = djs_solutions_public_fields($post);
    $code = djs_solution_codes($fields["code"])[0] ?? "";
    $message = DJS_Solution_Text::unmark($fields["message"]);
    $hub = djs_solutions_hub();
    $path = djs_tools_area_path($post->ID, SOLUTION_TAXONOMY);
    $system = $path ? (string) end($path)["name"] : "";
    $author = trim((string) get_the_author_meta("display_name", (int) $post->post_author));
    // Hinter einem Passwort bleibt auch die Quelle verborgen - ihre Adresse nennt oft schon den Fehler.
    $protected = djs_tool_is_protected($post);
    $origin = $protected ? ["kind" => "", "url" => ""] : djs_solution_origin($post->ID);
    $data = [
        "@context" => "https://schema.org",
        "@type" => "TechArticle",
        "headline" => djs_tool_plain_text(get_the_title($post)),
        "url" => get_permalink($post),
        "mainEntityOfPage" => get_permalink($post),
        "description" => $fields["text"],
        "inLanguage" => get_bloginfo("language"),
        "datePublished" => get_post_time("c", true, $post),
        "dateModified" => get_post_modified_time("c", true, $post),
        "isAccessibleForFree" => !$protected,
        "isPartOf" => [
            "@type" => "CollectionPage",
            "name" => $hub["title"] ?? (string) djs_tool_setting("solution_archive_title", ""),
            "url" => $hub["url"] ?? djs_solution_archive_url(),
        ],
    ];
    $keywords = array_filter(array_merge(djs_solution_codes($fields["code"]), [$system, $fields["service"]]));
    $image = (string) get_the_post_thumbnail_url($post, "large");
    $data += array_filter([
        // Worum es geht: der Fehler mit Code und Wortlaut
        "about" => $code . $message !== "" ? array_filter(["@type" => "Thing", "name" => $code, "description" => $message]) : null,
        "keywords" => implode(", ", array_unique($keywords)),
        "author" => $author !== "" ? ["@type" => "Person", "name" => $author, "url" => home_url("/")] : null,
        // Nach einer Quelle zusammengefasst: Suchmaschinen erfahren, worauf der Eintrag beruht
        "isBasedOn" => $origin["kind"] === "source" ? $origin["url"] : "",
        "image" => $image,
    ]);
    return array_filter($data, static fn($value): bool => $value !== "" && $value !== null);
}
