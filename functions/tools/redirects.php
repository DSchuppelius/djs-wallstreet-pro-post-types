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

// Weiterleitungen fuer Adressen, die es seit dem Umzug zum Inhaltstyp "Tool" nicht
// mehr gibt. Greift nur, wenn WordPress sonst einen 404 ausgeben wuerde.
//  a) Post-Meta _djs_tool_old_path: alter Seitenpfad eines umgezogenen Tools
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
    if ($path === "") {
        return "";
    }

    $map = get_option(DJS_TOOL_REDIRECTS_OPTION, []);
    if (is_array($map) && isset($map[$path])) {
        return (string) $map[$path];
    }

    $ids = get_posts([
        "post_type" => TOOL_POST_TYPE,
        "post_status" => "publish",
        "posts_per_page" => 1,
        "fields" => "ids",
        "no_found_rows" => true,
        "meta_key" => "_djs_tool_old_path",
        "meta_value" => $path,
    ]);
    return $ids ? (string) get_permalink($ids[0]) : "";
}

add_action("template_redirect", function (): void {
    if (!is_404()) {
        return;
    }
    $target = djs_tool_redirect_target(djs_tool_request_path());
    if ($target !== "") {
        // Ziele koennen auf einer anderen Seite des Netzwerks liegen, daher nicht wp_safe_redirect().
        wp_redirect(esc_url_raw($target), 301, "DJS-Wallstreet-Pro");
        exit;
    }
});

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
