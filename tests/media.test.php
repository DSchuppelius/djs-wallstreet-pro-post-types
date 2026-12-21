<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : media.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Mediathek, ohne WordPress (nachgebildet in tests/wordpress.php): php tests/media.test.php
 *   - Angaben: Vorrang der Felder, Frist, verschwundene Videos, eigene Dateien
 *   - Verzeichnis: Videos, Tonaufnahmen und Verschwundenes getrennt, hinter einem Passwort nichts
 *   - Kopf der Indexe: ob es Eintraege gibt, ohne sie zu lesen
 *   - Passt dazu, Strukturierte Daten
 *   - Thema aus Kategorie und Schlagwort, Uebernehmen und Zurueckstellen
 *   - Arten (Sendungen, Filmtipps, Eigene Videos, Musik, Geraeusche), Zitate, Playlists, Eintraege aus dem Netzwerk
 *   - Wellenformen: was der Browser schickt, wird geprueft und nur zur eigenen Datei gespeichert
 *   - Dateien finden: Titelvorschlag, Pfad unter uploads
 * Wie ein Video im Inhalt erkannt wird und was der Anbieter darueber sagt, prueft DJS-Wallstreet-Pro Extensions
 * (tests/video-facts.test.php); hier stehen dafuer zwei Nachbildungen.
 */

require __DIR__ . "/wordpress.php";
require __DIR__ . "/takeover.php";

const TODAY = "2026-12-19";
$video_facts = [];      // [Post-ID => Angaben des Anbieters]
$categories = [];       // [Post-ID => [[Begriff, Kurzname], ...]]
$tags = [];
$formats = [];
$attachments = [];      // [Adresse => Laenge]
$wpdb = new Takeover_Wpdb(["20"]);

function wp_json_encode($data): string {
    return (string) json_encode($data);
}
function wp_date(string $format): string {
    return TODAY;
}
function shortcode_parse_atts(string $text): array {
    preg_match_all('~(\w+)="([^"]*)"~', $text, $m);
    return array_combine($m[1], $m[2]);
}
function attachment_url_to_postid(string $url): int {
    return isset($GLOBALS["attachments"][$url]) ? 900 + array_search($url, array_keys($GLOBALS["attachments"]), true) : 0;
}
function wp_get_attachment_metadata(int $id): array {
    return ["length" => array_values($GLOBALS["attachments"])[$id - 900]];
}
function get_the_category(int $id): array {
    return array_map(static fn(array $term): WP_Term => new WP_Term($term[0], $term[1], $term[1]), $GLOBALS["categories"][$id] ?? []);
}
function get_category(int $id): WP_Term {
    return new WP_Term($id, "wissen", "Wissen");
}
function get_the_tags(int $id) {
    return array_map(static fn(string $slug): WP_Term => new WP_Term(1, $slug, $slug), $GLOBALS["tags"][$id] ?? []) ?: false;
}
function get_post_format(WP_Post $post) {
    return $GLOBALS["formats"][$post->ID] ?? false;
}
function mysql2date(string $format, string $date): string {
    return substr($date, 0, 10);
}
// Begriffe der Themen: Art und Symbol kommen aus get_term_meta (tests/wordpress.php), fuer neue Begriffe leer
function get_term_by(string $field, $value, string $taxonomy): WP_Term {
    return new WP_Term(40, (string) $value, ucfirst((string) $value));
}
function has_term(array $slugs, string $taxonomy, WP_Post $post): bool {
    return $taxonomy === "post_tag" && array_intersect($slugs, $GLOBALS["tags"][$post->ID] ?? []);
}
// DJS-Wallstreet-Pro Extensions
function djs_video_find(string $content): array {
    preg_match_all('~https://www\.zdf\.de/(\w+)~', $content, $m);
    return array_map(static fn(string $id): array => ["provider" => "zdf", "name" => "ZDF", "id" => $id, "link" => "https://www.zdf.de/" . $id], $m[1]);
}
function djs_video_post_facts(int $id): array {
    return $GLOBALS["video_facts"][$id] ?? [];
}

$functions = dirname(__DIR__) . "/functions/";
require $functions . "tools/class-tool-icons.php";
require $functions . "post-type/tool.php";
require $functions . "tools/catalog.php";
require $functions . "tools/redirects.php";
require $functions . "media/waves.php";
require $functions . "media/fields.php";
require $functions . "media/sections.php";
require $functions . "post-type/media.php";
require $functions . "media/catalog.php";
require $functions . "meta-box/media-meta.php";
require $functions . "media/migration.php";
require $functions . "media/scan.php";

