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
require_once __DIR__ . "/class-solution-text.php";

// Die Angaben eines Eintrags unter "Fehler und Loesungen". Geprueft, gespeichert und eingegeben werden sie
// ueber DJS_Entry_Fields. Die Schritte der Loesung stehen im Inhalt des Beitrags - mit Listen, Befehlen
// und Bildern.

const DJS_SOLUTION_META_PREFIX = "solution_";

// Aufbau: siehe DJS_Entry_Fields
function djs_solution_fields(): array {
    return [
        "message" => ["textarea", __("Error message", DJS_POSTTYPE_PLUGIN), __("The wording as it appears on the screen. Visitors paste their message into the search field and find the entry by it.", DJS_POSTTYPE_PLUGIN), 1000],
        "code" => ["text", __("Error code", DJS_POSTTYPE_PLUGIN), __("For example 0x00000709, Event 4012 or ERR_CONTENT_DECODING_FAILED. Several codes separated by commas: the first one is shown, the search finds all of them.", DJS_POSTTYPE_PLUGIN), 200],
        "service" => ["text", __("Program or service", DJS_POSTTYPE_PLUGIN), "", 120],
        "fix" => ["textarea", __("Short solution", DJS_POSTTYPE_PLUGIN), __("One or two sentences. Shown right below the message and in the overview; the individual steps belong in the content of the entry.", DJS_POSTTYPE_PLUGIN), 400],
        "cause" => ["textarea", __("Cause", DJS_POSTTYPE_PLUGIN), __("Commands and file names between `backticks` are shown as code - in all text fields of this box.", DJS_POSTTYPE_PLUGIN), 1500],
        "note" => ["textarea", __("What to watch out for", DJS_POSTTYPE_PLUGIN), "", 1500],
        "checked" => ["date", __("As of", DJS_POSTTYPE_PLUGIN), __("Day on which the solution was last checked. Empty: the day of the last change.", DJS_POSTTYPE_PLUGIN), 10],
        "origin" => ["select", __("Origin", DJS_POSTTYPE_PLUGIN), "", 10, [
            "" => __("No statement", DJS_POSTTYPE_PLUGIN),
            "own" => __("Solved ourselves", DJS_POSTTYPE_PLUGIN),
            "source" => __("Summarised from a source", DJS_POSTTYPE_PLUGIN),
        ]],
        "source_name" => ["text", __("Name of the source", DJS_POSTTYPE_PLUGIN), "", 200],
        "source_url" => ["url", __("Address of the source", DJS_POSTTYPE_PLUGIN), "", 500],
        "tools" => ["textarea", __("Matching tools", DJS_POSTTYPE_PLUGIN), __("Addresses of tools from the toolbox, one per line. Title and icon come from the toolbox.", DJS_POSTTYPE_PLUGIN), 2000],
        "keywords" => ["textarea", __("Search terms", DJS_POSTTYPE_PLUGIN), __("Further words under which the entry should be found, separated by commas. Not shown on the page.", DJS_POSTTYPE_PLUGIN), 300],
    ];
}

// Felder, deren Wert Sprache ist (fuer Uebersetzung und Suche)
function djs_solution_text_fields(): array {
    return ["message", "service", "fix", "cause", "note", "keywords"];
}

function djs_solution_meta(): DJS_Entry_Fields {
    static $fields = null;
    return $fields ??= new DJS_Entry_Fields(SOLUTION_POST_TYPE, DJS_SOLUTION_META_PREFIX, "djs_solution", "djs_solution_fields");
}
djs_solution_meta()->register();

function djs_solution_sanitize(string $key, $value): string {
    return djs_solution_meta()->sanitize($key, $value);
}

function djs_solution_get(int $post_id, string $key): string {
    return djs_solution_meta()->get($post_id, $key);
}

// Alle Angaben eines Eintrags: [Schluessel => Wert]
function djs_solution_values(int $post_id): array {
    return djs_solution_meta()->values($post_id);
}

// Speichert Angaben; nicht genannte bleiben, leere entfallen.
function djs_solution_save(int $post_id, array $values): void {
    djs_solution_meta()->save($post_id, $values);
}

/* -------------------------------------------------------------------------
 *  Angaben fuer die Ausgabe
 * ---------------------------------------------------------------------- */

// Die Fehlercodes eines Eintrags, der erste ist der angezeigte. Codes sind in jeder Sprache gleich, bis auf
// das Wort vor einer Ereignisnummer: "Ereignis 4012" heisst in der englischen Fassung "Event 4012".
function djs_solution_codes(string $code): array {
    $codes = array_values(array_filter(array_map("trim", explode(",", $code)), static fn(string $part): bool => $part !== ""));
    if (djs_tools_language() === "") {
        return $codes;
    }
    /* translators: %s: number of an event in the Windows event log, e.g. "Event 4012" */
    return array_map(static fn(string $part): string => preg_match('/^(?:Ereignis|Event)(?:[- ]?ID)?:?\s+(\d{1,5})$/iu', $part, $m) ? sprintf(__("Event %s", DJS_POSTTYPE_PLUGIN), $m[1]) : $part, $codes);
}

