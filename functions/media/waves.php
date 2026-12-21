<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : waves.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Wellenform der Tonaufnahmen. Auf dem Server laesst sich eine Tondatei nicht lesen; das uebernimmt der Browser
// (assets/js/admin/media-wave.js), einmal je Datei, danach steht sie am Beitrag. "Dateien finden" schickt sie beim Anlegen
// gleich mit; was dann noch fehlt, berechnet der Browser dessen, der in der Verwaltung die Liste der Eintraege oder
// "Beitraege uebernehmen" oeffnet (media-waves.js). Ohne sie zeigt die Seite gleich hohe Balken.

const DJS_MEDIA_WAVE_META = "_djs_media_wave";
const DJS_MEDIA_WAVE_BARS = 44;
// So viele speichert ein Aufruf: Danach baut der Server das Verzeichnis neu, darum nicht jede einzeln
const DJS_MEDIA_WAVE_PACK = 25;

// Wellenform (Hoehen in Prozent) und Laenge einer Aufnahme: ["wave" => [...], "seconds"]; leer bzw. 0, solange sie
// fehlt oder zu einer anderen Datei gehoert.
function djs_media_wave(int $post_id, string $url): array {
    $data = json_decode((string) get_post_meta($post_id, DJS_MEDIA_WAVE_META, true), true);
    $fits = is_array($data) && ($data["file"] ?? "") === md5($url) && is_array($data["wave"] ?? null);
    return ["wave" => $fits ? array_map("intval", $data["wave"]) : [], "seconds" => $fits ? (int) ($data["seconds"] ?? 0) : 0];
}

// Was der Browser geschickt hat, geprueft: ["seconds", "wave"], oder null, wenn es keine Wellenform ist.
function djs_media_wave_clean($data): ?array {
    $wave = is_array($data) ? ($data["wave"] ?? null) : null;
    if (!is_array($wave) || count($wave) !== DJS_MEDIA_WAVE_BARS || array_filter($wave, static fn($height): bool => !is_numeric($height))) {
        return null;
    }
    $seconds = is_numeric($data["seconds"] ?? null) ? (int) $data["seconds"] : 0;
    return ["seconds" => max(0, min(DAY_IN_SECONDS, $seconds)), "wave" => array_map(static fn($height): int => max(0, min(100, (int) $height)), array_values($wave))];
}

// Speichert die Wellenform an einem Eintrag. Falsch, wenn die Daten nicht passen oder der Eintrag inzwischen eine andere
// Datei hat ($file leer: die Datei, die gerade drinsteht).
function djs_media_wave_save(int $post_id, $data, string $file = ""): bool {
    $post = get_post($post_id);
    $wave = djs_media_wave_clean($data);
    $url = $post instanceof WP_Post && $post->post_type === MEDIA_POST_TYPE ? (string) (djs_media_own_file($post->post_content)["url"] ?? "") : "";
    if ($wave === null || $url === "" || ($file !== "" && $file !== $url)) {
        return false;
    }
    update_post_meta($post_id, DJS_MEDIA_WAVE_META, wp_json_encode(["file" => md5($url)] + $wave));
    return true;
}

// POST djs/v1/media-wave: {items: [{id, file, seconds, wave}, ...]}. Antwort: {saved: [IDs]}
add_action("rest_api_init", function (): void {
    register_rest_route("djs/v1", "/media-wave", [
        "methods" => "POST",
        "permission_callback" => static fn(): bool => current_user_can("edit_posts"),
        "args" => ["items" => ["type" => "array", "required" => true, "minItems" => 1, "maxItems" => DJS_MEDIA_WAVE_PACK, "items" => ["type" => "object"]]],
        "callback" => static function (WP_REST_Request $request): array {
            $saved = [];
            foreach ((array) $request["items"] as $item) {
                $id = absint($item["id"] ?? 0);
                $file = is_string($item["file"] ?? null) ? $item["file"] : "";
                if ($id && $file !== "" && current_user_can("edit_post", $id) && djs_media_wave_save($id, $item, $file)) {
                    $saved[] = $id;
                }
            }
            return ["saved" => $saved];
        },
    ]);
});

// Aufnahmen, deren Wellenform noch fehlt: [["id", "url"], ...]
function djs_media_waves_missing(): array {
    $missing = [];
    foreach (djs_media_index()->entries() as $entry) {
        if ($entry["kind"] === "sound" && !$entry["wave"] && (string) $entry["file"] !== "" && current_user_can("edit_post", (int) $entry["id"])) {
            $missing[] = ["id" => (int) $entry["id"], "url" => (string) $entry["file"]];
        }
    }
    return $missing;
}

// Skript der Verwaltung; media-wave.js, das die Datei liest, kommt mit
function djs_media_wave_script(string $handle, string $file): void {
    $add = static function (string $handle, string $file, array $needs): void {
        wp_enqueue_script($handle, DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . $file, $needs, (string) @filemtime(DJS_POSTTYPE_PLUGIN_ASSETS_PATH . $file), true);
    };
    $add("djs-media-wave", "js/admin/media-wave.js", []);
    $add($handle, $file, ["djs-media-wave"]);
}

add_action("admin_enqueue_scripts", function (): void {
    $screen = get_current_screen();
    if (!$screen || $screen->post_type !== MEDIA_POST_TYPE || !($screen->base === "edit" || str_contains((string) $screen->id, DJS_MEDIA_MIGRATION_PAGE))) {
        return;
    }
    $missing = djs_media_waves_missing();
    if (!$missing) {
        return;
    }
    djs_media_wave_script("djs-media-waves", "js/admin/media-waves.js");
    wp_localize_script("djs-media-waves", "djsMediaWaves", [
        "url" => rest_url("djs/v1/media-wave"),
        "nonce" => wp_create_nonce("wp_rest"),
        "bars" => DJS_MEDIA_WAVE_BARS,
        "pack" => DJS_MEDIA_WAVE_PACK,
        "items" => $missing,
        /* translators: 1: number of recordings done, 2: number of all recordings */
        "progress" => __('Waveforms of the recordings: %1$d of %2$d', DJS_POSTTYPE_PLUGIN),
        "wait" => __("Your browser is reading the sound files. Leave this page open; what is done stays saved.", DJS_POSTTYPE_PLUGIN),
        "done" => __("Done. All recordings have their waveform.", DJS_POSTTYPE_PLUGIN),
        /* translators: %s: file names */
        "failed" => __("Missing or not readable, these keep bars of equal height: %s", DJS_POSTTYPE_PLUGIN),
        "again" => __("Not everything could be saved. Reload the page to continue.", DJS_POSTTYPE_PLUGIN),
    ]);
});