$facts = static fn(array $more): array => $more + ["provider" => "zdf", "name" => "ZDF", "id" => "x", "link" => "https://www.zdf.de/x", "state" => "ok", "seconds" => 2640, "title" => "", "source" => "Terra X", "published" => "", "until" => "", "text" => "Text des ZDF."];
$video = "<!-- wp:embed -->https://www.zdf.de/x<!-- /wp:embed -->";
$media = static fn(int $id, string $title, string $content, array $more = []): WP_Post => new WP_Post($more + ["ID" => $id, "post_type" => MEDIA_POST_TYPE, "post_title" => $title, "post_name" => "n" . $id, "post_content" => $content, "post_date" => sprintf("2026-01-%02d", 31 - $id)]);

/* ---------- Angaben ---------- */

foreach ([["minutes", "44", "44"], ["minutes", "0", ""], ["minutes", "999", "360"], ["until", "2027-01-31", "2027-01-31"], ["until", "bald", ""], ["source", " Terra X ", "Terra X"], ["unbekannt", "x", ""]] as [$key, $value, $expected]) {
    check("Angabe $key: $value", djs_media_meta()->sanitize($key, $value), $expected);
}
foreach ([
    ['<figure><video controls src="https://seite1.example/a.mp4?x=1&amp;y=2"></video></figure>', ["kind" => "video", "url" => "https://seite1.example/a.mp4?x=1&y=2"]],
    ["<audio controls><source type='audio/mpeg' src='https://seite1.example/a.mp3'></audio>", ["kind" => "sound", "url" => "https://seite1.example/a.mp3"]],
    ['[audio mp3="https://seite1.example/b.mp3"][/audio]', ["kind" => "sound", "url" => "https://seite1.example/b.mp3"]],
    ['<audio src="javascript:alert(1)"></audio>', []],
    ["<p>Text</p>", []],
] as $n => [$content, $expected]) {
    check("Eigene Datei (" . ($n + 1) . ")", djs_media_own_file($content), $expected);
}

check("Player: je Anbieter seine Adresse, nur mit einer Kennung, die dazu passt", array_map(static fn(array $video): string => djs_media_player_url(["provider" => $video[0], "id" => $video[1]]), [
    ["youtube", "AlqIma2Ag60"], ["zdf", "und-wie-intelligent-wir-sind-100"], ["3sat", "nano-100"], ["arte", "de/110342-000-A"], ["ard", "Y3JpZDovL2Rhc2Vyc3RlLmRl"],
    ["youtube", "a\"b"], ["zdf", "x?autoPlay=true"], ["arte", "110342-000-A"], ["vimeo", "123456"], ["", ""],
    ["facebook", "3475300659370298"], ["facebook", "eine.seite/videos/1"],
]), [
    "https://www.youtube-nocookie.com/embed/AlqIma2Ag60", "https://ngp.zdf.de/miniplayer/embed/?mediaID=und-wie-intelligent-wir-sind-100", "https://ngp.3sat.de/miniplayer/embed/3sat/?mediaID=nano-100",
    "https://www.arte.tv/embeds/de/110342-000-A", "https://www.ardmediathek.de/embed/Y3JpZDovL2Rhc2Vyc3RlLmRl", "", "", "", "", "",
    "https://www.facebook.com/plugins/video.php?show_text=false&href=https%3A%2F%2Fwww.facebook.com%2Fwatch%2F%3Fv%3D3475300659370298", "",
]);

$one = $media(1, "Klima in Not", $video);
check("Angaben: nie geprueft", array_intersect_key(djs_media_facts($one), array_flip(["kind", "state", "seconds", "source", "link"])), ["kind" => "video", "state" => "unknown", "seconds" => 0, "source" => "ZDF", "link" => "https://www.zdf.de/x"]);
$video_facts[1] = $facts(["until" => "2026-12-19"]);
check("Angaben: des Anbieters", array_diff_key(djs_media_facts($one), ["link" => 1]), ["kind" => "video", "state" => "ok", "seconds" => 2640, "parts" => [], "sender" => "ZDF", "source" => "Terra X", "until" => "2026-12-19", "play" => "", "file" => "", "made" => 0, "text" => "Text des ZDF."]);
$video_facts[1]["until"] = "2026-12-18";
check("Frist: am Tag danach gibt es das Video nicht mehr", djs_media_facts($one)["state"], "gone");
$video_facts[1]["state"] = "gone";
$meta[1] = ["media_until" => "2027-03-01", "media_minutes" => "90", "media_source" => "Eigene Reihe"];
check("Angaben: was eingetragen ist, geht vor", array_intersect_key(djs_media_facts($one), array_flip(["state", "seconds", "source", "until"])), ["state" => "ok", "seconds" => 5400, "source" => "Eigene Reihe", "until" => "2027-03-01"]);
$video_facts[1]["until"] = "";
check("Angaben: eine Frist holt kein geloeschtes Video zurueck", djs_media_facts($one)["state"], "gone");
$meta[1] = [];
$video_facts[1] = $facts(["seconds" => 7 * 3600]);
check("Laufzeit: eine Uebertragung zaehlt nicht", djs_media_facts($one)["seconds"], 0);
// Mehrteiler: Die Laufzeit ist die aller Teile, die es noch gibt
$part = static fn(string $id, int $minutes, array $more = []): array => $facts($more + ["id" => $id, "title" => "Teil " . $id, "seconds" => $minutes * 60]);
$show = static function (array ...$parts) use (&$video_facts): void { $video_facts[1] = $parts[0] + ["parts" => $parts]; };
$show($part("a-100", 45), $part("b-100", 44, ["until" => "2027-01-31"]), $part("c-100", 43, ["until" => "2027-02-28"]), $part("d-100", 40, ["state" => "gone"]));
check("Mehrteiler: Laufzeit und naechste Frist", array_intersect_key(djs_media_facts($one), array_flip(["seconds", "until", "state", "play"])), ["state" => "ok", "seconds" => 132 * 60, "until" => "2027-01-31", "play" => "https://ngp.zdf.de/miniplayer/embed/?mediaID=a-100"]);
check("Mehrteiler: jeder Teil mit Player und Laufzeit", array_map(static fn(array $one): array => [$one["title"], $one["play"], $one["seconds"]], djs_media_facts($one)["parts"]), [
    ["Teil a-100", "https://ngp.zdf.de/miniplayer/embed/?mediaID=a-100", 2700], ["Teil b-100", "https://ngp.zdf.de/miniplayer/embed/?mediaID=b-100", 2640], ["Teil c-100", "https://ngp.zdf.de/miniplayer/embed/?mediaID=c-100", 2580]]);
