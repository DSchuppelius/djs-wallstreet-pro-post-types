<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : catalog.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Was die Kataloge der Inhaltstypen mit Netzwerk-Verzeichnis (Fehler und Loesungen, Ratgeber) gemeinsam
// haben. Ein Eintrag traegt "id", "blog_id", "title", "url", "date", "area" (oberste Ebene), "sub" (der
// zugewiesene Begriff darunter) und auf Wunsch "i18n"; was er sonst traegt, weiss sein Inhaltstyp.

// Angaben, die jeder Eintrag hat
function djs_entry_base(WP_Post $post, string $taxonomy): array {
    $path = djs_tools_area_path($post->ID, $taxonomy);
    return [
        "id" => $post->ID,
        "blog_id" => get_current_blog_id(),
        "site" => wp_specialchars_decode(get_bloginfo("name"), ENT_QUOTES),
        "title" => djs_tool_plain_text(get_the_title($post)),
        "url" => (string) get_permalink($post),
        "date" => (int) get_post_time("U", true, $post),
        "area" => $path[0] ?? null,
        "sub" => count($path) > 1 ? end($path) : null,
    ];
}

// Sprachfelder eines Eintrags: ["i18n" => [sprache => Felder]], leer ohne Uebersetzung. Mit Passwort nur
// Titel und Adresse.
function djs_entry_i18n(WP_Post $post, DJS_Network_Index $index): array {
    $i18n = $index->post_i18n($post);
    if ($i18n && djs_tool_is_protected($post)) {
        $i18n = array_map(static fn(array $fields): array => array_intersect_key($fields, ["title" => 1, "url" => 1]), $i18n);
    }
    return $i18n ? ["i18n" => $i18n] : [];
}

// Die veroeffentlichten Beitraege, aus denen ein Verzeichnis entsteht
function djs_entry_posts(string $post_type): array {
    return get_posts([
        "post_type" => $post_type,
        "post_status" => "publish",
        "posts_per_page" => -1,
        "orderby" => ["date" => "DESC", "ID" => "DESC"],
        "no_found_rows" => true,
        "suppress_filters" => true,
    ]);
}

// Angaben zur Seite: wohin der Weg zur gemeinsamen Uebersicht fuehrt (djs_entry_hub).
// Titel nur, wenn einer eingetragen ist: Der mitgelieferte folgt der Sprache dessen, der das Verzeichnis
// liest, nicht der des Aufrufs, der es gebaut hat.
function djs_entry_site_record(string $scope, string $archive, string $title_key): array {
    $stored = get_option(DJS_TOOL_OPTIONS, []);
    return [
        "blog_id" => get_current_blog_id(),
        "name" => wp_specialchars_decode(get_bloginfo("name"), ENT_QUOTES),
        "scope" => $scope,
        "archive" => $archive,
        "title" => is_array($stored) ? trim((string) ($stored[$title_key] ?? "")) : "",
    ];
}

function djs_entry_scope(string $option): string {
    return djs_tool_setting($option, "own") === "network" && is_multisite() ? "network" : "own";
}

// Eintraege in der aufgerufenen Sprache; ohne Uebersetzung bleiben sie, wie sie sind. "lang" nennt die
// Sprache, in der ein Eintrag erscheint ("" = Hauptsprache). $fields: Textfelder des Inhaltstyps, $search: die
// davon, unter denen ein uebersetzter Eintrag auch in der Hauptsprache gefunden wird.
function djs_entry_localized(array $entries, array $fields, array $search): array {
    $lang = djs_tools_language();
    if ($lang === "") {
        return $entries;
    }
    foreach ($entries as $n => $entry) {
        $tr = $entry["i18n"][$lang] ?? null;
        $entries[$n]["lang"] = "";
        if (is_array($tr) && ($tr["title"] ?? "") !== "") {
            $entries[$n]["lang"] = $lang;
            foreach (array_merge(["title", "url"], $fields) as $key) {
                $entries[$n][$key] = ($tr[$key] ?? "") !== "" ? (string) $tr[$key] : $entry[$key];
            }
            $words = [$tr["keywords"] ?? "", $entry["keywords"], $entry["title"]];
            foreach ($search as $key) {
                $words[] = $entry[$key];
            }
            $entries[$n]["keywords"] = trim(implode(" ", array_unique(array_filter($words))));
        }
        foreach (["area", "sub"] as $level) {
            $names = $entry[$level]["i18n"][$lang] ?? null;
            if (is_array($names) && ($names["name"] ?? "") !== "") {
                $entries[$n][$level]["name"] = (string) $names["name"];
            }
        }
    }
    return $entries;
}

