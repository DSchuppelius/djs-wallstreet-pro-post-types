<?php
/*
 * Created on   : Sat Nov 28 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : migration.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Umzug der bisherigen Toolbox-/Databox-Seiten zum Inhaltstyp "Tool".
// Werkzeuge > Toolbox-Umzug, pro Seite des Netzwerks auszufuehren.
//
// Die Seiten werden an Ort und Stelle umgeschrieben (ID und Inhalt bleiben). Das
// geschieht bewusst direkt in der Datenbank und nicht ueber wp_update_post(): dort
// liefe der Inhalt durch die KSES-Filter, und die entfernen bei Benutzern ohne
// unfiltered_html (im Multisite alle ausser Super-Admins) die <script>-Bloecke der Rechner.

const DJS_TOOL_MIGRATION_PAGE = "djs-tool-migration";
const DJS_TOOL_MIGRATION_ROOTS = "djs_tool_migration_roots";
const DJS_TOOL_MIGRATION_DEFAULT_ROOTS = "toolbox, datenbox, meine-datenbox, projekte-details/meine-toolbox, projekte-details/meine-datenbox";

add_action("admin_menu", function (): void {
    add_management_page(
        esc_html__("Toolbox migration", DJS_POSTTYPE_PLUGIN),
        esc_html__("Toolbox migration", DJS_POSTTYPE_PLUGIN),
        "manage_options",
        DJS_TOOL_MIGRATION_PAGE,
        "djs_tool_migration_page"
    );
});

function djs_tool_migration_url(array $args = []): string {
    return add_query_arg(array_merge(["page" => DJS_TOOL_MIGRATION_PAGE], $args), admin_url("tools.php"));
}

// Zuordnung Adresse => Bereich/Art, einmalig aus dem bisherigen Menue erzeugt.
function djs_tool_migration_map(): array {
    static $map = null;
    if ($map === null) {
        $file = DJS_POSTTYPE_PLUGIN_FUNCTIONS_PATH . "tools/migration-map.json";
        $data = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        $map = is_array($data) ? $data : [];
    }
    return $map;
}

function djs_tool_migration_map_key(string $url): string {
    $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
    $host = preg_replace("/^www\./", "", $host);
    return $host . "/" . djs_tool_normalize_path($url);
}

function djs_tool_migration_roots(): array {
    $raw = (string) get_option(DJS_TOOL_MIGRATION_ROOTS, DJS_TOOL_MIGRATION_DEFAULT_ROOTS);
    return array_values(array_filter(array_map("djs_tool_normalize_path", explode(",", $raw))));
}

// Alle Seiten unterhalb der Wurzelseiten, die selbst keine Unterseiten haben.
function djs_tool_migration_candidates(): array {
    $map = djs_tool_migration_map();
    $rows = [];
    foreach (djs_tool_migration_roots() as $root_path) {
        $root = get_page_by_path($root_path);
        if (!$root instanceof WP_Post) {
            continue;
        }
        $pages = get_pages(["child_of" => $root->ID, "post_status" => ["publish", "private", "draft"], "sort_column" => "menu_order,post_title"]);
        if (!$pages) {
            continue;
        }
        $parents = array_flip(array_map(static fn(WP_Post $page): int => (int) $page->post_parent, $pages));
        foreach ($pages as $page) {
            if (isset($parents[$page->ID]) || isset($rows[$page->ID])) {
                continue;
            }

            // Vorschlag fuer den Bereich: aus der Zuordnungsdatei, sonst aus den Seiten
            // zwischen Wurzel und Tool (so liegt es auf der Hauptseite).
            $url = (string) get_permalink($page);
            $hint = $map[djs_tool_migration_map_key($url)] ?? null;
            $area = [];
            if (is_array($hint) && !empty($hint["area"])) {
                $area = array_map("strval", (array) $hint["area"]);
            } else {
                $chain = array_reverse(array_map("intval", get_post_ancestors($page)));
                $root_pos = array_search((int) $root->ID, $chain, true);
                foreach ($root_pos === false ? [] : array_slice($chain, $root_pos + 1) as $ancestor_id) {
                    $area[] = get_the_title($ancestor_id);
                }
            }
            $kind = is_array($hint) && !empty($hint["kind"])
                ? (string) $hint["kind"]
                : (str_contains($root_path, "daten") ? DJS_TOOL_KIND_DATA : DJS_TOOL_KIND_TOOL);

            // Auffaelligkeiten. Nur Zeilen ohne Auffaelligkeit sind vorab angehakt - eine Seite
            // ohne erkennbaren Bereich ist oft gar kein Tool (z. B. eine Projektseite).
            $notes = [];
            if (get_page_by_path($page->post_name, OBJECT, TOOL_POST_TYPE)) {
                $notes[] = __("A tool with this name already exists.", DJS_POSTTYPE_PLUGIN);
            }
            $is_stub = strlen($page->post_content) < 700 && (str_contains($page->post_content, "wp-block-embed") || str_contains($page->post_content, "[embed"));
            if ($is_stub) {
                $notes[] = __("Only embeds another page - better a redirect than a tool.", DJS_POSTTYPE_PLUGIN);
            }
            if ($page->post_status !== "publish") {
                $notes[] = sprintf(__("Status: %s", DJS_POSTTYPE_PLUGIN), $page->post_status);
            }
            if (!$area) {
                $notes[] = __("No area found - please fill in.", DJS_POSTTYPE_PLUGIN);
            }
            $checked = !$notes;

            $rows[$page->ID] = [
                "page" => $page,
                "old_url" => $url,
                "new_url" => home_url(user_trailingslashit(djs_tool_slug("tool_slug", "toolbox") . "/" . $page->post_name)),
                "area" => implode(" > ", $area),
                "kind" => array_key_exists($kind, djs_tool_kinds()) ? $kind : DJS_TOOL_KIND_TOOL,
                "notes" => $notes,
                "checked" => $checked,
            ];
        }
    }
    return $rows;
}

// Legt die Bereichskette an (falls noetig) und liefert die ID des letzten Begriffs.
function djs_tool_migration_area_term(string $area, string $taxonomy = TOOL_TAXONOMY): int {
    $parent = 0;
    foreach (array_filter(array_map("trim", explode(">", $area))) as $name) {
        $name = sanitize_text_field($name);
        $found = term_exists($name, $taxonomy, $parent);
        if (!$found) {
            $found = wp_insert_term($name, $taxonomy, ["parent" => $parent]);
        }
        if (is_wp_error($found) || !$found) {
            break;
        }
        $parent = (int) (is_array($found) ? $found["term_id"] : $found);
    }
    return $parent;
}

function djs_tool_migration_menu_items(int $post_id, string $from, string $to): void {
    global $wpdb;
    $item_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_object_id' AND meta_value = %s",
        (string) $post_id
    ));
    foreach ($item_ids as $item_id) {
        if (get_post_meta((int) $item_id, "_menu_item_type", true) === "post_type" && get_post_meta((int) $item_id, "_menu_item_object", true) === $from) {
            update_post_meta((int) $item_id, "_menu_item_object", $to);
        }
    }
}

// Rueckgabe: true oder eine Fehlermeldung.
function djs_tool_migrate_page(int $post_id, string $area, string $kind) {
    global $wpdb;
    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== "page") {
        return __("Not a page.", DJS_POSTTYPE_PLUGIN);
    }
    if (get_page_by_path($post->post_name, OBJECT, TOOL_POST_TYPE)) {
        return __("A tool with this name already exists.", DJS_POSTTYPE_PLUGIN);
    }

    update_post_meta($post_id, "_djs_tool_old_path", djs_tool_normalize_path((string) get_page_uri($post)));
    update_post_meta($post_id, "_djs_tool_old_parent", (int) $post->post_parent);
    update_post_meta($post_id, "_djs_tool_old_template", (string) get_post_meta($post_id, "_wp_page_template", true));

    if ($wpdb->update($wpdb->posts, ["post_type" => TOOL_POST_TYPE, "post_parent" => 0], ["ID" => $post_id]) === false) {
        return __("Database error.", DJS_POSTTYPE_PLUGIN);
    }
    delete_post_meta($post_id, "_wp_page_template");
    clean_post_cache($post_id);

    update_post_meta($post_id, "_djs_tool_kind", array_key_exists($kind, djs_tool_kinds()) ? $kind : DJS_TOOL_KIND_TOOL);
    $term_id = djs_tool_migration_area_term($area);
    if ($term_id) {
        wp_set_object_terms($post_id, [$term_id], TOOL_TAXONOMY);
    }
    djs_tool_migration_menu_items($post_id, "page", TOOL_POST_TYPE);
    return true;
}

function djs_tool_revert_page(int $post_id) {
    global $wpdb;
    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== TOOL_POST_TYPE || !metadata_exists("post", $post_id, "_djs_tool_old_path")) {
        return __("Not a migrated tool.", DJS_POSTTYPE_PLUGIN);
    }

    $parent = (int) get_post_meta($post_id, "_djs_tool_old_parent", true);
    if ($parent && get_post_type($parent) !== "page") {
        $parent = 0;
    }
    if ($wpdb->update($wpdb->posts, ["post_type" => "page", "post_parent" => $parent], ["ID" => $post_id]) === false) {
        return __("Database error.", DJS_POSTTYPE_PLUGIN);
    }
    $template = (string) get_post_meta($post_id, "_djs_tool_old_template", true);
    if ($template !== "") {
        update_post_meta($post_id, "_wp_page_template", $template);
    }
    wp_delete_object_term_relationships($post_id, TOOL_TAXONOMY);
    foreach (["_djs_tool_old_path", "_djs_tool_old_parent", "_djs_tool_old_template", "_djs_tool_kind", "_djs_tool_in_menu"] as $key) {
        delete_post_meta($post_id, $key);
    }
    clean_post_cache($post_id);
    djs_tool_migration_menu_items($post_id, TOOL_POST_TYPE, "page");
    return true;
}

add_action("admin_post_" . DJS_TOOL_MIGRATION_PAGE, function (): void {
    if (!current_user_can("manage_options")) {
        wp_die(esc_html__("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), 403);
    }
    check_admin_referer(DJS_TOOL_MIGRATION_PAGE);

    $task = isset($_POST["task"]) ? sanitize_key(wp_unslash($_POST["task"])) : "";
    $done = 0;
    $errors = [];

    if ($task === "roots") {
        update_option(DJS_TOOL_MIGRATION_ROOTS, sanitize_text_field((string) wp_unslash($_POST["roots"] ?? "")), false);
    } elseif ($task === "convert") {
        $rows = isset($_POST["rows"]) && is_array($_POST["rows"]) ? wp_unslash($_POST["rows"]) : [];
        foreach ($rows as $post_id => $row) {
            if (empty($row["do"])) {
                continue;
            }
            $result = djs_tool_migrate_page((int) $post_id, sanitize_text_field((string) ($row["area"] ?? "")), sanitize_key((string) ($row["kind"] ?? "")));
            if ($result === true) {
                $done++;
            } else {
                $errors[] = "#" . (int) $post_id . ": " . $result;
            }
        }
    } elseif ($task === "revert") {
        $ids = isset($_POST["ids"]) && is_array($_POST["ids"]) ? array_map("intval", wp_unslash($_POST["ids"])) : [];
        foreach ($ids as $post_id) {
            $result = djs_tool_revert_page($post_id);
            if ($result === true) {
                $done++;
            } else {
                $errors[] = "#" . $post_id . ": " . $result;
            }
        }
    } elseif ($task === "redirects") {
        update_option(DJS_TOOL_REDIRECTS_OPTION, djs_tool_parse_redirects((string) wp_unslash($_POST["redirects"] ?? "")), false);
    }

    // Die direkten Datenbank-Aenderungen loesen keine save_post-Hooks aus.
    djs_tools_rebuild_site_index();
    flush_rewrite_rules(false);
    set_transient("djs_tool_migration_notice_" . get_current_user_id(), ["task" => $task, "done" => $done, "errors" => $errors], MINUTE_IN_SECONDS);
    $tab = isset($_POST["tab"]) ? sanitize_key(wp_unslash($_POST["tab"])) : "";
    wp_safe_redirect(djs_tool_migration_url($tab !== "" ? ["tab" => $tab] : []));
    exit;
});

function djs_tool_migration_form_open(string $task, string $tab, string $batch = ""): void { ?>
    <form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>"<?php echo $batch !== "" ? ' data-djs-tool-batch="' . esc_attr($batch) . '"' : ""; ?>>
        <input type="hidden" name="action" value="<?php echo esc_attr(DJS_TOOL_MIGRATION_PAGE); ?>">
        <input type="hidden" name="task" value="<?php echo esc_attr($task); ?>">
        <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>">
        <?php wp_nonce_field(DJS_TOOL_MIGRATION_PAGE);
}

// Bereiche als Vorschlagsliste fuer das Eingabefeld: vorhandene Begriffe und die der Zuordnungsdatei.
function djs_tool_migration_area_suggestions(): array {
    $out = [];
    $terms = get_terms(["taxonomy" => TOOL_TAXONOMY, "hide_empty" => false]);
    foreach (is_array($terms) ? $terms : [] as $term) {
        $names = [];
        foreach (array_reverse(get_ancestors($term->term_id, TOOL_TAXONOMY, "taxonomy")) as $ancestor_id) {
            $ancestor = get_term($ancestor_id, TOOL_TAXONOMY);
            if ($ancestor instanceof WP_Term) {
                $names[] = $ancestor->name;
            }
        }
        $names[] = $term->name;
        $out[implode(" > ", $names)] = true;
    }
    foreach (djs_tool_migration_map() as $hint) {
        if (!empty($hint["area"])) {
            $out[implode(" > ", (array) $hint["area"])] = true;
        }
    }
    $out = array_keys($out);
    natcasesort($out);
    return array_values($out);
}

function djs_tool_migration_page(): void {
    if (!current_user_can("manage_options")) {
        return;
    }

    $tabs = [
        "migrate" => __("Migrate pages", DJS_POSTTYPE_PLUGIN),
        "done" => __("Already migrated", DJS_POSTTYPE_PLUGIN),
        "redirects" => __("Redirects", DJS_POSTTYPE_PLUGIN),
    ];
    $tab = isset($_GET["tab"]) ? sanitize_key(wp_unslash($_GET["tab"])) : "migrate";
    $tab = isset($tabs[$tab]) ? $tab : "migrate";

    $notice_key = "djs_tool_migration_notice_" . get_current_user_id();
    $notice = get_transient($notice_key);
    delete_transient($notice_key);

    $index = get_site_option(djs_tools_index_key());
    $candidates = djs_tool_migration_candidates();
    $migrated = get_posts([
        "post_type" => TOOL_POST_TYPE,
        "post_status" => "any",
        "posts_per_page" => -1,
        "meta_key" => "_djs_tool_old_path",
        "orderby" => "title",
        "order" => "ASC",
        "no_found_rows" => true,
    ]);
    $counts = ["migrate" => count($candidates), "done" => count($migrated)]; ?>
    <div class="wrap djs-tool-admin djs-tool-migration">
        <h1><?php esc_html_e("Toolbox migration", DJS_POSTTYPE_PLUGIN); ?></h1>
        <p><?php esc_html_e("Turns the former tool pages of this site into tools. Content and ID of each page stay as they are; old addresses are redirected.", DJS_POSTTYPE_PLUGIN); ?></p>

        <?php if (is_array($notice)) { ?>
            <div class="notice <?php echo $notice["errors"] ? "notice-warning" : "notice-success"; ?> is-dismissible">
                <p><?php echo esc_html(sprintf(__("Done. Entries changed: %d", DJS_POSTTYPE_PLUGIN), (int) $notice["done"])); ?></p>
                <?php foreach ($notice["errors"] as $error) { ?>
                    <p><?php echo esc_html($error); ?></p>
                <?php } ?>
            </div>
        <?php } ?>

        <div class="djs-tool-status">
            <div class="djs-tool-status__item"><strong><?php echo is_array($index) ? count($index["tools"] ?? []) : 0; ?></strong><?php esc_html_e("tools of this site in the catalog", DJS_POSTTYPE_PLUGIN); ?></div>
            <div class="djs-tool-status__item"><strong><?php echo (int) $counts["migrate"]; ?></strong><?php esc_html_e("pages that can be migrated", DJS_POSTTYPE_PLUGIN); ?></div>
            <div class="djs-tool-status__item"><strong><?php echo (int) $counts["done"]; ?></strong><?php esc_html_e("pages already migrated", DJS_POSTTYPE_PLUGIN); ?></div>
            <div class="djs-tool-status__item">
                <strong><?php echo esc_html(djs_tools_scope() === "network" ? __("Network", DJS_POSTTYPE_PLUGIN) : __("This site", DJS_POSTTYPE_PLUGIN)); ?></strong>
                <?php esc_html_e("shown in the catalog", DJS_POSTTYPE_PLUGIN); ?>
                <?php if (is_array($index) && !empty($index["built"])) { ?>
                    <br><span class="description"><?php echo esc_html(sprintf(__("Index built: %s.", DJS_POSTTYPE_PLUGIN), wp_date(get_option("date_format") . " " . get_option("time_format"), (int) $index["built"]))); ?></span>
                <?php } ?>
            </div>
        </div>
        <?php djs_tool_migration_form_open("rebuild", $tab); ?>
            <?php submit_button(__("Rebuild index", DJS_POSTTYPE_PLUGIN), "secondary", "submit", false); ?>
        </form>

        <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e("Sections", DJS_POSTTYPE_PLUGIN); ?>">
            <?php foreach ($tabs as $key => $label) { ?>
                <a class="nav-tab<?php echo $key === $tab ? " nav-tab-active" : ""; ?>" href="<?php echo esc_url(djs_tool_migration_url(["tab" => $key])); ?>"<?php echo $key === $tab ? ' aria-current="page"' : ""; ?>><?php echo esc_html($label); ?><?php echo isset($counts[$key]) ? " (" . (int) $counts[$key] . ")" : ""; ?></a>
            <?php } ?>
        </nav>

        <?php if ($tab === "migrate") { ?>
            <h2><?php esc_html_e("Where are the tool pages?", DJS_POSTTYPE_PLUGIN); ?></h2>
            <?php djs_tool_migration_form_open("roots", $tab); ?>
                <p>
                    <label for="djs-tool-roots"><?php esc_html_e("Paths of the parent pages, separated by commas. All pages below them without child pages are offered for migration.", DJS_POSTTYPE_PLUGIN); ?></label><br>
                    <input type="text" class="large-text code" id="djs-tool-roots" name="roots" value="<?php echo esc_attr((string) get_option(DJS_TOOL_MIGRATION_ROOTS, DJS_TOOL_MIGRATION_DEFAULT_ROOTS)); ?>">
                </p>
                <?php submit_button(__("Save and search", DJS_POSTTYPE_PLUGIN), "secondary", "submit", false); ?>
            </form>

            <h2><?php esc_html_e("Dry run", DJS_POSTTYPE_PLUGIN); ?></h2>
            <?php if (!$candidates) { ?>
                <p><?php esc_html_e("No pages found below these paths.", DJS_POSTTYPE_PLUGIN); ?></p>
            <?php } else { ?>
                <p><?php esc_html_e("Nothing is changed until you press the button. Rows with a note are highlighted and not preselected - check them before you tick them.", DJS_POSTTYPE_PLUGIN); ?></p>
                <datalist id="djs-tool-area-list">
                    <?php foreach (djs_tool_migration_area_suggestions() as $suggestion) { ?>
                        <option value="<?php echo esc_attr($suggestion); ?>"></option>
                    <?php } ?>
                </datalist>
                <?php djs_tool_migration_form_open("convert", $tab, "confirmConvert"); ?>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <td class="manage-column check-column"><input type="checkbox" aria-label="<?php esc_attr_e("Select all", DJS_POSTTYPE_PLUGIN); ?>"></td>
                                <th><?php esc_html_e("Page", DJS_POSTTYPE_PLUGIN); ?></th>
                                <th><?php esc_html_e("Old address → new address", DJS_POSTTYPE_PLUGIN); ?></th>
                                <th><?php esc_html_e("Area (\"Area > Sub-area\")", DJS_POSTTYPE_PLUGIN); ?></th>
                                <th><?php esc_html_e("Kind", DJS_POSTTYPE_PLUGIN); ?></th>
                                <th><?php esc_html_e("Notes", DJS_POSTTYPE_PLUGIN); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($candidates as $post_id => $row) {
                                $name = "rows[" . (int) $post_id . "]"; ?>
                                <tr<?php echo $row["notes"] ? ' class="is-flagged"' : ""; ?>>
                                    <th class="check-column"><input type="checkbox" name="<?php echo esc_attr($name); ?>[do]" value="1" <?php checked($row["checked"]); ?> aria-label="<?php echo esc_attr(get_the_title($row["page"])); ?>"></th>
                                    <td><strong><a href="<?php echo esc_url($row["old_url"]); ?>" target="_blank" rel="noopener"><?php echo esc_html(get_the_title($row["page"])); ?></a></strong><br><span class="description">#<?php echo (int) $post_id; ?></span></td>
                                    <td>
                                        <code><?php echo esc_html((string) wp_parse_url($row["old_url"], PHP_URL_PATH)); ?></code><br>
                                        → <code><?php echo esc_html((string) wp_parse_url($row["new_url"], PHP_URL_PATH)); ?></code>
                                    </td>
                                    <td><input type="text" list="djs-tool-area-list" name="<?php echo esc_attr($name); ?>[area]" value="<?php echo esc_attr($row["area"]); ?>" aria-label="<?php esc_attr_e("Area", DJS_POSTTYPE_PLUGIN); ?>"></td>
                                    <td>
                                        <select name="<?php echo esc_attr($name); ?>[kind]" aria-label="<?php esc_attr_e("Kind", DJS_POSTTYPE_PLUGIN); ?>">
                                            <?php foreach (djs_tool_kinds() as $value => $label) { ?>
                                                <option value="<?php echo esc_attr($value); ?>" <?php selected($row["kind"], $value); ?>><?php echo esc_html($label); ?></option>
                                            <?php } ?>
                                        </select>
                                    </td>
                                    <td><?php echo esc_html(implode(" ", $row["notes"])); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                    <div class="djs-tool-migration__bar">
                        <?php submit_button(__("Convert selected pages to tools", DJS_POSTTYPE_PLUGIN), "primary", "submit", false); ?>
                        <span data-djs-tool-selected></span>
                    </div>
                </form>
            <?php } ?>
        <?php } elseif ($tab === "done") { ?>
            <h2><?php esc_html_e("Already migrated", DJS_POSTTYPE_PLUGIN); ?></h2>
            <?php if (!$migrated) { ?>
                <p><?php esc_html_e("Nothing migrated on this site yet.", DJS_POSTTYPE_PLUGIN); ?></p>
            <?php } else { ?>
                <p><?php esc_html_e("Turning a tool back restores type, parent page, template and menu entries exactly as they were.", DJS_POSTTYPE_PLUGIN); ?></p>
                <?php djs_tool_migration_form_open("revert", $tab, "confirmRevert"); ?>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <td class="manage-column check-column"><input type="checkbox" aria-label="<?php esc_attr_e("Select all", DJS_POSTTYPE_PLUGIN); ?>"></td>
                                <th><?php esc_html_e("Tool", DJS_POSTTYPE_PLUGIN); ?></th>
                                <th><?php esc_html_e("Area", DJS_POSTTYPE_PLUGIN); ?></th>
                                <th><?php esc_html_e("Old address → new address", DJS_POSTTYPE_PLUGIN); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($migrated as $tool) { ?>
                                <tr>
                                    <th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $tool->ID; ?>" aria-label="<?php echo esc_attr(get_the_title($tool)); ?>"></th>
                                    <td><strong><a href="<?php echo esc_url((string) get_edit_post_link($tool->ID)); ?>"><?php echo esc_html(get_the_title($tool)); ?></a></strong><br><span class="description">#<?php echo (int) $tool->ID; ?></span></td>
                                    <td><?php echo esc_html(implode(" > ", array_column(djs_tools_area_path($tool->ID), "name"))); ?></td>
                                    <td>
                                        <code>/<?php echo esc_html((string) get_post_meta($tool->ID, "_djs_tool_old_path", true)); ?>/</code><br>
                                        → <code><?php echo esc_html((string) wp_parse_url((string) get_permalink($tool), PHP_URL_PATH)); ?></code>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                    <div class="djs-tool-migration__bar">
                        <?php submit_button(__("Turn selected tools back into pages", DJS_POSTTYPE_PLUGIN), "delete", "submit", false); ?>
                        <span data-djs-tool-selected></span>
                    </div>
                </form>
            <?php } ?>
        <?php } else {
            $redirects = get_option(DJS_TOOL_REDIRECTS_OPTION, []);
            $redirect_lines = [];
            foreach (is_array($redirects) ? $redirects : [] as $from => $to) {
                $redirect_lines[] = $from . " => " . $to;
            } ?>
            <h2><?php esc_html_e("Redirects", DJS_POSTTYPE_PLUGIN); ?></h2>
            <?php djs_tool_migration_form_open("redirects", $tab); ?>
                <p>
                    <label for="djs-tool-redirects"><?php esc_html_e("Old addresses of migrated tools are redirected automatically. Here you can add more, e.g. for former overview pages. One per line: old/path => https://target", DJS_POSTTYPE_PLUGIN); ?></label>
                    <textarea class="large-text code" rows="10" id="djs-tool-redirects" name="redirects" placeholder="projekte-details/meine-toolbox => <?php echo esc_attr(djs_tool_archive_url()); ?>"><?php echo esc_textarea(implode("\n", $redirect_lines)); ?></textarea>
                </p>
                <p class="description"><?php esc_html_e("A redirect only takes effect when the old address no longer exists as a page - move the old page to the trash first.", DJS_POSTTYPE_PLUGIN); ?></p>
                <?php submit_button(__("Save redirects", DJS_POSTTYPE_PLUGIN), "primary", "submit", false); ?>
            </form>
        <?php } ?>
    </div>
<?php }
