<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : solution-text.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer DJS_Solution_Text (Beitraege in Felder zerlegen): php tests/solution-text.test.php
 *   - Beschriftete Absaetze wandern in die Felder, alles andere bleibt Zeichen fuer Zeichen
 *   - Nichts geht verloren: Absaetze mit Links oder Bildern bleiben stehen, Befehlsbloecke sind tabu
 *   - Umkehrung: aus Feldern und Inhalt werden wieder Absaetze, die sich gleich zerlegen lassen
 *   - Fehlercodes im Text; Ausgabe maskiert
 */

PHP_SAPI === "cli" or die("Nur auf der Kommandozeile.");
define("ABSPATH", __DIR__ . "/");
require dirname(__DIR__) . "/functions/solutions/class-solution-text.php";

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

/* ---------- Gegliederte Beitraege ---------- */

$structured = <<<'HTML'
<p class="wp-block-paragraph"><strong>Meldung:</strong> Der Druckauftrag wird gesendet, aber nicht gedruckt. Fehler <code>0x00000709</code>.</p>

<p class="wp-block-paragraph"><strong>Ursache</strong>: Ein Update verlangt RPC über benannte Pipes.</p>

<p class="wp-block-paragraph"><strong>Lösung:</strong> Den Wert RpcUseNamedPipeProtocol auf 1 setzen. Danach die Warteschlange neu starten:</p>

<pre class="wp-block-code"><code>Restart-Service Spooler</code></pre>

<p class="wp-block-paragraph"><strong>Hinweis:</strong> Nur auf Geräten setzen,<br>die den Fehler zeigen.</p>

<p class="wp-block-paragraph">Quelle: <a href="https://learn.microsoft.com/de-de/a?b=1&amp;c=2">Microsoft Learn &#8211; Drucken</a></p>
HTML;
$split = DJS_Solution_Text::split($structured);
check("Gegliedert: Felder", $split["fields"], [
    "message" => "Der Druckauftrag wird gesendet, aber nicht gedruckt. Fehler `0x00000709`.",
    "cause" => "Ein Update verlangt RPC über benannte Pipes.",
    "fix" => "Den Wert RpcUseNamedPipeProtocol auf 1 setzen.",
    "note" => "Nur auf Geräten setzen,\ndie den Fehler zeigen.",
    "source_name" => "Microsoft Learn – Drucken",
    "source_url" => "https://learn.microsoft.com/de-de/a?b=1&c=2",
]);
check("Gegliedert: Im Inhalt bleiben die Schritte", $split["content"],
    '<p class="wp-block-paragraph">Den Wert RpcUseNamedPipeProtocol auf 1 setzen. Danach die Warteschlange neu starten:</p>' . "\n\n"
    . '<pre class="wp-block-code"><code>Restart-Service Spooler</code></pre>');

$blocks = "<!-- wp:paragraph -->\n<p><b>Problem:</b> Outlook startet nicht.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Text</p>\n<!-- /wp:paragraph -->";
check("Block-Editor: der ganze Block geht", DJS_Solution_Text::split($blocks), [
    "fields" => ["message" => "Outlook startet nicht."],
    "content" => "<!-- wp:paragraph -->\n<p>Text</p>\n<!-- /wp:paragraph -->",
]);

$classic = "Meldung: ERR_X\n\nUrsache: Cache voll.\n\nEin Absatz ohne Beschriftung.\r\n\r\nLösung: Cache leeren.";
check("Ohne <p>: Leerzeilen trennen", DJS_Solution_Text::split($classic), [
    "fields" => ["message" => "ERR_X", "cause" => "Cache voll.", "fix" => "Cache leeren."],
    "content" => "Ein Absatz ohne Beschriftung.\r\n\r\nCache leeren.",
]);

check("Lösung steht schon ganz im Feld: kein doppelter Inhalt", DJS_Solution_Text::split("<p><strong>Lösung:</strong> Neu starten.</p>"), [
    "fields" => ["fix" => "Neu starten."], "content" => "",
]);
check("Überschrift ohne Text faellt weg", DJS_Solution_Text::split("<p><strong>Lösung in Kurzform:</strong></p>\n<ol><li>A</li></ol>"), [
    "fields" => [], "content" => "<ol><li>A</li></ol>",
]);
check("Zusatz der Beschriftung bleibt lesbar", DJS_Solution_Text::split("<p><strong>Lösung laut Microsoft:</strong> Recht vergeben. Dann warten:</p>\n<ol><li>A</li></ol>"), [
    "fields" => ["fix" => "Recht vergeben."],
    "content" => "<p><strong>Lösung laut Microsoft:</strong> Recht vergeben. Dann warten:</p>\n<ol><li>A</li></ol>",
]);
check("Nur der erste Absatz je Beschriftung", DJS_Solution_Text::split("<p>Hinweis: eins</p><p>Hinweis: zwei</p>"), [
    "fields" => ["note" => "eins"], "content" => "<p>Hinweis: zwei</p>",
]);
check("Einleitung mit Doppelpunkt wird ein Satz", DJS_Solution_Text::split("<p>Lösung: Diese Befehle ausführen:</p><pre>a</pre>")["fields"]["fix"], "Diese Befehle ausführen.");
$long = trim(str_repeat("Wort ", 120));
$fix = DJS_Solution_Text::split("<p>Lösung: $long</p>")["fields"]["fix"];
check("Langer Satz: an einer Wortgrenze gekuerzt", [mb_strlen($fix) <= 260, str_ends_with($fix, "Wort …")], [true, true]);

