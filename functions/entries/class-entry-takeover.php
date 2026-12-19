<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : class-entry-takeover.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

if (!class_exists('DJS_Entry_Takeover')) {
    /**
     * Uebernimmt vorhandene Beitraege in einen Inhaltstyp (Fehler und Loesungen, Ratgeber, Mediathek) und stellt sie
     * wieder zurueck - samt der Seite in der Verwaltung dafuer.
     *
     * Ein Beitrag wechselt nur seinen Typ: ID, Kommentare, Bilder, Kategorien und Uebersetzungen bleiben.
     * Seine alte Adresse merkt sich <meta>old_path; functions/tools/redirects.php leitet sie weiter.
     *
     * Angaben:
     *   type, taxonomy   Inhaltstyp und Bereiche
     *   meta             Vorsatz der gemerkten Angaben, z. B. "_djs_solution_"
     *   marker           Angabe, an der ein uebernommener Beitrag zu erkennen ist (ohne Vorsatz)
     *   page             Kurzname der Seite in der Verwaltung
     *   no_area          Muster der Kategorien, die kein Bereich sind (zusaetzlich zu "Allgemein")
     *   slug, index      Funktionen: Anfang der Adressen, Verzeichnis
     *   area             auf Wunsch Funktion(WP_Post): Vorschlag fuer den Bereich; "" heisst: nach der Kategorie
     *   suggest          Funktion(): IDs der Beitraege, die nach einem solchen Eintrag aussehen
     *   row              Funktion(WP_Post): Angaben zu einer Zeile des Probelaufs - "notes" (Hinweise), "ready"
     *                    (erkennbar gegliedert) und was cells und convert davon brauchen
     *   head, cells      Funktionen: weitere Spalten (Ueberschriften; Ausgabe zu ($row, $name))
     *   convert          Funktion(int $post_id, array $posted): true oder eine Fehlermeldung
     *   revert           Funktion(int $post_id): true oder eine Fehlermeldung
     *   missing          Funktion(int $post_id): was einem uebernommenen Eintrag noch fehlt
     *   notice           Funktion: Hinweis, wenn das Theme den Inhaltstyp nicht kennt
     *   texts            Funktion: Texte der Seite (siehe page())
     */
    final class DJS_Entry_Takeover {
        // So viele Zeilen nimmt ein Formular auf (max_input_vars)
        private const LIMIT = 100;
        private array $config;

        public function __construct(array $config) {
            $this->config = $config;
        }

        /* ---------- Uebernehmen und zurueckstellen ---------- */

        public function taken(WP_Post $post): bool {
            return $post->post_name !== "" && get_page_by_path($post->post_name, OBJECT, $this->config["type"]) instanceof WP_Post;
        }

        // Was gegen das Uebernehmen spricht; "" = nichts.
        public function refusal(?WP_Post $post): string {
            if (!$post instanceof WP_Post || $post->post_type !== "post") {
                return __("Not a post.", DJS_POSTTYPE_PLUGIN);
            }
            return $this->taken($post) ? __("An entry with this name already exists.", DJS_POSTTYPE_PLUGIN) : "";
        }

        // Macht aus dem Beitrag einen Eintrag. $area: "Linux > Debian" legt fehlende Begriffe an. $content: neuer
        // Inhalt, null laesst ihn, wie er ist. $fill speichert, was der Typ sonst braucht.
        // Rueckgabe: true oder eine Fehlermeldung.
        public function take(int $post_id, string $area, ?string $content = null, ?callable $fill = null) {
            $post = get_post($post_id);
            $refusal = $this->refusal($post);
            if ($refusal !== "") {
                return $refusal;
            }
            $old_path = $this->path($post);
            // update_post_meta() nimmt eine Ebene Backslashes weg (wp_unslash)
            if ($content !== null && !update_post_meta($post_id, $this->config["meta"] . "old_content", wp_slash($post->post_content))) {
                return __("Could not keep the old content.", DJS_POSTTYPE_PLUGIN);
            }
            if (!$this->change($post_id, $this->config["type"], $content)) {
                delete_post_meta($post_id, $this->config["meta"] . "old_content");
                return __("Database error.", DJS_POSTTYPE_PLUGIN);
            }
            if ($old_path !== "" || $this->config["marker"] === "old_path") {
                update_post_meta($post_id, $this->config["meta"] . "old_path", wp_slash($old_path));
            }
            if ($fill) {
                $fill($post_id);
            }
            $term_id = djs_tool_migration_area_term($area, $this->config["taxonomy"]);
            if ($term_id) {
                wp_set_object_terms($post_id, [$term_id], $this->config["taxonomy"]);
            }
            $this->recount($post_id);
            djs_tool_migration_menu_items($post_id, "post", $this->config["type"]);
            return true;
        }

        public function is_taken_over(?WP_Post $post): bool {
            return $post instanceof WP_Post && $post->post_type === $this->config["type"] && metadata_exists("post", $post->ID, $this->config["meta"] . $this->config["marker"]);
        }

        // Macht aus dem Eintrag wieder den Beitrag. $content: Inhalt des Beitrags, null laesst den heutigen.
        // Rueckgabe: true oder eine Fehlermeldung.
        public function give_back(int $post_id, ?string $content = null) {
            if (!$this->is_taken_over(get_post($post_id))) {
                return __("Not an entry taken over from a post.", DJS_POSTTYPE_PLUGIN);
            }
            if (!$this->change($post_id, "post", $content)) {
                return __("Database error.", DJS_POSTTYPE_PLUGIN);
            }
            wp_delete_object_term_relationships($post_id, $this->config["taxonomy"]);
            foreach (["old_content", "old_path", "state"] as $key) {
                delete_post_meta($post_id, $this->config["meta"] . $key);
            }
            clean_post_cache($post_id);
            $this->recount($post_id);
            djs_tool_migration_menu_items($post_id, $this->config["type"], "post");
            return true;
        }

        private function change(int $post_id, string $type, ?string $content): bool {
            global $wpdb;
            $done = $wpdb->update($wpdb->posts, ["post_type" => $type] + ($content !== null ? ["post_content" => $content] : []), ["ID" => $post_id]);
            clean_post_cache($post_id);
            return $done !== false;
        }

        // Pfad der Adresse eines Beitrags, wie ihn eine Anfrage traegt (djs_tool_request_path); "" ohne eigene Adresse.
        private function path(WP_Post $post): string {
            $url = (string) get_permalink($post);
            if ($post->post_status !== "publish" || wp_parse_url($url, PHP_URL_QUERY)) {
                return "";
            }
            $path = djs_tool_normalize_path($url);
            $home = djs_tool_normalize_path(home_url("/"));
            return $home !== "" && str_starts_with($path, $home . "/") ? substr($path, strlen($home) + 1) : $path;
        }

        // Die Zahl der Beitraege je Kategorie und Schlagwort zaehlt nur Beitraege - nach dem Wechsel neu zaehlen.
        private function recount(int $post_id): void {
            foreach (get_object_taxonomies("post") as $taxonomy) {
                $ids = wp_get_object_terms($post_id, $taxonomy, ["fields" => "tt_ids"]);
                if (is_array($ids) && $ids) {
                    wp_update_term_count_now(array_map("intval", $ids), $taxonomy);
                }
            }
        }

        /* ---------- Vorschlaege ---------- */

        // Mit Kategorie oder Suchwort alle passenden Beitraege, sonst die Vorschlaege des Typs
        private function post_ids(int $category, string $search): array {
            if ($category <= 0 && $search === "") {
                return array_slice(array_map("intval", ($this->config["suggest"])()), 0, self::LIMIT);
            }
            return array_map("intval", get_posts([
                "post_type" => "post",
                "post_status" => ["publish", "private", "draft"],
                "posts_per_page" => self::LIMIT,
                "cat" => $category > 0 ? $category : "",
                "s" => $search,
                "orderby" => "date",
                "order" => "DESC",
                "fields" => "ids",
            ]));
        }

        // Beitraege, deren Titel oder Inhalt eine der Bedingungen erfuellt ($conditions: fertiges SQL), neueste zuerst
        public static function find(array $conditions): array {
            global $wpdb;
            return array_map("intval", $wpdb->get_col($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status IN ('publish', 'private', 'draft')"
                . " AND (" . implode(" OR ", $conditions) . ") ORDER BY post_date DESC LIMIT %d",
                self::LIMIT
            )));
        }

        // Bedingung fuer find(): die Spalte enthaelt den Text
        public static function contains(string $column, string $text): string {
            global $wpdb;
            return $wpdb->prepare($column === "post_title" ? "post_title LIKE %s" : "post_content LIKE %s", "%" . $wpdb->esc_like($text) . "%");
        }

        // Vorschlag fuer den Bereich: die tiefste Kategorie des Beitrags, die keine Sammelkategorie ist.
        private function area(WP_Post $post): string {
            $own = isset($this->config["area"]) ? (string) ($this->config["area"])($post) : "";
            if ($own !== "") {
                return $own;
            }
            $post_id = $post->ID;
            $skip = '~allgemein|uncategorized|anleitung|tipps|' . $this->config["no_area"] . '~iu';
            $best = ["", -1];
            foreach (get_the_category($post_id) as $category) {
                $chain = array_merge([$category], array_map("get_category", get_ancestors($category->term_id, "category")));
                foreach ($chain as $up => $term) {
                    $depth = count($chain) - $up;
                    if ($term instanceof WP_Term && $depth > $best[1] && !preg_match($skip, $term->name)) {
                        $best = [$term->name, $depth];
                        break;
                    }
                }
            }
            return $best[0];
        }

        // Zeilen fuer den Probelauf: [ID => ["post", "old_url", "new_url", "area", "notes", "checked"] + Angaben des Typs]
        public function candidates(int $category = 0, string $search = ""): array {
            $rows = [];
            foreach ($this->post_ids($category, $search) as $post_id) {
                $post = get_post($post_id);
                if (!$post instanceof WP_Post) {
                    continue;
                }
                $row = ($this->config["row"])($post);
                $notes = [];
                if ($this->taken($post)) {
                    $notes[] = __("An entry with this name already exists.", DJS_POSTTYPE_PLUGIN);
                }
                if ($post->post_status !== "publish") {
                    $notes[] = sprintf(__("Status: %s", DJS_POSTTYPE_PLUGIN), $post->post_status);
                }
                $notes = array_merge($notes, $row["notes"]);
                $rows[$post_id] = [
                    "post" => $post,
                    "old_url" => (string) get_permalink($post),
                    "new_url" => home_url(user_trailingslashit(($this->config["slug"])() . "/" . $post->post_name)),
                    "area" => $this->area($post),
                    "notes" => $notes,
                    // Vorab angehakt ist nur, was erkennbar gegliedert und unauffaellig ist.
                    "checked" => $row["ready"] && !$notes,
                ] + $row;
            }
            // Was uebernommen werden kann, zuerst
            uasort($rows, static fn(array $a, array $b): int => (int) $b["checked"] <=> (int) $a["checked"]);
            return $rows;
        }

        /* ---------- Verwaltung ---------- */

        public function hooks(): void {
            add_action("admin_menu", function (): void {
                add_submenu_page("edit.php?post_type=" . $this->config["type"], esc_html__("Take over posts", DJS_POSTTYPE_PLUGIN), esc_html__("Take over posts", DJS_POSTTYPE_PLUGIN),
                    "manage_options", $this->config["page"], [$this, "page"]);
            }, 15);
            add_action("admin_post_" . $this->config["page"], [$this, "handle"]);
        }

        public function url(array $args = []): string {
            return add_query_arg(array_merge(["post_type" => $this->config["type"], "page" => $this->config["page"]], $args), admin_url("edit.php"));
        }

        private function notice_key(): string {
            return str_replace("-", "_", $this->config["page"]) . "_notice_" . get_current_user_id();
        }

        public function handle(): void {
            if (!current_user_can("manage_options")) {
                wp_die(esc_html__("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), 403);
            }
            check_admin_referer($this->config["page"]);

            $task = isset($_POST["task"]) ? sanitize_key(wp_unslash($_POST["task"])) : "";
            $results = [];
            if ($task === "convert") {
                $rows = isset($_POST["rows"]) && is_array($_POST["rows"]) ? wp_unslash($_POST["rows"]) : [];
                foreach ($rows as $post_id => $row) {
                    if (is_array($row) && !empty($row["do"])) {
                        $results[(int) $post_id] = ($this->config["convert"])((int) $post_id, array_filter($row, "is_string"));
                    }
                }
            } elseif ($task === "revert") {
                $ids = isset($_POST["ids"]) && is_array($_POST["ids"]) ? array_map("intval", wp_unslash($_POST["ids"])) : [];
                foreach ($ids as $post_id) {
                    $results[$post_id] = ($this->config["revert"])($post_id);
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
            ($this->config["index"])()->rebuild();
            if (count($results) > count($errors)) {
                djs_tools_purge_page_cache();
            }
            set_transient($this->notice_key(), ["done" => count($results) - count($errors), "errors" => $errors], MINUTE_IN_SECONDS);
            wp_safe_redirect($this->url($task === "revert" ? ["tab" => "done"] : array_filter([
                "cat" => absint($_POST["cat"] ?? 0),
                "search" => sanitize_text_field((string) wp_unslash($_POST["search"] ?? "")),
            ])));
            exit;
        }

        private function form_open(string $task, string $batch): void { ?>
            <form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>" data-djs-tool-batch="<?php echo esc_attr($batch); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr($this->config["page"]); ?>">
                <input type="hidden" name="task" value="<?php echo esc_attr($task); ?>">
                <?php wp_nonce_field($this->config["page"]);
        }

        // Texte: intro, suggestions (was vorgeschlagen wird), area (Spalte), area_label, take, take_confirm,
        // revert_intro, revert, revert_confirm (Schluessel der Nachfrage in tool-admin.js)
        public function page(): void {
            if (!current_user_can("manage_options")) {
                return;
            }
            $texts = ($this->config["texts"])();
            $tab = isset($_GET["tab"]) && $_GET["tab"] === "done" ? "done" : "take";
            $notice = get_transient($this->notice_key());
            delete_transient($this->notice_key());
            $moved = get_posts([
                "post_type" => $this->config["type"],
                "post_status" => "any",
                "posts_per_page" => -1,
                "meta_key" => $this->config["meta"] . $this->config["marker"],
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
                <p><?php echo esc_html($texts["intro"]); ?></p>
                <?php ($this->config["notice"])(); ?>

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
                        <a class="nav-tab<?php echo $key === $tab ? " nav-tab-active" : ""; ?>" href="<?php echo esc_url($this->url($key === "done" ? ["tab" => "done"] : [])); ?>"<?php echo $key === $tab ? ' aria-current="page"' : ""; ?>><?php echo esc_html($label); ?></a>
                    <?php } ?>
                </nav>

                <?php if ($tab === "done") {
                    $this->done($moved, $texts);
                } else {
                    $this->offer($texts);
                } ?>
            </div>
        <?php }

        private function filter_bar(int $category, string $search, bool $filtered): void {
            $id = $this->config["page"]; ?>
            <form method="get" action="<?php echo esc_url(admin_url("edit.php")); ?>" class="djs-tool-migration__bar">
                <input type="hidden" name="post_type" value="<?php echo esc_attr($this->config["type"]); ?>">
                <input type="hidden" name="page" value="<?php echo esc_attr($this->config["page"]); ?>">
                <label class="screen-reader-text" for="<?php echo esc_attr($id); ?>-cat"><?php esc_html_e("Category", DJS_POSTTYPE_PLUGIN); ?></label>
                <?php wp_dropdown_categories([
                    "name" => "cat",
                    "id" => $id . "-cat",
                    "selected" => $category,
                    "show_option_all" => __("All Categories", DJS_POSTTYPE_PLUGIN),
                    "hierarchical" => true,
                    "show_count" => true,
                    "orderby" => "name",
                ]); ?>
                <label class="screen-reader-text" for="<?php echo esc_attr($id); ?>-search"><?php esc_html_e("Search word", DJS_POSTTYPE_PLUGIN); ?></label>
                <input type="search" name="search" id="<?php echo esc_attr($id); ?>-search" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e("Search word", DJS_POSTTYPE_PLUGIN); ?>">
                <?php submit_button(__("Show posts", DJS_POSTTYPE_PLUGIN), "secondary", "", false); ?>
                <?php if ($filtered) { ?>
                    <a href="<?php echo esc_url($this->url()); ?>"><?php esc_html_e("Back to the suggestions", DJS_POSTTYPE_PLUGIN); ?></a>
                <?php } ?>
            </form>
        <?php }

        // Vorhandene Bereiche als Vorschlaege im Eingabefeld: "Linux > Debian"
        private function area_list(string $id): void { ?>
            <datalist id="<?php echo esc_attr($id); ?>">
                <?php $taxonomy = $this->config["taxonomy"];
                $terms = get_terms(["taxonomy" => $taxonomy, "hide_empty" => false]);
                foreach (is_array($terms) ? $terms : [] as $term) {
                    $above = array_map(static fn(int $parent): string => (string) get_term($parent, $taxonomy)->name, array_reverse(get_ancestors($term->term_id, $taxonomy, "taxonomy"))); ?>
                    <option value="<?php echo esc_attr(implode(" > ", array_merge($above, [$term->name]))); ?>"></option>
                <?php } ?>
            </datalist>
        <?php }

        private function offer(array $texts): void {
            $category = isset($_GET["cat"]) ? absint($_GET["cat"]) : 0;
            $search = isset($_GET["search"]) ? sanitize_text_field((string) wp_unslash($_GET["search"])) : "";
            $rows = $this->candidates($category, $search);
            $filtered = $category > 0 || $search !== "";
            $list = $this->config["page"] . "-areas";
            $this->filter_bar($category, $search, $filtered); ?>

            <h2><?php echo esc_html($filtered ? __("Selected posts", DJS_POSTTYPE_PLUGIN) : __("Suggestions", DJS_POSTTYPE_PLUGIN)); ?></h2>
            <?php if (!$rows) { ?>
                <p><?php esc_html_e("No posts found.", DJS_POSTTYPE_PLUGIN); ?></p>
                <?php return;
            } ?>
            <p><?php
                echo esc_html($filtered ? "" : $texts["suggestions"] . " ");
                esc_html_e("Nothing is changed until you press the button. Only posts with a recognised structure and without a note are ticked.", DJS_POSTTYPE_PLUGIN);
                if (count($rows) >= self::LIMIT) {
                    /* translators: %d: number of posts */
                    echo " " . esc_html(sprintf(__("The list ends after %d posts - narrow it down with category or search word.", DJS_POSTTYPE_PLUGIN), self::LIMIT));
                } ?></p>
            <?php $this->area_list($list);
            $this->form_open("convert", $texts["take_confirm"]); ?>
                <input type="hidden" name="cat" value="<?php echo (int) $category; ?>">
                <input type="hidden" name="search" value="<?php echo esc_attr($search); ?>">
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <td class="manage-column check-column"><input type="checkbox" aria-label="<?php esc_attr_e("Select all", DJS_POSTTYPE_PLUGIN); ?>"></td>
                            <th><?php esc_html_e("Post", DJS_POSTTYPE_PLUGIN); ?></th>
                            <th><?php echo esc_html($texts["area"]); ?></th>
                            <?php foreach (($this->config["head"])() as $label) { ?>
                                <th><?php echo esc_html($label); ?></th>
                            <?php } ?>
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
                                <td><input type="text" list="<?php echo esc_attr($list); ?>" name="<?php echo esc_attr($name); ?>[area]" value="<?php echo esc_attr($row["area"]); ?>" aria-label="<?php echo esc_attr($texts["area_label"]); ?>"></td>
                                <?php ($this->config["cells"])($row, $name); ?>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
                <div class="djs-tool-migration__bar">
                    <?php submit_button($texts["take"], "primary", "submit", false); ?>
                    <span data-djs-tool-selected></span>
                </div>
            </form>
        <?php }

        private function done(array $moved, array $texts): void { ?>
            <h2><?php esc_html_e("Already taken over", DJS_POSTTYPE_PLUGIN); ?></h2>
            <?php if (!$moved) { ?>
                <p><?php esc_html_e("Nothing taken over on this site yet.", DJS_POSTTYPE_PLUGIN); ?></p>
                <?php return;
            } ?>
            <p><?php echo esc_html($texts["revert_intro"]); ?></p>
            <?php $this->form_open("revert", $texts["revert_confirm"]); ?>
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
                            $old_path = (string) get_post_meta($entry->ID, $this->config["meta"] . "old_path", true); ?>
                            <tr>
                                <th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $entry->ID; ?>" aria-label="<?php echo esc_attr(get_the_title($entry)); ?>"></th>
                                <td><strong><a href="<?php echo esc_url((string) get_edit_post_link($entry->ID)); ?>"><?php echo esc_html(get_the_title($entry)); ?></a></strong></td>
                                <td><?php echo esc_html(implode(", ", ($this->config["missing"])($entry->ID)) ?: "–"); ?></td>
                                <td><code><?php echo esc_html($old_path !== "" ? "/" . $old_path . "/" : "–"); ?></code><br>→ <code><?php echo esc_html((string) wp_parse_url((string) get_permalink($entry), PHP_URL_PATH)); ?></code></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
                <div class="djs-tool-migration__bar">
                    <?php submit_button($texts["revert"], "delete", "submit", false); ?>
                    <span data-djs-tool-selected></span>
                </div>
            </form>
        <?php }
    }
}
