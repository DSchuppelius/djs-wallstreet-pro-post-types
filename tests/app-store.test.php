<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : app-store.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Ablage von Symbolen und Logo der Web-App (functions/tools/app.php) und den Kopf der Seiten,
 * mit nachgebildeten Optionen: php tests/app-store.test.php
 *
 * Die Angaben (Fassung, Quelle, Signatur) braucht jede Seite fuer ihren Kopf: klein und automatisch geladen.
 * Die Bilder liegen getrennt und werden nur fuer ?djs_app=icon und ?djs_app=launch gelesen.
 */

PHP_SAPI === "cli" or die("Nur auf der Kommandozeile.");
define("ABSPATH", __DIR__ . "/");
define("DJS_POSTTYPE_PLUGIN", "djs-wallstreet-pro-post-types");
define("DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH", dirname(__DIR__) . "/functions/");
define("DJS_POSTTYPE_PLUGIN_ASSETS_PATH_URI", "https://example.org/wp-content/plugins/djs-wallstreet-pro-post-types/assets/");

/* ---------- Nachbildungen ---------- */

$options = [];      // Name => [Wert, automatisch geladen]
$settings = [];     // Einstellungen der Toolbox
$actions = [];
function get_option(string $name, $default = false) {
    return array_key_exists($name, $GLOBALS["options"]) ? $GLOBALS["options"][$name][0] : $default;
}
function update_option(string $name, $value, $autoload = null): bool {
    $GLOBALS["options"][$name] = [$value, $autoload ?? ($GLOBALS["options"][$name][1] ?? true)];
    return true;
}
function delete_option(string $name): bool {
    unset($GLOBALS["options"][$name]);
    return true;
}
function djs_tool_setting(string $key, $fallback = "") {
    $value = $GLOBALS["settings"][$key] ?? null;
    return $value === null || $value === "" ? $fallback : $value;
}
function add_action(string $hook, $callback, int $priority = 10, int $args = 1): void {
    $GLOBALS["actions"][$hook][] = $callback;
}
function add_filter(string $hook, $callback, int $priority = 10, int $args = 1): void {
    $GLOBALS["actions"][$hook][] = $callback;
}
function apply_filters(string $hook, $value, ...$args) {
    return $value;
}
function __(string $text, string $domain = ""): string {
    return $text;
}
function home_url(string $path = ""): string {
    return "https://example.org" . $path;
}
function get_bloginfo(string $key): string {
    return ["name" => "Beispiel", "description" => "", "language" => "de-DE"][$key] ?? "";
}
function is_rtl(): bool {
    return false;
}
function wp_strip_all_tags(string $text): string {
    return strip_tags($text);
}
function has_site_icon(): bool {
    return (int) get_option("site_icon", 0) > 0;
}
function is_admin(): bool {
    return false;
}
function esc_url(string $url): string {
    return str_replace("&", "&#038;", $url);
}
function esc_attr(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES);
}

require DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "tools/app.php";

$failed = 0;
$passed = 0;
function check(string $name, $actual, $expected): void {
    global $failed, $passed;
    if ($actual === $expected) {
        $passed++;
        return;
    }
    $failed++;
    echo "FEHLER: $name\n  erwartet: " . var_export($expected, true) . "\n  erhalten: " . var_export($actual, true) . "\n";
}

// Kleinstes PNG, das getimagesizefromstring liest (wie in tool-app.test.php)
$png = static function (int $width, int $height, string $mark = ""): string {
    $chunk = static fn(string $type, string $data): string => pack("N", strlen($data)) . $type . $data . pack("N", crc32($type . $data));
    return "\x89PNG\r\n\x1a\n" . $chunk("IHDR", pack("NNCCCCC", $width, $height, 8, 6, 0, 0, 0)) . $chunk("tEXt", "k\0" . $mark) . $chunk("IEND", "");
};
$set = [];
foreach (DJS_Tool_App::ICONS as $name => $edge) {
    $set[$name] = $png($edge, $edge, $name);
}

// ---------- Symbole ----------

