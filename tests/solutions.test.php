<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : solutions.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer "Fehler und Loesungen", ohne WordPress (nachgebildet in tests/wordpress.php): php tests/solutions.test.php
 *   - Felder: Bereinigung je Art, Speichern mit Backslashes, leere entfallen
 *   - Nachschlage-Tools: Muster und Fehlercodes (Faelle in tests/lookup-cases.json, wie im Browser)
 *   - Verzeichnis (DJS_Network_Index): bauen, ueber alle Seiten lesen, andere Fassungen, verwerfen;
 *     der Seiten-Cache wird nur bei einer Aenderung geleert
 *   - Katalog: passwortgeschuetzte Eintraege ohne Angaben, Systeme, weitere Eintraege, Uebersetzungen,
 *     gemeinsame Uebersicht
 *   - Strukturierte Daten: mit Passwort keine Angaben, auch nicht die Quelle
 *   - Suche: Meldung und Fehlercode in Feldern, Passwort und Ausschluss
 *   - Weiterleitungen: alte Adresse eines Beitrags samt Kommentarseiten und Feed
 *   - Einstellungen: nur bekannte Werte
 */

require __DIR__ . "/wordpress.php";

$functions = dirname(__DIR__) . "/functions/";
require $functions . "plugin/settings-fields.php";
require $functions . "tools/class-tool-icons.php";
require $functions . "post-type/tool.php";
require $functions . "tools/catalog.php";
require $functions . "tools/redirects.php";
require $functions . "solutions/fields.php";
require $functions . "post-type/solution.php";
require $functions . "solutions/catalog.php";

/* ---------- Felder ---------- */

foreach ([
    ["message", "Signing Key <deb@sury.org> 50 %08\r\nzweite\x00 Zeile ", "Signing Key <deb@sury.org> 50 %08\nzweite Zeile"],
    ["message", "\xff\xfe", ""],
    ["message", ["kein", "Text"], ""],
    ["message", str_repeat("ä", 1200), str_repeat("ä", 1000)],
    ["service", "Outlook\n 2021\t", "Outlook 2021"],
    ["code", " 0x80070005, Ereignis 5 ", "0x80070005, Ereignis 5"],
    ["checked", "2026-12-19", "2026-12-19"],
    ["checked", "2026-02-30", ""],
    ["checked", "19.12.2026", ""],
    ["origin", "own", "own"],
    ["origin", "fremd", ""],
    ["source_url", " https://example.org/a ", "https://example.org/a"],
    ["source_url", "javascript:alert(1)", ""],
    ["source_url", "https://example.org/" . str_repeat("a", 500), ""],
    ["unbekannt", "x", ""],
] as $n => [$key, $value, $expected]) {
    check("Feld $key (" . ($n + 1) . ")", djs_solution_sanitize($key, $value), $expected);
}

djs_solution_save(9, ["message" => 'Pfad C:\Windows\System32 und "x"', "fix" => "`net stop`", "tools" => ""]);
check("Speichern: Backslashes und Anfuehrungszeichen bleiben", djs_solution_get(9, "message"), 'Pfad C:\Windows\System32 und "x"');
check("Speichern: leere Angaben entfallen", array_keys($meta[9]), ["solution_message", "solution_fix"]);
djs_solution_save(9, ["fix" => " "]);
check("Speichern: geleert heisst weg, nicht genannte bleiben", array_keys($meta[9]), ["solution_message"]);
check("Codes: der erste zaehlt", djs_solution_codes(" 0x709 ,, Ereignis 5,"), ["0x709", "Ereignis 5"]);
check("Codes: leer", djs_solution_codes(""), []);

/* ---------- Fehlercodes ---------- */

check("Codes: getrennt, leere entfallen", djs_solution_codes("Ereignis 4012, , 0x80070005"), ["Ereignis 4012", "0x80070005"]);
$filters["djs_tools_language"] = static fn(): string => "en";
check("Codes: das Wort vor einer Ereignisnummer in der Sprache der Seite", djs_solution_codes("Ereignis 4012, Ereignis-ID: 7, Event 9, 0x80070005, Ereignis"), ["Event 4012", "Event 7", "Event 9", "0x80070005", "Ereignis"]);
unset($filters["djs_tools_language"]);

