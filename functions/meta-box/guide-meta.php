<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : guide-meta.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Admin-Oberflaeche der Ratgeber: Angaben am Eintrag mit den erkannten Schritten und die Liste der Ratgeber.
// Welche Felder es gibt, steht in functions/guides/fields.php.

add_action("add_meta_boxes", function (): void {
    // In der Seitenleiste: Der Block-Editor zeigt Boxen unter dem Inhalt nur in einer eingeklappten Leiste.
    add_meta_box("djs_guide_meta", esc_html__("Guide", DJS_POSTTYPE_PLUGIN), "djs_guide_meta_box", GUIDE_POST_TYPE, "side", "high");
});

function djs_guide_meta_box(WP_Post $post): void {
    $guide = trim($post->post_content) !== "" ? djs_guide_read($post) : null; ?>
    <div class="djs-tool-fields">
        <details<?php echo $guide && $guide["steps"] ? "" : " open"; ?>>
            <summary><?php esc_html_e("How to write a guide", DJS_POSTTYPE_PLUGIN); ?></summary>
            <ul class="djs-guide-help">
                <li><?php esc_html_e("Every subheading becomes a step. The page sets the numbers itself.", DJS_POSTTYPE_PLUGIN); ?></li>
                <li><?php esc_html_e("A section \"Das brauchst du\", \"Werkzeug\" or \"Voraussetzungen\" before the first step becomes the list of things to have ready.", DJS_POSTTYPE_PLUGIN); ?></li>
                <li><?php esc_html_e("A link to a tool of the toolbox unfolds the tool within the step.", DJS_POSTTYPE_PLUGIN); ?></li>
                <li><?php esc_html_e("A paragraph \"Notieren: New IP address; Valid until (Datum)\" becomes fields to fill in. After a label in brackets: (Datum), (Zahl) or choices (A / B).", DJS_POSTTYPE_PLUGIN); ?></li>
                <li><?php echo wp_kses(sprintf(
                    /* translators: %s: a CSS class */
                    __("Sections like \"Fazit\" are no steps. For any other heading enter the CSS class %s.", DJS_POSTTYPE_PLUGIN), "<code>" . DJS_Guide_Text::NO_STEP_CLASS . "</code>"), ["code" => []]); ?></li>
            </ul>
        </details>
        <?php if ($guide) { ?>
            <div class="djs-tool-field">
                <h3><?php esc_html_e("Recognised steps (as last saved)", DJS_POSTTYPE_PLUGIN); ?></h3>
                <?php djs_guide_outline($guide); ?>
            </div>
        <?php }
        djs_guide_meta()->form($post); ?>
    </div>
<?php }

/* -------------------------------------------------------------------------
 *  Liste der Ratgeber
 * ---------------------------------------------------------------------- */

add_filter("manage_" . GUIDE_POST_TYPE . "_posts_columns", function (array $columns): array {
    $out = [];
    foreach ($columns as $key => $label) {
        $out[$key] = $label;
        if ($key === "title") {
            $out["djs_guide_steps"] = esc_html__("Steps", DJS_POSTTYPE_PLUGIN);
            $out["djs_guide_missing"] = esc_html__("Still missing", DJS_POSTTYPE_PLUGIN);
        }
    }
    return $out;
});

// Was einem Ratgeber noch fehlt, damit die Uebersicht ihn gut zeigen kann: [Beschriftung, ...]
function djs_guide_missing(int $post_id): array {
    $post = get_post($post_id);
    $missing = [];
    if (!$post instanceof WP_Post || !djs_guide_read($post)["steps"]) {
        $missing[] = __("Steps", DJS_POSTTYPE_PLUGIN);
    }
    if (!get_the_terms($post_id, GUIDE_TAXONOMY)) {
        $missing[] = __("Area", DJS_POSTTYPE_PLUGIN);
    }
    return $missing;
}

add_action("manage_" . GUIDE_POST_TYPE . "_posts_custom_column", function (string $column, int $post_id): void {
    if ($column === "djs_guide_steps") {
        $post = get_post($post_id);
        $count = $post instanceof WP_Post ? count(djs_guide_read($post)["steps"]) : 0;
        echo $count ? esc_html(number_format_i18n($count)) : "&mdash;";
    } elseif ($column === "djs_guide_missing") {
        $missing = djs_guide_missing($post_id);
        echo $missing ? esc_html(implode(", ", $missing)) : "&mdash;";
    }
}, 10, 2);

djs_entry_area_filter(GUIDE_POST_TYPE, GUIDE_TAXONOMY, static fn(): string => __("All Areas", DJS_POSTTYPE_PLUGIN));
