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

function djs_solution_meta_box(WP_Post $post): void {
    wp_nonce_field("djs_solution_meta_" . $post->ID, "djs_solution_meta_nonce"); ?>
    <div class="djs-tool-fields">
        <p class="description"><?php esc_html_e("The single steps of the solution belong in the content. Message, short solution, cause and notes are placed around it by the page itself.", DJS_POSTTYPE_PLUGIN); ?></p>
        <?php foreach (djs_solution_fields() as $key => $field) {
            djs_solution_meta_field($post, $key, $field);
        } ?>
    </div>
<?php }

function djs_solution_meta_field(WP_Post $post, string $key, array $field): void {
    [$type, $label, $help, $max] = $field;
    $id = "djs_solution_" . $key;
    $name = "djs_solution[" . $key . "]";
    $value = djs_solution_get($post->ID, $key);
    $described = $help !== "" ? ' aria-describedby="' . esc_attr($id . "-desc") . '"' : ""; ?>
        <div class="djs-tool-field">
            <label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
            <?php if ($type === "textarea") { ?>
                <textarea class="large-text<?php echo $key === "message" ? " code" : ""; ?>" rows="<?php echo in_array($key, ["message", "cause"], true) ? 4 : 3; ?>" name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($id); ?>" maxlength="<?php echo (int) $max; ?>"<?php echo $described; ?>><?php echo esc_textarea($value); ?></textarea>
            <?php } elseif ($type === "select") { ?>
                <select name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($id); ?>"<?php echo $described; ?>>
                    <?php foreach ($field[4] as $choice => $choice_label) { ?>
                        <option value="<?php echo esc_attr((string) $choice); ?>" <?php selected($value, (string) $choice); ?>><?php echo esc_html($choice_label); ?></option>
                    <?php } ?>
                </select>
            <?php } else { ?>
                <input type="<?php echo esc_attr($type); ?>" name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($id); ?>" value="<?php echo esc_attr($value); ?>"<?php echo $type === "date" ? "" : ' maxlength="' . (int) $max . '" autocomplete="off"'; ?><?php echo $type === "url" ? ' placeholder="https://"' : ""; ?><?php echo $described; ?>>
            <?php } ?>
            <?php if ($help !== "") { ?>
                <p class="description" id="<?php echo esc_attr($id . "-desc"); ?>"><?php echo esc_html($help); ?></p>
            <?php }
            if ($key === "tools") {
                $missing = array_filter(djs_solution_tool_lines($post->ID), static fn(string $url): bool => !isset(djs_solution_toolbox()[djs_tools_url_key($url)]));
                if ($missing) { ?>
                    <p class="djs-tool-iconnote"><?php echo esc_html(sprintf(
                        /* translators: %s: list of addresses */
                        __("Not found in the toolbox and therefore not shown: %s", DJS_POSTTYPE_PLUGIN), implode(", ", $missing))); ?></p>
                <?php }
            } ?>
        </div>
<?php }

add_action("save_post_" . SOLUTION_POST_TYPE, function (int $post_id): void {
    if ((defined("DOING_AUTOSAVE") && DOING_AUTOSAVE) || wp_is_post_revision($post_id) || !current_user_can("edit_post", $post_id)) {
        return;
    }
    if (!isset($_POST["djs_solution_meta_nonce"], $_POST["djs_solution"]) || !is_array($_POST["djs_solution"])
        || !wp_verify_nonce(sanitize_key(wp_unslash($_POST["djs_solution_meta_nonce"])), "djs_solution_meta_" . $post_id)) {
        return;
    }
    djs_solution_save($post_id, wp_unslash($_POST["djs_solution"]));
});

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

// Filter ueber der Liste: System
add_action("restrict_manage_posts", function (string $post_type): void {
    if ($post_type !== SOLUTION_POST_TYPE) {
        return;
    }
    wp_dropdown_categories([
        "taxonomy" => SOLUTION_TAXONOMY,
        "name" => SOLUTION_TAXONOMY,
        "value_field" => "slug",
        "selected" => isset($_GET[SOLUTION_TAXONOMY]) ? sanitize_title(wp_unslash($_GET[SOLUTION_TAXONOMY])) : "",
        "show_option_all" => __("All Systems", DJS_POSTTYPE_PLUGIN),
        "hierarchical" => true,
        "show_count" => true,
        "hide_empty" => false,
        "orderby" => "name",
    ]);
});

add_action("pre_get_posts", function (WP_Query $query): void {
    // "Alle Systeme" schickt 0 - das ist kein Filter.
    if (is_admin() && $query->is_main_query() && $query->get("post_type") === SOLUTION_POST_TYPE && $query->get(SOLUTION_TAXONOMY) === "0") {
        $query->set(SOLUTION_TAXONOMY, "");
    }
});
