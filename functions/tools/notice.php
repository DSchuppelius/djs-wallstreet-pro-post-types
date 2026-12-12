<?php
/*
 * Created on   : Sat Dec 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : notice.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Hinweis "ohne Gewaehr" unter jedem einzelnen Tool (Rechner wie Tabellen): Die Tools koennen
// Fehler enthalten, ihre Ergebnisse sind vor der Verwendung zu pruefen. Ein Text fuer alle Tools
// der Website - kein Tool muss dafuer angefasst werden. In Bereichen, in denen es um Sicherheit
// geht (Statik, Elektroinstallation, Gesundheit ...), steht eine deutlichere Fassung.
//
// Form: Das Theme setzt den Hinweis als eigene Kachel unter das Tool, als rotes Symbol oben rechts
// im Tool (Klick oeffnet den Text als Dialog) oder beides - es holt sich die Teile ueber
// djs_tool_notice(). Ein Theme, das das nicht tut, bekommt ihn ans Ende des Inhalts gehaengt.
//
// Einstellungen: Toolbox > Einstellungen > Hinweis (Texte, Bereiche der deutlichen Fassung, Link
// zu den ausfuehrlichen Nutzungshinweisen, Abschalten). Stile: assets/css/djs-tools.css
// (.djs-tool-notice). Filter: djs_tool_notice_strict (bool, Post-ID), djs_tool_notice (Teile, Post-ID),
// djs_tool_notice_in_content (false: das Theme setzt den Hinweis selbst, siehe djs_tool_notice()).

// Bereiche und Unterbereiche (Slugs) mit der deutlichen Fassung, solange nichts eingestellt ist.
const DJS_TOOL_NOTICE_STRICT_AREAS = "statik, dach-und-fundament, bau-und-ausbau, haustechnik, tiefbau-und-wasser, elektroinstallation, gesundheit-und-sport";

function djs_tool_notice_default_text(bool $strict): string {
    return $strict
        ? __("This tool only gives a rough orientation and may contain errors. It does not replace planning, calculation, inspection or advice by a qualified professional (e.g. structural engineer, electrician, physician). Never base safety-relevant decisions on it alone. All information without guarantee.", DJS_POSTTYPE_PLUGIN)
        : __("All information and results without guarantee. The tools and tables were created with care, but may contain errors - please check the results yourself before using them. They do not replace professional advice.", DJS_POSTTYPE_PLUGIN);
}

/** Slugs der Bereiche mit der deutlichen Fassung. "-" im Feld: kein Bereich. */
function djs_tool_notice_strict_areas(): array {
    $raw = trim((string) djs_tool_setting("tool_notice_strict_areas", DJS_TOOL_NOTICE_STRICT_AREAS));
    if ($raw === "-") {
        return [];
    }
    return array_values(array_filter(array_map("sanitize_title", preg_split('/[\s,;]+/', $raw) ?: [])));
}

/** Gilt fuer das Tool die deutliche Fassung? Es zaehlt jeder Bereich auf dem Weg zum Tool. */
function djs_tool_notice_is_strict(int $post_id): bool {
    $strict = false;
    $areas = djs_tool_notice_strict_areas();
    if ($areas) {
        foreach (djs_tools_area_path($post_id) as $step) {
            if (in_array((string) $step["slug"], $areas, true)) {
                $strict = true;
                break;
            }
        }
    }
    return (bool) apply_filters("djs_tool_notice_strict", $strict, $post_id);
}

/**
 * Der Hinweis zu einem Tool in Teilen - fuer Themes, die ihn selbst setzen (eigene Kachel zwischen
 * Tool und naechstem Abschnitt). Leer, wenn er abgeschaltet ist.
 *
 * @return array{strict: bool, label: string, text: string, url: string, link: string, style: string}|array{}
 *         text ist fertiges HTML (wp_kses_post, Zeilenumbrueche als <br>), der Rest reiner Text;
 *         style nennt die Form im Theme (tile, icon, both).
 */
function djs_tool_notice(int $post_id): array {
    if (djs_tool_setting("tool_notice_off", false)) {
        return [];
    }
    $strict = djs_tool_notice_is_strict($post_id);
    $text = trim((string) djs_tool_setting($strict ? "tool_notice_strict_text" : "tool_notice_text", ""));
    $text = $text !== "" ? $text : djs_tool_notice_default_text($strict);
    $style = (string) djs_tool_setting("tool_notice_style", "tile");
    return (array) apply_filters("djs_tool_notice", [
        "strict" => $strict,
        "label" => $strict ? __("Important notice:", DJS_POSTTYPE_PLUGIN) : __("Notice:", DJS_POSTTYPE_PLUGIN),
        "text" => nl2br(wp_kses_post($text)),
        "url" => trim((string) djs_tool_setting("tool_notice_url", "")),
        "link" => __("Terms of use of the tools", DJS_POSTTYPE_PLUGIN),
        // Form im Theme: tile (eigene Kachel unter dem Tool), icon (rotes Symbol oben rechts im Tool,
        // der Text im Dialog), both. Ohne Theme-Unterstuetzung steht der Hinweis am Ende des Inhalts.
        "style" => in_array($style, ["tile", "icon", "both"], true) ? $style : "tile",
    ], $post_id);
}

function djs_tool_notice_html(int $post_id): string {
    $notice = djs_tool_notice($post_id);
    if (!$notice) {
        return "";
    }
    $link = $notice["url"] !== ""
        ? ' <a href="' . esc_url($notice["url"]) . '">' . esc_html($notice["link"]) . "</a>"
        : "";
    // <div> statt <aside>: Die Druckansicht der Tools blendet <aside> aus, der Hinweis gehoert aufs Blatt.
    return '<div class="djs-tool-notice' . ($notice["strict"] ? " djs-tool-notice--strict" : "") . '" role="note"><p><strong>'
        . esc_html($notice["label"]) . "</strong> " . $notice["text"] . $link . "</p></div>";
}

// Ans Ende des Inhalts, nach wpautop und Shortcodes. Nur auf der Einzelseite des Tools selbst -
// nicht in Auszuegen, Feeds oder wenn ein anderer Inhalt in derselben Seite durch the_content laeuft.
// Ein Theme, das den Hinweis selbst setzt (djs_tool_notice()), schaltet das ab:
// add_filter("djs_tool_notice_in_content", "__return_false").
add_filter("the_content", function ($content) {
    if (!is_string($content) || !is_singular(TOOL_POST_TYPE) || !in_the_loop() || !is_main_query()) {
        return $content;
    }
    $post_id = (int) get_the_ID();
    if ($post_id !== (int) get_queried_object_id() || str_contains($content, "djs-tool-notice")) {
        return $content;
    }
    if (!apply_filters("djs_tool_notice_in_content", true, $post_id)) {
        return $content;
    }
    return $content . djs_tool_notice_html($post_id);
}, 30);
