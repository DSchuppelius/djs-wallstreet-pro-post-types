<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : settings-fields.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Einstellungsseiten der Inhaltstypen (Toolbox, Fehler und Loesungen): Felder als Daten, Pruefung und
// Ausgabe an einer Stelle. Die Werte liegen in der gemeinsamen Option wallstreet_pro_options.
//
// Abschnitte: [["title" => ..., "fields" => [Schluessel => [Art, Beschriftung, Hilfetext, bei "select"
// die Auswahl (Wert => Beschriftung)]]], ...]
// Arten: text, textarea, slug, number, checkbox, select

// Steht im Feld noch der mitgelieferte Text? Dann wird er nicht gespeichert: Als Vorgabe folgt er der Sprache
// der Seite, gespeichert bliebe er in der Sprache, in der jemand das Formular abgeschickt hat.
function djs_settings_is_default(string $key, string $value): bool {
    $default = PostTypes_Plugin_Setup::instance()->__get($key);
    $plain = static fn(string $text): string => trim(str_replace("\r\n", "\n", $text));
    return is_string($default) && $default !== "" && $plain($value) === $plain($default);
}

// Uebernimmt die gesendeten Werte geprueft in die Einstellungen.
function djs_settings_apply(array $sections, array $posted, array $options): array {
    foreach ($sections as $section) {
        foreach ($section["fields"] as $key => $field) {
            $type = $field[0];
            $value = $posted[$key] ?? "";
            if (in_array($type, ["text", "textarea"], true) && djs_settings_is_default((string) $key, (string) $value)) {
                unset($options[$key]);
            } elseif ($type === "select") {
                $choices = array_map("strval", array_keys($field[3] ?? []));
                $options[$key] = in_array((string) $value, $choices, true) ? (string) $value : (string) ($choices[0] ?? "");
            } elseif ($type === "checkbox") {
                $options[$key] = !empty($value);
            } elseif ($type === "number") {
                $options[$key] = max(1, absint($value));
            } elseif ($type === "slug") {
                $slug = sanitize_title((string) $value);
                if ($slug !== "") {
                    $options[$key] = $slug;
                }
            } elseif ($type === "textarea") {
                $options[$key] = wp_kses_post((string) $value);
            } else {
                $options[$key] = sanitize_text_field((string) $value);
            }
        }
    }
    return $options;
}

// Gibt die Abschnitte als Tabellen aus. $name: Feld des Formulars ("djs_tool" => djs_tool[schluessel]),
// $id_prefix: Anfang der IDs.
function djs_settings_sections(array $sections, string $name, string $id_prefix): void {
    foreach ($sections as $section) { ?>
                <h2><?php echo esc_html($section["title"]); ?></h2>
                <table class="form-table" role="presentation">
                    <?php foreach ($section["fields"] as $key => $field) {
                        djs_settings_field((string) $key, $field, $name . "[" . $key . "]", $id_prefix . $key);
                    } ?>
                </table>
    <?php }
}

function djs_settings_field(string $key, array $field, string $name, string $id): void {
    [$type, $label, $help] = $field;
    $value = djs_tool_setting($key, ""); ?>
                        <tr>
                            <th scope="row"><?php if ($type !== "checkbox") { ?><label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label><?php } ?></th>
                            <td>
                                <?php if ($type === "checkbox") { ?>
                                    <label><input type="checkbox" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="1" <?php checked((bool) $value); ?>> <?php echo esc_html($label); ?></label>
                                <?php } elseif ($type === "select") { ?>
                                    <select id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>">
                                        <?php foreach (($field[3] ?? []) as $choice => $choice_label) { ?>
                                            <option value="<?php echo esc_attr((string) $choice); ?>" <?php selected((string) $value, (string) $choice); ?>><?php echo esc_html($choice_label); ?></option>
                                        <?php } ?>
                                    </select>
                                <?php } elseif ($type === "textarea") { ?>
                                    <textarea class="large-text" rows="3" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>"><?php echo esc_textarea((string) $value); ?></textarea>
                                <?php } elseif ($type === "number") { ?>
                                    <input type="number" class="small-text" min="1" max="50" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) (int) $value); ?>">
                                <?php } elseif ($type === "slug") { ?>
                                    <code><?php echo esc_html(home_url("/")); ?></code><input type="text" class="regular-text code" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) $value); ?>"><code>/</code>
                                <?php } else { ?>
                                    <input type="text" class="regular-text" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) $value); ?>">
                                <?php } ?>
                                <?php if ($help !== "") { ?>
                                    <p class="description"><?php echo esc_html($help); ?></p>
                                <?php } ?>
                            </td>
                        </tr>
<?php }