$show($part("a-100", 45, ["until" => "2026-12-01"]), $part("b-100", 44, ["until" => "2027-01-31"]));
check("Mehrteiler: weg ist er erst mit dem letzten Teil", djs_media_facts($one)["state"], "ok");
$show($part("a-100", 45, ["until" => "2026-12-01"]), $part("b-100", 44, ["until" => "2026-12-02"]));
check("Mehrteiler: alle Fristen vorbei", djs_media_facts($one)["state"], "gone");
$show($part("a-100", 45), $part("b-100", 7 * 60), $part("c-100", 44, ["state" => "locked"]));
check("Mehrteiler: Uebertragung ohne Laufzeit, gesperrter Teil ohne Player", [djs_media_facts($one)["seconds"], array_column(djs_media_facts($one)["parts"], "play")[2]], [89 * 60, ""]);
$video_facts[1] = $part("a-100", 45, ["state" => "locked"]);
check("Gesperrtes Video: Laufzeit ja, Player nein", array_intersect_key(djs_media_facts($one), array_flip(["state", "seconds", "play"])), ["state" => "locked", "seconds" => 2700, "play" => ""]);
$show($part("a-100", 45), $part("b-100", 44, ["state" => "gone"]));
check("Nur noch ein Teil: wie ein einzelnes Video", [djs_media_facts($one)["parts"], djs_media_facts($one)["seconds"]], [[], 2700]);
$show($part("a-100", 2), $part("b-100", 13));
$meta[1] = ["media_minutes" => "90"];
check("Mehrteiler: eingetragene Minuten gehen vor", djs_media_facts($one)["seconds"], 5400);
$meta[1] = ["media_section" => "films"];
check("Filmtipp: Es zaehlt der Trailer", [djs_media_facts($one)["parts"], djs_media_facts($one)["seconds"]], [[], 120]);
$meta[1] = [];
$video_facts[1] = $facts([]);

$file = "https://seite1.example/wind.mp3";
$sound = $media(2, "Wind", '<audio src="' . $file . '"></audio>');
$meta[2] = ["_djs_media_wave" => json_encode(["file" => md5($file), "seconds" => 61, "wave" => array_fill(0, 44, 50)])];
check("Aufnahme: Laenge aus der Wellenform", array_intersect_key(djs_media_facts($sound), array_flip(["kind", "state", "seconds", "file", "source"])), ["kind" => "sound", "state" => "ok", "seconds" => 61, "source" => "", "file" => $file]);
$attachments[$file] = 63.4;
check("Aufnahme: was WordPress beim Hochladen gelesen hat, geht vor", djs_media_facts($sound)["seconds"], 63);
$attachments["https://seite1.example/wp-content/uploads/sfx/TV Zitate/batman.mp3"] = 4.6;
check("Aufnahme: Leerzeichen im Pfad", djs_media_facts($media(2, "Batman", '<audio src="https://seite1.example/wp-content/uploads/sfx/TV%20Zitate/batman.mp3"></audio>'))["seconds"], 5);
check("Wellenform: zu einer anderen Datei gehoert sie nicht", djs_media_wave(2, "https://seite1.example/neu.mp3"), ["wave" => [], "seconds" => 0]);

/* ---------- Verzeichnis ---------- */

