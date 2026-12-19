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

// Vorhandene Beitraege nach "Fehler und Loesungen" uebernehmen: Fehler und Loesungen > Beitraege
// uebernehmen, pro Seite des Netzwerks.
//
// Ein Beitrag wird an Ort und Stelle umgeschrieben: ID, Kommentare, Bilder, Versionen und Kategorien
// bleiben. Beschriftete Absaetze (Meldung, Ursache, Hinweis, Quelle) wandern in die Felder
// (DJS_Solution_Text), die alte Adresse leitet weiter (functions/tools/redirects.php). Der
// urspruengliche Inhalt bleibt gespeichert, der Schritt laesst sich zuruecknehmen.
//
// Wie beim Umzug der Tools direkt in der Datenbank und nicht ueber wp_update_post(): Dort liefe der
// Inhalt durch die KSES-Filter, die bei Benutzern ohne unfiltered_html Teile entfernen.

const DJS_SOLUTION_MIGRATION_PAGE = "djs-solution-migration";
const DJS_SOLUTION_MIGRATION_LIMIT = 100;
// Felder, die im Beitrag als beschriftete Absaetze stehen (DJS_Solution_Text::split und ::join)
const DJS_SOLUTION_PARAGRAPH_FIELDS = ["message", "cause", "fix", "note", "source_name", "source_url"];

add_action("admin_menu", function (): void {
    add_submenu_page(
        "edit.php?post_type=" . SOLUTION_POST_TYPE,
        esc_html__("Take over posts", DJS_POSTTYPE_PLUGIN),
        esc_html__("Take over posts", DJS_POSTTYPE_PLUGIN),
        "manage_options",
        DJS_SOLUTION_MIGRATION_PAGE,
        "djs_solution_migration_page"
    );
});

function djs_solution_migration_url(array $args = []): string {
    return add_query_arg(array_merge(["post_type" => SOLUTION_POST_TYPE, "page" => DJS_SOLUTION_MIGRATION_PAGE], $args), admin_url("edit.php"));
}

// Beitraege, die nach einer Fehlerbehebung aussehen - nach Woertern im Titel, Beschriftungen im
// Inhalt oder weil es um einen Fehler geht und Befehle vorkommen. Mit Kategorie oder Suchwort stattdessen alle passenden Beitraege.
function djs_solution_migration_post_ids(int $category, string $search): array {
    if ($category > 0 || $search !== "") {
        return array_map("intval", get_posts([
            "post_type" => "post",
            "post_status" => ["publish", "private", "draft"],
            "posts_per_page" => DJS_SOLUTION_MIGRATION_LIMIT,
            "cat" => $category > 0 ? $category : "",
            "s" => $search,
            "orderby" => "date",
            "order" => "DESC",
            "fields" => "ids",
        ]));
    }
    global $wpdb;
    $conditions = [];
    foreach (["Fehler", "Error", "Ereignis ", "Event ID", "Problem", "startet nicht", "funktioniert nicht", "0x0", "0x8", "ERR_"] as $word) {
        $conditions[] = $wpdb->prepare("post_title LIKE %s", "%" . $wpdb->esc_like($word) . "%");
    }
    foreach (["Ursache", "Lösung", "Meldung", "Fehlermeldung"] as $label) {
        foreach ([$label . ":", $label . "</strong>:"] as $text) {
            $conditions[] = $wpdb->prepare("post_content LIKE %s", "%" . $wpdb->esc_like($text) . "%");
        }
    }
    $conditions[] = $wpdb->prepare("(post_content LIKE %s AND post_content LIKE %s)", "%Fehler%", "%<code%");
    return array_map("intval", $wpdb->get_col($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status IN ('publish', 'private', 'draft')"
        . " AND (" . implode(" OR ", $conditions) . ") ORDER BY post_date DESC LIMIT %d",
        DJS_SOLUTION_MIGRATION_LIMIT
    )));
}

// Vorschlag fuer das System: die tiefste Kategorie des Beitrags, die keine Sammelkategorie ist.
function djs_solution_migration_system(int $post_id): string {
    $best = ["", -1];
    foreach (get_the_category($post_id) as $category) {
        $chain = array_merge([$category], array_map("get_category", get_ancestors($category->term_id, "category")));
        foreach ($chain as $up => $term) {
            $depth = count($chain) - $up;
            if ($term instanceof WP_Term && $depth > $best[1] && !preg_match('/allgemein|uncategorized|fehler|problem|error|solution|lösung|anleitung|tipps/iu', $term->name)) {
                $best = [$term->name, $depth];
                break;
            }
        }
    }
    return $best[0];
}

