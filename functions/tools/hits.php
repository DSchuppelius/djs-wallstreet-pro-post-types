<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : hits.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Aufrufe der Tools zaehlen - Grundlage fuer "Beliebt" (djs_tools_popular).
//
// Gezaehlt wird nur "ein Aufruf mehr fuer Tool X am Tag Y": keine IP-Adresse, kein Cookie, keine
// Kennung des Besuchers. Die Seite eines Tools meldet den Aufruf per JavaScript (sendBeacon) an
// die REST-Route - das zaehlt auch hinter einem Seiten-Cache und laesst die meisten Bots aussen
// vor. Ein Merker im sessionStorage des Browsers verhindert, dass Neuladen mehrfach zaehlt.
//
// Die Route ist offen (jeder Besucher meldet seinen Aufruf). Damit niemand ein Tool per Skript in
// "Beliebt" schiebt oder bei jeder Anfrage die Datenbank schreiben laesst, zaehlt sie je Netz und
// Tool hoechstens einmal je halbe Stunde (djs_tools_hits_throttled). Gemerkt wird dafuer nur ein
// Hash aus Netz, Seite und Tool mit dem geheimen Schluessel der Installation (wp_hash) - nicht
// umkehrbar, nach Ablauf der Sperre verworfen. Netz: die IPv4-Adresse, bei IPv6 das /64-Netz
// (ein Anschluss hat meist ein ganzes /64 und koennte sonst mit jeder Adresse neu zaehlen).
//
// Ablage wie beim Katalog nach dem Push-Prinzip: Jede Seite schreibt ihre Tageswerte in eine
// Netzwerk-Option, gelesen werden nur diese Optionen (kein switch_to_blog()). Mit einem
// dauerhaften Objekt-Cache (Redis, Memcached) laufen die Aufrufe zuerst dort auf und werden
// stuendlich per Cron in die Option uebertragen - so schreibt nicht jeder Seitenaufruf in die
// Datenbank. Ohne einen solchen Cache wird sofort geschrieben.

const DJS_TOOLS_HITS_PREFIX = "djs_tools_hits_";
const DJS_TOOLS_HITS_NETWORK_CACHE = "djs_tools_hits_network";
const DJS_TOOLS_HITS_GROUP = "djs_tool_hits";
const DJS_TOOLS_HITS_CRON = "djs_tools_hits_flush";
// Zeitfenster in Tagen: aeltere Tageswerte entfallen, damit nicht fuer immer die aeltesten Tools vorn liegen.
const DJS_TOOLS_HITS_DAYS = 30;
const DJS_TOOLS_HITS_THROTTLE_GROUP = "djs_tool_hits_throttle";

function djs_tools_hits_enabled(): bool {
    return (bool) apply_filters("djs_tools_hits_enabled", (bool) djs_tool_setting("tool_count_hits", true));
}

function djs_tools_hits_key(?int $blog_id = null): string {
    return DJS_TOOLS_HITS_PREFIX . ($blog_id ?? get_current_blog_id());
}

// Tag in der Zeitzone der Seite als Ymd; $back = Tage zurueck.
function djs_tools_hits_day(int $back = 0): string {
    return wp_date("Ymd", time() - $back * DAY_IN_SECONDS);
}

function djs_tools_hits_buffered(): bool {
    return (bool) wp_using_ext_object_cache();
}

function djs_tools_hits_buffer_key(string $day, int $post_id): string {
    return $day . ":" . $post_id;
}

/* -------------------------------------------------------------------------
 *  Schreiben
 * ---------------------------------------------------------------------- */

// Tageswerte der aktuellen Seite: [Ymd => [Post-ID => Aufrufe]], nur Tage im Zeitfenster.
function djs_tools_hits_days(?int $blog_id = null): array {
    $stored = get_site_option(djs_tools_hits_key($blog_id));
    $days = is_array($stored) && is_array($stored["days"] ?? null) ? $stored["days"] : [];
    $oldest = djs_tools_hits_day(DJS_TOOLS_HITS_DAYS - 1);
    return array_filter($days, static fn($counts, $day): bool => is_array($counts) && strcmp((string) $day, $oldest) >= 0, ARRAY_FILTER_USE_BOTH);
}