$posts = [1 => [
    $one,
    $sound,
    $media(3, "Klimawandel am Meer", $video, ["post_excerpt" => "Eigener Auszug."]),
    $media(4, "Wale &amp; Delfine", $video),
    $media(5, "Geheimes Klima", $video . "<p>Geheimer Text</p>", ["post_password" => "x"]),
    $media(6, "Klima von gestern", $video),
    new WP_Post(["ID" => 20, "post_type" => "post", "post_title" => "Beitrag", "post_name" => "beitrag", "post_content" => $video . "<p>Kurz.</p>"]),
]];
$video_facts += [3 => $facts([]), 4 => $facts(["text" => ""]), 5 => $facts(["text" => "Geheim"]), 6 => $facts(["state" => "gone", "until" => "2026-01-01"])];
$terms = array_fill_keys([1, 3, 5, 6], [new WP_Term(1, "umwelt", "Umwelt")]) + [4 => [new WP_Term(2, "tiere", "Tiere")], 2 => [new WP_Term(2, "tiere", "Tiere")]];

check("Kopf: gibt es etwas? Der Index entsteht dabei", [djs_media_index()->any(), isset($site_options["djs_index_media_1"])], [true, true]);
check("Kopf: Zahl und Adresse der Uebersicht", [$site_options["djs_index_media_heads"][1]["n"], $site_options["djs_index_media_heads"][1]["site"]["archive"]], [6, "https://seite1.example/mediathek/"]);
$titles = static fn(array $entries): array => array_column($entries, "title");
check("Verzeichnis: Videos, neueste zuerst", $titles(djs_media_videos()), ["Klima in Not", "Klimawandel am Meer", "Wale & Delfine", "Geheimes Klima"]);
check("Verzeichnis: Tonaufnahmen", $titles(djs_media_sounds()), ["Wind"]);
check("Verzeichnis: was es nicht mehr gibt, steht fuer sich", [$titles(djs_media_vanished()), count(djs_media_catalog())], [["Klima von gestern"], 5]);
$entry = djs_entry_find(djs_media_all(), 1);
check("Eintrag: ein Video", array_intersect_key($entry, array_flip(["text", "kind", "state", "seconds", "sender", "source", "until"])), ["text" => "Text des ZDF.", "kind" => "video", "state" => "ok", "seconds" => 2640, "sender" => "ZDF", "source" => "Terra X", "until" => ""]);
check("Eintrag: eine Aufnahme mit Datei und Wellenform", [djs_media_sounds()[0]["file"], count(djs_media_sounds()[0]["wave"])], [$file, 44]);
check("Eintrag: der eigene Auszug geht dem Text des Anbieters vor", djs_entry_find(djs_media_all(), 3)["text"], "Eigener Auszug.");
$settings[1]["media_provider_text"] = false;
check("Einstellung: ohne den Text des Anbieters", [djs_media_summary($one), djs_media_summary($posts[1][2])], ["", "Eigener Auszug."]);
$settings = [];
$hidden = djs_entry_find(djs_media_all(), 5);
check("Passwort: nur Titel und Thema", [$hidden["title"], $hidden["area"]["slug"], $hidden["source"], $hidden["seconds"], (bool) preg_match("/Geheim(er|\")|ZDF|Terra/", json_encode($hidden))], ["Geheimes Klima", "umwelt", "", 0, false]);
check("Themen: in einer Aufnahme dieselben wie bei Videos", array_map(static fn(array $topic): int => count($topic["entries"]), djs_media_by_topic(djs_media_catalog())), ["tiere" => 2, "umwelt" => 3]);
$old = ["until" => "2026-12-18", "state" => "ok"];
check("Frist: gilt auch fuer laenger Gespeichertes", djs_media_today($old)["state"], "gone");

$blog = 2;
check("Kopf: eine andere Seite ohne Eintraege", [djs_media_index()->any(), djs_media_index()->any(true)], [false, true]);
check("Gemeinsame Uebersicht: erst wenn die Hauptseite alle zeigt", djs_media_hub(), []);
$blog = 1;
$settings[1]["media_catalog_scope"] = "network";
djs_media_index()->rebuild();
$blog = 2;
check("Gemeinsame Uebersicht: aus dem Kopf gelesen", [djs_media_hub(), isset($site_options["djs_index_media_1"])], [["url" => "https://seite1.example/mediathek/", "title" => "Media Library"], true]);
djs_media_index()->drop([1]);
check("Verwerfen: auch der Kopf", [array_keys($site_options["djs_index_media_heads"]), djs_media_hub()], [[2], []]);
$blog = 1;
$settings = [];
djs_media_index()->rebuild();

$filters["djs_network_index_i18n"] = static fn(array $i18n, WP_Post $post): array => [
    1 => ["en" => ["title" => "Climate in distress", "url" => "https://seite1.example/en/mediathek/n1/", "text" => "", "keywords" => ""]],
    3 => ["en" => ["title" => "Climate at sea", "url" => "https://seite1.example/en/mediathek/n3/", "text" => "Own excerpt.", "keywords" => ""]],
][$post->ID] ?? [];
djs_media_index()->rebuild();
$filters["djs_tools_language"] = static fn(): string => "en";
check("Uebersetzung: Titel und Text der Sprache, der Text des Anbieters nur in der Hauptsprache", array_map(static fn(int $id): array => array_intersect_key(djs_entry_find(djs_media_all(), $id), ["title" => 1, "text" => 1]), [1, 3, 6]),
    [["text" => "", "title" => "Climate in distress"], ["text" => "Own excerpt.", "title" => "Climate at sea"], ["text" => "Text des ZDF.", "title" => "Klima von gestern"]]);
