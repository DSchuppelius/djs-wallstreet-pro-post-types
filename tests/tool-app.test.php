<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : tool-app.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer DJS_Tool_App (Web-App: Manifest, Service Worker), ohne WordPress: php tests/tool-app.test.php
 */

// Die Datei bricht ohne WordPress ab (Waechter am Anfang) - hier gibt es keins
define("ABSPATH", dirname(__DIR__) . "/");
require dirname(__DIR__) . "/functions/tools/class-tool-app.php";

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

$site = [
    "root" => "https://example.org/",
    "base" => "https://example.org/",
    "start" => "https://example.org/toolbox/",
    "name" => "Toolbox &ndash; Beispiel <b>GmbH</b>",
    "short_name" => "Toolbox",
    "description" => "Rechner und Tabellen",
    "lang" => "de-DE",
    "dir" => "ltr",
    "theme_color" => "2793FF",
    "background_color" => "#24262d",
    "icons" => [["https://example.org/icon-192.png", "192x192", "", "any"], ["https://example.org/icon-512.png", "512x512", "image/png", "maskable"], ["/relativ.png", "64x64"]],
    "shortcuts" => [["Toolbox", "https://example.org/toolbox/"], ["Databox", "https://example.org/datenbox/"], ["Fremd", "https://other.example/x/"], ["", "https://example.org/leer/"]],
];

// ---------- Manifest ----------
$m = DJS_Tool_App::manifest($site);
check("Kennung aus der Startadresse der Sprache", $m["id"], "/");
check("Name ohne Tags und HTML-Zeichen", $m["name"], "Toolbox – Beispiel GmbH");
check("Startadresse als Pfad", $m["start_url"], "/toolbox/");
check("Wirkungsbereich", $m["scope"], "/");
check("Darstellung", $m["display"], "standalone");
check("Farbe ohne # ergaenzt und klein", $m["theme_color"], "#2793ff");
check("Hintergrund", $m["background_color"], "#24262d");
check("Symbole: relative Adresse faellt heraus", count($m["icons"]), 2);
check("Symbol: Typ nach Endung", $m["icons"][0]["type"], "image/png");
check("Symbol: purpose any wird weggelassen", isset($m["icons"][0]["purpose"]), false);
check("Symbol: maskable bleibt", $m["icons"][1]["purpose"], "maskable");
check("Schnellzugriffe: Start doppelt, fremd und ohne Namen fallen heraus", $m["shortcuts"], [["name" => "Databox", "url" => "/datenbox/"]]);

$m = DJS_Tool_App::manifest(["start" => "https://other.example/toolbox/"] + $site);
check("Startadresse fremder Herkunft -> Wurzel", $m["start_url"], "/");
$m = DJS_Tool_App::manifest(["start" => "http://example.org/toolbox/"] + $site);
check("Startadresse anderes Schema -> Wurzel", $m["start_url"], "/");
$m = DJS_Tool_App::manifest(["theme_color" => "blau", "background_color" => "", "description" => ""] + $site);
check("ungueltige und leere Farben fehlen", [isset($m["theme_color"]), isset($m["background_color"])], [false, false]);
check("leere Beschreibung fehlt", isset($m["description"]), false);

// Sprache im Verzeichnis: eigene Kennung und Start, Wirkungsbereich bleibt die Wurzel
$m = DJS_Tool_App::manifest(["base" => "https://example.org/en", "start" => "https://example.org/en/toolbox/"] + $site);
check("Sprache: Kennung", $m["id"], "/en/");
check("Sprache: Start", $m["start_url"], "/en/toolbox/");
check("Sprache: Wirkungsbereich", $m["scope"], "/");

// Website in einem Unterverzeichnis (Multisite)
$sub = ["root" => "https://example.org/zwei/", "base" => "https://example.org/zwei/", "start" => "https://example.org/zwei/toolbox/", "shortcuts" => [["Eins", "https://example.org/toolbox/"], ["Zwei", "https://example.org/zweite/"]]] + $site;
$m = DJS_Tool_App::manifest($sub);
check("Unterverzeichnis: Wirkungsbereich", $m["scope"], "/zwei/");
check("Unterverzeichnis: Start", $m["start_url"], "/zwei/toolbox/");
check("Unterverzeichnis: Schnellzugriffe ausserhalb (auch /zweite/) fallen heraus", isset($m["shortcuts"]), false);

