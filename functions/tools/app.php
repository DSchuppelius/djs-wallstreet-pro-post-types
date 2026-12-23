<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : app.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Web-App der Website (Anleitung: docs/APP.md): Besucher koennen die Website wie eine App
// installieren - sie startet ohne Browserleiste in der Toolbox - und Seiten fuer unterwegs ohne
// Netz speichern. Die Adressen, alle an der Startadresse der Website:
//   ?djs_app=manifest  Manifest in der Sprache der Adresse (Name, Start, Symbole, Farben)
//   ?djs_app=sw        Service Worker - immer an der Wurzel, damit er fuer alle Sprachen im Verzeichnis gilt
//   ?djs_app=offline   Ersatzseite, wenn eine Seite ohne Netz noch nicht gespeichert ist
//   ?djs_app=icon      Symbol aus den Einstellungen (Toolbox > Einstellungen > Web-App)
//   ?djs_app=launch    Startbild fuer den Ladebildschirm auf iPhone und iPad
// Der Service Worker startet erst, wenn jemand die App installiert oder "Offline speichern"
// einschaltet (assets/js/djs-app.js, die Knoepfe baut das Theme). Vorher legt die Website nichts
// auf dem Geraet ab. Abschalten: Toolbox > Einstellungen > Web-App.

require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "tools/class-tool-app.php";

// Kann der Browser die App (Service Worker, sicherer Kontext, Cache, Nachrichtenkanal)? Dieselbe
// Bedingung wie "supported" in djs-app.js (tests/djs-app.test.js gleicht beide ab). Sie laeuft schon im
// <head>, vor dem ersten Bild, und setzt die Klasse djs-app-capable an <html>: Das Theme zeigt die
// Knoepfe der App damit gleich. Zeigte erst das Skript sie, rueckte der Inhalt darunter nach.
const DJS_APP_CAPABLE_JS = '"serviceWorker" in navigator && window.isSecureContext && window.caches && window.MessageChannel';

/** Bietet sich die Website als App an? Toolbox > Einstellungen > Web-App, Filter djs_app_enabled. */
function djs_app_enabled(): bool {
    return (bool) apply_filters("djs_app_enabled", !djs_tool_setting("tool_app_off", false));
}

/**
 * Wurzel der Website (absolut, mit Schraegstrich): Wirkungsbereich von App und Service Worker.
 * home_url() ohne Pfad - ein Plugin fuer Mehrsprachigkeit setzt dort keine Sprache ein; eine
 * Sprach-Subdomain ist ohnehin eine eigene Herkunft mit eigenem Service Worker.
 */
function djs_app_root(): string {
    return DJS_Tool_App::directory((string) apply_filters("djs_app_root", home_url()));
}

/** Startadresse der aufgerufenen Sprache (absolut, mit Schraegstrich). Ein Plugin fuer Mehrsprachigkeit setzt sie ueber den Filter. */
function djs_app_base(): string {
    $base = DJS_Tool_App::directory((string) apply_filters("djs_app_language_base", djs_app_root()));
    return DJS_Tool_App::within($base, djs_app_root()) ? $base : djs_app_root();
}

/** Adresse von Manifest, Service Worker oder Ersatzseite. */
function djs_app_url(string $what): string {
    return ($what === "sw" ? djs_app_root() : djs_app_base()) . "?" . DJS_Tool_App::QUERY . "=" . $what;
}

/** Erste Seite der App: die Toolbox, sofern sie Tools zeigt - sonst die Startseite der Sprache. */
function djs_app_start(): string {
    $url = djs_tools_catalog() ? djs_tool_archive_url() : djs_app_base();
    return (string) apply_filters("djs_app_start", $url);
}

/**
 * Angaben, aus denen das Manifest entsteht (DJS_Tool_App::manifest). Das Theme setzt die Farben
 * ueber den Filter djs_app_site (theme_color, background_color); eigene Farben aus Toolbox >
 * Einstellungen > Web-App gehen vor.
 */
function djs_app_site(): array {
    static $site = null;
    if ($site !== null) {
        return $site;
    }
    $site = djs_app_site_defaults();
    foreach (djs_app_color_settings() as $key => $setting) {
        $color = DJS_Tool_App::color((string) djs_tool_setting($setting, ""));
        if ($color !== "") {
            $site[$key] = $color;
        }
    }
    return $site;
}

/** Farben, die die Einstellungen der Web-App ersetzen koennen: Angabe im Manifest => Einstellung */
function djs_app_color_settings(): array {
    return ["theme_color" => "tool_app_theme_color", "background_color" => "tool_app_background_color"];
}

