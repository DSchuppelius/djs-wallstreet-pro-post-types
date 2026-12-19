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

require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "tools/class-tool-icons.php";

// Admin-Oberflaeche des Inhaltstyps "Tool": Angaben am Tool (mit Icon-Auswahl und Vorschau
// der Karte) und die Liste der Tools (Menue-Haekchen per Klick, Schnellbearbeitung, Filter).
// Das Symbol eines Bereichs (Tools > Bereiche) und eines Systems (Fehler und Loesungen > Systeme) waehlt
// dasselbe Feld (djs_tool_icon_field).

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
    return in_array($screen->post_type, [TOOL_POST_TYPE, SOLUTION_POST_TYPE, GUIDE_POST_TYPE, MEDIA_POST_TYPE], true)
        || in_array($screen->taxonomy, djs_tool_icon_taxonomies(), true)
        || preg_match('~djs-(?:tool|solution|guide|media)-~', (string) $screen->id) === 1;
}

// Taxonomien, deren Begriffe ein Symbol tragen: Bereiche der Tools und Ratgeber, Themen der Mediathek, Systeme von Fehler und Loesungen
function djs_tool_icon_taxonomies(): array {
    return [TOOL_TAXONOMY, SOLUTION_TAXONOMY, GUIDE_TAXONOMY, MEDIA_TAXONOMY];
}

// Seiten mit einem Symbolfeld: Tool bearbeiten, Bereiche, Systeme
function djs_tool_has_icon_field(): bool {
    $screen = function_exists("get_current_screen") ? get_current_screen() : null;
    return $screen && (($screen->base === "post" && $screen->post_type === TOOL_POST_TYPE) || in_array($screen->taxonomy, djs_tool_icon_taxonomies(), true));
}

// Hinweis zu einem eingetragenen Namen, den die Schrift so nicht kennt; "" = keiner noetig.
// Denselben Text setzt tool-admin.js beim Tippen (djsToolAdmin.iconAlias, iconUnknown).
function djs_tool_icon_note(string $value): string {
    $value = trim($value);
    $icon = DJS_Tool_Icons::resolve($value);
    if ($value === "" || $icon === DJS_Tool_Icons::clean($value)) {
        return "";
    }
    return $icon !== ""
        /* translators: 1: icon name as entered, 2: name of the icon font it is replaced with */
        ? sprintf(__('"%1$s" is not in the icon font. It will be saved as "%2$s".', DJS_POSTTYPE_PLUGIN), $value, $icon)
        /* translators: %s: icon name as entered */
        : sprintf(__('"%s" is not in the icon font. Without a known name the default is used.', DJS_POSTTYPE_PLUGIN), $value);
}

/**
 * Symbolfeld: Eingabe mit Vorschau, Knopf "Standard", Hinweis bei fremden Namen, Auswahl, Beschreibung.
 * $args: name, id, value (gespeicherter Wert), fallback (Symbol ohne Eintrag), description (fertiges HTML).
 * Weitere Vorschauen ([data-djs-tool-icon]) duerfen ausserhalb stehen - tool-admin.js sucht sie im
 * umgebenden [data-djs-tool-fields], sonst im Feld selbst.
 */
function djs_tool_icon_field(array $args): void {
    $id = (string) $args["id"];
    $value = (string) ($args["value"] ?? "");
    $icon = DJS_Tool_Icons::resolve($value);
    $fallback = (string) ($args["fallback"] ?? "") ?: djs_tool_default_icon(DJS_TOOL_KIND_TOOL);
    $note = djs_tool_icon_note($value); ?>
    <div class="djs-tool-iconfield" data-djs-tool-iconfield data-djs-tool-icon-default="<?php echo esc_attr($fallback); ?>">
        <div class="djs-tool-iconrow">
            <span class="djs-tool-icon djs-tool-icon--current" aria-hidden="true" data-djs-tool-icon><?php echo esc_html($icon !== "" ? $icon : $fallback); ?></span>
            <input type="text" name="<?php echo esc_attr((string) $args["name"]); ?>" id="<?php echo esc_attr($id); ?>" value="<?php echo esc_attr($value); ?>" placeholder="<?php echo esc_attr($fallback); ?>" autocomplete="off" spellcheck="false" aria-describedby="<?php echo esc_attr($id . "-note " . $id . "-desc"); ?>">
            <button type="button" class="button" data-djs-tool-icon-reset><?php esc_html_e("Default", DJS_POSTTYPE_PLUGIN); ?></button>
        </div>
        <p class="djs-tool-iconnote" id="<?php echo esc_attr($id . "-note"); ?>" data-djs-tool-icon-note aria-live="polite"<?php echo $note === "" ? " hidden" : ""; ?>><?php echo esc_html($note); ?></p>
        <details class="djs-tool-iconpicker">
            <summary><?php esc_html_e("Choose an icon", DJS_POSTTYPE_PLUGIN); ?></summary>
            <div class="djs-tool-icons" role="group" aria-label="<?php esc_attr_e("Choose an icon", DJS_POSTTYPE_PLUGIN); ?>">
                <?php foreach (djs_tool_icon_choices() as $choice) { ?>
                    <button type="button" class="djs-tool-icons__item<?php echo $choice === $icon ? " is-active" : ""; ?>" data-djs-tool-icon-pick="<?php echo esc_attr($choice); ?>" title="<?php echo esc_attr($choice); ?>" aria-pressed="<?php echo $choice === $icon ? "true" : "false"; ?>"><span class="djs-tool-icon" aria-hidden="true"><?php echo esc_html($choice); ?></span><span class="screen-reader-text"><?php echo esc_html($choice); ?></span></button>
                <?php } ?>
            </div>
        </details>
        <p class="description" id="<?php echo esc_attr($id . "-desc"); ?>"><?php echo wp_kses((string) ($args["description"] ?? ""), ["a" => ["href" => true, "target" => true, "rel" => true]]); ?></p>
    </div>
<?php }

