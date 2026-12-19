<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : guides.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Ratgeber, ohne WordPress (nachgebildet in tests/wordpress.php): php tests/guides.test.php
 *   - Angaben: Dauer, Ebene, Stand
 *   - Tools: aus Links im Text, auch Pfade und Adressen weiterer Sprachen
 *   - Kennungen der Schritte und Werte: in jeder Sprache dieselben
 *   - Verzeichnis: Schritte und Tools gezaehlt, hinter einem Passwort nichts davon
 *   - Strukturierte Daten: HowTo mit Schritten, ohne Schritte ein Artikel
 *   - Uebernehmen und Zurueckstellen: Inhalt bleibt, alte Adresse leitet weiter
 * Wie Schritte erkannt werden, prueft guide-text.test.php; was der Katalog mit "Fehler und Loesungen"
 * gemeinsam hat, solutions.test.php.
 */

require __DIR__ . "/wordpress.php";

// Nur was das Uebernehmen braucht
$taken = [];
function get_post($post): ?WP_Post {
    if ($post instanceof WP_Post) {
        return $post;
    }
    foreach ($GLOBALS["posts"][$GLOBALS["blog"]] ?? [] as $known) {
        if ($known->ID === $post) {
            return $known;
        }
    }
    return null;
}
function has_blocks(string $content): bool {
    return str_contains($content, "<!-- wp:");
}
function get_page_by_path(string $path, $output, string $type): ?WP_Post {
    foreach ($GLOBALS["posts"][$GLOBALS["blog"]] ?? [] as $post) {
        if ($post->post_type === $type && $post->post_name === $path) {
            return $post;
        }
    }
    return null;
}
function metadata_exists(string $type, int $id, string $key): bool {
    return isset($GLOBALS["meta"][$id][$key]);
}
function clean_post_cache(int $id): void {}
function get_object_taxonomies(string $type): array {
    return [];
}
function wp_set_object_terms(int $id, array $terms, string $taxonomy): void {
    $GLOBALS["taken"][$id] = $terms;
}
function wp_delete_object_term_relationships(int $id, string $taxonomy): void {
    unset($GLOBALS["taken"][$id]);
}
function djs_tool_migration_area_term(string $area, string $taxonomy): int {
    return $area !== "" ? 7 : 0;
}
function djs_tool_migration_menu_items(int $id, string $from, string $to): void {}

$functions = dirname(__DIR__) . "/functions/";
require $functions . "tools/class-tool-icons.php";
require $functions . "post-type/tool.php";
require $functions . "tools/catalog.php";
require $functions . "tools/redirects.php";
require $functions . "guides/fields.php";
require $functions . "post-type/guide.php";
require $functions . "guides/catalog.php";
require $functions . "guides/migration.php";

/* ---------- Angaben ---------- */

foreach ([["duration", "90", "90"], ["duration", "0", ""], ["duration", "-5", ""], ["duration", "bald", ""], ["duration", "999999", "60000"],
    ["level", "3", "3"], ["level", "7", ""], ["checked", "2026-12-19", "2026-12-19"], ["checked", "gestern", ""], ["keywords", " a,\n b ", "a,\n b"]] as [$key, $value, $expected]) {
    check("Angabe $key: $value", djs_guide_meta()->sanitize($key, $value), $expected);
}

/* ---------- Tools ---------- */

$tool = static fn(int $id, string $slug): array => [
    "id" => $id, "blog_id" => 1, "title" => ucfirst($slug), "menu_title" => "", "text" => "", "keywords" => "", "url" => "https://seite1.example/toolbox/$slug/",
    "kind" => "tool", "icon" => "", "in_menu" => false, "order" => 0, "date" => 0, "area" => null, "sub" => null, "image" => "",
];
$site_options[djs_tools_index_key(1)] = ["v" => DJS_TOOLS_INDEX_VERSION, "tools" => [$tool(1, "ttl"), $tool(2, "zone")]];
$site_options[djs_tools_index_key(1)]["tools"][1]["i18n"] = ["en" => ["title" => "Zone file", "url" => "https://en.seite1.example/toolbox/zone-file/"]];
$site_options[djs_tools_index_key(2)] = $site_options[djs_tools_index_key(3)] = ["v" => DJS_TOOLS_INDEX_VERSION, "tools" => []];
$titles = static fn(string $html): array => array_column(djs_guide_tools_in($html), "title");
check("Tools: Pfad und volle Adresse, jedes einmal", $titles('<a href="/toolbox/ttl/">a</a> <a href="https://www.seite1.example/toolbox/ttl">b</a> <a href="https://seite1.example/toolbox/zone/#x">c</a>'), ["Ttl", "Zone"]);
check("Tools: Adresse einer Uebersetzung", $titles('<a href="https://en.seite1.example/toolbox/zone-file/">a</a>'), ["Zone"]);
check("Tools: anderes ist keins", $titles('<a href="https://fremd.example/toolbox/ttl/">a</a> <a href="mailto:x@y.example">b</a> <a href="toolbox/ttl/">c</a>'), []);

