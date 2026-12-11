<?php
/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : numbers.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Werkzeuge > Zahlen in Tools: Skripte der Tools auf den Zahlen-Baustein (djs-number.js) umstellen.
// Eine Datei bringt die genauen Ersetzungen je Tool (Aufbau: class-tool-numbers.php, Anleitung:
// docs/ZAHLEN.md). Erst ein Probelauf, dann das Umstellen der ausgewaehlten Tools; der alte Inhalt
// bleibt am Tool und laesst sich zurueckholen. Pro Seite des Netzwerks auszufuehren.
//
// Geschrieben wird wie beim Toolbox-Umzug direkt in die Datenbank: wp_update_post() schickte den
// Inhalt durch die KSES-Filter, und die entfernen ohne unfiltered_html die <script>-Bloecke. Weil
// die Datei Skript-Code bringt, darf sie nur einspielen, wer ohnehin Skripte schreiben darf.

require_once __DIR__ . "/class-tool-numbers.php";

const DJS_TOOL_NUMBERS_PAGE = "djs-tool-numbers";
const DJS_TOOL_NUMBERS_BACKUP = "_djs_tool_numbers_backup";
const DJS_TOOL_NUMBERS_DONE = "_djs_tool_numbers";

function djs_tool_numbers_allowed(): bool {
    return current_user_can("manage_options") && current_user_can("unfiltered_html");
}

add_action("admin_menu", function (): void {
    if (!djs_tool_numbers_allowed()) {
        return;
    }
    add_management_page(
        esc_html__("Numbers in tools", DJS_POSTTYPE_PLUGIN),
        esc_html__("Numbers in tools", DJS_POSTTYPE_PLUGIN),
        "manage_options",
        DJS_TOOL_NUMBERS_PAGE,
        "djs_tool_numbers_page"
    );
});

function djs_tool_numbers_url(array $args = []): string {
    return add_query_arg(array_merge(["page" => DJS_TOOL_NUMBERS_PAGE], $args), admin_url("tools.php"));
}

function djs_tool_numbers_plan_key(): string {
    return "djs_tool_numbers_plan_" . get_current_user_id();
}

// Tool zum Namen in dieser Seite des Netzwerks (auch Entwuerfe und private, nicht im Papierkorb)
function djs_tool_numbers_find(string $name): ?WP_Post {
    $posts = get_posts([
        "post_type" => TOOL_POST_TYPE,
        "name" => $name,
        "post_status" => ["publish", "future", "draft", "pending", "private"],
        "posts_per_page" => 1,
        "no_found_rows" => true,
        "suppress_filters" => true,
    ]);
    return $posts ? $posts[0] : null;
}

// Stand eines Tools fuer die geladene Datei: [Status, Tool oder null, Hinweis]
// Status: ready, done (schon umgestellt), differs (Inhalt passt nicht), missing (kein Tool)
function djs_tool_numbers_state(string $name, array $pairs): array {
    $post = djs_tool_numbers_find($name);
    if (!$post) {
        return ["missing", null, ""];
    }
    if (metadata_exists("post", $post->ID, DJS_TOOL_NUMBERS_BACKUP)) {
        return ["done", $post, ""];
    }
    $result = DJS_Tool_Numbers::apply((string) $post->post_content, $pairs);
    if (isset($result["content"])) {
        return ["ready", $post, sprintf(_n("%d change", "%d changes", (int) $result["replaced"], DJS_POSTTYPE_PLUGIN), (int) $result["replaced"])];
    }
    if ($result["error"] === "script") {
        return ["differs", $post, __("The content has no script.", DJS_POSTTYPE_PLUGIN)];
    }
    return ["differs", $post, sprintf(__("Change %1\$d: expected %2\$d times, found %3\$d times. The tool was changed since the file was made.", DJS_POSTTYPE_PLUGIN), (int) $result["pair"], (int) $result["expected"], (int) $result["found"])];
}

