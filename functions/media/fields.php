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

// Was ein Eintrag der Mediathek traegt. Video oder Tonaufnahme stehen im Inhalt; Laufzeit, Sender und Frist eines
// Videos holt DJS-Wallstreet-Pro Extensions beim Anbieter (djs_video_post_facts). Die Felder hier ergaenzen, was
// sich nicht erkennen laesst, und haben Vorrang.

const DJS_MEDIA_META_PREFIX = "media_";
// Laenger ist kein Video, sondern eine Uebertragung oder ein Fehler
const DJS_MEDIA_MAX_SECONDS = 6 * 3600;
// Laengster Kurztext
const DJS_MEDIA_TEXT_LENGTH = 260;

// Aufbau: siehe DJS_Entry_Fields
function djs_media_fields(): array {
    return [
        "minutes" => ["number", __("Running time in minutes", DJS_POSTTYPE_PLUGIN), __("Only if it is missing or wrong above.", DJS_POSTTYPE_PLUGIN), 360],
        "source" => ["text", __("Channel or series", DJS_POSTTYPE_PLUGIN), __("Gives the video its color. Only if it is missing or wrong above.", DJS_POSTTYPE_PLUGIN), 60],
        "until" => ["date", __("Available until", DJS_POSTTYPE_PLUGIN), __("Last day on which the video is available. Only if it is missing or wrong above.", DJS_POSTTYPE_PLUGIN), 10],
        "keywords" => ["textarea", __("Search terms", DJS_POSTTYPE_PLUGIN), __("Further words under which the entry should be found, separated by commas. Not shown on the page.", DJS_POSTTYPE_PLUGIN), 300],
    ];
}

function djs_media_meta(): DJS_Entry_Fields {
    static $fields = null;
    return $fields ??= new DJS_Entry_Fields(MEDIA_POST_TYPE, DJS_MEDIA_META_PREFIX, "djs_media", "djs_media_fields");
}
djs_media_meta()->register();

function djs_media_get(int $post_id, string $key): string {
    return djs_media_meta()->get($post_id, $key);
}

/* -------------------------------------------------------------------------
 *  Was im Inhalt steht
 * ---------------------------------------------------------------------- */

// Eigene Datei im Inhalt (<video>, <audio>, [video], [audio]): ["kind" => "video" oder "sound", "url"]; leer ohne.
function djs_media_own_file(string $content): array {
    foreach (["video" => "video", "audio" => "sound"] as $tag => $kind) {
        $url = "";
        if (preg_match('~<' . $tag . '\b([^>]*)>(.*?)</' . $tag . '>~is', $content, $m)) {
            $url = preg_match('~\ssrc\s*=\s*(["\'])(.*?)\1~is', $m[1], $src) || preg_match('~<source\b[^>]*?\ssrc\s*=\s*(["\'])(.*?)\1~is', $m[2], $src) ? $src[2] : "";
        } elseif (preg_match('~\[' . $tag . '\b([^\]]*)\]~i', $content, $m)) {
            $atts = (array) shortcode_parse_atts($m[1]);
            $name = ["src", "mp4", "m4v", "webm", "ogv", "mp3", "m4a", "ogg", "wav", "flac"];
            $url = (string) (array_values(array_filter(array_map(static fn(string $key) => $atts[$key] ?? "", $name)))[0] ?? "");
        }
        $url = esc_url_raw(html_entity_decode(trim($url), ENT_QUOTES, "UTF-8"), ["http", "https"]);
        if ($url !== "") {
            return ["kind" => $kind, "url" => $url];
        }
    }
    return [];
}

// Laenge einer eigenen Datei in Sekunden, wie WordPress sie beim Hochladen gelesen hat; 0 ohne Angabe.
function djs_media_file_seconds(string $url): int {
    $id = $url !== "" ? attachment_url_to_postid($url) : 0;
    $meta = $id ? wp_get_attachment_metadata($id) : [];
    return is_array($meta) ? (int) round((float) ($meta["length"] ?? 0)) : 0;
}

/**
 * Alles, was ueber das Video oder die Aufnahme eines Beitrags bekannt ist. Fragt nie einen Anbieter.
 *   kind      "video" oder "sound"
 *   state     "ok", "gone" (gibt es nicht mehr), "locked" (nur beim Anbieter), "unknown" (nie geprueft)
 *   seconds   Laufzeit, 0 ohne Angabe
 *   sender    Anbieter, z. B. "ZDF"; leer bei einer eigenen Datei
 *   source    Kanal oder Reihe, sonst der Anbieter
 *   until     letzter Tag, Y-m-d; leer ohne Frist
 *   link      Seite des Videos beim Anbieter
 *   file      Adresse der eigenen Datei
 *   text      Kurztext des Anbieters
 */
function djs_media_facts(WP_Post $post): array {
    $content = (string) $post->post_content;
    $videos = function_exists("djs_video_find") ? djs_video_find($content) : [];
    $known = $videos && function_exists("djs_video_post_facts") ? djs_video_post_facts($post->ID) : [];
    $file = $videos ? [] : djs_media_own_file($content);
    $video = $known ?: $videos[0] ?? [];
    $own = djs_media_meta()->values($post->ID);

    $seconds = (int) $own["minutes"] * 60 ?: (int) ($known["seconds"] ?? 0);
    if (!$seconds && $file) {
        $seconds = djs_media_file_seconds($file["url"]) ?: djs_media_wave($post->ID, $file["url"])["seconds"];
    }
    $until = $own["until"] ?: (string) ($known["until"] ?? "");
    $sender = (string) ($video["name"] ?? "");
    $facts = [
        "kind" => $file["kind"] ?? "video",
        "state" => $file ? "ok" : (string) ($known["state"] ?? "unknown"),
        "seconds" => $seconds <= DJS_MEDIA_MAX_SECONDS ? $seconds : 0,
        "sender" => $sender,
        "source" => $own["source"] ?: (string) ($known["source"] ?? "") ?: $sender,
        "until" => $until,
        "link" => (string) ($video["link"] ?? ""),
        "file" => (string) ($file["url"] ?? ""),
        "text" => (string) ($known["text"] ?? ""),
    ];
    // Eine eingetragene Frist gilt auch fuer ein Video, das der Anbieter noch zeigt - und hebt seine auf
    if ($own["until"] !== "" && $facts["state"] === "gone" && ($known["until"] ?? "") !== "" && $known["until"] < $own["until"]) {
        $facts["state"] = "ok";
    }
    return djs_media_today($facts);
}

// Am Tag nach seiner Frist gibt es ein Video nicht mehr. Gilt fuer die Angaben eines Beitrags wie fuer Eintraege des
// Verzeichnisses, die schon laenger gespeichert sind.
function djs_media_today(array $facts): array {
    if (($facts["until"] ?? "") !== "" && $facts["until"] < (string) wp_date("Y-m-d")) {
        $facts["state"] = "gone";
    }
    return $facts;
}

// Kurztext: der Textauszug oder der Anfang des Fliesstexts, sonst - wenn die Einstellung es erlaubt - der des
// Anbieters. In einer weiteren Sprache kommt er aus ihrer Fassung.
function djs_media_summary(WP_Post $post): string {
    $entry = djs_tools_language() !== "" ? djs_entry_find(djs_media_all("own"), $post->ID) : null;
    return ($entry["lang"] ?? "") !== "" ? $entry["text"] : (djs_tool_summary($post, DJS_MEDIA_TEXT_LENGTH) ?: djs_media_provider_text(djs_media_facts($post)));
}

function djs_media_provider_text(array $facts): string {
    return djs_tool_setting("media_provider_text", true) ? $facts["text"] : "";
}