/* ---------- Ein Ratgeber in seinen Teilen ---------- */

$content = <<<HTML
<p>Damit nichts verloren geht, kommt es auf die Reihenfolge an. Das dauert nicht lange.</p>
<h2>Das brauchst du</h2><ul><li>Zugang zum Provider</li></ul>
<h2>1. Einträge sichern</h2><p>Alle notieren.</p><p><a href="/toolbox/ttl/">TTL senken</a></p><p>Notieren: Alte Adresse; Code gültig bis (Datum)</p>
<h2>2. Umziehen</h2><p>Mit der <a href="/toolbox/zone/">Zonendatei</a> und <a href="/toolbox/ttl/">TTL</a>.</p>
<h2>Fazit</h2><p>Geschafft.</p>
HTML;
$guide_post = new WP_Post(["ID" => 1, "post_type" => GUIDE_POST_TYPE, "post_title" => "Domain &amp; Umzug", "post_name" => "domain", "post_content" => $content, "post_date" => "2026-03-01"]);
$guide = djs_guide_read($guide_post);
check("Schritt: Text ohne Tool-Absatz und Werte", $guide["steps"][0]["html"], "<p>Alle notieren.</p>");
check("Schritt: seine Tools und Werte", [array_column($guide["steps"][0]["tools"], "title"), array_column($guide["steps"][0]["values"], "label")], [["Ttl"], ["Alte Adresse", "Code gültig bis"]]);
check("Schritt: ein Link im Satz bleibt stehen", str_contains($guide["steps"][1]["html"], 'href="/toolbox/zone/"'), true);
check("Tools: jedes zaehlt einmal", djs_guide_tool_count($guide), 2);

$english = str_replace(["Das brauchst du", "Einträge sichern", "Umziehen", "Fazit", "Notieren: Alte Adresse; Code gültig bis (Datum)"], ["What you need", "Back up records", "Move", "Conclusion", "Note down: Old address; Code expires (date)"], $content);
$translated = djs_guide_read($guide_post, $english);
check("Uebersetzung: Schritte und Werte der Sprache", [array_column($translated["steps"], "name"), $translated["steps"][0]["values"][1]["label"], $translated["needs"]["title"]], [["Back up records", "Move"], "Code expires", "What you need"]);
$keys = static fn(array $guide): array => [array_column($guide["steps"], "key"), array_column($guide["steps"][0]["values"], "key")];
check("Uebersetzung: dieselben Kennungen, Haken gelten in jeder Sprache", $keys($translated), $keys($guide));
// Die Einteilung kommt aus der Hauptsprache, nicht aus den Woertern der Uebersetzung
$plan_post = new WP_Post(["ID" => 41, "post_type" => GUIDE_POST_TYPE, "post_content" => "<h2>Werkzeug</h2><ul><li>Zange</li></ul><h2>Laden</h2><p>Notieren: Port; Ablauf (Datum)</p><h2>Testen</h2><p>b</p><h2>Fazit</h2><p>c</p>"]);
$foreign = djs_guide_read($plan_post, "<h2>Have this at hand</h2><ul><li>Pliers</li></ul><h2>Background</h2><p>Write this down: Port; Expires (date)</p><h2>Test</h2><p>Careful: hot</p><h2>Bottom line</h2><p>c</p>");
check("Uebersetzung: Schritte, Benoetigtes und Schluss wie in der Hauptsprache",
    [array_column($foreign["steps"], "name"), $foreign["needs"]["title"], $foreign["skipped"], $foreign["outro"]],
    [["Background", "Test"], "Have this at hand", ["Bottom line"], "<h2>Bottom line</h2><p>c</p>"]);