check("Abfrage der Startadresse bleibt", DJS_Tool_App::manifest(["start" => "https://example.org/toolbox/?tab=netz"] + $site)["start_url"], "/toolbox/?tab=netz");

// ---------- Kurzname ----------
check("kurz genug", DJS_Tool_App::short_name("Toolbox"), "Toolbox");
check("vor dem Trenner", DJS_Tool_App::short_name("Toolbox – Daniel Schuppelius"), "Toolbox");
check("an der Wortgrenze", DJS_Tool_App::short_name("Meine kleine Werkzeugkiste"), "Meine kleine");
check("ohne Leerzeichen hart gekuerzt", DJS_Tool_App::short_name("Werkzeugkistenrechner"), "Werkzeugkist");
check("Umlaute zaehlen als ein Zeichen", DJS_Tool_App::short_name("Übergrößenrechner"), "Übergrößenre");
check("kein Trennstrich am Ende", DJS_Tool_App::short_name("Rechner - und mehr", 9), "Rechner");
check("HTML-Zeichen", DJS_Tool_App::short_name("A&amp;B"), "A&B");

// ---------- Adressen ----------
check("within: Wurzel", DJS_Tool_App::within("https://example.org/", "https://example.org/"), true);
check("within: ohne Pfad", DJS_Tool_App::within("https://example.org", "https://example.org/"), true);
check("within: Gross-/Kleinschreibung der Domain", DJS_Tool_App::within("https://EXAMPLE.org/a/", "https://example.org/"), true);
check("within: anderer Port", DJS_Tool_App::within("https://example.org:8443/a/", "https://example.org/"), false);
check("within: Nachbarverzeichnis mit gleichem Anfang", DJS_Tool_App::within("https://example.org/zweite/", "https://example.org/zwei/"), false);
check("within: Verzeichnis selbst ohne Schraegstrich", DJS_Tool_App::within("https://example.org/zwei", "https://example.org/zwei/"), true);
check("within: relative Adresse", DJS_Tool_App::within("/toolbox/", "https://example.org/"), false);
check("directory: Abfrage und Anker weg", DJS_Tool_App::directory("https://example.org/en?x=1#a"), "https://example.org/en/");
check("directory: leer", DJS_Tool_App::directory(""), "");
check("path: mit Abfrage", DJS_Tool_App::path("https://example.org/a/?b=1"), "/a/?b=1");
check("path: ohne Pfad", DJS_Tool_App::path("https://example.org"), "/");
check("color: kurz", DJS_Tool_App::color("#ABC"), "#abc");
check("color: Unsinn", DJS_Tool_App::color("#12345g"), "");
check("image_type: svg", DJS_Tool_App::image_type("https://example.org/a.SVG?ver=1"), "image/svg+xml");

// ---------- Service Worker ----------
$sw = DJS_Tool_App::service_worker(["enabled" => true, "strings" => ["title" => "</script><script>alert(1)</script>", "text" => "Zeile\u{2028}Trenner 'a' \"b\" & c"]], "// Skript\n");
check("Einstellungen als erste Anweisung", str_starts_with($sw, "self.DJS_APP = {"), true);
check("Skript dahinter", str_ends_with($sw, ";\n// Skript\n"), true);
check("kein </script> im Text", str_contains($sw, "</script>"), false);
check("Zeilentrenner U+2028 maskiert", str_contains($sw, "\u{2028}"), false);
$json = substr($sw, strlen("self.DJS_APP = "), strpos($sw, ";\n") - strlen("self.DJS_APP = "));
check("Einstellungen lesbar zurueck", json_decode($json, true)["strings"]["text"], "Zeile\u{2028}Trenner 'a' \"b\" & c");

