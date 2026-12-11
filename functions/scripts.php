<?php
/*
 * Created on   : Fri Sep 16 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : scripts.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

function plugin_posttype_custom_enqueue_css() {
    global $pagenow;

    if (in_array($pagenow, ["post.php", "post-new.php", "page-new.php", "page.php"])) {
        wp_enqueue_style("post-type_meta-box-css",  DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "css/admin/meta-box.css");
    }

    wp_enqueue_style("drag-drop",                   DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "customizer/drag-drop.css");
}
add_action("admin_print_styles", "plugin_posttype_custom_enqueue_css", 10);

// Zahlen in der Schreibweise der Seite (assets/js/djs-number.js, Anleitung: docs/ZAHLEN.md): window.djsNumber
// fuer Tools, die eine formatierte Zahl weiterverarbeiten. Steht im <head> und ohne defer, weil die Skripte
// im Inhalt es beim Laden sofort aufrufen. Registriert auf jeder Seite (Rechner und Ergebnistabellen lesen
// Zahlen damit), eingebunden auf jedem einzelnen Tool und ueberall, wo der Inhalt es aufruft.
function plugin_posttype_register_number() {
    $file = DJS_POSTTYPE_PLUGIN_ASSETS_PATH . "js/djs-number.js";
    if (!is_readable($file)) {
        return;
    }
    wp_register_script("djs-number", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "js/djs-number.js", [], (string) filemtime($file), false);
}
add_action("wp_enqueue_scripts", "plugin_posttype_register_number", 1);

function plugin_posttype_enqueue_number() {
    if (!is_singular() || !wp_script_is("djs-number", "registered")) {
        return;
    }
    $post = get_queried_object();
    $needed = $post instanceof WP_Post
        && ($post->post_type === TOOL_POST_TYPE || str_contains((string) $post->post_content, "djsNumber"));
    if (apply_filters("djs_number_enqueue", $needed, $post)) {
        wp_enqueue_script("djs-number");
    }
}
add_action("wp_enqueue_scripts", "plugin_posttype_enqueue_number");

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
        ["djs-number"],
        is_file($file) ? (string) filemtime($file) : null,
        ["strategy" => "defer", "in_footer" => true]
    );
}
add_action("wp_enqueue_scripts", "plugin_posttype_enqueue_calc");

// Ergebnistabellen der Rechner (assets/js/djs-tool-tables.js): Sortieren und CSV fuer die
// Tabellen, die ein Rechner bei jedem Lauf neu in .djs-sb__out schreibt. Geladen nur, wo der
// Inhalt einen solchen Ergebnisbereich hat - egal ob Tool, Seite oder Beitrag.
function plugin_posttype_enqueue_tool_tables() {
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    $needed = $post instanceof WP_Post && str_contains((string) $post->post_content, "djs-sb__out");
    if (!apply_filters("djs_tool_tables_enqueue", $needed, $post)) {
        return;
    }
    $file = DJS_POSTTYPE_PLUGIN_ASSETS_PATH . "js/djs-tool-tables.js";
    if (!is_readable($file)) {
        return;
    }
    wp_enqueue_script(
        "djs-tool-tables",
        DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "js/djs-tool-tables.js",
        ["djs-number"],
        (string) filemtime($file),
        ["strategy" => "defer", "in_footer" => true]
    );
}
add_action("wp_enqueue_scripts", "plugin_posttype_enqueue_tool_tables");

// Gemeinsame Stile der Werkzeuge (assets/css/djs-tools.css): auf jedem einzelnen Werkzeug, sonst
// nur dort, wo der Inhalt den Baukasten oder ein altes Formular enthaelt. Im Quelltext der Seite
// steht dann <link id="djs-tools-css" ...>.
function plugin_posttype_enqueue_tool_styles() {
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    $needed = false;
    if ($post instanceof WP_Post) {
        $content = (string) $post->post_content;
        $needed = $post->post_type === TOOL_POST_TYPE
            || str_contains($content, "djs-sb")
            || str_contains($content, "angular-app")
            || str_contains($content, "angularapp");
    }
    if (!apply_filters("djs_tools_style_enqueue", $needed, $post)) {
        return;
    }
    $file = DJS_POSTTYPE_PLUGIN_ASSETS_PATH . "css/djs-tools.css";
    if (!is_readable($file)) {
        return;
    }
    wp_enqueue_style("djs-tools", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "css/djs-tools.css", [], (string) filemtime($file));
}
add_action("wp_enqueue_scripts", "plugin_posttype_enqueue_tool_styles", 20);

// Optik-Baustein der Baurechner (assets/js/djs-bk.js, assets/css/djs-bk.css): Bildknoepfe statt
// Auswahlfeldern, Kennzahl-Kacheln, Reiter und Tacho. Geladen auf jedem einzelnen Werkzeug; der
// Inhalt ruft ihn ueber die Warteschlange auf - (window.djsBKq = window.djsBKq || []).push(["wurzel-id", {...}]).
// Das Skript steht im Footer, ein direkter Aufruf von window.djsBK() im Inhalt kaeme zu frueh.
function plugin_posttype_enqueue_tool_bk() {
    if (!is_singular(TOOL_POST_TYPE)) {
        return;
    }
    if (!apply_filters("djs_tool_bk_enqueue", true, get_queried_object())) {
        return;
    }
    $css = DJS_POSTTYPE_PLUGIN_ASSETS_PATH . "css/djs-bk.css";
    $js  = DJS_POSTTYPE_PLUGIN_ASSETS_PATH . "js/djs-bk.js";
    if (is_readable($css)) {
        wp_enqueue_style("djs-bk", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "css/djs-bk.css", [], (string) filemtime($css));
    }
    if (is_readable($js)) {
        // Kennzahl-Kacheln trennen Zahl und Einheit mit dem Tausendertrenner der Seite (djs-number.js)
        $deps = wp_script_is("djs-number", "registered") ? ["djs-number"] : [];
        wp_enqueue_script("djs-bk", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "js/djs-bk.js", $deps, (string) filemtime($js), true);
        // Beschriftungen in der Sprache der Seite
        wp_localize_script("djs-bk", "djsBKL10n", [
            "highest" => __("Highest load:", DJS_POSTTYPE_PLUGIN),
            "percent" => __("percent", DJS_POSTTYPE_PLUGIN),
            "extras" => __("Extras", DJS_POSTTYPE_PLUGIN),
            "results" => __("Results", DJS_POSTTYPE_PLUGIN),
            "inputs" => __("Inputs", DJS_POSTTYPE_PLUGIN),
        ]);
    }
}
add_action("wp_enqueue_scripts", "plugin_posttype_enqueue_tool_bk", 21);

// Teilen-Leiste unter den Werkzeugen (assets/js/djs-share.js): Knoepfe "Link mit Eingaben kopieren"
// und "Drucken", Stile in djs-tools.css (.djs-share). Geladen auf jedem einzelnen Werkzeug, auf
// Seiten und Beitraegen nur, wo der Inhalt sie aufruft. Das Skript tut nichts, solange der Inhalt
// es nicht aufruft - (window.djsShareQ = window.djsShareQ || []).push({}). Es muss aber schon da
// sein, bevor die Werkzeuge auf den Aufruf umgestellt werden: Hinge das Laden am Aufruf im
// Inhalt, liesse sich vor der Umstellung nicht pruefen, ob die Datei ankommt.
function plugin_posttype_enqueue_tool_share() {
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    $needed = $post instanceof WP_Post
        && ($post->post_type === TOOL_POST_TYPE || str_contains((string) $post->post_content, "djsShareQ"));
    if (!apply_filters("djs_tool_share_enqueue", $needed, $post)) {
        return;
    }
    $file = DJS_POSTTYPE_PLUGIN_ASSETS_PATH . "js/djs-share.js";
    if (!is_readable($file)) {
        return;
    }
    wp_enqueue_script(
        "djs-share",
        DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "js/djs-share.js",
        [],
        (string) filemtime($file),
        ["strategy" => "defer", "in_footer" => true]
    );
    // Beschriftungen in der Sprache der Seite
    wp_localize_script("djs-share", "djsShareL10n", [
        "link" => __("Copy link with inputs", DJS_POSTTYPE_PLUGIN),
        "copied" => __("Link copied", DJS_POSTTYPE_PLUGIN),
        "print" => __("Print", DJS_POSTTYPE_PLUGIN),
    ]);
}
add_action("wp_enqueue_scripts", "plugin_posttype_enqueue_tool_share");
?>