/* ---------- Nachschlage-Tools ---------- */

$tool = static fn(int $id, string $slug): array => [
    "id" => $id, "blog_id" => 1, "title" => $slug, "menu_title" => "", "text" => "", "keywords" => "", "url" => "https://seite1.example/toolbox/$slug/",
    "kind" => "tool", "icon" => "", "in_menu" => false, "order" => 0, "date" => 0, "area" => null, "sub" => null, "image" => "",
];
$site_options[djs_tools_index_key(1)] = ["v" => DJS_TOOLS_INDEX_VERSION, "tools" => array_map($tool, [1, 2, 3], array_values(djs_solution_lookups()))];
$site_options[djs_tools_index_key(1)]["tools"][1]["i18n"] = ["en" => ["title" => "Explain", "url" => "https://en.seite1.example/toolbox/explain-smtp-code/"]];
$site_options[djs_tools_index_key(2)] = ["v" => DJS_TOOLS_INDEX_VERSION, "tools" => []];
$site_options[djs_tools_index_key(3)] = ["v" => DJS_TOOLS_INDEX_VERSION, "tools" => []];
foreach (json_decode((string) file_get_contents(__DIR__ . "/lookup-cases.json"), true)["cases"] as [$text, $slug]) {
    check("Nachschlagen: \"$text\"", djs_solution_lookup_for($text)["tool"]["title"] ?? "", $slug);
}
$meta[20] = ["solution_code" => "0x80070005", "solution_tools" => "/toolbox/smtp-fehlercode-erklaeren/\nhttps://fremd.example/x/"];
check("Passende Tools: eingetragene, unbekannte entfallen", array_column(djs_solution_tools(20), "title"), ["smtp-fehlercode-erklaeren"]);
$meta[20]["solution_tools"] = "https://en.seite1.example/toolbox/explain-smtp-code/";
check("Passende Tools: auch unter der Adresse einer Uebersetzung", array_column(djs_solution_tools(20), "title"), ["smtp-fehlercode-erklaeren"]);
$meta[20]["solution_tools"] = "https://fremd.example/x/";
check("Passende Tools: sonst das zum Fehlercode", array_column(djs_solution_tools(20), "title"), ["windows-fehlercode-entschluesseln"]);

/* ---------- Verzeichnis ---------- */

$windows = new WP_Term(1, "windows", "Windows");
$posts = [
    1 => [
        new WP_Post(["ID" => 1, "post_title" => "Drucker &amp; Spooler", "post_name" => "drucker", "post_date" => "2026-03-01"]),
        new WP_Post(["ID" => 2, "post_title" => "Geheim", "post_name" => "geheim", "post_password" => "x", "post_date" => "2026-02-01", "post_content" => "Interna"]),
        new WP_Post(["ID" => 3, "post_title" => "Ohne System", "post_name" => "ohne", "post_date" => "2026-01-01", "post_content" => "<p>Ein ganzer Satz mit genug Text, damit daraus ein Kurztext wird.</p>"]),
    ],
    2 => [
        new WP_Post(["ID" => 1, "post_title" => "Outlook", "post_name" => "outlook", "post_date" => "2026-04-01"]),
        new WP_Post(["ID" => 4, "post_title" => "Debian", "post_name" => "debian", "post_date" => "2025-04-01"]),
    ],
];
$meta = [
    1 => ["solution_message" => "Fehler `0709`", "solution_code" => "0709", "solution_fix" => "Wert `x` setzen.", "solution_checked" => "2026-05-05"],
    2 => ["solution_message" => "interner Rechnername", "solution_code" => "0x1", "solution_fix" => "Kennwort", "solution_cause" => "c", "solution_keywords" => "k"],
];
$terms = [1 => [$windows], 2 => [$windows]];