/** Angaben ohne die eigenen Farben der Einstellungen - mit dem, was Plugin und Theme vorgeben. */
function djs_app_site_defaults(): array {
    static $site = null;
    if ($site !== null) {
        return $site;
    }
    $title = (string) djs_tool_setting("tool_archive_title", __("Toolbox", DJS_POSTTYPE_PLUGIN));
    $blog = trim(wp_strip_all_tags((string) get_bloginfo("name")));
    $name = trim((string) djs_tool_setting("tool_app_name", ""));
    $short = trim((string) djs_tool_setting("tool_app_short_name", ""));
    $site = (array) apply_filters("djs_app_site", [
        "root" => djs_app_root(),
        "base" => djs_app_base(),
        "name" => $name !== "" ? $name : ($blog !== "" ? $title . " – " . $blog : $title),
        "short_name" => $short !== "" ? $short : $title,
        "description" => (string) get_bloginfo("description"),
        "lang" => (string) get_bloginfo("language"),
        "dir" => is_rtl() ? "rtl" : "ltr",
        "theme_color" => "",
        "background_color" => "",
    ]);
    return $site;
}

/**
 * Symbole der App: die aus dem Bild der Einstellungen gebauten (Toolbox > Einstellungen > Web-App),
 * sonst das Website-Icon (Customizer > Website-Informationen), sonst die des Plugins.
 */
function djs_app_icons(): array {
    $icons = [];
    $set = djs_app_icon_set();
    if ($set) {
        foreach (DJS_Tool_App::ICONS as $name => $size) {
            if (strpos($name, "apple-") !== 0) {
                $icons[] = [djs_app_icon_url($name, $set["version"]), $size . "x" . $size, "image/png", strpos($name, "maskable-") === 0 ? "maskable" : "any"];
            }
        }
    } elseif (has_site_icon()) {
        $icons = DJS_Tool_App::site_icons([192 => get_site_icon_url(192), 512 => get_site_icon_url(512)]);
    }
    if (!$icons) {
        $base = DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "images/app/";
        $icons = [
            [$base . "icon-192.png", "192x192", "image/png", "any"],
            [$base . "icon-512.png", "512x512", "image/png", "any"],
            [$base . "icon-maskable-512.png", "512x512", "image/png", "maskable"],
        ];
    }
    return (array) apply_filters("djs_app_icons", $icons);
}

// ---------- Symbol aus den Einstellungen ----------

// Die Symbole baut die Einstellungsseite im Browser aus dem gewaehlten Bild (assets/js/admin/app-icon.js):
// Der kann jedes Bild der Mediathek zeichnen, auch ein SVG, das auf dem Server nicht jede Bildbibliothek kann.
// Ausgeliefert werden sie ueber ?djs_app=icon - nicht als Datei in uploads, wo ein Plugin fuer WebP sie sonst
// umwandeln koennte. Gespeichert in zwei Optionen: die Angaben (Fassung, Quelle, Signatur), die jede Seite fuer
// ihren Kopf braucht, klein und mit den anderen geladen - die Bilder getrennt, geladen nur fuer ?djs_app=icon.
const DJS_APP_ICON_OPTION = "djs_app_icons";
const DJS_APP_ICON_FILES_OPTION = "djs_app_icon_files";

/**
 * Der gespeicherte Satz Symbole, solange in den Einstellungen ein Bild gewaehlt ist:
 * ["version" => Kennung, "source" => ID des Bilds, "signature" => woraus er entstand], sonst null.
 * Ohne eigenen Zwischenspeicher: WordPress haelt jede gelesene Option ohnehin fuer die Anfrage fest.
 */
function djs_app_icon_set(): ?array {
    if ((int) djs_tool_setting("tool_app_icon", 0) <= 0) {
        return null;
    }
    $stored = get_option(DJS_APP_ICON_OPTION, []);
    return is_array($stored) && is_string($stored["version"] ?? null) && $stored["version"] !== "" ? $stored : null;
}

/**
 * Ein Symbol des Satzes als PNG, oder null. Die Bilder stehen in eigener Option; 1.37.0 legte sie noch zu den
 * Angaben ("files") - solche Saetze gelten weiter, bis die Einstellungen das naechste Mal speichern.
 */
function djs_app_icon_png(string $name): ?string {
    $set = djs_app_icon_set();
    if (!$set || !isset(DJS_Tool_App::ICONS[$name])) {
        return null;
    }
    $files = is_array($set["files"] ?? null) ? $set["files"] : get_option(DJS_APP_ICON_FILES_OPTION, []);
    $png = is_array($files) && is_string($files[$name] ?? null) ? base64_decode($files[$name], true) : false;
    return is_string($png) && $png !== "" ? $png : null;
}

/** Adresse eines Symbols aus dem Satz, an der Wurzel der Website (gilt fuer alle Sprachen). */
function djs_app_icon_url(string $name, string $version): string {
    return djs_app_root() . "?" . DJS_Tool_App::QUERY . "=icon&icon=" . rawurlencode($name) . "&v=" . rawurlencode($version);
}

/**
 * Symbole, die das Formular der Einstellungen als Dateien hochgeladen hat (assets/js/admin/app-icon.js):
 * Name => PNG, null wenn keine kamen. Dateien statt Text im Formular: kleiner, und eine Web Application
 * Firewall begrenzt Formulartext oft auf 128 KB, Dateien nicht (wie beim Hochladen in die Mediathek).
 */
