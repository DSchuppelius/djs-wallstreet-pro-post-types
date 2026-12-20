<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : guide-text.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer DJS_Guide_Text (Schritte, Benoetigtes, Werte und Tools aus dem Inhalt eines Beitrags):
 *   php tests/guide-text.test.php
 * Die Gliederungen stammen aus echten Beitraegen, die Texte sind gekuerzt.
 */

PHP_SAPI === "cli" or die("Nur auf der Kommandozeile.");
define("ABSPATH", __DIR__ . "/");
require dirname(__DIR__) . "/functions/guides/class-guide-text.php";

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
$names = static fn(array $guide): array => array_column($guide["steps"], "name");
// Baut einen Beitrag: "2 Titel" wird <h2>Titel</h2><p>Text zu Titel</p>
$post = static function (string ...$headings): string {
    $html = "<p>Einleitung</p>";
    foreach ($headings as $heading) {
        [$level, $title] = explode(" ", $heading, 2);
        $html .= "\n<h$level>$title</h$level>\n<p>Text zu " . strip_tags($title) . "</p>";
    }
    return $html;
};

/* ---------- Welche Ueberschriften Schritte sind ---------- */

foreach ([
    "nummeriert, danach ein Abschnitt ohne Nummer" => [["2 1. Bestand", "2 2. Zone anlegen", "2 Was Sie zu Kosten wissen sollten"], ["Bestand", "Zone anlegen"], ["Was Sie zu Kosten wissen sollten"]],
    "Schritt 1: und Nummern unter einer Ueberschrift" => [["2 Anleitung", "3 Schritt 1: Version pruefen", "3 Schritt 2: Update", "2 Fazit"], ["Version pruefen", "Update"], []],
    "ohne Nummern die oberste Ebene" => [["2 Durchführung", "3 Abmanteln", "2 Montage"], ["Durchführung", "Montage"], []],
    "nur eine Ueberschrift oben: die Ebene darunter" => [["2 So geht es", "3 Aufheizen", "3 Messen", "3 Rechnen"], ["Aufheizen", "Messen", "Rechnen"], []],
    "Werkzeug, Schwaechen und Fazit zaehlen nicht" => [["2 Werkzeug", "3 Ohne Spezialwerkzeug", "2 Durchführung", "2 Montage", "2 Schwächen dieser Module", "2 Fazit: lohnt sich"], ["Durchführung", "Montage"], ["Schwächen dieser Module", "Fazit: lohnt sich"]],
    "Unterpunkte von Voraussetzungen sind keine Schritte" => [["2 Voraussetzungen", "3 Versionen", "3 Pakete", "2 Installation"], [], []],
    "es sei denn, sie tragen eine Nummer" => [["2 Voraussetzungen", "3 Schritt 1: Dienst starten", "3 Schritt 2: Update laden", "2 Häufige Probleme"], ["Dienst starten", "Update laden"], []],
    "Hinweis dazwischen gehoert zum Schritt davor" => [["2 Anlegen", "2 Hinweis", "2 Testen"], ["Anlegen", "Testen"], ["Hinweis"]],
    "ein Schritt ist noch keine Anleitung" => [["2 Installation", "2 Fazit"], [], []],
    "englisch" => [["2 What you need", "2 Step 1: Back up", "2 Step 2 - Switch", "2 Conclusion"], ["Back up", "Switch"], ["Conclusion"]],
    "Werkzeug bereitlegen ist ein Schritt, Werkzeug nicht" => [["2 Werkzeug bereitlegen", "2 Rohr kuerzen", "2 Material und Werkzeug"], ["Werkzeug bereitlegen", "Rohr kuerzen"], ["Material und Werkzeug"]],
    "Klasse no-step" => [["2 Anlegen", "2 Testen", "2 Aufräumen"], ["Anlegen", "Testen", "Aufräumen"], []],
] as $name => [$headings, $steps, $skipped]) {
    $guide = DJS_Guide_Text::split($post(...$headings));
    check("Schritte: $name", $names($guide), $steps);
    if ($steps) {
        check("Uebergangen: $name", $guide["skipped"], $skipped);
    }
}
$guide = DJS_Guide_Text::split('<h2>Anlegen</h2><p>a</p><h2 class="wp-block-heading no-step">Randnotiz</h2><p>b</p><h2>Testen</h2>');
check("Schritte: Klasse no-step nimmt eine Ueberschrift aus", [$names($guide), $guide["steps"][0]["html"]], [["Anlegen", "Testen"], "<p>a</p><h2 class=\"wp-block-heading no-step\">Randnotiz</h2><p>b</p>"]);