// Neueste zuerst
function djs_entry_sort(array $entries): array {
    usort($entries, static fn(array $a, array $b): int => [$b["date"], $b["blog_id"], $b["id"]] <=> [$a["date"], $a["blog_id"], $a["id"]]);
    return $entries;
}

// Name des Bereichs, wie er am Eintrag steht: der genaueste Begriff.
function djs_entry_area_name(array $entry): string {
    return (string) ($entry["sub"]["name"] ?? $entry["area"]["name"] ?? "");
}

// Gruppiert nach der obersten Ebene. Bereiche verschiedener Seiten gelten als derselbe, wenn ihr Slug gleich
// ist; Name und Symbol (Schrift Material Icons) gibt die Hauptseite vor, sonst der erste Fund. Ohne Bereich zuletzt.
// Rueckgabe: [slug => ["slug", "name", "icon", "entries" => [...]]]
function djs_entry_by_area(array $entries, string $no_area, string $default_icon): array {
    $main = is_multisite() ? (int) get_main_site_id() : get_current_blog_id();
    $areas = [];
    foreach ($entries as $entry) {
        $area = is_array($entry["area"] ?? null) ? $entry["area"] : ["slug" => $no_area, "name" => __("Other", DJS_POSTTYPE_PLUGIN)];
        $slug = (string) $area["slug"];
        $icon = (string) ($area["icon"] ?? "");
        $areas[$slug] ??= ["slug" => $slug, "name" => (string) $area["name"], "icon" => $icon, "entries" => []];
        if ((int) $entry["blog_id"] === $main) {
            $areas[$slug]["name"] = (string) $area["name"];
            $areas[$slug]["icon"] = $icon !== "" ? $icon : $areas[$slug]["icon"];
        } elseif ($areas[$slug]["icon"] === "") {
            $areas[$slug]["icon"] = $icon;
        }
        $areas[$slug]["entries"][] = $entry;
    }
    foreach ($areas as $slug => $area) {
        $areas[$slug]["icon"] = $area["icon"] !== "" ? $area["icon"] : $default_icon;
    }
    $rank = static fn(array $area): array => [$area["slug"] === $no_area, mb_strtolower($area["name"])];
    uasort($areas, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));
    return $areas;
}

// Der Eintrag zu einem Beitrag dieser Seite; null, wenn er im Katalog fehlt.
function djs_entry_find(array $catalog, int $post_id): ?array {
    foreach ($catalog as $entry) {
        if ((int) $entry["id"] === $post_id && (int) $entry["blog_id"] === get_current_blog_id()) {
            return $entry;
        }
    }
    return null;
}

// Weitere Eintraege desselben Bereichs; gleicher Begriff zuerst.
function djs_entry_related(array $catalog, int $post_id, int $limit): array {
    $self = djs_entry_find($catalog, $post_id);
    if ($self === null || !is_array($self["area"])) {
        return [];
    }
    $near = [];
    $far = [];
    foreach ($catalog as $entry) {
        if ($entry === $self || !is_array($entry["area"]) || $entry["area"]["slug"] !== $self["area"]["slug"]) {
            continue;
        }
        if (($entry["sub"]["slug"] ?? "") === ($self["sub"]["slug"] ?? "")) {
            $near[] = $entry;
        } else {
            $far[] = $entry;
        }
    }
    return array_slice(array_merge($near, $far), 0, $limit);
}

