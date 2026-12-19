<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : solutions.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer "Fehler und Loesungen", ohne WordPress (die benutzten WordPress-Funktionen sind unten
 * nachgebildet): php tests/solutions.test.php
 *   - Felder: Bereinigung je Art, Speichern mit Backslashes, leere entfallen
 *   - Nachschlage-Tools: Muster und Fehlercodes (Faelle in tests/lookup-cases.json, wie im Browser)
 *   - Verzeichnis (DJS_Network_Index): bauen, ueber alle Seiten lesen, andere Fassungen, verwerfen;
 *     der Seiten-Cache wird nur bei einer Aenderung geleert
 *   - Katalog: passwortgeschuetzte Eintraege ohne Angaben, Systeme, weitere Eintraege, Uebersetzungen,
 *     gemeinsame Uebersicht
 *   - Strukturierte Daten: mit Passwort keine Angaben, auch nicht die Quelle
 *   - Suche: Meldung und Fehlercode in Feldern, Passwort und Ausschluss
 *   - Weiterleitungen: alte Adresse eines Beitrags samt Kommentarseiten und Feed
 *   - Einstellungen: nur bekannte Werte
 */

PHP_SAPI === "cli" or die("Nur auf der Kommandozeile.");
define("ABSPATH", __DIR__ . "/");
define("DJS_POSTTYPE_PLUGIN", "djs-wallstreet-pro-post-types");
define("DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH", dirname(__DIR__) . "/functions/");
define("TOOL_POST_TYPE", "wallstreet_tool");
define("TOOL_TAXONOMY", "wallstreet_tool_area");
define("SOLUTION_POST_TYPE", "wallstreet_solution");
define("SOLUTION_TAXONOMY", "wallstreet_solution_system");
define("DJS_TOOL_OPTIONS", "wallstreet_pro_options");
define("DAY_IN_SECONDS", 86400);
define("MINUTE_IN_SECONDS", 60);
define("OBJECT", "OBJECT");

/* ---------- Nachbildungen der WordPress-Funktionen ---------- */

$actions = [];
$priorities = [];       // [Hook => [Prioritaet, ...]]
$filters = [];          // [Hook => Funktion]
$blog = 1;
$settings = [];         // [Blog => [Schluessel => Wert]]
$posts = [];            // [Blog => [WP_Post, ...]]
$meta = [];             // [Post-ID => [Schluessel => Wert]]
$terms = [];            // [Post-ID => [WP_Term, ...]]
$site_options = [];
$site_transients = [];

class WP_Post {
    public int $ID = 0;
    public string $post_type = SOLUTION_POST_TYPE;
    public string $post_title = "";
    public string $post_name = "";
    public string $post_password = "";
    public string $post_excerpt = "";
    public string $post_content = "";
    public int $post_author = 1;
    public string $post_date = "2026-01-01";
    public string $post_modified_gmt = "2026-12-01 00:00:00";
    public function __construct(array $fields = []) {
        foreach ($fields as $key => $value) {
            $this->$key = $value;
        }
    }
}
class WP_Term {
    public int $parent = 0;
    public function __construct(public int $term_id, public string $slug, public string $name, public string $description = "") {
    }
}
class WP_Query {
}
class PostTypes_Plugin_Setup {
    public static function instance(): self {
        return new self();
    }
    public function get(string $key) {
        return $GLOBALS["settings"][$GLOBALS["blog"]][$key] ?? "";
    }
    public function __get($key) {
        return $key === "solution_archive_title" ? "Errors & Solutions" : "";
    }
}

