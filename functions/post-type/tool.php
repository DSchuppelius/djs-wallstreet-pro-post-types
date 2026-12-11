<?php
/*
 * Created on   : Sat Nov 28 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : tool.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Rechner und Nachschlagetabellen ("Toolbox" / "Databox") als eigener Inhaltstyp.
// Jede Seite des Netzwerks pflegt ihre eigenen Eintraege; den seitenuebergreifenden
// Katalog baut functions/tools/catalog.php.

const DJS_TOOL_KIND_TOOL = "rechner";
const DJS_TOOL_KIND_DATA = "tabelle";
const DJS_TOOL_KIND_VAR = "djs_tool_kind";

function djs_tool_setting(string $key, $fallback = "") {
    $value = PostTypes_Plugin_Setup::instance()->get($key);
    return $value === null || $value === "" ? $fallback : $value;
}

function djs_tool_slug(string $key, string $fallback): string {
    $slug = sanitize_title((string) djs_tool_setting($key, $fallback));
    return $slug !== "" ? $slug : $fallback;
}

function djs_tool_kinds(): array {
    return [
        DJS_TOOL_KIND_TOOL => __("Calculator", DJS_POSTTYPE_PLUGIN),
        DJS_TOOL_KIND_DATA => __("Table", DJS_POSTTYPE_PLUGIN),
    ];
}

function djs_tool_kind(int $post_id): string {
    $kind = (string) get_post_meta($post_id, "_djs_tool_kind", true);
    return $kind === DJS_TOOL_KIND_DATA ? DJS_TOOL_KIND_DATA : DJS_TOOL_KIND_TOOL;
}

// Adresse der Uebersicht: Toolbox oder (mit $kind = tabelle) Databox.
function djs_tool_archive_url(string $kind = "", string $area = ""): string {
    $url = $kind === DJS_TOOL_KIND_DATA
        ? home_url(user_trailingslashit(djs_tool_slug("tool_data_slug", "datenbox")))
        : (string) get_post_type_archive_link(TOOL_POST_TYPE);
    // Ein Plugin fuer Mehrsprachigkeit setzt hier die Adresse der aufgerufenen Sprache ein.
    $url = (string) apply_filters("djs_tool_archive_url", $url, $kind === DJS_TOOL_KIND_DATA ? DJS_TOOL_KIND_DATA : DJS_TOOL_KIND_TOOL);
    return $area !== "" ? add_query_arg("tab", $area, $url) : $url;
}

function djs_tool_register(): void {
    $slug = djs_tool_slug("tool_slug", "toolbox");
    $area_slug = djs_tool_slug("tool_area_slug", "toolbox-bereich");
    $data_slug = djs_tool_slug("tool_data_slug", "datenbox");

    register_post_type(TOOL_POST_TYPE, [
        "labels" => [
            "name" => esc_html__("Tools", DJS_POSTTYPE_PLUGIN),
            "singular_name" => esc_html__("Tool", DJS_POSTTYPE_PLUGIN),
            "menu_name" => esc_html__("Toolbox", DJS_POSTTYPE_PLUGIN),
            "add_new" => esc_html__("Add New", DJS_POSTTYPE_PLUGIN),
            "add_new_item" => esc_html__("Add New Tool", DJS_POSTTYPE_PLUGIN),
            "edit_item" => esc_html__("Edit Tool", DJS_POSTTYPE_PLUGIN),
            "new_item" => esc_html__("New Tool", DJS_POSTTYPE_PLUGIN),
            "all_items" => esc_html__("All Tools", DJS_POSTTYPE_PLUGIN),
            "view_item" => esc_html__("View Tool", DJS_POSTTYPE_PLUGIN),
            "search_items" => esc_html__("Search Tools", DJS_POSTTYPE_PLUGIN),
            "not_found" => esc_html__("No Tools found", DJS_POSTTYPE_PLUGIN),
            "not_found_in_trash" => esc_html__("No Tools found in Trash", DJS_POSTTYPE_PLUGIN),
            "archives" => esc_html__("Toolbox", DJS_POSTTYPE_PLUGIN),
        ],
        "public" => true,
        "has_archive" => $slug,
        "show_in_rest" => true,
        "show_in_nav_menus" => true,
        "menu_position" => 20,
        "menu_icon" => "dashicons-calculator",
        "supports" => ["title", "editor", "excerpt", "thumbnail", "revisions", "page-attributes", "comments"],
        // with_front = false: die Adressen sollen /toolbox/<name>/ bleiben, auch wenn die
        // Permalink-Struktur der Beitraege einen festen Vorsatz hat.
        "rewrite" => ["slug" => $slug, "with_front" => false],
    ]);

    register_taxonomy(TOOL_TAXONOMY, TOOL_POST_TYPE, [
        "labels" => [
            "name" => esc_html__("Tool Areas", DJS_POSTTYPE_PLUGIN),
            "singular_name" => esc_html__("Tool Area", DJS_POSTTYPE_PLUGIN),
            "menu_name" => esc_html__("Areas", DJS_POSTTYPE_PLUGIN),
            "all_items" => esc_html__("All Areas", DJS_POSTTYPE_PLUGIN),
            "edit_item" => esc_html__("Edit Area", DJS_POSTTYPE_PLUGIN),
            "add_new_item" => esc_html__("Add New Area", DJS_POSTTYPE_PLUGIN),
            "parent_item" => esc_html__("Parent Area", DJS_POSTTYPE_PLUGIN),
            "search_items" => esc_html__("Search Areas", DJS_POSTTYPE_PLUGIN),
        ],
        "public" => true,
        "hierarchical" => true,
        "show_in_rest" => true,
        "show_admin_column" => true,
        "show_in_nav_menus" => true,
        "rewrite" => ["slug" => $area_slug, "with_front" => false, "hierarchical" => true],
    ]);

    add_rewrite_rule(
        "^" . preg_quote($data_slug, "/") . "/?$",
        "index.php?post_type=" . TOOL_POST_TYPE . "&" . DJS_TOOL_KIND_VAR . "=" . DJS_TOOL_KIND_DATA,
        "top"
    );
}
add_action("init", "djs_tool_register");

// Aendert sich einer der drei Slugs, werden die Rewrite-Regeln einmal neu geschrieben.
// Das manuelle Speichern der Permalinks entfaellt damit fuer diesen Typ.
function djs_tool_maybe_flush_rewrite(): void {
    $sum = md5(implode("|", [
        djs_tool_slug("tool_slug", "toolbox"),
        djs_tool_slug("tool_area_slug", "toolbox-bereich"),
        djs_tool_slug("tool_data_slug", "datenbox"),
        "v1",
    ]));
    if (get_option("djs_tool_rewrite_sum") === $sum) {
        return;
    }
    update_option("djs_tool_rewrite_sum", $sum, true);
    flush_rewrite_rules(false);
    if (function_exists("djs_tools_schedule_rebuild")) {
        djs_tools_schedule_rebuild();
    }
}
add_action("init", "djs_tool_maybe_flush_rewrite", 99);

add_filter("query_vars", function (array $vars): array {
    $vars[] = DJS_TOOL_KIND_VAR;
    return $vars;
});

// Solange eine Seite noch nicht umgezogen ist, liegen ihre Rechner als normale
// Unterseiten unter /toolbox/<name>/ - genau dort, wo jetzt die Regeln des neuen
// Typs greifen. Gibt es zu einer Adresse (noch) kein Tool, aber eine Seite, bekommt
// die Seite den Aufruf. So aendert das Einspielen des Plugins nichts, bevor umgezogen ist.
function djs_tool_request_fallback(array $vars): array {
    if (is_admin() || ($vars["post_type"] ?? "") !== TOOL_POST_TYPE) {
        return $vars;
    }

    $name = (string) ($vars["name"] ?? ($vars[TOOL_POST_TYPE] ?? ""));
    if ($name !== "") {
        if (get_page_by_path($name, OBJECT, TOOL_POST_TYPE)) {
            return $vars;
        }
        $path = djs_tool_slug("tool_slug", "toolbox") . "/" . $name;
        return get_page_by_path($path) ? ["pagename" => $path] : $vars;
    }

    if (function_exists("djs_tools_site_has_tools") && djs_tools_site_has_tools()) {
        return $vars;
    }
    $path = isset($vars[DJS_TOOL_KIND_VAR])
        ? djs_tool_slug("tool_data_slug", "datenbox")
        : djs_tool_slug("tool_slug", "toolbox");
    return get_page_by_path($path) ? ["pagename" => $path] : $vars;
}
add_filter("request", "djs_tool_request_fallback");

// Eine Uebersicht ohne Eintraege gibt es nicht: Hat der Katalog dieser Seite keine Rechner
// (bzw. keine Tabellen), antwortet /toolbox/ (bzw. /datenbox/) mit 404 statt mit einer
// leeren Seite - wie vor Einfuehrung des Inhaltstyps.
add_action("wp", function (): void {
    if (is_admin() || !is_post_type_archive(TOOL_POST_TYPE) || !function_exists("djs_tools_catalog")) {
        return;
    }
    $kind = get_query_var(DJS_TOOL_KIND_VAR) === DJS_TOOL_KIND_DATA ? DJS_TOOL_KIND_DATA : DJS_TOOL_KIND_TOOL;
    if (djs_tools_of_kind(djs_tools_catalog(), $kind)) {
        return;
    }
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    nocache_headers();
});

// Die Uebersicht rendert aus dem Katalog, nicht aus der Hauptabfrage.
add_action("pre_get_posts", function (WP_Query $query): void {
    if (is_admin() || !$query->is_main_query()) {
        return;
    }
    if ($query->is_post_type_archive(TOOL_POST_TYPE) || $query->is_tax(TOOL_TAXONOMY)) {
        $query->set("posts_per_page", 1);
        $query->set("no_found_rows", true);
    }
});

// Eintraege mit externer Adresse zeigen ueberall direkt dorthin - bei einem Tool des Netzwerks in
// der aufgerufenen Sprache, wenn es diese Fassung gibt.
add_filter("post_type_link", function (string $url, WP_Post $post): string {
    if ($post->post_type !== TOOL_POST_TYPE) {
        return $url;
    }
    $external = (string) get_post_meta($post->ID, "_djs_tool_external_url", true);
    return $external !== "" ? djs_tools_language_url($external) : $url;
}, 10, 2);

add_action("template_redirect", function (): void {
    if (!is_singular(TOOL_POST_TYPE)) {
        return;
    }
    $external = (string) get_post_meta(get_queried_object_id(), "_djs_tool_external_url", true);
    if ($external !== "") {
        // In einer weiteren Sprache nur vorlaeufig: Das Ziel aendert sich, sobald es dort uebersetzt ist.
        wp_redirect(esc_url_raw(djs_tools_language_url($external)), djs_tools_language() === "" ? 301 : 302, "DJS-Wallstreet-Pro");
        exit;
    }
});

// Kommentare: Tools sind oft alt (viele waren schon Jahre vorher Seiten). Das automatische
// Schliessen nach x Tagen gilt fuer sie nie; mit der Einstellung "Kommentare bei allen Tools
// oeffnen" sind sie auch dann offen, wenn sie am einzelnen Tool geschlossen sind.
add_filter("close_comments_for_post_types", function ($types) {
    return array_values(array_diff((array) $types, [TOOL_POST_TYPE]));
});

function djs_tool_comments_forced_open($open, $post_id) {
    if (!$open && get_post_type($post_id) === TOOL_POST_TYPE && djs_tool_setting("tool_comments_open", false)) {
        return true;
    }
    return $open;
}
add_filter("comments_open", "djs_tool_comments_forced_open", 20, 2);
add_filter("pings_open", static fn($open, $post_id) => get_post_type($post_id) === TOOL_POST_TYPE ? false : $open, 20, 2);

add_filter("jetpack_sitemap_post_types", function ($types) {
    $types = (array) $types;
    $types[] = TOOL_POST_TYPE;
    return array_values(array_unique($types));
});

// Strukturierte Daten fuer die Einzelseite. Die Uebersicht (ItemList) gibt das Theme dort aus,
// wo es sie rendert - auch auf Seiten mit einem der Templates "Tools: ...".
add_action("wp_head", function (): void {
    if (!is_singular(TOOL_POST_TYPE)) {
        return;
    }
    $post = get_queried_object();
    if (!$post instanceof WP_Post) {
        return;
    }
    $kind = djs_tool_kind($post->ID);
    $is_data = $kind === DJS_TOOL_KIND_DATA;
    // Reiner Text: get_the_title/get_the_excerpt liefern HTML-Kuerzel (&ouml;, [&hellip;]), die in JSON nichts zu suchen haben
    $plain = static fn(string $text): string => trim(html_entity_decode(wp_strip_all_tags($text, true), ENT_QUOTES | ENT_HTML5, "UTF-8"));
    // Kurztext, sonst der Anfang des Fliesstexts in ganzen Saetzen (ohne Formularbeschriftungen).
    // Passwortgeschuetzt: weder Kurztext noch Suchbegriffe - die Angaben stehen auch ohne Passwort im Kopf.
    $public = djs_tool_public_fields($post, 300);
    $text = $public["text"];
    $terms = $public["keywords"];
    // In einer weiteren Sprache Kurztext und Suchbegriffe aus ihrer Fassung (Sprachfelder des Index, wie im
    // Katalog). Die Suchbegriffe der Hauptsprache passen nicht zu einer anderen Sprache: ohne uebersetzte keine.
    $tr = djs_tool_is_protected($post) ? [] : djs_tool_language_fields($post);
    if ($tr) {
        $text = ($tr["text"] ?? "") !== "" ? (string) $tr["text"] : $text;
        $terms = (string) ($tr["keywords"] ?? "");
    }
    $data = [
        "@context" => "https://schema.org",
        "@type" => $is_data ? "Dataset" : "WebApplication",
        "name" => $plain(get_the_title($post)),
        "url" => get_permalink($post),
        "description" => $plain($text),
        "inLanguage" => get_bloginfo("language"),
        "dateModified" => get_post_modified_time("c", true, $post),
    ];
    $image = (string) get_the_post_thumbnail_url($post, "large");
    if ($image !== "") {
        $data["image"] = $image;
    }
    // Suchbegriffe des Tools als schema.org "keywords" (bei Datensaetzen von Google empfohlen)
    $keywords = array_values(array_filter(array_map("trim", explode(",", $plain($terms)))));
    if ($keywords) {
        $data["keywords"] = implode(", ", $keywords);
    }
    // Teil der Toolbox bzw. Databox - der gemeinsamen des Netzwerks, wenn es sie gibt
    $box_url = function_exists("djs_tools_hub_url") ? djs_tools_hub_url($kind) : "";
    $box_title = $box_url !== "" ? djs_tools_hub_title($kind) : (string) djs_tool_setting($is_data ? "tool_data_title" : "tool_archive_title", "");
    $box = [
        "name" => $box_title !== "" ? $box_title : ($is_data ? "Databox" : "Toolbox"),
        "url" => $box_url !== "" ? $box_url : djs_tool_archive_url($kind),
    ];
    if ($is_data) {
        // Datensatz: Die Databox ist sein Katalog. isPartOf darf bei einem Dataset nur wieder ein
        // Dataset nennen - Google meldete die CollectionPage dort als ungueltigen Objekttyp.
        $data["includedInDataCatalog"] = ["@type" => "DataCatalog"] + $box;
        $data["isAccessibleForFree"] = true;
        // Urheber (von Google empfohlen): der Autor der Tabelle. Aendern: Filter djs_tool_dataset_creator
        $author = trim((string) get_the_author_meta("display_name", (int) $post->post_author));
        $creator = apply_filters("djs_tool_dataset_creator", $author !== "" ? ["@type" => "Person", "name" => $plain($author), "url" => home_url("/")] : [], $post);
        if ($creator) {
            $data["creator"] = $creator;
        }
        // Lizenz (von Google empfohlen): Adresse aus Toolbox > Einstellungen; ohne sie die Seite mit
        // den Nutzungshinweisen ("Link to the terms of use"), falls es eine gibt - sonst keine Angabe
        $license = trim((string) djs_tool_setting("tool_data_license", ""));
        if ($license === "") {
            $license = trim((string) djs_tool_setting("tool_notice_url", ""));
        }
        if ($license !== "") {
            $data["license"] = preg_match('~^https?://~i', $license) ? esc_url_raw($license) : home_url("/" . ltrim($license, "/"));
        }
    } else {
        $data["isPartOf"] = ["@type" => "CollectionPage"] + $box;
        $data["applicationCategory"] = "UtilitiesApplication";
        $data["operatingSystem"] = "Any";
        $data["browserRequirements"] = "Requires JavaScript";
        $data["isAccessibleForFree"] = true;
        $data["offers"] = ["@type" => "Offer", "price" => "0", "priceCurrency" => "EUR"];
    }
    $data = array_filter($data, static fn($value): bool => $value !== "" && $value !== false);
    echo djs_tool_json_ld_tag($data);
});

// Strukturierte Daten als <script type="application/ld+json">. Die Werte sind reiner Text mit
// aufgeloesten HTML-Kuerzeln: Aus "&lt;/script&gt;" in Titel, Kurztext, Suchbegriffen oder dem
// Namen des Autors wird ein echtes "</script>". JSON_HEX_TAG schreibt < und > als \u003C/\u003E,
// JSON_HEX_AMP & als \u0026 - so kann kein Wert das Skript beenden. Ohne JSON_UNESCAPED_SLASHES
// steht "/" als "\/"; Suchmaschinen lesen beides gleich.
function djs_tool_json_ld_tag(array $data): string {
    return '<script type="application/ld+json">' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . "</script>\n";
}
