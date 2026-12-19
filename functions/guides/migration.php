<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : migration.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

require_once DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "entries/class-entry-takeover.php";

// Vorhandene Beitraege als Ratgeber uebernehmen: Ratgeber > Beitraege uebernehmen, pro Seite des Netzwerks
// (DJS_Entry_Takeover). Der Inhalt bleibt Zeichen fuer Zeichen, wie er ist - die Schritte liest die Seite beim
// Anzeigen aus den Zwischenueberschriften (DJS_Guide_Text).

const DJS_GUIDE_MIGRATION_PAGE = "djs-guide-migration";
// Ab so vielen Schritten sieht ein Beitrag nach einer Anleitung aus
const DJS_GUIDE_MIGRATION_STEPS = 3;

function djs_guide_takeover(): DJS_Entry_Takeover {
    static $takeover = null;
    return $takeover ??= new DJS_Entry_Takeover([
        "type" => GUIDE_POST_TYPE,
        "taxonomy" => GUIDE_TAXONOMY,
        "meta" => "_djs_guide_",
        "marker" => "old_path",
        "page" => DJS_GUIDE_MIGRATION_PAGE,
        "no_area" => "ratgeber|how-?to|guide",
        "slug" => "djs_guide_slug",
        "index" => "djs_guides_index",
        "suggest" => "djs_guide_migration_suggestions",
        "row" => "djs_guide_migration_row",
        "head" => static fn(): array => [__("Recognised steps", DJS_POSTTYPE_PLUGIN)],
        "cells" => "djs_guide_migration_cells",
        "convert" => static fn(int $post_id, array $row) => djs_guide_migrate_post($post_id, sanitize_text_field($row["area"] ?? "")),
        "revert" => "djs_guide_revert_post",
        "missing" => "djs_guide_missing",
        "notice" => "djs_guide_theme_notice",
        "texts" => "djs_guide_migration_texts",
    ]);
}
djs_guide_takeover()->hooks();

function djs_guide_migration_texts(): array {
    return [
        "intro" => __("Turns posts of this site into guides. ID, content, comments, pictures and categories stay, the old address is redirected. The steps are the subheadings of the post; numbers in front of them (\"1.\", \"Schritt 1:\") are not shown twice.", DJS_POSTTYPE_PLUGIN),
        "suggestions" => __("Posts with several subheadings that look like instructions.", DJS_POSTTYPE_PLUGIN),
        "area" => __("Area (\"Network > Cabling\")", DJS_POSTTYPE_PLUGIN),
        "area_label" => __("Area", DJS_POSTTYPE_PLUGIN),
        "take" => __("Take over the selected posts", DJS_POSTTYPE_PLUGIN),
        "take_confirm" => "confirmGuides",
        "revert_intro" => __("Turning a guide back gives the post its old address again. The content stays as it is now.", DJS_POSTTYPE_PLUGIN),
        "revert" => __("Turn selected guides back into posts", DJS_POSTTYPE_PLUGIN),
        "revert_confirm" => "confirmGuidesRevert",
    ];
}

// Beitraege, die nach einer Anleitung aussehen: nummerierte Schritte, oder Zwischenueberschriften und ein Titel,
// der von einem Vorhaben spricht. Erst grob aus der Datenbank, dann nach den erkannten Schritten.
function djs_guide_migration_suggestions(): array {
    $title = [];
    foreach (["nleitung", "chritt", "einrichten", "installieren", "nstallation", "erstellen", "bauen", "umbauen", "ufbau", "umziehen", "wechseln", "umstellen", "umwandeln", "umr", "anschlie",
        "montieren", "ontage", "onfigur", "aktualisieren", "pdate", "kalibrieren", "aktivieren", "archivier", "nutzen", "how to", "set up", "install"] as $word) {
        $title[] = DJS_Entry_Takeover::contains("post_title", $word);
    }
    $content = [];
    foreach (["Schritt 1", "Step 1", ">1. ", ">1) "] as $mark) {
        $content[] = DJS_Entry_Takeover::contains("post_content", $mark);
    }
    $ids = DJS_Entry_Takeover::find([
        "(" . DJS_Entry_Takeover::contains("post_content", "<h") . " AND (" . implode(" OR ", array_merge($title, $content)) . "))",
    ]);
    return array_values(array_filter($ids, static function (int $post_id): bool {
        $post = get_post($post_id);
        return $post instanceof WP_Post && count(djs_guide_read($post)["steps"]) > 1;
    }));
}

