<?php
/*
 * Created on   : Sat Nov 28 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : tool-meta.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Admin-Oberflaeche des Inhaltstyps "Tool": Angaben am Tool (mit Icon-Auswahl und Vorschau
// der Karte) und die Liste der Tools (Menue-Haekchen per Klick, Schnellbearbeitung, Filter).

// Auswahl gaengiger Material Icons; jedes andere Icon laesst sich per Namen eintragen.
function djs_tool_icon_choices(): array {
    return [
        "calculate", "table_chart", "functions", "percent", "straighten", "square_foot", "architecture", "grid_on",
        "construction", "handyman", "build", "plumbing", "electrical_services", "bolt", "thermostat", "water_drop",
        "roofing", "foundation", "stairs", "layers", "format_paint", "brush", "palette", "grass",
        "lan", "router", "wifi", "dns", "public", "language", "vpn_key", "lock",
        "security", "storage", "memory", "computer", "monitor", "print", "terminal", "code",
        "text_fields", "search", "qr_code_2", "mail", "cloud", "backup", "settings", "tune",
        "pedal_bike", "directions_bike", "speed", "view_in_ar", "precision_manufacturing", "science", "schedule", "event",
        "savings", "payments", "euro", "receipt_long", "swap_horiz", "sync_alt", "list_alt", "fact_check",
    ];
}

function djs_tool_default_icon(string $kind): string {
    return $kind === DJS_TOOL_KIND_DATA ? "table_chart" : "calculate";
}

function djs_tool_is_admin_screen(): bool {
    $screen = function_exists("get_current_screen") ? get_current_screen() : null;
    if (!$screen) {
        return false;
    }
    return $screen->post_type === TOOL_POST_TYPE || str_contains((string) $screen->id, "djs-tool-");
}

add_action("admin_enqueue_scripts", function (): void {
    if (!djs_tool_is_admin_screen()) {
        return;
    }
    $css = "css/admin/tool-admin.css";
    $js = "js/admin/tool-admin.js";
    wp_enqueue_style("djs-tool-admin", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . $css, [], (string) @filemtime(DJS_POSTTYPE_PLUGIN_ASSETS_PATH . $css));
    wp_enqueue_script("djs-tool-admin", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . $js, [], (string) @filemtime(DJS_POSTTYPE_PLUGIN_ASSETS_PATH . $js), true);
    wp_localize_script("djs-tool-admin", "djsToolAdmin", [
        "ajax" => admin_url("admin-ajax.php"),
        "nonce" => wp_create_nonce("djs_tool_toggle_menu"),
        "defaults" => [DJS_TOOL_KIND_TOOL => djs_tool_default_icon(DJS_TOOL_KIND_TOOL), DJS_TOOL_KIND_DATA => djs_tool_default_icon(DJS_TOOL_KIND_DATA)],
        "untitled" => __("Title of the tool", DJS_POSTTYPE_PLUGIN),
        "confirmConvert" => __("Convert the %d selected pages to tools?", DJS_POSTTYPE_PLUGIN),
        "confirmRevert" => __("Turn the %d selected tools back into pages?", DJS_POSTTYPE_PLUGIN),
        "confirmNumbers" => __("Convert the scripts of the %d selected tools?", DJS_POSTTYPE_PLUGIN),
        "confirmNumbersRevert" => __("Restore the content of the %d selected tools as it was before the conversion?", DJS_POSTTYPE_PLUGIN),
        "selected" => __("%d selected", DJS_POSTTYPE_PLUGIN),
    ]);

    // Die Icon-Schrift liefert das AngularJS-Plugin des Themes; ohne sie steht der Icon-Name als Text da.
    $font = "djs-wallstreet-pro-angularjs/assets/css/fonts/icon-material-design/MaterialIcons-Regular.woff2";
    if (is_readable(WP_PLUGIN_DIR . "/" . $font)) {
        wp_add_inline_style("djs-tool-admin", '@font-face{font-family:"Material Icons";font-style:normal;font-weight:400;font-display:block;src:url("' . esc_url_raw(plugins_url($font)) . '") format("woff2")}');
    }
});

/* -------------------------------------------------------------------------
 *  Angaben am Tool
 * ---------------------------------------------------------------------- */