function djs_app_icon_uploads(): ?array {
    return DJS_Tool_App::icon_uploads($_FILES["djs_app_icon"] ?? null, static function (string $tmp): ?string {
        if (!is_uploaded_file($tmp)) {
            return null;
        }
        $content = file_get_contents($tmp);
        return $content === false ? null : $content;
    });
}

/**
 * Speichert die Symbole, die die Einstellungsseite gebaut hat. $source: gewaehltes Bild (0 = keins, dann
 * faellt der Satz weg), $posted: Name => PNG (djs_app_icon_uploads, null = nichts hochgeladen), $signature:
 * woraus sie entstanden sind (Bild, Farbe, Groesse - bleibt er gleich, baut die Seite beim naechsten Speichern
 * nichts neu). Ergebnis: true gespeichert, false unbrauchbar gesendet (der bisherige Satz bleibt), null nichts
 * gesendet.
 */
function djs_app_icon_save(int $source, $posted, string $signature = ""): ?bool {
    if ($source <= 0) {
        delete_option(DJS_APP_ICON_OPTION);
        delete_option(DJS_APP_ICON_FILES_OPTION);
        return null;
    }
    if (!is_array($posted)) {
        return null;
    }
    $set = DJS_Tool_App::icon_set($posted);
    if ($set === null) {
        return false;
    }
    // Zuerst die Bilder: Die Angaben nennen nie eine Fassung, deren Bilder noch fehlen
    update_option(DJS_APP_ICON_FILES_OPTION, array_map("base64_encode", $set), false);
    update_option(DJS_APP_ICON_OPTION, [
        "version" => DJS_Tool_App::icon_version($set),
        "source" => $source,
        "signature" => DJS_Tool_App::icon_signature($signature),
    ], true);
    return true;
}

// ---------- Ladebildschirm ----------

// Android baut seinen Ladebildschirm selbst: das Symbol der App (maskable) auf dem Hintergrund beim Start, ein
// eigenes Logo sieht es nicht vor. iPhone und iPad zeigen nur ein Startbild, das genau so gross ist wie der
// Bildschirm (DJS_Tool_App::launch_images). Das Logo dafuer zeichnet die Einstellungsseite im Browser - auch aus
// einem SVG - und laedt es hoch (assets/js/admin/app-icon.js). Die Startbilder setzt der Server bei Abruf mit GD
// zusammen (?djs_app=launch): Gespeichert wird nur das Logo, nicht ein Bild je Bildschirm - wie bei den Symbolen
// die Angaben fuer den Kopf jeder Seite getrennt vom Bild.
const DJS_APP_LAUNCH_OPTION = "djs_app_launch";
const DJS_APP_LAUNCH_FILE_OPTION = "djs_app_launch_file";

/** Startbilder: [["size" => "1290x2796", "width", "height", "media"], ...]. Der Filter djs_app_launch_screens aendert die Bildschirme. */
function djs_app_launch_images(): array {
    static $images = null;
    if ($images === null) {
        $images = DJS_Tool_App::launch_images(DJS_Tool_App::launch_screens((array) apply_filters("djs_app_launch_screens", DJS_Tool_App::launch_screens())));
    }
    return $images;
}

/**
 * Bild, aus dem das Logo entsteht (ID der Mediathek, 0 = keins): das eigene des Ladebildschirms, sonst das Symbol
 * der App, sonst das Website-Icon. $launch und $icon: die Einstellungen, ohne Angabe die gespeicherten.
 */
function djs_app_launch_source(?int $launch = null, ?int $icon = null): int {
    $launch = $launch ?? (int) djs_tool_setting("tool_app_launch", 0);
    $icon = $icon ?? (int) djs_tool_setting("tool_app_icon", 0);
    return $launch > 0 ? $launch : ($icon > 0 ? $icon : max(0, (int) get_option("site_icon", 0)));
}

/** Das gespeicherte Logo, solange es ein Bild dafuer gibt: ["version", "source", "signature"], sonst null. */
function djs_app_launch_logo(): ?array {
    $stored = get_option(DJS_APP_LAUNCH_OPTION, []);
    $valid = is_array($stored) && is_string($stored["version"] ?? null) && $stored["version"] !== "";
    return $valid && djs_app_launch_source() > 0 ? $stored : null;
}

/** Das Logo als PNG, leer ohne Logo. */
function djs_app_launch_png(): string {
    if (!djs_app_launch_logo()) {
        return "";
    }
    $png = base64_decode((string) get_option(DJS_APP_LAUNCH_FILE_OPTION, ""), true);
    return is_string($png) ? $png : "";
}

/** Hintergrund der Startbilder: der Hintergrund beim Start (Einstellung, Theme), sonst Weiss - wie auf Android. */
function djs_app_launch_background(): string {
    return DJS_Tool_App::color((string) (djs_app_site()["background_color"] ?? "")) ?: "#ffffff";
}

/** Anteil des Logos an der kuerzeren Seite des Bildschirms (Toolbox > Einstellungen > Ladebildschirm). */
function djs_app_launch_share(): float {
    return DJS_Tool_App::launch_share((string) djs_tool_setting("tool_app_launch_size", ""));
}

