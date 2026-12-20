<?php
/*
 * Created on   : Sun Dec 20 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : sections.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Arten der Mediathek. Jede hat ihre eigene Seite unter der Uebersicht, die Sendungen sind die Uebersicht selbst.
//   shows   Sendungen: Dokus, Satire, Wissen - Regal, Abendprogramm, Katalog
//   films   Filmtipps: Trailer zu Filmen und Serien
//   own     Eigene Videos: eigene Dateien und Videos der eigenen Kanaele
//   music   Musik: Playlists bei Spotify, DJ-Sets
//   sounds  Geraeusche: eigene Aufnahmen und - in Themen der Art "Zitate" - Ausschnitte aus Film und Fernsehen
//
// Welche Art ein Eintrag hat (djs_media_section): von Hand gewaehlt (Feld "Art"), sonst die seines Themas
// (Mediathek > Themen), sonst aus dem, was im Inhalt steht.

const DJS_MEDIA_SECTION_META = "_djs_media_section";
// Art eines Themas: Geraeusche, gezeigt als Zitate (eigene Tasten, ohne Herunterladen, mit Film oder Serie)
const DJS_MEDIA_QUOTES = "quotes";
// Gespeicherte Wahl "Automatisch" eines Themas, fuer das es eine Vorgabe gaebe
const DJS_MEDIA_SECTION_AUTO = "auto";

/**
 * Die Arten in der Reihenfolge der Seite: [Schluessel => ["label", "icon", "slug" => [Einstellung, Vorgabe]]].
 * Die Sendungen haben keine eigene Adresse: Sie sind die Uebersicht.
 */
function djs_media_sections(): array {
    return [
        "shows" => ["label" => __("Shows", DJS_POSTTYPE_PLUGIN), "icon" => "live_tv", "slug" => null],
        "films" => ["label" => __("Film tips", DJS_POSTTYPE_PLUGIN), "icon" => "local_movies", "slug" => ["media_films_slug", "filmtipps"]],
        "own" => ["label" => __("Own videos", DJS_POSTTYPE_PLUGIN), "icon" => "videocam", "slug" => ["media_own_slug", "eigene-videos"]],
        "music" => ["label" => __("Music", DJS_POSTTYPE_PLUGIN), "icon" => "album", "slug" => ["media_music_slug", "musik"]],
        "sounds" => ["label" => __("Sounds", DJS_POSTTYPE_PLUGIN), "icon" => "graphic_eq", "slug" => ["media_sounds_slug", "geraeusche"]],
    ];
}

function djs_media_is_section(string $section): bool {
    return isset(djs_media_sections()[$section]);
}

// Kurzname der Seite einer Art unter der Uebersicht; "" fuer die Sendungen.
function djs_media_section_slug(string $section): string {
    $slug = djs_media_sections()[$section]["slug"] ?? null;
    return is_array($slug) ? djs_tool_slug($slug[0], $slug[1]) : "";
}

// Adresse der Seite einer Art; die der Sendungen ist die Uebersicht.
function djs_media_section_url(string $section): string {
    $url = djs_media_archive_url();
    $slug = djs_media_section_slug($section);
    if ($slug === "") {
        return $url;
    }
    // Ohne sprechende Adressen traegt die Uebersicht selbst schon einen Parameter
    return str_contains($url, "?") ? add_query_arg(DJS_MEDIA_PAGE_VAR, $section, $url) : trailingslashit($url) . user_trailingslashit($slug);
}

// Die Art der aufgerufenen Seite der Uebersicht: die der Unterseite, sonst "shows". "" ausserhalb.
function djs_media_page_section(): string {
    if (!is_post_type_archive(MEDIA_POST_TYPE)) {
        return "";
    }
    $section = (string) get_query_var(DJS_MEDIA_PAGE_VAR);
    return $section !== "shows" && djs_media_is_section($section) ? $section : "shows";
}

/* -------------------------------------------------------------------------
 *  Art eines Themas
 * ---------------------------------------------------------------------- */

// Arten, die ein Thema haben kann: die der Seiten und die Zitate
function djs_media_topic_kinds(): array {
    $kinds = array_map(static fn(array $section): string => $section["label"], djs_media_sections());
    return array_slice($kinds, 0, 4, true) + [DJS_MEDIA_QUOTES => __("Quotes from film and television", DJS_POSTTYPE_PLUGIN)] + array_slice($kinds, 4, null, true);
}

