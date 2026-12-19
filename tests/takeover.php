<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : takeover.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Was zu wordpress.php hinzukommt, wenn ein Test Beitraege uebernimmt (guides.test.php, media.test.php).
 */

PHP_SAPI === "cli" or die("Nur auf der Kommandozeile.");

$taken = [];       // [Post-ID => Begriffe, die es beim Uebernehmen bekommen hat]
function get_post($post): ?WP_Post {
    if ($post instanceof WP_Post) {
        return $post;
    }
    foreach ($GLOBALS["posts"][$GLOBALS["blog"]] ?? [] as $known) {
        if ($known->ID === $post) {
            return $known;
        }
    }
    return null;
}
function has_blocks(string $content): bool {
    return str_contains($content, "<!-- wp:");
}
function get_page_by_path(string $path, $output, string $type): ?WP_Post {
    foreach ($GLOBALS["posts"][$GLOBALS["blog"]] ?? [] as $post) {
        if ($post->post_type === $type && $post->post_name === $path) {
            return $post;
        }
    }
    return null;
}
function metadata_exists(string $type, int $id, string $key): bool {
    return isset($GLOBALS["meta"][$id][$key]);
}
function clean_post_cache(int $id): void {}
function get_object_taxonomies(string $type): array {
    return [];
}
function wp_set_object_terms(int $id, array $terms, string $taxonomy): void {
    $GLOBALS["taken"][$id] = $terms;
}
function wp_delete_object_term_relationships(int $id, string $taxonomy): void {
    unset($GLOBALS["taken"][$id]);
}
function djs_tool_migration_area_term(string $area, string $taxonomy): int {
    return $area !== "" ? 7 : 0;
}
function djs_tool_migration_menu_items(int $id, string $from, string $to): void {}

// Aendert Beitraege und liefert auf jede Suche dieselben (DJS_Entry_Takeover::find)
class Takeover_Wpdb extends Fake_Wpdb {
    public string $term_relationships = "wp_term_relationships";
    public string $term_taxonomy = "wp_term_taxonomy";
    public string $terms = "wp_terms";
    public function __construct(private array $found = []) {
    }
    public function update(string $table, array $data, array $where): int {
        $post = get_post($where["ID"]);
        foreach ($data as $key => $value) {
            $post->$key = $value;
        }
        return 1;
    }
    public function prepare(string $sql, ...$args): string {
        return $sql;
    }
    public function get_col(string $sql): array {
        return $this->found;
    }
}
