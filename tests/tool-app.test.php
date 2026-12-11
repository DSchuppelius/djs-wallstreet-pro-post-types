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

echo "\n$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
