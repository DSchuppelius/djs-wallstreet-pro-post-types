<?php
/*
 * Created on   : Sun Dec 20 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : scan.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Mediathek > Dateien finden: Tondateien im Ordner uploads dieser Seite, die noch kein Eintrag der Mediathek sind -
// auch solche, die WordPress nie erfasst hat (etwa per FTP hochgeladen). Der Betreiber hoert sie an, gibt Titel und
// Thema, und die gewaehlten werden Eintraege als Entwurf: WordPress nimmt die Datei in die Medien auf, wo sie liegt
// (nichts wird kopiert oder verschoben), und der Entwurf bekommt einen Block "Audio" mit ihr.
//
// Gesucht wird beim ersten Besuch der Seite und danach auf Knopfdruck; das Ergebnis steht bis zur naechsten Suche in
// der Option DJS_MEDIA_SCAN_OPTION.
// Angelegt werden nur Dateien aus diesem Ergebnis - der Browser schickt ihre Kennung, keinen Pfad.

const DJS_MEDIA_SCAN_PAGE = "djs-media-scan";
const DJS_MEDIA_SCAN_OPTION = "djs_media_scan";
// So viele Dateien zeigt eine Seite der Liste
const DJS_MEDIA_SCAN_ROWS = 100;
// So viele Dateien nimmt die Suche hoechstens auf, und so lange darf sie dauern
const DJS_MEDIA_SCAN_MAX = 3000;
const DJS_MEDIA_SCAN_SECONDS = 20;

// Endungen, nach denen gesucht wird: die Tonformate, die WordPress kennt (mp3, ogg, flac, m4a, wav)
function djs_media_scan_extensions(): array {
    return array_map("strtolower", wp_get_audio_extensions());
}

// Ordner direkt unter uploads, die nicht zu dieser Seite gehoeren oder nur Kopien enthalten. "sites": die anderen
// Seiten des Netzwerks.
function djs_media_scan_skip(): array {
    return (array) apply_filters("djs_media_scan_skip", ["sites", "djs-video-previews", "cache", "backup", "backups", "wpo-cache", "et-cache"]);
}

// Wer suchen und anlegen darf: Dateien hochladen und Eintraege der Mediathek schreiben
function djs_media_scan_allowed(): bool {
    $type = get_post_type_object(MEDIA_POST_TYPE);
    return current_user_can("upload_files") && $type && current_user_can($type->cap->edit_posts);
}

/* -------------------------------------------------------------------------
 *  Suchen
 * ---------------------------------------------------------------------- */

// Titelvorschlag aus dem Dateinamen: "IMBATMAN.wav" => "Imbatman", "Log-Tron-Mix-4.mp3" => "Log Tron Mix 4"
function djs_media_scan_title(string $file): string {
    $name = trim((string) preg_replace('~[\s_.-]+~u', " ", pathinfo($file, PATHINFO_FILENAME)));
    // Ganz in Grossbuchstaben (alte Dateinamen): nur der Anfang gross
    if (preg_match('~\p{Lu}~u', $name) && $name === mb_strtoupper($name)) {
        $name = mb_strtolower($name);
    }
    return mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1);
}

// Titel aus den Angaben in der Datei (ID3 und Verwandte); WAV-Dateien tragen meist keinen, dort spart das Lesen nichts
function djs_media_scan_tag_title(string $file): string {
    if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === "wav") {
        return "";
    }
    if (!function_exists("wp_read_audio_metadata")) {
        require_once ABSPATH . "wp-admin/includes/media.php";
    }
    $meta = function_exists("wp_read_audio_metadata") ? wp_read_audio_metadata($file) : false;
    return is_array($meta) ? trim(sanitize_text_field((string) ($meta["title"] ?? ""))) : "";
}

// Weg einer Adresse oder eines Pfads relativ zu uploads; "" ausserhalb oder auf einer anderen Domain (mit oder ohne
// "www." gilt als dieselbe, ebenso http und https).
function djs_media_scan_relative(string $url, array $upload): string {
    $url = html_entity_decode(trim($url), ENT_QUOTES, "UTF-8");
    $host = static fn(string $address): string => (string) preg_replace('~^www\.~', "", strtolower((string) wp_parse_url($address, PHP_URL_HOST)));
    if ($host($url) !== "" && $host($url) !== $host((string) $upload["baseurl"])) {
        return "";
    }
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    $base = rtrim((string) wp_parse_url((string) $upload["baseurl"], PHP_URL_PATH), "/") . "/";
    return $base !== "/" && str_starts_with($path, $base) ? rawurldecode(substr($path, strlen($base))) : "";
}