// Zaehlt $delta ([Ymd => [Post-ID => Aufrufe]]) zu den Tageswerten der aktuellen Seite.
function djs_tools_hits_store(array $delta): void {
    $days = djs_tools_hits_days();
    foreach ($delta as $day => $counts) {
        foreach ($counts as $post_id => $n) {
            if ((int) $n > 0) {
                $days[(string) $day][(int) $post_id] = (int) ($days[(string) $day][(int) $post_id] ?? 0) + (int) $n;
            }
        }
    }
    ksort($days);
    update_site_option(djs_tools_hits_key(), ["v" => 1, "days" => $days]);
}

function djs_tools_hits_record(int $post_id): void {
    $day = djs_tools_hits_day();
    if (djs_tools_hits_buffered()) {
        $key = djs_tools_hits_buffer_key($day, $post_id);
        // Der Zaehler lebt hoechstens drei Tage - geleert wird er vorher vom Cron.
        wp_cache_add($key, 0, DJS_TOOLS_HITS_GROUP, 3 * DAY_IN_SECONDS);
        if (wp_cache_incr($key, 1, DJS_TOOLS_HITS_GROUP) !== false) {
            return;
        }
    }
    djs_tools_hits_store([$day => [$post_id => 1]]);
}

// Netz einer IP-Adresse fuer die Drossel: IPv4 die Adresse selbst, IPv6 die ersten 64 Bit. Leer bei
// ungueltiger Adresse.
function djs_tools_hits_network(string $ip): string {
    $packed = @inet_pton(trim($ip));
    if ($packed === false) {
        return "";
    }
    return strlen($packed) === 16 ? bin2hex(substr($packed, 0, 8)) . "::/64" : inet_ntop($packed);
}