// Zeilen fuer den Probelauf: [ID => ["post", "old_url", "new_url", "system", "code", "fields", "notes", "checked"]]
function djs_solution_migration_candidates(int $category = 0, string $search = ""): array {
    $rows = [];
    foreach (djs_solution_migration_post_ids($category, $search) as $post_id) {
        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            continue;
        }
        $split = DJS_Solution_Text::split($post->post_content);
        $codes = DJS_Solution_Text::codes($post->post_title . "\n" . ($split["fields"]["message"] ?? ""));
        $notes = [];
        if (djs_solution_migration_taken($post)) {
            $notes[] = __("An entry with this name already exists.", DJS_POSTTYPE_PLUGIN);
        }
        if ($post->post_status !== "publish") {
            $notes[] = sprintf(__("Status: %s", DJS_POSTTYPE_PLUGIN), $post->post_status);
        }
        if (mb_strlen(DJS_Solution_Text::plain($post->post_content)) < 120) {
            $notes[] = __("Contains hardly any text, possibly only a video.", DJS_POSTTYPE_PLUGIN);
        }
        $structured = isset($split["fields"]["fix"]) || isset($split["fields"]["message"]) || isset($split["fields"]["cause"]);
        $rows[$post_id] = [
            "post" => $post,
            "old_url" => (string) get_permalink($post),
            "new_url" => home_url(user_trailingslashit(djs_solution_slug() . "/" . $post->post_name)),
            "system" => djs_solution_migration_system($post_id),
            // Schon einmal uebernommen und zurueckgestellt: der Fehlercode von damals
            "code" => djs_solution_get($post_id, "code") ?: ($codes[0] ?? ""),
            "fields" => $split["fields"],
            "notes" => $notes,
            // Vorab angehakt ist nur, was erkennbar gegliedert und unauffaellig ist.
            "checked" => $structured && !$notes,
        ];
    }
    // Was uebernommen werden kann, zuerst
    uasort($rows, static fn(array $a, array $b): int => (int) $b["checked"] <=> (int) $a["checked"]);
    return $rows;
}

function djs_solution_migration_taken(WP_Post $post): bool {
    return $post->post_name !== "" && get_page_by_path($post->post_name, OBJECT, SOLUTION_POST_TYPE) instanceof WP_Post;
}

// Pfad der Adresse eines Beitrags, wie ihn eine Anfrage traegt (djs_tool_request_path); "" ohne eigene Adresse.
function djs_solution_migration_path(WP_Post $post): string {
    $url = (string) get_permalink($post);
    if ($post->post_status !== "publish" || wp_parse_url($url, PHP_URL_QUERY)) {
        return "";
    }
    $path = djs_tool_normalize_path($url);
    $home = djs_tool_normalize_path(home_url("/"));
    return $home !== "" && str_starts_with($path, $home . "/") ? substr($path, strlen($home) + 1) : $path;
}

// Kennung des Stands nach dem Umzug: Wer danach etwas aendert, bekommt beim Zurueckstellen seine Fassung.
function djs_solution_migration_state(int $post_id): string {
    $values = djs_solution_values($post_id);
    return md5((string) get_post_field("post_content", $post_id, "raw") . "\0" . wp_json_encode(array_intersect_key($values, array_flip(DJS_SOLUTION_PARAGRAPH_FIELDS))));
}

// Die Zahl der Beitraege je Kategorie und Schlagwort zaehlt nur Beitraege - nach dem Wechsel neu zaehlen.
function djs_solution_migration_recount(int $post_id): void {
    foreach (get_object_taxonomies("post") as $taxonomy) {
        $ids = wp_get_object_terms($post_id, $taxonomy, ["fields" => "tt_ids"]);
        if (is_array($ids) && $ids) {
            wp_update_term_count_now(array_map("intval", $ids), $taxonomy);
        }
    }
}

