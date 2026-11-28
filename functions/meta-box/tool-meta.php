<?php
/*
 * Created on   : Sat Nov 28 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : tool-meta.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

add_action("add_meta_boxes", function (): void {
    add_meta_box("djs_tool_meta", esc_html__("Tool Details", DJS_POSTTYPE_PLUGIN), "djs_tool_meta_box", TOOL_POST_TYPE, "side", "high");
});

function djs_tool_meta_box(WP_Post $post): void {
    $kind = djs_tool_kind($post->ID);
    $in_menu = (bool) get_post_meta($post->ID, "_djs_tool_in_menu", true);
    $icon = (string) get_post_meta($post->ID, "_djs_tool_icon", true);
    $external = (string) get_post_meta($post->ID, "_djs_tool_external_url", true);

    wp_nonce_field("djs_tool_meta_" . $post->ID, "djs_tool_meta_nonce"); ?>
    <p>
        <label for="djs_tool_kind"><strong><?php esc_html_e("Kind", DJS_POSTTYPE_PLUGIN); ?></strong></label><br>
        <select name="djs_tool_kind" id="djs_tool_kind" class="inputwidth">
            <?php foreach (djs_tool_kinds() as $value => $label) { ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected($kind, $value); ?>><?php echo esc_html($label); ?></option>
            <?php } ?>
        </select>
    </p>
    <p>
        <label>
            <input type="checkbox" name="djs_tool_in_menu" value="1" <?php checked($in_menu); ?>>
            <?php esc_html_e("Show in menu", DJS_POSTTYPE_PLUGIN); ?>
        </label><br>
        <span class="description"><?php esc_html_e("The position follows the field \"Order\" in the post attributes.", DJS_POSTTYPE_PLUGIN); ?></span>
    </p>
    <p>
        <label for="djs_tool_icon"><strong><?php esc_html_e("Icon", DJS_POSTTYPE_PLUGIN); ?></strong></label><br>
        <input type="text" name="djs_tool_icon" id="djs_tool_icon" class="inputwidth" value="<?php echo esc_attr($icon); ?>" placeholder="calculate"><br>
        <span class="description"><?php esc_html_e("Name of a Material Icon, e.g. calculate, table_chart, lan.", DJS_POSTTYPE_PLUGIN); ?></span>
    </p>
    <p>
        <label for="djs_tool_external_url"><strong><?php esc_html_e("External address", DJS_POSTTYPE_PLUGIN); ?></strong></label><br>
        <input type="url" name="djs_tool_external_url" id="djs_tool_external_url" class="inputwidth" value="<?php echo esc_attr($external); ?>" placeholder="https://"><br>
        <span class="description"><?php esc_html_e("Optional. If set, the entry links there instead of to its own page.", DJS_POSTTYPE_PLUGIN); ?></span>
    </p>
<?php }

function djs_tool_meta_save(int $post_id): void {
    if (!isset($_POST["djs_tool_meta_nonce"]) || (defined("DOING_AUTOSAVE") && DOING_AUTOSAVE)) {
        return;
    }
    if (!wp_verify_nonce(sanitize_key(wp_unslash($_POST["djs_tool_meta_nonce"])), "djs_tool_meta_" . $post_id)) {
        return;
    }
    if (wp_is_post_revision($post_id) || !current_user_can("edit_post", $post_id)) {
        return;
    }

    $kind = isset($_POST["djs_tool_kind"]) ? sanitize_key(wp_unslash($_POST["djs_tool_kind"])) : "";
    update_post_meta($post_id, "_djs_tool_kind", array_key_exists($kind, djs_tool_kinds()) ? $kind : DJS_TOOL_KIND_TOOL);

    if (!empty($_POST["djs_tool_in_menu"])) {
        update_post_meta($post_id, "_djs_tool_in_menu", "1");
    } else {
        delete_post_meta($post_id, "_djs_tool_in_menu");
    }

    // Material-Icon-Namen bestehen nur aus Kleinbuchstaben, Ziffern und Unterstrichen.
    $icon = isset($_POST["djs_tool_icon"]) ? preg_replace("/[^a-z0-9_]/", "", strtolower((string) wp_unslash($_POST["djs_tool_icon"]))) : "";
    if ($icon !== "") {
        update_post_meta($post_id, "_djs_tool_icon", $icon);
    } else {
        delete_post_meta($post_id, "_djs_tool_icon");
    }

    $external = isset($_POST["djs_tool_external_url"]) ? esc_url_raw(trim((string) wp_unslash($_POST["djs_tool_external_url"])), ["http", "https"]) : "";
    if ($external !== "") {
        update_post_meta($post_id, "_djs_tool_external_url", $external);
    } else {
        delete_post_meta($post_id, "_djs_tool_external_url");
    }
}
add_action("save_post_" . TOOL_POST_TYPE, "djs_tool_meta_save");

// Listenansicht: Art, im Menue, Reihenfolge - und ein Schnellfilter nach Art.
add_filter("manage_" . TOOL_POST_TYPE . "_posts_columns", function (array $columns): array {
    $out = [];
    foreach ($columns as $key => $label) {
        if ($key === "date") {
            $out["djs_tool_kind"] = esc_html__("Kind", DJS_POSTTYPE_PLUGIN);
            $out["djs_tool_in_menu"] = esc_html__("In menu", DJS_POSTTYPE_PLUGIN);
            $out["djs_tool_order"] = esc_html__("Order", DJS_POSTTYPE_PLUGIN);
        }
        $out[$key] = $label;
    }
    return $out;
});

add_action("manage_" . TOOL_POST_TYPE . "_posts_custom_column", function (string $column, int $post_id): void {
    if ($column === "djs_tool_kind") {
        echo esc_html(djs_tool_kinds()[djs_tool_kind($post_id)]);
    } elseif ($column === "djs_tool_in_menu") {
        echo get_post_meta($post_id, "_djs_tool_in_menu", true) ? '<span class="dashicons dashicons-yes" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__("Yes", DJS_POSTTYPE_PLUGIN) . "</span>" : "&mdash;";
    } elseif ($column === "djs_tool_order") {
        echo (int) get_post_field("menu_order", $post_id);
    }
}, 10, 2);

add_filter("manage_edit-" . TOOL_POST_TYPE . "_sortable_columns", function (array $columns): array {
    $columns["djs_tool_order"] = "menu_order";
    return $columns;
});

add_action("restrict_manage_posts", function (string $post_type): void {
    if ($post_type !== TOOL_POST_TYPE) {
        return;
    }
    $current = isset($_GET[DJS_TOOL_KIND_VAR]) ? sanitize_key(wp_unslash($_GET[DJS_TOOL_KIND_VAR])) : ""; ?>
    <select name="<?php echo esc_attr(DJS_TOOL_KIND_VAR); ?>">
        <option value=""><?php esc_html_e("All kinds", DJS_POSTTYPE_PLUGIN); ?></option>
        <?php foreach (djs_tool_kinds() as $value => $label) { ?>
            <option value="<?php echo esc_attr($value); ?>" <?php selected($current, $value); ?>><?php echo esc_html($label); ?></option>
        <?php } ?>
    </select>
<?php });

add_action("pre_get_posts", function (WP_Query $query): void {
    if (!is_admin() || !$query->is_main_query() || $query->get("post_type") !== TOOL_POST_TYPE) {
        return;
    }
    $kind = isset($_GET[DJS_TOOL_KIND_VAR]) ? sanitize_key(wp_unslash($_GET[DJS_TOOL_KIND_VAR])) : "";
    if ($kind === DJS_TOOL_KIND_DATA) {
        $query->set("meta_query", [["key" => "_djs_tool_kind", "value" => DJS_TOOL_KIND_DATA]]);
    } elseif ($kind === DJS_TOOL_KIND_TOOL) {
        // Eintraege ohne gespeicherte Art gelten als Rechner.
        $query->set("meta_query", [
            "relation" => "OR",
            ["key" => "_djs_tool_kind", "value" => DJS_TOOL_KIND_TOOL],
            ["key" => "_djs_tool_kind", "compare" => "NOT EXISTS"],
        ]);
    }
});
