<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : class-guide-text.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

if (!class_exists('DJS_Guide_Text')) {
    /**
     * Liest aus dem Inhalt eines Beitrags die Schritte eines Ratgebers - ohne WordPress-Datenbank, damit
     * sich die Regeln allein pruefen lassen (tests/guide-text.test.php).
     *
     * Ein Ratgeber ist ein normaler Beitrag, seine Zwischenueberschriften sind die Schritte:
     *   - Sind Ueberschriften nummeriert ("1. ...", "Schritt 1: ..."), zaehlen nur diese; die Nummer
     *     setzt danach die Seite selbst.
     *   - Sonst zaehlt jede Ueberschrift der obersten Ebene, die es mindestens zweimal gibt.
     *   - Keine Schritte sind Abschnitte wie "Fazit" oder "Haeufige Fragen" (ASIDE) und Ueberschriften mit
     *     der Klasse "no-step". Am Anfang gehoeren sie zur Einleitung, am Ende zum Schluss, dazwischen
     *     zum Schritt davor.
     *   - Ein Abschnitt wie "Das brauchst du" oder "Voraussetzungen" vor dem ersten Schritt (NEEDS) wird
     *     zur Liste dessen, was man bereitlegt.
     *   - Ein Absatz "Notieren: Neue IP-Adresse; Ablaufdatum (Datum)" wird zu Feldern zum Ausfuellen.
     *
     * Der gespeicherte Inhalt bleibt dabei, wie er ist. Gelesen wird er beim Anzeigen - deshalb gelten
     * dieselben Regeln fuer den Rohtext (Verzeichnis, Verwaltung) und fuer die fertige Ausgabe, auch
     * in einer anderen Sprache.
     */
    final class DJS_Guide_Text {
        // Klasse an einer Ueberschrift ("Zusaetzliche CSS-Klasse(n)" im Block-Editor): kein Schritt
        public const NO_STEP_CLASS = "no-step";

        // "Schritt 2: ..." - das ist einer, auch wenn danach nur "Update" steht
        private const STEP_NUMBER = '(?:Schritt|Step|Teil|Part|Phase)\s*\d{1,2}\s*(?:[:.)]|[–—-](?=\s)|(?=$))';
        private const NUMBER = '(?:' . self::STEP_NUMBER . '|\d{1,2}\s*[.):](?=\s|$)|\d{1,2}\x{FE0F}?\x{20E3}|\d{1,2}\s+[–—-]\s)\s*';

        // Abschnitte, die nennen, was man braucht. Gilt fuer die ganze Ueberschrift oder ihren Anfang vor
        // "und", "fuer" ... - "Werkzeug bereitlegen" ist ein Schritt, "Werkzeug" und "Material und Werkzeug" nicht.
        private const NEEDS = 'Das (?:brauchst du|brauchen Sie|brauchst Du|wird ben(?:ö|oe)tigt)|Was (?:du|man) brauchst?|Was Sie brauchen|Ben(?:ö|oe)tigtes?(?: \p{L}+)?|Voraussetzung(?:en)?|Vorbereitung|Werkzeuge?|Material(?:ien|liste)?|Einkaufsliste|St(?:ü|ue)ckliste|Zutaten|Hardware|Software|Bauteile|What you need|You will need|Requirements?|Prerequisites|Tools?|Materials?|Supplies|Preparation';

        // Abschnitte, die nichts zum Abhaken sind
        private const ASIDE = 'Fazit|Zusammenfassung|Ergebnis(?:se)?|Schluss(?:wort)?|Res(?:ü|ue)mee|Ausblick|Einleitung|Einf(?:ü|ue)hrung|Vorwort|(?:Ü|Ue)berblick|(?:Ü|Ue)bersicht|Inhalt(?:sverzeichnis)?|Hintergr(?:u|ü|ue)nde?|Grundlagen|Hinweise?|Wichtige(?:r|s)? Hinweise?|Anmerkung(?:en)?|Nachtrag|Update|Tipps?|Vorteile|Nachteile|St(?:ä|ae)rken|Schw(?:ä|ae)chen|H(?:ä|ae)ufige (?:Fehler|Fragen|Probleme)|Typische (?:Fehler|Probleme|Stolpersteine)|Stolper(?:steine|fallen)|FAQs?|Fragen(?: und Antworten)?|Problem(?:e|behebung|l(?:ö|oe)sung)?|Fehler(?:behebung|suche)|Wenn(?: etwas| es)? (?:nicht|schief).*|Alternativen?|Kosten|Quellen?|Links?|Weiterf(?:ü|ue)hrendes?(?: Links?)?|Weiterlesen|Siehe auch|Downloads?|Passende Tools?|Kurz (?:gesagt|erkl(?:ä|ae)rt)|Auf einen Blick|Das Wichtigste(?: in K(?:ü|ue)rze)?|Summary|Conclusion|Result|Introduction|Overview|Background|Basics|Notes?|Important notes?|Tips?(?: and tricks)?|Advantages|Disadvantages|Strengths|Weaknesses|Common (?:mistakes|problems|questions|errors)|Frequently asked questions|Questions|Problems?|Troubleshooting|Alternatives?|Costs?|Sources?|Further (?:reading|links)|See also|In short|At a glance|Matching tools|If (?:it|something) .*';

        // Was auf eines der Woerter folgen darf: nichts, ein Satzzeichen oder ein Zusatz
        private const REST = '(?:\s*[:?!–—,&|(-].*|\s+(?:und|oder|f(?:ü|ue)r|zu[rm]?|an|auf|aus|bei|beim|am|der|des|dies\p{L}+|eine[rs]|im|in|mit|ohne|nach|von|vom|vor|and|or|for|to|of|on|with)\b.*)?';

        private const NOTE = '(?:Notieren|Zum Notieren|Note down|To note down)\s*:\s*';

        // Laufzettel: Befehle und Einstellungen bis zu so vielen Zeilen
        private const BRIEF_CODE_LINES = 15;

        // Elemente, die Ueberschriften einschliessen koennen. Eine Ueberschrift darin ist kein Schritt:
        // Dort laesst sich der Text nicht teilen, ohne etwas zu zerreissen.
        private const CONTAINERS = 'div|section|article|aside|header|footer|main|table|ul|ol|dl|blockquote|figure|details|form|fieldset|nav|pre|script|style|template|noscript|svg|iframe|button';

        /**
         * Teilt den Inhalt auf. $level: 2, 3 oder 4 legt die Ebene der Schritte fest, 0 erkennt sie.
         * $plan: die Einteilung desselben Texts in der Hauptsprache ("plan" ihres Ergebnisses). Sie gilt, wenn die
         * Ueberschriften zueinander passen - ob ein Abschnitt ein Schritt ist, darf nicht davon abhaengen, wie
         * "Fazit" in der anderen Sprache heisst.
         *
         * @return array{intro: string, needs: ?array{title: string, html: string}, steps: array<int, array{title: string, name: string, key: string, part: string, lead: string, html: string}>, outro: string, skipped: string[], level: int, plan: array{level: int, marks: array<int, array{int, string}>}}
         *   title HTML der Ueberschrift ohne Nummer, name derselbe Text ohne Auszeichnung, key Kennung des
         *   Schritts (fuer die Haken im Browser), part Ueberschrift darueber, wenn mit dem Schritt ein neuer
         *   Teil beginnt, lead der Text unter ihr, skipped Ueberschriften auf der Ebene der Schritte, die keine sind,
         *   level die Ebene der Schritte (0 ohne), plan je Ueberschrift ihre Ebene und was sie ist ("step", "needs", "").
         */
        public static function split(string $html, int $level = 0, array $plan = []): array {
            $body = self::unwrap($html);
            $headings = self::headings($body);
            $result = ["intro" => $html, "needs" => null, "steps" => [], "outro" => "", "skipped" => [], "level" => 0, "plan" => []];

            if (!$plan || array_column($headings, "level") !== array_column($plan["marks"], 0)) {
                $plan = self::plan($headings, $level);
            }
            $result["plan"] = $plan;
            $level = $plan["level"];
            $first = null;
            $marks = [];
            foreach ($headings as $n => $heading) {
                $heading["step"] = $plan["marks"][$n][1] === "step";
                $heading["needs"] = $plan["marks"][$n][1] === "needs";
                $first ??= $heading["step"] ? $n : null;
                $marks[$n] = $heading;
            }

            $needs = self::needs($marks, $first, $body);
            if ($first === null) {
                // Ohne Schritte bleibt der Text ganz, auch die Liste des Benoetigten
                return $result;
            }
            $start = $marks[$first]["start"];
            $result["level"] = $level;
            $result["intro"] = substr($body, 0, $start);
            if ($needs !== null) {
                $result["needs"] = ["title" => $needs["title"], "html" => trim(substr($body, $needs["end"], $needs["until"] - $needs["end"]))];
                $result["intro"] = substr($body, 0, $needs["start"]) . substr($body, $needs["until"], $start - $needs["until"]);
            }

            // Ueberschrift ueber dem ersten Schritt, der nichts anderes folgt ("So geht es"): der Titel des ersten Teils
            $part = "";
            $above = $marks[$first - 1] ?? null;
            if ($above && $above["level"] < $level && ($needs === null || $needs["start"] !== $above["start"])
                && trim(strip_tags(substr($body, $above["end"], $start - $above["end"]), "<img><iframe><video><audio>")) === "") {
                $part = $above["title"];
                $result["intro"] = str_replace(substr($body, $above["start"], $start - $above["start"]), "", $result["intro"]);
            }

            $last = array_key_last(array_filter($marks, static fn(array $mark): bool => $mark["step"]));
            $keys = [];
            $lead = "";
            $done = $start;
            foreach (array_slice($marks, $first, null, true) as $n => $mark) {
                if ($mark["step"]) {
                    $done = self::end($marks, $n, $last, $level, strlen($body));
                    $key = substr(md5(mb_strtolower($mark["name"])), 0, 8);
                    $keys[$key] = ($keys[$key] ?? 0) + 1;
                    $result["steps"][] = [
                        "title" => $mark["title"], "name" => $mark["name"], "key" => $key . ($keys[$key] > 1 ? "-" . $keys[$key] : ""),
                        "part" => $part, "lead" => $lead, "html" => trim(substr($body, $mark["end"], $done - $mark["end"])),
                    ];
                    $part = $lead = "";
                } elseif ($mark["level"] === $level) {
                    $result["skipped"][] = $mark["name"];
                } elseif ($mark["level"] < $level && $n < $last) {
                    // Ein neuer Teil: Seine Ueberschrift und der Text darunter stehen ueber dem naechsten Schritt.
                    for ($next = $n + 1; !$marks[$next]["step"] && $marks[$next]["level"] >= $level; $next++);
                    if ($part !== "") {
                        $lead = "<p><strong>" . $part . "</strong></p>\n" . $lead . "\n";
                    }
                    $part = $mark["title"];
                    $lead .= trim(substr($body, $mark["end"], $marks[$next]["start"] - $mark["end"]));
                }
            }
            foreach (array_slice($marks, 0, $first) as $mark) {
                if ($mark["level"] === $level && !$mark["needs"]) {
                    array_unshift($result["skipped"], $mark["name"]);
                }
            }
            $result["outro"] = substr($body, $done);
            $result["intro"] = trim($result["intro"]);
            $result["outro"] = trim($result["outro"]);
            return $result;
        }

        // Wo der Schritt $n endet: am naechsten, an einer hoeheren Ueberschrift - und der letzte auch an einem
        // Abschnitt derselben Ebene, der kein Schritt ist ("Fazit").
        private static function end(array $marks, int $n, int $last, int $level, int $length): int {
            foreach (array_slice($marks, $n + 1) as $later) {
                if ($later["step"] || $later["level"] < $level || ($n === $last && $later["level"] === $level)) {
                    return $later["start"];
                }
            }
            return $length;
        }

        // Der Abschnitt "Das brauchst du" vor dem ersten Schritt
        private static function needs(array $marks, ?int $first, string $body): ?array {
            foreach ($marks as $n => $mark) {
                if ($first === null || $n >= $first) {
                    return null;
                }
                if (!$mark["needs"]) {
                    continue;
                }
                for ($until = $n + 1; $until < $first && $marks[$until]["level"] > $mark["level"]; $until++);
                return $mark + ["until" => $marks[$until]["start"]];
            }
            return null;
        }

        // Was jede Ueberschrift ist - nach Ebene, Nummern und Woertern
        private static function plan(array $headings, int $level): array {
            [$level, $numbered] = self::level($headings, $level);
            return ["level" => $level, "marks" => array_map(static function (array $heading) use ($level, $numbered): array {
                $step = $heading["level"] === $level && self::is_step($heading, $numbered);
                return [$heading["level"], $step ? "step" : (self::matches(self::NEEDS, $heading["name"]) ? "needs" : "")];
            }, $headings)];
        }

        // Ebene der Schritte und ob sie nummeriert sind
        private static function level(array $headings, int $wanted): array {
            $numbered = [];
            $plain = [];
            foreach ($headings as $heading) {
                if (self::is_step($heading, true)) {
                    $numbered[$heading["level"]] = ($numbered[$heading["level"]] ?? 0) + 1;
                }
                if (self::is_step($heading, false)) {
                    $plain[$heading["level"]] = ($plain[$heading["level"]] ?? 0) + 1;
                }
            }
            if ($wanted) {
                return [$wanted, ($numbered[$wanted] ?? 0) > 1];
            }
            // Die Ebene mit den meisten Nummern; bei gleich vielen die hoehere
            ksort($numbered);
            arsort($numbered);
            if ($numbered && reset($numbered) > 1) {
                return [(int) key($numbered), true];
            }
            ksort($plain);
            foreach ($plain as $level => $count) {
                if ($count > 1) {
                    return [(int) $level, false];
                }
            }
            return [0, false];
        }

        private static function is_step(array $heading, bool $numbered): bool {
            if ($heading["off"] || $heading["name"] === "" || ($numbered && !$heading["numbered"])) {
                return false;
            }
            return $heading["called"] || (!self::matches(self::ASIDE, $heading["name"]) && !self::matches(self::NEEDS, $heading["name"]));
        }

        private static function matches(string $words, string $name): bool {
            return (bool) preg_match('~^(?:' . $words . ')' . self::REST . '$~iu', $name);
        }

        /**
         * Ueberschriften, die direkt im Text stehen: Lage im Text, Ebene, HTML und Text ohne Nummer.
         */
        private static function headings(string $html): array {
            $found = [];
            $depth = 0;
            $open = null;
            preg_match_all('~<!--.*?-->|<(/?)(' . self::CONTAINERS . '|h[1-6])\b([^>]*)>~is', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($tags as $tag) {
                $name = strtolower($tag[2][0] ?? "");
                if ($name === "") {
                    continue;
                }
                $closing = $tag[1][0] === "/";
                if (!preg_match('~^h[1-6]$~', $name)) {
                    $depth = max(0, $depth + ($closing ? -1 : (str_ends_with(rtrim($tag[3][0]), "/") ? 0 : 1)));
                } elseif (!$closing) {
                    $open = $depth === 0 ? ["start" => $tag[0][1], "from" => $tag[0][1] + strlen($tag[0][0]), "level" => (int) $name[1], "attributes" => $tag[3][0]] : null;
                } elseif ($open && (int) $name[1] === $open["level"]) {
                    $found[] = self::heading($html, $open, $tag[0][1], $tag[0][1] + strlen($tag[0][0]));
                    $open = null;
                }
            }
            return self::inside_aside($found);
        }

        // Was unter "Voraussetzungen" oder "Fazit" steht, gehoert dorthin und ist selbst kein Schritt -
        // es sei denn, es traegt eine Nummer.
        private static function inside_aside(array $headings): array {
            $above = null;
            foreach ($headings as $n => $heading) {
                if ($above !== null && $heading["level"] > $above) {
                    $headings[$n]["off"] = $heading["off"] || !$heading["numbered"];
                    continue;
                }
                $aside = self::matches(self::ASIDE, $heading["name"]) || self::matches(self::NEEDS, $heading["name"]);
                $above = $aside && !$heading["numbered"] ? $heading["level"] : null;
            }
            return $headings;
        }

        private static function heading(string $html, array $open, int $to, int $end): array {
            $inner = trim((string) preg_replace('~&nbsp;|&#160;|\x{00A0}~u', " ", substr($html, $open["from"], $to - $open["from"])));
            // Der Kommentar des Block-Editors vor und nach der Ueberschrift gehoert zu ihr.
            $start = preg_match('~<!-- wp:heading\b[^>]*-->\s*$~', substr($html, 0, $open["start"]), $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : $open["start"];
            if (preg_match('~\G\s*<!-- /wp:heading -->~', $html, $m, 0, $end)) {
                $end += strlen($m[0]);
            }
            $title = (string) preg_replace('~^((?:\s|<[^>]+>)*)' . self::NUMBER . '~iu', '$1', $inner, 1, $numbered);
            $name = self::plain($title);
            if ($name === "" && $numbered) {
                // "Schritt 1" allein: Die Ueberschrift ist die Nummer
                $title = $inner;
                $name = self::plain($inner);
            }
            preg_match('~\bclass\s*=\s*["\']([^"\']*)["\']~i', $open["attributes"], $class);
            return [
                "start" => $start, "end" => $end, "level" => $open["level"], "title" => $title, "name" => $name, "numbered" => $numbered > 0,
                "called" => (bool) preg_match('~^' . self::STEP_NUMBER . '~iu', self::plain($inner)),
                "off" => in_array(self::NO_STEP_CLASS, preg_split('~\s+~', $class[1] ?? "") ?: [], true),
            ];
        }

        // Ein Kasten um den ganzen Text (<div class="...">...</div>) ist keine Grenze. Er faellt weg - um
        // einzelne Schritte gelegt umschloesse er nur noch einen Teil.
        private static function unwrap(string $html): string {
            for ($n = 0; $n < 5; $n++) {
                if (!preg_match('~^\s*(?:<!-- wp:(?:group|html)\b[^>]*-->\s*)?<(div|section|article)\b[^>]*>~i', $html, $open)) {
                    break;
                }
                $end = self::closing($html, strlen($open[0]), strtolower($open[1]));
                if ($end === null || trim((string) preg_replace('~<!--.*?-->~s', "", substr($html, $end[1]))) !== "") {
                    break;
                }
                $html = substr($html, strlen($open[0]), $end[0] - strlen($open[0]));
            }
            return $html;
        }

        // Das schliessende Element zu einem, dessen Inhalt bei $from beginnt: [Anfang, Ende]
        private static function closing(string $html, int $from, string $name): ?array {
            $depth = 1;
            preg_match_all('~<(/?)' . $name . '\b[^>]*>~i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $from);
            foreach ($tags as $tag) {
                $depth += $tag[1][0] === "/" ? -1 : 1;
                if ($depth === 0) {
                    return [$tag[0][1], $tag[0][1] + strlen($tag[0][0])];
                }
            }
            return null;
        }

        /* ---------- Teile eines Schritts ---------- */

        /**
         * Nimmt die Absaetze "Notieren: ..." aus dem Text eines Schritts. $at: Nummern der Absaetze, die es in der
         * Hauptsprache sind - dort genuegt irgendeine Beschriftung vor dem Doppelpunkt ("Write this down: ...").
         *
         * @return array{0: string, 1: array<int, array{key: string, label: string, type: string, choices: string[]}>, 2: int[]}
         *   Text ohne sie, Werte (type: text, date, number oder choice), Nummern der Absaetze
         */
        public static function values(string $html, array $at = []): array {
            $values = [];
            $found = [];
            $n = -1;
            $html = (string) preg_replace_callback('~(?:<!-- wp:paragraph\b[^>]*-->\s*)?<p\b[^>]*>((?:(?!</p>).)*)</p>(?:\s*<!-- /wp:paragraph -->)?~isu', static function (array $m) use (&$values, &$found, &$n, $at): string {
                $n++;
                $text = trim(html_entity_decode(strip_tags((string) preg_replace('~<br\s*/?>~i', "\n", $m[1])), ENT_QUOTES | ENT_HTML5, "UTF-8"));
                if (!preg_match('~^' . self::NOTE . '(.+)$~isu', $text, $note) && !(in_array($n, $at, true) && preg_match('~^[^:;\n]{1,60}:\s*(.+)$~su', $text, $note))) {
                    return $m[0];
                }
                $found[] = $n;
                foreach (preg_split('~[;\n]+~', $note[1]) ?: [] as $label) {
                    $value = self::value($label);
                    if ($value) {
                        $values[] = $value;
                    }
                }
                return "";
            }, $html);
            return [trim($html), $values, $found];
        }

        private static function value(string $text): ?array {
            $text = trim((string) preg_replace('~\s+~u', " ", $text));
            $type = "text";
            $choices = [];
            if (preg_match('~^(.*\S)\s*\(([^()]+)\)$~u', $text, $m)) {
                $kind = mb_strtolower(trim($m[2]));
                if (in_array($kind, ["datum", "date"], true)) {
                    [$text, $type] = [$m[1], "date"];
                } elseif (in_array($kind, ["zahl", "number"], true)) {
                    [$text, $type] = [$m[1], "number"];
                } elseif (preg_match('~\s/\s~', $m[2])) {
                    [$text, $type] = [$m[1], "choice"];
                    $choices = array_values(array_filter(array_map("trim", preg_split('~\s/\s~', $m[2]) ?: []), static fn(string $choice): bool => $choice !== ""));
                }
            }
            $text = rtrim($text, " .:");
            return $text === "" || preg_match('~^\([^()]*\)$~u', $text) ? null : ["key" => substr(md5(mb_strtolower($text)), 0, 8), "label" => $text, "type" => $type, "choices" => $choices];
        }

        /**
         * Loest das Bild aus dem Text eines Schritts, wenn es genau eins gibt und es allein in seinem Absatz
         * steht - die Seite setzt es neben den Text. Mehrere Bilder bleiben, wo sie sind.
         *
         * @return array{0: string, 1: string} Text ohne Bild, Bild
         */
        public static function image(string $html): array {
            if (preg_match_all('~<(?:img|iframe|video)\b~i', $html) !== 1 || !preg_match('~<img\b~i', $html)) {
                return [$html, ""];
            }
            $img = '(?:<a\b[^>]*>\s*)?(?:<picture\b[^>]*>(?:(?!</picture>).)*</picture>|<img\b[^>]*>)(?:\s*</a>)?';
            foreach ([
                '~(?:<!-- wp:image\b[^>]*-->\s*)?(<figure\b[^>]*>\s*' . $img . '(?:\s*<figcaption\b[^>]*>(?:(?!</figcaption>).)*</figcaption>)?\s*</figure>)(?:\s*<!-- /wp:image -->)?~is',
                '~(<div\b[^>]*\bwp-caption\b[^>]*>\s*' . $img . '(?:\s*<p\b[^>]*>(?:(?!</p>).)*</p>)?\s*</div>)~is',
                '~<p\b[^>]*>\s*(' . $img . ')\s*</p>~is',
            ] as $pattern) {
                if (preg_match($pattern, $html, $m, PREG_OFFSET_CAPTURE)) {
                    // Nur ein Bild, das direkt im Text steht - nicht eins in einer Tabelle oder Spalte
                    if (!self::is_top($html, $m[0][1])) {
                        break;
                    }
                    return [trim(substr_replace($html, "", $m[0][1], strlen($m[0][0]))), trim($m[1][0])];
                }
            }
            return [$html, ""];
        }

        private static function is_top(string $html, int $offset): bool {
            $depth = 0;
            preg_match_all('~<(/?)(?:' . self::CONTAINERS . ')\b[^>]*>~i', substr($html, 0, $offset), $tags, PREG_SET_ORDER);
            foreach ($tags as $tag) {
                $depth = max(0, $depth + ($tag[1] === "/" ? -1 : 1));
            }
            return $depth === 0;
        }

        // Adressen, auf die ein Text verweist - Links und als Absatz eingefuegte Adressen (Einbettungen)
        public static function links(string $html): array {
            preg_match_all('~<a\b[^>]*?\bhref\s*=\s*(["\'])(.*?)\1|^\s*(https?://\S+)\s*$|<!-- wp:embed\s+\{"url":"([^"]+)"~im', $html, $found, PREG_SET_ORDER);
            $links = [];
            foreach ($found as $m) {
                $url = html_entity_decode(trim(stripslashes($m[4] ?? "") ?: ($m[3] ?? "") ?: ($m[2] ?? "")), ENT_QUOTES | ENT_HTML5, "UTF-8");
                if ($url !== "" && $url[0] !== "#") {
                    $links[$url] = $url;
                }
            }
            return array_values($links);
        }

        // Nimmt heraus, was nur aus dem Verweis auf ein Tool besteht: ein Absatz mit nichts als dem Link, eine
        // eingefuegte Adresse (Einbettung). Die Seite setzt dafuer den Knopf, der das Tool aufklappt.
        // $known: Funktion(Adresse): bool
        public static function without_lone_links(string $html, callable $known): string {
            $lone = static function (array $m) use ($known): string {
                $links = self::links($m[0]);
                return count($links) === 1 && $known($links[0]) ? "" : $m[0];
            };
            // Einbettung einer WordPress-Seite: Zitat mit Link und Rahmen, mit oder ohne Block darum
            $embed = '<blockquote\b[^>]*\bwp-embedded-content\b[^>]*>(?:(?!</blockquote>).)*</blockquote>\s*(?:<iframe\b[^>]*>\s*</iframe>)?';
            foreach ([
                '~(?:<!-- wp:embed\b[^>]*-->\s*)?<figure\b[^>]*\bwp-block-embed\b[^>]*>(?:(?!</figure>).)*</figure>(?:\s*<!-- /wp:embed -->)?~isu',
                '~<p\b[^>]*>\s*' . $embed . '\s*</p>|' . $embed . '~isu',
                '~(?:<!-- wp:paragraph\b[^>]*-->\s*)?<p\b[^>]*>\s*(?:<(?:strong|em|b|i)>\s*)*<a\b[^>]*>(?:(?!</?(?:a|p)\b).)*</a>(?:\s*</(?:strong|em|b|i)>)*[\s.]*</p>(?:\s*<!-- /wp:paragraph -->)?~isu',
                '~^\s*https?://\S+\s*$~im',
            ] as $pattern) {
                $html = preg_replace_callback($pattern, $lone, $html) ?? $html;
            }
            return trim($html);
        }

        /**
         * Text eines Schritts fuer den Laufzettel: Absaetze, Hinweise, Zwischenueberschriften, Listen und Befehle,
         * ohne Bilder, Tabellen und Auszeichnung. Der Text steht ganz da: Eine halbe Anweisung ist auf Papier
         * schlimmer als eine zweite Seite. Nur lange Auflistungen (Ausgaben, ganze Dateien) bleiben weg.
         *
         * @return array<int, array{type: string, text?: string, items?: string[]}> type: text, list, code oder head (Zwischenueberschrift)
         */
        public static function brief(string $html): array {
            $parts = [];
            // Eine Zwischenueberschrift steht nur da, wenn darunter etwas folgt
            $head = "";
            $add = static function (array $part) use (&$parts, &$head): void {
                if ($head !== "") {
                    $parts[] = ["type" => "head", "text" => $head];
                }
                $head = "";
                $parts[] = $part;
            };
            // Ein Zitat ist ein Hinweis - ausser es ist die Vorschau einer eingebetteten Seite
            $html = (string) preg_replace('~<(figure|table|script|style)\b.*?</\1>|<blockquote\b[^>]*\bwp-embedded-content\b.*?</blockquote>~is', "", $html);
            preg_match_all('~<(p|pre|ul|ol|h[2-6])\b[^>]*>(.*?)</\1>~isu', $html, $blocks, PREG_SET_ORDER);
            foreach ($blocks as $block) {
                $type = strtolower($block[1]);
                if ($type === "pre") {
                    $code = trim(html_entity_decode(strip_tags((string) preg_replace('~<br\s*/?>~i', "\n", $block[2])), ENT_QUOTES | ENT_HTML5, "UTF-8"), "\r\n");
                    if ($code !== "" && substr_count($code, "\n") < self::BRIEF_CODE_LINES) {
                        $add(["type" => "code", "text" => $code]);
                    }
                } elseif ($type === "ul" || $type === "ol") {
                    $items = self::items($block[0]);
                    if ($items) {
                        $add(["type" => "list", "items" => $items]);
                    }
                } elseif ($type === "p") {
                    $text = self::plain($block[2]);
                    if ($text !== "") {
                        $add(["type" => "text", "text" => $text]);
                    }
                } else {
                    $head = self::plain($block[2]);
                }
            }
            return $parts;
        }

        // Hoechstens $max Zeichen, moeglichst bis zum Ende eines Satzes
        public static function shorten(string $text, int $max): string {
            if (mb_strlen($text) <= $max) {
                return $text;
            }
            $cut = mb_substr($text, 0, $max);
            if (preg_match('~^(.{40,}[.!?:])\s~su', $cut, $m)) {
                return $m[1];
            }
            $cut = (string) preg_replace('~\s+\S*$~u', "", $cut);
            return $cut === "" || $max < 20 ? "" : $cut . " …";
        }

        // Eintraege der Listen als Text (fuer den Laufzettel)
        public static function items(string $html): array {
            $items = [];
            preg_match_all('~<li\b[^>]*>(.*?)(?=</li>|<li\b|<ul\b|<ol\b)~is', $html, $found);
            foreach ($found[1] as $item) {
                $text = self::plain($item);
                if ($text !== "") {
                    $items[] = $text;
                }
            }
            return $items;
        }

        public static function plain(string $html): string {
            $text = html_entity_decode(strip_tags((string) preg_replace('~<(?:br|/p|/li|/div|/h\d)\b[^>]*>~i', " ", $html)), ENT_QUOTES | ENT_HTML5, "UTF-8");
            return trim((string) preg_replace('~[\s\x{00A0}]+~u', " ", $text));
        }
    }
}
