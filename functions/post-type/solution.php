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

// "Fehler und Loesungen" als eigener Inhaltstyp: eine Fehlermeldung, ihre Ursache und der Weg zur
// Behebung. Jede Seite des Netzwerks pflegt ihre eigenen Eintraege; den gemeinsamen Katalog baut
// functions/solutions/catalog.php, die Angaben beschreibt functions/solutions/fields.php.

function djs_solution_slug(): string {
    return djs_tool_slug("solution_slug", "loesungen");
}

// Adresse der Uebersicht, auf Wunsch mit gewaehltem System.
function djs_solution_archive_url(string $system = ""): string {
    // Ein Plugin fuer Mehrsprachigkeit setzt hier die Adresse der aufgerufenen Sprache ein.
    $url = (string) apply_filters("djs_solution_archive_url", (string) get_post_type_archive_link(SOLUTION_POST_TYPE));
    return $system !== "" ? add_query_arg("system", $system, $url) : $url;
}

function djs_solution_register(): void {
    $slug = djs_solution_slug();

    register_post_type(SOLUTION_POST_TYPE, [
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
        "public" => true,
        "has_archive" => $slug,
        "show_in_rest" => true,
        "show_in_nav_menus" => true,
        "menu_position" => 20,
        "menu_icon" => "dashicons-sos",
        "supports" => ["title", "editor", "excerpt", "thumbnail", "author", "revisions", "comments"],
        // with_front = false: die Adressen bleiben /loesungen/<name>/, auch wenn die Permalink-Struktur
        // der Beitraege einen festen Vorsatz hat.
        "rewrite" => ["slug" => $slug, "with_front" => false],
    ]);

    register_taxonomy(SOLUTION_TAXONOMY, SOLUTION_POST_TYPE, [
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
        "public" => true,
        "hierarchical" => true,
        "show_in_rest" => true,
        "show_admin_column" => true,
        "show_in_nav_menus" => true,
        "rewrite" => ["slug" => djs_tool_slug("solution_system_slug", "loesungen-system"), "with_front" => false, "hierarchical" => true],
    ]);
}
add_action("init", "djs_solution_register");

// Aendert sich eine der Adressen, werden die Rewrite-Regeln einmal neu geschrieben und der Index mit
// den neuen Links gebaut.
function djs_solution_maybe_flush_rewrite(): void {
    $sum = md5(implode("|", [djs_solution_slug(), djs_tool_slug("solution_system_slug", "loesungen-system"), "v1"]));
    if (get_option("djs_solution_rewrite_sum") === $sum) {
        return;
    }
    update_option("djs_solution_rewrite_sum", $sum, true);
    flush_rewrite_rules(false);
    djs_solutions_index()->schedule();
}
add_action("init", "djs_solution_maybe_flush_rewrite", 99);

// Gibt es unter der Adresse schon eine Seite (/loesungen/ oder eine Unterseite), behaelt sie den
// Aufruf, solange es dort keinen Eintrag gibt - das Einspielen des Plugins aendert an ihr nichts.
add_filter("request", function (array $vars): array {
    if (is_admin() || ($vars["post_type"] ?? "") !== SOLUTION_POST_TYPE) {
        return $vars;
    }
    $name = (string) ($vars["name"] ?? ($vars[SOLUTION_POST_TYPE] ?? ""));
    $taken = $name !== "" ? (bool) get_page_by_path($name, OBJECT, SOLUTION_POST_TYPE) : (bool) djs_solutions_catalog();
    $path = djs_solution_slug() . ($name !== "" ? "/" . $name : "");
    return !$taken && get_page_by_path($path) ? ["pagename" => $path] : $vars;
});

// Eine Uebersicht ohne Eintraege gibt es nicht: 404 statt einer leeren Seite.
add_action("wp", function (): void {
    if (is_admin() || !is_post_type_archive(SOLUTION_POST_TYPE) || djs_solutions_catalog()) {
        return;
    }
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    nocache_headers();
});