// Stand: der eingetragene Tag, sonst der Tag der letzten Aenderung (Y-m-d).
function djs_solution_checked(WP_Post $post): string {
    $checked = djs_solution_get($post->ID, "checked");
    return $checked !== "" ? $checked : (string) get_post_modified_time("Y-m-d", false, $post);
}

// Herkunft: ["kind" => "own"|"source"|"", "label", "name", "url"]
function djs_solution_origin(int $post_id): array {
    $kind = djs_solution_get($post_id, "origin");
    $name = djs_solution_get($post_id, "source_name");
    $url = djs_solution_get($post_id, "source_url");
    $labels = djs_solution_fields()["origin"][4];
    return [
        "kind" => $kind,
        "label" => $kind !== "" ? (string) ($labels[$kind] ?? "") : "",
        "name" => $name !== "" ? $name : preg_replace("/^www\./", "", (string) wp_parse_url($url, PHP_URL_HOST)),
        "url" => $url,
    ];
}

// Passende Tools eines Eintrags: die eingetragenen, sonst das Nachschlage-Tool zum Fehlercode.
// Adressen, die nicht (mehr) in der Toolbox stehen, entfallen - die Maske weist darauf hin.
function djs_solution_tools(int $post_id): array {
    $found = [];
    foreach (djs_solution_tool_lines($post_id) as $url) {
        $tool = djs_tools_by_url()[djs_tools_url_key($url)] ?? null;
        if ($tool) {
            $found[(string) $tool["url"]] = $tool;
        }
    }
    if (!$found) {
        $code = djs_solution_codes(djs_solution_get($post_id, "code"))[0] ?? "";
        $lookup = $code !== "" ? djs_solution_lookup_for($code) : null;
        if ($lookup) {
            $found[] = $lookup["tool"];
        }
    }
    return array_values($found);
}

// Eingetragene Adressen; ein Pfad wie /toolbox/name/ gilt auf dieser Seite.
function djs_solution_tool_lines(int $post_id): array {
    $lines = preg_split('/\s+/', djs_solution_get($post_id, "tools")) ?: [];
    return array_values(array_filter(array_map(static fn(string $line): string => str_starts_with($line, "/") ? home_url($line) : $line, $lines)));
}

/* -------------------------------------------------------------------------
 *  Nachschlage-Tools
 * ---------------------------------------------------------------------- */

// Gibt es zu einer Meldung keinen Eintrag, hilft bei bekannten Codes ein Tool der Toolbox weiter: Muster
// des Codes => Kurzadresse des Tools. Die Muster gelten in PHP und JavaScript gleich (ohne Gross- und
// Kleinschreibung), das erste passende gewinnt. Angeboten wird nur, was die Toolbox des Netzwerks enthaelt.
function djs_solution_lookups(): array {
    return (array) apply_filters("djs_solution_lookups", [
        '\b0x[0-9a-f]{8}\b' => "windows-fehlercode-entschluesseln",
        '\b[245]\d\d[ -][245]\.\d{1,3}\.\d{1,3}\b|\b[45]\.\d\.\d{1,3}\b' => "smtp-fehlercode-erklaeren",
        '\b(?:Ereignis|Event)(?:[- ]?ID)?:?\s+\d{1,5}\b|^\s*\d{3,5}\s*$' => "windows-ereignis-ids-tabelle",
    ]);
}

// Die Nachschlage-Tools, die es gibt: [["pattern" => Muster, "tool" => Eintrag der Toolbox], ...]
function djs_solution_lookup_tools(): array {
    static $lookups = null;
    if ($lookups === null) {
        $lookups = [];
        $by_slug = [];
        foreach (djs_tools_by_url() as $key => $tool) {
            $by_slug[basename((string) $key)] ??= $tool;
        }
        foreach (djs_solution_lookups() as $pattern => $slug) {
            if (isset($by_slug[$slug])) {
                $lookups[] = ["pattern" => (string) $pattern, "tool" => $by_slug[$slug]];
            }
        }
    }
    return $lookups;
}

function djs_solution_lookup_for(string $text): ?array {
    foreach (djs_solution_lookup_tools() as $lookup) {
        if (preg_match("~" . str_replace("~", "\\~", $lookup["pattern"]) . "~iu", $text)) {
            return $lookup;
        }
    }
    return null;
}
