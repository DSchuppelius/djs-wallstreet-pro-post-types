<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : wordpress.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Nachbildung der WordPress-Funktionen fuer die Tests der Inhaltstypen mit Netzwerk-Verzeichnis
 * (solutions.test.php, guides.test.php, media.test.php) samt check(). Drei Seiten: https://seite1.example bis seite3.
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
define("GUIDE_POST_TYPE", "wallstreet_guide");
define("GUIDE_TAXONOMY", "wallstreet_guide_area");
define("MEDIA_POST_TYPE", "wallstreet_media");
define("MEDIA_TAXONOMY", "wallstreet_media_topic");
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
const TYPE_PATHS = [SOLUTION_POST_TYPE => "loesungen", GUIDE_POST_TYPE => "ratgeber", MEDIA_POST_TYPE => "mediathek", "post" => "blog"];

class WP_Post {
    public int $ID = 0;
    public string $post_type = SOLUTION_POST_TYPE;
    public string $post_title = "";
    public string $post_name = "";
    public string $post_password = "";
    public string $post_status = "publish";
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
        return ["solution_archive_title" => "Errors & Solutions", "guide_archive_title" => "Guides", "media_archive_title" => "Media Library"][$key] ?? "";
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
    return home_url("/" . TYPE_PATHS[$type] . "/");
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
            return home_url("/" . TYPE_PATHS[$known->post_type] . "/" . $known->post_name . "/");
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
    return $taxonomy !== TOOL_TAXONOMY ? $GLOBALS["terms"][$id] ?? false : false;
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
// Wie in WordPress: leer bleibt leer, ein gueltiger Wert kommt unveraendert zurueck, sonst nichts (null)
function sanitize_hex_color($color) {
    if ($color === "") {
        return "";
    }
    return preg_match('|^#([A-Fa-f0-9]{3}){1,2}$|', $color) ? $color : null;
}
// Typ eines Anhangs: $GLOBALS["mime_types"] = [ID => Typ]
function get_post_mime_type($post = null) {
    return $GLOBALS["mime_types"][(int) $post] ?? false;
}

// Nur was djs_entry_search_sql() braucht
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