// Rueckgabe: true oder eine Fehlermeldung
function djs_tool_numbers_convert(string $name, array $pairs) {
    global $wpdb;
    [$state, $post, $note] = djs_tool_numbers_state($name, $pairs);
    if ($state !== "ready") {
        return $state === "done" ? __("Already converted.", DJS_POSTTYPE_PLUGIN) : ($note !== "" ? $note : __("Tool not found.", DJS_POSTTYPE_PLUGIN));
    }
    $old = (string) $post->post_content;
    $result = DJS_Tool_Numbers::apply($old, $pairs);
    // update_post_meta() nimmt eine Ebene Backslashes weg (wp_unslash) - die Skripte stecken voller Escapes
    if (!update_post_meta($post->ID, DJS_TOOL_NUMBERS_BACKUP, wp_slash($old))) {
        return __("Could not keep the old content.", DJS_POSTTYPE_PLUGIN);
    }
    if ($wpdb->update($wpdb->posts, ["post_content" => $result["content"]], ["ID" => $post->ID]) === false) {
        delete_post_meta($post->ID, DJS_TOOL_NUMBERS_BACKUP);
        return __("Database error.", DJS_POSTTYPE_PLUGIN);
    }
    update_post_meta($post->ID, DJS_TOOL_NUMBERS_DONE, time());
    clean_post_cache($post->ID);
    do_action("djs_tool_numbers_converted", $post->ID);
    return true;
}

function djs_tool_numbers_revert(int $post_id) {
    global $wpdb;
    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== TOOL_POST_TYPE || !metadata_exists("post", $post_id, DJS_TOOL_NUMBERS_BACKUP)) {
        return __("Not a converted tool.", DJS_POSTTYPE_PLUGIN);
    }
    $old = (string) get_post_meta($post_id, DJS_TOOL_NUMBERS_BACKUP, true);
    if ($old === "") {
        return __("The old content is empty.", DJS_POSTTYPE_PLUGIN);
    }
    if ($wpdb->update($wpdb->posts, ["post_content" => $old], ["ID" => $post_id]) === false) {
        return __("Database error.", DJS_POSTTYPE_PLUGIN);
    }
    delete_post_meta($post_id, DJS_TOOL_NUMBERS_BACKUP);
    delete_post_meta($post_id, DJS_TOOL_NUMBERS_DONE);
    clean_post_cache($post_id);
    do_action("djs_tool_numbers_reverted", $post_id);
    return true;
}

function djs_tool_numbers_file_error(array $read): string {
    switch ($read["error"]) {
        case "json":
            return __("The file is not valid JSON.", DJS_POSTTYPE_PLUGIN);
        case "format":
            return sprintf(__("The file is not a list of changes (format %s).", DJS_POSTTYPE_PLUGIN), DJS_Tool_Numbers::FORMAT);
        case "empty":
            return __("The file contains no tools.", DJS_POSTTYPE_PLUGIN);
        default:
            return sprintf(__("Tool \"%1\$s\", change %2\$d: incomplete or not allowed. Nothing was loaded.", DJS_POSTTYPE_PLUGIN), (string) ($read["tool"] ?? ""), (int) ($read["pair"] ?? 0));
    }
}

