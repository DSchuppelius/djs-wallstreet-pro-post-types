<?php
/*
 * Created on   : Sat Nov 28 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : redirects.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Weiterleitungen fuer Adressen, die es seit dem Umzug zu einem eigenen Inhaltstyp nicht
// mehr gibt. Greift nur, wenn WordPress sonst einen 404 (oder einen leeren Feed) ausgeben wuerde.
//  a) Post-Meta _djs_tool_old_path: alter Seitenpfad eines umgezogenen Tools,
//     _djs_solution_old_path, _djs_guide_old_path, _djs_media_old_path: alte Adresse eines Beitrags, der jetzt unter "Fehler und
//     Loesungen" bzw. bei den Ratgebern steht
//  b) Option djs_tool_redirects: frei gepflegte Liste (Pfad => Ziel), z. B. fuer die
//     frueheren Bereichs- und Uebersichtsseiten

const DJS_TOOL_REDIRECTS_OPTION = "djs_tool_redirects";

function djs_tool_normalize_path(string $path): string {
    $path = (string) wp_parse_url($path, PHP_URL_PATH);
    return strtolower(trim(rawurldecode($path), "/"));
}

// Pfad der aktuellen Anfrage relativ zur Startadresse der Seite.
function djs_tool_request_path(): string {
    $request = djs_tool_normalize_path((string) wp_unslash($_SERVER["REQUEST_URI"] ?? ""));
    $home = djs_tool_normalize_path(home_url("/"));
    if ($home !== "" && ($request === $home || str_starts_with($request, $home . "/"))) {
        $request = ltrim(substr($request, strlen($home)), "/");
    }
    return $request;
}

function djs_tool_redirect_target(string $path): string {
    // Adressen einer weiteren Sprache koennen eigene Kurznamen tragen: Das Plugin fuer Mehrsprachigkeit macht
    // daraus den Pfad der Hauptsprache, unter dem die alte Adresse gemerkt ist.
    $path = (string) apply_filters("djs_tool_redirect_path", $path);
    if ($path === "") {
        return "";
    }

    $map = get_option(DJS_TOOL_REDIRECTS_OPTION, []);
    if (is_array($map) && isset($map[$path])) {
        return (string) $map[$path];
    }

    foreach ([TOOL_POST_TYPE => "_djs_tool_old_path", SOLUTION_POST_TYPE => "_djs_solution_old_path", GUIDE_POST_TYPE => "_djs_guide_old_path", MEDIA_POST_TYPE => "_djs_media_old_path"] as $type => $meta_key) {
        $ids = get_posts([
            "post_type" => $type,
            "post_status" => "publish",
            "posts_per_page" => 1,
            "fields" => "ids",
            "no_found_rows" => true,
            // In einer weiteren Sprache auch Beitraege, die es dort nicht gibt - sie fuehren zur Hauptsprache
            "djs_ml_all" => true,
            "meta_key" => $meta_key,
            "meta_value" => $path,
        ]);
        if ($ids) {
            return (string) get_permalink($ids[0]);
        }
    }
    return "";
}

// Ziel zum Pfad einer Anfrage. Unteradressen eines Beitrags fuehren mit um: weitere Kommentarseiten zum
// Eintrag, der Feed der Kommentare zum neuen Feed.
function djs_tool_redirect_for_request(string $path): string {
    $target = djs_tool_redirect_target($path);
    if ($target !== "" || !preg_match('~^(.+)/(?:comment-page-\d+|(feed)(?:/(?:rss2?|atom|rdf))?|embed|amp)$~', $path, $m)) {
        return $target;
    }
    $target = djs_tool_redirect_target($m[1]);
    return $target !== "" && ($m[2] ?? "") !== "" ? trailingslashit($target) . user_trailingslashit("feed") : $target;
}

// Vor redirect_canonical() (Prioritaet 10): WordPress raet bei einem 404 die Adresse nach dem Anfang des
// Namens und kann dabei einen aehnlich benannten Beitrag treffen. Die gemerkte Adresse ist genau.
// Und vor dem Plugin fuer Mehrsprachigkeit (1): Es schickt, was es in einer Sprache nicht gibt, zur
// Hauptsprache - die alte englische Adresse fuehrte dann auf den deutschen Eintrag.
// Der Feed eines Beitrags, den es nicht mehr gibt, ist fuer WordPress kein 404, sondern leer.
add_action("template_redirect", function (): void {
    if (!is_404() && !(is_feed() && !have_posts())) {
        return;
    }
    $target = djs_tool_redirect_for_request(djs_tool_request_path());
    if ($target !== "") {
        // Ziele koennen auf einer anderen Seite des Netzwerks liegen, daher nicht wp_safe_redirect().
        wp_redirect(esc_url_raw($target), 301, "DJS-Wallstreet-Pro");
        exit;
    }
}, 0);

// Liest "alter/pfad => https://ziel" zeilenweise ein.
function djs_tool_parse_redirects(string $text): array {
    $map = [];
    foreach (preg_split('/\R/', $text) as $line) {
        if (!str_contains($line, "=>")) {
            continue;
        }
        [$from, $to] = array_map("trim", explode("=>", $line, 2));
        $from = djs_tool_normalize_path($from);
        $to = esc_url_raw($to, ["http", "https"]);
        if ($from !== "" && $to !== "") {
            $map[$from] = $to;
        }
    }
    return $map;
}
