<?php
/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : class-tool-numbers.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Umbau der Tool-Skripte auf den Zahlen-Baustein (djs-number.js): eine Datei mit genauen Ersetzungen je
// Tool lesen und auf den Inhalt anwenden. Ohne WordPress-Aufrufe, damit es sich ohne WordPress testen
// laesst (tests/tool-numbers.test.php). Die Seite dazu steht in numbers.php.
//
// Datei (JSON):
//   { "format": "djs-tool-numbers/1",
//     "tools": { "<Name des Tools>": [ { "old": "...", "new": "...", "count": 1 }, ... ] } }
//
// Die Ersetzungen gelten nacheinander und nur innerhalb von <script>-Bloecken. Jede muss genau so oft
// vorkommen, wie "count" sagt - sonst ist der Inhalt nicht mehr der, fuer den die Datei gemacht wurde,
// und das Tool bleibt, wie es ist.

final class DJS_Tool_Numbers {
    const FORMAT = "djs-tool-numbers/1";

    /**
     * Datei lesen. Rueckgabe: ["tools" => [Name => [[alt, neu, Anzahl], ...]]] oder ["error" => Code].
     * Codes: json, format, empty, pair (dann auch "tool" und "pair").
     */
    public static function read(string $json): array {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return ["error" => "json"];
        }
        if (($data["format"] ?? "") !== self::FORMAT || !isset($data["tools"]) || !is_array($data["tools"])) {
            return ["error" => "format"];
        }
        $tools = [];
        foreach ($data["tools"] as $name => $pairs) {
            $name = (string) $name;
            if ($name === "" || !preg_match('~^[a-z0-9%_-]+$~', $name) || !is_array($pairs) || !$pairs) {
                return ["error" => "pair", "tool" => $name, "pair" => 0];
            }
            $list = [];
            foreach (array_values($pairs) as $i => $pair) {
                $old = is_array($pair) ? ($pair["old"] ?? null) : null;
                $new = is_array($pair) ? ($pair["new"] ?? null) : null;
                $count = is_array($pair) ? ($pair["count"] ?? null) : null;
                if (!is_string($old) || !is_string($new) || !is_int($count) || $count < 1 || $old === "" || $old === $new || !self::safe($new)) {
                    return ["error" => "pair", "tool" => $name, "pair" => $i + 1];
                }
                $list[] = [$old, $new, $count];
            }
            $tools[$name] = $list;
        }
        return $tools ? ["tools" => $tools] : ["error" => "empty"];
    }

    // Neuer Text darf keinen Skript-Block beenden oder oeffnen und keinen Kommentar beginnen.
    private static function safe(string $text): bool {
        return !preg_match('~</?script|<!--~i', $text);
    }

    /**
     * Ersetzungen auf einen Inhalt anwenden. Rueckgabe: ["content" => neuer Inhalt, "replaced" => Anzahl]
     * oder ["error" => "script"] (kein Skript im Inhalt) bzw. ["error" => "count", "pair" => Nummer ab 1,
     * "found" => gefunden, "expected" => erwartet].
     */
    public static function apply(string $content, array $pairs): array {
        if (!preg_match_all('~<script\b[^>]*>(.*?)</script\s*>~is', $content, $blocks, PREG_OFFSET_CAPTURE)) {
            return ["error" => "script"];
        }
        $bodies = array_map(fn($block) => (string) $block[0], $blocks[1]);
        $replaced = 0;
        foreach (array_values($pairs) as $i => [$old, $new, $count]) {
            $found = 0;
            foreach ($bodies as $body) {
                $found += substr_count($body, $old);
            }
            if ($found !== $count) {
                return ["error" => "count", "pair" => $i + 1, "found" => $found, "expected" => $count];
            }
            foreach ($bodies as $k => $body) {
                $bodies[$k] = str_replace($old, $new, $body);
            }
            $replaced += $count;
        }
        // Von hinten einsetzen, damit die Positionen davor stimmen
        for ($k = count($bodies) - 1; $k >= 0; $k--) {
            $content = substr_replace($content, $bodies[$k], (int) $blocks[1][$k][1], strlen((string) $blocks[1][$k][0]));
        }
        return ["content" => $content, "replaced" => $replaced];
    }
}