// Rueckgabe: true oder eine Fehlermeldung.
function djs_solution_migrate_post(int $post_id, string $system, string $code) {
    global $wpdb;
    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== "post") {
        return __("Not a post.", DJS_POSTTYPE_PLUGIN);
    }
    if (djs_solution_migration_taken($post)) {
        return __("An entry with this name already exists.", DJS_POSTTYPE_PLUGIN);
    }

    $split = DJS_Solution_Text::split($post->post_content);
    // Was das Feld nicht ganz fasst, darf nicht aus dem Inhalt verschwinden.
    foreach ($split["fields"] as $key => $value) {
        if (djs_solution_sanitize($key, $value) !== $value) {
            $split = ["fields" => $split["fields"], "content" => $post->post_content];
            break;
        }
    }
    $old_path = djs_solution_migration_path($post);

    // update_post_meta() nimmt eine Ebene Backslashes weg (wp_unslash)
    if (!update_post_meta($post_id, "_djs_solution_old_content", wp_slash($post->post_content))) {
        return __("Could not keep the old content.", DJS_POSTTYPE_PLUGIN);
    }
    if ($wpdb->update($wpdb->posts, ["post_type" => SOLUTION_POST_TYPE, "post_content" => $split["content"]], ["ID" => $post_id]) === false) {
        delete_post_meta($post_id, "_djs_solution_old_content");
        return __("Database error.", DJS_POSTTYPE_PLUGIN);
    }
    clean_post_cache($post_id);
    if ($old_path !== "") {
        update_post_meta($post_id, "_djs_solution_old_path", wp_slash($old_path));
    }

    djs_solution_save($post_id, $split["fields"] + ["code" => $code] + (isset($split["fields"]["source_name"]) ? ["origin" => "source"] : []));
    update_post_meta($post_id, "_djs_solution_state", djs_solution_migration_state($post_id));
    // "Linux > Debian" legt fehlende Begriffe an
    $term_id = djs_tool_migration_area_term($system, SOLUTION_TAXONOMY);
    if ($term_id) {
        wp_set_object_terms($post_id, [$term_id], SOLUTION_TAXONOMY);
    }
    djs_solution_migration_recount($post_id);
    djs_tool_migration_menu_items($post_id, "post", SOLUTION_POST_TYPE);
    do_action("djs_solution_migrated", $post_id);
    return true;
}

// Rueckgabe: true oder eine Fehlermeldung.
function djs_solution_revert_post(int $post_id) {
    global $wpdb;
    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== SOLUTION_POST_TYPE || !metadata_exists("post", $post_id, "_djs_solution_old_content")) {
        return __("Not an entry taken over from a post.", DJS_POSTTYPE_PLUGIN);
    }
    // Seit dem Umzug unveraendert: der urspruengliche Inhalt. Sonst der heutige mit den Feldern als Absaetzen.
    $content = djs_solution_migration_state($post_id) === (string) get_post_meta($post_id, "_djs_solution_state", true)
        ? (string) get_post_meta($post_id, "_djs_solution_old_content", true)
        : DJS_Solution_Text::join(djs_solution_values($post_id), $post->post_content);
    if ($wpdb->update($wpdb->posts, ["post_type" => "post", "post_content" => $content], ["ID" => $post_id]) === false) {
        return __("Database error.", DJS_POSTTYPE_PLUGIN);
    }
    wp_delete_object_term_relationships($post_id, SOLUTION_TAXONOMY);
    // Fehlercode, Dienst, Stand, Tools und Stichwoerter haben im Beitrag keinen Platz. Sie bleiben gespeichert
    // und gelten wieder, wenn der Beitrag noch einmal uebernommen wird.
    foreach (array_merge(DJS_SOLUTION_PARAGRAPH_FIELDS, ["origin"]) as $key) {
        delete_post_meta($post_id, DJS_SOLUTION_META_PREFIX . $key);
    }
    foreach (["_djs_solution_old_content", "_djs_solution_old_path", "_djs_solution_state"] as $key) {
        delete_post_meta($post_id, $key);
    }
    clean_post_cache($post_id);
    djs_solution_migration_recount($post_id);
    djs_tool_migration_menu_items($post_id, SOLUTION_POST_TYPE, "post");
    do_action("djs_solution_reverted", $post_id);
    return true;
}

