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

// Katalog der Ratgeber - auf Wunsch ueber alle Seiten des Netzwerks (DJS_Network_Index). Was er mit "Fehler und
// Loesungen" gemeinsam hat, steht in functions/entries/catalog.php.

// Aendert sich der Aufbau der Eintraege, baut jede Seite ihren Index beim naechsten Zugriff neu.
const DJS_GUIDES_INDEX_VERSION = 1;
const DJS_GUIDES_NO_AREA = "sonstige";

// Symbol eines Bereichs ohne eigenes (Name der Schrift Material Icons)
function djs_guide_default_icon(): string {
    return "checklist";
}

function djs_guides_index(): DJS_Network_Index {
    static $index = null;
    if ($index === null) {
        $index = new DJS_Network_Index("guides", DJS_GUIDES_INDEX_VERSION, "djs_guides_build_entries", "djs_guides_site_record");
        $index->watch(GUIDE_POST_TYPE, GUIDE_TAXONOMY, DJS_GUIDE_META_PREFIX, DJS_TOOL_AREA_ICON_META);
    }
    return $index;
}
djs_guides_index();

// Die Angaben eines Ratgebers, wie sie ohne Passwort gezeigt werden duerfen
function djs_guides_public_fields(WP_Post $post): array {
    if (djs_tool_is_protected($post)) {
        return ["text" => "", "keywords" => "", "steps" => 0, "tools" => [], "duration" => 0];
    }
    $guide = djs_guide_read($post);
    return [
        "text" => djs_guide_summary($post, 200),
        "keywords" => djs_guide_get($post->ID, "keywords"),
        "steps" => count($guide["steps"]),
        // Adressen statt der Zahl: Welche davon Tools sind, steht erst beim Lesen fest (djs_guides_catalog) -
        // ein Tool kann spaeter dazukommen oder verschwinden, ohne dass sich der Ratgeber aendert.
        "tools" => djs_guide_link_keys($post),
        "duration" => (int) djs_guide_get($post->ID, "duration"),
    ];
}

// Kurztext: der Textauszug bzw. der Anfang des Fliesstexts. In einer weiteren Sprache kommt er aus ihrer Fassung
// (Sprachfelder des Verzeichnisses) - der gespeicherte Inhalt ist immer der der Hauptsprache.
function djs_guide_summary(WP_Post $post, int $max): string {
    $lang = djs_tools_language();
    $entry = $lang !== "" ? djs_entry_find(djs_guides_index()->entries(), $post->ID) : null;
    return (string) ($entry["i18n"][$lang]["text"] ?? "") ?: djs_tool_summary($post, $max);
}

function djs_guides_build_entries(): array {
    $entries = [];
    foreach (djs_entry_posts(GUIDE_POST_TYPE) as $post) {
        // "i18n" (nur wenn vorhanden): [sprache => ["title", "url", "text", "keywords"]]
        $entries[] = djs_guides_public_fields($post) + djs_entry_i18n($post, djs_guides_index()) + djs_entry_base($post, GUIDE_TAXONOMY) + ["checked" => djs_guide_checked($post)];
    }
    return $entries;
}

function djs_guides_site_record(): array {
    return djs_entry_site_record(djs_guides_scope(), djs_guide_archive_url(), "guide_archive_title");
}

function djs_guides_scope(): string {
    return djs_entry_scope("guide_catalog_scope");
}

// Alle Ratgeber, die diese Seite zeigt: die eigenen oder die des Netzwerks, neueste zuerst.
function djs_guides_catalog(string $scope = ""): array {
    static $cache = [];
    $scope = $scope !== "" ? $scope : djs_guides_scope();
    $slot = $scope . "|" . djs_tools_language();
    return $cache[$slot] ??= array_map("djs_guides_count_tools", djs_entry_sort(djs_entry_localized($scope === "network" ? djs_guides_index()->network() : djs_guides_index()->entries(), ["text"], [])));
}

// Im Verzeichnis stehen die Adressen, auf die ein Ratgeber verweist; im Katalog zaehlt, wie viele davon Tools sind.
function djs_guides_count_tools(array $entry): array {
    $known = djs_tools_by_url();
    $urls = array_map(static fn(string $key): string => (string) ($known[$key]["url"] ?? ""), array_map("strval", (array) $entry["tools"]));
    $entry["tools"] = count(array_unique(array_filter($urls)));
    return $entry;
}

function djs_guides_area_name(array $entry): string {
    return djs_entry_area_name($entry);
}

// Gruppiert nach Bereich (oberste Ebene): [slug => ["slug", "name", "icon", "entries" => [...]]]
function djs_guides_by_area(array $entries): array {
    return djs_entry_by_area($entries, DJS_GUIDES_NO_AREA, djs_guide_default_icon());
}

// Weitere Ratgeber desselben Bereichs; gleicher Begriff zuerst.
function djs_guides_related(int $post_id, int $limit = 3): array {
    return djs_entry_related(djs_guides_catalog(), $post_id, $limit);
}

// Die gemeinsame Uebersicht der Hauptseite: ["url", "title"]; leer, wenn es keine gibt.
function djs_guides_hub(): array {
    return djs_entry_hub(djs_guides_index(), "guide_hub", "guide_archive_title");
}

// Kasten neben den Schritten: ["title", "url", "text", "button"]; leer, wenn er abgeschaltet ist.
function djs_guide_help(): array {
    $url = djs_entry_help_url("guide_help_url");
    return $url === "" ? [] : [
        "title" => trim((string) djs_tool_setting("guide_help_title", "")),
        "text" => trim((string) djs_tool_setting("guide_help_text", "")),
        "button" => trim((string) djs_tool_setting("guide_help_button", "")),
        "url" => $url,
    ];
}