function add_action(string $hook, $callback = null, int $priority = 10, ...$rest): void {
    $GLOBALS["actions"][$hook][] = $callback;
    $GLOBALS["priorities"][$hook][] = $priority;
}
function add_filter(...$args): void {}
function do_action(string $hook, ...$args): void {
    foreach ($GLOBALS["actions"][$hook] ?? [] as $callback) {
        $callback(...$args);
    }
}
function did_action(string $hook): int {
    return $hook === "init" ? 1 : 0;
}
function apply_filters(string $hook, $value, ...$args) {
    return isset($GLOBALS["filters"][$hook]) ? $GLOBALS["filters"][$hook]($value, ...$args) : $value;
}
function __(string $text, string $domain = ""): string {
    return $text;
}
function is_multisite(): bool {
    return true;
}
function get_main_site_id(): int {
    return 1;
}
function is_main_site(): bool {
    return $GLOBALS["blog"] === 1;
}
function get_current_blog_id(): int {
    return $GLOBALS["blog"];
}
function get_sites(array $args = []): array {
    return [1, 2, 3];
}
function get_option(string $key, $default = false) {
    return $key === DJS_TOOL_OPTIONS ? $GLOBALS["settings"][$GLOBALS["blog"]] ?? [] : $default;
}
function get_site_option(string $key, $default = false) {
    return $GLOBALS["site_options"][$key] ?? $default;
}
function update_site_option(string $key, $value): bool {
    $GLOBALS["site_options"][$key] = $value;
    return true;
}
function delete_site_option(string $key): bool {
    unset($GLOBALS["site_options"][$key]);
    return true;
}
function get_site_transient(string $key) {
    return $GLOBALS["site_transients"][$key] ?? false;
}
function set_site_transient(string $key, $value, int $expiration = 0): bool {
    $GLOBALS["site_transients"][$key] = $value;
    return true;
}
function delete_site_transient(string $key): bool {
    unset($GLOBALS["site_transients"][$key]);
    return true;
}
function get_transient(string $key) {
    return false;
}
function set_transient(...$args): bool {
    return true;
}
function wp_slash($value) {
    return is_string($value) ? addslashes($value) : $value;
}
function get_post_meta(int $id, string $key = "", bool $single = false) {
    return $GLOBALS["meta"][$id][$key] ?? "";
}
// Wie WordPress: nimmt eine Ebene Backslashes weg
function update_post_meta(int $id, string $key, $value): bool {
    $GLOBALS["meta"][$id][$key] = is_string($value) ? stripslashes($value) : $value;
    return true;
}
function delete_post_meta(int $id, string $key): bool {
    unset($GLOBALS["meta"][$id][$key]);
    return true;
}
function wp_check_invalid_utf8(string $text): string {
    return mb_check_encoding($text, "UTF-8") ? $text : "";
}
function esc_url_raw(string $url, ?array $protocols = null): string {
    return preg_match("~^https?://[^\s\"'<>]+$~i", $url) ? $url : "";
}
function wp_parse_url(string $url, int $component = -1) {
    return parse_url($url, $component);
}
function home_url(string $path = ""): string {
    return "https://seite" . $GLOBALS["blog"] . ".example" . $path;
}
function trailingslashit(string $url): string {
    return rtrim($url, "/") . "/";
}
function user_trailingslashit(string $url): string {
    return trailingslashit($url);
}
function add_query_arg(string $key, string $value, string $url): string {
    return $url . (str_contains($url, "?") ? "&" : "?") . $key . "=" . $value;
}
function get_post_type_archive_link(string $type): string {
    return home_url("/loesungen/");
}
function wp_specialchars_decode(string $text, int $flags = 0): string {
    return htmlspecialchars_decode($text, $flags);
}
function wp_strip_all_tags(string $text): string {
    return trim(strip_tags($text));
}
function strip_shortcodes(string $text): string {
    return $text;
}
function wpautop(string $text): string {
    return $text;
}
function get_bloginfo(string $key): string {
    return "Seite " . $GLOBALS["blog"];
}
function get_the_title(WP_Post $post): string {
    return $post->post_title;
}
function get_permalink($post): string {
    foreach ($GLOBALS["posts"][$GLOBALS["blog"]] ?? [] as $known) {
        if ($known->ID === ($post instanceof WP_Post ? $post->ID : $post)) {
            return home_url("/loesungen/" . $known->post_name . "/");
        }
    }
    return "";
}
function get_post_time(string $format, bool $gmt, WP_Post $post): int {
    return strtotime($post->post_date . " UTC");
}
function get_post_modified_time(string $format, bool $gmt, WP_Post $post): string {
    return "2026-12-01";
}
function get_the_author_meta(string $key, int $id): string {
    return "Autor";
}
function get_the_post_thumbnail_url(WP_Post $post, string $size) {
    return false;
}
function get_the_terms(int $id, string $taxonomy) {
    return $taxonomy === SOLUTION_TAXONOMY ? $GLOBALS["terms"][$id] ?? false : false;
}
function get_terms(array $args = []): array {
    return [];
}
function get_term_meta(int $id, string $key, bool $single = false): string {
    return ["1" => "laptop", "2" => ""][$id] ?? "";
}
function get_ancestors(int $id, string $type, string $kind = ""): array {
    return $id === 5 ? [1] : [];
}
function get_term(int $id, string $taxonomy): WP_Term {
    return new WP_Term($id, "windows", "Windows");
}
function get_posts(array $args): array {
    if (isset($args["meta_key"])) {
        $ids = [];
        foreach ($GLOBALS["posts"][$GLOBALS["blog"]] ?? [] as $post) {
            if ($post->post_type === $args["post_type"] && get_post_meta($post->ID, $args["meta_key"]) === $args["meta_value"]) {
                $ids[] = $post->ID;
            }
        }
        return $ids;
    }
    return array_values(array_filter($GLOBALS["posts"][$GLOBALS["blog"]] ?? [], static fn(WP_Post $post): bool => $post->post_type === $args["post_type"]));
}
function absint($value): int {
    return abs((int) $value);
}
function sanitize_title(string $text): string {
    return trim((string) preg_replace("/[^a-z0-9]+/", "-", strtolower($text)), "-");
}
function sanitize_text_field(string $text): string {
    return trim(strip_tags($text));
}
function wp_kses_post(string $text): string {
    return (string) preg_replace("~<script\b.*?</script>~is", "", $text);
}

