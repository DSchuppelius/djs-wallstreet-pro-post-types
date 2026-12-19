<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : class-solution-text.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

if (!class_exists('DJS_Solution_Text')) {
    /**
     * Liest aus einem Beitrag die Angaben eines Eintrags unter "Fehler und Loesungen" - ohne WordPress-
     * Datenbank, damit sich die Regeln allein pruefen lassen (tests/solution-text.test.php).
     *
     * Viele Beitraege sind schon gegliedert: Absaetze beginnen mit "Meldung:", "Ursache:", "Loesung:",
     * "Hinweis:" oder "Quelle:". Solche Absaetze wandern in die Felder und verlassen den Inhalt - aber nur,
     * wenn dabei nichts verloren geht: Absaetze mit Links oder Bildern bleiben stehen. Der Absatz "Loesung:"
     * bleibt ebenfalls, denn ihm folgen Schritte und Befehle; das Feld bekommt seinen ersten Satz.
     * Beitraege ohne diese Gliederung behalten ihren Inhalt unveraendert.
     */
    final class DJS_Solution_Text {
        // Beschriftung => Feld. Deutsche und englische Beitraege.
        private const LABELS = [
            "message" => '(?:Fehlermeldung|Meldung|Problem|Symptom|Error message|Message)',
            "cause" => '(?:Ursachen?|Grund|Cause)',
            "fix" => '(?:(?:Kurze )?L(?:ö|oe)sung(?: [^:<]{1,40})?|Solution|Fix)',
            "note" => '(?:Hinweise?(?: [^:<]{1,40})?|Achtung|Wichtig|Worauf achten\??|Note)',
            "source" => '(?:Quellen?|Source)',
        ];
        private const FIX_MAX = 260;

        /**
         * Rueckgabe: ["fields" => [message, cause, fix, note, source_name, source_url - nur gefundene],
         *             "content" => Inhalt ohne die uebernommenen Absaetze]
         */
        public static function split(string $content): array {
            return array_intersect_key(self::parts($content), ["fields" => 1, "content" => 1]);
        }

        /**
         * Dieselbe Zerlegung fuer die Uebersetzung eines Beitrags. Sie erkennt die Absaetze am Inhalt der
         * Hauptsprache - die Beschriftung der Uebersetzung kann jede Sprache tragen ("Message:", "Cause :").
         * $translate macht aus einem Absatz (HTML) den uebersetzten, null ohne (vollstaendige) Uebersetzung.
         *
         * Rueckgabe: ["fields" => [Feld => Text in der anderen Sprache],
         *             "relabelled" => [[Absatz, wie er war; Absatz ohne Beschriftung, wie er jetzt im Inhalt steht], ...]]
         */
        public static function translated(string $content, callable $translate): array {
            $parts = self::parts($content);
            $fields = [];
            $relabelled = [];
            foreach ($parts["from"] as $kind => [$paragraph, $shorten, $kept]) {
                if ($kept !== "" && $parts["content"] !== "") {
                    $relabelled[] = [$paragraph, $kept];
                }
                $html = $translate($paragraph);
                $text = is_string($html) ? self::without_label($html) : "";
                // Ohne erkennbare Beschriftung stuende sie im Feld.
                if ($text === "" || $text === $html) {
                    continue;
                }
                $text = (string) preg_replace('~\A.*?<p\b[^>]*>|</p>.*\z~is', "", $text);
                $value = $shorten ? self::first_sentences(self::plain($text), self::FIX_MAX) : self::field_text($text);
                if ($value !== "") {
                    $fields[$kind] = $value;
                }
            }
            return ["fields" => $fields, "relabelled" => $relabelled];
        }

        // "from": woraus ein Feld entstand - [Feld => [Absatz, auf die ersten Saetze gekuerzt?, Absatz ohne
        // Beschriftung, falls er im Inhalt bleibt, sonst ""]]. Ohne die Quelle: Name und Adresse gelten in jeder Sprache.
        private static function parts(string $content): array {
            $fields = [];
            $from = [];
            $cut = [];
            $solution = "";
            foreach (self::paragraphs($content) as [$start, $length, $inner]) {
                [$kind, $label, $text] = self::labelled($inner);
                if ($kind === "" || isset($fields[$kind]) || ($kind === "source" && isset($fields["source_url"]))) {
                    continue;
                }
                if ($kind === "source") {
                    $source = self::source($text);
                    if ($source) {
                        $fields += $source["fields"];
                        if ($source["complete"]) {
                            $cut[] = [$start, $length, ""];
                        }
                    }
                    continue;
                }
                // "Kurze Loesung:" ist schon die Kurzfassung und wandert wie die anderen Angaben ganz ins Feld.
                if ($kind === "fix" && !preg_match('/^Kurze\s/iu', $label)) {
                    $solution = self::plain($text);
                    if ($solution === "") {
                        // Nur eine Ueberschrift ueber den Schritten ("Loesung in Kurzform:") - die setzt die Seite selbst.
                        $cut[] = [$start, $length, ""];
                        continue;
                    }
                    $fields["fix"] = self::first_sentences($solution, self::FIX_MAX);
                    $paragraph = substr($content, $start, $length);
                    $kept = "";
                    // Zusaetze wie in "Loesung laut Microsoft:" bleiben stehen.
                    if (preg_match('/^(?:Lösung|Loesung|Solution|Fix)$/iu', $label)) {
                        $kept = self::without_label($paragraph);
                        $cut[] = [$start, $length, $kept];
                    }
                    $from["fix"] = [$paragraph, true, $kept];
                    continue;
                }
                $value = self::field_text($text);
                if ($value === "") {
                    continue;
                }
                $fields[$kind] = $value;
                $from[$kind] = [substr($content, $start, $length), false, ""];
                if (!self::has_media($text)) {
                    $cut[] = [$start, $length, ""];
                }
            }

            // Nichts uebernommen: Der Inhalt bleibt Zeichen fuer Zeichen, wie er ist.
            if (!$cut) {
                return ["fields" => $fields, "content" => $content, "from" => $from];
            }
            // Von hinten nach vorn, damit die Stellen stimmen
            foreach (array_reverse($cut) as [$start, $length, $replacement]) {
                $content = substr_replace($content, $replacement, $start, $length);
            }
            $content = trim((string) preg_replace("/(\r?\n)(?:[ \t]*\r?\n){2,}/", "$1$1", $content));
            // Bleibt nur der Absatz, dessen Text schon ganz im Feld steht, waere er doppelt.
            if (isset($fields["fix"]) && $solution === $fields["fix"] && self::plain(self::without_label($content)) === $solution) {
                $content = "";
            }
            return ["fields" => $fields, "content" => $content, "from" => $from];
        }

        // Umkehrung fuer einen Eintrag, der nach dem Umzug bearbeitet wurde: die Felder als beschriftete
        // Absaetze um den Inhalt, damit beim Zurueckstellen nichts verloren geht.
        public static function join(array $fields, string $content): string {
            $before = [];
            $after = [];
            $paragraph = static fn(string $label, string $html): string => "<p><strong>" . $label . ":</strong> " . $html . "</p>";
            foreach (["message" => "Meldung", "cause" => "Ursache", "fix" => "Kurze Lösung"] as $key => $label) {
                if (($fields[$key] ?? "") !== "") {
                    $before[] = $paragraph($label, self::format((string) $fields[$key]));
                }
            }
            if (($fields["note"] ?? "") !== "") {
                $after[] = $paragraph("Hinweis", self::format((string) $fields["note"]));
            }
            $url = (string) ($fields["source_url"] ?? "");
            $name = (string) ($fields["source_name"] ?? "");
            if ($url !== "" || $name !== "") {
                $name = self::escape($name !== "" ? $name : $url);
                $after[] = "<p>Quelle: " . ($url !== "" ? '<a href="' . self::escape($url) . '">' . $name . "</a>" : $name) . "</p>";
            }
            return implode("\n\n", array_merge($before, $content !== "" ? [$content] : [], $after));
        }

        /**
         * Fehlercodes in einem Text, in der Reihenfolge ihrer Aussagekraft: Windows (0x00000709),
         * Konstanten (ERR_CONTENT_DECODING_FAILED), Ereignisnummern ("Ereignis 4012"), HTTP und SMTP.
         */
        public static function codes(string $text): array {
            $codes = [];
            if (preg_match_all('/\b0x[0-9a-f]{3,8}\b/i', $text, $m)) {
                foreach ($m[0] as $code) {
                    $codes["0x" . strtoupper(substr($code, 2))] = true;
                }
            }
            if (preg_match_all('/\b[A-Z][A-Z0-9]*(?:_[A-Z0-9]+)+\b/', $text, $m)) {
                foreach ($m[0] as $code) {
                    // Teile von Registrierungspfaden sind keine Fehlercodes
                    if (!str_starts_with($code, "HKEY_")) {
                        $codes[$code] = true;
                    }
                }
            }
            if (preg_match_all('/\b(?:Ereignis|Event)(?:[- ]?ID)?:?\s+(\d{1,5})\b/iu', $text, $m)) {
                foreach ($m[1] as $number) {
                    $codes["Ereignis " . $number] = true;
                }
            }
            if (preg_match_all('/\bHTTP(?:[- ](?:Fehler|Error|Status))?\s+([45]\d\d)\b/i', $text, $m)) {
                foreach ($m[1] as $number) {
                    $codes["HTTP " . $number] = true;
                }
            }
            if (preg_match_all('/\b[245]\d\d[ -][245]\.\d{1,3}\.\d{1,3}\b/', $text, $m)) {
                foreach ($m[0] as $code) {
                    $codes[$code] = true;
                }
            }
            return array_map("strval", array_keys($codes));
        }

        // Reiner Text aus HTML.
        public static function plain(string $text): string {
            $text = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', " ", $text);
            $text = (string) preg_replace('/<!--.*?-->/s', " ", $text);
            // Zeilen- und Blockenden trennen Woerter
            $text = (string) preg_replace('#<(?:br\b[^>]*|/(?:p|li|div|h[1-6]|pre|tr|td|th))>#i', " ", $text);
            $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, "UTF-8");
            return trim((string) preg_replace('/[\s\x{00A0}]+/u', " ", $text));
        }

        // Text eines Felds (nie HTML) in einer Zeile, ohne die Backticks - fuer Beschreibungen und Suche.
        public static function unmark(string $text): string {
            return trim((string) preg_replace('/\s+/u', " ", str_replace("`", "", $text)));
        }

        // Text eines Felds als HTML: maskiert, `Befehle` als <code>, Zeilenumbrueche als <br>.
        public static function format(string $text): string {
            $html = self::escape(trim(str_replace(["\r\n", "\r"], "\n", $text)));
            $html = (string) preg_replace('/`([^`\n]+)`/', "<code>$1</code>", $html);
            return str_replace("\n", "<br>\n", $html);
        }

        private static function escape(string $text): string {
            return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
        }

        /**
         * Absaetze des Inhalts: [[Anfang, Laenge, Inneres], ...]. Mit <p> (auch als Block im
         * Block-Editor) oder, in Inhalten ohne <p>, durch Leerzeilen getrennt. Befehlsbloecke bleiben
         * aussen vor: Eine Zeile "Hinweis: ..." darin ist Ausgabe eines Programms, kein Absatz.
         */
        private static function paragraphs(string $content): array {
            // Gleich lang ersetzt, damit die Stellen stimmen
            $masked = preg_replace_callback('~<pre\b[^>]*>.*?</pre>~is', static fn(array $m): string => str_repeat("x", strlen($m[0])), $content) ?? $content;
            $pattern = preg_match('~<p\b~i', $masked)
                ? '~(?:<!--\s*wp:paragraph\b(?:(?!-->).)*-->\s*)?<p\b[^>]*>(.*?)</p>(?:\s*<!--\s*/wp:paragraph\s*-->)?~is'
                : '~(?:\A|(?<=\n))[ \t]*(\S.*?)(?=\r?\n[ \t]*(?:\r?\n|\z)|\s*\z)~s';
            if (!preg_match_all($pattern, $masked, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                return [];
            }
            return array_map(static fn(array $m): array => [$m[0][1], strlen($m[0][0]), substr($content, $m[1][1], strlen($m[1][0]))], $matches);
        }

        // [Feld, Beschriftung, Text danach] eines Absatzes, ["", "", ""] ohne Beschriftung.
        private static function labelled(string $inner): array {
            foreach (self::LABELS as $kind => $label) {
                // <strong>Meldung:</strong> Text - der Doppelpunkt innen oder aussen - oder Meldung: Text
                if (preg_match('~^\s*<(strong|b)\b[^>]*>\s*(' . $label . ')\s*(?::\s*</\1>|</\1>\s*:)\s*(.*)$~isu', $inner, $m)) {
                    return [$kind, trim($m[2]), $m[3]];
                }
                if (preg_match('~^\s*(' . $label . ')\s*:\s*(.*)$~isu', $inner, $m)) {
                    return [$kind, trim($m[1]), $m[2]];
                }
            }
            return ["", "", ""];
        }

        // Eine Beschriftung ist kurz: Ein Doppelpunkt weiter hinten gehoert zum Text.
        private static function without_label(string $paragraph): string {
            return (string) preg_replace('~(<p\b[^>]*>|\A)\s*(?:<(strong|b)\b[^>]*>\s*[^<:]{1,60}(?::\s*</\2>|</\2>\s*:)|[^<:]{1,60}:)\s*~iu', "$1", $paragraph, 1);
        }

        private static function has_media(string $html): bool {
            return (bool) preg_match('/<(?:a|img|figure|iframe|video|table|ul|ol|pre)\b/i', $html);
        }

        // Text fuer ein Feld: <code> wird zu Backticks, <br> zu Zeilenumbruechen.
        private static function field_text(string $html): string {
            $html = (string) preg_replace('#<code\b[^>]*>([^<`]+)</code>#i', "`$1`", $html);
            $lines = preg_split('#<br\b[^>]*>#i', $html) ?: [$html];
            $lines = array_map(static function (string $line): string {
                $text = html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5, "UTF-8");
                return trim((string) preg_replace('/[\s\x{00A0}]+/u', " ", $text));
            }, $lines);
            return trim(implode("\n", array_filter($lines, static fn(string $line): bool => $line !== "")));
        }

        // Name und Adresse der Quelle. "complete": Der Absatz enthaelt nichts ausser diesem einen Link.
        private static function source(string $html): array {
            if (!preg_match_all('~<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>~is', $html, $links, PREG_SET_ORDER)) {
                $name = self::plain($html);
                return $name !== "" ? ["fields" => ["source_name" => $name], "complete" => true] : [];
            }
            $url = trim(html_entity_decode($links[0][2], ENT_QUOTES | ENT_HTML5, "UTF-8"));
            if (!preg_match('~^https?://~i', $url)) {
                return [];
            }
            $name = self::plain($links[0][3]);
            $rest = trim(self::plain(str_replace($links[0][0], "", $html)), " .,;");
            return ["fields" => ["source_name" => $name !== "" ? $name : $url, "source_url" => $url], "complete" => count($links) === 1 && $rest === ""];
        }

        // Die ersten ganzen Saetze bis $max Zeichen. Ein Satz, der mit ":" auf Folgendes verweist, zaehlt
        // nur als erster - dann endet er mit einem Punkt.
        private static function first_sentences(string $text, int $max): string {
            $result = "";
            foreach (preg_split('/(?<=[.!?:])\s+(?=[\p{Lu}\d„“"»«(])/u', $text) ?: [] as $sentence) {
                $opens = str_ends_with($sentence, ":");
                if ($result !== "" && ($opens || mb_strlen($result . " " . $sentence) > $max)) {
                    break;
                }
                $result = $result === "" ? $sentence : $result . " " . $sentence;
                if ($opens) {
                    $result = rtrim($result, ":") . ".";
                    break;
                }
            }
            if (mb_strlen($result) > $max) {
                $cut = mb_substr($result, 0, $max - 2);
                $space = mb_strrpos($cut, " ");
                $result = rtrim($space !== false ? mb_substr($cut, 0, $space) : $cut, " ,;:–-(") . " …";
            }
            return $result;
        }
    }
}
