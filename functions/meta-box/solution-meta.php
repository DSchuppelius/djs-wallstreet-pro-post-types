<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : solution-meta.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Admin-Oberflaeche von "Fehler und Loesungen": Angaben am Eintrag und die Liste der Eintraege.
// Welche Felder es gibt, steht in functions/solutions/fields.php.

add_action("add_meta_boxes", function (): void {
    // In der Seitenleiste: Der Block-Editor zeigt Boxen unter dem Inhalt nur in einer eingeklappten Leiste.
    add_meta_box("djs_solution_meta", esc_html__("Error and solution", DJS_POSTTYPE_PLUGIN), "djs_solution_meta_box", SOLUTION_POST_TYPE, "side", "high");
});

function djs_solution_meta_box(WP_Post $post): void { ?>
    <div class="djs-tool-fields">
        <p class="description"><?php esc_html_e("The single steps of the solution belong in the content. Message, short solution, cause and notes are placed around it by the page itself.", DJS_POSTTYPE_PLUGIN); ?></p>
        <?php djs_solution_meta()->form($post, ["tools" => "djs_solution_meta_unknown_tools"]); ?>
    </div>
<?php }

// Hinweis unter dem Feld "Passende Tools": Adressen, die nicht (mehr) in der Toolbox stehen
function djs_solution_meta_unknown_tools(WP_Post $post): void {
    $missing = array_filter(djs_solution_tool_lines($post->ID), static fn(string $url): bool => !isset(djs_tools_by_url()[djs_tools_url_key($url)]));
    if ($missing) { ?>
        <p class="djs-tool-iconnote"><?php echo esc_html(sprintf(
            /* translators: %s: list of addresses */
            __("Not found in the toolbox and therefore not shown: %s", DJS_POSTTYPE_PLUGIN), implode(", ", $missing))); ?></p>
    <?php }
}

/* -------------------------------------------------------------------------
 *  Liste der Eintraege
 * ---------------------------------------------------------------------- */

add_filter("manage_" . SOLUTION_POST_TYPE . "_posts_columns", function (array $columns): array {
    $out = [];
    foreach ($columns as $key => $label) {
        $out[$key] = $label;
        if ($key === "title") {
            $out["djs_solution_code"] = esc_html__("Error code", DJS_POSTTYPE_PLUGIN);
            $out["djs_solution_missing"] = esc_html__("Still missing", DJS_POSTTYPE_PLUGIN);
        }
    }
    return $out;
});

// Was einem Eintrag noch fehlt, damit die Uebersicht ihn gut zeigen kann: [Beschriftung, ...]
function djs_solution_missing(int $post_id): array {
    $missing = [];
    foreach (["message", "fix", "cause"] as $key) {
        if (djs_solution_get($post_id, $key) === "") {
            $missing[] = djs_solution_fields()[$key][1];
        }
    }
    if (!get_the_terms($post_id, SOLUTION_TAXONOMY)) {
        $missing[] = __("System", DJS_POSTTYPE_PLUGIN);
    }
    return $missing;
}

add_action("manage_" . SOLUTION_POST_TYPE . "_posts_custom_column", function (string $column, int $post_id): void {
    if ($column === "djs_solution_code") {
        $codes = djs_solution_codes(djs_solution_get($post_id, "code"));
        echo $codes ? "<code>" . implode("</code> <code>", array_map("esc_html", $codes)) . "</code>" : "&mdash;";
    } elseif ($column === "djs_solution_missing") {
        $missing = djs_solution_missing($post_id);
        echo $missing ? esc_html(implode(", ", $missing)) : "&mdash;";
    }
}, 10, 2);

djs_entry_area_filter(SOLUTION_POST_TYPE, SOLUTION_TAXONOMY, static fn(): string => __("All Systems", DJS_POSTTYPE_PLUGIN));