add_action("add_meta_boxes", function (): void {
    // In der Seitenleiste: Der Block-Editor zeigt Boxen unter dem Inhalt nur in einer eingeklappten Leiste.
    add_meta_box("djs_tool_meta", esc_html__("Tool Details", DJS_POSTTYPE_PLUGIN), "djs_tool_meta_box", TOOL_POST_TYPE, "side", "high");
});

function djs_tool_meta_box(WP_Post $post): void {
    $kind = djs_tool_kind($post->ID);
    $in_menu = (bool) get_post_meta($post->ID, "_djs_tool_in_menu", true);
    $icon = (string) get_post_meta($post->ID, "_djs_tool_icon", true);
    $external = (string) get_post_meta($post->ID, "_djs_tool_external_url", true);
    $menu_title = (string) get_post_meta($post->ID, "_djs_tool_menu_title", true);
    $keywords = (string) get_post_meta($post->ID, "_djs_tool_keywords", true);
    $shown = $icon !== "" ? $icon : djs_tool_default_icon($kind);

    wp_nonce_field("djs_tool_meta_" . $post->ID, "djs_tool_meta_nonce"); ?>
    <div class="djs-tool-fields" data-djs-tool-fields>
        <div class="djs-tool-fields__main">
            <fieldset class="djs-tool-field">
                <legend><?php esc_html_e("Kind", DJS_POSTTYPE_PLUGIN); ?></legend>
                <div class="djs-tool-segment">
                    <?php foreach (djs_tool_kinds() as $value => $label) { ?>
                        <label><input type="radio" name="djs_tool_kind" value="<?php echo esc_attr($value); ?>" <?php checked($kind, $value); ?>><span><span class="djs-tool-icon" aria-hidden="true"><?php echo esc_html(djs_tool_default_icon($value)); ?></span><?php echo esc_html($label); ?></span></label>
                    <?php } ?>
                </div>
                <p class="description"><?php esc_html_e("Calculators appear in the toolbox, tables in the databox.", DJS_POSTTYPE_PLUGIN); ?></p>
            </fieldset>

            <div class="djs-tool-field">
                <label class="djs-tool-check"><input type="checkbox" name="djs_tool_in_menu" value="1" <?php checked($in_menu); ?>> <strong><?php esc_html_e("Show in menu", DJS_POSTTYPE_PLUGIN); ?></strong></label>
                <p class="description"><?php esc_html_e("Marked tools appear in the dropdown of the menu and first in the homepage section. The position follows the field \"Order\" in the post attributes.", DJS_POSTTYPE_PLUGIN); ?></p>
            </div>

            <div class="djs-tool-field">
                <label for="djs_tool_menu_title"><strong><?php esc_html_e("Title in menu", DJS_POSTTYPE_PLUGIN); ?></strong></label>
                <input type="text" name="djs_tool_menu_title" id="djs_tool_menu_title" class="large-text" value="<?php echo esc_attr($menu_title); ?>" maxlength="60" autocomplete="off">
                <p class="description"><?php esc_html_e("Short label for the dropdown of the menu. Empty: the title of the tool.", DJS_POSTTYPE_PLUGIN); ?></p>
            </div>

            <div class="djs-tool-field">
                <label for="djs_tool_keywords"><strong><?php esc_html_e("Search terms", DJS_POSTTYPE_PLUGIN); ?></strong></label>
                <textarea name="djs_tool_keywords" id="djs_tool_keywords" class="large-text" rows="2" maxlength="300" autocomplete="off"><?php echo esc_textarea($keywords); ?></textarea>
                <p class="description"><?php esc_html_e("Words under which the tool should also be found in the search of the toolbox and in the search suggestions - synonyms, abbreviations, colloquial terms. Not shown on the page. Separate with commas.", DJS_POSTTYPE_PLUGIN); ?></p>
            </div>

            <div class="djs-tool-field">
                <label for="djs_tool_icon"><strong><?php esc_html_e("Icon", DJS_POSTTYPE_PLUGIN); ?></strong></label>
                <div class="djs-tool-iconrow">
                    <span class="djs-tool-icon djs-tool-icon--current" aria-hidden="true" data-djs-tool-icon><?php echo esc_html($shown); ?></span>
                    <input type="text" name="djs_tool_icon" id="djs_tool_icon" value="<?php echo esc_attr($icon); ?>" placeholder="<?php echo esc_attr(djs_tool_default_icon($kind)); ?>" autocomplete="off" spellcheck="false">
                    <button type="button" class="button" data-djs-tool-icon-reset><?php esc_html_e("Default", DJS_POSTTYPE_PLUGIN); ?></button>
                </div>
                <details class="djs-tool-iconpicker">
                <summary><?php esc_html_e("Choose an icon", DJS_POSTTYPE_PLUGIN); ?></summary>
                <div class="djs-tool-icons" role="group" aria-label="<?php esc_attr_e("Choose an icon", DJS_POSTTYPE_PLUGIN); ?>">
                    <?php foreach (djs_tool_icon_choices() as $choice) { ?>
                        <button type="button" class="djs-tool-icons__item<?php echo $choice === $icon ? " is-active" : ""; ?>" data-djs-tool-icon-pick="<?php echo esc_attr($choice); ?>" title="<?php echo esc_attr($choice); ?>" aria-pressed="<?php echo $choice === $icon ? "true" : "false"; ?>"><span class="djs-tool-icon" aria-hidden="true"><?php echo esc_html($choice); ?></span><span class="screen-reader-text"><?php echo esc_html($choice); ?></span></button>
                    <?php } ?>
                </div>
                </details>
                <p class="description"><?php
                    printf(
                        /* translators: %s: link to the Material Icons overview */
                        esc_html__("Pick one or type the name of any other Material Icon (%s). Without an icon the default of the kind is used.", DJS_POSTTYPE_PLUGIN),
                        '<a href="https://fonts.google.com/icons?icon.set=Material+Icons" target="_blank" rel="noopener">fonts.google.com/icons</a>'
                    ); ?></p>
            </div>

            <div class="djs-tool-field">
                <label for="djs_tool_external_url"><strong><?php esc_html_e("External address", DJS_POSTTYPE_PLUGIN); ?></strong></label>
                <input type="url" name="djs_tool_external_url" id="djs_tool_external_url" class="large-text" value="<?php echo esc_attr($external); ?>" placeholder="https://"<?php echo djs_tool_can_set_external_url() ? "" : " readonly"; ?>>
                <p class="description"><?php esc_html_e("Only for entries without a page of their own: the entry then links there and its content is not shown.", DJS_POSTTYPE_PLUGIN); ?></p>
                <?php if (!djs_tool_can_set_external_url()) { ?>
                    <p class="description"><?php esc_html_e("Only editors can set or change the external address.", DJS_POSTTYPE_PLUGIN); ?></p>
                <?php } ?>
            </div>
        </div>

        <div class="djs-tool-fields__side">
            <p class="djs-tool-fields__label"><?php esc_html_e("Preview of the card", DJS_POSTTYPE_PLUGIN); ?></p>
            <div class="djs-tool-preview">
                <div class="djs-tool-preview__media" data-djs-tool-preview-media><?php
                    if (has_post_thumbnail($post)) {
                        echo get_the_post_thumbnail($post, "medium", ["alt" => ""]);
                    } else { ?>
                        <span class="djs-tool-icon" aria-hidden="true" data-djs-tool-icon><?php echo esc_html($shown); ?></span>
                    <?php } ?></div>
                <div class="djs-tool-preview__body">
                    <strong data-djs-tool-preview-title><?php echo esc_html(get_the_title($post) ?: __("Title of the tool", DJS_POSTTYPE_PLUGIN)); ?></strong>
                    <span data-djs-tool-preview-text><?php echo esc_html($post->post_excerpt); ?></span>
                </div>
            </div>
            <p class="description"><?php esc_html_e("The text is the excerpt, the picture the featured image. Without a featured image the icon is shown.", DJS_POSTTYPE_PLUGIN); ?></p>
        </div>
    </div>
<?php }