/* ---------- Nichts geht verloren ---------- */

$free = "<h2>Einleitung</h2>\n\n\n\n<p>Nach dem Update: alles neu.</p>\n<p>Das Problem tritt oft auf.</p>\n";
check("Ohne Beschriftungen bleibt der Inhalt, wie er ist", DJS_Solution_Text::split($free), ["fields" => [], "content" => $free]);
$linked = '<p><strong>Ursache:</strong> Siehe <a href="https://example.org/">hier</a>.</p>';
check("Absatz mit Link: Feld gefuellt, Absatz bleibt", DJS_Solution_Text::split($linked), ["fields" => ["cause" => "Siehe hier."], "content" => $linked]);
$sources = '<p>Quelle: <a href="https://a.example/">A</a> und <a href="https://b.example/">B</a></p>';
check("Zwei Quellen: Absatz bleibt", DJS_Solution_Text::split($sources), ["fields" => ["source_name" => "A", "source_url" => "https://a.example/"], "content" => $sources]);
$script = '<p>Quelle: <a href="javascript:alert(1)">A</a></p>';
check("Quelle nur mit http(s)", DJS_Solution_Text::split($script), ["fields" => [], "content" => $script]);

$pre = "Ursache: voll\n\n<pre>Ausgabe\n\nHinweis: Teil der Ausgabe\n\nEnde</pre>\n\nText";
check("Befehlsblock ohne <p>: unangetastet", DJS_Solution_Text::split($pre), [
    "fields" => ["cause" => "voll"], "content" => "<pre>Ausgabe\n\nHinweis: Teil der Ausgabe\n\nEnde</pre>\n\nText",
]);
$pre = "<p>Text</p><pre>&lt;p&gt;\n<p>Meldung: x</p></pre>";
check("Befehlsblock mit <p>: unangetastet", DJS_Solution_Text::split($pre), ["fields" => [], "content" => $pre]);
check("Nur ein Befehlsblock", DJS_Solution_Text::split("<pre>Meldung: x</pre>"), ["fields" => [], "content" => "<pre>Meldung: x</pre>"]);
check("Leerer Inhalt", DJS_Solution_Text::split(""), ["fields" => [], "content" => ""]);

/* ---------- Umkehrung ---------- */

$fields = [
    "message" => "Fehler <0x1> & \"mehr\"\nzweite Zeile",
    "cause" => "Der Dienst `spooler` hängt.",
    "fix" => "Dienst `spooler` neu starten. Danach drucken.",
    "note" => "Nur als Administrator.",
    "source_name" => "Seite \"A\" & B",
    "source_url" => "https://example.org/?a=1&b=2",
];
$content = "<ol>\n<li>Schritt</li>\n</ol>\n\n<pre>net stop spooler</pre>";
$joined = DJS_Solution_Text::join($fields, $content);
check("Zurück: Inhalt unveraendert dabei", str_contains($joined, "\n\n" . $content . "\n\n"), true);
check("Zurück: maskiert", str_contains($joined, "Fehler &lt;0x1&gt; &amp; &quot;mehr&quot;<br>\nzweite Zeile"), true);
check("Zurück: Befehle als <code>", str_contains($joined, "Dienst <code>spooler</code> neu starten."), true);
$again = DJS_Solution_Text::split($joined);
ksort($again["fields"]);
$expected = $fields;
ksort($expected);
check("Zurück und wieder her: dieselben Felder", $again["fields"], $expected);
check("Zurück und wieder her: derselbe Inhalt", $again["content"], $content);
check("Zurück: ohne Felder nur der Inhalt", DJS_Solution_Text::join([], $content), $content);
check("Zurück: Quelle ohne Adresse", DJS_Solution_Text::join(["source_name" => "Buch"], ""), "<p>Quelle: Buch</p>");

/* ---------- Fehlercodes ---------- */

foreach ([
    ["Fehler 0x80070005 und 0X80070005", ["0x80070005"]],
    ["net::ERR_CONTENT_DECODING_FAILED", ["ERR_CONTENT_DECODING_FAILED"]],
    ["unter HKEY_CLASSES_ROOT und HKEY_LOCAL_MACHINE", []],
    ["DFS: Ereignis 4012 beheben", ["Ereignis 4012"]],
    ["Event-ID: 1003", ["Ereignis 1003"]],
    ["HTTP-Fehler 502 und HTTP 404", ["HTTP 502", "HTTP 404"]],
    ["HTTP 200", []],
    ["550 5.7.1 Relaying denied", ["550 5.7.1"]],
    ["am 12.5.2024 um 10.15", []],
    ["", []],
] as [$text, $codes]) {
    check("Codes: $text", DJS_Solution_Text::codes($text), $codes);
}

/* ---------- Ausgabe ---------- */

check("format: maskiert", DJS_Solution_Text::format('<img src=x onerror="alert(1)"> `<b>` \'x\''), '&lt;img src=x onerror=&quot;alert(1)&quot;&gt; <code>&lt;b&gt;</code> &#039;x&#039;');
check("format: Zeilenumbruch und einzelner Backtick", DJS_Solution_Text::format("a ` b\r\nc"), "a ` b<br>\nc");
check("unmark: eine Zeile ohne Backticks", DJS_Solution_Text::unmark(" `a`\n b "), "a b");
check("plain: Blockenden trennen, Skripte weg", DJS_Solution_Text::plain("<li>a</li><li>b&nbsp;&amp; c</li><script>x</script><!-- y -->"), "a b & c");

echo "$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
