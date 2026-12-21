<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : migration.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "entries/class-entry-takeover.php";

// Vorhandene Beitraege in die Mediathek uebernehmen: Mediathek > Beitraege uebernehmen, pro Seite des Netzwerks
// (DJS_Entry_Takeover). Der Inhalt bleibt Zeichen fuer Zeichen, wie er ist. Das Thema schlaegt
// functions/media/topics.php nach Kategorie und Schlagwoertern vor.

const DJS_MEDIA_MIGRATION_PAGE = "djs-media-migration";
// Bis zu so vielen Zeichen eigenem Text ist ein Beitrag die Vorstellung eines Videos und kein Artikel mit Video
const DJS_MEDIA_MIGRATION_TEXT = 600;

function djs_media_takeover(): DJS_Entry_Takeover {
    static $takeover = null;
    return $takeover ??= new DJS_Entry_Takeover([
        "type" => MEDIA_POST_TYPE,
        "taxonomy" => MEDIA_TAXONOMY,
        "meta" => "_djs_media_",
        "marker" => "old_path",
        "page" => DJS_MEDIA_MIGRATION_PAGE,
        "no_area" => "wissen|aufnahmen|video|audio|playlist|musik",
        "slug" => "djs_media_slug",
        "index" => "djs_media_index",
        "area" => "djs_media_suggest_topic",
        "suggest" => "djs_media_migration_suggestions",
        "row" => "djs_media_migration_row",
        "head" => static fn(): array => [__("Recognised", DJS_POSTTYPE_PLUGIN)],
        "cells" => static function (array $row, string $name): void {
            echo "<td>" . esc_html($row["section"] . " · " . djs_media_facts_line($row["facts"])) . "</td>";
        },
        "convert" => static fn(int $post_id, array $row) => djs_media_migrate_post($post_id, sanitize_text_field($row["area"] ?? "")),
        "revert" => "djs_media_revert_post",
        "missing" => "djs_media_missing",
        "notice" => "djs_media_theme_notice",
        "texts" => "djs_media_migration_texts",
    ]);
}
djs_media_takeover()->hooks();

function djs_media_migration_texts(): array {
    return [
        "intro" => __("Moves posts of this site that present a video or a recording to the media library. ID, content, comments, pictures and categories stay, the old address is redirected. Posts whose video no longer exists can be taken over as well: they keep their page, but are not part of the overview.", DJS_POSTTYPE_PLUGIN),
        "suggestions" => __("Posts with a video or a recording and little text of their own. The topic is suggested from category and tags.", DJS_POSTTYPE_PLUGIN),
        "area" => __("Topic", DJS_POSTTYPE_PLUGIN),
        "area_label" => __("Topic", DJS_POSTTYPE_PLUGIN),
        "take" => __("Take over the selected posts", DJS_POSTTYPE_PLUGIN),
        "take_confirm" => "confirmMedia",
        "revert_intro" => __("Turning an entry back gives the post its old address again. The content stays as it is now.", DJS_POSTTYPE_PLUGIN),
        "revert" => __("Turn selected entries back into posts", DJS_POSTTYPE_PLUGIN),
        "revert_confirm" => "confirmMediaRevert",
    ];
}

/* -------------------------------------------------------------------------
 *  Vorschlaege
 * ---------------------------------------------------------------------- */

// Beitraege mit Format "Video" oder "Audio" - und solche ohne Format, die fast nur aus einem Video, einer Aufnahme
// oder einer Playlist bestehen. Zitate aus Film und Fernsehen gehoeren dazu: Sie landen in Themen der Art "Zitate".
function djs_media_migration_suggestions(): array {
    global $wpdb;
    $contains = static fn(array $words): string => "(" . implode(" OR ", array_map(static fn(string $word): string => DJS_Entry_Takeover::contains("post_content", $word), $words)) . ")";
    $videos = $contains(["youtube.com", "youtu.be", "zdf.de", "[zdf", "3sat.de", "[3sat", "arte.tv", "[arte", "ardmediathek.de", "[ard", "vimeo.com", "dailymotion.com", "facebook.com", "<video", "[video "]);
    $sounds = $contains(["<audio", "[audio ", "open.spotify.com/"]);
    $terms = static fn(string $taxonomy, array $slugs): string => $wpdb->prepare(
        "ID IN (SELECT r.object_id FROM {$wpdb->term_relationships} r INNER JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id"
        . " INNER JOIN {$wpdb->terms} t ON t.term_id = x.term_id WHERE x.taxonomy = %s AND t.slug IN (" . implode(", ", array_fill(0, count($slugs), "%s")) . "))",
        ...array_merge([$taxonomy], $slugs)
    );
    $short = "CHAR_LENGTH(post_content) < " . 2 * DJS_MEDIA_MIGRATION_TEXT;
    return DJS_Entry_Takeover::find([
        "((" . $videos . " AND (" . $terms("post_format", ["post-format-video"]) . " OR " . $short . "))"
        . " OR (" . $sounds . " AND (" . $terms("post_format", ["post-format-audio"]) . " OR " . $short . ")))",
    ]);
}

