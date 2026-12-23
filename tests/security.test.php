<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : security.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Sicherheitskorrekturen aus 1.24.3, ohne WordPress (die benutzten WordPress-Funktionen
 * sind unten nachgebildet): php tests/security.test.php
 *   - Portfolio-Kategorien: kein Aendern/Loeschen ueber $_POST beim Laden der Seite
 *   - Strukturierte Daten (JSON-LD): kein Wert kann das <script> beenden
 *   - Metaboxen: nur der eigene, per Nonce abgeschickte Beitrag wird beschrieben
 *   - Layout-Manager: nur bekannte Abschnittsnamen
 *   - Passwortgeschuetzte Tools: ohne Kurztext und Suchbegriffe; Textauszug maskiert
 *   - Aufrufzaehler: Drossel je Netz und Tool
 */

PHP_SAPI === "cli" or die("Nur auf der Kommandozeile.");
define("ABSPATH", __DIR__ . "/");
define("DJS_POSTTYPE_PLUGIN", "djs-wallstreet-pro-post-types");
define("MINUTE_IN_SECONDS", 60);
define("HOUR_IN_SECONDS", 3600);
define("DAY_IN_SECONDS", 86400);
define("CLIENT_POST_TYPE", "wallstreet_client");
define("PARTNER_POST_TYPE", "wallstreet_partner");
define("PORTFOLIO_POST_TYPE", "wallstreet_portfolio");
define("SERVICE_POST_TYPE", "wallstreet_service");
define("SLIDER_POST_TYPE", "wallstreet_slider");
define("TEAM_POST_TYPE", "wallstreet_team");
define("TESTIMONIAL_POST_TYPE", "wallstreet_testi");
define("TOOL_POST_TYPE", "wallstreet_tool");
define("PORTFOLIO_TAXONOMY", "portfolio_categories");
define("TOOL_TAXONOMY", "wallstreet_tool_area");

/* ---------- Nachbildungen der WordPress-Funktionen ---------- */

$calls = [];        // [Funktionsname, Argumente] aller aufgezeichneten Aufrufe
$filters = [];      // [Hook => [Callback, ...]]
$meta = [];         // [Post-ID => [Schluessel => Wert]]
$transients = [];
$cache = [];
$can = true;        // Ergebnis von current_user_can
$ext_cache = false; // wp_using_ext_object_cache
$post_types = [];   // [Post-ID => Inhaltstyp]

function record(string $name, array $args): void {
    global $calls;
    $calls[] = [$name, $args];
}
function called(string $name): int {
    global $calls;
    return count(array_filter($calls, static fn(array $call): bool => $call[0] === $name));
}

class WP_Post {
    public int $ID = 0;
    public string $post_type = TOOL_POST_TYPE;
    public string $post_password = "";
    public string $post_excerpt = "";
    public string $post_content = "";
    public string $post_modified_gmt = "2026-12-11 00:00:00";
    public function __construct(array $fields = []) {
        foreach ($fields as $key => $value) {
            $this->$key = $value;
        }
    }
}
class Plugin_Customizer {
}
class PostTypes_Plugin_Setup {
    public static function instance(): self {
        return new self();
    }
    public function get(string $key) {
        return "";
    }
}

