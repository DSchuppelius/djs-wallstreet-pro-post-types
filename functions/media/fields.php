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
    $sections = array_map(static fn(array $section): string => $section["label"], djs_media_sections());
    return [
        "section" => ["select", __("Kind", DJS_POSTTYPE_PLUGIN), __("Page of the media library on which the entry appears. Automatic: the kind of its topic, otherwise recognised from the content.", DJS_POSTTYPE_PLUGIN), 10, ["" => __("Automatic", DJS_POSTTYPE_PLUGIN)] + $sections],
        "minutes" => ["number", __("Running time in minutes", DJS_POSTTYPE_PLUGIN), __("Only if it is missing or wrong above.", DJS_POSTTYPE_PLUGIN), 360],
        "source" => ["text", __("Channel or series", DJS_POSTTYPE_PLUGIN), __("Gives the video its color. For a quote: the film or series it comes from. Otherwise only if it is missing or wrong above.", DJS_POSTTYPE_PLUGIN), 60],
        "until" => ["date", __("Available until", DJS_POSTTYPE_PLUGIN), __("Last day on which the video is available. Only if it is missing or wrong above.", DJS_POSTTYPE_PLUGIN), 10],
        "place" => ["text", __("Place", DJS_POSTTYPE_PLUGIN), __("Where you filmed or recorded it. Shown with own videos and recordings.", DJS_POSTTYPE_PLUGIN), 120],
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
    return djs_media_file_meta($url)["seconds"];
}

// Was WordPress beim Hochladen aus einer eigenen Datei gelesen hat: ["seconds", "made" (Aufnahmezeit, Unix-Zeit;
// 0 ohne Angabe)].
function djs_media_file_meta(string $url): array {
    $id = $url !== "" ? attachment_url_to_postid($url) : 0;
    // Im Inhalt steht ein Leerzeichen als %20, bei WordPress im Pfad der Datei als Leerzeichen
    if (!$id && str_contains($url, "%")) {
        $id = attachment_url_to_postid(rawurldecode($url));
    }
    $meta = $id ? wp_get_attachment_metadata($id) : [];
    $meta = is_array($meta) ? $meta : [];
    return ["seconds" => (int) round((float) ($meta["length"] ?? 0)), "made" => max(0, (int) ($meta["created_timestamp"] ?? 0))];
}

/* -------------------------------------------------------------------------
 *  Playlists bei Musikdiensten
 * ---------------------------------------------------------------------- */

// Dienste, deren Playlists die Mediathek erkennt: [Name => [Muster, Adresse, Player]]. Im Muster heissen die
// Teile "type" und "id"; Adresse und Player setzen sie fuer {type} und {id} ein. Erweitern: Filter djs_media_streams.
function djs_media_stream_services(): array {
    return (array) apply_filters("djs_media_streams", [
        "Spotify" => [
            '~https?://open\.spotify\.com/(?:intl-[a-z]{2}(?:-[a-z]{2})?/)?(?:embed/)?(?<type>playlist|album|track|episode|show|artist)/(?<id>[A-Za-z0-9]{10,40})~i',
            "https://open.spotify.com/{type}/{id}",
            "https://open.spotify.com/embed/{type}/{id}",
        ],
    ]);
}

// Erste Playlist eines Musikdienstes im Inhalt: ["service", "url", "play"]; leer ohne.
function djs_media_stream(string $content): array {
    foreach (djs_media_stream_services() as $service => [$pattern, $link, $player]) {
        if (preg_match($pattern, html_entity_decode($content, ENT_QUOTES, "UTF-8"), $m)) {
            $parts = ["{type}" => strtolower((string) ($m["type"] ?? "")), "{id}" => (string) ($m["id"] ?? "")];
            return ["service" => (string) $service, "url" => strtr($link, $parts), "play" => strtr($player, $parts)];
        }
    }
    return [];
}

// Player der Anbieter: [Muster der Kennung, Adresse davor]. YouTube ohne Cookies, solange nichts spielt.
function djs_media_players(): array {
    return [
        "youtube" => ['~^[A-Za-z0-9_-]{6,20}$~', "https://www.youtube-nocookie.com/embed/"],
        "zdf" => ['~^[A-Za-z0-9_-]{3,200}$~', "https://ngp.zdf.de/miniplayer/embed/?mediaID="],
        "3sat" => ['~^[A-Za-z0-9_-]{3,200}$~', "https://ngp.3sat.de/miniplayer/embed/3sat/?mediaID="],
        "arte" => ['~^[a-z]{2}/\d{6}-\d{3}-[A-Z]$~', "https://www.arte.tv/embeds/"],
        "ard" => ['~^[A-Za-z0-9_-]{20,400}$~', "https://www.ardmediathek.de/embed/"],
        "facebook" => ['~^\d{6,25}$~', "https://www.facebook.com/plugins/video.php?show_text=false&href=https%3A%2F%2Fwww.facebook.com%2Fwatch%2F%3Fv%3D"],
    ];
}

// Adresse, unter der ein Video ohne Umweg ueber seine Seite laeuft (Abendprogramm, Filmtipps, Musik); leer bei
// Anbietern ohne Player zum Einbinden.
function djs_media_player_url(array $video): string {
    $id = (string) ($video["id"] ?? "");
    [$pattern, $base] = djs_media_players()[$video["provider"] ?? ""] ?? ["", ""];
    return $pattern !== "" && preg_match($pattern, $id) ? $base . $id : "";
}