// Thema nach Kategorie (auch einer uebergeordneten), sonst nach Schlagwort; "" ohne Treffer.
function djs_media_suggest_topic(WP_Post $post): string {
    static $all = null;
    $all ??= (array) apply_filters("djs_media_topic_rules", require __DIR__ . "/topics.php");
    $rules = (array) ($all[djs_media_facts($post)["kind"]] ?? []);
    $categories = [];
    foreach (get_the_category($post->ID) as $category) {
        $categories[] = $category->slug;
        foreach (get_ancestors($category->term_id, "category") as $parent) {
            $categories[] = (string) (get_category($parent)->slug ?? "");
        }
    }
    $tags = get_the_tags($post->ID);
    $tags = is_array($tags) ? array_column($tags, "slug") : [];
    // Die naechste Kategorie zuerst: "Wissen > Geschichte" geht vor "Wissen"
    foreach ($categories as $slug) {
        foreach ($rules as $topic => $rule) {
            if (in_array($slug, (array) ($rule["categories"] ?? []), true)) {
                return (string) $topic;
            }
        }
    }
    foreach ($rules as $topic => $rule) {
        if (array_intersect($tags, (array) ($rule["tags"] ?? []))) {
            return (string) $topic;
        }
    }
    foreach ($rules as $topic => $rule) {
        if (array_intersect($categories, (array) ($rule["rest"] ?? []))) {
            return (string) $topic;
        }
    }
    return "";
}

// Angehakt ist nur, was ein Video oder eine Aufnahme vorstellt und ein Thema hat.
function djs_media_migration_row(WP_Post $post): array {
    $facts = djs_media_facts($post);
    $found = $facts["link"] !== "" || $facts["file"] !== "";
    $text = mb_strlen(implode(" ", djs_tool_content_paragraphs($post->post_content)));
    $notes = [];
    if (!$found) {
        $notes[] = __("No video or recording recognised.", DJS_POSTTYPE_PLUGIN);
    } elseif ($text > DJS_MEDIA_MIGRATION_TEXT && get_post_format($post) !== "video") {
        $notes[] = __("Much text of its own - this may be an article with a video.", DJS_POSTTYPE_PLUGIN);
    }
    $section = djs_media_sections()[djs_media_section($post, $facts)]["label"];
    return ["facts" => $facts, "section" => $section, "notes" => $notes, "ready" => $found && djs_media_suggest_topic($post) !== ""];
}

// "Terra X (ZDF), 44 min, abrufbar bis 12. Maerz 2027"
function djs_media_facts_line(array $facts): string {
    $source = $facts["source"] !== "" && $facts["sender"] !== "" && $facts["source"] !== $facts["sender"] ? $facts["source"] . " (" . $facts["sender"] . ")" : $facts["source"];
    $parts = [$source !== "" ? $source : ($facts["kind"] === "sound" ? __("Recording", DJS_POSTTYPE_PLUGIN) : ($facts["file"] !== "" ? __("Own video", DJS_POSTTYPE_PLUGIN) : ""))];
    if ($facts["seconds"] > 0) {
        /* translators: 1: minutes, 2: seconds, two digits */
        $parts[] = sprintf(__('%1$d:%2$s min', DJS_POSTTYPE_PLUGIN), intdiv($facts["seconds"], 60), sprintf("%02d", $facts["seconds"] % 60));
    }
    if (!empty($facts["parts"])) {
        /* translators: %d: number of videos in one post */
        $parts[] = sprintf(__("%d videos", DJS_POSTTYPE_PLUGIN), count($facts["parts"]));
    }
    if ($facts["state"] === "gone") {
        $parts[] = __("no longer available", DJS_POSTTYPE_PLUGIN);
    } elseif ($facts["state"] === "locked") {
        $parts[] = __("embedding not allowed", DJS_POSTTYPE_PLUGIN);
    } elseif ($facts["state"] === "unknown" && $facts["link"] !== "") {
        $parts[] = __("not checked yet", DJS_POSTTYPE_PLUGIN);
    } elseif ($facts["until"] !== "") {
        /* translators: %s: date */
        $parts[] = sprintf(__("available until %s", DJS_POSTTYPE_PLUGIN), mysql2date((string) get_option("date_format"), $facts["until"] . " 00:00:00"));
    }
    return implode(", ", array_filter($parts)) ?: __("Nothing", DJS_POSTTYPE_PLUGIN);
}

/* -------------------------------------------------------------------------
 *  Uebernehmen und zurueckstellen
 * ---------------------------------------------------------------------- */

// Rueckgabe: true oder eine Fehlermeldung.
function djs_media_migrate_post(int $post_id, string $topic) {
    $done = djs_media_takeover()->take($post_id, $topic);
    if ($done === true) {
        do_action("djs_media_migrated", $post_id);
    }
    return $done;
}

// Rueckgabe: true oder eine Fehlermeldung. Eigene Angaben und Suchbegriffe bleiben gespeichert und gelten wieder,
// wenn der Beitrag noch einmal uebernommen wird.
function djs_media_revert_post(int $post_id) {
    $done = djs_media_takeover()->give_back($post_id);
    if ($done === true) {
        do_action("djs_media_reverted", $post_id);
    }
    return $done;
}
