<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : tool-icons.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Symbolnamen der Tools und Bereiche, ohne WordPress (die benutzten WordPress-Funktionen
 * sind unten nachgebildet): php tests/tool-icons.test.php
 *   - DJS_Tool_Icons: Bereinigung und Aufloesung (Faelle in tests/icon-cases.json, wie im Editor)
 *   - Daten: Namen der Schrift, Ersatztabelle, Auswahl und Standard-Symbole passen zueinander
 *   - Katalog: Bereich mit Symbol, Indexe anderer Seiten aufgeloest, Symbol je Bereich zusammengefuehrt
 *   - Admin: Hinweis zu fremden Namen
 */

PHP_SAPI === "cli" or die("Nur auf der Kommandozeile.");
define("ABSPATH", __DIR__ . "/");
define("DJS_POSTTYPE_PLUGIN", "djs-wallstreet-pro-post-types");
define("DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH", dirname(__DIR__) . "/functions/");
define("TOOL_POST_TYPE", "wallstreet_tool");
define("TOOL_TAXONOMY", "wallstreet_tool_area");
define("SOLUTION_POST_TYPE", "wallstreet_solution");
define("SOLUTION_TAXONOMY", "wallstreet_solution_system");
define("GUIDE_POST_TYPE", "wallstreet_guide");
define("GUIDE_TAXONOMY", "wallstreet_guide_area");
define("MEDIA_POST_TYPE", "wallstreet_media");
define("MEDIA_TAXONOMY", "wallstreet_media_topic");

/* ---------- Nachbildungen der WordPress-Funktionen ---------- */

$term_meta = [];   // [Term-ID => [Schluessel => Wert]]
$main_blog = 1;
$current_blog = 1;

class WP_Term {
    public int $term_id = 0;
    public string $slug = "";
    public string $name = "";
    public string $description = "";
    public int $parent = 0;
    public function __construct(int $id, string $slug, string $name) {
        $this->term_id = $id;
        $this->slug = $slug;
        $this->name = $name;
    }
}

function add_action(...$args): void {}
function add_filter(...$args): void {}
function apply_filters(string $hook, $value, ...$args) {
    return $value;
}
function __(string $text, string $domain = ""): string {
    return $text;
}
function wp_strip_all_tags(string $text): string {
    return trim(strip_tags($text));
}
function get_term_meta(int $term_id, string $key, bool $single = false) {
    global $term_meta;
    return $term_meta[$term_id][$key] ?? "";
}
function is_multisite(): bool {
    return true;
}
function get_main_site_id(): int {
    global $main_blog;
    return $main_blog;
}
function get_current_blog_id(): int {
    global $current_blog;
    return $current_blog;
}
function get_option(string $key, $default = false) {
    return $default;
}
$site_options = []; // Netzwerk-Optionen (Index je Seite)
$site_transients = [];
function get_site_option(string $key, $default = false) {
    global $site_options;
    return $site_options[$key] ?? $default;
}
function get_site_transient(string $key) {
    global $site_transients;
    return $site_transients[$key] ?? false;
}
function set_site_transient(string $key, $value, int $expiration = 0): bool {
    global $site_transients;
    $site_transients[$key] = $value;
    return true;
}
function get_sites(array $args = []): array {
    return [1, 2];
}
define("DAY_IN_SECONDS", 86400);

require dirname(__DIR__) . "/functions/tools/class-tool-icons.php";
require dirname(__DIR__) . "/functions/post-type/tool.php";
require dirname(__DIR__) . "/functions/tools/catalog.php";
require dirname(__DIR__) . "/functions/meta-box/tool-meta.php";

$failed = 0;
$passed = 0;
function check(string $name, $actual, $expected): void {
    global $failed, $passed;
    if ($actual === $expected) {
        $passed++;
        return;
    }
    $failed++;
    echo "FEHLER: $name\n  erwartet: " . var_export($expected, true) . "\n  erhalten: " . var_export($actual, true) . "\n";
}

/* ---------- Bereinigung und Aufloesung: gemeinsame Faelle mit dem Editor ---------- */

