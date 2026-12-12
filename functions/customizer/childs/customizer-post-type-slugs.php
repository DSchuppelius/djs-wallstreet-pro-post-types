<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : customizer-post-type-slugs.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

class Plugin_Post_Type_Slugs_Customizer extends Plugin_PostTypes_Customizer {
    
    public function customize_register_panel($wp_customize) {}

    public function customize_register_section($wp_customize) {
        $wp_customize->add_section("slugs_section", [
            "priority" => 950,
            "capability" => "edit_theme_options",
            "title" => esc_html__("SEO Friendly URL", DJS_POSTTYPE_PLUGIN),
        ]);
    }

    public function customize_register_settings_and_controls($wp_customize) {    
        // Slider Slug
        $this->option_setting($wp_customize, "slider_slug", [
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        $wp_customize->add_control($this->theme_options_name . "[slider_slug]", [
            "label" => esc_html__("Slider slug", DJS_POSTTYPE_PLUGIN),
            "section" => "slugs_section",
            "type" => "text",
        ]);
    
        // services_slug
        $this->option_setting($wp_customize, "service_slug", [
            "sanitize_callback" => "sanitize_text_field",
        ]);
        $wp_customize->add_control($this->theme_options_name . "[service_slug]", [
            "label" => esc_html__("Service slug", DJS_POSTTYPE_PLUGIN),
            "section" => "slugs_section",
            "type" => "text",
        ]);
    
        // team_slug
        $this->option_setting($wp_customize, "team_slug", [
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        $wp_customize->add_control($this->theme_options_name . "[team_slug]", [
            "label" => esc_html__("Team slug", DJS_POSTTYPE_PLUGIN),
            "section" => "slugs_section",
            "type" => "text",
        ]);
    
        //products_slug
        $this->option_setting($wp_customize, "portfolio_slug", [
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        $wp_customize->add_control($this->theme_options_name . "[portfolio_slug]", [
            "label" => esc_html__("Portfolio slug", DJS_POSTTYPE_PLUGIN),
            "section" => "slugs_section",
            "type" => "text",
        ]);
    
        //Portfolio category Slug
        $this->option_setting($wp_customize, "wallstreet_products_category_slug", [
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        $wp_customize->add_control($this->theme_options_name . "[wallstreet_products_category_slug]", [
            "label" => esc_html__("Portfolio category slug", DJS_POSTTYPE_PLUGIN),
            "section" => "slugs_section",
            "type" => "text",
        ]);
    
        // Testimonial Slug
        $this->option_setting($wp_customize, "testimonial_slug", [
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        $wp_customize->add_control($this->theme_options_name . "[testimonial_slug]", [
            "label" => esc_html__("Testimonial slug", DJS_POSTTYPE_PLUGIN),
            "section" => "slugs_section",
            "type" => "text",
        ]);
    
        // Client Slug
        $this->option_setting($wp_customize, "client_slug", [
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        $wp_customize->add_control($this->theme_options_name . "[client_slug]", [
            "label" => esc_html__("Client slug", DJS_POSTTYPE_PLUGIN),
            "section" => "slugs_section",
            "type" => "text",
        ]);
    
        // Client Slug
        $this->option_setting($wp_customize, "partner_slug", [
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        $wp_customize->add_control($this->theme_options_name . "[partner_slug]", [
            "label" => esc_html__("Partner slug", DJS_POSTTYPE_PLUGIN),
            "section" => "slugs_section",
            "type" => "text",
        ]);
    
        $wp_customize->add_setting($this->theme_options_name . "[wallstreet_slug_setting]", [
            "default" => false,
            "capability" => "edit_theme_options",
            "sanitize_callback" => "wp_filter_nohtml_kses",
        ]);
    
        $wp_customize->add_control(
            new Wallstreet_Customize_Slug($wp_customize, $this->theme_options_name . "[wallstreet_slug_setting]", [
                "label" => esc_html__("Wallstreet slug", DJS_POSTTYPE_PLUGIN),
                "section" => "slugs_section",
                "settings" => $this->theme_options_name . "[wallstreet_slug_setting]",
            ])
        );
    
        $wp_customize->add_setting("slug", [
            "default" => "",
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_text_field",
        ]);
    
        $wp_customize->add_control(
            new WP_Slug_Customize_Control($wp_customize, "slug", [
                "section" => "slugs_section",
            ])
        );

    }
} ?>