// Die externe Adresse leitet die Adresse des Tools auf der eigenen Domain (301) dorthin um und steht im
// Katalog - bei gemeinsamem Katalog auch auf den anderen Seiten des Netzwerks. Setzen und aendern
// duerfen sie deshalb nur, wer auch fremde Tools bearbeiten darf (Redakteure), nicht jeder Autor.
function djs_tool_can_set_external_url(): bool {
    $type = get_post_type_object(TOOL_POST_TYPE);
    return current_user_can($type ? $type->cap->edit_others_posts : "edit_others_posts");
}

function djs_tool_save_kind(int $post_id, string $kind): void {
    update_post_meta($post_id, "_djs_tool_kind", array_key_exists($kind, djs_tool_kinds()) ? $kind : DJS_TOOL_KIND_TOOL);
}

function djs_tool_save_in_menu(int $post_id, bool $in_menu): void {
    if ($in_menu) {
        update_post_meta($post_id, "_djs_tool_in_menu", "1");
    } else {
        delete_post_meta($post_id, "_djs_tool_in_menu");
    }
}

function djs_tool_save_menu_title(int $post_id, string $title): void {
    $title = mb_substr(sanitize_text_field($title), 0, 60);
    if ($title !== "") {
        update_post_meta($post_id, "_djs_tool_menu_title", $title);
    } else {
        delete_post_meta($post_id, "_djs_tool_menu_title");
    }
}