// Nur was djs_solution_search_sql() braucht
class Fake_Wpdb {
    public string $posts = "wp_posts";
    public string $postmeta = "wp_postmeta";
    public function esc_like(string $text): string {
        return addcslashes($text, "_%\\");
    }
    public function prepare(string $sql, ...$args): string {
        return vsprintf(str_replace("%s", "'%s'", $sql), array_map(static fn($value): string => addslashes((string) $value), $args));
    }
}
$wpdb = new Fake_Wpdb();

$functions = dirname(__DIR__) . "/functions/";
require $functions . "plugin/settings-fields.php";
require $functions . "tools/class-tool-icons.php";
require $functions . "post-type/tool.php";
require $functions . "tools/catalog.php";
require $functions . "tools/redirects.php";
require $functions . "solutions/fields.php";
require $functions . "post-type/solution.php";
require $functions . "solutions/catalog.php";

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

/* ---------- Felder ---------- */

foreach ([
    ["message", "Signing Key <deb@sury.org> 50 %08\r\nzweite\x00 Zeile ", "Signing Key <deb@sury.org> 50 %08\nzweite Zeile"],
    ["message", "\xff\xfe", ""],
    ["message", ["kein", "Text"], ""],
    ["message", str_repeat("ä", 1200), str_repeat("ä", 1000)],
    ["service", "Outlook\n 2021\t", "Outlook 2021"],
    ["code", " 0x80070005, Ereignis 5 ", "0x80070005, Ereignis 5"],
    ["checked", "2026-12-19", "2026-12-19"],
    ["checked", "2026-02-30", ""],
    ["checked", "19.12.2026", ""],
    ["origin", "own", "own"],
    ["origin", "fremd", ""],
    ["source_url", " https://example.org/a ", "https://example.org/a"],
    ["source_url", "javascript:alert(1)", ""],
    ["source_url", "https://example.org/" . str_repeat("a", 500), ""],
    ["unbekannt", "x", ""],
] as $n => [$key, $value, $expected]) {
    check("Feld $key (" . ($n + 1) . ")", djs_solution_sanitize($key, $value), $expected);
}