// ---------- Content-Security-Policy ----------
$self = "https://example.org/toolbox/";
$source = static fn(string $source, string $url): bool => DJS_Tool_App::csp_source($source, $url, $self);
check("CSP self", $source("'self'", "https://example.org/?djs_app=sw"), true);
check("CSP self: andere Herkunft", $source("'SELF'", "https://cdn.example/a.js"), false);
check("CSP self: anderer Port", $source("'self'", "https://example.org:8443/"), false);
check("CSP *", $source("*", "https://cdn.example/a.js"), true);
check("CSP Schema https:", $source("https:", "https://cdn.example/a.js"), true);
check("CSP Schema http: deckt https ab", $source("http:", "https://cdn.example/a.js"), true);
check("CSP Schema blob: nicht", $source("blob:", "https://example.org/?djs_app=sw"), false);
check("CSP Host ohne Schema", $source("example.org", "https://example.org/a/"), true);
check("CSP Host ohne Schema: nicht http", $source("example.org", "http://example.org/a/"), false);
check("CSP Wildcard: Subdomain", $source("*.example.org", "https://www.example.org/"), true);
check("CSP Wildcard: nicht die Domain selbst", $source("*.example.org", "https://example.org/"), false);
check("CSP Wildcard: kein Anhaengsel", $source("*.example.org", "https://badexample.org/"), false);
check("CSP Port: ohne nur der uebliche", $source("https://example.org", "https://example.org:8443/"), false);
check("CSP Port: ausgeschrieben 443", $source("https://example.org:443", "https://example.org/"), true);
check("CSP Port: *", $source("https://example.org:*", "https://example.org:8443/"), true);
check("CSP Pfad: Verzeichnis", $source("https://example.org/wp-content/", "https://example.org/wp-content/a.js"), true);
check("CSP Pfad: Datei genau", $source("https://example.org/a.js", "https://example.org/a.jsx"), false);
check("CSP Pfad: Startseite mit Abfrage", $source("https://example.org/", "https://example.org/?djs_app=manifest"), true);
foreach (["'none'", "'unsafe-inline'", "'nonce-abc'", "'sha256-abc='", "'strict-dynamic'"] as $keyword) {
    check("CSP $keyword erlaubt nichts", $source($keyword, "https://example.org/"), false);
}

// Die Richtlinie der Live-Seite, an der die App zuerst scheiterte (gekuerzt)
$live = "base-uri 'self'; default-src 'none'; worker-src blob:; media-src 'self'; img-src https: data:; script-src 'self' 'unsafe-inline' 'unsafe-eval' unpkg.com; connect-src 'self' unpkg.com *.wp.com";
$sw_url = "https://example.org/?djs_app=sw";
check("CSP live: Service Worker verboten (worker-src blob:)", DJS_Tool_App::csp_allows($live, "worker", $sw_url, $self), false);
check("CSP live: Manifest verboten (default-src 'none')", DJS_Tool_App::csp_allows($live, "manifest", "https://example.org/?djs_app=manifest", $self), false);
check("CSP live: Abrufe des Service Workers erlaubt", DJS_Tool_App::csp_allows($live, "connect", "https://example.org/", $self), true);
$fixed = str_replace("worker-src blob:;", "worker-src 'self' blob:; manifest-src 'self';", $live);
check("CSP korrigiert: Service Worker", DJS_Tool_App::csp_allows($fixed, "worker", $sw_url, $self), true);
check("CSP korrigiert: Manifest", DJS_Tool_App::csp_allows($fixed, "manifest", "https://example.org/?djs_app=manifest", $self), true);
check("CSP ohne worker-src: script-src gilt", DJS_Tool_App::csp_allows("default-src 'none'; script-src 'self'", "worker", $sw_url, $self), true);
check("CSP ohne worker-src: child-src vor script-src", DJS_Tool_App::csp_allows("child-src blob:; script-src 'self'", "worker", $sw_url, $self), false);
check("CSP leer: alles erlaubt", DJS_Tool_App::csp_allows("", "worker", $sw_url, $self), true);
check("CSP ohne passende Direktive", DJS_Tool_App::csp_allows("img-src https:; frame-ancestors 'self'", "manifest", "https://example.org/?djs_app=manifest", $self), true);
check("CSP doppelte Direktive: die erste gilt", DJS_Tool_App::csp_allows("worker-src blob:; worker-src 'self'", "worker", $sw_url, $self), false);
check("CSP zwei Richtlinien: beide muessen erlauben", DJS_Tool_App::csp_allows("worker-src *, worker-src blob:", "worker", $sw_url, $self), false);
check("CSP Direktive gross geschrieben", DJS_Tool_App::csp_allows("WORKER-SRC 'SELF'", "worker", $sw_url, $self), true);
check("CSP unbekannte Art: nichts eingeschraenkt", DJS_Tool_App::csp_allows("default-src 'none'", "unbekannt", $sw_url, $self), true);