// Dateien, die schon in einem Beitrag stehen (Eintrag oder gewoehnlicher Beitrag, auch Entwuerfe):
// [Pfad unter uploads => ["id", "title", "entry" (ist ein Eintrag der Mediathek)]]
function djs_media_scan_used(array $upload): array {
    global $wpdb;
    $like = static fn(string $text): string => $wpdb->prepare("post_content LIKE %s", "%" . $wpdb->esc_like($text) . "%");
    $rows = $wpdb->get_results(
        "SELECT ID, post_type, post_title, post_content FROM {$wpdb->posts} WHERE post_status NOT IN ('trash', 'auto-draft', 'inherit')"
        . " AND post_type NOT IN ('revision', 'attachment', 'nav_menu_item') AND (" . $like("<audio") . " OR " . $like("[audio") . " OR " . $like("wp:audio") . ")"
    );
    $exts = implode("|", array_map(static fn(string $ext): string => preg_quote($ext, "~"), djs_media_scan_extensions()));
    $used = [];
    foreach ((array) $rows as $row) {
        preg_match_all('~(?:https?:)?//[^\s"\'<>\]]+?\.(?:' . $exts . ')\b|/wp-content/uploads/[^\s"\'<>\]]+?\.(?:' . $exts . ')\b~i', (string) $row->post_content, $m);
        foreach (array_unique($m[0]) as $url) {
            $rel = djs_media_scan_relative($url, $upload);
            if ($rel !== "" && (!isset($used[$rel]) || $row->post_type === MEDIA_POST_TYPE)) {
                $used[$rel] = ["id" => (int) $row->ID, "title" => (string) $row->post_title, "entry" => $row->post_type === MEDIA_POST_TYPE];
            }
        }
    }
    return $used;
}

// Pfade unter uploads, die WordPress als Medien kennt: [Pfad => Anhang-ID]
function djs_media_scan_attachments(): array {
    global $wpdb;
    $known = [];
    foreach ((array) $wpdb->get_results("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file'") as $row) {
        $known[(string) $row->meta_value] = (int) $row->post_id;
    }
    return $known;
}

/**
 * Sucht im Ordner uploads dieser Seite und gibt das Ergebnis zurueck:
 *   at        Zeitpunkt der Suche
 *   complete  false, wenn die Suche an DJS_MEDIA_SCAN_MAX oder DJS_MEDIA_SCAN_SECONDS gestossen ist
 *   files     [Kennung => ["path", "size", "title", "attachment" (ID oder 0), "used" (siehe djs_media_scan_used) oder null]]
 * Zuerst die Dateien ohne Eintrag, darin nach Ordner und Name.
 */
function djs_media_scan_run(): array {
    $upload = wp_upload_dir(null, false);
    $result = ["at" => time(), "complete" => true, "files" => []];
    $base = (string) ($upload["basedir"] ?? "");
    if (!empty($upload["error"]) || $base === "" || !is_dir($base)) {
        return $result;
    }
    $exts = array_flip(djs_media_scan_extensions());
    $skip = array_flip(djs_media_scan_skip());
    $known = djs_media_scan_attachments();
    $used = djs_media_scan_used($upload);
    $stop = microtime(true) + DJS_MEDIA_SCAN_SECONDS;
    $paths = [];
    $walk = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS),
        static function (SplFileInfo $file, string $key, RecursiveDirectoryIterator $it) use ($skip): bool {
            // Nur die erste Ebene kennt fremde Ordner; versteckte und verlinkte bleiben ueberall draussen
            return !str_starts_with($file->getFilename(), ".") && !$file->isLink() && !($file->isDir() && $it->getSubPath() === "" && isset($skip[$file->getFilename()]));
        }
    ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
    foreach ($walk as $file) {
        if (microtime(true) > $stop || count($paths) >= DJS_MEDIA_SCAN_MAX) {
            $result["complete"] = false;
            break;
        }
        if ($file->isFile() && isset($exts[strtolower($file->getExtension())])) {
            $paths[] = [substr($file->getPathname(), strlen(rtrim($base, "/")) + 1), (int) $file->getSize()];
        }
    }
    usort($paths, static fn(array $a, array $b): int => [isset($used[$a[0]]), strnatcasecmp($a[0], $b[0])] <=> [isset($used[$b[0]]), 0]);
    foreach ($paths as [$path, $size]) {
        $attachment = (int) ($known[$path] ?? 0);
        $title = $attachment ? (string) get_the_title($attachment) : "";
        if ($title === "" && !isset($used[$path]) && microtime(true) < $stop) {
            $title = djs_media_scan_tag_title(rtrim($base, "/") . "/" . $path);
        }
        $result["files"][md5($path)] = ["path" => $path, "size" => $size, "title" => $title !== "" ? $title : djs_media_scan_title($path), "attachment" => $attachment, "used" => $used[$path] ?? null];
    }
    return $result;
}

