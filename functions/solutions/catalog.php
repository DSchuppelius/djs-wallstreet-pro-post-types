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

require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "network/class-network-index.php";

// Katalog "Fehler und Loesungen" - auf Wunsch ueber alle Seiten des Netzwerks (DJS_Network_Index).

// Aendert sich der Aufbau der Eintraege, baut jede Seite ihren Index beim naechsten Zugriff neu.
const DJS_SOLUTIONS_INDEX_VERSION = 1;
const DJS_SOLUTIONS_NO_SYSTEM = "sonstige";

// Symbol eines Systems ohne eigenes (Name der Schrift Material Icons)
function djs_solution_default_icon(): string {
    return "report_problem";
}

function djs_solutions_index(): DJS_Network_Index {
    static $index = null;
    if ($index === null) {
        $index = new DJS_Network_Index("solutions", DJS_SOLUTIONS_INDEX_VERSION, "djs_solutions_build_entries", "djs_solutions_site_record");
        $index->watch(SOLUTION_POST_TYPE, SOLUTION_TAXONOMY, DJS_SOLUTION_META_PREFIX, DJS_TOOL_AREA_ICON_META);
    }
    return $index;
}
djs_solutions_index();

// Kurztext eines Eintrags: die kurze Loesung, sonst der Textauszug bzw. der Anfang des Fliesstexts. In einer
// weiteren Sprache kommt er aus ihrer Fassung (Sprachfelder des Verzeichnisses) - der gespeicherte Inhalt ist
// immer der der Hauptsprache.
function djs_solution_summary(WP_Post $post, int $max): string {
    $fix = DJS_Solution_Text::unmark(djs_solution_get($post->ID, "fix"));
    if ($fix !== "") {
        return $fix;
    }
    $lang = djs_tools_language();
    foreach ($lang !== "" ? djs_solutions_index()->entries() : [] as $entry) {
        if ((int) $entry["id"] === $post->ID && ($entry["i18n"][$lang]["text"] ?? "") !== "") {
            return (string) $entry["i18n"][$lang]["text"];
        }
    }
    return djs_tool_summary($post, $max);
}

// Die Angaben eines Eintrags, wie sie ohne Passwort gezeigt werden duerfen. Befehle in `Backticks`
// bleiben gekennzeichnet, die Ausgabe macht daraus <code>.
function djs_solutions_public_fields(WP_Post $post): array {
    $keys = ["message", "code", "service", "fix", "cause", "keywords"];
    if (djs_tool_is_protected($post)) {
        return array_fill_keys(array_merge($keys, ["text"]), "");
    }
    $values = array_intersect_key(djs_solution_values($post->ID), array_flip($keys));
    // Ohne kurze Loesung bleibt "fix" leer - irgendein Absatz ist keine Loesung.
    $values["text"] = djs_solution_summary($post, 200);
    return $values;
}

function djs_solutions_build_entries(): array {
    $posts = get_posts([
        "post_type" => SOLUTION_POST_TYPE,
        "post_status" => "publish",
        "posts_per_page" => -1,
        "orderby" => ["date" => "DESC", "ID" => "DESC"],
        "no_found_rows" => true,
        "suppress_filters" => true,
    ]);
    $blog_id = get_current_blog_id();
    $site = wp_specialchars_decode(get_bloginfo("name"), ENT_QUOTES);
    $entries = [];
    foreach ($posts as $post) {
        $path = djs_tools_area_path($post->ID, SOLUTION_TAXONOMY);
        $i18n = djs_solutions_index()->post_i18n($post);
        if ($i18n && djs_tool_is_protected($post)) {
            $i18n = array_map(static fn(array $fields): array => array_intersect_key($fields, ["title" => 1, "url" => 1]), $i18n);
        }
        // "i18n" (nur wenn vorhanden): [sprache => ["title", "url", "message", "service", "fix", "cause", "text", "keywords"]]
        $entries[] = djs_solutions_public_fields($post) + ($i18n ? ["i18n" => $i18n] : []) + [
            "id" => $post->ID,
            "blog_id" => $blog_id,
            "site" => $site,
            "title" => djs_tool_plain_text(get_the_title($post)),
            "url" => (string) get_permalink($post),
            "checked" => djs_solution_checked($post),
            "date" => (int) get_post_time("U", true, $post),
            // System: oberste Ebene; "sub" der zugewiesene Begriff, wenn er darunter liegt
            "area" => $path[0] ?? null,
            "sub" => count($path) > 1 ? end($path) : null,
        ];
    }
    return $entries;
}