// ---------- Symbole aus den Einstellungen ----------

// Kleinstes PNG, das getimagesizefromstring liest: Kennung und Kopf (IHDR) mit Pruefsumme - ohne GD
$png = static function (int $width, int $height, int $padding = 0): string {
    $chunk = static fn(string $type, string $data): string => pack("N", strlen($data)) . $type . $data . pack("N", crc32($type . $data));
    return "\x89PNG\r\n\x1a\n" . $chunk("IHDR", pack("NNCCCCC", $width, $height, 8, 6, 0, 0, 0)) . $chunk("IDAT", str_repeat("\0", $padding)) . $chunk("IEND", "");
};
check("icon_png: passendes PNG", DJS_Tool_App::icon_png($png(192, 192), 192), $png(192, 192));
check("icon_png: andere Kantenlaenge", DJS_Tool_App::icon_png($png(191, 191), 192), null);
check("icon_png: nicht quadratisch", DJS_Tool_App::icon_png($png(192, 180), 192), null);
check("icon_png: leer", DJS_Tool_App::icon_png("", 192), null);
check("icon_png: GIF mit Endung PNG", DJS_Tool_App::icon_png("GIF89a" . pack("vv", 192, 192) . str_repeat("\0", 20), 192), null);
check("icon_png: Kennung fehlt", DJS_Tool_App::icon_png(substr($png(192, 192), 8), 192), null);
check("icon_png: data:-Adresse statt Datei", DJS_Tool_App::icon_png("data:image/png;base64," . base64_encode($png(192, 192)), 192), null);
check("icon_png: groesser als erlaubt", DJS_Tool_App::icon_png($png(512, 512, DJS_Tool_App::ICON_BYTES), 512), null);
check("icon_png: knapp unter der Grenze", DJS_Tool_App::icon_png($png(512, 512, DJS_Tool_App::ICON_BYTES - 100), 512) !== null, true);
check("icon_png: Kante 0", DJS_Tool_App::icon_png($png(0, 0), 0), null);

$posted = [];
foreach (DJS_Tool_App::ICONS as $name => $edge) {
    $posted[$name] = $png($edge, $edge);
}
$set = DJS_Tool_App::icon_set($posted + ["fremd" => "x"]);
check("icon_set: alle vier, Fremdes faellt weg", array_keys((array) $set), array_keys(DJS_Tool_App::ICONS));
check("icon_set: als PNG", $set["apple-180"] ?? null, $png(180, 180));
check("icon_set: eines fehlt", DJS_Tool_App::icon_set(array_slice($posted, 1, null, true)), null);
check("icon_set: eines falsch gross", DJS_Tool_App::icon_set(["maskable-512" => $png(192, 192)] + $posted), null);
check("icon_set: Liste statt Text", DJS_Tool_App::icon_set(["any-192" => [$posted["any-192"]]] + $posted), null);
check("icon_set: leer", DJS_Tool_App::icon_set([]), null);
check("icon_set: Symbole fuer Computer, Android, iPhone", array_values(DJS_Tool_App::ICONS), [192, 512, 512, 180]);
check("icon_version: 12 Zeichen hex", preg_match('/^[0-9a-f]{12}$/', DJS_Tool_App::icon_version($set)), 1);
check("icon_version: gleich bei gleichem Satz", DJS_Tool_App::icon_version($set), DJS_Tool_App::icon_version(DJS_Tool_App::icon_set($posted)));
$other = $set;
$other["apple-180"] = $png(180, 180, 3);
check("icon_version: neu bei anderem Symbol", DJS_Tool_App::icon_version($set) === DJS_Tool_App::icon_version($other), false);

$signature = "1|4|https://example.org/wp-content/uploads/2026/12/b%C3%A4r.svg|#20364b|60%";
check("icon_signature: Adresse mit %xx und Prozent bleiben", DJS_Tool_App::icon_signature($signature), $signature);
check("icon_signature: Umlaut bleibt", DJS_Tool_App::icon_signature("1|4|https://example.org/bär.svg|#fff|auto"), "1|4|https://example.org/bär.svg|#fff|auto");
check("icon_signature: ohne Steuerzeichen", DJS_Tool_App::icon_signature("1|4\n|\x00x\x7F|auto\r"), "1|4|x|auto");
check("icon_signature: hoechstens 500 Zeichen", mb_strlen(DJS_Tool_App::icon_signature(str_repeat("ä", 600))), 500);
check("icon_signature: kein UTF-8", DJS_Tool_App::icon_signature("1|\xC3|auto"), "");
check("icon_signature: leer", DJS_Tool_App::icon_signature(""), "");

