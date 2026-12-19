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

// Katalog der Mediathek - auf Wunsch ueber alle Seiten des Netzwerks (DJS_Network_Index). Was er mit den anderen
// Inhaltstypen gemeinsam hat, steht in functions/entries/catalog.php.
//
// Ein Eintrag traegt ausser den ueblichen Angaben: kind, state, seconds, sender, source, until (djs_media_facts),
// Tonaufnahmen dazu file und wave. Videos, die es nicht mehr gibt, stehen im Verzeichnis, aber nicht im Katalog:
// Ihre Seite bleibt erreichbar, die Uebersicht nennt sie nur auf Wunsch (djs_media_vanished).

// Aendert sich der Aufbau der Eintraege, baut jede Seite ihren Index beim naechsten Zugriff neu.
const DJS_MEDIA_INDEX_VERSION = 1;
const DJS_MEDIA_NO_TOPIC = "sonstige";

// Symbol eines Themas ohne eigenes (Name der Schrift Material Icons)
function djs_media_default_icon(): string {
    return "movie";
}

function djs_media_index(): DJS_Network_Index {
    static $index = null;
    if ($index === null) {
        $index = new DJS_Network_Index("media", DJS_MEDIA_INDEX_VERSION, "djs_media_build_entries", "djs_media_site_record");
        // "_djs_video_": was die Pruefung im Hintergrund ueber das Video erfahren hat
        $index->watch(MEDIA_POST_TYPE, MEDIA_TAXONOMY, [DJS_MEDIA_META_PREFIX, "_djs_media_wave", "_djs_video_facts"], DJS_TOOL_AREA_ICON_META);
    }
    return $index;
}
djs_media_index();

// Die Angaben eines Eintrags, wie sie ohne Passwort gezeigt werden duerfen
function djs_media_public_fields(WP_Post $post): array {
    if (djs_tool_is_protected($post)) {
        return ["text" => "", "keywords" => "", "kind" => "video", "state" => "ok", "seconds" => 0, "sender" => "", "source" => "", "until" => ""];
    }
    $facts = djs_media_facts($post);
    $fields = [
        "text" => djs_tool_summary($post, DJS_MEDIA_TEXT_LENGTH) ?: djs_media_provider_text($facts),
        "keywords" => djs_media_get($post->ID, "keywords"),
    ] + array_intersect_key($facts, ["kind" => 1, "state" => 1, "seconds" => 1, "sender" => 1, "source" => 1, "until" => 1]);
    return $facts["kind"] === "sound" ? $fields + ["file" => $facts["file"], "wave" => djs_media_wave($post->ID, $facts["file"])["wave"]] : $fields;
}

function djs_media_build_entries(): array {
    $entries = [];
    foreach (djs_entry_posts(MEDIA_POST_TYPE) as $post) {
        // "i18n" (nur wenn vorhanden): [sprache => ["title", "url", "text", "keywords"]]
        $entries[] = djs_media_public_fields($post) + djs_entry_i18n($post, djs_media_index()) + djs_entry_base($post, MEDIA_TAXONOMY);
    }
    return $entries;
}

function djs_media_site_record(): array {
    return djs_entry_site_record(djs_media_scope(), djs_media_archive_url(), "media_archive_title");
}

function djs_media_scope(): string {
    return djs_entry_scope("media_catalog_scope");
}

// Alle Eintraege, die diese Seite zeigt - auch die, deren Video es nicht mehr gibt; neueste zuerst.
function djs_media_all(string $scope = ""): array {
    static $cache = [];
    $scope = $scope !== "" ? $scope : djs_media_scope();
    $slot = $scope . "|" . djs_tools_language();
    if (!isset($cache[$slot])) {
        $entries = djs_entry_localized($scope === "network" ? djs_media_index()->network() : djs_media_index()->entries(), ["text"], []);
        $cache[$slot] = array_map(static function (array $entry): array {
            $entry["text"] = djs_media_text_of($entry);
            return djs_media_today($entry);
        }, djs_entry_sort($entries));
    }
    return $cache[$slot];
}

// Kurztext eines Eintrags in seiner Sprache. Der des Anbieters ist in der Hauptsprache; unter einem uebersetzten
// Titel steht er nur, wenn auch er uebersetzt ist.
function djs_media_text_of(array $entry): string {
    $lang = (string) ($entry["lang"] ?? "");
    return $lang === "" ? (string) $entry["text"] : (string) ($entry["i18n"][$lang]["text"] ?? "");
}