/**
 * Alles, was ueber das Video oder die Aufnahme eines Beitrags bekannt ist. Fragt nie einen Anbieter.
 *   kind      "video", "sound" oder "stream" (Playlist bei einem Musikdienst)
 *   state     "ok", "gone" (gibt es nicht mehr), "locked" (nur beim Anbieter), "unknown" (nie geprueft), "none"
 *             (weder Video noch Aufnahme noch Playlist im Inhalt)
 *   seconds   Laufzeit, 0 ohne Angabe; bei mehreren Videos die aller zusammen
 *   parts     die Videos eines Mehrteilers, die es noch gibt: [["title", "play", "seconds", "until"], ...]; leer bei einem
 *   sender    Anbieter, z. B. "ZDF"; leer bei einer eigenen Datei
 *   source    Kanal oder Reihe, sonst der Anbieter
 *   until     letzter Tag, Y-m-d, bei mehreren Videos der des ersten, das verschwindet; leer ohne Frist
 *   link      Seite des Videos (der Playlist) beim Anbieter
 *   play      Adresse des Players fuer die Uebersicht (djs_media_player_url, Playlist); leer, wenn es keinen gibt oder der
 *             Anbieter das Video nicht einbetten laesst
 *   file      Adresse der eigenen Datei
 *   made      Aufnahmezeit der eigenen Datei (Unix-Zeit), 0 ohne Angabe
 *   text      Kurztext des Anbieters
 */
function djs_media_facts(WP_Post $post): array {
    $content = (string) $post->post_content;
    $videos = function_exists("djs_video_find") ? djs_video_find($content) : [];
    $known = $videos && function_exists("djs_video_post_facts") ? djs_video_post_facts($post->ID) : [];
    $file = $videos ? [] : djs_media_own_file($content);
    $stream = $videos || $file ? [] : djs_media_stream($content);
    $video = $known ?: $videos[0] ?? [];
    $own = djs_media_meta()->values($post->ID);
    $stored = $file ? djs_media_file_meta($file["url"]) : ["seconds" => 0, "made" => 0];

    $parts = $file ? [] : djs_media_parts_of($known, $own["until"]);

    $seconds = (int) $own["minutes"] * 60 ?: ($parts ? array_sum(array_column($parts, "seconds")) : djs_media_real_seconds((int) ($known["seconds"] ?? 0)));
    if (!$seconds && $file) {
        $seconds = $stored["seconds"] ?: djs_media_wave($post->ID, $file["url"])["seconds"];
    }
    $ends = array_filter(array_column($parts, "until")) ?: array_filter([(string) ($known["until"] ?? "")]);
    $until = $own["until"] ?: ($ends ? min($ends) : "");
    $sender = $stream ? $stream["service"] : (string) ($video["name"] ?? "");
    $facts = [
        "kind" => $file["kind"] ?? ($stream ? "stream" : "video"),
        "state" => $file || $stream ? "ok" : ($videos ? (string) ($known["state"] ?? "unknown") : "none"),
        "seconds" => $seconds,
        "parts" => $parts,
        "sender" => $sender,
        "source" => $own["source"] ?: (string) ($known["source"] ?? "") ?: $sender,
        "until" => $until,
        "link" => $stream ? $stream["url"] : (string) ($video["link"] ?? ""),
        "play" => $stream ? $stream["play"] : (($video["state"] ?? "") === "locked" ? "" : djs_media_player_url($video)),
        "file" => (string) ($file["url"] ?? ""),
        "made" => $stored["made"],
        "text" => (string) ($known["text"] ?? ""),
    ];
    // Eine eingetragene Frist gilt auch fuer ein Video, das der Anbieter noch zeigt - und hebt seine auf
    if ($own["until"] !== "" && $facts["state"] === "gone" && ($known["until"] ?? "") !== "" && $known["until"] < $own["until"]) {
        $facts["state"] = "ok";
    }
    // Ein Filmtipp ist kein Mehrteiler: Es zaehlt der Trailer, was danach kommt, ist Beiwerk
    if ($parts && djs_media_section_of($post, $facts)["section"] === "films") {
        $facts = ["seconds" => (int) $own["minutes"] * 60 ?: $parts[0]["seconds"], "parts" => []] + $facts;
    }
    return djs_media_today($facts);
}

// Laufzeit eines Videos; eine Uebertragung, die ueber Stunden lief, zaehlt nicht.
function djs_media_real_seconds(int $seconds): int {
    return $seconds <= DJS_MEDIA_MAX_SECONDS ? $seconds : 0;
}

// Die Videos eines Mehrteilers, die es noch gibt, aus den Angaben der Extensions (djs_video_post_facts); leer, wenn es
// hoechstens eines ist. $until: eingetragene Frist, sie gilt fuer alle.
function djs_media_parts_of(array $known, string $until = ""): array {
    $parts = [];
    foreach ($known["parts"] ?? [] as $video) {
        if (($video["state"] ?? "") !== "gone") {
            $parts[] = [
                "title" => (string) ($video["title"] ?? ""),
                "play" => ($video["state"] ?? "") === "locked" ? "" : djs_media_player_url($video),
                "seconds" => djs_media_real_seconds((int) ($video["seconds"] ?? 0)),
                "until" => $until ?: (string) ($video["until"] ?? ""),
            ];
        }
    }
    return count($parts) > 1 ? $parts : [];
}

// Am Tag nach seiner Frist gibt es ein Video nicht mehr, einen Mehrteiler erst mit seinem letzten Teil. Gilt fuer die
// Angaben eines Beitrags wie fuer Eintraege des Verzeichnisses, die schon laenger gespeichert sind.
function djs_media_today(array $facts): array {
    $ends = !empty($facts["parts"]) ? array_column($facts["parts"], "until") : [(string) ($facts["until"] ?? "")];
    if (!in_array("", $ends, true) && max($ends) < (string) wp_date("Y-m-d")) {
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