// Hochgeladene Symbole, wie PHP sie in $_FILES ablegt (ein Feld djs_app_icon[Name] je Symbol)
$files = ["name" => [], "type" => [], "tmp_name" => [], "error" => [], "size" => []];
foreach ($posted as $name => $bytes) {
    $files["name"][$name] = $name . ".png";
    $files["type"][$name] = "image/png";
    $files["tmp_name"][$name] = "/tmp/php-" . $name;
    $files["error"][$name] = UPLOAD_ERR_OK;
    $files["size"][$name] = strlen($bytes);
}
$disk = [];
foreach ($posted as $name => $bytes) {
    $disk["/tmp/php-" . $name] = $bytes;
}
$read = static fn(string $tmp): ?string => $disk[$tmp] ?? null;
check("icon_uploads: kein Feld", DJS_Tool_App::icon_uploads(null, $read), null);
check("icon_uploads: kein Array", DJS_Tool_App::icon_uploads("x", $read), null);
check("icon_uploads: ohne Dateien", DJS_Tool_App::icon_uploads(["tmp_name" => []], $read), null);
check("icon_uploads: einzelne Datei statt Feld mit Namen", DJS_Tool_App::icon_uploads(["tmp_name" => "/tmp/php-x", "error" => 0, "size" => 1], $read), null);
$uploads = DJS_Tool_App::icon_uploads($files, $read);
check("icon_uploads: alle vier gelesen", $uploads, $posted);
check("icon_uploads: ergibt einen Satz", DJS_Tool_App::icon_set((array) $uploads) !== null, true);
$broken = $files;
$broken["error"]["apple-180"] = UPLOAD_ERR_INI_SIZE;
$broken["tmp_name"]["fremd"] = "/tmp/php-any-192";
$broken["size"]["fremd"] = 1;
$broken["error"]["fremd"] = UPLOAD_ERR_OK;
check("icon_uploads: Fehler und fremde Namen fallen weg", array_keys((array) DJS_Tool_App::icon_uploads($broken, $read)), ["any-192", "any-512", "maskable-512"]);
$broken = $files;
$broken["size"]["any-512"] = DJS_Tool_App::ICON_BYTES + 1;
$opened = [];
$counting = static function (string $tmp) use (&$opened, $disk): ?string {
    $opened[] = basename($tmp);
    return $disk[$tmp] ?? null;
};
check("icon_uploads: zu gross faellt weg", array_keys((array) DJS_Tool_App::icon_uploads($broken, $counting)), ["any-192", "maskable-512", "apple-180"]);
check("icon_uploads: zu gross wird gar nicht erst gelesen", $opened, ["php-any-192", "php-maskable-512", "php-apple-180"]);
check("icon_uploads: nicht hochgeladene Datei", DJS_Tool_App::icon_uploads($files, static fn(string $tmp): ?string => null), []);
$broken = $files;
unset($broken["error"]["any-192"]);
check("icon_uploads: ohne Fehlerangabe nicht", array_keys((array) DJS_Tool_App::icon_uploads($broken, $read)), ["any-512", "maskable-512", "apple-180"]);

// Website-Icon: Groessen, wie WordPress sie liefert; ein SVG hat keine
check("site_icons: PNG je Groesse", DJS_Tool_App::site_icons([192 => "https://example.org/i-192x192.png", 512 => "https://example.org/i.png"]), [
    ["https://example.org/i-192x192.png", "192x192", "image/png", "any"],
    ["https://example.org/i.png", "512x512", "image/png", "any"],
]);
check("site_icons: SVG einmal mit any", DJS_Tool_App::site_icons([192 => "https://example.org/logo.svg", 512 => "https://example.org/logo.svg"]), [["https://example.org/logo.svg", "any", "image/svg+xml", "any"]]);
check("site_icons: ohne Adresse", DJS_Tool_App::site_icons([192 => "", 512 => false]), []);
$m = DJS_Tool_App::manifest(["icons" => DJS_Tool_App::site_icons([192 => "https://example.org/logo.svg"])] + $site);
check("Manifest: SVG mit sizes any", $m["icons"], [["src" => "https://example.org/logo.svg", "sizes" => "any", "type" => "image/svg+xml"]]);