$index = djs_solutions_index();
check("Verzeichnis: angemeldet", DJS_Network_Index::all()["solutions"] ?? null, $index);
check("Verzeichnis: nennt seinen Inhaltstyp", $index->post_type(), SOLUTION_POST_TYPE);
$due = static fn(): bool => isset($GLOBALS["site_options"][DJS_TOOLS_PURGE_DUE_OPTION]);
$own = $index->entries();
check("Verzeichnis: baut sich beim ersten Zugriff", array_column($own, "title"), ["Drucker & Spooler", "Geheim", "Ohne System"]);
check("Verzeichnis: der Seiten-Cache wird vorgemerkt", $due(), true);
check("Eintrag: Angaben", array_intersect_key($own[0], array_flip(["code", "fix", "text", "url", "checked", "blog_id", "site"])), [
    "code" => "0709", "fix" => "Wert `x` setzen.", "text" => "Wert x setzen.", "blog_id" => 1, "site" => "Seite 1",
    "url" => "https://seite1.example/loesungen/drucker/", "checked" => "2026-05-05",
]);
check("Eintrag: Stand ist sonst die letzte Aenderung", $own[2]["checked"], "2026-12-01");
check("Eintrag: ohne kurze Loesung der Anfang des Texts, \"fix\" bleibt leer", [$own[2]["fix"], str_starts_with($own[2]["text"], "Ein ganzer Satz")], ["", true]);
check("Passwort: keine einzige Angabe im Verzeichnis", array_filter(array_intersect_key($own[1], array_flip(["message", "code", "service", "fix", "cause", "keywords", "text"]))), []);
check("Passwort: auch nicht irgendwo im Index", (bool) preg_match("/Rechnername|Kennwort|Interna/", json_encode($site_options[$index->key()])), false);

unset($site_options[DJS_TOOLS_PURGE_DUE_OPTION]);
$index->rebuild();
check("Verzeichnis: unveraendert gebaut - Seiten-Cache bleibt", $due(), false);
$meta[1]["solution_code"] = "709";
$index->rebuild();
check("Verzeichnis: 0709 und 709 sind verschieden", $due(), true);

// Seite 2 baut ihren Index selbst, Seite 3 hat noch eine andere Fassung
$blog = 2;
$settings[2] = ["solution_archive_title" => "Hilfe"];
$terms = [1 => [new WP_Term(5, "outlook", "Outlook")], 4 => [new WP_Term(7, "linux", "Linux")]];
$second = $index->rebuild();
check("System: Kette von der obersten Ebene", [$second[0]["area"]["slug"], $second[0]["sub"]["slug"] ?? null], ["windows", "outlook"]);
$site_options[$index->key(3)] = ["v" => 999, "site" => [], "entries" => [["title" => "andere Fassung"]]];
$blog = 1;
$titles = static fn(array $entries): array => array_column($entries, "title");
check("Netzwerk: alle Seiten, andere Fassungen nicht", $titles($index->network()), ["Drucker & Spooler", "Geheim", "Ohne System", "Outlook", "Debian"]);
check("Netzwerk: Angaben einer Seite", $index->site(2)["title"] ?? "", "Hilfe");
check("Netzwerk: Seite ohne Index", $index->site(8), []);
$index->drop([2]);
check("Verwerfen: die Seite fehlt, bis sie neu baut", $titles($index->network()), ["Drucker & Spooler", "Geheim", "Ohne System"]);
$blog = 2;
$index->rebuild();
$blog = 1;

$GLOBALS["actions"]["shutdown"] = [];
$index->schedule();
$index->schedule();
check("Vormerken: ein Neubau je Aufruf", count($actions["shutdown"]), 1);

/* ---------- Katalog ---------- */