djs_solution_save(9, ["message" => 'Pfad C:\Windows\System32 und "x"', "fix" => "`net stop`", "tools" => ""]);
check("Speichern: Backslashes und Anfuehrungszeichen bleiben", djs_solution_get(9, "message"), 'Pfad C:\Windows\System32 und "x"');
check("Speichern: leere Angaben entfallen", array_keys($meta[9]), ["solution_message", "solution_fix"]);
djs_solution_save(9, ["fix" => " "]);
check("Speichern: geleert heisst weg, nicht genannte bleiben", array_keys($meta[9]), ["solution_message"]);
check("Codes: der erste zaehlt", djs_solution_codes(" 0x709 ,, Ereignis 5,"), ["0x709", "Ereignis 5"]);
check("Codes: leer", djs_solution_codes(""), []);

/* ---------- Fehlercodes ---------- */

check("Codes: getrennt, leere entfallen", djs_solution_codes("Ereignis 4012, , 0x80070005"), ["Ereignis 4012", "0x80070005"]);
$filters["djs_tools_language"] = static fn(): string => "en";
check("Codes: das Wort vor einer Ereignisnummer in der Sprache der Seite", djs_solution_codes("Ereignis 4012, Ereignis-ID: 7, Event 9, 0x80070005, Ereignis"), ["Event 4012", "Event 7", "Event 9", "0x80070005", "Ereignis"]);
unset($filters["djs_tools_language"]);

/* ---------- Nachschlage-Tools ---------- */

$tool = static fn(int $id, string $slug): array => [
    "id" => $id, "blog_id" => 1, "title" => $slug, "menu_title" => "", "text" => "", "keywords" => "", "url" => "https://seite1.example/toolbox/$slug/",
    "kind" => "tool", "icon" => "", "in_menu" => false, "order" => 0, "date" => 0, "area" => null, "sub" => null, "image" => "",
];
$site_options[djs_tools_index_key(1)] = ["v" => DJS_TOOLS_INDEX_VERSION, "tools" => array_map($tool, [1, 2, 3], array_values(djs_solution_lookups()))];
$site_options[djs_tools_index_key(1)]["tools"][1]["i18n"] = ["en" => ["title" => "Explain", "url" => "https://en.seite1.example/toolbox/explain-smtp-code/"]];
$site_options[djs_tools_index_key(2)] = ["v" => DJS_TOOLS_INDEX_VERSION, "tools" => []];
$site_options[djs_tools_index_key(3)] = ["v" => DJS_TOOLS_INDEX_VERSION, "tools" => []];
foreach (json_decode((string) file_get_contents(__DIR__ . "/lookup-cases.json"), true)["cases"] as [$text, $slug]) {
    check("Nachschlagen: \"$text\"", djs_solution_lookup_for($text)["tool"]["title"] ?? "", $slug);
}
$meta[20] = ["solution_code" => "0x80070005", "solution_tools" => "/toolbox/smtp-fehlercode-erklaeren/\nhttps://fremd.example/x/"];
check("Passende Tools: eingetragene, unbekannte entfallen", array_column(djs_solution_tools(20), "title"), ["smtp-fehlercode-erklaeren"]);
$meta[20]["solution_tools"] = "https://en.seite1.example/toolbox/explain-smtp-code/";
check("Passende Tools: auch unter der Adresse einer Uebersetzung", array_column(djs_solution_tools(20), "title"), ["smtp-fehlercode-erklaeren"]);
$meta[20]["solution_tools"] = "https://fremd.example/x/";
check("Passende Tools: sonst das zum Fehlercode", array_column(djs_solution_tools(20), "title"), ["windows-fehlercode-entschluesseln"]);

