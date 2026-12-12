<?php
/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : catalog-cache.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer den gespeicherten Katalog des Netzwerks und das gesammelte Leeren des Seiten-Caches,
 * ohne WordPress (die benutzten WordPress-Funktionen sind unten nachgebildet):
 * php tests/catalog-cache.test.php
 *   - Sortieren: dieselbe Reihenfolge wie der Vergleich je Paar, auch bei Gleichstand
 *   - Fertiger Katalog: gespeichert je Sprache, gilt fuer einen Stand des Netzwerks und einen
 *     Aufbau der Eintraege, nichts vor init, abschaltbar
 *   - Seiten-Cache: viele Aenderungen leeren einmal - beim ersten Aufruf nach der Wartezeit, ohne Cron;
 *     0 Sekunden leert sofort
 */

PHP_SAPI === "cli" or die("Nur auf der Kommandozeile.");
define("ABSPATH", __DIR__ . "/");
define("DJS_POSTTYPE_PLUGIN", "djs-wallstreet-pro-post-types");
define("DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH", dirname(__DIR__) . "/functions/");
define("TOOL_POST_TYPE", "wallstreet_tool");
define("TOOL_TAXONOMY", "wallstreet_tool_area");
define("DAY_IN_SECONDS", 86400);
define("MINUTE_IN_SECONDS", 60);

/* ---------- Nachbildungen der WordPress-Funktionen ---------- */

$actions = [];          // [Hook => [Funktion, ...]]
$fired = [];            // Namen der ausgeloesten Aktionen
$filters = [];          // [Hook => Wert], ueberschreibt den Vorgabewert
$did_init = true;
$site_options = [];
$site_transients = [];
$transients = [];
$reads = [];            // gelesene Netzwerk-Transients
$purged = 0;