// Die Ebene laesst sich festlegen
$html = $post("2 Server", "3 Installieren", "3 Einrichten", "2 Arbeitsplatz", "3 Verbinden");
check("Ebene: erkannt", $names(DJS_Guide_Text::split($html)), ["Server", "Arbeitsplatz"]);
$guide = DJS_Guide_Text::split($html, 3);
check("Ebene: festgelegt", $names($guide), ["Installieren", "Einrichten", "Verbinden"]);
check("Teile: die Ueberschrift darueber und ihr Text stehen beim naechsten Schritt", [$guide["steps"][2]["part"], $guide["steps"][2]["lead"], $guide["steps"][1]["html"]],
    ["Arbeitsplatz", "<p>Text zu Arbeitsplatz</p>", "<p>Text zu Einrichten</p>"]);
check("Ebene: ohne solche Ueberschriften keine Schritte", $names(DJS_Guide_Text::split($html, 4)), []);

/* ---------- Nummern ---------- */

foreach ([
    "1. Titel" => "Titel", "12) Titel" => "Titel", "Schritt 3: Titel" => "Titel", "Schritt 3 – Titel" => "Titel", "Step 4. Title" => "Title", "3 - Titel" => "Titel", "2️⃣ Titel" => "Titel",
    "<strong>1. Titel</strong>" => "Titel", "&nbsp;1.&nbsp;Titel" => "Titel",
    "3.5 mm Klinke" => "3.5 mm Klinke", "10 Gbit einrichten" => "10 Gbit einrichten", "2024: ein Jahr" => "2024: ein Jahr", "Teilen und herrschen" => "Teilen und herrschen",
] as $heading => $expected) {
    $guide = DJS_Guide_Text::split("<h2>$heading</h2><p>a</p><h2>" . ($heading === $expected ? "Anderes" : "9. Anderes") . "</h2><p>b</p>");
    check("Nummer: $heading", $names($guide)[0] ?? "", $expected);
}
$guide = DJS_Guide_Text::split("<h2><strong>1. <em>Alt</em> sichern</strong></h2><p>a</p><h2>2. Neu</h2>");
check("Titel: Auszeichnung bleibt, Nummer faellt weg", $guide["steps"][0]["title"], "<strong><em>Alt</em> sichern</strong>");
check("Titel: eine Nummer allein bleibt stehen", $names(DJS_Guide_Text::split("<h2>Schritt 1</h2><p>a</p><h2>Schritt 2</h2>")), ["Schritt 1", "Schritt 2"]);

/* ---------- Nichts geht verloren ---------- */