/* ---------- Verzeichnis ---------- */

$windows = new WP_Term(1, "windows", "Windows");
$posts = [
    1 => [
        new WP_Post(["ID" => 1, "post_title" => "Drucker &amp; Spooler", "post_name" => "drucker", "post_date" => "2026-03-01"]),
        new WP_Post(["ID" => 2, "post_title" => "Geheim", "post_name" => "geheim", "post_password" => "x", "post_date" => "2026-02-01", "post_content" => "Interna"]),
        new WP_Post(["ID" => 3, "post_title" => "Ohne System", "post_name" => "ohne", "post_date" => "2026-01-01", "post_content" => "<p>Ein ganzer Satz mit genug Text, damit daraus ein Kurztext wird.</p>"]),
    ],
    2 => [
        new WP_Post(["ID" => 1, "post_title" => "Outlook", "post_name" => "outlook", "post_date" => "2026-04-01"]),
        new WP_Post(["ID" => 4, "post_title" => "Debian", "post_name" => "debian", "post_date" => "2025-04-01"]),
    ],
];
$meta = [
    1 => ["solution_message" => "Fehler `0709`", "solution_code" => "0709", "solution_fix" => "Wert `x` setzen.", "solution_checked" => "2026-05-05"],
    2 => ["solution_message" => "interner Rechnername", "solution_code" => "0x1", "solution_fix" => "Kennwort", "solution_cause" => "c", "solution_keywords" => "k"],
];
$terms = [1 => [$windows], 2 => [$windows]];

$index = djs_solutions_index();
check("Verzeichnis: angemeldet", DJS_Network_Index::all()["solutions"] ?? null, $index);
check("Verzeichnis: nennt seinen Inhaltstyp", $index->post_type(), SOLUTION_POST_TYPE);
$due = static fn(): bool => isset($GLOBALS["site_options"][DJS_TOOLS_PURGE_DUE_OPTION]);
$own = $index->entries();
check("Verzeichnis: baut sich beim ersten Zugriff", array_column($own, "title"), ["Drucker & Spooler", "Geheim", "Ohne System"]);
check("Verzeichnis: der Seiten-Cache wird vorgemerkt", $due(), true);
check("Eintrag: Angaben", array_intersect_key($own[0], array_flip(["code", "fix", "text", "url", "checked", "blog_id", "site"])), [
    "code" => "0709", "fix" => "Wert `x` setzen.", "text" => "Wert x setzen.", "blog_id" => 1, "site" => "Seite 1",
    "url" => "https://seite1.example/loesungen/drucker/", "checked" => "2026-05-05",
]);
check("Eintrag: Stand ist sonst die letzte Aenderung", $own[2]["checked"], "2026-12-01");
check("Eintrag: ohne kurze Loesung der Anfang des Texts, \"fix\" bleibt leer", [$own[2]["fix"], str_starts_with($own[2]["text"], "Ein ganzer Satz")], ["", true]);
check("Passwort: keine einzige Angabe im Verzeichnis", array_filter(array_intersect_key($own[1], array_flip(["message", "code", "service", "fix", "cause", "keywords", "text"]))), []);
check("Passwort: auch nicht irgendwo im Index", (bool) preg_match("/Rechnername|Kennwort|Interna/", json_encode($site_options[$index->key()])), false);

unset($site_options[DJS_TOOLS_PURGE_DUE_OPTION]);
$index->rebuild();
check("Verzeichnis: unveraendert gebaut - Seiten-Cache bleibt", $due(), false);
$meta[1]["solution_code"] = "709";
$index->rebuild();
check("Verzeichnis: 0709 und 709 sind verschieden", $due(), true);