// Steht die Adresse fuer einen einzelnen Besucher? Private und reservierte Adressen (10/8, 172.16/12,
// 192.168/16, fc00::/7, 127/8, ::1, 169.254/16, fe80::/10) und ungueltige nicht: Die hat ein Proxy oder
// Cache vor der Seite, solange der Filter djs_tools_hits_client_ip nicht die weitergereichte Adresse
// liefert - dann teilen sich alle Besucher eine Adresse, und die Drossel wuerde jedes Tool nur einmal
// je Zeitfenster zaehlen.
function djs_tools_hits_is_client_address(string $ip): bool {
    return filter_var(trim($ip), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

// true: Dieses Netz hat das Tool im Zeitfenster schon gezaehlt - nicht noch einmal. Sonst wird die
// Sperre gesetzt und false geliefert. Zeitfenster in Sekunden: Filter djs_tools_hits_throttle
// (Vorgabe 30 Minuten, 0 = keine Drossel). Nur fuer Besucheradressen (djs_tools_hits_is_client_address).
function djs_tools_hits_throttled(int $post_id, string $ip): bool {
    $window = (int) apply_filters("djs_tools_hits_throttle", 30 * MINUTE_IN_SECONDS, $post_id);
    if ($window <= 0 || !djs_tools_hits_is_client_address($ip)) {
        return false;
    }
    $key = "djs_tool_hit_" . substr(wp_hash(djs_tools_hits_network($ip) . "|" . get_current_blog_id() . "|" . $post_id, "nonce"), 0, 24);
    if (djs_tools_hits_buffered()) {
        // Objekt-Cache: wp_cache_add setzt nur, wenn der Schluessel fehlt - in einem Schritt.
        return !wp_cache_add($key, 1, DJS_TOOLS_HITS_THROTTLE_GROUP, $window);
    }
    if (get_transient($key) !== false) {
        return true;
    }
    set_transient($key, 1, $window);
    return false;
}

// Was seit dem letzten Lauf im Objekt-Cache aufgelaufen ist: [Ymd => [Post-ID => Aufrufe]].
// Heute und gestern - Aufrufe kurz vor Mitternacht kommen erst am Folgetag an die Reihe.
function djs_tools_hits_pending(): array {
    if (!djs_tools_hits_buffered()) {
        return [];
    }
    $pending = [];
    $ids = array_map("intval", array_column(djs_tools_site_index(), "id"));
    foreach ([djs_tools_hits_day(), djs_tools_hits_day(1)] as $day) {
        $keys = [];
        foreach ($ids as $id) {
            $keys[djs_tools_hits_buffer_key($day, $id)] = $id;
        }
        if (!$keys) {
            continue;
        }
        foreach (wp_cache_get_multiple(array_keys($keys), DJS_TOOLS_HITS_GROUP, true) as $key => $n) {
            if ((int) $n > 0) {
                $pending[$day][$keys[$key]] = (int) $n;
            }
        }
    }
    return $pending;
}

// Cron: Zaehler aus dem Objekt-Cache in die Option uebertragen. Abgezogen wird genau der
// gelesene Wert - was waehrenddessen dazukommt, bleibt fuer den naechsten Lauf stehen.
function djs_tools_hits_flush(): void {
    $pending = djs_tools_hits_pending();
    if (!$pending) {
        return;
    }
    foreach ($pending as $day => $counts) {
        foreach ($counts as $post_id => $n) {
            wp_cache_decr(djs_tools_hits_buffer_key((string) $day, (int) $post_id), $n, DJS_TOOLS_HITS_GROUP);
        }
    }
    djs_tools_hits_store($pending);
}
add_action(DJS_TOOLS_HITS_CRON, "djs_tools_hits_flush");

// Jede Seite des Netzwerks hat ihren eigenen Cron - der Termin entsteht beim ersten Aufruf der Seite.
add_action("init", function (): void {
    $wanted = djs_tools_hits_enabled() && djs_tools_hits_buffered();
    $next = wp_next_scheduled(DJS_TOOLS_HITS_CRON);
    if ($wanted && !$next) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, "hourly", DJS_TOOLS_HITS_CRON);
    } elseif (!$wanted && $next) {
        // Abgeschaltet: was noch aufgelaufen ist, uebernehmen und den Termin entfernen.
        djs_tools_hits_flush();
        wp_clear_scheduled_hook(DJS_TOOLS_HITS_CRON);
    }
}, 20);

/* -------------------------------------------------------------------------
 *  Aufruf melden: REST-Route und Skript auf der Seite eines Tools
 * ---------------------------------------------------------------------- */

function djs_tools_hits_route(int $post_id): string {
    return rest_url("djs/v1/tools/" . $post_id . "/hit");
}

add_action("rest_api_init", function (): void {
    register_rest_route("djs/v1", "/tools/(?P<id>\\d+)/hit", [
        "methods" => "POST",
        "permission_callback" => "__return_true",
        "args" => ["id" => ["sanitize_callback" => "absint"]],
        "callback" => function (WP_REST_Request $request) {
            $post = get_post((int) $request["id"]);
            if (!$post instanceof WP_Post || $post->post_type !== TOOL_POST_TYPE || $post->post_status !== "publish") {
                return new WP_Error("djs_tool_not_found", __("Tool not found.", DJS_POSTTYPE_PLUGIN), ["status" => 404]);
            }
            $agent = (string) wp_unslash($_SERVER["HTTP_USER_AGENT"] ?? "");
            $bot = $agent === "" || preg_match("/bot|crawl|spider|slurp|headless|preview|monitor|curl|wget|python|scrapy/i", $agent);
            // Eintraege mit externer Adresse haben keine eigene Seite, die jemand aufrufen koennte.
            $external = (string) get_post_meta($post->ID, "_djs_tool_external_url", true) !== "";
            // Hinter einem Proxy, der REMOTE_ADDR nicht auf die Adresse des Besuchers setzt, liefert der
            // Filter sie - sonst teilen sich alle Besucher eine Sperre (wie djs_stats_client_ip).
            $ip = (string) apply_filters("djs_tools_hits_client_ip", (string) wp_unslash($_SERVER["REMOTE_ADDR"] ?? ""));
            if (djs_tools_hits_enabled() && !$bot && !$external && !djs_tools_hits_throttled((int) $post->ID, $ip)) {
                djs_tools_hits_record((int) $post->ID);
            }
            $response = new WP_REST_Response(null, 204);
            $response->header("Cache-Control", "no-store");
            return $response;
        },
    ]);
});

