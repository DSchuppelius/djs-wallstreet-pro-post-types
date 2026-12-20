<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : media-meta.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Admin-Oberflaeche der Mediathek: Angaben am Eintrag mit dem, was ueber das Video bekannt ist, und die Liste der
// Eintraege. Welche Felder es gibt, steht in functions/media/fields.php.

add_action("add_meta_boxes", function (): void {
    // In der Seitenleiste: Der Block-Editor zeigt Boxen unter dem Inhalt nur in einer eingeklappten Leiste.
    add_meta_box("djs_media_meta", esc_html__("Video or recording", DJS_POSTTYPE_PLUGIN), "djs_media_meta_box", MEDIA_POST_TYPE, "side", "high");
});

function djs_media_meta_box(WP_Post $post): void { ?>
    <div class="djs-tool-fields">
        <div class="djs-tool-field">
            <h3><?php esc_html_e("Recognised (as last saved)", DJS_POSTTYPE_PLUGIN); ?></h3>
            <p><?php echo esc_html(djs_media_facts_line(djs_media_facts($post))); ?></p>
            <p class="description"><?php esc_html_e("Paste the address of the video on a line of its own. Running time, channel and deadline follow shortly after publishing.", DJS_POSTTYPE_PLUGIN); ?></p>
        </div>
        <?php djs_media_meta()->form($post); ?>
    </div>
<?php }

/* -------------------------------------------------------------------------
 *  Liste der Eintraege
 * ---------------------------------------------------------------------- */

add_filter("manage_" . MEDIA_POST_TYPE . "_posts_columns", function (array $columns): array {
    $out = [];
    foreach ($columns as $key => $label) {
        $out[$key] = $label;
        if ($key === "title") {
            $out["djs_media_facts"] = esc_html__("Video or recording", DJS_POSTTYPE_PLUGIN);
            $out["djs_media_missing"] = esc_html__("Still missing", DJS_POSTTYPE_PLUGIN);
        }
    }
    return $out;
});

// Was einem Eintrag noch fehlt, damit die Uebersicht ihn gut zeigen kann: [Beschriftung, ...]. Eine Playlist nennt
// keine Laufzeit, ein Zitat braucht seinen Film oder seine Serie.
function djs_media_missing(int $post_id): array {
    $post = get_post($post_id);
    $facts = $post instanceof WP_Post ? djs_media_facts($post) : null;
    $missing = [];
    if (!$facts || $facts["state"] === "none") {
        $missing[] = __("Video or recording", DJS_POSTTYPE_PLUGIN);
    } elseif ($facts["state"] === "gone") {
        $missing[] = __("New address", DJS_POSTTYPE_PLUGIN);
    } elseif ($facts["seconds"] < 1 && $facts["kind"] !== "stream") {
        $missing[] = __("Running time", DJS_POSTTYPE_PLUGIN);
    }
    if (!get_the_terms($post_id, MEDIA_TAXONOMY)) {
        $missing[] = __("Topic", DJS_POSTTYPE_PLUGIN);
    }
    if ($facts && djs_media_section_of($post, $facts)["quote"] && djs_media_get($post_id, "source") === "") {
        $missing[] = __("Film or series", DJS_POSTTYPE_PLUGIN);
    }
    return $missing;
}

add_action("manage_" . MEDIA_POST_TYPE . "_posts_custom_column", function (string $column, int $post_id): void {
    $post = get_post($post_id);
    if ($column === "djs_media_facts" && $post instanceof WP_Post) {
        $facts = djs_media_facts($post);
        $kind = djs_media_section_of($post, $facts);
        echo esc_html(($kind["quote"] ? __("Quote", DJS_POSTTYPE_PLUGIN) : djs_media_sections()[$kind["section"]]["label"]) . " · " . djs_media_facts_line($facts));
    } elseif ($column === "djs_media_missing") {
        $missing = djs_media_missing($post_id);
        echo $missing ? esc_html(implode(", ", $missing)) : "&mdash;";
    }
}, 10, 2);

djs_entry_area_filter(MEDIA_POST_TYPE, MEDIA_TAXONOMY, static fn(): string => __("All Topics", DJS_POSTTYPE_PLUGIN));

// Verschwundene und bald ablaufende Videos pflegt Extensions fuer alle Beitraege: Werkzeuge > Videos pruefen
add_action("admin_menu", function (): void {
    if (defined("DJS_VIDEO_ADMIN_PAGE")) {
        add_submenu_page("edit.php?post_type=" . MEDIA_POST_TYPE, "", esc_html__("Check videos", DJS_POSTTYPE_PLUGIN), "edit_others_posts", "tools.php?page=" . DJS_VIDEO_ADMIN_PAGE);
    }
}, 18);