$fixture = json_decode((string) file_get_contents(__DIR__ . "/icon-cases.json"), true);
check("Faelle lesbar", is_array($fixture["clean"] ?? null) && is_array($fixture["cases"] ?? null), true);
foreach ($fixture["clean"] as [$input, $expected]) {
    check("clean(" . json_encode($input) . ")", DJS_Tool_Icons::clean($input), $expected);
}
foreach ($fixture["cases"] as [$input, $expected]) {
    check("resolve(" . json_encode($input) . ")", DJS_Tool_Icons::resolve($input), $expected);
}
// Zweiter Aufruf aus dem Zwischenspeicher: dasselbe Ergebnis
check("resolve zweimal", DJS_Tool_Icons::resolve("pulmonology"), "air");

/* ---------- Daten ---------- */

$names = DJS_Tool_Icons::names();
check("Schrift: mehr als 2000 Namen", count($names) > 2000, true);
$sorted = $names;
sort($sorted, SORT_STRING);
check("Schrift: sortiert", $names, $sorted);
check("Schrift: nur a-z 0-9 _", array_values(array_filter($names, static fn(string $n): bool => !preg_match('~^[a-z0-9_]+$~', $n))), []);

$aliases = DJS_Tool_Icons::aliases();
check("Ersatz: nicht leer", count($aliases) > 100, true);
check("Ersatz: Schluessel bereinigt", array_keys(array_filter($aliases, static fn($to, $from): bool => DJS_Tool_Icons::clean((string) $from) !== (string) $from, ARRAY_FILTER_USE_BOTH)), []);
check("Ersatz: kein Schluessel, den die Schrift kennt", array_keys(array_filter($aliases, static fn($to, $from): bool => DJS_Tool_Icons::known((string) $from), ARRAY_FILTER_USE_BOTH)), []);
// sonst haengt das Ergebnis davon ab, ob der Name mit oder ohne Unterstriche kommt
$squashed = array_flip(array_map(static fn(string $n): string => str_replace("_", "", $n), $names));
check("Ersatz: kein Schluessel gleicht ohne Unterstriche einem Namen der Schrift", array_keys(array_filter($aliases, static fn($to, $from): bool => isset($squashed[str_replace("_", "", (string) $from)]), ARRAY_FILTER_USE_BOTH)), []);
check("Ersatz: jedes Ziel in der Schrift", array_values(array_unique(array_filter($aliases, static fn(string $to): bool => !DJS_Tool_Icons::known($to)))), []);
// Jede Aufloesung landet in der Schrift
$sample = array_merge(array_keys($aliases), array_map(static fn(string $k): string => "fa-" . str_replace("_", "-", $k), array_keys($aliases)));
check("Ersatz: Aufloesung immer in der Schrift", array_values(array_filter($sample, static fn(string $n): bool => !DJS_Tool_Icons::known(DJS_Tool_Icons::resolve($n)))), []);

check("Auswahl: jedes Symbol in der Schrift", array_values(array_filter(djs_tool_icon_choices(), static fn(string $n): bool => !DJS_Tool_Icons::known($n))), []);
check("Auswahl: keins doppelt", count(djs_tool_icon_choices()), count(array_unique(djs_tool_icon_choices())));
check("Standard Rechner in der Schrift", DJS_Tool_Icons::known(djs_tool_default_icon(DJS_TOOL_KIND_TOOL)), true);
check("Standard Tabelle in der Schrift", DJS_Tool_Icons::known(djs_tool_default_icon(DJS_TOOL_KIND_DATA)), true);

/* ---------- Katalog ---------- */

$term_meta = [7 => [DJS_TOOL_AREA_ICON_META => "cardiology"], 8 => [DJS_TOOL_AREA_ICON_META => "gibt_es_nicht"]];
$entry = djs_tools_area_entry(new WP_Term(7, "gesundheit", "Gesundheit"));
check("Bereich: Symbol aufgeloest", $entry["icon"] ?? null, "monitor_heart");
check("Bereich ohne Symbol: kein Feld", array_key_exists("icon", djs_tools_area_entry(new WP_Term(9, "mathe", "Mathe"))), false);
check("Bereich mit unbekanntem Symbol: kein Feld", array_key_exists("icon", djs_tools_area_entry(new WP_Term(8, "x", "X"))), false);