check("Katalog: nur die eigene Seite, neueste zuerst", $titles(djs_solutions_catalog("own")), ["Drucker & Spooler", "Geheim", "Ohne System"]);
$network = djs_solutions_catalog("network");
check("Katalog: Netzwerk, neueste zuerst", $titles($network), ["Outlook", "Drucker & Spooler", "Geheim", "Ohne System", "Debian"]);
$systems = djs_solutions_by_system($network);
check("Systeme: nach Namen, ohne System zuletzt", array_column($systems, "name", "slug"), ["linux" => "Linux", "windows" => "Windows", DJS_SOLUTIONS_NO_SYSTEM => "Other"]);
check("Systeme: gleicher Kurzname ist dasselbe System", $titles($systems["windows"]["entries"]), ["Outlook", "Drucker & Spooler", "Geheim"]);
check("Systeme: Symbol der Schrift, sonst das Standard-Symbol", [$systems["windows"]["icon"], $systems["linux"]["icon"]], ["laptop", djs_solution_default_icon()]);
check("Name des Systems: der genaueste Begriff", djs_solutions_system_name($network[0]), "Outlook");
check("Name des Systems: ohne System leer", djs_solutions_system_name($network[3]), "");

$settings[1]["solution_catalog_scope"] = "network";
check("Weitere Eintraege: gleicher Begriff zuerst, ohne sich selbst", $titles(djs_solutions_related(1)), ["Geheim", "Outlook"]);
check("Weitere Eintraege: begrenzt", count(djs_solutions_related(1, 1)), 1);
check("Weitere Eintraege: ohne System keine", djs_solutions_related(3), []);

check("Gemeinsame Uebersicht: auf der Hauptseite keine", djs_solutions_hub(), []);
$blog = 2;
check("Gemeinsame Uebersicht: erst, wenn die Hauptseite das Netzwerk zeigt", djs_solutions_hub(), []);
$blog = 1;
$index->rebuild();
$blog = 2;
check("Gemeinsame Uebersicht: Adresse und Titel der Hauptseite", djs_solutions_hub(), ["url" => "https://seite1.example/loesungen/", "title" => "Errors & Solutions"]);
check("Gemeinsame Uebersicht: der mitgelieferte Titel steht nicht im Verzeichnis, er folgt der Sprache des Lesers", $index->site(1)["title"], "");
$settings[2]["solution_hub"] = "own";
check("Gemeinsame Uebersicht: abschaltbar", djs_solutions_hub(), []);
$blog = 1;

// Uebersetzungen: das Plugin fuer Mehrsprachigkeit liefert sie ueber die Filter des Verzeichnisses
$filters["djs_network_index_i18n"] = static fn(array $i18n, WP_Post $post): array => in_array($post->ID, [1, 2], true)
    ? ["en" => ["title" => "Printer", "url" => "https://seite1.example/en/loesungen/drucker/", "message" => "Error", "fix" => "Set the value.", "keywords" => "print"]]
    : $i18n;
$filters["djs_network_index_site_i18n"] = static fn(): array => ["en" => ["archive" => "https://seite1.example/en/loesungen/", "title" => "Fixes"]];
$built = $index->rebuild();
check("Uebersetzung: im Verzeichnis", $built[0]["i18n"]["en"]["fix"] ?? "", "Set the value.");
check("Uebersetzung: Passwort - nur Titel und Adresse", array_keys($built[1]["i18n"]["en"]), ["title", "url"]);
$filters["djs_tools_language"] = static fn(): string => "en";
$english = djs_solutions_catalog("own");
check("Uebersetzung: Felder der Sprache", [$english[0]["title"], $english[0]["fix"], $english[0]["lang"]], ["Printer", "Set the value.", "en"]);
check("Kurztext: ein Datum beendet keinen Satz", djs_tool_summary(new WP_Post(["ID" => 901, "post_modified_gmt" => "", "post_content" => "<p>Der Fehler tritt seit dem 6. August auf jedem Server auf. Er verschwindet nach Dr. Muster nie von selbst.</p>"]), 70), "Der Fehler tritt seit dem 6. August auf jedem Server auf.");
check("Uebersetzung: Kurztext ohne kurze Loesung, ohne Fassung der Sprache", djs_solution_summary($posts[1][2], 155), "Ein ganzer Satz mit genug Text, damit daraus ein Kurztext wird.");
$site_options[$index->key(1)]["entries"][2]["i18n"] = ["en" => ["title" => "Other", "text" => "A whole sentence."]];
check("Uebersetzung: Kurztext aus der Fassung der Sprache", djs_solution_summary($posts[1][2], 155), "A whole sentence.");
check("Uebersetzung: ohne eigenen Text der urspruengliche", [$english[0]["text"], $english[2]["title"], $english[2]["lang"]], ["Wert x setzen.", "Ohne System", ""]);
check("Uebersetzung: die Suche kennt auch das Original", $english[0]["keywords"], "print Drucker & Spooler Fehler `0709`");
$blog = 2;
$settings[2] = [];
check("Uebersetzung: gemeinsame Uebersicht", djs_solutions_hub(), ["url" => "https://seite1.example/en/loesungen/", "title" => "Fixes"]);
$blog = 1;
$filters = [];