// Die gemeinsame Uebersicht der Hauptseite, sofern sie die Eintraege aller Seiten zeigt und diese Seite
// darauf verweisen soll ($option: "main"): ["url", "title"]; leer auf der Hauptseite selbst und ohne Netzwerk.
function djs_entry_hub(DJS_Network_Index $index, string $option, string $title_key): array {
    if (!is_multisite() || is_main_site() || djs_tool_setting($option, "main") !== "main") {
        return [];
    }
    $site = $index->site((int) get_main_site_id());
    if (($site["scope"] ?? "") !== "network" || ($site["archive"] ?? "") === "") {
        return [];
    }
    $tr = $site["i18n"][djs_tools_language()] ?? [];
    $title = (string) (($tr["title"] ?? "") !== "" ? $tr["title"] : $site["title"]);
    return [
        "url" => (string) (($tr["archive"] ?? "") !== "" ? $tr["archive"] : $site["archive"]),
        "title" => $title !== "" ? $title : (string) PostTypes_Plugin_Setup::instance()->__get($title_key),
    ];
}

// Weg zur Hilfe: die eingestellte Adresse. Ohne Angabe die Seite "kontakt" bzw. "contact", falls es sie gibt;
// "-" heisst: keiner.
function djs_entry_help_url(string $option): string {
    $url = trim((string) djs_tool_setting($option, ""));
    if ($url === "-") {
        return "";
    }
    if ($url === "") {
        $page = get_page_by_path("kontakt") ?: get_page_by_path("contact");
        return $page instanceof WP_Post && $page->post_status === "publish" ? (string) get_permalink($page) : "";
    }
    return preg_match('~^https?://~i', $url) ? $url : home_url("/" . ltrim($url, "/"));
}

// Die Suche von WordPress liest nur Titel, Auszug und Inhalt. Beitraege von $post_type werden hiermit auch
// ueber die Felder $keys gefunden. Jedes Suchwort muss wie gewohnt irgendwo im Beitrag vorkommen.
function djs_entry_search_sql(string $post_type, array $keys, string $search, array $terms): string {
    global $wpdb;
    $terms = array_values(array_filter($terms, static fn($term): bool => is_string($term) && $term !== ""));
    // "-wort" schliesst aus: dann bleibt es bei der Suche von WordPress
    if ($search === "" || !$terms || array_filter($terms, static fn(string $term): bool => str_starts_with($term, "-"))) {
        return $search;
    }
    $in = implode(", ", array_fill(0, count($keys), "%s"));
    $parts = [];
    foreach ($terms as $term) {
        $like = "%" . $wpdb->esc_like($term) . "%";
        $parts[] = $wpdb->prepare(
            "({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_excerpt LIKE %s OR {$wpdb->posts}.post_content LIKE %s"
            . " OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} djs_entry_meta WHERE djs_entry_meta.post_id = {$wpdb->posts}.ID"
            . " AND djs_entry_meta.meta_key IN ($in) AND djs_entry_meta.meta_value LIKE %s))",
            ...array_merge([$like, $like, $like], $keys, [$like])
        );
    }
    $own = $wpdb->prepare("{$wpdb->posts}.post_type = %s AND {$wpdb->posts}.post_password = ''", $post_type);
    return " AND ((1=1 " . $search . ") OR (" . $own . " AND " . implode(" AND ", $parts) . "))";
}

/* -------------------------------------------------------------------------
 *  Verwaltung
 * ---------------------------------------------------------------------- */

// Filter ueber der Liste der Beitraege: Bereich. $all: Funktion, Beschriftung fuer "alle".
function djs_entry_area_filter(string $post_type, string $taxonomy, callable $all): void {
    add_action("restrict_manage_posts", static function (string $shown) use ($post_type, $taxonomy, $all): void {
        if ($shown !== $post_type) {
            return;
        }
        wp_dropdown_categories([
            "taxonomy" => $taxonomy,
            "name" => $taxonomy,
            "value_field" => "slug",
            "selected" => isset($_GET[$taxonomy]) && is_string($_GET[$taxonomy]) ? sanitize_title(wp_unslash($_GET[$taxonomy])) : "",
            "show_option_all" => $all(),
            "hierarchical" => true,
            "show_count" => true,
            "hide_empty" => false,
            "orderby" => "name",
        ]);
    });
    add_action("pre_get_posts", static function (WP_Query $query) use ($post_type, $taxonomy): void {
        // "Alle" schickt 0 - das ist kein Filter.
        if (is_admin() && $query->is_main_query() && $query->get("post_type") === $post_type && $query->get($taxonomy) === "0") {
            $query->set($taxonomy, "");
        }
    });
}
