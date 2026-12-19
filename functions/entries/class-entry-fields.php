<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : class-entry-fields.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

if (!class_exists('DJS_Entry_Fields')) {
    /**
     * Die Angaben zu einem Beitrag eines Inhaltstyps (Fehler und Loesungen, Ratgeber): welche es gibt,
     * wie sie geprueft, gespeichert, gelesen und eingegeben werden. Maske, REST-Schnittstelle, Umzug und
     * Verzeichnis richten sich alle nach derselben Liste.
     *
     * Liste: Schluessel => [Art, Beschriftung, Hilfetext, hoechstens Zeichen (number: hoechster Wert),
     *                       bei "select" die Auswahl (Wert => Beschriftung)]
     * Arten: text, textarea, url, date, number, select
     *
     * Die Felder liegen unter <Vorsatz><Schluessel> ohne Unterstrich am Anfang: So uebersetzt sie das
     * Plugin fuer Mehrsprachigkeit wie die Textfelder der anderen Inhaltstypen.
     */
    final class DJS_Entry_Fields {
        private string $post_type;
        private string $prefix;
        private string $rest_name;
        /** @var callable(): array */
        private $fields;

        // $rest_name: Name des Felds in der REST-Schnittstelle, zugleich der Felder in der Maske
        public function __construct(string $post_type, string $prefix, string $rest_name, callable $fields) {
            $this->post_type = $post_type;
            $this->prefix = $prefix;
            $this->rest_name = $rest_name;
            $this->fields = $fields;
        }

        public function all(): array {
            return ($this->fields)();
        }

        // Reiner Text: gueltiges UTF-8 ohne Steuerzeichen. Bewusst nicht sanitize_text_field(): Das loescht
        // Stellen wie "<deb@sury.org>" oder "%08", die in Fehlermeldungen vorkommen. Die Felder enthalten nie
        // HTML - ausgegeben werden sie ueberall maskiert.
        public static function clean_text(string $text, bool $multiline): string {
            $text = str_replace(["\r\n", "\r"], "\n", wp_check_invalid_utf8($text));
            $text = (string) preg_replace($multiline ? '/[^\P{Cc}\n\t]+/u' : '/[\p{Cc}\s]+/u', $multiline ? "" : " ", $text);
            return trim($text);
        }

        public function sanitize(string $key, $value): string {
            $field = $this->all()[$key] ?? null;
            if ($field === null || !is_scalar($value)) {
                return "";
            }
            $value = (string) $value;
            switch ($field[0]) {
                case "textarea":
                    $value = self::clean_text($value, true);
                    break;
                case "url":
                    $value = esc_url_raw(trim($value), ["http", "https"]);
                    break;
                case "date":
                    $value = trim($value);
                    $date = DateTime::createFromFormat("!Y-m-d", $value);
                    $value = $date && $date->format("Y-m-d") === $value ? $value : "";
                    break;
                case "number":
                    $number = min((int) trim($value), (int) $field[3]);
                    return $number > 0 ? (string) $number : "";
                case "select":
                    $value = isset($field[4][$value]) ? $value : "";
                    break;
                default:
                    $value = self::clean_text($value, false);
            }
            // Eine gekuerzte Adresse fuehrt ins Leere
            return $field[0] === "url" ? (strlen($value) <= $field[3] ? $value : "") : trim(mb_substr($value, 0, $field[3]));
        }

        public function get(int $post_id, string $key): string {
            $value = get_post_meta($post_id, $this->prefix . $key, true);
            return is_scalar($value) ? (string) $value : "";
        }

        // Alle Angaben eines Beitrags: [Schluessel => Wert]
        public function values(int $post_id): array {
            $values = [];
            foreach (array_keys($this->all()) as $key) {
                $values[$key] = $this->get($post_id, $key);
            }
            return $values;
        }

        // Speichert Angaben; nicht genannte bleiben, leere entfallen.
        public function save(int $post_id, array $values): void {
            foreach (array_keys($this->all()) as $key) {
                if (!array_key_exists($key, $values)) {
                    continue;
                }
                $value = $this->sanitize($key, $values[$key]);
                if ($value !== "") {
                    update_post_meta($post_id, $this->prefix . $key, wp_slash($value));
                } else {
                    delete_post_meta($post_id, $this->prefix . $key);
                }
            }
        }

        /* ---------- Anmeldung bei WordPress ---------- */

        // Jeder Schreibweg (Maske, REST, WP-CLI, Import) geht durch dieselbe Pruefung.
        public function register(): void {
            add_action("init", [$this, "register_meta"], 20);
            add_action("rest_api_init", [$this, "register_rest"]);
            add_action("save_post_" . $this->post_type, [$this, "save_posted"]);
        }

        public function register_meta(): void {
            foreach (array_keys($this->all()) as $key) {
                register_post_meta($this->post_type, $this->prefix . $key, [
                    "type" => "string",
                    "single" => true,
                    "sanitize_callback" => fn($value): string => $this->sanitize($key, $value),
                    "auth_callback" => static fn($allowed, $meta_key, $post_id): bool => current_user_can("edit_post", (int) $post_id),
                ]);
            }
        }

        // Ein Feld mit allen Angaben. Passwortgeschuetzt: leer, ausser fuer Benutzer, die den Beitrag
        // bearbeiten duerfen.
        public function register_rest(): void {
            register_rest_field($this->post_type, $this->rest_name, [
                "get_callback" => function (array $data): array {
                    $post = get_post((int) ($data["id"] ?? 0));
                    $open = $post instanceof WP_Post && (!djs_tool_is_protected($post) || current_user_can("edit_post", $post->ID));
                    return $open ? $this->values($post->ID) : array_fill_keys(array_keys($this->all()), "");
                },
                "update_callback" => function ($value, WP_Post $post) {
                    if (!current_user_can("edit_post", $post->ID)) {
                        return new WP_Error("rest_forbidden", __("You are not allowed to do this.", DJS_POSTTYPE_PLUGIN), ["status" => 403]);
                    }
                    $this->save($post->ID, (array) $value);
                    return true;
                },
                "schema" => [
                    "type" => "object", "context" => ["view", "edit"], "additionalProperties" => false,
                    "properties" => array_fill_keys(array_keys($this->all()), ["type" => "string"]),
                ],
            ]);
        }

        /* ---------- Maske ---------- */

        private function nonce(int $post_id): string {
            return $this->rest_name . "_meta_" . $post_id;
        }

        // Alle Felder der Maske. $after: [Schluessel => Funktion(WP_Post)], die unter einem Feld etwas ergaenzt.
        public function form(WP_Post $post, array $after = []): void {
            wp_nonce_field($this->nonce($post->ID), $this->rest_name . "_meta_nonce");
            foreach ($this->all() as $key => $field) { ?>
                <div class="djs-tool-field">
                    <?php $this->input($post, $key, $field);
                    if (isset($after[$key])) {
                        $after[$key]($post);
                    } ?>
                </div>
            <?php }
        }

        private function input(WP_Post $post, string $key, array $field): void {
            [$type, $label, $help, $max] = $field;
            $id = $this->rest_name . "_" . $key;
            $name = $this->rest_name . "[" . $key . "]";
            $value = $this->get($post->ID, $key);
            $described = $help !== "" ? ' aria-describedby="' . esc_attr($id . "-desc") . '"' : ""; ?>
            <label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
            <?php if ($type === "textarea") { ?>
                <textarea class="large-text<?php echo $key === "message" ? " code" : ""; ?>" rows="<?php echo $max >= 1000 && $key !== "tools" ? 4 : 3; ?>" name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($id); ?>" maxlength="<?php echo (int) $max; ?>"<?php echo $described; ?>><?php echo esc_textarea($value); ?></textarea>
            <?php } elseif ($type === "select") { ?>
                <select name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($id); ?>"<?php echo $described; ?>>
                    <?php foreach ($field[4] as $choice => $choice_label) { ?>
                        <option value="<?php echo esc_attr((string) $choice); ?>" <?php selected($value, (string) $choice); ?>><?php echo esc_html($choice_label); ?></option>
                    <?php } ?>
                </select>
            <?php } else {
                $limits = ["date" => "", "number" => ' min="1" max="' . (int) $max . '" step="1"'][$type] ?? ' maxlength="' . (int) $max . '" autocomplete="off"'; ?>
                <input type="<?php echo esc_attr($type); ?>" name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($id); ?>" value="<?php echo esc_attr($value); ?>"<?php echo $limits; ?><?php echo $type === "url" ? ' placeholder="https://"' : ""; ?><?php echo $described; ?>>
            <?php }
            if ($help !== "") { ?>
                <p class="description" id="<?php echo esc_attr($id . "-desc"); ?>"><?php echo esc_html($help); ?></p>
            <?php }
        }

        public function save_posted(int $post_id): void {
            if ((defined("DOING_AUTOSAVE") && DOING_AUTOSAVE) || wp_is_post_revision($post_id) || !current_user_can("edit_post", $post_id)) {
                return;
            }
            $nonce = $_POST[$this->rest_name . "_meta_nonce"] ?? null;
            $posted = $_POST[$this->rest_name] ?? null;
            if (is_string($nonce) && is_array($posted) && wp_verify_nonce(sanitize_key(wp_unslash($nonce)), $this->nonce($post_id))) {
                $this->save($post_id, wp_unslash($posted));
            }
        }
    }
}