// Das letzte Ergebnis; leer, solange nie gesucht wurde.
function djs_media_scan_result(): array {
    $result = get_option(DJS_MEDIA_SCAN_OPTION, []);
    return is_array($result) && isset($result["files"]) && is_array($result["files"]) ? $result : [];
}

/* -------------------------------------------------------------------------
 *  Anlegen
 * ---------------------------------------------------------------------- */

// Inhalt eines neuen Eintrags: der Block "Audio" mit der Datei
function djs_media_scan_content(int $attachment_id, string $url): string {
    return "<!-- wp:audio {\"id\":" . $attachment_id . "} -->\n<figure class=\"wp-block-audio\"><audio controls src=\"" . esc_url($url) . "\"></audio></figure>\n<!-- /wp:audio -->";
}

/**
 * Nimmt eine Datei aus dem Ergebnis in die Medien auf (falls noch nicht) und legt einen Eintrag als Entwurf an.
 * Rueckgabe: ["post" => ID des Eintrags, "attachment" => ID der Datei in den Medien] oder eine Fehlermeldung.
 *
 * @return array|string
 */
function djs_media_scan_create(array $file, string $title, int $topic) {
    $upload = wp_upload_dir(null, false);
    $base = realpath((string) $upload["basedir"]);
    $path = $base !== false ? realpath($base . "/" . $file["path"]) : false;
    if ($path === false || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path) || !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), djs_media_scan_extensions(), true)) {
        return __("The file is no longer there.", DJS_POSTTYPE_PLUGIN);
    }
    $url = trailingslashit((string) $upload["baseurl"]) . implode("/", array_map("rawurlencode", explode("/", (string) $file["path"])));
    $title = $title !== "" ? $title : (string) $file["title"];
    $attachment = (int) ($file["attachment"] ?: (djs_media_scan_attachments()[$file["path"]] ?? 0));
    if (!$attachment) {
        require_once ABSPATH . "wp-admin/includes/image.php";
        require_once ABSPATH . "wp-admin/includes/media.php";
        $type = wp_check_filetype($path);
        $attachment = (int) wp_insert_attachment(["post_mime_type" => (string) $type["type"], "post_title" => $title, "post_content" => "", "post_status" => "inherit", "guid" => $url], $path, 0, true);
        if (!$attachment) {
            return __("WordPress could not take the file into the media.", DJS_POSTTYPE_PLUGIN);
        }
        wp_update_attachment_metadata($attachment, wp_generate_attachment_metadata($attachment, $path));
    }
    $post_id = wp_insert_post(["post_type" => MEDIA_POST_TYPE, "post_status" => "draft", "post_title" => $title, "post_content" => djs_media_scan_content($attachment, (string) wp_get_attachment_url($attachment) ?: $url)], true);
    if (is_wp_error($post_id)) {
        return $post_id->get_error_message();
    }
    if ($topic > 0 && get_term($topic, MEDIA_TAXONOMY) instanceof WP_Term) {
        wp_set_object_terms((int) $post_id, [$topic], MEDIA_TAXONOMY);
    }
    return ["post" => (int) $post_id, "attachment" => $attachment];
}

/* -------------------------------------------------------------------------
 *  Seite
 * ---------------------------------------------------------------------- */

add_action("admin_menu", function (): void {
    add_submenu_page("edit.php?post_type=" . MEDIA_POST_TYPE, esc_html__("Find files", DJS_POSTTYPE_PLUGIN), esc_html__("Find files", DJS_POSTTYPE_PLUGIN), "upload_files", DJS_MEDIA_SCAN_PAGE, "djs_media_scan_page");
}, 16);

