<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : fields.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "entries/class-entry-fields.php";
require_once __DIR__ . "/class-guide-text.php";

// Die Angaben eines Ratgebers. Schritte, Benoetigtes, Werte zum Notieren und Tools stehen im Inhalt des
// Beitrags (DJS_Guide_Text); hier steht nur, was sich dort nicht ablesen laesst. Geprueft, gespeichert und
// eingegeben werden die Felder ueber DJS_Entry_Fields.

const DJS_GUIDE_META_PREFIX = "guide_";

// Aufbau: siehe DJS_Entry_Fields
function djs_guide_fields(): array {
    return [
        "duration" => ["number", __("Duration in minutes", DJS_POSTTYPE_PLUGIN), __("How long it takes altogether. Empty: no statement.", DJS_POSTTYPE_PLUGIN), 60000],
        "checked" => ["date", __("As of", DJS_POSTTYPE_PLUGIN), __("Day on which the guide was last checked. Empty: the day of the last change.", DJS_POSTTYPE_PLUGIN), 10],
        "level" => ["select", __("Steps are", DJS_POSTTYPE_PLUGIN), __("Only needed if the wrong headings are recognised as steps.", DJS_POSTTYPE_PLUGIN), 1, [
            "" => __("recognised automatically", DJS_POSTTYPE_PLUGIN),
            "2" => __("headings of level 2 (H2)", DJS_POSTTYPE_PLUGIN),
            "3" => __("headings of level 3 (H3)", DJS_POSTTYPE_PLUGIN),
            "4" => __("headings of level 4 (H4)", DJS_POSTTYPE_PLUGIN),
        ]],
        "keywords" => ["textarea", __("Search terms", DJS_POSTTYPE_PLUGIN), __("Further words under which the guide should be found, separated by commas. Not shown on the page.", DJS_POSTTYPE_PLUGIN), 300],
    ];
}

function djs_guide_meta(): DJS_Entry_Fields {
    static $fields = null;
    return $fields ??= new DJS_Entry_Fields(GUIDE_POST_TYPE, DJS_GUIDE_META_PREFIX, "djs_guide", "djs_guide_fields");
}
djs_guide_meta()->register();

function djs_guide_get(int $post_id, string $key): string {
    return djs_guide_meta()->get($post_id, $key);
}

// Stand: der eingetragene Tag, sonst der Tag der letzten Aenderung (Y-m-d).
function djs_guide_checked(WP_Post $post): string {
    $checked = djs_guide_get($post->ID, "checked");
    return $checked !== "" ? $checked : (string) get_post_modified_time("Y-m-d", false, $post);
}

/* -------------------------------------------------------------------------
 *  Schritte
 * ---------------------------------------------------------------------- */

// Der gespeicherte Text, wie ihn die Regeln brauchen: Beitraege aus dem klassischen Editor tragen ihre
// Absaetze nur als Leerzeilen.
function djs_guide_source(WP_Post $post): string {
    return has_blocks($post->post_content) ? $post->post_content : wpautop($post->post_content);
}

// Die Tools der Toolbox, auf die ein Text verweist, in der aufgerufenen Sprache: [Eintrag der Toolbox, ...]
function djs_guide_tools_in(string $html): array {
    $found = [];
    foreach (DJS_Guide_Text::links($html) as $url) {
        $tool = djs_guide_tool($url);
        if ($tool) {
            $found[(string) $tool["url"]] ??= $tool;
        }
    }
    return array_values($found);
}

// Das Tool zu einer Adresse; ein Pfad wie /toolbox/name/ gilt auf dieser Seite. null, wenn dort keins liegt.
function djs_guide_tool(string $url): ?array {
    $key = djs_guide_link_key($url);
    return $key === "" ? null : djs_tools_by_url()[$key] ?? null;
}

// Adresse eines Links, wie die Verzeichnisse der Tools sie fuehren (djs_tools_url_key); leer bei Sprungmarken,
// E-Mail-Adressen und Aehnlichem
function djs_guide_link_key(string $url): string {
    if (!preg_match('~^(?:https?:)?//|^/(?!/)~i', $url)) {
        return "";
    }
    return djs_tools_url_key($url[0] === "/" && !str_starts_with($url, "//") ? home_url($url) : $url);
}

// Alle Adressen, auf die die Schritte eines Ratgebers verweisen (djs_guide_link_key)
function djs_guide_link_keys(WP_Post $post): array {
    $keys = [];
    foreach (DJS_Guide_Text::split(djs_guide_source($post), (int) djs_guide_get($post->ID, "level"))["steps"] as $step) {
        $keys = array_merge($keys, array_map("djs_guide_link_key", DJS_Guide_Text::links($step["html"])));
    }
    return array_values(array_unique(array_filter($keys)));
}

/**
 * Ein Ratgeber in seinen Teilen: wie DJS_Guide_Text::split(), dazu je Schritt "values" (Werte zum
 * Notieren) und "tools" (Tools der Toolbox); "html" ist der Text ohne sie.
 *
 * $html ist die fertige Ausgabe des Inhalts (the_content), ohne Angabe der gespeicherte Text. Die Kennungen der
 * Schritte und Werte kommen immer aus dem gespeicherten Text - so gelten die Haken eines Besuchers in jeder
 * Sprache.
 */
function djs_guide_read(WP_Post $post, ?string $html = null): array {
    $level = (int) djs_guide_get($post->ID, "level");
    $source = djs_guide_parts(DJS_Guide_Text::split(djs_guide_source($post), $level));
    if ($html === null) {
        return $source;
    }
    $guide = DJS_Guide_Text::split($html, $level, $source["plan"]);
    $same = count($guide["steps"]) === count($source["steps"]);
    $guide = djs_guide_parts($guide, $same ? array_column($source["steps"], "notes") : []);
    if ($same) {
        foreach ($guide["steps"] as $n => $step) {
            $guide["steps"][$n]["key"] = $source["steps"][$n]["key"];
            if (count($step["values"]) === count($source["steps"][$n]["values"])) {
                foreach ($step["values"] as $v => $value) {
                    $guide["steps"][$n]["values"][$v]["key"] = $source["steps"][$n]["values"][$v]["key"];
                }
            }
        }
    }
    return $guide;
}

// $notes: je Schritt die Nummern der Absaetze "Notieren: ..." in der Hauptsprache
function djs_guide_parts(array $guide, array $notes = []): array {
    foreach ($guide["steps"] as $n => $step) {
        $step["tools"] = djs_guide_tools_in($step["html"]);
        $text = $step["tools"] ? DJS_Guide_Text::without_lone_links($step["html"], static fn(string $url): bool => djs_guide_tool($url) !== null) : $step["html"];
        [$step["html"], $step["values"], $step["notes"]] = DJS_Guide_Text::values($text, $notes[$n] ?? []);
        $guide["steps"][$n] = $step;
    }
    return $guide;
}

// Wie viele verschiedene Tools die Schritte eines Ratgebers nennen
function djs_guide_tool_count(array $guide): int {
    $urls = [];
    foreach ($guide["steps"] as $step) {
        $urls = array_merge($urls, array_column($step["tools"], "url"));
    }
    return count(array_unique($urls));
}
