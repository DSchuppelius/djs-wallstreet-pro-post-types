<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : customizer-posttypes.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

/*
 * Basis der Customizer-Klassen dieses Plugins. Plugin_Customizer und Theme_Customizer bringen alle
 * DJS-Plugins mit, und es gilt die Fassung des Plugins, das zuerst laedt - was nur dieses Plugin
 * braucht, steht deshalb hier unter eigenem Namen.
 */
abstract class Plugin_PostTypes_Customizer extends Plugin_Customizer {
    /**
     * Meldet die Option wallstreet_pro_options[$key] an. Ihre Vorgabe steht nur im Setup
     * (setup_default()): Der Customizer zeigt so, was die Website zeigt, solange nichts gespeichert
     * ist - auch mit einem Theme, das die Vorgaben nicht selbst eintraegt (vor 3.48.2).
     *
     * @param array $args weitere Argumente fuer add_setting() (sanitize_callback, capability ...)
     * @return string ID der Einstellung
     */
    protected function option_setting($wp_customize, string $key, array $args = []): string {
        $id = $this->theme_options_name . "[" . $key . "]";
        $setting = ["type" => "option"];
        $default = $this->setup_default($key);
        if ($default !== null) {
            $setting["default"] = $default;
        }
        $wp_customize->add_setting($id, $setting + $args);
        return $id;
    }

    /**
     * Vorgabe aus dem Setup dieses Plugins (plugin_setup_data.php), sonst aus dem des Themes - dort
     * stehen die Schluessel, die das Plugin fuer Themes vor 3.48.3 im Customizer anbietet
     * (call_out_*). null ohne Setup-Schluessel: Hilfen des Customizers wie layout_manager.
     */
    protected function setup_default(string $key) {
        foreach (["PostTypes_Plugin_Setup", "DJS_Wallstreet_Pro_Theme_Setup"] as $class) {
            if (class_exists($class) && isset($class::instance()->$key)) {
                return $class::instance()->$key;
            }
        }
        return null;
    }
}
?>