function add_action(string $hook, $callback = null, ...$rest): void {
    global $actions;
    $actions[$hook][] = $callback;
}
function add_filter(...$args): void {}
function do_action(string $hook, ...$args): void {
    global $actions, $fired;
    $fired[] = $hook;
    foreach ($actions[$hook] ?? [] as $callback) {
        $callback(...$args);
    }
}
function did_action(string $hook): int {
    global $did_init;
    return $hook === "init" && $did_init ? 1 : 0;
}
function apply_filters(string $hook, $value, ...$args) {
    global $filters;
    return array_key_exists($hook, $filters) ? $filters[$hook] : $value;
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
function get_current_blog_id(): int {
    return 1;
}
function get_option(string $key, $default = false) {
    return $default;
}
function get_terms(array $args = []): array {
    return [];
}
function wp_parse_url(string $url, int $component = -1) {
    return parse_url($url, $component);
}
function get_site_option(string $key, $default = false) {
    global $site_options;
    return $site_options[$key] ?? $default;
}
function update_site_option(string $key, $value): bool {
    global $site_options;
    $site_options[$key] = $value;
    return true;
}
function get_site_transient(string $key) {
    global $site_transients, $reads;
    $reads[] = $key;
    return $site_transients[$key] ?? false;
}
function set_site_transient(string $key, $value, int $expiration = 0): bool {
    global $site_transients;
    $site_transients[$key] = $value;
    return true;
}
// Wie WordPress: die Aktion laeuft immer, auch wenn es nichts zu loeschen gibt
function delete_site_transient(string $key): bool {
    global $site_transients;
    do_action("delete_site_transient_" . $key, $key);
    $had = isset($site_transients[$key]);
    unset($site_transients[$key]);
    return $had;
}
function get_transient(string $key) {
    global $transients;
    return $transients[$key] ?? false;
}
function set_transient(string $key, $value, int $expiration = 0): bool {
    global $transients;
    $transients[$key] = $value;
    return true;
}
function get_sites(array $args = []): array {
    return [1, 2];
}
function delete_site_option(string $key): bool {
    global $site_options;
    unset($site_options[$key]);
    return true;
}
// WP-Optimize mit eingeschaltetem Seiten-Cache
function WP_Optimize(): object {
    return new class {
        public function get_page_cache(): object {
            return new class {
                public function is_enabled(): bool {
                    return true;
                }
                public function purge(): void {
                    $GLOBALS["purged"]++;
                }
            };
        }
    };
}

require dirname(__DIR__) . "/functions/tools/class-tool-icons.php";
require dirname(__DIR__) . "/functions/post-type/tool.php";
require dirname(__DIR__) . "/functions/tools/catalog.php";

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

function tool(int $blog, int $id, string $title, int $order = 0, array $extra = []): array {
    return $extra + [
        "id" => $id, "blog_id" => $blog, "title" => $title, "menu_title" => "", "text" => "", "keywords" => "",
        "url" => "https://seite$blog.example/toolbox/t$id/", "kind" => "tool", "icon" => "", "in_menu" => false,
        "order" => $order, "date" => 0, "area" => null, "sub" => null, "image" => "",
    ];
}

/* ---------- Sortieren ---------- */

// So wurde bisher verglichen: je Paar, mit Kleinschreibung bei jedem Vergleich
$pairwise = static function (array $tools): array {
    usort($tools, static fn(array $a, array $b): int => [$a["order"], mb_strtolower($a["title"])] <=> [$b["order"], mb_strtolower($b["title"])]);
    return $tools;
};
mt_srand(4711);
$titles = ["Ärmel", "apfel", "Apfel", "Zebra", "zebra", "Öl", "Mitte", "mitte", "1 Zoll", ""];
$many = [];
for ($i = 0; $i < 400; $i++) {
    $many[] = tool(1 + $i % 3, $i, $titles[mt_rand(0, count($titles) - 1)], mt_rand(0, 3));
}
check("Sortieren: wie der Vergleich je Paar (400 Tools, viele Gleichstaende)", djs_tools_sort($many), $pairwise($many));
check("Sortieren: Schluessel der Eingabe spielen keine Rolle", djs_tools_sort([7 => tool(1, 1, "b"), "x" => tool(1, 2, "a")]), [tool(1, 2, "a"), tool(1, 1, "b")]);
check("Sortieren: leer", djs_tools_sort([]), []);

/* ---------- Fertiger Katalog ---------- */

$site_options[djs_tools_index_key(1)] = ["v" => DJS_TOOLS_INDEX_VERSION, "tools" => [tool(1, 1, "Zins"), tool(1, 2, "Akku")]];
$site_options[djs_tools_index_key(2)] = ["v" => DJS_TOOLS_INDEX_VERSION, "tools" => [tool(2, 1, "Miete")]];
$ready = static fn(): array => $GLOBALS["transients"][djs_tools_ready_key("")] ?? [];
$network_reads = static fn(): int => count(array_keys($GLOBALS["reads"], DJS_TOOLS_NETWORK_CACHE, true));

$first = djs_tools_network_catalog("");
check("Katalog: alle Seiten, sortiert", array_column($first, "title"), ["Akku", "Miete", "Zins"]);
check("Katalog: fertig gespeichert", $ready()["tools"] ?? null, $first);
check("Katalog: mit Aufbau und Stand", [$ready()["v"] ?? null, $ready()["generation"] ?? null], [DJS_TOOLS_INDEX_VERSION, djs_tools_generation()]);

$reads = [];
check("Katalog: zweiter Aufruf liefert dasselbe", djs_tools_network_catalog(""), $first);
check("Katalog: ... ohne den Rohindex zu lesen", $network_reads(), 0);

// Ein Tool kommt dazu: der Index der Seite aendert sich, der Zwischenspeicher wird geleert
$site_options[djs_tools_index_key(2)]["tools"][] = tool(2, 2, "Bruch");
$before = djs_tools_generation();
delete_site_transient(DJS_TOOLS_NETWORK_CACHE);
check("Stand: aendert sich mit dem Leeren", djs_tools_generation() !== $before, true);
check("Katalog: nach einer Aenderung neu", array_column(djs_tools_network_catalog(""), "title"), ["Akku", "Bruch", "Miete", "Zins"]);

// Der Zwischenspeicher ist schon weg (abgelaufen), als sich wieder etwas aendert
unset($site_transients[DJS_TOOLS_NETWORK_CACHE]);
$site_options[djs_tools_index_key(2)]["tools"][] = tool(2, 3, "Celsius");
$before = djs_tools_generation();
delete_site_transient(DJS_TOOLS_NETWORK_CACHE);
check("Stand: aendert sich auch ohne vorhandenen Zwischenspeicher", djs_tools_generation() !== $before, true);
check("Katalog: ... und entsteht neu", array_column(djs_tools_network_catalog(""), "title"), ["Akku", "Bruch", "Celsius", "Miete", "Zins"]);

// Gespeichert mit einem aelteren Aufbau der Eintraege (Update des Plugins)
$transients[djs_tools_ready_key("")]["v"] = DJS_TOOLS_INDEX_VERSION - 1;
$transients[djs_tools_ready_key("")]["tools"] = [tool(1, 9, "veraltet")];
check("Katalog: aelterer Aufbau gilt nicht", array_column(djs_tools_network_catalog(""), "title"), ["Akku", "Bruch", "Celsius", "Miete", "Zins"]);
// Gespeichert, aber unbrauchbar
$transients[djs_tools_ready_key("")] = "kaputt";
check("Katalog: unbrauchbarer Eintrag gilt nicht", count(djs_tools_network_catalog("")), 5);
$transients[djs_tools_ready_key("")] = ["v" => DJS_TOOLS_INDEX_VERSION, "generation" => djs_tools_generation(), "tools" => "kaputt"];
check("Katalog: Eintrag ohne Liste gilt nicht", count(djs_tools_network_catalog("")), 5);

// Je Sprache ein eigener Eintrag
$filters["djs_tools_language"] = "en";
$site_options[djs_tools_index_key(1)]["tools"][0]["i18n"] = ["en" => ["title" => "Interest", "url" => "https://seite1.example/en/toolbox/t1/"]];
delete_site_transient(DJS_TOOLS_NETWORK_CACHE);
$english = djs_tools_network_catalog("en");
check("Sprache: uebersetzter Titel, neu sortiert", array_column($english, "title"), ["Akku", "Bruch", "Celsius", "Interest", "Miete"]);
check("Sprache: eigener Eintrag", [djs_tools_ready_key("en") !== djs_tools_ready_key(""), $transients[djs_tools_ready_key("en")]["tools"] ?? null], [true, $english]);
unset($filters["djs_tools_language"]);
check("Sprache: Hauptsprache bleibt, wie sie ist", array_column(djs_tools_network_catalog(""), "title"), ["Akku", "Bruch", "Celsius", "Miete", "Zins"]);
check("Schluessel: nur einfache Zeichen", djs_tools_ready_key("en_US; DROP"), DJS_TOOLS_READY_PREFIX . "en_USDROP");

// Vor init: weder lesen noch speichern
$did_init = false;
$transients = [djs_tools_ready_key("") => ["v" => DJS_TOOLS_INDEX_VERSION, "generation" => djs_tools_generation(), "tools" => [tool(1, 9, "gespeichert")]]];
check("Vor init: nicht aus dem Speicher", count(djs_tools_network_catalog("")), 5);
check("Vor init: nichts gespeichert", array_column($transients[djs_tools_ready_key("")]["tools"], "title"), ["gespeichert"]);
$did_init = true;
check("Nach init: aus dem Speicher", array_column(djs_tools_network_catalog(""), "title"), ["gespeichert"]);

// Abgeschaltet per Filter
$filters["djs_tools_cache_catalog"] = false;
check("Abgeschaltet: nicht aus dem Speicher", count(djs_tools_network_catalog("")), 5);
check("Abgeschaltet: nichts gespeichert", array_column($transients[djs_tools_ready_key("")]["tools"], "title"), ["gespeichert"]);
unset($filters["djs_tools_cache_catalog"]);

// djs_tools_catalog() nutzt ihn und merkt sich das Ergebnis fuer die Anfrage
$transients = [];
$filters["djs_tools_language"] = "";
$whole = djs_tools_catalog("network");
check("djs_tools_catalog: Netzwerk", count($whole), 5);
$transients = [];
djs_tools_catalog("network");
check("djs_tools_catalog: zweiter Aufruf ohne jeden Zugriff", $transients, []);
check("djs_tools_catalog: nur die eigene Seite", array_column(djs_tools_catalog("own"), "title"), ["Akku", "Zins"]);

/* ---------- Seiten-Cache gesammelt leeren ---------- */

$due = static fn(): int => (int) ($GLOBALS["site_options"][DJS_TOOLS_PURGE_DUE_OPTION] ?? 0);
$fired = [];
$purged = 0;
$start = time();
djs_tools_catalog_changed();
$first = $due();
djs_tools_catalog_changed();
djs_tools_catalog_changed();
check("Leeren: nach drei Aenderungen noch nichts geleert", [$purged, in_array("djs_tools_catalog_changed", $fired, true)], [0, false]);
check("Leeren: vorgemerkt in zehn Minuten", $first - $start >= 600 && $first - $start <= 602, true);
check("Leeren: weitere Aenderungen verschieben nichts", $due(), $first);
check("Leeren: haengt am Ende jedes Aufrufs", in_array("djs_tools_purge_when_due", $actions["shutdown"] ?? [], true), true);

// Aufrufe vor dem Zeitpunkt leeren nicht
do_action("shutdown");
check("Leeren: vor dem Zeitpunkt nichts", [$purged, $due()], [0, $first]);
// Der Zeitpunkt ist erreicht: der naechste Aufruf leert einmal, der uebernaechste nicht mehr
$site_options[DJS_TOOLS_PURGE_DUE_OPTION] = time() - 1;
do_action("shutdown");
do_action("shutdown");
check("Leeren: faellig - einmal geleert und gemeldet", [$purged, count(array_keys($fired, "djs_tools_catalog_changed", true))], [1, 1]);
check("Leeren: danach nichts mehr vorgemerkt", $due(), 0);
// Danach merkt die naechste Aenderung wieder vor
djs_tools_catalog_changed();
check("Leeren: naechste Aenderung merkt neu vor", [$due() > time(), $purged], [true, 1]);

$filters["djs_tools_purge_delay"] = 120;
unset($site_options[DJS_TOOLS_PURGE_DUE_OPTION]);
$start = time();
djs_tools_catalog_changed();
check("Leeren: Wartezeit einstellbar", $due() - $start >= 120 && $due() - $start <= 122, true);

$filters["djs_tools_purge_delay"] = 0;
$purged = 0;
djs_tools_catalog_changed();
check("Leeren: 0 Sekunden leert sofort, Vormerkung entfaellt", [$purged, $due()], [1, 0]);
$filters["djs_tools_purge_delay"] = -5;
djs_tools_catalog_changed();
check("Leeren: negative Wartezeit wie 0", $purged, 2);

$filters["djs_tools_purge_delay"] = 0;
$filters["djs_tools_purge_page_cache"] = false;
$fired = [];
djs_tools_catalog_changed();
check("Leeren: WP-Optimize ausgenommen, andere Caches erfahren es trotzdem", [$purged, in_array("djs_tools_catalog_changed", $fired, true)], [2, true]);

echo "$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