// Verweis auf die Uebersicht der Schrift, fuer die Beschreibung eines Symbolfelds
function djs_tool_icon_font_link(): string {
    return '<a href="https://fonts.google.com/icons?icon.set=Material+Icons" target="_blank" rel="noopener">fonts.google.com/icons</a>';
}

add_action("admin_enqueue_scripts", function (): void {
    if (!djs_tool_is_admin_screen()) {
        return;
    }
    $css = "css/admin/tool-admin.css";
    $js = "js/admin/tool-admin.js";
    wp_enqueue_style("djs-tool-admin", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . $css, [], (string) @filemtime(DJS_POSTTYPE_PLUGIN_ASSETS_PATH . $css));
    $deps = [];
    if (djs_tool_has_icon_field()) {
        // Aufloesung der Symbolnamen wie beim Speichern (class-tool-icons.php); die Namen der Schrift
        // und die Ersatztabelle kommen nur auf Seiten mit Symbolfeld mit.
        $icons = "js/admin/tool-icons.js";
        wp_enqueue_script("djs-tool-icons", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . $icons, [], (string) @filemtime(DJS_POSTTYPE_PLUGIN_ASSETS_PATH . $icons), true);
        wp_add_inline_script("djs-tool-icons", "window.djsToolIconData=" . wp_json_encode(["names" => DJS_Tool_Icons::names(), "aliases" => (object) DJS_Tool_Icons::aliases()]) . ";", "before");
        $deps[] = "djs-tool-icons";
    }
    wp_enqueue_script("djs-tool-admin", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . $js, $deps, (string) @filemtime(DJS_POSTTYPE_PLUGIN_ASSETS_PATH . $js), true);
    wp_localize_script("djs-tool-admin", "djsToolAdmin", [
        "ajax" => admin_url("admin-ajax.php"),
        "nonce" => wp_create_nonce("djs_tool_toggle_menu"),
        "defaults" => [DJS_TOOL_KIND_TOOL => djs_tool_default_icon(DJS_TOOL_KIND_TOOL), DJS_TOOL_KIND_DATA => djs_tool_default_icon(DJS_TOOL_KIND_DATA)],
        "untitled" => __("Title of the tool", DJS_POSTTYPE_PLUGIN),
        "confirmConvert" => __("Convert the %d selected pages to tools?", DJS_POSTTYPE_PLUGIN),
        "confirmRevert" => __("Turn the %d selected tools back into pages?", DJS_POSTTYPE_PLUGIN),
        "confirmSolutions" => __("Turn the %d selected posts into entries?", DJS_POSTTYPE_PLUGIN),
        "confirmSolutionsRevert" => __("Turn the %d selected entries back into posts?", DJS_POSTTYPE_PLUGIN),
        "confirmGuides" => __("Turn the %d selected posts into guides?", DJS_POSTTYPE_PLUGIN),
        "confirmGuidesRevert" => __("Turn the %d selected guides back into posts?", DJS_POSTTYPE_PLUGIN),
        "confirmMedia" => __("Move the %d selected posts to the media library?", DJS_POSTTYPE_PLUGIN),
        "confirmMediaRevert" => __("Turn the %d selected entries back into posts?", DJS_POSTTYPE_PLUGIN),
        "confirmNumbers" => __("Convert the scripts of the %d selected tools?", DJS_POSTTYPE_PLUGIN),
        "confirmNumbersRevert" => __("Restore the content of the %d selected tools as it was before the conversion?", DJS_POSTTYPE_PLUGIN),
        "selected" => __("%d selected", DJS_POSTTYPE_PLUGIN),
        /* translators: 1: icon name as entered, 2: name of the icon font it is replaced with */
        "iconAlias" => __('"%1$s" is not in the icon font. It will be saved as "%2$s".', DJS_POSTTYPE_PLUGIN),
        /* translators: %s: icon name as entered */
        "iconUnknown" => __('"%s" is not in the icon font. Without a known name the default is used.', DJS_POSTTYPE_PLUGIN),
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
    $resolved = DJS_Tool_Icons::resolve($icon);
    $shown = $resolved !== "" ? $resolved : djs_tool_default_icon($kind);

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
                <?php djs_tool_icon_field([
                    "name" => "djs_tool_icon",
                    "id" => "djs_tool_icon",
                    "value" => $icon,
                    "fallback" => djs_tool_default_icon($kind),
                    "description" => sprintf(
                        /* translators: %s: link to the Material Icons overview */
                        esc_html__("Pick one or type the name of any other icon of the font Material Icons (%s). Names from Material Symbols or Font Awesome become a similar icon where there is one. Without an icon the default of the kind is used.", DJS_POSTTYPE_PLUGIN),
                        djs_tool_icon_font_link()
                    ),
                ]); ?>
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

    // Gespeichert wird ein Name der Schrift: fremde Namen (Material Symbols, Font Awesome) aufgeloest,
    // unbekannte entfallen - dann gilt das Standard-Symbol der Art.
    $icon = isset($_POST["djs_tool_icon"]) ? DJS_Tool_Icons::resolve((string) wp_unslash($_POST["djs_tool_icon"])) : "";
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
        // Wie im Katalog: aufgeloest. Ein frueher gespeicherter fremder Name bleibt bis zum naechsten Speichern stehen.
        $stored = (string) get_post_meta($post_id, "_djs_tool_icon", true);
        $icon = DJS_Tool_Icons::resolve($stored);
        $note = djs_tool_icon_note($stored);
        echo '<span class="djs-tool-icon djs-tool-icon--list" aria-hidden="true"' . ($note !== "" ? ' title="' . esc_attr($note) . '"' : "") . ">" . esc_html($icon !== "" ? $icon : djs_tool_default_icon($kind)) . "</span>";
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

/* -------------------------------------------------------------------------
 *  Symbol der Bereiche (Tools > Bereiche) und Systeme (Fehler und Loesungen > Systeme)
 * ---------------------------------------------------------------------- */

// Gespeichert wird immer ein Name der Schrift, auch ueber REST oder WP-CLI: update_term_meta() und
// update_post_meta() schicken den Wert durch sanitize_callback. Ueber REST nur fuer Bereiche, mit dem
// Recht, den Bereich zu bearbeiten.
add_action("init", function (): void {
    $resolve = static fn($value): string => DJS_Tool_Icons::resolve(is_scalar($value) ? (string) $value : "");
    foreach (djs_tool_icon_taxonomies() as $taxonomy) {
        register_term_meta($taxonomy, DJS_TOOL_AREA_ICON_META, [
            "type" => "string",
            "single" => true,
            "default" => "",
            "sanitize_callback" => $resolve,
            "auth_callback" => static fn($allowed, $meta_key, $term_id): bool => current_user_can("edit_term", (int) $term_id),
            "show_in_rest" => true,
        ]);
    }
    register_post_meta(TOOL_POST_TYPE, "_djs_tool_icon", [
        "type" => "string",
        "single" => true,
        "sanitize_callback" => $resolve,
        "auth_callback" => static fn($allowed, $meta_key, $post_id): bool => current_user_can("edit_post", (int) $post_id),
    ]);
}, 20);

// Symbol, das ein Bereich ohne eigenes zeigt: das des ersten Tools mit Symbol (wie die Karte im Theme),
// sonst das Standard-Symbol der Art seines ersten Tools.
function djs_tool_area_fallback_icon(?WP_Term $term): string {
    $area = $term ? (djs_tools_by_area(djs_tools_catalog())[$term->slug] ?? null) : null;
    $tools = is_array($area) ? $area["tools"] : [];
    foreach ($tools as $tool) {
        if (($tool["icon"] ?? "") !== "") {
            return (string) $tool["icon"];
        }
    }
    return djs_tool_default_icon($tools ? (string) $tools[0]["kind"] : DJS_TOOL_KIND_TOOL);
}

function djs_tool_area_icon_field(?WP_Term $term, string $taxonomy = TOOL_TAXONOMY): void {
    $fallbacks = [SOLUTION_TAXONOMY => "djs_solution_default_icon", GUIDE_TAXONOMY => "djs_guide_default_icon", MEDIA_TAXONOMY => "djs_media_default_icon"];
    $descriptions = [
        /* translators: %s: link to the Material Icons overview */
        TOOL_TAXONOMY => __("Shown on the card of the area. Pick one or type the name of any other icon of the font Material Icons (%s). Without an icon the first tool of the area with an icon provides it.", DJS_POSTTYPE_PLUGIN),
        /* translators: %s: link to the Material Icons overview */
        SOLUTION_TAXONOMY => __("Shown in front of the entries of the system. Pick one or type the name of any other icon of the font Material Icons (%s).", DJS_POSTTYPE_PLUGIN),
        /* translators: %s: link to the Material Icons overview */
        GUIDE_TAXONOMY => __("Shown on the guides of the area. Pick one or type the name of any other icon of the font Material Icons (%s).", DJS_POSTTYPE_PLUGIN),
        /* translators: %s: link to the Material Icons overview */
        MEDIA_TAXONOMY => __("Shown with the videos of the topic in the search. Pick one or type the name of any other icon of the font Material Icons (%s).", DJS_POSTTYPE_PLUGIN),
    ];
    wp_nonce_field("djs_tool_area_icon", "djs_tool_area_icon_nonce");
    djs_tool_icon_field([
        "name" => "djs_tool_area_icon",
        "id" => "djs_tool_area_icon",
        "value" => $term ? (string) get_term_meta($term->term_id, DJS_TOOL_AREA_ICON_META, true) : "",
        "fallback" => isset($fallbacks[$taxonomy]) ? $fallbacks[$taxonomy]() : djs_tool_area_fallback_icon($term),
        "description" => sprintf(esc_html($descriptions[$taxonomy] ?? $descriptions[TOOL_TAXONOMY]), djs_tool_icon_font_link()),
    ]);
}

function djs_tool_area_icon_add_form(string $taxonomy): void { ?>
    <div class="form-field term-djs-tool-icon-wrap">
        <label for="djs_tool_area_icon"><?php esc_html_e("Icon", DJS_POSTTYPE_PLUGIN); ?></label>
        <?php djs_tool_area_icon_field(null, $taxonomy); ?>
    </div>
<?php }

function djs_tool_area_icon_edit_form(WP_Term $term, string $taxonomy): void { ?>
    <tr class="form-field term-djs-tool-icon-wrap">
        <th scope="row"><label for="djs_tool_area_icon"><?php esc_html_e("Icon", DJS_POSTTYPE_PLUGIN); ?></label></th>
        <td><?php djs_tool_area_icon_field($term, $taxonomy); ?></td>
    </tr>
<?php }

// Nur aus den beiden Masken (eigene Nonce); die Schnellbearbeitung der Liste laesst das Symbol stehen.
function djs_tool_area_icon_save(int $term_id): void {
    if (!isset($_POST["djs_tool_area_icon_nonce"]) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST["djs_tool_area_icon_nonce"])), "djs_tool_area_icon") || !current_user_can("edit_term", $term_id)) {
        return;
    }
    $icon = isset($_POST["djs_tool_area_icon"]) ? DJS_Tool_Icons::resolve((string) wp_unslash($_POST["djs_tool_area_icon"])) : "";
    if ($icon !== "") {
        update_term_meta($term_id, DJS_TOOL_AREA_ICON_META, $icon);
    } else {
        delete_term_meta($term_id, DJS_TOOL_AREA_ICON_META);
    }
}

function djs_tool_area_icon_columns(array $columns): array {
    $out = [];
    foreach ($columns as $key => $label) {
        if ($key === "name") {
            $out["djs_tool_area_icon"] = '<span class="screen-reader-text">' . esc_html__("Icon", DJS_POSTTYPE_PLUGIN) . "</span>";
        }
        $out[$key] = $label;
    }
    return $out;
}

function djs_tool_area_icon_column($content, string $column, int $term_id) {
    if ($column !== "djs_tool_area_icon") {
        return $content;
    }
    $icon = djs_tool_area_icon($term_id);
    return $icon !== ""
        ? '<span class="djs-tool-icon djs-tool-icon--list" aria-hidden="true">' . esc_html($icon) . '</span><span class="screen-reader-text">' . esc_html($icon) . "</span>"
        : '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">' . esc_html__("No icon", DJS_POSTTYPE_PLUGIN) . "</span>";
}

foreach (djs_tool_icon_taxonomies() as $taxonomy) {
    add_action($taxonomy . "_add_form_fields", "djs_tool_area_icon_add_form");
    add_action($taxonomy . "_edit_form_fields", "djs_tool_area_icon_edit_form", 10, 2);
    add_action("created_" . $taxonomy, "djs_tool_area_icon_save");
    add_action("edited_" . $taxonomy, "djs_tool_area_icon_save");
    add_filter("manage_edit-" . $taxonomy . "_columns", "djs_tool_area_icon_columns");
    add_filter("manage_" . $taxonomy . "_custom_column", "djs_tool_area_icon_column", 10, 3);
}
unset($taxonomy);
