<?php
/*
 * Created on   : Fri Sep 16 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : scripts.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

function plugin_posttype_custom_enqueue_css() {
    global $pagenow;

    if (in_array($pagenow, ["post.php", "post-new.php", "page-new.php", "page.php"])) {
        wp_enqueue_style("post-type_meta-box-css",  DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "css/admin/meta-box.css");
    }

    wp_enqueue_style("drag-drop",                   DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "customizer/drag-drop.css");
}
add_action("admin_print_styles", "plugin_posttype_custom_enqueue_css", 10);

// Rechner ohne AngularJS (assets/js/calc.js, Anleitung: docs/RECHNER.md): Das Skript wird nur
// geladen, wo der Inhalt einen solchen Rechner enthaelt - egal ob Tool, Seite oder Beitrag.
function plugin_posttype_enqueue_calc() {
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    $needed = $post instanceof WP_Post && str_contains((string) $post->post_content, "data-djs-calc");
    if (!apply_filters("djs_calc_enqueue", $needed, $post)) {
        return;
    }
    $file = dirname(__DIR__) . "/assets/js/calc.js";
    wp_enqueue_script(
        "djs-calc",
        DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "js/calc.js",
        [],
        is_file($file) ? (string) filemtime($file) : null,
        ["strategy" => "defer", "in_footer" => true]
    );
}
add_action("wp_enqueue_scripts", "plugin_posttype_enqueue_calc");
?>