// Vorgaben nach Kurzname, solange ein Thema keine eigene Wahl hat: die Themen, die "Beitraege uebernehmen" auf den
// Seiten des Netzwerks anlegt (functions/media/topics.php). Erweitern: Filter djs_media_topic_sections.
function djs_media_topic_section_defaults(): array {
    return (array) apply_filters("djs_media_topic_sections", [
        "filme" => "films",
        "tv" => DJS_MEDIA_QUOTES,
        "sfx" => DJS_MEDIA_QUOTES,
        "ausschnitt" => DJS_MEDIA_QUOTES,
    ]);
}

// Art eines Themas: ein Schluessel aus djs_media_topic_kinds(), "" = automatisch.
function djs_media_topic_section(WP_Term $term): string {
    $own = (string) get_term_meta($term->term_id, DJS_MEDIA_SECTION_META, true);
    if ($own === DJS_MEDIA_SECTION_AUTO) {
        return "";
    }
    $kind = $own !== "" ? $own : (string) (djs_media_topic_section_defaults()[$term->slug] ?? "");
    return isset(djs_media_topic_kinds()[$kind]) ? $kind : "";
}

// Art, die das Thema eines Beitrags vorgibt: die des naechsten Begriffs mit einer Art, vom tiefsten aufwaerts.
function djs_media_post_topic_section(int $post_id): string {
    foreach (array_reverse(djs_tools_area_path($post_id, MEDIA_TAXONOMY)) as $step) {
        $term = get_term_by("slug", (string) $step["slug"], MEDIA_TAXONOMY);
        $kind = $term instanceof WP_Term ? djs_media_topic_section($term) : "";
        if ($kind !== "") {
            return $kind;
        }
    }
    return "";
}

/* -------------------------------------------------------------------------
 *  Art eines Eintrags
 * ---------------------------------------------------------------------- */

// Schlagwoerter, an denen Musik zu erkennen ist (Kurznamen, Einstellung "Musik erkennen an")
function djs_media_music_tags(): array {
    return djs_media_slug_list((string) djs_tool_setting("media_music_tags", "musik"));
}

// Namen der eigenen Kanaele, kleingeschrieben (Einstellung "Meine Kanaele"; eine Zeile oder ein Komma je Kanal)
function djs_media_own_channels(): array {
    $names = preg_split('~[\r\n,]+~', mb_strtolower((string) djs_tool_setting("media_own_channels", "")));
    return array_values(array_filter(array_map("trim", (array) $names)));
}

// "a, b c" => ["a", "b-c"]
function djs_media_slug_list(string $text): array {
    return array_values(array_unique(array_filter(array_map("sanitize_title", explode(",", $text)))));
}

/**
 * Art eines Eintrags und ob er ein Zitat ist: ["section", "quote"]. Reihenfolge: das Feld "Art", das Thema, dann der
 * Inhalt - Playlist oder Schlagwort der Musik, eigene Tonaufnahme, eigenes Video oder Video eines eigenen Kanals.
 */
function djs_media_section_of(WP_Post $post, ?array $facts = null): array {
    $own = djs_media_get($post->ID, "section");
    $topic = djs_media_post_topic_section($post->ID);
    if ($own !== "" && djs_media_is_section($own)) {
        return ["section" => $own, "quote" => $own === "sounds" && $topic === DJS_MEDIA_QUOTES];
    }
    if ($topic !== "") {
        return $topic === DJS_MEDIA_QUOTES ? ["section" => "sounds", "quote" => true] : ["section" => $topic, "quote" => false];
    }
    $facts ??= djs_media_facts($post);
    $tags = djs_media_music_tags();
    if ($facts["kind"] === "stream" || ($tags && has_term($tags, "post_tag", $post))) {
        $section = "music";
    } elseif ($facts["kind"] === "sound") {
        $section = "sounds";
    } elseif ($facts["file"] !== "" || in_array(mb_strtolower($facts["source"]), djs_media_own_channels(), true)) {
        $section = "own";
    } else {
        $section = "shows";
    }
    return ["section" => $section, "quote" => false];
}

function djs_media_section(WP_Post $post, ?array $facts = null): string {
    return djs_media_section_of($post, $facts)["section"];
}

/* -------------------------------------------------------------------------
 *  Art in Mediathek > Themen
 * ---------------------------------------------------------------------- */