check("Uebersetzung: ebenso auf der Seite des Eintrags", [djs_media_summary($one), djs_media_summary($posts[1][2]), djs_media_summary($posts[1][5])], ["", "Own excerpt.", "Text des ZDF."]);
$filters = [];
djs_media_index()->rebuild();

/* ---------- Passt dazu ---------- */

check("Woerter: ohne Fuellwoerter, jedes einmal", djs_media_words("Warum das Klima kippt – und wie Klima wirkt"), ["klima", "kippt", "wirkt"]);
check("Passt dazu: gleiches Thema, aehnlicher Titel zuerst", $titles(djs_media_related(1)), ["Klimawandel am Meer", "Geheimes Klima"]);
check("Passt dazu: auch zu einem Video, das es nicht mehr gibt", $titles(djs_media_related(6, 1)), ["Klima in Not"]);
check("Passt dazu: Aufnahmen und Videos bleiben unter sich", [djs_media_related(2), djs_media_related(4), djs_media_related(99)], [[], [], []]);

/* ---------- Strukturierte Daten ---------- */

check("Strukturierte Daten: ein Video ohne eigenes Bild ist ein Artikel", array_intersect_key(djs_media_schema($one), array_flip(["@type", "headline", "thumbnailUrl", "duration"])), ["@type" => "Article", "headline" => "Klima in Not"]);
$schema = djs_media_schema($sound);
check("Strukturierte Daten: eine Aufnahme", [$schema["@type"], $schema["name"], $schema["duration"], $schema["contentUrl"], $schema["isPartOf"]["url"]], ["AudioObject", "Wind", "PT1M3S", $file, "https://seite1.example/mediathek/"]);
check("Strukturierte Daten: mit Passwort keine Angaben", array_intersect_key(djs_media_schema($posts[1][4]), array_flip(["description", "duration", "sameAs", "isAccessibleForFree"])), ["isAccessibleForFree" => false]);
check("Adresse der Geraeusche", djs_media_sounds_url(), "https://seite1.example/mediathek/geraeusche/");
$settings[1]["media_sounds_slug"] = "klaenge";
check("Adresse der Geraeusche: eingestellt", djs_media_sounds_url(), "https://seite1.example/mediathek/klaenge/");
$settings = [];

/* ---------- Beitraege uebernehmen ---------- */

$topic = static function (array $category_slugs, array $tag_slugs, string $content = "https://www.zdf.de/x"): string {
    $GLOBALS["categories"][50] = $category_slugs;
    $GLOBALS["tags"][50] = $tag_slugs;
    return djs_media_suggest_topic(new WP_Post(["ID" => 50, "post_type" => "post", "post_content" => $content]));
};
check("Thema: die Kategorie geht vor dem Schlagwort", $topic([[9, "geschichte"]], ["mars"]), "Geschichte");
check("Thema: unter Wissen entscheidet das Schlagwort", $topic([[9, "wissen"]], ["sonstwas", "mars"]), "Universum");
check("Thema: Wissen ohne passendes Schlagwort", $topic([[9, "wissen"]], []), "Gesellschaft");
check("Thema: ohne Treffer keins", $topic([[9, "reisen"]], []), "");
check("Thema: eine Aufnahme hat ihre eigenen", $topic([[9, "wissen"]], ["wildtiere"], '<audio src="https://seite1.example/a.mp3"></audio>'), "Tiere");

$post = get_post(20);
$content = $post->post_content;
check("Probelauf: Video erkannt, ohne Thema nicht angehakt", [djs_media_migration_row($post)["facts"]["source"], djs_media_migration_row($post)["ready"]], ["ZDF", false]);
$categories[20] = [[9, "satire"]];
check("Probelauf: mit Thema angehakt", djs_media_migration_row($post)["ready"], true);
$long = new WP_Post(["ID" => 21, "post_type" => "post", "post_content" => $video . "<p>" . str_repeat("Ein langer Satz. ", 50) . "</p>"]);
check("Probelauf: viel eigener Text ist einen Hinweis wert", count(djs_media_migration_row($long)["notes"]), 1);
$formats[21] = "video";
check("Probelauf: mit Format Video nicht", djs_media_migration_row($long)["notes"], []);
check("Probelauf: ohne Video", [djs_media_migration_row(new WP_Post(["ID" => 22, "post_content" => "<p>Text</p>"]))["ready"], count(djs_media_migration_row(new WP_Post(["ID" => 22, "post_content" => "<p>Text</p>"]))["notes"])], [false, 1]);
check("Zeile: Reihe, Sender, Laufzeit, Frist", djs_media_facts_line(["source" => "Terra X", "sender" => "ZDF", "kind" => "video", "file" => "", "link" => "x", "seconds" => 2645, "state" => "ok", "until" => "2027-03-12"]), "Terra X (ZDF), 44:05 min, available until 2027-03-12");
check("Zeile: mehrere Videos", djs_media_facts_line(["source" => "ZDF", "sender" => "ZDF", "kind" => "video", "file" => "", "link" => "x", "seconds" => 7920, "parts" => [1, 2, 3], "state" => "ok", "until" => ""]), "ZDF, 132:00 min, 3 videos");
check("Zeile: verschwunden geht der Frist vor", djs_media_facts_line(["source" => "ZDF", "sender" => "ZDF", "kind" => "video", "file" => "", "link" => "x", "seconds" => 0, "state" => "gone", "until" => "2026-01-01"]), "ZDF, no longer available");

