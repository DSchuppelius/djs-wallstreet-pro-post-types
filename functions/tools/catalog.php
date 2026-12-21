<?php
/*
 * Created on   : Sat Nov 28 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : catalog.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

require_once __DIR__ . "/class-tool-icons.php";

// Katalog der Tools - auf Wunsch ueber alle Seiten des Netzwerks.
//
// Push-Prinzip: Jede Seite schreibt ihre eigenen Eintraege fertig aufgeloest (Titel,
// Adresse, Bereich ...) in eine Netzwerk-Option. Gelesen werden nur diese Optionen,
// es gibt kein switch_to_blog() - get_permalink() liefert fuer eigene Inhaltstypen
// in einem gewechselten Blog nicht verlaesslich die richtige Adresse.
// Auf einer Einzelseite fallen die *_site_option-Funktionen auf normale Optionen zurueck.

const DJS_TOOLS_INDEX_PREFIX = "djs_tools_index_";
const DJS_TOOLS_NETWORK_CACHE = "djs_tools_catalog_network";
// Der fertige Katalog einer Seite (bereinigt, einsortiert, sortiert) je Sprache - ein Transient
// der Seite. Er gilt, solange der Stand des Netzwerks derselbe ist (DJS_TOOLS_GENERATION_OPTION).
const DJS_TOOLS_READY_PREFIX = "djs_tools_ready_";
const DJS_TOOLS_GENERATION_OPTION = "djs_tools_catalog_generation";
// Netzwerk-Option: Zeitpunkt (Unix), ab dem der Seiten-Cache nach Aenderungen am Katalog geleert wird.
const DJS_TOOLS_PURGE_DUE_OPTION = "djs_tools_purge_due";
const DJS_TOOLS_NO_AREA = "sonstige";
// Aendert sich der Aufbau der Eintraege, wird der Index jeder Seite beim naechsten Zugriff neu gebaut.
// 10: passwortgeschuetzte Tools ohne Kurztext und Suchbegriffe (auch in den Sprachfeldern).
// 11: Symbole aufgeloest auf Namen der Schrift (DJS_Tool_Icons), Bereiche mit eigenem Symbol ("icon").
const DJS_TOOLS_INDEX_VERSION = 11;
// Symbol eines Bereichs (Begriffs-Meta), eingetragen unter Tools > Bereiche.
const DJS_TOOL_AREA_ICON_META = "_djs_tool_area_icon";
// Reihenfolge der Bereiche in Uebersicht und Menue: [slug => Zahl], je Seite einstellbar.
const DJS_TOOLS_AREA_ORDER_OPTION = "djs_tool_area_order";

function djs_tools_index_key(?int $blog_id = null): string {
    return DJS_TOOLS_INDEX_PREFIX . ($blog_id ?? get_current_blog_id());
}

// Sprache, in der der Katalog seine Eintraege zeigt: "" = wie gespeichert, also die Hauptsprache
// der Seite. Ein Plugin fuer Mehrsprachigkeit (DJS-Wallstreet-Pro Multilingual) nennt hier das
// Kuerzel der aufgerufenen Sprache und liefert beim Bau des Index die Sprachfelder
// (Filter djs_tools_index_i18n, djs_tools_area_i18n, djs_tools_site_i18n).
function djs_tools_language(): string {
    return (string) apply_filters("djs_tools_language", "");
}

// Ein Bereich, wie er im Index steht. "icon" (nur wenn eingetragen): Name der Schrift Material Icons.
// "i18n" (nur wenn vorhanden): [sprache => ["name", "desc"]].
function djs_tools_area_entry(WP_Term $term): array {
    $entry = ["slug" => $term->slug, "name" => $term->name, "desc" => trim(wp_strip_all_tags($term->description))];
    $icon = djs_tool_area_icon($term->term_id);
    if ($icon !== "") {
        $entry["icon"] = $icon;
    }
    $i18n = array_filter((array) apply_filters("djs_tools_area_i18n", [], $term), "is_array");
    return $i18n ? $entry + ["i18n" => $i18n] : $entry;
}

// Symbol eines Bereichs, aufgeloest auf einen Namen der Schrift; "" = keins eingetragen.
function djs_tool_area_icon(int $term_id): string {
    return DJS_Tool_Icons::resolve((string) get_term_meta($term_id, DJS_TOOL_AREA_ICON_META, true));
}

// Symbole eines Eintrags auf Namen der Schrift bringen - auch die in Indexen, die eine andere Seite
// des Netzwerks noch mit einer aelteren Fassung des Plugins gebaut hat.
function djs_tools_resolve_icons(array $tool): array {
    $tool["icon"] = DJS_Tool_Icons::resolve((string) ($tool["icon"] ?? ""));
    foreach (["area", "sub"] as $level) {
        if (is_array($tool[$level] ?? null) && isset($tool[$level]["icon"])) {
            $icon = DJS_Tool_Icons::resolve((string) $tool[$level]["icon"]);
            if ($icon !== "") {
                $tool[$level]["icon"] = $icon;
            } else {
                unset($tool[$level]["icon"]);
            }
        }
    }
    return $tool;
}

// Die uebersetzten Tools des Netzwerks: [djs_tools_url_key der Hauptsprache => Sprachfelder].
// Nur die Tools selbst, nicht die Verweise anderer Seiten auf sie - deren Adresse ist in jeder
// Sprache dieselbe.
function djs_tools_language_versions(string $lang): array {
    static $versions = [];
    if (!isset($versions[$lang])) {
        $versions[$lang] = [];
        foreach (is_multisite() ? djs_tools_network_index() : [] as $tool) {
            $tr = $tool["i18n"][$lang] ?? null;
            $key = djs_tools_url_key((string) $tool["url"]);
            if (is_array($tr) && ($tr["title"] ?? "") !== "" && ($tr["url"] ?? "") !== "" && djs_tools_url_key((string) $tr["url"]) !== $key) {
                $versions[$lang][$key] = $tr;
            }
        }
    }
    return $versions[$lang];
}

// Adresse eines Tools im Netzwerk in der aufgerufenen Sprache; ohne Fassung bleibt sie, wie sie ist.
function djs_tools_language_url(string $url): string {
    $lang = djs_tools_language();
    return $lang === "" ? $url : (string) (djs_tools_language_versions($lang)[djs_tools_url_key($url)]["url"] ?? $url);
}

// Eintraege in der aufgerufenen Sprache: Titel, Kurztext, Adresse und Bereichsnamen aus den
// Sprachfeldern. Eintraege ohne Uebersetzung bleiben, wie sie sind, und fuehren zur Fassung in
// der Hauptsprache; "lang" nennt die Sprache, in der ein Eintrag erscheint ("" = Hauptsprache).
// "main_url" behaelt die Adresse der Hauptsprache - unter ihr zaehlen die Aufrufe.
// Ein Verweis auf das Tool einer anderen Seite des Netzwerks fuehrt zu dessen Sprachfassung; was
// am Verweis selbst nicht uebersetzt ist, kommt ebenfalls von dort.
function djs_tools_localized(array $tools): array {
    $lang = djs_tools_language();
    if ($lang === "") {
        return $tools;
    }
    $versions = djs_tools_language_versions($lang);
    foreach ($tools as $index => $tool) {
        $tr = $tool["i18n"][$lang] ?? null;
        $version = $versions[djs_tools_url_key((string) $tool["url"])] ?? null;
        if ($version) {
            $tr = is_array($tr) && ($tr["title"] ?? "") !== "" ? $tr : $version;
            $tr["url"] = $version["url"];
            $tr["text"] = ($tr["text"] ?? "") !== "" ? $tr["text"] : ($version["text"] ?? "");
        }
        $tools[$index]["main_url"] = $tool["url"];
        $tools[$index]["lang"] = "";
        if (is_array($tr) && ($tr["title"] ?? "") !== "") {
            $tools[$index]["lang"] = $lang;
            $tools[$index]["title"] = (string) $tr["title"];
            // ohne eigene Kurzbeschriftung gilt der uebersetzte Titel, nicht die Beschriftung der Hauptsprache
            $tools[$index]["menu_title"] = (string) ($tr["menu_title"] ?? "");
            $tools[$index]["url"] = ($tr["url"] ?? "") !== "" ? (string) $tr["url"] : $tool["url"];
            $tools[$index]["text"] = ($tr["text"] ?? "") !== "" ? (string) $tr["text"] : $tool["text"];
            // die Suche findet das Tool in beiden Sprachen
            $tools[$index]["keywords"] = trim(($tr["keywords"] ?? "") . " " . $tool["title"] . " " . $tool["keywords"]);
        }
        foreach (["area", "sub"] as $level) {
            $names = $tool[$level]["i18n"][$lang] ?? null;
            if (is_array($names) && ($names["name"] ?? "") !== "") {
                $tools[$index][$level]["name"] = (string) $names["name"];
                $tools[$index][$level]["desc"] = ($names["desc"] ?? "") !== "" ? (string) $names["desc"] : (string) ($tool[$level]["desc"] ?? "");
            }
        }
    }
    return $tools;
}

// Sprachfelder eines Tools dieser Seite in der aufgerufenen Sprache (title, menu_title, text, keywords,
// url), wie sie beim Bau des Index entstehen. Leer in der Hauptsprache und ohne Fassung in dieser Sprache
// (wie in djs_tools_localized gilt ein Eintrag erst mit Titel als uebersetzt).
function djs_tool_language_fields(WP_Post $post): array {
    $lang = djs_tools_language();
    if ($lang === "") {
        return [];
    }
    foreach (djs_tools_site_index() as $tool) {
        if ((int) ($tool["id"] ?? 0) === $post->ID) {
            $tr = $tool["i18n"][$lang] ?? null;
            return is_array($tr) && ($tr["title"] ?? "") !== "" ? $tr : [];
        }
    }
    return [];
}

// Bereich eines Tools als Kette von der obersten Ebene bis zum zugewiesenen Begriff. Andere
// Inhaltstypen mit Katalog (Fehler und Loesungen) nennen ihre eigene Taxonomie.
function djs_tools_area_path(int $post_id, string $taxonomy = TOOL_TAXONOMY): array {
    $terms = get_the_terms($post_id, $taxonomy);
    if (!is_array($terms) || !$terms) {
        return [];
    }
    // Der am tiefsten liegende Begriff gewinnt, bei Gleichstand der mit dem kleineren Namen.
    $best = [];
    foreach ($terms as $term) {
        $path = [];
        foreach (array_reverse(get_ancestors($term->term_id, $taxonomy, "taxonomy")) as $ancestor_id) {
            $ancestor = get_term($ancestor_id, $taxonomy);
            if ($ancestor instanceof WP_Term) {
                $path[] = djs_tools_area_entry($ancestor);
            }
        }
        $path[] = djs_tools_area_entry($term);
        if (count($path) > count($best) || (count($path) === count($best) && strcmp($term->name, end($best)["name"]) < 0)) {
            $best = $path;
        }
    }
    return $best;
}

// Reiner Text ohne HTML und ohne HTML-Kuerzel (&ouml; ...), Leerraum zusammengezogen.
function djs_tool_plain_text(string $text): string {
    $text = html_entity_decode(wp_strip_all_tags($text, true), ENT_QUOTES | ENT_HTML5, "UTF-8");
    return trim((string) preg_replace('/[\s\x{00A0}]+/u', " ", $text));
}

// Die Absaetze des Inhalts, die Fliesstext sind. Formulare, Tabellen, Code, Ueberschriften und
// die Rechner selbst (Baukasten .djs-sb, data-djs-calc, AngularJS) bleiben aussen vor - ihre
// Beschriftungen ("VerhaeltnisPegelaenderungdB ...") haben in einer Beschreibung nichts zu suchen.
function djs_tool_content_paragraphs(string $content): array {
    $html = strip_shortcodes($content);
    // Skripte und Stile vorab entfernen: Sie machen oft den groessten Teil des Inhalts aus.
    $html = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', " ", $html);
    $html = (string) preg_replace('/<!--.*?-->/s', "", $html);
    $html = wpautop($html);
    if (trim($html) === "" || !class_exists("DOMDocument")) {
        return array_values(array_filter([djs_tool_plain_text($html)]));
    }
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . "</div>", LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) {
        return array_values(array_filter([djs_tool_plain_text($html)]));
    }
    $xpath = new DOMXPath($doc);
    $noise = "//form|//table|//select|//button|//label|//input|//textarea|//output|//svg|//canvas|//noscript|//figure|//iframe|//pre|//code"
        . "|//h1|//h2|//h3|//h4|//h5|//h6"
        . "|//*[@data-djs-calc]|//*[@ng-app]|//*[@data-ng-app]|//*[@ng-controller]|//*[@data-ng-controller]"
        . "|//*[contains(concat(' ', normalize-space(@class), ' '), ' djs-sb ')]";
    foreach (iterator_to_array($xpath->query($noise)) as $node) {
        if ($node->parentNode) {
            $node->parentNode->removeChild($node);
        }
    }
    $paragraphs = [];
    foreach ($xpath->query("//p") as $node) {
        $text = djs_tool_plain_text($node->textContent);
        // Vorlagen-Platzhalter ({{ wert }}), Bruchstuecke und eine Adresse allein (WordPress bettet sie ein) sind
        // kein Fliesstext
        if (mb_strlen($text) >= 20 && !str_contains($text, "{{") && !preg_match('~^https?://\S+$~', $text)) {
            $paragraphs[] = $text;
        }
    }
    return $paragraphs;
}

// Kurzbeschreibung eines Tools fuer Katalog, Suchmaschinen und geteilte Links: der von Hand
// gepflegte Kurztext (Textauszug), sonst der Anfang des Fliesstexts - ganze Saetze, hoechstens
// $max Zeichen. Passt schon der erste Satz nicht, endet er an einer Wortgrenze mit " …".
function djs_tool_summary(WP_Post $post, int $max = 160): string {
    static $cache = [];
    $key = $post->ID . ":" . $max . ":" . $post->post_modified_gmt;
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $excerpt = djs_tool_plain_text($post->post_excerpt);
    if ($excerpt !== "") {
        return $cache[$key] = $excerpt;
    }
    $text = implode(" ", djs_tool_content_paragraphs($post->post_content));
    if ($text === "") {
        return $cache[$key] = "";
    }
    // Satzende: Punkt, Ausrufe- oder Fragezeichen, danach ein Grossbuchstabe, eine Ziffer oder ein Anfuehrungszeichen -
    // aber nicht nach einer Tageszahl ("am 6. August"), einem Anfangsbuchstaben oder einer Abkuerzung vor einem Namen
    $sentences = preg_split('/(?<=[.!?…])(?<!\b\d\.|\b\d\d\.|\b\p{L}\.|\b(?i:Dr|Nr|St|vs|ca|Mr)\.|\b(?i:bzw|Mrs|ehem|Prof)\.)\s+(?=[\p{Lu}\d„"»(])/u', $text) ?: [$text];
    $summary = "";
    foreach ($sentences as $sentence) {
        $next = $summary === "" ? $sentence : $summary . " " . $sentence;
        if (mb_strlen($next) > $max) {
            break;
        }
        $summary = $next;
    }
    if ($summary === "") {
        $cut = mb_substr($sentences[0], 0, max(1, $max - 2));
        $space = mb_strrpos($cut, " ");
        $cut = $space !== false && $space > $max / 2 ? mb_substr($cut, 0, $space) : $cut;
        $summary = rtrim($cut, " ,;:–-(") . " …";
    }
    return $cache[$key] = $summary;
}

// Passwortgeschuetzte Tools: Ihr Text gehoert nur Besuchern, die das Passwort kennen. Was ohne
// Passwort ausgeliefert wird - Katalog-Index (im Netzwerk auf allen Seiten), strukturierte Daten,
// REST-Routen des Themes -, traegt weder Kurztext noch Suchbegriffe; Titel und Adresse bleiben.
function djs_tool_is_protected(WP_Post $post): bool {
    return (string) $post->post_password !== "";
}

// Kurztext ($max Zeichen) und Suchbegriffe eines Tools, wie sie ohne Passwort gezeigt werden duerfen.
function djs_tool_public_fields(WP_Post $post, int $max = 160): array {
    if (djs_tool_is_protected($post)) {
        return ["text" => "", "keywords" => ""];
    }
    return [
        "text" => djs_tool_summary($post, $max),
        "keywords" => (string) get_post_meta($post->ID, "_djs_tool_keywords", true),
    ];
}

// Sprachfelder ([sprache => [title, menu_title, text, keywords, url]]) eines passwortgeschuetzten
// Tools ohne Kurztext und Suchbegriffe - die uebersetzten verraten den Inhalt genauso.
function djs_tool_public_i18n(WP_Post $post, array $i18n): array {
    if (!djs_tool_is_protected($post)) {
        return $i18n;
    }
    return array_map(static fn(array $fields): array => array_merge($fields, array_intersect_key(["text" => "", "keywords" => ""], $fields)), $i18n);
}

// Tools ohne Kurztext: Auch der Textauszug, den WordPress, das Theme (Meta-Beschreibung) und die
// Open-Graph-Plugins abfragen, kommt aus dem Fliesstext statt aus dem Formular. Vor wp_trim_excerpt
// (Prioritaet 10), das nur einen leeren Auszug selbst fuellt.
add_filter("get_the_excerpt", function ($excerpt, $post = null) {
    $post = get_post($post);
    if (!$post instanceof WP_Post || $post->post_type !== TOOL_POST_TYPE || trim((string) $excerpt) !== "" || post_password_required($post)) {
        return $excerpt;
    }
    // Ein Textauszug ist HTML (the_excerpt gibt ihn ungefiltert aus) - der Kurztext ist reiner Text
    // mit aufgeloesten HTML-Kuerzeln und wird deshalb wieder maskiert: Aus "&lt;img onerror&gt;" im
    // Inhalt darf hier kein echtes <img onerror> werden.
    return esc_html(djs_tool_summary($post, 155));
}, 9, 2);

// Beitragsbild fuer die Karten: Adresse, Masse und die kleineren Varianten (srcset). Die Masse
// verhindern, dass die Seite beim Laden springt; ueber srcset laedt ein Telefon ein kleines Bild.
// Varianten ueber 1100px braucht keine Karte.
function djs_tools_image(WP_Post $post): array {
    $none = ["image" => "", "image_w" => 0, "image_h" => 0, "image_srcset" => ""];
    $thumb_id = (int) get_post_thumbnail_id($post);
    $src = $thumb_id ? wp_get_attachment_image_src($thumb_id, "medium_large") : false;
    if (!is_array($src) || empty($src[0])) {
        return $none;
    }
    $candidates = array_filter(
        explode(", ", (string) wp_get_attachment_image_srcset($thumb_id, "medium_large")),
        static fn(string $candidate): bool => (int) substr((string) strrchr($candidate, " "), 1) <= 1100 && str_ends_with($candidate, "w")
    );
    return [
        "image" => (string) $src[0],
        "image_w" => (int) $src[1],
        "image_h" => (int) $src[2],
        "image_srcset" => count($candidates) > 1 ? implode(", ", $candidates) : "",
    ];
}

// Angaben zur Seite selbst: Adressen und Titel ihrer Toolbox und Databox und ob sie die Tools des
// ganzen Netzwerks zeigt. Andere Seiten lesen daraus, wohin der Weg zur gemeinsamen Toolbox fuehrt
// (djs_tools_hub) - wie bei den Tools ohne switch_to_blog().
function djs_tools_site_record(): array {
    // Titel aus der gespeicherten Option, nicht aus den geladenen Einstellungen: Der Index entsteht
    // in der Hauptsprache, die Einstellungen im Speicher koennen die einer anderen Sprache tragen.
    $stored = get_option(DJS_TOOL_OPTIONS, []);
    $title = static function (string $key) use ($stored): string {
        $value = is_array($stored) ? trim((string) ($stored[$key] ?? "")) : "";
        return $value !== "" ? $value : (string) PostTypes_Plugin_Setup::instance()->__get($key);
    };
    $record = [
        "blog_id" => get_current_blog_id(),
        "name" => wp_specialchars_decode(get_bloginfo("name"), ENT_QUOTES),
        "home" => home_url("/"),
        "scope" => djs_tools_scope(),
        "archives" => [
            DJS_TOOL_KIND_TOOL => djs_tool_archive_url(DJS_TOOL_KIND_TOOL),
            DJS_TOOL_KIND_DATA => djs_tool_archive_url(DJS_TOOL_KIND_DATA),
        ],
        "titles" => [
            DJS_TOOL_KIND_TOOL => $title("tool_archive_title"),
            DJS_TOOL_KIND_DATA => $title("tool_data_title"),
        ],
    ];
    // "i18n" (nur wenn vorhanden): [sprache => ["archives" => [...], "titles" => [...]]]
    $i18n = array_filter((array) apply_filters("djs_tools_site_i18n", [], $record), "is_array");
    return $i18n ? $record + ["i18n" => $i18n] : $record;
}

function djs_tools_build_site_index(): array {
    $posts = get_posts([
        "post_type" => TOOL_POST_TYPE,
        "post_status" => "publish",
        "posts_per_page" => -1,
        "orderby" => ["menu_order" => "ASC", "title" => "ASC"],
        "no_found_rows" => true,
        "suppress_filters" => true,
    ]);

    $blog_id = get_current_blog_id();
    $site = wp_specialchars_decode(get_bloginfo("name"), ENT_QUOTES);
    $tools = [];
    foreach ($posts as $post) {
        // Passwortgeschuetzt: ohne Kurztext und Suchbegriffe (djs_tool_public_fields)
        $public = djs_tool_public_fields($post, 160);
        $path = djs_tools_area_path($post->ID);
        // "i18n" (nur wenn vorhanden): [sprache => ["title", "menu_title", "text", "keywords", "url"]]
        $i18n = djs_tool_public_i18n($post, array_filter((array) apply_filters("djs_tools_index_i18n", [], $post), "is_array"));
        $tools[] = djs_tools_image($post) + ($i18n ? ["i18n" => $i18n] : []) + [
            "id" => $post->ID,
            "blog_id" => $blog_id,
            "site" => $site,
            "title" => wp_strip_all_tags(get_the_title($post)),
            // kurze Beschriftung fuers Menue; leer = Titel
            "menu_title" => wp_strip_all_tags((string) get_post_meta($post->ID, "_djs_tool_menu_title", true)),
            "text" => $public["text"],
            // Suchbegriffe: nur fuer die Suche, nirgends sichtbar
            "keywords" => $public["keywords"],
            "url" => get_permalink($post),
            "kind" => djs_tool_kind($post->ID),
            // Name der Schrift Material Icons; "" = Standard-Symbol der Art
            "icon" => DJS_Tool_Icons::resolve((string) get_post_meta($post->ID, "_djs_tool_icon", true)),
            "in_menu" => (bool) get_post_meta($post->ID, "_djs_tool_in_menu", true),
            "order" => (int) $post->menu_order,
            // Zeitpunkt der Veroeffentlichung (Unix, GMT) - fuer die Ansicht "Neu" des Themes
            "date" => (int) get_post_time("U", true, $post),
            "area" => $path[0] ?? null,
            "sub" => count($path) > 1 ? end($path) : null,
        ];
    }
    return $tools;
}

function djs_tools_rebuild_site_index(): array {
    // Der Index gilt fuer alle Sprachen: Zwischen den beiden Aktionen liefert ein Plugin fuer
    // Mehrsprachigkeit Titel und Adressen der Hauptsprache, auch wenn der ausloesende Aufruf
    // eine andere Sprache traegt.
    do_action("djs_tools_index_before_build");
    $tools = djs_tools_build_site_index();
    $site = djs_tools_site_record();
    do_action("djs_tools_index_after_build");
    $before = get_site_option(djs_tools_index_key());
    update_site_option(djs_tools_index_key(), ["built" => time(), "v" => DJS_TOOLS_INDEX_VERSION, "site" => $site, "tools" => $tools]);
    delete_site_transient(DJS_TOOLS_NETWORK_CACHE);
    // Nur wenn sich wirklich etwas geaendert hat - Speichern ohne Aenderung laesst den Seiten-Cache stehen.
    if (!is_array($before) || ($before["tools"] ?? null) != $tools || ($before["site"] ?? null) != $site) {
        djs_tools_catalog_changed();
    }
    return $tools;
}

// Der Katalog steht auf vielen gespeicherten Seiten: Toolbox, Databox, Startseite, im Menue jeder
// Seite - und bei gemeinsamem Katalog auf den anderen Seiten des Netzwerks. Ein Seiten-Cache
// wuerde ein neues oder geaendertes Tool dort erst nach Ablauf seiner Lebensdauer zeigen, deshalb
// wird er geleert. WP-Optimize leert dabei den Cache aller Seiten des Netzwerks; andere Caches
// haengen sich an die Aktion djs_tools_catalog_changed.
//
// Geleert wird gesammelt: Die erste Aenderung merkt fuer das ganze Netzwerk vor, ab wann geleert
// werden soll (Filter djs_tools_purge_delay, Sekunden; 0 = sofort). Der erste Aufruf von WordPress
// nach diesem Zeitpunkt leert einmal fuer alle Aenderungen bis dahin - gleich auf welcher Seite des
// Netzwerks und gleich welcher Art (Besuch ohne Cache, Backend, REST, wp-cron.php).
// Wer viele Tools nacheinander speichert, leerte sonst mit jedem einzelnen den Cache des ganzen
// Netzwerks, und kaum eine Seite kaeme je aus dem Cache. Der Katalog selbst ist sofort aktuell,
// nur gespeicherte Seiten zeigen ein neues Tool entsprechend spaeter.
// Bewusst kein Cron-Termin: Der liefe nur auf der Seite, auf der gespeichert wurde, und nur, wenn
// fuer genau diese Seite wp-cron.php aufgerufen wird - in einem Netzwerk mit abgeschaltetem
// WP-Cron ist das nicht fuer jede Seite eingerichtet.
function djs_tools_catalog_changed(): void {
    $delay = max(0, (int) apply_filters("djs_tools_purge_delay", 10 * MINUTE_IN_SECONDS));
    if ($delay === 0) {
        delete_site_option(DJS_TOOLS_PURGE_DUE_OPTION);
        djs_tools_purge_page_cache();
        return;
    }
    if ((int) get_site_option(DJS_TOOLS_PURGE_DUE_OPTION, 0) <= 0) {
        update_site_option(DJS_TOOLS_PURGE_DUE_OPTION, time() + $delay);
    }
}

// Am Ende jedes Aufrufs: Ist das Leeren faellig? Erst vormerken loeschen, dann leeren - zwei
// gleichzeitige Aufrufe leeren so hoechstens beide einmal, und eine Aenderung waehrend des Leerens
// merkt neu vor.
function djs_tools_purge_when_due(): void {
    $due = (int) get_site_option(DJS_TOOLS_PURGE_DUE_OPTION, 0);
    if ($due <= 0 || $due > time()) {
        return;
    }
    delete_site_option(DJS_TOOLS_PURGE_DUE_OPTION);
    djs_tools_purge_page_cache();
}
add_action("shutdown", "djs_tools_purge_when_due", 20);

function djs_tools_purge_page_cache(): void {
    if (apply_filters("djs_tools_purge_page_cache", true) && function_exists("WP_Optimize") && method_exists(WP_Optimize(), "get_page_cache")) {
        $cache = WP_Optimize()->get_page_cache();
        if (is_object($cache) && method_exists($cache, "is_enabled") && $cache->is_enabled()) {
            $cache->purge();
        }
    }
    do_action("djs_tools_catalog_changed");
}

// Ein Rebuild pro Request, am Ende - dann sind Begriffe und Meta-Felder gespeichert,
// egal ob sie ueber den Block-Editor (REST) oder die klassische Maske kommen.
function djs_tools_schedule_rebuild(): void {
    static $scheduled = false;
    if ($scheduled) {
        return;
    }
    $scheduled = true;
    add_action("shutdown", "djs_tools_rebuild_site_index", 5);
}

add_action("save_post_" . TOOL_POST_TYPE, "djs_tools_schedule_rebuild");
add_action("edited_" . TOOL_TAXONOMY, "djs_tools_schedule_rebuild");
add_action("delete_" . TOOL_TAXONOMY, "djs_tools_schedule_rebuild");
add_action("update_option_blogname", "djs_tools_schedule_rebuild");

add_action("before_delete_post", function (int $post_id): void {
    if (get_post_type($post_id) === TOOL_POST_TYPE) {
        djs_tools_schedule_rebuild();
    }
});

add_action("set_object_terms", function ($object_id, $terms, $tt_ids, string $taxonomy): void {
    if ($taxonomy === TOOL_TAXONOMY) {
        djs_tools_schedule_rebuild();
    }
}, 10, 4);

function djs_tools_meta_changed($meta_id, $object_id, $meta_key): void {
    if (is_string($meta_key) && str_starts_with($meta_key, "_djs_tool_")) {
        djs_tools_schedule_rebuild();
    }
}
add_action("added_post_meta", "djs_tools_meta_changed", 10, 3);
add_action("updated_post_meta", "djs_tools_meta_changed", 10, 3);
add_action("deleted_post_meta", "djs_tools_meta_changed", 10, 3);

// Symbol eines Bereichs geaendert - auch ausserhalb der Maske (REST, WP-CLI).
function djs_tools_term_meta_changed($meta_id, $object_id, $meta_key): void {
    if ($meta_key === DJS_TOOL_AREA_ICON_META) {
        djs_tools_schedule_rebuild();
    }
}
add_action("added_term_meta", "djs_tools_term_meta_changed", 10, 3);
add_action("updated_term_meta", "djs_tools_term_meta_changed", 10, 3);
add_action("deleted_term_meta", "djs_tools_term_meta_changed", 10, 3);

// Die Eintraege der aktuellen Seite. Fehlt der Index noch, wird er einmal gebaut.
function djs_tools_site_index(): array {
    $index = get_site_option(djs_tools_index_key());
    $current = is_array($index) && isset($index["tools"]) && is_array($index["tools"]);
    if ($current && ((int) ($index["v"] ?? 1) === DJS_TOOLS_INDEX_VERSION || !did_action("init"))) {
        return $index["tools"];
    }
    // Vor init ist der Inhaltstyp noch nicht registriert - dann nichts schreiben.
    return did_action("init") ? djs_tools_rebuild_site_index() : [];
}

function djs_tools_site_has_tools(): bool {
    return (bool) djs_tools_site_index();
}

function djs_tools_scope(): string {
    return djs_tool_setting("tool_catalog_scope", "own") === "network" && is_multisite() ? "network" : "own";
}

function djs_tools_sort(array $tools): array {
    // Die Vergleichswerte einmal je Tool bilden, nicht bei jedem Vergleich: Bei einigen tausend
    // Tools sind das zehntausende Vergleiche. Sortiert wird die Liste der Plaetze (usort ist stabil).
    $tools = array_values($tools);
    $keys = [];
    foreach ($tools as $tool) {
        $keys[] = [$tool["order"], mb_strtolower($tool["title"])];
    }
    $places = array_keys($tools);
    usort($places, static fn(int $a, int $b): int => $keys[$a] <=> $keys[$b]);
    $sorted = [];
    foreach ($places as $place) {
        $sorted[] = $tools[$place];
    }
    return $sorted;
}

// Stand des Netzwerk-Katalogs: aendert sich mit jedem Leeren des Zwischenspeichers - gleich wer ihn
// leert (auch DJS-Wallstreet-Pro Multilingual) und auch, wenn er gerade nicht vorhanden war.
function djs_tools_generation(): string {
    return (string) get_site_option(DJS_TOOLS_GENERATION_OPTION, "0");
}

function djs_tools_network_changed(): void {
    update_site_option(DJS_TOOLS_GENERATION_OPTION, uniqid("", true));
}
add_action("delete_site_transient_" . DJS_TOOLS_NETWORK_CACHE, "djs_tools_network_changed");

function djs_tools_ready_key(string $lang): string {
    $lang = (string) preg_replace("/[^A-Za-z0-9_-]/", "", $lang);
    return DJS_TOOLS_READY_PREFIX . ($lang !== "" ? substr($lang, 0, 40) : "main");
}

// Die Eintraege aller Seiten des Netzwerks, wie sie in deren Index stehen.
function djs_tools_network_index(): array {
    $all = get_site_transient(DJS_TOOLS_NETWORK_CACHE);
    if (!is_array($all)) {
        $all = [];
        $site_ids = get_sites(["fields" => "ids", "number" => 500, "deleted" => 0, "archived" => 0, "spam" => 0]);
        foreach ($site_ids as $site_id) {
            $index = get_site_option(djs_tools_index_key((int) $site_id));
            if (is_array($index) && !empty($index["tools"]) && is_array($index["tools"])) {
                $all = array_merge($all, array_map("djs_tools_resolve_icons", array_filter($index["tools"], "is_array")));
            }
        }
        set_site_transient(DJS_TOOLS_NETWORK_CACHE, $all, DAY_IN_SECONDS);
    }
    return $all;
}

// Alle Tools, die diese Seite zeigen soll: nur die eigenen ("own") oder die des
// ganzen Netzwerks ("network"). Ohne Angabe gilt die Einstellung der Seite.
//
// Der Katalog des Netzwerks wird fertig gespeichert (je Seite und Sprache): Den Rohindex aller
// Seiten bei jedem Seitenaufbau zu bereinigen, einzusortieren und zu sortieren kostet bei einigen
// tausend Tools mehr als alles andere, was dieses Plugin an einer Seite tut. Der gespeicherte
// Katalog gilt fuer genau einen Stand des Netzwerks und einen Aufbau der Eintraege; aendert sich
// irgendwo ein Tool oder ein Bereich, entsteht er beim naechsten Aufruf neu.
function djs_tools_catalog(string $scope = ""): array {
    static $cache = [];
    $scope = $scope !== "" ? $scope : djs_tools_scope();
    $lang = djs_tools_language();
    $slot = $scope . "|" . $lang;
    if (isset($cache[$slot])) {
        return $cache[$slot];
    }

    if ($scope !== "network" || !is_multisite()) {
        return $cache[$slot] = djs_tools_sort(djs_tools_localized(djs_tools_site_index()));
    }

    return $cache[$slot] = djs_tools_network_catalog($lang);
}

// Der Katalog des Netzwerks fuer diese Seite in einer Sprache: gespeichert, sonst neu gebaut.
function djs_tools_network_catalog(string $lang): array {
    // Vor init sind die Bereiche noch nicht registriert - dann nichts lesen und nichts speichern.
    $stored = did_action("init") && apply_filters("djs_tools_cache_catalog", true);
    $key = djs_tools_ready_key($lang);
    if ($stored) {
        $ready = get_transient($key);
        if (is_array($ready) && ($ready["v"] ?? null) === DJS_TOOLS_INDEX_VERSION && ($ready["generation"] ?? null) === djs_tools_generation() && is_array($ready["tools"] ?? null)) {
            return $ready["tools"];
        }
    }

    // Baut den eigenen Index neu, wenn sein Aufbau veraltet ist - das aendert den Stand.
    djs_tools_site_index();
    // Den Stand vor dem Lesen merken: Aendert sich waehrenddessen etwas, gilt das Gespeicherte nicht.
    $generation = djs_tools_generation();
    $tools = djs_tools_sort(djs_tools_localized(djs_tools_localize_areas(djs_tools_unique(djs_tools_network_index()))));
    if ($stored) {
        set_transient($key, ["v" => DJS_TOOLS_INDEX_VERSION, "generation" => $generation, "tools" => $tools], DAY_IN_SECONDS);
    }
    return $tools;
}

// Tools anderer Seiten in die Gliederung dieser Seite einsortieren.
// Eine Fachseite fuehrt z. B. den Bereich "Antrieb" auf oberster Ebene, die Hauptseite kennt
// ihn als Unterbereich "Fahrrad > Antrieb". Traegt ein fremdes Tool einen obersten Bereich,
// den es hier nicht auf oberster Ebene gibt, wohl aber (mit demselben Slug) als Unterbereich,
// dann wandert es unter dessen obersten Bereich. Eigene Eintraege bleiben, wie sie sind.
function djs_tools_localize_areas(array $tools): array {
    static $map = null;
    if ($map === null) {
        $map = ["top" => [], "sub" => []];
        $terms = get_terms(["taxonomy" => TOOL_TAXONOMY, "hide_empty" => false]);
        $by_id = [];
        foreach (is_array($terms) ? $terms : [] as $term) {
            $by_id[(int) $term->term_id] = $term;
        }
        foreach ($by_id as $term) {
            if ((int) $term->parent === 0) {
                $map["top"][$term->slug] = true;
                continue;
            }
            // bis zum obersten Bereich hochlaufen (mit Schutz gegen Schleifen)
            $top = $term;
            for ($i = 0; $i < 10 && (int) $top->parent !== 0 && isset($by_id[(int) $top->parent]); $i++) {
                $top = $by_id[(int) $top->parent];
            }
            if ((int) $top->parent !== 0) {
                continue;
            }
            $map["sub"][$term->slug] = ["area" => djs_tools_area_entry($top), "sub" => djs_tools_area_entry($term)];
        }
    }
    if (!$map["sub"]) {
        return $tools;
    }
    $own_blog = get_current_blog_id();
    foreach ($tools as $index => $tool) {
        if ((int) $tool["blog_id"] === $own_blog || !is_array($tool["area"] ?? null)) {
            continue;
        }
        $slug = (string) $tool["area"]["slug"];
        if (isset($map["top"][$slug]) || !isset($map["sub"][$slug])) {
            continue;
        }
        $tools[$index]["area"] = $map["sub"][$slug]["area"];
        $tools[$index]["sub"] = $map["sub"][$slug]["sub"];
    }
    return $tools;
}

// Dieselbe Adresse nur einmal. Das kommt vor, wenn eine Seite fuer die Tools einer anderen
// eigene Verweis-Eintraege (mit externer Adresse) pflegt und die andere Seite dieselben Tools
// selbst an den Katalog liefert. Der Eintrag der aktuellen Seite gewinnt - er bestimmt Bereich,
// Reihenfolge und Menue-Haekchen, wie sie hier gepflegt sind; fehlende Angaben (Bild, Kurztext,
// Icon) uebernimmt er vom Eintrag der anderen Seite.
// Der Zwischenspeicher des Netzwerks bleibt davon unberuehrt: Er gilt fuer alle Seiten gleich.
function djs_tools_url_key(string $url): string {
    $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
    $path = strtolower(trim((string) wp_parse_url($url, PHP_URL_PATH), "/"));
    return preg_replace("/^www\\./", "", $host) . "/" . $path;
}

function djs_tools_unique(array $tools): array {
    $own_blog = get_current_blog_id();
    // Eigene Eintraege zuerst (usort ist stabil), dann behaelt je Adresse der erste seinen Platz.
    usort($tools, static fn(array $a, array $b): int => (int) ((int) $b["blog_id"] === $own_blog) <=> (int) ((int) $a["blog_id"] === $own_blog));
    $unique = [];
    foreach ($tools as $tool) {
        $key = djs_tools_url_key((string) $tool["url"]);
        if (!isset($unique[$key])) {
            $unique[$key] = $tool;
            continue;
        }
        foreach (["image", "text", "icon", "menu_title", "keywords"] as $field) {
            if (($unique[$key][$field] ?? "") === "" && ($tool[$field] ?? "") !== "") {
                $unique[$key][$field] = $tool[$field];
                if ($field === "image") {
                    // Masse und Varianten gehoeren zum Bild
                    foreach (["image_w", "image_h", "image_srcset"] as $extra) {
                        $unique[$key][$extra] = $tool[$extra] ?? ($extra === "image_srcset" ? "" : 0);
                    }
                }
            }
        }
    }
    return array_values($unique);
}

// Die Tools der Toolbox nach Adresse (djs_tools_url_key), in der aufgerufenen Sprache. Die Adresse gilt in
// jeder Sprache: Eingetragen sein kann auch die einer Uebersetzung, und beim Lesen des Felds in einer weiteren
// Sprache setzt das Plugin fuer Mehrsprachigkeit deren Adresse ein.
function djs_tools_by_url(): array {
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

function djs_tools_of_kind(array $tools, string $kind): array {
    return $kind === "" ? $tools : array_values(array_filter($tools, static fn(array $tool): bool => $tool["kind"] === $kind));
}

// Gruppiert nach oberstem Bereich. Bereiche verschiedener Seiten gelten als derselbe,
// wenn ihr Slug gleich ist; den Namen gibt die Hauptseite vor, sonst der erste Fund.
// Beschreibung und Symbol des Bereichs kommen ebenfalls von der Hauptseite, sonst vom ersten Fund.
// Rueckgabe: [slug => ["slug", "name", "desc", "icon", "tools" => [...], "subs" => [slug => name]]]
// "icon" = "": kein Symbol eingetragen - dann gibt es das erste Tool des Bereichs mit Symbol vor.
function djs_tools_by_area(array $tools): array {
    $main_blog = is_multisite() ? (int) get_main_site_id() : get_current_blog_id();
    $areas = [];
    foreach ($tools as $tool) {
        $area = $tool["area"] ?? null;
        $slug = is_array($area) ? (string) $area["slug"] : DJS_TOOLS_NO_AREA;
        $name = is_array($area) ? (string) $area["name"] : __("Other", DJS_POSTTYPE_PLUGIN);
        $desc = is_array($area) ? (string) ($area["desc"] ?? "") : "";
        $icon = is_array($area) ? (string) ($area["icon"] ?? "") : "";
        if (!isset($areas[$slug])) {
            $areas[$slug] = ["slug" => $slug, "name" => $name, "desc" => $desc, "icon" => $icon, "tools" => [], "subs" => []];
        } elseif ((int) $tool["blog_id"] === $main_blog) {
            $areas[$slug]["name"] = $name;
            $areas[$slug]["desc"] = $desc !== "" ? $desc : $areas[$slug]["desc"];
            $areas[$slug]["icon"] = $icon !== "" ? $icon : $areas[$slug]["icon"];
        } else {
            $areas[$slug]["desc"] = $areas[$slug]["desc"] !== "" ? $areas[$slug]["desc"] : $desc;
            $areas[$slug]["icon"] = $areas[$slug]["icon"] !== "" ? $areas[$slug]["icon"] : $icon;
        }
        $areas[$slug]["tools"][] = $tool;
        if (is_array($tool["sub"] ?? null)) {
            $areas[$slug]["subs"][(string) $tool["sub"]["slug"]] ??= (string) $tool["sub"]["name"];
        }
    }
    // Erst die auf dieser Seite festgelegte Reihenfolge, dann alphabetisch; "Sonstige" immer am Ende.
    $order = get_option(DJS_TOOLS_AREA_ORDER_OPTION, []);
    $order = is_array($order) ? $order : [];
    $rank = static fn(array $area): array => [$area["slug"] === DJS_TOOLS_NO_AREA, (int) ($order[$area["slug"]] ?? 1000), mb_strtolower($area["name"])];
    uasort($areas, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));
    return $areas;
}

// Auswahl fuers Menue: je Bereich die angehakten Tools, hoechstens $limit.
// Bereiche ohne angehaktes Tool bleiben als Eintrag erhalten (leere Liste).
function djs_tools_menu(string $kind, int $limit = 0): array {
    $limit = $limit > 0 ? $limit : max(1, (int) djs_tool_setting("tool_menu_per_area", 6));
    $areas = djs_tools_by_area(djs_tools_of_kind(djs_tools_catalog(), $kind));
    foreach ($areas as $slug => $area) {
        $picked = array_values(array_filter($area["tools"], static fn(array $tool): bool => !empty($tool["in_menu"])));
        $areas[$slug]["total"] = count($area["tools"]);
        $areas[$slug]["tools"] = array_slice($picked, 0, $limit);
    }
    return $areas;
}

// Wie djs_tools_menu(), aber mit Unterbereichen als eigener Ebene:
// "tools" enthaelt nur die angehakten Tools ohne Unterbereich, "groups" je Unterbereich
// ["slug", "name", "tools", "total"]. Die Grenze gilt je Gruppe (und fuer die Tools ohne
// Unterbereich). Unterbereiche ohne angehaktes Tool entfallen.
function djs_tools_menu_tree(string $kind, int $limit = 0): array {
    // Das Theme fragt je Seitenaufbau mehrmals (Menue, Zaehlung, Nachladen) - einmal bauen reicht.
    static $built = [];
    $limit = $limit > 0 ? $limit : max(1, (int) djs_tool_setting("tool_menu_per_area", 6));
    $slot = $kind . "|" . $limit . "|" . djs_tools_scope() . "|" . djs_tools_language();
    if (isset($built[$slot])) {
        return $built[$slot];
    }
    $areas = djs_tools_by_area(djs_tools_of_kind(djs_tools_catalog(), $kind));
    foreach ($areas as $slug => $area) {
        $direct = [];
        $direct_total = 0;
        $groups = [];
        foreach ($area["subs"] as $sub_slug => $sub_name) {
            $groups[(string) $sub_slug] = ["slug" => (string) $sub_slug, "name" => (string) $sub_name, "tools" => [], "total" => 0];
        }
        foreach ($area["tools"] as $tool) {
            $sub_slug = is_array($tool["sub"] ?? null) ? (string) $tool["sub"]["slug"] : "";
            if ($sub_slug !== "" && isset($groups[$sub_slug])) {
                $groups[$sub_slug]["total"]++;
                if (!empty($tool["in_menu"]) && count($groups[$sub_slug]["tools"]) < $limit) {
                    $groups[$sub_slug]["tools"][] = $tool;
                }
                continue;
            }
            $direct_total++;
            if (!empty($tool["in_menu"]) && count($direct) < $limit) {
                $direct[] = $tool;
            }
        }
        $areas[$slug]["total"] = count($area["tools"]);
        $areas[$slug]["direct_total"] = $direct_total;
        $areas[$slug]["tools"] = $direct;
        $areas[$slug]["groups"] = array_values(array_filter($groups, static fn(array $group): bool => (bool) $group["tools"]));
    }
    return $built[$slot] = $areas;
}

// Weitere Tools aus demselben Bereich; gleicher Unterbereich zuerst.
function djs_tools_related(int $post_id, int $limit = 4): array {
    $blog_id = get_current_blog_id();
    $self = null;
    $catalog = djs_tools_catalog();
    foreach ($catalog as $tool) {
        if ((int) $tool["id"] === $post_id && (int) $tool["blog_id"] === $blog_id) {
            $self = $tool;
            break;
        }
    }
    if ($self === null || !is_array($self["area"])) {
        return [];
    }

    $same_sub = [];
    $same_area = [];
    foreach ($catalog as $tool) {
        if ($tool === $self || !is_array($tool["area"]) || $tool["area"]["slug"] !== $self["area"]["slug"]) {
            continue;
        }
        if (is_array($self["sub"]) && is_array($tool["sub"]) && $tool["sub"]["slug"] === $self["sub"]["slug"]) {
            $same_sub[] = $tool;
        } else {
            $same_area[] = $tool;
        }
    }
    return array_slice(array_merge($same_sub, $same_area), 0, $limit);
}

function djs_tools_is_foreign(array $tool): bool {
    return (int) $tool["blog_id"] !== get_current_blog_id();
}

// Die Seite, deren Toolbox der Einstieg fuer das ganze Netzwerk ist: die Hauptseite, sofern sie
// die Tools aller Seiten zeigt. Rueckgabe wie djs_tools_site_record(); null auf der Hauptseite
// selbst, ohne Netzwerk und wenn diese Seite lieber auf ihre eigene Toolbox verweist
// (Toolbox > Einstellungen > Netzwerk).
function djs_tools_hub(): ?array {
    static $hub = false;
    if ($hub !== false) {
        return $hub;
    }
    $hub = null;
    if (!is_multisite() || djs_tool_setting("tool_hub", "main") !== "main") {
        return null;
    }
    $main = (int) get_main_site_id();
    if ($main === get_current_blog_id()) {
        return null;
    }
    $index = get_site_option(djs_tools_index_key($main));
    $site = is_array($index) && is_array($index["site"] ?? null) ? $index["site"] : [];
    if (($site["scope"] ?? "") !== "network" || empty($site["archives"][DJS_TOOL_KIND_TOOL])) {
        return null;
    }
    return $hub = apply_filters("djs_tools_hub", $site);
}

// Adresse der gemeinsamen Toolbox (oder Databox), auf Wunsch mit geoeffnetem Bereich.
// Leer, wenn es keine gemeinsame Toolbox gibt.
function djs_tools_hub_url(string $kind = "", string $area = ""): string {
    $hub = djs_tools_hub();
    $kind = $kind === DJS_TOOL_KIND_DATA ? DJS_TOOL_KIND_DATA : DJS_TOOL_KIND_TOOL;
    $lang = djs_tools_language();
    $url = (string) ($hub["i18n"][$lang]["archives"][$kind] ?? $hub["archives"][$kind] ?? "");
    if ($url === "") {
        return "";
    }
    return $area !== "" ? add_query_arg("tab", $area, $url) : $url;
}

// Titel der gemeinsamen Toolbox (oder Databox), wie ihn die Hauptseite eingestellt hat.
function djs_tools_hub_title(string $kind = ""): string {
    $hub = djs_tools_hub();
    $kind = $kind === DJS_TOOL_KIND_DATA ? DJS_TOOL_KIND_DATA : DJS_TOOL_KIND_TOOL;
    return (string) ($hub["i18n"][djs_tools_language()]["titles"][$kind] ?? $hub["titles"][$kind] ?? "");
}