/* ---------- Strukturierte Daten ---------- */

$meta[1] += ["solution_origin" => "source", "solution_source_url" => "https://quelle.example/geheim"];
$meta[2] += ["solution_origin" => "source", "solution_source_url" => "https://quelle.example/geheim"];
$schema = djs_solution_schema($posts[1][0]);
check("Strukturierte Daten: Fehler, kurze Loesung, Quelle", [$schema["about"], $schema["description"], $schema["isBasedOn"], $schema["isAccessibleForFree"]],
    [["@type" => "Thing", "name" => "709", "description" => "Fehler 0709"], "Wert x setzen.", "https://quelle.example/geheim", true]);
$schema = djs_solution_schema($posts[1][1]);
check("Strukturierte Daten: mit Passwort keine Angabe", [array_intersect_key($schema, ["about" => 1, "description" => 1, "isBasedOn" => 1]), $schema["keywords"] ?? "", $schema["isAccessibleForFree"]], [[], "", false]);

/* ---------- Suche ---------- */

$find = static fn(string $search, array $words): string => djs_entry_search_sql(SOLUTION_POST_TYPE, djs_solution_search_keys(), $search, $words);
$sql = $find(" AND (titel)", ["0x709", "100%"]);
check("Suche: die von WordPress bleibt", str_starts_with($sql, " AND ((1=1  AND (titel)) OR ("), true);
check("Suche: jedes Wort muss vorkommen", substr_count($sql, "EXISTS (SELECT 1"), 2);
check("Suche: Meldung und Code", [str_contains($sql, "'solution_message'"), str_contains($sql, "'solution_code'")], [true, true]);
check("Suche: Platzhalter im Suchwort maskiert", str_contains($sql, addslashes("%100\\%%")), true);
check("Suche: nicht in Eintraegen mit Passwort", str_contains($sql, "wp_posts.post_password = ''"), true);
check("Suche: Ausschluss ueberlaesst sie WordPress", $find(" AND x", ["a", "-b"]), " AND x");
check("Suche: ohne Suchwoerter unveraendert", [$find("", ["a"]), $find(" AND x", [])], ["", " AND x"]);

/* ---------- Weiterleitungen ---------- */

$meta[1]["_djs_solution_old_path"] = "allgemein/drucker";
$new = "https://seite1.example/loesungen/drucker/";
foreach (["allgemein/drucker" => $new, "allgemein/drucker/comment-page-2" => $new, "allgemein/drucker/feed" => $new . "feed/",
    "allgemein/drucker/feed/atom" => $new . "feed/", "allgemein/drucker/embed" => $new, "allgemein/anderes" => "", "drucker" => "", "feed" => ""] as $path => $target) {
    check("Weiterleitung: /$path", djs_tool_redirect_for_request($path), $target);
}
// Kurzname einer weiteren Sprache: Der Filter nennt den Pfad der Hauptsprache
$filters["djs_tool_redirect_path"] = static fn(string $path): string => str_replace("printer", "drucker", $path);
check("Weiterleitung: uebersetzter Kurzname", djs_tool_redirect_for_request("allgemein/printer/comment-page-2"), $new);
unset($filters["djs_tool_redirect_path"]);
check("Weiterleitung: vor der Umleitung zur Hauptsprache (Plugin fuer Mehrsprachigkeit, Prioritaet 1)", min($priorities["template_redirect"]), 0);