$migrated = [];
$actions["djs_media_migrated"] = [static function (int $id) use (&$migrated): void { $migrated[] = $id; }];
check("Uebernehmen", djs_media_migrate_post(20, "Satire"), true);
check("Uebernehmen: Typ, Thema, alte Adresse, Inhalt", [$post->post_type, $taken[20], $meta[20]["_djs_media_old_path"], $post->post_content === $content, $migrated], [MEDIA_POST_TYPE, [7], "blog/beitrag", true, [20]]);
check("Weiterleitung: alte Adresse", djs_tool_redirect_for_request("blog/beitrag"), "https://seite1.example/mediathek/beitrag/");
check("Zuruecktun", [djs_media_revert_post(20), $post->post_type, isset($meta[20]["_djs_media_old_path"]), $post->post_content === $content], [true, "post", false, true]);
check("Zuruecktun: nur, was uebernommen wurde", djs_media_revert_post(1), "Not an entry taken over from a post.");
check("Fehlt noch: neue Adresse, Laufzeit, Thema", [djs_media_missing(1), djs_media_missing(6), djs_media_missing(50)], [[], ["New address"], ["Video or recording", "Topic"]]);

/* ---------- Arten ---------- */

$spotify = '<iframe src="https://open.spotify.com/embed/playlist/37i9dQZF1DX0XUsuxWHRQd?utm_source=generator&amp;si=abc"></iframe>';
check("Playlist: Spotify im Inhalt", djs_media_stream($spotify), ["service" => "Spotify", "url" => "https://open.spotify.com/playlist/37i9dQZF1DX0XUsuxWHRQd", "play" => "https://open.spotify.com/embed/playlist/37i9dQZF1DX0XUsuxWHRQd"]);
check("Playlist: Adresse mit Sprache, als Link", djs_media_stream('<a href="https://open.spotify.com/intl-de/album/4aawyAB9vmqN3uQ7FjRGTy?si=1">Album</a>')["url"], "https://open.spotify.com/album/4aawyAB9vmqN3uQ7FjRGTy");
check("Playlist: andere Seiten von Spotify nicht", [djs_media_stream('<a href="https://open.spotify.com/user/schuppe">x</a>'), djs_media_stream("<p>open.spotify.com</p>")], [[], []]);

$sfx = '<audio src="https://seite1.example/wp-content/uploads/sfx/imbatman.wav"></audio>';
$kinds = [
    30 => [$video, [new WP_Term(41, "filme", "Filme")], []],
    31 => [$sfx, [new WP_Term(42, "tv", "TV")], []],
    32 => [$video, [], []],
    33 => [$video, [], ["musik"]],
    34 => [$spotify, [], []],
    35 => ['<video src="https://seite1.example/wp-content/uploads/krebs.mp4"></video>', [], []],
    36 => [$video, [], []],
    37 => [$sfx, [], []],
    38 => ["<p>Windy zeigt den Wind.</p>", [], []],
];
foreach ($kinds as $id => [$content, $topics, $slugs]) {
    $terms[$id] = $topics;
    $tags[$id] = $slugs;
}
$kind = static fn(int $id): array => djs_media_section_of($media($id, "Eintrag $id", $kinds[$id][0]));
$video_facts[32] = $facts(["provider" => "youtube", "name" => "YouTube", "source" => "Daniel Schuppelius"]);
$video_facts += [30 => $facts([]), 33 => $facts([]), 36 => $facts([])];
check("Art: Thema Filme", $kind(30), ["section" => "films", "quote" => false]);
check("Art: Thema TV sind Zitate unter den Geraeuschen", $kind(31), ["section" => "sounds", "quote" => true]);
check("Art: ein fremder Kanal ist eine Sendung", $kind(32), ["section" => "shows", "quote" => false]);
$settings[1]["media_own_channels"] = "Schuppe\nDaniel Schuppelius";
check("Art: Video eines eigenen Kanals", $kind(32), ["section" => "own", "quote" => false]);
check("Art: Schlagwort Musik", $kind(33)["section"], "music");
check("Art: Playlist", $kind(34)["section"], "music");
check("Art: eigene Videodatei", $kind(35)["section"], "own");
check("Art: alles andere ist eine Sendung, eine Aufnahme ein Geraeusch", [$kind(36)["section"], $kind(37)], ["shows", ["section" => "sounds", "quote" => false]]);
$settings[1]["media_music_tags"] = "mixed, dj-sets";
check("Art: Musik an anderen Schlagwoertern", $kind(33)["section"], "shows");
$meta[30] = ["media_section" => "shows"];
$meta[31] = ["media_section" => "sounds"];
check("Art: das Feld geht dem Thema vor, ein Zitat bleibt eins", [$kind(30)["section"], $kind(31)], ["shows", ["section" => "sounds", "quote" => true]]);
$meta[30] = ["media_section" => "quatsch"];
check("Art: unbekannter Wert im Feld zaehlt nicht", $kind(30)["section"], "films");
$filters["djs_media_topic_sections"] = static fn(array $defaults): array => ["natur" => "own"];
$terms[36] = [new WP_Term(43, "natur", "Natur")];
check("Art: Vorgaben der Themen sind erweiterbar", [$kind(36)["section"], $kind(30)["section"]], ["own", "shows"]);
$filters = [];
$terms[36] = [];
$meta[30] = [];
$meta[31] = [];
$settings = [];