check("Uebersetzung: Werte wie in der Hauptsprache, ein anderer Doppelpunkt nicht",
    [array_column($foreign["steps"][0]["values"], "type"), array_column($foreign["steps"][0]["values"], "key") === array_column(djs_guide_read($plan_post)["steps"][0]["values"], "key"), $foreign["steps"][1]["html"]],
    [["text", "date"], true, "<p>Careful: hot</p>"]);
check("Uebersetzung: andere Zahl an Schritten - eigene Kennungen", $keys(djs_guide_read($guide_post, $english . "<h2>3. Extra</h2>"))[0] === $keys($guide)[0], false);

$meta[1]["guide_level"] = "3";
check("Ebene: die Angabe am Beitrag gilt", djs_guide_read($guide_post)["steps"], []);
unset($meta[1]["guide_level"]);

/* ---------- Verzeichnis ---------- */

$posts = [1 => [
    $guide_post,
    new WP_Post(["ID" => 2, "post_type" => GUIDE_POST_TYPE, "post_title" => "Geheim", "post_name" => "geheim", "post_password" => "x", "post_date" => "2026-02-01", "post_content" => $content]),
    new WP_Post(["ID" => 3, "post_type" => "post", "post_title" => "Beitrag", "post_name" => "beitrag", "post_content" => $content]),
]];
$terms = [1 => [new WP_Term(1, "domain", "Domain")]];
$meta[1] += ["guide_duration" => "90", "guide_checked" => "2026-05-05", "guide_keywords" => "Providerwechsel"];
$index = djs_guides_index();
check("Verzeichnis: nennt seinen Inhaltstyp", $index->post_type(), GUIDE_POST_TYPE);
$entries = $index->entries();
check("Verzeichnis: nur Ratgeber", array_column($entries, "title"), ["Domain & Umzug", "Geheim"]);
check("Eintrag: gezaehlt und geordnet", array_intersect_key($entries[0], array_flip(["steps", "tools", "duration", "checked", "keywords", "url"])),
    ["keywords" => "Providerwechsel", "steps" => 2, "tools" => ["seite1.example/toolbox/ttl", "seite1.example/toolbox/zone"], "duration" => 90, "url" => "https://seite1.example/ratgeber/domain/", "checked" => "2026-05-05"]);
check("Katalog: Adressen zaehlen, sobald dort ein Tool liegt", [djs_guides_count_tools($entries[0])["tools"], djs_guides_count_tools(["tools" => ["seite1.example/toolbox/ttl", "seite1.example/kontakt", "seite1.example/toolbox/fehlt"]])["tools"], djs_guides_count_tools(["tools" => []])["tools"]], [2, 1, 0]);
check("Eintrag: Kurztext in ganzen Saetzen", str_starts_with($entries[0]["text"], "Damit nichts verloren geht"), true);
check("Passwort: keine einzige Angabe", [$entries[1]["text"], $entries[1]["steps"], $entries[1]["tools"], (bool) preg_match("/verloren|Zugang/", json_encode($entries[1]))], ["", 0, [], false]);
check("Bereiche: Symbol ohne eigenes", djs_guides_by_area($entries)[DJS_GUIDES_NO_AREA]["icon"], djs_guide_default_icon());

$filters["djs_network_index_i18n"] = static fn(array $i18n, WP_Post $post): array => $post->ID === 1 ? ["en" => ["title" => "Move a domain", "url" => "https://seite1.example/en/ratgeber/domain/", "text" => "The order matters.", "keywords" => "transfer"]] : [];
$index->rebuild();
$filters["djs_tools_language"] = static fn(): string => "en";
$first = djs_guides_catalog("own")[0];
check("Uebersetzung: im Katalog, die Suche kennt auch das Original", [$first["title"], $first["text"], $first["keywords"], $first["steps"]], ["Move a domain", "The order matters.", "transfer Providerwechsel Domain & Umzug", 2]);
check("Uebersetzung: Kurztext der Sprache", djs_guide_summary($guide_post, 155), "The order matters.");
$filters = [];

/* ---------- Strukturierte Daten ---------- */