// Angaben zur Seite: wohin der Weg zur gemeinsamen Uebersicht fuehrt (djs_solutions_hub).
// Titel nur, wenn einer eingetragen ist: Der mitgelieferte folgt der Sprache dessen, der das Verzeichnis
// liest, nicht der des Aufrufs, der es gebaut hat.
function djs_solutions_site_record(): array {
    $stored = get_option(DJS_TOOL_OPTIONS, []);
    return [
        "blog_id" => get_current_blog_id(),
        "name" => wp_specialchars_decode(get_bloginfo("name"), ENT_QUOTES),
        "scope" => djs_solutions_scope(),
        "archive" => djs_solution_archive_url(),
        "title" => is_array($stored) ? trim((string) ($stored["solution_archive_title"] ?? "")) : "",
    ];
}

function djs_solutions_scope(): string {
    return djs_tool_setting("solution_catalog_scope", "own") === "network" && is_multisite() ? "network" : "own";
}

// Eintraege in der aufgerufenen Sprache; ohne Uebersetzung bleiben sie, wie sie sind. "lang" nennt die
// Sprache, in der ein Eintrag erscheint ("" = Hauptsprache).
function djs_solutions_localized(array $entries): array {
    $lang = djs_tools_language();
    if ($lang === "") {
        return $entries;
    }
    foreach ($entries as $n => $entry) {
        $tr = $entry["i18n"][$lang] ?? null;
        $entries[$n]["lang"] = "";
        if (is_array($tr) && ($tr["title"] ?? "") !== "") {
            $entries[$n]["lang"] = $lang;
            foreach (["title", "url", "message", "service", "fix", "cause", "text"] as $key) {
                $entries[$n][$key] = ($tr[$key] ?? "") !== "" ? (string) $tr[$key] : $entry[$key];
            }
            // Die Suche findet den Eintrag in beiden Sprachen - Meldungen stehen oft in der Sprache des Systems.
            $entries[$n]["keywords"] = trim(implode(" ", array_unique(array_filter([$tr["keywords"] ?? "", $entry["keywords"], $entry["title"], $entry["message"]]))));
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

// Alle Eintraege, die diese Seite zeigt: die eigenen oder die des Netzwerks, neueste zuerst.
function djs_solutions_catalog(string $scope = ""): array {
    static $cache = [];
    $scope = $scope !== "" ? $scope : djs_solutions_scope();
    $slot = $scope . "|" . djs_tools_language();
    if (!isset($cache[$slot])) {
        $entries = djs_solutions_localized($scope === "network" ? djs_solutions_index()->network() : djs_solutions_index()->entries());
        usort($entries, static fn(array $a, array $b): int => [$b["date"], $b["blog_id"], $b["id"]] <=> [$a["date"], $a["blog_id"], $a["id"]]);
        $cache[$slot] = $entries;
    }
    return $cache[$slot];
}

// Name des Systems, wie er am Eintrag steht: der genaueste Begriff.
function djs_solutions_system_name(array $entry): string {
    return (string) ($entry["sub"]["name"] ?? $entry["area"]["name"] ?? "");
}

// Gruppiert nach System (oberste Ebene). Systeme verschiedener Seiten gelten als dasselbe, wenn ihr Slug
// gleich ist; Name und Symbol (Schrift Material Icons) gibt die Hauptseite vor, sonst der erste Fund. Ohne System zuletzt.
// Rueckgabe: [slug => ["slug", "name", "icon", "entries" => [...]]]
function djs_solutions_by_system(array $entries): array {
    $main = is_multisite() ? (int) get_main_site_id() : get_current_blog_id();
    $systems = [];
    foreach ($entries as $entry) {
        $area = is_array($entry["area"] ?? null) ? $entry["area"] : ["slug" => DJS_SOLUTIONS_NO_SYSTEM, "name" => __("Other", DJS_POSTTYPE_PLUGIN)];
        $slug = (string) $area["slug"];
        $icon = (string) ($area["icon"] ?? "");
        $systems[$slug] ??= ["slug" => $slug, "name" => (string) $area["name"], "icon" => $icon, "entries" => []];
        if ((int) $entry["blog_id"] === $main) {
            $systems[$slug]["name"] = (string) $area["name"];
            $systems[$slug]["icon"] = $icon !== "" ? $icon : $systems[$slug]["icon"];
        } elseif ($systems[$slug]["icon"] === "") {
            $systems[$slug]["icon"] = $icon;
        }
        $systems[$slug]["entries"][] = $entry;
    }
    foreach ($systems as $slug => $system) {
        $systems[$slug]["icon"] = $system["icon"] !== "" ? $system["icon"] : djs_solution_default_icon();
    }
    $rank = static fn(array $system): array => [$system["slug"] === DJS_SOLUTIONS_NO_SYSTEM, mb_strtolower($system["name"])];
    uasort($systems, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));
    return $systems;
}

// Weitere Eintraege zum selben System; gleicher Begriff zuerst.
function djs_solutions_related(int $post_id, int $limit = 5): array {
    $catalog = djs_solutions_catalog();
    $self = null;
    foreach ($catalog as $entry) {
        if ((int) $entry["id"] === $post_id && (int) $entry["blog_id"] === get_current_blog_id()) {
            $self = $entry;
            break;
        }
    }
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
// darauf verweisen soll: ["url", "title"]; leer auf der Hauptseite selbst und ohne Netzwerk.
function djs_solutions_hub(): array {
    if (!is_multisite() || is_main_site() || djs_tool_setting("solution_hub", "main") !== "main") {
        return [];
    }
    $site = djs_solutions_index()->site((int) get_main_site_id());
    if (($site["scope"] ?? "") !== "network" || ($site["archive"] ?? "") === "") {
        return [];
    }
    $tr = $site["i18n"][djs_tools_language()] ?? [];
    $title = (string) (($tr["title"] ?? "") !== "" ? $tr["title"] : $site["title"]);
    return [
        "url" => (string) (($tr["archive"] ?? "") !== "" ? $tr["archive"] : $site["archive"]),
        "title" => $title !== "" ? $title : (string) PostTypes_Plugin_Setup::instance()->__get("solution_archive_title"),
    ];
}

// Weg zur Hilfe, wenn die Loesung nicht greift: ["url", "text"]. Ohne Angabe die Seite "kontakt" bzw.
// "contact", falls es sie gibt; "-" schaltet den Kasten ab.
function djs_solution_help(): array {
    $url = trim((string) djs_tool_setting("solution_help_url", ""));
    if ($url === "-") {
        return [];
    }
    if ($url === "") {
        $page = get_page_by_path("kontakt") ?: get_page_by_path("contact");
        $url = $page instanceof WP_Post && $page->post_status === "publish" ? (string) get_permalink($page) : "";
    } elseif (!preg_match('~^https?://~i', $url)) {
        $url = home_url("/" . ltrim($url, "/"));
    }
    return $url !== "" ? ["url" => $url, "text" => trim((string) djs_tool_setting("solution_help_text", ""))] : [];
}