$stream = djs_media_facts($media(34, "Lounge 4 Biking", $spotify));
check("Angaben: Playlist", array_intersect_key($stream, array_flip(["kind", "state", "sender", "source", "link", "play"])), ["kind" => "stream", "state" => "ok", "sender" => "Spotify", "source" => "Spotify", "link" => "https://open.spotify.com/playlist/37i9dQZF1DX0XUsuxWHRQd", "play" => "https://open.spotify.com/embed/playlist/37i9dQZF1DX0XUsuxWHRQd"]);
check("Angaben: ohne Video, Aufnahme und Playlist", djs_media_facts($media(38, "Windy", $kinds[38][0]))["state"], "none");
$posts[1][] = $media(34, "Lounge 4 Biking", $spotify);
$posts[1][] = $media(38, "Windy", $kinds[38][0]);
$posts[1][] = $media(31, "Ich bin Batman", $sfx);
$terms[34] = [new WP_Term(2, "tiere", "Tiere")];
$terms[38] = [new WP_Term(2, "tiere", "Tiere")];
check("Fehlt noch: eine Aufnahme ohne Laenge", djs_media_missing(31), ["Running time", "Film or series"]);
$attachments["https://seite1.example/wp-content/uploads/sfx/imbatman.wav"] = 2.4;
check("Fehlt noch: bei einer Playlist keine Laufzeit, bei einem Zitat die Quelle", [djs_media_missing(34), djs_media_missing(31), djs_media_missing(38)], [[], ["Film or series"], ["Video or recording"]]);
$meta[31] = ["media_source" => "The Dark Knight"];
check("Fehlt noch: Zitat mit Film", djs_media_missing(31), []);
$built = array_column(djs_media_build_entries(), null, "id");
check("Verzeichnis: Art und Zitat stehen im Eintrag", [$built[34]["section"], $built[34]["play"], $built[31]["section"], $built[31]["quote"], $built[31]["source"]], ["music", "https://open.spotify.com/embed/playlist/37i9dQZF1DX0XUsuxWHRQd", "sounds", true, "The Dark Knight"]);
$posts[1][] = $media(39, "Geheimes Zitat", $sfx, ["post_password" => "x"]);
$terms[39] = [new WP_Term(42, "tv", "TV")];
$hidden = djs_media_public_fields(get_post(39));
check("Passwort: die Art aus dem Thema, sonst nichts", [$hidden["section"], $hidden["quote"], $hidden["play"], $hidden["wave"]], ["sounds", true, "", []]);
check("Verzeichnis: ein Eintrag ohne Inhalt", $built[38]["state"], "none");
djs_media_index()->rebuild();
$counts = djs_media_section_counts("network");
check("Zahl je Art, ohne Verschwundenes und Leeres", $counts, ["shows" => 4, "films" => 0, "own" => 0, "music" => 1, "sounds" => 3]);
check("Art eines alten Eintrags ohne Angabe", [djs_media_entry_section(["kind" => "sound"]), djs_media_entry_section(["kind" => "video"])], ["sounds", "shows"]);

/* ---------- Aus dem Netzwerk ---------- */

