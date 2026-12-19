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

// Vorhandene Beitraege nach "Fehler und Loesungen" uebernehmen: Fehler und Loesungen > Beitraege
// uebernehmen, pro Seite des Netzwerks (DJS_Entry_Takeover).
//
// Beschriftete Absaetze (Meldung, Ursache, Hinweis, Quelle) wandern dabei in die Felder
// (DJS_Solution_Text). Der urspruengliche Inhalt bleibt gespeichert, der Schritt laesst sich zuruecknehmen.
//
// Wie beim Umzug der Tools direkt in der Datenbank und nicht ueber wp_update_post(): Dort liefe der
// Inhalt durch die KSES-Filter, die bei Benutzern ohne unfiltered_html Teile entfernen.

const DJS_SOLUTION_MIGRATION_PAGE = "djs-solution-migration";
// Felder, die im Beitrag als beschriftete Absaetze stehen (DJS_Solution_Text::split und ::join)
const DJS_SOLUTION_PARAGRAPH_FIELDS = ["message", "cause", "fix", "note", "source_name", "source_url"];

function djs_solution_takeover(): DJS_Entry_Takeover {
    static $takeover = null;
    return $takeover ??= new DJS_Entry_Takeover([
        "type" => SOLUTION_POST_TYPE,
        "taxonomy" => SOLUTION_TAXONOMY,
        "meta" => "_djs_solution_",
        "marker" => "old_content",
        "page" => DJS_SOLUTION_MIGRATION_PAGE,
        "no_area" => "fehler|problem|error|solution|lösung",
        "slug" => "djs_solution_slug",
        "index" => "djs_solutions_index",
        "suggest" => "djs_solution_migration_suggestions",
        "row" => "djs_solution_migration_row",
        "head" => static fn(): array => [__("Error code", DJS_POSTTYPE_PLUGIN), __("Recognised fields", DJS_POSTTYPE_PLUGIN)],
        "cells" => "djs_solution_migration_cells",
        "convert" => static fn(int $post_id, array $row) => djs_solution_migrate_post($post_id, sanitize_text_field($row["area"] ?? ""), $row["code"] ?? ""),
        "revert" => "djs_solution_revert_post",
        "missing" => "djs_solution_missing",
        "notice" => "djs_solution_theme_notice",
        "texts" => "djs_solution_migration_texts",
    ]);
}
djs_solution_takeover()->hooks();

function djs_solution_migration_texts(): array {
    return [
        "intro" => __("Turns posts of this site into entries under Errors & Solutions. ID, comments, pictures and categories stay, the old address is redirected. Paragraphs that begin with \"Meldung:\", \"Ursache:\", \"Hinweis:\" or \"Quelle:\" move into the fields; everything else stays in the content.", DJS_POSTTYPE_PLUGIN),
        "suggestions" => __("Posts whose title or structure looks like troubleshooting.", DJS_POSTTYPE_PLUGIN),
        "area" => __("System (\"Linux > Debian\")", DJS_POSTTYPE_PLUGIN),
        "area_label" => __("System", DJS_POSTTYPE_PLUGIN),
        "take" => __("Take over the selected posts", DJS_POSTTYPE_PLUGIN),
        "take_confirm" => "confirmSolutions",
        "revert_intro" => __("Turning an entry back restores address and content of the post. If the entry was edited in the meantime, the edited version is kept and message, cause, solution, note and source become paragraphs again. The other fields are kept in case you take the post over once more.", DJS_POSTTYPE_PLUGIN),
        "revert" => __("Turn selected entries back into posts", DJS_POSTTYPE_PLUGIN),
        "revert_confirm" => "confirmSolutionsRevert",
    ];
}

// Beitraege, die nach einer Fehlerbehebung aussehen - nach Woertern im Titel, Beschriftungen im
// Inhalt oder weil es um einen Fehler geht und Befehle vorkommen.
function djs_solution_migration_suggestions(): array {
    $conditions = [];
    foreach (["Fehler", "Error", "Ereignis ", "Event ID", "Problem", "startet nicht", "funktioniert nicht", "0x0", "0x8", "ERR_"] as $word) {
        $conditions[] = DJS_Entry_Takeover::contains("post_title", $word);
    }
    foreach (["Ursache", "Lösung", "Meldung", "Fehlermeldung"] as $label) {
        $conditions[] = DJS_Entry_Takeover::contains("post_content", $label . ":");
        $conditions[] = DJS_Entry_Takeover::contains("post_content", $label . "</strong>:");
    }
    $conditions[] = "(" . DJS_Entry_Takeover::contains("post_content", "Fehler") . " AND " . DJS_Entry_Takeover::contains("post_content", "<code") . ")";
    return DJS_Entry_Takeover::find($conditions);
}