// Bearbeiter zaehlen nicht mit (ihre Seiten kommen nie aus dem Seiten-Cache), Vorschauen auch nicht.
function djs_tools_hits_print_script(): void {
    if (!is_singular(TOOL_POST_TYPE) || is_preview() || !djs_tools_hits_enabled() || current_user_can("edit_posts")) {
        return;
    }
    $post_id = (int) get_queried_object_id();
    if ($post_id <= 0 || get_post_status($post_id) !== "publish") {
        return;
    }
    // Erst zaehlen, wenn die Seite wirklich zu sehen ist (kein Vorabladen im Hintergrund).
    $script = sprintf(
        '(function(){var u=%s,k=%s,d=document;if(navigator.webdriver)return;try{if(sessionStorage.getItem(k))return}catch(e){}'
        . 'function hit(){try{sessionStorage.setItem(k,"1")}catch(e){}'
        . 'if(navigator.sendBeacon){navigator.sendBeacon(u)}else if(window.fetch){fetch(u,{method:"POST",keepalive:true,credentials:"omit"})}}'
        . 'if(d.visibilityState==="visible"){hit()}else{d.addEventListener("visibilitychange",function seen(){'
        . 'if(d.visibilityState==="visible"){d.removeEventListener("visibilitychange",seen);hit()}})}})();',
        wp_json_encode(djs_tools_hits_route($post_id)),
        wp_json_encode("djs-tool-hit-" . $post_id)
    );
    wp_print_inline_script_tag($script, ["id" => "djs-tool-hit"]);
}
add_action("wp_footer", "djs_tools_hits_print_script", 30);

/* -------------------------------------------------------------------------
 *  Lesen
 * ---------------------------------------------------------------------- */

// Aufrufe je Tool der aktuellen bzw. der genannten Seite im Zeitfenster: [Post-ID => Aufrufe].
function djs_tools_hits_site_totals(?int $blog_id = null): array {
    $totals = [];
    foreach (djs_tools_hits_days($blog_id) as $counts) {
        foreach ($counts as $post_id => $n) {
            $totals[(int) $post_id] = ($totals[(int) $post_id] ?? 0) + (int) $n;
        }
    }
    return $totals;
}

// Aufrufe je Adresse ([djs_tools_url_key => Aufrufe]) - im Netzwerk ueber alle Seiten. Der
// Schluessel ist die Adresse, nicht die Post-ID: Pflegt eine Seite fuer das Tool einer anderen
// einen Verweis-Eintrag, gelten fuer ihn die Aufrufe des Tools selbst.
function djs_tools_hits_map(): array {
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    $collect = static function (array $map, ?int $blog_id): array {
        $totals = djs_tools_hits_site_totals($blog_id);
        if (!$totals) {
            return $map;
        }
        $index = get_site_option(djs_tools_index_key($blog_id));
        foreach (is_array($index) && is_array($index["tools"] ?? null) ? $index["tools"] : [] as $tool) {
            $n = (int) ($totals[(int) $tool["id"]] ?? 0);
            if ($n > 0) {
                $key = djs_tools_url_key((string) $tool["url"]);
                $map[$key] = ($map[$key] ?? 0) + $n;
            }
        }
        return $map;
    };
    if (!is_multisite()) {
        return $map = $collect([], null);
    }
    $cached = get_site_transient(DJS_TOOLS_HITS_NETWORK_CACHE);
    if (is_array($cached)) {
        return $map = $cached;
    }
    $map = [];
    foreach (get_sites(["fields" => "ids", "number" => 500, "deleted" => 0, "archived" => 0, "spam" => 0]) as $site_id) {
        $map = $collect($map, (int) $site_id);
    }
    set_site_transient(DJS_TOOLS_HITS_NETWORK_CACHE, $map, HOUR_IN_SECONDS);
    return $map;
}