add_action("init", function (): void {
    register_term_meta(MEDIA_TAXONOMY, DJS_MEDIA_SECTION_META, [
        "type" => "string",
        "single" => true,
        "default" => "",
        "sanitize_callback" => static fn($value): string => is_string($value) && ($value === DJS_MEDIA_SECTION_AUTO || isset(djs_media_topic_kinds()[$value])) ? $value : "",
        "auth_callback" => static fn($allowed, $meta_key, $term_id): bool => current_user_can("edit_term", (int) $term_id),
        "show_in_rest" => true,
    ]);
}, 20);

function djs_media_topic_section_field(?WP_Term $term): void {
    $value = $term ? djs_media_topic_section($term) : "";
    wp_nonce_field("djs_media_topic_section", "djs_media_topic_section_nonce"); ?>
    <select name="djs_media_topic_section" id="djs_media_topic_section" aria-describedby="djs_media_topic_section-desc">
        <option value=""><?php esc_html_e("Automatic", DJS_POSTTYPE_PLUGIN); ?></option>
        <?php foreach (djs_media_topic_kinds() as $kind => $label) { ?>
            <option value="<?php echo esc_attr($kind); ?>" <?php selected($value, $kind); ?>><?php echo esc_html($label); ?></option>
        <?php } ?>
    </select>
    <p class="description" id="djs_media_topic_section-desc"><?php esc_html_e("Page of the media library on which the entries of this topic and its subtopics appear. Automatic: recognised from each entry - playlist, own recording, own video. A single entry can still choose another one.", DJS_POSTTYPE_PLUGIN); ?></p>
<?php }

add_action(MEDIA_TAXONOMY . "_add_form_fields", function (): void { ?>
    <div class="form-field term-djs-media-section-wrap">
        <label for="djs_media_topic_section"><?php esc_html_e("Kind", DJS_POSTTYPE_PLUGIN); ?></label>
        <?php djs_media_topic_section_field(null); ?>
    </div>
<?php });

add_action(MEDIA_TAXONOMY . "_edit_form_fields", function (WP_Term $term): void { ?>
    <tr class="form-field term-djs-media-section-wrap">
        <th scope="row"><label for="djs_media_topic_section"><?php esc_html_e("Kind", DJS_POSTTYPE_PLUGIN); ?></label></th>
        <td><?php djs_media_topic_section_field($term); ?></td>
    </tr>
<?php });

// Nur aus den beiden Masken (eigene Nonce). "Automatisch" bei einem Thema mit Vorgabe wird gespeichert, sonst
// kaeme die Vorgabe zurueck.
function djs_media_topic_section_save(int $term_id): void {
    if (!isset($_POST["djs_media_topic_section_nonce"]) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST["djs_media_topic_section_nonce"])), "djs_media_topic_section") || !current_user_can("edit_term", $term_id)) {
        return;
    }
    $kind = sanitize_key(wp_unslash((string) ($_POST["djs_media_topic_section"] ?? "")));
    $term = get_term($term_id, MEDIA_TAXONOMY);
    if ($kind !== "" && isset(djs_media_topic_kinds()[$kind])) {
        update_term_meta($term_id, DJS_MEDIA_SECTION_META, $kind);
    } elseif ($term instanceof WP_Term && isset(djs_media_topic_section_defaults()[$term->slug])) {
        update_term_meta($term_id, DJS_MEDIA_SECTION_META, DJS_MEDIA_SECTION_AUTO);
    } else {
        delete_term_meta($term_id, DJS_MEDIA_SECTION_META);
    }
}
add_action("created_" . MEDIA_TAXONOMY, "djs_media_topic_section_save");
add_action("edited_" . MEDIA_TAXONOMY, "djs_media_topic_section_save");

add_filter("manage_edit-" . MEDIA_TAXONOMY . "_columns", static fn(array $columns): array => array_slice($columns, 0, 3, true) + ["djs_media_section" => esc_html__("Kind", DJS_POSTTYPE_PLUGIN)] + array_slice($columns, 3, null, true));
add_filter("manage_" . MEDIA_TAXONOMY . "_custom_column", function ($out, string $column, int $term_id) {
    if ($column !== "djs_media_section") {
        return $out;
    }
    $term = get_term($term_id, MEDIA_TAXONOMY);
    $kind = $term instanceof WP_Term ? djs_media_topic_section($term) : "";
    return esc_html($kind !== "" ? djs_media_topic_kinds()[$kind] : __("Automatic", DJS_POSTTYPE_PLUGIN));
}, 10, 3);