add_action("admin_post_" . DJS_SOLUTION_MIGRATION_PAGE, function (): void {
    if (!current_user_can("manage_options")) {
        wp_die(esc_html__("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), 403);
    }
    check_admin_referer(DJS_SOLUTION_MIGRATION_PAGE);

    $task = isset($_POST["task"]) ? sanitize_key(wp_unslash($_POST["task"])) : "";
    $results = [];
    if ($task === "convert") {
        $rows = isset($_POST["rows"]) && is_array($_POST["rows"]) ? wp_unslash($_POST["rows"]) : [];
        foreach ($rows as $post_id => $row) {
            if (is_array($row) && !empty($row["do"])) {
                $results[(int) $post_id] = djs_solution_migrate_post((int) $post_id, sanitize_text_field((string) ($row["system"] ?? "")), (string) ($row["code"] ?? ""));
            }
        }
    } elseif ($task === "revert") {
        $ids = isset($_POST["ids"]) && is_array($_POST["ids"]) ? array_map("intval", wp_unslash($_POST["ids"])) : [];
        foreach ($ids as $post_id) {
            $results[$post_id] = djs_solution_revert_post($post_id);
        }
    }
    $errors = [];
    foreach ($results as $post_id => $result) {
        if ($result !== true) {
            $errors[] = "#" . $post_id . ": " . $result;
        }
    }

    // Die direkten Datenbank-Aenderungen loesen keine save_post-Hooks aus. Der Seiten-Cache wird gleich
    // geleert: Unter den alten Adressen soll die Weiterleitung stehen, nicht die gespeicherte Seite.
    djs_solutions_index()->rebuild();
    if (count($results) > count($errors)) {
        djs_tools_purge_page_cache();
    }
    set_transient("djs_solution_migration_notice_" . get_current_user_id(), ["done" => count($results) - count($errors), "errors" => $errors], MINUTE_IN_SECONDS);
    wp_safe_redirect(djs_solution_migration_url($task === "revert" ? ["tab" => "done"] : array_filter([
        "cat" => absint($_POST["cat"] ?? 0),
        "search" => sanitize_text_field((string) wp_unslash($_POST["search"] ?? "")),
    ])));
    exit;
});

function djs_solution_migration_form_open(string $task, string $batch): void { ?>
    <form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>" data-djs-tool-batch="<?php echo esc_attr($batch); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr(DJS_SOLUTION_MIGRATION_PAGE); ?>">
        <input type="hidden" name="task" value="<?php echo esc_attr($task); ?>">
        <?php wp_nonce_field(DJS_SOLUTION_MIGRATION_PAGE);
}

function djs_solution_migration_page(): void {
    if (!current_user_can("manage_options")) {
        return;
    }
    $tab = isset($_GET["tab"]) && $_GET["tab"] === "done" ? "done" : "take";
    $notice_key = "djs_solution_migration_notice_" . get_current_user_id();
    $notice = get_transient($notice_key);
    delete_transient($notice_key);
    $moved = get_posts([
        "post_type" => SOLUTION_POST_TYPE,
        "post_status" => "any",
        "posts_per_page" => -1,
        "meta_key" => "_djs_solution_old_content",
        "orderby" => "title",
        "order" => "ASC",
        "no_found_rows" => true,
    ]);
    $tabs = [
        "take" => __("Take over posts", DJS_POSTTYPE_PLUGIN),
        "done" => __("Already taken over", DJS_POSTTYPE_PLUGIN) . " (" . count($moved) . ")",
    ]; ?>
    <div class="wrap djs-tool-admin djs-tool-migration">
        <h1><?php esc_html_e("Take over posts", DJS_POSTTYPE_PLUGIN); ?></h1>
        <p><?php esc_html_e("Turns posts of this site into entries under Errors & Solutions. ID, comments, pictures and categories stay, the old address is redirected. Paragraphs that begin with \"Meldung:\", \"Ursache:\", \"Hinweis:\" or \"Quelle:\" move into the fields; everything else stays in the content.", DJS_POSTTYPE_PLUGIN); ?></p>
        <?php djs_solution_theme_notice(); ?>

        <?php if (is_array($notice)) { ?>
            <div class="notice <?php echo $notice["errors"] ? "notice-warning" : "notice-success"; ?> is-dismissible">
                <p><?php echo esc_html(sprintf(__("Done. Entries changed: %d", DJS_POSTTYPE_PLUGIN), (int) $notice["done"])); ?></p>
                <?php foreach ($notice["errors"] as $error) { ?>
                    <p><?php echo esc_html($error); ?></p>
                <?php } ?>
            </div>
        <?php } ?>

        <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e("Sections", DJS_POSTTYPE_PLUGIN); ?>">
            <?php foreach ($tabs as $key => $label) { ?>
                <a class="nav-tab<?php echo $key === $tab ? " nav-tab-active" : ""; ?>" href="<?php echo esc_url(djs_solution_migration_url($key === "done" ? ["tab" => "done"] : [])); ?>"<?php echo $key === $tab ? ' aria-current="page"' : ""; ?>><?php echo esc_html($label); ?></a>
            <?php } ?>
        </nav>

        <?php if ($tab === "done") {
            djs_solution_migration_done($moved);
        } else {
            djs_solution_migration_take();
        } ?>
    </div>
<?php }

function djs_solution_migration_take(): void {
    $category = isset($_GET["cat"]) ? absint($_GET["cat"]) : 0;
    $search = isset($_GET["search"]) ? sanitize_text_field((string) wp_unslash($_GET["search"])) : "";
    $rows = djs_solution_migration_candidates($category, $search);
    $filtered = $category > 0 || $search !== "";
    $labels = djs_solution_fields(); ?>
        <form method="get" action="<?php echo esc_url(admin_url("edit.php")); ?>" class="djs-tool-migration__bar">
            <input type="hidden" name="post_type" value="<?php echo esc_attr(SOLUTION_POST_TYPE); ?>">
            <input type="hidden" name="page" value="<?php echo esc_attr(DJS_SOLUTION_MIGRATION_PAGE); ?>">
            <label class="screen-reader-text" for="djs-solution-cat"><?php esc_html_e("Category", DJS_POSTTYPE_PLUGIN); ?></label>
            <?php wp_dropdown_categories([
                "name" => "cat",
                "id" => "djs-solution-cat",
                "selected" => $category,
                "show_option_all" => __("All Categories", DJS_POSTTYPE_PLUGIN),
                "hierarchical" => true,
                "show_count" => true,
                "orderby" => "name",
            ]); ?>
            <label class="screen-reader-text" for="djs-solution-search"><?php esc_html_e("Search word", DJS_POSTTYPE_PLUGIN); ?></label>
            <input type="search" name="search" id="djs-solution-search" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e("Search word", DJS_POSTTYPE_PLUGIN); ?>">
            <?php submit_button(__("Show posts", DJS_POSTTYPE_PLUGIN), "secondary", "", false); ?>
            <?php if ($filtered) { ?>
                <a href="<?php echo esc_url(djs_solution_migration_url()); ?>"><?php esc_html_e("Back to the suggestions", DJS_POSTTYPE_PLUGIN); ?></a>
            <?php } ?>
        </form>

        <h2><?php echo esc_html($filtered ? __("Selected posts", DJS_POSTTYPE_PLUGIN) : __("Suggestions", DJS_POSTTYPE_PLUGIN)); ?></h2>
        <?php if (!$rows) { ?>
            <p><?php esc_html_e("No posts found.", DJS_POSTTYPE_PLUGIN); ?></p>
            <?php return;
        } ?>
        <p><?php
            echo esc_html($filtered ? "" : __("Posts whose title or structure looks like troubleshooting.", DJS_POSTTYPE_PLUGIN) . " ");
            esc_html_e("Nothing is changed until you press the button. Only posts with a recognised structure and without a note are ticked.", DJS_POSTTYPE_PLUGIN);
            if (count($rows) >= DJS_SOLUTION_MIGRATION_LIMIT) {
                /* translators: %d: number of posts */
                echo " " . esc_html(sprintf(__("The list ends after %d posts - narrow it down with category or search word.", DJS_POSTTYPE_PLUGIN), DJS_SOLUTION_MIGRATION_LIMIT));
            } ?></p>
        <datalist id="djs-solution-systems">
            <?php $terms = get_terms(["taxonomy" => SOLUTION_TAXONOMY, "hide_empty" => false]);
            foreach (is_array($terms) ? $terms : [] as $term) { ?>
                <option value="<?php echo esc_attr(implode(" > ", array_merge(array_map(static fn(int $id): string => (string) get_term($id, SOLUTION_TAXONOMY)->name, array_reverse(get_ancestors($term->term_id, SOLUTION_TAXONOMY, "taxonomy"))), [$term->name]))); ?>"></option>
            <?php } ?>
        </datalist>
        <?php djs_solution_migration_form_open("convert", "confirmSolutions"); ?>
            <input type="hidden" name="cat" value="<?php echo (int) $category; ?>">
            <input type="hidden" name="search" value="<?php echo esc_attr($search); ?>">
            <table class="widefat striped">
                <thead>
                    <tr>
                        <td class="manage-column check-column"><input type="checkbox" aria-label="<?php esc_attr_e("Select all", DJS_POSTTYPE_PLUGIN); ?>"></td>
                        <th><?php esc_html_e("Post", DJS_POSTTYPE_PLUGIN); ?></th>
                        <th><?php esc_html_e("System (\"Linux > Debian\")", DJS_POSTTYPE_PLUGIN); ?></th>
                        <th><?php esc_html_e("Error code", DJS_POSTTYPE_PLUGIN); ?></th>
                        <th><?php esc_html_e("Recognised fields", DJS_POSTTYPE_PLUGIN); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $post_id => $row) {
                        $name = "rows[" . (int) $post_id . "]";
                        $title = get_the_title($row["post"]); ?>
                        <tr<?php echo $row["notes"] ? ' class="is-flagged"' : ""; ?>>
                            <th class="check-column"><input type="checkbox" name="<?php echo esc_attr($name); ?>[do]" value="1" <?php checked($row["checked"]); ?> aria-label="<?php echo esc_attr($title); ?>"></th>
                            <td>
                                <strong><a href="<?php echo esc_url($row["old_url"]); ?>" target="_blank" rel="noopener"><?php echo esc_html($title); ?></a></strong><br>
                                <code><?php echo esc_html((string) wp_parse_url($row["old_url"], PHP_URL_PATH)); ?></code><br>→ <code><?php echo esc_html((string) wp_parse_url($row["new_url"], PHP_URL_PATH)); ?></code>
                                <?php foreach ($row["notes"] as $note) { ?><br><em><?php echo esc_html($note); ?></em><?php } ?>
                            </td>
                            <td><input type="text" list="djs-solution-systems" name="<?php echo esc_attr($name); ?>[system]" value="<?php echo esc_attr($row["system"]); ?>" aria-label="<?php esc_attr_e("System", DJS_POSTTYPE_PLUGIN); ?>"></td>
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
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
            <div class="djs-tool-migration__bar">
                <?php submit_button(__("Take over the selected posts", DJS_POSTTYPE_PLUGIN), "primary", "submit", false); ?>
                <span data-djs-tool-selected></span>
            </div>
        </form>
<?php }

function djs_solution_migration_done(array $moved): void { ?>
        <h2><?php esc_html_e("Already taken over", DJS_POSTTYPE_PLUGIN); ?></h2>
        <?php if (!$moved) { ?>
            <p><?php esc_html_e("Nothing taken over on this site yet.", DJS_POSTTYPE_PLUGIN); ?></p>
            <?php return;
        } ?>
        <p><?php esc_html_e("Turning an entry back restores address and content of the post. If the entry was edited in the meantime, the edited version is kept and message, cause, solution, note and source become paragraphs again. The other fields are kept in case you take the post over once more.", DJS_POSTTYPE_PLUGIN); ?></p>
        <?php djs_solution_migration_form_open("revert", "confirmSolutionsRevert"); ?>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <td class="manage-column check-column"><input type="checkbox" aria-label="<?php esc_attr_e("Select all", DJS_POSTTYPE_PLUGIN); ?>"></td>
                        <th><?php esc_html_e("Entry", DJS_POSTTYPE_PLUGIN); ?></th>
                        <th><?php esc_html_e("Still missing", DJS_POSTTYPE_PLUGIN); ?></th>
                        <th><?php esc_html_e("Old address → new address", DJS_POSTTYPE_PLUGIN); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($moved as $entry) {
                        $old_path = (string) get_post_meta($entry->ID, "_djs_solution_old_path", true); ?>
                        <tr>
                            <th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $entry->ID; ?>" aria-label="<?php echo esc_attr(get_the_title($entry)); ?>"></th>
                            <td><strong><a href="<?php echo esc_url((string) get_edit_post_link($entry->ID)); ?>"><?php echo esc_html(get_the_title($entry)); ?></a></strong></td>
                            <td><?php echo esc_html(implode(", ", djs_solution_missing($entry->ID)) ?: "–"); ?></td>
                            <td><code><?php echo esc_html($old_path !== "" ? "/" . $old_path . "/" : "–"); ?></code><br>→ <code><?php echo esc_html((string) wp_parse_url((string) get_permalink($entry), PHP_URL_PATH)); ?></code></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
            <div class="djs-tool-migration__bar">
                <?php submit_button(__("Turn selected entries back into posts", DJS_POSTTYPE_PLUGIN), "delete", "submit", false); ?>
                <span data-djs-tool-selected></span>
            </div>
        </form>
<?php }