// Aufrufe eines Katalog-Eintrags im Zeitfenster - gezaehlt je Tool, gleich in welcher Sprache.
function djs_tools_hits_of(array $tool): int {
    return (int) (djs_tools_hits_map()[djs_tools_url_key((string) ($tool["main_url"] ?? $tool["url"] ?? ""))] ?? 0);
}

// Die meistaufgerufenen Tools des Katalogs dieser Seite, haeufigste zuerst. Jeder Eintrag ist
// ein Katalog-Eintrag mit dem zusaetzlichen Feld "hits".
// $args: kind   Rechner oder Tabellen (leer: beide)
//        area   Slug eines obersten Bereichs (leer: alle)
//        limit  Hoechstzahl (Vorgabe 6)
//        min    Aufrufe, die ein Tool mindestens haben muss (Vorgabe 3) - haelt Zufallstreffer fern
//        scope  "own" oder "network" (leer: Einstellung der Seite)
function djs_tools_popular(array $args = []): array {
    if (!djs_tools_hits_enabled()) {
        return [];
    }
    $kind = (string) ($args["kind"] ?? "");
    $area = (string) ($args["area"] ?? "");
    $limit = max(1, (int) ($args["limit"] ?? 6));
    $min = max(1, (int) ($args["min"] ?? apply_filters("djs_tools_popular_min_hits", 3)));

    $popular = [];
    foreach (djs_tools_of_kind(djs_tools_catalog((string) ($args["scope"] ?? "")), $kind) as $tool) {
        if ($area !== "" && (string) ($tool["area"]["slug"] ?? DJS_TOOLS_NO_AREA) !== $area) {
            continue;
        }
        $hits = djs_tools_hits_of($tool);
        if ($hits >= $min) {
            $popular[] = $tool + ["hits" => $hits];
        }
    }
    usort($popular, static fn(array $a, array $b): int => [$b["hits"], mb_strtolower($a["title"])] <=> [$a["hits"], mb_strtolower($b["title"])]);
    return array_slice($popular, 0, $limit);
}

/* -------------------------------------------------------------------------
 *  Verwaltung: Spalte "Aufrufe" in der Liste der Tools
 * ---------------------------------------------------------------------- */

add_filter("manage_" . TOOL_POST_TYPE . "_posts_columns", function (array $columns): array {
    if (!djs_tools_hits_enabled()) {
        return $columns;
    }
    $out = [];
    foreach ($columns as $key => $label) {
        if ($key === "date") {
            $out["djs_tool_hits"] = sprintf(
                '<span title="%s">%s</span>',
                /* translators: %d: number of days */
                esc_attr(sprintf(__("Views in the last %d days", DJS_POSTTYPE_PLUGIN), DJS_TOOLS_HITS_DAYS)),
                esc_html__("Views", DJS_POSTTYPE_PLUGIN)
            );
        }
        $out[$key] = $label;
    }
    return $out;
}, 20);

add_action("manage_" . TOOL_POST_TYPE . "_posts_custom_column", function (string $column, int $post_id): void {
    if ($column !== "djs_tool_hits") {
        return;
    }
    static $totals = null;
    if ($totals === null) {
        // einschliesslich dessen, was noch im Objekt-Cache auf den naechsten Cron-Lauf wartet
        $totals = djs_tools_hits_site_totals();
        foreach (djs_tools_hits_pending() as $counts) {
            foreach ($counts as $id => $n) {
                $totals[$id] = ($totals[$id] ?? 0) + $n;
            }
        }
    }
    if ((string) get_post_meta($post_id, "_djs_tool_external_url", true) !== "") {
        echo "&mdash;";
        return;
    }
    echo esc_html(number_format_i18n((int) ($totals[$post_id] ?? 0)));
}, 10, 2);