function add_action(string $hook, $callback, int $priority = 10, int $args = 1): void {
    global $filters;
    $filters[$hook][] = $callback;
}
function add_filter(string $hook, $callback, int $priority = 10, int $args = 1): void {
    add_action($hook, $callback, $priority, $args);
}
function apply_filters(string $hook, $value, ...$args) {
    return $value;
}
function esc_html__(string $text, string $domain = ""): string {
    return $text;
}
function esc_html(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES, "UTF-8");
}
function wp_strip_all_tags(string $text, bool $remove_breaks = false): string {
    return trim(strip_tags($text));
}
function strip_shortcodes(string $text): string {
    return $text;
}
function wpautop(string $text): string {
    return "<p>" . $text . "</p>";
}
function wp_json_encode($data, int $flags = 0, int $depth = 512) {
    return json_encode($data, $flags, $depth);
}
function wp_unslash($value) {
    return is_string($value) ? stripslashes($value) : $value;
}
function sanitize_key(string $key): string {
    return preg_replace("/[^a-z0-9_\\-]/", "", strtolower($key));
}
function sanitize_text_field(string $text): string {
    return trim(preg_replace("/[\r\n\t ]+/", " ", strip_tags($text)));
}
// Wie in WordPress: leer bleibt leer, ein gueltiger Wert kommt unveraendert zurueck, sonst nichts (null)
function sanitize_hex_color($color) {
    if ($color === "") {
        return "";
    }
    return preg_match('|^#([A-Fa-f0-9]{3}){1,2}$|', $color) ? $color : null;
}
function register_taxonomy(...$args): void {
}
function get_terms(...$args): array {
    return [(object) ["term_id" => 1]];
}
function wp_insert_term(...$args) {
    record("wp_insert_term", $args);
    return ["term_id" => 2];
}
function wp_update_term(...$args) {
    record("wp_update_term", $args);
    return [];
}
function update_option(...$args): bool {
    record("update_option", $args);
    return true;
}
function delete_option(...$args): bool {
    record("delete_option", $args);
    return true;
}
function wp_is_post_autosave($post_id) {
    return false;
}
function wp_is_post_revision($post_id) {
    return false;
}
// Ein Nonce ist hier gueltig, wenn er "ok:" plus der Aktion lautet.
function wp_verify_nonce($nonce, $action) {
    return $nonce === sanitize_key("ok:" . $action) ? 1 : false;
}
function current_user_can(string $capability, ...$args): bool {
    global $can;
    return $can;
}
function get_post_type($post_id) {
    global $post_types;
    return $post_types[(int) $post_id] ?? false;
}
function get_post_meta(int $post_id, string $key = "", bool $single = false) {
    global $meta;
    return $meta[$post_id][$key] ?? "";
}
function update_post_meta(int $post_id, string $key, $value): bool {
    global $meta;
    record("update_post_meta", [$post_id, $key, $value]);
    $meta[$post_id][$key] = $value;
    return true;
}
function get_post($post = null) {
    return $post instanceof WP_Post ? $post : null;
}
function post_password_required($post = null): bool {
    return false;
}
function wp_hash(string $data, string $scheme = "auth"): string {
    return hash_hmac("md5", $data, "geheimer-schluessel-" . $scheme);
}
function get_current_blog_id(): int {
    return 1;
}
function wp_using_ext_object_cache() {
    global $ext_cache;
    return $ext_cache;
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
function wp_cache_add($key, $value, string $group = "", int $expire = 0): bool {
    global $cache;
    if (isset($cache[$group][$key])) {
        return false;
    }
    $cache[$group][$key] = $value;
    return true;
}

require dirname(__DIR__) . "/functions/taxonomies/taxonomies.php";
require dirname(__DIR__) . "/functions/post-type/tool.php";
require dirname(__DIR__) . "/functions/tools/catalog.php";
require dirname(__DIR__) . "/functions/tools/hits.php";
require dirname(__DIR__) . "/functions/meta-box/post-meta.php";
require dirname(__DIR__) . "/functions/customizer/customizer-posttypes.php";
require dirname(__DIR__) . "/functions/customizer/childs/customizer-layout.php";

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

/* ---------- Portfolio-Kategorien ---------- */

$calls = [];
$_POST = ["tag_ID" => "5", "action" => "x", "taxonomy" => "x", "name" => "Hacked", "slug" => "weg", "description" => "<a href=\"https://evil.example\">Login</a>"];
create_portfolio_taxonomy();
check("Kategorie: kein wp_update_term aus \$_POST", called("wp_update_term"), 0);
$_POST = ["tag_ID" => "1", "action" => "delete-tag"];
create_portfolio_taxonomy();
check("Kategorie: kein delete_option aus \$_POST", called("delete_option"), 0);
$_POST = [];

/* ---------- Strukturierte Daten ---------- */

$evil = "Rechner </script><img src=x onerror=alert(1)> & <!-- x";
$tag = djs_tool_json_ld_tag(["name" => $evil, "url" => "https://example.de/toolbox/a/"]);
check("JSON-LD: genau ein </script> am Ende", substr_count(strtolower($tag), "</script"), 1);
check("JSON-LD: kein < und > im JSON", preg_match('/[<>]/', substr($tag, strlen('<script type="application/ld+json">'), -strlen("</script>\n"))), 0);
check("JSON-LD: kein <!-- im JSON", str_contains($tag, "<!--"), false);
$json = substr($tag, strlen('<script type="application/ld+json">'), -strlen("</script>\n"));
check("JSON-LD: Inhalt unveraendert lesbar", json_decode($json, true)["name"] ?? null, $evil);
check("JSON-LD: Umlaute bleiben lesbar", str_contains(djs_tool_json_ld_tag(["name" => "Größe"]), "Größe"), true);

/* ---------- Metaboxen ---------- */

$post_types = [10 => SLIDER_POST_TYPE, 99 => SLIDER_POST_TYPE, 20 => TEAM_POST_TYPE];
$meta = [99 => ["slider_button_link" => "https://example.de/"]];
$can = true;

// Eigener Beitrag 10 gespeichert (z. B. per Mehrfachaktion), im Formular aber post_ID 99 (fremd)
$calls = [];
$_POST = ["post_ID" => "99", "wallstreet_meta_nonce" => "ok:wallstreet_meta_save_10", "slider_button_link" => "https://evil.example/login", "slider_title" => "T"];
wallstreet_meta_save(10);
check("Metabox: fremder Beitrag bleibt unberuehrt", $meta[99]["slider_button_link"], "https://example.de/");
check("Metabox: eigener Beitrag erhaelt die Werte", $meta[10]["slider_button_link"] ?? null, "https://evil.example/login");

// Nonce eines anderen Beitrags gilt nicht
$calls = [];
$_POST = ["wallstreet_meta_nonce" => "ok:wallstreet_meta_save_10", "slider_button_link" => "https://evil.example/"];
wallstreet_meta_save(99);
check("Metabox: Nonce eines anderen Beitrags", called("update_post_meta"), 0);

// Ohne Nonce (Schnellbearbeitung, REST, Papierkorb) wird nichts geschrieben
$calls = [];
$_POST = ["slider_button_link" => "https://evil.example/"];
wallstreet_meta_save(99);
check("Metabox: ohne Nonce", called("update_post_meta"), 0);

// Ohne Recht am Beitrag
$calls = [];
$can = false;
$_POST = ["wallstreet_meta_nonce" => "ok:wallstreet_meta_save_99", "slider_button_link" => "https://evil.example/"];
wallstreet_meta_save(99);
check("Metabox: ohne edit_post", called("update_post_meta"), 0);
$can = true;

// Kaestchen ohne Haken: aus; fehlendes Textfeld: bleibt stehen; Schraegstriche wie gesendet
$meta[20] = ["fb_meta_save_chkbx" => "on", "designation_meta_save" => "Chef", "fb_meta_save" => "x"];
$_POST = ["wallstreet_meta_nonce" => "ok:wallstreet_meta_save_20", "fb_meta_save" => "O\\'Brien"];
wallstreet_meta_save(20);
check("Metabox: Kaestchen ohne Haken ist aus", $meta[20]["fb_meta_save_chkbx"], "");
check("Metabox: fehlendes Textfeld bleibt", $meta[20]["designation_meta_save"], "Chef");
check("Metabox: wp_unslash", $meta[20]["fb_meta_save"], "O'Brien");

// Farbfeld (Bildhintergrund der Services): nur Hex-Farben, "Leeren" und Unsinn heissen keine Farbe
$post_types[30] = SERVICE_POST_TYPE;
$meta[30] = ["service_image_bg" => "#123456", "service_readmore_text" => "Mehr"];
$_POST = ["wallstreet_meta_nonce" => "ok:wallstreet_meta_save_30", "service_image_bg" => " #20364B "];
wallstreet_meta_save(30);
check("Metabox: Farbe wird gespeichert", $meta[30]["service_image_bg"], "#20364B");
check("Metabox: anderes Feld des Services bleibt", $meta[30]["service_readmore_text"], "Mehr");
$_POST = ["wallstreet_meta_nonce" => "ok:wallstreet_meta_save_30", "service_image_bg" => "#abc"];
wallstreet_meta_save(30);
check("Metabox: Kurzform der Farbe", $meta[30]["service_image_bg"], "#abc");
foreach (["red", "#12345", "#1234567", "#12345g", "url(x)", "#fff;background:url(x)", "#fff\"><b>"] as $bad) {
    $_POST = ["wallstreet_meta_nonce" => "ok:wallstreet_meta_save_30", "service_image_bg" => $bad];
    wallstreet_meta_save(30);
    check("Metabox: keine Farbe aus " . $bad, $meta[30]["service_image_bg"], "");
}
$meta[30]["service_image_bg"] = "#123456";
$_POST = ["wallstreet_meta_nonce" => "ok:wallstreet_meta_save_30", "service_image_bg" => ""];
wallstreet_meta_save(30);
check("Metabox: Leeren entfernt die Farbe", $meta[30]["service_image_bg"], "");
$meta[30]["service_image_bg"] = "#123456";
$_POST = ["wallstreet_meta_nonce" => "ok:wallstreet_meta_save_30"];
wallstreet_meta_save(30);
check("Metabox: fehlendes Farbfeld bleibt", $meta[30]["service_image_bg"], "#123456");
$_POST = [];

/* ---------- Layout-Manager ---------- */

check("Layout: bekannte Namen in Reihenfolge", djs_sanitize_front_page_sections("team, service,blog"), "team,service,blog");
check("Layout: Unbekanntes und Doppeltes faellt weg", djs_sanitize_front_page_sections('service" onmouseover="alert(1),team,team,x'), "team");
check("Layout: leer", djs_sanitize_front_page_sections(""), "");

/* ---------- Passwortgeschuetzte Tools ---------- */

$meta[30] = ["_djs_tool_keywords" => "geheim, intern"];
$open = new WP_Post(["ID" => 30, "post_excerpt" => "Ein offener Kurztext."]);
$locked = new WP_Post(["ID" => 30, "post_excerpt" => "Ein geheimer Kurztext.", "post_password" => "pw"]);
check("Geschuetzt: ohne Text und Suchbegriffe", djs_tool_public_fields($locked), ["text" => "", "keywords" => ""]);
check("Offen: Text und Suchbegriffe", djs_tool_public_fields($open), ["text" => "Ein offener Kurztext.", "keywords" => "geheim, intern"]);
$i18n = ["en" => ["title" => "Calc", "text" => "Secret text", "keywords" => "secret", "url" => "https://example.de/en/a/"], "fr" => ["title" => "Calc"]];
check("Geschuetzt: Sprachfelder ohne Text und Suchbegriffe", djs_tool_public_i18n($locked, $i18n), ["en" => ["title" => "Calc", "text" => "", "keywords" => "", "url" => "https://example.de/en/a/"], "fr" => ["title" => "Calc"]]);
check("Offen: Sprachfelder unveraendert", djs_tool_public_i18n($open, $i18n), $i18n);

// Textauszug aus dem Fliesstext: HTML-Kuerzel werden nicht zu echtem HTML. Doppelt kodiert, weil
// einfach kodiertes "&lt;img&gt;" schon beim Entfernen der Tags aus dem Textinhalt verschwindet.
$excerpt_filter = $filters["get_the_excerpt"][0];
$content = new WP_Post(["ID" => 31, "post_content" => "<p>Ein Rechner &amp;lt;img src=x onerror=alert(1)&amp;gt; fuer alle Faelle.</p>"]);
$excerpt = $excerpt_filter("", $content);
check("Textauszug: kein echtes <img", str_contains($excerpt, "<img"), false);
check("Textauszug: Text bleibt (maskiert)", str_contains($excerpt, "&lt;img src=x onerror=alert(1)&gt;"), true);

/* ---------- Aufrufzaehler ---------- */

check("Netz: IPv4", djs_tools_hits_network("203.0.113.5"), "203.0.113.5");
check("Netz: IPv6 gleiches /64", djs_tools_hits_network("2001:db8:1:2::1"), djs_tools_hits_network("2001:db8:1:2:ffff::9"));
check("Netz: IPv6 anderes /64", djs_tools_hits_network("2001:db8:1:2::1") === djs_tools_hits_network("2001:db8:1:3::1"), false);
check("Netz: ungueltig", djs_tools_hits_network("kaputt"), "");

// Gedrosselt wird nur fuer Besucheradressen - die Beispiele muessen in jeder PHP-Version als oeffentlich
// gelten. Die Bereiche fuer Dokumentation (2001:db8::/32, 198.51.100.0/24 ...) stuft PHP bis 8.2 als
// reserviert ein, ab 8.3 nicht mehr; mit ihnen schlug die Drossel unter 8.0 bis 8.2 nie an.
foreach ([false, true] as $ext_cache) {
    $transients = [];
    $cache = [];
    $label = $ext_cache ? "Objekt-Cache" : "Transient";
    check("Drossel ($label): erster Aufruf zaehlt", djs_tools_hits_throttled(5, "2a01:4f8:1:2::1"), false);
    check("Drossel ($label): gleiches Netz, gleiches Tool", djs_tools_hits_throttled(5, "2a01:4f8:1:2::77"), true);
    check("Drossel ($label): anderes Tool", djs_tools_hits_throttled(6, "2a01:4f8:1:2::1"), false);
    check("Drossel ($label): anderes Netz", djs_tools_hits_throttled(5, "8.8.8.8"), false);
    check("Drossel ($label): anderes Netz, zweiter Aufruf", djs_tools_hits_throttled(5, "8.8.8.8"), true);
}
// Weder Punkt (IPv4) noch Doppelpunkt (IPv6): Im Schluessel steht nur der Hash
check("Drossel: keine IP-Adresse im Schluessel", (bool) preg_grep("/[.:]/", array_keys($transients)), false);

// Hinter einem Proxy ohne Filter djs_tools_hits_client_ip haben alle Besucher dieselbe private oder
// Loopback-Adresse - dort darf nicht gedrosselt werden, sonst zaehlt jedes Tool nur einmal je Fenster.
check("Besucheradresse: oeffentliche IPv4", djs_tools_hits_is_client_address("8.8.8.8"), true);
check("Besucheradresse: oeffentliche IPv6", djs_tools_hits_is_client_address("2a01:4f8::1"), true);
foreach (["10.0.0.5", "172.20.0.1", "192.168.251.94", "127.0.0.1", "169.254.1.1", "::1", "fd00::1", "fe80::1", "", "kaputt"] as $proxy) {
    check("Keine Besucheradresse: '$proxy'", djs_tools_hits_is_client_address($proxy), false);
}
foreach ([false, true] as $ext_cache) {
    $transients = [];
    $cache = [];
    $label = $ext_cache ? "Objekt-Cache" : "Transient";
    check("Drossel ($label): Proxy-Adresse, erster Aufruf", djs_tools_hits_throttled(5, "192.168.251.94"), false);
    check("Drossel ($label): Proxy-Adresse, zweiter Aufruf zaehlt auch", djs_tools_hits_throttled(5, "192.168.251.94"), false);
}

echo "$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