add_action("admin_post_" . DJS_MEDIA_SCAN_PAGE, function (): void {
    if (!djs_media_scan_allowed()) {
        wp_die(esc_html__("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), 403);
    }
    check_admin_referer(DJS_MEDIA_SCAN_PAGE);
    $back = ["post_type" => MEDIA_POST_TYPE, "page" => DJS_MEDIA_SCAN_PAGE];
    if (isset($_POST["scan"])) {
        update_option(DJS_MEDIA_SCAN_OPTION, djs_media_scan_run(), false);
        wp_safe_redirect(add_query_arg($back + ["scanned" => 1], admin_url("edit.php")));
        exit;
    }
    $result = djs_media_scan_result();
    // Neue Dateien liest WordPress beim Aufnehmen einmal ganz (Laenge, Angaben); bei vielen grossen dauert das
    if (function_exists("set_time_limit")) {
        @set_time_limit(300);
    }
    $picked = array_map("sanitize_key", (array) wp_unslash($_POST["pick"] ?? []));
    $titles = (array) wp_unslash($_POST["title"] ?? []);
    $topics = (array) wp_unslash($_POST["topic"] ?? []);
    $waves = (array) wp_unslash($_POST["wave"] ?? []);
    $made = 0;
    $failed = [];
    foreach (array_slice($picked, 0, DJS_MEDIA_SCAN_ROWS) as $key) {
        $file = $result["files"][$key] ?? null;
        if (!is_array($file) || $file["used"] !== null) {
            continue;
        }
        $done = djs_media_scan_create($file, sanitize_text_field((string) ($titles[$key] ?? "")), absint($topics[$key] ?? 0));
        if (is_array($done)) {
            $made++;
            // Wellenform, die der Browser fuer die Zeile schon berechnet hat; fehlt sie, holt media-waves.js sie nach
            djs_media_wave_save($done["post"], json_decode(is_string($waves[$key] ?? null) ? $waves[$key] : "", true));
            $result["files"][$key]["used"] = ["id" => $done["post"], "title" => get_the_title($done["post"]), "entry" => true];
            $result["files"][$key]["attachment"] = $done["attachment"];
        } else {
            $failed[] = $file["path"] . ": " . $done;
        }
    }
    update_option(DJS_MEDIA_SCAN_OPTION, $result, false);
    set_transient("djs_media_scan_notice_" . get_current_user_id(), ["made" => $made, "failed" => $failed], 300);
    wp_safe_redirect(add_query_arg($back + ["paged" => max(1, absint($_POST["paged"] ?? 1))], admin_url("edit.php")));
    exit;
});

// Themen fuer die Auswahl: [ID => "Oben › Unten"], nach Namen
function djs_media_scan_topics(): array {
    $terms = get_terms(["taxonomy" => MEDIA_TAXONOMY, "hide_empty" => false]);
    $out = [];
    foreach (is_array($terms) ? $terms : [] as $term) {
        $names = array_map(static fn(int $id): string => (string) get_term($id, MEDIA_TAXONOMY)->name, array_reverse(get_ancestors($term->term_id, MEDIA_TAXONOMY, "taxonomy")));
        $out[$term->term_id] = implode(" › ", array_merge($names, [$term->name]));
    }
    natcasesort($out);
    return $out;
}

add_action("admin_enqueue_scripts", function (string $hook): void {
    if (!str_ends_with($hook, DJS_MEDIA_SCAN_PAGE)) {
        return;
    }
    // Die Stile stehen in tool-admin.css (djs_tool_is_admin_screen laedt sie hier mit)
    djs_media_wave_script("djs-media-scan", "js/admin/media-scan.js");
    wp_localize_script("djs-media-scan", "djsMediaScan", [
        "bars" => DJS_MEDIA_WAVE_BARS,
        /* translators: %d: number of selected files */
        "create" => __("Create %d drafts", DJS_POSTTYPE_PLUGIN),
        "none" => __("Select files first", DJS_POSTTYPE_PLUGIN),
        "play" => __("Listen", DJS_POSTTYPE_PLUGIN),
        "stop" => __("Stop", DJS_POSTTYPE_PLUGIN),
    ]);
});

function djs_media_scan_page(): void {
    if (!djs_media_scan_allowed()) {
        return;
    }
    $result = djs_media_scan_result();
    if (!$result) {
        // Erster Besuch: gleich suchen, damit die Liste da ist
        $result = djs_media_scan_run();
        update_option(DJS_MEDIA_SCAN_OPTION, $result, false);
    }
    $files = $result["files"];
    $fresh = array_filter($files, static fn(array $file): bool => $file["used"] === null);
    $page = max(1, absint($_GET["paged"] ?? 1));
    $pages = max(1, (int) ceil(count($files) / DJS_MEDIA_SCAN_ROWS));
    $page = min($page, $pages);
    $rows = array_slice($files, ($page - 1) * DJS_MEDIA_SCAN_ROWS, DJS_MEDIA_SCAN_ROWS, true);
    $upload = wp_upload_dir(null, false);
    $topics = djs_media_scan_topics();
    $notice = get_transient("djs_media_scan_notice_" . get_current_user_id());
    delete_transient("djs_media_scan_notice_" . get_current_user_id()); ?>
    <div class="wrap djs-tool-admin djs-tool-migration djs-media-scan">
        <h1 class="wp-heading-inline"><?php esc_html_e("Find files", DJS_POSTTYPE_PLUGIN); ?></h1>
        <form class="djs-media-scan__again" method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(DJS_MEDIA_SCAN_PAGE); ?>">
            <?php wp_nonce_field(DJS_MEDIA_SCAN_PAGE); ?>
            <button type="submit" name="scan" value="1" class="page-title-action"><?php esc_html_e("Search again", DJS_POSTTYPE_PLUGIN); ?></button>
        </form>
        <hr class="wp-header-end">
        <?php if (is_array($notice)) {
            if ($notice["made"] > 0) { ?>
                <div class="notice notice-success is-dismissible"><p><?php
                    /* translators: %d: number of new drafts */
                    echo esc_html(sprintf(_n("%d draft created. You find it under All Entries.", "%d drafts created. You find them under All Entries.", (int) $notice["made"], DJS_POSTTYPE_PLUGIN), (int) $notice["made"])); ?></p></div>
            <?php }
            foreach ((array) $notice["failed"] as $line) { ?>
                <div class="notice notice-error"><p><?php echo esc_html((string) $line); ?></p></div>
            <?php }
        } ?>
        <p class="djs-media-scan__intro"><?php
            /* translators: %s: name of the folder, e.g. "uploads" */
            echo esc_html(sprintf(__("Sound files in the folder %s of this site that are not an entry of the media library yet - also those WordPress never registered. Listen to them, give them a title and a topic. The selected ones are taken into the media and become entries as drafts. The files stay where they are.", DJS_POSTTYPE_PLUGIN), wp_basename((string) $upload["basedir"]))); ?></p>
        <?php $in_media = count(array_filter($fresh, static fn(array $file): bool => $file["attachment"] > 0));
        $bytes = array_sum(array_column($fresh, "size")); ?>
        <div class="djs-tool-status">
            <div class="djs-tool-status__item"><strong><?php echo esc_html(number_format_i18n(count($files))); ?></strong><?php esc_html_e("sound files found", DJS_POSTTYPE_PLUGIN); ?></div>
            <div class="djs-tool-status__item"><strong><?php echo esc_html(number_format_i18n(count($files) - count($fresh))); ?></strong><?php esc_html_e("of them already in a post or entry", DJS_POSTTYPE_PLUGIN); ?></div>
            <div class="djs-tool-status__item"><strong><?php echo esc_html(number_format_i18n(count($fresh))); ?></strong><?php esc_html_e("without an entry", DJS_POSTTYPE_PLUGIN);
                if ($in_media) { ?><br><small><?php
                    /* translators: %s: number of files */
                    echo esc_html(sprintf(__("%s of them already in the media", DJS_POSTTYPE_PLUGIN), number_format_i18n($in_media))); ?></small><?php } ?></div>
            <div class="djs-tool-status__item"><strong><?php echo esc_html(size_format($bytes, 1)); ?></strong><?php esc_html_e("in the files without an entry", DJS_POSTTYPE_PLUGIN); ?></div>
        </div>
        <?php $in_posts = count(array_filter($files, static fn(array $file): bool => $file["used"] !== null && !$file["used"]["entry"]));
        if ($in_posts && current_user_can("manage_options")) { ?>
            <p><?php
                /* translators: 1: number of files, 2: link "Take over posts" */
                echo wp_kses(sprintf(_n("%1\$s file is in an ordinary post. Such posts become entries under %2\$s.", "%1\$s files are in ordinary posts. Such posts become entries under %2\$s.", $in_posts, DJS_POSTTYPE_PLUGIN), number_format_i18n($in_posts),
                    '<a href="' . esc_url(add_query_arg(["post_type" => MEDIA_POST_TYPE, "page" => DJS_MEDIA_MIGRATION_PAGE], admin_url("edit.php"))) . '">' . esc_html__("Take over posts", DJS_POSTTYPE_PLUGIN) . "</a>"), ["a" => ["href" => true]]); ?></p>
        <?php } ?>
        <?php if (!$result["complete"]) { ?>
            <div class="notice notice-warning inline"><p><?php
                /* translators: 1: number of files, 2: seconds */
                echo esc_html(sprintf(__('The search stopped after %1$d files or %2$d seconds. The list is not complete.', DJS_POSTTYPE_PLUGIN), DJS_MEDIA_SCAN_MAX, DJS_MEDIA_SCAN_SECONDS)); ?></p></div>
        <?php }
        if (!$files) { ?>
            <p><?php esc_html_e("No sound files found.", DJS_POSTTYPE_PLUGIN); ?></p></div>
            <?php return;
        } ?>
        <form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>" data-djs-media-scan>
            <input type="hidden" name="action" value="<?php echo esc_attr(DJS_MEDIA_SCAN_PAGE); ?>">
            <input type="hidden" name="paged" value="<?php echo (int) $page; ?>">
            <?php wp_nonce_field(DJS_MEDIA_SCAN_PAGE); ?>
            <div class="tablenav top">
                <div class="alignleft actions bulkactions" data-script-only hidden>
                    <label class="screen-reader-text" for="djs-media-scan-all-topics"><?php esc_html_e("Topic for the selected files", DJS_POSTTYPE_PLUGIN); ?></label>
                    <select id="djs-media-scan-all-topics" data-djs-scan-bulk>
                        <option value=""><?php esc_html_e("Topic for the selected files", DJS_POSTTYPE_PLUGIN); ?></option>
                        <?php foreach ($topics as $id => $name) { ?><option value="<?php echo (int) $id; ?>"><?php echo esc_html($name); ?></option><?php } ?>
                    </select>
                    <button type="button" class="button" data-djs-scan-apply><?php esc_html_e("Apply", DJS_POSTTYPE_PLUGIN); ?></button>
                    <label class="djs-media-scan__only"><input type="checkbox" data-djs-scan-fresh checked> <?php esc_html_e("Only files without an entry", DJS_POSTTYPE_PLUGIN); ?></label>
                </div>
                <div class="tablenav-pages">
                    <span class="displaying-num"><?php
                        /* translators: 1: date and time of the search */
                        echo esc_html(sprintf(__("Searched %s", DJS_POSTTYPE_PLUGIN), wp_date((string) get_option("date_format") . " " . (string) get_option("time_format"), (int) $result["at"]))); ?></span>
                    <?php if ($pages > 1) {
                        echo wp_kses_post((string) paginate_links(["base" => add_query_arg("paged", "%#%"), "format" => "", "current" => $page, "total" => $pages, "prev_text" => "‹", "next_text" => "›"]));
                    } ?>
                </div>
            </div>
            <table class="widefat striped djs-media-scan__table">
                <thead>
                    <tr>
                        <td class="manage-column check-column"><input type="checkbox" aria-label="<?php esc_attr_e("Select all", DJS_POSTTYPE_PLUGIN); ?>" data-djs-scan-every></td>
                        <th scope="col"><?php esc_html_e("File", DJS_POSTTYPE_PLUGIN); ?></th>
                        <th scope="col"><?php esc_html_e("Length", DJS_POSTTYPE_PLUGIN); ?></th>
                        <th scope="col"><?php esc_html_e("Title", DJS_POSTTYPE_PLUGIN); ?></th>
                        <th scope="col"><?php esc_html_e("Topic", DJS_POSTTYPE_PLUGIN); ?></th>
                        <th scope="col"><?php esc_html_e("State", DJS_POSTTYPE_PLUGIN); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $key => $file) {
                        $used = $file["used"];
                        $url = trailingslashit((string) $upload["baseurl"]) . implode("/", array_map("rawurlencode", explode("/", (string) $file["path"])));
                        $label = wp_basename((string) $file["path"]); ?>
                        <tr<?php echo $used !== null ? ' class="is-used"' : ""; ?> data-djs-scan-row="<?php echo $used !== null ? "used" : "fresh"; ?>">
                            <th scope="row" class="check-column"><?php if ($used === null) { ?><input type="checkbox" name="pick[]" value="<?php echo esc_attr($key); ?>" aria-label="<?php
                                /* translators: %s: file name */
                                echo esc_attr(sprintf(__("Select %s", DJS_POSTTYPE_PLUGIN), $label)); ?>"><?php } ?></th>
                            <td>
                                <div class="djs-media-scan__file">
                                    <button type="button" class="djs-media-scan__play" data-djs-scan-play="<?php echo esc_url($url); ?>" aria-pressed="false" data-script-only hidden><span class="dashicons dashicons-controls-play" aria-hidden="true"></span><span class="screen-reader-text"><?php
                                        /* translators: %s: file name */
                                        echo esc_html(sprintf(__("Listen to %s", DJS_POSTTYPE_PLUGIN), $label)); ?></span></button>
                                    <svg class="djs-media-scan__wave" viewBox="0 0 <?php echo DJS_MEDIA_WAVE_BARS * 4; ?> 100" preserveAspectRatio="none" aria-hidden="true" focusable="false" data-djs-scan-wave></svg>
                                    <span><a href="<?php echo esc_url($url); ?>"><code><?php echo esc_html($label); ?></code></a><br><span class="djs-media-scan__folder"><?php echo esc_html(dirname((string) $file["path"]) !== "." ? dirname((string) $file["path"]) : ""); ?></span></span>
                                </div>
                            </td>
                            <td class="djs-media-scan__length"><span data-djs-scan-length>–</span><br><span class="djs-media-scan__folder"><?php echo esc_html(size_format((int) $file["size"], 0)); ?></span></td>
                            <td><?php if ($used === null) { ?><input type="text" class="widefat" name="title[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr((string) $file["title"]); ?>" maxlength="200" aria-label="<?php
                                /* translators: %s: file name */
                                echo esc_attr(sprintf(__("Title for %s", DJS_POSTTYPE_PLUGIN), $label)); ?>"><input type="hidden" name="wave[<?php echo esc_attr($key); ?>]" value=""><?php } else {
                                echo esc_html((string) $used["title"]);
                            } ?></td>
                            <td><?php if ($used === null) { ?><select name="topic[<?php echo esc_attr($key); ?>]" aria-label="<?php
                                /* translators: %s: file name */
                                echo esc_attr(sprintf(__("Topic for %s", DJS_POSTTYPE_PLUGIN), $label)); ?>">
                                <option value="0"><?php esc_html_e("Still open", DJS_POSTTYPE_PLUGIN); ?></option>
                                <?php foreach ($topics as $id => $name) { ?><option value="<?php echo (int) $id; ?>"><?php echo esc_html($name); ?></option><?php } ?>
                            </select><?php } ?></td>
                            <td class="djs-media-scan__state"><?php
                                if ($used !== null) {
                                    $link = get_edit_post_link((int) $used["id"]); ?>
                                    <span class="djs-media-scan__dot"></span><?php echo esc_html($used["entry"] ? __("Entry", DJS_POSTTYPE_PLUGIN) : __("In a post", DJS_POSTTYPE_PLUGIN)); ?>
                                    <?php if ($link) { ?><br><a href="<?php echo esc_url((string) $link); ?>"><?php esc_html_e("Edit", DJS_POSTTYPE_PLUGIN); ?></a><?php }
                                } else { ?>
                                    <span class="djs-media-scan__dot is-new"></span><?php echo esc_html($file["attachment"] ? __("In the media", DJS_POSTTYPE_PLUGIN) : __("New", DJS_POSTTYPE_PLUGIN));
                                } ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
            <div class="djs-tool-migration__bar">
                <button type="submit" class="button button-primary" data-djs-scan-create><?php esc_html_e("Create the selected files as drafts", DJS_POSTTYPE_PLUGIN); ?></button>
                <span><?php
                    /* translators: %d: maximum number of files at once */
                    echo esc_html(sprintf(__("Up to %d files at once. Quotes from film and television get no download on the website; enter the film or series at the entry.", DJS_POSTTYPE_PLUGIN), DJS_MEDIA_SCAN_ROWS)); ?></span>
            </div>
        </form>
    </div>
<?php }
