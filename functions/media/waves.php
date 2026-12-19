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
// dessen, der in der Verwaltung die Liste der Eintraege oder "Beitraege uebernehmen" oeffnet
// (assets/js/admin/media-waves.js) - einmal je Datei, danach steht sie am Beitrag. Ohne sie zeigt die Seite gleich
// hohe Balken.

const DJS_MEDIA_WAVE_META = "_djs_media_wave";
const DJS_MEDIA_WAVE_BARS = 44;

// Wellenform (Hoehen in Prozent) und Laenge einer Aufnahme: ["wave" => [...], "seconds"]; leer bzw. 0, solange sie
// fehlt oder zu einer anderen Datei gehoert.
function djs_media_wave(int $post_id, string $url): array {
    $data = json_decode((string) get_post_meta($post_id, DJS_MEDIA_WAVE_META, true), true);
    $fits = is_array($data) && ($data["file"] ?? "") === md5($url) && is_array($data["wave"] ?? null);
    return ["wave" => $fits ? array_map("intval", $data["wave"]) : [], "seconds" => $fits ? (int) ($data["seconds"] ?? 0) : 0];
}

add_action("rest_api_init", function (): void {
    register_rest_route("djs/v1", "/media-wave", [
        "methods" => "POST",
        "permission_callback" => static fn(WP_REST_Request $request): bool => get_post_type((int) $request["id"]) === MEDIA_POST_TYPE && current_user_can("edit_post", (int) $request["id"]),
        "args" => [
            "id" => ["type" => "integer", "required" => true],
            "file" => ["type" => "string", "required" => true],
            "seconds" => ["type" => "integer", "required" => true, "minimum" => 0, "maximum" => 86400],
            "wave" => ["type" => "array", "required" => true, "minItems" => DJS_MEDIA_WAVE_BARS, "maxItems" => DJS_MEDIA_WAVE_BARS, "items" => ["type" => "integer", "minimum" => 0, "maximum" => 100]],
        ],
        "callback" => static function (WP_REST_Request $request) {
            $post = get_post((int) $request["id"]);
            $file = $post instanceof WP_Post ? djs_media_own_file($post->post_content) : [];
            if (($file["url"] ?? "") !== $request["file"]) {
                return new WP_Error("djs_media_file", __("This recording is no longer part of the entry.", DJS_POSTTYPE_PLUGIN), ["status" => 409]);
            }
            update_post_meta($post->ID, DJS_MEDIA_WAVE_META, wp_json_encode(["file" => md5($file["url"]), "seconds" => (int) $request["seconds"], "wave" => array_map("intval", $request["wave"])]));
            return ["saved" => true];
        },
    ]);
});

// Aufnahmen, deren Wellenform noch fehlt: [["id", "url"], ...]
function djs_media_waves_missing(int $limit = 40): array {
    $missing = [];
    foreach (djs_media_index()->entries() as $entry) {
        if ($entry["kind"] === "sound" && !$entry["wave"] && current_user_can("edit_post", (int) $entry["id"])) {
            $missing[] = ["id" => (int) $entry["id"], "url" => (string) $entry["file"]];
        }
    }
    return array_slice($missing, 0, $limit);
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
    $js = "js/admin/media-waves.js";
    wp_enqueue_script("djs-media-waves", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . $js, [], (string) @filemtime(DJS_POSTTYPE_PLUGIN_ASSETS_PATH . $js), true);
    wp_localize_script("djs-media-waves", "djsMediaWaves", [
        "url" => rest_url("djs/v1/media-wave"),
        "nonce" => wp_create_nonce("wp_rest"),
        "bars" => DJS_MEDIA_WAVE_BARS,
        "items" => $missing,
        /* translators: 1: number of recordings done, 2: number of all recordings */
        "progress" => __('Waveforms of the recordings: %1$d of %2$d', DJS_POSTTYPE_PLUGIN),
    ]);
});