// Uebersicht und Systeme gestaltet das Theme aus dem Katalog (add_theme_support("djs-solutions"));
// die Hauptabfrage braucht dann nur einen Eintrag. Andere Themes zeigen ihre gewohnte Liste.
add_action("pre_get_posts", function (WP_Query $query): void {
    if (is_admin() || !$query->is_main_query() || !current_theme_supports("djs-solutions")) {
        return;
    }
    if ($query->is_post_type_archive(SOLUTION_POST_TYPE) || $query->is_tax(SOLUTION_TAXONOMY)) {
        $query->set("posts_per_page", 1);
        $query->set("no_found_rows", true);
    }
});

// Kommentare sind hier Rueckfragen und Ergaenzungen - das automatische Schliessen nach x Tagen gilt nie.
add_filter("close_comments_for_post_types", static fn($types) => array_values(array_diff((array) $types, [SOLUTION_POST_TYPE])));

add_filter("comments_open", static function ($open, $post_id) {
    return !$open && get_post_type($post_id) === SOLUTION_POST_TYPE && djs_tool_setting("solution_comments_open", false) ? true : $open;
}, 20, 2);

add_filter("jetpack_sitemap_post_types", static function ($types) {
    $types = (array) $types;
    $types[] = SOLUTION_POST_TYPE;
    return array_values(array_unique($types));
});

// Ohne eigenen Textauszug: die kurze Loesung, sonst der Anfang des Fliesstexts (ohne Befehle und
// Tabellen). Meta-Beschreibung, Listen und geteilte Links bekommen so einen ganzen Satz.
add_filter("get_the_excerpt", function ($excerpt, $post = null) {
    $post = get_post($post);
    if (!$post instanceof WP_Post || $post->post_type !== SOLUTION_POST_TYPE || trim((string) $excerpt) !== "" || post_password_required($post)) {
        return $excerpt;
    }
    $fix = DJS_Solution_Text::unmark(djs_solution_get($post->ID, "fix"));
    return esc_html($fix !== "" ? $fix : djs_tool_summary($post, 155));
}, 9, 2);

// Die Suche von WordPress liest nur Titel, Auszug und Inhalt. Meldung, Fehlercode und Ursache stehen in
// Feldern - Eintraege werden deshalb auch darueber gefunden. Jedes Suchwort muss wie gewohnt irgendwo
// im Eintrag vorkommen.
function djs_solution_search_sql(string $search, array $terms): string {
    global $wpdb;
    $terms = array_values(array_filter($terms, static fn($term): bool => is_string($term) && $term !== ""));
    // "-wort" schliesst aus: dann bleibt es bei der Suche von WordPress
    if ($search === "" || !$terms || array_filter($terms, static fn(string $term): bool => str_starts_with($term, "-"))) {
        return $search;
    }
    $keys = array_map(static fn(string $key): string => DJS_SOLUTION_META_PREFIX . $key, array_merge(["code"], djs_solution_text_fields()));
    $in = implode(", ", array_fill(0, count($keys), "%s"));
    $parts = [];
    foreach ($terms as $term) {
        $like = "%" . $wpdb->esc_like($term) . "%";
        $parts[] = $wpdb->prepare(
            "({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_excerpt LIKE %s OR {$wpdb->posts}.post_content LIKE %s"
            . " OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} djs_solution_meta WHERE djs_solution_meta.post_id = {$wpdb->posts}.ID"
            . " AND djs_solution_meta.meta_key IN ($in) AND djs_solution_meta.meta_value LIKE %s))",
            ...array_merge([$like, $like, $like], $keys, [$like])
        );
    }
    $own = $wpdb->prepare("{$wpdb->posts}.post_type = %s AND {$wpdb->posts}.post_password = ''", SOLUTION_POST_TYPE);
    return " AND ((1=1 " . $search . ") OR (" . $own . " AND " . implode(" AND ", $parts) . "))";
}

add_filter("posts_search", static function ($search, WP_Query $query) {
    if (!$query->is_search() || !is_string($search)) {
        return $search;
    }
    $types = (array) $query->get("post_type");
    $wanted = in_array("any", $types, true) || in_array(SOLUTION_POST_TYPE, $types, true) || array_filter($types) === [];
    return $wanted ? djs_solution_search_sql($search, (array) ($query->query_vars["search_terms"] ?? [])) : $search;
}, 20, 2);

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