$blog = 2;
$posts[2] = [
    $media(60, "Beats 4 Critical Mass 2024", $spotify),
    $media(61, "Tourenplaylist 2023", $spotify),
    $media(62, "Waldbrand", $video),
];
$terms += [60 => [new WP_Term(5, "beats", "Beats")], 61 => [new WP_Term(44, "mit-dem-rad", "Mit dem Rad")], 62 => [new WP_Term(43, "umwelt", "Umwelt")]];
$video_facts[62] = $facts([]);
djs_media_index()->rebuild();
$blog = 3;
check("Netzwerk: ohne Einstellung nichts", djs_media_borrowed(), []);
$settings[3]["media_network_topics"] = "Mit dem Rad, beats";
check("Netzwerk: Themen anderer Seiten, oben oder darunter, mit ihrer Adresse", [array_column(djs_media_borrowed(), "title"), array_column(djs_media_borrowed(), "url")], [["Beats 4 Critical Mass 2024", "Tourenplaylist 2023"], ["https://seite2.example/mediathek/n60/", "https://seite2.example/mediathek/n61/"]]);
$blog = 2;
$settings[2]["media_network_topics"] = "mit-dem-rad";
check("Netzwerk: die eigenen nicht doppelt", djs_media_borrowed(), []);
$blog = 1;
$settings = [];

/* ---------- Wellenformen speichern ---------- */

$bars = array_fill(0, DJS_MEDIA_WAVE_BARS, 50);
check("Wellenform geprueft: Hoehen und Laenge in ihren Grenzen", djs_media_wave_clean(["seconds" => "-3", "wave" => [140, -5, "7.9"] + $bars]), ["seconds" => 0, "wave" => [100, 0, 7] + $bars]);
check("Wellenform geprueft: was keine ist", array_map("djs_media_wave_clean", [null, "x", ["wave" => "x"], ["wave" => [1, 2]], ["wave" => ["x"] + $bars], ["wave" => [[1]] + $bars]]), array_fill(0, 6, null));
$sound = "https://seite1.example/wp-content/uploads/neu.wav";
$posts_before = $posts[$blog] ?? [];
$posts[$blog][] = $media(77, "Neu", "<!-- wp:audio --><figure class=\"wp-block-audio\"><audio controls src=\"$sound\"></audio></figure><!-- /wp:audio -->");
$posts[$blog][] = new WP_Post(["ID" => 78, "post_type" => "post", "post_title" => "Beitrag", "post_name" => "b", "post_content" => "<audio src=\"$sound\"></audio>"]);
$data = ["seconds" => 4, "wave" => $bars];
check("Wellenform: andere Datei, keine Wellenform, fremder Inhaltstyp, kein Eintrag", [djs_media_wave_save(77, $data, "https://seite1.example/alt.wav"), djs_media_wave_save(77, null), djs_media_wave_save(78, $data), djs_media_wave_save(79, $data), $meta[77] ?? null], [false, false, false, false, null]);
check("Wellenform: gespeichert steht sie am Eintrag", [djs_media_wave_save(77, $data, $sound), djs_media_wave(77, $sound)], [true, ["wave" => $bars, "seconds" => 4]]);
check("Wellenform: ohne Angabe der Datei gilt die im Eintrag (Dateien finden)", [djs_media_wave_save(77, ["seconds" => 5] + $data), djs_media_wave(77, $sound)["seconds"]], [true, 5]);
$posts[$blog] = $posts_before;

/* ---------- Dateien finden ---------- */

check("Titel aus dem Dateinamen", array_map("djs_media_scan_title", ["2023/05/IMBATMAN.wav", "sfx/log-tron_mix-4.mp3", "Schuppe – MIX 2.mp3", "wind.mp3", "über_den_wolken.ogg", "ÄRGER.WAV"]),
    ["Imbatman", "Log tron mix 4", "Schuppe – MIX 2", "Wind", "Über den wolken", "Ärger"]);
$upload = ["baseurl" => "https://seite1.example/wp-content/uploads"];
$relative = static fn(string $url): string => djs_media_scan_relative($url, $upload);
check("Pfad unter uploads", array_map($relative, [
    "https://seite1.example/wp-content/uploads/2023/05/A%20b.mp3",
    "//www.seite1.example/wp-content/uploads/x.mp3",
    "http://seite1.example/wp-content/uploads/x.mp3?v=2",
    "/wp-content/uploads/sfx/y.wav",
    "https://seite1.example/wp-content/uploads/sfx/a&amp;b.mp3",
]), ["2023/05/A b.mp3", "x.mp3", "x.mp3", "sfx/y.wav", "sfx/a&b.mp3"]);
check("Pfad unter uploads: fremde Domain, anderer Ordner", array_map($relative, ["https://andere.example/wp-content/uploads/x.mp3", "https://seite1.example/wp-content/uploads-alt/x.mp3", "https://seite1.example/wp-content/x.mp3"]), ["", "", ""]);
$upload = ["baseurl" => "https://seite1.example/wp-content/uploads/sites/2"];
check("Pfad unter uploads: Unterseite des Netzwerks", array_map(static fn(string $url): string => djs_media_scan_relative($url, $upload), ["https://seite1.example/wp-content/uploads/sites/2/z.mp3", "https://seite1.example/wp-content/uploads/z.mp3"]), ["z.mp3", ""]);

echo "$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
