<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : customizer-layout.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Abschnitte der Startseite, die der Layout-Manager kennt (template-parts/index/selector.php des Themes).
function djs_front_page_sections(): array {
    return ["service", "portfolio", "team", "blog", "testimonials", "features", "client", "partner", "content", "tools"];
}

// Liste der Abschnitte ("service,portfolio,...") - nur bekannte Namen, jeder einmal, in der gegebenen
// Reihenfolge. Die Werte landen als id und Text im Customizer; mit sanitize_text_field konnte ein
// Site-Admin dort Attribute einschleusen, die beim Super-Admin ausgefuehrt werden.
function djs_sanitize_front_page_sections($value): string {
    $names = is_array($value) ? $value : explode(",", (string) $value);
    $names = array_map(static fn($name): string => strtolower(trim((string) $name)), $names);
    return implode(",", array_values(array_unique(array_intersect($names, djs_front_page_sections()))));
}

class Plugin_Layout_Customizer extends Plugin_Customizer {

    public function __construct() {
        parent::__construct();
        $this->register_panel = true;
    }
    
    public function customize_register_panel($wp_customize) {
        $wp_customize->add_panel("wallstreet_layout_setting", [
            "priority" => 1000,
            "capability" => "edit_theme_options",
            "title" => esc_html__("Theme layout manager", DJS_POSTTYPE_PLUGIN),
        ]);
    }

    public function customize_register_section($wp_customize) {
        $wp_customize->add_section("wallstreet_layout_section", [
            "title" => esc_html__("Theme layout manager", DJS_POSTTYPE_PLUGIN),
            "panel" => "wallstreet_layout_setting",
        ]);
    }


    public function customize_register_settings_and_controls($wp_customize) {    
        $wp_customize->add_setting($this->theme_options_name . "[layout_manager]", [
            "default" => "",
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_text_field",
            "type" => "option",
        ]);

        $wp_customize->add_control(
            new WP_Layout_Customize_Control($wp_customize, $this->theme_options_name . "[layout_manager]", [
                "section" => "wallstreet_layout_section",
                "setting" => $this->theme_options_name . "[layout_manager]",
            ])
        );
    
        $wp_customize->add_setting($this->theme_options_name . "[front_page_data]", [
            "default" => "service,portfolio,team,testimonials,blog,features,client,partner",
            "sanitize_callback" => "djs_sanitize_front_page_sections",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[front_page_data]", [
            "label" => esc_html__("Enable", DJS_POSTTYPE_PLUGIN),
            "section" => "wallstreet_layout_section",
            "type" => "text",
        ]);
    
        $wp_customize->add_setting($this->theme_options_name . "[layout_textbox_disable]", [
            "default" => "",
            "sanitize_callback" => "djs_sanitize_front_page_sections",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[layout_textbox_disable]", [
            "label" => esc_html__("Disable", DJS_POSTTYPE_PLUGIN),
            "section" => "wallstreet_layout_section",
            "type" => "text",
        ]);
    }
} ?>
