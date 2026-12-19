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
require $functions . "post-type/media.php";
require $functions . "media/catalog.php";
require $functions . "meta-box/media-meta.php";
require $functions . "media/migration.php";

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

$one = $media(1, "Klima in Not", $video);
check("Angaben: nie geprueft", array_intersect_key(djs_media_facts($one), array_flip(["kind", "state", "seconds", "source", "link"])), ["kind" => "video", "state" => "unknown", "seconds" => 0, "source" => "ZDF", "link" => "https://www.zdf.de/x"]);
$video_facts[1] = $facts(["until" => "2026-12-19"]);
check("Angaben: des Anbieters", array_diff_key(djs_media_facts($one), ["link" => 1]), ["kind" => "video", "state" => "ok", "seconds" => 2640, "sender" => "ZDF", "source" => "Terra X", "until" => "2026-12-19", "file" => "", "text" => "Text des ZDF."]);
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
$video_facts[1] = $facts([]);

$file = "https://seite1.example/wind.mp3";
$sound = $media(2, "Wind", '<audio src="' . $file . '"></audio>');
$meta[2] = ["_djs_media_wave" => json_encode(["file" => md5($file), "seconds" => 61, "wave" => array_fill(0, 44, 50)])];
check("Aufnahme: Laenge aus der Wellenform", array_intersect_key(djs_media_facts($sound), array_flip(["kind", "state", "seconds", "file", "source"])), ["kind" => "sound", "state" => "ok", "seconds" => 61, "source" => "", "file" => $file]);
$attachments[$file] = 63.4;
check("Aufnahme: was WordPress beim Hochladen gelesen hat, geht vor", djs_media_facts($sound)["seconds"], 63);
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
check("Zeile: verschwunden geht der Frist vor", djs_media_facts_line(["source" => "ZDF", "sender" => "ZDF", "kind" => "video", "file" => "", "link" => "x", "seconds" => 0, "state" => "gone", "until" => "2026-01-01"]), "ZDF, no longer available");

$migrated = [];
$actions["djs_media_migrated"] = [static function (int $id) use (&$migrated): void { $migrated[] = $id; }];
check("Uebernehmen", djs_media_migrate_post(20, "Satire"), true);
check("Uebernehmen: Typ, Thema, alte Adresse, Inhalt", [$post->post_type, $taken[20], $meta[20]["_djs_media_old_path"], $post->post_content === $content, $migrated], [MEDIA_POST_TYPE, [7], "blog/beitrag", true, [20]]);
check("Weiterleitung: alte Adresse", djs_tool_redirect_for_request("blog/beitrag"), "https://seite1.example/mediathek/beitrag/");
check("Zuruecktun", [djs_media_revert_post(20), $post->post_type, isset($meta[20]["_djs_media_old_path"]), $post->post_content === $content], [true, "post", false, true]);
check("Zuruecktun: nur, was uebernommen wurde", djs_media_revert_post(1), "Not an entry taken over from a post.");
check("Fehlt noch: neue Adresse, Laufzeit, Thema", [djs_media_missing(1), djs_media_missing(6), djs_media_missing(50)], [[], ["New address"], ["Video or recording", "Topic"]]);

echo "$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