// Seite 2 baut ihren Index selbst, Seite 3 hat noch eine andere Fassung
$blog = 2;
$settings[2] = ["solution_archive_title" => "Hilfe"];
$terms = [1 => [new WP_Term(5, "outlook", "Outlook")], 4 => [new WP_Term(7, "linux", "Linux")]];
$second = $index->rebuild();
check("System: Kette von der obersten Ebene", [$second[0]["area"]["slug"], $second[0]["sub"]["slug"] ?? null], ["windows", "outlook"]);
$site_options[$index->key(3)] = ["v" => 999, "site" => [], "entries" => [["title" => "andere Fassung"]]];
$blog = 1;
$titles = static fn(array $entries): array => array_column($entries, "title");
check("Netzwerk: alle Seiten, andere Fassungen nicht", $titles($index->network()), ["Drucker & Spooler", "Geheim", "Ohne System", "Outlook", "Debian"]);
check("Netzwerk: Angaben einer Seite", $index->site(2)["title"] ?? "", "Hilfe");
check("Netzwerk: Seite ohne Index", $index->site(8), []);
$index->drop([2]);
check("Verwerfen: die Seite fehlt, bis sie neu baut", $titles($index->network()), ["Drucker & Spooler", "Geheim", "Ohne System"]);
$blog = 2;
$index->rebuild();
$blog = 1;

$GLOBALS["actions"]["shutdown"] = [];
$index->schedule();
$index->schedule();
check("Vormerken: ein Neubau je Aufruf", count($actions["shutdown"]), 1);

/* ---------- Katalog ---------- */

check("Katalog: nur die eigene Seite, neueste zuerst", $titles(djs_solutions_catalog("own")), ["Drucker & Spooler", "Geheim", "Ohne System"]);
$network = djs_solutions_catalog("network");
check("Katalog: Netzwerk, neueste zuerst", $titles($network), ["Outlook", "Drucker & Spooler", "Geheim", "Ohne System", "Debian"]);
$systems = djs_solutions_by_system($network);
check("Systeme: nach Namen, ohne System zuletzt", array_column($systems, "name", "slug"), ["linux" => "Linux", "windows" => "Windows", DJS_SOLUTIONS_NO_SYSTEM => "Other"]);
check("Systeme: gleicher Kurzname ist dasselbe System", $titles($systems["windows"]["entries"]), ["Outlook", "Drucker & Spooler", "Geheim"]);
check("Systeme: Symbol der Schrift, sonst das Standard-Symbol", [$systems["windows"]["icon"], $systems["linux"]["icon"]], ["laptop", djs_solution_default_icon()]);
check("Name des Systems: der genaueste Begriff", djs_solutions_system_name($network[0]), "Outlook");
check("Name des Systems: ohne System leer", djs_solutions_system_name($network[3]), "");

$settings[1]["solution_catalog_scope"] = "network";
check("Weitere Eintraege: gleicher Begriff zuerst, ohne sich selbst", $titles(djs_solutions_related(1)), ["Geheim", "Outlook"]);
check("Weitere Eintraege: begrenzt", count(djs_solutions_related(1, 1)), 1);
check("Weitere Eintraege: ohne System keine", djs_solutions_related(3), []);

check("Gemeinsame Uebersicht: auf der Hauptseite keine", djs_solutions_hub(), []);
$blog = 2;
check("Gemeinsame Uebersicht: erst, wenn die Hauptseite das Netzwerk zeigt", djs_solutions_hub(), []);
$blog = 1;
$index->rebuild();
$blog = 2;
check("Gemeinsame Uebersicht: Adresse und Titel der Hauptseite", djs_solutions_hub(), ["url" => "https://seite1.example/loesungen/", "title" => "Errors & Solutions"]);
check("Gemeinsame Uebersicht: der mitgelieferte Titel steht nicht im Verzeichnis, er folgt der Sprache des Lesers", $index->site(1)["title"], "");
$settings[2]["solution_hub"] = "own";
check("Gemeinsame Uebersicht: abschaltbar", djs_solutions_hub(), []);
$blog = 1;