/** Kennung der Startbilder aus Logo, Hintergrund und Groesse. */
function djs_app_launch_version(): string {
    $logo = djs_app_launch_logo();
    return DJS_Tool_App::launch_version($logo ? (string) $logo["version"] : "", djs_app_launch_background(), djs_app_launch_share());
}

/** Adresse eines Startbilds, an der Wurzel der Website (gilt fuer alle Sprachen). */
function djs_app_launch_url(string $size, string $version): string {
    return djs_app_root() . "?" . DJS_Tool_App::QUERY . "=launch&size=" . rawurlencode($size) . "&v=" . rawurlencode($version);
}

/** Logo, das das Formular der Einstellungen als Datei hochgeladen hat: null nichts gesendet, "" nicht durchgekommen. */
function djs_app_launch_upload(): ?string {
    return DJS_Tool_App::launch_upload($_FILES["djs_app_launch"] ?? null, static function (string $tmp): ?string {
        if (!is_uploaded_file($tmp)) {
            return null;
        }
        $content = file_get_contents($tmp);
        return $content === false ? null : $content;
    });
}

/**
 * Speichert das Logo, das die Einstellungsseite gebaut hat. $source: Bild, aus dem es entsteht (djs_app_launch_source,
 * 0 = keins, dann faellt das Logo weg), $posted: PNG (djs_app_launch_upload), $signature: woraus es entstand. Ergebnis
 * wie djs_app_icon_save: true gespeichert, false unbrauchbar gesendet (das bisherige bleibt), null nichts gesendet.
 */
function djs_app_launch_save(int $source, ?string $posted, string $signature = ""): ?bool {
    if ($source <= 0) {
        delete_option(DJS_APP_LAUNCH_OPTION);
        delete_option(DJS_APP_LAUNCH_FILE_OPTION);
        return null;
    }
    if ($posted === null) {
        return null;
    }
    $png = DJS_Tool_App::launch_logo($posted);
    if ($png === null) {
        return false;
    }
    update_option(DJS_APP_LAUNCH_FILE_OPTION, base64_encode($png), false);
    update_option(DJS_APP_LAUNCH_OPTION, [
        "version" => substr(md5($png), 0, 12),
        "source" => $source,
        "signature" => DJS_Tool_App::icon_signature($signature),
    ], true);
    return true;
}

function djs_app_manifest(): array {
    $site = djs_app_site();
    $site["start"] = djs_app_start();
    $site["icons"] = djs_app_icons();
    // Schnellzugriffe (langes Druecken auf das Symbol): Toolbox und Databox, soweit es sie gibt
    $site["shortcuts"] = [];
    $catalog = djs_tools_catalog();
    foreach ([DJS_TOOL_KIND_TOOL => ["tool_archive_title", __("Toolbox", DJS_POSTTYPE_PLUGIN)], DJS_TOOL_KIND_DATA => ["tool_data_title", __("Databox", DJS_POSTTYPE_PLUGIN)]] as $kind => [$key, $fallback]) {
        if (djs_tools_of_kind($catalog, $kind)) {
            $site["shortcuts"][] = [(string) djs_tool_setting($key, $fallback), djs_tool_archive_url($kind)];
        }
    }
    return (array) apply_filters("djs_app_manifest", DJS_Tool_App::manifest($site), $site);
}

/**
 * Einstellungen des Service Workers (assets/js/djs-app-sw.js). Abgeschaltet nur "enabled" => false:
 * Der Service Worker loescht dann seine Speicher und meldet sich ab.
 */
function djs_app_worker_config(): array {
    $file = DJS_POSTTYPE_PLUGIN_ASSETS_PATH . "js/djs-app-sw.js";
    $config = ["enabled" => djs_app_enabled(), "version" => is_readable($file) ? (string) filemtime($file) : "0"];
    if (!$config["enabled"]) {
        return $config;
    }
    // Daten, die ohne Netz aus dem Speicher kommen duerfen (REST-Routen, z. B. der Katalog der Suche)
    $prefix = "/" . trim(rest_get_url_prefix(), "/") . "/";
    $data = [];
    foreach ((array) apply_filters("djs_app_data", []) as $route) {
        $route = trim((string) $route, "/");
        if ($route !== "") {
            $data[] = ["path" => $prefix . $route, "route" => "/" . $route];
        }
    }
    return (array) apply_filters("djs_app_worker", $config + [
        "offline" => djs_app_url("offline"),
        "data" => $data,
        // Besuchte Seiten und Dateien: die aeltesten fallen heraus. Gemerkte Seiten bleiben.
        "limits" => ["pages" => 60, "assets" => 400],
        // So lange wartet eine Seite auf das Netz, bevor die gespeicherte Fassung kommt (Millisekunden)
        "timeout" => 4000,
        // Gemerkte Seiten aelter als das holt der Service Worker neu (Sekunden)
        "refresh" => DAY_IN_SECONDS,
        "strings" => [
            "title" => __("You are offline", DJS_POSTTYPE_PLUGIN),
            "text" => __("This page has not been saved on this device yet. It will be available again as soon as there is a network.", DJS_POSTTYPE_PLUGIN),
        ],
    ]);
}