// ---------- Ladebildschirm auf iPhone und iPad ----------

// Die Liste der Bildschirme: jeder Eintrag gueltig (ein Tippfehler fiele sonst still heraus), Breite unter Hoehe
$raw = json_decode((string) file_get_contents(dirname(__DIR__) . "/functions/tools/" . DJS_Tool_App::LAUNCH_FILE), true);
$screens = DJS_Tool_App::launch_screens();
check("launch_screens: Datei ist eine Liste", is_array($raw) && array_keys($raw) === range(0, count($raw) - 1), true);
check("launch_screens: jeder Eintrag gueltig", count($screens), count((array) $raw));
check("launch_screens: jeder Eintrag nennt seine Geraete", count(array_filter((array) $raw, static fn($entry): bool => is_string($entry["devices"] ?? null) && $entry["devices"] !== "")), count((array) $raw));
check("launch_screens: iPhone 16 Pro Max dabei", in_array(["width" => 440, "height" => 956, "ratio" => 3, "landscape" => false], $screens, true), true);
check("launch_screens: iPad Pro 13\" quer und hoch", in_array(["width" => 1032, "height" => 1376, "ratio" => 2, "landscape" => true], $screens, true), true);
check("launch_screens: Unbrauchbares faellt heraus", DJS_Tool_App::launch_screens([
    ["width" => 390, "height" => 844, "ratio" => 3],
    ["width" => "390", "height" => 844, "ratio" => 3],
    ["width" => 844, "height" => 390, "ratio" => 3],
    ["width" => 390, "height" => 844, "ratio" => 5],
    ["width" => 390, "height" => 844],
    "390x844",
    null,
]), [["width" => 390, "height" => 844, "ratio" => 3, "landscape" => false]]);
check("launch_screens: keine Liste", DJS_Tool_App::launch_screens(["width" => 390]), []);

$images = DJS_Tool_App::launch_images($screens);
$landscape = count(array_filter($screens, static fn(array $screen): bool => $screen["landscape"]));
check("launch_images: hoch je Bildschirm, quer wo das Geraet quer startet", count($images), count($screens) + $landscape);
check("launch_images: jede Groesse einmal", count(array_unique(array_column($images, "size"))), count($images));
check("launch_images: iPhone 16 Pro Max", DJS_Tool_App::launch_image("1320x2868", $images), [
    "size" => "1320x2868",
    "width" => 1320,
    "height" => 2868,
    "media" => "screen and (device-width: 440px) and (device-height: 956px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)",
]);
check("launch_images: quer mit den Massen des Hochformats in der Abfrage", DJS_Tool_App::launch_image("2752x2064", $images), [
    "size" => "2752x2064",
    "width" => 2752,
    "height" => 2064,
    "media" => "screen and (device-width: 1032px) and (device-height: 1376px) and (-webkit-device-pixel-ratio: 2) and (orientation: landscape)",
]);
check("launch_images: iPhone nicht quer", DJS_Tool_App::launch_image("2868x1320", $images), null);
check("launch_images: gleiche Pixel, erste Abfrage gewinnt", DJS_Tool_App::launch_images([
    ["width" => 400, "height" => 800, "ratio" => 2, "landscape" => false],
    ["width" => 200, "height" => 400, "ratio" => 4, "landscape" => false],
]), [["size" => "800x1600", "width" => 800, "height" => 1600, "media" => "screen and (device-width: 400px) and (device-height: 800px) and (-webkit-device-pixel-ratio: 2) and (orientation: portrait)"]]);
check("launch_image: unbekannte Groesse", DJS_Tool_App::launch_image("1000x1000", $images), null);
check("launch_image: Groesse mit Anhang", DJS_Tool_App::launch_image("1320x2868\n", $images), null);
check("launch_image: leer", DJS_Tool_App::launch_image("", $images), null);