$schema = djs_guide_schema($guide_post, $guide);
check("Strukturierte Daten: HowTo mit Dauer, Bedarf und Tools", [$schema["@type"], $schema["name"], $schema["totalTime"], $schema["supply"][0]["name"], array_column($schema["tool"], "name")],
    ["HowTo", "Domain & Umzug", "PT90M", "Zugang zum Provider", ["Ttl", "Zone"]]);
check("Strukturierte Daten: ein Schritt", $schema["step"][0], ["@type" => "HowToStep", "position" => 1, "name" => "Einträge sichern", "url" => "https://seite1.example/ratgeber/domain/#step-1", "text" => "Alle notieren."]);
$schema = djs_guide_schema($posts[1][1], []);
check("Strukturierte Daten: mit Passwort ein Artikel ohne Angaben", [$schema["@type"], $schema["headline"], array_intersect_key($schema, array_flip(["step", "tool", "supply", "description", "totalTime"])), $schema["isAccessibleForFree"]], ["Article", "Geheim", [], false]);

/* ---------- Beitraege uebernehmen ---------- */

$wpdb = new class extends Fake_Wpdb {
    public function update(string $table, array $data, array $where): int {
        $post = get_post($where["ID"]);
        foreach ($data as $key => $value) {
            $post->$key = $value;
        }
        return 1;
    }
    // Suche nach Beitraegen, die nach einer Anleitung aussehen (DJS_Entry_Takeover::find)
    public function prepare(string $sql, ...$args): string {
        return $sql;
    }
    public function get_col(string $sql): array {
        return ["3", "8"];
    }
};
$post = get_post(3);
$post->post_status = "publish";
$migrated = [];
$actions["djs_guide_migrated"] = [static function (int $id) use (&$migrated): void { $migrated[] = $id; }];
$text = "<h2>Laden</h2><p>a</p><h2>Einrichten</h2><p>b</p><h2>Testen</h2><p>c</p>";
$posts[1][] = new WP_Post(["ID" => 8, "post_type" => "post", "post_content" => $text]);
$row = djs_guide_migration_row($post);
check("Probelauf: zwei Schritte sind erkannt, aber nicht vorab angehakt", [count($row["guide"]["steps"]), $row["notes"], $row["ready"]], [2, [], false]);
check("Probelauf: ohne Schritte ein Hinweis", count(djs_guide_migration_row(new WP_Post(["post_content" => "<p>Nur Text</p>"]))["notes"]), 1);
check("Probelauf: angehakt ist nur, was nach einer Anleitung aussieht", [
    djs_guide_migration_row(get_post(8))["ready"],
    djs_guide_migration_row(new WP_Post(["ID" => 9, "post_type" => "post", "post_content" => $text]))["ready"],
], [true, false]);
check("Uebernehmen", djs_guide_migrate_post(3, "Domain"), true);
check("Uebernehmen: Typ, Bereich und alte Adresse", [$post->post_type, $taken[3], $meta[3]["_djs_guide_old_path"], $migrated], [GUIDE_POST_TYPE, [7], "blog/beitrag", [3]]);
check("Uebernehmen: der Inhalt bleibt Zeichen fuer Zeichen", $post->post_content, $content);
check("Uebernehmen: nicht zweimal", djs_guide_migrate_post(3, ""), "Not a post.");
check("Weiterleitung: alte Adresse und ihre Kommentarseiten", [djs_tool_redirect_for_request("blog/beitrag"), djs_tool_redirect_for_request("blog/beitrag/comment-page-2")], array_fill(0, 2, "https://seite1.example/ratgeber/beitrag/"));
check("Zuruecktun", djs_guide_revert_post(3), true);
check("Zuruecktun: wieder ein Beitrag, nichts Gemerktes bleibt", [$post->post_type, $post->post_content === $content, isset($taken[3]), isset($meta[3]["_djs_guide_old_path"])], ["post", true, false, false]);
check("Zuruecktun: nur, was uebernommen wurde", djs_guide_revert_post(1), "Not an entry taken over from a post.");
$posts[1][] = new WP_Post(["ID" => 4, "post_type" => GUIDE_POST_TYPE, "post_name" => "beitrag"]);
check("Uebernehmen: gibt es den Namen schon, bleibt der Beitrag", [djs_guide_migrate_post(3, ""), $post->post_type], ["An entry with this name already exists.", "post"]);

echo "$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