add_action("admin_post_" . DJS_TOOL_NUMBERS_PAGE, function (): void {
    if (!djs_tool_numbers_allowed()) {
        wp_die(esc_html__("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), 403);
    }
    check_admin_referer(DJS_TOOL_NUMBERS_PAGE);

    $task = isset($_POST["task"]) ? sanitize_key(wp_unslash($_POST["task"])) : "";
    $done = 0;
    $errors = [];

    if ($task === "upload") {
        $file = $_FILES["file"] ?? null;
        $path = is_array($file) && ($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK ? (string) $file["tmp_name"] : "";
        if ($path === "" || !is_uploaded_file($path)) {
            $errors[] = __("No file was uploaded.", DJS_POSTTYPE_PLUGIN);
        } else {
            $read = DJS_Tool_Numbers::read((string) file_get_contents($path));
            if (isset($read["error"])) {
                $errors[] = djs_tool_numbers_file_error($read);
            } else {
                set_transient(djs_tool_numbers_plan_key(), ["name" => sanitize_file_name((string) $file["name"]), "tools" => $read["tools"]], DAY_IN_SECONDS);
                $done = count($read["tools"]);
            }
        }
    } elseif ($task === "discard") {
        delete_transient(djs_tool_numbers_plan_key());
    } elseif ($task === "convert") {
        $plan = get_transient(djs_tool_numbers_plan_key());
        $names = isset($_POST["tools"]) && is_array($_POST["tools"]) ? array_map("sanitize_title", wp_unslash($_POST["tools"])) : [];
        foreach ($names as $name) {
            if (!is_array($plan) || !isset($plan["tools"][$name])) {
                $errors[] = $name . ": " . __("Not in the loaded file.", DJS_POSTTYPE_PLUGIN);
                continue;
            }
            $result = djs_tool_numbers_convert($name, $plan["tools"][$name]);
            if ($result === true) {
                $done++;
            } else {
                $errors[] = $name . ": " . $result;
            }
        }
    } elseif ($task === "revert") {
        $ids = isset($_POST["ids"]) && is_array($_POST["ids"]) ? array_map("intval", wp_unslash($_POST["ids"])) : [];
        foreach ($ids as $post_id) {
            $result = djs_tool_numbers_revert($post_id);
            if ($result === true) {
                $done++;
            } else {
                $errors[] = "#" . $post_id . ": " . $result;
            }
        }
    }

    set_transient("djs_tool_numbers_notice_" . get_current_user_id(), ["task" => $task, "done" => $done, "errors" => $errors], MINUTE_IN_SECONDS);
    $tab = isset($_POST["tab"]) ? sanitize_key(wp_unslash($_POST["tab"])) : "";
    wp_safe_redirect(djs_tool_numbers_url($tab !== "" ? ["tab" => $tab] : []));
    exit;
});

function djs_tool_numbers_form_open(string $task, string $tab, string $batch = "", bool $upload = false): void { ?>
    <form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>"<?php echo $upload ? ' enctype="multipart/form-data"' : ""; ?><?php echo $batch !== "" ? ' data-djs-tool-batch="' . esc_attr($batch) . '"' : ""; ?>>
        <input type="hidden" name="action" value="<?php echo esc_attr(DJS_TOOL_NUMBERS_PAGE); ?>">
        <input type="hidden" name="task" value="<?php echo esc_attr($task); ?>">
        <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>">
        <?php wp_nonce_field(DJS_TOOL_NUMBERS_PAGE);
}

function djs_tool_numbers_page(): void {
    if (!djs_tool_numbers_allowed()) {
        return;
    }

    $tabs = [
        "convert" => __("Convert tools", DJS_POSTTYPE_PLUGIN),
        "done" => __("Already converted", DJS_POSTTYPE_PLUGIN),
    ];
    $tab = isset($_GET["tab"]) ? sanitize_key(wp_unslash($_GET["tab"])) : "convert";
    $tab = isset($tabs[$tab]) ? $tab : "convert";

    $notice_key = "djs_tool_numbers_notice_" . get_current_user_id();
    $notice = get_transient($notice_key);
    delete_transient($notice_key);

    $plan = get_transient(djs_tool_numbers_plan_key());
    $rows = [];
    $counts = ["ready" => 0, "done" => 0, "differs" => 0, "missing" => 0];
    if (is_array($plan) && !empty($plan["tools"])) {
        foreach ($plan["tools"] as $name => $pairs) {
            [$state, $post, $note] = djs_tool_numbers_state((string) $name, $pairs);
            $counts[$state]++;
            $rows[] = ["name" => (string) $name, "state" => $state, "post" => $post, "note" => $note];
        }
        // Was Aufmerksamkeit braucht, zuerst
        $order = ["differs" => 0, "missing" => 1, "ready" => 2, "done" => 3];
        usort($rows, fn($a, $b) => [$order[$a["state"]], $a["name"]] <=> [$order[$b["state"]], $b["name"]]);
    }
    $converted = get_posts([
        "post_type" => TOOL_POST_TYPE,
        "post_status" => "any",
        "posts_per_page" => -1,
        "meta_key" => DJS_TOOL_NUMBERS_BACKUP,
        "orderby" => "title",
        "order" => "ASC",
        "no_found_rows" => true,
    ]);
    $labels = [
        "ready" => __("Ready", DJS_POSTTYPE_PLUGIN),
        "done" => __("Already converted", DJS_POSTTYPE_PLUGIN),
        "differs" => __("Content differs", DJS_POSTTYPE_PLUGIN),
        "missing" => __("No tool with this name on this site", DJS_POSTTYPE_PLUGIN),
    ]; ?>
    <div class="wrap djs-tool-admin djs-tool-migration djs-tool-numbers">
        <h1><?php esc_html_e("Numbers in tools", DJS_POSTTYPE_PLUGIN); ?></h1>
        <p><?php esc_html_e("Switches the scripts of the tools to the number module, so that they read and write numbers in the language of the page. A file names the exact changes for each tool; only scripts are changed, and the old content stays with the tool.", DJS_POSTTYPE_PLUGIN); ?></p>

        <?php if (is_array($notice)) { ?>
            <div class="notice <?php echo $notice["errors"] ? "notice-warning" : "notice-success"; ?> is-dismissible">
                <?php if ($notice["task"] === "upload" && !$notice["errors"]) { ?>
                    <p><?php echo esc_html(sprintf(__("File loaded: %d tools. Check the dry run below.", DJS_POSTTYPE_PLUGIN), (int) $notice["done"])); ?></p>
                <?php } elseif ($notice["task"] !== "upload" && $notice["task"] !== "discard") { ?>
                    <p><?php echo esc_html(sprintf(__("Done. Tools changed: %d", DJS_POSTTYPE_PLUGIN), (int) $notice["done"])); ?></p>
                <?php } ?>
                <?php foreach ($notice["errors"] as $error) { ?>
                    <p><?php echo esc_html($error); ?></p>
                <?php } ?>
            </div>
        <?php } ?>

        <div class="djs-tool-status">
            <div class="djs-tool-status__item"><strong><?php echo (int) $counts["ready"]; ?></strong><?php esc_html_e("tools ready to convert", DJS_POSTTYPE_PLUGIN); ?></div>
            <div class="djs-tool-status__item"><strong><?php echo (int) ($counts["differs"] + $counts["missing"]); ?></strong><?php esc_html_e("tools the file does not fit", DJS_POSTTYPE_PLUGIN); ?></div>
            <div class="djs-tool-status__item"><strong><?php echo count($converted); ?></strong><?php esc_html_e("tools already converted", DJS_POSTTYPE_PLUGIN); ?></div>
        </div>

        <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e("Sections", DJS_POSTTYPE_PLUGIN); ?>">
            <?php foreach ($tabs as $key => $label) {
                $count = $key === "done" ? count($converted) : ($rows ? count($rows) : null); ?>
                <a class="nav-tab<?php echo $key === $tab ? " nav-tab-active" : ""; ?>" href="<?php echo esc_url(djs_tool_numbers_url(["tab" => $key])); ?>"<?php echo $key === $tab ? ' aria-current="page"' : ""; ?>><?php echo esc_html($label); ?><?php echo $count !== null ? " (" . (int) $count . ")" : ""; ?></a>
            <?php } ?>
        </nav>

        <?php if ($tab === "convert") { ?>
            <h2><?php esc_html_e("Load file", DJS_POSTTYPE_PLUGIN); ?></h2>
            <?php djs_tool_numbers_form_open("upload", $tab, "", true); ?>
                <p>
                    <label for="djs-tool-numbers-file"><?php esc_html_e("List of changes (JSON). Loading changes nothing yet.", DJS_POSTTYPE_PLUGIN); ?></label><br>
                    <input type="file" id="djs-tool-numbers-file" name="file" accept=".json,application/json" required>
                </p>
                <?php submit_button(__("Load and check", DJS_POSTTYPE_PLUGIN), "secondary", "submit", false); ?>
            </form>

            <?php if ($rows) { ?>
                <h2><?php echo esc_html(sprintf(__("Dry run: %s", DJS_POSTTYPE_PLUGIN), (string) ($plan["name"] ?? ""))); ?></h2>
                <p><?php esc_html_e("Nothing is changed until you press the button. Tools whose content no longer fits the file are highlighted and cannot be selected.", DJS_POSTTYPE_PLUGIN); ?></p>
                <?php djs_tool_numbers_form_open("convert", $tab, "confirmNumbers"); ?>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <td class="manage-column check-column"><input type="checkbox" aria-label="<?php esc_attr_e("Select all", DJS_POSTTYPE_PLUGIN); ?>"></td>
                                <th><?php esc_html_e("Tool", DJS_POSTTYPE_PLUGIN); ?></th>
                                <th><?php esc_html_e("Status", DJS_POSTTYPE_PLUGIN); ?></th>
                                <th><?php esc_html_e("Notes", DJS_POSTTYPE_PLUGIN); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $row) {
                                $post = $row["post"]; ?>
                                <tr<?php echo in_array($row["state"], ["differs", "missing"], true) ? ' class="is-flagged"' : ""; ?>>
                                    <th class="check-column">
                                        <?php if ($row["state"] === "ready") { ?>
                                            <input type="checkbox" name="tools[]" value="<?php echo esc_attr($row["name"]); ?>" checked aria-label="<?php echo esc_attr(get_the_title($post)); ?>">
                                        <?php } ?>
                                    </th>
                                    <td>
                                        <?php if ($post) { ?>
                                            <strong><a href="<?php echo esc_url((string) get_permalink($post)); ?>" target="_blank" rel="noopener"><?php echo esc_html(get_the_title($post)); ?></a></strong><br>
                                        <?php } ?>
                                        <code><?php echo esc_html($row["name"]); ?></code>
                                    </td>
                                    <td><?php echo esc_html($labels[$row["state"]]); ?></td>
                                    <td><?php echo esc_html($row["note"]); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                    <div class="djs-tool-migration__bar">
                        <?php submit_button(__("Convert selected tools", DJS_POSTTYPE_PLUGIN), "primary", "submit", false); ?>
                        <span data-djs-tool-selected></span>
                    </div>
                </form>
                <?php djs_tool_numbers_form_open("discard", $tab); ?>
                    <?php submit_button(__("Discard file", DJS_POSTTYPE_PLUGIN), "secondary", "submit", false); ?>
                </form>
            <?php } ?>
        <?php } else { ?>
            <h2><?php esc_html_e("Already converted", DJS_POSTTYPE_PLUGIN); ?></h2>
            <?php if (!$converted) { ?>
                <p><?php esc_html_e("No tool of this site has been converted yet.", DJS_POSTTYPE_PLUGIN); ?></p>
            <?php } else { ?>
                <p><?php esc_html_e("Turning a tool back restores its content exactly as it was before the conversion. Changes made to the tool since then are lost.", DJS_POSTTYPE_PLUGIN); ?></p>
                <?php djs_tool_numbers_form_open("revert", $tab, "confirmNumbersRevert"); ?>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <td class="manage-column check-column"><input type="checkbox" aria-label="<?php esc_attr_e("Select all", DJS_POSTTYPE_PLUGIN); ?>"></td>
                                <th><?php esc_html_e("Tool", DJS_POSTTYPE_PLUGIN); ?></th>
                                <th><?php esc_html_e("Converted", DJS_POSTTYPE_PLUGIN); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($converted as $tool) {
                                $when = (int) get_post_meta($tool->ID, DJS_TOOL_NUMBERS_DONE, true); ?>
                                <tr>
                                    <th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $tool->ID; ?>" aria-label="<?php echo esc_attr(get_the_title($tool)); ?>"></th>
                                    <td><strong><a href="<?php echo esc_url((string) get_permalink($tool)); ?>" target="_blank" rel="noopener"><?php echo esc_html(get_the_title($tool)); ?></a></strong><br><span class="description">#<?php echo (int) $tool->ID; ?></span></td>
                                    <td><?php echo $when ? esc_html(wp_date(get_option("date_format") . " " . get_option("time_format"), $when)) : ""; ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                    <div class="djs-tool-migration__bar">
                        <?php submit_button(__("Turn selected tools back", DJS_POSTTYPE_PLUGIN), "delete", "submit", false); ?>
                        <span data-djs-tool-selected></span>
                    </div>
                </form>
            <?php } ?>
        <?php } ?>
    </div>
<?php }