check("launch_share: 30 %", DJS_Tool_App::launch_share("30%"), 0.3);
check("launch_share: mit Leerzeichen", DJS_Tool_App::launch_share(" 80 %"), 0.8);
check("launch_share: zu klein", DJS_Tool_App::launch_share("5%"), DJS_Tool_App::LAUNCH_SHARE);
check("launch_share: 100 % ist keine Wahl", DJS_Tool_App::launch_share("100%"), DJS_Tool_App::LAUNCH_SHARE);
check("launch_share: ohne Prozent", DJS_Tool_App::launch_share("30"), DJS_Tool_App::LAUNCH_SHARE);
check("launch_share: leer", DJS_Tool_App::launch_share(""), DJS_Tool_App::LAUNCH_SHARE);

check("launch_logo: PNG bis zur laengsten erlaubten Seite", DJS_Tool_App::launch_logo($png(DJS_Tool_App::LAUNCH_EDGE, 300)), $png(DJS_Tool_App::LAUNCH_EDGE, 300));
check("launch_logo: hochkant", DJS_Tool_App::launch_logo($png(200, 900)) !== null, true);
check("launch_logo: eine Seite zu lang", DJS_Tool_App::launch_logo($png(300, DJS_Tool_App::LAUNCH_EDGE + 1)), null);
check("launch_logo: Seite 0", DJS_Tool_App::launch_logo($png(0, 100)), null);
check("launch_logo: zu gross", DJS_Tool_App::launch_logo($png(500, 500, DJS_Tool_App::LAUNCH_BYTES)), null);
check("launch_logo: GIF", DJS_Tool_App::launch_logo("GIF89a" . pack("vv", 100, 100) . str_repeat("\0", 20)), null);
check("launch_logo: leer", DJS_Tool_App::launch_logo(""), null);

$opened = [];
$reader = static function (string $tmp) use (&$opened): ?string {
    $opened[] = $tmp;
    return "inhalt:" . $tmp;
};
check("launch_upload: kein Feld", DJS_Tool_App::launch_upload(null, $reader), null);
check("launch_upload: Feld ohne Datei-Angaben", DJS_Tool_App::launch_upload(["name" => "x"], $reader), null);
check("launch_upload: gelesen", DJS_Tool_App::launch_upload(["tmp_name" => "/tmp/php-l", "error" => UPLOAD_ERR_OK, "size" => 1000], $reader), "inhalt:/tmp/php-l");
check("launch_upload: Fehler beim Hochladen", DJS_Tool_App::launch_upload(["tmp_name" => "", "error" => UPLOAD_ERR_INI_SIZE, "size" => 0], $reader), "");
check("launch_upload: ohne Fehlerangabe nicht", DJS_Tool_App::launch_upload(["tmp_name" => "/tmp/php-a", "size" => 10], $reader), "");
check("launch_upload: mehrere Dateien statt einer", DJS_Tool_App::launch_upload(["tmp_name" => ["/tmp/php-b"], "error" => [0], "size" => [10]], $reader), "");
check("launch_upload: zu gross", DJS_Tool_App::launch_upload(["tmp_name" => "/tmp/php-c", "error" => UPLOAD_ERR_OK, "size" => DJS_Tool_App::LAUNCH_BYTES + 1], $reader), "");
check("launch_upload: nur die gueltige Datei gelesen", $opened, ["/tmp/php-l"]);
check("launch_upload: nicht hochgeladen", DJS_Tool_App::launch_upload(["tmp_name" => "/tmp/php-d", "error" => UPLOAD_ERR_OK, "size" => 10], static fn(string $tmp): ?string => null), "");

$version = DJS_Tool_App::launch_version("abc", "#24262d", 0.3);
check("launch_version: 12 Zeichen", strlen($version), 12);
check("launch_version: gleich bei gleichen Angaben", DJS_Tool_App::launch_version("abc", "#24262D", 0.3), $version);
check("launch_version: anderes Logo", DJS_Tool_App::launch_version("abd", "#24262d", 0.3) !== $version, true);
check("launch_version: ohne Logo", DJS_Tool_App::launch_version("", "#24262d", 0.3) !== $version, true);
check("launch_version: anderer Hintergrund", DJS_Tool_App::launch_version("abc", "#ffffff", 0.3) !== $version, true);
check("launch_version: andere Groesse", DJS_Tool_App::launch_version("abc", "#24262d", 0.4) !== $version, true);