$html = $post("2 Werkzeug", "2 Überblick", "2 1. Sägen", "3 Tipp", "2 Zwischenruf", "2 2. Leimen", "2 Fazit");
$guide = DJS_Guide_Text::split($html);
$whole = $guide["intro"] . $guide["needs"]["title"] . $guide["needs"]["html"];
foreach ($guide["steps"] as $step) {
    $whole .= $step["part"] . $step["lead"] . $step["title"] . $step["html"];
}
$whole .= $guide["outro"];
$words = static function (string $html): array {
    $words = preg_split('~\s+~u', trim(strip_tags(str_replace("<", " <", $html))));
    sort($words);
    return $words;
};
check("Vollstaendig: jedes Wort kommt genau einmal vor (ohne die Nummern)", $words(preg_replace("~\d\. ~", "", $whole)), $words(preg_replace("~\d\. ~", "", $html)));
check("Benoetigtes: Titel und Inhalt", [$guide["needs"]["title"], $guide["needs"]["html"]], ["Werkzeug", "<p>Text zu Werkzeug</p>"]);
check("Einleitung: ohne das Benoetigte, mit dem Ueberblick", DJS_Guide_Text::plain($guide["intro"]), "Einleitung Überblick Text zu Überblick");
check("Schluss", DJS_Guide_Text::plain($guide["outro"]), "Fazit Text zu Fazit");
$plain = "<p>Nur Text</p><h2>Werkzeug</h2><ul><li>Säge</li></ul>";
$guide = DJS_Guide_Text::split($plain);
check("Ohne Schritte bleibt der Text ganz", [$guide["intro"], $guide["needs"], $guide["steps"], $guide["outro"]], [$plain, null, [], ""]);
check("Leerer Text", DJS_Guide_Text::split("")["steps"], []);

$guide = DJS_Guide_Text::split("<p>Vorab</p><h2>So geht es</h2>\n<h3>1. A</h3><p>a</p><h3>2. B</h3><p>b</p>");
check("Teile: eine leere Ueberschrift ueber dem ersten Schritt wird sein Teil", [$guide["intro"], $guide["steps"][0]["part"]], ["<p>Vorab</p>", "So geht es"]);

/* ---------- Aufbau des HTML ---------- */

