<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Hari Maliya, Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : taxonomies.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

function create_portfolio_taxonomy() {
    $current_setup = PostTypes_Plugin_Setup::instance();

    register_taxonomy(PORTFOLIO_TAXONOMY, PORTFOLIO_POST_TYPE, [
        "hierarchical" => true,
        "show_in_nav_menus" => true,
        "rewrite" => ["slug" => $current_setup->get("wallstreet_products_category_slug")],
        "label" => esc_html__("Portfolio Categories", DJS_POSTTYPE_PLUGIN),
        "query_var" => true,
    ]);

    // Standard-Begriff "ALL", solange es noch keinen Begriff gibt. Bearbeiten und Loeschen der Begriffe
    // uebernimmt WordPress selbst (edit-tags.php, mit Nonce und Rechtepruefung) - fruehere Versionen
    // verarbeiteten hier bei jedem Aufruf $_POST["tag_ID"] ohne jede Pruefung.
    $myterms = get_terms(PORTFOLIO_TAXONOMY, ["hide_empty" => false]);
    if (empty($myterms)) {
        $defaultterm = wp_insert_term("ALL", PORTFOLIO_TAXONOMY, [
            "description" => esc_html__("Default Category", DJS_POSTTYPE_PLUGIN),
            "slug" => esc_html__("All", DJS_POSTTYPE_PLUGIN),
        ]);
        if (is_array($defaultterm)) {
            update_option("wallstreet_theme_default_term_id", $defaultterm["term_id"]);
        }
    }
}
add_action("init", "create_portfolio_taxonomy");
?>
