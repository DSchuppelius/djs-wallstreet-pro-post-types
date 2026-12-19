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

require_once __DIR__ . "/class-solution-text.php";

// Die Angaben eines Eintrags unter "Fehler und Loesungen": welche es gibt, wie sie gespeichert und
// gelesen werden. Maske, REST-Schnittstelle, Umzug und Verzeichnis richten sich alle nach
// djs_solution_fields().
//
// Die Namen der Felder beginnen ohne Unterstrich (solution_message ...): So uebersetzt sie das Plugin
// fuer Mehrsprachigkeit wie die Textfelder der anderen Inhaltstypen. Die Schritte der Loesung stehen im
// Inhalt des Beitrags - mit Listen, Befehlen und Bildern.

const DJS_SOLUTION_META_PREFIX = "solution_";

// Schluessel => [Art, Beschriftung, Hilfetext, hoechstens Zeichen, bei "select" die Auswahl]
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

// Reiner Text: gueltiges UTF-8 ohne Steuerzeichen. Bewusst nicht sanitize_text_field(): Das loescht
// Stellen wie "<deb@sury.org>" oder "%08", die in Fehlermeldungen vorkommen. Die Felder enthalten nie
// HTML - ausgegeben werden sie ueberall maskiert (DJS_Solution_Text::format() oder esc_html()).
function djs_solution_clean_text(string $text, bool $multiline): string {
    $text = str_replace(["\r\n", "\r"], "\n", wp_check_invalid_utf8($text));
    $text = (string) preg_replace($multiline ? '/[^\P{Cc}\n\t]+/u' : '/[\p{Cc}\s]+/u', $multiline ? "" : " ", $text);
    return trim($text);
}

function djs_solution_sanitize(string $key, $value): string {
    $field = djs_solution_fields()[$key] ?? null;
    if ($field === null || !is_scalar($value)) {
        return "";
    }
    $value = (string) $value;
    switch ($field[0]) {
        case "textarea":
            $value = djs_solution_clean_text($value, true);
            break;
        case "url":
            $value = esc_url_raw(trim($value), ["http", "https"]);
            break;
        case "date":
            $value = trim($value);
            $date = DateTime::createFromFormat("!Y-m-d", $value);
            $value = $date && $date->format("Y-m-d") === $value ? $value : "";
            break;
        case "select":
            $value = isset($field[4][$value]) ? $value : "";
            break;
        default:
            $value = djs_solution_clean_text($value, false);
    }
    // Eine gekuerzte Adresse fuehrt ins Leere
    return $field[0] === "url" ? (strlen($value) <= $field[3] ? $value : "") : trim(mb_substr($value, 0, $field[3]));
}

function djs_solution_get(int $post_id, string $key): string {
    $value = get_post_meta($post_id, DJS_SOLUTION_META_PREFIX . $key, true);
    return is_scalar($value) ? (string) $value : "";
}

// Alle Angaben eines Eintrags: [Schluessel => Wert]
function djs_solution_values(int $post_id): array {
    $values = [];
    foreach (array_keys(djs_solution_fields()) as $key) {
        $values[$key] = djs_solution_get($post_id, $key);
    }
    return $values;
}

// Speichert Angaben; nicht genannte bleiben, leere entfallen.
function djs_solution_save(int $post_id, array $values): void {
    foreach (djs_solution_fields() as $key => $field) {
        if (!array_key_exists($key, $values)) {
            continue;
        }
        $value = djs_solution_sanitize($key, $values[$key]);
        if ($value !== "") {
            update_post_meta($post_id, DJS_SOLUTION_META_PREFIX . $key, wp_slash($value));
        } else {
            delete_post_meta($post_id, DJS_SOLUTION_META_PREFIX . $key);
        }
    }
}

// Jeder Schreibweg (REST, WP-CLI, Import) geht durch dieselbe Pruefung.
add_action("init", function (): void {
    foreach (array_keys(djs_solution_fields()) as $key) {
        register_post_meta(SOLUTION_POST_TYPE, DJS_SOLUTION_META_PREFIX . $key, [
            "type" => "string",
            "single" => true,
            "sanitize_callback" => static fn($value): string => djs_solution_sanitize($key, $value),
            "auth_callback" => static fn($allowed, $meta_key, $post_id): bool => current_user_can("edit_post", (int) $post_id),
        ]);
    }
}, 20);

// Ueber die REST-Schnittstelle ein Feld "djs_solution" mit allen Angaben. Passwortgeschuetzt: leer,
// ausser fuer Benutzer, die den Eintrag bearbeiten duerfen.
add_action("rest_api_init", function (): void {
    $properties = array_fill_keys(array_keys(djs_solution_fields()), ["type" => "string"]);
    register_rest_field(SOLUTION_POST_TYPE, "djs_solution", [
        "get_callback" => static function (array $data): array {
            $post = get_post((int) ($data["id"] ?? 0));
            $open = $post instanceof WP_Post && (!djs_tool_is_protected($post) || current_user_can("edit_post", $post->ID));
            return $open ? djs_solution_values($post->ID) : array_fill_keys(array_keys(djs_solution_fields()), "");
        },
        "update_callback" => static function ($value, WP_Post $post) {
            if (!current_user_can("edit_post", $post->ID)) {
                return new WP_Error("rest_forbidden", __("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), ["status" => 403]);
            }
            djs_solution_save($post->ID, (array) $value);
            return true;
        },
        "schema" => ["type" => "object", "context" => ["view", "edit"], "properties" => $properties, "additionalProperties" => false],
    ]);
});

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

// Die Tools der Toolbox nach Adresse (djs_tools_url_key), in der aufgerufenen Sprache. Die Adresse gilt in
// jeder Sprache: Eingetragen sein kann auch die einer Uebersetzung, und beim Lesen des Felds in einer weiteren
// Sprache setzt das Plugin fuer Mehrsprachigkeit deren Adresse ein.
function djs_solution_toolbox(): array {
    static $tools = null;
    if ($tools === null) {
        $tools = [];
        foreach (djs_tools_localized(is_multisite() ? djs_tools_network_index() : djs_tools_site_index()) as $tool) {
            $urls = array_merge([$tool["main_url"] ?? "", $tool["url"]], array_column((array) ($tool["i18n"] ?? []), "url"));
            foreach (array_filter(array_map("strval", $urls)) as $url) {
                $tools[djs_tools_url_key($url)] ??= $tool;
            }
        }
    }
    return $tools;
}

// Passende Tools eines Eintrags: die eingetragenen, sonst das Nachschlage-Tool zum Fehlercode.
// Adressen, die nicht (mehr) in der Toolbox stehen, entfallen - die Maske weist darauf hin.
function djs_solution_tools(int $post_id): array {
    $found = [];
    foreach (djs_solution_tool_lines($post_id) as $url) {
        $tool = djs_solution_toolbox()[djs_tools_url_key($url)] ?? null;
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
        foreach (djs_solution_toolbox() as $key => $tool) {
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
