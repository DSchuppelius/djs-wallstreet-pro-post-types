<?php
/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : tool-numbers.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer DJS_Tool_Numbers (Werkzeuge > Zahlen in Tools), ohne WordPress: php tests/tool-numbers.test.php
 */

PHP_SAPI === "cli" or die("Nur auf der Kommandozeile.");
// Die Plugin-Dateien brechen ohne WordPress ab (ABSPATH-Waechter) - der Test laedt sie ohne.
defined("ABSPATH") or define("ABSPATH", __DIR__ . "/");

require dirname(__DIR__) . "/functions/tools/class-tool-numbers.php";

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

function file_with(array $tools): string {
    return json_encode(["format" => DJS_Tool_Numbers::FORMAT, "tools" => $tools]);
}

// ---------- Datei lesen ----------
check("kein JSON", DJS_Tool_Numbers::read("{kaputt"), ["error" => "json"]);
check("falsches Format", DJS_Tool_Numbers::read(json_encode(["format" => "x", "tools" => []])), ["error" => "format"]);
check("keine Tools", DJS_Tool_Numbers::read(file_with([])), ["error" => "empty"]);
check("Anzahl 0", DJS_Tool_Numbers::read(file_with(["a" => [["old" => "x", "new" => "y", "count" => 0]]])), ["error" => "pair", "tool" => "a", "pair" => 1]);
check("Anzahl als Text", DJS_Tool_Numbers::read(file_with(["a" => [["old" => "x", "new" => "y", "count" => "1"]]])), ["error" => "pair", "tool" => "a", "pair" => 1]);
check("leerer alter Text", DJS_Tool_Numbers::read(file_with(["a" => [["old" => "", "new" => "y", "count" => 1]]])), ["error" => "pair", "tool" => "a", "pair" => 1]);
check("alt gleich neu", DJS_Tool_Numbers::read(file_with(["a" => [["old" => "x", "new" => "x", "count" => 1]]])), ["error" => "pair", "tool" => "a", "pair" => 1]);
check("neuer Text beendet das Skript", DJS_Tool_Numbers::read(file_with(["a" => [["old" => "x", "new" => "y</SCRIPT>", "count" => 1]]])), ["error" => "pair", "tool" => "a", "pair" => 1]);
check("neuer Text oeffnet ein Skript", DJS_Tool_Numbers::read(file_with(["a" => [["old" => "x", "new" => "<script src=x>", "count" => 1]]])), ["error" => "pair", "tool" => "a", "pair" => 1]);
check("neuer Text beginnt einen Kommentar", DJS_Tool_Numbers::read(file_with(["a" => [["old" => "x", "new" => "<!--", "count" => 1]]])), ["error" => "pair", "tool" => "a", "pair" => 1]);
check("Name mit Zeichen ausserhalb eines Slugs", DJS_Tool_Numbers::read(file_with(["../a" => [["old" => "x", "new" => "y", "count" => 1]]])), ["error" => "pair", "tool" => "../a", "pair" => 0]);
check("zweite Ersetzung fehlerhaft", DJS_Tool_Numbers::read(file_with(["a" => [["old" => "x", "new" => "y", "count" => 1], ["old" => "z"]]])), ["error" => "pair", "tool" => "a", "pair" => 2]);
check(
    "gueltige Datei",
    DJS_Tool_Numbers::read(file_with(["zins-rechner" => [["old" => "a<b", "new" => "c<d", "count" => 2]]])),
    ["tools" => ["zins-rechner" => [["a<b", "c<d", 2]]]]
);

// ---------- Anwenden ----------
$content = "<p>f(x,2).replace(\",0\",\"\") steht auch im Text</p>\n<script>var a=f(x,2).replace(\",0\",\"\");</script>\n"
    . "<p>dazwischen</p><script type=\"text/javascript\">var b=f(y,2).replace(\",0\",\"\")+f(x,2).replace(\",0\",\"\");</script>";
$pairs = [["f(x,2).replace(\",0\",\"\")", "djsNumber.stripIfInteger(f(x,2))", 2], ["f(y,2).replace(\",0\",\"\")", "djsNumber.stripIfInteger(f(y,2))", 1]];
$result = DJS_Tool_Numbers::apply($content, $pairs);
check(
    "nur in Skripten, alle Vorkommen",
    $result["content"] ?? null,
    "<p>f(x,2).replace(\",0\",\"\") steht auch im Text</p>\n<script>var a=djsNumber.stripIfInteger(f(x,2));</script>\n"
        . "<p>dazwischen</p><script type=\"text/javascript\">var b=djsNumber.stripIfInteger(f(y,2))+djsNumber.stripIfInteger(f(x,2));</script>"
);
check("Zahl der Ersetzungen", $result["replaced"] ?? null, 3);
check("zweites Anwenden scheitert", DJS_Tool_Numbers::apply($result["content"], $pairs), ["error" => "count", "pair" => 1, "found" => 0, "expected" => 2]);
check("zu viele Vorkommen", DJS_Tool_Numbers::apply($content, [["f(x,2).replace(\",0\",\"\")", "z", 1]]), ["error" => "count", "pair" => 1, "found" => 2, "expected" => 1]);
check("kein Skript", DJS_Tool_Numbers::apply("<p>Text</p>", $pairs), ["error" => "script"]);
check(
    "nacheinander: zweite Ersetzung sieht das Ergebnis der ersten",
    DJS_Tool_Numbers::apply("<script>a=1</script>", [["a=1", "a=2", 1], ["a=2", "a=3", 1]])["content"] ?? null,
    "<script>a=3</script>"
);
check(
    "Fehler in der zweiten Ersetzung laesst den Inhalt unangetastet",
    DJS_Tool_Numbers::apply("<script>a=1</script>", [["a=1", "a=2", 1], ["b", "c", 1]]),
    ["error" => "count", "pair" => 2, "found" => 0, "expected" => 1]
);
check(
    "Backslashes und Mehrbyte-Zeichen bleiben",
    DJS_Tool_Numbers::apply("<p>\u{00fc}</p><script>t=\"\\u00fc \u{2212}\"+s.replace(\".\",\",\")</script>", [["s.replace(\".\",\",\")", "djsNumber.plain(s)", 1]])["content"] ?? null,
    "<p>\u{00fc}</p><script>t=\"\\u00fc \u{2212}\"+djsNumber.plain(s)</script>"
);

echo "$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