// Index einer anderen Seite, noch mit einer aelteren Fassung gebaut
$old = djs_tools_resolve_icons([
    "icon" => "falightbulb",
    "area" => ["slug" => "a", "name" => "A", "icon" => "pulmonology"],
    "sub" => ["slug" => "b", "name" => "B", "icon" => "gibt_es_nicht"],
]);
check("Index: Tool-Symbol aufgeloest", $old["icon"], "lightbulb");
check("Index: Bereichssymbol aufgeloest", $old["area"]["icon"], "air");
check("Index: unbekanntes Unterbereichssymbol entfaellt", array_key_exists("icon", $old["sub"]), false);
$none = djs_tools_resolve_icons(["area" => null, "sub" => null]);
check("Index: ohne Symbol und Bereich", [$none["icon"], $none["area"], $none["sub"]], ["", null, null]);

// Zwischenspeicher des Netzwerks aus den Indexen der Seiten: alle Symbole aufgeloest
$site_options = [
    djs_tools_index_key(1) => ["v" => DJS_TOOLS_INDEX_VERSION, "tools" => [["icon" => "calculate", "area" => null, "sub" => null]]],
    djs_tools_index_key(2) => ["v" => 10, "tools" => [["icon" => "fasatellitedish", "area" => ["slug" => "a", "name" => "A", "icon" => "mode_fan"], "sub" => null]]],
];
$network = djs_tools_network_index();
check("Netzwerk: Symbole aller Seiten aufgeloest", array_map(static fn(array $t): array => [$t["icon"], $t["area"]["icon"] ?? null], $network), [["calculate", null], ["satellite_alt", "hvac"]]);
check("Netzwerk: so zwischengespeichert", $site_transients[DJS_TOOLS_NETWORK_CACHE] ?? null, $network);

function tool_in(int $blog, ?array $area, string $icon = ""): array {
    return ["blog_id" => $blog, "area" => $area, "sub" => null, "icon" => $icon, "title" => "t", "kind" => DJS_TOOL_KIND_TOOL];
}
$area = static fn(string $icon = ""): array => ["slug" => "haus", "name" => "Haus", "desc" => ""] + ($icon !== "" ? ["icon" => $icon] : []);

$main_blog = 1;
$by = djs_tools_by_area([tool_in(2, $area("roofing")), tool_in(1, $area("home")), tool_in(3, $area("grass"))]);
check("Bereiche: Symbol der Hauptseite gewinnt", $by["haus"]["icon"], "home");
$by = djs_tools_by_area([tool_in(2, $area()), tool_in(1, $area()), tool_in(3, $area("grass")), tool_in(4, $area("roofing"))]);
check("Bereiche: sonst der erste Fund", $by["haus"]["icon"], "grass");
$by = djs_tools_by_area([tool_in(2, $area("roofing")), tool_in(1, $area())]);
check("Bereiche: Hauptseite ohne Symbol loescht keins", $by["haus"]["icon"], "roofing");
$by = djs_tools_by_area([tool_in(1, $area(), "calculate")]);
check("Bereiche: ohne Symbol leer (das Theme nimmt das erste Tool)", $by["haus"]["icon"], "");
$by = djs_tools_by_area([tool_in(1, null)]);
check("Bereiche: Sonstige ohne Symbol", $by[DJS_TOOLS_NO_AREA]["icon"], "");

/* ---------- Admin: Hinweis zu fremden Namen ---------- */

check("Hinweis: bekannter Name", djs_tool_icon_note("calculate"), "");
check("Hinweis: nur Schreibweise", djs_tool_icon_note(" Monitor Heart "), "");
check("Hinweis: leer", djs_tool_icon_note(""), "");
check("Hinweis: ersetzt", djs_tool_icon_note("pulmonology"), '"pulmonology" is not in the icon font. It will be saved as "air".');
check("Hinweis: unbekannt", djs_tool_icon_note("gibt_es_nicht"), '"gibt_es_nicht" is not in the icon font. Without a known name the default is used.');

echo ($failed ? "FEHLGESCHLAGEN" : "OK") . ": $passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