// Suchbegriffe: Woerter, unter denen das Tool zusaetzlich gefunden wird (Synonyme, Abkuerzungen).
// Sie stehen im Katalog ("keywords"), aber nirgends sichtbar auf der Seite.
function djs_tool_save_keywords(int $post_id, string $keywords): void {
    $keywords = mb_substr(trim((string) preg_replace('/\s+/u', " ", sanitize_textarea_field($keywords))), 0, 300);
    if ($keywords !== "") {
        update_post_meta($post_id, "_djs_tool_keywords", $keywords);
    } else {
        delete_post_meta($post_id, "_djs_tool_keywords");
    }
}

// Der kurze Menuetitel und die Suchbegriffe sind auch ueber die REST-Schnittstelle les- und setzbar
// (Felder djs_tool_menu_title, djs_tool_keywords).
add_action("rest_api_init", function (): void {
    register_rest_field(TOOL_POST_TYPE, "djs_tool_keywords", [
        "get_callback" => static fn(array $post): string => (string) get_post_meta((int) $post["id"], "_djs_tool_keywords", true),
        "update_callback" => static function ($value, WP_Post $post) {
            if (!current_user_can("edit_post", $post->ID)) {
                return new WP_Error("rest_forbidden", __("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), ["status" => 403]);
            }
            djs_tool_save_keywords($post->ID, (string) $value);
            return true;
        },
        "schema" => ["type" => "string", "context" => ["view", "edit"]],
    ]);
    register_rest_field(TOOL_POST_TYPE, "djs_tool_menu_title", [
        "get_callback" => static fn(array $post): string => (string) get_post_meta((int) $post["id"], "_djs_tool_menu_title", true),
        "update_callback" => static function ($value, WP_Post $post) {
            if (!current_user_can("edit_post", $post->ID)) {
                return new WP_Error("rest_forbidden", __("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), ["status" => 403]);
            }
            djs_tool_save_menu_title($post->ID, (string) $value);
            return true;
        },
        "schema" => ["type" => "string", "context" => ["view", "edit"]],
    ]);
});

function djs_tool_meta_save(int $post_id): void {
    if ((defined("DOING_AUTOSAVE") && DOING_AUTOSAVE) || wp_is_post_revision($post_id) || !current_user_can("edit_post", $post_id)) {
        return;
    }

    // Schnellbearbeitung in der Liste: nur Art und Menue-Haekchen
    if (isset($_POST["djs_tool_quick"], $_POST["_inline_edit"]) && wp_verify_nonce(sanitize_key(wp_unslash($_POST["_inline_edit"])), "inlineeditnonce")) {
        djs_tool_save_kind($post_id, sanitize_key(wp_unslash($_POST["djs_tool_kind"] ?? "")));
        djs_tool_save_in_menu($post_id, !empty($_POST["djs_tool_in_menu"]));
        return;
    }

    if (!isset($_POST["djs_tool_meta_nonce"]) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST["djs_tool_meta_nonce"])), "djs_tool_meta_" . $post_id)) {
        return;
    }

    djs_tool_save_kind($post_id, sanitize_key(wp_unslash($_POST["djs_tool_kind"] ?? "")));
    djs_tool_save_in_menu($post_id, !empty($_POST["djs_tool_in_menu"]));

    djs_tool_save_menu_title($post_id, isset($_POST["djs_tool_menu_title"]) ? (string) wp_unslash($_POST["djs_tool_menu_title"]) : "");
    djs_tool_save_keywords($post_id, isset($_POST["djs_tool_keywords"]) ? (string) wp_unslash($_POST["djs_tool_keywords"]) : "");

    // Material-Icon-Namen bestehen nur aus Kleinbuchstaben, Ziffern und Unterstrichen.
    $icon = isset($_POST["djs_tool_icon"]) ? preg_replace("/[^a-z0-9_]/", "", strtolower((string) wp_unslash($_POST["djs_tool_icon"]))) : "";
    if ($icon !== "") {
        update_post_meta($post_id, "_djs_tool_icon", $icon);
    } else {
        delete_post_meta($post_id, "_djs_tool_icon");
    }

    // Ohne das Recht bleibt die externe Adresse, wie sie ist (djs_tool_can_set_external_url).
    if (djs_tool_can_set_external_url()) {
        $external = isset($_POST["djs_tool_external_url"]) ? esc_url_raw(trim((string) wp_unslash($_POST["djs_tool_external_url"])), ["http", "https"]) : "";
        if ($external !== "") {
            update_post_meta($post_id, "_djs_tool_external_url", $external);
        } else {
            delete_post_meta($post_id, "_djs_tool_external_url");
        }
    }
}
add_action("save_post_" . TOOL_POST_TYPE, "djs_tool_meta_save");

/* -------------------------------------------------------------------------
 *  Liste der Tools
 * ---------------------------------------------------------------------- */

add_filter("manage_" . TOOL_POST_TYPE . "_posts_columns", function (array $columns): array {
    $out = [];
    foreach ($columns as $key => $label) {
        if ($key === "title") {
            $out["djs_tool_icon"] = '<span class="screen-reader-text">' . esc_html__("Icon", DJS_POSTTYPE_PLUGIN) . "</span>";
        }
        if ($key === "date") {
            $out["djs_tool_kind"] = esc_html__("Kind", DJS_POSTTYPE_PLUGIN);
            $out["djs_tool_in_menu"] = esc_html__("In menu", DJS_POSTTYPE_PLUGIN);
            $out["djs_tool_order"] = esc_html__("Order", DJS_POSTTYPE_PLUGIN);
            $out["djs_tool_url"] = esc_html__("Address", DJS_POSTTYPE_PLUGIN);
        }
        $out[$key] = $label;
    }
    return $out;
});

add_action("manage_" . TOOL_POST_TYPE . "_posts_custom_column", function (string $column, int $post_id): void {
    $kind = djs_tool_kind($post_id);
    $in_menu = (bool) get_post_meta($post_id, "_djs_tool_in_menu", true);
    if ($column === "djs_tool_icon") {
        $icon = (string) get_post_meta($post_id, "_djs_tool_icon", true);
        echo '<span class="djs-tool-icon djs-tool-icon--list" aria-hidden="true">' . esc_html($icon !== "" ? $icon : djs_tool_default_icon($kind)) . "</span>";
    } elseif ($column === "djs_tool_kind") {
        // data-Attribute fuellen die Felder der Schnellbearbeitung
        printf('<span data-djs-tool-kind="%s" data-djs-tool-menu="%d">%s</span>', esc_attr($kind), $in_menu ? 1 : 0, esc_html(djs_tool_kinds()[$kind]));
    } elseif ($column === "djs_tool_in_menu") {
        if (current_user_can("edit_post", $post_id)) {
            printf(
                '<button type="button" class="djs-tool-toggle" role="switch" aria-checked="%s" data-djs-tool-toggle="%d"><span class="screen-reader-text">%s</span></button>',
                $in_menu ? "true" : "false",
                $post_id,
                esc_html__("Show in menu", DJS_POSTTYPE_PLUGIN)
            );
        } else {
            echo $in_menu ? esc_html__("Yes", DJS_POSTTYPE_PLUGIN) : "&mdash;";
        }
    } elseif ($column === "djs_tool_order") {
        echo (int) get_post_field("menu_order", $post_id);
    } elseif ($column === "djs_tool_url") {
        $external = (string) get_post_meta($post_id, "_djs_tool_external_url", true);
        $url = (string) get_permalink($post_id);
        $path = $external !== "" ? preg_replace("#^https?://#", "", $external) : (string) wp_parse_url($url, PHP_URL_PATH);
        printf('<a href="%s"%s><code>%s</code></a>', esc_url($url), $external !== "" ? ' target="_blank" rel="noopener"' : "", esc_html($path));
    }
}, 10, 2);

add_filter("manage_edit-" . TOOL_POST_TYPE . "_sortable_columns", function (array $columns): array {
    $columns["djs_tool_order"] = "menu_order";
    return $columns;
});

// Menue-Haekchen direkt in der Liste umschalten
add_action("wp_ajax_djs_tool_toggle_menu", function (): void {
    check_ajax_referer("djs_tool_toggle_menu", "nonce");
    $post_id = isset($_POST["post"]) ? (int) $_POST["post"] : 0;
    if (!$post_id || get_post_type($post_id) !== TOOL_POST_TYPE || !current_user_can("edit_post", $post_id)) {
        wp_send_json_error(null, 403);
    }
    $in_menu = !get_post_meta($post_id, "_djs_tool_in_menu", true);
    djs_tool_save_in_menu($post_id, $in_menu);
    wp_send_json_success(["in_menu" => $in_menu]);
});

// Schnellbearbeitung: Art und Menue-Haekchen (die Reihenfolge bietet WordPress dort selbst an)
add_action("quick_edit_custom_box", function (string $column, string $post_type): void {
    if ($post_type !== TOOL_POST_TYPE || $column !== "djs_tool_kind") {
        return;
    } ?>
    <fieldset class="inline-edit-col-right djs-tool-quick">
        <div class="inline-edit-col">
            <input type="hidden" name="djs_tool_quick" value="1">
            <label>
                <span class="title"><?php esc_html_e("Kind", DJS_POSTTYPE_PLUGIN); ?></span>
                <select name="djs_tool_kind">
                    <?php foreach (djs_tool_kinds() as $value => $label) { ?>
                        <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                    <?php } ?>
                </select>
            </label>
            <label class="alignleft">
                <input type="checkbox" name="djs_tool_in_menu" value="1">
                <span class="checkbox-title"><?php esc_html_e("Show in menu", DJS_POSTTYPE_PLUGIN); ?></span>
            </label>
        </div>
    </fieldset>
<?php }, 10, 2);

// Filter ueber der Liste: Art und Bereich
add_action("restrict_manage_posts", function (string $post_type): void {
    if ($post_type !== TOOL_POST_TYPE) {
        return;
    }
    $current = isset($_GET[DJS_TOOL_KIND_VAR]) ? sanitize_key(wp_unslash($_GET[DJS_TOOL_KIND_VAR])) : ""; ?>
    <label class="screen-reader-text" for="djs-tool-filter-kind"><?php esc_html_e("Filter by kind", DJS_POSTTYPE_PLUGIN); ?></label>
    <select name="<?php echo esc_attr(DJS_TOOL_KIND_VAR); ?>" id="djs-tool-filter-kind">
        <option value=""><?php esc_html_e("All kinds", DJS_POSTTYPE_PLUGIN); ?></option>
        <?php foreach (djs_tool_kinds() as $value => $label) { ?>
            <option value="<?php echo esc_attr($value); ?>" <?php selected($current, $value); ?>><?php echo esc_html($label); ?></option>
        <?php } ?>
    </select>
    <?php wp_dropdown_categories([
        "taxonomy" => TOOL_TAXONOMY,
        "name" => TOOL_TAXONOMY,
        "value_field" => "slug",
        "selected" => isset($_GET[TOOL_TAXONOMY]) ? sanitize_title(wp_unslash($_GET[TOOL_TAXONOMY])) : "",
        "show_option_all" => __("All Areas", DJS_POSTTYPE_PLUGIN),
        "hierarchical" => true,
        "show_count" => true,
        "hide_empty" => false,
        "orderby" => "name",
    ]);
    $menu_only = !empty($_GET["djs_tool_menu"]); ?>
    <label class="djs-tool-filter-menu"><input type="checkbox" name="djs_tool_menu" value="1" <?php checked($menu_only); ?>> <?php esc_html_e("In menu only", DJS_POSTTYPE_PLUGIN); ?></label>
    <?php // Tools ohne von Hand gepflegten Kurztext (Textauszug): ihre Beschreibung fuer Suchmaschinen entsteht automatisch
    global $wpdb;
    $missing = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_excerpt = ''", TOOL_POST_TYPE)); ?>
    <label class="djs-tool-filter-menu" title="<?php esc_attr_e("Tools without a short text (excerpt): search engines get an automatic description from the beginning of the content.", DJS_POSTTYPE_PLUGIN); ?>"><input type="checkbox" name="djs_tool_no_excerpt" value="1" <?php checked(!empty($_GET["djs_tool_no_excerpt"])); ?>> <?php
        /* translators: %s: number of published tools without a short text */
        echo esc_html(sprintf(__("Without short text (%s)", DJS_POSTTYPE_PLUGIN), number_format_i18n($missing))); ?></label>
<?php });

// "Ohne Kurztext": WP_Query kennt dafuer keinen Parameter, daher direkt in der WHERE-Bedingung.
add_filter("posts_where", function (string $where, WP_Query $query): string {
    global $wpdb;
    if (is_admin() && $query->is_main_query() && $query->get("post_type") === TOOL_POST_TYPE && !empty($_GET["djs_tool_no_excerpt"])) {
        $where .= " AND {$wpdb->posts}.post_excerpt = ''";
    }
    return $where;
}, 10, 2);

add_action("pre_get_posts", function (WP_Query $query): void {
    if (!is_admin() || !$query->is_main_query() || $query->get("post_type") !== TOOL_POST_TYPE) {
        return;
    }
    $meta = [];
    $kind = isset($_GET[DJS_TOOL_KIND_VAR]) ? sanitize_key(wp_unslash($_GET[DJS_TOOL_KIND_VAR])) : "";
    if ($kind === DJS_TOOL_KIND_DATA) {
        $meta[] = ["key" => "_djs_tool_kind", "value" => DJS_TOOL_KIND_DATA];
    } elseif ($kind === DJS_TOOL_KIND_TOOL) {
        // Eintraege ohne gespeicherte Art gelten als Rechner.
        $meta[] = [
            "relation" => "OR",
            ["key" => "_djs_tool_kind", "value" => DJS_TOOL_KIND_TOOL],
            ["key" => "_djs_tool_kind", "compare" => "NOT EXISTS"],
        ];
    }
    if (!empty($_GET["djs_tool_menu"])) {
        $meta[] = ["key" => "_djs_tool_in_menu", "value" => "1"];
    }
    if ($meta) {
        $query->set("meta_query", array_merge(["relation" => "AND"], $meta));
    }
    // "Alle Bereiche" schickt 0 - das ist kein Filter.
    if ($query->get(TOOL_TAXONOMY) === "0") {
        $query->set(TOOL_TAXONOMY, "");
    }
});