// Uebersetzungen: das Plugin fuer Mehrsprachigkeit liefert sie ueber die Filter des Verzeichnisses
$filters["djs_network_index_i18n"] = static fn(array $i18n, WP_Post $post): array => in_array($post->ID, [1, 2], true)
    ? ["en" => ["title" => "Printer", "url" => "https://seite1.example/en/loesungen/drucker/", "message" => "Error", "fix" => "Set the value.", "keywords" => "print"]]
    : $i18n;
$filters["djs_network_index_site_i18n"] = static fn(): array => ["en" => ["archive" => "https://seite1.example/en/loesungen/", "title" => "Fixes"]];
$built = $index->rebuild();
check("Uebersetzung: im Verzeichnis", $built[0]["i18n"]["en"]["fix"] ?? "", "Set the value.");
check("Uebersetzung: Passwort - nur Titel und Adresse", array_keys($built[1]["i18n"]["en"]), ["title", "url"]);
$filters["djs_tools_language"] = static fn(): string => "en";
$english = djs_solutions_catalog("own");
check("Uebersetzung: Felder der Sprache", [$english[0]["title"], $english[0]["fix"], $english[0]["lang"]], ["Printer", "Set the value.", "en"]);
check("Uebersetzung: Kurztext ohne kurze Loesung, ohne Fassung der Sprache", djs_solution_summary($posts[1][2], 155), "Ein ganzer Satz mit genug Text, damit daraus ein Kurztext wird.");
$site_options[$index->key(1)]["entries"][2]["i18n"] = ["en" => ["title" => "Other", "text" => "A whole sentence."]];
check("Uebersetzung: Kurztext aus der Fassung der Sprache", djs_solution_summary($posts[1][2], 155), "A whole sentence.");
check("Uebersetzung: ohne eigenen Text der urspruengliche", [$english[0]["text"], $english[2]["title"], $english[2]["lang"]], ["Wert x setzen.", "Ohne System", ""]);
check("Uebersetzung: die Suche kennt auch das Original", $english[0]["keywords"], "print Drucker & Spooler Fehler `0709`");
$blog = 2;
$settings[2] = [];
check("Uebersetzung: gemeinsame Uebersicht", djs_solutions_hub(), ["url" => "https://seite1.example/en/loesungen/", "title" => "Fixes"]);
$blog = 1;
$filters = [];

/* ---------- Strukturierte Daten ---------- */

$meta[1] += ["solution_origin" => "source", "solution_source_url" => "https://quelle.example/geheim"];
$meta[2] += ["solution_origin" => "source", "solution_source_url" => "https://quelle.example/geheim"];
$schema = djs_solution_schema($posts[1][0]);
check("Strukturierte Daten: Fehler, kurze Loesung, Quelle", [$schema["about"], $schema["description"], $schema["isBasedOn"], $schema["isAccessibleForFree"]],
    [["@type" => "Thing", "name" => "709", "description" => "Fehler 0709"], "Wert x setzen.", "https://quelle.example/geheim", true]);
$schema = djs_solution_schema($posts[1][1]);
check("Strukturierte Daten: mit Passwort keine Angabe", [array_intersect_key($schema, ["about" => 1, "description" => 1, "isBasedOn" => 1]), $schema["keywords"] ?? "", $schema["isAccessibleForFree"]], [[], "", false]);

/* ---------- Suche ---------- */

