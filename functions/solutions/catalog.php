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
require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "entries/catalog.php";

// Katalog "Fehler und Loesungen" - auf Wunsch ueber alle Seiten des Netzwerks (DJS_Network_Index). Was er mit
// den Ratgebern gemeinsam hat, steht in functions/entries/catalog.php.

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
    $entries = [];
    foreach (djs_entry_posts(SOLUTION_POST_TYPE) as $post) {
        // "i18n" (nur wenn vorhanden): [sprache => ["title", "url", "message", "service", "fix", "cause", "text", "keywords"]]
        $entries[] = djs_solutions_public_fields($post) + djs_entry_i18n($post, djs_solutions_index()) + djs_entry_base($post, SOLUTION_TAXONOMY) + ["checked" => djs_solution_checked($post)];
    }
    return $entries;
}

function djs_solutions_site_record(): array {
    return djs_entry_site_record(djs_solutions_scope(), djs_solution_archive_url(), "solution_archive_title");
}

function djs_solutions_scope(): string {
    return djs_entry_scope("solution_catalog_scope");
}

// Meldungen stehen oft in der Sprache des Systems: Die Suche findet einen uebersetzten Eintrag auch so.
function djs_solutions_localized(array $entries): array {
    return djs_entry_localized($entries, ["message", "service", "fix", "cause", "text"], ["message"]);
}

// Alle Eintraege, die diese Seite zeigt: die eigenen oder die des Netzwerks, neueste zuerst.
function djs_solutions_catalog(string $scope = ""): array {
    static $cache = [];
    $scope = $scope !== "" ? $scope : djs_solutions_scope();
    $slot = $scope . "|" . djs_tools_language();
    if (!isset($cache[$slot])) {
        $cache[$slot] = djs_entry_sort(djs_solutions_localized($scope === "network" ? djs_solutions_index()->network() : djs_solutions_index()->entries()));
    }
    return $cache[$slot];
}

// Name des Systems, wie er am Eintrag steht: der genaueste Begriff.
function djs_solutions_system_name(array $entry): string {
    return djs_entry_area_name($entry);
}

// Gruppiert nach System (oberste Ebene): [slug => ["slug", "name", "icon", "entries" => [...]]]
function djs_solutions_by_system(array $entries): array {
    return djs_entry_by_area($entries, DJS_SOLUTIONS_NO_SYSTEM, djs_solution_default_icon());
}

// Weitere Eintraege zum selben System; gleicher Begriff zuerst.
function djs_solutions_related(int $post_id, int $limit = 5): array {
    return djs_entry_related(djs_solutions_catalog(), $post_id, $limit);
}

// Die gemeinsame Uebersicht der Hauptseite: ["url", "title"]; leer, wenn es keine gibt.
function djs_solutions_hub(): array {
    return djs_entry_hub(djs_solutions_index(), "solution_hub", "solution_archive_title");
}

// Weg zur Hilfe, wenn die Loesung nicht greift: ["url", "text"]; leer, wenn der Kasten abgeschaltet ist.
function djs_solution_help(): array {
    $url = djs_entry_help_url("solution_help_url");
    return $url !== "" ? ["url" => $url, "text" => trim((string) djs_tool_setting("solution_help_text", ""))] : [];
}