// Startbilder mit GD: Masse, Hintergrund, Logo mittig im Quadrat aus dem Anteil an der kuerzeren Seite
if (DJS_Tool_App::launch_supported()) {
    $image = static function (int $width, int $height, callable $paint): string {
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        $paint($canvas);
        ob_start();
        imagepng($canvas);
        return (string) ob_get_clean();
    };
    $rgb = static function (string $png, int $x, int $y): string {
        $canvas = imagecreatefromstring($png);
        $color = imagecolorsforindex($canvas, imagecolorat($canvas, $x, $y));
        return sprintf("#%02x%02x%02x", $color["red"], $color["green"], $color["blue"]);
    };
    // Rotes Querformat 100 x 50, ganz deckend
    $wide = $image(100, 50, static fn($canvas) => imagefilledrectangle($canvas, 0, 0, 99, 49, imagecolorallocate($canvas, 255, 0, 0)));
    $screen = DJS_Tool_App::launch_png(1000, 2000, "#24262d", $wide, 0.3);
    $info = getimagesizefromstring((string) $screen);
    check("launch_png: Groesse", [$info[0], $info[1], $info[2]], [1000, 2000, IMAGETYPE_PNG]);
    check("launch_png: Hintergrund in der Ecke", $rgb((string) $screen, 0, 0), "#24262d");
    check("launch_png: Hintergrund am Rand unten rechts", $rgb((string) $screen, 999, 1999), "#24262d");
    // 30 % von 1000 = 300 px breit, 150 hoch, mittig: x 350-649, y 925-1074
    check("launch_png: Logo in der Mitte", $rgb((string) $screen, 500, 1000), "#ff0000");
    check("launch_png: Logo reicht nach links bis 350", [$rgb((string) $screen, 345, 1000), $rgb((string) $screen, 355, 1000)], ["#24262d", "#ff0000"]);
    check("launch_png: Logo reicht nach rechts bis 650", [$rgb((string) $screen, 645, 1000), $rgb((string) $screen, 655, 1000)], ["#ff0000", "#24262d"]);
    check("launch_png: Logo oben und unten", [$rgb((string) $screen, 500, 920), $rgb((string) $screen, 500, 930), $rgb((string) $screen, 500, 1070), $rgb((string) $screen, 500, 1080)], ["#24262d", "#ff0000", "#ff0000", "#24262d"]);
    // Quer: der Anteil gilt fuer die kuerzere Seite (Hoehe 1000)
    $across = (string) DJS_Tool_App::launch_png(2000, 1000, "#24262d", $wide, 0.3);
    check("launch_png: quer an der Hoehe gemessen", [$rgb($across, 845, 500), $rgb($across, 855, 500), $rgb($across, 1145, 500), $rgb($across, 1155, 500)], ["#24262d", "#ff0000", "#ff0000", "#24262d"]);
    // Durchsichtige Stellen zeigen den Hintergrund
    $half = $image(100, 100, static fn($canvas) => imagefilledrectangle($canvas, 50, 0, 99, 99, imagecolorallocate($canvas, 0, 0, 255)));
    $screen = (string) DJS_Tool_App::launch_png(1000, 1000, "#fff", $half, 0.5);
    check("launch_png: durchsichtig zeigt den Hintergrund", [$rgb($screen, 400, 500), $rgb($screen, 600, 500)], ["#ffffff", "#0000ff"]);
    check("launch_png: ohne Logo nur der Hintergrund", [$rgb((string) DJS_Tool_App::launch_png(300, 600, "#112233", "", 0.3), 150, 300)], ["#112233"]);
    check("launch_png: kaputtes Logo, nur der Hintergrund", $rgb((string) DJS_Tool_App::launch_png(300, 600, "#112233", "kein Bild", 0.3), 150, 300), "#112233");
    check("launch_png: ungueltige Farbe wird Weiss", $rgb((string) DJS_Tool_App::launch_png(10, 20, "rot", "", 0.3), 5, 10), "#ffffff");
    check("launch_png: keine Flaeche", DJS_Tool_App::launch_png(0, 100, "#fff", "", 0.3), null);
} else {
    echo "Hinweis: GD fehlt - launch_png nicht geprueft\n";
}

echo "\n$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
