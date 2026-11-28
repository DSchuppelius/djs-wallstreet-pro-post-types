<?php
/*
 * Created on   : Sat Nov 28 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : customizer-tools.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

class Plugin_Tools_Customizer extends Plugin_Customizer {

    public function customize_register_panel($wp_customize) {}

    public function customize_register_section($wp_customize) {
        $wp_customize->add_section("tools_section_settings", [
            "priority" => 255,
            "capability" => "edit_theme_options",
            "title" => esc_html__("Toolbox settings", DJS_POSTTYPE_PLUGIN),
            "description" => esc_html__("Overview, homepage section and menu of the tools. The text below each area in the overview is the description of the area (Toolbox > Areas).", DJS_POSTTYPE_PLUGIN),
        ]);
    }

    public function customize_register_settings_and_controls($wp_customize) {
        $text = [
            "tool_home_title" => [esc_html__("Homepage: title", DJS_POSTTYPE_PLUGIN), esc_html__("My Toolbox", DJS_POSTTYPE_PLUGIN)],
            "tool_home_description" => [esc_html__("Homepage: description", DJS_POSTTYPE_PLUGIN), esc_html__("Calculators and reference tables for everyday work.", DJS_POSTTYPE_PLUGIN)],
            "tool_archive_title" => [esc_html__("Overview: title of the toolbox", DJS_POSTTYPE_PLUGIN), esc_html__("Toolbox", DJS_POSTTYPE_PLUGIN)],
            "tool_data_title" => [esc_html__("Overview: title of the databox", DJS_POSTTYPE_PLUGIN), esc_html__("Databox", DJS_POSTTYPE_PLUGIN)],
            "tool_archive_intro" => [esc_html__("Overview: introduction of the toolbox", DJS_POSTTYPE_PLUGIN), esc_html__("All calculators, generators and checkers at a glance, sorted by topic.", DJS_POSTTYPE_PLUGIN)],
            "tool_data_intro" => [esc_html__("Overview: introduction of the databox", DJS_POSTTYPE_PLUGIN), esc_html__("Reference tables at a glance, sorted by topic.", DJS_POSTTYPE_PLUGIN)],
        ];

        // Katalog: nur diese Seite oder das ganze Netzwerk
        $wp_customize->add_setting($this->theme_options_name . "[tool_catalog_scope]", [
            "default" => "own",
            "capability" => "edit_theme_options",
            "sanitize_callback" => static fn($value): string => $value === "network" ? "network" : "own",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[tool_catalog_scope]", [
            "type" => "radio",
            "label" => esc_html__("Which tools does this site show?", DJS_POSTTYPE_PLUGIN),
            "description" => esc_html__("\"All sites\" only has an effect in a multisite network.", DJS_POSTTYPE_PLUGIN),
            "section" => "tools_section_settings",
            "choices" => [
                "own" => esc_html__("Only the tools of this site", DJS_POSTTYPE_PLUGIN),
                "network" => esc_html__("The tools of all sites of the network", DJS_POSTTYPE_PLUGIN),
            ],
        ]);

        foreach ($text as $key => [$label, $default]) {
            $wp_customize->add_setting($this->theme_options_name . "[" . $key . "]", [
                "default" => $default,
                "capability" => "edit_theme_options",
                "sanitize_callback" => "sanitize_text_field",
                "type" => "option",
            ]);

            $wp_customize->add_control($this->theme_options_name . "[" . $key . "]", [
                "label" => $label,
                "section" => "tools_section_settings",
                "type" => "text",
            ]);
        }

        // Anzahl auf der Startseite
        $wp_customize->add_setting($this->theme_options_name . "[tool_home_count]", [
            "default" => 8,
            "capability" => "edit_theme_options",
            "sanitize_callback" => "absint",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[tool_home_count]", [
            "type" => "number",
            "label" => esc_html__("Homepage: number of tools", DJS_POSTTYPE_PLUGIN),
            "description" => esc_html__("Tools marked \"Show in menu\" come first.", DJS_POSTTYPE_PLUGIN),
            "section" => "tools_section_settings",
            "input_attrs" => ["min" => "1", "step" => "1", "max" => "24"],
        ]);

        // Obergrenze im Menue
        $wp_customize->add_setting($this->theme_options_name . "[tool_menu_per_area]", [
            "default" => 6,
            "capability" => "edit_theme_options",
            "sanitize_callback" => "absint",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[tool_menu_per_area]", [
            "type" => "number",
            "label" => esc_html__("Menu: maximum number of tools per area", DJS_POSTTYPE_PLUGIN),
            "description" => esc_html__("Give a menu item the CSS class djs-toolbox-menu or djs-databox-menu; its dropdown is then filled automatically.", DJS_POSTTYPE_PLUGIN),
            "section" => "tools_section_settings",
            "input_attrs" => ["min" => "1", "step" => "1", "max" => "20"],
        ]);
    }
} ?>
