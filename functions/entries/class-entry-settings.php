<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : class-entry-settings.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

if (!class_exists('DJS_Entry_Settings')) {
    /**
     * Einstellungsseite eines Inhaltstyps mit Netzwerk-Verzeichnis (Fehler und Loesungen, Ratgeber): welche
     * Eintraege die Seite zeigt, darunter die Abschnitte des Typs (functions/plugin/settings-fields.php).
     *
     * Angaben:
     *   type      Inhaltstyp
     *   page      Kurzname der Seite in der Verwaltung
     *   name      Name der Formularfelder
     *   scope     Einstellung "own" oder "network"
     *   title     Funktion: Ueberschrift
     *   fields    Funktion: Abschnitte und Felder
     *   index     Funktion: das Verzeichnis
     *   notice    Funktion: Hinweis, wenn das Theme den Inhaltstyp nicht kennt
     */
    final class DJS_Entry_Settings {
        private array $config;

        public function __construct(array $config) {
            $this->config = $config;
        }

        public function hooks(): void {
            add_action("admin_menu", function (): void {
                add_submenu_page("edit.php?post_type=" . $this->config["type"], esc_html(($this->config["title"])()), esc_html__("Settings", DJS_POSTTYPE_PLUGIN),
                    "manage_options", $this->config["page"], [$this, "page"]);
            }, 20);
            add_action("admin_post_" . $this->config["page"], [$this, "handle"]);
        }

        public function handle(): void {
            if (!current_user_can("manage_options")) {
                wp_die(esc_html__("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), 403);
            }
            check_admin_referer($this->config["page"]);

            $options = get_option(DJS_TOOL_OPTIONS, []);
            $posted = $_POST[$this->config["name"]] ?? null;
            $posted = is_array($posted) ? wp_unslash($posted) : [];
            $options = djs_settings_apply(($this->config["fields"])(), $posted, is_array($options) ? $options : []);
            $options[$this->config["scope"]] = ($posted[$this->config["scope"]] ?? "") === "network" ? "network" : "own";
            update_option(DJS_TOOL_OPTIONS, $options);

            // Adressen und Titel koennen sich geaendert haben: Index am Ende der Anfrage neu bauen.
            ($this->config["index"])()->schedule();
            wp_safe_redirect(add_query_arg(["post_type" => $this->config["type"], "page" => $this->config["page"], "updated" => 1], admin_url("edit.php")));
            exit;
        }

        public function page(): void {
            if (!current_user_can("manage_options")) {
                return;
            }
            $name = $this->config["name"];
            $key = $this->config["scope"];
            $scope = (string) djs_tool_setting($key, "own");
            $index = ($this->config["index"])();
            $all = count($index->network());
            $own = count($index->entries()); ?>
            <div class="wrap djs-tool-admin">
                <h1><?php echo esc_html(($this->config["title"])()); ?></h1>
                <?php if (!empty($_GET["updated"])) { ?>
                    <div class="notice notice-success is-dismissible"><p><?php esc_html_e("Settings saved.", DJS_POSTTYPE_PLUGIN); ?></p></div>
                <?php }
                ($this->config["notice"])(); ?>

                <form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>">
                    <input type="hidden" name="action" value="<?php echo esc_attr($this->config["page"]); ?>">
                    <?php wp_nonce_field($this->config["page"]); ?>

                    <h2><?php esc_html_e("Catalog", DJS_POSTTYPE_PLUGIN); ?></h2>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><?php esc_html_e("Which entries does this site show?", DJS_POSTTYPE_PLUGIN); ?></th>
                            <td>
                                <fieldset>
                                    <label><input type="radio" name="<?php echo esc_attr($name . "[" . $key . "]"); ?>" value="own" <?php checked($scope !== "network"); ?>> <?php esc_html_e("Only the entries of this site", DJS_POSTTYPE_PLUGIN); ?></label><br>
                                    <label><input type="radio" name="<?php echo esc_attr($name . "[" . $key . "]"); ?>" value="network" <?php checked($scope, "network"); ?> <?php disabled(!is_multisite()); ?>> <?php esc_html_e("The entries of all sites of the network", DJS_POSTTYPE_PLUGIN); ?></label>
                                    <p class="description"><?php echo esc_html(sprintf(
                                        /* translators: 1: number of entries of this site, 2: number of entries in the network */
                                        __("Entries of this site: %1\$d. In the whole network: %2\$d.", DJS_POSTTYPE_PLUGIN), $own, $all)); ?></p>
                                </fieldset>
                            </td>
                        </tr>
                    </table>

                    <?php djs_settings_sections(($this->config["fields"])(), $name, str_replace("_", "-", $name) . "-"); ?>
                    <?php submit_button(); ?>
                </form>
            </div>
        <?php }

        // Abschnitt nur auf den weiteren Seiten eines Netzwerks (die Hauptseite ist selbst der Einstieg): wohin die
        // Brotkruemel fuehren. Rueckgabe: ["network" => Abschnitt] oder leer.
        public static function hub_section(string $option, string $label): array {
            return !is_multisite() || is_main_site() ? [] : ["network" => [
                "title" => __("Network", DJS_POSTTYPE_PLUGIN),
                "fields" => [
                    $option => ["select", $label, __("The shared overview is used as soon as the main site shows the entries of all sites. Until then the breadcrumbs lead to the overview of this site.", DJS_POSTTYPE_PLUGIN), [
                        "main" => __("the shared overview on the main site of the network", DJS_POSTTYPE_PLUGIN),
                        "own" => __("the overview of this site", DJS_POSTTYPE_PLUGIN),
                    ]],
                ],
            ]];
        }
    }
}