// Was es noch gibt: Videos und Tonaufnahmen
function djs_media_catalog(string $scope = ""): array {
    return array_values(array_filter(djs_media_all($scope), static fn(array $entry): bool => $entry["state"] !== "gone"));
}

function djs_media_videos(string $scope = ""): array {
    return array_values(array_filter(djs_media_catalog($scope), static fn(array $entry): bool => $entry["kind"] !== "sound"));
}

function djs_media_sounds(string $scope = ""): array {
    return array_values(array_filter(djs_media_catalog($scope), static fn(array $entry): bool => $entry["kind"] === "sound"));
}

// Eintraege, deren Video es nicht mehr gibt
function djs_media_vanished(string $scope = ""): array {
    return array_values(array_filter(djs_media_all($scope), static fn(array $entry): bool => $entry["state"] === "gone"));
}

function djs_media_topic_name(array $entry): string {
    return djs_entry_area_name($entry);
}

// Gruppiert nach Thema (oberste Ebene): [slug => ["slug", "name", "icon", "entries" => [...]]]
function djs_media_by_topic(array $entries): array {
    return djs_entry_by_area($entries, DJS_MEDIA_NO_TOPIC, djs_media_default_icon());
}

// Die gemeinsame Uebersicht der Hauptseite: ["url", "title"]; leer, wenn es keine gibt.
function djs_media_hub(): array {
    return djs_entry_hub(djs_media_index(), "media_hub", "media_archive_title");
}

/* -------------------------------------------------------------------------
 *  Passt dazu
 * ---------------------------------------------------------------------- */

// Woerter eines Titels oder Texts, nach denen verglichen wird: ab vier Buchstaben, ohne Fuellwoerter
function djs_media_words(string $text): array {
    static $stop = null;
    $stop ??= array_flip(explode(" ", "aber alle alles auch beim dass deine dem denn deren diese diesem diesen dieser dieses doch doku dokumentation durch eine einem einen einer eines erst folge geht gibt haben hatte hier ihre ihren immer jetzt kann kein keine mehr mehrteiler muss nach nicht noch nur oder ohne schon sehr sein seine sich sind teil ueber über unser unsere unter video viel vom vor warum wenn werden wird wurde wurden wenn welche wie wieder wird wirklich zum zur zwischen about from have into more that their there they this what when where which will with your"));
    preg_match_all('~\p{L}{4,}~u', mb_strtolower($text), $m);
    return array_values(array_unique(array_filter($m[0], static fn(string $word): bool => !isset($stop[$word]))));
}

// Wie gut passt $entry zu den Woertern eines Titels: gemeinsame Woerter im Titel zaehlen dreifach. "Klima" trifft
// auch "Klimawandel".
function djs_media_match(array $words, array $entry): int {
    $hits = static function (array $other) use ($words): int {
        $count = 0;
        foreach ($words as $word) {
            foreach ($other as $candidate) {
                if (str_starts_with($candidate, $word) || str_starts_with($word, $candidate)) {
                    $count++;
                    break;
                }
            }
        }
        return $count;
    };
    return 3 * $hits(djs_media_words((string) $entry["title"])) + $hits(djs_media_words((string) $entry["text"] . " " . $entry["keywords"]));
}

// Weitere Videos (oder Aufnahmen) zum selben Thema, die am besten passenden zuerst - auch zu einem Video, das es
// nicht mehr gibt.
function djs_media_related(int $post_id, int $limit = 4): array {
    $self = djs_entry_find(djs_media_all(), $post_id);
    if ($self === null) {
        return [];
    }
    $topic = (string) ($self["area"]["slug"] ?? "");
    $words = djs_media_words((string) $self["title"]);
    $same = [];
    foreach (djs_media_catalog() as $n => $entry) {
        if ($entry["kind"] === $self["kind"] && !($entry["id"] === $self["id"] && $entry["blog_id"] === $self["blog_id"]) && (string) ($entry["area"]["slug"] ?? "") === $topic) {
            $same[] = [djs_media_match($words, $entry), -$n, $entry];
        }
    }
    usort($same, static fn(array $a, array $b): int => [$b[0], $b[1]] <=> [$a[0], $a[1]]);
    return array_column(array_slice($same, 0, $limit), 2);
}