$settings["tool_app_icon"] = 4;
check("Symbole: gespeichert", djs_app_icon_save(4, $set, "2|4|https://example.org/logo.svg|#20364b|auto"), true);
check("Symbole: Angaben ohne Bilder", array_keys($options[DJS_APP_ICON_OPTION][0]), ["version", "source", "signature"]);
check("Symbole: Angaben automatisch geladen", $options[DJS_APP_ICON_OPTION][1], true);
check("Symbole: Angaben klein", strlen(serialize($options[DJS_APP_ICON_OPTION][0])) < 300, true);
check("Symbole: Bilder nicht automatisch geladen", $options[DJS_APP_ICON_FILES_OPTION][1], false);
check("Symbole: alle Bilder abgelegt", array_keys($options[DJS_APP_ICON_FILES_OPTION][0]), array_keys(DJS_Tool_App::ICONS));
check("Symbole: Fassung aus den Bildern", djs_app_icon_set()["version"] ?? null, DJS_Tool_App::icon_version($set));
check("Symbole: Signatur", djs_app_icon_set()["signature"] ?? null, "2|4|https://example.org/logo.svg|#20364b|auto");
check("Symbole: Bild zurueck", djs_app_icon_png("maskable-512"), $set["maskable-512"]);
check("Symbole: unbekannter Name", djs_app_icon_png("maskable-1024"), null);

// Nichts gesendet oder Unbrauchbares: der Satz bleibt
$before = $options;
check("Symbole: nichts gesendet", djs_app_icon_save(4, null, "x"), null);
check("Symbole: unvollstaendig", djs_app_icon_save(4, ["any-192" => $set["any-192"]], "x"), false);
check("Symbole: bleiben", $options, $before);

// Ohne gewaehltes Bild gilt kein Satz, auch wenn er noch liegt
$settings["tool_app_icon"] = 0;
check("Symbole: ohne Bild in den Einstellungen kein Satz", [djs_app_icon_set(), djs_app_icon_png("any-192")], [null, null]);
$settings["tool_app_icon"] = 4;

// Satz von 1.37.0: Bilder bei den Angaben - gilt weiter
$options = [DJS_APP_ICON_OPTION => [["version" => "alt123456789", "source" => 4, "signature" => "1|4|x|#fff|auto", "files" => array_map("base64_encode", $set)], false]];
check("Symbole 1.37.0: Satz gilt", djs_app_icon_set()["version"] ?? null, "alt123456789");
check("Symbole 1.37.0: Bild aus den Angaben", djs_app_icon_png("apple-180"), $set["apple-180"]);
check("Symbole 1.37.0: neu gespeichert getrennt", [djs_app_icon_save(4, $set, "2|4|x|#fff|auto"), isset($options[DJS_APP_ICON_OPTION][0]["files"]), $options[DJS_APP_ICON_OPTION][1]], [true, false, true]);
check("Symbole: kaputtes Base64", (function () {
    $GLOBALS["options"][DJS_APP_ICON_FILES_OPTION][0]["any-192"] = "%%%";
    return djs_app_icon_png("any-192");
})(), null);

// Bild entfernt: beides geloescht
check("Symbole: entfernt", djs_app_icon_save(0, $set, ""), null);
check("Symbole: beide Optionen weg", [isset($options[DJS_APP_ICON_OPTION]), isset($options[DJS_APP_ICON_FILES_OPTION])], [false, false]);

// ---------- Logo des Ladebildschirms ----------

check("Quelle: eigenes Logo zuerst", djs_app_launch_source(9, 4), 9);
check("Quelle: sonst das Symbol", djs_app_launch_source(0, 4), 4);
update_option("site_icon", 7);
check("Quelle: sonst das Website-Icon", djs_app_launch_source(0, 0), 7);
delete_option("site_icon");
check("Quelle: keine", djs_app_launch_source(0, 0), 0);
$settings = ["tool_app_icon" => 4, "tool_app_launch" => 9];
check("Quelle: aus den Einstellungen", djs_app_launch_source(), 9);