// ---------- Die drei Adressen ----------

// Frueh beantworten: nach "init" (Inhaltstypen, Sprache, Einstellungen), aber vor der Abfrage der Seite
// und vor jeder Weiterleitung (template_redirect) - auch der eines Plugins fuer Mehrsprachigkeit.
add_action("wp_loaded", function (): void {
    if (!isset($_GET[DJS_Tool_App::QUERY]) || is_admin() || wp_doing_ajax() || wp_doing_cron()) {
        return;
    }
    $what = sanitize_key(wp_unslash((string) $_GET[DJS_Tool_App::QUERY]));
    if (!in_array($what, ["manifest", "sw", "offline", "icon", "launch"], true)) {
        return;
    }
    // Nur an der Startadresse - unter jeder anderen Adresse bleibt der Parameter ohne Wirkung
    $path = (string) wp_parse_url((string) ($_SERVER["REQUEST_URI"] ?? "/"), PHP_URL_PATH);
    if (rtrim($path, "/") !== rtrim((string) wp_parse_url(home_url(), PHP_URL_PATH), "/")) {
        return;
    }
    if (!defined("DONOTCACHEPAGE")) {
        define("DONOTCACHEPAGE", true);
    }
    header("X-Robots-Tag: noindex");
    header("X-Content-Type-Options: nosniff");

    if ($what === "sw") {
        $file = DJS_POSTTYPE_PLUGIN_ASSETS_PATH . "js/djs-app-sw.js";
        header("Content-Type: application/javascript; charset=utf-8");
        // Der Browser prueft ihn bei jedem Seitenaufruf der App auf Neues - hoechstens stuendlich (updateViaCache "all")
        header("Cache-Control: private, max-age=3600");
        echo DJS_Tool_App::service_worker(djs_app_worker_config(), is_readable($file) ? (string) file_get_contents($file) : "");
        exit;
    }
    if (!djs_app_enabled()) {
        status_header(404);
        header("Content-Type: text/plain; charset=utf-8");
        echo "Not found";
        exit;
    }
    if ($what === "manifest") {
        header("Content-Type: application/manifest+json; charset=utf-8");
        header("Cache-Control: public, max-age=86400");
        echo wp_json_encode(djs_app_manifest(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    if ($what === "icon") {
        $set = djs_app_icon_set();
        $name = isset($_GET["icon"]) && is_string($_GET["icon"]) ? sanitize_key(wp_unslash($_GET["icon"])) : "";
        $png = djs_app_icon_png($name);
        if ($set === null || $png === null) {
            status_header(404);
            header("Content-Type: text/plain; charset=utf-8");
            echo "Not found";
            exit;
        }
        $current = isset($_GET["v"]) && is_string($_GET["v"]) && $_GET["v"] === $set["version"];
        header("Content-Type: image/png");
        // Die Adresse traegt die Kennung des Satzes: Neue Symbole kommen unter neuer Adresse
        header("Cache-Control: " . ($current ? "public, max-age=31536000, immutable" : "public, max-age=300"));
        header("Content-Length: " . strlen($png));
        echo $png;
        exit;
    }
    if ($what === "launch") {
        $size = isset($_GET["size"]) && is_string($_GET["size"]) ? wp_unslash($_GET["size"]) : "";
        $image = DJS_Tool_App::launch_image($size, djs_app_launch_images());
        $png = null;
        if ($image && DJS_Tool_App::launch_supported()) {
            // Das groesste Startbild (iPad Pro 13") hat 5,7 Millionen Pixel - Speicher wie beim Bearbeiten eines Bilds
            wp_raise_memory_limit("image");
            $png = DJS_Tool_App::launch_png($image["width"], $image["height"], djs_app_launch_background(), djs_app_launch_png(), djs_app_launch_share());
        }
        if (!is_string($png)) {
            status_header(404);
            header("Content-Type: text/plain; charset=utf-8");
            echo "Not found";
            exit;
        }
        $current = isset($_GET["v"]) && is_string($_GET["v"]) && $_GET["v"] === djs_app_launch_version();
        header("Content-Type: image/png");
        header("Cache-Control: " . ($current ? "public, max-age=31536000, immutable" : "public, max-age=300"));
        header("Content-Length: " . strlen($png));
        echo $png;
        exit;
    }
    header("Content-Type: text/html; charset=utf-8");
    header("Cache-Control: no-cache");
    djs_app_offline_page();
    exit;
}, 20);

/**
 * Ersatzseite ohne Netz: steht fuer sich allein (Stile und Skript im Dokument), weil ohne Netz
 * nichts nachgeladen werden kann. Die Liste der gespeicherten Seiten fragt das Skript beim
 * Service Worker ab.
 */
function djs_app_offline_page(): void {
    $site = djs_app_site();
    $background = DJS_Tool_App::color((string) ($site["background_color"] ?? "")) ?: "#ffffff";
    $accent = DJS_Tool_App::color((string) ($site["theme_color"] ?? "")) ?: "#1e73be";
    $dark = djs_app_is_dark($background);
    $blog = trim(wp_strip_all_tags((string) get_bloginfo("name")));
    $title = __("You are offline", DJS_POSTTYPE_PLUGIN);
    $labels = [
        "none" => __("No pages saved on this device yet.", DJS_POSTTYPE_PLUGIN),
        "pinned" => __("Remembered", DJS_POSTTYPE_PLUGIN),
        // Die Titel der Seiten enden mit dem Namen der Website - in der Liste ueberfluessig
        "site" => $blog,
    ]; ?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr((string) $site["lang"]); ?>" dir="<?php echo esc_attr((string) $site["dir"]); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="theme-color" content="<?php echo esc_attr($accent); ?>">
<?php /* Kein Symbol nachladen - ohne Netz schlaegt jede Anfrage fehl */ ?>
<link rel="icon" href="data:,">
<title><?php echo esc_html($blog !== "" ? $title . " – " . $blog : $title); ?></title>
<style>
:root{color-scheme:<?php echo $dark ? "dark" : "light"; ?>;--bg:<?php echo esc_html($background); ?>;--accent:<?php echo esc_html($accent); ?>;--text:<?php echo $dark ? "#e8eaf0" : "#1f2329"; ?>;--muted:<?php echo $dark ? "#a7adba" : "#5b6270"; ?>;--line:<?php echo $dark ? "rgba(255,255,255,.12)" : "rgba(0,0,0,.12)"; ?>}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;background:var(--bg);color:var(--text);font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
header{background:var(--accent);color:#fff;padding:.9rem 1.25rem;font-weight:600;box-shadow:0 2px 8px rgba(0,0,0,.25)}
main{max-width:40rem;margin:0 auto;padding:2rem 1.25rem 3rem}
h1{font-size:1.6rem;margin:0 0 .5rem}
h2{font-size:1.1rem;margin:2rem 0 .75rem;padding-bottom:.4rem;border-bottom:2px solid var(--accent)}
p{margin:0 0 1rem;color:var(--muted)}
ul{list-style:none;margin:0;padding:0}
li{border-bottom:1px solid var(--line)}
li a{display:flex;justify-content:space-between;gap:1rem;padding:.65rem .25rem;color:var(--text);text-decoration:none}
li a:hover,li a:focus-visible{color:var(--accent)}
li small{color:var(--muted);white-space:nowrap}
button{font:inherit;font-weight:600;color:#fff;background:var(--accent);border:0;border-radius:.4rem;padding:.6rem 1.2rem;cursor:pointer}
button:focus-visible,a:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
</style>
</head>
<body>
<header><?php echo esc_html($blog); ?></header>
<main>
<h1><?php echo esc_html($title); ?></h1>
<p><?php esc_html_e("This page has not been saved on this device yet. It will be available again as soon as there is a network.", DJS_POSTTYPE_PLUGIN); ?></p>
<p><button type="button" id="retry"><?php esc_html_e("Try again", DJS_POSTTYPE_PLUGIN); ?></button></p>
<h2><?php esc_html_e("Saved on this device", DJS_POSTTYPE_PLUGIN); ?></h2>
<ul id="pages"></ul>
<p id="none" hidden><?php echo esc_html($labels["none"]); ?></p>
</main>
<script>
(function () {
    "use strict";
    var labels = <?php echo wp_json_encode($labels, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    document.getElementById("retry").addEventListener("click", function () { window.location.reload(); });
    var list = document.getElementById("pages");
    var none = document.getElementById("none");
    var suffix = labels.site ? new RegExp("\\s+[\\u2013\\u2014|\\u00b7:-]\\s+" + labels.site.replace(/[.*+?^${}()|[\\]\\\\]/g, "\\$&") + "$") : null;
    var name = function (page) {
        var title = page.title || "";
        title = (suffix ? title.replace(suffix, "") : title).trim();
        return title || new URL(page.url).pathname;
    };
    var show = function (pages) {
        pages.forEach(function (page) { page.name = name(page); });
        pages.sort(function (a, b) { return (b.pinned - a.pinned) || a.name.localeCompare(b.name) || a.url.localeCompare(b.url); });
        // Gleicher Titel (z. B. die Uebersicht mit und ohne Bereich): die Adresse dazu
        var count = {};
        pages.forEach(function (page) { count[page.name] = (count[page.name] || 0) + 1; });
        pages.forEach(function (page) {
            var item = document.createElement("li");
            var link = document.createElement("a");
            link.href = page.url;
            var text = document.createElement("span");
            var url = new URL(page.url);
            text.textContent = page.name + (count[page.name] > 1 && url.search ? " (" + decodeURIComponent(url.search.slice(1)) + ")" : "");
            link.appendChild(text);
            if (page.pinned) {
                var mark = document.createElement("small");
                mark.textContent = labels.pinned;
                link.appendChild(mark);
            }
            item.appendChild(link);
            list.appendChild(item);
        });
        none.hidden = pages.length > 0;
    };
    var worker = navigator.serviceWorker && navigator.serviceWorker.controller;
    if (!worker || !window.MessageChannel) { show([]); return; }
    var channel = new MessageChannel();
    channel.port1.onmessage = function (event) { show(event.data && event.data.ok && Array.isArray(event.data.pages) ? event.data.pages : []); };
    worker.postMessage({ type: "status" }, [channel.port2]);
})();
</script>
</body>
</html>
<?php
}

/** Ist eine Hintergrundfarbe dunkel? (relative Helligkeit nach WCAG) */
function djs_app_is_dark(string $hex): bool {
    $hex = ltrim($hex, "#");
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    $channel = static function (string $part): float {
        $value = hexdec($part) / 255;
        return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * $channel(substr($hex, 0, 2)) + 0.7152 * $channel(substr($hex, 2, 2)) + 0.0722 * $channel(substr($hex, 4, 2)) < 0.18;
}

// ---------- Seiten der Website ----------

// Kopf jeder Seite: Manifest, Farbe der Leiste, Angaben fuer iPhone und iPad
add_action("wp_head", function (): void {
    if (!djs_app_enabled()) {
        return;
    }
    $site = djs_app_site();
    $color = DJS_Tool_App::color((string) ($site["theme_color"] ?? ""));
    echo '<link rel="manifest" href="' . esc_url(djs_app_url("manifest")) . '">' . "\n";
    if ($color !== "") {
        echo '<meta name="theme-color" content="' . esc_attr($color) . '">' . "\n";
    }
    echo '<meta name="mobile-web-app-capable" content="yes">' . "\n";
    // Safari vor 16.4 liest das Manifest nicht
    echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
    echo '<meta name="apple-mobile-web-app-title" content="' . esc_attr(DJS_Tool_App::short_name((string) $site["short_name"])) . '">' . "\n";
    $set = djs_app_icon_set();
    if ($set) {
        // Das von WordPress (Website-Icon) faellt dafuer weg, siehe site_icon_meta_tags
        echo '<link rel="apple-touch-icon" sizes="180x180" href="' . esc_url(djs_app_icon_url("apple-180", $set["version"])) . '">' . "\n";
    } elseif (!has_site_icon()) {
        // Mit Website-Icon gibt WordPress selbst eines aus
        echo '<link rel="apple-touch-icon" href="' . esc_url(DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "images/app/icon-180.png") . '">' . "\n";
    }
    // Ladebildschirm fuer iPhone und iPad: Safari waehlt das Startbild, dessen Abfrage zum Bildschirm passt
    if (DJS_Tool_App::launch_supported()) {
        $version = djs_app_launch_version();
        foreach (djs_app_launch_images() as $image) {
            echo '<link rel="apple-touch-startup-image" media="' . esc_attr($image["media"]) . '" href="' . esc_url(djs_app_launch_url($image["size"], $version)) . '">' . "\n";
        }
    }
}, 2);

// Mit eigenem Symbol der App gilt fuer iPhone und iPad nur dieses: Zwei apple-touch-icon nimmt Safari
// nicht verlaesslich in der gewuenschten Reihenfolge.
add_filter("site_icon_meta_tags", function ($tags) {
    if (!is_array($tags) || is_admin() || !djs_app_enabled() || !djs_app_icon_set()) {
        return $tags;
    }
    return array_values(array_filter($tags, static fn($tag): bool => !is_string($tag) || stripos($tag, "apple-touch-icon") === false));
});

// Seiten, die der Service Worker nicht speichern darf, sagen es im Header. Gilt auch hinter einem
// Seiten-Cache: Der liefert nur Seiten fuer Besucher ohne Anmeldung aus, und die duerfen gespeichert werden.
add_action("template_redirect", function (): void {
    if (!djs_app_enabled() || headers_sent()) {
        return;
    }
    $private = is_user_logged_in() || is_preview() || is_search() || is_404() || is_customize_preview()
        || (is_singular() && post_password_required())
        || (function_exists("is_cart") && (is_cart() || is_checkout() || is_account_page()));
    if (apply_filters("djs_app_private", $private)) {
        header(DJS_Tool_App::HEADER . ": no");
    }
}, 1);

// Das Skript, das den Service Worker startet und die App installiert. Im Kopf (mit defer), damit es
// das Angebot des Browsers zur Installation nicht verpasst.
add_action("wp_enqueue_scripts", function (): void {
    if (!djs_app_enabled()) {
        return;
    }
    $file = DJS_POSTTYPE_PLUGIN_ASSETS_PATH . "js/djs-app.js";
    if (!is_readable($file)) {
        return;
    }
    wp_enqueue_script("djs-app", DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI . "js/djs-app.js", [], (string) filemtime($file), ["strategy" => "defer", "in_footer" => false]);
    wp_add_inline_script("djs-app", "window.djsAppConfig = " . wp_json_encode([
        "sw" => djs_app_url("sw"),
        "scope" => DJS_Tool_App::path(djs_app_root()),
        "start" => djs_app_start(),
        "offline" => djs_app_url("offline"),
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ";\n"
        . "if (" . DJS_APP_CAPABLE_JS . ") document.documentElement.classList.add(\"djs-app-capable\");", "before");
});

// ---------- Website-Zustand ----------

// Werkzeuge > Website-Zustand: Laesst die Content-Security-Policy die App zu? Ohne worker-src 'self'
// meldet der Browser keinen Service Worker an ("Offline speichern" scheitert), ohne manifest-src
// 'self' laedt er das Manifest nicht (keine Installation), ohne connect-src 'self' kann der Service
// Worker keine Seite holen. Die Kopfzeile setzt oft erst der Webserver - PHP sieht sie nicht -,
// deshalb fragt die Pruefung die eigene Website ab: die Startseite der App und den Service Worker.
add_filter("site_status_tests", function (array $tests): array {
    if (djs_app_enabled()) {
        $tests["direct"]["djs_app_csp"] = ["label" => __("Web app and Content-Security-Policy", DJS_POSTTYPE_PLUGIN), "test" => "djs_app_health_csp"];
    }
    return $tests;
});

/** Content-Security-Policy einer Adresse der eigenen Website (mehrere Kopfzeilen durch Kommas getrennt) - oder WP_Error. */
function djs_app_policy_of(string $url) {
    $response = wp_remote_get($url, [
        "timeout" => 10,
        "redirection" => 3,
        "sslverify" => (bool) apply_filters("https_local_ssl_verify", false),
        "headers" => ["Cache-Control" => "no-cache"],
    ]);
    if (is_wp_error($response)) {
        return $response;
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    if ($code >= 400) {
        return new WP_Error("djs_app_http", "HTTP " . $code . " - " . $url);
    }
    return implode(", ", array_filter((array) wp_remote_retrieve_header($response, "content-security-policy")));
}

/** Ergebnis fuer den Website-Zustand: Was die Richtlinie der App verbietet - und wie es frei wird. */
function djs_app_health_csp(): array {
    $result = [
        "label" => __("The website can run as an app", DJS_POSTTYPE_PLUGIN),
        "status" => "good",
        "badge" => ["label" => __("Toolbox", DJS_POSTTYPE_PLUGIN), "color" => "blue"],
        "description" => "<p>" . esc_html__("Visitors can install the website as an app and save pages for use without a network (Toolbox > Settings > Web app).", DJS_POSTTYPE_PLUGIN) . "</p>",
        "actions" => "",
        "test" => "djs_app_csp",
    ];
    $self = djs_app_root();
    $start = djs_app_start();
    $page = djs_app_policy_of($start);
    $worker = djs_app_policy_of(djs_app_url("sw"));
    foreach ([$page, $worker] as $policy) {
        if (is_wp_error($policy)) {
            $result["status"] = "recommended";
            $result["label"] = __("The Content-Security-Policy for the web app could not be checked", DJS_POSTTYPE_PLUGIN);
            /* translators: %s: error message of the request */
            $result["description"] .= "<p>" . esc_html(sprintf(__("The website did not answer the check: %s", DJS_POSTTYPE_PLUGIN), $policy->get_error_message())) . "</p>";
            return $result;
        }
    }

    $problems = [];
    $code = static fn(string $text): string => "<code>" . esc_html($text) . "</code>";
    if (!DJS_Tool_App::csp_allows($page, "worker", djs_app_url("sw"), $self)) {
        /* translators: 1: source ('self'), 2: directive (worker-src) */
        $problems[] = sprintf(esc_html__("the service worker - \"Save offline\" fails. Add %1\$s to %2\$s.", DJS_POSTTYPE_PLUGIN), $code("'self'"), $code("worker-src"));
    }
    if (!DJS_Tool_App::csp_allows($page, "manifest", djs_app_url("manifest"), $self)) {
        /* translators: 1: source ('self'), 2: directive (manifest-src) */
        $problems[] = sprintf(esc_html__("the manifest - browsers do not offer to install the app. Add %1\$s to %2\$s.", DJS_POSTTYPE_PLUGIN), $code("'self'"), $code("manifest-src"));
    }
    if (!DJS_Tool_App::csp_allows($worker, "connect", $start, $self)) {
        /* translators: 1: source ('self'), 2: directive (connect-src) */
        $problems[] = sprintf(esc_html__("the requests of the service worker - it cannot save any page. Add %1\$s to %2\$s.", DJS_POSTTYPE_PLUGIN), $code("'self'"), $code("connect-src"));
    }
    if (!$problems) {
        $result["description"] .= "<p>" . esc_html__("The Content-Security-Policy of the website allows the service worker, the manifest and the requests of the service worker.", DJS_POSTTYPE_PLUGIN) . "</p>";
        return $result;
    }
    $result["status"] = "recommended";
    $result["label"] = __("The Content-Security-Policy blocks the web app", DJS_POSTTYPE_PLUGIN);
    $result["description"] .= "<p>" . esc_html__("The Content-Security-Policy sent with the pages prevents", DJS_POSTTYPE_PLUGIN) . "</p>"
        . '<ul class="ul-disc"><li>' . implode("</li><li>", $problems) . "</li></ul>"
        . "<p>" . esc_html__("The header usually comes from the configuration of the web server or from a security plugin and then applies to every website on the server. Keep the sources the directive already lists (e.g. blob:).", DJS_POSTTYPE_PLUGIN) . "</p>";
    return $result;
}