// Angehakt ist nur, was nach einer Anleitung aussieht: Zwischenueberschriften hat auch ein Fachartikel, und seine
// Abschnitte waeren keine Schritte zum Abhaken.
function djs_guide_migration_row(WP_Post $post): array {
    static $suggested = null;
    $suggested ??= array_flip(djs_guide_migration_suggestions());
    $guide = djs_guide_read($post);
    $count = count($guide["steps"]);
    return [
        "guide" => $guide,
        "notes" => $count ? [] : [__("No steps recognised - the post needs at least two subheadings.", DJS_POSTTYPE_PLUGIN)],
        "ready" => $count >= DJS_GUIDE_MIGRATION_STEPS && isset($suggested[$post->ID]),
    ];
}

function djs_guide_migration_cells(array $row, string $name): void { ?>
    <td><?php djs_guide_outline($row["guide"], true); ?></td>
<?php }

// Die erkannten Schritte zum Nachsehen; $folded: erst nach einem Klick.
function djs_guide_outline(array $guide, bool $folded = false): void {
    if (!$guide["steps"]) {
        echo esc_html__("None", DJS_POSTTYPE_PLUGIN);
        return;
    }
    $count = count($guide["steps"]);
    $tools = djs_guide_tool_count($guide);
    /* translators: %s: number of steps */
    $facts = [sprintf(_n("%s step", "%s steps", $count, DJS_POSTTYPE_PLUGIN), number_format_i18n($count))];
    if ($tools) {
        /* translators: %s: number of tools */
        $facts[] = sprintf(_n("%s tool", "%s tools", $tools, DJS_POSTTYPE_PLUGIN), number_format_i18n($tools));
    }
    echo $folded ? "<details><summary>" . esc_html(implode(", ", $facts)) . "</summary>" : "<p><strong>" . esc_html(implode(", ", $facts)) . "</strong></p>";
    echo '<ol class="djs-guide-outline">';
    foreach ($guide["steps"] as $step) {
        $extra = array_merge(
            array_map(static fn(array $tool): string => djs_tool_plain_text((string) $tool["title"]), $step["tools"]),
            array_column($step["values"], "label")
        );
        echo "<li>" . esc_html($step["name"]) . ($extra ? "<br><small>" . esc_html(implode(", ", $extra)) . "</small>" : "") . "</li>";
    }
    echo "</ol>";
    if ($guide["needs"]) {
        /* translators: %s: heading, e.g. "Voraussetzungen" */
        echo "<p>" . esc_html(sprintf(__("What you need: section \"%s\"", DJS_POSTTYPE_PLUGIN), DJS_Guide_Text::plain($guide["needs"]["title"]))) . "</p>";
    }
    if ($guide["skipped"]) {
        /* translators: %s: list of headings */
        echo "<p>" . esc_html(sprintf(__("Not a step: %s", DJS_POSTTYPE_PLUGIN), implode(", ", $guide["skipped"]))) . "</p>";
    }
    echo $folded ? "</details>" : "";
}

// Rueckgabe: true oder eine Fehlermeldung.
function djs_guide_migrate_post(int $post_id, string $area) {
    $done = djs_guide_takeover()->take($post_id, $area);
    if ($done === true) {
        do_action("djs_guide_migrated", $post_id);
    }
    return $done;
}

// Rueckgabe: true oder eine Fehlermeldung. Dauer, Stand und Suchbegriffe bleiben gespeichert und gelten wieder,
// wenn der Beitrag noch einmal uebernommen wird.
function djs_guide_revert_post(int $post_id) {
    $done = djs_guide_takeover()->give_back($post_id);
    if ($done === true) {
        do_action("djs_guide_reverted", $post_id);
    }
    return $done;
}