$guide = DJS_Guide_Text::split('<div class="entry"><section><h2>A</h2><p>a</p><h2>B</h2><p>b</p></section></div>');
check("Kasten um alles ist keine Grenze", [$names($guide), $guide["steps"][1]["html"]], [["A", "B"], "<p>b</p>"]);
$guide = DJS_Guide_Text::split('<h2>A</h2><div class="columns"><h2>In einer Spalte</h2></div><h2>B</h2><details><summary>Mehr</summary><h2>Darin</h2></details>');
check("Ueberschriften in Spalten oder Klappen sind keine Schritte", [$names($guide), $guide["steps"][0]["html"]], [["A", "B"], '<div class="columns"><h2>In einer Spalte</h2></div>']);
$guide = DJS_Guide_Text::split("<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">A</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>a</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:heading {\"level\":2} -->\n<h2 class=\"wp-block-heading\">B</h2>\n<!-- /wp:heading -->");
check("Gespeicherter Text aus dem Block-Editor", [$names($guide), $guide["steps"][0]["html"], $guide["steps"][1]["html"]], [["A", "B"], "<!-- wp:paragraph -->\n<p>a</p>\n<!-- /wp:paragraph -->", ""]);
check("Ein Kommentar mit Ueberschrift zaehlt nicht", $names(DJS_Guide_Text::split("<h2>A</h2><!-- <h2>Alt</h2> --><h2>B</h2>")), ["A", "B"]);
check("Ueberzaehliges </div> stoert nicht", $names(DJS_Guide_Text::split("</div><h2>A</h2></div><h2>B</h2>")), ["A", "B"]);

/* ---------- Kennungen ---------- */

$one = DJS_Guide_Text::split($post("2 1. Sichern", "2 2. Testen", "2 3. Testen"));
$two = DJS_Guide_Text::split($post("2 1. Planen", "2 2. Sichern", "2 3. Testen", "2 4. Testen"));
$keys = static fn(array $guide): array => array_column($guide["steps"], "key");
check("Kennung: haengt am Titel, nicht am Platz", array_slice($keys($two), 1), $keys($one));
check("Kennung: gleiche Titel bleiben unterscheidbar", count(array_unique($keys($one))), 3);

/* ---------- Werte zum Notieren ---------- */

[$html, $values] = DJS_Guide_Text::values("<p>Text</p>\n<p><strong>Notieren:</strong> Neue IP-Adresse; Gültig bis (Datum); Rest in mm (Zahl); Farbschema (T568A / T568B); Anbieter (bisher)</p>\n<p>Weiter</p>");
check("Werte: der Absatz verlaesst den Text", $html, "<p>Text</p>\n\n<p>Weiter</p>");
check("Werte: Namen, Arten und Auswahl", array_map(static fn(array $v): array => [$v["label"], $v["type"], $v["choices"]], $values), [
    ["Neue IP-Adresse", "text", []], ["Gültig bis", "date", []], ["Rest in mm", "number", []], ["Farbschema", "choice", ["T568A", "T568B"]], ["Anbieter (bisher)", "text", []],
]);
check("Werte: auch je Zeile, auch englisch", array_column(DJS_Guide_Text::values("<p>Note down:<br />New IP<br>Expires (date)</p>")[1], "type"), ["text", "date"]);
check("Werte: im gespeicherten Block", DJS_Guide_Text::values("<!-- wp:paragraph -->\n<p>Notieren: Port</p>\n<!-- /wp:paragraph -->")[0], "");
check("Werte: mitten im Satz ist es keiner", DJS_Guide_Text::values("<p>Bitte notieren: den Port</p>")[1], []);
check("Werte: ohne Namen keiner", DJS_Guide_Text::values("<p>Notieren: ; (Datum)</p>")[1], []);

/* ---------- Bild ---------- */

$figure = '<figure class="wp-block-image"><a href="gross.jpg"><img src="a.jpg" alt=""></a><figcaption>Dose</figcaption></figure>';
check("Bild: allein im Absatz kommt es neben den Text", DJS_Guide_Text::image("<p>a</p>$figure<p>b</p>"), ["<p>a</p><p>b</p>", $figure]);
check("Bild: klassischer Absatz", DJS_Guide_Text::image('<p>a</p><p><img src="a.jpg"></p>'), ["<p>a</p>", '<img src="a.jpg">']);
check("Bild: mit Bildunterschrift im klassischen Editor", DJS_Guide_Text::image('<div class="wp-caption"><img src="a.jpg"><p class="wp-caption-text">Dose</p></div><p>a</p>'), ["<p>a</p>", '<div class="wp-caption"><img src="a.jpg"><p class="wp-caption-text">Dose</p></div>']);
foreach (["zwei Bilder" => "<p><img src=a></p><p><img src=b></p>", "im Satz" => "<p>Hier <img src=a> steht es</p>", "in einer Tabelle" => "<table><tr><td><p><img src=a></p></td></tr></table>", "neben einem Video" => "<p><img src=a></p><iframe></iframe>"] as $name => $html) {
    check("Bild: bleibt stehen - $name", DJS_Guide_Text::image($html), [$html, ""]);
}

/* ---------- Links und Tools ---------- */

check("Links: aus Text, eingefuegter Adresse und Einbettung", DJS_Guide_Text::links("<p><a class=\"x\" href='/toolbox/a/?b=1&amp;c=2'>A</a> <a href=\"#oben\">oben</a></p>\nhttps://seite.example/toolbox/b/\n<!-- wp:embed {\"url\":\"https:\\/\\/seite.example\\/toolbox\\/c\\/\"} -->"),
    ["/toolbox/a/?b=1&c=2", "https://seite.example/toolbox/b/", "https://seite.example/toolbox/c/"]);
$known = static fn(string $url): bool => str_contains($url, "/toolbox/");
$embed = '<blockquote class="wp-embedded-content" data-secret="x"><a href="https://s.example/toolbox/a/">A</a></blockquote><iframe class="wp-embedded-content" src="https://s.example/toolbox/a/embed/#?secret=x"></iframe>';
foreach ([
    "Absatz nur mit dem Link" => ['<p>a</p><p><a href="/toolbox/a/">Zum Tool</a>.</p>', "<p>a</p>"],
    "Absatz mit Text darum" => ['<p>Dazu das <a href="/toolbox/a/">Tool</a> nutzen</p>', '<p>Dazu das <a href="/toolbox/a/">Tool</a> nutzen</p>'],
    "anderer Link" => ['<p><a href="/kontakt/">Kontakt</a></p>', '<p><a href="/kontakt/">Kontakt</a></p>'],
    "Einbettung als Block" => ['<p>a</p><figure class="wp-block-embed is-type-wp-embed"><div class="wp-block-embed__wrapper">' . $embed . "</div></figure>", "<p>a</p>"],
    "Einbettung im klassischen Text" => ["<p>a</p>$embed", "<p>a</p>"],
    "eingefuegte Adresse" => ["<p>a</p>\nhttps://s.example/toolbox/a/\n", "<p>a</p>"],
] as $name => [$html, $expected]) {
    check("Tool-Link: $name", DJS_Guide_Text::without_lone_links($html, $known), $expected);
}

/* ---------- Laufzettel ---------- */

check("Liste: Text der Eintraege", DJS_Guide_Text::items("<ul><li>Säge</li><li>Leim<ul><li>Holzleim</li></ul></li></ul>"), ["Säge", "Leim", "Holzleim"]);
check("Laufzettel: Text, Liste und Befehl ohne Bild und Tabelle", DJS_Guide_Text::brief("<p>Kurz.</p><figure><img src=a><figcaption>B</figcaption></figure><table><tr><td>T</td></tr></table><ul><li>a</li><li>b</li></ul><pre><code>apt update &amp;&amp; x</code></pre>"), [
    ["type" => "text", "text" => "Kurz."], ["type" => "list", "items" => ["a", "b"]], ["type" => "code", "text" => "apt update && x"],
]);
check("Laufzettel: Zwischenueberschrift nur, wenn etwas folgt", DJS_Guide_Text::brief("<p>A.</p><h3>Wenn es <em>klemmt</em></h3><p>B.</p><h3>Leer</h3>"),
    [["type" => "text", "text" => "A."], ["type" => "head", "text" => "Wenn es klemmt"], ["type" => "text", "text" => "B."]]);
// Auf Papier fehlte sonst die halbe Anweisung, bei einem Schritt aus einer langen Liste die ganze
$long = trim(str_repeat("Ein Satz mit einer Anweisung. ", 60));
check("Laufzettel: langer Text steht ganz da", DJS_Guide_Text::brief("<p>$long</p><p>Zum Schluss: Version 1:9.2 pruefen.</p>"),
    [["type" => "text", "text" => $long], ["type" => "text", "text" => "Zum Schluss: Version 1:9.2 pruefen."]]);
check("Laufzettel: lange Liste steht ganz da", count(DJS_Guide_Text::brief("<ol>" . str_repeat("<li>$long</li>", 12) . "</ol>")[0]["items"]), 12);
check("Laufzettel: Hinweis steht da, die Vorschau einer eingebetteten Seite nicht",
    DJS_Guide_Text::brief('<blockquote class="wp-block-quote"><p><strong>Hinweis:</strong> Erst sichern.</p></blockquote><blockquote class="wp-embedded-content"><p><a href="https://x.example/">X</a></p></blockquote>'),
    [["type" => "text", "text" => "Hinweis: Erst sichern."]]);
$lines = static fn(int $n): string => implode("\n", array_map(static fn(int $i): string => "zeile $i", range(1, $n)));
check("Laufzettel: Einstellungen bis 15 Zeilen, keine langen Ausgaben", DJS_Guide_Text::brief("<pre>" . $lines(15) . "</pre><pre>" . $lines(16) . "</pre>"),
    [["type" => "code", "text" => $lines(15)]]);
check("Ebene der Schritte", [DJS_Guide_Text::split("<h3>A</h3><h3>B</h3>")["level"], DJS_Guide_Text::split("<p>x</p>")["level"]], [3, 0]);
check("Kuerzen: endet mit einem Satz", [mb_strlen(DJS_Guide_Text::shorten($long, 420)) <= 420, str_ends_with(DJS_Guide_Text::shorten($long, 420), "Anweisung.")], [true, true]);
check("Kuerzen: ohne Satzende am Wort", DJS_Guide_Text::shorten("Donaudampfschiff fährt heute", 22), "Donaudampfschiff …");

echo "$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