function djs_solution_migration_row(WP_Post $post): array {
    $split = DJS_Solution_Text::split($post->post_content);
    $codes = DJS_Solution_Text::codes($post->post_title . "\n" . ($split["fields"]["message"] ?? ""));
    return [
        // Schon einmal uebernommen und zurueckgestellt: der Fehlercode von damals
        "code" => djs_solution_get($post->ID, "code") ?: ($codes[0] ?? ""),
        "fields" => $split["fields"],
        "notes" => mb_strlen(DJS_Solution_Text::plain($post->post_content)) < 120 ? [__("Contains hardly any text, possibly only a video.", DJS_POSTTYPE_PLUGIN)] : [],
        "ready" => isset($split["fields"]["fix"]) || isset($split["fields"]["message"]) || isset($split["fields"]["cause"]),
    ];
}

function djs_solution_migration_cells(array $row, string $name): void {
    $labels = djs_solution_fields(); ?>
    <td><input type="text" name="<?php echo esc_attr($name); ?>[code]" value="<?php echo esc_attr($row["code"]); ?>" aria-label="<?php esc_attr_e("Error code", DJS_POSTTYPE_PLUGIN); ?>"></td>
    <td><?php if ($row["fields"]) { ?>
        <details>
            <summary><?php echo esc_html(implode(", ", array_map(static fn(string $key): string => $labels[$key][1], array_keys(array_diff_key($row["fields"], ["source_url" => 1]))))); ?></summary>
            <dl>
                <?php foreach ($row["fields"] as $key => $value) { ?>
                    <dt><strong><?php echo esc_html($labels[$key][1]); ?></strong></dt><dd><?php echo esc_html($value); ?></dd>
                <?php } ?>
            </dl>
        </details>
    <?php } else {
        esc_html_e("None - the content stays as it is, the fields can be filled in afterwards.", DJS_POSTTYPE_PLUGIN);
    } ?></td>
<?php }

// Kennung des Stands nach dem Umzug: Wer danach etwas aendert, bekommt beim Zurueckstellen seine Fassung.
function djs_solution_migration_state(int $post_id): string {
    $values = djs_solution_values($post_id);
    return md5((string) get_post_field("post_content", $post_id, "raw") . "\0" . wp_json_encode(array_intersect_key($values, array_flip(DJS_SOLUTION_PARAGRAPH_FIELDS))));
}

// Rueckgabe: true oder eine Fehlermeldung.
function djs_solution_migrate_post(int $post_id, string $system, string $code) {
    $post = get_post($post_id);
    $refusal = djs_solution_takeover()->refusal($post);
    if ($refusal !== "") {
        return $refusal;
    }
    $split = DJS_Solution_Text::split($post->post_content);
    // Was das Feld nicht ganz fasst, darf nicht aus dem Inhalt verschwinden.
    foreach ($split["fields"] as $key => $value) {
        if (djs_solution_sanitize($key, $value) !== $value) {
            $split["content"] = $post->post_content;
            break;
        }
    }
    $done = djs_solution_takeover()->take($post_id, $system, $split["content"], static function (int $post_id) use ($split, $code): void {
        djs_solution_save($post_id, $split["fields"] + ["code" => $code] + (isset($split["fields"]["source_name"]) ? ["origin" => "source"] : []));
        update_post_meta($post_id, "_djs_solution_state", djs_solution_migration_state($post_id));
    });
    if ($done === true) {
        do_action("djs_solution_migrated", $post_id);
    }
    return $done;
}

// Rueckgabe: true oder eine Fehlermeldung.
function djs_solution_revert_post(int $post_id) {
    $post = get_post($post_id);
    $content = null;
    if (djs_solution_takeover()->is_taken_over($post)) {
        // Seit dem Umzug unveraendert: der urspruengliche Inhalt. Sonst der heutige mit den Feldern als Absaetzen.
        $content = djs_solution_migration_state($post_id) === (string) get_post_meta($post_id, "_djs_solution_state", true)
            ? (string) get_post_meta($post_id, "_djs_solution_old_content", true)
            : DJS_Solution_Text::join(djs_solution_values($post_id), $post->post_content);
    }
    $done = djs_solution_takeover()->give_back($post_id, $content);
    if ($done !== true) {
        return $done;
    }
    // Fehlercode, Dienst, Stand, Tools und Stichwoerter haben im Beitrag keinen Platz. Sie bleiben gespeichert
    // und gelten wieder, wenn der Beitrag noch einmal uebernommen wird.
    foreach (array_merge(DJS_SOLUTION_PARAGRAPH_FIELDS, ["origin"]) as $key) {
        delete_post_meta($post_id, DJS_SOLUTION_META_PREFIX . $key);
    }
    do_action("djs_solution_reverted", $post_id);
    return true;
}