$sql = djs_solution_search_sql(" AND (titel)", ["0x709", "100%"]);
check("Suche: die von WordPress bleibt", str_starts_with($sql, " AND ((1=1  AND (titel)) OR ("), true);
check("Suche: jedes Wort muss vorkommen", substr_count($sql, "EXISTS (SELECT 1"), 2);
check("Suche: Meldung und Code", [str_contains($sql, "'solution_message'"), str_contains($sql, "'solution_code'")], [true, true]);
check("Suche: Platzhalter im Suchwort maskiert", str_contains($sql, addslashes("%100\\%%")), true);
check("Suche: nicht in Eintraegen mit Passwort", str_contains($sql, "wp_posts.post_password = ''"), true);
check("Suche: Ausschluss ueberlaesst sie WordPress", djs_solution_search_sql(" AND x", ["a", "-b"]), " AND x");
check("Suche: ohne Suchwoerter unveraendert", [djs_solution_search_sql("", ["a"]), djs_solution_search_sql(" AND x", [])], ["", " AND x"]);

/* ---------- Weiterleitungen ---------- */

$meta[1]["_djs_solution_old_path"] = "allgemein/drucker";
$new = "https://seite1.example/loesungen/drucker/";
foreach (["allgemein/drucker" => $new, "allgemein/drucker/comment-page-2" => $new, "allgemein/drucker/feed" => $new . "feed/",
    "allgemein/drucker/feed/atom" => $new . "feed/", "allgemein/drucker/embed" => $new, "allgemein/anderes" => "", "drucker" => "", "feed" => ""] as $path => $target) {
    check("Weiterleitung: /$path", djs_tool_redirect_for_request($path), $target);
}
// Kurzname einer weiteren Sprache: Der Filter nennt den Pfad der Hauptsprache
$filters["djs_tool_redirect_path"] = static fn(string $path): string => str_replace("printer", "drucker", $path);
check("Weiterleitung: uebersetzter Kurzname", djs_tool_redirect_for_request("allgemein/printer/comment-page-2"), $new);
unset($filters["djs_tool_redirect_path"]);
check("Weiterleitung: vor der Umleitung zur Hauptsprache (Plugin fuer Mehrsprachigkeit, Prioritaet 1)", min($priorities["template_redirect"]), 0);

/* ---------- Einstellungen ---------- */

$sections = [["title" => "", "fields" => [
    "view" => ["select", "", "", ["search" => "", "log" => ""]], "slug" => ["slug", "", ""], "open" => ["checkbox", "", ""], "count" => ["number", "", ""],
    "intro" => ["textarea", "", ""], "title" => ["text", "", ""],
]]];
check("Einstellungen: geprueft uebernommen", djs_settings_apply($sections, ["view" => "log", "slug" => "Meine Lösungen", "open" => "1", "count" => "-3", "intro" => "<b>a</b><script>x</script>", "title" => "<i>T</i>", "fremd" => "x"], ["bleibt" => 1]),
    ["bleibt" => 1, "view" => "log", "slug" => "meine-l-sungen", "open" => true, "count" => 3, "intro" => "<b>a</b>", "title" => "T"]);
$titles = [["title" => "", "fields" => ["solution_archive_title" => ["text", "", ""], "solution_help_text" => ["text", "", ""]]]];
check("Einstellungen: der mitgelieferte Text wird nicht gespeichert, er folgt der Sprache", djs_settings_apply($titles, ["solution_archive_title" => " Errors & Solutions"], ["solution_archive_title" => "Fehler"]), ["solution_help_text" => ""]);
check("Einstellungen: eigener Text und leerer Titel bleiben", [djs_settings_apply($titles, ["solution_archive_title" => "Pannen"], [])["solution_archive_title"], djs_settings_apply($titles, [], [])["solution_archive_title"]], ["Pannen", ""]);
check("Einstellungen: Unbekanntes faellt auf die erste Wahl, leere Adresse aendert nichts", djs_settings_apply($sections, ["view" => "window", "slug" => " "], ["slug" => "loesungen"]),
    ["slug" => "loesungen", "view" => "search", "open" => false, "count" => 1, "intro" => "", "title" => ""]);

echo "$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