$logo = $png(1024, 256, "logo");
check("Logo: gespeichert", djs_app_launch_save(9, $logo, "1|https://example.org/schrift.svg|50%"), true);
check("Logo: Angaben ohne Bild, automatisch geladen", [array_keys($options[DJS_APP_LAUNCH_OPTION][0]), $options[DJS_APP_LAUNCH_OPTION][1]], [["version", "source", "signature"], true]);
check("Logo: Bild getrennt, nicht automatisch geladen", [$options[DJS_APP_LAUNCH_FILE_OPTION][0], $options[DJS_APP_LAUNCH_FILE_OPTION][1]], [base64_encode($logo), false]);
check("Logo: zurueck", djs_app_launch_png(), $logo);
check("Logo: Signatur", djs_app_launch_logo()["signature"] ?? null, "1|https://example.org/schrift.svg|50%");
$before = $options;
check("Logo: nichts gesendet", djs_app_launch_save(9, null, "x"), null);
check("Logo: Upload fehlgeschlagen", djs_app_launch_save(9, "", "x"), false);
check("Logo: zu gross", djs_app_launch_save(9, $png(2048, 512), "x"), false);
check("Logo: bleibt", $options, $before);
// Ohne jedes Bild gilt das Logo nicht mehr, auch bevor jemand speichert (Website-Icon im Customizer entfernt)
$settings = [];
check("Logo: ohne Quelle keins", [djs_app_launch_logo(), djs_app_launch_png()], [null, ""]);
$settings = ["tool_app_icon" => 4];
check("Logo: mit dem Symbol als Quelle wieder da", djs_app_launch_png(), $logo);
check("Logo: entfernt", djs_app_launch_save(0, $logo, ""), null);
check("Logo: beide Optionen weg", [isset($options[DJS_APP_LAUNCH_OPTION]), isset($options[DJS_APP_LAUNCH_FILE_OPTION])], [false, false]);

// ---------- Kopf der Seiten ----------

$head = static function (): string {
    ob_start();
    foreach ($GLOBALS["actions"]["wp_head"] as $callback) {
        $callback();
    }
    return (string) ob_get_clean();
};
$settings = ["tool_app_icon" => 4, "tool_app_background_color" => "#112233", "tool_app_launch_size" => "40%"];
djs_app_icon_save(4, $set, "s");
djs_app_launch_save(4, $logo, "l");
$html = $head();
preg_match_all('~<link rel="apple-touch-startup-image" media="([^"]+)" href="([^"]+)">~', $html, $links, PREG_SET_ORDER);
$version = DJS_Tool_App::launch_version(djs_app_launch_logo()["version"], "#112233", 0.4);
check("Kopf: ein Startbild je Groesse", count($links), count(djs_app_launch_images()));
check("Kopf: Adresse mit Groesse und Fassung", $links[0][2] ?? "", "https://example.org/?djs_app=launch&#038;size=640x1136&#038;v=" . $version);
check("Kopf: Abfrage fuer Safari", $links[0][1] ?? "", "screen and (device-width: 320px) and (device-height: 568px) and (-webkit-device-pixel-ratio: 2) and (orientation: portrait)");
check("Kopf: Symbol fuer iPhone und iPad", substr_count($html, '<link rel="apple-touch-icon" sizes="180x180" href="https://example.org/?djs_app=icon&#038;icon=apple-180&#038;v=' . djs_app_icon_set()["version"] . '">'), 1);
// Neue Groesse: neue Fassung (die Farben haelt djs_app_site fuer die Dauer einer Anfrage)
$settings["tool_app_launch_size"] = "50%";
check("Kopf: neue Groesse, neue Fassung", [strpos($head(), "v=" . $version), substr_count($head(), "v=" . DJS_Tool_App::launch_version(djs_app_launch_logo()["version"], "#112233", 0.5))], [false, count(djs_app_launch_images())]);
$settings["tool_app_off"] = true;
check("Kopf: App abgeschaltet, nichts", $head(), "");

echo "\n$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