/* ---------- Einstellungen ---------- */

$sections = [["title" => "", "fields" => [
    "view" => ["select", "", "", ["search" => "", "log" => ""]], "slug" => ["slug", "", ""], "open" => ["checkbox", "", ""], "count" => ["number", "", ""],
    "intro" => ["textarea", "", ""], "title" => ["text", "", ""],
]]];
check("Einstellungen: geprueft uebernommen", djs_settings_apply($sections, ["view" => "log", "slug" => "Meine Lösungen", "open" => "1", "count" => "-3", "intro" => "<b>a</b><script>x</script>", "title" => "<i>T</i>", "fremd" => "x"], ["bleibt" => 1]),
    ["bleibt" => 1, "view" => "log", "slug" => "meine-l-sungen", "open" => true, "count" => 3, "intro" => "<b>a</b>", "title" => "T"]);
$titles = [["title" => "", "fields" => ["solution_archive_title" => ["text", "", ""], "solution_help_text" => ["text", "", ""]]]];
check("Einstellungen: der mitgelieferte Text wird nicht gespeichert, er folgt der Sprache", djs_settings_apply($titles, ["solution_archive_title" => " Errors & Solutions"], ["solution_archive_title" => "Fehler"]), ["solution_help_text" => ""]);
check("Einstellungen: eigener Text und leerer Titel bleiben", [djs_settings_apply($titles, ["solution_archive_title" => "Pannen"], [])["solution_archive_title"], djs_settings_apply($titles, [], [])["solution_archive_title"]], ["Pannen", ""]);
check("Einstellungen: Unbekanntes faellt auf die erste Wahl, leere Adresse aendert nichts", djs_settings_apply($sections, ["view" => "window", "slug" => " "], ["slug" => "loesungen"]),
    ["slug" => "loesungen", "view" => "search", "open" => false, "count" => 1, "intro" => "", "title" => ""]);

// Bild (ID eines Bilds der Mediathek, auch SVG) und Farbe (Hex)
$GLOBALS["mime_types"] = [7 => "image/png", 8 => "image/svg+xml", 9 => "application/pdf"];
$media = [["title" => "", "fields" => ["bild" => ["image", "", ""], "farbe" => ["color", "", ""]]]];
$apply = static fn(array $posted): array => djs_settings_apply($media, $posted, []);
check("Einstellungen: Bild der Mediathek", $apply(["bild" => "7", "farbe" => "#20364B"]), ["bild" => 7, "farbe" => "#20364B"]);
check("Einstellungen: SVG zaehlt als Bild", $apply(["bild" => "8"])["bild"], 8);
check("Einstellungen: kein Bild (PDF, unbekannt, negativ, leer)", array_map(static fn($id): int => $apply(["bild" => $id])["bild"], ["9", "99", "-7", "", "abc"]), [0, 0, 7, 0, 0]);
check("Einstellungen: Liste statt Wert", $apply(["bild" => ["7"], "farbe" => ["#fff"]]), ["bild" => 0, "farbe" => ""]);
check("Einstellungen: Farbe mit Leerzeichen, Kurzform", [$apply(["farbe" => " #abc "])["farbe"], $apply(["farbe" => "#ABCDEF"])["farbe"]], ["#abc", "#ABCDEF"]);
check("Einstellungen: keine Farbe aus Unsinn", array_map(static fn(string $value): string => $apply(["farbe" => $value])["farbe"], ["red", "#12345", "#fff;x", "", "url(x)"]), ["", "", "", "", ""]);

echo "$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
