<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : customizer-feature.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

class Plugin_Feature_Customizer extends Plugin_PostTypes_Customizer {

    public function __construct() {
        parent::__construct();
        $this->register_panel = true;
    }

    public function customize_register_panel($wp_customize) {
        //Service section panel
        $wp_customize->add_panel("wallstreet_features_options", [
            "priority" => 700,
            "capability" => "edit_theme_options",
            "title" => esc_html__("Theme feature settings", DJS_POSTTYPE_PLUGIN),
        ]);
    }

    public function customize_register_section($wp_customize) {
        $wp_customize->add_section("features_section", [
            "title" => esc_html__("Theme feature settings", DJS_POSTTYPE_PLUGIN),
            "panel" => "wallstreet_features_options",
            "priority" => 1,
        ]);
        
        $wp_customize->add_section("features_section_back", [
            "title" => esc_html__("Background Image", DJS_POSTTYPE_PLUGIN),
            "panel" => "wallstreet_features_options",
            "priority" => 2,
        ]);
    }

    public function customize_register_settings_and_controls($wp_customize) {    
        // Enable/disable Feature Section
        $this->option_setting($wp_customize, "theme_feature_enabled", [
            "sanitize_callback" => "sanitize_text_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[theme_feature_enabled]", [
            "type" => "checkbox",
            "label" => esc_html__("Check to enable theme featured section on homepage", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
        ]);
    
        //Feature image
        $this->option_setting($wp_customize, "theme_feature_image", [
            "sanitize_callback" => "esc_url_raw",
        ]);

        $wp_customize->add_control(
            new WP_Customize_Image_Control($wp_customize, $this->theme_options_name . "[theme_feature_image]", [
                "label" => esc_html__("Image", DJS_POSTTYPE_PLUGIN),
                "section" => "features_section",
                "settings" => $this->theme_options_name . "[theme_feature_image]",
            ])
        );
    
        //feature section image link
        $this->option_setting($wp_customize, "feature_image_link", [
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_url",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[feature_image_link]", [
            "label" => esc_html__("Image Link", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "text",
        ]);
    
        //View all portfolio Button Link
        $this->option_setting($wp_customize, "image_link_target", [
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_text_field",
            "description" => esc_html__("Open link in new tab", DJS_POSTTYPE_PLUGIN),
        ]);
    
        $wp_customize->add_control($this->theme_options_name . "[image_link_target]", [
            "label" => esc_html__("Open link in new tab", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "checkbox",
        ]);
    
        //Feature title
        $this->option_setting($wp_customize, "theme_feature_title", [
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        $wp_customize->add_control($this->theme_options_name . "[theme_feature_title]", [
            "type" => "text",
            "label" => esc_html__("Title", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
        ]);
    
        //Theme first icon
        $this->option_setting($wp_customize, "theme_first_feature_icon", [
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_text_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[theme_first_feature_icon]", [
            "label" => esc_html__("Icon", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "text",
        ]);
    
        //First Feature Title:
        $this->option_setting($wp_customize, "theme_first_title", [
            "sanitize_callback" => "sanitize_text_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[theme_first_title]", [
            "label" => esc_html__("Title", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "text",
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        //First Feature Description:
        $this->option_setting($wp_customize, "theme_first_description", [
            "sanitize_callback" => "sanitize_text_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[theme_first_description]", [
            "label" => esc_html__("Description", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "text",
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        //Second feature section
        //Theme second icon
        $this->option_setting($wp_customize, "theme_second_feature_icon", [
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_text_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[theme_second_feature_icon]", [
            "label" => esc_html__("Icon", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "text",
        ]);
    
        //second Feature Title:
        $this->option_setting($wp_customize, "theme_second_title", [
            "sanitize_callback" => "sanitize_text_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[theme_second_title]", [
            "label" => esc_html__("Title", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "text",
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        //second Feature Description:
        $this->option_setting($wp_customize, "theme_second_description", [
            "sanitize_callback" => "sanitize_text_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[theme_second_description]", [
            "label" => esc_html__("Description", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "text",
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        //Third feature section
        //Theme Third icon
        $this->option_setting($wp_customize, "theme_third_feature_icon", [
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_text_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[theme_third_feature_icon]", [
            "label" => esc_html__("Icon", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "text",
        ]);
    
        //third Feature Title:
        $this->option_setting($wp_customize, "theme_third_title", [
            "sanitize_callback" => "sanitize_text_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[theme_third_title]", [
            "label" => esc_html__("Title", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "text",
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        //third Feature Description:
        $this->option_setting($wp_customize, "theme_third_description", [
            "sanitize_callback" => "sanitize_text_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[theme_third_description]", [
            "label" => esc_html__("Description", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "text",
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        // section background image
        $this->option_setting($wp_customize, "theme_feature_background", [
            "sanitize_callback" => "esc_url_raw",
        ]);
    
        $wp_customize->add_control(
            new WP_Customize_Image_Control($wp_customize, $this->theme_options_name . "[theme_feature_background]", [
                "label" => esc_html__("Image", DJS_POSTTYPE_PLUGIN),
                "section" => "features_section_back",
                "settings" => $this->theme_options_name . "[theme_feature_background]",
            ])
        );
    
        $this->option_setting($wp_customize, "theme_feature_background_fixed", [
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_text_field",
            "description" => esc_html__("Open link in new tab", DJS_POSTTYPE_PLUGIN),
        ]);
    
        $wp_customize->add_control($this->theme_options_name . "[theme_feature_background_fixed]", [
            "label" => esc_html__("Background Image Fixed", DJS_POSTTYPE_PLUGIN),
            "section" => "features_section",
            "type" => "checkbox",
        ]);
    }
} ?>
